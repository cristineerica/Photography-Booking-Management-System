<?php

session_start();

if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "admin"
) {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . "/../config/db.php";

date_default_timezone_set("Asia/Manila");

function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

$adminName = $_SESSION["first_name"] ?? "Admin";

$sql = "
    SELECT
        b.id,
        b.booking_code,
        b.event_date,
        b.event_time,
        b.status,
        b.created_at,
        b.package_id,

        CONCAT_WS(
            ' ',
            u.first_name,
            u.last_name
        ) AS client_name,

        p.package_name

    FROM bookings b

    LEFT JOIN users u
        ON b.client_id = u.id

    LEFT JOIN packages p
        ON b.package_id = p.id

    ORDER BY b.created_at DESC, b.id DESC
";

$result = $conn->query($sql);

if (!$result) {

    error_log(
        "Reports query failed: " . $conn->error
    );

    http_response_code(500);

    exit("Unable to load reports.");

}

$bookings = $result->fetch_all(MYSQLI_ASSOC);


  //REGISTERED CLIENTS


$clientResult = $conn->query("
    SELECT COUNT(*) AS total
    FROM users
    WHERE role = 'client'
");

if (!$clientResult) {

    error_log(
        "Client count failed: " . $conn->error
    );

    http_response_code(500);

    exit("Unable to load client statistics.");

}

$totalClients = (int)(
    $clientResult->fetch_assoc()["total"] ?? 0
);


   //BOOKING STATISTICS


$totalBookings = count($bookings);

$pending = 0;
$confirmed = 0;
$completed = 0;
$declined = 0;
$cancelled = 0;

foreach ($bookings as $booking) {

    switch ($booking["status"]) {

        case "pending":
            $pending++;
            break;

        case "confirmed":
            $confirmed++;
            break;

        case "completed":
            $completed++;
            break;

        case "declined":
            $declined++;
            break;

        case "cancelled":
            $cancelled++;
            break;

    }

}

$completionRate = $totalBookings > 0
    ? round(
        ($completed / $totalBookings) * 100,
        1
    )
    : 0;

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>PBMS | Reports and Analytics</title>

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/lucide-static@latest/font/lucide.css"
    >

    <link
        rel="stylesheet"
        href="../assets/css/admin.css"
    >

    <link
        rel="stylesheet"
        href="../assets/css/admin-layout.css"
    >

    <link
        rel="stylesheet"
        href="../assets/css/admin-banners.css"
    >

    <link
        rel="stylesheet"
        href="../assets/css/reports.css?v=1"
    >

</head>

<body>

<div class="dashboard-layout">

    <!-- SHARED ADMIN SIDEBAR -->
    <?php require __DIR__ . "/includes/sidebar.php"; ?>

    <!-- MAIN CONTENT -->

    <main class="main-content">

        <header class="topbar">

            <div class="page-heading">

                <h1>Reports and Analytics</h1>

                <p>
                    Monitor booking performance
                    and business insights
                </p>

            </div>

            <div class="admin-profile">

                <div class="avatar">

                    <?= e(strtoupper(
                        substr($adminName, 0, 1)
                    )) ?>

                </div>

                <div class="profile-info">

                    <strong>
                        <?= e($adminName) ?>
                    </strong>

                    <small>Administrator</small>

                </div>

            </div>

        </header>

        <div class="dashboard-body reports-page">

            <!-- HERO BANNER -->

            <section class="reports-hero">

                <div>

                    <span class="hero-label">
                        PBMS ADMINISTRATOR
                    </span>

                    <h2>Business Reports and Insights</h2>

                    <p>
                        Track booking performance and
                        understand your photography business.
                    </p>

                </div>

                <div class="hero-icon">

                    <i class="icon icon-chart-no-axes-column"></i>

                </div>

            </section>

            <!-- REPORT STATISTICS -->

            <section class="reports-stats">

                <div class="reports-stat purple-card">

                    <div class="reports-stat-icon">

                        <i class="icon icon-calendar-check"></i>

                    </div>

                    <span>Total Bookings</span>

                    <strong id="reportTotalBookings">

                        <?= $totalBookings ?>

                    </strong>

                    <small>
                        Total photography reservations
                    </small>

                </div>

                <div class="reports-stat green-card">

                    <div class="reports-stat-icon">

                        <i class="icon icon-circle-check"></i>

                    </div>

                    <span>Completed Sessions</span>

                    <strong id="reportCompleted">

                        <?= $completed ?>

                    </strong>

                    <small>
                        Successfully completed bookings
                    </small>

                </div>

                <div class="reports-stat blue-card">

                    <div class="reports-stat-icon">

                        <i class="icon icon-users"></i>

                    </div>

                    <span>Registered Clients</span>

                    <strong id="reportTotalClients">

                        <?= $totalClients ?>

                    </strong>

                    <small>
                        All-time registered clients
                    </small>

                </div>

                <div class="reports-stat orange-card">

                    <div class="reports-stat-icon">

                        <i class="icon icon-trending-up"></i>

                    </div>

                    <span>Completion Rate</span>

                    <strong id="reportCompletionRate">

                        <?= $completionRate ?>%

                    </strong>

                    <small>
                        Percentage of completed bookings
                    </small>

                </div>

            </section>

            <!-- REPORT FILTER PANEL -->

            <section class="reports-panel reports-filter-panel">

                <div class="reports-panel-header">

                    <div>

                        <h3>Report Overview</h3>

                        <p>
                            Customize and export your booking reports.
                        </p>

                    </div>

                    <button
                        type="button"
                        class="reports-export-btn"
                        id="reportsExport"
                    >

                        <i class="icon icon-download"></i>

                        Export CSV

                    </button>

                </div>

                <div class="reports-filter-toolbar">

                    <div class="reports-filter-group">

                        <label for="reportsPeriod">
                            Report Period
                        </label>

                        <select id="reportsPeriod">

                            <option value="all">
                                All Time
                            </option>

                            <option value="month">
                                This Month
                            </option>

                            <option value="last-month">
                                Last Month
                            </option>

                            <option value="year">
                                This Year
                            </option>

                            <option value="custom">
                                Custom Range
                            </option>

                        </select>

                    </div>

                    <div
                        class="reports-custom-dates"
                        id="reportsCustomDates"
                        hidden
                    >

                        <div class="reports-filter-group">

                            <label for="reportsStartDate">
                                Start Date
                            </label>

                            <input
                                type="date"
                                id="reportsStartDate"
                            >

                        </div>

                        <div class="reports-filter-group">

                            <label for="reportsEndDate">
                                End Date
                            </label>

                            <input
                                type="date"
                                id="reportsEndDate"
                            >

                        </div>

                    </div>

                    <button
                        type="button"
                        class="reports-apply-btn"
                        id="reportsApply"
                    >

                        <i class="icon icon-filter"></i>

                        Apply Filter

                    </button>

                    <button
                        type="button"
                        class="reports-reset-btn"
                        id="reportsReset"
                    >

                        <i class="icon icon-rotate-ccw"></i>

                        Reset

                    </button>

                </div>

                <div
                    class="reports-filter-message"
                    id="reportsFilterMessage"
                    role="status"
                    hidden
                ></div>

                <div class="reports-period-label">

                    <i class="icon icon-calendar-range"></i>

                    <span id="reportsPeriodLabel">

                        Showing all booking records

                    </span>

                </div>

            </section>

            <!-- CHARTS SECTION -->

            <section class="reports-charts-grid">

                <!-- MONTHLY BOOKING TRENDS -->

                <div class="reports-panel">

                    <div class="reports-panel-header">

                        <div>

                            <h3>Monthly Booking Trends</h3>

                            <p>
                                Number of reservations
                                received each month
                            </p>

                        </div>

                        <div class="reports-panel-icon">

                            <i class="icon icon-chart-line"></i>

                        </div>

                    </div>

                    <div class="reports-chart-container">

                        <canvas
                            id="bookingTrendChart"
                            role="img"
                            aria-label="Monthly booking trends chart"
                        ></canvas>

                    </div>

                    <p
                        class="reports-chart-note"
                        id="bookingTrendNote"
                    ></p>

                </div>

                <!-- BOOKING STATUS BREAKDOWN -->

                <div class="reports-panel">

                    <div class="reports-panel-header">

                        <div>

                            <h3>Booking Status Breakdown</h3>

                            <p>
                                Distribution of current booking statuses
                            </p>

                        </div>

                        <div class="reports-panel-icon">

                            <i class="icon icon-chart-pie"></i>

                        </div>

                    </div>

                    <div class="reports-donut-container">

                        <canvas
                            id="bookingStatusChart"
                            role="img"
                            aria-label="Booking status breakdown chart"
                        ></canvas>

                        <div class="reports-donut-center">

                            <strong id="donutTotal">

                                <?= $totalBookings ?>

                            </strong>

                            <span>Bookings</span>

                        </div>

                    </div>

                    <!-- STATUS LEGEND -->

                    <div class="reports-status-legend">

                        <div class="reports-legend-item">

                            <span class="reports-dot pending"></span>

                            <span>Pending</span>

                            <strong id="legendPending">

                                <?= $pending ?>

                            </strong>

                        </div>

                        <div class="reports-legend-item">

                            <span class="reports-dot confirmed"></span>

                            <span>Confirmed</span>

                            <strong id="legendConfirmed">

                                <?= $confirmed ?>

                            </strong>

                        </div>

                        <div class="reports-legend-item">

                            <span class="reports-dot completed"></span>

                            <span>Completed</span>

                            <strong id="legendCompleted">

                                <?= $completed ?>

                            </strong>

                        </div>

                        <div class="reports-legend-item">

                            <span class="reports-dot declined"></span>

                            <span>Declined</span>

                            <strong id="legendDeclined">

                                <?= $declined ?>

                            </strong>

                        </div>

                        <div class="reports-legend-item">

                            <span class="reports-dot cancelled"></span>

                            <span>Cancelled</span>

                            <strong id="legendCancelled">

                                <?= $cancelled ?>

                            </strong>

                        </div>

                    </div>

                </div>

            </section>

            <!-- POPULAR PACKAGES -->

            <section class="reports-panel">

                <div class="reports-panel-header">

                    <div>

                        <h3>Popular Photography Packages</h3>

                        <p>
                            Most requested photography packages
                        </p>

                    </div>

                    <div class="reports-panel-icon">

                        <i class="icon icon-package"></i>

                    </div>

                </div>

                <div
                    class="reports-package-chart"
                    id="reportsPackageChartContainer"
                    hidden
                >

                    <canvas
                        id="popularPackagesChart"
                        role="img"
                        aria-label="Popular photography packages chart"
                    ></canvas>

                </div>

                <div
                    class="reports-empty"
                    id="reportsPackageEmpty"
                >

                    <i class="icon icon-package-open"></i>

                    <h4>No package booking data yet</h4>

                    <p>
                        Package statistics will appear
                        once bookings are available.
                    </p>

                </div>

            </section>

            <!-- BOOKING REPORT TABLE -->

            <section class="reports-panel">

                <div class="reports-panel-header">

                    <div>

                        <h3>Booking Report Summary</h3>

                        <p>
                            Detailed records of photography bookings
                        </p>

                    </div>

                    <span
                        class="reports-record-count"
                        id="reportsRecordCount"
                    >

                        <?= $totalBookings ?> Records

                    </span>

                </div>

                <div class="reports-table-wrapper">

                    <table class="reports-table">

                        <thead>

                            <tr>

                                <th>Booking ID</th>

                                <th>Client Name</th>

                                <th>Package</th>

                                <th>Booking Date</th>

                                <th>Event Date</th>

                                <th>Status</th>

                            </tr>

                        </thead>

                        <tbody id="reportsTableBody">

                            <?php foreach ($bookings as $booking): ?>

                                <tr>

                                    <td>

                                        <?= e(
                                            $booking["booking_code"]
                                        ) ?>

                                    </td>

                                    <td>

                                        <?= e(
                                            $booking["client_name"]
                                        ) ?>

                                    </td>

                                    <td>

                                        <?= e(
                                            $booking["package_name"]
                                        ) ?>

                                    </td>

                                    <td>

                                        <?= e(date(
                                            "M d, Y",
                                            strtotime(
                                                $booking["created_at"]
                                            )
                                        )) ?>

                                    </td>

                                    <td>

                                        <?= e(date(
                                            "M d, Y",
                                            strtotime(
                                                $booking["event_date"]
                                            )
                                        )) ?>

                                    </td>

                                    <td>

                                        <span class="reports-status <?= e(
                                            $booking["status"]
                                        ) ?>">

                                            <?= e(ucfirst(
                                                $booking["status"]
                                            )) ?>

                                        </span>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

                <!-- EMPTY REPORT -->

                <div
                    class="reports-empty"
                    id="reportsTableEmpty"
                    <?= !empty($bookings) ? "hidden" : "" ?>
                >

                    <i class="icon icon-file-chart-column"></i>

                    <h4>No booking records found</h4>

                    <p>
                        Booking reports will appear here
                        when reservations are available.
                    </p>

                </div>

            </section>

        </div>

    </main>

</div>

<!-- REPORT DATA FOR JAVASCRIPT -->

<script
    type="application/json"
    id="reportsBookingData"
>
<?= json_encode(
    $bookings,
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_INVALID_UTF8_SUBSTITUTE
) ?>
</script>

<!-- CHART.JS LIBRARY -->

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js"></script>

<!-- REPORTS JAVASCRIPT -->

<script src="../assets/js/reports.js?v=1"></script>

</body>

</html>