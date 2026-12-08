
document.addEventListener("DOMContentLoaded", function () {

    const $ = id => document.getElementById(id);

    // Search and filter elements
    const searchInput = $("bookingSearch");
    const statusFilter = $("bookingStatusFilter");
    const bookingRows = document.querySelectorAll(".cmb-booking-row");
    const resultCount = $("bookingResultCount");
    const noResults = $("bookingNoResults");
    const clearFilters = $("clearBookingFilters");
    const tableWrapper = document.querySelector(".cmb-table-wrapper");

    // Modal elements
    const detailsModal = $("bookingDetailsModal");
    const cancelModal = $("cancelBookingModal");
    const closeDetailsButton = $("closeBookingDetails");
    const closeDetailsBottom = $("closeBookingDetailsBottom");
    const openCancelButton = $("openCancelBooking");
    const keepBookingButton = $("keepBooking");
    const cancelForm = $("cancelBookingForm");
    const cancelBookingId = $("cancelBookingId");
    const confirmCancelButton = $("confirmCancelBooking");
    const detailStatusBox = $("detailStatusBox");
    const detailBookingStatus = $("detailBookingStatus");

    let selectedBooking = null;
    let lastViewButton = null;
    let isSubmitting = false;

    // Booking status messages
    const statusMessages = {
        pending:
            "Your event date is reserved while waiting for administrator approval.",

        confirmed:
            "Your booking has been approved. Your event date is confirmed.",

        completed:
            "Your photography session has been completed. Thank you for choosing PBMS!",

        declined:
            "Your booking request was declined. Your reservation has been released.",

        cancelled:
            "This booking has been cancelled. Your reservation has been released.",

        unknown:
            "The current booking status is unavailable."
    };

    // Search and filter bookings
    function filterBookings() {
        const search = searchInput?.value.trim().toLowerCase() || "";
        const status = statusFilter?.value || "all";

        let visibleCount = 0;

        bookingRows.forEach(row => {
            const matchesSearch =
                (row.dataset.search || "").toLowerCase().includes(search);

            const matchesStatus =
                status === "all" || row.dataset.status === status;

            const visible = matchesSearch && matchesStatus;

            row.hidden = !visible;

            if (visible) visibleCount++;
        });

        if (resultCount) {
            resultCount.textContent =
                `Showing ${visibleCount} of ${bookingRows.length} bookings`;
        }

        if (noResults) noResults.hidden = visibleCount !== 0;
        if (tableWrapper) tableWrapper.hidden = visibleCount === 0;
    }

    searchInput?.addEventListener("input", filterBookings);
    statusFilter?.addEventListener("change", filterBookings);

    clearFilters?.addEventListener("click", () => {
        if (searchInput) searchInput.value = "";
        if (statusFilter) statusFilter.value = "all";

        filterBookings();
        searchInput?.focus();
    });

    // Helper functions
    function setText(id, value) {
        const element = $(id);

        if (element) {
            element.textContent = value;
        }
    }

    function updateBodyScroll() {
        document.body.classList.toggle(
            "cmb-modal-open",
            Boolean(detailsModal?.open || cancelModal?.open)
        );
    }

    // Display booking details
    function showBookingDetails(button) {
        if (!detailsModal || isSubmitting) return;

        lastViewButton = button;

        const data = button.dataset;

        const status = Object.keys(statusMessages).includes(data.status)
            ? data.status
            : "unknown";

        selectedBooking = {
            id: data.id,
            code: data.code || "Not available",
            status: status,
            canCancel: data.canCancel === "1" && status === "pending"
        };

        // Booking information
        const details = {
            detailBookingCode: selectedBooking.code,
            detailPackage: data.package || "Not available",
            detailDuration: "Whole-day booking",
            detailEventDate: data.date || "Not available",
            detailEventTime: data.time || "Not available",
            detailLocation: data.location || "Not available",
            detailNotes: data.notes?.trim() || "No additional notes provided.",
            detailCreated: data.created || "Not available",
            detailUpdated: data.updated || "Not available",
            detailPrice: data.price || "Not available",
            detailStatusMessage: statusMessages[status]
        };

        Object.entries(details).forEach(([id, value]) => {
            setText(id, value);
        });

        // Booking status
        if (detailBookingStatus) {
            detailBookingStatus.className =
                "cmb-status cmb-status-" + status;

            detailBookingStatus.textContent =
                status.charAt(0).toUpperCase() + status.slice(1);
        }

        if (detailStatusBox) {
            detailStatusBox.className =
                "cmb-detail-status-box " + status;
        }

        // Show cancellation button only when eligible
        if (openCancelButton) {
            openCancelButton.hidden = !selectedBooking.canCancel;
        }

        if (!detailsModal.open) {
            detailsModal.showModal();
        }

        updateBodyScroll();
        closeDetailsButton?.focus();
    }

    // View booking buttons
    document.querySelectorAll(".cmb-view-btn").forEach(button => {
        button.addEventListener("click", () => {
            showBookingDetails(button);
        });
    });

    // Close booking details
    function closeBookingDetails() {
        if (isSubmitting || cancelModal?.open) return;

        if (detailsModal?.open) {
            detailsModal.close();
        }

        updateBodyScroll();
    }

    closeDetailsButton?.addEventListener("click", closeBookingDetails);
    closeDetailsBottom?.addEventListener("click", closeBookingDetails);

    detailsModal?.addEventListener("click", event => {
        if (event.target === detailsModal) {
            closeBookingDetails();
        }
    });

    detailsModal?.addEventListener("close", () => {
        updateBodyScroll();

        if (!cancelModal?.open) {
            lastViewButton?.focus();
        }
    });

    // Open cancellation confirmation
    function openCancellationModal() {
        if (
            !selectedBooking?.canCancel ||
            !cancelModal ||
            !cancelBookingId ||
            isSubmitting
        ) {
            return;
        }

        cancelBookingId.value = selectedBooking.id;

        setText("cancelBookingCode", selectedBooking.code);

        if (!cancelModal.open) {
            cancelModal.showModal();
        }

        updateBodyScroll();
        keepBookingButton?.focus();
    }

    openCancelButton?.addEventListener("click", openCancellationModal);

    // Close cancellation confirmation
    function closeCancellationModal() {
        if (isSubmitting) return;

        if (cancelModal?.open) {
            cancelModal.close();
        }

        updateBodyScroll();
    }

    keepBookingButton?.addEventListener("click", closeCancellationModal);

    cancelModal?.addEventListener("click", event => {
        if (event.target === cancelModal) {
            closeCancellationModal();
        }
    });

    // Prevent closing while submitting
    cancelModal?.addEventListener("cancel", event => {
        if (isSubmitting) event.preventDefault();
    });

    cancelModal?.addEventListener("close", () => {
        updateBodyScroll();

        if (!isSubmitting && cancelBookingId) {
            cancelBookingId.value = "";
        }

        if (detailsModal?.open) {
            openCancelButton?.focus();
        }
    });

    // Submit cancellation request
    cancelForm?.addEventListener("submit", event => {

        if (isSubmitting) {
            event.preventDefault();
            return;
        }

        if (
            !selectedBooking?.canCancel ||
            !cancelBookingId ||
            cancelBookingId.value !== String(selectedBooking.id)
        ) {
            event.preventDefault();
            alert("Invalid booking request. Please refresh the page.");
            return;
        }

        isSubmitting = true;

        if (confirmCancelButton) {
            confirmCancelButton.disabled = true;
            confirmCancelButton.textContent = "Cancelling...";
            confirmCancelButton.setAttribute("aria-busy", "true");
        }

        if (keepBookingButton) {
            keepBookingButton.disabled = true;
        }

        // PHP validates and processes the cancellation.
    });

    // Refresh when returning using the browser back button
    window.addEventListener("pageshow", event => {
        if (event.persisted) {
            window.location.reload();
        }
    });

    // Initialize page
    filterBookings();
    updateBodyScroll();

});