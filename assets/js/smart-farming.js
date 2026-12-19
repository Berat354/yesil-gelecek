document.addEventListener('DOMContentLoaded', function () {
    var careSelect = document.getElementById('plant-care-select');
    var lastWateredInput = document.getElementById('last-watered-at');
    var nextWateringInput = document.getElementById('next-watering-at');

    function updateNextWatering() {
        if (!careSelect || !nextWateringInput) {
            return;
        }

        var interval = Number(careSelect.options[careSelect.selectedIndex].dataset.interval);
        var start = lastWateredInput && lastWateredInput.value
            ? new Date(lastWateredInput.value + 'T12:00:00')
            : new Date();

        if (!Number.isFinite(interval) || Number.isNaN(start.getTime())) {
            return;
        }

        start.setDate(start.getDate() + interval);
        nextWateringInput.value = [
            start.getFullYear(),
            String(start.getMonth() + 1).padStart(2, '0'),
            String(start.getDate()).padStart(2, '0')
        ].join('-');
    }

    if (careSelect) {
        careSelect.addEventListener('change', updateNextWatering);
    }
    if (lastWateredInput) {
        lastWateredInput.addEventListener('change', updateNextWatering);
    }

    document.querySelectorAll('[data-select-plant]').forEach(function (link) {
        link.addEventListener('click', function () {
            if (!careSelect) {
                return;
            }
            careSelect.value = link.dataset.selectPlant;
            updateNextWatering();
            careSelect.focus({ preventScroll: true });
        });
    });

    var careFilter = document.getElementById('care-plant-select');
    if (careFilter) {
        careFilter.addEventListener('change', function () {
            document.querySelectorAll('[data-care-slug]').forEach(function (card) {
                card.hidden = careFilter.value !== 'all' && careFilter.value !== card.dataset.careSlug;
            });
        });
    }

    var weatherForm = document.getElementById('weather-form');
    var weatherCity = document.getElementById('weather-city');
    var weatherResults = document.getElementById('weather-results');
    if (!weatherForm || !weatherCity || !weatherResults) {
        return;
    }

    function weatherDescription(code) {
        var descriptions = {
            0: 'Açık', 1: 'Çoğunlukla açık', 2: 'Parçalı bulutlu', 3: 'Kapalı',
            45: 'Sisli', 48: 'Kırağılı sis',
            51: 'Hafif çisenti', 53: 'Çisenti', 55: 'Yoğun çisenti',
            56: 'Hafif donan çisenti', 57: 'Yoğun donan çisenti',
            61: 'Hafif yağmur', 63: 'Yağmur', 65: 'Kuvvetli yağmur',
            66: 'Hafif donan yağmur', 67: 'Kuvvetli donan yağmur',
            71: 'Hafif kar', 73: 'Kar', 75: 'Kuvvetli kar', 77: 'Kar taneleri',
            80: 'Hafif sağanak', 81: 'Sağanak', 82: 'Kuvvetli sağanak',
            85: 'Hafif kar sağanağı', 86: 'Kuvvetli kar sağanağı',
            95: 'Gök gürültülü fırtına', 96: 'Dolu ihtimalli fırtına', 99: 'Kuvvetli dolulu fırtına'
        };
        return Object.prototype.hasOwnProperty.call(descriptions, code) ? descriptions[code] : 'Durum bilgisi yok';
    }

    function weatherIcon(code) {
        if (code === 0 || code === 1) return '☀';
        if (code === 2 || code === 3) return '☁';
        if (code === 45 || code === 48) return '≋';
        if (code >= 95) return '⚡';
        if (code >= 51 && code <= 67 || code >= 80 && code <= 82) return '☂';
        if (code >= 71 && code <= 77 || code === 85 || code === 86) return '❄';
        return '◌';
    }

    function addElement(parent, tag, className, text) {
        var element = document.createElement(tag);
        if (className) {
            element.className = className;
        }
        if (text !== undefined) {
            element.textContent = text;
        }
        parent.appendChild(element);
        return element;
    }

    function formatNumber(value, suffix) {
        var number = Number(value);
        return Number.isFinite(number) ? number.toLocaleString('tr-TR', { maximumFractionDigits: 1 }) + suffix : '—';
    }

    function formatForecastDate(value) {
        var date = new Date(value + 'T12:00:00');
        return Number.isNaN(date.getTime())
            ? value
            : new Intl.DateTimeFormat('tr-TR', { weekday: 'short', day: 'numeric', month: 'short' }).format(date);
    }

    function renderWeather(data) {
        weatherResults.replaceChildren();
        weatherResults.setAttribute('aria-busy', 'false');

        var heading = addElement(weatherResults, 'div', 'weather-current-heading');
        var locationName = data.location.name;
        if (data.location.admin1 && data.location.admin1.toLocaleLowerCase('tr-TR') !== locationName.toLocaleLowerCase('tr-TR')) {
            locationName += ', ' + data.location.admin1;
        }
        addElement(heading, 'div', 'weather-location', locationName);
        addElement(heading, 'div', 'weather-updated', 'Güncel hava verisi · ' + (data.location.timezone || 'yerel saat'));

        var current = document.createElement('div');
        current.className = 'weather-current-grid';
        weatherResults.appendChild(current);

        var condition = addElement(current, 'article', 'weather-current-card weather-condition-card');
        addElement(condition, 'span', 'weather-current-icon', weatherIcon(Number(data.current.weather_code)));
        addElement(condition, 'strong', 'weather-current-temperature', formatNumber(data.current.temperature_2m, '°C'));
        addElement(condition, 'span', 'weather-current-label', weatherDescription(Number(data.current.weather_code)));
        [
            ['Nem', formatNumber(data.current.relative_humidity_2m, '%'), '◌'],
            ['Yağış', formatNumber(data.current.precipitation, ' mm'), '☂'],
            ['Rüzgâr', formatNumber(data.current.wind_speed_10m, ' km/sa'), '↗']
        ].forEach(function (metric) {
            var card = addElement(current, 'article', 'weather-current-card');
            addElement(card, 'span', 'weather-metric-icon', metric[2]);
            addElement(card, 'span', 'weather-current-label', metric[0]);
            addElement(card, 'strong', 'weather-metric-value', metric[1]);
        });

        var daily = data.daily;
        var rainyDay = daily.precipitation_probability_max.findIndex(function (probability, index) {
            return Number(probability) >= 60 || Number(daily.precipitation_sum[index]) >= 2;
        });
        var warmDay = daily.temperature_2m_max.findIndex(function (temperature) {
            return Number(temperature) >= 32;
        });
        var advisory = addElement(weatherResults, 'div', 'weather-advisory ' + (rainyDay !== -1 ? 'weather-advisory-rain' : ''));
        if (rainyDay !== -1) {
            addElement(advisory, 'span', 'advisory-icon', '☂');
            addElement(advisory, 'p', '', formatForecastDate(daily.time[rainyDay]) + ' günü yağış olasılığı %' + formatNumber(daily.precipitation_probability_max[rainyDay], '') + ' (tahmini ' + formatNumber(daily.precipitation_sum[rainyDay], ' mm').trim() + '). Sulamadan önce toprağı ve yerel yağışı kontrol edin.');
        } else if (warmDay !== -1) {
            addElement(advisory, 'span', 'advisory-icon', '☀');
            addElement(advisory, 'p', '', formatForecastDate(daily.time[warmDay]) + ' günü sıcaklık 32°C veya üzerine çıkabilir. Öğle saatlerinde sulamadan kaçının; toprağın nemini izleyin.');
        } else {
            addElement(advisory, 'span', 'advisory-icon', '✳');
            addElement(advisory, 'p', '', 'Tahminde belirgin yağış veya aşırı sıcak sinyali yok. Sulama kararını bitkinin ve toprağın gerçek durumuna göre verin.');
        }

        addElement(weatherResults, 'h3', 'forecast-heading', '7 günlük tahmin');
        var forecast = addElement(weatherResults, 'div', 'forecast-grid');
        daily.time.forEach(function (date, index) {
            var day = addElement(forecast, 'article', 'forecast-card');
            addElement(day, 'span', 'forecast-date', formatForecastDate(date));
            addElement(day, 'span', 'forecast-icon', weatherIcon(Number(daily.weather_code[index])));
            addElement(day, 'span', 'forecast-condition', weatherDescription(Number(daily.weather_code[index])));
            addElement(day, 'strong', 'forecast-temperature', formatNumber(daily.temperature_2m_max[index], '°') + ' / ' + formatNumber(daily.temperature_2m_min[index], '°'));
            addElement(day, 'span', 'forecast-rain', 'Yağış %' + formatNumber(daily.precipitation_probability_max[index], '') + ' · ' + formatNumber(daily.precipitation_sum[index], ' mm').trim());
        });
    }

    async function loadWeather(event) {
        if (event) {
            event.preventDefault();
        }
        weatherResults.replaceChildren();
        weatherResults.setAttribute('aria-busy', 'true');
        var loading = addElement(weatherResults, 'div', 'weather-loading');
        addElement(loading, 'span', 'weather-spinner');
        loading.appendChild(document.createTextNode('Open-Meteo’dan güncel hava durumu alınıyor…'));

        try {
            var response = await fetch('api/weather.php?city=' + encodeURIComponent(weatherCity.value), {
                headers: { Accept: 'application/json' }
            });
            var data = await response.json();
            if (!response.ok) {
                throw new Error(data.error || 'Hava durumu alınamadı. Lütfen tekrar deneyin.');
            }
            if (!data.current || !data.daily || !Array.isArray(data.daily.time) || data.daily.time.length !== 7) {
                throw new Error('Hava sağlayıcısından eksiksiz 7 günlük tahmin alınamadı.');
            }
            renderWeather(data);
        } catch (error) {
            weatherResults.replaceChildren();
            weatherResults.setAttribute('aria-busy', 'false');
            addElement(weatherResults, 'div', 'weather-error', error.message || 'Hava durumu verileri yüklenemedi. İnternet bağlantınızı kontrol edip tekrar deneyin.');
        }
    }

    weatherForm.addEventListener('submit', loadWeather);
    loadWeather();
});
