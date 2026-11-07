<?php
/**
 * Edition component for local 3D models.
 *
 * @package Alharthi3D
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
define( 'ALH3D_EDITION', alh3d_fs()->is_premium() ? 'pro' : 'free' );
