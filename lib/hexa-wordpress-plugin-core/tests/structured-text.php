<?php
/** CLI test for a page read as a signed-out visitor and written as structured text. */
use Hexa\PluginCore\KnowledgeSources\{StructuredText,VisitorContent};

if ( PHP_SAPI !== 'cli' || defined( 'ABSPATH' ) ) { exit; }
require dirname( __DIR__ ) . '/src/PublicComponents/ElementorVisitorHtml.php';
require dirname( __DIR__ ) . '/src/KnowledgeSources/StructuredText.php';
require dirname( __DIR__ ) . '/src/KnowledgeSources/VisitorContent.php';

/** Isolated WordPress post data. */
final class WP_Post {
    public string $post_password = '';
    public string $post_status = 'publish';
    /** Hold one post. */
    public function __construct( public int $ID, public string $post_content, public string $post_type = 'page' ) {}
}
$GLOBALS['filters'] = [];
$GLOBALS['user']    = 7;
/** Keep filters the way WordPress does, by name. */
function add_filter( $hook, $filter ) { $GLOBALS['filters'][ $hook ] = $filter; }
/** Forget a filter. */
function remove_filter( $hook ) { unset( $GLOBALS['filters'][ $hook ] ); }
/** Only post 5 is built with Elementor. */
function get_post_meta( $id ) { return in_array( $id, [ 5, 6 ], true ) ? 'builder' : ''; }
/** Post 40 is a published pattern and post 41 a draft of one. */
function get_post( $id ) {
    $post = new WP_Post( $id, 40 === $id ? '<p>Shared note.</p>' : '<p>Draft note.</p>', 'wp_block' );
    $post->post_status = 41 === $id ? 'draft' : 'publish';
    return $post;
}
/** The one registered shortcode encloses text that is not for everyone. */
function strip_shortcodes( $text ) { return preg_replace( '~\[members\].*?\[/members\]~s', '', $text ); }
/** Blocks are marked by comments. */
function has_blocks( $text ) { return str_contains( $text, '<!-- wp:' ); }
/** Two breaks make a paragraph. */
function wpautop( $text ) { return '<p>' . implode( '</p><p>', preg_split( '/\n\s*\n/', $text ) ) . '</p>'; }
/** Read the signed-in user. */
function get_current_user_id() { return $GLOBALS['user']; }
/** Change the signed-in user. */
function wp_set_current_user( $id ) { $GLOBALS['user'] = $id; }
/** Fail explicitly on servers where assertions are disabled. */
function check_text( $condition, $label ) {
    if ( ! $condition ) { throw new RuntimeException( $label ); }
    echo "PASS $label\n";
}
/** Stand in for Elementor: it draws the elements the filter leaves, and post 6 breaks. */
final class Elementor_Stand_In {
    public array $seen = [];
    /** Every post is a document. */
    public function get( $id ) { return new class { /** Say yes. */ public function is_built_with_elementor() { return true; } }; }
    /** Draw the page and note who is looking and whether the cache is off. */
    public function get_builder_content_for_display( $id ) {
        if ( 6 === $id ) { throw new Error( 'broken widget' ); }
        $this->seen = [ 'user' => $GLOBALS['user'], 'cache' => $GLOBALS['filters']['pre_option_elementor_element_cache_ttl'](), 'shortcode' => $GLOBALS['filters']['pre_do_shortcode_tag'](), 'admin' => $GLOBALS['filters']['wp_doing_ajax']() ];
        $draw = function ( array $elements ) use ( &$draw ) {
            return implode( '', array_map( fn( $one ) => ( $one['html'] ?? '' ) . $draw( $one['elements'] ?? [] ), $elements ) );
        };
        return $draw( $GLOBALS['filters']['elementor/frontend/builder_content_data']( [
            [ 'elType' => 'container', 'elements' => [
                [ 'widgetType' => 'heading', 'html' => '<div class="elementor-widget-container"><h2 class="elementor-heading-title">Areas we serve</h2></div>' ],
                [ 'widgetType' => 'nav-menu', 'html' => '<p>Home Shop</p>' ], [ 'widgetType' => 'eael-gravity-form', 'html' => '<p>Your name</p>' ],
                [ 'widgetType' => 'loop-grid', 'html' => '<p>Newest post</p>' ], [ 'widgetType' => 'shortcode', 'html' => '<p>[x]</p>' ],
                [ 'widgetType' => 'price-list', 'html' => '<p>One visit $25</p>' ],
                [ 'widgetType' => 'button', 'html' => '<div class="elementor-button-wrapper"><a class="elementor-button" href="/c"><span>Contact us today!</span></a></div>' ],
            ] ],
        ] ) );
    }
}
$stand_in = new Elementor_Stand_In();
eval( 'namespace Elementor; final class Plugin { public static $instance; }' );
\Elementor\Plugin::$instance = (object) [ 'documents' => $stand_in, 'frontend' => $stand_in ];

$html = '<nav><a href="/">Home</a> » Prices</nav><h1>Visits &amp; prices</h1><p>We open<br>at nine.</p><p>Older page.<br><br>Next part.</p><div class="breadcrumbs">Home</div>'
    . '<h3>What <em>you</em> get</h3><ul><li><p>Tea</p></li><li>Cake<ul><li>Apple</li></ul></li><li> </li></ul><ol><li>First</li></ol><script>x()</script><style>p{}</style>'
    . '<table><tr><th>Visit</th><th>Price</th><th>Time</th></tr><tr><td>One</td><td>$25</td><td>1 hour</td></tr></table><table><tr><td>Parking:</td><td>free</td></tr></table>'
    . '<aside><p>Please bring your card.</p></aside><form><label>Name</label><input></form><a class="wp-block-button__link">Book now</a><a class="btn">Call (704) 555-0142</a>'
    . '<blockquote><p>Lovely.</p><footer>Ann</footer></blockquote><p>Lasts &lt;5 days</p><p>»</p><div>3</div>';
check_text( StructuredText::from_html( $html ) === implode( "\n\n", [ '# Visits & prices', 'We open at nine.', 'Older page.', 'Next part.', '### What you get', "- Tea\n- Cake\n- Apple\n- First\n- Visit: One | Price: $25 | Time: 1 hour\n- Parking: free",
    'Please bring your card.', 'Call (704) 555-0142', 'Lovely.', 'Ann', 'Lasts < 5 days' ] ), 'headings, paragraphs, lists and table rows keep their shape and furniture stays out' );
$twice = '<div class="elementor-tab-title">Parking</div><div class="elementor-tab-title">Pets</div><div class="elementor-tab-title">Parking</div><p>Free.</p><div class="elementor-tab-title">Pets</div><p>Small ones.</p>'
    . str_repeat( '<p>A block that is drawn once for desktops and once for phones.</p>', 2 );
check_text( StructuredText::from_html( $twice ) === "### Parking\n\nFree.\n\n### Pets\n\nSmall ones.\n\nA block that is drawn once for desktops and once for phones.", 'tabs and blocks that are drawn twice are written once' );
check_text( '' === StructuredText::from_html( ' ' ) && '' === StructuredText::from_html( '<form>Name</form>' ), 'nothing to read stays empty' );
check_text( StructuredText::from_html( VisitorContent::html( new WP_Post( 1, "First part.\n\n[members]Secret[/members]Second part." ) ) ) === "First part.\n\nSecond part.", 'a classic post gets its paragraphs, and a shortcode takes what it encloses with it' );
$blocks = '<!-- wp:paragraph --><p>Before.</p><!-- /wp:paragraph --><!-- wp:block {"ref":40} /--><!-- wp:block {"ref":41} /--><!-- wp:latest-posts /-->';
check_text( StructuredText::from_html( VisitorContent::html( new WP_Post( 2, $blocks ) ) ) === "Before.\n\nShared note.", 'a published pattern is read in its place, a draft is not' );
check_text( StructuredText::from_html( VisitorContent::html( new WP_Post( 5, 'stored' ) ) ) === "## Areas we serve\n\nOne visit $25", 'an Elementor page is read as drawn, without menus, forms, lists of posts, shortcodes and buttons' );
check_text( $stand_in->seen === [ 'user' => 0, 'cache' => 'disable', 'shortcode' => '', 'admin' => false ] && 7 === $GLOBALS['user'] && [] === $GLOBALS['filters'], 'it is drawn for a signed-out visitor outside the cache, and everything is put back' );
check_text( StructuredText::from_html( VisitorContent::html( new WP_Post( 6, '<p>Stored text.</p>' ) ) ) === 'Stored text.' && 7 === $GLOBALS['user'] && [] === $GLOBALS['filters'], 'a page that cannot be drawn is read from its stored text' );
