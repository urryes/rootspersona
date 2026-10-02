<?php
/**
 * Rootspersona SVG Export Handler
 * Exports SVG trees to PNG and PDF formats
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Rootspersona_SVG_Export {

    /**
     * Export SVG to PNG
     * 
     * @param string $svg SVG content
     * @param string $filename Output filename (without extension)
     * @param int $width Output width in pixels
     * @param int $height Output height in pixels
     * @return array|WP_Error Array with path and url, or WP_Error on failure
     */
    public static function export_to_png( $svg, $filename = 'tree', $width = 1920, $height = 1080 ) {
        // Check if Imagick is available
        if ( ! extension_loaded( 'imagick' ) ) {
            return new WP_Error( 'imagick_not_available', __( 'Imagick extension is not available.', 'rootspersona' ) );
        }

        try {
            // Create Imagick object
            $imagick = new Imagick();
            $imagick->setBackgroundColor( new ImagickPixel( 'white' ) );
            $imagick->setResolution( 300, 300 ); // High resolution
            $imagick->readImageBlob( $svg );
            $imagick->setImageFormat( 'png' );
            $imagick->resizeImage( $width, $height, Imagick::FILTER_LANCZOS, 1, true );

            // Get upload directory
            $upload_dir = wp_upload_dir();
            if ( ! empty( $upload_dir['error'] ) ) {
                return new WP_Error( 'upload_dir_error', $upload_dir['error'] );
            }

            // Create export directory
            $export_dir = $upload_dir['basedir'] . '/rootspersona-exports';
            $export_url = $upload_dir['baseurl'] . '/rootspersona-exports';

            if ( ! file_exists( $export_dir ) ) {
                wp_mkdir_p( $export_dir );
                // Add .htaccess for security
                file_put_contents( $export_dir . '/.htaccess', "# Allow PNG files\n<FilesMatch \"\\.png$\">\n    Order allow,deny\n    Allow from all\n</FilesMatch>\n" );
                file_put_contents( $export_dir . '/index.php', '<?php // Silence is golden' );
            }

            // Save file
            $filepath = $export_dir . '/' . sanitize_file_name( $filename ) . '.png';
            $fileurl = $export_url . '/' . sanitize_file_name( $filename ) . '.png';

            $imagick->writeImage( $filepath );
            $imagick->clear();
            $imagick->destroy();

            // Cleanup old files (older than 7 days)
            self::cleanup_old_files( $export_dir, 7 * DAY_IN_SECONDS );

            return [
                'path' => $filepath,
                'url'  => $fileurl,
            ];

        } catch ( Exception $e ) {
            return new WP_Error( 'export_error', __( 'Failed to export PNG: ', 'rootspersona' ) . $e->getMessage() );
        }
    }

    /**
     * Export SVG to PDF
     * 
     * @param string $svg SVG content
     * @param string $filename Output filename (without extension)
     * @param string $page_size Page size (A4, Letter, etc.)
     * @param string $orientation Page orientation (portrait, landscape)
     * @return array|WP_Error Array with path and url, or WP_Error on failure
     */
    public static function export_to_pdf( $svg, $filename = 'tree', $page_size = 'A4', $orientation = 'portrait' ) {
        // Check if Imagick is available
        if ( ! extension_loaded( 'imagick' ) ) {
            return new WP_Error( 'imagick_not_available', __( 'Imagick extension is not available.', 'rootspersona' ) );
        }

        try {
            // Convert SVG to PNG first
            $imagick = new Imagick();
            $imagick->setBackgroundColor( new ImagickPixel( 'white' ) );
            $imagick->setResolution( 300, 300 );
            $imagick->readImageBlob( $svg );
            $imagick->setImageFormat( 'png' );

            // Determine page dimensions
            $dimensions = self::get_page_dimensions( $page_size, $orientation );
            $page_width = $dimensions['width'];
            $page_height = $dimensions['height'];

            // Resize image to fit page
            $imagick->resizeImage( $page_width, $page_height, Imagick::FILTER_LANCZOS, 1, true );

            // Create PDF
            $imagick->setImageFormat( 'pdf' );

            // Get upload directory
            $upload_dir = wp_upload_dir();
            if ( ! empty( $upload_dir['error'] ) ) {
                return new WP_Error( 'upload_dir_error', $upload_dir['error'] );
            }

            // Create export directory
            $export_dir = $upload_dir['basedir'] . '/rootspersona-exports';
            $export_url = $upload_dir['baseurl'] . '/rootspersona-exports';

            if ( ! file_exists( $export_dir ) ) {
                wp_mkdir_p( $export_dir );
                file_put_contents( $export_dir . '/.htaccess', "# Allow PDF files\n<FilesMatch \"\\.pdf$\">\n    Order allow,deny\n    Allow from all\n</FilesMatch>\n" );
                file_put_contents( $export_dir . '/index.php', '<?php // Silence is golden' );
            }

            // Save file
            $filepath = $export_dir . '/' . sanitize_file_name( $filename ) . '.pdf';
            $fileurl = $export_url . '/' . sanitize_file_name( $filename ) . '.pdf';

            $imagick->writeImage( $filepath );
            $imagick->clear();
            $imagick->destroy();

            // Cleanup old files
            self::cleanup_old_files( $export_dir, 7 * DAY_IN_SECONDS );

            return [
                'path' => $filepath,
                'url'  => $fileurl,
            ];

        } catch ( Exception $e ) {
            return new WP_Error( 'export_error', __( 'Failed to export PDF: ', 'rootspersona' ) . $e->getMessage() );
        }
    }

    /**
     * Get page dimensions in pixels at 300 DPI
     * 
     * @param string $page_size Page size
     * @param string $orientation Orientation
     * @return array Width and height in pixels
     */
    private static function get_page_dimensions( $page_size, $orientation ) {
        $dpi = 300;
        $dimensions = [
            'A4' => [ 'width' => 8.27, 'height' => 11.69 ], // inches
            'Letter' => [ 'width' => 8.5, 'height' => 11 ],
            'Legal' => [ 'width' => 8.5, 'height' => 14 ],
        ];

        $size = $dimensions[ $page_size ] ?? $dimensions['A4'];
        $width = $size['width'];
        $height = $size['height'];

        if ( $orientation === 'landscape' ) {
            list( $width, $height ) = [ $height, $width ];
        }

        return [
            'width'  => (int) ( $width * $dpi ),
            'height' => (int) ( $height * $dpi ),
        ];
    }

    /**
     * Cleanup old export files
     * 
     * @param string $dir Directory path
     * @param int $max_age Maximum age in seconds
     */
    private static function cleanup_old_files( $dir, $max_age ) {
        $files = glob( $dir . '/*.{png,pdf}', GLOB_BRACE );
        
        if ( ! $files ) {
            return;
        }
        
        $now = time();
        
        foreach ( $files as $file ) {
            if ( is_file( $file ) && ( $now - filemtime( $file ) ) > $max_age ) {
                wp_delete_file( $file );
            }
        }
    }
}

