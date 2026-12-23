<?php
/**
 * Tests for items a shopper got on top of what they chose: products of bumps, and free gifts of an extension.
 *
 * @package NaxolabsOrderBump
 */
class Test_Extra_Items extends WP_UnitTestCase {

    /** @var int[] */
    private $ids = [];

    public function set_up() {
        parent::set_up();
        foreach ( [ 'main' => 500, 'gift' => 80 ] as $name => $price ) {
            $p = WC_Helper_Product::create_simple_product();
            $p->set_name( ucfirst( $name ) );
            $p->set_regular_price( $price );
            $p->set_price( $price );
            $p->save();
            $this->ids[ $name ] = $p->get_id();
        }
        WC()->cart->empty_cart();
    }

    public function tear_down() {
        WC()->cart->empty_cart();
        parent::tear_down();
    }

    /** A gift decides nothing and is never replaced; a bump can still offer the same product. */
    public function test_gifts_of_an_extension() {
        $bump = self::factory()->post->create( [ 'post_type' => 'naxoorbu_order_bump', 'post_status' => 'publish' ] );
        update_post_meta( $bump, '_naxoorbu_settings', [ 'trigger_type' => 'all', 'products' => [ [ 'id' => $this->ids['gift'], 'discount' => 10, 'discount_type' => 'percentage', 'qty' => 1 ] ] ] );
        delete_transient( Naxoorbu_Visibility::CACHE_KEY );
        $main = WC()->cart->add_to_cart( $this->ids['main'] );
        WC()->cart->add_to_cart( $this->ids['gift'], 1, 0, [], [ 'naxoorbu_gift' => 7, 'naxoorbu_discount' => 100, 'naxoorbu_discount_type' => 'percentage' ] );
        WC()->cart->calculate_totals();

        $this->assertEquals( 500, WC()->cart->get_total( 'edit' ) );
        $this->assertSame( [ $this->ids['main'] ], Naxoorbu_Visibility::get_cart_product_ids() );
        $this->assertSame( 500.0, Naxoorbu_Visibility::get_cart_subtotal() );
        $this->assertSame( [ $main ], Naxoorbu_Cart::items_to_replace( [ 'trigger_type' => 'all' ] ) );
        $this->assertSame( [], Naxoorbu_Cart::get_bump_items() );
        $added = Naxoorbu_Cart::add_bump_product( $this->ids['gift'], 1, $bump );
        $this->assertTrue( $added['added'] );
        $this->assertEquals( 572, WC()->cart->get_total( 'edit' ) );
    }

    /** What the shopper chose themselves counts as before. */
    public function test_other_items_count_as_before() {
        WC()->cart->add_to_cart( $this->ids['main'] );
        WC()->cart->add_to_cart( $this->ids['gift'] );
        $this->assertSame( array_values( $this->ids ), Naxoorbu_Visibility::get_cart_product_ids() );
        $this->assertFalse( Naxoorbu_Cart::is_extra( [ 'product_id' => 1 ] ) );
        $this->assertTrue( Naxoorbu_Cart::is_extra( [ 'naxoorbu_bump_id' => 1 ] ) );
    }
}
