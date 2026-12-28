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
    check( ! str_contains( $panel . $js, 'data-smp-structure' ) && ! str_contains( $panel, '<select' )
        && ! str_contains( $js, 'Ready to scan' ), 'Combined screen has no structure selector or idle status' );
    foreach ( [ 'Importer/Engine', 'Importer/Planner', 'Importer/Dependencies', 'Importer/Report', 'Admin/ImportController', 'Admin/ScanPanel' ] as $file ) {
        check( ! preg_match( '/\b(?:episodes|hosts|guests)\b/i', file_get_contents( $root . '/src/' . $file . '.php' ) ), $file . ' does not name a built-in structure' );
    }
    check( ! preg_match( '/\b(?:episodes|hosts|guests)\b/i', $js ), 'Admin script derives section names from the structures' );
} )();
