<?php
declare(strict_types=1);

require __DIR__ . DIRECTORY_SEPARATOR . 'config.php';
require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'functions.php';

$isUser = is_user();
$showMessages = is_string($_GET['section'] ?? null) && $_GET['section'] === 'messages';
if ($showMessages && !$isUser) {
    redirect('login.php');
}

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && is_string($_POST['action'] ?? null)
    && $_POST['action'] === 'mark_replies_read'
) {
    if (!$isUser) {
        redirect('login.php');
    }
    verify_csrf();

    $markRepliesRead = $pdo->prepare(
        'UPDATE messages
         SET reply_read_at = CURRENT_TIMESTAMP
         WHERE user_id = :user_id AND reply IS NOT NULL AND reply_read_at IS NULL'
    );
    $markRepliesRead->execute(['user_id' => current_user_id()]);
    set_flash('success', 'Yeni yönetici yanıtları okundu olarak işaretlendi.');
    redirect('index.php?section=messages#my-messages');
}

$products = $pdo->query('SELECT id, name, description, image FROM products WHERE featured = 1 ORDER BY created_at DESC LIMIT 6')->fetchAll();
$flash = get_flash();
$unreadReplyCount = 0;
$userMessages = [];
if ($isUser) {
    $unreadReplyCountQuery = $pdo->prepare(
        'SELECT COUNT(*)
         FROM messages
         WHERE user_id = :user_id AND reply IS NOT NULL AND reply_read_at IS NULL'
    );
    $unreadReplyCountQuery->execute(['user_id' => current_user_id()]);
    $unreadReplyCount = (int) $unreadReplyCountQuery->fetchColumn();

    if ($showMessages) {
        $userMessagesQuery = $pdo->prepare(
            'SELECT id, subject, message, created_at, status, reply, replied_at, reply_read_at
             FROM messages
             WHERE user_id = :user_id
             ORDER BY created_at DESC, id DESC'
        );
        $userMessagesQuery->execute(['user_id' => current_user_id()]);
        $userMessages = $userMessagesQuery->fetchAll();
    }
}
$contactAccount = null;
if ($isUser) {
    $accountStatement = $pdo->prepare('SELECT full_name, email FROM users WHERE id = :id');
    $accountStatement->execute(['id' => current_user_id()]);
    $contactAccount = $accountStatement->fetch() ?: null;
}
?>
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Yeşil Gelecek ile toprağa saygılı, sürdürülebilir ve güvenilir tarım. Tarladan sofraya doğanın iyiliği.">
    <meta name="theme-color" content="#183c2b">
    <title>Yeşil Gelecek | Toprağın iyiliği, yarının umudu</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark site-nav">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2" href="#anasayfa" aria-label="Yeşil Gelecek ana sayfa">
            <span class="brand-mark" aria-hidden="true">Y</span>
            <span>yeşil<span class="brand-light">gelecek</span></span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavigation" aria-controls="mainNavigation" aria-expanded="false" aria-label="Menüyü aç">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNavigation">
            <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-3">
                <li class="nav-item"><a class="nav-link" href="#hakkimizda">Hikâyemiz</a></li>
                <li class="nav-item"><a class="nav-link" href="#urunler">Ürünler</a></li>
                <li class="nav-item"><a class="nav-link" href="#teknoloji">Yaklaşımımız</a></li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="smart-farming.php" id="smartFarmingMenu" role="button" data-bs-toggle="dropdown" aria-expanded="false">Akıllı Tarım</a>
                    <ul class="dropdown-menu smart-nav-dropdown" aria-labelledby="smartFarmingMenu">
                        <li><a class="dropdown-item" href="<?= $isUser ? 'farm-dashboard.php' : 'login.php' ?>">Tarım Kontrol Paneli</a></li>
                        <li><a class="dropdown-item" href="smart-farming.php#bakim">Bitki Bakımı</a></li>
                        <li><a class="dropdown-item" href="smart-farming.php#sulama">Sulama Takibi</a></li>
                        <li><a class="dropdown-item" href="smart-farming.php#hava">Hava Durumu</a></li>
                        <li><a class="dropdown-item" href="smart-farming.php#oneriler">Tarımsal Öneriler</a></li>
                    </ul>
                </li>
                <li class="nav-item"><a class="nav-link" href="#iletisim">İletişim</a></li>
                <li class="nav-item">
                    <a class="nav-link" href="<?= $isUser ? 'index.php?section=messages#my-messages' : 'login.php' ?>">
                        Mesajlarım<?php if ($isUser && $unreadReplyCount > 0): ?> <span class="message-unread-badge" aria-label="<?= $unreadReplyCount ?> okunmamış yanıt"><?= $unreadReplyCount ?></span><?php endif; ?>
                    </a>
                </li>
                <li class="nav-item account-nav-group">
                    <?php if ($isUser): ?>
                        <span class="account-user-name"><?= e($_SESSION['user_name']) ?></span>
                        <form class="account-nav-form" method="post" action="logout.php">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <button class="btn btn-nav" type="submit">Çıkış</button>
                        </form>
                    <?php else: ?>
                        <a class="nav-link account-nav-login" href="login.php">Giriş Yap</a>
                        <a class="btn btn-nav" href="register.php">Kayıt Ol</a>
                    <?php endif; ?>
                </li>
            </ul>
        </div>
    </div>
</nav>

<main>
    <section class="hero" id="anasayfa">
        <div class="hero-image" role="img" aria-label="Gün ışığında uzanan yemyeşil tarım arazileri"></div>
        <div class="hero-shade"></div>
        <div class="container hero-content">
            <div class="hero-copy reveal">
                <span class="eyebrow eyebrow-light"><span class="eyebrow-dot"></span> DOĞADAN ALDIĞIMIZI DOĞAYA VERİYORUZ</span>
                <h1>Toprağın iyiliği,<br><em>yarının umudu.</em></h1>
                <p>Her tohumda bir yarın, her hasatta daha yaşanabilir bir dünya var. Bereketli topraklar için birlikte üretiyoruz.</p>
                <div class="d-flex flex-wrap gap-3">
                    <a class="btn btn-lime" href="#urunler">Ürünlerimizi keşfedin <span aria-hidden="true">↗</span></a>
                    <a class="btn btn-outline-light hero-secondary" href="#hakkimizda">Hikâyemizi okuyun</a>
                </div>
                <?php if (!$isUser): ?>
                    <div class="account-hero-actions d-flex flex-wrap gap-3">
                        <a class="btn btn-lime" href="register.php">Kayıt Ol <span aria-hidden="true">↗</span></a>
                        <a class="btn btn-outline-light hero-secondary" href="login.php">Giriş Yap</a>
                    </div>
                <?php else: ?>
                    <a class="account-hero-link" href="farm-dashboard.php">Tarım Kontrol Paneli <span aria-hidden="true">↗</span></a>
                <?php endif; ?>
            </div>
            <div class="hero-note">
                <span class="hero-note-icon" aria-hidden="true">✳</span>
                <span>Bugün özenle<br>üretiyor, yarına<br>güvenle bakıyoruz.</span>
            </div>
        </div>
        <a class="scroll-hint" href="#hakkimizda"><span></span> AŞAĞI KAYDIR</a>
    </section>

    <?php if ($flash !== null): ?>
        <div class="container pt-4">
            <div class="alert alert-<?= e($flash['type'] === 'success' ? 'success' : 'danger') ?> alert-dismissible fade show" role="alert">
                <?= e($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
            </div>
        </div>
    <?php endif; ?>

    <section class="intro-section section-pad" id="hakkimizda">
        <div class="container">
            <div class="row align-items-center g-5">
                <div class="col-lg-6 reveal">
                    <div class="intro-image-wrap">
                        <img src="https://images.unsplash.com/photo-1500382017468-9049fed747ef?auto=format&amp;fit=crop&amp;w=1200&amp;q=85" alt="Gün doğumunda bereketli ve verimli tarım arazileri" class="intro-image" loading="lazy">
                        <div class="image-caption"><span class="caption-icon" aria-hidden="true">✳</span><span>Doğaya uyumlu üretim,<br>her adımda sürdürülebilirlik.</span></div>
                    </div>
                </div>
                <div class="col-lg-6 reveal">
                    <span class="eyebrow">BİZİ TANIYIN</span>
                    <h2 class="section-title">Toprakla başlayan,<br><em>geleceğe uzanan</em><br>bir hikâye.</h2>
                    <p class="section-copy">Yeşil Gelecek’te tarımı yalnızca üretmek olarak görmüyoruz. Toprağı, suyu ve emeği koruyarak; sofralarınıza güvenilir, yarınlara verimli bir dünya bırakmak için çalışıyoruz.</p>
                    <p class="section-copy">Geleneksel üretim bilgisini yenilikçi yöntemlerle buluşturuyor, her ürünü doğayla uyum içinde yetiştiriyoruz.</p>
                    <a href="#teknoloji" class="text-link">Nasıl üretiyoruz? <span aria-hidden="true">→</span></a>
                    <div class="stats-row">
                        <div><strong>Doğaya</strong><span>saygılı üretim</span></div>
                        <div><strong>Her hasatta</strong><span>özenli kalite</span></div>
                        <div><strong>Yarınlar için</strong><span>sürdürülebilirlik</span></div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="products-section section-pad" id="urunler">
        <div class="container">
            <div class="section-heading reveal">
                <div>
                    <span class="eyebrow">TOPRAĞIN BEREKETİ</span>
                    <h2 class="section-title">Özenle yetişen<br><em>ürünlerimiz.</em></h2>
                </div>
                <p class="section-copy heading-copy">Tohumdan hasada, her aşamasında emeğimizi ve doğanın cömertliğini taşıyan ürünler.</p>
            </div>
            <div class="row g-4">
                <?php if ($products === []): ?>
                    <div class="col-12"><p class="empty-products">Yeni ürünlerimiz çok yakında burada olacak.</p></div>
                <?php endif; ?>
                <?php foreach ($products as $product): ?>
                    <div class="col-sm-6 col-lg-4 reveal">
                        <article class="product-card">
                            <div class="product-image-wrap">
                                <img src="<?= e(product_image_url($product['image'])) ?>" alt="<?= e($product['name']) ?> üretimi" class="product-image" loading="lazy">
                                <span class="product-tag">ÖZENLE YETİŞTİRİLDİ</span>
                            </div>
                            <div class="product-content">
                                <h3><?= e($product['name']) ?></h3>
                                <p><?= e($product['description']) ?></p>
                                <a href="#iletisim" class="product-link" aria-label="<?= e($product['name']) ?> hakkında bilgi alın">Bilgi alın <span aria-hidden="true">↗</span></a>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="approach-section section-pad" id="teknoloji">
        <div class="container">
            <div class="row align-items-end g-4 mb-5">
                <div class="col-lg-7 reveal">
                    <span class="eyebrow eyebrow-light">DAHA İYİ BİR YARIN İÇİN</span>
                    <h2 class="section-title text-white">Doğayla uyumlu,<br><em>yarınlara hazır.</em></h2>
                </div>
                <div class="col-lg-5 reveal"><p class="approach-intro">Tarımın geleceğini, doğayla kurduğumuz dengede görüyoruz. Teknolojiyi ve sorumlu üretim ilkelerini bu dengeyi korumak için kullanıyoruz.</p></div>
            </div>
            <div class="row g-4">
                <div class="col-md-4 reveal"><article class="approach-card"><span class="approach-number">01</span><span class="approach-icon" aria-hidden="true">⌁</span><h3>Kaynakları gözetiyoruz</h3><p>Su ve toprak kaynaklarını verimli kullanmaya, israfı azaltmaya öncelik veriyoruz.</p></article></div>
                <div class="col-md-4 reveal"><article class="approach-card"><span class="approach-number">02</span><span class="approach-icon" aria-hidden="true">✳</span><h3>Bilgiyle üretiyoruz</h3><p>Tarım teknolojilerinden ve güncel üretim bilgisinden yararlanarak her aşamayı özenle planlıyoruz.</p></article></div>
                <div class="col-md-4 reveal"><article class="approach-card"><span class="approach-number">03</span><span class="approach-icon" aria-hidden="true">↗</span><h3>Yarını düşünüyoruz</h3><p>Bugünkü üretim kararlarımızı, gelecek nesillere bırakacağımız dünya için alıyoruz.</p></article></div>
            </div>
        </div>
    </section>

    <?php if ($showMessages && $isUser): ?>
        <section class="site-messages-section section-pad" id="my-messages" aria-labelledby="my-messages-heading">
            <div class="container">
                <div class="site-messages-heading">
                    <div>
                        <span class="eyebrow">YÖNETİCİ İLE GÖRÜŞMELERİNİZ</span>
                        <h2 class="section-title" id="my-messages-heading">Mesajlarım</h2>
                        <p class="section-copy">Gönderdiğiniz mesajları ve yönetici yanıtlarını burada görebilirsiniz.</p>
                    </div>
                    <?php if ($unreadReplyCount > 0): ?>
                        <span class="site-messages-unread"><?= $unreadReplyCount ?> okunmamış yanıt</span>
                    <?php endif; ?>
                </div>

                <?php if ($unreadReplyCount > 0): ?>
                    <div class="site-messages-notice" role="status">Mesajlarınıza yeni yönetici yanıtı geldi.</div>
                    <form method="post" action="index.php?section=messages#my-messages" class="site-messages-read-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="mark_replies_read">
                        <button class="btn btn-dark-green" type="submit">Yeni yanıtları okundu olarak işaretle</button>
                    </form>
                <?php endif; ?>

                <?php if ($userMessages === []): ?>
                    <div class="site-message-empty">Henüz bir mesajınız yok. İletişim bölümünden bize yazabilirsiniz.</div>
                <?php else: ?>
                    <div class="site-message-list">
                        <?php foreach ($userMessages as $userMessage): ?>
                            <?php $hasReply = is_string($userMessage['reply']) && trim($userMessage['reply']) !== ''; ?>
                            <article class="site-message-card">
                                <div class="site-message-heading">
                                    <h3><?= e($userMessage['subject']) ?></h3>
                                    <time datetime="<?= e(date(DATE_ATOM, strtotime($userMessage['created_at']))) ?>"><?= e(date('d.m.Y · H:i', strtotime($userMessage['created_at']))) ?></time>
                                </div>
                                <span class="site-message-status <?= $hasReply ? 'answered' : '' ?>"><?= $hasReply ? 'Cevaplandı' : 'Yanıt bekliyor' ?></span>
                                <p class="site-message-body"><?= nl2br(e($userMessage['message'])) ?></p>
                                <?php if ($hasReply): ?>
                                    <div class="site-message-reply">
                                        <div class="site-message-reply-heading">
                                            <strong>Yönetici yanıtı</strong>
                                            <time datetime="<?= e(date(DATE_ATOM, strtotime($userMessage['replied_at']))) ?>"><?= e(date('d.m.Y · H:i', strtotime($userMessage['replied_at']))) ?></time>
                                        </div>
                                        <?php if ($userMessage['reply_read_at'] === null): ?><span class="site-message-new">Yeni yanıt</span><?php endif; ?>
                                        <p><?= nl2br(e($userMessage['reply'])) ?></p>
                                    </div>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="contact-section section-pad" id="iletisim">
        <div class="container">
            <div class="row g-5">
                <div class="col-lg-5 reveal">
                    <span class="eyebrow">BİRLİKTE YEŞERTELİM</span>
                    <h2 class="section-title">Bir merhaba,<br><em>güzel bir başlangıç.</em></h2>
                    <p class="section-copy">Ürünlerimiz, iş birlikleri veya aklınızdaki herhangi bir konu için bize yazın. Yanıtları ana sayfadaki Mesajlarım bölümünden takip edebilirsiniz.</p>
                    <div class="contact-note"><span class="contact-note-icon" aria-hidden="true">✳</span><span>Toprağa, emeğe ve<br>paylaşmaya inanıyoruz.</span></div>
                </div>
                <div class="col-lg-7 reveal">
                    <?php if (!$isUser): ?>
                        <div class="contact-login-notice" role="status">
                            <h3>Mesajlarınızı ve yanıtları takip edin</h3>
                            <p>Güvenli hesap eşleştirmesi için mesaj göndermeden önce giriş yapın veya kayıt olun. Eski konuk mesajları hesaplara e-posta adresiyle otomatik bağlanmaz.</p>
                            <div class="d-flex flex-wrap gap-2"><a class="btn btn-dark-green" href="login.php">Giriş yap</a><a class="btn btn-outline-success" href="register.php">Kayıt ol</a></div>
                        </div>
                    <?php elseif ($contactAccount === null): ?>
                        <div class="contact-login-notice" role="alert">
                            <p>Hesap bilgileri yüklenemedi. Lütfen yeniden giriş yapın.</p>
                            <a class="btn btn-dark-green" href="login.php">Giriş sayfasına dön</a>
                        </div>
                    <?php else: ?>
                        <form class="contact-form" method="post" action="contact.php">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <div class="row g-3">
                                <div class="col-md-6"><label class="form-label" for="contact-name">Adınız soyadınız</label><input class="form-control" id="contact-name" type="text" value="<?= e($contactAccount['full_name']) ?>" readonly></div>
                                <div class="col-md-6"><label class="form-label" for="contact-email">Hesap e-postanız</label><input class="form-control" id="contact-email" type="email" value="<?= e($contactAccount['email']) ?>" readonly></div>
                                <div class="col-12"><label class="form-label" for="contact-subject">Konu</label><input class="form-control" id="contact-subject" name="subject" type="text" maxlength="180" required></div>
                                <div class="col-12"><label class="form-label" for="contact-message">Mesajınız</label><textarea class="form-control" id="contact-message" name="message" rows="5" maxlength="6000" required></textarea></div>
                                <div class="col-12 d-flex flex-wrap align-items-center gap-3"><button class="btn btn-dark-green" type="submit">Mesajı gönder <span aria-hidden="true">↗</span></button><span class="form-hint">Yanıtlarınız hesabınıza bağlı Mesajlarım bölümünde görünür.</span></div>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
</main>

<footer class="site-footer">
    <div class="container">
        <div class="footer-main">
            <a class="navbar-brand d-flex align-items-center gap-2" href="#anasayfa"><span class="brand-mark" aria-hidden="true">Y</span><span>yeşil<span class="brand-light">gelecek</span></span></a>
            <p>Toprağın iyiliği, yarının umudu.</p>
            <a class="footer-top" href="#anasayfa">Başa dön <span aria-hidden="true">↑</span></a>
        </div>
        <div class="footer-bottom"><span>© <?= date('Y') ?> Yeşil Gelecek. Doğayla birlikte.</span><span class="footer-links"><a href="<?= $isUser ? 'farm-dashboard.php' : 'login.php' ?>">Tarım Kontrol Paneli</a><a href="smart-farming.php">Akıllı Tarım</a><?php if (!$isUser): ?><a href="register.php">Kayıt Ol</a><a href="login.php">Giriş Yap</a><?php endif; ?><a href="admin/login.php">Yönetici girişi</a></span></div>
    </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/main.js"></script>
</body>
</html>
