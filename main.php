<?php
require_once __DIR__ . '/config.php';

$destination = trim((string)($_GET['destination'] ?? ''));
$guests = isset($_GET['guests']) && $_GET['guests'] !== ''
    ? max(0, (int)$_GET['guests'])
    : 0;
$category = trim((string)($_GET['category'] ?? 'All'));
$price_limit = isset($_GET['price'])
    ? max(0, min(2000, (int)$_GET['price']))
    : 2000;

$sql = 'SELECT * FROM room WHERE price <= ?';
$params = [$price_limit];

if ($destination !== '') {
    $sql .= ' AND name ILIKE ?';
    $params[] = '%' . $destination . '%';
}

if ($guests > 0) {
    $sql .= ' AND countuser >= ?';
    $params[] = $guests;
}

if ($category !== '' && strtolower($category) !== 'all') {
    $sql .= ' AND LOWER(roomstyle) = LOWER(?)';
    $params[] = $category;
}

$sql .= ' ORDER BY roomid';

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$rooms = $stmt->fetchAll();

$catStmt = $conn->prepare(
    "SELECT DISTINCT roomstyle
     FROM room
     WHERE roomstyle IS NOT NULL AND roomstyle <> ''
     ORDER BY roomstyle"
);
$catStmt->execute();
?>

<?php
$pageTitle = 'Rooms';
$navActive = 'rooms';
include __DIR__ . '/partials/head.php';
?>
<main class="wrap">
    <div class="page-head">
        <h1>Find your room</h1>
        <p class="muted">Search by name or number of guests, then filter by style and price.</p>
    </div>

    <form method="GET" action="main.php">
        <div class="search">
            <label>Destination
                <input type="text" name="destination" placeholder="Where are you going?" value="<?= e($destination) ?>">
            </label>
            <label>Guests
                <input type="number" name="guests" min="1" placeholder="Any" value="<?= e((string)($guests > 0 ? $guests : '')) ?>">
            </label>
            <button type="submit" class="btn">Search</button>
        </div>

        <div class="refine">
            <div class="chips" role="radiogroup" aria-label="Room style">
                <?php $all_checked = (strtolower($category) === 'all') ? 'checked' : ''; ?>
                <label class="chip">
                    <input type="radio" name="category" value="All" <?= $all_checked ?> onchange="this.form.submit()">
                    <span>All</span>
                </label>

                <?php while ($cr = $catStmt->fetch()): ?>
                    <?php
                    $cn = $cr['roomstyle'];
                    if (empty($cn)) {
                        continue;
                    }
                    $ck = (strtolower($category) === strtolower($cn)) ? 'checked' : '';
                    ?>
                    <label class="chip">
                        <input type="radio" name="category" value="<?= e($cn) ?>" <?= $ck ?> onchange="this.form.submit()">
                        <span><?= e(ucfirst($cn)) ?></span>
                    </label>
                <?php endwhile; ?>
            </div>

            <label class="price-f">Up to ฿<span id="pv"><?= e((string)$price_limit) ?></span>
                <input
                    type="range"
                    name="price"
                    min="0"
                    max="2000"
                    step="100"
                    value="<?= e((string)$price_limit) ?>"
                    oninput="pv.textContent=this.value"
                    onchange="this.form.submit()"
                >
            </label>
        </div>
    </form>

    <div class="grid">
        <?php if ($rooms): ?>
            <?php foreach ($rooms as $row): ?>
                <?php $rid = e(rawurlencode((string)$row['roomid'])); ?>
                <article class="room">
                    <a href="detail.php?id=<?= $rid ?>">
                        <img
                            class="room-img"
                            src="<?= e((string)$row['picture']) ?>"
                            alt="<?= e((string)$row['name']) ?>"
                            loading="lazy"
                            onerror="this.src='images/placeholder.svg'"
                        >
                    </a>
                    <div class="room-body">
                        <div class="row">
                            <h2><a href="detail.php?id=<?= $rid ?>"><?= e((string)$row['name']) ?></a></h2>
                            <span class="rate">★ <?= e((string)$row['star']) ?></span>
                        </div>
                        <p class="meta">
                            <?= e(ucfirst((string)$row['roomstyle'])) ?>
                            · Floor <?= e((string)$row['floor']) ?>
                            · Up to <?= e((string)$row['countuser']) ?> guests
                        </p>
                        <div class="row">
                            <div class="price"><strong>฿<?= e(number_format($row['price'])) ?></strong> / night</div>
                            <a href="booking.php?id=<?= $rid ?>" class="btn sm">Book</a>
                        </div>
                        <p class="muted small" style="margin:0"><?= e((string)$row['countroom']) ?> rooms left</p>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="empty">
                <h2>ไม่พบห้องพักที่ตรงตามเงื่อนไข</h2>
                <p class="muted">ลองปรับราคาหรือเปลี่ยนประเภทห้องดูนะครับ</p>
                <a href="main.php" class="btn ghost">ล้างตัวกรองทั้งหมด</a>
            </div>
        <?php endif; ?>
    </div>
</main>
</body>
</html>
