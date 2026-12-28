<?php
/** Run a source-independent scan, review, explicit confirmation and resumable import. */
namespace SMP\Podcast\Importer;

use Hexa\PluginCore\WpAdminAjax\AjaxFailure;
use SMP\Podcast\Importer\Structures\Structure;
use Throwable;

/** Every path uses the same source, structure and planner. */
final class Engine {
    private string $scope;
    private RunStore $store;
    private \Closure $write;

    /** Accept only registered collaborators, never browser-supplied records. */
    public function __construct( private Source $source, private Structure $structure, ?callable $write = null ) {
        $this->scope = serialize( [ $source->id(), $source->identity( $structure ), $structure->definition()['id'] ] );
        $this->store = new RunStore( $this->scope );
        $this->write = \Closure::fromCallable( $write ?? [ new Writer(), 'write' ] );
    }

    /** Resolve display metadata only for the initial screen or a new scan. */
    private function description(): array {
        $details = $this->source->describe( $this->structure );
        return [ 'provider' => $this->source->label(), 'structure' => $this->structure->label(),
            'title' => $details['title'], 'link' => $details['link'] ];
    }

    /** Keep the last finished report per operator and structure across provider changes. */
    private function history(): RunStore {
        return new RunStore( 'history:' . $this->structure->definition()['id'] );
    }

    /** Restore the most recent run on a settings visit without reading the source. */
    public function overview(): array {
        $run = $this->store->read( 'run' );
        return [ 'source' => $this->description(), 'last' => $run && ! $run['done']
            ? Report::view( $run, true ) : $this->history()->read( 'last' ) ];
    }

    /** Store only a short-lived preview and a fingerprint until confirmation. */
    public function scan(): array {
        $data = $this->source->read( $this->structure );
        $plan = Planner::compare( $this->structure, $data, $this->scope );
        $token = bin2hex( random_bytes( 16 ) );
        $this->store->clear( 'review' );
        $description = $this->description();
        $this->store->save( 'scan', [ 'source' => $description, 'token' => $token, 'digest' => $data->fingerprint(), 'plan' => $plan ] );
        return $plan + [ 'token' => $token, 'source' => $description ];
    }

    /** Issue a one-use confirmation ticket for the exact set shown. */
    public function review( string $token, array $numbers ): array {
        $scan = $this->store->requireTicket( 'scan', $token );
        $selected = [];
        $wanted = array_fill_keys( $numbers, true );
        foreach ( $scan['plan']['rows'] as $row ) {
            if ( isset( $wanted[ $row['row'] ] ) && in_array( $row['status'], [ 'new', 'changed' ], true ) ) {
                $selected[ $row['row'] ] = $row;
            }
        }
        if ( ! $selected || count( $selected ) !== count( $numbers ) ) {
            throw new AjaxFailure( $scan['plan']['problem'] ?: 'Choose one or more new or changed rows.' );
        }
        $ticket = bin2hex( random_bytes( 16 ) );
        $this->store->save( 'review', [ 'token' => $ticket, 'scan' => $token, 'selected' => $selected ] );
        return [ 'token' => $ticket, 'source' => $scan['source'], 'rows' => array_values( $selected ) ];
    }

    /** Re-read both sides under the site lock before accepting the reviewed selection. */
    public function confirm( string $ticket ): array {
        return RunLock::execute( $ticket, function () use ( $ticket ): array {
            $review = $this->store->requireTicket( 'review', $ticket );
            $scan = $this->store->requireTicket( 'scan', $review['scan'] );
            $data = $this->source->read( $this->structure );
            if ( $data->fingerprint() !== $scan['digest'] ) {
                throw new AjaxFailure( 'Source changed. Scan again.' );
            }
            $plan = Planner::compare( $this->structure, $data, $this->scope );
            if ( $plan !== $scan['plan'] ) {
                throw new AjaxFailure( 'Site records changed. Scan again.' );
            }
            $run = Report::start( $plan, $review['selected'], $scan['source'], $ticket );
            $items = [];
            foreach ( $review['selected'] as $n => $row ) {
                $items[ $n ] = [ $data->records[ $n ], $row ];
            }
            $this->store->save( 'items_' . $ticket, $items, 86400 );
            $this->store->save( 'run', $run, 86400 );
            $this->store->clear( 'review' );
            $this->store->clear( 'scan' );
            return Report::view( $run );
        } );
    }

    /** Checkpoint one record per request so a slow image cannot hold an entire import. */
    public function step( string $ticket ): array {
        return RunLock::execute( $ticket, function () use ( $ticket ): array {
            $run = $this->store->requireTicket( 'run', $ticket );
            if ( $run['done'] ) {
                return Report::view( $run );
            }
            $n = $run['pending'][ $run['processed'] ];
            $item = $this->store->read( 'items_' . $ticket )[ $n ] ?? null;
            if ( ! $item ) {
                throw new AjaxFailure( 'Import data expired. Scan again.' );
            }
            [ $record, $row ] = $item;
            $attempt = $row + [ 'attempt' => $ticket . ':' . $n ];
            try {
                // A crash after the write but before the checkpoint must never create a second post.
                $now = Planner::compare( $this->structure, new Dataset( [ $n => $record ] ), $this->scope )['rows'][0];
                $saved = RowReceipt::recover( $attempt, $now );
                if ( $saved ) {
                    $outcome = $saved;
                } elseif ( 'unchanged' === $now['status'] ) {
                    $outcome = [ 'status' => 'skipped', 'reason' => 'Already saved.' ];
                } elseif ( $now !== $row ) {
                    $outcome = [ 'status' => 'failed', 'reason' => 'Record changed during import. Scan again.' ];
                } else {
                    $outcome = ( $this->write )( $this->structure, $record, $attempt );
                }
            } catch ( Throwable $error ) {
                $outcome = [ 'status' => 'failed', 'reason' => $error->getMessage() ?: 'Could not save this record.' ];
            }
            $run['rows'][ $n ] = $outcome + $run['rows'][ $n ];
            ++$run['totals'][ $outcome['status'] ];
            $run['done'] = ++$run['processed'] === count( $run['pending'] );
            $this->store->save( 'run', $run, 86400 );
            RowReceipt::clear( $attempt );
            if ( $run['done'] ) {
                $this->history()->save( 'last', Report::view( $run ), 86400 );
                $this->store->clear( 'items_' . $ticket );
            }
            return Report::view( $run );
        } );
    }
}
