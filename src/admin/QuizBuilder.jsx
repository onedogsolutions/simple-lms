import { useEffect, useState } from 'react';

const QUESTION_TYPES = [
  { value: 'single_choice', label: 'Single choice' },
  { value: 'multi_choice', label: 'Multiple choice' },
  { value: 'true_false', label: 'True / False' },
  { value: 'attestation', label: 'Attestation (signed checkbox)' },
];

const inputClass = 'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 outline-none focus:border-[#011638] focus:ring-2 focus:ring-[#b7c3f3]';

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
  if (!response.ok) throw new Error(payload.message || 'The quiz could not be updated.');
  return payload;
}

function newId(prefix) {
  return `${prefix}${Date.now().toString(36)}${Math.floor(Math.random() * 1e4).toString(36)}`;
}

function emptyQuestion(type = 'single_choice') {
  const question = { id: newId('q'), type, prompt: '', options: [], correct: [], required: true };
  if (type === 'single_choice' || type === 'multi_choice') {
    question.options = [
      { id: newId('o'), label: '' },
      { id: newId('o'), label: '' },
    ];
  } else if (type === 'true_false') {
    question.correct = ['true'];
  } else {
    question.correct = ['agree'];
  }
  return question;
}

function QuestionEditor({ question, index, count, onChange, onMove, onRemove }) {
  function patch(changes) {
    onChange({ ...question, ...changes });
  }

  function changeType(type) {
    const next = { ...question, type };
    if (type === 'single_choice' || type === 'multi_choice') {
      if (!next.options?.length) {
        next.options = [{ id: newId('o'), label: '' }, { id: newId('o'), label: '' }];
      }
      next.correct = (next.correct || []).filter((id) => next.options.some((option) => option.id === id));
      if (type === 'single_choice') next.correct = next.correct.slice(0, 1);
    } else if (type === 'true_false') {
      next.options = [];
      next.correct = ['true'];
    } else {
      next.options = [];
      next.correct = ['agree'];
    }
    onChange(next);
  }

  function setOption(optionIndex, label) {
    patch({ options: question.options.map((option, i) => (i === optionIndex ? { ...option, label } : option)) });
  }

  function addOption() {
    patch({ options: [...question.options, { id: newId('o'), label: '' }] });
  }

  function removeOption(optionIndex) {
    const removed = question.options[optionIndex];
    patch({
      options: question.options.filter((_, i) => i !== optionIndex),
      correct: question.correct.filter((id) => id !== removed.id),
    });
  }

  function markCorrect(optionId, checked) {
    if (question.type === 'multi_choice') {
      patch({ correct: checked ? [...question.correct, optionId] : question.correct.filter((id) => id !== optionId) });
    } else {
      patch({ correct: [optionId] });
    }
  }

  const choiceType = question.type === 'single_choice' || question.type === 'multi_choice';

  return (
    <li className="rounded-xl border border-slate-200 p-4">
      <div className="flex flex-wrap items-center gap-3">
        <span className="w-6 text-sm font-semibold text-slate-400">{index + 1}</span>
        <select
          value={question.type}
          onChange={(event) => changeType(event.target.value)}
          aria-label={`Question ${index + 1} type`}
          className="rounded-lg border border-slate-300 px-2 py-1.5 text-sm"
        >
          {QUESTION_TYPES.map((type) => <option key={type.value} value={type.value}>{type.label}</option>)}
        </select>
        <div className="ml-auto flex gap-1">
          <button type="button" onClick={() => onMove(-1)} disabled={index === 0} aria-label={`Move question ${index + 1} up`} className="rounded-lg border border-slate-200 px-2.5 py-1.5 text-sm disabled:opacity-40">↑</button>
          <button type="button" onClick={() => onMove(1)} disabled={index === count - 1} aria-label={`Move question ${index + 1} down`} className="rounded-lg border border-slate-200 px-2.5 py-1.5 text-sm disabled:opacity-40">↓</button>
          <button type="button" onClick={onRemove} className="rounded-lg px-2.5 py-1.5 text-sm text-red-700 hover:bg-red-50">Remove</button>
        </div>
      </div>

      <label className="mt-3 block space-y-1">
        <span className="text-xs font-medium text-slate-500">Question prompt</span>
        <textarea
          value={question.prompt}
          onChange={(event) => patch({ prompt: event.target.value })}
          rows={2}
          className={inputClass}
        />
      </label>

      {choiceType && (
        <div className="mt-3 space-y-2">
          <span className="text-xs font-medium text-slate-500">Options — mark the correct answer{question.type === 'multi_choice' ? 's' : ''}</span>
          {question.options.map((option, optionIndex) => (
            <div key={option.id} className="flex items-center gap-2">
              <input
                type={question.type === 'multi_choice' ? 'checkbox' : 'radio'}
                name={`correct-${question.id}`}
                checked={question.correct.includes(option.id)}
                onChange={(event) => markCorrect(option.id, event.target.checked)}
                aria-label={`Mark option ${optionIndex + 1} correct`}
                className="h-4 w-4 accent-[#011638]"
              />
              <input
                type="text"
                value={option.label}
                onChange={(event) => setOption(optionIndex, event.target.value)}
                placeholder={`Option ${optionIndex + 1}`}
                className={inputClass}
              />
              <button type="button" onClick={() => removeOption(optionIndex)} disabled={question.options.length <= 2} aria-label={`Remove option ${optionIndex + 1}`} className="rounded-lg px-2 py-1 text-sm text-red-700 hover:bg-red-50 disabled:opacity-40">✕</button>
            </div>
          ))}
          <button type="button" onClick={addOption} className="rounded-lg border border-slate-200 px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-50">Add option</button>
        </div>
      )}

      {question.type === 'true_false' && (
        <div className="mt-3 flex items-center gap-4">
          <span className="text-xs font-medium text-slate-500">Correct answer</span>
          {['true', 'false'].map((value) => (
            <label key={value} className="flex items-center gap-2 text-sm capitalize">
              <input
                type="radio"
                name={`correct-${question.id}`}
                checked={question.correct[0] === value}
                onChange={() => patch({ correct: [value] })}
                className="h-4 w-4 accent-[#011638]"
              />
              {value}
            </label>
          ))}
        </div>
      )}

      {question.type === 'attestation' && (
        <p className="mt-3 rounded-lg bg-slate-50 p-3 text-xs text-slate-500">
          Learners must sign this checkbox to pass, regardless of score. It matches the legacy verification attestation.
        </p>
      )}
    </li>
  );
}

export default function QuizBuilder() {
  const [quizzes, setQuizzes] = useState([]);
  const [courses, setCourses] = useState([]);
  const [quizId, setQuizId] = useState(0);
  const [draft, setDraft] = useState(null);
  const [newTitle, setNewTitle] = useState('');
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [message, setMessage] = useState('');

  useEffect(() => {
    const controller = new AbortController();
    Promise.all([
      apiRequest('/quizzes', { signal: controller.signal }),
      apiRequest('/courses?per_page=200', { signal: controller.signal }),
    ])
      .then(([quizPayload, coursePayload]) => {
        setQuizzes(quizPayload.quizzes || []);
        setCourses(coursePayload.courses || []);
        if (quizPayload.quizzes?.length) setQuizId(quizPayload.quizzes[0].id);
      })
      .catch((error) => {
        if (error.name !== 'AbortError') setMessage(error.message);
      })
      .finally(() => setLoading(false));
    return () => controller.abort();
  }, []);

  useEffect(() => {
    if (!quizId) {
      setDraft(null);
      return undefined;
    }
    const controller = new AbortController();
    apiRequest(`/quizzes/${quizId}?context=edit`, { signal: controller.signal })
      .then((payload) => {
        setDraft({
          title: payload.title,
          course_id: payload.course_id || 0,
          pass_percentage: payload.pass_percentage,
          max_attempts: payload.max_attempts,
          require_lessons_complete: payload.require_lessons_complete,
          questions: payload.questions || [],
        });
        setMessage('');
      })
      .catch((error) => {
        if (error.name !== 'AbortError') setMessage(error.message);
      });
    return () => controller.abort();
  }, [quizId]);

  function patch(changes) {
    setDraft((current) => ({ ...current, ...changes }));
  }

  function patchQuestion(index, question) {
    setDraft((current) => ({
      ...current,
      questions: current.questions.map((item, i) => (i === index ? question : item)),
    }));
  }

  function moveQuestion(index, direction) {
    setDraft((current) => {
      const target = index + direction;
      if (target < 0 || target >= current.questions.length) return current;
      const questions = [...current.questions];
      [questions[index], questions[target]] = [questions[target], questions[index]];
      return { ...current, questions };
    });
  }

  async function createQuiz(event) {
    event.preventDefault();
    if (!newTitle.trim()) return;
    setSaving(true);
    setMessage('');
    try {
      const payload = await apiRequest('/quizzes/0', {
        method: 'POST',
        body: JSON.stringify({ title: newTitle.trim() }),
      });
      setQuizzes((current) => [...current, { id: payload.id, title: payload.title, question_count: 0 }]);
      setQuizId(payload.id);
      setNewTitle('');
      setMessage('Quiz created. Add questions and assign a course.');
    } catch (error) {
      setMessage(error.message);
    } finally {
      setSaving(false);
    }
  }

  async function save(event) {
    event.preventDefault();
    if (!draft || !quizId) return;
    setSaving(true);
    setMessage('');
    try {
      const payload = await apiRequest(`/quizzes/${quizId}`, {
        method: 'POST',
        body: JSON.stringify(draft),
      });
      setQuizzes((current) => current.map((quiz) => (
        quiz.id === quizId ? { ...quiz, title: payload.title, question_count: payload.questions.length } : quiz
      )));
      setMessage('Quiz saved. Answer keys stay on the server and are never sent to learners.');
    } catch (error) {
      setMessage(error.message);
    } finally {
      setSaving(false);
    }
  }

  if (loading) return <p className="p-6 text-sm text-slate-500">Loading quizzes…</p>;

  return (
    <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(20rem,0.6fr)]">
      <form onSubmit={save} className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <div className="flex flex-wrap items-end justify-between gap-4">
          <div>
            <h2 className="text-lg font-semibold text-[#011638]">Quiz Builder</h2>
            <p className="mt-1 text-sm text-slate-500">Server-graded verification quizzes with an immutable attempt log.</p>
          </div>
          <label className="block min-w-64 flex-1 space-y-2">
            <span className="text-sm font-medium text-slate-700">Quiz</span>
            <select
              value={quizId}
              onChange={(event) => setQuizId(Number(event.target.value))}
              className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
            >
              <option value={0}>Select a quiz…</option>
              {quizzes.map((quiz) => <option key={quiz.id} value={quiz.id}>{quiz.title}</option>)}
            </select>
          </label>
        </div>

        {draft ? (
          <div className="mt-6 space-y-5">
            <div className="grid gap-5 md:grid-cols-2">
              <label className="block space-y-2">
                <span className="text-sm font-medium text-slate-700">Title</span>
                <input type="text" value={draft.title} onChange={(event) => patch({ title: event.target.value })} className={inputClass} />
              </label>
              <label className="block space-y-2">
                <span className="text-sm font-medium text-slate-700">Assigned course</span>
                <select
                  value={draft.course_id}
                  onChange={(event) => patch({ course_id: Number(event.target.value) })}
                  className={inputClass}
                >
                  <option value={0}>Unassigned</option>
                  {courses.map((course) => <option key={course.id} value={course.id}>{course.title}</option>)}
                </select>
              </label>
              <label className="block space-y-2">
                <span className="text-sm font-medium text-slate-700">Passing score (%)</span>
                <input
                  type="number"
                  min={0}
                  max={100}
                  value={draft.pass_percentage}
                  onChange={(event) => patch({ pass_percentage: Number(event.target.value) })}
                  className={inputClass}
                />
              </label>
              <label className="block space-y-2">
                <span className="text-sm font-medium text-slate-700">Max attempts (0 = unlimited)</span>
                <input
                  type="number"
                  min={0}
                  value={draft.max_attempts}
                  onChange={(event) => patch({ max_attempts: Number(event.target.value) })}
                  className={inputClass}
                />
              </label>
            </div>
            <label className="flex items-start gap-3 rounded-xl border border-slate-200 bg-white p-4">
              <input
                type="checkbox"
                checked={Boolean(draft.require_lessons_complete)}
                onChange={(event) => patch({ require_lessons_complete: event.target.checked })}
                className="mt-1 h-4 w-4 accent-[#011638]"
              />
              <span>
                <span className="block text-sm font-medium text-slate-700">Require all lessons complete</span>
                <span className="mt-1 block text-xs text-slate-500">Blocks submission until every course lesson is complete.</span>
              </span>
            </label>

            <ol className="space-y-3">
              {draft.questions.map((question, index) => (
                <QuestionEditor
                  key={question.id}
                  question={question}
                  index={index}
                  count={draft.questions.length}
                  onChange={(next) => patchQuestion(index, next)}
                  onMove={(direction) => moveQuestion(index, direction)}
                  onRemove={() => patch({ questions: draft.questions.filter((_, i) => i !== index) })}
                />
              ))}
            </ol>
            <button
              type="button"
              onClick={() => patch({ questions: [...draft.questions, emptyQuestion()] })}
              className="rounded-lg border border-slate-200 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
            >
              Add question
            </button>

            <div className="flex items-center gap-4 border-t border-slate-100 pt-5">
              <button type="submit" disabled={saving} className="rounded-lg bg-[#011638] px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-60">
                {saving ? 'Saving…' : 'Save Quiz'}
              </button>
              <span className="text-xs text-slate-500">{draft.questions.length} question{draft.questions.length === 1 ? '' : 's'}</span>
            </div>
          </div>
        ) : (
          <p className="mt-6 rounded-xl bg-slate-50 p-4 text-sm text-slate-500">Select a quiz or create a new one.</p>
        )}
        {message && <p role="status" className="mt-4 text-sm text-slate-700">{message}</p>}
      </form>

      <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 className="text-lg font-semibold text-[#011638]">New quiz</h2>
        <form onSubmit={createQuiz} className="mt-4 space-y-3">
          <label className="block space-y-2">
            <span className="text-sm font-medium text-slate-700">Title</span>
            <input
              type="text"
              value={newTitle}
              onChange={(event) => setNewTitle(event.target.value)}
              placeholder="Course verification quiz"
              className={inputClass}
            />
          </label>
          <button type="submit" disabled={saving || !newTitle.trim()} className="rounded-lg bg-[#011638] px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-60">
            Create Quiz
          </button>
        </form>
        <div className="mt-6 border-t border-slate-100 pt-5">
          <h3 className="text-sm font-semibold text-slate-700">Existing quizzes</h3>
          <ul className="mt-3 space-y-2">
            {quizzes.map((quiz) => (
              <li key={quiz.id}>
                <button
                  type="button"
                  onClick={() => setQuizId(quiz.id)}
                  className={`block w-full rounded-lg border p-3 text-left text-sm ${quiz.id === quizId ? 'border-[#b7c3f3] bg-slate-50' : 'border-slate-200 hover:bg-slate-50'}`}
                >
                  <span className="block font-medium text-slate-900">{quiz.title}</span>
                  <span className="block text-xs text-slate-500">{quiz.question_count} question{quiz.question_count === 1 ? '' : 's'}</span>
                </button>
              </li>
            ))}
            {!quizzes.length && <li className="text-sm text-slate-500">No quizzes yet.</li>}
          </ul>
        </div>
      </section>
    </div>
  );
}