<?php
session_start();
require_once __DIR__ . "/../config/db.php";
date_default_timezone_set("Asia/Manila");
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* PROTECT CLIENT PAGE */
if (!isset($_SESSION["user_id"])) {
    header("Location: ../login.php");
    exit;
}

if (($_SESSION["role"] ?? "") !== "client") {
    header("Location: " . (
        ($_SESSION["role"] ?? "") === "admin"
        ? "../admin/dashboard.php"
        : "../login.php"
    ));
    exit;
}

$clientId = (int)$_SESSION["user_id"];

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

/* VERIFY CLIENT ACCOUNT */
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

/* CLIENT INFORMATION */
$clientName = $user["first_name"];
$fullName = trim($user["first_name"] . " " . $user["last_name"]);
$initial = mb_strtoupper(mb_substr($clientName, 0, 1));

/* RETRIEVE ACTIVE PACKAGES */
$packages = [];
$priceDetails = [];
$packageError = "";

try {
    $result = $conn->query(
        "SELECT id, package_name, description, price, image_path
         FROM packages
         WHERE status = 'active'
         ORDER BY created_at DESC, id DESC"
    );

    while ($row = $result->fetch_assoc()) {
        $packages[] = $row;
    }

    /* RETRIEVE PRICING BREAKDOWN */
    $detailsResult = $conn->query(
        "SELECT d.package_id, d.item_name, d.amount
         FROM package_price_details d
         INNER JOIN packages p ON p.id = d.package_id
         WHERE p.status = 'active'
         ORDER BY d.id ASC"
    );

    while ($detail = $detailsResult->fetch_assoc()) {
        $priceDetails[(int)$detail["package_id"]][] = $detail;
    }

} catch (mysqli_sql_exception $exception) {
    error_log("Client Packages Error: " . $exception->getMessage());
    $packageError = "Unable to load photography packages. Please try again later.";
}

/* RESOLVE SINGLE PACKAGE COVER */
function packageImage($imagePath) {
    $path = trim((string)$imagePath);

    if ($path === "") return "";

    $path = str_replace("\\", "/", $path);
    $path = preg_replace('#^(\.\./)+#', '', $path);
    $path = ltrim($path, "/");

    if (strpos($path, "pbms_v2/") === 0) {
        $path = substr($path, strlen("pbms_v2/"));
    }

    if (!preg_match('/\.(jpg|jpeg|png|webp)$/iD', $path)) {
        return "";
    }

    if (strpos($path, "..") !== false ||
        strpos($path, ":") !== false) {
        return "";
    }

    $possiblePaths = [
        $path,
        "uploads/packages/" . basename($path),
        "uploads/" . basename($path),
        "assets/images/packages/" . basename($path),
        "assets/images/" . basename($path)
    ];

    $root = realpath(__DIR__ . "/..");

    if ($root === false) return "";

    foreach ($possiblePaths as $possiblePath) {
        $absolutePath = realpath($root . "/" . $possiblePath);

        if ($absolutePath !== false &&
            strpos($absolutePath, $root . DIRECTORY_SEPARATOR) === 0 &&
            is_file($absolutePath)) {

            return "../" . implode(
                "/",
                array_map("rawurlencode", explode("/", $possiblePath))
            );
        }
    }

    return "";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Packages | PBMS Client</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/lucide-static@latest/font/lucide.css">

    <link rel="stylesheet" href="../assets/css/client-dashboard.css?v=2">
    <link rel="stylesheet" href="../assets/css/client-packages.css?v=5">
</head>

<body class="cd-body">
<div class="cd-layout">

    <?php require __DIR__ . "/includes/sidebar.php"; ?>

    <main class="cd-main cd-inner-page cp-main">

        <!-- MOBILE HEADER -->
        <div class="cd-mobile-header">
            <button type="button"
                    id="sidebarToggle"
                    class="cd-menu-toggle"
                    aria-label="Toggle sidebar"
                    aria-controls="clientSidebar"
                    aria-expanded="false">
                <i class="icon icon-menu"></i>
            </button>

            <strong>Photography Packages</strong>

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

                <h1>Photography Packages</h1>
                <p>Find the perfect package for your special moments.</p>
            </div>

            <div class="cd-welcome-account">
                <div class="cd-account-info">
                    <div class="cd-avatar">
                        <?= e($initial) ?>
                    </div>

                    <div>
                        <strong><?= e($fullName) ?></strong>
                        <small>Client Account</small>
                    </div>
                </div>

                <div class="cd-date">
                    <i class="icon icon-calendar-days"></i>
                    <?= date("D, M d, Y") ?>
                </div>
            </div>
        </section>

        <!-- PACKAGES SECTION -->
        <section class="cp-section">

            <div class="cp-section-heading">
                <div>
                    <h2>Available Packages</h2>
                    <p>Choose a photography experience that suits you.</p>
                </div>

                <?php if ($packageError === ""): ?>
                    <div class="cp-package-count">
                        <i class="icon icon-package"></i>
                        <?= count($packages) ?>
                        <?= count($packages) === 1 ? "package" : "packages" ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- ERROR STATE -->
            <?php if ($packageError !== ""): ?>

                <div class="cd-panel cp-empty-panel">
                    <div class="cd-empty-state">
                        <div class="cd-empty-icon">
                            <i class="icon icon-circle-alert"></i>
                        </div>

                        <h3>Packages are unavailable.</h3>
                        <p><?= e($packageError) ?></p>

                        <a href="packages.php" class="cd-text-link">
                            Try Again
                            <i class="icon icon-refresh-cw"></i>
                        </a>
                    </div>
                </div>

            <!-- AVAILABLE PACKAGES -->
            <?php elseif (!empty($packages)): ?>

                <div class="cp-grid">

                    <?php foreach ($packages as $package): ?>
                        <?php
                        $image = packageImage($package["image_path"]);
                        $details = $priceDetails[(int)$package["id"]] ?? [];
                        ?>

                        <article class="cp-card">

                            <!-- CLICKABLE SINGLE COVER PHOTO -->
                            <div class="cp-image-wrapper">

                                <?php if ($image !== ""): ?>

                                    <button type="button"
                                            class="cp-image-button"
                                            data-image="<?= e($image) ?>"
                                            data-title="<?= e($package["package_name"]) ?>"
                                            aria-label="View full photo of <?= e($package["package_name"]) ?>">

                                        <img src="<?= e($image) ?>"
                                             alt="<?= e($package["package_name"]) ?>"
                                             class="cp-image"
                                             loading="lazy">

                                        <span class="cp-image-overlay">
                                            <i class="icon icon-maximize-2"></i>
                                            View Full Photo
                                        </span>
                                    </button>

                                <?php else: ?>

                                    <div class="cp-image-placeholder">
                                        <i class="icon icon-camera"></i>
                                        <span>PBMS Photography</span>
                                    </div>

                                <?php endif; ?>

                                <span class="cp-available">
                                    <i class="icon icon-circle-check"></i>
                                    Available Package
                                </span>
                            </div>

                            <!-- PACKAGE DETAILS -->
                            <div class="cp-card-content">

                                <h3 class="cp-package-name">
                                    <?= e($package["package_name"]) ?>
                                </h3>

                                <p class="cp-description">
                                    <?= e(
                                        trim($package["description"] ?? "") !== ""
                                        ? $package["description"]
                                        : "Capture your special moments with our photography services."
                                    ) ?>
                                </p>

                                <!-- WHOLE-DAY BOOKING -->
                                <div class="cp-duration">
                                    <i class="icon icon-calendar-days"></i>
                                    Whole-day booking
                                </div>

                                <!-- PRICING BREAKDOWN -->
                                <details class="cp-price-breakdown">

                                    <summary>
                                        <span>
                                            <i class="icon icon-receipt-text"></i>
                                            View Pricing Details
                                        </span>
                                        <i class="icon icon-chevron-down"></i>
                                    </summary>

                                    <div class="cp-breakdown-content">
                                        <h4>What's Included</h4>

                                        <p class="cp-breakdown-description">
                                            See the services and individual
                                            costs included in this package.
                                        </p>

                                        <?php if (!empty($details)): ?>

                                            <?php foreach ($details as $detail): ?>

                                                <div class="cp-cost-item">
                                                    <span>
                                                        <?= e($detail["item_name"]) ?>
                                                    </span>

                                                    <strong>
                                                        ₱<?= number_format((float)$detail["amount"], 2) ?>
                                                    </strong>
                                                </div>

                                            <?php endforeach; ?>

                                        <?php else: ?>

                                            <p class="cp-breakdown-description">
                                                Detailed pricing inclusions
                                                will be available soon.
                                            </p>

                                        <?php endif; ?>

                                        <div class="cp-breakdown-total">
                                            <span>Total Package Price</span>
                                            <strong>
                                                ₱<?= number_format((float)$package["price"], 2) ?>
                                            </strong>
                                        </div>
                                    </div>
                                </details>

                                <!-- PACKAGE PRICE -->
                                <div class="cp-price-section">
                                    <span>Total Whole-Day Package Price</span>

                                    <strong>
                                        ₱<?= number_format((float)$package["price"], 2) ?>
                                    </strong>
                                </div>

                                <!-- OPTION C BOOKING NOTICE -->
                                <div class="cp-advance-notice">
                                    <i class="icon icon-calendar-clock"></i>
                                    Book at least 2 days in advance.
                                    Reserved dates and preparation periods
                                    are unavailable.
                                </div>

                                <!-- BOOK PACKAGE -->
                                <a href="book.php?package_id=<?= (int)$package["id"] ?>"
                                   class="cp-book-btn">

                                    <i class="icon icon-calendar-plus"></i>
                                    Book Package
                                    <i class="icon icon-arrow-right"></i>

                                </a>
                            </div>
                        </article>

                    <?php endforeach; ?>

                </div>

            <!-- EMPTY STATE -->
            <?php else: ?>

                <div class="cd-panel cp-empty-panel">
                    <div class="cd-empty-state">

                        <div class="cd-empty-icon">
                            <i class="icon icon-package"></i>
                        </div>

                        <h3>No packages available yet.</h3>

                        <p>
                            New photography packages will appear here
                            once available.
                        </p>

                        <a href="dashboard.php" class="cd-text-link">
                            Back to Dashboard
                            <i class="icon icon-arrow-right"></i>
                        </a>
                    </div>
                </div>

            <?php endif; ?>

        </section>

        <!-- UPDATED OPTION C BOOKING GUIDELINES -->
        <section class="cp-reminder">

            <div class="cp-reminder-icon">
                <i class="icon icon-info"></i>
            </div>

            <div>
                <h3>Important Booking Guidelines</h3>

                <p>
                    <strong>Whole-Day Booking:</strong>
                    All photography packages follow a whole-day
                    booking arrangement. Only one booking can
                    be accommodated per event date.
                </p>

                <p>
                    <strong>Advance Booking:</strong>
                    Clients must submit their booking request
                    at least two calendar days before their
                    preferred event date.
                </p>

                <p>
                    <strong>Preparation Period:</strong>
                    Two days before every reservation are
                    blocked for photography preparation.
                    These dates cannot be booked by other clients.
                </p>

                <p>
                    <strong>Schedule Availability:</strong>
                    New bookings must not conflict with existing
                    reservations or their required preparation periods.
                </p>

                <p>
                    <strong>Reserved Dates:</strong>
                    Pending, confirmed, and completed bookings
                    block conflicting event dates.
                </p>

                <p>
                    <strong>Cancelled and Declined Bookings:</strong>
                    These bookings release their date restrictions,
                    unless another reservation still blocks those dates.
                </p>

                <p>
                    <strong>Administrator Approval:</strong>
                    All booking requests are subject to
                    administrator review and confirmation.
                </p>
            </div>
        </section>

        <!-- SHARED FOOTER -->
        <footer class="cd-footer">
            <p>
                &copy; <?= date("Y") ?> PBMS.
                Photography Booking Management System.
            </p>

            <span>Every moment tells a story.</span>
        </footer>

    </main>
</div>

<!-- SINGLE PHOTO VIEWER -->
<dialog class="cp-photo-modal"
        id="packagePhotoModal"
        aria-labelledby="packagePhotoTitle">

    <div class="cp-photo-modal-content">

        <button type="button"
                id="closePackagePhoto"
                class="cp-photo-close"
                aria-label="Close photo viewer">

            <i class="icon icon-x"></i>
        </button>

        <div class="cp-photo-stage">
            <img id="packagePhotoImage"
                 class="cp-full-image"
                 alt="">
        </div>

        <div class="cp-photo-info">
            <span class="cp-photo-label">
                <i class="icon icon-camera"></i>
                Package Cover Photo
            </span>

            <h2 id="packagePhotoTitle"></h2>
            <p>Photography Booking Management System</p>
        </div>

        <div class="cp-photo-footer">
            <button type="button"
                    id="packagePhotoDone"
                    class="cp-photo-done">
                Close Photo
            </button>
        </div>
    </div>
</dialog>

<!-- JAVASCRIPT -->
<script src="../assets/js/client-dashboard.js?v=1"></script>
<script src="../assets/js/client-packages.js?v=4"></script>

</body>
</html>