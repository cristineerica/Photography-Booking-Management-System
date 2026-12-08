
document.addEventListener("DOMContentLoaded", function () {

    // SEARCH AND FILTER
    const searchInput = document.getElementById("userSearch");
    const statusFilter = document.getElementById("userStatusFilter");
    const rows = document.querySelectorAll("#userTableBody tr");
    const noResults = document.getElementById("noUserResults");

    function filterUsers() {

        const search = searchInput.value.toLowerCase().trim();
        const status = statusFilter.value;

        let visibleCount = 0;

        rows.forEach(function (row) {

            const text = row.textContent.toLowerCase();
            const rowStatus = row.dataset.status;

            const matchesSearch = text.includes(search);
            const matchesStatus =
                status === "all" ||
                rowStatus === status;

            const show = matchesSearch && matchesStatus;

            row.hidden = !show;

            if (show) {
                visibleCount++;
            }
        });

        if (noResults && rows.length > 0) {
            noResults.hidden = visibleCount !== 0;
        }
    }

    searchInput.addEventListener("input", filterUsers);
    statusFilter.addEventListener("change", filterUsers);

    // USER DETAILS MODAL
    const modal = document.getElementById("userModal");
    const closeButton = document.getElementById("closeUserModal");
    const doneButton = document.getElementById("userModalDone");
    const overlay = document.getElementById("userModalOverlay");

    let previousFocus = null;

    function setText(id, value) {
        const element = document.getElementById(id);

        if (element) {
            element.textContent = value ?? "";
        }
    }

    function openModal(details) {

        previousFocus = document.activeElement;

        setText("detailUserId", "#" + details.id);
        setText("detailUserName", details.name);
        setText("detailUserEmail", details.email);
        setText("detailUserPhone", details.phone);
        setText("detailUserRegistered", details.registered);
        setText("detailUserStatus", details.status);

        modal.hidden = false;
        document.body.style.overflow = "hidden";

        closeButton.focus();
    }

    function closeModal() {

        modal.hidden = true;
        document.body.style.overflow = "";

        if (previousFocus) {
            previousFocus.focus();
        }
    }

    document.querySelectorAll(".view-btn").forEach(
        function (button) {

            button.addEventListener("click", function () {

                try {
                    const details = JSON.parse(
                        button.dataset.details
                    );

                    openModal(details);

                } catch (error) {
                    alert("Unable to display client details.");
                }
            });
        }
    );

    closeButton.addEventListener("click", closeModal);
    doneButton.addEventListener("click", closeModal);
    overlay.addEventListener("click", closeModal);

    document.addEventListener("keydown", function (event) {

        if (modal.hidden) {
            return;
        }

        if (event.key === "Escape") {
            closeModal();
        }

        if (event.key === "Tab") {

            const focusable = Array.from(
                modal.querySelectorAll(
                    "button:not([disabled]), a[href]"
                )
            ).filter(function (element) {
                return element.getClientRects().length > 0;
            });

            if (focusable.length === 0) {
                return;
            }

            const first = focusable[0];
            const last = focusable[focusable.length - 1];

            if (
                event.shiftKey &&
                document.activeElement === first
            ) {
                event.preventDefault();
                last.focus();
            } else if (
                !event.shiftKey &&
                document.activeElement === last
            ) {
                event.preventDefault();
                first.focus();
            }
        }
    });

    // ACTIVATE / DISABLE ACCOUNT
    document.querySelectorAll(".user-status-form").forEach(
        function (form) {

            form.addEventListener("submit", function (event) {

                const button = form.querySelector(
                    "button[type='submit']"
                );

                if (!window.confirm(button.dataset.confirm)) {
                    event.preventDefault();
                    return;
                }

                button.disabled = true;
                button.textContent = "Saving...";
            });
        }
    );

});
