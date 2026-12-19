<?php
declare(strict_types=1);

require __DIR__ . DIRECTORY_SEPARATOR . 'config.php';
require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'functions.php';

$userId = current_user_id();
$isUser = $userId !== null;
$today = new DateTimeImmutable('today');
$todayString = $today->format('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_user();
    verify_csrf();
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';

    if ($action === 'add_plant') {
        $careId = filter_var($_POST['plant_care_id'] ?? null, FILTER_VALIDATE_INT);
        $nickname = trim(is_string($_POST['nickname'] ?? null) ? $_POST['nickname'] : '');
        $plantedAt = trim(is_string($_POST['planted_at'] ?? null) ? $_POST['planted_at'] : '');
        $lastWateredAt = trim(is_string($_POST['last_watered_at'] ?? null) ? $_POST['last_watered_at'] : '');
        $nextWateringAt = trim(is_string($_POST['next_watering_at'] ?? null) ? $_POST['next_watering_at'] : '');

        if ($careId === false || $careId === null || $nickname !== '' && mb_strlen($nickname) > 100) {
            set_flash('error', 'Bitki seçin; bitki adı en fazla 100 karakter olabilir.');
            redirect('smart-farming.php#sulama');
        }
        if ($plantedAt !== '' && (!is_valid_iso_date($plantedAt) || $plantedAt > $todayString)) {
            set_flash('error', 'Dikim tarihi geçerli olmalı ve gelecek bir tarih olamaz.');
            redirect('smart-farming.php#sulama');
        }
        if ($lastWateredAt !== '' && (!is_valid_iso_date($lastWateredAt) || $lastWateredAt > $todayString)) {
            set_flash('error', 'Son sulama tarihi geçerli olmalı ve gelecek bir tarih olamaz.');
            redirect('smart-farming.php#sulama');
        }
        if (!is_valid_iso_date($nextWateringAt) || $lastWateredAt !== '' && $nextWateringAt < $lastWateredAt) {
            set_flash('error', 'Sonraki sulama tarihi geçerli olmalı ve son sulama tarihinden önce olamaz.');
            redirect('smart-farming.php#sulama');
        }

        $careQuery = $pdo->prepare('SELECT id FROM plant_care WHERE id = :id');
        $careQuery->execute(['id' => $careId]);
        if (!$careQuery->fetchColumn()) {
            set_flash('error', 'Seçilen bitki bakım kaydı bulunamadı.');
            redirect('smart-farming.php#sulama');
        }

        try {
            $pdo->beginTransaction();
            $insert = $pdo->prepare(
                'INSERT INTO user_plants (user_id, owner_token, plant_care_id, nickname, planted_at, last_watered_at, next_watering_at)
                 VALUES (:user_id, NULL, :plant_care_id, :nickname, :planted_at, :last_watered_at, :next_watering_at)'
            );
            $insert->execute([
                'user_id' => $userId,
                'plant_care_id' => $careId,
                'nickname' => $nickname === '' ? null : $nickname,
                'planted_at' => $plantedAt === '' ? null : $plantedAt,
                'last_watered_at' => $lastWateredAt === '' ? null : $lastWateredAt,
                'next_watering_at' => $nextWateringAt,
            ]);

            if ($lastWateredAt !== '') {
                $log = $pdo->prepare(
                    'INSERT INTO watering_logs (user_plant_id, watered_at, note)
                     VALUES (:user_plant_id, :watered_at, :note)'
                );
                $log->execute([
                    'user_plant_id' => (int) $pdo->lastInsertId(),
                    'watered_at' => $lastWateredAt,
                    'note' => 'Bitki eklenirken kaydedilen son sulama.',
                ]);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        set_flash('success', 'Bitkiniz sulama listenize eklendi.');
        redirect('smart-farming.php#sulama');
    }

    if ($action === 'record_watering') {
        $plantId = filter_var($_POST['plant_id'] ?? null, FILTER_VALIDATE_INT);
        $wateredAt = trim(is_string($_POST['watered_at'] ?? null) ? $_POST['watered_at'] : '');
        $nextWateringAt = trim(is_string($_POST['next_watering_at'] ?? null) ? $_POST['next_watering_at'] : '');
        $note = trim(is_string($_POST['note'] ?? null) ? $_POST['note'] : '');

        if ($plantId === false || $plantId === null || !is_valid_iso_date($wateredAt) || $wateredAt > $todayString) {
            set_flash('error', 'Bitkiyi ve geçerli bir sulama tarihini seçin.');
            redirect('smart-farming.php#sulama');
        }
        if (!is_valid_iso_date($nextWateringAt) || $nextWateringAt < $wateredAt || mb_strlen($note) > 255) {
            set_flash('error', 'Sonraki sulama tarihi, sulama gününden önce olamaz; not en fazla 255 karakter olabilir.');
            redirect('smart-farming.php#sulama');
        }

        try {
            $pdo->beginTransaction();
            $ownedPlant = $pdo->prepare(
                'SELECT id FROM user_plants WHERE id = :id AND user_id = :user_id FOR UPDATE'
            );
            $ownedPlant->execute(['id' => $plantId, 'user_id' => $userId]);
            if (!$ownedPlant->fetchColumn()) {
                $pdo->rollBack();
                set_flash('error', 'Bitki kaydı bulunamadı veya bu oturuma ait değil.');
                redirect('smart-farming.php#sulama');
            }

            $update = $pdo->prepare(
                'UPDATE user_plants SET last_watered_at = :watered_at, next_watering_at = :next_watering_at
                 WHERE id = :id AND user_id = :user_id'
            );
            $update->execute([
                'watered_at' => $wateredAt,
                'next_watering_at' => $nextWateringAt,
                'id' => $plantId,
                'user_id' => $userId,
            ]);
            $log = $pdo->prepare(
                'INSERT INTO watering_logs (user_plant_id, watered_at, note)
                 VALUES (:user_plant_id, :watered_at, :note)'
            );
            $log->execute([
                'user_plant_id' => $plantId,
                'watered_at' => $wateredAt,
                'note' => $note === '' ? null : $note,
            ]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        set_flash('success', 'Sulama kaydı ve yeni hatırlatma tarihi kaydedildi.');
        redirect('smart-farming.php#sulama');
    }

    if ($action === 'delete_plant') {
        $plantId = filter_var($_POST['plant_id'] ?? null, FILTER_VALIDATE_INT);
        if ($plantId === false || $plantId === null) {
            set_flash('error', 'Silinecek bitki kaydı geçerli değil.');
            redirect('smart-farming.php#sulama');
        }

        $delete = $pdo->prepare('DELETE FROM user_plants WHERE id = :id AND user_id = :user_id');
        $delete->execute(['id' => $plantId, 'user_id' => $userId]);
        set_flash(
            $delete->rowCount() > 0 ? 'success' : 'error',
            $delete->rowCount() > 0 ? 'Bitki ve sulama geçmişi silindi.' : 'Bitki kaydı bulunamadı veya bu oturuma ait değil.'
        );
        redirect('smart-farming.php#sulama');
    }

    http_response_code(400);
    exit('Geçersiz işlem.');
}

$carePlants = $pdo->query(
    'SELECT id, slug, name, description, watering_interval_days, watering_info, sunlight_info, soil_info, fertilizer_info
     FROM plant_care ORDER BY name'
)->fetchAll();
$plantsQuery = $pdo->prepare(
    'SELECT up.id, up.nickname, up.planted_at, up.last_watered_at, up.next_watering_at,
            pc.name, pc.slug, pc.watering_interval_days
     FROM user_plants up
     INNER JOIN plant_care pc ON pc.id = up.plant_care_id
     WHERE up.user_id = :user_id
     ORDER BY up.next_watering_at, up.created_at DESC'
);
$userPlants = [];
$wateringHistory = [];
if ($userId !== null) {
    $plantsQuery->execute(['user_id' => $userId]);
    $userPlants = $plantsQuery->fetchAll();
}
$wateringAlerts = [];
foreach ($userPlants as $userPlant) {
    $days = (int) $today->diff(new DateTimeImmutable($userPlant['next_watering_at']))->format('%r%a');
    if ($days <= 2) {
        $wateringAlerts[] = [
            'name' => $userPlant['nickname'] !== null && $userPlant['nickname'] !== '' ? $userPlant['nickname'] : $userPlant['name'],
            'days' => $days,
        ];
    }
}
$historyQuery = $pdo->prepare(
    'SELECT wl.watered_at, wl.note, pc.name, up.nickname
     FROM watering_logs wl
     INNER JOIN user_plants up ON up.id = wl.user_plant_id
     INNER JOIN plant_care pc ON pc.id = up.plant_care_id
     WHERE up.user_id = :user_id
     ORDER BY wl.watered_at DESC, wl.id DESC LIMIT 50'
);
if ($userId !== null) {
    $historyQuery->execute(['user_id' => $userId]);
    $wateringHistory = $historyQuery->fetchAll();
}
$flash = get_flash();

$todayMonth = (int) $today->format('n');
$firstInterval = $carePlants === [] ? 3 : (int) $carePlants[0]['watering_interval_days'];
$defaultNextWatering = $today->modify('+' . $firstInterval . ' days')->format('Y-m-d');
$seasonalAdvice = [
    1 => 'Kışlık sebzeleri ve örtü altındaki bitkileri don riskine karşı izleyin. Bahçe aletlerini temizleyip yeni sezon için toprak analizi planlayın.',
    2 => 'Ilıman bölgelerde fide hazırlığına başlayın. Meyve ağaçlarında budama ve drenaj kontrollerini bölgenizin don takvimine göre yapın.',
    3 => 'Toprak tavına geldiğinde ilkbahar ekimlerini planlayın. Domates, biber ve salatalık fidelerini hava ısınmadan dışarı çıkarmayın.',
    4 => 'Don riski azalan bölgelerde sıcak mevsim fidelerini alıştırarak dikin. Genç bitkilerde can suyunu ve yabancı ot kontrolünü ihmal etmeyin.',
    5 => 'Sebze bahçelerinde malçla nem kaybını azaltın. Sulamayı sabah saatlerine alın ve damla sulama hatlarını kaçaklara karşı kontrol edin.',
    6 => 'Sıcaklık yükselirken bitkileri öğle sıcağında sulamayın. Meyve tutumu döneminde toprak nemini ve zararlı belirtilerini düzenli izleyin.',
    7 => 'Kuraklık ve sıcak stresine karşı kök bölgesini malçlayın. Hasat edilen alanlarda ürün nöbetini ve bitki artıklarının temizliğini planlayın.',
    8 => 'Sonbahar ekimleri için tohum ve fide hazırlığı yapın. Sulama miktarını gerçek yağışa ve toprağın nemine göre ayarlayın.',
    9 => 'Ilıman bölgelerde sonbahar sebzelerini ekin. Hasat sonrası toprağa olgun kompost ekleyip ürün nöbetini sürdürün.',
    10 => 'Kışlık sebze ekimlerini ve genç fidanların bakımını tamamlayın. Yağışlı günlerde su birikmesini önleyecek drenajı kontrol edin.',
    11 => 'Toprak çıplak kalacak alanları bitki örtüsü veya malçla koruyun. Sulamayı yağışa göre azaltın; ağaç diplerinde gövdeyi kapatmayın.',
    12 => 'Bahçe ve tarla kayıtlarını gözden geçirip gelecek sezonu planlayın. Don hassasiyeti olan bitkileri koruyun ve ağır toprakta çalışmaktan kaçının.',
];
$plantingCalendar = [
    1 => 'Ilıman kıyılarda bezelye, bakla ve bazı yapraklı sebzeler; soğuk bölgelerde fide planlama.',
    2 => 'Bölgeye göre bezelye, bakla, soğan ve erkenci patates; sıcak bölgelerde kapalı alanda fide.',
    3 => 'Uygun toprak tavında bezelye, havuç, ıspanak ve soğan; domates-biber fidelerini korunaklı ortamda büyütme.',
    4 => 'Ilıman bölgelerde patates, mısır ve fasulye; don riski azalan yerde domates ve biber fidesi.',
    5 => 'Domates, biber, salatalık, fasulye ve mısır; ekim tarihini yerel don takvimine göre belirleme.',
    6 => 'Sıcak bölgelerde fasulye, salatalık ve kısa dönemli sebzeler; düzenli nem takibi.',
    7 => 'Bölgesel koşullara göre sonbahar için fasulye, kabak ve fide hazırlığı; gölgeleme ve sulama takibi.',
    8 => 'Ilıman bölgelerde ıspanak, pazı, turp ve marul; sonbahar fideleri için hazırlık.',
    9 => 'Marul, ıspanak, turp, pazı ve uygun bölgelerde bakla; kışlık sebze fideleri.',
    10 => 'Ilıman bölgelerde bakla, bezelye ve sarımsak; serin alanlarda kışlık yapraklı sebzeler.',
    11 => 'Bölgeye uygun bakla, bezelye ve sarımsak; soğukta ekimi erteleme ve toprağı koruma.',
    12 => 'Açık alanda ekim çoğu bölgede sınırlıdır; tohum seçimi, toprak analizi ve fide planı.',
];
$weatherCities = ['İstanbul', 'Ankara', 'İzmir', 'Bursa', 'Antalya', 'Konya', 'Adana', 'Samsun', 'Diyarbakır'];
?>
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Bitki bakım takvimi, sulama takibi, canlı hava durumu ve mevsimsel tarım önerileri.">
    <meta name="theme-color" content="#183c2b">
    <title>Akıllı Tarım | Yeşil Gelecek</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <link href="assets/css/smart-farming.css" rel="stylesheet">
</head>
<body class="smart-body">
<nav class="navbar navbar-expand-lg navbar-dark site-nav">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2" href="index.php"><span class="brand-mark" aria-hidden="true">Y</span><span>yeşil<span class="brand-light">gelecek</span></span></a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#smartNavigation" aria-controls="smartNavigation" aria-expanded="false" aria-label="Menüyü aç"><span class="navbar-toggler-icon"></span></button>
        <div class="collapse navbar-collapse" id="smartNavigation">
            <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-3">
                <li class="nav-item"><a class="nav-link" href="#bakim">Bitki Bakımı</a></li>
                <li class="nav-item"><a class="nav-link" href="#sulama">Sulama Takibi</a></li>
                <li class="nav-item"><a class="nav-link" href="#hava">Hava Durumu</a></li>
                <li class="nav-item"><a class="nav-link" href="#oneriler">Tarımsal Öneriler</a></li>
                <?php if ($isUser): ?>
                    <li class="nav-item"><a class="nav-link" href="farm-dashboard.php">Tarım Kontrol Paneli</a></li>
                    <li class="nav-item"><a class="nav-link" href="#sulama"><?= e($_SESSION['user_name']) ?></a></li>
                    <li class="nav-item">
                        <form class="account-nav-form" method="post" action="logout.php">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <button class="btn btn-nav" type="submit">Çıkış</button>
                        </form>
                    </li>
                <?php else: ?>
                    <li class="nav-item"><a class="nav-link" href="login.php">Giriş Yap</a></li>
                    <li class="nav-item"><a class="btn btn-nav" href="register.php">Kayıt Ol</a></li>
                    <li class="nav-item"><a class="nav-link" href="farm-dashboard.php">Tarım Kontrol Paneli</a></li>
                <?php endif; ?>
                <li class="nav-item"><a class="nav-link" href="index.php#anasayfa">Ana sayfa ↗</a></li>
            </ul>
        </div>
    </div>
</nav>
<main>
    <header class="smart-hero">
        <div class="container">
            <span class="eyebrow eyebrow-light"><span class="eyebrow-dot"></span> YEŞİL GELECEK · AKILLI TARIM</span>
            <h1>Doğru bakım,<br><em>bereketli yarınlar.</em></h1>
            <p>Bitkilerinizin bakım bilgilerini keşfedin, sulama günlerini takip edin ve planınızı gerçek hava durumuna göre yapın.</p>
            <div class="smart-hero-links">
                <a href="#bakim">Bitki bakımını keşfet <span aria-hidden="true">↓</span></a>
                <a href="#sulama">Sulama planı oluştur <span aria-hidden="true">↗</span></a>
            </div>
            <div class="smart-hero-note"><span aria-hidden="true">✳</span> Öneriler genel bilgilendirme amaçlıdır. Yerel iklim, toprak ve ürün çeşidine göre uyarlayın.</div>
        </div>
    </header>

    <?php if ($flash !== null): ?>
        <div class="container pt-4">
            <div class="alert alert-<?= e($flash['type'] === 'success' ? 'success' : 'danger') ?> alert-dismissible fade show" role="alert">
                <?= e($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
            </div>
        </div>
    <?php endif; ?>

    <section class="smart-section care-section" id="bakim">
        <div class="container">
            <div class="smart-heading">
                <div><span class="eyebrow">BİTKİNİ TANI</span><h2 class="section-title">Bakım rehberi<br><em>yanında.</em></h2></div>
                <p class="section-copy">Bir bitki seçin; sulama, güneş, toprak ve gübre bilgilerini türüne göre görüntüleyin. Sulama aralıkları başlangıç önerisidir; toprağı ve hava koşullarını da izleyin.</p>
            </div>
            <div class="care-filter"><label class="form-label" for="care-plant-select">Bakım bilgisini görmek istediğiniz bitki</label><select class="form-select" id="care-plant-select"><option value="all">Tüm bitkiler</option><?php foreach ($carePlants as $plant): ?><option value="<?= e($plant['slug']) ?>"><?= e($plant['name']) ?></option><?php endforeach; ?></select></div>
            <div class="care-grid">
                <?php foreach ($carePlants as $plant): ?>
                    <article class="care-card" data-care-slug="<?= e($plant['slug']) ?>">
                        <div class="care-card-top"><span class="care-symbol" aria-hidden="true"><?= $plant['slug'] === 'zeytin' ? '◉' : ($plant['slug'] === 'bugday' || $plant['slug'] === 'misir' ? '✳' : '❋') ?></span><span class="care-water-badge">Yaklaşık <?= (int) $plant['watering_interval_days'] ?> günde bir</span></div>
                        <h3><?= e($plant['name']) ?></h3>
                        <p class="care-description"><?= e($plant['description']) ?></p>
                        <dl class="care-details">
                            <div><dt><span aria-hidden="true">◌</span> Sulama</dt><dd><?= e($plant['watering_info']) ?></dd></div>
                            <div><dt><span aria-hidden="true">☼</span> Güneş</dt><dd><?= e($plant['sunlight_info']) ?></dd></div>
                            <div><dt><span aria-hidden="true">⌁</span> Toprak</dt><dd><?= e($plant['soil_info']) ?></dd></div>
                            <div><dt><span aria-hidden="true">✳</span> Gübre</dt><dd><?= e($plant['fertilizer_info']) ?></dd></div>
                        </dl>
                        <?php if ($isUser): ?>
                            <a class="care-action" href="#sulama" data-select-plant="<?= (int) $plant['id'] ?>">Takibime ekle <span aria-hidden="true">↗</span></a>
                        <?php else: ?>
                            <a class="care-action" href="login.php">Giriş yapıp ekle <span aria-hidden="true">↗</span></a>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="smart-section watering-section" id="sulama">
        <div class="container">
            <div class="smart-heading">
                <div><span class="eyebrow">SULAMA TAKVİMİN</span><h2 class="section-title">Her bitkiye<br><em>zamanında su.</em></h2></div>
                <p class="section-copy"><?php if ($isUser): ?>Bitkileriniz ve sulama geçmişiniz hesabınıza bağlı olarak MySQL veritabanında saklanır.<?php else: ?>Kişisel sulama takibi için ücretsiz hesap oluşturun veya hesabınıza giriş yapın. Bitki bakım rehberi ve hava durumu herkese açıktır.<?php endif; ?></p>
            </div>
            <div class="watering-layout">
                <?php if ($isUser): ?>
                <section class="smart-panel add-plant-panel">
                    <div class="panel-kicker"><span class="panel-icon" aria-hidden="true">＋</span><div><h3>Bitki ekle</h3><p>Takip etmek istediğiniz bitkiyi kaydedin.</p></div></div>
                    <form method="post" action="smart-farming.php#sulama" class="smart-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="add_plant">
                        <label class="form-label" for="plant-care-select">Bitki türü</label>
                        <select class="form-select" id="plant-care-select" name="plant_care_id" required>
                            <?php foreach ($carePlants as $plant): ?>
                                <option value="<?= (int) $plant['id'] ?>" data-interval="<?= (int) $plant['watering_interval_days'] ?>"><?= e($plant['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label class="form-label" for="plant-nickname">Bitki/grup adı <span class="optional-label">İsteğe bağlı</span></label>
                        <input class="form-control" id="plant-nickname" name="nickname" type="text" maxlength="100" placeholder="Örn. Balkon domatesleri">
                        <div class="row g-3">
                            <div class="col-sm-6"><label class="form-label" for="planted-at">Dikim tarihi <span class="optional-label">İsteğe bağlı</span></label><input class="form-control" id="planted-at" name="planted_at" type="date" max="<?= e($todayString) ?>"></div>
                            <div class="col-sm-6"><label class="form-label" for="last-watered-at">Son sulama <span class="optional-label">İsteğe bağlı</span></label><input class="form-control" id="last-watered-at" name="last_watered_at" type="date" max="<?= e($todayString) ?>"></div>
                        </div>
                        <label class="form-label" for="next-watering-at">Sonraki sulama</label>
                        <input class="form-control" id="next-watering-at" name="next_watering_at" type="date" value="<?= e($defaultNextWatering) ?>" required>
                        <p class="smart-form-hint">Önerilen aralık geneldir. Yağmur, sıcaklık ve toprağın nemini kontrol ederek tarihi düzenleyin.</p>
                        <button class="btn btn-dark-green w-100" type="submit">Takibe ekle <span aria-hidden="true">↗</span></button>
                    </form>
                </section>
                <div class="watering-list">
                    <div class="list-heading"><div><span class="eyebrow">KİŞİSEL LİSTEN</span><h3>Bitkilerim <span class="plant-count"><?= count($userPlants) ?></span></h3></div><span class="list-heading-mark" aria-hidden="true">⌁</span></div>
                    <?php if ($wateringAlerts !== []): ?>
                        <div class="watering-reminder" role="status" aria-live="polite">
                            <span class="reminder-icon" aria-hidden="true">◷</span>
                            <div><strong>Sulama zamanı yaklaşıyor</strong><p><?php foreach ($wateringAlerts as $alertIndex => $alert): ?><?= e($alert['name']) ?>: <?php if ($alert['days'] < 0): ?><?= abs($alert['days']) ?> gün gecikti<?php elseif ($alert['days'] === 0): ?>bugün sulanmalı<?php else: ?><?= $alert['days'] ?> gün içinde sulanmalı<?php endif; ?><?= $alertIndex < count($wateringAlerts) - 1 ? ' · ' : '' ?><?php endforeach; ?></p></div>
                        </div>
                    <?php endif; ?>
                    <?php if ($userPlants === []): ?>
                        <div class="empty-watering"><span aria-hidden="true">✳</span><strong>Henüz bitki eklemedin.</strong><p>Soldaki formdan ilk bitkini ekleyerek sulama takibini başlat.</p></div>
                    <?php endif; ?>
                    <?php foreach ($userPlants as $plant): ?>
                        <?php
                        $nextDate = new DateTimeImmutable($plant['next_watering_at']);
                        $daysUntilWatering = (int) $today->diff($nextDate)->format('%r%a');
                        $wateringStatus = $daysUntilWatering < 0
                            ? abs($daysUntilWatering) . ' gün gecikti'
                            : ($daysUntilWatering === 0 ? 'Bugün sulama zamanı' : ($daysUntilWatering <= 2 ? 'Yaklaşıyor · ' . $daysUntilWatering . ' gün' : date('d.m.Y', strtotime($plant['next_watering_at']))));
                        $suggestedNext = $today->modify('+' . (int) $plant['watering_interval_days'] . ' days')->format('Y-m-d');
                        ?>
                        <article class="user-plant-card">
                            <div class="user-plant-heading">
                                <div><span class="plant-type-label"><?= e($plant['name']) ?></span><h4><?= e($plant['nickname'] !== null && $plant['nickname'] !== '' ? $plant['nickname'] : $plant['name']) ?></h4></div>
                                <span class="watering-status <?= $daysUntilWatering <= 2 ? 'watering-status-soon' : '' ?>"><?= e($wateringStatus) ?></span>
                            </div>
                            <div class="plant-dates">
                                <span>Son sulama <strong><?= $plant['last_watered_at'] !== null ? e(date('d.m.Y', strtotime($plant['last_watered_at']))) : 'Henüz kaydedilmedi' ?></strong></span>
                                <span>Sonraki sulama <strong><?= e(date('d.m.Y', strtotime($plant['next_watering_at']))) ?></strong></span>
                            </div>
                            <form method="post" action="smart-farming.php#sulama" class="record-watering-form">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="record_watering">
                                <input type="hidden" name="plant_id" value="<?= (int) $plant['id'] ?>">
                                <div><label class="form-label" for="watered-<?= (int) $plant['id'] ?>">Sulama tarihi</label><input class="form-control" id="watered-<?= (int) $plant['id'] ?>" name="watered_at" type="date" value="<?= e($todayString) ?>" max="<?= e($todayString) ?>" required></div>
                                <div><label class="form-label" for="next-<?= (int) $plant['id'] ?>">Yeni hatırlatma</label><input class="form-control" id="next-<?= (int) $plant['id'] ?>" name="next_watering_at" type="date" value="<?= e($suggestedNext) ?>" required></div>
                                <div class="record-note"><label class="form-label" for="note-<?= (int) $plant['id'] ?>">Not <span class="optional-label">İsteğe bağlı</span></label><input class="form-control" id="note-<?= (int) $plant['id'] ?>" name="note" type="text" maxlength="255" placeholder="Örn. Damla sulama"></div>
                                <button class="btn btn-sm btn-water" type="submit">Sulama kaydet <span aria-hidden="true">✓</span></button>
                            </form>
                            <form method="post" action="smart-farming.php#sulama" class="delete-plant-form" onsubmit="return confirm('Bu bitkiyi ve sulama geçmişini silmek istiyor musunuz?');">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="delete_plant">
                                <input type="hidden" name="plant_id" value="<?= (int) $plant['id'] ?>">
                                <button type="submit" class="text-button">Bitkiyi sil</button>
                            </form>
                        </article>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <section class="smart-panel add-plant-panel account-required-panel">
                    <div class="panel-kicker"><span class="panel-icon" aria-hidden="true">⌁</span><div><h3>Kişisel sulama takibi</h3><p>Bitkilerinizi hesabınızla güvenle saklayın.</p></div></div>
                    <p class="section-copy">Sulama takvimi oluşturmak, kayıtlarınızı görmek ve hatırlatma almak için kullanıcı hesabınızla giriş yapın.</p>
                    <div class="d-flex flex-wrap gap-2">
                        <a class="btn btn-dark-green" href="login.php">Giriş yap</a>
                        <a class="btn btn-outline-success" href="register.php">Kayıt ol</a>
                    </div>
                </section>
                <div class="watering-list">
                    <div class="list-heading"><div><span class="eyebrow">HESABINIZA ÖZEL</span><h3>Sulama listeniz</h3></div><span class="list-heading-mark" aria-hidden="true">⌁</span></div>
                    <div class="empty-watering"><span aria-hidden="true">✳</span><strong>Kişisel kayıtlarınız korunur.</strong><p>Giriş yaptıktan sonra yalnızca size ait bitkileri ve sulama geçmişini görüntüleyebilirsiniz.</p></div>
                </div>
                <?php endif; ?>
            </div>

            <?php if ($isUser): ?>
            <section class="history-section">
                <div class="list-heading"><div><span class="eyebrow">KAYIT DEFTERİ</span><h3>Sulama geçmişi</h3></div><span class="history-caption">Son 50 kayıt</span></div>
                <?php if ($wateringHistory === []): ?>
                    <div class="history-empty">Henüz sulama kaydı yok. Bir bitkinin kartından sulama kaydı ekleyebilirsin.</div>
                <?php else: ?>
                    <div class="table-responsive"><table class="table watering-history-table">
                        <thead><tr><th>Bitki</th><th>Sulama tarihi</th><th>Not</th></tr></thead>
                        <tbody><?php foreach ($wateringHistory as $history): ?>
                            <tr><td class="history-plant"><?= e($history['nickname'] !== null && $history['nickname'] !== '' ? $history['nickname'] . ' · ' . $history['name'] : $history['name']) ?></td><td><?= e(date('d.m.Y', strtotime($history['watered_at']))) ?></td><td><?= e($history['note'] ?? '—') ?></td></tr>
                        <?php endforeach; ?></tbody>
                    </table></div>
                <?php endif; ?>
            </section>
            <?php else: ?>
            <section class="history-section">
                <div class="list-heading"><div><span class="eyebrow">KAYIT DEFTERİ</span><h3>Sulama geçmişi</h3></div></div>
                <div class="history-empty">Sulama geçmişinizi görmek için <a href="login.php">giriş yapın</a>.</div>
            </section>
            <?php endif; ?>
        </div>
    </section>

    <section class="smart-section weather-section" id="hava">
        <div class="container">
            <div class="smart-heading">
                <div><span class="eyebrow eyebrow-light">SAHADAN GÜNCEL BİLGİ</span><h2 class="section-title text-white">Havayı izle,<br><em>planını yap.</em></h2></div>
                <div class="weather-select-wrap">
                    <form id="weather-form">
                        <label class="form-label" for="weather-city">Şehir seçin</label>
                        <div class="weather-city-controls">
                            <select class="form-select" id="weather-city" name="city"><?php foreach ($weatherCities as $city): ?><option value="<?= e($city) ?>" <?= $city === 'İstanbul' ? 'selected' : '' ?>><?= e($city) ?></option><?php endforeach; ?></select>
                            <button class="btn btn-lime" type="submit">Güncelle</button>
                        </div>
                    </form>
                    <span class="weather-provider">Canlı veri: <a href="https://open-meteo.com/" target="_blank" rel="noopener noreferrer">Open-Meteo ↗</a></span>
                </div>
            </div>
            <div id="weather-results" class="weather-results" aria-live="polite" aria-busy="true">
                <div class="weather-loading"><span class="weather-spinner" aria-hidden="true"></span>Open-Meteo’dan güncel hava durumu alınıyor…</div>
            </div>
            <noscript><p class="weather-noscript">Hava durumu tahmini için tarayıcınızda JavaScript etkin olmalıdır.</p></noscript>
            <p class="weather-disclaimer">Hava tahmini bilgilendirme amaçlıdır; yerel ölçüm ve tarla koşullarını da dikkate alın.</p>
        </div>
    </section>

    <section class="smart-section advice-section" id="oneriler">
        <div class="container">
            <div class="smart-heading">
                <div><span class="eyebrow">MEVSİMİNDE ÜRET</span><h2 class="section-title">Takvimini<br><em>doğayla kur.</em></h2></div>
                <div class="season-current"><span class="season-current-icon" aria-hidden="true">✳</span><div><span>BU AY İÇİN</span><p><?= e($seasonalAdvice[$todayMonth]) ?></p></div></div>
            </div>
            <div class="calendar-grid">
                <?php
                $monthNames = [1 => 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
                foreach ($plantingCalendar as $month => $suggestion):
                ?>
                    <article class="calendar-card <?= $month === $todayMonth ? 'calendar-card-current' : '' ?>">
                        <span class="calendar-month"><?= e($monthNames[$month]) ?><?= $month === $todayMonth ? ' · BU AY' : '' ?></span>
                        <p><?= e($suggestion) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
            <p class="regional-note">Ekim ve dikim zamanları rakım, enlem, yerel don tarihleri ve çeşide göre değişir; bu takvim genel bir başlangıç rehberidir.</p>

            <div class="advice-grid">
                <article class="advice-card"><span class="advice-icon" aria-hidden="true">⌁</span><span class="eyebrow">TOPRAK BAKIMI</span><h3>Önce toprağı tanı.</h3><p>Toprak analiziyle pH ve besin durumunu öğrenin. Organik maddeyi olgun kompostla destekleyin; suyun birikmesini ve toprağın sıkışmasını önleyin.</p></article>
                <article class="advice-card"><span class="advice-icon" aria-hidden="true">✳</span><span class="eyebrow">DENGELİ BESLEME</span><h3>İhtiyaca göre gübrele.</h3><p>Gübre türü ve miktarını analiz sonucuna, bitkinin dönemine ve ürün etiketine göre seçin. Aşırı gübre kullanımından ve yağmur öncesi uygulamadan kaçının.</p></article>
                <article class="advice-card"><span class="advice-icon" aria-hidden="true">◉</span><span class="eyebrow">ZARARLI & HASTALIK</span><h3>Erken fark et, önlem al.</h3><p>Yaprakları düzenli gözleyin, ürün nöbeti ve temiz ekipman kullanın, bitkiler arasında hava dolaşımı bırakın. Teşhis için yerel ziraat uzmanından destek alın.</p></article>
            </div>
            <div class="pest-guide">
                <div><span class="eyebrow">GÖZLEM REHBERİ</span><h3>Yaygın belirtilere dikkat</h3><p>Belirtiler farklı nedenlerden kaynaklanabilir; tek başına görünüş kesin teşhis değildir.</p></div>
                <ul>
                    <li><strong>Domates ve biber:</strong> Yaprak lekeleri, alt yapraklarda sararma ve meyvede çürüme için yaprakları kuru tutun, havalanmayı artırın ve bitki artıklarını uzaklaştırın.</li>
                    <li><strong>Salatalık:</strong> Yapraklarda beyaz tabaka veya açısal lekelerde bitkileri düzenli gözleyin; sulamayı yapraktan değil kökten yapın.</li>
                    <li><strong>Buğday ve mısır:</strong> Pas lekesi, yaprak solgunluğu veya gelişme geriliğinde tarlayı bölgesel yayılım açısından izleyin ve numuneyle uzmana danışın.</li>
                    <li><strong>Zeytin:</strong> Dal ve yapraklarda olağandışı leke veya meyve hasarını takip edin; budama araçlarını temizleyin ve bölgesel uyarıları kontrol edin.</li>
                </ul>
            </div>
        </div>
    </section>
</main>
<footer class="smart-footer"><div class="container"><a class="smart-footer-brand" href="index.php">← Yeşil Gelecek ana sayfa</a><span>Doğayla uyumlu üretim için bilgi ve gözlem birlikte.</span></div></footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/smart-farming.js"></script>
</body>
</html>
