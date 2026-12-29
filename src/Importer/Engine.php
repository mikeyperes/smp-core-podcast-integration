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

    /** Resolve pending legacy plans and completed receipts without rewriting either store. */
    private function display( array $result ): array {
        $sections = $this->single ? [ array_key_first( $this->types ) => $result ] : $result['sections'];
        $items = null;
        // Apply the same readback to a full report and to the two rows in a step response.
        $read = function ( string $key, array $row ) use ( &$items, $result ): array {
            $type = $this->types[ $key ];
            if ( 'pending' !== $row['status'] ) {
                return RowResult::display( $type, $row );
            }
            if ( ! array_key_exists( 'id', $row ) ) {
                $items ??= $this->store->read( 'items_' . $result['token'] );
                $row['id'] = $items[ $key ][ $row['row'] ][1]['id'] ?? null;
            }
            if ( 0 === $row['id'] ) {
                $row['publication'] = \SMP\Podcast\Settings\ImportSettings::status();
            }
            return $row;
        };
        foreach ( $sections as $key => &$section ) {
            foreach ( $section['rows'] ?? [] as $index => $row ) {
                $section['rows'][ $index ] = $read( $key, $row );
            }
        }
        unset( $section );
        if ( $this->single ) {
            $result = reset( $sections );
        } else {
            $result['sections'] = $sections;
        }
        foreach ( [ 'finished', 'next' ] as $entry ) {
            if ( isset( $result[ $entry ]['row'] ) ) {
                $result[ $entry ]['row'] = $read( $result[ $entry ]['section'], $result[ $entry ]['row'] );
            }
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

    /** Rebuild only a legacy queue whose separate source snapshot has expired. */
    private function pendingItems( array $run ): array {
        // Summary: bind recovery to current source values shown before Resume.
        // Issue: legacy runs could outlive the separate transient containing their pending items.
        // Solution: check all remaining positions, labels and matches, then recheck the displayed
        // values under the lock. Never infer targets from a title or replay completed rows.
        // Test: import-recovery.php expires the pending snapshot and changes the source.
        $plans = $records = $items = [];
        foreach ( array_slice( $run['pending'], $run['processed'] ) as [ $id, $n ] ) {
            $before = $run['sections'][ $id ]['rows'][ $n ];
            if ( array_key_exists( 'id', $before ) || 'pending' !== $before['status'] ) {
                throw new AjaxFailure( 'Saved source expired. Scan again.' );
            }
            if ( ! isset( $plans[ $id ] ) ) {
                $type = $this->types[ $id ];
                $data = $this->source->read( $type );
                $plan = Planner::compare( $type, $data, $this->scopes[ $id ] );
                $plans[ $id ] = array_column( $plan['rows'], null, 'row' );
                $records[ $id ] = $data->records;
            }
            $now = $plans[ $id ][ $n ] ?? [];
            if ( ! $now || $before['label'] !== $now['label']
                || ! in_array( $now['status'], [ 'new', 'changed', 'unchanged' ], true )
                || ( $now['id'] ? $before['publication'] !== $now['publication'] : 'draft' !== $before['publication'] ) ) {
                throw new AjaxFailure( 'Pending records no longer match. Scan again.' );
            }
            $items[ $id ][ $n ] = [ $records[ $id ][ $n ], $now ];
        }
        return $items;
    }

    /** Display the current pending values without storing them or altering the checkpoint. */
    private function recoveryView( array $run ): array {
        try {
            $items = $this->pendingItems( $run );
            foreach ( $items as $id => $rows ) {
                foreach ( $rows as $n => [ $record, $plan ] ) {
                    $row = &$run['sections'][ $id ]['rows'][ $n ];
                    $mapping = $this->types[ $id ]->imagePage();
                    if ( $mapping && ! empty( $record->values[ $mapping['link'] ] ) ) {
                        $run['testLink'] ??= $record->values[ $mapping['link'] ];
                    }
                    $row['id'] = $plan['id'];
                    $row['publication'] = $plan['publication'];
                    $row['changes'] = $plan['changes'];
                    if ( ! $plan['id'] ) {
                        foreach ( $record->values as $field => $value ) {
                            if ( '' !== trim( $value ) ) {
                                $row['changes'][] = [ 'field' => $field, 'site' => '', 'source' => $value ];
                            }
                        }
                    }
                    unset( $row );
                }
            }
            $run['recovery'] = hash( 'sha256', serialize( $items ) );
        } catch ( AjaxFailure $error ) {
            $run['recoveryError'] = $error->getMessage();
        }
        return $run;
    }

    /** Restore the latest report independently of a new scan. */
    public function overview( bool $poll = false ): array {
        $run = $this->store->read( 'run' );
        $sections = [];
        foreach ( $this->types as $id => $type ) {
            $sections[ $id ] = [ 'source' => $this->description( $type ) ];
        }
        $last = $this->history->read( 'last' );
        if ( $run && ! $run['done'] ) {
            if ( ! $poll && ! $this->store->read( 'items_' . $run['token'] ) ) {
                $run = $this->recoveryView( $run );
            }
            $last = $this->present( Report::view( $run, true ) );
            $last['working'] = $this->store->read( 'working' ) === [ $run['token'], $run['processed'] ];
        }
        $link = $last['testLink'] ?? '';
        if ( ! $poll ) {
            $scan = $this->store->read( 'scan' );
            foreach ( $scan['sections'] ?? [] as $section ) {
                foreach ( $section['rows'] as $row ) {
                    if ( ! empty( $row['imageChoice']['link'] ) ) {
                        $link = $row['imageChoice']['link'];
                        break 2;
                    }
                }
            }
        }
        return $this->present( [ 'sections' => $sections, 'testLink' => $link, 'last' => $last ? $this->display( $last ) : [] ] );
    }

    /** Read available records without turning an unreadable section into a successful empty one. */
    private function read( Structure $type ): Dataset {
        try {
            // Fingerprint the raw source before adding optional media choices.
            return $this->source->read( $type );
        } catch ( AjaxFailure $error ) {
            return new Dataset( [], $error->getMessage() );
        }
    }

    /** Use the same classification and reference lookup for scan and confirmation. */
    private function plan( string $id, Dataset $data, array $sections, array &$answers, bool $replay = false ): array {
        $type = $this->types[ $id ];
        try {
            $plan = Planner::compare( $type, $data, $this->scopes[ $id ], answers: $answers, replay: $replay );
            return Dependencies::annotate( $type, $data, $plan, $this->types, $sections );
        } catch ( AjaxFailure $error ) {
            return Planner::compare( $type, new Dataset( [], $error->getMessage() ), $this->scopes[ $id ] );
        }
    }

    /** A browser can advance one read per request, but cannot choose or omit a section. */
    public function scan( bool $incremental = false, string $ticket = '' ): array {
        $scan = $ticket ? $this->store->requireTicket( 'reading', $ticket )
            : [ 'token' => bin2hex( random_bytes( 16 ) ), 'sections' => [], 'digests' => [] ];
        $scan['answers'] ??= [];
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
            $scan['sections'][ $id ] = $this->plan( $id, $data, $scan['sections'], $scan['answers'] ) + [ 'source' => $this->description( $type ) ];
            if ( $incremental && count( $scan['sections'] ) < count( $this->types ) ) {
                $this->store->save( 'reading', $scan );
                return [ 'token' => $scan['token'], 'done' => false ];
            }
        }
        $this->store->save( 'scan', $scan );
        $this->store->clear( 'reading' );
        unset( $scan['digests'], $scan['answers'] );
        return $this->present( $scan + [ 'done' => true, 'selected' => array_keys( Dependencies::eligible( $scan['sections'] ) ) ] );
    }

    /** Rebuild the selected set from the stored preview, including required targets. */
    public function review( string $token, array $keys ): array {
        $scan = $this->store->requireTicket( 'scan', $token );
        if ( $this->single ) {
            $keys = array_map( fn( $n ) => array_key_first( $this->types ) . ':' . $n, $keys );
        }
        // A saved status change leaves the scan and its selected record identities valid.
        foreach ( $scan['sections'] as &$part ) {
            foreach ( $part['rows'] as &$candidate ) {
                if ( 'new' === $candidate['status'] ) {
                    $candidate['publication'] = \SMP\Podcast\Settings\ImportSettings::status();
                }
            }
            unset( $candidate );
        }
        unset( $part );
        $this->store->save( 'scan', $scan );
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
            $scan['answers'] ??= [];
            foreach ( $this->types as $id => $type ) {
                $data = $this->read( $type );
                if ( $data->fingerprint() !== $scan['digests'][ $id ] ) {
                    throw new AjaxFailure( 'Source changed. Scan again.' );
                }
                $section = $this->plan( $id, $data, $sections, $scan['answers'], true ) + [ 'source' => $scan['sections'][ $id ]['source'] ];
                // A status-only save between review and confirmation does not change the site match.
                foreach ( $scan['sections'][ $id ]['rows'] as $index => $prior ) {
                    if ( 'new' === $prior['status'] && 'new' === ( $section['rows'][ $index ]['status'] ?? '' ) ) {
                        $scan['sections'][ $id ]['rows'][ $index ]['publication'] = $section['rows'][ $index ]['publication'];
                    }
                }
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
            return $this->display( $this->present( Report::view( $run ) ) );
        } );
    }

    /** Checkpoint each row separately, including failures, so dependent rows still run. */
    public function step( string $ticket, string $recovery = '' ): array {
        return RunLock::execute( $ticket, function () use ( $ticket, $recovery ): array {
            $run = $this->store->requireTicket( 'run', $ticket );
            if ( $run['done'] ) {
                return $this->display( $this->present( Report::view( $run ) ) );
            }
            $this->store->save( 'working', [ $ticket, $run['processed'] ], 120 );
            try {
                return $this->advance( $run, $ticket, $recovery );
            } finally {
                $this->store->clear( 'working' );
            }
        } );
    }

    /** Advance exactly one item while the site lock and observable working marker are held. */
    private function advance( array $run, string $ticket, string $recovery ): array {
        [ $id, $n ] = $run['pending'][ $run['processed'] ];
        $items = $this->store->read( 'items_' . $ticket );
        if ( ! $items && $recovery ) {
            $items = $this->pendingItems( $run );
            if ( ! hash_equals( hash( 'sha256', serialize( $items ) ), $recovery ) ) {
                throw new AjaxFailure( 'Pending data changed. Reload and review it before resuming.' );
            }
            $this->store->save( 'items_' . $ticket, $items, 86400 );
        }
        $item = $items[ $id ][ $n ] ?? null;
        if ( ! $item ) {
            throw new AjaxFailure( 'Import data expired. Scan again.' );
        }
        [ $record, $row ] = $item;
        $type = $this->types[ $id ];
        // Summary: honor the current setting for pending creations only.
        // Issue: a draft plan saved before the upgrade conflicted with Published on Resume.
        // Solution: refresh only the creation status before comparing all other confirmed values.
        // Test: import-engine.php resumes after switching from Draft to Published.
        if ( ! $row['id'] ) {
            $row['publication'] = $type->status( $record->values );
        }
        $attempt = $row + [ 'attempt' => $ticket . ':' . $id . ':' . $n ];
        try {
            // A crash after the write but before the checkpoint must never create a second post.
            $now = Planner::compare( $type, new Dataset( [ $n => $record ] ), $this->scopes[ $id ] )['rows'][0];
            $saved = RowReceipt::recover( $attempt, $now );
            if ( $saved ) {
                $outcome = $saved;
            } elseif ( 'unchanged' === $now['status'] ) {
                $outcome = [ 'status' => 'skipped', 'id' => $now['id'], 'reason' => 'Already saved.' ];
            } elseif ( $now !== $row ) {
                $outcome = [ 'status' => 'failed', 'reason' => 'Record changed during import. Scan again.' ];
            } else {
                // Older checkpoints have no derived image. Resolve it only after the original plan passes.
                if ( ! $record->imageChoice && $type->imagePage() ) {
                    $record->prepareImage( $type, $attempt['id'] );
                    $attempt['imageChoice'] = $record->imageChoice;
                    if ( $attempt['id'] ) {
                        $fresh = Planner::compare( $type, new Dataset( [ $n => $record ] ), $this->scopes[ $id ] )['rows'][0];
                        $attempt['changes'] = $fresh['changes'];
                    }
                }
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
        // Keep the immutable reviewed items at least as long as the latest cursor, including legacy snapshots.
        if ( ! $run['done'] ) {
            $this->store->save( 'items_' . $ticket, $items, 86400 );
        }
        $this->store->save( 'run', $run, 86400 );
        RowReceipt::clear( $attempt );
        $result = $this->present( Report::view( $run ) );
        if ( $run['done'] ) {
            $this->history->save( 'last', $result, 86400 );
            $this->store->clear( 'items_' . $ticket );
        }
        return $this->display( $result );
    }
}
