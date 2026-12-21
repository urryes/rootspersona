<?php
/*
 Plugin Name: RootsPersona
 Description: Build one or more family history pages from a Gedcom file.
 Version: 5.0.0
 Requires at least: 6.0
 Requires PHP: 7.4
 Author: Yuriy Fisenko
 Author URI: https://urryes.ru/
Text Domain: rootspersona
Domain Path: /localization
 License: GPL2
 */

/*  Copyright 2010-2025  Ed Thompson  ( email : ed@rootspersona.com )
/*  Copyright 2026  Yuriy Fisenko  ( email : urryes@bk.ru )
/*  Ed Thompson transferred ownership and maintenance of this plugin to Yuriy Fisenko on 2026-01-27.
This program is free software; you can redistribute it and/or modify
it under the terms of the GNU General Public License, version 2, as
published by the Free Software Foundation.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

You should have received a copt of the GNU General Public License
along with this program; if not, write to the Free Software
Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA
*/

// Prevent direct access to the plugin file.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'ROOTSPERSONA_PLUGIN_FILE' ) ) {
	$rootspersona_same_main = false;
	if ( function_exists( 'wp_normalize_path' ) ) {
		$rootspersona_same_main = ( wp_normalize_path( ROOTSPERSONA_PLUGIN_FILE ) === wp_normalize_path( __FILE__ ) );
	} else {
		$rootspersona_same_main = ( str_replace( '\\', '/', ROOTSPERSONA_PLUGIN_FILE ) === str_replace( '\\', '/', __FILE__ ) );
	}
	if ( ! $rootspersona_same_main ) {
		$GLOBALS['roots_persons_skipped_basename'] = plugin_basename( __FILE__ );
		if ( ! function_exists( 'roots_persons_duplicate_install_notice' ) ) {
			function roots_persons_duplicate_install_notice() {
				if ( ! current_user_can( 'activate_plugins' ) ) {
					return;
				}
				$skipped = isset( $GLOBALS['roots_persons_skipped_basename'] ) ? $GLOBALS['roots_persons_skipped_basename'] : '';
				echo '<div class="notice notice-error"><p>';
				echo esc_html__( 'This RootsPersona file was not loaded: another copy of RootsPersona already loaded the same PHP code. Deactivate the other plugin, then enable only one.', 'rootspersona' );
				if ( $skipped !== '' ) {
					echo ' <code>' . esc_html( $skipped ) . '</code>';
				}
				echo '</p></div>';
			}
			add_action( 'admin_notices', 'roots_persons_duplicate_install_notice' );
		}
		return;
	}
}

if ( class_exists( 'Roots_Persona', false )
	|| class_exists( 'Rootspersona_Persona_Manager', false )
	|| class_exists( 'Rootspersona_Dao_Factory', false )
	|| class_exists( 'Rootspersona_Query_Executor', false )
	|| function_exists( 'rootspersona_init' )
) {
	$GLOBALS['roots_persons_skipped_basename'] = plugin_basename( __FILE__ );
	if ( ! function_exists( 'roots_persons_duplicate_install_notice' ) ) {
		function roots_persons_duplicate_install_notice() {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			$skipped = isset( $GLOBALS['roots_persons_skipped_basename'] ) ? $GLOBALS['roots_persons_skipped_basename'] : '';
			echo '<div class="notice notice-error"><p>';
			echo esc_html__( 'This RootsPersona file was not loaded: another copy already loaded the same PHP code. Deactivate the other plugin.', 'rootspersona' );
			if ( $skipped !== '' ) {
				echo ' <code>' . esc_html( $skipped ) . '</code>';
			}
			echo '</p></div>';
		}
		add_action( 'admin_notices', 'roots_persons_duplicate_install_notice' );
	}
	return;
}

if ( ! defined( 'ROOTSPERSONA_PLUGIN_DIR' ) ) {
	define( 'ROOTSPERSONA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'ROOTSPERSONA_PLUGIN_FILE' ) ) {
	define( 'ROOTSPERSONA_PLUGIN_FILE', __FILE__ );
}
if ( ! defined( 'ROOTSPERSONA_PLUGIN_DIR' ) ) {
	define( 'ROOTSPERSONA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'ROOTSPERSONA_PLUGIN_URL' ) ) {
	define( 'ROOTSPERSONA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'ROOTSPERSONA_VERSION' ) ) {
	define( 'ROOTSPERSONA_VERSION', '5.0.0' );
}
if ( ! defined( 'ROOTS_PERSONA_UNINSTALL_MODE_OPTION' ) ) {
	define( 'ROOTS_PERSONA_UNINSTALL_MODE_OPTION', 'roots_persons_uninstall_mode' );
}

/*
 * Backward-compatibility shim for legacy class names (reviewer note).
 *
 * All plugin classes were renamed to the unique "Rootspersona_" prefix; the
 * plugin code itself no longer declares or references any class with the old
 * "RP_" prefix (or the old unprefixed "Persona_Manager" / "Persona_Validator"
 * names). However, this plugin has been distributed since 2010 and some user
 * sites call its helper classes from theme code using the old names. Instead
 * of declaring ~130 class_alias() entries up front, this autoloader maps an
 * old name to its "Rootspersona_" equivalent lazily — an alias is created
 * only at the moment third-party code actually requests the legacy class, so
 * no legacy symbol exists in the global namespace unless such a call happens.
 */
if ( ! function_exists( 'rootspersona_legacy_class_autoloader' ) ) {
	/**
	 * Map a legacy class name to its Rootspersona_* replacement on demand.
	 *
	 * @param string $class_name Class name PHP failed to find.
	 */
	function rootspersona_legacy_class_autoloader( $class_name ) {
		static $legacy_unprefixed = array(
			'persona_manager'   => 'Rootspersona_Persona_Manager',
			'persona_validator' => 'Rootspersona_Persona_Validator',
		);

		$lower = strtolower( $class_name );
		if ( isset( $legacy_unprefixed[ $lower ] ) ) {
			$replacement = $legacy_unprefixed[ $lower ];
		} elseif ( 0 === strncasecmp( $class_name, 'RP_', 3 ) ) {
			$replacement = 'Rootspersona_' . substr( $class_name, 3 );
		} else {
			return;
		}

		if ( class_exists( $replacement ) && ! class_exists( $class_name, false ) ) {
			class_alias( $replacement, $class_name );
		}
	}
	spl_autoload_register( 'rootspersona_legacy_class_autoloader' );
}

/*
 * One-time migration of legacy option names to uniquely prefixed ones.
 *
 * Earlier versions stored settings under the generic names "persona_plugin" /
 * "persona_version" and the widget under "rp_surname_widget" (plugin review:
 * option names must carry a unique 4+ character prefix). Runs at priority 0
 * on plugins_loaded — before any plugin code reads the options — copies each
 * legacy value to its new name once and deletes the legacy entry.
 */
if ( ! function_exists( 'rootspersona_migrate_legacy_options' ) ) {
	function rootspersona_migrate_legacy_options() {
		if ( false === get_option( 'rootspersona_plugin', false ) ) {
			$legacy = get_option( 'persona_plugin', false );
			if ( false !== $legacy ) {
				add_option( 'rootspersona_plugin', $legacy );
				delete_option( 'persona_plugin' );
			}
		}

		if ( false === get_option( 'rootspersona_version', false ) ) {
			$legacy = get_option( 'persona_version', false );
			if ( false !== $legacy ) {
				add_option( 'rootspersona_version', $legacy );
				delete_option( 'persona_version' );
			}
		}

		// Widget instances: rename the id_base option and fix sidebar widget ids
		// so existing "Surname Widget" placements survive the rename.
		if ( false === get_option( 'widget_rootspersona_surname_widget', false ) ) {
			$legacy = get_option( 'widget_rp_surname_widget', false );
			if ( false !== $legacy ) {
				add_option( 'widget_rootspersona_surname_widget', $legacy );
				delete_option( 'widget_rp_surname_widget' );

				$sidebars = get_option( 'sidebars_widgets', array() );
				$changed  = false;
				if ( is_array( $sidebars ) ) {
					foreach ( $sidebars as $sidebar_id => $widget_ids ) {
						if ( ! is_array( $widget_ids ) ) {
							continue;
						}
						foreach ( $widget_ids as $idx => $widget_id ) {
							if ( is_string( $widget_id ) && 0 === strpos( $widget_id, 'rp_surname_widget-' ) ) {
								$sidebars[ $sidebar_id ][ $idx ] = 'rootspersona_surname_widget-' . substr( $widget_id, strlen( 'rp_surname_widget-' ) );
								$changed = true;
							}
						}
					}
				}
				if ( $changed ) {
					update_option( 'sidebars_widgets', $sidebars );
				}
			}
		}
	}
	add_action( 'plugins_loaded', 'rootspersona_migrate_legacy_options', 0 );
}

/**
 * Redirect legacy RootsPersona Tools URLs before wp-admin/menu.php calls user_can_access_admin_page().
 *
 * Original RootsPersona registered Tools as tools.php?page=rootsPersona (same slug as Settings in some setups).
 * RootsPersona uses options-general.php?page=rootsPersona (Settings) and tools.php?page=rootsPersona_tools (Tools).
 * Old bookmarks and shortcodes still work after redirect.
 */
add_action(
	'plugins_loaded',
	static function () {
		if ( ! is_admin() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin URL routing only.
		$requested_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( '' === $requested_page || 'rootspersona' !== strtolower( $requested_page ) ) {
			return;
		}

		$script_raw = isset( $_SERVER['PHP_SELF'] ) ? sanitize_text_field( wp_unslash( $_SERVER['PHP_SELF'] ) ) : '';
		$script     = wp_basename( $script_raw );
		if ( 'tools.php' !== $script ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admin URL routing only.
		$query = array_map( 'sanitize_text_field', wp_unslash( $_GET ) );
		$query['page'] = 'rootsPersona_tools';
		wp_safe_redirect( add_query_arg( $query, admin_url( 'tools.php' ) ) );
		exit;
	},
	0
);

require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/dao/class-RP-DAO-Factory.php';

if ( wp_using_ext_object_cache() ) {
	add_filter( 'query', array( 'Rootspersona_Query_Executor', 'observe_family_write' ) );
}

require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Batch-Removal.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Names.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Persona-Helper.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-I18n.php';
Rootspersona_I18n::init();
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Date.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Schema.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Search.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Search-Index.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Persona-Installer.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Persona-Site-Mender.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/pages/class-RP-Option-Page-Builder.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/pages/class-RP-Tools-Page-Builder.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/pages/class-RP-Edit-Page-Builder.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/pages/class-RP-Add-Page-Builder.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/pages/class-RP-Include-Page-Builder.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/pages/class-RP-Upload-Page-Builder.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/pages/class-RP-Index-Page-Builder.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/pages/class-RP-Persona-Page-Builder.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/templates/class-RP-Persona-Templates.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Template-Colors.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/pages/class-RP-Evidence-Page-Builder.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Log.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Gedcom-Loader.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Gedcom-Export.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Gedcom-Remap.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Gedcom-Encoding.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Gedcom7.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Gedcom-Zip.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Db-Upgrade.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Media-Import.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Map.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Hub.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Chart.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Chart-Auto.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Persona-Type.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Persona-Migration.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Wizard.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Sound.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Suggest.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Kinship.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Tree-Check.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Book.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Book-Block.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Blocks.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Rest.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Archive.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/photo-questions.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/social-connections.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Today.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Gedcom-Import-Session.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Persona-Factory.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Index-Factory.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Evidence-Factory.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Persona-Validator.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Persona-Manager.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'surname_widget.php';

// Translations for this plugin are loaded automatically by WordPress from language packs.
/**
 * First, make sure class exists
 */
if ( ! class_exists( 'Roots_Persona' ) ) {
    class Roots_Persona {
        /**
         *
         * @var string
         */
        var $persona_version = '5.0.0';

        /**
         *
         * @global wpdb $wpdb
         */
        function __construct() {
            global $wpdb;
            $credentials = new Rootspersona_Credentials();
            $credentials->set_prefix( $wpdb->prefix );
            Rootspersona_Query_Executor::get_connection($credentials);
        }

        /**
         * Allowed HTML for GEDCOM upload form output (wp_kses_post strips input type=file).
         *
         * @return array
         */
        private function get_upload_form_allowed_html() {
            return $this->get_admin_tools_form_allowed_html();
        }

        /**
         * Allowed HTML for RootsPersona admin tools pages (create, include, edit, util, upload).
         * wp_kses_post strips form, select, option, input type=file etc., breaking lists and buttons.
         *
         * @return array
         */
        private function get_admin_tools_form_allowed_html() {
            $allowed = wp_kses_allowed_html( 'post' );
            $allowed['form']   = array( 'enctype' => true, 'action' => true, 'method' => true, 'id' => true, 'class' => true, 'style' => true );
            $allowed['div']    = array( 'id' => true, 'name' => true, 'class' => true, 'style' => true, 'onclick' => true, 'onmouseover' => true, 'onmouseout' => true, 'onmousedown' => true, 'onmouseup' => true, 'aria-live' => true );
            $allowed['input']  = array(
                'type'          => true,
                'name'          => true,
                'id'            => true,
                'value'         => true,
                'size'          => true,
                'min'           => true,
                'max'           => true,
                'class'         => true,
                'style'         => true,
                'onclick'       => true,
                'checked'       => true,
                'required'      => true,
                'accept'        => true,
                'list'          => true,
                'aria-describedby' => true,
                'hidefocus'     => true,
                'data-goto-url' => true,
            );
            $allowed['label']  = array( 'for' => true, 'class' => true );
            $allowed['select'] = array( 'id' => true, 'name' => true, 'style' => true, 'size' => true, 'onchange' => true, 'multiple' => true, 'aria-label' => true );
            $allowed['option'] = array( 'value' => true, 'selected' => true );
            $allowed['table']  = array( 'style' => true, 'class' => true );
            $allowed['tbody']  = array();
            $allowed['thead']  = array();
            $allowed['tr']     = array( 'style' => true, 'class' => true );
            $allowed['td']     = array( 'style' => true, 'class' => true, 'colspan' => true );
            $allowed['th']    = array( 'style' => true, 'class' => true );
            $allowed['script'] = array( 'type' => true );
            $allowed['a']      = array( 'href' => true, 'id' => true, 'name' => true, 'class' => true, 'style' => true, 'data-rp-admin-url' => true, 'onmouseover' => true, 'onmouseout' => true, 'onmousedown' => true, 'onmouseup' => true );
            $allowed['h1']     = array( 'class' => true, 'style' => true );
            $allowed['a']['aria-current'] = true;
            $allowed['button'] = array( 'class' => true, 'type' => true, 'name' => true, 'value' => true );
            $allowed['datalist'] = array( 'id' => true );
            $allowed['fieldset'] = array( 'class' => true );
            $allowed['legend'] = array();
            $allowed['details'] = array( 'class' => true, 'open' => true );
            $allowed['summary'] = array();
            $allowed['strong'] = array( 'class' => true, 'style' => true );
            return $allowed;
        }

        /**
         * Allowed HTML for front-end persona pages. wp_kses_post()'s stock 'post'
         * allowlist strips data-confirm-msg/data-confirm-url, which the "Delete
         * Person" link (Rootspersona_Persona_Page_Builder) and the evidence-not-
         * yet-created link (Rootspersona_Evidence_Panel_Creator) rely on for their
         * .js-rp-confirm click handler in rootsUtilities.js.
         *
         * @return array
         */
        private function get_frontend_persona_allowed_html() {
            $allowed = wp_kses_allowed_html( 'post' );
            if ( ! isset( $allowed['a'] ) || ! is_array( $allowed['a'] ) ) {
                $allowed['a'] = array();
            }
            $allowed['a']['data-confirm-msg'] = true;
            $allowed['a']['data-confirm-url'] = true;
            return $allowed;
        }

        /**
         *
         * @param array $atts
         * @param string $content
         * @param string $callback
         * @return string
         */
        function persona_handler( $atts, $content = null, $callback = null ) {
            //$time_start = microtime( true );
            global $post;
            try {
                $block = '';
                $persona_id = $atts['personid'];
                if( $persona_id == '0' ) unset( $persona_id );

                if ( isset( $persona_id ) ) {
                    $batch_id = isset( $atts['batchid'] ) ? trim( (string) $atts['batchid'] ) : '1';
                    if ( ! preg_match( '/^\d+$/', $batch_id ) ) {
                        if ( preg_match( '/(\d+)/', $batch_id, $m ) ) {
                            $batch_id = $m[1];
                        } else {
                            $batch_id = '1';
                        }
                    }
                    $options = get_option( 'rootspersona_plugin' );
                    // Custom raw page content / shortcode injection was removed for security:
                    // persona pages are always rendered through the structured page builder.
                    $builder = new Rootspersona_Persona_Page_Builder();
                    $options = $builder->get_persona_options( $atts, $callback, $options );
                    // Page templates apply to the full [rootsPersona] page only, not to single-panel shortcodes.
                    $template = 'classic';
                    if ( empty( $callback ) || 'rootspersona' === strtolower( (string) $callback ) ) {
                        $template = Rootspersona_Persona_Templates::resolve( $atts, $options );
                    }
                    $factory = new Rootspersona_Persona_Factory();
                    $part    = Rootspersona_Persona_Templates::resolve_part( $atts );
                    if ( 'kinship' === $part ) {
                        // Only the relationship calculator, placed where the page layout wants it.
                        $persona = $factory->get_with_options( $persona_id, $batch_id, $options );
                        return Rootspersona_Kinship::html( $persona, $options, Rootspersona_Persona_Helper::get_page_id() );
                    }
                    if ( 'suggest' === $part ) {
                        // Only the "Suggest a correction" form, placed where the page layout wants it.
                        $persona = $factory->get_with_options( $persona_id, $batch_id, $options );
                        return Rootspersona_Suggest::html( $persona, $options, Rootspersona_Persona_Helper::get_page_id() );
                    }
                    $this->insert_persona_styles( 'classic' === $template );
                    $this->register_core_scripts();
                    wp_enqueue_script( 'thickbox' );
                    wp_enqueue_script( 'rootsUtilities' );
                    // Edit links once per page: with the last part, or with the whole page.
                    $edit_links = in_array( $part, array( 'all', 'family', 'rest' ), true );
                    if ( 'classic' === $template ) {
                        if ( ! is_admin() && ! is_feed() && is_singular() && empty( $options['hide_descendancy'] ) && get_permalink( get_queried_object_id() ) ) {
                            $options['rp_branch'] = Rootspersona_Descendancy_Panel_Creator::requested_branch();
                        }
                        $persona = $factory->get_with_options( $persona_id, $batch_id, $options );
                        $block   = $builder->build( $persona, $options, Rootspersona_Persona_Helper::get_page_id(), $part );
                    } else {
                        $persona = $factory->get_with_options( $persona_id, $batch_id, Rootspersona_Persona_Templates::loading_options( $options ) );
                        $block   = Rootspersona_Persona_Templates::render( $template, $persona, $options, $part )
                            . ( $edit_links ? Rootspersona_Persona_Page_Builder::create_end_of_page( $persona->id, $persona->batch_id, Rootspersona_Persona_Helper::get_page_id(), $options ) : '' );
                    }
                } else {
                    $msg = __('Invalid person id.', 'rootspersona');
                    $block = Rootspersona_Persona_Helper::return_default_empty( $msg, plugin_dir_url( __FILE__ ) );
                }

                //$time = microtime( true ) - $time_start;
                //echo "\nDone in $time seconds using "
                //    . memory_get_peak_usage( true ) / 1024 / 1024 . 'MB.';
                // The suggestion form is built escaped and stays outside the persona HTML filter (it has form fields).
                $suggest = ( isset( $persona ) && isset( $edit_links ) && $edit_links )
                    ? Rootspersona_Kinship::html( $persona, $options, Rootspersona_Persona_Helper::get_page_id() ) . Rootspersona_Suggest::html( $persona, $options, Rootspersona_Persona_Helper::get_page_id() )
                    : '';
                return wp_kses( $block, $this->get_frontend_persona_allowed_html() ) . $suggest;
            } catch ( Exception $e ) {
                $msg = $e->getMessage();
                return '<span style="color:red;margin-top:20px;display:inline-block;">' . esc_html( $msg ) . '</span>';
            }
        }

        /**
         *
         * @return string
         */
        function index_page_handler( $atts, $content = null, $callback = null ) {
            try {
                //$time_start = microtime( true );
                $batch_id = isset( $atts['batchid'] )? $atts['batchid'] : '1';
                $builder = new Rootspersona_Index_Page_Builder();
                $options = get_option( 'rootspersona_plugin' );
                $options = $builder->get_options( $options, $atts );

                $this->enqueue_index_assets( 'scrollable' === $options['style'] );
                $factory = new Rootspersona_Index_Factory();
                $index = $factory->get_with_options( $batch_id, $options );
                $cnt = null;
                if( 'paginated' == $options['style']) {
                    $cnt = $factory->get_cnt( $batch_id, $options );
                }

                $block = "<div id = 'personaIndex'>"
                . $builder->build( $index, $cnt, $options )
                . '</div>';

                //$time = microtime( true ) - $time_start;
                //echo "\nDone in $time seconds using "
                //    . memory_get_peak_usage( true ) / 1024 / 1024 . 'MB.';
                return $this->filter_index_html( $block );
            } catch ( Exception $e ) {
                $msg = $e->getMessage();
                return '<span style="color:red;margin-top:20px;display:inline-block;">' . esc_html( $msg ) . '</span>';
            }
        }

        /**
         *
         * @param array $atts
         * @param string $content
         * @param string $callback
         * @return string
         */
        function evidence_page_handler( $atts, $content = null, $callback = null ) {
            try {
                $block = null;
                //$time_start = microtime( true );
                $batch_id = isset( $atts['batchid'] )?$atts['batchid']:'1';
                $builder = new Rootspersona_Evidence_Page_Builder();
                $options = get_option( 'rootspersona_plugin' );
                $options = $builder->get_options( $options, $atts );

                $block = '';
                $factory = new Rootspersona_Evidence_Factory();

                if ( isset( $atts['sourceid'] ) ) {
                    $evidence = $factory->get_with_options( $atts['sourceid'], $batch_id, $options );

                    $block .= "<div id = 'rp_evidence'>"
                        . $builder->build( $evidence, $options )
                        . '</div>';
                } else {
                    $this->enqueue_index_assets( 'scrollable' === $options['style'] );
                    $cnt = null;
                    if( 'paginated' == $options['style']) {
                        $cnt = $factory->get_cnt( $batch_id, $options );
                    }
                    $sources = $factory->get_index_with_options( $batch_id, $options );

                    $block .= "<div id = 'personaIndex'>"
                        . $builder->build_index( $sources, $cnt, $options )
                        . '</div>';
                }

                //$time = microtime( true ) - $time_start;
                //echo "\nDone in $time seconds using "
                //    . memory_get_peak_usage( true ) / 1024 / 1024 . 'MB.';
                return $this->filter_index_html( $block );
            } catch ( Exception $e ) {
                $msg = $e->getMessage();
                return '<span style="color:red;margin-top:20px;display:inline-block;">' . esc_html( $msg ) . '</span>';
            }
        }

        /**
         *
         * @global wpdb $wpdb
         * @return string
         */
        function edit_persona_page_handler() {
            try {
                // Security: Check if user has appropriate permissions
                if ( ! current_user_can( 'manage_options' ) ) {
                    wp_die( esc_html__( 'You do not have permission to perform this action.', 'rootspersona' ) );
                }
                
                $action   = admin_url( '/tools.php?page=rootsPersona_tools&rootspage=edit' );
                $batch_id = isset( $atts['batchid'] ) ? $atts['batchid'] : '1';
                $options = get_option( 'rootspersona_plugin' );
                $isSOR   = ( $options['is_system_of_record'] == '1' ? true : false );

                if ( ! isset( $_POST['submitPersonForm'] ) ) {
                    // Security: the "edit" action drives state-changing work — update_page()
                    // and building the editable persona form from GET parameters (personId,
                    // batchId, srcPage, famc, fams, child, spouse). Every link that reaches it
                    // is signed with wp_nonce_url( ..., 'rootspersona_edit_persona_nonce' ), so
                    // verify that nonce here before touching any of those parameters. The
                    // "delete" action verifies its own nonce in its branch below.
                    $requested_action = isset( $_GET['action'] )
                        ? sanitize_text_field( wp_unslash( $_GET['action'] ) )
                        : '';

                    // Any request carrying edit parameters drives the editable form and — for
                    // the "edit" action — the state-changing update_page(); require the signed
                    // nonce for all of them. The "delete" action verifies its own nonce below.
                    $edit_input_keys = array( 'personId', 'batchId', 'srcPage', 'famc', 'fams', 'child', 'spouse', 'sseq' );
                    $has_edit_input  = ( 'edit' === $requested_action );
                    foreach ( $edit_input_keys as $edit_key ) {
                        if ( isset( $_GET[ $edit_key ] ) ) {
                            $has_edit_input = true;
                            break;
                        }
                    }
                    if ( $has_edit_input && 'delete' !== $requested_action ) {
                        $edit_nonce = isset( $_GET['_wpnonce'] )
                            ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) )
                            : '';
                        if ( empty( $edit_nonce ) || ! wp_verify_nonce( $edit_nonce, 'rootspersona_edit_persona_nonce' ) ) {
                            wp_die( esc_html__( 'Security check failed. Please refresh and try again.', 'rootspersona' ) );
                        }
                    }

                    // Read-only GET parameters – sanitize and unslash.
                    $persona_id = isset( $_GET['personId'] )
                        ? sanitize_text_field( wp_unslash( $_GET['personId'] ) )
                        : '';
                    $batch_id = isset( $_GET['batchId'] )
                        ? sanitize_text_field( wp_unslash( $_GET['batchId'] ) )
                        : '1';

                    if ( ! empty( $persona_id ) ) {
                        $edit_action = isset( $_GET['action'] )
                            ? sanitize_text_field( wp_unslash( $_GET['action'] ) )
                            : '';
                        $src_page = isset( $_GET['srcPage'] )
                            ? sanitize_text_field( wp_unslash( $_GET['srcPage'] ) )
                            : '';

                        if ( $edit_action == 'edit' ) {
                            // Ensure database linkage between person and its WP page when editing from frontend button.
                            if ( $src_page !== '' ) {
                                Rootspersona_Dao_Factory::get_rp_indi_dao()->update_page( $persona_id, $batch_id, $src_page );
                            }
                            $options['src_page'] = $src_page;
                            $options['editor_person_id'] = $persona_id;
                            $options['editor_batch'] = $batch_id;
                            $builder = new Rootspersona_Edit_Page_Builder();
                            $options = $builder->get_persona_options( $options );

                            $factory = new Rootspersona_Persona_Factory();
                            $persona = $factory->get_for_edit( $persona_id, $batch_id, $options );
                            return $builder->build( $persona, $action, $options );
                        } elseif ( $edit_action === 'delete' ) {
                            // Security: Verify nonce for delete action
                            $nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
                            if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'rootspersona_delete_persona_nonce' ) ) {
                                wp_die( esc_html__( 'Security check failed. Please refresh and try again.', 'rootspersona' ) );
                            }
                            wp_delete_post( (int) $src_page );
                            return Rootspersona_Persona_Helper::redirect_to_page( (int) $src_page );
                        }
                    } else {
                        if ( $isSOR === true ) {
                            $builder = new Rootspersona_Edit_Page_Builder();
                            $options = $builder->get_persona_options( $options );
                            $persona = new Rootspersona_Persona();
                            $famc   = isset( $_GET['famc'] )
                                ? sanitize_text_field( wp_unslash( $_GET['famc'] ) )
                                : '';
                            $fams   = isset( $_GET['fams'] )
                                ? sanitize_text_field( wp_unslash( $_GET['fams'] ) )
                                : '';
                            $child  = isset( $_GET['child'] )
                                ? sanitize_text_field( wp_unslash( $_GET['child'] ) )
                                : '';
                            $sseq   = isset( $_GET['sseq'] )
                                ? sanitize_text_field( wp_unslash( $_GET['sseq'] ) )
                                : '';
                            $spouse = isset( $_GET['spouse'] )
                                ? sanitize_text_field( wp_unslash( $_GET['spouse'] ) )
                                : '';

                            if ( $famc !== '' ) {
                                $persona->famc = $famc;
                            } elseif ( $fams !== '' ) {
                                $persona->fams = $fams;
                                $persona->spouse = $spouse;
                                $persona->sseq = ( $sseq === '1' ) ? '2' : '1';
                            } elseif ( $child !== '' ) {
                                //add person as parent of child, no family record exists
                                $persona->fams = -1;
                                $persona->child = $child;
                                $persona->sseq = ( $sseq === '1' ) ? '2' : '1';
                            }
                            return $builder->build( $persona, $action, $options );
                        }
                        /* translators: %s: missing personId. */
                        return Rootspersona_I18n::sprintf( esc_html__( 'Missing personId: %s', 'rootspersona' ), esc_html( $persona_id ) );
                    }
                }
            } catch ( Exception $e ) {
                $msg = $e->getMessage();
                return '<span style="color:red;margin-top:20px;display:inline-block;">' . esc_html( $msg ) . '</span>';
            }
            return "";
        }

        function rootspersona_action_callback() {
            global $wpdb;
            try {
                // Security: Check if user has appropriate permissions
                if ( ! current_user_can( 'manage_options' ) ) {
                    wp_send_json_error( [
                        'error' => __( 'You do not have permission to perform this action.', 'rootspersona' ),
                    ] );
                }
                
                // The plugin JS (rootsUtilities.js) always sends the nonce as a
                // top-level _wpnonce field, so no payload parsing is needed here.
                $nonce = '';
                if ( isset( $_POST['_wpnonce'] ) ) {
                    $nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) );
                } elseif ( isset( $_GET['_wpnonce'] ) ) {
                    $nonce = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) );
                }

                if ( empty( $nonce ) || false === wp_verify_nonce( $nonce, 'rootspersona_action_nonce' ) ) {
                    wp_send_json_error( [
                        'error' => __( 'Security check failed. Please refresh and try again.', 'rootspersona' ),
                    ] );
                }
                
                $options = get_option( 'rootspersona_plugin' );
                $options['home_url'] = home_url();
                $options['admin_url'] = admin_url();
                if ( isset( $_GET['refresh'] ) ) {
                    $batch_id = isset( $_GET['batch_id'] )
                        ? sanitize_text_field( wp_unslash( $_GET['batch_id'] ) )
                        : '1';
                    $persons = Rootspersona_Dao_Factory::get_rp_persona_dao()->get_persons_no_page( $batch_id );
                    if ( is_array( $persons ) ) {
                        foreach ( $persons as $p_idx => $p_row ) {
                            if ( ! is_array( $p_row ) ) {
                                continue;
                            }
                            if ( isset( $p_row['id'] ) ) {
                                $persons[ $p_idx ]['id'] = sanitize_text_field( (string) $p_row['id'] );
                            }
                            if ( isset( $p_row['surname'] ) ) {
                                $persons[ $p_idx ]['surname'] = sanitize_text_field( (string) $p_row['surname'] );
                            }
                            if ( isset( $p_row['given'] ) ) {
                                $persons[ $p_idx ]['given'] = sanitize_text_field( (string) $p_row['given'] );
                            }
                            $persons[ $p_idx ]['value'] = Rootspersona_Add_Page_Builder::option_value( $persons[ $p_idx ] );
                            $persons[ $p_idx ]['label'] = Rootspersona_Add_Page_Builder::option_label( $persons[ $p_idx ] );
                        }
                    }
                    wp_send_json_success( $persons );
                } else if (isset( $_POST['form_action'] ) ) {
                    $mgr = new Rootspersona_Persona_Manager();
                    $form_action = sanitize_key( wp_unslash( $_POST['form_action'] ) );
                    if ( 'editorrelatives' === $form_action ) {
                        $lookup = isset( $_POST['datastr'] ) && is_array( $_POST['datastr'] ) ? wp_unslash( $_POST['datastr'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Fields are sanitized individually below.
                        $response = Rootspersona_Dao_Factory::get_rp_persona_dao()->editor_relatives(
                            sanitize_text_field( $lookup['term'] ?? '' ), absint( $lookup['batch_id'] ?? 1 ),
                            sanitize_key( $lookup['role'] ?? '' ), sanitize_text_field( $lookup['person'] ?? '' )
                        );
                    } else if ( 'getfamilies' === $form_action || 'getspouses' === $form_action ) {
                        $term = isset( $_POST['datastr']['term'] ) ? sanitize_text_field( wp_unslash( $_POST['datastr']['term'] ) ) : '';
                        $options['batch_id'] = isset( $_POST['datastr']['batch_id'] ) ? absint( $_POST['datastr']['batch_id'] ) : 1;
                        $response = ( 'getfamilies' === $form_action )
                            ? $mgr->process_getfamilies( $term, $options )
                            : $mgr->process_getspouses( $term, $options );
                    } else if ( 'reviewgedcomimport' === strtolower( $form_action ) ) {
                        $token = sanitize_key( wp_unslash( $_POST['token'] ?? '' ) );
                        $response = ( new Rootspersona_Gedcom_Import_Session() )->review( $token, absint( $_POST['offset'] ?? 0 ), ! empty( $_POST['approve'] ) );
                    } else if ( 'importgedcomchunk' === strtolower( $form_action ) ) {
                        $token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
                        $response = $mgr->process_import_gedcom_chunk( $token );
                    } else if ( 'cancelgedcomimport' === strtolower( $form_action ) ) {
                        $token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
                        $response = $mgr->process_cancel_gedcom_import( $token );
                    }/* else if ( $_POST['form_action'] == 'getFamily' ) {
                        $response =  $mgr->process_getfamily( $this->credentials, $_POST['datastr'], $options );
                        $response = $response->to_array();
                    }*/ else {
                        $form = array();
                        if ( isset( $_POST['datastr_json'] ) && ! empty( $_POST['datastr_json'] ) ) {
                            // JSON payload is decoded into an array; individual fields are validated/sanitized later in process_form().
                            $datastr_json = wp_unslash( $_POST['datastr_json'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                            $decoded = json_decode( $datastr_json, true );
                            if ( is_array( $decoded ) ) {
                                $form = $decoded;
                            }
                        }
                        if ( empty( $form ) ) {
                            // Raw form query string is parsed into $form; individual fields are validated/sanitized in process_form().
                            $datastr = isset( $_POST['datastr'] ) ? wp_unslash( $_POST['datastr'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                            if ( is_array( $datastr ) ) {
                                $form = $datastr;
                            } else {
                                parse_str( $datastr, $form );
                            }
                        }
                        if ( 'updatepersona' === $form_action ) {
                            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction boundaries for one atomic editor save across multiple genealogy tables.
                            $wpdb->query( 'START TRANSACTION' );
                            try {
                                $response = $mgr->process_form( $form, $options );
                                if ( isset( $response['error'] ) ) {
                                    $wpdb->query( 'ROLLBACK' );
                                } else {
                                    $wpdb->query( 'COMMIT' );
                                }
                            } catch ( Throwable $failure ) {
                                $wpdb->query( 'ROLLBACK' );
                                throw $failure;
                            }
                            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                        }
                    }

                    if ( isset( $response ) ) {
                        wp_send_json( $response );
					} else {
						wp_send_json_error(
							array(
								'error' => __( 'Unknown or unsupported action. Nothing was saved.', 'rootspersona' ),
							)
						);
                    }
                }

            } catch ( Exception $e ) {
                $msg = $e->getMessage();
                wp_send_json_error(
                    [
                        'error' => $msg,
                    ]
                );
            }
        }

        /**
         * Create persona pages for "ID|Surname, Given" values from the Add Uploaded Persons list.
         *
         * @param string[] $persons  Sanitized option values.
         * @param string   $batch_id Batch.
         * @param array    $options  Plugin options.
         * @return array { lines: string[] (escaped HTML), created: int, errors: int }
         */
        function create_persona_pages( $persons, $batch_id, $options, $deadline = null ) {
            $migration = get_option( Rootspersona_Persona_Migration::JOURNAL );
            if ( $migration && 'complete' !== $migration['state'] ) {
                return array(
                    'processed' => count( $persons ),
                    'created' => 0,
                    'errors' => count( $persons ),
                    'lines' => array( esc_html__( 'Finish or roll back the profile migration before creating more profiles.', 'rootspersona' ) ),
                );
            }
            $dao = Rootspersona_Dao_Factory::get_rp_indi_dao();
            $result = array(
                'processed' => 0,
                'lines'   => array(),
                'created' => 0,
                'errors'  => 0,
            );
            foreach ( $persons as $person_raw ) {
                // Always attempt one person, even on a slow host.
                if ( $deadline && $result['processed'] && microtime( true ) >= $deadline ) {
                    break;
                }
                $result['processed']++;
                $parts = explode( '|', $person_raw, 2 );
                $p     = $parts[0];
                // A gateway may have lost the response to a completed request.
                $linked = $dao->get_page_id( $p, $batch_id );
                if ( $linked && get_post_status( $linked ) && 'trash' !== get_post_status( $linked ) ) {
                    continue;
                }
                $name  = isset( $parts[1] ) ? $parts[1] : '';
                if ( '' === trim( $name ) ) {
                    $name = trim( preg_replace( '/\s+/u', ' ', (string) Rootspersona_Dao_Factory::get_rp_persona_dao()->get_fullname( $p, $batch_id ) ) );
                }
                $page_id = Rootspersona_Persona_Helper::add_page( $p, $name, $options, $batch_id, null, null );
                if ( $page_id != false ) {
                    Rootspersona_Dao_Factory::get_rp_indi_dao()->update_page( $p, $batch_id, $page_id );
                    $result['created']++;
                    $result['lines'][] =
                        /* translators: %s: page ID created by RootsPersona. */
                        Rootspersona_I18n::sprintf( __( 'Page %s created for', 'rootspersona' ), esc_html( $page_id ) )
                        . ' ' . esc_html( $p ) . ': ' . esc_html( $name );
                } else {
                    $result['errors']++;
                    $result['lines'][] = esc_html__( 'Error creating page for', 'rootspersona' ) . ' ' . esc_html( $p );
                }
                // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
                if ( ! $deadline && function_exists( 'set_time_limit' ) ) {
                    set_time_limit( 60 );
                }
            }
            if ( $result['created'] > 0 ) {
                delete_transient( Rootspersona_Persona_Helper::GUEST_PRIVATE_PAGES );
                // Photos uploaded before these pages existed.
                if ( ! $deadline ) {
                    Rootspersona_Media_Import::apply_all( (int) $batch_id );
                }
            }
            return $result;
        }

        /**
         * AJAX: create pages for one chunk of the Add Uploaded Persons selection.
         * The browser sends the selection in small chunks, so neither PHP's max_input_vars
         * (1000 on most hosts) nor the request time limit is hit on big trees.
         */
        function add_pages_ajax() {
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( array( 'message' => __( 'You do not have permission to perform this action.', 'rootspersona' ) ), 403 );
            }
            check_ajax_referer( 'rootspersona_add_page_nonce', '_wpnonce' );

            $persons = array();
            if ( isset( $_POST['persons'] ) && is_array( $_POST['persons'] ) ) {
                $raw_persons = wp_unslash( $_POST['persons'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
                $persons     = array_map( 'sanitize_text_field', $raw_persons );
            }
            $batch_id = isset( $_POST['batch_id'] ) ? sanitize_text_field( wp_unslash( $_POST['batch_id'] ) ) : '1';
            if ( empty( $persons ) ) {
                wp_send_json_error( array( 'message' => __( 'No people selected.', 'rootspersona' ) ) );
            }

            $mode = isset( $_POST['rp_mode'] ) ? sanitize_key( wp_unslash( $_POST['rp_mode'] ) ) : '';
            $locked = Rootspersona_Db_Upgrade::take_unicode_lock();
            if ( false === $locked ) {
                wp_send_json_error( array( 'message' => __( 'Waiting for the active database operation.', 'rootspersona' ) ), 503 );
            }
            try {
                if ( 'finish' === $mode ) {
                    Rootspersona_Media_Import::apply_all( (int) $batch_id );
                    Rootspersona_Chart::relink( (int) $batch_id );
                    $result = array( 'finished' => true );
                } else {
                    // Older clients expect the entire selection in a single response.
                    $deadline = 'step' === $mode ? microtime( true ) + 7 : null;
                    $result = $this->create_persona_pages( $persons, $batch_id, get_option( 'rootspersona_plugin' ), $deadline );
                    if ( ! $deadline ) {
                        Rootspersona_Chart::relink( (int) $batch_id );
                    }
                }
            } finally {
                if ( $locked ) {
                    Rootspersona_Db_Upgrade::release_unicode_lock();
                }
            }
            wp_send_json_success( $result );
        }

        /**
         *
         * @global wpdb $wpdb
         * @return string
         */
        function add_page_handler() {
            try {
                // Security: Check if user has appropriate permissions
                if ( ! current_user_can( 'manage_options' ) ) {
                    wp_die( esc_html__( 'You do not have permission to perform this action.', 'rootspersona' ) );
                }
                
                $action  = admin_url( '/tools.php?page=rootsPersona_tools&rootspage=create' );
                $msg     = '';
                $options = get_option( 'rootspersona_plugin' );
                if ( isset( $_POST['submitAddPageForm'] ) ) {
                    // Security: Verify nonce for form submission
                    $nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
                    if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'rootspersona_add_page_nonce' ) ) {
                        wp_die( esc_html__( 'Security check failed. Please refresh and try again.', 'rootspersona' ) );
                    }
                    
                    $persons = array();
                    if ( isset( $_POST['persons'] ) && is_array( $_POST['persons'] ) ) {
                        // Raw POST array is unslashed then each value is sanitized below.
                        $raw_persons = wp_unslash( $_POST['persons'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                        $persons     = array_map( 'sanitize_text_field', $raw_persons );
                    }
                    $batch_id = isset( $_POST['batch_id'] )
                        ? sanitize_text_field( wp_unslash( $_POST['batch_id'] ) )
                        : '1';

                    if ( empty( $persons ) || count( $persons ) === 0 ) {
                        $msg = __( 'No people selected.', 'rootspersona' );
                    } else {
                        $result = $this->create_persona_pages( $persons, $batch_id, $options );
                        $msg    = implode( '<br/>', $result['lines'] );
                    }
                }

                $batch_ids = Rootspersona_Dao_Factory::get_rp_persona_dao()->get_batch_ids();

                // Keep the selected tree first without dropping another one from the selector.
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tree selector.
                $requested_batch = $batch_id ?? absint( $_GET['batch_id'] ?? 0 );
                if ( $requested_batch ) {
                    array_unshift( $batch_ids, $requested_batch );
                    $batch_ids = array_values( array_unique( $batch_ids ) );
                } elseif ( ! $batch_ids ) {
                    $batch_ids = array( 1 );
                }

                $gedcom_upload_notice = '';
                // After successful GEDCOM upload we redirect here with rootspersona_gedcom_uploaded=1 (English notice, not via gettext).
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only success flag.
                if ( isset( $_GET['rootspersona_gedcom_uploaded'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['rootspersona_gedcom_uploaded'] ) ) ) {
                    // New dates may change who counts as living.
                    delete_transient( Rootspersona_Persona_Helper::GUEST_PRIVATE_PAGES );
                    $sync_url             = admin_url( 'tools.php?page=rootsPersona_tools&rootspage=util&utilityAction=syncPersonaDbToPages&batch_id=' . rawurlencode( (string) ( $batch_ids[0] ?? '1' ) ) );
                    $gedcom_upload_notice = '<div style="padding:12px 14px;margin:0 0 16px;border:1px solid #46b450;background:#ecf7ed;color:#1e1e1e;text-align:left;font-weight:normal;">'
                        . esc_html__( 'GEDCOM uploaded: new or changed records were merged into the database for this batch.', 'rootspersona' )
                        . ' '
                        . esc_html__( 'The list below only adds WordPress pages for people who do not have one yet; it may be empty if everyone already has a page.', 'rootspersona' )
                        . ' '
                        . esc_html__( 'To refresh page titles from the updated database, use', 'rootspersona' )
                        . ' <a href="' . esc_url( $sync_url ) . '">' . esc_html__( 'Sync page titles from database', 'rootspersona' ) . '</a>'
                        . ' (' . esc_html__( 'Tools menu', 'rootspersona' ) . ').';
                    $photos_left = Rootspersona_Media_Import::pending( (int) ( $batch_ids[0] ?? 1 ) );
                    if ( $photos_left > 0 ) {
                        $gedcom_upload_notice .= '<br/><strong>' . esc_html( sprintf(
                            /* translators: %d: number of photos */
                            _n( 'The tree refers to %d photo on your computer.', 'The tree refers to %d photos on your computer.', $photos_left, 'rootspersona' ),
                            $photos_left
                        ) ) . '</strong> ' . esc_html__( 'After creating the pages,', 'rootspersona' )
                            . ' <a href="' . esc_url( admin_url( 'tools.php?page=rootsPersona_tools&rootspage=photos&batch_id=' . rawurlencode( (string) ( $batch_ids[0] ?? '1' ) ) ) ) . '">' . esc_html__( 'upload the photo folder', 'rootspersona' ) . '</a>.';
                    }
                    // What the renumbering check did (Rootspersona_Gedcom_Remap).
                    $report_key = 'rootspersona_import_report_' . sanitize_key( (string) ( $batch_ids[0] ?? '1' ) );
                    $report     = get_transient( $report_key );
                    if ( is_array( $report ) && $report ) {
                        $gedcom_upload_notice .= '<ul style="margin:8px 0 0 18px;list-style:disc;">';
                        foreach ( $report as $line ) {
                            $gedcom_upload_notice .= '<li>' . esc_html( $line ) . '</li>';
                        }
                        $gedcom_upload_notice .= '</ul>';
                        delete_transient( $report_key );
                    }
                    $gedcom_upload_notice .= '</div>';
                }

                // Restore rootspersona_indi.wp_page_id if page exists but DB link was lost (e.g. after editor/repair).
                Rootspersona_Persona_Helper::relink_orphaned_indi_without_db_page( $batch_ids[0], $options );

                $builder = new Rootspersona_Add_Page_Builder();
                $persons = Rootspersona_Dao_Factory::get_rp_persona_dao()
                        ->get_persons_no_page( $batch_ids[0] );
                $retStr = $gedcom_upload_notice . $builder->build( $action, $persons, $options, $batch_ids, $msg );

                return $retStr;
            } catch ( Exception $e ) {
                $msg = $e->getMessage();
                return '<span style="color:red;margin-top:20px;display:inline-block;">' . esc_html( $msg ) . '</span>';
            }
        }

        /**
         *
         * @global wpdb $wpdb
         * @return string
         */
        function include_page_handler() {
            try {
                // Security: Check if user has appropriate permissions
                if ( ! current_user_can( 'manage_options' ) ) {
                    wp_die( esc_html__( 'You do not have permission to perform this action.', 'rootspersona' ) );
                }
                
                $action   = admin_url( '/tools.php?page=rootsPersona_tools&rootspage=include' );
                $msg      = '';
                $options  = get_option( 'rootspersona_plugin' );
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only preview; submissions below verify their nonce.
                $batch_id = isset( $_GET['batch_id'] ) ? absint( $_GET['batch_id'] ) : 1;

                if ( isset( $_POST['submitIncludePageForm'] ) ) {
                    // Security: Verify nonce for form submission
                    $nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
                    if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'rootspersona_include_page_nonce' ) ) {
                        wp_die( esc_html__( 'Security check failed. Please refresh and try again.', 'rootspersona' ) );
                    }

                    // Now that nonce is verified, safely read the submitted batch ID.
                    if ( isset( $_POST['batch_id'] ) ) {
                        $batch_id = sanitize_text_field( wp_unslash( $_POST['batch_id'] ) );
                    }
                    
                    $persons = array();
                    if ( isset( $_POST['persons'] ) && is_array( $_POST['persons'] ) ) {
                        // Raw POST array is unslashed then each value is sanitized below.
                        $raw_persons = wp_unslash( $_POST['persons'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                        $persons     = array_map( 'sanitize_text_field', $raw_persons );
                    }

                    if ( empty( $persons ) || count( $persons ) === 0 ) {
                        $msg = __( 'No people selected.', 'rootspersona' );
                    } else {

                        foreach ( $persons as $id ) {
                            Rootspersona_Dao_Factory::get_rp_persona_dao()
                                ->update_persona_privacy( $id, $batch_id, '', '' );
                        }
                    }
                }


                $persons = Rootspersona_Dao_Factory::get_rp_persona_dao()
                                ->get_excluded( $batch_id );
                $builder = new Rootspersona_Include_Page_Builder();
                return $builder->build( $persons, $options, $action, $msg, $batch_id );
            } catch ( Exception $e ) {
                $msg = $e->getMessage();
                return '<span style="color:red;margin-top:20px;display:inline-block;">' . esc_html( $msg ) . '</span>';
            }
        }

        /**
         *
         * @return string
         */
        function utility_page_handler() {
            try {
                if ( ! current_user_can( 'manage_options' ) ) {
                    wp_die( esc_html__( 'You do not have permission to perform this action.', 'rootspersona' ) );
                }

                if ( isset( $_GET['utilityAction'] ) ) {
                    $nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
                    if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'rootspersona_utility_action' ) ) {
                        wp_die( esc_html__( 'Security check failed. Please refresh the Tools page and try again.', 'rootspersona' ) );
                    }

                    $options  = get_option( 'rootspersona_plugin' );
                    $action   = sanitize_text_field( wp_unslash( $_GET['utilityAction'] ) );
                    $batch_id = isset( $_GET['batch_id'] )
                        ? sanitize_text_field( wp_unslash( $_GET['batch_id'] ) )
                        : '1';
                    // Every branch below eventually binds $batch_id as a numeric SQL
                    // parameter (Rootspersona_Sql_Query::set_number()), which throws
                    // if it isn't numeric. A garbage/missing value here (e.g. a stale
                    // or malformed link) must fall back to batch 1 rather than
                    // surfacing a raw "Non-numeric value provided" exception.
                    if ( ! preg_match( '/^\d+$/', $batch_id ) ) {
                        $batch_id = preg_match( '/(\d+)/', $batch_id, $m ) ? $m[1] : '1';
                    }

                    $mender = new Rootspersona_Persona_Site_Mender();
                    if ( $action === 'validatePages' ) {
                        return $mender->validate_pages( $options, false, $batch_id );
                    } elseif ( $action === 'repairPages' ) {
                        return $mender->validate_pages( $options, true, $batch_id );
                    } elseif ( $action === 'syncPersonaDbToPages' ) {
                        return wp_kses( (string) $mender->sync_persona_titles_from_database( $options, $batch_id ), $this->get_admin_tools_form_allowed_html() );
                    }/* else if ( $action == 'validateEvidencePages' ) {
                        return $mender->validate_evidence_pages( $options, false, $batch_id );
                    } else if ( $action == 'repairEvidencePages' ) {
                        return $mender->validate_evidence_pages( $options, true, $batch_id );
                    }*/ elseif ( in_array( $action, array( 'delete', 'deldata' ), true ) ) {
                        return Rootspersona_Batch_Removal::screen();
                    } elseif ( $action === 'evidence' ) {
                        return $mender->add_evidence_pages( $options, $batch_id );
                    } else {
                        /* translators: %s: unsupported action name. */
                        return Rootspersona_I18n::sprintf( esc_html__( 'Action %s not supported.', 'rootspersona' ), esc_html( $action ) ) . '<br/>';
                    }
                }
                return esc_html__( 'For internal use only', 'rootspersona' ) . '<br/>';
            } catch ( Exception $e ) {
                $msg = $e->getMessage();
                return '<span style="color:red;margin-top:20px;display:inline-block;">' . esc_html( $msg ) . '</span>';
            }
        }

        /**
         *
         * @return string
         */
        function upload_gedcom_handler( ) {
            try {
                if ( ! current_user_can( 'upload_files' ) ) {
                    wp_die( esc_html__( 'You do not have permission to upload files.', 'rootspersona' ) );
                }

                // Opportunistic housekeeping: remove any GEDCOM temp files left behind by abandoned chunked imports.
                Rootspersona_Gedcom_Import_Session::cleanup_stale();

                $action = admin_url('/tools.php?page=rootsPersona_tools&rootspage=upload');
                // phpcs:ignore WordPress.Security.NonceVerification -- only keeps the setup wizard's mark on the form address.
                if ( ! empty( $_REQUEST['wizard'] ) || ! empty( $_POST['rp_wizard'] ) ) {
                    $action = add_query_arg( 'wizard', '1', $action );
                }
                $msg = '';
                $retStr = '';
                $batch_id='1';
                $import_token = '';
                $step_seconds = Rootspersona_Gedcom_Import_Session::DEFAULT_STEP_SECONDS;

                if ( isset( $_POST['submitUploadGedcomForm'] ) ) {
                    // Security: Verify nonce for form submission.
                    $nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
                    if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'rootspersona_upload_gedcom_nonce' ) ) {
                        wp_die( esc_html__( 'Security check failed. Please refresh and try again.', 'rootspersona' ) );
                    }

                    if ( isset( $_POST['step_seconds'] ) ) {
                        $step_seconds = absint( wp_unslash( $_POST['step_seconds'] ) );
                    }

                    // Validate uploaded file structure before accessing $_FILES indexes.
                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                    if ( ! isset( $_FILES['gedcomFile'], $_FILES['gedcomFile']['error'], $_FILES['gedcomFile']['tmp_name'] ) ) {
                        $msg = __( 'Error Uploading File.', 'rootspersona' );
                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotValidated
                    } elseif ( UPLOAD_ERR_OK !== (int) $_FILES['gedcomFile']['error'] ) {
                        $msg = __( 'Error Uploading File.', 'rootspersona' );
                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                    } elseif ( ! is_uploaded_file( $_FILES['gedcomFile']['tmp_name'] ) ) {
                        $msg = __( 'Empty File.', 'rootspersona' );
                    } else {
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                        $batch_id = isset( $_POST['batch_id'] )
                            ? sanitize_text_field( wp_unslash( $_POST['batch_id'] ) )
                            : '1';
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                        $fileName = isset( $_FILES['gedcomFile']['tmp_name'] ) ? $_FILES['gedcomFile']['tmp_name'] : '';
                        $session  = new Rootspersona_Gedcom_Import_Session();
                        // Moves the upload into persistent temp storage and starts the chunked-import
                        // transient; the actual parsing happens later, one time-boxed AJAX chunk at a time.
                        try {
                            $import_token = $session->start( $fileName, $batch_id, $step_seconds, ! empty( $_POST['rp_force_numbers'] ), isset( $_POST['rp_upload_mode'] ) ? sanitize_key( wp_unslash( $_POST['rp_upload_mode'] ) ) : 'update', true );
                        } catch ( Rootspersona_Gedcom_Mismatch $e ) {
                            $msg = $e->getMessage();
                        } catch ( Throwable $e ) {
                            Rootspersona_Log::error( 'Preparing GEDCOM upload failed: ' . Rootspersona_Log::describe_exception( $e ) );
                            $msg = $e->getMessage();
                        }
                    }
                }

                $options = get_option( 'rootspersona_plugin' );

                if ( empty( $msg ) && '' !== $import_token ) {
                    wp_enqueue_script( 'rootspersona-gedcom-import' );
                    wp_localize_script( 'rootspersona-gedcom-import', 'rpReview', array(
                        'title' => __( 'Review before importing', 'rootspersona' ),
                        'scope' => __( 'Compared: names, sex, birth dates and parents. Other GEDCOM fields can also change.', 'rootspersona' ),
                        'headers' => array( __( 'Person', 'rootspersona' ), __( 'Field', 'rootspersona' ), __( 'On this site', 'rootspersona' ), __( 'In the file', 'rootspersona' ) ),
                        'summary' => __( 'Tree / mode / differences / families to remove', 'rootspersona' ),
                        'more' => __( 'Show more differences', 'rootspersona' ),
                        'approve' => __( 'Confirm and import this file', 'rootspersona' ),
                        'back' => admin_url( 'tools.php?page=rootsPersona_tools&rootspage=upload' ),
                    ) );
                    wp_add_inline_script(
                        'rootspersona-gedcom-import',
                        'var rootspersonaGedcomImportToken = ' . wp_json_encode( $import_token ) . ';',
                        'before'
                    );
                    $builder = new Rootspersona_Upload_Page_Builder();
                    $retStr  = $builder->build_progress( $import_token, $step_seconds );
                } else {
                    $batch_ids = Rootspersona_Dao_Factory::get_rp_persona_dao()
                                ->get_batch_ids( );

                    $builder = new Rootspersona_Upload_Page_Builder();
                    $retStr = $builder->build( $action, $options, $batch_ids, $msg );
                }
                return $retStr;
            } catch ( Exception $e ) {
                $msg = $e->getMessage();
                return '<span style="color:red;margin-top:20px;display:inline-block;">' . esc_html( $msg ) . '</span>';
            }
        }

        /**
         *
         * @param string $content
         * @return string
         */
        function check_permissions( $content = '' ) {
            $perms = get_post_meta( Rootspersona_Persona_Helper::get_page_id(), 'permissions', true );
            if ( !empty( $perms ) && $perms == 'true' && !is_user_logged_in() ) {
                $content = '<br/>'
                    . esc_html__( 'Content reserved for registered members.', 'rootspersona' )
                    .'<br/>'
                    . "<br/><div class='personBanner'><br/></div>";
                return wp_kses_post( $content );
            }
            return $content;
        }

        /**
         * Normalize page titles for persona pages (remove comma between surname and given name).
         *
         * Example: "Луговая (Вересова) Светлова, Анна Львовна"
         * becomes   "Луговая (Вересова) Светлова Анна Львовна".
         *
         * @param string $title
         * @param int    $post_id
         * @return string
         */
        function filter_persona_title( $title, $post_id = 0 ) {
            if ( is_admin() ) {
                return esc_html( $title );
            }

            $post = get_post( $post_id );
            if ( ! $post ) {
                return esc_html( $title );
            }

            // Apply only to persona pages that contain the main shortcode.
            if ( strpos( $post->post_content, '[rootsPersona' ) === false ) {
                return esc_html( $title );
            }

            // Living/private people: the panels say "Private", so must the title.
            if ( Rootspersona_Persona_Helper::is_persona_post_restricted( $post ) ) {
                return esc_html__( 'Private', 'rootspersona' );
            }

            // If there is a single comma between surname block and given names, replace it with a space.
            if ( 'legacy' === Rootspersona_Names::option( 'title_order', 'legacy' ) && strpos( $title, ',' ) !== false ) {
                // Replace first comma with a space, trim extra spaces.
                $parts = explode( ',', $title, 2 );
                $title = trim( $parts[0] ) . ' ' . trim( $parts[1] );
            }

            return esc_html( $title );
        }

        /**
         * Document <title> (single_post_title does not run the_title).
         *
         * @param string  $title
         * @param WP_Post $post
         * @return string
         */
        function filter_persona_document_title( $title, $post = null ) {
            if ( is_admin() || ! $post || strpos( $post->post_content, '[rootsPersona' ) === false ) {
                return $title;
            }
            if ( Rootspersona_Persona_Helper::is_persona_post_restricted( $post ) ) {
                return __( 'Private', 'rootspersona' );
            }
            // Same "Surname Given" form as the visible title.
            if ( 'legacy' === Rootspersona_Names::option( 'title_order', 'legacy' ) && strpos( $title, ',' ) !== false ) {
                $parts = explode( ',', $title, 2 );
                $title = trim( $parts[0] ) . ' ' . trim( $parts[1] );
            }
            return $title;
        }

        /**
         * Keep search engines away from pages of living/private people.
         *
         * @param array $robots
         * @return array
         */
        function filter_persona_robots( $robots ) {
            if ( is_singular() && Rootspersona_Persona_Helper::is_persona_post_restricted( get_queried_object_id() ) ) {
                $robots['noindex']  = true;
                $robots['nofollow'] = true;
            }
            return $robots;
        }

        /**
         * SEO plugins (Yoast, Rank Math) build titles from the raw post title, bypassing
         * the_title. Swap the raw "Surname, Given" inside their title for the same text
         * the page shows: "Surname Given", or "Private" for restricted people.
         *
         * @param string $title
         * @return string
         */
        function filter_persona_seo_title( $title ) {
            if ( ! is_string( $title ) || ! is_singular() ) {
                return $title;
            }
            $post = get_queried_object();
            if ( ! $post instanceof WP_Post || strpos( $post->post_content, '[rootsPersona' ) === false || $post->post_title === '' ) {
                return $title;
            }
            return str_replace( $post->post_title, $this->filter_persona_document_title( $post->post_title, $post ), $title );
        }

        /**
         * Yoast prints its own robots meta (string form).
         *
         * @param string $robots
         * @return string
         */
        function filter_persona_seo_robots( $robots ) {
            if ( is_singular() && Rootspersona_Persona_Helper::is_persona_post_restricted( get_queried_object_id() ) ) {
                return 'noindex, nofollow';
            }
            return $robots;
        }

        /**
         * Rank Math prints its own robots meta (array form).
         *
         * @param array $robots
         * @return array
         */
        function filter_persona_rank_math_robots( $robots ) {
            if ( is_singular() && Rootspersona_Persona_Helper::is_persona_post_restricted( get_queried_object_id() ) ) {
                $robots['index']  = 'noindex';
                $robots['follow'] = 'nofollow';
            }
            return $robots;
        }

        /**
         * Visitors who may not see a person are sent to the page chosen in
         * Options → "Page for private people" (if any), instead of an empty persona page.
         */
        function redirect_private_persona() {
            if ( ! is_singular() ) {
                return;
            }
            $options = get_option( 'rootspersona_plugin' );
            $target  = isset( $options['private_page'] ) ? (int) $options['private_page'] : 0;
            $current = get_queried_object_id();
            if ( Rootspersona_Persona_Helper::is_persona_post_restricted( $current ) ) {
                nocache_headers();
                // 302: the person becomes visible later (e.g. after a death date is recorded).
                $url = $target > 0 && $target !== $current && 'publish' === get_post_status( $target ) && ! Rootspersona_Persona_Helper::is_persona_post_restricted( $target )
                    ? get_permalink( $target ) : add_query_arg( 'rootspersona_private', '1', home_url( '/' ) );
                wp_safe_redirect( $url, 302 );
                exit;
            }
        }

        /**
         * Keep living/private people out of the WordPress core XML sitemap:
         * the sitemap is public and would otherwise list their names (in the URLs).
         *
         * @param array  $args
         * @param string $post_type
         * @return array
         */
        function exclude_private_from_core_sitemap( $args, $post_type ) {
            $options = get_option( 'rootspersona_plugin' );
            $type    = empty( $options['post_page'] ) ? 'page' : 'post';
            if ( $post_type === $type || Rootspersona_Persona_Type::TYPE === $post_type ) {
                $ids = Rootspersona_Persona_Helper::get_guest_private_page_ids();
                if ( $ids ) {
                    // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Exclude private pages or the directory landing page before WordPress computes pagination.
                    $args['post__not_in'] = array_merge( isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array(), $ids );
                }
            }
            return $args;
        }

        /**
         * Same for the Yoast SEO sitemap.
         *
         * @param int[] $ids
         * @return int[]
         */
        function exclude_private_from_yoast_sitemap( $ids ) {
            return array_merge( is_array( $ids ) ? $ids : array(), Rootspersona_Persona_Helper::get_guest_private_page_ids() );
        }

        /**
         * Privacy settings changed: recompute the list of private pages on next use.
         */
        function flush_private_pages_cache() {
            delete_transient( Rootspersona_Persona_Helper::GUEST_PRIVATE_PAGES );
        }

        /**
         * Hide persona and evidence pages (children of the parent page) from automatic
         * page lists: block themes' Page List / navigation fallback, wp_list_pages(),
         * the Pages widget. Otherwise every page of the site lists thousands of people,
         * living ones included. Menus built by hand are not affected.
         *
         * @param array $query_args WP_Query args built by get_pages().
         * @return array
         */
        function exclude_persona_pages_query( $query_args, $parsed_args = array() ) {
            $parent = $this->get_persona_parent_page_id();
            if ( $parent && ! is_admin() && ! $this->is_persona_pages_request( $parsed_args, $parent ) ) {
                $query_args['post_parent__not_in'] = array_merge(
                    isset( $query_args['post_parent__not_in'] ) ? (array) $query_args['post_parent__not_in'] : array(),
                    array( $parent )
                );
                // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Exclude private pages or the directory landing page before WordPress computes pagination.
                $query_args['post__not_in'] = array_merge(
                    isset( $query_args['post__not_in'] ) ? (array) $query_args['post__not_in'] : array(),
                    array( $parent )
                );
            }
            return $query_args;
        }

        /**
         * Same as above for get_pages() results (WordPress before 6.3 has no query filter).
         *
         * @param WP_Post[] $pages
         * @return WP_Post[]
         */
        function exclude_persona_pages( $pages, $parsed_args = array() ) {
            $parent = $this->get_persona_parent_page_id();
            if ( ! $parent || is_admin() || ! is_array( $pages ) || $this->is_persona_pages_request( $parsed_args, $parent ) ) {
                return $pages;
            }
            return array_values(
                array_filter(
                    $pages,
                    function ( $page ) use ( $parent ) {
                        return (int) $page->ID !== $parent && (int) $page->post_parent !== $parent;
                    }
                )
            );
        }

        /**
         * A caller that explicitly asks for the persona branch gets it unfiltered.
         *
         * @param array $parsed_args get_pages() arguments.
         * @param int   $parent      Persona parent page.
         * @return bool
         */
        function is_persona_pages_request( $parsed_args, $parent ) {
            foreach ( array( 'child_of', 'parent' ) as $key ) {
                if ( isset( $parsed_args[ $key ] ) && (int) $parsed_args[ $key ] === $parent ) {
                    return true;
                }
            }
            return false;
        }

        /**
         * @return int Parent page of persona pages, 0 when not set.
         */
        function get_persona_parent_page_id() {
            $options = get_option( 'rootspersona_plugin' );
            return isset( $options['parent_page'] ) ? (int) $options['parent_page'] : 0;
        }

        /**
         *
         */
        function insert_persona_styles( $classic = true ) {
            wp_enqueue_style( 'thickbox' );
            if ( $classic ) {
                wp_enqueue_style( 'rootsPersona-1', plugins_url( 'css/familyGroup.css', __FILE__ ), array(), '1.0', 'screen' );
                wp_enqueue_style( 'rootsPersona-2', plugins_url( 'css/ancestors.css', __FILE__ ), array(), '1.0', 'screen' );
            }
            wp_enqueue_style( 'rootsPersona-3', plugins_url( 'css/person.css', __FILE__ ), array(), $this->persona_version, 'screen' );
            Rootspersona_Template_Colors::enqueue_palette();
            wp_enqueue_style(
                'rootspersona-templates',
                plugins_url( 'css/persona-templates.css', __FILE__ ),
                array(),
                $this->persona_version
            );
        }

        private function enqueue_index_assets( $scrollable = false ) {
            wp_enqueue_style( 'rootsPersona-4', plugins_url( 'css/indexTable.css', __FILE__ ), array(), '1.0', 'screen' );
            if ( $scrollable ) {
                $this->register_core_scripts();
                wp_enqueue_script( 'rootsUtilities' );
            }
        }

        /** Keep the controls produced by the index builders in the filtered public HTML. */
        private function filter_index_html( $html ) {
            $allowed = wp_kses_allowed_html( 'post' );
            $allowed['select'] = array( 'id' => true, 'name' => true, 'class' => true, 'size' => true, 'data-site-url' => true );
            $allowed['option'] = array( 'value' => true );
            $allowed['input'] = array( 'type' => true, 'class' => true, 'data-column' => true, 'placeholder' => true );
            return wp_kses( $html, $allowed );
        }

        /**
         *
         */
        function insert_admin_scripts() {
            $this->enqueue_index_assets();
            wp_enqueue_style( 'jquery-ui-autocomplete-style', plugins_url( 'css/jquery.ui.autocomplete.css', __FILE__ ), array(), $this->persona_version );
            wp_enqueue_script('media-upload');
            wp_enqueue_script('thickbox');
            wp_enqueue_script('jquery');
            wp_enqueue_script('jquery-ui-core');
            wp_enqueue_script('jquery-ui-widget');
            wp_enqueue_script('jquery-ui-mouse');
            wp_enqueue_script('jquery-ui-accordion');
            wp_enqueue_script('jquery-ui-button');
            wp_enqueue_script('jquery-ui-autocomplete');
            wp_enqueue_script('jquery-ui-position');
            wp_enqueue_script('jquery-ui-datepicker');
            wp_enqueue_script('jquery-ui-dialog');
            wp_enqueue_script('jquery-ui-draggable');
            wp_enqueue_script('jquery-ui-droppable');
            wp_enqueue_script('jquery-effects-core');
            wp_enqueue_script('jquery-effects-blind'); 
            wp_enqueue_script('jquery-effects-bounce'); 
            wp_enqueue_script('jquery-effects-clip'); 
            wp_enqueue_script('jquery-effects-drop'); 
            wp_enqueue_script('jquery-effects-explode'); 
            wp_enqueue_script('jquery-effects-fade'); 
            wp_enqueue_script('jquery-effects-fold'); 
            wp_enqueue_script('jquery-effects-highlight'); 
            wp_enqueue_script('jquery-effects-pulsate'); 
            wp_enqueue_script('jquery-effects-scale'); 
            wp_enqueue_script('jquery-effects-shake'); 
            wp_enqueue_script('jquery-effects-slide'); 
            wp_enqueue_script('jquery-effects-transfer'); 
            wp_enqueue_script('jquery-ui-menu'); 
            wp_enqueue_script('jquery-ui-progressbar'); 
            wp_enqueue_script('jquery-ui-resizable'); 
            wp_enqueue_script('jquery-ui-selectable'); 
            wp_enqueue_script('jquery-ui-slider'); 
            wp_enqueue_script('jquery-ui-sortable'); 
            wp_enqueue_script('jquery-ui-spinner'); 
            wp_enqueue_script('jquery-ui-tabs'); 
            wp_enqueue_script('jquery-ui-tooltip');

            $this->register_core_scripts();
            wp_enqueue_script( 'rootsUtilities' );
            // Add persons: Ctrl/Shift multi-select must account for list scroll (see js file).
            Rootspersona_Wizard::register_queue();
            wp_register_script(
                'rp-persons-add-multiselect',
                plugins_url( 'js/rp-persons-add-multiselect.js', __FILE__ ),
                array( 'rp-page-queue' ),
                (string) filemtime( __DIR__ . '/js/rp-persons-add-multiselect.js' ),
                true
            );
            wp_localize_script(
                'rp-persons-add-multiselect',
                'rootspersonaAddPages',
                array(
                    'ajaxurl' => admin_url( 'admin-ajax.php' ),
                    'i18n'    => array(
                        /* translators: 1: pages processed so far, 2: people selected. */
                        'progress' => __( 'Creating pages: %1$s of %2$s…', 'rootspersona' ),
                        /* translators: 1: pages created, 2: errors. */
                        'finished' => __( 'Done. Pages created: %1$s, errors: %2$s.', 'rootspersona' ),
                        /* translators: 1: pages created, 2: people selected. */
                        'stopped'  => __( 'Stopped after %1$s of %2$s pages.', 'rootspersona' ),
                        'failed'   => __( 'The server did not answer. Check the import log.', 'rootspersona' ),
                    ),
                )
            );
            wp_enqueue_script( 'rp-persons-add-multiselect' );
            // Registered here so it's available on the Tools page; only enqueued by
            // upload_gedcom_handler() once a chunked GEDCOM import has actually started.
            wp_register_script(
                'rootspersona-media-import',
                plugins_url( 'js/rootspersona-media-import.js', __FILE__ ),
                array(),
                $this->persona_version,
                true
            );
            wp_register_script(
                'rootspersona-gedcom-import',
                plugins_url( 'js/rootspersona-gedcom-import.js', __FILE__ ),
                array( 'jquery', 'rootsUtilities' ),
                $this->persona_version,
                true
            );
        }

        /**
         * Scripts shared by the admin screens and the public persona pages.
         */
        function register_core_scripts() {
            if ( wp_script_is( 'rootsUtilities', 'registered' ) ) {
                return;
            }
            wp_register_script(
                'rootsUtilities',
                plugins_url( 'js/rootsUtilities.js', __FILE__ ),
                array( 'jquery' ),
                (string) filemtime( ROOTSPERSONA_PLUGIN_DIR . 'js/rootsUtilities.js' ),
                true
            );
            // WordPress 6.3+ resolves the strategy against the dependencies of each page.
            if ( ! is_admin() ) {
                wp_script_add_data( 'rootsUtilities', 'strategy', 'defer' );
            }
			wp_localize_script(
				'rootsUtilities',
				'rootspersonaPersonaAjax',
				array(
					'ajaxurl'       => admin_url( 'admin-ajax.php' ),
					'nonce'         => wp_create_nonce( 'rootspersona_action_nonce' ),
					'utilityNonce'  => wp_create_nonce( 'rootspersona_utility_action' ),
					'lookupError'   => __( '✗ Network error.', 'rootspersona' ),
				)
			);
            wp_register_script(
                'rootspersona-inline',
                false,
                array(),
                $this->persona_version,
                true
            );
        }

        /**
         * @throws Exception
         *
         */
        function persona_activate() {
            global $wpdb;
            try {
                $options = get_option( 'rootspersona_plugin' );
                $installer = new Rootspersona_Persona_Installer();

                if ( function_exists( 'is_multisite' ) && is_multisite() ) {
                    // check if it is a network activation - if so, run the activation function for each blog id.
                    if ( isset( $_GET['networkwide'] ) && ( $_GET['networkwide'] == 1 ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                        $old_blog = $wpdb->blogid;
                        // Get all blog ids for network activation; runs rarely, table name comes from $wpdb core property.
                        $blogids = $wpdb->get_col( "SELECT blog_id FROM {$wpdb->blogs}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                        foreach ( $blogids as $blog_id ) {
                            switch_to_blog( $blog_id );
                            $installer->persona_install(
                                ROOTSPERSONA_PLUGIN_DIR,
                                $this->persona_version,
                                $options, $wpdb->prefix
                                );
                        }
                        switch_to_blog($old_blog);
                        return;
                    }
                }
                $installer->persona_install(
                        ROOTSPERSONA_PLUGIN_DIR,
                        $this->persona_version,
                        $options, $wpdb->prefix
                    );
                if ( Rootspersona_Persona_Type::enabled() ) {
                    delete_option( 'rewrite_rules' );
                }
                // A new site: the setup wizard opens once.
                Rootspersona_Wizard::on_activate();
            } catch ( Exception $e ) {
                throw $e;
            }
            // Verify that the plugin tables exist (use $wpdb directly; drivers may not be mysqli).
            $table_name = $wpdb->prefix . 'rootspersona_fam';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- activation-time verification query
            $count = (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COUNT(1) FROM information_schema.tables WHERE table_schema=%s AND table_name=%s',
                    DB_NAME,
                    $table_name
                )
            );
            if ( $count !== 1 ) {
                throw new Exception( 'RootsPersona tables not created.' );
            }
        }

        function persona_upgrade() {
            global $wpdb;
            try {
                $options = get_option( 'rootspersona_plugin' );
                if ( ! isset( $options ) || ! isset ( $options['version'] ) ) {
                    $options = array();
                    $options['version'] = get_option( 'rootspersona_version' );
                }
                if ( $this->persona_version != $options['version'] ) {
                    $installer = new Rootspersona_Persona_Installer();
                    $installer->persona_upgrade(
                            ROOTSPERSONA_PLUGIN_DIR,
                            $this->persona_version,
                            $options,
                            $wpdb->prefix
                            );
                }
                return '';

            } catch ( Exception $e ) {
                $msg = $e->getMessage();
                return '<span style="color:red;margin-top:20px;display:inline-block;">' . esc_html( $msg ) . '</span>';
            }
        }

        /**
         *
         */
        function persona_deactivate() {
            if ( Rootspersona_Persona_Type::enabled() ) {
                delete_option( 'rewrite_rules' );
            }
            wp_clear_scheduled_hook( 'rootspersona_today_mail' );
            //$installer = new PersonaInstaller();
            //$installer->rootsPersonaUninstall();
        }

        /**
         *
         * @return string
         */
        function _toString() {
            return __CLASS__;
        }

        /**
         *
         */
        function persona_menus() {
            add_action( 'admin_enqueue_scripts', static function ( $screen ) {
                if ( in_array( $screen, array( 'settings_page_rootsPersona', 'tools_page_rootsPersona_tools', 'tools_page_rootspersona-book', 'tools_page_rootspersona-setup' ), true ) ) {
                    wp_enqueue_style( 'rootspersona-admin-workspace', plugins_url( 'css/admin-workspace.css', __FILE__ ), array( 'dashicons' ), (string) filemtime( __DIR__ . '/css/admin-workspace.css' ) );
                }
            } );
            $hook = add_options_page(
                        'RootsPersona Options',
                        'RootsPersona',
                        'manage_options',
                        'rootsPersona',
                        array( $this, 'build_roots_options_page' )
                        );
            $self = $this;
            add_action(
                'admin_enqueue_scripts',
                function ( $hook_suffix ) use ( $self, $hook ) {
                    if ( $hook_suffix === $hook ) {
                        $self->insert_persona_styles();
                        $self->insert_admin_scripts();
                        $self->insert_settings_scripts();
                    }
                }
            );

            $hook = add_submenu_page(
                                'tools.php',
                                __( 'RootsPersona tools', 'rootspersona' ),
                                'RootsPersona',
                                'manage_options',
                                'rootsPersona_tools',
                                array( $this, 'build_roots_tools_page' )
                                );
            add_action(
                'admin_enqueue_scripts',
                function ( $hook_suffix ) use ( $self, $hook ) {
                    if ( $hook_suffix === $hook ) {
                        $self->insert_persona_styles();
                        $self->insert_admin_scripts();
                        if ( isset( $_GET['rootspage'] ) && 'edit' === $_GET['rootspage'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Asset selection only.
                            Rootspersona_Edit_Page_Builder::enqueue();
                        }
                    }
                }
            );
            
            // Use standard WordPress capability checks (`manage_options`) for admin pages.
        }

        /**
         * Colour pickers, template colour sets with live preview and Media Library pickers
         * on the settings page.
         */
        function insert_settings_scripts() {
            wp_enqueue_style( 'wp-color-picker' );
            wp_enqueue_media();
            wp_enqueue_script(
                'rootspersona-settings',
                plugins_url( 'js/rootspersona-settings.js', __FILE__ ),
                array( 'jquery', 'wp-color-picker' ),
                $this->persona_version,
                true
            );
            wp_localize_script(
                'rootspersona-settings',
                'rootspersonaSettings',
                array(
                    'presets'     => Rootspersona_Template_Colors::presets_for_js(),
                    'chooseImage' => __( 'Choose image', 'rootspersona' ),
                    'useImage'    => __( 'Use this image', 'rootspersona' ),
                )
            );
            wp_add_inline_style(
                'wp-color-picker',
                '.rp-colors-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(14rem,1fr));gap:.8rem 1.2rem}'
                . '.rp-colors-grid.is-disabled{opacity:.45;pointer-events:none}'
                . '.rp-colors-preview{max-width:22rem;padding:.9rem;gap:.6rem;border:1px dashed #c3c4c7;background:var(--rp-surface,#f6f1e8)}'
                . '.rp-colors-preview__caption{margin:0;font-size:12px;color:#646970}'
                . '.rp-colors-row{display:flex;flex-wrap:wrap;gap:1.2rem;align-items:flex-start}.rp-colors-row .rp-colors-grid{flex:1 1 28rem}.rp-colors-row .rp-colors-preview{flex:0 1 20rem}'
                . '.rp-settings__head{display:flex;flex-wrap:wrap;align-items:center;gap:.6rem 1.2rem;margin:1em 0}.rp-settings__head img{max-width:100%;height:auto}'
                . '.rp-settings__version{font-size:14px;color:#50575e}.rp-settings__donate{margin-left:auto;color:#50575e}'
                . '.rp-settings.has-tabs .rp-tab-panel__title{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(1px,1px,1px,1px)}'
                . '.rp-tab-panel[hidden]{display:none}.rp-settings fieldset label{line-height:2}'
            );
        }

        /**
         * @return string
         */
        function build_roots_options_page() {
            try {
                $options = get_option( 'rootspersona_plugin', array() );
                if ( ! is_array( $options ) ) {
                    $options = array();
                }
                $options['home_url']  = home_url();
                $options['plugin_url'] = defined( 'ROOTSPERSONA_PLUGIN_URL' ) ? ROOTSPERSONA_PLUGIN_URL : plugins_url( '/', ROOTSPERSONA_PLUGIN_FILE );
                $builder = new Rootspersona_Option_Page_Builder();

                $builder->build( $options );
                return '';
            } catch ( Exception $e ) {
                $msg = $e->getMessage();
                return '<span style="color:red;margin-top:20px;display:inline-block;">' . esc_html( $msg ) . '</span>';
            }
        }

        /**
         *
         * @return string
         */
        function build_roots_tools_page() {
            try {
                if ( isset( $_GET['rootspage'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                    // Tools page selector - internal admin navigation, nonce not required.
                    $page = isset( $_GET['rootspage'] ) ? sanitize_text_field( wp_unslash( $_GET['rootspage'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                    echo '<div class="wrap rp-admin rp-subpage">' . wp_kses_post( Rootspersona_Tools_Page_Builder::navigation( 'tools' ) );
                    $form_allowed = $this->get_admin_tools_form_allowed_html();
                    if ( $page === 'upload' ) {
                        echo wp_kses( (string) $this->upload_gedcom_handler(), $form_allowed );
                    } elseif ( $page === 'create' ) {
                        echo wp_kses( (string) $this->add_page_handler(), $form_allowed );
                    } elseif ( $page === 'include' ) {
                        echo wp_kses( (string) $this->include_page_handler(), $form_allowed );
                    } elseif ( $page === 'edit' ) {
                        echo wp_kses( (string) $this->edit_persona_page_handler(), Rootspersona_Edit_Page_Builder::allowed_html() );
                    } elseif ( $page === 'util' ) {
                        echo wp_kses( (string) $this->utility_page_handler(), $form_allowed );
                    } elseif ( $page === 'photos' ) {
                        echo Rootspersona_Media_Import::render_page(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while built.
                    } elseif ( $page === 'export' ) {
                        echo Rootspersona_Gedcom_Export::render_page(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while built.
                    } elseif ( $page === 'migrate-personas' ) {
                        Rootspersona_Persona_Migration::render();
                    } elseif ( $page === 'checktree' ) {
                        Rootspersona_Tree_Check::render();
                    } elseif ( $page === 'chartdraw' ) {
                        echo Rootspersona_Chart::render_draw_page(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while built.
                    } elseif ( $page === 'chart' ) {
                        echo Rootspersona_Chart::render_page(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while built.
                    }
                    echo '</div>';
                } else {
                    $batch_ids = null;
                    try {
                        $batch_ids = Rootspersona_Dao_Factory::get_rp_persona_dao()->get_batch_ids();
                    } catch ( Exception $e ) {
                        // If tables don't exist (e.g. plugin never activated), create them on first Tools page load.
                        if ( strpos( $e->getMessage(), "doesn't exist" ) !== false ) {
                            global $wpdb;
                            require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Table-Creator.php';
                            $creator = new Rootspersona_Table_Creator();
                            $creator->update_tables( ROOTSPERSONA_PLUGIN_DIR . 'sql/create_tables.sql', $wpdb->prefix );
                            $batch_ids = Rootspersona_Dao_Factory::get_rp_persona_dao()->get_batch_ids();
                        } else {
                            throw $e;
                        }
                    }
                    if ( $batch_ids === null || ! is_array( $batch_ids ) ) {
                        $batch_ids = array( 1 );
                    }
                    $options   = get_option( 'rootspersona_plugin' );
                    $options['home_url'] = home_url();

                    $builder = new Rootspersona_Tools_Page_Builder();
                    echo wp_kses( $builder->build( $options, $batch_ids ), $this->get_admin_tools_form_allowed_html() );
                    if ( ! is_multisite() && ( 'page' === Rootspersona_Persona_Type::storage( $options ) || get_option( Rootspersona_Persona_Migration::JOURNAL ) ) ) {
                        echo '<p><a class="button" href="' . esc_url( admin_url( 'tools.php?page=rootsPersona_tools&rootspage=migrate-personas' ) ) . '">' . esc_html__( 'Migrate person profiles', 'rootspersona' ) . '</a></p>';
                    }
                }
            } catch ( Exception $e ) {
                $msg = $e->getMessage();
                echo '<span style="color:red;margin-top:20px;display:inline-block;">' . esc_html( $msg ) . '</span>';
            }
        }

        /**
         *
         */
        function persona_options_init() {
            register_setting( 'rootspersona_plugin', 'rootspersona_plugin', array( $this, 'persona_options_validate' ) );
			register_setting(
				'rootspersona_plugin',
				ROOTS_PERSONA_UNINSTALL_MODE_OPTION,
				array( $this, 'persona_uninstall_mode_validate' )
			);
        }

		/**
		 * @param mixed $value Submitted value.
		 * @return string
		 */
		function persona_uninstall_mode_validate( $value ) {
			$value = is_string( $value ) ? $value : '';
			return in_array( $value, array( 'keep', 'remove_all' ), true ) ? $value : 'keep';
		}

        /**
         * Sanitize a stored colour option as a hex colour for safe DB storage.
         *
         * Uses WordPress' sanitize_hex_color(). A leading '#' is added when missing
         * so values entered as "ccc" / "CCCCCC" still validate; anything that is not
         * a valid 3- or 6-digit hex colour is discarded (returned as empty string).
         *
         * @param mixed  $value    Submitted colour value.
         * @param string $fallback Previously stored value used when nothing is submitted.
         * @return string
         */
        private function sanitize_color_option( $value, $fallback = '' ) {
            if ( ! isset( $value ) ) {
                return is_string( $fallback ) ? $fallback : '';
            }
            $value = trim( (string) $value );
            if ( '' === $value ) {
                return '';
            }
            if ( '#' !== $value[0] ) {
                $value = '#' . $value;
            }
            if ( function_exists( 'sanitize_hex_color' ) ) {
                $clean = sanitize_hex_color( $value );
                return ( null === $clean ) ? '' : $clean;
            }
            // Fallback when sanitize_hex_color() is unavailable (front-end context).
            return preg_match( '/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $value ) ? $value : '';
        }

        /**
         * A yes/no option as 1 or 0. The settings form sends "true"/"false"; the plugin
         * itself saves the stored options back (plugin upgrade) with 1/0 — both count.
         * A key the input does not carry keeps its previous value: only reading "true"
         * used to switch stored flags off on every upgrade (system of record, editors).
         *
         * @param array  $i    Submitted options.
         * @param array  $prev Stored options.
         * @param string $key
         * @return int
         */
        private function flag_option( $i, $prev, $key ) {
            $on = array( 1, '1', true, 'true', 'on' );
            if ( array_key_exists( $key, $i ) ) {
                return in_array( $i[ $key ], $on, true ) ? 1 : 0;
            }
            return ( isset( $prev[ $key ] ) && in_array( $prev[ $key ], $on, true ) ) ? 1 : 0;
        }

        /**
         * Sanitize and validate input. Accepts an array, return a sanitized array.
         *
         * @param array $input
         * @return array $options
         */
        function persona_options_validate( $input ) {
            $prev = get_option( 'rootspersona_plugin', array() );
            if ( ! is_array( $prev ) ) {
                $prev = array();
            }
            $i = ( is_array( $input ) ) ? $input : array();

            $options                        = $prev;
            $options['version']             = trim( esc_attr( $this->persona_version ) );
            $options['parent_page']         = isset( $i['parent_page'] ) ? intval( $i['parent_page'] ) : ( isset( $prev['parent_page'] ) ? intval( $prev['parent_page'] ) : 0 );
            $options['per_page']            = isset( $i['per_page'] ) ? intval( $i['per_page'] ) : ( isset( $prev['per_page'] ) ? intval( $prev['per_page'] ) : 25 );
            $options['is_system_of_record'] = $this->flag_option( $i, $prev, 'is_system_of_record' );
            $options['official_translations_only'] = $this->flag_option( $i, $prev, 'official_translations_only' );
            // Colours: store as validated hex colours (sanitize_hex_color), never via esc_attr (an output-escaping function).
            $options['index_even_color']    = $this->sanitize_color_option( isset( $i['index_even_color'] ) ? $i['index_even_color'] : null, isset( $prev['index_even_color'] ) ? $prev['index_even_color'] : '' );
            $options['index_odd_color']     = $this->sanitize_color_option( isset( $i['index_odd_color'] ) ? $i['index_odd_color'] : null, isset( $prev['index_odd_color'] ) ? $prev['index_odd_color'] : '' );
            $options['index_hdr_color']     = $this->sanitize_color_option( isset( $i['index_hdr_color'] ) ? $i['index_hdr_color'] : null, isset( $prev['index_hdr_color'] ) ? $prev['index_hdr_color'] : '' );
            $options['banner_bcolor']       = $this->sanitize_color_option( isset( $i['banner_bcolor'] ) ? $i['banner_bcolor'] : null, isset( $prev['banner_bcolor'] ) ? $prev['banner_bcolor'] : '' );
            $options['banner_fcolor']       = $this->sanitize_color_option( isset( $i['banner_fcolor'] ) ? $i['banner_fcolor'] : null, isset( $prev['banner_fcolor'] ) ? $prev['banner_fcolor'] : '' );
            // Image URLs: store with esc_url_raw() (the save-time URL sanitizer), never esc_attr.
            $options['banner_image']        = isset( $i['banner_image'] ) ? esc_url_raw( trim( wp_unslash( $i['banner_image'] ) ) ) : ( isset( $prev['banner_image'] ) ? $prev['banner_image'] : '' );
            $options['group_bcolor']        = $this->sanitize_color_option( isset( $i['group_bcolor'] ) ? $i['group_bcolor'] : null, isset( $prev['group_bcolor'] ) ? $prev['group_bcolor'] : '' );
            $options['group_fcolor']        = $this->sanitize_color_option( isset( $i['group_fcolor'] ) ? $i['group_fcolor'] : null, isset( $prev['group_fcolor'] ) ? $prev['group_fcolor'] : '' );
            $options['group_image']         = isset( $i['group_image'] ) ? esc_url_raw( trim( wp_unslash( $i['group_image'] ) ) ) : ( isset( $prev['group_image'] ) ? $prev['group_image'] : '' );
            $options['pframe_color']        = $this->sanitize_color_option( isset( $i['pframe_color'] ) ? $i['pframe_color'] : null, isset( $prev['pframe_color'] ) ? $prev['pframe_color'] : '' );
            $options = array_merge( $options, Rootspersona_Template_Colors::sanitize( $i, $prev ) );
            $options['persona_template']    = Rootspersona_Persona_Templates::sanitize(
                isset( $i['persona_template'] ) ? wp_unslash( $i['persona_template'] ) : ( isset( $prev['persona_template'] ) ? $prev['persona_template'] : Rootspersona_Persona_Templates::DEFAULT_SLUG )
            );
            $options['header_style']        = isset( $i['header_style'] ) ? ( (int) $i['header_style'] === 2 ? 2 : 1 ) : ( isset( $prev['header_style'] ) ? (int) $prev['header_style'] : 1 );
            $options['hide_header']         = isset( $i['hide_header'] ) ? ( (int) $i['hide_header'] === 1 ? 1 : 0 ) : ( isset( $prev['hide_header'] ) ? (int) $prev['hide_header'] : 0 );
            $options['hide_facts']          = isset( $i['hide_facts'] ) ? ( (int) $i['hide_facts'] === 1 ? 1 : 0 ) : ( isset( $prev['hide_facts'] ) ? (int) $prev['hide_facts'] : 0 );
            $options['hide_bio']            = isset( $i['hide_bio'] ) ? ( (int) $i['hide_bio'] === 1 ? 1 : 0 ) : ( isset( $prev['hide_bio'] ) ? (int) $prev['hide_bio'] : 0 );
            $options['hide_ancestors']      = isset( $i['hide_ancestors'] ) ? ( (int) $i['hide_ancestors'] === 1 ? 1 : 0 ) : ( isset( $prev['hide_ancestors'] ) ? (int) $prev['hide_ancestors'] : 0 );
            $options['hide_descendancy']    = isset( $i['hide_descendancy'] ) ? ( (int) $i['hide_descendancy'] === 1 ? 1 : 0 ) : ( isset( $prev['hide_descendancy'] ) ? (int) $prev['hide_descendancy'] : 0 );
            $options['hide_family_c']      = isset( $i['hide_family_c'] ) ? ( (int) $i['hide_family_c'] === 1 ? 1 : 0 ) : ( isset( $prev['hide_family_c'] ) ? (int) $prev['hide_family_c'] : 0 );
            $options['hide_family_s']      = isset( $i['hide_family_s'] ) ? ( (int) $i['hide_family_s'] === 1 ? 1 : 0 ) : ( isset( $prev['hide_family_s'] ) ? (int) $prev['hide_family_s'] : 0 );
            $options['hide_evidence']       = isset( $i['hide_evidence'] ) ? ( (int) $i['hide_evidence'] === 1 ? 1 : 0 ) : ( isset( $prev['hide_evidence'] ) ? (int) $prev['hide_evidence'] : 0 );
            $options['hide_map']            = isset( $i['hide_map'] ) ? ( (int) $i['hide_map'] === 1 ? 1 : 0 ) : ( isset( $prev['hide_map'] ) ? (int) $prev['hide_map'] : 0 );
            $options['hide_pictures']       = isset( $i['hide_pictures'] ) ? ( (int) $i['hide_pictures'] === 1 ? 1 : 0 ) : ( isset( $prev['hide_pictures'] ) ? (int) $prev['hide_pictures'] : 0 );
            $options['hide_edit_links']     = isset( $i['hide_edit_links'] ) ? ( (int) $i['hide_edit_links'] === 1 ? 1 : 0 ) : ( isset( $prev['hide_edit_links'] ) ? (int) $prev['hide_edit_links'] : 0 );
            $options['hide_undef_pics']     = isset( $i['hide_undef_pics'] ) ? ( (int) $i['hide_undef_pics'] === 1 ? 1 : 0 ) : ( isset( $prev['hide_undef_pics'] ) ? (int) $prev['hide_undef_pics'] : 0 );
            $options['hide_dates']          = isset( $i['hide_dates'] ) ? ( (int) $i['hide_dates'] === 1 ? 1 : 0 ) : ( isset( $prev['hide_dates'] ) ? (int) $prev['hide_dates'] : 0 );
            $options['hide_places']         = isset( $i['hide_places'] ) ? ( (int) $i['hide_places'] === 1 ? 1 : 0 ) : ( isset( $prev['hide_places'] ) ? (int) $prev['hide_places'] : 0 );
            $options['hide_donation']       = $this->flag_option( $i, $prev, 'hide_donation' );
            $options['is_editor']           = $this->flag_option( $i, $prev, 'is_editor' );
            $options['post_page']           = $this->flag_option( $i, $prev, 'post_page' );
            foreach ( Rootspersona_Names::settings() as $key => $choices ) {
                $value = $i[$key] ?? ( $prev[$key] ?? '' );
                $options[$key] = is_string( $value ) && isset( $choices[$value] ) ? $value : array_key_first( $choices );
            }
            $options['privacy_default']     = ( isset( $i['privacy_default'] ) && in_array( $i['privacy_default'], array( 'Pub', 'Pvt', 'Mbr' ), true ) )
                ? $i['privacy_default']
                : ( isset( $prev['privacy_default'] ) ? $prev['privacy_default'] : 'Pub' );
            $options['privacy_living']      = ( isset( $i['privacy_living'] ) && in_array( $i['privacy_living'], array( 'Pub', 'Pvt', 'Mbr', 'Exc' ), true ) )
                ? $i['privacy_living']
                : ( isset( $prev['privacy_living'] ) ? $prev['privacy_living'] : 'Mbr' );
            $options['living_unknown']      = ( isset( $i['living_unknown'] ) && in_array( $i['living_unknown'], array( 'living', 'dead' ), true ) )
                ? $i['living_unknown']
                : ( isset( $prev['living_unknown'] ) ? $prev['living_unknown'] : 'living' );
            $options['living_age']          = Rootspersona_Persona_Helper::sanitize_age( isset( $i['living_age'] ) ? $i['living_age'] : ( isset( $prev['living_age'] ) ? $prev['living_age'] : Rootspersona_Persona_Helper::MAX_AGE ) );
            $options['suggest_on']          = $this->flag_option( $i, $prev, 'suggest_on' );
            $options['kinship_on']          = $this->flag_option( $i, $prev, 'kinship_on' );
            $options['no_sound_search']     = isset( $i['no_sound_search'] ) ? ( (int) $i['no_sound_search'] === 1 ? 1 : 0 ) : ( isset( $prev['no_sound_search'] ) ? (int) $prev['no_sound_search'] : 0 );
            $options['today_mail_on']       = $this->flag_option( $i, $prev, 'today_mail_on' );
            $options['today_mail_to']       = isset( $i['today_mail_to'] )
                ? implode( ', ', array_filter( array_map( 'sanitize_email', preg_split( '/[\s,;]+/', (string) $i['today_mail_to'] ) ), 'is_email' ) )
                : ( isset( $prev['today_mail_to'] ) ? (string) $prev['today_mail_to'] : '' );
            $options['private_page']        = isset( $i['private_page'] ) ? absint( $i['private_page'] ) : ( isset( $prev['private_page'] ) ? absint( $prev['private_page'] ) : 0 );
            // Raw custom CSS (custom_style) and custom shortcode/page content (custom_page)
            // were removed for security; any previously stored values are dropped on save.
            unset( $options['custom_style'], $options['custom_page'] );
            return $options;
        }

        /**
         *
         * @param array $qvars
         * @return array $qvars
         */
        function parameter_queryvars( $qvars )
        {
            $qvars[] = 'rootsvar';
            $qvars[] = 'override-surname';

            return $qvars;
        }

        function person_menu_filter( $args )
        {
            $options = get_option( 'rootspersona_plugin' );
            if ( isset( $options['parent_page'] ) ) {
                if ( isset ( $args['exclude_tree'] ) ) {
                    $args['exclude_tree'] .= ',' . $options['parent_page'];
                } else {
                    $args['exclude_tree'] = $options['parent_page'];
                }
            }
            return $args;
        }
    }
}

/**
 * Second, instantiate a reference to an instance of the class
 */
if ( class_exists( 'Roots_Persona' ) ) {
    $rootspersona_plugin = new  Roots_Persona();
}

/**
 * Third, activate the plugin and any actions or filters
 */
if ( isset( $rootspersona_plugin ) ) {
    register_activation_hook( __FILE__,array( $rootspersona_plugin, 'persona_activate' ) );
    register_deactivation_hook( __FILE__, array( $rootspersona_plugin, 'persona_deactivate' ) );
    add_action( 'admin_init', array( $rootspersona_plugin, 'persona_upgrade' ) );
    add_action( 'admin_init', array( $rootspersona_plugin, 'persona_options_init' ) );

    add_shortcode( 'rootsPersona', array( $rootspersona_plugin, 'persona_handler' ) );
    add_shortcode( 'rootsPersonaHeader', array( $rootspersona_plugin, 'persona_handler' ) );
    add_shortcode( 'rootsPersonaBio', array( $rootspersona_plugin, 'persona_handler' ) );
    add_shortcode( 'rootsPersonaFacts', array( $rootspersona_plugin, 'persona_handler' ) );
    add_shortcode( 'rootsPersonaAncestors', array( $rootspersona_plugin, 'persona_handler' ) );
    add_shortcode( 'rootsPersonaDescendancy', array( $rootspersona_plugin, 'persona_handler' ) );
    add_shortcode( 'rootsPersonaFamilyC', array( $rootspersona_plugin, 'persona_handler' ) );
    add_shortcode( 'rootsPersonaFamilyS', array( $rootspersona_plugin, 'persona_handler' ) );
    add_shortcode( 'rootsPersonaPictures', array( $rootspersona_plugin, 'persona_handler' ) );
    add_shortcode( 'rootsPersonaEvidence', array( $rootspersona_plugin, 'persona_handler' ) );
    add_shortcode( 'rootsPersonaIndexPage', array( $rootspersona_plugin, 'index_page_handler' ) );
    //add_shortcode( 'rootsEditPersonaForm', array( $rootspersona_plugin, 'edit_persona_page_handler' ) );
    add_shortcode( 'rootsEvidencePage', array( $rootspersona_plugin, 'evidence_page_handler' ) );
    add_action( 'admin_menu', array( $rootspersona_plugin, 'persona_menus' ) );
    add_filter( 'the_content', array( $rootspersona_plugin, 'check_permissions' ), 2 );
    add_filter( 'query_vars', array( $rootspersona_plugin, 'parameter_queryvars' ) );
    // Yoast SEO's "Remove unregistered URL parameters" strips the index page number otherwise.
    add_filter(
        'Yoast\\WP\\SEO\\allowlist_permalink_vars',
        function ( $vars ) {
            $vars   = is_array( $vars ) ? $vars : array();
            $vars[] = 'rootsvar';
            $vars[] = 'override-surname';
            return array_values( array_unique( $vars ) );
        }
    );
    add_filter( 'wp_nav_menu_args', array( $rootspersona_plugin, 'person_menu_filter' ) );
    add_action('wp_ajax_rootspersona_action', array( $rootspersona_plugin, 'rootspersona_action_callback' ) );
    add_action( 'admin_post_' . Rootspersona_Log::DOWNLOAD_ACTION, array( 'Rootspersona_Log', 'handle_download' ) );
    add_action( 'admin_post_' . Rootspersona_Log::CLEAR_ACTION, array( 'Rootspersona_Log', 'handle_clear' ) );
    function rootspersona_private_link( $url, $post ) {
        if ( is_admin() ) {
            return $url;
        }
        $id = $post instanceof WP_Post ? $post->ID : (int) $post;
        if ( ! in_array( $id, Rootspersona_Persona_Helper::get_private_page_ids( Rootspersona_Persona_Helper::score_user() ), true ) ) {
            return $url;
        }
        $target = (int) ( get_option( 'rootspersona_plugin' )['private_page'] ?? 0 );
        if ( $target > 0 && $target !== $id && 'publish' === get_post_status( $target ) && ! Rootspersona_Persona_Helper::is_persona_post_restricted( $target ) ) {
            return get_permalink( $target );
        }
        return add_query_arg( 'rootspersona_private', '1', home_url( '/' ) );
    }
    add_filter( 'page_link', 'rootspersona_private_link', 10, 2 );
    add_filter( 'post_link', 'rootspersona_private_link', 10, 2 );
    add_filter( 'posts_where', static function ( $where, $query ) {
        if ( ! $query->is_search() ) {
            return $where;
        }
        global $wpdb;
        $ids = Rootspersona_Persona_Helper::get_private_page_ids( Rootspersona_Persona_Helper::score_user() );
        return $ids ? $where . " AND {$wpdb->posts}.ID NOT IN (" . implode( ',', array_map( 'absint', $ids ) ) . ')' : $where;
    }, 10, 2 );
    add_action( 'template_redirect', static function () {
        // Public notice URL, with no change to stored data.
        if ( '1' === filter_input( INPUT_GET, 'rootspersona_private' ) ) {
            nocache_headers();
            wp_die( esc_html__( 'Information about this person is private.', 'rootspersona' ), esc_html__( 'Private', 'rootspersona' ), array( 'response' => 403 ) );
        }
    }, 0 );
    add_filter( 'the_title', array( $rootspersona_plugin, 'filter_persona_title' ), 10, 2 );
    add_filter( 'single_post_title', array( $rootspersona_plugin, 'filter_persona_document_title' ), 10, 2 );
    add_filter( 'wp_robots', array( $rootspersona_plugin, 'filter_persona_robots' ) );
    add_action( 'wp_head', array( 'Rootspersona_Schema', 'print_markup' ), 20 );
    Rootspersona_Search::init();
    Rootspersona_Search_Index::init();
    Rootspersona_Gedcom_Export::init();
    Rootspersona_Db_Upgrade::init();
    Rootspersona_Media_Import::init();
    Rootspersona_Hub::init();
    Rootspersona_Chart::init();
    Rootspersona_Wizard::init();
    Rootspersona_Sound::init();
    Rootspersona_Suggest::init();
    Rootspersona_Kinship::init();
    Rootspersona_Book::init();
    Rootspersona_Today::init();
    foreach ( array( 'wpseo_title', 'wpseo_opengraph_title', 'wpseo_twitter_title', 'rank_math/frontend/title' ) as $rootspersona_seo_hook ) {
        add_filter( $rootspersona_seo_hook, array( $rootspersona_plugin, 'filter_persona_seo_title' ) );
    }
    add_filter( 'wpseo_robots', array( $rootspersona_plugin, 'filter_persona_seo_robots' ) );
    add_filter( 'rank_math/frontend/robots', array( $rootspersona_plugin, 'filter_persona_rank_math_robots' ) );
    add_action( 'template_redirect', array( $rootspersona_plugin, 'redirect_private_persona' ), 1 );
    add_filter( 'wp_sitemaps_posts_query_args', array( $rootspersona_plugin, 'exclude_private_from_core_sitemap' ), 10, 2 );
    add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', array( $rootspersona_plugin, 'exclude_private_from_yoast_sitemap' ) );
    // Exclude IDs before AIOSEO paginates or resolves private permalinks.
    add_filter( 'aioseo_sitemap_exclude_posts', array( $rootspersona_plugin, 'exclude_private_from_yoast_sitemap' ) );
    add_action( 'update_option_rootspersona_plugin', array( $rootspersona_plugin, 'flush_private_pages_cache' ) );
    add_filter( 'page_row_actions', array( 'Rootspersona_Edit_Page_Builder', 'row_actions' ), 10, 2 );
    add_filter( 'get_pages_query_args', array( $rootspersona_plugin, 'exclude_persona_pages_query' ), 10, 2 );
    add_filter( 'get_pages', array( $rootspersona_plugin, 'exclude_persona_pages' ), 10, 2 );
    add_action( 'wp_ajax_rootspersona_add_pages', array( $rootspersona_plugin, 'add_pages_ajax' ) );
}



// SVG Tree Export Module — safely integrated (load only if files exist to avoid 500 on other sites)
if ( ! defined( 'ROOTSPERSONA_PLUGIN_DIR' ) ) {
	define( 'ROOTSPERSONA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}

/**
 * The SVG tree module is an unfinished experiment and is OFF by default.
 * Enable it with define( 'ROOTSPERSONA_ENABLE_SVG', true ); in wp-config.php, or with the
 * 'rootspersona_enable_svg_tree' filter. Runs on init so themes and mu-plugins can filter.
 */
if ( ! function_exists( 'rootspersona_load_svg_module' ) ) {
function rootspersona_load_svg_module() {
    $enabled = defined( 'ROOTSPERSONA_ENABLE_SVG' ) ? (bool) ROOTSPERSONA_ENABLE_SVG : false;
    $enabled = (bool) apply_filters( 'rootspersona_enable_svg_tree', $enabled );

    if ( ! $enabled ) {
        // Keep the shortcode registered so existing pages do not print "[rootspersona_tree]" as text.
        add_shortcode(
            'rootspersona_tree',
            function () {
                if ( current_user_can( 'manage_options' ) ) {
                    return '<p class="rootspersona-notice">'
                        . esc_html__( 'The RootsPersona SVG tree is disabled (experimental feature). To enable it, set the ROOTSPERSONA_ENABLE_SVG constant to true in wp-config.php.', 'rootspersona' )
                        . '</p>';
                }
                return '';
            }
        );
        return;
    }

    try {
        $generator = ROOTSPERSONA_PLUGIN_DIR . 'includes/class-rootspersona-svg-generator.php';
        if ( ! is_readable( $generator ) ) {
            return;
        }
        require_once $generator;
        // Do NOT load SVG admin pages (Export / Settings) so they stay hidden from menus.
        $shortcode = ROOTSPERSONA_PLUGIN_DIR . 'includes/class-rootspersona-svg-shortcode.php';
        $export    = ROOTSPERSONA_PLUGIN_DIR . 'includes/class-rootspersona-svg-export.php';
        if ( is_readable( $shortcode ) ) {
            require_once $shortcode;
        }
        if ( is_readable( $export ) ) {
            require_once $export;
        }
        // nopriv hook intentionally absent: the SVG tree contains genealogy data (names, dates,
        // family relationships) that must not be exposed to anonymous visitors.
        if ( function_exists( 'rootspersona_ajax_load_svg_tree' )
            && false === has_action( 'wp_ajax_rootspersona_load_svg_tree', 'rootspersona_ajax_load_svg_tree' ) ) {
            add_action( 'wp_ajax_rootspersona_load_svg_tree', 'rootspersona_ajax_load_svg_tree' );
        }
    } catch ( Throwable $e ) {
        return;
    }
}
}
add_action( 'init', 'rootspersona_load_svg_module', 1 );

/**
 * AJAX handler for loading SVG tree (only registered when SVG module is loaded).
 * Requires the user to be logged in — genealogy data must not be exposed to anonymous visitors.
 */
if ( ! function_exists( 'rootspersona_ajax_load_svg_tree' ) ) {
function rootspersona_ajax_load_svg_tree() {
    if ( ! is_user_logged_in() ) {
        wp_send_json_error( [ 'message' => __( 'You must be logged in to view this content.', 'rootspersona' ) ], 403 );
    }
    if ( ! current_user_can( 'read' ) ) {
        wp_send_json_error( [ 'message' => __( 'Insufficient permissions.', 'rootspersona' ) ], 403 );
    }

    check_ajax_referer( 'rootspersona_svg_tree_ajax', 'nonce' );

    $person_id = isset( $_POST['person_id'] ) ? sanitize_text_field( wp_unslash( $_POST['person_id'] ) ) : '';
    $batch_id  = isset( $_POST['batch_id'] ) ? sanitize_text_field( wp_unslash( $_POST['batch_id'] ) ) : '1';
    $decoded_options = array();
    if ( isset( $_POST['options'] ) ) {
        $options_raw = sanitize_textarea_field( wp_unslash( $_POST['options'] ) );
        $decoded     = json_decode( $options_raw, true );
        if ( is_array( $decoded ) ) {
            $decoded_options = $decoded;
        }
    }
    $orientation = isset( $decoded_options['orientation'] ) ? sanitize_key( $decoded_options['orientation'] ) : 'vertical';
    if ( ! in_array( $orientation, array( 'vertical', 'horizontal' ), true ) ) {
        $orientation = 'vertical';
    }
    $options = array(
        'include_photos' => ! empty( $decoded_options['include_photos'] ),
        'orientation'    => $orientation,
        'max_nodes'      => isset( $decoded_options['max_nodes'] ) ? absint( $decoded_options['max_nodes'] ) : 500,
        'max_depth'      => isset( $decoded_options['max_depth'] ) ? absint( $decoded_options['max_depth'] ) : 10,
    );

    if ( empty( $person_id ) ) {
        wp_send_json_error( [ 'message' => __( 'Person ID is required.', 'rootspersona' ) ] );
    }

    if ( ! is_numeric( $batch_id ) ) {
        $batch_id = '1';
    }

    try {
        $generator = new Rootspersona_SVG_Generator( $batch_id, $options );
        $svg = $generator->generate_svg( $person_id );

        if ( empty( $svg ) || ! is_string( $svg ) ) {
            wp_send_json_error( [ 'message' => __( 'Failed to generate SVG tree.', 'rootspersona' ) ] );
        }
        if ( function_exists( 'rootspersona_get_allowed_svg_html' ) ) {
            $svg = wp_kses( $svg, rootspersona_get_allowed_svg_html() );
        } else {
            $svg = wp_kses_post( $svg );
        }

        wp_send_json_success( [ 'svg' => $svg ] );

    } catch ( Exception $e ) {
        wp_send_json_error( [ 'message' => __( 'An error occurred while generating the tree.', 'rootspersona' ) ] );
    }
}
}


