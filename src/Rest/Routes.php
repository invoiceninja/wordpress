<?php
/**
 * REST API under invoiceninja/v1.
 *
 * @package InvoiceNinja
 */

declare(strict_types=1);

namespace InvoiceNinja\Rest;

use InvoiceNinja\Api\BaseUrl;
use InvoiceNinja\Core\Capabilities;
use InvoiceNinja\Plugin;

/**
 * Every route needs a capability, except those in PUBLIC_ROUTES. The allowlist grows by
 * milestone and a test walks every registered route against it.
 */
final class Routes {

	public const NS = 'invoiceninja/v1';

	/**
	 * The spam trap's field name on checkout and Pay Invoice: hidden from people, and named
	 * so autofill and password managers leave it alone (they fill "website", "url", …).
	 */
	public const TRAP = 'in_leave_empty';

	public const PUBLIC_ROUTES = array(
		'/ping',
		'/cart',
		'/cart/items',
		'/checkout/start',
		'/checkout/confirm',
		'/checkout/forget',
		'/orders/(?P<number>[A-Za-z0-9-]+)',
		'/orders/(?P<number>[A-Za-z0-9-]+)/pdf',
		'/orders/find',
		'/orders/last',
		'/orders/last/change',
		// Added by modules: webhooks, subscriptions, forms and the portal.
		'/webhook',
		'/subscription-callback',
		'/subscriptions/return',
		'/quote-requests',
		'/quote-requests/start',
		'/quote-requests/me',
		'/pay-invoice',
		'/account',
		'/account/(?P<tab>invoices|quotes|payments|credits|subscriptions)',
		'/account/verify/start',
		'/account/verify/confirm',
	);

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( private Plugin $plugin ) {}

	/**
	 * Register routes.
	 */
	public function register(): void {
		$manage_site = static fn(): bool => current_user_can( 'manage_options' );
		$manage      = static fn(): bool => current_user_can( Capabilities::MANAGE );
		$view        = static fn(): bool => current_user_can( Capabilities::VIEW );

		$this->route( '/ping', 'GET', array( $this, 'ping' ), '__return_true' );

		// Our replies are for this site's own pages only: no JSONP, and no CORS headers for
		// other origins (core sends both by default), so no other page can read them.
		add_filter( 'rest_pre_dispatch', array( $this, 'refuseJsonp' ), 10, 3 );
		add_filter( 'rest_pre_serve_request', array( $this, 'noCrossOrigin' ), 20, 4 );

		$same_site = array( $this, 'sameSite' );
		$this->route( '/cart', 'GET', array( $this, 'getCart' ), '__return_true' );
		$this->route( '/cart/items', 'POST', array( $this, 'setCartItem' ), $same_site );
		$this->route( '/checkout/start', 'POST', array( $this, 'checkoutStart' ), $same_site );
		$this->route( '/checkout/confirm', 'POST', array( $this, 'checkoutConfirm' ), $same_site );
		$this->route( '/checkout/forget', 'POST', array( $this, 'checkoutForget' ), $same_site );
		$this->route( '/orders/find', 'POST', array( $this, 'findOrder' ), $same_site );
		$this->route( '/orders/last', 'GET', array( $this, 'lastOrder' ), '__return_true' );
		$this->route( '/orders/last/change', 'POST', array( $this, 'changeLastOrder' ), $same_site );
		$this->route( '/orders/(?P<number>[A-Za-z0-9-]+)', 'GET', array( $this, 'orderStatus' ), '__return_true' );
		$this->route( '/orders/(?P<number>[A-Za-z0-9-]+)/pdf', 'GET', array( $this, 'orderPdf' ), '__return_true' );

		$this->route( '/connection', 'GET', array( $this, 'getConnection' ), $view );
		$this->route( '/connection', 'POST', array( $this, 'saveConnection' ), $manage_site );
		$this->route( '/connection', 'DELETE', array( $this, 'deleteConnection' ), $manage_site );
		$this->route( '/connection/test', 'POST', array( $this, 'testConnection' ), $manage_site );
		$this->route( '/connection/refresh', 'POST', array( $this, 'refreshConnection' ), $manage );

		$this->route( '/environment', 'POST', array( $this, 'environment' ), $manage_site );

		$this->route( '/settings', 'GET', array( $this, 'getSettings' ), $manage );
		$this->route( '/settings', 'POST', array( $this, 'saveSettings' ), $manage );

		$this->route( '/diagnostics', 'GET', array( $this, 'diagnostics' ), $view );
		$this->route( '/diagnostics/repair', 'POST', array( $this, 'repair' ), $manage );

		$this->route( '/logs', 'GET', array( $this, 'logs' ), $view );
		$this->route( '/logs', 'DELETE', array( $this, 'clearLogs' ), $manage );

		$this->route( '/admin/orders', 'GET', array( $this, 'adminOrders' ), $view );
		$this->route( '/admin/products', 'GET', array( $this, 'adminProducts' ), static fn() => current_user_can( 'edit_posts' ) );
		$this->route( '/admin/categories', 'GET', static fn() => new \WP_REST_Response( \InvoiceNinja\Catalog\Categories::forEditor() ), static fn() => current_user_can( 'edit_posts' ) );
		$this->route( '/pages', 'POST', array( $this, 'createPages' ), $manage );
		$this->route( '/store/display', 'POST', array( $this, 'switchDisplay' ), $manage );
		$this->route( '/admin/orders/(?P<id>\\d+)/(?P<action>resend|retry|cancel)', 'POST', array( $this, 'adminOrderAction' ), $manage );
		$this->route( '/admin/orders/bulk', 'POST', array( $this, 'adminOrdersBulk' ), $manage );

		$this->route( '/sync/products', 'GET', array( $this, 'syncStatus' ), $view );
		$this->route( '/sync/products', 'POST', array( $this, 'syncProducts' ), $manage );

		$this->route( '/mail/test', 'POST', array( $this, 'mailTest' ), $manage );
		$this->route( '/mail/confirm', 'POST', array( $this, 'mailConfirm' ), $manage );

		/**
		 * Modules add their routes here with Routes::add().
		 *
		 * @since 2.0.0
		 * @param Routes $routes Routes.
		 */
		do_action( 'invoiceninja_rest_routes', $this );
	}

	/**
	 * Add a module's route.
	 *
	 * @param string   $path     Path under invoiceninja/v1.
	 * @param string   $method   Method(s).
	 * @param callable $callback Handler.
	 * @param string   $access   view, manage, manage_site, logged_in, same_site (public writes from this site's pages) or public (reads, and server-to-server calls that check their own signature).
	 *                           The last three need the path in PUBLIC_ROUTES.
	 *
	 * An unknown access level, or an open one on a path not in the allowlist, is skipped (and
	 * logged) rather than thrown: this runs on rest_api_init, so an add-on's mistake must not
	 * break every REST request.
	 */
	public function add( string $path, string $method, callable $callback, string $access ): void {
		if ( in_array( $access, array( 'logged_in', 'same_site', 'public' ), true ) && ! in_array( $path, self::PUBLIC_ROUTES, true ) ) {
			$this->refuse( $path, 'Route ' . $path . ' was not added: only the routes in Routes::PUBLIC_ROUTES can be ' . $access . '. Use view, manage or manage_site, or register it yourself with register_rest_route().' );
			return;
		}
		$permissions = array(
			'view'        => static fn(): bool => current_user_can( Capabilities::VIEW ),
			'manage'      => static fn(): bool => current_user_can( Capabilities::MANAGE ),
			'manage_site' => static fn(): bool => current_user_can( 'manage_options' ),
			// Logged in by cookie without a REST nonce (pages stay cacheable), so the request must
			// also come from this site's own pages, like the public store writes. Reads may also
			// come with neither Origin nor Referer (a no-referrer policy).
			'logged_in'   => fn( \WP_REST_Request $request ): bool => \InvoiceNinja\Commerce\Checkout::userId() > 0 && $this->ownPage( $request ),
			'same_site'   => array( $this, 'sameSite' ),
			'public'      => '__return_true',
		);
		if ( ! isset( $permissions[ $access ] ) ) {
			$this->refuse( $path, 'Route ' . $path . ' was not added: unknown access "' . $access . '".' );
			return;
		}
		register_rest_route(
			self::NS,
			$path,
			array(
				'methods'             => $method,
				'callback'            => $callback,
				'permission_callback' => $permissions[ $access ],
			)
		);
	}

	/**
	 * Tell the developer (and the plugin's log) why an add-on's route was skipped.
	 *
	 * @param string $path    Path.
	 * @param string $message Message.
	 */
	private function refuse( string $path, string $message ): void {
		_doing_it_wrong( esc_html( self::class . '::add' ), esc_html( $message ), '2.0.1' );
		if ( isset( $this->plugin->logger ) ) {
			$this->plugin->logger->log( \InvoiceNinja\Core\LogLevel::Error, 'rest', $message, array( 'path' => $path ) );
		}
	}

	/**
	 * The client IP for rate limits (for modules).
	 */
	public static function clientIp(): string {
		return Plugin::clientIp();
	}

	/**
	 * An error reply (for modules).
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 */
	public static function fail( string $code, string $message, int $status ): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'code'    => $code,
				'message' => $message,
			),
			$status
		);
	}

	/**
	 * Register one route, refusing an open permission on anything not allowlisted.
	 *
	 * @param string   $path       Path.
	 * @param string   $method     Method.
	 * @param callable $callback   Handler.
	 * @param callable $permission Permission callback.
	 * @throws \LogicException When a non-public route has an open permission.
	 */
	private function route( string $path, string $method, callable $callback, callable $permission ): void {
		$public = '__return_true' === $permission || ( is_array( $permission ) && 'sameSite' === $permission[1] );
		if ( $public && ! in_array( $path, self::PUBLIC_ROUTES, true ) ) {
			throw new \LogicException( 'Route ' . esc_html( $path ) . ' is not in the public allowlist' );
		}
		register_rest_route(
			self::NS,
			$path,
			array(
				'methods'             => $method,
				'callback'            => $callback,
				'permission_callback' => $permission,
			)
		);
	}

	/**
	 * Whether a request is for this plugin's routes.
	 *
	 * @param mixed $request Request.
	 */
	private static function ours( $request ): bool {
		return $request instanceof \WP_REST_Request && 0 === strpos( ltrim( (string) $request->get_route(), '/' ), self::NS );
	}

	/**
	 * Refuse JSONP (?_jsonp=) on this plugin's routes: it would let any page read a reply.
	 *
	 * @param mixed            $result  Response so far.
	 * @param \WP_REST_Server  $server  Server.
	 * @param \WP_REST_Request $request Request.
	 * @return mixed
	 */
	public function refuseJsonp( $result, $server, $request ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks that the parameter is there.
		if ( null === $result && isset( $_GET['_jsonp'] ) && self::ours( $request ) ) {
			return new \WP_Error( 'invoiceninja_no_jsonp', __( 'JSONP is not available here.', 'invoiceninja' ), array( 'status' => 400 ) );
		}
		return $result;
	}

	/**
	 * Take back the CORS headers core sends for any Origin, unless the request comes from
	 * this site, so other origins can't read replies with the visitor's cookies.
	 *
	 * @param bool              $served  Whether the request was already served.
	 * @param mixed             $result  Result.
	 * @param \WP_REST_Request  $request Request.
	 * @param \WP_REST_Server   $server  Server.
	 */
	public function noCrossOrigin( $served, $result, $request, $server ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- the filter's signature.
		if ( self::ours( $request ) && '' !== (string) ( $request->get_header( 'origin' ) ?? '' ) && ! $this->sameSite( $request ) && ! headers_sent() ) {
			header_remove( 'Access-Control-Allow-Origin' );
			header_remove( 'Access-Control-Allow-Credentials' );
		}
		return (bool) $served;
	}

	/**
	 * Public writes must come from this site's own pages (Origin or Referer), which protects
	 * the cookie-based cart without nonces that page caches would break.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function sameSite( \WP_REST_Request $request ): bool {
		$source = (string) ( $request->get_header( 'origin' ) ?? '' );
		if ( '' === $source ) {
			$source = (string) ( $request->get_header( 'referer' ) ?? '' );
		}
		$origin = static function ( string $url ): string {
			$parts = wp_parse_url( $url );
			if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
				return '';
			}
			$scheme = strtolower( (string) ( $parts['scheme'] ?? 'http' ) );
			$port   = (int) ( $parts['port'] ?? ( 'https' === $scheme ? 443 : 80 ) );
			return strtolower( (string) $parts['host'] ) . ':' . $port;
		};
		$from   = $origin( $source );
		return '' !== $from && ( $origin( (string) home_url() ) === $from || $origin( (string) site_url() ) === $from );
	}

	/**
	 * A logged-in visitor's request from this site's own pages. A read (GET) may also come
	 * with neither Origin nor Referer: browsers leave both out of same-origin GETs under a
	 * no-referrer policy, and another site can't read the reply (no CORS header is sent for
	 * a request without an Origin). A foreign Origin or Referer is always refused, and
	 * writes always need one from this site.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function ownPage( \WP_REST_Request $request ): bool {
		if ( $this->sameSite( $request ) ) {
			return true;
		}
		return 'GET' === strtoupper( (string) $request->get_method() )
			&& '' === (string) ( $request->get_header( 'origin' ) ?? '' )
			&& '' === (string) ( $request->get_header( 'referer' ) ?? '' );
	}

	/**
	 * GET /cart. ?checkout=1 adds what the checkout form needs, since its page may be cached:
	 * the tax address fields, whether ordering is available now, and the account email that
	 * orders use when the store requires login.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function getCart( \WP_REST_Request $request ): \WP_REST_Response {
		nocache_headers();
		$cart    = $this->plugin->cart;
		$summary = $cart->summary( $cart->items( $cart->currentId() ) );
		if ( $request->get_param( 'checkout' ) ) {
			$summary['tax_address']      = $this->plugin->checkout->taxConfig(); // 'tax' is the cart's tax amount.
			$summary['delivery_address'] = $this->plugin->checkout->deliveryConfig();
			$summary['unavailable']      = null !== $this->plugin->checkout->unavailable()
				|| 'off' === $this->plugin->options->setting( 'store.mode' )
				|| ! \InvoiceNinja\Frontend\Store::enabled();
			// Only to this site's own pages: the cart reply is public.
			$account = $this->sameSite( $request ) ? $this->accountEmail() : '';
			if ( '' !== $account ) {
				$summary['account_email'] = $account;
			}
		}
		return new \WP_REST_Response( self::plainTitles( $summary ) );
	}

	/**
	 * The email orders use when the store requires login: the account's own, whatever was
	 * typed (Checkout replaces it). Empty otherwise.
	 */
	private function accountEmail(): string {
		if ( ! $this->plugin->options->setting( 'store.require_login' ) ) {
			return '';
		}
		$user = get_userdata( \InvoiceNinja\Commerce\Checkout::userId() );
		return $user ? (string) $user->user_email : '';
	}

	/**
	 * Product titles as plain text for the scripts, which show them with textContent: synced
	 * titles can be stored HTML-encoded ("Fish &amp; Chips").
	 *
	 * @param array<string, mixed> $data A cart summary, an order, or a reply holding one (cart).
	 * @return array<string, mixed>
	 */
	public static function plainTitles( array $data ): array {
		foreach ( array( 'lines', 'items' ) as $list ) {
			if ( ! isset( $data[ $list ] ) || ! is_array( $data[ $list ] ) ) {
				continue;
			}
			foreach ( $data[ $list ] as $i => $line ) {
				if ( is_array( $line ) && isset( $line['title'] ) && is_string( $line['title'] ) ) {
					$data[ $list ][ $i ]['title'] = html_entity_decode( $line['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				}
			}
		}
		if ( isset( $data['cart'] ) && is_array( $data['cart'] ) ) {
			$data['cart'] = self::plainTitles( $data['cart'] );
		}
		return $data;
	}

	/**
	 * POST /cart/items {product, quantity}.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function setCartItem( \WP_REST_Request $request ): \WP_REST_Response {
		$cart = $this->plugin->cart;
		$mode = (string) $this->plugin->options->setting( 'store.mode' );
		if ( 'off' === $mode ) {
			return $this->error( 'store_off', __( "Online ordering isn't available on this site.", 'invoiceninja' ), 403 );
		}
		try {
			$id = $cart->ensureId();
		} catch ( \RuntimeException $e ) {
			return $this->error( 'rate_limited', __( 'Too many requests. Please try again later.', 'invoiceninja' ), 429 );
		}
		// Buy Now: the cart only ever holds the product just chosen.
		$result = $cart->set( $id, (string) $request->get_param( 'product' ), (int) $request->get_param( 'quantity' ), 'buy_now' === $mode );
		return new \WP_REST_Response( self::plainTitles( $result + array( 'cart' => $cart->summary( $cart->items( $id ) ) ) ) );
	}

	/**
	 * POST /checkout/start.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function checkoutStart( \WP_REST_Request $request ): \WP_REST_Response {
		$result  = $this->plugin->checkout->start( $this->buyer( $request ), self::ip(), $this->form( $request ) );
		$account = $this->accountEmail();
		if ( $result['ok'] && '' !== $account ) {
			$result['email'] = $account; // Where the code went: the account's email, not what was typed.
		}
		return new \WP_REST_Response( self::plainTitles( $result ), $result['ok'] ? 200 : 422 );
	}

	/**
	 * POST /checkout/confirm.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function checkoutConfirm( \WP_REST_Request $request ): \WP_REST_Response {
		$result = $this->plugin->checkout->confirm( $this->buyer( $request ), (string) $request->get_param( 'code' ), (bool) $request->get_param( 'remember' ), self::ip(), $this->form( $request ) );
		return new \WP_REST_Response( self::plainTitles( $result ), $result['ok'] ? 200 : 422 );
	}

	/**
	 * POST /checkout/forget — "Not you?": this device stops skipping the email code.
	 */
	public function checkoutForget(): \WP_REST_Response {
		nocache_headers();
		$this->plugin->checkout->forgetDevice();
		return new \WP_REST_Response( array( 'ok' => true ) );
	}

	/**
	 * POST /orders/find {number, email} — always the same reply.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function findOrder( \WP_REST_Request $request ): \WP_REST_Response {
		$this->plugin->checkout->findOrder( sanitize_text_field( (string) $request->get_param( 'number' ) ), sanitize_email( (string) $request->get_param( 'email' ) ), self::ip() );
		return new \WP_REST_Response( array( 'ok' => true ) );
	}

	/**
	 * GET /orders/last — this browser's latest order (from its HttpOnly cookie).
	 */
	public function lastOrder(): \WP_REST_Response {
		nocache_headers();
		$order = $this->plugin->checkout->lastOrder();
		if ( null === $order ) {
			return new \WP_REST_Response( array( 'ok' => false ), 200 );
		}
		return new \WP_REST_Response( self::plainTitles( array( 'ok' => true ) + $this->plugin->checkout->publicView( $order, true ) ) );
	}

	/**
	 * POST /orders/last/change — cancel the unpaid latest order and restore its cart.
	 */
	public function changeLastOrder(): \WP_REST_Response {
		$result = $this->plugin->checkout->changeLastOrder();
		return new \WP_REST_Response( self::plainTitles( $result ), $result['ok'] ? 200 : 409 );
	}

	/**
	 * GET /admin/products — synced products for the block editor's product picker and product
	 * order (not those hidden from the site).
	 */
	public function adminProducts( \WP_REST_Request $request ): \WP_REST_Response {
		$args = array(
			'post_type'   => \InvoiceNinja\Catalog\ProductSync::POST_TYPE,
			'post_status' => array( 'publish', 'draft' ),
			'numberposts' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_numberposts -- admin-only picker list.
			'orderby'     => 'title',
			'order'       => 'ASC',
		);
		// Products hidden from the site aren't offered, except to quote forms (?hidden=1),
		// which can still quote for them; they come flagged.
		$with_hidden = (bool) $request->get_param( 'hidden' );
		if ( ! $with_hidden ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin-only picker list.
				array(
					'key'     => \InvoiceNinja\Catalog\ProductSync::HIDDEN_META,
					'compare' => 'NOT EXISTS',
				),
			);
		}
		$rows = array();
		foreach ( get_posts( $args ) as $p ) {
			$id     = (string) get_post_meta( $p->ID, 'product_id', true );
			$hidden = \InvoiceNinja\Catalog\Visibility::hidden( $p->ID );
			// A hidden product Invoice Ninja archived or deleted can't be quoted for either.
			if ( '' === $id || ( $hidden && 'publish' !== (string) get_post_meta( $p->ID, \InvoiceNinja\Catalog\ProductSync::HIDDEN_META, true ) ) ) {
				continue;
			}
			$terms = get_the_terms( $p, \InvoiceNinja\Catalog\Categories::TAXONOMY );
			$row   = array(
				'id'         => $id,
				'title'      => html_entity_decode( wp_strip_all_tags( get_the_title( $p ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				// Shown on the site (not a draft because Invoice Ninja deleted, archived or deactivated it).
				'onSite'     => 'publish' === $p->post_status,
				// Its categories as the Products block saves them (tag ids) and by slug, so a block's product order can list only its own.
				'categories' => is_array( $terms ) ? array_values(
					array_filter(
						array_merge(
							array_map( static fn( \WP_Term $t ): string => (string) get_term_meta( $t->term_id, \InvoiceNinja\Catalog\Categories::TAG_META, true ), $terms ),
							wp_list_pluck( $terms, 'slug' )
						),
						static fn( string $ref ): bool => '' !== $ref
					)
				) : array(),
			);
			if ( $with_hidden ) {
				$row['hidden'] = $hidden;
			}
			$rows[] = $row;
		}
		return new \WP_REST_Response( $rows );
	}

	/**
	 * POST /store/display {action: preview|blocks|legacy}.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function switchDisplay( \WP_REST_Request $request ): \WP_REST_Response {
		$action = (string) $request->get_param( 'action' );
		if ( ! in_array( $action, array( 'preview', 'blocks', 'legacy' ), true ) ) {
			return $this->error( 'invalid_action', __( 'Unknown display action.', 'invoiceninja' ), 400 );
		}
		return new \WP_REST_Response( $this->plugin->store->switchDisplay( $action ) );
	}

	/**
	 * POST /pages {pages: [shop, checkout, status, account]} — create missing store pages.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function createPages( \WP_REST_Request $request ): \WP_REST_Response {
		$which = array_intersect( array_map( 'strval', (array) $request->get_param( 'pages' ) ), array( 'shop', 'checkout', 'status', 'account' ) );
		$ids   = $this->plugin->store->createPages( $which ? array_values( $which ) : array( 'shop', 'checkout', 'status' ) );
		$urls  = array();
		foreach ( $ids as $key => $id ) {
			$urls[ $key ] = array(
				'id'   => $id,
				'url'  => (string) get_permalink( $id ),
				'edit' => (string) get_edit_post_link( $id, 'raw' ),
			);
		}
		return new \WP_REST_Response( array( 'pages' => $urls ) );
	}

	/**
	 * GET /orders/{number}?key= — the same reply for a wrong number or a wrong key.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function orderStatus( \WP_REST_Request $request ): \WP_REST_Response {
		nocache_headers();
		$key   = (string) ( $request->get_header( 'x-order-key' ) ?? '' );
		$key   = '' !== $key ? $key : (string) $request->get_param( 'key' );
		$order = $this->plugin->checkout->status( (string) $request->get_param( 'number' ), $key );
		return null === $order
			? $this->error( 'not_found', __( "We couldn't find that order. Check the link in your email.", 'invoiceninja' ), 404 )
			: new \WP_REST_Response( self::plainTitles( $order ) );
	}

	/**
	 * GET /orders/{number}/pdf — the order's invoice PDF, with the key in X-Order-Key.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function orderPdf( \WP_REST_Request $request ): \WP_REST_Response {
		nocache_headers();
		$key = (string) ( $request->get_header( 'x-order-key' ) ?? '' );
		try {
			$file = $this->plugin->checkout->invoicePdf( (string) $request->get_param( 'number' ), $key, self::ip() );
		} catch ( \InvoiceNinja\Api\ApiException $e ) {
			return $this->error( 'unavailable', __( "We couldn't get the invoice right now. Please try again later.", 'invoiceninja' ), 503 );
		}
		if ( 'limited' === $file ) {
			return $this->error( 'rate_limited', __( 'Too many requests. Please try again later.', 'invoiceninja' ), 429 );
		}
		if ( ! is_array( $file ) ) {
			return $this->error( 'not_found', __( "We couldn't find that invoice.", 'invoiceninja' ), 404 );
		}
		// A file, not JSON: sent as it is once the headers below are out.
		add_filter(
			'rest_pre_serve_request',
			static function ( $served ) use ( $file ) {
				if ( ! $served ) {
					echo $file['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a PDF file.
				}
				return true;
			},
			20
		);
		return new \WP_REST_Response(
			null,
			200,
			array(
				'Content-Type'           => 'application/pdf',
				'Content-Disposition'    => 'attachment; filename="' . $file['filename'] . '"',
				'X-Content-Type-Options' => 'nosniff',
			)
		);
	}

	/**
	 * Buyer details from a request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, string>
	 */
	private function buyer( \WP_REST_Request $request ): array {
		$text = static fn( string $name ): string => is_scalar( $request->get_param( $name ) ) ? sanitize_text_field( (string) $request->get_param( $name ) ) : '';
		return array(
			'email'       => sanitize_email( $text( 'email' ) ),
			'first_name'  => $text( 'first_name' ),
			'last_name'   => $text( 'last_name' ),
			'phone'       => $text( 'phone' ),
			// Asked for when Invoice Ninja works out the tax from the address.
			'country_id'  => $text( 'country_id' ),
			'postal_code' => $text( 'postal_code' ),
		) + array_combine( \InvoiceNinja\Commerce\Checkout::DELIVERY_FIELDS, array_map( $text, \InvoiceNinja\Commerce\Checkout::DELIVERY_FIELDS ) ); // The delivery address, when it's asked for.
	}

	/**
	 * The checkout's abuse checks from a request: the spam trap, the total the page showed,
	 * and everything sent (for a CAPTCHA plugin).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	private function form( \WP_REST_Request $request ): array {
		$input = $request->get_json_params();
		$input = is_array( $input ) && $input ? $input : $request->get_body_params();
		$trap  = $request->get_param( self::TRAP );
		$total = $request->get_param( 'total' );
		return array(
			'trap'  => is_scalar( $trap ) ? (string) $trap : ( null === $trap ? '' : 'x' ),
			'total' => is_numeric( $total ) ? (float) $total : null,
			'input' => is_array( $input ) ? $input : array(),
		);
	}

	/**
	 * The shopper's IP, for rate limits only.
	 */
	private static function ip(): string {
		return Plugin::clientIp();
	}

	/**
	 * GET /ping — used by the loopback check.
	 */
	public function ping(): \WP_REST_Response {
		return new \WP_REST_Response( array( 'ok' => true ) );
	}

	/**
	 * GET /connection.
	 */
	public function getConnection(): \WP_REST_Response {
		return new \WP_REST_Response( $this->connectionPayload() );
	}

	/**
	 * POST /connection/test.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function testConnection( \WP_REST_Request $request ): \WP_REST_Response {
		[ $url, $token, $error ] = $this->credentialsFrom( $request );
		if ( $error ) {
			return $error;
		}
		return new \WP_REST_Response( $this->plugin->connection->test( $url, $token, $this->allowPrivate( $request ) ) );
	}

	/**
	 * POST /connection — test and save.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function saveConnection( \WP_REST_Request $request ): \WP_REST_Response {
		if ( $this->plugin->credentials->locked() ) {
			return $this->error( 'locked', __( 'The connection is set in wp-config.php and can only be changed there.', 'invoiceninja' ), 409 );
		}
		[ $url, $token, $error ] = $this->credentialsFrom( $request );
		if ( $error ) {
			return $error;
		}
		$result               = $this->plugin->connection->connect( $url, $token, $this->allowPrivate( $request ), (bool) $request->get_param( 'confirm_switch' ) );
		$result['connection'] = $this->connectionPayload();
		return new \WP_REST_Response( $result );
	}

	/**
	 * DELETE /connection.
	 */
	public function deleteConnection(): \WP_REST_Response {
		$this->plugin->connection->disconnect();
		return new \WP_REST_Response( $this->connectionPayload() );
	}

	/**
	 * POST /connection/refresh.
	 */
	public function refreshConnection(): \WP_REST_Response {
		$this->plugin->connection->refresh();
		return new \WP_REST_Response( $this->connectionPayload() );
	}

	/**
	 * POST /environment — allow or pause orders from this site.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function environment( \WP_REST_Request $request ): \WP_REST_Response {
		$action = (string) $request->get_param( 'action' );
		if ( 'allow' === $action ) {
			$this->plugin->environment->confirm( get_current_user_id() );
			$this->plugin->logger->info( 'connection', 'Orders allowed from this site' );
		} elseif ( 'pause' === $action ) {
			$this->plugin->environment->pause();
			$this->plugin->logger->info( 'connection', 'Orders paused on this site' );
		} else {
			return $this->error( 'invalid_action', __( 'Unknown action.', 'invoiceninja' ), 400 );
		}
		return new \WP_REST_Response( $this->connectionPayload() );
	}

	/**
	 * GET /settings.
	 */
	public function getSettings(): \WP_REST_Response {
		return new \WP_REST_Response( $this->plugin->options->settings() );
	}

	/**
	 * POST /settings — partial update.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function saveSettings( \WP_REST_Request $request ): \WP_REST_Response {
		$changes = $request->get_json_params();
		if ( ! is_array( $changes ) ) {
			return $this->error( 'invalid_body', __( 'Send the settings as JSON.', 'invoiceninja' ), 400 );
		}
		if ( isset( $changes['log_level'] ) && ! in_array( $changes['log_level'], array( 'debug', 'info', 'warning', 'error' ), true ) ) {
			return $this->error( 'invalid_log_level', __( 'Unknown log level.', 'invoiceninja' ), 400 );
		}
		if ( isset( $changes['notifications']['leads'] ) && ! in_array( $changes['notifications']['leads'], array( 'instant', 'daily', 'off' ), true ) ) {
			return $this->error( 'invalid_leads', __( 'Unknown quote request email setting.', 'invoiceninja' ), 400 );
		}
		if ( isset( $changes['store']['mode'] ) && ! in_array( $changes['store']['mode'], array( 'off', 'buy_now', 'cart' ), true ) ) {
			return $this->error( 'invalid_mode', __( 'Unknown store mode.', 'invoiceninja' ), 400 );
		}
		if ( isset( $changes['store']['display'] ) && ! in_array( $changes['store']['display'], array( 'blocks', 'legacy' ), true ) ) {
			return $this->error( 'invalid_display', __( 'Unknown display.', 'invoiceninja' ), 400 );
		}
		if ( isset( $changes['store']['abandoned_action'] ) && ! in_array( $changes['store']['abandoned_action'], array( 'cancel', 'delete' ), true ) ) {
			return $this->error( 'invalid_action', __( 'Unknown action for unpaid orders.', 'invoiceninja' ), 400 );
		}
		if ( isset( $changes['store']['abandoned_days'] ) && ( (int) $changes['store']['abandoned_days'] < 1 || (int) $changes['store']['abandoned_days'] > 365 ) ) {
			return $this->error( 'invalid_days', __( 'Choose between 1 and 365 days.', 'invoiceninja' ), 400 );
		}
		if ( isset( $changes['notifications']['recipients'] ) ) {
			$emails = array_filter( array_map( 'trim', explode( ',', (string) $changes['notifications']['recipients'] ) ) );
			foreach ( $emails as $email ) {
				if ( ! is_email( $email ) ) {
					/* translators: %s: email address */
					return $this->error( 'invalid_email', sprintf( __( '%s is not a valid email address.', 'invoiceninja' ), $email ), 400 );
				}
			}
		}
		foreach ( array( 'from', 'reply_to' ) as $field ) {
			if ( ! empty( $changes['email'][ $field ] ) && ! is_email( (string) $changes['email'][ $field ] ) ) {
				/* translators: %s: email address */
				return $this->error( 'invalid_email', sprintf( __( '%s is not a valid email address.', 'invoiceninja' ), (string) $changes['email'][ $field ] ), 400 );
			}
		}
		if ( ! current_user_can( 'manage_options' ) && ( isset( $changes['delete_data_on_uninstall'] ) || isset( $changes['email'] ) || isset( $changes['notifications']['recipients'] ) ) ) {
			return $this->error( 'forbidden', __( 'Only site administrators can change email addresses or uninstall settings.', 'invoiceninja' ), 403 );
		}
		if ( isset( $changes['customers']['trusted_roles'] ) ) {
			$roles = array_values( array_unique( array_filter( array_map( 'sanitize_key', explode( ',', (string) $changes['customers']['trusted_roles'] ) ) ) ) );
			foreach ( $roles as $role ) {
				if ( ! get_role( $role ) ) {
					/* translators: %s: role */
					return $this->error( 'invalid_role', sprintf( __( 'Unknown role: %s.', 'invoiceninja' ), $role ), 400 );
				}
			}
			$changes['customers']['trusted_roles'] = implode( ',', $roles );
			// Trusting a role opens its users' invoices without the email code: administrators only.
			if ( ! current_user_can( 'manage_options' ) && $changes['customers']['trusted_roles'] !== (string) $this->plugin->options->setting( 'customers.trusted_roles' ) ) {
				return $this->error( 'forbidden', __( 'Only site administrators can choose which roles’ emails are confirmed.', 'invoiceninja' ), 403 );
			}
		}
		$saved = $this->plugin->options->saveSettings( $changes );
		if ( 'debug' === ( $changes['log_level'] ?? '' ) ) {
			$this->plugin->options->set( 'log_debug_until', time() + DAY_IN_SECONDS );
		}
		return new \WP_REST_Response( $saved );
	}

	/**
	 * GET /diagnostics.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function diagnostics( \WP_REST_Request $request ): \WP_REST_Response {
		if ( $request->get_param( 'cached' ) ) {
			$last = $this->plugin->options->get( 'last_diagnostics' );
			if ( is_array( $last ) ) {
				return new \WP_REST_Response( $last );
			}
		}
		return new \WP_REST_Response( $this->plugin->diagnostics->run( true ) );
	}

	/**
	 * POST /diagnostics/repair.
	 */
	public function repair(): \WP_REST_Response {
		$done = $this->plugin->diagnostics->repair();
		return new \WP_REST_Response(
			array(
				'done'        => $done,
				'diagnostics' => $this->plugin->diagnostics->run( true ),
			)
		);
	}

	/**
	 * GET /logs.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function logs( \WP_REST_Request $request ): \WP_REST_Response {
		$result = $this->plugin->logger->query(
			array(
				'level'    => (string) $request->get_param( 'level' ),
				'channel'  => (string) $request->get_param( 'channel' ),
				'search'   => sanitize_text_field( (string) $request->get_param( 'search' ) ),
				'page'     => (int) $request->get_param( 'page' ),
				'per_page' => (int) ( $request->get_param( 'per_page' ) ?? 50 ),
			)
		);
		foreach ( $result['items'] as &$item ) {
			$item['context'] = null !== $item['context'] ? json_decode( (string) $item['context'], true ) : null;
		}
		return new \WP_REST_Response( $result );
	}

	/**
	 * DELETE /logs.
	 */
	public function clearLogs(): \WP_REST_Response {
		$this->plugin->logger->clear();
		$this->plugin->logger->info( 'connection', 'Activity log cleared' );
		return new \WP_REST_Response( array( 'cleared' => true ) );
	}

	/**
	 * GET /admin/orders.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function adminOrders( \WP_REST_Request $request ): \WP_REST_Response {
		$result          = $this->plugin->orders->list(
			array(
				'status'   => (string) $request->get_param( 'status' ),
				'search'   => sanitize_text_field( (string) $request->get_param( 'search' ) ),
				'month'    => sanitize_text_field( (string) $request->get_param( 'month' ) ),
				'page'     => (int) $request->get_param( 'page' ),
				'per_page' => 20,
			)
		);
		$result['items'] = array_map( array( $this, 'adminOrder' ), $result['items'] );
		return new \WP_REST_Response( $result );
	}

	/**
	 * POST /admin/orders/{id}/{resend|retry|cancel}.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function adminOrderAction( \WP_REST_Request $request ): \WP_REST_Response {
		$order = $this->plugin->orders->find( (int) $request->get_param( 'id' ) );
		if ( null === $order ) {
			return $this->error( 'not_found', __( 'Order not found.', 'invoiceninja' ), 404 );
		}
		try {
			switch ( (string) $request->get_param( 'action' ) ) {
				case 'resend':
					// Payments are only noticed when someone looks, so check before asking the buyer to pay.
					delete_transient( 'invoiceninja_order_check_' . $order['id'] );
					$order = $this->plugin->orderService->refreshStatus( $order );
					if ( 'awaiting_payment' !== $order['status'] ) {
						return $this->error( 'not_awaiting', 'paid' === $order['status'] ? __( 'This order is paid, so there is nothing to resend.', 'invoiceninja' ) : __( 'Only orders awaiting payment have a payment email.', 'invoiceninja' ), 409 );
					}
					if ( '' === (string) $order['pay_link'] ) {
						return $this->error( 'no_pay_link', __( 'This order has no payment link for the buyer. Send the invoice from Invoice Ninja.', 'invoiceninja' ), 409 );
					}
					$this->plugin->checkout->emailBuyer( $order );
					$this->plugin->logger->log( \InvoiceNinja\Core\LogLevel::Info, 'email', sprintf( 'Payment email resent for order %s', $order['number'] ), array(), 'order', (string) $order['number'] );
					break;
				case 'retry':
					$order = $this->plugin->orderService->retryNow( $order );
					break;
				case 'cancel':
					$order = $this->plugin->orderService->cancel( $order );
					if ( $request->get_param( 'email' ) ) {
						// In the site's language, not the admin's.
						$switched = switch_to_locale( get_locale() );
						$this->plugin->mailer->send(
							(string) $order['email'],
							/* translators: %s: order number */
							sprintf( __( 'Order #%s was cancelled', 'invoiceninja' ), $order['number'] ),
							'<p>' . esc_html__( "Your order was cancelled and its payment link no longer works. You haven't been charged for it. If this is a surprise, reply to this email.", 'invoiceninja' ) . '</p>'
						);
						if ( $switched ) {
							restore_previous_locale();
						}
					}
					break;
			}
		} catch ( \InvoiceNinja\Commerce\OrderConflict $e ) {
			return $this->error( 'order_conflict', $e->getMessage(), 409 );
		} catch ( \InvoiceNinja\Api\ApiException $e ) {
			return $this->error( $e->kind->value, $e->kind->title() . '. ' . $e->kind->fix(), 502 );
		}
		return new \WP_REST_Response( $this->adminOrder( (array) $this->plugin->orders->find( (int) $order['id'] ) ) );
	}

	/**
	 * Builds links to records in Invoice Ninja's own app. 5.13.44+ has /app/<path>, which
	 * opens whichever web app the server runs; older servers use the React app's hash routes.
	 *
	 * @return (callable(string): string)|null Null when not connected.
	 */
	private function inAppUrl(): ?callable {
		$base = $this->plugin->credentials->url();
		if ( '' === $base ) {
			return null;
		}
		$state   = $this->plugin->state->get();
		$company = (string) ( $state['company']['id'] ?? '' );
		if ( \InvoiceNinja\Api\HttpClient::versionAtLeast( (string) ( $state['version'] ?? '' ), '5.13.44' ) ) {
			return static fn( string $path ): string => $base . '/app/' . $path . ( '' !== $company ? '?company=' . rawurlencode( $company ) : '' );
		}
		$web = \InvoiceNinja\Api\BaseUrl::isHosted( $base ) ? 'https://app.invoicing.co' : $base;
		return static fn( string $path ): string => $web . '/#/' . $path . ( str_starts_with( $path, 'invoices/' ) ? '/edit' : '' );
	}

	/**
	 * POST /admin/orders/bulk {action: resend|cancel, ids: [], email: bool}.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function adminOrdersBulk( \WP_REST_Request $request ): \WP_REST_Response {
		$action = (string) $request->get_param( 'action' );
		if ( ! in_array( $action, array( 'resend', 'cancel' ), true ) ) {
			return $this->error( 'invalid_action', __( 'Unknown bulk action.', 'invoiceninja' ), 400 );
		}
		$done   = 0;
		$failed = array();
		foreach ( array_slice( array_map( 'intval', (array) $request->get_param( 'ids' ) ), 0, 50 ) as $id ) {
			$single = new \WP_REST_Request( 'POST' );
			$single->set_param( 'id', $id );
			$single->set_param( 'action', $action );
			$single->set_param( 'email', (bool) $request->get_param( 'email' ) );
			$response = $this->adminOrderAction( $single );
			if ( 200 === $response->get_status() ) {
				++$done;
			} else {
				$data     = (array) $response->get_data();
				$failed[] = array(
					'id'      => $id,
					'message' => (string) ( $data['message'] ?? '' ),
				);
			}
		}
		return new \WP_REST_Response(
			array(
				'done'   => $done,
				'failed' => $failed,
			)
		);
	}

	/**
	 * An order for the admin list (no payment link: it logs into the client's portal).
	 *
	 * @param array<string, mixed> $order Order.
	 * @return array<string, mixed>
	 */
	public function adminOrder( array $order ): array {
		$app = $this->inAppUrl();
		return array(
			'id'             => (int) $order['id'],
			'currency'       => (string) $order['currency'],
			'number'         => (string) $order['number'],
			'status'         => (string) $order['status'],
			'email'          => (string) $order['email'],
			'name'           => trim( (string) ( $order['customer']['first_name'] ?? '' ) . ' ' . (string) ( $order['customer']['last_name'] ?? '' ) ),
			'total'          => (float) $order['total'],
			'invoice_number' => (string) $order['invoice_number'],
			'invoice_url'    => '' !== (string) $order['invoice_id'] && null !== $app ? $app( 'invoices/' . rawurlencode( (string) $order['invoice_id'] ) ) : '',
			'client_url'     => '' !== (string) $order['client_id'] && null !== $app ? $app( 'clients/' . rawurlencode( (string) $order['client_id'] ) ) : '',
			'note'           => \InvoiceNinja\Commerce\Orders::noteText( (string) $order['note'] ),
			// The delivery address checkout asked for, one line (empty when it wasn't asked).
			'address'        => implode( ', ', \InvoiceNinja\Commerce\Checkout::addressLines( is_array( $order['customer']['shipping'] ?? null ) ? $order['customer']['shipping'] : array(), $this->plugin->statics->countries() ) ),
			'created_at'     => (string) $order['created_at'],
			// The status page shows the buyer's Pay button (their invitation, which signs into
			// the client's portal): only for those who may also resend and cancel the order.
			'status_url'     => current_user_can( Capabilities::MANAGE ) ? $this->plugin->checkout->statusUrl( $order ) : '',
			'items'          => array_map(
				static fn( array $i ): array => array(
					'title'    => html_entity_decode( (string) $i['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
					'quantity' => (int) $i['quantity'],
				),
				(array) $order['items']
			),
		);
	}

	/**
	 * GET /sync/products — last result and, when paused, what would change.
	 */
	public function syncStatus(): \WP_REST_Response {
		return new \WP_REST_Response( $this->syncPayload() );
	}

	/**
	 * POST /sync/products — sync now; `force` applies a sync the circuit breaker stopped.
	 * A catalog larger than one run writes syncs in the background instead (status queued).
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function syncProducts( \WP_REST_Request $request ): \WP_REST_Response {
		$force = (bool) $request->get_param( 'force' );
		if ( $this->plugin->products->large() ) {
			$this->plugin->products->queue( true, $force );
			$result = array(
				'status'    => 'queued',
				'created'   => 0,
				'updated'   => 0,
				'drafted'   => 0,
				'unchanged' => 0,
				'total'     => $this->plugin->mapping->count( 'product' ),
				'remaining' => 0,
				'message'   => __( 'The sync runs in the background and can take a few minutes.', 'invoiceninja' ),
			);
		} else {
			$result = $this->plugin->products->run( true, $force );
		}
		if ( $force ) {
			$this->plugin->logger->info( 'sync', 'Product sync applied after review' );
		}
		return new \WP_REST_Response( array( 'result' => $result ) + $this->syncPayload() );
	}

	/**
	 * Sync state for the UI.
	 *
	 * @return array<string, mixed>
	 */
	private function syncPayload(): array {
		return array(
			'status'  => $this->plugin->options->get( 'sync_status' ),
			'paused'  => $this->plugin->options->get( 'sync_paused' ),
			'enabled' => $this->plugin->products->enabled(),
			'count'   => $this->plugin->mapping->count( 'product' ),
		);
	}

	/**
	 * POST /mail/test.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function mailTest( \WP_REST_Request $request ): \WP_REST_Response {
		$raw = trim( (string) $request->get_param( 'to' ) );
		$to  = '' === $raw ? (string) wp_get_current_user()->user_email : sanitize_email( $raw );
		if ( ! is_email( $to ) || ( '' !== $raw && $to !== $raw ) ) {
			return $this->error( 'invalid_email', __( 'Enter a valid email address.', 'invoiceninja' ), 400 );
		}
		return new \WP_REST_Response(
			array(
				'sent' => $this->plugin->mailer->sendTest( $to ),
				'to'   => $to,
			)
		);
	}

	/**
	 * POST /mail/confirm.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function mailConfirm( \WP_REST_Request $request ): \WP_REST_Response {
		$this->plugin->mailer->confirmTest( (bool) $request->get_param( 'arrived' ) );
		return new \WP_REST_Response( array( 'test' => $this->plugin->mailer->lastTest() ) );
	}

	/**
	 * Connection details for the UI. Never includes the token.
	 *
	 * @return array<string, mixed>
	 */
	public function connectionPayload(): array {
		$p     = $this->plugin;
		$state = $p->state->get();
		$url   = $p->credentials->url();
		$env   = $p->environment;
		return array(
			'state'       => $state,
			'url'         => $url,
			'hosted'      => '' !== $url && BaseUrl::isHosted( $url ),
			'source'      => $p->credentials->source(),
			'locked'      => $p->credentials->locked(),
			'token_hint'  => $p->credentials->tokenHint(),
			'token_ok'    => null !== $p->credentials->token(),
			'environment' => array(
				'allowed'    => $env->writesAllowed(),
				'changed'    => $env->changed(),
				'looks_live' => $env->looksLive(),
				'type'       => $env->type(),
				'state'      => $env->state(),
			),
			'mail_test'   => $p->mailer->lastTest(),
		);
	}

	/**
	 * Read url/token from a request, reusing the saved token when the address is unchanged.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array{0: string, 1: string, 2: \WP_REST_Response|null}
	 */
	private function credentialsFrom( \WP_REST_Request $request ): array {
		$hosted = (bool) $request->get_param( 'hosted' );
		$url    = $hosted ? BaseUrl::HOSTED : (string) $request->get_param( 'url' );
		$token  = trim( (string) $request->get_param( 'token' ) );
		if ( '' === $token ) {
			$saved_url = $this->plugin->credentials->url();
			$saved     = $this->plugin->credentials->token();
			if ( '' === $saved_url || BaseUrl::normalize( $url ) !== $saved_url || ! is_string( $saved ) || '' === $saved ) {
				return array( '', '', $this->error( 'token_required', __( 'Paste your API token.', 'invoiceninja' ), 400 ) );
			}
			$token = $saved;
		}
		if ( null === BaseUrl::normalize( $url ) ) {
			return array( '', '', $this->error( 'invalid_url', __( "That doesn't look like a web address.", 'invoiceninja' ), 400 ) );
		}
		return array( $url, $token, null );
	}

	/**
	 * Whether this request may allow a private host. On multisite only network admins can,
	 * so a subsite admin can't aim the site at the internal network.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	private function allowPrivate( \WP_REST_Request $request ): bool {
		if ( ! $request->get_param( 'allow_private' ) ) {
			return false;
		}
		return ! is_multisite() || current_user_can( 'manage_network_options' );
	}

	/**
	 * Error response.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 */
	private function error( string $code, string $message, int $status ): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'code'    => $code,
				'message' => $message,
			),
			$status
		);
	}
}
