<?php
/**
 * Synced product photos in the media library.
 *
 * @package InvoiceNinja
 */

declare(strict_types=1);

namespace InvoiceNinja\Catalog;

use InvoiceNinja\Plugin;

/**
 * Product photos are copies: Invoice Ninja has the originals, and the sync adds and deletes
 * them here. While a product uses one, the media library says where it comes from and doesn't
 * offer to delete it. One deleted anyway (WP-CLI, a cleanup plugin) is downloaded again.
 */
final class MediaLibrary {

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( private Plugin $plugin ) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_filter( 'map_meta_cap', array( $this, 'caps' ), 10, 4 );
		add_action( 'deleted_post', array( $this, 'deleted' ), 10, 2 );
		if ( ! is_admin() ) {
			return;
		}
		add_filter( 'display_media_states', array( $this, 'states' ), 10, 2 );
		add_filter( 'attachment_fields_to_edit', array( $this, 'fields' ), 10, 2 );
		add_action( 'load-upload.php', array( $this, 'bulk' ) );
		add_action( 'load-upload.php', array( $this, 'authors' ) );
		add_filter( 'wp_prepare_attachment_for_js', array( $this, 'details' ), 10, 2 );
	}

	/**
	 * The product a synced photo belongs to, or 0: not one of ours, or the sync no longer
	 * looks after it (its product is gone, in the trash or from another company, or this site
	 * is disconnected).
	 *
	 * @param \WP_Post $photo Attachment.
	 */
	private function product( \WP_Post $photo ): int {
		$product = (int) $photo->post_parent;
		if ( 'attachment' !== $photo->post_type || $product <= 0 || ProductSync::POST_TYPE !== get_post_type( $product ) || 'trash' === get_post_status( $product ) ) {
			return 0;
		}
		if ( (int) get_post_meta( $product, '_invoiceninja_attachment', true ) !== $photo->ID && ! in_array( $photo->ID, ProductSync::galleryIds( get_post_meta( $product, ProductSync::GALLERY_META, true ) ), true ) ) {
			return 0;
		}
		if ( 'none' === $this->plugin->credentials->source() || ! $this->plugin->products->enabled() ) {
			return 0;
		}
		// Products left from another company (after a switch) aren't linked any more.
		return null !== $this->plugin->mapping->inId( 'post', $product ) ? $product : 0;
	}

	/**
	 * Nobody deletes a photo by hand while a product uses it. The sync itself doesn't ask.
	 *
	 * @param string[]     $caps Capabilities needed.
	 * @param string       $cap  Capability asked for.
	 * @param int          $user User.
	 * @param array<mixed> $args Post id first.
	 * @return string[]
	 */
	public function caps( $caps, $cap, $user, $args ): array {
		if ( 'delete_post' === $cap && isset( $args[0] ) ) {
			$post = get_post( $args[0] );
			if ( $post instanceof \WP_Post && $this->product( $post ) > 0 ) {
				return array( 'do_not_allow' );
			}
		}
		return (array) $caps;
	}

	/**
	 * A photo was deleted by something else: download it again.
	 *
	 * @param int           $id   Attachment.
	 * @param \WP_Post|null $post The deleted post.
	 */
	public function deleted( $id, $post = null ): void {
		if ( ProductSync::isQuiet() || ! $post instanceof \WP_Post ) {
			return;
		}
		$product = $this->product( $post );
		if ( $product <= 0 ) {
			return;
		}
		if ( (int) get_post_meta( $product, '_invoiceninja_attachment', true ) === (int) $id ) {
			$this->plugin->products->restoreImage( $product );
			return;
		}
		// The list the gallery holds, with the names the photos had (they decide the order).
		$docs = array();
		foreach ( (array) get_post_meta( $product, ProductSync::GALLERY_META, true ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$photo_id = (int) ( $row['attachment'] ?? 0 );
			// get_post( 0 ) would be the current post.
			$photo  = $photo_id === (int) $id ? $post : ( $photo_id > 0 ? get_post( $photo_id ) : null );
			$type   = $photo instanceof \WP_Post ? str_replace( 'image/', '', $photo->post_mime_type ) : '';
			$docs[] = array(
				'id'   => (string) ( $row['id'] ?? '' ),
				'hash' => (string) ( $row['hash'] ?? '' ),
				'type' => $type,
				'name' => $photo instanceof \WP_Post ? $photo->post_title . '.' . $type : '',
			);
		}
		$this->plugin->products->restoreGallery( $product, $docs );
	}

	/**
	 * Label in the media library's list.
	 *
	 * @param string[] $states States.
	 * @param \WP_Post $post   Attachment.
	 * @return string[]
	 */
	public function states( $states, $post ): array {
		$states = (array) $states;
		if ( $this->product( $post ) > 0 ) {
			$states['invoiceninja'] = __( 'Invoice Ninja product photo', 'invoiceninja' );
		}
		return $states;
	}

	/**
	 * Note in the photo's details.
	 *
	 * @param array<string, mixed> $fields Fields.
	 * @param \WP_Post             $post   Attachment.
	 * @return array<string, mixed>
	 */
	public function fields( $fields, $post ): array {
		$fields  = (array) $fields;
		$product = $this->product( $post );
		if ( $product > 0 ) {
			$fields['invoiceninja'] = array(
				'label' => __( 'Invoice Ninja', 'invoiceninja' ),
				'input' => 'html',
				'html'  => '<p>' . esc_html(
					sprintf(
						/* translators: %s: product name */
						__( 'A photo of your product "%s". To replace or delete it, change the product in Invoice Ninja: the copy here follows at the next sync.', 'invoiceninja' ),
						get_post_field( 'post_title', $product )
					)
				) . '</p>',
			);
		}
		return $fields;
	}

	/**
	 * Synced photos have no author. The list shows Invoice Ninja instead, and its link lists
	 * the photos without an author, as it does for a person's.
	 */
	public function authors(): void {
		$synced = fn(): bool => ( get_post() instanceof \WP_Post ) && $this->product( get_post() ) > 0;
		add_filter( 'the_author', static fn( $name ) => ! $name && $synced() ? 'Invoice Ninja' : $name );
		add_filter( 'get_the_author_ID', static fn( $id ) => ! $id && $synced() ? 'invoiceninja' : $id );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a filter in the address, like WordPress's own.
		if ( 'invoiceninja' === ( $_GET['author'] ?? '' ) ) {
			add_action(
				'pre_get_posts',
				static function ( \WP_Query $query ): void {
					if ( $query->is_main_query() ) {
						$query->set( 'author__in', array( 0 ) );
					}
				}
			);
		}
	}

	/**
	 * The same in the grid's details.
	 *
	 * @param array<string, mixed> $response Attachment data.
	 * @param \WP_Post             $post     Attachment.
	 * @return array<string, mixed>
	 */
	public function details( $response, $post ): array {
		$response = (array) $response;
		if ( 0 === (int) $post->post_author && $this->product( $post ) > 0 ) {
			$response['authorName'] = 'Invoice Ninja';
		}
		return $response;
	}

	/**
	 * Deleting several from the list: WordPress stops halfway at the first one that can't be
	 * deleted, without saying why. Say so before anything is deleted.
	 */
	public function bulk(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only reads which ones were chosen; WordPress checks the nonce before deleting.
		$action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? sanitize_key( $_REQUEST['action'] ) : '';
		$ids    = isset( $_REQUEST['media'] ) && is_array( $_REQUEST['media'] ) ? array_map( 'intval', $_REQUEST['media'] ) : array();
		// phpcs:enable
		if ( ! in_array( $action, array( 'delete', 'trash' ), true ) ) {
			return;
		}
		$ours = array();
		foreach ( $ids as $id ) {
			$post = $id > 0 ? get_post( $id ) : null;
			if ( $post instanceof \WP_Post && $this->product( $post ) > 0 ) {
				$ours[] = $post->post_title;
			}
		}
		if ( ! $ours ) {
			return;
		}
		wp_die(
			'<p>' . esc_html__( 'Nothing was deleted. These photos come from your products in Invoice Ninja, so delete them there: the copies here follow at the next sync.', 'invoiceninja' ) . '</p><ul><li>' . implode( '</li><li>', array_map( 'esc_html', $ours ) ) . '</li></ul>',
			esc_html__( 'Photos from Invoice Ninja', 'invoiceninja' ),
			array(
				'response'  => 403,
				'back_link' => true,
			)
		);
	}
}
