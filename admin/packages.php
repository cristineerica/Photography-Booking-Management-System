<?php
session_start();

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../login.php');
    exit;
}

require_once __DIR__ . '/../config/db.php';

date_default_timezone_set('Asia/Manila');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function e($v) {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['csrf_token'];
$error = '';
$success = $_SESSION['package_success'] ?? '';

unset($_SESSION['package_success']);

$uploadDir = __DIR__ . '/../assets/images/packages/';

// Manage packages.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newFile = null;
    $transaction = false;

    try {
        if (!is_string($_POST['csrf_token'] ?? null) ||
            !hash_equals($csrf, $_POST['csrf_token'])) {
            throw new RuntimeException('Invalid request.');
        }

        $action = $_POST['action'] ?? '';
        $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);

        if ($id === false || $id < 0) {
            throw new RuntimeException('Invalid package ID.');
        }

        // Update package availability.
        if ($action === 'toggle') {
            if ($id < 1) {
                throw new RuntimeException('Invalid package.');
            }

            $stmt = $conn->prepare(
                "UPDATE packages
                 SET status = IF(status='active','inactive','active')
                 WHERE id=?"
            );

            $stmt->bind_param('i', $id);
            $stmt->execute();

            if (!$stmt->affected_rows) {
                throw new RuntimeException('Package not found.');
            }

            $stmt->close();
            $_SESSION['package_success'] = 'Package status updated!';

        } elseif ($action === 'save') {

            // Add or edit package.
            $name = trim((string)($_POST['package_name'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            $status = $_POST['status'] ?? 'active';
            $itemNames = $_POST['item_name'] ?? [];
            $itemAmounts = $_POST['item_amount'] ?? [];

            if ($name === '' || strlen($name) > 150) {
                throw new RuntimeException('Enter a valid package name.');
            }

            if ($description === '') {
                throw new RuntimeException('Enter a package description.');
            }

            if (!in_array($status, ['active', 'inactive'], true)) {
                throw new RuntimeException('Invalid status.');
            }

            if (!is_array($itemNames) ||
                !is_array($itemAmounts) ||
                count($itemNames) !== count($itemAmounts) ||
                count($itemNames) < 1 ||
                count($itemNames) > 20) {
                throw new RuntimeException('Add 1 to 20 pricing inclusions.');
            }

            // Calculate total price.
            $details = [];
            $totalCents = 0;

            foreach ($itemNames as $i => $item) {
                $item = trim((string)$item);
                $amount = trim((string)($itemAmounts[$i] ?? ''));

                if ($item === '' || strlen($item) > 150) {
                    throw new RuntimeException('Enter a valid inclusion name.');
                }

                if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $amount)) {
                    throw new RuntimeException('Enter valid inclusion amounts.');
                }

                $cents = (int)round((float)$amount * 100);
                $totalCents += $cents;

                $details[] = [
                    'name' => $item,
                    'amount' => $cents / 100
                ];
            }

            if ($totalCents <= 0 || $totalCents > 9999999999) {
                throw new RuntimeException('Invalid total package price.');
            }

            $price = $totalCents / 100;
            $imagePath = null;

            $conn->begin_transaction();
            $transaction = true;

            // Retain the existing photo when editing.
            if ($id > 0) {
                $stmt = $conn->prepare(
                    "SELECT image_path FROM packages WHERE id=? FOR UPDATE"
                );

                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->bind_result($imagePath);

                if (!$stmt->fetch()) {
                    throw new RuntimeException('Package not found.');
                }

                $stmt->close();
            }

            // Validate and upload package photo.
            if (isset($_FILES['package_image']) &&
                $_FILES['package_image']['error'] !== UPLOAD_ERR_NO_FILE) {

                $file = $_FILES['package_image'];

                if ($file['error'] !== UPLOAD_ERR_OK ||
                    $file['size'] > 5 * 1024 * 1024) {
                    throw new RuntimeException('Upload a photo up to 5 MB.');
                }

                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);

                $ext = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp'
                ][$mime] ?? null;

                if (!$ext || @getimagesize($file['tmp_name']) === false) {
                    throw new RuntimeException('Upload a valid JPG, PNG or WEBP image.');
                }

                if (!is_dir($uploadDir) &&
                    !mkdir($uploadDir, 0755, true)) {
                    throw new RuntimeException('Cannot create image folder.');
                }

                $filename = bin2hex(random_bytes(16)) . '.' . $ext;
                $newFile = $uploadDir . $filename;

                if (!move_uploaded_file($file['tmp_name'], $newFile)) {
                    $newFile = null;
                    throw new RuntimeException('Unable to save photo.');
                }

                $imagePath = 'assets/images/packages/' . $filename;
            }

            // Save package information.
            $isEdit = $id > 0;

            if ($isEdit) {
                $stmt = $conn->prepare(
                    "UPDATE packages
                     SET package_name=?, description=?, price=?,
                         image_path=?, status=?
                     WHERE id=?"
                );

                $stmt->bind_param(
                    'ssdssi',
                    $name,
                    $description,
                    $price,
                    $imagePath,
                    $status,
                    $id
                );
            } else {
                $stmt = $conn->prepare(
                    "INSERT INTO packages
                     (package_name, description, price, image_path, status)
                     VALUES (?, ?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    'ssdss',
                    $name,
                    $description,
                    $price,
                    $imagePath,
                    $status
                );
            }

            $stmt->execute();

            if (!$isEdit) {
                $id = $conn->insert_id;
            }

            $stmt->close();

            // Save pricing breakdown.
            $stmt = $conn->prepare(
                "DELETE FROM package_price_details WHERE package_id=?"
            );

            $stmt->bind_param('i', $id);
            $stmt->execute();
            $stmt->close();

            $stmt = $conn->prepare(
                "INSERT INTO package_price_details
                 (package_id, item_name, amount)
                 VALUES (?, ?, ?)"
            );

            foreach ($details as $detail) {
                $itemName = $detail['name'];
                $amount = $detail['amount'];

                $stmt->bind_param('isd', $id, $itemName, $amount);
                $stmt->execute();
            }

            $stmt->close();
            $conn->commit();

            $transaction = false;
            $newFile = null;

            $_SESSION['package_success'] = $isEdit
                ? 'Package updated successfully!'
                : 'Package added successfully!';

        } else {
            throw new RuntimeException('Invalid action.');
        }

        header('Location: packages.php');
        exit;

    } catch (Throwable $ex) {
        if ($transaction) {
            $conn->rollback();
        }

        if ($newFile && is_file($newFile)) {
            unlink($newFile);
        }

        if ($ex instanceof mysqli_sql_exception) {
            error_log($ex->getMessage());
            $error = 'Unable to save package. Please try again.';
        } else {
            $error = $ex->getMessage();
        }
    }
}

// Retrieve packages.
$packages = [];

$result = $conn->query(
    "SELECT id, package_name, description, price, image_path, status
     FROM packages ORDER BY id DESC"
);

while ($p = $result->fetch_assoc()) {
    $p['price_details'] = [];
    $packages[(int)$p['id']] = $p;
}

// Retrieve pricing details.
$result = $conn->query(
    "SELECT package_id, item_name, amount
     FROM package_price_details ORDER BY id ASC"
);

while ($detail = $result->fetch_assoc()) {
    $pid = (int)$detail['package_id'];

    if (isset($packages[$pid])) {
        $packages[$pid]['price_details'][] = $detail;
    }
}

// Package statistics.
$total = count($packages);

$active = count(array_filter(
    $packages,
    fn($p) => $p['status'] === 'active'
));

$inactive = $total - $active;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PBMS | Package Management</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/lucide-static@latest/font/lucide.css">

    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="../assets/css/admin-layout.css">
    <link rel="stylesheet" href="../assets/css/admin-banners.css">
    <link rel="stylesheet" href="../assets/css/packages.css?v=7">

    <script src="../assets/js/packages.js?v=5" defer></script>

    <style>
        .pbms-packages .package-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
            margin-bottom: 20px;
        }

        .pbms-packages .package-toolbar h3 {
            margin: 0 0 5px;
            font-size: 20px;
            font-weight: 700;
            color: #302047;
        }

        .pbms-packages .package-toolbar p {
            margin: 0;
            font-size: 13px;
            color: #81748f;
        }

        .pbms-packages #addPackageBtn {
            margin: 0;
            flex-shrink: 0;
        }

        .pbms-packages .package-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px;
        }

        .pbms-packages #packageGrid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            align-items: stretch;
            gap: 20px;
            margin-top: 24px;
            width: 100%;
        }

        .pbms-packages .package-card {
            display: flex;
            flex-direction: column;
            width: 100%;
            min-width: 0;
            border: 1px solid #e5d8f2;
            border-radius: 13px;
            background: #ffffff;
            overflow: hidden;
        }

        .pbms-packages .package-photo {
            position: relative;
            height: 220px;
            width: 100%;
            overflow: hidden;
            background: #f0e7fa;
            flex-shrink: 0;
        }

        .pbms-packages .package-photo img {
            display: block;
            width: 100%;
            height: 100%;
            max-width: 100%;
            object-fit: contain;
            object-position: center;
        }

        .pbms-packages .package-card-body {
            display: flex;
            flex-direction: column;
            flex: 1;
            padding: 18px;
            min-width: 0;
        }

        .pbms-packages .package-status {
            position: absolute;
            top: 12px;
            left: 12px;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }

        .pbms-packages .package-status.active {
            color: #288052;
            background: #e3f6eb;
        }

        .pbms-packages .package-status.inactive {
            color: #b55362;
            background: #fbe7e9;
        }

        .pbms-packages .package-meta {
            margin-top: auto;
        }

        .pbms-packages .package-toggle.activate {
            color: #288052;
            background: #e3f6eb;
            border-color: #c4e8d3;
        }

        .pbms-packages .package-toggle.activate:hover {
            background: #cbeedb;
        }

        .pbms-packages .package-notice {
            padding: 14px 18px;
            margin-bottom: 20px;
            border: 1px solid transparent;
            border-radius: 10px;
            font-size: 13px;
            line-height: 1.6;
        }

        .pbms-packages .package-notice.success {
            background: #e3f6eb;
            border-color: #c4e8d3;
            color: #288052;
        }

        .pbms-packages .package-notice.error {
            background: #fcebed;
            border-color: #f0ccd3;
            color: #b55362;
        }

        .pbms-packages .package-card[hidden],
        .pbms-packages #noSearchResults[hidden],
        .pbms-packages #packageModal[hidden] {
            display: none !important;
        }

        @media (max-width: 1200px) {
            .pbms-packages #packageGrid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 16px;
            }
        }

        @media (max-width: 768px) {
            .pbms-packages #packageGrid,
            .pbms-packages .package-stats {
                grid-template-columns: minmax(0, 1fr);
            }

            .pbms-packages .package-toolbar {
                align-items: flex-start;
                flex-direction: column;
            }

            .pbms-packages #addPackageBtn {
                width: 100%;
            }

            .pbms-packages .package-photo {
                height: 240px;
            }
        }
    </style>
</head>

<body class="pbms-packages">
<div class="dashboard-layout">

    <?php require __DIR__ . "/includes/sidebar.php"; ?>

    <main class="main-content">
        <div class="dashboard-body">

            <!-- Welcome banner -->
            <section class="welcome-banner package-banner">
                <div class="welcome-content">
                    <span class="welcome-label">PBMS ADMINISTRATOR</span>
                    <h2>Manage Your Packages</h2>
                    <p>Organize your services, manage pricing details, and update availability.</p>
                </div>

                <div class="package-hero-icon">
                    <i class="icon icon-package"></i>
                </div>
            </section>

            <!-- Feedback messages -->
            <?php if ($success): ?>
                <div class="package-notice success" role="status">
                    <i class="icon icon-circle-check"></i>
                    <?= e($success) ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="package-notice error" role="alert">
                    <i class="icon icon-circle-alert"></i>
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <!-- Package statistics -->
            <section class="stats-grid package-stats">
                <div class="stat-card">
                    <div class="stat-top">
                        <span>Total Packages</span>
                        <div class="stat-icon purple">
                            <i class="icon icon-package"></i>
                        </div>
                    </div>

                    <strong><?= $total ?></strong>
                    <small>All photography packages</small>
                </div>

                <div class="stat-card">
                    <div class="stat-top">
                        <span>Active Packages</span>
                        <div class="stat-icon orange">
                            <i class="icon icon-circle-check"></i>
                        </div>
                    </div>

                    <strong><?= $active ?></strong>
                    <small>Available for booking</small>
                </div>

                <div class="stat-card">
                    <div class="stat-top">
                        <span>Inactive Packages</span>
                        <div class="stat-icon green">
                            <i class="icon icon-package-x"></i>
                        </div>
                    </div>

                    <strong><?= $inactive ?></strong>
                    <small>Not available for booking</small>
                </div>
            </section>

            <!-- Package management -->
            <section class="panel">
                <div class="package-toolbar">
                    <div>
                        <h3>All Photography Packages</h3>
                        <p>Manage package inclusions, pricing, and availability.</p>
                    </div>

                    <button type="button" class="package-btn" id="addPackageBtn">
                        <i class="icon icon-plus"></i>
                        Add Package
                    </button>
                </div>

                <div class="pbms-panel-search package-search">
                    <i class="icon icon-search"></i>

                    <input id="packageSearch"
                           type="search"
                           placeholder="Search photography packages..."
                           aria-label="Search packages">
                </div>

                <?php if (!$packages): ?>

                    <div class="package-empty">
                        <i class="icon icon-camera"></i>
                        <h3>No packages yet</h3>
                        <p>Create your first photography package.</p>
                    </div>

                <?php else: ?>

                    <div class="package-grid" id="packageGrid">
                        <?php foreach ($packages as $p): ?>
                            <?php
                            $image = $p['image_path'] ?? '';

                            $validImage = preg_match(
                                '~^assets/images/packages/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$~iD',
                                $image
                            ) && is_file(__DIR__ . '/../' . $image);
                            ?>

                            <article class="package-card"
                                     data-search="<?= e(strtolower($p['package_name'] . ' ' . $p['description'])) ?>">

                                <div class="package-photo">
                                    <?php if ($validImage): ?>
                                        <img src="../<?= e($image) ?>"
                                             alt="<?= e($p['package_name']) ?>"
                                             loading="lazy">
                                    <?php else: ?>
                                        <div class="package-placeholder">
                                            <i class="icon icon-camera"></i>
                                            <span>Photography Package</span>
                                        </div>
                                    <?php endif; ?>

                                    <span class="package-status <?= e($p['status']) ?>">
                                        <i class="icon <?= $p['status'] === 'active'
                                            ? 'icon-circle-check' : 'icon-circle-x' ?>"></i>

                                        <?= e(ucfirst($p['status'])) ?>
                                    </span>
                                </div>

                                <div class="package-card-body">
                                    <h4><?= e($p['package_name']) ?></h4>

                                    <p class="package-description">
                                        <?= e($p['description']) ?>
                                    </p>

                                    <!-- Pricing breakdown -->
                                    <details class="package-price-breakdown">
                                        <summary>
                                            <i class="icon icon-receipt-text"></i>
                                            Pricing Breakdown
                                        </summary>

                                        <?php if ($p['price_details']): ?>
                                            <?php foreach ($p['price_details'] as $detail): ?>
                                                <div class="package-cost-item">
                                                    <span><?= e($detail['item_name']) ?></span>

                                                    <strong>
                                                        ₱<?= number_format((float)$detail['amount'], 2) ?>
                                                    </strong>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <p>Pricing details have not been added.</p>
                                        <?php endif; ?>
                                    </details>

                                    <div class="package-meta">
                                        <strong class="package-price">
                                            ₱<?= number_format((float)$p['price'], 2) ?>
                                        </strong>

                                        <span class="package-duration">
                                            <i class="icon icon-calendar-days"></i>
                                            Whole-day booking
                                        </span>
                                    </div>

                                    <div class="package-actions">
                                        <button type="button"
                                                class="package-edit edit-btn"
                                                data-package="<?= e(json_encode(
                                                    $p,
                                                    JSON_HEX_TAG |
                                                    JSON_HEX_APOS |
                                                    JSON_HEX_AMP |
                                                    JSON_HEX_QUOT |
                                                    JSON_INVALID_UTF8_SUBSTITUTE
                                                )) ?>">

                                            <i class="icon icon-pencil"></i>
                                            Edit
                                        </button>

                                        <form method="POST" class="toggle-form">
                                            <input type="hidden"
                                                   name="csrf_token"
                                                   value="<?= e($csrf) ?>">

                                            <input type="hidden"
                                                   name="action"
                                                   value="toggle">

                                            <input type="hidden"
                                                   name="id"
                                                   value="<?= (int)$p['id'] ?>">

                                            <button type="submit"
                                                    class="package-toggle <?= $p['status'] === 'inactive'
                                                        ? 'activate' : 'deactivate' ?>">

                                                <i class="icon <?= $p['status'] === 'active'
                                                    ? 'icon-circle-x' : 'icon-circle-check' ?>"></i>

                                                <?= $p['status'] === 'active'
                                                    ? 'Deactivate' : 'Activate' ?>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <div class="package-empty" id="noSearchResults" hidden>
                        <i class="icon icon-search-x"></i>
                        <h3>No matching packages</h3>
                        <p>Try searching for another package.</p>
                    </div>

                <?php endif; ?>
            </section>
        </div>
    </main>
</div>

<!-- Add and edit package modal -->
<div class="package-modal-backdrop" id="packageModal" hidden>
    <div class="package-modal"
         role="dialog"
         aria-modal="true"
         aria-labelledby="modalTitle">

        <div class="package-modal-header">
            <h2 id="modalTitle">Add Photography Package</h2>

            <button class="package-close"
                    id="closeModalBtn"
                    type="button"
                    aria-label="Close">
                &times;
            </button>
        </div>

        <form method="POST"
              enctype="multipart/form-data"
              id="packageForm">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e($csrf) ?>">

            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" id="packageId" value="0">

            <div class="package-field">
                <label for="packageName">Package Name *</label>

                <input type="text"
                       id="packageName"
                       name="package_name"
                       maxlength="150"
                       placeholder="e.g. Wedding Photography"
                       required>
            </div>

            <div class="package-field">
                <label for="packageDescription">Description *</label>

                <textarea id="packageDescription"
                          name="description"
                          rows="3"
                          placeholder="Describe the package"
                          required></textarea>
            </div>

            <div class="package-field">
                <label>Pricing Breakdown *</label>

                <small>
                    List the services included and their individual prices.
                </small>

                <div class="pricing-items" id="pricingItems"></div>

                <button type="button"
                        class="add-pricing-btn"
                        id="addPricingItem">

                    <i class="icon icon-plus"></i>
                    Add Inclusion
                </button>
            </div>

            <div class="package-field">
                <label for="packagePrice">Total Package Price (₱)</label>

                <input type="number"
                       id="packagePrice"
                       name="price"
                       min="0"
                       max="99999999.99"
                       step="0.01"
                       value="0.00"
                       readonly>

                <small>
                    Automatically calculated from the pricing breakdown.
                </small>
            </div>

            <div class="package-field">
                <label for="packageStatus">Status</label>

                <select id="packageStatus" name="status">
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
            </div>

            <div class="package-field">
                <label for="packageImage">Package Photo</label>

                <input type="file"
                       id="packageImage"
                       name="package_image"
                       accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">

                <small>JPG, PNG or WEBP (maximum 5 MB).</small>
                <small id="currentImageLabel"></small>
            </div>

            <div class="package-modal-actions">
                <button type="button"
                        class="package-cancel"
                        id="cancelModalBtn">
                    Cancel
                </button>

                <button type="submit" class="package-btn">
                    Save Package
                </button>
            </div>
        </form>
    </div>
</div>

</body>
</html>