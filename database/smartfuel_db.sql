CREATE DATABASE IF NOT EXISTS smartfuelguard
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
  
USE smartfuelguard;

CREATE TABLE IF NOT EXISTS sites (
  site_id      VARCHAR(20)  NOT NULL,
  site_name    VARCHAR(100) NOT NULL,
  location     VARCHAR(150),
  contact      VARCHAR(100),
  created_at   TIMESTAMP    DEFAULT  CURRENT_TIMESTAMP,
  PRIMARY KEY  (site_id)
);


CREATE TABLE IF NOT EXISTS tanks (
tank_id       VARCHAR(20)   NOT NULL,
site_id       VARCHAR(20)   NOT NULL,
tank_name     VARCHAR(100),
fuel_type     VARCHAR(50)    DEFAULT 'Diesel',
capacity_L    FLOAT         COMMENT 'Total capacity in litres',
is_active     TINYINT(1)    DEFAULT 1,
created_at    TIMESTAMP     DEFAULT  CURRENT_TIMESTAMP,
PRIMARY KEY (tank_id),
FOREIGN KEY  (site_id)  REFERENCES sites(site_id) ON DELETE CASCADE
);


CREATE TABLE IF NOT EXISTS thresholds (
id      INT         AUTO_INCREMENT   PRIMARY KEY,
profile_name  VARCHAR(50)   DEFAULT  'default' ,
min_density    FLOAT        DEFAULT 820    COMMENT 'kg/m³   - normal diesel density',
max_density    FLOAT        DEFAULT 860    COMMENT 'kg/m³   - normal diesel density',
max_temperature    FLOAT        DEFAULT 50    COMMENT '°C  - above this = high temp alert',
min_level    FLOAT        DEFAULT 15    COMMENT '%  - below this = low fuel alert',
empty_level    FLOAT        DEFAULT 2    COMMENT '%  - below this = empty tank alert',
max_water    FLOAT        DEFAULT 0.5    COMMENT '%  - above this = water contamination',
max_contaminant    FLOAT        DEFAULT 1.0    COMMENT '%  - above this = water contaminant',
created_at      TIMESTAMP    DEFAULT  CURRENT_TIMESTAMP
);


CREATE TABLE IF NOT EXISTS users (
user_id     INT      AUTO_INCREMENT  PRIMARY KEY,
fullname    VARCHAR(100)    NOT NULL,
email       VARCHAR(100)    NOT NULL UNIQUE,
password    VARCHAR(255)    NOT NULL COMMENT 'bcrypt-hased password',
role        ENUM('admin', 'operator', 'viewer')   DEFAULT  'operator',
is_active   TINYINT(1)      DEFAULT 1,
ast_login   TIMESTAMP      NULL,
created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
);


CREATE TABLE IF NOT EXISTS iot (
SN     INT      AUTO_INCREMENT   PRIMARY KEY,
tank_id         VARCHAR(20)   NOT NULL,
type        VARCHAR(50)    DEFAULT 'Diesel'  COMMENT 'Fuel type reported by sensor',
density     FLOAT      COMMENT 'kg/m³',
temperature   FLOAT     COMMENT '°C',
level        FLOAT      COMMENT '% of tank capacity',
water     FLOAT       COMMENT '% of water content',
contaminant    FLOAT    COMMENT '% contaminant level',
status      VARCHAR(50)   COMMENT 'Computed Status:Normal, Contaminated, Low fuel etc',
created_at    TIMESTAMP    DEFAULT  CURRENT_TIMESTAMP,
FOREIGN KEY  (tank_id)  REFERENCES  tanks(tank_id) ON DELETE CASCADE,
INDEX    idx_tank_time  (tank_id, created_at)
);



CREATE TABLE IF NOT EXISTS alerts(
alert_id    INT     AUTO_INCREMENT  PRIMARY KEY,
tank_id     VARCHAR(20)   NOT NULL,
alert_type  VARCHAR(100)  NOT NULL COMMENT 'e.g  LOW_FUEL| EMPTY_TANK| WATER_CONTAMINANT|HIGH_TEMPERATURE| SUSPICIOUS_DENSITY',
alert_message  TEXT,
alert_level    ENUM('Normal', 'Warning', 'Critical', 'Emergency')   DEFAULT 'Warning',
is_resolved    TINYINT(1)  DEFAULT 0,
resolved_by    INT     NULL  COMMENT 'user_id of the person who resolved it',
resolved_at    TIMESTAMP   DEFAULT  CURRENT_TIMESTAMP,
FOREIGN KEY  (tank_id)  REFERENCES  tanks(tank_id) ON DELETE CASCADE,
FOREIGN KEY  (resolved_by)  REFERENCES  users(user_id) ON DELETE SET NULL,
INDEX    idx_tank_resolved  (tank_id, is_resolved),
INDEX    idx_level (alert_level) 
);


CREATE    TABLE IF NOT EXISTS email_logs(
log_id    INT    AUTO_INCREMENT PRIMARY KEY,
alert_id   INT   NOT NULL,
recipient    VARCHAR(100)  NOT NULL,
subject      VARCHAR(200),
status       ENUM('sent', 'failed')   DEFAULT 'sent',
sent_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ,
FOREIGN KEY  (alert_id)  REFERENCES  alerts(alert_id) ON DELETE CASCADE
);


INSERT INTO thresholds (profile_name)  VALUES ('default');

INSERT IGNORE INTO sites (site_id, site_name, location, contact) VALUES
  ('SITE-A', 'Site Alpha', 'Yaoundé, Centre', 'ops-a@company.cm'),
  ('SITE-B', 'Site Beta', 'Douala, Littoral', 'ops-b@company.cm'),
  ('SITE-C', 'Site Gamma', 'Baffoussam, West', 'ops-c@company.cm'),
  ('SITE-D', 'Site Delta', 'Garoua, North', 'ops-d@company.cm'),
  ('SITE-E', 'SiteEpsilon', 'Bamenda,North West', 'ops-e@company.cm'),
  ('SITE-F', 'Site Zeta', 'Limbe, South West', 'ops-f@company.cm');


INSERT IGNORE INTO tanks (tank_id, site_id, tank_name, fuel_type, capacity_L)  VALUES
  ('TK-001', 'SITE-A', 'Tank 001',  'Diesel', '5000'),
  ('TK-002', 'SITE-B', 'Tank 002',  'Diesel', '5000'),
  ('TK-003', 'SITE-C', 'Tank 003',  'Diesel', '8000'),
  ('TK-004', 'SITE-D', 'Tank 004',  'Diesel', '8000'),
  ('TK-005', 'SITE-E', 'Tank 005',  'Diesel', '6000'),
  ('TK-006', 'SITE-F', 'Tank 006',  'Diesel', '6000');
  
INSERT IGNORE INTO users (fullname, email, password, role) VALUES
   ('System Admin', 'admin@smartfuelguardd.com','$2y$12$REPLACE_WITH_BCRYPT_HASH_OF_YOUR_PASSWORD','admin');
   
   
CREATE OR REPLACE VIEW v_latest_readings AS
SELECT
	i.*,
	t.site_id,
	t.fuel_type,
	t.capacity_L
FROM iot i
INNER JOIN(
  SELECT tank_id, MAX(created_at) AS latest
  FROM iot
  GROUP BY tank_id
  ) latest_per_tank
	ON i.tank_id = latest_per_tank.tank_id
	AND i.created_at = latest_per_tank.latest
JOIN tanks t ON i.tank_id = t.tank_id;

CREATE OR REPLACE VIEW v_active_alerts AS
SELECT
	a.alert_id,
	a.tank_id,
	s.site_name,
	a.alert_type,
	a.alert_message,
	a.alert_level,
	a.resolved_at
FROM alerts a 
JOIN tanks t ON a.tank_id = t.tank_id
JOIN sites s On t.site_id = s.site_id
WHERE a.is_resolved = 0
ORDER BY 
	FIELD(a.alert_level, 'Emergency','Critical','Warning','Normal'),
	a.resolved_at DESC;
    
CREATE OR REPLACE VIEW v_site_kpis AS
SELECT
s.site_id,
s.site_name,
COUNT(t.tank_id)                       AS total_tanks,
SUM(lr.status = 'Normal')                AS normal_tanks, 
SUM(lr.status IN ('Contaminated','Low Fuel'))          AS citical_tanks, 
SUM(lr.status = 'Empty')                 AS empty_tanks,
ROUND(AVG(lr.level) ,1)               AS avg_level_pct,
MAX(lr.created_at)                AS last_update
FROM sites s
JOIN tanks t on s.site_id = t.site_id
LEFT JOIN v_latest_readings lr ON t.tank_id = lr.tank_id
GROUP BY s.site_id, s.site_name;