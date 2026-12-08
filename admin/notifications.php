<?php
session_start();

if (!isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . "/../config/db.php";

date_default_timezone_set("Asia/Manila");
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$adminId = (int) $_SESSION["user_id"];

function e($value) {
    return htmlspecialchars(
        (string) ($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

// VERIFY ADMIN ACCOUNT
$stmt = $conn->prepare(
    "SELECT first_name, last_name, account_status
     FROM users
     WHERE id = ? AND role = 'admin'
     LIMIT 1"
);
$stmt->bind_param("i", $adminId);
$stmt->execute();
$admin = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$admin || $admin["account_status"] !== "active") {
    $_SESSION = [];
    session_destroy();
    header("Location: ../login.php");
    exit;
}

$adminName = $admin["first_name"];
$initial = mb_strtoupper(mb_substr($adminName, 0, 1));

// CSRF PROTECTION
if (empty($_SESSION["admin_notification_csrf"])) {
    $_SESSION["admin_notification_csrf"] =
        bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["admin_notification_csrf"];

// FILTER
$filter = $_GET["filter"] ?? "all";

if (!in_array($filter, ["all", "unread", "read"], true)) {
    $filter = "all";
}

// FLASH MESSAGES
$success = $_SESSION["admin_notification_success"] ?? "";
$error = $_SESSION["admin_notification_error"] ?? "";

unset(
    $_SESSION["admin_notification_success"],
    $_SESSION["admin_notification_error"]
);

// MARK NOTIFICATIONS AS READ
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $action = $_POST["action"] ?? "";
    $token = $_POST["csrf_token"] ?? "";

    $redirect = "notifications.php?filter=" . urlencode($filter);

    if (!is_string($token) || !hash_equals($csrfToken, $token)) {

        $_SESSION["admin_notification_error"] =
            "Invalid request. Please try again.";

    } else {

        try {

            if ($action === "mark_all_read") {

                $stmt = $conn->prepare(
                    "UPDATE notifications
                     SET is_read = 1
                     WHERE user_id = ?
                     AND is_read = 0"
                );

                $stmt->bind_param("i", $adminId);
                $stmt->execute();
                $stmt->close();

                $_SESSION["admin_notification_success"] =
                    "All notifications have been marked as read.";

            } elseif (
                $action === "mark_read" ||
                $action === "view_booking"
            ) {

                $notificationId = filter_var(
                    $_POST["notification_id"] ?? null,
                    FILTER_VALIDATE_INT
                );

                if (!$notificationId || $notificationId < 1) {
                    throw new RuntimeException(
                        "Invalid notification."
                    );
                }

                // VERIFY NOTIFICATION OWNERSHIP
                $stmt = $conn->prepare(
                    "SELECT id, booking_id
                     FROM notifications
                     WHERE id = ? AND user_id = ?
                     LIMIT 1"
                );

                $stmt->bind_param(
                    "ii",
                    $notificationId,
                    $adminId
                );

                $stmt->execute();
                $notification = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$notification) {
                    throw new RuntimeException(
                        "Notification not found."
                    );
                }

                // SAVE READ STATUS
                $stmt = $conn->prepare(
                    "UPDATE notifications
                     SET is_read = 1
                     WHERE id = ?
                     AND user_id = ?"
                );

                $stmt->bind_param(
                    "ii",
                    $notificationId,
                    $adminId
                );

                $stmt->execute();
                $stmt->close();

                if (
                    $action === "view_booking" &&
                    !empty($notification["booking_id"])
                ) {

                    $redirect = "bookings.php?booking_id=" .
                        (int) $notification["booking_id"];

                } else {

                    $_SESSION["admin_notification_success"] =
                        "Notification marked as read.";

                }

            } else {

                throw new RuntimeException(
                    "Invalid notification action."
                );

            }

        } catch (mysqli_sql_exception $exception) {

            error_log($exception->getMessage());

            $_SESSION["admin_notification_error"] =
                "Unable to update notifications. Please try again.";

        } catch (RuntimeException $exception) {

            $_SESSION["admin_notification_error"] =
                $exception->getMessage();

        }

    }

    header("Location: " . $redirect);
    exit;
}

// RETRIEVE NOTIFICATIONS
$notifications = [];
$filteredNotifications = [];

$stats = [
    "total" => 0,
    "unread" => 0,
    "read" => 0
];

$notificationError = "";

try {

    $stmt = $conn->prepare(
        "SELECT
            n.id,
            n.booking_id,
            n.title,
            n.message,
            n.is_read,
            n.created_at,
            b.booking_code
         FROM notifications n
         LEFT JOIN bookings b
            ON b.id = n.booking_id
         WHERE n.user_id = ?
         ORDER BY n.created_at DESC, n.id DESC"
    );

    $stmt->bind_param("i", $adminId);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($notification = $result->fetch_assoc()) {

        $notifications[] = $notification;

        $stats["total"]++;

        $isUnread = (int) $notification["is_read"] === 0;

        if ($isUnread) {
            $stats["unread"]++;
        } else {
            $stats["read"]++;
        }

        if (
            $filter === "all" ||
            ($filter === "unread" && $isUnread) ||
            ($filter === "read" && !$isUnread)
        ) {
            $filteredNotifications[] = $notification;
        }

    }

    $stmt->close();

} catch (mysqli_sql_exception $exception) {

    error_log($exception->getMessage());

    $notificationError =
        "Unable to load notifications.";

}

// NOTIFICATION ICONS
function notificationAppearance($title) {

    $title = strtolower($title);

    if (strpos($title, "cancel") !== false) {
        return ["icon-calendar-x", "red"];
    }

    if (strpos($title, "declin") !== false) {
        return ["icon-circle-x", "red"];
    }

    if (strpos($title, "expir") !== false) {
        return ["icon-clock", "gray"];
    }

    if (strpos($title, "confirm") !== false) {
        return ["icon-calendar-check", "green"];
    }

    if (strpos($title, "complet") !== false) {
        return ["icon-circle-check", "green"];
    }

    if (strpos($title, "booking") !== false) {
        return ["icon-calendar-plus", "purple"];
    }

    return ["icon-bell", "purple"];
}

// RELATIVE TIME
function notificationTime($date) {

    $timestamp = strtotime($date);

    if ($timestamp === false) {
        return "";
    }

    $seconds = max(0, time() - $timestamp);

    if ($seconds < 60) {
        return "Just now";
    }

    if ($seconds < 3600) {
        $minutes = floor($seconds / 60);
        return $minutes . ($minutes == 1
            ? " minute ago" : " minutes ago");
    }

    if ($seconds < 86400) {
        $hours = floor($seconds / 3600);
        return $hours . ($hours == 1
            ? " hour ago" : " hours ago");
    }

    if ($seconds < 604800) {
        $days = floor($seconds / 86400);
        return $days . ($days == 1
            ? " day ago" : " days ago");
    }

    return date("M d, Y · g:i A", $timestamp);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>PBMS | Notifications</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/lucide-static@latest/font/lucide.css">

    <link rel="stylesheet"
          href="../assets/css/admin.css">

    <link rel="stylesheet"
          href="../assets/css/admin-layout.css">

    <link rel="stylesheet"
          href="../assets/css/admin-notifications.css?v=1">

    <link rel="stylesheet"
          href="../assets/css/admin-banners.css">

</head>

<body class="pbms-notifications">

<div class="dashboard-layout">

    <!-- SHARED ADMIN SIDEBAR -->
    <?php require __DIR__ . "/includes/sidebar.php"; ?>

    <!-- MAIN CONTENT -->
    <main class="main-content">

        <div class="dashboard-body">

            <!-- WELCOME BANNER -->
            <section class="welcome-banner">

                <div class="welcome-content">

                    <span class="welcome-label">
                        PHOTOGRAPHY BOOKING MANAGEMENT SYSTEM
                    </span>

                    <h2>Notifications</h2>

                    <p>
                        Stay informed about new booking requests
                        and important updates.
                    </p>

                    <div class="welcome-tagline">
                        <i class="icon icon-bell"></i>
                        Never miss an important update.
                    </div>

                </div>

                <div class="banner-right">

                    <div class="banner-admin">

                        <div class="avatar">
                            <?= e($initial) ?>
                        </div>

                        <div class="banner-admin-info">
                            <strong><?= e($adminName) ?></strong>
                            <small>System Administrator</small>
                        </div>

                    </div>

                    <div class="welcome-date">
                        <?= e(date("l, F d, Y")) ?>
                    </div>

                </div>

            </section>

            <!-- STATISTICS -->
            <section class="an-stats-grid">

                <article class="an-stat-card an-stat-total">

                    <div class="an-stat-icon purple">
                        <i class="icon icon-bell"></i>
                    </div>

                    <div class="an-stat-info">
                        <span>Total Notifications</span>
                        <strong><?= $stats["total"] ?></strong>
                        <small>All received updates</small>
                    </div>

                </article>

                <article class="an-stat-card an-stat-unread">

                    <div class="an-stat-icon orange">
                        <i class="icon icon-mail"></i>
                    </div>

                    <div class="an-stat-info">
                        <span>Unread Notifications</span>
                        <strong><?= $stats["unread"] ?></strong>
                        <small>Waiting to be read</small>
                    </div>

                </article>

                <article class="an-stat-card an-stat-read">

                    <div class="an-stat-icon green">
                        <i class="icon icon-mail-open"></i>
                    </div>

                    <div class="an-stat-info">
                        <span>Read Notifications</span>
                        <strong><?= $stats["read"] ?></strong>
                        <small>Previously viewed</small>
                    </div>

                </article>

            </section>

            <!-- FLASH MESSAGES -->
            <?php if ($success !== ""): ?>

                <div class="an-alert success" role="status">
                    <i class="icon icon-circle-check"></i>
                    <?= e($success) ?>
                </div>

            <?php endif; ?>

            <?php if ($error !== ""): ?>

                <div class="an-alert error" role="alert">
                    <i class="icon icon-circle-alert"></i>
                    <?= e($error) ?>
                </div>

            <?php endif; ?>

            <!-- NOTIFICATION CENTER -->
            <section class="panel an-notification-panel">

                <div class="an-panel-heading">

                    <div>
                        <h3>Notification Center</h3>
                        <p>Manage your latest booking updates.</p>
                    </div>

                    <form method="POST"
                          action="notifications.php?filter=<?= e($filter) ?>"
                          id="markAllReadForm">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= e($csrfToken) ?>">

                        <input type="hidden"
                               name="action"
                               value="mark_all_read">

                        <button type="submit"
                                class="an-mark-all-btn"
                                <?= $stats["unread"] === 0 ||
                                    $notificationError !== ""
                                    ? "disabled" : "" ?>>

                            <i class="icon icon-check-check"></i>
                            Mark all as read

                        </button>

                    </form>

                </div>

                <!-- FILTER TABS -->
                <div class="an-filters">

                    <a href="notifications.php?filter=all"
                       class="an-filter-btn <?= $filter === "all" ? "active" : "" ?>">

                        All
                        <span><?= $stats["total"] ?></span>

                    </a>

                    <a href="notifications.php?filter=unread"
                       class="an-filter-btn <?= $filter === "unread" ? "active" : "" ?>">

                        Unread
                        <span><?= $stats["unread"] ?></span>

                    </a>

                    <a href="notifications.php?filter=read"
                       class="an-filter-btn <?= $filter === "read" ? "active" : "" ?>">

                        Read
                        <span><?= $stats["read"] ?></span>

                    </a>

                </div>

                <?php if ($notificationError !== ""): ?>

                    <div class="an-empty-state">

                        <div class="an-empty-icon">
                            <i class="icon icon-circle-alert"></i>
                        </div>

                        <h3>Notifications unavailable</h3>
                        <p><?= e($notificationError) ?></p>

                        <a href="notifications.php"
                           class="an-view-btn">
                            Try Again
                        </a>

                    </div>

                <?php elseif (!empty($filteredNotifications)): ?>

                    <div class="an-notification-list">

                        <?php foreach ($filteredNotifications as $notification): ?>

                            <?php
                            $isUnread =
                                (int) $notification["is_read"] === 0;

                            $appearance = notificationAppearance(
                                $notification["title"]
                            );
                            ?>

                            <article class="an-notification-item <?= $isUnread ? "unread" : "read" ?>">

                                <div class="an-notification-icon <?= e($appearance[1]) ?>">

                                    <i class="icon <?= e($appearance[0]) ?>"></i>

                                </div>

                                <div class="an-notification-content">

                                    <div class="an-notification-title">

                                        <h4>
                                            <?= e($notification["title"]) ?>
                                        </h4>

                                        <?php if ($isUnread): ?>

                                            <span class="an-unread-dot"
                                                  aria-label="Unread">
                                            </span>

                                        <?php endif; ?>

                                    </div>

                                    <p>
                                        <?= e($notification["message"]) ?>
                                    </p>

                                    <div class="an-notification-meta">

                                        <span>
                                            <i class="icon icon-clock"></i>

                                            <?= e(notificationTime(
                                                $notification["created_at"]
                                            )) ?>
                                        </span>

                                        <?php if (!empty($notification["booking_code"])): ?>

                                            <span>
                                                <i class="icon icon-calendar-check"></i>

                                                <?= e($notification["booking_code"]) ?>
                                            </span>

                                        <?php endif; ?>

                                    </div>

                                    <div class="an-notification-actions">

                                        <?php if (!empty($notification["booking_id"])): ?>

                                            <form method="POST"
                                                  action="notifications.php?filter=<?= e($filter) ?>">

                                                <input type="hidden"
                                                       name="csrf_token"
                                                       value="<?= e($csrfToken) ?>">

                                                <input type="hidden"
                                                       name="action"
                                                       value="view_booking">

                                                <input type="hidden"
                                                       name="notification_id"
                                                       value="<?= (int) $notification["id"] ?>">

                                                <button type="submit"
                                                        class="an-view-btn">

                                                    <i class="icon icon-eye"></i>
                                                    View Booking

                                                </button>

                                            </form>

                                        <?php endif; ?>

                                        <?php if ($isUnread): ?>

                                            <form method="POST"
                                                  action="notifications.php?filter=<?= e($filter) ?>">

                                                <input type="hidden"
                                                       name="csrf_token"
                                                       value="<?= e($csrfToken) ?>">

                                                <input type="hidden"
                                                       name="action"
                                                       value="mark_read">

                                                <input type="hidden"
                                                       name="notification_id"
                                                       value="<?= (int) $notification["id"] ?>">

                                                <button type="submit"
                                                        class="an-mark-read-btn">

                                                    <i class="icon icon-check"></i>
                                                    Mark as read

                                                </button>

                                            </form>

                                        <?php else: ?>

                                            <span class="an-read-label">
                                                <i class="icon icon-check-check"></i>
                                                Read
                                            </span>

                                        <?php endif; ?>

                                    </div>

                                </div>

                                <div class="an-notification-status">

                                    <span class="an-status <?= $isUnread ? "unread" : "read" ?>">
                                        <?= $isUnread ? "Unread" : "Read" ?>
                                    </span>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    </div>

                <?php else: ?>

                    <div class="an-empty-state">

                        <div class="an-empty-icon">
                            <i class="icon icon-bell-off"></i>
                        </div>

                        <?php if ($filter === "unread"): ?>

                            <h3>You're all caught up!</h3>
                            <p>You have no unread notifications.</p>

                        <?php elseif ($filter === "read"): ?>

                            <h3>No read notifications</h3>
                            <p>Your previously read notifications will appear here.</p>

                        <?php else: ?>

                            <h3>No notifications yet</h3>
                            <p>New booking requests will appear here.</p>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            </section>

        </div>

    </main>

</div>

<script src="../assets/js/admin-notifications.js?v=1"></script>

</body>
</html>