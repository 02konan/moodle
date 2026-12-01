-- Les inscriptions arrivent aussi par un autre lien qui écrit directement dans la base sans fournir les dates :
-- on remet les valeurs par défaut de la base (CURRENT_TIMESTAMP, ON UPDATE pour updated_at).
-- Le serveur de base est à l'heure d'Abidjan (TZ dans docker-compose.yml) ; l'application continue d'écrire
-- ses dates elle-même (now_sql). Idempotent.
ALTER TABLE students         MODIFY created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP;
ALTER TABLE admins           MODIFY created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP;
ALTER TABLE course_overrides MODIFY updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE course_plans     MODIFY created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                             MODIFY updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE quiz_schedules   MODIFY created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                             MODIFY updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
