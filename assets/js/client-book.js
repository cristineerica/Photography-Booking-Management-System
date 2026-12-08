/* =========================================
   PBMS V2 - CLIENT BOOKING FUNCTIONALITY
   OPTION C + PSGC API INTEGRATION
========================================= */

document.addEventListener("DOMContentLoaded", function () {

    // FORM ELEMENTS
    const bookingForm = document.getElementById("bookingForm");
    const packageSelect = document.getElementById("packageId");
    const eventDate = document.getElementById("eventDate");
    const eventTime = document.getElementById("eventTime");
    const locationInput = document.getElementById("location");
    const submitButton = document.getElementById("submitBooking");
    const dateAvailability = document.getElementById("dateAvailability");

    // SUMMARY ELEMENTS
    const summaryName = document.getElementById("summaryName");
    const summaryDescription = document.getElementById("summaryDescription");
    const summaryCoverage = document.getElementById("summaryDuration");
    const summaryPrice = document.getElementById("summaryPrice");
    const summaryDate = document.getElementById("summaryDate");
    const summaryTime = document.getElementById("summaryTime");
    const summaryPreparation = document.getElementById("summaryPreparation");
    const summaryPriceDetails = document.getElementById("summaryPriceDetails");

    // CHECK REQUIRED ELEMENTS
    if (!bookingForm || !packageSelect || !eventDate ||
        !eventTime || !locationInput || !submitButton ||
        !dateAvailability || !summaryName ||
        !summaryDescription || !summaryCoverage ||
        !summaryPrice || !summaryDate || !summaryTime ||
        !summaryPreparation || !summaryPriceDetails) {
        return;
    }

    // BOOKING AVAILABILITY DATA
    let unavailableDates = new Set();
    let reservedDates = new Set();
    let preparationDates = new Set();

    let availabilityLoaded =
        bookingForm.dataset.availabilityReady === "1";

    try {
        const unavailable = JSON.parse(
            bookingForm.dataset.unavailableDates || "null"
        );
        const reserved = JSON.parse(
            bookingForm.dataset.reservedDates || "null"
        );
        const preparation = JSON.parse(
            bookingForm.dataset.preparationDates || "null"
        );

        if (!Array.isArray(unavailable) ||
            !Array.isArray(reserved) ||
            !Array.isArray(preparation)) {
            throw new Error("Invalid booking availability data.");
        }

        unavailableDates = new Set(unavailable);
        reservedDates = new Set(reserved);
        preparationDates = new Set(preparation);

    } catch (error) {
        console.error("Unable to load availability:", error);
        availabilityLoaded = false;
    }

    let isSubmitting = false;
    const originalButtonContent = submitButton.innerHTML;

    // FORMAT PACKAGE PRICE
    function formatPrice(price) {
        return new Intl.NumberFormat("en-PH", {
            style: "currency",
            currency: "PHP",
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        }).format(Number(price) || 0);
    }

    // GET CURRENT PHILIPPINE DATE
    function getTodayPH() {
        const parts = new Intl.DateTimeFormat("en-CA", {
            timeZone: "Asia/Manila",
            year: "numeric",
            month: "2-digit",
            day: "2-digit"
        }).formatToParts(new Date());

        const year = parts.find(p => p.type === "year").value;
        const month = parts.find(p => p.type === "month").value;
        const day = parts.find(p => p.type === "day").value;

        return `${year}-${month}-${day}`;
    }

    // ADD OR SUBTRACT CALENDAR DAYS
    function addDays(value, days) {
        if (!value) return "";

        const date = new Date(value + "T00:00:00Z");

        if (Number.isNaN(date.getTime())) return "";

        date.setUTCDate(date.getUTCDate() + days);

        return date.toISOString().slice(0, 10);
    }

    // EARLIEST ALLOWED BOOKING DATE
    function getMinimumDate() {
        const calculatedDate = addDays(getTodayPH(), 2);
        const serverDate = bookingForm.dataset.minDate || "";

        return serverDate > calculatedDate
            ? serverDate
            : calculatedDate;
    }

    // FORMAT EVENT DATE
    function formatDate(value) {
        if (!value) return "Not selected";

        const date = new Date(value + "T00:00:00+08:00");

        if (Number.isNaN(date.getTime())) {
            return "Not selected";
        }

        return date.toLocaleDateString("en-PH", {
            timeZone: "Asia/Manila",
            month: "short",
            day: "numeric",
            year: "numeric"
        });
    }

    // FORMAT EVENT TIME
    function formatTime(value) {
        if (!value) return "Not selected";

        const parts = value.split(":");
        let hours = Number(parts[0]);
        const minutes = parts[1];
        const period = hours >= 12 ? "PM" : "AM";

        hours = hours % 12 || 12;

        return `${hours}:${minutes} ${period}`;
    }

    // DISPLAY PRICING MESSAGE
    function showPricingMessage(message) {
        summaryPriceDetails.replaceChildren();

        const paragraph = document.createElement("p");
        paragraph.textContent = message;

        summaryPriceDetails.appendChild(paragraph);
    }

    // UPDATE PACKAGE PRICING BREAKDOWN
    function updatePriceDetails(selectedOption) {
        summaryPriceDetails.replaceChildren();

        if (!selectedOption || !selectedOption.value) {
            showPricingMessage(
                "Select a package to view its pricing breakdown."
            );
            return;
        }

        let details = [];

        try {
            details = JSON.parse(
                selectedOption.dataset.priceDetails || "[]"
            );

            if (!Array.isArray(details)) {
                throw new Error("Invalid pricing details.");
            }

        } catch (error) {
            console.error("Pricing details error:", error);
            showPricingMessage("Unable to display pricing details.");
            return;
        }

        if (details.length === 0) {
            showPricingMessage(
                "Detailed pricing inclusions will be available soon."
            );
            return;
        }

        details.forEach(function (detail) {
            const row = document.createElement("div");
            row.className = "cb-cost-item";

            const name = document.createElement("span");
            name.textContent = detail.item_name || "Service";

            const amount = document.createElement("strong");
            amount.textContent = formatPrice(detail.amount);

            row.appendChild(name);
            row.appendChild(amount);

            summaryPriceDetails.appendChild(row);
        });
    }

    // UPDATE PACKAGE SUMMARY
    function updatePackageSummary() {
        const selectedOption =
            packageSelect.options[packageSelect.selectedIndex];

        if (!selectedOption || !selectedOption.value) {
            summaryName.textContent = "No package selected";
            summaryDescription.textContent =
                "Select a package to view its details.";

            summaryCoverage.textContent = "—";
            summaryPrice.textContent = formatPrice(0);

            updatePriceDetails(null);
            return;
        }

        summaryName.textContent =
            selectedOption.dataset.name || "Photography Package";

        summaryDescription.textContent =
            selectedOption.dataset.description ||
            "No description available.";

        summaryPrice.textContent =
            formatPrice(selectedOption.dataset.price);

        summaryCoverage.textContent = "Whole-day booking";

        updatePriceDetails(selectedOption);
    }

    // UPDATE PREPARATION PERIOD
    function updatePreparationSummary() {
        if (!eventDate.value) {
            summaryPreparation.textContent = "Not selected";
            return;
        }

        const firstDay = addDays(eventDate.value, -2);
        const secondDay = addDays(eventDate.value, -1);

        summaryPreparation.textContent =
            `${formatDate(firstDay)} – ${formatDate(secondDay)}`;
    }

    // UPDATE DATE AND TIME SUMMARY
    function updateScheduleSummary() {
        summaryDate.textContent = formatDate(eventDate.value);
        summaryTime.textContent = formatTime(eventTime.value);

        updatePreparationSummary();
    }

    // DISPLAY AVAILABILITY MESSAGE
    function showDateMessage(message, type = "default") {
        dateAvailability.textContent = message;

        dateAvailability.classList.remove(
            "is-error", "is-success"
        );

        eventDate.classList.remove("is-invalid");
        eventDate.removeAttribute("aria-invalid");

        if (type === "available") {
            dateAvailability.classList.add("is-success");

        } else if (type === "unavailable") {
            dateAvailability.classList.add("is-error");
            eventDate.classList.add("is-invalid");
            eventDate.setAttribute("aria-invalid", "true");
        }
    }

    // REJECT INVALID DATE
    function rejectDate(message) {
        eventDate.setCustomValidity(message);
        showDateMessage(message, "unavailable");
        return false;
    }

    // UPDATE SUBMIT BUTTON
    function updateSubmitButton() {
        submitButton.disabled =
            isSubmitting ||
            !availabilityLoaded ||
            !packageSelect.value ||
            !eventDate.value ||
            !eventTime.value ||
            !locationInput.value.trim() ||
            !eventDate.validity.valid ||
            !eventTime.validity.valid ||
            !locationInput.validity.valid;
    }

    // OPTION C - CHECK BOOKING AVAILABILITY
    function validateAvailability() {
        eventDate.setCustomValidity("");
        eventDate.min = getMinimumDate();

        if (!availabilityLoaded) {
            return rejectDate(
                "Unable to check availability. Please refresh the page."
            );
        }

        if (!eventDate.value) {
            showDateMessage(
                "Choose an available event date at least two days in advance."
            );
            return false;
        }

        // TWO-DAY ADVANCE BOOKING
        if (eventDate.value < eventDate.min) {
            return rejectDate(
                "Bookings must be made at least two calendar days in advance."
            );
        }

        // RESERVED EVENT DATE
        if (reservedDates.has(eventDate.value)) {
            return rejectDate(
                "This date is already reserved. Please choose another date."
            );
        }

        // TWO-DAY PREPARATION PERIOD
        if (preparationDates.has(eventDate.value)) {
            return rejectDate(
                "This date is blocked for photography preparation."
            );
        }

        // PREVENT OVERLAPPING PREPARATION
        if (unavailableDates.has(eventDate.value)) {
            return rejectDate(
                "The required preparation period overlaps an existing booking."
            );
        }

        showDateMessage(
            "Date available, subject to final booking verification.",
            "available"
        );

        return true;
    }

    // VALIDATE COMPLETE EVENT SCHEDULE
    function validateSchedule() {
        eventTime.setCustomValidity("");

        if (!validateAvailability()) {
            updateSubmitButton();
            return false;
        }

        if (!eventTime.value) {
            updateSubmitButton();
            return false;
        }

        const selectedSchedule = new Date(
            `${eventDate.value}T${eventTime.value}+08:00`
        );

        if (Number.isNaN(selectedSchedule.getTime()) ||
            selectedSchedule <= new Date()) {

            eventTime.setCustomValidity(
                "Please select a future event date and time."
            );

            updateSubmitButton();
            return false;
        }

        updateSubmitButton();
        return true;
    }

    // PACKAGE SELECTION
    packageSelect.addEventListener("change", function () {
        updatePackageSummary();
        validateSchedule();
    });

    // EVENT DATE AND TIME SELECTION
    function handleScheduleChange() {
        updateScheduleSummary();
        validateSchedule();
    }

    eventDate.addEventListener("input", handleScheduleChange);
    eventDate.addEventListener("change", handleScheduleChange);
    eventTime.addEventListener("input", handleScheduleChange);
    eventTime.addEventListener("change", handleScheduleChange);

    // LOCATION INPUT
    locationInput.addEventListener("input", function () {
        locationInput.setCustomValidity("");
        updateSubmitButton();
    });

    /* =========================================
       PSGC API - PHILIPPINE LOCATION SELECTOR
    ========================================= */

    const fields = document.getElementById("psgcFields");
    const region = document.getElementById("psgcRegion");
    const province = document.getElementById("psgcProvince");
    const municipality = document.getElementById("psgcMunicipality");
    const barangay = document.getElementById("psgcBarangay");
    const venue = document.getElementById("psgcVenue");
    const status = document.getElementById("psgcStatus");

    if (fields && region && province &&
        municipality && barangay && venue && status) {

        let version = 0;
        let controller;
        let generatedAddress = null;

        const placeholders = new Map([
            [region, "Select region"],
            [province, "Select province"],
            [municipality, "Select city or municipality"],
            [barangay, "Select barangay"]
        ]);

        // RESET LOCATION DROPDOWN
        function reset(select) {
            select.replaceChildren(
                new Option(placeholders.get(select), "")
            );
            select.disabled = true;
        }

        // CANCEL OUTDATED API REQUESTS
        function beginRequest() {
            if (controller) controller.abort();

            controller = new AbortController();

            return {
                id: ++version,
                signal: controller.signal
            };
        }

        // FETCH LOCATION DATA FROM PSGC API
        async function load(type, code, request) {
            const params = new URLSearchParams({ type });

            if (code) params.set("code", code);

            const response = await fetch(
                "../api/locations.php?" + params,
                {
                    signal: request.signal,
                    headers: {
                        Accept: "application/json"
                    }
                }
            );

            const result = await response.json();

            if (!response.ok ||
                result.success !== true ||
                !Array.isArray(result.data)) {

                throw new Error("Location service unavailable");
            }

            return result.data;
        }

        // POPULATE LOCATION DROPDOWN
        function fill(select, rows) {
            reset(select);

            rows.forEach(function (row) {
                select.add(new Option(row.name, row.code));
            });

            select.disabled = rows.length === 0;
        }

        // GET SELECTED LOCATION NAME
        function label(select) {
            return select.value
                ? select.options[select.selectedIndex].text
                : "";
        }

        // CLEAR PREVIOUS GENERATED ADDRESS
        function clearGenerated() {
            if (generatedAddress !== null &&
                locationInput.value === generatedAddress) {

                locationInput.value = "";

                locationInput.dispatchEvent(
                    new Event("input", { bubbles: true })
                );
            }

            generatedAddress = null;
        }

        // GENERATE COMPLETE EVENT ADDRESS
        function composeAddress() {
            if (!region.value ||
                !municipality.value ||
                !barangay.value) {
                return;
            }

            const address = [
                venue.value.trim(),
                label(barangay),
                label(municipality),
                label(province),
                label(region)
            ].filter(Boolean).join(", ");

            if (address.length > 255) {
                clearGenerated();

                status.textContent =
                    "Address is too long. Enter a shorter complete address manually.";

                return;
            }

            locationInput.value = address;
            generatedAddress = address;

            locationInput.dispatchEvent(
                new Event("input", { bubbles: true })
            );

            status.textContent =
                "Address generated using PSGC Cloud API. Review or edit it below.";
        }

        // HANDLE API CONNECTION FAILURE
        function failure(request) {
            if (request.id !== version) return;

            status.textContent =
                "Unable to load locations. Change your selection to retry or enter the complete address manually.";
        }

        /* =========================================
           REGION SELECTION
        ========================================= */

        region.addEventListener("change", async function () {
            const request = beginRequest();

            reset(province);
            reset(municipality);
            reset(barangay);
            clearGenerated();

            if (!region.value) return;

            status.textContent = "Loading provinces...";

            try {
                const rows = await load(
                    "provinces",
                    region.value,
                    request
                );

                if (request.id !== version) return;

                fill(province, rows);

                if (rows.length) {
                    province.options[0].text =
                        "All cities / no province";

                    status.textContent =
                        "Select a province or choose a city directly.";
                }

                const cities = await load(
                    "region_municipalities",
                    region.value,
                    request
                );

                if (request.id !== version) return;

                fill(municipality, cities);

                status.textContent = rows.length
                    ? "Select a province or city / municipality."
                    : "Select a city / municipality (no province required).";

            } catch (error) {
                failure(request);
            }
        });

        /* =========================================
           PROVINCE SELECTION
        ========================================= */

        province.addEventListener("change", async function () {
            const request = beginRequest();

            reset(municipality);
            reset(barangay);
            clearGenerated();

            status.textContent =
                "Loading cities and municipalities...";

            try {
                const rows = await load(
                    province.value
                        ? "municipalities"
                        : "region_municipalities",

                    province.value || region.value,
                    request
                );

                if (request.id !== version) return;

                fill(municipality, rows);

                status.textContent =
                    "Select a city or municipality.";

            } catch (error) {
                failure(request);
            }
        });

        /* =========================================
           CITY / MUNICIPALITY SELECTION
        ========================================= */

        municipality.addEventListener("change", async function () {
            const request = beginRequest();

            reset(barangay);
            clearGenerated();

            if (!municipality.value) return;

            status.textContent = "Loading barangays...";

            try {
                const rows = await load(
                    "barangays",
                    municipality.value,
                    request
                );

                if (request.id !== version) return;

                fill(barangay, rows);

                status.textContent =
                    "Select a barangay and enter your venue.";

            } catch (error) {
                failure(request);
            }
        });

        /* =========================================
           BARANGAY AND VENUE SELECTION
        ========================================= */

        barangay.addEventListener("change", function () {
            clearGenerated();
            composeAddress();
        });

        venue.addEventListener("input", composeAddress);

        /* =========================================
           INITIALIZE PSGC API
        ========================================= */

        fields.hidden = false;
        venue.disabled = false;

        status.textContent = "Loading Philippine regions...";

        const request = beginRequest();

        load("regions", "", request)
            .then(function (rows) {
                if (request.id !== version) return;

                fill(region, rows);

                status.textContent =
                    "Select your region. Powered by PSGC Cloud API.";
            })
            .catch(function () {
                failure(request);
            });
    }

    /* =========================================
       BOOKING FORM SUBMISSION
    ========================================= */

    bookingForm.addEventListener("submit", function (event) {

        if (isSubmitting) {
            event.preventDefault();
            return;
        }

        // RECHECK BOOKING RESTRICTIONS
        if (!validateSchedule()) {
            event.preventDefault();
            bookingForm.reportValidity();
            return;
        }

        // VALIDATE PACKAGE
        if (!packageSelect.value) {
            event.preventDefault();
            packageSelect.reportValidity();
            return;
        }

        // VALIDATE LOCATION
        if (locationInput.value.trim() === "") {
            event.preventDefault();

            locationInput.setCustomValidity(
                "Please enter your event location."
            );

            locationInput.reportValidity();
            return;
        }

        // FINAL VALIDATION
        if (!bookingForm.checkValidity()) {
            event.preventDefault();
            bookingForm.reportValidity();
            return;
        }

        // PREVENT DUPLICATE SUBMISSIONS
        isSubmitting = true;
        submitButton.disabled = true;

        submitButton.setAttribute("aria-busy", "true");

        submitButton.innerHTML = `
            <i class="icon icon-loader-circle"></i>
            Submitting Booking...
        `;

        // PHP WILL RECHECK ALL BOOKING RESTRICTIONS
        // BEFORE SAVING THE RESERVATION
    });

    /* =========================================
       RESTORE PAGE AFTER BROWSER BACK
    ========================================= */

    window.addEventListener("pageshow", function (event) {

        if (event.persisted) {
            window.location.reload();
            return;
        }

        isSubmitting = false;
        submitButton.innerHTML = originalButtonContent;
        submitButton.removeAttribute("aria-busy");

        eventDate.min = getMinimumDate();

        updatePackageSummary();
        updateScheduleSummary();
        validateSchedule();
    });

    /* =========================================
       INITIALIZE BOOKING PAGE
    ========================================= */

    eventDate.min = getMinimumDate();

    updatePackageSummary();
    updateScheduleSummary();
    validateSchedule();

});