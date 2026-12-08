
document.addEventListener("DOMContentLoaded", function () {


    const profileForm = document.getElementById("profileForm");

    const passwordForm = document.getElementById("passwordForm");

    const saveProfileButton = document.getElementById(
        "saveProfileButton"
    );

    const changePasswordButton = document.getElementById(
        "changePasswordButton"
    );

    const firstName = document.getElementById("firstName");
    const middleName = document.getElementById("middleName");
    const lastName = document.getElementById("lastName");
    const email = document.getElementById("email");
    const phone = document.getElementById("phone");

    const currentPassword = document.getElementById(
        "currentPassword"
    );

    const newPassword = document.getElementById(
        "newPassword"
    );

    const confirmPassword = document.getElementById(
        "confirmPassword"
    );

    const passwordStrength = document.getElementById(
        "passwordStrength"
    );

    const passwordStrengthBar = document.getElementById(
        "passwordStrengthBar"
    );

    const passwordStrengthText = document.getElementById(
        "passwordStrengthText"
    );

    const passwordMatchMessage = document.getElementById(
        "passwordMatchMessage"
    );

    let isSubmitting = false;

    const toggleButtons = document.querySelectorAll(
        ".cpr-toggle-password"
    );

    toggleButtons.forEach(function (button) {

        button.addEventListener("click", function () {

            const targetId = button.dataset.target;

            const input = document.getElementById(targetId);

            if (!input) {
                return;
            }

            const isHidden = input.type === "password";

            input.type = isHidden ? "text" : "password";

            button.setAttribute(
                "aria-pressed",
                String(isHidden)
            );

            const label = {
                currentPassword: "current password",
                newPassword: "new password",
                confirmPassword: "password confirmation"
            }[targetId] || "password";

            button.setAttribute(
                "aria-label",
                (isHidden ? "Hide " : "Show ") + label
            );
button.innerHTML = isHidden
    ? '<i class="icon icon-eye"></i>'
    : '<i class="icon icon-eye-off"></i>';

        });

    });

    function passwordBytes(value) {

        return new TextEncoder().encode(value).length;

    }

    function updatePasswordStrength() {

        if (
            !newPassword ||
            !passwordStrength ||
            !passwordStrengthBar ||
            !passwordStrengthText
        ) {
            return;
        }

        const password = newPassword.value;

        const strengthClasses = [
            "weak",
            "fair",
            "good",
            "strong"
        ];

        passwordStrengthBar.classList.remove(
            ...strengthClasses
        );

        passwordStrengthText.classList.remove(
            ...strengthClasses
        );

        if (password.length === 0) {

            passwordStrength.hidden = true;

            passwordStrengthText.textContent = "";

            return;

        }

        passwordStrength.hidden = false;

        let score = 0;

        // CHECK PASSWORD LENGTH

        if (password.length >= 8) {
            score++;
        }

        if (password.length >= 12) {
            score++;
        }

        // CHECK UPPERCASE AND LOWERCASE

        if (
            /[A-Z]/.test(password) &&
            /[a-z]/.test(password)
        ) {
            score++;
        }

        // CHECK NUMBERS

        if (/[0-9]/.test(password)) {
            score++;
        }

        // CHECK SPECIAL CHARACTERS

        if (/[^A-Za-z0-9\s]/.test(password)) {
            score++;
        }

        let strengthClass;
        let strengthLabel;

        if (password.length < 8 || score <= 1) {

            strengthClass = "weak";
            strengthLabel = "Weak password";

        } else if (score === 2) {

            strengthClass = "fair";
            strengthLabel = "Fair password";

        } else if (score === 3 || score === 4) {

            strengthClass = "good";
            strengthLabel = "Good password";

        } else {

            strengthClass = "strong";
            strengthLabel = "Strong password";

        }

        passwordStrengthBar.classList.add(strengthClass);

        passwordStrengthText.classList.add(strengthClass);

        passwordStrengthText.textContent = strengthLabel;

    }

    function validateNewPassword() {

        if (!newPassword) {
            return true;
        }

        const password = newPassword.value;

        newPassword.setCustomValidity("");

        newPassword.classList.remove(
            "cpr-valid",
            "cpr-invalid"
        );

        if (password === "") {
            return false;
        }

        if (passwordBytes(password) < 8) {

            newPassword.setCustomValidity(
                "Please use at least 8 bytes for your password."
            );

            newPassword.classList.add("cpr-invalid");

            return false;

        }

        if (
            passwordBytes(password) > 72 ||
            password.includes("\0")
        ) {

            newPassword.setCustomValidity(
                "Please use a valid password not exceeding 72 bytes."
            );

            newPassword.classList.add("cpr-invalid");

            return false;

        }

        if (
            currentPassword &&
            currentPassword.value !== "" &&
            password === currentPassword.value
        ) {

            newPassword.setCustomValidity(
                "New password must be different from your current password."
            );

            newPassword.classList.add("cpr-invalid");

            return false;

        }

        newPassword.classList.add("cpr-valid");

        return true;

    }

    function checkPasswordMatch() {

        if (!newPassword || !confirmPassword) {
            return true;
        }

        const password = newPassword.value;

        const confirmation = confirmPassword.value;

        confirmPassword.setCustomValidity("");

        confirmPassword.classList.remove(
            "cpr-valid",
            "cpr-invalid"
        );

        if (passwordMatchMessage) {

            passwordMatchMessage.classList.remove(
                "match",
                "mismatch"
            );

            passwordMatchMessage.textContent = "";

        }

        if (confirmation === "") {
            return false;
        }

        if (password === confirmation) {

            confirmPassword.classList.add("cpr-valid");

            if (passwordMatchMessage) {

                passwordMatchMessage.textContent =
                    "Passwords match.";

                passwordMatchMessage.classList.add(
                    "match"
                );

            }

            return true;

        }

        confirmPassword.classList.add("cpr-invalid");

        confirmPassword.setCustomValidity(
            "Passwords do not match."
        );

        if (passwordMatchMessage) {

            passwordMatchMessage.textContent =
                "Passwords do not match.";

            passwordMatchMessage.classList.add(
                "mismatch"
            );

        }

        return false;

    }

    if (newPassword) {

        newPassword.addEventListener(
            "input",
            function () {

                updatePasswordStrength();

                validateNewPassword();

                checkPasswordMatch();

            }
        );

    }

    if (confirmPassword) {

        confirmPassword.addEventListener(
            "input",
            checkPasswordMatch
        );

    }

    if (currentPassword) {

        currentPassword.addEventListener(
            "input",
            validateNewPassword
        );

    }

    function validateProfile() {

        let valid = true;

        // CHECK REQUIRED NAMES

        if (firstName) {

            firstName.setCustomValidity("");

            if (firstName.value.trim() === "") {

                firstName.setCustomValidity(
                    "First name is required."
                );

                valid = false;

            }

        }

        if (lastName) {

            lastName.setCustomValidity("");

            if (lastName.value.trim() === "") {

                lastName.setCustomValidity(
                    "Last name is required."
                );

                valid = false;

            }

        }

        // CHECK EMAIL

        if (email) {

            email.setCustomValidity("");

            if (
                email.value.trim() === "" ||
                !email.validity.valid
            ) {

                email.setCustomValidity(
                    "Please enter a valid email address."
                );

                valid = false;

            }

        }

        // CHECK PHONE NUMBER

        if (phone) {

            phone.setCustomValidity("");

            const phoneValue = phone.value.trim();

            const digits = phoneValue.replace(/\D/g, "");

            if (
                phoneValue !== "" &&
                (
                    !/^[0-9+() -]{7,30}$/.test(phoneValue) ||
                    digits.length < 7
                )
            ) {

                phone.setCustomValidity(
                    "Please enter a valid phone number."
                );

                valid = false;

            }

        }

        return valid;

    }

    [
        firstName,
        middleName,
        lastName,
        email,
        phone

    ].forEach(function (input) {

        if (!input) {
            return;
        }

        input.addEventListener("input", function () {

            input.setCustomValidity("");

            input.classList.remove("cpr-invalid");

        });

    });

    const submitButtons = [
        saveProfileButton,
        changePasswordButton

    ].filter(Boolean);

    const originalStates = new Map();

    submitButtons.forEach(function (button) {

        originalStates.set(button, {

            html: button.innerHTML,
            disabled: button.disabled

        });

    });

    function setLoading(button, message) {

        isSubmitting = true;

        submitButtons.forEach(function (submitButton) {

            submitButton.disabled = true;

        });

        if (!button) {
            return;
        }

        button.setAttribute("aria-busy", "true");

        button.innerHTML = `
            <i class="icon icon-loader-circle cpr-loading"></i>
            ${message}
        `;

    }

    function restoreButtons() {

        isSubmitting = false;

        originalStates.forEach(function (state, button) {

            button.innerHTML = state.html;

            button.disabled = state.disabled;

            button.removeAttribute("aria-busy");

        });

    }

    if (profileForm) {

        profileForm.addEventListener(
            "submit",
            function (event) {

                if (isSubmitting) {

                    event.preventDefault();

                    return;

                }

                if (
                    !validateProfile() ||
                    !profileForm.checkValidity()
                ) {

                    event.preventDefault();

                    profileForm.reportValidity();

                    return;

                }

                setLoading(
                    saveProfileButton,
                    "Saving changes..."
                );

                // ALLOW NORMAL PHP SUBMISSION

            }
        );

    }

    if (passwordForm) {

        passwordForm.addEventListener(
            "submit",
            function (event) {

                if (isSubmitting) {

                    event.preventDefault();

                    return;

                }

                const validPassword =
                    validateNewPassword();

                const passwordsMatch =
                    checkPasswordMatch();

                if (
                    !validPassword ||
                    !passwordsMatch ||
                    !passwordForm.checkValidity()
                ) {

                    event.preventDefault();

                    passwordForm.reportValidity();

                    return;

                }

                setLoading(
                    changePasswordButton,
                    "Updating password..."
                );

                // PHP WILL VERIFY THE CURRENT PASSWORD
                // AND SAVE THE NEW HASHED PASSWORD

            }
        );

    }

    const successAlert = document.querySelector(
        ".cpr-alert.cpr-success"
    );

    if (successAlert) {

        setTimeout(function () {

            const reducedMotion = window.matchMedia(
                "(prefers-reduced-motion: reduce)"
            ).matches;

            if (reducedMotion) {

                successAlert.hidden = true;

                successAlert.style.display = "none";

                return;

            }

            successAlert.style.transition =
                "opacity 0.3s ease";

            successAlert.style.opacity = "0";

            setTimeout(function () {

                successAlert.hidden = true;

                successAlert.style.display = "none";

            }, 300);

        }, 4500);

    }

    window.addEventListener("pageshow", function (event) {

        restoreButtons();

        if (event.persisted) {

            // CLEAR PREVIOUS PASSWORD VALUES

            if (passwordForm) {

                passwordForm.reset();

            }

            [
                currentPassword,
                newPassword,
                confirmPassword

            ].forEach(function (input) {

                if (!input) {
                    return;
                }

                input.value = "";

                input.type = "password";

                input.setCustomValidity("");

                input.classList.remove(
                    "cpr-valid",
                    "cpr-invalid"
                );

            });

            toggleButtons.forEach(function (button) {

                button.setAttribute(
                    "aria-pressed",
                    "false"
                );

                const label = {
                    currentPassword: "current password",
                    newPassword: "new password",
                    confirmPassword: "password confirmation"
                }[button.dataset.target] || "password";

                button.setAttribute(
                    "aria-label",
                    "Show " + label
                );

               button.innerHTML =
    '<i class="icon icon-eye-off"></i>';

            });

            updatePasswordStrength();

            checkPasswordMatch();

            // REFRESH ACCOUNT INFORMATION

            window.location.reload();

        }

    });

    updatePasswordStrength();

    checkPasswordMatch();

});