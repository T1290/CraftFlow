"use strict";

/* =========================================
   WORKSHOP - WELCOME & AUTHENTICATION
   ========================================= */

const API_BASE = "../backend/index.php/api";

const welcomeScreen = document.getElementById("welcome-screen");
const authScreen = document.getElementById("auth-screen");
const materialsImg = document.querySelector(".welcome-materials-img");

const getStartedBtn = document.getElementById("get-started-btn");
const goLoginBtn = document.getElementById("go-login-btn");
const backToWelcomeBtn = document.getElementById("back-to-welcome");
const mobileBackToWelcomeBtn = document.getElementById("mobile-back-to-welcome");

const loginForm = document.getElementById("login-form");
const registerForm = document.getElementById("register-form");

/* -----------------------------------------
   LOGIN PASSWORD VISIBILITY
----------------------------------------- */

const loginPassword = document.getElementById("login-password");
const loginPasswordToggle = document.getElementById("login-password-toggle");

loginPasswordToggle?.addEventListener("click", () => {
    if (!loginPassword) return;

    const isPasswordHidden = loginPassword.type === "password";

    loginPassword.type = isPasswordHidden ? "text" : "password";

    loginPasswordToggle.setAttribute(
        "aria-label",
        isPasswordHidden ? "Hide password" : "Show password"
    );

    loginPasswordToggle.setAttribute(
        "aria-pressed",
        String(isPasswordHidden)
    );
});
/* -----------------------------------------
   REGISTRATION PASSWORD VISIBILITY
----------------------------------------- */

const registerPassword = document.getElementById("register-password");
const registerPasswordToggle = document.getElementById("register-password-toggle");

registerPasswordToggle?.addEventListener("click", () => {
    if (!registerPassword) return;

    const isPasswordHidden = registerPassword.type === "password";

    registerPassword.type = isPasswordHidden ? "text" : "password";

    registerPasswordToggle.setAttribute(
        "aria-label",
        isPasswordHidden ? "Hide password" : "Show password"
    );

    registerPasswordToggle.setAttribute(
        "aria-pressed",
        String(isPasswordHidden)
    );
});
const registerConfirmPassword = document.getElementById(
    "register-confirm-password"
);

const registerConfirmPasswordToggle = document.getElementById(
    "register-confirm-password-toggle"
);

registerConfirmPasswordToggle?.addEventListener("click", () => {
    if (!registerConfirmPassword) return;

    const isPasswordHidden = registerConfirmPassword.type === "password";

    registerConfirmPassword.type = isPasswordHidden ? "text" : "password";

    registerConfirmPasswordToggle.setAttribute(
        "aria-label",
        isPasswordHidden
            ? "Hide confirmation password"
            : "Show confirmation password"
    );

    registerConfirmPasswordToggle.setAttribute(
        "aria-pressed",
        String(isPasswordHidden)
    );
});

const authTitle = document.getElementById("auth-title");
const authDescription = document.getElementById("auth-description");

const showRegisterBtn = document.getElementById("show-register");
const showLoginBtn = document.getElementById("show-login");

const loginMessage = document.getElementById("login-message");
const registerMessage = document.getElementById("register-message");

/* -----------------------------------------
   API REQUEST HELPER
----------------------------------------- */

async function apiRequest(endpoint, options = {}) {
    const response = await fetch(`${API_BASE}${endpoint}`, {
        ...options,
        credentials: "include",
        headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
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

/* -----------------------------------------
   FORM MESSAGE HELPER
----------------------------------------- */

function showMessage(element, message, type = "error") {
    if (!element) return;
    element.textContent = message;
    element.className = `form-message ${type}`;
}

function clearMessage(element) {
    if (!element) return;
    element.textContent = "";
    element.className = "form-message";
}

/* -----------------------------------------
   MATERIALS CLICK ANIMATION
----------------------------------------- */

function animateMaterials() {
    if (!materialsImg) return;
    materialsImg.classList.remove("is-moving");
    void materialsImg.offsetWidth;
    materialsImg.classList.add("is-moving");
}

materialsImg?.addEventListener("click", (event) => {
    event.stopPropagation();
    animateMaterials();
});

welcomeScreen?.addEventListener("click", (event) => {
    if (event.target.closest("button")) return;
    animateMaterials();
});

/* -----------------------------------------
   SCREEN & FORM SWITCHING
----------------------------------------- */

function showWelcome() {
    authScreen?.classList.add("hidden");
    welcomeScreen?.classList.remove("hidden");
    clearMessage(loginMessage);
    clearMessage(registerMessage);
}

function showLogin() {
    welcomeScreen?.classList.add("hidden");
    authScreen?.classList.remove("hidden");

    loginForm?.classList.remove("hidden");
    registerForm?.classList.add("hidden");

    if (authTitle) authTitle.textContent = "Welcome back";
    if (authDescription) authDescription.textContent = "Sign in to access your workspace.";

    clearMessage(loginMessage);
    clearMessage(registerMessage);
}

function showRegister() {
    welcomeScreen?.classList.add("hidden");
    authScreen?.classList.remove("hidden");

    registerForm?.classList.remove("hidden");
    loginForm?.classList.add("hidden");

    if (authTitle) authTitle.textContent = "Create your account";
    if (authDescription) authDescription.textContent = "Register to get started.";

    clearMessage(loginMessage);
    clearMessage(registerMessage);
}

function openAuthWithMotion(mode) {
    animateMaterials();
    setTimeout(() => {
        if (mode === "register") showRegister();
        else showLogin();
    }, 240);
}

getStartedBtn?.addEventListener("click", () => openAuthWithMotion("register"));
goLoginBtn?.addEventListener("click", () => openAuthWithMotion("login"));
backToWelcomeBtn?.addEventListener("click", showWelcome);
mobileBackToWelcomeBtn?.addEventListener("click", showWelcome);

showRegisterBtn?.addEventListener("click", showRegister);
showLoginBtn?.addEventListener("click", showLogin);

/* -----------------------------------------
   ROLE-BASED DASHBOARD REDIRECTION
----------------------------------------- */

function redirectToDashboard(user) {
    const dashboards = {
        CUSTOMER: "pages/customer/dashboard.html",
        MANAGER: "pages/manager/dashboard.html",
        WORKER: "pages/worker/dashboard.html",
        Administrator: "pages/manager/dashboard.html"
    };

    const destination = dashboards[user.role];

    if (!destination) {
        throw new Error("Your account has an unsupported role.");
    }

    window.location.replace(destination);
}

/* -----------------------------------------
   LOGIN
----------------------------------------- */

loginForm?.addEventListener("submit", async (event) => {
    event.preventDefault();

    const button = document.getElementById("login-btn");
    const username = document.getElementById("login-username")?.value.trim() || "";
    const password = document.getElementById("login-password")?.value || "";

    clearMessage(loginMessage);

    if (button) {
        button.disabled = true;
        button.textContent = "Signing in...";
    }

    try {
        const result = await apiRequest("/auth/login", {
            method: "POST",
            body: JSON.stringify({ username, password })
        });

        const user = result.data?.user ?? result.data;

        if (!user || !user.role) {
            throw new Error("Login succeeded but user information is missing.");
        }

        redirectToDashboard(user);
    } catch (error) {
        showMessage(loginMessage, error.message);
    } finally {
        if (button) {
            button.disabled = false;
            button.innerHTML = "Sign In <span>&rarr;</span>";
        }
    }
});

/* -----------------------------------------
   REGISTRATION
----------------------------------------- */

registerForm?.addEventListener("submit", async (event) => {
    event.preventDefault();

    const button = document.getElementById("register-btn");

    const payload = {
        full_name: document.getElementById("register-name")?.value.trim() || "",
        username: document.getElementById("register-username")?.value.trim() || "",
        email: document.getElementById("register-email")?.value.trim() || "",
        phone_number: document.getElementById("register-phone")?.value.trim() || "",
        password: document.getElementById("register-password")?.value || "",
        password: document.getElementById("register-password")?.value || "",
confirm_password: registerConfirmPassword?.value || ""
    };
    const confirmPassword = registerConfirmPassword?.value || "";

clearMessage(registerMessage);

if (payload.password !== confirmPassword) {
    showMessage(
        registerMessage,
        "Passwords do not match. Please try again."
    );
    return;
}

    clearMessage(registerMessage);

    if (button) {
        button.disabled = true;
        button.textContent = "Creating account...";
    }

    try {
        await apiRequest("/auth/register", {
            method: "POST",
            body: JSON.stringify(payload)
        });

        showMessage(
            registerMessage,
            "Account created successfully. You can now sign in.",
            "success"
        );

        registerForm.reset();

        setTimeout(showLogin, 1800);
    } catch (error) {
        showMessage(registerMessage, error.message);
    } finally {
        if (button) {
            button.disabled = false;
            button.innerHTML = "Create Account <span>&rarr;</span>";
        }
    }
});

/* -----------------------------------------
   RESTORE EXISTING SESSION
----------------------------------------- */

async function checkExistingSession() {
    try {
        const result = await apiRequest("/auth/me");
        const user = result.data?.user ?? result.data;

        if (user && user.role) {
            redirectToDashboard(user);
        }
    } catch {
        // No active session: remain on the welcome screen.
    }
}

checkExistingSession();