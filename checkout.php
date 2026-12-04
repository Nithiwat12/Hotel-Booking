<?php
require_once __DIR__ . '/config.php';
requireAdmin();

// เปลี่ยนสถานะ = ต้องเป็น POST + CSRF เท่านั้น (เดิมเป็นลิงก์ GET ซึ่งถูกหลอกให้กดได้)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: check_orders.php'); exit; }
verifyCsrf();

$bookingid = trim((string)($_POST['id'] ?? ''));
if ($bookingid === '') { http_response_code(400); exit('ไม่พบ booking'); }

// เช็คเอาท์ได้เฉพาะออเดอร์ที่จ่ายแล้ว (Upcoming) เท่านั้น
$update = $conn->prepare("UPDATE orders SET paymentstatus = 'past' WHERE bookingid = ? AND paymentstatus = 'Upcoming'");
$update->bind_param('s', $bookingid);
$update->execute();

header('Location: check_orders.php');
exit;
