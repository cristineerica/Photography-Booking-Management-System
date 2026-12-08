document.addEventListener("DOMContentLoaded", function () {
    const form = document.getElementById("loginForm");
    const email = document.getElementById("email");
    const password = document.getElementById("password");
    const loginButton = document.getElementById("loginButton");
    const togglePassword = document.getElementById("togglePassword");

    const emailError = document.getElementById("emailError");
    const passwordError = document.getElementById("passwordError");

    let isSubmitting = false;

    // Password visibility icons.
    const eyeIcon = `
        <svg xmlns="http://www.w3.org/2000/svg"
             width="22" height="22"
             viewBox="0 0 24 24"
             fill="none"
             stroke="currentColor"
             stroke-width="2"
             stroke-linecap="round"
             stroke-linejoin="round"
             aria-hidden="true">
            <path d="M2 12s3.5-7 10-7
                     10 7 10 7-3.5 7-10 7
                     -10-7-10-7"/>
            <circle cx="12" cy="12" r="3"/>
        </svg>
    `;

    const eyeOffIcon = `
        <svg xmlns="http://www.w3.org/2000/svg"
             width="22" height="22"
             viewBox="0 0 24 24"
             fill="none"
             stroke="currentColor"
             stroke-width="2"
             stroke-linecap="round"
             stroke-linejoin="round"
             aria-hidden="true">
            <path d="M10.58 10.58a2 2 0 0 0
                     2.83 2.83"/>
            <path d="M9.88 5.09A10.94 10.94 0
                     0 1 12 5c6.5 0 10 7 10 7a
                     13.16 13.16 0 0 1-1.67 2.54"/>
            <path d="M6.61 6.61C3.6 8.5 2 12
                     2 12s3.5 7 10 7a10.92
                     10.92 0 0 0 5.39-1.39"/>
            <line x1="2" y1="2" x2="22" y2="22"/>
        </svg>
    `;

    // Update the icon based on password visibility.
    function updatePasswordIcon() {
        const isVisible = password.type === "text";

        togglePassword.innerHTML = isVisible
            ? eyeIcon
            : eyeOffIcon;

        togglePassword.setAttribute(
            "aria-label",
            isVisible ? "Hide password" : "Show password"
        );

        togglePassword.setAttribute(
            "aria-pressed",
            String(isVisible)
        );
    }

    updatePasswordIcon();

    togglePassword.addEventListener("click", function () {
        password.type = password.type === "password"
            ? "text"
            : "password";

        updatePasswordIcon();
    });

    function clearErrors() {
        emailError.textContent = "";
        passwordError.textContent = "";

        email.classList.remove("invalid");
        password.classList.remove("invalid");
    }

    email.addEventListener("input", function () {
        emailError.textContent = "";
        email.classList.remove("invalid");
    });

    password.addEventListener("input", function () {
        passwordError.textContent = "";
        password.classList.remove("invalid");
    });

    // Validate login and prevent duplicate submissions.
    form.addEventListener("submit", function (event) {
        if (isSubmitting) {
            event.preventDefault();
            return;
        }

        clearErrors();

        let valid = true;
        let firstInvalid = null;

        if (email.value.trim() === "") {
            emailError.textContent = "Please enter your email address.";
            email.classList.add("invalid");

            firstInvalid = email;
            valid = false;
        } else {
            const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

            if (!emailPattern.test(email.value.trim())) {
                emailError.textContent = "Please enter a valid email address.";
                email.classList.add("invalid");

                firstInvalid = email;
                valid = false;
            }
        }

        if (password.value === "") {
            passwordError.textContent = "Please enter your password.";
            password.classList.add("invalid");

            if (!firstInvalid) {
                firstInvalid = password;
            }

            valid = false;
        }

        if (!valid) {
            event.preventDefault();
            firstInvalid.focus();
            return;
        }

        isSubmitting = true;

        password.type = "password";
        updatePasswordIcon();

        loginButton.disabled = true;
        loginButton.textContent = "Logging in...";
        loginButton.setAttribute("aria-busy", "true");
    });

    // Restore the form when returning to the login page.
    window.addEventListener("pageshow", function (event) {
        isSubmitting = false;

        loginButton.disabled = false;
        loginButton.textContent = "Login";
        loginButton.removeAttribute("aria-busy");

        password.type = "password";

        if (event.persisted) {
            password.value = "";
        }

        updatePasswordIcon();
    });
});