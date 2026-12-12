/**
 * The comment button keeps its translated label after sending a comment.
 *
 * @package Decker
 */

import fs from 'node:fs';
import path from 'node:path';
import { describe, expect, test, vi } from 'vitest';

const source = fs.readFileSync(
	path.join( __dirname, '../../public/assets/js/task-card.js' ),
	'utf8'
);

function extractFunctionSource( functionName ) {
	const start = source.indexOf( `function ${ functionName }` );
	const bodyStart = source.indexOf( '{', start );
	let depth = 0;
	for ( let position = bodyStart; position < source.length; position++ ) {
		if ( source[ position ] === '{' ) {
			depth++;
		} else if ( source[ position ] === '}' && --depth === 0 ) {
			return source.slice( start, position + 1 );
		}
	}
	throw new Error( `Function ${ functionName } not found` );
}

function instantiate( functionName, scope ) {
	const keys = Object.keys( scope );
	const src = extractFunctionSource( functionName );
	return new Function( ...keys, `return (${ src });` )( ...keys.map( ( key ) => scope[ key ] ) );
}

describe( 'initializeSendComments', () => {
	test( 'shows translated text while sending and restores the rendered label', async () => {
		document.body.innerHTML = `
			<div id="ctx">
				<textarea id="comment-text"></textarea>
				<button id="submit-comment" disabled><i class="ri-chat-1-line me-1"></i> Comentar</button>
				<div id="comments-list"></div>
			</div>`;
		const context = document.getElementById( 'ctx' );
		let resolveFetch;
		const fetch = vi.fn( () => new Promise( ( resolve ) => {
			resolveFetch = resolve;
		} ) );

		const initializeSendComments = instantiate( 'initializeSendComments', {
			strings: { sending_comment: 'Enviando...', error_adding_comment: 'Error', delete: 'Eliminar' },
			replyToCommentId: null,
			getTaskId: () => 7,
			restUrl: '/wp-json/wp/v2/',
			deckerVars: { locale: 'es' },
			wpApiSettings: { nonce: 'n' },
			fetch,
			alert: vi.fn(),
		} );
		initializeSendComments( context );

		const textarea = context.querySelector( '#comment-text' );
		const button = context.querySelector( '#submit-comment' );
		textarea.value = 'Hola';
		textarea.dispatchEvent( new Event( 'input' ) );
		button.click();

		expect( button.textContent.trim() ).toBe( 'Enviando...' );

		resolveFetch( { json: () => ( { id: 1, author_name: 'Laura', date: '2026-12-12T13:07:12', content: { rendered: '<p>Hola</p>' } } ) } );
		await vi.waitFor( () => expect( button.textContent.trim() ).toBe( 'Comentar' ) );
		expect( button.querySelector( 'i.ri-chat-1-line' ) ).not.toBeNull();
		expect( context.querySelector( '#comments-list small' ).textContent ).toBe( '12 de diciembre de 2026' );
	} );
} );
