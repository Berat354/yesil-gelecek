<?php
declare(strict_types=1);

require __DIR__ . DIRECTORY_SEPARATOR . 'config.php';
require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'functions.php';

if (is_user()) {
    redirect('farm-dashboard.php');
}

$error = '';
$fullName = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $fullName = trim(is_string($_POST['full_name'] ?? null) ? $_POST['full_name'] : '');
    $emailInput = trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : '');
    $email = mb_check_encoding($emailInput, 'UTF-8') ? mb_strtolower($emailInput, 'UTF-8') : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

    if (
        $fullName === ''
        || !mb_check_encoding($fullName, 'UTF-8')
        || mb_strlen($fullName, 'UTF-8') > 120
        || preg_match('/[\x00-\x1F\x7F]/', $fullName) === 1
    ) {
        $error = 'Ad soyad alanını kontrol edin; en fazla 120 karakter olmalıdır.';
    } elseif (
        strlen($email) > 254
        || filter_var($email, FILTER_VALIDATE_EMAIL) === false
    ) {
        $error = 'Geçerli bir e-posta adresi girin.';
    } elseif (
        !mb_check_encoding($password, 'UTF-8')
        || mb_strlen($password, 'UTF-8') < 8
        || strlen($password) > 72
    ) {
        $error = 'Şifre en az 8 karakter olmalı ve 72 baytı aşmamalıdır.';
    } else {
        $existingUser = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $existingUser->execute(['email' => $email]);
        if ($existingUser->fetchColumn()) {
            $error = 'Bu e-posta adresi daha önce kayıt edilmiş. Giriş yapabilir veya başka bir adres kullanabilirsiniz.';
        } else {
            try {
                $insert = $pdo->prepare(
                    'INSERT INTO users (full_name, email, password_hash)
                     VALUES (:full_name, :email, :password_hash)'
                );
                $insert->execute([
                    'full_name' => $fullName,
                    'email' => $email,
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                ]);
            } catch (PDOException $exception) {
                if ($exception->getCode() !== '23000') {
                    throw $exception;
                }
                $error = 'Bu e-posta adresi daha önce kayıt edilmiş. Giriş yapabilir veya başka bir adres kullanabilirsiniz.';
            }

            if ($error === '') {
                set_flash('success', 'Kaydınız tamamlandı. Şimdi giriş yapabilirsiniz.');
                redirect('login.php');
            }
        }
    }
}

$flash = get_flash();
?>
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#183c2b">
    <title>Kayıt Ol | Yeşil Gelecek</title>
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
                <li class="nav-item"><a class="nav-link" href="login.php">Giriş Yap</a></li>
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
        <h1>Aramıza katılın</h1>
        <p class="login-intro">Sulama takibinizi hesabınıza kaydedin, bitki bakım bilgilerine ve hava durumuna göz atın.</p>
        <?php if ($error !== ''): ?><div class="alert alert-danger py-2" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" action="register.php">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <div class="mb-3"><label class="form-label" for="full-name">Ad soyad</label><input class="form-control" id="full-name" name="full_name" type="text" maxlength="120" autocomplete="name" value="<?= e($fullName) ?>" required autofocus></div>
            <div class="mb-3"><label class="form-label" for="email">E-posta</label><input class="form-control" id="email" name="email" type="email" maxlength="254" autocomplete="email" value="<?= e($email) ?>" required></div>
            <div class="mb-4"><label class="form-label" for="password">Şifre <span class="optional-label">En az 8 karakter</span></label><input class="form-control" id="password" name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required></div>
            <button class="btn btn-dark-green w-100" type="submit">Kayıt ol <span aria-hidden="true">→</span></button>
        </form>
        <p class="login-intro mt-4 mb-0">Zaten hesabınız var mı? <a href="login.php">Giriş yapın</a></p>
        <a class="back-to-site" href="index.php">← Ana sayfaya dön</a>
    </section>
</main>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
