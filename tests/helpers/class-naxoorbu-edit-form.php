<?php
/**
 * Opens a bump on the real edit screen and saves it again, as a shop owner does.
 * The Pro repo holds a copy of this file.
 *
 * @package NaxolabsOrderBump
 */

if ( ! class_exists( 'Naxoorbu_Edit_Form' ) ) {

    /**
     * The edit form.
     */
    class Naxoorbu_Edit_Form {

        /**
         * Fields the browser would send if the owner opened the bump and pressed Save.
         *
         * @param int $bump_id Bump ID.
         * @return array
         */
        public static function open( $bump_id ) {
            $_GET['edit'] = (string) $bump_id;
            ob_start();
            ( new Naxoorbu_Admin() )->render_edit_page();
            $html = ob_get_clean();
            unset( $_GET['edit'] );
            return self::fields( $html );
        }

        /**
         * Fields of the form in a page, read like a browser does.
         *
         * @param string $html Page.
         * @return array
         */
        public static function fields( $html ) {
            // A browser takes everything inside a <textarea> as text, tags too.
            $html = preg_replace_callback( '~(<textarea\b[^>]*>)(.*?)(</textarea>)~is', function ( $m ) {
                return $m[1] . htmlspecialchars( $m[2], ENT_NOQUOTES, 'UTF-8', false ) . $m[3];
            }, $html );

            $previous = libxml_use_internal_errors( true );
            $dom      = new DOMDocument();
            $dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
            libxml_clear_errors();
            libxml_use_internal_errors( $previous );

            $pairs = [];
            $query = '//form[@id="naxoorbu-edit-form"]//*[(self::input or self::select or self::textarea) and @name and not(@disabled) and not(ancestor::fieldset[@disabled])]';
            foreach ( ( new DOMXPath( $dom ) )->query( $query ) as $field ) {
                $name = $field->getAttribute( 'name' );
                if ( 'textarea' === $field->nodeName ) {
                    $pairs[] = [ $name, $field->textContent ];
                } elseif ( 'select' === $field->nodeName ) {
                    foreach ( self::chosen( $field ) as $value ) {
                        $pairs[] = [ $name, $value ];
                    }
                } elseif ( in_array( $field->getAttribute( 'type' ), [ 'submit', 'button', 'image', 'reset', 'file' ], true ) ) {
                    continue;
                } elseif ( ! in_array( $field->getAttribute( 'type' ), [ 'checkbox', 'radio' ], true ) || $field->hasAttribute( 'checked' ) ) {
                    $pairs[] = [ $name, $field->hasAttribute( 'value' ) ? $field->getAttribute( 'value' ) : ( 'text' === $field->getAttribute( 'type' ) ? '' : 'on' ) ];
                }
            }

            $fields = [];
            parse_str(
                implode( '&', array_map( function ( $pair ) {
                    return urlencode( $pair[0] ) . '=' . urlencode( $pair[1] );
                }, $pairs ) ),
                $fields
            );
            return $fields;
        }

        /**
         * Values a <select> sends.
         */
        private static function chosen( $select ) {
            $values = [];
            $first  = null;
            foreach ( $select->getElementsByTagName( 'option' ) as $option ) {
                $value = $option->hasAttribute( 'value' ) ? $option->getAttribute( 'value' ) : trim( $option->textContent );
                if ( null === $first && ! $option->hasAttribute( 'disabled' ) ) $first = $value;
                if ( $option->hasAttribute( 'selected' ) ) $values[] = $value;
            }
            if ( $select->hasAttribute( 'multiple' ) ) return $values;
            return $values ? [ end( $values ) ] : ( null === $first ? [] : [ $first ] );
        }

        /**
         * Send the fields to the real save handler.
         *
         * @param array $fields Fields.
         * @throws RuntimeException If the bump was not saved.
         */
        public static function save( $fields ) {
            $fields['naxoorbu_nonce'] = wp_create_nonce( 'naxoorbu_save_bump' );
            $stop = function () {
                throw new RuntimeException( 'saved' );
            };
            $_POST    = wp_slash( $fields ); // WordPress slashes every request.
            $_REQUEST = $_POST;
            add_filter( 'wp_redirect', $stop, 1 );
            try {
                ( new Naxoorbu_Admin() )->handle_save();
            } catch ( RuntimeException $e ) {
                if ( 'saved' !== $e->getMessage() ) throw $e;
            } finally {
                remove_filter( 'wp_redirect', $stop, 1 );
                $_POST    = [];
                $_REQUEST = [];
            }
        }

        /**
         * Values that were stored and are now missing or different. New keys are fine.
         *
         * @param mixed  $before Stored before.
         * @param mixed  $after  Stored now.
         * @param string $path   Name for the message.
         * @return string[]
         */
        public static function lost( $before, $after, $path ) {
            if ( ! is_array( $before ) ) {
                $same = is_string( $before ) && is_string( $after )
                    ? html_entity_decode( $before, ENT_QUOTES, 'UTF-8' ) === html_entity_decode( $after, ENT_QUOTES, 'UTF-8' ) // "&" and "&amp;" look the same.
                    : ! is_array( $after ) && $before == $after; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- 20 and 20.0 are the same discount.
                return $same ? [] : [ "$path: was " . wp_json_encode( $before ) . ', is ' . wp_json_encode( $after ) ];
            }
            if ( ! is_array( $after ) ) return [ "$path: was a list, is " . wp_json_encode( $after ) ];
            $lost = [];
            foreach ( $before as $key => $value ) {
                $lost = array_merge( $lost, self::lost( $value, $after[ $key ] ?? null, "$path > $key" ) );
            }
            if ( array_values( $before ) === $before && count( $after ) > count( $before ) ) {
                $lost[] = "$path: got entries that were not there: " . wp_json_encode( $after );
            }
            return $lost;
        }
    }
}
