import { beforeEach, describe, expect, it, vi } from 'vitest';
import { polling, getEntries, getAuthors, getHashtags } from '../api';

// Mock rxjs/ajax
vi.mock( 'rxjs/ajax', () => ( {
	ajax: vi.fn( ( settings ) => settings ),
} ) );

// Mock getCurrentTimestamp
vi.mock( '../../utils/utils', () => ( {
	getCurrentTimestamp: vi.fn(),
} ) );

import { getCurrentTimestamp } from '../../utils/utils';

describe( 'api service', () => {
	describe( 'getEntries', () => {
		const baseConfig = {
			endpoint_url: 'https://example.com/wp-json/liveblog/v1/123/',
			latest_entry_id: '100',
			latest_entry_timestamp: '1734567800',
			cross_domain: false,
		};

		const newestEntry = {
			id: '150',
			timestamp: 1734567900,
		};

		it( 'should use "latest" for page 1 to avoid stale cached data', () => {
			const result = getEntries( 1, baseConfig, newestEntry );

			expect( result.url ).toBe(
				'https://example.com/wp-json/liveblog/v1/123/get-entries/1/latest'
			);
		} );

		it( 'should use newestEntry for page 2+ for consistent pagination', () => {
			const result = getEntries( 2, baseConfig, newestEntry );

			expect( result.url ).toBe(
				'https://example.com/wp-json/liveblog/v1/123/get-entries/2/150-1734567900'
			);
		} );

		it( 'should fall back to config values for page 2+ when newestEntry is empty', () => {
			const emptyNewestEntry = {};
			const result = getEntries( 3, baseConfig, emptyNewestEntry );

			expect( result.url ).toBe(
				'https://example.com/wp-json/liveblog/v1/123/get-entries/3/100-1734567800'
			);
		} );
	} );

	describe( 'polling', () => {
		const baseConfig = {
			endpoint_url: 'https://example.com/wp-json/liveblog/v1/123/',
			refresh_interval: '10', // 10 seconds (matches PHP REFRESH_INTERVAL constant)
			cross_domain: false,
		};

		beforeEach( () => {
			vi.clearAllMocks();
		} );

		it( 'should round both start and end timestamps to bucket boundaries', () => {
			// Current time: 1734567895 (not on a 10-second boundary)
			getCurrentTimestamp.mockReturnValue( 1734567895 );

			// Newest entry timestamp: 1734567883 (not on a 10-second boundary)
			const newestEntryTimestamp = 1734567883;

			const result = polling( newestEntryTimestamp, baseConfig );

			// refresh_interval is 10 seconds
			// Start: (1734567883 + 1) / 10 = 173456788.4 -> floor -> 173456788 * 10 = 1734567880
			// End: 1734567895 / 10 = 173456789.5 -> floor -> 173456789 * 10 = 1734567890
			expect( result.url ).toBe(
				'https://example.com/wp-json/liveblog/v1/123/entries/1734567880/1734567890/'
			);
		} );

		it( 'should produce identical URLs for clients with timestamps in the same bucket', () => {
			getCurrentTimestamp.mockReturnValue( 1734567895 );

			// All clients have newestEntryTimestamp in the same 10-second bucket (1734567880-1734567889)
			// After +1 and floor division by 10, they all map to bucket 1734567880
			// Client A: (1734567880 + 1) / 10 = 173456788.1 -> 173456788 * 10 = 1734567880
			const resultA = polling( 1734567880, baseConfig );

			// Client B: (1734567885 + 1) / 10 = 173456788.6 -> 173456788 * 10 = 1734567880
			const resultB = polling( 1734567885, baseConfig );

			// Client C: (1734567888 + 1) / 10 = 173456788.9 -> 173456788 * 10 = 1734567880
			const resultC = polling( 1734567888, baseConfig );

			// All should produce the same URL (same 10-second bucket)
			expect( resultA.url ).toBe( resultB.url );
			expect( resultB.url ).toBe( resultC.url );
			expect( resultA.url ).toBe(
				'https://example.com/wp-json/liveblog/v1/123/entries/1734567880/1734567890/'
			);
		} );

		it( 'should handle zero newestEntryTimestamp', () => {
			getCurrentTimestamp.mockReturnValue( 1734567890 );

			const result = polling( 0, baseConfig );

			// Start: (0 + 1) / 10 = 0.1 -> floor -> 0 * 10 = 0
			// End: 1734567890 / 10 = 173456789 * 10 = 1734567890
			expect( result.url ).toBe(
				'https://example.com/wp-json/liveblog/v1/123/entries/0/1734567890/'
			);
		} );

		it( 'should handle different refresh intervals', () => {
			getCurrentTimestamp.mockReturnValue( 1734567895 );

			const config = { ...baseConfig, refresh_interval: '30' }; // 30 seconds
			const result = polling( 1734567883, config );

			// Start: (1734567883 + 1) / 30 = 57818929.47 -> floor -> 57818929 * 30 = 1734567870
			// End: 1734567895 / 30 = 57818929.83 -> floor -> 57818929 * 30 = 1734567870
			expect( result.url ).toBe(
				'https://example.com/wp-json/liveblog/v1/123/entries/1734567870/1734567870/'
			);
		} );
	} );

	describe.each( [
		[ 'getAuthors', getAuthors, 3, 'authors' ],
		[ 'getHashtags', getHashtags, 2, 'hashtags' ],
	] )( '%s', ( name, search, index, route ) => {
		const configFor = ( base ) => {
			const autocomplete = [];
			autocomplete[ index ] = { url: `${ base }123/${ route }/` };
			return { autocomplete, nonce: 'abc', cross_domain: false };
		};
		const term = '..\\..\\wp\\v2\\users?_method=POST&a=b#c';

		it( 'appends a plain term unchanged', () => {
			const result = search(
				'jane-doe',
				configFor( 'https://example.com/wp-json/liveblog/v1/' )
			);

			expect( result.url ).toBe(
				`https://example.com/wp-json/liveblog/v1/123/${ route }/jane-doe`
			);
		} );

		it( 'keeps an encoded term inside the route with pretty permalinks', () => {
			const url = new URL(
				search(
					term,
					configFor( 'https://example.com/wp-json/liveblog/v1/' )
				).url
			);

			expect(
				url.pathname.startsWith(
					`/wp-json/liveblog/v1/123/${ route }/`
				)
			).toBe( true );
			expect(
				decodeURIComponent( url.pathname.split( '/' ).pop() )
			).toBe( term );
			expect( url.search ).toBe( '' );
			expect( url.hash ).toBe( '' );
		} );

		it( 'keeps an encoded term inside rest_route with plain permalinks', () => {
			const url = new URL(
				search(
					term + '&rest_route=/wp/v2/users',
					configFor( 'https://example.com/?rest_route=/liveblog/v1/' )
				).url
			);

			expect( [ ...url.searchParams.keys() ] ).toEqual( [
				'rest_route',
			] );
			expect( url.searchParams.get( 'rest_route' ) ).toBe(
				`/liveblog/v1/123/${ route }/${ term }&rest_route=/wp/v2/users`
			);
			expect( url.hash ).toBe( '' );
		} );
	} );
} );
