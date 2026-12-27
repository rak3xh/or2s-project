-- 002 Accounts
-- Corrects account column types, makes emails unique, stops requiring personal details,
-- and adds the records that logins, demo visitors, password resets and contact messages need.

-- Identity numbers were stored in columns too small to hold them, so no usable value is lost.
ALTER TABLE users
  MODIFY m_name VARCHAR(128) NULL,
  MODIFY gender VARCHAR(128) NULL,
  MODIFY date_of_birth DATE NULL,
  MODIFY phone VARCHAR(20) NULL,
  MODIFY aadhar VARCHAR(12) NULL COMMENT 'Retired: must stay empty',
  MODIFY pan VARCHAR(11) NULL COMMENT 'Retired: must stay empty',
  MODIFY address VARCHAR(255) NULL,
  MODIFY city VARCHAR(255) NULL,
  MODIFY state VARCHAR(255) NULL,
  MODIFY pin_code INT NULL,
  MODIFY password VARCHAR(255) NOT NULL;

UPDATE users SET phone = NULL, aadhar = NULL, pan = NULL;

ALTER TABLE users
  ADD COLUMN status ENUM('active', 'disabled') NOT NULL DEFAULT 'active',
  ADD COLUMN is_demo BOOLEAN NOT NULL DEFAULT FALSE,
  ADD COLUMN demo_expires_at DATETIME NULL,
  ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ADD COLUMN last_login_at DATETIME NULL,
  ADD UNIQUE KEY users_email (email),
  ADD KEY users_demo_expiry (is_demo, demo_expires_at),
  -- The database itself refuses Aadhaar and PAN values.
  ADD CONSTRAINT users_no_identity_numbers CHECK (aadhar IS NULL AND pan IS NULL),
  ADD CONSTRAINT users_demo_expires CHECK (is_demo = FALSE OR demo_expires_at IS NOT NULL);

-- 'viewer' is the default so that a forgotten role never grants control.
ALTER TABLE admin_profile
  MODIFY status INT NOT NULL DEFAULT 1,
  ADD COLUMN role ENUM('full', 'viewer') NOT NULL DEFAULT 'viewer',
  ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ADD COLUMN last_login_at DATETIME NULL,
  ADD UNIQUE KEY admin_profile_email (email);

-- View-only account behind the admin demonstration. It has no password and cannot use the login form.
INSERT INTO admin_profile (name, email, password, status, role)
VALUES ('Demonstration viewer', 'admin-demo@example.invalid', '!', 1, 'viewer');

-- Sessions live here because Railway replaces the web container's files on every deployment.
CREATE TABLE app_sessions (
  id CHAR(64) NOT NULL PRIMARY KEY COMMENT 'SHA-256 of the session ID',
  data MEDIUMBLOB NOT NULL,
  expires_at DATETIME NOT NULL,
  KEY app_sessions_expiry (expires_at)
);

CREATE TABLE login_attempts (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  attempt_key CHAR(64) NOT NULL COMMENT 'SHA-256 of the portal plus account or address',
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY login_attempts_recent (attempt_key, attempted_at)
);

CREATE TABLE password_resets (
  token_hash CHAR(64) NOT NULL PRIMARY KEY,
  user_id INT NOT NULL,
  created_by_admin_id INT NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  CONSTRAINT password_resets_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT password_resets_admin FOREIGN KEY (created_by_admin_id) REFERENCES admin_profile (id)
);

CREATE TABLE contact_messages (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(255) NOT NULL,
  message TEXT NOT NULL,
  status ENUM('new', 'read') NOT NULL DEFAULT 'new',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY contact_messages_status (status, created_at)
);
