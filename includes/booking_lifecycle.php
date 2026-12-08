<?php

function syncBookingLifecycle(mysqli $conn): void
{
    $today = (new DateTimeImmutable(
        "today",
        new DateTimeZone("Asia/Manila")
    ))->format("Y-m-d");

    $lockName = "pbms_v2_booking_schedule";
    $lockAcquired = false;
    $transactionStarted = false;

    try {
        $stmt = $conn->prepare("SELECT GET_LOCK(?, 10)");
        $stmt->bind_param("s", $lockName);
        $stmt->execute();

        $lockAcquired = (int)$stmt->get_result()
            ->fetch_row()[0] === 1;

        $stmt->close();

        if (!$lockAcquired) {
            throw new RuntimeException("Booking system is busy.");
        }

        $conn->begin_transaction();
        $transactionStarted = true;

        $stmt = $conn->prepare(
            "SELECT id, client_id, booking_code, status
             FROM bookings
             WHERE event_date < ?
             AND status IN ('pending', 'confirmed')
             FOR UPDATE"
        );

        $stmt->bind_param("s", $today);
        $stmt->execute();

        $bookings = $stmt->get_result()
            ->fetch_all(MYSQLI_ASSOC);

        $stmt->close();

        foreach ($bookings as $booking) {
            $bookingId = (int)$booking["id"];
            $clientId = (int)$booking["client_id"];
            $oldStatus = $booking["status"];
            $bookingCode = $booking["booking_code"];

            $newStatus = $oldStatus === "confirmed"
                ? "completed"
                : "expired";

            $remarks = $newStatus === "completed"
                ? "Automatically completed because the event date has passed."
                : "Automatically expired because the event date has passed without confirmation.";

            $stmt = $conn->prepare(
                "UPDATE bookings
                 SET status = ?
                 WHERE id = ? AND status = ?
                 AND event_date < ?"
            );

            $stmt->bind_param(
                "siss",
                $newStatus,
                $bookingId,
                $oldStatus,
                $today
            );

            $stmt->execute();
            $updated = $stmt->affected_rows === 1;
            $stmt->close();

            if (!$updated) {
                continue;
            }

            $stmt = $conn->prepare(
                "INSERT INTO booking_status_history
                 (booking_id, changed_by, old_status,
                  new_status, remarks)
                 VALUES (?, NULL, ?, ?, ?)"
            );

            $stmt->bind_param(
                "isss",
                $bookingId,
                $oldStatus,
                $newStatus,
                $remarks
            );

            $stmt->execute();
            $stmt->close();

            $title = $newStatus === "completed"
                ? "Booking Completed"
                : "Booking Expired";

            $message = $newStatus === "completed"
                ? "Your booking $bookingCode has been marked as completed."
                : "Your booking $bookingCode has expired because its event date has passed without confirmation.";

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
        }

        $conn->commit();
        $transactionStarted = false;

    } catch (Throwable $error) {
        if ($transactionStarted) {
            $conn->rollback();
        }

        throw $error;

    } finally {
        if ($lockAcquired) {
            $stmt = $conn->prepare("SELECT RELEASE_LOCK(?)");
            $stmt->bind_param("s", $lockName);
            $stmt->execute();
            $stmt->close();
        }
    }
}