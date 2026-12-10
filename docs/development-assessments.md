# Development tooling assessments

## Candidate agent skills

Reviewed the current source layout at [soderlind/skills, ba09e3b](https://github.com/soderlind/skills/tree/ba09e3b76bfd779c218e07365ceff318b5bf6743). GitHub CLI 2.106.1 supports `gh skills install OWNER/REPO skills/NAME --dir .agents/skills` and can pin a reviewed revision. The previously tagged v1.4.1 tree does not contain two candidates, so an unpinned installation can inspect or retrieve different content.

The upstream README declares MIT for all skills. The five packages were installed from the reviewed revision with `gh skills install --pin` and linked from the Claude skills directory. The [local MIT notice](../.agents/licenses/soderlind-skills-MIT.txt) records the upstream declaration. A [root license file and copyright notice](https://github.com/soderlind/skills/issues/21) were requested upstream. The updater recognizes the GitHub provenance and skips pinned versions. Review a new upstream revision, including its license notice, before changing these pins.

| Candidate | Assessment |
| --- | --- |
| `wp-mutate` | Adds survivor triage beyond the existing test guidance. Its Node detector probes the host PHP executable, which cannot verify the coverage driver in the container. Use the existing integration bootstrap and count test kills separately from timeouts and errors. |
| `wp-ability-auth` | Overlaps the existing Abilities API, REST and security guidance. Its object checks are useful review questions. Avoid adopting a general administrative capability or collapsing authentication, authorization and missing-resource errors. |
| `document-architecture` | Complements the existing development docs and ADRs with a component and trust-boundary map. Keep the existing documentation layout and record decisions only when they have lasting value. |
| `acceptance-test` | Overlaps Playwright guidance. Trace existing requirements to user-visible assertions in the established suite. An interview and new Playwright server configuration would duplicate existing evidence and tooling for the lock journey. |
| `browser-native` | Its Node scanner searches package manifests and can write a report when given an output path. The runtime dependencies enqueued by PHP and provided by WordPress are outside that inventory. Its suggestions require behavioral and browser support checks. |

`wp-org-review` is outside the approved scope and overlaps the existing WordPress directory guidance.

The Stryker development dependencies currently inherit moderate `minimatch` advisories. The manual workflow uses fixed repository-controlled paths and accepts no user-supplied glob input. Recheck the upstream dependency range when updating Stryker. [Glob resource use](https://github.com/advisories/GHSA-g3hv-75wg-m249), [Escaped glob matching](https://github.com/advisories/GHSA-c859-jr93-m5j4)

## Browser dependency inventory

`package.json` contains development tools. Review the [public asset registry](../public/class-decker-public-assets.php), [admin enqueue code](../admin/class-decker-admin.php) and the scripts under `public/assets/js` for the runtime inventory. The scripts ship directly with the plugin. WordPress supplies jQuery, Heartbeat, the Backbone-based REST client, media and Classic Editor/TinyMCE. CDN dependencies include Bootstrap, Tablesort, SimpleBar, SortableJS, Choices, SweetAlert2 and Chart.js, with Dragula on the board, DataTables and extensions on the tasks screen, and Quill assets when configured. The theme scripts and CSS are local assets. The runtime mail parser under `admin/vendor` is PHP.

| Opportunity | Compatibility gate |
| --- | --- |
| Convert isolated request and query utilities to `fetch`, `AbortController`, `URL` and `URLSearchParams`. | The APIs are widely available. Preserve WordPress REST nonce and credential handling, response parsing, HTTP failure handling, abort behavior and encoding. [Fetch](https://developer.mozilla.org/en-US/docs/Web/API/Window/fetch), [URLSearchParams](https://developer.mozilla.org/en-US/docs/Web/API/URLSearchParams), [AbortController](https://developer.mozilla.org/en-US/docs/Web/API/AbortController) |
| Use native DOM, form and array APIs for small standalone helpers. | Check delegated event handling, submitted field names, disabled controls and repeated values. `structuredClone` is widely available for compatible data, but cannot preserve functions or DOM nodes. Avoid substituting it for arbitrary object copying. [Structured clone](https://developer.mozilla.org/en-US/docs/Web/API/Window/structuredClone) |
| Consider `Intl` when rendering dates and numbers. | Keep site timezone and date-only values explicit. Locale formatting is independent of parsing and storage. Validate exact methods and supported browsers. |
| Evaluate `<dialog>` or popovers for a standalone component. | Dialog has broad support and popover support varies by feature and browser. Audit focus restoration, dismissal, stacking, labels, keyboard behavior and integration with existing Bootstrap instances. [Dialog](https://developer.mozilla.org/en-US/docs/Web/HTML/Reference/Elements/dialog), [Popover](https://developer.mozilla.org/en-US/docs/Web/API/Popover_API) |

Keep WordPress Heartbeat and editor integrations. The sortable boards, searchable selects, data tables and charting require their own interaction and accessibility work before a replacement can be considered. Track those changes separately. The pilot strengthens tests on the existing browser module without changing its runtime behavior.
