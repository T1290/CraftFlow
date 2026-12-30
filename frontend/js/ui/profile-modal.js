// Shared profile modal — displays the session user's details and allows
// self-service editing of name, email and phone via PUT /api/profile.

import { getCurrentUser } from '../core/auth.js';
import { escapeHtml } from '../core/utils.js';
import { openModal } from './overlays.js';
import { buildProfileEditForm } from './profile-edit.js';

export async function openProfileModal() {
  const user = (await getCurrentUser().catch(() => null)) || {};
  const name = user.full_name || user.name || user.username || 'Account';
  const role = user.role || 'USER';
  const email = user.email || '—';
  const username = user.username || '—';
  const status = user.account_status || '—';

  const body = document.createElement('div');
  body.innerHTML = `
    <div class="detail-grid">
      <div class="detail-item"><div class="detail-label">Full Name</div><div class="detail-value">${escapeHtml(name)}</div></div>
      <div class="detail-item"><div class="detail-label">Username</div><div class="detail-value">${escapeHtml(username)}</div></div>
      <div class="detail-item"><div class="detail-label">Email</div><div class="detail-value">${escapeHtml(email)}</div></div>
      <div class="detail-item"><div class="detail-label">Role</div><div class="detail-value">${escapeHtml(role)}</div></div>
      <div class="detail-item"><div class="detail-label">Account Status</div><div class="detail-value">${escapeHtml(status)}</div></div>
    </div>
    <hr class="divider" />
    <h4 class="small" style="margin:0 0 10px;">Edit Profile</h4>`;
  body.appendChild(buildProfileEditForm(user));
  body.insertAdjacentHTML('beforeend',
    '<p class="small faint" style="margin:12px 0 0;">To change your password, use <a href="../change-password.html">Change Password</a>.</p>');

  openModal({
    title: 'My Profile',
    sub: 'Your CraftFlow account details',
    body,
    wide: true,
    footer: `<button type="button" class="btn btn-secondary" data-close>Close</button>`,
  });
}
