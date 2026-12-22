<?php
/**
 * Tests for the price tags in bump texts, e.g. {{savings}}.
 *
 * @package NaxolabsOrderBump
 */

class Test_Merge_Tags extends WP_UnitTestCase {

    const TEXT = '{{product_name}}|{{price}}|{{regular_price}}|{{savings}}|{{savings_percent}}';

    public function tear_down() {
        foreach ( [ 'woocommerce_product_get_price', 'woocommerce_product_get_regular_price', 'naxoorbu_blocks_bump_data', 'naxoorbu_bump_product_settings' ] as $hook ) {
            remove_all_filters( $hook );
        }
        delete_transient( Naxoorbu_Visibility::CACHE_KEY );
        WC()->cart->empty_cart();
        parent::tear_down();
    }

    private function product( $regular, $sale = '', $name = 'Gift & card' ) {
        $product = new WC_Product_Simple();
        $product->set_name( $name );
        $product->set_regular_price( $regular );
        $product->set_sale_price( $sale );
        $product->save();
        return wc_get_product( $product->get_id() );
    }

    private function texts( $product, $discount, $type = 'percentage' ) {
        $offer = Naxoorbu_Frontend::bump_price( $product, [ 'discount' => $discount, 'discount_type' => $type ] );
        return explode( '|', Naxoorbu_Frontend::merge_tags( self::TEXT, $product->get_name(), Naxoorbu_Frontend::price_tags( $product, $offer ), false ) );
    }

    /** Test: values for each kind of discount. */
    public function test_values() {
        $this->assertSame( [ 'Gift & card', '$80.00', '$100.00', '$20.00', '20%' ], $this->texts( $this->product( 100 ), 20 ) );
        $this->assertSame( [ 'Gift & card', '$25.00', '$30.00', '$5.00', '16%' ], $this->texts( $this->product( 30 ), 5, 'flat' ), 'Rounded down.' );
        $this->assertSame( [ 'Gift & card', '$40.00', '$50.00', '$10.00', '20%' ], $this->texts( $this->product( 50, 40 ), 0 ), 'The sale price is a saving too.' );
        $this->assertSame( [ 'Gift & card', '$10.00', '$10.00', '', '' ], $this->texts( $this->product( 10 ), 0 ) );
        foreach ( range( 1, 100 ) as $percent ) {
            $this->assertSame( $percent . '%', $this->texts( $this->product( 100 ), $percent )[4] );
        }
    }

    /** Test: the prices are those of the shopper's currency. */
    public function test_currency() {
        $product = $this->product( 100 );
        $double  = function ( $price ) { return '' === $price ? $price : $price * 2; };
        add_filter( 'woocommerce_product_get_price', $double );
        add_filter( 'woocommerce_product_get_regular_price', $double );
        $this->assertSame( [ 'Gift & card', '$180.00', '$200.00', '$20.00', '10%' ], $this->texts( $product, 10 ) );
    }

    private function bump( $settings ) {
        $bump = wp_insert_post( [ 'post_type' => 'naxoorbu_order_bump', 'post_title' => 'Tags', 'post_status' => 'publish' ] );
        update_post_meta( $bump, '_naxoorbu_settings', Naxoorbu_Admin::sanitize_settings( $settings ) );
        delete_transient( Naxoorbu_Visibility::CACHE_KEY );
        return $bump;
    }

    private function html( $bump ) {
        ob_start();
        Naxoorbu_Frontend::render_bump_list( [ [ 'id' => $bump, 'meta' => get_post_meta( $bump, '_naxoorbu_settings', true ) ] ] );
        return ob_get_clean();
    }

    /** Test: every text on both checkouts, with escaped values. */
    public function test_both_checkouts() {
        $product = $this->product( 100, '', 'Tea <i>&</i> cup' );
        $bump    = $this->bump( [
            'headline' => 'Get {{product_name}}, save {{savings}}', 'show_badge' => 1, 'badge_text' => 'Save {{savings_percent}}',
            'products' => [ [ 'id' => $product->get_id(), 'discount' => 25, 'description' => 'Only {{price}}' ] ],
        ] );

        $html = $this->html( $bump );
        foreach ( [ 'Get Tea', 'save $25.00', 'Save 25%', 'Only $75.00' ] as $text ) {
            $this->assertStringContainsString( $text, $html );
        }
        $this->assertStringNotContainsString( '{{', $html );

        $data = ( new Naxoorbu_Blocks_Integration() )->get_script_data()['bumps'][0]['products'][0];
        $this->assertStringContainsString( 'save $25.00', $data['headline'] );
        $this->assertStringContainsString( esc_html( $product->get_name() ), $data['headline'] );
        $this->assertSame( 'Save 25%', $data['badge_text'] );
        $this->assertSame( 'Only $75.00', $data['description'] );
        $this->assertFalse( $data['hide_badge'] );
    }

    /** Test: without a saving the badge that announces one is gone. */
    public function test_no_saving() {
        $bump = $this->bump( [ 'headline' => 'Add', 'show_badge' => 1, 'badge_text' => 'Save {{savings}}', 'products' => [ [ 'id' => $this->product( 10 )->get_id() ] ] ] );
        $this->assertStringNotContainsString( 'naxoorbu-bump-badge', $this->html( $bump ) );
        $this->assertTrue( ( new Naxoorbu_Blocks_Integration() )->get_script_data()['bumps'][0]['products'][0]['hide_badge'] );
    }

    /** Test: texts follow a price an extension sets (e.g. an A/B test). */
    public function test_changed_price() {
        $bump = $this->bump( [ 'headline' => 'For {{price}}', 'products' => [ [ 'id' => $this->product( 100 )->get_id(), 'discount' => 10 ] ] ] );
        add_filter( 'naxoorbu_blocks_bump_data', function ( $data ) {
            $data['products'][0]['final_price']      = 60;
            $data['products'][0]['final_price_html'] = '$60.00';
            return $data;
        } );
        $this->assertSame( 'For $60.00', ( new Naxoorbu_Blocks_Integration() )->get_script_data()['bumps'][0]['products'][0]['headline'] );

        add_filter( 'naxoorbu_bump_product_settings', function ( $pm ) { return [ 'discount' => 40 ] + $pm; } );
        $this->assertStringContainsString( 'For $60.00', $this->html( $bump ) );
    }
}
