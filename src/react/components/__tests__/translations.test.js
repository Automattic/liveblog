import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { resetLocaleData, setLocaleData } from '@wordpress/i18n';

import Entries from '../Entries';

globalThis.IS_REACT_ACT_ENVIRONMENT = true;

const render = ( element ) => {
	const container = document.createElement( 'div' );
	act( () => createRoot( container ).render( element ) );
	return container.textContent;
};

describe( 'visitor-facing strings', () => {
	beforeEach( () => {
		setLocaleData(
			{
				'There are no entries on this page.': [
					'Auf dieser Seite gibt es keine Einträge.',
				],
			},
			'liveblog'
		);
	} );

	afterEach( () => resetLocaleData( undefined, 'liveblog' ) );

	it( 'translates the empty page message', () => {
		expect( render( <Entries entries={ [] } loading={ false } /> ) ).toBe(
			'Auf dieser Seite gibt es keine Einträge.'
		);
	} );
} );
