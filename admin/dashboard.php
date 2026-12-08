<?php
session_start();

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . "/../config/db.php";

date_default_timezone_set("Asia/Manila");
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// Synchronize automatic booking statuses.
require_once __DIR__ . "/../includes/booking_lifecycle.php";

try {
    syncBookingLifecycle($conn);
} catch (Throwable $error) {
    error_log("Dashboard synchronization failed: " . $error->getMessage());
    http_response_code(503);
    exit("Unable to synchronize booking statuses. Please try again.");
}

function getCount($conn, $sql) {
    $result = $conn->query($sql);

    if (!$result) {
        error_log("Dashboard count error: " . $conn->error);
        return 0;
    }

    return (int)$result->fetch_row()[0];
}

// Dashboard statistics.
$totalBookings = getCount(
    $conn,
    "SELECT COUNT(*) FROM bookings"
);

$pendingBookings = getCount(
    $conn,
    "SELECT COUNT(*) FROM bookings WHERE status = 'pending'"
);

$confirmedBookings = getCount(
    $conn,
    "SELECT COUNT(*) FROM bookings WHERE status = 'confirmed'"
);

$totalClients = getCount(
    $conn,
    "SELECT COUNT(*) FROM users WHERE role = 'client'"
);

// Recent bookings.
$recentBookings = $conn->query(
    "SELECT b.id, b.booking_code, b.event_date, b.status,
            u.first_name, u.last_name, p.package_name
     FROM bookings b
     JOIN users u ON b.client_id = u.id
     JOIN packages p ON b.package_id = p.id
     ORDER BY b.created_at DESC, b.id DESC
     LIMIT 5"
);

// Pending approvals.
$pendingList = $conn->query(
    "SELECT b.id, b.booking_code, b.event_date,
            u.first_name, u.last_name
     FROM bookings b
     JOIN users u ON b.client_id = u.id
     WHERE b.status = 'pending'
     ORDER BY b.created_at ASC, b.id ASC
     LIMIT 3"
);

// Upcoming confirmed sessions.
$today = date("Y-m-d");

$stmt = $conn->prepare(
    "SELECT b.event_date, b.event_time,
            u.first_name, u.last_name, p.package_name
     FROM bookings b
     JOIN users u ON b.client_id = u.id
     JOIN packages p ON b.package_id = p.id
     WHERE b.status = 'confirmed'
       AND b.event_date >= ?
     ORDER BY b.event_date, b.event_time
     LIMIT 3"
);

$stmt->bind_param("s", $today);
$stmt->execute();
$upcomingSessions = $stmt->get_result();
$stmt->close();

$adminName = $_SESSION["first_name"] ?? "Admin";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PBMS | Administrator Dashboard</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/lucide-static@latest/font/lucide.css">

    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="../assets/css/admin-layout.css">
    <link rel="stylesheet" href="../assets/css/admin-banners.css">

    <style>
        .pbms-dashboard .status.status-expired {
            background: #eeeaf2;
            color: #6c6279;
        }

        .pbms-dashboard .status.status-completed {
            background: #e9dffd;
            color: #7549bd;
        }
    </style>
</head>

<body class="pbms-dashboard">
<div class="dashboard-layout">

    <?php require __DIR__ . "/includes/sidebar.php"; ?>

    <main class="main-content">
        <div class="dashboard-body">

            <!-- Welcome banner -->
            <section class="welcome-banner">
                <div class="welcome-content">
                    <span class="welcome-label">
                        PHOTOGRAPHY BOOKING MANAGEMENT SYSTEM
                    </span>

                    <h2>Welcome back, <?= e($adminName) ?>!</h2>

                    <p>
                        Capture beautiful moments.
                        Manage every booking with ease.
                    </p>

                    <div class="welcome-tagline">
                        <i class="icon icon-camera"></i>
                        Every moment tells a story.
                    </div>
                </div>

                <div class="banner-right">
                    <div class="banner-admin">
                        <div class="avatar">
                            <?= e(strtoupper(substr($adminName, 0, 1))) ?>
                        </div>

                        <div class="banner-admin-info">
                            <strong><?= e($adminName) ?></strong>
                            <small>System Administrator</small>
                        </div>
                    </div>

                    <div class="welcome-date" id="todayDate"></div>
                </div>
            </section>

            <!-- Dashboard statistics -->
            <section class="stats-grid">
                <div class="stat-card">
                    <div class="stat-top">
                        <span>Total Bookings</span>
                        <div class="stat-icon purple">
                            <i class="icon icon-calendar-days"></i>
                        </div>
                    </div>
                    <strong><?= $totalBookings ?></strong>
                    <small>All booking requests</small>
                </div>

                <div class="stat-card">
                    <div class="stat-top">
                        <span>Pending Bookings</span>
                        <div class="stat-icon orange">
                            <i class="icon icon-clock-3"></i>
                        </div>
                    </div>
                    <strong><?= $pendingBookings ?></strong>
                    <small>Awaiting approval</small>
                </div>

                <div class="stat-card">
                    <div class="stat-top">
                        <span>Confirmed Bookings</span>
                        <div class="stat-icon green">
                            <i class="icon icon-circle-check"></i>
                        </div>
                    </div>
                    <strong><?= $confirmedBookings ?></strong>
                    <small>Approved sessions</small>
                </div>

                <div class="stat-card">
                    <div class="stat-top">
                        <span>Total Clients</span>
                        <div class="stat-icon blue">
                            <i class="icon icon-users"></i>
                        </div>
                    </div>
                    <strong><?= $totalClients ?></strong>
                    <small>Registered clients</small>
                </div>
            </section>

            <div class="content-grid">
                <div class="left-column">

                    <!-- Recent bookings -->
                    <section class="panel">
                        <div class="panel-header">
                            <div>
                                <h3>Recent Bookings</h3>
                                <p>Latest photography booking requests</p>
                            </div>

                            <a href="bookings.php" class="view-link">
                                View All
                                <i class="icon icon-arrow-up-right"></i>
                            </a>
                        </div>

                        <div class="table-wrap">
                            <table id="bookingsTable">
                                <thead>
                                    <tr>
                                        <th>Booking ID</th>
                                        <th>Client</th>
                                        <th>Package</th>
                                        <th>Date</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>

                                <tbody>
                                <?php if ($recentBookings && $recentBookings->num_rows > 0): ?>
                                    <?php while ($b = $recentBookings->fetch_assoc()): ?>
                                        <tr>
                                            <td class="booking-id">
                                                <?= e($b["booking_code"] ?: "#" . $b["id"]) ?>
                                            </td>

                                            <td>
                                                <?= e($b["first_name"] . " " . $b["last_name"]) ?>
                                            </td>

                                            <td><?= e($b["package_name"]) ?></td>

                                            <td>
                                                <?= e(date("M d, Y", strtotime($b["event_date"]))) ?>
                                            </td>

                                            <td>
                                                <span class="status status-<?= e($b["status"]) ?>">
                                                    <?= e(ucfirst($b["status"])) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="5" class="empty-state">
                                            No bookings yet.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <!-- Pending approvals -->
                    <section class="panel">
                        <div class="panel-header">
                            <div>
                                <h3>Pending Approvals</h3>
                                <p>Booking requests waiting for review</p>
                            </div>

                            <a href="bookings.php" class="view-link">
                                Manage
                                <i class="icon icon-arrow-up-right"></i>
                            </a>
                        </div>

                        <?php if ($pendingList && $pendingList->num_rows > 0): ?>
                            <?php while ($p = $pendingList->fetch_assoc()): ?>
                                <div class="approval-item">
                                    <div class="approval-avatar">
                                        <?= e(strtoupper(substr($p["first_name"], 0, 1))) ?>
                                    </div>

                                    <div class="approval-details">
                                        <strong>
                                            <?= e($p["first_name"] . " " . $p["last_name"]) ?>
                                        </strong>

                                        <small>
                                            <?= e($p["booking_code"] ?: "#" . $p["id"]) ?>
                                            ·
                                            <?= e(date("M d, Y", strtotime($p["event_date"]))) ?>
                                        </small>
                                    </div>

                                    <span class="status status-pending">
                                        Pending
                                    </span>
                                </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                No pending approvals.
                            </div>
                        <?php endif; ?>
                    </section>
                </div>

                <div class="right-column">

                    <!-- Upcoming sessions -->
                    <section class="panel">
                        <div class="panel-header">
                            <div>
                                <h3>Upcoming Sessions</h3>
                                <p>Your next confirmed shoots</p>
                            </div>
                        </div>

                        <?php if ($upcomingSessions && $upcomingSessions->num_rows > 0): ?>
                            <?php while ($s = $upcomingSessions->fetch_assoc()): ?>
                                <div class="session-item">
                                    <div class="session-date">
                                        <strong>
                                            <?= e(date("d", strtotime($s["event_date"]))) ?>
                                        </strong>

                                        <span>
                                            <?= e(date("M", strtotime($s["event_date"]))) ?>
                                        </span>
                                    </div>

                                    <div class="session-details">
                                        <strong>
                                            <?= e($s["package_name"]) ?>
                                        </strong>

                                        <small>
                                            <?= e($s["first_name"] . " " . $s["last_name"]) ?>
                                        </small>

                                        <small>
                                            <?= e(
                                                $s["event_time"]
                                                    ? date("g:i A", strtotime($s["event_time"]))
                                                    : "Time not set"
                                            ) ?>
                                        </small>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="empty-state">
                                No upcoming sessions.
                            </div>
                        <?php endif; ?>
                    </section>

                    <!-- Mini calendar -->
                    <section class="panel">
                        <div class="panel-header">
                            <div>
                                <h3>Calendar</h3>
                                <p>Current month overview</p>
                            </div>
                        </div>

                        <div id="miniCalendar"></div>
                    </section>
                </div>
            </div>
        </div>
    </main>
</div>

<script src="../assets/js/admin.js"></script>
</body>
</html>