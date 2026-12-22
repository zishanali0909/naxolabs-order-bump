<?php
/**
 * Tests for the ready-made offers of the "Add New" screen.
 *
 * @package NaxolabsOrderBump
 */

class Test_Offer_Templates extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();
        $user = self::factory()->user->create( [ 'role' => 'administrator' ] );
        get_user_by( 'id', $user )->add_cap( 'manage_woocommerce' );
        wp_set_current_user( $user );
    }

    public function tear_down() {
        $_GET = [];
        parent::tear_down();
    }

    private function screen( $query ) {
        $_GET = $query;
        ob_start();
        ( new Naxoorbu_Admin() )->render_edit_page();
        return ob_get_clean();
    }

    /** Test: every offer uses texts and a skin the plugin keeps when saving. */
    public function test_offers_are_valid() {
        foreach ( Naxoorbu_Offer_Templates::all() as $slug => $offer ) {
            $clean = Naxoorbu_Admin::sanitize_settings( $offer['settings'] );
            $this->assertSame( $offer['settings'], array_intersect_key( $clean, $offer['settings'] ) + $offer['settings'], $slug );
            $this->assertSame( $offer['settings']['headline'], $clean['headline'], $slug );
            $this->assertSame( $offer['settings']['skin'], $clean['skin'], $slug );
        }
    }

    /** Test: an offer fills a new bump and nothing else. */
    public function test_fills_a_new_bump() {
        $html = $this->screen( [ 'template' => 'gift_wrap' ] );
        $this->assertStringContainsString( 'value="Gift wrap"', $html );
        $this->assertStringContainsString( 'Is it a gift?', $html );
        $this->assertSame( 'We wrap your order, so it is ready to give.', Naxoorbu_Offer_Templates::current()['description'] );

        $this->assertStringNotContainsString( 'Is it a gift?', $this->screen( [ 'template' => 'unknown' ] ) );
        $this->assertStringNotContainsString( 'Is it a gift?', $this->screen( [] ) );

        $bump = wp_insert_post( [ 'post_type' => 'naxoorbu_order_bump', 'post_title' => 'Mine', 'post_status' => 'publish' ] );
        update_post_meta( $bump, '_naxoorbu_settings', [ 'headline' => 'My own text' ] );
        $html = $this->screen( [ 'edit' => $bump, 'template' => 'gift_wrap' ] );
        $this->assertStringContainsString( 'My own text', $html );
        $this->assertStringNotContainsString( 'Is it a gift?', $html );
        $this->assertStringNotContainsString( 'naxoorbu-offers', $html );
    }

    /** Test: an offer does not get around the bump limit. */
    public function test_limit() {
        for ( $i = 0; $i < NAXOORBU_MAX_BUMPS; $i++ ) {
            wp_insert_post( [ 'post_type' => 'naxoorbu_order_bump', 'post_title' => 'Bump', 'post_status' => 'draft' ] );
        }
        $this->expectException( 'WPDieException' );
        try {
            $this->screen( [ 'template' => 'gift_wrap' ] );
        } finally {
            ob_end_clean();
        }
    }
}
