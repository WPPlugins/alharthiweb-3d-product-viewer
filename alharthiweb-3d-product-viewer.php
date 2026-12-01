<?php

/**
 * Plugin Name: Alharthiweb 3D Product Viewer
 * Description: Display interactive 3D models with image fallbacks, a reusable model library and on-demand loading.
 * Version: 1.6.1
 * Requires at least: 6.6
 * Requires PHP: 8.0
 * Author: MOAYYED ALHARTHI
 * Author URI: https://alharthiweb.com
 * License: GPL-3.0-only
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: alharthiweb-3d-product-viewer
 *
 * @package Alharthi3D
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( defined( 'ALH3D_VERSION' ) ) {
    add_action( 'admin_notices', static function () {
        if ( current_user_can( 'activate_plugins' ) ) {
            echo '<div class="notice notice-warning"><p>' . esc_html__( 'Another edition of this plugin is active. Deactivate it before activating this edition. Your saved content and settings are retained.', 'alharthiweb-3d-product-viewer' ) . '</p></div>';
        }
    } );
    return;
}
define( 'ALH3D_VERSION', '1.6.1' );
define( 'ALH3D_FILE', __FILE__ );
define( 'ALH3D_PATH', plugin_dir_path( __FILE__ ) );
define( 'ALH3D_URL', plugin_dir_url( __FILE__ ) );
if ( !function_exists( 'alh3d_fs' ) ) {
    /**
     * Return this product's supported licensing instance.
     *
     * @return \Freemius
     */
    function alh3d_fs() {
        static $instance;
        if ( !isset( $instance ) ) {
            require_once __DIR__ . '/vendor/freemius/start.php';
            $instance = fs_dynamic_init( array(
                'id'               => '43792',
                'slug'             => 'alharthiweb-3d-product-viewer',
                'premium_slug'     => 'alharthiweb-3d-product-viewer-premium',
                'type'             => 'plugin',
                'public_key'       => 'pk_53ec75a75698b8bf45a37dc3f7859',
                'is_premium'       => false,
                'premium_suffix'   => 'Pro',
                'has_addons'       => false,
                'has_paid_plans'   => true,
                'is_org_compliant' => true,
                'menu'             => array(
                    'slug'           => 'wpplugo-3d-viewer',
                    'override_exact' => true,
                    'contact'        => false,
                    'support'        => false,
                    'pricing'        => false,
                    'affiliation'    => false,
                    'addons'         => false,
                ),
                'is_live'          => true,
            ) );
        }
        return $instance;
    }

}
require_once __DIR__ . '/includes/class-commerce.php';
\Alharthi\Viewer3D\Commerce::before_sdk();
alh3d_fs();
\Alharthi\Viewer3D\Commerce::boot();
do_action( 'alh3d_fs_loaded' );
require_once ALH3D_PATH . 'includes/edition.php';
require_once ALH3D_PATH . 'includes/class-files.php';
require_once ALH3D_PATH . 'includes/class-gltf.php';
require_once ALH3D_PATH . 'includes/class-poster.php';
require_once ALH3D_PATH . 'includes/class-models.php';
require_once ALH3D_PATH . 'includes/class-viewer.php';
require_once ALH3D_PATH . 'includes/class-admin.php';
require_once ALH3D_PATH . 'includes/class-legacy.php';
if ( file_exists( ALH3D_PATH . 'pro/class-authoring.php' ) ) {
    require_once ALH3D_PATH . 'pro/class-authoring.php';
    require_once ALH3D_PATH . 'pro/class-gallery.php';
}
add_action( 'plugins_loaded', static function () {
    if ( function_exists( 'wpplugo_3d_model_shortcode' ) ) {
        add_action( 'admin_notices', static function () {
            if ( current_user_can( 'activate_plugins' ) ) {
                echo '<div class="notice notice-warning"><p>' . esc_html__( 'Alharthiweb 3D Product Viewer is paused because WP Plugo 3D Viewer is also active. Deactivate the older plugin to use this edition. Your model files and shortcodes are preserved.', 'alharthiweb-3d-product-viewer' ) . '</p></div>';
            }
        } );
        return;
    }
    \Alharthi\Viewer3D\Models::boot();
    \Alharthi\Viewer3D\Viewer::boot();
    \Alharthi\Viewer3D\Admin::boot();
    \Alharthi\Viewer3D\Legacy::boot();
    if ( class_exists( '\\Alharthi\\Viewer3D\\Pro\\Authoring' ) ) {
        \Alharthi\Viewer3D\Pro\Authoring::boot();
        \Alharthi\Viewer3D\Pro\Gallery::boot();
    }
} );
if ( !function_exists( 'alh3d_default_text' ) ) {
    /**
     * Keep product text English unless the administrator explicitly opts into translations.
     *
     * @param string $translation WordPress translation result.
     * @param string $text Original source string.
     * @return string
     */
    function alh3d_default_text(  $translation, $text  ) {
        return ( get_option( 'alh3d_use_site_language', false ) ? $translation : $text );
    }

}
add_filter(
    'gettext_alharthiweb-3d-product-viewer',
    'alh3d_default_text',
    10,
    2
);
add_filter(
    'gettext_with_context_alharthiweb-3d-product-viewer',
    'alh3d_default_text',
    10,
    2
);

if ( is_admin() ) {
    require_once __DIR__ . '/includes/class-more-plugins.php';
    \Alharthi\Viewer3D\More_Plugins::boot();
}
