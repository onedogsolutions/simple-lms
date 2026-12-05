import { useCallback, useEffect, useRef, useState } from 'react';

const inputClass = 'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 outline-none focus:border-[#011638] focus:ring-2 focus:ring-[#b7c3f3]';

const BLOCK_TYPES = [
  { value: 'image', label: 'Image / Logo' },
  { value: 'heading', label: 'Heading' },
  { value: 'recipient_name', label: 'Recipient Name' },
  { value: 'state_text', label: 'State-Specific Verbiage' },
  { value: 'text', label: 'Text' },
  { value: 'signatures', label: 'Signature Row' },
  { value: 'footer', label: 'Footer' },
];

async function apiRequest(path, options = {}) {
  const response = await fetch(`${window.simpleLMSAdmin.restUrl}${path}`, {
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      'X-WP-Nonce': window.simpleLMSAdmin.nonce,
    },
    ...options,
  });
  const payload = await response.json().catch(() => ({}));
  if (!response.ok) throw new Error(payload.message || 'The certificate could not be updated.');
  return payload;
}

function newId(prefix) {
  return `${prefix}${Date.now().toString(36)}${Math.floor(Math.random() * 1e4).toString(36)}`;
}

function emptyBlock(type) {
  const block = { id: newId('blk_'), type, states: [] };
  if (type === 'image') return { ...block, attachment_id: 0, width_pt: 140, align: 'center' };
  if (type === 'heading') return { ...block, text: 'Heading', font_size_pt: 24, align: 'center', uppercase: false };
  if (type === 'recipient_name') return { ...block, prefix: 'Presented to', text: '{student_name}', font_size_pt: 24, align: 'center', uppercase: false };
  if (type === 'state_text') return { ...block, label: 'State-Specific Verbiage', font_size_pt: 11, align: 'center', base_text: '', state_overrides: [] };
  if (type === 'signatures') return { ...block, columns: [{ image_attachment_id: 0, name: '', title: '' }] };
  if (type === 'footer') return { ...block, text: 'Certificate ID: {certificate_code}', font_size_pt: 9, align: 'center' };
  return { ...block, text: '', font_size_pt: 13, align: 'center' };
}

function MergeChips({ tags, onInsert }) {
  return (
    <div className="flex flex-wrap gap-1">
      {tags.map((item) => (
        <button
          key={item.tag}
          type="button"
          onClick={() => onInsert(item.tag)}
          title={item.tag}
          className="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600 ring-1 ring-slate-200 hover:bg-[#b7c3f3] hover:text-[#011638]"
        >
          {item.label}
        </button>
      ))}
    </div>
  );
}

function VisualText({ label, hint, value, onChange, tags, rows = 2 }) {
  const ref = useRef(null);

  function insert(text) {
    const node = ref.current;
    const current = value ?? '';
    if (!node) {
      onChange(current + text);
      return;
    }
    const start = node.selectionStart ?? current.length;
    const end = node.selectionEnd ?? current.length;
    onChange(current.slice(0, start) + text + current.slice(end));
    requestAnimationFrame(() => {
      node.focus();
      node.setSelectionRange(start + text.length, start + text.length);
    });
  }

  function wrap(marker) {
    const node = ref.current;
    const current = value ?? '';
    const start = node?.selectionStart ?? current.length;
    const end = node?.selectionEnd ?? current.length;
    const selected = current.slice(start, end) || 'text';
    onChange(current.slice(0, start) + marker + selected + marker + current.slice(end));
    requestAnimationFrame(() => {
      node?.focus();
      node?.setSelectionRange(start + marker.length, start + marker.length + selected.length);
    });
  }

  return (
    <div className="space-y-1.5">
      <div className="flex items-center justify-between gap-2">
        <span className="text-xs font-medium text-slate-500">{label}</span>
        <div className="flex gap-1">
          <button type="button" onClick={() => wrap('**')} aria-label={`Bold ${label}`} className="rounded border border-slate-200 px-2 py-0.5 text-xs font-bold text-slate-600 hover:bg-slate-50">B</button>
          <button type="button" onClick={() => wrap('*')} aria-label={`Italic ${label}`} className="rounded border border-slate-200 px-2 py-0.5 text-xs italic text-slate-600 hover:bg-slate-50">I</button>
        </div>
      </div>
      <MergeChips tags={tags} onInsert={insert} />
      <textarea ref={ref} value={value ?? ''} onChange={(event) => onChange(event.target.value)} rows={rows} className={inputClass} />
      {hint && <p className="text-[11px] text-slate-400">{hint}</p>}
    </div>
  );
}

function MediaButton({ label, value, onChange }) {
  const [url, setUrl] = useState('');
  const [mediaUnavailable, setMediaUnavailable] = useState(false);

  function pick() {
    if (!window.wp?.media) {
      setMediaUnavailable(true);
      return;
    }
    const frame = window.wp.media({
      title: label,
      multiple: false,
      library: { type: 'image' },
    });
    frame.on('select', () => {
      const attachment = frame.state().get('selection').first().toJSON();
      onChange(Number(attachment.id));
      setUrl(attachment.sizes?.thumbnail?.url || attachment.url || '');
    });
    frame.open();
  }

  return (
    <div className="flex flex-wrap items-center gap-2">
      <button type="button" onClick={pick} className="rounded-lg border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50">
        {value > 0 ? `${label} #${value}` : `Choose ${label}`}
      </button>
      {url && value > 0 && <img src={url} alt="" className="h-8 w-8 rounded object-cover ring-1 ring-slate-200" />}
      {value > 0 && (
        <button type="button" onClick={() => { onChange(0); setUrl(''); }} className="text-xs text-red-700 hover:underline">Remove</button>
      )}
      {mediaUnavailable && (
        <span className="text-[11px] text-amber-700">Media library unavailable — reload the page to pick images.</span>
      )}
    </div>
  );
}

function StatesPicker({ label, value, onChange, states }) {
  const selected = value || [];
  function toggle(code) {
    onChange(selected.includes(code) ? selected.filter((item) => item !== code) : [...selected, code]);
  }
  return (
    <details className="rounded-lg border border-slate-200 bg-white">
      <summary className="cursor-pointer px-3 py-2 text-xs font-medium text-slate-600">
        {label}: {selected.length ? selected.join(', ') : 'All States'}
      </summary>
      <div className="max-h-44 overflow-auto border-t border-slate-100 p-2">
        {selected.length > 0 && (
          <button type="button" onClick={() => onChange([])} className="mb-1 text-[11px] text-red-700 hover:underline">Clear selection</button>
        )}
        <div className="grid grid-cols-2 gap-x-3">
          {states.map((item) => (
            <label key={item.code} className="flex items-center gap-1.5 py-0.5 text-xs text-slate-700">
              <input type="checkbox" checked={selected.includes(item.code)} onChange={() => toggle(item.code)} className="h-3.5 w-3.5 accent-[#011638]" />
              {item.name} ({item.code})
            </label>
          ))}
        </div>
      </div>
    </details>
  );
}

function AlignSizeRow({ block, patch }) {
  return (
    <div className="flex flex-wrap items-end gap-3">
      <label className="block space-y-1">
        <span className="text-xs font-medium text-slate-500">Alignment</span>
        <select value={block.align || 'center'} onChange={(event) => patch({ align: event.target.value })} className="rounded-lg border border-slate-300 px-2 py-1.5 text-sm">
          <option value="left">Left</option>
          <option value="center">Center</option>
          <option value="right">Right</option>
        </select>
      </label>
      {block.font_size_pt !== undefined && (
        <label className="block space-y-1">
          <span className="text-xs font-medium text-slate-500">Font size (pt)</span>
          <input
            type="number"
            min={6}
            max={72}
            value={block.font_size_pt}
            onChange={(event) => patch({ font_size_pt: Number(event.target.value) })}
            className="w-24 rounded-lg border border-slate-300 px-2 py-1.5 text-sm"
          />
        </label>
      )}
      {(block.type === 'heading' || block.type === 'recipient_name') && (
        <label className="flex items-center gap-2 pb-1.5 text-xs font-medium text-slate-600">
          <input type="checkbox" checked={Boolean(block.uppercase)} onChange={(event) => patch({ uppercase: event.target.checked })} className="h-4 w-4 accent-[#011638]" />
          UPPERCASE
        </label>
      )}
    </div>
  );
}

function StateTextEditor({ block, patch, tags, states }) {
  const overrides = block.state_overrides || [];

  function patchOverride(index, changes) {
    patch({ state_overrides: overrides.map((item, i) => (i === index ? { ...item, ...changes } : item)) });
  }

  return (
    <div className="space-y-3">
      <label className="block space-y-1">
        <span className="text-xs font-medium text-slate-500">Card label (admin only)</span>
        <input type="text" value={block.label || ''} onChange={(event) => patch({ label: event.target.value })} className={inputClass} />
      </label>
      <VisualText
        label="Base Certificate Text"
        hint="Leave blank if base states (e.g. MN, GA) show nothing here — the block disappears with no extra gap."
        value={block.base_text}
        onChange={(text) => patch({ base_text: text })}
        tags={tags}
      />
      <AlignSizeRow block={block} patch={patch} />
      <div className="space-y-2">
        {overrides.map((override, index) => (
          <div key={override.id} className="space-y-2 rounded-xl border border-[#b7c3f3] bg-slate-50 p-3">
            <div className="flex items-center justify-between gap-2">
              <input
                type="text"
                value={override.label || ''}
                placeholder="Override name (e.g. Texas)"
                onChange={(event) => patchOverride(index, { label: event.target.value })}
                className="w-56 rounded-lg border border-slate-300 px-2 py-1 text-sm"
              />
              <button type="button" onClick={() => patch({ state_overrides: overrides.filter((_, i) => i !== index) })} className="text-xs text-red-700 hover:underline">
                Remove override
              </button>
            </div>
            <StatesPicker label="States" value={override.states} onChange={(codes) => patchOverride(index, { states: codes })} states={states} />
            <VisualText label="State verbiage" value={override.text} onChange={(text) => patchOverride(index, { text })} tags={tags} rows={3} />
          </div>
        ))}
        <button
          type="button"
          onClick={() => patch({ state_overrides: [...overrides, { id: newId('ovr_'), label: '', states: [], text: '' }] })}
          className="rounded-lg border border-slate-200 px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-50"
        >
          + Add State Override
        </button>
      </div>
    </div>
  );
}

function SignaturesEditor({ block, patch, tags }) {
  const columns = block.columns || [];

  function patchColumn(index, changes) {
    patch({ columns: columns.map((item, i) => (i === index ? { ...item, ...changes } : item)) });
  }

  return (
    <div className="space-y-3">
      {columns.map((column, index) => (
        <div key={index} className="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-3">
          <div className="flex items-center justify-between">
            <span className="text-xs font-semibold text-slate-500">Column {index + 1}</span>
            <button type="button" onClick={() => patch({ columns: columns.filter((_, i) => i !== index) })} className="text-xs text-red-700 hover:underline">Remove</button>
          </div>
          <MediaButton label="Signature image" value={column.image_attachment_id} onChange={(id) => patchColumn(index, { image_attachment_id: id })} />
          <VisualText label="Name" value={column.name} onChange={(text) => patchColumn(index, { name: text })} tags={tags} rows={1} />
          <VisualText label="Title" value={column.title} onChange={(text) => patchColumn(index, { title: text })} tags={tags} rows={1} />
        </div>
      ))}
      {columns.length < 3 && (
        <button
          type="button"
          onClick={() => patch({ columns: [...columns, { image_attachment_id: 0, name: '', title: '' }] })}
          className="rounded-lg border border-slate-200 px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-50"
        >
          + Add column
        </button>
      )}
    </div>
  );
}

function BlockCard({ block, index, count, tags, states, onChange, onMove, onDuplicate, onRemove }) {
  function patch(changes) {
    onChange({ ...block, ...changes });
  }
  const typeLabel = BLOCK_TYPES.find((item) => item.value === block.type)?.label || block.type;

  return (
    <li className="rounded-xl border border-slate-200 p-4">
      <div className="flex flex-wrap items-center gap-2">
        <span className="w-6 text-sm font-semibold text-slate-400">{index + 1}</span>
        <span className="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600 ring-1 ring-slate-200">{typeLabel}</span>
        <div className="ml-auto flex gap-1">
          <button type="button" onClick={() => onMove(-1)} disabled={index === 0} aria-label={`Move block ${index + 1} up`} className="rounded-lg border border-slate-200 px-2.5 py-1.5 text-sm disabled:opacity-40">↑</button>
          <button type="button" onClick={() => onMove(1)} disabled={index === count - 1} aria-label={`Move block ${index + 1} down`} className="rounded-lg border border-slate-200 px-2.5 py-1.5 text-sm disabled:opacity-40">↓</button>
          <button type="button" onClick={onDuplicate} className="rounded-lg border border-slate-200 px-2.5 py-1.5 text-sm text-slate-600 hover:bg-slate-50">Duplicate</button>
          <button type="button" onClick={onRemove} className="rounded-lg px-2.5 py-1.5 text-sm text-red-700 hover:bg-red-50">Delete</button>
        </div>
      </div>

      <div className="mt-3 space-y-3">
        {block.type === 'image' && (
          <>
            <MediaButton label="Image" value={block.attachment_id} onChange={(id) => patch({ attachment_id: id })} />
            <div className="flex items-end gap-3">
              <label className="block space-y-1">
                <span className="text-xs font-medium text-slate-500">Width (pt)</span>
                <input type="number" min={10} max={600} value={block.width_pt} onChange={(event) => patch({ width_pt: Number(event.target.value) })} className="w-24 rounded-lg border border-slate-300 px-2 py-1.5 text-sm" />
              </label>
              <AlignSizeRow block={{ ...block, font_size_pt: undefined }} patch={patch} />
            </div>
          </>
        )}
        {block.type === 'heading' && (
          <>
            <VisualText label="Heading text" value={block.text} onChange={(text) => patch({ text })} tags={tags} rows={1} />
            <AlignSizeRow block={block} patch={patch} />
          </>
        )}
        {block.type === 'recipient_name' && (
          <>
            <VisualText label="Prefix (above name)" value={block.prefix} onChange={(text) => patch({ prefix: text })} tags={tags} rows={1} />
            <VisualText label="Name line" value={block.text} onChange={(text) => patch({ text })} tags={tags} rows={1} />
            <AlignSizeRow block={block} patch={patch} />
          </>
        )}
        {block.type === 'state_text' && <StateTextEditor block={block} patch={patch} tags={tags} states={states} />}
        {(block.type === 'text' || block.type === 'footer') && (
          <>
            <VisualText label={block.type === 'footer' ? 'Footer text' : 'Text'} value={block.text} onChange={(text) => patch({ text })} tags={tags} />
            <AlignSizeRow block={block} patch={patch} />
          </>
        )}
        {block.type === 'signatures' && <SignaturesEditor block={block} patch={patch} tags={tags} />}
        {block.type !== 'state_text' && (
          <StatesPicker label="Limit this block to specific states" value={block.states} onChange={(codes) => patch({ states: codes })} states={states} />
        )}
      </div>
    </li>
  );
}

function PageStyleTab({ page, fonts, onChange }) {
  function patch(changes) {
    onChange({ ...page, ...changes });
  }
  function patchMargin(side, value) {
    onChange({ ...page, margins: { ...page.margins, [side]: Number(value) } });
  }
  return (
    <div className="space-y-4">
      <div className="grid gap-4 sm:grid-cols-2">
        <label className="block space-y-1">
          <span className="text-xs font-medium text-slate-500">Paper size</span>
          <select value={page.size} onChange={(event) => patch({ size: event.target.value })} className={inputClass}>
            <option value="letter">Letter</option>
            <option value="a4">A4</option>
          </select>
        </label>
        <label className="block space-y-1">
          <span className="text-xs font-medium text-slate-500">Orientation</span>
          <select value={page.orientation} onChange={(event) => patch({ orientation: event.target.value })} className={inputClass}>
            <option value="landscape">Landscape</option>
            <option value="portrait">Portrait</option>
          </select>
        </label>
      </div>
      <div>
        <span className="text-xs font-medium text-slate-500">Margins (pt)</span>
        <div className="mt-1 grid grid-cols-4 gap-2">
          {['top', 'right', 'bottom', 'left'].map((side) => (
            <label key={side} className="block space-y-1">
              <span className="text-[11px] capitalize text-slate-400">{side}</span>
              <input type="number" min={0} max={200} value={page.margins?.[side] ?? 0} onChange={(event) => patchMargin(side, event.target.value)} className="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm" />
            </label>
          ))}
        </div>
      </div>
      <div className="space-y-1">
        <span className="text-xs font-medium text-slate-500">Background image</span>
        <MediaButton label="Background" value={page.background_attachment_id} onChange={(id) => patch({ background_attachment_id: id })} />
      </div>
      <div className="grid gap-4 sm:grid-cols-2">
        <label className="block space-y-1">
          <span className="text-xs font-medium text-slate-500">Border style</span>
          <select value={page.border_style} onChange={(event) => patch({ border_style: event.target.value })} className={inputClass}>
            <option value="none">None</option>
            <option value="solid">Solid</option>
            <option value="double">Double</option>
            <option value="dashed">Dashed</option>
          </select>
        </label>
        <label className="block space-y-1">
          <span className="text-xs font-medium text-slate-500">Font family</span>
          <select value={page.font_family} onChange={(event) => patch({ font_family: event.target.value })} className={inputClass}>
            {fonts.map((font) => <option key={font.family} value={font.family}>{font.label}</option>)}
          </select>
        </label>
      </div>
      <div className="grid grid-cols-3 gap-2">
        {[['border_color', 'Border color'], ['text_color', 'Text color'], ['accent_color', 'Accent color']].map(([key, label]) => (
          <label key={key} className="block space-y-1">
            <span className="text-xs font-medium text-slate-500">{label}</span>
            <input type="color" value={page[key] || '#000000'} onChange={(event) => patch({ [key]: event.target.value })} className="h-9 w-full cursor-pointer rounded-lg border border-slate-300" />
          </label>
        ))}
      </div>
    </div>
  );
}export default function CertificateBuilder() {
  const [templates, setTemplates] = useState([]);
  const [templateId, setTemplateId] = useState(null);
  const [meta, setMeta] = useState(null);
  const [draft, setDraft] = useState(null);
  const [leftTab, setLeftTab] = useState('blocks');
  const [previewCtx, setPreviewCtx] = useState({ course_id: 0, student_state: 'MN', student_name: 'Sample Student' });
  const [preview, setPreview] = useState(null);
  const [previewError, setPreviewError] = useState('');
  const [pdfUrl, setPdfUrl] = useState('');
  const [pdfVariant, setPdfVariant] = useState('');
  const [renderingPdf, setRenderingPdf] = useState(false);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [message, setMessage] = useState('');
  const pdfUrlRef = useRef('');

  const tags = meta?.merge_tags || [];
  const states = meta?.states || [];
  const courses = meta?.courses || [];
  const fonts = meta?.fonts || [];
  const presets = meta?.presets || [];

  useEffect(() => {
    const controller = new AbortController();
    apiRequest('/certificates', { signal: controller.signal })
      .then((payload) => {
        const list = payload.certificates || [];
        setTemplates(list);
        const requested = Number(new URLSearchParams(window.location.search).get('template')) || 0;
        const initial = requested > 0 && list.some((item) => item.id === requested) ? requested : (list[0]?.id ?? 0);
        setTemplateId(initial);
      })
      .catch((error) => {
        if (error.name !== 'AbortError') setMessage(error.message);
      })
      .finally(() => setLoading(false));
    return () => controller.abort();
  }, []);

  useEffect(() => {
    if (templateId === null) return undefined;
    const controller = new AbortController();
    apiRequest(`/certificates/${templateId}`, { signal: controller.signal })
      .then((payload) => {
        setMeta(payload);
        // Guard against empty/initial responses: design may arrive null or
        // without blocks, and the builder must still render a usable editor.
        const design = payload.design && typeof payload.design === 'object' ? payload.design : {};
        setDraft({
          title: payload.title || '',
          design: {
            ...design,
            page: design.page || {},
            blocks: Array.isArray(design.blocks) ? design.blocks : [],
          },
          bound_course_ids: Array.isArray(payload.bound_course_ids) ? payload.bound_course_ids : [],
          is_default: Boolean(payload.is_default),
        });
        setPdfUrl('');
        setMessage('');
      })
      .catch((error) => {
        if (error.name !== 'AbortError') setMessage(error.message);
      });
    return () => controller.abort();
  }, [templateId]);

  // Debounced live HTML preview of the unsaved draft.
  useEffect(() => {
    if (!draft?.design) return undefined;
    const controller = new AbortController();
    const timer = setTimeout(() => {
      apiRequest(`/certificates/${templateId || 0}/preview?format=html`, {
        method: 'POST',
        body: JSON.stringify({ design: draft.design, preview_context: previewCtx }),
        signal: controller.signal,
      })
        .then((payload) => {
          setPreview(payload);
          setPreviewError('');
        })
        .catch((error) => {
          if (error.name !== 'AbortError') setPreviewError(error.message);
        });
    }, 400);
    return () => {
      clearTimeout(timer);
      controller.abort();
    };
  }, [draft?.design, previewCtx, templateId]);

  useEffect(() => () => {
    if (pdfUrlRef.current) URL.revokeObjectURL(pdfUrlRef.current);
  }, []);

  const patchDesign = useCallback((changes) => {
    setDraft((current) => ({ ...current, design: { ...current.design, ...changes } }));
  }, []);

  function patchBlock(index, block) {
    setDraft((current) => ({
      ...current,
      design: { ...current.design, blocks: current.design.blocks.map((item, i) => (i === index ? block : item)) },
    }));
  }

  function moveBlock(index, direction) {
    setDraft((current) => {
      const target = index + direction;
      if (target < 0 || target >= current.design.blocks.length) return current;
      const blocks = [...current.design.blocks];
      [blocks[index], blocks[target]] = [blocks[target], blocks[index]];
      return { ...current, design: { ...current.design, blocks } };
    });
  }

  function duplicateBlock(index) {
    setDraft((current) => {
      const copy = JSON.parse(JSON.stringify(current.design.blocks[index]));
      copy.id = newId('blk_');
      const blocks = [...current.design.blocks];
      blocks.splice(index + 1, 0, copy);
      return { ...current, design: { ...current.design, blocks } };
    });
  }

  async function save(event) {
    event.preventDefault();
    if (!draft) return;
    setSaving(true);
    setMessage('');
    try {
      const payload = await apiRequest(`/certificates/${templateId || 0}`, {
        method: 'POST',
        body: JSON.stringify(draft),
      });
      setTemplates((current) => {
        const exists = current.some((item) => item.id === payload.id);
        const entry = {
          id: payload.id,
          title: payload.title,
          bound_course_ids: payload.bound_course_ids,
          is_default: payload.is_default,
        };
        return exists ? current.map((item) => (item.id === payload.id ? { ...item, ...entry } : item)) : [...current, entry];
      });
      if (templateId !== payload.id) setTemplateId(payload.id);
      setMessage('Certificate saved. Issued certificates keep their frozen snapshots.');
    } catch (error) {
      setMessage(error.message);
    } finally {
      setSaving(false);
    }
  }

  async function renderPdf() {
    if (!draft?.design || renderingPdf) return;
    setRenderingPdf(true);
    setMessage('');
    try {
      const payload = await apiRequest(`/certificates/${templateId || 0}/preview?format=pdf`, {
        method: 'POST',
        body: JSON.stringify({ design: draft.design, preview_context: previewCtx }),
      });
      const bytes = Uint8Array.from(atob(payload.pdf_base64), (char) => char.charCodeAt(0));
      const url = URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }));
      if (pdfUrlRef.current) URL.revokeObjectURL(pdfUrlRef.current);
      pdfUrlRef.current = url;
      setPdfUrl(url);
      setPdfVariant(payload.variant || '');
    } catch (error) {
      setMessage(error.message);
    } finally {
      setRenderingPdf(false);
    }
  }

  function toggleCourse(courseId) {
    setDraft((current) => {
      const bound = current.bound_course_ids || [];
      return {
        ...current,
        bound_course_ids: bound.includes(courseId) ? bound.filter((id) => id !== courseId) : [...bound, courseId],
      };
    });
  }

  if (loading) return <p className="p-6 text-sm text-slate-500">Loading certificates…</p>;

  const stateLabel = states.find((item) => item.code === previewCtx.student_state);
  const variantText = preview
    ? (preview.matched_overrides?.length
      ? `Showing: ${preview.matched_overrides.join(', ')} Override`
      : `Showing: Base Certificate${preview.matched_state ? ` (${preview.matched_state})` : ''}`)
    : 'Preview loading…';

  return (
    <div className="space-y-6">
      <form onSubmit={save} className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div className="flex flex-wrap items-end gap-4">
          <label className="block min-w-52 space-y-1">
            <span className="text-xs font-medium text-slate-500">Template</span>
            <select
              value={templateId ?? 0}
              onChange={(event) => setTemplateId(Number(event.target.value))}
              className={inputClass}
            >
              <option value={0}>＋ New Certificate</option>
              {templates.map((item) => (
                <option key={item.id} value={item.id}>{item.title}{item.is_default ? ' · Site Default' : ''}</option>
              ))}
            </select>
          </label>
          {draft && (
            <>
              <label className="block min-w-52 flex-1 space-y-1">
                <span className="text-xs font-medium text-slate-500">Title</span>
                <input type="text" value={draft.title} onChange={(event) => setDraft((current) => ({ ...current, title: event.target.value }))} placeholder="Certificate title" className={inputClass} />
              </label>
              <details className="relative">
                <summary className={`${inputClass} cursor-pointer list-none`}>
                  Bind to Courses ({(draft.bound_course_ids || []).length})
                </summary>
                <div className="absolute z-20 mt-1 max-h-56 w-72 overflow-auto rounded-lg border border-slate-200 bg-white p-2 shadow-lg">
                  {courses.map((course) => (
                    <label key={course.id} className="flex items-center gap-2 px-2 py-1 text-sm text-slate-700">
                      <input type="checkbox" checked={(draft.bound_course_ids || []).includes(course.id)} onChange={() => toggleCourse(course.id)} className="h-4 w-4 accent-[#011638]" />
                      {course.title}
                    </label>
                  ))}
                  {!courses.length && <p className="px-2 py-1 text-sm text-slate-500">No published courses.</p>}
                </div>
              </details>
              <label className="flex items-center gap-2 pb-2 text-sm font-medium text-slate-700">
                <input type="checkbox" checked={Boolean(draft.is_default)} onChange={(event) => setDraft((current) => ({ ...current, is_default: event.target.checked }))} className="h-4 w-4 accent-[#011638]" />
                Site Default
              </label>
              {(templateId === 0 || !draft.title) && presets.length > 0 && (
                <label className="block space-y-1">
                  <span className="text-xs font-medium text-slate-500">Start from preset</span>
                  <select
                    value=""
                    onChange={(event) => {
                      const preset = presets.find((item) => item.id === event.target.value);
                      if (preset) patchDesign(preset.design);
                    }}
                    className={inputClass}
                  >
                    <option value="">Choose a preset…</option>
                    {presets.map((preset) => <option key={preset.id} value={preset.id}>{preset.label}</option>)}
                  </select>
                </label>
              )}
              <button type="submit" disabled={saving || !draft.title.trim()} className="rounded-lg bg-[#011638] px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-60">
                {saving ? 'Saving…' : 'Save Certificate'}
              </button>
            </>
          )}
        </div>
        {message && <p role="status" className="mt-3 text-sm text-slate-700">{message}</p>}
      </form>

      {draft && (
        <div className="grid items-start gap-6 xl:grid-cols-2">
          <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <nav className="flex gap-2 rounded-xl bg-slate-50 p-1 ring-1 ring-slate-200">
              <button type="button" onClick={() => setLeftTab('style')} aria-pressed={leftTab === 'style'} className={`flex-1 rounded-lg px-4 py-2 text-sm font-medium ${leftTab === 'style' ? 'bg-[#011638] text-[#b7c3f3]' : 'text-slate-600 hover:bg-white'}`}>
                Page &amp; Style
              </button>
              <button type="button" onClick={() => setLeftTab('blocks')} aria-pressed={leftTab === 'blocks'} className={`flex-1 rounded-lg px-4 py-2 text-sm font-medium ${leftTab === 'blocks' ? 'bg-[#011638] text-[#b7c3f3]' : 'text-slate-600 hover:bg-white'}`}>
                Blocks &amp; State Overrides
              </button>
            </nav>

            <div className="mt-5">
              {leftTab === 'style' ? (
                <PageStyleTab page={draft.design.page} fonts={fonts} onChange={(page) => patchDesign({ page })} />
              ) : (
                <div className="space-y-3">
                  <ol className="space-y-3">
                    {draft.design.blocks.map((block, index) => (
                      <BlockCard
                        key={block.id}
                        block={block}
                        index={index}
                        count={draft.design.blocks.length}
                        tags={tags}
                        states={states}
                        onChange={(next) => patchBlock(index, next)}
                        onMove={(direction) => moveBlock(index, direction)}
                        onDuplicate={() => duplicateBlock(index)}
                        onRemove={() => patchDesign({ blocks: draft.design.blocks.filter((_, i) => i !== index) })}
                      />
                    ))}
                  </ol>
                  <div className="flex items-center gap-2">
                    <span className="text-xs font-medium text-slate-500">Add block:</span>
                    <select
                      value=""
                      onChange={(event) => {
                        if (event.target.value) patchDesign({ blocks: [...draft.design.blocks, emptyBlock(event.target.value)] });
                      }}
                      className="rounded-lg border border-slate-300 px-2 py-1.5 text-sm"
                    >
                      <option value="">Choose type…</option>
                      {BLOCK_TYPES.map((type) => <option key={type.value} value={type.value}>{type.label}</option>)}
                    </select>
                  </div>
                </div>
              )}
            </div>
          </section>

          <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div className="flex flex-wrap items-end gap-3">
              <label className="block space-y-1">
                <span className="text-xs font-medium text-slate-500">Preview course</span>
                <select value={previewCtx.course_id} onChange={(event) => setPreviewCtx((current) => ({ ...current, course_id: Number(event.target.value) }))} className="rounded-lg border border-slate-300 px-2 py-1.5 text-sm">
                  <option value={0}>Sample Course</option>
                  {courses.map((course) => <option key={course.id} value={course.id}>{course.title}</option>)}
                </select>
              </label>
              <label className="block space-y-1">
                <span className="text-xs font-medium text-slate-500">Preview state</span>
                <select value={previewCtx.student_state} onChange={(event) => setPreviewCtx((current) => ({ ...current, student_state: event.target.value }))} className="rounded-lg border border-slate-300 px-2 py-1.5 text-sm">
                  {states.map((item) => <option key={item.code} value={item.code}>{item.name} ({item.code})</option>)}
                </select>
              </label>
              <label className="block space-y-1">
                <span className="text-xs font-medium text-slate-500">Sample student</span>
                <input type="text" value={previewCtx.student_name} onChange={(event) => setPreviewCtx((current) => ({ ...current, student_name: event.target.value }))} className="w-44 rounded-lg border border-slate-300 px-2 py-1.5 text-sm" />
              </label>
            </div>

            <div className="mt-3 flex flex-wrap items-center gap-3">
              <span className={`rounded-full px-3 py-1 text-xs font-semibold ring-1 ${preview?.matched_overrides?.length ? 'bg-amber-50 text-amber-800 ring-amber-200' : 'bg-emerald-50 text-emerald-700 ring-emerald-200'}`}>
                {variantText}
              </span>
              {stateLabel && <span className="text-xs text-slate-400">Learner state: {stateLabel.name}</span>}
              <button type="button" onClick={renderPdf} disabled={renderingPdf} className="ml-auto rounded-lg bg-[#011638] px-4 py-2 text-sm font-semibold text-white disabled:opacity-60">
                {renderingPdf ? 'Rendering…' : 'Render Exact PDF'}
              </button>
              {pdfUrl && (
                <a href={pdfUrl} download="certificate-preview.pdf" className="rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
                  Download PDF
                </a>
              )}
            </div>

            {previewError && <p role="alert" className="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">{previewError}</p>}

            {pdfUrl ? (
              <div className="mt-4">
                <p className="mb-1 text-xs text-slate-500">Exact Dompdf output (watermarked PREVIEW){pdfVariant ? ` — ${pdfVariant}` : ''}</p>
                <iframe title="Certificate PDF preview" src={pdfUrl} className="h-[540px] w-full rounded-xl border border-slate-200" />
                <button type="button" onClick={() => { setPdfUrl(''); setPdfVariant(''); }} className="mt-2 text-xs text-slate-500 hover:underline">Back to live HTML preview</button>
              </div>
            ) : (
              <iframe title="Certificate live preview" srcDoc={preview?.html || ''} className="mt-4 h-[540px] w-full rounded-xl border border-slate-200 bg-white" />
            )}
          </section>
        </div>
      )}
    </div>
  );
}