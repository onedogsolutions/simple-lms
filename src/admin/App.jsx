import { useEffect, useMemo, useRef, useState } from 'react';
import CurriculumBuilder from './CurriculumBuilder.jsx';
import QuizBuilder from './QuizBuilder.jsx';
import CertificateBuilder from './CertificateBuilder.jsx';
import CompletionEmailCard from './CompletionEmailCard.jsx';

const TABS = ['general', 'integrations', 'advanced'];

const TAB_FIELDS = {
  general: [
    'account_page_id', 'access_method', 'verification_provider', 'certificate_provider',
    'enable_native_quizzes', 'enable_native_certificates', 'default_certificate_template_id',
  ],
  integrations: [
    'presto_video_placement', 'presto_auto_complete', 'tracking_enabled',
    'verification_page_id', 'verification_form_id', 'pdf_template_id', 'certificate_pdf_enabled',
    'pmpro_sync_native_enrollment', 'pmpro_show_course_links_on_confirmation',
    'pmpro_allow_manual_enrollment_override', 'pmpro_default_checkout_cta_label',
    'completion_email_enabled', 'completion_email_attach_pdf', 'completion_email_subject',
    'completion_email_body', 'completion_email_bcc', 'completion_email_from_name', 'completion_email_reply_to',
  ],
  advanced: [
    'enable_legacy_cpt_override', 'course_post_type', 'lesson_post_type',
    'presto_event', 'course_field_id', 'pdf_template_slug', 'course_title_field_id',
    'user_name_field_id', 'user_name_first_field_id', 'user_name_last_field_id',
    'user_email_field_id', 'state_field_id', 'completion_date_field_id',
    'woocommerce_course_meta', 'pmpro_course_meta',
    'completed_lessons_meta', 'completed_courses_meta', 'verified_courses_meta',
  ],
};

const inputClass = 'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 outline-none focus:border-[#011638] focus:ring-2 focus:ring-[#b7c3f3]';

function Field({ label, hint, children }) {
  return (
    <label className="block space-y-2">
      <span className="text-sm font-medium text-slate-700">{label}</span>
      {children}
      {hint && <span className="block text-xs text-slate-500">{hint}</span>}
    </label>
  );
}

function TextInput({ value, onChange, type = 'text' }) {
  return (
    <input
      type={type}
      value={value ?? ''}
      onChange={(event) => onChange(type === 'number' ? Number(event.target.value) : event.target.value)}
      className={inputClass}
    />
  );
}

function SelectInput({ value, onChange, options }) {
  return (
    <select value={value ?? ''} onChange={(event) => onChange(event.target.value)} className={inputClass}>
      {options.map((option) => (
        <option key={option.value} value={option.value} disabled={option.disabled}>
          {option.label}
        </option>
      ))}
    </select>
  );
}

function Toggle({ label, hint, checked, onChange }) {
  return (
    <label className="flex items-start gap-3 rounded-xl border border-slate-200 bg-white p-4">
      <input
        type="checkbox"
        checked={Boolean(checked)}
        onChange={(event) => onChange(event.target.checked)}
        className="mt-1 h-4 w-4 accent-[#011638]"
      />
      <span>
        <span className="block text-sm font-medium text-slate-700">{label}</span>
        {hint && <span className="mt-1 block text-xs text-slate-500">{hint}</span>}
      </span>
    </label>
  );
}

function SearchSelect({ value, options, onChange, placeholder, allowManual = false }) {
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState('');
  const rootRef = useRef(null);

  useEffect(() => {
    if (!open) return undefined;
    function onDocumentClick(event) {
      // Shadow DOM retargets the event to the host, so check the composed path.
      const path = event.composedPath();
      if (rootRef.current && !path.includes(rootRef.current)) setOpen(false);
    }
    document.addEventListener('click', onDocumentClick);
    return () => document.removeEventListener('click', onDocumentClick);
  }, [open]);

  const selected = options.find((option) => Number(option.id) === Number(value));
  const filtered = options.filter((option) => option.title.toLowerCase().includes(query.trim().toLowerCase()));

  return (
    <div ref={rootRef} className="relative">
      <button type="button" onClick={() => setOpen((current) => !current)} className={`${inputClass} text-left`}>
        {selected ? `${selected.title} (#${selected.id})` : (Number(value) > 0 ? `ID ${value}` : placeholder)}
      </button>
      {open && (
        <div className="absolute z-20 mt-1 w-full rounded-lg border border-slate-200 bg-white shadow-lg">
          <input
            autoFocus
            value={query}
            onChange={(event) => setQuery(event.target.value)}
            placeholder="Search…"
            className="w-full border-b border-slate-100 px-3 py-2 text-sm outline-none"
          />
          <ul className="max-h-48 overflow-auto">
            {filtered.map((option) => (
              <li key={option.id}>
                <button
                  type="button"
                  onClick={() => { onChange(Number(option.id)); setOpen(false); setQuery(''); }}
                  className="block w-full px-3 py-2 text-left text-sm text-slate-700 hover:bg-slate-50"
                >
                  {option.title} <span className="text-slate-400">#{option.id}</span>
                </button>
              </li>
            ))}
            {filtered.length === 0 && <li className="px-3 py-2 text-sm text-slate-500">No matches.</li>}
          </ul>
          {allowManual && (
            <div className="flex items-center gap-2 border-t border-slate-100 p-2">
              <span className="text-xs text-slate-500">Manual ID</span>
              <input
                type="number"
                defaultValue={Number(value) || ''}
                onKeyDown={(event) => {
                  if (event.key === 'Enter') {
                    event.preventDefault();
                    onChange(Number(event.currentTarget.value) || 0);
                    setOpen(false);
                  }
                }}
                className="w-24 rounded border border-slate-300 px-2 py-1 text-sm"
              />
              <span className="text-xs text-slate-400">Press Enter to apply</span>
            </div>
          )}
        </div>
      )}
    </div>
  );
}

function Card({ title, badge, children }) {
  return (
    <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-lg font-semibold text-[#011638]">{title}</h2>
        {badge}
      </div>
      <div className="mt-5 space-y-5">{children}</div>
    </section>
  );
}

function StatusBadge({ active, activeLabel = 'Active', inactiveLabel = 'Not Installed' }) {
  return (
    <span className={`rounded-full px-3 py-1 text-xs font-semibold ${active ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200' : 'bg-slate-100 text-slate-500 ring-1 ring-slate-200'}`}>
      {active ? activeLabel : inactiveLabel}
    </span>
  );
}

function SystemStatus({ system }) {
  if (!system) return null;
  const rows = [
    ['WordPress', system.wordpress_version],
    ['PHP', system.php_version],
    ['SimpleLMS', system.plugin_version],
    ['Configured', system.configured ? 'Yes' : 'No'],
    ['Course post type', system.course_post_type],
    ['Lesson post type', system.lesson_post_type],
    ['Enrollment meta', system.enrollment_meta],
    ['Video player', system.presto_player || 'Not detected'],
    ['Gravity Forms', system.gravity_forms || 'Not detected'],
    ['Gravity PDF', system.gravity_pdf ? 'Active' : 'Not detected'],
    ['WooCommerce', system.woocommerce ? 'Active' : 'Not detected'],
    ['PMPro', system.pmpro ? 'Active' : 'Not detected'],
    ['REST namespace', system.namespace],
  ];

  return (
    <Card title="System status">
      <dl className="divide-y divide-slate-100">
        {rows.map(([label, value]) => (
          <div key={label} className="grid gap-1 py-3 sm:grid-cols-3">
            <dt className="text-sm font-medium text-slate-500">{label}</dt>
            <dd className="text-sm text-slate-900 sm:col-span-2">{String(value)}</dd>
          </div>
        ))}
      </dl>
    </Card>
  );
}

function tabFromHash() {
  const hash = window.location.hash.replace('#', '');
  if (hash === 'curriculum' || hash === 'quizzes' || hash === 'certificates') return hash;
  if (TABS.includes(hash)) return hash;
  return window.simpleLMSAdmin?.page === 'simple-lms-certificates' ? 'certificates' : 'general';
}

function PMProCard({ system, meta, formState, updateField }) {
  const active = Boolean(system?.pmpro_active ?? system?.pmpro);
  const levels = meta?.pmpro_levels || [];
  const linkedLevels = levels.filter((level) => (level.course_ids || []).length > 0);
  const singleSelectBound = linkedLevels.filter((level) => !level.group || Number(level.group.allow_multiple_selections) !== 1);

  return (
    <Card
      title="Paid Memberships Pro"
      badge={<StatusBadge active={active} activeLabel={system?.pmpro_version ? `Active · v${system.pmpro_version}` : 'Active'} />}
    >
      {!active ? (
        <p className="text-sm text-slate-500">PMPro is not active. Install Paid Memberships Pro 3.x to sell course access through membership levels.</p>
      ) : (
        <>
          <div className="flex flex-wrap gap-3 text-xs text-slate-600">
            <span className="rounded-full bg-slate-100 px-3 py-1.5 ring-1 ring-slate-200">{system?.pmpro_level_count ?? levels.length} levels</span>
            <span className="rounded-full bg-slate-100 px-3 py-1.5 ring-1 ring-slate-200">{linkedLevels.length} linked to courses</span>
            <span className={`rounded-full px-3 py-1.5 ring-1 ${system?.pmpro_multi_select_group_ready ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-amber-50 text-amber-800 ring-amber-200'}`}>
              {system?.pmpro_multi_select_group_ready ? 'Multi-select group ready' : 'No multi-select group'}
            </span>
          </div>
          {singleSelectBound.length > 0 && (
            <div role="alert" className="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
              <strong className="font-semibold">Single-selection level group.</strong>{' '}
              {singleSelectBound.length} course-bound level{singleSelectBound.length > 1 ? 's are' : ' is'} not in a multi-select group
              ({singleSelectBound.map((level) => level.name || `#${level.id}`).join(', ')}).
              Buying a second course would cancel the first membership. Move course levels into a group with “Allow multiple selections”.
            </div>
          )}
          {linkedLevels.length > 0 && (
            <ul className="divide-y divide-slate-100 rounded-xl border border-slate-200">
              {linkedLevels.map((level) => (
                <li key={level.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                  <span className="font-medium text-slate-800">{level.name || `Level #${level.id}`}</span>
                  <span className="text-xs text-slate-500">
                    {Number(level.initial_payment).toFixed(2)} USD · {level.course_ids.length} course{level.course_ids.length > 1 ? 's' : ''}
                    {level.group ? ` · ${level.group.name}` : ' · no group'}
                  </span>
                </li>
              ))}
            </ul>
          )}
          <div className="grid gap-4 md:grid-cols-2">
            <Toggle
              label="Mirror checkout into native enrollment"
              hint="Off (recommended): access stays dynamic via live PMPro status, so expirations and cancellations revoke access automatically."
              checked={formState.pmpro_sync_native_enrollment}
              onChange={(value) => updateField('pmpro_sync_native_enrollment', value)}
            />
            <Toggle
              label="Course links on confirmation"
              hint="Append Start Your Course buttons to the PMPro checkout confirmation page."
              checked={formState.pmpro_show_course_links_on_confirmation}
              onChange={(value) => updateField('pmpro_show_course_links_on_confirmation', value)}
            />
            <Toggle
              label="Allow manual enrollment overrides"
              hint="Admins can grant comp access through native enrollment even while PMPro drives access."
              checked={formState.pmpro_allow_manual_enrollment_override}
              onChange={(value) => updateField('pmpro_allow_manual_enrollment_override', value)}
            />
            <Field label="Checkout CTA Label" hint="Button text on locked course cards that link to PMPro checkout.">
              <TextInput value={formState.pmpro_default_checkout_cta_label} onChange={(value) => updateField('pmpro_default_checkout_cta_label', value)} />
            </Field>
          </div>
          <p className="text-xs text-slate-500">Membership level meta key: <code className="rounded bg-slate-100 px-1.5 py-0.5">{formState.pmpro_course_meta}</code></p>
        </>
      )}
    </Card>
  );
}

export default function App() {
  const [activeTab, setActiveTab] = useState(tabFromHash);
  const [formState, setFormState] = useState(null);
  const [system, setSystem] = useState(null);
  const [meta, setMeta] = useState(null);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [message, setMessage] = useState('');
  const savedRef = useRef({});

  useEffect(() => {
    function onHashChange() {
      setActiveTab(tabFromHash());
    }
    window.addEventListener('hashchange', onHashChange);
    return () => window.removeEventListener('hashchange', onHashChange);
  }, []);

  useEffect(() => {
    const controller = new AbortController();
    fetch(`${window.simpleLMSAdmin.restUrl}/settings`, {
      credentials: 'same-origin',
      headers: { 'X-WP-Nonce': window.simpleLMSAdmin.nonce },
      signal: controller.signal,
    })
      .then(async (response) => {
        const payload = await response.json();
        if (!response.ok) throw new Error(payload.message || 'Settings could not be loaded.');
        setFormState(payload.settings);
        savedRef.current = payload.settings;
        setSystem(payload.system || payload.status);
        setMeta(payload.meta || null);
      })
      .catch((error) => {
        if (error.name !== 'AbortError') setMessage(error.message);
      })
      .finally(() => setLoading(false));
    return () => controller.abort();
  }, []);

  function switchTab(tab) {
    setActiveTab(tab);
    window.history.replaceState(null, '', `#${tab}`);
  }

  function updateField(key, value) {
    setFormState((current) => ({ ...current, [key]: value }));
    setMessage('');
  }

  const dirtyTabs = useMemo(() => {
    if (!formState) return {};
    const dirty = {};
    for (const tab of TABS) {
      dirty[tab] = TAB_FIELDS[tab].some((key) => String(formState[key] ?? '') !== String(savedRef.current[key] ?? ''));
    }
    return dirty;
  }, [formState]);

  async function saveSettings(event) {
    event.preventDefault();
    setSaving(true);
    setMessage('');
    try {
      const response = await fetch(`${window.simpleLMSAdmin.restUrl}/settings`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': window.simpleLMSAdmin.nonce,
        },
        body: JSON.stringify(formState),
      });
      const payload = await response.json();
      if (!response.ok) throw new Error(payload.message || 'Settings could not be saved.');
      setFormState(payload.settings);
      savedRef.current = payload.settings;
      setSystem(payload.system || payload.status);
      setMeta(payload.meta || null);
      setMessage('Settings saved.');
    } catch (error) {
      setMessage(error.message);
    } finally {
      setSaving(false);
    }
  }

  if (loading) {
    return <div className="p-6 text-sm text-slate-500">Loading SimpleLMS…</div>;
  }

  const pages = meta?.pages || [];
  const forms = meta?.forms || [];
  const templatePosts = meta?.pdf_template_posts || [];
  const legacyGravityActive = Boolean(system?.gravity_forms || system?.gravity_pdf);
  const overrideUnlocked = Boolean(formState?.enable_legacy_cpt_override);

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-end justify-between gap-4">
        <div>
          <p className="text-xs font-semibold uppercase tracking-[0.18em] text-[#ec2991]">Native WordPress LMS</p>
          <h1 className="mt-1 text-2xl font-semibold text-[#011638]">Settings</h1>
        </div>
        <div className="flex gap-2 rounded-xl bg-white p-1 shadow-sm ring-1 ring-slate-200">
          <button
            type="button"
            onClick={() => switchTab('general')}
            aria-pressed={activeTab !== 'curriculum' && activeTab !== 'quizzes' && activeTab !== 'certificates'}
            className={`rounded-lg px-4 py-2 text-sm font-medium ${activeTab !== 'curriculum' && activeTab !== 'quizzes' && activeTab !== 'certificates' ? 'bg-[#011638] text-[#b7c3f3]' : 'text-slate-600 hover:bg-slate-50'}`}
          >
            Settings
          </button>
          <button
            type="button"
            onClick={() => switchTab('curriculum')}
            aria-pressed={activeTab === 'curriculum'}
            className={`rounded-lg px-4 py-2 text-sm font-medium ${activeTab === 'curriculum' ? 'bg-[#011638] text-[#b7c3f3]' : 'text-slate-600 hover:bg-slate-50'}`}
          >
            Curriculum Builder
          </button>
          <button
            type="button"
            onClick={() => switchTab('quizzes')}
            aria-pressed={activeTab === 'quizzes'}
            className={`rounded-lg px-4 py-2 text-sm font-medium ${activeTab === 'quizzes' ? 'bg-[#011638] text-[#b7c3f3]' : 'text-slate-600 hover:bg-slate-50'}`}
          >
            Quiz Builder
          </button>
          <button
            type="button"
            onClick={() => switchTab('certificates')}
            aria-pressed={activeTab === 'certificates'}
            className={`rounded-lg px-4 py-2 text-sm font-medium ${activeTab === 'certificates' ? 'bg-[#011638] text-[#b7c3f3]' : 'text-slate-600 hover:bg-slate-50'}`}
          >
            Certificates
          </button>
        </div>
      </header>

      {message && (
        <div role="status" className="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700">
          {message}
        </div>
      )}

      {activeTab === 'curriculum' ? (
        <CurriculumBuilder />
      ) : activeTab === 'quizzes' ? (
        <QuizBuilder />
      ) : activeTab === 'certificates' ? (
        <CertificateBuilder />
      ) : formState ? (
        <form onSubmit={saveSettings} className="space-y-6">
          <nav className="flex gap-2 rounded-xl bg-white p-1 shadow-sm ring-1 ring-slate-200" aria-label="Settings sections">
            {TABS.map((tab) => (
              <button
                key={tab}
                type="button"
                onClick={() => switchTab(tab)}
                aria-pressed={activeTab === tab}
                className={`flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-medium capitalize ${activeTab === tab ? 'bg-[#011638] text-[#b7c3f3]' : 'text-slate-600 hover:bg-slate-50'}`}
              >
                {tab}
                {dirtyTabs[tab] && <span className="h-2 w-2 rounded-full bg-[#ec2991]" aria-label="Unsaved changes" />}
              </button>
            ))}
          </nav>

          {activeTab === 'general' && (
            <div className="space-y-6">
              <Card title="General">
                <div className="grid gap-5 md:grid-cols-2">
                  <Field label="Student Account Page" hint="Where learners manage their profile and certificates.">
                    <SearchSelect
                      value={formState.account_page_id}
                      options={pages}
                      onChange={(value) => updateField('account_page_id', value)}
                      placeholder="Select a page…"
                    />
                  </Field>
                  <Field label="Access Control Mode" hint="How course access is granted to learners.">
                    <SelectInput
                      value={formState.access_method}
                      onChange={(value) => updateField('access_method', value)}
                      options={[
                        { value: 'native', label: 'Native enrollment' },
                        { value: 'woocommerce', label: 'WooCommerce purchases' },
                        { value: 'pmpro', label: 'PMPro membership levels' },
                        { value: 'logged_in', label: 'Any logged-in user' },
                      ]}
                    />
                  </Field>
                  <Field label="Course Verification Mode" hint="Native quizzes grade server-side and log every attempt.">
                    <SelectInput
                      value={formState.verification_provider}
                      onChange={(value) => updateField('verification_provider', value)}
                      options={[
                        { value: 'gravity_forms', label: 'Gravity Forms (legacy)' },
                        { value: 'native_quiz', label: 'Native Quiz', disabled: !formState.enable_native_quizzes },
                      ]}
                    />
                  </Field>
                  <Field label="Certificate Engine" hint="Native certificates issue idempotent records with frozen snapshots.">
                    <SelectInput
                      value={formState.certificate_provider}
                      onChange={(value) => updateField('certificate_provider', value)}
                      options={[
                        { value: 'gravity_pdf', label: 'Gravity PDF (legacy)' },
                        { value: 'native_certificate', label: 'Native Certificate', disabled: !formState.enable_native_certificates },
                      ]}
                    />
                  </Field>
                </div>
                <div className="grid gap-4 md:grid-cols-2">
                  <Toggle
                    label="Enable native quizzes"
                    hint="Allows the Native Quiz verification provider and the quiz runner on courses."
                    checked={formState.enable_native_quizzes}
                    onChange={(value) => updateField('enable_native_quizzes', value)}
                  />
                  <Toggle
                    label="Enable native certificates"
                    hint="Allows the Native Certificate engine; historical Gravity PDF certificates stay visible."
                    checked={formState.enable_native_certificates}
                    onChange={(value) => updateField('enable_native_certificates', value)}
                  />
                </div>
                {formState.enable_native_certificates && (
                  <Field label="Default Certificate Template" hint="Fallback template when a course has no assigned certificate template.">
                    <SearchSelect
                      value={formState.default_certificate_template_id}
                      options={meta?.certificate_templates || []}
                      onChange={(value) => updateField('default_certificate_template_id', value)}
                      placeholder="Built-in layout"
                      allowManual
                    />
                  </Field>
                )}
              </Card>
            </div>
          )}

          {activeTab === 'integrations' && (
            <div className="space-y-6">
              <Card
                title="Video Player"
                badge={<StatusBadge active={Boolean(system?.presto_player)} activeLabel={system?.presto_player ? `Active · v${system.presto_player}` : 'Active'} />}
              >
                <div className="grid gap-5 md:grid-cols-2">
                  <Field label="Video Placement" hint="Where the assigned video renders on a lesson.">
                    <SelectInput
                      value={formState.presto_video_placement}
                      onChange={(value) => updateField('presto_video_placement', value)}
                      options={[
                        { value: 'above', label: 'Above lesson content' },
                        { value: 'below', label: 'Below lesson content' },
                        { value: 'manual', label: 'Manual (no auto-injection)' },
                      ]}
                    />
                  </Field>
                  <div className="space-y-4">
                    <Toggle
                      label="Auto-complete on video end"
                      hint="Marks the lesson complete when the configured completion event fires."
                      checked={formState.presto_auto_complete}
                      onChange={(value) => updateField('presto_auto_complete', value)}
                    />
                    <Toggle
                      label="Enable completion tracking"
                      hint="Loads the frontend progress tracker on lesson pages."
                      checked={formState.tracking_enabled}
                      onChange={(value) => updateField('tracking_enabled', value)}
                    />
                  </div>
                </div>
              </Card>

              {legacyGravityActive ? (
                <Card
                  title="Gravity Forms & Gravity PDF"
                  badge={<StatusBadge active activeLabel={system?.gravity_forms ? `GF v${system.gravity_forms}${system?.gravity_pdf ? ' · PDF active' : ''}` : 'Gravity PDF active'} />}
                >
                  {meta?.gravity_pdf_mismatch && (
                    <div role="alert" className="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                      <strong className="font-semibold">Certificate template mismatch.</strong>{' '}
                      {(meta.gravity_pdf_mismatch_reasons || []).includes('template_post_missing') && 'The saved Gravity PDF template post ID does not exist on this site. '}
                      {(meta.gravity_pdf_mismatch_reasons || []).includes('slug_not_in_active_configs') && 'The saved template slug is not used by any active PDF configuration on the verification form. '}
                      Check the template ID and slug against the live Gravity PDF settings before issuing certificates.
                    </div>
                  )}
                  <div className="grid gap-5 md:grid-cols-2">
                    <Field label="Verification Page" hint="Page that hosts the certificate verification form.">
                      <SearchSelect
                        value={formState.verification_page_id}
                        options={pages}
                        onChange={(value) => updateField('verification_page_id', value)}
                        placeholder="Select a page…"
                      />
                    </Field>
                    <Field label="Verification Form" hint="Gravity Form that records course verification.">
                      <SearchSelect
                        value={formState.verification_form_id}
                        options={forms}
                        onChange={(value) => updateField('verification_form_id', value)}
                        placeholder="Select a form…"
                        allowManual
                      />
                    </Field>
                    <Field label="Certificate PDF Template" hint="Template post used for certificate generation.">
                      <SearchSelect
                        value={formState.pdf_template_id}
                        options={templatePosts}
                        onChange={(value) => updateField('pdf_template_id', value)}
                        placeholder="Select a template…"
                        allowManual
                      />
                    </Field>
                  </div>
                </Card>
              ) : (
                <Card title="Gravity Forms & Gravity PDF" badge={<StatusBadge active={false} inactiveLabel="Not detected" />}>
                  <p className="text-sm text-slate-500">Legacy Gravity integrations are not active. The fields below stay available for sites that still use them.</p>
                </Card>
              )}

              <Toggle
                label="Native certificate PDF generation"
                hint="When disabled or unavailable, native certificates fall back to an HTML print preview."
                checked={formState.certificate_pdf_enabled}
                onChange={(value) => updateField('certificate_pdf_enabled', value)}
              />

              <Card title="WooCommerce">
                <div className="rounded-xl border border-slate-200 p-4">
                  <div className="flex items-center justify-between gap-3">
                    <span className="text-sm font-medium text-slate-700">WooCommerce adapter</span>
                    <StatusBadge active={Boolean(system?.woocommerce)} />
                  </div>
                  <p className="mt-2 text-xs text-slate-500">Product / variation meta key: <code className="rounded bg-slate-100 px-1.5 py-0.5">{formState.woocommerce_course_meta}</code></p>
                </div>
              </Card>

              <PMProCard system={system} meta={meta} formState={formState} updateField={updateField} />

              <CompletionEmailCard formState={formState} updateField={updateField} />
            </div>
          )}

          {activeTab === 'advanced' && (
            <div className="space-y-6">
              <Card title="Legacy CPT Mapping">
                {overrideUnlocked && (
                  <div role="alert" className="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    <strong className="font-semibold">Override unlocked.</strong> Custom post type slugs are editable. Only change these for legacy migrations; the native schema expects <code>slms_course</code> and <code>slms_lesson</code>.
                  </div>
                )}
                <Toggle
                  label="Unlock legacy CPT override"
                  hint="Locked by default. Enables editing of the course and lesson post type slugs."
                  checked={formState.enable_legacy_cpt_override}
                  onChange={(value) => updateField('enable_legacy_cpt_override', value)}
                />
                <div className="grid gap-5 md:grid-cols-2">
                  <Field label="Course Post Type">
                    {overrideUnlocked ? (
                      <TextInput value={formState.course_post_type} onChange={(value) => updateField('course_post_type', value)} />
                    ) : (
                      <span className="inline-block rounded-full bg-slate-100 px-3 py-1.5 text-sm font-medium text-slate-600 ring-1 ring-slate-200">{formState.course_post_type}</span>
                    )}
                  </Field>
                  <Field label="Lesson Post Type">
                    {overrideUnlocked ? (
                      <TextInput value={formState.lesson_post_type} onChange={(value) => updateField('lesson_post_type', value)} />
                    ) : (
                      <span className="inline-block rounded-full bg-slate-100 px-3 py-1.5 text-sm font-medium text-slate-600 ring-1 ring-slate-200">{formState.lesson_post_type}</span>
                    )}
                  </Field>
                </div>
              </Card>

              <Card title="Technical Plumbing">
                <div className="grid gap-5 md:grid-cols-2">
                  <Field label="Video Completion Event" hint="DOM event emitted by the player when a video ends.">
                    <TextInput value={formState.presto_event} onChange={(value) => updateField('presto_event', value)} />
                  </Field>
                  <Field label="Course URL Field ID" hint="Gravity Forms field that carries the course URL.">
                    <TextInput value={formState.course_field_id} onChange={(value) => updateField('course_field_id', value)} />
                  </Field>
                  <Field label="Gravity PDF Template Slug">
                    <TextInput value={formState.pdf_template_slug} onChange={(value) => updateField('pdf_template_slug', value)} />
                  </Field>
                  <Field label="Course Title Field ID">
                    <TextInput value={formState.course_title_field_id} onChange={(value) => updateField('course_title_field_id', value)} />
                  </Field>
                  <Field label="Name Field ID">
                    <TextInput value={formState.user_name_field_id} onChange={(value) => updateField('user_name_field_id', value)} />
                  </Field>
                  <Field label="First Name Input ID">
                    <TextInput value={formState.user_name_first_field_id} onChange={(value) => updateField('user_name_first_field_id', value)} />
                  </Field>
                  <Field label="Last Name Input ID">
                    <TextInput value={formState.user_name_last_field_id} onChange={(value) => updateField('user_name_last_field_id', value)} />
                  </Field>
                  <Field label="Email Field ID">
                    <TextInput value={formState.user_email_field_id} onChange={(value) => updateField('user_email_field_id', value)} />
                  </Field>
                  <Field label="State Field ID">
                    <TextInput value={formState.state_field_id} onChange={(value) => updateField('state_field_id', value)} />
                  </Field>
                  <Field label="Completion Date Field ID">
                    <TextInput value={formState.completion_date_field_id} onChange={(value) => updateField('completion_date_field_id', value)} />
                  </Field>
                  <Field label="WooCommerce Course Meta Key">
                    <TextInput value={formState.woocommerce_course_meta} onChange={(value) => updateField('woocommerce_course_meta', value)} />
                  </Field>
                  <Field label="PMPro Course Meta Key">
                    <TextInput value={formState.pmpro_course_meta} onChange={(value) => updateField('pmpro_course_meta', value)} />
                  </Field>
                  <Field label="Completed Lessons Meta Key">
                    <TextInput value={formState.completed_lessons_meta} onChange={(value) => updateField('completed_lessons_meta', value)} />
                  </Field>
                  <Field label="Completed Courses Meta Key">
                    <TextInput value={formState.completed_courses_meta} onChange={(value) => updateField('completed_courses_meta', value)} />
                  </Field>
                  <Field label="Verified Courses Meta Key">
                    <TextInput value={formState.verified_courses_meta} onChange={(value) => updateField('verified_courses_meta', value)} />
                  </Field>
                </div>
              </Card>

              <SystemStatus system={system} />
            </div>
          )}

          <div className="flex items-center gap-4">
            <button
              type="submit"
              disabled={saving}
              className="rounded-lg bg-[#011638] px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-60"
            >
              {saving ? 'Saving…' : 'Save Settings'}
            </button>
            <span className="text-xs text-slate-500">Stored in simple_lms_settings · saving one tab preserves the others</span>
          </div>
        </form>
      ) : (
        <div className="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
          Settings are unavailable. Reload the page to try again.
        </div>
      )}
    </div>
  );
}