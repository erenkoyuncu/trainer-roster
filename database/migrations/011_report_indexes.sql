-- Phase 11 — raporlama icin aralik (range) index'leri.
--
-- Sema DEGISMEZ: kolon, tablo veya constraint eklenmez/kaldirilmaz.
-- Yalnizca EXPLAIN QUERY PLAN ile tam tablo taramasi yaptigi DOGRULANMIS
-- rapor sorgulari icin index eklenir.
--
-- Eklenmeyenler ve nedeni:
--   credit_transactions(member_id, created_at): mevcut idx_credit_transactions_member
--   (member_id, id) uye filtresini zaten karsiliyor ve created_at id ile ayni
--   yonde artiyor. Append-only ve sik yazilan bir tabloya ikinci bir bilesik
--   index eklemek yazma maliyetini bosuna artirirdi.

-- Egitmen + tarih araligi: onceden yalniz trainer_id prefix'i kullaniliyor,
-- egitmenin TUM dersleri taranip tarihe gore filtreleniyordu.
CREATE INDEX IF NOT EXISTS idx_lessons_trainer_start
ON lessons(trainer_id, start_at);

-- Admin kredi defteri donem ozeti: onceden SCAN TABLE credit_transactions.
CREATE INDEX IF NOT EXISTS idx_credit_transactions_created
ON credit_transactions(created_at);

-- Donemde tanimlanan paketler: onceden SCAN TABLE member_packages.
CREATE INDEX IF NOT EXISTS idx_member_packages_created
ON member_packages(created_at);
