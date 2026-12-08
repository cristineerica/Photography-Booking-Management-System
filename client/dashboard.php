<?php
session_start();

require_once __DIR__ . "/../config/db.php";

date_default_timezone_set("Asia/Manila");

// PROTECT CLIENT DASHBOARD
if (!isset($_SESSION["user_id"])) {
    header("Location: ../login.php");
    exit;
}

// CLIENT ACCESS ONLY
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

$clientName = $user["first_name"];

$fullName = trim(
    $user["first_name"] . " " .
    $user["last_name"]
);

$initial = mb_strtoupper(
    mb_substr($clientName, 0, 1)
);

// DEFAULT BOOKING STATISTICS
$totalBookings = 0;
$pendingBookings = 0;
$confirmedBookings = 0;
$completedBookings = 0;

$upcomingBooking = null;
$recentBookings = [];

$dashboardError = "";

// FORMAT DATE
function formatDate($date) {

    if (empty($date)) {
        return "Not scheduled";
    }

    return date("M d, Y", strtotime($date));
}

// FORMAT TIME
function formatTime($time) {

    if (empty($time)) {
        return "Not specified";
    }

    return date("h:i A", strtotime($time));
}

// RETRIEVE CLIENT DASHBOARD DATA
try {

    // BOOKING STATISTICS
    $statsStmt = $conn->prepare(
        "SELECT
            COUNT(*) AS total_bookings,

            SUM(
                CASE WHEN status = 'pending'
                THEN 1 ELSE 0 END
            ) AS pending_bookings,

            SUM(
                CASE WHEN status = 'confirmed'
                THEN 1 ELSE 0 END
            ) AS confirmed_bookings,

            SUM(
                CASE WHEN status = 'completed'
                THEN 1 ELSE 0 END
            ) AS completed_bookings

         FROM bookings

         WHERE client_id = ?"
    );

    $statsStmt->bind_param("i", $clientId);
    $statsStmt->execute();

    $stats = $statsStmt
        ->get_result()
        ->fetch_assoc();

    $totalBookings =
        (int) ($stats["total_bookings"] ?? 0);

    $pendingBookings =
        (int) ($stats["pending_bookings"] ?? 0);

    $confirmedBookings =
        (int) ($stats["confirmed_bookings"] ?? 0);

    $completedBookings =
        (int) ($stats["completed_bookings"] ?? 0);

    $statsStmt->close();

    // NEXT CONFIRMED PHOTOGRAPHY SESSION
    $upcomingStmt = $conn->prepare(
        "SELECT
            b.id,
            b.booking_code,
            b.event_date,
            b.event_time,
            b.location,
            b.status,
            p.package_name

         FROM bookings b

         LEFT JOIN packages p
            ON b.package_id = p.id

         WHERE b.client_id = ?

           AND b.status = 'confirmed'

           AND (
                b.event_date > ?
                OR (
                    b.event_date = ?
                    AND b.event_time >= ?
                )
           )

         ORDER BY b.event_date ASC,
                  b.event_time ASC

         LIMIT 1"
    );

    $today = date("Y-m-d");
    $currentTime = date("H:i:s");

    $upcomingStmt->bind_param(
        "isss",
        $clientId,
        $today,
        $today,
        $currentTime
    );

    $upcomingStmt->execute();

    $upcomingBooking = $upcomingStmt
        ->get_result()
        ->fetch_assoc();

    $upcomingStmt->close();

    // FIVE MOST RECENT BOOKINGS
    $recentStmt = $conn->prepare(
        "SELECT
            b.id,
            b.booking_code,
            b.event_date,
            b.event_time,
            b.status,
            p.package_name

         FROM bookings b

         LEFT JOIN packages p
            ON b.package_id = p.id

         WHERE b.client_id = ?

         ORDER BY b.created_at DESC,
                  b.id DESC

         LIMIT 5"
    );

    $recentStmt->bind_param("i", $clientId);
    $recentStmt->execute();

    $result = $recentStmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $recentBookings[] = $row;
    }

    $recentStmt->close();

} catch (mysqli_sql_exception $exception) {

    error_log(
        "Client Dashboard Error: " .
        $exception->getMessage()
    );

    $dashboardError =
        "Unable to load your booking information. "
        . "Please try again later.";
}

// ALLOWED BOOKING STATUSES
$allowedStatuses = [
    "pending",
    "confirmed",
    "declined",
    "cancelled",
    "completed"
];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Dashboard | PBMS Client</title>

    <!-- DM SANS FONT -->
    <link rel="preconnect"
          href="https://fonts.googleapis.com">

    <link rel="preconnect"
          href="https://fonts.gstatic.com"
          crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap"
        rel="stylesheet"
    >

    <!-- LUCIDE ICONS -->
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/lucide-static@latest/font/lucide.css"
    >

    <!-- CLIENT DASHBOARD STYLES -->
    <link
        rel="stylesheet"
        href="../assets/css/client-dashboard.css?v=2"
    >

</head>

<body class="cd-body">

<div class="cd-layout">

    <!-- SHARED CLIENT SIDEBAR -->
    <?php require __DIR__ . "/includes/sidebar.php"; ?>

    <!-- MAIN CONTENT -->
    <main class="cd-main">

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

            <strong>Client Dashboard</strong>

            <a href="notifications.php"
               class="cd-mobile-notification"
               aria-label="Notifications">

                <i class="icon icon-bell"></i>

            </a>

        </div>

        <!-- WELCOME BANNER -->
        <section class="cd-welcome">

            <div class="cd-welcome-content">

                <span class="cd-welcome-label">
                    YOUR PHOTOGRAPHY WORKSPACE
                </span>

                <h1>
                    Welcome back, <?= e($clientName) ?>!
                </h1>

                <p>
                    Manage your bookings and
                    capture new memories.
                </p>

                <a href="book.php"
                   class="cd-primary-btn">

                    <i class="icon icon-calendar-plus"></i>

                    Book a Session

                    <i class="icon icon-arrow-right"></i>

                </a>

            </div>

            <!-- CLIENT ACCOUNT INFORMATION -->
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

        <!-- ERROR MESSAGE -->
        <?php if ($dashboardError !== ""): ?>

            <div class="cd-error" role="alert">

                <?= e($dashboardError) ?>

            </div>

        <?php endif; ?>

        <!-- BOOKING STATISTICS -->
        <section class="cd-stats-grid"
                 aria-label="Booking statistics">

            <!-- TOTAL BOOKINGS -->
            <article class="cd-stat-card cd-stat-purple">

                <div class="cd-stat-top">

                    <span>Total Bookings</span>

                    <div class="cd-stat-icon">

                        <i class="icon icon-calendar-days"></i>

                    </div>

                </div>

                <h2>

                    <?= $dashboardError !== ""
                        ? "—"
                        : $totalBookings ?>

                </h2>

                <p>All your booking requests</p>

            </article>

            <!-- PENDING BOOKINGS -->
            <article class="cd-stat-card cd-stat-orange">

                <div class="cd-stat-top">

                    <span>Pending Bookings</span>

                    <div class="cd-stat-icon">

                        <i class="icon icon-clock"></i>

                    </div>

                </div>

                <h2>

                    <?= $dashboardError !== ""
                        ? "—"
                        : $pendingBookings ?>

                </h2>

                <p>Awaiting admin approval</p>

            </article>

            <!-- CONFIRMED BOOKINGS -->
            <article class="cd-stat-card cd-stat-green">

                <div class="cd-stat-top">

                    <span>Confirmed Bookings</span>

                    <div class="cd-stat-icon">

                        <i class="icon icon-circle-check"></i>

                    </div>

                </div>

                <h2>

                    <?= $dashboardError !== ""
                        ? "—"
                        : $confirmedBookings ?>

                </h2>

                <p>Approved photography sessions</p>

            </article>

            <!-- COMPLETED BOOKINGS -->
            <article class="cd-stat-card cd-stat-blue">

                <div class="cd-stat-top">

                    <span>Completed Bookings</span>

                    <div class="cd-stat-icon">

                        <i class="icon icon-camera"></i>

                    </div>

                </div>

                <h2>

                    <?= $dashboardError !== ""
                        ? "—"
                        : $completedBookings ?>

                </h2>

                <p>Finished photography sessions</p>

            </article>

        </section>

        <!-- UPCOMING SESSION -->
        <section class="cd-panel">

            <div class="cd-panel-heading">

                <div>

                    <h2>
                        Upcoming Photography Session
                    </h2>

                    <p>
                        Your next confirmed booking
                    </p>

                </div>

                <div class="cd-panel-icon">

                    <i class="icon icon-calendar-clock"></i>

                </div>

            </div>

            <?php if ($dashboardError !== ""): ?>

                <div class="cd-empty-state">

                    <p>
                        Booking information is unavailable.
                    </p>

                </div>

            <?php elseif ($upcomingBooking): ?>

                <div class="cd-upcoming-card">

                    <div class="cd-upcoming-info">

                        <span class="cd-status cd-status-confirmed">
                            Confirmed
                        </span>

                        <h3>

                            <?= e(
                                $upcomingBooking["package_name"]
                                ?? "Photography Session"
                            ) ?>

                        </h3>

                        <p>

                            <i class="icon icon-calendar-days"></i>

                            <?= e(formatDate(
                                $upcomingBooking["event_date"]
                            )) ?>

                        </p>

                        <p>

                            <i class="icon icon-clock"></i>

                            <?= e(formatTime(
                                $upcomingBooking["event_time"]
                            )) ?>

                        </p>

                        <p>

                            <i class="icon icon-map-pin"></i>

                            <?= e(
                                $upcomingBooking["location"]
                                ?: "Not specified"
                            ) ?>

                        </p>

                    </div>

                    <a href="my_bookings.php"
                       class="cd-secondary-btn">

                        View Booking

                        <i class="icon icon-arrow-right"></i>

                    </a>

                </div>

            <?php else: ?>

                <div class="cd-empty-state">

                    <div class="cd-empty-icon">

                        <i class="icon icon-calendar-days"></i>

                    </div>

                    <h3>
                        No upcoming sessions yet.
                    </h3>

                    <p>
                        Create a booking to start capturing
                        your special moments.
                    </p>

                    <a href="packages.php"
                       class="cd-text-link">

                        Explore Photography Packages

                        <i class="icon icon-arrow-right"></i>

                    </a>

                </div>

            <?php endif; ?>

        </section>

        <!-- RECENT BOOKINGS -->
        <section class="cd-panel">

            <div class="cd-panel-heading">

                <div>

                    <h2>Recent Bookings</h2>

                    <p>
                        Track your latest booking requests
                    </p>

                </div>

                <a href="my_bookings.php"
                   class="cd-text-link">

                    View All

                    <i class="icon icon-arrow-up-right"></i>

                </a>

            </div>

            <div class="cd-table-wrapper">

                <table class="cd-table">

                    <thead>

                        <tr>

                            <th>Booking ID</th>
                            <th>Package</th>
                            <th>Event Date</th>
                            <th>Time</th>
                            <th>Status</th>

                        </tr>

                    </thead>

                    <tbody>

                    <?php if ($dashboardError !== ""): ?>

                        <tr>

                            <td colspan="5"
                                class="cd-table-empty">

                                Booking information is unavailable.

                            </td>

                        </tr>

                    <?php elseif (!empty($recentBookings)): ?>

                        <?php foreach ($recentBookings as $booking): ?>

                            <?php

                            $status = strtolower(
                                $booking["status"]
                            );

                            if (!in_array(
                                $status,
                                $allowedStatuses,
                                true
                            )) {

                                $status = "unknown";
                            }

                            ?>

                            <tr>

                                <!-- BOOKING CODE -->
                                <td class="cd-booking-code">

                                    <?= e(
                                        $booking["booking_code"]
                                        ?? "—"
                                    ) ?>

                                </td>

                                <!-- PACKAGE NAME -->
                                <td>

                                    <?= e(
                                        $booking["package_name"]
                                        ?? "Photography Package"
                                    ) ?>

                                </td>

                                <!-- EVENT DATE -->
                                <td>

                                    <?= e(formatDate(
                                        $booking["event_date"]
                                    )) ?>

                                </td>

                                <!-- EVENT TIME -->
                                <td>

                                    <?= e(formatTime(
                                        $booking["event_time"]
                                    )) ?>

                                </td>

                                <!-- BOOKING STATUS -->
                                <td>

                                    <span class="cd-status cd-status-<?= e($status) ?>">

                                        <?= e(ucfirst($status)) ?>

                                    </span>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="5"
                                class="cd-table-empty">

                                No bookings yet.

                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <!-- QUICK ACTIONS -->
        <section class="cd-quick-section">

            <div class="cd-section-heading">

                <h2>Quick Actions</h2>

                <p>
                    Everything you need, in one place.
                </p>

            </div>

            <div class="cd-quick-grid">

                <!-- BOOK A SESSION -->
                <a href="book.php"
                   class="cd-quick-card">

                    <div class="cd-quick-icon">

                        <i class="icon icon-calendar-plus"></i>

                    </div>

                    <div>

                        <h3>Book a Session</h3>

                        <p>
                            Schedule your next photoshoot.
                        </p>

                    </div>

                    <i class="icon icon-chevron-right cd-quick-arrow"></i>

                </a>

                <!-- MY BOOKINGS -->
                <a href="my_bookings.php"
                   class="cd-quick-card">

                    <div class="cd-quick-icon">

                        <i class="icon icon-calendar-check"></i>

                    </div>

                    <div>

                        <h3>My Bookings</h3>

                        <p>
                            View and track your reservations.
                        </p>

                    </div>

                    <i class="icon icon-chevron-right cd-quick-arrow"></i>

                </a>

                <!-- EXPLORE GALLERY -->
                <a href="gallery.php"
                   class="cd-quick-card">

                    <div class="cd-quick-icon">

                        <i class="icon icon-images"></i>

                    </div>

                    <div>

                        <h3>Explore Gallery</h3>

                        <p>
                            Discover our photography work.
                        </p>

                    </div>

                    <i class="icon icon-chevron-right cd-quick-arrow"></i>

                </a>

            </div>

        </section>

        <!-- FOOTER -->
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

<script src="../assets/js/client-dashboard.js?v=1"></script>

</body>
</html>