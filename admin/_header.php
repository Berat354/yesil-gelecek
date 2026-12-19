<?php
declare(strict_types=1);

$isAdminLayout = is_admin();
$adminFlash = get_flash();
?>
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#183c2b">
    <title><?= e($pageTitle ?? 'Yönetim Paneli') ?> | Yeşil Gelecek</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <link href="../assets/css/admin.css" rel="stylesheet">
</head>
<body class="admin-body">
<nav class="navbar navbar-dark admin-nav">
    <div class="container-fluid px-3 px-lg-4">
        <a class="navbar-brand d-flex align-items-center gap-2" href="index.php"><span class="brand-mark" aria-hidden="true">Y</span><span>yeşil<span class="brand-light">gelecek</span></span><span class="admin-badge">YÖNETİM</span></a>
        <?php if ($isAdminLayout): ?>
            <div class="d-flex align-items-center gap-3">
                <a class="admin-site-link d-none d-sm-inline" href="../index.php">Ana site ↗</a>
                <span class="admin-user d-none d-md-inline"><?= e((string) $_SESSION['admin_username']) ?></span>
                <form method="post" action="logout.php">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <button class="btn btn-outline-light btn-sm" type="submit">Çıkış</button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</nav>
<?php if ($isAdminLayout): ?>
    <div class="admin-layout">
        <aside class="admin-sidebar">
            <span class="sidebar-label">MENÜ</span>
            <a class="sidebar-link <?= ($activePage ?? '') === 'dashboard' ? 'active' : '' ?>" href="index.php" aria-label="Genel bakış" title="Genel bakış"><span aria-hidden="true">⌂</span> Genel bakış</a>
            <a class="sidebar-link <?= ($activePage ?? '') === 'products' ? 'active' : '' ?>" href="products.php" aria-label="Ürünler" title="Ürünler"><span aria-hidden="true">✳</span> Ürünler</a>
            <a class="sidebar-link <?= ($activePage ?? '') === 'messages' ? 'active' : '' ?>" href="messages.php" aria-label="Mesajlar" title="Mesajlar"><span aria-hidden="true">✉</span> Mesajlar</a>
            <div class="sidebar-foot">Toprağın iyiliği,<br>yarının umudu.</div>
        </aside>
        <main class="admin-main">
            <?php if ($adminFlash !== null): ?>
                <div class="alert alert-<?= e($adminFlash['type'] === 'success' ? 'success' : 'danger') ?> alert-dismissible fade show" role="alert">
                    <?= e($adminFlash['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
                </div>
            <?php endif; ?>
<?php else: ?>
    <main class="login-main">
        <?php if ($adminFlash !== null): ?>
            <div class="alert alert-<?= e($adminFlash['type'] === 'success' ? 'success' : 'danger') ?> alert-dismissible fade show" role="alert">
                <?= e($adminFlash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
            </div>
        <?php endif; ?>
<?php endif; ?>
