-- サロンリクルートAIエージェント 本番DB(MariaDB 10.x / utf8mb4)
-- 個人情報は持たない。すべての表に tenant_id。
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS tenants (
  id VARCHAR(32) PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  settings JSON NULL,
  monthly_budget_yen INT NOT NULL DEFAULT 10000,
  warn_ratio DECIMAL(3,2) NOT NULL DEFAULT 0.90,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id VARCHAR(32) NOT NULL,
  login_id VARCHAR(64) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_user (tenant_id, login_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS stores (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id VARCHAR(32) NOT NULL,
  name VARCHAR(100) NOT NULL,
  kana_json JSON NULL,
  city VARCHAR(50) NULL,
  kind ENUM('direct','fc') NOT NULL DEFAULT 'direct',
  active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_store (tenant_id, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS competitors (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id VARCHAR(32) NOT NULL,
  name VARCHAR(100) NOT NULL,
  aliases_json JSON NULL,
  UNIQUE KEY uq_comp (tenant_id, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS question_sets (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id VARCHAR(32) NOT NULL,
  version VARCHAR(16) NOT NULL,
  kind ENUM('measure','check') NOT NULL,
  status ENUM('draft','fixed') NOT NULL DEFAULT 'draft',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_set (tenant_id, version, kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS questions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  set_id INT NOT NULL,
  code VARCHAR(16) NOT NULL,
  qtype VARCHAR(40) NULL,
  area VARCHAR(40) NULL,
  topic VARCHAR(60) NULL,
  text TEXT NOT NULL,
  store_name VARCHAR(100) NULL,
  fact_codes_json JSON NULL,
  UNIQUE KEY uq_q (set_id, code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS engines (
  id VARCHAR(32) PRIMARY KEY,
  label VARCHAR(60) NOT NULL,
  model VARCHAR(80) NOT NULL,
  search_enabled TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS runs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id VARCHAR(32) NOT NULL,
  run_month CHAR(7) NOT NULL,
  kind ENUM('measure','check') NOT NULL,
  status ENUM('running','done','stopped_budget','failed') NOT NULL DEFAULT 'running',
  started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  finished_at DATETIME NULL,
  cost_yen DECIMAL(10,2) NOT NULL DEFAULT 0,
  note VARCHAR(255) NULL,
  UNIQUE KEY uq_run (tenant_id, run_month, kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS answers (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  run_id INT NOT NULL,
  question_id INT NOT NULL,
  engine_id VARCHAR(32) NOT NULL,
  attempt TINYINT NOT NULL,
  body MEDIUMTEXT NOT NULL,
  model_version VARCHAR(80) NULL,
  raw_json MEDIUMTEXT NULL,
  cost_yen DECIMAL(10,4) NOT NULL DEFAULT 0,
  fetched_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_answer (run_id, question_id, engine_id, attempt)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS citations (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  answer_id BIGINT NOT NULL,
  url TEXT NOT NULL,
  domain VARCHAR(255) NULL,
  verdict ENUM('own','reprint','fc','excluded','unknown') NOT NULL,
  media VARCHAR(60) NULL,
  KEY ix_cit_answer (answer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS judgements (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  answer_id BIGINT NOT NULL,
  subject_kind ENUM('own','competitor','fc') NOT NULL,
  subject_name VARCHAR(100) NOT NULL,
  appearance ENUM('recommended','mentioned','cautioned','absent') NOT NULL,
  reason TEXT NULL,
  method ENUM('rule','llm','manual') NOT NULL,
  cost_yen DECIMAL(10,4) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_judge (answer_id, subject_kind, subject_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS facts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id VARCHAR(32) NOT NULL,
  code VARCHAR(16) NOT NULL,
  grp VARCHAR(40) NULL,
  topic VARCHAR(80) NULL,
  value TEXT NOT NULL,
  provisional TINYINT(1) NOT NULL DEFAULT 0,
  source_url TEXT NULL,
  checked_on DATE NULL,
  confirmed TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_fact (tenant_id, code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS fact_checks (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  answer_id BIGINT NOT NULL,
  fact_id INT NOT NULL,
  verdict ENUM('match','gap','unknown','wrong') NOT NULL,
  reason TEXT NULL,
  UNIQUE KEY uq_fc (answer_id, fact_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS own_url_rules (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id VARCHAR(32) NOT NULL,
  kind ENUM('prefix','exact','reprint','exclude','fc') NOT NULL,
  media VARCHAR(60) NULL,
  pattern VARCHAR(500) NOT NULL,
  extra_json JSON NULL,
  note VARCHAR(255) NULL,
  KEY ix_rule (tenant_id, kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS metrics_monthly (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  tenant_id VARCHAR(32) NOT NULL,
  run_month CHAR(7) NOT NULL,
  metric ENUM('presence','recommend','citation','fact_match') NOT NULL,
  dimension ENUM('total','engine','competitor','source') NOT NULL,
  dim_key VARCHAR(100) NOT NULL DEFAULT '',
  numerator INT NOT NULL,
  denominator INT NOT NULL,
  UNIQUE KEY uq_metric (tenant_id, run_month, metric, dimension, dim_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS unknown_urls (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id VARCHAR(32) NOT NULL,
  url VARCHAR(700) NOT NULL,
  first_seen DATE NOT NULL,
  seen_count INT NOT NULL DEFAULT 1,
  status ENUM('open','own','other') NOT NULL DEFAULT 'open',
  UNIQUE KEY uq_unknown (tenant_id, url)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ga4_daily (
  tenant_id VARCHAR(32) NOT NULL,
  day DATE NOT NULL,
  source VARCHAR(100) NOT NULL,
  landing_page VARCHAR(500) NOT NULL,
  sessions INT NOT NULL DEFAULT 0,
  PRIMARY KEY (tenant_id, day, source, landing_page(200))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gsc_ai_pages (
  tenant_id VARCHAR(32) NOT NULL,
  month CHAR(7) NOT NULL,
  page VARCHAR(500) NOT NULL,
  impressions INT NOT NULL DEFAULT 0,
  PRIMARY KEY (tenant_id, month, page(200))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 応募1件=1行。氏名・連絡先・自由記入欄は持たない(本人との対応は受付番号だけで、ツールの外で管理する)。
-- 今の段階は、日付が入っているいちばん先の段階から決まる(段階の列を別に持つと日付とずれるため持たない)。
CREATE TABLE IF NOT EXISTS applications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id VARCHAR(32) NOT NULL,
  receipt_year SMALLINT NOT NULL,
  receipt_seq INT NOT NULL,
  job_kind ENUM('new','mid','part') NOT NULL,
  store_id INT NULL,
  channel VARCHAR(40) NOT NULL,
  known_via VARCHAR(20) NULL,
  applied_on DATE NOT NULL,
  interviewed_on DATE NULL,
  offered_on DATE NULL,
  joined_on DATE NULL,
  retained_on DATE NULL,
  outcome ENUM('withdrawn','rejected','left') NULL,
  outcome_on DATE NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  UNIQUE KEY uq_receipt (tenant_id, receipt_year, receipt_seq),
  KEY ix_app_applied (tenant_id, applied_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 改善タスク1件=1行。手で足す(月1〜2件)。store_id が空なら全店共通。status の値は src/Tasks.php の STATUSES。
CREATE TABLE IF NOT EXISTS tasks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id VARCHAR(32) NOT NULL,
  kind ENUM('fix','measure') NOT NULL,
  priority ENUM('high','mid','low') NOT NULL DEFAULT 'mid',
  title VARCHAR(100) NOT NULL,
  place VARCHAR(200) NULL,
  reason VARCHAR(500) NULL,
  effect VARCHAR(200) NULL,
  store_id INT NULL,
  due_on DATE NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'open',
  status_on DATE NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  KEY ix_task (tenant_id, deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS audit_log (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  tenant_id VARCHAR(32) NOT NULL,
  actor VARCHAR(64) NOT NULL,
  action VARCHAR(80) NOT NULL,
  detail TEXT NULL,
  at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 設定の編集・追加(src/Settings.php)で使う列。設置済みのサーバーにも足せるように ALTER で書く(何度流しても安全。MariaDB)
ALTER TABLE questions ADD COLUMN IF NOT EXISTS active TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE questions ADD COLUMN IF NOT EXISTS candidate TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE competitors ADD COLUMN IF NOT EXISTS sites_json JSON NULL;
ALTER TABLE competitors ADD COLUMN IF NOT EXISTS active TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE facts ADD COLUMN IF NOT EXISTS use_in_chat TINYINT(1) NOT NULL DEFAULT 0;

-- 地域ごとの競合。rivals_json が空なら、その地域の回答に多く出た順の候補を画面が出す
CREATE TABLE IF NOT EXISTS regions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id VARCHAR(32) NOT NULL,
  name VARCHAR(40) NOT NULL,
  cities_json JSON NOT NULL,
  target ENUM('salon','eye') NOT NULL DEFAULT 'salon',
  rivals_json JSON NULL,
  UNIQUE KEY uq_region (tenant_id, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
