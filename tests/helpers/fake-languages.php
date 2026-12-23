<?php
/**
 * A small language plugin for the tests: answers the documented wpml_* hooks as WPML and Polylang do.
 * The store's language is English, the other one German.
 *
 * @package NaxolabsOrderBumpPro
 */
class Naxoorbu_Fake_Languages {

    /** @var string Language of the shopper. */
    public static $current = 'en';

    /** @var array[] Pairs { en => ID, de => ID }. */
    public static $pairs = [];

    /** @var string[] Registered texts, name => text. */
    public static $texts = [];

    /** @var string[] German texts, name => text. */
    public static $german = [];

    public static function start() {
        self::$current = 'en';
        self::$pairs   = self::$texts = self::$german = [];
        Naxoorbu_Languages::forget();
        add_action( 'wpml_register_single_string', [ __CLASS__, 'register' ], 10, 3 );
        add_filter( 'wpml_translate_single_string', [ __CLASS__, 'translate' ], 10, 4 );
        add_filter( 'wpml_object_id', [ __CLASS__, 'object_id' ], 10, 4 );
        add_filter( 'wpml_default_language', [ __CLASS__, 'default_language' ] );
        add_filter( 'wpml_current_language', [ __CLASS__, 'current_language' ] );
        add_filter( 'wpml_active_languages', [ __CLASS__, 'languages' ] );
        add_action( 'wpml_switch_language', [ __CLASS__, 'switch_language' ] );
    }

    public static function stop() {
        foreach ( [ 'wpml_register_single_string', 'wpml_translate_single_string', 'wpml_object_id', 'wpml_default_language', 'wpml_current_language', 'wpml_active_languages', 'wpml_switch_language' ] as $hook ) {
            remove_all_filters( $hook );
        }
        Naxoorbu_Languages::forget();
    }

    /** The German one of an English product, category or page. */
    public static function pair( $en, $de ) {
        self::$pairs[] = [ 'en' => (int) $en, 'de' => (int) $de ];
        Naxoorbu_Languages::forget();
    }

    public static function register( $group, $name, $value ) {
        self::$texts[ $name ] = $value;
    }

    public static function translate( $value, $group, $name, $language = null ) {
        $language = $language ? $language : self::$current;
        return 'de' === $language && isset( self::$german[ $name ] ) ? self::$german[ $name ] : $value;
    }

    public static function object_id( $id, $type, $return_original = false, $language = null ) {
        $language = $language ? $language : self::$current;
        foreach ( self::$pairs as $pair ) {
            if ( in_array( (int) $id, $pair, true ) ) return $pair[ $language ];
        }
        return $return_original ? $id : null;
    }

    public static function default_language() {
        return 'en';
    }

    public static function current_language() {
        return self::$current;
    }

    public static function languages() {
        return [ 'en' => [ 'language_code' => 'en' ], 'de' => [ 'language_code' => 'de' ] ];
    }

    public static function switch_language( $language ) {
        self::$current = $language ? $language : 'en';
    }
}
