// Shared self-service profile editing (PUT /api/profile).
// Editable fields: full_name, email, phone_number.
// Username, role and account status are never editable here.

import { apiRequest } from '../core/api-client.js';
import { VERIFIED_ENDPOINTS } from '../core/endpoints.js';
import { escapeHtml } from '../core/utils.js';
import { toast } from './overlays.js';

/**
 * Build the profile edit form element.
 * @param {object} user current session user
 * @param {Function} [onSaved] called after a successful save
 */
export function buildProfileEditForm(user, onSaved = null) {
  const form = document.createElement('form');
  form.noValidate = true;
  form.innerHTML = `
    <div class="form-row">
      <div class="field"><label for="pe-name">Full Name *</label>
        <input class="input" id="pe-name" name="full_name" required maxlength="100" value="${escapeHtml(user.full_name || '')}" /></div>
      <div class="field"><label for="pe-username">Username</label>
        <input class="input" id="pe-username" value="${escapeHtml(user.username || '')}" disabled /></div>
    </div>
    <div class="form-row">
      <div class="field"><label for="pe-email">Email</label>
        <input class="input" id="pe-email" name="email" type="email" maxlength="100" value="${escapeHtml(user.email || '')}" /></div>
      <div class="field"><label for="pe-phone">Phone</label>
        <input class="input" id="pe-phone" name="phone_number" maxlength="20" value="${escapeHtml(user.phone_number || '')}" /></div>
    </div>
    <p class="small faint" id="pe-note" style="margin:0 0 10px;">Changing your email address will require re-verification.</p>
    <button type="submit" class="btn btn-primary" id="pe-submit">Save Profile</button>`;

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const submit = form.querySelector('#pe-submit');
    const fullName = form.querySelector('#pe-name').value.trim();
    const email = form.querySelector('#pe-email').value.trim();
    const phone = form.querySelector('#pe-phone').value.trim();

    if (!fullName) { toast('Full name is required.', 'warning'); return; }
    if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      toast('Enter a valid email address.', 'warning'); return;
    }

    submit.disabled = true;
    submit.textContent = 'Saving…';
    try {
      const res = await apiRequest(VERIFIED_ENDPOINTS.profile.update, {
        method: 'PUT',
        body: { full_name: fullName, email: email || null, phone_number: phone || null },
      });
      const updated = res?.data?.user || {};
      Object.assign(user, updated);
      toast(res?.message || 'Profile updated.', 'success');
      if (typeof onSaved === 'function') onSaved(updated);
    } catch (err) {
      toast(err?.message || 'Unable to update profile.', 'error');
    } finally {
      submit.disabled = false;
      submit.textContent = 'Save Profile';
    }
  });

  return form;
}

/**
 * Render the edit form into a container element.
 */
export function renderProfileEdit(container, user, onSaved = null) {
  if (!container) return;
  container.replaceChildren(buildProfileEditForm(user, onSaved));
}
