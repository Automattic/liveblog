/**
 * The `@author` and `#hashtag` autocomplete sends the text after the trigger to
 * the server, so it must only search on text the user typed, and only for
 * terms the server-side regexes accept.
 */

/* global Range, DOMRect */

import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
	$createParagraphNode,
	$createTextNode,
	$getRoot,
	getNearestEditorFromDOMNode,
} from 'lexical';

import LexicalEditor from '../LexicalEditor';

globalThis.IS_REACT_ACT_ENVIRONMENT = true;

// jsdom has no layout; Lexical and the autocomplete menu measure ranges.
Range.prototype.getBoundingClientRect = () => new DOMRect();
Range.prototype.getClientRects = () => [];

let container;
let root;

beforeEach( () => {
	vi.spyOn( console, 'error' ).mockImplementation( () => {} );
} );

afterEach( async () => {
	await act( async () => root?.unmount() );
	container?.remove();
	vi.restoreAllMocks();
} );

async function renderEditor( props ) {
	container = document.createElement( 'div' );
	document.body.appendChild( container );
	root = createRoot( container );
	await act( async () => {
		root.render( <LexicalEditor onChange={ vi.fn() } { ...props } /> );
	} );
	return getNearestEditorFromDOMNode(
		container.querySelector( '[contenteditable]' )
	);
}

const update = ( editor, fn ) =>
	act( async () => editor.update( fn, { discrete: true } ) );

const typeParagraph = ( editor, text ) =>
	update( editor, () => {
		const textNode = $createTextNode( text );
		$getRoot().clear().append( $createParagraphNode().append( textNode ) );
		textNode.select();
	} );

describe( 'autocomplete trigger', () => {
	it.each( [ '@admin', '#news', '@..\\..\\wp\\v2\\users?a=b&c=d' ] )(
		'does not search when stored content ending in %s is loaded',
		async ( token ) => {
			const onSearch = vi.fn();
			await renderEditor( {
				onSearch,
				initialContent: `<p>Update ${ token }</p>`,
			} );

			expect( onSearch ).not.toHaveBeenCalled();
		}
	);

	it( 'does not search when only the caret moves into a token', async () => {
		const onSearch = vi.fn();
		const editor = await renderEditor( {
			onSearch,
			initialContent: '<p>Update @admin and more</p>',
		} );

		await update( editor, () => {
			$getRoot().getFirstDescendant().select( 13, 13 );
		} );

		expect( onSearch ).not.toHaveBeenCalled();
	} );

	it.each( [
		[ '@', '..\\..\\wp\\v2\\users' ],
		[ '@', 'adm?a=b&c=d' ],
		[ '@', 'a%2Fb' ],
		[ '#', 'a.b' ],
		[ '#', '..' ],
	] )(
		'does not search for a typed %s term outside the server character set: %s',
		async ( trigger, term ) => {
			const onSearch = vi.fn();
			const editor = await renderEditor( { onSearch } );

			await typeParagraph( editor, `Hi ${ trigger }${ term }` );

			expect( onSearch ).not.toHaveBeenCalled();
		}
	);

	it.each( [
		[ '@', 'jane-doe_2' ],
		[ '#', 'breaking-news' ],
		[ '@', '' ],
	] )(
		'searches for a typed %s term in the server character set: "%s"',
		async ( trigger, term ) => {
			const onSearch = vi.fn();
			const editor = await renderEditor( { onSearch } );

			await typeParagraph( editor, `Hi ${ trigger }${ term }` );

			expect( onSearch ).toHaveBeenLastCalledWith( trigger, term );
		}
	);
} );
