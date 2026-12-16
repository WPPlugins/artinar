<?php
/**
 * The moment the first artwork is ready in 3D.
 *
 * Merchants who saw their own artwork on their own wall stay; until now that
 * moment happened somewhere we could not see, if at all. As soon as the first
 * product carries an AR preview URL, wp-admin shows that artwork with a QR code:
 * scan it and the painting hangs on your wall. In the setup wizard the card sits
 * on the last step; everywhere else it is a notice until it has been seen.
 *
 * The QR link carries src=owner, so the merchant's own scan does not count as a
 * visitor in his statistics.
 *
 * @package ArtInAR
 */

namespace ArtInAR;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows the first AR-ready artwork with a QR code to try it on your own wall.
 */
class First_Model {

	/**
	 * User meta flag: this user has seen the card.
	 */
	private const SEEN_META = 'artinar_first_model_seen';

	/**
	 * Transient set while no product is ready yet, so the notice does not query on every admin load.
	 */
	private const NONE_YET_TRANSIENT = 'artinar_first_model_none';

	/**
	 * Admin screens the notice may appear on.
	 *
	 * @var string[]
	 */
	private const SCREENS = array( 'dashboard', 'plugins', 'edit-product', 'product', 'settings_page_artinar' );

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
	 * Constructor: register admin hooks.
	 */
	private function __construct() {
		add_action( 'admin_notices', array( $this, 'maybe_show_notice' ) );
		add_action( 'admin_post_artinar_first_model_seen', array( $this, 'handle_seen' ) );
	}

	/**
	 * Show the card as a notice once the first artwork is ready, until it has been seen.
	 *
	 * @return void
	 */
	public function maybe_show_notice(): void {
		if ( ! current_user_can( 'manage_options' ) || 1 !== (int) get_option( 'artinar_connected', 0 ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, self::SCREENS, true ) ) {
			return;
		}
		if ( get_user_meta( get_current_user_id(), self::SEEN_META, true ) || get_transient( self::NONE_YET_TRANSIENT ) ) {
			return;
		}

		$product = self::ready_product();
		if ( null === $product ) {
			set_transient( self::NONE_YET_TRANSIENT, 1, 10 * MINUTE_IN_SECONDS );
			return;
		}

		$seen_url = wp_nonce_url( admin_url( 'admin-post.php?action=artinar_first_model_seen' ), 'artinar_first_model_seen' );

		echo '<div class="notice notice-success">';
		self::render_card( $product, $seen_url );
		echo '</div>';
	}

	/**
	 * Remember that the current user has seen the card.
	 *
	 * @return void
	 */
	public function handle_seen(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'artinar' ) );
		}
		check_admin_referer( 'artinar_first_model_seen' );

		self::mark_seen();

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Seen in the wizard counts too: the notice would only repeat it.
	 *
	 * @return void
	 */
	public static function mark_seen(): void {
		update_user_meta( get_current_user_id(), self::SEEN_META, 1 );
	}

	/**
	 * The most recently finished published artwork with an AR preview, or null.
	 *
	 * @return array{id: int, name: string, url: string, image: string}|null
	 */
	public static function ready_product(): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = %s AND pm.meta_value <> '' AND p.post_type = 'product' AND p.post_status = 'publish'
				ORDER BY pm.meta_id DESC LIMIT 1",
				Plugin::preview_meta_key()
			)
		);

		// Alleen een gewone link; geen wp_http_validate_url(): die zoekt de host op in
		// DNS en is bedoeld voor uitgaande verzoeken, niet voor een link in een QR-code.
		if ( ! $row || ! in_array( wp_parse_url( (string) $row->meta_value, PHP_URL_SCHEME ), array( 'http', 'https' ), true ) ) {
			return null;
		}

		$image = get_the_post_thumbnail_url( (int) $row->post_id, 'medium' );

		return array(
			'id'    => (int) $row->post_id,
			'name'  => get_the_title( (int) $row->post_id ),
			'url'   => add_query_arg( 'src', 'owner', (string) $row->meta_value ),
			'image' => $image ? $image : '',
		);
	}

	/**
	 * The card: the artwork, a QR code for the phone, and a link for this screen.
	 *
	 * @param array{id: int, name: string, url: string, image: string} $product  From ready_product().
	 * @param string                                                   $seen_url Dismiss link, empty for none.
	 * @return void
	 */
	public static function render_card( array $product, string $seen_url = '' ): void {
		self::enqueue_qr();

		echo '<div class="artinar-first-model" style="display:flex;gap:20px;align-items:center;flex-wrap:wrap;padding:12px 0;">';

		echo '<div class="artinar-first-model__qr" data-artinar-qr="' . esc_url( $product['url'] ) . '" style="width:148px;height:148px;background:#fff;padding:6px;border:1px solid #dcdcde;border-radius:6px;box-sizing:content-box;"></div>';

		if ( '' !== $product['image'] ) {
			echo '<img src="' . esc_url( $product['image'] ) . '" alt="" style="width:110px;height:148px;object-fit:cover;border-radius:6px;" />';
		}

		echo '<div style="flex:1;min-width:220px;">';
		echo '<p style="margin:0 0 6px;font-size:15px;"><strong>' . esc_html__( 'Your artwork is ready in 3D', 'artinar' ) . '</strong></p>';
		echo '<p style="margin:0 0 12px;">' . esc_html(
			sprintf(
				/* translators: %s: product name. */
				__( 'Scan the code with your phone and hang “%s” on your own wall — exactly what your visitors will see.', 'artinar' ),
				$product['name']
			)
		) . '</p>';
		echo '<p style="margin:0;">';
		echo '<a class="button button-primary" href="' . esc_url( $product['url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'View in 3D on this computer', 'artinar' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( (string) get_permalink( $product['id'] ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'See it in your shop', 'artinar' ) . '</a>';
		if ( '' !== $seen_url ) {
			echo ' <a class="button-link" style="margin-left:8px;" href="' . esc_url( $seen_url ) . '">' . esc_html__( 'Done, I’ve seen it', 'artinar' ) . '</a>';
		}
		echo '</p>';

		// Het moment om naar een adres te vragen: de winkelier ziet net zijn eigen werk
		// aan de muur. Zonder adres horen we hem nooit meer, en hij ons niet.
		if ( Setup_Wizard::needs_email() ) {
			echo '<div class="artinar-first-model__claim" style="margin-top:14px;padding-top:12px;border-top:1px solid #dcdcde;">';
			Setup_Wizard::render_claim_form(
				__( 'Want to know when visitors hang it on their wall?', 'artinar' ),
				__( 'Leave your email address and we’ll tell you when visitors view your artwork in 3D. You can then also sign in to the ArtInAR dashboard from anywhere.', 'artinar' )
			);
			echo '</div>';
		}

		echo '</div>';

		echo '</div>';
	}

	/**
	 * Load the QR library the storefront already ships and draw every code on the page.
	 *
	 * @return void
	 */
	private static function enqueue_qr(): void {
		if ( ! wp_script_is( 'qr-code-styling', 'registered' ) ) {
			wp_register_script( 'qr-code-styling', ARTINAR_URL . 'assets/js/qr-code-styling.min.js', array(), '1.9.2', true );
		}
		wp_enqueue_script( 'qr-code-styling' );

		static $drawn = false;
		if ( $drawn ) {
			return;
		}
		$drawn = true;

		wp_add_inline_script(
			'qr-code-styling',
			"document.addEventListener('DOMContentLoaded',function(){document.querySelectorAll('[data-artinar-qr]').forEach(function(el){if(typeof QRCodeStyling==='undefined'){return;}new QRCodeStyling({width:148,height:148,type:'svg',data:el.getAttribute('data-artinar-qr'),margin:0,qrOptions:{errorCorrectionLevel:'M'},dotsOptions:{color:'#1d2327',type:'square'},backgroundOptions:{color:'#ffffff'}}).append(el);});});"
		);
	}
}
