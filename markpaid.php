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

$update = $conn->prepare(
    "UPDATE orders
     SET paymentstatus = 'Upcoming'
     WHERE bookingid = ? AND paymentstatus = 'Unpaid'"
);
$update->execute([$bookingid]);

header('Location: check_orders.php');
exit;
