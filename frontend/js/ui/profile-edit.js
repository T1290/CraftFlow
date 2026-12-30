// Shared self-service profile editing (PUT /api/profile).
// Editable fields: full_name, email, phone_number.
// Username, role and account status are never editable here.

import { apiRequest } from '../core/api-client.js';
import { VERIFIED_ENDPOINTS } from '../core/endpoints.js';
import { escapeHtml } from '../core/utils.js';
import { toast } from './overlays.js';
import { clearFormErrors, showFormError, showFormMessage, withButtonLoading } from './form-feedback.js';

function normalizeProfileField(value) {
  if (value === null || value === undefined) return null;
  const trimmed = String(value).trim();
  return trimmed === '' ? null : trimmed;
}

/**
 * Build the profile edit form element.
 * @param {object} user current session user
 * @param {Function} [onSaved] called after a successful save
 */
export function buildProfileEditForm(user, onSaved = null) {
  const form = document.createElement('form');
  form.noValidate = true;
  const original = {
    full_name: normalizeProfileField(user.full_name),
    email: normalizeProfileField(user.email),
    phone_number: normalizeProfileField(user.phone_number),
  };
  form.innerHTML = `
    <div class="form-row">
      <div class="field"><label for="pe-name">Full Name *</label>
        <input class="input" id="pe-name" name="full_name" required maxlength="100" placeholder="Enter your full name" value="${escapeHtml(user.full_name || '')}" /></div>
      <div class="field"><label for="pe-username">Username</label>
        <input class="input" id="pe-username" value="${escapeHtml(user.username || '')}" disabled /></div>
    </div>
    <div class="form-row">
      <div class="field"><label for="pe-email">Email</label>
        <input class="input" id="pe-email" name="email" type="email" maxlength="100" placeholder="e.g. yourname@gmail.com" value="${escapeHtml(user.email || '')}" /></div>
      <div class="field"><label for="pe-phone">Phone</label>
        <input class="input" id="pe-phone" name="phone_number" maxlength="20" placeholder="e.g. 09XXXXXXXX" value="${escapeHtml(user.phone_number || '')}" /></div>
    </div>
    <p class="small faint" id="pe-note" style="margin:0 0 10px;">Changing your email address will require re-verification.</p>
    <button type="submit" class="btn btn-primary" id="pe-submit">Save Profile</button>`;

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    clearFormErrors(form);
    const submit = form.querySelector('#pe-submit');
    const nameEl = form.querySelector('#pe-name');
    const emailEl = form.querySelector('#pe-email');
    const phoneEl = form.querySelector('#pe-phone');
    const fullName = normalizeProfileField(nameEl.value);
    const email = normalizeProfileField(emailEl.value);
    const phone = normalizeProfileField(phoneEl.value);

    if (!fullName) { showFormError(form, 'Please enter your full name.', nameEl); return; }
    if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      showFormError(form, 'Please enter a valid email address.', emailEl); return;
    }

    if (
      fullName === original.full_name
      && email === original.email
      && phone === original.phone_number
    ) {
      showFormMessage(form, 'No changes to save.', 'info');
      return;
    }

    await withButtonLoading(submit, 'Saving…', async () => {
      try {
        const res = await apiRequest(VERIFIED_ENDPOINTS.profile.update, {
          method: 'PUT',
          body: { full_name: fullName, email, phone_number: phone },
        });
        const updated = res?.data?.user || {};
        const saved = {
          full_name: normalizeProfileField(updated.full_name ?? fullName),
          email: normalizeProfileField(updated.email ?? email),
          phone_number: normalizeProfileField(updated.phone_number ?? phone),
        };
        nameEl.value = saved.full_name ?? '';
        emailEl.value = saved.email ?? '';
        phoneEl.value = saved.phone_number ?? '';
        Object.assign(user, updated);
        original.full_name = saved.full_name;
        original.email = saved.email;
        original.phone_number = saved.phone_number;
        showFormMessage(form, res?.message || 'Profile updated successfully.', 'success');
        toast(res?.message || 'Profile updated successfully.', 'success');
        if (typeof onSaved === 'function') onSaved(updated);
      } catch (err) {
        showFormError(form, err?.message || 'Unable to update profile. Please try again.');
      }
    });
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
