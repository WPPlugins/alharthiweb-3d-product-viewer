<?php
/**
 * Admin component for local 3D models.
 *
 * @package Alharthi3D
 */

namespace Alharthi\Viewer3D;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/** Provides the administrator model-library workflow. */
final class Admin {
	/**
	 * Register the component hooks without modifying saved content.
	 */
	public static function boot() {
		add_action(
			'admin_menu',
			static function () {
				add_menu_page( __( '3D Model Library', 'alharthiweb-3d-product-viewer' ), __( '3D Models', 'alharthiweb-3d-product-viewer' ), 'manage_options', 'wpplugo-3d-viewer', array( __CLASS__, 'page' ), 'dashicons-format-image', 58 );
			}
		);
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter(
			'plugin_action_links_' . plugin_basename( ALH3D_FILE ),
			static function ( $links ) {
				array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=wpplugo-3d-viewer' ) ) . '">' . esc_html__( 'Model library', 'alharthiweb-3d-product-viewer' ) . '</a>' );
				return $links;
			}
		);
	}
	/**
	 * Enqueue local assets only on the relevant editor screen.
	 *
	 * @param string $hook WordPress admin screen hook.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_wpplugo-3d-viewer' !== $hook ) {
			return; }
		Viewer::assets();
		wp_enqueue_media();
		wp_enqueue_style( 'alh3d-admin', ALH3D_URL . 'assets/admin.css', array( 'alh3d-viewer' ), ALH3D_VERSION );
		wp_enqueue_script( 'alh3d-admin', ALH3D_URL . 'assets/admin.js', array( 'alh3d-viewer' ), ALH3D_VERSION, true );
		wp_localize_script(
			'alh3d-admin',
			'alh3dAdmin',
			array(
				'api'    => rest_url( 'alharthi-3d/v1/' ),
				'nonce'  => wp_create_nonce( 'wp_rest' ),
				'demo'   => Models::demo(),
				'pages'  => Models::listing()['pages'],
				'models' => Models::listing()['models'],
				'text'   => array(
					'capture'       => __( 'Creating a cover from this model.', 'alharthiweb-3d-product-viewer' ),
					'captured'      => __( 'Model cover created. Save the model to keep it.', 'alharthiweb-3d-product-viewer' ),
					'captureFailed' => __( 'The cover could not be created. Open 3D and try Capture cover, or choose a poster image.', 'alharthiweb-3d-product-viewer' ),
					'more'          => __( 'Load more models', 'alharthiweb-3d-product-viewer' ),
					'saved'         => __( 'Saved. Your shortcode is ready to copy.', 'alharthiweb-3d-product-viewer' ),
					'saving'        => __( 'Saving model...', 'alharthiweb-3d-product-viewer' ),
					'uploading'     => __( 'Checking and importing the model.', 'alharthiweb-3d-product-viewer' ),
					'uploaded'      => __( 'File checked. Preview it, then save your model.', 'alharthiweb-3d-product-viewer' ),
					'error'         => __( 'The request could not finish. Your saved models are unchanged. Check your connection and try again.', 'alharthiweb-3d-product-viewer' ),
					'copied'        => __( 'Shortcode copied.', 'alharthiweb-3d-product-viewer' ),
					'manual'        => __( 'Copy was blocked. The shortcode is selected; use Copy on your device.', 'alharthiweb-3d-product-viewer' ),
					'poster'        => __( 'Choose a poster image', 'alharthiweb-3d-product-viewer' ),
					'usePoster'     => __( 'Use this image', 'alharthiweb-3d-product-viewer' ),
					'sample'        => __( 'Studio Camera', 'alharthiweb-3d-product-viewer' ),
					'empty'         => __( 'Your saved models will appear here. Start with the sample or upload your GLB.', 'alharthiweb-3d-product-viewer' ),
					'edit'          => __( 'Edit', 'alharthiweb-3d-product-viewer' ),
					'new'           => __( 'New model', 'alharthiweb-3d-product-viewer' ),
					'large'         => __( 'This file exceeds 20 MB. Export a smaller GLB for a faster mobile experience.', 'alharthiweb-3d-product-viewer' ),
					'format'        => __( 'Choose GLB, embedded GLTF or GLTF with resources in ZIP. A photograph is not a 3D model.', 'alharthiweb-3d-product-viewer' ),
				),
			)
		);
	}
	/**
	 * Render the administrator model library and live preview.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return; }
        if ( More_Plugins::selected() ) {
            More_Plugins::render();
            return;
        }
		?>
		<div class="wrap alh3d-admin" lang="en">
			<header class="alh3d-header"><div><span class="alh3d-eyebrow"><?php esc_html_e( 'ALHARTHIWEB - 3D MODEL LIBRARY', 'alharthiweb-3d-product-viewer' ); ?></span><h1><?php esc_html_e( 'Make your product explorable.', 'alharthiweb-3d-product-viewer' ); ?></h1><p><?php esc_html_e( 'Choose a sample or upload GLB / GLTF. Preview, save, and copy your shortcode.', 'alharthiweb-3d-product-viewer' ); ?></p></div><span class="alh3d-edition"><?php echo 'pro' === ALH3D_EDITION ? esc_html__( 'Pro', 'alharthiweb-3d-product-viewer' ) : esc_html__( 'Free', 'alharthiweb-3d-product-viewer' ); ?></span></header>
			<?php More_Plugins::link(); ?>
			<?php do_action( 'alh3d_license_panel' ); ?>
			<div class="alh3d-workbench">
				<section class="alh3d-editor"><h2 id="alh3d-editor-title"><?php esc_html_e( 'New model', 'alharthiweb-3d-product-viewer' ); ?></h2>
					<div class="alh3d-source-actions"><button class="button button-primary" id="alh3d-sample" type="button"><?php esc_html_e( 'Use ready sample', 'alharthiweb-3d-product-viewer' ); ?></button><button class="button" id="alh3d-upload-button" type="button"><?php esc_html_e( 'Upload model', 'alharthiweb-3d-product-viewer' ); ?></button><input id="alh3d-upload" type="file" accept=".glb,.gltf,.zip" /></div>
					<p class="description"><?php esc_html_e( 'GLB, embedded GLTF, or GLTF + resources in ZIP. Up to 20 MB total; PNG/JPEG textures. No account required.', 'alharthiweb-3d-product-viewer' ); ?></p>
					<form id="alh3d-form">
						<label for="alh3d-title"><?php esc_html_e( 'Model name', 'alharthiweb-3d-product-viewer' ); ?></label><input id="alh3d-title" name="title" type="text" maxlength="160" required value="<?php esc_attr_e( 'Studio Camera', 'alharthiweb-3d-product-viewer' ); ?>" />
						<div class="alh3d-field-pair"><div><label for="alh3d-background"><?php esc_html_e( 'Background', 'alharthiweb-3d-product-viewer' ); ?></label><input id="alh3d-background" type="color" value="#edf3f1" /></div><div><label for="alh3d-height"><?php esc_html_e( 'Viewer height', 'alharthiweb-3d-product-viewer' ); ?></label><input id="alh3d-height" type="text" inputmode="numeric" pattern="-?[0-9]+" dir="ltr" lang="en" min="240" max="900" value="440" /></div></div>
						<div class="alh3d-poster-actions"><button type="button" class="button" id="alh3d-poster"><?php esc_html_e( 'Choose poster image', 'alharthiweb-3d-product-viewer' ); ?></button><button type="button" class="button" id="alh3d-capture"><?php esc_html_e( 'Capture cover', 'alharthiweb-3d-product-viewer' ); ?></button><span id="alh3d-poster-name"><?php esc_html_e( 'Sample poster included', 'alharthiweb-3d-product-viewer' ); ?></span></div>
						<label class="alh3d-check"><input id="alh3d-rotate" type="checkbox" /><?php esc_html_e( 'Rotate automatically after opening 3D', 'alharthiweb-3d-product-viewer' ); ?></label>
						<?php do_action( 'alh3d_model_editor_fields' ); ?>
						<button class="button button-primary button-hero" id="alh3d-save" type="submit"><?php esc_html_e( 'Save model', 'alharthiweb-3d-product-viewer' ); ?></button><p id="alh3d-message" role="status"></p>
						<div class="alh3d-shortcode"><label for="alh3d-shortcode"><?php esc_html_e( 'Paste into any Shortcode block', 'alharthiweb-3d-product-viewer' ); ?></label><div><input id="alh3d-shortcode" readonly value='[alharthi_3d id="demo"]' dir="ltr" /><button class="button" id="alh3d-copy" type="button"><?php esc_html_e( 'Copy', 'alharthiweb-3d-product-viewer' ); ?></button></div></div>
					</form>
				</section>
				<section class="alh3d-live-preview"><div class="alh3d-preview-heading"><h2><?php esc_html_e( 'Live preview', 'alharthiweb-3d-product-viewer' ); ?></h2><span><?php esc_html_e( 'Same viewer your visitors see', 'alharthiweb-3d-product-viewer' ); ?></span></div><?php echo Viewer::render( Models::demo() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escapes fields. ?><p class="alh3d-tip"><?php esc_html_e( 'Visitors see the image first. The 3D file loads only after they choose View in 3D.', 'alharthiweb-3d-product-viewer' ); ?></p></section>
			</div>
			<section class="alh3d-library"><div class="alh3d-library-heading"><h2><?php esc_html_e( 'Your saved models', 'alharthiweb-3d-product-viewer' ); ?></h2><button class="button" id="alh3d-new" type="button"><?php esc_html_e( 'New model', 'alharthiweb-3d-product-viewer' ); ?></button></div><div id="alh3d-models"></div></section>
			<?php Legacy::management(); ?><details class="alh3d-help"><summary><?php esc_html_e( 'Product galleries, file tips & edition information', 'alharthiweb-3d-product-viewer' ); ?></summary>
				<h3><?php esc_html_e( 'Product gallery', 'alharthiweb-3d-product-viewer' ); ?> <span class="alh3d-pro-label">PRO</span></h3><p><?php esc_html_e( 'Use Add 3D beside Product image or Product gallery. Choose a saved model or upload one; choose first, second or last position, and an optional thumbnail 3D label and color. Update the product to save. Normal images remain unchanged.', 'alharthiweb-3d-product-viewer' ); ?></p>
				<?php
				if ( 'free' === ALH3D_EDITION ) {
					?>
					<p><?php esc_html_e( 'New product assignments and camera presets require the separate Pro edition. Install the separate Pro ZIP and use License & Account to activate your purchase.', 'alharthiweb-3d-product-viewer' ); ?></p><?php } ?>
				<p><?php esc_html_e( 'Classic WooCommerce galleries are the initial integration. Block galleries and custom Theme Builder galleries are not claimed compatible. The shortcode remains available independently.', 'alharthiweb-3d-product-viewer' ); ?></p>
				<h3><?php esc_html_e( 'Preparing a model', 'alharthiweb-3d-product-viewer' ); ?></h3><p><?php esc_html_e( 'Upload GLB, embedded GLTF, or a ZIP containing one GLTF and its BIN / PNG / JPEG resources. ZIP requires PHP ZipArchive. GLTF JSON is limited to 2 MB; all extracted resources together are limited to 20 MB. Keep textures at 4096 pixels or less per side and prefer a small model for phones. Compressed Draco, Meshopt and KTX2 assets are not supported in this build. The viewer does not convert photographs into 3D.', 'alharthiweb-3d-product-viewer' ); ?></p>
				<p><?php esc_html_e( 'The Studio Camera is an original, locally bundled CC0 demonstration model. It is not a real store product and creates no public pages.', 'alharthiweb-3d-product-viewer' ); ?></p>
				<h3><?php esc_html_e( 'License & account', 'alharthiweb-3d-product-viewer' ); ?></h3><p><?php esc_html_e( 'Free needs no account or license. After purchase, install the Pro ZIP from your purchase email, then open License & Account here to activate it. Deactivate the other edition first; your saved models and product images are retained.', 'alharthiweb-3d-product-viewer' ); ?></p>
				<p><?php esc_html_e( 'Deactivation preserves model records and files. Free retains shortcode models and all saved data. Product gallery integration and camera presets are in the separate Pro package; installing Pro restores saved placements.', 'alharthiweb-3d-product-viewer' ); ?></p>
			</details>
		</div>
		<?php
	}
}
