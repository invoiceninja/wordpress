/**
 * Invoice Ninja blocks in the editor: a server-rendered preview and settings for each.
 *
 * Plain JavaScript on WordPress globals (no build step). Each block's name, title,
 * attributes and variations come from its block.json on the server; this file only adds
 * the edit view. Blocks are dynamic, so save() is null.
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.blocks || ! wp.element ) {
		return;
	}

	const { createElement: h, Fragment, useEffect, useState } = wp.element;
	const { __, sprintf } = wp.i18n;
	const { InspectorControls, MediaUpload, MediaUploadCheck, useBlockProps } = wp.blockEditor;
	const { Button, CheckboxControl, PanelBody, ToggleControl, RangeControl, SelectControl, TextControl, TextareaControl, Spinner, Placeholder } = wp.components;
	// How ordering works on this site, and whether products have a page to request a quote on.
	const shop = Object.assign( { mode: 'cart', quote: false, urls: {} }, window.invoiceNinjaBlocksStore );
	const buyLabel = shop.mode === 'buy_now' ? __( 'Buy now', 'invoiceninja' ) : __( 'Add to cart', 'invoiceninja' );
	const ServerSideRender = wp.serverSideRender;

	let productsCache = null;
	function useProducts() {
		const [ list, setList ] = useState( productsCache );
		useEffect( () => {
			if ( productsCache ) {
				return;
			}
			wp.apiFetch( { path: '/invoiceninja/v1/admin/products' } ).then( ( rows ) => {
				productsCache = rows;
				setList( rows );
			} ).catch( () => setList( [] ) );
		}, [] );
		return list;
	}

	function ProductPicker( { value, onChange } ) {
		const list = useProducts();
		if ( ! list ) {
			return h( Spinner );
		}
		return h( SelectControl, {
			label: __( 'Product', 'invoiceninja' ),
			value,
			options: [ { value: '', label: __( 'This page’s product, or choose…', 'invoiceninja' ) } ].concat( list.map( ( p ) => ( { value: p.id, label: p.title } ) ) ),
			onChange,
			__nextHasNoMarginBottom: true,
		} );
	}

	// A product custom field shown under the product name (Invoice Ninja names them in Settings → Custom Fields).
	function DescriptorPicker( { value, onChange } ) {
		return h( SelectControl, {
			label: __( 'Short line under the name', 'invoiceninja' ),
			help: __( 'A product custom field from Invoice Ninja, such as a size or glaze.', 'invoiceninja' ),
			value: value || '',
			options: [ { value: '', label: __( 'None', 'invoiceninja' ) } ].concat( [ 1, 2, 3, 4 ].map( ( n ) => ( {
				value: 'custom_value' + n,
				/* translators: %d: custom field number (1 to 4) */
				label: sprintf( __( 'Product custom field %d', 'invoiceninja' ), n ),
			} ) ) ),
			onChange,
			__nextHasNoMarginBottom: true,
		} );
	}

	let categoriesCache = null;
	function useCategories() {
		const [ list, setList ] = useState( categoriesCache );
		useEffect( () => {
			if ( categoriesCache ) {
				return;
			}
			wp.apiFetch( { path: '/invoiceninja/v1/admin/categories' } ).then( ( rows ) => {
				categoriesCache = Array.isArray( rows ) ? rows : [];
				setList( categoriesCache );
			} ).catch( () => setList( [] ) );
		}, [] );
		return list;
	}

	// The categories a Products block shows, in the order it shows them.
	function CategoryPicker( { value, onChange } ) {
		const list = useCategories();
		if ( ! list ) {
			return h( Spinner );
		}
		const chosen = Array.isArray( value ) ? value : [];
		if ( ! list.length && ! chosen.length ) {
			return h( 'p', { className: 'components-base-control__help' }, __( 'No categories yet. They come from the product tags in Invoice Ninja.', 'invoiceninja' ) );
		}
		const find = ( id ) => list.find( ( c ) => c.id === id || c.slug === id );
		const move = ( i, by ) => {
			const next = chosen.slice();
			next.splice( i + by, 0, next.splice( i, 1 )[ 0 ] );
			onChange( next );
		};
		const name = ( id ) => ( find( id ) || { name: __( 'A category that no longer exists', 'invoiceninja' ) } ).name;
		return h( 'fieldset', { style: { display: 'grid', gap: '8px', marginBottom: '16px' } },
			h( 'legend', { className: 'screen-reader-text' }, __( 'Categories to show', 'invoiceninja' ) ),
			h( 'p', { className: 'components-base-control__help', style: { margin: 0 } }, chosen.length
				? __( 'Only products in the ticked categories show here, in this order.', 'invoiceninja' )
				: __( 'None ticked: products from every category show. Tick some to show only those, for example on a second shop page.', 'invoiceninja' ) ),
			chosen.map( ( id, i ) => h( 'div', { key: id, style: { display: 'flex', alignItems: 'center', gap: '4px' } },
				h( 'div', { style: { flex: '1 1 auto' } }, h( CheckboxControl, { label: name( id ), checked: true, onChange: () => onChange( chosen.filter( ( x ) => x !== id ) ), __nextHasNoMarginBottom: true } ) ),
				/* translators: %s: category name */
				h( Button, { size: 'small', icon: 'arrow-up-alt2', label: sprintf( __( 'Move %s up', 'invoiceninja' ), name( id ) ), disabled: i === 0, onClick: () => move( i, -1 ) } ),
				/* translators: %s: category name */
				h( Button, { size: 'small', icon: 'arrow-down-alt2', label: sprintf( __( 'Move %s down', 'invoiceninja' ), name( id ) ), disabled: i === chosen.length - 1, onClick: () => move( i, 1 ) } ) ) ),
			list.filter( ( c ) => ! chosen.includes( c.id ) && ! chosen.includes( c.slug ) ).map( ( c ) => h( CheckboxControl, { key: c.id, label: c.name, checked: false, onChange: () => onChange( chosen.concat( [ c.id ] ) ), __nextHasNoMarginBottom: true } ) ) );
	}

	// A Products block's own order: the products it can show, moved up and down. Those not
	// moved yet (new ones too) follow by name, as the shop shows them.
	function ProductOrder( { value, categories, onChange } ) {
		const list = useProducts();
		if ( ! list ) {
			return h( Spinner );
		}
		const only = Array.isArray( categories ) ? categories.map( String ) : [];
		const lower = only.map( ( c ) => c.toLowerCase() );
		const mine = list.filter( ( p ) => p.onSite !== false ).filter( ( p ) => ! only.length || ( p.categories || [] ).some( ( c ) => only.includes( c ) || lower.includes( String( c ).toLowerCase() ) ) );
		const saved = Array.isArray( value ) ? value : [];
		const at = ( p ) => {
			const i = saved.indexOf( p.id );
			return i < 0 ? saved.length : i;
		};
		// Sorting keeps ties in place, so the rest stay A to Z as the list comes.
		const shown = mine.slice().sort( ( x, y ) => at( x ) - at( y ) );
		if ( ! shown.length ) {
			return h( 'p', { className: 'components-base-control__help' }, __( 'No products to order yet.', 'invoiceninja' ) );
		}
		// Saving the whole list keeps the others where they are; products of other categories keep their places too.
		const move = ( i, by ) => {
			const ids = shown.map( ( p ) => p.id );
			ids.splice( i + by, 0, ids.splice( i, 1 )[ 0 ] );
			onChange( ids.concat( saved.filter( ( id ) => ! ids.includes( id ) ) ) );
		};
		return h( 'div', { role: 'group', 'aria-label': __( 'Product order', 'invoiceninja' ), style: { display: 'grid', gap: '4px', marginBottom: '16px' } },
			h( 'p', { className: 'components-base-control__help', style: { margin: '0 0 4px' } }, __( 'Products show in this order, also within each category. New products go at the end.', 'invoiceninja' ) ),
			shown.map( ( p, i ) => h( 'div', { key: p.id, style: { display: 'flex', alignItems: 'center', gap: '4px' } },
				h( 'span', { style: { flex: '1 1 auto', overflowWrap: 'anywhere' } }, p.title ),
				/* translators: %s: product name */
				h( Button, { size: 'small', icon: 'arrow-up-alt2', label: sprintf( __( 'Move %s up', 'invoiceninja' ), p.title ), disabled: i === 0, onClick: () => move( i, -1 ) } ),
				/* translators: %s: product name */
				h( Button, { size: 'small', icon: 'arrow-down-alt2', label: sprintf( __( 'Move %s down', 'invoiceninja' ), p.title ), disabled: i === shown.length - 1, onClick: () => move( i, 1 ) } ) ) ) );
	}

	// What a Products block's cards show for a product without an image.
	function NoImage( { mode, image, onChange } ) {
		return h( Fragment, null,
			h( SelectControl, { label: __( 'Products without an image', 'invoiceninja' ), value: mode || 'letter', options: [
				{ value: 'letter', label: __( 'Show the first letter of the name', 'invoiceninja' ) },
				{ value: 'default', label: __( 'Show your own default image', 'invoiceninja' ) },
				{ value: 'none', label: __( 'Show no image', 'invoiceninja' ) },
			], onChange: ( v ) => onChange( { noImage: v } ), __nextHasNoMarginBottom: true } ),
			mode === 'default' ? h( MediaUploadCheck, { fallback: h( 'p', { className: 'components-base-control__help' }, __( 'Ask someone who can upload files to choose the image.', 'invoiceninja' ) ) },
				h( 'div', { style: { display: 'flex', gap: '8px', margin: '8px 0 16px' } },
					h( MediaUpload, {
						allowedTypes: [ 'image' ],
						value: image || undefined,
						onSelect: ( media ) => onChange( { defaultImage: media.id } ),
						render: ( { open } ) => h( Button, { variant: 'secondary', onClick: open }, image ? __( 'Replace default image', 'invoiceninja' ) : __( 'Choose default image', 'invoiceninja' ) ),
					} ),
					image ? h( Button, { variant: 'tertiary', isDestructive: true, onClick: () => onChange( { defaultImage: 0 } ) }, __( 'Remove', 'invoiceninja' ) ) : null ) ) : null );
	}

	// The buttons under a product: named after what they do on this site.
	const buyToggle = ( checked, onChange ) => h( ToggleControl, {
		key: 'showButton',
		/* translators: %s: Add to cart or Buy now */
		label: sprintf( __( '“%s” button', 'invoiceninja' ), buyLabel ),
		help: shop.mode === 'off' ? __( 'Online ordering is off in Settings → Store, so this button doesn’t show.', 'invoiceninja' ) : undefined,
		checked, onChange, __nextHasNoMarginBottom: true,
	} );
	const quoteToggle = ( checked, onChange ) => h( ToggleControl, {
		key: 'showQuote',
		label: __( '“Request quote” button', 'invoiceninja' ),
		help: shop.quote ? undefined : __( 'Choose the page with your Quote Request Form in Settings → Store to show this button.', 'invoiceninja' ),
		checked: shop.quote && checked, disabled: ! shop.quote, onChange, __nextHasNoMarginBottom: true,
	} );

	const controls = {
		'invoiceninja/products': ( a, set ) => [
			h( PanelBody, { key: 'layout', title: __( 'Settings', 'invoiceninja' ) },
				h( RangeControl, { label: __( 'Columns', 'invoiceninja' ), min: 1, max: 6, value: a.columns, onChange: ( v ) => set( { columns: v } ) } ),
				a.groupByCategory ? null : h( RangeControl, { label: __( 'Products per page', 'invoiceninja' ), min: 1, max: 100, value: a.perPage, onChange: ( v ) => set( { perPage: v } ) } ),
				h( SelectControl, { label: __( 'Order by', 'invoiceninja' ), value: a.orderBy, options: [
					{ value: 'title', label: __( 'Name, A to Z', 'invoiceninja' ) },
					{ value: 'price', label: __( 'Price, low to high', 'invoiceninja' ) },
					{ value: 'date', label: __( 'Newest', 'invoiceninja' ) },
					{ value: 'custom', label: __( 'Your own order', 'invoiceninja' ) },
				], onChange: ( v ) => set( { orderBy: v } ), __nextHasNoMarginBottom: true } ),
				a.orderBy === 'custom' ? h( ProductOrder, { value: a.productOrder, categories: a.categories, onChange: ( v ) => set( { productOrder: v } ) } ) : null,
				h( SelectControl, { label: __( 'Sold-out products', 'invoiceninja' ), value: a.soldOut, options: [
					{ value: 'show', label: __( 'Show with a Sold out badge', 'invoiceninja' ) },
					{ value: 'hide', label: __( 'Hide', 'invoiceninja' ) },
				], onChange: ( v ) => set( { soldOut: v } ), __nextHasNoMarginBottom: true } ) ),
			h( PanelBody, { key: 'show', title: __( 'Show', 'invoiceninja' ) },
				h( ToggleControl, { label: __( 'Image', 'invoiceninja' ), checked: !! a.showImage, onChange: ( v ) => set( { showImage: v } ), __nextHasNoMarginBottom: true } ),
				a.showImage ? h( SelectControl, { label: __( 'Image position', 'invoiceninja' ), value: a.imageLayout || 'top', options: [
					{ value: 'top', label: __( 'Large, above the text', 'invoiceninja' ) },
					{ value: 'left', label: __( 'Small, left of the text', 'invoiceninja' ) },
					{ value: 'right', label: __( 'Small, right of the text', 'invoiceninja' ) },
				], onChange: ( v ) => set( { imageLayout: v } ), __nextHasNoMarginBottom: true } ) : null,
				a.showImage ? h( NoImage, { mode: a.noImage, image: a.defaultImage, onChange: set } ) : null,
				[ [ 'showPrice', __( 'Price', 'invoiceninja' ) ], [ 'showStock', __( 'Stock left (when low)', 'invoiceninja' ) ], [ 'showExcerpt', __( 'Short description', 'invoiceninja' ) ] ]
					.map( ( [ key, label ] ) => h( ToggleControl, { key, label, checked: !! a[ key ], onChange: ( v ) => set( { [ key ]: v } ), __nextHasNoMarginBottom: true } ) ),
				h( ToggleControl, { key: 'learnMore', label: __( '“Learn more” link', 'invoiceninja' ), help: __( 'Opens the product’s photo and whole description in a popup, without leaving the shop. The image, name and short description open it too.', 'invoiceninja' ), checked: !! a.learnMore, onChange: ( v ) => set( { learnMore: v } ), __nextHasNoMarginBottom: true } ),
				a.learnMore ? h( ToggleControl, { key: 'imageLast', label: __( 'Product’s own image last in the popup', 'invoiceninja' ), help: __( 'Opens on the first of its other photos, so a logo can come after the screenshots.', 'invoiceninja' ), checked: !! a.imageLast, onChange: ( v ) => set( { imageLast: v } ), __nextHasNoMarginBottom: true } ) : null,
				buyToggle( !! a.showButton, ( v ) => set( { showButton: v } ) ),
				quoteToggle( a.showQuote !== false, ( v ) => set( { showQuote: v } ) ),
				h( DescriptorPicker, { value: a.descriptor, onChange: ( v ) => set( { descriptor: v } ) } ) ),
			h( PanelBody, { key: 'categories', title: __( 'Categories', 'invoiceninja' ) },
				h( CategoryPicker, { value: a.categories, onChange: ( v ) => set( { categories: v } ) } ),
				h( ToggleControl, { label: __( 'Group products by category', 'invoiceninja' ), help: __( 'Every product on one page, under a heading for each category: in the order above, or A to Z when none are ticked.', 'invoiceninja' ), checked: !! a.groupByCategory, onChange: ( v ) => set( { groupByCategory: v } ), __nextHasNoMarginBottom: true } ),
				shop.urls.categories ? h( 'p', null, h( 'a', { href: shop.urls.categories, target: '_blank', rel: 'noreferrer' }, __( 'Write category descriptions (opens in a new tab)', 'invoiceninja' ) ) ) : null ),
			h( PanelBody, { key: 'browse', title: __( 'Shoppers can', 'invoiceninja' ) },
				h( ToggleControl, { label: __( 'Filter by category', 'invoiceninja' ), help: __( 'Your Invoice Ninja product tags. Shown when there are two or more.', 'invoiceninja' ), checked: !! a.showFilter, onChange: ( v ) => set( { showFilter: v } ), __nextHasNoMarginBottom: true } ),
				h( ToggleControl, { label: __( 'Sort by price', 'invoiceninja' ), checked: !! a.showSort, onChange: ( v ) => set( { showSort: v } ), __nextHasNoMarginBottom: true } ) ),
		],
		'invoiceninja/product': ( a, set ) => [
			h( PanelBody, { key: 'p', title: __( 'Settings', 'invoiceninja' ) },
				h( ProductPicker, { value: a.productId, onChange: ( v ) => set( { productId: v } ) } ),
				h( SelectControl, { label: __( 'Show', 'invoiceninja' ), value: a.show, options: [
					{ value: 'all', label: __( 'Price, stock and button', 'invoiceninja' ) },
					{ value: 'price', label: __( 'Price only', 'invoiceninja' ) },
					{ value: 'stock', label: __( 'Stock only', 'invoiceninja' ) },
					{ value: 'button', label: __( 'Button only', 'invoiceninja' ) },
					{ value: 'gallery', label: __( 'Photos', 'invoiceninja' ) },
				], onChange: ( v ) => set( { show: v } ), __nextHasNoMarginBottom: true } ),
				a.show === 'all' || a.show === 'button' ? h( ToggleControl, { label: __( 'Quantity field', 'invoiceninja' ), checked: !! a.quantity, onChange: ( v ) => set( { quantity: v } ), __nextHasNoMarginBottom: true } ) : null,
				a.show === 'all' || a.show === 'button' ? quoteToggle( a.showQuote !== false, ( v ) => set( { showQuote: v } ) ) : null,
				a.show === 'all' ? h( DescriptorPicker, { value: a.descriptor, onChange: ( v ) => set( { descriptor: v } ) } ) : null ),
		],
		'invoiceninja/add-to-cart': ( a, set ) => [
			h( PanelBody, { key: 'p', title: __( 'Settings', 'invoiceninja' ) },
				h( ProductPicker, { value: a.productId, onChange: ( v ) => set( { productId: v } ) } ),
				h( TextControl, { label: __( 'Button text', 'invoiceninja' ), value: a.label, placeholder: buyLabel, onChange: ( v ) => set( { label: v } ), __nextHasNoMarginBottom: true } ),
				h( ToggleControl, { label: __( 'Quantity field', 'invoiceninja' ), checked: !! a.quantity, onChange: ( v ) => set( { quantity: v } ), __nextHasNoMarginBottom: true } ) ),
		],
		'invoiceninja/mini-cart': ( a, set ) => [
			h( PanelBody, { key: 'p', title: __( 'Settings', 'invoiceninja' ) },
				h( TextControl, { label: __( 'Label', 'invoiceninja' ), value: a.label, placeholder: __( 'Cart', 'invoiceninja' ), onChange: ( v ) => set( { label: v } ), __nextHasNoMarginBottom: true } ) ),
		],
	};

	controls[ 'invoiceninja/account' ] = ( a, set ) => [
		h( PanelBody, { key: 'p', title: __( 'Settings', 'invoiceninja' ) },
			h( SelectControl, { label: __( 'Show', 'invoiceninja' ), value: a.mode, options: [
				{ value: 'account', label: __( 'The account (invoices, quotes, payments…)', 'invoiceninja' ) },
				{ value: 'link', label: __( 'A link to the billing portal', 'invoiceninja' ) },
			], onChange: ( v ) => set( { mode: v } ), __nextHasNoMarginBottom: true } ),
			a.mode === 'link' ? h( TextControl, { label: __( 'Link text', 'invoiceninja' ), value: a.label, placeholder: __( 'Billing portal', 'invoiceninja' ), onChange: ( v ) => set( { label: v } ), __nextHasNoMarginBottom: true } ) : null,
			a.mode === 'link' ? h( SelectControl, { label: __( 'Style', 'invoiceninja' ), value: a.style, options: [
				{ value: 'link', label: __( 'Link', 'invoiceninja' ) },
				{ value: 'button', label: __( 'Button', 'invoiceninja' ) },
			], onChange: ( v ) => set( { style: v } ), __nextHasNoMarginBottom: true } ) : null,
			a.mode !== 'link' ? h( ToggleControl, { label: __( 'Balance due panel', 'invoiceninja' ), help: __( 'What the unpaid invoices add up to, with a Pay button.', 'invoiceninja' ), checked: a.balance !== false, onChange: ( v ) => set( { balance: v } ), __nextHasNoMarginBottom: true } ) : null,
			a.mode !== 'link' ? h( ToggleControl, { label: __( 'Billing portal button', 'invoiceninja' ), help: __( 'Opens Invoice Ninja’s client portal. Changing or cancelling a plan still opens it.', 'invoiceninja' ), checked: a.portalButton !== false, onChange: ( v ) => set( { portalButton: v } ), __nextHasNoMarginBottom: true } ) : null,
			a.mode !== 'link' ? h( ToggleControl, { label: __( 'Sign out link', 'invoiceninja' ), help: __( 'Beside the customer’s email. Turn it off when people sign in through another site, such as your community.', 'invoiceninja' ), checked: a.signOut !== false, onChange: ( v ) => set( { signOut: v } ), __nextHasNoMarginBottom: true } ) : null,
			a.mode !== 'link' ? accountTabs( a, set ) : null ),
		a.mode !== 'link' ? h( PanelBody, { key: 'empty', title: __( 'Text for empty tabs', 'invoiceninja' ), initialOpen: false },
			h( 'p', { className: 'components-base-control__help' }, __( 'Optional. Shown under a tab’s “No … yet” when the customer has none, instead of the usual line. A web address becomes a link, or write <a href="/plans">See our plans</a>.', 'invoiceninja' ) ),
			accountTabList( a ).filter( ( key ) => ( a.tabs || [] ).includes( key ) ).map( ( key ) => h( TextareaControl, {
				key, label: accountTabNames()[ key ], rows: 2, value: ( a.emptyText || {} )[ key ] || '', __nextHasNoMarginBottom: true,
				onChange: ( v ) => set( { emptyText: Object.assign( {}, a.emptyText || {}, { [ key ]: v } ) } ),
			} ) ) ) : null,
	];

	const accountTabNames = () => ( { invoices: __( 'Invoices', 'invoiceninja' ), quotes: __( 'Quotes', 'invoiceninja' ), payments: __( 'Payments', 'invoiceninja' ), credits: __( 'Credits', 'invoiceninja' ), subscriptions: __( 'Subscriptions', 'invoiceninja' ) } );

	// The ticked tabs in the order they show, then the others.
	const accountTabList = ( a ) => {
		const all = Object.keys( accountTabNames() );
		const on = ( a.tabs || [] ).filter( ( key, i, list ) => all.includes( key ) && list.indexOf( key ) === i );
		return on.concat( all.filter( ( key ) => ! on.includes( key ) ) );
	};

	// The Account's tabs: ticked ones show, in this order (the first opens first).
	function accountTabs( a, set ) {
		const names = accountTabNames();
		const on = accountTabList( a ).filter( ( key ) => ( a.tabs || [] ).includes( key ) );
		const move = ( i, by ) => {
			const next = on.slice();
			next.splice( i + by, 0, next.splice( i, 1 )[ 0 ] );
			set( { tabs: next } );
		};
		return h( 'fieldset', { key: 'tabs', style: { display: 'grid', gap: '8px', marginBottom: '16px' } },
			h( 'legend', { style: { marginBottom: '8px' } }, __( 'Tabs', 'invoiceninja' ) ),
			h( 'p', { className: 'components-base-control__help', style: { margin: 0 } }, __( 'Shown in this order. The first one opens first.', 'invoiceninja' ) ),
			accountTabList( a ).map( ( key ) => {
				const i = on.indexOf( key );
				return h( 'div', { key, style: { display: 'flex', alignItems: 'center', gap: '4px' } },
					h( 'div', { style: { flex: '1 1 auto' } }, h( CheckboxControl, { label: names[ key ], checked: i >= 0, __nextHasNoMarginBottom: true,
						onChange: ( v ) => set( { tabs: v ? on.concat( [ key ] ) : on.filter( ( x ) => x !== key ) } ) } ) ),
					/* translators: %s: tab name */
					i >= 0 ? h( Button, { size: 'small', icon: 'arrow-up-alt2', label: sprintf( __( 'Move %s up', 'invoiceninja' ), names[ key ] ), disabled: i === 0, onClick: () => move( i, -1 ) } ) : null,
					/* translators: %s: tab name */
					i >= 0 ? h( Button, { size: 'small', icon: 'arrow-down-alt2', label: sprintf( __( 'Move %s down', 'invoiceninja' ), names[ key ] ), disabled: i === on.length - 1, onClick: () => move( i, 1 ) } ) : null );
			} ) );
	}

	// Blocks whose preview depends on the shopper (cart, order): a static placeholder.
	const placeholders = {
		'invoiceninja/checkout': __( 'Shoppers see their cart, then their details, the email code and the payment button here.', 'invoiceninja' ),
		'invoiceninja/order-status': __( 'Shoppers see their order here when they open the link in their email.', 'invoiceninja' ),
		'invoiceninja/pay-invoice': __( 'Customers enter an invoice number and email here, and get its payment link by email.', 'invoiceninja' ),
		'invoiceninja/account': __( 'Logged-in customers see their invoices, quotes, payments, credits and subscriptions here, after confirming their email once.', 'invoiceninja' ),
	};

	function edit( name ) {
		return function Edit( props ) {
			const blockProps = useBlockProps();
			const extra = controls[ name ] ? controls[ name ]( props.attributes, props.setAttributes ) : ( wp.invoiceNinjaBlockControls && wp.invoiceNinjaBlockControls[ name ] ? wp.invoiceNinjaBlockControls[ name ]( props.attributes, props.setAttributes, h ) : null );
			const type = wp.blocks.getBlockType( name );
			const preview = placeholders[ name ]
				? h( Placeholder, { icon: type && type.icon ? type.icon.src : null, label: type ? type.title : name, instructions: placeholders[ name ] } )
				: h( ServerSideRender, { block: name, attributes: props.attributes, httpMethod: 'POST' } );
			return h( Fragment, null,
				extra ? h( InspectorControls, null, extra ) : null,
				h( 'div', blockProps, preview ) );
		};
	}

	// The blocks the server registered (a module that's off registers none).
	( window.invoiceNinjaBlocks || [] ).forEach( ( name ) => {
		if ( ! wp.blocks.getBlockType( name ) ) {
			wp.blocks.registerBlockType( name, { edit: edit( name ), save: () => null } );
		}
	} );
}( window.wp ) );
