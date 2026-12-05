<?php
require_once __DIR__ . '/config.php';

$roomid = trim((string)($_GET['id'] ?? ''));

if ($roomid === '') {
    http_response_code(400);
    exit('ไม่พบรหัสห้องพัก');
}

$stmt = $conn->prepare('SELECT * FROM room WHERE roomid = ? LIMIT 1');
$stmt->execute([$roomid]);
$row = $stmt->fetch();

if (!$row) {
    http_response_code(404);
    exit('ไม่พบข้อมูลโรงแรมที่คุณต้องการ');
}
?>

<?php
$pageTitle = (string)$row['name'];
include __DIR__ . '/partials/head.php';
?>
<main class="wrap">
    <a class="back" href="main.php">← Back to rooms</a>

    <div class="detail">
        <img
            class="detail-img"
            src="<?= e((string)$row['picture']) ?>"
            alt="<?= e((string)$row['name']) ?>"
            onerror="this.src='images/placeholder.svg'"
        >

        <aside class="panel">
            <h1><?= e((string)$row['name']) ?></h1>
            <p class="rate" style="margin:6px 0 0">★ <?= e((string)$row['star']) ?></p>

            <dl>
                <dt>Style</dt>
                <dd><?= e(ucfirst((string)$row['roomstyle'])) ?></dd>
                <dt>Floor</dt>
                <dd><?= e((string)$row['floor']) ?></dd>
                <dt>Capacity</dt>
                <dd>Up to <?= e((string)$row['countuser']) ?> guests</dd>
                <dt>Available</dt>
                <dd><?= e((string)$row['countroom']) ?> rooms</dd>
            </dl>

            <p class="price" style="margin:0 0 16px">
                <strong>฿<?= e(number_format((float)$row['price'])) ?></strong> / night
            </p>
            <a class="btn block" href="booking.php?id=<?= e(rawurlencode((string)$row['roomid'])) ?>">Book this room</a>
        </aside>
    </div>

    <section style="max-width:62ch;margin-top:8px">
        <h2 style="font-size:1.1rem;margin-bottom:8px">About this room</h2>
        <p class="muted"><?= e((string)$row['roomdetail']) ?></p>
    </section>
</main>
</body>
</html>
