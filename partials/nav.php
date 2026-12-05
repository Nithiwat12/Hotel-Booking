<header class="nav">
    <div class="nav-in">
        <a class="brand" href="main.php">Soda Hotel</a>
        <nav aria-label="Main">
            <a href="main.php"<?= ($navActive ?? '') === 'rooms' ? ' aria-current="page"' : '' ?>>Rooms</a>
            <a href="cart.php"<?= ($navActive ?? '') === 'cart' ? ' aria-current="page"' : '' ?>>Cart</a>
        </nav>
        <div class="nav-auth">
            <?php if (isset($_SESSION['Username'])): ?>
                <a href="profile.php"><?= e((string)$_SESSION['Username']) ?></a>
                <a class="btn ghost sm" href="logout.php">Logout</a>
            <?php else: ?>
                <a href="loginhotel.php">Login</a>
                <a class="btn sm" href="register.php">Register</a>
            <?php endif; ?>
        </div>
    </div>
</header>
