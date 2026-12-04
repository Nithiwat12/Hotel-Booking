<?php
require_once __DIR__ . '/config.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: check_orders.php'); exit; }
verifyCsrf();

$bookingid = trim((string)($_POST['id'] ?? ''));
if ($bookingid === '') { http_response_code(400); exit('ไม่พบ booking'); }

$conn->begin_transaction();
try {
    $sel = $conn->prepare("SELECT roomid, countroom FROM orders WHERE bookingid = ? AND paymentstatus = 'Upcoming' FOR UPDATE");
    $sel->bind_param('s', $bookingid);
    $sel->execute();
    $order = $sel->get_result()->fetch_assoc();

    if ($order) {
        $update = $conn->prepare("UPDATE orders SET paymentstatus = 'past' WHERE bookingid = ?");
        $update->bind_param('s', $bookingid);
        $update->execute();

        $qty = (int)$order['countroom'];
        $roomid = (string)$order['roomid'];
        $restore = $conn->prepare('UPDATE room SET countroom = countroom + ? WHERE roomid = ?');
        $restore->bind_param('is', $qty, $roomid);
        $restore->execute();
    }
    $conn->commit();
} catch (Throwable $e) {
    try { $conn->rollback(); } catch (Throwable $r) {}
    error_log('[hotel] checkout failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Check-out failed.');
}

header('Location: check_orders.php');
exit;
