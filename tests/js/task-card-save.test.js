/**
 * Unit tests for the Save / Save and close outcome in task-card.js.
 *
 * The real function is extracted from the source file and executed, so the
 * behavior (not a copy) is tested.
 *
 * @package Decker
 */

import fs from 'node:fs';
import path from 'node:path';
import { describe, expect, test } from 'vitest';

/**
 * Extract a top-level function definition from a source string.
 *
 * @param {string} source       The file source.
 * @param {string} functionName The function name to extract.
 * @return {string} The function source.
 */
function extractFunctionSource( source, functionName ) {
	const start = source.indexOf( `function ${ functionName }` );
	if ( start === -1 ) {
		throw new Error( `Function ${ functionName } not found` );
	}
	const bodyStart = source.indexOf( '{', start );
	let depth = 0;
	for ( let position = bodyStart; position < source.length; position++ ) {
		const char = source[ position ];
		if ( char === '{' ) {
			depth++;
		} else if ( char === '}' ) {
			depth--;
			if ( depth === 0 ) {
				return source.slice( start, position + 1 );
			}
		}
	}
	throw new Error( `Function ${ functionName } has no closing brace` );
}

const SOURCE = fs.readFileSync(
	path.resolve( __dirname, '../../public/assets/js/task-card.js' ),
	'utf8'
);

// eslint-disable-next-line no-new-func
const resolveSaveOutcome = new Function(
	`return (${ extractFunctionSource( SOURCE, 'resolveSaveOutcome' ) });`
)();

describe( 'resolveSaveOutcome', () => {
	test( 'Save and close in the modal closes it', () => {
		expect( resolveSaveOutcome( true, true, '7', '7' ) ).toEqual( { type: 'close' } );
		expect( resolveSaveOutcome( true, true, '0', '12' ) ).toEqual( { type: 'close' } );
	} );

	test( 'Save in the modal keeps an existing card open', () => {
		expect( resolveSaveOutcome( true, false, '7', '7' ) ).toEqual( { type: 'stay' } );
	} );

	test( 'Save in the modal reloads a new task in place with its ID', () => {
		expect( resolveSaveOutcome( true, false, '0', '12' ) ).toEqual( { type: 'reload-card', taskId: '12' } );
		expect( resolveSaveOutcome( true, false, '', '12' ) ).toEqual( { type: 'reload-card', taskId: '12' } );
	} );

	test( 'the full-page view navigates to a new task and stays on an existing one', () => {
		expect( resolveSaveOutcome( false, false, '0', '12' ) ).toEqual( { type: 'navigate', taskId: '12' } );
		expect( resolveSaveOutcome( false, false, '7', '7' ) ).toEqual( { type: 'stay' } );
		expect( resolveSaveOutcome( false, true, '7', '7' ) ).toEqual( { type: 'stay' } );
	} );

	test( 'a response without a task ID keeps the card open', () => {
		expect( resolveSaveOutcome( true, false, '7', '' ) ).toEqual( { type: 'stay' } );
	} );
} );

describe( 'task card markup', () => {
	const TEMPLATE = fs.readFileSync(
		path.resolve( __dirname, '../../public/layouts/task-card.php' ),
		'utf8'
	);

	test( 'offers Save and a hidden Save and close button wired to close the modal', () => {
		expect( TEMPLATE ).toMatch( /id="save-task" onclick="sendFormByAjax\(event\);"/ );
		expect( TEMPLATE ).toMatch( /id="save-and-close-task" onclick="sendFormByAjax\(event, true\);" disabled hidden/ );
		expect( TEMPLATE ).toContain( "esc_html_e( 'Save and close', 'decker' )" );
	} );
} );
