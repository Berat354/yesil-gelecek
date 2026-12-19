USE yesil_gelecek;

CREATE TABLE IF NOT EXISTS farm_map_settings (
  farm_id INT UNSIGNED NOT NULL,
  center_lat DECIMAL(10,7) NOT NULL,
  center_lng DECIMAL(10,7) NOT NULL,
  zoom_level TINYINT UNSIGNED NOT NULL DEFAULT 15,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (farm_id),
  CONSTRAINT fk_farm_map_settings_farm
    FOREIGN KEY (farm_id) REFERENCES farms (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farm_blocks (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  farm_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  crop_type VARCHAR(100) NOT NULL,
  area_hectares DECIMAL(10,2) DEFAULT NULL,
  color CHAR(7) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '#5E9B62',
  geometry_json LONGTEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_farm_blocks_farm (farm_id, id),
  CONSTRAINT fk_farm_blocks_farm
    FOREIGN KEY (farm_id) REFERENCES farms (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farm_analyses (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  farm_id INT UNSIGNED NOT NULL,
  measured_at DATETIME NOT NULL,
  soil_moisture_percent DECIMAL(5,2) DEFAULT NULL,
  soil_temperature_c DECIMAL(5,2) DEFAULT NULL,
  air_temperature_c DECIMAL(5,2) DEFAULT NULL,
  air_humidity_percent DECIMAL(5,2) DEFAULT NULL,
  soil_ph DECIMAL(4,2) DEFAULT NULL,
  nitrogen_mg_kg DECIMAL(8,2) DEFAULT NULL,
  phosphorus_mg_kg DECIMAL(8,2) DEFAULT NULL,
  potassium_mg_kg DECIMAL(8,2) DEFAULT NULL,
  data_source ENUM('manual', 'sample') NOT NULL DEFAULT 'manual',
  note VARCHAR(500) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_farm_analyses_date (farm_id, measured_at, id),
  CONSTRAINT fk_farm_analyses_farm
    FOREIGN KEY (farm_id) REFERENCES farms (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farm_irrigation_settings (
  farm_id INT UNSIGNED NOT NULL,
  mode ENUM('manual', 'scheduled', 'sensor') NOT NULL DEFAULT 'manual',
  schedule_time TIME DEFAULT NULL,
  duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 20,
  water_volume_liters DECIMAL(10,2) DEFAULT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 0,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (farm_id),
  CONSTRAINT fk_farm_irrigation_settings_farm
    FOREIGN KEY (farm_id) REFERENCES farms (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS farm_irrigation_runs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  farm_id INT UNSIGNED NOT NULL,
  mode ENUM('manual', 'scheduled', 'sensor') NOT NULL,
  run_type ENUM('manual_record', 'safe_demo', 'schedule_plan', 'sensor_demo') NOT NULL,
  starts_at DATETIME NOT NULL,
  duration_minutes SMALLINT UNSIGNED NOT NULL,
  water_volume_liters DECIMAL(10,2) DEFAULT NULL,
  status ENUM('recorded', 'planned', 'demo') NOT NULL,
  note VARCHAR(500) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_farm_irrigation_runs_start (farm_id, starts_at, id),
  CONSTRAINT fk_farm_irrigation_runs_farm
    FOREIGN KEY (farm_id) REFERENCES farms (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE farm_irrigation_runs
  MODIFY COLUMN run_type ENUM('manual_record', 'safe_demo', 'schedule_plan', 'sensor_demo') NOT NULL;
