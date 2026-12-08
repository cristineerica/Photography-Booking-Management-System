
document.addEventListener("DOMContentLoaded", () => {

    const bookingData =
        document.getElementById("reportsBookingData");

    const periodSelect =
        document.getElementById("reportsPeriod");

    const customDates =
        document.getElementById("reportsCustomDates");

    const startDateInput =
        document.getElementById("reportsStartDate");

    const endDateInput =
        document.getElementById("reportsEndDate");

    const applyBtn =
        document.getElementById("reportsApply");

    const resetBtn =
        document.getElementById("reportsReset");

    const exportBtn =
        document.getElementById("reportsExport");

    const filterMessage =
        document.getElementById("reportsFilterMessage");

    const periodLabel =
        document.getElementById("reportsPeriodLabel");

    const tableBody =
        document.getElementById("reportsTableBody");

    const tableEmpty =
        document.getElementById("reportsTableEmpty");

    const packageEmpty =
        document.getElementById("reportsPackageEmpty");

    const packageChartContainer =
        document.getElementById(
            "reportsPackageChartContainer"
        );

    const trendNote =
        document.getElementById("bookingTrendNote");
    let bookings = [];

    let dataError = false;

    try {

        const parsedData = JSON.parse(
            bookingData?.textContent || "[]"
        );

        if (!Array.isArray(parsedData)) {

            throw new Error("Invalid booking data.");

        }

        bookings = parsedData;

    } catch (error) {

        console.error(
            "Unable to load report data.",
            error
        );

        dataError = true;

    }

    let filteredBookings = [...bookings];

    let activePeriod = "all";

    let activeStartDate = "";

    let activeEndDate = "";
    let trendChart = null;

    let statusChart = null;

    let packagesChart = null;

    const chartAvailable =
        typeof window.Chart === "function";

    const colors = {

        purple: "#8957c5",

        purpleLight: "rgba(137, 87, 197, 0.12)",

        pending: "#e3a241",

        confirmed: "#42ac78",

        completed: "#588bd3",

        declined: "#df777d",

        cancelled: "#a6a0b2",

        empty: "#eee6f6",

        grid: "#eee7f4",

        text: "#81708f"

    };

    const statuses = [
        "pending",
        "confirmed",
        "completed",
        "declined",
        "cancelled"
    ];
    function getToday() {

        const parts = new Intl.DateTimeFormat(
            "en-US",
            {
                timeZone: "Asia/Manila",
                year: "numeric",
                month: "numeric",
                day: "numeric"
            }
        ).formatToParts(new Date());

        const values = {};

        parts.forEach(part => {

            values[part.type] = part.value;

        });

        return new Date(
            Number(values.year),
            Number(values.month) - 1,
            Number(values.day)
        );

    }

    function dateKey(date) {

        const year = date.getFullYear();

        const month = String(
            date.getMonth() + 1
        ).padStart(2, "0");

        const day = String(
            date.getDate()
        ).padStart(2, "0");

        return `${year}-${month}-${day}`;

    }

    function getBookingDate(booking) {

        return String(
            booking.created_at || ""
        ).substring(0, 10);

    }

    function formatDate(value) {

        if (!value) {

            return "—";

        }

        const rawDate =
            String(value).substring(0, 10);

        const parts =
            rawDate.split("-").map(Number);

        if (parts.length !== 3) {

            return rawDate;

        }

        const date = new Date(
            parts[0],
            parts[1] - 1,
            parts[2]
        );

        if (
            Number.isNaN(date.getTime()) ||
            dateKey(date) !== rawDate
        ) {

            return rawDate;

        }

        return date.toLocaleDateString(
            "en-US",
            {
                month: "short",
                day: "numeric",
                year: "numeric"
            }
        );

    }

    function normalizeStatus(status) {

        return String(status || "")
            .trim()
            .toLowerCase();

    }

    function capitalize(value) {

        const text = String(value || "");

        return text
            ? text.charAt(0).toUpperCase() +
              text.slice(1)
            : "Unknown";

    }
    function setText(id, value) {

        const element =
            document.getElementById(id);

        if (element) {

            element.textContent = value;

        }

    }

    function showMessage(message, success = false) {

        if (!filterMessage) {

            return;

        }

        filterMessage.textContent = message;

        filterMessage.classList.toggle(
            "success",
            success
        );

        filterMessage.hidden = false;

    }

    function clearMessage() {

        if (!filterMessage) {

            return;

        }

        filterMessage.hidden = true;

        filterMessage.textContent = "";

        filterMessage.classList.remove(
            "success"
        );

    }

    periodSelect?.addEventListener(
        "change",
        () => {

            clearMessage();

            if (customDates) {

                customDates.hidden =
                    periodSelect.value !== "custom";

            }

        }
    );

    function applyFilter() {

        clearMessage();

        if (dataError) {

            showMessage(
                "Report data could not be loaded."
            );

            return;

        }

        const selectedPeriod =
            periodSelect?.value || "all";

        const today = getToday();

        const year = today.getFullYear();

        const month = today.getMonth();

        let start = "";

        let end = "";

        let label = "";

        switch (selectedPeriod) {

            case "month":

                start = dateKey(
                    new Date(year, month, 1)
                );

                end = dateKey(
                    new Date(year, month + 1, 0)
                );

                label = "Showing bookings for this month";

                break;

            case "last-month":

                start = dateKey(
                    new Date(year, month - 1, 1)
                );

                end = dateKey(
                    new Date(year, month, 0)
                );

                label = "Showing bookings for last month";

                break;

            case "year":

                start = dateKey(
                    new Date(year, 0, 1)
                );

                end = dateKey(
                    new Date(year, 11, 31)
                );

                label =
                    `Showing bookings for ${year}`;

                break;

            case "custom":

                start =
                    startDateInput?.value || "";

                end =
                    endDateInput?.value || "";

                if (!start || !end) {

                    showMessage(
                        "Please select both start and end dates."
                    );

                    return;

                }

                if (start > end) {

                    showMessage(
                        "Start date must not be later than end date."
                    );

                    return;

                }

                label =
                    `Showing bookings from ${formatDate(start)}` +
                    ` to ${formatDate(end)}`;

                break;

            default:

                label =
                    "Showing all booking records";

                break;

        }

        activePeriod = selectedPeriod;

        activeStartDate = start;

        activeEndDate = end;

        if (selectedPeriod === "all") {

            filteredBookings = [...bookings];

        } else {

            filteredBookings = bookings.filter(
                booking => {

                    const bookingDate =
                        getBookingDate(booking);

                    return (
                        bookingDate !== "" &&
                        bookingDate >= start &&
                        bookingDate <= end
                    );

                }
            );

        }

        if (periodLabel) {

            periodLabel.textContent = label;

        }

        updateReports();

        showMessage(
            `${filteredBookings.length} booking record(s) found.`,
            true
        );

    }

    applyBtn?.addEventListener(
        "click",
        applyFilter
    );

    resetBtn?.addEventListener(
        "click",
        () => {

            if (periodSelect) {

                periodSelect.value = "all";

            }

            if (startDateInput) {

                startDateInput.value = "";

            }

            if (endDateInput) {

                endDateInput.value = "";

            }

            if (customDates) {

                customDates.hidden = true;

            }

            activePeriod = "all";

            activeStartDate = "";

            activeEndDate = "";

            filteredBookings = [...bookings];

            clearMessage();

            if (periodLabel) {

                periodLabel.textContent =
                    "Showing all booking records";

            }

            updateReports();

            if (dataError) {

                showMessage(
                    "Report data could not be loaded."
                );

            }

        }
    );
    function calculateStatistics(data) {

        const stats = {

            total: data.length,

            pending: 0,

            confirmed: 0,

            completed: 0,

            declined: 0,

            cancelled: 0

        };

        data.forEach(booking => {

            const status =
                normalizeStatus(booking.status);

            if (statuses.includes(status)) {

                stats[status]++;

            }

        });

        stats.completionRate =
            stats.total > 0

                ? (
                    (stats.completed / stats.total) *
                    100
                ).toFixed(1)

                : "0";

        return stats;

    }

    /* ======================================
       UPDATE STATISTICS CARDS
    ====================================== */

    function updateStatistics(stats) {

        setText(
            "reportTotalBookings",
            stats.total.toLocaleString()
        );

        setText(
            "reportCompleted",
            stats.completed.toLocaleString()
        );

        setText(
            "reportCompletionRate",
            `${stats.completionRate}%`
        );

        setText(
            "donutTotal",
            stats.total.toLocaleString()
        );

        setText("legendPending", stats.pending);

        setText("legendConfirmed", stats.confirmed);

        setText("legendCompleted", stats.completed);

        setText("legendDeclined", stats.declined);

        setText("legendCancelled", stats.cancelled);

        setText(
            "reportsRecordCount",
            `${stats.total} Records`
        );

        /*
           Registered Clients remains unchanged
           because it represents all-time users.
        */

    }

    function getMonthlyTrendData(data) {

        const today = getToday();

        const counts = new Map();

        data.forEach(booking => {

            const monthKey =
                getBookingDate(booking)
                    .substring(0, 7);

            if (
                /^\d{4}-(0[1-9]|1[0-2])$/
                    .test(monthKey)
            ) {

                counts.set(
                    monthKey,
                    (counts.get(monthKey) || 0) + 1
                );

            }

        });

        let firstMonth;

        let lastMonth;

        if (activePeriod !== "all") {

            const startParts =
                activeStartDate.split("-").map(Number);

            const endParts =
                activeEndDate.split("-").map(Number);

            firstMonth = new Date(
                startParts[0],
                startParts[1] - 1,
                1
            );

            lastMonth = new Date(
                endParts[0],
                endParts[1] - 1,
                1
            );

        } else {

            const monthKeys =
                Array.from(counts.keys()).sort();

            firstMonth = new Date(
                today.getFullYear(),
                today.getMonth() - 5,
                1
            );

            lastMonth = new Date(
                today.getFullYear(),
                today.getMonth(),
                1
            );

            if (monthKeys.length > 0) {

                const firstParts =
                    monthKeys[0].split("-").map(Number);

                const lastParts =
                    monthKeys[monthKeys.length - 1]
                        .split("-")
                        .map(Number);

                const earliest = new Date(
                    firstParts[0],
                    firstParts[1] - 1,
                    1
                );

                const latest = new Date(
                    lastParts[0],
                    lastParts[1] - 1,
                    1
                );

                if (earliest < firstMonth) {

                    firstMonth = earliest;

                }

                if (latest > lastMonth) {

                    lastMonth = latest;

                }

            }

        }

        /*
           Display a maximum of 36 months
           to keep the chart readable.
        */

        const earliestAllowed = new Date(
            lastMonth.getFullYear(),
            lastMonth.getMonth() - 35,
            1
        );

        const limited =
            firstMonth < earliestAllowed;

        if (limited) {

            firstMonth = earliestAllowed;

        }

        const labels = [];

        const values = [];

        let cursor = new Date(firstMonth);

        while (cursor <= lastMonth) {

            const key =
                dateKey(cursor).substring(0, 7);

            labels.push(
                cursor.toLocaleDateString(
                    "en-US",
                    {
                        month: "short",
                        year: "2-digit"
                    }
                )
            );

            values.push(
                counts.get(key) || 0
            );

            cursor.setMonth(
                cursor.getMonth() + 1
            );

        }

        return {
            labels,
            values,
            limited
        };

    }
    function renderTrendChart(data) {

        const canvas =
            document.getElementById(
                "bookingTrendChart"
            );

        const monthly =
            getMonthlyTrendData(data);

        if (trendNote) {

            trendNote.textContent =
                data.length === 0

                    ? "No bookings recorded for this period."

                    : monthly.limited

                        ? "Showing the latest 36 months. " +
                          "The report table includes all selected records."

                        : "Based on the date each booking was submitted.";

        }

        if (!chartAvailable || !canvas) {

            if (trendNote) {

                trendNote.textContent =
                    "Chart library unavailable. " +
                    "Statistics and report records remain accessible.";

            }

            return;

        }

        if (trendChart) {

            trendChart.destroy();

        }

        trendChart = new Chart(canvas, {

            type: "line",

            data: {

                labels: monthly.labels,

                datasets: [{

                    label: "Bookings",

                    data: monthly.values,

                    borderColor: colors.purple,

                    backgroundColor: colors.purpleLight,

                    borderWidth: 2.5,

                    pointRadius: 3,

                    pointHoverRadius: 5,

                    pointBackgroundColor: colors.purple,

                    pointBorderColor: "#ffffff",

                    pointBorderWidth: 1,

                    tension: 0.35,

                    fill: true

                }]

            },

            options: {

                responsive: true,

                maintainAspectRatio: false,

                animation: {

                    duration: 350

                },

                interaction: {

                    mode: "index",

                    intersect: false

                },

                plugins: {

                    legend: {

                        display: false

                    },

                    tooltip: {

                        backgroundColor: "#43275f",

                        padding: 12,

                        cornerRadius: 8,

                        displayColors: false

                    }

                },

                scales: {

                    x: {

                        grid: {

                            display: false

                        },

                        ticks: {

                            color: colors.text,

                            autoSkip: true,

                            maxTicksLimit: 8,

                            maxRotation: 0,

                            font: {

                                size: 10

                            }

                        }

                    },

                    y: {

                        beginAtZero: true,

                        suggestedMax:
                            data.length === 0 ? 4 : undefined,

                        border: {

                            display: false

                        },

                        grid: {

                            color: colors.grid

                        },

                        ticks: {

                            color: colors.text,

                            precision: 0,

                            maxTicksLimit: 5,

                            font: {

                                size: 11

                            }

                        }

                    }

                }

            }

        });

    }
    function renderStatusChart(stats) {

        if (!chartAvailable) {

            return;

        }

        const canvas =
            document.getElementById(
                "bookingStatusChart"
            );

        if (!canvas) {

            return;

        }

        if (statusChart) {

            statusChart.destroy();

        }

        const statusTotal =
            statuses.reduce(
                (sum, status) =>
                    sum + stats[status],
                0
            );

        const isEmpty =
            statusTotal === 0;

        const chartValues = isEmpty

            ? [1]

            : statuses.map(
                status => stats[status]
            );

        const chartColors = isEmpty

            ? [colors.empty]

            : statuses.map(
                status => colors[status]
            );

        statusChart = new Chart(canvas, {

            type: "doughnut",

            data: {

                labels: isEmpty

                    ? ["No bookings"]

                    : statuses.map(capitalize),

                datasets: [{

                    data: chartValues,

                    backgroundColor: chartColors,

                    borderWidth: 0,

                    hoverOffset: isEmpty ? 0 : 4

                }]

            },

            options: {

                responsive: true,

                maintainAspectRatio: false,

                cutout: "75%",

                layout: {

                    padding: 5

                },

                animation: {

                    duration: 350

                },

                plugins: {

                    legend: {

                        display: false

                    },

                    tooltip: {

                        enabled: !isEmpty,

                        backgroundColor: "#43275f",

                        padding: 10,

                        cornerRadius: 8,

                        callbacks: {

                            label(context) {

                                const value =
                                    Number(context.raw);

                                const percentage =
                                    statusTotal > 0

                                        ? (
                                            value /
                                            statusTotal *
                                            100
                                        ).toFixed(1)

                                        : "0";

                                return (
                                    `${context.label}: ` +
                                    `${value} (${percentage}%)`
                                );

                            }

                        }

                    }

                }

            }

        });

    }
    function renderPackagesChart(data) {

        const packageCounts = new Map();

        data.forEach(booking => {

            const packageName =
                booking.package_name ||
                "Unavailable Package";

            const key =
                booking.package_id != null

                    ? String(booking.package_id)

                    : `name:${packageName}`;

            if (!packageCounts.has(key)) {

                packageCounts.set(key, {

                    name: packageName,

                    count: 0

                });

            }

            packageCounts.get(key).count++;

        });

        const popularPackages =
            Array.from(packageCounts.values())

                .sort(
                    (a, b) => b.count - a.count
                )

                .slice(0, 5);

        if (packagesChart) {

            packagesChart.destroy();

            packagesChart = null;

        }

        const hasData =
            popularPackages.length > 0;

        if (packageChartContainer) {

            packageChartContainer.hidden =
                !hasData || !chartAvailable;

        }

        if (packageEmpty) {

            packageEmpty.hidden =
                hasData && chartAvailable;

            const heading =
                packageEmpty.querySelector("h4");

            const message =
                packageEmpty.querySelector("p");

            if (heading) {

                heading.textContent =
                    hasData && !chartAvailable

                        ? "Package chart unavailable"

                        : "No package booking data yet";

            }

            if (message) {

                message.textContent =
                    hasData && !chartAvailable

                        ? "Check your internet connection to load Chart.js."

                        : "Package statistics will appear " +
                          "once bookings are available.";

            }

        }

        if (!hasData || !chartAvailable) {

            return;

        }

        const canvas =
            document.getElementById(
                "popularPackagesChart"
            );

        if (!canvas) {

            return;

        }

        const packageColors = [

            "#8957c5",

            "#a77ad6",

            "#b995db",

            "#ccb0e7",

            "#decaef"

        ];

        packagesChart = new Chart(canvas, {

            type: "bar",

            data: {

                labels: popularPackages.map(
                    item => item.name
                ),

                datasets: [{

                    label: "Bookings",

                    data: popularPackages.map(
                        item => item.count
                    ),

                    backgroundColor: packageColors,

                    borderRadius: 6,

                    borderSkipped: false,

                    maxBarThickness: 24

                }]

            },

            options: {

                indexAxis: "y",

                responsive: true,

                maintainAspectRatio: false,

                animation: {

                    duration: 350

                },

                plugins: {

                    legend: {

                        display: false

                    },

                    tooltip: {

                        backgroundColor: "#43275f",

                        padding: 10,

                        cornerRadius: 8

                    }

                },

                scales: {

                    x: {

                        beginAtZero: true,

                        border: {

                            display: false

                        },

                        grid: {

                            color: colors.grid

                        },

                        ticks: {

                            precision: 0,

                            color: colors.text,

                            maxTicksLimit: 6,

                            font: {

                                size: 11

                            }

                        }

                    },

                    y: {

                        grid: {

                            display: false

                        },

                        ticks: {

                            color: colors.text,

                            font: {

                                size: 11

                            },

                            callback(value) {

                                const label =
                                    this.getLabelForValue(value);

                                return label.length > 24

                                    ? label.substring(0, 24) + "..."

                                    : label;

                            }

                        }

                    }

                }

            }

        });

    }
    function createCell(value) {

        const cell =
            document.createElement("td");

        cell.textContent =
            value === null ||
            value === undefined ||
            value === ""

                ? "—"

                : String(value);

        return cell;

    }
    function renderReportTable(data) {

        if (!tableBody) {

            return;

        }

        tableBody.replaceChildren();

        const fragment =
            document.createDocumentFragment();

        data.forEach(booking => {

            const row =
                document.createElement("tr");

            row.appendChild(
                createCell(
                    booking.booking_code ||
                    `Booking #${booking.id}`
                )
            );

            row.appendChild(
                createCell(booking.client_name)
            );

            row.appendChild(
                createCell(booking.package_name)
            );

            row.appendChild(
                createCell(
                    formatDate(booking.created_at)
                )
            );

            row.appendChild(
                createCell(
                    formatDate(booking.event_date)
                )
            );

            /* STATUS BADGE */

            const statusCell =
                document.createElement("td");

            const statusBadge =
                document.createElement("span");

            const status =
                normalizeStatus(booking.status);

            statusBadge.className =
                "reports-status";

            if (statuses.includes(status)) {

                statusBadge.classList.add(status);

            }

            statusBadge.textContent =
                capitalize(status);

            statusCell.appendChild(statusBadge);

            row.appendChild(statusCell);

            fragment.appendChild(row);

        });

        tableBody.appendChild(fragment);

        if (tableEmpty) {

            tableEmpty.hidden =
                data.length > 0;

        }

    }

    function escapeCSV(value) {

        let text = String(value ?? "");

        /*
           Prevent spreadsheet formula injection.
        */

        if (
            /^[\s]*[=+\-@]/.test(text) ||
            /^[\t\r\n]/.test(text)
        ) {

            text = "'" + text;

        }

        return (
            '"' +
            text.replace(/"/g, '""') +
            '"'
        );

    }
    function exportCSV() {

        clearMessage();

        if (filteredBookings.length === 0) {

            showMessage(
                "There are no booking records to export."
            );

            return;

        }

        const headers = [

            "Booking ID",

            "Client Name",

            "Photography Package",

            "Booking Date",

            "Event Date",

            "Event Time",

            "Status"

        ];

        const rows = [

            headers.map(escapeCSV).join(",")

        ];

        filteredBookings.forEach(booking => {

            const row = [

                booking.booking_code ||
                    `Booking #${booking.id}`,

                booking.client_name,

                booking.package_name,

                getBookingDate(booking),

                booking.event_date,

                booking.event_time,

                capitalize(
                    normalizeStatus(booking.status)
                )

            ];

            rows.push(
                row.map(escapeCSV).join(",")
            );

        });

        const csvContent =
            "\uFEFF" + rows.join("\r\n");

        const blob = new Blob(
            [csvContent],
            {
                type: "text/csv;charset=utf-8;"
            }
        );

        const url =
            URL.createObjectURL(blob);

        const downloadLink =
            document.createElement("a");

        const today =
            dateKey(getToday());

        const periodSuffix =
            activePeriod === "all"

                ? "all-time"

                : `${activeStartDate}_to_${activeEndDate}`;

        downloadLink.href = url;

        downloadLink.download =
            `PBMS_Report_${periodSuffix}_${today}.csv`;

        document.body.appendChild(downloadLink);

        downloadLink.click();

        downloadLink.remove();

        setTimeout(() => {

            URL.revokeObjectURL(url);

        }, 1000);

        showMessage(
            "CSV report download requested.",
            true
        );

    }

    exportBtn?.addEventListener(
        "click",
        exportCSV
    );
    function updateReports() {

        const stats =
            calculateStatistics(filteredBookings);

        updateStatistics(stats);

        renderReportTable(filteredBookings);

        renderTrendChart(filteredBookings);

        renderStatusChart(stats);

        renderPackagesChart(filteredBookings);

    }

    if (customDates) {

        customDates.hidden = true;

    }

    if (dataError) {

        showMessage(
            "Unable to load report data. " +
            "Please refresh the page."
        );

        if (exportBtn) {

            exportBtn.disabled = true;

        }

        if (applyBtn) {

            applyBtn.disabled = true;

        }

        return;

    }

    updateReports();

});