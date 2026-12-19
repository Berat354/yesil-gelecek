<?php
declare(strict_types=1);

require __DIR__ . DIRECTORY_SEPARATOR . 'config.php';
require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'functions.php';

if (is_user()) {
    redirect('farm-dashboard.php');
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $emailInput = trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : '');
    $email = mb_check_encoding($emailInput, 'UTF-8') ? mb_strtolower($emailInput, 'UTF-8') : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if (
        filter_var($email, FILTER_VALIDATE_EMAIL) !== false
        && strlen($email) <= 254
        && mb_check_encoding($password, 'UTF-8')
        && strlen($password) <= 72
    ) {
        $statement = $pdo->prepare('SELECT id, full_name, email, password_hash FROM users WHERE email = :email LIMIT 1');
        $statement->execute(['email' => $email]);
        $user = $statement->fetch();
    } else {
        $user = false;
    }

    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        unset($_SESSION['admin_id'], $_SESSION['admin_username']);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['user_name'] = $user['full_name'];
        unset($_SESSION['csrf_token']);

        $browserOwnerToken = $_COOKIE['yg_plant_owner'] ?? '';
        if (is_string($browserOwnerToken) && preg_match('/\A[a-f0-9]{64}\z/', $browserOwnerToken)) {
            $claimPlants = $pdo->prepare(
                'UPDATE user_plants
                 SET user_id = :user_id
                 WHERE owner_token = :owner_token AND user_id IS NULL'
            );
            $claimPlants->execute([
                'user_id' => (int) $user['id'],
                'owner_token' => hash('sha256', $browserOwnerToken),
            ]);
            setcookie('yg_plant_owner', '', [
                'expires' => time() - 3600,
                'path' => '/',
                'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        redirect('farm-dashboard.php');
    }

    $error = 'E-posta adresi veya şifre hatalı.';
}

$flash = get_flash();
?>
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#183c2b">
    <title>Giriş Yap | Yeşil Gelecek</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <link href="assets/css/admin.css" rel="stylesheet">
</head>
<body class="admin-body account-page">
<nav class="navbar navbar-expand-lg navbar-dark site-nav account-site-nav">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2" href="index.php#anasayfa"><span class="brand-mark" aria-hidden="true">Y</span><span>yeşil<span class="brand-light">gelecek</span></span></a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#accountNavigation" aria-controls="accountNavigation" aria-expanded="false" aria-label="Menüyü aç"><span class="navbar-toggler-icon"></span></button>
        <div class="collapse navbar-collapse" id="accountNavigation">
            <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-3">
                <li class="nav-item"><a class="nav-link" href="index.php#hakkimizda">Hikâyemiz</a></li>
                <li class="nav-item"><a class="nav-link" href="index.php#urunler">Ürünler</a></li>
                <li class="nav-item"><a class="nav-link" href="smart-farming.php">Akıllı Tarım</a></li>
                <li class="nav-item"><a class="nav-link" href="index.php#iletisim">İletişim</a></li>
                <li class="nav-item"><a class="btn btn-nav" href="register.php">Kayıt Ol</a></li>
            </ul>
        </div>
    </div>
</nav>
<main class="login-main">
    <?php if ($flash !== null): ?>
        <div class="alert alert-<?= e($flash['type'] === 'success' ? 'success' : 'danger') ?>" role="alert"><?= e($flash['message']) ?></div>
    <?php endif; ?>
    <section class="login-card">
        <div class="login-brand-mark" aria-hidden="true">Y</div>
        <span class="eyebrow">YEŞİL GELECEK · KULLANICI HESABI</span>
        <h1>Tekrar hoş geldiniz</h1>
        <p class="login-intro">Sulama takibinize ve kişisel bitki listenize devam etmek için giriş yapın.</p>
        <?php if ($error !== ''): ?><div class="alert alert-danger py-2" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="login.php">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <div class="mb-3"><label class="form-label" for="email">E-posta</label><input class="form-control" id="email" name="email" type="email" maxlength="254" autocomplete="email" value="<?= e($email) ?>" required autofocus></div>
            <div class="mb-4"><label class="form-label" for="password">Şifre</label><input class="form-control" id="password" name="password" type="password" maxlength="72" autocomplete="current-password" required></div>
            <button class="btn btn-dark-green w-100" type="submit">Giriş yap <span aria-hidden="true">→</span></button>
        </form>
        <p class="login-intro mt-4 mb-0">Hesabınız yok mu? <a href="register.php">Kayıt olun</a></p>
        <a class="back-to-site" href="index.php">← Ana sayfaya dön</a>
    </section>
</main>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
