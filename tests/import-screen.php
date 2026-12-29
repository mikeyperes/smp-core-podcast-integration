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
    check( str_contains( $panel, 'Renderer::field' ) && str_contains( $js, "phase: 'publication'" )
        && str_contains( $js, 'savePublication(event.target)' ), 'New record choice saves through Core without submitting the settings form' );
    check( strpos( $js, 'image.height = 240' ) < strpos( $js, 'image.src = photo' )
        && str_contains( $js, 'resultLink(panel, size.url)' ) && str_contains( $js, "'No image'" ),
        'Readable image frame reserves space and lists size links or No image' );
    $css = file_get_contents( $root . '/assets/admin.css' );
    check( str_contains( $js, 'asset.provider' ) && str_contains( $js, 'choice.provider' )
        && str_contains( $js, "scanText('strong', reply.provider)" ), 'Results, scan and Test identify the image provider' );
    check( str_contains( $js, 'full.append(image)' ) && str_contains( $css, '.smp-photo-link::after { content: none;' )
        && str_contains( $css, '[data-smp-image-test] { width: auto; align-self: flex-start;' ),
        'Photo remains clickable without an arrow and Test stays compact' );
    // The live and saved views share disclosure and placement rules.
    check( str_contains( $js, 'if (finished) item.open = true;' ) && str_contains( $js, 'fold.open = true;' )
        && ! str_contains( $js, 'fold.open = false;' ), 'Last import and finished receipts start expanded' );
    check( str_contains( $panel, 'class="smp-import-stage"' ) && strpos( $panel, 'data-smp-actions="review"' ) < strpos( $panel, 'data-smp-rows' )
        && strpos( $panel, 'TaskRunner::progress' ) < strpos( $panel, 'data-smp-rows' ),
        'Review, confirmation and progress share one stage above the record list' );
    check( ! str_contains( $js, 'item.scrollIntoView' ) && str_contains( $js, 'keepPlace(panel, () => updateRun(' )
        && str_contains( $js, "if (action === 'scan') {" . "\n            state.renderedRun = null;" ),
        'Only a fresh scan hides the list and no step forces the working row into view' );
} )();
