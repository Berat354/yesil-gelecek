<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function open_meteo_json(string $url): array
{
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 10,
            'ignore_errors' => true,
            'header' => "Accept: application/json\r\nUser-Agent: YesilGelecek/1.0\r\n",
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);

    $body = @file_get_contents($url, false, $context);
    $status = 0;
    foreach ($http_response_header ?? [] as $headerLine) {
        if (preg_match('~^HTTP/\S+\s+(\d{3})~', $headerLine, $matches)) {
            $status = (int) $matches[1];
        }
    }

    if ($body === false || $status < 200 || $status >= 300) {
        throw new RuntimeException('Hava durumu sağlayıcısına şu anda ulaşılamıyor.');
    }

    try {
        $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        throw new RuntimeException('Hava durumu sağlayıcısından geçerli bir yanıt alınamadı.', 0, $exception);
    }

    if (!is_array($data)) {
        throw new RuntimeException('Hava durumu sağlayıcısından geçerli bir yanıt alınamadı.');
    }

    return $data;
}

function send_weather_error(int $status, string $message): void
{
    http_response_code($status);
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    send_weather_error(405, 'Bu uç nokta yalnızca GET isteklerini kabul eder.');
    exit;
}

$city = trim(is_string($_GET['city'] ?? null) ? $_GET['city'] : '');
if ($city === '' || mb_strlen($city) > 80 || preg_match('/[\p{C}]/u', $city)) {
    send_weather_error(400, 'Lütfen geçerli bir şehir adı seçin.');
    exit;
}

try {
    $geocodingUrl = 'https://geocoding-api.open-meteo.com/v1/search?' . http_build_query([
        'name' => $city,
        'count' => 10,
        'language' => 'tr',
        'format' => 'json',
        'countryCode' => 'TR',
    ]);
    $locations = open_meteo_json($geocodingUrl);
    $location = null;
    foreach ($locations['results'] ?? [] as $result) {
        if (isset($result['latitude'], $result['longitude'], $result['name'])) {
            $location = $result;
            break;
        }
    }

    if ($location === null) {
        send_weather_error(404, 'Bu şehir için hava durumu konumu bulunamadı.');
        exit;
    }

    $forecastUrl = 'https://api.open-meteo.com/v1/forecast?' . http_build_query([
        'latitude' => $location['latitude'],
        'longitude' => $location['longitude'],
        'current' => 'temperature_2m,relative_humidity_2m,precipitation,wind_speed_10m,weather_code',
        'daily' => 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max,precipitation_sum',
        'forecast_days' => 7,
        'timezone' => 'auto',
        'temperature_unit' => 'celsius',
        'wind_speed_unit' => 'kmh',
        'precipitation_unit' => 'mm',
    ]);
    $forecast = open_meteo_json($forecastUrl);

    $currentFields = ['temperature_2m', 'relative_humidity_2m', 'precipitation', 'wind_speed_10m', 'weather_code'];
    $dailyFields = ['time', 'weather_code', 'temperature_2m_max', 'temperature_2m_min', 'precipitation_probability_max', 'precipitation_sum'];
    $hasCurrentData = isset($forecast['current']) && is_array($forecast['current']);
    foreach ($currentFields as $field) {
        $hasCurrentData = $hasCurrentData && isset($forecast['current'][$field]);
    }

    $hasDailyData = isset($forecast['daily']) && is_array($forecast['daily']);
    foreach ($dailyFields as $field) {
        $hasDailyData = $hasDailyData
            && isset($forecast['daily'][$field])
            && is_array($forecast['daily'][$field])
            && count($forecast['daily'][$field]) === 7;
    }

    if (!$hasCurrentData || !$hasDailyData) {
        throw new RuntimeException('Hava durumu sağlayıcısından 7 günlük tahmin alınamadı.');
    }

    echo json_encode([
        'location' => [
            'name' => $location['name'],
            'admin1' => $location['admin1'] ?? '',
            'country' => $location['country'] ?? 'Türkiye',
            'timezone' => $forecast['timezone'] ?? '',
        ],
        'current' => $forecast['current'],
        'daily' => $forecast['daily'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
} catch (RuntimeException $exception) {
    error_log('Open-Meteo request failed: ' . $exception->getMessage());
    send_weather_error(502, $exception->getMessage());
} catch (Throwable $exception) {
    error_log('Unexpected weather endpoint error: ' . $exception->getMessage());
    send_weather_error(502, 'Hava durumu verileri şu anda yüklenemiyor.');
}
