<?php
session_start();
require_once __DIR__ . "/../config/db.php";
date_default_timezone_set("Asia/Manila");
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Protect admin page
if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../login.php");
    exit;
}

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// Automatically synchronize booking statuses
require_once __DIR__ . "/../includes/booking_lifecycle.php";

try {
    syncBookingLifecycle($conn);
} catch (Throwable $error) {
    error_log("Booking synchronization failed: " . $error->getMessage());
    http_response_code(503);
    exit("Unable to synchronize booking statuses. Please try again.");
}

// Security token
if (empty($_SESSION["booking_csrf"])) {
    $_SESSION["booking_csrf"] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION["booking_csrf"];
$adminName = $_SESSION["first_name"] ?? "Admin";

// Confirm, decline or correct booking status
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";
    $bookingId = filter_var($_POST["booking_id"] ?? null, FILTER_VALIDATE_INT);
    $action = $_POST["action"] ?? "";

    if (!is_string($token) || !hash_equals($csrf, $token)) {
        http_response_code(403);
        exit("Invalid request. Please refresh the page.");
    }

    $flashType = "error";
    $flashMessage = "Invalid booking action.";

    if ($bookingId && $bookingId > 0 &&
        in_array($action, ["confirm", "decline", "edit_status"], true)) {

        $lockAcquired = false;
        $transactionStarted = false;
        $lockName = "pbms_v2_booking_schedule";

        try {
            $stmt = $conn->prepare("SELECT GET_LOCK(?, 10) AS acquired");
            $stmt->bind_param("s", $lockName);
            $stmt->execute();
            $lockResult = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $lockAcquired = (int)($lockResult["acquired"] ?? 0) === 1;

            if (!$lockAcquired) {
                throw new RuntimeException("Unable to lock booking schedule.");
            }

            $conn->begin_transaction();
            $transactionStarted = true;

            // Lock selected booking
            $stmt = $conn->prepare(
                "SELECT client_id, booking_code, event_date, event_time, status
                 FROM bookings
                 WHERE id = ?
                 FOR UPDATE"
            );

            $stmt->bind_param("i", $bookingId);
            $stmt->execute();
            $currentBooking = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $canUpdate = false;
            $currentStatus = $currentBooking["status"] ?? "";
            $eventDate = $currentBooking["event_date"] ?? "";

            $newStatus = $action === "edit_status"
                ? ($_POST["new_status"] ?? "")
                : ($action === "confirm" ? "confirmed" : "declined");

            $editable = ["pending", "confirmed", "declined"];

            if (!$currentBooking) {
                $flashMessage = "Booking not found.";

            } elseif ($eventDate < date("Y-m-d")) {
                $flashMessage = "This past booking is locked.";

            } elseif (
                !in_array($currentStatus, $editable, true) ||
                ($action !== "edit_status" && $currentStatus !== "pending")
            ) {
                $flashMessage = "This booking cannot be changed using this action.";

            } elseif (
                $action === "edit_status" &&
                ($_POST["old_status"] ?? "") !== $currentStatus
            ) {
                $flashMessage = "Booking status has changed. Please refresh and try again.";

            } elseif (
                !in_array($newStatus, $editable, true) ||
                $newStatus === $currentStatus
            ) {
                $flashMessage = "Choose a different valid status.";

            } elseif ($newStatus === "declined") {
                $canUpdate = true;

            } elseif (
                new DateTimeImmutable($eventDate . " " . $currentBooking["event_time"])
                <= new DateTimeImmutable()
            ) {
                $flashMessage = "Cannot restore or confirm a booking whose event start time has passed.";

            } else {
                // Check reservation and preparation conflicts
                $stmt = $conn->prepare(
                    "SELECT event_date FROM bookings
                     WHERE event_date BETWEEN
                     DATE_SUB(?, INTERVAL 2 DAY)
                     AND DATE_ADD(?, INTERVAL 2 DAY)
                     AND id <> ?
                     AND status IN ('pending','confirmed','completed')
                     LIMIT 1 FOR UPDATE"
                );

                $stmt->bind_param("ssi", $eventDate, $eventDate, $bookingId);
                $stmt->execute();
                $conflict = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($conflict) {
                    $flashMessage =
                        "Cannot change status: reservation or preparation conflict with " .
                        date("M d, Y", strtotime($conflict["event_date"])) . ".";
                } else {
                    $canUpdate = true;
                }
            }

            if ($canUpdate) {
                // Update booking status
                $stmt = $conn->prepare(
                    "UPDATE bookings
                     SET status = ?
                     WHERE id = ?
                     AND status = ?
                     AND event_date >= ?"
                );

                $today = date("Y-m-d");

                $stmt->bind_param(
                    "siss",
                    $newStatus,
                    $bookingId,
                    $currentStatus,
                    $today
                );

                $stmt->execute();
                $updated = $stmt->affected_rows === 1;
                $stmt->close();

                if (!$updated) {
                    throw new RuntimeException("Booking status update failed.");
                }

                // Record booking activity
                $adminId = (int)$_SESSION["user_id"];

                $remarks = "Administrator changed booking status from " .
                    $currentStatus . " to " . $newStatus . ".";

                $stmt = $conn->prepare(
                    "INSERT INTO booking_status_history
                     (booking_id, changed_by, old_status, new_status, remarks)
                     VALUES (?, ?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    "iisss",
                    $bookingId,
                    $adminId,
                    $currentStatus,
                    $newStatus,
                    $remarks
                );

                $stmt->execute();
                $stmt->close();

                // Notify client
                $clientId = (int)$currentBooking["client_id"];
                $code = $currentBooking["booking_code"] ?: "#" . $bookingId;
                $dateLabel = date("M d, Y", strtotime($eventDate));
                $reference = "Your booking " . $code . " for " . $dateLabel;

                switch ($newStatus) {
                    case "confirmed":
                        $title = "Booking Confirmed";
                        $message = $reference . " has been approved.";
                        break;

                    case "declined":
                        $title = "Booking Declined";
                        $message = $reference .
                            " has been declined. You may request another available date.";
                        break;

                    default:
                        $title = "Booking Status Updated";
                        $message = $reference .
                            " has changed from " . ucfirst($currentStatus) .
                            " to Pending and is awaiting review.";
                }

                $stmt = $conn->prepare(
                    "INSERT INTO notifications
                     (user_id, booking_id, title, message, is_read)
                     VALUES (?, ?, ?, ?, 0)"
                );

                $stmt->bind_param(
                    "iiss",
                    $clientId,
                    $bookingId,
                    $title,
                    $message
                );

                $stmt->execute();
                $stmt->close();

                // Save status, activity log and notification together
                $conn->commit();
                $transactionStarted = false;

                $flashType = "success";
                $flashMessage = "Booking status changed to " .
                    ucfirst($newStatus) .
                    ". Activity recorded and client notified.";

            } else {
                $conn->rollback();
                $transactionStarted = false;
            }

        } catch (Throwable $exception) {

            if ($transactionStarted) {
                $conn->rollback();
            }

            error_log("Booking update error: " . $exception->getMessage());

            $flashType = "error";
            $flashMessage = "Unable to update booking. Please try again.";

        } finally {
            // Release global booking lock
            if ($lockAcquired) {
                try {
                    $stmt = $conn->prepare("SELECT RELEASE_LOCK(?)");
                    $stmt->bind_param("s", $lockName);
                    $stmt->execute();
                    $stmt->close();
                } catch (Throwable $exception) {
                    error_log("Lock release error: " . $exception->getMessage());
                }
            }
        }
    }

    $_SESSION["booking_flash"] = [
        "type" => $flashType,
        "message" => $flashMessage
    ];

    header("Location: bookings.php");
    exit;
}

// Retrieve bookings
$sql = "
    SELECT b.id, b.booking_code, b.event_date,
           b.event_time, b.location, b.additional_notes,
           b.status, b.created_at,
           u.first_name, u.last_name, u.email, u.phone,
           p.package_name, p.price
    FROM bookings b
    INNER JOIN users u ON b.client_id = u.id
    INNER JOIN packages p ON b.package_id = p.id
    ORDER BY b.created_at DESC, b.id DESC
";

try {
    $result = $conn->query($sql);
    $bookings = $result->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $exception) {
    error_log("Bookings query failed: " . $exception->getMessage());
    http_response_code(500);
    exit("Unable to load bookings.");
}

// Booking statistics
$stats = [
    "total" => count($bookings),
    "pending" => 0,
    "confirmed" => 0,
    "completed" => 0
];

foreach ($bookings as $booking) {
    if (in_array($booking["status"], ["pending", "confirmed", "completed"], true)) {
        $stats[$booking["status"]]++;
    }
}

$total = $stats["total"];
$flash = $_SESSION["booking_flash"] ?? null;
unset($_SESSION["booking_flash"]);

$statCards = [
    ["total", "purple-card", "calendar-days", "Total Bookings", "All reservations"],
    ["pending", "orange-card", "clock-3", "Pending", "Waiting for review"],
    ["confirmed", "green-card", "circle-check", "Confirmed", "Approved bookings"],
    ["completed", "blue-card", "check-check", "Completed", "Finished sessions"]
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PBMS | Booking Management</title>

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/lucide-static@latest/font/lucide.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="../assets/css/admin-layout.css">
    <link rel="stylesheet" href="../assets/css/bookings.css">

    <style>
        .booking-policy {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 15px;
            margin-bottom: 20px;
            background: #f8f3fd;
            border: 1px solid #e4d5f3;
            border-radius: 12px;
        }

        .booking-policy-icon {
            display: grid;
            place-items: center;
            width: 40px;
            height: 40px;
            flex-shrink: 0;
            background: #eadcf9;
            color: #7549bd;
            border-radius: 9px;
            font-size: 20px;
        }

        .booking-policy h3 {
            margin: 0 0 6px;
            color: #593297;
            font-size: 14px;
        }

        .booking-policy p {
            margin: 0 0 4px;
            color: #746780;
            font-size: 12px;
            line-height: 1.7;
        }

        .booking-event-date {
            font-weight: 600;
            white-space: nowrap;
        }

        .booking-preparation {
            display: block;
            color: #9566cf;
            font-size: 10px;
            line-height: 1.6;
            margin-top: 5px;
        }

        .booking-preparation.released {
            color: #94909b;
        }

        .booking-actions {
            flex-wrap: wrap;
        }

        .booking-status.status-expired {
            background: #eeeaf2;
            color: #6c6279;
        }

        .booking-locked {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 8px 10px;
            border-radius: 8px;
            background: #f1eef5;
            color: #756a82;
            font-size: 12px;
            font-weight: 600;
        }

        .edit-status-btn {
            background: #eee3fa;
            color: #7549bd;
            border: 0;
            cursor: pointer;
        }

        #editStatusDialog {
            width: min(440px, calc(100% - 32px));
            margin: auto;
            padding: 24px;
            border: 1px solid #e4d5f3;
            border-radius: 14px;
            color: #39205c;
            background: #fff;
            box-shadow: 0 16px 60px #39205c33;
        }

        #editStatusDialog::backdrop {
            background: #24143788;
        }

        #editStatusDialog h3 {
            margin: 0 0 12px;
            font-size: 20px;
        }

        #editStatusDialog p {
            margin: 12px 0;
            font-size: 13px;
            color: #746780;
        }

        #editStatusDialog label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
        }

        #editNewStatus {
            width: 100%;
            padding: 12px;
            border: 1px solid #ded0ee;
            border-radius: 8px;
            background: #faf7fd;
            font: inherit;
        }

        .edit-status-footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 20px;
        }

        .edit-status-footer button {
            padding: 10px 14px;
            border: 0;
            border-radius: 8px;
            font: inherit;
            cursor: pointer;
            background: #eee3fa;
            color: #7549bd;
        }

        #saveEditStatus {
            background: #7549bd;
            color: white;
        }

        #saveEditStatus:disabled {
            opacity: .5;
            cursor: not-allowed;
        }

        @media (max-width: 600px) {
            .booking-policy {
                padding: 12px;
            }
        }
    </style>
</head>

<body>
<div class="dashboard-layout">

    <!-- Shared Admin Sidebar -->
    <?php require __DIR__ . "/includes/sidebar.php"; ?>

    <!-- Main content -->
    <main class="main-content">

        <header class="topbar">
            <div class="page-heading">
                <h1>Booking Management</h1>
                <p>Review and manage photography reservations</p>
            </div>

            <div class="admin-profile">
                <div class="avatar">
                    <?= e(strtoupper(substr($adminName, 0, 1))) ?>
                </div>

                <div class="profile-info">
                    <strong><?= e($adminName) ?></strong>
                    <small>Administrator</small>
                </div>
            </div>
        </header>

        <div class="dashboard-body bookings-page">

            <!-- Hero banner -->
            <section class="bookings-hero">
                <div>
                    <span class="hero-label">PBMS ADMINISTRATOR</span>
                    <h2>Manage Your Bookings</h2>
                    <p>Keep every photography session organized and on schedule.</p>
                </div>

                <div class="hero-icon">
                    <i class="icon icon-calendar-check"></i>
                </div>
            </section>

            <!-- Flash message -->
            <?php if ($flash): ?>
                <div class="booking-alert <?= e($flash["type"]) ?>" role="status">
                    <?= e($flash["message"]) ?>
                </div>
            <?php endif; ?>

            <!-- Statistics -->
            <section class="booking-stats">
                <?php foreach ($statCards as $card): ?>
                    <div class="booking-stat <?= e($card[1]) ?>">
                        <div class="booking-stat-icon">
                            <i class="icon icon-<?= e($card[2]) ?>"></i>
                        </div>

                        <span><?= e($card[3]) ?></span>
                        <strong><?= $stats[$card[0]] ?></strong>
                        <small><?= e($card[4]) ?></small>
                    </div>
                <?php endforeach; ?>
            </section>

            <!-- Booking policy -->
            <section class="booking-policy">
                <div class="booking-policy-icon">
                    <i class="icon icon-calendar-clock"></i>
                </div>

                <div>
                    <h3>Photography Booking Policy</h3>
                    <p>Clients must submit reservations at least two calendar days before their event.</p>
                    <p>Every reservation requires two preparation days before the event.</p>
                    <p>Only one whole-day booking is allowed per event date.</p>
                    <p>Pending, confirmed, and completed bookings block conflicting dates.</p>
                </div>
            </section>

            <!-- Bookings panel -->
            <section class="booking-panel">

                <div class="booking-panel-header">
                    <div>
                        <h3>All Bookings</h3>
                        <p>View, search, and review client requests</p>
                    </div>

                    <div class="booking-count">
                        <?= $total ?> booking(s)
                    </div>
                </div>

                <!-- Search and filter -->
                <div class="booking-toolbar">
                    <div class="booking-search">
                        <i class="icon icon-search"></i>

                        <input type="search"
                               id="bookingSearch"
                               placeholder="Search booking, client, package..."
                               aria-label="Search bookings">
                    </div>

                    <select id="statusFilter" aria-label="Filter booking status">
                        <option value="all">All Status</option>

                        <?php foreach (["pending", "confirmed", "declined", "cancelled", "completed", "expired"] as $status): ?>
                            <option value="<?= e($status) ?>">
                                <?= e(ucfirst($status)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Bookings table -->
                <div class="booking-table-scroll">
                    <table class="booking-table">
                        <thead>
                            <tr>
                                <th>Booking ID</th>
                                <th>Client</th>
                                <th>Package</th>
                                <th>Event Date</th>
                                <th>Price</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>

                        <tbody id="bookingTableBody">

                        <?php foreach ($bookings as $b): ?>
                            <?php
                            $clientName = trim($b["first_name"] . " " . $b["last_name"]);
                            $bookingCode = $b["booking_code"] ?: "#" . $b["id"];
                            $eventDate = date("M d, Y", strtotime($b["event_date"]));
                            $price = number_format((float)$b["price"], 2);

                            $isLocked =
                                $b["event_date"] < date("Y-m-d") ||
                                in_array(
                                    $b["status"],
                                    ["completed", "expired", "cancelled"],
                                    true
                                );

                            // Calculate preparation period
                            $scheduleDate = new DateTimeImmutable($b["event_date"]);

                            $preparationStart = $scheduleDate
                                ->modify("-2 days")->format("M d, Y");

                            $preparationEnd = $scheduleDate
                                ->modify("-1 day")->format("M d, Y");

                            $preparationPeriod =
                                $preparationStart . " – " . $preparationEnd;

                            $isReserved = in_array(
                                $b["status"],
                                ["pending", "confirmed", "completed"],
                                true
                            );

                            $details = [
                                "code" => $bookingCode,
                                "client" => $clientName,
                                "email" => $b["email"],
                                "phone" => $b["phone"] ?: "Not provided",
                                "package" => $b["package_name"],
                                "price" => $price,
                                "date" => $eventDate,
                                "time" => $b["event_time"]
                                    ? date("g:i A", strtotime($b["event_time"]))
                                    : "Not specified",
                                "preparation" => $isReserved
                                    ? $preparationPeriod
                                    : "Preparation reservation released",
                                "location" => $b["location"],
                                "notes" => $b["additional_notes"] ?: "No additional notes",
                                "status" => ucfirst($b["status"])
                            ];
                            ?>

                            <tr data-status="<?= e($b["status"]) ?>">

                                <td class="booking-code">
                                    <?= e($bookingCode) ?>
                                </td>

                                <td>
                                    <div class="client-cell">
                                        <div class="client-initial">
                                            <?= e(strtoupper(substr($b["first_name"], 0, 1))) ?>
                                        </div>

                                        <div>
                                            <strong><?= e($clientName) ?></strong>
                                            <small><?= e($b["email"]) ?></small>
                                        </div>
                                    </div>
                                </td>

                                <td><?= e($b["package_name"]) ?></td>

                                <td>
                                    <span class="booking-event-date">
                                        <?= e($eventDate) ?>
                                    </span>

                                    <?php if ($isReserved): ?>
                                        <small class="booking-preparation">
                                            <i class="icon icon-calendar-clock"></i>
                                            Prep: <?= e($preparationPeriod) ?>
                                        </small>
                                    <?php else: ?>
                                        <small class="booking-preparation released">
                                            Reservation released
                                        </small>
                                    <?php endif; ?>
                                </td>

                                <td>₱<?= e($price) ?></td>

                                <td>
                                    <span class="booking-status status-<?= e($b["status"]) ?>">
                                        <?= e(ucfirst($b["status"])) ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="booking-actions">

                                        <!-- View booking -->
                                        <button type="button"
                                                class="action-btn view-btn"
                                                data-details="<?= e(json_encode(
                                                    $details,
                                                    JSON_HEX_TAG |
                                                    JSON_HEX_AMP |
                                                    JSON_HEX_APOS |
                                                    JSON_HEX_QUOT |
                                                    JSON_INVALID_UTF8_SUBSTITUTE
                                                )) ?>"
                                                title="View details">
                                            <i class="icon icon-eye"></i>
                                            View
                                        </button>

                                        <!-- Locked or editable -->
                                        <?php if ($isLocked): ?>

                                            <span class="booking-locked">
                                                <i class="icon icon-lock"></i>
                                                Locked
                                            </span>

                                        <?php elseif (in_array($b["status"], ["pending", "confirmed", "declined"], true)): ?>

                                            <button type="button"
                                                    class="action-btn edit-status-btn"
                                                    data-id="<?= (int)$b["id"] ?>"
                                                    data-status="<?= e($b["status"]) ?>"
                                                    data-code="<?= e($bookingCode) ?>"
                                                    title="Edit booking status">
                                                <i class="icon icon-pencil"></i>
                                                Edit
                                            </button>

                                        <?php endif; ?>

                                        <!-- Confirm and decline -->
                                        <?php if (!$isLocked && $b["status"] === "pending"): ?>

                                            <?php foreach (["confirm", "decline"] as $action): ?>

                                                <form method="POST" class="status-form">

                                                    <input type="hidden"
                                                           name="csrf_token"
                                                           value="<?= e($csrf) ?>">

                                                    <input type="hidden"
                                                           name="booking_id"
                                                           value="<?= (int)$b["id"] ?>">

                                                    <input type="hidden"
                                                           name="action"
                                                           value="<?= e($action) ?>">

                                                    <button type="submit"
                                                            class="action-btn <?= e($action) ?>-btn"
                                                            data-confirm="<?= e(
                                                                $action === "confirm"
                                                                ? "Confirm this booking and reserve its preparation period?"
                                                                : "Decline this booking and release its reservation?"
                                                            ) ?>">

                                                        <i class="icon icon-<?= $action === "confirm" ? "check" : "x" ?>"></i>
                                                        <?= e(ucfirst($action)) ?>

                                                    </button>
                                                </form>

                                            <?php endforeach; ?>

                                        <?php endif; ?>

                                    </div>
                                </td>
                            </tr>

                        <?php endforeach; ?>
                        </tbody>
                    </table>

                    <!-- Empty database -->
                    <?php if (empty($bookings)): ?>
                        <div class="booking-empty">
                            <i class="icon icon-calendar-x"></i>
                            <h4>No bookings yet</h4>
                            <p>Client reservations will appear here once bookings are created.</p>
                        </div>
                    <?php endif; ?>

                    <!-- Empty search results -->
                    <div id="noSearchResults" class="booking-empty" hidden>
                        <i class="icon icon-search-x"></i>
                        <h4>No matching bookings</h4>
                        <p>Try another search or status.</p>
                    </div>

                </div>
            </section>
        </div>
    </main>
</div>

<!-- Booking details modal -->
<div class="booking-modal" id="bookingModal" hidden>
    <div class="modal-overlay" id="modalOverlay"></div>

    <div class="modal-box"
         role="dialog"
         aria-modal="true"
         aria-labelledby="modalTitle">

        <div class="modal-header">
            <div>
                <span class="modal-eyebrow">BOOKING INFORMATION</span>
                <h3 id="modalTitle">Booking Details</h3>
            </div>

            <button type="button"
                    id="closeModal"
                    class="modal-close"
                    aria-label="Close booking details">
                <i class="icon icon-x"></i>
            </button>
        </div>

        <div class="modal-content">

            <?php
            $modalDetails = [
                ["Booking ID", "detailCode"],
                ["Client", "detailClient"],
                ["Email", "detailEmail"],
                ["Phone", "detailPhone"],
                ["Package", "detailPackage"],
                ["Price", "detailPrice"],
                ["Event Date", "detailDate"],
                ["Event Start Time", "detailTime"]
            ];
            ?>

            <?php foreach ($modalDetails as $detail): ?>
                <div class="modal-detail">
                    <span><?= e($detail[0]) ?></span>
                    <strong id="<?= e($detail[1]) ?>"></strong>
                </div>
            <?php endforeach; ?>

            <div class="modal-detail">
                <span>Coverage</span>
                <strong>Whole-day booking</strong>
            </div>

            <div class="modal-detail">
                <span>Preparation Period</span>
                <strong id="detailPreparation">—</strong>
            </div>

            <div class="modal-detail">
                <span>Location</span>
                <strong id="detailLocation"></strong>
            </div>

            <div class="modal-detail">
                <span>Status</span>
                <strong id="detailStatus"></strong>
            </div>

            <div class="modal-detail full">
                <span>Additional Notes</span>
                <strong id="detailNotes"></strong>
            </div>

        </div>

        <div class="modal-footer">
            <button type="button"
                    class="modal-done"
                    id="modalDone">
                Close
            </button>
        </div>
    </div>
</div>

<!-- Edit booking status dialog -->
<dialog id="editStatusDialog" aria-labelledby="editStatusTitle">

    <form method="POST" id="editStatusForm">

        <h3 id="editStatusTitle">Edit Booking Status</h3>
        <p id="editStatusCode"></p>

        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="edit_status">
        <input type="hidden" name="booking_id" id="editBookingId">
        <input type="hidden" name="old_status" id="editOldStatus">

        <label for="editNewStatus">New booking status</label>

        <select name="new_status" id="editNewStatus" required>
            <option value="pending">Pending</option>
            <option value="confirmed">Confirmed</option>
            <option value="declined">Declined</option>
        </select>

        <p>Restoring a reservation requires an available event date and preparation period.</p>

        <div class="edit-status-footer">
            <button type="button" id="cancelEditStatus">
                Cancel
            </button>

            <button type="submit" id="saveEditStatus">
                Save Changes
            </button>
        </div>

    </form>
</dialog>

<script>
(() => {
    const dialog = document.getElementById('editStatusDialog');
    const form = document.getElementById('editStatusForm');
    const select = document.getElementById('editNewStatus');
    const save = document.getElementById('saveEditStatus');

    document.querySelectorAll('.edit-status-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            document.getElementById('editBookingId').value = btn.dataset.id;
            document.getElementById('editOldStatus').value = btn.dataset.status;

            document.getElementById('editStatusCode').textContent =
                btn.dataset.code + ' · Current: ' + btn.dataset.status;

            select.value = btn.dataset.status;
            save.disabled = true;
            dialog.showModal();
        });
    });

    select.addEventListener('change', () => {
        save.disabled =
            select.value === document.getElementById('editOldStatus').value;
    });

    document.getElementById('cancelEditStatus').addEventListener('click', () => {
        dialog.close();
    });

    form.addEventListener('submit', event => {
        if (save.disabled || !confirm('Save this booking status change?')) {
            event.preventDefault();
            return;
        }

        save.disabled = true;
    });
})();
</script>

<script src="../assets/js/bookings.js?v=2"></script>

</body>
</html>