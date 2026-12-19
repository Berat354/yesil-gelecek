document.addEventListener('DOMContentLoaded', function () {
    var farmSelector = document.getElementById('farm-selector');
    if (farmSelector) {
        farmSelector.addEventListener('change', function () {
            window.location.href = 'farm-dashboard.php?farm=' + encodeURIComponent(farmSelector.value);
        });
    }

    var mapElement = document.getElementById('farm-map');
    var config = window.farmMapConfig;
    if (mapElement && window.L && config) {
        initializeMap(mapElement, config);
    } else if (mapElement) {
        mapElement.className = 'map-fallback';
        mapElement.textContent = 'Uydu haritası yüklenemedi. İnternet bağlantısını kontrol edin; kaydedilmiş tarla verileriniz etkilenmedi.';
    }

    function initializeMap(element, mapConfig) {
        var map = L.map(element, { zoomControl: true, scrollWheelZoom: true }).setView(mapConfig.center, mapConfig.zoom);
        var imagery = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
            maxZoom: 19,
            attribution: 'Tiles © Esri — Source: Esri, Maxar, Earthstar Geographics, and the GIS User Community'
        });
        imagery.on('tileerror', function () {
            var notice = document.getElementById('map-notice');
            if (notice) notice.textContent = 'Uydu görüntüleri yüklenemedi. İnternet bağlantısını kontrol edin; kaydedilmiş tarla verileriniz korunuyor.';
        });
        imagery.addTo(map);

        var centerMarker = null;
        var demoMarker = null;
        var demoLayers = [];
        var centerLatitude = document.getElementById('center-lat');
        var centerLongitude = document.getElementById('center-lng');
        var zoomInput = document.getElementById('zoom-level');
        var saveCenterButton = document.getElementById('save-center-button');
        var selectedCoordinates = document.getElementById('selected-coordinates');
        var mapNotice = document.getElementById('map-notice');
        var mapCenterForm = document.getElementById('map-center-form');

        function setCenterSelection(latlng, saved) {
            if (!centerLatitude || !centerLongitude || !zoomInput) return;
            centerLatitude.value = latlng.lat.toFixed(7);
            centerLongitude.value = latlng.lng.toFixed(7);
            zoomInput.value = String(map.getZoom());
            if (!centerMarker) {
                centerMarker = L.marker(latlng, { draggable: true }).addTo(map);
                centerMarker.on('dragend', function (event) {
                    setCenterSelection(event.target.getLatLng(), false);
                });
            } else {
                centerMarker.setLatLng(latlng);
            }
            if (selectedCoordinates) {
                selectedCoordinates.textContent = latlng.lat.toFixed(5) + ', ' + latlng.lng.toFixed(5)
                    + (saved ? ' · kayıtlı merkez' : ' · kaydetmek için onaylayın');
            }
            if (saveCenterButton) saveCenterButton.disabled = false;
        }

        if (mapConfig.hasRealCenter) {
            setCenterSelection(L.latLng(mapConfig.center[0], mapConfig.center[1]), true);
        } else {
            var demoCenter = L.latLng(mapConfig.center[0], mapConfig.center[1]);
            demoMarker = L.marker(demoCenter, { opacity: 0.75 }).addTo(map)
                .bindPopup('DEMO merkez · Gerçek tarla koordinatı kaydedilmedi.');
            var demoPolygons = [
                [[39.0020, 34.9960], [39.0044, 34.9965], [39.0041, 35.0010], [39.0018, 35.0007]],
                [[38.9977, 35.0010], [38.9997, 35.0014], [38.9994, 35.0050], [38.9974, 35.0047]]
            ];
            demoPolygons.forEach(function (points, index) {
                var demoLayer = L.polygon(points, {
                    color: index === 0 ? '#5b9c68' : '#dbab53',
                    fillColor: index === 0 ? '#5b9c68' : '#dbab53',
                    fillOpacity: 0.38,
                    weight: 2,
                    dashArray: '5 4',
                    interactive: false
                }).addTo(map);
                demoLayers.push(demoLayer);
            });
        }

        map.on('click', function (event) {
            if (!mapCenterForm || drawingBlock) return;
            if (demoMarker) {
                map.removeLayer(demoMarker);
                demoMarker = null;
            }
            demoLayers.forEach(function (layer) { map.removeLayer(layer); });
            demoLayers = [];
            setCenterSelection(event.latlng, false);
            if (mapNotice) {
                mapNotice.textContent = 'Haritada seçilen koordinatı konum olarak kaydedin. Blokları çizmeden önce gerçek tarla konumunuzu onaylayın.';
            }
        });
        map.on('zoomend', function () {
            if (zoomInput) zoomInput.value = String(map.getZoom());
        });
        if (mapCenterForm) {
            mapCenterForm.addEventListener('submit', function (event) {
                if (!centerLatitude.value || !centerLongitude.value) {
                    event.preventDefault();
                    if (selectedCoordinates) selectedCoordinates.textContent = 'Önce uydu haritasında tarla konumunu seçin.';
                }
                if (zoomInput) zoomInput.value = String(map.getZoom());
            });
        }

        mapConfig.blocks.forEach(function (block) {
            L.geoJSON(block.geometry, {
                style: {
                    color: block.color,
                    fillColor: block.color,
                    fillOpacity: 0.42,
                    weight: 2
                }
            }).addTo(map).bindPopup(
                '<strong>' + escapeHtml(block.name) + '</strong><br>' + escapeHtml(block.crop)
            );
        });

        window.setTimeout(function () { map.invalidateSize(); }, 120);
        if (!mapConfig.hasRealCenter) return;
        var drawControl = new L.Control.Draw({
            position: 'topleft',
            draw: {
                polyline: false,
                polygon: { allowIntersection: false, showArea: true, shapeOptions: { color: '#5e9b62', weight: 2 } },
                rectangle: false,
                circle: false,
                circlemarker: false,
                marker: false
            },
            edit: false
        });
        map.addControl(drawControl);
        var draftLayer = null;
        var drawingBlock = false;
        var geometryInput = document.getElementById('geometry-json');
        var saveBlockButton = document.getElementById('save-block-button');
        var blockColor = document.querySelector('[name="block_color"]');
        var saveBlockForm = document.getElementById('save-block-form');
        var blockName = document.querySelector('[name="block_name"]');

        map.on(L.Draw.Event.CREATED, function (event) {
            drawingBlock = false;
            if (draftLayer) map.removeLayer(draftLayer);
            draftLayer = event.layer;
            if (blockColor) draftLayer.setStyle({ color: blockColor.value, fillColor: blockColor.value });
            draftLayer.addTo(map);
            if (geometryInput) geometryInput.value = JSON.stringify(draftLayer.toGeoJSON().geometry);
            if (saveBlockButton) saveBlockButton.disabled = false;
            if (blockName && !blockName.value) blockName.value = 'Yeni tarla bloğu';
        });
        map.on(L.Draw.Event.DRAWSTART, function () { drawingBlock = true; });
        map.on(L.Draw.Event.DRAWSTOP, function () { drawingBlock = false; });
        if (blockColor) {
            blockColor.addEventListener('change', function () {
                if (draftLayer) draftLayer.setStyle({ color: blockColor.value, fillColor: blockColor.value });
            });
        }
        if (saveBlockForm) {
            saveBlockForm.addEventListener('submit', function (event) {
                if (!geometryInput || !geometryInput.value) {
                    event.preventDefault();
                    if (mapNotice) mapNotice.textContent = 'Önce haritadaki çokgen aracını seçip blok sınırını çizin.';
                }
            });
        }

    }

    function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, function (character) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            }[character];
        });
    }

    var modeSelect = document.getElementById('irrigation-mode');
    var scheduleTime = document.getElementById('schedule-time');
    var modeNote = document.getElementById('mode-note');
    var startButton = document.querySelector('.start-button');
    var settingsForm = document.getElementById('irrigation-settings-form');
    function updateMode() {
        if (!modeSelect) return;
        var mode = modeSelect.value;
        if (scheduleTime) scheduleTime.required = mode === 'scheduled';
        if (startButton) startButton.disabled = mode === 'scheduled';
        if (!modeNote) return;
        if (mode === 'scheduled') {
            modeNote.textContent = 'Zamanlanmış mod: ayarları kaydedin ve takvime plan ekleyin. Otomatik sulama veya donanım komutu çalışmaz.';
        } else if (mode === 'sensor') {
            modeNote.textContent = 'Sensör modu demo: sensör bağlantısı yoktur. Başlat düğmesi yalnızca kayıt oluşturur.';
        } else {
            modeNote.textContent = 'Manuel mod: başlat düğmesi yalnızca güvenli demo kaydı oluşturur.';
        }
    }
    if (modeSelect) modeSelect.addEventListener('change', updateMode);
    if (settingsForm) settingsForm.addEventListener('submit', updateMode);
    updateMode();

    var weatherResults = document.getElementById('weather-results');
    var weatherRefresh = document.getElementById('weather-refresh');
    var weatherAdvisory = document.getElementById('weather-advisory');
    var weatherCity = window.farmWeatherCity;
    function weatherText(code) {
        var labels = {
            0: 'Açık', 1: 'Çoğunlukla açık', 2: 'Parçalı bulutlu', 3: 'Kapalı',
            45: 'Sisli', 48: 'Kırağılı sis', 51: 'Hafif çisenti', 53: 'Çisenti', 55: 'Yoğun çisenti',
            61: 'Hafif yağmur', 63: 'Yağmur', 65: 'Kuvvetli yağmur', 71: 'Hafif kar', 73: 'Kar',
            75: 'Kuvvetli kar', 80: 'Hafif sağanak', 81: 'Sağanak', 82: 'Kuvvetli sağanak',
            95: 'Gök gürültülü fırtına', 96: 'Dolu ihtimalli fırtına', 99: 'Kuvvetli dolulu fırtına'
        };
        return Object.prototype.hasOwnProperty.call(labels, code) ? labels[code] : 'Durum bilgisi yok';
    }
    function format(value, unit) {
        var number = Number(value);
        return Number.isFinite(number) ? number.toLocaleString('tr-TR', { maximumFractionDigits: 1 }) + unit : '—';
    }
    function renderWeatherMetric(parent, label, value) {
        var cell = document.createElement('div');
        parent.appendChild(cell);
        var title = document.createElement('small');
        title.textContent = label;
        var content = document.createElement('strong');
        content.textContent = value;
        cell.appendChild(title);
        cell.appendChild(content);
    }
    async function loadWeather() {
        if (!weatherResults || !weatherCity) return;
        weatherResults.setAttribute('aria-busy', 'true');
        weatherResults.replaceChildren();
        var loading = document.createElement('div');
        loading.className = 'weather-loading';
        loading.textContent = 'Open-Meteo’dan güncel tahmin alınıyor…';
        weatherResults.appendChild(loading);
        try {
            var response = await fetch('api/weather.php?city=' + encodeURIComponent(weatherCity), {
                headers: { Accept: 'application/json' }
            });
            var data = await response.json();
            if (!response.ok) throw new Error(data.error || 'Hava tahmini alınamadı.');
            if (!data.current || !data.daily || !Array.isArray(data.daily.time)) {
                throw new Error('Hava sağlayıcısından eksik tahmin alındı.');
            }
            weatherResults.replaceChildren();
            weatherResults.setAttribute('aria-busy', 'false');
            var grid = document.createElement('div');
            grid.className = 'weather-data';
            weatherResults.appendChild(grid);
            var condition = document.createElement('div');
            condition.className = 'weather-condition-value';
            condition.textContent = weatherText(Number(data.current.weather_code));
            grid.appendChild(condition);
            renderWeatherMetric(grid, 'Hava °C', format(data.current.temperature_2m, '°'));
            renderWeatherMetric(grid, 'Bağıl nem', format(data.current.relative_humidity_2m, '%'));
            renderWeatherMetric(grid, 'Rüzgâr', format(data.current.wind_speed_10m, ' km/sa'));
            renderWeatherMetric(grid, 'Yağış', format(data.current.precipitation, ' mm'));
            var rainIndex = data.daily.precipitation_probability_max.findIndex(function (probability, index) {
                return Number(probability) >= 60 || Number(data.daily.precipitation_sum[index]) >= 2;
            });
            if (weatherAdvisory) {
                weatherAdvisory.textContent = rainIndex >= 0
                    ? data.daily.time[rainIndex] + ' tarihinde yağış ihtimali yüksek; sulama kararından önce saha toprağını ve gerçek yağışı kontrol edin.'
                    : 'Yakın tahminde belirgin yağış görünmüyor; yine de sulamadan önce tarla toprağını gözlemleyin.';
            }
            weatherResults.setAttribute('aria-busy', 'false');
        } catch (error) {
            weatherResults.replaceChildren();
            weatherResults.setAttribute('aria-busy', 'false');
            var message = document.createElement('div');
            message.className = 'weather-error';
            message.textContent = error.message || 'Hava durumu alınamadı. Konum adını kontrol edip tekrar deneyin.';
            weatherResults.appendChild(message);
        }
    }
    if (weatherRefresh) weatherRefresh.addEventListener('click', loadWeather);
    if (weatherResults) loadWeather();

    function drawTrend(canvasId, dataId, color, type, fixedMax) {
        var canvas = document.getElementById(canvasId);
        var dataNode = document.getElementById(dataId);
        if (!canvas || !dataNode) return;
        var rows;
        try {
            rows = JSON.parse(dataNode.textContent);
        } catch (error) {
            canvas.setAttribute('aria-label', 'Grafik verileri okunamadı.');
            return;
        }
        var values = rows.map(function (row) { return row.value === null ? null : Number(row.value); })
            .filter(function (value) { return Number.isFinite(value); });
        if (values.length === 0) return;

        function render() {
            var width = canvas.clientWidth;
            var height = canvas.clientHeight;
            if (width < 2 || height < 2) return;
            var ratio = window.devicePixelRatio || 1;
            canvas.width = width * ratio;
            canvas.height = height * ratio;
            var context = canvas.getContext('2d');
            context.scale(ratio, ratio);
            context.clearRect(0, 0, width, height);
            var padding = { top: 5, right: 7, bottom: 17, left: 24 };
            var plotWidth = width - padding.left - padding.right;
            var plotHeight = height - padding.top - padding.bottom;
            var maximum = fixedMax || Math.max(1, Math.ceil(Math.max.apply(null, values) / 10) * 10);
            context.font = '7px DM Sans, sans-serif';
            context.fillStyle = '#98a198';
            context.strokeStyle = '#e9eee8';
            for (var tick = 0; tick <= 2; tick++) {
                var y = padding.top + plotHeight * tick / 2;
                context.beginPath();
                context.moveTo(padding.left, y);
                context.lineTo(width - padding.right, y);
                context.stroke();
                context.fillText(String(Math.round(maximum * (1 - tick / 2))), 1, y + 3);
            }
            if (type === 'bar') {
                var slot = plotWidth / rows.length;
                rows.forEach(function (row, index) {
                    var value = row.value === null ? null : Number(row.value);
                    if (!Number.isFinite(value)) return;
                    var barHeight = plotHeight * value / maximum;
                    context.fillStyle = color;
                    context.fillRect(padding.left + index * slot + slot * .18, padding.top + plotHeight - barHeight, Math.max(2, slot * .64), barHeight);
                });
            } else {
                context.beginPath();
                context.strokeStyle = color;
                context.lineWidth = 2;
                var connected = false;
                rows.forEach(function (row, index) {
                    var value = row.value === null ? null : Number(row.value);
                    if (!Number.isFinite(value)) { connected = false; return; }
                    var x = padding.left + (rows.length === 1 ? plotWidth / 2 : plotWidth * index / (rows.length - 1));
                    var y = padding.top + plotHeight * (1 - value / maximum);
                    if (connected) context.lineTo(x, y); else context.moveTo(x, y);
                    connected = true;
                });
                context.stroke();
            }
            context.fillStyle = '#98a198';
            var firstDate = rows[0] && rows[0].date;
            var lastDate = rows[rows.length - 1] && rows[rows.length - 1].date;
            if (firstDate) context.fillText(firstDate.slice(5, 10).replace('-', '.'), padding.left, height - 3);
            if (lastDate) {
                var lastLabel = lastDate.slice(5, 10).replace('-', '.');
                context.fillText(lastLabel, width - padding.right - context.measureText(lastLabel).width, height - 3);
            }
        }
        render();
        window.addEventListener('resize', render);
    }

    drawTrend('trend-moisture', 'trend-moisture-data', '#638e65', 'line', 100);
    drawTrend('trend-irrigation', 'trend-irrigation-data', '#b2924e', 'bar');
    drawTrend('trend-irrigation-liters', 'trend-irrigation-liters-data', '#7b9b70', 'bar');

    function drawGrowthTrend(canvasId, dataId) {
        var canvas = document.getElementById(canvasId);
        var dataNode = document.getElementById(dataId);
        if (!canvas || !dataNode) return;

        var rows;
        try {
            rows = JSON.parse(dataNode.textContent);
        } catch (error) {
            canvas.setAttribute('aria-label', 'Tarla gözlem verileri okunamadı.');
            return;
        }

        var statusLabels = {
            iyi: 'İyi',
            izlenmeli: 'İzlenmeli',
            sorunlu: 'Sorunlu',
            belirsiz: 'Belirsiz'
        };
        var statusColors = {
            iyi: '#638e65',
            izlenmeli: '#b2924e',
            sorunlu: '#b86b5f',
            belirsiz: '#929b93'
        };
        var statuses = ['iyi', 'izlenmeli', 'sorunlu', 'belirsiz'];
        var validRows = rows.filter(function (row) {
            return statusLabels[row.status] && /^\d{4}-\d{2}-\d{2}$/.test(row.date);
        });
        if (validRows.length === 0) return;

        function render() {
            var width = canvas.clientWidth;
            var height = canvas.clientHeight;
            if (width < 2 || height < 2) return;

            var ratio = window.devicePixelRatio || 1;
            canvas.width = width * ratio;
            canvas.height = height * ratio;
            var context = canvas.getContext('2d');
            if (!context) return;
            context.scale(ratio, ratio);

            var padding = { top: 8, right: 7, bottom: 18, left: 67 };
            var plotWidth = width - padding.left - padding.right;
            var plotHeight = height - padding.top - padding.bottom;
            if (plotWidth < 20 || plotHeight < 20) return;
            var dayCounts = {};
            var dayPositions = {};
            validRows.forEach(function (row) {
                dayCounts[row.date] = (dayCounts[row.date] || 0) + 1;
            });

            context.clearRect(0, 0, width, height);
            context.font = '7px DM Sans, sans-serif';
            context.textBaseline = 'middle';
            statuses.forEach(function (status, index) {
                var y = padding.top + plotHeight * (index + .5) / statuses.length;
                context.strokeStyle = '#e9eee8';
                context.beginPath();
                context.moveTo(padding.left, y);
                context.lineTo(width - padding.right, y);
                context.stroke();
                context.fillStyle = '#77847a';
                context.fillText(statusLabels[status], 1, y);
            });

            var startTime = Date.parse(validRows[0].date + 'T12:00:00');
            var endTime = Date.parse(validRows[validRows.length - 1].date + 'T12:00:00');
            validRows.forEach(function (row) {
                var statusIndex = statuses.indexOf(row.status);
                if (statusIndex < 0) return;
                var dateTime = Date.parse(row.date + 'T12:00:00');
                var x = endTime === startTime
                    ? padding.left + plotWidth / 2
                    : padding.left + plotWidth * (dateTime - startTime) / (endTime - startTime);
                var position = dayPositions[row.date] || 0;
                dayPositions[row.date] = position + 1;
                x += (position - (dayCounts[row.date] - 1) / 2) * 5;
                var y = padding.top + plotHeight * (statusIndex + .5) / statuses.length;
                context.beginPath();
                context.fillStyle = statusColors[row.status];
                context.arc(x, y, 3.5, 0, Math.PI * 2);
                context.fill();
            });

            context.fillStyle = '#98a198';
            context.textBaseline = 'alphabetic';
            var firstDate = validRows[0].date.slice(5, 10).replace('-', '.');
            var lastDate = validRows[validRows.length - 1].date.slice(5, 10).replace('-', '.');
            context.fillText(firstDate, padding.left, height - 3);
            context.fillText(lastDate, width - padding.right - context.measureText(lastDate).width, height - 3);
        }

        render();
        window.addEventListener('resize', render);
    }

    drawGrowthTrend('trend-growth', 'trend-growth-data');
});
