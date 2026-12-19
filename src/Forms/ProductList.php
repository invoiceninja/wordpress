<?php
/**
 * The order and groups of a quote form's products.
 *
 * @package InvoiceNinja
 */

declare(strict_types=1);

namespace InvoiceNinja\Forms;

use InvoiceNinja\Catalog\Categories;

/**
 * Puts the products a Quote Request Form offers in order, and in groups by category. It can
 * follow the Products block on the shop page, so people find what they saw in the shop.
 */
final class ProductList {

	/**
	 * A product as arrange() reads it.
	 *
	 * @param string $id      Invoice Ninja product id.
	 * @param string $title   Name.
	 * @param float  $price   Price.
	 * @param int    $post_id Product post.
	 * @return array{id: string, title: string, price: float, date: string, categories: list<array{id: string, slug: string, name: string}>}
	 */
	public static function row( string $id, string $title, float $price, int $post_id ): array {
		$terms = get_the_terms( $post_id, Categories::TAXONOMY );
		$rows  = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$rows[] = array(
				'id'   => (string) get_term_meta( $term->term_id, Categories::TAG_META, true ),
				'slug' => $term->slug,
				'name' => html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			);
		}
		return array(
			'id'         => $id,
			'title'      => $title,
			'price'      => $price,
			'date'       => (string) get_post_field( 'post_date', $post_id ),
			'categories' => $rows,
		);
	}

	/**
	 * The products in order, in one unnamed group or one for each category (pure, for tests).
	 * A product in several categories is listed once, in the first of them.
	 *
	 * @param list<array{id: string, title: string, price: float, date: string, categories: list<array{id: string, slug: string, name: string}>}> $rows  Products, as ticked in the block.
	 * @param string                                                                                                                              $sort  ticked, title or shop.
	 * @param bool                                                                                                                                $group Whether to group by category.
	 * @param array<string, mixed>                                                                                                                $shop  The shop's Products block attributes: orderBy, productOrder, categories.
	 * @return list<array{name: string, ids: list<string>}> The group of products in no category has no name and comes last.
	 */
	public static function arrange( array $rows, string $sort, bool $group, array $shop = array() ): array {
		$by = 'shop' === $sort ? (string) ( $shop['orderBy'] ?? 'title' ) : $sort;
		if ( 'ticked' !== $by ) {
			$at = array_flip( Categories::refs( $shop['productOrder'] ?? array(), 500 ) );
			usort(
				$rows,
				static function ( array $x, array $y ) use ( $by, $at ): int {
					$first = match ( $by ) {
						'price'  => $x['price'] <=> $y['price'],
						'date'   => $y['date'] <=> $x['date'],
						'custom' => ( $at[ $x['id'] ] ?? count( $at ) ) <=> ( $at[ $y['id'] ] ?? count( $at ) ),
						default  => 0,
					};
					return 0 !== $first ? $first : self::compare( $x['title'], $y['title'] );
				}
			);
		}
		if ( ! $group ) {
			return array(
				array(
					'name' => '',
					'ids'  => array_column( $rows, 'id' ),
				),
			);
		}
		// The shop's chosen categories in their order, then the others by name.
		$chosen = Categories::refs( $shop['categories'] ?? array() );
		$slugs  = array_map( 'sanitize_title', $chosen );
		$place  = static function ( array $category ) use ( $chosen, $slugs ): int {
			$at = '' !== $category['id'] ? array_search( $category['id'], $chosen, true ) : false;
			$at = false === $at ? array_search( $category['slug'], $slugs, true ) : $at;
			return false === $at ? count( $chosen ) : (int) $at;
		};
		$order  = static fn( array $x, array $y ): int => array( $place( $x ), self::compare( $x['name'], $y['name'] ) ) <=> array( $place( $y ), 0 );
		$groups = array();
		$named  = array();
		$rest   = array();
		foreach ( $rows as $row ) {
			$categories = $row['categories'];
			usort( $categories, $order );
			if ( ! $categories ) {
				$rest[] = $row['id'];
				continue;
			}
			$named[ 's:' . $categories[0]['slug'] ]    = $categories[0];
			$groups[ 's:' . $categories[0]['slug'] ][] = $row['id'];
		}
		uasort( $named, $order );
		$out = array();
		foreach ( $named as $key => $category ) {
			$out[] = array(
				'name' => $category['name'],
				'ids'  => $groups[ $key ],
			);
		}
		if ( $rest || ! $out ) {
			$out[] = array(
				'name' => '',
				'ids'  => $rest,
			);
		}
		return $out;
	}

	/**
	 * Names A to Z, whatever their case and accents, like the shop's own query.
	 *
	 * @param string $x Name.
	 * @param string $y Name.
	 */
	private static function compare( string $x, string $y ): int {
		return strcasecmp( remove_accents( $x ), remove_accents( $y ) );
	}
}
