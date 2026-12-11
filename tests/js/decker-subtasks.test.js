/**
 * Unit tests for the subtask pane in decker-subtasks.js.
 *
 * The module is an IIFE that publishes window.deckerInitSubtasks, so the real
 * file is imported once with its globals stubbed and then driven through the
 * DOM, rather than having its functions copied here.
 *
 * @package Decker
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';

/* eslint-disable no-undef */

// The globals the module reads are installed before it is imported: the IIFE
// runs at import time. Importing it (rather than evaluating its source by hand)
// is what lets the coverage reporter instrument the file.
global.deckerVars = { strings: {}, home_url: 'https://example.test/' };
global.wpApiSettings = {
	root: 'https://example.test/wp-json/',
	nonce: 'abc',
};
// Sortable is loaded globally in production; the pane degrades to a
// non-draggable list without it, which is what the tests exercise.
global.Sortable = undefined;

await import( '../../public/assets/js/decker-subtasks.js' );

/**
 * Render the card markup the pane expects.
 *
 * @param {Array}  items    The stored subtask items.
 * @param {Object} options  Extra rendering options.
 * @return {HTMLElement} The card context element.
 */
function renderCard( items, options = {} ) {
	const people = options.people || [ { id: 7, name: 'Fran' } ];
	const readOnly = options.readOnly ? '1' : '0';

	document.body.innerHTML = `
		<div id="card">
			<form id="task-form" data-lock='{"generation":"gen-1"}'>
				<input id="task-due-date" type="date" value="${ options.taskDueDate ?? '' }">
			</form>
			<span class="badge" id="subtask-count">0/0</span>
			<div class="decker-subtasks"
				data-task-id="${ options.taskId ?? 42 }"
				data-readonly="${ readOnly }"
				data-items='${ JSON.stringify( items ) }'
				data-people='${ JSON.stringify( people ) }'>
				<div class="progress decker-subtasks-progress"></div>
				<small class="decker-subtasks-summary"></small>
				<div class="decker-subtasks-list"></div>
				<p class="decker-subtasks-empty d-none">Empty</p>
				<div class="decker-subtasks-add">
					<input type="text" class="decker-subtask-new">
					<button type="button" class="decker-subtask-add-btn">Add</button>
				</div>
				<div class="decker-subtasks-status"></div>
			</div>
		</div>
	`;

	return document.getElementById( 'card' );
}

/**
 * Build a stored item with the shape the server returns.
 *
 * @param {Object} overrides Fields to override.
 * @return {Object} The item.
 */
function item( overrides = {} ) {
	return {
		id: 1,
		title: 'Step',
		status: 'to-do',
		assignee: 0,
		task_id: 0,
		...overrides,
	};
}

/**
 * Resolve the pending microtasks so a fetch chain settles.
 *
 * @return {Promise} A promise resolved after the queue drains.
 */
function settle() {
	return new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
}

/**
 * The payload of the last fetch call.
 *
 * @return {Object} The parsed request body.
 */
function lastBody() {
	const calls = global.fetch.mock.calls;
	return JSON.parse( calls[ calls.length - 1 ][ 1 ].body );
}

/**
 * Make fetch answer with a stored list, echoing what was submitted.
 */
function mockFetchEcho() {
	global.fetch = vi.fn( ( url, options ) => {
		const body = JSON.parse( options.body );
		const items = ( body.items || [] ).map( ( entry, index ) => ( {
			...item(),
			...entry,
			id: entry.id || index + 1,
		} ) );

		return Promise.resolve( {
			ok: true,
			json: () =>
				Promise.resolve( {
					success: true,
					items,
					progress: {
						total: items.length,
						done: items.filter( ( i ) => i.status === 'done' ).length,
						counts: {},
						percent: 0,
					},
				} ),
		} );
	} );
}

describe( 'subtask pane', () => {
	beforeEach( () => {
		mockFetchEcho();
		vi.useRealTimers();
		global.deckerVars.current_user_id = 0;
		// Deleting a row asks first; the tests that do not care about the
		// question answer yes.
		window.confirm = vi.fn( () => true );
		window.deckerSubtasksChangedInSession = false;
	} );

	test( 'renders one row per stored item', () => {
		const context = renderCard( [ item(), item( { id: 2, title: 'Second' } ) ] );
		window.deckerInitSubtasks( context );

		const rows = context.querySelectorAll( '.decker-subtask-row' );
		expect( rows ).toHaveLength( 2 );
		expect( rows[ 1 ].querySelector( '.decker-subtask-title' ).value ).toBe(
			'Second'
		);
	} );

	test( 'shows the empty state and no rows for a task without subtasks', () => {
		const context = renderCard( [] );
		window.deckerInitSubtasks( context );

		expect( context.querySelectorAll( '.decker-subtask-row' ) ).toHaveLength( 0 );
		expect(
			context.querySelector( '.decker-subtasks-empty' ).classList.contains( 'd-none' )
		).toBe( false );
	} );

	test( 'updates the tab badge from the stored list', () => {
		const context = renderCard( [
			item( { status: 'done' } ),
			item( { id: 2 } ),
			item( { id: 3 } ),
		] );
		window.deckerInitSubtasks( context );

		expect( context.querySelector( '#subtask-count' ).textContent ).toBe( '1/3' );
	} );

	test( 'draws one progress segment per represented state', () => {
		const context = renderCard( [
			item( { status: 'done' } ),
			item( { id: 2, status: 'in-progress' } ),
			item( { id: 3, status: 'to-do' } ),
			item( { id: 4, status: 'to-do' } ),
		] );
		window.deckerInitSubtasks( context );

		const segments = context.querySelectorAll(
			'.decker-subtasks-progress .progress-bar'
		);
		expect( segments ).toHaveLength( 3 );
		expect( segments[ 0 ].className ).toContain( 'bg-success' );
		expect( segments[ 1 ].className ).toContain( 'bg-warning' );
		expect( segments[ 2 ].className ).toContain( 'bg-secondary' );
	} );

	test( 'cycles an item through the three states and saves each step', async () => {
		const context = renderCard( [ item() ] );
		window.deckerInitSubtasks( context );

		const button = context.querySelector( '.decker-subtask-status' );

		button.click();
		await settle();
		expect( lastBody().items[ 0 ].status ).toBe( 'in-progress' );

		button.click();
		await settle();
		expect( lastBody().items[ 0 ].status ).toBe( 'done' );

		button.click();
		await settle();
		expect( lastBody().items[ 0 ].status ).toBe( 'to-do' );
	} );

	test( 'sends the form lock generation with every write', async () => {
		const context = renderCard( [ item() ] );
		window.deckerInitSubtasks( context );

		context.querySelector( '.decker-subtask-status' ).click();
		await settle();

		expect( lastBody().lock_generation ).toBe( 'gen-1' );
	} );

	test( 'adds one item per line when several lines are pasted', async () => {
		const context = renderCard( [] );
		window.deckerInitSubtasks( context );

		const input = context.querySelector( '.decker-subtask-new' );
		const event = new window.Event( 'paste', { bubbles: true, cancelable: true } );
		event.clipboardData = {
			getData: () => 'Primero\nSegundo\n\n  Tercero  \n',
		};
		input.dispatchEvent( event );
		await settle();

		expect( lastBody().items.map( ( i ) => i.title ) ).toEqual( [
			'Primero',
			'Segundo',
			'Tercero',
		] );
		expect( context.querySelectorAll( '.decker-subtask-row' ) ).toHaveLength( 3 );
	} );

	test( 'a single-line paste is left to the browser', async () => {
		const context = renderCard( [] );
		window.deckerInitSubtasks( context );

		const input = context.querySelector( '.decker-subtask-new' );
		const event = new window.Event( 'paste', { bubbles: true, cancelable: true } );
		event.clipboardData = { getData: () => 'Just one line' };
		input.dispatchEvent( event );
		await settle();

		expect( event.defaultPrevented ).toBe( false );
		expect( global.fetch ).not.toHaveBeenCalled();
	} );

	test( 'Enter adds the typed item without submitting the card form', async () => {
		const context = renderCard( [] );
		window.deckerInitSubtasks( context );

		const input = context.querySelector( '.decker-subtask-new' );
		input.value = 'Typed step';

		const event = new window.KeyboardEvent( 'keydown', {
			key: 'Enter',
			bubbles: true,
			cancelable: true,
		} );
		input.dispatchEvent( event );
		await settle();

		expect( event.defaultPrevented ).toBe( true );
		expect( lastBody().items[ 0 ].title ).toBe( 'Typed step' );
		expect( input.value ).toBe( '' );
	} );

	test( 'deleting a row drops it from the saved list', async () => {
		const context = renderCard( [ item(), item( { id: 2, title: 'Second' } ) ] );
		window.deckerInitSubtasks( context );

		context
			.querySelectorAll( '.decker-subtask-row' )[ 0 ]
			.querySelector( '.decker-subtask-delete' )
			.click();
		await settle();

		expect( window.confirm ).toHaveBeenCalled();
		expect( lastBody().items.map( ( i ) => i.title ) ).toEqual( [ 'Second' ] );
	} );

	test( 'a stored change asks the board behind the modal to refresh', async () => {
		const context = renderCard( [ item() ] );
		window.deckerInitSubtasks( context );

		expect( window.deckerSubtasksChangedInSession ).toBeFalsy();
		context.querySelector( '.decker-subtask-status' ).click();
		await settle();

		// The chips, the counter and the faces on them are PHP-rendered, so
		// the card behind the modal is stale until the view reloads.
		expect( window.deckerSubtasksChangedInSession ).toBe( true );
	} );

	test( 'the list is written with a method every host forwards', async () => {
		const context = renderCard( [ item() ] );
		window.deckerInitSubtasks( context );

		context.querySelector( '.decker-subtask-status' ).click();
		await settle();

		// Not PUT: some hosts — WordPress Playground among them — never hand
		// PHP the body of a PUT, and the whole list travels in that body.
		expect( global.fetch.mock.calls[ 0 ][ 1 ].method ).toBe( 'POST' );
	} );

	test( 'a delete the user calls off changes nothing', async () => {
		window.confirm.mockReturnValue( false );
		const context = renderCard( [ item(), item( { id: 2, title: 'Second' } ) ] );
		window.deckerInitSubtasks( context );

		context
			.querySelectorAll( '.decker-subtask-row' )[ 0 ]
			.querySelector( '.decker-subtask-delete' )
			.click();
		await settle();

		expect( global.fetch ).not.toHaveBeenCalled();
		expect(
			context.querySelectorAll( '.decker-subtask-row' )
		).toHaveLength( 2 );
	} );

	test( 'the assignee select only offers the people on the card', () => {
		const context = renderCard( [ item( { assignee: 7 } ) ], {
			people: [
				{ id: 7, name: 'Fran' },
				{ id: 9, name: 'Humberto' },
			],
		} );
		window.deckerInitSubtasks( context );

		const select = context.querySelector( '.decker-subtask-assignee' );
		expect(
			Array.from( select.options ).map( ( option ) => option.value )
		).toEqual( [ '0', '7', '9' ] );
		expect( select.value ).toBe( '7' );
	} );

	test( 'a row carries no due date field', () => {
		const context = renderCard( [ item() ] );
		window.deckerInitSubtasks( context );

		expect(
			context.querySelector( '.decker-subtasks-list input[type="date"]' )
		).toBeNull();
	} );

	test( 'a read-only card offers no editing controls', () => {
		const context = renderCard( [ item() ], { readOnly: true } );
		window.deckerInitSubtasks( context );

		expect( context.querySelector( '.decker-subtask-status' ).disabled ).toBe(
			true
		);
		expect( context.querySelector( '.decker-subtask-title' ).readOnly ).toBe(
			true
		);
		expect( context.querySelector( '.decker-subtask-delete' ) ).toBeNull();
		expect( context.querySelector( '.decker-subtask-handle' ) ).toBeNull();
	} );

	test( 'a promoted item shows its task and is not editable here', () => {
		const context = renderCard( [
			item( {
				task_id: 99,
				title: 'Whatever the task is called now',
				assignee_name: 'Someone off this card',
				assignee_avatar: 'https://example.com/face.png',
			} ),
		] );
		window.deckerInitSubtasks( context );

		// The title is a link to the task, not a field.
		const title = context.querySelector( '.decker-subtask-title' );
		expect( title.tagName ).toBe( 'A' );
		expect( title.textContent ).toBe( 'Whatever the task is called now' );
		expect( title.href ).toContain( 'id=99' );

		// Its owner is the task's responsable, who need not be on this card,
		// so the row states them instead of offering a pick.
		expect( context.querySelector( '.decker-subtask-assignee' ) ).toBeNull();
		expect(
			context.querySelector( '.decker-subtask-assignee-name' ).textContent
		).toBe( 'Someone off this card' );

		// Nothing on the row can be changed from here.
		expect( context.querySelector( '.decker-subtask-status' ).disabled ).toBe(
			true
		);
		expect( context.querySelector( '.decker-subtask-convert' ) ).toBeNull();
		expect( context.querySelector( '.decker-subtask-open' ).href ).toContain(
			'id=99'
		);
	} );

	test( 'a promoted item is unlinked, not deleted', () => {
		const context = renderCard( [ item( { task_id: 99 } ) ] );
		window.deckerInitSubtasks( context );

		const button = context.querySelector( '.decker-subtask-delete' );
		expect( button.classList.contains( 'decker-subtask-unlink' ) ).toBe( true );
		expect( button.classList.contains( 'text-danger' ) ).toBe( false );
		expect( button.title ).toBe( 'Unlink from this task' );
	} );

	test( "a promoted row wears the halo when its task is on someone's plate", () => {
		const context = renderCard( [
			item( {
				task_id: 99,
				assignee_name: 'Someone',
				assignee_avatar: 'https://example.com/face.png',
				assignee_today: true,
			} ),
		] );
		window.deckerInitSubtasks( context );

		expect(
			context
				.querySelector( '.decker-subtask-avatar' )
				.classList.contains( 'decker-subtask-avatar-today' )
		).toBe( true );
	} );

	test( 'unlinking offers to archive the task, and does it when ticked', async () => {
		const fire = vi.fn( () =>
			Promise.resolve( { isConfirmed: true, value: 1 } )
		);
		window.Swal = { fire };
		const context = renderCard( [ item( { task_id: 99 } ) ] );
		window.deckerInitSubtasks( context );

		context.querySelector( '.decker-subtask-delete' ).click();
		await settle();
		await settle();

		// The question says the task survives, and the archiving is opt-in.
		expect( fire.mock.calls[ 0 ][ 0 ] ).toMatchObject( {
			input: 'checkbox',
			inputValue: 0,
			inputPlaceholder: 'Archive that task too',
		} );
		expect( fire.mock.calls[ 0 ][ 0 ].text ).toContain(
			'stays on the board'
		);

		expect( context.querySelectorAll( '.decker-subtask-row' ) ).toHaveLength( 0 );

		const archiving = global.fetch.mock.calls.find( ( call ) =>
			call[ 0 ].includes( 'wp/v2/tasks/99' )
		);
		expect( archiving ).toBeDefined();
		expect( JSON.parse( archiving[ 1 ].body ) ).toEqual( {
			status: 'archived',
		} );

		delete window.Swal;
	} );

	test( 'a failed archive says so, and the unlink still stands', async () => {
		window.Swal = {
			fire: vi.fn( () => Promise.resolve( { isConfirmed: true, value: 1 } ) ),
		};

		const echo = global.fetch;
		global.fetch = vi.fn( ( url, options ) => {
			if ( url.includes( 'wp/v2/tasks/' ) ) {
				return Promise.resolve( { ok: false, json: () => Promise.resolve( {} ) } );
			}
			return echo( url, options );
		} );

		const context = renderCard( [ item( { task_id: 99 } ) ] );
		window.deckerInitSubtasks( context );

		context.querySelector( '.decker-subtask-delete' ).click();
		await settle();
		await settle();

		// The row is gone either way: the list was written before the
		// archiving was attempted, so only the archiving failed.
		expect( context.querySelectorAll( '.decker-subtask-row' ) ).toHaveLength( 0 );

		const status = context.querySelector( '.decker-subtasks-status' );
		expect( status.textContent ).toBe( 'The task could not be archived.' );
		expect( status.classList.contains( 'text-danger' ) ).toBe( true );

		delete window.Swal;
	} );

	test( 'unlinking without ticking leaves the task alone', async () => {
		window.Swal = {
			fire: vi.fn( () => Promise.resolve( { isConfirmed: true, value: 0 } ) ),
		};
		const context = renderCard( [ item( { task_id: 99 } ) ] );
		window.deckerInitSubtasks( context );

		context.querySelector( '.decker-subtask-delete' ).click();
		await settle();
		await settle();

		expect( context.querySelectorAll( '.decker-subtask-row' ) ).toHaveLength( 0 );
		expect(
			global.fetch.mock.calls.some( ( call ) =>
				call[ 0 ].includes( 'wp/v2/tasks/' )
			)
		).toBe( false );

		delete window.Swal;
	} );

	test( 'the pane adopts the list the server stored', async () => {
		global.fetch = vi.fn( () =>
			Promise.resolve( {
				ok: true,
				json: () =>
					Promise.resolve( {
						success: true,
						// The server dropped the blank title the client sent.
						items: [ item( { title: 'Kept' } ) ],
						progress: { total: 1, done: 0, counts: {}, percent: 0 },
					} ),
			} )
		);

		const context = renderCard( [ item( { title: 'Kept' } ) ] );
		window.deckerInitSubtasks( context );

		const input = context.querySelector( '.decker-subtask-new' );
		input.value = '   ';
		context.querySelector( '.decker-subtask-add-btn' ).click();
		await settle();

		expect( context.querySelectorAll( '.decker-subtask-row' ) ).toHaveLength( 1 );
	} );

	test( 'a rejected write is reported and nothing is silently lost', async () => {
		global.fetch = vi.fn( () =>
			Promise.resolve( {
				ok: false,
				json: () =>
					Promise.resolve( {
						success: false,
						code: 'decker_task_locked',
						message: 'This card is locked.',
					} ),
			} )
		);

		const context = renderCard( [ item() ] );
		window.deckerInitSubtasks( context );

		context.querySelector( '.decker-subtask-status' ).click();
		await settle();

		const status = context.querySelector( '.decker-subtasks-status' );
		expect( status.textContent ).toBe( 'This card is locked.' );
		expect( status.classList.contains( 'text-danger' ) ).toBe( true );
	} );

	test( 'a new card does not write anything', async () => {
		const context = renderCard( [], { taskId: 0 } );
		window.deckerInitSubtasks( context );

		const input = context.querySelector( '.decker-subtask-new' );
		input.value = 'Step';
		context.querySelector( '.decker-subtask-add-btn' ).click();
		await settle();

		expect( global.fetch ).not.toHaveBeenCalled();
	} );

	test( 'the confirmation is a SweetAlert dialog where there is one', async () => {
		const fire = vi.fn( () => Promise.resolve( { isConfirmed: false } ) );
		window.Swal = { fire };
		const context = renderCard( [ item( { title: 'Second pass' } ) ] );
		window.deckerInitSubtasks( context );

		context.querySelector( '.decker-subtask-delete' ).click();
		await settle();

		expect( window.confirm ).not.toHaveBeenCalled();
		expect( fire.mock.calls[ 0 ][ 0 ] ).toMatchObject( {
			text: 'Second pass',
			icon: 'warning',
			showCancelButton: true,
		} );
		// It answered no, so the row is still there.
		expect(
			context.querySelectorAll( '.decker-subtask-row' )
		).toHaveLength( 1 );
		delete window.Swal;
	} );

	test( 'a cross-origin frame around the site does not swallow the question', async () => {
		const fire = vi.fn( () => Promise.resolve( { isConfirmed: true } ) );
		window.Swal = { fire };

		// WordPress Playground serves the site inside a frame of another
		// origin, where reading any property of window.parent throws instead
		// of returning undefined. Going through it killed the click.
		const original = Object.getOwnPropertyDescriptor( window, 'parent' );
		Object.defineProperty( window, 'parent', {
			configurable: true,
			get() {
				return new Proxy( {}, {
					get() {
						throw new Error( 'Blocked a frame with origin' );
					},
				} );
			},
		} );

		const context = renderCard( [ item() ] );
		window.deckerInitSubtasks( context );

		context.querySelector( '.decker-subtask-delete' ).click();
		await settle();

		expect( fire ).toHaveBeenCalled();
		expect( context.querySelectorAll( '.decker-subtask-row' ) ).toHaveLength( 0 );

		Object.defineProperty( window, 'parent', original );
		delete window.Swal;
	} );

	test( 'promoting a subtask asks first, and a no promotes nothing', async () => {
		window.confirm.mockReturnValue( false );
		const context = renderCard( [ item() ] );
		window.deckerInitSubtasks( context );

		context.querySelector( '.decker-subtask-convert' ).click();
		await settle();
		await settle();

		expect( window.confirm ).toHaveBeenCalled();
		expect( global.fetch ).not.toHaveBeenCalled();
	} );

	test( 'converting writes the list first, then promotes', async () => {
		const context = renderCard( [ item() ] );
		window.deckerInitSubtasks( context );

		context.querySelector( '.decker-subtask-convert' ).click();
		await settle();
		await settle();

		const urls = global.fetch.mock.calls.map( ( call ) => call[ 0 ] );
		expect( urls[ 0 ] ).toContain( '/tasks/42/subtasks' );
		expect( urls[ 0 ] ).not.toContain( '/convert' );
		expect( urls[ 1 ] ).toContain( '/tasks/42/subtasks/1/convert' );
	} );

	test( 'a list that could not be saved is not converted', async () => {
		// The reported failure: a write had been rejected, so the item the row
		// showed had never reached the server, and converting it came back
		// "subtask not found" — blaming the wrong step.
		global.fetch = vi.fn( () =>
			Promise.resolve( {
				ok: false,
				json: () =>
					Promise.resolve( {
						success: false,
						code: 'decker_task_locked',
						message: 'This card is locked.',
					} ),
			} )
		);

		const context = renderCard( [ item() ] );
		window.deckerInitSubtasks( context );

		context.querySelector( '.decker-subtask-convert' ).click();
		await settle();
		await settle();

		// Only the write was attempted, and its error is what is reported.
		expect( global.fetch ).toHaveBeenCalledTimes( 1 );
		expect( global.fetch.mock.calls[ 0 ][ 0 ] ).not.toContain( '/convert' );
		expect(
			context.querySelector( '.decker-subtasks-status' ).textContent
		).toBe( 'This card is locked.' );
	} );

	test( 'the assigned person’s picture is shown, and hidden when nobody is', async () => {
		const context = renderCard( [ item( { assignee: 7 } ) ], {
			people: [ { id: 7, name: 'Fran', avatar: 'https://example.test/fran.png' } ],
		} );
		window.deckerInitSubtasks( context );

		const avatar = context.querySelector( '.decker-subtask-avatar' );
		expect( avatar.getAttribute( 'src' ) ).toBe( 'https://example.test/fran.png' );
		expect( avatar.hidden ).toBe( false );
		expect( avatar.getAttribute( 'alt' ) ).toBe( '' );

		const select = context.querySelector( '.decker-subtask-assignee' );
		select.value = '0';
		select.dispatchEvent( new window.Event( 'change' ) );
		await settle();

		expect( avatar.hidden ).toBe( true );
		expect( avatar.hasAttribute( 'src' ) ).toBe( false );
	} );

	test( 'a new item starts out the viewer’s, with no date of its own', async () => {
		global.deckerVars.current_user_id = 7;

		const context = renderCard( [], {
			people: [ { id: 7, name: 'Fran' } ],
			taskDueDate: '2026-12-01',
		} );
		window.deckerInitSubtasks( context );

		context.querySelector( '.decker-subtask-new' ).value = 'Typed step';
		context.querySelector( '.decker-subtask-add-btn' ).click();
		await settle();

		expect( lastBody().items[ 0 ].assignee ).toBe( 7 );
		expect( lastBody().items[ 0 ].duedate ).toBeUndefined();
	} );

	test( 'a viewer who is not on the card is not assigned by default', async () => {
		global.deckerVars.current_user_id = 99;

		const context = renderCard( [], { people: [ { id: 7, name: 'Fran' } ] } );
		window.deckerInitSubtasks( context );

		context.querySelector( '.decker-subtask-new' ).value = 'Typed step';
		context.querySelector( '.decker-subtask-add-btn' ).click();
		await settle();

		expect( lastBody().items[ 0 ].assignee ).toBe( 0 );
		expect( lastBody().items[ 0 ].duedate ).toBeUndefined();
	} );

	test( 'the assignee field becomes the card’s own picker, with the face on it', () => {
		const created = [];
		global.Choices = class {
			constructor( element, config ) {
				created.push( { element, config } );
			}
			destroy() {}
		};
		global.Choices.defaults = {
			templates: {
				item: ( config, data ) => {
					const el = document.createElement( 'div' );
					el.dataset.item = '';
					el.textContent = data.label || 'Unassigned';
					return el;
				},
				choice: () => document.createElement( 'div' ),
			},
		};

		try {
			const context = renderCard( [ item( { assignee: 7 } ) ], {
				people: [
					{ id: 7, name: 'Fran', avatar: 'https://example.test/fran.png' },
				],
			} );
			window.deckerInitSubtasks( context );

			expect( created ).toHaveLength( 1 );
			expect(
				created[ 0 ].element.classList.contains( 'decker-subtask-assignee' )
			).toBe( true );

			const templates = created[ 0 ].config.callbackOnCreateTemplates();
			const data = {
				label: 'Alexandra Montgomery Wellington with a long display name',
				customProperties: { avatar: 'https://example.test/fran.png' },
			};

			[ 'item', 'choice' ].forEach( ( name ) => {
				const rendered = templates[ name ].call( {}, {}, data );
				expect( rendered.firstChild.getAttribute( 'src' ) ).toBe(
					'https://example.test/fran.png'
				);
			} );

			const selected = templates.item.call( {}, {}, data );
			const name = selected.querySelector( '.decker-subtask-assignee-name' );
			expect( name.textContent ).toBe( data.label );
			expect( name.title ).toBe( data.label );
			expect( name.classList.contains( 'text-truncate' ) ).toBe( true );
			expect( selected.hasAttribute( 'data-item' ) ).toBe( true );
			expect( templates.choice.call( {}, {}, data ).querySelector( '.text-truncate' ) ).toBeNull();

			// Nothing to show for the unassigned entry, so no broken image.
			const unassigned = templates.item.call( {}, {}, {} );
			expect( unassigned.querySelector( 'img' ) ).toBe( null );
			expect( unassigned.querySelector( '.decker-subtask-assignee-name' ).textContent ).toBe( 'Unassigned' );
		} finally {
			delete global.Choices;
		}
	} );

	test( 'a slow write does not undo what was typed while it was away', async () => {
		// The reply to the first write describes the list as it was before the
		// second item existed, and it lands last.
		const replies = [];
		global.fetch = vi.fn( ( url, options ) => {
			const sent = JSON.parse( options.body ).items;
			return new Promise( ( resolve ) => {
				replies.push( () =>
					resolve( {
						ok: true,
						json: () =>
							Promise.resolve( {
								success: true,
								items: sent,
								progress: {
									total: sent.length,
									done: 0,
									counts: {},
									percent: 0,
								},
							} ),
					} )
				);
			} );
		} );

		const context = renderCard( [] );
		window.deckerInitSubtasks( context );

		const input = context.querySelector( '.decker-subtask-new' );
		const add = context.querySelector( '.decker-subtask-add-btn' );

		input.value = 'First';
		add.click();
		input.value = 'Second';
		add.click();
		expect( replies ).toHaveLength( 2 );

		replies[ 1 ]();
		await settle();
		replies[ 0 ]();
		await settle();

		expect(
			Array.from( context.querySelectorAll( '.decker-subtask-title' ) ).map(
				( field ) => field.value
			)
		).toEqual( [ 'First', 'Second' ] );
	} );

	test( 'a title the server trims does not rebuild the row being typed in', async () => {
		// The server trims titles, so a pause after a space between words
		// comes back different. Rebuilding the rows then dropped the focus
		// and scrolled a long list away from the cursor.
		global.fetch = vi.fn( ( url, options ) => {
			const items = JSON.parse( options.body ).items.map( ( entry ) => ( {
				...entry,
				title: entry.title.trim(),
			} ) );
			return Promise.resolve( {
				ok: true,
				json: () => Promise.resolve( { success: true, items } ),
			} );
		} );

		vi.useFakeTimers();
		const context = renderCard( [ item(), item( { id: 2, title: 'Other' } ) ] );
		window.deckerInitSubtasks( context );

		const title = context.querySelector( '.decker-subtask-title' );
		title.focus();
		title.value = 'Step two ';
		title.dispatchEvent( new window.Event( 'input' ) );
		await vi.advanceTimersByTimeAsync( 600 );

		expect( global.fetch ).toHaveBeenCalledTimes( 1 );
		expect( title.isConnected ).toBe( true );
		expect( document.activeElement ).toBe( title );
		expect( title.value ).toBe( 'Step two ' );

		// What is typed next still reaches the list the next write sends.
		title.value = 'Step two more';
		title.dispatchEvent( new window.Event( 'input' ) );
		await vi.advanceTimersByTimeAsync( 600 );
		expect( lastBody().items[ 0 ].title ).toBe( 'Step two more' );
	} );

	test( 'a row the server drops while it is edited is rebuilt away', async () => {
		// A title cleared to be retyped is stored as no item at all, so the
		// stored list differs in more than titles and the pane redraws it.
		global.fetch = vi.fn( ( url, options ) => {
			const items = JSON.parse( options.body ).items.filter( ( entry ) => entry.title.trim() );
			return Promise.resolve( {
				ok: true,
				json: () => Promise.resolve( { success: true, items } ),
			} );
		} );

		vi.useFakeTimers();
		const context = renderCard( [ item(), item( { id: 2, title: 'Other' } ) ] );
		window.deckerInitSubtasks( context );

		const title = context.querySelector( '.decker-subtask-title' );
		title.value = '';
		title.dispatchEvent( new window.Event( 'input' ) );
		await vi.advanceTimersByTimeAsync( 600 );

		const rows = context.querySelectorAll( '.decker-subtask-row' );
		expect( rows ).toHaveLength( 1 );
		expect( rows[ 0 ].querySelector( '.decker-subtask-title' ).value ).toBe( 'Other' );
	} );

	test( 'typing a title is debounced into a single write', async () => {
		const context = renderCard( [ item() ] );
		window.deckerInitSubtasks( context );

		const title = context.querySelector( '.decker-subtask-title' );
		title.value = 'Ste';
		title.dispatchEvent( new window.Event( 'input' ) );
		title.value = 'Step two';
		title.dispatchEvent( new window.Event( 'input' ) );

		expect( global.fetch ).not.toHaveBeenCalled();

		// The blur flush is what guarantees the last keystrokes are not lost
		// when the modal closes before the debounce window elapses.
		title.dispatchEvent( new window.Event( 'blur' ) );
		await settle();

		expect( global.fetch ).toHaveBeenCalledTimes( 1 );
		expect( lastBody().items[ 0 ].title ).toBe( 'Step two' );
	} );
} );
