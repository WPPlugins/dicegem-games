/* DiceGem Games admin page: copy buttons, the delete confirmation, the game pages import (batch by batch with a progress bar) and the Games tab (search, categories, preview, page switches). Without JS the import form starts the import in the background. */
( function () {
	const data = window.dicegemAdmin || {};
	const message = ( text, a, b ) => text.replace( '%1$d', a ).replace( '%2$d', b ).replace( '%d', a );

	async function copyText( text ) {
		if ( navigator.clipboard && window.isSecureContext ) {
			return navigator.clipboard.writeText( text );
		}
		// Plain http admin: the clipboard API is not available, so copy through a selection.
		const field = document.createElement( 'textarea' );
		field.value = text;
		field.style.position = 'fixed';
		field.style.opacity = '0';
		document.body.appendChild( field );
		field.select();
		document.execCommand( 'copy' );
		field.remove();
	}

	document.addEventListener( 'click', async ( event ) => {
		const button = event.target instanceof Element && event.target.closest( '[data-dicegem-copy]' );
		if ( ! button ) {
			return;
		}
		const source = document.getElementById( button.dataset.dicegemCopy );
		const label = button.dataset.label || button.textContent;
		button.dataset.label = label;
		await copyText( source ? source.textContent : button.dataset.dicegemCopy );
		button.textContent = data.copied;
		setTimeout( () => {
			button.textContent = label;
		}, 2000 );
	} );

	async function post( body ) {
		const response = await fetch( data.url, { method: 'POST', body, credentials: 'same-origin' } );
		const json = await response.json();
		if ( ! json.success ) {
			throw new Error( json.data || response.status );
		}
		return json.data;
	}

	/* Imports every batch; makeBody() returns the request fields, onProgress gets ( done, total ). */
	async function runImport( makeBody, onProgress ) {
		const totals = { created: 0, updated: 0 };
		for ( let offset = 0; ; ) {
			const body = makeBody();
			body.set( 'offset', offset );
			const batch = await post( body );
			offset = batch.offset;
			totals.created += batch.created;
			totals.updated += batch.updated;
			onProgress( offset, batch.total );
			if ( batch.done ) {
				return totals;
			}
		}
	}

	function showProgress( bar, status ) {
		bar.hidden = false;
		return ( done, total ) => {
			bar.max = total || 1;
			bar.value = done;
			status.textContent = message( data.progress, done, total );
		};
	}

	const remove = document.getElementById( 'dicegem-delete' );
	if ( remove ) {
		remove.addEventListener( 'submit', ( event ) => {
			if ( ! window.confirm( remove.dataset.confirm ) ) {
				event.preventDefault();
			}
		} );
	}

	// Start tab: create or update the games section.
	const form = document.getElementById( 'dicegem-import' );
	if ( form ) {
		const button = form.querySelector( 'button[type="submit"]' );
		const status = form.querySelector( '.dicegem-import__status' );

		/* After an import the numbers on the page are stale: take the fresh ones from a new copy of this page. */
		const refreshStats = async () => {
			const response = await fetch( window.location.href, { credentials: 'same-origin' } );
			const fresh = new DOMParser().parseFromString( await response.text(), 'text/html' ).getElementById( 'dicegem-stats' );
			if ( fresh ) {
				document.getElementById( 'dicegem-stats' ).replaceWith( fresh );
			}
		};

		form.addEventListener( 'submit', async ( event ) => {
			event.preventDefault();
			button.disabled = true;
			try {
				const totals = await runImport( () => new FormData( form ), showProgress( form.querySelector( 'progress' ), status ) );
				await refreshStats().catch( () => {} );
				button.textContent = button.dataset.update;
				form.querySelector( '.dicegem-section__open' ).hidden = false;
				status.textContent = message( data.done, totals.created, totals.updated );
			} catch ( error ) {
				status.textContent = data.error;
			}
			button.disabled = false;
		} );
	}

	// Games tab.
	const list = document.querySelector( '.dicegem-games' );
	if ( ! list ) {
		return;
	}
	const cards = Array.from( list.children );
	const search = document.getElementById( 'dicegem-search' );
	const chips = Array.from( document.querySelectorAll( '[data-dicegem-category]' ) );
	const count = document.getElementById( 'dicegem-count' );
	const empty = document.getElementById( 'dicegem-empty' );
	const bulk = document.getElementById( 'dicegem-bulk' );
	const bulkSwitch = bulk && bulk.querySelector( '[role="switch"]' );
	const bulkStatus = document.getElementById( 'dicegem-bulk-status' );
	let category = '';

	const setSwitch = ( button, on ) => button.setAttribute( 'aria-checked', on ? 'true' : 'false' );
	const isOn = ( button ) => button.getAttribute( 'aria-checked' ) === 'true';
	const params = ( action, nonce, fields ) => new URLSearchParams( { action, _ajax_nonce: nonce, ...fields } );

	function filter() {
		const query = search.value.trim().toLowerCase();
		let shown = 0;
		for ( const card of cards ) {
			card.hidden = ( category && card.dataset.category !== category ) || ( query && ! card.dataset.title.includes( query ) );
			shown += card.hidden ? 0 : 1;
		}
		count.textContent = message( shown === 1 ? data.shownOne : data.shownMany, shown );
		empty.hidden = shown > 0;
		if ( bulk ) {
			bulk.hidden = ! category;
			if ( category ) {
				setSwitch( bulkSwitch, data.categories[ category ] );
			}
		}
	}

	search.addEventListener( 'input', filter );
	for ( const chip of chips ) {
		chip.addEventListener( 'click', () => {
			category = chip.dataset.dicegemCategory;
			for ( const other of chips ) {
				other.setAttribute( 'aria-pressed', other === chip ? 'true' : 'false' );
			}
			filter();
		} );
	}

	// Preview: the game plays in a dialog; closing it stops the game.
	const dialog = document.getElementById( 'dicegem-preview' );
	const frame = dialog.querySelector( '.dicegem-frame' );
	const iframe = frame.querySelector( 'iframe' );
	const note = dialog.querySelector( '.dicegem-note' );
	dialog.addEventListener( 'close', () => {
		iframe.src = 'about:blank';
	} );
	dialog.addEventListener( 'click', ( event ) => {
		if ( event.target === dialog || event.target.closest( '[data-dicegem-close]' ) ) {
			dialog.close();
		}
	} );

	list.addEventListener( 'click', async ( event ) => {
		const preview = event.target.closest( '[data-dicegem-play]' );
		if ( preview ) {
			dialog.querySelector( '.dicegem-preview__title' ).textContent = preview.dataset.title;
			frame.style.cssText = preview.dataset.frameStyle;
			iframe.title = preview.dataset.title;
			iframe.src = preview.dataset.dicegemPlay;
			if ( note ) {
				note.hidden = ! preview.hasAttribute( 'data-casino' );
			}
			dialog.showModal();
			return;
		}
		const toggle = event.target.closest( '[data-dicegem-page]' );
		if ( ! toggle || toggle.disabled ) {
			return;
		}
		const wanted = ! isOn( toggle );
		toggle.disabled = true;
		setSwitch( toggle, wanted );
		try {
			const result = await post( params( 'dicegem_game_page', data.nonce, { slug: toggle.dataset.dicegemPage, on: wanted ? 1 : 0 } ) );
			setSwitch( toggle, result.on );
			toggle.closest( 'li' ).toggleAttribute( 'data-excluded', ! wanted );
			bulkStatus.textContent = '';
		} catch ( error ) {
			setSwitch( toggle, ! wanted );
			bulkStatus.textContent = data.failed;
		}
		toggle.disabled = false;
	} );

	// A whole category on or off: saved first, then the pages follow through the same import as the Start tab.
	if ( bulk ) {
		bulkSwitch.addEventListener( 'click', async () => {
			const wanted = ! isOn( bulkSwitch );
			const changed = category;
			const toggles = cards.filter( ( card ) => card.dataset.category === changed ).map( ( card ) => card.querySelector( '[data-dicegem-page]' ) );
			bulkSwitch.disabled = true;
			try {
				await post( params( 'dicegem_category_pages', data.nonce, { category: changed, on: wanted ? 1 : 0 } ) );
				data.categories[ changed ] = wanted;
				setSwitch( bulkSwitch, wanted );
				for ( const toggle of toggles ) {
					toggle.disabled = true;
					setSwitch( toggle, wanted && ! toggle.closest( 'li' ).hasAttribute( 'data-excluded' ) );
				}
				const totals = await runImport( () => params( 'dicegem_import', data.importNonce, {} ), showProgress( bulk.querySelector( 'progress' ), bulkStatus ) );
				bulkStatus.textContent = message( data.done, totals.created, totals.updated );
				for ( const toggle of toggles ) {
					toggle.disabled = ! wanted;
				}
			} catch ( error ) {
				bulkStatus.textContent = typeof error.message === 'string' && isNaN( error.message ) ? error.message : data.failed;
			}
			bulk.querySelector( 'progress' ).hidden = true;
			bulkSwitch.disabled = false;
		} );
	}

	filter();
} )();
