<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Naxoorbu_Offer_Templates — ready-made offers to start a new bump from.
 *
 * An offer fills in the fields of the "Add New" screen. The store owner picks the product,
 * and can change every text before saving. Existing bumps are never touched.
 *
 * @since 1.3.0
 */
class Naxoorbu_Offer_Templates {

    /**
     * All offers.
     *
     * @return array[] slug => { label, icon, title, settings: bump settings, description: text for each added product }
     */
    public static function all() {
        $offers = [
            'warranty'  => [
                'label'       => __( 'Extended warranty', 'naxolabs-order-bump' ),
                'icon'        => '🛡️',
                'title'       => __( 'Extended warranty', 'naxolabs-order-bump' ),
                'settings'    => [
                    'headline' => __( '<mark>Protect it.</mark> Add {{product_name}} for {{price}}', 'naxolabs-order-bump' ),
                    'skin'     => 'minimal',
                ],
                'description' => __( 'Get extra cover after the standard warranty ends.', 'naxolabs-order-bump' ),
            ],
            'gift_wrap' => [
                'label'       => __( 'Gift wrap', 'naxolabs-order-bump' ),
                'icon'        => '🎁',
                'title'       => __( 'Gift wrap', 'naxolabs-order-bump' ),
                'settings'    => [
                    'headline' => __( '<mark>Is it a gift?</mark> Add {{product_name}} for {{price}}', 'naxolabs-order-bump' ),
                    'skin'     => 'minimal',
                ],
                'description' => __( 'We wrap your order, so it is ready to give.', 'naxolabs-order-bump' ),
            ],
            'accessory' => [
                'label'       => __( 'Matching accessory', 'naxolabs-order-bump' ),
                'icon'        => '🧩',
                'title'       => __( 'Matching accessory', 'naxolabs-order-bump' ),
                'settings'    => [
                    'headline'           => __( '<mark>Goes well with your order:</mark> {{product_name}}', 'naxolabs-order-bump' ),
                    'badge_text'         => __( 'Save {{savings_percent}}', 'naxolabs-order-bump' ),
                    'show_badge'         => 1,
                    'show_product_image' => 1,
                    'skin'               => 'skin1',
                ],
                'description' => __( 'A useful addition to the product in your cart.', 'naxolabs-order-bump' ),
            ],
            'extra'     => [
                'label'       => __( 'Extra pack', 'naxolabs-order-bump' ),
                'icon'        => '📦',
                'title'       => __( 'Extra pack', 'naxolabs-order-bump' ),
                'settings'    => [
                    'headline'           => __( '<mark>Stock up:</mark> add {{product_name}} for {{price}}', 'naxolabs-order-bump' ),
                    'badge_text'         => __( 'Save {{savings}}', 'naxolabs-order-bump' ),
                    'show_badge'         => 1,
                    'show_product_image' => 1,
                    'skin'               => 'skin2',
                ],
                'description' => __( 'Add another pack to this order, so you do not run out.', 'naxolabs-order-bump' ),
            ],
            'priority'  => [
                'label'       => __( 'Priority handling', 'naxolabs-order-bump' ),
                'icon'        => '⏱️',
                'title'       => __( 'Priority handling', 'naxolabs-order-bump' ),
                'settings'    => [
                    'headline' => __( '<mark>Need it sooner?</mark> Add {{product_name}} for {{price}}', 'naxolabs-order-bump' ),
                    'skin'     => 'minimal',
                ],
                'description' => __( 'We prepare your order before standard orders.', 'naxolabs-order-bump' ),
            ],
        ];

        /**
         * Filter the ready-made offers on the "Add New" screen.
         *
         * @since 1.3.0
         * @param array[] $offers slug => offer, see Naxoorbu_Offer_Templates::all().
         */
        return (array) apply_filters( 'naxoorbu_offer_templates', $offers );
    }

    /**
     * The offer picked in the address of the "Add New" screen (&template=slug).
     *
     * @return array|null { slug, title, settings, description }
     */
    public static function current() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- fills in an empty form, nothing is saved.
        if ( ! empty( $_GET['edit'] ) || empty( $_GET['template'] ) || ! is_string( $_GET['template'] ) ) {
            return null;
        }
        $slug = sanitize_key( $_GET['template'] );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $offer = self::all()[ $slug ] ?? null;
        return $offer ? [
            'slug'        => $slug,
            'title'       => (string) ( $offer['title'] ?? '' ),
            'settings'    => array_diff_key( (array) ( $offer['settings'] ?? [] ), [ 'products' => 1, 'bump_status' => 1 ] ),
            'description' => (string) ( $offer['description'] ?? '' ),
        ] : null;
    }
}
