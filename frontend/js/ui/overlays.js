// Shared overlay widgets: toasts, confirmation dialogs, modal builder.
// All built on native <dialog> so keyboard/ESC behavior stays accessible.

import { escapeHtml } from '../core/utils.js';

/* ---------------- Toasts ---------------- */

let toastRegion = null;

function ensureToastRegion() {
  if (toastRegion) return toastRegion;
  toastRegion = document.createElement('div');
  toastRegion.className = 'toast-region';
  toastRegion.setAttribute('aria-live', 'polite');
  document.body.appendChild(toastRegion);
  return toastRegion;
}

export function toast(message, type = 'info', durationMs = 4200) {
  const region = ensureToastRegion();
  const el = document.createElement('div');
  el.className = `toast ${type}`;
  el.setAttribute('role', 'status');
  el.innerHTML = `<span class="toast-dot" aria-hidden="true"></span><span>${escapeHtml(message)}</span>`;
  region.appendChild(el);
  setTimeout(() => {
    el.style.opacity = '0';
    el.style.transition = 'opacity .3s';
    setTimeout(() => el.remove(), 320);
  }, durationMs);
  return el;
}

/* ---------------- Generic modal ---------------- */

/**
 * Build a styled modal dialog.
 * @param {object} opts { title, sub, wide, body (Node|string|HTML), footer (Node|HTML), onClose }
 * @returns {{ dialog, body, footer, close }}
 */
export function openModal({ title = '', sub = '', wide = false, body = '', footer = null, onClose = null } = {}) {
  const dialog = document.createElement('dialog');
  dialog.className = `modal${wide ? ' wide' : ''}`;

  const header = document.createElement('div');
  header.className = 'modal-header';
  header.innerHTML = `
    <div>
      <h3>${escapeHtml(title)}</h3>
      ${sub ? `<div class="modal-sub">${escapeHtml(sub)}</div>` : ''}
    </div>`;
  const closeBtn = document.createElement('button');
  closeBtn.type = 'button';
  closeBtn.className = 'modal-close';
  closeBtn.setAttribute('aria-label', 'Close dialog');
  closeBtn.innerHTML = '&times;';
  header.appendChild(closeBtn);

  const bodyEl = document.createElement('div');
  bodyEl.className = 'modal-body';
  if (body instanceof Node) bodyEl.appendChild(body); else bodyEl.innerHTML = body;

  dialog.appendChild(header);
  dialog.appendChild(bodyEl);

  let footerEl = null;
  if (footer) {
    footerEl = document.createElement('div');
    footerEl.className = 'modal-footer';
    if (footer instanceof Node) footerEl.appendChild(footer); else footerEl.innerHTML = footer;
    dialog.appendChild(footerEl);
  }

  const close = () => dialog.close();
  closeBtn.addEventListener('click', close);
  dialog.addEventListener('close', () => {
    dialog.remove();
    onClose?.();
  });
  dialog.addEventListener('click', (e) => { if (e.target === dialog) close(); });

  document.body.appendChild(dialog);
  footerEl?.querySelectorAll('[data-close]').forEach((b) => b.addEventListener('click', close));
  dialog.showModal();
  return { dialog, body: bodyEl, footer: footerEl, close };
}

/* ---------------- Confirmation dialog ---------------- */

/**
 * Promise-based confirm. Resolves true when confirmed.
 * @param {object} opts { title, message, confirmLabel, cancelLabel, danger }
 */
export function confirmAction({
  title = 'Please Confirm',
  message = '',
  confirmLabel = 'Confirm',
  cancelLabel = 'Cancel',
  danger = false,
} = {}) {
  return new Promise((resolve) => {
    let settled = false;
    const done = (v) => { if (!settled) { settled = true; resolve(v); } };
    const body = document.createElement('div');
    body.innerHTML = `<p style="font-size:var(--text-sm);color:var(--color-muted);margin:0;">${escapeHtml(message)}</p>`;

    const footer = document.createElement('div');
    footer.style.cssText = 'display:flex;justify-content:flex-end;gap:10px;';
    const cancelBtn = document.createElement('button');
    cancelBtn.type = 'button';
    cancelBtn.className = 'btn btn-secondary';
    cancelBtn.textContent = cancelLabel;
    const okBtn = document.createElement('button');
    okBtn.type = 'button';
    okBtn.className = `btn ${danger ? 'btn-danger' : 'btn-primary'}`;
    okBtn.textContent = confirmLabel;
    footer.append(cancelBtn, okBtn);

    const { close } = openModal({ title, body, footer });
    cancelBtn.addEventListener('click', () => { close(); done(false); });
    okBtn.addEventListener('click', () => { close(); done(true); });
    // dialog 'close' also fires on ESC / backdrop — treat as cancel if unresolved
    const dialog = okBtn.closest('dialog');
    dialog?.addEventListener('close', () => done(false));
  });
}

/* ---------------- Notice (info) modal ---------------- */

export function noticeModal(title, message) {
  return openModal({
    title,
    body: `<p style="font-size:var(--text-sm);color:var(--color-muted);margin:0;">${escapeHtml(message)}</p>`,
    footer: `<button type="button" class="btn btn-secondary" data-close>Close</button>`,
  }).dialog;
}
