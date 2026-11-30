# SimpleLMS Project State

Last updated: 2026-11-30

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

## Exact next task

Cleanup and `SLMS` prefixing are complete locally and on staging (218 local assertions; staging runtime/E2E smoke passed; settings untouched in legacy mode). Local changes are uncommitted — commit when ready. Remaining before any cutover: the approved learner-account browser playback test (`endedMedia` → `POST /complete`), a real-browser wp-admin/Settings/Builder session check, shortcode smoke tests on real staging layouts, the Gravity Forms field `18` legacy-URL reconciliation decision, and a per-course cutover schedule.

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
