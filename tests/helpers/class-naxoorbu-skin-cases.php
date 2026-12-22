<?php
/**
 * The bumps drawn for the frozen skin tests: every combination that changes the markup.
 * The Pro repo holds a copy of this file.
 *
 * @package NaxolabsOrderBump
 */

if ( ! class_exists( 'Naxoorbu_Skin_Cases' ) ) {

    /**
     * Skin test cases.
     */
    class Naxoorbu_Skin_Cases {

        const BUMP = 900300;

        /**
         * Settings per case.
         *
         * @param string $skin Skin slug.
         * @return array[] Case name => { meta, added, args }
         */
        public static function all( $skin ) {
            $cases = [];
            foreach ( [ 'none', 'left', 'right' ] as $image ) {
                foreach ( [ 0, 1 ] as $badge ) {
                    foreach ( [ 0, 1 ] as $text ) {
                        $cases[ "image $image, badge $badge, text $text" ] = [ 'meta' => self::meta( $skin, $image, $badge, $text ) ];
                    }
                }
            }
            $full = self::meta( $skin, 'left', 1, 1 );

            $cases['added']             = [ 'meta' => $full, 'added' => true ];
            $cases['compact']           = [ 'meta' => $full, 'args' => [ 'compact' => true ] ];
            $cases['no original price'] = [ 'meta' => [ 'show_original_price' => 0 ] + $full ];
            $cases['custom image']      = [ 'meta' => [ 'image_type' => 'custom', 'image_custom_url' => 'https://example.org/a.png?x=1&y=2', 'image_width' => 200 ] + $full ];
            $cases['colours']           = [ 'meta' => [ $skin . '_bg_color' => '#102030', $skin . '_text_color' => '#f0e0d0', 'highlight_color' => '#00aa00' ] + $full ];
            $cases['special text']      = [
                'meta' => [
                    'headline'   => '<mark>Yes!</mark> It\'s "50% off" &amp; more: {{product_name}} हिन्दी 🎁',
                    'badge_text' => 'Today\'s "best" & हिन्दी',
                    'products'   => [ [ 'id' => Naxoorbu_Test_Store::GIFT_WRAP, 'discount' => 5.5, 'discount_type' => 'flat', 'qty' => 3, 'description' => "<h2>Title</h2>\n<p>One <strong>bold</strong> <a href=\"https://example.org/?a=1&amp;b=2\">link</a></p>\n<ul>\n<li>Point</li>\n</ul>\n\nLast line" ] ],
                ] + $full,
            ];
            $cases['two products']      = [
                'meta' => [
                    'products' => [
                        [ 'id' => Naxoorbu_Test_Store::WARRANTY, 'discount' => 0, 'discount_type' => 'percentage', 'qty' => 1, 'description' => 'First' ],
                        [ 'id' => Naxoorbu_Test_Store::SHIRT_S, 'discount' => 100, 'discount_type' => 'percentage', 'qty' => 1, 'description' => 'Second' ],
                    ],
                ] + $full,
            ];
            return $cases;
        }

        /**
         * Settings of one bump.
         */
        private static function meta( $skin, $image, $badge, $text ) {
            return [
                'headline'            => 'Yes! Add {{product_name}} to my order',
                'badge_text'          => 'Special Offer',
                'show_badge'          => $badge,
                'show_original_price' => 1,
                'show_product_image'  => 'none' === $image ? 0 : 1,
                'image_type'          => 'product',
                'image_width'         => 96,
                'image_position'      => 'none' === $image ? 'left' : $image,
                'position'            => 'before_payment',
                'trigger_type'        => 'all',
                'behaviour'           => 'add',
                'bump_status'         => 'publish',
                'skin'                => $skin,
                'products'            => [ [ 'id' => Naxoorbu_Test_Store::WARRANTY, 'discount' => 20, 'discount_type' => 'percentage', 'qty' => 1, 'description' => $text ? 'Two <strong>extra</strong> years.' : '' ] ],
            ];
        }

        /**
         * Draw every case as the classic checkout does.
         *
         * @param string $skin Skin slug.
         * @return string[] Case name => HTML.
         */
        public static function html( $skin ) {
            $out = [];
            foreach ( self::all( $skin ) as $name => $case ) {
                WC()->cart->empty_cart();
                if ( ! empty( $case['added'] ) ) {
                    WC()->cart->add_to_cart( $case['meta']['products'][0]['id'], 1, 0, [], [ 'naxoorbu_bump_id' => self::BUMP ] );
                }
                ob_start();
                Naxoorbu_Frontend::render_bump_list( [ [ 'id' => self::BUMP, 'meta' => $case['meta'] ] ], $case['args'] ?? [] );
                $out[ $name ] = Naxoorbu_Test_Store::normalize( ob_get_clean() );
            }
            WC()->cart->empty_cart();
            return $out;
        }

        /**
         * What the block checkout gets for every case.
         *
         * @param string $skin Skin slug.
         * @return array[] Case name => bump data.
         */
        public static function blocks_data( $skin ) {
            $out = [];
            foreach ( self::all( $skin ) as $name => $case ) {
                update_post_meta( self::BUMP, '_naxoorbu_settings', wp_slash( $case['meta'] ) );
                delete_transient( 'naxoorbu_published_bumps' );
                $data         = ( new Naxoorbu_Blocks_Integration() )->get_script_data();
                $out[ $name ] = json_decode( wp_json_encode( $data['bumps'][0] ), true );
            }
            return $out;
        }

        /**
         * Compare block data with a fixture: everything in the fixture must still be there with
         * the same value; new keys are fine.
         *
         * @param string $file  Fixture file.
         * @param array  $cases Case name => bump data.
         * @return string[] Differences.
         */
        public static function blocks_differences( $file, $cases ) {
            if ( ! file_exists( $file ) && '1' === getenv( 'NAXO_WRITE_FIXTURES' ) ) {
                file_put_contents( $file, wp_json_encode( $cases, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" );
            }
            $differences = [];
            foreach ( json_decode( file_get_contents( $file ), true ) as $name => $expected ) {
                self::missing( $expected, $cases[ $name ] ?? null, $name, $differences );
            }
            return $differences;
        }

        /**
         * Collect values that are missing or changed.
         */
        private static function missing( $expected, $actual, $path, &$differences ) {
            if ( is_array( $expected ) ) {
                if ( ! is_array( $actual ) ) {
                    $differences[] = "$path: missing";
                    return;
                }
                foreach ( $expected as $key => $value ) {
                    self::missing( $value, $actual[ $key ] ?? null, "$path > $key", $differences );
                }
            } elseif ( $expected != $actual ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- 80 and 80.0 are the same price.
                $differences[] = "$path: was " . wp_json_encode( $expected ) . ', is ' . wp_json_encode( $actual );
            }
        }
    }
}
