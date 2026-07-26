<?php
/**
 * A tasteful, one-time review request shown after the merchant has seen value.
 *
 * Ratings drive WordPress.org search ranking and installs. This nudge only
 * appears once the store is connected AND has at least one AR-ready product,
 * and only after a short grace period — then it can be dismissed for good.
 * It never incentivises reviews (against WordPress.org guidelines); it just
 * asks, once, at a good moment.
 *
 * @package ArtInAR
 */

namespace ArtInAR;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows a dismissible "please review" admin notice at the right moment.
 */
class Review_Request {

	/**
	 * User meta flag: the notice has been dismissed (or the user already reviewed).
	 */
	private const DISMISSED_META = 'artinar_review_dismissed';

	/**
	 * Option storing when the store first became eligible (the grace-period clock).
	 */
	private const MILESTONE_OPTION = 'artinar_review_milestone_at';

	/**
	 * Grace period between first eligibility and showing the notice.
	 */
	private const DELAY = 7 * DAY_IN_SECONDS;

	/**
	 * WordPress.org "write a review" URL for this plugin.
	 */
	private const REVIEW_URL = 'https://wordpress.org/support/plugin/artinar/reviews/#new-post';

	/**
	 * Admin screens the notice may appear on (kept polite and relevant).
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
		add_action( 'admin_notices', array( $this, 'maybe_show' ) );
		add_action( 'admin_post_artinar_dismiss_review', array( $this, 'handle_dismiss' ) );
	}

	/**
	 * Show the review notice when the moment is right.
	 *
	 * @return void
	 */
	public function maybe_show(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// Only on a curated set of screens.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, self::SCREENS, true ) ) {
			return;
		}
		// Already handled by this user.
		if ( get_user_meta( get_current_user_id(), self::DISMISSED_META, true ) ) {
			return;
		}
		// Needs a connected store.
		if ( 1 !== (int) get_option( 'artinar_connected', 0 ) ) {
			return;
		}

		$milestone = (int) get_option( self::MILESTONE_OPTION, 0 );
		if ( 0 === $milestone ) {
			// Start the grace-period clock the first time an AR-ready product exists.
			// Re-checked at most once a day to avoid a query on every admin load.
			if ( get_transient( 'artinar_review_check' ) ) {
				return;
			}
			if ( $this->has_ar_ready_product() ) {
				update_option( self::MILESTONE_OPTION, time(), false );
			} else {
				set_transient( 'artinar_review_check', 1, DAY_IN_SECONDS );
			}
			return; // Never show on the same load we start the clock.
		}

		if ( ( time() - $milestone ) < self::DELAY ) {
			return;
		}

		$dismiss_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=artinar_dismiss_review' ),
			'artinar_dismiss_review'
		);

		echo '<div class="notice notice-info is-dismissible"><p>';
		echo '<strong>' . esc_html__( 'Enjoying ArtInAR?', 'artinar' ) . '</strong> ';
		echo esc_html__( 'If ArtInAR helps sell your art, a quick review helps other galleries and artists discover it. It only takes a minute.', 'artinar' );
		echo '</p><p>';
		echo '<a class="button button-primary" href="' . esc_url( self::REVIEW_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Leave a review', 'artinar' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( $dismiss_url ) . '">' . esc_html__( 'I’ve already left one', 'artinar' ) . '</a> ';
		echo '<a href="' . esc_url( $dismiss_url ) . '">' . esc_html__( 'Maybe later', 'artinar' ) . '</a>';
		echo '</p></div>';
	}

	/**
	 * Dismiss the review notice permanently for the current user.
	 *
	 * @return void
	 */
	public function handle_dismiss(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'artinar' ) );
		}
		check_admin_referer( 'artinar_dismiss_review' );

		update_user_meta( get_current_user_id(), self::DISMISSED_META, 1 );

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Whether at least one product carries an AR preview URL.
	 *
	 * @return bool
	 */
	private function has_ar_ready_product(): bool {
		global $wpdb;
		$key = (string) get_option( 'artinar_preview_meta_key', 'art_in_ar_preview_url' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> '' LIMIT 1",
				$key
			)
		);
		return null !== $found;
	}
}
