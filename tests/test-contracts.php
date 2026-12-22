<?php
/**
 * Names and values that live stores, customers' own code and Pro 1.0.0 rely on. Everything listed
 * here must stay; new things may be added. If a test here fails, put the old name back.
 *
 * @package NaxolabsOrderBump
 */

require_once __DIR__ . '/helpers/class-naxoorbu-test-store.php';
require_once __DIR__ . '/helpers/class-naxoorbu-code-scan.php';

class Test_Contracts extends WP_UnitTestCase {

    /** Hooks of 1.2.0 and how many values each passes. */
    const HOOKS = [
        'naxoorbu_admin_after_color_pickers' => 2,
        'naxoorbu_admin_after_position'      => 2,
        'naxoorbu_after_bump_saved'          => 2,
        'naxoorbu_allowed_skins'             => 1,
        'naxoorbu_before_bump_render'        => 2,
        'naxoorbu_before_checkout'           => 2,
        'naxoorbu_blocks_bump_data'          => 3,
        'naxoorbu_blocks_bump_placement'     => 1,
        'naxoorbu_bump_added_to_cart'        => 3,
        'naxoorbu_bump_html'                 => 3,
        'naxoorbu_bump_locked_message'       => 2,
        'naxoorbu_bump_order_completed'      => 4,
        'naxoorbu_bump_placements'           => 2,
        'naxoorbu_bump_rendered'             => 2,
        'naxoorbu_bumps_displayed'           => 2,
        'naxoorbu_can_edit_bump'             => 2,
        'naxoorbu_cart_item_data'            => 3,
        'naxoorbu_convert_amount'            => 2,
        'naxoorbu_dashboard_header_actions'  => 0,
        'naxoorbu_dashboard_revenue_box'     => 2,
        'naxoorbu_dashboard_status_badges'   => 2,
        'naxoorbu_discount_price'            => 3,
        'naxoorbu_is_bump_scheduled'         => 2,
        'naxoorbu_max_bumps'                 => 1,
        'naxoorbu_max_products_per_bump'     => 2,
        'naxoorbu_passes_conditions'         => 2,
        'naxoorbu_pro_active'                => 1,
        'naxoorbu_report_paid_statuses'      => 1,
        'naxoorbu_skin_color_defaults'       => 1,
        'naxoorbu_skin_layout'               => 2,
    ];

    /** What 1.2.0 stores for an empty form. */
    const SETTINGS = [
        'headline'             => '',
        'badge_text'           => '',
        'show_badge'           => 0,
        'show_original_price'  => 0,
        'show_product_image'   => 0,
        'skin1_bg_color'       => '#FFFDE7',
        'skin1_text_color'     => '#155724',
        'skin2_bg_color'       => '#e8f7f9',
        'skin2_text_color'     => '#155724',
        'skin3_bg_color'       => '#eef4fe',
        'skin3_text_color'     => '#155724',
        'highlight_color'      => '#E15334',
        'image_type'           => 'product',
        'image_width'          => 96,
        'image_position'       => 'right',
        'image_custom_url'     => '',
        'position'             => 'before_payment',
        'skin'                 => 'skin1',
        'bump_status'          => 'publish',
        'trigger_type'         => 'all',
        'trigger_products'     => [],
        'trigger_categories'   => [],
        'minimum_order_amount' => 0,
        'behaviour'            => 'add',
        'products'             => [],
    ];

    /** Functions Pro 1.0.0 calls, and with how many values. */
    const USED_BY_PRO = [
        'Naxoorbu_Admin::can_create_bump'            => 0,
        'Naxoorbu_Admin::get_max_products'           => 1,
        'Naxoorbu_Admin::sanitize_headline'          => 1,
        'Naxoorbu_Admin::sanitize_settings'          => 1,
        'Naxoorbu_Blocks_Integration::enqueue_style' => 0,
        'Naxoorbu_Cart::add_bump_product'            => 3,
        'Naxoorbu_Discount::convert_amount'          => 1,
        'Naxoorbu_Frontend::bump_price'              => 2,
        'Naxoorbu_Frontend::enqueue_classic_assets'  => 0,
        'Naxoorbu_Frontend::get_placements'          => 1,
        'Naxoorbu_Frontend::price_html'              => 2,
        'Naxoorbu_Frontend::render_bump_list'        => 2,
        'Naxoorbu_Order_Query::get_sales'            => 1,
        'Naxoorbu_Order_Query::order_date_column'    => 1,
        'Naxoorbu_Order_Query::order_join'           => 2,
        'Naxoorbu_Order_Query::refunds_join'         => 2,
        'Naxoorbu_Visibility::check_trigger'         => 1,
        'Naxoorbu_Visibility::get_cart_subtotal'     => 0,
        'Naxoorbu_Visibility::get_published_bumps'   => 0,
        'Naxoorbu_Visibility::is_visible'            => 1,
    ];

    /** Names that must be in a file. */
    const NAMES = [
        'includes/class-naxoorbu-frontend.php' => [ 'naxoorbu-bump-wrap', 'naxoorbu-skin-', 'naxoorbu-bump-is-added', 'naxoorbu-has-badge', 'naxoorbu-bump-badge', 'naxoorbu-bump-headline-text', 'naxoorbu-bump-cta-headline', 'naxoorbu-bump-description', 'naxoorbu-bump-prices', 'naxoorbu-price-orig', 'naxoorbu-price-final', 'naxoorbu-bump-checkbox', 'naxoorbu-bump-checkmark', "'naxoorbu-frontend'" ],
        'includes/class-naxoorbu-admin.php'    => [ "'naxoorbu-admin'", '_naxoorbu_settings' ],
        'includes/class-naxoorbu-cart.php'     => [ 'naxoorbu_bump_id', 'naxoorbu_discount', 'naxoorbu_discount_type', 'naxoorbu_replaced' ],
        'includes/class-naxoorbu-discount.php' => [ '_naxoorbu_bump_id', '_naxoorbu_discount', '_naxoorbu_discount_type' ],
        'frontend/js/frontend.js'              => [ 'naxoorbu_bump_toggled', 'naxoorbu_bump_updated', 'naxoorbu-refresh', 'naxoorbu_add_to_cart', 'naxoorbu_remove_from_cart' ],
        'frontend/js/blocks-checkout.js'       => [ 'naxoorbu_bump_toggled', 'naxolabs-order-bump_data', 'naxolabs-order-bump/order-bumps', 'visible_products', 'bump_id' ],
        'admin/js/admin.js'                    => [ 'naxoorbu:skin-changed' ],
        'order-bump.php'                       => [ "'naxoorbu_version'" ],
    ];

    /** Hooks are still fired with at least the same values. */
    public function test_hooks() {
        $hooks = Naxoorbu_Code_Scan::hooks( NAXOORBU_PATH );
        foreach ( self::HOOKS as $name => $values ) {
            $this->assertArrayHasKey( $name, $hooks );
            $this->assertGreaterThanOrEqual( $values, $hooks[ $name ], $name );
        }
    }

    /** Every setting is still stored under its name, with its default. */
    public function test_settings() {
        $clean = Naxoorbu_Admin::sanitize_settings( [] );
        foreach ( self::SETTINGS as $key => $default ) {
            $this->assertArrayHasKey( $key, $clean );
            $this->assertEquals( $default, $clean[ $key ], $key );
        }
        $this->assertSame( 'naxoorbu_published_bumps', Naxoorbu_Visibility::CACHE_KEY );
        $this->assertTrue( post_type_exists( 'naxoorbu_order_bump' ) );
    }

    /** Pro 1.0.0 can still call what it calls. */
    public function test_functions_used_by_pro() {
        foreach ( self::USED_BY_PRO as $name => $values ) {
            $method = new ReflectionMethod( $name );
            $this->assertTrue( $method->isPublic() && $method->isStatic(), $name );
            $this->assertLessThanOrEqual( $values, $method->getNumberOfRequiredParameters(), "$name needs more values than Pro 1.0.0 sends." );
            $this->assertGreaterThanOrEqual( $values, $method->getNumberOfParameters(), $name );
        }
    }

    /** AJAX and form actions. */
    public function test_requests() {
        foreach ( [ 'naxoorbu_toggle_bump', 'naxoorbu_delete_bump', 'naxoorbu_search_products' ] as $action ) {
            $this->assertNotFalse( has_action( "wp_ajax_$action" ), $action );
            $this->assertFalse( has_action( "wp_ajax_nopriv_$action" ), "$action is for shop managers only." );
        }
        foreach ( [ 'naxoorbu_add_to_cart', 'naxoorbu_remove_from_cart', 'naxoorbu_track_impression' ] as $action ) {
            $this->assertNotFalse( has_action( "wp_ajax_$action" ), $action );
            $this->assertNotFalse( has_action( "wp_ajax_nopriv_$action" ), $action );
        }
        $this->assertNotFalse( has_action( 'admin_post_naxoorbu_save_bump' ) );
    }

    /** What the block checkout reads from the Store API. */
    public function test_store_api() {
        $this->assertSame( 'naxolabs-order-bump', Naxoorbu_Cart::STORE_API_NAMESPACE );
        foreach ( [ 'visible_bumps', 'visible_products' ] as $key ) {
            $this->assertArrayHasKey( $key, Naxoorbu_Cart::get_store_api_cart_data() );
        }
        $this->assertSame( 7, Naxoorbu_Cart::get_store_api_cart_item_data( [ 'naxoorbu_bump_id' => 7 ] )['bump_id'] );
    }

    /** CSS classes, events and stored names. */
    public function test_names() {
        foreach ( self::NAMES as $file => $names ) {
            $code = file_get_contents( NAXOORBU_PATH . $file );
            foreach ( $names as $name ) {
                $this->assertStringContainsString( $name, $code, $file );
            }
        }
    }

    /** Parts of the edit screen that Pro 1.0.0's scripts and styles use. */
    public function test_edit_screen() {
        Naxoorbu_Test_Store::create();
        Naxoorbu_Test_Store::create_bump( [ 'id' => 900300, 'title' => 'Edit', 'status' => 'publish', 'meta' => [ '_naxoorbu_settings' => self::SETTINGS ] ] );
        $_GET['edit'] = '900300';
        ob_start();
        ( new Naxoorbu_Admin() )->render_edit_page();
        $html = ob_get_clean();
        unset( $_GET['edit'] );

        $this->assertMatchesRegularExpression( '/<select\b[^>]*name="naxoorbu_settings\[skin\]"/', $html, 'Pro 1.0.0 adds Skin 3 to this dropdown.' );
        foreach ( [ 'naxoorbu-edit-form', 'naxoorbu-preview-bump', 'naxoorbu-colors-skin1', 'naxoorbu-colors-skin2' ] as $id ) {
            $this->assertStringContainsString( 'id="' . $id . '"', $html );
        }
    }

    /** The free plugin allows 2 bumps with 2 products each (the owner's decision). */
    public function test_free_limits() {
        $this->assertSame( 2, NAXOORBU_MAX_BUMPS );
        $this->assertSame( 2, NAXOORBU_MAX_PRODUCTS_PER_BUMP );
        $this->assertSame( 2, Naxoorbu_Admin::get_max_products( 0 ) );

        $this->assertTrue( Naxoorbu_Admin::can_create_bump() );
        self::factory()->post->create_many( 2, [ 'post_type' => 'naxoorbu_order_bump' ] );
        $this->assertFalse( Naxoorbu_Admin::can_create_bump() );
    }

    /** No license code in the free plugin (WordPress.org guideline 5). */
    public function test_no_license_code() {
        foreach ( Naxoorbu_Code_Scan::files( NAXOORBU_PATH, [ 'php', 'js' ] ) as $file => $code ) {
            $this->assertDoesNotMatchRegularExpression( '/freemius|fs_dynamic_init|naxoorbu_fs\b|licen[sc]e_key|is_licensed/i', $code, $file );
        }
    }

    /** Removing the plugin keeps the bumps. */
    public function test_uninstall_keeps_bumps() {
        $this->assertDoesNotMatchRegularExpression( '/wp_delete_post|delete_post_meta|delete_metadata|DELETE\s|DROP\s|TRUNCATE\s/i', file_get_contents( NAXOORBU_PATH . 'uninstall.php' ) );
    }
}
