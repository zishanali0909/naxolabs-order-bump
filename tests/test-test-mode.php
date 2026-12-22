<?php
/**
 * Tests for test mode: only store managers get the bump, everywhere.
 *
 * @package NaxolabsOrderBump
 */

class Test_Test_Mode extends WP_UnitTestCase {

    private $bump;
    private $offer;

    public function set_up() {
        parent::set_up();
        WC()->cart->empty_cart();
        delete_transient( Naxoorbu_Visibility::CACHE_KEY );

        $this->offer = $this->product( 'Offer', 20 );
        $settings    = Naxoorbu_Admin::sanitize_settings( [ 'bump_status' => 'draft', 'test_mode' => 1, 'headline' => 'Add it', 'products' => [ [ 'id' => $this->offer, 'discount' => 50 ] ] ] );
        $this->bump  = wp_insert_post( [ 'post_type' => 'naxoorbu_order_bump', 'post_title' => 'Test', 'post_status' => $settings['bump_status'] ] );
        update_post_meta( $this->bump, '_naxoorbu_settings', $settings );
        WC()->cart->add_to_cart( $this->product( 'Main', 30 ) );
    }

    public function tear_down() {
        WC()->cart->empty_cart();
        $_POST = $_REQUEST = [];
        remove_all_actions( 'naxoorbu_bump_rendered' );
        parent::tear_down();
    }

    private function product( $name, $price ) {
        $product = new WC_Product_Simple();
        $product->set_name( $name );
        $product->set_regular_price( $price );
        return $product->save();
    }

    private function log_in( $role ) {
        $user = self::factory()->user->create( [ 'role' => $role ] );
        if ( 'administrator' === $role ) {
            get_user_by( 'id', $user )->add_cap( 'manage_woocommerce' );
        }
        wp_set_current_user( $user );
    }

    private function checkout_html() {
        ob_start();
        ( new Naxoorbu_Frontend() )->render_before_payment();
        return ob_get_clean();
    }

    /** Test: a guest and a customer never get the bump, whatever a store manager did before. */
    public function test_shoppers_never_get_it() {
        $this->log_in( 'administrator' );
        $this->assertStringContainsString( 'data-bump-id="' . $this->bump . '"', $this->checkout_html() );
        $this->assertSame( [], get_transient( Naxoorbu_Visibility::CACHE_KEY ), 'Not in the cache all visitors share.' );

        foreach ( [ '', 'customer' ] as $role ) {
            '' === $role ? wp_set_current_user( 0 ) : $this->log_in( $role );
            $this->assertStringNotContainsString( 'naxoorbu-bump-wrap', $this->checkout_html(), $role );
            $this->assertSame( [], ( new Naxoorbu_Blocks_Integration() )->get_script_data()['bumps'], $role );
            $this->assertSame( [], Naxoorbu_Cart::get_store_api_cart_data()['visible_bumps'], $role );
            $this->assertWPError( Naxoorbu_Cart::add_bump_product( $this->offer, 1, $this->bump ), $role );
        }
    }

    /** Test: a store manager sees it with a label, can add it and keeps it in the cart. */
    public function test_store_manager() {
        $this->log_in( 'administrator' );
        $counted = 0;
        add_action( 'naxoorbu_bump_rendered', function () use ( &$counted ) { $counted++; } );
        $this->assertStringContainsString( 'naxoorbu-test-label', $this->checkout_html() );
        $this->assertSame( 0, $counted, 'Not counted as an impression.' );
        $this->assertTrue( ( new Naxoorbu_Blocks_Integration() )->get_script_data()['bumps'][0]['test'] );

        $this->assertTrue( Naxoorbu_Cart::add_bump_product( $this->offer, 1, $this->bump )['added'] );
        Naxoorbu_Cart::validate_cart_items();
        $this->assertSame( [ $this->bump . ':' . $this->offer ], Naxoorbu_Cart::get_bump_items() );

        wp_set_current_user( 0 );
        Naxoorbu_Cart::validate_cart_items();
        $this->assertSame( [], Naxoorbu_Cart::get_bump_items(), 'A guest does not keep it.' );
        wc_clear_notices();
    }

    /** Test: test mode only counts on a draft. */
    public function test_saved_as_a_draft() {
        $this->assertTrue( Naxoorbu_Visibility::is_test_bump( $this->bump ) );
        $this->assertSame( 0, Naxoorbu_Admin::sanitize_settings( [ 'bump_status' => 'publish', 'test_mode' => 1 ] )['test_mode'] );
        $this->assertSame( 0, Naxoorbu_Admin::sanitize_settings( [ 'bump_status' => 'draft' ] )['test_mode'] );

        wp_update_post( [ 'ID' => $this->bump, 'post_status' => 'publish' ] );
        $this->assertFalse( Naxoorbu_Visibility::is_test_bump( $this->bump ) );
        wp_set_current_user( 0 );
        $this->assertStringContainsString( 'naxoorbu-bump-wrap', $this->checkout_html(), 'Switched on, it is a normal bump.' );
    }
}
