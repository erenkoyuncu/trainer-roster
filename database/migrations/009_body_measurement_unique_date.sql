-- Bir uye + bir gun = en fazla BIR olcum kaydi.
--
-- 005_tracking.sql degistirilmedi; kural yeni bir migration ile eklenir.
-- Mevcut idx_body_measurements_user_date (non-unique) korunur: history
-- sorgulari onu kullanmaya devam eder, bu index ise duplicate'e karsi
-- son guvenlik katmanidir (es zamanli INSERT yarisinda ikinci kayit
-- database seviyesinde reddedilir).
--
-- NOT: Ayni (user_id, measurement_date) icin birden fazla satir varsa bu
-- ifade hata verir ve migrate.php islemi geri alip durur. Boyle bir durumda
-- veri SILINMEDEN once duplicate temizligi yapilmalidir.

CREATE UNIQUE INDEX IF NOT EXISTS uq_body_measurements_user_date
ON body_measurements(user_id, measurement_date);
