-- Security stamp: all previously issued sessions and remember cookies are revoked.
ALTER TABLE users ADD COLUMN auth_version INTEGER NOT NULL DEFAULT 1;
DELETE FROM user_tokens;

-- Keep password/role/status changes and revocation in the same DB transaction,
-- including updates made outside the web controller.
CREATE TRIGGER users_revoke_auth_on_change
AFTER UPDATE OF password_hash, role, status ON users
FOR EACH ROW
WHEN OLD.password_hash IS NOT NEW.password_hash
  OR OLD.role IS NOT NEW.role OR OLD.status IS NOT NEW.status
BEGIN
    UPDATE users SET auth_version = OLD.auth_version + 1 WHERE id = NEW.id;
    DELETE FROM user_tokens WHERE user_id = NEW.id;
END;
