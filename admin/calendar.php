<?php
session_start();

if (!isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . "/../config/db.php";
date_default_timezone_set("Asia/Manila");
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$adminName = $_SESSION["first_name"] ?? "Admin";
$today = date("Y-m-d");
$currentMonth = date("Y-m");
$minDate = (new DateTimeImmutable("today"))
    ->modify("+2 days")->format("Y-m-d");

/* RETRIEVE ACTIVE BOOKING SCHEDULES */
try {
    $bookings = $conn->query("
        SELECT b.id, b.booking_code, b.event_date,
               b.event_time, b.location, b.additional_notes,
               b.status,
               CONCAT_WS(' ', u.first_name,
                   NULLIF(u.middle_name, ''), u.last_name
               ) AS client_name,
               p.package_name
        FROM bookings b
        LEFT JOIN users u ON b.client_id = u.id
        LEFT JOIN packages p ON b.package_id = p.id
        WHERE b.status IN ('pending', 'confirmed', 'completed')
        ORDER BY b.event_date ASC, b.event_time ASC
    ")->fetch_all(MYSQLI_ASSOC);

} catch (Throwable $exception) {
    error_log("Calendar error: " . $exception->getMessage());
    http_response_code(500);
    exit("Unable to load booking schedules.");
}

/* OPTION C - PREPARATION AND RESERVED DATES */
$reservedDates = [];
$preparationDates = [];
$conflictDates = [];

foreach ($bookings as &$booking) {
    $date = new DateTimeImmutable($booking["event_date"]);

    $firstPreparation = $date
        ->modify("-2 days")->format("Y-m-d");

    $secondPreparation = $date
        ->modify("-1 day")->format("Y-m-d");

    $booking["preparation_start"] = $firstPreparation;
    $booking["preparation_end"] = $secondPreparation;

    $reservedDates[] = $booking["event_date"];

    foreach ([$firstPreparation, $secondPreparation] as $prepDate) {
        $preparationDates[$prepDate][] = [
            "booking_id" => (int)$booking["id"],
            "event_date" => $booking["event_date"],
            "package_name" => $booking["package_name"],
            "status" => $booking["status"]
        ];
    }

    /* DATES THAT WOULD OVERLAP AN EXISTING SESSION */
    for ($i = 1; $i <= 2; $i++) {
        $conflictDate = $date
            ->modify("+$i days")->format("Y-m-d");

        $conflictDates[$conflictDate][] = [
            "booking_id" => (int)$booking["id"],
            "event_date" => $booking["event_date"],
            "package_name" => $booking["package_name"]
        ];
    }
}
unset($booking);

$reservedDates = array_values(array_unique($reservedDates));

/* CALENDAR STATISTICS */
$monthlyBookings = 0;
$confirmedBookings = 0;
$pendingBookings = 0;
$todayBookings = 0;
$monthlyPreparation = 0;

foreach ($bookings as $booking) {
    if (substr($booking["event_date"], 0, 7) === $currentMonth) {
        $monthlyBookings++;

        if ($booking["status"] === "confirmed") {
            $confirmedBookings++;
        }

        if ($booking["status"] === "pending") {
            $pendingBookings++;
        }
    }

    if ($booking["event_date"] === $today &&
        $booking["status"] === "confirmed") {
        $todayBookings++;
    }
}

foreach (array_keys($preparationDates) as $date) {
    if (substr($date, 0, 7) === $currentMonth) {
        $monthlyPreparation++;
    }
}

/* UPCOMING CONFIRMED SESSIONS */
$upcoming = array_slice(array_values(array_filter(
    $bookings,
    function ($booking) use ($today) {
        return $booking["status"] === "confirmed" &&
               $booking["event_date"] >= $today;
    }
)), 0, 5);

/* STATISTICS CARDS */
$statCards = [
    ["purple-card", "calendar-days", "This Month",
        $monthlyBookings, "Monthly booking schedules"],
    ["orange-card", "clock", "Pending",
        $pendingBookings, "Awaiting confirmation this month"],
    ["green-card", "circle-check", "Confirmed",
        $confirmedBookings, "Approved sessions this month"],
    ["blue-card", "camera", "Today's Sessions",
        $todayBookings, "Confirmed sessions today"]
];

/* CALENDAR POLICY DATA FOR JAVASCRIPT */
$calendarPolicy = [
    "today" => $today,
    "minimum_date" => $minDate,
    "advance_days" => 2,
    "preparation_days" => 2,
    "reserved_dates" => $reservedDates,
    "preparation_dates" => (object)$preparationDates,
    "conflict_dates" => (object)$conflictDates
];

$jsonFlags = JSON_HEX_TAG |
             JSON_HEX_AMP |
             JSON_HEX_APOS |
             JSON_HEX_QUOT |
             JSON_INVALID_UTF8_SUBSTITUTE;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PBMS | Calendar Management</title>

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/lucide-static@latest/font/lucide.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="../assets/css/admin-layout.css">
    <link rel="stylesheet" href="../assets/css/admin-banners.css">
    <link rel="stylesheet" href="../assets/css/calendar.css?v=1">

    <style>
        .calendar-policy {
            display: flex;
            align-items: flex-start;
            gap: 13px;
            padding: 16px;
            margin-bottom: 20px;
            border: 1px solid #e4d5f3;
            border-radius: 12px;
            background: #f8f3fd;
        }

        .calendar-policy-icon {
            width: 42px;
            height: 42px;
            flex-shrink: 0;
            display: grid;
            place-items: center;
            border-radius: 10px;
            background: #eadcf9;
            color: #7549bd;
            font-size: 21px;
        }

        .calendar-policy-content {
            flex: 1;
            min-width: 0;
        }

        .calendar-policy h3 {
            color: #593297;
            font-size: 14px;
            margin: 0 0 7px;
        }

        .calendar-policy p {
            color: #746780;
            font-size: 12px;
            line-height: 1.7;
            margin: 0 0 5px;
        }

        .calendar-policy-summary {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 10px;
        }

        .calendar-policy-tag {
            padding: 7px 11px;
            color: #7549bd;
            background: #eee3fa;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 600;
        }

        .calendar-legend {
            flex-wrap: wrap;
            gap: 12px;
        }

        .calendar-legend .legend-dot.preparation {
            background: #9566cf;
        }

        .calendar-legend .legend-dot.conflict {
            background: #ca7b91;
        }

        .calendar-legend .legend-dot.advance {
            background: #e4b65c;
        }

        .calendar-legend .legend-dot.available {
            background: #73b996;
        }

        .calendar-legend .legend-dot.past {
            background: #b9b6bf;
        }

        .calendar-preparation-event {
            display: block;
            width: 100%;
            padding: 7px;
            margin-top: 4px;
            border: 1px solid #ddc8f5;
            border-radius: 6px;
            background: #eee3fa;
            color: #7549bd;
            text-align: left;
            font-family: inherit;
            font-size: 10px;
            line-height: 1.5;
            overflow-wrap: anywhere;
            cursor: pointer;
        }

        .calendar-preparation-event:hover {
            background: #e1cef5;
        }

        .calendar-restriction-label {
            display: block;
            padding: 5px 6px;
            margin-top: 4px;
            border-radius: 5px;
            font-size: 10px;
            line-height: 1.5;
        }

        .calendar-restriction-label.conflict {
            color: #a45068;
            background: #fbe5eb;
        }

        .calendar-restriction-label.advance {
            color: #8c672c;
            background: #fff2d8;
        }

        .calendar-restriction-label.available {
            color: #287c56;
            background: #e1f3e9;
        }

        .calendar-restriction-label.past {
            color: #85818c;
            background: #f0eef2;
        }

        .calendar-day.is-preparation {
            background: #faf5ff;
        }

        .calendar-day.is-conflict {
            background: #fff6f8;
        }

        .calendar-day.is-advance {
            background: #fffaf0;
        }

        .calendar-day.is-available {
            background: #f8fcfa;
        }

        .calendar-preparation-info {
            color: #7549bd;
            font-size: 11px;
            font-weight: 600;
            margin-top: 5px;
        }

        .calendar-detail.preparation-detail {
            background: #f8f2fd;
            border: 1px solid #e4d5f3;
            border-radius: 8px;
            padding: 12px;
        }

        #calendarDetailPreparation {
            color: #7549bd;
        }

        .calendar-modal-box {
            max-height: calc(100vh - 32px);
            overflow-y: auto;
        }

        .calendar-footer {
            line-height: 1.7;
        }

        @media (max-width: 600px) {
            .calendar-policy {
                padding: 12px;
                gap: 9px;
            }

            .calendar-policy-icon {
                width: 34px;
                height: 34px;
                font-size: 17px;
            }
        }
    </style>
</head>

<body>
<div class="dashboard-layout">

    <!-- SHARED ADMIN SIDEBAR -->
    <?php require __DIR__ . "/includes/sidebar.php"; ?>

    <!-- MAIN CONTENT -->
    <main class="main-content">
        <header class="topbar">
            <div class="page-heading">
                <h1>Calendar Management</h1>
                <p>Monitor photography schedules and preparation periods</p>
            </div>

            <div class="admin-profile">
                <div class="avatar">
                    <?= e(mb_strtoupper(mb_substr($adminName, 0, 1))) ?>
                </div>

                <div class="profile-info">
                    <strong><?= e($adminName) ?></strong>
                    <small>Administrator</small>
                </div>
            </div>
        </header>

        <div class="dashboard-body calendar-page">

            <!-- HERO BANNER -->
            <section class="calendar-hero">
                <div>
                    <span class="hero-label">PBMS ADMINISTRATOR</span>
                    <h2>Manage Your Schedule</h2>
                    <p>
                        Monitor every photography session,
                        preparation period, and whole-day reservation.
                    </p>
                </div>

                <div class="hero-icon">
                    <i class="icon icon-calendar-days"></i>
                </div>
            </section>

            <!-- STATISTICS -->
            <section class="calendar-stats">
                <?php foreach ($statCards as $card): ?>
                    <div class="calendar-stat <?= e($card[0]) ?>">
                        <div class="calendar-stat-icon">
                            <i class="icon icon-<?= e($card[1]) ?>"></i>
                        </div>

                        <span><?= e($card[2]) ?></span>
                        <strong><?= $card[3] ?></strong>
                        <small><?= e($card[4]) ?></small>
                    </div>
                <?php endforeach; ?>
            </section>

            <!-- OPTION C BOOKING POLICY -->
            <section class="calendar-policy">
                <div class="calendar-policy-icon">
                    <i class="icon icon-calendar-clock"></i>
                </div>

                <div class="calendar-policy-content">
                    <h3>Photography Booking Policy</h3>

                    <p>
                        Clients must book at least two calendar days
                        before their selected event date.
                    </p>

                    <p>
                        Two days before each reservation are blocked
                        for photography preparation.
                    </p>

                    <p>
                        New bookings cannot overlap existing event dates
                        or their required preparation periods.
                    </p>

                    <div class="calendar-policy-summary">
                        <span class="calendar-policy-tag">
                            <i class="icon icon-calendar"></i>
                            Earliest permitted date:
                            <?= e(date("M d, Y", strtotime($minDate))) ?>
                        </span>

                        <span class="calendar-policy-tag">
                            <i class="icon icon-clock"></i>
                            Preparation Dates This Month:
                            <?= $monthlyPreparation ?>
                        </span>
                    </div>
                </div>
            </section>

            <!-- CALENDAR PANEL -->
            <section class="calendar-panel">

                <div class="calendar-panel-header">
                    <div>
                        <h3>Booking Calendar</h3>
                        <p>
                            View photography reservations and blocked dates.
                        </p>
                    </div>

                    <button type="button"
                            class="calendar-today-btn"
                            id="calendarToday">
                        <i class="icon icon-calendar"></i>
                        Today
                    </button>
                </div>

                <!-- CALENDAR TOOLBAR -->
                <div class="calendar-toolbar">
                    <div class="calendar-navigation">

                        <button type="button"
                                class="calendar-nav-btn"
                                id="calendarPrev"
                                aria-label="Previous month">
                            <i class="icon icon-chevron-left"></i>
                        </button>

                        <h3 id="calendarMonth">
                            <?= e(date("F Y")) ?>
                        </h3>

                        <button type="button"
                                class="calendar-nav-btn"
                                id="calendarNext"
                                aria-label="Next month">
                            <i class="icon icon-chevron-right"></i>
                        </button>

                    </div>

                    <select id="calendarFilter"
                            aria-label="Filter booking status">

                        <option value="all">All Schedules</option>

                        <?php foreach (["pending", "confirmed", "completed"] as $status): ?>
                            <option value="<?= e($status) ?>">
                                <?= e(ucfirst($status)) ?>
                            </option>
                        <?php endforeach; ?>

                        <option value="preparation">
                            Preparation Days
                        </option>

                        <option value="available">
                            Available Dates
                        </option>

                        <option value="blocked">
                            Blocked Dates
                        </option>

                    </select>
                </div>

                <!-- CALENDAR LEGEND -->
                <div class="calendar-legend">

                    <?php foreach (["pending", "confirmed", "completed"] as $status): ?>
                        <div class="calendar-legend-item">
                            <span class="legend-dot <?= e($status) ?>"></span>
                            <?= e(ucfirst($status)) ?>
                        </div>
                    <?php endforeach; ?>

                    <div class="calendar-legend-item">
                        <span class="legend-dot preparation"></span>
                        Preparation
                    </div>

                    <div class="calendar-legend-item">
                        <span class="legend-dot conflict"></span>
                        Preparation Conflict
                    </div>

                    <div class="calendar-legend-item">
                        <span class="legend-dot advance"></span>
                        Advance Notice Required
                    </div>

                    <div class="calendar-legend-item">
                        <span class="legend-dot available"></span>
                        Available
                    </div>

                    <div class="calendar-legend-item">
                        <span class="legend-dot past"></span>
                        Past Date
                    </div>
                </div>

                <!-- CALENDAR GRID -->
                <div class="calendar-scroll">
                    <div class="calendar-container">
                        <div class="calendar-weekdays">

                            <?php foreach (["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"] as $day): ?>
                                <div><?= e($day) ?></div>
                            <?php endforeach; ?>

                        </div>

                        <div class="calendar-grid"
                             id="calendarGrid"></div>
                    </div>
                </div>

                <div class="calendar-footer">
                    <i class="icon icon-info"></i>
                    Pending, confirmed, and completed bookings reserve
                    the entire event date and its preparation period.
                    Cancelled and declined bookings no longer block dates.
                    Click a booking or preparation entry to view its details.
                </div>

            </section>

            <!-- UPCOMING CONFIRMED SESSIONS -->
            <section class="calendar-upcoming-panel">

                <div class="calendar-panel-header">
                    <div>
                        <h3>Upcoming Confirmed Sessions</h3>
                        <p>Your next confirmed photography schedules.</p>
                    </div>

                    <a href="bookings.php" class="calendar-view-all">
                        View Bookings
                        <i class="icon icon-arrow-right"></i>
                    </a>
                </div>

                <?php if (empty($upcoming)): ?>

                    <div class="calendar-empty">
                        <i class="icon icon-calendar-x"></i>
                        <h4>No upcoming sessions</h4>
                        <p>Confirmed bookings will appear here.</p>
                    </div>

                <?php else: ?>

                    <div class="calendar-upcoming-list">

                        <?php foreach ($upcoming as $event): ?>

                            <button type="button"
                                    class="calendar-upcoming-item"
                                    data-booking-id="<?= (int)$event["id"] ?>">

                                <div class="upcoming-date">
                                    <strong>
                                        <?= e(date("d", strtotime($event["event_date"]))) ?>
                                    </strong>
                                    <span>
                                        <?= e(date("M", strtotime($event["event_date"]))) ?>
                                    </span>
                                </div>

                                <div class="upcoming-info">
                                    <h4>
                                        <?= e($event["package_name"] ?? "Photography Session") ?>
                                    </h4>

                                    <p>
                                        <?= e($event["client_name"]) ?>
                                        &bull; Starts at
                                        <?= e(date("g:i A", strtotime($event["event_time"]))) ?>
                                    </p>

                                    <small>
                                        <?= e($event["location"]) ?>
                                        &bull; Whole-day booking
                                    </small>

                                    <div class="calendar-preparation-info">
                                        <i class="icon icon-calendar-clock"></i>
                                        Preparation:
                                        <?= e(date("M d, Y", strtotime($event["preparation_start"]))) ?>
                                        –
                                        <?= e(date("M d, Y", strtotime($event["preparation_end"]))) ?>
                                    </div>
                                </div>

                                <span class="upcoming-status">
                                    Confirmed
                                </span>

                            </button>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </section>
        </div>
    </main>
</div>

<!-- BOOKING DETAILS MODAL -->
<div class="calendar-modal"
     id="calendarModal"
     hidden
     style="display:none;">

    <div class="calendar-modal-overlay"
         id="calendarModalOverlay"></div>

    <div class="calendar-modal-box"
         role="dialog"
         aria-modal="true"
         aria-labelledby="calendarModalTitle">

        <div class="calendar-modal-header">

            <div>
                <span>BOOKING SCHEDULE</span>
                <h3 id="calendarModalTitle">Session Details</h3>
            </div>

            <button type="button"
                    class="calendar-modal-close"
                    id="closeCalendarModal"
                    aria-label="Close session details">
                <i class="icon icon-x"></i>
            </button>

        </div>

        <div class="calendar-modal-content">
            <div class="calendar-detail-grid">

                <?php
                $modalFields = [
                    ["Booking ID", "calendarDetailCode"],
                    ["Booking Status", "calendarDetailStatus"],
                    ["Client Name", "calendarDetailClient"],
                    ["Photography Package", "calendarDetailPackage"],
                    ["Event Date", "calendarDetailDate"],
                    ["Event Start Time", "calendarDetailTime"]
                ];
                ?>

                <?php foreach ($modalFields as $field): ?>

                    <div class="calendar-detail">
                        <span><?= e($field[0]) ?></span>
                        <strong id="<?= e($field[1]) ?>">—</strong>
                    </div>

                <?php endforeach; ?>

                <div class="calendar-detail full-width">
                    <span>Coverage</span>
                    <strong>Whole-day booking</strong>
                </div>

                <div class="calendar-detail preparation-detail full-width">
                    <span>
                        <i class="icon icon-calendar-clock"></i>
                        Photography Preparation Period
                    </span>

                    <strong id="calendarDetailPreparation">—</strong>
                </div>

                <div class="calendar-detail full-width">
                    <span>Event Location</span>
                    <strong id="calendarDetailLocation">—</strong>
                </div>

                <div class="calendar-detail full-width">
                    <span>Additional Notes</span>
                    <p id="calendarDetailNotes">—</p>
                </div>

            </div>
        </div>

        <div class="calendar-modal-footer">

            <a href="bookings.php" class="calendar-manage-btn">
                Manage Bookings
            </a>

            <button type="button"
                    class="calendar-close-btn"
                    id="calendarModalDone">
                Close
            </button>

        </div>
    </div>
</div>

<!-- BOOKING DATA -->
<script type="application/json" id="calendarBookingData">
<?= json_encode($bookings, $jsonFlags) ?>
</script>

<!-- OPTION C BOOKING POLICY DATA -->
<script type="application/json" id="calendarPolicyData">
<?= json_encode($calendarPolicy, $jsonFlags) ?>
</script>

<script src="../assets/js/calendar.js?v=2"></script>

</body>
</html>