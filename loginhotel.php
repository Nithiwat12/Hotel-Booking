<?php
session_start();
session_destroy();

$pageTitle = 'เข้าสู่ระบบ';
$noNav = true;
$bodyClass = '';

function e_(string $s)
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>เข้าสู่ระบบ · Soda Hotel</title>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <main class="auth">
        <div class="auth-card">
            <a class="back" href="main.php">← Back</a>
            <h1>เข้าสู่ระบบ</h1>
            <form action="checkLogin.php" method="post">
                <label>Username
                    <input type="text" name="Username" autocomplete="username" required>
                </label>
                <label>Password
                    <input type="password" name="Password" autocomplete="current-password" required>
                </label>
                <input class="btn" type="submit" value="Login">
            </form>
            <p class="alt">
                <a href="register.php">ยังไม่มีบัญชี? สมัครสมาชิก</a>
            </p>
        </div>
    </main>
</body>
</html>
