<?php
require_once __DIR__ . '/config.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: check_orders.php');
    exit;
}

verifyCsrf();

$bookingid = trim((string)($_POST['id'] ?? ''));

if ($bookingid === '') {
    http_response_code(400);
    exit('ไม่พบ booking');
}

$conn->beginTransaction();

try {
    $sel = $conn->prepare(
        "SELECT roomid, countroom
         FROM orders
         WHERE bookingid = ? AND paymentstatus = 'Upcoming'
         FOR UPDATE"
    );
    $sel->execute([$bookingid]);
    $order = $sel->fetch();

    if ($order) {
        $update = $conn->prepare("UPDATE orders SET paymentstatus = 'past' WHERE bookingid = ?");
        $update->execute([$bookingid]);

        $qty = (int)$order['countroom'];
        $roomid = (string)$order['roomid'];

        $restore = $conn->prepare('UPDATE room SET countroom = countroom + ? WHERE roomid = ?');
        $restore->execute([$qty, $roomid]);
    }

    $conn->commit();
} catch (Throwable $e) {
    try {
        $conn->rollBack();
    } catch (Throwable $r) {
        // ไม่มี transaction ให้ rollback แล้ว
    }

    error_log('[hotel] checkout failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Check-out failed.');
}

header('Location: check_orders.php');
exit;
