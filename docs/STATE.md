# SimpleLMS Project State

Last updated: 2026-12-01

## Current objective

SimpleLMS is a WordPress-native LMS with separate course and lesson post types, ordered many-to-many curricula, native enrollment, context-aware learner progress, Presto Player event tracking, Gravity Forms verification, and Gravity PDF certificate integration. Pods is not a runtime dependency of the core plugin.

The separate `simple-lms-migrator` plugin has completed the approved three-batch staging conversion. Native content, relationships, enrollment, and historical progress are migrated and verified. Learner-facing runtime acceptance remains blocked because course curriculum rendering, Presto player rendering, completion UI, and Beaver Builder modules have not been implemented.

## Target site

- Intended hostname in the brief: `staging.laseresthetics.org`.
- Authorized NovaMira profile: `staging.laseraesthetics.org`.
- Authorized site URL: `https://staging.laseraesthetics.org/`.
- Verified environment: WordPress 7.1.5, PHP 8.3.37, MariaDB 11.8.10.
- Relevant versions: Presto Player 4.5.7, Presto Player Pro 3.3.1, Gravity Forms 3.2.3.1, Gravity PDF 6.18.1, Pods 3.3.9.2, WPComplete 2.9.6, Beaver Builder 2.10.3.1, Beaver Themer 1.6.1.1.
- SimpleLMS core and the migrator were deployed to staging, and Batches 1–3 were completed and verified.
- No runtime-acceptance remediation, form submission, certificate-entry change, legacy-plugin deactivation, decommissioning, or production action occurred.

## Verified legacy schema

The following observations describe the source system that the migrator read during conversion:

- Pods defined one hierarchical `course` post type for both courses and lessons.
- Course-to-lesson relationships used core `post_parent`; lesson order used `menu_order`.
- The inventory contained `62` posts in the `course` pod.
- Enrollment used Pods user meta `enrolled_courses`; `38` non-empty rows were observed.
- Lesson video embeds used shortcodes such as `[presto_player id=920]`.
- WP Complete stored JSON objects in user meta `wpcomplete`: `1474` rows, including `1405` empty values, `69` JSON objects, and `57` completed records across `33` distinct posts.
- Completed child lessons mapped to courses through `post_parent`; standalone completed course IDs were `688`, `697`, `708`, and `1189`.

These legacy structures are migration inputs only. SimpleLMS core no longer resolves content or access through Pods.

## Native content model

### Custom post types

- `slms_course`
  - Label: Courses.
  - Public archive and rewrite slug: `/courses/`.
  - Supports title, editor, featured image, excerpt, custom fields, and revisions.
  - Exposed through the WordPress REST API.
- `slms_lesson`
  - Label: Lessons.
  - Public rewrite slug: `/lessons/`.
  - Supports title, editor, featured image, excerpt, custom fields, and revisions.
  - Exposed through the WordPress REST API.
- `slms_course_cat` is a public hierarchical taxonomy available to both post types.

Plugin activation registers the native schema and flushes rewrite rules so the new permalinks are persisted.

Staging currently contains `10` published `slms_course` posts (`1863`–`1872`) and `26` published `slms_lesson` posts (`1873`–`1898`). Batch 2 stored `57` ordered curriculum links and synchronized the reverse lesson-to-course lookups.

### Ordered relationships

- Course curriculum: `_slms_lesson_ids` on each `slms_course`, stored as an ordered `int[]`.
- Reverse lookup: `_slms_course_ids` on each `slms_lesson`, stored as an `int[]`.
- `Relationships::set_course_lesson_ids()` updates the course list and synchronizes reverse lookups.
- `Relationships::get_lesson_courses()` reads the reverse meta directly without a course scan or `LIKE` query.
- A canonical lesson can therefore belong to multiple courses without duplicate posts or duplicated Presto Player content.

### Context-aware lesson URLs

Course lesson links include `?course_id={id}` when the lesson belongs to that course. The frontend validates the requested context against the course curriculum before enqueueing the player tracker.

The completion request sends both `lesson_id` and `course_id`. Completion is stored once under the canonical lesson ID, while next-step navigation remains inside the active course.

## Native access and progress

- Enrollment meta: `_slms_enrolled_courses`, stored as an `int[]` of `slms_course` IDs.
- Default access method: `native`.
- Optional WooCommerce adapter: product or variation meta `_slms_course_id`.
- Optional PMPro adapter: membership-level meta `_slms_course_ids`.
- Logged-in access remains available as an explicit alternate mode.
- Legacy Pods settings and relationship modes were removed from Settings.

Progress meta:

- `_slms_completed_lessons`: keyed by canonical lesson ID; records contain `course_id` and `completed_at`, and migrated records may retain `first_seen` and source metadata.
- `_slms_completed_courses`: keyed by native course ID with a MySQL timestamp.
- `_slms_verified_courses`: keyed by native course ID with Gravity Forms entry, form, PDF configuration, and verification timestamp data.

When a shared lesson is completed, every related course recalculates completion from the canonical lesson ID. The active course still controls the next lesson or verification URL.

## Admin and frontend implementation

- React 19 and Tailwind CSS v4 power the Settings admin and Curriculum Builder.
- The Curriculum Builder searches canonical lessons, attaches them to a course, removes them, and reorders them with up/down controls.
- Course admin columns show lesson count and assigned WooCommerce product, variation, or PMPro level.
- Lesson admin columns show assigned course badges and Presto Player video ID/status.
- Admin styles are mounted in a shadow root to avoid changing WordPress core admin styling.
- `player-tracker.js` uses native `fetch`, listens for Presto Player's `endedMedia` event, and retains a native `<video> ended` fallback.
- Completion requests are duplicate-safe and return the active course progress, next-step URL, and verification URL when complete.
- The REST completion endpoint and event tracker exist, but the plugin does not render a Presto player, curriculum outline, lesson navigation, or completion button.
- No SimpleLMS Beaver Builder module library exists yet. Existing staging layouts still use legacy Pods conditions and hierarchical shortcodes.

## Verification and certificate integration

Local defaults preserve the identifiers requested in the brief:

- Verification page: `465`.
- Gravity Form: `5`.
- Course URL field: `18`.
- Gravity PDF template: `324` / `aala-certificate`.
- Account page: `322`.

Staging settings use Gravity PDF template ID `324` with slug `aalp-certificate`. Live Gravity Forms field `18` and the Gravity PDF conditional rules still contain legacy `/course/...` URLs, while native course permalinks use `/courses/...`. `Gravity_Forms::url_path()` normalizes trailing slashes but does not translate those prefixes. This is a suspected certificate blocker and has not been confirmed through an approved learner submission.

The published account page uses Beaver Builder tabs. Its certificate tab still contains `Coming Soon!`, although the existing certificate block `478` lists Gravity PDF downloads. The native account shortcode is not present in the live layout.

The certificate page `465` places Gravity Form `5` inside a column gated by legacy referrer rules. Direct native verification links therefore render a blank page. Any layout or Gravity Forms/PDF reconciliation requires separate approval.

## REST API

Namespace: `/wp-json/simple-lms/v1/`

- `POST /complete` — records canonical lesson completion in an explicit course context.
- `GET /courses` — lists courses for the Curriculum Builder.
- `GET /lessons` — searches canonical lessons for the Curriculum Builder.
- `POST /courses/{id}/lessons` — saves an ordered curriculum and synchronizes reverse lookups.
- `GET /videos` — searches the Presto Player Media Hub (`pp_video_block`) with pagination.
- `GET /settings` — returns settings and system status for administrators.
- `POST /settings` — validates and saves administrator settings.

Cookie-authenticated requests use the standard `X-WP-Nonce` header.

## Migration boundary

`simple-lms-migrator` remains a separate disposable plugin. It reads legacy content, WP Complete history, and Pods enrollment only for migration. Core SimpleLMS does not require Pods, WP Complete, WooCommerce, PMPro, Gravity Forms, or Gravity PDF to load; those integrations are used only when their features are selected or invoked.

Migration writes do not fire SimpleLMS completion or verification hooks and do not issue certificates.

## Validation results

- Core dependency-free integration suite: `69` assertions passed.
- Migrator dependency-free integration suite: `301` assertions passed.
- Coverage includes native CPT registration, activation rewrite flushing, archive rewrite precedence, ordered many-to-many storage, O(1) reverse lookup, context-aware URLs, enrollment, shared completion, active-course next steps, REST curriculum updates, guarded and idempotent migration batches, learner-state remapping, rollback behavior, settings cleanup, and verification identifiers.
- PHP syntax checks passed for both plugin bootstraps and all core/migrator includes.
- The migrator ZIP passed archive-integrity and source-content comparisons.

Completed staging migration:

```text
Batch 1: 10 courses created; 26 canonical lessons created
Batch 2: 10 courses linked; 57 curriculum links; 0 products; 0 levels
Batch 3: 70 users updated; 57 lesson records; 10 course records
         37 enrollment records; 0 verification records
```

Post-Batch-3 verification confirmed `70` valid pre-migration backups, `280` native learner-meta rows, preserved legacy enrollments, unchanged curricula and reverse lookups, and zero pending learner-state writes. Stable hashes:

```text
plan_hash:        c6b4c57b0fd8b55843906ee983ad6bcab4038b037e99c9a318bee6b9cf0bfc1e
relationship_hash: 9668dd366b9b3c94bd876834825a67b7b24b976c02a2f90b5c383bcfe65ad0ae
progress_hash:    9ea219f55ef0ed15e161291f784cf5374fcbcc411f4845919afb7f385ca10840
```

## Known limitations and approval gates

- Native single-course URLs resolve, but no curriculum or lesson links render because native singular rendering and Beaver Builder modules are missing.
- Native lesson URLs resolve and retain `_lms_presto_video_id`, but no Presto player renders. The tracker cannot complete a player that is absent from the DOM.
- The account page loads SimpleLMS assets but has no native account dashboard; its Beaver tabs still use legacy/Pods content.
- Direct native certificate links are blank because the live form column depends on legacy referrer rules.
- Gravity Forms and Gravity PDF still use legacy `/course/...` values; native-to-legacy URL reconciliation remains unapproved and untested.
- Authenticated playback, completion writes, verification submissions, and certificate downloads require an approved learner test account and explicit approval.
- Native `/courses/` rewrites can overlap the legacy Pods course rewrite while both plugins remain active. Recheck routing after any future permalink flush or Pods deactivation.
- Legacy Pods, WPComplete, and other legacy plugins remain active. No decommissioning or production action is authorized.

## Phase 0 reconnaissance (2026-11-30, read-only via Novamira)

Read-only `execute-php` audits against `staging.laseraesthetics.org` (attention 0, no writes, no human confirmation gate triggered):

- Saved `simple_lms_settings` is a flat array matching local defaults except `pdf_template_slug = 'aalp-certificate'` (local default remains `aala-certificate`). `pdf_template_id` is still `324`. `access_method = 'native'`.
- Gravity PDF reconciliation: post `324` does not exist on staging. Post `334` exists (`pdf_template` type, title "Certificate", slug `certificate`, publish). All 11 active Gravity PDF configurations on form `5` use template slug `aalp-certificate`. Authoritative staging pairing is therefore `334` / `aalp-certificate`; the brief default `324` / `aala-certificate` is stale. The `pdf_template` CPT is not registered in REST context, and `GFPDF_VERSION` is undefined there while `GPDFAPI` / `GFPDF_Core_Model` exist; detection must use class existence.
- Pages and form: `322` = "My Account" (publish), `465` = "Certificate" (publish), Gravity Form `5` = "Certificate" (active). Field `18` = "Course" select with 10 choices, all legacy production `https://laseraesthetics.org/course/...` URLs.
- Presto Player 4.5.7 active; `pp_video_block` registered with 27 published Media Hub videos (samples: 936–940). All 26 `slms_lesson` posts carry `_lms_presto_video_id` meta; zero inline Presto shortcodes/blocks remain in `post_content` (migrator cleaned them). The canonical video meta key is `_lms_presto_video_id` (not `_slms_presto_video_id`).
- Access adapters: native enrollment active with 20 users holding non-empty `_slms_enrolled_courses`. WooCommerce and PMPro are not active on staging; 0 `_slms_course_id` product rows; 26 legacy `_slms_course_ids` level-mapping rows remain as migration residue.

Naming decisions for the settings refactor (backward compatibility takes precedence over the brief's field table): existing option keys `access_method`, `presto_event`, `course_field_id`, `pdf_template_id`, `pdf_template_slug` and the `_lms_presto_video_id` lesson meta are kept; only genuinely new keys are added. `GET /settings` keeps `settings` + `system` and adds a `status` alias plus an additive `meta` object.

## Settings refactor and Presto lesson picker (2026-11-30, local only)

Implemented locally and validated; not deployed to staging:

- Settings screen reorganized into General / Integrations / Advanced tabs inside the existing Shadow DOM root, with URL-hash persistence (`#general`, `#integrations`, `#advanced`, `#curriculum`), per-tab dirty indicators, searchable page/form/template selects, and a unified Save bar. The `simple_lms_settings` option stays a flat array; existing keys were not renamed.
- New additive settings: `verification_provider` (`gravity_forms`), `certificate_provider` (`gravity_pdf`), `enable_native_quizzes` / `enable_native_certificates` (false), `presto_video_placement` (`above`), `presto_auto_complete` (true), `enable_legacy_cpt_override` (false). Native provider values are coerced back to legacy unless their feature flag is enabled. CPT slugs are locked to `slms_course` / `slms_lesson` unless the override is unlocked.
- `GET/POST /settings` keeps `settings` + `system`, adds a `status` alias and an additive `meta` object (published pages, active forms, active PDF template slugs, candidate `pdf_template` posts, `gravity_pdf_mismatch` + reasons). Saves are partial-merge: only submitted keys are sanitized and merged.
- New `GET /videos` endpoint searches the Presto Media Hub (`pp_video_block`) with pagination and returns `presto_active: false` when the post type is absent.
- `slms_lesson` edit screens get a side meta box with a React Media Hub picker (own Vite entry `build/admin/lesson-video.js`, shadow-root scoped CSS). Both admin bundles now load via `wp_enqueue_script_module` because they share a React chunk; localization is attached as inline `before` scripts.
- Single lesson content auto-injects `[presto_player id=…]` above/below per `presto_video_placement`, skips `manual`, and never double-renders when an inline shortcode/block or legacy `lesson_video` meta already exists. The tracker enqueue additionally respects `presto_auto_complete`.
- New `Providers` class routes verification/certificate URLs between legacy Gravity integrations and future native modules via `simple_lms_native_verification_url` / `simple_lms_native_certificate_url` filters; both providers converge on `simple_lms_course_verified`. Gravity Forms hooks are gated on `verification_provider = gravity_forms`.
- Validation: `php tests/run.php` = 121 assertions passed (69 prior + 52 new); `npm run build` clean; PHP syntax checks passed for all changed files.

## Staging deployment and verification (2026-11-30, approved)

User approved "Deploy + verify". Two hash-verified ZIP extractions over `wp-content/plugins/simple-lms/` (26 files each; no option, activation, or content changes; `simple_lms_settings` confirmed byte-identical after both):

1. Initial deploy exposed a guard bug: all 26 migrated lessons retain legacy `lesson_video` meta (`[presto_player id=…]`) while `post_content` is clean. The double-render guard originally inspected that meta and blocked injection on every lesson.
2. Fix: `has_inline_presto_embed()` now inspects only `post_content` (the rendered surface); legacy meta remains a video-ID fallback only. Local suite grew to 121 assertions. Corrected ZIP redeployed (sha256 `8dab4211…0477e`).

Verified live after deploy (read-only internal REST requests):

- `GET /settings` = 200 with `settings`, `system`, `status`, `meta`; stored option still flat and untouched (`pdf_template_slug = aalp-certificate`, `pdf_template_id = 324`); new keys hydrate with defaults.
- Mismatch detection reports `gravity_pdf_mismatch: true` with reason `template_post_missing` (saved 324 absent; live candidate 334 "Certificate" listed; active configs use `aalp-certificate`).
- `meta`: 11 published pages, 5 active forms, PDF template slugs, template posts. WooCommerce/PMPro badges report inactive.
- `GET /videos` = 200, `presto_active: true`, 27 total; `search=Melasma` returns video 938.
- `the_content` injection filter registered at priority 20.
- OPcache `revalidate_freq = 60` on staging: runtime checks must wait ~60s after file extraction.

Pending at session end: the final read-only verification call (lesson-page HTTP render check) is awaiting site-side confirmation, request `1b9bb4267622c0e77868cd64097173dd`. Admin tab rendering in the browser and the learner playback/completion test still require an approved admin/learner session.

## Admin render fix and browser verification (2026-11-30, approved)

User reported the settings dashboard blank (`Cannot read properties of undefined (reading 'cssUrl')`) and the lesson video selector empty, and required generic unbranded labels.

- Root cause: `wp_add_inline_script()` attached to `wp_enqueue_script_module` handles never printed the config objects (script modules live in a separate registry). Fix: print `window.simpleLMSAdmin` as a classic inline script inside `Admin::render_page()`, and `window.simpleLMSLessonVideo` via `admin_print_footer_scripts`; classic scripts always run before deferred modules.
- Generic naming: meta box and admin column now "Lesson Video"; picker strings use "video library"/"Video ID"; settings card "Video Player", field "Video Completion Event"; DOM ids renamed to `slms-lesson-video-*`. Internal option/meta keys unchanged for compatibility.
- Local suite: 124 assertions pass; clean build. Third hash-verified deployment (`f079fcee…b7c2`); settings option again byte-identical.
- Browser verification through a temporary Novamira admin session: all 17 checks passed — three settings tabs render, mismatch banner present, General/Integrations/Advanced fields correct, and the Lesson Video panel shows the assigned video (ID 940) with live search returning "Melasma and Laser Hair Removal" (#938) from the 27-video library. No console errors. Screenshots: `/tmp/integrations-tab.png`, `/tmp/advanced-tab.png`.
- The earlier pending render check was approved and confirmed frontend player injection on lesson 1873 (`simple-lms-lesson-video` wrapper with a rendered player).

## Native quizzes, native certificates, and provider seam (2026-11-30, local only)

Implemented locally and validated; not deployed to staging. Gate 0 repo hygiene completed first: `.novamira-phase0-audit.php` and `.novamira-upload.py` were inspected (no credentials, endpoints, or secrets in the files or in git history — upload tokens are fetched at runtime), untracked via `git rm --cached`, and `.gitignore` now excludes all `/.novamira-*` artifacts. No credential rotation was required.

### Phase 5 — provider seam

- `includes/class-verification.php` (facade) and `includes/class-certificates.php` (facade + native engine) mirror the Access adapter pattern. `Providers` keeps URL routing; `verification_provider` / `certificate_provider` dispatch to Gravity Forms / Gravity PDF or the native engines.
- Unified completion contract: `Progress::mark_course_verified()` accepts a provider context and fires `simple_lms_course_verified` with the legacy three arguments plus a fourth context array (`provider`, `reference_id`, `verified_at`, `user_id`, `course_id`). Existing three-arg listeners are unaffected. Verified-course meta now stores `provider` and `reference_id`.
- Dual-read certificate ledger: `Providers::certificate_url()` resolves an issued native record first (regardless of the active engine) and falls back to the historical Gravity PDF URL. `[simple_lms_certificates]` / `[simple_lms_account]` aggregate both sources; native rows render frozen snapshot titles and issue dates.

### Phase 6 — native quizzes

- `slms_quiz` CPT (non-public, `show_in_rest`) with `_slms_quiz_questions` (answer keys registered with `show_in_rest = false`), `_slms_quiz_pass_percentage` (default 80), `_slms_quiz_max_attempts` (0 = unlimited), `_slms_quiz_require_lessons_complete` (default true). Course binding `_slms_quiz_id` with synchronized reverse meta `_slms_quiz_course_id`; a quiz verifies exactly one course.
- Question types: `single_choice`, `multi_choice`, `true_false`, `attestation`. An unsigned attestation blocks a pass regardless of score (matches the legacy signed-checkbox verification).
- Attempt audit: append-only immutable records in `_slms_quiz_attempts` user meta (UUID attempt ID, quiz/course, score, passed, pass threshold, answers snapshot, timestamp). User meta was chosen over a custom table to stay consistent with the plugin's learner-state storage and the dependency-free test harness.
- REST: `GET /quizzes` (admin list), `GET /quizzes/{id}` (learner payload strips every `correct` key; `?context=edit` for admins), `POST /quizzes/{id}` (create with `id=0` / update), `POST /quizzes/{id}/submit` (enrollment + lesson prerequisite + attempt budget enforced server-side; passing fires the unified verification hook).
- UI: `src/admin/QuizBuilder.jsx` (question CRUD, type selector, correct-answer marking, up/down reorder, passing score, attempt budget, course assignment) inside the existing Shadow DOM Tailwind bundle; `src/frontend/quiz.js` + `quiz.css` vanilla ES2022 runner (nonce-authenticated fetch, native radio/checkbox keyboard access, instant pass/fail, retry state, certificate link). Quiz auto-places on single `slms_course` pages under the native provider; `[simple_lms_quiz id="…"]` supports custom layouts.

### Phase 7 — native certificates

- `slms_certificate` template CPT with layout preset, orientation, background/logo/signature attachment IDs, signature name, and HTML body supporting `{student_name}`, `{student_email}`, `{course_title}`, `{completion_date}`, `{certificate_code}`, `{site_name}`. Course binding `_slms_certificate_id`; site default `default_certificate_template_id`; built-in layout when neither is set. PHP meta boxes edit templates and course bindings.
- Issuance on `simple_lms_course_verified` when `certificate_provider = native_certificate`: idempotent per user+course, UUID code, frozen `student_name` / `course_title` / email / dates. Records in `_slms_certificates` user meta; public code→owner index in the `simple_lms_certificate_codes` option (autoload off).
- PDF: Dompdf 3.1.6 scoped via Strauss under `SimpleLMS\Vendor\` (committed `vendor-prefixed/`, `composer prefix`). Strauss cannot rewrite two php-font-lib patterns (interpolated `"FontLib\$type\TableDirectoryEntry"` and fixed-depth `getFontType()` namespace indexing); `bin/patch-scoped-vendor.php` patches both after every prefix run. Verified: the scoped autoloader never declares global `Dompdf\Dompdf`, so Gravity PDF coexistence is safe. `certificate_pdf_enabled = false` or any rendering failure falls back to the CSS 2.1 HTML print preview.
- Download: `GET /certificates/{code}/download` (nonce query arg for browser links) verifies ownership or `manage_options`, streams `application/pdf` with Content-Disposition, HTML fallback otherwise. `[simple_lms_verify_certificate]` exposes only name, course, and issue date.

### Validation

- `php tests/run.php`: 216 assertions passed (124 prior + 92 new), including provider routing, answer-key stripping, server-side grading, attestation gate, prerequisite and attempt-budget enforcement, attempt immutability, unified hook context, idempotent issuance, frozen snapshots, 403/404 download rejection, dual-read ledger, real scoped-Dompdf PDF output, and public verification privacy.
- `npm run build` clean; `build/frontend/quiz.js` + `quiz.css` emitted; QuizBuilder utilities compiled into the shadow-scoped `admin.css`; zero jQuery references in `src/frontend/`.
- PHP syntax checks passed for the bootstrap, all includes, tests, and the patch script.

## Staging deployment and native E2E pilot (2026-11-30, approved)

User approved "Deploy + full validation". All Novamira calls completed without a site-side human-confirmation gate.

Deployment: hash-verified ZIP (sha256 `913cae1a…b320`, 416 files, 4,442,028 bytes) uploaded to `wp-content/uploads/` and extracted over `wp-content/plugins/simple-lms/` (execution `44d829d5…`). `simple_lms_settings` confirmed byte-identical after extraction. Runtime checks ran after the 60s OPcache window.

Legacy-mode regression (providers stayed `gravity_forms` / `gravity_pdf`):

- New classes/methods load; `slms_quiz` / `slms_certificate` CPTs register; all four new REST routes register.
- Scoped `SimpleLMS\Vendor\Dompdf\Dompdf` loads while Gravity PDF (`GPDFAPI`) and Gravity Forms (`GFAPI`) remain active; global `Dompdf\Dompdf` is never declared — no autoloader collision.
- `GET /settings` = 200 (legacy providers hydrate from defaults; stored option remains the original 24-key flat array), `GET /videos` = 200 with 27 Media Hub videos.
- Lesson 1873 video renderer still injects the player (video 851); `the_content` filters registered at priorities 20 (video) and 21 (quiz).

Native E2E pilot (test fixtures only; native providers enabled for ~0.6s inside one execute-php call, then settings restored byte-identically in the same call):

1. Quiz locked before lesson completion; locked submit rejected (`simple_lms_quiz_locked`); learner payload strips answer keys.
2. Lesson completed through the canonical completion contract → quiz unlocked.
3. Failing attempt: score 50, no certificate, 1 immutable attempt logged.
4. Passing attempt: score 100, `simple_lms_course_verified` recorded with provider `native_quiz` and attempt reference; certificate `817d0f24-2920-4f6d-a59d-054d990eeece` issued and indexed.
5. PDF generated in-process alongside active Gravity PDF: 18,105 bytes, `%PDF-1.7`, no memory or autoloader errors.
6. HTTP download verified over HTTPS loopback with a 10-minute pilot-user session (created and destroyed in-call): owner 200 `application/pdf` with `Content-Disposition: inline; filename="certificate-817d0f24.pdf"`; unknown code 404; anonymous 401; non-owner rejection verified. Application passwords are disabled by site policy and were not bypassed (the one temporary password created during diagnosis was deleted in-call).
7. `[simple_lms_verify_certificate]` validates the code and exposes only name/course/date (no email).
8. Dual-read: with the engine switched back to `gravity_pdf`, the native certificate URL still resolves, and the ledger shortcode aggregates the native row plus a synthetic legacy row on the pilot user (synthetic verification removed afterwards).

Pilot fixtures retained for future regressions (published, pilot-prefixed): course `1899` (SimpleLMS Pilot Course), legacy-test course `1903`, lesson `1900` (video 940), quiz `1901`, certificate template `1902`, user `1526` (`slms-pilot-learner`). The issued pilot certificate and its code index entry remain. The uploaded deployment ZIP remains in uploads under its sha256 name.

Cutover gate: staging pass recorded. Course-by-course migration off Gravity Forms / Gravity PDF may now be scheduled, but each cutover still requires separate approval; the live Gravity Form `5` field `18` legacy `/course/...` URL reconciliation and the account-page certificate tab layout remain untouched.

## Cleanup & SLMS prefixing (2026-11-30, approved plan executed)

User-approved cleanup/prefixing plan executed locally and deployed to staging.

Local restructure (all moves via `git mv`, history preserved; changes uncommitted):

- All 13 `includes/class-*.php` files renamed to `includes/class-slms-*.php`; namespaced `SimpleLMS\X` classes converted to global `SLMS_*` classes (`SLMS_Access` … `SLMS_Verification`, including `SLMS_Admin` / `SLMS_Settings` which the plan's 11-file map omitted, and `SLMS_REST_API` acronym casing). The scoped `SimpleLMS\Vendor\` Dompdf namespace is unchanged.
- Constants standardized: `SIMPLE_LMS_VERSION/FILE/DIR/URL` → `SLMS_VERSION` / `SLMS_PLUGIN_FILE` / `SLMS_PLUGIN_DIR` / `SLMS_PLUGIN_URL`. Bootstrap now registers an `SLMS_` autoloader (`includes/class-{slug}.php`) instead of the manual require list.
- Public contracts untouched: `simple_lms_*` hooks/shortcodes/options, `simple-lms/v1` REST namespace, `slms_*` CPTs, `_slms_*` meta, `simple_lms_user_has_course_access()` helper.
- `vendor-prefixed/` → `lib/vendor/` (Strauss `target_directory` updated; `composer install && composer prefix` rebuilds cleanly with both php-font-lib patches applied; zero files dropped at root).
- `STATE.md` → `docs/STATE.md`; `assets/fonts/` + `assets/images/` created (`.gitkeep`); README updated (layout section, new filenames, `lib/vendor/`, docs link).
- Dompdf `fontCache`/`tempDir` redirected to `wp-content/uploads/simple-lms/dompdf-cache/` (created via `wp_mkdir_p` with `index.php` silence file); `fontDir` pinned to read-only bundled `lib/vendor/dompdf/dompdf/lib/fonts`.
- `.distignore` added (dev tooling excluded from deploys); `.gitignore` hardened with root-anchored `dompdf_font_family_cache.php` / `*.afm` / `*.ufm` / `*.ttf` patterns.
- Local gates: `php tests/run.php` 218 assertions pass (216 prior + 2 new cache-location checks); `npm run build` writes only to `build/`; repo-wide grep shows zero stale unprefixed class/constant/`vendor-prefixed` references outside historical STATE entries. No credentials in tracked files. Local root had no stray fonts/caches; `.novamira-*` scratch remains ignored.

Staging deployment (hash-verified ZIP `babf4605…71ea`, 422 files, 4,440,024 bytes, extracted over `wp-content/plugins/simple-lms/`):

- Pre-deploy audit: staging root already clean (no stray `.ttf`/`.afm`/`.ufm`/cache/scratch files anywhere outside bundled font dirs).
- Post-extract cleanup: all 13 legacy `includes/class-*.php` deleted; old `vendor-prefixed/` removed (384 entries). `simple_lms_settings` byte-identical. Staging root now exactly: `LICENSE`, `README.md`, `assets/`, `build/`, `includes/`, `lib/`, `simple-lms.php`.
- Runtime (after 60s OPcache window): all 13 `SLMS_*` classes load; zero legacy `SimpleLMS\X` classes declared; `SLMS_VERSION` defined, old constants gone; all 11 REST routes register; `GET /settings` and `GET /videos` = 200 (27 Media Hub videos); providers remain `gravity_forms` / `gravity_pdf`; Gravity PDF (`GPDFAPI`) coexists, global `Dompdf\Dompdf` never declared.
- Pilot smoke (fixtures only): `POST /complete` (user 1526, lesson 1900, course 1899) = 200 idempotent; quiz learner payload strips answer keys; one failing quiz attempt under briefly-enabled native provider (score 0, attempt budget now 0) with settings restored byte-identically in-call; pilot PDF renders 18,105 bytes `%PDF-1.7`; HTTPS download = 200 `application/pdf`, unknown code 404, anonymous rejected.
- Dompdf cache audit: `uploads/simple-lms/dompdf-cache/` contains only `DejaVuSans.ufm.json`, `DejaVuSans-Bold.ufm.json`, `index.php`; zero `dompdf_font_family_cache.php` anywhere in the plugin tree; plugin root clean.
- Admin: `SLMS_Admin::render_page()` prints mount + `window.simpleLMSAdmin` + `cssUrl`; `GET /courses`, `/lessons`, `/quizzes` all 200. Loopback `wp-admin/admin.php?page=simple-lms` fetches 302 to the site's custom `/login/` gate even with valid session cookies (REST accepts the same credentials) — a staging login-policy limitation for synthetic sessions, not a plugin regression; full wp-admin HTML check needs a real browser session.
- The deployment ZIP remains in uploads under its sha256 name. Pilot quiz 1901 attempt budget is now exhausted (3 audit records); future submit smoke tests need a fresh pilot quiz or fixture reset.

## Phase 10 discovery — Course importer & PMPro update plan (2026-11-30, read-only via Novamira)

Two read-only `execute-php` audits (attention 0, `changed_rows: []`, 0 emails) against `staging.laseraesthetics.org` for the approved plan: name-based matching, 90-day expiration, coupon import, per-student purchase history.

### Audit A — courses, levels, coupons, membership state

- **The plan's "defaulted to 10 hours" premise does not match staging.** All 10 levels (1–10) are already bound 1:1 to the correct courses via the `_legacy_post_id` selector mapping (1863→[1], 1864→[2], 1872→[3], 1865→[4], 1866→[5], 1867→[6], 1868→[7], 1869→[8], 1870→[9], 1871→[10]); reverse lookups correct. There is no `$courses[0]` fallback anywhere in the migrator. The name matcher is therefore implemented as a deterministic validation/repair layer, not a fix for live misbindings.
- **Naming edge case:** level 5 / GF product 24 is `Laser Tatoo Removal` (source typo) while course 1866 is `Laser Tattoo Removal`. Exact normalized match fails; the token tier must accept it. All other GF product labels equal course titles exactly (full "Continuing Education" titles, no price suffixes).
- **All 10 levels have `expiration_number = 0`, `expiration_period = ''`** (lifetime). 90 Day must be applied to levels and discount-code level overrides.
- **12 coupon feeds** (11 active, 1 archived `LHR66` with no end date). Feed meta is a **JSON string**, not PHP-serialized. All `usageLimit` empty (unlimited); `usageCount` present (e.g. FreeExam2020 96, 45offexamsonly 134, 10thanks 160). Codes are mixed-case in feeds (`10thanks`, `45offexamsonly`).
- **1,634 active `memberships_users` rows**, all `startdate = 2026-11-30 14:54–14:57` (the backfill run time, not purchase dates) and `enddate = 0000-00-00` — historical expiration repair must rewrite these from original purchase timestamps.
- **0 orders, 0 discount codes, 0 code-level rows, 0 code uses.** `pmpro_membership_ordermeta` table present.
- Site timezone `America/Chicago` (UTC−6); GF `date_created`/`payment_date` are UTC. PMPro `startdate`/`enddate`/order timestamps use site-local time, so GMT→local conversion is required.

### Audit B — purchase history inventory (Form 2, 1,762 paid entries)

| Metric | Value |
|---|---|
| Paid entries | 1,762 (all have `payment_date`) |
| Entries with coupon (field 33) | 304 |
| Purchases within last 90 days (→ active) | 62 |
| Purchases older than 90 days (→ expired) | 1,700 |
| Multi-course entries | 79 |
| Unresolved / guest users | 0 |
| Refunded entries | 0 |
| Distinct users | 1,397 |
| Repeat user+course pairs | 211 |

- Entry coupon codes are **uppercased** (`10THANKS`) vs mixed-case feed codes → case-insensitive resolution required.
- **5 historical codes have no feed** (deleted coupons): `45OFFEXAMS` (88 uses), `45OFFEXAM` (21), `AW2024` (4), `AW2025` (1), `50OFF` (3). Placeholder expired discount codes must be synthesized so order linkages never break.
- Coupon application is stored in entry meta `gravityformscoupons_used_coupon_codes` (serialized array) and as a **negative-price line item** in `gform_product_info__` (key `33|{CODE}`, e.g. price −15.90). Per-product name/price/quantity live in the same meta and in `{field}.1/.2/.3` sub-inputs — the authoritative source for order subtotals and discount allocation.
- `payment_gateway` entry meta = `gravityformsstripe`; `transaction_id` = `pi_…`; `payment_method` sometimes empty, sometimes `pm_…`.
- Sample students for verification: recent no-coupon entry 6501 (user 663, 2026-11-25, $159, course 546→1864); recent coupon entry 6475 (user 689, 2026-11-16, $143.10 = $159 − 10%, 10THANKS); old entry 5903 (user 458, 2026-07-27, $159 → expired).

### Decisions recorded

- Legacy-ID selector mapping stays the authoritative import binding; the 3-tier name matcher (override map → normalized exact → unique token match) validates every binding, drives the repair pass, and fails loudly on UNMATCHED/AMBIGUOUS — never a silent first-course fallback.
- Course-bound levels and every discount-code level override get `expiration_number = 90`, `expiration_period = 'Day'`.
- Historical memberships: `startdate` = original purchase (site-local), `enddate` = +90 days; expired purchases inserted/updated as `status = 'expired'` (no active grant); repeat purchases resolved chronologically — only the latest purchase can be active.
- Existing 1,634 backfilled rows are reconciled in place (update startdate/enddate/status; older repeats become extra expired rows), never deleted.
- Orders keyed idempotently by ordermeta `_slms_migrated_gf_entry_id` (+ item index); coupon uses deduped by `(order_id, code_id)`; emails suppressed via `pmpro_email_filter` during import.

### Audits C–G — live PMPro schema & source verification (read-only)

- `wp_pmpro_discount_codes_levels` **has `expiration_number` / `expiration_period` columns** — the 90 Day safeguard is writable. `wp_pmpro_discount_codes` also carries newer `discount_type` / `discount_value` / `apply_to_initial` / `apply_to_recurring` columns (per-level pricing rows remain the mechanism used here).
- `wp_pmpro_discount_codes_uses`: `id, code_id, user_id, order_id, timestamp`. `wp_pmpro_membership_ordermeta`: `meta_id, pmpro_membership_order_id, meta_key, meta_value`; `add/get/update_pmpro_membership_order_meta()` all exist.
- `wp_pmpro_membership_orders` columns verified (code, user_id, membership_id, subtotal, tax, total, payment_type, status, gateway, gateway_environment, payment_transaction_id, subscription_transaction_id, timestamp, notes, checkout_id, billing_*).
- `wp_pmpro_memberships_users`: `id, user_id, membership_id, code_id, initial_payment, billing_amount, cycle_number, cycle_period, billing_limit, trial_amount, trial_limit, status, startdate, enddate, modified`.
- `MemberOrder` lives at `classes/class.memberorder.php`. `saveOrder()` preserves a pre-set `timestamp`/`datetime` (only defaults to now when both are empty); the importer will still pin the `timestamp` column explicitly after save.
- `pmpro_changeMembershipLevel()` accepts a custom level array (`membership_id`, `startdate`, `enddate`, …) and inserts those exact dates; multi-select groups keep other levels. Re-assigning an already-held level cancels the old row (`changed`) and inserts a new one.
- **`pmpro_getMembershipLevelsForUser()` filters only `mu.status = 'active'` — it does NOT check `enddate`.** PMPro relies on its daily cron to flip status. Therefore `SLMS_Access` / `SLMS_PMPro` must add their own enddate guard (WS5), and the reconciler must write `status = 'expired'` explicitly for past purchases. Returned `startdate`/`enddate` are UNIX timestamps derived from the stored site-local wall clock, so expiration comparisons use `strtotime( current_time( 'mysql' ) )` to stay in the same frame.

## Phase 10 implementation — importer & PMPro update (2026-11-30)

Implemented locally, validated, deployed, and **executed on staging — all four write steps complete and verified** (see the sign-off below).

### Migrator (`simple-lms-migrator`)

- New `includes/class-course-matcher.php` (`Course_Matcher`): 3-tier deterministic matcher — explicit override map (slugs/IDs, bundles) → exact normalized title/slug → unique fuzzy-token match (credit-hour numbers must agree; one-edit typo tolerance absorbs `Tatoo` vs `Tattoo`; ties report AMBIGUOUS). Normalization decodes entities, strips price suffixes, and collapses `10-hour/10 hr/10 hrs/10 hours` → `10 hour`. **No first-course fallback exists anywhere.**
- `PMPro_Levels`:
  - `analyze()` cross-checks every row against the matcher (`name_match`, `match_review` table); the verified legacy-ID binding stays authoritative, disagreements surface as warnings. Coupon review table (`coupon_review`) shows rule, dates, uses, and the 90 Day override.
  - Course-bound rows now carry `expiration_number = 90`, `expiration_period = 'Day'` (fingerprint includes them → new plan hash).
  - Coupons: codes uppercased; case-insensitive idempotency (`UPPER(code)`); `starts` falls back to earliest historical use; archived feeds without an end date get `expires = '2000-01-01'`; **every `discount_codes_levels` row writes 90 Day**; historical codes with no feed (e.g. `45OFFEXAMS`) are synthesized as expired placeholders so order linkages never break.
  - New `repair_level_courses()` (`REPAIR_PMPRO_LEVELS`): re-evaluates `_slms_course_ids` on every `_slms_migrated_gf_source` level via the matcher, overwrites wrong bindings, enforces 90 Day, re-syncs the reverse lookup; halts on UNMATCHED/AMBIGUOUS unless overridden or acknowledged (acknowledged rows keep their verified binding). Idempotent.
- New `includes/class-pmpro-orders.php` (`PMPro_Orders`):
  - `analyze()` — per-entry order plan: user resolution (`created_by` → email field 7), product matching through the shared `matches_entry` seam, subtotals from `{field}.2`, proportional payment allocation across multi-course entries (last item absorbs rounding), coupon from field 33, GMT→site-local purchase dates, `enddate = +90 days`, chronological repeat resolution (only the latest purchase can be active), idempotency via ordermeta `_slms_migrated_gf_entry_id` + `_slms_migrated_gf_item_index`; emits `orders_hash` + review table.
  - `import_orders()` (`IMPORT_PMPRO_ORDERS`) — batched MemberOrder creation with historical timestamps pinned after `saveOrder()`, ordermeta audit (`_slms_migrated_gf_coupon_code`, `_slms_migrated_gf_discount_amount`), deduped `discount_codes_uses` with historical timestamps, `pmpro_email_filter` suppressed during the run.
  - `reconcile_memberships()` (`RECONCILE_PMPRO_MEMBERSHIPS`) — idempotent diff per user+level: matches existing rows by startdate, repurposes leftovers (the 1,634 run-time-dated backfill rows), inserts missing historical rows, grants active latest purchases through `pmpro_changeMembershipLevel()` with explicit startdate/enddate (multi-select group intact), expires older repeats; **never deletes rows**; flushes PMPro's per-user level cache.
- REST: 4 new routes `/pmpro/repair`, `/pmpro/orders-analyze`, `/pmpro/orders-import`, `/pmpro/reconcile` (17 total). Admin UI gains the repair panel and the purchase-history panel (analyze → import orders → reconcile) with confirmation gates.

### Core (`simple-lms`)

- `SLMS_PMPro::level_is_expired()` + guards in `user_level_ids()` and `SLMS_Access::pmpro_course_ids()`: levels whose `enddate` has passed are excluded even while PMPro still reports `status = 'active'` (PMPro core does not check enddate; its cron does). Comparisons stay in the site-local frame via `strtotime( current_time( 'mysql' ) )`. Zero/empty enddates never expire. Certificates and order history remain visible regardless of access.
- `SLMS_PMPro::order_history()` + `SLMS_Shortcodes` Purchase History tab: in PMPro mode the account renders the order ledger (date, order code, course titles, coupon, paid total, purchase+90-day expiration, Active/Expired/Refunded badge), falling back to course cards when no orders exist. New `simple-lms-orders-table` / `simple-lms-badge` styles in `account.css`.
- README documents the PMPro integration, 90-day policy, and migrator batches.

### Validation

- Core `php tests/run.php`: **308 assertions** (288 prior + 20 new) covering the enddate guard (numeric/string/zero), expired-level access denial, order history scoping/sorting/coupon/expiration math, and the account ledger rendering.
- Migrator `php tests/run.php`: **489 assertions** (365 prior + 124 new) covering matcher tiers (exact/hour-variants/price-suffix/typo/hour-conflict/ambiguous/override/no-fallback), repair overwrite + idempotency + blocking + override unblock, archived/synthesized coupons, 90 Day on every code-level override, order allocation/rounding/coupon linkage/historical timestamps/idempotency, reconciliation repurpose/insert/expire/idempotency, and pending-user batch convergence (limit-1 pass leaves exactly the other users pending; re-run reports zero pending).
- `npm run build` clean in both repos; `php -l` clean for all changed files.

### Pending approval gates (staging writes)

1. ~~Deploy updated core + migrator ZIPs~~ — **done**: core `slms-phase10-core.zip` (423 files, sha256 `ee83363c…3e8c`), migrator `slms-phase10-migrator.zip` (23 files, sha256 `c6f72755…91f8`), hash-verified extraction, `settings_identical: true`, no human gate. Runtime after the 65s OPcache window: new core methods + migrator classes + all 4 new REST routes live.
2. ~~Read-only dry runs~~ — **done and reviewed** (see below).
3. ~~`REPAIR_PMPRO_LEVELS`~~ — **done**: 0 binding changes, 10 expiration updates to 90 Day.
4. ~~`MIGRATE_PMPRO_LEVELS` with `import_coupons`~~ — **done**: 17 codes, 170 code-level rows all 90 Day; `10THANKS` spot check $143.10.
5. ~~`IMPORT_PMPRO_ORDERS`~~ — **done**: 1,853 orders + 345 coupon uses in 38 verified 50-row batches, 0 failures, 0 emails.
6. ~~`RECONCILE_PMPRO_MEMBERSHIPS`~~ — **done**: all 1,397 users reconciled (see defect note below); final state 71 active / 1,782 expired.
7. ~~Verification~~ — **done**: 3 sample students verified, idempotency re-runs are no-ops, zero emails throughout, sign-off recorded below. `access_method` stays **native** — cutover remains a separate gate.

### Staging dry-run results (read-only, reviewed)

- **Defect found & fixed before any write:** `GFAPI::get_feeds()` silently omits archived feeds, so the first analyzer pass missed the archived `LHR66` coupon (16 vs 17). Coupon feeds are now read from the raw `gf_addon_feed` table (JSON meta decoded), including archived rows. Migrator redeployed as `slms-phase10-migrator2.zip` (23 files, sha256 `fe9579c2…3b50`), hash-verified, settings byte-identical. Suites unchanged: core 308 / migrator 483.
- **Pricing plan** `plan_hash fa4b29ec…0ee1`: 12 rows, 11 course-bound, 0 blocking issues. Name-match review: all 11 course-bound rows MATCHED (9 exact, `Laser Tatoo Removal` and the exam retake via token tier); `Join AALP` correctly UNMATCHED (course-less). All course-bound rows propose 90 Day.
- **Coupon review:** 17 codes — 11 active feeds, archived `LHR66` (`expires 2000-01-01`), 5 synthesized historical placeholders (`45OFFEXAMS` 88 uses, `45OFFEXAM` 21, `AW2024` 4, `AW2025` 1, `50OFF` 3; all `expires 2000-01-01`, starts = earliest historical use). Every code-level override proposes 90 Day.
- **Purchase-history plan** `orders_hash fda7d351…3be3`: 1,762 paid entries → **1,853 order items** (91 multi-course splits), 345 coupon items, **71 active / 1,782 expired**, 210 repeat user+level pairs, 1,634 membership groups, **0 unresolved users**, 1 unmatched entry (6411, the deliberately-unimported retake level — expected).
- Spot checks: entry 6501 (user 663) $159 no coupon, purchased 2026-11-25 13:55:30 local, expires 2027-02-23, active; entry 6475 (user 689) $143.10 with `10THANKS`, active; entry 6484 (user 670) split into levels 2+8 with proportional allocation. GMT→America/Chicago conversion verified (19:55:30 UTC → 13:55:30 local).

### Phase 10 staging execution — SIGN-OFF (2026-11-30, all gates approved by user)

All four write steps executed against the reviewed hashes (`plan_hash fa4b29ec…0ee1`, `orders_hash fda7d351…3be3`), each verified before the next. **Zero emails sent or held across every batch** (Novamira journal + `pmpro_email_filter` suppression).

| Step | Result |
|---|---|
| 1. `REPAIR_PMPRO_LEVELS` | 0 binding changes (already correct), **10 levels → 90 Day** |
| 2. Coupon import | **17 codes** (11 active feeds + archived `LHR66` + 5 synthesized), **170 code-level rows all 90 Day** |
| 3. `IMPORT_PMPRO_ORDERS` | **1,853 orders + 345 coupon uses**, 38 batches, 0 failures |
| 4. `RECONCILE_PMPRO_MEMBERSHIPS` | **1,397 users reconciled**: 1,634 backfill rows repurposed to purchase dates + 219 historical rows inserted = **1,853 rows: 71 active / 1,782 expired** |

**Defect found & fixed mid-run (reconcile batching):** the first reconcile loop sliced the first 50 user IDs on every call with no pending filter, so after batch 1 (50 users, 32 inserts, 67 updates) the remaining 34 iterations were no-ops on the same users (`users_remaining` stuck at 1,347). Fix: `PMPro_Orders::group_needs_changes()` dry-diff mirrors `reconcile_group()` without writing, and only users whose rows still differ enter the batch pool. Regression tests added (migrator suite 483 → **489 assertions**). Redeployed as `slms-phase10-migrator3.zip` (23 files, sha256 `dd5b36be…4be7`; `class-pmpro-orders.php` sha256 `94480013…7177` verified identical on server), settings byte-identical, 65s OPcache wait. The fixed loop then converged in **27 batches** (1,347 users, 187 inserts, 1,567 updates, 0 errors, 0 emails), ending `users_remaining: 0`.

**Read-only verification (all expectations met):**

- Totals: orders **1,853**, coupon uses **345**, membership rows **1,853** = **71 active + 1,782 expired** — exactly the dry-run prediction.
- **0 active rows with zero/backfill-run-time dates** (`startdate >= 2026-11-30 14:00` check).
- Student **663** (recent, no coupon): orders `SLMSGF6501` $159 (2026-11-25) + `SLMSGF2588` $159 (2024-10-20); rows expired 2024-10-20→2025-01-18 and **active 2026-11-25→2027-02-23**; `user_level_ids [2]` → course `[1864]`; 2 order-history rows.
- Student **689** (recent, coupon): `SLMSGF6475` **$143.10** with `10THANKS` use linked; active 2026-11-16→2027-02-14; older purchase expired.
- Student **458** (old): both purchases expired (latest 2026-07-27→2026-10-25); `active_levels []`, `pmpro_courses []` — **expired access locks correctly while both orders stay visible in history**.
- Hashes stable after all writes (`plan_hash_stable: true`, `orders_hash_stable: true`), `orders_to_create: 0`, `orders_existing: 1,853`.
- `access_method` remains **native** — no cutover performed.

**Idempotency no-op re-runs (post-completion):** `IMPORT_PMPRO_ORDERS` → `orders_created 0`, `coupon_uses_created 0`, `pending_total 0`; `RECONCILE_PMPRO_MEMBERSHIPS` → `users_total 0`, `users_processed 0`, rows 0/0/0. Both succeeded with 0 emails.

Phase 10 staging scope is **complete**. Still pending from earlier gates: Stripe API keys + end-to-end checkout test, the retake/AALP level decisions (entry 6411 remains the single unmatched item), and the separately-approved `access_method` cutover.

## Exact next task

Cleanup and `SLMS` prefixing are complete locally and on staging (218 local assertions; staging runtime/E2E smoke passed; settings untouched in legacy mode). Local changes are uncommitted — commit when ready. Remaining before any cutover: the approved learner-account browser playback test (`endedMedia` → `POST /complete`), a real-browser wp-admin/Settings/Builder session check, shortcode smoke tests on real staging layouts, the Gravity Forms field `18` legacy-URL reconciliation decision, and a per-course cutover schedule.

## Phase 10A discovery — certificate base layout & state overrides (2026-12-01, read-only via Novamira)

Four read-only `execute-php` audits plus two `read-file` reads against `staging.laseraesthetics.org` (no writes; scratch payloads under ignored `.novamira-p10a-*` files).

### Gravity Form 5 "Certificate" (1,997 active entries)

| Field | Label | Type | Notes |
|---|---|---|---|
| 19 | Select Student | select | default `{user:ID}` |
| 20 | User Role | text | |
| 1 | Name | name | inputs `1.3` first / `1.6` last |
| 17 | Email | email | |
| 5 | Technician License Number | text | free text (e.g. `ZP12…`); not rendered on any PDF config |
| 6 | State | **plain text** | NOT a dropdown/address sub-field. Mostly 2-letter codes; dirty values exist (`texas` ×48, `Alabama`, city names, `Western Province`, `West Bengal`) |
| 18 | Course | select | 10 choices, all legacy `https://laseraesthetics.org/course/…` URLs; default `{referer}` |
| 21 | Completion Date | date | default `{date_mdy}` |

Field-6 value distribution: TX 1,759 · GA 60 · MN 52 · `texas` 48 · NC 15 · WI 9 · CO 8 · FL 7 · OK 7 · long tail of ~25 more codes/values. 1,441 distinct logged-in users have a non-empty field-6 value.

### Gravity PDF: one shared template, 11 conditional configs

- Only template file in `uploads/PDF_EXTENDED_TEMPLATES/`: **`aalp-certificate.php`** (+ `config/aalp-certificate.php`). There is **no `aala-certificate.php` file** — the local default slug `aala-certificate` (settings `pdf_template_id` 324) matches nothing live. `324`/`334` are stale numeric identifiers; live GPDF config IDs are hex strings (`63589084394c6`, `64d2e4a77792d`, …). `gform_get_meta(5,'gfpdf_form_settings')` is empty; configs resolve through `GPDFAPI::get_form_pdfs(5)`.
- All 11 active configs share: template `aalp-certificate`, **Letter / landscape**, font `lorammibbi` (Lora, TTFs present in `PDF_EXTENDED_TEMPLATES/fonts/`), 12pt, black text, background `https://laseraesthetics.org/wp-content/uploads/2023/09/AALP-Certificate-Background_v2.svg`, footer table = AALP logo (`2023/05/AALP-Logo-Certificate.png`) left + Michelle Eades signature (`2023/05/Michelle-Eades-Signature.png`) right with "Michelle Eades, President / Association of Aesthetic Laser Professionals". Assets live on the **production** host, not staging.
- Template layout (CSS in the template file): `@page 8.5in×11in, margin 120px`; business name h1 italic 20pt → board info h2 20pt → awardee h3 bold 32pt uppercase → course info h4 italic 18pt (wp_kses_post) → "Completion Date: …" absolutely positioned bottom-right. Config-driven strings: `certificate_business_name`, `certificate_board_info`, `certificate_awardee_name`, `certificate_course_info` (merge tags processed per entry).
- Base verbiage (all configs): business name "Association of Aesthetic Laser Professionals"; board info "By the authority of the AALP Board of Directors Hereby states that"; awardee `{Name (First):1.3} {Name (Last):1.6}`.

### State override matrix (verified — overrides are TX and NC, NOT GA)

The brief's assumption was inverted: **Georgia and Minnesota receive the Base Certificate**; Texas and North Carolina get state-specific `certificate_course_info` replacements. No state uses a separate template file — all overrides are conditional text inside configs on the shared template, selected by field 18 (course URL) + field 6 (state) rules.

| Course (legacy URL slug) | Base (all other states incl. GA/MN) | TX override | NC override |
|---|---|---|---|
| `10-hours-laser-practitioner-continuing-education/sterilization-and-sanitation-with-laser-hair-removal` | "Has completed ten (10) hours of continuing education for laser hair reduction that meet or exceed national standards." | "…as required by 16 Texas Administrative Code 118.35 Laser Hair Removal Program Administrative Rules" | "…as required by North Carolina General Statues § 88A-13 Electrolosis practice act Laser Hair Removal Program Administrative Rules" |
| `8-hours-laser-hair-removal-continuing-education/the-positives-and-negatives-of-laser-hair-removal` | "Has completed eight (8) hours … national standards." | "…16 Texas Administrative Code 118.35 …" | — (NC gets Base) |
| `5-hours-laser-practitioner-continuing-education/malpractice-versus-gross-negligence-in-laser-hair-removal` | "Has completed five (5) hours … national standards." | "…16 Texas Administrative Code 118.35 …" | "…North Carolina General Statues § 88A-13 …" |
| 5 single courses (business-mishaps, hipaa-and-privacy, laser-tattoo-removal, intense-pulse-light, laser-hair-removal-retraining) | "Has completed a {Course:18} Class." | — | — |
| `laser-safety-officer-training` | LSO paragraph, awardee suffix " - LSO", 1-year validity | — | — |
| `professional-certification-exam-3-year` | CLHRP paragraph, awardee suffix " - CLHRP", 3-year validity | — | — |

All course-info variants end with "Presented on {Completion Date:21:F jS, Y}". Exact verbatim strings (including the source's "Statues"/"Electrolosis" typos) are preserved in the discovery result files and seeded into the starter preset.

### Student state source post-Gravity Forms

- **`pmpro_bstate` user meta: 0 populated rows.** `pmpro_membership_orders.billing_state`: 0 non-empty rows. PMPro is NOT a usable state source on this site.
- Form 2 "Registration" has an address field 6 with sub-input `6.4` State/Province (and business address `39.4`).
- Conclusion: the native verification step needs a **pre-filled State confirmation dropdown saved to user meta** (`_slms_student_state`), with optional gated backfill from Form 5 field 6 / Form 2 `6.4`. Dirty legacy values require the renderer's normalization map (full names + case-insensitive codes).
- Staging `slms_certificate` inventory: only post **1902** "SimpleLMS Pilot Certificate" (orientation meta only; no raw-HTML body stored).

### Phase 10A approval gates (staging writes)

All four gates **approved by the user and executed** on 2026-12-01 — see the sign-off section below.

1. Deploy updated core ZIP (builder + renderer + REST) — done (4 hash-verified deploys).
2. Import certificate assets (background SVG, AALP logo, Eades signature, Lora fonts) into the staging media library — done (assets already existed as attachments 1387/849/850; reused; Lora TTFs bundled into `assets/fonts/`).
3. Create the Laser Aesthetics certificate template(s) via the builder REST API on staging — done (templates 1916–1921, bound to the pilot courses).
4. E2E test-learner issuance runs (fixtures only, settings restored byte-identically afterwards) — done (users 1527/1528; settings sha `fe0f0eab…` unchanged).

## Phase 10A implementation — Visual Certificate Builder (2026-12-01, local only)

### Core (`simple-lms`)

- **New `includes/class-slms-certificate-renderer.php` (`SLMS_Certificate_Renderer`)**: `_slms_cert_design` schema (page + ordered blocks) with `sanitize_design()`; 50-state + DC/territory normalization (`"Georgia"`/`"ga"` → `GA`, unknown values → Base); `build_context()` resolves all ten merge tags from user data, `_slms_student_state` (fallback `pmpro_bstate`), `_slms_credit_hours`, and the verification code; Dompdf-safe CSS 2.1 compiler (`@page` pt dimensions, table signatures, local filesystem asset paths for PDF, URLs for HTML preview) returning `html` + `matched_state` + `matched_overrides`; `wp_kses` allowlist (b/strong/i/em/br) plus `**bold**`/`*italic*` markers — zero trusted raw HTML; empty `state_text` emits no markup; per-block `states` filters; custom `assets/fonts/*.ttf` registration; starter presets seeded from the verified AALP layouts (10/8/5-hour with TX/NC overrides, single-course base).
- **`SLMS_Certificates`**: `issue()` now freezes `student_state`, `student_state_name`, `course_credit_hours`, `schema_version`, `design`, `design_context`, compiled `html`, and `matched_overrides` into `_slms_certificates`; `render_html()` prefers the frozen snapshot, then template design, then the legacy raw-HTML layout (dual-read preserved); `render_pdf()` recompiles the frozen design/context with local asset paths, registers custom fonts, and keeps caches strictly in `uploads/simple-lms/dompdf-cache/`; new `render_preview_pdf()` adds the PREVIEW watermark.
- **`SLMS_Post_Types`**: raw HTML textarea and its save handler removed; the certificate meta box is now a builder link + block/override summary; `_slms_cert_design` (object, custom sanitize, not exposed via core REST meta), `_slms_cert_schema_version`, and course `_slms_credit_hours` registered; legacy design meta stays registered for historical reads.
- **REST (`manage_options`)**: `GET /certificates`, `GET /certificates/{id}` (design + merge tags + states + fonts + courses + presets; `id=0` = new draft), `POST /certificates/{id}` (create/update, bindings sync, site-default toggle), `POST /certificates/{id}/preview` (`?format=html|pdf`, unsaved draft + simulated context, base64 PDF). Learner endpoint `POST /me/state` normalizes and persists `_slms_student_state`.
- **Learner state confirmation**: quiz `learner_payload` ships `student_state` + `states`; `src/frontend/quiz.js` renders a pre-filled state dropdown, requires a selection, and persists changes via `/me/state` before grading so issuance freezes the correct variant.
- **Admin UI**: `src/admin/CertificateBuilder.jsx` (Shadow DOM Tailwind bundle) — top bar (template selector/+New, title, preset picker, Bind to Courses, Site Default, Save), left pane tabs (Page & Style / Blocks & State Overrides with merge-tag chips, B/I toolbar, state multi-selects, 1–3 signature columns, WP Media pickers), right pane Preview As bar (course/state/student), active-variant pill, debounced live HTML iframe, Render Exact PDF (blob iframe + download). Mounted at SimpleLMS → Certificates (new submenu) and linked from `slms_certificate` edits via `?template={id}`; `wp_enqueue_media()` on the admin screens.
- **README** documents the renderer, builder, endpoints, and the corrected TX/NC override matrix.

### Local validation

- `php tests/run.php`: **380 assertions passing** (was 288). New coverage: state normalization; design sanitization (unknown blocks dropped, script stripped, colors/margins clamped); MN ≡ GA Base output while TX/NC render their compliance lines; verbatim "ten (10) hours" wording + uppercase AALP recipient; empty `base_text` omission; per-block state filters; merge-tag escaping; frozen-snapshot immutability (post-issuance override edits change nothing for the issued record, new issuances pick them up); builder CRUD + bindings + site default; preview authorization (non-admin false) and real `%PDF-` output for MN and TX previews; single-page TX/MN PDFs with embedded Lora; SVG background rendered as `<img>` (never `background-image`); Dompdf cache directory location.
- `npm run build`: clean Vite build (admin bundle 67.4 kB, quiz frontend 5.6 kB); `php -l` clean on all changed files.

## Phase 10A staging execution — SIGN-OFF (2026-12-01, all gates approved by user)

### Gate 1 — deploy & runtime

- Four sha256-verified ZIP deploys (final `85a02d25…`, 364 files) extracted over `wp-content/plugins/simple-lms/`, each followed by a 65s OPcache wait; `simple_lms_settings` byte-identical after every deploy.
- Runtime verified: renderer + preview method present, 5 presets, Lora in available fonts, all builder/preview/state routes registered, scoped Dompdf resolves exclusively under `plugins/simple-lms/lib/vendor/` (ReflectionClass path check), font caches land in `uploads/simple-lms/dompdf-cache/fonts/` (plugin font dir untouched).
- Dompdf lessons baked into the renderer: SVG must be an absolutely-positioned `<img>` (`background-image` is silently skipped); `registerFont()` artifacts require the font dir inside `Options::chroot`; page geometry tuned (margins 60/72pt, state text 16pt) so every template × state fits **one page**.

### Gates 2–3 — assets & templates

- Background SVG (attachment 1387), AALP logo (849), Eades signature (850) already in the staging media library — reused, no duplicates. Lora TTFs copied from `PDF_EXTENDED_TEMPLATES/fonts/` into the plugin's `assets/fonts/`.
- Six templates created via the builder API: **1916** AALP 10 Hour → course 1863, **1917** 8 Hour → 1864, **1918** 5 Hour → 1872, **1919** Single → 1866/1867/1868/1870/1871, **1920** LSO → 1869, **1921** CLHRP → 1865; credit hours 10/8/5 frozen on the courses.
- State switcher verified per template: MN/GA → Base (identical output), TX/NC → override, all single-page PDFs with Lora + background + logo + signature.

### Gate 4 — two-learner E2E

- Test learners **1527** (`slms-p10a-mn`, MN) and **1528** (`slms-p10a-tx`, TX) enrolled in pilot course 1899, completed the lesson, passed quiz 1901 at 100% with the state-confirmation dropdown.
- MN record: Base variant, `matched_overrides []`, code `fc515d1b-fa7c-43ab-a50b-7f587d5f518b`. TX record: `["Texas (TX)"]`, code `d9b454cf-018a-4a1c-a060-11b454d7ee72`. Both PDFs single-page.
- **Authenticated downloads verified over real HTTP loopback**: owner MN 200 (`%PDF-`, 555,647 bytes, 1 page), owner TX 200 (556,291 bytes, 1 page), non-owner (MN learner requesting the TX code) **403 `simple_lms_certificate_forbidden`**.
- Public verification shortcode: both codes valid with names shown, no email leakage, invalid code rejected.
- Settings restored byte-identically (sha `fe0f0eab…`), course 1899 binding restored to pilot template 1902, providers back to `gravity_pdf` defaults.

### Loopback auth investigation (resolved)

Early download probes returned 403 `rest_cookie_invalid_nonce`. Temporary mu-plugin probes (written, queried, deleted in the same execution) proved: cookies arrive intact; bootstrap resolves the user; core `rest_cookie_check_errors` then **demotes nonce-less REST requests to user 0** (CSRF protection), and a nonce is only valid when created with the `LOGGED_IN_COOKIE` present in `$_COOKIE` (session-token binding). With all three cookie schemes set before `wp_create_nonce('wp_rest')` and the nonce sent as `X-WP-Nonce`, downloads succeed. Unrelated hardening observed: SPFW disables `wp/v2/users` (hence `users/me` 404) — no impact on `simple-lms/v1`.

### Gravity PDF side-by-side comparison

Samples: native issued PDFs (above) vs `GPDFAPI::create_pdf()` for existing entries **4059** (MN, config `64d2e4a77792d` "10 Hour Regular") and **6414** (TX, config `6703e04bad763` "10 Hour Texas"); text extracted locally with pypdf. Comparison artifacts kept in `build/slms-p10a-*.pdf` (dev-only, excluded from packages); staging copies removed.

| Element | Gravity PDF (live) | Native builder | Match |
|---|---|---|---|
| Business / board lines | "Association of Aesthetic Laser Professionals" / "By the authority of the AALP Board of Directors Hereby states that" | identical | ✅ |
| Base course line | "Has completed ten (10) hours … meet or exceed national standards." | identical (verbatim fix applied to presets + all six templates) | ✅ |
| TX override | "…as required by 16 Texas Administrative Code 118.35 Laser Hair Removal Program Administrative Rules" | identical | ✅ |
| Recipient name | bold 32pt UPPERCASE | bold 32pt UPPERCASE (uppercase flag added) | ✅ |
| Font / paper / background | Lora, Letter landscape, AALP SVG + logo + Eades signature | same assets, Lora embedded | ✅ |
| Pages | 1 | 1 | ✅ |
| Date line | "Presented on July 7th, 2025" + separate "Completion Date: 07/07/2025" | "Presented on December 1, 2026" (no ordinal suffix, no duplicate date line) | cosmetic difference, accepted |
| Heading style | h1/h4 italic | bold heading blocks | cosmetic difference, accepted |
| Footer | none | Certificate ID + public verify URL (native added value) | intentional addition |

The two issued E2E fixtures keep their **frozen pre-fix snapshots** ("ten hours", mixed-case name) — immutability working as designed; previews and all new issuances use the corrected verbatim design.

### Final state

- Local: 380 assertions passing, clean build; all Phase 10A changes uncommitted.
- Staging: final core deployed; six AALP templates live with verbatim wording; test learners/certificates remain as fixtures; settings, pilot binding, and providers byte-identical to pre-Phase 10A; temporary probes and comparison files removed.

## Phase 9 discovery — PMPro & GF registration (2026-11-30, read-only via Novamira)

Three read-only `execute-php` audits against `staging.laseraesthetics.org` (no writes; scratch payloads under ignored `.novamira-phase9-*` files).

### PMPro install state

- **PMPro 3.9.3 is installed and ACTIVE** (supersedes the earlier "PMPro not active" observation). `pmpro-update-manager` also active. All PMPro 3.x APIs present (`pmpro_getAllLevels`, `pmpro_getMembershipLevelsForUser`, `get/update_pmpro_membership_level_meta`, `pmpro_changeMembershipLevel`, `pmpro_url`).
- All PMPro tables exist (`pmpro_membership_levels`, `pmpro_groups`, `pmpro_membership_levels_groups`, `pmpro_membership_levelmeta`, `pmpro_discount_codes`, `pmpro_discount_codes_levels`, `pmpro_membership_orders`, `pmpro_subscriptions`).
- **0 levels, 0 groups, 0 level-group rows, 0 `_slms_course_ids` levelmeta rows.** Fresh install.
- Gateway option is **empty/unset**; `gateway_environment = sandbox`; currency USD. Stripe is bundled in PMPro 3.x core (no separate Stripe plugin; `gravityformsstripe` belongs to GF).
- **No PMPro core pages configured**: every `pmpro_getOption('{slug}_page_id')` is empty and `pmpro_url('checkout'|'levels')` returns `''`. Pages must be generated and gateway configured before any checkout test (write actions — gated).

### Gravity Forms registration form

- **Form `2` "Registration"** is the checkout form: 2,106 entries, **1,762 Paid**. Form `1` Contact, `5` Certificate, `6` User Profile, `8` Professional Certification Exam have no pricing fields.
- **Field `20` "Select Your Courses" is a CHECKBOX** (multi-course checkout in one submission). Choice values are legacy Pods course IDs. Field `29` "Pro Exam Status" (text, Pass/Fail) gates exam retake pricing. Field `31` "Join AALP" checkbox (input `31.1`) gates the association product.
- All products are `singleproduct` with fixed `basePrice`; **no option/quantity/shipping fields, no calculated prices, no recurring feeds**. Stripe feed `1` ("AALP"): `transactionType = product`, `paymentAmount = form_total`, `api_mode = test` — **one-time payments only; no GF Stripe subscriptions to bridge**. Paid samples show `pi_…` payment intents.
- User Registration feeds: `5` "New Student" (create, role subscriber, autoLogin) and `10` "Update Student" (update). Webhook feeds `15`/`16` post to a **production** FluentCRM endpoint — must not be touched.
- Coupons live in **11 `gravityformscoupons` feeds** (no `gf_coupons` table). Samples: `FreeExam2020` (100%, ends 2026-12-31, 96 uses), `45offexamsonly` ($45 flat, 134 uses), `HalfOffClass` (50%, 3 uses). Coupon field `33`, total field `10`.

### Pricing → course mapping (verified via `_legacy_post_id`)

| GF field | Product | Price | CL (field 20 = legacy ID) | Native course |
|---|---|---|---|---|
| 21 | 10 Hours Laser Practitioner CE | $185.00 | 71 | 1863 |
| 22 | 8 Hours Laser Hair Removal CE | $159.00 | 546 | 1864 |
| 44 | 5 Hours Laser Practitioner CE | $120.00 | 1660 | 1872 |
| 23 | Professional Certification Exam (3-Year) | $195.00 | 630 AND 29 ≠ Fail | 1865 |
| 30 | Professional Certification Exam Retake | $97.50 | 630 AND 29 = Fail | 1865 (anomaly: runtime-conditional price) |
| 24 | Laser Tattoo Removal | $50.00 | 680 | 1866 |
| 25 | Business Mishaps in the Med Spa | $50.00 | 688 | 1867 |
| 26 | HIPAA and Privacy in the Med Spa | $50.00 | 697 | 1868 |
| 27 | Laser Safety Officer Training | $150.00 | 708 | 1869 |
| 34 | Intense Pulse Light | $50.00 | 1189 | 1870 |
| 43 | Laser Hair Removal Training | $95.00 | 1592 | 1871 |
| 32 | Join AALP | $50.00 | field 31.1 checked | none (association membership) |

All 10 native courses (1863–1872) carry `_legacy_post_id`; pilot courses 1899/1903 have none. The 27 `postmeta` `_slms_course_ids` rows are **lesson→course reverse lookups**, not PMPro residue.

### Access state & backfill scope

- `access_method = native`; 21 users hold non-empty `_slms_enrolled_courses`.
- Batch 2 backfill scope: up to 1,762 paid entries → user resolution via `created_by`; no recurring subscriptions exist, so backfill is non-destructive level assignment only.

### Decisions recorded

- Level meta must be read/written via `get/update_pmpro_membership_level_meta` (PMPro levelmeta table). The current `SLMS_Access::pmpro_course_ids()` reads `get_post_meta( $level_id )` — **a bug to fix in Part A** (levels are not posts).
- Multi-select Level Group (e.g. "Courses", `allow_multiple_selections = 1`) is required because field 20 allows multi-course checkout.
- Exam retake ($97.50) is a separate level bound to course 1865, flagged for manual confirmation (conditional on exam status at registration time).
- "Join AALP" maps to a course-less membership level in a single-select group decision pending approval; default proposal: separate group "Memberships".
- Staging write gates still apply: PMPro page generation, gateway configuration, level import, backfill, and any `access_method` switch each require explicit approval.

## Phase 9 implementation — PMPro integration & pricing migrator (2026-11-30, local only)

Implemented locally and validated; **not deployed to staging**. No staging writes occurred beyond read-only audits.

### Core plugin (`simple-lms`)

- New `includes/class-slms-pmpro.php` (`SLMS_PMPro`), autoloaded and initialized from `simple_lms_init()`; every hook is gated on `function_exists('pmpro_getAllLevels')` so the class loads without PMPro.
  - Level edit UI on `pmpro_membership_level_after_other_settings` (searchable course checklist, nonce `slms_pmpro_save_level`); saves through `pmpro_save_membership_level` into `update_pmpro_membership_level_meta( $level_id, '_slms_course_ids', … )`.
  - Reverse lookup `_slms_pmpro_level_ids` on `slms_course` posts synchronized on level save/unbind and rebuilt on `pmpro_delete_membership_level`; registered as protected post meta.
  - PMPro Levels list table gains a SimpleLMS Courses column (`pmpro_membership_levels_table_extra_cols_*`).
  - `pmpro_after_all_membership_level_changes` diffs old vs. new level course unions and fires per-course `simple_lms_user_enrolled` / `simple_lms_user_unenrolled` with `source=pmpro` context; optional native mirroring via `pmpro_sync_native_enrollment` (default **false** — dynamic access recommended).
  - Checkout CTAs: single-tier courses link `pmpro_url('checkout', '?pmpro_level={id}')`; multi-tier courses link the Levels page. Confirmation filter appends "Start Your Course" buttons (toggle `pmpro_show_course_links_on_confirmation`, default true). Account Purchase History and PMPro account bullets surface billing links in PMPro mode.
- `SLMS_Access` fixes: PMPro bindings now read the **levelmeta table** via `SLMS_PMPro::level_course_ids()` (the old `get_post_meta( $level_id )` read was wrong — levels are not posts). Multi-level union confirmed through `pmpro_getMembershipLevelsForUser`. Manual comps unioned when `pmpro_allow_manual_enrollment_override` (default true). `enroll_user`/`unenroll_user` gained optional `$context` and `$fire_hooks` params; the bulk hook contract is unchanged for existing listeners.
- `SLMS_Post_Types`: read-only **Membership Access** side box on course edits (levels, price summary, PMPro edit links); the Assigned Product/Level column now resolves PMPro levels through the reverse lookup instead of the nonexistent `pmpro_membership_level` post type.
- Settings: four additive keys (`pmpro_sync_native_enrollment`, `pmpro_show_course_links_on_confirmation`, `pmpro_allow_manual_enrollment_override`, `pmpro_default_checkout_cta_label` = "Enroll Now"); existing keys untouched.
- REST: `GET /settings` status adds `pmpro_active`, `pmpro_version`, `pmpro_level_count`, `pmpro_multi_select_group_ready`; meta adds `pmpro_levels`. New admin-only `GET /pmpro/levels` returns levels, groups, pricing, and bindings.
- Admin UI: Integrations tab splits WooCommerce and a live **Paid Memberships Pro** card (version badge, linked-level count, multi-select readiness, single-selection-group warning banner, three toggles + CTA label field).

### Migrator (`simple-lms-migrator`)

- New `includes/class-pmpro-levels.php` (`SimpleLMS\Migrator\PMPro_Levels`) following the Read-Only Analysis → Dry Run → Confirmed Batches pattern:
  - **Batch 0** `analyze()` — GF product/option fields, choice prices, conditional-logic course mapping via `_legacy_post_id`, subscription-feed cycle mapping, coupon feeds; emits manifest rows with idempotency keys `{form_id}:{field_id}:{choice_hash}`, anomalies (`runtime_conditional_price`, `zero_price`, `calculated_price`, `unmapped_product`, `option_field_addon`, `no_course_binding`), Markdown review table, and `plan_hash`.
  - **Batch 1** `import_levels()` — confirmation `MIGRATE_PMPRO_LEVELS` + reviewed hash; ensures multi-select **Courses** group and single-select **Memberships** group; creates/updates levels via `PMPro_Membership_Level::save()`; idempotent by `_slms_migrated_gf_source` levelmeta; binds courses and calls `SLMS_PMPro::sync_course_level_reverse_lookup()`; flagged rows import only with explicit `approved` keys; optional GF coupon → `pmpro_discount_codes` import with per-level discounted pricing.
  - **Batch 2** `analyze_backfill()` / `backfill()` — confirmation `BACKFILL_PMPRO` + `backfill_hash`; resolves paid entries (`Paid`/`Active`) by `created_by`, evaluates selector + exam-status conditions per entry, skips already-held levels, flags `sub_` recurring transactions and guest entries; assigns via `pmpro_changeMembershipLevel()` and records `_slms_migrated_gf_entry_id` user meta; batched by `limit`, idempotent.
- REST: `POST /pmpro/analyze`, `/pmpro/import`, `/pmpro/backfill-analyze`, `/pmpro/backfill` under `simple-lms-migrator/v1` (manage_options). Admin UI gains a "PMPro levels" panel with the manifest review table, per-row approval checkboxes, coupon toggle, and both confirmation gates.
- `Config::core_active()`/`setting()` now detect the renamed `SLMS_Settings` core (legacy `SimpleLMS\Settings` still supported) — the previous check was stale after the SLMS prefixing.

### Validation

- Core `php tests/run.php`: **280 assertions** (218 prior + 62 new) covering multi-level union, reverse-lookup sync/cleanup, lifecycle hook diffs (grant/revoke/covered-by-other-level), manual override toggle, checkout URL single/multi-tier, nonce-protected level saves, groups, REST surface, confirmation toggle, and settings sanitization.
- Migrator `php tests/run.php`: **365 assertions** (301 prior + 64 new) covering Batch 0 read-only analysis, flagged-row gating, idempotent re-import, group assignment, coupon discount math, backfill dry-run dedupe/already-holds/unresolved entries, confirmed apply audit meta, and stale-hash rejection.
- `npm run build` clean in both repos; PHP syntax checks pass for all changed files.

### Staging Batch 0 (read-only, executed)

The analyzer logic ran against live Form `2` via a read-only `execute-php` audit: **12 pricing rows, 11 course-bound, 2 requiring confirmation** (exam retake `2:30:c01153be3f55`, Join AALP `2:32:b70419d1e2d6`), 11 coupons, 0 existing migrated levels. Mappings match the discovery table exactly (fields 21/22/44/23/30/24/25/26/27/34/43 → courses 1863/1864/1872/1865/1865/1866/1867/1868/1869/1870/1871).

### Staging deploy + configuration (executed, approved)

Gate 1 — **deployed**. Hash-verified ZIP extraction over both plugin directories: core `slms-phase9-core.zip` (354 files, 4,392,925 bytes, sha256 `f41a61de…317c`), migrator `slms-phase9-migrator.zip` (33 files, 151,521 bytes, sha256 `61c931ae…463e`). `simple_lms_settings` byte-identical before/after (`settings_identical: true`, 24 keys, `access_method = native`). After the 65s OPcache window: `SLMS_PMPro` and `SimpleLMS\Migrator\PMPro_Levels` loaded, all 10 PMPro hooks registered at priority 10, 5 PMPro REST routes present.

Gate 2 — **pages + gateway configured**. `pmpro_generatePages()` created pages 1906–1914 (account, billing, cancel, checkout, confirmation, invoice, levels, login-2, member_profile_edit). Checkout `https://staging.laseraesthetics.org/membership-checkout/`, levels `https://staging.laseraesthetics.org/membership-levels/`. `pmpro_gateway = stripe`, `pmpro_gateway_environment = sandbox`.

**Blocked on user action:** the Stripe **publishable and secret keys are not set** in PMPro. No checkout E2E (gate 4) is possible until they are entered in PMPro → Settings → Payment Gateway. Keys must not be pasted into chat.

### Core defect found on staging: array post meta never registers — FIXED

A live probe proved `register_post_meta( 'slms_course', $key, [ 'type' => 'array', 'single' => true, 'show_in_rest' => true ] )` **returns false and does not register** on WordPress 7.1.5, while `show_in_rest => [ 'schema' => [ 'type' => 'array', 'items' => [ 'type' => 'integer' ] ] ]` returns true and registers. Consequently `$wp_meta_keys['post']['slms_course']` was missing every array-type meta: `_slms_lesson_ids`, `_lms_pmpro_levels`, `_slms_pmpro_level_ids` (and `_slms_course_ids` on lessons).

Impact was limited to the REST meta surface and meta sanitization — `get_post_meta`/`update_post_meta` reads and writes were unaffected, so curriculum, bindings, and access all worked.

**Fix:** `SLMS_Post_Types::register_meta()` now builds an explicit `show_in_rest` schema (`type: array`, `items: { type: integer }`) whenever an array meta is REST-exposed. All four affected keys are ID arrays, so integer items is correct for each. `_slms_quiz_questions` deliberately keeps `show_in_rest = false` and is untouched — answer keys must never leak through core REST meta. `SLMS_Access::register_meta()` uses `show_in_rest = false` and needed no change; the migrator registers no post meta.

The test harness's `register_post_meta()` stub previously accepted anything, which is why the suite never caught this. It now **mirrors WordPress and refuses array meta with `show_in_rest === true` and no item schema**, and new assertions require an integer item schema on all four keys. Core suite: **288 assertions** (was 280).

Redeployed as `slms-phase9c-core.zip` (359 files, 4,405,115 bytes, sha256 `89c2d743…ab5e`), hash-verified, `settings_identical: true`, 68s OPcache wait. Verified live: all four keys present in `$wp_meta_keys` with `items.type = integer`, quiz questions still unexposed, and data intact (course 1863 curriculum 22 lessons, reverse lookup `[1]`, 10 levels, 10 group attachments).

### Gate 3 — Batch 1 imported (10 levels)

**Correction to an earlier note in this file:** Batch 1 first appeared to be blocked by the remote PHP write path. That diagnosis was **wrong**. The generic `{"code":"internal_error"}` came from the **local CLI**, not the site: `internal_error` is the CLI's wrapper for an unexpected client-side JS exception, and the agent's workspace-only shell sandbox denied `chmod` on the CLI's profile-lock directory (`~/Library/Application Support/Novamira/State/locks`) → `EPERM`. The CLI died after OAuth discovery and before the ability request, so nothing was sent, nothing was journaled, and nothing changed. Read-only calls worked because they take no such lock, which mimicked a "writes are blocked" pattern. Proven by printing the swallowed `error.stack` from a workspace copy of the CLI and by a `fetch`-wrapping preload showing no run request was issued. Running the mutating call with the needed filesystem permission fixed it immediately. **No Novamira, server, or importer defect was involved.**

With that resolved, Batch 1 ran against the reviewed plan hash `10d20a72…1420`: **10 levels created, 2 flagged rows skipped** (retake `2:30:c01153be3f55`, AALP `2:32:b70419d1e2d6`), **0 coupons** (still pending a separate decision).

### Two real defects found by the live import (both fixed and redeployed)

1. **Wrong column names on the level↔group link table.** PMPro 3.9.3's `wp_pmpro_membership_levels_groups` uses **`level`** and **`group`** (both reserved words, needing backticks), not `level_id`/`group_id`. The migrator's `attach_group()` and core's `SLMS_PMPro::group_for_level()` both used the wrong names, so every attach failed with `Unknown column 'level_id'` while the import still reported success. Fixed in `simple-lms-migrator/includes/class-pmpro-levels.php` and `simple-lms/includes/class-slms-pmpro.php`. **Both test harnesses had baked in the same wrong column names**, which is why 365/280 assertions passed — the fakes now mirror the real schema.
2. **Stale PMPro level cache emptied the reverse lookup.** `pmpro_getAllLevels()` caches the level list per request, so `SLMS_PMPro::sync_course_level_reverse_lookup()` at the end of the import saw none of the levels just created and wrote no `_slms_pmpro_level_ids` meta. `import_levels()` now forces a refresh (`pmpro_getAllLevels( true, false, true )` — force is the **third** parameter) before syncing. Confirmed by running the sync alone in a fresh request, which produced all 10 mappings correctly.

Redeployed as `slms-phase9b-core.zip` (359 files, 4,404,983 bytes, sha256 `11c9d720…74a4`) and `slms-phase9b-migrator.zip` (18 files, 136,420 bytes, sha256 `c6435fc7…7e4f4`), hash-verified server-side, `settings_identical: true`, 68s OPcache wait. Note `novamira/edit-file` refuses PHP paths outside `wp-content/novamira-sandbox/`, so in-place patching is not an option — package and extract.

**Verified end state after the idempotent re-run** (0 created, 10 updated, same level IDs 1–10):

- Groups: `Courses` id 1 `allow_multiple_selections = 1`, `Memberships` id 2 `= 0`.
- All 10 levels attached to `Courses`; `group_for_level(1)` resolves the group; `multi_select_group_ready()` true.
- Level→course bindings and `_slms_migrated_gf_source` idempotency keys present on all 10 levels.
- Reverse lookup correct on every course: 1863→[1], 1864→[2], 1865→[4], 1866→[5], 1867→[6], 1868→[7], 1869→[8], 1870→[9], 1871→[10], 1872→[3].
- Checkout CTAs resolve, e.g. `https://staging.laseraesthetics.org/membership-checkout/?pmpro_level=1`.
- `GET /pmpro/levels`: active, 10 levels, 2 groups, multi-select ready.
- `access_method` still **native** — no cutover performed.

Local suites after the fixes: core **288 assertions**, migrator **365 assertions**, `php -l` clean.

### Gate 5 — Batch 2 dry run reviewed (read-only, nothing assigned)

A third real defect surfaced here. The first dry run reported **1,762 paid entries but 0 assignments**. Cause: Gravity Forms stores multi-input fields (the field-20 course checkbox, and product fields) **only under `{field}.{input}` keys** — `20.1` … `20.11` — and the entry array has **no `20` key at all**. `PMPro_Levels::entry_values()` read `$entry['20']`, so every selector rule failed and nothing matched. The migrator's test fixtures used a flat `'20' => serialize([...])` key that GF never produces, which is why the suite passed.

**Fix:** `entry_values()` now also collects every `{field}.{n}` sub-input (numeric suffix only, so field `2` cannot match `20.1`), while still accepting the legacy single-key/serialized form. Fixtures were rewritten to the real GF shape, with one entry kept in the legacy form to prove backward compatibility. Migrator suite still **365 assertions**. Redeployed as `slms-phase9d-migrator.zip` (18 files, 136,590 bytes, sha256 `9b588566…3d6be`), hash-verified, 68s OPcache wait.

**Dry-run results** (`plan_hash 10d20a72…1420`, `backfill_hash 0c5133cf…da69b`):

| Metric | Value |
|---|---|
| Paid entries inspected | 1,762 |
| Entries matched to a pricing row | **1,762 (100%, 0 unmatched)** |
| User↔level assignments | 1,635 |
| Needs assignment | 1,634 |
| Already holds | 0 |
| Level missing | 1 |
| Guest / unresolved entries | 0 |
| Recurring (`sub_`) transactions | 0 |
| Distinct users | 1,397 |
| Users needing **multiple** levels | **199** |

Needs-assignment spread by level: L2 1,235 · L4 237 · L8 62 · L1 34 · L3 25 · L5 13 · L9 11 · L10 9 · L6 5 · L7 3.

The single `level_missing` is expected and correct: user **396**, entry **6411**, row `2:30:c01153be3f55` "Professional Certification Exam (3-Year) Retake" — that level was deliberately not imported. It resolves only if the retake row is approved.

The 199 multi-level users are the concrete justification for the multi-select `Courses` group: a single-select group would silently drop all but one of their courses.

**No memberships were assigned.** `pmpro_changeMembershipLevel()` has not been called for any user; PMPro still holds zero user memberships. Applying requires the `BACKFILL_PMPRO` confirmation plus this `backfill_hash`, and is limit-batched (default 50).

### Backfill side-effect pre-flight (read-only)

Checked what an administrative level change actually triggers on this site before assigning anything:

- **No email is sent.** The body of `pmpro_changeMembershipLevel()` (functions.php 1333–1560) contains no `wp_mail`/`PMProEmail` call; it fires only `pmpro_before_change_membership_level` and `pmpro_after_change_membership_level`. The only callbacks on the latter are PMPro report-transient purges and two WSAL audit-log sensors (`Paid_Memberships_Pro_Sensor::pmp_membership_assigned_to_user` / `…removed_from_user`). The `pmpro_email_templates_*` callbacks are registered on the `pmpro_email_templates` **filter** (template registry), not on any send path.
- **No CRM automation.** FluentCRM (`fluentcampaign-pro`) and FluentSMTP are active, but neither registers a callback on any `pmpro*` hook, so a level change triggers no CRM sync or campaign.
- Side effects that do occur: PMPro report transients are purged, and WSAL writes audit-log rows per assignment. Both are benign and expected.

**Design gap found:** `pmpro_after_all_membership_level_changes` is fired **only** by `pmpro_do_action_after_all_membership_level_changes()`, which is hooked to **`template_redirect` at priority 2** and reads the per-request global `$pmpro_old_user_levels`. Consequently:

- Front-end checkout does fire it, so `SLMS_PMPro::handle_level_changes()` works for real checkouts.
- A backfill run through `pmpro_changeMembershipLevel()` in a REST/admin/CLI request has **no `template_redirect`**, so our lifecycle hook never fires and no `simple_lms_user_enrolled` hooks are emitted for backfilled users.

This is harmless for the intended cutover because `access_method = pmpro` resolves access dynamically from level meta and `pmpro_sync_native_enrollment` defaults to **false**. It matters only if native mirroring is ever enabled: backfilled users would hold PMPro levels but no native enrollment rows. If mirroring is wanted, the backfill must mirror explicitly rather than rely on the lifecycle hook. **Not changed** — recorded as a known limitation.

### Gate 5 — first confirmed backfill batch applied (50)

Approved and executed with `BACKFILL_PMPRO` + `backfill_hash 0c5133cf…da69b`, `limit 50`. Result: `success: true`, **50 assignments applied**, 0 errors, `pending_total 1634` → `pending_remaining 1584`.

Journal confirms the pre-flight: **`sent_emails: 0`, `held_emails: 0`**. Changed rows: `wp_pmpro_memberships_users` 50, `wp_wsal_metadata` 500 (audit-log sensors), `wp_usermeta` 46, `wp_options` 1.

Verified end state:

- 50 active membership rows across **45 distinct users** — five users received two levels, so the multi-select `Courses` group is demonstrably retaining multiple simultaneous levels.
- 45 users carry `_slms_migrated_gf_entry_id` audit meta.
- Active rows by level: L2 32 · L3 5 · L4 5 · L8 5 · L1 1 · L6 1 · L9 1.
- **Multi-level union proven live:** user 670 holds levels `[2, 8]` and `SLMS_Access::pmpro_accessible_ids(670)` returns `[1864, 1869]`.
- Audit trail correct: user 663 → entries `[6501, 2588]`; user 678 → `[6498, 2628]`.
- **Idempotency proven:** re-running the dry run reports `needs_assignment 1584`, `already_holds 50`, and the **same `backfill_hash`** (the fingerprint covers assignments, not their status), so the reviewed hash stays valid for subsequent batches.
- `access_method` still **native**. User 678 illustrates why the cutover is a separate gate: they now have PMPro access to course 1864 but `native_enrolled` is empty, so the live site still gates them by the native engine.

Remaining: **1,584 assignments** across the rest of the 1,397 users, plus the 1 `level_missing` (retake, user 396) which stays unresolved until that row is approved.

### Gate 5 — backfill COMPLETE (1,634 assignments, 1,397 users)

After the reviewed 50-row pilot, the remaining batches were applied in 50-row steps with a per-batch success/error check and a 20s time guard per request. **33 batches, 0 failures, 0 emails sent or held throughout.**

Final verified state — every figure matches the dry-run prediction exactly:

| Metric | Predicted | Actual |
|---|---|---|
| Active membership rows | 1,634 | **1,634** |
| Distinct users | 1,397 | **1,397** |
| Users with audit meta | 1,397 | **1,397** |
| Needs assignment (re-check) | 0 | **0** |
| Already holds (re-check) | 1,634 | **1,634** |
| Level missing | 1 | **1** |

Active rows by level: L1 34 · L2 1,235 · L3 25 · L4 237 · L5 13 · L6 5 · L7 3 · L8 62 · L9 11 · L10 9 — identical to the predicted spread, summing to 1,634.

Multi-level retention confirmed again: user 670 holds `[2, 8]` → `pmpro_accessible_ids` `[1864, 1869]`. **199 users hold more than one level**, matching the dry run exactly. Levels-per-user distribution: 1 level 1,198 users · 2 levels 164 · 3 levels 33 · 4 levels 1 · 5 levels 1.

The only outstanding assignment is the `level_missing` retake row (user **396**, entry **6411**, `2:30:c01153be3f55`), which cannot resolve until that level is imported.

`access_method` remains **native** — the backfill changed PMPro data only and did not alter how the live site gates content.

### Pending approval gates

1. ~~Deploy the updated core + migrator ZIPs to staging~~ — **done** (twice: initial deploy + defect-fix redeploy).
2. ~~Generate PMPro core pages and configure the Stripe gateway (sandbox)~~ — **done**; Stripe API keys still missing (user action).
3. ~~Run Batch 1 import for the 10 unflagged levels~~ — **done and verified**. Still pending: explicit decision on the retake and AALP rows, and on coupon import.
4. End-to-end checkout test with a test user (multi-select retention, cancellation re-lock, confirmation buttons, shortcode smoke) — needs Stripe keys.
5. ~~Batch 2 backfill~~ — **COMPLETE**: dry run reviewed, then all 1,634 assignments applied across 1,397 users in 33 verified 50-row batches, 0 errors, 0 emails. Re-check shows 0 pending. Only the retake row (user 396) remains unresolved, pending that level's import decision.
6. Switch `access_method` to `pmpro` and retire the GF registration page only after separate cutover approval.
7. ~~Fix array-meta `show_in_rest` schemas in core + redeploy~~ — **done and verified** (migrator registers no post meta, so no change needed there).

## Phase 10B — Course Completion Email & Certificate PDF Attachment (2026-12-01)

Objective: retire Gravity Form 5's completion notification by sending the Course Completed Confirmation email with the generated certificate PDF attached when a native certificate is issued. Commerce/enrollment email stays owned by the active checkout layer (PMPro); SimpleLMS sends only completion + certificate delivery.

### Phase 0 audit — Gravity Form 5 completion notification (read-only via Novamira)

`GFAPI::get_form( 5 )['notifications']` holds exactly **two** active notifications (no separate admin notification; nobody is BCC'd):

| | Course Completion Notification (`64546eaf189f5`) | Exam Completion Notification (`64d2ea22a2924`) |
|---|---|---|
| Trigger | `form_submission`, conditional: field 18 **is not** `…/professional-certification-exam-3-year/` | same, conditional: field 18 **is** the exam URL |
| To | `toType: field`, field `17` (learner email) | same |
| From / Reply-To | `Association of Aesthetic Laser Professionals` · `info@laseraesthetics.org` · replyTo `info@laseraesthetics.org` | same |
| Bcc / Cc | empty / empty | empty / empty |
| Subject | `Congratulations on completing your course!` | `Congratulations on completing your exam!` |
| Message | `Hi {Name (First):1.3},` + "Congratulations on completing your course, **{Course:18}**! Attached is your certificate of completion. You can always access your certificates in your account dashboard if you need an additional copy." + signature "Thank You, Michelle Eades, President, Association of Aesthetic Laser Professionals, info@laseraesthetics.org" | same shape, "completing the {Course:18}" |
| Attachments | `enableAttachments: false` on the notification; the PDF is attached through Gravity PDF | same |

Gravity PDF feeds on form 5 (11 active configs, template `aalp-certificate`): **PDF Filename pattern** is `{Name (First):1.3}-{Name (Last):1.6}-{Course:18}-{Completion Date:21:F jS&comma; Y}` on every config except `6703e04bad763` (10 Hour Texas) and `68f7bd8299f1a` (5 Hour Texas), which omit the course: `{First}-{Last}-{Completion Date}`. Real examples verified from generated PDFs: `Ryan-Waterbury-https___staging…sterilization-and-sanitation-with-laser-hair-removal_-July 7th, 2025.pdf` and `Sara-Hall-October 28th, 2026.pdf`. **Notifications attachment checkboxes**: every course PDF config is checked onto notification `64546eaf189f5`; the Professional Exam PDF onto `64d2ea22a2924`.

Mail transport: **FluentSMTP v2.4.5** (option `fluentmail-settings`), single default connection "SMTP server", provider `smtp`, host `postal.onedogsolutions.com:25`, AUTH on, auto-TLS, `simulate_emails: no`, `log_emails: yes` (14-day log). `force_from_name` and `force_from_email` are **yes** with sender `Association of Aesthetic Laser Professionals <info@laseraesthetics.org>` and `return_path: yes` — so any `From:` header SimpleLMS sends is overridden at the transport; the completion email's From/Reply-To settings must stay at these values on staging. PMPro additionally filters `wp_mail_from` / `wp_mail_from_name` / `phpmailer_init` (`pmpro_capture_phpmailer_from` @9999) and stashes outgoing mail (`pmpro_stash_outgoing_email`). Attachment size is unconstrained for our use: `upload_max_filesize 250M`, `post_max_size 256M`, `memory_limit 512M`; real certificate PDFs are ~550–630 kB.

Transport hygiene note: the first audit probe of this phase addressed one `wp_mail()` to an unroutable `@laseraesthetics.invalid` address before the send was realized; Novamira's journal reported `held_emails: 1, sent_emails: 0` and FluentSMTP's 14-day log shows no delivered row for it. No test mail was sent since; every later probe fired only `phpmailer_init` / `wp_mail` argument filters without dispatch.

Findings applied to the mailer: filename convention `{First}-{Last}-{Course}-{Month Day, Year}` (sanitized, plus an 8-char code suffix for temp-dir uniqueness), `verify_url` now targets the configured `verification_page_id` (page 465 "Certificate" on staging) with `?certificate_code=`, admin copy via Bcc (Form 5 has no distinct admin copy — the Bcc setting suffices, no second template), and From/Reply-To defaults align with the transport's forced sender.

### Local implementation

- `includes/class-slms-notifications.php` (new): hooks `simple_lms_certificate_issued` (fires only on first issuance — idempotent re-checks never re-send; legacy GF/GPDF providers are untouched while active). Merge tags `{student_name}`, `{student_first_name}`, `{student_email}`, `{student_state}`, `{student_state_name}`, `{course_title}`, `{course_credit_hours}`, `{completion_date}`, `{certificate_code}`, `{certificate_download_url}`, `{verify_url}`, `{site_name}` interpolated with per-context escaping (header-safe subject, `esc_html`/`esc_url` body). PDF: rendered from the frozen snapshot via `SLMS_Certificates::render_pdf()` (watermarked `render_preview_pdf()` for test sends), written to `uploads/simple-lms/tmp/` (created with `wp_mkdir_p()` + `index.php` + `Deny from all` `.htaccess`), attached to `wp_mail()` with `Content-Type: text/html; charset=UTF-8`, optional Reply-To, and per-address sanitized `Bcc` headers; the temp file is deleted in a `finally` via `wp_delete_file()` even when `wp_mail()` returns false. PDF failure logs under `WP_DEBUG` and sends without an attachment so quiz completion never errors. Filters: `simple_lms_send_completion_email`, `simple_lms_completion_email_args`, `simple_lms_completion_email_filename`, `simple_lms_completion_email_verify_url`.
- Settings (`class-slms-settings.php`): flat keys `completion_email_enabled` (true), `completion_email_attach_pdf` (true), `completion_email_subject` ("Your Certificate of Completion — {course_title}"), `completion_email_body` (HTML default with download + verify links), `completion_email_bcc` (""), `completion_email_from_name` (""), `completion_email_reply_to` (""). Body kses allowlist (p/br/strong/em/a/ul/ol/li/h2/h3, unsafe protocols dropped); Bcc list split outside angle brackets, `sanitize_email()` per address, deduped.
- REST: `POST /wp-json/simple-lms/v1/notifications/test` (`manage_options`, nonce) — accepts `recipient_email`, `course_id`, `student_state`, and unsaved draft `subject`/`body`/`attach_pdf`; returns `{sent, attached_pdf, matched_state}`; 400 on bad email or missing course; 403 for non-admins.
- Admin UI: `src/admin/CompletionEmailCard.jsx` on the Integrations tab — enable/attach toggles, From Name / Reply-To / Admin BCC, subject + body with click-to-insert merge-tag chips (Student Name, Course Title, Completion Date, Certificate Code, Download Link, Verify URL, …), and an inline Send Test Email bar (recipient, course selector, state selector, attach toggle) with success/error feedback. Bundle rebuilt (`build/admin/admin.js` 75.9 kB).

### Local validation

- `php tests/run.php`: **426 assertions passing** (was 380; the 426th added during staging verification for the test-preview account-page link, see gate 4). New coverage: issuance sends exactly one email with interpolated subject/body, UTF-8 HTML + sanitized `Bcc: admin@example.test` headers, and a real `%PDF-` attachment whose name follows the staging Gravity PDF convention; temp dir ships `index.php` + `Deny from all` `.htaccess`; temp PDF deleted immediately after `wp_mail()` (including on `wp_mail() === false`) with zero leftovers in `uploads/simple-lms/tmp/`; idempotent re-issue sends nothing; `completion_email_enabled = false` or `simple_lms_send_completion_email => false` send zero mail; attach-disabled and `certificate_pdf_enabled = false` still send with a valid `{certificate_download_url}`; `/notifications/test` enforces `manage_options`, validates the recipient, honors draft subject/body, reports the normalized `matched_state` (`texas` → `TX`), attaches a real sample PDF, and cleans it up.
- `npm run build`: clean; `php -l` clean on all changed files.

### Phase 10B staging gates (executed 2026-12-01, approved via user "Continue." + answers)

1. **Deploy — DONE.** Core ZIP `dist/slms-phase10b-core.zip` sha256 `5bc602ca8ff2b9b5c8294c02a53bc37032efbc7c785c504c3782fbded6688e0e` (430 files, 4,762,426 bytes; manifest delta vs p10a = only `includes/class-slms-notifications.php` added) uploaded via `novamira/create-upload-link` + `curl PUT`, hash-checked on the server, extracted with `ZipArchive::extractTo( dirname( WP_PLUGIN_DIR ) )`. Post-deploy: `class-slms-notifications.php` 21,177 bytes, `build/admin/admin.js` 75,926 bytes, all 25 pre-existing settings byte-identical, no orphan directory. Runtime probe: `SLMS_Notifications` loads, `simple_lms_certificate_issued` hook registered, `POST /simple-lms/v1/notifications/test` route present.
2. **Copy — DONE (user chose "Match Form 5 exactly").** `completion_email_subject` = "Congratulations on completing your course!"; `completion_email_body` = Form 5 copy (greeting, congratulations line with `{course_title}`, dashboard note, download + verify links, Michelle Eades signature block); `completion_email_bcc` / `completion_email_from_name` / `completion_email_reply_to` left empty so FluentSMTP's forced `Association of Aesthetic Laser Professionals <info@laseraesthetics.org>` sender applies. Other 24 settings untouched.
3. **Test sends — DONE with a caveat.** `POST /notifications/test` (recipient `info@laseraesthetics.org`): MN → `{sent:true, attached_pdf:true, matched_state:"MN"}`; TX → `{sent:true, attached_pdf:true, matched_state:"TX"}`; `uploads/simple-lms/tmp/` empty afterwards (only `index.php` + `Deny from all` `.htaccess`). Payload capture (wp_mail short-circuited, nothing delivered) verified: `Content-Type: text/html; charset=UTF-8`, Form 5 subject, Michelle Eades signature, verify link `https://staging.laseraesthetics.org/certificate/?certificate_code=…`, attachment `Test-Student-SimpleLMS-Pilot-Course-December-1st-2026-<code8>.pdf` (`%PDF-`, deleted post-send). **Caveat — staging transport is broken, independent of SimpleLMS:** FluentSMTP logs show every send since 2026-11-26 11:42 failing `SMTP Error: Could not authenticate` (last success 2026-11-25 07:55). Root cause: FluentSMTP stores `username`/`password` encrypted with `LOGGED_IN_KEY`/`LOGGED_IN_SALT` (AES-256-CTR via `fluentMailEncryptDecrypt`); the stored 184-byte password blob no longer decrypts under the current salts (wp-config `LOGGED_IN_*` were rotated ~Nov 26), so the mailer authenticates with an empty password. Fix requires re-entering the postal.onedogsolutions.com credentials in the FluentSMTP settings UI (or defining `FLUENTMAIL_SMTP_USERNAME`/`FLUENTMAIL_SMTP_PASSWORD` in wp-config) — an operator action, deliberately not attempted. The three "delivered" test sends actually logged as `failed` for this reason.
4. **E2E issuance — DONE (delivery short-circuited).** Full native issuance path re-run for both Phase 10A test learners (records reset, `SLMS_Certificates::issue()` fired the real `simple_lms_certificate_issued` → `SLMS_Notifications` pipeline with `wp_mail` short-circuited so nothing hit the broken transport): learner 1528 (TX, code `1755770b-…`) and learner 1527 (MN, code `0c43af85-…`) each produced **exactly one** email to the learner's own address, Form 5 subject, signature present, non-empty download link, one PDF attachment named `Tex-Texas-SimpleLMS-Pilot-Course-December-1st-2026-1755770b.pdf` / `Mina-Minnesota-SimpleLMS-Pilot-Course-December-1st-2026-0c43af85.pdf`. Attached PDFs inspected: `%PDF-` header, single page, no watermark/SAMPLE markers, correct recipient (Tex Texas / Mina Minnesota), correct completion date + certificate ID + verify URL. Idempotency re-confirmed: re-issuing without reset returns the frozen record and sends nothing. `tmp/` empty after every run; preserved sample PDFs cleaned from `uploads/simple-lms/` afterwards. PMPro untouched — no PMPro mail path was invoked (capture recorded exactly 1 mail per issuance, all SimpleLMS completion mail).
   - **Font note:** the pilot template (post 1902 "SimpleLMS Pilot Certificate") freezes `font_family: DejaVu Serif`, so these E2E PDFs embed `DejaVuSerif`/`DejaVuSerif-Bold`, not Lora. Lora registration itself works on staging (`uploads/simple-lms/dompdf-cache/lora_{normal,bold}_*.ufm.json` present; `assets/fonts/Lora-*.ttf` deployed) — the AALP-branded templates that set Lora will embed it. Not a defect; recorded so the visual check on a real AALP template happens at cutover.
   - **Test-preview link fix:** `send_test()` previously pointed `{certificate_download_url}` at `home_url('/')` producing an empty-looking link in the Form 5 body; `merge_context()` now resolves test previews through the configured `account_page_id` (staging: account page) with home-URL fallback. Regression test added (426 assertions local).

### Post-fix transport verification (2026-12-01 19:26–19:35, operator re-entered SMTP credentials)

The FluentSMTP credential re-entry worked: the stored password decrypts again (24 chars) and FluentSMTP's own test email delivered (`sent`, log id 7431). Two important discoveries while verifying:

1. **Novamira holds all `wp_mail()` sent inside an `execute-php` execution** — `hold_mail` hooks `pre_wp_mail` at `PHP_INT_MAX` and stores the message in `wp_novamira_journal` (`kind = 'mail'`, status `held`) instead of delivering it; it is delivered only when an operator clicks Release in the Novamira journal UI (`decide_mail` → `send_held_mail` → real `wp_mail`). That is why FluentSMTP logged nothing for any send triggered through the CLI, and why the earlier `output[errors]` failure occurred (the held mail's full body/headers/attachment paths are journaled; large payloads poison the ability output channel). **Test mail must be sent from a real browser request (the admin Send Test button) or released from the journal — never expected to deliver straight from execute-php.**
2. **Recipient policy (user directive):** all Phase 10B test sends go to `ryan.waterbury@onedog.solutions` (operator), **not** `info@laseraesthetics.org` (client). Earlier sends addressed to the client inbox were all held by Novamira and never delivered; they are safe to **Discard** in the journal UI. The pending one-off cron probe event (`slms_p10b_probe_send`) was unscheduled.

Re-run against the operator inbox: `send_test()` TX → `{sent:true, attached_pdf:true, matched_state:"TX"}` (journal id 32347, attachment `Test-Student-SimpleLMS-Pilot-Course-December-1st-2026-422d2ab6.pdf`), MN → `{sent:true, attached_pdf:true, matched_state:"MN"}` (journal id 32350, `…-aaaab210.pdf`). Both journal entries carry the correct subject, verify link, and attachment path; the temp PDFs were deleted post-send as designed (`tmp/` empty). To confirm real SMTP delivery, **Release journal entries 32347/32350** (or simply use the admin Completion Email card's Send Test button in a browser, which sends outside the journal) and check the `ryan.waterbury@onedog.solutions` inbox; FluentSMTP should then log `sent` rows with the PDF attachment.

**Sign-off (updated 2026-12-01 evening):** Phase 10B code is deployed and functionally verified end-to-end on staging, and the FluentSMTP transport is fixed (operator re-entered the SMTP credentials; FluentSMTP's own test email delivered, log id 7431). Test sends now target `ryan.waterbury@onedog.solutions` per the operator's directive; the client inbox `info@laseraesthetics.org` was never actually emailed (Novamira held every CLI-triggered send). Remaining cutover steps: (a) one browser-driven Send Test (admin Completion Email card) or journal Release to confirm inbox arrival + a `sent` FluentSMTP row, and (b) flip `certificate_provider` to `native_certificate` + enable native certificates for real learners (currently restored to `gravity_pdf` defaults, as after Phase 10A), then disable Gravity Form 5's Course Completion Notification.

## Blank Certificates screen — root cause fix (2026-12-01, local + staging)

Symptom: `admin.php?page=simple-lms-certificates` rendered the WP admin chrome and the `SimpleLMS` `<h1>` but the React workspace below was blank.

**Root cause (proven on staging, not assumed):** `SLMS_Admin::enqueue_assets()` hardcoded the submenu hook suffix `simple-lms_page_simple-lms-certificates`. WordPress core builds submenu hook suffixes from `sanitize_title( $parent, true )` — dashes are stripped when removing spaces, so the real suffix is `simplelms_page_simple-lms-certificates` (verified live: `add_submenu_page()` returned exactly that). The guard therefore never matched, no bundle/media/config was enqueued, and the mount div stayed empty. The main `toplevel_page_simple-lms` screen was unaffected, which is why only the Certificates page was blank. Build assets, REST (`/certificates` 200 ×7, `/certificates/0` design+presets, preview 200), and the render callback were all healthy.

Fixes:

- `SLMS_Admin::register_menu()` now stores the hook suffixes returned by `add_menu_page()`/`add_submenu_page()` in `self::$page_hooks` and the guard checks `in_array( $hook, self::$page_hooks, true )` — no hardcoded strings. `wp_enqueue_media()` + the module enqueue run on both screens.
- Belt-and-braces: on any SimpleLMS screen the config object is also attached as a classic inline script on `jquery-core` (`before`), so the mount still receives `window.simpleLMSAdmin` even if a screen hook is replaced by another plugin.
- `src/admin/main.jsx`: root React `ErrorBoundary` inside the shadow root (readable red banner + Try again instead of a blank screen), explicit missing-config error, HTTP status in the CSS fetch error, and a styled fatal-boot banner.
- `CertificateBuilder.jsx`: `MediaButton` shows an inline "Media library unavailable" hint when `wp.media` is missing instead of silently doing nothing; template load normalizes `design = null` / missing `blocks` / non-array `bound_course_ids` into an editable empty draft.
- Test harness: `add_submenu_page()` stub now mirrors core's sanitized-parent hook derivation (plus `sanitize_title`, `wp_enqueue_script_module`, `wp_add_inline_script` stubs). New regression assertions: the certificates hook is `simplelms_page_simple-lms-certificates`; the bundle + media modal + inline config register on it; unrelated screens (`edit-post`) load nothing. **435 assertions pass** (426 prior + 9 new); `npm run build` clean.

Staging deployment (targeted, hash-verified; approvals auto-approved per session policy):

- Uploaded new `build/admin/admin.js` (77,875 B), `build/admin/admin.css` (22,936 B), and the new shared chunk `build/assets/client-Bg9W9dCp.js` via upload links; patched `includes/class-slms-admin.php` (4,520 B) staged in the Novamira sandbox, `php -l` checked, backup taken, then `rename()`d into place.
- **Incident found and fixed during deploy:** the backup copy initially left in `wp-content/novamira-sandbox/` matched the plugin's `includes/class-{slug}.php` autoloader glob and shadowed the patched class (the sandbox is on `include_path`). Renamed to `.txt` (later deleted after verification); a fresh request then loaded the patched class from the plugin directory. Lesson: never leave `class-slms-*.php` copies anywhere on `include_path`.
- Post-fix verification (fresh requests, after the 60s OPcache window): `page_hooks = [toplevel_page_simple-lms, simplelms_page_simple-lms-certificates]`; the certificates hook registers the `simple-lms-admin` module, the media modal, and the inline config; `edit.php` loads nothing; page render prints config + mount; all three new assets serve 200 over loopback HTTP with the new sizes; `GET /certificates` = 200 ×7; settings option unchanged (44 keys, `access_method = native`, `certificate_provider = gravity_pdf`); no stray files in the plugin tree; sandbox cleaned.
- Remaining: a real-browser console check of the split-pane builder (loopback wp-admin fetches still 302 to the site login gate for synthetic sessions — staging login-policy limitation, unchanged from earlier phases).
