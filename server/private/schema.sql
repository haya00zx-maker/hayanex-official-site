-- New empty schema only. Never run as an upgrade.
CREATE TABLE inquiry_sequences (
  received_day DATE PRIMARY KEY,
  last_number INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE inquiries (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  receipt_no VARCHAR(40) NOT NULL UNIQUE,
  received_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  inquiry_type VARCHAR(40) NOT NULL,
  client_type VARCHAR(40) NOT NULL,
  person_name VARCHAR(50) NOT NULL,
  organization_name VARCHAR(120),
  email VARCHAR(254) NOT NULL,
  phone VARCHAR(20),
  service VARCHAR(50) NOT NULL,
  message TEXT NOT NULL,
  budget VARCHAR(60),
  desired_deadline VARCHAR(60),
  status ENUM('new','reviewing','in_progress','completed','on_hold') NOT NULL DEFAULT 'new',
  policy_version VARCHAR(80) NULL,
  legal_hold BOOLEAN NOT NULL DEFAULT 0,
  erased_at DATETIME(6) NULL,
  consent_at DATETIME(6) NOT NULL,
  INDEX idx_status_received (status, received_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE inquiry_requests (
  request_key CHAR(64) PRIMARY KEY,
  payload_hash CHAR(64) NOT NULL,
  inquiry_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  FOREIGN KEY (inquiry_id) REFERENCES inquiries(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE notification_outbox (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  inquiry_id BIGINT UNSIGNED NOT NULL,
  notification_type ENUM('customer_confirmation','staff_alert') NOT NULL,
  status ENUM('pending','processing','sent','failed','unknown','rejected') NOT NULL DEFAULT 'pending',
  next_attempt DATETIME NULL,
  claimed_at DATETIME NULL,
  smtp_code SMALLINT UNSIGNED NULL,
  sent_at DATETIME NULL,
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  UNIQUE KEY unique_notification (inquiry_id, notification_type),
  FOREIGN KEY (inquiry_id) REFERENCES inquiries(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE inquiry_rate_limits (
  key_hash CHAR(64) NOT NULL,
  window_start BIGINT UNSIGNED NOT NULL,
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (key_hash,window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE inquiry_staff (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  staff_login VARCHAR(100) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  staff_role ENUM('owner','admin','staff') NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  auth_version BIGINT UNSIGNED NOT NULL DEFAULT 1,
  disabled_at DATETIME(6) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE inquiry_assignments (
  inquiry_id BIGINT UNSIGNED PRIMARY KEY,
  staff_id BIGINT UNSIGNED NOT NULL,
  assigned_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  FOREIGN KEY (inquiry_id) REFERENCES inquiries(id),
  FOREIGN KEY (staff_id) REFERENCES inquiry_staff(id),
  INDEX idx_assigned_staff (staff_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE inquiry_staff_mfa (
  staff_id BIGINT UNSIGNED PRIMARY KEY,
  encrypted_totp_secret TEXT NOT NULL,
  last_accepted_counter BIGINT NOT NULL DEFAULT -1,
  enabled_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  FOREIGN KEY (staff_id) REFERENCES inquiry_staff(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE inquiry_audit_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  inquiry_id BIGINT UNSIGNED NOT NULL,
  actor_staff_id BIGINT UNSIGNED NOT NULL,
  event_type ENUM('status_change','assignment_change','detail_view','erasure','hold') NOT NULL,
  old_value VARCHAR(40) NOT NULL,
  new_value VARCHAR(40) NOT NULL,
  occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  FOREIGN KEY (inquiry_id) REFERENCES inquiries(id),
  FOREIGN KEY (actor_staff_id) REFERENCES inquiry_staff(id),
  INDEX idx_audit_inquiry_time (inquiry_id,occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE staff_login_windows (
 key_hash CHAR(64) PRIMARY KEY,
 failures INT UNSIGNED NOT NULL DEFAULT 0,
 window_started BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB;
CREATE TABLE enrollment (
 staff_id BIGINT UNSIGNED PRIMARY KEY,
 token_hash CHAR(64) NOT NULL UNIQUE,
 proof_hash CHAR(64) NOT NULL,
 expires_at DATETIME NOT NULL,
 FOREIGN KEY(staff_id) REFERENCES inquiry_staff(id)
) ENGINE=InnoDB;
CREATE TABLE staff_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 staff_id BIGINT UNSIGNED NOT NULL,
 operation VARCHAR(32) NOT NULL,
 verification_ref VARCHAR(64) NOT NULL,
 occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(staff_id) REFERENCES inquiry_staff(id)
) ENGINE=InnoDB;
CREATE TABLE delivery_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 outbox_id BIGINT UNSIGNED NOT NULL,
 result VARCHAR(20) NOT NULL,
 verification_ref VARCHAR(40) NULL,
 smtp_code SMALLINT UNSIGNED NULL,
 occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(outbox_id) REFERENCES notification_outbox(id)
) ENGINE=InnoDB;
