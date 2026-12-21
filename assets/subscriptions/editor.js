/**
 * Block settings for the Pricing Table and Subscribe Button (plain JavaScript, no build).
 * The shared block editor script (assets/blocks/editor.js) calls these.
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.element || ! wp.components ) {
		return;
	}
	const { useEffect, useState } = wp.element;
	const { __, sprintf } = wp.i18n;
	const { PanelBody, CheckboxControl, SelectControl, TextControl, TextareaControl, ToggleControl, Spinner } = wp.components;
	const cfg = window.invoiceNinjaSubscriptionsEditor || {};

	let cache = null;
	function useSubscriptions() {
		const [ list, setList ] = useState( cache );
		useEffect( () => {
			if ( cache || ! cfg.canList ) {
				return;
			}
			wp.apiFetch( { path: '/invoiceninja/v1/admin/subscriptions' } ).then( ( r ) => {
				// Archived ones and those hidden from this site (Settings → Subscriptions) aren't offered.
				cache = ( r.items || [] ).filter( ( s ) => ! s.archived && ! s.hidden );
				setList( cache );
			} ).catch( () => setList( [] ) );
		}, [] );
		return cfg.canList ? list : [];
	}

	const split = ( v ) => String( v || '' ).split( ',' ).map( ( s ) => s.trim() ).filter( Boolean );
	const pairs = ( v ) => {
		const out = {};
		split( v ).forEach( ( p ) => {
			const [ a, b ] = p.split( ':' );
			if ( a && b ) {
				out[ a ] = b;
			}
		} );
		return out;
	};
	const joinPairs = ( map ) => Object.keys( map ).filter( ( k ) => map[ k ] ).map( ( k ) => k + ':' + map[ k ] ).join( ',' );
	const label = ( s ) => s.name + ' · ' + s.price + ( s.per ? ' ' + s.per : '' );

	function PricingControls( a, set, h ) {
		const list = useSubscriptions();
		const ids = split( a.ids );
		const yearly = pairs( a.yearly );
		const details = a.planDetails && typeof a.planDetails === 'object' && ! Array.isArray( a.planDetails ) ? a.planDetails : {};
		if ( list === null ) {
			return h( PanelBody, { title: __( 'Plans', 'invoiceninja' ) }, h( Spinner ) );
		}
		if ( ! list.length ) {
			return h( PanelBody, { title: __( 'Plans', 'invoiceninja' ) },
				h( TextControl, {
					label: __( 'Subscription ids, separated by commas', 'invoiceninja' ),
					help: __( 'No subscriptions to choose from yet: create Payment Links in Invoice Ninja and sync them in Settings → Subscriptions, or type their Invoice Ninja ids.', 'invoiceninja' ),
					value: a.ids,
					onChange: ( v ) => set( { ids: v } ),
					__nextHasNoMarginBottom: true,
				} ) );
		}
		const toggle = ( id, on ) => set( { ids: ( on ? ids.concat( [ id ] ) : ids.filter( ( x ) => x !== id ) ).join( ',' ) } );
		const others = ( id ) => [ { value: '', label: __( 'None', 'invoiceninja' ) } ].concat( list.filter( ( s ) => s.id !== id ).map( ( s ) => ( { value: s.id, label: label( s ) } ) ) );
		return [
			h( PanelBody, { key: 'plans', title: __( 'Plans', 'invoiceninja' ) },
				list.map( ( s ) => h( CheckboxControl, { key: s.id, label: label( s ), checked: ids.includes( s.id ), onChange: ( on ) => toggle( s.id, on ), __nextHasNoMarginBottom: true } ) ) ),
			ids.length ? h( PanelBody, { key: 'yearly', title: __( 'Billing toggle', 'invoiceninja' ), initialOpen: false },
				h( 'p', null, __( 'Pair a plan with its yearly (or other period) version to show a Monthly / Yearly toggle above the table.', 'invoiceninja' ) ),
				ids.map( ( id ) => {
					const s = list.find( ( x ) => x.id === id );
					return h( SelectControl, {
						key: id,
						/* translators: %s: plan name */
						label: sprintf( __( 'Other period for %s', 'invoiceninja' ), s ? s.name : id ),
						value: yearly[ id ] || '',
						options: others( id ),
						onChange: ( v ) => set( { yearly: joinPairs( Object.assign( {}, yearly, { [ id ]: v } ) ) } ),
						__nextHasNoMarginBottom: true,
					} );
				} ) ) : null,
			ids.length ? h( PanelBody, { key: 'details', title: __( 'Plan text', 'invoiceninja' ), initialOpen: false },
				h( 'p', null, __( 'Optional. Invoice Ninja subscriptions have no description, so add one here for each plan shown. A paired plan’s other period uses the same text.', 'invoiceninja' ) ),
				ids.map( ( id ) => {
					const s = list.find( ( x ) => x.id === id );
					const name = s ? s.name : id;
					const d = details[ id ] || {};
					const change = ( field, v ) => set( { planDetails: Object.assign( {}, details, { [ id ]: Object.assign( {}, d, { [ field ]: v } ) } ) } );
					return h( 'fieldset', { key: id, className: 'invoiceninja-plan-text' },
						h( 'legend', null, h( 'strong', null, name ) ),
						h( TextControl, {
							label: __( 'Name shown', 'invoiceninja' ),
							help: __( 'Leave empty to use the name from Invoice Ninja.', 'invoiceninja' ),
							placeholder: name,
							value: d.name || '',
							onChange: ( v ) => change( 'name', v ),
							__nextHasNoMarginBottom: true,
						} ),
						h( TextareaControl, {
							label: __( 'Description', 'invoiceninja' ),
							value: d.description || '',
							rows: 2,
							onChange: ( v ) => change( 'description', v ),
							__nextHasNoMarginBottom: true,
						} ),
						h( TextareaControl, {
							label: __( 'What’s included', 'invoiceninja' ),
							help: ( a.perksLayout === 'table' || a.perksLayout === 'plans'
								? __( 'One per line. In the table, a perk written the same way on several plans shares one row.', 'invoiceninja' )
								: __( 'One per line, shown with a check mark.', 'invoiceninja' ) )
								+ ' ' + __( 'Start a line with “# ” for a section heading, e.g. “# Support”, and add a note under a perk after a |, e.g. “Cloud workspace | For files and passwords”. Only promise what the plan really includes.', 'invoiceninja' ),
							value: d.perks || '',
							rows: 4,
							onChange: ( v ) => change( 'perks', v ),
							__nextHasNoMarginBottom: true,
						} ),
						h( TextControl, {
							label: __( 'Button text', 'invoiceninja' ),
							help: __( 'Leave empty to use the block’s button text.', 'invoiceninja' ),
							value: d.button || '',
							onChange: ( v ) => change( 'button', v ),
							__nextHasNoMarginBottom: true,
						} ),
						h( TextControl, {
							label: __( 'Button link', 'invoiceninja' ),
							help: __( 'Leave empty to subscribe through Invoice Ninja. Or send people somewhere else instead, such as your own sign-up page for a free plan.', 'invoiceninja' ),
							type: 'url',
							placeholder: 'https://',
							value: d.link || '',
							onChange: ( v ) => change( 'link', v ),
							__nextHasNoMarginBottom: true,
						} ) );
				} ) ) : null,
			h( PanelBody, { key: 'look', title: __( 'Settings', 'invoiceninja' ), initialOpen: false },
				h( SelectControl, {
					label: __( 'Highlight', 'invoiceninja' ),
					value: a.highlight,
					options: [ { value: '', label: __( 'None', 'invoiceninja' ) } ].concat( ids.map( ( id ) => ( { value: id, label: ( list.find( ( x ) => x.id === id ) || { name: id } ).name } ) ) ),
					onChange: ( v ) => set( { highlight: v } ),
					__nextHasNoMarginBottom: true,
				} ),
				h( TextControl, { label: __( 'Button text', 'invoiceninja' ), value: a.buttonLabel, placeholder: __( 'Subscribe', 'invoiceninja' ), onChange: ( v ) => set( { buttonLabel: v } ), __nextHasNoMarginBottom: true } ),
				h( SelectControl, {
					label: __( 'Show what’s included', 'invoiceninja' ),
					help: __( 'A table lists every perk once, with a check or a cross for each plan. With the plans across the top, the plans themselves are the table: easy to compare, and it scrolls sideways on a phone.', 'invoiceninja' ),
					value: a.perksLayout || 'cards',
					options: [
						{ value: 'cards', label: __( 'In each plan', 'invoiceninja' ) },
						{ value: 'table', label: __( 'In a comparison table below the plans', 'invoiceninja' ) },
						{ value: 'plans', label: __( 'In one table, with the plans across the top', 'invoiceninja' ) },
					],
					onChange: ( v ) => set( { perksLayout: v } ),
					__nextHasNoMarginBottom: true,
				} ),
				h( ToggleControl, { label: __( 'Show free trials', 'invoiceninja' ), checked: !! a.showTrial, onChange: ( v ) => set( { showTrial: v } ), __nextHasNoMarginBottom: true } ),
				h( ToggleControl, {
					label: __( 'Show the saving on the toggle', 'invoiceninja' ),
					help: __( 'Such as “2 months free” next to Yearly. Each plan still shows what it saves.', 'invoiceninja' ),
					checked: a.showSavingsHint !== false,
					onChange: ( v ) => set( { showSavingsHint: v } ),
					__nextHasNoMarginBottom: true,
				} ) ),
		];
	}

	function ButtonControls( a, set, h ) {
		const list = useSubscriptions();
		return h( PanelBody, { title: __( 'Settings', 'invoiceninja' ) },
			list === null ? h( Spinner ) : list.length
				? h( SelectControl, {
					label: __( 'Subscription', 'invoiceninja' ),
					value: a.subscriptionId,
					options: [ { value: '', label: __( 'Choose…', 'invoiceninja' ) } ].concat( list.map( ( s ) => ( { value: s.id, label: label( s ) } ) ) ),
					onChange: ( v ) => set( { subscriptionId: v } ),
					__nextHasNoMarginBottom: true,
				} )
				: h( TextControl, { label: __( 'Subscription id', 'invoiceninja' ), value: a.subscriptionId, onChange: ( v ) => set( { subscriptionId: v } ), __nextHasNoMarginBottom: true } ),
			h( TextControl, { label: __( 'Button text', 'invoiceninja' ), value: a.label, placeholder: __( 'Subscribe', 'invoiceninja' ), onChange: ( v ) => set( { label: v } ), __nextHasNoMarginBottom: true } ),
			h( ToggleControl, { label: __( 'Show the price', 'invoiceninja' ), checked: !! a.showPrice, onChange: ( v ) => set( { showPrice: v } ), __nextHasNoMarginBottom: true } ),
			h( 'p', { className: 'description' }, __( 'Customers with a confirmed email arrive on the purchase page already signed in; others confirm their email there.', 'invoiceninja' ) ) );
	}

	wp.invoiceNinjaBlockControls = wp.invoiceNinjaBlockControls || {};
	wp.invoiceNinjaBlockControls[ 'invoiceninja/pricing-table' ] = PricingControls;
	wp.invoiceNinjaBlockControls[ 'invoiceninja/subscribe-button' ] = ButtonControls;
}( window.wp ) );
