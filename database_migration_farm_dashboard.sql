USE yesil_gelecek;

CREATE TABLE IF NOT EXISTS farms (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  location VARCHAR(160) NOT NULL,
  area_hectares DECIMAL(10,2) NOT NULL,
  crop_type VARCHAR(100) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_farms_user_created (user_id, created_at),
  CONSTRAINT fk_farms_user
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farm_observations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  farm_id INT UNSIGNED NOT NULL,
  observation_date DATE NOT NULL,
  soil_moisture_percent DECIMAL(5,2) DEFAULT NULL,
  soil_status ENUM('iyi', 'kuru', 'islak', 'belirsiz') NOT NULL DEFAULT 'belirsiz',
  plant_health ENUM('iyi', 'izlenmeli', 'sorunlu', 'belirsiz') NOT NULL DEFAULT 'belirsiz',
  note VARCHAR(500) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_farm_observations_date (farm_id, observation_date, id),
  CONSTRAINT fk_farm_observations_farm
    FOREIGN KEY (farm_id) REFERENCES farms (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farm_irrigation_logs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  farm_id INT UNSIGNED NOT NULL,
  irrigated_at DATE NOT NULL,
  water_amount_mm DECIMAL(8,2) DEFAULT NULL,
  note VARCHAR(500) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_farm_irrigation_date (farm_id, irrigated_at, id),
  CONSTRAINT fk_farm_irrigation_farm
    FOREIGN KEY (farm_id) REFERENCES farms (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farm_fertilizer_logs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  farm_id INT UNSIGNED NOT NULL,
  applied_at DATE NOT NULL,
  fertilizer_name VARCHAR(120) NOT NULL,
  amount VARCHAR(80) DEFAULT NULL,
  note VARCHAR(500) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_farm_fertilizer_date (farm_id, applied_at, id),
  CONSTRAINT fk_farm_fertilizer_farm
    FOREIGN KEY (farm_id) REFERENCES farms (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
