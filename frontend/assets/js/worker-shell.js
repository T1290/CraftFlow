"use strict";

document.addEventListener("DOMContentLoaded", () => {
    const navigation = document.getElementById("worker-nav");
    const pageTitle = document.getElementById("worker-page-title");
    const sections = document.querySelectorAll(".mgr-section");
    const menuButton = document.getElementById("worker-menu-btn");
    const sidebar = document.querySelector(".mgr-sidebar");
    const refreshButton = document.getElementById("worker-refresh-btn");
    const logoutButton = document.getElementById("worker-logout-btn");
    const statusBanner = document.getElementById("worker-status-banner");

    const API_BASE = "../../../backend/index.php/api";
    const LOGIN_URL = "../../index.html";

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

    // Refresh dashboard
    refreshButton?.addEventListener("click", () => {
        window.location.reload();
    });

    // Sign out (attempts PHP session logout first, then redirects)
    logoutButton?.addEventListener("click", async () => {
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