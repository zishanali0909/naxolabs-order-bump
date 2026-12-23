<?php
/**
 * Tests for Naxoorbu_Languages — bumps in stores with several languages.
 *
 * @package NaxolabsOrderBump
 */
require_once __DIR__ . '/helpers/fake-languages.php';

class Test_Languages extends WP_UnitTestCase {

    /** @var int English product, its German translation, the bump. */
    private $en, $de, $bump_id;

    public function set_up() {
        parent::set_up();
        $this->en      = $this->product( 'Gift box', 20 );
        $this->de      = $this->product( 'Geschenkbox', 20 );
        $this->bump_id = $this->bump( [
            'trigger_type' => 'all',
            'headline'     => 'Yes! Add {{product_name}}',
            'show_badge'   => 1,
            'badge_text'   => 'Special',
            'products'     => [ [ 'id' => $this->en, 'discount' => 10, 'discount_type' => 'percentage', 'qty' => 1, 'description' => '<p>Nice box</p>' ] ],
        ] );
        WC()->cart->empty_cart();
    }

    public function tear_down() {
        Naxoorbu_Fake_Languages::stop();
        WC()->cart->empty_cart();
        delete_transient( Naxoorbu_Visibility::CACHE_KEY );
        delete_option( Naxoorbu_Languages::OPTION );
        parent::tear_down();
    }

    private function product( $name, $price, $args = [] ) {
        $product = new WC_Product_Simple();
        $product->set_props( $args + [ 'name' => $name, 'regular_price' => $price, 'status' => 'publish' ] );
        return $product->save();
    }

    private function bump( $meta ) {
        $id = wp_insert_post( [ 'post_type' => 'naxoorbu_order_bump', 'post_title' => 'Bump', 'post_status' => 'publish' ] );
        update_post_meta( $id, '_naxoorbu_settings', $meta );
        delete_transient( Naxoorbu_Visibility::CACHE_KEY );
        return $id;
    }

    private function german() {
        Naxoorbu_Fake_Languages::start();
        Naxoorbu_Fake_Languages::pair( $this->en, $this->de );
        Naxoorbu_Fake_Languages::$german = [
            'bump-' . $this->bump_id . '-headline'          => 'Ja! {{product_name}} dazu <mark>jetzt</mark><script>x</script>',
            'bump-' . $this->bump_id . '-badge'             => 'Angebot <b>x</b>',
            'bump-' . $this->bump_id . '-text-' . $this->en => '<p>Schöne Box</p><script>y</script>',
        ];
        Naxoorbu_Fake_Languages::$current = 'de';
    }

    /** The bumps show on every classic checkout page, also when a block checkout is set in WooCommerce. */
    public function test_classic_page_next_to_a_block_checkout() {
        $block   = self::factory()->post->create( [ 'post_type' => 'page', 'post_content' => '<!-- wp:woocommerce/checkout /-->' ] );
        $classic = self::factory()->post->create( [ 'post_type' => 'page', 'post_content' => '[woocommerce_checkout]' ] );
        $other   = self::factory()->post->create( [ 'post_type' => 'page', 'post_content' => 'Built with a page builder' ] );
        $show    = function () {
            ob_start();
            ( new Naxoorbu_Frontend() )->render_before_payment();
            return ob_get_clean();
        };
        update_option( 'woocommerce_checkout_page_id', $block );
        foreach ( [ $classic, $other ] as $page ) {
            $this->go_to( get_permalink( $page ) );
            $this->assertStringContainsString( 'naxoorbu-bump-wrap', $show() );
        }
        $this->go_to( get_permalink( $block ) );
        $this->assertSame( '', $show() );
        add_filter( 'wp_doing_ajax', '__return_true' );
        $this->assertStringContainsString( 'naxoorbu-bump-wrap', $show(), 'WooCommerce redraws the classic checkout with AJAX' );
        remove_filter( 'wp_doing_ajax', '__return_true' );
    }

    /** AJAX requests answer in the language of the page they come from. */
    public function test_language_of_ajax_requests() {
        $url = 'https://example.org/wp-admin/admin-ajax.php';
        $this->assertSame( $url, Naxoorbu_Languages::ajax_url( $url ) );
        $this->assertSame( $url, Naxoorbu_Languages::mark_url( $url ) );
        $this->assertSame( 'wc_fragments', Naxoorbu_Languages::fragment_name( 'wc_fragments' ) );
        $this->assertSame( '', Naxoorbu_Languages::current() );

        $this->german();
        $this->assertSame( $url . '?lang=de', Naxoorbu_Languages::ajax_url( $url ) );
        $this->assertSame( '/?wc-ajax=%%endpoint%%&naxoorbu_lang=de', Naxoorbu_Languages::mark_url( '/?wc-ajax=%%endpoint%%' ) );
        $this->assertSame( 'wc_fragments_de', Naxoorbu_Languages::fragment_name( 'wc_fragments' ) );

        Naxoorbu_Fake_Languages::$current = 'en'; // As the language plugin sees the request.
        $get  = $_GET;
        $_GET = [ 'naxoorbu_lang' => 'de' ];
        $this->assertStringContainsString( 'Ja! Geschenkbox', $this->html() );
        $_GET = [ 'naxoorbu_lang' => [ 'de' ] ];
        $this->assertSame( 'en', Naxoorbu_Languages::current() );
        $_GET = $get;
        $request          = $_REQUEST;
        $_REQUEST['lang'] = 'de';
        $this->assertSame( 'en', Naxoorbu_Languages::current(), 'the address of a page counts' );
        add_filter( 'wp_doing_ajax', '__return_true' );
        $this->assertSame( 'de', Naxoorbu_Languages::current() );
        $_REQUEST['lang'] = 'xx';
        $this->assertSame( 'en', Naxoorbu_Languages::current() );
        remove_filter( 'wp_doing_ajax', '__return_true' );
        $_REQUEST = $request;
    }

    private function html() {
        ob_start();
        Naxoorbu_Frontend::render_bump_list( Naxoorbu_Visibility::get_published_bumps() );
        return ob_get_clean();
    }

    private function block_data() {
        $method = new ReflectionMethod( 'Naxoorbu_Blocks_Integration', 'get_bumps_data' );
        $method->setAccessible( true );
        return $method->invoke( new Naxoorbu_Blocks_Integration() )['bumps'];
    }

    private function cart_products() {
        return array_values( array_map( function ( $item ) { return [ (int) $item['product_id'], (int) ( $item['naxoorbu_bump_id'] ?? 0 ) ]; }, WC()->cart->get_cart() ) );
    }

    /** Test: without a language plugin nothing changes, and nothing is looked up. */
    public function test_without_a_language_plugin() {
        global $wpdb;
        $this->assertFalse( Naxoorbu_Languages::is_active() );
        $this->assertSame( '', Naxoorbu_Languages::plugin_name() );
        $meta   = get_post_meta( $this->bump_id, '_naxoorbu_settings', true );
        $before = $wpdb->num_queries;
        $this->assertSame( $this->de, Naxoorbu_Languages::original_id( $this->de ) );
        $this->assertSame( $this->de, Naxoorbu_Languages::translated_id( $this->de ) );
        $this->assertSame( [ $this->de ], Naxoorbu_Languages::all_ids( $this->de ) );
        $this->assertSame( [ 5, 7 ], Naxoorbu_Languages::original_ids( [ '5', 7 ] ) );
        $this->assertFalse( Naxoorbu_Languages::is_same( $this->en, $this->de ) );
        $this->assertSame( $meta, Naxoorbu_Languages::translate_bump( $this->bump_id, $meta ) );
        $this->assertSame( $meta['products'][0], Naxoorbu_Languages::translate_offer( $this->bump_id, $meta['products'][0] ) );
        $this->assertSame( $meta['products'], Naxoorbu_Languages::translate_products( $meta['products'] ) );
        $this->assertSame( 0, Naxoorbu_Languages::register_all() );
        $this->assertSame( $before, $wpdb->num_queries );
        $this->assertFalse( get_option( Naxoorbu_Languages::OPTION ) );

        Naxoorbu_Cart::add_bump_product( $this->en, 1, $this->bump_id );
        $item = current( WC()->cart->get_cart() );
        $this->assertSame( [ 'bump_id' => $this->bump_id ], Naxoorbu_Cart::get_store_api_cart_item_data( $item ) );
        $this->assertSame( [ $this->bump_id . ':' . $this->en ], Naxoorbu_Cart::get_bump_items() );
        $this->assertSame( [ $this->en ], Naxoorbu_Cart::get_store_api_cart_data()['visible_products'][0]['product_ids'] );
    }

    /** Test: a German shopper sees German texts and the German product, on both checkouts. */
    public function test_shown_in_the_shoppers_language() {
        $this->german();
        $html = $this->html();
        $this->assertStringContainsString( 'data-product-id="' . $this->de . '"', $html );
        $this->assertStringContainsString( 'Ja! Geschenkbox dazu <mark>jetzt</mark>', $html );
        $this->assertStringContainsString( 'Schöne Box', $html );
        $this->assertStringContainsString( 'Angebot', $html );
        $this->assertStringNotContainsString( '<script', $html );
        $this->assertStringNotContainsString( 'Nice box', $html );

        $bump = $this->block_data()[0];
        // Before WordPress 7.2 the text inside a removed script tag stays, as harmless text.
        $this->assertMatchesRegularExpression( '~^Ja! \{\{product_name\}\} dazu <mark>jetzt</mark>x?$~', $bump['headline'] );
        $this->assertSame( 'Angebot x', $bump['badge_text'] );
        $this->assertSame( $this->de, $bump['products'][0]['id'] );
        $this->assertSame( 'Geschenkbox', $bump['products'][0]['name'] );
        $this->assertStringContainsString( 'Schöne Box', $bump['products'][0]['description'] );

        Naxoorbu_Fake_Languages::$current = 'en';
        $html = $this->html();
        $this->assertStringContainsString( 'Yes! Add Gift box', $html );
        $this->assertStringContainsString( 'Nice box', $html );
    }

    /** Test: what has no translation shows as the owner wrote it; an unpublished translation is not offered. */
    public function test_missing_translations() {
        $this->german();
        Naxoorbu_Fake_Languages::$german = [ 'bump-' . $this->bump_id . '-headline' => '  ' ];
        wp_update_post( [ 'ID' => $this->de, 'post_status' => 'draft' ] );
        Naxoorbu_Languages::forget();
        $html = $this->html();
        $this->assertStringContainsString( 'Yes! Add Gift box', $html );
        $this->assertStringContainsString( 'data-product-id="' . $this->en . '"', $html );
        $this->assertStringContainsString( 'Special', $html );
    }

    /** Test: the discount, the tick and unticking hold while the shopper changes the language. */
    public function test_cart_across_languages() {
        $this->german();
        $added = Naxoorbu_Cart::add_bump_product( $this->de, 1, $this->bump_id );
        $this->assertTrue( $added['added'] );
        $this->assertSame( [ [ $this->de, $this->bump_id ] ], $this->cart_products() );
        WC()->cart->calculate_totals();
        $this->assertEqualsWithDelta( 18.0, (float) WC()->cart->get_subtotal(), 0.001 );

        Naxoorbu_Fake_Languages::$current = 'en';
        $this->assertStringContainsString( 'naxoorbu-bump-is-added', $this->html() );
        $this->assertTrue( Naxoorbu_Cart::add_bump_product( $this->en, 1, $this->bump_id )['already'] );
        $this->assertEqualsCanonicalizing( [ $this->bump_id . ':' . $this->en, $this->bump_id . ':' . $this->de ], Naxoorbu_Cart::get_bump_items() );
        $this->assertEqualsCanonicalizing( [ $this->en, $this->de ], Naxoorbu_Cart::get_store_api_cart_item_data( current( WC()->cart->get_cart() ) )['offer_ids'] );
        $this->assertEqualsCanonicalizing( [ $this->en, $this->de ], Naxoorbu_Cart::get_store_api_cart_data()['visible_products'][0]['product_ids'] );
        Naxoorbu_Cart::validate_cart_items();
        $this->assertCount( 1, WC()->cart->get_cart() );
        $this->assertSame( 0, wc_notice_count( 'error' ) );
        $this->assertSame( 3, Naxoorbu_Cart::update_bump_quantity( $this->en, 3, $this->bump_id ) );
        $this->assertTrue( Naxoorbu_Cart::remove_bump_product( $this->en, $this->bump_id ) );
        $this->assertCount( 0, WC()->cart->get_cart() );
    }

    /** Test: a request in another language than the page, and one without the bump's ID (old cached scripts). */
    public function test_request_in_another_language() {
        $this->german();
        Naxoorbu_Fake_Languages::$current = 'en';
        $this->assertTrue( Naxoorbu_Cart::add_bump_product( $this->de )['added'] );
        $this->assertSame( [ [ $this->de, $this->bump_id ] ], $this->cart_products() );
        $this->assertSame( 10.0, current( WC()->cart->get_cart() )['naxoorbu_discount'] );
    }

    /** Test: the blocks' requests name the language of the page, and the server takes it from there. */
    public function test_requests_of_the_blocks() {
        $core = wp_scripts()->get_data( 'wp-api-fetch', 'after' );
        Naxoorbu_Languages::mark_block_requests();
        $this->assertStringNotContainsString( 'X-Naxoorbu-Lang', $this->api_fetch(), 'One language: nothing is added.' );

        $this->german();
        Naxoorbu_Languages::mark_block_requests();
        $this->assertStringContainsString( '{"X-Naxoorbu-Lang":"de"}', $this->api_fetch() );
        wp_scripts()->add_data( 'wp-api-fetch', 'after', $core );

        Naxoorbu_Fake_Languages::$current = 'en';
        $this->assertSame( 'en', Naxoorbu_Languages::current() );
        $_SERVER['HTTP_X_NAXOORBU_LANG'] = 'de';
        $this->assertSame( 'de', Naxoorbu_Languages::current() );
        $_SERVER['HTTP_X_NAXOORBU_LANG'] = 'xx<script>';
        $this->assertSame( 'en', Naxoorbu_Languages::current(), 'Only languages of the store.' );
        unset( $_SERVER['HTTP_X_NAXOORBU_LANG'] );
    }

    private function api_fetch() {
        return implode( "\n", array_filter( (array) wp_scripts()->get_data( 'wp-api-fetch', 'after' ) ) );
    }

    /** Test: a product the shopper has in another language is not offered again. */
    public function test_already_in_the_cart_in_another_language() {
        $this->german();
        WC()->cart->add_to_cart( $this->en );
        $this->assertStringNotContainsString( 'naxoorbu-bump-wrap', $this->html() );
        $this->assertSame( 'already_in_cart', Naxoorbu_Cart::add_bump_product( $this->de, 1, $this->bump_id )->get_error_code() );
        $this->assertCount( 1, WC()->cart->get_cart() );
    }

    /** Test: rules on products and categories hold in every language, whichever the owner picked. */
    public function test_rules_and_replace() {
        $cats = [ self::factory()->term->create( [ 'taxonomy' => 'product_cat' ] ), self::factory()->term->create( [ 'taxonomy' => 'product_cat' ] ) ];
        $tea  = [ $this->product( 'Tea', 5, [ 'category_ids' => [ $cats[0] ] ] ), $this->product( 'Tee', 5, [ 'category_ids' => [ $cats[1] ] ] ) ];
        $this->german();
        Naxoorbu_Fake_Languages::pair( $tea[0], $tea[1] );
        Naxoorbu_Fake_Languages::pair( $cats[0], $cats[1] );

        foreach ( [ 0, 1 ] as $picked ) {
            foreach ( [ 0, 1 ] as $in_cart ) {
                WC()->cart->empty_cart();
                foreach ( [ [ 'trigger_type' => 'specific_product', 'trigger_products' => [ $tea[ $picked ] ] ], [ 'trigger_type' => 'category', 'trigger_categories' => [ $cats[ $picked ] ] ] ] as $rule ) {
                    WC()->cart->empty_cart();
                    $this->assertFalse( Naxoorbu_Visibility::check_trigger( $rule ) );
                    $key = WC()->cart->add_to_cart( $tea[ $in_cart ] );
                    $this->assertTrue( Naxoorbu_Visibility::check_trigger( $rule ), $rule['trigger_type'] . " $picked $in_cart" );
                    $this->assertSame( [ $key ], Naxoorbu_Cart::items_to_replace( $rule ) );
                }
            }
        }
    }

    /** Test: a saved bump registers its texts; bumps saved before are registered once, on our screens only. */
    public function test_registering() {
        $this->german();
        $names = [ 'bump-' . $this->bump_id . '-headline', 'bump-' . $this->bump_id . '-badge', 'bump-' . $this->bump_id . '-text-' . $this->en ];

        Naxoorbu_Languages::register_once( 'toplevel_page_naxolabs-order-bump' );
        $this->assertSame( [], Naxoorbu_Fake_Languages::$texts, 'Only for store managers' );
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        wp_get_current_user()->add_cap( 'manage_woocommerce' );
        Naxoorbu_Languages::register_once( 'edit.php' );
        $this->assertSame( [], Naxoorbu_Fake_Languages::$texts );
        Naxoorbu_Languages::register_once( 'toplevel_page_naxolabs-order-bump' );
        $this->assertSame( $names, array_keys( Naxoorbu_Fake_Languages::$texts ) );
        Naxoorbu_Fake_Languages::$texts = [];
        Naxoorbu_Languages::register_once( 'toplevel_page_naxolabs-order-bump' );
        $this->assertSame( [], Naxoorbu_Fake_Languages::$texts, 'Once' );

        add_filter( 'naxoorbu_translatable_texts', $more = function ( $texts ) { return $texts + [ 'more' => 'More', 'empty' => '' ]; } );
        $this->assertSame( 4, Naxoorbu_Languages::register_all() );
        remove_filter( 'naxoorbu_translatable_texts', $more );

        Naxoorbu_Fake_Languages::$texts = [];
        do_action( 'naxoorbu_after_bump_saved', $this->bump_id, [ 'headline' => 'New', 'badge_text' => '', 'products' => [ [ 'id' => $this->de, 'description' => 'Text' ], 'broken' ] ] );
        $this->assertSame( [ $names[0] => 'New', $names[2] => 'Text' ], Naxoorbu_Fake_Languages::$texts, 'Named by the original product' );
        do_action( 'naxoorbu_after_bump_saved', $this->bump_id, false );
        $this->assertCount( 2, Naxoorbu_Fake_Languages::$texts );
    }

    /** Test: the saved settings and the shared cache never hold a translation. */
    public function test_nothing_translated_is_saved() {
        $this->german();
        $this->html();
        $this->block_data();
        $this->assertSame( $this->en, get_transient( Naxoorbu_Visibility::CACHE_KEY )[0]['meta']['products'][0]['id'] );
        $this->assertStringNotContainsString( 'Schöne', wp_json_encode( get_transient( Naxoorbu_Visibility::CACHE_KEY ), JSON_UNESCAPED_UNICODE ) );

        set_current_screen( 'edit-post' );
        $this->assertSame( $this->en, Naxoorbu_Visibility::get_bump_products( $this->bump_id, get_post_meta( $this->bump_id, '_naxoorbu_settings', true ) )[0]['id'] );
        unset( $GLOBALS['current_screen'] );
    }

    /** Test: WPML and Polylang must not make copies of the bumps. */
    public function test_config_file() {
        $xml = simplexml_load_file( NAXOORBU_PATH . 'wpml-config.xml' );
        $this->assertSame( 'naxoorbu_order_bump', (string) $xml->{'custom-types'}->{'custom-type'} );
        $this->assertSame( '0', (string) $xml->{'custom-types'}->{'custom-type'}['translate'] );
    }
}
