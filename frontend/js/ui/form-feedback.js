// Shared form validation, inline feedback, and submit-button state helpers.
// Keeps validation and error messages close to the relevant form and
// prevents duplicate submissions across all dashboards.

/**
 * Ensure a `.form-message` live region exists inside the form.
 */
export function ensureFormMessage(form) {
  if (!form) return null;
  let box = form.querySelector('.form-message');
  if (!box) {
    box = document.createElement('div');
    box.className = 'form-message';
    box.setAttribute('role', 'alert');
    box.setAttribute('aria-live', 'polite');
    box.style.marginTop = '10px';
    form.appendChild(box);
  }
  return box;
}

/**
 * Clear previous validation highlights and inline form message.
 */
export function clearFormErrors(form) {
  if (!form) return;
  form.querySelectorAll('.is-invalid').forEach((el) => {
    el.classList.remove('is-invalid');
    el.removeAttribute('aria-invalid');
  });
  const box = form.querySelector('.form-message');
  if (box) {
    box.textContent = '';
    box.className = 'form-message';
    delete box.dataset.state;
  }
}

/**
 * Display an inline error message, highlight invalid field(s), and focus the first one.
 * @param {HTMLFormElement} form
 * @param {string} message
 * @param {HTMLElement|HTMLElement[]|null} [invalidFields]
 */
export function showFormError(form, message, invalidFields = null) {
  clearFormErrors(form);
  const fields = Array.isArray(invalidFields)
    ? invalidFields.filter(Boolean)
    : (invalidFields ? [invalidFields] : []);

  fields.forEach((field) => {
    field.classList.add('is-invalid');
    field.setAttribute('aria-invalid', 'true');
  });

  const box = ensureFormMessage(form);
  if (box) {
    box.textContent = message;
    box.dataset.state = 'error';
    box.className = 'form-message error';
  }

  if (fields.length > 0 && typeof fields[0].focus === 'function') {
    fields[0].focus();
  }
}

/**
 * Display an inline success or info message in the form.
 */
export function showFormMessage(form, message, type = 'info') {
  const box = ensureFormMessage(form);
  if (!box) return;
  box.textContent = message;
  box.dataset.state = type;
  box.className = `form-message ${type === 'error' ? 'error' : type === 'success' ? 'success' : 'info'}`;
}

/**
 * Disable a button with a loading label while an async operation runs,
 * always restoring it if it is still in the DOM when finished.
 */
export async function withButtonLoading(btn, loadingText, fn) {
  if (!btn) return fn();
  if (btn.disabled) return undefined;
  const originalText = btn.textContent;
  btn.disabled = true;
  if (loadingText) btn.textContent = loadingText;
  try {
    return await fn();
  } finally {
    if (btn.isConnected) {
      btn.disabled = false;
      btn.textContent = originalText;
    }
  }
}
