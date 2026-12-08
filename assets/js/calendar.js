
document.addEventListener("DOMContentLoaded", () => {

    const $ = id => document.getElementById(id);

    const calendarGrid = $("calendarGrid");
    const calendarMonth = $("calendarMonth");
    const calendarFilter = $("calendarFilter");
    const calendarModal = $("calendarModal");
    const modalBox = calendarModal?.querySelector(".calendar-modal-box");

    if (!calendarGrid || !calendarMonth) return;

    let lastFocusedElement = null;
    let previousBodyOverflow = "";
    let bookings = [];
    let policy = {};

    const allowedStatuses = [
        "pending",
        "confirmed",
        "completed"
    ];

    /* LOAD BOOKING AND POLICY DATA */
    try {
        const data = JSON.parse(
            $("calendarBookingData")?.textContent || "null"
        );

        policy = JSON.parse(
            $("calendarPolicyData")?.textContent || "null"
        );

        if (!Array.isArray(data) ||
            !policy ||
            !policy.today ||
            !policy.minimum_date ||
            !policy.preparation_dates ||
            !policy.conflict_dates) {
            throw new Error("Invalid calendar data.");
        }

        bookings = data.filter(booking =>
            booking &&
            allowedStatuses.includes(booking.status)
        );

    } catch (error) {
        console.error("Unable to load calendar data:", error);

        calendarGrid.textContent =
            "Unable to load booking schedules. Please refresh the page.";

        return;
    }

    const preparationDates = policy.preparation_dates;
    const conflictDates = policy.conflict_dates;

    /* PHILIPPINE DATE SETTINGS */
    function getToday() {
        const parts = new Intl.DateTimeFormat("en-US", {
            timeZone: "Asia/Manila",
            year: "numeric",
            month: "numeric",
            day: "numeric"
        }).formatToParts(new Date());

        const values = Object.fromEntries(
            parts.map(part => [part.type, part.value])
        );

        return new Date(
            Number(values.year),
            Number(values.month) - 1,
            Number(values.day)
        );
    }

    function parseDate(value) {
        const [year, month, day] = value.split("-").map(Number);
        return new Date(year, month - 1, day);
    }

    function formatDateKey(date) {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, "0");
        const day = String(date.getDate()).padStart(2, "0");

        return `${year}-${month}-${day}`;
    }

    function addDays(value, days) {
        const date = parseDate(value);
        date.setDate(date.getDate() + days);

        return formatDateKey(date);
    }

    /* CURRENT CALENDAR MONTH */
    let today = getToday();

    if (policy.today > formatDateKey(today)) {
        today = parseDate(policy.today);
    }

    let currentYear = today.getFullYear();
    let currentMonth = today.getMonth();

    function getMinimumDate() {
        const calculatedDate = addDays(
            formatDateKey(today),
            2
        );

        return policy.minimum_date > calculatedDate
            ? policy.minimum_date
            : calculatedDate;
    }

    /* FORMAT DATE */
    function formatDisplayDate(value) {
        if (!value) return "Not provided";

        const date = new Date(value + "T00:00:00+08:00");

        if (Number.isNaN(date.getTime())) {
            return value;
        }

        return date.toLocaleDateString("en-US", {
            timeZone: "Asia/Manila",
            month: "long",
            day: "numeric",
            year: "numeric"
        });
    }

    function formatShortDate(value) {
        if (!value) return "—";

        const date = new Date(value + "T00:00:00+08:00");

        if (Number.isNaN(date.getTime())) {
            return value;
        }

        return date.toLocaleDateString("en-US", {
            timeZone: "Asia/Manila",
            month: "short",
            day: "numeric"
        });
    }

    /* FORMAT EVENT TIME */
    function formatTime(value) {
        if (!value) return "Not provided";

        const [hours, minutes] = value.split(":").map(Number);

        if (!Number.isInteger(hours) ||
            !Number.isInteger(minutes) ||
            hours < 0 || hours > 23 ||
            minutes < 0 || minutes > 59) {
            return "Invalid time";
        }

        return `${hours % 12 || 12}:${String(minutes).padStart(2, "0")} ${hours >= 12 ? "PM" : "AM"}`;
    }

    function formatStatus(status) {
        if (!status) return "Not provided";

        return status.charAt(0).toUpperCase() +
            status.slice(1);
    }

    /* CREATE HTML ELEMENT */
    function createElement(tag, className, text = "") {
        const element = document.createElement(tag);
        element.className = className;
        element.textContent = text;

        return element;
    }

    /* GROUP BOOKINGS BY DATE */
    const bookingsByDate = new Map();
    const bookingsById = new Map();

    bookings.forEach(booking => {
        const date = booking.event_date;

        if (!bookingsByDate.has(date)) {
            bookingsByDate.set(date, []);
        }

        bookingsByDate.get(date).push(booking);

        bookingsById.set(
            String(booking.id),
            booking
        );
    });

    /* CREATE RESERVED BOOKING EVENT */
    function createCalendarEvent(booking) {
        const status = booking.status;
        const packageName =
            booking.package_name || "Photography Session";

        const button = createElement(
            "button",
            `calendar-event ${status}`
        );

        button.type = "button";
        button.dataset.bookingId = booking.id;

        button.append(
            createElement(
                "span",
                "calendar-event-time",
                "Whole-day booking"
            ),
            createElement(
                "span",
                "calendar-event-title",
                packageName
            )
        );

        button.title =
            `${booking.client_name || "Client"} - ${packageName} - ${formatStatus(status)}`;

        button.setAttribute(
            "aria-label",
            `${button.title}, starts at ${formatTime(booking.event_time)}`
        );

        button.addEventListener("click", () => {
            openCalendarModal(booking);
        });

        return button;
    }

    /* CREATE PREPARATION EVENT */
    function createPreparationEvent(preparation) {
        const button = createElement(
            "button",
            "calendar-preparation-event"
        );

        button.type = "button";

        const packageName =
            preparation.package_name || "Photography Session";

        button.append(
            createElement(
                "strong",
                "calendar-preparation-title",
                "Preparation Day"
            ),
            createElement(
                "div",
                "calendar-preparation-name",
                packageName
            ),
            createElement(
                "div",
                "calendar-preparation-date",
                `Event: ${formatShortDate(preparation.event_date)}`
            )
        );

        button.title =
            `Preparation for ${packageName} on ${formatDisplayDate(preparation.event_date)}`;

        button.setAttribute("aria-label", button.title);

        button.addEventListener("click", () => {
            const booking = bookingsById.get(
                String(preparation.booking_id)
            );

            if (booking) {
                openCalendarModal(booking);
            }
        });

        return button;
    }

    /* CREATE RESTRICTION LABEL */
    function createRestrictionLabel(type, message) {
        return createElement(
            "span",
            `calendar-restriction-label ${type}`,
            message
        );
    }

    /* DETERMINE DATE AVAILABILITY */
    function getDateInformation(dateKey) {
        const reserved = bookingsByDate.get(dateKey) || [];
        const preparations = preparationDates[dateKey] || [];
        const conflicts = conflictDates[dateKey] || [];

        let type = "available";

        // Priority: existing bookings and preparation schedules
        if (reserved.length > 0) {
            type = "reserved";

        } else if (preparations.length > 0) {
            type = "preparation";

        } else if (dateKey < formatDateKey(today)) {
            type = "past";

        } else if (conflicts.length > 0) {
            type = "conflict";

        } else if (dateKey < getMinimumDate()) {
            type = "advance";
        }

        return {
            type,
            reserved,
            preparations,
            conflicts
        };
    }

    /* CREATE CALENDAR DAY */
    function createCalendarDay(date) {
        const dayCell = createElement(
            "div",
            "calendar-day"
        );

        const dateKey = formatDateKey(date);
        const selectedFilter = calendarFilter?.value || "all";

        const information = getDateInformation(dateKey);

        dayCell.dataset.date = dateKey;
        dayCell.dataset.availability = information.type;

        if (date.getMonth() !== currentMonth) {
            dayCell.classList.add("other-month");
        }

        if (dateKey === formatDateKey(today)) {
            dayCell.classList.add("today");
            dayCell.setAttribute("aria-current", "date");
        }

        /* APPLY DATE STATUS */
        switch (information.type) {
            case "reserved":
                dayCell.classList.add("reserved");
                dayCell.dataset.reserved = "true";
                dayCell.title = "Reserved for whole-day booking";
                break;

            case "preparation":
                dayCell.classList.add("is-preparation");
                dayCell.title = "Reserved for photography preparation";
                break;

            case "conflict":
                dayCell.classList.add("is-conflict");
                dayCell.title =
                    "A new preparation period would overlap an existing booking";
                break;

            case "advance":
                dayCell.classList.add("is-advance");
                dayCell.title = "Two-day advance notice required";
                break;

            case "available":
                dayCell.classList.add("is-available");
                dayCell.title = "Available for booking";
                break;

            case "past":
                dayCell.title = "Past date";
                break;
        }

        dayCell.appendChild(
            createElement(
                "span",
                "calendar-day-number",
                date.getDate()
            )
        );

        const events = createElement(
            "div",
            "calendar-day-events"
        );

        /* DISPLAY RESERVED EVENTS */
        information.reserved
            .filter(booking =>
                selectedFilter === "all" ||
                selectedFilter === "blocked" ||
                selectedFilter === booking.status
            )
            .forEach(booking => {
                events.appendChild(
                    createCalendarEvent(booking)
                );
            });

        /* DISPLAY PREPARATION DAYS */
        if (selectedFilter === "all" ||
            selectedFilter === "preparation" ||
            selectedFilter === "blocked" ||
            allowedStatuses.includes(selectedFilter)) {

            information.preparations
                .filter(preparation =>
                    !allowedStatuses.includes(selectedFilter) ||
                    preparation.status === selectedFilter
                )
                .forEach(preparation => {
                    events.appendChild(
                        createPreparationEvent(preparation)
                    );
                });
        }

        /* DISPLAY OTHER RESTRICTIONS */
        const showRestrictions =
            selectedFilter === "all" ||
            selectedFilter === "blocked";

        if (showRestrictions) {

            if (information.type === "conflict") {
                const label = createRestrictionLabel(
                    "conflict",
                    "Preparation Conflict"
                );

                label.title = information.conflicts
                    .map(conflict =>
                        `Existing event: ${formatDisplayDate(conflict.event_date)}`
                    )
                    .join("; ");

                events.appendChild(label);
            }

            if (information.type === "advance") {
                events.appendChild(
                    createRestrictionLabel(
                        "advance",
                        "Advance Notice Required"
                    )
                );
            }
        }

        /* DISPLAY AVAILABLE DATES */
        if (information.type === "available" &&
            (selectedFilter === "all" ||
             selectedFilter === "available")) {

            events.appendChild(
                createRestrictionLabel(
                    "available",
                    "Available"
                )
            );
        }

        /* DISPLAY PAST DATES */
        if (information.type === "past" &&
            selectedFilter === "all") {

            events.appendChild(
                createRestrictionLabel(
                    "past",
                    "Past Date"
                )
            );
        }

        if (showRestrictions &&
            information.reserved.length > 0 &&
            (information.preparations.length > 0 ||
             information.conflicts.length > 0)) {

            events.appendChild(
                createRestrictionLabel(
                    "conflict",
                    "Existing Schedule Conflict"
                )
            );
        }

        dayCell.appendChild(events);

        return dayCell;
    }

    /* RENDER MONTHLY CALENDAR */
    function renderCalendar() {
        today = getToday();

        if (policy.today > formatDateKey(today)) {
            today = parseDate(policy.today);
        }

        const firstDay = new Date(
            currentYear,
            currentMonth,
            1
        );

        const firstWeekday = firstDay.getDay();

        const daysInMonth = new Date(
            currentYear,
            currentMonth + 1,
            0
        ).getDate();

        const totalCells =
            Math.ceil((firstWeekday + daysInMonth) / 7) * 7;

        calendarMonth.textContent =
            firstDay.toLocaleDateString("en-US", {
                month: "long",
                year: "numeric"
            });

        const fragment =
            document.createDocumentFragment();

        for (let i = 0; i < totalCells; i++) {
            const date = new Date(
                currentYear,
                currentMonth,
                i - firstWeekday + 1
            );

            fragment.appendChild(
                createCalendarDay(date)
            );
        }

        calendarGrid.replaceChildren(fragment);
    }

    /* PREVIOUS AND NEXT MONTH */
    function changeMonth(amount) {
        const date = new Date(
            currentYear,
            currentMonth + amount,
            1
        );

        currentYear = date.getFullYear();
        currentMonth = date.getMonth();

        renderCalendar();
    }

    $("calendarPrev")?.addEventListener(
        "click",
        () => changeMonth(-1)
    );

    $("calendarNext")?.addEventListener(
        "click",
        () => changeMonth(1)
    );

    /* RETURN TO CURRENT MONTH */
    $("calendarToday")?.addEventListener("click", () => {
        today = getToday();

        if (policy.today > formatDateKey(today)) {
            today = parseDate(policy.today);
        }

        currentYear = today.getFullYear();
        currentMonth = today.getMonth();

        renderCalendar();
    });

    /* CALENDAR FILTER */
    calendarFilter?.addEventListener(
        "change",
        renderCalendar
    );

    /* SET BOOKING DETAILS */
    function setDetail(id, value) {
        const element = $(id);

        if (element) {
            element.textContent =
                String(value ?? "").trim() || "Not provided";
        }
    }

    /* OPEN BOOKING DETAILS MODAL */
    function openCalendarModal(booking) {
        if (!calendarModal ||
            !booking ||
            !calendarModal.hidden) {
            return;
        }

        lastFocusedElement = document.activeElement;
        previousBodyOverflow = document.body.style.overflow;

        const preparationStart =
            booking.preparation_start ||
            addDays(booking.event_date, -2);

        const preparationEnd =
            booking.preparation_end ||
            addDays(booking.event_date, -1);

        const preparationPeriod =
            `${formatDisplayDate(preparationStart)} – ${formatDisplayDate(preparationEnd)}`;

        const details = {
            calendarDetailCode:
                booking.booking_code || `Booking #${booking.id}`,

            calendarDetailStatus:
                formatStatus(booking.status),

            calendarDetailClient:
                booking.client_name,

            calendarDetailPackage:
                booking.package_name || "Photography Session",

            calendarDetailDate:
                formatDisplayDate(booking.event_date),

            calendarDetailTime:
                formatTime(booking.event_time),

            calendarDetailPreparation:
                preparationPeriod,

            calendarDetailLocation:
                booking.location,

            calendarDetailNotes:
                booking.additional_notes?.trim() ||
                "No additional notes."
        };

        Object.entries(details).forEach(([id, value]) => {
            setDetail(id, value);
        });

        const statusElement = $("calendarDetailStatus");

        if (statusElement) {
            statusElement.classList.remove(...allowedStatuses);
            statusElement.classList.add(booking.status);
        }

        calendarModal.hidden = false;
        calendarModal.style.display = "flex";

        document.body.style.overflow = "hidden";

        $("closeCalendarModal")?.focus();
    }

    /* CLOSE BOOKING DETAILS MODAL */
    function closeCalendarModal() {
        if (!calendarModal || calendarModal.hidden) return;

        calendarModal.hidden = true;
        calendarModal.style.display = "none";

        document.body.style.overflow = previousBodyOverflow;

        lastFocusedElement?.focus();
    }

    /* UPCOMING SESSION DETAILS */
    document.querySelectorAll(".calendar-upcoming-item")
        .forEach(item => {

            item.addEventListener("click", () => {
                const booking = bookingsById.get(
                    String(item.dataset.bookingId)
                );

                if (booking) {
                    openCalendarModal(booking);
                }
            });
        });

    /* MODAL CLOSE BUTTONS */
    [
        "closeCalendarModal",
        "calendarModalDone",
        "calendarModalOverlay"
    ].forEach(id => {
        $(id)?.addEventListener(
            "click",
            closeCalendarModal
        );
    });

    /* KEYBOARD ACCESSIBILITY */
    document.addEventListener("keydown", event => {

        if (!calendarModal || calendarModal.hidden) return;

        if (event.key === "Escape") {
            event.preventDefault();
            closeCalendarModal();
            return;
        }

        if (event.key === "Tab" && modalBox) {
            const focusable = Array.from(
                modalBox.querySelectorAll(
                    'button:not([disabled]), a[href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
                )
            ).filter(element =>
                element.getClientRects().length > 0
            );

            if (!focusable.length) {
                event.preventDefault();
                return;
            }

            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            const active = document.activeElement;

            if (event.shiftKey &&
                (active === first || !modalBox.contains(active))) {

                event.preventDefault();
                last.focus();

            } else if (!event.shiftKey &&
                (active === last || !modalBox.contains(active))) {

                event.preventDefault();
                first.focus();
            }
        }
    });

    /* REFRESH OLD DATA AFTER BROWSER BACK */
    window.addEventListener("pageshow", event => {
        if (event.persisted) {
            window.location.reload();
        }
    });

    /* INITIALIZE CALENDAR */
    if (calendarModal) {
        calendarModal.hidden = true;
        calendarModal.style.display = "none";
    }

    renderCalendar();

});