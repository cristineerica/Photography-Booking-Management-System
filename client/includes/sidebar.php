<?php
$currentPage = basename($_SERVER["SCRIPT_NAME"]);

// COUNT UNREAD CLIENT NOTIFICATIONS
$sidebarUnreadCount = 0;

if (
    isset($conn, $_SESSION["user_id"]) &&
    ($_SESSION["role"] ?? "") === "client"
) {
    try {
        $sidebarClientId = (int) $_SESSION["user_id"];

        $sidebarStmt = $conn->prepare(
            "SELECT COUNT(*) AS unread_count
             FROM notifications
             WHERE user_id = ?
             AND is_read = 0"
        );

        $sidebarStmt->bind_param("i", $sidebarClientId);
        $sidebarStmt->execute();

        $sidebarResult = $sidebarStmt->get_result()->fetch_assoc();

        $sidebarUnreadCount = (int) ($sidebarResult["unread_count"] ?? 0);

        $sidebarStmt->close();

    } catch (Throwable $exception) {
        error_log(
            "Sidebar Notification Error: " .
            $exception->getMessage()
        );
    }
}

// SIDEBAR NAVIGATION
$navigation = [
    [
        "page" => "dashboard.php",
        "icon" => "layout-dashboard",
        "label" => "Dashboard"
    ],
    [
        "page" => "packages.php",
        "icon" => "package",
        "label" => "Packages"
    ],
    [
        "page" => "gallery.php",
        "icon" => "images",
        "label" => "Gallery"
    ],
    [
        "page" => "book.php",
        "icon" => "calendar-plus",
        "label" => "Book a Session"
    ],
    [
        "page" => "my_bookings.php",
        "icon" => "calendar-days",
        "label" => "My Bookings"
    ],
    [
        "page" => "notifications.php",
        "icon" => "bell",
        "label" => "Notifications"
    ],
    [
        "page" => "profile.php",
        "icon" => "user-round",
        "label" => "My Profile"
    ]
];
?>

<style>
/* UNREAD NOTIFICATION COUNTER */
.cd-sidebar .cd-notification-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    margin-left: auto;
    min-width: 24px;
    height: 24px;
    padding: 0 7px;
    box-sizing: border-box;
    border-radius: 20px;
    background: #8050bf;
    color: #ffffff;
    font-size: 11px;
    font-weight: 700;
    line-height: 1;
    font-variant-numeric: tabular-nums;
}

/* ACTIVE NOTIFICATION MENU */
.cd-sidebar .cd-nav-link.active .cd-notification-count {
    background: #ffffff;
    color: #7549bd;
}

/* NOTIFICATION HOVER */
.cd-sidebar .cd-nav-link:not(.active):hover .cd-notification-count {
    background: #6939a9;
    color: #ffffff;
}
</style>

<!-- MOBILE SIDEBAR OVERLAY -->
<div
    class="cd-sidebar-overlay"
    id="sidebarOverlay"
    hidden
></div>

<!-- SHARED CLIENT SIDEBAR -->
<aside class="cd-sidebar" id="clientSidebar">

    <a href="dashboard.php" class="cd-brand">

        <div class="cd-brand-icon">
            <i class="icon icon-camera"></i>
        </div>

        <div class="cd-brand-text">
            <strong>PBMS<span>.</span></strong>
            <small>PHOTOGRAPHY</small>
        </div>

    </a>

    <div class="cd-sidebar-label">
        MY WORKSPACE
    </div>

    <nav class="cd-navigation">

        <?php foreach ($navigation as $item): ?>

            <?php
            $isActive = $currentPage === $item["page"];
            ?>

            <a
                href="<?= htmlspecialchars($item["page"], ENT_QUOTES, "UTF-8") ?>"
                class="cd-nav-link<?= $isActive ? ' active' : '' ?>"
                <?= $isActive ? 'aria-current="page"' : '' ?>
            >

                <i class="icon icon-<?= htmlspecialchars($item["icon"], ENT_QUOTES, "UTF-8") ?>"></i>

                <span>
                    <?= htmlspecialchars($item["label"], ENT_QUOTES, "UTF-8") ?>
                </span>

                <!-- UNREAD NOTIFICATION BADGE -->
                <?php if (
                    $item["page"] === "notifications.php" &&
                    $sidebarUnreadCount > 0
                ): ?>

                    <span
                        class="cd-notification-count"
                        title="<?= $sidebarUnreadCount ?> unread notifications"
                        aria-label="<?= $sidebarUnreadCount ?> unread notifications"
                    >
                        <?= $sidebarUnreadCount > 99
                            ? "99+"
                            : $sidebarUnreadCount ?>
                    </span>

                <?php endif; ?>

            </a>

        <?php endforeach; ?>

    </nav>

    <!-- SIDEBAR BOTTOM -->
    <div class="cd-sidebar-bottom">

        <a href="index.php"
           class="cd-nav-link">

            <i class="icon icon-globe"></i>

            <span>Visit Homepage</span>

            <i class="icon icon-arrow-up-right cd-external-icon"></i>

        </a>

        <a href="../logout.php"
           class="cd-nav-link cd-logout"
           id="clientLogout">

            <i class="icon icon-log-out"></i>

            <span>Logout</span>

        </a>

    </div>

</aside>