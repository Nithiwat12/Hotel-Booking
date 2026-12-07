<?php
require_once __DIR__ . '/config.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $roomid = trim((string)($_POST['roomid'] ?? ''));

    // Delete a room only when it has no booking history.
    if (isset($_POST['delete'])) {
        if ($roomid === '') {
            http_response_code(400);
            exit('Room ID is required.');
        }

        $checkStmt = $conn->prepare(
            'SELECT COUNT(*) FROM orders WHERE roomid = ?'
        );
        $checkStmt->execute([$roomid]);

        if ((int)$checkStmt->fetchColumn() > 0) {
            header('Location: edit_room.php?error=room_has_bookings');
            exit;
        }

        try {
            $deleteStmt = $conn->prepare('DELETE FROM room WHERE roomid = ?');
            $deleteStmt->execute([$roomid]);

            if ($deleteStmt->rowCount() === 0) {
                header('Location: edit_room.php?error=room_not_found');
                exit;
            }
        } catch (PDOException $e) {
            // The foreign-key constraint is the final protection against
            // deleting a room that is referenced by an order.
            header('Location: edit_room.php?error=room_has_bookings');
            exit;
        }

        header('Location: edit_room.php?deleted=1');
        exit;
    }

    $floor = trim((string)($_POST['floor'] ?? ''));
    $roomstyle = trim((string)($_POST['roomstyle'] ?? ''));
    $roomdetail = trim((string)($_POST['roomdetail'] ?? ''));
    $price = max(0, (float)($_POST['price'] ?? 0));
    $countroom = max(0, (int)($_POST['countroom'] ?? 0));
    $countuser = max(1, (int)($_POST['countuser'] ?? 1));
    $star = min(5, max(0, (float)($_POST['star'] ?? 0)));
    $picture = trim((string)($_POST['picture'] ?? ''));
    $name = trim((string)($_POST['name'] ?? ''));

    if ($roomid === '' || $name === '') {
        http_response_code(400);
        exit('Room ID and name are required.');
    }

    if (isset($_POST['add'])) {
        $stmt = $conn->prepare(
            'INSERT INTO room
                (roomid, floor, roomstyle, roomdetail, price, countroom, countuser, star, picture, name)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        try {
            $stmt->execute([
                $roomid, $floor, $roomstyle, $roomdetail, $price,
                $countroom, $countuser, $star, $picture, $name,
            ]);
        } catch (PDOException $e) {
            http_response_code(400);
            exit('Could not add room (is the Room ID already used?). <a href="edit_room.php">Back</a>');
        }
    } elseif (isset($_POST['update'])) {
        $stmt = $conn->prepare(
            'UPDATE room
             SET floor = ?, roomstyle = ?, roomdetail = ?, price = ?, countroom = ?,
                 countuser = ?, star = ?, picture = ?, name = ?
             WHERE roomid = ?'
        );
        $stmt->execute([
            $floor, $roomstyle, $roomdetail, $price, $countroom,
            $countuser, $star, $picture, $name, $roomid,
        ]);
    }

    header('Location: edit_room.php');
    exit;
}

$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    // Escape LIKE wildcards supplied by the user before adding contains wildcards.
    $like = '%' . addcslashes($q, '\\%_') . '%';
    $stmt = $conn->prepare(
        "SELECT * FROM room
         WHERE roomid ILIKE ? ESCAPE '\\'
            OR name ILIKE ? ESCAPE '\\'
            OR roomstyle ILIKE ? ESCAPE '\\'
            OR floor ILIKE ? ESCAPE '\\'
         ORDER BY roomid"
    );
    $stmt->execute([$like, $like, $like, $like]);
    $result = $stmt;
} else {
    $result = $conn->query('SELECT * FROM room ORDER BY roomid');
}
?>

<html>
<head>
    <style>
        body {
            background: #111;
            font-family: Arial;
            color: white;
        }

        h2 {
            color: orange;
            text-align: center;
        }

        table {
            width: 95%;
            margin: auto;
            border-collapse: collapse;
        }

        th {
            background: orange;
            color: black;
            padding: 10px;
        }

        td {
            padding: 8px;
            background: #222;
        }

        input {
            width: 100%;
            padding: 5px;
            box-sizing: border-box;
        }

        button {
            background: orange;
            border: none;
            padding: 8px 15px;
            font-weight: bold;
            cursor: pointer;
        }

        button:hover {
            background: #ff6a00;
        }

        .delete-btn {
            background: #dc3545;
            color: white;
            margin-top: 5px;
        }

        .delete-btn:hover {
            background: #b02a37;
        }

        .back-btn {
            display: inline-block;
            margin: 20px;
            padding: 10px 20px;
            background: #ff7a00;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-weight: bold;
        }

        .search-bar {
            width: 95%;
            margin: 0 auto 15px;
            display: flex;
            gap: 8px;
        }

        .search-bar input {
            flex: 1;
        }

        .search-bar a {
            color: orange;
            align-self: center;
        }

        .back-btn:hover {
            background: #cc6200;
        }

        .message {
            width: 95%;
            margin: 10px auto;
            text-align: center;
            font-weight: bold;
        }

        .success {
            color: #28a745;
        }

        .error {
            color: #ff6b6b;
        }
    </style>
</head>

<body>
    <h2>จัดการข้อมูลห้องพัก</h2>
    <a href="adminplay.php" class="back-btn">← play back</a>

    <?php if (isset($_GET['deleted'])): ?>
        <p class="message success">ลบห้องพักเรียบร้อยแล้ว</p>
    <?php elseif (($_GET['error'] ?? '') === 'room_has_bookings'): ?>
        <p class="message error">ไม่สามารถลบห้องนี้ได้ เนื่องจากมีประวัติการจอง</p>
    <?php elseif (($_GET['error'] ?? '') === 'room_not_found'): ?>
        <p class="message error">ไม่พบห้องพักที่ต้องการลบ</p>
    <?php endif; ?>

    <form method="get" class="search-bar">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="ค้นหาห้อง: Room ID / ชื่อ / Style / ชั้น">
        <button type="submit">ค้นหา</button>
        <?php if ($q !== ''): ?><a href="edit_room.php">ล้างการค้นหา</a><?php endif; ?>
    </form>

    <table border="1">
        <tr>
            <th>RoomID</th>
            <th>Floor</th>
            <th>Style</th>
            <th>Detail</th>
            <th>Price</th>
            <th>Room</th>
            <th>User</th>
            <th>Star</th>
            <th>Picture</th>
            <th>Name</th>
            <th>Actions</th>
        </tr>

        <!-- เพิ่มห้องใหม่ -->
        <form method="post">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <tr>
                <td><input name="roomid"></td>
                <td><input name="floor"></td>
                <td><input name="roomstyle"></td>
                <td><input name="roomdetail"></td>
                <td><input name="price"></td>
                <td><input name="countroom"></td>
                <td><input name="countuser"></td>
                <td><input name="star"></td>
                <td><input name="picture"></td>
                <td><input name="name"></td>
                <td>
                    <button name="add">เพิ่ม</button>
                </td>
            </tr>
        </form>

        <!-- ห้องที่มีอยู่ -->
        <?php while ($row = $result->fetch()): ?>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
                <tr>
                    <td><input name="roomid" value="<?= e((string)$row['roomid']) ?>" readonly></td>
                    <td><input name="floor" value="<?= e((string)$row['floor']) ?>"></td>
                    <td><input name="roomstyle" value="<?= e((string)$row['roomstyle']) ?>"></td>
                    <td><input name="roomdetail" value="<?= e((string)$row['roomdetail']) ?>"></td>
                    <td><input name="price" value="<?= e((string)$row['price']) ?>"></td>
                    <td><input name="countroom" value="<?= e((string)$row['countroom']) ?>"></td>
                    <td><input name="countuser" value="<?= e((string)$row['countuser']) ?>"></td>
                    <td><input name="star" value="<?= e((string)$row['star']) ?>"></td>
                    <td><input name="picture" value="<?= e((string)$row['picture']) ?>"></td>
                    <td><input name="name" value="<?= e((string)$row['name']) ?>"></td>
                    <td>
                        <button type="submit" name="update">Update</button>
                        <button
                            type="submit"
                            name="delete"
                            class="delete-btn"
                            onclick="return confirm('คุณต้องการลบห้องพักนี้ใช่หรือไม่?');"
                        >Delete</button>
                    </td>
                </tr>
            </form>
        <?php endwhile; ?>
    </table>
</body>
</html>
