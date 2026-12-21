<?php
/**
 * Pricing Table and Subscribe Button.
 *
 * @package InvoiceNinja
 */

declare(strict_types=1);

namespace InvoiceNinja\Subscriptions;

use InvoiceNinja\Frontend\Store;
use InvoiceNinja\Plugin;
use InvoiceNinja\Webhooks\Events;

/**
 * Rendered from the local copy of the subscriptions, so pages are cacheable. Buttons link to
 * this site's own ?invoiceninja=subscribe&s=<id> endpoint, never to Invoice Ninja, so no
 * login or purchase link ever ends up in cached HTML.
 */
final class Blocks {

	/** Lines of "What's included" a plan keeps, section headings included. */
	public const MAX_PERKS = 40;

	public const HANDLE = 'invoiceninja-subscriptions';

	/**
	 * Constructor.
	 *
	 * @param Plugin           $plugin Plugin.
	 * @param SubscriptionSync $sync   Subscriptions.
	 */
	public function __construct( private Plugin $plugin, private SubscriptionSync $sync ) {}

	/**
	 * Register the front-end assets.
	 */
	public function registerAssets(): void {
		$url = plugins_url( '', $this->plugin->file );
		wp_register_style( self::HANDLE, $url . '/assets/subscriptions/subscriptions.css', array( Store::HANDLE ), INVOICENINJA_VERSION );
		wp_register_script(
			self::HANDLE,
			$url . '/assets/subscriptions/subscriptions.js',
			array(),
			INVOICENINJA_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Load the assets.
	 */
	private function enqueue(): void {
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );
	}

	/**
	 * Our subscribe endpoint for a subscription.
	 *
	 * @param string $id Subscription id.
	 */
	public static function subscribeUrl( string $id ): string {
		return add_query_arg(
			array(
				'invoiceninja' => 'subscribe',
				's'            => rawurlencode( $id ),
			),
			home_url( '/' )
		);
	}

	/**
	 * "a,b" to a list of ids.
	 *
	 * @param mixed $value Attribute.
	 * @return list<string>
	 */
	public static function ids( mixed $value ): array {
		$list = is_array( $value ) ? $value : explode( ',', is_scalar( $value ) ? (string) $value : '' );
		return array_values( array_unique( array_filter( array_map( array( Events::class, 'cleanId' ), $list ) ) ) );
	}

	/**
	 * "a:x,b:y" (monthly:yearly) to a map.
	 *
	 * @param mixed $value Attribute.
	 * @return array<string, string>
	 */
	public static function pairs( mixed $value ): array {
		$out = array();
		foreach ( explode( ',', is_scalar( $value ) ? (string) $value : '' ) as $pair ) {
			$parts = explode( ':', $pair, 2 );
			if ( 2 === count( $parts ) ) {
				$from = Events::cleanId( $parts[0] );
				$to   = Events::cleanId( $parts[1] );
				if ( '' !== $from && '' !== $to && $from !== $to ) {
					$out[ $from ] = $to;
				}
			}
		}
		return $out;
	}

	/**
	 * The merchant's per-plan text from the planDetails attribute: {id: {name, description,
	 * perks, button, link}}, perks one per line (see perk()). The button's own text, and a link
	 * that takes the place of subscribing (such as a free plan's own sign-up page). Everything is
	 * optional and nothing has a default.
	 *
	 * @param mixed $value Attribute.
	 * @return array<string, array{name: string, description: string, perks: list<string>, button: string, link: string}>
	 */
	public static function details( mixed $value ): array {
		$out = array();
		foreach ( is_array( $value ) ? $value : array() as $id => $row ) {
			if ( '' === Events::cleanId( (string) $id ) || Events::cleanId( (string) $id ) !== (string) $id || ! is_array( $row ) ) {
				continue;
			}
			$text  = static fn( string $key ): string => is_scalar( $row[ $key ] ?? null ) ? (string) $row[ $key ] : '';
			$perks = array();
			foreach ( preg_split( '/\R/u', $text( 'perks' ) ) ?: array() as $line ) {
				$line = mb_substr( trim( sanitize_text_field( (string) $line ) ), 0, 200 );
				if ( '' !== $line ) {
					$perks[] = $line;
				}
			}
			$out[ (string) $id ] = array(
				'name'        => mb_substr( trim( sanitize_text_field( $text( 'name' ) ) ), 0, 100 ),
				'description' => mb_substr( trim( sanitize_textarea_field( $text( 'description' ) ) ), 0, 500 ),
				'perks'       => array_slice( $perks, 0, self::MAX_PERKS ),
				'button'      => mb_substr( trim( sanitize_text_field( $text( 'button' ) ) ), 0, 60 ),
				'link'        => '' !== trim( $text( 'link' ) ) ? esc_url_raw( trim( $text( 'link' ) ), array( 'http', 'https' ) ) : '',
			);
		}
		return $out;
	}

	/**
	 * One line of a plan's "What's included": "# Name" starts a section (a # and a space, so
	 * "#1 rated support" stays a perk), and "Perk | note" adds a smaller line under the perk.
	 *
	 * @param string $line Line.
	 * @return array{0: bool, 1: string, 2: string, 3: string} Whether it's a section heading, its text, its note, and its key (the same perk on two plans shares a row).
	 */
	public static function perk( string $line ): array {
		if ( 1 === preg_match( '/^#+\s/u', $line ) ) {
			$text = trim( ltrim( $line, '#' ) );
			return array( true, $text, '', 'h' . mb_strtolower( $text ) );
		}
		$parts = array_map( 'trim', explode( '|', $line, 2 ) );
		return array( false, $parts[0], $parts[1] ?? '', 'p' . mb_strtolower( $parts[0] ) );
	}

	/**
	 * What a monthly / yearly pair saves: 12 × the monthly price − the yearly price, from the
	 * synced prices. Null unless one is monthly and the other yearly, both in the same currency,
	 * and the yearly one is cheaper.
	 *
	 * @param array<string, mixed> $a One plan of the pair.
	 * @param array<string, mixed> $b The other.
	 * @return array{yearly_id: string, amount: float, months: int, percent: float}|null Months is 0 unless the saving is a whole number of monthly payments.
	 */
	public static function savings( array $a, array $b ): ?array {
		$by = array(
			(int) ( $a['frequency_id'] ?? 0 ) => $a,
			(int) ( $b['frequency_id'] ?? 0 ) => $b,
		);
		if ( ! isset( $by[5], $by[10] ) || (string) ( $a['currency_id'] ?? '' ) !== (string) ( $b['currency_id'] ?? '' ) ) {
			return null;
		}
		$monthly = (float) $by[5]['price'];
		$amount  = round( 12 * $monthly - (float) $by[10]['price'], 2 );
		if ( $monthly <= 0 || $amount < 0.01 ) {
			return null;
		}
		$months = $amount / $monthly;
		return array(
			'yearly_id' => (string) $by[10]['id'],
			'amount'    => $amount,
			'months'    => abs( $months - round( $months ) ) < 0.0001 ? (int) round( $months ) : 0,
			'percent'   => $amount / ( 12 * $monthly ) * 100,
		);
	}

	/**
	 * The saving of each paired plan, by position, for the toggle hint and the cards. A pair
	 * where both plans are free is left out: it has nothing to save, so it mustn't turn
	 * "1 month free" into a percentage. Savings are shown in the company's currency, so only
	 * plans priced in it get one.
	 *
	 * @param list<array{0: array<string, mixed>, 1: array<string, mixed>|null}> $plans   Each plan with its pair.
	 * @param string                                                             $company The company's currency id.
	 * @return array<int, array{yearly_id: string, amount: float, months: int, percent: float}|null>
	 */
	public static function pairSavings( array $plans, string $company ): array {
		$saved = array();
		foreach ( $plans as $i => [ $base, $alt ] ) {
			if ( null === $alt || ( (float) ( $base['price'] ?? 0 ) <= 0 && (float) ( $alt['price'] ?? 0 ) <= 0 ) ) {
				continue;
			}
			$cur         = (string) ( $base['currency_id'] ?? '' );
			$saved[ $i ] = '' === $cur || '' === $company || $cur === $company ? self::savings( $base, $alt ) : null;
		}
		return $saved;
	}

	/**
	 * The plans whose periods label the toggle: the first plan that has a pair, so an unpaired
	 * plan (often a free one) at the start of the table doesn't name both buttons.
	 *
	 * @param list<array{0: array<string, mixed>, 1: array<string, mixed>|null}> $plans Each plan with its pair.
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>}|null
	 */
	public static function togglePair( array $plans ): ?array {
		foreach ( $plans as [ $base, $alt ] ) {
			if ( null !== $alt ) {
				return array( $base, $alt );
			}
		}
		return null;
	}

	/**
	 * The hint on the Yearly toggle: "N months free" when every pair saves the same whole number
	 * of monthly payments, otherwise "save up to N%" (rounded down, so never more than the
	 * best saving), and '' when nothing is saved.
	 *
	 * @param list<array{yearly_id: string, amount: float, months: int, percent: float}|null> $savings One per paired plan.
	 */
	public static function toggleHint( array $savings ): string {
		$found = array_filter( $savings );
		if ( ! $found ) {
			return '';
		}
		$months = array_unique( array_column( $found, 'months' ) );
		$first  = (int) reset( $months );
		if ( count( $found ) === count( $savings ) && 1 === count( $months ) && $first > 0 ) {
			/* translators: %d: number of months */
			return sprintf( _n( '%d month free', '%d months free', $first, 'invoiceninja' ), $first );
		}
		$percent = (int) floor( max( array_column( $found, 'percent' ) ) );
		/* translators: %d: percentage */
		return $percent >= 1 ? sprintf( __( 'save up to %d%%', 'invoiceninja' ), $percent ) : '';
	}

	/**
	 * Pricing Table.
	 *
	 * @param array<string, mixed> $a ids ("a,b"), yearly ("a:x" pairs), highlight, buttonLabel, showTrial, showSavingsHint, planDetails, perksLayout ("cards", "table" for a comparison table under the cards, or "plans" for one table with the plans across the top).
	 */
	public function pricingTable( array $a ): string {
		$ids   = self::ids( $a['ids'] ?? '' );
		$pairs = self::pairs( $a['yearly'] ?? '' );
		$state = $this->placeholder();
		if ( null !== $state ) {
			return $state;
		}
		$admin = current_user_can( 'edit_posts' );
		if ( ! $ids ) {
			return $admin ? $this->adminNote( __( 'Choose the plans to show in the block settings.', 'invoiceninja' ) ) : '';
		}
		$known = $this->sync->shown();
		$plans = array();
		foreach ( $ids as $id ) {
			if ( isset( $known[ $id ] ) ) {
				$alt     = $pairs[ $id ] ?? '';
				$plans[] = array( $known[ $id ], '' !== $alt && isset( $known[ $alt ] ) ? $known[ $alt ] : null );
			}
		}
		if ( ! $plans ) {
			if ( ! $this->sync->cache()['at'] ) {
				$this->plugin->queue->push( SubscriptionSync::HOOK, array(), 0, true );
			}
			return $admin
				? $this->adminNote( __( "These plans are hidden from this site, aren't in Invoice Ninja, or haven't synced yet. Check Settings → Subscriptions.", 'invoiceninja' ) )
				: '<div class="invoiceninja-pricing invoiceninja-empty"><p>' . esc_html__( 'Plans are not available right now. Please check back soon.', 'invoiceninja' ) . '</p></div>';
		}
		$this->enqueue();
		$toggle  = self::togglePair( $plans );
		$label   = sanitize_text_field( (string) ( $a['buttonLabel'] ?? '' ) );
		$trial   = (bool) ( $a['showTrial'] ?? true );
		$hl      = Events::cleanId( $a['highlight'] ?? '' );
		$details = self::details( $a['planDetails'] ?? array() );
		$saved   = self::pairSavings( $plans, (string) ( $this->plugin->state->get()['company']['currency_id'] ?? '' ) );
		$layout  = (string) ( $a['perksLayout'] ?? 'cards' );
		$compare = 'table' === $layout;
		$as_grid = 'plans' === $layout;
		$html    = '';
		if ( null !== $toggle ) {
			[ $first, $alt ] = $toggle;
			$hint            = (bool) ( $a['showSavingsHint'] ?? true ) ? self::toggleHint( array_values( $saved ) ) : '';

			$html .= '<div class="invoiceninja-pricing__toggle" role="group" aria-label="' . esc_attr__( 'Billing period', 'invoiceninja' ) . '" hidden data-invoiceninja-toggle>';
			foreach ( array(
				'base' => (int) $first['frequency_id'],
				'alt'  => (int) $alt['frequency_id'],
			) as $period => $frequency ) {
				$text  = Frequency::period( $frequency );
				$html .= '<button type="button" class="invoiceninja-pricing__period" aria-pressed="' . ( 'base' === $period ? 'true' : 'false' ) . '" data-period="' . $period . '">' . esc_html( $text )
					. ( 10 === $frequency && '' !== $hint ? '<span class="invoiceninja-pricing__hint"> · ' . esc_html( $hint ) . '</span>' : '' ) . '</button>';
			}
			$html .= '</div>';
		}
		$items   = '';
		$columns = array();
		foreach ( $plans as $i => [ $base, $alt ] ) {
			$featured = '' !== $hl && ( $hl === $base['id'] || ( null !== $alt && $hl === $alt['id'] ) );
			$own      = $details[ (string) $base['id'] ] ?? null;
			// A paired plan's other period shares the card's text unless it has its own.
			$other     = null !== $alt ? self::merge( $details[ (string) $alt['id'] ] ?? null, $own ) : null;
			$saving    = $saved[ $i ] ?? null;
			$saves     = static fn( array $sub ): float => null !== $saving && $saving['yearly_id'] === (string) $sub['id'] ? $saving['amount'] : 0.0;
			$period    = fn( array $sub, ?array $text ): array => array(
				self::shownName( $sub, $text ),
				$text['perks'] ?? array(),
				$as_grid ? $this->columnHead( $sub, $trial, $featured, $text, $saves( $sub ) ) : '',
				$as_grid ? $this->action( $sub, $label, self::shownName( $sub, $text ), $text ) : '',
			);
			$columns[] = array(
				'featured' => $featured,
				'base'     => $period( $base, $own ),
				'alt'      => null !== $alt ? $period( $alt, $other ) : null,
			);
			if ( $as_grid ) {
				continue;
			}
			$items .= '<li class="invoiceninja-plan' . ( $featured ? ' is-featured' : '' ) . '">'
				. '<div class="invoiceninja-plan__body" data-period="base">' . $this->plan( $base, $label, $trial, $featured, $compare ? self::withoutPerks( $own ) : $own, $saves( $base ) ) . '</div>'
				. ( null !== $alt ? '<div class="invoiceninja-plan__body" data-period="alt" hidden>' . $this->plan( $alt, $label, $trial, $featured, $compare ? self::withoutPerks( $other ) : $other, $saves( $alt ) ) . '</div>' : '' )
				. '</li>';
		}
		$count = count( $plans );
		if ( $as_grid ) {
			return '<div class="invoiceninja-pricing is-table" data-invoiceninja-pricing>' . $html . self::comparison( $columns, true ) . '</div>';
		}
		return '<div class="invoiceninja-pricing' . ( 1 === $count ? ' is-single' : '' ) . '" data-invoiceninja-pricing>' . $html
			. '<ul class="invoiceninja-pricing__plans" role="list" aria-label="' . esc_attr__( 'Plans', 'invoiceninja' ) . '" style="--invoiceninja-columns:' . (int) min( 4, $count ) . '">' . $items . '</ul>'
			. ( $compare ? self::comparison( $columns ) : '' ) . '</div>';
	}

	/**
	 * The name a card shows: the merchant's, else Invoice Ninja's.
	 *
	 * @param array<string, mixed>                                              $sub     Subscription.
	 * @param array{name: string, description: string, perks: list<string>, button: string, link: string}|null $details The merchant's text.
	 */
	private static function shownName( array $sub, ?array $details ): string {
		return null !== $details && '' !== $details['name'] ? $details['name'] : (string) $sub['name'];
	}

	/**
	 * A plan's text without its perks, for cards whose perks are in the comparison table.
	 *
	 * @param array{name: string, description: string, perks: list<string>, button: string, link: string}|null $details The merchant's text.
	 * @return array{name: string, description: string, perks: list<string>, button: string, link: string}|null
	 */
	private static function withoutPerks( ?array $details ): ?array {
		return null === $details ? null : array( 'perks' => array() ) + $details;
	}

	/**
	 * The comparison table: every perk once, down the side, in the order the plans list them,
	 * with a check or a cross for each plan. Perks written the same way on several plans share a
	 * row, and "# Name" lines start a section. Where a paired plan's other period has a
	 * different name or perks, its cells carry both, and the toggle shows the right one.
	 *
	 * With $plans it is the whole Pricing Table: each column is headed by its plan (name, price,
	 * description), and the last row has the Subscribe buttons.
	 *
	 * @param list<array{featured: bool, base: array<int, mixed>, alt: array<int, mixed>|null}> $columns One per plan, each period as [name, perks], plus [2] its head and [3] its button with $plans.
	 * @param bool                                                                            $plans   The plans themselves are the table.
	 */
	public static function comparison( array $columns, bool $plans = false ): string {
		// Each perk goes in the section it was first listed under, so a perk only a bigger plan
		// has still lands in its own section, not after the sections a smaller plan listed.
		// Keys have a prefix, so a perk like "100" doesn't become an integer key.
		$sections = array( '' => array( '', array() ) );
		$found    = array();
		foreach ( $columns as $column ) {
			foreach ( array_filter( array( $column['base'][1], null !== $column['alt'] ? $column['alt'][1] : null ), 'is_array' ) as $lines ) {
				$section = '';
				foreach ( $lines as $line ) {
					[ $heading, $text, $note, $key ] = self::perk( (string) $line );
					if ( '' === $text ) {
						continue;
					}
					if ( $heading ) {
						$section            = $key;
						$sections[ $key ] ??= array( $text, array() );
						continue;
					}
					$found[ $key ]              ??= $section;
					$at                           = $found[ $key ];
					$sections[ $at ][1][ $key ] ??= array( $text, $note );
					if ( '' === $sections[ $at ][1][ $key ][1] ) {
						$sections[ $at ][1][ $key ][1] = $note;
					}
				}
			}
		}
		$rows = array();
		foreach ( $sections as $section => [ $name, $perks ] ) {
			if ( $perks ) {
				$rows += ( '' !== $section ? array( $section => array( true, $name, '' ) ) : array() )
					+ array_map( static fn( array $perk ): array => array( false, $perk[0], $perk[1] ), $perks );
			}
		}
		if ( ! $rows && ! $plans ) {
			return '';
		}
		// The same text in both periods is said once; otherwise each period has its own, toggled.
		$tag   = $plans ? 'div' : 'span';
		$both  = static function ( array $column, callable $render ) use ( $tag ): string {
			$base = $render( $column['base'] );
			$alt  = null !== $column['alt'] ? $render( $column['alt'] ) : $base;
			return $alt === $base ? $base : '<' . $tag . ' data-period="base">' . $base . '</' . $tag . '><' . $tag . ' data-period="alt" hidden>' . $alt . '</' . $tag . '>';
		};
		$check = '<svg class="invoiceninja-compare__mark" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg><span class="invoiceninja-sr">' . esc_html__( 'Included', 'invoiceninja' ) . '</span>';
		$cross = '<svg class="invoiceninja-compare__mark is-no" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M7 7l10 10M17 7L7 17"/></svg><span class="invoiceninja-sr">' . esc_html__( 'Not included', 'invoiceninja' ) . '</span>';
		$class = static fn( array $column ): string => $column['featured'] ? ' class="is-featured"' : '';
		$keys  = static fn( array $period ): array => array_map( static fn( $line ): string => self::perk( (string) $line )[3], $period[1] );

		$head = '<tr><td></td>';
		foreach ( $columns as $column ) {
			// In the plans table the head holds the whole plan; screen readers say only its name with each cell.
			$head .= '<th scope="col"' . $class( $column ) . ( $plans ? ' abbr="' . esc_attr( (string) $column['base'][0] ) . '"' : '' ) . '>' . $both( $column, static fn( array $period ): string => $plans ? (string) ( $period[2] ?? '' ) : esc_html( $period[0] ) ) . '</th>';
		}
		$body = '';
		foreach ( $rows as $key => [ $heading, $text, $note ] ) {
			if ( $heading ) {
				// Each section is its own row group, headed by its name.
				$body .= ( '' !== $body ? '</tbody><tbody>' : '' ) . '<tr class="invoiceninja-compare__section"><th scope="rowgroup" colspan="' . ( count( $columns ) + 1 ) . '">' . esc_html( $text ) . '</th></tr>';
				continue;
			}
			$body .= '<tr><th scope="row">' . esc_html( $text ) . ( '' !== $note ? '<span class="invoiceninja-compare__note">' . esc_html( $note ) . '</span>' : '' ) . '</th>';
			foreach ( $columns as $column ) {
				$has   = static fn( array $period ): string => in_array( (string) $key, $keys( $period ), true ) ? $check : $cross;
				$body .= '<td' . $class( $column ) . '>' . $both( $column, $has ) . '</td>';
			}
			$body .= '</tr>';
		}
		$foot = '';
		if ( $plans ) {
			$foot = '<tfoot><tr><td></td>';
			foreach ( $columns as $column ) {
				$foot .= '<td' . $class( $column ) . '>' . $both( $column, static fn( array $period ): string => (string) ( $period[3] ?? '' ) ) . '</td>';
			}
			$foot .= '</tr></tfoot>';
		}
		return '<div class="invoiceninja-pricing__compare' . ( $plans ? ' is-plans' : '' ) . '" role="region" tabindex="0" aria-label="' . esc_attr( $plans ? __( 'Plans', 'invoiceninja' ) : __( 'Compare plans', 'invoiceninja' ) ) . '"><table>'
			. '<caption class="invoiceninja-sr">' . esc_html( $plans ? __( 'Plans and what each one includes', 'invoiceninja' ) : __( 'What each plan includes', 'invoiceninja' ) ) . '</caption>'
			. '<thead>' . $head . '</tr></thead><tbody>' . $body . '</tbody>' . $foot . '</table></div>';
	}

	/**
	 * A plan's price for the Pricing Table and Subscribe Button: "Free" for a free plan, and a
	 * whole amount without decimals.
	 *
	 * @param array<string, mixed> $sub Subscription.
	 */
	private function shownPrice( array $sub ): string {
		return (float) $sub['price'] <= 0 ? __( 'Free', 'invoiceninja' ) : $this->plugin->statics->price( (float) $sub['price'] );
	}

	/**
	 * A plan's own text, falling back field by field to its pair's.
	 *
	 * @param array{name: string, description: string, perks: list<string>, button: string, link: string}|null $own      Its own.
	 * @param array{name: string, description: string, perks: list<string>, button: string, link: string}|null $fallback The pair's.
	 * @return array{name: string, description: string, perks: list<string>, button: string, link: string}|null
	 */
	private static function merge( ?array $own, ?array $fallback ): ?array {
		if ( null === $own || null === $fallback ) {
			return $own ?? $fallback;
		}
		return array(
			'name'        => '' !== $own['name'] ? $own['name'] : $fallback['name'],
			'description' => '' !== $own['description'] ? $own['description'] : $fallback['description'],
			'perks'       => $own['perks'] ? $own['perks'] : $fallback['perks'],
			'button'      => '' !== $own['button'] ? $own['button'] : $fallback['button'],
			'link'        => '' !== $own['link'] ? $own['link'] : $fallback['link'],
		);
	}

	/**
	 * One plan's card content: five parts in the same order on every card (name, description,
	 * price, perks, button), empty ones included, so the cards line up row by row.
	 *
	 * @param array<string, mixed>                                              $sub      Subscription.
	 * @param string                                                            $label    Button label.
	 * @param bool                                                              $trial    Show the trial.
	 * @param bool                                                              $featured Highlighted.
	 * @param array{name: string, description: string, perks: list<string>, button: string, link: string}|null $details The merchant's text.
	 * @param float                                                             $saving   What this (yearly) plan saves a year, 0 for none.
	 */
	private function plan( array $sub, string $label, bool $trial, bool $featured, ?array $details = null, float $saving = 0.0 ): string {
		$name = self::shownName( $sub, $details );
		$html = '<div class="invoiceninja-plan__head"><h3 class="invoiceninja-plan__name">' . esc_html( $name ) . '</h3>'
			// Said in words, after the name, so it isn't only the heavier border.
			. ( $featured ? '<p class="invoiceninja-plan__badge">' . esc_html__( 'Most popular', 'invoiceninja' ) . '</p>' : '' ) . '</div>';
		$html .= null !== $details && '' !== $details['description']
			? '<p class="invoiceninja-plan__description">' . nl2br( esc_html( $details['description'] ) ) . '</p>'
			: '<div class="invoiceninja-plan__description"></div>';
		$html .= $this->pricing( $sub, $trial, $saving );
		$check = '<svg class="invoiceninja-plan__check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>';
		$items = '';
		foreach ( null !== $details ? $details['perks'] : array() as $line ) {
			[ $heading, $text, $note ] = self::perk( $line );
			if ( '' === $text ) {
				continue;
			}
			$items .= $heading
				? '<li class="invoiceninja-plan__section">' . esc_html( $text ) . '</li>'
				: '<li>' . $check . '<span>' . esc_html( $text ) . ( '' !== $note ? '<span class="invoiceninja-plan__note">' . esc_html( $note ) . '</span>' : '' ) . '</span></li>';
		}
		$html .= '' !== $items ? '<ul class="invoiceninja-plan__perks" role="list">' . $items . '</ul>' : '<div class="invoiceninja-plan__perks"></div>';
		return $html . '<p class="invoiceninja-plan__action">' . $this->action( $sub, $label, $name, $details ) . '</p>';
	}

	/**
	 * A plan's price, with its saving and free trial.
	 *
	 * @param array<string, mixed> $sub    Subscription.
	 * @param bool                 $trial  Show the trial.
	 * @param float                $saving What this (yearly) plan saves a year, 0 for none.
	 */
	private function pricing( array $sub, bool $trial, float $saving ): string {
		// "Free / month" reads oddly, so a free plan has no period.
		$per  = $sub['recurring'] && (float) $sub['price'] > 0 ? Frequency::per( (int) $sub['frequency_id'] ) : '';
		$html = '<div class="invoiceninja-plan__pricing"><p class="invoiceninja-plan__price"><span class="invoiceninja-price">' . esc_html( $this->shownPrice( $sub ) ) . '</span>'
			. ( '' !== $per ? ' <span class="invoiceninja-plan__per">' . esc_html( $per ) . '</span>' : '' ) . '</p>';
		if ( $saving > 0 ) {
			/* translators: %s: amount of money */
			$html .= '<p class="invoiceninja-plan__saving">' . esc_html( sprintf( __( 'Save %s a year', 'invoiceninja' ), $this->plugin->statics->price( $saving ) ) ) . '</p>';
		}
		if ( $trial && $sub['trial_enabled'] && (int) $sub['trial_days'] > 0 ) {
			/* translators: %d: number of days */
			$html .= '<p class="invoiceninja-plan__trial">' . esc_html( sprintf( _n( '%d-day free trial', '%d-day free trial', (int) $sub['trial_days'], 'invoiceninja' ), (int) $sub['trial_days'] ) ) . '</p>';
		}
		return $html . '</div>';
	}

	/**
	 * A plan's Subscribe button, or the plan's own button and link.
	 *
	 * @param array<string, mixed>                                                                          $sub     Subscription.
	 * @param string                                                                                        $label   Button label, or '' for the default.
	 * @param string                                                                                        $name    The plan's shown name, for screen readers.
	 * @param array{name: string, description: string, perks: list<string>, button: string, link: string}|null $details The merchant's text.
	 */
	private function action( array $sub, string $label, string $name, ?array $details = null ): string {
		$label = null !== $details && '' !== $details['button'] ? $details['button'] : $label;
		$text  = '' !== $label ? $label : ( $sub['trial_enabled'] && (int) $sub['trial_days'] > 0 ? __( 'Start free trial', 'invoiceninja' ) : __( 'Subscribe', 'invoiceninja' ) );
		$href  = null !== $details && '' !== $details['link'] ? $details['link'] : self::subscribeUrl( (string) $sub['id'] );
		return '<a class="wp-element-button invoiceninja-subscribe" rel="nofollow" href="' . esc_url( $href ) . '">' . esc_html( $text )
			/* translators: %s: plan name */
			. '<span class="invoiceninja-sr"> ' . esc_html( sprintf( __( '(%s)', 'invoiceninja' ), $name ) ) . '</span></a>';
	}

	/**
	 * A plan at the head of its column, when the plans themselves are the table.
	 *
	 * @param array<string, mixed>                                              $sub      Subscription.
	 * @param bool                                                              $trial    Show the trial.
	 * @param bool                                                              $featured Highlighted.
	 * @param array{name: string, description: string, perks: list<string>, button: string, link: string}|null $details The merchant's text.
	 * @param float                                                             $saving   What this (yearly) plan saves a year, 0 for none.
	 */
	private function columnHead( array $sub, bool $trial, bool $featured, ?array $details, float $saving ): string {
		return '<span class="invoiceninja-plan__name">' . esc_html( self::shownName( $sub, $details ) ) . '</span>'
			. ( $featured ? '<span class="invoiceninja-plan__badge">' . esc_html__( 'Most popular', 'invoiceninja' ) . '</span>' : '' )
			. $this->pricing( $sub, $trial, $saving )
			. ( null !== $details && '' !== $details['description'] ? '<p class="invoiceninja-plan__description">' . nl2br( esc_html( $details['description'] ) ) . '</p>' : '' );
	}

	/**
	 * Subscribe Button.
	 *
	 * @param array<string, mixed> $a subscriptionId, label, showPrice.
	 */
	public function subscribeButton( array $a ): string {
		$id    = Events::cleanId( $a['subscriptionId'] ?? ( $a['id'] ?? '' ) );
		$state = $this->placeholder();
		if ( null !== $state ) {
			return $state;
		}
		$sub = '' !== $id ? $this->sync->findShown( $id ) : null;
		if ( null === $sub ) {
			if ( ! current_user_can( 'edit_posts' ) ) {
				return '';
			}
			return $this->adminNote( '' !== $id && null !== $this->sync->find( $id ) ? __( 'This subscription is hidden from this site. Show it in Settings → Subscriptions.', 'invoiceninja' ) : __( 'Choose a subscription in the block settings.', 'invoiceninja' ) );
		}
		$this->enqueue();
		$label = sanitize_text_field( (string) ( $a['label'] ?? '' ) );
		$price = '';
		if ( ! empty( $a['showPrice'] ) ) {
			$per   = $sub['recurring'] && (float) $sub['price'] > 0 ? Frequency::per( (int) $sub['frequency_id'] ) : '';
			$price = '<span class="invoiceninja-subscribe-block__price"><span class="invoiceninja-price">' . esc_html( $this->shownPrice( $sub ) ) . '</span>' . ( '' !== $per ? ' ' . esc_html( $per ) : '' ) . '</span> ';
		}
		// Like the Pricing Table: a plan with a free trial says so on its button.
		$trial = $sub['trial_enabled'] && (int) $sub['trial_days'] > 0;
		return '<div class="invoiceninja-subscribe-block">' . $price . '<a class="wp-element-button invoiceninja-subscribe" rel="nofollow" href="' . esc_url( self::subscribeUrl( $id ) ) . '">'
			. esc_html( '' !== $label ? $label : ( $trial ? __( 'Start free trial', 'invoiceninja' ) : __( 'Subscribe', 'invoiceninja' ) ) ) . '</a></div>';
	}

	/**
	 * Admin-only placeholder while not connected.
	 */
	private function placeholder(): ?string {
		if ( 'none' !== $this->plugin->credentials->source() ) {
			return null;
		}
		if ( ! current_user_can( \InvoiceNinja\Core\Capabilities::MANAGE ) ) {
			return '';
		}
		return $this->adminNote( __( 'Connect Invoice Ninja to show your subscriptions here.', 'invoiceninja' ) );
	}

	/**
	 * A note only editors see.
	 *
	 * @param string $text Text.
	 */
	private function adminNote( string $text ): string {
		wp_enqueue_style( Store::HANDLE );
		return '<div class="invoiceninja-notice invoiceninja-notice--admin"><strong>' . esc_html__( 'Only you can see this.', 'invoiceninja' ) . '</strong> ' . esc_html( $text ) . '</div>';
	}
}
