<?php
/**
 * Tests for the sales of each bump on the dashboard.
 *
 * @package NaxolabsOrderBump
 */

class Test_Dashboard_Sales extends WP_UnitTestCase {

    private function order( $bump, $total ) {
        $order = wc_create_order();
        $item  = new WC_Order_Item_Product();
        $item->set_product( WC_Helper_Product::create_simple_product() );
        $item->set_quantity( 1 );
        $item->set_subtotal( $total );
        $item->set_total( $total );
        $item->add_meta_data( '_naxoorbu_bump_id', $bump, true );
        $order->add_item( $item );
        $order->calculate_totals( false );
        $order->set_status( 'completed' );
        $order->save();
        return [ $order, $item->get_id() ];
    }

    /** Test: each row has its own orders and revenue; the card is the total, with a deleted bump too. */
    public function test_rows_and_total() {
        $bumps = [];
        foreach ( [ 'One', 'Two', 'None' ] as $title ) {
            $bumps[ $title ] = wp_insert_post( [ 'post_type' => 'naxoorbu_order_bump', 'post_title' => $title, 'post_status' => 'publish' ] );
        }
        list( $order, $item ) = $this->order( $bumps['One'], 100 );
        $this->order( $bumps['One'], 50 );
        $this->order( $bumps['Two'], 7.35 );
        $this->order( 987654, 1000 ); // Its bump is gone.
        wc_create_refund( [ 'order_id' => $order->get_id(), 'amount' => 30, 'line_items' => [ $item => [ 'qty' => 0, 'refund_total' => 30 ] ] ] );

        ob_start();
        ( new Naxoorbu_Admin() )->render_dashboard();
        $html = ob_get_clean();

        preg_match_all( '~<strong>(One|Two|None)</strong>.*?sales-orders">(\d+)<.*?sales-revenue">(.*?)</td>~s', $html, $rows, PREG_SET_ORDER );
        $found = [];
        foreach ( $rows as $row ) {
            $found[ $row[1] ] = $row[2] . ' / ' . html_entity_decode( wp_strip_all_tags( $row[3] ) );
        }
        ksort( $found );
        $this->assertSame( [ 'None' => '0 / $0.00', 'One' => '2 / $120.00', 'Two' => '1 / $7.35' ], $found );

        $total = Naxoorbu_Order_Query::get_totals()['revenue'];
        $this->assertSame( 1127.35, round( $total, 2 ) );
        $this->assertStringContainsString( wp_kses_post( wc_price( $total ) ), $html );
    }
}
