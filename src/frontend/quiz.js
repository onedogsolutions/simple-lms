import './quiz.css';

(() => {
  const config = window.simpleLMSQuiz;
  const root = document.querySelector('[data-simple-lms-quiz]');
  if (!config || !root) return;

  const quizId = Number(root.dataset.quizId || config.quizId);
  if (!quizId) return;

  const messages = config.messages || {};
  let state = null;
  let submitting = false;

  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
  }

  function clear() {
    root.replaceChildren();
  }

  function status(message, kind = '') {
    const region = el('p', `simple-lms-quiz__status${kind ? ` simple-lms-quiz__status--${kind}` : ''}`, message);
    region.setAttribute('role', 'status');
    region.setAttribute('aria-live', 'polite');
    return region;
  }

  function certificateLink(url) {
    const link = el('a', 'simple-lms-quiz__certificate', messages.certificate || 'Download certificate');
    link.href = url;
    return link;
  }

  async function api(path, options = {}) {
    const response = await fetch(`${config.restUrl}${path}`, {
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'X-WP-Nonce': config.nonce,
      },
      ...options,
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(payload.message || messages.error || 'Request failed.');
    return payload;
  }

  function renderLocked() {
    clear();
    root.append(el('h2', 'simple-lms-quiz__title', state.title));
    const percent = state.progress?.percent ?? 0;
    root.append(status(`${messages.locked || 'Complete every lesson to unlock the quiz.'} (${percent}%)`, 'locked'));
  }

  function renderVerified() {
    clear();
    root.append(el('h2', 'simple-lms-quiz__title', state.title));
    root.append(status(messages.passed || 'You passed.', 'passed'));
    if (state.certificate_url) root.append(certificateLink(state.certificate_url));
  }

  function renderExhausted() {
    clear();
    root.append(el('h2', 'simple-lms-quiz__title', state.title));
    root.append(status(messages.noAttempts || 'No quiz attempts remain.', 'locked'));
  }

  function questionField(question, index) {
    const field = el('fieldset', 'simple-lms-quiz__question');
    field.append(el('legend', 'simple-lms-quiz__prompt', `${index + 1}. ${question.prompt}`));
    const multiple = question.type === 'multi_choice';
    const attestation = question.type === 'attestation';
    const inputType = multiple || attestation ? 'checkbox' : 'radio';

    for (const option of question.options || []) {
      const label = el('label', 'simple-lms-quiz__option');
      const input = document.createElement('input');
      input.type = inputType;
      input.name = `slms-quiz-${question.id}`;
      input.value = option.id;
      input.dataset.questionId = question.id;
      if (attestation) input.value = 'agree';
      label.append(input, el('span', '', option.label));
      field.append(label);
    }
    return field;
  }

  function collectAnswers(form) {
    const answers = {};
    for (const question of state.questions) {
      const inputs = [...form.querySelectorAll(`[data-question-id="${question.id}"]`)];
      const checked = inputs.filter((input) => input.checked).map((input) => input.value);
      if (question.type === 'multi_choice') answers[question.id] = checked;
      else if (question.type === 'attestation') answers[question.id] = checked.includes('agree');
      else answers[question.id] = checked[0] ?? '';
    }
    return answers;
  }

  function unanswered(answers) {
    return state.questions.filter((question) => {
      const value = answers[question.id];
      return Array.isArray(value) ? value.length === 0 : value === '' || value === false;
    });
  }

  function stateField() {
    const wrap = el('div', 'simple-lms-quiz__state');
    const label = el('label', 'simple-lms-quiz__state-label', messages.confirmState || 'Confirm your state for certificate compliance');
    const select = document.createElement('select');
    select.name = 'slms-quiz-state';
    select.dataset.quizState = '';
    select.className = 'simple-lms-quiz__state-select';
    const placeholder = el('option', '', messages.selectState || 'Select your state…');
    placeholder.value = '';
    select.append(placeholder);
    for (const item of state.states || []) {
      const option = el('option', '', `${item.name} (${item.code})`);
      option.value = item.code;
      if (item.code === state.student_state) option.selected = true;
      select.append(option);
    }
    label.htmlFor = 'slms-quiz-state';
    select.id = 'slms-quiz-state';
    wrap.append(label, select, el('p', 'simple-lms-quiz__state-hint', messages.stateHint || ''));
    return wrap;
  }

  async function submit(event) {
    event.preventDefault();
    if (submitting) return;
    const form = event.currentTarget;
    const answers = collectAnswers(form);
    if (unanswered(answers).length) {
      form.querySelector('[data-quiz-feedback]')?.replaceChildren(
        status(messages.required || 'Answer every question before submitting.', 'error'),
      );
      return;
    }
    const stateSelect = form.querySelector('[data-quiz-state]');
    const chosenState = stateSelect?.value || '';
    if ((state.states || []).length && !chosenState) {
      form.querySelector('[data-quiz-feedback]')?.replaceChildren(
        status(messages.stateRequired || 'Select your state before submitting.', 'error'),
      );
      return;
    }

    submitting = true;
    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    button.textContent = messages.submitting || 'Grading…';

    try {
      // Persist the confirmed compliance state before grading so issuance
      // freezes the right Base/Override variant.
      if (chosenState && chosenState !== state.student_state) {
        await api('/me/state', { method: 'POST', body: JSON.stringify({ state: chosenState }) });
        state.student_state = chosenState;
      }
      const result = await api(`/quizzes/${quizId}/submit`, {
        method: 'POST',
        body: JSON.stringify({ answers }),
      });
      renderResult(result);
    } catch (error) {
      form.querySelector('[data-quiz-feedback]')?.replaceChildren(status(error.message, 'error'));
      button.disabled = false;
      button.textContent = messages.submit || 'Submit answers';
    } finally {
      submitting = false;
    }
  }

  function renderResult(result) {
    clear();
    root.append(el('h2', 'simple-lms-quiz__title', state.title));
    const passed = Boolean(result.passed);
    const summary = `${passed ? messages.passed || 'You passed.' : messages.failed || 'You did not pass.'} ${result.score}% (${messages.passMark || 'pass mark'}: ${result.pass_percentage}%).`;
    root.append(status(summary, passed ? 'passed' : 'failed'));

    if (passed && result.certificate_url) {
      root.append(certificateLink(result.certificate_url));
    }
    if (!passed && result.attempts_remaining !== 0) {
      const retry = el('button', 'simple-lms-quiz__retry', messages.retry || 'Try again');
      retry.type = 'button';
      retry.addEventListener('click', () => {
        state.attempts_used = result.attempts_used;
        state.attempts_remaining = result.attempts_remaining;
        renderForm();
      });
      root.append(retry);
    }
    if (!passed && result.attempts_remaining === 0) {
      root.append(status(messages.noAttempts || 'No quiz attempts remain.', 'locked'));
    }
    document.dispatchEvent(new CustomEvent('simple_lms:quiz-submitted', { detail: result }));
  }

  function renderForm() {
    clear();
    root.append(el('h2', 'simple-lms-quiz__title', state.title));
    const meta = el('p', 'simple-lms-quiz__meta', `${messages.passMark || 'Pass mark'}: ${state.pass_percentage}%`);
    if (state.attempts_remaining !== null && state.attempts_remaining !== undefined) {
      meta.textContent += ` · ${messages.attemptsRemaining || 'Attempts remaining'}: ${state.attempts_remaining}`;
    }
    root.append(meta);

    const form = el('form', 'simple-lms-quiz__form');
    form.noValidate = true;
    if ((state.states || []).length) form.append(stateField());
    state.questions.forEach((question, index) => form.append(questionField(question, index)));
    const feedback = el('div', 'simple-lms-quiz__feedback');
    feedback.dataset.quizFeedback = '';
    form.append(feedback);
    const button = el('button', 'simple-lms-quiz__submit', messages.submit || 'Submit answers');
    button.type = 'submit';
    form.append(button);
    form.addEventListener('submit', submit);
    root.append(form);
  }

  function render() {
    if (!config.loggedIn) {
      clear();
      root.append(status(messages.signIn || 'Sign in to take this quiz.', 'locked'));
      return;
    }
    if (state.verified) return renderVerified();
    if (state.locked) return renderLocked();
    if (state.attempts_remaining === 0) return renderExhausted();
    if (!state.questions?.length) {
      clear();
      root.append(status(messages.error || 'The quiz could not be loaded.', 'error'));
      return;
    }
    renderForm();
  }

  api(`/quizzes/${quizId}`)
    .then((payload) => {
      state = payload;
      render();
    })
    .catch((error) => {
      clear();
      root.append(status(error.message, 'error'));
    });
})();