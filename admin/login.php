<?php
declare(strict_types=1);

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.php';
require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'functions.php';

if (is_admin()) {
    redirect('index.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim(is_string($_POST['username'] ?? null) ? $_POST['username'] : '');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $statement = $pdo->prepare('SELECT id, username, password_hash FROM admins WHERE username = :username LIMIT 1');
    $statement->execute(['username' => $username]);
    $admin = $statement->fetch();

    if ($admin && password_verify($password, $admin['password_hash'])) {
        session_regenerate_id(true);
        unset($_SESSION['user_id'], $_SESSION['user_name']);
        $_SESSION['admin_id'] = (int) $admin['id'];
        $_SESSION['admin_username'] = $admin['username'];
        redirect('index.php');
    }

    $error = 'Kullanıcı adı veya parola hatalı.';
}

$pageTitle = 'Yönetici girişi';
require __DIR__ . DIRECTORY_SEPARATOR . '_header.php';
?>
<section class="login-card">
    <div class="login-brand-mark" aria-hidden="true">Y</div>
    <span class="eyebrow">YEŞİL GELECEK</span>
    <h1>Yönetici girişi</h1>
    <p class="login-intro">Yönetim panelinize erişmek için bilgilerinizi girin.</p>
    <?php if ($error !== ''): ?><div class="alert alert-danger py-2" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="login.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="mb-3"><label class="form-label" for="username">Kullanıcı adı</label><input class="form-control" id="username" name="username" type="text" maxlength="80" autocomplete="username" required autofocus></div>
        <div class="mb-4"><label class="form-label" for="password">Parola</label><input class="form-control" id="password" name="password" type="password" autocomplete="current-password" required></div>
        <button class="btn btn-dark-green w-100" type="submit">Giriş yap <span aria-hidden="true">→</span></button>
    </form>
    <a class="back-to-site" href="../index.php">← Ana sayfaya dön</a>
</section>
<?php require __DIR__ . DIRECTORY_SEPARATOR . '_footer.php'; ?>
