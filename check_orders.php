<?php
require_once __DIR__ . '/config.php';
requireAdmin();

$result = $conn->query('SELECT * FROM orders ORDER BY bookingdate DESC, created_at DESC');
?>

<!DOCTYPE html>
<html>
<head>
    <title>Check Orders</title>

    <style>
        body {
            font-family: Arial;
            background: #111;
            margin: 0;
        }

        .header {
            background: #ff7a00;
            color: white;
            padding: 15px;
            font-size: 22px;
        }

        .container {
            width: 80%;
            margin: auto;
            margin-top: 30px;
        }

        .card {
            background: white;
            border-left: 8px solid #ff7a00;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.2);
        }

        .row {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .hotelname {
            font-size: 20px;
            font-weight: bold;
        }

        .info {
            color: #555;
            margin-top: 5px;
        }

        .price {
            font-size: 20px;
            font-weight: bold;
        }

        .status {
            background: #c8f1d3;
            color: #2e7d32;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 13px;
        }

        .btn {
            background: #222;
            color: white;
            padding: 10px 20px;
            border-radius: 20px;
            text-decoration: none;
        }

        .btn:hover {
            background: #ff7a00;
        }
    </style>
</head>

<body>
    <div class="header">
        Admin : ตรวจสอบข้อมูลการจอง
        <a class="btn" href="adminplay.php">play back</a>
    </div>

    <div class="container">
        <?php while ($row = $result->fetch()): ?>
            <div class="card">
                <div class="row">
                    <div>
                        <div class="hotelname">
                            OrderID : <?= e((string)($row['bookingid'])) ?>
                        </div>
                        <div class="info">
                            Room ID : <?= e((string)($row['roomid'])) ?>
                        </div>
                        <div class="info">
                            Booking : <?= e((string)($row['bookingdate'])) ?>
                        </div>
                        <div class="info">
                            Check-in : <?= e((string)($row['checkin'])) ?> |
                            Check-out : <?= e((string)($row['checkout'])) ?>
                        </div>
                        <div class="info">
                            Guest : <?= e((string)($row['guest_name'] ?? '')) ?>
                            (<?= e((string)($row['guest_email'] ?? '')) ?>) <br>
                            Guests : <?= e((string)($row['guests'] ?? 1)) ?> |
                            Rooms : <?= e((string)($row['countroom'])) ?> <br>
                            User : <?= e((string)($row['username'])) ?> |
                            Phone : <?= e((string)($row['phone'])) ?>
                        </div>
                    </div>

                    <div align="right">
                        <div class="status">
                            <?= e((string)($row['paymentstatus'])) ?> · <?= e((string)($row['payment'])) ?>
                        </div>

                        <br>

                        <div class="price">
                            ฿<?= e((string)(number_format($row['totalprice'], 2))) ?>
                        </div>

                        <br>

                        <?php if ($row['paymentstatus'] === 'Upcoming'): ?>
                            <form method="POST" action="checkout.php" style="display:inline">
                                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                <input type="hidden" name="id" value="<?= e((string)$row['bookingid']) ?>">
                                <button type="submit" class="btn" style="border:0;cursor:pointer">Check - out</button>
                            </form>
                        <?php elseif ($row['paymentstatus'] === 'Unpaid'): ?>
                            <form method="POST" action="markpaid.php" style="display:inline">
                                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                                <input type="hidden" name="id" value="<?= e((string)$row['bookingid']) ?>">
                                <button type="submit" class="btn" style="border:0;cursor:pointer">Mark as Paid</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endwhile; ?>
    </div>
</body>
</html>
