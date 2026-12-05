<?php
require_once __DIR__ . '/config.php';
requireLogin();

$editKey = null;
$item = [];

if (isset($_GET['edit'])) {
    $k = filter_var($_GET['edit'], FILTER_VALIDATE_INT);
    if ($k === false || !isset($_SESSION['cart'][$k])) {
        header('Location: cart.php');
        exit;
    }
    $editKey = $k;
    $item = $_SESSION['cart'][$k];
    $roomid = (string)$item['roomid'];
} else {
    $roomid = trim((string)($_GET['id'] ?? ''));
}

if ($roomid === '') {
    http_response_code(400);
    exit('ไม่พบรหัสห้องพัก');
}

$stmt = $conn->prepare('SELECT * FROM room WHERE roomid = ? LIMIT 1');
$stmt->execute([$roomid]);
$rs = $stmt->fetch();

if (!$rs) {
    http_response_code(404);
    exit('ไม่พบข้อมูลห้องพัก');
}

$userStmt = $conn->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
$username = $_SESSION['Username'];
$userStmt->execute([$username]);
$user = $userStmt->fetch();

if (!$user) {
    session_destroy();
    header('Location: loginhotel.php');
    exit;
}

if ((int)$rs['countroom'] <= 0) {
    echo "<script>alert('ห้องเต็มแล้ว'); window.location='main.php';</script>";
    exit;
}

$maxGuests = (int)$rs['countuser'];
$v = [
    'check_in'  => (string)($item['check_in'] ?? ''),
    'check_out' => (string)($item['check_out'] ?? ''),
    'amount'    => (string)($item['amount'] ?? 1),
    'guests'    => (string)($item['guests'] ?? $maxGuests),
    'full_name' => (string)($item['guest_name'] ?? $user['username']),
    'email'     => (string)($item['guest_email'] ?? $user['email']),
    'phone'     => (string)($item['phone'] ?? $user['phone']),
];
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>Complete Your Booking</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="bs">
<?php
$navActive = '';
include __DIR__ . '/partials/nav.php';
?>
<div class="container py-5">
    <div class="card booking-card mx-auto p-4 p-md-5" style="max-width: 850px;">
        <h3 class="fw-bold mb-1"><?= $editKey !== null ? 'Edit Your Booking' : 'Complete Your Booking' ?></h3>
        <p class="text-muted mb-4"><?= e((string)($rs['name'])) ?></p>

        <form action="cart.php" method="POST">
            <?php if ($editKey !== null): ?>
                <input type="hidden" name="edit_key" value="<?= e((string)$editKey) ?>">
            <?php endif; ?>
            <input type="hidden" name="roomid" value="<?= e((string)($rs['roomid'])) ?>">

            <div class="row g-4">
                <div class="col-md-6">
                    <label class="form-label"><i class="bi bi-calendar3 me-2"></i>Check-in Date</label>
                    <input type="date" name="check_in" value="<?= e($v['check_in']) ?>" class="form-control" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label"><i class="bi bi-calendar3 me-2"></i>Check-out Date</label>
                    <input type="date" name="check_out" value="<?= e($v['check_out']) ?>" class="form-control" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label"><i class="bi bi-people me-2"></i>Number of Guests</label>
                    <input type="number" name="guests" value="<?= e($v['guests']) ?>" min="1" max="<?= e((string)$maxGuests) ?>" class="form-control" required>
                    <div class="form-text">สูงสุด <?= e((string)$maxGuests) ?> ท่านต่อห้อง</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label"><i class="bi bi-door-open me-2"></i>Room Type</label>
                    <input type="text" value="<?= e((string)($rs['roomstyle'])) ?>" class="form-control" readonly>
                </div>
                <div class="col-md-6">
                    <label class="form-label"><i class="bi bi-door-open me-2"></i>Amount</label>
                    <input type="number" name="amount" value="<?= e($v['amount']) ?>" min="1" max="<?= e((string)((int)$rs['countroom'])) ?>" class="form-control" required>
                </div>

                <div class="col-12">
                    <h5 class="section-title">Guest Information</h5>
                    <p class="text-muted small mb-0">แก้ไขได้เฉพาะการจองครั้งนี้ ไม่เปลี่ยนข้อมูลบัญชีของคุณ</p>
                </div>

                <div class="col-12">
                    <label class="form-label">Full Name</label>
                    <input type="text" name="full_name" class="form-control" value="<?= e($v['full_name']) ?>" maxlength="100" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control" value="<?= e($v['email']) ?>" maxlength="255" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Phone Number</label>
                    <input type="text" name="phone" class="form-control" value="<?= e($v['phone']) ?>" maxlength="30" required>
                </div>
            </div>

            <div class="row mt-5 pt-3">
                <div class="col-6">
                    <a href="<?= $editKey !== null ? 'cart.php' : 'main.php' ?>" class="btn btn-outline-light text-dark w-100 py-3 rounded-3 border">Cancel</a>
                </div>
                <div class="col-6">
                    <button type="submit" name="add_to_cart" class="btn btn-add-cart w-100 py-3 fw-bold"><?= $editKey !== null ? 'Save Changes' : 'Add to Cart' ?></button>
                </div>
            </div>
        </form>
    </div>
</div>
<script>
const ci = document.querySelector('[name=check_in]');
const co = document.querySelector('[name=check_out]');

const ymd = (d) =>
    d.getFullYear() + '-' +
    String(d.getMonth() + 1).padStart(2, '0') + '-' +
    String(d.getDate()).padStart(2, '0');

const today = new Date();
ci.min = ymd(today);

const syncOut = () => {
    if (!ci.value) {
        co.min = ymd(today);
        return;
    }

    const d = new Date(ci.value + 'T00:00:00');
    d.setDate(d.getDate() + 1);
    co.min = ymd(d);

    if (co.value && co.value <= ci.value) {
        co.value = '';
    }
};

ci.addEventListener('change', syncOut);
syncOut();
</script>
</body>
</html>
