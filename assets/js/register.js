document.addEventListener("DOMContentLoaded", function () {
    const form = document.getElementById("registerForm");
    const submitButton = document.getElementById("registerButton");

    const firstName = document.getElementById("firstName");
    const lastName = document.getElementById("lastName");
    const middleName = document.getElementById("middleName");
    const email = document.getElementById("email");
    const phone = document.getElementById("phone");
    const password = document.getElementById("password");
    const confirmPassword = document.getElementById("confirmPassword");

    function showError(input, message) {
        input.classList.add("invalid");

        const group = input.closest(".form-group");
        const error = group.querySelector(".field-error");

        error.textContent = message;
    }

    function clearError(input) {
        input.classList.remove("invalid");

        const group = input.closest(".form-group");
        const error = group.querySelector(".field-error");

        error.textContent = "";
    }

    const inputs = [
        firstName,
        middleName,
        lastName,
        email,
        phone,
        password,
        confirmPassword
    ];

    inputs.forEach(function (input) {
        input.addEventListener("input", function () {
            clearError(input);
        });
    });

    // Toggle password visibility.
    document.querySelectorAll(".toggle-password").forEach(function (button) {
        const target = document.getElementById(button.dataset.target);
        const icon = button.querySelector(".icon");

        if (!target || !icon) {
            return;
        }

        const fieldName = button.dataset.target === "confirmPassword"
            ? "confirm password"
            : "password";

        function updateIcon() {
            const isVisible = target.type === "text";

            icon.classList.toggle("icon-eye", isVisible);
            icon.classList.toggle("icon-eye-off", !isVisible);

            button.setAttribute(
                "aria-label",
                (isVisible ? "Hide " : "Show ") + fieldName
            );

            button.setAttribute(
                "aria-pressed",
                String(isVisible)
            );
        }

        updateIcon();

        button.addEventListener("click", function () {
            target.type = target.type === "password"
                ? "text"
                : "password";

            updateIcon();
        });
    });

    // Validate registration before submission.
    form.addEventListener("submit", function (event) {
        let valid = true;
        let firstInvalid = null;

        function fail(input, message) {
            showError(input, message);
            valid = false;

            if (!firstInvalid) {
                firstInvalid = input;
            }
        }

        inputs.forEach(clearError);

        if (firstName.value.trim() === "") {
            fail(firstName, "Please enter your first name.");
        }

        if (lastName.value.trim() === "") {
            fail(lastName, "Please enter your last name.");
        }

        if (email.value.trim() === "") {
            fail(email, "Please enter your email address.");
        } else {
            const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

            if (!emailPattern.test(email.value.trim())) {
                fail(email, "Please enter a valid email address.");
            }
        }

        if (phone.value.trim() !== "") {
            const phonePattern = /^[0-9+\-\s()]{7,30}$/;

            if (!phonePattern.test(phone.value.trim())) {
                fail(phone, "Please enter a valid phone number.");
            }
        }

        if (password.value === "") {
            fail(password, "Please create a password.");
        } else if (password.value.length < 8) {
            fail(password, "Password must be at least 8 characters.");
        } else if (new TextEncoder().encode(password.value).length > 72) {
            fail(password, "Password must not exceed 72 bytes.");
        }

        if (confirmPassword.value === "") {
            fail(confirmPassword, "Please confirm your password.");
        } else if (password.value !== confirmPassword.value) {
            fail(confirmPassword, "Passwords do not match.");
        }

        if (!valid) {
            event.preventDefault();
            firstInvalid.focus();
            return;
        }

        submitButton.disabled = true;
        submitButton.textContent = "Creating Account...";
    });
});