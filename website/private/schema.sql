-- Language database for native.youandmetech.com (MySQL 5.7+ or MariaDB 10.3+)
-- setup.php runs this file. Every statement is safe to run again.

-- People. Email is private and never shown on the site.
CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  handle VARCHAR(30) NOT NULL UNIQUE,
  display_name VARCHAR(80) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  about TEXT NULL,
  is_admin TINYINT(1) NOT NULL DEFAULT 0,
  suspended TINYINT(1) NOT NULL DEFAULT 0,
  step_secret VARCHAR(40) NULL,
  step_last BIGINT NOT NULL DEFAULT 0,
  recovery_codes TEXT NULL,
  practice TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tribes, nations and peoples. Each one is a section of the site:
--   tribe -> its languages (nation_languages) -> members' branches (languages.nation_id).
-- A language used by several tribes is one shared row, so words still line up across them.
CREATE TABLE IF NOT EXISTS nations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  country VARCHAR(60) NOT NULL DEFAULT '',
  region VARCHAR(120) NOT NULL DEFAULT '',
  source_url VARCHAR(500) NULL,
  needs_check TINYINT(1) NOT NULL DEFAULT 0,
  confirmed_until DATE NULL,
  practice TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY nation_place (name, country)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- owner_id empty  = a shared directory language, looked after by site admins.
-- owner_id filled = a branch that belongs to that person.
-- branched_from   = the language the branch was started from.
-- nation_id       = the tribe whose section the branch belongs in.
-- official        = the nation's own database, run by its keepers instead of one person.
CREATE TABLE IF NOT EXISTS languages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  owner_id INT UNSIGNED NULL,
  branched_from INT UNSIGNED NULL,
  nation_id INT UNSIGNED NULL,
  official TINYINT(1) NOT NULL DEFAULT 0,
  iso_code VARCHAR(12) NOT NULL DEFAULT '',
  family VARCHAR(120) NOT NULL DEFAULT '',
  about TEXT NULL,
  -- Details from Glottolog, for shared directory languages. The last three hold one entry on each line.
  glottocode VARCHAR(12) NOT NULL DEFAULT '',
  kind ENUM('','spoken','signed','contact','little_known') NOT NULL DEFAULT '',
  region ENUM('','north','middle','caribbean','south') NOT NULL DEFAULT '',
  countries VARCHAR(190) NOT NULL DEFAULT '',
  place VARCHAR(120) NOT NULL DEFAULT '',
  vitality TINYINT NULL,
  other_names TEXT NULL,
  dialects TEXT NULL,
  books TEXT NULL,
  visibility ENUM('public','private') NOT NULL DEFAULT 'public',
  hidden_by_admin TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY language_name (name),
  FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (branched_from) REFERENCES languages(id) ON DELETE SET NULL,
  FOREIGN KEY (nation_id) REFERENCES nations(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nation_languages (
  nation_id INT UNSIGNED NOT NULL,
  language_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (nation_id, language_id),
  FOREIGN KEY (nation_id) REFERENCES nations(id) ON DELETE CASCADE,
  FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "child belongs under parent", as decided by the people who run the parent.
-- Two people can place the same language differently; neither overrides the other.
CREATE TABLE IF NOT EXISTS derivatives (
  parent_id INT UNSIGNED NOT NULL,
  child_id INT UNSIGNED NOT NULL,
  added_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (parent_id, child_id),
  FOREIGN KEY (parent_id) REFERENCES languages(id) ON DELETE CASCADE,
  FOREIGN KEY (child_id) REFERENCES languages(id) ON DELETE CASCADE,
  FOREIGN KEY (added_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- People the owner has invited to add and change words.
CREATE TABLE IF NOT EXISTS language_editors (
  language_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (language_id, user_id),
  FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per meaning, shared by every language. This is what makes comparing possible.
CREATE TABLE IF NOT EXISTS meanings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  meaning_key VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL UNIQUE,
  meaning VARCHAR(190) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- by_sound = written the way linguists note sounds (IPA), not in a community's spelling.
-- draft    = 0 shown, 1 waiting for a second person, 2 declined. Only 0 is ever shown to the public.
-- word_key = the word with accents, marks and capitals removed, for searching. PHP's wordKey() makes it.
-- last_by  = whoever last changed the word. checked_by = whoever approved it, always somebody else.
CREATE TABLE IF NOT EXISTS words (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  language_id INT UNSIGNED NOT NULL,
  meaning_id INT UNSIGNED NOT NULL,
  word VARCHAR(190) NOT NULL,
  word_key VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
  by_sound TINYINT(1) NOT NULL DEFAULT 0,
  draft TINYINT(1) NOT NULL DEFAULT 0,
  variety VARCHAR(120) NOT NULL DEFAULT '',
  speaker VARCHAR(190) NOT NULL DEFAULT '',
  source VARCHAR(500) NOT NULL DEFAULT '',
  source_place VARCHAR(190) NOT NULL DEFAULT '',
  source_url VARCHAR(500) NULL,
  reuse_terms ENUM('own','open','noncommercial','permission','ask','unknown') NOT NULL DEFAULT 'unknown',
  notes TEXT NULL,
  added_by INT UNSIGNED NULL,
  last_by INT UNSIGNED NULL,
  checked_by INT UNSIGNED NULL,
  checked_at DATETIME NULL,
  check_note VARCHAR(255) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY word_text (word),
  KEY language_meaning (language_id, meaning_id),
  FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE CASCADE,
  KEY word_draft (draft, language_id),
  FOREIGN KEY (meaning_id) REFERENCES meanings(id),
  FOREIGN KEY (last_by) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (checked_by) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (added_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "This word or its credit is wrong." The word is marked as questioned until someone settles it.
CREATE TABLE IF NOT EXISTS word_reports (
  word_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  note VARCHAR(500) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (word_id, user_id),
  FOREIGN KEY (word_id) REFERENCES words(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A tribe or language somebody says is missing. An admin adds or declines it.
CREATE TABLE IF NOT EXISTS missing_places (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  kind ENUM('tribe','language') NOT NULL,
  name VARCHAR(150) NOT NULL,
  country VARCHAR(60) NOT NULL,
  region VARCHAR(120) NOT NULL DEFAULT '',
  source VARCHAR(500) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Slows down password guessing and sign-up spam.
CREATE TABLE IF NOT EXISTS attempts (
  attempt_key CHAR(64) CHARACTER SET ascii NOT NULL PRIMARY KEY,
  tries INT UNSIGNED NOT NULL,
  until_time INT UNSIGNED NOT NULL
) ENGINE=InnoDB;

-- ---- Nations speaking for themselves ----

-- Someone asking to speak for a nation. Nothing is shown as confirmed until an admin has
-- reached the nation's government through an official directory and recorded how.
CREATE TABLE IF NOT EXISTS nation_claims (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nation_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  role_title VARCHAR(190) NOT NULL,
  authorized_by VARCHAR(190) NOT NULL,
  office_contact VARCHAR(255) NOT NULL,
  message TEXT NULL,
  status ENUM('waiting','approved','declined') NOT NULL DEFAULT 'waiting',
  checked_by INT UNSIGNED NULL,
  directory_used VARCHAR(255) NOT NULL DEFAULT '',
  person_reached VARCHAR(255) NOT NULL DEFAULT '',
  check_notes TEXT NULL,
  checked_at TIMESTAMP NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (nation_id) REFERENCES nations(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (checked_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- keeper: speaks for the nation, chooses its people. helper: adds and changes. member: can see members-only items.
CREATE TABLE IF NOT EXISTS nation_people (
  nation_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  role ENUM('keeper','helper','member') NOT NULL,
  added_by INT UNSIGNED NULL,
  PRIMARY KEY (nation_id, user_id),
  FOREIGN KEY (nation_id) REFERENCES nations(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (added_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A nation's culture database. Everything starts private, and a place has its own, separate setting.
CREATE TABLE IF NOT EXISTS culture_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nation_id INT UNSIGNED NOT NULL,
  kind ENUM('language','song','story','art','place','document','other') NOT NULL,
  title VARCHAR(190) NOT NULL,
  body MEDIUMTEXT NULL,
  people VARCHAR(255) NOT NULL DEFAULT '',
  made_on VARCHAR(60) NOT NULL DEFAULT '',
  language_id INT UNSIGNED NULL,
  consent VARCHAR(255) NOT NULL,
  visibility ENUM('private','members','public') NOT NULL DEFAULT 'private',
  latitude DECIMAL(9,6) NULL,
  longitude DECIMAL(9,6) NULL,
  place_visibility ENUM('private','members','public') NOT NULL DEFAULT 'private',
  hidden_by_admin TINYINT(1) NOT NULL DEFAULT 0,
  added_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (nation_id) REFERENCES nations(id) ON DELETE CASCADE,
  FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE SET NULL,
  FOREIGN KEY (added_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The files themselves are in private/media, never in a folder the web can reach directly.
CREATE TABLE IF NOT EXISTS culture_files (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  item_id INT UNSIGNED NOT NULL,
  stored_name CHAR(32) CHARACTER SET ascii NOT NULL UNIQUE,
  name VARCHAR(190) NOT NULL,
  mime VARCHAR(60) NOT NULL,
  bytes BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (item_id) REFERENCES culture_items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One-time links a nation's keepers give to their own people.
CREATE TABLE IF NOT EXISTS nation_invites (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nation_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) CHARACTER SET ascii NOT NULL UNIQUE,
  note VARCHAR(120) NOT NULL DEFAULT '',
  added_by INT UNSIGNED NULL,
  expires_at DATETIME NOT NULL,
  FOREIGN KEY (nation_id) REFERENCES nations(id) ON DELETE CASCADE,
  FOREIGN KEY (added_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- nation_id filled = that nation's event. Empty = a site event when public, or one person's own date when private.
CREATE TABLE IF NOT EXISTS events (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nation_id INT UNSIGNED NULL,
  title VARCHAR(190) NOT NULL,
  details TEXT NULL,
  place VARCHAR(190) NOT NULL DEFAULT '',
  starts_on DATE NOT NULL,
  ends_on DATE NOT NULL,
  start_time TIME NULL,
  yearly TINYINT(1) NOT NULL DEFAULT 0,
  visibility ENUM('private','members','public') NOT NULL DEFAULT 'private',
  hidden_by_admin TINYINT(1) NOT NULL DEFAULT 0,
  added_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY event_dates (starts_on, ends_on),
  FOREIGN KEY (nation_id) REFERENCES nations(id) ON DELETE CASCADE,
  FOREIGN KEY (added_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What admins changed, so it can be checked later.
CREATE TABLE IF NOT EXISTS admin_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  action VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
