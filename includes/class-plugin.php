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
	 * Enqueue assets.
	 *
	 * @return void
	 */
	public function enqueue_assets(): void {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}

		global $product;
		if ( ! $product instanceof \WC_Product ) {
			$product = wc_get_product( get_the_ID() );
			if ( ! $product instanceof \WC_Product ) {
				return;
			}
		}

		$preview_key = (string) get_option( 'artinar_preview_meta_key', 'art_in_ar_preview_url' );

		// For variable products, collect per-variation preview URLs.
		$variations_data = array();
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $vid ) {
				$v_preview = $this->get_model_url( $preview_key, $vid );
				if ( '' !== $v_preview ) {
					$variations_data[ $vid ] = array(
						'preview' => $v_preview,
					);
				}
			}
		}

		// Always enqueue on product pages; the JS handles visibility based on data attributes.

		wp_enqueue_style( 'artinar-css', ARTINAR_URL . 'assets/css/artinar.css', array(), ARTINAR_VERSION );

		$enable_qr = ( 1 === (int) get_option( 'artinar_enable_qr', 1 ) );
		$js_deps   = array();

		// Only load the QR library when the feature is enabled.
		if ( $enable_qr ) {
			wp_register_script(
				'qr-code-styling',
				ARTINAR_URL . 'assets/js/qr-code-styling.min.js',
				array(),
				'1.9.2',
				true
			);
			$js_deps[] = 'qr-code-styling';
		}

		wp_register_script(
			'artinar-js',
			ARTINAR_URL . 'assets/js/artinar.js',
			$js_deps,
			ARTINAR_VERSION,
			true
		);

		$localize_data = array(
			'buttonText'   => self::text_option( 'artinar_button_text', __( 'View on your wall', 'artinar' ) ),
			'fallbackText' => self::text_option( 'artinar_fallback_text', __( 'For the best experience, view this product in 3D on your phone.', 'artinar' ) ),
			'enableQR'     => $enable_qr,
			'qrTitle'      => self::text_option( 'artinar_qr_title', __( 'See this artwork on your own wall', 'artinar' ) ),
			'qrNote'       => self::text_option( 'artinar_qr_note', __( 'Scan the code with your phone to view it in your room.', 'artinar' ) ),
		);

		if ( ! empty( $variations_data ) ) {
			$localize_data['variations'] = $variations_data;
		}

		wp_localize_script( 'artinar-js', 'artinar', $localize_data );

		wp_enqueue_script( 'artinar-js' );
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function shortcode( $atts ): string {
		unset( $atts );
		return $this->get_markup();
	}

	/**
	 * Render buttons.
	 *
	 * @return void
	 */
	public function render_buttons(): void {
		// Output contains safe HTML markup built with properly escaped attributes.
		echo wp_kses_post( $this->get_markup() );
	}

	/**
	 * Get markup.
	 *
	 * @return string
	 */
	private function get_markup(): string {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return '';
		}

		global $product;
		if ( ! $product instanceof \WC_Product ) {
			$product = wc_get_product( get_the_ID() );
			if ( ! $product instanceof \WC_Product ) {
				return '';
			}
		}

		$preview_key = (string) get_option( 'artinar_preview_meta_key', 'art_in_ar_preview_url' );

		$product_id = $product->get_id();

		$preview_url = $this->get_model_url( $preview_key, $product_id );

		if ( '' === $preview_url ) {
			// For variable products, still render the container if any variation has a preview URL.
			if ( ! $product->is_type( 'variable' ) ) {
				return '';
			}
			$has_variation_preview = false;
			foreach ( $product->get_children() as $vid ) {
				if ( '' !== $this->get_model_url( $preview_key, $vid ) ) {
					$has_variation_preview = true;
					break;
				}
			}
			if ( ! $has_variation_preview ) {
				return '';
			}
		}

		// Data attribute consumed by the front-end JS: the AR interstitial URL.
		$container  = '<div class="art-in-ar-buttons"><div class="art-in-ar-container"'
			. ' data-preview="' . esc_url( $preview_url ) . '">';
		$container .= '<p class="art-in-ar-message"></p>';
		$container .= '</div></div>';
		return $container;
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
		/* translators: %s: the shortcode tag users can place to render the AR buttons. */
		echo '<p>' . sprintf( esc_html__( 'Use the %s shortcode to place the buttons manually.', 'artinar' ), '<code>[art_in_ar_buttons]</code>' ) . '</p>';
		echo '</div>';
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
		$value  = (int) get_option( $option, 1 );
		printf( '<label><input type="checkbox" name="%1$s" value="1" %2$s /> %3$s</label>', esc_attr( $option ), checked( 1, $value, false ), esc_html__( 'Enable', 'artinar' ) );
	}

	/**
	 * Select hook field callback.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function field_select_hook( array $args ): void {
		$option = $args['option'] ?? '';
		$value  = (string) get_option( $option, 'woocommerce_before_add_to_cart_button' );
		$labels = array(
			'woocommerce_before_add_to_cart_button' => __( 'Before the Add to cart button', 'artinar' ),
			'woocommerce_after_add_to_cart_button'  => __( 'After the Add to cart button', 'artinar' ),
			'woocommerce_single_product_summary'    => __( 'Product summary (below title)', 'artinar' ),
		);
		echo '<select name="' . esc_attr( $option ) . '" id="' . esc_attr( $option ) . '">';
		foreach ( self::ALLOWED_HOOKS as $hook ) {
			$label = $labels[ $hook ] ?? $hook;
			printf( '<option value="%1$s" %3$s>%2$s</option>', esc_attr( $hook ), esc_html( $label ), selected( $value, $hook, false ) );
		}
		echo '</select>';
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
}
