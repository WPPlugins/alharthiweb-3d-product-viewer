<?php
/**
 * Elementor component for local 3D models.
 *
 * @package Alharthi3D
 */

namespace Alharthi\Viewer3D;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/** Preserves the original Elementor widget and settings. */
class Elementor_Widget extends \Elementor\Widget_Base {
	/**
	 * Return the preserved legacy Elementor widget identifier.
	 */
	public function get_name() {
		return 'wpplugo_3d_viewer'; }
	/**
	 * Return the translated widget title.
	 */
	public function get_title() {
		return __( '3D Viewer — legacy', 'alharthiweb-3d-product-viewer' ); }
	/**
	 * Return the local Elementor icon identifier.
	 */
	public function get_icon() {
		return 'eicon-gallery-grid'; }
	/**
	 * Return the existing Elementor widget category.
	 */
	public function get_categories() {
		return array( 'general' ); }
	/**
	 * Register backward-compatible Elementor controls.
	 */
	protected function register_controls() {
		$this->start_controls_section(
			'section_model',
			array(
				'label' => __( '3D model', 'alharthiweb-3d-product-viewer' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$options        = Legacy::files();
		$default_option = '';
		$this->add_control(
			'model_url',
			array(
				'label'       => __( 'Select legacy model', 'alharthiweb-3d-product-viewer' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'options'     => $options,
				'default'     => $default_option,
				'description' => __( 'Existing local files from the earlier version. Use a Shortcode widget for models saved in the new library.', 'alharthiweb-3d-product-viewer' ),
			)
		);

		$this->add_control(
			'viewer_width',
			array(
				'label'       => __( 'Width', 'alharthiweb-3d-product-viewer' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '100%',
				'description' => __( 'Any CSS width value (e.g. 100%, 400px).', 'alharthiweb-3d-product-viewer' ),
			)
		);

		$this->add_control(
			'viewer_height',
			array(
				'label'       => __( 'Height', 'alharthiweb-3d-product-viewer' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '400px',
				'description' => __( 'Any CSS height value (e.g. 400px, 60vh).', 'alharthiweb-3d-product-viewer' ),
			)
		);

		$this->add_control(
			'frame_border_width',
			array(
				'label'   => __( 'Frame Border Width (px)', 'alharthiweb-3d-product-viewer' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'min'     => 0,
				'max'     => 50,
				'step'    => 1,
				'default' => 0,
			)
		);

		$this->add_control(
			'frame_border_color',
			array(
				'label'   => __( 'Frame Border Color', 'alharthiweb-3d-product-viewer' ),
				'type'    => \Elementor\Controls_Manager::COLOR,
				'default' => '#cccccc',
			)
		);

		$this->add_control(
			'frame_border_radius',
			array(
				'label'   => __( 'Frame Border Radius (px)', 'alharthiweb-3d-product-viewer' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'min'     => 0,
				'max'     => 100,
				'step'    => 1,
				'default' => 10,
			)
		);

		$this->add_control(
			'frame_tilt',
			array(
				'label'       => __( 'Frame Tilt (deg)', 'alharthiweb-3d-product-viewer' ),
				'type'        => \Elementor\Controls_Manager::SLIDER,
				'size_units'  => array( 'deg' ),
				'range'       => array(
					'deg' => array(
						'min'  => -45,
						'max'  => 45,
						'step' => 1,
					),
				),
				'default'     => array(
					'size' => 0,
					'unit' => 'deg',
				),
				'description' => __( 'Rotate the 3D frame to give it a tilted look.', 'alharthiweb-3d-product-viewer' ),
			)
		);

		$this->end_controls_section();

		// Style: Background controls.
		$this->start_controls_section(
			'section_style_background',
			array(
				'label' => __( 'Background', 'alharthiweb-3d-product-viewer' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'bg_type',
			array(
				'label'   => __( 'Background Type', 'alharthiweb-3d-product-viewer' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => array(
					'color'       => __( 'Color', 'alharthiweb-3d-product-viewer' ),
					'image'       => __( 'Image', 'alharthiweb-3d-product-viewer' ),
					'transparent' => __( 'Transparent', 'alharthiweb-3d-product-viewer' ),
				),
				'default' => 'color',
			)
		);

		$this->add_control(
			'bg_color',
			array(
				'label'     => __( 'Background Color', 'alharthiweb-3d-product-viewer' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#f5f5f5',
				'condition' => array( 'bg_type' => 'color' ),
			)
		);

		$this->add_control(
			'bg_image',
			array(
				'label'     => __( 'Background Image', 'alharthiweb-3d-product-viewer' ),
				'type'      => \Elementor\Controls_Manager::MEDIA,
				'default'   => array(),
				'condition' => array( 'bg_type' => 'image' ),
			)
		);

		$this->add_control(
			'bg_image_size',
			array(
				'label'     => __( 'Image Size', 'alharthiweb-3d-product-viewer' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'options'   => array(
					'cover'   => __( 'Cover', 'alharthiweb-3d-product-viewer' ),
					'contain' => __( 'Contain', 'alharthiweb-3d-product-viewer' ),
					'auto'    => __( 'Auto', 'alharthiweb-3d-product-viewer' ),
				),
				'default'   => 'cover',
				'condition' => array( 'bg_type' => 'image' ),
			)
		);

		$this->add_control(
			'bg_image_position',
			array(
				'label'     => __( 'Image Position', 'alharthiweb-3d-product-viewer' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'options'   => array(
					'center center' => __( 'Center Center', 'alharthiweb-3d-product-viewer' ),
					'center top'    => __( 'Center Top', 'alharthiweb-3d-product-viewer' ),
					'center bottom' => __( 'Center Bottom', 'alharthiweb-3d-product-viewer' ),
					'left center'   => __( 'Left Center', 'alharthiweb-3d-product-viewer' ),
					'right center'  => __( 'Right Center', 'alharthiweb-3d-product-viewer' ),
				),
				'default'   => 'center center',
				'condition' => array( 'bg_type' => 'image' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Render escaped viewer markup while preserving saved presentation settings.
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		$url      = Legacy::resolve( $settings['model_url'] ?? '' );
		if ( ! $url ) {
			return; }
		$model               = Models::demo();
		$model['url']        = $url;
		$model['posterUrl']  = ALH3D_URL . 'assets/demo/model-placeholder.png';
		$model['height']     = min( 900, max( 240, absint( $settings['viewer_height'] ?? 400 ) ) );
		$model['background'] = Files::color( $settings['bg_color'] ?? '', '#f5f5f5' );
		if ( in_array( $settings['bg_type'] ?? '', array( 'image', 'transparent' ), true ) ) {
			$model['background'] = 'transparent'; }
		$radius = min( 100, max( 0, (int) ( $settings['frame_border_radius'] ?? 10 ) ) );
		$border = min( 50, max( 0, (int) ( $settings['frame_border_width'] ?? 0 ) ) );
		$color  = Files::color( $settings['frame_border_color'] ?? '', '#cccccc' );
		$tilt   = min( 45, max( -45, (float) ( $settings['frame_tilt']['size'] ?? 0 ) ) );
		$style  = 'max-width:100%;border:' . $border . 'px solid ' . $color . ';border-radius:' . $radius . 'px;transform:rotate(' . $tilt . 'deg);';
		$width  = (string) ( $settings['viewer_width'] ?? '100%' );
		if ( preg_match( '/^(?:[1-9][0-9]{0,3}px|(?:100|[1-9][0-9]?)%)$/', $width ) ) {
			$style .= 'width:' . $width . ';'; }
		if ( 'image' === ( $settings['bg_type'] ?? '' ) ) {
			$size     = in_array( $settings['bg_image_size'] ?? '', array( 'cover', 'contain', 'auto' ), true ) ? $settings['bg_image_size'] : 'cover';
			$position = in_array( $settings['bg_image_position'] ?? '', array( 'center center', 'center top', 'center bottom', 'left center', 'right center' ), true ) ? $settings['bg_image_position'] : 'center center';
			$style   .= 'background-image:url(' . esc_url_raw( $settings['bg_image']['url'] ?? '' ) . ');background-size:' . $size . ';background-position:' . $position . ';background-repeat:no-repeat;';
		}
		echo '<div class="wpplugo-3d-frame" style="' . esc_attr( $style ) . '">' . Viewer::render( $model ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered fields escaped by Viewer.
	}
}
