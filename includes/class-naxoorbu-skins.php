<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Naxoorbu_Skins — the bump skins and the look of each one.
 *
 * Skins 1 and 2 have their own markup. Every newer skin uses the shared "parts" layout:
 * one markup (render_single_bump() in PHP, PartsBump in blocks-checkout.js) and a preset,
 * a list of values such as "image on the left, button at the end". The preset becomes
 * classes and CSS variables, styled by frontend/css/parts.css.
 *
 * @since 1.3.0
 */
class Naxoorbu_Skins {

    /**
     * All registered skins.
     *
     * @return array[] slug => {
     *     label:  string,
     *     thumb:  string   URL of the picture in the skin gallery ('' = none),
     *     layout: string   'skin1', 'skin2' or 'parts',
     *     colors: array[]  Color fields on the edit screen: part => { label, default }, saved as
     *                      {slug}_{part}_color in the bump settings,
     *     preset: array    Values for the parts layout, see preset_schema() (parts layout only),
     *     own_image: bool  The preset decides the place and size of the image, not the bump (optional),
     * }
     */
    public static function registry() {
        $background = __( 'Background', 'naxolabs-order-bump' );
        $text       = __( 'Text', 'naxolabs-order-bump' );

        $skins = [
            'skin1'   => [
                'label'  => __( 'Skin 1', 'naxolabs-order-bump' ),
                'thumb'  => NAXOORBU_URL . 'admin/images/skins/skin1.svg',
                'layout' => 'skin1',
                'colors' => [
                    'bg'   => [ 'label' => $background, 'default' => '#FFFDE7' ],
                    'text' => [ 'label' => $text, 'default' => '#155724' ],
                ],
            ],
            'skin2'   => [
                'label'  => __( 'Skin 2', 'naxolabs-order-bump' ),
                'thumb'  => NAXOORBU_URL . 'admin/images/skins/skin2.svg',
                'layout' => 'skin2',
                'colors' => [
                    'bg'   => [ 'label' => $background, 'default' => '#e8f7f9' ],
                    'text' => [ 'label' => $text, 'default' => '#155724' ],
                ],
            ],
            'minimal' => [
                'label'  => __( 'Minimal', 'naxolabs-order-bump' ),
                'thumb'  => NAXOORBU_URL . 'admin/images/skins/minimal.svg',
                'layout' => 'parts',
                'colors' => [
                    'bg'     => [ 'label' => $background, 'default' => '#ffffff' ],
                    'text'   => [ 'label' => $text, 'default' => '#1f2937' ],
                    'accent' => [ 'label' => __( 'Accent', 'naxolabs-order-bump' ), 'default' => '#2563eb' ],
                ],
                'preset' => [ 'media' => 'left', 'media_size' => 56, 'control' => 'checkbox', 'control_place' => 'start', 'price_place' => 'end' ],
            ],
        ];

        /**
         * Filter the registered skins. Slugs use lower-case letters, digits and underscores.
         *
         * @since 1.3.0
         * @param array[] $skins slug => { label, thumb, layout, colors, preset }, see Naxoorbu_Skins::registry().
         */
        return (array) apply_filters( 'naxoorbu_skins', $skins );
    }

    /**
     * Slugs of the skins bumps can use now.
     *
     * @return string[]
     */
    public static function allowed() {
        /**
         * Filter the skins that can be used. A bump with another skin shows as Skin 1.
         *
         * @since 1.0.0
         * @param string[] $skins Skin slugs.
         */
        return array_values( array_unique( (array) apply_filters( 'naxoorbu_allowed_skins', array_keys( self::registry() ) ) ) );
    }

    /**
     * Name of a skin. One that is not registered (e.g. an extension that is off, or that only
     * uses the naxoorbu_allowed_skins filter) gets a name made from its slug.
     *
     * @param string $slug Skin slug.
     * @return string
     */
    public static function label( $slug ) {
        $label = self::registry()[ $slug ]['label'] ?? '';
        return '' !== $label ? $label : ucwords( trim( preg_replace( '/(\d+)$/', ' $1', str_replace( '_', ' ', (string) $slug ) ) ) );
    }

    /**
     * Base layout of a skin: 'skin1' (header row), 'skin2' (content first, call-to-action row
     * at the bottom) or 'parts'.
     *
     * @param string $slug Skin slug.
     * @return string
     */
    public static function layout( $slug ) {
        $layout = self::registry()[ $slug ]['layout'] ?? ( 'skin3' === $slug ? 'skin2' : 'skin1' );

        /**
         * Filter the base layout a skin is built on: 'skin1', 'skin2' or 'parts' (since 1.3.0).
         *
         * @since 1.1.0
         * @param string $layout Base layout.
         * @param string $skin   Skin slug.
         */
        $layout = apply_filters( 'naxoorbu_skin_layout', $layout, $slug );
        return in_array( $layout, [ 'skin2', 'parts' ], true ) ? $layout : 'skin1';
    }

    /**
     * Color settings of a bump with their defaults, for the registered skins.
     *
     * @return string[] Setting name => hex color.
     */
    public static function color_settings() {
        $settings = [];
        foreach ( self::registry() as $slug => $skin ) {
            foreach ( (array) ( $skin['colors'] ?? [] ) as $part => $color ) {
                $settings[ "{$slug}_{$part}_color" ] = $color['default'];
            }
        }
        return $settings;
    }

    /**
     * Values a skin of the parts layout can set. Colors left empty follow another one, see parts().
     *
     * @return array[] Key => { type: 'choice'|'color'|'number'|'text', default, options | min, max | max }
     */
    public static function preset_schema() {
        $color = [ 'type' => 'color', 'default' => '' ];
        return [
            // Layout. For an image on the left or right, the image position of the bump wins.
            'media'         => [ 'type' => 'choice', 'default' => 'left', 'options' => [ 'left', 'right', 'top', 'none' ] ],
            'media_size'    => [ 'type' => 'number', 'default' => 64, 'min' => 32, 'max' => 200 ],
            'control'       => [ 'type' => 'choice', 'default' => 'checkbox', 'options' => [ 'checkbox', 'toggle', 'button' ] ],
            'control_place' => [ 'type' => 'choice', 'default' => 'start', 'options' => [ 'start', 'end', 'top', 'bottom' ] ],
            'price_place'   => [ 'type' => 'choice', 'default' => 'end', 'options' => [ 'end', 'inline', 'bottom' ] ],
            'align'         => [ 'type' => 'choice', 'default' => 'start', 'options' => [ 'start', 'center' ] ],
            // Colors.
            'bg'            => [ 'default' => '#ffffff' ] + $color,
            'text'          => [ 'default' => '#1f2937' ] + $color,
            'price'         => $color, // Empty: as the text.
            'accent'        => [ 'default' => '#2563eb' ] + $color,
            'accent_text'   => $color, // Empty: black or white, whichever is easier to read on the accent.
            'border'        => [ 'default' => '#e5e7eb' ] + $color,
            'added_bg'      => $color, // Empty: as the background.
            'added_border'  => $color, // Empty: as the accent.
            'badge_bg'      => $color, // Empty: as the accent.
            'badge_text'    => $color, // Empty: black or white, whichever is easier to read on the badge.
            // Border, shadow and spacing.
            'border_style'  => [ 'type' => 'choice', 'default' => 'solid', 'options' => [ 'solid', 'dashed', 'none' ] ],
            'border_width'  => [ 'type' => 'number', 'default' => 1, 'min' => 0, 'max' => 6 ],
            'radius'        => [ 'type' => 'number', 'default' => 8, 'min' => 0, 'max' => 32 ],
            'shadow'        => [ 'type' => 'choice', 'default' => 'none', 'options' => [ 'none', 'small', 'medium' ] ],
            'padding'       => [ 'type' => 'number', 'default' => 14, 'min' => 8, 'max' => 32 ],
            'gap'           => [ 'type' => 'number', 'default' => 12, 'min' => 4, 'max' => 24 ],
            // Text.
            'title_size'    => [ 'type' => 'number', 'default' => 15, 'min' => 12, 'max' => 22 ],
            'title_weight'  => [ 'type' => 'choice', 'default' => '600', 'options' => [ '400', '500', '600', '700' ] ],
            'text_size'     => [ 'type' => 'number', 'default' => 13, 'min' => 11, 'max' => 18 ],
            // Badge.
            'badge_shape'   => [ 'type' => 'choice', 'default' => 'pill', 'options' => [ 'ribbon', 'pill', 'tag' ] ],
            'badge_place'   => [ 'type' => 'choice', 'default' => 'top-start', 'options' => [ 'top-start', 'top-end', 'inline' ] ],
            // Badge of the skin, while the bump has none of its own. Can hold price tags, e.g. "Save {{savings}}".
            'auto_badge'    => [ 'type' => 'text', 'default' => '', 'max' => 50 ],
            // Whether the text shows, or opens with a click.
            'text_mode'     => [ 'type' => 'choice', 'default' => 'show', 'options' => [ 'show', 'details' ] ],
            // Button. Empty: "Add" and "Added", translated.
            'add_label'     => [ 'type' => 'text', 'default' => '', 'max' => 30 ],
            'added_label'   => [ 'type' => 'text', 'default' => '', 'max' => 30 ],
        ];
    }

    /**
     * Check every value of a preset: unknown keys are dropped, wrong or missing values become the default.
     *
     * @param mixed $preset Raw preset.
     * @return array Every key of preset_schema().
     */
    public static function clean_preset( $preset ) {
        $preset = is_array( $preset ) ? $preset : [];
        $clean  = [];
        foreach ( self::preset_schema() as $key => $rule ) {
            $value = $preset[ $key ] ?? null;
            $value = is_scalar( $value ) ? (string) $value : (string) $rule['default'];
            switch ( $rule['type'] ) {
                case 'choice':
                    $clean[ $key ] = in_array( $value, $rule['options'], true ) ? $value : $rule['default'];
                    break;
                case 'number':
                    $clean[ $key ] = is_numeric( $value ) ? max( $rule['min'], min( $rule['max'], (int) round( (float) $value ) ) ) : $rule['default'];
                    break;
                case 'color':
                    $clean[ $key ] = sanitize_hex_color( $value ) ?: $rule['default'];
                    break;
                default:
                    $clean[ $key ] = mb_substr( sanitize_text_field( $value ), 0, $rule['max'] );
            }
        }
        return $clean;
    }

    /**
     * Preset of a bump: the skin's preset with the colors and image position chosen for the bump.
     *
     * @param int   $bump_id Bump ID (0 for the preview of a new bump).
     * @param array $meta    Bump settings.
     * @return array Clean preset.
     */
    public static function bump_preset( $bump_id, $meta ) {
        $slug   = Naxoorbu_Frontend::get_skin_style( $meta )['skin'];
        $skin   = self::registry()[ $slug ] ?? [];
        $preset = (array) ( $skin['preset'] ?? [] );

        foreach ( (array) ( $skin['colors'] ?? [] ) as $part => $color ) {
            $preset[ $part ] = sanitize_hex_color( (string) ( $meta[ "{$slug}_{$part}_color" ] ?? '' ) ) ?: $color['default'];
        }

        /**
         * Filter the preset of a bump, e.g. to apply colors an extension saves for it.
         *
         * @since 1.3.0
         * @param array  $preset  Values, see Naxoorbu_Skins::preset_schema(). Checked afterwards.
         * @param int    $bump_id Bump ID (0 for the preview of a new bump).
         * @param array  $meta    Bump settings.
         * @param string $slug    Skin slug.
         */
        $preset = self::clean_preset( apply_filters( 'naxoorbu_bump_preset', $preset, (int) $bump_id, $meta, $slug ) );

        if ( ! empty( $skin['own_image'] ) ) {
            return $preset;
        }
        if ( in_array( $preset['media'], [ 'left', 'right' ], true ) && in_array( $meta['image_position'] ?? '', [ 'left', 'right' ], true ) ) {
            $preset['media'] = $meta['image_position'];
        }
        // 96 is the width every bump starts with: the skin's own size then looks best.
        $width = (int) ( $meta['image_width'] ?? 96 );
        if ( 96 !== $width && 'top' !== $preset['media'] ) {
            $preset['media_size'] = max( 50, min( 200, $width ) );
        }
        return $preset;
    }

    /**
     * Classes, CSS variables and labels that give a bump of the parts layout its look.
     * Both checkouts print them as they are.
     *
     * @param int   $bump_id Bump ID (0 for the preview of a new bump).
     * @param array $meta    Bump settings.
     * @return array { classes: string[], vars: string[] (name => value), labels: { add, added, badge, details } }
     */
    public static function parts( $bump_id, $meta ) {
        $parts = self::preset_parts( self::bump_preset( $bump_id, $meta ) );

        /**
         * Filter the look of a bump of the parts layout.
         *
         * @since 1.3.0
         * @param array $parts   { classes: string[], vars: string[] (name => value), labels: { add, added,
         *                       badge (when the bump has none), details (opens the text; '' = always shown) } }.
         * @param int   $bump_id Bump ID (0 for the preview of a new bump).
         * @param array $meta    Bump settings.
         */
        $parts = (array) apply_filters( 'naxoorbu_skin_parts', $parts, (int) $bump_id, $meta );

        $vars = [];
        foreach ( (array) ( $parts['vars'] ?? [] ) as $name => $value ) {
            // Printed in a style attribute: one plain value per variable.
            if ( preg_match( '/^--naxoorbu-[a-z-]+$/', (string) $name ) && preg_match( '/^[#\w.% -]+$/', (string) $value ) ) {
                $vars[ $name ] = (string) $value;
            }
        }
        return [
            'classes' => array_values( array_filter( array_map( 'sanitize_html_class', (array) ( $parts['classes'] ?? [] ) ) ) ),
            'vars'    => $vars,
            'labels'  => [
                'add'     => (string) ( $parts['labels']['add'] ?? '' ),
                'added'   => (string) ( $parts['labels']['added'] ?? '' ),
                'badge'   => (string) ( $parts['labels']['badge'] ?? '' ),
                'details' => (string) ( $parts['labels']['details'] ?? '' ),
            ],
        ];
    }

    /**
     * Badge of a bump: its own, else the one its skin brings.
     *
     * @param array      $meta  Bump settings.
     * @param array|null $parts See parts(); null for Skins 1 to 3.
     * @return string Text with tags, '' for none.
     */
    public static function badge( $meta, $parts ) {
        if ( ! empty( $meta['show_badge'] ) ) {
            return (string) ( $meta['badge_text'] ?? 'Special Offer' );
        }
        return (string) ( $parts['labels']['badge'] ?? '' );
    }

    /**
     * Classes, CSS variables and labels for a clean preset.
     *
     * @param array $p Clean preset, see clean_preset().
     * @return array { classes, vars, labels }
     */
    public static function preset_parts( $p ) {
        $or       = function ( $color, $fallback ) { return '' !== $color ? $color : $fallback; };
        $badge_bg = $or( $p['badge_bg'], $p['accent'] );

        return [
            'classes' => [
                'naxoorbu-media-' . $p['media'],
                'naxoorbu-control-' . $p['control'],
                'naxoorbu-control-at-' . $p['control_place'],
                'naxoorbu-price-at-' . $p['price_place'],
                'naxoorbu-align-' . $p['align'],
                'naxoorbu-border-' . $p['border_style'],
                'naxoorbu-shadow-' . $p['shadow'],
                'naxoorbu-badge-' . $p['badge_shape'],
                'naxoorbu-badge-at-' . $p['badge_place'],
            ],
            'vars'    => [
                '--naxoorbu-bg'           => $p['bg'],
                '--naxoorbu-text'         => $p['text'],
                '--naxoorbu-price'        => $or( $p['price'], $p['text'] ),
                '--naxoorbu-accent'       => $p['accent'],
                '--naxoorbu-accent-text'  => $or( $p['accent_text'], self::readable_on( $p['accent'] ) ),
                '--naxoorbu-border'       => $p['border'],
                '--naxoorbu-added-bg'     => $or( $p['added_bg'], $p['bg'] ),
                '--naxoorbu-added-border' => $or( $p['added_border'], $p['accent'] ),
                '--naxoorbu-badge-bg'     => $badge_bg,
                '--naxoorbu-badge-text'   => $or( $p['badge_text'], self::readable_on( $badge_bg ) ),
                '--naxoorbu-border-width' => $p['border_width'] . 'px',
                '--naxoorbu-radius'       => $p['radius'] . 'px',
                '--naxoorbu-padding'      => $p['padding'] . 'px',
                '--naxoorbu-gap'          => $p['gap'] . 'px',
                '--naxoorbu-title-size'   => $p['title_size'] . 'px',
                '--naxoorbu-title-weight' => $p['title_weight'],
                '--naxoorbu-text-size'    => $p['text_size'] . 'px',
                '--naxoorbu-media-size'   => $p['media_size'] . 'px',
            ],
            'labels'  => [
                'add'     => $or( $p['add_label'], __( 'Add', 'naxolabs-order-bump' ) ),
                'added'   => $or( $p['added_label'], __( 'Added', 'naxolabs-order-bump' ) ),
                'badge'   => $p['auto_badge'],
                'details' => 'details' === $p['text_mode'] ? __( 'Details', 'naxolabs-order-bump' ) : '',
            ],
        ];
    }

    /**
     * Contrast ratio of two colors (WCAG 2), from 1 to 21. Text needs at least 4.5.
     *
     * @param string $a Hex color.
     * @param string $b Hex color.
     * @return float
     */
    public static function contrast( $a, $b ) {
        $luminance = function ( $hex ) {
            $hex = ltrim( $hex, '#' );
            $hex = 3 === strlen( $hex ) ? $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2] : $hex;
            $sum = 0;
            foreach ( [ 0.2126, 0.7152, 0.0722 ] as $i => $weight ) {
                $c    = hexdec( substr( $hex, 2 * $i, 2 ) ) / 255;
                $sum += $weight * ( $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 ) );
            }
            return $sum;
        };
        $a = $luminance( $a );
        $b = $luminance( $b );
        return ( max( $a, $b ) + 0.05 ) / ( min( $a, $b ) + 0.05 );
    }

    /**
     * White or near-black text, whichever is easier to read on a color.
     *
     * @param string $color Hex color.
     * @return string Hex color.
     */
    private static function readable_on( $color ) {
        return self::contrast( '#ffffff', $color ) >= self::contrast( '#111827', $color ) ? '#ffffff' : '#111827';
    }
}
