<?php
/**
 * Rootspersona SVG Export Admin Interface
 * Compatible with Rootspersona 3.7.6 (forked by urryes)
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Rootspersona_SVG_Admin {

    public function __construct() {
        add_action( 'admin_menu', [ $this, 'add_menu_page' ], 20 );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'admin_post_rootspersona_generate_svg', [ $this, 'handle_download' ] );
        add_action( 'wp_ajax_rootspersona_clear_svg_cache', [ $this, 'ajax_clear_cache' ] );
    }

    /**
     * Add SVG Export submenu under Rootspersona (slug: 'roots-persona')
     */
    public function add_menu_page() {
        // Safety check: ensure Rootspersona main menu exists
        global $submenu;
        if ( ! isset( $submenu['roots-persona'] ) ) {
            // Fallback: add under Settings if main menu missing (unlikely)
            $parent_slug = 'options-general.php';
        } else {
            $parent_slug = 'roots-persona';
        }

        add_submenu_page(
            $parent_slug,
            __( 'SVG Tree Export', 'rootspersona' ),
            __( 'SVG Export', 'rootspersona' ),
            'manage_options',
            'roots-svg-export',
            [ $this, 'render_page' ]
        );
    }

    public function enqueue_assets() {
        // Current admin page slug, sanitized for comparison only.
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( 'roots-svg-export' !== $page ) {
            return;
        }

        wp_register_script(
            'rootspersona-svg-admin',
            plugins_url( '../js/rootspersona-inline.js', __FILE__ ),
            array( 'jquery' ),
            defined( 'ROOTSPERSONA_VERSION' ) ? ROOTSPERSONA_VERSION : false,
            true
        );
        wp_enqueue_script( 'rootspersona-svg-admin' );
        wp_add_inline_script(
            'rootspersona-svg-admin',
            'window.rpSvgAdmin = ' . wp_json_encode(
                array(
                    'nonce'   => wp_create_nonce( 'rootspersona_clear_svg_cache' ),
                    'loading' => __( 'Clearing...', 'rootspersona' ),
                    'success' => __( '? Cache cleared.', 'rootspersona' ),
                    'error'   => __( '? Error clearing cache.', 'rootspersona' ),
                    'network' => __( '? Network error.', 'rootspersona' ),
                )
            ) . ';
            jQuery(function($) {
                $("#rp-clear-svg-cache").on("click", function() {
                    const btn = $(this).prop("disabled", true);
                    $("#rp-cache-status").text(window.rpSvgAdmin.loading);

                    $.post(ajaxurl, {
                        action: "rootspersona_clear_svg_cache",
                        _ajax_nonce: window.rpSvgAdmin.nonce
                    })
                    .done(function(res) {
                        const msg = res.success
                            ? "<span style=\"color:green\">" + window.rpSvgAdmin.success + "</span>"
                            : "<span style=\"color:red\">" + window.rpSvgAdmin.error + "</span>";
                        $("#rp-cache-status").html(msg);
                    })
                    .fail(function() {
                        $("#rp-cache-status").html("<span style=\"color:red\">" + window.rpSvgAdmin.network + "</span>");
                    })
                    .always(function() {
                        btn.prop("disabled", false);
                    });
                });
            });',
            'after'
        );
    }

    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions.', 'rootspersona' ) );
        }

        $batches  = $this->get_batch_list();
        // Internal admin filter parameter; read-only and sanitized.
        $batch_id = isset( $_GET['batch_id'] ) ? sanitize_text_field( wp_unslash( $_GET['batch_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        
        // If no batch_id provided or it's 'default', use the first available batch
        if ( empty( $batch_id ) || $batch_id === 'default' ) {
            $batch_ids = array_keys( $batches );
            $batch_id = ! empty( $batch_ids ) ? $batch_ids[0] : '1';
        }
        
        // Ensure batch_id is numeric (convert string to number)
        $batch_id = is_numeric( $batch_id ) ? (string) $batch_id : '1';
        
        $persons  = $this->get_persons_for_batch( $batch_id );

        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Rootspersona SVG Tree Export', 'rootspersona' ); ?></h1>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'rootspersona_generate_svg' ); ?>
                <input type="hidden" name="action" value="rootspersona_generate_svg">

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row">
                            <label for="batch_id"><?php esc_html_e( 'Batch', 'rootspersona' ); ?></label>
                        </th>
                        <td>
                            <select name="batch_id" id="batch_id" class="js-rp-autosubmit">
                                <?php foreach ( $batches as $id => $name ): ?>
                                    <option value="<?php echo esc_attr( $id ); ?>" <?php selected( $id, $batch_id ); ?>>
                                        <?php echo esc_html( $name ?: $id ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description">
                                <?php esc_html_e( 'GEDCOM batches — choose the tree you want to export.', 'rootspersona' ); ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="person_id"><?php esc_html_e( 'Root Person', 'rootspersona' ); ?></label>
                        </th>
                        <td>
                            <select name="person_id" id="person_id" required style="width:100%;max-width:400px;">
                                <option value=""><?php esc_html_e( '— Select a person —', 'rootspersona' ); ?></option>
                                <?php foreach ( $persons as $p ): ?>
                                    <option value="<?php echo esc_attr( $p['id'] ); ?>">
                                        <?php echo esc_html( $p['name'] ); ?>
                                        <?php if ( $p['birth'] ): ?> (<?php echo esc_html( $p['birth'] ); ?>)<?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ( empty( $persons ) ): ?>
                                <p class="description" style="color:#d63638;">
                                    <?php
                                    printf(
                                        /* translators: %s: batch id. */
                                        esc_html__( 'No persons found for batch "%s". Please upload a GEDCOM first.', 'rootspersona' ),
                                        esc_html( $batch_id )
                                    );
                                    ?>
                                </p>
                            <?php endif; ?>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row"><?php esc_html_e( 'Options', 'rootspersona' ); ?></th>
                        <td>
                            <fieldset>
                                <label>
                                    <input type="checkbox" name="include_photos" value="1" checked>
                                    <?php esc_html_e( 'Include photos (fallback to gendered avatar if missing)', 'rootspersona' ); ?>
                                </label><br>

                                <label>
                                    <input type="checkbox" name="orientation" value="vertical" checked>
                                    <?php esc_html_e( 'Vertical tree (ancestor > person > descendant)', 'rootspersona' ); ?>
                                </label><br>

                                <p class="description">
                                    <?php esc_html_e( 'Large trees (>300 people) may take time. Results are cached for 24 hours.', 'rootspersona' ); ?>
                                </p>
                            </fieldset>
                        </td>
                    </tr>
                </table>

                <?php submit_button( __( 'Generate & Download SVG', 'rootspersona' ), 'primary' ); ?>
            </form>

            <?php if ( ! empty( $batch_id ) && ! empty( $persons ) ) : ?>
                <hr>
                <h2><?php esc_html_e( 'Preview', 'rootspersona' ); ?></h2>
                <p class="description">
                    <?php esc_html_e( 'Select a person above and click "Generate & Download SVG" to see the tree. For preview, use the shortcode on a page.', 'rootspersona' ); ?>
                </p>
            <?php endif; ?>

            <hr>

            <h2><?php esc_html_e( 'Cache Management', 'rootspersona' ); ?></h2>
            <p>
                <button type="button" class="button" id="rp-clear-svg-cache">
                    <?php esc_html_e( 'Clear SVG Cache', 'rootspersona' ); ?>
                </button>
                <span id="rp-cache-status"></span>
            </p>

        </div>
        <?php
    }

    /**
     * Get list of available batches (from Rootspersona core)
     */
    private function get_batch_list() {
        try {
            $batch_ids = Rootspersona_Dao_Factory::get_rp_persona_dao()->get_batch_ids();
            $batches = [];
            if ( $batch_ids && is_array( $batch_ids ) ) {
                foreach ( $batch_ids as $batch_id ) {
                    $batches[ $batch_id ] = $batch_id;
                }
            }
            if ( empty( $batches ) ) {
                $batches['1'] = '1';
            }
            return $batches;
        } catch ( Exception $e ) {
            return [ '1' => '1' ];
        }
    }

    /**
     * Get persons for a batch using Rootspersona�s index.xml (lightweight)
     */
    private function get_persons_for_batch( $batch_id ) {
        try {
            // Ensure batch_id is numeric and convert to string for consistency
            if ( ! is_numeric( $batch_id ) ) {
                $batch_id = '1';
            }
            // Keep as string since set_number() will handle it
            $batch_id_str = (string) $batch_id;
            $batch_id_num = (int) $batch_id;
            
            // Get all persons for this batch from database using DAO
            // Use the same query structure as get_persons_no_page but without the wp_page_id restriction
            $sql = "SELECT ri.id AS id, ri.batch_id AS batch_id,
                    rnp.given AS given, rnp.surname AS surname
                    FROM rootspersona_indi ri
                    LEFT OUTER JOIN rootspersona_indi_option rio 
                        ON rio.indi_batch_id = ri.batch_id AND rio.indi_id = ri.id
                    JOIN rootspersona_indi_name rip 
                        ON ri.id = rip.indi_id AND ri.batch_id = rip.indi_batch_id AND rip.seq_nbr = 1
                    JOIN rootspersona_name_personal rnp 
                        ON rip.name_id = rnp.id
                    WHERE ri.batch_id = ?
                    AND (rio.privacy_code IS NULL OR rio.privacy_code != 'Exc')
                    ORDER BY rnp.surname, rnp.given";
            
            $sql_query = new Rootspersona_Sql_Query( $sql );
            $sql_query->set_number( $batch_id_str );
            $rows = Rootspersona_Query_Executor::execute( $sql_query );
            
            $persons = [];
            if ( $rows && is_array( $rows ) && count( $rows ) > 0 ) {
                $persona_dao = Rootspersona_Dao_Factory::get_rp_persona_dao();
                foreach ( $rows as $row ) {
                    $id = isset( $row['id'] ) ? $row['id'] : '';
                    if ( empty( $id ) ) continue;
                    
                    $given = isset( $row['given'] ) ? trim( $row['given'] ) : '';
                    $surname = isset( $row['surname'] ) ? trim( $row['surname'] ) : '';
                    $name = trim( $given . ' ' . $surname );
                    if ( empty( $name ) ) {
                        $name = 'Unknown';
                    }
                    
                    // Get birth date using DAO method
                    $birth = '';
                    try {
                        $birth = $persona_dao->get_birth_date( $batch_id_num, $id );
                        if ( $birth ) {
                            $birth = trim( $birth );
                        }
                    } catch ( Exception $e ) {
                        // Ignore errors getting birth date
                    }
                    
                    $persons[] = [
                        'id' => $id,
                        'name' => $name,
                        'birth' => $birth
                    ];
                }
            }
            
            return $persons;
        } catch ( Exception $e ) {
            return [];
        }
    }

    /**
     * Handle SVG generation & download
     */
    public function handle_download() {
        // Проверка прав доступа и nonce
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Access denied. Insufficient permissions.', 'rootspersona' ) );
        }
        
        $nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
        if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'rootspersona_generate_svg' ) ) {
            wp_die( esc_html__( 'Access denied. Security check failed.', 'rootspersona' ) );
        }

        $batch_id_raw = isset( $_POST['batch_id'] ) ? sanitize_text_field( wp_unslash( $_POST['batch_id'] ) ) : '';
        // Ensure batch_id is numeric
        if ( empty( $batch_id_raw ) || $batch_id_raw === 'default' || ! is_numeric( $batch_id_raw ) ) {
            $batch_id = '1';
        } else {
            $batch_id = (string) $batch_id_raw;
        }
        
        $person_id     = isset( $_POST['person_id'] ) ? sanitize_text_field( wp_unslash( $_POST['person_id'] ) ) : '';
        $include_photos = ! empty( $_POST['include_photos'] );
        $orientation    = isset( $_POST['orientation'] ) ? sanitize_text_field( wp_unslash( $_POST['orientation'] ) ) : 'vertical';

        if ( empty( $person_id ) ) {
            wp_die( esc_html__( 'Please select a person.', 'rootspersona' ) );
        }

        // Lazy-load generator only when needed
        $generator_file = plugin_dir_path( __FILE__ ) . '../includes/class-rootspersona-svg-generator.php';
        if ( ! file_exists( $generator_file ) ) {
            wp_die( esc_html__( 'SVG generator file not found.', 'rootspersona' ) );
        }
        require_once $generator_file;

        try {
            $generator = new Rootspersona_SVG_Generator( $batch_id, [
                'include_photos' => $include_photos,
                'orientation'    => $orientation,
                'max_nodes'      => 500,
                'max_depth'      => 10,
            ] );

            // Get tree statistics before generating
            $tree_data = $this->get_tree_statistics( $person_id, $batch_id );
            
            $svg = $generator->generate_svg( $person_id );

            if ( empty( $svg ) || ! is_string( $svg ) || strpos( $svg, '<svg' ) === false ) {
                wp_die( esc_html__( 'Failed to generate SVG. Check person ID and batch data.', 'rootspersona' ) );
            }

            if ( $tree_data ) {
            }

            // Сохранить SVG в файл
            $result = $this->save_svg_file( $svg, $batch_id, $person_id );
            
            if ( is_wp_error( $result ) ) {
                wp_die( esc_html( $result->get_error_message() ) );
            }
            
            // Редирект на файл SVG
            wp_safe_redirect( esc_url_raw( $result['url'] ) );
            exit;
            
        } catch ( Exception $e ) {
            wp_die( 
                esc_html__( 'An error occurred while generating SVG. Please check the error logs.', 'rootspersona' ),
                esc_html__( 'SVG Generation Error', 'rootspersona' ),
                [ 'response' => 500 ]
            );
        }
    }

    /**
     * Сохранить SVG в файл и вернуть URL
     * 
     * @param string $svg SVG контент
     * @param string $batch_id ID батча
     * @param string $person_id ID персоны
     * @return array|WP_Error Массив с path и url или ошибка
     */
    private function save_svg_file( $svg, $batch_id, $person_id ) {
        // Получить директорию uploads
        $upload_dir = wp_upload_dir();
        
        if ( ! empty( $upload_dir['error'] ) ) {
            return new WP_Error( 'upload_dir_error', $upload_dir['error'] );
        }
        
        // Создать поддиректорию для SVG файлов
        $svg_dir = $upload_dir['basedir'] . '/rootspersona-svg';
        $svg_url = $upload_dir['baseurl'] . '/rootspersona-svg';
        
        // Создать директорию если не существует
        if ( ! file_exists( $svg_dir ) ) {
            if ( ! wp_mkdir_p( $svg_dir ) ) {
                return new WP_Error( 'mkdir_error', __( 'Failed to create SVG directory.', 'rootspersona' ) );
            }
            
            // Добавить .htaccess для разрешения доступа к SVG файлам
            $htaccess_content = "# Allow SVG files\n<FilesMatch \"\\.svg$\">\n    Order allow,deny\n    Allow from all\n</FilesMatch>\n";
            file_put_contents( $svg_dir . '/.htaccess', $htaccess_content );
            
            // Добавить index.php для безопасности
            file_put_contents( $svg_dir . '/index.php', '<?php // Silence is golden' );
        }
        
        // Имя файла: drevo_[batch_id]_[person_id]_[timestamp].svg
        $sanitized_person_id = preg_replace( '/[^a-zA-Z0-9_-]/', '_', $person_id );
        $filename = sprintf( 'drevo_%s_%s_%d.svg', $batch_id, $sanitized_person_id, time() );
        $filepath = $svg_dir . '/' . $filename;
        $fileurl = $svg_url . '/' . $filename;
        
        // Записать файл
        $bytes_written = file_put_contents( $filepath, $svg );
        
        if ( $bytes_written === false ) {
            return new WP_Error( 'write_error', __( 'Failed to write SVG file.', 'rootspersona' ) );
        }
        
        // Очистить старые файлы (старше 24 часов)
        $this->cleanup_old_svg_files( $svg_dir, 24 * 3600 );
        
        return [
            'path' => $filepath,
            'url'  => $fileurl,
        ];
    }

    /**
     * Удалить старые SVG файлы
     * 
     * @param string $dir Директория с файлами
     * @param int $max_age Максимальный возраст файла в секундах
     */
    private function cleanup_old_svg_files( $dir, $max_age ) {
        $files = glob( $dir . '/*.svg' );
        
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

    /**
     * Get tree statistics
     * 
     * @param string $person_id Person ID
     * @param string $batch_id Batch ID
     * @return array|false Statistics or false on error
     */
    private function get_tree_statistics( $person_id, $batch_id ) {
        try {
            $generator_file = plugin_dir_path( __FILE__ ) . '../includes/class-rootspersona-svg-generator.php';
            if ( ! file_exists( $generator_file ) ) {
                return false;
            }
            require_once $generator_file;

            $generator = new Rootspersona_SVG_Generator( $batch_id, [
                'max_nodes' => 500,
                'max_depth' => 10,
            ] );

            // Use reflection to access private method
            $reflection = new ReflectionClass( $generator );
            $method = $reflection->getMethod( 'build_tree_iteratively' );
            $method->setAccessible( true );
            
            $tree_data = $method->invoke( $generator, $person_id );
            
            if ( ! $tree_data || ! isset( $tree_data['nodes'] ) ) {
                return false;
            }

            // Calculate depth
            $nodes = $tree_data['nodes'];
            $edges = $tree_data['edges'] ?? [];
            
            // Simple depth calculation
            $max_depth = 0;
            $visited = [];
            $queue = [ [ 'id' => $person_id, 'level' => 0 ] ];
            
            while ( ! empty( $queue ) ) {
                $item = array_shift( $queue );
                $id = $item['id'];
                $level = $item['level'];
                
                if ( isset( $visited[$id] ) ) continue;
                $visited[$id] = true;
                $max_depth = max( $max_depth, $level );
                
                // Add children
                foreach ( $edges as $edge ) {
                    if ( $edge['type'] === 'parent-child' && $edge['from'] === $id ) {
                        if ( ! isset( $visited[$edge['to']] ) ) {
                            $queue[] = [ 'id' => $edge['to'], 'level' => $level + 1 ];
                        }
                    }
                }
            }

            return [
                'node_count' => count( $nodes ),
                'max_depth'  => $max_depth,
                'edge_count' => count( $edges ),
            ];
        } catch ( Exception $e ) {
            return false;
        }
    }

    /**
     * AJAX: clear SVG cache
     */
    public function ajax_clear_cache() {
        check_ajax_referer( 'rootspersona_clear_svg_cache', '_ajax_nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Insufficient permissions.', 'rootspersona' ) ] );
        }

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- transient cleanup task.
        $deleted = $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like( '_transient_rootspersona_svg_' ) . '%',
            $wpdb->esc_like( '_transient_timeout_rootspersona_svg_' ) . '%'
        ) );

        /* translators: %d: number of deleted transients. */
        $message = Rootspersona_I18n::sprintf( _n( '%d transient deleted.', '%d transients deleted.', $deleted, 'rootspersona' ), $deleted );

        wp_send_json_success( [
            'deleted' => (int) $deleted,
            'message' => $message,
        ] );
    }
}

// Init only in admin
if ( is_admin() ) {
    new Rootspersona_SVG_Admin();
}
