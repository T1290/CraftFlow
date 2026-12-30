// Shared dashboard shell behavior: auth guard, section navigation,
// responsive sidebar, refresh, logout, profile entry point.
// Role shells call initShell() then load their own data.

import { requireAuth, logout as authLogout, getCurrentUser } from '../core/auth.js';
import { openProfileModal } from '../ui/profile-modal.js';
import { initNotifications } from '../ui/notifications.js';
import { confirmAction, toast } from '../ui/overlays.js';
import { escapeHtml, initials } from '../core/utils.js';

/**
 * @param {object} opts
 * @param {string} opts.role        expected role ('CUSTOMER' | 'MANAGER' | 'WORKER')
 * @param {object} opts.sections    map sectionKey -> { title, subtitle }
 * @param {Function} [opts.onRefresh] async loader invoked by the refresh button
 * @param {string} [opts.defaultSection] first section key
 */
export async function initShell({ role, sections, onRefresh = null, defaultSection = null }) {
  const user = await requireAuth(role);
  if (!user) return null;

  const sidebar = document.getElementById('sidebar');
  const menuBtn = document.getElementById('menu-btn');
  const sidebarToggle = document.getElementById('sidebar-toggle');
  const nav = document.getElementById('sidebar-nav');
  const titleEl = document.getElementById('page-title');
  const subtitleEl = document.getElementById('page-subtitle');
  const refreshBtn = document.getElementById('refresh-btn');
  const logoutBtn = document.getElementById('logout-btn');
  const profileBtn = document.getElementById('profile-btn');
  const statusBanner = document.getElementById('status-banner');

  // ---- User identity ----
  const displayName = user.full_name || user.name || user.username || 'User';
  document.querySelectorAll('[data-user-name]').forEach((el) => { el.textContent = displayName; });
  document.querySelectorAll('[data-user-role]').forEach((el) => { el.textContent = String(user.role || '').replace(/_/g, ' '); });
  document.querySelectorAll('[data-user-initials]').forEach((el) => { el.textContent = initials(displayName); });
  document.querySelectorAll('[data-user-email]').forEach((el) => { el.textContent = user.email || ''; });

  // ---- Section switching ----
  const sectionEls = Array.from(document.querySelectorAll('.cf-section'));
  const navItems = nav ? Array.from(nav.querySelectorAll('[data-section]')) : [];

  function showSection(key, { updateHash = true } = {}) {
    const meta = sections[key];
    const target = document.getElementById(`section-${key}`);
    if (!target) return;

    sectionEls.forEach((s) => s.classList.toggle('active', s.id === `section-${key}`));
    navItems.forEach((item) => item.classList.toggle('active', item.dataset.section === key));

    if (titleEl) titleEl.textContent = meta?.title || key;
    if (subtitleEl) subtitleEl.textContent = meta?.subtitle || '';

    sidebar?.classList.remove('open');
    if (updateHash) history.replaceState(null, '', `#${key}`);
  }

  nav?.addEventListener('click', (event) => {
    const item = event.target.closest('[data-section]');
    if (!item) return;
    showSection(item.dataset.section);
  });
  document.addEventListener('click', (event) => {
    const goto = event.target.closest('[data-goto]');
    if (goto && sections[goto.dataset.goto]) showSection(goto.dataset.goto);
  });

  // deep-link: #section opens that section on load
  const initial = (location.hash || '').replace('#', '');
  showSection(sections[initial] ? initial : (defaultSection || Object.keys(sections)[0] || ''), { updateHash: false });

  // ---- Sidebar behavior ----
  menuBtn?.addEventListener('click', () => sidebar?.classList.toggle('open'));
  sidebarToggle?.addEventListener('click', () => {
    const collapsed = sidebar?.classList.toggle('collapsed') ?? false;
    sidebarToggle.textContent = collapsed ? '›' : '‹';
    const label = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
    sidebarToggle.setAttribute('aria-label', label);
    sidebarToggle.title = label;
  });
  document.addEventListener('click', (event) => {
    if (window.innerWidth <= 960 && sidebar?.classList.contains('open')
        && !sidebar.contains(event.target) && !menuBtn?.contains(event.target)) {
      sidebar.classList.remove('open');
    }
  });

  // ---- Topbar actions ----
  refreshBtn?.addEventListener('click', async () => {
    if (!onRefresh) { location.reload(); return; }
    refreshBtn.disabled = true;
    const original = refreshBtn.innerHTML;
    refreshBtn.innerHTML = '<span class="spinner" aria-hidden="true"></span> Refreshing…';
    try {
      await onRefresh();
      toast('Dashboard refreshed.', 'success', 2200);
    } catch (err) {
      showBanner(err?.message || 'Refresh failed.', true);
    } finally {
      refreshBtn.disabled = false;
      refreshBtn.innerHTML = original;
    }
  });

  profileBtn?.addEventListener('click', () => openProfileModal());
  initNotifications();
  document.querySelectorAll('[data-open-profile]').forEach((el) => {
    el.addEventListener('click', (e) => { e.preventDefault(); openProfileModal(); });
  });

  logoutBtn?.addEventListener('click', async () => {
    const ok = await confirmAction({
      title: 'Sign Out',
      message: 'Are you sure you want to sign out of CraftFlow?',
      confirmLabel: 'Sign Out',
    });
    if (!ok) return;
    logoutBtn.disabled = true;
    await authLogout();
  });

  // ---- Status banner helper (exposed to role shells) ----
  function showBanner(message, isError = false) {
    if (!statusBanner) return;
    statusBanner.textContent = message;
    statusBanner.dataset.state = isError ? 'error' : 'info';
    statusBanner.classList.remove('hidden');
  }
  function hideBanner() { statusBanner?.classList.add('hidden'); }

  return {
    user,
    showSection,
    showBanner,
    hideBanner,
    getCurrentUser: () => getCurrentUser(),
  };
}

/** Render a professional "not available yet" state inside a container. */
export function renderUnavailable(container, title, reason) {
  if (!container) return;
  container.innerHTML = `
    <div class="empty-state">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16.5v.5"/>
      </svg>
      <strong>${escapeHtml(title)}</strong>
      <p>${escapeHtml(reason)}</p>
    </div>`;
}
