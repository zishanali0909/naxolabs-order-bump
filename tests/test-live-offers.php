<?php
/**
 * Tests for offers whose price and texts depend on the cart (hooks for extensions).
 *
 * @package NaxolabsOrderBump
 */
class Test_Live_Offers extends WP_UnitTestCase {

    /** @var WC_Product_Simple[] */
    private $products = [];

    /** @var int */
    private $bump;

    public function set_up() {
        parent::set_up();
        foreach ( [ 'main' => 500, 'offer' => 800 ] as $name => $price ) {
            $p = WC_Helper_Product::create_simple_product();
            $p->set_name( ucfirst( $name ) );
            $p->set_regular_price( $price );
            $p->set_price( $price );
            $p->save();
            $this->products[ $name ] = $p;
        }
        $this->bump = self::factory()->post->create( [ 'post_type' => 'naxoorbu_order_bump', 'post_status' => 'publish' ] );
        update_post_meta( $this->bump, '_naxoorbu_settings', [
            'headline'            => 'Only {{difference}} more than {{old_product}}',
            'behaviour'           => 'replace',
            'trigger_type'        => 'specific_product',
            'trigger_products'    => [ $this->products['main']->get_id() ],
            'show_original_price' => 1,
            'products'            => [ [ 'id' => $this->products['offer']->get_id(), 'discount' => 10, 'discount_type' => 'percentage', 'qty' => 1, 'description' => 'Was {{old_product}}.' ] ],
        ] );
        delete_transient( Naxoorbu_Visibility::CACHE_KEY );
        WC()->cart->empty_cart();
        WC()->cart->add_to_cart( $this->products['main']->get_id() );
    }

    public function tear_down() {
        WC()->cart->empty_cart();
        parent::tear_down();
    }

    private function html() {
        ob_start();
        Naxoorbu_Frontend::render_bump_list( Naxoorbu_Visibility::get_published_bumps() );
        return ob_get_clean();
    }

    /** Without an extension: tags nobody fills never reach the shopper, and nothing extra is sent. */
    public function test_nothing_changes_by_itself() {
        $html = $this->html();
        $this->assertStringNotContainsString( '{{', $html );
        $this->assertStringContainsString( 'Yes! Add Offer to my order', wp_strip_all_tags( $html ) );
        $this->assertStringContainsString( 'naxoorbu-price-orig', $html );
        $this->assertArrayNotHasKey( 'live', Naxoorbu_Cart::get_store_api_cart_data()['visible_products'][0] );
    }

    /** Tags and price of an extension, the same on both checkouts, and again with every change of the cart. */
    public function test_an_extension_fills_them() {
        $seen = [];
        add_filter( 'naxoorbu_bump_tags', function ( $tags, $product, $offer, $bump_id ) use ( &$seen ) {
            $seen[] = [ $product->get_id(), $offer, $bump_id ];
            return [ '{{difference}}' => '220', '{{old_product}}' => 'Main × ' . WC()->cart->get_cart_contents_count() ] + $tags;
        }, 10, 4 );
        add_filter( 'naxoorbu_shown_offer', function () { return [ 'html' => '+ <b>220</b>', 'regular' => false ]; } );
        add_filter( 'naxoorbu_bump_depends_on_cart', function ( $depends, $bump_id ) { return $bump_id === $this->bump; }, 10, 2 );

        $html = $this->html();
        $this->assertSame( [ $this->products['offer']->get_id(), 720.0, $this->bump ], $seen[0] );
        $this->assertStringContainsString( 'Only 220 more than Main × 1', wp_strip_all_tags( $html ) );
        $this->assertStringContainsString( 'Was Main × 1.', wp_strip_all_tags( $html ) );
        $this->assertStringContainsString( '+ <b>220</b>', $html );
        $this->assertStringNotContainsString( 'naxoorbu-price-orig', $html );

        $id = $this->products['offer']->get_id();
        foreach ( [ 1, 2 ] as $quantity ) {
            WC()->cart->set_quantity( key( WC()->cart->get_cart() ), $quantity );
            $live = Naxoorbu_Cart::get_store_api_cart_data()['visible_products'][0]['live'][ $id ];
            $this->assertSame( "Only 220 more than Main × $quantity", wp_strip_all_tags( html_entity_decode( $live['headline'], ENT_QUOTES, 'UTF-8' ) ) );
            $this->assertSame( '+ 220', $live['final_price_html'] );
            $this->assertTrue( $live['hide_regular'] );
        }
    }

    /** An extension can keep an item in the cart that "Replace" would take out. */
    public function test_items_to_replace() {
        $bump_ids = [];
        $filter   = function ( $keys, $meta, $bump_id ) use ( &$bump_ids ) {
            $bump_ids[] = $bump_id;
            return [];
        };
        add_filter( 'naxoorbu_items_to_replace', $filter, 10, 3 );
        Naxoorbu_Cart::add_bump_product( $this->products['offer']->get_id(), 1, $this->bump );
        $this->assertCount( 2, WC()->cart->get_cart() );
        $this->assertSame( [ $this->bump ], array_values( array_unique( $bump_ids ) ) );

        remove_filter( 'naxoorbu_items_to_replace', $filter );
        Naxoorbu_Cart::remove_bump_product( $this->products['offer']->get_id(), $this->bump );
        Naxoorbu_Cart::add_bump_product( $this->products['offer']->get_id(), 1, $this->bump );
        $this->assertCount( 1, WC()->cart->get_cart() );
    }
}
