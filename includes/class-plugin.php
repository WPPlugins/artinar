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
	 * Map of resolved settings keys to the data attribute carrying a per-instance override.
	 *
	 * Only settings that differ from the site-wide value are written to the markup,
	 * so a plain [art_in_ar_buttons] keeps producing the same HTML as before.
	 *
	 * @var array<string, string>
	 */
	private const SETTING_ATTRIBUTES = array(
		'buttonText'   => 'data-text',
		'fallbackText' => 'data-fallback',
		'enableQR'     => 'data-qr',
		'qrTitle'      => 'data-qr-title',
		'qrNote'       => 'data-qr-note',
		'buttonStyle'  => 'data-style',
		'buttonWidth'  => 'data-width',
		'accentColor'  => 'data-color',
		'showIcon'     => 'data-icon',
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

		$this->enqueue( 1 === (int) get_option( 'artinar_enable_qr', 1 ) );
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
			'buttonText'   => self::text_option( 'artinar_button_text', __( 'View on your wall', 'artinar' ) ),
			'fallbackText' => self::text_option( 'artinar_fallback_text', __( 'For the best experience, view this product in 3D on your phone.', 'artinar' ) ),
			'enableQR'     => 1 === (int) get_option( 'artinar_enable_qr', 1 ),
			'qrTitle'      => self::text_option( 'artinar_qr_title', __( 'See this artwork on your own wall', 'artinar' ) ),
			'qrNote'       => self::text_option( 'artinar_qr_note', __( 'Scan the code with your phone to view it in your room.', 'artinar' ) ),
			'buttonStyle'  => $this->sanitize_style( get_option( 'artinar_button_style', 'theme' ) ),
			'buttonWidth'  => $this->sanitize_width( get_option( 'artinar_button_width', 'full' ) ),
			'accentColor'  => $this->sanitize_color( get_option( 'artinar_accent_color', '' ) ),
			'showIcon'     => 1 === (int) get_option( 'artinar_show_icon', 0 ),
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
				'id'         => '',
				'product_id' => '',
				'text'       => '',
				'fallback'   => '',
				'qr'         => '',
				'qr_title'   => '',
				'qr_note'    => '',
				'style'      => '',
				'color'      => '',
				'width'      => '',
				'icon'       => '',
				'class'      => '',
			),
			is_array( $atts ) ? $atts : array(),
			'art_in_ar_buttons'
		);

		$overrides = array(
			'buttonText'   => '' !== $atts['text'] ? sanitize_text_field( $atts['text'] ) : null,
			'fallbackText' => '' !== $atts['fallback'] ? sanitize_text_field( $atts['fallback'] ) : null,
			'enableQR'     => self::to_bool( $atts['qr'] ),
			'qrTitle'      => '' !== $atts['qr_title'] ? sanitize_text_field( $atts['qr_title'] ) : null,
			'qrNote'       => '' !== $atts['qr_note'] ? sanitize_text_field( $atts['qr_note'] ) : null,
			'buttonStyle'  => '' !== $atts['style'] ? $this->sanitize_style( $atts['style'] ) : null,
			'buttonWidth'  => '' !== $atts['width'] ? $this->sanitize_width( $atts['width'] ) : null,
			'accentColor'  => '' !== $atts['color'] ? $this->sanitize_color( $atts['color'] ) : null,
			'showIcon'     => self::to_bool( $atts['icon'] ),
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

		$this->enqueue( ! empty( $settings['enableQR'] ) );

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
		// QR fields.
		add_settings_field( 'artinar_enable_qr', __( 'Show QR on desktop/unsupported', 'artinar' ), array( $this, 'field_checkbox' ), 'artinar', 'artinar_main', array( 'option' => 'artinar_enable_qr' ) );
		add_settings_field(
			'artinar_qr_title',
			__( 'QR title', 'artinar' ),
			array( $this, 'field_text' ),
			'artinar',
			'artinar_main',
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
			'artinar_main',
			array(
				'option'      => 'artinar_qr_note',
				'placeholder' => __( 'Scan the code with your phone to view it in your room.', 'artinar' ),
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
	 * Render settings page.
	 *
	 * @return void
	 */
	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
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
			'product_id' => __( 'Product to show, so the shortcode also works on pages, posts and templates. Defaults to the current product.', 'artinar' ),
			'text'       => __( 'Button label for this placement.', 'artinar' ),
			'style'      => __( 'theme, filled or outline.', 'artinar' ),
			'color'      => __( 'Accent colour as a hex code, for example #4f39f6.', 'artinar' ),
			'width'      => __( 'full or auto.', 'artinar' ),
			'icon'       => __( 'yes or no — show the AR icon on the button.', 'artinar' ),
			'qr'         => __( 'yes or no — show the QR code on desktop.', 'artinar' ),
			'qr_title'   => __( 'Heading above the QR code.', 'artinar' ),
			'qr_note'    => __( 'Text below the QR code.', 'artinar' ),
			'fallback'   => __( 'Text shown when neither AR nor the QR code is available.', 'artinar' ),
			'class'      => __( 'Extra CSS classes on the wrapper.', 'artinar' ),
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
		printf( '<label><input type="checkbox" name="%1$s" value="1" %2$s /> %3$s</label>', esc_attr( $option ), checked( 1, $value, false ), esc_html__( 'Enable', 'artinar' ) );
	}

	/**
	 * Colour field callback.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function field_color( array $args ): void {
		$option = $args['option'] ?? '';
		$value  = (string) get_option( $option, '' );
		printf( '<input type="text" name="%1$s" id="%1$s" value="%2$s" class="regular-text code" placeholder="#4f39f6" />', esc_attr( $option ), esc_attr( $value ) );
		echo '<p class="description">' . esc_html__( "Leave empty to use your theme's own colours.", 'artinar' ) . '</p>';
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
}
