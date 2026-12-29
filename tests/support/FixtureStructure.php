<?php
/** Test a third structure with a custom destination that the engine does not know. */
namespace SMP\Podcast\Tests;

use SMP\Podcast\Importer\Structures\Structure;

/** Store a numeric score as tenths while presenting a decimal to the operator. */
final class FixtureStructure extends Structure {
    /** Let tests change the dependency direction without changing the engine. */
    public function __construct( private string $id = 'ratings', private array $targets = [] ) {}

    /** Fixture fields point at whichever structure the test registers. */
    public function references(): array {
        return $this->targets;
    }

    /** Declare only portable columns. */
    public function definition(): array {
        return [ 'id' => $this->id, 'title' => 'Ratings', 'columns' => [ 'name' => true, 'score' => false, 'Cover' => false ] ];
    }

    /** Demonstrate a non-featured image stored by attachment ID. */
    public function imageFields(): array {
        return [ 'Cover' => 'cover_id' ];
    }

    /** Supply a user-facing label. */
    public function label(): string { return ucfirst( $this->id ); }

    /** Require a name on every row. */
    public function heading(): string { return 'name'; }

    /** Identify the record by normalized name. */
    public function keys( array $row ): array { return [ 'rating:' . $this->name( $row['name'] ) ]; }

    /** Isolate the fixture type. */
    protected function query(): array { return [ 'post_type' => 'rating' ]; }

    /** Read the stored display name. */
    protected function identity( \WP_Post $post ): array { return [ 'name' => $post->post_title ]; }

    /** Decode the custom representation. */
    protected function field( \WP_Post $post, string $column ): mixed {
        return 'score' === $column ? get_post_meta( $post->ID, 'tenths', true ) / 10 : $post->post_title;
    }

    /** Route the custom field through a new kind. */
    public function target( string $field ): string {
        return 'score' === $field ? 'scaled:tenths' : parent::target( $field );
    }

    /** Reject invalid scores at scan time. */
    public function validate( array $row ): string {
        return ! is_numeric( $row['score'] ) ? 'Invalid score' : parent::validate( $row );
    }

    /** Encode the score before the transaction. */
    public function prepareField( string $target, string $value ): mixed {
        return (int) round( (float) $value * 10 );
    }

    /** Own the entire custom storage operation. */
    public function writeField( int $id, string $kind, string $key, mixed $value ): void {
        if ( 'scaled' !== $kind ) {
            throw new \LogicException( 'Wrong destination' );
        }
        update_post_meta( $id, $key, $value );
    }
}
