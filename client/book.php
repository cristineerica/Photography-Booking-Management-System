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

$clientId = (int) $_SESSION["user_id"];

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function postText($key) {
    $value = $_POST[$key] ?? "";
    return is_string($value) ? trim($value) : "";
}

/* EARLIEST BOOKING DATE */
function minimumBookingDate() {
    return (new DateTimeImmutable("today"))
        ->modify("+2 days")
        ->format("Y-m-d");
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

/* SECURITY TOKEN */
if (empty($_SESSION["booking_csrf"])) {
    $_SESSION["booking_csrf"] = bin2hex(random_bytes(32));
}

/* DEFAULT VALUES */
$errors = [];
$success = $_SESSION["booking_success"] ?? "";
unset($_SESSION["booking_success"]);

$packageId = (int)($_GET["package_id"] ?? 0);
$eventDate = "";
$eventTime = "";
$location = "";
$additionalNotes = "";

$packages = [];
$priceDetails = [];
$reservedDates = [];
$preparationDates = [];
$unavailableDates = [];
$availabilityReady = true;
$minDate = minimumBookingDate();

/* RETRIEVE ACTIVE PACKAGES */
try {
    $result = $conn->query(
        "SELECT id, package_name, description, price
         FROM packages
         WHERE status = 'active'
         ORDER BY package_name ASC"
    );

    while ($row = $result->fetch_assoc()) {
        $packages[(int)$row["id"]] = $row;
    }

    /* RETRIEVE PACKAGE PRICING DETAILS */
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
    error_log("Package Error: " . $exception->getMessage());
    $errors[] = "Unable to load photography packages.";
    $availabilityReady = false;
}

/* RETRIEVE RESERVED AND PREPARATION DATES */
function loadBookingDates($conn) {
    $reserved = [];
    $preparation = [];
    $unavailable = [];

    $startDate = (new DateTimeImmutable("today"))
        ->modify("-2 days")
        ->format("Y-m-d");

    $stmt = $conn->prepare(
        "SELECT DISTINCT event_date
         FROM bookings
         WHERE event_date >= ?
         AND status IN ('pending', 'confirmed', 'completed')
         ORDER BY event_date ASC"
    );

    $stmt->bind_param("s", $startDate);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $reserved[] = $row["event_date"];
    }

    $stmt->close();

    foreach ($reserved as $date) {
        $bookingDate = new DateTimeImmutable($date);

        $preparation[] = $bookingDate
            ->modify("-1 day")->format("Y-m-d");

        $preparation[] = $bookingDate
            ->modify("-2 days")->format("Y-m-d");

        /*
         * Also prevent a new reservation from placing
         * its preparation period over an earlier booking.
         */
        for ($i = -2; $i <= 2; $i++) {
            $unavailable[] = $bookingDate
                ->modify(sprintf("%+d days", $i))
                ->format("Y-m-d");
        }
    }

    $preparation = array_values(array_diff(
        array_unique($preparation),
        $reserved
    ));

    $unavailable = array_values(array_unique($unavailable));

    sort($reserved);
    sort($preparation);
    sort($unavailable);

    return [
        "reserved" => $reserved,
        "preparation" => $preparation,
        "unavailable" => $unavailable
    ];
}

try {
    $dates = loadBookingDates($conn);
    $reservedDates = $dates["reserved"];
    $preparationDates = $dates["preparation"];
    $unavailableDates = $dates["unavailable"];

} catch (mysqli_sql_exception $exception) {
    error_log("Availability Error: " . $exception->getMessage());
    $errors[] = "Unable to check booking availability.";
    $availabilityReady = false;
}

/* PROCESS BOOKING FORM */
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $packageId = filter_var(
        $_POST["package_id"] ?? 0,
        FILTER_VALIDATE_INT
    );

    $eventDate = postText("event_date");
    $eventTime = postText("event_time");
    $location = postText("location");
    $additionalNotes = postText("additional_notes");
    $token = $_POST["csrf_token"] ?? "";

    /* VALIDATE SECURITY TOKEN */
    if (!is_string($token) ||
        !hash_equals($_SESSION["booking_csrf"], $token)) {
        $errors[] = "Invalid request. Please refresh the page.";
    }

    /* VALIDATE PACKAGE */
    if (!$packageId || !isset($packages[$packageId])) {
        $errors[] = "Please select an available photography package.";
    }

    /* VALIDATE EVENT DATE AND TIME */
    $schedule = DateTimeImmutable::createFromFormat(
        "!Y-m-d H:i",
        $eventDate . " " . $eventTime
    );

    if (!$schedule ||
        $schedule->format("Y-m-d H:i") !==
        $eventDate . " " . $eventTime) {

        $errors[] = "Please select a valid event date and time.";

    } elseif ($schedule <= new DateTimeImmutable()) {

        $errors[] = "Your event schedule must be in the future.";

    } elseif ($eventDate < minimumBookingDate()) {

        $errors[] = "Bookings must be made at least two calendar days in advance.";
    }

    /* OPTION C: CHECK BOOKING AND PREPARATION CONFLICTS */
    if (in_array($eventDate, $reservedDates, true)) {

        $errors[] = "This date is already reserved.";

    } elseif (in_array($eventDate, $preparationDates, true)) {

        $errors[] = "This date is blocked for photography preparation. Please choose another date.";

    } elseif (in_array($eventDate, $unavailableDates, true)) {

        $errors[] = "The required preparation period overlaps an existing booking. Please choose another date.";
    }

    /* VALIDATE LOCATION */
    if ($location === "") {
        $errors[] = "Please enter your event location.";
    } elseif (mb_strlen($location) > 255) {
        $errors[] = "Location must not exceed 255 characters.";
    }

    /* VALIDATE ADDITIONAL NOTES */
    if (mb_strlen($additionalNotes) > 2000) {
        $errors[] = "Additional notes must not exceed 2000 characters.";
    }

    /* SAVE BOOKING */
    if (empty($errors) && $availabilityReady) {

        $bookingCode = "PBMS-" . date("Ymd") . "-" .
            strtoupper(bin2hex(random_bytes(5)));

        $status = "pending";
        $notes = $additionalNotes === "" ? null : $additionalNotes;

        /*
         * GLOBAL BOOKING LOCK
         * Prevents simultaneous bookings on nearby dates
         * from bypassing the preparation restriction.
         */
        $lockName = "pbms_v2_booking_schedule";
        $lockAcquired = false;
        $saved = false;
        $transactionStarted = false;

        try {
            $lockStmt = $conn->prepare(
                "SELECT GET_LOCK(?, 10) AS acquired"
            );
            $lockStmt->bind_param("s", $lockName);
            $lockStmt->execute();
            $lockResult = $lockStmt->get_result()->fetch_assoc();
            $lockStmt->close();

            $lockAcquired =
                (int)($lockResult["acquired"] ?? 0) === 1;

            if (!$lockAcquired) {
                $errors[] = "The booking system is currently busy. Please try again.";

            } else {

                /* RECHECK CONFLICTS AFTER LOCKING */
                $checkStmt = $conn->prepare(
                    "SELECT id
                     FROM bookings
                     WHERE event_date BETWEEN
                         DATE_SUB(?, INTERVAL 2 DAY)
                         AND DATE_ADD(?, INTERVAL 2 DAY)
                     AND status IN (
                         'pending',
                         'confirmed',
                         'completed'
                     )
                     LIMIT 1"
                );

                $checkStmt->bind_param(
                    "ss",
                    $eventDate,
                    $eventDate
                );

                $checkStmt->execute();
                $existingBooking =
                    $checkStmt->get_result()->fetch_assoc();

                $checkStmt->close();

                if ($existingBooking) {

                    $errors[] = "Your selected date conflicts with an existing reservation or its preparation period. Please choose another date.";

                } elseif ($eventDate < minimumBookingDate()) {

                    $errors[] = "Bookings must be made at least two calendar days in advance.";

                } else {

                    /* INSERT BOOKING AND NOTIFICATION TOGETHER */
                    $conn->begin_transaction();
                    $transactionStarted = true;
                    $stmt = $conn->prepare(
                        "INSERT INTO bookings (
                            booking_code,
                            client_id,
                            package_id,
                            event_date,
                            event_time,
                            location,
                            additional_notes,
                            status
                        )
                        SELECT ?, ?, id, ?, ?, ?, ?, ?
                        FROM packages
                        WHERE id = ?
                        AND status = 'active'"
                    );

                    $stmt->bind_param(
                        "sisssssi",
                        $bookingCode,
                        $clientId,
                        $eventDate,
                        $eventTime,
                        $location,
                        $notes,
                        $status,
                        $packageId
                    );

                    $stmt->execute();
                    $inserted = $stmt->affected_rows === 1;
                    $bookingId = (int)$conn->insert_id;
                    $stmt->close();

                    if (!$inserted) {
                        $conn->rollback();
                        $transactionStarted = false;
                        $errors[] = "The selected package is no longer available.";
                    } else {
                        $title = "Booking Request Submitted";
                        $message = "Your booking " . $bookingCode .
                            " for " . date("M d, Y", strtotime($eventDate)) .
                            " has been received and is awaiting administrator approval.";
                        $notification = $conn->prepare(
                            "INSERT INTO notifications (user_id, booking_id, title, message, is_read, created_at)
                             VALUES (?, ?, ?, ?, 0, NOW())"
                        );
                        $notification->bind_param("iiss", $clientId, $bookingId, $title, $message);
                        $notification->execute();
                        $notification->close();

                        /* NOTIFY ALL ACTIVE ADMINISTRATORS */
                        $adminTitle = "New Booking Request";
                        $adminMessage = $fullName . " submitted a booking for " .
                            $packages[$packageId]["package_name"] . " on " .
                            date("M d, Y", strtotime($eventDate)) .
                            ". Booking code: " . $bookingCode . ". Awaiting approval.";
                        $adminNotification = $conn->prepare(
                            "INSERT INTO notifications
                                (user_id, booking_id, title, message, is_read, created_at)
                             SELECT id, ?, ?, ?, 0, NOW()
                             FROM users
                             WHERE role = 'admin' AND account_status = 'active'"
                        );
                        $adminNotification->bind_param("iss", $bookingId, $adminTitle, $adminMessage);
                        $adminNotification->execute();
                        $adminNotification->close();

                        $conn->commit();
                        $transactionStarted = false;
                        $saved = true;
                    }
                }
            }

        } catch (Throwable $exception) {
            $saved = false;
            if ($transactionStarted) {
                try {
                    $conn->rollback();
                } catch (Throwable $rollbackError) {
                    error_log("Booking rollback error: " . $rollbackError->getMessage());
                }
            }
            error_log("Booking Error: " . $exception->getMessage());
            $errors[] = "Unable to submit booking. Please try again.";

        } finally {

            if ($lockAcquired) {
                try {
                    $releaseStmt = $conn->prepare(
                        "SELECT RELEASE_LOCK(?)"
                    );
                    $releaseStmt->bind_param("s", $lockName);
                    $releaseStmt->execute();
                    $releaseStmt->close();

                } catch (mysqli_sql_exception $exception) {
                    error_log("Lock Release Error: " . $exception->getMessage());
                }
            }
        }

        /* SUCCESSFUL BOOKING */
        if ($saved) {

            $_SESSION["booking_success"] =
                "Booking submitted successfully! Your booking code is " .
                $bookingCode .
                ". Your event date and preparation period are now reserved while waiting for admin approval.";

            $_SESSION["booking_csrf"] =
                bin2hex(random_bytes(32));

            header("Location: book.php");
            exit;
        }

        /* REFRESH AVAILABILITY AFTER FAILED SUBMISSION */
        try {
            $dates = loadBookingDates($conn);
            $reservedDates = $dates["reserved"];
            $preparationDates = $dates["preparation"];
            $unavailableDates = $dates["unavailable"];

        } catch (mysqli_sql_exception $exception) {
            error_log($exception->getMessage());
            $availabilityReady = false;
            $errors[] = "Unable to refresh availability.";
        }
    }
}

/* SELECTED PACKAGE DETAILS */
$selectedPackage = $packages[$packageId] ?? null;
$selectedDetails = $priceDetails[$packageId] ?? [];

$selectedPrice = $selectedPackage
    ? number_format((float)$selectedPackage["price"], 2)
    : "0.00";

$selectedCoverage = $selectedPackage
    ? "Whole-day booking"
    : "—";

$minDate = minimumBookingDate();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book a Session | PBMS Client</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/lucide-static@latest/font/lucide.css">

    <link rel="stylesheet" href="../assets/css/client-dashboard.css?v=2">
    <link rel="stylesheet" href="../assets/css/client-book.css?v=2">

    <style>
        /* BOOKING RESTRICTION NOTICE */
        .cb-booking-policy {
            display: flex;
            gap: 12px;
            align-items: flex-start;
            padding: 14px;
            margin-bottom: 18px;
            background: #f5edfc;
            border: 1px solid #e3d5f2;
            border-radius: 10px;
        }
        .cb-policy-icon {
            display: grid;
            place-items: center;
            width: 38px;
            height: 38px;
            flex-shrink: 0;
            background: #e9dbf8;
            color: #7549bd;
            border-radius: 9px;
            font-size: 20px;
        }
        .cb-booking-policy h3 {
            margin: 0 0 7px;
            color: #593297;
            font-size: 13px;
            font-weight: 700;
        }
        .cb-booking-policy p {
            margin: 0 0 5px;
            color: #746780;
            font-size: 11px;
            line-height: 1.7;
        }

        /* PRICING BREAKDOWN */
        .cb-price-breakdown {
            margin: 16px 0;
            padding: 14px;
            background: #faf7fd;
            border: 1px solid #e4d6f2;
            border-radius: 10px;
        }
        .cb-price-breakdown h3 {
            display: flex;
            align-items: center;
            gap: 7px;
            margin: 0 0 10px;
            font-size: 13px;
            font-weight: 700;
            color: #7549bd;
        }
        .cb-price-breakdown p {
            margin: 0 0 8px;
            color: #746780;
            font-size: 11px;
            line-height: 1.6;
        }
        .cb-cost-item {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 10px;
            padding: 10px 0;
            border-bottom: 1px solid #eee5f5;
            font-size: 12px;
            line-height: 1.6;
        }
        .cb-cost-item:last-child {
            border-bottom: none;
        }
        .cb-cost-item span {
            flex: 1;
            min-width: 0;
            color: #746780;
            overflow-wrap: anywhere;
        }
        .cb-cost-item strong {
            flex-shrink: 0;
            color: #593297;
            font-size: 11px;
            font-weight: 600;
        }

        /* EARLIEST BOOKING DATE */
        .cb-earliest-date {
            display: flex;
            align-items: center;
            gap: 7px;
            padding: 10px;
            margin-bottom: 15px;
            background: #fff9ed;
            border: 1px solid #eadfc9;
            border-radius: 7px;
            color: #8c672c;
            font-size: 11px;
            line-height: 1.6;
        }
        .cb-earliest-date .icon {
            flex-shrink: 0;
            font-size: 16px;
        }

        /* DATE VALIDATION */
        #dateAvailability {
            display: block;
            line-height: 1.6;
            margin-top: 6px;
        }
        #dateAvailability.is-error {
            color: #c0394b;
            font-weight: 600;
        }
        #dateAvailability.is-success {
            color: #27865d;
            font-weight: 600;
        }
        #eventDate.is-invalid {
            border-color: #d95b6a;
            background: #fff7f8;
        }
        .cb-reminder p {
            margin-bottom: 7px;
        }
        .cb-submit-btn:disabled {
            opacity: .55;
            cursor: not-allowed;
        }
    </style>
</head>

<body class="cd-body">
<div class="cd-layout">

    <?php require __DIR__ . "/includes/sidebar.php"; ?>

    <main class="cd-main cd-inner-page">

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

            <strong>Book a Session</strong>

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
                <h1>Book a Session</h1>
                <p>Let us capture your special moments.</p>
            </div>

            <div class="cd-welcome-account">
                <div class="cd-account-info">
                    <div class="cd-avatar"><?= e($initial) ?></div>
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

        <!-- SUCCESS MESSAGE -->
        <?php if ($success !== ""): ?>
            <div class="cb-alert cb-success" role="status">
                <i class="icon icon-circle-check"></i>
                <span><?= e($success) ?></span>
            </div>
        <?php endif; ?>

        <!-- ERROR MESSAGES -->
        <?php if (!empty($errors)): ?>
            <div class="cb-alert cb-error" role="alert">
                <?php foreach ($errors as $error): ?>
                    <p><?= e($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- BOOKING CONTENT -->
        <div class="cb-grid">

            <!-- BOOKING FORM -->
            <section class="cd-panel cb-form-panel">

                <div class="cd-panel-heading">
                    <div>
                        <h2>Booking Details</h2>
                        <p>Complete the information below.</p>
                    </div>
                    <div class="cd-panel-icon">
                        <i class="icon icon-calendar-plus"></i>
                    </div>
                </div>

                <!-- BOOKING POLICY -->
                <div class="cb-booking-policy">
                    <div class="cb-policy-icon">
                        <i class="icon icon-calendar-clock"></i>
                    </div>
                    <div>
                        <h3>Booking Policy</h3>
                        <p>Book at least two calendar days before your event.</p>
                        <p>Two days before each reservation are blocked for preparation.</p>
                        <p>New preparation periods must not overlap another event.</p>
                        <p>Only one photography booking is accepted per event date.</p>
                    </div>
                </div>

                <form action="book.php"
                      method="POST"
                      id="bookingForm"
                      class="cb-form"
                      data-min-date="<?= e($minDate) ?>"
                      data-availability-ready="<?= $availabilityReady ? "1" : "0" ?>"
                      data-unavailable-dates="<?= e(json_encode($unavailableDates)) ?>"
                      data-reserved-dates="<?= e(json_encode($reservedDates)) ?>"
                      data-preparation-dates="<?= e(json_encode($preparationDates)) ?>">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e($_SESSION["booking_csrf"]) ?>">

                    <!-- PHOTOGRAPHY PACKAGE -->
                    <div class="cb-form-group">
                        <label for="packageId">
                            Photography Package
                            <span class="cb-required">*</span>
                        </label>

                        <select name="package_id" id="packageId" required>

                            <option value="">
                                Select a photography package
                            </option>

                            <?php foreach ($packages as $package): ?>

                                <option
                                    value="<?= (int)$package["id"] ?>"
                                    data-name="<?= e($package["package_name"]) ?>"
                                    data-price="<?= e($package["price"]) ?>"
                                    data-description="<?= e($package["description"]) ?>"
                                    data-price-details="<?= e(json_encode(
                                        $priceDetails[(int)$package["id"]] ?? []
                                    )) ?>"
                                    <?= $packageId === (int)$package["id"] ? "selected" : "" ?>>

                                    <?= e($package["package_name"]) ?>
                                    — ₱<?= number_format((float)$package["price"], 2) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                        <?php if (empty($packages)): ?>
                            <small>No available packages at the moment.</small>
                        <?php endif; ?>
                    </div>

                    <!-- BOOKING COVERAGE -->
                    <div class="cb-form-group">
                        <small>
                            <i class="icon icon-calendar-days"></i>
                            Each booking reserves the entire event date.
                        </small>
                    </div>

                    <!-- EARLIEST POSSIBLE BOOKING DATE -->
                    <div class="cb-earliest-date">
                        <i class="icon icon-calendar-clock"></i>
                        <span>
                            Earliest permitted event date:
                            <strong>
                                <?= date("M d, Y", strtotime($minDate)) ?>
                            </strong>
                            (subject to availability)
                        </span>
                    </div>

                    <!-- EVENT DATE AND TIME -->
                    <div class="cb-form-row">

                        <div class="cb-form-group">
                            <label for="eventDate">
                                Event Date
                                <span class="cb-required">*</span>
                            </label>

                            <input type="date"
                                   name="event_date"
                                   id="eventDate"
                                   min="<?= e($minDate) ?>"
                                   value="<?= e($eventDate) ?>"
                                   aria-describedby="dateAvailability"
                                   required>

                            <small id="dateAvailability"
                                   aria-live="polite">
                                Choose a date that does not conflict with existing bookings.
                            </small>
                        </div>

                        <div class="cb-form-group">
                            <label for="eventTime">
                                Event Start Time
                                <span class="cb-required">*</span>
                            </label>

                            <input type="time"
                                   name="event_time"
                                   id="eventTime"
                                   value="<?= e($eventTime) ?>"
                                   required>

                            <small>What time will your event start?</small>
                        </div>

                    </div>

                    <!-- PSGC EVENT LOCATION -->
                    <div class="cb-form-group" id="psgcFields" hidden>
                        <label for="psgcRegion">Region</label>
                        <select id="psgcRegion" disabled><option value="">Select region</option></select>
                        <label for="psgcProvince">Province (if applicable)</label>
                        <select id="psgcProvince" disabled><option value="">Select province</option></select>
                        <label for="psgcMunicipality">City / Municipality</label>
                        <select id="psgcMunicipality" disabled><option value="">Select city or municipality</option></select>
                        <label for="psgcBarangay">Barangay</label>
                        <select id="psgcBarangay" disabled><option value="">Select barangay</option></select>
                        <label for="psgcVenue">Specific venue / landmark</label>
                        <input type="text" id="psgcVenue" maxlength="150" placeholder="Enter venue or landmark" disabled>
                        <small id="psgcStatus" role="status" aria-live="polite">Powered by PSGC Cloud API</small>
                    </div>
                    <div class="cb-form-group">
                        <label for="location">Complete Event Address <span class="cb-required">*</span></label>
                        <input type="text" name="location" id="location" maxlength="255"
                               placeholder="Enter venue or complete address" value="<?= e($location) ?>" required>
                        <small>Enter your complete address manually or use the location selector when available.</small>
                    </div>

                    <!-- ADDITIONAL NOTES -->
                    <div class="cb-form-group">
                        <label for="additionalNotes">
                            Additional Notes
                            <span class="cb-optional">(Optional)</span>
                        </label>

                        <textarea name="additional_notes"
                                  id="additionalNotes"
                                  rows="3"
                                  maxlength="2000"
                                  placeholder="Tell us about your event or special requests..."><?= e($additionalNotes) ?></textarea>

                        <small>
                            Include any important details for your photographer.
                        </small>
                    </div>

                    <!-- FORM ACTIONS -->
                    <div class="cb-form-actions">

                        <a href="dashboard.php" class="cd-secondary-btn">
                            Cancel
                        </a>

                        <button type="submit"
                                class="cb-submit-btn"
                                id="submitBooking"
                                <?= empty($packages) || !$availabilityReady
                                    ? "disabled" : "" ?>>

                            <i class="icon icon-calendar-check"></i>
                            Submit Booking Request
                            <i class="icon icon-arrow-right"></i>

                        </button>
                    </div>

                </form>
            </section>

            <!-- RIGHT PANEL -->
            <div class="cb-right-panel">

                <!-- BOOKING SUMMARY -->
                <section class="cd-panel cb-summary-panel">

                    <div class="cd-panel-heading">
                        <div>
                            <h2>Booking Summary</h2>
                            <p>Review your selected package.</p>
                        </div>

                        <div class="cd-panel-icon">
                            <i class="icon icon-receipt"></i>
                        </div>
                    </div>

                    <!-- SELECTED PACKAGE -->
                    <div class="cb-package-preview">

                        <div class="cb-package-icon">
                            <i class="icon icon-camera"></i>
                        </div>

                        <h3 id="summaryName">
                            <?= e($selectedPackage["package_name"]
                                ?? "No package selected") ?>
                        </h3>

                        <p id="summaryDescription">
                            <?= e($selectedPackage["description"]
                                ?? "Select a package to view its details.") ?>
                        </p>

                    </div>

                    <!-- SUMMARY DETAILS -->
                    <div class="cb-summary-details">

                        <div class="cb-summary-row">
                            <span>
                                <i class="icon icon-calendar-check"></i>
                                Coverage
                            </span>
                            <strong id="summaryDuration">
                                <?= e($selectedCoverage) ?>
                            </strong>
                        </div>

                        <div class="cb-summary-row">
                            <span>
                                <i class="icon icon-calendar-days"></i>
                                Event Date
                            </span>
                            <strong id="summaryDate">
                                <?= e($eventDate ?: "Not selected") ?>
                            </strong>
                        </div>

                        <div class="cb-summary-row">
                            <span>
                                <i class="icon icon-clock"></i>
                                Start Time
                            </span>
                            <strong id="summaryTime">
                                <?= e($eventTime ?: "Not selected") ?>
                            </strong>
                        </div>

                        <div class="cb-summary-row">
                            <span>
                                <i class="icon icon-calendar-clock"></i>
                                Preparation Period
                            </span>
                            <strong id="summaryPreparation">
                                Not selected
                            </strong>
                        </div>

                    </div>

                    <!-- PACKAGE PRICING BREAKDOWN -->
                    <div class="cb-price-breakdown">

                        <h3>
                            <i class="icon icon-receipt-text"></i>
                            Pricing Breakdown
                        </h3>

                        <p>Individual services included in your package.</p>

                        <div id="summaryPriceDetails">

                            <?php if (!empty($selectedDetails)): ?>

                                <?php foreach ($selectedDetails as $detail): ?>
                                    <div class="cb-cost-item">
                                        <span><?= e($detail["item_name"]) ?></span>
                                        <strong>
                                            ₱<?= number_format((float)$detail["amount"], 2) ?>
                                        </strong>
                                    </div>
                                <?php endforeach; ?>

                            <?php elseif ($selectedPackage): ?>

                                <p>Detailed pricing inclusions will be available soon.</p>

                            <?php else: ?>

                                <p>Select a package to view its pricing breakdown.</p>

                            <?php endif; ?>

                        </div>
                    </div>

                    <!-- ESTIMATED TOTAL -->
                    <div class="cb-summary-total">
                        <span>Estimated Total</span>
                        <strong id="summaryPrice">
                            ₱<?= e($selectedPrice) ?>
                        </strong>
                    </div>

                </section>

                <!-- BOOKING REMINDER -->
                <section class="cb-reminder">

                    <div class="cb-reminder-icon">
                        <i class="icon icon-info"></i>
                    </div>

                    <div>
                        <h3>Important Reminder</h3>

                        <p>
                            Submit your booking at least two calendar days
                            before your preferred event date.
                        </p>

                        <p>
                            Two preparation days are reserved before every
                            photography booking.
                        </p>

                        <p>
                            Pending, confirmed, and completed bookings
                            prevent conflicting reservations.
                        </p>

                        <p>
                            Your booking remains pending until approved
                            by the administrator.
                        </p>

                        <p>
                            Cancelled or declined bookings release their
                            restrictions unless another reservation
                            requires those dates.
                        </p>
                    </div>

                </section>
            </div>
        </div>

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

<script src="../assets/js/client-dashboard.js?v=1"></script>
<script src="../assets/js/client-book.js?v=4"></script>

</body>
</html>