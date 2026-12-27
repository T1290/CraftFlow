"use strict";

/* =========================================
   CRAFTFLOW - MANAGER DASHBOARD
   ========================================= */

const API_BASE = "../../../backend/index.php/api";
const DASHBOARD_URL = "../../index.html";

const nav = document.getElementById("mgr-nav");
const sidebar = document.querySelector(".mgr-sidebar");

const pageTitle = document.getElementById("mgr-page-title");
const pageSubtitle = document.getElementById("mgr-page-subtitle");

const statusBanner = document.getElementById("mgr-status-banner");

const refreshButton = document.getElementById("mgr-refresh-btn");
const logoutButton = document.getElementById("mgr-logout-btn");
const menuButton = document.getElementById("mgr-menu-btn");
const primaryAction = document.getElementById("mgr-primary-action");

const modal = document.getElementById("mgr-modal");
const modalTitle = document.getElementById("mgr-modal-title");
const modalBody = document.getElementById("mgr-modal-body");
const modalCancel = document.getElementById("mgr-modal-cancel");

const pageInformation = {
    overview: {
        title: "Dashboard Overview",
        subtitle: "Live workshop operations and summaries"
    },
    orders: {
        title: "Order Management",
        subtitle: "Review and manage customer orders"
    },
    appointments: {
        title: "Appointment Management",
        subtitle: "Manage workshop appointments"
    },
    workers: {
        title: "Worker Management",
        subtitle: "Manage workshop workers"
    },
    tasks: {
        title: "Task Management",
        subtitle: "Monitor and assign workshop tasks"
    },
    inventory: {
        title: "Inventory Management",
        subtitle: "Monitor workshop materials and stock"
    },
    services: {
        title: "Service Management",
        subtitle: "Manage available workshop services"
    },
    payments: {
        title: "Payment Management",
        subtitle: "Review customer payments"
    },
    deliveries: {
        title: "Delivery Management",
        subtitle: "Monitor customer deliveries"
    },
    reports: {
        title: "Reports",
        subtitle: "Review workshop performance"
    },
    customers: {
        title: "Customer Management",
        subtitle: "View registered customers"
    },
    audit: {
        title: "Activity History",
        subtitle: "Review system activities"
    }
};

let currentUser = null;
let activeSection = "overview";

/* =========================================
   API REQUEST HELPER
   ========================================= */

async function apiRequest(endpoint, options = {}) {
    const response = await fetch(`${API_BASE}${endpoint}`, {
        ...options,
        credentials: "include",
        headers: {
            Accept: "application/json",
            ...(options.body ? { "Content-Type": "application/json" } : {}),
            ...(options.headers || {})
        }
    });

    let result;
    try {
        result = await response.json();
    } catch {
        throw new Error("The server returned an invalid response.");
    }

    if (!response.ok || result.success === false) {
        const error = new Error(
            result.message || `Request failed (${response.status}).`
        );
        error.status = response.status;
        throw error;
    }

    return result;
}

/* =========================================
   STATUS MESSAGE & MODAL
   ========================================= */

function showStatus(message, type = "success") {
    if (!statusBanner) return;

    statusBanner.textContent = message;
    statusBanner.className = `mgr-banner ${type}`;
    statusBanner.classList.remove("hidden");
}

function hideStatus() {
    statusBanner?.classList.add("hidden");
}

function openNoticeModal(title, message) {
    if (!modal || typeof modal.showModal !== "function") {
        showStatus(message, "error");
        return;
    }

    if (modalTitle) modalTitle.textContent = title;
    if (modalBody) {
        modalBody.replaceChildren();
        const p = document.createElement("p");
        p.textContent = message;
        modalBody.appendChild(p);
    }

    if (!modal.open) modal.showModal();
}

modalCancel?.addEventListener("click", () => {
    modal?.close();
});

/* =========================================
   NAVIGATION
   ========================================= */

function showSection(sectionName) {
    const information = pageInformation[sectionName];
    if (!information) return;

    activeSection = sectionName;

    document.querySelectorAll(".mgr-section").forEach(section => {
        section.classList.toggle("active", section.id === `section-${sectionName}`);
    });

    document.querySelectorAll(".mgr-nav-item").forEach(button => {
        button.classList.toggle("active", button.dataset.section === sectionName);
    });

    if (pageTitle) pageTitle.textContent = information.title;
    if (pageSubtitle) pageSubtitle.textContent = information.subtitle;

    sidebar?.classList.remove("open");
}

nav?.addEventListener("click", event => {
    const button = event.target.closest(".mgr-nav-item");
    if (!button) return;
    showSection(button.dataset.section);
});

menuButton?.addEventListener("click", () => {
    sidebar?.classList.toggle("open");
});

/* =========================================
   USER SESSION
   ========================================= */

async function verifyManagerSession() {
    try {
        const result = await apiRequest("/auth/me");
        const user = result.data?.user ?? result.data;

        if (!user || !user.role) {
            throw new Error("User information is unavailable.");
        }

        if (!["MANAGER", "Administrator"].includes(user.role)) {
            window.location.replace(DASHBOARD_URL);
            return false;
        }

        currentUser = user;

        const nameElement = document.getElementById("mgr-user-name");
        const emailElement = document.getElementById("mgr-user-email");
        const roleElement = document.getElementById("mgr-role-label");

        if (nameElement) {
            nameElement.textContent = user.full_name || user.username || "Manager";
        }
        if (emailElement) {
            emailElement.textContent = user.email || "";
        }
        if (roleElement) {
            roleElement.textContent = String(user.role).toUpperCase();
        }

        return true;
    } catch {
        window.location.replace(DASHBOARD_URL);
        return false;
    }
}

/* =========================================
   DASHBOARD STATISTICS & RENDERERS
   ========================================= */

function updateStatistics(data) {
    const stats = data.appointment_stats || {};
    const appointmentCount =
        Number(stats.pending || 0) + Number(stats.confirmed || 0);

    const apptEl = document.getElementById("kpi-appointments");
    if (apptEl) apptEl.textContent = String(appointmentCount);

    [
        "kpi-total-orders",
        "kpi-pending-orders",
        "kpi-production-orders",
        "kpi-completed-orders",
        "kpi-customers",
        "kpi-workers"
    ].forEach(id => {
        const element = document.getElementById(id);
        if (element) element.textContent = "--";
    });
}

function renderEmptyRow(tbody, colSpan, message) {
    const row = document.createElement("tr");
    const cell = document.createElement("td");
    cell.colSpan = colSpan;
    cell.className = "mgr-empty";
    cell.textContent = message;
    row.appendChild(cell);
    tbody.appendChild(row);
}

function renderAppointments(appointments) {
    const tbody = document.getElementById("appointments-tbody");
    if (!tbody) return;

    tbody.replaceChildren();

    if (!Array.isArray(appointments) || !appointments.length) {
        renderEmptyRow(tbody, 5, "No appointments scheduled today.");
        return;
    }

    appointments.forEach(appointment => {
        const row = document.createElement("tr");
        const values = [
            `${appointment.appointment_date || ""} ${appointment.start_time || ""}`.trim() || "--",
            appointment.customer_name || "Unknown customer",
            appointment.service_name || "Appointment",
            appointment.status || "Unknown",
            "--"
        ];

        values.forEach(value => {
            const cell = document.createElement("td");
            cell.textContent = String(value);
            row.appendChild(cell);
        });

        tbody.appendChild(row);
    });
}

function renderLowStockAlerts(materials) {
    const count = Array.isArray(materials) ? materials.length : 0;

    if (count > 0) {
        showStatus(
            `${count} material(s) are currently at or below their minimum stock level.`,
            "error"
        );
    } else {
        showStatus(
            "Dashboard data loaded successfully. No low-stock alerts.",
            "success"
        );
    }
}

function renderServices(services) {
    const tbody = document.getElementById("services-tbody");
    if (!tbody) return;

    tbody.replaceChildren();

    if (!Array.isArray(services) || !services.length) {
        renderEmptyRow(tbody, 5, "No services found.");
        return;
    }

    services.forEach(service => {
        const row = document.createElement("tr");
        const isActive = service.is_active === true || Number(service.is_active) === 1;

        const values = [
            service.service_name || "Unnamed service",
            service.description || "No description",
            service.duration_minutes != null ? `${service.duration_minutes} minutes` : "--",
            isActive ? "Available" : "Unavailable"
        ];

        values.forEach((value, index) => {
            const cell = document.createElement("td");
            cell.textContent = String(value);
            if (index === 3) {
                cell.className = isActive ? "mgr-status-success" : "mgr-status-danger";
            }
            row.appendChild(cell);
        });

        const actionsCell = document.createElement("td");
        actionsCell.textContent = "--";
        row.appendChild(actionsCell);

        tbody.appendChild(row);
    });
}

async function loadServices() {
    try {
        const result = await apiRequest("/services?include_inactive=true");
        renderServices(result.data || []);
    } catch (error) {
        renderServices([]);
        console.error("Unable to load services:", error);
    }
}

/* =========================================
   LOAD MANAGER DASHBOARD
   ========================================= */

async function loadManagerDashboard() {
    if (!currentUser) return;

    if (refreshButton) {
        refreshButton.disabled = true;
        refreshButton.textContent = "Loading...";
    }

    hideStatus();

    try {
        const result = await apiRequest("/dashboard/manager");
        const data = result.data || {};

        updateStatistics(data);
        renderAppointments(data.today_appointments || []);
        renderLowStockAlerts(data.low_stock_alerts || []);
        await loadServices();
    } catch (error) {
        showStatus(
            error.message || "Unable to load manager dashboard.",
            "error"
        );
    } finally {
        if (refreshButton) {
            refreshButton.disabled = false;
            refreshButton.textContent = "Refresh";
        }
    }
}

/* =========================================
   ACTIONS & INITIALIZATION
   ========================================= */

refreshButton?.addEventListener("click", () => {
    loadManagerDashboard();
});

logoutButton?.addEventListener("click", async () => {
    if (logoutButton) {
        logoutButton.disabled = true;
        logoutButton.textContent = "Signing out...";
    }

    try {
        await apiRequest("/auth/logout", { method: "POST" });
        window.location.replace(DASHBOARD_URL);
    } catch (error) {
        showStatus(error.message || "Unable to sign out.", "error");
        if (logoutButton) {
            logoutButton.disabled = false;
            logoutButton.textContent = "Sign Out";
        }
    }
});

primaryAction?.addEventListener("click", () => {
    if (activeSection === "services") {
        showSection("services");
        openNoticeModal(
            "Add Service",
            "Service creation requires connecting the backend POST /services endpoint."
        );
        return;
    }

    openNoticeModal(
        "Action Unavailable",
        "This action is not connected to a backend operation yet."
    );
});

document.getElementById("create-task-btn")?.addEventListener("click", () => {
    openNoticeModal(
        "Create Task",
        "Task creation requires a task management API, which is not yet available."
    );
});

document.getElementById("create-service-btn")?.addEventListener("click", () => {
    openNoticeModal(
        "Add Service",
        "Service creation requires a backend POST /services endpoint."
    );
});

document.getElementById("report-print-btn")?.addEventListener("click", () => {
    window.print();
});

async function initializeManagerDashboard() {
    const authorized = await verifyManagerSession();
    if (!authorized) return;
    await loadManagerDashboard();
}

initializeManagerDashboard();