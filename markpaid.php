<?php
require_once __DIR__ . '/config.php';
requireAdmin();

// แอดมินยืนยันว่าลูกค้าชำระเงินที่โรงแรมแล้ว: Unpaid -> Upcoming (จ่ายแล้ว)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: check_orders.php'); exit; }
verifyCsrf();

$bookingid = trim((string)($_POST['id'] ?? ''));
if ($bookingid === '') { http_response_code(400); exit('ไม่พบ booking'); }

$update = $conn->prepare("UPDATE orders SET paymentstatus = 'Upcoming' WHERE bookingid = ? AND paymentstatus = 'Unpaid'");
$update->bind_param('s', $bookingid);
$update->execute();

header('Location: check_orders.php');
exit;
