-- Login brute-force korumasi.
-- identifier = sha256(lower(email) + '|' + ip) -- ham e-posta/IP eslesmesi saklanmaz.
-- attempted_at UTC'dir (SQLite CURRENT_TIMESTAMP).

CREATE TABLE IF NOT EXISTS login_attempts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    identifier TEXT NOT NULL,
    ip_address TEXT,
    attempted_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_login_attempts_identifier
ON login_attempts(identifier, attempted_at);

CREATE INDEX IF NOT EXISTS idx_login_attempts_attempted
ON login_attempts(attempted_at);
