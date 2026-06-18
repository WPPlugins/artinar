<?php
/**
 * Plugin Name: ArtInAR – 2D to 3D Art
 * Description: Convert 2D paintings into realistic 3D canvas models that customers can preview on their wall in Augmented Reality.
 * Version: 1.3
 * Author: Roesware
 * Author URI: https://roesware.nl
 * License: GPL-2.0-or-later
 * Text Domain: artinar
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 10.5
 *
 * @package ArtInAR
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ARTINAR_VERSION', '1.3' );
define( 'ARTINAR_FILE', __FILE__ );
define( 'ARTINAR_DIR', plugin_dir_path( __FILE__ ) );

// Robust URL detection so assets also load when the plugin is included from a theme folder.
// (e.g. get_stylesheet_directory().'/art-in-ar/').
// Compute inside a self-invoking closure to avoid creating global variables (WPCS compliant).
define(
	'ARTINAR_URL',
	( static function () {
		$base_url = plugin_dir_url( __FILE__ );
		try {
			$dir_normalized = wp_normalize_path( ARTINAR_DIR );
			$stylesheet_dir = wp_normalize_path( get_stylesheet_directory() );
			$template_dir   = wp_normalize_path( get_template_directory() );

			if ( strpos( $dir_normalized, $stylesheet_dir ) === 0 ) {
				$rel      = ltrim( str_replace( $stylesheet_dir, '', $dir_normalized ), '/' );
				$base_url = trailingslashit( get_stylesheet_directory_uri() . '/' . $rel );
			} elseif ( strpos( $dir_normalized, $template_dir ) === 0 ) {
				$rel      = ltrim( str_replace( $template_dir, '', $dir_normalized ), '/' );
				$base_url = trailingslashit( get_template_directory_uri() . '/' . $rel );
			}
		} catch ( \Throwable $e ) {
			// Fall back silently to plugin_dir_url when any of the above fails.
			unset( $e );
		}

		return $base_url;
	} )()
);

// Autoload/Includes.
require_once ARTINAR_DIR . 'includes/class-plugin.php';

// Bootstrap.
add_action(
	'plugins_loaded',
	static function () {
		// Since WordPress 4.6, translations for plugins hosted on WordPress.org
		// are loaded automatically. Explicit calls to load_plugin_textdomain()
		// are discouraged and unnecessary for the primary text domain.
		\ArtInAR\Plugin::instance();
	}
);

// WooCommerce 10+ compat: declare compatibility for HPOS and Blocks.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

register_activation_hook(
	__FILE__,
	static function () {
		// Set default options if they do not exist yet.
		$defaults = array(
			'glb_meta_key'  => 'art_in_ar_glb_url',
			'usdz_meta_key' => 'art_in_ar_usdz_url',
			'button_text'   => __( 'View on your wall', 'artinar' ),
			'fallback_text' => __( 'For the best experience, view this product in 3D on your phone.', 'artinar' ),
			'enable_hook'   => 1,
			'hook_position' => 'woocommerce_before_add_to_cart_button',
			// QR fallback defaults.
			'enable_qr'     => 0,
			'qr_title'      => __( 'See this artwork on your own wall', 'artinar' ),
			'qr_note'       => __( 'Scan the code with your phone to view it in your room.', 'artinar' ),
		);
		foreach ( $defaults as $k => $v ) {
			if ( get_option( 'artinar_' . $k, null ) === null ) {
				add_option( 'artinar_' . $k, $v );
			}
		}
	}
);
