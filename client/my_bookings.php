<?php
session_start();

require_once __DIR__ . "/../config/db.php";

date_default_timezone_set("Asia/Manila");
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// PROTECT CLIENT PAGE
if (!isset($_SESSION["user_id"])) {

    header("Location: ../login.php");
    exit;
}

if (($_SESSION["role"] ?? "") !== "client") {

    if (($_SESSION["role"] ?? "") === "admin") {

        header("Location: ../admin/dashboard.php");

    } else {

        header("Location: ../login.php");

    }

    exit;
}

$clientId = (int) $_SESSION["user_id"];

// SAFELY DISPLAY TEXT
function e($value) {

    return htmlspecialchars(
        (string) ($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );

}

// VERIFY CLIENT ACCOUNT
$userStmt = $conn->prepare(
    "SELECT first_name, last_name, account_status
     FROM users
     WHERE id = ? AND role = 'client'
     LIMIT 1"
);

$userStmt->bind_param("i", $clientId);
$userStmt->execute();

$user = $userStmt->get_result()->fetch_assoc();

$userStmt->close();

if (!$user || $user["account_status"] !== "active") {

    $_SESSION = [];
    session_destroy();

    header("Location: ../login.php");
    exit;
}

// CLIENT INFORMATION
$clientName = $user["first_name"];

$fullName = trim(
    $user["first_name"] . " " .
    $user["last_name"]
);

$initial = mb_strtoupper(
    mb_substr($clientName, 0, 1)
);

// CSRF PROTECTION
if (empty($_SESSION["cancel_booking_csrf"])) {

    $_SESSION["cancel_booking_csrf"] =
        bin2hex(random_bytes(32));

}

$csrfToken = $_SESSION["cancel_booking_csrf"];

// FLASH MESSAGES
$success = $_SESSION["my_bookings_success"] ?? "";

$error = $_SESSION["my_bookings_error"] ?? "";

unset(
    $_SESSION["my_bookings_success"],
    $_SESSION["my_bookings_error"]
);

// ALLOWED BOOKING STATUSES
$allowedStatuses = [

    "pending",
    "confirmed",
    "declined",
    "cancelled",
    "completed"

];

/* =========================================
   CANCEL BOOKING REQUEST
========================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $action = $_POST["action"] ?? "";

    $bookingId = filter_var(
        $_POST["booking_id"] ?? null,
        FILTER_VALIDATE_INT
    );

    $submittedToken = $_POST["csrf_token"] ?? "";

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {

        $_SESSION["my_bookings_error"] =
            "Invalid request. Please try again.";

    } elseif (
        $action !== "cancel_booking" ||
        !$bookingId ||
        $bookingId < 1
    ) {

        $_SESSION["my_bookings_error"] =
            "Invalid booking request.";

    } else {

        $transaction = false;
        try {
            $conn->begin_transaction();
            $transaction = true;
            $currentDateTime = date("Y-m-d H:i:s");
            $cancelStmt = $conn->prepare(
                "UPDATE bookings SET status = 'cancelled'
                 WHERE id = ? AND client_id = ?
                 AND status = 'pending'
                 AND TIMESTAMP(event_date, event_time) > ?"
            );
            $cancelStmt->bind_param("iis", $bookingId, $clientId, $currentDateTime);
            $cancelStmt->execute();
            $cancelled = $cancelStmt->affected_rows === 1;
            $cancelStmt->close();
            if ($cancelled) {
                $title = "Booking Cancelled";
                $notification = $conn->prepare(
                    "INSERT INTO notifications (user_id, booking_id, title, message, is_read)
                     SELECT client_id, id, ?, CONCAT('Your booking ',
                     COALESCE(NULLIF(booking_code, ''), CONCAT('#', id)),
                     ' for ', DATE_FORMAT(event_date, '%b %d, %Y'),
                     ' has been cancelled successfully.'), 0
                     FROM bookings WHERE id = ? AND client_id = ?"
                );
                $notification->bind_param("sii", $title, $bookingId, $clientId);
                $notification->execute();
                if ($notification->affected_rows !== 1) {
                    throw new RuntimeException("Notification was not created.");
                }
                $notification->close();
                $conn->commit();
                $transaction = false;
                $_SESSION["my_bookings_success"] =
                    "Your booking has been cancelled successfully. Your reserved date has been released.";
                $_SESSION["cancel_booking_csrf"] = bin2hex(random_bytes(32));
            } else {
                $conn->rollback();
                $transaction = false;
                $_SESSION["my_bookings_error"] =
                    "Only your own pending future bookings can be cancelled.";
            }
        } catch (Throwable $exception) {
            if ($transaction) {
                $conn->rollback();
            }
            error_log("Booking Cancellation Error: " . $exception->getMessage());
            $_SESSION["my_bookings_error"] = "Unable to cancel the booking. Please try again later.";
        }

    }

    // PREVENT DUPLICATE FORM SUBMISSION
    header("Location: my_bookings.php");
    exit;

}

/* =========================================
   RETRIEVE CLIENT BOOKINGS
========================================= */

$bookings = [];

$bookingError = "";

$stats = [

    "total" => 0,
    "pending" => 0,
    "confirmed" => 0,
    "completed" => 0

];

try {

    $bookingStmt = $conn->prepare(
        "SELECT
            b.id,
            b.booking_code,
            b.package_id,
            b.event_date,
            b.event_time,
            b.location,
            b.additional_notes,
            b.status,
            b.created_at,
            b.updated_at,
            p.package_name,
            p.price
         FROM bookings b
         LEFT JOIN packages p
            ON b.package_id = p.id
         WHERE b.client_id = ?
         ORDER BY b.created_at DESC, b.id DESC"
    );

    $bookingStmt->bind_param("i", $clientId);

    $bookingStmt->execute();

    $result = $bookingStmt->get_result();

    while ($row = $result->fetch_assoc()) {

        $bookings[] = $row;

        $stats["total"]++;

        $status = $row["status"];

        if (
            in_array(
                $status,
                ["pending", "confirmed", "completed"],
                true
            )
        ) {

            $stats[$status]++;

        }

    }

    $bookingStmt->close();

} catch (mysqli_sql_exception $exception) {

    error_log(
        "Client Bookings Error: " .
        $exception->getMessage()
    );

    $bookingError =
        "Unable to load your bookings. "
        . "Please try again later.";

}

/* =========================================
   FORMAT BOOKING INFORMATION
========================================= */

function formatBookingDate($date) {

    if (empty($date)) {

        return "Not available";

    }

    $timestamp = strtotime($date);

    return $timestamp !== false
        ? date("M d, Y", $timestamp)
        : "Not available";

}

function formatBookingTime($time) {

    if (empty($time)) {

        return "Not available";

    }

    $timestamp = strtotime($time);

    return $timestamp !== false
        ? date("g:i A", $timestamp)
        : "Not available";

}

function bookingCanBeCancelled($booking) {

    if ($booking["status"] !== "pending") {

        return false;

    }

    $eventTimestamp = strtotime(
        $booking["event_date"] . " " .
        $booking["event_time"]
    );

    return $eventTimestamp !== false &&
           $eventTimestamp > time();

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

    <title>My Bookings | PBMS Client</title>

    <!-- DM SANS FONT -->
    <link
        rel="preconnect"
        href="https://fonts.googleapis.com"
    >

    <link
        rel="preconnect"
        href="https://fonts.gstatic.com"
        crossorigin
    >

    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap"
        rel="stylesheet"
    >

    <!-- LUCIDE ICONS -->
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/lucide-static@latest/font/lucide.css"
    >

    <!-- SHARED CLIENT DESIGN -->
    <link
        rel="stylesheet"
        href="../assets/css/client-dashboard.css?v=2"
    >

    <!-- MY BOOKINGS DESIGN -->
    <link
        rel="stylesheet"
        href="../assets/css/client-bookings.css?v=1"
    >

</head>

<body class="cd-body">

<div class="cd-layout">

    <!-- SHARED SIDEBAR -->
    <?php require __DIR__ . "/includes/sidebar.php"; ?>

    <!-- MAIN CONTENT -->
    <main class="cd-main cd-inner-page cmb-main">

        <!-- MOBILE HEADER -->
        <div class="cd-mobile-header">

            <button
                type="button"
                id="sidebarToggle"
                class="cd-menu-toggle"
                aria-label="Toggle sidebar"
                aria-controls="clientSidebar"
                aria-expanded="false"
            >

                <i class="icon icon-menu"></i>

            </button>

            <strong>My Bookings</strong>

            <a
                href="notifications.php"
                class="cd-mobile-notification"
                aria-label="Notifications"
            >

                <i class="icon icon-bell"></i>

            </a>

        </div>

        <!-- WELCOME BANNER -->
        <section class="cd-welcome">

            <div class="cd-welcome-content">

                <span class="cd-welcome-label">

                    YOUR PHOTOGRAPHY WORKSPACE

                </span>

                <h1>My Bookings</h1>

                <p>

                    Manage and track your photography sessions.

                </p>

            </div>

            <!-- CLIENT ACCOUNT -->
            <div class="cd-welcome-account">

                <div class="cd-account-info">

                    <div class="cd-avatar">

                        <?= e($initial) ?>

                    </div>

                    <div>

                        <strong>

                            <?= e($fullName) ?>

                        </strong>

                        <small>Client Account</small>

                    </div>

                </div>

                <div class="cd-date">

                    <i class="icon icon-calendar-days"></i>

                    <?= date("D, M d, Y") ?>

                </div>

            </div>

        </section>

        <!-- SUCCESS MESSAGE -->
        <?php if ($success !== ""): ?>

            <div
                class="cmb-alert cmb-success"
                role="status"
            >

                <i class="icon icon-circle-check"></i>

                <span><?= e($success) ?></span>

            </div>

        <?php endif; ?>

        <!-- ERROR MESSAGE -->
        <?php if ($error !== ""): ?>

            <div
                class="cmb-alert cmb-error"
                role="alert"
            >

                <i class="icon icon-circle-alert"></i>

                <span><?= e($error) ?></span>

            </div>

        <?php endif; ?>

        <?php if ($bookingError !== ""): ?>

            <div
                class="cmb-alert cmb-error"
                role="alert"
            >

                <i class="icon icon-circle-alert"></i>

                <span><?= e($bookingError) ?></span>

            </div>

        <?php endif; ?>

        <!-- BOOKING STATISTICS -->
        <section class="cmb-stats-grid">

            <!-- TOTAL BOOKINGS -->
            <article class="cmb-stat-card cmb-stat-total">

                <div class="cmb-stat-icon">

                    <i class="icon icon-calendar-days"></i>

                </div>

                <div class="cmb-stat-info">

                    <span>Total Bookings</span>

                    <strong>

                        <?= $bookingError === ""
                            ? $stats["total"]
                            : "—" ?>

                    </strong>

                    <small>All booking requests</small>

                </div>

            </article>

            <!-- PENDING BOOKINGS -->
            <article class="cmb-stat-card cmb-stat-pending">

                <div class="cmb-stat-icon">

                    <i class="icon icon-clock"></i>

                </div>

                <div class="cmb-stat-info">

                    <span>Pending</span>

                    <strong>

                        <?= $bookingError === ""
                            ? $stats["pending"]
                            : "—" ?>

                    </strong>

                    <small>Awaiting approval</small>

                </div>

            </article>

            <!-- CONFIRMED BOOKINGS -->
            <article class="cmb-stat-card cmb-stat-confirmed">

                <div class="cmb-stat-icon">

                    <i class="icon icon-calendar-check"></i>

                </div>

                <div class="cmb-stat-info">

                    <span>Confirmed</span>

                    <strong>

                        <?= $bookingError === ""
                            ? $stats["confirmed"]
                            : "—" ?>

                    </strong>

                    <small>Approved sessions</small>

                </div>

            </article>

            <!-- COMPLETED BOOKINGS -->
            <article class="cmb-stat-card cmb-stat-completed">

                <div class="cmb-stat-icon">

                    <i class="icon icon-circle-check"></i>

                </div>

                <div class="cmb-stat-info">

                    <span>Completed</span>

                    <strong>

                        <?= $bookingError === ""
                            ? $stats["completed"]
                            : "—" ?>

                    </strong>

                    <small>Finished sessions</small>

                </div>

            </article>

        </section>

        <!-- BOOKING HISTORY -->
        <section class="cd-panel cmb-bookings-panel">

            <!-- PANEL HEADER -->
            <div class="cmb-section-heading">

                <div>

                    <h2>Booking History</h2>

                    <p>

                        View and manage your booking requests.

                    </p>

                </div>

                <a
                    href="book.php"
                    class="cmb-new-booking-btn"
                >

                    <i class="icon icon-calendar-plus"></i>

                    New Booking

                </a>

            </div>

            <?php if ($bookingError !== ""): ?>

                <!-- DATABASE ERROR -->
                <div class="cd-empty-state cmb-empty-state">

                    <div class="cd-empty-icon">

                        <i class="icon icon-circle-alert"></i>

                    </div>

                    <h3>Bookings are unavailable.</h3>

                    <p>Please try again later.</p>

                    <a
                        href="my_bookings.php"
                        class="cd-text-link"
                    >

                        Try Again

                        <i class="icon icon-refresh-cw"></i>

                    </a>

                </div>

            <?php elseif (!empty($bookings)): ?>

                <!-- SEARCH AND FILTER -->
                <div class="cmb-toolbar">

                    <div class="cmb-search">

                        <i class="icon icon-search"></i>

                        <input
                            type="search"
                            id="bookingSearch"
                            placeholder="Search bookings..."
                            aria-label="Search bookings"
                        >

                    </div>

                    <div class="cmb-filter">

                        <i class="icon icon-list-filter"></i>

                        <select
                            id="bookingStatusFilter"
                            aria-label="Filter booking status"
                        >

                            <option value="all">

                                All Status

                            </option>

                            <option value="pending">

                                Pending

                            </option>

                            <option value="confirmed">

                                Confirmed

                            </option>

                            <option value="completed">

                                Completed

                            </option>

                            <option value="declined">

                                Declined

                            </option>

                            <option value="cancelled">

                                Cancelled

                            </option>

                        </select>

                    </div>

                </div>

                <!-- BOOKINGS TABLE -->
                <div class="cmb-table-wrapper">

                    <table class="cmb-table">

                        <thead>

                            <tr>

                                <th>Booking</th>

                                <th>Event Schedule</th>

                                <th>Package Price</th>

                                <th>Status</th>

                                <th>Action</th>

                            </tr>

                        </thead>

                        <tbody id="bookingTableBody">

                            <?php foreach ($bookings as $booking): ?>

                                <?php

                                $code =
                                    $booking["booking_code"]
                                    ?: "Booking #" . $booking["id"];

                                $packageName =
                                    $booking["package_name"]
                                    ?? "Unavailable Package";

                                $status = in_array(
                                    $booking["status"],
                                    $allowedStatuses,
                                    true
                                )
                                    ? $booking["status"]
                                    : "unknown";

                                $formattedDate =
                                    formatBookingDate(
                                        $booking["event_date"]
                                    );

                                $formattedTime =
                                    formatBookingTime(
                                        $booking["event_time"]
                                    );

                                $price = $booking["price"] !== null
                                    ? "₱" . number_format(
                                        (float) $booking["price"],
                                        2
                                    )
                                    : "Not available";

                                $coverage = "Whole-day booking";

                                $canCancel =
                                    bookingCanBeCancelled(
                                        $booking
                                    );

                                ?>

                                <tr
                                    class="cmb-booking-row"

                                    data-status="<?= e($status) ?>"

                                    data-search="<?= e(
                                        $code . " " .
                                        $packageName . " " .
                                        $booking["location"]
                                    ) ?>"
                                >

                                    <!-- BOOKING INFORMATION -->
                                    <td>

                                        <div class="cmb-booking-info">

                                            <div class="cmb-booking-icon">

                                                <i class="icon icon-camera"></i>

                                            </div>

                                            <div>

                                                <strong>

                                                    <?= e($packageName) ?>

                                                </strong>

                                                <small>

                                                    <?= e($code) ?>

                                                </small>

                                            </div>

                                        </div>

                                    </td>

                                    <!-- EVENT DATE AND TIME -->
                                    <td>

                                        <div class="cmb-schedule">

                                            <strong>

                                                <?= e($formattedDate) ?>

                                            </strong>

                                            <small>

                                                <?= e($formattedTime) ?>

                                            </small>

                                        </div>

                                    </td>

                                    <!-- PACKAGE PRICE -->
                                    <td>

                                        <strong class="cmb-price">

                                            <?= e($price) ?>

                                        </strong>

                                    </td>

                                    <!-- BOOKING STATUS -->
                                    <td>

                                        <span
                                            class="cmb-status cmb-status-<?= e($status) ?>"
                                        >

                                            <?= e(ucfirst($status)) ?>

                                        </span>

                                    </td>

                                    <!-- VIEW BOOKING BUTTON -->
                                    <td>

                                        <button
                                            type="button"
                                            class="cmb-view-btn"

                                            data-id="<?= (int) $booking["id"] ?>"

                                            data-code="<?= e($code) ?>"

                                            data-package="<?= e($packageName) ?>"

                                            data-date="<?= e($formattedDate) ?>"

                                            data-time="<?= e($formattedTime) ?>"

                                            data-location="<?= e($booking["location"]) ?>"

                                            data-notes="<?= e($booking["additional_notes"]) ?>"

                                            data-price="<?= e($price) ?>"

                                            data-duration="<?= e($coverage) ?>"

                                            data-status="<?= e($status) ?>"

                                            data-created="<?= e(
                                                formatBookingDate(
                                                    $booking["created_at"]
                                                )
                                            ) ?>"

                                            data-updated="<?= e(
                                                formatBookingDate(
                                                    $booking["updated_at"]
                                                )
                                            ) ?>"

                                            data-can-cancel="<?= $canCancel ? "1" : "0" ?>"
                                        >

                                            <i class="icon icon-eye"></i>

                                            View

                                        </button>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

                <!-- NO SEARCH RESULTS -->
                <div
                    class="cd-empty-state cmb-empty-state"
                    id="bookingNoResults"
                    hidden
                >

                    <div class="cd-empty-icon">

                        <i class="icon icon-search-x"></i>

                    </div>

                    <h3>No matching bookings.</h3>

                    <p>

                        Try changing your search or status filter.

                    </p>

                    <button
                        type="button"
                        class="cd-secondary-btn"
                        id="clearBookingFilters"
                    >

                        Clear Filters

                    </button>

                </div>

                <!-- BOOKING COUNT -->
                <div class="cmb-table-footer">

                    <span id="bookingResultCount" aria-live="polite">

                        Showing <?= count($bookings) ?>
                        of <?= count($bookings) ?> bookings

                    </span>

                </div>

            <?php else: ?>

                <!-- EMPTY BOOKINGS STATE -->
                <div class="cd-empty-state cmb-empty-state">

                    <div class="cd-empty-icon">

                        <i class="icon icon-calendar-plus"></i>

                    </div>

                    <h3>No bookings yet.</h3>

                    <p>

                        Your photography booking requests
                        will appear here.

                    </p>

                    <a
                        href="book.php"
                        class="cmb-new-booking-btn"
                    >

                        <i class="icon icon-calendar-plus"></i>

                        Book Your First Session

                    </a>

                </div>

            <?php endif; ?>

        </section>

        <!-- BOOKING REMINDER -->
        <section class="cmb-reminder">

            <div class="cmb-reminder-icon">

                <i class="icon icon-info"></i>

            </div>

            <div>

                <h3>Booking Information</h3>

                <p>

                    Pending future bookings may be cancelled
                    directly from this page. Cancelling a pending booking
                    releases its reserved date. For confirmed
                    bookings or schedule changes, please
                    contact the administrator.

                </p>

            </div>

        </section>

        <!-- SHARED FOOTER -->
        <footer class="cd-footer">

            <p>

                &copy; <?= date("Y") ?> PBMS.
                Photography Booking Management System.

            </p>

            <span>

                Every moment tells a story.

            </span>

        </footer>

    </main>

</div>

<!-- =====================================
     BOOKING DETAILS MODAL
===================================== -->

<dialog
    id="bookingDetailsModal"
    class="cmb-modal"
    aria-labelledby="bookingModalTitle"
>

    <div class="cmb-modal-content">

        <!-- MODAL HEADER -->
        <div class="cmb-modal-header">

            <div class="cmb-modal-heading">

                <div class="cmb-modal-icon">

                    <i class="icon icon-calendar-days"></i>

                </div>

                <div>

                    <h2 id="bookingModalTitle">

                        Booking Details

                    </h2>

                    <p id="detailBookingCode"></p>

                </div>

            </div>

            <button
                type="button"
                class="cmb-modal-close"
                id="closeBookingDetails"
                aria-label="Close booking details"
            >

                <i class="icon icon-x"></i>

            </button>

        </div>

        <!-- MODAL BODY -->
        <div class="cmb-modal-body">

            <!-- CURRENT STATUS -->
            <div
                class="cmb-detail-status-box"
                id="detailStatusBox"
            >

                <div>

                    <small>Booking Status</small>

                    <span
                        class="cmb-status"
                        id="detailBookingStatus"
                    ></span>

                </div>

                <p id="detailStatusMessage"></p>

            </div>

            <!-- BOOKING DETAILS -->
            <div class="cmb-detail-grid">

                <div class="cmb-detail-item">

                    <span>

                        <i class="icon icon-package"></i>

                        Photography Package

                    </span>

                    <strong id="detailPackage"></strong>

                </div>

                <div class="cmb-detail-item">

                    <span>

                        <i class="icon icon-calendar-check"></i>

                        Coverage

                    </span>

                    <strong id="detailDuration"></strong>

                </div>

                <div class="cmb-detail-item">

                    <span>

                        <i class="icon icon-calendar-days"></i>

                        Event Date

                    </span>

                    <strong id="detailEventDate"></strong>

                </div>

                <div class="cmb-detail-item">

                    <span>

                        <i class="icon icon-clock"></i>

                        Event Start Time

                    </span>

                    <strong id="detailEventTime"></strong>

                </div>

                <div class="cmb-detail-item cmb-detail-full">

                    <span>

                        <i class="icon icon-map-pin"></i>

                        Event Location

                    </span>

                    <strong id="detailLocation"></strong>

                </div>

                <div class="cmb-detail-item cmb-detail-full">

                    <span>

                        <i class="icon icon-notebook-pen"></i>

                        Additional Notes

                    </span>

                    <p id="detailNotes"></p>

                </div>

                <div class="cmb-detail-item">

                    <span>

                        <i class="icon icon-calendar-plus"></i>

                        Date Requested

                    </span>

                    <strong id="detailCreated"></strong>

                </div>

                <div class="cmb-detail-item">

                    <span>

                        <i class="icon icon-history"></i>

                        Last Updated

                    </span>

                    <strong id="detailUpdated"></strong>

                </div>

            </div>

            <!-- PACKAGE PRICE -->
            <div class="cmb-detail-total">

                <div>

                    <span>Current Package Price</span>

                    <small>For reference only</small>

                </div>

                <strong id="detailPrice"></strong>

            </div>

        </div>

        <!-- MODAL FOOTER -->
        <div class="cmb-modal-footer">

            <button
                type="button"
                class="cmb-cancel-booking-btn"
                id="openCancelBooking"
                hidden
            >

                <i class="icon icon-x-circle"></i>

                Cancel Booking

            </button>

            <button
                type="button"
                class="cd-secondary-btn"
                id="closeBookingDetailsBottom"
            >

                Close

            </button>

        </div>

    </div>

</dialog>

<!-- =====================================
     CANCELLATION CONFIRMATION MODAL
===================================== -->

<dialog
    id="cancelBookingModal"
    class="cmb-modal cmb-confirm-modal"
    aria-labelledby="cancelModalTitle"
>

    <div class="cmb-confirm-content">

        <div class="cmb-confirm-icon">

            <i class="icon icon-triangle-alert"></i>

        </div>

        <h2 id="cancelModalTitle">

            Cancel this booking?

        </h2>

        <p>

            Are you sure you want to cancel booking

            <strong id="cancelBookingCode"></strong>?

            This action cannot be undone.

        </p>

        <form
            method="POST"
            action="my_bookings.php"
            id="cancelBookingForm"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($csrfToken) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="cancel_booking"
            >

            <input
                type="hidden"
                name="booking_id"
                id="cancelBookingId"
                value=""
            >

            <div class="cmb-confirm-actions">

                <button
                    type="button"
                    class="cd-secondary-btn"
                    id="keepBooking"
                >

                    Keep Booking

                </button>

                <button
                    type="submit"
                    class="cmb-danger-btn"
                    id="confirmCancelBooking"
                >

                    Yes, Cancel Booking

                </button>

            </div>

        </form>

    </div>

</dialog>

<!-- SHARED DASHBOARD FUNCTIONALITY -->
<script src="../assets/js/client-dashboard.js?v=1"></script>

<!-- MY BOOKINGS FUNCTIONALITY -->
<script src="../assets/js/client-bookings.js?v=1"></script>

</body>
</html>