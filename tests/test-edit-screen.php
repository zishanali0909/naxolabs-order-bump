<?php
/**
 * Tests for the skin choice and the preview on the edit screen.
 *
 * @package NaxolabsOrderBump
 */

class Test_Edit_Screen extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        wp_get_current_user()->add_cap( 'manage_woocommerce' );
    }

    public function tear_down() {
        $_GET = $_POST = $_REQUEST = [];
        remove_all_filters( 'naxoorbu_pro_active' );
        remove_all_filters( 'naxoorbu_allowed_skins' );
        parent::tear_down();
    }

    private function screen( $settings ) {
        $bump = wp_insert_post( [ 'post_type' => 'naxoorbu_order_bump', 'post_title' => 'Edit', 'post_status' => 'publish' ] );
        update_post_meta( $bump, '_naxoorbu_settings', $settings );
        $_GET['edit'] = $bump;
        ob_start();
        ( new Naxoorbu_Admin() )->render_edit_page();
        return ob_get_clean();
    }

    /** Test: the dropdown the gallery reads is there, with the saved skin, also when it is not available. */
    public function test_skin_dropdown() {
        $html = $this->screen( [ 'skin' => 'minimal' ] );
        $this->assertStringContainsString( '<select name="naxoorbu_settings[skin]"', $html );
        $this->assertMatchesRegularExpression( '/<option value="minimal"\s+selected=\'selected\'>Minimal</', $html );
        $this->assertStringContainsString( 'name="naxoorbu_settings[minimal_accent_color]"', $html );
        $this->assertStringContainsString( 'id="naxoorbu-colors-skin1" style="display:none', $html );
        $this->assertStringContainsString( 'id="naxoorbu-colors-minimal" style="display:flex', $html );
        $this->assertStringContainsString( 'naxoorbu-layout-parts', $html, 'The preview is the real bump.' );

        $this->assertMatchesRegularExpression( '/<option value="skin3" selected>\s*Skin 3 \(not available now\)</', $this->screen( [ 'skin' => 'skin3' ] ) );

        add_filter( 'naxoorbu_allowed_skins', function ( $skins ) { return array_merge( $skins, [ 'skin3' ] ); } );
        $this->assertMatchesRegularExpression( '/<option value="skin3"\s+selected=\'selected\'>Skin 3</', $this->screen( [ 'skin' => 'skin3' ] ) );
    }

    /** Test: the link to more skins shows only without Pro. */
    public function test_more_skins_link() {
        $this->assertStringContainsString( 'naxoorbu-more-skins', $this->screen( [] ) );
        add_filter( 'naxoorbu_pro_active', '__return_true' );
        $this->assertStringNotContainsString( 'naxoorbu-more-skins', $this->screen( [] ) );
    }

    /** Test: the preview shows the settings, with a sample while there is no product. */
    public function test_preview() {
        $product = new WC_Product_Simple();
        $product->set_name( 'Gift <b>box</b>' );
        $product->set_regular_price( '40' );
        $product->save();

        $meta = Naxoorbu_Admin::sanitize_settings( [ 'skin' => 'minimal', 'headline' => 'Add {{product_name}}', 'show_badge' => 1, 'badge_text' => 'Hot', 'show_original_price' => 1, 'products' => [ [ 'id' => $product->get_id(), 'discount' => 50, 'description' => 'Nice' ] ] ] );
        $html = Naxoorbu_Frontend::preview_bump( 0, $meta );
        foreach ( [ 'Add Gift', '>Hot<', '20.00', '40.00', '<p>Nice</p>' ] as $text ) {
            $this->assertStringContainsString( $text, $html );
        }
        $this->assertStringContainsString( 'Product name', Naxoorbu_Frontend::preview_bump( 0, [ 'products' => [] ] + $meta ) );
    }
}
