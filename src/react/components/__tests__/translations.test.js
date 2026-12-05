import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { resetLocaleData, setLocaleData } from '@wordpress/i18n';

import UpdateButton from '../UpdateButton';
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
				'': { plural_forms: 'nplurals=2; plural=n != 1;' },
				'%d new entry available': [
					'%d neuer Eintrag verfügbar',
					'%d neue Einträge verfügbar',
				],
				'There are no entries on this page.': [
					'Auf dieser Seite gibt es keine Einträge.',
				],
			},
			'liveblog'
		);
	} );

	afterEach( () => resetLocaleData( undefined, 'liveblog' ) );

	it( 'translates the new entries button with plural forms', () => {
		expect( render( <UpdateButton polling={ [ 1 ] } /> ) ).toBe(
			'1 neuer Eintrag verfügbar'
		);
		expect( render( <UpdateButton polling={ [ 1, 2 ] } /> ) ).toBe(
			'2 neue Einträge verfügbar'
		);
	} );

	it( 'translates the empty page message', () => {
		expect( render( <Entries entries={ [] } loading={ false } /> ) ).toBe(
			'Auf dieser Seite gibt es keine Einträge.'
		);
	} );
} );
