-- Run from the project root: sqlite3 path/to/new.db < database/install.sql
-- Tworzy strukturę nowej bazy SQLite i wypełnia ją katalogiem startowym ćwiczeń.
.bail on
PRAGMA foreign_keys = ON;
BEGIN IMMEDIATE;
.read database/schema.sql
.read database/exercises.sql
-- The SQL schema already includes the initial Doctrine migration.
INSERT INTO doctrine_migration_versions (version, executed_at, execution_time)
VALUES ('DoctrineMigrations\Version20261126183121', CURRENT_TIMESTAMP, 0);
COMMIT;
