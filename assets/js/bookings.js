document.addEventListener("DOMContentLoaded", function () {

    const searchInput = document.getElementById("bookingSearch");
    const statusFilter = document.getElementById("statusFilter");
    const rows = document.querySelectorAll("#bookingTableBody tr");
    const noResults = document.getElementById("noSearchResults");

    function filterBookings() {
        const search = searchInput.value.toLowerCase().trim();
        const status = statusFilter.value;
        let visibleCount = 0;

        rows.forEach(function (row) {
            const text = row.textContent.toLowerCase();
            const rowStatus = row.dataset.status;

            const matchesSearch = text.includes(search);
            const matchesStatus =
                status === "all" || rowStatus === status;

            const show = matchesSearch && matchesStatus;

            row.hidden = !show;

            if (show) {
                visibleCount++;
            }
        });

        if (noResults) {
            noResults.hidden =
                rows.length === 0 || visibleCount !== 0;
        }
    }

    if (searchInput && statusFilter) {
        searchInput.addEventListener("input", filterBookings);
        statusFilter.addEventListener("change", filterBookings);

        filterBookings();
    }

    // VIEW BOOKING DETAILS
    const modal = document.getElementById("bookingModal");
    const closeButton = document.getElementById("closeModal");
    const doneButton = document.getElementById("modalDone");
    const overlay = document.getElementById("modalOverlay");

    let previousFocus = null;
    let previousOverflow = "";

    function setText(id, value) {
        const element = document.getElementById(id);

        if (element) {
            element.textContent = value ?? "Not provided";
        }
    }

    // OPEN BOOKING DETAILS
    function openModal(details) {
        if (!modal || !modal.hidden) return;

        previousFocus = document.activeElement;
        previousOverflow = document.body.style.overflow;

        setText("detailCode", details.code);
        setText("detailClient", details.client);
        setText("detailEmail", details.email);
        setText("detailPhone", details.phone);
        setText("detailPackage", details.package);
        setText("detailPrice", "₱" + details.price);
        setText("detailDate", details.date);
        setText("detailTime", details.time);
        setText("detailLocation", details.location);
        setText("detailStatus", details.status);
        setText("detailNotes", details.notes);

        // OPTION C - PREPARATION PERIOD
        setText(
            "detailPreparation",
            details.preparation || "Not available"
        );

        modal.hidden = false;
        document.body.style.overflow = "hidden";

        closeButton?.focus();
    }

    // CLOSE BOOKING DETAILS
    function closeModal() {
        if (!modal || modal.hidden) return;

        modal.hidden = true;
        document.body.style.overflow = previousOverflow;

        previousFocus?.focus();
    }

    document.querySelectorAll(".view-btn").forEach(function (button) {
        button.addEventListener("click", function () {
            try {
                const details = JSON.parse(button.dataset.details);

                if (!details || typeof details !== "object") {
                    throw new Error("Invalid booking details.");
                }

                openModal(details);

            } catch (error) {
                console.error("Booking details error:", error);
                alert("Unable to display booking details.");
            }
        });
    });

    closeButton?.addEventListener("click", closeModal);
    doneButton?.addEventListener("click", closeModal);
    overlay?.addEventListener("click", closeModal);

    // KEYBOARD ACCESSIBILITY
    document.addEventListener("keydown", function (event) {
        if (!modal || modal.hidden) return;

        if (event.key === "Escape") {
            event.preventDefault();
            closeModal();
            return;
        }

        if (event.key === "Tab") {
            const modalBox = modal.querySelector(".modal-box");

            if (!modalBox) return;

            const focusable = Array.from(
                modalBox.querySelectorAll(
                    "button:not([disabled]), " +
                    "a[href], input:not([disabled]), " +
                    "select:not([disabled]), " +
                    "textarea:not([disabled])"
                )
            ).filter(function (element) {
                return element.getClientRects().length > 0;
            });

            if (focusable.length === 0) {
                event.preventDefault();
                return;
            }

            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            const active = document.activeElement;

            if (
                event.shiftKey &&
                (active === first || !modalBox.contains(active))
            ) {
                event.preventDefault();
                last.focus();

            } else if (
                !event.shiftKey &&
                (active === last || !modalBox.contains(active))
            ) {
                event.preventDefault();
                first.focus();
            }
        }
    });

    // CONFIRM / DECLINE BOOKING
    let isSubmitting = false;

    document.querySelectorAll(".status-form").forEach(function (form) {

        form.addEventListener("submit", function (event) {
            if (isSubmitting) {
                event.preventDefault();
                return;
            }

            const button = form.querySelector("button[type='submit']");

            if (!button) {
                event.preventDefault();
                return;
            }

            const message =
                button.dataset.confirm ||
                "Are you sure you want to update this booking?";

            if (!window.confirm(message)) {
                event.preventDefault();
                return;
            }

            // PREVENT DUPLICATE SUBMISSIONS
            isSubmitting = true;

            document.querySelectorAll(
                ".status-form button[type='submit']"
            ).forEach(function (actionButton) {
                actionButton.disabled = true;
            });

            button.setAttribute("aria-busy", "true");
            button.innerHTML =
                '<i class="icon icon-loader-circle"></i> Saving...';

     
        });
    });

    window.addEventListener("pageshow", function (event) {
        if (event.persisted) {
            window.location.reload();
        }
    });

});