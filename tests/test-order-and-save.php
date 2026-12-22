<?php
/**
 * Tests for the order of the bumps and for save_bump(), which extensions save through.
 *
 * @package NaxolabsOrderBump
 */

class Test_Order_And_Save extends WP_UnitTestCase {

    /** @var int */
    private $product;

    public function set_up() {
        parent::set_up();
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        wp_get_current_user()->add_cap( 'manage_woocommerce' );
        $product = new WC_Product_Simple();
        $product->set_name( 'Offer' );
        $product->set_regular_price( 10 );
        $this->product = $product->save();
    }

    public function tear_down() {
        delete_transient( Naxoorbu_Visibility::CACHE_KEY );
        remove_all_actions( 'naxoorbu_dashboard_row_actions' );
        WC()->cart->empty_cart();
        parent::tear_down();
    }

    /** Bumps with this menu_order, each a day newer than the one before. */
    private function bumps( $orders, $status = 'publish' ) {
        $ids = [];
        foreach ( $orders as $i => $order ) {
            $ids[] = $id = wp_insert_post( [ 'post_type' => 'naxoorbu_order_bump', 'post_title' => 'Bump ' . $i, 'post_status' => $status, 'menu_order' => $order, 'post_date' => '2026-01-0' . ( $i + 1 ) . ' 10:00:00' ] );
            update_post_meta( $id, '_naxoorbu_settings', [ 'products' => [ [ 'id' => $this->product, 'qty' => 1 ] ], 'test_mode' => 'draft' === $status ? 1 : 0 ] );
        }
        return $ids;
    }

    private function dashboard() {
        ob_start();
        ( new Naxoorbu_Admin() )->render_dashboard();
        preg_match_all( '/<tr data-bump-id="(\d+)"/', ob_get_clean(), $found );
        return array_map( 'intval', $found[1] );
    }

    /** Test: bumps nobody moved stay newest first. */
    public function test_order_stays_without_menu_order() {
        list( $a, $b, $c ) = $this->bumps( [ 0, 0, 0 ] );
        $this->assertSame( [ $c, $b, $a ], wp_list_pluck( Naxoorbu_Visibility::get_published_bumps(), 'id' ) );
        $this->assertSame( [ $c, $b, $a ], $this->dashboard() );
    }

    /** Test: bumps made in the same second keep the order they had before 1.3.0. */
    public function test_same_date() {
        $ids = [];
        for ( $i = 0; $i < 6; $i++ ) {
            $ids[] = $id = wp_insert_post( [ 'post_type' => 'naxoorbu_order_bump', 'post_title' => 'Imported', 'post_status' => 'publish', 'post_date' => '2026-01-01 10:00:00' ] );
            update_post_meta( $id, '_naxoorbu_settings', [ 'headline' => 'x' ] );
        }
        $this->assertSame( array_reverse( $ids ), wp_list_pluck( Naxoorbu_Visibility::get_published_bumps(), 'id' ) );
    }

    /** Test: the owner's order is used on the dashboard and on both checkouts; new bumps come first. */
    public function test_own_order() {
        list( $a, $b, $c, $new ) = $this->bumps( [ 1, 3, 2, 0 ] );
        $order = [ $new, $a, $c, $b ];
        $this->assertSame( $order, wp_list_pluck( Naxoorbu_Visibility::get_published_bumps(), 'id' ) );
        $this->assertSame( $order, $this->dashboard() );

        WC()->cart->add_to_cart( WC_Helper_Product::create_simple_product()->get_id() );
        ob_start();
        ( new Naxoorbu_Frontend() )->render_before_payment();
        preg_match_all( '/<div[^>]* data-bump-id="(\d+)"/', ob_get_clean(), $classic );
        $this->assertSame( $order, array_values( array_unique( array_map( 'intval', $classic[1] ) ) ), 'Classic checkout' );

        require_once NAXOORBU_PATH . 'includes/class-naxoorbu-blocks-integration.php';
        $data = ( new Naxoorbu_Blocks_Integration() )->get_script_data();
        $this->assertSame( $order, array_map( 'intval', wp_list_pluck( array_values( $data['bumps'] ), 'id' ) ), 'Block checkout' );
    }

    /** Test: a bump keeps its place when it is saved. */
    public function test_saving_keeps_the_place() {
        list( $a ) = $this->bumps( [ 4 ] );
        Naxoorbu_Admin::save_bump( $a, 'Renamed', [ 'headline' => 'Hi' ] );
        $this->assertSame( 4, get_post( $a )->menu_order );
        $this->assertSame( 'Renamed', get_post( $a )->post_title );
    }

    /** Test: save_bump() stores the same as the edit form, and tells extensions. */
    public function test_save_bump_is_the_same_as_the_form() {
        $settings = [
            'headline'    => '<mark>Yes!</mark> Say "hi" \\ <b>now</b>',
            'badge_text'  => 'Deal',
            'show_badge'  => '1',
            'bump_status' => 'draft',
            'products'    => [ [ 'id' => (string) $this->product, 'discount' => '150', 'discount_type' => 'percentage', 'qty' => '2', 'description' => 'It\'s <strong>good</strong>' ] ],
        ];
        list( $form ) = $this->bumps( [ 0 ] );
        delete_post_meta( $form, '_naxoorbu_settings' );
        Naxoorbu_Edit_Form::save( [ 'bump_id' => $form, 'bump_title' => 'Same', 'naxoorbu_settings' => $settings ] );

        $calls = did_action( 'naxoorbu_after_bump_saved' );
        $id    = Naxoorbu_Admin::save_bump( 0, 'Same', $settings );
        $this->assertSame( $calls + 1, did_action( 'naxoorbu_after_bump_saved' ) );
        $this->assertSame( get_post_meta( $form, '_naxoorbu_settings', true ), get_post_meta( $id, '_naxoorbu_settings', true ) );
        $this->assertSame( [ 'Same', 'draft', 'naxoorbu_order_bump' ], [ get_post( $id )->post_title, get_post_status( $id ), get_post_type( $id ) ] );
        $this->assertSame( 'Order Bump', get_post( Naxoorbu_Admin::save_bump( 0, ' ', [] ) )->post_title );
    }

    /** Test: products an extension chooses are the same everywhere: both checkouts, the cart and the price. */
    public function test_filtered_products() {
        list( $bump ) = $this->bumps( [ 0 ] );
        $other        = WC_Helper_Product::create_simple_product();
        $other->set_regular_price( 40 );
        $other->save();
        $filter = function ( $products, $id, $meta ) use ( $bump, $other ) {
            $this->assertSame( $bump, $id );
            $this->assertArrayHasKey( 'products', $meta );
            return [ [ 'id' => $other->get_id(), 'discount' => 50, 'discount_type' => 'percentage', 'qty' => 1 ] ];
        };
        WC()->cart->add_to_cart( WC_Helper_Product::create_simple_product()->get_id() );
        add_filter( 'naxoorbu_bump_products', $filter, 10, 3 );

        ob_start();
        ( new Naxoorbu_Frontend() )->render_before_payment();
        $this->assertStringContainsString( 'data-product-id="' . $other->get_id() . '"', ob_get_clean() );
        require_once NAXOORBU_PATH . 'includes/class-naxoorbu-blocks-integration.php';
        $this->assertSame( [ $other->get_id() ], wp_list_pluck( ( new Naxoorbu_Blocks_Integration() )->get_script_data()['bumps'][0]['products'], 'id' ) );
        $this->assertSame( [ [ 'bump_id' => $bump, 'product_ids' => [ $other->get_id() ] ] ], Naxoorbu_Visibility::get_visible_products() );
        $this->assertSame( $bump, Naxoorbu_Cart::find_bump_for_product( $other->get_id() ) );

        $this->assertWPError( Naxoorbu_Cart::add_bump_product( $this->product, 1, $bump ), 'The saved product is not offered now.' );
        $added = Naxoorbu_Cart::add_bump_product( $other->get_id(), 1, $bump );
        $this->assertEquals( 50, WC()->cart->get_cart_item( $added['cart_item_key'] )['naxoorbu_discount'] );
        Naxoorbu_Cart::validate_cart_items();
        $this->assertCount( 2, WC()->cart->get_cart() );
        remove_filter( 'naxoorbu_bump_products', $filter, 10 );
    }

    /** Test: extensions can add actions to each row. */
    public function test_row_actions() {
        $ids = $this->bumps( [ 0, 0 ] );
        $got = [];
        add_action( 'naxoorbu_dashboard_row_actions', function ( $id, $bump ) use ( &$got ) { $got[ $id ] = $bump->post_title; }, 10, 2 );
        $this->dashboard();
        $this->assertSame( [ $ids[1] => 'Bump 1', $ids[0] => 'Bump 0' ], $got );
    }
}
