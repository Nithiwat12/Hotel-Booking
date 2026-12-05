<?php
require_once __DIR__ . '/config.php';

if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$cartError = (string)($_SESSION['cart_error'] ?? '');
unset($_SESSION['cart_error']);

function cartFail(string $message, string $back): never
{
    $_SESSION['cart_error'] = $message;
    header('Location: ' . $back);
    exit;
}

if (isset($_POST['add_to_cart'])) {
    requireLogin();

    $editKey = null;
    if (isset($_POST['edit_key'])) {
        $editKey = filter_var($_POST['edit_key'], FILTER_VALIDATE_INT);
        if ($editKey === false || !isset($_SESSION['cart'][$editKey])) {
            cartFail('ไม่พบรายการที่ต้องการแก้ไข', 'cart.php');
        }
    }

    $roomid = trim((string)($_POST['roomid'] ?? ''));
    $back = $editKey !== null
        ? 'booking.php?edit=' . $editKey
        : 'booking.php?id=' . rawurlencode($roomid);

    try {
        $checkin = new DateTime((string)($_POST['check_in'] ?? ''));
        $checkout = new DateTime((string)($_POST['check_out'] ?? ''));
    } catch (Throwable $e) {
        cartFail('วันที่เข้าพักไม่ถูกต้อง', $back);
    }
    $today = new DateTime('today');
    if ($checkin < $today || $checkout <= $checkin) {
        cartFail('วันเช็คเอาท์ต้องหลังวันเช็คอิน และห้ามเลือกวันที่ผ่านมาแล้ว', $back);
    }

    $amount = (int)($_POST['amount'] ?? 0);
    if ($roomid === '' || $amount < 1) {
        cartFail('กรุณาระบุจำนวนห้อง', $back);
    }

    $roomStmt = $conn->prepare('SELECT roomid,name,price,countroom,countuser,roomstyle,picture FROM room WHERE roomid = ? LIMIT 1');
    $roomStmt->execute([$roomid]);
    $room = $roomStmt->fetch();

    if (!$room) {
        http_response_code(404);
        exit('Room not found.');
    }

    if ((int)$room['countroom'] < $amount) {
        cartFail('จำนวนห้องว่างไม่พอ (เหลือ ' . (int)$room['countroom'] . ' ห้อง)', $back);
    }

    $guests = (int)($_POST['guests'] ?? 0);
    if ($guests < 1 || $guests > (int)$room['countuser'] * $amount) {
        cartFail('จำนวนผู้เข้าพักไม่ถูกต้อง (สูงสุด ' . ((int)$room['countuser'] * $amount) . ' ท่าน)', $back);
    }

    $uName = (string)$_SESSION['Username'];
    $acctStmt = $conn->prepare('SELECT username, email, phone FROM users WHERE username = ? LIMIT 1');
    $acctStmt->execute([$uName]);
    $acct = $acctStmt->fetch() ?: [];

    $guestName  = trim((string)($_POST['full_name'] ?? '')) ?: (string)($acct['username'] ?? '');
    $guestEmail = trim((string)($_POST['email'] ?? ''))     ?: (string)($acct['email'] ?? '');
    $guestPhone = trim((string)($_POST['phone'] ?? ''))     ?: (string)($acct['phone'] ?? '');
    if ($guestName === '' || mb_strlen($guestName) > 100 || mb_strlen($guestPhone) > 30 || mb_strlen($guestEmail) > 255
        || !filter_var($guestEmail, FILTER_VALIDATE_EMAIL)) {
        cartFail('ข้อมูลผู้เข้าพักไม่ถูกต้อง', $back);
    }

    $nights = $checkin->diff($checkout)->days;
    $entry = [
        'roomid' => $room['roomid'],
        'name' => $room['name'],
        'price' => (float)$room['price'] * $nights * $amount,
        'check_in' => $checkin->format('Y-m-d'),
        'check_out' => $checkout->format('Y-m-d'),
        'phone' => $guestPhone,
        'guest_name' => $guestName,
        'guest_email' => $guestEmail,
        'countuser' => (int)$room['countuser'],
        'guests' => $guests,
        'roomstyle' => $room['roomstyle'],
        'amount' => $amount,
        'picture' => $room['picture'] ?: 'images/placeholder.svg'
    ];

    if ($editKey !== null) {
        $_SESSION['cart'][$editKey] = $entry;
    } else {
        $_SESSION['cart'][] = $entry;
    }
    header('Location: cart.php');
    exit;
}

if (isset($_GET['remove'])) {
    $remove = filter_var($_GET['remove'], FILTER_VALIDATE_INT);
    if ($remove !== false && isset($_SESSION['cart'][$remove])) {
        unset($_SESSION['cart'][$remove]);
    }
    $_SESSION['cart'] = array_values($_SESSION['cart']);
    header('Location: cart.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>Shopping Cart</title>
    <link rel="stylesheet" href="nav.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="bs">
<?php
$navActive = 'cart';
include __DIR__ . '/partials/nav.php';
?>
<div class="container py-5">
    <div class="row">
        <div class="col-lg-8">
            <h4 class="fw-bold mb-4"><i class="bi bi-cart3 me-2"></i>Shopping Cart (<?= e((string)(count($_SESSION['cart']))) ?>)</h4>
            <p class="text-muted small fw-bold text-uppercase mb-3">Pending Payment</p>
            <?php if ($cartError !== ''): ?>
                <div class="alert alert-danger"><?= e($cartError) ?></div>
            <?php endif; ?>

            <?php if (empty($_SESSION['cart'])): ?>
                <div class="text-center py-5 bg-white rounded-4 shadow-sm">
                    <i class="bi bi-cart-x fs-1 text-muted"></i>
                    <p class="mt-3">Your cart is empty</p>
                    <a href="main.php" class="btn btn-dark px-4">Browse Hotels</a>
                </div>

            <?php else: ?>
                <?php foreach ($_SESSION['cart'] as $key => $item): ?>
                    <?php
                    $checkin = new DateTime($item['check_in']);
                    $checkout = new DateTime($item['check_out']);
                    $interval = $checkin->diff($checkout);
                    $nights = max(1, $interval->days);
                    ?>
                <div class="card cart-item-card shadow-sm p-3 mb-3">
                    <div class="d-flex">
                        <img src="<?= e((string)($item['picture'])) ?>" class="hotel-thumb">
                        <div class="ms-3 flex-grow-1">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <h5 class="fw-bold mb-0"><?= e((string)($item['name'])) ?></h5>
                                    <p class="text-muted small mb-2"><?= e((string)($item['roomstyle'])) ?></p>
                                </div>
                                <span class="badge badge-unpaid">Unpaid</span>
                            </div>
                            <div class="d-flex flex-wrap gap-3 text-muted small mb-2">
                                <span>
                                    <i class="bi bi-calendar-event me-1"></i>
                                    <?= e((string)($item['check_in'])) ?> → <?= e((string)($item['check_out'])) ?>
                                </span>
                                <span><i class="bi bi-moon me-1"></i> <?= e((string)($nights)) ?> คืน</span>
                                <span><i class="bi bi-door-open me-1"></i> <?= e((string)($item['amount'])) ?> ห้อง</span>
                                <span><i class="bi bi-people me-1"></i> <?= e((string)($item['guests'] ?? $item['countuser'])) ?> ท่าน</span>
                            </div>
                            <div class="text-muted small mb-3">
                                <i class="bi bi-person me-1"></i> <?= e((string)($item['guest_name'] ?? '')) ?>
                                · <?= e((string)($item['guest_email'] ?? '')) ?> · <?= e((string)($item['phone'] ?? '')) ?>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <a href="payment.php?id=<?= e((string)($key)) ?>" class="btn btn-dark btn-sm rounded-3 px-3">Pay Now</a>
                                    <a href="booking.php?edit=<?= e((string)($key)) ?>"
                                       class="btn btn-outline-secondary btn-sm rounded-3 px-3 ms-1">
                                        <i class="bi bi-pencil"></i> Edit
                                    </a>
                                    <a href="?remove=<?= e((string)($key)) ?>"
                                       class="btn btn-link text-danger text-decoration-none btn-sm ms-2">
                                        <i class="bi bi-trash"></i> Remove
                                    </a>
                                </div>
                                <h5 class="fw-bold mb-0 text-dark">฿<?= e((string)(number_format($item['price'], 2))) ?></h5>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="col-lg-4">
            <div class="card summary-card shadow-sm p-4">
                <h5 class="fw-bold mb-4">Order Summary</h5>
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">Total Items</span>
                    <span class="fw-bold"><?= e((string)(count($_SESSION['cart']))) ?></span>
                </div>
                <?php $total = array_sum(array_column($_SESSION['cart'], 'price')); ?>
                <div class="d-flex justify-content-between mb-4">
                    <span class="text-muted">Unpaid (<?= e((string)(count($_SESSION['cart']))) ?>)</span>
                    <span class="text-danger fw-bold">฿<?= e((string)(number_format($total, 2))) ?></span>
                </div>
                <hr>
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h5 class="fw-bold mb-0">Total Price</h5>
                    <h4 class="fw-bold mb-0">฿<?= e((string)(number_format($total, 2))) ?></h4>
                </div>
                <a href="payment.php"
                   class="btn btn-pay w-100 fw-bold mb-3<?= empty($_SESSION['cart']) ? ' disabled' : '' ?>">
                    Pay All Unpaid (฿<?= e((string)(number_format($total, 2))) ?>)
                </a>
                <p class="text-center small text-muted">Or pay items individually</p>
                <a href="main.php" class="btn btn-outline-secondary w-100 py-2 border-0">Continue Shopping</a>
            </div>
        </div>
    </div>
</div>
</body>
</html>
