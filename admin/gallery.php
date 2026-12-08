<?php
session_start();
if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../login.php");
    exit;
}
require_once __DIR__ . "/../config/db.php";
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
date_default_timezone_set("Asia/Manila");

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$adminName = $_SESSION["first_name"] ?? "Admin";
if (empty($_SESSION["gallery_csrf"])) {
    $_SESSION["gallery_csrf"] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION["gallery_csrf"];
$uploadDir = __DIR__ . "/../uploads/gallery/";

/* UPLOAD IMAGE */
function uploadGalleryImage($file, $uploadDir) {
    if (($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException("Please select a valid image.");
    }
    if ($file["size"] <= 0 || $file["size"] > 5 * 1024 * 1024) {
        throw new RuntimeException("Each image must not exceed 5 MB.");
    }
    $allowedTypes = [
        "image/jpeg" => "jpg",
        "image/png" => "png",
        "image/webp" => "webp"
    ];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file["tmp_name"]);
    if (!isset($allowedTypes[$mime]) || @getimagesize($file["tmp_name"]) === false) {
        throw new RuntimeException("Only JPG, PNG and WEBP images are allowed.");
    }
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        throw new RuntimeException("Unable to create upload directory.");
    }
    $fileName = bin2hex(random_bytes(16)) . "." . $allowedTypes[$mime];
    if (!move_uploaded_file($file["tmp_name"], $uploadDir . $fileName)) {
        throw new RuntimeException("Unable to upload image.");
    }
    return "uploads/gallery/" . $fileName;
}

/* REMOVE IMAGE FILE */
function removeGalleryImage($path, $uploadDir) {
    if (!preg_match('~^uploads/gallery/[a-f0-9]{32}\.(jpg|png|webp)$~D', (string)$path)) {
        return;
    }
    $file = $uploadDir . basename($path);
    if (is_file($file) && !unlink($file)) {
        error_log("Unable to remove gallery image: " . $file);
    }
}

/* RESOLVE IMAGE URL */
function galleryImageUrl($path) {
    $path = (string)$path;
    if (preg_match('~^uploads/gallery/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$~iD', $path)
        && is_file(__DIR__ . "/../" . $path)) {
        return "../" . $path;
    }
    return "";
}

/* NORMALIZE FILES */
function getGalleryFiles($files) {
    if (empty($files)) return [];
    if (!is_array($files["name"])) {
        return $files["error"] === UPLOAD_ERR_NO_FILE ? [] : [$files];
    }
    $result = [];
    foreach ($files["name"] as $i => $name) {
        if ($files["error"][$i] === UPLOAD_ERR_NO_FILE) continue;
        $result[] = [
            "name" => $name,
            "type" => $files["type"][$i],
            "tmp_name" => $files["tmp_name"][$i],
            "error" => $files["error"][$i],
            "size" => $files["size"][$i]
        ];
    }
    return $result;
}

/* CURRENT ALBUM */
$returnAlbum = $_GET["album"] ?? "";
if (!is_string($returnAlbum) ||
    !preg_match('/^(general|[1-9][0-9]*)$/D', $returnAlbum)) {
    $returnAlbum = "";
}

/* HANDLE GALLERY ACTIONS */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";
    if (!is_string($token) || !hash_equals($csrf, $token)) {
        http_response_code(403);
        exit("Invalid request or upload exceeds the server limit.");
    }

    $action = $_POST["action"] ?? "";
    $flashType = "error";
    $flashMessage = "Invalid gallery action.";
    $uploadedImages = [];
    $inTransaction = false;

    try {
        if ($action === "add" || $action === "edit") {
            $title = trim($_POST["title"] ?? "");
            $description = trim($_POST["description"] ?? "");
            $rawPackage = $_POST["package_id"] ?? "";
            $packageId = null;

            if ($title === "" || mb_strlen($title) > 150) {
                throw new RuntimeException("Enter a valid photo title.");
            }
            if (strlen($description) > 60000) {
                throw new RuntimeException("Description is too long.");
            }

            if ($rawPackage !== "") {
                $packageId = filter_var($rawPackage, FILTER_VALIDATE_INT);
                if (!$packageId || $packageId < 1) {
                    throw new RuntimeException("Invalid photography package.");
                }
                $stmt = $conn->prepare("SELECT id FROM packages WHERE id = ?");
                $stmt->bind_param("i", $packageId);
                $stmt->execute();
                $stmt->store_result();
                $exists = $stmt->num_rows === 1;
                $stmt->close();
                if (!$exists) {
                    throw new RuntimeException("Photography package not found.");
                }
            }

            $files = getGalleryFiles($_FILES["images"] ?? $_FILES["image"] ?? []);

            /* ADD MULTIPLE PHOTOS */
            if ($action === "add") {
                $count = count($files);
                if ($count < 1 || $count > 10) {
                    throw new RuntimeException("Select between 1 and 10 photos.");
                }

                $conn->begin_transaction();
                $inTransaction = true;

                $stmt = $conn->prepare("
                    INSERT INTO gallery
                    (title, description, image_path, package_id)
                    VALUES (?, ?, ?, ?)
                ");
                $photoTitle = "";
                $imagePath = "";
                $stmt->bind_param("sssi", $photoTitle, $description, $imagePath, $packageId);

                foreach ($files as $index => $file) {
                    $imagePath = uploadGalleryImage($file, $uploadDir);
                    $uploadedImages[] = $imagePath;
                    $suffix = $count > 1 ? " " . ($index + 1) : "";
                    $photoTitle = mb_substr($title, 0, 150 - mb_strlen($suffix)) . $suffix;
                    $stmt->execute();
                }

                $stmt->close();
                $conn->commit();
                $inTransaction = false;
                $uploadedImages = [];
                $returnAlbum = (string)($packageId ?? "general");
                $flashType = "success";
                $flashMessage = "$count photo(s) uploaded successfully!";
            }

            /* EDIT INDIVIDUAL PHOTO */
            if ($action === "edit") {
                $galleryId = filter_var($_POST["gallery_id"] ?? null, FILTER_VALIDATE_INT);
                if (!$galleryId || $galleryId < 1) {
                    throw new RuntimeException("Invalid gallery photo.");
                }
                if (count($files) > 1) {
                    throw new RuntimeException("Select only one replacement photo.");
                }

                $conn->begin_transaction();
                $inTransaction = true;

                $stmt = $conn->prepare("SELECT image_path FROM gallery WHERE id = ? FOR UPDATE");
                $stmt->bind_param("i", $galleryId);
                $stmt->execute();
                $stmt->bind_result($oldImage);
                $found = $stmt->fetch();
                $stmt->close();

                if (!$found) {
                    throw new RuntimeException("Gallery photo not found.");
                }

                $imagePath = $oldImage;
                if (!empty($files)) {
                    $imagePath = uploadGalleryImage($files[0], $uploadDir);
                    $uploadedImages[] = $imagePath;
                }

                $stmt = $conn->prepare("
                    UPDATE gallery
                    SET title=?, description=?, image_path=?, package_id=?
                    WHERE id=?
                ");
                $stmt->bind_param("sssii", $title, $description, $imagePath, $packageId, $galleryId);
                $stmt->execute();
                $stmt->close();

                $conn->commit();
                $inTransaction = false;
                $uploadedImages = [];

                if ($imagePath !== $oldImage) {
                    removeGalleryImage($oldImage, $uploadDir);
                }

                $returnAlbum = (string)($packageId ?? "general");
                $flashType = "success";
                $flashMessage = "Photo updated successfully!";
            }
        }

        /* DELETE INDIVIDUAL PHOTO */
        elseif ($action === "delete") {
            $galleryId = filter_var($_POST["gallery_id"] ?? null, FILTER_VALIDATE_INT);
            if (!$galleryId || $galleryId < 1) {
                throw new RuntimeException("Invalid gallery photo.");
            }

            $conn->begin_transaction();
            $inTransaction = true;

            $stmt = $conn->prepare("SELECT image_path FROM gallery WHERE id=? FOR UPDATE");
            $stmt->bind_param("i", $galleryId);
            $stmt->execute();
            $stmt->bind_result($imagePath);
            $found = $stmt->fetch();
            $stmt->close();

            if (!$found) {
                throw new RuntimeException("Gallery photo not found.");
            }

            $stmt = $conn->prepare("DELETE FROM gallery WHERE id=?");
            $stmt->bind_param("i", $galleryId);
            $stmt->execute();
            $stmt->close();

            $conn->commit();
            $inTransaction = false;
            removeGalleryImage($imagePath, $uploadDir);

            $flashType = "success";
            $flashMessage = "Photo deleted successfully!";
        }
    } catch (Throwable $exception) {
        if ($inTransaction) {
            $conn->rollback();
        }
        foreach ($uploadedImages as $path) {
            removeGalleryImage($path, $uploadDir);
        }
        error_log("Gallery error: " . $exception->getMessage());
        $flashType = "error";
        $flashMessage = $exception instanceof RuntimeException &&
            !($exception instanceof mysqli_sql_exception)
            ? $exception->getMessage()
            : "Unable to process gallery action.";
    }

    $_SESSION["gallery_flash"] = [
        "type" => $flashType,
        "message" => $flashMessage
    ];

    header("Location: gallery.php" .
        ($returnAlbum !== "" ? "?album=" . rawurlencode($returnAlbum) : ""));
    exit;
}

/* FETCH PACKAGES */
$packages = $conn->query("
    SELECT id, package_name
    FROM packages
    ORDER BY package_name ASC
")->fetch_all(MYSQLI_ASSOC);

/* FETCH GALLERY PHOTOS */
$gallery = $conn->query("
    SELECT g.id, g.title, g.description, g.image_path,
           g.package_id, g.created_at, p.package_name
    FROM gallery g
    LEFT JOIN packages p ON g.package_id = p.id
    ORDER BY g.created_at DESC, g.id DESC
")->fetch_all(MYSQLI_ASSOC);

/* GROUP PHOTOS INTO PACKAGE ALBUMS */
$albums = [];
$linkedPhotos = 0;

foreach ($gallery as $photo) {
    $key = (string)($photo["package_id"] ?? "general");

    if ($photo["package_id"] !== null) {
        $linkedPhotos++;
    }

    if (!isset($albums[$key])) {
        $albums[$key] = [
            "name" => $photo["package_name"] ?? "General Photography",
            "cover" => "",
            "photos" => []
        ];
    }

    $albums[$key]["photos"][] = $photo;

    if ($albums[$key]["cover"] === "") {
        $albums[$key]["cover"] = galleryImageUrl($photo["image_path"]);
    }
}

uasort($albums, function ($a, $b) {
    return strcasecmp($a["name"], $b["name"]);
});

/* ALBUM NAVIGATION */
$selectedAlbum = isset($albums[$returnAlbum]) ? $returnAlbum : "";
$insideAlbum = $selectedAlbum !== "";
$displayPhotos = $insideAlbum ? $albums[$selectedAlbum]["photos"] : [];
$albumName = $insideAlbum ? $albums[$selectedAlbum]["name"] : "";

/* STATISTICS */
$totalPhotos = count($gallery);
$totalAlbums = count($albums);
$generalPhotos = $totalPhotos - $linkedPhotos;
$flash = $_SESSION["gallery_flash"] ?? null;
unset($_SESSION["gallery_flash"]);

$formAction = "gallery.php" .
    ($insideAlbum ? "?album=" . rawurlencode($selectedAlbum) : "");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PBMS | Gallery Management</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/lucide-static@latest/font/lucide.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="../assets/css/admin-layout.css">
    <link rel="stylesheet" href="../assets/css/admin-banners.css">
    <link rel="stylesheet" href="../assets/css/gallery.css?v=3">
</head>
<body>

<div class="dashboard-layout">
    <!-- SHARED ADMIN SIDEBAR -->
    <?php require __DIR__ . "/includes/sidebar.php"; ?>

    <!-- MAIN CONTENT -->
    <main class="main-content">
        <header class="topbar">
            <div class="page-heading">
                <h1>Gallery Management</h1>
                <p>Organize and showcase photography images</p>
            </div>
            <div class="admin-profile">
                <div class="avatar"><?= e(mb_strtoupper(mb_substr($adminName, 0, 1))) ?></div>
                <div class="profile-info">
                    <strong><?= e($adminName) ?></strong>
                    <small>Administrator</small>
                </div>
            </div>
        </header>

        <div class="dashboard-body gallery-page">
            <!-- HERO -->
            <section class="gallery-hero">
                <div>
                    <span class="hero-label">PBMS ADMINISTRATOR</span>
                    <h2>Manage Your Gallery</h2>
                    <p>Organize your photography portfolio into package albums.</p>
                </div>
                <div class="hero-icon">
                    <i class="icon icon-images"></i>
                </div>
            </section>

            <!-- FLASH MESSAGE -->
            <?php if ($flash): ?>
                <div class="gallery-alert <?= e($flash["type"]) ?>" role="status">
                    <?= e($flash["message"]) ?>
                </div>
            <?php endif; ?>

            <!-- STATISTICS -->
            <section class="gallery-stats">
                <div class="gallery-stat purple-card">
                    <div class="gallery-stat-icon"><i class="icon icon-images"></i></div>
                    <span>Total Photos</span>
                    <strong><?= $totalPhotos ?></strong>
                    <small>All uploaded photographs</small>
                </div>

                <div class="gallery-stat green-card">
                    <div class="gallery-stat-icon"><i class="icon icon-folders"></i></div>
                    <span>Total Albums</span>
                    <strong><?= $totalAlbums ?></strong>
                    <small>Photography collections</small>
                </div>

                <div class="gallery-stat orange-card">
                    <div class="gallery-stat-icon"><i class="icon icon-package"></i></div>
                    <span>Package Photos</span>
                    <strong><?= $linkedPhotos ?></strong>
                    <small>Photos linked to packages</small>
                </div>
            </section>

            <!-- GALLERY PANEL -->
            <section class="gallery-panel"
                     id="galleryPanel"
                     data-current-album="<?= e($selectedAlbum) ?>">

                <div class="gallery-panel-header">
                    <div>
                        <h3><?= $insideAlbum ? e($albumName) : "Photography Albums" ?></h3>
                        <p><?= $insideAlbum
                            ? count($displayPhotos) . " photograph(s) in this album."
                            : "Select a photography album to manage its photos." ?></p>
                    </div>

                    <button type="button"
                            class="gallery-add-btn"
                            id="openGalleryModal">
                        <i class="icon icon-plus"></i>
                        <?= $insideAlbum ? "Add Photos" : "Upload Photos" ?>
                    </button>
                </div>

                <?php if ($insideAlbum): ?>
                    <div class="gallery-album-heading">
                        <a href="gallery.php"
                           class="gallery-back-btn"
                           style="display:inline-flex;align-items:center;gap:8px;color:#7545b8;text-decoration:none;font-weight:600;margin-bottom:20px;">
                            <i class="icon icon-arrow-left"></i>
                            Back to Albums
                        </a>
                    </div>
                <?php endif; ?>

                <!-- SEARCH AND FILTER -->
                <div class="gallery-toolbar">
                    <div class="gallery-search">
                        <i class="icon icon-search"></i>
                        <input type="search"
                               id="gallerySearch"
                               placeholder="<?= $insideAlbum ? "Search photos..." : "Search albums..." ?>"
                               aria-label="Search gallery">
                    </div>

                    <select id="galleryFilter"
                            aria-label="Filter gallery"
                            <?= $insideAlbum ? 'style="display:none;"' : '' ?>>
                        <option value="all">All Albums</option>
                        <?php foreach ($albums as $key => $album): ?>
                            <option value="<?= e($key) ?>">
                                <?= e($album["name"]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- ALBUM COLLECTION -->
                <?php if (!$insideAlbum): ?>
                    <div class="gallery-grid" id="albumGrid">

                        <?php foreach ($albums as $key => $album): ?>
                            <article class="gallery-card gallery-album-card"
                                     data-package="<?= e($key) ?>"
                                     data-search="<?= e($album["name"]) ?>">

                                <div class="gallery-image">
                                    <?php if ($album["cover"] !== ""): ?>
                                        <img src="<?= e($album["cover"]) ?>"
                                             alt="<?= e($album["name"]) ?>"
                                             loading="lazy">
                                    <?php else: ?>
                                        <span><i class="icon icon-folder"></i> No cover photo</span>
                                    <?php endif; ?>

                                    <span class="gallery-category">
                                        <i class="icon icon-images"></i>
                                        <?= count($album["photos"]) ?>
                                        <?= count($album["photos"]) === 1 ? "photo" : "photos" ?>
                                    </span>
                                </div>

                                <div class="gallery-card-body">
                                    <h4><?= e($album["name"]) ?></h4>
                                    <p>Photography album</p>

                                    <div class="gallery-actions">
                                        <a href="gallery.php?album=<?= rawurlencode((string)$key) ?>"
                                           class="gallery-album-open"
                                           style="display:flex;align-items:center;justify-content:center;gap:8px;width:100%;padding:12px;border-radius:9px;background:#7545b8;color:white;text-decoration:none;font-weight:600;">
                                            <i class="icon icon-folder-open"></i>
                                            View Album
                                        </a>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>

                    </div>
                <?php endif; ?>

                <!-- INDIVIDUAL ALBUM PHOTOS -->
                <div class="gallery-grid"
                     id="galleryGrid"
                     <?= !$insideAlbum ? 'style="display:none;"' : '' ?>>

                    <?php foreach ($displayPhotos as $photo): ?>
                        <?php
                        $imageUrl = galleryImageUrl($photo["image_path"]);

                        $details = [
                            "id" => $photo["id"],
                            "title" => $photo["title"],
                            "description" => $photo["description"] ?? "",
                            "image" => $imageUrl,
                            "packageId" => $photo["package_id"] ?? "",
                            "package" => $photo["package_name"] ?? "General Photography",
                            "created" => date("M d, Y", strtotime($photo["created_at"]))
                        ];

                        $jsonDetails = e(json_encode(
                            $details,
                            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
                        ));
                        ?>

                        <article class="gallery-card"
                                 data-package="<?= e($photo["package_id"] ?? "general") ?>"
                                 data-search="<?= e(
                                    $photo["title"] . " " .
                                    ($photo["description"] ?? "") . " " .
                                    ($photo["package_name"] ?? "General Photography")
                                 ) ?>">

                            <div class="gallery-image">
                                <?php if ($imageUrl !== ""): ?>
                                    <img src="<?= e($imageUrl) ?>"
                                         alt="<?= e($photo["title"]) ?>"
                                         loading="lazy">
                                <?php else: ?>
                                    <span>Image unavailable</span>
                                <?php endif; ?>

                                <span class="gallery-category">
                                    <?= e($photo["package_name"] ?? "General Photography") ?>
                                </span>
                            </div>

                            <div class="gallery-card-body">
                                <h4><?= e($photo["title"]) ?></h4>

                                <p><?= e($photo["description"] ?: "No description provided.") ?></p>

                                <div class="gallery-date">
                                    <i class="icon icon-calendar"></i>
                                    <?= e($details["created"]) ?>
                                </div>

                                <div class="gallery-actions">
                                    <button type="button"
                                            class="gallery-view-btn"
                                            data-details="<?= $jsonDetails ?>">
                                        <i class="icon icon-eye"></i> View
                                    </button>

                                    <button type="button"
                                            class="gallery-edit-btn"
                                            data-details="<?= $jsonDetails ?>">
                                        <i class="icon icon-pencil"></i> Edit
                                    </button>

                                    <form method="POST"
                                          action="<?= e($formAction) ?>"
                                          class="gallery-delete-form">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="gallery_id" value="<?= (int)$photo["id"] ?>">

                                        <button type="submit" class="gallery-delete-btn">
                                            <i class="icon icon-trash-2"></i> Delete
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>

                </div>

                <!-- EMPTY STATE -->
                <?php if (empty($albums)): ?>
                    <div class="gallery-empty">
                        <i class="icon icon-folder-plus"></i>
                        <h4>No photography albums yet</h4>
                        <p>Upload photos to automatically create an album.</p>
                    </div>
                <?php endif; ?>

                <div class="gallery-empty" id="noGalleryResults" hidden>
                    <i class="icon icon-search-x"></i>
                    <h4>No matching results</h4>
                    <p>Try another search or category.</p>
                </div>
            </section>
        </div>
    </main>
</div>

<!-- ADD / EDIT PHOTOS MODAL -->
<div class="gallery-modal" id="galleryModal" hidden>
    <div class="gallery-modal-overlay" id="galleryModalOverlay"></div>

    <div class="gallery-modal-box"
         role="dialog"
         aria-modal="true"
         aria-labelledby="galleryModalTitle">

        <div class="gallery-modal-header">
            <div>
                <span>GALLERY MANAGEMENT</span>
                <h3 id="galleryModalTitle">Upload Photos</h3>
            </div>

            <button type="button"
                    class="gallery-modal-close"
                    id="closeGalleryModal"
                    aria-label="Close upload form">
                <i class="icon icon-x"></i>
            </button>
        </div>

        <form method="POST"
              action="<?= e($formAction) ?>"
              enctype="multipart/form-data"
              id="galleryForm">

            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" id="galleryAction" value="add">
            <input type="hidden" name="gallery_id" id="galleryId">

            <div class="gallery-modal-content">
                <!-- PACKAGE CATEGORY -->
                <div class="gallery-form-group">
                    <label for="galleryPackage">Photography Album</label>

                    <select name="package_id" id="galleryPackage">
                        <option value="" <?= $selectedAlbum === "general" ? "selected" : "" ?>>
                            General Photography
                        </option>

                        <?php foreach ($packages as $package): ?>
                            <option value="<?= (int)$package["id"] ?>"
                                <?= $selectedAlbum === (string)$package["id"] ? "selected" : "" ?>>
                                <?= e($package["package_name"]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- MULTIPLE PHOTO UPLOAD -->
                <div class="gallery-upload-area">
                    <img id="galleryPreview" alt="Selected image preview" hidden>

                    <div id="galleryUploadPlaceholder">
                        <i class="icon icon-image-plus"></i>
                        <p>Select photography images</p>
                        <small>JPG, PNG or WEBP - Maximum 5 MB each. Up to 10 photos.</small>
                    </div>

                    <input type="file"
                           name="images[]"
                           id="galleryImage"
                           accept="image/jpeg,image/png,image/webp"
                           aria-label="Select photography images"
                           multiple required>
                </div>

                <div id="galleryPhotoCount" aria-live="polite"></div>
                <div id="galleryMultiPreview"></div>

                <!-- PHOTO TITLE -->
                <div class="gallery-form-group">
                    <label for="galleryTitle">Photo Title</label>
                    <input type="text"
                           name="title"
                           id="galleryTitle"
                           maxlength="150"
                           placeholder="Enter photo title"
                           required>
                </div>

                <!-- DESCRIPTION -->
                <div class="gallery-form-group">
                    <label for="galleryDescription">Description</label>
                    <textarea name="description"
                              id="galleryDescription"
                              rows="3"
                              placeholder="Enter a short photo description..."></textarea>
                </div>
            </div>

            <div class="gallery-modal-footer">
                <button type="button"
                        class="gallery-cancel-btn"
                        id="cancelGalleryModal">
                    Cancel
                </button>

                <button type="submit"
                        class="gallery-save-btn"
                        id="gallerySaveBtn">
                    Upload Photos
                </button>
            </div>
        </form>
    </div>
</div>

<!-- VIEW PHOTO MODAL -->
<div class="gallery-modal" id="galleryViewModal" hidden>
    <div class="gallery-modal-overlay" id="galleryViewOverlay"></div>

    <div class="gallery-modal-box gallery-view-box"
         role="dialog"
         aria-modal="true"
         aria-labelledby="galleryViewHeading">

        <div class="gallery-modal-header">
            <div>
                <span>PHOTO DETAILS</span>
                <h3 id="galleryViewHeading">View Photo</h3>
            </div>

            <button type="button"
                    class="gallery-modal-close"
                    id="closeGalleryView"
                    aria-label="Close photo details">
                <i class="icon icon-x"></i>
            </button>
        </div>

        <div class="gallery-modal-content">
            <img id="viewGalleryImage"
                 class="gallery-full-image"
                 alt="Gallery photo"
                 hidden>

            <div class="gallery-view-details">
                <h3 id="viewGalleryTitle"></h3>
                <p id="viewGalleryDescription"></p>

                <div class="gallery-view-info">
                    <div>
                        <span>Photography Package</span>
                        <strong id="viewGalleryPackage"></strong>
                    </div>

                    <div>
                        <span>Date Uploaded</span>
                        <strong id="viewGalleryDate"></strong>
                    </div>
                </div>
            </div>
        </div>

        <div class="gallery-modal-footer">
            <button type="button"
                    class="gallery-cancel-btn"
                    id="galleryViewDone">
                Close
            </button>
        </div>
    </div>
</div>

<script src="../assets/js/gallery.js?v=3"></script>
</body>
</html>