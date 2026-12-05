<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>สมัครสมาชิก · Soda Hotel</title>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <main class="auth">
        <div class="auth-card">
            <a class="back" href="main.php">← Back</a>
            <h1>สมัครสมาชิก</h1>
            <form action="saveRegister.php" method="post">
                <label>Username
                    <input type="text" name="username" autocomplete="username" required>
                </label>
                <label>Password
                    <input type="password" name="password" autocomplete="new-password" required>
                </label>
                <label>Phone
                    <input type="text" name="phone" inputmode="tel" autocomplete="tel" required>
                </label>
                <label>Email
                    <input type="email" name="email" autocomplete="email" required>
                </label>
                <input class="btn" type="submit" value="บันทึกข้อมูล">
            </form>
            <p class="alt">
                <a href="loginhotel.php">มีบัญชีอยู่แล้ว? เข้าสู่ระบบ</a>
            </p>
        </div>
    </main>
</body>
</html>
