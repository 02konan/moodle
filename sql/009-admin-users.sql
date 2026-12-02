-- Utilisateurs du backoffice : nom affiché et dernière connexion. Idempotent.
ALTER TABLE admins ADD COLUMN IF NOT EXISTS fullname VARCHAR(150) NOT NULL DEFAULT '';
ALTER TABLE admins ADD COLUMN IF NOT EXISTS last_login_at DATETIME NULL DEFAULT NULL;
