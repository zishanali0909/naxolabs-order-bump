<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Naxoorbu_Ajax — Handles all AJAX requests for Naxolabs Order Bump.
 *
 * Admin endpoints: toggle bump status, delete bump, search products.
 * Frontend endpoints: add/remove products from cart.
 *
 * @since 1.0.0
 */
class Naxoorbu_Ajax {

    public function __construct() {
        // Admin-only actions
        add_action( 'wp_ajax_naxoorbu_toggle_bump',     [ $this, 'toggle_bump' ] );
        add_action( 'wp_ajax_naxoorbu_delete_bump',      [ $this, 'delete_bump' ] );
        add_action( 'wp_ajax_naxoorbu_search_products',  [ $this, 'search_products' ] );
        add_action( 'wp_ajax_naxoorbu_preview_bump',     [ $this, 'preview_bump' ] );

        // Frontend (logged-in + guest) actions
        add_action( 'wp_ajax_naxoorbu_add_to_cart',           [ $this, 'add_to_cart' ] );
        add_action( 'wp_ajax_nopriv_naxoorbu_add_to_cart',    [ $this, 'add_to_cart' ] );
        add_action( 'wp_ajax_naxoorbu_remove_from_cart',      [ $this, 'remove_from_cart' ] );
        add_action( 'wp_ajax_nopriv_naxoorbu_remove_from_cart', [ $this, 'remove_from_cart' ] );
        add_action( 'wp_ajax_naxoorbu_update_quantity',         [ $this, 'update_quantity' ] );
        add_action( 'wp_ajax_nopriv_naxoorbu_update_quantity',  [ $this, 'update_quantity' ] );
        add_action( 'wp_ajax_naxoorbu_track_impression',      [ $this, 'track_impression' ] );
        add_action( 'wp_ajax_nopriv_naxoorbu_track_impression', [ $this, 'track_impression' ] );
    }

    /**
     * Toggle bump status between publish and draft.
     *
     * @since 1.0.0
     */
    public function toggle_bump() {
        check_ajax_referer( 'naxoorbu_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Permission denied.', 'naxolabs-order-bump' ) ] );
        }

        $id = intval( $_POST['id'] ?? 0 );
        $p  = get_post( $id );

        if ( ! $p || $p->post_type !== 'naxoorbu_order_bump' ) {
            wp_send_json_error( [ 'message' => __( 'Invalid order bump.', 'naxolabs-order-bump' ) ] );
        }

        $new = $p->post_status === 'publish' ? 'draft' : 'publish';

        // Switched on, a bump in test mode becomes a normal one: switching it off later turns it off.
        $meta = get_post_meta( $id, '_naxoorbu_settings', true );
        if ( 'publish' === $new && is_array( $meta ) && ! empty( $meta['test_mode'] ) ) {
            $meta['test_mode'] = 0;
            update_post_meta( $id, '_naxoorbu_settings', wp_slash( $meta ) );
        }
        wp_update_post( [ 'ID' => $id, 'post_status' => $new ] );
        wp_send_json_success( [ 'status' => $new ] );
    }

    /**
     * Preview of the bump on the edit screen, from the fields as they are now. Nothing is saved.
     * For skins of the "parts" layout the whole bump; the preview of Skins 1 to 3 is part of the
     * screen and only gets its texts, with the prices filled in.
     *
     * @since 1.3.0
     */
    public function preview_bump() {
        check_ajax_referer( 'naxoorbu_save_bump', 'naxoorbu_nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Permission denied.', 'naxolabs-order-bump' ) ] );
        }

        $bump_id = absint( $_POST['bump_id'] ?? 0 );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by sanitize_settings().
        $meta = Naxoorbu_Admin::sanitize_settings( wp_unslash( $_POST['naxoorbu_settings'] ?? [] ), $bump_id );
        $index = absint( $_POST['preview_product'] ?? 0 );
        if ( 'parts' === Naxoorbu_Frontend::get_skin_style( $meta )['layout'] ) {
            wp_send_json_success( [ 'html' => Naxoorbu_Frontend::preview_bump( $bump_id, $meta, $index ) ] );
        }
        $texts = Naxoorbu_Frontend::preview_values( $bump_id, $meta, $index );
        wp_send_json_success( [ 'texts' => [
            'headline'    => wp_kses_post( $texts['headline'] ),
            'badge'       => $texts['badge'],
            'description' => wp_kses_post( $texts['description'] ),
        ] ] );
    }

    /**
     * Delete an order bump permanently.
     *
     * @since 1.0.0
     */
    public function delete_bump() {
        $id = intval( $_POST['id'] ?? 0 );

        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'naxoorbu_delete_' . $id ) ) {
            wp_send_json_error( [ 'message' => __( 'Security check failed.', 'naxolabs-order-bump' ) ] );
        }
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Permission denied.', 'naxolabs-order-bump' ) ] );
        }

        $p = get_post( $id );
        if ( ! $p || $p->post_type !== 'naxoorbu_order_bump' ) {
            wp_send_json_error( [ 'message' => __( 'Invalid order bump.', 'naxolabs-order-bump' ) ] );
        }

        wp_delete_post( $id, true );
        wp_send_json_success();
    }

    /**
     * Search WooCommerce products by name (admin only).
     *
     * @since 1.0.0
     */
    public function search_products() {
        check_ajax_referer( 'naxoorbu_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => __( 'Permission denied.', 'naxolabs-order-bump' ) ] );
        }

        $q = ( isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '' );

        // Products to offer in a bump (Products tab): simple products and the variations of
        // variable products, which can be added with one click. A variable product itself, or a
        // variation with an "Any …" attribute, needs the shopper to choose options, so it is left out.
        // Rules keep searching whole products (a variable product matches all its variations).
        $offer = isset( $_POST['context'] ) && 'offer' === sanitize_key( wp_unslash( $_POST['context'] ) );

        $args = [
            'post_type'      => $offer ? [ 'product', 'product_variation' ] : 'product',
            'post_status'    => 'publish',
            'posts_per_page' => $offer ? 30 : 10,
        ];

        // Empty/short query = browse recent products; 2+ chars = search.
        if ( mb_strlen( $q ) >= 2 ) {
            $args['s'] = $q;
        } else {
            $args['orderby'] = 'date';
            $args['order']   = 'DESC';
        }

        $query = new WP_Query( $args );

        $data = [];
        foreach ( $query->posts as $post ) {
            $p = wc_get_product( $post->ID );
            if ( ! $p ) continue;
            if ( $offer && ! Naxoorbu_Cart::can_offer( $p ) ) continue;
            if ( count( $data ) >= 10 ) break;
            // A variable product has no regular price of its own: show the lowest of its variations.
            $variable = $p instanceof WC_Product_Variable;
            $regular  = $variable ? $p->get_variation_regular_price( 'min' ) : $p->get_regular_price();
            $data[] = [
                'id'            => $p->get_id(),
                'name'          => $p->get_name(),
                'price'         => $p->get_price(),
                'regular_price' => $regular,
                'thumb'         => wp_get_attachment_image_url( $p->get_image_id(), 'thumbnail' ) ?: '',
                'price_html'    => wc_price( $p->get_price() ),
                'regular_html'  => wc_price( $regular ),
                'variable'      => $variable,
            ];
        }
        wp_send_json_success( $data );
    }

    /**
     * Add a product to the cart via order bump checkbox.
     *
     * @since 1.0.0
     */
    public function add_to_cart() {
        check_ajax_referer( 'naxoorbu_frontend_nonce', 'nonce' );

        $result = Naxoorbu_Cart::add_bump_product(
            intval( $_POST['product_id'] ?? 0 ),
            intval( $_POST['qty'] ?? 1 ),
            intval( $_POST['bump_id'] ?? 0 ),
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Cleaned by add_bump_product(), and only compared with the product's own options.
            isset( $_POST['args'] ) ? (array) wp_unslash( $_POST['args'] ) : []
        );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( [ 'message' => $result->get_error_message() ] );
        }

        WC()->cart->calculate_totals();
        $key = $result['already'] ? 'already' : 'added';
        wp_send_json_success( [ $key => true, 'total' => WC()->cart->get_total(), 'in_cart' => Naxoorbu_Cart::get_bump_items() ] );
    }

    /**
     * Remove a product from the cart via order bump checkbox.
     *
     * @since 1.0.0
     */
    public function remove_from_cart() {
        check_ajax_referer( 'naxoorbu_frontend_nonce', 'nonce' );

        $removed = Naxoorbu_Cart::remove_bump_product(
            intval( $_POST['product_id'] ?? 0 ),
            intval( $_POST['bump_id'] ?? 0 )
        );
        if ( is_wp_error( $removed ) ) {
            wp_send_json_error( [ 'message' => $removed->get_error_message() ] );
        }

        WC()->cart->calculate_totals();
        wp_send_json_success( [ 'removed' => $removed, 'total' => WC()->cart->get_total(), 'in_cart' => Naxoorbu_Cart::get_bump_items() ] );
    }

    /**
     * Change the quantity of a product added via order bump.
     *
     * @since 1.3.0
     */
    public function update_quantity() {
        check_ajax_referer( 'naxoorbu_frontend_nonce', 'nonce' );

        $qty = Naxoorbu_Cart::update_bump_quantity(
            intval( $_POST['product_id'] ?? 0 ),
            intval( $_POST['qty'] ?? 1 ),
            intval( $_POST['bump_id'] ?? 0 )
        );
        if ( is_wp_error( $qty ) ) {
            wp_send_json_error( [ 'message' => $qty->get_error_message() ] );
        }

        WC()->cart->calculate_totals();
        wp_send_json_success( [ 'qty' => $qty, 'total' => WC()->cart->get_total(), 'in_cart' => Naxoorbu_Cart::get_bump_items() ] );
    }

    /**
     * Track bump impression from frontend (e.g. Block Checkout).
     *
     * @since 1.0.0
     */
    public function track_impression() {
        check_ajax_referer( 'naxoorbu_frontend_nonce', 'nonce' );
        $bump_id = intval( $_POST['bump_id'] ?? 0 );
        $pid     = intval( $_POST['product_id'] ?? 0 );
        if ( $bump_id && $pid && ! Naxoorbu_Visibility::is_test_bump( $bump_id ) ) {
            do_action( 'naxoorbu_bump_rendered', $bump_id, $pid );
        }
        wp_send_json_success();
    }
}
