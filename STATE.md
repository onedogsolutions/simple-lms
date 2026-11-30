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

## Exact next task

Settings refactor, generic lesson video picker, and provider seams are implemented, deployed, and browser-verified on staging (124 local assertions; 17/17 browser checks). Remaining: the approved learner-account playback test (`endedMedia` → `POST /complete` → progress + next-lesson navigation) and shortcode smoke tests (`[simple_lms_courses]`, `[simple_lms_account]`, `[simple_lms_certificates]`). Learner-facing runtime acceptance, form submissions, certificate changes, and legacy-plugin decommissioning remain blocked until separately approved.
