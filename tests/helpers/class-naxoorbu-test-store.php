<?php
/**
 * A small store with fixed product and bump IDs, for tests that compare output or saved data
 * with fixtures (tests/fixtures). The Pro repo holds a copy of this file.
 *
 * @package NaxolabsOrderBump
 */

if ( ! class_exists( 'Naxoorbu_Test_Store' ) ) {

    /**
     * Test store and fixture helpers.
     */
    class Naxoorbu_Test_Store {

        const WARRANTY  = 900001; // Simple, 100.00, with an image.
        const GIFT_WRAP = 900002; // Simple, 50.00, on sale for 40.00, no image.
        const SHIRT     = 900003; // Variable (Size).
        const SHIRT_S   = 900004; // Its variation "S", 30.00.
        const PHONE     = 900005; // Simple, 500.00, in the category; what shoppers buy.
        const CATEGORY  = 900010; // Stands for the category in fixtures; its real ID differs.
        const IMAGE     = 900021;

        /** @var int ID of the category in this database. */
        public static $category_id = 0;

        /**
         * Create the products and category.
         */
        public static function create() {
            update_option( 'woocommerce_currency', 'USD' );
            update_option( 'woocommerce_currency_pos', 'left' );
            update_option( 'woocommerce_price_num_decimals', 2 );
            update_option( 'woocommerce_price_decimal_sep', '.' );
            update_option( 'woocommerce_price_thousand_sep', ',' );
            update_option( 'woocommerce_calc_taxes', 'no' );

            wp_insert_post( [ 'import_id' => self::IMAGE, 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_title' => 'Image', 'post_mime_type' => 'image/jpeg' ] );
            update_post_meta( self::IMAGE, '_wp_attached_file', '2026/01/warranty.jpg' );
            update_post_meta( self::IMAGE, '_wp_attachment_metadata', [ 'width' => 800, 'height' => 800, 'file' => '2026/01/warranty.jpg', 'sizes' => [] ] );

            self::product( self::WARRANTY, 'Extended Warranty', '100', '', self::IMAGE );
            self::product( self::GIFT_WRAP, 'Gift Wrap & Card', '50', '40' );
            self::product( self::PHONE, 'Phone', '500' );

            $attribute = new WC_Product_Attribute();
            $attribute->set_name( 'Size' );
            $attribute->set_options( [ 'S', 'M' ] );
            $attribute->set_visible( true );
            $attribute->set_variation( true );
            self::post( self::SHIRT, 'product', 'Basic T-shirt' );
            wp_set_object_terms( self::SHIRT, 'variable', 'product_type' );
            $shirt = new WC_Product_Variable( self::SHIRT );
            $shirt->set_attributes( [ $attribute ] );
            $shirt->save();
            self::post( self::SHIRT_S, 'product_variation', 'Basic T-shirt - S', self::SHIRT );
            $variation = new WC_Product_Variation( self::SHIRT_S );
            $variation->set_parent_id( self::SHIRT );
            $variation->set_attributes( [ 'size' => 'S' ] );
            $variation->set_regular_price( '30' );
            $variation->set_stock_status( 'instock' );
            $variation->save();
            WC_Product_Variable::sync( self::SHIRT );

            $term              = wp_insert_term( 'Phones', 'product_cat' );
            self::$category_id = is_wp_error( $term ) ? (int) $term->get_error_data() : (int) $term['term_id'];
            wp_set_object_terms( self::PHONE, [ self::$category_id ], 'product_cat' );
        }

        /**
         * Create a simple product.
         */
        private static function product( $id, $name, $regular, $sale = '', $image = 0 ) {
            self::post( $id, 'product', $name );
            wp_set_object_terms( $id, 'simple', 'product_type' );
            $product = new WC_Product_Simple( $id );
            $product->set_regular_price( $regular );
            $product->set_sale_price( $sale );
            $product->set_stock_status( 'instock' );
            $product->set_image_id( $image );
            $product->save();
        }

        /**
         * Insert a post with a fixed ID.
         */
        private static function post( $id, $type, $title, $parent = 0, $status = 'publish' ) {
            $created = wp_insert_post( [ 'import_id' => $id, 'post_type' => $type, 'post_status' => $status, 'post_title' => $title, 'post_parent' => $parent ] );
            if ( (int) $created !== (int) $id ) {
                throw new Exception( "Post ID $id is taken; the test database is not clean." );
            }
        }

        /**
         * Bumps saved by an old plugin version.
         *
         * @param string $file Fixture file.
         * @return array[] { id, key, title, status, meta }
         */
        public static function load( $file ) {
            $data = json_decode( file_get_contents( $file ), true );
            return $data['bumps'];
        }

        /**
         * Put a fixture bump in the database exactly as the old version left it.
         *
         * @param array $bump Fixture bump.
         */
        public static function create_bump( $bump ) {
            self::post( $bump['id'], 'naxoorbu_order_bump', wp_slash( $bump['title'] ), 0, $bump['status'] );
            foreach ( $bump['meta'] as $key => $value ) {
                update_post_meta( $bump['id'], $key, wp_slash( self::swap_category( $value, self::CATEGORY, self::$category_id ) ) );
            }
            delete_transient( 'naxoorbu_published_bumps' );
        }

        /**
         * Replace the category ID in a bump's settings.
         */
        public static function swap_category( $value, $from, $to ) {
            if ( is_array( $value ) && isset( $value['trigger_categories'] ) && is_array( $value['trigger_categories'] ) ) {
                foreach ( $value['trigger_categories'] as $i => $id ) {
                    if ( (int) $id === (int) $from ) $value['trigger_categories'][ $i ] = $to;
                }
            }
            return $value;
        }

        /**
         * HTML as a browser reads it: one element or text per line, entities decoded, whitespace
         * and the spelling of inline styles made uniform. WordPress versions write the same HTML
         * differently (e.g. "&#036;" and "&#36;"), which is no difference to a shopper.
         *
         * @param string $html HTML.
         * @return string
         */
        public static function normalize( $html ) {
            $previous = libxml_use_internal_errors( true );
            $dom      = new DOMDocument();
            $dom->loadHTML( '<?xml encoding="utf-8" ?><div>' . $html . '</div>' );
            libxml_clear_errors();
            libxml_use_internal_errors( $previous );

            $lines = [];
            foreach ( $dom->getElementsByTagName( 'body' )->item( 0 )->firstChild->childNodes as $node ) {
                self::describe( $node, 0, $lines );
            }
            return implode( "\n", $lines ) . "\n";
        }

        /**
         * One node of normalize().
         */
        private static function describe( $node, $depth, &$lines ) {
            $indent = str_repeat( '  ', $depth );
            if ( XML_TEXT_NODE === $node->nodeType ) {
                $text = trim( preg_replace( '/[ \t\r\n]+/', ' ', $node->nodeValue ) );
                if ( '' !== $text ) $lines[] = $indent . $text;
                return;
            }
            if ( XML_ELEMENT_NODE !== $node->nodeType ) return; // Comments.

            $attributes = [];
            foreach ( $node->attributes as $attribute ) {
                $value = trim( preg_replace( '/\s+/', ' ', $attribute->value ) );
                if ( 'style' === $attribute->name ) {
                    $value = rtrim( preg_replace( '/\s*([:;])\s*/', '$1', $value ), ';' );
                }
                $attributes[ $attribute->name ] = ' ' . $attribute->name . '="' . $value . '"';
            }
            ksort( $attributes ); // WordPress 7.2 writes them in another order.
            $lines[] = $indent . '<' . $node->nodeName . implode( '', $attributes ) . '>';
            foreach ( $node->childNodes as $child ) {
                self::describe( $child, $depth + 1, $lines );
            }
        }

        /**
         * Compare named pieces of text with a fixture file. A missing file is written only when
         * NAXO_WRITE_FIXTURES=1; an existing one is never overwritten: delete it on purpose first.
         *
         * @param string   $file  Fixture file.
         * @param string[] $cases Case name => text.
         * @return array { expected: string[], actual: string[] }
         */
        public static function compare( $file, $cases ) {
            if ( ! file_exists( $file ) && '1' === getenv( 'NAXO_WRITE_FIXTURES' ) ) {
                $out = '';
                foreach ( $cases as $name => $text ) {
                    $out .= "=== $name ===\n" . rtrim( $text ) . "\n";
                }
                file_put_contents( $file, $out );
            }
            if ( ! file_exists( $file ) ) {
                throw new Exception( "Fixture missing: $file" );
            }
            $parts    = preg_split( '/^=== (.+) ===\n/m', str_replace( "\r\n", "\n", file_get_contents( $file ) ), -1, PREG_SPLIT_DELIM_CAPTURE );
            $expected = [];
            for ( $i = 1; $i < count( $parts ); $i += 2 ) {
                $expected[ $parts[ $i ] ] = rtrim( $parts[ $i + 1 ] );
            }
            return [ 'expected' => $expected, 'actual' => array_map( 'rtrim', $cases ) ];
        }
    }
}
