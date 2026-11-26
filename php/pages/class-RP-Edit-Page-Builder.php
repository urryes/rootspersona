<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rootspersona_Edit_Page_Builder
{

    /**
     *
     * @param Rootspersona_Persona $persona
     * @param array $options
     * @param string $msg
     * @return string
     */
    public static function allowed_html() {
        $tags = array(
            'form' => array('method','action'), 'input' => array('name','type','value','min','max','checked','placeholder','autocomplete'),
            'textarea' => array('name','rows'), 'select' => array('name'), 'option' => array('value','selected'),
            'button' => array('type','disabled','data-relative'), 'a' => array('href'), 'img' => array('src','alt'),
            'div' => array('data-slot'), 'p' => array('data-id'), 'label' => array('for'), 'details' => array('open'),
            'section' => array(), 'header' => array(), 'h1' => array(), 'h2' => array(), 'h3' => array(), 'summary' => array(),
            'span' => array(), 'fieldset' => array(), 'legend' => array(), 'ul' => array(), 'li' => array(), 'strong' => array(), 'template' => array(),
        );
        foreach ($tags as $tag => $attributes) {
            $tags[$tag] = array_fill_keys(array_merge(array('id','class','hidden','role','aria-controls','aria-expanded','aria-label'), $attributes), true);
        }
        return $tags;
    }

    public static function editor_url($id, $batch, $page) {
        return add_query_arg(array('page' => 'rootsPersona_tools', 'rootspage' => 'edit', 'action' => 'edit',
            'personId' => $id, 'batchId' => $batch, 'srcPage' => $page,
            '_wpnonce' => wp_create_nonce('rootspersona_edit_persona_nonce')), admin_url('tools.php'));
    }

    public static function row_actions($actions, $post) {
        global $wp_query, $wpdb;
        if ('page' !== $post->post_type || 'trash' === $post->post_status || !current_user_can('manage_options') || !current_user_can('edit_post', $post->ID)) {
            return $actions;
        }
        static $pages = array();
        if (!array_key_exists($post->ID, $pages)) {
            $ids = array_unique(array_merge(array($post->ID), wp_parse_id_list(wp_list_pluck((array) ($wp_query->posts ?? array()), 'ID'))));
            $pages += array_fill_keys($ids, null);
            $marks = implode(',', array_fill(0, count($ids), '%d'));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Once per displayed page list; the placeholders are generated from its size.
            foreach ($wpdb->get_results($wpdb->prepare("SELECT id,batch_id,wp_page_id FROM {$wpdb->prefix}rootspersona_indi WHERE wp_page_id IN ($marks)", $ids)) as $row) {
                $pages[$row->wp_page_id] = $row;
            }
        }
        $person = $pages[$post->ID];
        if ($person) {
            self::load_translations();
            $actions['rootspersona'] = '<a href="' . esc_url(self::editor_url($person->id, $person->batch_id, $post->ID)) . '">' . esc_html__('Edit tree data', 'rootspersona') . '</a>';
        }
        return $actions;
    }

    public static function load_translations() {
        // Load the bundled catalog as a fallback for strings missing from an older directory language pack.
        $locale = determine_locale();
        static $loaded = array();
        if (isset($loaded[$locale])) { return; }
        $loaded[$locale] = true;
        $catalog = ROOTSPERSONA_PLUGIN_DIR . 'localization/rootspersona-' . $locale . '.mo';
        if (is_readable($catalog)) {
            get_translations_for_domain('rootspersona');
            load_textdomain('rootspersona', $catalog, $locale);
        }
    }

    public static function enqueue() {
        self::load_translations();
        wp_enqueue_media();
        $base = ROOTSPERSONA_PLUGIN_DIR;
        wp_enqueue_style('rootspersona-person-editor', plugins_url('css/person-editor.css', ROOTSPERSONA_PLUGIN_FILE), array(), (string) filemtime($base . 'css/person-editor.css'));
        wp_enqueue_script('rootspersona-person-editor', plugins_url('js/person-editor.js', ROOTSPERSONA_PLUGIN_FILE), array('jquery', 'jquery-ui-autocomplete'), (string) filemtime($base . 'js/person-editor.js'), true);
        wp_localize_script('rootspersona-person-editor', 'rootspersonaEditor', array(
            'url' => admin_url('admin-ajax.php'),
            'dirty' => __('Unsaved changes', 'rootspersona'), 'saving' => __('Saving changes…', 'rootspersona'),
            'saved' => __('Changes saved.', 'rootspersona'), 'failed' => __('Could not save changes. Please try again.', 'rootspersona'),
            'failedSearch' => __('Search failed. Please try again.', 'rootspersona'), 'searching' => __('Searching…', 'rootspersona'),
            'empty' => __('No matches. Try another name.', 'rootspersona'),
            /* translators: %d: Number of matching people. */
            'results' => __('Matches found: %d. Use the arrow keys to choose.', 'rootspersona'),
            'father' => __('Choose a father', 'rootspersona'), 'mother' => __('Choose a mother', 'rootspersona'),
            'pair' => __('Choose a parent couple', 'rootspersona'), 'spouse' => __('Choose a spouse', 'rootspersona'),
            'noFather' => __('Father not specified', 'rootspersona'), 'noMother' => __('Mother not specified', 'rootspersona'),
            'openFamily' => __('Existing family', 'rootspersona'), 'unlinkSpouse' => __('Remove spouse link', 'rootspersona'),
            'spouseLabel' => __('Spouse', 'rootspersona'), 'view' => __('View page', 'rootspersona'),
            'choosePhoto' => __('Choose a photo', 'rootspersona'), 'usePhoto' => __('Use this photo', 'rootspersona'),
            'confirmExclusion' => __('Remove the page and exclude this person from future imports?', 'rootspersona'),
        ));
    }

    function build($persona, $action, $options, $msg = '') {
        $is_sor = !empty($options['is_system_of_record']);
        $src = absint($options['src_page'] ?? 0);
        $title = trim((string) $persona->full_name);
        $new_url = wp_nonce_url(admin_url('tools.php?page=rootsPersona_tools&rootspage=edit&action=edit'), 'rootspersona_edit_persona_nonce');
        ob_start();
        ?>
        <div class="wrap rp-editor">
            <form id="editPersonaForm" method="post" action="<?php echo esc_url($action); ?>">
                <?php wp_nonce_field('rootspersona_action_nonce', '_wpnonce', false); ?>
                <input type="hidden" name="personId" id="personId" value="<?php echo esc_attr($persona->id); ?>">
                <input type="hidden" name="batchId" id="batchId" value="<?php echo esc_attr($persona->batch_id); ?>">
                <input type="hidden" name="persona_page" id="persona_page" value="<?php echo esc_attr($src); ?>">
                <input type="hidden" name="fullName" value="<?php echo esc_attr($title); ?>">
                <header class="rp-editor-toolbar">
                    <div><span class="description"><?php esc_html_e('Persona editor', 'rootspersona'); ?></span>
                        <h1><?php echo esc_html($title ?: __('New person', 'rootspersona')); ?></h1></div>
                    <div class="rp-editor-actions">
                        <button type="submit" class="button button-primary"><?php esc_html_e('Save', 'rootspersona'); ?></button>
                        <button type="button" id="rp-undo" class="button-link" hidden><?php esc_html_e('Discard changes', 'rootspersona'); ?></button>
                        <a class="rp-editor-view" href="<?php echo esc_url($src ? get_permalink($src) : admin_url('tools.php?page=rootsPersona_tools')); ?>"><?php echo esc_html($src ? __('View page', 'rootspersona') : __('Cancel', 'rootspersona')); ?></a>
                        <?php if ($is_sor) : ?><a href="<?php echo esc_url($new_url); ?>"><?php esc_html_e('New person', 'rootspersona'); ?></a><?php endif; ?>
                    </div>
                    <span id="rp-editor-status" role="status"><?php echo esc_html($msg); ?></span>
                </header>
        <?php
        $html = ob_get_clean();
        if ($is_sor && !empty($persona->id)) {
            $html .= Rootspersona_Group_Sheet_Panel_Creator::create_for_edit($persona, $options);
        }
        $html .= Rootspersona_Header_Panel_Creator::create_for_edit($persona, $options);
        if ($is_sor) {
            if (empty($persona->id)) {
                $html .= Rootspersona_Group_Sheet_Panel_Creator::create_for_edit($persona, $options);
            }
            $html .= Rootspersona_Facts_Panel_Creator::create_for_edit($persona->facts, $options);
        }
        $html .= Rootspersona_Bio_Panel_Creator::create_for_edit($persona->notes, $options);
        $html .= Rootspersona_Picture_Panel_Creator::create_for_edit($persona, $options);
        $html .= $this->create_privacy_panel($persona, $options);
        return $html . '</form></div>';
    }

    function create_privacy_panel($persona, $options) {
        $modes = array(
            'Def' => __('Use the tree privacy settings', 'rootspersona'),
            'Pvt' => __('Visible to administrators only', 'rootspersona'),
            'Mbr' => __('Visible to signed-in users', 'rootspersona'),
            'Pub' => __('Visible to everyone, including for living people', 'rootspersona'),
        );
        $privacy = $persona->privacy ?: 'Def';
        ob_start();
        ?>
        <section class="rp-editor-section">
            <h2><?php esc_html_e('Visibility', 'rootspersona'); ?></h2>
            <fieldset><legend class="screen-reader-text"><?php esc_html_e('Visibility', 'rootspersona'); ?></legend>
            <?php foreach ($modes as $key => $label) : ?>
                <label class="rp-option"><input type="radio" name="privacy_grp" value="<?php echo esc_attr($key); ?>" <?php checked($privacy, $key); ?>> <?php echo esc_html($label); ?></label>
            <?php endforeach; ?>
            <?php if (!empty($persona->id)) : ?>
                <details class="rp-exclusion" <?php echo 'Exc' === $privacy ? 'open' : ''; ?>>
                    <summary><?php esc_html_e('Exclude this person', 'rootspersona'); ?></summary>
                    <label class="rp-option"><input type="radio" name="privacy_grp" value="Exc" <?php checked($privacy, 'Exc'); ?>> <?php esc_html_e('Delete page and exclude this person FROM future uploads.', 'rootspersona'); ?></label>
                </details>
            <?php endif; ?>
            </fieldset>
        </section>
        <?php
        return ob_get_clean();
    }

    /**
     *
     * @param array $options
     * @return array
     */
    public function get_persona_options($options)
    {
        $options['home_url'] = home_url();
        $options['admin_url'] = admin_url();
        $options['plugin_url'] = plugin_dir_url( dirname( __DIR__, 2 ) . '/rootspersona.php' );
        $options['action'] = $options['home_url'] . '/?page_id=' . Rootspersona_Persona_Helper::get_page_id();
        $options['uscore'] = Rootspersona_Persona_Helper::score_user();

        $options['hide_banner'] = 0;
        if (isset($options['src_page']) && !empty($options['src_page'])) {
            $page = get_post($options['src_page']);
            $content = $page ? $page->post_content : '';
            $pictures = array();
            $id = $options['editor_person_id'] ?? '';
            $batch = $options['editor_batch'] ?? 1;
            Rootspersona_Media_Import::editor_photo_tags($content, $id, $batch, null, $pictures);
            $options = array_merge($options, $pictures, Rootspersona_Media_Import::editor_builder_photos($options['src_page'], $id, $batch));

            // Старые глобальные опции (для обратной совместимости, но не используются)
            if (preg_match('/show_picdesc/', $content)) {
                $options['show_picdesc'] = preg_replace(
                    '/.*?show_picdesc=[\'|"](.*)[\'|"].*?/Us',
                    '$1',
                    $content
                );
            }
            if (preg_match('/show_piccaption/', $content)) {
                $options['show_piccaption'] = preg_replace(
                    '/.*?show_piccaption=[\'|"](.*)[\'|"].*?/Us',
                    '$1',
                    $content
                );
            }
            if (preg_match('/pictext_format/', $content)) {
                $options['pictext_format'] = preg_replace(
                    '/.*?pictext_format=[\'|"](.*)[\'|"].*?/Us',
                    '$1',
                    $content
                );
            }
            if (preg_match('/pictext=/', $content)) {
                $options['pictext'] = preg_replace(
                    '/.*?pictext=[\'|"](.*)[\'|"].*?/Us',
                    '$1',
                    $content
                );
            }
        }
        return $options;
    }

    /**
     *
     * @param array $params
     * @return array
     */
    function params_from_html($params)
    {
        $p = array();
        $p['personId'] = isset($params['personId']) ? trim(esc_attr($params['personId'])) : '';
        $p['srcPage'] = isset($params['srcPage']) ? trim(esc_attr($params['srcPage'])) : '';
        $pic_n = 0;
        foreach (array_keys((array) $params) as $k) {
            if (preg_match('/^(?:img(\d+)_upload|cap(\d+))$/', (string) $k, $m)) {
                $pic_n = max($pic_n, (int) ($m[1] !== '' ? $m[1] : $m[2]));
            }
        }
        for ($i = 1; $i <= $pic_n; $i++) {
            $p['picfile' . $i] = isset($params['img' . $i . '_upload']) ? trim(esc_attr($params['img' . $i . '_upload'])) : '';
            $p['piccap' . $i] = isset($params['cap' . $i]) ? trim(esc_attr($params['cap' . $i])) : '';
        }
        return $p;
    }
}
