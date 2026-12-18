<?php
/**
 * Product categories, kept in step with Invoice Ninja's product tags.
 *
 * @package InvoiceNinja
 */

declare(strict_types=1);

namespace InvoiceNinja\Catalog;

/**
 * Each Invoice Ninja product tag is a term of TAXONOMY, linked by the tag's id (term meta
 * TAG_META), so a tag renamed in Invoice Ninja renames its term instead of adding another.
 * The sync sets each product's terms; terms no product uses any more are removed after a
 * sync. Shoppers filter the Products block by them; there are no category archive pages.
 *
 * Names belong to Invoice Ninja. The description and the slug belong to this site: people who
 * manage the plugin can edit them (Products > Categories), and the sync leaves them alone.
 */
final class Categories {

	public const TAXONOMY = 'invoiceninja_category';

	public const TAG_META = '_invoiceninja_tag_id';

	/**
	 * Set while the sync itself renames a term.
	 */
	private static bool $renaming = false;

	/**
	 * Register hooks.
	 */
	public static function hooks(): void {
		add_action( 'init', array( self::class, 'register' ), 11 );
		add_filter( 'map_meta_cap', array( self::class, 'termCaps' ), 10, 4 );
		add_filter( 'wp_update_term_data', array( self::class, 'keepName' ), 10, 3 );
		add_filter( self::TAXONOMY . '_row_actions', array( self::class, 'rowActions' ) );
		add_action( self::TAXONOMY . '_edit_form', array( self::class, 'lockName' ) );
		add_action( 'after-' . self::TAXONOMY . '-table', array( self::class, 'listNote' ) );
	}

	/**
	 * Editing one category (its description and slug) is allowed; the taxonomy's own
	 * edit_terms stays refused, which also keeps "Add new" off the screen.
	 *
	 * @param mixed  $caps    Capabilities needed.
	 * @param string $cap     Capability checked.
	 * @param int    $user_id User.
	 * @param mixed  $args    Term id first.
	 * @return mixed
	 */
	public static function termCaps( $caps, $cap, $user_id, $args ) {
		unset( $user_id );
		if ( 'edit_term' !== $cap || ! is_array( $args ) || empty( $args[0] ) ) {
			return $caps;
		}
		$term = get_term( (int) $args[0] );
		return $term instanceof \WP_Term && self::TAXONOMY === $term->taxonomy ? array( \InvoiceNinja\Core\Capabilities::MANAGE ) : $caps;
	}

	/**
	 * A category keeps the name its tag has in Invoice Ninja.
	 *
	 * @param mixed  $data     Term data to save.
	 * @param int    $term_id  Term.
	 * @param string $taxonomy Taxonomy.
	 * @return mixed
	 */
	public static function keepName( $data, $term_id, $taxonomy ) {
		if ( self::TAXONOMY === $taxonomy && ! self::$renaming && is_array( $data ) ) {
			$term = get_term( (int) $term_id, self::TAXONOMY );
			if ( $term instanceof \WP_Term ) {
				$data['name'] = $term->name;
			}
		}
		return $data;
	}

	/**
	 * No Quick Edit: it only offers the name and the slug.
	 *
	 * @param mixed $actions Row actions.
	 * @return mixed
	 */
	public static function rowActions( $actions ) {
		if ( is_array( $actions ) ) {
			unset( $actions['inline hide-if-no-js'] );
		}
		return $actions;
	}

	/**
	 * On a category's edit screen: the name is read-only (the text under it says why).
	 */
	public static function lockName(): void {
		wp_print_inline_script_tag( "( function () { var name = document.getElementById( 'name' ); if ( name ) { name.readOnly = true; } }() );" );
	}

	/**
	 * Under the list of categories: where they come from.
	 */
	public static function listNote(): void {
		echo '<p class="description">' . esc_html__( 'These are your Invoice Ninja product tags. Add, rename or delete them in Invoice Ninja. Edit one here to write its description or change its slug. A category you wrote a description for stays in this list after its tag is gone: clear the description, and the next sync removes it.', 'invoiceninja' ) . '</p>';
	}

	/**
	 * Register the taxonomy.
	 */
	public static function register(): void {
		if ( taxonomy_exists( self::TAXONOMY ) ) {
			return;
		}
		register_taxonomy(
			self::TAXONOMY,
			ProductSync::POST_TYPE,
			array(
				'labels'             => array(
					'name'                   => __( 'Categories', 'invoiceninja' ),
					'singular_name'          => __( 'Category', 'invoiceninja' ),
					'edit_item'              => __( 'Edit category', 'invoiceninja' ),
					'update_item'            => __( 'Update category', 'invoiceninja' ),
					'search_items'           => __( 'Search categories', 'invoiceninja' ),
					'not_found'              => __( 'No categories found.', 'invoiceninja' ),
					'back_to_items'          => __( '← Go to Categories', 'invoiceninja' ),
					'name_field_description' => __( 'The name of the product tag in Invoice Ninja. Rename it there.', 'invoiceninja' ),
					'slug_field_description' => __( 'Used in the link to the category in your shop.', 'invoiceninja' ),
					'desc_field_description' => __( 'Shown above the category’s products in the Products block.', 'invoiceninja' ),
				),
				'description'        => __( 'Product tags from Invoice Ninja.', 'invoiceninja' ),
				'public'             => false,
				'publicly_queryable' => false,
				'show_ui'            => true,
				'show_in_menu'       => true,
				'show_admin_column'  => true,
				'show_in_nav_menus'  => false,
				'show_tagcloud'      => false,
				'show_in_rest'       => false,
				'hierarchical'       => false,
				'rewrite'            => false,
				'query_var'          => false,
				// Invoice Ninja owns them: they're added, renamed and deleted there (see termCaps()).
				'meta_box_cb'        => false,
				'capabilities'       => array(
					'manage_terms' => 'manage_invoiceninja',
					'edit_terms'   => 'do_not_allow',
					'delete_terms' => 'do_not_allow',
					'assign_terms' => 'do_not_allow',
				),
			)
		);
	}

	/**
	 * Tags from an Invoice Ninja product (pure, for tests): id and name, sorted by id.
	 *
	 * @param mixed $tags The product's tags field.
	 * @return list<array{id: string, name: string}>
	 */
	public static function fromProduct( mixed $tags ): array {
		$out = array();
		foreach ( is_array( $tags ) ? $tags : array() as $tag ) {
			if ( ! is_array( $tag ) ) {
				continue;
			}
			$id   = ProductSync::cleanId( (string) ( $tag['id'] ?? '' ) );
			$name = trim( sanitize_text_field( (string) ( $tag['name'] ?? '' ) ) );
			if ( '' === $id || '' === $name ) {
				continue;
			}
			$out[ $id ] = array(
				'id'   => $id,
				'name' => mb_substr( $name, 0, 190 ),
			);
		}
		ksort( $out, SORT_STRING );
		return array_values( $out );
	}

	/**
	 * Give a product post exactly these categories, adding or renaming terms as needed.
	 *
	 * @param int                                    $post_id Post.
	 * @param list<array{id: string, name: string}> $tags    Tags.
	 */
	public static function assign( int $post_id, array $tags ): void {
		self::register();
		$ids = array();
		foreach ( $tags as $tag ) {
			$term = self::term( $tag['id'], $tag['name'] );
			if ( $term > 0 ) {
				$ids[] = $term;
			}
		}
		wp_set_object_terms( $post_id, $ids, self::TAXONOMY );
	}

	/**
	 * The term for a tag: found by the tag's id, renamed when the name changed, or added.
	 *
	 * @param string $tag_id Invoice Ninja tag id.
	 * @param string $name   Tag name.
	 */
	private static function term( string $tag_id, string $name ): int {
		$found = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => false,
				'number'     => 1,
				'fields'     => 'all',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one indexed key, only while syncing.
					array(
						'key'   => self::TAG_META,
						'value' => $tag_id,
					),
				),
			)
		);
		$term  = is_array( $found ) && isset( $found[0] ) && $found[0] instanceof \WP_Term ? $found[0] : null;
		if ( null !== $term ) {
			// WordPress keeps names HTML-encoded ("Food &amp; Drink"): that isn't a new name.
			if ( self::plain( $term->name ) !== self::plain( $name ) ) {
				self::rename( $term, $name );
			}
			return (int) $term->term_id;
		}
		$added = wp_insert_term( $name, self::TAXONOMY );
		if ( is_wp_error( $added ) ) {
			$existing = (int) $added->get_error_data( 'term_exists' );
			if ( $existing > 0 && '' === (string) get_term_meta( $existing, self::TAG_META, true ) ) {
				// A term with this name and no link yet (another tag had it before a rename): take it over.
				$added = array( 'term_id' => $existing );
			} else {
				// The name is taken by another tag's term (a previous company's "Sale", or a name
				// that differs only in case): a term of its own, with a slug made unique by the tag.
				$added = wp_insert_term( $name, self::TAXONOMY, array( 'slug' => sanitize_title( $name . '-' . $tag_id ) ) );
				if ( is_wp_error( $added ) ) {
					return 0;
				}
			}
		}
		update_term_meta( (int) $added['term_id'], self::TAG_META, $tag_id );
		return (int) $added['term_id'];
	}

	/**
	 * A name as plain text.
	 *
	 * @param string $name Name.
	 */
	private static function plain( string $name ): string {
		return html_entity_decode( $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Give a term its tag's new name. Its slug follows, unless someone chose their own.
	 *
	 * @param \WP_Term $term Term.
	 * @param string   $name New name.
	 */
	private static function rename( \WP_Term $term, string $name ): void {
		$args = array( 'name' => $name );
		$auto = sanitize_title( self::plain( $term->name ) );
		$tag  = sanitize_title( (string) get_term_meta( $term->term_id, self::TAG_META, true ) );
		if ( 1 === preg_match( '/^' . preg_quote( $auto, '/' ) . '(-\d+|-' . preg_quote( $tag, '/' ) . ')?$/', $term->slug ) ) {
			$args['slug'] = wp_unique_term_slug( sanitize_title( $name ), $term );
		}
		self::$renaming = true;
		$changed        = wp_update_term( $term->term_id, self::TAXONOMY, $args );
		if ( is_wp_error( $changed ) ) {
			wp_update_term( $term->term_id, self::TAXONOMY, array( 'name' => $name ) );
		}
		self::$renaming = false;
	}

	/**
	 * Remove synced terms no product uses any more (a tag deleted or taken off every product).
	 * One with a description stays, so a tag taken off its last product for a while doesn't
	 * lose what someone wrote; the shop leaves empty categories out anyway.
	 */
	public static function prune(): void {
		global $wpdb;
		self::register();
		// One query for every unused term. Not the term count: that counts published
		// products only, and a hidden (draft) product still has its categories.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A one-off cleanup after a sync.
		$unused = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT tt.term_id FROM {$wpdb->term_taxonomy} tt LEFT JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id WHERE tt.taxonomy = %s AND tr.object_id IS NULL AND tt.description = ''",
				self::TAXONOMY
			)
		);
		foreach ( $unused as $term_id ) {
			wp_delete_term( (int) $term_id, self::TAXONOMY );
		}
	}

	/**
	 * The categories a block chose, from a list or a comma-separated string: tag ids (what the
	 * block saves, so renaming a category doesn't lose it) or slugs (easier in a shortcode).
	 *
	 * @param mixed $value Value.
	 * @param int   $max   How many to keep.
	 * @return list<string>
	 */
	public static function refs( mixed $value, int $max = 100 ): array {
		$out = array();
		foreach ( is_array( $value ) ? $value : ( is_scalar( $value ) ? explode( ',', (string) $value ) : array() ) as $ref ) {
			$ref = is_scalar( $ref ) ? trim( (string) $ref ) : '';
			if ( '' !== $ref && ! in_array( $ref, $out, true ) ) {
				$out[] = $ref;
			}
		}
		return array_slice( $out, 0, $max );
	}

	/**
	 * Categories that have published products, by slug: all of them by name, or only the
	 * chosen ones in the order they were chosen.
	 *
	 * @param list<string> $only Tag ids or slugs, or none for every category.
	 * @return array<string, array{name: string, description: string}>
	 */
	public static function forShop( array $only = array() ): array {
		$found = array();
		// Slugs as WordPress saves them: "Mugs", and the readable form of a non-Latin slug, count too.
		$slugs = array_map( 'sanitize_title', $only );
		foreach ( self::terms( true ) as $term ) {
			$row = array(
				'name'        => html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'description' => trim( $term->description ),
			);
			if ( ! $only ) {
				$found[ $term->slug ] = $row;
				continue;
			}
			$at = array_search( (string) get_term_meta( $term->term_id, self::TAG_META, true ), $only, true );
			$at = false === $at ? array_search( $term->slug, $slugs, true ) : $at;
			if ( false !== $at ) {
				$found[ (int) $at ] = array( $term->slug, $row );
			}
		}
		if ( ! $only ) {
			return $found;
		}
		ksort( $found );
		return array_column( $found, 1, 0 );
	}

	/**
	 * Every synced category for the block editor, by name.
	 *
	 * @return list<array{id: string, name: string, slug: string, count: int}>
	 */
	public static function forEditor(): array {
		$out = array();
		foreach ( self::terms( false ) as $term ) {
			$id    = (string) get_term_meta( $term->term_id, self::TAG_META, true );
			$out[] = array(
				'id'    => '' !== $id ? $id : $term->slug,
				'name'  => html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'slug'  => $term->slug,
				'count' => (int) $term->count,
			);
		}
		return $out;
	}

	/**
	 * Terms by name.
	 *
	 * @param bool $used Only those with published products.
	 * @return list<\WP_Term>
	 */
	private static function terms( bool $used ): array {
		self::register();
		$terms = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => $used,
				'orderby'    => 'name',
			)
		);
		return array_values( array_filter( is_array( $terms ) ? $terms : array(), static fn( $term ): bool => $term instanceof \WP_Term ) );
	}
}
