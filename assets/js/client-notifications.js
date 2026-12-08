
document.addEventListener("DOMContentLoaded", function () {

    const markAllForm = document.getElementById("markAllReadForm");
    const markAllButton = document.getElementById("markAllReadButton");
    const readForms = document.querySelectorAll(".cn-read-form");
    const viewForms = document.querySelectorAll(".cn-view-booking-form");
    const unreadCount = document.getElementById("unreadNotificationCount");
    const successAlert = document.querySelector(".cn-alert.cn-success");

    let isSubmitting = false;

    // NOTIFICATION BUTTONS
    const notificationButtons = document.querySelectorAll(
        ".cn-mark-all-btn, .cn-mark-read-btn, button.cn-view-booking"
    );

    const originalStates = new Map();

    notificationButtons.forEach(function (button) {
        originalStates.set(button, {
            html: button.innerHTML,
            disabled: button.disabled
        });
    });

    // PREVENT DUPLICATE SUBMISSIONS
    function lockNotificationButtons() {
        isSubmitting = true;

        notificationButtons.forEach(function (button) {
            button.disabled = true;
        });
    }

    // RESTORE BUTTON STATES
    function restoreNotificationButtons() {
        isSubmitting = false;

        originalStates.forEach(function (state, button) {
            button.innerHTML = state.html;
            button.disabled = state.disabled;
            button.removeAttribute("aria-busy");
        });
    }

    // VALIDATE NOTIFICATION ID
    function validateNotificationId(form) {
        const notificationId = form.querySelector(
            'input[name="notification_id"]'
        );

        return notificationId &&
            /^[1-9]\d*$/.test(notificationId.value);
    }

    // DISPLAY LOADING INDICATOR
    function showLoading(button, message = "") {
        if (!button) return;

        button.setAttribute("aria-busy", "true");

        button.innerHTML = `
            <i class="icon icon-loader-circle cn-loading"></i>
            ${message}
        `;
    }

    if (markAllForm && markAllButton) {
        markAllForm.addEventListener("submit", function (event) {

            if (isSubmitting || markAllButton.disabled) {
                event.preventDefault();
                return;
            }

            const count = unreadCount
                ? parseInt(unreadCount.textContent.trim(), 10)
                : NaN;

            if (count === 0) {
                event.preventDefault();
                return;
            }

            lockNotificationButtons();

            showLoading(markAllButton, "Marking as read...");

            // ALLOW NORMAL PHP FORM SUBMISSION
        });
    }

    readForms.forEach(function (form) {
        form.addEventListener("submit", function (event) {

            if (isSubmitting) {
                event.preventDefault();
                return;
            }

            if (!validateNotificationId(form)) {
                event.preventDefault();

                alert(
                    "Invalid notification. Please refresh the page."
                );

                return;
            }

            const button = form.querySelector(".cn-mark-read-btn");

            lockNotificationButtons();
            showLoading(button);

            // PHP SAVES THE READ STATUS
        });
    });

    viewForms.forEach(function (form) {
        form.addEventListener("submit", function (event) {

            if (isSubmitting) {
                event.preventDefault();
                return;
            }

            if (!validateNotificationId(form)) {
                event.preventDefault();

                alert(
                    "Invalid notification. Please refresh the page."
                );

                return;
            }

            const button = form.querySelector(".cn-view-booking");

            lockNotificationButtons();

            showLoading(button, "Opening bookings...");

            // PHP MARKS NOTIFICATION AS READ
            // BEFORE REDIRECTING TO MY BOOKINGS
        });
    });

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

            successAlert.style.transition = "opacity 0.3s ease";
            successAlert.style.opacity = "0";

            setTimeout(function () {
                successAlert.hidden = true;
                successAlert.style.display = "none";
            }, 300);

        }, 4500);
    }

    window.addEventListener("pageshow", function (event) {

        restoreNotificationButtons();

        // RELOAD STALE NOTIFICATION DATA
        if (event.persisted) {
            window.location.reload();
        }

    });

});