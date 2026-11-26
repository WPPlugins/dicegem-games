/* DiceGem game frames: the Play button loads the game, the full screen button enlarges it. Without JS the game loads by itself (noscript). */
document.addEventListener( 'click', function ( event ) {
	if ( ! ( event.target instanceof Element ) ) {
		return;
	}
	const poster = event.target.closest( '.dicegem-poster' );
	if ( poster ) {
		const iframe = poster.parentElement.querySelector( 'iframe[data-src]' );
		iframe.src = iframe.dataset.src;
		iframe.hidden = false;
		poster.remove();
		iframe.focus();
		return;
	}
	const full = event.target.closest( '.dicegem-full' );
	if ( full ) {
		full.parentElement.previousElementSibling.requestFullscreen().catch( function () {} );
	}
} );
if ( document.fullscreenEnabled ) {
	document.querySelectorAll( '.dicegem-full' ).forEach( function ( button ) {
		button.hidden = false;
	} );
}
