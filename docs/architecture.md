# Architecture

[decker.php](../decker.php) loads the plugin, enforces the supported site scope on multisite, and registers activation, deactivation and upgrade hooks. [Decker](../includes/class-decker.php) assembles the domain, admin and public components. [Decker_Loader](../includes/class-decker-loader.php) registers their WordPress hooks. Keep lifecycle and rewrites at those entry points and put domain behavior in the class that owns it.

| Responsibility | Implementation and persistence |
| --- | --- |
| Tasks and knowledge base | [Custom post types](../includes/custom-post-types) store tasks as `decker_task` and knowledge-base entries as `decker_kb`. Task post meta holds state such as assignees, responsible user, visibility, dates, subtasks and external identifiers. WordPress owns post authorship, comments and revisions. |
| Boards, labels and events | Boards and labels are terms in `decker_board` and `decker_label`. The `decker_action` taxonomy classifies tasks; scheduled and triggered work uses WordPress hooks. Board stack and task ordering are handled through the [task model and manager](../includes/models). |
| Admin and public UI | [Admin classes](../admin) own settings and administration. [Public classes](../public) select routes and views, enqueue page-specific dependencies and localize settings and request data. The JavaScript in `public/assets/js` uses WordPress REST and AJAX, plus Heartbeat for the edit session. |
| External services | Nextcloud Deck is an import source. [Email-to-post](../includes/class-decker-email-to-post.php) authenticates inbound requests, parses mail using the bundled parser and delegates board resolution and attachment handling. The [notification handler](../includes/class-decker-notification-handler.php), [store](../includes/class-decker-notification-store.php) and [mailer](../includes/class-decker-mailer.php) handle outgoing notifications and mail. |
| Agent entry points | [Abilities registration](../includes/class-decker-abilities.php) is optional. [The service](../includes/class-decker-ability-service.php) delegates to access, query and command classes. See [agent interfaces](agent-interfaces.md) for discovery, execution and client behavior. |

## Authorization and task edits

At the Abilities boundary, [task access](../includes/class-decker-ability-task-access.php) requires an authenticated user with `edit_posts` and the configured minimum role. For a specific task, the service resolves the task and checks `read_post` or `edit_post` for its ID. Hidden visibility delegates to the task type, shared with the REST checks. The list service applies visibility before pagination. A visible task can still be read-only for a particular user. Hidden visibility for related users does not grant edit permission.

Authentication and permission failures have distinct application errors with 401 and 403 status data. Missing task errors come from the task store. Transport layers can apply their own authentication and error handling. Agent and MCP clients use the identity established by the host transport and the same ability permissions. Check registration, delegated callbacks, object access and serialization together when modifying this boundary. Existing [Abilities tests](../tests/unit/includes/DeckerAbilitiesTest.php) cover the authenticated role gate, anonymous failures, task lifecycle and hidden listings; [integration tests](../tests/integration) cover REST visibility and lock-sensitive write paths.

The registered permission callbacks are the public execution boundary. The query and command classes are internal delegates and rely on that boundary. The task input validator also checks author changes and validates assignee and responsible-user IDs before storage. Call the registered ability when invoking one of these operations through a new transport.

[Command handling](../includes/class-decker-ability-command-service.php) validates updates, checks revision and lock state and delegates persistence. [Task lock state](../includes/class-decker-task-lock-state.php) stores the owner, generation and timestamp and mirrors the native WordPress lock. Takeover issues a new generation even in another tab of the same account. Release preserves the last generation and removes only its own native mirror. A stale save fails before the edit is applied. See [edit concurrency](adr/001-task-edit-concurrency.md) and [Heartbeat availability](adr/002-heartbeat-server-availability.md) for the UI recovery behavior, and [lightweight subtasks](adr/003-lightweight-subtasks.md) for the metadata contract.

## Persistence and release boundaries

Use the task and term APIs for writes so WordPress metadata, revisions and caches stay in sync. Inbound email has a separate authentication boundary and should keep attachment handling behind its allowlist. Core REST, plugin AJAX and Abilities are distinct routes into the plugin and require checking each route's authorization and data contract.

[Development](development.md) describes the existing PHPUnit, Vitest and Playwright entry points. [Release automation](../.github/workflows/release.yml) installs Composer dependencies, verifies the bundled mail parser, compiles translations and builds the distribution using `.distignore`. The local `make package` target creates a ZIP of the runtime plugin.
