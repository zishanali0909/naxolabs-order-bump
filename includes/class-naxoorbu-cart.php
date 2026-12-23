<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Naxoorbu_Cart — Shared cart logic for adding/removing bump products.
 *
 * Used by the classic checkout AJAX handlers and by the Store API
 * (cart/extensions) callback that powers the block checkout, so both
 * flows tag cart items and fire hooks exactly the same way.
 *
 * @since 1.1.0
 */
class Naxoorbu_Cart {

    /**
     * Store API namespace used with extensionCartUpdate() in blocks-checkout.js.
     */
    const STORE_API_NAMESPACE = 'naxolabs-order-bump';

    /**
     * Add a bump product to the cart.
     *
     * @since 1.1.0
     * @since 1.3.0 Added $args.
     * @param int   $pid     Product ID.
     * @param int   $qty     Quantity (clamped to 1–99).
     * @param int   $bump_id Bump post ID (0 = resolve from product).
     * @param array $args    What the shopper chose, for extensions (e.g. product options): see the
     *                       naxoorbu_resolve_bump_item filter. Comes from the request: never trust it.
     * @return array|WP_Error { added: bool, already: bool, cart_item_key: string } or error.
     */
    public static function add_bump_product( $pid, $qty = 1, $bump_id = 0, $args = [] ) {
        $pid     = absint( $pid );
        $bump_id = absint( $bump_id );
        $args    = self::clean_args( $args );

        if ( ! $pid ) {
            return new WP_Error( 'invalid_product', __( 'Invalid product.', 'naxolabs-order-bump' ) );
        }

        // Requests without a bump ID (e.g. cached older scripts) — resolve it from the product.
        if ( ! $bump_id ) {
            $bump_id = self::find_bump_for_product( $pid );
        }
        $qty = self::allowed_quantity( $qty, $pid, $bump_id );

        // Already added from a bump (e.g. the same bump ticked in two places on the page)?
        // Checked first: the checks below are for adding, and the item is already there.
        // Only an item with chosen options goes on, as the shopper may have chosen others.
        $existing_key  = self::find_bump_item_key( $pid );
        $existing_item = $existing_key ? WC()->cart->get_cart_item( $existing_key ) : [];
        if ( $existing_key && ( ! $args || empty( $existing_item['naxoorbu_offer_id'] ) || (int) $existing_item['naxoorbu_bump_id'] !== $bump_id ) ) {
            return [ 'added' => false, 'already' => true, 'cart_item_key' => $existing_key ];
        }

        // Never trust the request: the offer must exist, include this product and be
        // available to this shopper right now (trigger, schedule and display rules).
        if ( $bump_id && ! self::is_offer_available( $bump_id, $pid ) ) {
            return new WP_Error( 'offer_unavailable', __( 'This offer is no longer available.', 'naxolabs-order-bump' ) );
        }

        $bump_meta    = $bump_id ? get_post_meta( $bump_id, '_naxoorbu_settings', true ) : [];
        $offers       = $bump_id ? Naxoorbu_Visibility::get_bump_products( $bump_id, $bump_meta ) : []; // Read before the cart changes.
        $replace_keys = self::replaced_by( $bump_meta, $bump_id );

        $product = wc_get_product( $pid );
        if ( ! $product || ! self::can_offer( $product, $bump_id ) ) {
            return new WP_Error( 'product_unavailable', __( 'This product is not available.', 'naxolabs-order-bump' ) );
        }

        /**
         * Filter which variation of an offered product is added, from what the shopper chose. The
         * price does not come from here: it is always the variation's own, with the bump's discount.
         *
         * @since 1.3.0
         * @param array|WP_Error $chosen  { variation_id: int, variation: string[] (attributes) }, or an
         *                                error to refuse the request with its message.
         * @param WC_Product     $product Offered product.
         * @param int            $bump_id Bump ID.
         * @param array          $args    What the shopper chose, from the request: never trust it.
         */
        $chosen = apply_filters( 'naxoorbu_resolve_bump_item', [ 'variation_id' => 0, 'variation' => [] ], $product, $bump_id, $args );
        if ( is_wp_error( $chosen ) ) {
            return $chosen;
        }
        $variation_id = absint( $chosen['variation_id'] ?? 0 );
        $attributes   = (array) ( $chosen['variation'] ?? [] );
        if ( $variation_id ) {
            $product = wc_get_product( $variation_id );
            if ( ! $product instanceof WC_Product_Variation || $product->get_parent_id() !== $pid || 'publish' !== $product->get_status() ) {
                return new WP_Error( 'product_unavailable', __( 'This product is not available.', 'naxolabs-order-bump' ) );
            }
        } elseif ( $product instanceof WC_Product_Variable ) {
            return new WP_Error( 'choose_options', __( 'Please choose the product options first.', 'naxolabs-order-bump' ) );
        } elseif ( $product instanceof WC_Product_Variation ) {
            // A variation is added with its own attributes (WooCommerce resolves its parent product).
            $attributes = $product->get_variation_attributes();
        }

        if ( $existing_key && (int) $existing_item['variation_id'] === $variation_id && (array) $existing_item['variation'] === $attributes ) {
            return [ 'added' => false, 'already' => true, 'cart_item_key' => $existing_key ];
        }
        if ( ! self::fits_cart( $product, array_merge( $replace_keys, array_filter( [ $existing_key ] ) ) ) || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
            return new WP_Error( 'product_unavailable', __( 'This product is not available.', 'naxolabs-order-bump' ) );
        }

        // Already in the cart at its normal price? Offering it again would only add a second line.
        if ( in_array( Naxoorbu_Languages::original_id( $pid ), Naxoorbu_Visibility::get_cart_product_ids(), true ) ) {
            return new WP_Error( 'already_in_cart', __( 'This product is already in your cart.', 'naxolabs-order-bump' ) );
        }

        // Other options for an item that is there already: the new one takes its place. Items a
        // "Replace" bump took out come back with it, and are replaced again below.
        if ( $existing_key ) {
            WC()->cart->remove_cart_item( $existing_key );
            $replace_keys = self::replaced_by( $bump_meta, $bump_id );
        }

        $cart_item_data = [];
        if ( $variation_id ) {
            $cart_item_data['naxoorbu_offer_id'] = $pid; // The bump lists the product, not the variation.
        }
        if ( $bump_id ) {
            $cart_item_data['naxoorbu_bump_id'] = $bump_id;

            // "Replace" behaviour: the bump takes the place of the items that triggered it.
            // They are remembered on the bump item, so unticking it puts them back.
            if ( $replace_keys ) {
                $cart_item_data['naxoorbu_replaced'] = self::describe_items( $replace_keys );
            }
            foreach ( $offers as $bp ) {
                if ( Naxoorbu_Languages::is_same( $bp['id'] ?? 0, $pid ) ) {
                    $cart_item_data['naxoorbu_discount']      = floatval( $bp['discount'] ?? 0 );
                    $cart_item_data['naxoorbu_discount_type'] = sanitize_text_field( $bp['discount_type'] ?? 'percentage' );
                    break;
                }
            }
        }

        /**
         * Filter cart item data before adding bump product to cart.
         * Extendable via filters.
         *
         * @param array $cart_item_data Cart item data with bump info.
         * @param int   $pid           Product ID being added.
         * @param int   $bump_id       Bump post ID.
         */
        $cart_item_data = apply_filters( 'naxoorbu_cart_item_data', $cart_item_data, $pid, $bump_id );

        // Replaced items leave first, so the cart the bump joins is the one it was checked against
        // (e.g. WooCommerce Subscriptions' rules). WooCommerce keeps them, with all their data, to
        // restore them later.
        foreach ( $replace_keys as $key ) {
            WC()->cart->remove_cart_item( $key );
        }

        $cart_item_key = WC()->cart->add_to_cart( $pid, $qty, $variation_id, $attributes, $cart_item_data );
        if ( ! $cart_item_key ) {
            // Not added: the replaced items come back as they were.
            foreach ( $replace_keys as $key ) {
                WC()->cart->restore_cart_item( $key );
            }
            if ( $existing_key ) {
                WC()->cart->restore_cart_item( $existing_key );
            }
            return new WP_Error( 'add_failed', __( 'Could not add product to cart.', 'naxolabs-order-bump' ) );
        }

        do_action( 'naxoorbu_bump_added_to_cart', $bump_id, $pid, $cart_item_key );

        return [ 'added' => true, 'already' => false, 'cart_item_key' => $cart_item_key ];
    }

    /**
     * What the shopper chose, as sent by the browser: names and texts only, limited in number and
     * length. Values can be slugs with encoded characters, so they are compared, never printed.
     *
     * @since 1.3.0
     * @param mixed $raw Raw values (unslashed).
     * @return string[]
     */
    private static function clean_args( $raw ) {
        $clean = [];
        foreach ( array_slice( is_array( $raw ) ? $raw : [], 0, 30, true ) as $name => $value ) {
            if ( is_scalar( $value ) ) {
                $clean[ sanitize_title( $name ) ] = mb_substr( wp_check_invalid_utf8( (string) $value ), 0, 200 );
            }
        }
        return $clean;
    }

    /**
     * Quantity a bump may add of a product.
     *
     * @since 1.3.0
     * @param mixed $qty     Quantity asked for.
     * @param int   $pid     Product ID the bump lists.
     * @param int   $bump_id Bump ID.
     * @return int
     */
    private static function allowed_quantity( $qty, $pid, $bump_id ) {
        /**
         * Filter the quantity a bump adds, or an added bump item is changed to (e.g. a minimum and maximum).
         *
         * @since 1.3.0
         * @param int $qty     Quantity, 1 to 99.
         * @param int $pid     Product ID the bump lists.
         * @param int $bump_id Bump ID.
         */
        return max( 1, min( 99, (int) apply_filters( 'naxoorbu_bump_quantity', max( 1, min( 99, intval( $qty ) ) ), (int) $pid, (int) $bump_id ) ) );
    }

    /**
     * Change the quantity of a product added from a bump.
     *
     * @since 1.3.0
     * @param int $pid     Product ID.
     * @param int $qty     Quantity.
     * @param int $bump_id Bump post ID (0 = any bump).
     * @return int|WP_Error The new quantity, or error.
     */
    public static function update_bump_quantity( $pid, $qty, $bump_id = 0 ) {
        $key  = self::find_bump_item_key( absint( $pid ), absint( $bump_id ) );
        $item = $key ? WC()->cart->get_cart_item( $key ) : [];
        if ( ! $item ) {
            return new WP_Error( 'not_in_cart', __( 'This offer is no longer in your cart.', 'naxolabs-order-bump' ) );
        }

        $product = $item['data'];
        $qty     = $product->is_sold_individually() ? 1 : self::allowed_quantity( $qty, absint( $pid ), (int) $item['naxoorbu_bump_id'] );
        if ( ! $product->has_enough_stock( $qty ) ) {
            return new WP_Error( 'not_enough_stock', __( 'There is not enough stock for this quantity.', 'naxolabs-order-bump' ) );
        }
        WC()->cart->set_quantity( $key, $qty );
        return $qty;
    }

    /**
     * Remove a bump product from the cart.
     *
     * Only the item added from a bump is removed; the same product added by the
     * shopper at its normal price is never touched.
     *
     * @since 1.1.0
     * @param int $pid     Product ID.
     * @param int $bump_id Bump post ID (0 = any bump).
     * @return bool|WP_Error True if removed, false if it was not in the cart, or error.
     */
    public static function remove_bump_product( $pid, $bump_id = 0 ) {
        $pid = absint( $pid );
        if ( ! $pid ) {
            return new WP_Error( 'invalid_product', __( 'Invalid product.', 'naxolabs-order-bump' ) );
        }

        $key = self::find_bump_item_key( $pid, absint( $bump_id ) );
        if ( ! $key ) {
            return false;
        }

        WC()->cart->remove_cart_item( $key );
        return true;
    }

    /**
     * Whether the shopper got a cart item on top of what they chose themselves: from a bump, or as a
     * free gift. An extension that gives gifts marks them with the cart item key `naxoorbu_gift`.
     * Such items never decide which bumps show, and "Replace" bumps leave them alone.
     *
     * @since 1.3.0
     * @param array $item Cart item.
     * @return bool
     */
    public static function is_extra( $item ) {
        return ! empty( $item['naxoorbu_bump_id'] ) || ! empty( $item['naxoorbu_gift'] );
    }

    /**
     * Cart item key of a product added from a bump.
     *
     * Returns the first matching item in cart order, i.e. the item the shopper ticked;
     * items other modules add under the same bump afterwards (e.g. a BOGO bonus) follow it.
     *
     * @since 1.1.0
     * @param int $pid     Product ID.
     * @param int $bump_id Bump post ID (0 = any bump).
     * @return string Cart item key, or '' if none.
     */
    public static function find_bump_item_key( $pid, $bump_id = 0 ) {
        if ( ! function_exists( 'WC' ) || ! WC()->cart ) return '';

        foreach ( WC()->cart->get_cart() as $key => $item ) {
            $item_bump = (int) ( $item['naxoorbu_bump_id'] ?? 0 );
            if ( ! $item_bump || ! Naxoorbu_Languages::is_same( self::item_offer_id( $item ), $pid ) ) continue;
            if ( $bump_id && $item_bump !== (int) $bump_id ) continue;
            return $key;
        }
        return '';
    }

    /**
     * Bump products in the cart, so the page can tick exactly those. In a store with several
     * languages each is listed in all of them, as the page can be in another one than the cart.
     *
     * @since 1.3.0
     * @return string[] "bumpId:productId".
     */
    public static function get_bump_items() {
        $items = [];
        foreach ( WC()->cart->get_cart() as $item ) {
            if ( ! empty( $item['naxoorbu_bump_id'] ) ) {
                foreach ( Naxoorbu_Languages::all_ids( self::item_offer_id( $item ) ) as $id ) {
                    $items[] = (int) $item['naxoorbu_bump_id'] . ':' . $id;
                }
            }
        }
        return array_values( array_unique( $items ) );
    }

    /**
     * Whether a product can be offered in a bump: added to the cart with one click, without
     * the shopper choosing options.
     *
     * @since 1.2.0
     * @since 1.3.0 Added $bump_id.
     * @param WC_Product $product Product.
     * @param int        $bump_id Bump ID (0 = a bump that is being edited).
     * @return bool
     */
    public static function can_offer( $product, $bump_id = 0 ) {
        /**
         * Filter whether a product can be offered in a bump (e.g. a variable product, where the
         * shopper chooses the options inside the bump: see naxoorbu_resolve_bump_item).
         *
         * @since 1.3.0
         * @param bool       $can_offer Whether it can be offered.
         * @param WC_Product $product   Product.
         * @param int        $bump_id   Bump ID (0 = a bump that is being edited).
         */
        return (bool) apply_filters( 'naxoorbu_can_offer_product', self::is_one_click( $product ), $product, (int) $bump_id );
    }

    /**
     * Whether a product can be added to the cart without choosing options.
     *
     * @since 1.3.0
     * @param WC_Product $product Product.
     * @return bool
     */
    private static function is_one_click( $product ) {
        // Class checks also cover types built on them (e.g. variable subscriptions).
        if ( $product instanceof WC_Product_Variable ) {
            return false;
        }
        if ( $product instanceof WC_Product_Variation ) {
            if ( 'publish' !== get_post_status( $product->get_parent_id() ) ) {
                return false;
            }
            // An empty value is an "Any …" attribute, which the shopper would have to choose.
            foreach ( $product->get_variation_attributes() as $value ) {
                if ( '' === (string) $value ) {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * Whether adding a product keeps the cart valid for WooCommerce Subscriptions. With its
     * "Mixed checkout" setting on, subscriptions and other products (several subscriptions too)
     * can be bought together. With it off, a subscription must be alone in the cart, and
     * WooCommerce Subscriptions empties the cart otherwise, so such an offer is not shown.
     * Items a "Replace" bump takes out first don't count.
     *
     * @since 1.2.0
     * @param WC_Product $product     Product.
     * @param string[]   $ignore_keys Cart item keys leaving the cart (replaced by the bump).
     * @return bool
     */
    public static function fits_cart( $product, $ignore_keys = [] ) {
        if ( ! class_exists( 'WC_Subscriptions_Product' ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
            return true;
        }
        if ( 'yes' === get_option( 'woocommerce_subscriptions_multiple_purchase', 'no' ) ) {
            return true;
        }

        $is_subscription = WC_Subscriptions_Product::is_subscription( $product );
        foreach ( WC()->cart->get_cart() as $key => $item ) {
            if ( in_array( $key, $ignore_keys, true ) ) continue;
            // A subscription must be alone; anything else must not join a subscription.
            if ( $is_subscription || ( ! empty( $item['data'] ) && WC_Subscriptions_Product::is_subscription( $item['data'] ) ) ) {
                return false;
            }
        }
        return true;
    }

    /**
     * Cart items a bump would take the place of: those of a "Replace" bump, none otherwise.
     *
     * @since 1.2.0
     * @since 1.3.0 Added $bump_id.
     * @param array $meta    Bump settings.
     * @param int   $bump_id Bump ID (0 = not known).
     * @return string[] Cart item keys.
     */
    public static function replaced_by( $meta, $bump_id = 0 ) {
        $replaces = is_array( $meta ) && 'replace' === ( $meta['behaviour'] ?? 'add' );
        /**
         * Filter whether a bump takes the place of the items that triggered it.
         *
         * @since 1.3.0
         * @param bool  $replaces Whether its behaviour is "Replace".
         * @param array $meta     Bump settings.
         */
        if ( ! is_array( $meta ) || ! apply_filters( 'naxoorbu_bump_replaces', $replaces, $meta ) ) {
            return [];
        }
        /**
         * Filter the cart items a "Replace" bump takes the place of, e.g. to keep an item that
         * belongs to another offer.
         *
         * @since 1.3.0
         * @param string[] $keys    Cart item keys.
         * @param array    $meta    Bump settings.
         * @param int      $bump_id Bump ID (0 = not known).
         */
        return (array) apply_filters( 'naxoorbu_items_to_replace', self::items_to_replace( $meta ), $meta, (int) $bump_id );
    }

    /**
     * The product a bump offers that a cart item holds: the listed product when the shopper chose its
     * options in the bump, else its variation when it is one, else the product. Bumps list variations
     * by their own ID.
     *
     * @since 1.2.0
     * @param array $item Cart item.
     * @return int
     */
    public static function item_offer_id( $item ) {
        if ( ! empty( $item['naxoorbu_offer_id'] ) ) {
            return (int) $item['naxoorbu_offer_id'];
        }
        return (int) ( ! empty( $item['variation_id'] ) ? $item['variation_id'] : ( $item['product_id'] ?? 0 ) );
    }

    /**
     * Whether a published bump offers this product and is visible to the current shopper.
     *
     * @since 1.1.0
     * @param int $bump_id Bump ID.
     * @param int $pid     Product ID.
     * @return bool
     */
    public static function is_offer_available( $bump_id, $pid ) {
        foreach ( Naxoorbu_Visibility::get_published_bumps() as $bump_data ) {
            if ( (int) $bump_data['id'] !== (int) $bump_id ) continue;

            $offers_product = false;
            foreach ( Naxoorbu_Visibility::get_bump_products( $bump_id, $bump_data['meta'] ?? [] ) as $bp ) {
                if ( Naxoorbu_Languages::is_same( $bp['id'] ?? 0, $pid ) ) {
                    $offers_product = true;
                    break;
                }
            }

            return $offers_product && Naxoorbu_Visibility::is_eligible( $bump_data );
        }
        return false;
    }

    /**
     * Register cart hooks.
     *
     * @since 1.1.0
     */
    public static function init() {
        // Runs on cart/checkout load and before an order is placed (classic and Store API),
        // the same place WooCommerce re-validates coupons.
        add_action( 'woocommerce_check_cart_items', [ __CLASS__, 'validate_cart_items' ] );

        // "Replace" bumps: however the bump item leaves the cart (unticked, removed on the cart
        // page, offer no longer available), the items it replaced come back; "Undo" on the cart
        // page swaps them out again.
        add_action( 'woocommerce_cart_item_removed', [ __CLASS__, 'restore_replaced_items' ], 10, 2 );
        add_action( 'woocommerce_cart_item_restored', [ __CLASS__, 'reapply_replacement' ], 10, 2 );
    }

    /**
     * Cart items a "Replace" bump takes the place of: the items that triggered it (its trigger
     * products, or items in its trigger categories), or every item for bumps shown on any cart.
     * Items added from bumps are never replaced.
     *
     * @since 1.2.0
     * @param array $meta Bump settings.
     * @return string[] Cart item keys.
     */
    public static function items_to_replace( $meta ) {
        if ( ! function_exists( 'WC' ) || ! WC()->cart ) return [];

        $type = $meta['trigger_type'] ?? 'all';
        $keys = [];
        foreach ( WC()->cart->get_cart() as $key => $item ) {
            if ( self::is_extra( $item ) ) continue;

            $pid = (int) $item['product_id'];
            if ( 'specific_product' === $type ) {
                // A trigger can list the product or one of its variations.
                $match = (bool) array_intersect( Naxoorbu_Languages::original_ids( [ $pid, (int) ( $item['variation_id'] ?? 0 ) ] ), Naxoorbu_Languages::original_ids( $meta['trigger_products'] ?? [] ) );
            } elseif ( 'category' === $type ) {
                $terms = wp_get_post_terms( $pid, 'product_cat', [ 'fields' => 'ids' ] );
                $match = ! is_wp_error( $terms ) && array_intersect( Naxoorbu_Languages::original_ids( $terms, 'product_cat' ), Naxoorbu_Languages::original_ids( $meta['trigger_categories'] ?? [], 'product_cat' ) );
            } else {
                $match = true; // 'all' and 'minimum_order': the bump replaces the cart.
            }

            if ( $match ) {
                $keys[] = $key;
            }
        }
        return $keys;
    }

    /**
     * What to remember about replaced items to put them back later, and to keep counting them
     * for display rules while they are replaced.
     *
     * @since 1.2.0
     * @param string[] $keys Cart item keys.
     * @return array[] { key, product_id, variation_id, variation, quantity, line_subtotal }
     */
    private static function describe_items( $keys ) {
        $out = [];
        foreach ( $keys as $key ) {
            $item = WC()->cart->get_cart_item( $key );
            if ( ! $item ) continue;
            $out[] = [
                'key'           => $key, // WooCommerce keeps the removed item under it, with all its data.
                'product_id'    => (int) $item['product_id'],
                'variation_id'  => (int) ( $item['variation_id'] ?? 0 ),
                'variation'     => (array) ( $item['variation'] ?? [] ),
                'quantity'      => (int) $item['quantity'],
                'line_subtotal' => (float) ( $item['line_subtotal'] ?? 0 ),
            ];
        }
        return $out;
    }

    /**
     * Put back the items a "Replace" bump item took the place of, when that bump item is removed.
     * WooCommerce's own restore brings each back exactly as it was (add-ons, personalisation,
     * bundle contents: plugins restore what belongs to their items). Only an item WooCommerce no
     * longer keeps (e.g. an older cart) is added again as product and quantity.
     * The cart empties itself after an order without removing items one by one, so placing an
     * order never brings them back.
     *
     * @since 1.2.0
     * @param string  $key  Removed cart item key.
     * @param WC_Cart $cart Cart.
     */
    public static function restore_replaced_items( $key, $cart ) {
        $item = $cart->removed_cart_contents[ $key ] ?? null;
        if ( empty( $item['naxoorbu_replaced'] ) || ! is_array( $item['naxoorbu_replaced'] ) ) return;

        foreach ( $item['naxoorbu_replaced'] as $replaced ) {
            $replaced_key = (string) ( $replaced['key'] ?? '' );
            if ( '' !== $replaced_key && $cart->get_cart_item( $replaced_key ) ) {
                continue; // Already back (e.g. restored with its bundle).
            }
            if ( '' !== $replaced_key && isset( $cart->removed_cart_contents[ $replaced_key ] ) ) {
                $cart->restore_cart_item( $replaced_key );
                continue;
            }
            $cart->add_to_cart(
                (int) ( $replaced['product_id'] ?? 0 ),
                max( 1, (int) ( $replaced['quantity'] ?? 1 ) ),
                (int) ( $replaced['variation_id'] ?? 0 ),
                (array) ( $replaced['variation'] ?? [] )
            );
        }
    }

    /**
     * "Undo" on the cart page brought a "Replace" bump item back: take its replaced items out again.
     *
     * @since 1.2.0
     * @param string  $key  Restored cart item key.
     * @param WC_Cart $cart Cart.
     */
    public static function reapply_replacement( $key, $cart ) {
        $item = $cart->get_cart_item( $key );
        if ( empty( $item['naxoorbu_replaced'] ) || ! is_array( $item['naxoorbu_replaced'] ) ) return;

        foreach ( $item['naxoorbu_replaced'] as $replaced ) {
            $replaced_key = (string) ( $replaced['key'] ?? '' );
            if ( '' !== $replaced_key && $cart->get_cart_item( $replaced_key ) ) {
                $cart->remove_cart_item( $replaced_key );
            }
        }
    }

    /**
     * Remove bump items whose offer the shopper no longer qualifies for
     * (offer ended, unpublished or deleted; schedule over; display rules or trigger no longer met).
     *
     * Mirrors WooCommerce's handling of invalid coupons: the discounted item is removed
     * and an error notice stops the order, so the shopper sees the new total before paying.
     * Items another module added under a bump (e.g. a BOGO bonus product) are left to that
     * module; they follow their parent item.
     *
     * @since 1.1.0
     */
    public static function validate_cart_items() {
        if ( ! function_exists( 'WC' ) || ! WC()->cart ) return;

        // Decide first, then remove: eligibility must be judged on the cart as the shopper built it.
        $invalid = [];
        foreach ( WC()->cart->get_cart() as $key => $item ) {
            $bump_id = (int) ( $item['naxoorbu_bump_id'] ?? 0 );
            if ( ! $bump_id ) continue;

            $pid = self::item_offer_id( $item );
            if ( ! self::bump_lists_product( $bump_id, $pid ) && self::is_bump_on( $bump_id ) ) {
                continue; // Not one of the offer's products: owned by another module.
            }

            if ( ! self::is_offer_available( $bump_id, $pid ) ) {
                $invalid[ $key ] = $item['data'] ? $item['data']->get_name() : '';
            }
        }

        // Has the classic checkout load its totals again after it stops the order, as WooCommerce does for prices.
        if ( $invalid && WC()->session ) {
            WC()->session->set( 'refresh_totals', true );
        }

        foreach ( $invalid as $key => $name ) {
            if ( ! WC()->cart->get_cart_item( $key ) ) continue; // Already removed with its parent.

            WC()->cart->remove_cart_item( $key );
            wc_add_notice(
                sprintf(
                    /* translators: %s: product name. */
                    __( 'The special offer for "%s" is no longer available, so it has been removed from your order. Please review your order total.', 'naxolabs-order-bump' ),
                    $name
                ),
                'error'
            );
        }
    }

    /**
     * Whether a bump offers a product (regardless of publish status).
     *
     * @param int $bump_id Bump ID.
     * @param int $pid     Product ID.
     * @return bool
     */
    private static function bump_lists_product( $bump_id, $pid ) {
        $meta = get_post_meta( $bump_id, '_naxoorbu_settings', true );
        foreach ( Naxoorbu_Visibility::get_bump_products( $bump_id, $meta ) as $bp ) {
            if ( Naxoorbu_Languages::is_same( $bp['id'] ?? 0, $pid ) ) return true;
        }
        return false;
    }

    /**
     * Whether a bump exists and is on for the current visitor: published, or in test mode for a store manager.
     *
     * @param int $bump_id Bump ID.
     * @return bool
     */
    private static function is_bump_on( $bump_id ) {
        if ( 'publish' === get_post_status( $bump_id ) ) {
            return 'naxoorbu_order_bump' === get_post_type( $bump_id );
        }
        return current_user_can( 'manage_woocommerce' ) && Naxoorbu_Visibility::is_test_bump( $bump_id );
    }

    /**
     * Find the published bump that offers a given product.
     *
     * @since 1.1.0
     * @param int $pid Product ID.
     * @return int Bump post ID, or 0 if none.
     */
    public static function find_bump_for_product( $pid ) {
        $bump_ids = get_posts( [
            'post_type'      => 'naxoorbu_order_bump',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => Naxoorbu_Visibility::LIST_ORDER,
            'fields'         => 'ids',
        ] );

        foreach ( $bump_ids as $bid ) {
            $meta = get_post_meta( $bid, '_naxoorbu_settings', true );
            foreach ( Naxoorbu_Visibility::get_bump_products( $bid, $meta ) as $bp ) {
                if ( Naxoorbu_Languages::is_same( $bp['id'] ?? 0, $pid ) ) {
                    return (int) $bid;
                }
            }
        }
        return 0;
    }

    /**
     * Register Store API extensions used by the block checkout:
     * - cart/extensions callback for extensionCartUpdate()
     * - cart item data (`extensions['naxolabs-order-bump'].bump_id`) so the
     *   block checkout can tell which cart items are order bumps.
     * - cart data (`extensions['naxolabs-order-bump'].visible_bumps` / `visible_products`): bumps
     *   and products the shopper should see, re-evaluated on every cart/address update like the
     *   classic checkout.
     *
     * @since 1.1.0
     */
    public static function register_store_api() {
        if ( function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
            woocommerce_store_api_register_update_callback( [
                'namespace' => self::STORE_API_NAMESPACE,
                'callback'  => [ __CLASS__, 'handle_store_api_update' ],
            ] );
        }

        if ( function_exists( 'woocommerce_store_api_register_endpoint_data' )
            && class_exists( '\Automattic\WooCommerce\StoreApi\Schemas\V1\CartItemSchema' )
        ) {
            woocommerce_store_api_register_endpoint_data( [
                'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartItemSchema::IDENTIFIER,
                'namespace'       => self::STORE_API_NAMESPACE,
                'data_callback'   => [ __CLASS__, 'get_store_api_cart_item_data' ],
                'schema_callback' => [ __CLASS__, 'get_store_api_cart_item_schema' ],
                'schema_type'     => ARRAY_A,
            ] );
        }

        if ( function_exists( 'woocommerce_store_api_register_endpoint_data' )
            && class_exists( '\Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema' )
        ) {
            woocommerce_store_api_register_endpoint_data( [
                'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
                'namespace'       => self::STORE_API_NAMESPACE,
                'data_callback'   => [ __CLASS__, 'get_store_api_cart_data' ],
                'schema_callback' => [ __CLASS__, 'get_store_api_cart_schema' ],
                'schema_type'     => ARRAY_A,
            ] );
        }
    }

    /**
     * Store API cart data: bumps the current shopper should see.
     *
     * @since 1.1.0
     * @return array
     */
    public static function get_store_api_cart_data() {
        $visible = self::add_live_products( Naxoorbu_Visibility::get_visible_products() );
        if ( Naxoorbu_Languages::is_active() ) {
            // The page may be in another language than this request.
            foreach ( $visible as $i => $bump ) {
                $visible[ $i ]['product_ids'] = array_merge( [], ...array_map( [ 'Naxoorbu_Languages', 'all_ids' ], $bump['product_ids'] ) );
            }
        }

        return [
            'visible_bumps'    => array_column( $visible, 'bump_id' ),
            'visible_products' => $visible,
        ];
    }

    /**
     * For bumps whose texts and prices depend on the cart: what the block checkout shows now instead
     * of the values it got with the page.
     *
     * @since 1.3.0
     * @param array[] $visible List of { bump_id, product_ids }.
     * @return array[] The same list; such bumps have `live`: product ID => values, as in blocks-checkout.js.
     */
    private static function add_live_products( $visible ) {
        if ( ! has_filter( 'naxoorbu_bump_depends_on_cart' ) || ! class_exists( 'Naxoorbu_Blocks_Integration' ) ) {
            return $visible;
        }
        $published = array_column( Naxoorbu_Visibility::get_published_bumps(), null, 'id' );
        foreach ( $visible as $i => $bump ) {
            /**
             * Filter whether the texts or prices of a bump depend on the cart, so the block checkout
             * gets them again with every change of the cart.
             *
             * @since 1.3.0
             * @param bool $depends Whether they do.
             * @param int  $bump_id Bump ID.
             */
            if ( isset( $published[ $bump['bump_id'] ] ) && apply_filters( 'naxoorbu_bump_depends_on_cart', false, $bump['bump_id'] ) ) {
                $visible[ $i ]['live'] = Naxoorbu_Blocks_Integration::live_products( $published[ $bump['bump_id'] ] );
            }
        }
        return $visible;
    }

    /**
     * Store API cart schema for get_store_api_cart_data().
     *
     * @since 1.1.0
     * @return array
     */
    public static function get_store_api_cart_schema() {
        return [
            'visible_bumps' => [
                'description' => __( 'IDs of the order bumps the shopper should see.', 'naxolabs-order-bump' ),
                'type'        => 'array',
                'items'       => [ 'type' => 'integer' ],
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
            ],
            'visible_products' => [
                'description' => __( 'Products each visible order bump offers to the shopper.', 'naxolabs-order-bump' ),
                'type'        => 'array',
                'items'       => [
                    'type'       => 'object',
                    'properties' => [
                        'bump_id'     => [ 'type' => 'integer' ],
                        'product_ids' => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ] ],
                        'live'        => [ 'type' => 'object' ],
                    ],
                ],
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
            ],
        ];
    }

    /**
     * Store API cart item data: the bump this item was added from (0 = not a bump item).
     *
     * @since 1.1.0
     * @param array $cart_item Cart item.
     * @return array
     */
    public static function get_store_api_cart_item_data( $cart_item ) {
        $data = [
            'bump_id' => absint( $cart_item['naxoorbu_bump_id'] ?? 0 ),
        ];
        if ( ! empty( $cart_item['naxoorbu_offer_id'] ) ) {
            $data['offer_id'] = absint( $cart_item['naxoorbu_offer_id'] );
        }
        if ( $data['bump_id'] && Naxoorbu_Languages::is_active() ) {
            $data['offer_ids'] = Naxoorbu_Languages::all_ids( self::item_offer_id( $cart_item ) );
        }
        return $data;
    }

    /**
     * Store API cart item schema for get_store_api_cart_item_data().
     *
     * @since 1.1.0
     * @return array
     */
    public static function get_store_api_cart_item_schema() {
        return [
            'bump_id' => [
                'description' => __( 'Order bump this item was added from (0 if none).', 'naxolabs-order-bump' ),
                'type'        => 'integer',
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
            ],
            'offer_id' => [
                'description' => __( 'Product the order bump lists, when the shopper chose one of its variations.', 'naxolabs-order-bump' ),
                'type'        => 'integer',
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
            ],
            'offer_ids' => [
                'description' => __( 'Product the order bump lists, in every language of the store.', 'naxolabs-order-bump' ),
                'type'        => 'array',
                'items'       => [ 'type' => 'integer' ],
                'context'     => [ 'view', 'edit' ],
                'readonly'    => true,
            ],
        ];
    }

    /**
     * Store API callback: add/remove a bump product, or change its quantity. The Store API recalculates
     * totals and returns the updated cart to the block checkout itself.
     *
     * @since 1.1.0
     * @param array $data Data sent by extensionCartUpdate().
     * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException On invalid request.
     */
    public static function handle_store_api_update( $data ) {
        $action = sanitize_key( $data['action'] ?? '' );
        $pid    = absint( $data['product_id'] ?? 0 );

        if ( 'add' === $action ) {
            $result = self::add_bump_product( $pid, $data['qty'] ?? 1, $data['bump_id'] ?? 0, $data['args'] ?? [] );
        } elseif ( 'quantity' === $action ) {
            $result = self::update_bump_quantity( $pid, $data['qty'] ?? 1, $data['bump_id'] ?? 0 );
        } elseif ( 'remove' === $action ) {
            $result = self::remove_bump_product( $pid, $data['bump_id'] ?? 0 );
        } else {
            $result = new WP_Error( 'invalid_action', __( 'Invalid request.', 'naxolabs-order-bump' ) );
        }

        if ( is_wp_error( $result ) ) {
            throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
                'naxoorbu_' . esc_attr( $result->get_error_code() ),
                esc_html( $result->get_error_message() ),
                400
            );
        }
    }
}
