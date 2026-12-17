<?php
declare(strict_types=1);

const APP_ROOT = __DIR__ . '/..';
const DATA_DIR = APP_ROOT . '/data';
const DB_PATH = DATA_DIR . '/quest.sqlite';
const UPLOADS_EXHIBITS_DIR = APP_ROOT . '/uploads/exhibits';
const UPLOADS_SELFIES_DIR = APP_ROOT . '/uploads/selfies';

function ensure_runtime_dirs(): void
{
    foreach ([DATA_DIR, UPLOADS_EXHIBITS_DIR, UPLOADS_SELFIES_DIR] as $dir) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
    }
    $htaccess = DATA_DIR . '/.htaccess';
    if (!is_file($htaccess) && is_writable(DATA_DIR)) {
        @file_put_contents($htaccess, "Require all denied\n");
    }
}

function get_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    ensure_runtime_dirs();

    $pdo = new PDO('sqlite:' . DB_PATH, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $pdo->exec('PRAGMA journal_mode=WAL;');
    $pdo->exec('PRAGMA foreign_keys=ON;');
    $pdo->exec('PRAGMA busy_timeout=5000;');

    init_schema($pdo);

    return $pdo;
}

function init_schema(PDO $pdo): void
{
    // Compatible with SQLite 3.31.1+ (no RETURNING, no DROP COLUMN)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS admins (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            display_name TEXT NOT NULL,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL DEFAULT 'moderator',
            created_at TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS exhibits (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            panel_number INTEGER NOT NULL,
            image_slot INTEGER NOT NULL,
            code TEXT NOT NULL UNIQUE,
            title TEXT NOT NULL,
            year_label TEXT NOT NULL DEFAULT '',
            era TEXT NOT NULL DEFAULT '',
            description TEXT NOT NULL DEFAULT '',
            historical_fact TEXT NOT NULL DEFAULT '',
            task_type TEXT NOT NULL DEFAULT 'quiz',
            task_prompt TEXT NOT NULL DEFAULT '',
            task_config TEXT NOT NULL DEFAULT '{}',
            points INTEGER NOT NULL DEFAULT 100,
            image_path TEXT DEFAULT NULL,
            detail_image_path TEXT DEFAULT NULL,
            modern_image_path TEXT DEFAULT NULL,
            audio_path TEXT DEFAULT NULL,
            is_active INTEGER NOT NULL DEFAULT 1,
            updated_at TEXT NOT NULL,
            UNIQUE(panel_number, image_slot)
        );

        CREATE TABLE IF NOT EXISTS sessions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code TEXT NOT NULL UNIQUE,
            title TEXT NOT NULL,
            mode TEXT NOT NULL DEFAULT 'group',
            status TEXT NOT NULL DEFAULT 'lobby',
            created_by INTEGER DEFAULT NULL REFERENCES admins(id) ON DELETE SET NULL,
            task_count INTEGER NOT NULL DEFAULT 10,
            allow_selfie_optin INTEGER NOT NULL DEFAULT 1,
            selfie_retention_minutes INTEGER NOT NULL DEFAULT 30,
            selected_exhibit_ids TEXT DEFAULT NULL,
            started_at TEXT DEFAULT NULL,
            ended_at TEXT DEFAULT NULL,
            selfies_cleaned_at TEXT DEFAULT NULL,
            created_at TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS teams (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            session_id INTEGER NOT NULL REFERENCES sessions(id) ON DELETE CASCADE,
            token TEXT NOT NULL UNIQUE,
            name TEXT NOT NULL,
            avatar_color TEXT NOT NULL DEFAULT '#c8102e',
            exhibit_order TEXT NOT NULL DEFAULT '[]',
            score INTEGER NOT NULL DEFAULT 0,
            completed_count INTEGER NOT NULL DEFAULT 0,
            total_time_sec INTEGER NOT NULL DEFAULT 0,
            finished_at TEXT DEFAULT NULL,
            last_seen_at TEXT NOT NULL,
            created_at TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS team_progress (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            team_id INTEGER NOT NULL REFERENCES teams(id) ON DELETE CASCADE,
            exhibit_id INTEGER NOT NULL REFERENCES exhibits(id) ON DELETE CASCADE,
            status TEXT NOT NULL DEFAULT 'pending',
            attempts INTEGER NOT NULL DEFAULT 0,
            points_earned INTEGER NOT NULL DEFAULT 0,
            duration_sec INTEGER NOT NULL DEFAULT 0,
            answer_data TEXT DEFAULT NULL,
            unlocked_at TEXT DEFAULT NULL,
            completed_at TEXT DEFAULT NULL,
            UNIQUE(team_id, exhibit_id)
        );

        CREATE TABLE IF NOT EXISTS selfies (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            session_id INTEGER NOT NULL REFERENCES sessions(id) ON DELETE CASCADE,
            team_id INTEGER NOT NULL REFERENCES teams(id) ON DELETE CASCADE,
            exhibit_id INTEGER NOT NULL REFERENCES exhibits(id) ON DELETE CASCADE,
            file_path TEXT NOT NULL,
            opt_in_gallery INTEGER NOT NULL DEFAULT 0,
            caption TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL
        );

        CREATE INDEX IF NOT EXISTS idx_teams_session ON teams(session_id);
        CREATE INDEX IF NOT EXISTS idx_progress_team ON team_progress(team_id);
        CREATE INDEX IF NOT EXISTS idx_selfies_session ON selfies(session_id);
        CREATE INDEX IF NOT EXISTS idx_exhibits_panel ON exhibits(panel_number, image_slot);
    ");

    migrate_schema($pdo);
}

function migrate_schema(PDO $pdo): void
{
    $sessionCols = array_column(
        $pdo->query('PRAGMA table_info(sessions)')->fetchAll(),
        'name'
    );
    if (!in_array('group_tag', $sessionCols, true)) {
        $pdo->exec('ALTER TABLE sessions ADD COLUMN group_tag TEXT DEFAULT NULL');
    }
    if (!in_array('is_public_join', $sessionCols, true)) {
        $pdo->exec('ALTER TABLE sessions ADD COLUMN is_public_join INTEGER NOT NULL DEFAULT 1');
    }
    if (!in_array('creator_token', $sessionCols, true)) {
        $pdo->exec('ALTER TABLE sessions ADD COLUMN creator_token TEXT DEFAULT NULL');
    }

    $selfieCols = array_column(
        $pdo->query('PRAGMA table_info(selfies)')->fetchAll(),
        'name'
    );
    if (!in_array('moderation_status', $selfieCols, true)) {
        $pdo->exec("ALTER TABLE selfies ADD COLUMN moderation_status TEXT NOT NULL DEFAULT 'approved'");
    }

    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_sessions_group_tag ON sessions(group_tag, status, created_at)');
}
