<?php
/**
 * Tests for bumps outside WooCommerce's payment box on the classic checkout: they follow
 * the cart with every update of the checkout.
 *
 * @package NaxolabsOrderBump
 */

require_once __DIR__ . '/helpers/class-naxoorbu-test-store.php';

class Test_Slots extends WP_UnitTestCase {

    const SELECTOR = '.naxoorbu-bumps-slot[data-slot="before_payment"]';

    public function set_up() {
        parent::set_up();
        WC()->cart->empty_cart();
    }

    public function tear_down() {
        WC()->cart->empty_cart();
        delete_transient( Naxoorbu_Visibility::CACHE_KEY );
        parent::tear_down();
    }

    private function product( $price ) {
        $product = new WC_Product_Simple();
        $product->set_name( 'Product ' . $price );
        $product->set_regular_price( $price );
        $product->save();
        return $product->get_id();
    }

    private function bump( $settings ) {
        $bump = wp_insert_post( [ 'post_type' => 'naxoorbu_order_bump', 'post_title' => 'Slot', 'post_status' => 'publish' ] );
        update_post_meta( $bump, '_naxoorbu_settings', $settings );
        delete_transient( Naxoorbu_Visibility::CACHE_KEY );
        return $bump;
    }

    /** Test: the slot is there from the start, and fills once the cart reaches the minimum order. */
    public function test_bump_appears_after_an_update() {
        $offer = $this->product( 10 );
        $bump  = $this->bump( [ 'products' => [ [ 'id' => $offer, 'qty' => 1 ] ], 'trigger_type' => 'minimum_order', 'minimum_order_amount' => 50 ] );
        $item  = $this->product( 30 );
        WC()->cart->add_to_cart( $item );

        $frontend = new Naxoorbu_Frontend();
        ob_start();
        $frontend->render_before_payment();
        $empty = '<div class="naxoorbu-bumps-slot" data-slot="before_payment"></div>';
        $this->assertSame( $empty, ob_get_clean(), 'Printed even when empty, so WooCommerce can fill it.' );
        $this->assertSame( $empty, $frontend->add_slot_fragments( [] )[ self::SELECTOR ] );

        WC()->cart->add_to_cart( $item );
        $html = $frontend->add_slot_fragments( [ 'other' => 'kept' ] );
        $this->assertSame( 'kept', $html['other'] );
        $this->assertStringContainsString( 'data-bump-id="' . $bump . '"', $html[ self::SELECTOR ] );
        $this->assertStringNotContainsString( 'checked', $html[ self::SELECTOR ] );

        Naxoorbu_Cart::add_bump_product( $offer, 1, $bump );
        $this->assertStringContainsString( "checked='checked'", $frontend->add_slot_fragments( [] )[ self::SELECTOR ], 'The server decides what is ticked.' );
        $this->assertSame( [ $bump . ':' . $offer ], Naxoorbu_Cart::get_bump_items() );
    }

    /** Test: a bump in the payment box is not in the slot too. */
    public function test_other_positions_stay_out() {
        $this->bump( [ 'products' => [ [ 'id' => $this->product( 10 ), 'qty' => 1 ] ], 'position' => 'after_payment' ] );
        WC()->cart->add_to_cart( $this->product( 30 ) );
        $this->assertStringNotContainsString( 'naxoorbu-bump-wrap', ( new Naxoorbu_Frontend() )->add_slot_fragments( [] )[ self::SELECTOR ] );
    }
}
