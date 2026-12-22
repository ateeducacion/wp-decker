document.addEventListener('DOMContentLoaded', function () {
    const modalElement = document.getElementById('task-modal');
    let pendingTaskRequest = null;
    let requestGeneration = 0;
    let parentTaskLink = null;

    /**
     * Return a task ID as a decimal string without numeric coercion.
     *
     * @param {number|string} taskId The task ID to validate.
     * @return {string|null} The validated task ID, or null when invalid.
     */
    function normalizeTaskId(taskId) {
        const value = String(taskId);
        return /^(0|[1-9]\d*)$/.test(value) ? value : null;
    }

    /**
     * Render the task modal title without interpreting task data as HTML.
     *
     * @param {jQuery} modalTitle The jQuery-wrapped title element.
     * @param {number|string} taskId The task ID to render.
     */
    function renderTaskModalTitle(modalTitle, taskId) {
        const safeTaskId = normalizeTaskId(taskId);
        if (!safeTaskId || safeTaskId === '0') {
            modalTitle.text(deckerVars.strings.task);
            return;
        }

        const permalink = deckerVars.taskPermalinkStructure.replace('%d', safeTaskId);

        modalTitle.empty();
        modalTitle.append(document.createTextNode(deckerVars.strings.task_number.replace('%s', safeTaskId) + ' '));
        const copyLink = jQuery('<a></a>')
            .attr('href', '#')
            .addClass('copy-task-url')
            .attr('data-task-url', permalink)
            .attr('title', deckerVars.strings.copy_task_url)
            .append(jQuery('<i></i>').addClass('ri-clipboard-line'));
        modalTitle.append(copyLink);
    }

    /**
     * Fetch the task card markup and (re)initialize it inside the modal body.
     *
     * @param {jQuery} modal  The jQuery-wrapped modal element.
     * @param {number} taskId The task ID to load (0 for a new task).
     */
    function loadTaskCard(modal, taskId) {
        const generation = ++requestGeneration;
        if (pendingTaskRequest) pendingTaskRequest.abort();
        modal.find('#task-modal-body').html('<p>' + jsdata_task.loadingMessage + '</p>');

        var url = jsdata_task.url;
        const params = new URLSearchParams(window.location.search);
        const boardSlug = params.get('slug'); // If present.

        pendingTaskRequest = jQuery.ajax({
            url: url,
            type: 'GET',
            data: {
                id: taskId,
                slug: boardSlug,
                nonce: jsdata_task.nonce,
                nocache: new Date().getTime()
            },
            success: function (data) {
                if (generation !== requestGeneration) return;
                modal.find('#task-modal-body').html(data);

                const modalTitle = modal.find('#NewTaskModalLabel');
                renderTaskModalTitle(modalTitle, taskId);

               // After loading the content, initialize the JS functions
                if (typeof window.initializeSendComments === 'function' && typeof window.initializeTaskPage === 'function') {
                    window.initializeSendComments(modal[0]);
                    window.initializeTaskPage(modal[0]);
                }
            },
            error: function (xhr, status) {
                if (generation !== requestGeneration || status === 'abort') return;
                modal.find('#task-modal-body').html('<p>' + jsdata_task.errorMessage + '</p>');
            }
        });
    }

    /**
     * Destroy per-card JS instances so the card can be reinitialized cleanly.
     *
     * @param {jQuery} modal The jQuery-wrapped modal element.
     */
    function cleanupTaskModal(modal) {
        ++requestGeneration;
        if (pendingTaskRequest) { pendingTaskRequest.abort(); pendingTaskRequest = null; }
       // Remove the data-* attributes used to track initialization
        modal[0].removeAttribute('data-send-comments-initialized');
        modal[0].removeAttribute('data-task-page-initialized');

        // Destroy instances of Choices.js if necessary
        if (window.Choices) {
            const assigneesSelectInstance = window.assigneesSelect;
            if (assigneesSelectInstance) {
                assigneesSelectInstance.destroy();
                window.assigneesSelect = null;
            }

            const labelsSelectInstance = window.labelsSelect;
            if (labelsSelectInstance) {
                labelsSelectInstance.destroy();
                window.labelsSelect = null;
            }
        }


        // Tear down the classic (TinyMCE) editor for the departing card.
        if (typeof window.destroyTaskEditor === 'function') {
            window.destroyTaskEditor();
        }
    }

    // WordPress dialogs live outside the Bootstrap modal; let them receive focus.
    document.addEventListener('focusin', function(event) {
        if (modalElement?.classList.contains('show') && event.target.closest('.mce-window, .mce-inline-toolbar-grp, #wp-link-wrap, .media-modal')) {
            event.stopImmediatePropagation();
        }
    });

    modalElement?.addEventListener('click', function (event) {
        const link = event.target.closest('a[data-decker-parent-task]');
        if (!link || event.defaultPrevented || event.button !== 0 ||
            event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }

        event.preventDefault();
        parentTaskLink = link;
        bootstrap.Modal.getOrCreateInstance(modalElement).hide();
    });

    jQuery('#task-modal').on('hide.bs.modal', function (e) {
       // If we have unsaved changes, ask for confirmation
        if (window.deckerHasUnsavedChanges) {
            e.preventDefault(); // Prevents modal closing

            // Show the confirm dialog (with sweetalert)
            Swal.fire({
                title: deckerVars.strings.unsaved_changes_title,
                text: deckerVars.strings.unsaved_changes_text,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: deckerVars.strings.close_anyway,
                cancelButtonText: deckerVars.strings.cancel
            }).then((result) => {
                if (result.isConfirmed) {
                    // The user has confirmed to close and discard
                    window.deckerHasUnsavedChanges = false;
                    // Force closing the modal
                    jQuery('#task-modal').modal('hide');
                } else {
                    parentTaskLink = null;
                }
            });
        }
    });

    jQuery('#task-modal').on('show.bs.modal', function (e) {
        var modal = jQuery(this);
        var taskId = jQuery(e.relatedTarget).data('task-id'); // It can be 0 (new task).
        this.dataset.deckerRequestedTab = e.relatedTarget?.dataset?.deckerOpenTab || '';
        loadTaskCard(modal, taskId);
    });

// Clear data-* attributes when closing the modal to allow reinitialization
    jQuery('#task-modal').on('hidden.bs.modal', function () {
        var modal = jQuery(this);

        // Release the edit lock when the current user owns it.
        if (typeof window.deckerReleaseActiveTaskLock === 'function') {
            window.deckerReleaseActiveTaskLock();
        }

        cleanupTaskModal(modal);

        const nextTaskLink = parentTaskLink;
        parentTaskLink = null;

        // If a "For today" change was made while the card was open, refresh the
        // parent view so the board/priority today indicators are up to date.
        // Subtask edits do the same: the card's chips, its counter and the
        // faces on them are rendered by PHP, so the board behind the modal is
        // stale the moment one changes.
        // Saving with Save (which keeps the card open) leaves it stale as well.
        if (window.deckerTodayChangedInSession || window.deckerSubtasksChangedInSession || window.deckerTaskSavedInSession) {
            window.deckerTodayChangedInSession = false;
            window.deckerSubtasksChangedInSession = false;
            window.deckerTaskSavedInSession = false;
            if (nextTaskLink) {
                window.location.assign(nextTaskLink.href);
            } else {
                window.location.reload();
            }
        } else if (nextTaskLink) {
            bootstrap.Modal.getOrCreateInstance(this).show(nextTaskLink);
        }
    });

    /**
     * Reload the currently open task card in place, without closing the modal.
     *
     * Used after a lock takeover (to activate editing) or when the previous
     * editor reloads a card taken over by someone else. Falls back to false
     * when the card is not shown inside the modal (e.g. the full-page view).
     *
     * @param {number} taskId The task ID to reload.
     * @return {boolean} True when the in-place reload was triggered.
     */
    window.deckerReloadTaskCard = function (taskId) {
        if (!modalElement || !modalElement.classList.contains('show')) {
            return false;
        }
        const modal = jQuery(modalElement);
        cleanupTaskModal(modal);
        loadTaskCard(modal, taskId);
        return true;
    };
});
