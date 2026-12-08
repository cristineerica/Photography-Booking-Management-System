<?php
session_start();
require_once __DIR__ . "/../config/db.php";
date_default_timezone_set("Asia/Manila");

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

$clientId = (int) $_SESSION["user_id"];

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

$clientName = $user["first_name"];
$fullName = trim($user["first_name"] . " " . $user["last_name"]);
$initial = mb_strtoupper(mb_substr($clientName, 0, 1));

/* RESOLVE IMAGE PATH */
function galleryImage($imagePath) {
    $path = trim((string)$imagePath);
    if ($path === "") return "";

    $path = str_replace("\\", "/", $path);
    $path = preg_replace('#^(\.\./)+#', '', $path);
    $path = ltrim($path, "/");

    if (strpos($path, "pbms_v2/") === 0) {
        $path = substr($path, strlen("pbms_v2/"));
    }

    if (strpos($path, "..") !== false ||
        strpos($path, ":") !== false) {
        return "";
    }

    $possiblePaths = [
        $path,
        "uploads/gallery/" . basename($path),
        "uploads/" . basename($path),
        "assets/images/gallery/" . basename($path),
        "assets/images/" . basename($path)
    ];

    $root = realpath(__DIR__ . "/..");
    if ($root === false) return "";

    $allowedExtensions = [
        "jpg", "jpeg", "png", "webp", "gif", "avif"
    ];

    foreach ($possiblePaths as $possiblePath) {
        $absolutePath = realpath($root . "/" . $possiblePath);
        if ($absolutePath === false) continue;

        $extension = strtolower(
            pathinfo($absolutePath, PATHINFO_EXTENSION)
        );

        if (
            strpos($absolutePath, $root . DIRECTORY_SEPARATOR) === 0 &&
            is_file($absolutePath) &&
            in_array($extension, $allowedExtensions, true)
        ) {
            return "../" . implode(
                "/",
                array_map("rawurlencode", explode("/", $possiblePath))
            );
        }
    }

    return "";
}

/* DEFAULT VALUES */
$albums = [];
$photos = [];
$galleryError = "";
$selectedAlbum = null;
$albumRequested = isset($_GET["album"]);
$albumKey = is_string($_GET["album"] ?? null)
    ? $_GET["album"] : "";

/* RETRIEVE AND GROUP GALLERY PHOTOS */
try {
    $result = $conn->query(
        "SELECT g.id, g.title, g.description,
                g.image_path, g.package_id,
                p.package_name, g.created_at
         FROM gallery g
         LEFT JOIN packages p ON g.package_id = p.id
         WHERE g.package_id IS NULL
            OR p.status = 'active'
         ORDER BY g.created_at DESC, g.id DESC"
    );

    while ($row = $result->fetch_assoc()) {
        $key = $row["package_id"] === null
            ? "general"
            : (string)$row["package_id"];

        $name = $row["package_name"]
            ?? "General Photography";

        $row["image_url"] = galleryImage($row["image_path"]);

        if (!isset($albums[$key])) {
            $albums[$key] = [
                "key" => $key,
                "name" => $name,
                "cover" => "",
                "photos" => []
            ];
        }

        if ($albums[$key]["cover"] === "" &&
            $row["image_url"] !== "") {
            $albums[$key]["cover"] = $row["image_url"];
        }

        $albums[$key]["photos"][] = $row;
    }

    /* ARRANGE ALBUMS ALPHABETICALLY */
    uasort($albums, function ($a, $b) {
        return strcasecmp($a["name"], $b["name"]);
    });

    /* OPEN SELECTED ALBUM */
    if ($albumRequested) {
        if (isset($albums[$albumKey])) {
            $selectedAlbum = $albums[$albumKey];
            $photos = $selectedAlbum["photos"];
        } else {
            $galleryError = "This photography album is unavailable.";
        }
    }

} catch (mysqli_sql_exception $exception) {
    error_log("Client Gallery Error: " . $exception->getMessage());
    $galleryError = "Unable to load the gallery. Please try again later.";
}

$itemCount = $selectedAlbum !== null
    ? count($photos)
    : count($albums);

$countLabel = $selectedAlbum !== null
    ? ($itemCount === 1 ? "photo" : "photos")
    : ($itemCount === 1 ? "album" : "albums");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gallery | PBMS Client</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/lucide-static@latest/font/lucide.css">

    <link rel="stylesheet" href="../assets/css/client-dashboard.css?v=2">
    <link rel="stylesheet" href="../assets/css/client-gallery.css?v=2">
</head>
<body class="cd-body">

<div class="cd-layout">

    <?php require __DIR__ . "/includes/sidebar.php"; ?>

    <main class="cd-main cd-inner-page cg-main">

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

            <strong>Photography Gallery</strong>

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
                <h1>Photography Gallery</h1>
                <p>Explore our work and find inspiration for your next session.</p>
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

        <!-- GALLERY SECTION -->
        <section class="cg-section">

            <?php if ($albumRequested): ?>
                <div class="cg-album-navigation">
                    <a href="gallery.php" class="cg-back-btn">
                        <i class="icon icon-arrow-left"></i>
                        Back to Albums
                    </a>
                </div>
            <?php endif; ?>

            <div class="cg-section-heading">
                <div>
                    <h2>
                        <?= $selectedAlbum !== null
                            ? e($selectedAlbum["name"])
                            : "Photography Albums" ?>
                    </h2>

                    <p>
                        <?= $selectedAlbum !== null
                            ? "Explore the photographs in this collection."
                            : "Choose a photography category to explore our work." ?>
                    </p>
                </div>

                <?php if ($galleryError === ""): ?>
                    <div class="cg-photo-count">
                        <i class="icon icon-images"></i>
                        <span id="galleryCount">
                            <?= $itemCount ?> <?= e($countLabel) ?>
                        </span>
                    </div>
                <?php endif; ?>
            </div>

            <!-- ERROR STATE -->
            <?php if ($galleryError !== ""): ?>

                <div class="cd-panel cg-empty-panel">
                    <div class="cd-empty-state">
                        <div class="cd-empty-icon">
                            <i class="icon icon-circle-alert"></i>
                        </div>
                        <h3>Gallery unavailable.</h3>
                        <p><?= e($galleryError) ?></p>
                        <a href="gallery.php" class="cd-text-link">
                            View Albums
                            <i class="icon icon-arrow-right"></i>
                        </a>
                    </div>
                </div>

            <!-- ALBUM LIST -->
            <?php elseif (!$albumRequested && !empty($albums)): ?>

                <div class="cg-grid cg-album-grid" id="albumGrid">

                    <?php foreach ($albums as $album): ?>
                        <?php
                        $albumUrl = "gallery.php?album=" .
                            rawurlencode($album["key"]);

                        $photoCount = count($album["photos"]);
                        ?>

                        <article class="cg-card cg-album-card">

                            <!-- ALBUM COVER -->
                            <div class="cg-image-wrapper">
                                <a href="<?= e($albumUrl) ?>"
                                   class="cg-album-image"
                                   aria-label="Open <?= e($album["name"]) ?>">

                                    <?php if ($album["cover"] !== ""): ?>

                                        <img src="<?= e($album["cover"]) ?>"
                                             alt="<?= e($album["name"]) ?>"
                                             class="cg-image"
                                             loading="lazy">

                                    <?php else: ?>

                                        <div class="cg-image-placeholder">
                                            <i class="icon icon-images"></i>
                                            <span>Photography Album</span>
                                        </div>

                                    <?php endif; ?>

                                    <span class="cg-album-count">
                                        <i class="icon icon-images"></i>
                                        <?= $photoCount ?>
                                        <?= $photoCount === 1 ? "photo" : "photos" ?>
                                    </span>
                                </a>
                            </div>

                            <!-- ALBUM INFORMATION -->
                            <div class="cg-card-content">

                                <span class="cg-category">
                                    <i class="icon icon-folder"></i>
                                    Photography Collection
                                </span>

                                <h3 class="cg-photo-title">
                                    <?= e($album["name"]) ?>
                                </h3>

                                <p class="cg-description">
                                    Explore our <?= e($album["name"]) ?> photographs.
                                </p>

                                <a href="<?= e($albumUrl) ?>"
                                   class="cg-album-btn">
                                    <i class="icon icon-folder-open"></i>
                                    View Album
                                    <i class="icon icon-arrow-right"></i>
                                </a>
                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <!-- PHOTOS INSIDE SELECTED ALBUM -->
            <?php elseif ($selectedAlbum !== null && !empty($photos)): ?>

                <div class="cg-grid" id="galleryGrid">

                    <?php foreach ($photos as $photo): ?>
                        <?php
                        $image = $photo["image_url"];
                        $title = trim($photo["title"] ?? "")
                            ?: "Photography Sample";
                        $description = trim($photo["description"] ?? "");
                        $category = $selectedAlbum["name"];
                        ?>

                        <article class="cg-card"
                                 data-category="<?= e($selectedAlbum["key"]) ?>">

                            <div class="cg-image-wrapper">

                                <?php if ($image !== ""): ?>

                                    <button type="button"
                                            class="cg-image-button"
                                            data-image="<?= e($image) ?>"
                                            data-title="<?= e($title) ?>"
                                            data-description="<?= e($description) ?>"
                                            data-category-name="<?= e($category) ?>"
                                            aria-label="View <?= e($title) ?>">

                                        <img src="<?= e($image) ?>"
                                             alt="<?= e($title) ?>"
                                             class="cg-image"
                                             loading="lazy">

                                        <span class="cg-image-overlay">
                                            <i class="icon icon-maximize-2"></i>
                                            View Photo
                                        </span>

                                    </button>

                                <?php else: ?>

                                    <div class="cg-image-placeholder">
                                        <i class="icon icon-image-off"></i>
                                        <span>Image unavailable</span>
                                    </div>

                                <?php endif; ?>

                            </div>

                            <div class="cg-card-content">
                                <span class="cg-category">
                                    <i class="icon icon-camera"></i>
                                    <?= e($category) ?>
                                </span>

                                <h3 class="cg-photo-title">
                                    <?= e($title) ?>
                                </h3>

                                <?php if ($description !== ""): ?>
                                    <p class="cg-description">
                                        <?= e($description) ?>
                                    </p>
                                <?php endif; ?>
                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <!-- EMPTY GALLERY -->
            <?php else: ?>

                <div class="cd-panel cg-empty-panel">
                    <div class="cd-empty-state">
                        <div class="cd-empty-icon">
                            <i class="icon icon-images"></i>
                        </div>

                        <h3>No photography albums available yet.</h3>
                        <p>Albums will appear once photos are uploaded by our administrator.</p>

                        <a href="packages.php" class="cd-text-link">
                            Explore Packages
                            <i class="icon icon-arrow-right"></i>
                        </a>
                    </div>
                </div>

            <?php endif; ?>

        </section>

        <!-- BOOKING CALL TO ACTION -->
        <section class="cg-cta">
            <div class="cg-cta-info">
                <div class="cg-cta-icon">
                    <i class="icon icon-camera"></i>
                </div>
                <div>
                    <h3>Let's create your own memories.</h3>
                    <p>Inspired by our work? Book your photography session today.</p>
                </div>
            </div>

            <a href="book.php" class="cg-book-btn">
                <i class="icon icon-calendar-plus"></i>
                Book a Session
                <i class="icon icon-arrow-right"></i>
            </a>
        </section>

        <!-- FOOTER -->
        <footer class="cd-footer">
            <p>
                &copy; <?= date("Y") ?> PBMS.
                Photography Booking Management System.
            </p>
            <span>Every moment tells a story.</span>
        </footer>

    </main>
</div>

<!-- PHOTO VIEWER MODAL -->
<dialog class="cg-modal"
        id="galleryModal"
        aria-labelledby="modalTitle">

    <div class="cg-modal-content">

        <button type="button"
                class="cg-modal-close"
                id="closeGalleryModal"
                aria-label="Close photo viewer">
            <i class="icon icon-x"></i>
        </button>

        <div class="cg-modal-image-wrapper">
            <img id="modalImage"
                 alt=""
                 class="cg-modal-image">
        </div>

        <div class="cg-modal-info">
            <span id="modalCategory" class="cg-category"></span>
            <h2 id="modalTitle"></h2>
            <p id="modalDescription"></p>
        </div>

        <div class="cg-modal-navigation">
            <button type="button"
                    class="cg-modal-nav-btn"
                    id="previousPhoto">
                <i class="icon icon-chevron-left"></i>
                Previous
            </button>

            <span id="modalPhotoCount" aria-live="polite"></span>

            <button type="button"
                    class="cg-modal-nav-btn"
                    id="nextPhoto">
                Next
                <i class="icon icon-chevron-right"></i>
            </button>
        </div>

    </div>
</dialog>

<script src="../assets/js/client-dashboard.js?v=1"></script>
<script src="../assets/js/client-gallery.js?v=2"></script>

</body>
</html>