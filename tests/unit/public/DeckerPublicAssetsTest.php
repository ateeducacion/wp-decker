<?php
/**
 * Characterization tests for the public asset pipeline.
 *
 * These tests pin the observable output of the front-end asset registration:
 * which handles land in the queue for each Decker page, how the Decker script
 * chain is wired together, and the shape of the payloads handed to JavaScript.
 * They exist so the asset code can be restructured without silently dropping
 * or reordering an asset.
 *
 * @package Decker
 */

class DeckerPublicAssetsTest extends Decker_Test_Base {

	/**
	 * Instance under test.
	 *
	 * @var Decker_Public
	 */
	protected $decker_public;

	/**
	 * Set up before each test.
	 */
	public function set_up(): void {
		parent::set_up();

		if ( ! defined( 'WP_TESTS_RUNNING' ) ) {
			define( 'WP_TESTS_RUNNING', true );
		}

		$this->decker_public = new Decker_Public( 'decker', '1.0.0' );
	}

	/**
	 * Clean up after each test.
	 */
	public function tear_down(): void {
		delete_option( 'decker_settings' );
		parent::tear_down();
	}

	/**
	 * Reset the script and style registries and run the asset pipeline.
	 *
	 * @param string $decker_page Value for the decker_page query var.
	 * @param string $editor      Task editor type stored in the settings.
	 * @return void
	 */
	private function enqueue_for( $decker_page, $editor = 'quill' ) {
		update_option(
			'decker_settings',
			array(
				'task_editor_type'      => $editor,
			)
		);

		// Start from an empty registry so each case is measured on its own.
		global $wp_scripts, $wp_styles;
		$wp_scripts = null;
		$wp_styles  = null;

		set_query_var( 'decker_page', $decker_page );

		$this->decker_public->enqueue_scripts();
	}

	/**
	 * Old AI settings cannot load retired resources or expose provider data.
	 */
	public function test_retired_ai_settings_do_not_load_assets_or_config() {
		global $wp_scripts, $wp_styles;
		foreach ( array( 'browser_gemini_nano', 'gemini_api' ) as $provider ) {
			update_option( 'decker_settings', array( 'ai_enabled' => '1', 'ai_provider' => $provider, 'ai_api_key' => 'retired-api-key' ) );
			$wp_scripts = null;
			$wp_styles = null;
			set_query_var( 'decker_page', 'task' );
			$this->decker_public->enqueue_scripts();
			$this->assertNotContains( 'decker-ai', wp_scripts()->queue );
			$this->assertNotContains( 'decker-ai', wp_styles()->queue );
			$data = wp_scripts()->get_data( 'task-card', 'data' );
			$this->assertStringNotContainsString( '"ai":', $data );
			$this->assertStringNotContainsString( 'retired-api-key', $data );
			$this->assertStringContainsString( '"task_editor_type":"quill"', $data );
		}
	}

	/**
	 * Page-specific handles that must be enqueued for each Decker page.
	 *
	 * @return array<string, array{0:string, 1:array<int,string>, 2:array<int,string>}>
	 */
	public function page_specific_assets_provider() {
		return array(
			'board loads dragula'            => array(
				'board',
				array( 'dragula-min' ),
				array( 'jquery-datatables-min', 'knowledge-base' ),
			),
			'tasks loads datatables'         => array(
				'tasks',
				array(
					'jquery-datatables-min',
					'datatables-searchbuilder-min',
					'datatables-select-min',
					'datatables-buttons-min',
					'buttons-html5-min',
					'buttons-print-min',
				),
				array( 'dragula-min', 'knowledge-base' ),
			),
			'knowledge-base loads its script' => array(
				'knowledge-base',
				array( 'knowledge-base' ),
				array( 'dragula-min', 'jquery-datatables-min' ),
			),
			'task loads no page extras'      => array(
				'task',
				array(),
				array( 'dragula-min', 'jquery-datatables-min', 'knowledge-base' ),
			),
		);
	}

	/**
	 * Each Decker page enqueues its own scripts and none of the other pages'.
	 *
	 * @dataProvider page_specific_assets_provider
	 *
	 * @param string             $decker_page Page under test.
	 * @param array<int, string> $expected    Handles that must be present.
	 * @param array<int, string> $forbidden   Handles that must be absent.
	 */
	public function test_page_specific_scripts_are_enqueued( $decker_page, $expected, $forbidden ) {
		$this->enqueue_for( $decker_page );

		$queue = wp_scripts()->queue;

		foreach ( $expected as $handle ) {
			$this->assertContains(
				$handle,
				$queue,
				"Page '{$decker_page}' should enqueue '{$handle}'."
			);
		}

		foreach ( $forbidden as $handle ) {
			$this->assertNotContains(
				$handle,
				$queue,
				"Page '{$decker_page}' should not enqueue '{$handle}'."
			);
		}
	}

	/**
	 * The shared Decker assets are enqueued on every Decker page.
	 */
	public function test_common_assets_are_enqueued_on_every_page() {
		$common_scripts = array(
			'jquery',
			'heartbeat',
			'wp-api',
			'config',
			'bootstrap-bundle-min',
			'app',
			'sidebar-preferences',
			'decker-public',
			'task-comments-popover',
			'task-labels-popover',
			'task-modal',
			'task-card',
			'decker-heartbeat',
			'global-search',
		);

		$common_styles = array(
			'bootstrap-min',
			'remixicon-min',
			'attex',
			'app',
			'decker-public',
		);

		foreach ( array( 'task', 'board', 'tasks', 'knowledge-base' ) as $page ) {
			$this->enqueue_for( $page );

			foreach ( $common_scripts as $handle ) {
				$this->assertContains( $handle, wp_scripts()->queue, "Page '{$page}' lost script '{$handle}'." );
			}

			foreach ( $common_styles as $handle ) {
				$this->assertContains( $handle, wp_styles()->queue, "Page '{$page}' lost style '{$handle}'." );
			}
		}
	}

	/**
	 * The empty column placeholder hard-coded in attex.css is overridden with a translatable one.
	 */
	public function test_empty_column_placeholder_is_translatable() {
		$this->enqueue_for( 'board' );

		$inline = implode( '', (array) wp_styles()->get_data( 'attex', 'after' ) );
		$this->assertStringContainsString( '.task-list-items:before { content: "No tasks"; }', $inline );
	}

	/**
	 * The placeholder uses the translation, with quotes and backslashes escaped for CSS.
	 *
	 * @dataProvider placeholder_translations
	 *
	 * @param string $translation The mocked translation of "No tasks".
	 * @param string $css         The expected CSS rule.
	 */
	public function test_empty_column_placeholder_uses_the_translation( $translation, $css ) {
		$translate = function ( $text, $original, $domain ) use ( $translation ) {
			return ( 'No tasks' === $original && 'decker' === $domain ) ? $translation : $text;
		};
		add_filter( 'gettext', $translate, 10, 3 );
		$this->enqueue_for( 'board' );
		remove_filter( 'gettext', $translate, 10 );

		$inline = implode( '', (array) wp_styles()->get_data( 'attex', 'after' ) );
		$this->assertStringContainsString( $css, $inline );
	}

	/**
	 * Translations of the placeholder and the CSS they must produce.
	 *
	 * @return array
	 */
	public function placeholder_translations() {
		return array(
			'plain'     => array( 'Sin tareas', '.task-list-items:before { content: "Sin tareas"; }' ),
			'quotes'    => array( 'Sin "tareas"', '.task-list-items:before { content: "Sin \\"tareas\\""; }' ),
			'backslash' => array( 'Sin \\ tareas', '.task-list-items:before { content: "Sin \\\\ tareas"; }' ),
		);
	}

	/**
	 * Selecting Quill loads the Quill bundle and not the classic editor shim.
	 */
	public function test_quill_editor_assets() {
		$this->enqueue_for( 'task', 'quill' );

		$scripts = wp_scripts()->queue;
		$styles  = wp_styles()->queue;

		$this->assertContains( 'quill-min', $scripts );
		$this->assertContains( 'quill-htmleditbutton-min', $scripts );
		$this->assertNotContains( 'quill-cursors-min', $scripts );
		$this->assertContains( 'quill-snow-min', $styles );
		$this->assertNotContains( 'quill-cursors', $styles );

		$this->assertNotContains( 'tinymce-checklist', $scripts );
	}

	/**
	 * Selecting the classic editor loads the checklist shim instead of Quill.
	 */
	public function test_classic_editor_assets() {
		$this->enqueue_for( 'task', 'tinymce' );

		$scripts = wp_scripts()->queue;

		$this->assertContains( 'tinymce-checklist', $scripts );
		$this->assertNotContains( 'quill-min', $scripts );
		$this->assertNotContains( 'quill-cursors-min', $scripts );
	}

	/**
	 * Retired collaboration settings cannot override the selected editor.
	 */
	public function test_retired_collaboration_setting_keeps_classic_editor() {
		update_option(
			'decker_settings',
			array(
				'task_editor_type'      => 'classic',
				'collaborative_editing' => '1',
			)
		);

		global $wp_scripts, $wp_styles;
		$wp_scripts = null;
		$wp_styles  = null;

		set_query_var( 'decker_page', 'task' );
		$this->decker_public->enqueue_scripts();

		$this->assertNotContains( 'quill-min', wp_scripts()->queue );
		$this->assertContains( 'tinymce-checklist', wp_scripts()->queue );
	}

	/**
	 * Decker scripts are chained so each one depends on the previously enqueued script.
	 *
	 * The asset loop wires every script to the one before it to force execution
	 * order; losing that chain would let modules run before their dependencies.
	 */
	public function test_scripts_are_chained_by_dependency() {
		$this->enqueue_for( 'task' );

		$scripts = wp_scripts();

		// Spot-check the chain across the tail of the Decker-owned scripts.
		$chain = array(
			'global-search'    => 'decker-heartbeat',
			'decker-heartbeat' => 'decker-subtasks',
			'decker-subtasks'  => 'task-card',
		);

		foreach ( $chain as $handle => $expected_dependency ) {
			$this->assertArrayHasKey( $handle, $scripts->registered, "Missing handle '{$handle}'." );
			$this->assertContains(
				$expected_dependency,
				$scripts->registered[ $handle ]->deps,
				"Script '{$handle}' should depend on '{$expected_dependency}'."
			);
		}
	}

	/**
	 * All Decker assets are versioned with the plugin version.
	 */
	public function test_assets_are_versioned_with_plugin_version() {
		$this->enqueue_for( 'task' );

		$scripts = wp_scripts();

		foreach ( array( 'config', 'task-card', 'decker-public', 'global-search' ) as $handle ) {
			$this->assertSame(
				DECKER_VERSION,
				$scripts->registered[ $handle ]->ver,
				"Script '{$handle}' should carry the plugin version."
			);
		}
	}

	/**
	 * Decode the deckerVars payload attached to a handle.
	 *
	 * @param string $handle Script handle carrying the localized data.
	 * @param string $object JavaScript object name.
	 * @return array<string, mixed>
	 */
	private function get_localized_data( $handle, $object ) {
		$data = wp_scripts()->get_data( $handle, 'data' );

		$this->assertIsString( $data, "Handle '{$handle}' has no localized data." );
		$this->assertSame(
			1,
			preg_match( '/var ' . preg_quote( $object, '/' ) . ' = (.*);$/m', $data, $matches ),
			"Could not find '{$object}' in the data for '{$handle}'."
		);

		$decoded = json_decode( $matches[1], true );
		$this->assertIsArray( $decoded, "'{$object}' is not valid JSON." );

		return $decoded;
	}

	/**
	 * The deckerVars payload keeps its documented top-level shape.
	 */
	public function test_decker_vars_payload_shape() {
		$this->enqueue_for( 'task' );

		$vars = $this->get_localized_data( 'task-card', 'deckerVars' );

		$this->assertSame(
			array(
				'ajax_url',
				'home_url',
				'login_url',
				'nonces',
				'strings',
				'timeFormat24h',
				'disabled',
				'current_user_id',
				'task_editor_type',
				'use_quill_editor',
				'users',
				'locale',
				'taskPermalinkStructure',
			),
			array_keys( $vars )
		);

		$this->assertSame(
			array(
				'task_comment_nonce',
				'wp_rest_nonce',
				'upload_attachment_nonce',
				'delete_attachment_nonce',
				'save_decker_task_nonce',
			),
			array_keys( $vars['nonces'] )
		);

		$this->assertArrayNotHasKey( 'ai', $vars );

		// Pin the full key set, so a rename is caught as well as an add or a drop.
		$this->assertSame(
			array(
				'confirm_delete_comment',
				'failed_delete_comment',
				'error_deleting_comment',
				'sending_comment',
				'error_adding_comment',
				'invalid_attachment_url',
				'error_attachment_link',
				'please_select_file',
				'confirm_delete_attachment',
				'failed_delete_attachment',
				'error_uploading_attachment',
				'delete',
				'server_response_error',
				'connection_offline',
				'connection_lost',
				'connection_restored',
				'session_expired_message',
				'log_in_again',
				'an_error_occurred_saving_task',
				'request_error',
				'error_saving_task',
				'task_saved_success',
				'show_html_source',
				'edit_html_content',
				'ok',
				'cancel',
				'yes_delete',
				'confirm_archive_task_title',
				'confirm_archive_task_text',
				'confirm_unarchive_task_title',
				'confirm_unarchive_task_text',
				'archive_task',
				'unarchive_task',
				'failed_archive_task',
				'task_archived_success',
				'task_unarchived_success',
				'error_archiving_task',
				'confirm_clone_task_title',
				'confirm_clone_task_text',
				'clone_task',
				'task_cloned_success',
				'error_cloning_task',
				'merge_task',
				'merge_task_title',
				'merge_task_text',
				'merge_task_search_placeholder',
				'merge_task_search_hint',
				'merge_task_searching',
				'merge_task_no_results',
				'merge_task_select_label',
				'select_task_to_merge',
				'confirm_merge_task_title',
				'confirm_merge_task_text',
				'confirm_merge_task_button',
				'task_merged_success',
				'error_merging_task',
				'success',
				'error',
				'unsaved_changes_title',
				'unsaved_changes_text',
				'close_anyway',
				'task_url_copied',
				'task_url_copy_error',
				'copy_task_url',
				'task',
				'task_number',
				'checklist',
				'loading_comments',
				'no_comments',
				'comments_error',
				'more_comments',
				'take_over_editing',
				'taking_over',
				'card_locked_by',
				'lock_lost_title',
				'lock_lost_message',
				'lock_takeover_failed',
				'reload_card',
				'add_to_today',
				'remove_from_today',
				'adding_to_today',
				'removing_from_today',
				'today_update_failed',
				'saving',
				'saved',
				'stack_to_do',
				'stack_in_progress',
				'stack_done',
				'subtask_title',
				'subtask_assignee',
				'subtask_delete',
				'confirm_delete_subtask_title',
				'subtask_reorder',
				'subtask_unassigned',
				'subtask_convert',
				'confirm_convert_subtask_title',
				'yes_convert',
				'subtask_converted',
				'subtask_open_task',
				'subtask_unlink',
				'confirm_unlink_subtask_title',
				'confirm_unlink_subtask_text',
				'archive_linked_task',
				'yes_unlink',
				'task_archive_failed',
				'subtask_state',
				'subtasks_progress',
				'subtasks_save_failed',
			),
			array_keys( $vars['strings'] )
		);
	}

	/**
	 * The editor selection is reflected in the payload handed to JavaScript.
	 *
	 * Note that wp_localize_script() stringifies scalars, so the boolean flag
	 * reaches JavaScript as '1' / '' rather than true / false.
	 */
	public function test_decker_vars_reports_editor_selection() {
		$this->enqueue_for( 'task', 'quill' );
		$vars = $this->get_localized_data( 'task-card', 'deckerVars' );
		$this->assertSame( 'quill', $vars['task_editor_type'] );
		$this->assertSame( '1', $vars['use_quill_editor'] );

		$this->enqueue_for( 'task', 'tinymce' );
		$vars = $this->get_localized_data( 'task-card', 'deckerVars' );
		$this->assertSame( 'tinymce', $vars['task_editor_type'] );
		$this->assertSame( '', $vars['use_quill_editor'] );
	}

	/**
	 * Each consumer script receives its own localized payload.
	 */
	public function test_per_script_localized_payloads() {
		$this->enqueue_for( 'task' );

		$task_modal = $this->get_localized_data( 'task-modal', 'jsdata_task' );
		$this->assertArrayHasKey( 'ajaxUrl', $task_modal );
		$this->assertArrayHasKey( 'nonce', $task_modal );
		$this->assertArrayHasKey( 'loadingMessage', $task_modal );

		$heartbeat = $this->get_localized_data( 'decker-heartbeat', 'DeckerData' );
		$this->assertArrayHasKey( 'ajaxUrl', $heartbeat );
		$this->assertArrayHasKey( 'nonce', $heartbeat );
		$this->assertArrayHasKey( 'labels', $heartbeat );

		$search = $this->get_localized_data( 'global-search', 'deckerSearchVars' );
		$this->assertArrayHasKey( 'restUrl', $search );
		$this->assertArrayHasKey( 'nonce', $search );
		$this->assertArrayHasKey( 'strings', $search );

		$public = $this->get_localized_data( 'decker-public', 'deckerData' );
		$this->assertArrayHasKey( 'userId', $public );
	}

	/**
	 * The current user id is injected inline before the config script runs.
	 */
	public function test_user_id_is_inlined_before_config() {
		$user = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		wp_set_current_user( $user->ID );

		$this->enqueue_for( 'task' );

		$before = wp_scripts()->get_data( 'config', 'before' );

		$this->assertIsArray( $before );
		$this->assertStringContainsString( 'const userId = ' . $user->ID . ';', implode( "\n", array_filter( $before ) ) );
	}

	/**
	 * Nothing is enqueued when the request is not a Decker page.
	 */
	public function test_no_assets_outside_decker_pages() {
		global $wp_scripts, $wp_styles;
		$wp_scripts = null;
		$wp_styles  = null;

		set_query_var( 'decker_page', '' );

		$this->decker_public->enqueue_scripts();

		$this->assertNotContains( 'task-card', wp_scripts()->queue );
		$this->assertNotContains( 'decker-public', wp_scripts()->queue );
		$this->assertNotContains( 'decker-public', wp_styles()->queue );
	}
}
