<?php
/**
 * Tests for bumps where the shopper chooses something: options of a variable product, or a quantity.
 * The choices themselves come from an extension (Pro); here a small one stands in for it.
 *
 * @package NaxolabsOrderBump
 */
class Test_Cart_Args extends WP_UnitTestCase {

    /** @var WC_Product_Variable */
    private $shirt;

    /** @var WC_Product_Variation[] Size => variation. */
    private $sizes = [];

    /** @var WC_Product_Simple */
    private $simple;

    /** @var int */
    private $bump_id;

    public function set_up() {
        parent::set_up();
        $attribute = new WC_Product_Attribute();
        $attribute->set_name( 'Size' );
        $attribute->set_options( [ 'Small', 'Large' ] );
        $attribute->set_variation( true );

        $this->shirt = new WC_Product_Variable();
        $this->shirt->set_name( 'T-shirt' );
        $this->shirt->set_attributes( [ $attribute ] );
        $this->shirt->save();
        foreach ( [ 'Small' => 50, 'Large' => 70 ] as $size => $price ) {
            $variation = new WC_Product_Variation();
            $variation->set_parent_id( $this->shirt->get_id() );
            $variation->set_attributes( [ 'size' => $size ] );
            $variation->set_regular_price( $price );
            $variation->save();
            $this->sizes[ $size ] = $variation;
        }
        WC_Product_Variable::sync( $this->shirt->get_id() );
        $this->simple  = WC_Helper_Product::create_simple_product();
        $this->bump_id = $this->bump( [ $this->shirt->get_id(), $this->simple->get_id() ] );
        WC()->cart->empty_cart();
    }

    public function tear_down() {
        WC()->cart->empty_cart();
        wc_clear_notices();
        parent::tear_down();
    }

    private function bump( $ids, $extra = [] ) {
        $id = self::factory()->post->create( [ 'post_type' => 'naxoorbu_order_bump', 'post_status' => 'publish' ] );
        update_post_meta( $id, '_naxoorbu_settings', $extra + [
            'products' => array_map( function ( $pid ) { return [ 'id' => $pid, 'discount' => 10, 'discount_type' => 'percentage', 'qty' => 1 ]; }, $ids ),
        ] );
        delete_transient( Naxoorbu_Visibility::CACHE_KEY );
        return $id;
    }

    /** Stand-in for the extension: the shopper sends attribute_size. */
    private function allow_options() {
        add_filter( 'naxoorbu_can_offer_product', function ( $can, $product, $bump_id ) {
            return $can || ( $product instanceof WC_Product_Variable && in_array( $bump_id, [ 0, $this->bump_id ], true ) );
        }, 10, 3 );
        add_filter( 'naxoorbu_resolve_bump_item', function ( $chosen, $product, $bump_id, $args ) {
            if ( ! $product instanceof WC_Product_Variable ) return $chosen;
            $size = $args['attribute_size'] ?? '';
            if ( 'Broken' === $size ) return new WP_Error( 'choose_options', 'Choose a size.' );
            return isset( $this->sizes[ $size ] ) ? [ 'variation_id' => $this->sizes[ $size ]->get_id(), 'variation' => [ 'attribute_size' => $size ] ] : $chosen;
        }, 10, 4 );
    }

    private function add( $size, $bump_id = 0 ) {
        return Naxoorbu_Cart::add_bump_product( $this->shirt->get_id(), 1, $bump_id ?: $this->bump_id, [ 'attribute_size' => $size ] );
    }

    private function items() {
        return array_values( WC()->cart->get_cart() );
    }

    /** Three arguments, as every version before: nothing new on the cart item. */
    public function test_call_without_choices_is_as_before() {
        $result = Naxoorbu_Cart::add_bump_product( $this->simple->get_id(), 2, $this->bump_id );
        $this->assertTrue( $result['added'] );
        $item = $this->items()[0];
        $this->assertSame( 2, $item['quantity'] );
        $this->assertArrayNotHasKey( 'naxoorbu_offer_id', $item );
        $this->assertSame( $this->simple->get_id(), Naxoorbu_Cart::item_offer_id( $item ) );
        $this->assertTrue( Naxoorbu_Cart::add_bump_product( $this->simple->get_id(), 1, $this->bump_id )['already'] );
    }

    /** Without an extension a variable product is neither offered nor added, whatever is sent. */
    public function test_variable_product_needs_an_extension() {
        $this->assertSame( [ $this->simple->get_id() ], Naxoorbu_Visibility::get_offered_product_ids( [ 'id' => $this->bump_id, 'meta' => get_post_meta( $this->bump_id, '_naxoorbu_settings', true ) ] ) );
        $this->assertSame( 'product_unavailable', $this->add( 'Small' )->get_error_code() );
        $this->assertEmpty( $this->items() );
    }

    public function test_chosen_variation_is_added_found_and_removed() {
        $this->allow_options();
        $this->assertContains( $this->shirt->get_id(), Naxoorbu_Visibility::get_offered_product_ids( [ 'id' => $this->bump_id, 'meta' => get_post_meta( $this->bump_id, '_naxoorbu_settings', true ) ] ) );

        $this->assertTrue( $this->add( 'Large' )['added'] );
        $item = $this->items()[0];
        $this->assertSame( $this->sizes['Large']->get_id(), $item['variation_id'] );
        $this->assertSame( [ 'attribute_size' => 'Large' ], $item['variation'] );
        $this->assertSame( $this->shirt->get_id(), $item['naxoorbu_offer_id'] );
        WC()->cart->calculate_totals();
        $this->assertEquals( 63, WC()->cart->get_subtotal(), "The variation's own price with the bump's discount." );

        $this->assertTrue( Naxoorbu_Visibility::has_bump_item_in_cart( $this->bump_id, $this->shirt->get_id() ) );
        $this->assertSame( [ $this->bump_id . ':' . $this->shirt->get_id() ], Naxoorbu_Cart::get_bump_items() );
        $this->assertSame( [ 'bump_id' => $this->bump_id, 'offer_id' => $this->shirt->get_id() ], Naxoorbu_Cart::get_store_api_cart_item_data( $item ) );

        Naxoorbu_Cart::validate_cart_items();
        $this->assertCount( 1, $this->items(), 'A running offer stays.' );
        $this->assertTrue( Naxoorbu_Cart::remove_bump_product( $this->shirt->get_id(), $this->bump_id ) );
        $this->assertEmpty( $this->items() );
    }

    public function test_other_options_take_the_place_of_the_first() {
        $this->allow_options();
        $this->add( 'Small' );
        $this->assertTrue( $this->add( 'Small' )['already'] );
        $this->assertTrue( $this->add( 'Large' )['added'] );
        $this->assertCount( 1, $this->items() );
        $this->assertSame( $this->sizes['Large']->get_id(), $this->items()[0]['variation_id'] );

        $this->sizes['Small']->set_stock_status( 'outofstock' );
        $this->sizes['Small']->save();
        $this->assertSame( 'product_unavailable', $this->add( 'Small' )->get_error_code() );
        $this->assertSame( $this->sizes['Large']->get_id(), $this->items()[0]['variation_id'], 'A refused change leaves the cart alone.' );
    }

    public function test_requests_that_are_refused() {
        $this->allow_options();
        $this->assertSame( 'choose_options', $this->add( '' )->get_error_code() );
        $this->assertSame( 'choose_options', $this->add( 'Broken' )->get_error_code() );
        $this->assertSame( 'choose_options', Naxoorbu_Cart::add_bump_product( $this->shirt->get_id(), 1, $this->bump_id )->get_error_code() );

        // An extension that answers with a variation of another product.
        $other = new WC_Product_Variable();
        $other->set_name( 'Mug' );
        $other->save();
        $mug = new WC_Product_Variation();
        $mug->set_parent_id( $other->get_id() );
        $mug->set_regular_price( 1 );
        $mug->save();
        add_filter( 'naxoorbu_resolve_bump_item', function () use ( $mug ) { return [ 'variation_id' => $mug->get_id(), 'variation' => [] ]; }, 20 );
        $this->assertSame( 'product_unavailable', $this->add( 'Small' )->get_error_code() );
        $this->assertEmpty( $this->items() );
    }

    /** An ended offer takes the item with the chosen variation out. */
    public function test_ended_offer_removes_the_chosen_variation() {
        $this->allow_options();
        $this->add( 'Small' );
        add_filter( 'naxoorbu_is_bump_scheduled', '__return_false' );
        Naxoorbu_Cart::validate_cart_items();
        $this->assertEmpty( $this->items() );
    }

    /** "Replace": the replaced item stays out while options change, and comes back at the end. */
    public function test_replace_with_changing_options() {
        $this->allow_options();
        $main = WC_Helper_Product::create_simple_product();
        update_post_meta( $this->bump_id, '_naxoorbu_settings', [ 'behaviour' => 'replace' ] + get_post_meta( $this->bump_id, '_naxoorbu_settings', true ) );
        delete_transient( Naxoorbu_Visibility::CACHE_KEY );
        WC()->cart->add_to_cart( $main->get_id(), 3 );

        $this->add( 'Small' );
        $this->add( 'Large' );
        $this->assertCount( 1, $this->items() );
        $this->assertSame( $this->sizes['Large']->get_id(), $this->items()[0]['variation_id'] );

        Naxoorbu_Cart::remove_bump_product( $this->shirt->get_id(), $this->bump_id );
        $this->assertCount( 1, $this->items() );
        $this->assertSame( [ $main->get_id(), 3 ], [ $this->items()[0]['product_id'], $this->items()[0]['quantity'] ] );
    }

    public function test_quantity() {
        Naxoorbu_Cart::add_bump_product( $this->simple->get_id(), 1, $this->bump_id );
        $this->assertSame( 4, Naxoorbu_Cart::update_bump_quantity( $this->simple->get_id(), 4, $this->bump_id ) );
        $this->assertSame( 4, $this->items()[0]['quantity'] );
        $this->assertSame( 99, Naxoorbu_Cart::update_bump_quantity( $this->simple->get_id(), 5000, $this->bump_id ) );
        $this->assertSame( 1, Naxoorbu_Cart::update_bump_quantity( $this->simple->get_id(), -3, $this->bump_id ) );

        add_filter( 'naxoorbu_bump_quantity', function ( $qty ) { return min( 5, $qty ); } );
        $this->assertSame( 5, Naxoorbu_Cart::update_bump_quantity( $this->simple->get_id(), 50, $this->bump_id ) );

        $this->assertSame( 'not_in_cart', Naxoorbu_Cart::update_bump_quantity( $this->shirt->get_id(), 2, $this->bump_id )->get_error_code() );
        $this->simple->set_manage_stock( true );
        $this->simple->set_stock_quantity( 3 );
        $this->simple->save();
        WC()->cart->get_cart_from_session();
        $key = array_key_first( WC()->cart->get_cart() );
        if ( $key ) WC()->cart->cart_contents[ $key ]['data'] = wc_get_product( $this->simple->get_id() );
        $this->assertSame( 'not_enough_stock', Naxoorbu_Cart::update_bump_quantity( $this->simple->get_id(), 4, $this->bump_id )->get_error_code() );
    }

    /** The shopper's own product is never changed through a bump. */
    public function test_quantity_of_the_shoppers_own_item_stays() {
        WC()->cart->add_to_cart( $this->simple->get_id(), 1 );
        $this->assertWPError( Naxoorbu_Cart::update_bump_quantity( $this->simple->get_id(), 9, $this->bump_id ) );
        $this->assertSame( 1, $this->items()[0]['quantity'] );
    }

    public function test_block_checkout_actions() {
        $this->allow_options();
        $request = [ 'product_id' => $this->shirt->get_id(), 'bump_id' => $this->bump_id ];
        Naxoorbu_Cart::handle_store_api_update( $request + [ 'action' => 'add', 'qty' => 2, 'args' => [ 'attribute_size' => 'Small' ] ] );
        $this->assertSame( 2, $this->items()[0]['quantity'] );
        Naxoorbu_Cart::handle_store_api_update( $request + [ 'action' => 'quantity', 'qty' => 3 ] );
        $this->assertSame( 3, $this->items()[0]['quantity'] );
        $this->expectException( \Automattic\WooCommerce\StoreApi\Exceptions\RouteException::class );
        Naxoorbu_Cart::handle_store_api_update( $request + [ 'action' => 'add', 'args' => [ 'attribute_size' => 'Broken' ] ] );
    }

    /** Test: the classic checkout loads its totals again when an ended offer was removed, and only then. */
    public function test_totals_refresh_after_removal() {
        $product = WC_Helper_Product::create_simple_product();
        $bump    = self::factory()->post->create( [ 'post_type' => 'naxoorbu_order_bump', 'post_status' => 'publish' ] );
        update_post_meta( $bump, '_naxoorbu_settings', [ 'products' => [ [ 'id' => $product->get_id(), 'discount' => 0, 'qty' => 1 ] ] ] );
        delete_transient( Naxoorbu_Visibility::CACHE_KEY );
        WC()->cart->empty_cart();
        WC()->session->set( 'refresh_totals', null );
        Naxoorbu_Cart::add_bump_product( $product->get_id(), 1, $bump );

        Naxoorbu_Cart::validate_cart_items();
        $this->assertNull( WC()->session->get( 'refresh_totals' ) );

        add_filter( 'naxoorbu_is_bump_scheduled', '__return_false' );
        Naxoorbu_Cart::validate_cart_items();
        $this->assertTrue( WC()->cart->is_empty() );
        $this->assertTrue( WC()->session->get( 'refresh_totals' ) );
        wc_clear_notices();
    }
}
