USE yesil_gelecek;

CREATE TABLE IF NOT EXISTS plant_care (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug VARCHAR(50) NOT NULL,
  name VARCHAR(100) NOT NULL,
  description TEXT NOT NULL,
  watering_interval_days SMALLINT UNSIGNED NOT NULL,
  watering_info TEXT NOT NULL,
  sunlight_info TEXT NOT NULL,
  soil_info TEXT NOT NULL,
  fertilizer_info TEXT NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_plant_care_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_plants (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_token CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  plant_care_id INT UNSIGNED NOT NULL,
  nickname VARCHAR(100) DEFAULT NULL,
  planted_at DATE DEFAULT NULL,
  last_watered_at DATE DEFAULT NULL,
  next_watering_at DATE NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_user_plants_owner_next (owner_token, next_watering_at),
  CONSTRAINT fk_user_plants_care
    FOREIGN KEY (plant_care_id) REFERENCES plant_care (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS watering_logs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_plant_id INT UNSIGNED NOT NULL,
  watered_at DATE NOT NULL,
  note VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_watering_logs_plant_date (user_plant_id, watered_at),
  CONSTRAINT fk_watering_logs_plant
    FOREIGN KEY (user_plant_id) REFERENCES user_plants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO plant_care
  (slug, name, description, watering_interval_days, watering_info, sunlight_info, soil_info, fertilizer_info)
VALUES
  ('domates', 'Domates', 'Düzenli bakım ve dengeli sulamayla verimli meyve veren sıcak mevsim sebzesi.', 3, 'Toprağın üst kısmı kurumaya başladığında, yaprakları ıslatmadan kök bölgesine sulayın. Sıcak ve rüzgârlı havalarda toprağı daha sık kontrol edin.', 'Günde yaklaşık 6-8 saat doğrudan güneş alan bir yer tercih edin.', 'Organik maddece zengin, suyu iyi süzen ve hafif asidik-nötr toprakta yetişir.', 'Dikim öncesinde olgun kompost kullanın. Meyve döneminde aşırı azottan kaçınıp dengeli bir gübre programı uygulayın.'),
  ('biber', 'Biber', 'Sıcaklığı ve düzenli toprak nemini seven, saksıda ve açık alanda yetiştirilebilen sebze.', 3, 'Düzenli ve ölçülü sulayın; toprağın tamamen kurumasına veya su içinde kalmasına izin vermeyin.', 'Aydınlık, rüzgârdan korunmuş ve günde en az 6 saat güneş alan bir konum seçin.', 'Drenajı iyi, gevşek yapılı ve organik madde içeren toprak uygundur.', 'Dikimde kompost ekleyin; çiçeklenme ve meyve döneminde etiketteki doza uygun dengeli gübre kullanın.'),
  ('salatalik', 'Salatalık', 'Bol suya ve sıcak havaya ihtiyaç duyan, tırmanıcı gelişebilen bir sebze.', 2, 'Toprak nemini düzenli koruyun. Özellikle meyve döneminde kök bölgesini sabah saatlerinde sulayın.', 'Günde 6-8 saat güneş alan, hava dolaşımı iyi bir alan sağlayın.', 'Suyu tutan fakat drenajı iyi, kompostla zenginleştirilmiş toprakta yetiştirin.', 'Dikim öncesi olgun kompost kullanın; gelişme döneminde aşırı azotlu gübre vermeyin.'),
  ('bugday', 'Buğday', 'Ekim zamanı ve su ihtiyacı çeşide, bölgeye ve yağışa göre değişen temel tarla bitkisi.', 7, 'Yağış ve toprak nemini izleyin. Kardeşlenme ve başaklanma dönemlerinde su stresine karşı tarlayı kontrol edin; sulama kararını yerel koşullara göre verin.', 'Açık ve güneşli tarla koşullarında gelişir.', 'Tarla toprağını ekim öncesi analiz edin; iyi drene olan, sıkışmamış toprak tercih edin.', 'Gübre miktarını toprak analizine ve verim hedefine göre belirleyin; azotu bölerek uygulamak kayıpları azaltabilir.'),
  ('misir', 'Mısır', 'Sıcak dönemde yetişen ve özellikle çiçeklenme ile koçan oluşumunda suya duyarlı tarla bitkisi.', 4, 'Yağışla birlikte toprak nemini izleyin. Püskül çıkarma ve koçan bağlama dönemlerinde su stresinden kaçının.', 'Uzun süre güneş alan, sıcak koşulları seven bir bitkidir.', 'Derin, havalanan ve drenajı yeterli toprakta daha iyi gelişir.', 'Ekim öncesi analiz yapın; azot ve diğer besinleri bölge önerilerine ve toprak analizine göre uygulayın.'),
  ('zeytin', 'Zeytin', 'Kuraklığa dayanıklı olsa da genç fidanlar ve meyve gelişim dönemleri düzenli izleme isteyen ağaç.', 10, 'Yağışı, ağaç yaşını ve toprağın derinliğini dikkate alın. Genç fidanları ve uzun kuraklık dönemlerini yakından izleyin.', 'Tam güneş alan, ılık ve hava dolaşımı iyi bir konum uygundur.', 'Derin ve iyi drene olan toprak tercih edin; kök çevresinde su birikmesini önleyin.', 'Gübreleme zamanını toprak ve yaprak analizine göre belirleyin; gövde dibinde aşırı gübre biriktirmeyin.')
ON DUPLICATE KEY UPDATE
  name = VALUES(name),
  description = VALUES(description),
  watering_interval_days = VALUES(watering_interval_days),
  watering_info = VALUES(watering_info),
  sunlight_info = VALUES(sunlight_info),
  soil_info = VALUES(soil_info),
  fertilizer_info = VALUES(fertilizer_info);
