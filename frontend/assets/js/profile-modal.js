"use strict";

/* =========================================
   CRAFTFLOW - SHARED PROFILE MODAL CONTROLLER
   Works with Customer, Manager, and Worker dashboards.
   Reads role from data-role on .mgr-shell and builds element IDs accordingly.
   ========================================= */

(function () {
    const shell = document.querySelector(".mgr-shell");
    const role = shell ? shell.dataset.role : "customer";
    const apiBase = shell ? shell.dataset.apiBase : "";

    // Build role-specific element IDs
    const id = (suffix) => `${role}-${suffix}`;

    const editBtn = document.getElementById(id("edit-profile-btn"));
    const modal = document.getElementById(id("profile-modal"));
    const modalClose = document.getElementById(id("profile-modal-close"));
    const modalCancel = document.getElementById(id("profile-modal-cancel"));
    const modalSave = document.getElementById(id("profile-modal-save"));
    const nameEl = document.getElementById(id("profile-name"));
    const usernameEl = document.getElementById(id("profile-username"));
    const emailEl = document.getElementById(id("profile-email"));
    const phoneEl = document.getElementById(id("profile-phone"));
    const roleEl = document.getElementById(id("profile-role"));
    const sidebarProfileBtn = document.getElementById(id("nav-profile"));

    let currentUser = null;

    async function loadProfile() {
        try {
            const response = await fetch(`${apiBase}/auth/me`, {
                method: "GET",
                credentials: "include",
                headers: { Accept: "application/json" }
            });
            if (!response.ok) return;
            const result = await response.json();
            currentUser = result.data?.user ?? result.data;
            if (!currentUser) return;

            const displayName = currentUser.full_name || currentUser.username || "--";
            const displayUsername = currentUser.username || "--";
            const displayRole = String(currentUser.role || "").toUpperCase();
            const displayEmail = currentUser.email || "--";
            const displayPhone = currentUser.phone_number || "--";

            // Profile summary card (read-only preview)
            if (nameEl && nameEl.tagName !== "INPUT") nameEl.textContent = displayName;
            if (usernameEl && usernameEl.tagName !== "INPUT") usernameEl.textContent = displayUsername;
            if (roleEl && roleEl.tagName !== "INPUT") roleEl.textContent = displayRole;

            // Modal input fields
            if (nameEl && nameEl.tagName === "INPUT") nameEl.value = currentUser.full_name || "";
            if (usernameEl && usernameEl.tagName === "INPUT") usernameEl.value = currentUser.username || "";
            if (emailEl) emailEl.value = currentUser.email || "";
            if (phoneEl) phoneEl.value = currentUser.phone_number || "";
            if (roleEl && roleEl.tagName === "INPUT") roleEl.value = displayRole;
        } catch (_) {
            // Profile data is non-critical; fail silently
        }
    }

    function openModal() {
        if (modal && typeof modal.showModal === "function") {
            modal.showModal();
        }
    }

    function closeModal() {
        if (modal && typeof modal.close === "function") {
            modal.close();
        }
    }

    // Event listeners — all null-guarded
    editBtn?.addEventListener("click", openModal);
    modalClose?.addEventListener("click", closeModal);
    modalCancel?.addEventListener("click", closeModal);
    modalSave?.addEventListener("click", () => {
        closeModal();
    });

    // Click backdrop to close
    modal?.addEventListener("click", (event) => {
        if (event.target === modal) closeModal();
    });

    // Profile nav item click (handles Manager, whose shell has no "profile" entry)
    if (sidebarProfileBtn) {
        sidebarProfileBtn.addEventListener("click", () => {
            const section = document.getElementById("section-profile");
            if (!section) return;
            document.querySelectorAll(".mgr-section").forEach((s) => s.classList.remove("active"));
            section.classList.add("active");
            document.querySelectorAll(".mgr-nav-item").forEach((n) => n.classList.remove("active"));
            sidebarProfileBtn.classList.add("active");
            const pageTitle =
                document.getElementById(`${role}-page-title`) ||
                document.getElementById("mgr-page-title") ||
                document.getElementById("worker-page-title");
            if (pageTitle) pageTitle.textContent = "My Profile";
        });
    }

    loadProfile();
})();
