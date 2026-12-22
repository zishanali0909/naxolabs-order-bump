<?php
/**
 * Bumps saved by the real versions 1.0.0, 1.1.0 and 1.2.0 (tests/fixtures/data) keep working:
 * nothing stored changes on update, they look and trigger as before, and opening and saving one
 * loses nothing. If a test here fails, the code would damage live stores: fix the code, not the
 * fixture.
 *
 * @package NaxolabsOrderBump
 */

require_once __DIR__ . '/helpers/class-naxoorbu-test-store.php';
require_once __DIR__ . '/helpers/class-naxoorbu-skin-cases.php';
require_once __DIR__ . '/helpers/class-naxoorbu-edit-form.php';

class Test_Old_Data extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();
        Naxoorbu_Test_Store::create();
        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        wp_get_current_user()->add_cap( 'manage_woocommerce' );
    }

    public function tear_down() {
        WC()->cart->empty_cart();
        parent::tear_down();
    }

    /**
     * Versions with saved data.
     */
    public function versions() {
        return [ '1.0.0' => [ '1.0.0' ], '1.1.0' => [ '1.1.0' ], '1.2.0' => [ '1.2.0' ] ];
    }

    /**
     * Put the bumps of one version in the database.
     *
     * @return array[] Bumps, with their stored meta.
     */
    private function load( $version ) {
        $bumps = Naxoorbu_Test_Store::load( __DIR__ . "/fixtures/data/free-$version.json" );
        foreach ( $bumps as $i => $bump ) {
            Naxoorbu_Test_Store::create_bump( $bump );
            $bumps[ $i ]['settings'] = get_post_meta( $bump['id'], '_naxoorbu_settings', true );
        }
        $this->assertCount( 10, $bumps );
        return $bumps;
    }

    /**
     * Updating the plugin and showing bumps writes nothing.
     *
     * @dataProvider versions
     */
    public function test_update_changes_no_bump( $version ) {
        $bumps = $this->load( $version );
        update_option( 'naxoorbu_version', $version );
        naxoorbu_upgrade();
        $this->draw( $bumps );

        foreach ( $bumps as $bump ) {
            $this->assertSame( $bump['settings'], get_post_meta( $bump['id'], '_naxoorbu_settings', true ), $bump['key'] );
            $this->assertSame( $bump['status'], get_post_status( $bump['id'] ), $bump['key'] );
            $this->assertSame( $bump['title'], get_post_field( 'post_title', $bump['id'], 'raw' ), $bump['key'] );
        }
    }

    /**
     * Same look on the classic checkout, same data for the block checkout, same shoppers.
     *
     * @dataProvider versions
     */
    public function test_old_bumps_look_the_same( $version ) {
        $result = Naxoorbu_Test_Store::compare( __DIR__ . "/fixtures/data/free-$version.html", $this->draw( $this->load( $version ) ) );
        $this->assertSame( $result['expected'], $result['actual'] );
    }

    /**
     * What shoppers get: who sees which bump, the markup, and the block checkout's data.
     *
     * @return string[]
     */
    private function draw( $bumps ) {
        $out       = [ 'offered' => '' ];
        $published = Naxoorbu_Visibility::get_published_bumps();
        foreach ( [ 'warranty' => Naxoorbu_Test_Store::WARRANTY, 'gift wrap' => Naxoorbu_Test_Store::GIFT_WRAP, 'phone' => Naxoorbu_Test_Store::PHONE ] as $name => $product_id ) {
            WC()->cart->empty_cart();
            WC()->cart->add_to_cart( $product_id );
            WC()->cart->calculate_totals();
            $ids = array_column( array_filter( $published, [ 'Naxoorbu_Visibility', 'is_visible' ] ), 'id' );
            sort( $ids );
            $out['offered'] .= "$name in the cart: " . implode( ' ', $ids ) . "\n";
        }
        WC()->cart->empty_cart();

        foreach ( $bumps as $bump ) {
            ob_start();
            Naxoorbu_Frontend::render_bump_list( [ [ 'id' => $bump['id'], 'meta' => $bump['settings'] ] ] );
            $out[ $bump['key'] ] = Naxoorbu_Test_Store::normalize( ob_get_clean() );
        }
        foreach ( ( new Naxoorbu_Blocks_Integration() )->get_script_data()['bumps'] as $bump ) {
            // The order of the bumps does not matter here, and later versions may add keys.
            $keys = [ 'headline', 'skin', 'layout', 'bg_color', 'text_color', 'highlight_color', 'show_badge', 'badge_text', 'show_original_price', 'show_product_image', 'image_position', 'image_width', 'position', 'trigger_type', 'trigger_products', 'minimum_order_amount', 'products' ];
            $out[ 'blocks ' . $bump['id'] ] = wp_json_encode( array_intersect_key( $bump, array_flip( $keys ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        }
        ksort( $out );
        return $out;
    }

    /**
     * Opening a bump and pressing Save keeps every stored value.
     *
     * @dataProvider versions
     */
    public function test_open_and_save_loses_nothing( $version ) {
        $lost = [];
        foreach ( $this->load( $version ) as $bump ) {
            Naxoorbu_Edit_Form::save( Naxoorbu_Edit_Form::open( $bump['id'] ) );
            $lost = array_merge( $lost, Naxoorbu_Edit_Form::lost( $bump['settings'], get_post_meta( $bump['id'], '_naxoorbu_settings', true ), $bump['key'] ) );
            $this->assertSame( $bump['title'], get_post_field( 'post_title', $bump['id'], 'raw' ), $bump['key'] );
            $this->assertSame( $bump['status'], get_post_status( $bump['id'] ), $bump['key'] );
        }
        $this->assertSame( [], $lost );
    }
}
