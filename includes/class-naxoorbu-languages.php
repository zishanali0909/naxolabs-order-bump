<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Naxoorbu_Languages — bumps in stores with several languages (WPML, Polylang).
 *
 * Both plugins answer the documented wpml_* hooks, so there is one way for both. Without such a
 * plugin everything here returns what it was given and costs no query.
 *
 * - Texts are registered when a bump is saved and translated when they are shown. The owner
 *   translates them where they translate everything else; all are in the group self::DOMAIN.
 * - Products: the owner picks them in one language. Shoppers are offered the translation, and products
 *   are always compared by their original, the ID in the store's default language.
 *
 * @since 1.3.0
 */
class Naxoorbu_Languages {

    /**
     * Group of the texts in WPML and Polylang. Never change it, nor the names of the texts: the
     * translations hang on them.
     */
    const DOMAIN = 'Naxolabs Order Bump';

    /**
     * Option with the language plugin the texts of all bumps were registered for => when.
     */
    const OPTION = 'naxoorbu_languages';

    /**
     * IDs already looked up in this request.
     *
     * @var array
     */
    private static $found = [];

    /**
     * Register hooks.
     */
    public static function init() {
        add_action( 'naxoorbu_after_bump_saved', [ __CLASS__, 'register_bump' ], 10, 2 );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'register_once' ] );
        add_action( 'wp_enqueue_scripts', [ __CLASS__, 'mark_block_requests' ] );
        add_filter( 'woocommerce_ajax_get_endpoint', [ __CLASS__, 'mark_url' ], 99 );
        add_filter( 'woocommerce_cart_fragment_name', [ __CLASS__, 'fragment_name' ] );
    }

    /**
     * Whether a language plugin is there.
     *
     * @return bool
     */
    public static function is_active() {
        return (bool) has_filter( 'wpml_translate_single_string' );
    }

    /**
     * Name of the language plugin.
     *
     * @return string '' without one.
     */
    public static function plugin_name() {
        if ( ! self::is_active() ) return '';
        return defined( 'POLYLANG_VERSION' ) ? 'Polylang' : 'WPML';
    }

    /**
     * Codes of the store's languages.
     *
     * @return string[]
     */
    private static function codes() {
        if ( ! isset( self::$found['languages'] ) ) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's hook.
            self::$found['languages'] = array_map( 'strval', array_keys( (array) apply_filters( 'wpml_active_languages', null, [ 'skip_missing' => 0 ] ) ) );
        }
        return self::$found['languages'];
    }

    /**
     * Language the shopper reads. AJAX requests have no address in a language, so the page they come
     * from names its language in them, see ajax_url(), mark_url() and
     * mark_block_requests().
     *
     * @return string Code, '' when there is none.
     */
    public static function current() {
        if ( ! self::is_active() ) return '';
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's hook.
        $language = (string) apply_filters( 'wpml_current_language', null );
        if ( did_action( 'wpml_switch_language' ) ) return $language;

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Only picks the language of the answer; compared with the known codes.
        $asked = $_GET['naxoorbu_lang'] ?? $_SERVER['HTTP_X_NAXOORBU_LANG'] ?? ( wp_doing_ajax() ? $_REQUEST['lang'] ?? '' : '' );
        return in_array( $asked, self::codes(), true ) ? $asked : $language;
    }

    // ─── Texts ─────────────────────────────────────────

    /**
     * Tell the language plugin about a text.
     *
     * @param string $name  Name of the text.
     * @param string $value Text in the store's default language.
     */
    public static function register( $name, $value ) {
        if ( ! self::is_active() || '' === trim( (string) $value ) ) return;
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's hook.
        do_action( 'wpml_register_single_string', self::DOMAIN, $name, (string) $value );
    }

    /**
     * A text in the shopper's language. Callers clean the result as they clean the original.
     *
     * @param string $value Text as the owner wrote it.
     * @param string $name  Name of the text.
     * @return string The text itself when there is no translation.
     */
    public static function translate( $value, $name ) {
        if ( ! self::is_active() || '' === trim( (string) $value ) ) return $value;
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's hook.
        $translated = apply_filters( 'wpml_translate_single_string', (string) $value, self::DOMAIN, $name, self::current() );
        return is_string( $translated ) && '' !== trim( $translated ) ? $translated : $value;
    }

    /**
     * Several texts at once, each named "{prefix}-{key}".
     *
     * @param array  $texts  Key => text.
     * @param string $prefix Start of the names.
     * @return array The same keys; what is not text stays as it is.
     */
    public static function translate_list( $texts, $prefix ) {
        if ( ! self::is_active() ) return $texts;
        foreach ( $texts as $key => $text ) {
            if ( is_string( $text ) ) {
                $texts[ $key ] = self::translate( $text, $prefix . '-' . $key );
            }
        }
        return $texts;
    }

    /**
     * Texts of a bump.
     *
     * @param int   $bump_id Bump ID.
     * @param mixed $meta    Bump settings.
     * @return string[] Name => text.
     */
    public static function bump_texts( $bump_id, $meta ) {
        $meta  = is_array( $meta ) ? $meta : [];
        $texts = [
            'bump-' . $bump_id . '-headline' => (string) ( $meta['headline'] ?? '' ),
            'bump-' . $bump_id . '-badge'    => (string) ( $meta['badge_text'] ?? '' ),
        ];
        foreach ( (array) ( $meta['products'] ?? [] ) as $offer ) {
            if ( ! is_array( $offer ) || empty( $offer['id'] ) ) continue;
            $texts[ self::product_text_name( $bump_id, $offer['id'] ) ] = (string) ( $offer['description'] ?? '' );
        }
        return array_filter( $texts, function ( $text ) { return '' !== trim( $text ); } );
    }

    /**
     * Name of the text a bump shows for one of its products.
     *
     * @param int $bump_id    Bump ID.
     * @param int $product_id Product ID, in any language.
     * @return string
     */
    private static function product_text_name( $bump_id, $product_id ) {
        return 'bump-' . $bump_id . '-text-' . self::original_id( $product_id );
    }

    /**
     * Bump settings with the headline and badge in the shopper's language.
     *
     * @param int   $bump_id Bump ID.
     * @param array $meta    Bump settings.
     * @return array
     */
    public static function translate_bump( $bump_id, $meta ) {
        if ( ! self::is_active() ) return $meta;
        if ( isset( $meta['headline'] ) ) {
            $meta['headline'] = Naxoorbu_Admin::sanitize_headline( self::translate( $meta['headline'], 'bump-' . $bump_id . '-headline' ) );
        }
        if ( isset( $meta['badge_text'] ) ) {
            $meta['badge_text'] = mb_substr( sanitize_text_field( self::translate( $meta['badge_text'], 'bump-' . $bump_id . '-badge' ) ), 0, 50 );
        }
        return $meta;
    }

    /**
     * Settings of a bump product with the description in the shopper's language.
     *
     * @param int   $bump_id Bump ID.
     * @param array $offer   { id, discount, discount_type, qty, description }.
     * @return array
     */
    public static function translate_offer( $bump_id, $offer ) {
        if ( self::is_active() && ! empty( $offer['description'] ) ) {
            $offer['description'] = mb_substr( wp_kses_post( self::translate( $offer['description'], self::product_text_name( $bump_id, $offer['id'] ?? 0 ) ) ), 0, 2000 );
        }
        return $offer;
    }

    /**
     * Address for a shopper's AJAX requests, with the language of the page: the answer must be in it.
     *
     * @param string $url Address to use.
     * @return string
     */
    public static function ajax_url( $url ) {
        if ( ! self::is_active() ) return $url;
        $language = self::current();
        return '' === $language ? $url : add_query_arg( 'lang', rawurlencode( $language ), $url ); // Both plugins read "lang".
    }

    /**
     * An address without a language of its own, with the language of this page in it. WooCommerce's AJAX
     * requests redraw the checkout and the mini-cart, bumps included, and go to the address of the default
     * language unless the language plugin has an extension for WooCommerce.
     *
     * @param string $url Address, can hold WooCommerce's placeholder "%%endpoint%%".
     * @return string
     */
    public static function mark_url( $url ) {
        $language = self::current();
        if ( '' === $language || ! is_string( $url ) || false !== strpos( $url, 'naxoorbu_lang=' ) ) return $url;
        // Not add_query_arg(): it would encode the placeholder.
        return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . 'naxoorbu_lang=' . rawurlencode( $language );
    }

    /**
     * The cart and checkout blocks ask the store for the cart again after every change, without a language:
     * name that of the page. Only on the store's own address, another one could refuse the extra header.
     */
    public static function mark_block_requests() {
        $language = self::current();
        if ( '' === $language ) return;
        wp_add_inline_script( 'wp-api-fetch', sprintf(
            'wp.apiFetch.use(function(o,n){if(/wc\/store/.test((o.path||"")+(o.url||""))&&new URL(o.url||%s,location.href).origin===location.origin){o=Object.assign({},o,{headers:Object.assign({},o.headers,{"X-Naxoorbu-Lang":%s})});}return n(o);});',
            wp_json_encode( rest_url() ),
            wp_json_encode( $language )
        ) );
    }

    /**
     * The browser keeps the mini-cart, bumps included: one for each language.
     *
     * @param string $name Name it is kept under.
     * @return string
     */
    public static function fragment_name( $name ) {
        $language = self::current();
        return '' === $language ? $name : $name . '_' . $language;
    }

    // ─── Registering ───────────────────────────────────

    /**
     * Register the texts of a bump that was saved.
     *
     * @param int   $bump_id Bump ID.
     * @param array $meta    Bump settings.
     */
    public static function register_bump( $bump_id, $meta ) {
        if ( ! self::is_active() ) return;
        foreach ( self::bump_texts( $bump_id, $meta ) as $name => $text ) {
            self::register( $name, $text );
        }
    }

    /**
     * Every text of the plugin and its extensions.
     *
     * @return string[] Name => text.
     */
    public static function all_texts() {
        $texts = [];
        foreach ( get_posts( [ 'post_type' => 'naxoorbu_order_bump', 'post_status' => [ 'publish', 'draft' ], 'posts_per_page' => -1 ] ) as $bump ) {
            $texts += self::bump_texts( $bump->ID, get_post_meta( $bump->ID, '_naxoorbu_settings', true ) );
        }
        /**
         * Filter the texts that are offered for translation.
         *
         * @since 1.3.0
         * @param string[] $texts Name => text in the store's default language.
         */
        $texts = (array) apply_filters( 'naxoorbu_translatable_texts', $texts );
        return array_filter( $texts, function ( $text ) { return is_string( $text ) && '' !== trim( $text ); } );
    }

    /**
     * Register every text again.
     *
     * @return int How many.
     */
    public static function register_all() {
        if ( ! self::is_active() ) return 0;
        $texts = self::all_texts();
        foreach ( $texts as $name => $text ) {
            self::register( $name, $text );
        }
        update_option( self::OPTION, [ self::plugin_name() => time() ] + (array) get_option( self::OPTION, [] ), false );
        return count( $texts );
    }

    /**
     * Bumps saved before the language plugin or this version came: register them once, when a store
     * manager opens one of the plugin's screens. Never on a shopper's page.
     *
     * @param string $hook Admin page.
     */
    public static function register_once( $hook ) {
        if ( ! self::is_active() || ! current_user_can( 'manage_woocommerce' ) ) return;
        if ( false === strpos( (string) $hook, 'naxolabs-order-bump' ) && false === strpos( (string) $hook, 'naxoorbu' ) ) return;
        if ( empty( ( (array) get_option( self::OPTION, [] ) )[ self::plugin_name() ] ) ) {
            self::register_all();
        }
    }

    // ─── Products, categories and pages ────────────────

    /**
     * The ID in the store's default language.
     *
     * @param int    $id   ID in any language.
     * @param string $type 'product' (also for variations), 'product_cat', 'product_tag' or 'page'.
     * @return int The ID itself when it has no original.
     */
    public static function original_id( $id, $type = 'product' ) {
        if ( ! $id || ! self::is_active() ) return (int) $id;
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's hook.
        return self::find( (int) $id, $type, (string) apply_filters( 'wpml_default_language', null ) );
    }

    /**
     * IDs in the store's default language.
     *
     * @param mixed  $ids  IDs in any language.
     * @param string $type See original_id().
     * @return int[] In the same order, each once.
     */
    public static function original_ids( $ids, $type = 'product' ) {
        $ids = array_map( 'intval', (array) $ids );
        if ( ! self::is_active() ) return $ids;
        return array_values( array_unique( array_map( function ( $id ) use ( $type ) { return self::original_id( $id, $type ); }, $ids ) ) );
    }

    /**
     * The ID in the shopper's language.
     *
     * @param int    $id   ID in any language.
     * @param string $type See original_id().
     * @return int The ID itself when there is no published translation.
     */
    public static function translated_id( $id, $type = 'product' ) {
        if ( ! $id || ! self::is_active() ) return (int) $id;
        $translated = self::find( (int) $id, $type, self::current() );
        return $translated === (int) $id || in_array( $type, [ 'product_cat', 'product_tag' ], true ) || 'publish' === get_post_status( $translated ) ? $translated : (int) $id;
    }

    /**
     * A product or page in every language. The page and the request that follows it can be in different
     * languages, so lists that both use name them all.
     *
     * @param int    $id   ID in any language.
     * @param string $type See original_id().
     * @return int[] The ID itself first.
     */
    public static function all_ids( $id, $type = 'product' ) {
        $ids = [ (int) $id ];
        if ( ! $id || ! self::is_active() ) return $ids;
        foreach ( self::codes() as $language ) {
            $ids[] = self::find( (int) $id, $type, $language );
        }
        return array_values( array_unique( $ids ) );
    }

    /**
     * Whether two IDs are the same product, maybe in different languages.
     *
     * @param int $a Product ID.
     * @param int $b Product ID.
     * @return bool
     */
    public static function is_same( $a, $b ) {
        return (int) $a === (int) $b || ( self::is_active() && self::original_id( $a ) === self::original_id( $b ) );
    }

    /**
     * The products a bump offers, in the shopper's language.
     *
     * @param array[] $offers List of { id, ... }.
     * @return array[]
     */
    public static function translate_products( $offers ) {
        if ( ! self::is_active() || ( is_admin() && ! wp_doing_ajax() ) ) return $offers;
        foreach ( $offers as $i => $offer ) {
            if ( ! empty( $offer['id'] ) ) {
                $offers[ $i ]['id'] = self::translated_id( $offer['id'] );
            }
        }
        return $offers;
    }

    /**
     * Look up an ID in a language.
     *
     * @param int    $id       ID.
     * @param string $type     See original_id().
     * @param string $language Language code, '' when none is set.
     * @return int
     */
    private static function find( $id, $type, $language ) {
        if ( '' === $language ) return $id;
        if ( ! isset( self::$found[ $type ][ $language ][ $id ] ) ) {
            $element = 'product' === $type && 'product_variation' === get_post_type( $id ) ? 'product_variation' : $type;
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's hook.
            $found = (int) apply_filters( 'wpml_object_id', $id, $element, true, $language );
            self::$found[ $type ][ $language ][ $id ] = $found ? $found : $id;
        }
        return self::$found[ $type ][ $language ][ $id ];
    }

    /**
     * Forget what was looked up, e.g. after a translation was added in the same request.
     */
    public static function forget() {
        self::$found = [];
    }
}
