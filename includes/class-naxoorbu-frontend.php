<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Naxoorbu_Frontend — Renders order bumps on the WooCommerce checkout page.
 *
 * Handles both classic shortcode-based checkout and Block checkout.
 *
 * @since   1.0.0
 * @package NaxolabsOrderBump
 */
class Naxoorbu_Frontend {

    /**
     * Places on the checkout a bump can show at, in the order of the page.
     *
     * @since 1.3.0
     */
    const POSITIONS = [ 'after_customer', 'before_order_review', 'before_payment', 'after_payment' ];

    public function __construct() {
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );

        // Classic checkout hooks
        // Inside WooCommerce's columns, after or before what they hold: many themes float the columns
        // (e.g. Astra, OceanWP, Storefront), and anything printed between them lands in the wrong place.
        add_action( 'woocommerce_checkout_shipping', [ $this, 'render_after_customer' ], 50 );
        add_action( 'woocommerce_checkout_order_review', [ $this, 'render_before_order_review' ], 5 );
        add_action( 'woocommerce_review_order_before_payment', [ $this, 'render_before_payment' ], 5 );
        add_action( 'woocommerce_review_order_before_submit',  [ $this, 'render_after_payment'  ], 5 );
        add_filter( 'woocommerce_update_order_review_fragments', [ $this, 'add_slot_fragments' ] );

        // Invalidate bump cache when a bump is saved/updated/deleted
        add_action( 'save_post_naxoorbu_order_bump',   [ $this, 'clear_bump_cache' ] );
        add_action( 'delete_post',            [ $this, 'clear_bump_cache' ] );
    }

    /**
     * Clear the cached bumps transient.
     */
    public function clear_bump_cache() {
        delete_transient( Naxoorbu_Visibility::CACHE_KEY );
    }

    /**
     * Enqueue frontend CSS/JS on the classic checkout. The block checkout gets its
     * assets from Naxoorbu_Blocks_Integration.
     *
     * @since 1.0.0
     */
    public function enqueue_assets() {
        if ( ! is_checkout() || $this->is_block_checkout() ) return;
        self::enqueue_classic_assets();
    }

    /**
     * Bump styles and script for bumps rendered by PHP (classic checkout, and other places
     * an extension renders them with render_bump_list(), e.g. Pro on the cart page).
     *
     * @since 1.2.0
     */
    public static function enqueue_classic_assets() {
        wp_enqueue_style(  'naxoorbu-frontend', NAXOORBU_URL . 'frontend/css/frontend.css', [], filemtime( plugin_dir_path( dirname( __FILE__ ) ) . 'frontend/css/frontend.css' ) );
        self::enqueue_parts_style( 'naxoorbu-frontend' );
        wp_enqueue_script( 'naxoorbu-frontend', NAXOORBU_URL . 'frontend/js/frontend.js', ['jquery'], filemtime( plugin_dir_path( dirname( __FILE__ ) ) . 'frontend/js/frontend.js' ), true );
        wp_localize_script( 'naxoorbu-frontend', 'naxoorbuFrontend', [
            'ajaxUrl'         => Naxoorbu_Languages::ajax_url( admin_url( 'admin-ajax.php' ) ),
            'nonce'           => wp_create_nonce('naxoorbu_frontend_nonce'),
            'i18n'            => [
                'error'           => __( 'Something went wrong.', 'naxolabs-order-bump' ),
                'connectionError' => __( 'Connection error. Please try again.', 'naxolabs-order-bump' ),
            ],
        ]);
    }

    /**
     * Styles of the "parts" layout, the shared markup of the newer skins (see Naxoorbu_Skins).
     *
     * @since 1.3.0
     * @param string $after Handle of the bump styles they build on.
     */
    public static function enqueue_parts_style( $after ) {
        wp_enqueue_style( 'naxoorbu-parts', NAXOORBU_URL . 'frontend/css/parts.css', [ $after ], filemtime( NAXOORBU_PATH . 'frontend/css/parts.css' ) );
    }

    /**
     * Check if the current checkout page uses WooCommerce Block checkout. A store can have more than the
     * one page set in WooCommerce (another language, a page builder), so the opened page counts.
     */
    private function is_block_checkout() {
        if ( wp_doing_ajax() ) return false; // Only the classic checkout updates and orders this way.
        $post = get_post( did_action( 'wp' ) && is_page() ? get_queried_object_id() : wc_get_page_id( 'checkout' ) );
        return $post && has_block( 'woocommerce/checkout', $post );
    }

    private function get_bumps( $position ) {
        $out = [];

        foreach ( Naxoorbu_Visibility::get_published_bumps() as $bump_data ) {
            if ( self::get_position( $bump_data['meta'] ) !== $position ) continue;
            if ( ! in_array( 'checkout', self::get_placements( $bump_data ), true ) ) continue;
            if ( ! Naxoorbu_Visibility::is_visible( $bump_data ) ) continue;

            $out[] = $bump_data;
        }

        /**
         * Fires after bumps list is prepared, before rendering.
         *
         * @param array  $out      List of bump data arrays.
         * @param string $position Checkout position.
         */
        do_action( 'naxoorbu_bumps_displayed', $out, $position );

        return $out;
    }


    /**
     * Where on the checkout a bump shows. The positions added in 1.3.0 are saved in their own
     * setting; `position` then holds the nearest one older versions know.
     *
     * @since 1.3.0
     * @param array $meta Bump settings.
     * @return string One of POSITIONS.
     */
    public static function get_position( $meta ) {
        $position = ! empty( $meta['checkout_position'] ) ? $meta['checkout_position'] : ( $meta['position'] ?? 'before_payment' );
        return in_array( $position, self::POSITIONS, true ) ? $position : 'before_payment';
    }

    /**
     * Whether a bump that is on uses a position of the checkout, whatever its rules say now.
     *
     * @since 1.3.0
     * @param string $position One of POSITIONS.
     * @return bool
     */
    public static function is_position_used( $position ) {
        foreach ( Naxoorbu_Visibility::get_published_bumps() as $bump_data ) {
            if ( self::get_position( $bump_data['meta'] ) === $position && in_array( 'checkout', self::get_placements( $bump_data ), true ) ) return true;
        }
        return false;
    }

    /** Tags only an extension can fill in. A text with one that stays empty is not shown as it is. */
    const EXTRA_TAGS = [ '{{difference}}', '{{old_product}}' ];

    /**
     * Texts for the price tags of a bump product, e.g. {{savings}}: the prices the shopper sees.
     * Without a saving, the savings tags are empty.
     *
     * @since 1.3.0
     * @param WC_Product $product Product.
     * @param float      $offer   Price in the bump, see bump_price().
     * @param int        $bump_id Bump ID (0 = not known).
     * @return string[] Tag => plain text.
     */
    public static function price_tags( $product, $offer, $bump_id = 0 ) {
        return self::bump_tags( self::price_texts( self::price_html( $product, $offer ), floatval( $product->get_regular_price() ), $offer ), $product, $offer, $bump_id );
    }

    /**
     * Let extensions fill in more tags.
     *
     * @since 1.3.0
     * @param string[]   $tags    Tag => plain text.
     * @param WC_Product $product Product.
     * @param float      $offer   Price in the bump.
     * @param int        $bump_id Bump ID (0 = not known).
     * @return string[]
     */
    public static function bump_tags( $tags, $product, $offer, $bump_id ) {
        /**
         * Filter the tags of the texts of a bump product, see EXTRA_TAGS.
         *
         * @since 1.3.0
         * @param string[]   $tags    Tag => plain text.
         * @param WC_Product $product Product.
         * @param float      $offer   Price in the bump.
         * @param int        $bump_id Bump ID (0 = not known).
         */
        return (array) apply_filters( 'naxoorbu_bump_tags', $tags, $product, $offer, (int) $bump_id );
    }

    /**
     * Texts for the price tags from amounts in the shopper's currency.
     *
     * @since 1.3.0
     * @param string $price_html Price in the bump, as shown.
     * @param float  $regular    Regular price.
     * @param float  $offer      Price in the bump.
     * @return string[] Tag => plain text.
     */
    public static function price_texts( $price_html, $regular, $offer ) {
        $plain  = function ( $html ) { return html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ); };
        $saving = round( $regular, wc_get_price_decimals() ) - round( $offer, wc_get_price_decimals() );
        // Rounded down, never up; the tiny addition undoes float noise (20% would become 19).
        $percent = $saving > 0 && $regular > 0 ? (int) floor( $saving / $regular * 100 + 0.0001 ) : 0;

        return [
            '{{price}}'           => $plain( $price_html ),
            '{{regular_price}}'   => $plain( wc_price( $regular ) ),
            '{{savings}}'         => $saving > 0 ? $plain( wc_price( $saving ) ) : '',
            '{{savings_percent}}' => $percent > 0 ? $percent . '%' : '',
        ];
    }

    /**
     * Fill in {{product_name}} and the price tags in a bump text, the same for both checkouts.
     *
     * @since 1.3.0
     * @param string   $text Text or HTML with tags.
     * @param string   $name Product name.
     * @param string[] $tags See price_tags().
     * @param bool     $html Whether $text is HTML (the values are then escaped).
     * @return string Empty when a tag of an extension can't be filled in.
     */
    public static function merge_tags( $text, $name, $tags, $html = true ) {
        foreach ( self::EXTRA_TAGS as $tag ) {
            if ( '' === (string) ( $tags[ $tag ] ?? '' ) && false !== strpos( (string) $text, $tag ) ) return '';
        }
        $values = [ '{{product_name}}' => $html ? $name : html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) ] + $tags; // Names can hold "&amp;".
        return strtr( (string) $text, $html ? array_map( 'esc_html', $values ) : $values );
    }

    /**
     * Headline with its tags filled in; the standard one when it can't be shown as written.
     *
     * @since 1.3.0
     * @param string   $text Headline.
     * @param string   $name Product name.
     * @param string[] $tags See price_tags().
     * @return string HTML.
     */
    public static function merge_headline( $text, $name, $tags ) {
        $merged = self::merge_tags( $text, $name, $tags );
        return '' === $merged && '' !== (string) $text ? self::merge_tags( __( 'Yes! Add {{product_name}} to my order', 'naxolabs-order-bump' ), $name, $tags ) : $merged;
    }

    /**
     * Badge text with its tags filled in; empty when it announces a saving and there is none.
     *
     * @since 1.3.0
     * @param string   $text Badge text.
     * @param string   $name Product name.
     * @param string[] $tags See price_tags().
     * @return string Plain text.
     */
    public static function merge_badge( $text, $name, $tags ) {
        foreach ( [ '{{savings}}', '{{savings_percent}}' ] as $tag ) {
            if ( '' === $tags[ $tag ] && false !== strpos( (string) $text, $tag ) ) return '';
        }
        return self::merge_tags( $text, $name, $tags, false );
    }

    /**
     * The settings of one product of a bump, as they count for the current shopper.
     *
     * @since 1.3.0
     * @param array $pm      { id, discount, discount_type, qty, description }.
     * @param int   $bump_id Bump ID.
     * @return array
     */
    public static function product_settings( $pm, $bump_id ) {
        $pm = Naxoorbu_Languages::translate_offer( $bump_id, $pm );
        /**
         * Filter the settings of a bump product before its price is worked out for display
         * (e.g. another discount for a group of shoppers). The cart has its own filter,
         * naxoorbu_cart_item_data: use both.
         *
         * @since 1.3.0
         * @param array $pm         { id, discount, discount_type, qty, description }.
         * @param int   $bump_id    Bump ID.
         * @param int   $product_id Product ID.
         */
        return (array) apply_filters( 'naxoorbu_bump_product_settings', $pm, (int) $bump_id, (int) ( $pm['id'] ?? 0 ) );
    }

    /**
     * Colour of the highlighted (<mark>) words in a bump's headline — shared by the
     * classic and the block checkout. Bumps saved before 1.2.0 get the default.
     *
     * @since 1.2.0
     * @param array $meta Bump settings.
     * @return string Hex colour.
     */
    public static function highlight_color( $meta ) {
        return sanitize_hex_color( $meta['highlight_color'] ?? '' ) ?: '#E15334';
    }

    /**
     * Skin, base layout and header colors for a bump — shared by the classic
     * checkout and the block checkout so both look the same.
     *
     * A skin that is not available (e.g. a Pro skin while Pro or its module is
     * off) falls back to Skin 1 with Skin 1 colors, instead of a half-styled mix.
     *
     * @since 1.1.0
     * @param array $meta Bump settings.
     * @return array { skin: string, layout: 'skin1'|'skin2'|'parts', bg_color: string, text_color: string }
     */
    public static function get_skin_style( $meta ) {
        $skin = $meta['skin'] ?? 'skin1';
        if ( ! in_array( $skin, Naxoorbu_Skins::allowed(), true ) ) {
            $skin = 'skin1';
        }
        $layout = Naxoorbu_Skins::layout( $skin );

        // Resolve header colors per skin (extensible for Pro skins).
        $skin_color_map = [];
        foreach ( Naxoorbu_Skins::registry() as $slug => $registered ) {
            $skin_color_map[ $slug ] = [
                'bg'   => $registered['colors']['bg']['default'] ?? '#ffffff',
                'text' => $registered['colors']['text']['default'] ?? '#1f2937',
            ];
        }
        $skin_color_map = apply_filters( 'naxoorbu_skin_color_defaults', $skin_color_map );
        $skin_key       = isset( $skin_color_map[ $skin ] ) ? $skin : 'skin1';
        $color_defaults = $skin_color_map[ $skin_key ];

        return array(
            'skin'       => $skin,
            'layout'     => $layout,
            'bg_color'   => $meta[ $skin_key . '_bg_color' ] ?? $color_defaults['bg'],
            'text_color' => $meta[ $skin_key . '_text_color' ] ?? $color_defaults['text'],
        );
    }

    public function render_after_customer() {
        if ( ! $this->is_block_checkout() && self::is_position_used( 'after_customer' ) ) $this->render_slot( 'after_customer' );
    }
    public function render_before_order_review() {
        if ( ! $this->is_block_checkout() && self::is_position_used( 'before_order_review' ) ) $this->render_slot( 'before_order_review' );
    }
    public function render_before_payment() {
        if ( $this->is_block_checkout() ) return; // The block checkout renders bumps via blocks-checkout.js.
        $this->render_slot( 'before_payment' );
    }
    public function render_after_payment() {
        if ( $this->is_block_checkout() ) return; // The block checkout renders bumps via blocks-checkout.js.
        $this->render_bumps('after_payment');
    }

    /**
     * Bumps of a position outside WooCommerce's payment box, in an element WooCommerce can replace
     * when the checkout updates (the payment box is replaced as a whole). Printed even when empty,
     * so a bump can appear once the cart or the address matches its rules.
     *
     * @since 1.3.0
     * @param string $position Checkout position.
     */
    private function render_slot( $position ) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in render_single_bump().
        echo $this->get_slot( $position );
    }

    /**
     * Markup of render_slot().
     *
     * @since 1.3.0
     * @param string $position Checkout position.
     * @return string
     */
    private function get_slot( $position ) {
        ob_start();
        $this->render_bumps( $position );
        return sprintf( '<div class="naxoorbu-bumps-slot" data-slot="%1$s">%2$s</div>', esc_attr( $position ), trim( ob_get_clean() ) );
    }

    /**
     * Classic checkout: send the bumps outside the payment box with every update of the checkout.
     *
     * @since 1.3.0
     * @param array $fragments Selector => HTML.
     * @return array
     */
    public function add_slot_fragments( $fragments ) {
        if ( $this->is_block_checkout() ) return $fragments;

        foreach ( [ 'after_customer', 'before_order_review', 'before_payment' ] as $position ) {
            if ( 'before_payment' !== $position && ! self::is_position_used( $position ) ) continue;
            $fragments[ '.naxoorbu-bumps-slot[data-slot="' . $position . '"]' ] = $this->get_slot( $position );
        }
        return $fragments;
    }

    private function render_bumps( $position ) {
        // No cap here: the bump limit applies when creating bumps, so every published
        // bump keeps showing (e.g. after Pro is deactivated), same as the block checkout.
        $bumps = $this->get_bumps( $position );

        /**
         * Fires before bump rendering on checkout.
         *
         * @param array  $bumps    List of bump data arrays.
         * @param string $position Checkout position, one of POSITIONS.
         */
        do_action( 'naxoorbu_before_checkout', $bumps, $position );

        self::render_bump_list( $bumps );
    }

    /**
     * Where a bump shows. The checkout is the default; extensions add other places
     * (e.g. Pro: cart page) through the `naxoorbu_bump_placements` filter.
     *
     * @since 1.2.0
     * @param array $bump_data [ 'id' => int, 'meta' => array ].
     * @return string[] Placement slugs, e.g. [ 'checkout', 'cart' ].
     */
    public static function get_placements( $bump_data ) {
        /**
         * Filter where a bump shows.
         *
         * @since 1.2.0
         * @param string[] $placements Placement slugs. Default [ 'checkout' ].
         * @param array    $bump_data  [ 'id' => int, 'meta' => array ].
         */
        return array_values( array_unique( (array) apply_filters( 'naxoorbu_bump_placements', [ 'checkout' ], $bump_data ) ) );
    }

    /**
     * Render bumps with the classic markup (enqueue_classic_assets() handles the checkboxes).
     *
     * @since 1.2.0
     * @param array $bumps List of [ 'id' => int, 'meta' => array ], already checked as visible.
     * @param array $args {
     *     Optional.
     *
     *     @type int[] $skip_products Product IDs not to offer (e.g. the product being viewed).
     *     @type bool  $skip_added    Leave out products already added from the bump. Default false
     *                                (at checkout they stay, so they can be unticked).
     *     @type bool  $compact       Headline and price only, without the image and description
     *                                (e.g. a small mini-cart dropdown). Default false.
     *     @type string $place        Where the list is on the page (e.g. 'cart'), for element IDs that stay
     *                                unique when a bump shows twice. Default 'checkout'. Since 1.3.0.
     * }
     */
    public static function render_bump_list( $bumps, $args = [] ) {
        $args = wp_parse_args( $args, [ 'skip_products' => [], 'skip_added' => false, 'compact' => false ] );
        foreach ( $bumps as $b ) {
            ob_start();
            self::render_single_bump( $b['id'], $b['meta'], [ 'test' => ! empty( $b['test'] ) ] + $args );
            $html = ob_get_clean();

            /**
             * Filter the rendered HTML of a single bump.
             *
             * @param string $html    The bump HTML output.
             * @param int    $bump_id The bump post ID.
             * @param array  $meta    The bump settings.
             */
            $html = apply_filters( 'naxoorbu_bump_html', $html, $b['id'], $b['meta'] );
            if ( ! empty( $b['test'] ) && '' !== trim( $html ) ) {
                echo '<div class="naxoorbu-test-label">' . esc_html( self::test_label() ) . '</div>';
            }
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML is built safely above, filter allows customization
            echo $html;
        }
    }

    /**
     * Label above a bump in test mode, for store managers.
     *
     * @since 1.3.0
     * @return string
     */
    public static function test_label() {
        return __( 'Test mode: shoppers do not see this offer', 'naxolabs-order-bump' );
    }

    /**
     * The price the shopper pays for a bump product, as the cart charges it: the discount applies
     * to the stored price, then the product's price filters (e.g. currency conversion) run.
     *
     * @since 1.2.0
     * @param WC_Product $product Product.
     * @param array      $pm      The bump's settings for this product.
     * @return float
     */
    public static function bump_price( $product, $pm ) {
        if ( floatval( $pm['discount'] ?? 0 ) <= 0 ) {
            return floatval( $product->get_price() );
        }
        $offer = Naxoorbu_Discount::offer_price( $product->get_price( 'edit' ), $pm['discount'], $pm['discount_type'] ?? 'percentage' );
        return Naxoorbu_Discount::shown_price( $product, $offer );
    }

    /**
     * Price HTML for a bump product; a subscription also shows its billing details
     * (e.g. "₹150 / month"), worded by WooCommerce Subscriptions.
     *
     * @since 1.2.0
     * @param WC_Product $product Product.
     * @param float      $amount  Price.
     * @return string
     */
    public static function price_html( $product, $amount ) {
        $html = wc_price( $amount );
        if ( class_exists( 'WC_Subscriptions_Product' ) && WC_Subscriptions_Product::is_subscription( $product ) ) {
            $html = WC_Subscriptions_Product::get_price_string( $product, [ 'price' => $html ] );
        }
        /**
         * Filter the price of a bump product as shown to the shopper.
         *
         * @since 1.3.0
         * @param string     $html    Price HTML.
         * @param WC_Product $product Product.
         * @param float      $amount  Price.
         */
        return (string) apply_filters( 'naxoorbu_bump_price_html', $html, $product, $amount );
    }

    /**
     * What stands where a bump shows its price. The amount the shopper pays does not change here.
     *
     * @since 1.3.0
     * @param WC_Product $product Product.
     * @param float      $amount  Price in the bump.
     * @param int        $bump_id Bump ID.
     * @param string     $html    Price as shown, when it is known already.
     * @return array { html: string, regular: bool (whether the crossed-out price may show) }
     */
    public static function shown_offer( $product, $amount, $bump_id, $html = '' ) {
        /**
         * Filter what stands where a bump shows its price (e.g. only the extra price of an upgrade).
         *
         * @since 1.3.0
         * @param array      $shown   { html, regular }.
         * @param WC_Product $product Product.
         * @param float      $amount  Price in the bump.
         * @param int        $bump_id Bump ID.
         */
        return (array) apply_filters( 'naxoorbu_shown_offer', [ 'html' => '' !== $html ? $html : self::price_html( $product, $amount ), 'regular' => true ], $product, $amount, (int) $bump_id );
    }

    /**
     * One product of a bump of the "parts" layout as the store shows it, for the preview on the edit
     * screen: with a sample product while the bump has none. No cart, rules or tracking involved.
     *
     * @since 1.3.0
     * @param int   $bump_id Bump ID (0 for a new bump).
     * @param array $meta    Clean bump settings.
     * @param int   $index   Which of the bump's products to show.
     * @return string HTML.
     */
    public static function preview_bump( $bump_id, $meta, $index = 0 ) {
        ob_start();
        self::render_parts_bump( self::preview_values( $bump_id, $meta, $index ) );
        return trim( ob_get_clean() );
    }

    /**
     * Values for render_parts_bump() for a preview, see preview_bump().
     *
     * @since 1.3.0
     * @param int   $bump_id Bump ID (0 for a new bump).
     * @param array $meta    Clean bump settings.
     * @param int   $index   Which of the bump's products to show.
     * @return array
     */
    public static function preview_values( $bump_id, $meta, $index = 0 ) {
        $products = array_values( (array) ( $meta['products'] ?? [] ) );
        $pm       = $products[ $index ] ?? $products[0] ?? [];
        $product  = $pm ? wc_get_product( $pm['id'] ?? 0 ) : null;
        if ( ! $product ) {
            $pm      = [ 'discount' => 20, 'discount_type' => 'percentage', 'qty' => 1, 'description' => __( 'A short text about the product.', 'naxolabs-order-bump' ) ];
            $product = new WC_Product_Simple();
            $product->set_name( __( 'Product name', 'naxolabs-order-bump' ) );
            $product->set_regular_price( '100' );
            $product->set_price( '100' );
        }

        $offer   = self::bump_price( $product, $pm );
        $regular = floatval( $product->get_regular_price() );
        $image   = '';
        if ( ! empty( $meta['show_product_image'] ) ) {
            $image = 'custom' === ( $meta['image_type'] ?? 'product' ) && ! empty( $meta['image_custom_url'] )
                ? $meta['image_custom_url']
                : ( wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_thumbnail' ) ?: wc_placeholder_img_src( 'woocommerce_thumbnail' ) );
        }

        $price_html = '<div class="naxoorbu-bump-prices">'
            . ( ! empty( $meta['show_original_price'] ) && $regular > $offer ? '<del class="naxoorbu-price-orig">' . wc_price( $regular ) . '</del>' : '' )
            . '<span class="naxoorbu-price-final">' . self::price_html( $product, $offer ) . '</span></div>';

        $tags  = self::price_tags( $product, $offer );
        $tags += [ '{{difference}}' => $tags['{{price}}'], '{{old_product}}' => __( 'the product in the cart', 'naxolabs-order-bump' ) ]; // Samples: there is no cart here.
        $parts = Naxoorbu_Skins::parts( $bump_id, $meta );

        return [
            'id'          => 'naxoorbu-preview-item',
            'input_id'    => 'naxoorbu-preview-item-input',
            'skin'        => self::get_skin_style( $meta )['skin'],
            'parts'       => $parts,
            'highlight'   => self::highlight_color( $meta ),
            'product_id'  => $product->get_id(),
            'bump_id'     => $bump_id,
            'bump_name'   => '',
            'qty'         => intval( $pm['qty'] ?? 1 ),
            'name'        => $product->get_name(),
            'price'       => $offer,
            'added'       => false,
            'badge'       => self::merge_badge( Naxoorbu_Skins::badge( $meta, 'parts' === self::get_skin_style( $meta )['layout'] ? $parts : null ), $product->get_name(), $tags ),
            'image'       => $image,
            'headline'    => self::merge_headline( wp_kses_post( $meta['headline'] ?? '' ), $product->get_name(), $tags ),
            'description' => wpautop( self::merge_tags( $pm['description'] ?? '', $product->get_name(), $tags ) ),
            'price_html'  => $price_html,
        ];
    }

    /**
     * Print a bump of the "parts" layout, the one markup of all newer skins. PartsBump in
     * blocks-checkout.js prints the same structure: change both together.
     *
     * The description is printed even when empty (and then hidden), so that an A/B test can fill it.
     *
     * @since 1.3.0
     * @param array $b Values computed in render_single_bump(); see there.
     */
    public static function render_parts_bump( $b ) {
        $parts   = $b['parts'];
        $classes = array_merge(
            [ 'naxoorbu-bump-wrap', 'naxoorbu-layout-parts', 'naxoorbu-skin-' . $b['skin'] ],
            $parts['classes'],
            $b['added'] ? [ 'naxoorbu-bump-is-added' ] : [],
            '' !== (string) $b['badge'] ? [ 'naxoorbu-has-badge' ] : []
        );
        $style = '--naxoorbu-highlight:' . $b['highlight'] . ';';
        foreach ( $parts['vars'] as $name => $value ) {
            $style .= $name . ':' . $value . ';';
        }
        ?>
        <div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>"
             style="<?php echo esc_attr( $style ); ?>"
             id="<?php echo esc_attr( $b['id'] ); ?>"
             data-product-id="<?php echo intval( $b['product_id'] ); ?>"
             data-bump-id="<?php echo intval( $b['bump_id'] ); ?>"
             data-qty="<?php echo intval( $b['qty'] ); ?>"
             data-bump-name="<?php echo esc_attr( $b['bump_name'] ); ?>"
             data-name="<?php echo esc_attr( $b['name'] ); ?>"
             data-price="<?php echo esc_attr( $b['price'] ); ?>">
            <?php if ( '' !== (string) $b['badge'] ) : ?>
                <div class="naxoorbu-bump-badge"><?php echo esc_html( $b['badge'] ); ?></div>
            <?php endif; ?>
            <?php if ( $b['image'] && ! in_array( 'naxoorbu-media-none', $parts['classes'], true ) ) : ?>
                <div class="naxoorbu-part-media"><img src="<?php echo esc_url( $b['image'] ); ?>" alt="<?php echo esc_attr( $b['name'] ); ?>"></div>
            <?php endif; ?>
            <div class="naxoorbu-part-main">
                <label class="naxoorbu-part-title" for="<?php echo esc_attr( $b['input_id'] ); ?>"><span class="naxoorbu-bump-headline-text"><?php echo wp_kses_post( $b['headline'] ); ?></span></label>
                <?php
                $text    = trim( wp_kses_post( $b['description'] ) );
                $details = '' !== $text ? $parts['labels']['details'] : '';
                if ( '' !== $details ) :
                    ?>
                    <details class="naxoorbu-part-details"><summary><?php echo esc_html( $details ); ?></summary><div class="naxoorbu-bump-description"><?php echo $text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses_post() above. ?></div></details>
                <?php else : ?>
                <div class="naxoorbu-bump-description"><?php echo $text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses_post() above. ?></div>
                <?php endif; ?>
            </div>
            <div class="naxoorbu-part-price" id="<?php echo esc_attr( $b['input_id'] ); ?>-price"><?php echo wp_kses_post( trim( $b['price_html'] ) ); ?></div>
            <label class="naxoorbu-part-control">
                <input type="checkbox" id="<?php echo esc_attr( $b['input_id'] ); ?>" class="naxoorbu-bump-checkbox" aria-describedby="<?php echo esc_attr( $b['input_id'] ); ?>-price" <?php checked( $b['added'] ); ?>>
                <span class="naxoorbu-bump-checkmark" aria-hidden="true"></span>
                <span class="naxoorbu-part-control-label"><span class="naxoorbu-part-add"><?php echo esc_html( $parts['labels']['add'] ); ?></span><span class="naxoorbu-part-added"><?php echo esc_html( $parts['labels']['added'] ); ?></span></span>
            </label>
            <?php echo $b['extras'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Printed by extensions, see render_extras(). ?>
        </div>
        <?php
    }

    /**
     * Let extensions print something at the end of a bump (e.g. a countdown). The block checkout has
     * the JavaScript filter `naxoorbu.bumpExtras` for the same.
     *
     * @since 1.3.0
     * @param int   $bump_id    Bump ID.
     * @param int   $product_id Product ID.
     * @param array $meta       Bump settings.
     */
    private static function render_extras( $bump_id, $product_id, $meta ) {
        /**
         * Fires at the end of each bump product, inside its box. Output must be escaped; an element
         * with the class naxoorbu-bump-extra fits every skin.
         *
         * @since 1.3.0
         * @param int   $bump_id    Bump ID.
         * @param int   $product_id Product ID.
         * @param array $meta       Bump settings.
         */
        do_action( 'naxoorbu_after_bump_content', $bump_id, $product_id, $meta );
    }

    private static function render_single_bump( $bump_id, $meta, $args = [ 'skip_products' => [], 'skip_added' => false, 'compact' => false ] ) {
        $products_meta = Naxoorbu_Visibility::get_bump_products( $bump_id, $meta );
        if ( empty($products_meta) ) return;

        /**
         * Fires before a single bump is rendered.
         *
         * @param int   $bump_id The bump post ID.
         * @param array $meta    The bump settings.
         */
        do_action( 'naxoorbu_before_bump_render', $bump_id, $meta );

        $shown           = Naxoorbu_Languages::translate_bump( $bump_id, $meta );
        $headline        = $shown['headline']  ?? 'Yes! Add {{product_name}} to my order';
        $show_orig       = !empty( $meta['show_original_price'] );
        $skin_style         = self::get_skin_style( $meta );
        $skin               = $skin_style['skin'];
        $header_color       = $skin_style['bg_color'];
        $header_text_color  = $skin_style['text_color'];
        $show_img        = !empty( $meta['show_product_image'] );
        $img_type        = $meta['image_type'] ?? 'product';
        $img_width       = intval( $meta['image_width'] ?? 96 );
        $img_position    = $meta['image_position'] ?? 'left';
        $img_custom_url  = $meta['image_custom_url'] ?? '';

        $parts           = 'parts' === $skin_style['layout'] ? Naxoorbu_Skins::parts( $bump_id, $meta ) : null;
        $badge_template  = Naxoorbu_Skins::badge( $shown, $parts );
        $show_badge      = '' !== $badge_template;

        $offered_ids = Naxoorbu_Visibility::get_offered_product_ids( [ 'id' => $bump_id, 'meta' => $meta ] );

        foreach ( $products_meta as $idx => $pm ) {
            if ( ! in_array( intval( $pm['id'] ?? 0 ), $offered_ids, true ) ) continue;
            if ( in_array( intval( $pm['id'] ), array_map( 'intval', (array) $args['skip_products'] ), true ) ) continue;
            if ( $args['skip_added'] && Naxoorbu_Visibility::has_bump_item_in_cart( $bump_id, intval( $pm['id'] ) ) ) continue;

            $product = wc_get_product( $pm['id'] ?? 0 );
            if ( !$product ) continue;
            $pm = self::product_settings( $pm, $bump_id );

            if ( empty( $args['test'] ) ) { // The store manager's own tests are not counted.
                /**
                 * Triggered when a bump product is rendered on checkout.
                 *
                 * @param int $bump_id    Bump ID.
                 * @param int $product_id Product ID.
                 */
                do_action( 'naxoorbu_bump_rendered', $bump_id, $product->get_id() );
            }

            $regular     = floatval( $product->get_regular_price() );
            $offer_price = self::bump_price( $product, $pm );

            $prod_name    = $product->get_name();
            $tags         = self::price_tags( $product, $offer_price, $bump_id );
            $shown_offer  = self::shown_offer( $product, $offer_price, $bump_id );
            $description  = self::merge_tags( mb_substr( $pm['description'] ?? '', 0, 2000 ), $prod_name, $tags );
            $badge_text   = self::merge_badge( $badge_template, $prod_name, $tags );
            $in_cart      = Naxoorbu_Visibility::has_bump_item_in_cart( $bump_id, $product->get_id() );
            $headline_html = self::merge_headline( wp_kses_post( $headline ), $prod_name, $tags );

            // Build image HTML if enabled
            $img_html = '';
            if ( $show_img ) {
                if ( $img_type === 'custom' && $img_custom_url ) {
                    $img_src = esc_url($img_custom_url);
                } else {
                    $img_src = wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_single' );
                }
                if ( $img_src ) {
                    $w = max(50, min(200, $img_width));
                    $img_html = '<img src="'.esc_url($img_src).'" alt="'.esc_attr($prod_name).'" style="width:'.$w.'px;height:'.$w.'px;object-fit:cover;border-radius:6px;flex-shrink:0;display:block;">';
                }
            }

            if ( ! empty( $args['compact'] ) ) {
                $description = '';
                $img_html    = '';
            }

            $wrap_id     = 'naxoorbu-bump-' . $bump_id . '-' . $idx;
            $added_class = $in_cart ? 'naxoorbu-bump-is-added' : '';

            // Price HTML (wc_price already returns safe HTML)
            ob_start(); ?>
            <div class="naxoorbu-bump-prices">
                <?php if ( $show_orig && $regular > $offer_price && ! empty( $shown_offer['regular'] ) ): ?>
                    <del class="naxoorbu-price-orig"><?php echo wp_kses_post( wc_price( $regular ) ); ?></del>
                <?php endif; ?>
                <span class="naxoorbu-price-final"><?php echo wp_kses_post( $shown_offer['html'] ); ?></span>
            </div>
            <?php
            $price_html = ob_get_clean();

            if ( $parts ) {
                ob_start();
                self::render_extras( $bump_id, $product->get_id(), $meta );
                $extras = ob_get_clean();
                self::render_parts_bump( [
                    'extras'      => $extras,
                    'id'          => $wrap_id,
                    'input_id'    => $wrap_id . '-' . sanitize_html_class( $args['place'] ?? 'checkout' ),
                    'skin'        => $skin,
                    'parts'       => $parts,
                    'highlight'   => self::highlight_color( $meta ),
                    'product_id'  => $product->get_id(),
                    'bump_id'     => $bump_id,
                    'bump_name'   => get_post_field( 'post_title', $bump_id ),
                    'qty'         => intval( $pm['qty'] ?? 1 ),
                    'name'        => $prod_name,
                    'price'       => wc_format_decimal( $offer_price, wc_get_price_decimals() ),
                    'added'       => $in_cart,
                    'badge'       => $show_badge ? $badge_text : '',
                    'image'       => $img_html ? $img_src : '',
                    'headline'    => $headline_html,
                    'description' => '' !== $description ? wpautop( $description ) : '',
                    'price_html'  => $price_html,
                ] );
                continue;
            }
            ?>

            <div class="naxoorbu-bump-wrap naxoorbu-skin-<?php echo esc_attr( $skin ); ?> <?php echo esc_attr( $added_class ); ?> <?php echo ( $show_badge && $badge_text ) ? 'naxoorbu-has-badge' : ''; ?>"
                 style="--naxoorbu-header-color:<?php echo esc_attr( $header_color ); ?>;--naxoorbu-header-text:<?php echo esc_attr( $header_text_color ); ?>;--naxoorbu-highlight:<?php echo esc_attr( self::highlight_color( $meta ) ); ?>;"
                 id="<?php echo esc_attr( $wrap_id ); ?>"
                 data-product-id="<?php echo intval( $product->get_id() ); ?>"
                 data-bump-id="<?php echo intval( $bump_id ); ?>"
                 data-qty="<?php echo intval( $pm['qty'] ?? 1 ); ?>"
                 data-bump-name="<?php echo esc_attr( get_post_field( 'post_title', $bump_id ) ); ?>"
                 data-name="<?php echo esc_attr( $prod_name ); ?>"
                 data-price="<?php echo esc_attr( wc_format_decimal( $offer_price, wc_get_price_decimals() ) ); ?>">

                <?php if ( $skin_style['layout'] === 'skin2' ): ?>
                    <!-- ═══ SKIN 2: Teal border, badge above, image+text row, CTA bottom ═══ -->

                    <?php if ( $show_badge && $badge_text ): ?>
                        <div class="naxoorbu-bump-badge"><?php echo esc_html( $badge_text ); ?></div>
                    <?php endif; ?>

                    <?php $body_pt = ( $show_badge && $badge_text ) ? 28 : 12; ?>
                    <div style="display:flex;gap:14px;align-items:flex-start;padding:<?php echo absint( $body_pt ); ?>px 16px 10px;">
                        <?php if ( $img_html ): ?>
                            <div style="flex-shrink:0;"><?php echo wp_kses_post( $img_html ); ?></div>
                        <?php endif; ?>
                        <?php if ( $description ): ?>
                            <div style="flex:1;min-width:0;">
                                <div class="naxoorbu-bump-description"><?php echo wp_kses_post( wpautop( $description ) ); ?></div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div style="border-top:1.5px dashed #2bbfbf;padding:10px 14px;display:flex;align-items:center;gap:8px;background:<?php echo esc_attr( $header_color ); ?>;">
                        <div class="naxoorbu-bump-arrow" style="display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;min-width:20px;flex-shrink:0;">
                            <svg width="12" height="12" viewBox="0 0 12 12" fill="none" xmlns="http://www.w3.org/2000/svg" style="display:block;overflow:visible;">
                                <path d="M1 6H11M11 6L7 2M11 6L7 10" stroke="#E15334" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </div>
                        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;flex:1;margin:0;">
                            <input type="checkbox" class="naxoorbu-bump-checkbox" <?php checked( $in_cart ); ?>>
                            <span class="naxoorbu-bump-checkmark"></span>
                            <span class="naxoorbu-bump-cta-headline" style="font-size:14px;font-weight:700;color:<?php echo esc_attr( $header_text_color ); ?>;"><?php echo wp_kses_post( $headline_html ); ?></span>
                        </label>
                        <?php echo wp_kses_post( $price_html ); ?>
                    </div>
                    <?php self::render_extras( $bump_id, $product->get_id(), $meta ); ?>

                <?php else: ?>
                    <!-- ═══ SKIN 1: Classic yellow header ═══ -->
                    <?php if ( $show_badge && $badge_text ): ?>
                        <div class="naxoorbu-bump-badge"><?php echo esc_html( $badge_text ); ?></div>
                    <?php endif; ?>
                    <div class="naxoorbu-bump-headline-row" style="display:flex !important; align-items:center !important; flex-wrap:nowrap !important; gap:8px; padding:<?php echo esc_attr( ( $show_badge && $badge_text ) ? '28px' : '11px' ); ?> 12px 11px 12px; background:<?php echo esc_attr( $header_color ); ?> !important; color:<?php echo esc_attr( $header_text_color ); ?> !important;">
                        <div class="naxoorbu-bump-arrow" style="display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;min-width:20px;flex-shrink:0;align-self:center;">
                            <svg width="12" height="12" viewBox="0 0 12 12" fill="none" xmlns="http://www.w3.org/2000/svg" style="display:block;overflow:visible;">
                                <path d="M1 6H11M11 6L7 2M11 6L7 10" stroke="#E15334" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </div>
                        <label class="naxoorbu-bump-check-label" style="display:inline-flex !important;align-items:center !important;gap:8px;flex:1;min-width:0;cursor:pointer;margin:0;padding:0;font-weight:normal;">
                            <input type="checkbox" class="naxoorbu-bump-checkbox" <?php checked( $in_cart ); ?>>
                            <span class="naxoorbu-bump-checkmark"></span>
                            <span class="naxoorbu-bump-headline-text"><?php echo wp_kses_post( $headline_html ); ?></span>
                        </label>
                        <?php echo wp_kses_post( $price_html ); ?>
                    </div>
                    <?php if ( $description || $img_html ): ?>
                        <div class="naxoorbu-bump-body">
                            <?php if ( $img_html && $img_position === 'left' ): ?>
                                <div class="naxoorbu-bump-body-inner naxoorbu-img-left naxoorbu-bump-description">
                                    <div class="naxoorbu-bump-body-img naxoorbu-float-left"><?php echo wp_kses_post( $img_html ); ?></div>
                                    <?php if ( $description ): echo wp_kses_post( wpautop( $description ) ); endif; ?>
                                </div>
                            <?php elseif ( $img_html && $img_position === 'right' ): ?>
                                <div class="naxoorbu-bump-body-inner naxoorbu-img-right naxoorbu-bump-description">
                                    <div class="naxoorbu-bump-body-img naxoorbu-float-right"><?php echo wp_kses_post( $img_html ); ?></div>
                                    <?php if ( $description ): echo wp_kses_post( wpautop( $description ) ); endif; ?>
                                </div>
                            <?php else: ?>
                                <?php if ( $description ): ?><div class="naxoorbu-bump-description"><?php echo wp_kses_post( wpautop( $description ) ); ?></div><?php endif; ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php self::render_extras( $bump_id, $product->get_id(), $meta ); ?>

                <?php endif; ?>
            </div>
            <?php
        }
    }
}
