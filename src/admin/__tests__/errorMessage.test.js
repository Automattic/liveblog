import { afterEach, describe, expect, it } from 'vitest';
import { resetLocaleData, setLocaleData } from '@wordpress/i18n';

import { getErrorMessage } from '../errorMessage';

describe( 'getErrorMessage', () => {
	afterEach( () => resetLocaleData( undefined, 'liveblog' ) );

	it( 'shows the message from the response body', () => {
		expect(
			getErrorMessage(
				{
					status: 403,
					statusText: '',
					responseJSON: { message: 'Not allowed.' },
				},
				'error'
			)
		).toBe( 'Error 403: Not allowed.' );
	} );

	it( 'falls back to the status text', () => {
		expect(
			getErrorMessage( { status: 500, statusText: 'Oops' }, 'error' )
		).toBe( 'Error 500: Oops' );
	} );

	it( 'shows the text status without an HTTP status', () => {
		expect( getErrorMessage( { status: 0 }, 'timeout' ) ).toBe(
			'Error: timeout'
		);
	} );

	it( 'is translated', () => {
		setLocaleData(
			{ 'Error %1$d: %2$s': [ 'Fehler %1$d: %2$s' ] },
			'liveblog'
		);

		expect(
			getErrorMessage(
				{ status: 403, responseJSON: { message: 'Nein.' } },
				'error'
			)
		).toBe( 'Fehler 403: Nein.' );
	} );
} );
