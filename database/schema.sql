-- ============================================================
--  DK Trading - Check Voucher Management System
--  SQLite schema. Applied automatically on first launch by
--  src/Installer.php - you do not run this by hand.
--
--  Modelled on DK Trading's existing form:
--    - account lines carry a single Amount (no debit/credit)
--    - one voucher may list SEVERAL checks
--    - four signature slots: prepared, approved, reviewed, received
-- ============================================================

CREATE TABLE IF NOT EXISTS accounts (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  code       TEXT    NOT NULL UNIQUE,
  title      TEXT    NOT NULL,
  is_active  INTEGER NOT NULL DEFAULT 1,
  created_at TEXT    NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE INDEX IF NOT EXISTS ix_accounts_active ON accounts (is_active, title);

-- ------------------------------------------------------------
--  Voucher number sequence.
--
--  Deliberately NOT AUTOINCREMENT. AUTOINCREMENT advances on
--  rolled-back inserts, leaving gaps in the printed series, and a
--  missing voucher number reads to an auditor as a destroyed
--  document. The number is taken from this row inside a
--  BEGIN IMMEDIATE transaction and only consumed on commit.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS voucher_sequence (
  id          INTEGER PRIMARY KEY,
  prefix      TEXT    NOT NULL DEFAULT '',
  next_number INTEGER NOT NULL DEFAULT 1,
  pad_length  INTEGER NOT NULL DEFAULT 4
);

INSERT OR IGNORE INTO voucher_sequence (id, prefix, next_number, pad_length)
VALUES (1, '', 1, 4);

CREATE TABLE IF NOT EXISTS vouchers (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  voucher_no    TEXT    NOT NULL UNIQUE,
  voucher_date  TEXT    NOT NULL,
  payee         TEXT    NOT NULL,
  address       TEXT,
  project       TEXT,
  bank          TEXT,
  total_amount  REAL    NOT NULL DEFAULT 0,

  prepared_by   TEXT,
  prepared_date TEXT,
  approved_by   TEXT,
  approved_date TEXT,
  reviewed_by   TEXT,
  received_by   TEXT,

  is_void       INTEGER NOT NULL DEFAULT 0,
  void_reason   TEXT,
  created_at    TEXT    NOT NULL DEFAULT (datetime('now','localtime')),
  updated_at    TEXT    NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE INDEX IF NOT EXISTS ix_vouchers_date    ON vouchers (voucher_date);
CREATE INDEX IF NOT EXISTS ix_vouchers_payee   ON vouchers (payee);
CREATE INDEX IF NOT EXISTS ix_vouchers_project ON vouchers (project);

-- account_title_snapshot preserves the title as it read on the day
-- the voucher was prepared, so a reprint in 2029 still matches the
-- signed copy in the filing cabinet even if the account was renamed.
CREATE TABLE IF NOT EXISTS voucher_lines (
  id                     INTEGER PRIMARY KEY AUTOINCREMENT,
  voucher_id             INTEGER NOT NULL REFERENCES vouchers(id) ON DELETE CASCADE,
  line_no                INTEGER NOT NULL,
  particulars            TEXT    NOT NULL,
  account_id             INTEGER REFERENCES accounts(id) ON DELETE SET NULL,
  account_code_snapshot  TEXT,
  account_title_snapshot TEXT,
  amount                 REAL    NOT NULL DEFAULT 0
);

CREATE INDEX IF NOT EXISTS ix_lines_voucher ON voucher_lines (voucher_id, line_no);

CREATE TABLE IF NOT EXISTS voucher_checks (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  voucher_id INTEGER NOT NULL REFERENCES vouchers(id) ON DELETE CASCADE,
  line_no    INTEGER NOT NULL,
  check_date TEXT,
  check_no   TEXT,
  amount     REAL    NOT NULL DEFAULT 0
);

CREATE INDEX IF NOT EXISTS ix_checks_voucher ON voucher_checks (voucher_id, line_no);
CREATE INDEX IF NOT EXISTS ix_checks_no      ON voucher_checks (check_no);

CREATE TABLE IF NOT EXISTS voucher_number_log (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  voucher_no   TEXT    NOT NULL,
  voucher_id   INTEGER,
  allocated_at TEXT    NOT NULL DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS users (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  username      TEXT    NOT NULL UNIQUE,
  password_hash TEXT    NOT NULL,
  full_name     TEXT    NOT NULL,
  created_at    TEXT    NOT NULL DEFAULT (datetime('now','localtime'))
);
