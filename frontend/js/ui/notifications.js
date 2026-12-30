// Shared notification bell: unread badge + modal list.
// Backend: GET /api/notifications, POST /api/notifications/{id}/read,
// POST /api/notifications/read-all. Own notifications only (enforced server-side).

import { apiRequest } from '../core/api-client.js';
import { VERIFIED_ENDPOINTS } from '../core/endpoints.js';
import { formatDateTime } from '../core/utils.js';
import { openModal, toast } from './overlays.js';

let pollTimer = null;

function el(tag, cls, text) {
  const n = document.createElement(tag);
  if (cls) n.className = cls;
  if (text !== undefined) n.textContent = text;
  return n;
}

async function fetchNotifications() {
  const res = await apiRequest(VERIFIED_ENDPOINTS.notifications.list);
  const data = res?.data || {};
  return {
    items: Array.isArray(data.items) ? data.items : [],
    unread: Number(data.unread_count) || 0,
  };
}

function renderBadge(badge, unread) {
  if (!badge) return;
  badge.textContent = unread > 99 ? '99+' : String(unread);
  badge.classList.toggle('hidden', unread <= 0);
}

async function markRead(id) {
  try {
    await apiRequest(VERIFIED_ENDPOINTS.notifications.markRead(id), { method: 'POST' });
  } catch { /* non-fatal */ }
}

async function openNotificationsModal() {
  const body = el('div');
  body.innerHTML = '<p class="small muted">Loading…</p>';
  const footer = document.createElement('div');
  footer.style.cssText = 'display:flex;justify-content:flex-end;gap:10px;';
  footer.innerHTML = '<button type="button" class="btn btn-secondary" data-close>Close</button>';
  const allBtn = el('button', 'btn btn-primary', 'Mark all as read');
  allBtn.type = 'button';
  footer.prepend(allBtn);

  const { close } = openModal({ title: 'Notifications', body, footer, wide: true });

  try {
    const { items } = await fetchNotifications();
    body.replaceChildren();
    if (!items.length) {
      body.appendChild(el('p', 'muted', 'No notifications yet.'));
      return;
    }
    const list = el('div');
    list.style.cssText = 'display:flex;flex-direction:column;gap:8px;';
    items.forEach((n) => {
      const card = el('div', 'card card-pad');
      card.style.padding = '12px 14px';
      if (!Number(n.is_read)) card.style.borderLeft = '3px solid var(--color-primary, #4f7cff)';
      const titleRow = el('div');
      titleRow.style.cssText = 'display:flex;justify-content:space-between;gap:10px;';
      titleRow.append(
        el('strong', null, n.title || 'Notification'),
        el('span', 'small faint', formatDateTime(n.created_at)),
      );
      card.appendChild(titleRow);
      card.appendChild(el('div', 'small muted mt-2', n.message || ''));
      if (!Number(n.is_read)) {
        const markBtn = el('button', 'btn btn-ghost btn-sm mt-2', 'Mark as read');
        markBtn.type = 'button';
        markBtn.addEventListener('click', async () => {
          markBtn.disabled = true;
          await markRead(n.notification_id);
          card.style.borderLeft = '';
          markBtn.remove();
          refreshBadge();
        });
        card.appendChild(markBtn);
      }
      list.appendChild(card);
    });
    body.appendChild(list);
  } catch (err) {
    body.replaceChildren(el('p', 'small muted', err?.message || 'Unable to load notifications.'));
  }

  allBtn.addEventListener('click', async () => {
    allBtn.disabled = true;
    try {
      await apiRequest(VERIFIED_ENDPOINTS.notifications.markAllRead, { method: 'POST' });
      toast('All notifications marked as read.', 'success');
      close();
      refreshBadge();
    } catch (err) {
      toast(err?.message || 'Unable to update notifications.', 'error');
      allBtn.disabled = false;
    }
  });
}

async function refreshBadge() {
  const badge = document.getElementById('notif-badge');
  try {
    const { unread } = await fetchNotifications();
    renderBadge(badge, unread);
  } catch { /* silent — notifications are non-critical */ }
}

/**
 * Wire the notification bell. Call once from initShell.
 * Expects #notif-btn and #notif-badge elements in the topbar.
 */
export function initNotifications() {
  const btn = document.getElementById('notif-btn');
  if (!btn) return;
  btn.addEventListener('click', () => { openNotificationsModal(); refreshBadge(); });
  refreshBadge();
  if (pollTimer) clearInterval(pollTimer);
  pollTimer = setInterval(refreshBadge, 60000);
}
