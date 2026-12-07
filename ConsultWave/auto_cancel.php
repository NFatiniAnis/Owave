<?php
/**
 * OWAVE - Auto-cancel Pending requests older than 3 days (SCB11) + notify (SCB13).
 *
 * Put this file in the same folder as db.php, then run it automatically:
 *   Windows/XAMPP: Task Scheduler -> Action "Start a program":
 *       Program:   C:\xampp\php\php.exe
 *       Arguments: C:\xampp\htdocs\owave\auto_cancel.php
 *       Trigger:   Daily, repeat every 1 hour
 *   For demo/testing: just open http://localhost/owave/auto_cancel.php in the browser.
 *
 * To test quickly, make a booking old:
 *   UPDATE bookings SET created_at = NOW() - INTERVAL 4 DAY WHERE id = 2;
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/notification.php';

$res = $conn->query(
    "SELECT id, slot_id FROM bookings
     WHERE status = 'Pending' AND created_at <= (NOW() - INTERVAL 3 DAY)"
);

$count = 0;
while ($row = $res->fetch_assoc()) {
    $bid = (int) $row['id'];

    $conn->begin_transaction();
    $conn->query("UPDATE bookings SET status = 'Cancelled' WHERE id = $bid AND status = 'Pending'");

    if ($conn->affected_rows !== 1) {   // someone approved/rejected it in the meantime
        $conn->rollback();
        continue;
    }
    if (!empty($row['slot_id'])) {      // release the slot so others can book it
        $conn->query('UPDATE slots SET status = \'Open\' WHERE id = ' . (int) $row['slot_id']);
    }
    $conn->commit();

    notifyBookingEvent($conn, $bid, 'auto_cancelled');
    $count++;
}

echo "$count request(s) auto-cancelled.\n";
