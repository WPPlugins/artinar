<?php
/**
 * Plugin main class file.
 *
 * @package ArtInAR
 */

namespace ArtInAR;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class.
 */
class Plugin {

	/**
	 * Allowed WooCommerce hooks for button placement.
	 *
	 * @var string[]
	 */
	private const ALLOWED_HOOKS = array(
		'woocommerce_before_add_to_cart_button',
		'woocommerce_after_add_to_cart_button',
		'woocommerce_single_product_summary',
	);

	/**
	 * Allowed button styles.
	 *
	 * @var string[]
	 */
	private const BUTTON_STYLES = array( 'theme', 'filled', 'outline' );

	/**
	 * Allowed button widths.
	 *
	 * @var string[]
	 */
	private const BUTTON_WIDTHS = array( 'full', 'auto' );

	/**
	 * Allowed QR module shapes. Each maps to a set of qr-code-styling types in the front-end.
	 *
	 * @var string[]
	 */
	private const QR_STYLES = array( 'rounded', 'square', 'dots', 'classy' );

	/**
	 * Bounds for the displayed QR size, in CSS pixels.
	 *
	 * Below the minimum a phone camera struggles; above the maximum the code
	 * pushes the Add to cart button off the screen on smaller desktops.
	 */
	private const QR_SIZE_MIN     = 120;
	private const QR_SIZE_MAX     = 400;
	private const QR_SIZE_DEFAULT = 150;

	/**
	 * Allowed card layouts. "auto" keeps the responsive behaviour: stacked on a
	 * narrow screen, side by side from 600px up.
	 *
	 * @var string[]
	 */
	private const QR_LAYOUTS = array( 'auto', 'stacked', 'row' );

	/**
	 * Allowed alignments for the card's contents. "auto" follows the layout.
	 *
	 * @var string[]
	 */
	private const QR_ALIGNMENTS = array( 'auto', 'start', 'center', 'end' );

	/**
	 * Bounds for the card's corner radius, in CSS pixels. Zero is a valid
	 * choice — a hard-edged card — so the minimum has to stay reachable.
	 */
	private const QR_RADIUS_MIN     = 0;
	private const QR_RADIUS_MAX     = 32;
	private const QR_RADIUS_DEFAULT = 12;

	/**
	 * Contrast ratio below which a QR code becomes unreliable to scan.
	 *
	 * Phone cameras cope with less than the 4.5 that text needs, but below this
	 * the code stops resolving under shop lighting.
	 */
	private const QR_CONTRAST_MIN = 4.0;

	/**
	 * Map of resolved settings keys to the data attribute carrying a per-instance override.
	 *
	 * Only settings that differ from the site-wide value are written to the markup,
	 * so a plain [art_in_ar_buttons] keeps producing the same HTML as before.
	 *
	 * @var array<string, string>
	 */
	private const SETTING_ATTRIBUTES = array(
		'buttonText'       => 'data-text',
		'fallbackText'     => 'data-fallback',
		'enableQR'         => 'data-qr',
		'qrTitle'          => 'data-qr-title',
		'qrNote'           => 'data-qr-note',
		'qrColor'          => 'data-qr-color',
		'qrBackground'     => 'data-qr-bg',
		'qrSize'           => 'data-qr-size',
		'qrStyle'          => 'data-qr-style',
		'qrLogo'           => 'data-qr-logo',

		'qrCornerColor'    => 'data-qr-corner-color',
		'qrGradient'       => 'data-qr-gradient',
		'qrCardBackground' => 'data-qr-card-bg',
		'qrCardText'       => 'data-qr-card-text',
		'qrCardBorder'     => 'data-qr-card-border',
		'qrCardRadius'     => 'data-qr-card-radius',
		'qrCardShadow'     => 'data-qr-card-shadow',
		'qrPulse'          => 'data-qr-pulse',
		'qrLayout'         => 'data-qr-layout',
		'qrAlign'          => 'data-qr-align',
		'desktopButton'    => 'data-desktop-button',
		'mobileQR'         => 'data-mobile-qr',

		'buttonStyle'      => 'data-style',
		'buttonWidth'      => 'data-width',
		'accentColor'      => 'data-color',
		'showIcon'         => 'data-icon',
	);

	/**
	 * Instance of this class.
	 *
	 * @var self
	 */
	private static $instance;

	/**
	 * Get the instance of this class.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Prevent cloning of the singleton.
	 */
	private function __clone() {}

	/**
	 * Prevent unserializing of the singleton.
	 *
	 * @throws \LogicException Always.
	 */
	public function __wakeup() {
		throw new \LogicException( 'Cannot unserialize singleton.' );
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		// Frontend.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		// Hook position is configurable; validate against allowlist on read.
		if ( 1 === (int) get_option( 'artinar_enable_hook', 1 ) ) {
			$hook = (string) get_option( 'artinar_hook_position', 'woocommerce_before_add_to_cart_button' );
			if ( in_array( $hook, self::ALLOWED_HOOKS, true ) ) {
				add_action( $hook, array( $this, 'render_buttons' ) );
			}
		}

		// Shortcode.
		add_shortcode( 'art_in_ar_buttons', array( $this, 'shortcode' ) );

		// Admin settings.
		if ( is_admin() ) {
			add_action( 'admin_init', array( $this, 'register_settings' ) );
			add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		}
	}

	/**
	 * Enqueue assets on single product pages.
	 *
	 * Placements outside the product page (the shortcode) enqueue on demand while
	 * rendering, so this only has to cover the automatic hook placement.
	 *
	 * @return void
	 */
	public function enqueue_assets(): void {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}

		$product = $this->resolve_product();
		if ( ! $product instanceof \WC_Product ) {
			return;
		}

		// Nothing to show without a model, so don't cost the shop a single byte.
		if ( '' === $this->preview_url( $product ) && ! $this->variation_previews( $product ) ) {
			return;
		}

		$this->enqueue(
			1 === (int) get_option( 'artinar_enable_qr', 1 )
			|| 1 === (int) get_option( 'artinar_mobile_qr', 0 )
		);
	}

	/**
	 * Register and enqueue the front-end assets.
	 *
	 * Safe to call repeatedly and at any point up to wp_footer; the script is
	 * printed in the footer, so a shortcode rendered inside the content still
	 * gets its assets.
	 *
	 * @param bool $with_qr Whether this page needs the QR code library.
	 * @return void
	 */
	private function enqueue( bool $with_qr ): void {
		if ( ! wp_script_is( 'artinar-js', 'registered' ) ) {
			$deps = array();

			if ( $with_qr ) {
				wp_register_script(
					'qr-code-styling',
					ARTINAR_URL . 'assets/js/qr-code-styling.min.js',
					array(),
					'1.9.2',
					true
				);
				$deps[] = 'qr-code-styling';
			}

			wp_register_script(
				'artinar-js',
				ARTINAR_URL . 'assets/js/artinar.js',
				$deps,
				ARTINAR_VERSION,
				true
			);

			wp_localize_script( 'artinar-js', 'artinar', $this->js_settings() );
		}

		wp_enqueue_style( 'artinar-css', ARTINAR_URL . 'assets/css/artinar.css', array(), ARTINAR_VERSION );
		wp_enqueue_script( 'artinar-js' );

		// A single instance may switch the QR on while the site-wide setting is off.
		// The library is then a sibling instead of a dependency; both are footer
		// scripts and the front-end only touches QRCodeStyling on DOMContentLoaded,
		// so it is loaded in time either way.
		if ( $with_qr && ! wp_script_is( 'qr-code-styling', 'enqueued' ) ) {
			if ( ! wp_script_is( 'qr-code-styling', 'registered' ) ) {
				wp_register_script( 'qr-code-styling', ARTINAR_URL . 'assets/js/qr-code-styling.min.js', array(), '1.9.2', true );
			}
			wp_enqueue_script( 'qr-code-styling' );
		}
	}

	/**
	 * The site-wide settings, as handed to the front-end.
	 *
	 * @return array<string, mixed>
	 */
	private function js_settings(): array {
		return array(
			'buttonText'       => self::text_option( 'artinar_button_text', __( 'View on your wall', 'artinar' ) ),
			'fallbackText'     => self::text_option( 'artinar_fallback_text', __( 'For the best experience, view this product in 3D on your phone.', 'artinar' ) ),
			'enableQR'         => 1 === (int) get_option( 'artinar_enable_qr', 1 ),
			'qrTitle'          => self::text_option( 'artinar_qr_title', __( 'See this artwork on your own wall', 'artinar' ) ),
			'qrNote'           => self::text_option( 'artinar_qr_note', __( 'Scan the code with your phone to view it in your room.', 'artinar' ) ),
			'qrColor'          => $this->sanitize_color( get_option( 'artinar_qr_color', '' ) ),
			'qrBackground'     => $this->sanitize_qr_background( get_option( 'artinar_qr_background', '' ) ),
			'qrSize'           => $this->sanitize_qr_size( get_option( 'artinar_qr_size', self::QR_SIZE_DEFAULT ) ),
			'qrStyle'          => $this->sanitize_qr_style( get_option( 'artinar_qr_style', 'rounded' ) ),
			'qrLogo'           => $this->sanitize_qr_logo( get_option( 'artinar_qr_logo', '' ) ),

			'qrCornerColor'    => $this->sanitize_color( get_option( 'artinar_qr_corner_color', '' ) ),
			'qrGradient'       => $this->sanitize_color( get_option( 'artinar_qr_gradient', '' ) ),
			'qrCardBackground' => $this->sanitize_qr_background( get_option( 'artinar_qr_card_background', '' ) ),
			'qrCardText'       => $this->sanitize_color( get_option( 'artinar_qr_card_text', '' ) ),
			'qrCardBorder'     => $this->sanitize_qr_border( get_option( 'artinar_qr_card_border', '' ) ),
			'qrCardRadius'     => $this->sanitize_qr_radius( get_option( 'artinar_qr_card_radius', self::QR_RADIUS_DEFAULT ) ),
			'qrCardShadow'     => 1 === (int) get_option( 'artinar_qr_card_shadow', 1 ),
			'qrPulse'          => 1 === (int) get_option( 'artinar_qr_pulse', 1 ),
			'qrLayout'         => $this->sanitize_qr_layout( get_option( 'artinar_qr_layout', 'auto' ) ),
			'qrAlign'          => $this->sanitize_qr_align( get_option( 'artinar_qr_align', 'auto' ) ),
			'desktopButton'    => 1 === (int) get_option( 'artinar_desktop_button', 0 ),
			'mobileQR'         => 1 === (int) get_option( 'artinar_mobile_qr', 0 ),
			'buttonStyle'      => $this->sanitize_style( get_option( 'artinar_button_style', 'theme' ) ),
			'buttonWidth'      => $this->sanitize_width( get_option( 'artinar_button_width', 'full' ) ),
			'accentColor'      => $this->sanitize_color( get_option( 'artinar_accent_color', '' ) ),
			'showIcon'         => 1 === (int) get_option( 'artinar_show_icon', 0 ),
		);
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'              => '',
				'product_id'      => '',
				'text'            => '',
				'fallback'        => '',
				'qr'              => '',
				'qr_title'        => '',
				'qr_note'         => '',
				'qr_color'        => '',
				'qr_bg'           => '',
				'qr_size'         => '',
				'qr_style'        => '',
				'qr_logo'         => '',

				'qr_corner_color' => '',
				'qr_gradient'     => '',
				'qr_card_bg'      => '',
				'qr_card_text'    => '',
				'qr_card_border'  => '',
				'qr_card_radius'  => '',
				'qr_card_shadow'  => '',
				'qr_pulse'        => '',
				'qr_layout'       => '',
				'qr_align'        => '',
				'desktop_button'  => '',
				'mobile_qr'       => '',

				'style'           => '',
				'color'           => '',
				'width'           => '',
				'icon'            => '',
				'class'           => '',
			),
			is_array( $atts ) ? $atts : array(),
			'art_in_ar_buttons'
		);

		$overrides = array(
			'buttonText'       => '' !== $atts['text'] ? sanitize_text_field( $atts['text'] ) : null,
			'fallbackText'     => '' !== $atts['fallback'] ? sanitize_text_field( $atts['fallback'] ) : null,
			'enableQR'         => self::to_bool( $atts['qr'] ),
			'qrTitle'          => '' !== $atts['qr_title'] ? sanitize_text_field( $atts['qr_title'] ) : null,
			'qrNote'           => '' !== $atts['qr_note'] ? sanitize_text_field( $atts['qr_note'] ) : null,
			'qrColor'          => '' !== $atts['qr_color'] ? $this->sanitize_color( $atts['qr_color'] ) : null,
			'qrBackground'     => '' !== $atts['qr_bg'] ? $this->sanitize_qr_background( $atts['qr_bg'] ) : null,
			'qrSize'           => '' !== $atts['qr_size'] ? $this->sanitize_qr_size( $atts['qr_size'] ) : null,
			'qrStyle'          => '' !== $atts['qr_style'] ? $this->sanitize_qr_style( $atts['qr_style'] ) : null,
			'qrLogo'           => '' !== $atts['qr_logo'] ? $this->sanitize_qr_logo( $atts['qr_logo'] ) : null,

			'qrCornerColor'    => '' !== $atts['qr_corner_color'] ? $this->sanitize_color( $atts['qr_corner_color'] ) : null,
			'qrGradient'       => '' !== $atts['qr_gradient'] ? $this->sanitize_color( $atts['qr_gradient'] ) : null,
			'qrCardBackground' => '' !== $atts['qr_card_bg'] ? $this->sanitize_qr_background( $atts['qr_card_bg'] ) : null,
			'qrCardText'       => '' !== $atts['qr_card_text'] ? $this->sanitize_color( $atts['qr_card_text'] ) : null,
			'qrCardBorder'     => '' !== $atts['qr_card_border'] ? $this->sanitize_qr_border( $atts['qr_card_border'] ) : null,
			'qrCardRadius'     => '' !== $atts['qr_card_radius'] ? $this->sanitize_qr_radius( $atts['qr_card_radius'] ) : null,
			'qrCardShadow'     => self::to_bool( $atts['qr_card_shadow'] ),
			'qrPulse'          => self::to_bool( $atts['qr_pulse'] ),
			'qrLayout'         => '' !== $atts['qr_layout'] ? $this->sanitize_qr_layout( $atts['qr_layout'] ) : null,
			'qrAlign'          => '' !== $atts['qr_align'] ? $this->sanitize_qr_align( $atts['qr_align'] ) : null,
			'desktopButton'    => self::to_bool( $atts['desktop_button'] ),
			'mobileQR'         => self::to_bool( $atts['mobile_qr'] ),
			'buttonStyle'      => '' !== $atts['style'] ? $this->sanitize_style( $atts['style'] ) : null,
			'buttonWidth'      => '' !== $atts['width'] ? $this->sanitize_width( $atts['width'] ) : null,
			'accentColor'      => '' !== $atts['color'] ? $this->sanitize_color( $atts['color'] ) : null,
			'showIcon'         => self::to_bool( $atts['icon'] ),
		);

		$product_id = '' !== $atts['product_id'] ? $atts['product_id'] : $atts['id'];

		return $this->get_markup(
			array_filter( $overrides, static fn( $value ) => null !== $value ),
			'' !== $product_id ? absint( $product_id ) : 0,
			self::sanitize_classes( $atts['class'] )
		);
	}

	/**
	 * Render buttons on the configured WooCommerce hook.
	 *
	 * @return void
	 */
	public function render_buttons(): void {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}

		echo wp_kses( $this->get_markup(), self::allowed_html() );
	}

	/**
	 * Get markup.
	 *
	 * @param array<string, mixed> $overrides     Per-instance settings overriding the site-wide ones.
	 * @param int                  $product_id    Explicit product to render for; 0 uses the current one.
	 * @param string               $extra_classes Extra CSS classes for the wrapper.
	 * @return string
	 */
	private function get_markup( array $overrides = array(), int $product_id = 0, string $extra_classes = '' ): string {
		$product = $this->resolve_product( $product_id );
		if ( ! $product instanceof \WC_Product ) {
			return '';
		}

		/**
		 * Filters whether the AR placement renders for this product at all.
		 *
		 * @param bool        $display Whether to render.
		 * @param \WC_Product $product The product being rendered.
		 */
		if ( ! apply_filters( 'artinar_should_display', true, $product ) ) {
			return '';
		}

		$preview_url = $this->preview_url( $product );
		$variations  = $this->variation_previews( $product );

		if ( '' === $preview_url && ! $variations ) {
			return '';
		}

		$defaults = $this->js_settings();
		$settings = array_merge( $defaults, $overrides );

		/**
		 * Filters the button label for a single placement.
		 *
		 * @param string      $text    The label.
		 * @param \WC_Product $product The product being rendered.
		 */
		$settings['buttonText'] = (string) apply_filters( 'artinar_button_text', $settings['buttonText'], $product );

		/**
		 * Filters the fully resolved settings for a single placement.
		 *
		 * @param array<string, mixed> $settings Resolved settings.
		 * @param \WC_Product          $product  The product being rendered.
		 */
		$settings = apply_filters( 'artinar_settings', $settings, $product );

		$this->enqueue( ! empty( $settings['enableQR'] ) || ! empty( $settings['mobileQR'] ) );

		$attributes = array( 'data-preview' => esc_url( $preview_url ) );

		if ( $variations ) {
			$attributes['data-variations'] = esc_attr( self::encode_variations( $variations ) );
		}

		// Only carry what actually deviates from the site-wide settings.
		foreach ( self::SETTING_ATTRIBUTES as $key => $attribute ) {
			$site_wide = $defaults[ $key ] ?? null;
			if ( ! array_key_exists( $key, $settings ) || $site_wide === $settings[ $key ] ) {
				continue;
			}
			$value                    = is_bool( $settings[ $key ] ) ? (int) $settings[ $key ] : $settings[ $key ];
			$attributes[ $attribute ] = esc_attr( (string) $value );
		}

		$rendered = '';
		foreach ( $attributes as $name => $value ) {
			$rendered .= ' ' . $name . '="' . $value . '"';
		}

		$classes = trim( 'art-in-ar-buttons ' . $extra_classes );

		$html  = '<div class="' . esc_attr( $classes ) . '"><div class="art-in-ar-container"' . $rendered . '>';
		$html .= '<p class="art-in-ar-message"></p>';
		$html .= '</div></div>';

		/**
		 * Filters the rendered markup.
		 *
		 * @param string               $html     The markup.
		 * @param \WC_Product          $product  The product being rendered.
		 * @param array<string, mixed> $settings Resolved settings.
		 */
		return (string) apply_filters( 'artinar_markup', $html, $product, $settings );
	}

	/**
	 * The HTML this plugin is allowed to output.
	 *
	 * @return array<string, array<string, bool>>
	 */
	private static function allowed_html(): array {
		$container = array( 'class' => true );
		foreach ( array( 'data-preview', 'data-variations' ) as $attribute ) {
			$container[ $attribute ] = true;
		}
		foreach ( self::SETTING_ATTRIBUTES as $attribute ) {
			$container[ $attribute ] = true;
		}

		return array(
			'div' => $container,
			'p'   => array( 'class' => true ),
		);
	}

	/**
	 * Resolve the product to render for.
	 *
	 * @param int $product_id Explicit product ID, or 0 for the current product.
	 * @return \WC_Product|null
	 */
	private function resolve_product( int $product_id = 0 ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		if ( $product_id > 0 ) {
			$product = wc_get_product( $product_id );
			return $product instanceof \WC_Product ? $product : null;
		}

		global $product;
		if ( $product instanceof \WC_Product ) {
			return $product;
		}

		$resolved = wc_get_product( get_the_ID() );
		return $resolved instanceof \WC_Product ? $resolved : null;
	}

	/**
	 * The preview URL stored for a product.
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	private function preview_url( \WC_Product $product ): string {
		$key = (string) get_option( 'artinar_preview_meta_key', 'art_in_ar_preview_url' );
		$url = $this->get_model_url( $key, $product->get_id() );

		/**
		 * Filters the AR preview URL for a product.
		 *
		 * @param string      $url     The interstitial URL, empty when there is none.
		 * @param \WC_Product $product The product.
		 */
		return (string) apply_filters( 'artinar_preview_url', $url, $product );
	}

	/**
	 * Preview URLs per variation, keyed by variation ID.
	 *
	 * @param \WC_Product $product Product.
	 * @return array<int, string>
	 */
	private function variation_previews( \WC_Product $product ): array {
		if ( ! $product->is_type( 'variable' ) ) {
			return array();
		}

		$key        = (string) get_option( 'artinar_preview_meta_key', 'art_in_ar_preview_url' );
		$variations = array();

		foreach ( $product->get_children() as $variation_id ) {
			$url = $this->get_model_url( $key, (int) $variation_id );
			if ( '' !== $url ) {
				$variations[ (int) $variation_id ] = $url;
			}
		}

		return $variations;
	}

	/**
	 * Encode variation URLs into a single attribute-safe string.
	 *
	 * Deliberately not JSON: the values live in an HTML attribute that passes
	 * through wp_kses, and percent-encoded URLs survive that untouched.
	 *
	 * @param array<int, string> $variations Variation ID => preview URL.
	 * @return string
	 */
	private static function encode_variations( array $variations ): string {
		$pairs = array();
		foreach ( $variations as $id => $url ) {
			$pairs[] = $id . ':' . rawurlencode( $url );
		}
		return implode( ',', $pairs );
	}

	/**
	 * Interpret a shortcode boolean, where an empty value means "inherit".
	 *
	 * @param string $value Raw attribute value.
	 * @return bool|null
	 */
	private static function to_bool( string $value ): ?bool {
		$value = strtolower( trim( $value ) );
		if ( '' === $value ) {
			return null;
		}
		return in_array( $value, array( 'yes', 'true', '1', 'on' ), true );
	}

	/**
	 * Sanitize a space separated list of CSS classes.
	 *
	 * @param string $value Raw attribute value.
	 * @return string
	 */
	private static function sanitize_classes( string $value ): string {
		$parts = preg_split( '/\s+/', trim( $value ) );
		if ( ! is_array( $parts ) ) {
			return '';
		}

		return implode( ' ', array_filter( array_map( 'sanitize_html_class', $parts ) ) );
	}

	/**
	 * Register settings.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			'artinar',
			'artinar_preview_meta_key',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_key',
			)
		);
		register_setting(
			'artinar',
			'artinar_button_text',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			)
		);
		register_setting(
			'artinar',
			'artinar_fallback_text',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			)
		);
		register_setting(
			'artinar',
			'artinar_enable_hook',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( $this, 'sanitize_bool' ),
			)
		);
		// QR settings.
		register_setting(
			'artinar',
			'artinar_enable_qr',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( $this, 'sanitize_bool' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_qr_title',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			)
		);
		register_setting(
			'artinar',
			'artinar_qr_note',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			)
		);
		register_setting(
			'artinar',
			'artinar_qr_color',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_color' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_qr_background',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_qr_background' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_qr_size',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_qr_size' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_qr_style',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_qr_style' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_qr_logo',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_qr_logo' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_qr_corner_color',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_color' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_qr_gradient',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_color' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_qr_card_background',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_qr_background' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_qr_card_text',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_color' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_qr_card_border',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_qr_border' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_qr_card_radius',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_qr_radius' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_qr_card_shadow',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( $this, 'sanitize_bool' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_qr_pulse',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( $this, 'sanitize_bool' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_qr_layout',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_qr_layout' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_qr_align',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_qr_align' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_desktop_button',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( $this, 'sanitize_bool' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_mobile_qr',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( $this, 'sanitize_bool' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_hook_position',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_hook' ),
			)
		);
		// Appearance settings.
		register_setting(
			'artinar',
			'artinar_button_style',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_style' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_button_width',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_width' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_accent_color',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_color' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_show_icon',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( $this, 'sanitize_bool' ),
			)
		);

		add_settings_section(
			'artinar_main',
			__( 'Art In AR settings', 'artinar' ),
			function () {
				echo '<p>' . esc_html__( 'Configure the meta keys and UI texts.', 'artinar' ) . '</p>';
			},
			'artinar'
		);

		add_settings_field(
			'artinar_preview_meta_key',
			__( 'Preview URL meta key', 'artinar' ),
			array( $this, 'field_text' ),
			'artinar',
			'artinar_main',
			array(
				'option'      => 'artinar_preview_meta_key',
				'placeholder' => 'art_in_ar_preview_url',
			)
		);
		add_settings_field(
			'artinar_button_text',
			__( 'Button text', 'artinar' ),
			array( $this, 'field_text' ),
			'artinar',
			'artinar_main',
			array(
				'option'      => 'artinar_button_text',
				'placeholder' => __( 'View on your wall', 'artinar' ),
			)
		);
		add_settings_field(
			'artinar_fallback_text',
			__( 'Fallback text', 'artinar' ),
			array( $this, 'field_text' ),
			'artinar',
			'artinar_main',
			array(
				'option'      => 'artinar_fallback_text',
				'placeholder' => __( 'For the best experience, view this product in 3D on your phone.', 'artinar' ),
			)
		);

		add_settings_field( 'artinar_enable_hook', __( 'Automatically display via hook', 'artinar' ), array( $this, 'field_checkbox' ), 'artinar', 'artinar_main', array( 'option' => 'artinar_enable_hook' ) );
		add_settings_field( 'artinar_hook_position', __( 'Hook position', 'artinar' ), array( $this, 'field_select_hook' ), 'artinar', 'artinar_main', array( 'option' => 'artinar_hook_position' ) );
		add_settings_section(
			'artinar_qr',
			__( 'QR code', 'artinar' ),
			array( $this, 'render_qr_section' ),
			'artinar'
		);

		add_settings_field( 'artinar_enable_qr', __( 'Show QR on desktop/unsupported', 'artinar' ), array( $this, 'field_checkbox' ), 'artinar', 'artinar_qr', array( 'option' => 'artinar_enable_qr' ) );
		add_settings_field(
			'artinar_desktop_button',
			__( 'Also show the button on desktop', 'artinar' ),
			array( $this, 'field_checkbox' ),
			'artinar',
			'artinar_qr',
			array(
				'option'      => 'artinar_desktop_button',
				'default'     => 0,
				'description' => __( 'The button opens the same preview page on the computer itself, in 3D. Useful next to the code for visitors who do not want to reach for their phone.', 'artinar' ),
			)
		);
		add_settings_field(
			'artinar_mobile_qr',
			__( 'Also show the QR on phones', 'artinar' ),
			array( $this, 'field_checkbox' ),
			'artinar',
			'artinar_qr',
			array(
				'option'      => 'artinar_mobile_qr',
				'default'     => 0,
				'description' => __( 'Off by default: a phone can open AR itself, so the code is mainly there to hand the artwork to someone standing next to you.', 'artinar' ),
			)
		);
		add_settings_field(
			'artinar_qr_title',
			__( 'QR title', 'artinar' ),
			array( $this, 'field_text' ),
			'artinar',
			'artinar_qr',
			array(
				'option'      => 'artinar_qr_title',
				'placeholder' => __( 'See this artwork on your own wall', 'artinar' ),
			)
		);
		add_settings_field(
			'artinar_qr_note',
			__( 'QR note', 'artinar' ),
			array( $this, 'field_text' ),
			'artinar',
			'artinar_qr',
			array(
				'option'      => 'artinar_qr_note',
				'placeholder' => __( 'Scan the code with your phone to view it in your room.', 'artinar' ),
			)
		);
		add_settings_field(
			'artinar_qr_style',
			__( 'QR shape', 'artinar' ),
			array( $this, 'field_select_qr_style' ),
			'artinar',
			'artinar_qr',
			array( 'option' => 'artinar_qr_style' )
		);
		add_settings_field(
			'artinar_qr_size',
			__( 'QR size', 'artinar' ),
			array( $this, 'field_qr_size' ),
			'artinar',
			'artinar_qr',
			array( 'option' => 'artinar_qr_size' )
		);
		add_settings_field(
			'artinar_qr_color',
			__( 'QR colour', 'artinar' ),
			array( $this, 'field_qr_color' ),
			'artinar',
			'artinar_qr',
			array( 'option' => 'artinar_qr_color' )
		);
		add_settings_field(
			'artinar_qr_gradient',
			__( 'Second QR colour', 'artinar' ),
			array( $this, 'field_color' ),
			'artinar',
			'artinar_qr',
			array(
				'option'      => 'artinar_qr_gradient',
				'placeholder' => '#4f39f6',
				'description' => __( 'Optional. Fills the code with a diagonal gradient from the QR colour to this one. The corner markers stay a flat colour, because that is what a camera locks onto first.', 'artinar' ),
			)
		);
		add_settings_field(
			'artinar_qr_corner_color',
			__( 'Corner marker colour', 'artinar' ),
			array( $this, 'field_color' ),
			'artinar',
			'artinar_qr',
			array(
				'option'      => 'artinar_qr_corner_color',
				'placeholder' => '#000000',
				'description' => __( 'Optional. The three squares in the corners of the code. Leave empty to keep them the same colour as the rest.', 'artinar' ),
			)
		);
		add_settings_field(
			'artinar_qr_background',
			__( 'QR background', 'artinar' ),
			array( $this, 'field_qr_background' ),
			'artinar',
			'artinar_qr',
			array( 'option' => 'artinar_qr_background' )
		);
		add_settings_field(
			'artinar_qr_logo',
			__( 'Logo in the QR code', 'artinar' ),
			array( $this, 'field_qr_logo' ),
			'artinar',
			'artinar_qr',
			array( 'option' => 'artinar_qr_logo' )
		);

		add_settings_section(
			'artinar_qr_card',
			__( 'QR card', 'artinar' ),
			function () {
				echo '<p>' . esc_html__( 'The card the code sits in. Leave a colour empty to keep the default: a white card with a hairline border and a soft shadow.', 'artinar' ) . '</p>';
			},
			'artinar'
		);

		add_settings_field(
			'artinar_qr_layout',
			__( 'Card layout', 'artinar' ),
			array( $this, 'field_select_qr_layout' ),
			'artinar',
			'artinar_qr_card',
			array( 'option' => 'artinar_qr_layout' )
		);
		add_settings_field(
			'artinar_qr_align',
			__( 'Card alignment', 'artinar' ),
			array( $this, 'field_select_qr_align' ),
			'artinar',
			'artinar_qr_card',
			array( 'option' => 'artinar_qr_align' )
		);
		add_settings_field(
			'artinar_qr_card_background',
			__( 'Card background', 'artinar' ),
			array( $this, 'field_qr_card_background' ),
			'artinar',
			'artinar_qr_card',
			array( 'option' => 'artinar_qr_card_background' )
		);
		add_settings_field(
			'artinar_qr_card_text',
			__( 'Card text colour', 'artinar' ),
			array( $this, 'field_color' ),
			'artinar',
			'artinar_qr_card',
			array(
				'option'      => 'artinar_qr_card_text',
				'placeholder' => '#111111',
				'description' => __( 'The title and the note. Empty means the text colour your theme already uses.', 'artinar' ),
			)
		);
		add_settings_field(
			'artinar_qr_card_border',
			__( 'Card border', 'artinar' ),
			array( $this, 'field_qr_card_border' ),
			'artinar',
			'artinar_qr_card',
			array( 'option' => 'artinar_qr_card_border' )
		);
		add_settings_field(
			'artinar_qr_card_radius',
			__( 'Card corner radius', 'artinar' ),
			array( $this, 'field_qr_radius' ),
			'artinar',
			'artinar_qr_card',
			array( 'option' => 'artinar_qr_card_radius' )
		);
		add_settings_field(
			'artinar_qr_card_shadow',
			__( 'Card shadow', 'artinar' ),
			array( $this, 'field_checkbox' ),
			'artinar',
			'artinar_qr_card',
			array(
				'option'      => 'artinar_qr_card_shadow',
				'default'     => 1,
				'description' => __( 'Switch off for a flat card that sits quietly inside a minimal theme.', 'artinar' ),
			)
		);
		add_settings_field(
			'artinar_qr_pulse',
			__( 'Pulsing ring around the code', 'artinar' ),
			array( $this, 'field_checkbox' ),
			'artinar',
			'artinar_qr_card',
			array(
				'option'      => 'artinar_qr_pulse',
				'default'     => 1,
				'description' => __( 'A slow ring that draws the eye to the code. Visitors who ask their system for less motion never see it either way.', 'artinar' ),
			)
		);

		add_settings_section(
			'artinar_appearance',
			__( 'Appearance', 'artinar' ),
			function () {
				echo '<p>' . esc_html__( 'How the AR button looks in your shop. Every setting here can be overridden per placement with a shortcode attribute.', 'artinar' ) . '</p>';
			},
			'artinar'
		);

		add_settings_field(
			'artinar_button_style',
			__( 'Button style', 'artinar' ),
			array( $this, 'field_select_style' ),
			'artinar',
			'artinar_appearance',
			array( 'option' => 'artinar_button_style' )
		);
		add_settings_field(
			'artinar_button_width',
			__( 'Button width', 'artinar' ),
			array( $this, 'field_select_width' ),
			'artinar',
			'artinar_appearance',
			array( 'option' => 'artinar_button_width' )
		);
		add_settings_field(
			'artinar_accent_color',
			__( 'Accent colour', 'artinar' ),
			array( $this, 'field_color' ),
			'artinar',
			'artinar_appearance',
			array( 'option' => 'artinar_accent_color' )
		);
		add_settings_field(
			'artinar_show_icon',
			__( 'Show AR icon on the button', 'artinar' ),
			array( $this, 'field_checkbox' ),
			'artinar',
			'artinar_appearance',
			array(
				'option'  => 'artinar_show_icon',
				'default' => 0,
			)
		);
	}

	/**
	 * Add settings page.
	 *
	 * @return void
	 */
	public function add_settings_page(): void {
		add_options_page( __( 'Art In AR', 'artinar' ), __( 'Art In AR', 'artinar' ), 'manage_options', 'artinar', array( $this, 'render_settings_page' ) );
	}

	/**
	 * Wire the media library to the QR logo field.
	 *
	 * Inline rather than a separate asset: it is a dozen lines that only ever
	 * run on this one screen, and it keeps the plugin's shipped file list as is.
	 *
	 * @return void
	 */
	private function enqueue_logo_picker(): void {
		wp_enqueue_media();

		$script = <<<'JS'
( function () {
	var field = document.getElementById( 'artinar_qr_logo' );
	var pick = document.getElementById( 'artinar-pick-logo' );
	var clear = document.getElementById( 'artinar-clear-logo' );
	var site = document.getElementById( 'artinar-site-logo' );
	if ( ! field ) {
		return;
	}

	// Setting .value in script fires no event, so the live preview would keep
	// showing the previous logo until the next keystroke somewhere else.
	function set( value ) {
		field.value = value;
		field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	}

	if ( site ) {
		site.addEventListener( 'click', function () {
			set( site.getAttribute( 'data-logo' ) || '' );
		} );
	}

	if ( clear ) {
		clear.addEventListener( 'click', function () {
			set( '' );
		} );
	}

	if ( ! pick || typeof wp === 'undefined' || ! wp.media ) {
		return;
	}

	var frame;
	pick.addEventListener( 'click', function () {
		if ( ! frame ) {
			frame = wp.media( { library: { type: 'image' }, multiple: false } );
			frame.on( 'select', function () {
				var attachment = frame.state().get( 'selection' ).first().toJSON();
				set( attachment.url );
			} );
		}
		frame.open();
	} );
} )();
JS;

		wp_add_inline_script( 'media-editor', $script );
	}

	/**
	 * The settings screen's live preview of the QR card.
	 *
	 * The preview is drawn by the front-end script and stylesheet themselves,
	 * not by a copy of them: a shop owner picking colours has to see the card
	 * their visitors will see, and a second implementation would drift.
	 *
	 * @return void
	 */
	public function render_qr_section(): void {
		echo '<p>' . esc_html__( 'A visitor on a computer cannot open AR, so they get a code to scan with their phone. Everything here can also be set per placement with a shortcode attribute.', 'artinar' ) . '</p>';

		$this->render_house_style_presets();

		echo '<div class="artinar-preview">';
		echo '<p class="artinar-preview-label">' . esc_html__( 'Live preview — how the card looks on a computer. Changes show here before you save.', 'artinar' ) . '</p>';
		echo '<div class="artinar-preview-stage art-in-ar-buttons"></div>';
		echo '</div>';
	}

	/**
	 * The shortcut to a card in the shop's own house style: one brand colour and
	 * one style. The script fills in the colour and card fields below from those
	 * two choices, so nothing new is stored and every field stays adjustable.
	 *
	 * @return void
	 */
	private function render_house_style_presets(): void {
		$brand = $this->sanitize_color( get_option( 'artinar_accent_color', '' ) );
		if ( 7 !== strlen( $brand ) ) {
			$brand = '#4f39f6';
		}

		$presets = array(
			'soft'    => __( 'Soft', 'artinar' ),
			'minimal' => __( 'Minimal', 'artinar' ),
			'bold'    => __( 'Bold', 'artinar' ),
			'dark'    => __( 'Dark', 'artinar' ),
			'classic' => __( 'Classic', 'artinar' ),
		);

		echo '<div class="artinar-presets">';
		echo '<p><strong>' . esc_html__( 'House style', 'artinar' ) . '</strong><br />';
		echo esc_html__( 'Pick your brand colour and a style. That fills in the colour and card settings below in one go; you can still fine-tune each of them.', 'artinar' ) . '</p>';
		echo '<p class="artinar-presets-row">';
		printf(
			'<label for="artinar-brand-color">%1$s</label> <input type="color" id="artinar-brand-color" value="%2$s" />',
			esc_html__( 'Brand colour', 'artinar' ),
			esc_attr( $brand )
		);
		foreach ( $presets as $preset => $label ) {
			printf( ' <button type="button" class="button" data-artinar-preset="%1$s">%2$s</button>', esc_attr( $preset ), esc_html( $label ) );
		}
		echo '</p>';
		echo '</div>';
	}

	/**
	 * Load the front-end assets on the settings screen and wire the form to the
	 * preview.
	 *
	 * @return void
	 */
	private function enqueue_preview(): void {
		$this->enqueue( true );

		wp_add_inline_style(
			'artinar-css',
			'.artinar-preview{margin:12px 0 20px;padding:16px;background:#fff;border:1px solid #c3c4c7;border-radius:4px;max-width:60em;}'
			. '.artinar-preview-label{margin:0 0 12px;color:#646970;font-style:italic;}'
			. '.artinar-preview-stage{max-width:36em;}'
			. '.artinar-presets{margin:12px 0;max-width:60em;}'
			. '.artinar-presets-row{display:flex;flex-wrap:wrap;align-items:center;gap:8px;}'
			. '.artinar-presets-row input[type=color]{width:44px;height:30px;padding:0 2px;margin-right:8px;}'
			. '.artinar-presets-row .button.is-active{border-color:#2271b1;box-shadow:0 0 0 1px #2271b1;}'
		);

		wp_register_script( 'artinar-admin', ARTINAR_URL . 'assets/js/artinar-admin.js', array( 'artinar-js' ), ARTINAR_VERSION, true );
		wp_localize_script(
			'artinar-admin',
			'artinarAdmin',
			array(
				'previewUrl'    => home_url( '/' ),
				'fields'        => $this->preview_fields(),
				'radiusDefault' => self::QR_RADIUS_DEFAULT,
			)
		);
		wp_enqueue_script( 'artinar-admin' );
	}

	/**
	 * Which form field feeds which data attribute on the preview container.
	 *
	 * The fallback is what an empty field resolves to. For the merchant-editable
	 * texts that is the translated default, so clearing a field previews the
	 * wording a visitor would really see; for colours it is an empty string,
	 * which the front-end reads as "fall back to the accent colour".
	 *
	 * @return array<string, array{attribute: string, fallback: string}>
	 */
	private function preview_fields(): array {
		$fields = array(
			'artinar_button_text'        => array( 'data-text', __( 'View on your wall', 'artinar' ) ),
			'artinar_fallback_text'      => array( 'data-fallback', __( 'For the best experience, view this product in 3D on your phone.', 'artinar' ) ),
			'artinar_enable_qr'          => array( 'data-qr', '' ),
			'artinar_desktop_button'     => array( 'data-desktop-button', '' ),
			'artinar_mobile_qr'          => array( 'data-mobile-qr', '' ),
			'artinar_qr_title'           => array( 'data-qr-title', __( 'See this artwork on your own wall', 'artinar' ) ),
			'artinar_qr_note'            => array( 'data-qr-note', __( 'Scan the code with your phone to view it in your room.', 'artinar' ) ),
			'artinar_qr_style'           => array( 'data-qr-style', 'rounded' ),
			'artinar_qr_size'            => array( 'data-qr-size', (string) self::QR_SIZE_DEFAULT ),
			'artinar_qr_color'           => array( 'data-qr-color', '' ),
			'artinar_qr_gradient'        => array( 'data-qr-gradient', '' ),
			'artinar_qr_corner_color'    => array( 'data-qr-corner-color', '' ),
			'artinar_qr_background'      => array( 'data-qr-bg', '' ),
			'artinar_qr_logo'            => array( 'data-qr-logo', '' ),
			'artinar_qr_layout'          => array( 'data-qr-layout', 'auto' ),
			'artinar_qr_align'           => array( 'data-qr-align', 'auto' ),
			'artinar_qr_card_background' => array( 'data-qr-card-bg', '' ),
			'artinar_qr_card_text'       => array( 'data-qr-card-text', '' ),
			'artinar_qr_card_border'     => array( 'data-qr-card-border', '' ),
			'artinar_qr_card_radius'     => array( 'data-qr-card-radius', (string) self::QR_RADIUS_DEFAULT ),
			'artinar_qr_card_shadow'     => array( 'data-qr-card-shadow', '' ),
			'artinar_qr_pulse'           => array( 'data-qr-pulse', '' ),
			'artinar_button_style'       => array( 'data-style', 'theme' ),
			'artinar_button_width'       => array( 'data-width', 'full' ),
			'artinar_accent_color'       => array( 'data-color', '' ),
			'artinar_show_icon'          => array( 'data-icon', '' ),
		);

		$mapped = array();
		foreach ( $fields as $option => $field ) {
			$mapped[ $option ] = array(
				'attribute' => $field[0],
				'fallback'  => $field[1],
			);
		}

		return $mapped;
	}

	/**
	 * Render settings page.
	 *
	 * @return void
	 */
	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$this->enqueue_logo_picker();
		$this->enqueue_preview();
		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Art In AR settings', 'artinar' ) . '</h1>';
		echo '<p><a class="button" href="' . esc_url( admin_url( 'options-general.php?page=artinar-setup' ) ) . '">' . esc_html__( 'Run setup wizard', 'artinar' ) . '</a></p>';
		echo '<form method="post" action="options.php">';
		settings_fields( 'artinar' );
		do_settings_sections( 'artinar' );
		submit_button();
		echo '</form>';

		$this->render_shortcode_help();

		echo '</div>';
	}

	/**
	 * Documentation for the shortcode and its attributes.
	 *
	 * @return void
	 */
	private function render_shortcode_help(): void {
		echo '<h2>' . esc_html__( 'Shortcode', 'artinar' ) . '</h2>';
		/* translators: %s: the shortcode tag users can place to render the AR buttons. */
		echo '<p>' . sprintf( esc_html__( 'Use the %s shortcode to place the buttons manually — on a product page, or anywhere else if you name a product.', 'artinar' ), '<code>[art_in_ar_buttons]</code>' ) . '</p>';

		$attributes = array(
			'product_id'      => __( 'Product to show, so the shortcode also works on pages, posts and templates. Defaults to the current product.', 'artinar' ),
			'text'            => __( 'Button label for this placement.', 'artinar' ),
			'style'           => __( 'theme, filled or outline.', 'artinar' ),
			'color'           => __( 'Accent colour as a hex code, for example #4f39f6.', 'artinar' ),
			'width'           => __( 'full or auto.', 'artinar' ),
			'icon'            => __( 'yes or no — show the AR icon on the button.', 'artinar' ),
			'qr'              => __( 'yes or no — show the QR code on desktop.', 'artinar' ),
			'qr_title'        => __( 'Heading above the QR code.', 'artinar' ),
			'qr_note'         => __( 'Text below the QR code.', 'artinar' ),

			'desktop_button'  => __( 'yes or no — also show the button on a computer, opening the preview in 3D.', 'artinar' ),
			'mobile_qr'       => __( 'yes or no — also show the code on a phone.', 'artinar' ),
			'qr_style'        => __( 'rounded, square, dots or classy.', 'artinar' ),
			'qr_size'         => __( 'Displayed size of the code in pixels, 120 to 400.', 'artinar' ),
			'qr_color'        => __( 'Colour of the code as a hex value.', 'artinar' ),
			'qr_gradient'     => __( 'Second hex colour, turning the code into a gradient.', 'artinar' ),
			'qr_corner_color' => __( 'Hex colour of the three corner markers.', 'artinar' ),
			'qr_bg'           => __( 'Hex colour behind the code, or transparent.', 'artinar' ),
			'qr_logo'         => __( 'Image URL for the logo in the middle of the code.', 'artinar' ),
			'qr_layout'       => __( 'auto, stacked or row.', 'artinar' ),
			'qr_align'        => __( 'auto, start, center or end.', 'artinar' ),
			'qr_card_bg'      => __( 'Card background as a hex colour, or transparent.', 'artinar' ),
			'qr_card_text'    => __( 'Card text colour as a hex value.', 'artinar' ),
			'qr_card_border'  => __( 'Card border as a hex colour, or none.', 'artinar' ),
			'qr_card_radius'  => __( 'Card corner radius in pixels, 0 to 32.', 'artinar' ),
			'qr_card_shadow'  => __( 'yes or no — the soft shadow under the card.', 'artinar' ),
			'qr_pulse'        => __( 'yes or no — the pulsing ring around the code.', 'artinar' ),

			'fallback'        => __( 'Text shown when neither AR nor the QR code is available.', 'artinar' ),
			'class'           => __( 'Extra CSS classes on the wrapper.', 'artinar' ),
		);

		echo '<table class="widefat striped" style="max-width:60em">';
		echo '<thead><tr><th>' . esc_html__( 'Attribute', 'artinar' ) . '</th><th>' . esc_html__( 'Description', 'artinar' ) . '</th></tr></thead><tbody>';
		foreach ( $attributes as $name => $description ) {
			echo '<tr><td><code>' . esc_html( $name ) . '</code></td><td>' . esc_html( $description ) . '</td></tr>';
		}
		echo '</tbody></table>';

		echo '<p><strong>' . esc_html__( 'Example:', 'artinar' ) . '</strong> <code>[art_in_ar_buttons product_id="123" style="filled" color="#4f39f6" width="auto"]</code></p>';
	}

	/**
	 * A merchant-editable text with its translated default.
	 *
	 * The default is deliberately resolved on every read instead of being stored
	 * on activation: a stored string keeps the language it was saved in, so a shop
	 * that switches its site language would be stuck with the old wording. An
	 * empty value counts as "not set" — clearing the field in the settings stores
	 * an empty string, and that must fall back to the default, not to no text.
	 *
	 * @param string $option  Option name.
	 * @param string $default Translated default.
	 * @return string
	 */
	private static function text_option( string $option, string $default ): string {
		$value = trim( (string) get_option( $option, '' ) );

		return '' === $value ? $default : $value;
	}

	/**
	 * Text field callback.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function field_text( array $args ): void {
		$option      = $args['option'] ?? '';
		$placeholder = $args['placeholder'] ?? '';
		$value       = get_option( $option, '' );
		printf( '<input type="text" name="%1$s" id="%1$s" value="%2$s" class="regular-text" placeholder="%3$s" />', esc_attr( $option ), esc_attr( (string) $value ), esc_attr( (string) $placeholder ) );
	}

	/**
	 * Checkbox field callback.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function field_checkbox( array $args ): void {
		$option = $args['option'] ?? '';
		$value  = (int) get_option( $option, $args['default'] ?? 1 );
		printf( '<label><input type="checkbox" name="%1$s" id="%1$s" value="1" %2$s /> %3$s</label>', esc_attr( $option ), checked( 1, $value, false ), esc_html__( 'Enable', 'artinar' ) );

		if ( ! empty( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( (string) $args['description'] ) . '</p>';
		}
	}

	/**
	 * Colour field callback.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function field_color( array $args ): void {
		$option      = $args['option'] ?? '';
		$value       = (string) get_option( $option, '' );
		$placeholder = (string) ( $args['placeholder'] ?? '#4f39f6' );
		$description = (string) ( $args['description'] ?? __( "Leave empty to use your theme's own colours.", 'artinar' ) );

		printf( '<input type="text" name="%1$s" id="%1$s" value="%2$s" class="regular-text code" placeholder="%3$s" />', esc_attr( $option ), esc_attr( $value ), esc_attr( $placeholder ) );
		echo '<p class="description">' . esc_html( $description ) . '</p>';
	}

	/**
	 * Select field callback.
	 *
	 * @param string                $option   Option name.
	 * @param array<string, string> $choices  Value => label.
	 * @param string                $fallback Value selected when the option is unset.
	 * @return void
	 */
	private function render_select( string $option, array $choices, string $fallback ): void {
		$value = (string) get_option( $option, $fallback );
		echo '<select name="' . esc_attr( $option ) . '" id="' . esc_attr( $option ) . '">';
		foreach ( $choices as $key => $label ) {
			printf( '<option value="%1$s" %3$s>%2$s</option>', esc_attr( $key ), esc_html( $label ), selected( $value, $key, false ) );
		}
		echo '</select>';
	}

	/**
	 * Select hook field callback.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function field_select_hook( array $args ): void {
		$labels = array(
			'woocommerce_before_add_to_cart_button' => __( 'Before the Add to cart button', 'artinar' ),
			'woocommerce_after_add_to_cart_button'  => __( 'After the Add to cart button', 'artinar' ),
			'woocommerce_single_product_summary'    => __( 'Product summary (below title)', 'artinar' ),
		);
		$this->render_select( $args['option'] ?? '', $labels, 'woocommerce_before_add_to_cart_button' );
	}

	/**
	 * Select button style callback.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function field_select_style( array $args ): void {
		$labels = array(
			'theme'   => __( 'Follow the theme', 'artinar' ),
			'filled'  => __( 'Filled with the accent colour', 'artinar' ),
			'outline' => __( 'Outlined in the accent colour', 'artinar' ),
		);
		$this->render_select( $args['option'] ?? '', $labels, 'theme' );
	}

	/**
	 * Select button width callback.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function field_select_width( array $args ): void {
		$labels = array(
			'full' => __( 'Full width', 'artinar' ),
			'auto' => __( 'Fit the text', 'artinar' ),
		);
		$this->render_select( $args['option'] ?? '', $labels, 'full' );
	}

	/**
	 * Select QR module shape callback.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function field_select_qr_style( array $args ): void {
		$labels = array(
			'rounded' => __( 'Rounded', 'artinar' ),
			'square'  => __( 'Square', 'artinar' ),
			'dots'    => __( 'Dots', 'artinar' ),
			'classy'  => __( 'Classy', 'artinar' ),
		);
		$this->render_select( $args['option'] ?? '', $labels, 'rounded' );
	}

	/**
	 * Select card layout callback.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function field_select_qr_layout( array $args ): void {
		$labels = array(
			'auto'    => __( 'Automatic — side by side, stacked on narrow screens', 'artinar' ),
			'stacked' => __( 'Always stacked', 'artinar' ),
			'row'     => __( 'Always side by side', 'artinar' ),
		);
		$this->render_select( $args['option'] ?? '', $labels, 'auto' );
	}

	/**
	 * Select card alignment callback.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function field_select_qr_align( array $args ): void {
		$labels = array(
			'auto'   => __( 'Follow the layout', 'artinar' ),
			'start'  => __( 'Left', 'artinar' ),
			'center' => __( 'Centred', 'artinar' ),
			'end'    => __( 'Right', 'artinar' ),
		);
		$this->render_select( $args['option'] ?? '', $labels, 'auto' );
	}

	/**
	 * Card corner radius field callback.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function field_qr_radius( array $args ): void {
		$option = $args['option'] ?? '';
		$value  = $this->sanitize_qr_radius( get_option( $option, self::QR_RADIUS_DEFAULT ) );
		printf(
			'<input type="number" name="%1$s" id="%1$s" value="%2$d" min="%3$d" max="%4$d" step="1" class="small-text" /> %5$s',
			esc_attr( $option ),
			(int) $value,
			(int) self::QR_RADIUS_MIN,
			(int) self::QR_RADIUS_MAX,
			esc_html__( 'pixels', 'artinar' )
		);
		echo '<p class="description">' . esc_html__( 'Zero gives a hard-edged card.', 'artinar' ) . '</p>';
	}

	/**
	 * Card background field callback.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function field_qr_card_background( array $args ): void {
		$option = $args['option'] ?? '';
		$value  = (string) get_option( $option, '' );
		printf( '<input type="text" name="%1$s" id="%1$s" value="%2$s" class="regular-text code" placeholder="#ffffff" />', esc_attr( $option ), esc_attr( $value ) );
		echo '<p class="description">' . esc_html__( 'A hex colour, or the word "transparent" to drop the card onto the page itself. Empty means white.', 'artinar' ) . '</p>';
	}

	/**
	 * Card border field callback.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function field_qr_card_border( array $args ): void {
		$option = $args['option'] ?? '';
		$value  = (string) get_option( $option, '' );
		printf( '<input type="text" name="%1$s" id="%1$s" value="%2$s" class="regular-text code" placeholder="#e5e5e5" />', esc_attr( $option ), esc_attr( $value ) );
		echo '<p class="description">' . esc_html__( 'A hex colour, or the word "none" for a card without a border. Empty keeps the default hairline.', 'artinar' ) . '</p>';
	}

	/**
	 * QR size field callback.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function field_qr_size( array $args ): void {
		$option = $args['option'] ?? '';
		$value  = $this->sanitize_qr_size( get_option( $option, self::QR_SIZE_DEFAULT ) );
		printf(
			'<input type="number" name="%1$s" id="%1$s" value="%2$d" min="%3$d" max="%4$d" step="10" class="small-text" /> %5$s',
			esc_attr( $option ),
			(int) $value,
			(int) self::QR_SIZE_MIN,
			(int) self::QR_SIZE_MAX,
			esc_html__( 'pixels', 'artinar' )
		);
		echo '<p class="description">' . esc_html__( 'How large the code appears on screen. On narrow screens it shrinks to fit regardless.', 'artinar' ) . '</p>';
	}

	/**
	 * QR colour field callback, with a scannability check.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function field_qr_color( array $args ): void {
		$option = $args['option'] ?? '';
		$value  = (string) get_option( $option, '' );
		printf( '<input type="text" name="%1$s" id="%1$s" value="%2$s" class="regular-text code" placeholder="#000000" />', esc_attr( $option ), esc_attr( $value ) );
		echo '<p class="description">' . esc_html__( 'Leave empty to follow the accent colour under Appearance, which falls back to black.', 'artinar' ) . '</p>';
		$this->render_contrast_warning();
	}

	/**
	 * QR background field callback.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function field_qr_background( array $args ): void {
		$option = $args['option'] ?? '';
		$value  = (string) get_option( $option, '' );
		printf( '<input type="text" name="%1$s" id="%1$s" value="%2$s" class="regular-text code" placeholder="#ffffff" />', esc_attr( $option ), esc_attr( $value ) );
		echo '<p class="description">' . esc_html__( 'A hex colour, or the word "transparent" to let the card behind the code show through. Empty means white.', 'artinar' ) . '</p>';
	}

	/**
	 * QR logo field callback, with a media picker.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function field_qr_logo( array $args ): void {
		$option = $args['option'] ?? '';
		$value  = (string) get_option( $option, '' );
		printf(
			'<input type="url" name="%1$s" id="%1$s" value="%2$s" class="regular-text code" placeholder="https://" /> <button type="button" class="button" id="artinar-pick-logo">%3$s</button>',
			esc_attr( $option ),
			esc_attr( $value ),
			esc_html__( 'Choose image', 'artinar' )
		);

		$site_logo = self::site_logo_url();

		if ( '' !== $site_logo ) {
			printf(
				' <button type="button" class="button" id="artinar-site-logo" data-logo="%1$s">%2$s</button>',
				esc_url( $site_logo ),
				esc_html__( 'Use my site logo', 'artinar' )
			);
		}

		printf( ' <button type="button" class="button-link" id="artinar-clear-logo">%s</button>', esc_html__( 'Remove', 'artinar' ) );
		echo '<p class="description">' . esc_html__( 'Optional. A small logo in the middle of the code; error correction is raised automatically so it still scans. Keep it simple and square — a busy logo costs scanning reliability.', 'artinar' ) . '</p>';
	}

	/**
	 * The URL of the logo the site already uses in its header, if any.
	 *
	 * @return string
	 */
	private static function site_logo_url(): string {
		$logo_id = (int) get_theme_mod( 'custom_logo' );

		if ( $logo_id <= 0 ) {
			return '';
		}

		$url = wp_get_attachment_image_url( $logo_id, 'full' );

		return is_string( $url ) ? $url : '';
	}

	/**
	 * Warn when the chosen colours produce a code that scanners struggle with.
	 *
	 * @return void
	 */
	private function render_contrast_warning(): void {
		$background = $this->sanitize_qr_background( get_option( 'artinar_qr_background', '' ) );

		if ( 'transparent' === $background ) {
			echo '<p class="description">' . esc_html__( 'The background is transparent, so scannability depends on whatever sits behind the code. Keep that surface light and plain.', 'artinar' ) . '</p>';
			return;
		}

		$foreground = $this->resolved_qr_color();
		$ratio      = self::contrast_ratio( $foreground, '' === $background ? '#ffffff' : $background );

		if ( $ratio >= self::QR_CONTRAST_MIN ) {
			return;
		}

		echo '<p class="description" style="color:#b32d2e;"><strong>';
		echo esc_html__( 'This colour combination is too light for many phone cameras to read. Pick a darker code colour or a lighter background.', 'artinar' );
		echo '</strong></p>';
	}

	/**
	 * Get a model URL from post meta.
	 *
	 * @param string $meta_key Meta key.
	 * @param int    $post_id  Post ID.
	 * @return string
	 */
	private function get_model_url( string $meta_key, int $post_id ): string {
		$value = get_post_meta( $post_id, $meta_key, true );
		return is_string( $value ) ? $value : '';
	}

	/**
	 * Sanitize boolean value.
	 *
	 * @param mixed $val Value to sanitize.
	 * @return int
	 */
	public function sanitize_bool( $val ): int {
		return ( ! empty( $val ) && 1 === (int) $val ) ? 1 : 0;
	}

	/**
	 * Sanitize hook position.
	 *
	 * @param mixed $val Value to sanitize.
	 * @return string
	 */
	public function sanitize_hook( $val ): string {
		$val = (string) $val;
		return in_array( $val, self::ALLOWED_HOOKS, true ) ? $val : 'woocommerce_before_add_to_cart_button';
	}

	/**
	 * Sanitize button style.
	 *
	 * @param mixed $val Value to sanitize.
	 * @return string
	 */
	public function sanitize_style( $val ): string {
		$val = strtolower( trim( (string) $val ) );
		return in_array( $val, self::BUTTON_STYLES, true ) ? $val : 'theme';
	}

	/**
	 * Sanitize button width.
	 *
	 * @param mixed $val Value to sanitize.
	 * @return string
	 */
	public function sanitize_width( $val ): string {
		$val = strtolower( trim( (string) $val ) );
		return in_array( $val, self::BUTTON_WIDTHS, true ) ? $val : 'full';
	}

	/**
	 * Sanitize a hex colour; anything else becomes an empty string ("use the theme").
	 *
	 * @param mixed $val Value to sanitize.
	 * @return string
	 */
	public function sanitize_color( $val ): string {
		$val = trim( (string) $val );
		if ( '' === $val ) {
			return '';
		}
		if ( '#' !== substr( $val, 0, 1 ) ) {
			$val = '#' . $val;
		}
		return preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $val ) ? strtolower( $val ) : '';
	}

	/**
	 * Sanitize the QR background: a hex colour, the keyword "transparent", or
	 * an empty string meaning "the white the card has always had".
	 *
	 * @param mixed $val Value to sanitize.
	 * @return string
	 */
	public function sanitize_qr_background( $val ): string {
		$val = strtolower( trim( (string) $val ) );
		if ( 'transparent' === $val || 'none' === $val ) {
			return 'transparent';
		}
		return $this->sanitize_color( $val );
	}

	/**
	 * Sanitize the displayed QR size in CSS pixels.
	 *
	 * Anything unparseable falls back to the default rather than to zero, which
	 * would render a QR code nobody can scan.
	 *
	 * @param mixed $val Value to sanitize.
	 * @return int
	 */
	public function sanitize_qr_size( $val ): int {
		$val = trim( (string) $val );
		if ( '' === $val || ! is_numeric( $val ) ) {
			return self::QR_SIZE_DEFAULT;
		}
		return (int) min( self::QR_SIZE_MAX, max( self::QR_SIZE_MIN, (int) $val ) );
	}

	/**
	 * Sanitize the card border: a hex colour, the keyword "none", or an empty
	 * string meaning the default hairline.
	 *
	 * @param mixed $val Value to sanitize.
	 * @return string
	 */
	public function sanitize_qr_border( $val ): string {
		$val = strtolower( trim( (string) $val ) );
		if ( 'none' === $val || 'transparent' === $val ) {
			return 'none';
		}
		return $this->sanitize_color( $val );
	}

	/**
	 * Sanitize the card's corner radius in CSS pixels.
	 *
	 * @param mixed $val Value to sanitize.
	 * @return int
	 */
	public function sanitize_qr_radius( $val ): int {
		$val = trim( (string) $val );
		if ( '' === $val || ! is_numeric( $val ) ) {
			return self::QR_RADIUS_DEFAULT;
		}
		return (int) min( self::QR_RADIUS_MAX, max( self::QR_RADIUS_MIN, (int) $val ) );
	}

	/**
	 * Sanitize the card layout.
	 *
	 * @param mixed $val Value to sanitize.
	 * @return string
	 */
	public function sanitize_qr_layout( $val ): string {
		$val = strtolower( trim( (string) $val ) );
		return in_array( $val, self::QR_LAYOUTS, true ) ? $val : 'auto';
	}

	/**
	 * Sanitize the card alignment.
	 *
	 * @param mixed $val Value to sanitize.
	 * @return string
	 */
	public function sanitize_qr_align( $val ): string {
		$val = strtolower( trim( (string) $val ) );
		if ( 'left' === $val ) {
			$val = 'start';
		} elseif ( 'right' === $val ) {
			$val = 'end';
		}
		return in_array( $val, self::QR_ALIGNMENTS, true ) ? $val : 'auto';
	}

	/**
	 * Sanitize the QR module shape.
	 *
	 * @param mixed $val Value to sanitize.
	 * @return string
	 */
	public function sanitize_qr_style( $val ): string {
		$val = strtolower( trim( (string) $val ) );
		return in_array( $val, self::QR_STYLES, true ) ? $val : 'rounded';
	}

	/**
	 * Sanitize the URL of the logo placed in the middle of the QR code.
	 *
	 * Limited to http(s) so the front-end never hands a data: or javascript:
	 * URL to the canvas renderer.
	 *
	 * @param mixed $val Value to sanitize.
	 * @return string
	 */
	public function sanitize_qr_logo( $val ): string {
		$val = trim( (string) $val );
		if ( '' === $val ) {
			return '';
		}

		$url = esc_url_raw( $val, array( 'http', 'https' ) );
		return is_string( $url ) ? $url : '';
	}

	/**
	 * The colour the QR code will actually be drawn in, following the same
	 * fallback chain as the front-end: own colour, else the accent, else black.
	 *
	 * @return string
	 */
	private function resolved_qr_color(): string {
		$color = $this->sanitize_color( get_option( 'artinar_qr_color', '' ) );
		if ( '' === $color ) {
			$color = $this->sanitize_color( get_option( 'artinar_accent_color', '' ) );
		}
		return '' === $color ? '#000000' : $color;
	}

	/**
	 * Relative luminance of a hex colour, per WCAG 2.
	 *
	 * @param string $hex Hex colour, three or six digits.
	 * @return float
	 */
	private static function luminance( string $hex ): float {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		$channels = array();
		foreach ( array( 0, 2, 4 ) as $offset ) {
			$value      = hexdec( substr( $hex, $offset, 2 ) ) / 255;
			$channels[] = $value <= 0.03928 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 );
		}

		return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
	}

	/**
	 * Contrast ratio between two hex colours, from 1 (identical) to 21.
	 *
	 * @param string $foreground Hex colour.
	 * @param string $background Hex colour.
	 * @return float
	 */
	public static function contrast_ratio( string $foreground, string $background ): float {
		$first  = self::luminance( $foreground );
		$second = self::luminance( $background );

		return ( max( $first, $second ) + 0.05 ) / ( min( $first, $second ) + 0.05 );
	}
}
