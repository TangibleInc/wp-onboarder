/**
 * Remember that a "setup pending" notice was closed.
 *
 * WordPress adds the close button and removes the notice; this only tells the
 * site, so the notice stays closed on the next page.
 */
document.addEventListener( 'click', function ( event ) {
	const button = event.target.closest ? event.target.closest( '.notice-dismiss' ) : null;
	const notice = button ? button.closest( '[data-tangible-onboarder-notice]' ) : null;
	if ( ! notice ) {
		return;
	}
	window.fetch( notice.dataset.url, {
		method: 'POST',
		credentials: 'same-origin',
		keepalive: true,
		body: new URLSearchParams( {
			action: 'tangible_onboarder_dismiss_notice',
			plugin: notice.dataset.tangibleOnboarderNotice,
			_wpnonce: notice.dataset.nonce,
		} ),
	} );
} );
