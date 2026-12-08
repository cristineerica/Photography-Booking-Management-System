<?php
session_start();
require_once __DIR__ . "/../config/db.php";
date_default_timezone_set("Asia/Manila");

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

/* CLIENT SESSION */
$isClientLoggedIn = isset($_SESSION["user_id"]) &&
    ($_SESSION["role"] ?? "") === "client";

$clientName = $isClientLoggedIn
    ? ($_SESSION["first_name"] ?? "Client")
    : "";

/* FETCH ACTIVE PACKAGES */
$packages = [];
$priceDetails = [];
$packageError = false;

try {
    $packageResult = $conn->query("
        SELECT id, package_name, description, price, image_path
        FROM packages
        WHERE status = 'active'
        ORDER BY id DESC
        LIMIT 3
    ");

    if (!$packageResult) {
        throw new RuntimeException("Unable to load packages.");
    }

    $packages = $packageResult->fetch_all(MYSQLI_ASSOC);

    /* FETCH PRICING DETAILS */
    $detailsResult = $conn->query("
        SELECT d.package_id, d.item_name, d.amount
        FROM package_price_details d
        INNER JOIN packages p ON p.id = d.package_id
        WHERE p.status = 'active'
        ORDER BY d.id ASC
    ");

    if (!$detailsResult) {
        throw new RuntimeException("Unable to load pricing details.");
    }

    while ($detail = $detailsResult->fetch_assoc()) {
        $priceDetails[(int)$detail["package_id"]][] = $detail;
    }

} catch (Exception $exception) {
    error_log("Homepage Packages: " . $exception->getMessage());
    $packageError = true;
}

/* FETCH GALLERY PHOTOS */
$gallery = [];

try {
    $galleryResult = $conn->query("
        SELECT g.id, g.title, g.description, g.image_path,
               g.package_id, p.package_name
        FROM gallery g
        LEFT JOIN packages p ON g.package_id = p.id
        WHERE g.package_id IS NULL OR p.status = 'active'
        ORDER BY g.created_at DESC, g.id DESC
        LIMIT 6
    ");

    if ($galleryResult) {
        $gallery = $galleryResult->fetch_all(MYSQLI_ASSOC);
    }
} catch (Exception $exception) {
    error_log("Homepage Gallery: " . $exception->getMessage());
}

/* IMAGE PATH HELPER */
function imageUrl($path) {
    $path = trim(str_replace("\\", "/", (string)$path));

    if (!preg_match(
        '~^(assets/images/|uploads/gallery/)[a-zA-Z0-9_./-]+\.(jpg|jpeg|png|webp)$~iD',
        $path
    )) {
        return null;
    }

    if (strpos($path, "..") !== false) {
        return null;
    }

    if (!is_file(__DIR__ . "/../" . $path)) {
        return null;
    }

    return "../" . $path;
}

$gallery = array_values(array_filter($gallery, function ($photo) {
    return imageUrl($photo["image_path"]) !== null;
}));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Discover photography packages and book your special moments with PBMS.">
    <title>PBMS | Photography Booking</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/lucide-static@latest/font/lucide.css">
    <link rel="stylesheet" href="../assets/css/client.css?v=1">

    <style>
        /* HOMEPAGE PRICING BREAKDOWN */
        .client-package-card {
            display: flex;
            flex-direction: column;
            min-width: 0;
        }
        .client-package-content {
            display: flex;
            flex-direction: column;
            flex: 1;
            min-width: 0;
        }
        .client-package-image img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            object-position: center;
        }
        .client-package-image {
            background: #eee3fa;
        }
        .home-price-breakdown {
            margin: 16px 0;
            border: 1px solid #e3d5f2;
            border-radius: 10px;
            background: #faf7fd;
            overflow: hidden;
        }
        .home-price-breakdown summary {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 12px;
            background: #f3eafa;
            color: #7549bd;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            list-style: none;
        }
        .home-price-breakdown summary::-webkit-details-marker {
            display: none;
        }
        .home-price-breakdown summary::marker {
            content: "";
        }
        .home-price-breakdown summary span {
            display: flex;
            align-items: center;
            gap: 7px;
        }
        .home-price-breakdown summary:hover {
            background: #eaddf6;
        }
        .home-price-breakdown[open] summary {
            border-bottom: 1px solid #e3d5f2;
        }
        .home-price-breakdown[open] summary > .icon {
            transform: rotate(180deg);
        }
        .home-price-content {
            padding: 12px;
        }
        .home-price-content h4 {
            margin: 0 0 8px;
            color: #302047;
            font-size: 13px;
        }
        .home-price-content p {
            margin: 0 0 10px;
            color: #81748f;
            font-size: 11px;
            line-height: 1.6;
        }
        .home-cost-item {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 10px;
            padding: 10px 0;
            border-bottom: 1px solid #eee5f5;
            font-size: 11px;
            line-height: 1.6;
        }
        .home-cost-item span {
            flex: 1;
            min-width: 0;
            color: #746780;
            overflow-wrap: anywhere;
        }
        .home-cost-item strong {
            flex-shrink: 0;
            color: #593297;
            font-size: 11px;
            font-variant-numeric: tabular-nums;
        }
        .home-price-total {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 12px;
            padding: 12px;
            background: #eee3fa;
            border-radius: 8px;
            color: #593297;
            font-size: 12px;
            font-weight: 700;
        }
        .home-price-total strong {
            color: #7549bd;
            font-size: 15px;
        }
        .client-package-meta {
            margin-top: auto;
            flex-wrap: wrap;
        }
        .home-advance-notice {
            display: flex;
            align-items: center;
            gap: 7px;
            margin: 12px 0;
            padding: 10px;
            background: #fff9ed;
            border: 1px solid #eadfc9;
            border-radius: 7px;
            color: #8c672c;
            font-size: 11px;
            line-height: 1.6;
        }
        .home-advance-notice .icon {
            font-size: 16px;
            flex-shrink: 0;
        }
        .home-booking-guidelines {
            display: flex;
            align-items: flex-start;
            gap: 14px;
            margin-top: 28px;
            padding: 20px;
            background: #f3eafa;
            border: 1px solid #e3d5f2;
            border-radius: 12px;
        }
        .home-guideline-icon {
            display: grid;
            place-items: center;
            width: 44px;
            height: 44px;
            flex-shrink: 0;
            border-radius: 10px;
            background: #e5d5f6;
            color: #7549bd;
            font-size: 22px;
        }
        .home-booking-guidelines h3 {
            margin: 0 0 8px;
            color: #593297;
            font-size: 15px;
        }
        .home-booking-guidelines p {
            margin: 0 0 5px;
            color: #746780;
            font-size: 12px;
            line-height: 1.7;
        }
        .home-price-breakdown summary:focus-visible {
            outline: 3px solid #9566cf;
            outline-offset: -3px;
        }
        @media (max-width: 600px) {
            .home-booking-guidelines {
                padding: 15px;
                gap: 10px;
            }
            .home-guideline-icon {
                width: 36px;
                height: 36px;
                font-size: 18px;
            }
        }
    </style>
</head>

<body class="client-body">

<!-- NAVIGATION BAR -->
<header class="client-header">
    <div class="client-navbar">
        <a href="index.php" class="client-brand">
            <div class="client-brand-icon">
                <i class="icon icon-camera"></i>
            </div>
            <div class="client-brand-text">
                <strong>PBMS<span>.</span></strong>
                <small>PHOTOGRAPHY</small>
            </div>
        </a>

        <button type="button"
                class="client-menu-toggle"
                id="clientMenuToggle"
                aria-label="Toggle navigation"
                aria-expanded="false"
                aria-controls="clientNavigation">
            <i class="icon icon-menu"></i>
        </button>

        <nav class="client-navigation" id="clientNavigation">
            <a href="#home" class="client-nav-link active">Home</a>
            <a href="#packages" class="client-nav-link">Packages</a>
            <a href="#gallery" class="client-nav-link">Gallery</a>
            <a href="#how-it-works" class="client-nav-link">How It Works</a>

            <?php if ($isClientLoggedIn): ?>
                <a href="dashboard.php" class="client-nav-link">Dashboard</a>
                <a href="my_bookings.php" class="client-nav-link">My Bookings</a>
                <a href="notifications.php"
                   class="client-notification-btn"
                   aria-label="Notifications">
                    <i class="icon icon-bell"></i>
                </a>
                <a href="profile.php" class="client-account-btn">
                    <i class="icon icon-user-round"></i>
                    <?= e($clientName) ?>
                </a>
            <?php else: ?>
                <div class="client-auth-links">
                    <a href="../login.php" class="client-login-btn">Login</a>
                    <a href="../register.php" class="client-register-btn">Register</a>
                </div>
            <?php endif; ?>
        </nav>
    </div>
</header>

<main>
    <!-- HERO SECTION -->
    <section class="client-hero" id="home">
        <div class="client-container">
            <div class="client-hero-content">
                <span class="client-hero-tag">
                    <i class="icon icon-camera"></i>
                    YOUR MOMENTS. OUR LENS.
                </span>

                <h1>
                    Turning moments into
                    <span>timeless memories.</span>
                </h1>

                <p>
                    Every moment deserves to be remembered.
                    Discover our photography packages and
                    book your next session with ease.
                </p>

                <div class="client-hero-actions">
                    <a href="#packages" class="client-primary-btn">
                        Book a Session
                        <i class="icon icon-arrow-right"></i>
                    </a>
                    <a href="#gallery" class="client-outline-btn">
                        <i class="icon icon-images"></i>
                        Explore Gallery
                    </a>
                </div>

                <div class="client-hero-features">
                    <span>
                        <i class="icon icon-circle-check"></i>
                        Professional Photography
                    </span>
                    <span>
                        <i class="icon icon-circle-check"></i>
                        Easy Online Booking
                    </span>
                </div>
            </div>
        </div>
    </section>

    <!-- BENEFITS SECTION -->
    <section class="client-benefits">
        <div class="client-container">
            <div class="client-benefits-grid">

                <div class="client-benefit-item">
                    <div class="client-benefit-icon">
                        <i class="icon icon-camera"></i>
                    </div>
                    <div>
                        <h3>Quality Photography</h3>
                        <p>Capture every meaningful moment.</p>
                    </div>
                </div>

                <div class="client-benefit-item">
                    <div class="client-benefit-icon">
                        <i class="icon icon-calendar-check"></i>
                    </div>
                    <div>
                        <h3>Easy Scheduling</h3>
                        <p>Choose your preferred available date.</p>
                    </div>
                </div>

                <div class="client-benefit-item">
                    <div class="client-benefit-icon">
                        <i class="icon icon-receipt-text"></i>
                    </div>
                    <div>
                        <h3>Transparent Pricing</h3>
                        <p>Know exactly what your package includes.</p>
                    </div>
                </div>

            </div>
        </div>
    </section>

    <!-- PHOTOGRAPHY PACKAGES -->
    <section class="client-section client-packages-section" id="packages">
        <div class="client-container">

            <div class="client-section-heading">
                <span class="client-section-label">OUR SERVICES</span>
                <h2>Photography Packages</h2>
                <p>Explore our packages, inclusions, and individual service costs.</p>
            </div>

            <?php if ($packageError): ?>

                <div class="client-empty-state">
                    <i class="icon icon-circle-alert"></i>
                    <h3>Packages are temporarily unavailable</h3>
                    <p>Please refresh the page and try again.</p>
                </div>

            <?php elseif (!empty($packages)): ?>

                <div class="client-packages-grid">

                    <?php foreach ($packages as $package): ?>
                        <?php
                        $packageImage = imageUrl($package["image_path"]);
                        $details = $priceDetails[(int)$package["id"]] ?? [];

                        $bookingLink = $isClientLoggedIn
                            ? "book.php?package_id=" . (int)$package["id"]
                            : "../login.php?package_id=" . (int)$package["id"];
                        ?>

                        <article class="client-package-card">

                            <!-- SINGLE COVER PHOTO -->
                            <div class="client-package-image">

                                <?php if ($packageImage): ?>
                                    <img src="<?= e($packageImage) ?>"
                                         alt="<?= e($package["package_name"]) ?>"
                                         loading="lazy">
                                <?php else: ?>
                                    <div class="client-image-placeholder">
                                        <i class="icon icon-camera"></i>
                                        <span>Photography Package</span>
                                    </div>
                                <?php endif; ?>

                                <span class="client-package-badge">
                                    Available Package
                                </span>
                            </div>

                            <!-- PACKAGE DETAILS -->
                            <div class="client-package-content">

                                <h3><?= e($package["package_name"]) ?></h3>

                                <p>
                                    <?= e($package["description"]
                                        ?: "Capture your special moments with us.") ?>
                                </p>

                                <!-- PRICING BREAKDOWN -->
                                <details class="home-price-breakdown">
                                    <summary>
                                        <span>
                                            <i class="icon icon-receipt-text"></i>
                                            View Pricing Details
                                        </span>
                                        <i class="icon icon-chevron-down"></i>
                                    </summary>

                                    <div class="home-price-content">
                                        <h4>What's Included</h4>
                                        <p>See the services and costs included in this package.</p>

                                        <?php if (!empty($details)): ?>

                                            <?php foreach ($details as $detail): ?>
                                                <div class="home-cost-item">
                                                    <span><?= e($detail["item_name"]) ?></span>
                                                    <strong>
                                                        ₱<?= number_format((float)$detail["amount"], 2) ?>
                                                    </strong>
                                                </div>
                                            <?php endforeach; ?>

                                        <?php else: ?>
                                            <p>Detailed pricing inclusions will be available soon.</p>
                                        <?php endif; ?>

                                        <div class="home-price-total">
                                            <span>Total Package Price</span>
                                            <strong>
                                                ₱<?= number_format((float)$package["price"], 2) ?>
                                            </strong>
                                        </div>
                                    </div>
                                </details>

                                <!-- TOTAL PRICE -->
                                <div class="client-package-meta">
                                    <div class="client-package-price">
                                        <small>Total Package Price</small>
                                        <strong>
                                            ₱<?= number_format((float)$package["price"], 2) ?>
                                        </strong>
                                    </div>

                                    <span class="client-package-duration">
                                        <i class="icon icon-calendar-days"></i>
                                        Whole-day booking
                                    </span>
                                </div>

                                <!-- OPTION C BOOKING REMINDER -->
                                <div class="home-advance-notice">
                                    <i class="icon icon-calendar-clock"></i>
                                    Book at least 2 days in advance.
                                    Preparation and reserved dates are unavailable.
                                </div>

                                <a href="<?= e($bookingLink) ?>"
                                   class="client-package-btn">
                                    Book This Package
                                    <i class="icon icon-arrow-right"></i>
                                </a>

                            </div>
                        </article>

                    <?php endforeach; ?>

                </div>

                <div class="client-section-action">
                    <a href="<?= $isClientLoggedIn ? "packages.php" : "../login.php" ?>"
                       class="client-secondary-btn">
                        View All Packages
                        <i class="icon icon-arrow-right"></i>
                    </a>
                </div>

            <?php else: ?>

                <div class="client-empty-state">
                    <i class="icon icon-package-open"></i>
                    <h3>No packages available yet</h3>
                    <p>Our photography packages will be available here soon.</p>
                </div>

            <?php endif; ?>

            <!-- UPDATED OPTION C BOOKING GUIDELINES -->
            <div class="home-booking-guidelines">
                <div class="home-guideline-icon">
                    <i class="icon icon-info"></i>
                </div>

                <div>
                    <h3>Important Booking Guidelines</h3>

                    <p>
                        All photography packages follow a
                        whole-day booking arrangement.
                    </p>

                    <p>
                        Clients must book at least two calendar
                        days before their preferred event date.
                    </p>

                    <p>
                        Only one booking is accommodated
                        per event date.
                    </p>

                    <p>
                        Two days before every reservation are
                        blocked for photography preparation.
                    </p>

                    <p>
                        New bookings must not conflict with
                        existing reservations or their required
                        preparation periods.
                    </p>

                    <p>
                        Pending, confirmed, and completed
                        bookings block conflicting dates.
                    </p>

                    <p>
                        Cancelled and declined bookings release
                        their date restrictions, unless another
                        reservation still blocks those dates.
                    </p>

                    <p>
                        All booking requests are subject
                        to administrator approval.
                    </p>
                </div>
            </div>

        </div>
    </section>

    <!-- HOW IT WORKS -->
    <section class="client-section client-process-section" id="how-it-works">
        <div class="client-container">

            <div class="client-section-heading">
                <span class="client-section-label">SIMPLE BOOKING PROCESS</span>
                <h2>How It Works</h2>
                <p>Book your photography session in three simple steps.</p>
            </div>

            <div class="client-process-grid">

                <div class="client-process-card">
                    <span class="client-step-number">01</span>
                    <div class="client-process-icon">
                        <i class="icon icon-package"></i>
                    </div>
                    <h3>Choose a Package</h3>
                    <p>
                        Browse our photography packages, review the
                        pricing inclusions, and choose the one that
                        suits your occasion.
                    </p>
                </div>

                <div class="client-process-card">
                    <span class="client-step-number">02</span>
                    <div class="client-process-icon">
                        <i class="icon icon-calendar-days"></i>
                    </div>
                    <h3>Set Your Schedule</h3>
                    <p>
                        Choose an available date at least two days
                        in advance. Make sure your schedule does not
                        conflict with existing bookings or preparation
                        periods, then provide your event time and location.
                    </p>
                </div>

                <div class="client-process-card">
                    <span class="client-step-number">03</span>
                    <div class="client-process-icon">
                        <i class="icon icon-circle-check"></i>
                    </div>
                    <h3>Receive Confirmation</h3>
                    <p>
                        Submit your booking request and wait for
                        confirmation from our administrator.
                    </p>
                </div>

            </div>
        </div>
    </section>

    <!-- PHOTOGRAPHY GALLERY -->
    <section class="client-section client-gallery-section" id="gallery">
        <div class="client-container">

            <div class="client-section-heading">
                <span class="client-section-label">OUR PORTFOLIO</span>
                <h2>Moments We Captured</h2>
                <p>
                    Explore a collection of meaningful
                    moments captured through our lens.
                </p>
            </div>

            <?php if (!empty($gallery)): ?>

                <div class="client-gallery-grid">

                    <?php foreach ($gallery as $photo): ?>
                        <?php
                        $photoUrl = imageUrl($photo["image_path"]);
                        $category = $photo["package_name"] ?? "General Photography";
                        ?>

                        <button type="button"
                                class="client-gallery-item"
                                data-image="<?= e($photoUrl) ?>"
                                data-title="<?= e($photo["title"]) ?>"
                                aria-label="View <?= e($photo["title"]) ?>">

                            <img src="<?= e($photoUrl) ?>"
                                 alt="<?= e($photo["title"]) ?>"
                                 loading="lazy">

                            <div class="client-gallery-overlay">
                                <div>
                                    <h3><?= e($photo["title"]) ?></h3>
                                    <p><?= e($category) ?></p>
                                    <p><?= e($photo["description"]) ?></p>
                                </div>
                                <i class="icon icon-expand"></i>
                            </div>

                        </button>

                    <?php endforeach; ?>

                </div>

                <div class="client-section-action">
                    <a href="<?= $isClientLoggedIn ? "gallery.php" : "../login.php" ?>"
                       class="client-secondary-btn">
                        View Full Gallery
                        <i class="icon icon-arrow-right"></i>
                    </a>
                </div>

            <?php else: ?>

                <div class="client-empty-state">
                    <i class="icon icon-images"></i>
                    <h3>Gallery coming soon</h3>
                    <p>Our photography collection will be available here soon.</p>
                </div>

            <?php endif; ?>

        </div>
    </section>

    <!-- CALL TO ACTION -->
    <section class="client-cta-section">
        <div class="client-container">
            <div class="client-cta-content">
                <span>LET'S CAPTURE YOUR STORY</span>
                <h2>Ready to create beautiful memories?</h2>

                <p>
                    Find your photography package, choose an available
                    date, and submit your reservation at least two
                    days in advance.
                </p>

                <a href="#packages" class="client-cta-btn">
                    Book Your Session
                    <i class="icon icon-arrow-right"></i>
                </a>
            </div>
        </div>
    </section>

</main>

<!-- FOOTER -->
<footer class="client-footer">
    <div class="client-container">
        <div class="client-footer-grid">

            <div class="client-footer-about">
                <a href="index.php" class="client-footer-brand">
                    <i class="icon icon-camera"></i>
                    PBMS<span>.</span>
                </a>
                <p>
                    Photography Booking Management System.
                    Making photography reservations simple and convenient.
                </p>
            </div>

            <div class="client-footer-links">
                <h3>Quick Links</h3>
                <a href="#home">Home</a>
                <a href="#packages">Photography Packages</a>
                <a href="#gallery">Gallery</a>
                <a href="#how-it-works">How It Works</a>
            </div>

            <div class="client-footer-links">
                <h3>My Account</h3>

                <?php if ($isClientLoggedIn): ?>
                    <a href="dashboard.php">Dashboard</a>
                    <a href="my_bookings.php">My Bookings</a>
                    <a href="notifications.php">Notifications</a>
                    <a href="profile.php">My Profile</a>
                <?php else: ?>
                    <a href="../login.php">Login</a>
                    <a href="../register.php">Create Account</a>
                <?php endif; ?>
            </div>

            <div class="client-footer-links">
                <h3>Administration</h3>
                <a href="../login.php">
                    <i class="icon icon-lock-keyhole"></i>
                    Admin Login
                </a>
            </div>

        </div>

        <div class="client-footer-bottom">
            <p>&copy; <?= date("Y") ?> PBMS. All rights reserved.</p>
            <p>Photography Booking Management System</p>
        </div>
    </div>
</footer>

<!-- GALLERY IMAGE PREVIEW -->
<div class="client-lightbox" id="clientLightbox" hidden>

    <div class="client-lightbox-overlay"
         id="clientLightboxOverlay"></div>

    <div class="client-lightbox-content"
         role="dialog"
         aria-modal="true"
         aria-labelledby="clientLightboxTitle">

        <button type="button"
                class="client-lightbox-close"
                id="clientLightboxClose"
                aria-label="Close image preview">
            <i class="icon icon-x"></i>
        </button>

        <img id="clientLightboxImage" alt="">
        <h3 id="clientLightboxTitle"></h3>
    </div>
</div>

<!-- BACK TO TOP -->
<button type="button"
        class="client-back-to-top"
        id="clientBackToTop"
        aria-label="Back to top"
        hidden>
    <i class="icon icon-arrow-up"></i>
</button>

<script src="../assets/js/client.js?v=1"></script>
</body>
</html>