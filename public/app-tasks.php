<?php
/**
 * File app-tasks
 *
 * @package    Decker
 * @subpackage Decker/public
 * @author     ATE <ate.educacion@gobiernodecanarias.org>
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

include 'layouts/main.php';

$task_manager = new TaskManager();

?>

<head>
	<title><?php esc_html_e( 'Tasks', 'decker' ); ?> | Decker</title>
	<?php include 'layouts/title-meta.php'; ?>

	<?php include 'layouts/head-css.php'; ?>

	<style type="text/css">
		/* Dropdown menu styles */
		.dropdown-toggle::after {
			display: none;
		}
		
		.dropdown-toggle {
			color: #98a6ad;
			text-decoration: none;
		}
		
		.dropdown-toggle:hover {
			color: #323a46;
		}
		
		.dropdown-menu {
			min-width: 120px;
		}
		
		.dropdown-item {
			padding: 0.4rem 1.2rem;
		}
		
		.dropdown-item i {
			font-size: 15px;
		}
		

#searchBuilderContainer .dt-button,
#boardFilter {
	   height: 38px; /* Ensures they have the same height */
	   padding: 6px 12px; /* Adjusts padding to align with Bootstrap forms */
	   font-size: 14px; /* Maintains consistent typography */
	   line-height: 1.5;
	   border-radius: 4px; /* Rounded borders */
	   border: 1px solid #ced4da; /* Consistent border color */
	   background-color: #f8f9fa; /* Light background for buttons */
	   color: #495057; /* Text consistent with the theme */
	   white-space: nowrap; /* Prevents text from overflowing */
	   min-width: 120px; /* Minimum width to ensure the text isn't cut off */
}

#searchBuilderContainer .dt-button:hover,
#boardFilter:hover {
	   background-color: #e2e6ea; /* Background on hover */
	   color: #212529; /* Text on hover */
	   border-color: #dae0e5; /* Border on hover */
}

#searchBuilderContainer {
	display: flex;
	align-items: center;
}

#searchBuilderContainer .dt-button {
	   margin-right: 8px; /* Space between buttons */
	   width: auto; /* Adjusts the width according to the content */
	   text-align: center; /* Centers the text inside the button */
}

.dataTables_wrapper .dataTables_length {
	   margin-bottom: 16px; /* Bottom spacing */
}

.dataTables_wrapper .dataTables_length select {
	   width: auto; /* Adjusts width to content */
	   display: inline-block; /* Proper alignment */
	   margin-right: 10px; /* Space between the select and other elements */
}

.dataTables_wrapper .dataTables_filter {
	   margin-bottom: 16px; /* Bottom spacing */
}





/* Ensures the table is responsive */
.table-responsive {
	overflow-x: auto;
}

table#tablaTareas {
	width: 100%;
	   table-layout: auto; /* Makes the columns adjust to the content */
}

table#tablaTareas th,
table#tablaTareas td {
	   white-space: nowrap; /* Prevents text overflow */
	   word-break: break-word; /* Breaks long words to prevent overflow */
}

/* ID column - compact display */
table#tablaTareas td:nth-child(1) {
	white-space: nowrap;
	text-align: end;
}

/* Description column - allow more space and wrapping */
table#tablaTareas td:nth-child(5) {
	white-space: normal;
	word-wrap: break-word;
}

/* Labels/Tags column - allow wrapping for better display */
table#tablaTareas td:nth-child(6) {
	white-space: normal;
	word-wrap: break-word;
}

/* Stack column - compact display */
table#tablaTareas td:nth-child(4) {
	white-space: nowrap;
}

/* Priority column - compact display */
table#tablaTareas td:nth-child(2) {
	white-space: nowrap;
	text-align: center;
}

/* People column - compact display */
table#tablaTareas td:nth-child(7) {
	white-space: nowrap;
}

table#tablaTareas td:nth-child(7) .avatar-group {
	display: inline-flex;
	flex-wrap: nowrap;
	align-items: center;
	min-width: max-content;
}

/* If you want to hide a column on mobile, you can use display: none; */
@media (max-width: 768px) {
	.d-none.d-md-table-cell {
		display: none !important;
	}
}




	</style>
</head>
<body <?php body_class(); ?>>
	<!-- Begin page -->
	<div class="wrapper">

		<?php include 'layouts/menu.php'; ?>

		<!-- ============================================================== -->
		<!-- Start Page Content here -->
		<!-- ============================================================== -->

		<div class="content-page">
			<div class="content">

				<!-- Start Content-->
				<div class="container-fluid">

					<div class="row">
						<div class="col-xxl-12">
							<!-- start page title -->

							<div class="page-title-box d-flex align-items-center justify-content-between">
							
							<?php

								$selected_type = isset( $_GET['type'] ) ? sanitize_text_field( wp_unslash( $_GET['type'] ) ) : 'all';

								$page_title     = __( 'Tasks', 'decker' );
								$class_disabled = '';
							if ( 'active' === $selected_type ) {
								$page_title = __( 'Active Tasks', 'decker' );
							} elseif ( 'my' === $selected_type ) {
								$page_title = __( 'My Tasks', 'decker' );
							} elseif ( 'subtasks' === $selected_type ) {
								$page_title = __( 'Tasks with Subtasks', 'decker' );
							} elseif ( 'archived' === $selected_type ) {
								$page_title     = __( 'Archived Tasks', 'decker' );
								$class_disabled = ' disabled';
							}
							?>
								<h4 class="page-title"><?php echo esc_html( $page_title ); ?> <a href="<?php echo esc_url( add_query_arg( array( 'decker_page' => 'task' ), home_url( '/' ) ) ); ?>" class="btn btn-success btn-sm ms-3 <?php echo esc_attr( $class_disabled ); ?>" data-bs-toggle="modal" data-bs-target="#task-modal"><i class="ri-add-circle-fill"></i> <?php esc_html_e( 'Add New Task', 'decker' ); ?></a></h4>

								<div class="d-flex align-items-center">
									<div id="searchBuilderContainer" class="me-2"></div>
									<select id="boardFilter" class="form-select">
										<option value=""><?php esc_html_e( 'All Boards', 'decker' ); ?></option>
										<?php
										$boards = BoardManager::get_all_boards();
										foreach ( $boards as $board ) {
											echo '<option value="' . esc_attr( $board->name ) . '">' . esc_html( $board->name ) . '</option>';
										}
										?>
									</select>
								</div>
							</div>
							<!-- end page title -->

<?php include 'layouts/top-alert.php'; ?>

							<div class="row">
								<div class="col-12">
									<div class="card">
										<div class="card-body table-responsive">

											<table id="tablaTareas" class="table table-striped table-bordered dataTable no-footer dt-responsive nowrap w-100" aria-describedby="tablaTareas_info">
												<thead>
													<tr>
														<th class="c-id"><?php esc_html_e( 'ID', 'decker' ); ?></th>
														<th class="c-priority"><?php esc_html_e( 'P.', 'decker' ); ?></th>
														<th class="c-board"><?php esc_html_e( 'Board', 'decker' ); ?></th>
														<th class="c-stack"><?php esc_html_e( 'C.', 'decker' ); ?></th>
														<th class="c-description"><?php esc_html_e( 'Description', 'decker' ); ?></th>
														<th class="c-tags"><?php esc_html_e( 'Tags', 'decker' ); ?></th>
														<th class="c-people"><?php esc_html_e( 'People', 'decker' ); ?></th>
														<th class="c-time"><?php esc_html_e( 'Remaining Time', 'decker' ); ?></th>
														<th class="c-actions text-end"></th>
													</tr>
												</thead>
												<tbody>
												<?php

													$tasks = array();

												if ( 'archived' === $selected_type ) {
													$tasks = $task_manager->get_tasks_by_status( 'archived' );
												} elseif ( 'my' === $selected_type ) {
													$tasks = $task_manager->get_tasks_by_user( get_current_user_id() );
												} else {
													$tasks = $task_manager->get_tasks_by_status( 'publish' );
												}

												// Narrow the published list to the broken-down tasks. The
												// list is already loaded with its meta primed, so this
												// filters in memory rather than running a second query.
												if ( 'subtasks' === $selected_type ) {
													$tasks = array_filter(
														$tasks,
														function ( $task ) {
															return ! empty( Decker_Subtasks::get( $task->ID ) );
														}
													);
												}

												foreach ( $tasks as $task ) {
													$card_renderer = new Decker_Task_Card_Renderer( $task );
													echo '<tr class="task">';

													// Task ID, so a task can be found by the number people quote.
													echo '<td data-order="' . esc_attr( $task->ID ) . '">' . esc_html( $task->ID ) . '</td>';

													// Task max priority.
													echo '<td>' . ( $task->max_priority ? '🔥' : '' ) . '</td>';

													// Task board.
													echo '<td>';

													if ( null === $task->board ) {
														echo '<span class="badge bg-danger"><i class="ri-error-warning-line"></i> ' . esc_attr( 'Undefined board', 'decker' ) . '</span>';
													} else {
														echo '<span class="badge rounded-pill" style="background-color: ' . esc_attr( $task->board->color ) . ';">' . esc_html( $task->board->name ) . '</span>';
													}
													echo '</td>';

																									   // Task stack.
													$stack_label = Decker_Tasks::get_stack_label( $task->stack );
													echo '<td data-order="' . esc_attr( $stack_label ) . '" data-search="' . esc_attr( $stack_label ) . '">' . wp_kses_post( Decker_Tasks::get_stack_icon_html( $task->stack ) ) . '</td>';


													// Task title.
													echo '<td><a href="' . esc_url(
														add_query_arg(
															array(
																'decker_page' => 'task',
																'id'          => $task->ID,
															),
															home_url( '/' )
														)
													) . '" data-bs-toggle="modal" data-bs-target="#task-modal" data-task-id="' . esc_attr( $task->ID ) . '">' . esc_html( $task->title ) . '</a>';

													// Appended to the title cell rather than given a column
													// of its own: the column set is persisted per user, so a
													// new column would invalidate every saved layout.
													$card_renderer->render_card_subtasks_progress();

													echo '</td>';


													// Labels.
													echo '<td>';
													foreach ( $task->labels as $label ) {
														echo '<span class="badge" style="background-color: ' . esc_attr( $label->color ) . ';">' . esc_html( $label->name ) . '</span> ';
													}
													echo '</td>';


													// People.
													$people_names = ( new Decker_Task_People_View( $task ) )->get_people_names();
													$people_text  = implode( ', ', $people_names );
													echo '<td data-search="' . esc_attr( $people_text ) . '" data-order="' . esc_attr( $people_text ) . '">';
													$card_renderer->render_people_avatars();
													echo '</td>';

													// Remaining time.
													echo '<td data-order="' . esc_attr( $task->duedate?->format( 'Y-m-d' ) ) . '" class="due-date">';
													if ( $task->duedate instanceof DateTime ) {
														$due_midnight = clone $task->duedate;
														$due_midnight->setTime( 0, 0, 0 );
														$today_midnight = new DateTime( 'today' );

														$date_class = '';
														if ( $due_midnight == $today_midnight ) {
															$date_class = 'due-today';
														} elseif ( $due_midnight < $today_midnight ) {
															$date_class = 'due-past';
														}

														echo '<span class="' . esc_attr( $date_class ) . '" title="' . esc_attr( $task->duedate->format( 'Y-m-d' ) ) . '">';
													} else {
														echo '<span class="due-none">';
													}
													echo esc_html( $card_renderer->get_relative_time() );
													echo '</span></td>';


													// Context menu.
													echo '<td class="text-end">';
													( new Decker_Task_Menu_Renderer( $task ) )->render_task_menu();
													echo '</td>';
													echo '</tr>';
												}

												?>
									
													<!-- Add more task rows as needed -->
												</tbody>
											</table>

										</div> <!-- end card body-->
									</div> <!-- end card -->
								</div><!-- end col-->
							</div> <!-- end row-->

						</div> <!-- end col -->
					</div>
					<!-- end row-->

				</div> <!-- container -->

			</div> <!-- content -->

			<?php include 'layouts/footer.php'; ?>

		</div>

		<!-- ============================================================== -->
		<!-- End Page content -->
		<!-- ============================================================== -->

	</div>
	<!-- END wrapper -->
	<?php include 'layouts/right-sidebar.php'; ?>

	<?php include 'layouts/task-modal.php'; ?>

	<?php include 'layouts/footer-scripts.php'; ?>

	<script>

	// Extend Day.js with relativeTime plugin
	// dayjs.extend(dayjs_plugin_relativeTime);

	// Set locale to Spanish
	// dayjs.locale('es');

	// What the task list remembers between page loads. Every quick action here
	// (mark for today, archive, clone, save) reloads the page, so the sort the
	// user picked has to outlive the DataTable instance.
	const TABLE_PREFERENCES_KEY = 'decker.tasks.tablePreferences';
	const TABLE_DEFAULT_ORDER = [[1, 'desc']];
	const TABLE_DEFAULT_LENGTH = 50;
	const TABLE_LENGTHS = [25, 50, 100, 200, -1];
	// Preferences are kept per view, not per page: the three task lists share
	// this table but are different sets of work, and inheriting the sort of
	// My Tasks in Archived Tasks is more surprising than useful. The board
	// filter is a filter *within* a view, so it does not scope anything.
	// A missing type is the active list -- both load the published tasks, and
	// the /decker/tasks/ rewrite points there too -- so it is not a view of
	// its own.
	const TABLE_DEFAULT_VIEW = 'active';
	const TABLE_VIEWS = ['active', 'my', 'archived'];
	// Columns the table refuses to sort by, shared with its columnDefs below so
	// stored preferences and the table cannot disagree about them.
	const TABLE_UNORDERABLE_COLUMNS = [5, 8];
	// Column layout the stored orders refer to. Layout 1 had no ID column in
	// front, so its column indexes are shifted by one when read back.
	const TABLE_LAYOUT = 2;

	/**
	 * Resolve the task view being displayed, the way the page itself does.
	 * A missing or unknown ?type= is the active list, so it never stores a
	 * preference of its own.
	 */
	function getTableView() {
		const type = getUrlParam('type');
		return TABLE_VIEWS.includes(type) ? type : TABLE_DEFAULT_VIEW;
	}

	/**
	 * Read every stored view preference, or an empty set when unreadable.
	 */
	function readAllTablePreferences() {
		let stored;
		try {
			stored = JSON.parse(localStorage.getItem(TABLE_PREFERENCES_KEY));
		} catch {
			return {};
		}

		return stored && typeof stored === 'object' && !Array.isArray(stored) ? stored : {};
	}

	/**
	 * Read the order and page length stored for a view, ignoring anything this
	 * table can no longer apply. Stored preferences never expire, so a column
	 * that disappeared or is no longer orderable must not break the list.
	 *
	 * @param {string} view The task view the preferences belong to.
	 */
	function readTablePreferences(view) {
		const stored = readAllTablePreferences()[view];

		if (!stored || typeof stored !== 'object') {
			return {};
		}

		const columns = document.querySelectorAll('#tablaTareas thead th').length;
		let order = stored.order;
		if (stored.layout !== TABLE_LAYOUT && Array.isArray(order)) {
			order = order.map(function (rule) {
				return Array.isArray(rule) && Number.isInteger(rule[0]) ? [rule[0] + 1, rule[1]] : rule;
			});
		}
		const valid = Array.isArray(order) && order.length > 0 &&
			order.every(function (rule) {
				return Array.isArray(rule) && Number.isInteger(rule[0]) &&
					rule[0] >= 0 && rule[0] < columns &&
					!TABLE_UNORDERABLE_COLUMNS.includes(rule[0]) &&
					(rule[1] === 'asc' || rule[1] === 'desc');
			});

		return {
			order: valid ? order : undefined,
			length: TABLE_LENGTHS.includes(stored.length) ? stored.length : undefined,
		};
	}

	/**
	 * Store the current order and page length for a view, leaving the other
	 * views untouched. Filters are deliberately left out: the board filter is
	 * driven by the URL and the #boardFilter select, and a restored hidden
	 * filter would just look like missing tasks.
	 *
	 * @param {string} view  The task view the preferences belong to.
	 * @param {Object} table The DataTables API instance.
	 */
	function writeTablePreferences(view, table) {
		const preferences = readAllTablePreferences();
		preferences[view] = {
			layout: TABLE_LAYOUT,
			order: table.order(),
			length: table.page.len(),
		};

		try {
			localStorage.setItem(TABLE_PREFERENCES_KEY, JSON.stringify(preferences));
		} catch {
			// The list stays usable when storage is blocked or full.
		}
	}

	function setupAllTasksTable(initialBoard) {
		const view = getTableView();
		const preferences = readTablePreferences(view);

		if (!jQuery.fn.DataTable.isDataTable('#tablaTareas')) {
			// Initialize DataTables only if it hasn't been initialized yet
			tablaElement = jQuery('#tablaTareas').DataTable({
				language: {
					// url: 'https://cdn.datatables.net/plug-ins/1.11.5/i18n/en-GB.json',
					url: 'https://cdn.datatables.net/plug-ins/1.11.5/i18n/es-ES.json', // Changed to spanish TO-DO: resolve better					
				},
				buttons: [
					{
						extend: 'searchBuilder',
						config: {
							depthLimit: 2,
							searchBuilder: {
								columns: [2, 3, 4, 5, 6],
							},
							columns: [2, 3, 4, 5, 6],
						},
					},
					{
						extend: 'print',
						className: 'd-none d-md-block', // Hide on mobile
					},
					{
						extend: 'csv',
						className: 'd-none d-md-block', // Hide on mobile
					},
					// {
					// 	extend: 'excel',
					// 	className: 'd-none d-md-block', // Hide on mobile
					// },
					// {
					// 	extend: 'pdf',
					// 	className: 'd-none d-md-block', // Hide on mobile
					// },
				],
				dom: '<"ms-2"l><"d-flex justify-content-between align-items-center"<"me-2"B>f>rtip', // Adjust layout
				columnDefs: [
					{
						searchPanes: {
							show: false,
						},
						targets: [2, 7], // Columns for which SearchPanes is disabled
					},
					{
						targets: 3, // Stack column
						searchBuilder: {
							disable: true
						}
					},
					{
						targets: TABLE_UNORDERABLE_COLUMNS,
						orderable: false
					},
					{
						targets: 7, // due-date column
						type: 'date',
					},
					// Column width adjustments for better distribution
					// Explicit widths for key columns; remaining columns auto-size
					{
						targets: 0, // ID column
						width: '4%'
					},
					{
						targets: 1, // Priority column
						width: '3%'
					},
					{
						targets: 3, // Stack column
						width: '4%'
					},
					{
						targets: 4, // Description column (0-indexed: ID, P., Board, Stack, Description)
						width: '30%'
					},
					{
						targets: 5, // Tags/Labels column
						width: '15%'
					},
					{
						targets: 6, // People column width
						width: '10%'
					}
				],

				lengthMenu: [
					[25, 50, 100, 200, -1],
					[25, 50, 100, 200, 'All'],
				],
				pageLength: preferences.length ?? TABLE_DEFAULT_LENGTH,
				responsive: true,
				order: preferences.order ?? TABLE_DEFAULT_ORDER,

				initComplete: function () {
					// Move SearchBuilder to the desired location
					var searchBuilderButton = jQuery('.dt-buttons .dt-button');
					jQuery('#searchBuilderContainer').append(searchBuilderButton);
					
					// Apply initial filter if it exists
					if (initialBoard) {
						tablaElement.column(2).search(initialBoard).draw();
					}
				}
			});

			// Remember the sort and page size the user picked for this view.
			tablaElement.on('order.dt length.dt', function () {
				writeTablePreferences(view, tablaElement);
			});

			// Filter by board using combobox
			jQuery('#boardFilter').on('change', function () {
				const boardValue = this.value;
				tablaElement.column(2).search(boardValue).draw();
				// Update URL with the new filter
				updateUrlWithFilters(boardValue);
			});
		}
	}

	// Function to update the URL with filter parameters
	function updateUrlWithFilters(boardFilter) {
		const url = new URL(window.location);
		if (boardFilter) {
			url.searchParams.set('board', boardFilter);
		} else {
			url.searchParams.delete('board');
		}
		window.history.replaceState(null, '', url);
	}

	// Function to read parameters from the URL
	function getUrlParam(name) {
		const urlParams = new URLSearchParams(window.location.search);
		return urlParams.get(name);
	}

	// Call setup function when document is ready
	jQuery(document).ready(function () {
		// Read parameters from the URL
		const initialBoard = getUrlParam('board');
		
		setupAllTasksTable(initialBoard);

		// If there is a board filter in the URL, apply it
		if (initialBoard) {
			jQuery('#boardFilter').val(initialBoard);
		}

			   // Handle the click event on the "Today" checkbox
		document.querySelectorAll('.today-checkbox').forEach(checkbox => {
			checkbox.addEventListener('change', function() {
				const taskId = this.dataset.taskId;
				const isChecked = this.checked;
				// Here you can implement the AJAX logic to update the task status
				console.log(`Task ID: ${taskId}, Today: ${isChecked}`);
			});
		});
	});


document.querySelectorAll('#tablaTareas tbody a[data-bs-toggle="modal"]').forEach(function (link) {
	link.addEventListener('click', function (event) {
		const taskTitle = event.target.textContent; // Get the task title
		const modalTitle = document.querySelector('#task-modal .modal-title');
		modalTitle.textContent = taskTitle; // Change the modal title
		
		// Here you can add logic to change the modal content according to the task.
	});
});


	</script>

</body>

</html>
