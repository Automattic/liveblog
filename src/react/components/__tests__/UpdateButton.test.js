import { afterEach, describe, expect, it } from 'vitest';
import React from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { resetLocaleData, setLocaleData } from '@wordpress/i18n';
import UpdateButton from '../UpdateButton';

const render = ( count ) =>
	renderToStaticMarkup(
		<UpdateButton
			polling={ Array.from( { length: count } ) }
			click={ () => {} }
		/>
	);

describe( 'UpdateButton', () => {
	afterEach( () => {
		resetLocaleData( undefined, 'liveblog' );
	} );

	it( 'uses the singular for one entry', () => {
		expect( render( 1 ) ).toContain( '1 new entry available' );
	} );

	it( 'uses the plural for several entries', () => {
		expect( render( 3 ) ).toContain( '3 new entries available' );
	} );

	it( 'renders nothing when there are no new entries', () => {
		expect( render( 0 ) ).toBe( '' );
	} );

	it( 'shows the translated text', () => {
		setLocaleData(
			{
				'': { plural_forms: 'nplurals=2; plural=n > 1;' },
				'%d new entry available': [
					'%d nouvelle entrée disponible',
					'%d nouvelles entrées disponibles',
				],
			},
			'liveblog'
		);

		expect( render( 3 ) ).toContain( '3 nouvelles entrées disponibles' );
	} );
} );
