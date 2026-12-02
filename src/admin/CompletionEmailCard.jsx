import { useEffect, useRef, useState } from 'react';

const inputClass =
  'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 outline-none focus:border-[#011638] focus:ring-2 focus:ring-[#b7c3f3]';

// Merge tags the body/subject templates support, resolved server-side from the
// frozen certificate record (see SLMS_Notifications::merge_context()).
const MERGE_TAGS = [
  { token: '{student_name}', label: 'Student Name' },
  { token: '{student_first_name}', label: 'First Name' },
  { token: '{student_email}', label: 'Student Email' },
  { token: '{student_state}', label: 'Student State' },
  { token: '{course_title}', label: 'Course Title' },
  { token: '{course_credit_hours}', label: 'Credit Hours' },
  { token: '{completion_date}', label: 'Completion Date' },
  { token: '{certificate_code}', label: 'Certificate Code' },
  { token: '{certificate_download_url}', label: 'Download Link' },
  { token: '{verify_url}', label: 'Verify URL' },
  { token: '{site_name}', label: 'Site Name' },
];

// US states + DC, matching SLMS_Certificate_Renderer::states().
const STATES = [
  'AL', 'AK', 'AZ', 'AR', 'CA', 'CO', 'CT', 'DE', 'DC', 'FL', 'GA', 'HI', 'ID', 'IL', 'IN', 'IA',
  'KS', 'KY', 'LA', 'ME', 'MD', 'MA', 'MI', 'MN', 'MS', 'MO', 'MT', 'NE', 'NV', 'NH', 'NJ', 'NM',
  'NY', 'NC', 'ND', 'OH', 'OK', 'OR', 'PA', 'RI', 'SC', 'SD', 'TN', 'TX', 'UT', 'VT', 'VA', 'WA',
  'WV', 'WI', 'WY',
];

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

function Field({ label, hint, children }) {
  return (
    <label className="block space-y-2">
      <span className="text-sm font-medium text-slate-700">{label}</span>
      {children}
      {hint && <span className="block text-xs text-slate-500">{hint}</span>}
    </label>
  );
}

function MergeTagChips({ onInsert }) {
  return (
    <div className="flex flex-wrap gap-1.5" role="group" aria-label="Insert merge tag">
      {MERGE_TAGS.map((tag) => (
        <button
          key={tag.token}
          type="button"
          title={tag.token}
          onClick={() => onInsert(tag.token)}
          className="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-medium text-slate-600 hover:border-[#b7c3f3] hover:bg-[#b7c3f3]/20"
        >
          {tag.label}
        </button>
      ))}
    </div>
  );
}

export default function CompletionEmailCard({ formState, updateField }) {
  const [courses, setCourses] = useState([]);
  const [recipient, setRecipient] = useState('');
  const [testCourse, setTestCourse] = useState(0);
  const [testState, setTestState] = useState('');
  const [attachOverride, setAttachOverride] = useState(true);
  const [sending, setSending] = useState(false);
  const [result, setResult] = useState(null);
  const [error, setError] = useState('');
  const subjectRef = useRef(null);
  const bodyRef = useRef(null);

  useEffect(() => {
    const controller = new AbortController();
    fetch(`${window.simpleLMSAdmin.restUrl}/courses?per_page=100`, {
      credentials: 'same-origin',
      headers: { 'X-WP-Nonce': window.simpleLMSAdmin.nonce },
      signal: controller.signal,
    })
      .then(async (response) => {
        const payload = await response.json();
        if (!response.ok) throw new Error(payload.message || 'Courses could not be loaded.');
        const items = payload.courses || [];
        setCourses(items);
        if (items.length > 0) setTestCourse((current) => current || items[0].id);
      })
      .catch(() => {
        // The test bar degrades gracefully: the course select stays empty and
        // the server still validates the recipient + course on submit.
      });
    return () => controller.abort();
  }, []);

  function insertTag(token) {
    const target = bodyRef.current;
    if (!target) return;
    const start = target.selectionStart ?? target.value.length;
    const end = target.selectionEnd ?? target.value.length;
    updateField('completion_email_body', target.value.slice(0, start) + token + target.value.slice(end));
    requestAnimationFrame(() => {
      target.focus();
      target.setSelectionRange(start + token.length, start + token.length);
    });
  }

  async function sendTest(event) {
    event.preventDefault();
    setSending(true);
    setResult(null);
    setError('');
    try {
      const response = await fetch(`${window.simpleLMSAdmin.restUrl}/notifications/test`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': window.simpleLMSAdmin.nonce,
        },
        body: JSON.stringify({
          recipient_email: recipient,
          course_id: Number(testCourse) || 0,
          student_state: testState,
          subject: formState.completion_email_subject,
          body: formState.completion_email_body,
          attach_pdf: attachOverride,
        }),
      });
      const payload = await response.json();
      if (!response.ok) throw new Error(payload.message || 'The test email could not be sent.');
      setResult(payload);
    } catch (fetchError) {
      setError(fetchError.message);
    } finally {
      setSending(false);
    }
  }

  return (
    <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
      <h2 className="text-lg font-semibold text-[#011638]">Completion Email</h2>
      <p className="mt-1 text-sm text-slate-500">
        Sent to the learner when a native certificate is issued, with the certificate PDF attached. Purchase and
        enrollment emails stay owned by your checkout provider (PMPro, WooCommerce).
      </p>

      <div className="mt-5 space-y-5">
        <div className="grid gap-4 md:grid-cols-2">
          <Toggle
            label="Send completion email"
            hint="Fires once per newly issued certificate. Idempotent re-checks never re-send."
            checked={formState.completion_email_enabled}
            onChange={(value) => updateField('completion_email_enabled', value)}
          />
          <Toggle
            label="Attach certificate PDF"
            hint="Attaches the certificate rendered from its frozen snapshot. Needs native PDF generation on."
            checked={formState.completion_email_attach_pdf}
            onChange={(value) => updateField('completion_email_attach_pdf', value)}
          />
        </div>

        <div className="grid gap-5 md:grid-cols-3">
          <Field label="From Name" hint="Defaults to the site title.">
            <input
              type="text"
              value={formState.completion_email_from_name ?? ''}
              onChange={(event) => updateField('completion_email_from_name', event.target.value)}
              className={inputClass}
              placeholder={formState.site_title || 'Site title'}
            />
          </Field>
          <Field label="Reply-To" hint="Defaults to the admin email.">
            <input
              type="email"
              value={formState.completion_email_reply_to ?? ''}
              onChange={(event) => updateField('completion_email_reply_to', event.target.value)}
              className={inputClass}
              placeholder="Optional"
            />
          </Field>
          <Field label="Admin BCC" hint="Comma-separated addresses copied on every completion email.">
            <input
              type="text"
              value={formState.completion_email_bcc ?? ''}
              onChange={(event) => updateField('completion_email_bcc', event.target.value)}
              className={inputClass}
              placeholder="admin@example.com"
            />
          </Field>
        </div>

        <Field label="Subject" hint="Merge tags are replaced with the learner’s certificate details.">
          <input
            ref={subjectRef}
            type="text"
            value={formState.completion_email_subject ?? ''}
            onChange={(event) => updateField('completion_email_subject', event.target.value)}
            className={inputClass}
          />
        </Field>

        <div className="space-y-2">
          <span className="text-sm font-medium text-slate-700">Message</span>
          <MergeTagChips onInsert={insertTag} />
          <textarea
            ref={bodyRef}
            rows={10}
            value={formState.completion_email_body ?? ''}
            onChange={(event) => updateField('completion_email_body', event.target.value)}
            className={`${inputClass} font-mono text-xs leading-relaxed`}
          />
          <span className="block text-xs text-slate-500">
            Basic HTML is allowed (paragraphs, links, lists, bold/italic). Scripts and unsafe links are removed on save.
          </span>
        </div>

        <form onSubmit={sendTest} className="rounded-xl border border-slate-200 bg-slate-50 p-4">
          <div className="flex flex-wrap items-end gap-3">
            <label className="min-w-[220px] flex-1 space-y-1">
              <span className="block text-xs font-medium text-slate-600">Recipient email</span>
              <input
                type="email"
                required
                value={recipient}
                onChange={(event) => setRecipient(event.target.value)}
                className={inputClass}
                placeholder="you@example.com"
              />
            </label>
            <label className="min-w-[200px] flex-1 space-y-1">
              <span className="block text-xs font-medium text-slate-600">Sample course</span>
              <select value={testCourse} onChange={(event) => setTestCourse(Number(event.target.value))} className={inputClass}>
                {courses.length === 0 && <option value={0}>No courses found</option>}
                {courses.map((course) => (
                  <option key={course.id} value={course.id}>
                    {course.title}
                  </option>
                ))}
              </select>
            </label>
            <label className="w-28 space-y-1">
              <span className="block text-xs font-medium text-slate-600">State</span>
              <select value={testState} onChange={(event) => setTestState(event.target.value)} className={inputClass}>
                <option value="">—</option>
                {STATES.map((state) => (
                  <option key={state} value={state}>
                    {state}
                  </option>
                ))}
              </select>
            </label>
            <label className="flex items-center gap-2 pb-2.5 text-xs text-slate-600">
              <input
                type="checkbox"
                checked={attachOverride}
                onChange={(event) => setAttachOverride(event.target.checked)}
                className="h-4 w-4 accent-[#011638]"
              />
              Attach sample PDF
            </label>
            <button
              type="submit"
              disabled={sending || courses.length === 0}
              className="rounded-lg bg-[#011638] px-4 py-2 text-sm font-semibold text-white disabled:opacity-60"
            >
              {sending ? 'Sending…' : 'Send Test with Sample PDF'}
            </button>
          </div>
          <p className="mt-2 text-xs text-slate-500">
            Sends the current (unsaved) subject and message with a watermarked sample certificate. Choose TX, MN, or NC
            to preview a state override.
          </p>
          {result && (
            <div role="status" className="mt-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">
              Test email sent to {recipient}.{' '}
              {result.attached_pdf ? `Sample PDF attached (${result.matched_state || 'no state'} certificate).` : 'No PDF attached.'}
            </div>
          )}
          {error && (
            <div role="alert" className="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">
              {error}
            </div>
          )}
        </form>
      </div>
    </section>
  );
}
