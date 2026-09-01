<?php
/**
 * Lets the merchant pick which product image becomes the 3D model.
 *
 * WooCommerce hands the platform the featured image first and the gallery after it.
 * That order is meant for the shop, not for us: merchants regularly put a room shot
 * ("this is how it looks on your wall") in front, and then the platform converts a
 * living room instead of the artwork.
 *
 * This meta box stores the chosen attachment id in the ARTINAR_SOURCE_IMAGE_META
 * post meta. The platform reads that meta on its next sync — WooCommerce is the
 * source of truth for this setting, and the ArtInAR dashboard writes back to the
 * same key — so no separate API call is needed here: saving the product fires the
 * product.updated webhook the platform already listens to.
 *
 * Leaving the choice on "Automatic" hands the decision back to the platform, which
 * compares each image's aspect ratio with the product's width and height.
 *
 * @package ArtInAR
 */

namespace ArtInAR;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product-editor picker for the image the 3D model is built from.
 */
class Source_Image {

	/**
	 * Post meta holding the chosen attachment id. Shared with the platform.
	 */
	public const META_KEY = 'art_in_ar_source_image_id';

	/**
	 * Nonce action and field name for the meta box.
	 */
	private const NONCE_ACTION = 'artinar_save_source_image';
	private const NONCE_NAME   = 'artinar_source_image_nonce';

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
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ), 10, 2 );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save' ) );
		add_action( 'admin_head', array( $this, 'styles' ) );
	}

	/**
	 * Register the meta box, but only when there is something to choose between.
	 * With a single product image the featured image is the only candidate.
	 *
	 * @param string        $post_type Current post type.
	 * @param \WP_Post|null $post      Current post.
	 * @return void
	 */
	public function add_meta_box( $post_type, $post = null ): void {
		if ( 'product' !== $post_type || ! $post instanceof \WP_Post ) {
			return;
		}

		if ( count( $this->image_ids( (int) $post->ID ) ) < 2 ) {
			return;
		}

		add_meta_box(
			'artinar_source_image',
			__( 'ArtInAR — image for the 3D model', 'artinar' ),
			array( $this, 'render' ),
			'product',
			'normal',
			'default'
		);
	}

	/**
	 * Render the picker.
	 *
	 * @param \WP_Post $post Current product post.
	 * @return void
	 */
	public function render( $post ): void {
		$image_ids = $this->image_ids( (int) $post->ID );

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

		$selected = $this->selected_id( (int) $post->ID );

		echo '<p class="description">' . esc_html__( 'Pick the photo of the artwork itself. A photo of the artwork hanging in a room makes for a poor 3D model.', 'artinar' ) . '</p>';

		echo '<div class="artinar-source-image-grid">';

		$this->render_choice(
			'',
			0 === $selected,
			'<span class="artinar-source-image-auto"><span class="dashicons dashicons-superhero-alt" aria-hidden="true"></span></span>',
			__( 'Automatic', 'artinar' ),
			__( 'Matched on aspect ratio', 'artinar' )
		);

		foreach ( $image_ids as $index => $image_id ) {
			$thumbnail = wp_get_attachment_image( $image_id, 'thumbnail', false, array( 'class' => 'artinar-source-image-thumb' ) );

			if ( ! $thumbnail ) {
				continue;
			}

			$this->render_choice(
				(string) $image_id,
				$image_id === $selected,
				$thumbnail,
				0 === $index ? __( 'Featured image', 'artinar' ) : __( 'Gallery', 'artinar' ),
				$this->dimensions_label( $image_id )
			);
		}

		echo '</div>';

		echo '<p class="description">' . esc_html__( 'The 3D model is rebuilt automatically after you update the product.', 'artinar' ) . '</p>';
	}

	/**
	 * Render a single radio choice.
	 *
	 * @param string $value    Submitted value ('' for automatic).
	 * @param bool   $checked  Whether this choice is the current one.
	 * @param string $media    Thumbnail or icon HTML.
	 * @param string $label    Short label under the thumbnail.
	 * @param string $sublabel Secondary line, may be empty.
	 * @return void
	 */
	private function render_choice( string $value, bool $checked, string $media, string $label, string $sublabel = '' ): void {
		printf(
			'<label class="artinar-source-image-choice"><input type="radio" name="%1$s" value="%2$s"%3$s />%4$s<span class="artinar-source-image-label">%5$s</span>%6$s</label>',
			esc_attr( self::META_KEY ),
			esc_attr( $value ),
			checked( $checked, true, false ),
			wp_kses_post( $media ),
			esc_html( $label ),
			'' === $sublabel ? '' : '<span class="artinar-source-image-sublabel">' . esc_html( $sublabel ) . '</span>'
		);
	}

	/**
	 * Persist the choice.
	 *
	 * @param int $post_id Product id.
	 * @return void
	 */
	public function save( $post_id ): void {
		$post_id = (int) $post_id;

		// Without the nonce field the meta box was never rendered (hidden through
		// screen options, or a quick edit), so there is nothing to save. Bailing out
		// here keeps an existing choice instead of silently clearing it.
		$nonce = isset( $_POST[ self::NONCE_NAME ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ) : '';

		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$submitted = isset( $_POST[ self::META_KEY ] ) ? absint( wp_unslash( $_POST[ self::META_KEY ] ) ) : 0;

		// Only accept an image that actually belongs to this product; a stale form
		// should not be able to point the 3D conversion at an arbitrary attachment.
		if ( $submitted > 0 && ! in_array( $submitted, $this->image_ids( $post_id ), true ) ) {
			$submitted = 0;
		}

		if ( 0 === $submitted ) {
			// An empty string rather than a delete: the platform reads "meta present but
			// empty" as "automatic", and a missing meta as "never chosen".
			update_post_meta( $post_id, self::META_KEY, '' );

			return;
		}

		update_post_meta( $post_id, self::META_KEY, (string) $submitted );
	}

	/**
	 * The attachment ids of this product, featured image first.
	 *
	 * @param int $post_id Product id.
	 * @return int[]
	 */
	private function image_ids( int $post_id ): array {
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $post_id ) : null;

		if ( ! $product ) {
			return array();
		}

		$ids = array_merge(
			array( (int) $product->get_image_id() ),
			array_map( 'intval', (array) $product->get_gallery_image_ids() )
		);

		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * The currently chosen attachment id, or 0 for automatic.
	 *
	 * @param int $post_id Product id.
	 * @return int
	 */
	private function selected_id( int $post_id ): int {
		return absint( get_post_meta( $post_id, self::META_KEY, true ) );
	}

	/**
	 * The pixel size of an attachment as "1600 × 1200", or an empty string.
	 *
	 * @param int $image_id Attachment id.
	 * @return string
	 */
	private function dimensions_label( int $image_id ): string {
		$meta = wp_get_attachment_metadata( $image_id );

		if ( ! is_array( $meta ) || empty( $meta['width'] ) || empty( $meta['height'] ) ) {
			return '';
		}

		return sprintf(
			/* translators: 1: image width in pixels, 2: image height in pixels. */
			__( '%1$d × %2$d', 'artinar' ),
			(int) $meta['width'],
			(int) $meta['height']
		);
	}

	/**
	 * Styles for the picker grid.
	 *
	 * @return void
	 */
	public function styles(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || 'product' !== $screen->post_type ) {
			return;
		}

		echo '<style>
			.artinar-source-image-grid{display:flex;flex-wrap:wrap;gap:12px;margin:12px 0;}
			.artinar-source-image-choice{display:flex;flex-direction:column;align-items:center;gap:2px;width:120px;padding:8px;border:2px solid #dcdcde;border-radius:6px;cursor:pointer;text-align:center;background:#fff;}
			.artinar-source-image-choice:hover{border-color:#a7aaad;}
			.artinar-source-image-choice:has(input:checked){border-color:#2271b1;background:#f0f6fc;}
			.artinar-source-image-choice input{margin:0 0 4px;}
			.artinar-source-image-thumb{width:100px;height:100px;object-fit:contain;background:#f6f7f7;}
			.artinar-source-image-auto{display:flex;align-items:center;justify-content:center;width:100px;height:100px;background:#f6f7f7;}
			.artinar-source-image-auto .dashicons{font-size:32px;width:32px;height:32px;color:#787c82;}
			.artinar-source-image-label{font-size:12px;font-weight:600;line-height:1.4;}
			.artinar-source-image-sublabel{font-size:11px;color:#787c82;line-height:1.4;}
		</style>';
	}
}
