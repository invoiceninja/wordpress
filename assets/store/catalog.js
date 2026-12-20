/**
 * Invoice Ninja catalog: the shop's category chips and sort menu, the product page's
 * quantity stepper and button total, and the photo thumbnails and full-size view.
 *
 * Plain JavaScript, no build step. Everything here also works without it: the filters are a
 * GET form, the quantity is a number field, and the first photo is always shown.
 */
( function () {
	'use strict';

	const cfg = window.invoiceNinjaStore || {};

	// The same format as store.js (and the server's Statics::money()).
	function money( amount ) {
		const m = cfg.money || {};
		const precision = typeof m.precision === 'number' ? m.precision : 2;
		const negative = amount < 0;
		const fixed = Math.abs( Number( amount ) || 0 ).toFixed( precision );
		const parts = fixed.split( '.' );
		parts[ 0 ] = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, m.thousand === undefined ? ',' : m.thousand );
		const number = parts.length > 1 ? parts[ 0 ] + ( m.decimal || '.' ) + parts[ 1 ] : parts[ 0 ];
		const symbol = m.symbol || '';
		let out = m.swap ? number + ( symbol ? ' ' + symbol.trim() : '' ) : symbol + number;
		if ( ! symbol && ! m.swap ) {
			out = number;
		}
		return negative ? '-' + out : out;
	}

	// ---------- Shop filters ----------

	// Submit as a clean URL: the last value of each field wins (a chip after the kept
	// category), empty values are dropped, and paging starts again.
	function go( form, submitter ) {
		const data = new FormData( form );
		if ( submitter && submitter.name ) {
			data.append( submitter.name, submitter.value );
		}
		const values = {};
		data.forEach( ( value, key ) => {
			values[ key ] = String( value );
		} );
		const url = new URL( form.getAttribute( 'action' ) || window.location.href, window.location.href );
		url.search = '';
		Object.keys( values ).forEach( ( key ) => {
			if ( values[ key ] !== '' ) {
				url.searchParams.set( key, values[ key ] );
			}
		} );
		window.location.assign( url.toString() );
	}

	function initShops() {
		document.querySelectorAll( '[data-invoiceninja-shop]' ).forEach( ( form ) => {
			const apply = form.querySelector( '[data-invoiceninja-apply]' );
			if ( apply ) {
				apply.hidden = true;
			}
			form.addEventListener( 'submit', ( event ) => {
				event.preventDefault();
				go( form, event.submitter || null );
			} );
			const select = form.querySelector( 'select[name="sort"]' );
			if ( select ) {
				select.addEventListener( 'change', () => go( form, null ) );
			}
		} );
	}

	// ---------- Quantity stepper and total ----------

	function initSteppers() {
		document.querySelectorAll( 'form[data-invoiceninja-add]' ).forEach( ( form ) => {
			const field = form.querySelector( '[data-invoiceninja-qty]' );
			if ( ! field ) {
				return;
			}
			const total = form.querySelector( '[data-invoiceninja-total]' );
			const steps = form.querySelectorAll( '[data-invoiceninja-step]' );
			const max = parseInt( field.getAttribute( 'max' ), 10 ) || 99;
			const value = () => Math.max( 1, Math.min( max, parseInt( field.value, 10 ) || 1 ) );
			const paint = () => {
				const qty = value();
				steps.forEach( ( step ) => {
					const by = parseInt( step.getAttribute( 'data-invoiceninja-step' ), 10 );
					const off = by < 0 ? qty <= 1 : qty >= max;
					if ( off && document.activeElement === step ) {
						field.focus(); // Don't drop keyboard focus on a button that just turned off.
					}
					step.disabled = off;
				} );
				if ( total ) {
					const price = parseFloat( total.getAttribute( 'data-invoiceninja-total' ) ) || 0;
					// Like the cart: the line is rounded to cents.
					total.textContent = money( Math.round( price * qty * 100 ) / 100 );
				}
			};
			steps.forEach( ( step ) => {
				step.hidden = false;
				step.addEventListener( 'click', () => {
					field.value = String( Math.max( 1, Math.min( max, value() + parseInt( step.getAttribute( 'data-invoiceninja-step' ), 10 ) ) ) );
					paint();
				} );
			} );
			field.addEventListener( 'input', paint );
			field.addEventListener( 'change', () => {
				field.value = String( value() );
				paint();
			} );
			paint();
		} );
	}

	// ---------- Photos ----------

	let viewer = null;

	function button( name, label, text, onClick ) {
		const node = document.createElement( 'button' );
		node.type = 'button';
		node.className = 'invoiceninja-zoom__' + name;
		node.setAttribute( 'aria-label', label );
		node.textContent = text;
		node.addEventListener( 'click', onClick );
		return node;
	}

	// One full-screen dialog for the page, over the "Learn more" popup when it's opened from
	// there. Esc closes only this one, and focus returns to the button that opened it.
	function makeViewer() {
		const t = cfg.i18n || {};
		const dialog = document.createElement( 'dialog' );
		dialog.className = 'invoiceninja-zoom';
		const stage = document.createElement( 'div' );
		stage.className = 'invoiceninja-zoom__stage';
		const picture = button( 'picture', t.actualSize || 'Actual size', '', () => {
			if ( picture.classList.contains( 'can-zoom' ) ) {
				setActual( ! dialog.classList.contains( 'is-actual' ) );
			}
		} );
		stage.append( picture );
		const previous = button( 'previous', t.previousPhoto || 'Previous photo', '‹', () => move( -1 ) );
		const next = button( 'next', t.nextPhoto || 'Next photo', '›', () => move( 1 ) );
		dialog.append( button( 'close', t.close || 'Close', '×', () => dialog.close() ), stage, previous, next );
		document.body.append( dialog );

		let items = [];
		let index = 0;
		let onShow = null;

		// Fitted to the window, or its real size to scroll around in.
		function setActual( on ) {
			dialog.classList.toggle( 'is-actual', on );
			picture.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
			if ( on ) {
				stage.scrollLeft = ( stage.scrollWidth - stage.clientWidth ) / 2;
				stage.scrollTop = 0;
			}
		}
		function measure() {
			const image = picture.firstChild;
			if ( image && ! dialog.classList.contains( 'is-actual' ) ) {
				const bigger = parseInt( items[ index ].getAttribute( 'data-width' ), 10 ) > image.clientWidth * 1.1;
				picture.classList.toggle( 'can-zoom', bigger );
				picture.setAttribute( 'aria-disabled', bigger ? 'false' : 'true' );
			}
		}
		function paint() {
			const item = items[ index ];
			const width = parseInt( item.getAttribute( 'data-width' ), 10 ) || 1;
			const height = parseInt( item.getAttribute( 'data-height' ), 10 ) || 1;
			// A new image each time: the last one would stay, stretched, until this one loads.
			const image = document.createElement( 'img' );
			image.alt = item.getAttribute( 'data-alt' ) || '';
			image.style.setProperty( '--width', width );
			image.style.setProperty( '--ratio', width / height );
			image.src = item.getAttribute( 'data-full' );
			picture.replaceChildren( image );
			dialog.setAttribute( 'aria-label', image.alt || t.photo || 'Photo' ); // The button's own label hides the alt text.
			setActual( false );
			measure();
		}
		function move( by ) {
			index = ( index + by + items.length ) % items.length;
			paint();
			if ( onShow ) {
				onShow( items[ index ] );
			}
		}

		dialog.addEventListener( 'click', ( event ) => {
			if ( event.target === dialog || event.target === stage ) {
				dialog.close();
			}
		} );
		dialog.addEventListener( 'keydown', ( event ) => {
			// At its real size, the arrow keys scroll the photo.
			if ( items.length < 2 || dialog.classList.contains( 'is-actual' ) || ( event.key !== 'ArrowLeft' && event.key !== 'ArrowRight' ) ) {
				return;
			}
			event.preventDefault();
			const forward = ( event.key === 'ArrowRight' ) !== ( getComputedStyle( dialog ).direction === 'rtl' );
			move( forward ? 1 : -1 );
		} );
		window.addEventListener( 'resize', () => dialog.open && measure() );

		return ( from, photos, start, shown ) => {
			items = photos;
			index = start;
			onShow = shown;
			previous.hidden = next.hidden = photos.length < 2;
			// The colours behind the photo on the page: a logo made for them stays readable.
			let behind = from;
			while ( behind && /^(transparent|rgba\(.*, 0(\.\d+)?\)|color\(.*\/.*\))$/.test( getComputedStyle( behind ).backgroundColor ) ) {
				behind = behind.parentElement;
			}
			dialog.style.backgroundColor = behind ? getComputedStyle( behind ).backgroundColor : '';
			dialog.style.color = behind ? getComputedStyle( from ).color : '';
			dialog.showModal();
			paint();
		};
	}

	function initEnlarge( gallery, thumbs, show ) {
		const enlarge = gallery.querySelector( '.invoiceninja-gallery__enlarge' );
		if ( ! enlarge || ! window.HTMLDialogElement ) {
			return;
		}
		enlarge.hidden = false;
		enlarge.addEventListener( 'click', () => {
			const photos = thumbs.filter( ( thumb ) => thumb.hasAttribute( 'data-full' ) );
			const current = photos.findIndex( ( thumb ) => thumb.getAttribute( 'aria-pressed' ) === 'true' );
			viewer = viewer || makeViewer();
			viewer( gallery, photos.length ? photos : [ enlarge ], Math.max( 0, current ), photos.length ? show : null );
		} );
	}

	function initGalleries() {
		document.querySelectorAll( '[data-invoiceninja-gallery]' ).forEach( ( gallery ) => {
			const thumbs = Array.prototype.slice.call( gallery.querySelectorAll( '.invoiceninja-gallery__thumb' ) );
			if ( thumbs.length < 2 ) {
				initEnlarge( gallery, [], null );
				return;
			}
			const main = document.getElementById( thumbs[ 0 ].getAttribute( 'aria-controls' ) );
			if ( ! main ) {
				return;
			}
			const show = ( thumb ) => {
				thumbs.forEach( ( other ) => other.setAttribute( 'aria-pressed', other === thumb ? 'true' : 'false' ) );
				const srcset = thumb.getAttribute( 'data-srcset' );
				if ( srcset ) {
					main.setAttribute( 'srcset', srcset );
				} else {
					main.removeAttribute( 'srcset' );
				}
				main.src = thumb.getAttribute( 'data-src' );
				main.alt = thumb.getAttribute( 'data-alt' ) || '';
			};
			initEnlarge( gallery, thumbs, show );
			thumbs.forEach( ( thumb, index ) => {
				thumb.addEventListener( 'click', () => show( thumb ) );
				// Arrow keys move between the photos (and show them); Home and End jump to the ends.
				thumb.addEventListener( 'keydown', ( event ) => {
					const rtl = getComputedStyle( gallery ).direction === 'rtl';
					const keys = { ArrowRight: rtl ? -1 : 1, ArrowDown: 1, ArrowLeft: rtl ? 1 : -1, ArrowUp: -1 };
					let next = null;
					if ( keys[ event.key ] ) {
						next = ( index + keys[ event.key ] + thumbs.length ) % thumbs.length;
					} else if ( event.key === 'Home' ) {
						next = 0;
					} else if ( event.key === 'End' ) {
						next = thumbs.length - 1;
					}
					if ( next !== null ) {
						event.preventDefault();
						thumbs[ next ].focus();
						show( thumbs[ next ] );
					}
				} );
			} );
		} );
	}

	function init() {
		initShops();
		initSteppers();
		initGalleries();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
