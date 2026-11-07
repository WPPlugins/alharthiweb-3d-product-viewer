<?php
/**
 * Viewer component for local 3D models.
 *
 * @package Alharthi3D
 */

namespace Alharthi\Viewer3D;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/** Renders fully functional local shortcode viewers. */
final class Viewer {
	/**
	 * Register the component hooks without modifying saved content.
	 */
	public static function boot() {
		add_shortcode( 'alharthi_3d', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'early_assets' ), 6 );
		add_action(
			'wp_footer',
			static function () {
				if ( wp_style_is( 'alh3d-viewer', 'enqueued' ) && ! wp_style_is( 'alh3d-viewer', 'done' ) ) {
					wp_print_styles( 'alh3d-viewer' );
				} },
			5
		);
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'register' ), 5 );
	}
	/**
	 * Register the local loader and its translated status messages.
	 */
	public static function register() {
		wp_register_style( 'alh3d-viewer', ALH3D_URL . 'assets/viewer.css', array(), ALH3D_VERSION );
		wp_register_script( 'alh3d-viewer', ALH3D_URL . 'assets/viewer.js', array(), ALH3D_VERSION, true );
		wp_localize_script(
			'alh3d-viewer',
			'alh3dViewer',
			array(
				'engine'      => ALH3D_URL . 'assets/vendor/model-viewer.min.js',
				'loading'     => __( 'Loading 3D model…', 'alharthiweb-3d-product-viewer' ),
				'ready'       => __( 'Drag to rotate. Pinch or use the zoom buttons. Scroll outside the model to move down the page.', 'alharthiweb-3d-product-viewer' ),
				'failed'      => __( 'The 3D model could not load. Your image is still available. Check your connection and try again.', 'alharthiweb-3d-product-viewer' ),
				'unsupported' => __( '3D is unavailable in this browser. The product image remains available.', 'alharthiweb-3d-product-viewer' ),
				'retry'       => __( 'Try 3D again', 'alharthiweb-3d-product-viewer' ),
				'open'        => __( 'View in 3D', 'alharthiweb-3d-product-viewer' ),
				'label'       => __( 'Interactive 3D model', 'alharthiweb-3d-product-viewer' ),
			)
		);
	}
	/**
	 * Enqueue local assets only on the relevant editor screen.
	 */
	public static function assets() {
		if ( ! wp_script_is( 'alh3d-viewer', 'registered' ) ) {
			self::register();
		} wp_enqueue_style( 'alh3d-viewer' );
		wp_enqueue_script( 'alh3d-viewer' ); }
	/**
	 * Load the lightweight viewer only for a relevant post or saved placement.
	 */
	public static function early_assets() {
		$post = get_queried_object();
		if ( $post instanceof \WP_Post && ( has_shortcode( $post->post_content, 'alharthi_3d' ) || has_shortcode( $post->post_content, 'model3d' ) ) ) {
			self::assets(); }
	}
	/**
	 * Render a preserved shortcode with validated attributes.
	 *
	 * @param array $atts Shortcode attributes.
	 */
	public static function shortcode( $atts ) {
		$atts  = shortcode_atts( array( 'id' => 'demo' ), $atts, 'alharthi_3d' );
		$model = Models::get( $atts['id'] );
		return $model ? self::render( $model ) : '<p class="alh3d-message">' . esc_html__( 'This 3D model is unavailable.', 'alharthiweb-3d-product-viewer' ) . '</p>';
	}
	/**
	 * Render escaped viewer markup while preserving saved presentation settings.
	 *
	 * @param array $model Resolved model settings.
	 */
	public static function render( $model ) {
		self::assets();
		$config     = array(
			'src'       => esc_url_raw( $model['url'] ? $model['url'] : '' ),
			'angle'     => 30,
			'elevation' => 70,
			'rotate'    => (bool) $model['rotate'],
		);
		$config     = apply_filters( 'alh3d_viewer_config', $config, $model );
		$background = 'transparent' === $model['background'] ? 'transparent' : ( Files::color( $model['background'], '#edf3f1' ) );
		$height     = min( 900, max( 240, absint( $model['height'] ) ) );
		$id         = wp_unique_id( 'alh3d-' );
		$has_poster = ! empty( $model['posterUrl'] ) && false === strpos( $model['posterUrl'], 'model-placeholder.png' );
		ob_start();
		?>
		<section class="alh3d-viewer" data-alh3d="<?php echo esc_attr( wp_json_encode( $config ) ); ?>" style="--alh3d-background:<?php echo esc_attr( $background ); ?>;--alh3d-height:<?php echo esc_attr( (string) $height ); ?>px" aria-label="<?php echo esc_attr( $model['title'] ); ?>">
			<div class="alh3d-stage">
				<img class="alh3d-poster" 
				<?php
				if ( $has_poster ) {
					?>
					src="<?php echo esc_url( $model['posterUrl'] ); ?>"
					<?php
				} else {
					echo 'hidden'; }
				?>
				alt="<?php echo esc_attr( $model['title'] ); ?>" width="800" height="800" loading="lazy" decoding="async" />
				<p class="alh3d-cover-fallback" <?php echo $has_poster ? 'hidden' : ''; ?>><?php esc_html_e( 'No cover image is available. Open 3D to explore the model.', 'alharthiweb-3d-product-viewer' ); ?></p><div class="alh3d-mount"></div>
				<button type="button" class="alh3d-open" aria-describedby="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'View in 3D', 'alharthiweb-3d-product-viewer' ); ?></button>
				<div class="alh3d-controls" hidden>
					<button type="button" data-alh3d-zoom="in" aria-label="<?php esc_attr_e( 'Zoom in', 'alharthiweb-3d-product-viewer' ); ?>">+</button>
					<button type="button" data-alh3d-zoom="out" aria-label="<?php esc_attr_e( 'Zoom out', 'alharthiweb-3d-product-viewer' ); ?>">−</button>
					<button type="button" class="alh3d-reset"><?php esc_html_e( 'Reset view', 'alharthiweb-3d-product-viewer' ); ?></button>
					<button type="button" class="alh3d-close"><?php esc_html_e( 'Back to image', 'alharthiweb-3d-product-viewer' ); ?></button>
				</div>
			</div>
			<p class="alh3d-status" id="<?php echo esc_attr( $id ); ?>" role="status"><?php echo esc_html( apply_filters( 'alh3d_viewer_status', __( '3D loads only when you choose to view it.', 'alharthiweb-3d-product-viewer' ), $model ) ); ?></p>
		</section>
		<?php
		return ob_get_clean();
	}
}
