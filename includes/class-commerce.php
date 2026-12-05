<?php
/**
 * Product-scoped distribution and licensing navigation.
 *
 * @package Alharthiweb3DProductViewer
 */

namespace Alharthi\Viewer3D;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Retain WordPress.org Free updates and user-driven edition installation. */
final class Commerce {
	/** Register policy before the SDK initializes. @return void */
	public static function before_sdk() {
		add_filter( 'fs_deactivate_on_activation_alharthiweb-3d-product-viewer', '__return_false' );
		if ( ! is_file( dirname( __DIR__ ) . '/pro/class-authoring.php' ) ) {
			add_filter( 'fs_use_freemius_updater_alharthiweb-3d-product-viewer', '__return_false' );
			add_filter( 'fs_allow_remote_install_alharthiweb-3d-product-viewer', '__return_false' );
			add_filter( 'pre_http_request', array( __CLASS__, 'free_update_boundary' ), 10, 3 );
		}
	}

	/** Bind the supported SDK account UI to the existing workflow. @return void */
	public static function boot() {
		add_filter( 'plugin_action_links_' . plugin_basename( ALH3D_FILE ), array( __CLASS__, 'upgrade_action_links' ), 100 );
		$sdk = alh3d_fs();
		$sdk->add_filter( 'deactivate_on_activation', '__return_false' );
		add_action( 'alh3d_license_panel', array( __CLASS__, 'license_panel' ), 5 );
		if ( $sdk->is_premium() ) {
			return;
		}
		// Keep the updater's registered callbacks intact. Free opts out before
		// the bundled SDK initializes; the HTTP boundary is product-scoped.
		$action = 'wp_ajax_' . $sdk->get_ajax_action( 'install_premium_version' );
		remove_action( $action, array( $sdk, '_install_premium_version_ajax_action' ), 10 );
		add_action( $action, array( __CLASS__, 'manual_installation' ), 1 );
		add_action( 'admin_init', array( __CLASS__, 'manual_installation_page' ), 1 );
	}

	/** Present the supported provider activation/account navigation. @return void */
	public static function license_panel() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$sdk = alh3d_fs();
		if ( ! $sdk->is_premium() ) {
			echo '<section class="alh-commerce-card"><h2>' . esc_html__( 'More with Pro', 'alharthiweb-3d-product-viewer' ) . '</h2><p>' . esc_html__( 'Pro adds WooCommerce product gallery assignments and camera presets. Free keeps your model library, ready sample and shortcodes available without an account. Pro is a separate ZIP from your purchase email.', 'alharthiweb-3d-product-viewer' ) . '</p>';
			self::upgrade_button();
			echo '</section>';
			return;
		}
		echo '<section class="alh-commerce-card"><strong>' . esc_html__( 'License & Account', 'alharthiweb-3d-product-viewer' ) . '</strong><p>';
		if ( $sdk->can_use_premium_code() ) {
			echo esc_html__( 'Your Pro features are available. Manage your license, site activation and account through Freemius.', 'alharthiweb-3d-product-viewer' );
		} else {
			echo esc_html__( 'After purchase, use the license key in your purchase email to activate Pro. Your saved settings are retained while a license is inactive.', 'alharthiweb-3d-product-viewer' );
		}
		echo '</p><p><a class="button" href="' . esc_url( $sdk->get_account_url() ) . '">' . esc_html__( 'Activate Pro / License & Account', 'alharthiweb-3d-product-viewer' ) . '</a></p></section>';
	}

	/** Prevent old checkout return URLs from starting remote installation. @return void */
	public static function manual_installation_page() {
		if ( alh3d_fs()->is_admin_page( 'account' ) && isset( $_GET['auto_install'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation; no mutation.
			wp_safe_redirect( alh3d_fs()->get_account_url() );
			exit;
		}
	}

	/** Keep executable installation in WordPress's native workflow. @return void */
	public static function manual_installation() {
		if ( ! current_user_can( 'install_plugins' ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot install plugins on this site.', 'alharthiweb-3d-product-viewer' ) ), 403 );
		}
		// This endpoint only explains manual installation. Preserve GET/POST
		// compatibility, but never pass arrays or raw input to nonce verification.
		$nonce  = isset( $_REQUEST['security'] ) && is_string( $_REQUEST['security'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['security'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified immediately below.
		$action = alh3d_fs()->get_ajax_action( 'install_premium_version' );
		$result = wp_verify_nonce( $nonce, $action );
		/** This action is documented in wp-includes/pluggable.php. */
		do_action( 'check_ajax_referer', $action, $result );
		if ( false === $result ) {
			wp_die( -1, 403 );
		}
		wp_send_json_error( array( 'message' => __( 'Download Pro from your purchase email. Deactivate Free, then upload and activate Pro through WordPress Plugins. Your settings are retained.', 'alharthiweb-3d-product-viewer' ) ), 409 );
	}

	/**
	 * Prevent this Free edition from obtaining executable provider updates.
	 *
	 * @param mixed  $response Preempted response.
	 * @param array  $args Request arguments.
	 * @param string $url Destination URL.
	 * @return mixed
	 */
	public static function free_update_boundary( $response, $args, $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$path = wp_parse_url( $url, PHP_URL_PATH );
		if ( is_string( $host ) && preg_match( '/(^|\.)freemius\.com$/i', $host ) && is_string( $path ) && preg_match( '#/(plugins|products)/43792/(?:[^?]*/)?(?:updates|tags)/#', $path ) ) {
			return new \WP_Error( 'alh3d_free_wordpress_updates', __( 'The Free edition receives updates through WordPress.org. Install Pro manually using your purchase download.', 'alharthiweb-3d-product-viewer' ) );
		}
		return $response;
	}
	/** Verified hosted checkout for this product; opened only by an explicit click. @return string */
	public static function upgrade_url() {
		return 'https://checkout.freemius.com/product/43792/plan/77118/licenses/1/currency/usd/?billing_cycle=annual';
	}

	/** Render one contextual Free upgrade action without connecting an account. @return void */
	public static function upgrade_button() {
		if ( ! current_user_can( 'manage_options' ) || alh3d_fs()->is_premium() ) {
			return;
		}
		echo '<p><a class="button button-primary alharthiweb-upgrade" href="' . esc_url( self::upgrade_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Upgrade to Pro', 'alharthiweb-3d-product-viewer' ) . '</a></p>';
	}

	/**
	 * Keep one matching upgrade shortcut on this plugin's native Plugins row.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public static function upgrade_action_links( $links ) {
		if ( current_user_can( 'manage_options' ) && ! alh3d_fs()->is_premium() ) {
			$links['upgrade'] = '<a href="' . esc_url( self::upgrade_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Upgrade to Pro', 'alharthiweb-3d-product-viewer' ) . '</a>';
		}
		return $links;
	}
}
