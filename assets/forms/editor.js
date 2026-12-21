/**
 * Editor settings for the Quote Request Form block: which fields show and are required,
 * the consent pages and the products people can choose.
 *
 * Plain JavaScript on WordPress globals (no build step). The block itself is registered
 * by assets/blocks/editor.js, which calls the controls set here.
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.element || ! wp.components ) {
		return;
	}

	const { createElement: h, useEffect, useState } = wp.element;
	const { __, sprintf } = wp.i18n;
	const { Button, PanelBody, ToggleControl, SelectControl, TextControl, TextareaControl, CheckboxControl, Spinner, Notice } = wp.components;
	const boot = window.invoiceNinjaFormsEditor || { defaultProducts: [] };

	let productsCache = null;
	function useProducts() {
		const [ list, setList ] = useState( productsCache );
		useEffect( () => {
			if ( productsCache ) {
				return;
			}
			wp.apiFetch( { path: '/invoiceninja/v1/admin/products?hidden=1' } ).then( ( rows ) => {
				productsCache = Array.isArray( rows ) ? rows : [];
				setList( productsCache );
			} ).catch( () => setList( [] ) );
		}, [] );
		return list;
	}

	function usePages() {
		return wp.data.useSelect( ( select ) => select( 'core' ).getEntityRecords( 'postType', 'page', { per_page: 100, status: 'publish', orderby: 'title', order: 'asc', _fields: 'id,title' } ), [] );
	}

	function ProductPicker( { value, onChange } ) {
		const list = useProducts();
		if ( ! list ) {
			return h( Spinner );
		}
		if ( ! list.length ) {
			return h( 'p', { className: 'components-base-control__help' }, __( 'No products yet. They appear here after they sync from Invoice Ninja.', 'invoiceninja' ) );
		}
		const chosen = Array.isArray( value ) ? value : [];
		return h( 'fieldset', { className: 'invoiceninja-product-picker' },
			h( 'legend', null, __( 'Products people can choose', 'invoiceninja' ) ),
			h( 'p', { className: 'components-base-control__help' }, chosen.length
				? __( '“Not sure yet” is always offered too. Products hidden from the site can be offered here: people can ask for a quote but can’t buy them in the shop.', 'invoiceninja' )
				: ( boot.defaultProducts && boot.defaultProducts.length
					? __( 'None chosen: the products from Settings → Forms are offered.', 'invoiceninja' )
					: __( 'None chosen: the product question is hidden.', 'invoiceninja' ) ) ),
			list.map( ( p ) => h( CheckboxControl, {
				key: p.id,
				/* translators: %s: product name */
				label: p.hidden ? sprintf( __( '%s (quote only: hidden from the shop)', 'invoiceninja' ), p.title ) : p.title,
				checked: chosen.includes( p.id ),
				onChange: ( on ) => onChange( on ? chosen.concat( [ p.id ] ) : chosen.filter( ( id ) => id !== p.id ) ),
				__nextHasNoMarginBottom: true,
			} ) ) );
	}

	function PagePicker( { label, help, none, value, onChange } ) {
		const pages = usePages();
		if ( ! pages ) {
			return h( Spinner );
		}
		return h( SelectControl, {
			label,
			help,
			value: String( value || 0 ),
			options: [ { value: '0', label: none || __( 'None (no checkbox)', 'invoiceninja' ) } ].concat( pages.map( ( p ) => ( { value: String( p.id ), label: ( p.title && p.title.rendered ) || ( '#' + p.id ) } ) ) ),
			onChange: ( v ) => onChange( parseInt( v, 10 ) || 0 ),
			__nextHasNoMarginBottom: true,
		} );
	}

	const MAX_QUESTIONS = 10;

	function Questions( { value, onChange } ) {
		const list = Array.isArray( value ) ? value : [];
		const change = ( i, part ) => onChange( list.map( ( q, n ) => ( n === i ? Object.assign( {}, q, part ) : q ) ) );
		return h( 'div', null,
			h( 'p', { className: 'components-base-control__help' }, __( 'Ask for anything else you need, such as the number of seats. Answers are saved with the request and go in the quote’s private notes.', 'invoiceninja' ) ),
			list.map( ( q, i ) => h( 'fieldset', { key: i, style: { borderTop: '1px solid #ddd', margin: '0 0 16px', paddingTop: '12px' } },
				h( 'legend', { className: 'screen-reader-text' }, sprintf( /* translators: %d: question number */ __( 'Question %d', 'invoiceninja' ), i + 1 ) ),
				h( TextControl, { label: sprintf( /* translators: %d: question number */ __( 'Question %d', 'invoiceninja' ), i + 1 ), value: q.label || '', placeholder: __( 'Estimated number of seats', 'invoiceninja' ), onChange: ( v ) => change( i, { label: v } ), __nextHasNoMarginBottom: true } ),
				h( SelectControl, { label: __( 'Answer', 'invoiceninja' ), value: q.type || 'text', options: [
					{ value: 'text', label: __( 'Short text', 'invoiceninja' ) },
					{ value: 'number', label: __( 'Number', 'invoiceninja' ) },
					{ value: 'textarea', label: __( 'Long text', 'invoiceninja' ) },
					{ value: 'select', label: __( 'Dropdown', 'invoiceninja' ) },
				], onChange: ( v ) => change( i, { type: v } ), __nextHasNoMarginBottom: true } ),
				q.type === 'select' ? h( TextareaControl, { label: __( 'Choices', 'invoiceninja' ), help: __( 'One per line, up to 20.', 'invoiceninja' ), value: q.options || '', onChange: ( v ) => change( i, { options: v } ), __nextHasNoMarginBottom: true } ) : null,
				h( SelectControl, { label: __( 'Also save in Invoice Ninja as', 'invoiceninja' ), help: __( 'A quote custom field, as set up in Invoice Ninja under Settings → Custom Fields.', 'invoiceninja' ), value: String( q.field || 0 ), options: [ { value: '0', label: __( 'Private notes only', 'invoiceninja' ) } ].concat( [ 1, 2, 3, 4 ].map( ( n ) => ( {
					value: String( n ),
					label: sprintf( /* translators: %d: custom field number (1 to 4) */ __( 'Quote custom field %d', 'invoiceninja' ), n ),
					disabled: list.some( ( other, k ) => k !== i && Number( other.field ) === n ),
				} ) ) ), onChange: ( v ) => change( i, { field: parseInt( v, 10 ) || 0 } ), __nextHasNoMarginBottom: true } ),
				h( ToggleControl, { label: __( 'Required', 'invoiceninja' ), checked: !! q.required, onChange: ( v ) => change( i, { required: v } ), __nextHasNoMarginBottom: true } ),
				h( Button, { variant: 'link', isDestructive: true, onClick: () => onChange( list.filter( ( other, n ) => n !== i ) ) }, sprintf( /* translators: %d: question number */ __( 'Remove question %d', 'invoiceninja' ), i + 1 ) ) ) ),
			list.length < MAX_QUESTIONS ? h( Button, { variant: 'secondary', onClick: () => onChange( list.concat( [ { label: '', type: 'text', required: false, options: '', field: 0 } ] ) ) }, __( 'Add a question', 'invoiceninja' ) ) : null );
	}

	const FIELDS = [
		[ 'FirstName', __( 'First name', 'invoiceninja' ) ],
		[ 'LastName', __( 'Last name', 'invoiceninja' ) ],
		[ 'Phone', __( 'Phone', 'invoiceninja' ) ],
		[ 'Product', __( 'Product', 'invoiceninja' ) ],
		[ 'Quantity', __( 'Quantity', 'invoiceninja' ), __( 'A whole number. With one product chosen it becomes the quote line’s quantity; otherwise it goes in the quote’s private notes.', 'invoiceninja' ) ],
		[ 'NeededBy', __( 'Needed by (date)', 'invoiceninja' ), __( 'Goes in the quote’s private notes. The quote’s own due date is when it expires, so it is left alone.', 'invoiceninja' ) ],
		[ 'Message', __( 'Message', 'invoiceninja' ) ],
	];

	wp.invoiceNinjaBlockControls = wp.invoiceNinjaBlockControls || {};
	wp.invoiceNinjaBlockControls[ 'invoiceninja/quote-form' ] = ( a, set ) => [
		h( PanelBody, { key: 'text', title: __( 'Settings', 'invoiceninja' ) },
			h( TextControl, { label: __( 'Heading', 'invoiceninja' ), value: a.heading, placeholder: __( 'None', 'invoiceninja' ), onChange: ( v ) => set( { heading: v } ), __nextHasNoMarginBottom: true } ),
			h( TextControl, { label: __( 'Button text', 'invoiceninja' ), value: a.submitLabel, placeholder: __( 'Send request', 'invoiceninja' ), onChange: ( v ) => set( { submitLabel: v } ), __nextHasNoMarginBottom: true } ) ),
		h( PanelBody, { key: 'fields', title: __( 'Fields', 'invoiceninja' ) },
			h( 'p', { className: 'components-base-control__help' }, __( 'Email is always shown and required: it is how you reply.', 'invoiceninja' ) ),
			FIELDS.map( ( [ key, label, help ] ) => h( 'div', { key, className: 'invoiceninja-field-toggle' },
				h( ToggleControl, { label, help: help || undefined, checked: !! a[ 'show' + key ], onChange: ( v ) => set( { [ 'show' + key ]: v } ), __nextHasNoMarginBottom: true } ),
				a[ 'show' + key ] ? h( ToggleControl, {
					label: __( 'Required', 'invoiceninja' ),
					checked: !! a[ 'require' + key ],
					onChange: ( v ) => set( { [ 'require' + key ]: v } ),
					__nextHasNoMarginBottom: true,
				} ) : null ) ) ),
		h( PanelBody, { key: 'products', title: __( 'Products', 'invoiceninja' ), initialOpen: false },
			a.showProduct ? [
				// Only the Store feature syncs products, so with it off the list goes stale.
				boot.storeOn === false ? h( Notice, { key: 'store', status: 'warning', isDismissible: false }, __( 'Store is off, so products no longer sync from Invoice Ninja. Turn Store on under Features on the plugin’s Home screen. You can still delete the shop pages.', 'invoiceninja' ) ) : null,
				// A dropdown has room for neither several answers nor Learn more.
				h( SelectControl, {
					key: 'display',
					label: __( 'Show the choices as', 'invoiceninja' ),
					help: __( 'With a lot of products, the compact list takes much less room.', 'invoiceninja' ),
					value: a.productMultiple || a.productDetails ? ( a.productDisplay === 'list' ? 'list' : 'chips' ) : ( a.productDisplay || 'auto' ),
					options: [
						{ value: 'auto', label: __( 'Automatic: buttons for up to 6 choices', 'invoiceninja' ) },
						{ value: 'chips', label: __( 'Buttons', 'invoiceninja' ) },
						{ value: 'list', label: __( 'Compact list', 'invoiceninja' ) },
						{ value: 'dropdown', label: __( 'Dropdown', 'invoiceninja' ) },
					].filter( ( o ) => ! ( a.productMultiple || a.productDetails ) || o.value === 'chips' || o.value === 'list' ),
					onChange: ( v ) => set( { productDisplay: v } ),
					__nextHasNoMarginBottom: true,
				} ),
				h( SelectControl, {
					key: 'sort',
					label: __( 'Order', 'invoiceninja' ),
					value: a.productSort || 'ticked',
					options: [
						{ value: 'ticked', label: __( 'As you tick them below', 'invoiceninja' ) },
						{ value: 'title', label: __( 'Name, A to Z', 'invoiceninja' ) },
						{ value: 'shop', label: __( 'Same as your shop', 'invoiceninja' ) },
					],
					onChange: ( v ) => set( { productSort: v } ),
					__nextHasNoMarginBottom: true,
				} ),
				h( SelectControl, {
					key: 'groups',
					label: __( 'Group by category', 'invoiceninja' ),
					help: a.productGroups && a.productGroups !== 'none' ? __( 'The categories your shop’s Products block chose come first, in its order, then the others A to Z. A product in several categories is listed once.', 'invoiceninja' ) : undefined,
					value: a.productGroups || 'none',
					options: [
						{ value: 'none', label: __( 'No', 'invoiceninja' ) },
						{ value: 'open', label: __( 'Yes, with every product in view', 'invoiceninja' ) },
						{ value: 'closed', label: __( 'Yes, collapsed until opened', 'invoiceninja' ) },
					],
					onChange: ( v ) => set( { productGroups: v } ),
					__nextHasNoMarginBottom: true,
				} ),
				// The order and the categories both come from a shop, and a site can have several.
				a.productSort === 'shop' || ( a.productGroups && a.productGroups !== 'none' ) ? h( PagePicker, {
					key: 'shop',
					label: __( 'Page with your shop', 'invoiceninja' ),
					help: __( 'The form follows the order and categories of the Products block on this page. Choose your home page if that’s where you arranged your products.', 'invoiceninja' ),
					none: boot.shopTitle
						? sprintf( /* translators: %s: page title */ __( '%s (the plugin’s Shop page)', 'invoiceninja' ), boot.shopTitle )
						: __( 'The plugin’s Shop page', 'invoiceninja' ),
					value: a.shopPage,
					onChange: ( v ) => set( { shopPage: v } ),
				} ) : null,
				h( ToggleControl, {
					key: 'multiple',
					label: __( 'Allow several products', 'invoiceninja' ),
					help: __( 'Checkboxes instead of one choice. Each product chosen becomes a line on the quote.', 'invoiceninja' ),
					checked: !! a.productMultiple,
					onChange: ( v ) => set( { productMultiple: v } ),
					__nextHasNoMarginBottom: true,
				} ),
				h( ToggleControl, {
					key: 'details',
					label: __( 'Learn more about each product', 'invoiceninja' ),
					help: __( 'A button beside each product, opening its photo and description without leaving the page. Products hidden from the shop show theirs too. The choices show as buttons or a compact list, not a dropdown.', 'invoiceninja' ),
					checked: !! a.productDetails,
					onChange: ( v ) => set( { productDetails: v } ),
					__nextHasNoMarginBottom: true,
				} ),
				a.productDetails ? h( SelectControl, {
					key: 'details-style',
					label: __( 'Show it as', 'invoiceninja' ),
					value: a.productDetailsStyle || 'icon',
					options: [
						{ value: 'icon', label: __( 'A small “i” button', 'invoiceninja' ) },
						{ value: 'link', label: __( 'A “Learn more” link', 'invoiceninja' ) },
					],
					onChange: ( v ) => set( { productDetailsStyle: v } ),
					__nextHasNoMarginBottom: true,
				} ) : null,
				a.productDetails ? h( ToggleControl, {
					key: 'image-last',
					label: __( 'Product’s own image last in the popup', 'invoiceninja' ),
					help: __( 'Opens on the first of its other photos, so a logo can come after the screenshots.', 'invoiceninja' ),
					checked: !! a.imageLast,
					onChange: ( v ) => set( { imageLast: v } ),
					__nextHasNoMarginBottom: true,
				} ) : null,
				h( ProductPicker, { key: 'picker', value: a.products, onChange: ( v ) => set( { products: v } ) } ),
			] : h( 'p', null, __( 'Turn on the Product field to choose products.', 'invoiceninja' ) ) ),
		h( PanelBody, { key: 'questions', title: __( 'Your own questions', 'invoiceninja' ), initialOpen: false },
			h( Questions, { value: a.questions, onChange: ( v ) => set( { questions: v } ) } ) ),
		h( PanelBody, { key: 'consent', title: __( 'Consent', 'invoiceninja' ), initialOpen: false },
			h( PagePicker, { label: __( 'Privacy policy page', 'invoiceninja' ), value: a.privacyPage, onChange: ( v ) => set( { privacyPage: v } ) } ),
			a.privacyPage ? h( ToggleControl, { label: __( 'Required', 'invoiceninja' ), checked: !! a.requirePrivacy, onChange: ( v ) => set( { requirePrivacy: v } ), __nextHasNoMarginBottom: true } ) : null,
			h( PagePicker, { label: __( 'Terms page', 'invoiceninja' ), value: a.termsPage, onChange: ( v ) => set( { termsPage: v } ) } ),
			a.termsPage ? h( ToggleControl, { label: __( 'Required', 'invoiceninja' ), checked: !! a.requireTerms, onChange: ( v ) => set( { requireTerms: v } ), __nextHasNoMarginBottom: true } ) : null,
			h( Notice, { status: 'info', isDismissible: false }, __( 'Each agreement is saved with the request and the time it was given.', 'invoiceninja' ) ) ),
	];
}( window.wp ) );
