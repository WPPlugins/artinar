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

	/** Default meta key that holds a product's AR preview URL. */
	const DEFAULT_PREVIEW_META_KEY = 'art_in_ar_preview_url';

	/** Default WooCommerce hook for the automatic button. */
	const DEFAULT_HOOK_POSITION = 'woocommerce_before_add_to_cart_button';

	/**
	 * Meta key that holds the preview URL. An empty saved setting falls back to
	 * the default, so clearing the field can never hide every button.
	 *
	 * @return string
	 */
	public static function preview_meta_key(): string {
		$key = trim( (string) get_option( 'artinar_preview_meta_key', '' ) );
		return '' !== $key ? $key : self::DEFAULT_PREVIEW_META_KEY;
	}

	/**
	 * WooCommerce hook for the automatic button, falling back to the default when empty.
	 *
	 * @return string
	 */
	public static function hook_position(): string {
		$hook = trim( (string) get_option( 'artinar_hook_position', '' ) );
		return '' !== $hook ? $hook : self::DEFAULT_HOOK_POSITION;
	}

	/**
	 * Sanitize the preview meta key; empty becomes the default.
	 *
	 * @param mixed $val Value to sanitize.
	 * @return string
	 */
	public function sanitize_meta_key( $val ): string {
		$key = sanitize_key( (string) $val );
		return '' !== $key ? $key : self::DEFAULT_PREVIEW_META_KEY;
	}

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
	 * Where the QR card lives on a computer. "popup" keeps the product page
	 * calm: a button, and the card only once the visitor asks for it. "inline"
	 * puts the card straight on the page, as every version before 1.22 did.
	 *
	 * @var string[]
	 */
	private const QR_DISPLAYS = array( 'popup', 'inline' );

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
	 * How the living product image brings the photo to life. "model" swaps in
	 * the artwork's own 3D model once it has loaded; "tilt" turns the photo
	 * itself and needs no model at all.
	 *
	 * @var string[]
	 */
	private const LIVING_MODES = array( 'model', 'tilt' );

	/**
	 * Bounds for the living image's tilt, in degrees either way. Below two it
	 * goes unnoticed; above fifteen the artwork starts to look like a card being
	 * flipped rather than a canvas catching the light.
	 */
	private const LIVING_STRENGTH_MIN     = 2;
	private const LIVING_STRENGTH_MAX     = 15;
	private const LIVING_STRENGTH_DEFAULT = 8;

	/**
	 * The element the living image brings to life when the shop sets no
	 * selector: the first image of the standard WooCommerce product gallery.
	 */
	private const LIVING_SELECTOR_DEFAULT = '.woocommerce-product-gallery .woocommerce-product-gallery__image';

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
		'qrDisplay'        => 'data-qr-display',
		'desktopButton'    => 'data-desktop-button',
		'mobileQR'         => 'data-mobile-qr',
		'directAr'         => 'data-direct-ar',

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
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_living_image' ) );

		// Hook position is configurable; validate against allowlist on read.
		if ( 1 === (int) get_option( 'artinar_enable_hook', 1 ) ) {
			$hook = self::hook_position();
			if ( in_array( $hook, self::ALLOWED_HOOKS, true ) ) {
				add_action( $hook, array( $this, 'render_buttons' ) );
			}
		}

		// Shortcode.
		add_shortcode( 'art_in_ar_buttons', array( $this, 'shortcode' ) );

		// The order confirmation page, to count sales after a 3D view.
		add_action( 'wp_footer', array( $this, 'report_sales' ) );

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
	 * Enqueue the living product image on single product pages.
	 *
	 * Separate from the AR button: a shop can bring its photos to life without a
	 * single 3D model, and a shop that leaves this off (the default) gets no
	 * extra byte. The script itself loads its stylesheet, and in the "3D model"
	 * display the 3D viewer, only once the page has finished loading, so the
	 * product photo stays what the browser paints first.
	 *
	 * @return void
	 */
	public function enqueue_living_image(): void {
		if ( 1 !== (int) get_option( 'artinar_living_image', 0 ) ) {
			return;
		}

		$product = function_exists( 'is_product' ) && is_product() ? $this->resolve_product() : null;

		/**
		 * Filters whether the living product image runs on this page.
		 *
		 * Defaults to true on a single product page while the setting is on. A
		 * theme can return true elsewhere to bring a [data-artinar-living="1"]
		 * container to life outside the product page.
		 *
		 * @param bool             $enabled Whether to load the living image.
		 * @param \WC_Product|null $product The product on this page, if any.
		 */
		if ( ! apply_filters( 'artinar_living_image_enabled', $product instanceof \WC_Product, $product ) ) {
			return;
		}

		$mode = $this->sanitize_living_mode( get_option( 'artinar_living_mode', 'tilt' ) );
		$glb  = '';

		if ( 'model' === $mode && $product instanceof \WC_Product ) {
			/**
			 * Filters the GLB model the living product image shows.
			 *
			 * Return an empty string to use the light tilt for this product.
			 * The file has to be served with CORS headers that allow this site.
			 *
			 * @param string      $url     GLB URL, empty when the product has none.
			 * @param \WC_Product $product The product.
			 */
			$glb = (string) apply_filters( 'artinar_living_image_model_url', $this->get_model_url( 'art_in_ar_glb_url', $product->get_id() ), $product );
			$glb = 0 === strpos( $glb, 'https://' ) ? esc_url_raw( $glb, array( 'https' ) ) : '';
		}

		$selector = $this->sanitize_living_selector( get_option( 'artinar_living_selector', '' ) );

		/**
		 * Filters the CSS selector of the product image to bring to life.
		 *
		 * The first element it matches is used. For an image the element around
		 * it is turned, so the selector may point at either. An empty string
		 * leaves only [data-artinar-living="1"] containers.
		 *
		 * @param string           $selector CSS selector.
		 * @param \WC_Product|null $product  The product on this page, if any.
		 */
		$selector = (string) apply_filters( 'artinar_living_image_selector', '' === $selector ? self::LIVING_SELECTOR_DEFAULT : $selector, $product );

		wp_enqueue_script( 'artinar-living', ARTINAR_URL . 'assets/js/artinar-living.js', array(), ARTINAR_VERSION, true );
		wp_localize_script(
			'artinar-living',
			'artinarLiving',
			array(
				'mode'           => $mode,
				'strength'       => $this->sanitize_living_strength( get_option( 'artinar_living_strength', self::LIVING_STRENGTH_DEFAULT ) ),
				'selector'       => $selector,
				'glb'            => $glb,
				'styleUrl'       => ARTINAR_URL . 'assets/css/artinar-living.css?ver=' . rawurlencode( ARTINAR_VERSION ),
				// Bundled rather than taken from a CDN: no request to a third party.
				'modelViewerUrl' => ARTINAR_URL . 'assets/js/vendor/model-viewer/model-viewer.min.js?ver=4.4.0',
				'transcoderUrl'  => ARTINAR_URL . 'assets/js/vendor/basis/',
			)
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
			'qrDisplay'        => $this->sanitize_qr_display( get_option( 'artinar_qr_display', 'popup' ) ),
			'closeLabel'       => __( 'Close', 'artinar' ),
			'desktopButton'    => 1 === (int) get_option( 'artinar_desktop_button', 0 ),
			'mobileQR'         => 1 === (int) get_option( 'artinar_mobile_qr', 0 ),
			'directAr'         => 1 === (int) get_option( 'artinar_direct_ar', 1 ),
			'viewerLabel'      => __( 'The artwork in 3D', 'artinar' ),
			// Where the button reports that it was seen and used. Counts only, per
			// artwork and day: nothing about the visitor is sent or stored.
			'eventsUrl'        => trailingslashit( ARTINAR_API_BASE ) . 'api/v1/events',
			'trackSales'       => self::tracks_sales(),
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
				'qr_display'      => '',
				'desktop_button'  => '',
				'mobile_qr'       => '',
				'direct_ar'       => '',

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
			'qrDisplay'        => '' !== $atts['qr_display'] ? $this->sanitize_qr_display( $atts['qr_display'] ) : null,
			'desktopButton'    => self::to_bool( $atts['desktop_button'] ),
			'mobileQR'         => self::to_bool( $atts['mobile_qr'] ),
			'directAr'         => self::to_bool( $atts['direct_ar'] ),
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

		$attributes = array(
			'data-preview' => esc_url( $preview_url ),
			'data-product' => (string) $product->get_id(),
		);

		if ( $variations ) {
			$attributes['data-variations'] = esc_attr( self::encode_variations( $variations ) );
		}

		// The model files themselves, so a phone can open AR straight from this
		// page instead of going through the preview page first.
		$models = self::encode_models( $this->model_urls( $product->get_id() ) );
		if ( '' !== $models ) {
			$attributes['data-models'] = esc_attr( $models );
		}
		$variation_models = $this->variation_models( $product );
		if ( $variation_models ) {
			$attributes['data-variation-models'] = esc_attr( self::encode_variations( $variation_models ) );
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
		$html .= '</div>';
		// Only when the shop owner switched it on: the plugin guidelines forbid
		// credit links on the public site without the owner's consent.
		if ( 1 === (int) get_option( 'artinar_show_credit', 0 ) ) {
			$html .= '<p class="art-in-ar-credit">' . sprintf(
				/* translators: %s: link to the ArtInAR website. */
				esc_html__( '3D and AR by %s', 'artinar' ),
				'<a href="' . esc_url( 'https://artinar.app/' ) . '" target="_blank" rel="noopener">ArtInAR</a>'
			) . '</p>';
		}
		$html .= '</div>';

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
	 * Whether sales after a 3D view are counted.
	 *
	 * @return bool
	 */
	private static function tracks_sales(): bool {
		return 1 === (int) get_option( 'artinar_track_sales', 1 );
	}

	/**
	 * Count the artworks in a fresh order: those the buyer viewed in 3D or AR
	 * first, and those whose button they saw but did not use.
	 *
	 * The product page remembers in the visitor's own browser which artworks were
	 * seen and opened; this page compares that with the order and reports it. The
	 * order never leaves the shop: only the artwork, a count and the line price.
	 * Runs on wp_footer so classic and block checkouts are both covered.
	 *
	 * @return void
	 */
	public function report_sales(): void {
		if ( ! self::tracks_sales() || ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( 'order-received' ) ) {
			return;
		}

		$order_id = absint( get_query_var( 'order-received' ) );
		$order    = $order_id ? wc_get_order( $order_id ) : false;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The order key is WooCommerce's own proof of access to this page.
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';

		if ( ! $order instanceof \WC_Order || '' === $key || ! hash_equals( $order->get_order_key(), $key ) || $order->has_status( 'failed' ) ) {
			return;
		}

		$items = array();
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}

			$product = $item->get_product();
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}

			$artwork_id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
			$code       = self::code_of( $this->preview_url( $product ) );

			if ( '' === $code && $product->get_parent_id() ) {
				$parent = wc_get_product( $artwork_id );
				$code   = $parent instanceof \WC_Product ? self::code_of( $this->preview_url( $parent ) ) : '';
			}

			if ( '' === $code ) {
				continue;
			}

			$items[] = array(
				'p' => $artwork_id,
				'c' => $code,
				'v' => round( (float) $item->get_total(), 2 ),
			);
		}

		if ( ! $items ) {
			return;
		}

		$data = array(
			'url'   => trailingslashit( ARTINAR_API_BASE ) . 'api/v1/events',
			'order' => substr( wp_hash( $order->get_order_key() ), 0, 12 ),
			'cur'   => $order->get_currency(),
			'items' => $items,
		);

		wp_print_inline_script_tag(
			'(function (d) {' .
			'try {' .
			'var viewed = JSON.parse(localStorage.getItem("artinar_viewed") || "{}");' .
			'var seen = JSON.parse(localStorage.getItem("artinar_seen") || "{}");' .
			'var done = JSON.parse(localStorage.getItem("artinar_orders") || "[]");' .
			'if (done.indexOf(d.order) !== -1 || !navigator.sendBeacon) return;' .
			'var now = Date.now();' .
			'd.items.forEach(function (i) {' .
			'var recent = function (list) { return list[i.p] && now - list[i.p] <= 2592e6; };' .
			'var e = recent(viewed) ? "purchase" : (recent(seen) ? "purchase_no_3d" : "");' .
			'if (!e) return;' .
			'navigator.sendBeacon(d.url, new Blob([JSON.stringify({ c: i.c, e: e, v: i.v, cur: d.cur })], { type: "text/plain" }));' .
			'});' .
			'done.push(d.order);' .
			'localStorage.setItem("artinar_orders", JSON.stringify(done.slice(-20)));' .
			'} catch (e) {}' .
			'})(' . wp_json_encode( $data ) . ');'
		);
	}

	/**
	 * The short code at the end of a preview link, which identifies the artwork
	 * to the platform.
	 *
	 * @param string $url Preview URL.
	 * @return string
	 */
	private static function code_of( string $url ): string {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$code = basename( untrailingslashit( $path ) );

		return 1 === preg_match( '/^[A-Za-z0-9]{3,16}$/', $code ) ? $code : '';
	}

	/**
	 * The HTML this plugin is allowed to output.
	 *
	 * @return array<string, array<string, bool>>
	 */
	private static function allowed_html(): array {
		$container = array( 'class' => true );
		foreach ( array( 'data-preview', 'data-product', 'data-variations', 'data-models', 'data-variation-models' ) as $attribute ) {
			$container[ $attribute ] = true;
		}
		foreach ( self::SETTING_ATTRIBUTES as $attribute ) {
			$container[ $attribute ] = true;
		}

		return array(
			'div' => $container,
			'p'   => array( 'class' => true ),
			'a'   => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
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
		$key = self::preview_meta_key();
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

		$key        = self::preview_meta_key();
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
	 * The GLB and USDZ files of a product, as synced by the platform.
	 *
	 * @param int $post_id Product or variation ID.
	 * @return array{glb: string, usdz: string}
	 */
	private function model_urls( int $post_id ): array {
		return array(
			'glb'  => $this->get_model_url( 'art_in_ar_glb_url', $post_id ),
			'usdz' => $this->get_model_url( 'art_in_ar_usdz_url', $post_id ),
		);
	}

	/**
	 * Model files per variation, keyed by variation ID, already encoded.
	 *
	 * @param \WC_Product $product Product.
	 * @return array<int, string>
	 */
	private function variation_models( \WC_Product $product ): array {
		if ( ! $product->is_type( 'variable' ) ) {
			return array();
		}

		$models = array();
		foreach ( $product->get_children() as $variation_id ) {
			$encoded = self::encode_models( $this->model_urls( (int) $variation_id ) );
			if ( '' !== $encoded ) {
				$models[ (int) $variation_id ] = $encoded;
			}
		}

		return $models;
	}

	/**
	 * Encode a GLB and USDZ URL as "glb|usdz", or an empty string without either.
	 *
	 * Only https URLs pass: these end up in AR viewers outside the browser.
	 *
	 * @param array{glb: string, usdz: string} $models Model URLs.
	 * @return string
	 */
	private static function encode_models( array $models ): string {
		$glb  = 0 === strpos( $models['glb'], 'https://' ) ? $models['glb'] : '';
		$usdz = 0 === strpos( $models['usdz'], 'https://' ) ? $models['usdz'] : '';

		return '' === $glb && '' === $usdz ? '' : rawurlencode( $glb ) . '|' . rawurlencode( $usdz );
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
				'sanitize_callback' => array( $this, 'sanitize_meta_key' ),
				'default'           => self::DEFAULT_PREVIEW_META_KEY,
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
			'artinar_qr_display',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_qr_display' ),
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
			'artinar_direct_ar',
			array(
				'type'              => 'boolean',
				'default'           => 1,
				'sanitize_callback' => array( $this, 'sanitize_bool' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_show_credit',
			array(
				'type'              => 'boolean',
				'default'           => 0,
				'sanitize_callback' => array( $this, 'sanitize_bool' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_track_sales',
			array(
				'type'              => 'boolean',
				'default'           => 1,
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
		// Living product image.
		register_setting(
			'artinar',
			'artinar_living_image',
			array(
				'type'              => 'boolean',
				'default'           => 0,
				'sanitize_callback' => array( $this, 'sanitize_bool' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_living_mode',
			array(
				'type'              => 'string',
				'default'           => 'tilt',
				'sanitize_callback' => array( $this, 'sanitize_living_mode' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_living_strength',
			array(
				'type'              => 'integer',
				'default'           => self::LIVING_STRENGTH_DEFAULT,
				'sanitize_callback' => array( $this, 'sanitize_living_strength' ),
			)
		);
		register_setting(
			'artinar',
			'artinar_living_selector',
			array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => array( $this, 'sanitize_living_selector' ),
			)
		);

		add_settings_section(
			'artinar_button',
			__( 'Button', 'artinar' ),
			function () {
				echo '<p>' . esc_html__( 'How the AR button looks in your shop. Every setting here can be overridden per placement with a shortcode attribute.', 'artinar' ) . '</p>';
			},
			'artinar'
		);

		add_settings_field(
			'artinar_button_text',
			__( 'Button text', 'artinar' ),
			array( $this, 'field_text' ),
			'artinar',
			'artinar_button',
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
			'artinar_button',
			array(
				'option'      => 'artinar_fallback_text',
				'placeholder' => __( 'For the best experience, view this product in 3D on your phone.', 'artinar' ),
			)
		);
		add_settings_field(
			'artinar_button_style',
			__( 'Button style', 'artinar' ),
			array( $this, 'field_select_style' ),
			'artinar',
			'artinar_button',
			array( 'option' => 'artinar_button_style' )
		);
		add_settings_field(
			'artinar_button_width',
			__( 'Button width', 'artinar' ),
			array( $this, 'field_select_width' ),
			'artinar',
			'artinar_button',
			array( 'option' => 'artinar_button_width' )
		);
		add_settings_field(
			'artinar_accent_color',
			__( 'Accent colour', 'artinar' ),
			array( $this, 'field_color' ),
			'artinar',
			'artinar_button',
			array( 'option' => 'artinar_accent_color' )
		);
		add_settings_field(
			'artinar_show_icon',
			__( 'Show AR icon on the button', 'artinar' ),
			array( $this, 'field_checkbox' ),
			'artinar',
			'artinar_button',
			array(
				'option'  => 'artinar_show_icon',
				'default' => 0,
			)
		);
		add_settings_field( 'artinar_enable_hook', __( 'Automatically display via hook', 'artinar' ), array( $this, 'field_checkbox' ), 'artinar', 'artinar_button', array( 'option' => 'artinar_enable_hook' ) );
		add_settings_field( 'artinar_hook_position', __( 'Hook position', 'artinar' ), array( $this, 'field_select_hook' ), 'artinar', 'artinar_button', array( 'option' => 'artinar_hook_position' ) );

		add_settings_section(
			'artinar_devices',
			__( 'Phones & desktop', 'artinar' ),
			function () {
				echo '<p>' . esc_html__( 'What visitors see on a phone and on a computer. A phone opens AR itself; a computer cannot, so it shows a code to scan or the artwork in 3D.', 'artinar' ) . '</p>';
			},
			'artinar'
		);

		add_settings_field(
			'artinar_direct_ar',
			__( 'Open AR straight away on phones', 'artinar' ),
			array( $this, 'field_checkbox' ),
			'artinar',
			'artinar_devices',
			array(
				'option'      => 'artinar_direct_ar',
				'default'     => 1,
				'description' => __( 'A tap on the button puts the artwork on the wall right away, with the phone\'s own AR viewer. Switch this off to show the preview page with tips first.', 'artinar' ),
			)
		);
		add_settings_field(
			'artinar_mobile_qr',
			__( 'Also show the QR on phones', 'artinar' ),
			array( $this, 'field_checkbox' ),
			'artinar',
			'artinar_devices',
			array(
				'option'      => 'artinar_mobile_qr',
				'default'     => 0,
				'description' => __( 'Off by default: a phone can open AR itself, so the code is mainly there to hand the artwork to someone standing next to you.', 'artinar' ),
			)
		);
		add_settings_field( 'artinar_enable_qr', __( 'Show QR on desktop/unsupported', 'artinar' ), array( $this, 'field_checkbox' ), 'artinar', 'artinar_devices', array( 'option' => 'artinar_enable_qr' ) );
		add_settings_field(
			'artinar_qr_display',
			__( 'QR on desktop', 'artinar' ),
			array( $this, 'field_select_qr_display' ),
			'artinar',
			'artinar_devices',
			array(
				'option'      => 'artinar_qr_display',
				'description' => __( 'In a popup, the product page shows only the button; the code appears once a visitor clicks it. The live preview shows the button with the popup opened underneath.', 'artinar' ),
			)
		);
		add_settings_field(
			'artinar_desktop_button',
			__( 'Also show the button on desktop', 'artinar' ),
			array( $this, 'field_checkbox' ),
			'artinar',
			'artinar_devices',
			array(
				'option'      => 'artinar_desktop_button',
				'default'     => 0,
				'description' => __( 'With the code on the page, adds a button that opens the artwork in 3D in a popup on the computer itself. With the code in a popup, the 3D view is always next to the code.', 'artinar' ),
			)
		);

		add_settings_section(
			'artinar_qr',
			__( 'QR code', 'artinar' ),
			array( $this, 'render_qr_section' ),
			'artinar'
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
			'artinar_living',
			__( 'Living product image', 'artinar' ),
			function () {
				echo '<p>' . esc_html__( 'Brings the main product photo to life on a computer: as the mouse moves over it, the artwork tilts gently towards it and catches the light, and settles back when the mouse leaves. The photo loads as usual first; the effect only starts once the page has finished loading. Phones, tablets and visitors who ask their system for less motion keep the plain photo.', 'artinar' ) . '</p>';
			},
			'artinar'
		);

		add_settings_field(
			'artinar_living_image',
			__( 'Living product image', 'artinar' ),
			array( $this, 'field_checkbox' ),
			'artinar',
			'artinar_living',
			array(
				'option'      => 'artinar_living_image',
				'default'     => 0,
				'description' => __( 'Off unless you switch it on.', 'artinar' ),
			)
		);
		add_settings_field(
			'artinar_living_mode',
			__( 'Display', 'artinar' ),
			array( $this, 'field_select_living_mode' ),
			'artinar',
			'artinar_living',
			array( 'option' => 'artinar_living_mode' )
		);
		add_settings_field(
			'artinar_living_strength',
			__( 'Strength', 'artinar' ),
			array( $this, 'field_living_strength' ),
			'artinar',
			'artinar_living',
			array( 'option' => 'artinar_living_strength' )
		);
		add_settings_field(
			'artinar_living_selector',
			__( 'Image selector', 'artinar' ),
			array( $this, 'field_text' ),
			'artinar',
			'artinar_living',
			array(
				'option'      => 'artinar_living_selector',
				'placeholder' => self::LIVING_SELECTOR_DEFAULT,
				'description' => sprintf(
					/* translators: %s: the HTML attribute a theme can put on its own image container. */
					__( 'Optional. The CSS selector of the main product image; the first match is used. Empty means the standard WooCommerce product gallery. A theme can also put %s on its own image container instead.', 'artinar' ),
					'data-artinar-living="1"'
				),
			)
		);

		add_settings_section(
			'artinar_advanced',
			__( 'Advanced', 'artinar' ),
			function () {
				echo '<p>' . esc_html__( 'Technical settings and what the plugin shares. Most shops never need to change these.', 'artinar' ) . '</p>';
			},
			'artinar'
		);

		add_settings_field(
			'artinar_preview_meta_key',
			__( 'Preview URL meta key', 'artinar' ),
			array( $this, 'field_text' ),
			'artinar',
			'artinar_advanced',
			array(
				'option'      => 'artinar_preview_meta_key',
				'placeholder' => 'art_in_ar_preview_url',
			)
		);
		add_settings_field(
			'artinar_show_credit',
			__( 'Credit ArtInAR', 'artinar' ),
			array( $this, 'field_checkbox' ),
			'artinar',
			'artinar_advanced',
			array(
				'option'      => 'artinar_show_credit',
				'default'     => 0,
				'description' => __( 'Shows a small "3D and AR by ArtInAR" link under the button. Off unless you switch it on; thank you if you do.', 'artinar' ),
			)
		);
		add_settings_field(
			'artinar_track_sales',
			__( 'Count sales after a 3D view', 'artinar' ),
			array( $this, 'field_checkbox' ),
			'artinar',
			'artinar_advanced',
			array(
				'option'      => 'artinar_track_sales',
				'default'     => 1,
				'description' => __( 'Shows in your ArtInAR dashboard how many artworks were bought after a visitor viewed them in 3D or AR, and for how much, compared with visitors who only saw the button. The visitor\'s browser remembers for 30 days which artworks were seen and viewed; only counts and the price of the artwork are sent.', 'artinar' ),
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
	}

	/**
	 * The live preview of the button and the QR card. It sits beside the tabs
	 * rather than inside one, so it stays in view while the button, the device
	 * behaviour or the card is being adjusted.
	 *
	 * @return void
	 */
	private function render_preview(): void {
		echo '<div class="artinar-preview">';
		echo '<p class="artinar-preview-label">' . esc_html__( 'Live preview — how the card looks on a computer. Changes show here before you save.', 'artinar' ) . '</p>';
		echo '<div class="artinar-preview-stage art-in-ar-buttons"></div>';
		echo '</div>';
	}

	/**
	 * The tabs of the settings page and the sections each one holds.
	 *
	 * @return array<string, array{label: string, sections: string[], preview: bool}>
	 */
	private function settings_tabs(): array {
		return array(
			'button'   => array(
				'label'    => __( 'Button', 'artinar' ),
				'sections' => array( 'artinar_button' ),
				'preview'  => true,
			),
			'devices'  => array(
				'label'    => __( 'Phones & desktop', 'artinar' ),
				'sections' => array( 'artinar_devices' ),
				'preview'  => true,
			),
			'qr'       => array(
				'label'    => __( 'QR code', 'artinar' ),
				'sections' => array( 'artinar_qr', 'artinar_qr_card' ),
				'preview'  => true,
			),
			'living'   => array(
				'label'    => __( 'Living product image', 'artinar' ),
				'sections' => array( 'artinar_living' ),
				'preview'  => false,
			),
			'advanced' => array(
				'label'    => __( 'Advanced', 'artinar' ),
				'sections' => array( 'artinar_advanced' ),
				'preview'  => false,
			),
		);
	}

	/**
	 * Render the given settings sections, like do_settings_sections() does for a
	 * whole page. The tab already names its first section, so only the sections
	 * after it get a heading of their own.
	 *
	 * @param string[] $section_ids Sections to render, in order.
	 * @return void
	 */
	private function render_settings_sections( array $section_ids ): void {
		global $wp_settings_sections, $wp_settings_fields;

		foreach ( $section_ids as $i => $id ) {
			$section = $wp_settings_sections['artinar'][ $id ] ?? null;
			if ( ! $section ) {
				continue;
			}

			if ( $i > 0 && '' !== (string) $section['title'] ) {
				echo '<h2>' . esc_html( $section['title'] ) . '</h2>';
			}
			if ( is_callable( $section['callback'] ) ) {
				call_user_func( $section['callback'], $section );
			}
			if ( ! empty( $wp_settings_fields['artinar'][ $id ] ) ) {
				echo '<table class="form-table" role="presentation">';
				do_settings_fields( 'artinar', $id );
				echo '</table>';
			}
		}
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
			// Tabs on the left, the live preview beside them; below 1100px the
			// preview drops under the form.
			'.artinar-settings .artinar-tabs{margin-bottom:8px;}'
			. '.artinar-settings-layout{display:flex;gap:24px;align-items:flex-start;}'
			. '.artinar-settings-form{flex:1 1 auto;min-width:0;max-width:60em;}'
			. '.artinar-settings-aside{flex:0 0 380px;position:sticky;top:46px;}'
			. '.artinar-no-preview .artinar-settings-aside{display:none;}'
			. '.artinar-tab-panel > p:first-child{margin-top:16px;}'
			// The popup opens inline in the preview; fit it to the column and stack
			// the 3D view above the code, as it does on a narrow screen in the shop.
			. '.artinar-preview .art-in-ar-dialog{width:100%;max-width:100%;}'
			. '.artinar-preview .art-in-ar-dialog--viewer .art-in-ar-dialog-content{flex-direction:column;}'
			. '.artinar-preview .art-in-ar-dialog--viewer .art-in-ar-qr--in-dialog{flex:0 0 auto;}'
			. '.artinar-preview .art-in-ar-viewer{height:260px;flex:0 0 auto;}'
			. '@media (max-width:1100px){.artinar-settings-layout{flex-direction:column-reverse;}.artinar-settings-aside{position:static;flex-basis:auto;width:100%;max-width:60em;}}'
			. '.artinar-preview{margin:12px 0 20px;padding:16px;background:#fff;border:1px solid #c3c4c7;border-radius:4px;max-width:60em;}'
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
			'artinar_qr_display'         => array( 'data-qr-display', 'popup' ),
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
		$tabs = $this->settings_tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which tab is open.
		$active = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		if ( ! isset( $tabs[ $active ] ) ) {
			$active = 'button';
		}

		echo '<div class="wrap artinar-settings">';
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Art In AR settings', 'artinar' ) . '</h1> ';
		echo '<a class="page-title-action" href="' . esc_url( admin_url( 'options-general.php?page=artinar-setup' ) ) . '">' . esc_html__( 'Run setup wizard', 'artinar' ) . '</a>';
		echo '<hr class="wp-header-end" />';

		// Real links, so the tabs also work without JavaScript; the script turns
		// them into instant switches.
		echo '<nav class="nav-tab-wrapper artinar-tabs">';
		foreach ( $tabs as $key => $tab ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s" data-artinar-tab-link="%3$s"%4$s>%5$s</a>',
				esc_url( add_query_arg( 'tab', $key, admin_url( 'options-general.php?page=artinar' ) ) ),
				$key === $active ? ' nav-tab-active' : '',
				esc_attr( $key ),
				$key === $active ? ' aria-current="page"' : '',
				esc_html( $tab['label'] )
			);
		}
		echo '</nav>';

		echo '<div class="artinar-settings-layout' . ( $tabs[ $active ]['preview'] ? '' : ' artinar-no-preview' ) . '">';

		// One form for every tab: a hidden panel still submits its fields, so
		// saving on one tab never clears the settings on another.
		echo '<form method="post" action="options.php" class="artinar-settings-form">';
		settings_fields( 'artinar' );
		foreach ( $tabs as $key => $tab ) {
			printf(
				'<div class="artinar-tab-panel" data-artinar-panel="%1$s" data-artinar-preview="%2$s"%3$s>',
				esc_attr( $key ),
				$tab['preview'] ? '1' : '0',
				$key === $active ? '' : ' hidden'
			);
			$this->render_settings_sections( $tab['sections'] );
			if ( 'advanced' === $key ) {
				$this->render_shortcode_help();
			}
			echo '</div>';
		}
		submit_button();
		echo '</form>';

		echo '<aside class="artinar-settings-aside">';
		$this->render_preview();
		echo '</aside>';

		echo '</div>';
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
			'qr_display'      => __( 'popup or inline — the code behind the button, or straight on the page.', 'artinar' ),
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

		if ( ! empty( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( (string) $args['description'] ) . '</p>';
		}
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
	 * Select QR display callback.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function field_select_qr_display( array $args ): void {
		$labels = array(
			'popup'  => __( 'In a popup, behind the button', 'artinar' ),
			'inline' => __( 'Straight on the product page', 'artinar' ),
		);
		$this->render_select( $args['option'] ?? '', $labels, 'popup' );

		if ( ! empty( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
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
	 * Select living image display callback.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function field_select_living_mode( array $args ): void {
		$labels = array(
			'tilt'  => __( 'Light tilt — the photo itself, for every product', 'artinar' ),
			'model' => __( '3D model — the artwork\'s own model, once it has loaded', 'artinar' ),
		);
		$this->render_select( $args['option'] ?? '', $labels, 'tilt' );
		echo '<p class="description">' . esc_html__( 'The 3D model shows the real canvas, edges and all, and costs the visitor a download of a few megabytes in the background. Products without a model, or whose model cannot load, get the light tilt instead.', 'artinar' ) . '</p>';
	}

	/**
	 * Living image strength field callback.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function field_living_strength( array $args ): void {
		$option = $args['option'] ?? '';
		$value  = $this->sanitize_living_strength( get_option( $option, self::LIVING_STRENGTH_DEFAULT ) );
		printf(
			'<input type="number" name="%1$s" id="%1$s" value="%2$d" min="%3$d" max="%4$d" step="1" class="small-text" /> %5$s',
			esc_attr( $option ),
			(int) $value,
			(int) self::LIVING_STRENGTH_MIN,
			(int) self::LIVING_STRENGTH_MAX,
			esc_html__( 'degrees', 'artinar' )
		);
		/* translators: %d: the default tilt in degrees. */
		echo '<p class="description">' . esc_html( sprintf( __( 'How far the artwork tilts at most, from 2 to 15 degrees. %d is a calm default.', 'artinar' ), self::LIVING_STRENGTH_DEFAULT ) ) . '</p>';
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
		echo '<p class="description">' . esc_html__( 'Leave empty to follow the accent colour on the Button tab, which falls back to black.', 'artinar' ) . '</p>';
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
	 * Sanitize where the QR card is shown.
	 *
	 * @param mixed $val Value to sanitize.
	 * @return string
	 */
	public function sanitize_qr_display( $val ): string {
		$val = strtolower( trim( (string) $val ) );
		return in_array( $val, self::QR_DISPLAYS, true ) ? $val : 'popup';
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
	 * Sanitize the living image display.
	 *
	 * @param mixed $val Value to sanitize.
	 * @return string
	 */
	public function sanitize_living_mode( $val ): string {
		$val = strtolower( trim( (string) $val ) );
		return in_array( $val, self::LIVING_MODES, true ) ? $val : 'tilt';
	}

	/**
	 * Sanitize the living image's maximum tilt in degrees.
	 *
	 * @param mixed $val Value to sanitize.
	 * @return int
	 */
	public function sanitize_living_strength( $val ): int {
		$val = trim( (string) $val );
		if ( '' === $val || ! is_numeric( $val ) ) {
			return self::LIVING_STRENGTH_DEFAULT;
		}
		return (int) min( self::LIVING_STRENGTH_MAX, max( self::LIVING_STRENGTH_MIN, (int) round( (float) $val ) ) );
	}

	/**
	 * Sanitize the CSS selector of the product image to bring to life.
	 *
	 * The value only ever reaches document.querySelector() through JSON, so it
	 * cannot break out of anything; this keeps it to one plain line of a
	 * reasonable length. Combinators (>) and escapes (\:) stay, since utility
	 * class themes need them. An invalid selector is caught in the browser.
	 *
	 * @param mixed $val Value to sanitize.
	 * @return string
	 */
	public function sanitize_living_selector( $val ): string {
		$val = trim( preg_replace( '/[\x00-\x1F\x7F{};]+/', ' ', wp_strip_all_tags( (string) $val ) ) );
		$val = trim( preg_replace( '/\s+/', ' ', $val ) );

		return substr( $val, 0, 200 );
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
