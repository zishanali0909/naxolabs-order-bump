<?php
/**
 * Tests for the four checkout positions.
 *
 * @package NaxolabsOrderBump
 */

class Test_Positions extends WP_UnitTestCase {

    public function tear_down() {
        remove_all_filters( 'naxoorbu_blocks_bump_placement' );
        delete_transient( Naxoorbu_Visibility::CACHE_KEY );
        WC()->cart->empty_cart();
        parent::tear_down();
    }

    private function bump( $settings ) {
        $product = new WC_Product_Simple();
        $product->set_name( 'Offer' );
        $product->set_regular_price( 10 );
        $bump = wp_insert_post( [ 'post_type' => 'naxoorbu_order_bump', 'post_title' => 'Position', 'post_status' => 'publish' ] );
        update_post_meta( $bump, '_naxoorbu_settings', $settings + [ 'products' => [ [ 'id' => $product->save(), 'qty' => 1 ] ] ] );
        delete_transient( Naxoorbu_Visibility::CACHE_KEY );
        return $bump;
    }

    /** Test: old bumps stay where they are; a new position keeps a valid `position` for older versions. */
    public function test_saving() {
        $this->assertSame( 'before_payment', Naxoorbu_Frontend::get_position( [] ) );
        $this->assertSame( 'after_payment', Naxoorbu_Frontend::get_position( [ 'position' => 'after_payment' ] ) );

        foreach ( [ 'after_customer' => 'before_payment', 'before_order_review' => 'before_payment', 'before_payment' => 'before_payment', 'after_payment' => 'after_payment', 'nowhere' => 'before_payment' ] as $chosen => $old ) {
            $clean = Naxoorbu_Admin::sanitize_settings( [ 'position' => $chosen ] );
            $this->assertSame( $old, $clean['position'], $chosen );
            $this->assertSame( 'nowhere' === $chosen ? 'before_payment' : $chosen, Naxoorbu_Frontend::get_position( $clean ) );
            $again = Naxoorbu_Admin::sanitize_settings( $clean );
            $this->assertSame( [ $clean['position'], $clean['checkout_position'] ], [ $again['position'], $again['checkout_position'] ], 'Import and duplicate send both keys.' );
        }
    }

    /** Test: on the classic checkout each position shows its bump once, and only used ones print anything. */
    public function test_classic() {
        $frontend = new Naxoorbu_Frontend();
        $methods  = [ 'after_customer' => 'render_after_customer', 'before_order_review' => 'render_before_order_review', 'before_payment' => 'render_before_payment', 'after_payment' => 'render_after_payment' ];

        ob_start();
        $frontend->render_after_customer();
        $frontend->render_before_order_review();
        $this->assertSame( '', ob_get_clean() );
        $this->assertCount( 1, $frontend->add_slot_fragments( [] ) );

        foreach ( array_keys( $methods ) as $position ) {
            $bump = $this->bump( Naxoorbu_Admin::sanitize_settings( [ 'position' => $position ] ) );
            // Without the products of sanitize_settings() (empty): use those of bump().
            $meta             = get_post_meta( $bump, '_naxoorbu_settings', true );
            $meta['products'] = [ [ 'id' => $this->product_id(), 'qty' => 1 ] ];
            update_post_meta( $bump, '_naxoorbu_settings', $meta );
            delete_transient( Naxoorbu_Visibility::CACHE_KEY );

            foreach ( $methods as $place => $method ) {
                ob_start();
                $frontend->$method();
                $this->assertSame( $place === $position ? 1 : 0, substr_count( ob_get_clean(), 'data-bump-id="' . $bump . '"' ), "$position at $place" );
            }
            wp_delete_post( $bump, true );
        }
    }

    private function product_id() {
        $product = new WC_Product_Simple();
        $product->set_name( 'Offer' );
        $product->set_regular_price( 10 );
        return $product->save();
    }

    /** Test: the block checkout has one place for bumps after the customer details, only when used. */
    public function test_block_placeholder() {
        $shipping = [ 'Naxoorbu_Blocks_Integration', 'render_before_shipping' ];
        $payment  = [ 'Naxoorbu_Blocks_Integration', 'render_before_payment' ];
        $this->assertSame( 'S', $shipping( 'S' ) );
        $this->assertSame( 'P', $payment( 'P' ) );

        $this->bump( [ 'position' => 'before_payment', 'checkout_position' => 'after_customer' ] );
        $this->assertSame( 1, substr_count( $shipping( 'S' ) . $payment( 'P' ), 'data-position="after_customer"' ) );
        $this->assertStringContainsString( 'data-position="after_customer"', $payment( 'P' ), 'A checkout without shipping options.' );
        $this->assertSame( 'after_customer', ( new Naxoorbu_Blocks_Integration() )->get_script_data()['bumps'][0]['position'] );
    }
}
