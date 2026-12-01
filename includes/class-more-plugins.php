<?php
/**
 * Optional WordPress.org directory browser scoped to the product's settings.
 *
 * @package AlharthiWeb
 */

namespace Alharthi\Viewer3D;

defined( 'ABSPATH' ) || exit;

/** Displays other public plugins without altering the product's normal workflow. */
final class More_Plugins {
	const SLUG = 'alharthiweb-3d-product-viewer';
	const PAGE = 'wpplugo-3d-viewer';
	const ACTION = 'alharthiweb-3d-product-viewer-directory-preference';
	const AUTHOR = 'moayyedalharthi';
	const OPT_IN = 'alharthiweb_directory_consent_v1';
	const CACHE = 'alharthiweb_directory_cards_v1';
	const NEXT_TRY = 'alharthiweb_directory_next_try_v1';
	const ICON_OPT_IN = 'alharthiweb_directory_icons_consent_v2';
	const ICON_CACHE = 'alharthiweb_directory_cards_v2';
	const ICON_NEXT_TRY = 'alharthiweb_directory_next_try_v2';

	/** Register admin-only hooks. */
	public static function boot() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/** Is this the product's directory view? */
	public static function selected() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only screen selection.
		return isset( $_GET['page'], $_GET['alharthiweb_view'] ) && self::PAGE === $_GET['page'] && 'more-plugins' === $_GET['alharthiweb_view'];
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/** Load the stylesheet on this view only. */
	public static function assets() {
		if ( self::selected() && current_user_can( 'manage_options' ) ) {
			wp_enqueue_style( self::SLUG . '-catalog', plugins_url( '../assets/alharthiweb-more-plugins.css', __FILE__ ), array(), '1.6.1' );
			wp_enqueue_style( 'dashicons' );
			wp_enqueue_script( self::SLUG . '-catalog-icons', plugins_url( '../assets/alharthiweb-catalog-icons.js', __FILE__ ), array(), '1.6.1', true );
		}
	}

	/** Canonical link to the plugin's own settings. */
	private static function settings_url() {
		return add_query_arg( 'page', self::PAGE, admin_url( 'admin.php' ) );
	}

	/** Catalog link for a single tab or button in the owning settings page. */
	public static function link( $as_tab = false ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		printf(
			'<a class="%1$s" href="%2$s">%3$s</a>',
			esc_attr( $as_tab ? 'nav-tab' : 'button' ),
			esc_url( add_query_arg( 'alharthiweb_view', 'more-plugins', self::settings_url() ) ),
			esc_html__( 'More Plugins', 'alharthiweb-3d-product-viewer' )
		);
	}

	/** Apply an explicit site administrator's catalog opt-in or opt-out. */
	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change this setting.', 'alharthiweb-3d-product-viewer' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$choice = isset( $_POST['alharthiweb_catalog_choice'] ) && is_string( $_POST['alharthiweb_catalog_choice'] ) ? sanitize_key( wp_unslash( $_POST['alharthiweb_catalog_choice'] ) ) : '';
		if ( 'enable_with_icons' === $choice ) {
			if ( ! get_option( self::OPT_IN ) ) {
				delete_option( self::NEXT_TRY );
				update_option( self::OPT_IN, 'yes', false );
			}
			delete_option( self::ICON_NEXT_TRY );
			update_option( self::ICON_OPT_IN, 'yes', false );
		} elseif ( 'disable_icons' === $choice ) {
			delete_option( self::ICON_OPT_IN );
			delete_option( self::ICON_CACHE );
			delete_option( self::ICON_NEXT_TRY );
		} elseif ( 'disable' === $choice ) {
			delete_option( self::OPT_IN );
			delete_option( self::CACHE );
			delete_option( self::NEXT_TRY );
			delete_option( self::ICON_OPT_IN );
			delete_option( self::ICON_CACHE );
			delete_option( self::ICON_NEXT_TRY );
		}

		wp_safe_redirect( add_query_arg( 'alharthiweb_view', 'more-plugins', self::settings_url() ) );
		exit;
	}

	/** Local snapshot so the catalog works without any network consent. */
	private static function bundled() {
		return array(
			'alharthiweb-3d-product-viewer' => array( '3D Product Viewer', __( 'Show products in interactive 3D.', 'alharthiweb-3d-product-viewer' ), 'format-image', 'purple' ),
			'alharthiweb-phone-country-code' => array( 'Phone Country Code', __( 'Add country codes to checkout phone fields.', 'alharthiweb-3d-product-viewer' ), 'phone', 'green' ),
			'alharthiweb-order-alerts' => array( 'Telegram Order Alerts', __( 'Get WooCommerce order alerts in Telegram.', 'alharthiweb-3d-product-viewer' ), 'email-alt', 'blue' ),
			'alharthiweb-admin-organizer' => array( 'Dashboard Organizer', __( 'Keep your WordPress admin menu tidy.', 'alharthiweb-3d-product-viewer' ), 'list-view', 'orange' ),
			'alharthiweb-barcode-labels' => array( 'Barcode Labels', __( 'Create and print labels for WooCommerce products.', 'alharthiweb-3d-product-viewer' ), 'tag', 'blue' ),
		);
	}

	/** Official publisher artwork shipped locally for the current catalog. */
	private static function bundled_icon( $slug ) {
		$files = array(
			'alharthiweb-admin-organizer' => 'alharthiweb-admin-organizer.svg',
			'alharthiweb-barcode-labels' => 'alharthiweb-barcode-labels.svg',
			'alharthiweb-order-alerts' => 'alharthiweb-order-alerts.svg',
			'alharthiweb-phone-country-code' => 'alharthiweb-phone-country-code.svg',
		);
		return isset( $files[ $slug ] ) ? plugins_url( '../assets/catalog-icons/' . $files[ $slug ], __FILE__ ) : '';
	}

	/** Claim a shared retry window before sending a request across co-installed plugins. */
	private static function claim_refresh( $key ) {
		$now = time();
		$next = (int) get_option( $key, 0 );
		if ( $next > $now ) {
			return false;
		}
		if ( $next ) {
			delete_option( $key );
		}
		return add_option( $key, $now + 15 * MINUTE_IN_SECONDS, '', false );
	}

	/** Accept only the gallery artwork path of the matching public listing. */
	private static function icon_url( $icons, $slug ) {
		if ( ! is_array( $icons ) ) {
			return '';
		}
		$pattern = '~\Ahttps://ps\.w\.org/' . preg_quote( $slug, '~' ) . '/assets/(?:icon\.svg|icon-(?:128x128|256x256)\.(?:png|jpg|jpeg|gif|webp))(?:\?rev=[0-9]+)?\z~D';
		foreach ( array( '2x', '1x', 'svg' ) as $key ) {
			if ( isset( $icons[ $key ] ) && is_string( $icons[ $key ] ) && preg_match( $pattern, $icons[ $key ] ) ) {
				return $icons[ $key ];
			}
		}
		return '';
	}

	/** Fetch only public directory metadata; the admin browser optionally shows official icons. */
	private static function refresh( $with_icons, $cache_key, $retry_key ) {
		$query = array(
			'action' => 'query_plugins',
			'request' => array(
				'author' => self::AUTHOR,
				'per_page' => 100,
				'page' => 1,
				'fields' => array( 'short_description' => 1, 'description' => 0, 'icons' => $with_icons ? 1 : 0, 'banners' => 0, 'downloadlink' => 0 ),
			),
		);
		$response = wp_safe_remote_get(
			'https://api.wordpress.org/plugins/info/1.2/?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ),
			array(
				'timeout' => 2,
				'redirection' => 0,
				'user-agent' => 'Alharthiweb-Directory/1.0',
				'limit_response_size' => 524288,
			)
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['plugins'] ) || ! is_array( $body['plugins'] ) ) {
			return;
		}
		$bundled = self::bundled();
		$cards = array();
		foreach ( array_slice( $body['plugins'], 0, 100 ) as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['slug'], $row['name'] ) || ! is_string( $row['slug'] ) || ! is_string( $row['name'] ) || ! preg_match( '/\A[a-z0-9][a-z0-9-]{0,99}\z/D', $row['slug'] ) ) {
				continue;
			}
			$name = sanitize_text_field( html_entity_decode( $row['name'], ENT_QUOTES, 'UTF-8' ) );
			if ( '' === $name ) {
				continue;
			}
			$text = isset( $row['short_description'] ) && is_string( $row['short_description'] ) ? sanitize_text_field( html_entity_decode( $row['short_description'], ENT_QUOTES, 'UTF-8' ) ) : '';
			$slug = $row['slug'];
			$icon = $bundled[ $slug ] ?? array( '', '', 'admin-plugins', 'blue' );
			$cards[ $slug ] = array( wp_html_excerpt( $name, 100, '…' ), wp_html_excerpt( $text, 190, '…' ), $icon[2], $icon[3] );
			if ( $with_icons ) {
				$cards[ $slug ][4] = self::icon_url( $row['icons'] ?? array(), $slug );
			}
		}
		if ( ! empty( $cards ) && 'yes' === get_option( self::OPT_IN ) && ( ! $with_icons || 'yes' === get_option( self::ICON_OPT_IN ) ) ) {
			update_option( $cache_key, $cards, false );
			update_option( $retry_key, time() + DAY_IN_SECONDS, false );
		}
	}

	/** Render only after the existing plugin authorization gate. */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'alharthiweb-3d-product-viewer' ), '', array( 'response' => 403 ) );
		}
		$enabled = 'yes' === get_option( self::OPT_IN );
		$with_icons = $enabled && 'yes' === get_option( self::ICON_OPT_IN );
		$cache_key = $with_icons ? self::ICON_CACHE : self::CACHE;
		$retry_key = $with_icons ? self::ICON_NEXT_TRY : self::NEXT_TRY;
		if ( $enabled && self::claim_refresh( $retry_key ) ) {
			self::refresh( $with_icons, $cache_key, $retry_key );
		}
		$saved = $enabled ? get_option( $cache_key, array() ) : array();
		if ( $with_icons && empty( $saved ) ) {
			$saved = get_option( self::CACHE, array() );
		}
		$cards = ! empty( $saved ) && is_array( $saved ) ? $saved : self::bundled();
		unset( $cards[ self::SLUG ] );
		?>
		<div class="wrap alharthiweb-catalog" dir="auto">
			<h1><?php esc_html_e( '3D Product Viewer', 'alharthiweb-3d-product-viewer' ); ?></h1>
			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Plugin pages', 'alharthiweb-3d-product-viewer' ); ?>">
				<a class="nav-tab" href="<?php echo esc_url( self::settings_url() ); ?>"><?php esc_html_e( 'Model Library', 'alharthiweb-3d-product-viewer' ); ?></a>
				<span class="nav-tab nav-tab-active" aria-current="page"><?php esc_html_e( 'More Plugins', 'alharthiweb-3d-product-viewer' ); ?></span>
			</nav>
			<h2><?php esc_html_e( 'More plugins from Alharthi Web', 'alharthiweb-3d-product-viewer' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Explore our other plugins for WordPress and WooCommerce.', 'alharthiweb-3d-product-viewer' ); ?></p>
			<div class="alharthiweb-catalog-grid">
			<?php foreach ( $cards as $slug => $card ) : ?>
				<article class="alharthiweb-catalog-card">
					<div class="alharthiweb-catalog-art" aria-hidden="true">
						<span aria-hidden="true" class="<?php echo esc_attr( 'dashicons dashicons-' . $card[2] . ' alharthiweb-catalog-icon is-' . $card[3] ); ?>"></span>
						<?php $local_icon = self::bundled_icon( $slug ); ?>
						<?php if ( '' !== $local_icon ) : ?>
							<img class="alharthiweb-catalog-official is-loaded" alt="" width="48" height="48" decoding="async" src="<?php echo esc_url( $local_icon ); ?>" />
						<?php endif; ?>
						<?php $url = $with_icons ? self::icon_url( array( '1x' => $card[4] ?? '' ), $slug ) : ''; ?>
						<?php if ( '' !== $url ) : ?>
							<img class="alharthiweb-catalog-official" alt="" width="48" height="48" loading="lazy" decoding="async" referrerpolicy="no-referrer" src="<?php echo esc_url( $url, array( 'https' ) ); ?>" />
						<?php endif; ?>
					</div>
					<div>
						<h3><?php echo esc_html( $card[0] ); ?></h3>
						<p><?php echo esc_html( $card[1] ); ?></p>
						<a class="button" href="<?php echo esc_url( 'https://wordpress.org/plugins/' . $slug . '/' ); ?>" aria-label="<?php
						/* translators: %s: plugin name. */
						echo esc_attr( sprintf( __( 'View %s on WordPress.org', 'alharthiweb-3d-product-viewer' ), $card[0] ) );
						?>"><?php esc_html_e( 'View on WordPress.org', 'alharthiweb-3d-product-viewer' ); ?></a>
					</div>
				</article>
			<?php endforeach; ?>
			</div>
			<details class="alharthiweb-catalog-settings">
				<summary><?php esc_html_e( 'Directory sync and privacy', 'alharthiweb-3d-product-viewer' ); ?></summary>
				<p class="description" id="alharthiweb-catalog-privacy"><?php esc_html_e( 'The included icons are displayed locally. Optional sync checks WordPress.org for new plugins and updated artwork. WordPress.org receives the publisher query and your server IP. Its image server receives your browser IP when it loads official artwork. No site URL, account details, or analytics are sent. The setting is shared by Alharthi Web plugins on this site.', 'alharthiweb-3d-product-viewer' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( self::ACTION, '_wpnonce', false ); ?>
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
					<?php if ( ! $with_icons ) : ?>
						<button type="submit" class="button" aria-describedby="alharthiweb-catalog-privacy" name="alharthiweb_catalog_choice" value="enable_with_icons"><?php esc_html_e( 'Sync with WordPress.org', 'alharthiweb-3d-product-viewer' ); ?></button>
					<?php endif; ?>
					<?php if ( $enabled ) : ?>
						<button type="submit" class="button" name="alharthiweb_catalog_choice" value="disable"><?php esc_html_e( 'Turn off directory sync', 'alharthiweb-3d-product-viewer' ); ?></button>
					<?php endif; ?>
				</form>
			</details>
		</div>
		<?php
	}
}
