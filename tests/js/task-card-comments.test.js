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

		resolveFetch( { json: () => ( { id: 1, author_name: 'Laura', date: '2026-12-12T13:07:12', date_formatted: '<b>12</b> dic 2026', content: { rendered: '<p>Hola</p>' } } ) } );
		await vi.waitFor( () => expect( button.textContent.trim() ).toBe( 'Comentar' ) );
		expect( button.querySelector( 'i.ri-chat-1-line' ) ).not.toBeNull();
		// The date comes formatted by the server with the site's date_format, inserted as text.
		const date = context.querySelector( '#comments-list small' );
		expect( date.textContent ).toBe( '<b>12</b> dic 2026' );
		expect( date.querySelector( 'b' ) ).toBeNull();
	} );

	test.each( [
		[ 'the REST API returns an error', () => Promise.resolve( { json: () => ( { code: 'rest_forbidden', message: 'No puedes comentar' } ) } ), 'No puedes comentar' ],
		[ 'the REST error has no message', () => Promise.resolve( { json: () => ( { code: 'rest_error' } ) } ), 'Error al añadir el comentario' ],
		[ 'the network request fails', () => Promise.reject( new Error( 'offline' ) ), 'Error al añadir el comentario' ],
	] )( 'when %s, warns, keeps the text and restores the button', async ( _case, respond, message ) => {
		const { context, alert } = setUp( respond );
		const textarea = context.querySelector( '#comment-text' );
		const button = context.querySelector( '#submit-comment' );
		textarea.value = 'Hola';
		textarea.dispatchEvent( new Event( 'input' ) );
		button.click();

		await vi.waitFor( () => expect( button.textContent.trim() ).toBe( 'Comentar' ) );
		expect( alert ).toHaveBeenCalledWith( message );
		expect( textarea.value ).toBe( 'Hola' );
		expect( button.disabled ).toBe( false );
		expect( button.querySelector( 'i.ri-chat-1-line' ) ).not.toBeNull();
		expect( context.querySelector( '#comments-list' ).children ).toHaveLength( 0 );
	} );
} );

function setUp( respond ) {
	document.body.innerHTML = `
		<div id="ctx">
			<textarea id="comment-text"></textarea>
			<button id="submit-comment" disabled><i class="ri-chat-1-line me-1"></i> Comentar</button>
			<div id="comments-list"></div>
		</div>`;
	const context = document.getElementById( 'ctx' );
	const alert = vi.fn();
	vi.spyOn( console, 'error' ).mockImplementation( () => {} );
	const initializeSendComments = instantiate( 'initializeSendComments', {
		strings: { sending_comment: 'Enviando...', error_adding_comment: 'Error al añadir el comentario', delete: 'Eliminar' },
		replyToCommentId: null,
		getTaskId: () => 7,
		restUrl: '/wp-json/wp/v2/',
		deckerVars: { locale: 'es' },
		wpApiSettings: { nonce: 'n' },
		fetch: vi.fn( respond ),
		alert,
	} );
	initializeSendComments( context );
	return { context, alert };
}
