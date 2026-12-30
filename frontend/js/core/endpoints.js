// Verified backend endpoints (backend/index.php routes).
// Anything not listed here has no backend support and must render an
// explicit "unavailable" state rather than fake data.

const API = '/';

export const VERIFIED_ENDPOINTS = {
  auth: {
    login: `${API}auth/login`,
    register: `${API}auth/register`,
    logout: `${API}auth/logout`,
    me: `${API}auth/me`,
    changePassword: `${API}auth/change-password`,
    forgotPassword: `${API}auth/forgot-password`,
    validateResetToken: `${API}auth/reset-password/validate`,
    resetPassword: `${API}auth/reset-password`,
    verifyEmail: `${API}auth/verify-email`,
    resendVerification: `${API}auth/resend-verification`,
  },
  services: {
    list: `${API}services`,
    create: `${API}services`,
    detail: (id) => `${API}services/${id}`,
  },
  appointments: {
    list: `${API}appointments`,
    create: `${API}appointments`,
    detail: (id) => `${API}appointments/${id}`,
    update: (id) => `${API}appointments/${id}`,
    remove: (id) => `${API}appointments/${id}`,
    approve: (id) => `${API}appointments/${id}/approve`,
    reject: (id) => `${API}appointments/${id}/reject`,
    reschedule: (id) => `${API}appointments/${id}/reschedule`,
    cancel: (id) => `${API}appointments/${id}/cancel`,
    complete: (id) => `${API}appointments/${id}/complete`,
    noShow: (id) => `${API}appointments/${id}/no-show`,
    assignWorker: (id) => `${API}appointments/${id}/assign-worker`,
    availability: `${API}appointments/availability`,
    history: (id) => `${API}appointments/history/${id}`,
  },
  orders: {
    list: `${API}orders`,
    create: `${API}orders`,
    detail: (id) => `${API}orders/${id}`,
    pricing: (id) => `${API}orders/${id}/pricing`,
    delivery: (id) => `${API}orders/${id}/delivery`,
  },
  deliveries: {
    list: `${API}deliveries`,
  },
  tasks: {
    list: `${API}tasks`,
    create: `${API}tasks`,
    detail: (id) => `${API}tasks/${id}`,
    update: (id) => `${API}tasks/${id}`,
  },
  inventory: {
    materials: `${API}inventory/materials`,
    material: (id) => `${API}inventory/materials/${id}`,
    transactions: `${API}inventory/transactions`,
  },
  reports: {
    summary: `${API}reports/summary`,
  },
  auditLogs: {
    list: `${API}audit-logs`,
  },
  customers: {
    list: `${API}customers`,
  },
  profile: {
    update: `${API}profile`,
  },
  notifications: {
    list: `${API}notifications`,
    markRead: (id) => `${API}notifications/${id}/read`,
    markAllRead: `${API}notifications/read-all`,
  },
  payments: {
    list: `${API}payments`,
    create: `${API}payments`,
    approve: (id) => `${API}payments/${id}/approve`,
    reject: (id) => `${API}payments/${id}/reject`,
    record: `${API}payments/record`,
  },
  workers: {
    list: `${API}workers`,
    create: `${API}workers`,
    detail: (id) => `${API}workers/${id}`,
    update: (id) => `${API}workers/${id}`,
    status: (id) => `${API}workers/${id}/status`,
    remove: (id) => `${API}workers/${id}`,
  },
  dashboard: {
    customer: `${API}dashboard/customer`,
    manager: `${API}dashboard/manager`,
    worker: `${API}dashboard/worker`,
  },
};

// Backend capabilities intentionally not exposed as product features.
export const UNVERIFIED_MODULES = {};
