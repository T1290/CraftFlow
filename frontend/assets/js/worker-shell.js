"use strict";

document.addEventListener("DOMContentLoaded", () => {
    const navigation = document.getElementById("worker-nav");
    const pageTitle = document.getElementById("worker-page-title");
    const sections = document.querySelectorAll(".mgr-section");
   const menuButton = document.getElementById("worker-menu-btn");
const sidebar = document.querySelector(".mgr-sidebar");
const sidebarToggle = document.getElementById("worker-sidebar-toggle");
    const refreshButton = document.getElementById("worker-refresh-btn");
    const logoutButton = document.getElementById("worker-logout-btn");
    const statusBanner = document.getElementById("worker-status-banner");

    const API_BASE = "../../../backend/index.php/api";
    const LOGIN_URL = "../../index.html";

navigation?.querySelectorAll(".mgr-nav-item").forEach((item) => {
    const label = item.textContent.trim().replace(/\s+/g, " ");
    const words = label.split(" ");

    const shortLabel = words.length > 1
        ? words.map((word) => word[0]).join("").slice(0, 2).toUpperCase()
        : label.slice(0, 1).toUpperCase();

    item.dataset.shortLabel = shortLabel;
    item.title = label;
    item.setAttribute("aria-label", label);
});

    const pageInformation = {
        overview: "Overview",
        appointments: "My Appointments",
        today: "Today's Work",
        completed: "Completed Work",
        profile: "My Profile"
    };

    function showBanner(message, isError = false) {
        if (!statusBanner) return;
        statusBanner.textContent = message;
        statusBanner.classList.remove("hidden");
        statusBanner.dataset.state = isError ? "error" : "info";
    }

    function showSection(sectionName) {
        const targetSection = document.getElementById(`section-${sectionName}`);
        if (!targetSection) return;

        navigation?.querySelectorAll(".mgr-nav-item").forEach((item) => {
            item.classList.toggle("active", item.dataset.section === sectionName);
        });

        sections.forEach((section) => {
            section.classList.toggle("active", section.id === `section-${sectionName}`);
        });

        if (pageTitle) {
            pageTitle.textContent = pageInformation[sectionName] || "Worker Dashboard";
        }

        sidebar?.classList.remove("open");
    }

    // Dashboard navigation
    navigation?.addEventListener("click", (event) => {
        const button = event.target.closest("[data-section]");
        if (!button) return;
        showSection(button.dataset.section);
    });

    // Mobile sidebar toggle
    menuButton?.addEventListener("click", () => {
        sidebar?.classList.toggle("open");
    });
    // Desktop sidebar collapse/expand
sidebarToggle?.addEventListener("click", () => {
    const collapsed = sidebar?.classList.toggle("collapsed") ?? false;

    sidebarToggle.textContent = collapsed ? "›" : "‹";

    const label = collapsed ? "Expand sidebar" : "Collapse sidebar";

    sidebarToggle.setAttribute("aria-label", label);
    sidebarToggle.title = label;
});
// Refresh dashboard
refreshButton?.addEventListener("click", () => {
    if (!refreshButton) return;

    refreshButton.disabled = true;
    refreshButton.innerHTML = `
        <span class="refresh-spinner" aria-hidden="true"></span>
        Refreshing...
    `;

    setTimeout(() => {
        window.location.reload();
    }, 800);
});

    // Sign out (attempts PHP session logout first, then redirects)
logoutButton?.addEventListener("click", async () => {
    const confirmed = window.confirm("Are you sure you want to log out?");

    if (!confirmed) {
        return;
    }

    if (logoutButton) {
        logoutButton.disabled = true;
        logoutButton.textContent = "Signing out...";
    }

        try {
            await fetch(`${API_BASE}/auth/logout`, {
                method: "POST",
                credentials: "include"
            });
        } catch (_) {
            showBanner("Signed out locally. Redirecting...", false);
        } finally {
            window.location.replace(LOGIN_URL);
        }
    });
});