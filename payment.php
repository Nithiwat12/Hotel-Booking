<?php
require_once __DIR__ . '/config.php';
requireLogin();

const STATUS_UNPAID = 'Unpaid';
const STATUS_PAID = 'Upcoming';

$username = (string)$_SESSION['Username'];

$payError = (string)($_SESSION['pay_error'] ?? '');
unset($_SESSION['pay_error']);

$orderId = trim((string)($_GET['order'] ?? ''));

if ($orderId !== '') {
    // ---- ชำระเงินออเดอร์ที่มีอยู่แล้ว ----
    $stmt = $conn->prepare(
        'SELECT o.bookingid, o.checkin, o.checkout, o.countroom, o.totalprice, o.paymentstatus,
                r.name, r.roomstyle
         FROM orders o JOIN room r ON r.roomid = o.roomid
         WHERE o.bookingid = ? AND o.username = ? LIMIT 1'
    );
    $stmt->execute([$orderId, $username]);
    $order = $stmt->fetch();

    if (!$order || $order['paymentstatus'] !== STATUS_UNPAID) {
        header('Location: profile.php');
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_payment'])) {
        verifyCsrf();

        $upd = $conn->prepare(
            "UPDATE orders SET paymentstatus = ?, payment = 'QR Payment'
             WHERE bookingid = ? AND username = ? AND paymentstatus = ?"
        );
        $paid = STATUS_PAID;
        $unpaid = STATUS_UNPAID;
        $upd->execute([$paid, $orderId, $username, $unpaid]);

        if ($upd->rowCount() < 1) {
            header('Location: profile.php');
            exit;
        }

        header('Location: profile.php?booking=paid&tab=upcoming');
        exit;
    }

    $mode = 'existing';
    $total_price = (float)$order['totalprice'];
} else {
    // ---- ชำระเงินจากตะกร้า ----
    $mode = 'cart';
    $id = null;

    if (isset($_GET['id'])) {
        $id = filter_var($_GET['id'], FILTER_VALIDATE_INT);

        if ($id === false || !isset($_SESSION['cart'][$id])) {
            header('Location: cart.php');
            exit;
        }

        $items = [$id => $_SESSION['cart'][$id]];
    } else {
        $items = $_SESSION['cart'];
    }

    if (!$items) {
        header('Location: cart.php');
        exit;
    }

    $selfUrl = 'payment.php' . ($id !== null ? '?id=' . $id : '');

    $total_price = array_sum(array_map(fn($i) => (float)($i['price'] ?? 0), $items));

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_payment'])) {
        verifyCsrf();

        $payment = $_POST['pay_method'] ?? 'Pay at Hotel';
        $allowed = ['Pay at Hotel', 'QR Payment'];

        if (!in_array($payment, $allowed, true)) {
            http_response_code(400);
            exit('Invalid payment method.');
        }

        $status = ($payment === 'QR Payment') ? STATUS_PAID : STATUS_UNPAID;

        try {
            ensureSchema($conn);
        } catch (Throwable $e) {
            error_log('[hotel] ensureSchema failed: ' . $e->getMessage());
        }

        // เรียงห้องตาม roomid เพื่อให้ทุก request ล็อกแถวตามลำดับเดียวกัน (กัน deadlock)
        $lockOrder = $items;
        uasort(
            $lockOrder,
            fn($a, $b) => strcmp((string)($a['roomid'] ?? ''), (string)($b['roomid'] ?? ''))
        );

        $conn->beginTransaction();

        try {
            foreach ($lockOrder as $item) {
                $roomid = (string)($item['roomid'] ?? '');
                $amount = max(1, (int)($item['amount'] ?? 1));
                $guests = max(1, (int)($item['guests'] ?? 1));
                $checkin = (string)($item['check_in'] ?? '');
                $checkout = (string)($item['check_out'] ?? '');

                if (!$roomid || !$checkin || !$checkout || $checkout <= $checkin) {
                    throw new RuntimeException('วันที่เข้าพักไม่ถูกต้อง');
                }

                // ล็อกแถวห้องและตรวจว่ายังมีห้องว่างพอ
                $stmt = $conn->prepare('SELECT countroom, price FROM room WHERE roomid = ? FOR UPDATE');
                $stmt->execute([$roomid]);
                $room = $stmt->fetch();

                if (!$room || (int)$room['countroom'] < $amount) {
                    throw new RuntimeException(
                        'ห้อง ' . (string)($item['name'] ?? $roomid) . ' ไม่เพียงพอแล้ว'
                    );
                }

                // กันจองซ้ำ (ผู้ใช้เดียวกัน ห้องเดียวกัน วันเดียวกัน)
                $dup = $conn->prepare(
                    'SELECT 1 FROM orders
                     WHERE username = ? AND roomid = ? AND checkin = ? AND checkout = ?
                     LIMIT 1'
                );
                $dup->execute([$username, $roomid, $checkin, $checkout]);

                if ($dup->fetchColumn() !== false) {
                    throw new RuntimeException(
                        'คุณมีการจองห้อง ' . (string)($item['name'] ?? $roomid) .
                        ' วันที่ ' . $checkin . ' - ' . $checkout . ' อยู่แล้ว'
                    );
                }

                $phone = (string)($item['phone'] ?? '');
                $guestName = (string)($item['guest_name'] ?? $username);
                $guestEmail = (string)($item['guest_email'] ?? '');
                $bookingid = 'BK' . bin2hex(random_bytes(8));
                $date = date('Y-m-d');
                $nights = max(1, (new DateTime($checkin))->diff(new DateTime($checkout))->days);
                $price = (float)$room['price'] * $amount * $nights;

                $ins = $conn->prepare(
                    'INSERT INTO orders
                        (bookingid, username, bookingdate, checkin, checkout, countroom, roomid, phone,
                         totalprice, payment, paymentstatus, guest_name, guest_email, guests)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $ins->execute([
                    $bookingid, $username, $date, $checkin, $checkout, $amount, $roomid, $phone,
                    $price, $payment, $status, $guestName, $guestEmail, $guests,
                ]);

                $upd = $conn->prepare('UPDATE room SET countroom = countroom - ? WHERE roomid = ?');
                $upd->execute([$amount, $roomid]);
            }

            $conn->commit();
        } catch (Throwable $e) {
            try {
                $conn->rollBack();
            } catch (Throwable $r) {
                // ไม่มี transaction ให้ rollback แล้ว
            }

            error_log('[hotel] booking failed: ' . $e->getMessage());

            $msg = bookingErrorMessage($e) .
                (appDebug() && !($e instanceof RuntimeException) ? ' [' . $e->getMessage() . ']' : '');

            if ($e instanceof RuntimeException) {
                $_SESSION['cart_error'] = $msg;
                header('Location: cart.php');
            } else {
                $_SESSION['pay_error'] = $msg;
                header('Location: ' . $selfUrl);
            }
            exit;
        }

        if ($id !== null) {
            unset($_SESSION['cart'][$id]);
        } else {
            $_SESSION['cart'] = [];
        }
        $_SESSION['cart'] = array_values($_SESSION['cart']);

        $tab = ($status === STATUS_PAID) ? 'upcoming' : 'unpaid';
        header('Location: profile.php?booking=success&tab=' . $tab);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>Payment Selection</title>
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
    <div class="card payment-card mx-auto p-4 p-md-5" style="max-width: 700px;">
        <h3 class="fw-bold mb-4 text-center">Checkout</h3>

        <?php if ($payError !== ''): ?>
        <div class="alert alert-danger"><?= e($payError) ?></div>
        <?php endif; ?>

        <?php if ($mode === 'cart'): ?>
        <div class="mb-3">
            <?php foreach ($items as $it): ?>
            <div class="d-flex justify-content-between border-bottom py-2">
                <div>
                    <h6 class="fw-bold mb-1">
                        <?= e((string)$it['name']) ?>
                        <span class="text-muted fw-normal">(<?= e((string)$it['roomstyle']) ?>)</span>
                    </h6>
                    <p class="text-muted small mb-0">
                        <i class="bi bi-calendar"></i> <?= e((string)$it['check_in']) ?> → <?= e((string)$it['check_out']) ?>
                        | <i class="bi bi-door-open"></i> <?= e((string)$it['amount']) ?> ห้อง
                        | <i class="bi bi-people"></i> <?= e((string)($it['guests'] ?? 1)) ?> ท่าน
                    </p>
                    <p class="text-muted small mb-0">
                        <i class="bi bi-person"></i>
                        <?= e((string)($it['guest_name'] ?? '')) ?>
                        · <?= e((string)($it['guest_email'] ?? '')) ?>
                        · <?= e((string)($it['phone'] ?? '')) ?>
                    </p>
                </div>
                <div class="fw-bold">฿<?= e(number_format((float)$it['price'], 2)) ?></div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if ($mode === 'existing'): ?>
        <div class="mb-3">
            <h6 class="fw-bold mb-1"><?= e((string)$order['name']) ?></h6>
            <p class="text-muted small mb-0">
                <i class="bi bi-calendar"></i> <?= e((string)$order['checkin']) ?> → <?= e((string)$order['checkout']) ?>
                | <i class="bi bi-door-open"></i> <?= e((string)$order['roomstyle']) ?> × <?= e((string)$order['countroom']) ?>
            </p>
        </div>
        <?php endif; ?>

        <div class="bg-light p-3 rounded-3 mb-4">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="text-muted">Total Amount</span>
                <h3 class="fw-bold mb-0 text-dark">฿<?= e(number_format($total_price, 2)) ?></h3>
            </div>
        </div>

        <form method="POST">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">

            <?php if ($mode === 'existing'): ?>
                <h6 class="fw-bold mb-3">Pay with QR</h6>
                <div id="qrSection" class="text-center mt-2">
                    <div class="qr-mock shadow-sm">
                        <img src="https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=HotelPayment" alt="QR Code">
                    </div>
                    <p class="small text-muted">Please scan the QR code to complete the transaction.</p>
                </div>
                <button type="submit" name="confirm_payment" class="btn btn-dark w-100 py-3 rounded-3 fw-bold mt-4 shadow">
                    Confirm &amp; Pay Now
                </button>
                <a href="profile.php" class="btn btn-link w-100 text-muted text-decoration-none mt-2">Back to my bookings</a>

            <?php else: ?>
                <h6 class="fw-bold mb-3">Select Payment Method</h6>
                <div class="row g-3">
                    <div class="col-md-6">
                        <input type="radio" class="btn-check" name="pay_method" id="method1" value="Pay at Hotel" autocomplete="off">
                        <label class="method-option w-100 h-100 text-center" for="method1">
                            <i class="bi bi-cash-stack fs-1 mb-2"></i>
                            <h6 class="fw-bold d-block">Pay at Hotel</h6>
                            <span class="text-muted small">No upfront payment needed</span>
                        </label>
                    </div>
                    <div class="col-md-6">
                        <input type="radio" class="btn-check" name="pay_method" id="method2" value="QR Payment" autocomplete="off">
                        <label class="method-option w-100 h-100 text-center" for="method2">
                            <i class="bi bi-qr-code-scan fs-1 mb-2"></i>
                            <h6 class="fw-bold d-block">QR Payment</h6>
                            <span class="text-muted small">Scan with banking app</span>
                        </label>
                    </div>
                </div>

                <div id="qrSection" class="text-center mt-4 d-none">
                    <div class="qr-mock shadow-sm">
                        <img src="https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=HotelPayment" alt="QR Code">
                    </div>
                    <p class="small text-muted">Please scan the QR code to complete the transaction.</p>
                </div>

                <button type="submit" name="confirm_payment" id="confirmBtn" class="btn btn-dark w-100 py-3 rounded-3 fw-bold mt-5 shadow" disabled>
                    เลือกวิธีชำระเงิน
                </button>
                <a href="cart.php" class="btn btn-link w-100 text-muted text-decoration-none mt-2">Back to cart</a>
            <?php endif; ?>
        </form>
    </div>
</div>
<?php if ($mode === 'cart'): ?>
<script>
const qr = document.getElementById('qrSection');
const btn = document.getElementById('confirmBtn');

const labels = {
    'QR Payment': 'ยืนยันการชำระเงินด้วย QR',
    'Pay at Hotel': 'ยืนยันการจอง (จ่ายที่โรงแรม)',
};

function sync() {
    const r = document.querySelector('input[name="pay_method"]:checked');

    qr.classList.toggle('d-none', !r || r.value !== 'QR Payment');
    btn.disabled = !r;
    btn.textContent = r ? labels[r.value] : 'เลือกวิธีชำระเงิน';
}

document.querySelectorAll('input[name="pay_method"]').forEach((r) => {
    r.addEventListener('change', sync);
});

sync();
addEventListener('pageshow', sync);
</script>
<?php endif; ?>
</body>
</html>