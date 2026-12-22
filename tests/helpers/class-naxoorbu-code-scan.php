<?php
/**
 * Reads the plugin's own code, for tests that check that public names are still there.
 * The Pro repo holds a copy of this file.
 *
 * @package NaxolabsOrderBump
 */

if ( ! class_exists( 'Naxoorbu_Code_Scan' ) ) {

    /**
     * Code scan.
     */
    class Naxoorbu_Code_Scan {

        /**
         * Shipped files of a plugin: path inside the plugin => code.
         *
         * @param string   $folder     Plugin folder.
         * @param string[] $extensions File types.
         * @return string[]
         */
        public static function files( $folder, $extensions ) {
            $folder = rtrim( str_replace( '\\', '/', $folder ), '/' ) . '/';
            $files  = [];
            foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $folder, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
                $path = substr( str_replace( '\\', '/', $file->getPathname() ), strlen( $folder ) );
                if ( ! in_array( $file->getExtension(), $extensions, true ) || preg_match( '~^(vendor|freemius|tests|bin|node_modules|docs|\.[^/]+)/~', $path ) ) continue;
                $files[ $path ] = file_get_contents( $file->getPathname() );
            }
            return $files;
        }

        /**
         * Hooks the plugin fires, with the number of values they pass (the lowest, if fired twice).
         *
         * @param string $folder Plugin folder.
         * @return int[] Hook name => number of values.
         */
        public static function hooks( $folder ) {
            $hooks = [];
            foreach ( self::files( $folder, [ 'php' ] ) as $code ) {
                $tokens = array_values( array_filter( token_get_all( $code ), function ( $token ) {
                    return ! is_array( $token ) || ! in_array( $token[0], [ T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ], true );
                } ) );
                foreach ( $tokens as $i => $token ) {
                    if ( ! is_array( $token ) || ! in_array( $token[1], [ 'apply_filters', 'do_action' ], true ) ) continue;
                    if ( '(' !== $tokens[ $i + 1 ] || ! is_array( $tokens[ $i + 2 ] ) || T_CONSTANT_ENCAPSED_STRING !== $tokens[ $i + 2 ][0] ) continue;

                    $depth  = 0;
                    $values = 0;
                    for ( $j = $i + 1; $j < count( $tokens ); $j++ ) {
                        if ( in_array( $tokens[ $j ], [ '(', '[' ], true ) ) ++$depth;
                        if ( in_array( $tokens[ $j ], [ ')', ']' ], true ) && 0 === --$depth ) break;
                        if ( ',' === $tokens[ $j ] && 1 === $depth && ')' !== $tokens[ $j + 1 ] ) ++$values;
                    }
                    $name           = trim( $tokens[ $i + 2 ][1], "'\"" );
                    $hooks[ $name ] = min( $hooks[ $name ] ?? PHP_INT_MAX, $values );
                }
            }
            return $hooks;
        }
    }
}
