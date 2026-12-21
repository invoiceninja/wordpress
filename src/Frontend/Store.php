<?php
/**
 * The store front end: blocks, matching shortcodes, pages and assets.
 *
 * @package InvoiceNinja
 */

declare(strict_types=1);

namespace InvoiceNinja\Frontend;

use InvoiceNinja\Catalog\Categories;
use InvoiceNinja\Catalog\ImageSideloader;
use InvoiceNinja\Catalog\ProductSync;
use InvoiceNinja\Plugin;

/**
 * Every block renders on the server with the same function its shortcode uses, so cached
 * pages work: prices and products are in the HTML, while anything shopper-specific (the
 * cart, the checkout steps, an order's status) is filled in by assets/store/store.js from
 * REST. Assets load only on pages that render one of these.
 */
final class Store {

	public const HANDLE = 'invoiceninja-store';

	/** The block template slug for one product's page. */
	private const PRODUCT_TEMPLATE = 'single-' . ProductSync::POST_TYPE;

	/**
	 * Script for the shop filters, the quantity stepper and the photo gallery.
	 */
	public const CATALOG = 'invoiceninja-catalog';

	/**
	 * Product custom fields a block can show under the product name.
	 */
	public const DESCRIPTOR_FIELDS = array( 'custom_value1', 'custom_value2', 'custom_value3', 'custom_value4' );

	/**
	 * Query arg a Request quote button adds to the form's page: the product to choose.
	 */
	public const QUOTE_ARG = 'quote_product';

	/**
	 * Products a shop grouped by category lists at most (it has no pages).
	 */
	public const GROUPED_MAX = 500;

	/**
	 * Stock below this shows "Only N left".
	 */
	public const LOW_STOCK = 5;

	/**
	 * Blocks, by folder under blocks/, and the shortcode each one also answers to.
	 */
	public const BLOCKS = array(
		'products'     => 'invoiceninja_products',
		'product'      => 'invoiceninja_product',
		'add-to-cart'  => 'invoiceninja_add_to_cart',
		'mini-cart'    => 'invoiceninja_mini_cart',
		'checkout'     => 'invoiceninja_checkout_form',
		'order-status' => 'invoiceninja_order_status',
	);

	/**
	 * Renderers added by other modules (account, pay-invoice, pricing-table, ...).
	 *
	 * @var array<string, array{0: callable, 1: string}>
	 */
	private array $extra = array();

	/**
	 * Whether a product's description is being rendered in a popup, outside its own page.
	 *
	 * @var bool
	 */
	private static bool $describing = false;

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
		add_action( 'init', array( $this, 'registerAssets' ) );
		add_action( 'init', array( $this, 'registerBlocks' ), 20 );
		add_filter( 'block_categories_all', array( $this, 'category' ) );
		add_action( 'enqueue_block_assets', array( $this, 'editorStyles' ) );
		add_action( 'init', array( $this, 'productTemplate' ), 20 );
		// PeerTube runs on many servers, so its addresses are known by their shape: /w/ or /videos/watch/, then a short or full UUID.
		wp_embed_register_handler( 'invoiceninja_peertube', '#^(https?://[^/?\#\s]+)/(?:w|videos/watch)/(p/|playlist/)?([1-9A-HJ-NP-Za-km-z]{22}|[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})/?(?:[?\#]|$)#', array( self::class, 'peertube' ) );
		add_filter( 'the_content', array( $this, 'productContent' ), 9 );
		add_action( 'template_redirect', array( $this, 'statusRedirect' ) );
		add_filter( 'has_post_thumbnail', array( $this, 'productHasThumbnail' ), 10, 2 );
		add_filter( 'post_thumbnail_html', array( $this, 'productThumbnail' ), 10, 2 );
		add_action( 'enqueue_block_editor_assets', array( $this, 'editorData' ) );
		Categories::hooks();
		$this->plugin->queue->handle( ProductSync::GALLERY_HOOK, fn( array $payload ) => ( new ImageSideloader( $this->plugin ) )->gallery( $payload ) );
		// Find my order emails are sent in the background, so the reply's timing is the same either way.
		$this->plugin->queue->handle( \InvoiceNinja\Commerce\Checkout::FIND_HOOK, fn( array $payload ) => $this->plugin->checkout->sendFindLink( $payload ) );
	}

	/**
	 * Add a block and shortcode from another module.
	 *
	 * @param string   $folder    Folder under blocks/.
	 * @param string   $shortcode Shortcode tag.
	 * @param callable $render    function( array $attributes ): string.
	 */
	public function add( string $folder, string $shortcode, callable $render ): void {
		$this->extra[ $folder ] = array( $render, $shortcode );
	}

	/**
	 * Whether the plugin's own cart and checkout run (WooCommerce mode turns them off).
	 */
	public static function enabled(): bool {
		/**
		 * Whether the plugin's own cart and checkout run. The WooCommerce module returns
		 * false: WooCommerce runs the store.
		 *
		 * @since 2.0.0
		 * @param bool $enabled Enabled.
		 */
		$on = ! Plugin::booted() || (bool) Plugin::instance()->options->setting( 'modules.store' );
		return (bool) apply_filters( 'invoiceninja_store_enabled', $on );
	}

	/**
	 * Whether the 1.x products page and cart are shown instead of the blocks.
	 */
	public function legacy(): bool {
		if ( 'legacy' === $this->plugin->options->setting( 'store.display' ) ) {
			return true;
		}
		// A 1.x site whose upgrade hasn't run yet (the 1.x code decides before it runs) keeps its display.
		return '' === (string) $this->plugin->options->get( 'version', '' ) && \InvoiceNinja\Core\Installer::hasLegacyData();
	}

	/**
	 * The "Invoice Ninja" block category.
	 *
	 * @param array<int, array<string, mixed>> $categories Categories.
	 * @return array<int, array<string, mixed>>
	 */
	public function category( array $categories ): array {
		array_unshift(
			$categories,
			array(
				'slug'  => 'invoiceninja',
				'title' => __( 'Invoice Ninja', 'invoiceninja' ),
				'icon'  => null,
			)
		);
		return $categories;
	}

	/**
	 * Register the front-end and editor assets.
	 */
	public function registerAssets(): void {
		$url = plugins_url( '', $this->plugin->file );
		wp_register_style( self::HANDLE, $url . '/assets/store/store.css', array(), INVOICENINJA_VERSION );
		wp_register_script(
			self::HANDLE,
			$url . '/assets/store/store.js',
			array(),
			INVOICENINJA_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_register_script(
			self::CATALOG,
			$url . '/assets/store/catalog.js',
			array( self::HANDLE ),
			INVOICENINJA_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_register_script( 'invoiceninja-blocks', $url . '/assets/blocks/editor.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ), INVOICENINJA_VERSION, true );
		wp_set_script_translations( 'invoiceninja-blocks', 'invoiceninja' );
	}

	/**
	 * A product page template for block themes: image beside the title, price, Add to cart and
	 * description, without the blog post byline. A theme's own single-invoiceninja_product wins,
	 * and the legacy display keeps the theme's single template.
	 */
	public function productTemplate(): void {
		if ( ! function_exists( 'register_block_template' ) || $this->legacy() ) {
			return;
		}
		// WordPress 6.7 refuses template names with an underscore (allowed from 6.8), and the
		// post type's single template needs one, so 6.7 gets the same template through filters.
		if ( version_compare( get_bloginfo( 'version' ), '6.8-alpha', '<' ) ) {
			add_filter( 'get_block_templates', array( $this, 'addProductTemplate' ), 10, 3 );
			add_filter( 'get_block_file_template', array( $this, 'productFileTemplate' ), 10, 3 );
			return;
		}
		register_block_template( 'invoiceninja//' . self::PRODUCT_TEMPLATE, $this->productTemplateArgs() );
	}

	/**
	 * WordPress 6.7: our product template among the theme's, unless the theme has its own or
	 * it was edited in the Site Editor (both come back with the same slug, and win).
	 *
	 * @param mixed                $templates Templates found.
	 * @param array<string, mixed> $query     Query: slug__in, slug__not_in, post_type.
	 * @param string               $type      wp_template or wp_template_part.
	 * @return mixed
	 */
	public function addProductTemplate( $templates, array $query = array(), string $type = 'wp_template' ) {
		if ( ! is_array( $templates ) || 'wp_template' !== $type
			|| ( ! empty( $query['slug__in'] ) && ! in_array( self::PRODUCT_TEMPLATE, (array) $query['slug__in'], true ) )
			|| ( ! empty( $query['slug__not_in'] ) && in_array( self::PRODUCT_TEMPLATE, (array) $query['slug__not_in'], true ) )
			|| ( ! empty( $query['post_type'] ) && ProductSync::POST_TYPE !== $query['post_type'] ) ) {
			return $templates;
		}
		foreach ( $templates as $template ) {
			if ( $template instanceof \WP_Block_Template && self::PRODUCT_TEMPLATE === $template->slug ) {
				return $templates;
			}
		}
		$templates[] = $this->productBlockTemplate();
		return $templates;
	}

	/**
	 * WordPress 6.7: the Site Editor opens our product template by its id.
	 *
	 * @param mixed  $template Template found, or null.
	 * @param string $id       Template id: theme//slug.
	 * @param string $type     wp_template or wp_template_part.
	 * @return mixed
	 */
	public function productFileTemplate( $template, string $id = '', string $type = 'wp_template' ) {
		if ( null === $template && 'wp_template' === $type && get_stylesheet() . '//' . self::PRODUCT_TEMPLATE === $id ) {
			return $this->productBlockTemplate();
		}
		return $template;
	}

	/**
	 * The product template as WordPress 6.8+ builds it from register_block_template().
	 */
	private function productBlockTemplate(): \WP_Block_Template {
		$args                  = $this->productTemplateArgs();
		$template              = new \WP_Block_Template();
		$template->id          = get_stylesheet() . '//' . self::PRODUCT_TEMPLATE;
		$template->theme       = get_stylesheet();
		$template->plugin      = 'invoiceninja';
		$template->content     = $args['content'];
		$template->source      = 'plugin';
		$template->origin      = 'plugin';
		$template->slug        = self::PRODUCT_TEMPLATE;
		$template->type        = 'wp_template';
		$template->title       = $args['title'];
		$template->description = $args['description'];
		$template->status      = 'publish';
		$template->is_custom   = true;
		$template->post_types  = $args['post_types'];
		return $template;
	}

	/**
	 * Title, description, post types and content of the product template.
	 *
	 * @return array{title: string, description: string, post_types: array<int, string>, content: string}
	 */
	private function productTemplateArgs(): array {
		$body = '<!-- wp:post-title {"level":1} /--><!-- wp:post-content {"layout":{"type":"default"}} /-->';
		if ( $this->shows( 'image' ) ) {
			$body = '<!-- wp:columns {"align":"wide","style":{"spacing":{"blockGap":{"left":"var:preset|spacing|50"}}}} -->'
				. '<div class="wp-block-columns alignwide">'
				. '<!-- wp:column --><div class="wp-block-column"><!-- wp:invoiceninja/product {"show":"gallery"} /--></div><!-- /wp:column -->'
				. '<!-- wp:column {"verticalAlignment":"center"} --><div class="wp-block-column is-vertically-aligned-center">'
				. $body . '</div><!-- /wp:column --></div><!-- /wp:columns -->';
		}
		return array(
			'title'       => __( 'Invoice Ninja product', 'invoiceninja' ),
			'description' => __( 'One product: image, price, Add to cart and description.', 'invoiceninja' ),
			'post_types'  => array( ProductSync::POST_TYPE ),
			'content'     => '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->'
				. '<!-- wp:group {"tagName":"main","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|60"}}},"layout":{"type":"constrained"}} -->'
				. '<main class="wp-block-group" style="padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60)">'
				. $body . '</main><!-- /wp:group -->'
				. '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->',
		);
	}

	/**
	 * What the block settings need to know about the store: how ordering works, and whether
	 * products have a page to request a quote on.
	 */
	public function editorData(): void {
		$data = array(
			'mode'  => self::enabled() ? (string) $this->plugin->options->setting( 'store.mode' ) : 'off',
			'quote' => '' !== $this->quotePage(),
			'urls'  => array(
				'settings'   => current_user_can( \InvoiceNinja\Core\Capabilities::MANAGE ) ? admin_url( 'admin.php?page=invoiceninja-settings&tab=store' ) : '',
				'categories' => current_user_can( \InvoiceNinja\Core\Capabilities::MANAGE ) ? admin_url( 'edit-tags.php?taxonomy=' . Categories::TAXONOMY . '&post_type=' . ProductSync::POST_TYPE ) : '',
			),
		);
		wp_add_inline_script( 'invoiceninja-blocks', 'window.invoiceNinjaBlocksStore = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * Our block styles inside the editor canvas, so the previews look like the site.
	 */
	public function editorStyles(): void {
		if ( ! is_admin() ) {
			return;
		}
		foreach ( array( self::HANDLE, 'invoiceninja-quote-form', 'invoiceninja-subscriptions' ) as $handle ) {
			if ( wp_style_is( $handle, 'registered' ) ) {
				wp_enqueue_style( $handle );
			}
		}
	}

	/**
	 * Register every block with its server renderer, and the matching shortcodes.
	 */
	public function registerBlocks(): void {
		$base       = dirname( $this->plugin->file ) . '/blocks/';
		$renders    = array(
			'products'     => array( $this, 'products' ),
			'product'      => array( $this, 'product' ),
			'add-to-cart'  => array( $this, 'addToCart' ),
			'mini-cart'    => array( $this, 'miniCart' ),
			'checkout'     => array( $this, 'checkout' ),
			'order-status' => array( $this, 'orderStatus' ),
		);
		$shortcodes = self::BLOCKS;
		foreach ( $this->extra as $folder => [ $render, $shortcode ] ) {
			$renders[ $folder ]    = $render;
			$shortcodes[ $folder ] = $shortcode;
		}
		$names = array();
		foreach ( $renders as $folder => $render ) {
			if ( is_file( $base . $folder . '/block.json' ) ) {
				$names[] = 'invoiceninja/' . $folder;
				register_block_type(
					$base . $folder,
					array(
						// The block's own settings (alignment, spacing, colours) go on a wrapper.
						'render_callback' => static function ( $attributes ) use ( $render ): string {
							$html = (string) call_user_func( $render, is_array( $attributes ) ? $attributes : array() );
							return '' === $html ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
						},
						'editor_script'   => 'invoiceninja-blocks',
					)
				);
			}
			add_shortcode(
				$shortcodes[ $folder ],
				static function ( $atts ) use ( $render ): string {
					$atts = is_array( $atts ) ? $atts : array();
					// Shortcode attributes are lower-case strings; blocks use camelCase and types.
					$clean = array();
					foreach ( $atts as $key => $value ) {
						$key           = lcfirst( str_replace( ' ', '', ucwords( str_replace( '_', ' ', (string) $key ) ) ) );
						$clean[ $key ] = in_array( $value, array( 'true', 'false' ), true ) ? 'true' === $value : $value;
					}
					return (string) call_user_func( $render, $clean );
				}
			);
		}
		wp_add_inline_script( 'invoiceninja-blocks', 'window.invoiceNinjaBlocks = ' . wp_json_encode( $names ) . ';', 'before' );
	}

	/**
	 * Load the store script and style, with what it needs to know.
	 */
	public function enqueue(): void {
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		wp_add_inline_script( self::HANDLE, 'window.invoiceNinjaStore = ' . wp_json_encode( $this->scriptData() ) . ';', 'before' );
	}

	/**
	 * Data for store.js: REST root, pages, store settings, money format and strings.
	 *
	 * @return array<string, mixed>
	 */
	public function scriptData(): array {
		$company    = (array) ( $this->plugin->state->get()['company'] ?? array() );
		$tax_fields = $this->plugin->checkout->taxFields();
		$countries  = array();
		foreach ( $tax_fields ? $this->plugin->statics->countries() : array() as $id => $name ) {
			$countries[] = array( (string) $id, $name );
		}
		return array(
			'rest'         => esc_url_raw( rest_url( 'invoiceninja/v1' ) ),
			'mode'         => (string) $this->plugin->options->setting( 'store.mode' ),
			'requireLogin' => (bool) $this->plugin->options->setting( 'store.require_login' ),
			'loggedIn'     => \InvoiceNinja\Commerce\Checkout::userId() > 0,
			'loginUrl'     => wp_login_url( (string) get_permalink() ),
			'taxFields'    => $tax_fields,
			'countries'    => $countries,
			'country'      => (string) ( $company['country_id'] ?? '' ),
			'taxIncluded'  => $this->plugin->cart->inclusiveTaxes(),
			'contact'      => is_email( (string) ( $company['email'] ?? '' ) ) ? 'mailto:' . (string) $company['email'] : '',
			'pages'        => array(
				'shop'     => $this->pageUrl( 'shop' ),
				'checkout' => $this->pageUrl( 'checkout' ),
				'status'   => $this->pageUrl( 'status' ),
			),
			'money'        => $this->plugin->statics->forScript(),
			// Whether ordering is available isn't here: the page may be cached, so checkout asks with the cart.
			'i18n'         => Strings::all(),
		);
	}

	/**
	 * A store page's address, or an empty string when it doesn't exist.
	 *
	 * @param string $page shop, checkout, status or account.
	 */
	public function pageUrl( string $page ): string {
		$id = (int) $this->plugin->options->setting( 'pages.' . $page );
		return $id > 0 && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
	}

	/**
	 * The page Request quote buttons open, or an empty string when there is none: it's chosen
	 * in Settings > Store, and the Quote Request Form has to be on.
	 */
	private function quotePage(): string {
		return $this->plugin->options->setting( 'modules.quote_form' ) ? $this->pageUrl( 'quote' ) : '';
	}

	/**
	 * Whether a product's own page shows one of its parts (Settings > Store > Product pages).
	 *
	 * @param string $part image, price, stock, description, button or quote.
	 */
	private function shows( string $part ): bool {
		return $this->legacy() || (bool) $this->plugin->options->setting( 'product_page.' . $part );
	}

	/**
	 * Create the store pages that don't exist yet.
	 *
	 * @param list<string> $which Pages to create (shop, checkout, status).
	 * @return array<string, int> Page ids by key.
	 */
	public function createPages( array $which = array( 'shop', 'checkout', 'status' ) ): array {
		$pages = array(
			'shop'     => array( __( 'Shop', 'invoiceninja' ), '<!-- wp:invoiceninja/products /-->' ),
			'checkout' => array( __( 'Checkout', 'invoiceninja' ), '<!-- wp:invoiceninja/checkout /-->' ),
			'status'   => array( __( 'Order Status', 'invoiceninja' ), '<!-- wp:invoiceninja/order-status /-->' ),
			'account'  => array( __( 'Account', 'invoiceninja' ), '<!-- wp:invoiceninja/account /-->' ),
		);
		$ids   = array();
		foreach ( $which as $key ) {
			if ( ! isset( $pages[ $key ] ) ) {
				continue;
			}
			$current = (int) $this->plugin->options->setting( 'pages.' . $key );
			if ( $current > 0 && get_post( $current ) && 'trash' !== get_post_status( $current ) ) {
				$ids[ $key ] = $current;
				continue;
			}
			$id = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => $pages[ $key ][0],
					'post_content' => $pages[ $key ][1],
				),
				true
			);
			if ( ! is_wp_error( $id ) ) {
				$ids[ $key ] = (int) $id;
			}
		}
		if ( $ids ) {
			$this->plugin->options->saveSettings( array( 'pages' => $ids ) );
		}
		return $ids;
	}

	/**
	 * 1.x settings that the blocks display doesn't use.
	 *
	 * @return list<string>
	 */
	public function legacyCustomisations(): array {
		$found = array();
		$names = array(
			'invoiceninja_product_template' => __( 'a custom product template', 'invoiceninja' ),
			'invoiceninja_image_template'   => __( 'a custom image template', 'invoiceninja' ),
			'invoiceninja_product_css'      => __( 'custom product CSS', 'invoiceninja' ),
			'invoiceninja_products_css'     => __( 'custom products page CSS', 'invoiceninja' ),
		);
		foreach ( $names as $option => $label ) {
			if ( '' !== trim( (string) get_option( $option, '' ) ) ) {
				$found[] = $label;
			}
		}
		return $found;
	}

	/**
	 * Preview, switch to, or switch back from the blocks display.
	 *
	 * @param string $action preview, blocks or legacy.
	 * @return array<string, mixed>
	 */
	public function switchDisplay( string $action ): array {
		$shop = (int) get_option( 'invoiceninja_product_page_id', 0 );
		if ( $shop > 0 && ( ! get_post( $shop ) || 'trash' === get_post_status( $shop ) ) ) {
			$shop = 0;
		}
		$blocks = '<!-- wp:invoiceninja/products /-->';
		if ( 'preview' === $action ) {
			$draft = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'draft',
					/* translators: %s: page title */
					'post_title'   => sprintf( __( '%s (blocks preview)', 'invoiceninja' ), $shop ? get_the_title( $shop ) : __( 'Shop', 'invoiceninja' ) ),
					'post_content' => $blocks,
				),
				true
			);
			if ( is_wp_error( $draft ) ) {
				return array( 'ok' => false );
			}
			return array(
				'ok'  => true,
				'url' => (string) get_preview_post_link( (int) $draft ),
			);
		}
		if ( 'blocks' === $action ) {
			if ( $shop > 0 ) {
				// Keep the 1.x page for switching back (WordPress also keeps a revision).
				update_post_meta( $shop, '_invoiceninja_legacy_content', wp_slash( (string) get_post_field( 'post_content', $shop, 'raw' ) ) );
				wp_update_post(
					array(
						'ID'           => $shop,
						'post_content' => $blocks,
						'post_status'  => 'publish',
					)
				);
				$this->plugin->options->saveSettings( array( 'pages' => array( 'shop' => $shop ) ) );
			}
			$this->plugin->options->saveSettings( array( 'store' => array( 'display' => 'blocks' ) ) );
			$this->createPages();
			return array(
				'ok'    => true,
				'pages' => array(
					'shop'     => $this->pageUrl( 'shop' ),
					'checkout' => $this->pageUrl( 'checkout' ),
					'status'   => $this->pageUrl( 'status' ),
				),
			);
		}
		$this->plugin->options->saveSettings( array( 'store' => array( 'display' => 'legacy' ) ) );
		$saved = $shop > 0 ? (string) get_post_meta( $shop, '_invoiceninja_legacy_content', true ) : '';
		if ( '' !== $saved ) {
			wp_update_post(
				array(
					'ID'           => $shop,
					'post_content' => wp_slash( $saved ),
				)
			);
		}
		return array( 'ok' => true );
	}

	/**
	 * Status links without an Order Status page (?invoiceninja_order=…) go to that page once
	 * it exists; the key is in the fragment, which browsers keep across the redirect. Until
	 * then the order is shown on a plain page here. Visitors never create pages.
	 */
	public function statusRedirect(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a link, nothing changes.
		$number      = isset( $_GET['invoiceninja_order'] ) ? sanitize_text_field( wp_unslash( $_GET['invoiceninja_order'] ) ) : '';
		$status_page = (int) $this->plugin->options->setting( 'pages.status' );
		// is_page( 0 ) would be true on any page.
		if ( '' === $number || ( $status_page > 0 && is_page( $status_page ) ) ) {
			return;
		}
		nocache_headers();
		$page = $this->pageUrl( 'status' );
		if ( '' !== $page ) {
			wp_safe_redirect( add_query_arg( 'order', rawurlencode( $number ), $page ) );
			exit;
		}
		$this->standalone( $this->orderStatus( array() ) );
		exit;
	}

	/**
	 * A minimal page around one block's HTML, in the theme's styles (for links that work
	 * before the store pages exist).
	 *
	 * @param string $html Block HTML, already escaped.
	 */
	public function standalone( string $html ): void {
		status_header( 200 );
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		echo '<!doctype html><html ';
		language_attributes();
		echo '><head><meta charset="' . esc_attr( (string) get_option( 'blog_charset' ) ) . '"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">';
		wp_head();
		echo '</head><body class="' . esc_attr( implode( ' ', get_body_class( 'invoiceninja-standalone' ) ) ) . '">';
		wp_body_open();
		echo '<main style="max-width:720px;margin:0 auto;padding:32px 16px">';
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts by the block's render function.
		echo '</main>';
		wp_footer();
		echo '</body></html>';
	}

	/**
	 * In blocks display, a product's own page shows its price, stock and Add to cart, before
	 * the description or, as Settings > Store chooses, after it.
	 *
	 * @param string $content Content.
	 */
	public function productContent( string $content ): string {
		// Block themes render the content outside the loop, so compare with the page's own product.
		if ( $this->legacy() || ! is_singular( ProductSync::POST_TYPE ) || (int) get_the_ID() !== (int) get_queried_object_id() || has_block( 'invoiceninja/product' ) ) {
			return $content;
		}
		// A block template that already shows the price and button (a Photos-only Product block doesn't count).
		$template = (string) ( $GLOBALS['_wp_current_template_content'] ?? '' );
		if ( '' !== $template && self::hasBuyBlock( parse_blocks( $template ) ) ) {
			return $content;
		}
		$content = $this->shows( 'description' ) ? $content : '';
		$id      = (string) get_post_meta( (int) get_the_ID(), 'product_id', true );
		$product = $this->product(
			array(
				'productId'  => $id,
				'showPrice'  => $this->shows( 'price' ),
				'showStock'  => $this->shows( 'stock' ),
				'showButton' => $this->shows( 'button' ),
				'showQuote'  => $this->shows( 'quote' ),
			)
		);
		return (bool) $this->plugin->options->setting( 'product_page.below' ) ? $content . $product : $product . $content;
	}

	/**
	 * Whether this is the page of a product whose photos are turned off, in a classic theme. In
	 * a block theme our template leaves the photos out, and one edited by the admin decides itself.
	 *
	 * @param int $post_id Post whose image is asked for.
	 */
	private function withoutPhotos( int $post_id ): bool {
		return $post_id > 0 && empty( $GLOBALS['_wp_current_template_content'] ) && is_singular( ProductSync::POST_TYPE ) && (int) get_queried_object_id() === $post_id && ! $this->shows( 'image' );
	}

	/**
	 * Themes that show the featured image themselves leave it out when photos are off.
	 *
	 * @param mixed $has  Whether the post has one.
	 * @param mixed $post Post, its id, or null for the current one.
	 * @return mixed
	 */
	public function productHasThumbnail( $has, $post = null ) {
		$post = get_post( $post );
		return $has && $post instanceof \WP_Post && $this->withoutPhotos( $post->ID ) ? false : $has;
	}

	/**
	 * The same, for themes that print the featured image without asking first.
	 *
	 * @param mixed $html    Image.
	 * @param mixed $post_id Post.
	 * @return mixed
	 */
	public function productThumbnail( $html, $post_id = 0 ) {
		return $this->withoutPhotos( (int) $post_id ) ? '' : $html;
	}

	/**
	 * Whether these blocks include a Product block that shows the price and button.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 */
	private static function hasBuyBlock( array $blocks ): bool {
		foreach ( $blocks as $block ) {
			if ( 'invoiceninja/product' === ( $block['blockName'] ?? '' ) && in_array( (string) ( $block['attrs']['show'] ?? 'all' ), array( 'all', 'button' ), true ) ) {
				return true;
			}
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) && self::hasBuyBlock( $block['innerBlocks'] ) ) {
				return true;
			}
		}
		return false;
	}

	// ---------- Renderers ----------

	/**
	 * Products grid, with optional category chips and a sort menu. Both work through query
	 * args (?category=, ?sort=), so they work without JavaScript and pages cache like any
	 * other URL with a query.
	 *
	 * @param array<string, mixed> $a Attributes: columns, perPage, orderBy (title, price, date or custom), productOrder (product ids, for custom), showImage, imageLayout (top, left or right), noImage (letter, default or none), defaultImage (attachment id, for default), showPrice, showStock, showExcerpt, learnMore, imageLast (in the popup), showButton, showQuote, soldOut, showFilter, showSort, descriptor, categories (tag ids or slugs, in order), groupByCategory.
	 */
	public function products( array $a ): string {
		$a     = $a + array(
			'columns'         => 3,
			'perPage'         => 12,
			'orderBy'         => 'title',
			'productOrder'    => array(),
			'showImage'       => true,
			'imageLayout'     => 'top',
			'noImage'         => 'letter',
			'defaultImage'    => 0,
			'showPrice'       => true,
			'showStock'       => true,
			'showExcerpt'     => false,
			'learnMore'       => false,
			'imageLast'       => false,
			'showButton'      => true,
			'showQuote'       => true,
			'soldOut'         => 'show',
			'showFilter'      => true,
			'showSort'        => true,
			'descriptor'      => '',
			'categories'      => array(),
			'groupByCategory' => false,
		);
		$state = $this->placeholder();
		if ( null !== $state ) {
			return $state;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filter links, nothing changes.
		$only       = Categories::refs( $a['categories'] );
		$grouped    = (bool) $a['groupByCategory'];
		$shown      = $only || $grouped || $a['showFilter'] ? Categories::forShop( $only ) : array();
		$categories = $a['showFilter'] && count( $shown ) >= 2 ? $shown : array();
		$category   = isset( $_GET['category'] ) ? sanitize_title( wp_unslash( (string) $_GET['category'] ) ) : '';
		$category   = isset( $categories[ $category ] ) ? $category : '';
		$sort       = $a['showSort'] && isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( (string) $_GET['sort'] ) ) : '';
		$sort       = in_array( $sort, array( 'price-asc', 'price-desc' ), true ) ? $sort : '';
		// phpcs:enable
		$order = match ( $sort ) {
			'price-asc'  => array( 'meta_value_num', 'ASC', 'price' ),
			'price-desc' => array( 'meta_value_num', 'DESC', 'price' ),
			default      => array(
				'title' => array( 'title', 'ASC', '' ),
				'price' => array( 'meta_value_num', 'ASC', 'price' ),
				'date'  => array( 'date', 'DESC', '' ),
			)[ (string) $a['orderBy'] ] ?? array( 'title', 'ASC', '' ),
		};
		// A static front page pages with "page", not "paged".
		$paged = $grouped ? 1 : max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
		$args  = array(
			'post_type'      => ProductSync::POST_TYPE,
			'post_status'    => 'publish',
			'has_password'   => false,
			'posts_per_page' => $grouped ? self::GROUPED_MAX : max( 1, min( 100, (int) $a['perPage'] ) ),
			'paged'          => $paged,
			'orderby'        => '' !== $order[2] ? array(
				$order[0] => $order[1],
				'title'   => 'ASC',
			) : $order[0],
			'order'          => $order[1],
			'meta_key'       => $order[2], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- only when sorting by price.
			'no_found_rows'  => false,
		);
		if ( '' !== $category || $only ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- the shopper's category, or the ones the block chose.
				array(
					'taxonomy' => Categories::TAXONOMY,
					'field'    => 'slug',
					'terms'    => '' !== $category ? array( $category ) : array_map( 'strval', array_keys( $shown ) ),
				),
			);
		}
		if ( $only && ! $shown ) {
			$args['post__in'] = array( 0 ); // None of the chosen categories has products (any more): never the whole catalog instead.
		} elseif ( '' === $sort && 'custom' === (string) $a['orderBy'] ) {
			$args = $this->customOrder( $args, Categories::refs( $a['productOrder'], self::GROUPED_MAX ) );
		}
		$query = new \WP_Query( $args );
		$this->enqueue();
		$items  = '';
		$groups = array();
		$item   = function ( \WP_Post $post ) use ( $a ): string {
			$card = $this->card( $post, $a );
			return '' === $card ? '' : '<li class="invoiceninja-products__item">' . $card . '</li>';
		};
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			if ( ! $grouped ) {
				$items .= $item( $post );
				continue;
			}
			$terms = get_the_terms( $post, Categories::TAXONOMY );
			$slugs = array_intersect( is_array( $terms ) ? wp_list_pluck( $terms, 'slug' ) : array(), array_map( 'strval', array_keys( $shown ) ) );
			// A card for each category it's in, so each one's Learn more popup has its own id.
			foreach ( $slugs ? $slugs : array( '' ) as $slug ) {
				$card = $item( $post );
				if ( '' === $card ) {
					break;
				}
				$items          .= $card;
				$groups[ $slug ] = ( $groups[ $slug ] ?? '' ) . $card;
			}
		}
		$toolbar = $this->toolbar( array_map( static fn( array $row ): string => $row['name'], $categories ), $category, (bool) $a['showSort'], $sort );
		if ( '' !== $toolbar ) {
			wp_enqueue_script( self::CATALOG );
		}
		if ( '' === $items ) {
			if ( '' !== $category ) {
				return '<div class="invoiceninja-products" data-invoiceninja-store>' . $toolbar . '<p class="invoiceninja-empty">' . esc_html__( 'Nothing in this category right now.', 'invoiceninja' ) . '</p></div>';
			}
			return '<div class="invoiceninja-products invoiceninja-empty"><p>' . esc_html__( 'No products to show yet.', 'invoiceninja' ) . '</p>' . $this->emptyShopNote( (bool) $only ) . '</div>';
		}
		$columns = max( 1, min( 6, (int) $a['columns'] ) );
		$side    = $a['showImage'] && in_array( $a['imageLayout'], array( 'left', 'right' ), true );
		$grid    = static fn( string $cards ): string => '<ul class="invoiceninja-products__grid' . ( $side ? ' is-side' : '' ) . '" style="--invoiceninja-columns:' . $columns . '">' . $cards . '</ul>';
		$html    = '<div class="invoiceninja-products" data-invoiceninja-store>' . $toolbar;
		if ( $grouped ) {
			// The categories in their order, then products in none of them.
			foreach ( '' !== $category ? array( $category => $shown[ $category ] ) : $shown as $slug => $row ) {
				$html .= isset( $groups[ $slug ] ) ? $this->group( $row['name'], $row['description'], $grid( $groups[ $slug ] ) ) : '';
			}
			if ( isset( $groups[''] ) ) {
				$html .= $shown ? $this->group( __( 'More products', 'invoiceninja' ), '', $grid( $groups[''] ) ) : $grid( $groups[''] );
			}
			return $html . '</div>';
		}
		if ( '' !== $category ) {
			$html .= self::about( $shown[ $category ]['description'] );
		}
		$html .= $grid( $items );
		if ( $query->max_num_pages > 1 ) {
			$html .= '<nav class="invoiceninja-products__pages" aria-label="' . esc_attr__( 'Products pages', 'invoiceninja' ) . '">' . paginate_links(
				array(
					'total'   => (int) $query->max_num_pages,
					'current' => $paged,
				)
			) . '</nav>';
		}
		return $html . '</div>';
	}

	/**
	 * A block's own product order: the products it lists first, in that order, then the rest
	 * by name. WP_Query can't sort by a meta value's place in a list, so this finds the
	 * products first and pages through them in that order.
	 *
	 * @param array<string, mixed> $args  The shop's query.
	 * @param list<string>         $order Invoice Ninja product ids, in order.
	 * @return array<string, mixed>
	 */
	private function customOrder( array $args, array $order ): array {
		$all = get_posts(
			array(
				'fields'         => 'ids',
				'posts_per_page' => self::GROUPED_MAX,
				'paged'          => 1,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			) + $args
		);
		update_meta_cache( 'post', array_map( static fn( $post ): int => $post instanceof \WP_Post ? $post->ID : (int) $post, $all ) );
		$at    = array_flip( $order );
		$place = array();
		foreach ( $all as $i => $post ) {
			$post_id           = $post instanceof \WP_Post ? $post->ID : (int) $post;
			$product           = (string) get_post_meta( $post_id, 'product_id', true );
			$place[ $post_id ] = array( $at[ $product ] ?? count( $at ), $i );
		}
		uasort( $place, static fn( array $x, array $y ): int => $x <=> $y );
		$args['post__in'] = $place ? array_keys( $place ) : array( 0 );
		$args['orderby']  = 'post__in';
		unset( $args['order'], $args['meta_key'] );
		return $args;
	}

	/**
	 * One category in a shop grouped by category.
	 *
	 * @param string $name        Name.
	 * @param string $description Description, or ''.
	 * @param string $grid        Its products, already escaped.
	 */
	private function group( string $name, string $description, string $grid ): string {
		$id = wp_unique_id( 'invoiceninja-category-' );
		return '<section class="invoiceninja-products__group" aria-labelledby="' . esc_attr( $id ) . '"><h2 class="invoiceninja-products__group-title" id="' . esc_attr( $id ) . '">' . esc_html( $name ) . '</h2>'
			. self::about( $description ) . $grid . '</section>';
	}

	/**
	 * A category's description above its products.
	 *
	 * @param string $description Description (simple HTML allowed), or ''.
	 */
	private static function about( string $description ): string {
		return '' === $description ? '' : '<div class="invoiceninja-products__about">' . wp_kses_post( wpautop( $description ) ) . '</div>';
	}

	/**
	 * What admins (only) see on an empty shop: where products come from.
	 *
	 * @param bool $chosen Whether the block shows only some categories.
	 */
	private function emptyShopNote( bool $chosen ): string {
		if ( ! current_user_can( \InvoiceNinja\Core\Capabilities::MANAGE ) ) {
			return '';
		}
		if ( $chosen ) {
			return '<div class="invoiceninja-notice invoiceninja-notice--admin"><strong>' . esc_html__( 'Only you can see this.', 'invoiceninja' ) . '</strong> '
				. esc_html__( 'None of the categories chosen in this block has products on the site. Check the block’s Categories settings, and the product tags in Invoice Ninja.', 'invoiceninja' ) . '</div>';
		}
		return '<div class="invoiceninja-notice invoiceninja-notice--admin"><strong>' . esc_html__( 'Only you can see this.', 'invoiceninja' ) . '</strong> '
			. esc_html__( 'Products come from Invoice Ninja. Add products there, then sync them here.', 'invoiceninja' )
			. ' <a href="' . esc_url( admin_url( 'admin.php?page=invoiceninja-status' ) ) . '">' . esc_html__( 'Open Status', 'invoiceninja' ) . '</a></div>';
	}

	/**
	 * The category chips and sort menu: one GET form, so both work without JavaScript
	 * (store/catalog.js submits the menu on change and drops empty query args).
	 *
	 * @param array<string, string> $categories Slug => name (none: no chips).
	 * @param string                $current    Chosen category slug.
	 * @param bool                  $show_sort  Show the sort menu.
	 * @param string                $sort       Chosen sort.
	 */
	private function toolbar( array $categories, string $current, bool $show_sort, string $sort ): string {
		if ( ! $categories && ! $show_sort ) {
			return '';
		}
		[ $action, $keep ] = self::shopBase();
		$uid               = 'invoiceninja-shop-' . wp_rand( 1000, 9999 );
		// In the editor's preview it's only a picture: a click mustn't navigate the editor.
		$preview = defined( 'REST_REQUEST' ) && REST_REQUEST;
		$html    = '<form class="invoiceninja-shop__toolbar" method="get" action="' . esc_url( $action ) . '" data-invoiceninja-shop' . ( $preview ? ' inert' : '' ) . '>';
		foreach ( $keep as $key => $value ) {
			$html .= '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
		}
		if ( $categories ) {
			// Before the chips: a chip's own value comes later in the query and wins.
			$html .= '' !== $current ? '<input type="hidden" name="category" value="' . esc_attr( $current ) . '">' : '';
			$html .= '<div class="invoiceninja-shop__chips" role="group" aria-label="' . esc_attr__( 'Category', 'invoiceninja' ) . '">';
			foreach ( array( '' => __( 'All', 'invoiceninja' ) ) + $categories as $slug => $name ) {
				$html .= '<button type="submit" class="invoiceninja-shop__chip" name="category" value="' . esc_attr( (string) $slug ) . '" aria-pressed="' . ( (string) $slug === $current ? 'true' : 'false' ) . '">' . esc_html( $name ) . '</button>';
			}
			$html .= '</div>';
		}
		if ( $show_sort ) {
			$options = array(
				''           => __( 'Featured', 'invoiceninja' ),
				'price-asc'  => __( 'Price, low to high', 'invoiceninja' ),
				'price-desc' => __( 'Price, high to low', 'invoiceninja' ),
			);
			$html   .= '<p class="invoiceninja-shop__sort"><label for="' . esc_attr( $uid ) . '-sort">' . esc_html__( 'Sort', 'invoiceninja' ) . '</label> <select id="' . esc_attr( $uid ) . '-sort" name="sort">';
			foreach ( $options as $value => $label ) {
				$html .= '<option value="' . esc_attr( $value ) . '"' . selected( $value, $sort, false ) . '>' . esc_html( $label ) . '</option>';
			}
			$html .= '</select> <button type="submit" class="wp-element-button invoiceninja-shop__apply" data-invoiceninja-apply>' . esc_html__( 'Apply', 'invoiceninja' ) . '</button></p>';
		}
		return $html . '</form>';
	}

	/**
	 * The shop's own address for the filter form: this page without paging, and the query
	 * args to keep (a GET form replaces the action's query string, e.g. ?page_id= on plain permalinks).
	 *
	 * @return array{0: string, 1: array<string, string>}
	 */
	private static function shopBase(): array {
		$uri   = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '/';
		$path  = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$path  = (string) preg_replace( '#/page/\d+/?$#', '/', '' !== $path ? $path : '/' );
		$query = array();
		wp_parse_str( (string) wp_parse_url( $uri, PHP_URL_QUERY ), $query );
		$keep = array();
		foreach ( $query as $key => $value ) {
			if ( is_string( $key ) && is_scalar( $value ) && ! in_array( $key, array( 'category', 'sort', 'paged', 'page' ), true ) ) {
				$keep[ sanitize_key( $key ) ] = sanitize_text_field( (string) $value );
			}
		}
		$home = (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) . '://' . (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$port = wp_parse_url( home_url(), PHP_URL_PORT );
		return array( $home . ( $port ? ':' . (int) $port : '' ) . $path, $keep );
	}

	/**
	 * One product card in the grid.
	 *
	 * @param \WP_Post             $post Post.
	 * @param array<string, mixed> $a    Attributes.
	 */
	private function card( \WP_Post $post, array $a ): string {
		$id   = (string) get_post_meta( $post->ID, 'product_id', true );
		$info = $this->plugin->cart->product( $id );
		if ( null === $info ) {
			return '';
		}
		$sold_out = $info['max'] < 1;
		if ( $sold_out && 'hide' === $a['soldOut'] ) {
			return '';
		}
		$link  = (string) get_permalink( $post );
		$title = wp_strip_all_tags( get_the_title( $post ) );
		$left  = $this->stockLeft( $info );
		$html  = '';
		$media = '';
		$badge = false;
		$side  = in_array( $a['imageLayout'], array( 'left', 'right' ), true ) ? (string) $a['imageLayout'] : '';
		// With Learn more on, the image, name and description open the popup too. The links still
		// lead to the product's page: without JavaScript, in a new tab, and for search engines.
		$about             = wp_unique_id( 'invoiceninja-about-' );
		[ $more, $dialog ] = $a['learnMore'] ? $this->details( $post->ID, $title, $about, false, (bool) $a['imageLast'] ) : array( '', '' );
		$opens             = '' !== $dialog ? ' data-about="' . esc_attr( $about ) . '"' : '';
		$image             = $a['showImage'] ? $this->cardImage( $post->ID, $a, '' !== $side ) : '';
		if ( $a['showImage'] && ( '' !== $image || 'none' !== $a['noImage'] ) ) {
			// The badge repeats the stock line, which stays for screen readers (this link is hidden from them).
			$note  = $sold_out ? __( 'Sold out', 'invoiceninja' ) : ( null !== $left && $a['showStock'] ? $this->onlyLeft( $left ) : '' );
			$badge = '' !== $note;
			$media = '<a class="invoiceninja-card__media" href="' . esc_url( $link ) . '" tabindex="-1" aria-hidden="true"' . $opens . '>'
				. ( '' !== $image ? $image : '<span class="invoiceninja-card__noimage">' . esc_html( mb_substr( $title, 0, 1 ) ) . '</span>' )
				. ( $badge ? '<span class="invoiceninja-badge' . ( $sold_out ? '' : ' is-low' ) . '">' . esc_html( $note ) . '</span>' : '' ) . '</a>';
		}
		$html      .= '<h3 class="invoiceninja-card__title"><a href="' . esc_url( $link ) . '"' . ( '' !== $opens ? $opens . ' aria-haspopup="dialog"' : '' ) . '>' . esc_html( $title ) . '</a></h3>';
		$descriptor = $this->descriptor( $post->ID, (string) $a['descriptor'] );
		if ( '' !== $descriptor ) {
			$html .= '<p class="invoiceninja-card__descriptor">' . esc_html( $descriptor ) . '</p>';
		}
		if ( $a['showPrice'] || $a['showStock'] ) {
			$stock = $a['showStock'] ? $this->stockText( $info ) : '';
			if ( $badge && '' !== $stock ) {
				$stock = '<span class="invoiceninja-sr">' . $stock . '</span>';
			}
			$html .= '<p class="invoiceninja-card__meta">'
				. ( $a['showPrice'] ? '<span class="invoiceninja-price">' . esc_html( $this->plugin->statics->money( $info['price'] ) ) . '</span>' : '' )
				. $stock . '</p>';
		}
		if ( $a['showExcerpt'] ) {
			$html .= '<p class="invoiceninja-card__excerpt"' . $opens . '>' . esc_html( wp_trim_words( $info['notes'], 20 ) ) . '</p>';
		}
		if ( '' !== $dialog ) {
			$html .= '<p class="invoiceninja-card__more">' . $more . '</p>' . $dialog;
		}
		// Beside the text, the image is small; the buttons keep the card's whole width.
		$html = '' !== $media && '' !== $side ? '<div class="invoiceninja-card__row is-' . $side . '">' . $media . '<div class="invoiceninja-card__text">' . $html . '</div></div>' : $media . $html;
		if ( $a['showButton'] ) {
			$html .= $this->button( $id, $info, false );
		}
		if ( $a['showQuote'] ) {
			$html .= $this->quoteButton( $id, $info, (bool) $a['showButton'] );
		}
		return '<article class="invoiceninja-card' . ( '' !== $opens ? ' is-about' : '' ) . '">' . $html . '</article>';
	}

	/**
	 * A card's image: the product's first photo, or the block's own image for products without
	 * one. '' when there is neither.
	 *
	 * @param int                  $post_id Product post.
	 * @param array<string, mixed> $a       Attributes.
	 * @param bool                 $small   Beside the text rather than above it.
	 */
	private function cardImage( int $post_id, array $a, bool $small ): string {
		$photos = $this->photos( $post_id, true );
		$ids    = array( $photos[0] ?? 0, 'default' === $a['noImage'] ? (int) $a['defaultImage'] : 0 );
		foreach ( array_filter( $ids ) as $id ) {
			$image = (string) wp_get_attachment_image(
				$id,
				$small ? 'medium' : 'medium_large',
				false,
				array(
					'class'   => 'invoiceninja-card__image',
					'alt'     => '',
					'loading' => 'lazy',
					'sizes'   => $small ? '8rem' : '(max-width: 480px) 50vw, (max-width: 781px) 50vw, 33vw',
				)
			);
			if ( '' !== $image ) {
				return $image;
			}
		}
		return '';
	}

	/**
	 * The settings of the Products block on a page, so a quote form can list products the way
	 * that shop does. Empty when the page has no such block.
	 *
	 * @param int $page_id A published page, or 0 for the plugin's own Shop page (Settings > Store).
	 * @return array<string, mixed>
	 */
	public function shopBlock( int $page_id = 0 ): array {
		$id   = $page_id > 0 && 'publish' === get_post_status( $page_id ) ? $page_id : (int) $this->plugin->options->setting( 'pages.shop' );
		$page = $id > 0 ? get_post( $id ) : null;
		return $page instanceof \WP_Post ? ( self::productsBlock( parse_blocks( $page->post_content ) ) ?? array() ) : array();
	}

	/**
	 * The first Products block among these, also inside other blocks and synced patterns.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @param int                              $depth  How many synced patterns deep.
	 * @return array<string, mixed>|null Its attributes.
	 */
	private static function productsBlock( array $blocks, int $depth = 0 ): ?array {
		foreach ( $blocks as $block ) {
			$name  = (string) ( $block['blockName'] ?? '' );
			$attrs = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();
			if ( 'invoiceninja/products' === $name ) {
				return $attrs;
			}
			$inner = is_array( $block['innerBlocks'] ?? null ) ? $block['innerBlocks'] : array();
			if ( 'core/block' === $name && $depth < 3 && ! empty( $attrs['ref'] ) ) {
				$pattern = get_post( (int) $attrs['ref'] );
				$inner   = $pattern instanceof \WP_Post && 'wp_block' === $pattern->post_type ? parse_blocks( $pattern->post_content ) : array();
				$found   = self::productsBlock( $inner, $depth + 1 );
			} else {
				$found = self::productsBlock( $inner, $depth );
			}
			if ( null !== $found ) {
				return $found;
			}
		}
		return null;
	}

	/**
	 * A product's "Learn more" button and the popup it opens (store.js), in the quote form and
	 * on shop cards: its photos and whole description. Two empty strings when there is
	 * nothing to show beyond the name.
	 *
	 * @param int    $post_id Product post.
	 * @param string $title   Product name.
	 * @param string $id      Dialog id.
	 * @param bool   $icon    A small "i" button instead of the words.
	 * @param bool   $last    The product's own image after its other photos, not before them.
	 * @return array{0: string, 1: string}
	 */
	public function details( int $post_id, string $title, string $id, bool $icon, bool $last = false ): array {
		$text   = trim( wp_kses_post( strip_shortcodes( (string) get_post_field( 'post_content', $post_id ) ) ) );
		$photos = $this->photos( $post_id, false, $last );
		$image  = count( $photos ) > 1 ? $this->gallery( $post_id, $title, $photos, true ) : '';
		if ( 1 === count( $photos ) ) {
			$image = (string) wp_get_attachment_image(
				$photos[0],
				'medium_large',
				false,
				array(
					'class'   => 'invoiceninja-about__image',
					'loading' => 'lazy',
					'alt'     => '',
				)
			);
			$image = '' === $image ? '' : '<div class="invoiceninja-about__photo" data-invoiceninja-gallery>' . $image . $this->enlarge( $photos[0], $title ) . '</div>';
		}
		if ( '' === $text && '' === $image ) {
			return array( '', '' );
		}
		return array(
			'<button type="button" class="' . ( $icon ? 'invoiceninja-about__icon' : 'invoiceninja-linkbutton invoiceninja-about__open' ) . '" aria-haspopup="dialog" data-about="' . esc_attr( $id ) . '">'
				. ( $icon ? '<span class="invoiceninja-about__i" aria-hidden="true">i</span><span class="invoiceninja-sr">' . esc_html__( 'Learn more', 'invoiceninja' ) . '</span>' : esc_html__( 'Learn more', 'invoiceninja' ) ) . '<span class="invoiceninja-sr"> ' . esc_html( $title ) . '</span></button>',
			'<dialog class="invoiceninja-about" id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $id . '-title' ) . '">'
				. '<h3 class="invoiceninja-about__title" tabindex="-1" autofocus id="' . esc_attr( $id . '-title' ) . '">' . esc_html( $title ) . '</h3>'
				. $image . '<div class="invoiceninja-about__text">' . self::withVideos( $text ) . '</div>'
				. '<p class="invoiceninja-actions"><button type="button" class="wp-element-button" data-about-close>' . esc_html__( 'Close', 'invoiceninja' ) . '</button></p></dialog>',
		);
	}

	/**
	 * A description in a popup. A video's address on a line of its own becomes a player, as on
	 * the product's page; it only loads once the popup is open.
	 *
	 * @param string $text Description, already safe HTML.
	 */
	private static function withVideos( string $text ): string {
		$embed = $GLOBALS['wp_embed'] ?? null;
		if ( ! $embed instanceof \WP_Embed || ! preg_match( '#^\s*(<p>)?\s*https?://\S+\s*(</p>)?\s*$#m', $text ) ) {
			return wpautop( $text );
		}
		self::$describing = true;
		$html             = do_shortcode( wpautop( $embed->autoembed( $text ) ) ); // WordPress plays a video file through its own shortcode.
		self::$describing = false;
		return (string) preg_replace( '#<iframe (?![^>]*\sloading=)#i', '<iframe loading="lazy" ', $html );
	}

	/**
	 * The player for a PeerTube video or playlist in a product's description. WordPress only
	 * trusts the video sites on its own list, and shows any other in a frame too restricted for
	 * PeerTube's player to start. This one has the permissions PeerTube's own embed code asks for.
	 *
	 * @param array<int, string> $found Address parts: server, playlist or not, id.
	 * @param mixed              $attr  Size (the player fills the width instead).
	 * @param string             $url   The whole address.
	 * @return string|false False leaves the address to WordPress.
	 */
	public static function peertube( array $found, $attr, string $url ) {
		if ( ! self::$describing && ProductSync::POST_TYPE !== get_post_type() ) {
			return false;
		}
		// "Start at" and "stop at", as PeerTube's Share button adds them (90 or 1m30s).
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$times = array_filter(
			array_intersect_key( $query, array_flip( array( 'start', 'stop' ) ) ),
			static fn( $time ): bool => is_string( $time ) && 1 === preg_match( '/^[0-9hms]+$/', $time )
		);
		return '<iframe class="invoiceninja-video" src="' . esc_url( add_query_arg( $times, $found[1] . ( '' !== $found[2] ? '/video-playlists/embed/' : '/videos/embed/' ) . $found[3] ) ) . '"'
			. ' title="' . esc_attr__( 'Video', 'invoiceninja' ) . '" width="560" height="315" loading="lazy" sandbox="allow-same-origin allow-scripts allow-popups allow-forms" allow="fullscreen" allowfullscreen></iframe>';
	}

	/**
	 * The product custom field chosen as its short descriptor, or ''.
	 *
	 * @param int    $post_id Post.
	 * @param string $field   custom_value1 to custom_value4, or '' for none.
	 */
	private function descriptor( int $post_id, string $field ): string {
		if ( ! in_array( $field, self::DESCRIPTOR_FIELDS, true ) ) {
			return '';
		}
		return trim( wp_strip_all_tags( (string) get_post_meta( $post_id, $field, true ) ) );
	}

	/**
	 * The product's photos: its featured image, then the photos synced from its documents. Those
	 * whose file name starts with a number (1-logo.png, 2-screenshot.png) come first, in that
	 * order, since documents can't be put in order in Invoice Ninja.
	 *
	 * @param int  $post_id    Post.
	 * @param bool $first_only Only the first one (a card's image).
	 * @param bool $image_last The featured image after the others.
	 * @return list<int> Attachment ids.
	 */
	private function photos( int $post_id, bool $first_only = false, bool $image_last = false ): array {
		$ids   = array();
		$thumb = (int) get_post_thumbnail_id( $post_id );
		if ( $thumb > 0 ) {
			$ids[] = $thumb;
			if ( $first_only ) {
				return $ids; // A card needs one image: skip checking the gallery.
			}
		}
		$gallery = get_post_meta( $post_id, ProductSync::GALLERY_META, true );
		$gallery = is_array( $gallery ) ? $gallery : array();
		if ( ! $first_only ) {
			// One query for them all rather than a few each: a shop with popups shows every product's photos.
			_prime_post_caches( array_filter( array_map( 'intval', array_column( $gallery, 'attachment' ) ) ), false, true );
		}
		$found = array();
		foreach ( $gallery as $row ) {
			$attachment = is_array( $row ) ? (int) ( $row['attachment'] ?? 0 ) : 0;
			if ( $attachment > 0 && ! in_array( $attachment, $ids, true ) && 'attachment' === get_post_type( $attachment ) ) {
				$found[] = $attachment;
			}
		}
		// The title is the document's name without its extension. PHP's sort keeps equal ones in place.
		$number = static fn( int $attachment ): ?int => 1 === preg_match( '/^\s*(\d+)/', (string) get_post_field( 'post_title', $attachment ), $m ) ? (int) $m[1] : null;
		usort( $found, static fn( int $a, int $b ): int => array( null === $number( $a ), (int) $number( $a ) ) <=> array( null === $number( $b ), (int) $number( $b ) ) );
		$ids    = $image_last ? array_merge( $found, $ids ) : array_merge( $ids, $found );
		return $first_only ? array_slice( $ids, 0, 1 ) : $ids;
	}

	/**
	 * How many are left when stock is tracked and low, else null. Stock, not the per-order
	 * limit: a product limited to 2 per order isn't "only 2 left".
	 *
	 * @param array<string, mixed> $info Product info from the cart.
	 */
	private function stockLeft( array $info ): ?int {
		if ( $info['max'] < 1 || ! $this->plugin->cart->tracksStock() ) {
			return null;
		}
		$stock = (int) get_post_meta( (int) $info['post_id'], 'in_stock_quantity', true );
		return $stock > 0 && $stock < self::LOW_STOCK ? $stock : null;
	}

	/**
	 * "Only N left".
	 *
	 * @param int $left Number left.
	 */
	private function onlyLeft( int $left ): string {
		/* translators: %d: number left */
		return sprintf( _n( 'Only %d left', 'Only %d left', $left, 'invoiceninja' ), $left );
	}

	/**
	 * Stock note: sold out, or only a few left.
	 *
	 * @param array<string, mixed> $info Product info from the cart.
	 */
	private function stockText( array $info ): string {
		if ( ! $this->plugin->cart->tracksStock() ) {
			return '';
		}
		if ( $info['max'] < 1 ) {
			return ' <span class="invoiceninja-stock is-out">' . esc_html__( 'Sold out', 'invoiceninja' ) . '</span>';
		}
		$left = $this->stockLeft( $info );
		return null !== $left ? ' <span class="invoiceninja-stock is-low">' . esc_html( $this->onlyLeft( $left ) ) . '</span>' : '';
	}

	/**
	 * Add to cart (or Buy now) button, with an optional quantity field. With the field and
	 * the default label, the button shows the price for that quantity (price times quantity,
	 * as the cart works it out; tax isn't added here).
	 *
	 * @param string               $id       Invoice Ninja product id.
	 * @param array<string, mixed> $info     Product info.
	 * @param bool                 $quantity Show a quantity field.
	 * @param string               $label    Label override.
	 */
	private function button( string $id, array $info, bool $quantity, string $label = '' ): string {
		$mode = (string) $this->plugin->options->setting( 'store.mode' );
		if ( 'off' === $mode || ! self::enabled() ) {
			return '';
		}
		if ( $info['max'] < 1 ) {
			return '<p class="invoiceninja-add"><button type="button" class="wp-element-button invoiceninja-add__button" disabled>' . esc_html__( 'Sold out', 'invoiceninja' ) . '</button></p>';
		}
		$custom = '' !== $label;
		$label  = $custom ? $label : ( 'buy_now' === $mode ? __( 'Buy now', 'invoiceninja' ) : __( 'Add to cart', 'invoiceninja' ) );
		$field  = '';
		$text   = esc_html( $label );
		if ( $quantity && 'buy_now' !== $mode ) {
			$field_id = 'invoiceninja-qty-' . sanitize_html_class( $id ) . '-' . wp_rand( 100, 999 );
			$max      = (int) $info['max'];
			// The − and + are input buttons (store.js takes the form's first <button> for the
			// submit button) and appear with catalog.js; without it the number field works alone.
			$step  = static fn( int $by, string $glyph, string $name ): string => '<input type="button" class="invoiceninja-qty__step" value="' . esc_attr( $glyph ) . '" aria-label="' . esc_attr( $name ) . '" aria-controls="' . esc_attr( $field_id ) . '" data-invoiceninja-step="' . $by . '"' . ( -1 === $by || 1 === $max ? ' disabled' : '' ) . ' hidden>';
			$field = '<div class="invoiceninja-add__qty"><label for="' . esc_attr( $field_id ) . '">' . esc_html__( 'Quantity', 'invoiceninja' ) . '</label><span class="invoiceninja-qty">'
				. $step( -1, '−', __( 'Decrease quantity', 'invoiceninja' ) )
				. '<input id="' . esc_attr( $field_id ) . '" type="number" min="1" max="' . $max . '" value="1" inputmode="numeric" data-invoiceninja-qty>'
				. $step( 1, '+', __( 'Increase quantity', 'invoiceninja' ) ) . '</span></div>';
			if ( ! $custom ) {
				$text .= '<span class="invoiceninja-add__sep" aria-hidden="true"> · </span><span class="invoiceninja-add__total" data-invoiceninja-total="' . esc_attr( (string) $info['price'] ) . '">'
					. esc_html( $this->plugin->statics->money( $info['price'] ) ) . '</span>';
				wp_enqueue_script( self::CATALOG );
			}
		}
		return '<form class="invoiceninja-add" data-invoiceninja-add="' . esc_attr( $id ) . '" data-title="' . esc_attr( $info['title'] ) . '">' . $field
			. '<button type="submit" class="wp-element-button invoiceninja-add__button">' . $text . '</button></form>';
	}

	/**
	 * "Request quote": a link to the Quote Request Form with this product already chosen, when
	 * Settings > Store has a page for it.
	 *
	 * @param string               $id   Invoice Ninja product id.
	 * @param array<string, mixed> $info Product info.
	 * @param bool                 $buy  Whether the buy button is shown too: then this one is the quieter of the two.
	 */
	private function quoteButton( string $id, array $info, bool $buy ): string {
		$page = $this->quotePage();
		if ( '' === $page ) {
			return '';
		}
		$buy = $buy && self::enabled() && 'off' !== $this->plugin->options->setting( 'store.mode' );
		return '<p class="invoiceninja-ask"><a class="wp-element-button invoiceninja-ask__button' . ( $buy ? ' invoiceninja-secondary' : '' ) . '" rel="nofollow" href="' . esc_url( add_query_arg( self::QUOTE_ARG, rawurlencode( $id ), $page ) ) . '">'
			. esc_html__( 'Request quote', 'invoiceninja' ) . '<span class="invoiceninja-sr"> ' . esc_html( (string) $info['title'] ) . '</span></a></p>';
	}

	/**
	 * One product: price, stock, Add to cart and Request quote (variations show only the price,
	 * the stock or the photos).
	 *
	 * @param array<string, mixed> $a productId, show (all, price, stock, button, gallery), quantity, descriptor, showQuote; and showPrice, showStock, showButton to leave those out of "all".
	 */
	public function product( array $a ): string {
		$id = ProductSync::cleanId( (string) ( $a['productId'] ?? '' ) );
		if ( '' === $id && is_singular( ProductSync::POST_TYPE ) ) {
			$id = (string) get_post_meta( (int) get_the_ID(), 'product_id', true );
		}
		$show = (string) ( $a['show'] ?? 'all' );
		$with = static fn( string $part ): bool => 'all' !== $show || (bool) ( $a[ $part ] ?? true );
		if ( 'gallery' === $show ) {
			// Photos need no price: a product that can't be bought (a draft being previewed,
			// a negative price) still shows them, like the featured image did.
			$mapped  = '' !== $id ? $this->plugin->mapping->find( 'product', $id ) : null;
			$post_id = is_array( $mapped ) ? (int) $mapped['wp_id'] : ( is_singular( ProductSync::POST_TYPE ) ? (int) get_the_ID() : 0 );
			// A product hidden from the site shows only to those who can edit it (a preview).
			if ( $post_id > 0 && ( 'publish' === get_post_status( $post_id ) || current_user_can( 'edit_post', $post_id ) ) ) {
				return $this->gallery( $post_id, wp_strip_all_tags( get_the_title( $post_id ) ), $this->photos( $post_id ) );
			}
		}
		$info = '' !== $id ? $this->plugin->cart->product( $id ) : null;
		if ( null === $info ) {
			return current_user_can( 'edit_posts' ) ? '<p class="invoiceninja-empty">' . esc_html__( 'Choose a product in the block settings.', 'invoiceninja' ) . '</p>' : '';
		}
		$this->enqueue();
		$html = '';
		if ( in_array( $show, array( 'all', 'price' ), true ) && $with( 'showPrice' ) ) {
			$html .= '<span class="invoiceninja-price">' . esc_html( $this->plugin->statics->money( $info['price'] ) ) . '</span>';
		}
		if ( in_array( $show, array( 'all', 'stock' ), true ) && $with( 'showStock' ) ) {
			$html .= $this->stockText( $info );
		}
		if ( 'price' === $show || 'stock' === $show ) {
			return '<span class="invoiceninja-product invoiceninja-product--' . esc_attr( $show ) . '">' . $html . '</span>';
		}
		$descriptor = 'all' === $show ? $this->descriptor( (int) $info['post_id'], (string) ( $a['descriptor'] ?? '' ) ) : '';
		$out        = ( '' !== $descriptor ? '<p class="invoiceninja-product__descriptor">' . esc_html( $descriptor ) . '</p>' : '' )
			. ( '' !== $html ? '<p class="invoiceninja-product__meta">' . $html . '</p>' : '' );
		if ( in_array( $show, array( 'all', 'button' ), true ) ) {
			$out .= $with( 'showButton' ) ? $this->button( $id, $info, (bool) ( $a['quantity'] ?? true ) ) : '';
			$out .= ( $a['showQuote'] ?? true ) ? $this->quoteButton( $id, $info, $with( 'showButton' ) ) : '';
		}
		return '' === $out ? '' : '<div class="invoiceninja-product" data-invoiceninja-store>' . $out . '</div>';
	}

	/**
	 * The button over a photo that opens it full size (store/catalog.js, which also shows the button).
	 *
	 * @param int    $attachment Photo.
	 * @param string $alt        Its alt text.
	 */
	private function enlarge( int $attachment, string $alt ): string {
		$full = self::fullSize( $attachment );
		if ( '' === $full ) {
			return '';
		}
		wp_enqueue_script( self::CATALOG );
		return '<button type="button" class="invoiceninja-gallery__enlarge" aria-haspopup="dialog" aria-label="' . esc_attr__( 'Enlarge photo', 'invoiceninja' ) . '"' . $full . ' data-alt="' . esc_attr( $alt ) . '" hidden>'
			. '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.5 15.5 21 21M10.5 7.5v6M7.5 10.5h6"/></svg></button>';
	}

	/**
	 * Attributes with a photo's full-size address and dimensions, or '' when it has none.
	 *
	 * @param int $attachment Photo.
	 */
	private static function fullSize( int $attachment ): string {
		$full = wp_get_attachment_image_src( $attachment, 'full' );
		return is_array( $full ) ? ' data-full="' . esc_url( (string) $full[0] ) . '" data-width="' . (int) $full[1] . '" data-height="' . (int) $full[2] . '"' : '';
	}

	/**
	 * The product's photos: the main one, and thumbnails that switch it (store/catalog.js).
	 *
	 * @param int       $post_id Post.
	 * @param string    $title   Product name, for alt text.
	 * @param list<int> $photos  Attachment ids, from photos().
	 * @param bool      $popup   In a popup, which starts closed: nothing loads until it opens.
	 */
	private function gallery( int $post_id, string $title, array $photos, bool $popup = false ): string {
		if ( ! $photos ) {
			return '';
		}
		$this->enqueue();
		$count = count( $photos );
		$uid   = wp_unique_id( 'invoiceninja-photo-' . $post_id . '-' );
		$alt   = static function ( int $attachment, int $n ) use ( $title, $count ): string {
			$own = trim( (string) get_post_meta( $attachment, '_wp_attachment_image_alt', true ) );
			if ( '' !== $own ) {
				return $own;
			}
			/* translators: 1: product name, 2: photo number, 3: number of photos */
			return 1 === $count ? $title : sprintf( __( '%1$s, photo %2$d of %3$d', 'invoiceninja' ), $title, $n, $count );
		};
		$sizes = $popup ? '(max-width: 600px) 100vw, 33rem' : '(max-width: 781px) 100vw, 50vw';
		$html  = '<div class="invoiceninja-gallery" data-invoiceninja-gallery><div class="invoiceninja-gallery__main">'
			. wp_get_attachment_image(
				$photos[0],
				'large',
				false,
				array(
					'id'            => $uid,
					'class'         => 'invoiceninja-gallery__image',
					'alt'           => $alt( $photos[0], 1 ),
					'sizes'         => $sizes,
					'loading'       => $popup ? 'lazy' : false,
					'fetchpriority' => $popup ? 'auto' : 'high',
				)
			) . $this->enlarge( $photos[0], $alt( $photos[0], 1 ) ) . '</div>';
		if ( $count > 1 ) {
			wp_enqueue_script( self::CATALOG );
			$html .= '<ul class="invoiceninja-gallery__thumbs" aria-label="' . esc_attr__( 'Photos', 'invoiceninja' ) . '">';
			foreach ( $photos as $i => $attachment ) {
				$large = wp_get_attachment_image_src( $attachment, 'large' );
				$html .= '<li><button type="button" class="invoiceninja-gallery__thumb" aria-controls="' . esc_attr( $uid ) . '" aria-pressed="' . ( 0 === $i ? 'true' : 'false' ) . '"'
					/* translators: 1: photo number, 2: number of photos */
					. ' aria-label="' . esc_attr( sprintf( __( 'Show photo %1$d of %2$d', 'invoiceninja' ), $i + 1, $count ) ) . '"'
					. ' data-src="' . esc_url( is_array( $large ) ? (string) $large[0] : '' ) . '"'
					. ' data-srcset="' . esc_attr( (string) wp_get_attachment_image_srcset( $attachment, 'large' ) ) . '"'
					. ' data-alt="' . esc_attr( $alt( $attachment, $i + 1 ) ) . '"' . self::fullSize( $attachment ) . '>'
					. wp_get_attachment_image(
						$attachment,
						'thumbnail',
						false,
						array(
							'alt'     => '',
							'loading' => 'lazy',
						)
					) . '</button></li>';
			}
			$html .= '</ul>';
		}
		return $html . '</div>';
	}

	/**
	 * Add to Cart button on its own.
	 *
	 * @param array<string, mixed> $a productId, label, quantity.
	 */
	public function addToCart( array $a ): string {
		$id   = ProductSync::cleanId( (string) ( $a['productId'] ?? '' ) );
		$info = '' !== $id ? $this->plugin->cart->product( $id ) : null;
		if ( null === $info ) {
			return current_user_can( 'edit_posts' ) ? '<p class="invoiceninja-empty">' . esc_html__( 'Choose a product in the block settings.', 'invoiceninja' ) . '</p>' : '';
		}
		$this->enqueue();
		return '<div class="invoiceninja-product" data-invoiceninja-store>' . $this->button( $id, $info, (bool) ( $a['quantity'] ?? false ), sanitize_text_field( (string) ( $a['label'] ?? '' ) ) ) . '</div>';
	}

	/**
	 * Mini Cart: a button with the count (from a readable cookie) and a panel filled from REST.
	 *
	 * @param array<string, mixed> $a label.
	 */
	public function miniCart( array $a ): string {
		if ( 'off' === $this->plugin->options->setting( 'store.mode' ) || ! self::enabled() ) {
			return '';
		}
		$this->enqueue();
		$label = sanitize_text_field( (string) ( $a['label'] ?? '' ) );
		$cart  = $this->pageUrl( 'checkout' );
		// A link to the cart page without JavaScript; store.js makes it the drawer's button.
		$open = '' !== $cart ? '<a class="invoiceninja-minicart__button" href="' . esc_url( $cart ) . '">' : '<button type="button" class="invoiceninja-minicart__button" aria-expanded="false" aria-haspopup="dialog">';
		return '<div class="invoiceninja-minicart" data-invoiceninja-minicart data-invoiceninja-store>'
			. $open
			. '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 7h14l-1.2 11.2a2 2 0 0 1-2 1.8H8.2a2 2 0 0 1-2-1.8z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg>'
			. '<span class="invoiceninja-minicart__label">' . esc_html( '' !== $label ? $label : __( 'Cart', 'invoiceninja' ) ) . '</span>'
			. '<span class="invoiceninja-minicart__count" data-invoiceninja-count hidden></span>' . ( '' !== $cart ? '</a>' : '</button>' )
			. '<div class="invoiceninja-minicart__panel" role="dialog" aria-label="' . esc_attr__( 'Your cart', 'invoiceninja' ) . '" hidden></div></div>';
	}

	/**
	 * Checkout: the cart, the buyer's details, the email code and the result, in steps.
	 *
	 * @param array<string, mixed> $a Unused.
	 */
	public function checkout( array $a ): string {
		unset( $a );
		if ( ! self::enabled() ) {
			return current_user_can( \InvoiceNinja\Core\Capabilities::MANAGE ) ? '<div class="invoiceninja-notice invoiceninja-notice--admin"><strong>' . esc_html__( 'Only you can see this.', 'invoiceninja' ) . '</strong> ' . esc_html__( 'WooCommerce runs your store, so this checkout is hidden. Customers check out with WooCommerce.', 'invoiceninja' ) . '</div>' : '';
		}
		$state = $this->placeholder();
		if ( null !== $state ) {
			return $state;
		}
		$this->enqueue();
		$reason = $this->plugin->checkout->unavailable();
		$admin  = '';
		if ( null !== $reason && current_user_can( \InvoiceNinja\Core\Capabilities::MANAGE ) ) {
			$admin = '<div class="invoiceninja-notice invoiceninja-notice--admin"><strong>' . esc_html__( 'Only you can see this.', 'invoiceninja' ) . '</strong> ' . esc_html( $this->adminReason() ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=invoiceninja-status' ) ) . '">' . esc_html__( 'Open Status', 'invoiceninja' ) . '</a></div>';
		}
		if ( current_user_can( \InvoiceNinja\Core\Capabilities::MANAGE ) && empty( $this->plugin->state->get()['gateways'] ) && 'connected' === $this->plugin->state->get()['status'] ) {
			$admin .= '<div class="invoiceninja-notice invoiceninja-notice--admin"><strong>' . esc_html__( 'Only you can see this.', 'invoiceninja' ) . '</strong> ' . esc_html__( "No payment gateway is set up in Invoice Ninja. Customers can place orders but can't pay online.", 'invoiceninja' ) . '</div>';
		}
		return '<div class="invoiceninja-checkout" data-invoiceninja-checkout data-invoiceninja-store>' . $admin
			. '<noscript><p>' . esc_html__( 'Checkout needs JavaScript. Please turn it on, or contact us to order.', 'invoiceninja' ) . '</p></noscript>'
			. '<p class="invoiceninja-loading">' . esc_html__( 'Loading your cart…', 'invoiceninja' ) . '</p></div>';
	}

	/**
	 * Order Status: filled in from ?order= and the #key= fragment.
	 *
	 * @param array<string, mixed> $a Unused.
	 */
	public function orderStatus( array $a ): string {
		unset( $a );
		$this->enqueue();
		return '<div class="invoiceninja-status" data-invoiceninja-status data-invoiceninja-store><p class="invoiceninja-loading">' . esc_html__( 'Loading your order…', 'invoiceninja' ) . '</p></div>';
	}

	/**
	 * What admins (only) see when nothing can be shown: not connected yet.
	 */
	private function placeholder(): ?string {
		if ( 'none' !== $this->plugin->credentials->source() ) {
			return null;
		}
		if ( ! current_user_can( \InvoiceNinja\Core\Capabilities::MANAGE ) ) {
			return '';
		}
		return '<div class="invoiceninja-notice invoiceninja-notice--admin"><strong>' . esc_html__( 'Only you can see this.', 'invoiceninja' ) . '</strong> ' . esc_html__( 'Connect Invoice Ninja to show your products here.', 'invoiceninja' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=invoiceninja-setup' ) ) . '">' . esc_html__( 'Connect Invoice Ninja', 'invoiceninja' ) . '</a></div>';
	}

	/**
	 * Why ordering is unavailable, for admins.
	 */
	private function adminReason(): string {
		if ( ! $this->plugin->environment->writesAllowed() ) {
			return __( 'Orders are paused on this site (it looks like a staging copy). Allow them in Status.', 'invoiceninja' );
		}
		$kind = \InvoiceNinja\Api\ErrorKind::tryFrom( (string) ( $this->plugin->state->get()['error']['kind'] ?? '' ) );
		return $kind ? $kind->title() . '. ' . $kind->fix() : __( "Invoice Ninja isn't connected.", 'invoiceninja' );
	}
}
