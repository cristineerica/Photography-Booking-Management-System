<?php
session_start();

require_once __DIR__ . "/../config/db.php";

date_default_timezone_set("Asia/Manila");
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* =========================================
   PROTECT CLIENT PAGE
========================================= */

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

/* =========================================
   VERIFY CLIENT ACCOUNT
========================================= */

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

/* =========================================
   CSRF PROTECTION
========================================= */

if (empty($_SESSION["notification_csrf"])) {

    $_SESSION["notification_csrf"] =
        bin2hex(random_bytes(32));

}

$csrfToken = $_SESSION["notification_csrf"];

// FLASH MESSAGES

$success = $_SESSION["notification_success"] ?? "";
$error = $_SESSION["notification_error"] ?? "";

unset(
    $_SESSION["notification_success"],
    $_SESSION["notification_error"]
);

// NOTIFICATION FILTER

$allowedFilters = ["all", "unread", "read"];

$filter = $_GET["filter"] ?? "all";

if (!in_array($filter, $allowedFilters, true)) {
    $filter = "all";
}

/* =========================================
   MARK NOTIFICATIONS AS READ
========================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $action = $_POST["action"] ?? "";
    $redirect = "notifications.php?filter=" . urlencode($filter);

    $submittedToken = $_POST["csrf_token"] ?? "";

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {

        $_SESSION["notification_error"] =
            "Invalid request. Please try again.";

    } else {

        try {

            // MARK ALL NOTIFICATIONS AS READ

            if ($action === "mark_all_read") {

                $stmt = $conn->prepare(
                    "UPDATE notifications
                     SET is_read = 1
                     WHERE user_id = ?
                     AND is_read = 0"
                );

                $stmt->bind_param("i", $clientId);

                $stmt->execute();
                $stmt->close();

                $_SESSION["notification_success"] =
                    "All notifications have been marked as read.";

            }

            // MARK ONE NOTIFICATION AS READ

            elseif ($action === "mark_read" || $action === "view_booking") {

                $notificationId = filter_var(
                    $_POST["notification_id"] ?? null,
                    FILTER_VALIDATE_INT
                );

                if (!$notificationId || $notificationId < 1) {

                    $_SESSION["notification_error"] =
                        "Invalid notification.";

                } else {

                    $stmt = $conn->prepare("SELECT n.id, b.id AS owned_booking_id FROM notifications n LEFT JOIN bookings b ON b.id = n.booking_id AND b.client_id = n.user_id WHERE n.id = ? AND n.user_id = ? LIMIT 1");
                    $stmt->bind_param("ii", $notificationId, $clientId);
                    $stmt->execute();
                    $ownedNotification = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                    if (!$ownedNotification || ($action === "view_booking" && empty($ownedNotification["owned_booking_id"]))) {
                        throw new RuntimeException("Notification or booking not found.");
                    }

                    $stmt = $conn->prepare(
                        "UPDATE notifications
                         SET is_read = 1
                         WHERE id = ?
                         AND user_id = ?
                         AND is_read = 0"
                    );

                    $stmt->bind_param(
                        "ii",
                        $notificationId,
                        $clientId
                    );

                    $stmt->execute();
                    $stmt->close();
                    if ($action === "view_booking") {
                        $redirect = "my_bookings.php";
                    } else {
                        $_SESSION["notification_success"] = "Notification marked as read.";
                    }


                }

            } else {

                $_SESSION["notification_error"] =
                    "Invalid notification action.";

            }

        } catch (mysqli_sql_exception $exception) {

            error_log(
                "Notification Update Error: " .
                $exception->getMessage()
            );

            $_SESSION["notification_error"] =
                "Unable to update notifications. "
                . "Please try again later.";

        } catch (RuntimeException $exception) {
            $_SESSION["notification_error"] = $exception->getMessage();
        }

    }

    // PREVENT DUPLICATE FORM SUBMISSION

    header("Location: " . $redirect);

    exit;

}

/* =========================================
   RETRIEVE CLIENT NOTIFICATIONS
========================================= */

$notifications = [];

$notificationError = "";

$stats = [

    "total" => 0,
    "unread" => 0,
    "read" => 0

];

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
            ON n.booking_id = b.id
            AND b.client_id = n.user_id
         WHERE n.user_id = ?
         ORDER BY n.created_at DESC, n.id DESC"
    );

    $stmt->bind_param("i", $clientId);

    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {

        $notifications[] = $row;

        $stats["total"]++;

        if ((int) $row["is_read"] === 1) {

            $stats["read"]++;

        } else {

            $stats["unread"]++;

        }

    }

    $stmt->close();

} catch (mysqli_sql_exception $exception) {

    error_log(
        "Notification Retrieval Error: " .
        $exception->getMessage()
    );

    $notificationError =
        "Unable to load notifications. "
        . "Please try again later.";

}

/* =========================================
   FILTER NOTIFICATIONS
========================================= */

$filteredNotifications = array_filter(

    $notifications,

    function ($notification) use ($filter) {

        if ($filter === "unread") {

            return (int) $notification["is_read"] === 0;

        }

        if ($filter === "read") {

            return (int) $notification["is_read"] === 1;

        }

        return true;

    }

);

/* =========================================
   NOTIFICATION TIME FORMAT
========================================= */

function notificationTime($date) {

    $timestamp = strtotime($date);

    if ($timestamp === false) {

        return "Time unavailable";

    }

    $difference = max(0, time() - $timestamp);

    if ($difference < 60) {

        return "Just now";

    }

    if ($difference < 3600) {

        $minutes = floor($difference / 60);

        return $minutes .
            ($minutes === 1.0
                ? " minute ago"
                : " minutes ago");

    }

    if ($difference < 86400) {

        $hours = floor($difference / 3600);

        return $hours .
            ($hours === 1.0
                ? " hour ago"
                : " hours ago");

    }

    if ($difference < 604800) {

        $days = floor($difference / 86400);

        return $days .
            ($days === 1.0
                ? " day ago"
                : " days ago");

    }

    return date("M d, Y • g:i A", $timestamp);

}

/* =========================================
   NOTIFICATION ICON AND COLOR
========================================= */

function notificationAppearance($title) {

    $title = strtolower($title);

    if (
        str_contains($title, "declined") ||
        str_contains($title, "rejected")
    ) {

        return [
            "icon" => "circle-x",
            "type" => "declined"
        ];

    }

    if (
        str_contains($title, "cancelled") ||
        str_contains($title, "canceled")
    ) {

        return [
            "icon" => "calendar-x",
            "type" => "cancelled"
        ];

    }

    if (str_contains($title, "completed")) {

        return [
            "icon" => "circle-check",
            "type" => "completed"
        ];

    }

    if (
        str_contains($title, "confirmed") ||
        str_contains($title, "approved")
    ) {

        return [
            "icon" => "calendar-check",
            "type" => "confirmed"
        ];

    }

    if (
        str_contains($title, "pending") ||
        str_contains($title, "submitted") ||
        str_contains($title, "request")
    ) {

        return [
            "icon" => "clock",
            "type" => "pending"
        ];

    }

    return [
        "icon" => "bell",
        "type" => "general"
    ];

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

    <title>Notifications | PBMS Client</title>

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

    <!-- NOTIFICATION DESIGN -->

    <link
        rel="stylesheet"
        href="../assets/css/client-notifications.css?v=2"
    >

</head>

<body class="cd-body">

<div class="cd-layout">

    <!-- SHARED SIDEBAR -->

    <?php require __DIR__ . "/includes/sidebar.php"; ?>

    <!-- MAIN CONTENT -->

    <main class="cd-main cd-inner-page cn-main">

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

            <strong>Notifications</strong>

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

                <h1>Notifications</h1>

                <p>

                    Stay updated with your photography bookings.

                </p>

            </div>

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

            <div class="cn-alert cn-success" role="status">

                <i class="icon icon-circle-check"></i>

                <span><?= e($success) ?></span>

            </div>

        <?php endif; ?>

        <!-- ERROR MESSAGE -->

        <?php if ($error !== ""): ?>

            <div class="cn-alert cn-error" role="alert">

                <i class="icon icon-circle-alert"></i>

                <span><?= e($error) ?></span>

            </div>

        <?php endif; ?>

        <?php if ($notificationError !== ""): ?>

            <div class="cn-alert cn-error" role="alert">

                <i class="icon icon-circle-alert"></i>

                <span><?= e($notificationError) ?></span>

            </div>

        <?php endif; ?>

        <!-- NOTIFICATION STATISTICS -->

        <section class="cn-stats-grid">

            <!-- TOTAL NOTIFICATIONS -->

            <article class="cn-stat-card cn-stat-total">

                <div class="cn-stat-icon">

                    <i class="icon icon-bell"></i>

                </div>

                <div class="cn-stat-info">

                    <span>Total Notifications</span>

                    <strong id="totalNotificationCount">

                        <?= $notificationError === ""
                            ? $stats["total"]
                            : "—" ?>

                    </strong>

                    <small>All your updates</small>

                </div>

            </article>

            <!-- UNREAD NOTIFICATIONS -->

            <article class="cn-stat-card cn-stat-unread">

                <div class="cn-stat-icon">

                    <i class="icon icon-mail"></i>

                </div>

                <div class="cn-stat-info">

                    <span>Unread</span>

                    <strong id="unreadNotificationCount">

                        <?= $notificationError === ""
                            ? $stats["unread"]
                            : "—" ?>

                    </strong>

                    <small>New notifications</small>

                </div>

            </article>

            <!-- READ NOTIFICATIONS -->

            <article class="cn-stat-card cn-stat-read">

                <div class="cn-stat-icon">

                    <i class="icon icon-mail-open"></i>

                </div>

                <div class="cn-stat-info">

                    <span>Read</span>

                    <strong id="readNotificationCount">

                        <?= $notificationError === ""
                            ? $stats["read"]
                            : "—" ?>

                    </strong>

                    <small>Previously viewed</small>

                </div>

            </article>

        </section>

        <!-- NOTIFICATION CENTER -->

        <section class="cd-panel cn-notification-panel">

            <div class="cn-section-heading">

                <div>

                    <h2>Notification Center</h2>

                    <p>Your latest booking updates.</p>

                </div>

                <!-- MARK ALL AS READ -->

                <form
                    method="POST"
                    action="notifications.php?filter=<?= e($filter) ?>"
                    id="markAllReadForm"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($csrfToken) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="mark_all_read"
                    >

                    <button
                        type="submit"
                        class="cn-mark-all-btn"
                        id="markAllReadButton"
                        <?= $stats["unread"] === 0
                            || $notificationError !== ""
                            ? "disabled"
                            : "" ?>
                    >

                        <i class="icon icon-check-check"></i>

                        Mark all as read

                    </button>

                </form>

            </div>

            <!-- NOTIFICATION FILTERS -->

            <div class="cn-filters">

                <a
                    href="notifications.php?filter=all"
                    class="cn-filter-btn <?= $filter === "all" ? "active" : "" ?>"
                    <?= $filter === "all"
                        ? 'aria-current="page"'
                        : "" ?>
                >

                    All

                    <span><?= $stats["total"] ?></span>

                </a>

                <a
                    href="notifications.php?filter=unread"
                    class="cn-filter-btn <?= $filter === "unread" ? "active" : "" ?>"
                    <?= $filter === "unread"
                        ? 'aria-current="page"'
                        : "" ?>
                >

                    Unread

                    <span><?= $stats["unread"] ?></span>

                </a>

                <a
                    href="notifications.php?filter=read"
                    class="cn-filter-btn <?= $filter === "read" ? "active" : "" ?>"
                    <?= $filter === "read"
                        ? 'aria-current="page"'
                        : "" ?>
                >

                    Read

                    <span><?= $stats["read"] ?></span>

                </a>

            </div>

            <?php if ($notificationError !== ""): ?>

                <!-- DATABASE ERROR STATE -->

                <div class="cd-empty-state cn-empty-state">

                    <div class="cd-empty-icon">

                        <i class="icon icon-circle-alert"></i>

                    </div>

                    <h3>Notifications are unavailable.</h3>

                    <p>Please try again later.</p>

                    <a
                        href="notifications.php"
                        class="cd-text-link"
                    >

                        Try Again

                        <i class="icon icon-refresh-cw"></i>

                    </a>

                </div>

            <?php elseif (!empty($filteredNotifications)): ?>

                <!-- NOTIFICATION LIST -->

                <div class="cn-notification-list">

                    <?php foreach ($filteredNotifications as $notification): ?>

                        <?php

                        $appearance = notificationAppearance(
                            $notification["title"]
                        );

                        $isUnread =
                            (int) $notification["is_read"] === 0;

                        ?>

                        <article
                            class="cn-notification-item <?= $isUnread ? "unread" : "read" ?>"
                        >

                            <!-- NOTIFICATION ICON -->

                            <div
                                class="cn-notification-icon cn-type-<?= e($appearance["type"]) ?>"
                            >

                                <i
                                    class="icon icon-<?= e($appearance["icon"]) ?>"
                                ></i>

                            </div>

                            <!-- NOTIFICATION CONTENT -->

                            <div class="cn-notification-content">

                                <div class="cn-notification-heading">

                                    <h3>

                                        <?= e($notification["title"]) ?>

                                    </h3>

                                    <?php if ($isUnread): ?>

                                        <span class="cn-new-label">

                                            New

                                        </span>

                                    <?php endif; ?>

                                <span class="cn-notification-time"
                                        title="<?= e($notification["created_at"]) ?>"
                                    >

                                        <i class="icon icon-clock"></i>

                                        <?= e(
                                            notificationTime(
                                                $notification["created_at"]
                                            )
                                        ) ?>

                                    </span>
                                </div>

                                <p class="cn-message"><?= e(trim($notification["message"])) ?></p>

                                <?php if (!empty($notification["booking_code"])): ?>

                                    <div class="cn-booking-reference">

                                        <i class="icon icon-calendar-days"></i>

                                        <?= e($notification["booking_code"]) ?>

                                    </div>

                                <?php endif; ?>

                                <div class="cn-notification-meta">

                                    

                                    <?php if (!empty($notification["booking_code"])): ?>

                                        <form method="POST" action="notifications.php?filter=<?= e($filter) ?>" class="cn-view-booking-form">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="action" value="view_booking">
                                            <input type="hidden" name="notification_id" value="<?= (int) $notification["id"] ?>">
                                            <button type="submit" class="cn-view-booking" style="border:0;background:transparent;padding:0;font-family:inherit;cursor:pointer;">
                                                View Bookings <i class="icon icon-arrow-right"></i>
                                            </button>
                                        </form>

                                    <?php endif; ?>

                                </div>

                            </div>

                            <!-- NOTIFICATION ACTION -->

                            <div class="cn-notification-actions">

                                <?php if ($isUnread): ?>

                                    <span
                                        class="cn-unread-dot"
                                        aria-label="Unread notification"
                                    ></span>

                                    <form
                                        method="POST"
                                        action="notifications.php?filter=<?= e($filter) ?>"
                                        class="cn-read-form"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($csrfToken) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="mark_read"
                                        >

                                        <input
                                            type="hidden"
                                            name="notification_id"
                                            value="<?= (int) $notification["id"] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="cn-mark-read-btn"
                                            title="Mark as read"
                                            aria-label="Mark notification as read"
                                        >

                                            <i class="icon icon-check"></i>

                                        </button>

                                    </form>

                                <?php else: ?>

                                    <span
                                        class="cn-read-indicator"
                                        title="Already read"
                                    >

                                        <i class="icon icon-check-check"></i>

                                    </span>

                                <?php endif; ?>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

                <!-- NOTIFICATION COUNT -->

                <div class="cn-list-footer">

                    <span>

                        Showing
                        <?= count($filteredNotifications) ?>
                        of
                        <?= $stats["total"] ?>
                        notifications

                    </span>

                </div>

            <?php else: ?>

                <!-- EMPTY NOTIFICATION STATE -->

                <div class="cd-empty-state cn-empty-state">

                    <div class="cd-empty-icon">

                        <i class="icon icon-bell-off"></i>

                    </div>

                    <?php if ($filter === "unread"): ?>

                        <h3>You're all caught up!</h3>

                        <p>

                            You have no unread notifications.

                        </p>

                    <?php elseif ($filter === "read"): ?>

                        <h3>No read notifications yet.</h3>

                        <p>

                            Notifications you mark as read
                            will appear here.

                        </p>

                    <?php else: ?>

                        <h3>No notifications yet.</h3>

                        <p>

                            Your booking updates and important
                            announcements will appear here.

                        </p>

                    <?php endif; ?>

                    <?php if ($filter !== "all"): ?>

                        <a
                            href="notifications.php"
                            class="cd-secondary-btn"
                        >

                            View All Notifications

                        </a>

                    <?php else: ?>

                        <a
                            href="my_bookings.php"
                            class="cd-secondary-btn"
                        >

                            View My Bookings

                            <i class="icon icon-arrow-right"></i>

                        </a>

                    <?php endif; ?>

                </div>

            <?php endif; ?>

        </section>

        <!-- NOTIFICATION REMINDER -->

        <section class="cn-reminder">

            <div class="cn-reminder-icon">

                <i class="icon icon-info"></i>

            </div>

            <div>

                <h3>Stay Updated</h3>

                <p>

                    Check your notifications regularly for
                    important updates about your photography
                    booking requests and scheduled sessions.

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

<!-- SHARED DASHBOARD FUNCTIONALITY -->

<script src="../assets/js/client-dashboard.js?v=1"></script>

<!-- NOTIFICATION FUNCTIONALITY -->

<script src="../assets/js/client-notifications.js?v=1"></script>

</body>
</html>