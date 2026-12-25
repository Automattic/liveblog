import { __, sprintf } from '@wordpress/i18n';

/**
 * Builds the message shown when saving the liveblog meta box fails.
 *
 * Prefers the translated message in the response body over the HTTP reason
 * phrase, which is English, and empty over HTTP/2.
 *
 * @param {Object} xhr    The jQuery XHR object.
 * @param {string} status jQuery's text status, such as "error" or "timeout".
 * @return {string} The message to show.
 */
export const getErrorMessage = ( xhr, status ) => {
	const message = xhr.responseJSON?.message || xhr.statusText || status;

	if ( xhr.status && xhr.status > 200 ) {
		return sprintf(
			/* translators: 1: HTTP status code, 2: error message */
			__( 'Error %1$d: %2$s', 'liveblog' ),
			xhr.status,
			message
		);
	}

	return sprintf(
		/* translators: %s: error message */
		__( 'Error: %s', 'liveblog' ),
		message
	);
};
