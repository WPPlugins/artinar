<?php
/**
 * Plugin Name: AR for WooCommerce – Augmented Reality & 3D Product Viewer for Art (ArtInAR)
 * Description: Convert 2D paintings into realistic 3D canvas models that customers can preview on their wall in Augmented Reality.
 * Version: 1.23
 * Author: Roesware
 * Author URI: https://roesware.nl
 * License: GPL-2.0-or-later
 * Text Domain: artinar
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 11.3
 *
 * @package ArtInAR
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ARTINAR_VERSION', '1.23' );
define( 'ARTINAR_FILE', __FILE__ );
define( 'ARTINAR_DIR', plugin_dir_path( __FILE__ ) );

/**
 * How many artworks the free plan covers.
 *
 * Only used in the wizard copy shown before a store is connected — after that the
 * real limit comes from the platform's status endpoint. It lives in a constant so
 * the number appears in the translated strings as a placeholder: changing the free
 * plan then costs one edit instead of a translation round in fourteen files.
 *
 * Must match PLAN_DEMO_MAX_PRODUCTS on the platform.
 */
define( 'ARTINAR_FREE_LIMIT', 3 );

// Base URL of the ArtInAR (Wall) back-end. Override in wp-config.php if needed.
if ( ! defined( 'ARTINAR_API_BASE' ) ) {
	define( 'ARTINAR_API_BASE', 'https://artinar.app' );
}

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
require_once ARTINAR_DIR . 'includes/class-setup-wizard.php';
require_once ARTINAR_DIR . 'includes/class-product-status.php';
require_once ARTINAR_DIR . 'includes/class-source-image.php';
require_once ARTINAR_DIR . 'includes/class-review-request.php';
require_once ARTINAR_DIR . 'includes/class-first-model.php';

// Bootstrap.
add_action(
	'plugins_loaded',
	static function () {
		\ArtInAR\Plugin::instance();

		if ( is_admin() ) {
			\ArtInAR\Setup_Wizard::instance();
			\ArtInAR\Product_Status::instance();
			\ArtInAR\Source_Image::instance();
			\ArtInAR\Review_Request::instance();
			\ArtInAR\First_Model::instance();
		}
	}
);

// Load bundled translations. Required for self-hosted installs and WP 5.8+;
// hooked on init to avoid loading the text domain too early (WP 6.7+).
add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'artinar', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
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
		//
		// The merchant-facing texts are deliberately absent here. Activation runs
		// before this plugin's own text domain is loaded, so a translated default
		// would be stored in English; and any stored string keeps the language it
		// was saved in, leaving a shop that switches its site language with the old
		// wording. Those texts fall back to their translation on every read instead
		// (see Plugin::text_option), and the settings screen shows that default as
		// the field's placeholder.
		$defaults = array(
			'preview_meta_key' => 'art_in_ar_preview_url',
			'enable_hook'      => 1,
			'hook_position'    => 'woocommerce_before_add_to_cart_button',
			'enable_qr'        => 1,
		);
		foreach ( $defaults as $k => $v ) {
			if ( get_option( 'artinar_' . $k, null ) === null ) {
				add_option( 'artinar_' . $k, $v );
			}
		}

		// Trigger the one-time setup wizard redirect on the next admin page load.
		set_transient( 'artinar_activation_redirect', 1, 60 );
	}
);

// Add a "Setup" link on the Plugins screen.
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		$setup = '<a href="' . esc_url( admin_url( 'options-general.php?page=artinar-setup' ) ) . '">' . esc_html__( 'Setup', 'artinar' ) . '</a>';
		array_unshift( $links, $setup );
		return $links;
	}
);
