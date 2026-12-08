
/* ==========================================
   PBMS V2 - BOOKING LOGS MANAGEMENT
   Search, Filter, and Activity Details
========================================== */

document.addEventListener("DOMContentLoaded", () => {

    /* ======================================
       ELEMENTS
    ====================================== */

    const searchInput =
        document.getElementById("logsSearch");

    const statusFilter =
        document.getElementById("logsStatusFilter");

    const tableBody =
        document.getElementById("logsTableBody");

    const noResults =
        document.getElementById("noLogsResults");

    const logsModal =
        document.getElementById("logsModal");

    const modalOverlay =
        document.getElementById("logsModalOverlay");

    const closeModalBtn =
        document.getElementById("closeLogsModal");

    const modalDoneBtn =
        document.getElementById("logsModalDone");

    const modalBox =
        logsModal?.querySelector(".logs-modal-box");

    let lastFocusedElement = null;

    /* ======================================
       SEARCH AND FILTER
    ====================================== */

    function filterLogs() {

        if (!tableBody) return;

        const searchValue =
            (searchInput?.value || "")
                .trim()
                .toLowerCase();

        const selectedStatus =
            statusFilter?.value || "all";

        const rows =
            tableBody.querySelectorAll("tr");

        let visibleCount = 0;

        rows.forEach((row) => {

            const rowText =
                row.textContent.toLowerCase();

            const rowStatus =
                (row.dataset.status || "")
                    .toLowerCase();

            const matchesSearch =
                rowText.includes(searchValue);

            const matchesStatus =
                selectedStatus === "all" ||
                rowStatus === selectedStatus;

            const shouldShow =
                matchesSearch && matchesStatus;

            row.hidden = !shouldShow;

            if (shouldShow) {
                visibleCount++;
            }

        });

        /* Show empty search result message */

        if (noResults) {

            noResults.hidden =
                rows.length === 0 ||
                visibleCount > 0;

        }

    }

    /* Search while typing */

    if (searchInput) {

        searchInput.addEventListener(
            "input",
            filterLogs
        );

    }

    /* Filter by activity */

    if (statusFilter) {

        statusFilter.addEventListener(
            "change",
            filterLogs
        );

    }

    /* ======================================
       MODAL DETAILS
    ====================================== */

    function setDetail(elementId, value) {

        const element =
            document.getElementById(elementId);

        if (!element) return;

        element.textContent =
            value === null ||
            value === undefined ||
            value === ""
                ? "N/A"
                : String(value);

    }

    /* ======================================
       OPEN MODAL
    ====================================== */

    function openLogsModal(details) {

        if (!logsModal) return;

        lastFocusedElement =
            document.activeElement;

        setDetail(
            "detailLogId",
            details.id
        );

        setDetail(
            "detailBooking",
            details.booking
        );

        setDetail(
            "detailClient",
            details.client
        );

        setDetail(
            "detailAdmin",
            details.admin
        );

        setDetail(
            "detailOldStatus",
            details.oldStatus
        );

        setDetail(
            "detailNewStatus",
            details.newStatus
        );

        setDetail(
            "detailEventDate",
            details.eventDate
        );

        setDetail(
            "detailLocation",
            details.location
        );

        setDetail(
            "detailDate",
            details.date
        );

        setDetail(
            "detailTime",
            details.time
        );

        setDetail(
            "detailRemarks",
            details.remarks
        );

        logsModal.hidden = false;

        document.body.style.overflow =
            "hidden";

        closeModalBtn?.focus();

    }

    /* ======================================
       CLOSE MODAL
    ====================================== */

    function closeLogsModal() {

        if (!logsModal) return;

        logsModal.hidden = true;

        document.body.style.overflow = "";

        if (
            lastFocusedElement &&
            typeof lastFocusedElement.focus ===
                "function"
        ) {
            lastFocusedElement.focus();
        }

    }

    /* ======================================
       VIEW DETAILS BUTTONS
    ====================================== */

    if (tableBody) {

        tableBody.addEventListener(
            "click",
            (event) => {

                const button =
                    event.target.closest(
                        ".logs-view-btn"
                    );

                if (!button) return;

                const rawDetails =
                    button.dataset.details;

                if (!rawDetails) return;

                try {

                    const details =
                        JSON.parse(rawDetails);

                    openLogsModal(details);

                } catch (error) {

                    console.error(
                        "Unable to load booking log details.",
                        error
                    );

                    alert(
                        "Unable to display activity details."
                    );

                }

            }
        );

    }

    /* ======================================
       CLOSE MODAL EVENTS
    ====================================== */

    closeModalBtn?.addEventListener(
        "click",
        closeLogsModal
    );

    modalDoneBtn?.addEventListener(
        "click",
        closeLogsModal
    );

    modalOverlay?.addEventListener(
        "click",
        closeLogsModal
    );

    /* ======================================
       KEYBOARD SUPPORT
    ====================================== */

    document.addEventListener(
        "keydown",
        (event) => {

            if (!logsModal || logsModal.hidden) {
                return;
            }

            /* ESC closes the modal */

            if (event.key === "Escape") {

                closeLogsModal();
                return;

            }

            /* Keep Tab navigation inside modal */

            if (event.key === "Tab" && modalBox) {

                const focusableElements =
                    Array.from(
                        modalBox.querySelectorAll(
                            'button:not([disabled]), ' +
                            'a[href], ' +
                            'input:not([disabled]), ' +
                            'select:not([disabled]), ' +
                            'textarea:not([disabled]), ' +
                            '[tabindex]:not([tabindex="-1"])'
                        )
                    ).filter(
                        element =>
                            element.getClientRects().length > 0
                    );

                if (focusableElements.length === 0) {
                    event.preventDefault();
                    return;
                }

                const firstElement =
                    focusableElements[0];

                const lastElement =
                    focusableElements[
                        focusableElements.length - 1
                    ];

                if (
                    event.shiftKey &&
                    document.activeElement === firstElement
                ) {

                    event.preventDefault();
                    lastElement.focus();

                } else if (
                    !event.shiftKey &&
                    document.activeElement === lastElement
                ) {

                    event.preventDefault();
                    firstElement.focus();

                }

            }

        }
    );

    /* ======================================
       INITIALIZE
    ====================================== */

    filterLogs();

});
