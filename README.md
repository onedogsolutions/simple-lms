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
- `_slms_cert_design` stores the visual certificate design (Base Certificate + State Overrides JSON, schema version `_slms_cert_schema_version = 1`); `_slms_credit_hours` on a course feeds `{course_credit_hours}`.
- `_slms_student_state` stores the learner's confirmed compliance state (normalized 2-letter code); `pmpro_bstate` is the fallback source when populated.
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

Staging reconnaissance (Phase 10A, 2026-12-01) verified that the live Gravity PDF setup is one shared `aalp-certificate` template with 11 conditional configs; the numeric IDs `324`/`334` are stale identifiers kept only as settings defaults. State overrides exist for **Texas and North Carolina** (Georgia and Minnesota receive the Base Certificate). The native builder output was verified side-by-side against live Gravity PDF samples on staging (verbatim compliance wording, uppercase recipient, Lora, single page), including a two-learner issuance E2E with owner-gated downloads and public verification. See [docs/STATE.md](docs/STATE.md) for the verified override matrix, approval gates, and sign-off.

### Visual Certificate Builder

Certificate templates are designed exclusively in **SimpleLMS → Certificates** (`src/admin/CertificateBuilder.jsx`, inside the Shadow DOM Tailwind bundle); the raw HTML editor was removed. The `slms_certificate` edit screen links straight into the builder.

- **Base Certificate + State Overrides:** every recipient receives the Base Certificate unless their normalized state matches a `state_text` override (e.g. the Texas / North Carolina compliance lines) or a per-block `states` filter. An empty `base_text` renders no markup and no vertical gap.
- **Zero code:** ordered block cards (image, heading, recipient name, state verbiage, text, signature row, footer) with click-to-insert merge-tag chips, bold/italic markers, alignment, font sizes, WP Media Library pickers, and a 1–3 column signature row.
- **Live preview:** a State & Course switcher with an active-variant pill (`Base Certificate (MN)` vs `Texas (TX) Override`), instant HTML preview of the unsaved draft, and a **Render Exact PDF** button that renders a watermarked `PREVIEW` PDF through the scoped Dompdf engine.
- **Frozen issuance:** at `simple_lms_course_verified`, `SLMS_Certificates::issue()` freezes the design, resolved context (including the learner's state), and compiled HTML into the record — later template edits never alter issued certificates.
- **State confirmation:** the native quiz runner shows a pre-filled state dropdown (saved via `POST /me/state` to `_slms_student_state`) so learners confirm their compliance state before issuance. `SLMS_Certificate_Renderer::normalize_state()` maps full names and case variants (`"Georgia"`, `"ga"` → `GA`) and rejects unknown values.
- **Fonts:** bundled DejaVu families plus any `.ttf` files dropped into `assets/fonts/` (registered with Dompdf automatically).

## Architecture

- `includes/class-slms-post-types.php` registers native CPTs (courses, lessons, quizzes, certificate templates), taxonomy, meta, admin columns, binding meta boxes, and activation rewrite flushing.
- `includes/class-slms-relationships.php` stores ordered curricula and synchronized reverse lookups.
- `includes/class-slms-access.php` resolves native, WooCommerce, PMPro, or logged-in access.
- `includes/class-slms-progress.php` stores canonical completion and resolves course-context navigation.
- `includes/class-slms-providers.php` routes verification/certificate URLs between legacy and native engines (dual-read certificate resolution).
- `includes/class-slms-verification.php` is the verification facade; both providers converge on the unified `simple_lms_course_verified` contract.
- `includes/class-slms-quizzes.php` stores quiz configuration, grades submissions server-side, and keeps the immutable attempt audit log.
- `includes/class-slms-certificates.php` issues idempotent certificate records with frozen design/context/HTML snapshots, renders scoped-Dompdf PDFs (HTML fallback), and serves owner-gated downloads.
- `includes/class-slms-certificate-renderer.php` owns the `_slms_cert_design` schema, state normalization, merge-tag context resolution, starter presets (including the verified Laser Aesthetics layouts), and the Dompdf-safe CSS 2.1 compiler with a matched-override trace.
- `includes/class-slms-gravity-forms.php` pre-populates and validates legacy verification, maps course URLs, and resolves conditional PDF configurations.
- `includes/class-slms-pmpro.php` binds PMPro membership levels to courses, resolves dynamic access, mirrors checkout into native enrollment, and keeps purchase/enrollment email owned by PMPro.
- `includes/class-slms-notifications.php` sends the Course Completed Confirmation email when a native certificate is issued, with the frozen-snapshot certificate PDF rendered to a protected temp file and attached; merge tags, Bcc admin copies, and the `simple_lms_send_completion_email` / `simple_lms_completion_email_args` / `simple_lms_completion_email_filename` filters control delivery. Commerce email is never sent here.
- `includes/class-slms-rest-api.php` exposes completion, curriculum, settings, quiz, certificate builder/preview, and learner state endpoints.
- `includes/class-slms-shortcodes.php` renders course, account, certificate, quiz, and public verification views.
- `includes/class-slms-settings.php` owns the `simple_lms_settings` option with defaults, sanitization, and partial-merge saves.
- `includes/class-slms-admin.php` registers the SimpleLMS admin screen and enqueues the React bundle.
- `src/admin/CurriculumBuilder.jsx` provides search, attachment, removal, and ordering controls.
- `src/admin/QuizBuilder.jsx` provides question CRUD, type selection, correct-answer marking, reorder, and course assignment.
- `src/admin/CertificateBuilder.jsx` provides the split-pane visual certificate workspace: page & style controls, block/state-override cards, course bindings, and the live HTML/PDF preview with a state switcher.
- `src/admin/CompletionEmailCard.jsx` provides the Completion Email settings card: enable/attach toggles, From Name, Reply-To, and Admin BCC inputs, subject/body editors with click-to-insert merge-tag chips, and an inline Send Test Email bar (recipient, course, state, sample-PDF toggle) with instant feedback.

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
- `GET /certificates` — lists certificate templates with course bindings, site-default flag, and state-override counts (admin).
- `GET /certificates/{id}` — returns the design plus builder metadata: merge tags, US states, fonts, published courses, and starter presets; `id=0` returns a new-draft payload (admin).
- `POST /certificates/{id}` — creates (`id=0`) or updates a template, sanitizes the design, and syncs course bindings and the site default (admin).
- `POST /certificates/{id}/preview` — previews an unsaved `design` with a simulated `preview_context` (`course_id`, `student_state`, `student_name`, `completion_date`); `?format=html` returns `{html, matched_state, matched_overrides}`, `?format=pdf` returns a watermarked PDF as base64 (admin).
- `POST /me/state` — confirms or corrects the logged-in learner's compliance state (normalized and saved to `_slms_student_state`).
- `POST /notifications/test` — sends a real completion-email test to `recipient_email` for a chosen `course_id` and optional `student_state`, using unsaved draft `subject` / `body` / `attach_pdf`; renders a watermarked sample PDF through the certificate renderer, cleans up the temp file, and returns `{sent, attached_pdf, matched_state}` (admin only).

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

Retiring Gravity Form 5's completion notification: the native certificate engine fires `simple_lms_certificate_issued` only when a record is newly created, and `SLMS_Notifications` turns that into exactly one Course Completed Confirmation email with the certificate PDF attached (filename `{First}-{Last}-{Course}-{F jS, Y}-{code8}.pdf`, mirroring the Gravity PDF filename pattern verified on staging, with an 8-character code suffix for temp-file uniqueness). Commerce and enrollment email stays owned by the active checkout layer (PMPro, WooCommerce), so switching `certificate_provider` to `native_certificate` and disabling the Form 5 completion notification hands certificate delivery to SimpleLMS with zero overlap and no double-send. Bulk imports and silent admin actions suppress mail via `apply_filters( 'simple_lms_send_completion_email', false, … )` instead of disabling the setting.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
