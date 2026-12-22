<?php
/**
 * Tests for the skin registry, the shared "parts" layout and the Minimal skin.
 *
 * @package NaxolabsOrderBump
 */

require_once __DIR__ . '/helpers/class-naxoorbu-test-store.php';
require_once __DIR__ . '/helpers/class-naxoorbu-skin-cases.php';

class Test_Skins_Registry extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();
        Naxoorbu_Test_Store::create();
        Naxoorbu_Test_Store::create_bump( [ 'id' => Naxoorbu_Skin_Cases::BUMP, 'title' => 'Skins', 'status' => 'publish', 'meta' => [] ] );
    }

    public function tear_down() {
        WC()->cart->empty_cart();
        remove_all_filters( 'naxoorbu_skins' );
        remove_all_filters( 'naxoorbu_skin_parts' );
        parent::tear_down();
    }

    /** Test: the free plugin has three skins; extensions add theirs, also in the way Pro 1.0.0 does. */
    public function test_registry() {
        $this->assertSame( [ 'skin1', 'skin2', 'minimal' ], array_keys( Naxoorbu_Skins::registry() ) );
        foreach ( Naxoorbu_Skins::registry() as $skin ) {
            $this->assertFileExists( str_replace( NAXOORBU_URL, NAXOORBU_PATH, $skin['thumb'] ) );
        }

        $add = function ( $skins ) { return array_merge( $skins, [ 'skin3' ] ); };
        add_filter( 'naxoorbu_allowed_skins', $add );
        $this->assertContains( 'skin3', Naxoorbu_Skins::allowed() );
        $this->assertSame( 'Skin 3', Naxoorbu_Skins::label( 'skin3' ) );
        $this->assertSame( 'skin2', Naxoorbu_Skins::layout( 'skin3' ) );
        remove_filter( 'naxoorbu_allowed_skins', $add );

        add_filter( 'naxoorbu_skins', function ( $skins ) {
            return $skins + [ 'my_skin' => [ 'label' => 'Mine', 'layout' => 'parts', 'colors' => [], 'preset' => [ 'control' => 'button', 'accent' => '#facc15' ] ] ];
        } );
        $parts = Naxoorbu_Skins::parts( 0, [ 'skin' => 'my_skin' ] );
        $this->assertContains( 'naxoorbu-control-button', $parts['classes'] );
        $this->assertSame( '#111827', $parts['vars']['--naxoorbu-accent-text'], 'Dark text on a light button.' );
        $this->assertSame( [ 'add' => 'Add', 'added' => 'Added', 'badge' => '', 'details' => '' ], $parts['labels'] );
    }

    /** Test: only values from the schema get through. */
    public function test_clean_preset() {
        $clean = Naxoorbu_Skins::clean_preset( [ 'media' => 'everywhere', 'padding' => 500, 'gap' => '4', 'bg' => 'red;}', 'accent' => '#ABC', 'title_weight' => 700, 'add_label' => '<b>Buy</b> ' . str_repeat( 'x', 50 ), 'css' => 'x', 'radius' => [ 1 ] ] );
        $this->assertSame( array_keys( Naxoorbu_Skins::preset_schema() ), array_keys( $clean ) );
        $this->assertSame( [ 'left', 32, 4, '#ffffff', '#ABC', '700', 8 ], [ $clean['media'], $clean['padding'], $clean['gap'], $clean['bg'], $clean['accent'], $clean['title_weight'], $clean['radius'] ] );
        $this->assertSame( 30, strlen( $clean['add_label'] ) );
        $this->assertStringStartsWith( 'Buy x', $clean['add_label'] );
    }

    /** Test: a filter cannot break out of the style attribute. */
    public function test_filtered_parts_are_checked() {
        add_filter( 'naxoorbu_skin_parts', function ( $parts ) {
            $parts['vars']['--naxoorbu-bg']  = 'red;background:url(x)';
            $parts['vars']['--naxoorbu-gap'] = '20px';
            $parts['vars']['color']          = 'red';
            $parts['classes'][]              = 'my-class"';
            return $parts;
        } );
        $parts = Naxoorbu_Skins::parts( 0, [ 'skin' => 'minimal' ] );
        $this->assertArrayNotHasKey( '--naxoorbu-bg', $parts['vars'] );
        $this->assertArrayNotHasKey( 'color', $parts['vars'] );
        $this->assertSame( '20px', $parts['vars']['--naxoorbu-gap'] );
        $this->assertContains( 'my-class', $parts['classes'] );
    }

    /** Test: Minimal takes the colors and the image position of the bump. */
    public function test_minimal_settings() {
        $clean = Naxoorbu_Admin::sanitize_settings( [ 'skin' => 'minimal', 'minimal_accent_color' => '#00aa00', 'image_position' => 'right' ] );
        $this->assertSame( [ 'minimal', '#ffffff', '#1f2937', '#00aa00' ], [ $clean['skin'], $clean['minimal_bg_color'], $clean['minimal_text_color'], $clean['minimal_accent_color'] ] );

        $this->assertSame( [ 'skin' => 'minimal', 'layout' => 'parts', 'bg_color' => '#ffffff', 'text_color' => '#1f2937' ], Naxoorbu_Frontend::get_skin_style( $clean ) );
        $parts = Naxoorbu_Skins::parts( 0, $clean );
        $this->assertContains( 'naxoorbu-media-right', $parts['classes'] );
        $this->assertSame( '#00aa00', $parts['vars']['--naxoorbu-added-border'] );
        $this->assertSame( '56px', $parts['vars']['--naxoorbu-media-size'] );
        $this->assertSame( '120px', Naxoorbu_Skins::parts( 0, [ 'image_width' => 120 ] + $clean )['vars']['--naxoorbu-media-size'] );
    }

    /** Test: the markup, on the classic checkout and the data of the block checkout. */
    public function test_minimal_markup() {
        $html   = Naxoorbu_Skin_Cases::html( 'minimal' );
        $result = Naxoorbu_Test_Store::compare( __DIR__ . '/fixtures/frozen/minimal.html', $html );
        $this->assertSame( $result['expected'], $result['actual'] );
        $this->assertSame( [], Naxoorbu_Skin_Cases::blocks_differences( __DIR__ . '/fixtures/frozen/minimal-blocks.json', Naxoorbu_Skin_Cases::blocks_data( 'minimal' ) ) );

        // Names that customers' CSS, frontend.js and Pro's A/B test rely on.
        ob_start();
        Naxoorbu_Frontend::render_bump_list( [ [ 'id' => Naxoorbu_Skin_Cases::BUMP, 'meta' => Naxoorbu_Skin_Cases::all( 'minimal' )['image left, badge 1, text 1']['meta'] ] ] );
        $raw = ob_get_clean();
        foreach ( [ 'class="naxoorbu-bump-wrap ', '<span class="naxoorbu-bump-headline-text">', '<div class="naxoorbu-bump-badge">', '<div class="naxoorbu-bump-description">', '<span class="naxoorbu-price-final">', '<img ', 'class="naxoorbu-bump-checkbox"' ] as $needle ) {
            $this->assertStringContainsString( $needle, $raw );
        }
        $this->assertSame( 1, preg_match( '/<label class="naxoorbu-part-title" for="([^"]+)"/', $raw, $for ) );
        $this->assertStringContainsString( 'id="' . $for[1] . '"', $raw, 'The title is the label of the checkbox.' );
    }

    /** Test: both checkouts have the same elements in the same order. */
    public function test_same_structure_in_php_and_js() {
        $names = function ( $code ) {
            preg_match_all( '/naxoorbu-(?:part-[a-z-]+|bump-(?:badge|headline-text|description|prices|checkbox|checkmark)|price-(?:orig|final))(?=[\'"])/', $code, $found );
            sort( $found[0] ); // The JavaScript is not written in the order it prints.
            return $found[0];
        };
        add_filter( 'naxoorbu_skin_parts', function ( $parts ) { // Every optional part on.
            $parts['labels']['details'] = 'Details';
            return $parts;
        } );
        ob_start();
        Naxoorbu_Frontend::render_bump_list( [ [ 'id' => Naxoorbu_Skin_Cases::BUMP, 'meta' => Naxoorbu_Skin_Cases::all( 'minimal' )['image left, badge 1, text 1']['meta'] ] ] );
        $php = $names( ob_get_clean() );

        $js = file_get_contents( NAXOORBU_PATH . 'frontend/js/blocks-checkout.js' );
        $js = substr( $js, strpos( $js, 'function PartsBump' ) );
        $this->assertSame( $php, $names( substr( $js, 0, strpos( $js, 'naxoorbu-bump-error' ) ) ) );
    }

    /** Test: the styles load with the bump styles. */
    public function test_styles() {
        Naxoorbu_Frontend::enqueue_classic_assets();
        $this->assertTrue( wp_style_is( 'naxoorbu-parts', 'enqueued' ) );
    }
}
