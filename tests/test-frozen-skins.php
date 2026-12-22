<?php
/**
 * Skins 1 and 2 look on every store as they did in 1.2.0. If a test here fails, the code
 * changed what live stores show: fix the code, not the fixture.
 *
 * @package NaxolabsOrderBump
 */

require_once __DIR__ . '/helpers/class-naxoorbu-test-store.php';
require_once __DIR__ . '/helpers/class-naxoorbu-skin-cases.php';

class Test_Frozen_Skins extends WP_UnitTestCase {

    public function set_up() {
        parent::set_up();
        Naxoorbu_Test_Store::create();
        Naxoorbu_Test_Store::create_bump( [ 'id' => Naxoorbu_Skin_Cases::BUMP, 'title' => 'Frozen', 'status' => 'publish', 'meta' => [] ] );
    }

    public function tear_down() {
        WC()->cart->empty_cart();
        parent::tear_down();
    }

    /** Test: the markup of the classic checkout. */
    public function test_classic_markup() {
        foreach ( [ 'skin1', 'skin2' ] as $skin ) {
            $result = Naxoorbu_Test_Store::compare( __DIR__ . "/fixtures/frozen/$skin.html", Naxoorbu_Skin_Cases::html( $skin ) );
            $this->assertSame( $result['expected'], $result['actual'], "$skin changed on the classic checkout." );
        }
    }

    /** Test: the data the block checkout draws from. */
    public function test_blocks_data() {
        foreach ( [ 'skin1', 'skin2' ] as $skin ) {
            $this->assertSame( [], Naxoorbu_Skin_Cases::blocks_differences( __DIR__ . "/fixtures/frozen/$skin-blocks.json", Naxoorbu_Skin_Cases::blocks_data( $skin ) ), "$skin changed on the block checkout." );
        }
    }

    /** Test: the styles. New rules belong in a new file, or at the end of this one. */
    public function test_styles() {
        $old = str_replace( "\r\n", "\n", file_get_contents( __DIR__ . '/fixtures/frozen/frontend.css' ) );
        $now = str_replace( "\r\n", "\n", file_get_contents( NAXOORBU_PATH . 'frontend/css/frontend.css' ) );
        $this->assertStringStartsWith( rtrim( $old ), $now, 'The styles of Skins 1 and 2 changed.' );
    }
}
