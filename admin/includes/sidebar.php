<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . "/../../config/db.php";

$currentAdminPage = basename($_SERVER["SCRIPT_NAME"]);
$sidebarAdminId = (int)$_SESSION["user_id"];
$adminUnreadCount = null;

// Count unread notifications belonging to this admin
try {
    $sidebarStmt = $conn->prepare(
        "SELECT COUNT(*) AS total
         FROM notifications
         WHERE user_id = ? AND is_read = 0"
    );

    $sidebarStmt->bind_param("i", $sidebarAdminId);
    $sidebarStmt->execute();

    $sidebarResult = $sidebarStmt->get_result()->fetch_assoc();
    $adminUnreadCount = (int)($sidebarResult["total"] ?? 0);

    $sidebarStmt->close();
} catch (Throwable $error) {
    error_log("Admin notification count error: " . $error->getMessage());
}

// Sidebar navigation
$adminSidebarNavigation = [
    ["dashboard.php", "layout-dashboard", "Dashboard"],
    ["bookings.php", "calendar-check", "Bookings"],
    ["packages.php", "package", "Packages"],
    ["users.php", "users", "Users"],
    ["booking_logs.php", "history", "Booking Logs"],
    ["gallery.php", "images", "Gallery"],
    ["calendar.php", "calendar-days", "Calendar"],
    ["reports.php", "chart-no-axes-column", "Reports"],
    ["notifications.php", "bell", "Notifications"]
];

$sidebarEscape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
};
?>

<style>
.admin-notification-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 22px;
    height: 22px;
    padding: 0 6px;
    margin-left: auto;
    border-radius: 20px;
    background: #eadcf9;
    color: #7549bd;
    font-size: 10px;
    font-weight: 700;
    flex-shrink: 0;
}

.sidebar-nav .nav-link.active .admin-notification-count {
    background: rgba(255, 255, 255, 0.25);
    color: #ffffff;
}

.sidebar-nav .nav-link {
    position: relative;
}

.sidebar-nav {
    min-height: 0;
    overflow-y: auto;
}
</style>

<aside class="sidebar">
    <div class="sidebar-logo">
        <div class="brand-icon">
            <i class="icon icon-camera"></i>
        </div>
        <span>PBMS<span class="brand-dot">.</span></span>
    </div>

    <div class="sidebar-title">WORKSPACE</div>

    <nav class="sidebar-nav">
        <?php foreach ($adminSidebarNavigation as $sidebarNav): ?>
            <a href="<?= $sidebarEscape($sidebarNav[0]) ?>"
               class="nav-link <?= $currentAdminPage === $sidebarNav[0] ? "active" : "" ?>"
               <?= $currentAdminPage === $sidebarNav[0] ? 'aria-current="page"' : "" ?>>

                <i class="icon icon-<?= $sidebarEscape($sidebarNav[1]) ?>"></i>

                <span><?= $sidebarEscape($sidebarNav[2]) ?></span>

                <?php if ($sidebarNav[0] === "notifications.php" && $adminUnreadCount > 0): ?>
                    <span class="admin-notification-count"
                          aria-label="<?= $adminUnreadCount ?> unread notifications">
                        <?= $adminUnreadCount > 99 ? "99+" : $adminUnreadCount ?>
                    </span>
                <?php endif; ?>

            </a>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-bottom">
        <a href="../logout.php" class="nav-link logout">
            <i class="icon icon-log-out"></i>
            <span>Logout</span>
        </a>
    </div>
</aside>