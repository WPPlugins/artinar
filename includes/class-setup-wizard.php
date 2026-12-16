<?php
/**
 * Setup wizard shown on activation.
 *
 * Guides the merchant through connecting the store to the ArtInAR (Wall)
 * back-end and configuring how the AR button is displayed.
 *
 * @package ArtInAR
 */

namespace ArtInAR;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activation setup wizard.
 */
class Setup_Wizard {

	/**
	 * Admin page slug.
	 */
	private const PAGE = 'artinar-setup';

	/**
	 * Parent page the wizard is (invisibly) attached to.
	 */
	private const PARENT = 'options-general.php';

	/**
	 * Transient holding the cached plan status from Wall.
	 */
	private const STATUS_TRANSIENT = 'artinar_status';

	/**
	 * How long the plan status stays cached.
	 */
	private const STATUS_TTL = 12 * HOUR_IN_SECONDS;

	/**
	 * Rate limit for the live progress view, which refreshes past the cache above.
	 */
	private const PROGRESS_POLL_TRANSIENT = 'artinar_status_poll';

	/**
	 * How long the progress view keeps a freshly fetched status before asking again.
	 */
	private const PROGRESS_POLL_TTL = 30;

	/**
	 * Option holding the furthest wizard step the merchant reached.
	 */
	private const PROGRESS_OPTION = 'artinar_wizard_step';

	/**
	 * Option set once the merchant has waved away the upgrade suggestion.
	 */
	private const UPSELL_DISMISSED_OPTION = 'artinar_upsell_dismissed';

	/**
	 * User meta storing the plan the limit notice was dismissed for.
	 */
	private const NOTICE_DISMISSED_META = 'artinar_limit_notice_dismissed';

	/**
	 * User meta flag: the "almost ready" setup notice has been dismissed.
	 */
	private const SETUP_NOTICE_DISMISSED_META = 'artinar_setup_notice_dismissed';

	/**
	 * Upper bound on the product categories offered and accepted.
	 *
	 * @var int
	 */
	private const MAX_CATEGORIES = 200;

	/**
	 * How long after a sync we keep telling the merchant that conversion is running.
	 *
	 * @var int
	 */
	private const CONVERSION_WINDOW = 2 * HOUR_IN_SECONDS;

	/**
	 * Singleton instance.
	 *
	 * @var self
	 */
	private static $instance;

	/**
	 * Get the instance.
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
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_page' ) );
		add_action( 'admin_init', array( $this, 'maybe_redirect' ) );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_action( 'admin_init', array( $this, 'maybe_finish_connect' ) );
		add_action( 'admin_init', array( $this, 'maybe_refresh_status' ) );
		add_action( 'admin_notices', array( $this, 'activation_notice' ) );
		add_action( 'admin_notices', array( $this, 'plan_limit_notice' ) );
		add_action( 'admin_post_artinar_dashboard_login', array( $this, 'handle_dashboard_login' ) );
		add_action( 'admin_post_artinar_dismiss_limit_notice', array( $this, 'handle_dismiss_limit_notice' ) );
		add_action( 'admin_post_artinar_dismiss_upsell', array( $this, 'handle_dismiss_upsell' ) );
		add_action( 'admin_post_artinar_dismiss_setup_notice', array( $this, 'handle_dismiss_setup_notice' ) );
	}

	/**
	 * Register the (hidden) wizard page.
	 *
	 * @return void
	 */
	public function register_page(): void {
		$hook = add_submenu_page(
			self::PARENT,
			__( 'ArtInAR setup', 'artinar' ),
			__( 'ArtInAR setup', 'artinar' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render' )
		);
		// Keep the page reachable by URL but hide it from the Settings menu.
		remove_submenu_page( self::PARENT, self::PAGE );

		// A page that is no longer in the menu has no title as far as core is
		// concerned, and admin-header.php then hands null to strip_tags() — a
		// deprecation on PHP 8.1+. Setting the global up front keeps the
		// browser tab labelled and the log quiet.
		if ( is_string( $hook ) && '' !== $hook ) {
			add_action( 'load-' . $hook, array( $this, 'set_page_title' ) );
		}
	}

	/**
	 * Give the hidden wizard page its title back (see register_page()).
	 *
	 * @return void
	 */
	public function set_page_title(): void {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- admin-header.php reads this global before any filter runs; there is no API to title a page that was removed from the menu.
		$GLOBALS['title'] = __( 'ArtInAR setup', 'artinar' );
	}

	/**
	 * URL of a wizard step.
	 *
	 * @param string $step Step key.
	 * @return string
	 */
	private function step_url( string $step = '' ): string {
		$args = array( 'page' => self::PAGE );
		if ( '' !== $step ) {
			$args['step'] = $step;
		}
		return add_query_arg( $args, admin_url( self::PARENT ) );
	}

	/**
	 * Redirect to the wizard once, right after activation.
	 *
	 * @return void
	 */
	public function maybe_redirect(): void {
		if ( ! get_transient( 'artinar_activation_redirect' ) ) {
			return;
		}
		delete_transient( 'artinar_activation_redirect' );

		if ( wp_doing_ajax() || is_network_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// Don't hijack bulk plugin activations.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['activate-multi'] ) ) {
			return;
		}

		wp_safe_redirect( $this->step_url() );
		exit;
	}

	/**
	 * Show a notice linking to the wizard if the store is not connected yet.
	 *
	 * @return void
	 */
	public function activation_notice(): void {
		if ( ! current_user_can( 'manage_options' ) || $this->is_connected() ) {
			return;
		}
		if ( get_user_meta( get_current_user_id(), self::SETUP_NOTICE_DISMISSED_META, true ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && false !== strpos( (string) $screen->id, self::PAGE ) ) {
			return; // Not on the wizard itself.
		}
		echo '<div class="notice notice-info"><p>';
		printf(
			/* translators: %s: link to start the setup wizard. */
			esc_html__( 'ArtInAR is almost ready. %s to connect your store and start showing artwork in AR.', 'artinar' ),
			'<a href="' . esc_url( $this->step_url() ) . '"><strong>' . esc_html__( 'Run the setup wizard', 'artinar' ) . '</strong></a>'
		);
		echo '</p><p>';
		echo '<a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=artinar_dismiss_setup_notice' ), 'artinar_dismiss_setup_notice' ) ) . '">' . esc_html__( 'Dismiss', 'artinar' ) . '</a>';
		echo '</p></div>';
	}

	/**
	 * Dismiss the "almost ready" setup notice for the current user.
	 *
	 * @return void
	 */
	public function handle_dismiss_setup_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'artinar' ) );
		}
		check_admin_referer( 'artinar_dismiss_setup_notice' );

		update_user_meta( get_current_user_id(), self::SETUP_NOTICE_DISMISSED_META, '1' );

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Handle wizard form submissions.
	 *
	 * @return void
	 */
	public function handle_actions(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( empty( $_POST['artinar_wizard_action'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'artinar_wizard' );

		$action = sanitize_key( wp_unslash( $_POST['artinar_wizard_action'] ) );

		if ( 'connect' === $action ) {
			$this->process_connect();
		} elseif ( 'claim' === $action ) {
			$this->process_claim();
		} elseif ( 'save_products' === $action ) {
			$this->process_products();
		} elseif ( 'save_settings' === $action ) {
			$this->process_settings();
		}
	}

	/**
	 * The product categories to convert, as stored.
	 *
	 * An empty array means "no filter": every product in the shop is picked up.
	 *
	 * @return int[]
	 */
	private function selected_category_ids(): array {
		$stored = get_option( 'artinar_category_ids', array() );

		return is_array( $stored ) ? array_values( array_filter( array_map( 'absint', $stored ) ) ) : array();
	}

	/**
	 * WooCommerce product categories that actually hold products.
	 *
	 * @return \WP_Term[]
	 */
	private function product_categories(): array {
		if ( ! taxonomy_exists( 'product_cat' ) ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'orderby'    => 'name',
				'order'      => 'ASC',
				'number'     => self::MAX_CATEGORIES,
			)
		);

		return is_wp_error( $terms ) ? array() : $terms;
	}

	/**
	 * Read the posted category choice.
	 *
	 * Nothing ticked means "all products": that keeps the picker free of a
	 * second control whose state could contradict the checkboxes. A form that
	 * did not carry the picker at all is something else entirely — it must not
	 * silently widen the selection — and returns null for "unchanged".
	 * Term IDs are validated against the taxonomy rather than trusted.
	 *
	 * @return int[]|null
	 */
	private function posted_category_ids(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller verifies the wizard nonce.
		if ( empty( $_POST['artinar_has_category_picker'] ) ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the caller verifies the wizard nonce; every value is cast with absint and checked against the taxonomy below.
		$posted = isset( $_POST['artinar_categories'] ) ? (array) wp_unslash( $_POST['artinar_categories'] ) : array();
		$raw    = array_map( 'absint', array_filter( $posted, 'is_scalar' ) );

		$ids = array();
		foreach ( array_slice( $raw, 0, self::MAX_CATEGORIES ) as $id ) {
			if ( $id > 0 && term_exists( $id, 'product_cat' ) ) {
				$ids[] = $id;
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Change which categories are converted on a store that is already connected,
	 * and ask Wall to pick up the new selection right away.
	 *
	 * @return void
	 */
	private function process_products(): void {
		if ( ! $this->is_connected() ) {
			$this->fail( 'connect', __( 'Connect your store first.', 'artinar' ) );
		}

		$category_ids = $this->posted_category_ids() ?? $this->selected_category_ids();
		update_option( 'artinar_category_ids', $category_ids );

		$response = $this->api_post(
			'api/v1/sync',
			array( 'Authorization' => 'Bearer ' . (string) get_option( 'artinar_api_token', '' ) ),
			array( 'category_ids' => $category_ids )
		);

		if ( is_wp_error( $response ) ) {
			$this->fail( 'connect', $response->get_error_message() );
		}

		// The plan counts change as the new selection is taken in, so anything we
		// cached about the old one is stale.
		delete_transient( self::STATUS_TRANSIENT );
		delete_transient( self::STATUS_TRANSIENT . '_backoff' );
		update_option( 'artinar_conversion_started', time(), false );

		wp_safe_redirect( $this->step_url( 'ready' ) );
		exit;
	}

	/**
	 * Process the connect step: provision, create a REST key, hand it to Wall.
	 *
	 * @return void
	 */
	private function process_connect(): void {
		// An email address is optional: installing the plugin is enough to get AR
		// running. Only validate what was actually filled in — an empty field means
		// "connect without an account", and the address can be added later.
		$email = isset( $_POST['artinar_email'] ) ? sanitize_email( wp_unslash( $_POST['artinar_email'] ) ) : '';

		if ( '' !== $email && ! is_email( $email ) ) {
			$this->fail( 'connect', __( 'That email address does not look valid. Leave it empty to connect without an account.', 'artinar' ) );
		}

		// Both buttons on the connect step provision the same free account; the
		// intent only decides where we drop the merchant once setup is done.
		$intent = ( isset( $_POST['artinar_intent'] ) && 'subscribe' === sanitize_key( wp_unslash( $_POST['artinar_intent'] ) ) )
			? 'subscribe'
			: 'demo';

		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->fail( 'connect', __( 'WooCommerce must be active to connect.', 'artinar' ) );
		}

		// Generate a strong secret shared between this store and Wall. It is sent
		// once during provisioning; both sides keep it to authenticate ongoing
		// communication (e.g. signed webhooks). Reuse an existing one on reconnect.
		$shop_secret = (string) get_option( 'artinar_shop_secret', '' );
		if ( '' === $shop_secret ) {
			$shop_secret = $this->generate_secret();
		}

		// 1. Provision a Wall account/shop, exchanging the shared secret. The email
		// key is omitted entirely when empty, so the back-end provisions an account
		// keyed on this store instead of on an address.
		$body = array(
			'store_url'  => home_url(),
			'store_name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'secret'     => $shop_secret,
		);
		if ( '' !== $email ) {
			$body['email'] = $email;
		}

		$provision = $this->api_post( 'api/v1/provision', array(), $body );
		if ( is_wp_error( $provision ) ) {
			$this->fail( 'connect', $provision->get_error_message() );
		}
		if ( empty( $provision['api_token'] ) ) {
			$this->fail( 'connect', __( 'Connection failed: the server did not return an access token.', 'artinar' ) );
		}

		// 2. The API keys are no longer minted here. WooCommerce has its own approval
		// screen for this (/wc-auth/v1/authorize), and going through it means the
		// merchant sees what is being granted and can revoke it from the same place.
		// The chosen categories travel along, because a synced product is converted
		// right away and the selection decides which ones that are.
		$category_ids = $this->posted_category_ids() ?? $this->selected_category_ids();
		update_option( 'artinar_category_ids', $category_ids );

		update_option( 'artinar_connected_email', $email );
		// Whether the store has an email address on file. Without one everything works,
		// but there is no way in to the dashboard and no way to upgrade, so the plugin
		// asks for it later — once the merchant has seen AR working on their own shop.
		update_option( 'artinar_claimed', ! empty( $provision['claimed'] ) ? 1 : 0 );
		// Remember whether they came here to buy, so the final step can offer the
		// plan picker as the obvious next step instead of burying it.
		update_option( 'artinar_signup_intent', $intent );
		update_option( 'artinar_shop_uuid', isset( $provision['shop_uuid'] ) ? sanitize_text_field( $provision['shop_uuid'] ) : '' );
		// Secrets/tokens: keep server-side, never autoload.
		update_option( 'artinar_shop_secret', $shop_secret, false );
		update_option( 'artinar_api_token', (string) $provision['api_token'], false );

		// The plan and its product limit come back from provisioning; keep them so
		// the wizard can name the plan before the first status call lands.
		update_option( 'artinar_plan', isset( $provision['plan'] ) ? sanitize_key( $provision['plan'] ) : '' );
		update_option( 'artinar_product_limit', isset( $provision['product_limit'] ) && null !== $provision['product_limit'] ? (int) $provision['product_limit'] : '' );

		// A fresh connection invalidates anything we knew about the old shop.
		delete_transient( self::STATUS_TRANSIENT );
		delete_transient( self::STATUS_TRANSIENT . '_backoff' );
		delete_user_meta( get_current_user_id(), self::NOTICE_DISMISSED_META );
		// Hand over to the approval screen. The store connects itself from there:
		// WooCommerce posts the keys straight to the platform, and the merchant is
		// sent back to the next step of this wizard.
		//
		// wp_safe_redirect() only allows this host, so the platform is added for the
		// duration of this one redirect — leaving the guard in place for everything
		// else rather than reaching for wp_redirect().
		add_filter( 'allowed_redirect_hosts', array( $this, 'allow_platform_redirect' ) );
		wp_safe_redirect( $this->authorize_url( $category_ids ) );
		exit;
	}

	/**
	 * Allow redirecting to the platform, and only to the platform.
	 *
	 * @param string[] $hosts Hosts wp_safe_redirect() will honour.
	 * @return string[]
	 */
	public function allow_platform_redirect( array $hosts ): array {
		$host = wp_parse_url( ARTINAR_API_BASE, PHP_URL_HOST );

		if ( is_string( $host ) && '' !== $host ) {
			$hosts[] = $host;
		}

		return $hosts;
	}

	/**
	 * The platform's connect entry point, which forwards to WooCommerce's own
	 * approval screen and sends the merchant back here afterwards.
	 *
	 * @param int[] $category_ids Categories to convert; empty means every product.
	 * @return string
	 */
	private function authorize_url( array $category_ids ): string {
		$query = array(
			// The REST base, which is where /wc-auth lives. On a sub-directory
			// install that is not the same as home_url().
			'store'      => get_site_url(),
			'return_to'  => add_query_arg( 'artinar_connected', '1', $this->step_url( 'settings' ) ),
			'categories' => implode( ',', $category_ids ),
		);

		return add_query_arg( $query, trailingslashit( ARTINAR_API_BASE ) . 'woocommerce/connect' );
	}

	/**
	 * The merchant is back from the approval screen.
	 *
	 * Only the platform can tell whether the keys actually arrived, so the store is
	 * marked connected on its say-so: the return trip alone proves the merchant came
	 * back, not that WooCommerce handed anything over.
	 *
	 * @return void
	 */
	public function maybe_finish_connect(): void {
		if ( ! isset( $_GET['artinar_connected'] ) || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		if ( '' === (string) get_option( 'artinar_api_token', '' ) ) {
			return;
		}

		$status = $this->get_status( true );

		if ( is_wp_error( $status ) || empty( $status['credentials'] ) ) {
			$this->fail( 'connect', __( 'The store was not connected. Please approve the request in WooCommerce to continue.', 'artinar' ) );
		}

		update_option( 'artinar_connected', 1 );
		// Conversion of the selected products is now running on the back-end; the
		// final step uses this to say so instead of asking for a manual upload.
		update_option( 'artinar_conversion_started', time(), false );

		wp_safe_redirect( $this->step_url( 'settings' ) );
		exit;
	}

	/**
	 * Add an email address to a store that connected without one.
	 *
	 * Deliberately lighter than the connect step: the store is already linked and the
	 * WooCommerce credentials are already on the other side, so re-running that would
	 * only leave a second, unused REST key behind. Provisioning is idempotent per
	 * store, so sending the address is enough to claim the account.
	 *
	 * @return void
	 */
	private function process_claim(): void {
		$email = isset( $_POST['artinar_email'] ) ? sanitize_email( wp_unslash( $_POST['artinar_email'] ) ) : '';

		if ( ! is_email( $email ) ) {
			$this->fail( 'ready', __( 'Please enter a valid email address.', 'artinar' ) );
		}

		if ( ! $this->is_connected() ) {
			$this->fail( 'connect', __( 'Connect your store first.', 'artinar' ) );
		}

		$response = $this->api_post(
			'api/v1/provision',
			array(),
			array(
				'email'      => $email,
				'store_url'  => home_url(),
				'store_name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'secret'     => (string) get_option( 'artinar_shop_secret', '' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->fail( 'ready', $response->get_error_message() );
		}

		update_option( 'artinar_connected_email', $email );
		update_option( 'artinar_claimed', ! empty( $response['claimed'] ) ? 1 : 0 );

		wp_safe_redirect( add_query_arg( 'artinar_claimed', '1', $this->step_url( 'ready' ) ) );
		exit;
	}

	/**
	 * Process the display-settings step.
	 *
	 * @return void
	 */
	private function process_settings(): void {
		update_option( 'artinar_enable_hook', empty( $_POST['artinar_enable_hook'] ) ? 0 : 1 );

		$hook = isset( $_POST['artinar_hook_position'] ) ? sanitize_text_field( wp_unslash( $_POST['artinar_hook_position'] ) ) : '';
		$allowed_hooks = array(
			'woocommerce_before_add_to_cart_button',
			'woocommerce_after_add_to_cart_button',
			'woocommerce_single_product_summary',
		);
		if ( in_array( $hook, $allowed_hooks, true ) ) {
			update_option( 'artinar_hook_position', $hook );
		}

		// An empty value is stored as empty on purpose: the button text then falls
		// back to its translation on every read, so it follows the site language
		// instead of freezing whatever language the wizard happened to run in.
		if ( isset( $_POST['artinar_button_text'] ) ) {
			update_option(
				'artinar_button_text',
				trim( sanitize_text_field( wp_unslash( $_POST['artinar_button_text'] ) ) )
			);
		}

		update_option( 'artinar_enable_qr', empty( $_POST['artinar_enable_qr'] ) ? 0 : 1 );

		wp_safe_redirect( $this->step_url( 'ready' ) );
		exit;
	}

	/**
	 * Send a JSON POST to the Wall API and decode the response.
	 *
	 * @param string $path    API path (relative to ARTINAR_API_BASE).
	 * @param array  $headers Extra request headers.
	 * @param array  $body    Body to send as JSON.
	 * @return array|\WP_Error Decoded response array, or WP_Error on failure.
	 */
	private function api_post( string $path, array $headers, array $body ) {
		return $this->api_request( 'POST', $path, $headers, $body );
	}

	/**
	 * Send a JSON GET to the Wall API and decode the response.
	 *
	 * @param string $path    API path (relative to ARTINAR_API_BASE).
	 * @param array  $headers Extra request headers.
	 * @param int    $timeout Request timeout in seconds.
	 * @return array|\WP_Error Decoded response array, or WP_Error on failure.
	 */
	private function api_get( string $path, array $headers, int $timeout = 20 ) {
		return $this->api_request( 'GET', $path, $headers, null, $timeout );
	}

	/**
	 * Send a request to the Wall API and decode the JSON response.
	 *
	 * @param string     $method  HTTP method.
	 * @param string     $path    API path (relative to ARTINAR_API_BASE).
	 * @param array      $headers Extra request headers.
	 * @param array|null $body    Body to send as JSON, or null to send none.
	 * @param int        $timeout Request timeout in seconds.
	 * @return array|\WP_Error Decoded response array, or WP_Error on failure.
	 */
	private function api_request( string $method, string $path, array $headers, ?array $body = null, int $timeout = 20 ) {
		$url = trailingslashit( ARTINAR_API_BASE ) . ltrim( $path, '/' );

		$args = array(
			'method'  => $method,
			'timeout' => $timeout,
			'headers' => array_merge(
				array(
					'Accept'       => 'application/json',
					'Content-Type' => 'application/json',
				),
				$headers
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 ) {
			$message = is_array( $data ) && ! empty( $data['message'] )
				? (string) $data['message']
				/* translators: %d: HTTP status code. */
				: sprintf( __( 'The server returned an error (HTTP %d).', 'artinar' ), $code );
			// The status code travels along, so a caller can tell "the platform no
			// longer knows this store" (401) from a passing outage.
			return new \WP_Error( 'artinar_api', $message, array( 'status' => $code ) );
		}

		return is_array( $data ) ? $data : array();
	}

	/**
	 * Generate a strong random secret for the store↔Wall connection.
	 *
	 * @return string
	 */
	private function generate_secret(): string {
		try {
			return bin2hex( random_bytes( 32 ) );
		} catch ( \Exception $e ) {
			// Fall back to WordPress's CSPRNG-backed generator.
			return wp_generate_password( 64, false, false );
		}
	}

	/**
	 * Whether the store has been connected to Wall.
	 *
	 * @return bool
	 */
	private function is_connected(): bool {
		return 1 === (int) get_option( 'artinar_connected', 0 );
	}

	/**
	 * Forget a connection the platform no longer has.
	 *
	 * Without this the store stays "connected" in WordPress forever, the wizard
	 * opens on its last step, and the connect form is never offered again. The
	 * shared secret, the email address and the chosen categories are kept, so
	 * connecting again is the same single click as before.
	 *
	 * @param bool $token_invalid Whether the platform rejected the API token itself.
	 * @return void
	 */
	private function mark_disconnected( bool $token_invalid ): void {
		update_option( 'artinar_connected', 0 );
		delete_option( 'artinar_conversion_started' );

		if ( $token_invalid ) {
			delete_option( 'artinar_api_token' );
			delete_option( 'artinar_shop_uuid' );
		}

		// Back to the connect step, not the end of a setup that no longer holds.
		update_option( self::PROGRESS_OPTION, 'connect', false );

		// A notice dismissed while the store was still connected was about a
		// setup that is no longer true; bring it back for everyone.
		delete_metadata( 'user', 0, self::SETUP_NOTICE_DISMISSED_META, '', true );

		delete_transient( self::STATUS_TRANSIENT );
		delete_transient( self::STATUS_TRANSIENT . '_backoff' );
	}

	/**
	 * Nonced URL that logs the admin into the ArtInAR dashboard and redirects there.
	 *
	 * @return string
	 */
	public static function dashboard_login_url( string $intent = '' ): string {
		$url = admin_url( 'admin-post.php?action=artinar_dashboard_login' );
		if ( 'subscribe' === $intent ) {
			$url = add_query_arg( 'intent', 'subscribe', $url );
		}
		return wp_nonce_url( $url, 'artinar_dashboard_login' );
	}

	/**
	 * Handle the "open dashboard" action: fetch a one-time login URL and redirect.
	 *
	 * @return void
	 */
	public function handle_dashboard_login(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'artinar' ) );
		}
		check_admin_referer( 'artinar_dashboard_login' );

		$intent = isset( $_GET['intent'] ) ? sanitize_key( wp_unslash( $_GET['intent'] ) ) : '';

		$url = $this->request_login_url( 'subscribe' === $intent ? 'subscribe' : '' );
		if ( is_wp_error( $url ) ) {
			// Fall back to the plain dashboard, where the user can log in manually.
			wp_redirect( ARTINAR_API_BASE );
			exit;
		}

		// External, trusted redirect (host validated in request_login_url()).
		wp_redirect( $url );
		exit;
	}

	/**
	 * Ask Wall for a short-lived, single-use auto-login URL for this store's owner.
	 *
	 * @param string $intent Pass 'subscribe' to land on the plan picker instead of the dashboard.
	 * @return string|\WP_Error Login URL, or WP_Error on failure.
	 */
	private function request_login_url( string $intent = '' ) {
		$token = (string) get_option( 'artinar_api_token', '' );
		if ( '' === $token ) {
			return new \WP_Error( 'artinar_no_token', __( 'Your store is not connected yet.', 'artinar' ) );
		}

		$body = array( 'store_url' => home_url() );
		if ( 'subscribe' === $intent ) {
			$body['intent'] = 'subscribe';
		}

		$response = $this->api_post(
			'api/v1/login-link',
			array( 'Authorization' => 'Bearer ' . $token ),
			$body
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$url = isset( $response['url'] ) ? (string) $response['url'] : '';
		// Only allow redirecting back to the ArtInAR host (guard against open redirect).
		if ( '' === $url || wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( ARTINAR_API_BASE, PHP_URL_HOST ) ) {
			return new \WP_Error( 'artinar_bad_login_url', __( 'The dashboard login link could not be created.', 'artinar' ) );
		}

		return $url;
	}

	/**
	 * Ask Wall where this store stands against its plan: which plan applies, how
	 * many products it holds, and how many a sync had to skip because the plan
	 * was full. Cached, because it is read on admin page loads.
	 *
	 * @param bool $force Skip the cache and fetch again.
	 * @return array|\WP_Error Status array, or WP_Error on failure.
	 */
	private function get_status( bool $force = false ) {
		if ( ! $force ) {
			$cached = get_transient( self::STATUS_TRANSIENT );
			if ( is_array( $cached ) ) {
				return $cached;
			}
			// A recent failure means don't ask again yet: without this the notice
			// would retry the call on every admin page load.
			if ( get_transient( self::STATUS_TRANSIENT . '_backoff' ) ) {
				return new \WP_Error( 'artinar_status_unavailable', __( 'The ArtInAR status could not be retrieved.', 'artinar' ) );
			}
		}

		$token = (string) get_option( 'artinar_api_token', '' );
		if ( '' === $token ) {
			return new \WP_Error( 'artinar_no_token', __( 'Your store is not connected yet.', 'artinar' ) );
		}

		// Short timeout: this may run on a normal admin page load, and a slow
		// back-end must never hold up the dashboard.
		$status = $this->api_get(
			'api/v1/status',
			array( 'Authorization' => 'Bearer ' . $token ),
			8
		);

		if ( is_wp_error( $status ) ) {
			// The platform no longer recognises this token: the store was removed or
			// reset on the other side. Saying "connected" from here on would leave
			// the merchant in a wizard that has no way back to the connect step.
			$error_data = $status->get_error_data();
			if ( is_array( $error_data ) && 401 === (int) ( $error_data['status'] ?? 0 ) ) {
				$this->mark_disconnected( true );
				return new \WP_Error( 'artinar_no_token', __( 'Your store is no longer connected to ArtInAR. Please connect it again.', 'artinar' ) );
			}

			// Back off on failure so a broken connection isn't retried on every load.
			set_transient( self::STATUS_TRANSIENT . '_backoff', 1, HOUR_IN_SECONDS );
			return $status;
		}

		// The store exists, but its WooCommerce keys are gone (revoked, or the
		// approval never arrived). Only when the platform says so explicitly: an
		// older back-end doesn't send the field at all.
		if ( $this->is_connected() && array_key_exists( 'credentials', $status ) && empty( $status['credentials'] ) ) {
			$this->mark_disconnected( false );
		}

		$status = array(
			// Whether the platform holds WooCommerce keys for this store. Finishing
			// the connection depends on it, so it has to survive this clean-up.
			'credentials'      => ! empty( $status['credentials'] ),
			'plan'             => isset( $status['plan'] ) ? sanitize_key( $status['plan'] ) : '',
			'plan_label'       => isset( $status['plan_label'] ) ? sanitize_text_field( (string) $status['plan_label'] ) : '',
			// A missing limit means unlimited; keep that distinct from zero.
			'product_limit'    => isset( $status['product_limit'] ) && null !== $status['product_limit'] ? (int) $status['product_limit'] : null,
			'products_used'    => isset( $status['products_used'] ) ? (int) $status['products_used'] : 0,
			'products_skipped' => isset( $status['products_skipped'] ) ? (int) $status['products_skipped'] : 0,
			'limit_reached'    => ! empty( $status['limit_reached'] ),
			'is_active'        => ! empty( $status['is_active'] ),
			// Conversion progress and sync state are newer additions; an older
			// back-end simply doesn't send them, and the zeroes below then keep
			// the wizard on its previous, time-based wording.
			'conversion'       => array(
				'total'      => isset( $status['conversion']['total'] ) ? (int) $status['conversion']['total'] : 0,
				'ready'      => isset( $status['conversion']['ready'] ) ? (int) $status['conversion']['ready'] : 0,
				'processing' => isset( $status['conversion']['processing'] ) ? (int) $status['conversion']['processing'] : 0,
				'failed'     => isset( $status['conversion']['failed'] ) ? (int) $status['conversion']['failed'] : 0,
				'incomplete' => isset( $status['conversion']['incomplete'] ) ? (int) $status['conversion']['incomplete'] : 0,
				'stalled'    => isset( $status['conversion']['stalled'] ) ? (int) $status['conversion']['stalled'] : 0,
			),
			'sync'             => array(
				'state'          => isset( $status['sync']['state'] ) ? sanitize_key( (string) $status['sync']['state'] ) : '',
				'error'          => isset( $status['sync']['error'] ) ? sanitize_text_field( (string) $status['sync']['error'] ) : '',
				'products_found' => isset( $status['sync']['products_found'] ) ? (int) $status['sync']['products_found'] : null,
			),
		);

		set_transient( self::STATUS_TRANSIENT, $status, self::STATUS_TTL );
		delete_transient( self::STATUS_TRANSIENT . '_backoff' );

		return $status;
	}

	/**
	 * Status for the progress view. The normal cache lasts twelve hours, which is
	 * fine for the plan notice but useless while the merchant is watching the
	 * conversion run: "Check again" would keep showing the same stale numbers for
	 * half a day. Refresh past the cache, at most once every half minute so a
	 * merchant clicking repeatedly doesn't hammer the back-end.
	 *
	 * @return array|\WP_Error Status array, or WP_Error on failure.
	 */
	private function get_progress_status() {
		if ( get_transient( self::PROGRESS_POLL_TRANSIENT ) ) {
			return $this->get_status();
		}

		set_transient( self::PROGRESS_POLL_TRANSIENT, 1, self::PROGRESS_POLL_TTL );

		return $this->get_status( true );
	}

	/**
	 * One line saying where the conversion stands, and whether anything is still
	 * moving. The back-end reports real counts now, so this no longer has to guess
	 * from a time window — the old guess turned into "no products have AR yet" two
	 * hours in, which read as failure even while work was queued, and sent the
	 * merchant off to upload artwork by hand that the platform already had.
	 *
	 * @param bool            $connected Whether the store is connected.
	 * @param array|\WP_Error $status    Status from the platform, or a WP_Error.
	 * @param int             $ar_count  Products with a preview URL in WordPress.
	 * @return array{class: string, text: string, busy: bool}
	 */
	private function conversion_progress_line( bool $connected, $status, int $ar_count ): array {
		if ( ! $connected ) {
			return array(
				'class' => 'todo',
				'text'  => __( 'No products have AR yet — connect your store to start converting.', 'artinar' ),
				'busy'  => false,
			);
		}

		$conversion = is_array( $status ) ? $status['conversion'] : null;
		$sync       = is_array( $status ) ? $status['sync'] : null;

		// A sync that failed or was never picked up is the one case where nothing is
		// on its way at all, so report that before anything about conversion.
		if ( is_array( $sync ) && in_array( $sync['state'], array( 'failed', 'stuck' ), true ) ) {
			$text = 'stuck' === $sync['state']
				? __( 'Reading your products is taking longer than expected. If this doesn’t clear up, reconnect your store from the wizard.', 'artinar' )
				: __( 'Your products could not be read.', 'artinar' );

			if ( 'failed' === $sync['state'] && '' !== $sync['error'] ) {
				$text .= ' ' . $sync['error'];
			}

			return array(
				'class' => 'todo',
				'text'  => $text,
				'busy'  => false,
			);
		}

		if ( is_array( $conversion ) && $conversion['total'] > 0 ) {
			// Niets beweegt meer: alles wat nog wacht, wacht al veel te lang. Dat
			// hardop zeggen is het verschil tussen geduld en aan de bel trekken —
			// een teller die stil blijft staan zegt dat niet uit zichzelf.
			if ( $conversion['processing'] > 0 && $conversion['stalled'] >= $conversion['processing'] ) {
				return array(
					'class' => 'todo',
					'text'  => sprintf(
						/* translators: %d: number of artworks waiting. */
						_n(
							'%d artwork has been waiting to be converted for a while now. Get in touch so we can look into it.',
							'%d artworks have been waiting to be converted for a while now. Get in touch so we can look into it.',
							(int) $conversion['stalled'],
							'artinar'
						),
						(int) $conversion['stalled']
					),
					'busy'  => false,
				);
			}

			if ( $conversion['processing'] > 0 ) {
				return array(
					'class' => 'busy',
					'text'  => sprintf(
						/* translators: %1$d: artworks converted so far. %2$d: total artworks. */
						__( 'Converting your artwork to 3D: %1$d of %2$d done. The AR button appears on each product as its model is ready.', 'artinar' ),
						(int) $conversion['ready'],
						(int) $conversion['total']
					),
					'busy'  => true,
				);
			}

			if ( $conversion['ready'] > 0 ) {
				return array(
					'class' => 'ok',
					'text'  => sprintf(
						/* translators: %d: number of products. */
						_n( '%d product already has an AR preview.', '%d products already have an AR preview.', (int) $conversion['ready'], 'artinar' ),
						(int) $conversion['ready']
					),
					'busy'  => false,
				);
			}

			// Nothing is running and nothing is ready. Missing images are the merchant's
			// to fix, so name that separately from a conversion that went wrong.
			if ( $conversion['incomplete'] > 0 ) {
				return array(
					'class' => 'todo',
					'text'  => sprintf(
						/* translators: %d: number of products. */
						_n(
							'%d product has no usable image, so no 3D model could be made. Add a product image and it is converted automatically.',
							'%d products have no usable image, so no 3D models could be made. Add product images and they are converted automatically.',
							(int) $conversion['incomplete'],
							'artinar'
						),
						(int) $conversion['incomplete']
					),
					'busy'  => false,
				);
			}

			if ( $conversion['failed'] > 0 ) {
				return array(
					'class' => 'todo',
					'text'  => sprintf(
						/* translators: %d: number of products. */
						_n(
							'Converting %d product to 3D did not succeed. Get in touch and we’ll look into it.',
							'Converting %d products to 3D did not succeed. Get in touch and we’ll look into it.',
							(int) $conversion['failed'],
							'artinar'
						),
						(int) $conversion['failed']
					),
					'busy'  => false,
				);
			}
		}

		// A finished sync that found nothing is a different problem from one still
		// running, and the category picker is the usual reason.
		if ( is_array( $sync ) && 'completed' === $sync['state'] && 0 === $sync['products_found'] ) {
			return array(
				'class' => 'todo',
				'text'  => __( 'No products came through from your shop. Check the category selection in the wizard — with none ticked, every product is included.', 'artinar' ),
				'busy'  => false,
			);
		}

		// Back-ends that don't report counts yet: fall back to the time window.
		$started    = (int) get_option( 'artinar_conversion_started', 0 );
		$converting = ( $started > 0 && ( time() - $started ) < self::CONVERSION_WINDOW )
			|| ( is_array( $status ) && $status['products_used'] > 0 )
			|| ( is_array( $sync ) && 'running' === $sync['state'] );

		if ( $ar_count > 0 ) {
			return array(
				'class' => 'ok',
				'text'  => sprintf(
					/* translators: %d: number of products. */
					_n( '%d product already has an AR preview.', '%d products already have an AR preview.', $ar_count, 'artinar' ),
					$ar_count
				),
				'busy'  => false,
			);
		}

		if ( $converting ) {
			return array(
				'class' => 'busy',
				'text'  => __( 'Your artwork is being converted to 3D right now. This usually takes a few minutes; the AR button appears on each product as its model is ready.', 'artinar' ),
				'busy'  => true,
			);
		}

		return array(
			'class' => 'todo',
			'text'  => __( 'No products have AR yet. If you just connected your store, conversion may still be starting — check again in a few minutes.', 'artinar' ),
			'busy'  => false,
		);
	}

	/**
	 * Refresh the cached status in the background of an admin request, at most
	 * once per TTL. Runs only for users who could act on the outcome.
	 *
	 * @return void
	 */
	public function maybe_refresh_status(): void {
		if ( ! $this->is_connected() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( wp_doing_ajax() || wp_doing_cron() || is_network_admin() ) {
			return;
		}

		// Opening the wizard is the moment a stale connection hurts: it decides
		// which step to show. Check past the twelve-hour cache there, throttled
		// like the progress view so reloading doesn't hammer the back-end.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['page'] ) && self::PAGE === sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			$this->get_progress_status();
			return;
		}

		if ( false !== get_transient( self::STATUS_TRANSIENT ) || get_transient( self::STATUS_TRANSIENT . '_backoff' ) ) {
			return;
		}

		$this->get_status( true );
	}

	/**
	 * Warn the merchant when their plan is full, because Wall skips the products
	 * that don't fit without WordPress showing anything.
	 *
	 * @return void
	 */
	public function plan_limit_notice(): void {
		if ( ! current_user_can( 'manage_options' ) || ! $this->is_connected() ) {
			return;
		}
		$status = $this->get_status();
		if ( is_wp_error( $status ) || empty( $status['limit_reached'] ) ) {
			return;
		}

		// Dismissal is per plan: once they upgrade and fill that plan too, the
		// warning is news again rather than something they already answered.
		$dismissed = (string) get_user_meta( get_current_user_id(), self::NOTICE_DISMISSED_META, true );
		if ( $dismissed === $status['plan'] ) {
			return;
		}

		$skipped = (int) $status['products_skipped'];

		echo '<div class="notice notice-warning"><p><strong>';
		echo esc_html(
			sprintf(
				/* translators: %s: plan name, e.g. Demo. */
				__( 'Your ArtInAR %s plan is full.', 'artinar' ),
				$status['plan_label'] ? $status['plan_label'] : $status['plan']
			)
		);
		echo '</strong> ';
		echo esc_html(
			sprintf(
				/* translators: %1$d: number of products skipped. %2$d: product limit of the current plan. */
				_n(
					'%1$d artwork was not given an AR preview because your plan holds %2$d products.',
					'%1$d artworks were not given an AR preview because your plan holds %2$d products.',
					$skipped,
					'artinar'
				),
				$skipped,
				(int) $status['product_limit']
			)
		);
		echo '</p><p>';
		echo '<a class="button button-primary" href="' . esc_url( $this->dashboard_login_url( 'subscribe' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Upgrade your plan', 'artinar' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=artinar_dismiss_limit_notice' ), 'artinar_dismiss_limit_notice' ) ) . '">' . esc_html__( 'Dismiss', 'artinar' ) . '</a>';
		echo '</p></div>';
	}

	/**
	 * Dismiss the plan-limit notice for the current user.
	 *
	 * @return void
	 */
	public function handle_dismiss_limit_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'artinar' ) );
		}
		check_admin_referer( 'artinar_dismiss_limit_notice' );

		$status = $this->get_status();
		$plan   = is_wp_error( $status ) ? '' : (string) $status['plan'];

		update_user_meta( get_current_user_id(), self::NOTICE_DISMISSED_META, $plan );

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Count products that already carry an AR preview URL.
	 *
	 * @return int
	 */
	private function count_ar_products(): int {
		global $wpdb;
		$key = Plugin::preview_meta_key();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> ''",
				$key
			)
		);
		return (int) $count;
	}

	/**
	 * Store an error for the current step and redirect back to it.
	 *
	 * @param string $step    Step to return to.
	 * @param string $message Error message.
	 * @return void
	 */
	private function fail( string $step, string $message ): void {
		set_transient( 'artinar_wizard_error_' . get_current_user_id(), $message, 60 );
		wp_safe_redirect( $this->step_url( $step ) );
		exit;
	}

	/**
	 * Read and clear the stored error for the current user.
	 *
	 * @return string
	 */
	private function take_error(): string {
		$key   = 'artinar_wizard_error_' . get_current_user_id();
		$error = (string) get_transient( $key );
		if ( '' !== $error ) {
			delete_transient( $key );
		}
		return $error;
	}

	/**
	 * The wizard steps, in order.
	 *
	 * @return string[]
	 */
	private function steps(): array {
		return array( 'welcome', 'connect', 'settings', 'ready' );
	}

	/**
	 * The furthest step the merchant has reached, remembered across visits.
	 *
	 * @return string
	 */
	private function furthest_step(): string {
		$stored = (string) get_option( self::PROGRESS_OPTION, '' );

		if ( in_array( $stored, $this->steps(), true ) ) {
			return $stored;
		}

		// Stores connected by an earlier version have nothing recorded. Their setup
		// is demonstrably finished, so derive it rather than walking them through
		// the welcome pitch once more to learn something we already know.
		return $this->is_connected() ? 'ready' : 'welcome';
	}

	/**
	 * Remember how far the merchant got. Only ever moves forward: stepping back to
	 * change a setting must not throw away the fact that setup was finished.
	 *
	 * @param string $step Step just reached.
	 * @return void
	 */
	private function record_progress( string $step ): void {
		$order = $this->steps();
		$index = array_search( $step, $order, true );

		if ( false === $index ) {
			return;
		}

		if ( $index > (int) array_search( $this->furthest_step(), $order, true ) ) {
			update_option( self::PROGRESS_OPTION, $step, false );
		}
	}

	/**
	 * Current step key. Without an explicit step in the URL, pick up where the
	 * merchant left off: every link into the wizard (the plugin action link, the
	 * settings page, the activation notice) is that bare URL, and starting them
	 * over at the welcome pitch each time hides that their store is long since set
	 * up. An explicit ?step= always wins, so going back stays possible.
	 *
	 * @return string
	 */
	private function current_step(): string {
		$steps = $this->steps();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$requested = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : '';

		if ( in_array( $requested, $steps, true ) ) {
			return $requested;
		}

		return $this->furthest_step();
	}

	/**
	 * Render the wizard.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$step  = $this->current_step();
		$error = $this->take_error();

		$this->record_progress( $step );

		$labels   = array(
			'welcome'  => __( 'Welcome', 'artinar' ),
			'connect'  => __( 'Connect', 'artinar' ),
			'settings' => __( 'Display', 'artinar' ),
			'ready'    => __( 'Done', 'artinar' ),
		);
		$order    = array_keys( $labels );
		$index    = array_search( $step, $order, true );
		$furthest = (int) array_search( $this->furthest_step(), $order, true );

		echo '<div class="wrap artinar-wizard">';
		$this->styles();

		echo '<h1 class="artinar-wizard__title">' . esc_html__( 'ArtInAR setup', 'artinar' ) . '</h1>';

		// Steps indicator. Everything already visited is a link: resuming halfway
		// would otherwise be a one-way street, with no way back to a step that was
		// filled in earlier.
		echo '<ol class="artinar-steps">';
		foreach ( $order as $i => $key ) {
			$state = $i < $index ? 'done' : ( $i === $index ? 'current' : '' );
			$body  = '<span class="artinar-step__num">' . esc_html( (string) ( $i + 1 ) ) . '</span>' . esc_html( $labels[ $key ] );

			echo '<li class="artinar-step ' . esc_attr( $state ) . '">';
			if ( $i <= $furthest && $i !== $index ) {
				echo '<a href="' . esc_url( $this->step_url( $key ) ) . '">' . $body . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} else {
				echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</li>';
		}
		echo '</ol>';

		echo '<div class="artinar-wizard__card">';
		if ( '' !== $error ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $error ) . '</p></div>';
		}

		switch ( $step ) {
			case 'connect':
				$this->render_connect();
				break;
			case 'settings':
				$this->render_settings();
				break;
			case 'ready':
				$this->render_ready();
				break;
			case 'welcome':
			default:
				$this->render_welcome();
				break;
		}
		echo '</div>'; // card.
		echo '</div>'; // wrap.
	}

	/**
	 * Welcome step.
	 *
	 * @return void
	 */
	private function render_welcome(): void {
		echo '<h2>' . esc_html__( 'Show your art on your customers’ walls', 'artinar' ) . '</h2>';
		echo '<p>' . esc_html__( 'ArtInAR turns your product images into realistic 3D canvases that customers can preview at true scale in their own room — straight from their phone, no app required. This wizard connects your store and gets the AR button live.', 'artinar' ) . '</p>';
		echo '<p class="artinar-highlight">' . esc_html(
			sprintf(
				/* translators: %d: number of artworks the free plan covers. */
				__( 'Your first %d artworks are free — no account, no credit card.', 'artinar' ),
				ARTINAR_FREE_LIMIT
			)
		) . '</p>';
		// Noem de stappen bij dezelfde naam als de balk bovenaan en zeg per stap wat
		// hij doet: zonder dat leest "Connect" als een losse handeling en is niet te
		// zien waar de vraag over producten thuishoort.
		echo '<ul class="artinar-list">';
		echo '<li>' . esc_html__( 'Connect — link this store in one click and pick which products get AR.', 'artinar' ) . '</li>';
		echo '<li>' . esc_html__( 'Display — choose where the AR button appears and what it says.', 'artinar' ) . '</li>';
		echo '<li>' . esc_html__( 'Done — watch your artwork turn into 3D; the button goes live by itself.', 'artinar' ) . '</li>';
		echo '</ul>';
		echo '<p class="artinar-actions"><a class="button button-primary button-hero" href="' . esc_url( $this->step_url( 'connect' ) ) . '">' . esc_html__( 'Get started', 'artinar' ) . '</a></p>';
	}

	/**
	 * Connect step.
	 *
	 * @return void
	 */
	private function render_connect(): void {
		if ( $this->is_connected() ) {
			$connected_email = (string) get_option( 'artinar_connected_email', '' );

			echo '<h2>' . esc_html__( 'Your store is connected', 'artinar' ) . '</h2>';

			if ( '' !== $connected_email ) {
				echo '<p>' . sprintf(
					/* translators: %s: connected email address. */
					esc_html__( 'Connected as %s. You can continue, or reconnect with a different email.', 'artinar' ),
					'<strong>' . esc_html( $connected_email ) . '</strong>'
				) . '</p>';
			} else {
				echo '<p>' . esc_html__( 'Connected without an account. You can continue, or add an email address below to get access to your dashboard.', 'artinar' ) . '</p>';
			}

			// Changing the selection on a connected store is a sync, not a reconnect:
			// re-sending the credentials would leave a second, unused REST key behind.
			if ( $this->product_categories() ) {
				echo '<form method="post" action="' . esc_url( $this->step_url( 'connect' ) ) . '">';
				wp_nonce_field( 'artinar_wizard' );
				echo '<input type="hidden" name="artinar_wizard_action" value="save_products" />';
				$this->render_category_picker();
				echo '<p class="artinar-actions"><button type="submit" class="button">' . esc_html__( 'Save and convert these products', 'artinar' ) . '</button></p>';
				echo '</form>';
			}

			echo '<p class="artinar-actions"><a class="button button-primary" href="' . esc_url( $this->step_url( 'settings' ) ) . '">' . esc_html__( 'Continue', 'artinar' ) . '</a></p>';
			echo '<hr />';
		}

		// Pre-fill with the WordPress admin address as a suggestion only; the field is
		// optional, so nothing depends on it being right.
		$email = (string) get_option( 'artinar_connected_email', '' );
		if ( '' === $email ) {
			$user  = wp_get_current_user();
			$email = $user ? (string) $user->user_email : '';
		}

		$wc_active   = class_exists( 'WooCommerce' );
		$can_connect = $wc_active;

		echo '<h2>' . esc_html__( 'Connect your store', 'artinar' ) . '</h2>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: %d: number of artworks the free plan covers. */
				__( 'This gives ArtInAR permission to read your product images and write the finished 3D models back to WooCommerce. Without it there is nothing to convert. WooCommerce will ask you to approve the connection on the next screen, so there are no keys to copy, no account to create and no payment. Your first %d artworks are free.', 'artinar' ),
				ARTINAR_FREE_LIMIT
			)
		) . '</p>';

		if ( ! $wc_active ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'WooCommerce is not active. Please activate WooCommerce before connecting.', 'artinar' ) . '</p></div>';
		}

		echo '<form method="post" action="' . esc_url( $this->step_url( 'connect' ) ) . '">';
		wp_nonce_field( 'artinar_wizard' );
		echo '<input type="hidden" name="artinar_wizard_action" value="connect" />';

		// Asked before connecting on purpose: connecting is what starts the first
		// sync, and every synced product is converted straight away. Choosing after
		// the fact would spend a free plan's ten conversions on the wrong products.
		// A connected store already has the picker above, in the form that re-syncs
		// instead of reconnecting, so it is not asked the same question twice.
		if ( ! $this->is_connected() ) {
			$this->render_category_picker();
		}

		echo '<p class="artinar-actions">';
		echo '<button type="submit" name="artinar_intent" value="demo" class="button button-primary button-hero"' . disabled( $can_connect, false, false ) . '>' . esc_html__( 'Approve and connect', 'artinar' ) . '</button> ';
		echo '<a class="button-link" href="' . esc_url( $this->step_url( 'settings' ) ) . '">' . esc_html__( 'Skip for now', 'artinar' ) . '</a>';
		echo '</p>';

		// The address is genuinely optional. It is what gives access to the dashboard
		// and to paid plans, so it is offered rather than demanded — asking for it up
		// front is what makes people abandon the setup.
		echo '<details class="artinar-optional">';
		echo '<summary>' . esc_html__( 'Optional: add an email address', 'artinar' ) . '</summary>';
		echo '<p class="description">' . esc_html__( 'You only need this to open the ArtInAR dashboard, upload artwork by hand or move to a paid plan. You can add it whenever you like — nothing is lost by leaving it empty now.', 'artinar' ) . '</p>';
		echo '<p><label for="artinar_email"><strong>' . esc_html__( 'Email address', 'artinar' ) . '</strong></label><br />';
		echo '<input type="email" id="artinar_email" name="artinar_email" class="regular-text" value="' . esc_attr( $email ) . '" /></p>';
		echo '<p><button type="submit" name="artinar_intent" value="subscribe" class="button"' . disabled( $can_connect, false, false ) . '>' . esc_html__( 'Connect and open my dashboard', 'artinar' ) . '</button></p>';
		echo '</details>';
		echo '</form>';
	}

	/**
	 * Category picker, shared by the connect step and the re-sync form.
	 *
	 * @return void
	 */
	private function render_category_picker(): void {
		$categories = $this->product_categories();
		if ( ! $categories ) {
			return;
		}

		$selected = $this->selected_category_ids();

		echo '<div class="artinar-products">';
		// Marks the picker as present, so a form without it never widens the selection
		// by looking like "nothing ticked".
		echo '<input type="hidden" name="artinar_has_category_picker" value="1" />';
		echo '<h3>' . esc_html__( 'Which products should get AR?', 'artinar' ) . '</h3>';

		// Twee verschillende "waarom": vóór het verbinden bepaalt de keuze waar de
		// eerste conversie naartoe gaat, daarna is het een nieuwe sync. Zonder dat
		// onderscheid leest deze vraag als een losse stap naast het verbinden.
		echo '<p class="description">' . esc_html(
			$this->is_connected()
				? __( 'Part of your connection, not a separate step. Save this and the products you tick are sent to ArtInAR and converted; anything already converted stays as it is.', 'artinar' )
				: sprintf(
					/* translators: %d: number of artworks the free plan covers. */
					__( 'Part of connecting, not a separate step. The moment your store is linked we start converting, so this decides what goes first — only the products you tick are sent to ArtInAR. The free plan covers %d artworks, so this is where you make sure those go to the work you actually want to show.', 'artinar' ),
					ARTINAR_FREE_LIMIT
				)
		) . '</p>';

		echo '<ul class="artinar-categories">';
		foreach ( $categories as $category ) {
			$label = sprintf(
				/* translators: %1$s: product category name. %2$d: number of products in that category. */
				__( '%1$s (%2$d products)', 'artinar' ),
				$category->name,
				(int) $category->count
			);

			echo '<li><label><input type="checkbox" name="artinar_categories[]" value="' . esc_attr( (string) $category->term_id ) . '" ' . checked( in_array( (int) $category->term_id, $selected, true ), true, false ) . ' /> ' . esc_html( $label ) . '</label></li>';
		}
		echo '</ul>';

		if ( count( $categories ) >= self::MAX_CATEGORIES ) {
			echo '<p class="description">' . esc_html(
				sprintf(
					/* translators: %d: maximum number of categories listed. */
					__( 'Showing the first %d categories.', 'artinar' ),
					self::MAX_CATEGORIES
				)
			) . '</p>';
		}

		echo '<p class="description">' . esc_html__( 'Tick nothing to convert every product in your store.', 'artinar' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Display-settings step.
	 *
	 * @return void
	 */
	private function render_settings(): void {
		$enable_hook = 1 === (int) get_option( 'artinar_enable_hook', 1 );
		$hook        = Plugin::hook_position();
		// Leave the field empty when nothing is set and show the translated default
		// as a placeholder, so saving the wizard does not freeze that text in the
		// language the wizard happened to run in.
		$button_text        = trim( (string) get_option( 'artinar_button_text', '' ) );
		$button_placeholder = __( 'View on your wall', 'artinar' );
		$enable_qr   = 1 === (int) get_option( 'artinar_enable_qr', 1 );

		$hooks = array(
			'woocommerce_before_add_to_cart_button' => __( 'Before the Add to cart button', 'artinar' ),
			'woocommerce_after_add_to_cart_button'  => __( 'After the Add to cart button', 'artinar' ),
			'woocommerce_single_product_summary'    => __( 'Product summary (below title)', 'artinar' ),
		);

		echo '<h2>' . esc_html__( 'How the button appears', 'artinar' ) . '</h2>';
		echo '<p>' . esc_html__( 'This is about the “View on your wall” button on your product pages: where it sits and what it says. It has no effect on which artwork gets converted, and you can change all of it later from the settings page.', 'artinar' ) . '</p>';
		echo '<form method="post" action="' . esc_url( $this->step_url( 'settings' ) ) . '">';
		wp_nonce_field( 'artinar_wizard' );
		echo '<input type="hidden" name="artinar_wizard_action" value="save_settings" />';

		echo '<table class="form-table" role="presentation"><tbody>';

		echo '<tr><th scope="row">' . esc_html__( 'Automatic display', 'artinar' ) . '</th><td>';
		echo '<label><input type="checkbox" name="artinar_enable_hook" value="1" ' . checked( $enable_hook, true, false ) . ' /> ' . esc_html__( 'Show the button automatically on product pages', 'artinar' ) . '</label>';
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="artinar_hook_position">' . esc_html__( 'Button position', 'artinar' ) . '</label></th><td>';
		echo '<select id="artinar_hook_position" name="artinar_hook_position">';
		foreach ( $hooks as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $hook, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td></tr>';

		echo '<tr><th scope="row"><label for="artinar_button_text">' . esc_html__( 'Button text', 'artinar' ) . '</label></th><td>';
		echo '<input type="text" id="artinar_button_text" name="artinar_button_text" class="regular-text" value="' . esc_attr( $button_text ) . '" placeholder="' . esc_attr( $button_placeholder ) . '" /></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Desktop QR code', 'artinar' ) . '</th><td>';
		echo '<label><input type="checkbox" name="artinar_enable_qr" value="1" ' . checked( $enable_qr, true, false ) . ' /> ' . esc_html__( 'Show a QR code on desktop so visitors can open AR on their phone', 'artinar' ) . '</label>';
		echo '</td></tr>';

		echo '</tbody></table>';

		echo '<p class="artinar-actions"><button type="submit" class="button button-primary button-hero">' . esc_html__( 'Save and continue', 'artinar' ) . '</button></p>';
		echo '</form>';
	}

	/**
	 * Heading for the final step. It used to read "You’re all set" no matter what,
	 * which sat right on top of a line saying no product has AR yet — a green tick
	 * and a warning about the same thing. The heading now says whichever of the two
	 * is actually true.
	 *
	 * @param bool  $connected Whether the store is connected.
	 * @param array $progress  Outcome of conversion_progress_line().
	 * @param bool  $full      Whether the plan is turning artwork away.
	 * @return string
	 */
	private function ready_heading( bool $connected, array $progress, bool $full ): string {
		if ( ! $connected ) {
			return __( 'One step to go', 'artinar' );
		}

		if ( $progress['busy'] ) {
			return __( 'Almost there', 'artinar' );
		}

		if ( 'ok' !== $progress['class'] ) {
			return __( 'Nearly set up', 'artinar' );
		}

		// Alles staat klaar, maar het plan laat een deel van de werken buiten. Dat
		// is geen "helemaal klaar".
		if ( $full ) {
			return __( 'Set up — with artwork left over', 'artinar' );
		}

		return __( 'You’re all set', 'artinar' );
	}

	/**
	 * Whether the store is connected but nobody can be reached: no email address yet.
	 *
	 * @return bool
	 */
	public static function needs_email(): bool {
		return 1 === (int) get_option( 'artinar_connected', 0 ) && ! (int) get_option( 'artinar_claimed', 1 );
	}

	/**
	 * The email form that turns the anonymous account into one the merchant can sign in to.
	 *
	 * @param string $heading Bold first line.
	 * @param string $body    Why it is worth it.
	 * @return void
	 */
	public static function render_claim_form( string $heading, string $body ): void {
		$action = add_query_arg(
			array(
				'page' => self::PAGE,
				'step' => 'connect',
			),
			admin_url( self::PARENT )
		);

		echo '<p><strong>' . esc_html( $heading ) . '</strong></p>';
		echo '<p>' . esc_html( $body ) . '</p>';
		echo '<form method="post" action="' . esc_url( $action ) . '">';
		wp_nonce_field( 'artinar_wizard' );
		echo '<input type="hidden" name="artinar_wizard_action" value="claim" />';
		echo '<input type="email" name="artinar_email" required class="regular-text" placeholder="' . esc_attr__( 'you@yourgallery.com', 'artinar' ) . '" /> ';
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Email me', 'artinar' ) . '</button>';
		echo '</form>';
	}

	/**
	 * Final step.
	 *
	 * @return void
	 */
	private function render_ready(): void {
		$connected = $this->is_connected();
		$ar_count  = $this->count_ar_products();
		$status    = $connected ? $this->get_progress_status() : null;

		$progress = $this->conversion_progress_line( $connected, $status, $ar_count );
		$full     = is_array( $status ) && ! empty( $status['limit_reached'] );

		echo '<h2>' . esc_html( $this->ready_heading( $connected, $progress, $full ) ) . '</h2>';
		// Bewust geen "je bent klaar" hier: die belofte staat al in de kop en mag niet
		// botsen met een regel eronder die zegt dat er nog iets mis is.
		echo '<p>' . esc_html__( 'This page shows where your store stands. You can reopen it any time from Settings → Art In AR.', 'artinar' ) . '</p>';

		echo '<ul class="artinar-checklist">';
		echo '<li class="' . ( $connected ? 'ok' : 'todo' ) . '">' . ( $connected
			? esc_html__( 'Store connected to ArtInAR.', 'artinar' )
			: esc_html__( 'Store not connected yet — you can connect later from the wizard.', 'artinar' ) ) . '</li>';

		echo '<li class="' . esc_attr( $progress['class'] ) . '">' . esc_html( $progress['text'] ) . '</li>';

		if ( is_array( $status ) && null !== $status['product_limit'] ) {
			echo '<li class="' . ( $full ? 'todo' : 'ok' ) . '">' . esc_html(
				sprintf(
					/* translators: %1$s: plan name. %2$d: products in use. %3$d: product limit. */
					__( '%1$s plan — %2$d of %3$d products in use.', 'artinar' ),
					$status['plan_label'] ? $status['plan_label'] : $status['plan'],
					(int) $status['products_used'],
					(int) $status['product_limit']
				)
			) . '</li>';
		}
		echo '</ul>';

		// Het moment waar het om draait: het eigen werk aan de eigen muur. Zodra er
		// één klaar is, staat het hier met een QR-code; dat hoeft dan niet ook nog als
		// melding elders in wp-admin.
		$ready = $connected && $ar_count > 0 ? First_Model::ready_product() : null;
		if ( null !== $ready ) {
			First_Model::render_card( $ready );
			First_Model::mark_seen();
		}

		// The preview URLs land in WordPress by themselves as each model finishes, so
		// reloading this page is enough to watch them arrive — no dashboard needed.
		if ( $progress['busy'] ) {
			echo '<p><a class="button" href="' . esc_url( $this->step_url( 'ready' ) ) . '">' . esc_html__( 'Check again', 'artinar' ) . '</a></p>';

			// Wachten op het eerste model: de pagina kijkt zelf, zodat het werk vanzelf
			// verschijnt terwijl de winkelier nog kijkt.
			if ( null === $ready ) {
				echo '<p class="description">' . esc_html__( 'This page refreshes by itself until your first artwork is ready.', 'artinar' ) . '</p>';
				wp_print_inline_script_tag( 'setTimeout(function(){window.location.reload();},20000);' );
			}
		}

		if ( $full ) {
			echo '<p class="artinar-warning">' . esc_html(
				sprintf(
					/* translators: %d: number of products skipped. */
					_n(
						'%d artwork could not be added because your plan is full. Upgrade to give it an AR preview too.',
						'%d artworks could not be added because your plan is full. Upgrade to give them an AR preview too.',
						(int) $status['products_skipped'],
						'artinar'
					),
					(int) $status['products_skipped']
				)
			) . '</p>';
		}

		$this->render_upsell( $connected, $status );

		// The store works without an email address, but there is no way to sign in
		// elsewhere and no way to upgrade. This is the moment to offer it: the merchant
		// has just seen the setup succeed, which is a far better moment than the
		// blank form they started with.
		// Staat het eerste werk hierboven al in de kaart, dan zit de vraag daar: op
		// het moment dat de winkelier zijn werk aan de muur ziet hangen.
		if ( null === $ready && self::needs_email() ) {
			echo '<div class="artinar-claim">';
			self::render_claim_form(
				__( 'Want to reach your artwork from anywhere?', 'artinar' ),
				__( 'Add an email address and you can sign in to the ArtInAR dashboard from any device, upload artwork by hand and move to a bigger plan. Everything you have now stays as it is.', 'artinar' )
			);
			echo '</div>';
		}

		if ( isset( $_GET['artinar_claimed'] ) && (int) get_option( 'artinar_claimed', 1 ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<p class="artinar-ok">' . esc_html(
				sprintf(
					/* translators: %s: email address. */
					__( 'Thanks! We’ll let you know at %s when visitors view your artwork in 3D.', 'artinar' ),
					(string) get_option( 'artinar_connected_email', '' )
				)
			) . '</p>';
		}

		// When connected, log the owner straight into the dashboard; otherwise link plainly.
		$dashboard_url = $connected ? $this->dashboard_login_url() : ARTINAR_API_BASE;
		// Lead with the plan picker when they came here to buy, or when their plan
		// is already turning artwork away.
		$wants_plan = $full || ( $connected && 'subscribe' === (string) get_option( 'artinar_signup_intent', '' ) );

		echo '<p class="artinar-actions">';

		if ( $wants_plan ) {
			// They asked to buy: lead with the plan picker, keep the dashboard as the escape hatch.
			echo '<a class="button button-primary button-hero" href="' . esc_url( $this->dashboard_login_url( 'subscribe' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Choose your plan', 'artinar' ) . '</a> ';
			echo '<a class="button button-hero" href="' . esc_url( $dashboard_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open ArtInAR dashboard', 'artinar' ) . '</a> ';
		} else {
			echo '<a class="button button-primary button-hero" href="' . esc_url( $dashboard_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open ArtInAR dashboard', 'artinar' ) . '</a> ';
			if ( $connected ) {
				echo '<a class="button button-hero" href="' . esc_url( $this->dashboard_login_url( 'subscribe' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View plans', 'artinar' ) . '</a> ';
			}
		}

		echo '<a class="button" href="' . esc_url( admin_url( 'options-general.php?page=artinar' ) ) . '">' . esc_html__( 'Go to settings', 'artinar' ) . '</a>';
		echo '</p>';
	}

	/**
	 * Suggest a paid plan at the end of the setup — the moment the merchant has just
	 * seen AR working on his own shop, which is when the value is clearest.
	 *
	 * Only names things that are actually true today: room beyond the free limit, and
	 * the ArtInAR credit that disappears from the preview page from the Starter plan
	 * up. Own logo and own frame settings are deliberately not listed: every plan
	 * already has those, so offering them here would be selling something the
	 * merchant owns.
	 *
	 * @param bool            $connected Whether the store is connected.
	 * @param array|\WP_Error $status    Status from the platform, or a WP_Error.
	 * @return void
	 */
	private function render_upsell( bool $connected, $status ): void {
		if ( ! $connected || ! is_array( $status ) ) {
			return;
		}

		// Al betalend, of weggeklikt: dan is dit alleen nog maar in de weg.
		if ( 'demo' !== $status['plan'] || (int) get_option( self::UPSELL_DISMISSED_OPTION, 0 ) ) {
			return;
		}

		$limit = null !== $status['product_limit'] ? (int) $status['product_limit'] : ARTINAR_FREE_LIMIT;

		$dismiss_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=artinar_dismiss_upsell' ),
			'artinar_dismiss_upsell'
		);

		echo '<div class="artinar-upsell">';
		echo '<p><strong>' . esc_html__( 'What a paid plan adds', 'artinar' ) . '</strong></p>';

		echo '<ul class="artinar-list">';
		echo '<li>' . esc_html(
			sprintf(
				/* translators: %d: number of artworks the current plan covers. */
				__( 'Room for your whole collection instead of the first %d works.', 'artinar' ),
				$limit
			)
		) . '</li>';
		echo '<li>' . esc_html__( 'From the Starter plan up, the ArtInAR credit disappears from the AR preview page — it becomes entirely yours.', 'artinar' ) . '</li>';
		echo '</ul>';

		echo '<p class="artinar-actions">';
		echo '<a class="button button-primary" href="' . esc_url( $this->dashboard_login_url( 'subscribe' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Compare the plans', 'artinar' ) . '</a> ';
		// Wie hier niets mee wil, moet er vanaf kunnen. Zonder deze uitweg staat de
		// suggestie er voorgoed, en dan is het geen aanbod meer maar een obstakel.
		echo '<a class="button-link" href="' . esc_url( $dismiss_url ) . '">' . esc_html__( 'Keep it simple', 'artinar' ) . '</a>';
		echo '</p>';
		echo '</div>';
	}

	/**
	 * Remember that the merchant waved the upgrade suggestion away.
	 *
	 * @return void
	 */
	public function handle_dismiss_upsell(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'artinar' ) );
		}
		check_admin_referer( 'artinar_dismiss_upsell' );

		update_option( self::UPSELL_DISMISSED_OPTION, 1, false );

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : $this->step_url( 'ready' ) );
		exit;
	}

	/**
	 * Inline wizard styles.
	 *
	 * @return void
	 */
	private function styles(): void {
		echo '<style>
			.artinar-wizard{max-width:720px;}
			.artinar-wizard__title{margin-top:18px;}
			.artinar-steps{display:flex;gap:0;list-style:none;margin:18px 0 0;padding:0;counter-reset:none;}
			.artinar-step{flex:1;position:relative;padding:0 6px 12px;color:#8c8f94;font-size:13px;text-align:center;border-bottom:3px solid #dcdcde;}
			.artinar-step.current{color:#1d2327;border-bottom-color:#2271b1;font-weight:600;}
			.artinar-step.done{color:#1d2327;border-bottom-color:#2271b1;}
			.artinar-upsell{margin-top:20px;padding:16px 20px;border:1px solid #c3c4c7;border-left:4px solid #2271b1;border-radius:6px;background:#f6f7f7;}
			.artinar-upsell p:first-child{margin-top:0;}
			.artinar-upsell .artinar-actions{margin-bottom:0;}
			.artinar-step a{color:inherit;text-decoration:none;display:block;}
			.artinar-step a:hover,.artinar-step a:focus{color:#2271b1;}
			.artinar-step__num{display:block;width:26px;height:26px;line-height:26px;margin:0 auto 6px;border-radius:50%;background:#dcdcde;color:#fff;font-weight:600;}
			.artinar-step.current .artinar-step__num,.artinar-step.done .artinar-step__num{background:#2271b1;}
			.artinar-wizard__card{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:24px 28px;margin-top:20px;box-shadow:0 1px 2px rgba(0,0,0,0.04);}
			.artinar-wizard__card h2{margin-top:0;}
			.artinar-actions{margin-top:24px;}
			.artinar-highlight{display:inline-block;background:#edf7ed;border:1px solid #c3e6c3;color:#1e4620;border-radius:6px;padding:8px 12px;font-weight:600;}
			.artinar-warning{background:#fcf9e8;border-left:4px solid #dba617;padding:10px 12px;margin:16px 0 0;}
			.artinar-ok{background:#edfaef;border-left:4px solid #00a32a;padding:10px 12px;margin:16px 0 0;}
			.artinar-list,.artinar-checklist{margin:12px 0 0;padding:0;list-style:none;}
			.artinar-list li,.artinar-checklist li{padding:6px 0 6px 26px;position:relative;}
			.artinar-list li:before,.artinar-checklist li.ok:before{content:"";position:absolute;left:2px;top:11px;width:12px;height:7px;border-left:2px solid #2271b1;border-bottom:2px solid #2271b1;transform:rotate(-45deg);}
			.artinar-optional{margin-top:18px;border-top:1px solid #f0f0f1;padding-top:14px;}
			.artinar-optional summary{cursor:pointer;color:#2271b1;font-weight:600;}
			.artinar-optional[open] summary{margin-bottom:8px;}
			.artinar-claim{background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px;padding:14px 16px;margin:20px 0 0;}
			.artinar-claim p{margin:0 0 8px;}
			.artinar-claim form{margin-top:10px;}
			.artinar-checklist li.todo:before{content:"!";position:absolute;left:4px;top:6px;color:#bd8600;font-weight:700;}
			.artinar-checklist li.busy:before{content:"";position:absolute;left:2px;top:9px;width:12px;height:12px;border:2px solid #2271b1;border-right-color:transparent;border-radius:50%;animation:artinar-spin 0.9s linear infinite;}
			@keyframes artinar-spin{to{transform:rotate(360deg);}}
			@media (prefers-reduced-motion: reduce){.artinar-checklist li.busy:before{animation:none;}}
			.artinar-products{margin:22px 0 0;border-top:1px solid #f0f0f1;padding-top:16px;}
			.artinar-products h3{margin:0 0 6px;}
			.artinar-categories{margin:12px 0;padding:10px 12px;max-height:220px;overflow-y:auto;border:1px solid #dcdcde;border-radius:6px;background:#fbfbfc;}
			.artinar-categories li{margin:0 0 4px;}
			.artinar-categories li:last-child{margin-bottom:0;}
		</style>';
	}
}
