<?php
/** Run a source-independent scan, review, explicit confirmation and resumable import. */
namespace SMP\Podcast\Importer;

use Hexa\PluginCore\WpAdminAjax\AjaxFailure;
use SMP\Podcast\Importer\Structures\Structure;
use Throwable;

/** Share a single ticket and lock across every registered data set. */
final class Engine {
    private array $types;
    private array $scopes = [];
    private RunStore $store;
    private RunStore $history;
    private \Closure $write;
    private bool $single;

    /** Keep the original per-structure identity so existing imports continue to match. */
    public function __construct( private Source $source, Structure|array|null $structures = null, ?callable $write = null ) {
        $this->single = $structures instanceof Structure;
        $this->types = Dependencies::ordered( $this->single ? [ $structures ] : ( $structures ?? Catalog::all() ) );
        foreach ( $this->types as $id => $type ) {
            try {
                $identity = $source->identity( $type );
            } catch ( AjaxFailure $error ) {
                $identity = null;
            }
            $this->scopes[ $id ] = serialize( [ $source->id(), $identity, $id ] );
        }
        $this->store = new RunStore( serialize( $this->scopes ) );
        $this->history = new RunStore( 'history:' . serialize( array_keys( $this->types ) ) );
        $this->write = \Closure::fromCallable( $write ?? [ new Writer(), 'write' ] );
    }

    /** Keep the single-structure caller contract for integrations supplying their own type. */
    private function present( array $result ): array {
        if ( $this->single ) {
            $result += reset( $result['sections'] );
            unset( $result['sections'] );
        }
        return $result;
    }

    /** Isolate a missing setting so the other data sets can still be scanned. */
    private function description( Structure $type ): array {
        $source = [ 'provider' => $this->source->label(), 'structure' => $type->label() ];
        try {
            $details = $this->source->describe( $type );
            return $source + [ 'title' => $details['title'], 'link' => $details['link'] ];
        } catch ( AjaxFailure $error ) {
            return $source + [ 'title' => '', 'link' => '', 'problem' => $error->getMessage() ];
        }
    }

    /** Restore the latest report independently of a new scan. */
    public function overview(): array {
        $run = $this->store->read( 'run' );
        $sections = [];
        foreach ( $this->types as $id => $type ) {
            $sections[ $id ] = [ 'source' => $this->description( $type ) ];
        }
        $last = $this->history->read( 'last' );
        if ( $run && ! $run['done'] ) {
            $last = $this->present( Report::view( $run, true ) );
            $last['working'] = $this->store->read( 'working' ) === [ $run['token'], $run['processed'] ];
        }
        return $this->present( [ 'sections' => $sections, 'last' => $last ] );
    }

    /** Read available records without turning an unreadable section into a successful empty one. */
    private function read( Structure $type ): Dataset {
        try {
            return $this->source->read( $type );
        } catch ( AjaxFailure $error ) {
            return new Dataset( [], $error->getMessage() );
        }
    }

    /** Use the same classification and reference lookup for scan and confirmation. */
    private function plan( string $id, Dataset $data, array $sections ): array {
        $type = $this->types[ $id ];
        try {
            $plan = Planner::compare( $type, $data, $this->scopes[ $id ] );
            return Dependencies::annotate( $type, $data, $plan, $this->types, $sections );
        } catch ( AjaxFailure $error ) {
            return Planner::compare( $type, new Dataset( [], $error->getMessage() ), $this->scopes[ $id ] );
        }
    }

    /** A browser can advance one read per request, but cannot choose or omit a section. */
    public function scan( bool $incremental = false, string $ticket = '' ): array {
        $scan = $ticket ? $this->store->requireTicket( 'reading', $ticket )
            : [ 'token' => bin2hex( random_bytes( 16 ) ), 'sections' => [], 'digests' => [] ];
        if ( ! $ticket ) {
            foreach ( [ 'reading', 'review', 'scan' ] as $part ) {
                $this->store->clear( $part );
            }
        }
        foreach ( $this->types as $id => $type ) {
            if ( isset( $scan['sections'][ $id ] ) ) {
                continue;
            }
            $data = $this->read( $type );
            $scan['digests'][ $id ] = $data->fingerprint();
            $scan['sections'][ $id ] = $this->plan( $id, $data, $scan['sections'] ) + [ 'source' => $this->description( $type ) ];
            if ( $incremental && count( $scan['sections'] ) < count( $this->types ) ) {
                $this->store->save( 'reading', $scan );
                return [ 'token' => $scan['token'], 'done' => false ];
            }
        }
        $this->store->save( 'scan', $scan );
        $this->store->clear( 'reading' );
        unset( $scan['digests'] );
        return $this->present( $scan + [ 'done' => true, 'selected' => array_keys( Dependencies::eligible( $scan['sections'] ) ) ] );
    }

    /** Rebuild the selected set from the stored preview, including required targets. */
    public function review( string $token, array $keys ): array {
        $scan = $this->store->requireTicket( 'scan', $token );
        if ( $this->single ) {
            $keys = array_map( fn( $n ) => array_key_first( $this->types ) . ':' . $n, $keys );
        }
        $selected = Dependencies::selection( $scan['sections'], $keys );
        $sections = [];
        foreach ( $scan['sections'] as $id => $section ) {
            $rows = array_values( array_filter( $section['rows'], static fn( $row ) => isset( $selected[ $id . ':' . $row['row'] ] ) ) );
            if ( $rows ) {
                $sections[ $id ] = [ 'rows' => $rows, 'source' => $section['source'],
                    'totals' => array_count_values( array_column( $rows, 'status' ) ) ];
            }
        }
        $ticket = bin2hex( random_bytes( 16 ) );
        $this->store->save( 'review', [ 'token' => $ticket, 'scan' => $token, 'selected' => $selected ] );
        return $this->present( [ 'token' => $ticket, 'sections' => $sections ] );
    }

    /** Recheck every source and site match under the site lock before any write. */
    public function confirm( string $ticket ): array {
        return RunLock::execute( $ticket, function () use ( $ticket ): array {
            $review = $this->store->requireTicket( 'review', $ticket );
            $scan = $this->store->requireTicket( 'scan', $review['scan'] );
            $items = $sections = [];
            foreach ( $this->types as $id => $type ) {
                $data = $this->read( $type );
                if ( $data->fingerprint() !== $scan['digests'][ $id ] ) {
                    throw new AjaxFailure( 'Source changed. Scan again.' );
                }
                $section = $this->plan( $id, $data, $sections ) + [ 'source' => $scan['sections'][ $id ]['source'] ];
                if ( $section !== $scan['sections'][ $id ] ) {
                    throw new AjaxFailure( 'Site records changed. Scan again.' );
                }
                $sections[ $id ] = $section;
                foreach ( $section['rows'] as $row ) {
                    $n = $row['row'];
                    if ( isset( $review['selected'][ $id . ':' . $n ] ) ) {
                        unset( $row['links'] );
                        $items[ $id ][ $n ] = [ $data->records[ $n ], $row ];
                    }
                }
            }
            $run = Report::start( $sections, $review['selected'], $ticket );
            $this->store->save( 'items_' . $ticket, $items, 86400 );
            $this->store->save( 'run', $run, 86400 );
            $this->store->clear( 'review' );
            $this->store->clear( 'scan' );
            return $this->present( Report::view( $run ) );
        } );
    }

    /** Checkpoint each row separately, including failures, so dependent rows still run. */
    public function step( string $ticket ): array {
        return RunLock::execute( $ticket, function () use ( $ticket ): array {
            $run = $this->store->requireTicket( 'run', $ticket );
            if ( $run['done'] ) {
                return $this->present( Report::view( $run ) );
            }
            $this->store->save( 'working', [ $ticket, $run['processed'] ], 120 );
            try {
                return $this->advance( $run, $ticket );
            } finally {
                $this->store->clear( 'working' );
            }
        } );
    }

    /** Advance exactly one item while the site lock and observable working marker are held. */
    private function advance( array $run, string $ticket ): array {
        [ $id, $n ] = $run['pending'][ $run['processed'] ];
        $item = $this->store->read( 'items_' . $ticket )[ $id ][ $n ] ?? null;
        if ( ! $item ) {
            throw new AjaxFailure( 'Import data expired. Scan again.' );
        }
        [ $record, $row ] = $item;
        $type = $this->types[ $id ];
        $attempt = $row + [ 'attempt' => $ticket . ':' . $id . ':' . $n ];
        try {
            // A crash after the write but before the checkpoint must never create a second post.
            $now = Planner::compare( $type, new Dataset( [ $n => $record ] ), $this->scopes[ $id ] )['rows'][0];
            $saved = RowReceipt::recover( $attempt, $now );
            if ( $saved ) {
                $outcome = $saved;
            } elseif ( 'unchanged' === $now['status'] ) {
                $outcome = [ 'status' => 'skipped', 'reason' => 'Already saved.' ];
            } elseif ( $now !== $row ) {
                $outcome = [ 'status' => 'failed', 'reason' => 'Record changed during import. Scan again.' ];
            } else {
                $outcome = ( $this->write )( $type, $record, $attempt );
            }
        } catch ( Throwable $error ) {
            $outcome = [ 'status' => 'failed', 'reason' => $error->getMessage() ?: 'Could not save this record.' ];
        }
        $part = &$run['sections'][ $id ];
        $part['rows'][ $n ] = $outcome + $part['rows'][ $n ];
        ++$part['totals'][ $outcome['status'] ];
        ++$part['processed'];
        unset( $part );
        $run['done'] = ++$run['processed'] === count( $run['pending'] );
        $this->store->save( 'run', $run, 86400 );
        RowReceipt::clear( $attempt );
        $result = $this->present( Report::view( $run ) );
        if ( $run['done'] ) {
            $this->history->save( 'last', $result, 86400 );
            $this->store->clear( 'items_' . $ticket );
        }
        return $result;
    }
}
