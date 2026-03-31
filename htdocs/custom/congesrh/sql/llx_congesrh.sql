CREATE TABLE IF NOT EXISTS llx_congesrh_request (
  rowid                INTEGER AUTO_INCREMENT PRIMARY KEY,
  entity               INTEGER NOT NULL DEFAULT 1,
  ref                  VARCHAR(64) NOT NULL,
  fk_user              INTEGER NOT NULL,
  fk_manager           INTEGER NULL,
  fk_rh_user           INTEGER NULL,
  date_start           DATE NOT NULL,
  date_end             DATE NOT NULL,
  halfday_start        TINYINT NOT NULL DEFAULT 0,
  halfday_end          TINYINT NOT NULL DEFAULT 0,
  nb_days              DOUBLE(24, 8) NOT NULL DEFAULT 0,
  reason               TEXT NOT NULL,
  justification_text   TEXT NULL,
  justification_url    VARCHAR(255) NULL,
  status               VARCHAR(32) NOT NULL,
  manager_status_date  DATETIME NULL,
  rh_status_date       DATETIME NULL,
  manager_comment      TEXT NULL,
  rh_comment           TEXT NULL,
  overlap_count        INTEGER NOT NULL DEFAULT 0,
  is_prolonged         TINYINT NOT NULL DEFAULT 0,
  policy_snapshot      TEXT NULL,
  date_creation        DATETIME NOT NULL,
  tms                  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  fk_user_creat        INTEGER NOT NULL,
  fk_user_modif        INTEGER NULL,
  UNIQUE KEY uk_congesrh_ref (entity, ref),
  INDEX idx_congesrh_req_user (entity, fk_user),
  INDEX idx_congesrh_req_status (entity, status),
  INDEX idx_congesrh_req_dates (entity, date_start, date_end)
) ENGINE=innodb;

CREATE TABLE IF NOT EXISTS llx_congesrh_history (
  rowid               INTEGER AUTO_INCREMENT PRIMARY KEY,
  entity              INTEGER NOT NULL DEFAULT 1,
  fk_request          INTEGER NOT NULL,
  status_from         VARCHAR(32) NULL,
  status_to           VARCHAR(32) NOT NULL,
  action_by           INTEGER NOT NULL,
  action_note         TEXT NULL,
  action_channel      VARCHAR(32) NOT NULL DEFAULT 'system',
  payload             TEXT NULL,
  date_action         DATETIME NOT NULL,
  INDEX idx_congesrh_hist_req (entity, fk_request),
  INDEX idx_congesrh_hist_date (entity, date_action)
) ENGINE=innodb;

CREATE TABLE IF NOT EXISTS llx_congesrh_notification (
  rowid               INTEGER AUTO_INCREMENT PRIMARY KEY,
  entity              INTEGER NOT NULL DEFAULT 1,
  fk_request          INTEGER NOT NULL,
  fk_user             INTEGER NOT NULL,
  channel             VARCHAR(16) NOT NULL,
  target              VARCHAR(255) NULL,
  payload             TEXT NOT NULL,
  status              VARCHAR(16) NOT NULL DEFAULT 'PENDING',
  error_message       TEXT NULL,
  date_creation       DATETIME NOT NULL,
  date_sent           DATETIME NULL,
  INDEX idx_congesrh_notif_req (entity, fk_request),
  INDEX idx_congesrh_notif_user (entity, fk_user),
  INDEX idx_congesrh_notif_status (entity, status)
) ENGINE=innodb;

CREATE TABLE IF NOT EXISTS llx_congesrh_public_holiday (
  rowid               INTEGER AUTO_INCREMENT PRIMARY KEY,
  entity              INTEGER NOT NULL DEFAULT 1,
  date_holiday        DATE NOT NULL,
  label               VARCHAR(255) NOT NULL,
  country_code        VARCHAR(8) NULL,
  active              TINYINT NOT NULL DEFAULT 1,
  UNIQUE KEY uk_congesrh_holiday (entity, date_holiday),
  INDEX idx_congesrh_holiday_date (entity, date_holiday)
) ENGINE=innodb;

CREATE TABLE IF NOT EXISTS llx_congesrh_user_hierarchy (
  rowid               INTEGER AUTO_INCREMENT PRIMARY KEY,
  entity              INTEGER NOT NULL DEFAULT 1,
  fk_user             INTEGER NOT NULL,
  fk_manager          INTEGER NULL,
  fk_rh_user          INTEGER NULL,
  auto_direct_rh      TINYINT NOT NULL DEFAULT 0,
  UNIQUE KEY uk_congesrh_hierarchy_user (entity, fk_user)
) ENGINE=innodb;

CREATE TABLE IF NOT EXISTS llx_congesrh_policy (
  rowid               INTEGER AUTO_INCREMENT PRIMARY KEY,
  entity              INTEGER NOT NULL DEFAULT 1,
  code                VARCHAR(64) NOT NULL,
  label               VARCHAR(255) NOT NULL,
  value_json          TEXT NOT NULL,
  active              TINYINT NOT NULL DEFAULT 1,
  date_creation       DATETIME NOT NULL,
  tms                 TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uk_congesrh_policy_code (entity, code)
) ENGINE=innodb;
