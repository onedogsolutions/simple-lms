# SimpleLMS

SimpleLMS is a WordPress-native LMS with separate course and lesson post types, ordered many-to-many curricula, native enrollment, Presto Player completion tracking, native quizzes and certificates behind toggleable provider adapters (with legacy Gravity Forms / Gravity PDF support), and a student account area. It does not require Pods.

## Requirements

- WordPress 6.5+
- PHP 8.2+
- Presto Player for video completion tracking
- Gravity Forms and Gravity PDF only when the legacy verification/certificate providers are selected
- WooCommerce or Paid Memberships Pro only when selected for access control

## Native data model

- Courses use the `slms_course` post type and `/courses/` rewrite slug.
- Lessons use the `slms_lesson` post type and `/lessons/` rewrite slug.
- `_slms_lesson_ids` stores each course's ordered lesson IDs.
- `_slms_course_ids` stores each lesson's synchronized reverse course lookup.
- `_slms_enrolled_courses` stores native user enrollment as an array of course IDs.
- A canonical lesson can belong to multiple courses without duplicating its post or video.
- Lesson URLs carry `?course_id={id}` so completion and next-step navigation stay in the active course.
- `slms_quiz` stores verification quizzes; `_slms_quiz_id` on a course binds its quiz (reverse lookup `_slms_quiz_course_id` stays synchronized).
- `slms_certificate` stores certificate templates; `_slms_certificate_id` on a course binds its template with a site-default fallback.
- Quiz attempts are append-only audit records in `_slms_quiz_attempts` user meta; issued certificates live in `_slms_certificates` user meta with a public code index in the `simple_lms_certificate_codes` option.

Plugin activation flushes rewrite rules after registering the native post types.

## Development

```sh
npm install
npm run build
composer install   # installs Dompdf and builds the scoped lib/vendor/ bundle
php tests/run.php
```

The build writes the React admin bundle and vanilla frontend scripts to `build/`. Admin Tailwind CSS is injected into a shadow root, so Tailwind preflight and utilities do not affect WordPress core admin. Frontend scripts use native ES2022+ APIs and have no jQuery dependency.

Dompdf is scoped under `SimpleLMS\Vendor\` with Strauss (`composer prefix`) so it never collides with Gravity PDF or other PDF plugins. The committed `lib/vendor/` directory ships with the plugin; `bin/patch-scoped-vendor.php` fixes two dynamic class-name patterns in php-font-lib that Strauss cannot rewrite. Dompdf font caches and temp files are written to `wp-content/uploads/simple-lms/dompdf-cache/`, never into the plugin directory; bundled fonts in `lib/vendor/dompdf/dompdf/lib/fonts/` are read-only. When the PDF engine is disabled or unavailable, certificates fall back to an HTML print preview.

## Repository layout

- `simple-lms.php` — plugin bootstrap: `SLMS_*` constants and the `SLMS_` class autoloader.
- `includes/class-slms-*.php` — runtime PHP classes, all named `SLMS_*` (for example `SLMS_Access`, `SLMS_REST_API`) to avoid collisions with other plugins.
- `assets/fonts/`, `assets/images/` — plugin-owned certificate fonts and graphics.
- `build/` — compiled Vite output (runtime assets).
- `lib/vendor/` — Strauss-scoped Dompdf bundle.
- `src/`, `bin/`, `docs/`, `tests/` — dev-only source, tooling, documentation, and tests; excluded from deploy packages by `.distignore`.

Public contracts are unchanged by the `SLMS` prefixing: hooks (`simple_lms_*`), shortcodes (`[simple_lms_*]`), the `simple-lms/v1` REST namespace, options (`simple_lms_settings`, `simple_lms_certificate_codes`), CPTs (`slms_*`), meta keys (`_slms_*`), and the `simple_lms_user_has_course_access()` helper.

## Configuration

After activation, open **SimpleLMS → Settings**. Defaults use:

- Native `slms_course` and `slms_lesson` post types.
- Native enrollment through `_slms_enrolled_courses`.
- Presto Player's `endedMedia` completion event.
- Verification page `465`, Gravity Form `5`, and course URL field `18`.
- Gravity PDF template `324` / `aala-certificate` as requested in the project brief.
- Account page `322`.

Settings are stored in the `simple_lms_settings` option. WooCommerce product meta `_slms_course_id` and PMPro level meta `_slms_course_ids` remain supported as optional access adapters.

### Paid Memberships Pro integration

When `access_method = pmpro`, course access resolves from the student's active PMPro levels through the levelmeta binding `_slms_course_ids` (levels are tables, not posts). The core maintains the O(1) reverse lookup `_slms_pmpro_level_ids` on each course.

- **90-day access policy:** imported course levels and every discount-code level override carry `expiration_number = 90`, `expiration_period = 'Day'`. Because PMPro's `pmpro_getMembershipLevelsForUser()` filters only `status = 'active'` (its daily cron flips expired rows), `SLMS_Access` and `SLMS_PMPro::user_level_ids()` additionally exclude levels whose `enddate` has passed, so expired purchases lock immediately while historical orders and earned certificates stay visible.
- **Purchase History tab:** in PMPro mode `[simple_lms_account]` renders the historical order ledger — order date and code, linked course titles, coupon used, amount paid, access expiration (purchase + 90 days), and an Active/Expired/Refunded badge — falling back to course cards when no orders exist.
- The sibling `simple-lms-migrator` plugin imports GF registration pricing as levels (deterministic name-matched course bindings with a repair pass), GF coupons as PMPro discount codes (including archived and historical-only codes), and per-student purchase history as `MemberOrder` records with coupon linkage and purchase-date-based 90-day membership reconciliation. See [docs/STATE.md](docs/STATE.md) for the batch confirmations and approval gates.

Provider switches (General tab): `verification_provider` (`gravity_forms` | `native_quiz`) and `certificate_provider` (`gravity_pdf` | `native_certificate`). Native providers stay dark until `enable_native_quizzes` / `enable_native_certificates` are enabled. `default_certificate_template_id` sets the site-wide certificate fallback and `certificate_pdf_enabled` toggles PDF generation (HTML fallback when off).

Staging reconnaissance observed Gravity PDF template `334` / `aalp-certificate`; reconcile that difference before rollout. See [docs/STATE.md](docs/STATE.md) for verified identifiers and approval gates.

## Architecture

- `includes/class-slms-post-types.php` registers native CPTs (courses, lessons, quizzes, certificate templates), taxonomy, meta, admin columns, binding meta boxes, and activation rewrite flushing.
- `includes/class-slms-relationships.php` stores ordered curricula and synchronized reverse lookups.
- `includes/class-slms-access.php` resolves native, WooCommerce, PMPro, or logged-in access.
- `includes/class-slms-progress.php` stores canonical completion and resolves course-context navigation.
- `includes/class-slms-providers.php` routes verification/certificate URLs between legacy and native engines (dual-read certificate resolution).
- `includes/class-slms-verification.php` is the verification facade; both providers converge on the unified `simple_lms_course_verified` contract.
- `includes/class-slms-quizzes.php` stores quiz configuration, grades submissions server-side, and keeps the immutable attempt audit log.
- `includes/class-slms-certificates.php` issues idempotent certificate records with frozen snapshots, renders scoped-Dompdf PDFs (HTML fallback), and serves owner-gated downloads.
- `includes/class-slms-gravity-forms.php` pre-populates and validates legacy verification, maps course URLs, and resolves conditional PDF configurations.
- `includes/class-slms-rest-api.php` exposes completion, curriculum, settings, quiz, and certificate endpoints.
- `includes/class-slms-shortcodes.php` renders course, account, certificate, quiz, and public verification views.
- `includes/class-slms-settings.php` owns the `simple_lms_settings` option with defaults, sanitization, and partial-merge saves.
- `includes/class-slms-admin.php` registers the SimpleLMS admin screen and enqueues the React bundle.
- `src/admin/CurriculumBuilder.jsx` provides search, attachment, removal, and ordering controls.
- `src/admin/QuizBuilder.jsx` provides question CRUD, type selection, correct-answer marking, reorder, and course assignment.

## REST API

Namespace: `/wp-json/simple-lms/v1/`

- `POST /complete` — records completion using `lesson_id` and optional `course_id`, then returns active-course progress and navigation.
- `GET /courses` — lists courses for the Curriculum Builder.
- `GET /lessons` — searches canonical lessons for the Curriculum Builder.
- `POST /courses/{id}/lessons` — saves an ordered curriculum.
- `GET /videos` — searches the Presto Player Media Hub for the lesson video picker.
- `GET /settings` — returns settings and system status for administrators.
- `POST /settings` — validates and saves administrator settings (partial merge).
- `GET /quizzes` — lists quizzes for the admin Quiz Builder.
- `GET /quizzes/{id}` — learner payload with correct-answer keys stripped; `?context=edit` returns the full editor payload for admins.
- `POST /quizzes/{id}` — creates (`id=0`) or updates quiz settings and questions (admin).
- `POST /quizzes/{id}/submit` — validates enrollment and lesson prerequisites, grades server-side, logs the attempt, and returns score/pass/certificate URL.
- `GET /certificates/{code}/download` — streams the certificate PDF (or HTML fallback) after an ownership or `manage_options` check.

Cookie-authenticated requests use the standard `X-WP-Nonce` header.

## Hooks

Actions:

- `simple_lms_lesson_completed`
- `simple_lms_course_completed`
- `simple_lms_course_verified` — legacy `(course_id, entry_id, user_id)` arguments plus a fourth provider-context array (`provider`, `reference_id`, `verified_at`, `user_id`, `course_id`)
- `simple_lms_course_lessons_updated`
- `simple_lms_user_enrolled`
- `simple_lms_user_unenrolled`
- `simple_lms_quiz_attempt_submitted`
- `simple_lms_certificate_issued`

Filters:

- `simple_lms_user_course_access`
- `simple_lms_user_can_access_course` (compatibility alias)
- `simple_lms_course_lesson_ids`
- `simple_lms_accessible_course_ids`
- `simple_lms_native_verification_url`
- `simple_lms_native_certificate_url`

The global helper `simple_lms_user_has_course_access( $user_id, $course_id )` wraps the configured access resolver.

## Shortcodes

- `[simple_lms_courses]` — course catalog and progress-aware calls to action.
- `[simple_lms_account]` — User Profile, Purchase History, and Certificates Earned tabs.
- `[simple_lms_certificates]` — the current student's earned certificates, aggregating native issuances and historical Gravity PDF records.
- `[simple_lms_quiz id="…"]` (or `course_id="…"`) — the native quiz runner for custom layouts; it also auto-places on single course pages when the native provider is active.
- `[simple_lms_verify_certificate]` — public certificate lookup by code (name, course, and issue date only).

Existing Beaver Builder account tabs can be retained by placing `[simple_lms_certificates]` in the certificate panel. Replace the full tab set with `[simple_lms_account]` only when a layout migration is approved.

## Migration and safety

The WP Complete/Pods content migrator is intentionally separate from this repository. It provides read-only analysis followed by three confirmed batches for content, relationships/product links, and learner progress. SimpleLMS does not activate, migrate, or deploy anything automatically, and shared-staging rollout remains a separate approval gate.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
