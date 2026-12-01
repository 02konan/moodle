-- Historique : participation aux QCM relevée dans Moodle (carnet de notes du groupe GP/<cohorte>). Idempotent.
ALTER TABLE quiz_schedules ADD COLUMN IF NOT EXISTS moodle_members INT UNSIGNED NULL DEFAULT NULL;
ALTER TABLE quiz_schedules ADD COLUMN IF NOT EXISTS moodle_done INT UNSIGNED NULL DEFAULT NULL;
ALTER TABLE quiz_schedules ADD COLUMN IF NOT EXISTS moodle_stats_at DATETIME NULL DEFAULT NULL;
