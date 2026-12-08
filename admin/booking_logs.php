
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

/* ESCAPE HTML */
function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

$adminName = $_SESSION["first_name"] ?? "Admin";

/*  FETCH BOOKING ACTIVITY */

try {

    $sql = "
        SELECT
            h.id,
            h.booking_id,
            h.old_status,
            h.new_status,
            h.remarks,
            h.changed_at,

            b.booking_code,
            b.event_date,
            b.location,

            c.first_name AS client_first_name,
            c.last_name AS client_last_name,

            a.first_name AS admin_first_name,
            a.last_name AS admin_last_name

        FROM booking_status_history h

        LEFT JOIN bookings b
            ON h.booking_id = b.id

        LEFT JOIN users c
            ON b.client_id = c.id

        LEFT JOIN users a
            ON h.changed_by = a.id

        ORDER BY h.changed_at DESC, h.id DESC
    ";

    $result = $conn->query($sql);

    $logs = $result->fetch_all(MYSQLI_ASSOC);

} catch (Throwable $exception) {

    error_log(
        "Booking logs error: " .
        $exception->getMessage()
    );

    http_response_code(500);
    exit("Unable to load booking logs.");
}

/* ACTIVITY STATISTICS*/

$totalLogs = count($logs);

$confirmedLogs = 0;
$declinedLogs = 0;
$otherLogs = 0;

foreach ($logs as $log) {

    switch ($log["new_status"]) {

        case "confirmed":
            $confirmedLogs++;
            break;

        case "declined":
            $declinedLogs++;
            break;

        default:
            $otherLogs++;
            break;
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>PBMS | Booking Logs</title>

    <!-- ICONS -->
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/lucide-static@latest/font/lucide.css"
    >

    <!-- STYLES -->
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
        href="../assets/css/booking_logs.css"
    >

</head>

<body>

<div class="dashboard-layout">

    <!-- SHARED ADMIN SIDEBAR -->
    <?php require __DIR__ . "/includes/sidebar.php"; ?>

    <!-- MAIN CONTENT-->

    <main class="main-content">

        <!-- TOP BAR -->
        <header class="topbar">

            <div class="page-heading">

                <h1>Booking Logs</h1>

                <p>
                    Monitor booking activity and status changes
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

                    <small>
                        Administrator
                    </small>

                </div>

            </div>

        </header>

        <div class="dashboard-body booking-logs-page">

           
                 //HERO BANNER
           

            <section class="logs-hero">

                <div>

                    <span class="hero-label">
                        PBMS ADMINISTRATOR
                    </span>

                    <h2>
                        Booking Activity Logs
                    </h2>

                    <p>
                        Monitor booking decisions and
                        track activity history.
                    </p>

                </div>

                <div class="hero-icon">

                    <i class="icon icon-history"></i>

                </div>

            </section>

            
                 //STATISTICS
            

            <section class="logs-stats">

                <!-- TOTAL ACTIVITY -->
                <div class="logs-stat">

                    <div class="logs-stat-icon purple">

                        <i class="icon icon-history"></i>

                    </div>

                    <span>Total Activity</span>

                    <strong>
                        <?= $totalLogs ?>
                    </strong>

                    <small>
                        Recorded status changes
                    </small>

                </div>

                <!-- CONFIRMED -->
                <div class="logs-stat">

                    <div class="logs-stat-icon green">

                        <i class="icon icon-circle-check"></i>

                    </div>

                    <span>Confirmed</span>

                    <strong>
                        <?= $confirmedLogs ?>
                    </strong>

                    <small>
                        Booking confirmations
                    </small>

                </div>

                <!-- DECLINED -->
                <div class="logs-stat">

                    <div class="logs-stat-icon red">

                        <i class="icon icon-circle-x"></i>

                    </div>

                    <span>Declined</span>

                    <strong>
                        <?= $declinedLogs ?>
                    </strong>

                    <small>
                        Booking declines
                    </small>

                </div>

                <!-- OTHER ACTIVITY -->
                <div class="logs-stat">

                    <div class="logs-stat-icon orange">

                        <i class="icon icon-list-checks"></i>

                    </div>

                    <span>Other Changes</span>

                    <strong>
                        <?= $otherLogs ?>
                    </strong>

                    <small>
                        Other status updates
                    </small>

                </div>

            </section>

            =
                 //ACTIVITY HISTORY PANEL
            

            <section class="logs-panel">

                <div class="logs-panel-header">

                    <div>

                        <h3>
                            Activity History
                        </h3>

                        <p>
                            Review all recorded booking
                            status changes.
                        </p>

                    </div>

                    <span class="logs-count">

                        <?= $totalLogs ?> record(s)

                    </span>

                </div>

                <!-- SEARCH AND FILTER -->
                <div class="logs-toolbar">

                    <div class="logs-search">

                        <i class="icon icon-search"></i>

                        <input
                            type="search"
                            id="logsSearch"
                            placeholder="Search booking, client, admin..."
                            aria-label="Search booking logs"
                        >

                    </div>

                    <select
                        id="logsStatusFilter"
                        aria-label="Filter booking activity"
                    >

                        <option value="all">
                            All Activities
                        </option>

                        <option value="confirmed">
                            Confirmed
                        </option>

                        <option value="declined">
                            Declined
                        </option>

                        <option value="other">
                            Other Changes
                        </option>

                    </select>

                </div>

                
                     //LOGS TABLE
                

                <div class="logs-table-scroll">

                    <table class="logs-table">

                        <thead>

                            <tr>

                                <th>Booking</th>

                                <th>Client</th>

                                <th>Activity</th>

                                <th>Changed By</th>

                                <th>Date & Time</th>

                                <th>Actions</th>

                            </tr>

                        </thead>

                        <tbody id="logsTableBody">

                        <?php foreach ($logs as $log): ?>

                            <?php

                            /* CLIENT NAME */
                            $clientName = trim(
                                ($log["client_first_name"] ?? "") .
                                " " .
                                ($log["client_last_name"] ?? "")
                            );

                            if ($clientName === "") {
                                $clientName = "Unknown Client";
                            }

                            /* ADMIN NAME */
                            $adminFullName = trim(
                                ($log["admin_first_name"] ?? "") .
                                " " .
                                ($log["admin_last_name"] ?? "")
                            );

                            if ($adminFullName === "") {
                                $adminFullName = "Unknown User";
                            }

                            /* BOOKING CODE */
                            $bookingCode =
                                $log["booking_code"]
                                ?: "#" . $log["booking_id"];

                            /* STATUS */
                            $status = strtolower(
                                $log["new_status"]
                            );

                            $filterStatus = in_array(
                                $status,
                                ["confirmed", "declined"],
                                true
                            ) ? $status : "other";

                            /* ACTIVITY DATE */
                            $date = date(
                                "M d, Y",
                                strtotime($log["changed_at"])
                            );

                            $time = date(
                                "h:i A",
                                strtotime($log["changed_at"])
                            );

                            /* DETAILS DATA */
                            $details = [

                                "id" => $log["id"],

                                "booking" => $bookingCode,

                                "client" => $clientName,

                                "admin" => $adminFullName,

                                "oldStatus" =>
                                    $log["old_status"] ?? "N/A",

                                "newStatus" =>
                                    $log["new_status"],

                                "remarks" =>
                                    $log["remarks"]
                                    ?: "No remarks provided.",

                                "date" => $date,

                                "time" => $time,

                                "eventDate" =>
                                    $log["event_date"] ?? "N/A",

                                "location" =>
                                    $log["location"] ?? "N/A"

                            ];

                            ?>

                            <tr
                                data-status="<?= e($filterStatus) ?>"
                            >

                                <!-- BOOKING -->
                                <td>

                                    <strong>
                                        <?= e($bookingCode) ?>
                                    </strong>

                                    <small>
                                        ID: <?= (int)$log["booking_id"] ?>
                                    </small>

                                </td>

                                <!-- CLIENT -->
                                <td>

                                    <?= e($clientName) ?>

                                </td>

                                <!-- STATUS -->
                                <td>

                                    <span
                                        class="logs-status status-<?= e($filterStatus) ?>"
                                    >

                                        <?= e(ucfirst(
                                            $log["new_status"]
                                        )) ?>

                                    </span>

                                </td>

                                <!-- ADMIN -->
                                <td>

                                    <?= e($adminFullName) ?>

                                </td>

                                <!-- DATE -->
                                <td>

                                    <strong>
                                        <?= e($date) ?>
                                    </strong>

                                    <small>
                                        <?= e($time) ?>
                                    </small>

                                </td>

                                <!-- ACTION -->
                                <td>

                                    <button
                                        type="button"
                                        class="logs-view-btn"
                                        data-details="<?= e(json_encode(
                                            $details,
                                            JSON_HEX_TAG |
                                            JSON_HEX_AMP |
                                            JSON_HEX_APOS |
                                            JSON_HEX_QUOT
                                        )) ?>"
                                    >

                                        <i class="icon icon-eye"></i>

                                        View

                                    </button>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                    <!-- EMPTY DATABASE -->
                    <?php if (empty($logs)): ?>

                        <div class="logs-empty">

                            <i class="icon icon-clipboard-list"></i>

                            <h4>
                                No booking activity yet
                            </h4>

                            <p>
                                Booking activity will appear
                                here when status changes
                                are recorded.
                            </p>

                        </div>

                    <?php endif; ?>

                    <!-- NO SEARCH RESULTS -->
                    <div
                        id="noLogsResults"
                        class="logs-empty"
                        hidden
                    >

                        <i class="icon icon-search-x"></i>

                        <h4>
                            No matching activity
                        </h4>

                        <p>
                            Try another search or filter.
                        </p>

                    </div>

                </div>

            </section>

        </div>

    </main>

</div>


     //VIEW DETAILS MODAL


<div
    class="logs-modal"
    id="logsModal"
    hidden
>

    <div
        class="logs-modal-overlay"
        id="logsModalOverlay"
    ></div>

    <div
        class="logs-modal-box"
        role="dialog"
        aria-modal="true"
        aria-labelledby="logsModalTitle"
    >

        <!-- MODAL HEADER -->
        <div class="logs-modal-header">

            <div>

                <span>
                    BOOKING ACTIVITY
                </span>

                <h3 id="logsModalTitle">
                    Activity Details
                </h3>

            </div>

            <button
                type="button"
                id="closeLogsModal"
                class="logs-modal-close"
                aria-label="Close details"
            >

                <i class="icon icon-x"></i>

            </button>

        </div>

        <!-- MODAL CONTENT -->
        <div class="logs-modal-content">

            <div class="logs-detail">

                <span>Log ID</span>

                <strong id="detailLogId"></strong>

            </div>

            <div class="logs-detail">

                <span>Booking</span>

                <strong id="detailBooking"></strong>

            </div>

            <div class="logs-detail">

                <span>Client</span>

                <strong id="detailClient"></strong>

            </div>

            <div class="logs-detail">

                <span>Changed By</span>

                <strong id="detailAdmin"></strong>

            </div>

            <div class="logs-detail">

                <span>Previous Status</span>

                <strong id="detailOldStatus"></strong>

            </div>

            <div class="logs-detail">

                <span>New Status</span>

                <strong id="detailNewStatus"></strong>

            </div>

            <div class="logs-detail">

                <span>Event Date</span>

                <strong id="detailEventDate"></strong>

            </div>

            <div class="logs-detail">

                <span>Location</span>

                <strong id="detailLocation"></strong>

            </div>

            <div class="logs-detail">

                <span>Activity Date</span>

                <strong id="detailDate"></strong>

            </div>

            <div class="logs-detail">

                <span>Activity Time</span>

                <strong id="detailTime"></strong>

            </div>

            <div class="logs-detail">

                <span>Remarks</span>

                <strong id="detailRemarks"></strong>

            </div>

        </div>

        <!-- MODAL FOOTER -->
        <div class="logs-modal-footer">

            <button
                type="button"
                id="logsModalDone"
            >
                Close
            </button>

        </div>

    </div>

</div>

<!-- JAVASCRIPT -->
<script src="../assets/js/booking_logs.js"></script>

</body>
</html>
