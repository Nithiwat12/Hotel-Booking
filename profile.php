<?php
require_once __DIR__ . '/config.php';
requireLogin();

$username = $_SESSION['Username'];

$userStmt = $conn->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
$userStmt->execute([$username]);
$user = $userStmt->fetch();

if (!$user) {
    session_destroy();
    header('Location: loginhotel.php');
    exit;
}

$countStmt = $conn->prepare('SELECT COUNT(*) AS total FROM orders WHERE username = ?');
$countStmt->execute([$username]);
$row = $countStmt->fetch();

$roomStmt = $conn->prepare(
    'SELECT o.bookingid, o.checkin, o.checkout, o.countroom, o.totalprice, o.payment, o.paymentstatus,
            r.name, r.roomstyle
     FROM orders o
     JOIN room r ON o.roomid = r.roomid
     WHERE o.username = ?
     ORDER BY o.bookingdate DESC, o.created_at DESC'
);
$roomStmt->execute([$username]);

$unpaid = 0;
$upcoming = 0;
$pasting = 0;
$un = [];
$up = [];
$past = [];

while ($order = $roomStmt->fetch()) {
    if ($order['paymentstatus'] === 'Unpaid') {
        $unpaid++;
        $un[] = $order;
    } elseif ($order['paymentstatus'] === 'Upcoming') {
        $upcoming++;
        $up[] = $order;
    } elseif ($order['paymentstatus'] === 'past') {
        $pasting++;
        $past[] = $order;
    }
}

$activeTab = (string)($_GET['tab'] ?? 'unpaid');

if (!in_array($activeTab, ['unpaid', 'upcoming', 'past'], true)) {
    $activeTab = 'unpaid';
}

$flash = null;
$flashType = (string)($_GET['booking'] ?? '');

if ($flashType === 'paid') {
    $flash = ['success', 'ชำระเงินเรียบร้อยแล้ว การจองของคุณอยู่ในแท็บ Upcoming'];
} elseif ($flashType === 'success' && $activeTab === 'upcoming') {
    $flash = ['success', 'จองและชำระเงินเรียบร้อยแล้ว'];
} elseif ($flashType === 'success') {
    $flash = ['info', 'จองเรียบร้อยแล้ว ชำระเงินที่โรงแรม หรือกด Pay Now เพื่อจ่ายภายหลังได้'];
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>My Profile - Booking History</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="nav.css">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="bs">
<?php
$navActive = '';
include __DIR__ . '/partials/nav.php';
?>
<div class="container py-4">
    <div class="row">
        <div class="col-md-4">
            <div class="card profile-card p-4 text-center mb-4">
                <div class="avatar-circle">
                    <i class="bi bi-person-fill fs-1 text-secondary"></i>
                </div>
                <h4 class="fw-bold mb-1"><?= e((string)($user['username'])) ?></h4>
                <p class="text-muted small">
                    Member since
                    <?= e(!empty($user['created_at']) ? date('F Y', strtotime((string)$user['created_at'])) : '-') ?>
                </p>

                <div class="text-start mt-4 border-top pt-3">
                    <p class="mb-2 small">
                        <i class="bi bi-envelope me-2"></i> <?= e((string)($user['email'])) ?>
                    </p>
                    <p class="mb-2 small">
                        <i class="bi bi-telephone me-2"></i> <?= e((string)($user['phone'])) ?>
                    </p>
                    <p class="mb-0 small">
                        <i class="bi bi-journal-check me-2"></i> <?= e((string)($row['total'])) ?> Total Bookings
                    </p>
                </div>

                <div class="row mt-4 pt-3 border-top">
                    <div class="col-4 border-end">
                        <h5 class="fw-bold text-danger mb-0"><?= e((string)($unpaid)) ?></h5>
                        <p class="text-muted small mb-0">Unpaid</p>
                    </div>
                    <div class="col-4 border-end">
                        <h5 class="fw-bold text-primary mb-0"><?= e((string)($upcoming)) ?></h5>
                        <p class="text-muted small mb-0">Upcoming</p>
                    </div>
                    <div class="col-4">
                        <h5 class="fw-bold mb-0"><?= e((string)($pasting)) ?></h5>
                        <p class="text-muted small mb-0">Past</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-8">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash[0]) ?> mb-3"><?= e($flash[1]) ?></div>
            <?php endif; ?>

            <div class="card profile-card p-4">
                <ul class="nav nav-tabs nav-status mb-4" id="bookingTabs">
                    <li class="nav-item flex-fill">
                        <button class="nav-link w-100 <?= $activeTab === 'unpaid' ? 'active' : '' ?>"
                                data-bs-toggle="tab" data-bs-target="#unpaid">
                            Unpaid (<?= e((string)($unpaid)) ?>)
                        </button>
                    </li>
                    <li class="nav-item flex-fill">
                        <button class="nav-link w-100 <?= $activeTab === 'upcoming' ? 'active' : '' ?>"
                                data-bs-toggle="tab" data-bs-target="#upcoming">
                            Upcoming (<?= e((string)($upcoming)) ?>)
                        </button>
                    </li>
                    <li class="nav-item flex-fill">
                        <button class="nav-link w-100 <?= $activeTab === 'past' ? 'active' : '' ?>"
                                data-bs-toggle="tab" data-bs-target="#past">
                            Past (<?= e((string)($pasting)) ?>)
                        </button>
                    </li>
                </ul>

                <div class="tab-content">

                    <!-- Unpaid -->
                    <div class="tab-pane fade <?= $activeTab === 'unpaid' ? 'show active' : '' ?>" id="unpaid">
                        <?php if (empty($un)): ?>
                            <div class="text-center py-5 text-muted">No unpaid bookings</div>
                        <?php else: ?>
                            <?php foreach ($un as $index => $item): ?>
                                <div class="booking-item d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="fw-bold mb-1"><?= e((string)($item['name'])) ?></h6>
                                        <p class="small mb-1 text-secondary"><i class="bi bi-hash"></i> Booking ID: <span class="fw-semibold"><?= e((string)($item['bookingid'])) ?></span></p>
                                        <p class="text-muted small mb-0">
                                            <i class="bi bi-calendar"></i> <?= e((string)($item['checkin'])) ?>
                                            |
                                            <i class="bi bi-door-open"></i> <?= e((string)($item['roomstyle'])) ?>
                                        </p>
                                        <p class="text-muted small mb-0">
                                            <i class="bi bi-cash-stack"></i> <?= e((string)($item['payment'])) ?>
                                        </p>
                                    </div>
                                    <div class="text-end">
                                        <div class="mb-2">
                                            <span class="status-badge bg-warning-subtle text-warning">
                                                Waiting for Payment
                                            </span>
                                        </div>
                                        <h6 class="fw-bold">฿<?= e((string)(number_format($item['totalprice'], 2))) ?></h6>
                                        <a href="payment.php?order=<?= e(rawurlencode((string)$item['bookingid'])) ?>"
                                           class="btn btn-dark btn-sm rounded-pill px-3">Pay Now</a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Upcoming -->
                    <div class="tab-pane fade <?= $activeTab === 'upcoming' ? 'show active' : '' ?>" id="upcoming">
                        <?php if (empty($up)): ?>
                            <div class="text-center py-5 text-muted">No upcoming bookings</div>
                        <?php else: ?>
                            <?php foreach ($up as $item): ?>
                                <div class="booking-item d-flex justify-content-between align-items-center border-start border-success border-4">
                                    <div>
                                        <h6 class="fw-bold mb-1"><?= e((string)($item['name'])) ?></h6>
                                        <p class="small mb-1 text-secondary"><i class="bi bi-hash"></i> Booking ID: <span class="fw-semibold"><?= e((string)($item['bookingid'])) ?></span></p>
                                        <p class="text-muted small mb-0">
                                            <i class="bi bi-calendar-check"></i> <?= e((string)($item['checkin'])) ?>
                                            |
                                            <i class="bi bi-door-open"></i> <?= e((string)($item['roomstyle'])) ?>
                                        </p>
                                    </div>
                                    <div class="text-end">
                                        <div class="mb-2">
                                            <span class="status-badge bg-success-subtle text-success">
                                                Payment Completed
                                            </span>
                                        </div>
                                        <h6 class="fw-bold">฿<?= e((string)(number_format($item['totalprice'], 2))) ?></h6>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Past -->
                    <div class="tab-pane fade <?= $activeTab === 'past' ? 'show active' : '' ?>" id="past">
                        <?php if (empty($past)): ?>
                            <div class="text-center py-5 text-muted">No past booking history</div>
                        <?php else: ?>
                            <?php foreach ($past as $item): ?>
                                <div class="booking-item d-flex justify-content-between align-items-center border-start border-secondary border-4 opacity-75">
                                    <div>
                                        <h6 class="fw-bold mb-1 text-muted"><?= e((string)($item['name'])) ?></h6>
                                        <p class="small mb-1 text-muted"><i class="bi bi-hash"></i> Booking ID: <span class="fw-semibold"><?= e((string)($item['bookingid'])) ?></span></p>
                                        <p class="text-muted small mb-0">
                                            <i class="bi bi-calendar-check"></i> <?= e((string)($item['checkin'])) ?>
                                            |
                                            <i class="bi bi-door-open"></i> <?= e((string)($item['roomstyle'])) ?>
                                        </p>
                                    </div>
                                    <div class="text-end">
                                        <div class="mb-2">
                                            <span class="status-badge bg-secondary-subtle text-secondary">
                                                Completed
                                            </span>
                                        </div>
                                        <h6 class="fw-bold text-muted">
                                            ฿<?= e((string)(number_format($item['totalprice'], 2))) ?>
                                        </h6>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                </div><!-- /.tab-content -->
            </div><!-- /.card -->
        </div><!-- /.col-md-8 -->
    </div><!-- /.row -->
</div><!-- /.container -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
