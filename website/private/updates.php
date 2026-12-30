<?php
declare(strict_types=1);

// Brings an older database up to date. Nothing here ever deletes or rewrites what people added,
// and each step is skipped when it is already in place, so it is safe to run again.

const DATABASE_VERSION = 2;

function databaseVersion(): int
{
    try {
        return (int)value("SELECT fact FROM site_facts WHERE name = 'database_version'");
    } catch (PDOException) {
        return 0;
    }
}

function hasColumn(string $table, string $column): bool
{
    return (bool)value('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [$table, $column]);
}

function updateDatabase(): void
{
    if (databaseVersion() >= DATABASE_VERSION) {
        return;
    }
    // Only one visitor's request does the work. The others wait for it.
    if ((int)value("SELECT GET_LOCK(CONCAT(DATABASE(), '-update'), 20)") !== 1) {
        return;
    }
    try {
        if (databaseVersion() >= DATABASE_VERSION || !hasColumn('users', 'id')) {
            return;
        }
        // Leader invitations use the same table as member invitations.
        $columns = [
            'role' => "ENUM('keeper','helper','member') NOT NULL DEFAULT 'member'",
            'email' => "VARCHAR(190) NOT NULL DEFAULT ''",
            'role_title' => "VARCHAR(190) NOT NULL DEFAULT ''",
            'directory_used' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'person_reached' => "VARCHAR(255) NOT NULL DEFAULT ''",
        ];
        foreach ($columns as $name => $type) {
            if (!hasColumn('nation_invites', $name)) {
                db()->exec("ALTER TABLE nation_invites ADD COLUMN $name $type");
            }
        }
        // A nation's language can now also be shown to its members only.
        if (!str_contains((string)value("SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'languages' AND column_name = 'visibility'"), 'members')) {
            db()->exec("ALTER TABLE languages MODIFY visibility ENUM('public','private','members') NOT NULL DEFAULT 'public'");
        }
        db()->exec('CREATE TABLE IF NOT EXISTS password_resets (user_id INT UNSIGNED NOT NULL PRIMARY KEY, token_hash CHAR(64) CHARACTER SET ascii NOT NULL UNIQUE, expires_at DATETIME NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        // A trade pidgin built on Basque, a European language. Hidden, not deleted: Admin > Content can show it again.
        run("UPDATE languages SET hidden_by_admin = 1 WHERE glottocode = 'basq1252' AND owner_id IS NULL AND official = 0");
        db()->exec('CREATE TABLE IF NOT EXISTS site_facts (name VARCHAR(60) CHARACTER SET ascii NOT NULL PRIMARY KEY, fact VARCHAR(190) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        run("INSERT INTO site_facts (name, fact) VALUES ('database_version', ?) ON DUPLICATE KEY UPDATE fact = VALUES(fact)", [DATABASE_VERSION]);
    } catch (PDOException $x) {
        // The rest of the site keeps working. Admin > Overview shows that this needs fixing.
        error_log('Database update: ' . $x->getMessage());
    } finally {
        value("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '-update'))");
    }
}
