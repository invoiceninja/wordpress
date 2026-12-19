/**
 * Invoice Ninja Quote Request Form: sends the server-rendered form to REST and shows
 * errors (a summary plus a message on each field) and the confirmation in place.
 *
 * Plain JavaScript, no build step. Text is set with textContent, never innerHTML.
 */
( function () {
	'use strict';

	const store = window.invoiceNinjaStore;
	const cfg = window.invoiceNinjaQuoteForm || { i18n: {} };
	if ( ! store || ! window.fetch ) {
		return;
	}
	const t = cfg.i18n || {};

	function el( tag, attrs, text ) {
		const node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( ( key ) => node.setAttribute( key, attrs[ key ] ) );
		if ( text ) {
			node.textContent = text;
		}
		return node;
	}

	function clear( node ) {
		while ( node.firstChild ) {
			node.removeChild( node.firstChild );
		}
	}

	function values( form ) {
		const data = {};
		Array.prototype.forEach.call( form.elements, ( input ) => {
			if ( ! input.name ) {
				return;
			}
			if ( input.type === 'radio' ) {
				// A chip group: only the chosen answer counts, and none chosen sends an empty one.
				if ( input.checked || ! ( input.name in data ) ) {
					data[ input.name ] = input.checked ? input.value : '';
				}
				return;
			}
			if ( input.type === 'checkbox' && input.hasAttribute( 'data-multiple' ) ) {
				// Several products: the chosen ones as a list (an empty list when none).
				data[ input.name ] = ( data[ input.name ] || [] ).concat( input.checked ? [ input.value ] : [] );
				return;
			}
			data[ input.name ] = input.type === 'checkbox' ? input.checked : input.value;
		} );
		return data;
	}

	function init( root ) {
		const form = root.querySelector( 'form' );
		const summary = root.querySelector( '.invoiceninja-quote-form__summary' );
		const done = root.querySelector( '.invoiceninja-quote-form__done' );
		const submit = form ? form.querySelector( '[type="submit"]' ) : null;
		if ( ! form || ! summary || ! done || ! submit ) {
			return;
		}
		const label = submit.textContent;
		const token = form.querySelector( 'input[name="form"]' );
		let fresh = null;

		// The page (and its token) may come from a cache: once someone starts filling the form
		// in, swap in a token that starts the server's clock now. Not on the submit button
		// itself, or the clock would start just as the form is sent.
		function begin( e ) {
			if ( fresh || ! token || e.target === submit ) {
				return;
			}
			fresh = fetch( store.rest + '/quote-requests/start', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify( { form: token.value } ),
			} )
				.then( ( r ) => ( r.ok ? r.json() : {} ) )
				.then( ( r ) => {
					if ( r && r.form ) {
						token.value = r.form;
					}
				} )
				.catch( () => {} );
		}
		form.addEventListener( 'focusin', begin );
		form.addEventListener( 'input', begin );

		const fieldOf = ( name ) => form.querySelector( '[data-field="' + name + '"]' );
		const inputOf = ( name ) => form.querySelector( '[name="' + name + '"]:checked' ) || form.querySelector( '[name="' + name + '"]' );
		// Every control of a field (a chip group has one per answer).
		const inputsOf = ( name ) => form.querySelectorAll( '[name="' + name + '"]' );

		// A product in a collapsed category can't take focus until the category is open.
		function reveal( input ) {
			const group = input.closest( 'details' );
			if ( group ) {
				group.open = true;
			}
		}

		function resetErrors() {
			summary.hidden = true;
			summary.removeAttribute( 'role' );
			clear( summary );
			form.querySelectorAll( '[data-field]' ).forEach( ( field ) => {
				field.classList.remove( 'is-invalid' );
				const error = field.querySelector( '.invoiceninja-field__error' );
				if ( error ) {
					error.hidden = true;
					error.textContent = '';
				}
				inputsOf( field.getAttribute( 'data-field' ) ).forEach( ( input ) => input.removeAttribute( 'aria-invalid' ) );
			} );
		}

		function showSummary( title, items ) {
			clear( summary );
			summary.appendChild( el( 'h3', { class: 'invoiceninja-quote-form__summary-title' }, title ) );
			if ( items && items.length ) {
				const list = el( 'ul' );
				items.forEach( ( item ) => {
					const li = el( 'li' );
					if ( item.id ) {
						const link = el( 'a', { href: '#' + item.id }, item.text );
						link.addEventListener( 'click', ( e ) => {
							e.preventDefault();
							const target = document.getElementById( item.id );
							if ( target ) {
								reveal( target );
								target.focus();
							}
						} );
						li.appendChild( link );
					} else {
						li.textContent = item.text;
					}
					list.appendChild( li );
				} );
				summary.appendChild( list );
			}
			summary.className = 'invoiceninja-quote-form__summary invoiceninja-notice invoiceninja-notice--error';
			summary.setAttribute( 'role', 'alert' );
			summary.hidden = false;
			summary.focus();
		}

		function showErrors( errors, message ) {
			const items = [];
			Object.keys( errors || {} ).forEach( ( name ) => {
				const field = fieldOf( name );
				const input = inputOf( name );
				if ( ! field || ! input ) {
					items.push( { text: errors[ name ] } );
					return;
				}
				field.classList.add( 'is-invalid' );
				inputsOf( name ).forEach( ( each ) => each.setAttribute( 'aria-invalid', 'true' ) );
				const error = field.querySelector( '.invoiceninja-field__error' );
				if ( error ) {
					error.textContent = errors[ name ];
					error.hidden = false;
				}
				items.push( { id: input.id, text: errors[ name ] } );
			} );
			const title = items.length > 1 ? String( t.problems || '' ).replace( '%d', String( items.length ) ) : ( t.problem || message );
			showSummary( title, items.length ? items : [ { text: message } ] );
		}

		function busy( on ) {
			submit.disabled = on;
			submit.setAttribute( 'aria-busy', on ? 'true' : 'false' );
			submit.textContent = on ? ( t.sending || label ) : label;
		}

		function success( result ) {
			clear( done );
			done.appendChild( el( 'h3', { class: 'invoiceninja-quote-form__done-title' }, result.title ) );
			if ( result.message ) {
				done.appendChild( el( 'p', {}, result.message ) );
			}
			done.className = 'invoiceninja-quote-form__done invoiceninja-notice invoiceninja-notice--success';
			done.setAttribute( 'role', 'status' );
			form.hidden = true;
			done.hidden = false;
			done.focus();
			if ( result.redirect ) {
				done.appendChild( el( 'p', { class: 'invoiceninja-muted' }, t.redirecting ) );
				window.setTimeout( () => window.location.assign( result.redirect ), 1200 );
			}
		}

		// "Not sure yet" goes with no other answer: it clears them, and it's only offered while
		// nothing else is chosen. Its space stays, so the rest of the form doesn't move.
		const boxes = form.querySelectorAll( 'input[data-multiple]' );
		const paintAlone = () => {
			const chosen = Array.prototype.some.call( boxes, ( box ) => box.checked && ! box.hasAttribute( 'data-alone' ) );
			boxes.forEach( ( box ) => {
				if ( box.hasAttribute( 'data-alone' ) ) {
					box.closest( 'label' ).classList.toggle( 'is-away', chosen );
				}
			} );
		};
		form.addEventListener( 'change', ( e ) => {
			if ( ! e.target.hasAttribute( 'data-multiple' ) ) {
				return;
			}
			const alone = e.target.hasAttribute( 'data-alone' );
			boxes.forEach( ( box ) => {
				if ( e.target.checked && box !== e.target && ( alone || box.hasAttribute( 'data-alone' ) ) ) {
					box.checked = false;
				}
			} );
			paintAlone();
		} );

		// A collapsed category says how many of its products are chosen.
		const groups = form.querySelectorAll( 'details.invoiceninja-choice__group' );
		const paintGroups = () => groups.forEach( ( group ) => {
			const note = group.querySelector( '[data-chosen]' );
			const chosen = group.querySelectorAll( 'input:checked' ).length;
			note.textContent = chosen ? String( t.chosen || '%d' ).replace( '%d', String( chosen ) ) : '';
			note.hidden = ! chosen;
		} );
		form.addEventListener( 'change', paintGroups );
		paintGroups();
		paintAlone(); // A product can be chosen already (a Request quote button, or a reload).

		// Logged in: fill in what the site knows, leaving anything already typed alone.
		if ( store.loggedIn ) {
			fetch( store.rest + '/quote-requests/me', { credentials: 'same-origin' } )
				.then( ( r ) => ( r.ok ? r.json() : {} ) )
				.then( ( r ) => {
					Object.keys( ( r && r.values ) || {} ).forEach( ( name ) => {
						const input = form.querySelector( '.invoiceninja-field [name="' + name + '"]' );
						if ( input && 'value' in input && ! input.value && input !== document.activeElement ) {
							input.value = r.values[ name ];
						}
					} );
				} )
				.catch( () => {} );
		}

		form.addEventListener( 'submit', async ( e ) => {
			e.preventDefault();
			resetErrors();
			busy( true );
			if ( fresh ) {
				await fresh;
			}
			const data = values( form );
			let response;
			let result = {};
			try {
				response = await fetch( store.rest + '/quote-requests', {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify( data ),
				} );
				try {
					result = await response.json();
				} catch ( err ) {
					result = {};
				}
			} catch ( err ) {
				busy( false );
				showSummary( t.offline );
				return;
			}
			if ( result.form && token ) {
				token.value = result.form; // The old token had expired: the next try uses this one.
			}
			if ( response.ok && result.ok ) {
				// Sent: the button stays disabled, so the request can't be sent twice.
				submit.removeAttribute( 'aria-busy' );
				submit.textContent = label;
				success( result );
				return;
			}
			busy( false );
			if ( result.errors ) {
				showErrors( result.errors, result.message || t.error );
			} else {
				showSummary( result.message || t.error );
			}
		} );
	}

	function boot() {
		document.querySelectorAll( '[data-invoiceninja-quote-form]' ).forEach( init );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
