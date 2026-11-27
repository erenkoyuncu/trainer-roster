-- Ders paketleri ve kredi defteri (Phase 8.5).
--
-- lessons / lesson_members yapisi DEGISTIRILMEZ. Kredi hareketleri ayri
-- tablolarda tutulur ve lesson_member_id ile katilim kaydina baglanir.

CREATE TABLE IF NOT EXISTS member_packages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    member_id INTEGER NOT NULL,
    package_size INTEGER NOT NULL CHECK (package_size > 0),
    total_credits INTEGER NOT NULL CHECK (total_credits > 0),
    remaining_credits INTEGER NOT NULL CHECK (remaining_credits >= 0),
    started_at TEXT NOT NULL,
    expires_at TEXT,
    status TEXT NOT NULL DEFAULT 'active'
        CHECK (status IN ('active', 'completed', 'cancelled')),
    notes TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (member_id) REFERENCES users(id) ON DELETE CASCADE,
    CHECK (remaining_credits <= total_credits)
);

-- Kredi tuketiminde "en eski aktif paket" secimi bu siralamayi kullanir.
CREATE INDEX IF NOT EXISTS idx_member_packages_consume
ON member_packages(member_id, status, started_at, id);

-- Kredi defteri: APPEND-ONLY. Satirlar UPDATE/DELETE edilmez.
-- amount signed integer: paket +N, katilim -1, iade +1.
CREATE TABLE IF NOT EXISTS credit_transactions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    member_id INTEGER NOT NULL,
    package_id INTEGER,
    lesson_id INTEGER,
    lesson_member_id INTEGER,
    amount INTEGER NOT NULL,
    transaction_type TEXT NOT NULL CHECK (transaction_type IN (
        'package_created',
        'lesson_attended',
        'attendance_reverted',
        'manual_add',
        'manual_subtract',
        'package_cancelled',
        'correction'
    )),
    description TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (member_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (package_id) REFERENCES member_packages(id) ON DELETE SET NULL,
    FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_credit_transactions_member
ON credit_transactions(member_id, id);

-- Bir katilim kaydinin kredi durumu (dusuldu mu / iade edildi mi)
-- bu index uzerinden net toplam ile bulunur.
CREATE INDEX IF NOT EXISTS idx_credit_transactions_lesson_member
ON credit_transactions(lesson_member_id);
