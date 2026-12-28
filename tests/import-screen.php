<?php
/** Guard accessible inline selection and the secondary controls in the settings panel. */
( static function (): void {
    $root = dirname( __DIR__ );
    $js = file_get_contents( $root . '/assets/admin.js' );
    $panel = file_get_contents( $root . '/src/Admin/ScanPanel.php' );
    check( str_contains( $js, "item.querySelector('.smp-scan-line').prepend(checkbox)" ) &&
        str_contains( $js, "checkbox.setAttribute('aria-label'" ) && ! str_contains( $js, 'label.append(checkbox' ),
        'Selection is inline with an accessible name' );
    check( str_contains( $panel, "'new', 'changed', 'clear', 'back'" ) && str_contains( $panel, "'hpc-button secondary'" ),
        'Bulk helpers use secondary Core buttons' );
} )();
