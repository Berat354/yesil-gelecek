<?php
declare(strict_types=1);

require __DIR__ . DIRECTORY_SEPARATOR . 'config.php';
require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'functions.php';

require_user();
$userId = current_user_id();
$today = new DateTimeImmutable('today');
$todayString = $today->format('Y-m-d');

function dashboard_redirect(?int $farmId = null): void
{
    redirect('farm-dashboard.php' . ($farmId !== null ? '?farm=' . $farmId : ''));
}

function dashboard_valid_number(string $value, float $minimum, float $maximum): bool
{
    return $value !== ''
        && is_numeric($value)
        && is_finite((float) $value)
        && (float) $value >= $minimum
        && (float) $value <= $maximum;
}

function dashboard_farm_input(array $input): ?array
{
    $name = trim(is_string($input['name'] ?? null) ? $input['name'] : '');
    $location = trim(is_string($input['location'] ?? null) ? $input['location'] : '');
    $area = trim(is_string($input['area_hectares'] ?? null) ? $input['area_hectares'] : '');
    $crop = trim(is_string($input['crop_type'] ?? null) ? $input['crop_type'] : '');

    if (
        $name === '' || mb_strlen($name) > 120
        || $location === '' || mb_strlen($location) > 160
        || !dashboard_valid_number($area, 0.01, 1000000)
        || $crop === '' || mb_strlen($crop) > 100
    ) {
        return null;
    }

    return [
        'name' => $name,
        'location' => $location,
        'area_hectares' => $area,
        'crop_type' => $crop,
    ];
}

function dashboard_valid_polygon(string $json): bool
{
    if (strlen($json) > 200000) {
        return false;
    }

    try {
        $geometry = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        return false;
    }

    if (
        !is_array($geometry)
        || ($geometry['type'] ?? null) !== 'Polygon'
        || !isset($geometry['coordinates'][0])
        || !is_array($geometry['coordinates'][0])
        || count($geometry['coordinates']) !== 1
        || count($geometry['coordinates'][0]) < 4
        || count($geometry['coordinates'][0]) > 2000
    ) {
        return false;
    }

    $ring = $geometry['coordinates'][0];
    foreach ($ring as $point) {
        if (
            !is_array($point)
            || !isset($point[0], $point[1])
            || !is_numeric($point[0])
            || !is_numeric($point[1])
            || (float) $point[0] < -180
            || (float) $point[0] > 180
            || (float) $point[1] < -90
            || (float) $point[1] > 90
        ) {
            return false;
        }
    }

    return abs((float) $ring[0][0] - (float) $ring[count($ring) - 1][0]) < 0.0000001
        && abs((float) $ring[0][1] - (float) $ring[count($ring) - 1][1]) < 0.0000001;
}

function dashboard_valid_datetime_local(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
    $errors = DateTimeImmutable::getLastErrors();

    return $date !== false
        && $date->format('Y-m-d\TH:i') === $value
        && $date <= new DateTimeImmutable('now')
        && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $postedFarmId = filter_var($_POST['farm_id'] ?? null, FILTER_VALIDATE_INT);
    $farmId = $postedFarmId !== false && $postedFarmId !== null && $postedFarmId > 0 ? $postedFarmId : null;

    if ($action === 'add_farm') {
        $farmInput = dashboard_farm_input($_POST);
        if ($farmInput === null) {
            set_flash('error', 'Tarla adı, konum, geçerli büyüklük ve bitki türü girin.');
            dashboard_redirect($farmId);
        }

        $insert = $pdo->prepare(
            'INSERT INTO farms (user_id, name, location, area_hectares, crop_type)
             VALUES (:user_id, :name, :location, :area_hectares, :crop_type)'
        );
        $insert->execute(array_merge(['user_id' => $userId], $farmInput));
        $newFarmId = (int) $pdo->lastInsertId();
        set_flash('success', 'Tarla eklendi. Harita üzerinde konumunu seçip bloklarını çizebilirsiniz.');
        dashboard_redirect($newFarmId);
    }

    if ($farmId === null) {
        set_flash('error', 'İşlem için geçerli bir tarla seçin.');
        dashboard_redirect();
    }

    $ownedFarm = $pdo->prepare('SELECT id FROM farms WHERE id = :id AND user_id = :user_id');
    $ownedFarm->execute(['id' => $farmId, 'user_id' => $userId]);
    if (!$ownedFarm->fetchColumn()) {
        set_flash('error', 'Tarla bulunamadı veya hesabınıza ait değil.');
        dashboard_redirect();
    }

    if ($action === 'edit_farm') {
        $farmInput = dashboard_farm_input($_POST);
        if ($farmInput === null) {
            set_flash('error', 'Tarla adı, konum, geçerli büyüklük ve bitki türünü kontrol edin.');
            dashboard_redirect($farmId);
        }

        $update = $pdo->prepare(
            'UPDATE farms
             SET name = :name, location = :location, area_hectares = :area_hectares, crop_type = :crop_type
             WHERE id = :id AND user_id = :user_id'
        );
        $update->execute(array_merge($farmInput, ['id' => $farmId, 'user_id' => $userId]));
        set_flash('success', 'Tarla bilgileri güncellendi.');
        dashboard_redirect($farmId);
    }

    if ($action === 'save_map_settings') {
        $latitude = trim(is_string($_POST['center_lat'] ?? null) ? $_POST['center_lat'] : '');
        $longitude = trim(is_string($_POST['center_lng'] ?? null) ? $_POST['center_lng'] : '');
        $zoom = filter_var($_POST['zoom_level'] ?? null, FILTER_VALIDATE_INT);
        if (
            !dashboard_valid_number($latitude, -90, 90)
            || !dashboard_valid_number($longitude, -180, 180)
            || $zoom === false || $zoom < 4 || $zoom > 19
        ) {
            set_flash('error', 'Haritadan geçerli bir konum seçin ve yeniden deneyin.');
            dashboard_redirect($farmId);
        }

        $save = $pdo->prepare(
            'INSERT INTO farm_map_settings (farm_id, center_lat, center_lng, zoom_level)
             VALUES (:farm_id, :center_lat, :center_lng, :zoom_level)
             ON DUPLICATE KEY UPDATE center_lat = VALUES(center_lat),
                 center_lng = VALUES(center_lng), zoom_level = VALUES(zoom_level)'
        );
        $save->execute([
            'farm_id' => $farmId,
            'center_lat' => $latitude,
            'center_lng' => $longitude,
            'zoom_level' => $zoom,
        ]);
        set_flash('success', 'Tarla harita merkezi kaydedildi. Bu koordinat gerçek konum olarak kullanılacak.');
        dashboard_redirect($farmId);
    }

    if ($action === 'save_block') {
        $centerExists = $pdo->prepare('SELECT farm_id FROM farm_map_settings WHERE farm_id = :farm_id');
        $centerExists->execute(['farm_id' => $farmId]);
        if (!$centerExists->fetchColumn()) {
            set_flash('error', 'Blok sınırı çizmeden önce tarla harita merkezini kaydedin.');
            dashboard_redirect($farmId);
        }

        $name = trim(is_string($_POST['block_name'] ?? null) ? $_POST['block_name'] : '');
        $crop = trim(is_string($_POST['block_crop'] ?? null) ? $_POST['block_crop'] : '');
        $area = trim(is_string($_POST['block_area'] ?? null) ? $_POST['block_area'] : '');
        $color = trim(is_string($_POST['block_color'] ?? null) ? $_POST['block_color'] : '');
        $geometry = is_string($_POST['geometry_json'] ?? null) ? $_POST['geometry_json'] : '';

        if (
            $name === '' || mb_strlen($name) > 120
            || $crop === '' || mb_strlen($crop) > 100
            || $area !== '' && !dashboard_valid_number($area, 0.01, 1000000)
            || !preg_match('/\A#[0-9a-fA-F]{6}\z/', $color)
            || !dashboard_valid_polygon($geometry)
        ) {
            set_flash('error', 'Blok bilgilerini ve haritada çizilen kapalı alan sınırını kontrol edin.');
            dashboard_redirect($farmId);
        }

        $save = $pdo->prepare(
            'INSERT INTO farm_blocks (farm_id, name, crop_type, area_hectares, color, geometry_json)
             VALUES (:farm_id, :name, :crop_type, :area_hectares, :color, :geometry_json)'
        );
        $save->execute([
            'farm_id' => $farmId,
            'name' => $name,
            'crop_type' => $crop,
            'area_hectares' => $area === '' ? null : $area,
            'color' => $color,
            'geometry_json' => $geometry,
        ]);
        set_flash('success', 'Tarla bloğu ve harita sınırları kaydedildi.');
        dashboard_redirect($farmId);
    }

    if ($action === 'delete_block') {
        $blockId = filter_var($_POST['block_id'] ?? null, FILTER_VALIDATE_INT);
        if ($blockId === false || $blockId === null || $blockId < 1) {
            set_flash('error', 'Silinecek blok seçimi geçersiz.');
            dashboard_redirect($farmId);
        }
        $delete = $pdo->prepare(
            'DELETE fb FROM farm_blocks fb
             INNER JOIN farms f ON f.id = fb.farm_id
             WHERE fb.id = :block_id AND fb.farm_id = :farm_id AND f.user_id = :user_id'
        );
        $delete->execute(['block_id' => $blockId, 'farm_id' => $farmId, 'user_id' => $userId]);
        set_flash(
            $delete->rowCount() > 0 ? 'success' : 'error',
            $delete->rowCount() > 0 ? 'Tarla bloğu silindi.' : 'Blok bulunamadı veya bu hesaba ait değil.'
        );
        dashboard_redirect($farmId);
    }

    if ($action === 'save_analysis') {
        $measuredAt = trim(is_string($_POST['measured_at'] ?? null) ? $_POST['measured_at'] : '');
        $measurementRules = [
            'soil_moisture_percent' => [0, 100],
            'soil_temperature_c' => [-50, 80],
            'air_temperature_c' => [-50, 70],
            'air_humidity_percent' => [0, 100],
            'soil_ph' => [0, 14],
            'nitrogen_mg_kg' => [0, 100000],
            'phosphorus_mg_kg' => [0, 100000],
            'potassium_mg_kg' => [0, 100000],
        ];
        $measurements = [];
        $valid = dashboard_valid_datetime_local($measuredAt);
        foreach ($measurementRules as $field => [$minimum, $maximum]) {
            $value = trim(is_string($_POST[$field] ?? null) ? $_POST[$field] : '');
            if ($value !== '' && !dashboard_valid_number($value, $minimum, $maximum)) {
                $valid = false;
            }
            $measurements[$field] = $value === '' ? null : $value;
        }
        $note = trim(is_string($_POST['analysis_note'] ?? null) ? $_POST['analysis_note'] : '');
        if (!$valid || mb_strlen($note) > 500) {
            set_flash('error', 'Ölçüm tarihini ve analiz değerlerini kontrol edin. Bütün değerler isteğe bağlıdır.');
            dashboard_redirect($farmId);
        }

        $save = $pdo->prepare(
            'INSERT INTO farm_analyses
                (farm_id, measured_at, soil_moisture_percent, soil_temperature_c, air_temperature_c,
                 air_humidity_percent, soil_ph, nitrogen_mg_kg, phosphorus_mg_kg, potassium_mg_kg, data_source, note)
             VALUES
                (:farm_id, :measured_at, :soil_moisture_percent, :soil_temperature_c, :air_temperature_c,
                 :air_humidity_percent, :soil_ph, :nitrogen_mg_kg, :phosphorus_mg_kg, :potassium_mg_kg, :source, :note)'
        );
        $save->execute(array_merge(
            ['farm_id' => $farmId, 'measured_at' => str_replace('T', ' ', $measuredAt) . ':00', 'source' => 'manual', 'note' => $note === '' ? null : $note],
            $measurements
        ));
        set_flash('success', 'Toprak ve hava gözlemi manuel veri kaynağıyla kaydedildi.');
        dashboard_redirect($farmId);
    }

    if ($action === 'add_observation') {
        $observationDate = trim(is_string($_POST['observation_date'] ?? null) ? $_POST['observation_date'] : '');
        $soilMoisture = trim(is_string($_POST['observation_soil_moisture'] ?? null) ? $_POST['observation_soil_moisture'] : '');
        $soilStatus = is_string($_POST['observation_soil_status'] ?? null) ? $_POST['observation_soil_status'] : '';
        $plantHealth = is_string($_POST['observation_plant_health'] ?? null) ? $_POST['observation_plant_health'] : '';
        $note = trim(is_string($_POST['observation_note'] ?? null) ? $_POST['observation_note'] : '');
        $validSoilStatuses = ['iyi', 'kuru', 'islak', 'belirsiz'];
        $validPlantHealth = ['iyi', 'izlenmeli', 'sorunlu', 'belirsiz'];

        if (
            !is_valid_iso_date($observationDate)
            || $observationDate > $todayString
            || $soilMoisture !== '' && !dashboard_valid_number($soilMoisture, 0, 100)
            || !in_array($soilStatus, $validSoilStatuses, true)
            || !in_array($plantHealth, $validPlantHealth, true)
            || mb_strlen($note) > 500
        ) {
            set_flash('error', 'Tarla gözlemi tarihini, durumları ve isteğe bağlı nem değerini kontrol edin.');
            redirect('farm-dashboard.php?farm=' . $farmId . '#field-trends');
        }

        $insert = $pdo->prepare(
            'INSERT INTO farm_observations
                (farm_id, observation_date, soil_moisture_percent, soil_status, plant_health, note)
             VALUES (:farm_id, :observation_date, :soil_moisture_percent, :soil_status, :plant_health, :note)'
        );
        $insert->execute([
            'farm_id' => $farmId,
            'observation_date' => $observationDate,
            'soil_moisture_percent' => $soilMoisture === '' ? null : $soilMoisture,
            'soil_status' => $soilStatus,
            'plant_health' => $plantHealth,
            'note' => $note === '' ? null : $note,
        ]);
        set_flash('success', 'Gerçek tarla gözlemi kaydedildi.');
        redirect('farm-dashboard.php?farm=' . $farmId . '#field-trends');
    }

    if ($action === 'save_irrigation_settings') {
        $mode = is_string($_POST['mode'] ?? null) ? $_POST['mode'] : '';
        $scheduleTime = trim(is_string($_POST['schedule_time'] ?? null) ? $_POST['schedule_time'] : '');
        $duration = filter_var($_POST['duration_minutes'] ?? null, FILTER_VALIDATE_INT);
        $volume = trim(is_string($_POST['water_volume_liters'] ?? null) ? $_POST['water_volume_liters'] : '');
        $validModes = ['manual', 'scheduled', 'sensor'];
        if (
            !in_array($mode, $validModes, true)
            || $duration === false || $duration < 1 || $duration > 1440
            || $scheduleTime !== '' && !preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $scheduleTime)
            || $mode === 'scheduled' && $scheduleTime === ''
            || $volume !== '' && !dashboard_valid_number($volume, 0.01, 99999999.99)
        ) {
            set_flash('error', 'Sulama modu, başlangıç saati, süre veya hacim geçersiz.');
            dashboard_redirect($farmId);
        }

        $save = $pdo->prepare(
            'INSERT INTO farm_irrigation_settings
                (farm_id, mode, schedule_time, duration_minutes, water_volume_liters, enabled)
             VALUES (:farm_id, :mode, :schedule_time, :duration_minutes, :water_volume_liters, :enabled)
             ON DUPLICATE KEY UPDATE mode = VALUES(mode), schedule_time = VALUES(schedule_time),
                 duration_minutes = VALUES(duration_minutes), water_volume_liters = VALUES(water_volume_liters),
                 enabled = VALUES(enabled)'
        );
        $save->execute([
            'farm_id' => $farmId,
            'mode' => $mode,
            'schedule_time' => $scheduleTime === '' ? null : $scheduleTime . ':00',
            'duration_minutes' => $duration,
            'water_volume_liters' => $volume === '' ? null : $volume,
            'enabled' => $mode === 'scheduled' ? 1 : 0,
        ]);
        set_flash('success', 'Sulama kontrol ayarları kaydedildi. Donanım olmadan fiziksel sulama yapılmaz.');
        dashboard_redirect($farmId);
    }

    if ($action === 'plan_irrigation' || $action === 'safe_start_irrigation') {
        $settingQuery = $pdo->prepare(
            'SELECT mode, schedule_time, duration_minutes, water_volume_liters, enabled
             FROM farm_irrigation_settings WHERE farm_id = :farm_id'
        );
        $settingQuery->execute(['farm_id' => $farmId]);
        $setting = $settingQuery->fetch();
        if (!$setting) {
            set_flash('error', 'Önce sulama kontrol ayarlarını kaydedin.');
            dashboard_redirect($farmId);
        }

        if ($action === 'plan_irrigation') {
            if ($setting['mode'] !== 'scheduled' || (int) $setting['enabled'] !== 1 || $setting['schedule_time'] === null) {
                set_flash('error', 'Takvim planı için zamanlanmış modu seçip ayarları kaydedin.');
                dashboard_redirect($farmId);
            }
            $startsAt = new DateTimeImmutable($todayString . ' ' . $setting['schedule_time']);
            if ($startsAt <= new DateTimeImmutable('now')) {
                $startsAt = $startsAt->modify('+1 day');
            }
            $runType = 'schedule_plan';
            $status = 'planned';
            $mode = 'scheduled';
            $note = 'Plan kaydıdır. Sunucuda zamanlayıcı veya sulama donanımı çalıştırılmaz.';
        } else {
            if ($setting['mode'] === 'scheduled') {
                set_flash('error', 'Zamanlanmış modda fiziksel başlatma yoktur. Planı takvime ekleyin.');
                dashboard_redirect($farmId);
            }
            $startsAt = new DateTimeImmutable('now');
            $mode = $setting['mode'];
            $runType = $mode === 'sensor' ? 'sensor_demo' : 'safe_demo';
            $status = 'demo';
            $note = $mode === 'sensor'
                ? 'Sensör bağlantısı yok; bu yalnızca güvenli demo kaydıdır.'
                : 'Sulama donanımı bağlı değil; fiziksel sulama başlatılmadı.';
        }

        $insert = $pdo->prepare(
            'INSERT INTO farm_irrigation_runs
                (farm_id, mode, run_type, starts_at, duration_minutes, water_volume_liters, status, note)
             VALUES (:farm_id, :mode, :run_type, :starts_at, :duration_minutes, :water_volume_liters, :status, :note)'
        );
        $insert->execute([
            'farm_id' => $farmId,
            'mode' => $mode,
            'run_type' => $runType,
            'starts_at' => $startsAt->format('Y-m-d H:i:s'),
            'duration_minutes' => (int) $setting['duration_minutes'],
            'water_volume_liters' => $setting['water_volume_liters'],
            'status' => $status,
            'note' => $note,
        ]);
        set_flash(
            'success',
            $status === 'planned'
                ? 'Sulama planı takvime eklendi; otomatik veya fiziksel olarak çalıştırılmaz.'
                : 'Güvenli demo kaydı oluşturuldu; fiziksel sulama başlatılmadı.'
        );
        dashboard_redirect($farmId);
    }

    if ($action === 'record_manual_run') {
        $startedAt = trim(is_string($_POST['manual_started_at'] ?? null) ? $_POST['manual_started_at'] : '');
        $duration = filter_var($_POST['manual_duration_minutes'] ?? null, FILTER_VALIDATE_INT);
        $volume = trim(is_string($_POST['manual_water_volume_liters'] ?? null) ? $_POST['manual_water_volume_liters'] : '');
        if (
            !dashboard_valid_datetime_local($startedAt)
            || $duration === false || $duration < 1 || $duration > 1440
            || $volume !== '' && !dashboard_valid_number($volume, 0.01, 99999999.99)
        ) {
            set_flash('error', 'Gerçekleştirilmiş manuel sulama tarihini, süresini ve hacmini kontrol edin.');
            dashboard_redirect($farmId);
        }

        $insert = $pdo->prepare(
            'INSERT INTO farm_irrigation_runs
                (farm_id, mode, run_type, starts_at, duration_minutes, water_volume_liters, status, note)
             VALUES (:farm_id, :mode, :run_type, :starts_at, :duration_minutes, :water_volume_liters, :status, :note)'
        );
        $insert->execute([
            'farm_id' => $farmId,
            'mode' => 'manual',
            'run_type' => 'manual_record',
            'starts_at' => str_replace('T', ' ', $startedAt) . ':00',
            'duration_minutes' => $duration,
            'water_volume_liters' => $volume === '' ? null : $volume,
            'status' => 'recorded',
            'note' => 'Kullanıcı tarafından kaydedilen saha uygulaması; fiziksel kontrol panel tarafından yapılmadı.',
        ]);
        set_flash('success', 'Gerçekleştirilmiş manuel sulama geçmişe kaydedildi. Bu panel fiziksel sulama yapmadı.');
        dashboard_redirect($farmId);
    }

    if ($action === 'add_irrigation') {
        $irrigatedAt = trim(is_string($_POST['irrigated_at'] ?? null) ? $_POST['irrigated_at'] : '');
        $amount = trim(is_string($_POST['water_amount_mm'] ?? null) ? $_POST['water_amount_mm'] : '');
        $note = trim(is_string($_POST['note'] ?? null) ? $_POST['note'] : '');
        if (
            !is_valid_iso_date($irrigatedAt) || $irrigatedAt > $todayString
            || $amount !== '' && !dashboard_valid_number($amount, 0.01, 10000)
            || mb_strlen($note) > 500
        ) {
            set_flash('error', 'Sulama tarihi, mm miktarı veya not alanını kontrol edin.');
            dashboard_redirect($farmId);
        }
        $insert = $pdo->prepare(
            'INSERT INTO farm_irrigation_logs (farm_id, irrigated_at, water_amount_mm, note)
             VALUES (:farm_id, :irrigated_at, :water_amount_mm, :note)'
        );
        $insert->execute([
            'farm_id' => $farmId,
            'irrigated_at' => $irrigatedAt,
            'water_amount_mm' => $amount === '' ? null : $amount,
            'note' => $note === '' ? null : $note,
        ]);
        set_flash('success', 'Manuel sulama geçmişi kaydedildi.');
        dashboard_redirect($farmId);
    }

    if ($action === 'add_fertilizer') {
        $appliedAt = trim(is_string($_POST['applied_at'] ?? null) ? $_POST['applied_at'] : '');
        $fertilizerName = trim(is_string($_POST['fertilizer_name'] ?? null) ? $_POST['fertilizer_name'] : '');
        $amount = trim(is_string($_POST['amount'] ?? null) ? $_POST['amount'] : '');
        $note = trim(is_string($_POST['note'] ?? null) ? $_POST['note'] : '');
        if (
            !is_valid_iso_date($appliedAt) || $appliedAt > $todayString
            || $fertilizerName === '' || mb_strlen($fertilizerName) > 120
            || mb_strlen($amount) > 80 || mb_strlen($note) > 500
        ) {
            set_flash('error', 'Gübreleme tarihi ve ürün adını kontrol edin.');
            dashboard_redirect($farmId);
        }
        $insert = $pdo->prepare(
            'INSERT INTO farm_fertilizer_logs (farm_id, applied_at, fertilizer_name, amount, note)
             VALUES (:farm_id, :applied_at, :fertilizer_name, :amount, :note)'
        );
        $insert->execute([
            'farm_id' => $farmId,
            'applied_at' => $appliedAt,
            'fertilizer_name' => $fertilizerName,
            'amount' => $amount === '' ? null : $amount,
            'note' => $note === '' ? null : $note,
        ]);
        set_flash('success', 'Gübreleme kaydı eklendi.');
        dashboard_redirect($farmId);
    }

    if ($action === 'delete_farm') {
        $delete = $pdo->prepare('DELETE FROM farms WHERE id = :id AND user_id = :user_id');
        $delete->execute(['id' => $farmId, 'user_id' => $userId]);
        set_flash('success', 'Tarla ve ona bağlı tüm takip verileri silindi.');
        dashboard_redirect();
    }

    http_response_code(400);
    exit('Geçersiz işlem.');
}

$farmsQuery = $pdo->prepare(
    'SELECT id, name, location, area_hectares, crop_type
     FROM farms WHERE user_id = :user_id ORDER BY created_at DESC, id DESC'
);
$farmsQuery->execute(['user_id' => $userId]);
$farms = $farmsQuery->fetchAll();
$requestedFarmId = filter_var($_GET['farm'] ?? null, FILTER_VALIDATE_INT);
$activeFarm = null;
foreach ($farms as $farm) {
    if ($requestedFarmId !== false && $requestedFarmId !== null && (int) $farm['id'] === $requestedFarmId) {
        $activeFarm = $farm;
        break;
    }
}
$activeFarm = $activeFarm ?? ($farms[0] ?? null);
$activeFarmId = $activeFarm === null ? null : (int) $activeFarm['id'];
$mapSettings = null;
$blocks = [];
$analyses = [];
$legacyObservations = [];
$irrigationLogs = [];
$irrigationRuns = [];
$fertilizerLogs = [];
$trendMoisture = [];
$trendIrrigation = [];
$trendIrrigationVolume = [];
$trendGrowth = [];
$irrigationSettings = [
    'mode' => 'manual',
    'schedule_time' => null,
    'duration_minutes' => 20,
    'water_volume_liters' => null,
    'enabled' => 0,
];

if ($activeFarmId !== null) {
    $query = $pdo->prepare('SELECT center_lat, center_lng, zoom_level FROM farm_map_settings WHERE farm_id = :farm_id');
    $query->execute(['farm_id' => $activeFarmId]);
    $mapSettings = $query->fetch() ?: null;

    $query = $pdo->prepare('SELECT id, name, crop_type, area_hectares, color, geometry_json FROM farm_blocks WHERE farm_id = :farm_id ORDER BY id');
    $query->execute(['farm_id' => $activeFarmId]);
    $blocks = $query->fetchAll();
    $query = $pdo->prepare(
        'SELECT measured_at, soil_moisture_percent, soil_temperature_c, air_temperature_c,
                air_humidity_percent, soil_ph, nitrogen_mg_kg, phosphorus_mg_kg, potassium_mg_kg, data_source, note
         FROM farm_analyses WHERE farm_id = :farm_id ORDER BY measured_at DESC, id DESC LIMIT 10'
    );
    $query->execute(['farm_id' => $activeFarmId]);
    $analyses = $query->fetchAll();
    $query = $pdo->prepare(
        'SELECT observation_date, soil_moisture_percent, soil_status, plant_health, note
         FROM farm_observations WHERE farm_id = :farm_id ORDER BY observation_date DESC, id DESC LIMIT 1'
    );
    $query->execute(['farm_id' => $activeFarmId]);
    $legacyObservations = $query->fetchAll();
    $query = $pdo->prepare(
        'SELECT irrigated_at, water_amount_mm, note FROM farm_irrigation_logs
         WHERE farm_id = :farm_id ORDER BY irrigated_at DESC, id DESC LIMIT 8'
    );
    $query->execute(['farm_id' => $activeFarmId]);
    $irrigationLogs = $query->fetchAll();
    $query = $pdo->prepare(
        'SELECT mode, run_type, starts_at, duration_minutes, water_volume_liters, status, note
         FROM farm_irrigation_runs WHERE farm_id = :farm_id
         ORDER BY starts_at DESC, id DESC LIMIT 10'
    );
    $query->execute(['farm_id' => $activeFarmId]);
    $irrigationRuns = $query->fetchAll();
    $query = $pdo->prepare(
        'SELECT applied_at, fertilizer_name, amount, note FROM farm_fertilizer_logs
         WHERE farm_id = :farm_id ORDER BY applied_at DESC, id DESC LIMIT 5'
    );
    $query->execute(['farm_id' => $activeFarmId]);
    $fertilizerLogs = $query->fetchAll();
    $query = $pdo->prepare(
        "SELECT measured_at AS recorded_at, soil_moisture_percent AS value
         FROM farm_analyses
         WHERE farm_id = :farm_id AND measured_at >= :start_at
           AND data_source = :source AND soil_moisture_percent IS NOT NULL
         UNION ALL
         SELECT CONCAT(observation_date, ' 00:00:00') AS recorded_at, soil_moisture_percent AS value
         FROM farm_observations
         WHERE farm_id = :farm_id_legacy AND observation_date >= :start_date
           AND soil_moisture_percent IS NOT NULL
         ORDER BY recorded_at"
    );
    $query->execute([
        'farm_id' => $activeFarmId,
        'start_at' => $today->modify('-29 days')->format('Y-m-d 00:00:00'),
        'source' => 'manual',
        'farm_id_legacy' => $activeFarmId,
        'start_date' => $today->modify('-29 days')->format('Y-m-d'),
    ]);
    $trendMoisture = array_map(static fn (array $row): array => [
        'date' => $row['recorded_at'],
        'value' => (float) $row['value'],
    ], $query->fetchAll());
    $query = $pdo->prepare(
        'SELECT irrigated_at AS recorded_at, SUM(water_amount_mm) AS value
         FROM farm_irrigation_logs
         WHERE farm_id = :farm_id AND irrigated_at >= :start_date
         GROUP BY irrigated_at ORDER BY irrigated_at'
    );
    $query->execute([
        'farm_id' => $activeFarmId,
        'start_date' => $today->modify('-29 days')->format('Y-m-d'),
    ]);
    $trendIrrigation = array_map(static fn (array $row): array => [
        'date' => $row['recorded_at'],
        'value' => $row['value'] === null ? null : (float) $row['value'],
    ], $query->fetchAll());
    $query = $pdo->prepare(
        "SELECT DATE(starts_at) AS recorded_at, SUM(water_volume_liters) AS value
         FROM farm_irrigation_runs
         WHERE farm_id = :farm_id AND starts_at >= :start_at
           AND status = :status AND water_volume_liters IS NOT NULL
         GROUP BY DATE(starts_at) ORDER BY DATE(starts_at)"
    );
    $query->execute([
        'farm_id' => $activeFarmId,
        'start_at' => $today->modify('-29 days')->format('Y-m-d 00:00:00'),
        'status' => 'recorded',
    ]);
    $trendIrrigationVolume = array_map(static fn (array $row): array => [
        'date' => $row['recorded_at'],
        'value' => $row['value'] === null ? null : (float) $row['value'],
    ], $query->fetchAll());
    $query = $pdo->prepare(
        'SELECT observation_date AS recorded_at, plant_health
         FROM farm_observations
         WHERE farm_id = :farm_id AND observation_date >= :start_date
         ORDER BY observation_date, id'
    );
    $query->execute([
        'farm_id' => $activeFarmId,
        'start_date' => $today->modify('-29 days')->format('Y-m-d'),
    ]);
    $trendGrowth = array_map(static fn (array $row): array => [
        'date' => $row['recorded_at'],
        'status' => $row['plant_health'],
    ], $query->fetchAll());
    $query = $pdo->prepare(
        'SELECT mode, schedule_time, duration_minutes, water_volume_liters, enabled
         FROM farm_irrigation_settings WHERE farm_id = :farm_id'
    );
    $query->execute(['farm_id' => $activeFarmId]);
    $irrigationSettings = $query->fetch() ?: $irrigationSettings;
}

$latestAnalysis = $analyses[0] ?? null;
$latestLegacyObservation = $legacyObservations[0] ?? null;
$totalArea = array_sum(array_map(static fn (array $farm): float => (float) $farm['area_hectares'], $farms));
$mapBlocks = [];
foreach ($blocks as $block) {
    try {
        $geometry = json_decode($block['geometry_json'], true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        error_log('Invalid saved farm block geometry for block ' . (int) $block['id']);
        continue;
    }
    $mapBlocks[] = [
        'id' => (int) $block['id'],
        'name' => $block['name'],
        'crop' => $block['crop_type'],
        'color' => $block['color'],
        'geometry' => $geometry,
    ];
}
$mapConfig = [
    'center' => $mapSettings !== null
        ? [(float) $mapSettings['center_lat'], (float) $mapSettings['center_lng']]
        : [39.0, 35.0],
    'zoom' => $mapSettings !== null ? (int) $mapSettings['zoom_level'] : 10,
    'hasRealCenter' => $mapSettings !== null,
    'blocks' => $mapBlocks,
];
$weatherLocation = $activeFarm['location'] ?? '';
$firstName = explode(' ', trim($_SESSION['user_name']))[0];
$todayDateTime = new DateTimeImmutable('now');
$analysisDateDefault = $todayDateTime->format('Y-m-d\TH:i');
$soilHealth = $latestAnalysis['soil_moisture_percent'] ?? $latestLegacyObservation['soil_moisture_percent'] ?? null;
$moistureAdvice = $soilHealth !== null && (float) $soilHealth < 25
    ? 'Son manuel nem kaydı düşük. Sulamadan önce kök bölgesini ve güncel yağış tahminini kontrol edin.'
    : 'Sulama kararını bitki evresi, toprak gözlemi ve bölgesel yağış tahminiyle birlikte değerlendirin.';
$cropType = $activeFarm !== null ? mb_strtolower($activeFarm['crop_type'], 'UTF-8') : '';
$cropWateringTips = [
    'buğday' => 'kardeşlenme ve başaklanma dönemlerinde su stresini izleyin',
    'mısır' => 'püskül çıkarma ve koçan oluşumunda toprak nemini yakından izleyin',
    'domates' => 'çiçeklenme ve meyve tutumunda düzenli kök bölgesi nemi sağlayın',
    'biber' => 'meyve oluşumunda dengeli toprak nemini koruyun',
    'salatalık' => 'meyve döneminde toprağın aşırı kurumasını önleyin',
    'zeytin' => 'genç fidanları ve uzun kuraklık dönemlerini ayrıca izleyin',
];
$cropTip = 'ürün gelişim evresine göre su ihtiyacını tarlada gözlemleyin';
foreach ($cropWateringTips as $cropKey => $tip) {
    if ($cropType !== '' && mb_strpos($cropType, $cropKey, 0, 'UTF-8') !== false) {
        $cropTip = $tip;
        break;
    }
}
$cropAdvice = $activeFarm !== null
    ? e($activeFarm['crop_type']) . ' için ' . e($cropTip) . '; sulama kararını toprak ve hava gözlemiyle doğrulayın.'
    : 'Tarla ve ürün türü ekleyerek üretim alanınıza özel bakım notlarını görüntüleyin.';
$fertilizerAdvice = $latestAnalysis !== null
    && $latestAnalysis['nitrogen_mg_kg'] !== null
    && $latestAnalysis['phosphorus_mg_kg'] !== null
    && $latestAnalysis['potassium_mg_kg'] !== null
    ? 'Kaydedilen NPK değerlerini ürün çeşidi ve toprak laboratuvarı önerisiyle birlikte yorumlayın; yalnızca bu değerlere göre gübre uygulamayın.'
    : 'N-P-K değeri girilmedi. Gübre miktarını belirlemeden önce toprak analizi yaptırın ve ürün etiketini izleyin.';
$growthAdvice = $activeFarm !== null
    ? e($activeFarm['crop_type']) . ' gelişim evresini (çıkış, vejetatif büyüme, çiçeklenme veya olgunlaşma) saha notlarına ekleyin; su ve besin ihtiyacını evreye göre uzman önerisiyle değerlendirin.'
    : 'Tarla ekledikten sonra bitkinin gelişim evresini saha gözlemiyle takip edin.';
$healthLabels = ['iyi' => 'İyi', 'izlenmeli' => 'İzlenmeli', 'sorunlu' => 'Sorun bildirildi', 'belirsiz' => 'Gözlem yok'];
$soilLabels = ['iyi' => 'İyi', 'kuru' => 'Kuru', 'islak' => 'Islak', 'belirsiz' => 'Belirtilmedi'];
$flash = get_flash();
?>
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Tarla blokları, manuel toprak analizleri ve güvenli sulama planlarını tek merkezden yönetin.">
    <meta name="theme-color" content="#143b2a">
    <title>Tarım Kontrol Paneli | Yeşil Gelecek</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet-draw@1.0.4/dist/leaflet.draw.css">
    <link rel="stylesheet" href="assets/css/farm-dashboard.css">
</head>
<body class="farm-dashboard">
<nav class="navbar navbar-expand-lg navbar-dark site-nav farm-site-nav">
    <div class="container-fluid px-3 px-lg-4">
        <a class="navbar-brand d-flex align-items-center gap-2" href="index.php#anasayfa" aria-label="Yeşil Gelecek ana sayfa">
            <span class="brand-mark" aria-hidden="true">Y</span>
            <span>yeşil<span class="brand-light">gelecek</span></span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#farmNavigation" aria-controls="farmNavigation" aria-expanded="false" aria-label="Menüyü aç">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="farmNavigation">
            <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-3">
                <li class="nav-item"><a class="nav-link" href="index.php#hakkimizda">Hikâyemiz</a></li>
                <li class="nav-item"><a class="nav-link" href="index.php#urunler">Ürünler</a></li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="smart-farming.php" id="farmSmartMenu" role="button" data-bs-toggle="dropdown" aria-expanded="false">Akıllı Tarım</a>
                    <ul class="dropdown-menu smart-nav-dropdown" aria-labelledby="farmSmartMenu">
                        <li><a class="dropdown-item" href="farm-dashboard.php">Tarım Kontrol Paneli</a></li>
                        <li><a class="dropdown-item" href="smart-farming.php#bakim">Bitki Bakımı</a></li>
                        <li><a class="dropdown-item" href="smart-farming.php#sulama">Sulama Takibi</a></li>
                    </ul>
                </li>
                <li class="nav-item"><a class="nav-link" href="index.php#iletisim">İletişim</a></li>
                <li class="nav-item"><span class="account-user-name"><?= e($_SESSION['user_name']) ?></span></li>
                <li class="nav-item">
                    <form class="account-nav-form" method="post" action="logout.php">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <button class="btn btn-nav" type="submit">Çıkış</button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</nav>
<div class="dashboard-shell">
    <aside class="dashboard-sidebar">
        <div class="sidebar-caption">TARLA YÖNETİMİ</div>
        <nav class="sidebar-nav" aria-label="Kontrol merkezi menüsü">
            <a class="sidebar-link active" href="#field-overview"><span aria-hidden="true">⌂</span> Genel bakış</a>
            <a class="sidebar-link" href="#my-farms"><span aria-hidden="true">▦</span> Tarlalarım</a>
            <a class="sidebar-link" href="#irrigation-control"><span aria-hidden="true">◉</span> Sulama yönetimi</a>
            <a class="sidebar-link" href="#field-map"><span aria-hidden="true">▧</span> Tarla haritası</a>
            <a class="sidebar-link" href="#soil-analysis"><span aria-hidden="true">⌁</span> Toprak analizleri</a>
            <a class="sidebar-link" href="#irrigation-calendar"><span aria-hidden="true">▤</span> Sulama geçmişi</a>
            <a class="sidebar-link" href="#field-trends"><span aria-hidden="true">▥</span> Grafikler & öneriler</a>
        </nav>
        <div class="sidebar-bottom">
            <a href="smart-farming.php">Bitki bakım rehberi <span aria-hidden="true">↗</span></a>
            <a href="index.php">Ana sayfaya dön <span aria-hidden="true">↗</span></a>
            <form method="post" action="logout.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <button type="submit">Oturumu kapat <span aria-hidden="true">↗</span></button>
            </form>
        </div>
    </aside>

    <main class="dashboard-main" id="field-overview">
        <header class="dashboard-topbar">
            <span class="breadcrumb">Tarla yönetimi <span>/</span> Kontrol merkezi</span>
            <div class="topbar-actions">
                <?php if ($farms !== []): ?>
                    <label class="sr-only" for="farm-selector">Aktif tarla</label>
                    <select class="farm-selector" id="farm-selector"><?php foreach ($farms as $farm): ?><option value="<?= (int) $farm['id'] ?>" <?= (int) $farm['id'] === $activeFarmId ? 'selected' : '' ?>><?= e($farm['name']) ?></option><?php endforeach; ?></select>
                <?php endif; ?>
                <span class="profile-chip"><span class="profile-avatar"><?= e(mb_strtoupper(mb_substr($firstName, 0, 1))) ?></span><?= e($_SESSION['user_name']) ?></span>
            </div>
        </header>

        <div class="dashboard-content">
            <?php if ($flash !== null): ?><div class="dashboard-alert <?= $flash['type'] === 'success' ? 'success' : 'error' ?>" role="status"><?= e($flash['message']) ?></div><?php endif; ?>
            <section class="page-heading">
                <div><p class="eyebrow">YEŞİL GELECEK · AKILLI TARIM</p><h1>Tarım kontrol paneli</h1><p>Hoş geldin, <?= e($firstName) ?>. Tarlalarınızı, bitki durumlarını ve sulama planlarını tek merkezden izleyin.</p></div>
                <div class="heading-date"><span aria-hidden="true">◷</span><?= e($today->format('d.m.Y')) ?></div>
            </section>

            <section class="overview-grid" aria-label="Hava durumu ve genel tarla özeti">
                <article class="panel-card weather-panel" id="weather-summary">
                    <div class="panel-heading"><div><span class="panel-eyebrow">OPEN-METEO · GÜNCEL TAHMİN</span><h2>Hava durumu</h2></div><span class="panel-icon sun-icon">☼</span></div>
                    <?php if ($activeFarm !== null): ?>
                        <div class="weather-location"><span aria-hidden="true">⌖</span><?= e($weatherLocation) ?></div>
                        <div id="weather-results" class="weather-results" aria-live="polite" aria-busy="true"><div class="weather-loading"><span class="spinner"></span>Gerçek hava tahmini alınıyor…</div></div>
                        <p class="weather-advisory" id="weather-advisory">Sulama kararını yakın dönem hava tahmini ve tarla gözlemiyle birlikte verin.</p>
                        <button type="button" class="link-button weather-refresh" id="weather-refresh">Tahmini yenile ↻</button>
                    <?php else: ?><p class="empty-inline">Güncel hava tahmini için önce tarla ekleyin.</p><?php endif; ?>
                </article>
                <div class="summary-card-grid">
                    <article class="summary-card"><span>Toplam tarla</span><strong><?= count($farms) ?></strong><small>Hesabınızdaki üretim alanı</small></article>
                    <article class="summary-card"><span>Toplam alan</span><strong><?= number_format($totalArea, 2, ',', '.') ?> <small>ha</small></strong><small>Kayıtlı tarlaların toplamı</small></article>
                    <article class="summary-card"><span>Seçili ürün</span><strong class="summary-text"><?= $activeFarm !== null ? e($activeFarm['crop_type']) : '—' ?></strong><small><?= $activeFarm !== null ? e($activeFarm['name']) : 'Tarla ekleyin' ?></small></article>
                    <article class="summary-card"><span>Bitki durumu</span><strong class="summary-text"><?= $latestLegacyObservation !== null ? e($healthLabels[$latestLegacyObservation['plant_health']] ?? 'Gözlem yok') : 'Gözlem yok' ?></strong><small><?= $latestLegacyObservation !== null ? 'Son tarla gözlem kaydı' : 'Henüz bitki gözlemi girilmedi' ?></small></article>
                    <article class="summary-card"><span>Toprak nemi</span><strong><?= $soilHealth !== null ? number_format((float) $soilHealth, 1, ',', '.') . ' %' : '—' ?></strong><small><?= $soilHealth !== null ? 'Son manuel kayıt' : 'Ölçüm kaydı yok' ?></small></article>
                    <article class="summary-card"><span>Sulama modu</span><strong class="summary-text"><?= $activeFarm !== null ? (['manual' => 'Manuel', 'scheduled' => 'Zamanlanmış', 'sensor' => 'Sensör · demo'][$irrigationSettings['mode']] ?? 'Ayarlanmadı') : 'Ayarlanmadı' ?></strong><small><?= $activeFarm !== null ? 'Donanım bağlantısı bulunmuyor' : 'Sulama ayarı için tarla seçin' ?></small></article>
                </div>
            </section>

            <section class="workspace-grid">
                <article class="panel-card field-panel" id="my-farms">
                    <div class="panel-heading"><div><span class="panel-eyebrow">TARLA ÖZETİ</span><h2><?= $activeFarm !== null ? e($activeFarm['name']) : 'Yeni tarla ekleyin' ?></h2></div><span class="panel-icon">▦</span></div>
                    <?php if ($farms !== []): ?>
                        <div class="farm-list">
                            <?php foreach ($farms as $farm): ?>
                                <a class="farm-list-item <?= (int) $farm['id'] === $activeFarmId ? 'selected' : '' ?>" href="farm-dashboard.php?farm=<?= (int) $farm['id'] ?>" <?= (int) $farm['id'] === $activeFarmId ? 'aria-current="page"' : '' ?>>
                                    <span class="farm-list-marker" aria-hidden="true">●</span>
                                    <span class="farm-list-copy"><strong><?= e($farm['name']) ?></strong><small><?= e($farm['crop_type']) ?> · <?= e($farm['location']) ?></small></span>
                                    <span class="farm-list-area"><?= number_format((float) $farm['area_hectares'], 2, ',', '.') ?> ha</span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($activeFarm !== null): ?>
                        <div class="field-meta">
                            <span><small>Konum</small><strong><?= e($activeFarm['location']) ?></strong></span>
                            <span><small>Alan</small><strong><?= number_format((float) $activeFarm['area_hectares'], 2, ',', '.') ?> ha</strong></span>
                            <span><small>Ana ürün</small><strong><?= e($activeFarm['crop_type']) ?></strong></span>
                            <span><small>Blok</small><strong><?= count($blocks) ?> alan</strong></span>
                        </div>
                        <?php if ($latestLegacyObservation !== null): ?>
                            <div class="legacy-observation"><strong>Önceki tarla gözlemi</strong><span>Toprak: <?= e($soilLabels[$latestLegacyObservation['soil_status']] ?? 'Belirtilmedi') ?> · Bitki: <?= e($healthLabels[$latestLegacyObservation['plant_health']] ?? 'Gözlem yok') ?></span></div>
                        <?php endif; ?>
                        <details class="farm-create-details">
                            <summary>Tarla bilgilerini düzenle</summary>
                            <form method="post" class="farm-create-form">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="edit_farm"><input type="hidden" name="farm_id" value="<?= $activeFarmId ?>">
                                <label for="edit-farm-name">Tarla adı</label><input id="edit-farm-name" name="name" type="text" maxlength="120" value="<?= e($activeFarm['name']) ?>" required>
                                <label for="edit-farm-location">Konum / şehir</label><input id="edit-farm-location" name="location" type="text" maxlength="160" value="<?= e($activeFarm['location']) ?>" required>
                                <label for="edit-farm-area">Büyüklük (hektar)</label><input id="edit-farm-area" name="area_hectares" type="number" min="0.01" max="1000000" step="0.01" value="<?= e((string) $activeFarm['area_hectares']) ?>" required>
                                <label for="edit-farm-crop">Ana ürün</label><input id="edit-farm-crop" name="crop_type" type="text" maxlength="100" value="<?= e($activeFarm['crop_type']) ?>" required>
                                <button class="primary-button" type="submit">Değişiklikleri kaydet</button>
                            </form>
                        </details>
                        <form class="delete-farm-form" method="post" onsubmit="return confirm('Bu tarlayı ve tüm blok/analiz/sulama kayıtlarını silmek istiyor musunuz?');">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_farm"><input type="hidden" name="farm_id" value="<?= $activeFarmId ?>">
                            <button type="submit" class="link-button danger-text">Tarlayı sil</button>
                        </form>
                    <?php endif; ?>
                    <details class="farm-create-details" <?= $activeFarm === null ? 'open' : '' ?>>
                        <summary><?= $activeFarm === null ? 'İlk tarlanızı ekleyin' : 'Başka tarla ekle' ?></summary>
                        <form method="post" class="farm-create-form">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="add_farm"><input type="hidden" name="farm_id" value="<?= $activeFarmId ?? '' ?>">
                            <label for="farm-name">Tarla adı</label><input id="farm-name" name="name" type="text" maxlength="120" placeholder="Örn. Kuzey tarlası" required>
                            <label for="farm-location">Konum / şehir</label><input id="farm-location" name="location" type="text" maxlength="160" placeholder="Örn. Konya" required>
                            <label for="farm-area">Büyüklük (hektar)</label><input id="farm-area" name="area_hectares" type="number" min="0.01" max="1000000" step="0.01" placeholder="2,50" required>
                            <label for="farm-crop">Ana ürün</label><input id="farm-crop" name="crop_type" type="text" maxlength="100" placeholder="Örn. Buğday" required>
                            <button class="primary-button" type="submit">Tarlayı kaydet</button>
                        </form>
                    </details>
                </article>

                <article class="panel-card analysis-panel" id="soil-analysis">
                    <div class="panel-heading"><div><span class="panel-eyebrow">TOPRAK & İKLİM</span><h2>Saha analizleri</h2></div><span class="data-source-badge">MANUEL VERİ</span></div>
                    <p class="sensor-warning"><span aria-hidden="true">ⓘ</span> Sensör bağlantısı yok. Aşağıdaki değerler yalnızca kullanıcı tarafından ölçülüp kaydedilir.</p>
                    <div class="analysis-grid">
                        <?php
                        $analysisMetrics = [
                            ['Toprak nemi', 'soil_moisture_percent', '%'],
                            ['Toprak sıcaklığı', 'soil_temperature_c', '°C'],
                            ['Hava sıcaklığı', 'air_temperature_c', '°C'],
                            ['Hava nemi', 'air_humidity_percent', '%'],
                            ['Toprak pH', 'soil_ph', 'pH'],
                            ['Azot (N)', 'nitrogen_mg_kg', 'mg/kg'],
                            ['Fosfor (P)', 'phosphorus_mg_kg', 'mg/kg'],
                            ['Potasyum (K)', 'potassium_mg_kg', 'mg/kg'],
                        ];
                        foreach ($analysisMetrics as [$label, $key, $unit]):
                            $value = $latestAnalysis[$key] ?? null;
                        ?>
                            <div class="analysis-metric"><span><?= e($label) ?></span><strong><?= $value !== null ? number_format((float) $value, 1, ',', '.') . ' ' . e($unit) : '—' ?></strong></div>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($latestAnalysis !== null): ?><p class="measurement-time">Son kayıt: <?= e(date('d.m.Y H:i', strtotime($latestAnalysis['measured_at']))) ?> · <?= $latestAnalysis['data_source'] === 'manual' ? 'manuel giriş' : 'örnek veri' ?></p><?php endif; ?>
                    <?php if ($activeFarm !== null): ?>
                        <details class="analysis-entry">
                            <summary>Yeni manuel analiz gir</summary>
                            <form method="post" class="analysis-form">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_analysis"><input type="hidden" name="farm_id" value="<?= $activeFarmId ?>">
                                <label for="measured-at">Ölçüm zamanı</label><input id="measured-at" name="measured_at" type="datetime-local" value="<?= e($analysisDateDefault) ?>" required>
                                <?php foreach ($analysisMetrics as [$label, $key, $unit]): ?>
                                    <label for="measure-<?= e($key) ?>"><?= e($label) ?> <small><?= e($unit) ?></small></label>
                                    <input id="measure-<?= e($key) ?>" name="<?= e($key) ?>" type="number" step="0.01" placeholder="Ölçülmediyse boş bırakın">
                                <?php endforeach; ?>
                                <label for="analysis-note">Not</label><input id="analysis-note" name="analysis_note" type="text" maxlength="500" placeholder="Numune / gözlem notu">
                                <button class="primary-button" type="submit">Analizi kaydet</button>
                            </form>
                        </details>
                    <?php endif; ?>
                </article>

                <article class="panel-card map-panel" id="field-map">
                    <div class="panel-heading map-heading">
                        <div><span class="panel-eyebrow">COĞRAFİ TARLA GÖRÜNÜMÜ</span><h2>Uydu haritası</h2></div>
                        <span class="map-status <?= $mapSettings !== null ? 'saved' : 'demo' ?>"><?= $mapSettings !== null ? 'TARLA KONUMU KAYITLI' : 'DEMO · ÖRNEK KONUM' ?></span>
                    </div>
                    <div class="map-notice" id="map-notice"><?= $mapSettings === null ? 'Demo merkez: Konya çevresi. Örnek sınırlar temsilidir; gerçek tarla koordinatı değildir.' : 'Haritadan bir nokta seçerek tarla merkezini güncelleyebilir, çizim aracıyla blok sınırı ekleyebilirsiniz.' ?></div>
                    <div id="farm-map" class="farm-map" aria-label="Uydu haritası ve tarla blok sınırları"></div>
                    <div class="map-legend" id="map-legend">
                        <?php if ($blocks === [] && $mapSettings === null): ?>
                            <span><i style="--block-color:#5b9c68"></i>Örnek blok A · DEMO</span><span><i style="--block-color:#dbab53"></i>Örnek blok B · DEMO</span>
                        <?php else: ?>
                            <?php foreach ($blocks as $block): ?><span><i style="--block-color:<?= e($block['color']) ?>"></i><?= e($block['name']) ?> · <?= e($block['crop_type']) ?></span><?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <?php if ($activeFarm !== null): ?>
                        <form method="post" class="map-center-form" id="map-center-form">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_map_settings"><input type="hidden" name="farm_id" value="<?= $activeFarmId ?>">
                            <input type="hidden" name="center_lat" id="center-lat"><input type="hidden" name="center_lng" id="center-lng"><input type="hidden" name="zoom_level" id="zoom-level">
                            <span id="selected-coordinates"><?= $mapSettings !== null ? number_format((float) $mapSettings['center_lat'], 5, '.', '') . ', ' . number_format((float) $mapSettings['center_lng'], 5, '.', '') . ' · kayıtlı merkez' : 'Haritada tıklayarak tarla konumunu seçin.' ?></span>
                            <button class="secondary-button" type="submit" id="save-center-button" <?= $mapSettings === null ? 'disabled' : '' ?>>Konumu kaydet</button>
                        </form>
                        <div class="block-draw-form" id="block-draw-form">
                            <div class="draw-help"><strong>Blok sınırı çiz</strong><span>Önce harita merkezini kaydedin, ardından haritadaki çokgen aracını kullanın.</span></div>
                            <form method="post" id="save-block-form">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_block"><input type="hidden" name="farm_id" value="<?= $activeFarmId ?>"><input type="hidden" name="geometry_json" id="geometry-json">
                                <input type="text" name="block_name" maxlength="120" placeholder="Blok adı" aria-label="Blok adı" required>
                                <input type="text" name="block_crop" maxlength="100" placeholder="Ürün türü" aria-label="Blok ürün türü" required>
                                <input type="number" name="block_area" min="0.01" max="1000000" step="0.01" placeholder="Alan ha" aria-label="Blok büyüklüğü hektar">
                                <select name="block_color" aria-label="Blok rengi"><option value="#5E9B62">Yeşil blok</option><option value="#D7A74A">Sarı blok</option><option value="#5D8DB3">Mavi blok</option><option value="#AD76A3">Mor blok</option></select>
                                <button class="primary-button" type="submit" id="save-block-button" disabled>Çizilen alanı kaydet</button>
                            </form>
                        </div>
                    <?php else: ?>
                        <p class="map-no-farm">Blok çizmek ve konum kaydetmek için önce bir tarla ekleyin.</p>
                    <?php endif; ?>
                    <p class="map-attribution">Uydu katmanı: Esri World Imagery · © Esri ve veri sağlayıcıları</p>
                </article>
            </section>

            <section class="operations-grid">
                <article class="panel-card irrigation-panel" id="irrigation-control">
                    <div class="panel-heading"><div><span class="panel-eyebrow">SULAMA YÖNETİMİ</span><h2>Kontrol ve program</h2></div><span class="panel-icon water-icon">◉</span></div>
                    <div class="hardware-warning"><strong>Güvenli çalışma</strong><span>Kontrol paneli fiziksel vana/pompa veya sensöre bağlı değildir. Başlat işlemi yalnızca MySQL’e demo kaydı yazar.</span></div>
                    <?php if ($activeFarm !== null): ?>
                        <form method="post" class="irrigation-settings-form" id="irrigation-settings-form">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_irrigation_settings"><input type="hidden" name="farm_id" value="<?= $activeFarmId ?>">
                            <label for="irrigation-mode">Sulama modu</label>
                            <select id="irrigation-mode" name="mode">
                                <option value="manual" <?= $irrigationSettings['mode'] === 'manual' ? 'selected' : '' ?>>Manuel kontrol</option>
                                <option value="scheduled" <?= $irrigationSettings['mode'] === 'scheduled' ? 'selected' : '' ?>>Zamanlanmış plan</option>
                                <option value="sensor" <?= $irrigationSettings['mode'] === 'sensor' ? 'selected' : '' ?>>Sensör modu · demo</option>
                            </select>
                            <label for="schedule-time">Başlangıç saati</label><input id="schedule-time" name="schedule_time" type="time" value="<?= $irrigationSettings['schedule_time'] !== null ? e(substr($irrigationSettings['schedule_time'], 0, 5)) : '06:00' ?>">
                            <label for="duration-minutes">Sulama süresi (dk)</label><input id="duration-minutes" name="duration_minutes" type="number" min="1" max="1440" value="<?= (int) $irrigationSettings['duration_minutes'] ?>" required>
                            <label for="water-volume">Hacim (litre)</label><input id="water-volume" name="water_volume_liters" type="number" min="0.01" max="99999999.99" step="0.01" value="<?= $irrigationSettings['water_volume_liters'] !== null ? e((string) $irrigationSettings['water_volume_liters']) : '' ?>" placeholder="İsteğe bağlı">
                            <button class="primary-button" type="submit">Kontrol ayarlarını kaydet</button>
                        </form>
                        <div class="control-actions">
                            <form method="post" onsubmit="return confirm('Bu işlem fiziksel sulama yapmaz; yalnızca güvenli demo kaydı oluşturur. Devam edilsin mi?');">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="safe_start_irrigation"><input type="hidden" name="farm_id" value="<?= $activeFarmId ?>">
                                <button class="start-button" type="submit" <?= $irrigationSettings['mode'] === 'scheduled' ? 'disabled' : '' ?>><span aria-hidden="true">▶</span> Güvenli demo başlat</button>
                            </form>
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="plan_irrigation"><input type="hidden" name="farm_id" value="<?= $activeFarmId ?>">
                                <button class="secondary-button" type="submit">Takvime plan ekle</button>
                            </form>
                        </div>
                        <p class="mode-note" id="mode-note">Manuel mod: başlat düğmesi yalnızca test kaydı oluşturur.</p>
                    <?php else: ?><div class="empty-inline">Sulama ayarı için önce tarla ekleyin.</div><?php endif; ?>

                    <div class="irrigation-history" id="irrigation-calendar">
                        <div class="subheading"><h3>Sulama takvimi & geçmiş</h3><span><?= count($irrigationRuns) + count($irrigationLogs) ?> kayıt</span></div>
                        <?php if ($irrigationRuns === [] && $irrigationLogs === []): ?><p class="empty-inline">Henüz sulama kaydı veya takvim planı yok.</p><?php endif; ?>
                        <?php foreach ($irrigationRuns as $run): ?>
                            <div class="history-row">
                                <span class="history-date"><?= e(date('d.m', strtotime($run['starts_at']))) ?><small><?= e(date('H:i', strtotime($run['starts_at']))) ?></small></span>
                                <span class="history-details"><strong><?= $run['status'] === 'planned' ? 'Zamanlanmış plan' : ($run['status'] === 'demo' ? 'Güvenli demo kaydı' : 'Manuel saha kaydı') ?></strong><small><?= (int) $run['duration_minutes'] ?> dk<?= $run['water_volume_liters'] !== null ? ' · ' . number_format((float) $run['water_volume_liters'], 1, ',', '.') . ' L' : '' ?><?= $run['note'] ? ' · ' . e($run['note']) : '' ?></small></span>
                                <span class="run-badge <?= e($run['status']) ?>"><?= $run['status'] === 'planned' ? 'PLAN' : ($run['status'] === 'demo' ? 'DEMO' : 'KAYIT') ?></span>
                            </div>
                        <?php endforeach; ?>
                        <?php foreach ($irrigationLogs as $log): ?>
                            <div class="history-row"><span class="history-date"><?= e(date('d.m', strtotime($log['irrigated_at']))) ?><small>manuel</small></span><span class="history-details"><strong><?= e($log['note'] ?: 'Sulama geçmişi') ?></strong><small><?= $log['water_amount_mm'] !== null ? number_format((float) $log['water_amount_mm'], 1, ',', '.') . ' mm' : 'Hacim girilmedi' ?></small></span><span class="run-badge recorded">KAYIT</span></div>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($activeFarm !== null): ?>
                        <details class="legacy-irrigation-entry"><summary>Gerçekleştirilmiş manuel sulamayı kaydet</summary>
                            <form method="post" class="legacy-irrigation-form">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="record_manual_run"><input type="hidden" name="farm_id" value="<?= $activeFarmId ?>">
                                <label for="manual-started-at">Başlangıç zamanı</label><input id="manual-started-at" name="manual_started_at" type="datetime-local" value="<?= e($analysisDateDefault) ?>" required>
                                <label for="manual-duration">Süre (dk)</label><input id="manual-duration" name="manual_duration_minutes" type="number" min="1" max="1440" value="<?= (int) $irrigationSettings['duration_minutes'] ?>" required>
                                <label for="manual-volume">Hacim (litre)</label><input id="manual-volume" name="manual_water_volume_liters" type="number" min="0.01" max="99999999.99" step="0.01" placeholder="İsteğe bağlı">
                                <button class="secondary-button" type="submit">Manuel geçmiş kaydı ekle</button>
                            </form>
                        </details>
                        <details class="legacy-irrigation-entry"><summary>Geçmiş mm kaydını ekle</summary>
                            <form method="post" class="legacy-irrigation-form">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="add_irrigation"><input type="hidden" name="farm_id" value="<?= $activeFarmId ?>">
                                <label for="old-irrigation-date">Sulama günü</label><input id="old-irrigation-date" name="irrigated_at" type="date" value="<?= e($todayString) ?>" max="<?= e($todayString) ?>" required>
                                <label for="old-irrigation-mm">Uygulanan miktar (mm)</label><input id="old-irrigation-mm" name="water_amount_mm" type="number" min="0.01" max="10000" step="0.01">
                                <label for="old-irrigation-note">Not</label><input id="old-irrigation-note" name="note" type="text" maxlength="500">
                                <button class="secondary-button" type="submit">Geçmiş kaydı ekle</button>
                            </form>
                        </details>
                    <?php endif; ?>
                </article>

                <div class="field-details-column">
                    <article class="panel-card block-panel">
                        <div class="panel-heading"><div><span class="panel-eyebrow">HARİTADA ÇİZİLEN ALANLAR</span><h2>Tarla blokları</h2></div><span class="panel-icon">▧</span></div>
                        <?php if ($blocks === []): ?><p class="empty-inline">Henüz blok yok. Konumu kaydedip haritadaki çokgen çizim aracını kullanın.</p><?php endif; ?>
                        <?php foreach ($blocks as $block): ?>
                            <div class="block-row">
                                <i style="--block-color:<?= e($block['color']) ?>"></i>
                                <span><strong><?= e($block['name']) ?></strong><small><?= e($block['crop_type']) ?><?= $block['area_hectares'] !== null ? ' · ' . number_format((float) $block['area_hectares'], 2, ',', '.') . ' ha' : '' ?></small></span>
                                <form method="post" onsubmit="return confirm('Bu blok sınırını silmek istiyor musunuz?');">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_block"><input type="hidden" name="farm_id" value="<?= $activeFarmId ?>"><input type="hidden" name="block_id" value="<?= (int) $block['id'] ?>">
                                    <button class="icon-button" type="submit" aria-label="<?= e($block['name']) ?> bloğunu sil">×</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </article>

                    <section class="trend-advice-section" id="field-trends" aria-labelledby="field-trends-heading">
                        <article class="panel-card trend-panel">
                            <div class="panel-heading"><div><span class="panel-eyebrow">SON 30 GÜN · KAYITLI SAHA VERİLERİ</span><h2 id="field-trends-heading">Grafikler &amp; saha eğilimleri</h2></div></div>
                            <div class="trend-charts">
                                <div><h3>Manuel toprak nemi (%)</h3>
                                    <?php if ($trendMoisture !== []): ?>
                                        <canvas id="trend-moisture" role="img" aria-label="Son 30 günlük kayıtlı manuel toprak nemi grafiği"></canvas>
                                        <script type="application/json" id="trend-moisture-data"><?= json_encode($trendMoisture, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
                                    <?php elseif ($activeFarm === null): ?>
                                        <p class="trend-empty">Grafikleri görmek için önce <a href="#my-farms">tarla ekleyin</a>.</p>
                                    <?php else: ?>
                                        <p class="trend-empty">Henüz ölçüm kaydı yok. Gerçek nem ölçümünü <a href="#soil-analysis">Toprak analizleri</a> bölümünden ekleyin.</p>
                                    <?php endif; ?>
                                </div>
                                <div><h3>Uygulanan sulama miktarı (mm)</h3>
                                    <?php if (array_filter($trendIrrigation, static fn (array $row): bool => $row['value'] !== null) !== []): ?>
                                        <canvas id="trend-irrigation" role="img" aria-label="Son 30 günlük kayıtlı sulama miktarı, milimetre cinsinden"></canvas>
                                        <script type="application/json" id="trend-irrigation-data"><?= json_encode($trendIrrigation, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
                                    <?php elseif ($activeFarm === null): ?>
                                        <p class="trend-empty">Grafikleri görmek için önce <a href="#my-farms">tarla ekleyin</a>.</p>
                                    <?php else: ?>
                                        <p class="trend-empty">Henüz ölçüm kaydı yok. Gerçek sulama miktarını <a href="#irrigation-control">Sulama yönetimi</a> bölümündeki mm formundan kaydedin; demo ve plan kayıtları grafiğe alınmaz.</p>
                                    <?php endif; ?>
                                </div>
                                <div><h3>Manuel sulama hacmi (L)</h3>
                                    <?php if ($trendIrrigationVolume !== []): ?>
                                        <canvas id="trend-irrigation-liters" role="img" aria-label="Son 30 günde kullanıcı tarafından kaydedilen gerçek manuel sulama hacmi, litre cinsinden"></canvas>
                                        <script type="application/json" id="trend-irrigation-liters-data"><?= json_encode($trendIrrigationVolume, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
                                    <?php elseif ($activeFarm === null): ?>
                                        <p class="trend-empty">Grafikleri görmek için önce <a href="#my-farms">tarla ekleyin</a>.</p>
                                    <?php else: ?>
                                        <p class="trend-empty">Henüz litre cinsinden gerçek sulama kaydı yok. <a href="#irrigation-control">Gerçekleştirilmiş manuel sulama</a> kaydı ekleyin; demo ve plan kayıtları gösterilmez.</p>
                                    <?php endif; ?>
                                </div>
                                <div class="growth-chart"><h3>Bitki gelişimi · saha gözlemi</h3>
                                    <?php if ($trendGrowth !== []): ?>
                                        <canvas id="trend-growth" role="img" aria-label="Son 30 günde kaydedilen bitki sağlık gözlemleri; tarihe göre durum grafiği"></canvas>
                                        <script type="application/json" id="trend-growth-data"><?= json_encode($trendGrowth, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
                                    <?php elseif ($activeFarm === null): ?>
                                        <p class="trend-empty">Grafikleri görmek için önce <a href="#my-farms">tarla ekleyin</a>.</p>
                                    <?php else: ?>
                                        <p class="trend-empty">Henüz tarla gelişim gözlemi yok. Aşağıdaki formdan gerçek saha gözlemi ekleyin.</p>
                                    <?php endif; ?>
                                    <?php if ($activeFarm !== null): ?>
                                        <details class="observation-entry">
                                            <summary>Tarla gelişim gözlemi ekle</summary>
                                            <form method="post" class="observation-form">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="add_observation">
                                                <input type="hidden" name="farm_id" value="<?= $activeFarmId ?>">
                                                <label for="observation-date">Gözlem tarihi</label>
                                                <input id="observation-date" name="observation_date" type="date" value="<?= e($todayString) ?>" max="<?= e($todayString) ?>" required>
                                                <label for="observation-plant-health">Bitki durumu</label>
                                                <select id="observation-plant-health" name="observation_plant_health" required>
                                                    <option value="" selected disabled>Durum seçin</option>
                                                    <option value="iyi">İyi</option>
                                                    <option value="izlenmeli">İzlenmeli</option>
                                                    <option value="sorunlu">Sorun bildirildi</option>
                                                    <option value="belirsiz">Belirsiz</option>
                                                </select>
                                                <label for="observation-soil-status">Toprak durumu</label>
                                                <select id="observation-soil-status" name="observation_soil_status" required>
                                                    <option value="" selected disabled>Durum seçin</option>
                                                    <option value="iyi">İyi</option>
                                                    <option value="kuru">Kuru</option>
                                                    <option value="islak">Islak</option>
                                                    <option value="belirsiz">Belirtilmedi</option>
                                                </select>
                                                <label for="observation-moisture">Toprak nemi (%) (isteğe bağlı)</label>
                                                <input id="observation-moisture" name="observation_soil_moisture" type="number" min="0" max="100" step="0.01" placeholder="Ölçülmediyse boş bırakın">
                                                <label for="observation-note">Saha notu</label>
                                                <textarea id="observation-note" name="observation_note" maxlength="500" rows="2"></textarea>
                                                <button class="primary-button" type="submit">Gerçek gözlemi kaydet</button>
                                            </form>
                                        </details>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </article>

                        <article class="panel-card advice-panel" id="field-advice">
                            <div class="panel-heading"><div><span class="panel-eyebrow">KAYITLARINIZA GÖRE</span><h2>Akıllı bakım önerileri</h2></div><span class="panel-icon">✧</span></div>
                            <div class="advice-list">
                                <div><b>Bitki & sulama</b><p><?= $cropAdvice ?></p></div>
                                <div><b>Toprak & su</b><p><?= e($moistureAdvice) ?></p></div>
                                <div><b>Bitki gelişimi</b><p><?= $growthAdvice ?></p></div>
                                <div><b>Gübreleme</b><p><?= e($fertilizerAdvice) ?></p></div>
                                <p class="ai-disclaimer">Bu sürüm kayıtlar ve hava tahminine dayalı kural tabanlı öneriler sunar; harici yapay zekâ modeli, gerçek sensör ve sulama donanımı bağlı değildir. Teşhis veya laboratuvar önerisinin yerini tutmaz.</p>
                            </div>
                        </article>
                    </section>

                    <article class="panel-card fertilizer-panel">
                        <div class="panel-heading"><div><span class="panel-eyebrow">BESİN YÖNETİMİ</span><h2>Gübreleme geçmişi</h2></div><span class="panel-icon fertilizer-icon">✳</span></div>
                        <?php if ($activeFarm !== null): ?>
                            <details><summary>Uygulama kaydı ekle</summary>
                                <form method="post" class="fertilizer-form">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="add_fertilizer"><input type="hidden" name="farm_id" value="<?= $activeFarmId ?>">
                                    <label for="fertilizer-date">Uygulama tarihi</label><input id="fertilizer-date" name="applied_at" type="date" value="<?= e($todayString) ?>" max="<?= e($todayString) ?>" required>
                                    <label for="fertilizer-name">Ürün / uygulama</label><input id="fertilizer-name" name="fertilizer_name" type="text" maxlength="120" required>
                                    <label for="fertilizer-amount">Miktar</label><input id="fertilizer-amount" name="amount" type="text" maxlength="80">
                                    <label for="fertilizer-note">Not</label><input id="fertilizer-note" name="note" type="text" maxlength="500">
                                    <button class="secondary-button" type="submit">Kaydet</button>
                                </form>
                            </details>
                        <?php endif; ?>
                        <?php if ($fertilizerLogs === []): ?><p class="empty-inline">Henüz gübreleme geçmişi yok.</p><?php endif; ?>
                        <?php foreach ($fertilizerLogs as $log): ?><div class="fertilizer-row"><span><strong><?= e($log['fertilizer_name']) ?></strong><small><?= e(date('d.m.Y', strtotime($log['applied_at']))) ?><?= $log['note'] ? ' · ' . e($log['note']) : '' ?></small></span><b><?= e($log['amount'] ?? '—') ?></b></div><?php endforeach; ?>
                    </article>
                </div>
            </section>

            <footer class="dashboard-footer"><span>© <?= date('Y') ?> Yeşil Gelecek</span><span>Harita: Esri World Imagery · Hava: Open-Meteo</span><a href="smart-farming.php">Bakım rehberi ↗</a></footer>
        </div>
    </main>
</div>
<script>window.farmMapConfig = <?= json_encode($mapConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>;<?php if ($activeFarm !== null): ?>window.farmWeatherCity = <?= json_encode($weatherLocation, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>;<?php endif; ?></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://unpkg.com/leaflet-draw@1.0.4/dist/leaflet.draw.js"></script>
<script src="assets/js/farm-dashboard.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
