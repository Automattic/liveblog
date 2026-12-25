import { dateI18n } from '@wordpress/date';
import { _x, sprintf } from '@wordpress/i18n';

export const getLastOfObject = ( object ) =>
	object[ Object.keys( object )[ Object.keys( object ).length - 1 ] ];

export const getFirstOfObject = ( object ) =>
	object[ Object.keys( object )[ 0 ] ];

export const getItemOfObject = ( object, key ) =>
	object[ Object.keys( object )[ key ] ];

/**
 * Apply updated entries to current entries.
 * @param {Object} currentEntries
 * @param {Array}  newEntries
 */
export const applyUpdate = ( currentEntries, newEntries ) =>
	newEntries.reduce(
		( accumulator, entry ) => {
			const id = `id_${ entry.id }`;

			if ( entry.type === 'new' ) {
				accumulator = {
					...accumulator,
					[ id ]: entry,
				};
			}

			if ( entry.type === 'update' ) {
				if ( Object.prototype.hasOwnProperty.call( accumulator, id ) ) {
					accumulator[ id ] = entry;
				} else {
					accumulator = {
						...accumulator,
						[ id ]: entry,
					};
				}
			}

			if ( entry.type === 'delete' ) {
				delete accumulator[ id ];
			}

			return accumulator;
		},
		{ ...currentEntries }
	);

/**
 * Apply updated events to current events.
 * @param {Object} currentEntries
 * @param {Array}  newEntries
 */
export const eventsApplyUpdate = ( currentEntries, newEntries ) => {
	let promoted = false;

	const events = newEntries.reduce(
		( accumulator, entry ) => {
			const id = `id_${ entry.id }`;

			if ( entry.type === 'new' && entry.key_event ) {
				accumulator = {
					[ id ]: entry,
					...accumulator,
				};
			}

			const isListed = Object.prototype.hasOwnProperty.call(
				accumulator,
				id
			);

			// An existing entry can be made a key event by editing it.
			if ( entry.type === 'update' && entry.key_event && ! isListed ) {
				promoted = true;
			}

			if ( isListed || entry.key_event ) {
				accumulator[ id ] = entry;
			}

			if ( ! entry.key_event || entry.type === 'delete' ) {
				delete accumulator[ id ];
			}

			return accumulator;
		},
		{ ...currentEntries }
	);

	if ( ! promoted ) {
		return events;
	}

	// Keep the newest event first after adding an older entry.
	return Object.fromEntries(
		Object.entries( events ).sort(
			( [ , a ], [ , b ] ) => b.entry_time - a.entry_time
		)
	);
};

/**
 * Apply updates from polling to current entries
 * @param {Object}  currentEntries
 * @param {Array}   newEntries
 * @param {boolean} renderNewEntries
 */
export const pollingApplyUpdate = (
	currentEntries,
	newEntries,
	renderNewEntries
) =>
	newEntries.reduce(
		( accumulator, entry ) => {
			const id = `id_${ entry.id }`;

			if ( entry.type === 'new' && renderNewEntries ) {
				accumulator = {
					[ id ]: entry,
					...accumulator,
				};
			}

			if (
				entry.type === 'update' &&
				Object.prototype.hasOwnProperty.call( accumulator, id )
			) {
				accumulator[ id ] = entry;
			}

			if ( entry.type === 'delete' ) {
				delete accumulator[ id ];
			}

			return accumulator;
		},
		{ ...currentEntries }
	);

/**
 * Determine whether we should render new entries or prompt the user that a new entry is available.
 * Will return false if the user is not on page one or if the user is on page 1 but the latest
 * entry is not on the screen.
 * @param {number} page
 * @param {Object} entries
 * @param {Object} polling
 */
export const shouldRenderNewEntries = ( page, entries, polling ) => {
	if ( page !== 1 ) {
		return false;
	}
	if ( Object.keys( polling ).length > 0 ) {
		return false;
	}
	const element = document.getElementById( Object.keys( entries )[ 0 ] );
	if ( ! element ) {
		return true;
	}
	return element.getBoundingClientRect().y > 0;
};

/**
 * Determine the newest entry from current and updated entries
 * @param {Object} current
 * @param {Object} update
 * @param {Array}  entries
 */
export const getNewestEntry = ( current, update, entries = false ) => {
	if ( ! current && ! update ) {
		return false;
	}
	if ( ! update ) {
		return current;
	}
	if ( ! current && update ) {
		return update;
	}
	if ( update.type === 'delete' && update.id === current.id && entries ) {
		return getItemOfObject( entries, 1 );
	}
	if ( current.timestamp > update.timestamp ) {
		return current;
	}
	return update;
};

/**
 * Returns a formatted string indicating how long ago a timestamp was.
 * Uses Intl.RelativeTimeFormat for locale-aware formatting.
 *
 * @param {number} timestamp Unix timestamp in seconds (UTC).
 * @param {string} locale    WordPress locale (e.g., "de_DE"). Defaults to "en_US".
 * @return {string} Human-readable time difference (e.g., "5 minutes ago", "vor 5 Minuten").
 */
export const timeAgo = ( timestamp, locale = 'en_US' ) => {
	const seconds = Math.floor( Date.now() / 1000 ) - timestamp;

	// Convert WordPress locale format (de_DE) to BCP 47 format (de-DE). Drop
	// variants such as de_DE_formal, which aren't valid language tags.
	const bcp47Locale = locale.split( '_' ).slice( 0, 2 ).join( '-' );

	const rtf = new Intl.RelativeTimeFormat( bcp47Locale, { numeric: 'auto' } );

	// Determine the appropriate unit and value
	const absSeconds = Math.abs( seconds );
	if ( absSeconds < 60 ) {
		return rtf.format( -seconds, 'second' );
	}
	if ( absSeconds < 3600 ) {
		return rtf.format( -Math.round( seconds / 60 ), 'minute' );
	}
	if ( absSeconds < 86400 ) {
		return rtf.format( -Math.round( seconds / 3600 ), 'hour' );
	}
	if ( absSeconds < 2592000 ) {
		// 30 days
		return rtf.format( -Math.round( seconds / 86400 ), 'day' );
	}
	if ( absSeconds < 31536000 ) {
		// 365 days
		return rtf.format( -Math.round( seconds / 2592000 ), 'month' );
	}
	return rtf.format( -Math.round( seconds / 31536000 ), 'year' );
};

/**
 * Returns a formatted string from timestamp, in the site's language.
 *
 * @param {number} timestamp      Unix timestamp in seconds.
 * @param {number} utcOffset      UTC offset in minutes (fallback for legacy/missing timezone_string).
 * @param {string} timeFormat     PHP date format string.
 * @param {string} timezoneString Optional timezone string or UTC offset (e.g. "Europe/Paris" or "+05:00").
 * @return {string} Formatted date/time string.
 */
export const formattedTime = (
	timestamp,
	utcOffset,
	timeFormat,
	timezoneString = null
) =>
	dateI18n(
		timeFormat,
		timestamp * 1000,
		timezoneString || parseInt( utcOffset, 10 )
	);

/**
 * Returns an entry's date and time, as the key events timeline shows them.
 *
 * @param {number} timestamp Unix timestamp in seconds.
 * @param {Object} config    Front-end settings with the site's date, time and timezone options.
 * @return {string} Formatted date and time.
 */
export const formattedDateTime = ( timestamp, config ) =>
	sprintf(
		/* translators: 1: entry date, 2: entry time */
		_x( '%1$s - %2$s', 'entry date and time', 'liveblog' ),
		formattedTime(
			timestamp,
			config.utc_offset,
			config.date_format,
			config.timezone_string
		),
		formattedTime(
			timestamp,
			config.utc_offset,
			config.time_format,
			config.timezone_string
		)
	);

export const getCurrentTimestamp = () => Math.floor( Date.now() / 1000 );

export const getPollingPages = ( current, next ) => {
	if ( ! next ) {
		return current;
	}
	return Math.max( next, 1 );
};

/**
 * Per-provider embed handling.
 *
 * Each provider declares:
 *  - hasMarkup: detects whether an entry element contains that provider's embed.
 *  - isLoaded:  whether the provider SDK is already available on the page.
 *  - process:   re-parse the given element once the SDK is available (used when
 *               the SDK was already loaded by an earlier entry).
 *
 * When a provider's markup is present but its SDK has not been loaded yet, the
 * SDK is injected on demand (see loadEmbedSdk). The SDKs auto-process any markup
 * present in the document when they first load, so we only need to call `process`
 * for entries rendered after the SDK is already available.
 */
export const embedProviders = {
	facebook: {
		// Modern HTML5 format (<div class="fb-post">) and legacy XFBML (<fb:post>)
		// from older cached embeds.
		hasMarkup: ( element ) =>
			!! element.querySelector(
				'.fb-post, .fb-video, .fb-page, .fb-comments'
			) ||
			element.getElementsByTagName( 'fb:post' ).length > 0 ||
			element.getElementsByTagName( 'fb:video' ).length > 0,
		isLoaded: () => !! ( window.FB && window.FB.XFBML ),
		process: ( element ) => window.FB.XFBML.parse( element ),
	},
	twitter: {
		hasMarkup: ( element ) =>
			!! element.querySelector( '.twitter-tweet, .twitter-timeline' ),
		isLoaded: () => !! ( window.twttr && window.twttr.widgets ),
		process: ( element ) => {
			Array.from( element.querySelectorAll( '.twitter-tweet' ) ).forEach(
				( ele ) => {
					window.twttr.widgets.load( ele );
				}
			);
		},
	},
	instagram: {
		hasMarkup: ( element ) =>
			!! element.querySelector( '.instagram-media' ),
		isLoaded: () => !! ( window.instgrm && window.instgrm.Embeds ),
		process: () => window.instgrm.Embeds.process(),
	},
	reddit: {
		hasMarkup: ( element ) =>
			!! element.querySelector( '.reddit-embed, .reddit-card' ),
		// Reddit's widgets.js exposes no reliable re-process API; it scans the
		// document when it loads, so we only inject it on demand and never re-process.
		isLoaded: () => false,
		process: () => {},
	},
};

/**
 * Inject a provider SDK script once. The SDK auto-processes any matching markup
 * already in the document when it loads. Re-uses the same `${name}-js` handle
 * WordPress would have used, so the script is only ever injected a single time.
 *
 * @param {string} name The provider name (e.g. 'twitter').
 * @param {string} src  The SDK script URL.
 */
export const loadEmbedSdk = ( name, src ) => {
	if ( document.getElementById( `${ name }-js` ) ) {
		return;
	}

	const script = document.createElement( 'script' );
	script.id = `${ name }-js`;
	script.async = true;
	script.src = src;
	document.body.appendChild( script );
};

/**
 * Lazy-load provider SDKs and process embeds for a rendered entry element.
 *
 * Only loads a provider's SDK when that provider's embed markup is actually
 * present, and only loads each SDK once. Provider SDK URLs come from the
 * server-side `liveblog_embed_sdks` filter via window.liveblog_settings.
 *
 * @param {HTMLElement} element The rendered entry element to scan.
 */
export const triggerOembedLoad = ( element ) => {
	const sdks =
		( window.liveblog_settings && window.liveblog_settings.embed_sdks ) ||
		{};

	Object.keys( embedProviders ).forEach( ( name ) => {
		const provider = embedProviders[ name ];

		if ( ! element || ! provider.hasMarkup( element ) ) {
			return;
		}

		if ( provider.isLoaded() ) {
			// SDK already on the page: process this newly rendered entry.
			provider.process( element );
		} else if ( sdks[ name ] ) {
			// SDK not loaded yet: inject it. It will process existing markup on load.
			loadEmbedSdk( name, sdks[ name ] );
		}
	} );

	window.dispatchEvent( new CustomEvent( 'omembedTrigger' ) );
};

/**
 * Get the correct id of which entry to scroll to on pagination
 * @param {Array}  entries
 * @param {string} key
 */
export const getScrollToId = ( entries, key ) => {
	if ( key === 'first' ) {
		return `id_${ entries[ 0 ].id }`;
	}

	if ( key === 'last' ) {
		return `id_${ entries[ entries.length - 1 ].id }`;
	}

	return `id_${ entries[ 0 ].id }`;
};

/**
 * Get the most suitable image size.
 * @param {Object} sizes
 * @param {string} defaultSize
 */
export const getImageSize = ( sizes, defaultSize ) => {
	if ( ! sizes ) {
		return '';
	}
	if ( sizes[ defaultSize ] ) {
		return sizes[ defaultSize ].source_url || sizes[ defaultSize ].url;
	}
	if ( sizes.full ) {
		return sizes.full.source_url || sizes.full.url;
	}
	return '';
};

// Matches a standalone /key command at the start of the content,
// after whitespace or straight after a tag, but not inside a tag.
const keyCommandRegex = /(^|[\s>])(?<!<[^<>]*)\/key(?![\w-])/;

/**
 * Check if the content contains the /key command.
 * @param {string} content
 */
export const hasKeyCommand = ( content ) =>
	keyCommandRegex.test( content || '' );

/**
 * Remove the /key command from the content, along with a
 * paragraph that holds nothing else.
 * @param {string} content
 */
export const stripKeyCommand = ( content ) =>
	( content || '' )
		.replace(
			/<p(?:\s[^>]*)?>\s*(?:<span[^>]*>)?\s*\/key\s*(?:<\/span>)?\s*<\/p>/g,
			''
		)
		.replace(
			new RegExp( `${ keyCommandRegex.source }[ \\t]?`, 'g' ),
			'$1'
		);

/**
 * Add the /key command to the content. It goes inside the first
 * paragraph so the key event summary still starts with the text.
 * @param {string} content
 */
export const addKeyCommand = ( content ) => {
	if ( hasKeyCommand( content ) ) {
		return content;
	}

	const firstParagraph = /^\s*<p(?:\s[^>]*)?>/.exec( content );
	if ( firstParagraph ) {
		const index = firstParagraph[ 0 ].length;
		return `${ content.slice( 0, index ) }/key ${ content.slice( index ) }`;
	}

	return `/key ${ content }`;
};
