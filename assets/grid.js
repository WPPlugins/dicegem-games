/* DiceGem games grid: a click on a card plays that game above the grid. Without JS the card links to the game page. */
document.addEventListener( 'click', function ( event ) {
	const card = event.target instanceof Element && event.target.closest( '.dicegem-card[data-play]' );
	if ( ! card || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
		return;
	}
	const player = card.closest( '.dicegem-grid' ).querySelector( '.dicegem-grid__player' );
	const frame = player.querySelector( '.dicegem-frame' );
	const iframe = frame.querySelector( 'iframe' );
	const note = player.querySelector( '.dicegem-note' );
	event.preventDefault();
	frame.style.cssText = card.dataset.frameStyle;
	iframe.title = card.dataset.title;
	iframe.src = card.dataset.play;
	if ( note ) {
		note.hidden = ! card.hasAttribute( 'data-casino' );
	}
	player.hidden = false;
	player.scrollIntoView( { behavior: 'smooth', block: 'nearest' } );
} );
