import { getCurrentUser, logout } from '../core/auth.js';

export function mountProfileUI({
  mountSelector = '#headerAccount',
  changePasswordHref = '../change-password.html',
  onSaveProfile = null,
} = {}) {
  const host = document.querySelector(mountSelector);
  if (!host) return;

  const user = getCurrentUser() || {};
  const name = user.name || user.full_name || user.username || 'Account';
  const role = user.role || 'USER';
  const email = user.email || '';

  host.innerHTML = `
    <span class="badge">${escapeHtml(role)}</span>
    <button type="button" class="btn btn-sm" id="openProfileBtn">${escapeHtml(name)}</button>
    <a class="btn btn-sm" href="${changePasswordHref}">Password</a>
    <button type="button" class="btn btn-sm" id="profileLogoutBtn">Logout</button>
  `;

  let modal = document.getElementById('sharedProfileModal');
  if (!modal) {
    modal = document.createElement('dialog');
    modal.id = 'sharedProfileModal';
    modal.className = 'modal';
    modal.innerHTML = `
      <form method="dialog" id="sharedProfileForm" class="card card-body" style="min-width:320px;">
        <h3>Profile</h3>
        <label>Role <input type="text" id="profRole" disabled /></label>
        <label>Email <input type="email" id="profEmail" disabled /></label>
        <label>Display Name <input type="text" id="profName" required /></label>
        <p id="profStatus" class="kpi-meta"></p>
        <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:12px;">
          <button type="button" class="btn" id="closeProfileBtn">Close</button>
          <button type="submit" class="btn btn-primary" id="saveProfileBtn">Save</button>
        </div>
      </form>
    `;
    document.body.appendChild(modal);
  }

  host.querySelector('#profileLogoutBtn')?.addEventListener('click', () => logout());
  host.querySelector('#openProfileBtn')?.addEventListener('click', () => {
    modal.querySelector('#profRole').value = role;
    modal.querySelector('#profEmail').value = email;
    modal.querySelector('#profName').value = name;
    modal.querySelector('#profStatus').textContent = onSaveProfile
      ? ''
      : 'Profile updates are not wired to a backend endpoint yet.';
    modal.querySelector('#saveProfileBtn').disabled = !onSaveProfile;
    modal.showModal();
  });

  modal.querySelector('#closeProfileBtn')?.addEventListener('click', () => modal.close());
  modal.querySelector('#sharedProfileForm')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!onSaveProfile) return;
    const nextName = modal.querySelector('#profName').value.trim();
    await onSaveProfile({ name: nextName });
    modal.close();
    mountProfileUI({ mountSelector, changePasswordHref, onSaveProfile });
  });
}

function escapeHtml(v) {
  return String(v).replace(/[&<>"']/g, (c) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  }[c]));
}