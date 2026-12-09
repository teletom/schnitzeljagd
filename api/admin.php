<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/seeder.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$isMultipart = str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data');
$input = $method === 'GET' ? $_GET : ($isMultipart ? $_POST : json_input());
$action = (string) ($input['action'] ?? $_GET['action'] ?? '');
$db = get_db();

// Public auth endpoints
if ($action === 'setup_initial_admin') {
    if ($method !== 'POST') {
        json_response(['error' => 'POST erforderlich.'], 405);
    }
    $count = (int) $db->query('SELECT COUNT(*) FROM admins')->fetchColumn();
    if ($count > 0) {
        json_response(['error' => 'Ersteinrichtung wurde bereits abgeschlossen.'], 403);
    }
    $username = trim((string) ($input['username'] ?? 'admin'));
    $displayName = trim((string) ($input['display_name'] ?? 'Ausstellungsleitung'));
    $password = (string) ($input['password'] ?? '');
    if (!preg_match('/^[a-zA-Z0-9_.-]{3,32}$/', $username) || strlen($password) < 8) {
        json_response(['error' => 'Benutzername (3–32 Zeichen) und Passwort (min. 8 Zeichen) erforderlich.'], 400);
    }
    $stmt = $db->prepare('INSERT INTO admins (username, display_name, password_hash, role, created_at) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$username, $displayName, password_hash($password, PASSWORD_DEFAULT), 'superadmin', gmdate('c')]);
    $admin = login_admin($username, $password);
    json_response(['ok' => true, 'admin' => $admin, 'csrf_token' => csrf_token()], 201);
}

if ($action === 'login') {
    if ($method !== 'POST') {
        json_response(['error' => 'POST erforderlich.'], 405);
    }
    $username = trim((string) ($input['username'] ?? ''));
    $password = (string) ($input['password'] ?? '');
    $admin = login_admin($username, $password);
    if (!$admin) {
        json_response(['error' => 'Benutzername oder Passwort falsch.'], 401);
    }
    json_response(['ok' => true, 'admin' => $admin, 'csrf_token' => csrf_token()]);
}

if ($action === 'logout') {
    logout_admin();
    json_response(['ok' => true]);
}

if ($action === 'me') {
    $admin = current_admin();
    json_response([
        'ok' => true,
        'authenticated' => $admin !== null,
        'admin' => $admin,
        'csrf_token' => $admin ? csrf_token() : null,
    ]);
}

// All remaining actions require admin login
$admin = require_admin_api();
if ($method !== 'GET') {
    verify_csrf();
}

switch ($action) {
    // -------------------------------------------------------------------------
    // Overview: Sessions & Stats
    // -------------------------------------------------------------------------
    case 'list_sessions': {
        $sessions = $db->query("
            SELECT s.*, a.display_name AS creator_name,
                   (SELECT COUNT(*) FROM teams t WHERE t.session_id = s.id) AS team_count,
                   (SELECT COUNT(*) FROM selfies sf WHERE sf.session_id = s.id) AS selfie_count
            FROM sessions s
            LEFT JOIN admins a ON a.id = s.created_by
            ORDER BY s.id DESC
            LIMIT 50
        ")->fetchAll();

        $exhibitCount = (int) $db->query('SELECT COUNT(*) FROM exhibits')->fetchColumn();
        $activeExhibitCount = (int) $db->query('SELECT COUNT(*) FROM exhibits WHERE is_active = 1')->fetchColumn();

        json_response([
            'ok' => true,
            'sessions' => $sessions,
            'stats' => [
                'exhibits_total' => $exhibitCount,
                'exhibits_active' => $activeExhibitCount,
            ],
        ]);
    }

    case 'delete_session': {
        $sessionId = (int) ($input['session_id'] ?? 0);
        if ($sessionId <= 0) {
            json_response(['error' => 'session_id fehlt.'], 400);
        }
        cleanup_expired_selfies($db, $sessionId);
        $db->prepare('DELETE FROM sessions WHERE id = ?')->execute([$sessionId]);
        json_response(['ok' => true]);
    }

    case 'cleanup_selfies': {
        $sessionId = isset($input['session_id']) && (int) $input['session_id'] > 0 ? (int) $input['session_id'] : null;
        $deleted = cleanup_expired_selfies($db, $sessionId);
        json_response(['ok' => true, 'deleted_files' => $deleted]);
    }

    // -------------------------------------------------------------------------
    // Multi-Admin Management
    // -------------------------------------------------------------------------
    case 'list_admins': {
        $rows = $db->query('SELECT id, username, display_name, role, created_at FROM admins ORDER BY id ASC')->fetchAll();
        json_response(['ok' => true, 'admins' => $rows]);
    }

    case 'create_admin': {
        $username = trim((string) ($input['username'] ?? ''));
        $displayName = trim((string) ($input['display_name'] ?? $username));
        $password = (string) ($input['password'] ?? '');
        $role = in_array(($input['role'] ?? 'moderator'), ['superadmin', 'moderator'], true) ? (string) $input['role'] : 'moderator';

        if (!preg_match('/^[a-zA-Z0-9_.-]{3,32}$/', $username)) {
            json_response(['error' => 'Benutzername: 3–32 Zeichen (Buchstaben, Zahlen, . _ -).'], 400);
        }
        if (strlen($password) < 6) {
            json_response(['error' => 'Passwort muss mindestens 6 Zeichen lang sein.'], 400);
        }

        try {
            $stmt = $db->prepare('INSERT INTO admins (username, display_name, password_hash, role, created_at) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$username, $displayName, password_hash($password, PASSWORD_DEFAULT), $role, gmdate('c')]);
        } catch (PDOException) {
            json_response(['error' => 'Dieser Benutzername existiert bereits.'], 409);
        }
        json_response(['ok' => true, 'id' => (int) $db->lastInsertId()], 201);
    }

    case 'change_password': {
        $newPassword = (string) ($input['new_password'] ?? '');
        if (strlen($newPassword) < 6) {
            json_response(['error' => 'Neues Passwort muss mindestens 6 Zeichen lang sein.'], 400);
        }
        $db->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($newPassword, PASSWORD_DEFAULT), (int) $admin['id']]);
        json_response(['ok' => true]);
    }

    case 'delete_admin': {
        $targetId = (int) ($input['admin_id'] ?? 0);
        if ($targetId === (int) $admin['id']) {
            json_response(['error' => 'Du kannst dein eigenes Admin-Konto nicht löschen.'], 400);
        }
        $db->prepare('DELETE FROM admins WHERE id = ?')->execute([$targetId]);
        json_response(['ok' => true]);
    }

    // -------------------------------------------------------------------------
    // Exhibits CRUD (40 Exhibits across 20 Panels)
    // -------------------------------------------------------------------------
    case 'list_exhibits': {
        $rows = $db->query('SELECT * FROM exhibits ORDER BY panel_number ASC, image_slot ASC')->fetchAll();
        foreach ($rows as &$r) {
            $r['task_config'] = json_decode((string) $r['task_config'], true) ?: [];
        }
        json_response(['ok' => true, 'exhibits' => $rows]);
    }

    case 'save_exhibit': {
        $id = (int) ($input['id'] ?? 0);
        $panel = max(1, min(20, (int) ($input['panel_number'] ?? 1)));
        $slot = in_array((int) ($input['image_slot'] ?? 1), [1, 2], true) ? (int) $input['image_slot'] : 1;
        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '') {
            json_response(['error' => 'Titel darf nicht leer sein.'], 400);
        }

        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($input['code'] ?? '')) ?? '');
        if (strlen($code) < 4) {
            $code = unique_exhibit_code($db);
        } else {
            $code = substr($code, 0, 6);
        }

        $allowedTypes = ['quiz', 'detail', 'compare', 'puzzle', 'audio', 'selfie'];
        $taskType = in_array((string) ($input['task_type'] ?? 'quiz'), $allowedTypes, true)
            ? (string) $input['task_type'] : 'quiz';

        $yearLabel = trim((string) ($input['year_label'] ?? ''));
        $era = trim((string) ($input['era'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $historicalFact = trim((string) ($input['historical_fact'] ?? ''));
        $taskPrompt = trim((string) ($input['task_prompt'] ?? ''));
        $points = max(10, min(1000, (int) ($input['points'] ?? 100)));
        $isActive = !isset($input['is_active']) || (string) $input['is_active'] !== '0' ? 1 : 0;

        $taskConfigRaw = $input['task_config'] ?? '{}';
        if (is_array($taskConfigRaw)) {
            $taskConfigJson = json_encode($taskConfigRaw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            $decoded = json_decode((string) $taskConfigRaw, true);
            $taskConfigJson = json_encode(is_array($decoded) ? $decoded : [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        // Preserve existing media paths on update unless replaced by upload
        $existing = null;
        if ($id > 0) {
            $exStmt = $db->prepare('SELECT * FROM exhibits WHERE id = ?');
            $exStmt->execute([$id]);
            $existing = $exStmt->fetch() ?: null;
        }

        $imagePath = $existing['image_path'] ?? null;
        $detailPath = $existing['detail_image_path'] ?? null;
        $modernPath = $existing['modern_image_path'] ?? null;
        $audioPath = $existing['audio_path'] ?? null;

        $slug = sprintf('p%02d-s%d', $panel, $slot);
        if (isset($_FILES['image_file']) && ($_FILES['image_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $imagePath = save_exhibit_upload($_FILES['image_file'], $slug . '-historic', 'image');
        }
        if (isset($_FILES['detail_file']) && ($_FILES['detail_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $detailPath = save_exhibit_upload($_FILES['detail_file'], $slug . '-detail', 'image');
        }
        if (isset($_FILES['modern_file']) && ($_FILES['modern_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $modernPath = save_exhibit_upload($_FILES['modern_file'], $slug . '-modern', 'image');
        }
        if (isset($_FILES['audio_file']) && ($_FILES['audio_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $audioPath = save_exhibit_upload($_FILES['audio_file'], $slug . '-audio', 'audio');
        }

        $now = gmdate('c');
        try {
            if ($id > 0 && $existing) {
                $stmt = $db->prepare("
                    UPDATE exhibits SET
                        panel_number = ?, image_slot = ?, code = ?, title = ?, year_label = ?, era = ?,
                        description = ?, historical_fact = ?, task_type = ?, task_prompt = ?, task_config = ?,
                        points = ?, image_path = ?, detail_image_path = ?, modern_image_path = ?, audio_path = ?,
                        is_active = ?, updated_at = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    $panel, $slot, $code, $title, $yearLabel, $era,
                    $description, $historicalFact, $taskType, $taskPrompt, $taskConfigJson,
                    $points, $imagePath, $detailPath, $modernPath, $audioPath,
                    $isActive, $now, $id,
                ]);
            } else {
                $stmt = $db->prepare("
                    INSERT INTO exhibits (
                        panel_number, image_slot, code, title, year_label, era,
                        description, historical_fact, task_type, task_prompt, task_config,
                        points, image_path, detail_image_path, modern_image_path, audio_path,
                        is_active, updated_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $panel, $slot, $code, $title, $yearLabel, $era,
                    $description, $historicalFact, $taskType, $taskPrompt, $taskConfigJson,
                    $points, $imagePath, $detailPath, $modernPath, $audioPath,
                    $isActive, $now,
                ]);
                $id = (int) $db->lastInsertId();
            }
        } catch (PDOException $e) {
            json_response(['error' => 'Speichern fehlgeschlagen (Tafel/Slot oder Code bereits vergeben): ' . $e->getMessage()], 409);
        }

        $saved = $db->prepare('SELECT * FROM exhibits WHERE id = ?');
        $saved->execute([$id]);
        $row = $saved->fetch();
        if ($row) {
            $row['task_config'] = json_decode((string) $row['task_config'], true) ?: [];
        }
        json_response(['ok' => true, 'exhibit' => $row]);
    }

    case 'delete_exhibit': {
        $id = (int) ($input['id'] ?? 0);
        if ($id <= 0) {
            json_response(['error' => 'Exponat-ID fehlt.'], 400);
        }
        $db->prepare('DELETE FROM exhibits WHERE id = ?')->execute([$id]);
        json_response(['ok' => true]);
    }

    // -------------------------------------------------------------------------
    // Test Data Generator (40 realistic exhibits + preview assets)
    // -------------------------------------------------------------------------
    case 'seed_demo': {
        $overwrite = !empty($input['overwrite']);
        $result = seed_demo_exhibits($db, $overwrite);
        json_response(['ok' => true] + $result);
    }

    default:
        json_response(['error' => 'Unbekannte Aktion für api/admin.php'], 400);
}

function save_exhibit_upload(array $file, string $prefix, string $kind): string
{
    $maxBytes = $kind === 'audio' ? 15 * 1024 * 1024 : 6 * 1024 * 1024;
    if ((int) ($file['size'] ?? 0) > $maxBytes) {
        json_response(['error' => 'Datei überschreitet das Größenlimit.'], 413);
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']) ?: '';

    if ($kind === 'image') {
        $ext = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/svg+xml' => 'svg',
            default => null,
        };
    } else {
        $ext = match ($mime) {
            'audio/mpeg', 'audio/mp3' => 'mp3',
            'audio/wav', 'audio/x-wav', 'audio/vnd.wave' => 'wav',
            'audio/ogg', 'application/ogg' => 'ogg',
            'audio/mp4', 'audio/x-m4a', 'audio/aac' => 'm4a',
            default => null,
        };
    }

    if ($ext === null) {
        json_response(['error' => "Nicht erlaubter Dateityp ({$mime})."], 400);
    }

    ensure_runtime_dirs();
    $fileName = $prefix . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
    $relPath = 'uploads/exhibits/' . $fileName;
    $dest = APP_ROOT . '/' . $relPath;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        json_response(['error' => 'Upload konnte nicht gespeichert werden.'], 500);
    }
    return $relPath;
}
