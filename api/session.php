<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/seeder.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$input = $method === 'GET' ? $_GET : json_input();
$action = (string) ($input['action'] ?? $_GET['action'] ?? '');
$db = get_db();

// Auto-seed demo exhibits if DB has zero exhibits so fresh installs are immediately playable
$exhibitCount = (int) $db->query('SELECT COUNT(*) FROM exhibits')->fetchColumn();
if ($exhibitCount === 0 && in_array($action, ['create', 'start_free', 'join'], true)) {
    seed_demo_exhibits($db, false);
}

switch ($action) {
    // -------------------------------------------------------------------------
    // Admin: Create new moderated group session
    // -------------------------------------------------------------------------
    case 'create': {
        if ($method !== 'POST') {
            json_response(['error' => 'POST erforderlich.'], 405);
        }
        $admin = require_admin_api();
        verify_csrf();

        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '') {
            $title = 'Ausstellungs-Quest ' . date('d.m.Y H:i');
        }
        $taskCount = max(1, min(40, (int) ($input['task_count'] ?? 10)));
        $allowSelfie = !empty($input['allow_selfie_optin']) ? 1 : 0;
        $retention = max(0, min(1440, (int) ($input['selfie_retention_minutes'] ?? 30)));
        $selectedIds = null;
        if (isset($input['selected_exhibit_ids']) && is_array($input['selected_exhibit_ids']) && count($input['selected_exhibit_ids']) > 0) {
            $cleanIds = array_values(array_unique(array_filter(array_map('intval', $input['selected_exhibit_ids']), static fn(int $v): bool => $v > 0)));
            if (count($cleanIds) > 0) {
                $selectedIds = json_encode($cleanIds);
                $taskCount = min($taskCount, count($cleanIds));
            }
        }

        $code = unique_session_code($db);
        $now = gmdate('c');
        $stmt = $db->prepare("
            INSERT INTO sessions (code, title, mode, status, created_by, task_count, allow_selfie_optin, selfie_retention_minutes, selected_exhibit_ids, created_at)
            VALUES (?, ?, 'group', 'lobby', ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$code, $title, (int) $admin['id'], $taskCount, $allowSelfie, $retention, $selectedIds, $now]);
        $sessionId = (int) $db->lastInsertId();

        json_response([
            'ok' => true,
            'session' => fetch_session_by_id($db, $sessionId),
        ], 201);
    }

    // -------------------------------------------------------------------------
    // Player: Join existing group session by code
    // -------------------------------------------------------------------------
    case 'join': {
        if ($method !== 'POST') {
            json_response(['error' => 'POST erforderlich.'], 405);
        }
        $code = strtoupper(trim((string) ($input['session_code'] ?? $input['code'] ?? '')));
        $teamName = trim((string) ($input['team_name'] ?? ''));

        if ($code === '' || strlen($code) < 3) {
            json_response(['error' => 'Bitte einen gültigen Session-Code eingeben.'], 400);
        }
        if ($teamName === '') {
            $teamName = 'Team ' . generate_code(2);
        }
        $teamName = mb_substr($teamName, 0, 32);

        $stmt = $db->prepare('SELECT * FROM sessions WHERE code = ?');
        $stmt->execute([$code]);
        $session = $stmt->fetch();
        if (!$session) {
            json_response(['error' => 'Session-Code nicht gefunden. Bitte Code prüfen.'], 404);
        }
        if ($session['status'] === 'finished') {
            json_response(['error' => 'Diese Session ist bereits beendet.'], 409);
        }

        $team = create_team_in_session($db, $session, $teamName);
        json_response([
            'ok' => true,
            'session' => sanitize_session_for_player($session),
            'team' => $team,
        ], 201);
    }

    // -------------------------------------------------------------------------
    // Player: Start Free Mode (individual / unmoderated exploration)
    // -------------------------------------------------------------------------
    case 'start_free': {
        if ($method !== 'POST') {
            json_response(['error' => 'POST erforderlich.'], 405);
        }
        $teamName = trim((string) ($input['team_name'] ?? ''));
        if ($teamName === '') {
            $teamName = 'Entdecker:in';
        }
        $teamName = mb_substr($teamName, 0, 32);
        $taskCount = max(4, min(40, (int) ($input['task_count'] ?? 10)));

        $code = 'F' . generate_code(3);
        $check = $db->prepare('SELECT 1 FROM sessions WHERE code = ?');
        while (true) {
            $check->execute([$code]);
            if (!$check->fetchColumn()) {
                break;
            }
            $code = 'F' . generate_code(4);
        }

        $now = gmdate('c');
        $stmt = $db->prepare("
            INSERT INTO sessions (code, title, mode, status, created_by, task_count, allow_selfie_optin, selfie_retention_minutes, started_at, created_at)
            VALUES (?, ?, 'free', 'active', NULL, ?, 0, 15, ?, ?)
        ");
        $stmt->execute([$code, 'Freier Modus – ' . $teamName, $taskCount, $now, $now]);
        $sessionId = (int) $db->lastInsertId();
        $session = fetch_session_by_id($db, $sessionId);
        $team = create_team_in_session($db, $session, $teamName);

        json_response([
            'ok' => true,
            'session' => sanitize_session_for_player($session),
            'team' => $team,
        ], 201);
    }

    // -------------------------------------------------------------------------
    // Player: Poll Lobby / Session Status (every 2-3s)
    // -------------------------------------------------------------------------
    case 'status': {
        $token = trim((string) ($input['team_token'] ?? ''));
        $code = strtoupper(trim((string) ($input['session_code'] ?? '')));

        $team = null;
        $session = null;

        if ($token !== '') {
            $tStmt = $db->prepare('SELECT * FROM teams WHERE token = ?');
            $tStmt->execute([$token]);
            $team = $tStmt->fetch() ?: null;
            if (!$team) {
                json_response(['error' => 'Team-Token ungültig oder Session entfernt.'], 404);
            }
            $db->prepare('UPDATE teams SET last_seen_at = ? WHERE id = ?')->execute([gmdate('c'), (int) $team['id']]);
            $session = fetch_session_by_id($db, (int) $team['session_id']);
        } elseif ($code !== '') {
            $sStmt = $db->prepare('SELECT * FROM sessions WHERE code = ?');
            $sStmt->execute([$code]);
            $session = $sStmt->fetch() ?: null;
        }

        if (!$session) {
            json_response(['error' => 'Session nicht gefunden.'], 404);
        }

        $teamsStmt = $db->prepare("
            SELECT id, name, avatar_color, score, completed_count, total_time_sec, finished_at, last_seen_at
            FROM teams
            WHERE session_id = ?
            ORDER BY score DESC, completed_count DESC, total_time_sec ASC, id ASC
        ");
        $teamsStmt->execute([(int) $session['id']]);
        $teams = $teamsStmt->fetchAll();

        $totalTasks = $team ? count(json_decode((string) $team['exhibit_order'], true) ?: []) : (int) $session['task_count'];

        json_response([
            'ok' => true,
            'server_time' => gmdate('c'),
            'session' => sanitize_session_for_player($session),
            'team' => $team ? [
                'id' => (int) $team['id'],
                'token' => $team['token'],
                'name' => $team['name'],
                'avatar_color' => $team['avatar_color'],
                'score' => (int) $team['score'],
                'completed_count' => (int) $team['completed_count'],
                'total_tasks' => $totalTasks,
                'total_time_sec' => (int) $team['total_time_sec'],
                'finished_at' => $team['finished_at'],
            ] : null,
            'teams' => $teams,
        ]);
    }

    // -------------------------------------------------------------------------
    // Player or Admin: Rename Team
    // -------------------------------------------------------------------------
    case 'rename_team': {
        if ($method !== 'POST') {
            json_response(['error' => 'POST erforderlich.'], 405);
        }
        $newName = trim((string) ($input['name'] ?? $input['team_name'] ?? ''));
        if ($newName === '' || mb_strlen($newName) < 2) {
            json_response(['error' => 'Teamname muss mindestens 2 Zeichen lang sein.'], 400);
        }
        $newName = mb_substr($newName, 0, 32);

        $token = trim((string) ($input['team_token'] ?? ''));
        if ($token !== '') {
            $stmt = $db->prepare('SELECT id, session_id FROM teams WHERE token = ?');
            $stmt->execute([$token]);
            $team = $stmt->fetch();
            if (!$team) {
                json_response(['error' => 'Team nicht gefunden.'], 404);
            }
            $db->prepare('UPDATE teams SET name = ?, last_seen_at = ? WHERE id = ?')
                ->execute([$newName, gmdate('c'), (int) $team['id']]);
            json_response(['ok' => true, 'team_id' => (int) $team['id'], 'name' => $newName]);
        }

        // Otherwise allow authenticated Admin to rename any team
        require_admin_api();
        verify_csrf();
        $teamId = (int) ($input['team_id'] ?? 0);
        if ($teamId <= 0) {
            json_response(['error' => 'team_id oder team_token erforderlich.'], 400);
        }
        $db->prepare('UPDATE teams SET name = ? WHERE id = ?')->execute([$newName, $teamId]);
        json_response(['ok' => true, 'team_id' => $teamId, 'name' => $newName]);
    }

    // -------------------------------------------------------------------------
    // Admin: Start Session (Lobby -> Active)
    // -------------------------------------------------------------------------
    case 'start': {
        if ($method !== 'POST') {
            json_response(['error' => 'POST erforderlich.'], 405);
        }
        require_admin_api();
        verify_csrf();
        $sessionId = (int) ($input['session_id'] ?? 0);
        $session = fetch_session_by_id($db, $sessionId);
        if (!$session) {
            json_response(['error' => 'Session nicht gefunden.'], 404);
        }
        $now = gmdate('c');
        $db->prepare("UPDATE sessions SET status = 'active', started_at = COALESCE(started_at, ?) WHERE id = ?")
            ->execute([$now, $sessionId]);
        json_response(['ok' => true, 'session' => fetch_session_by_id($db, $sessionId)]);
    }

    // -------------------------------------------------------------------------
    // Admin: Finish Session (Active/Lobby -> Finished + optional immediate selfie cleanup)
    // -------------------------------------------------------------------------
    case 'finish': {
        if ($method !== 'POST') {
            json_response(['error' => 'POST erforderlich.'], 405);
        }
        require_admin_api();
        verify_csrf();
        $sessionId = (int) ($input['session_id'] ?? 0);
        $cleanupNow = !empty($input['cleanup_selfies_now']);
        $session = fetch_session_by_id($db, $sessionId);
        if (!$session) {
            json_response(['error' => 'Session nicht gefunden.'], 404);
        }
        $now = gmdate('c');
        $db->prepare("UPDATE sessions SET status = 'finished', ended_at = COALESCE(ended_at, ?) WHERE id = ?")
            ->execute([$now, $sessionId]);

        $deletedSelfies = 0;
        if ($cleanupNow || (int) $session['selfie_retention_minutes'] === 0) {
            $deletedSelfies = cleanup_expired_selfies($db, $sessionId);
        }
        json_response([
            'ok' => true,
            'deleted_selfies' => $deletedSelfies,
            'session' => fetch_session_by_id($db, $sessionId),
        ]);
    }

    // -------------------------------------------------------------------------
    // Admin: Live Dashboard Polling Payload
    // -------------------------------------------------------------------------
    case 'dashboard': {
        require_admin_api();
        $sessionId = (int) ($input['session_id'] ?? 0);
        if ($sessionId <= 0 && !empty($input['code'])) {
            $sStmt = $db->prepare('SELECT id FROM sessions WHERE code = ?');
            $sStmt->execute([strtoupper(trim((string) $input['code']))]);
            $sessionId = (int) $sStmt->fetchColumn();
        }
        $session = fetch_session_by_id($db, $sessionId);
        if (!$session) {
            json_response(['error' => 'Session nicht gefunden.'], 404);
        }

        $teamsStmt = $db->prepare("
            SELECT t.id, t.name, t.avatar_color, t.score, t.completed_count, t.total_time_sec,
                   t.exhibit_order, t.finished_at, t.last_seen_at,
                   (SELECT e.panel_number FROM team_progress tp
                    JOIN exhibits e ON e.id = tp.exhibit_id
                    WHERE tp.team_id = t.id AND tp.status = 'unlocked'
                    ORDER BY tp.unlocked_at DESC LIMIT 1) AS current_panel
            FROM teams t
            WHERE t.session_id = ?
            ORDER BY t.score DESC, t.completed_count DESC, t.total_time_sec ASC, t.id ASC
        ");
        $teamsStmt->execute([$sessionId]);
        $teamsRaw = $teamsStmt->fetchAll();

        $teams = [];
        foreach ($teamsRaw as $t) {
            $order = json_decode((string) $t['exhibit_order'], true) ?: [];
            $totalTasks = max(1, count($order));
            $teams[] = [
                'id' => (int) $t['id'],
                'name' => $t['name'],
                'avatar_color' => $t['avatar_color'],
                'score' => (int) $t['score'],
                'completed_count' => (int) $t['completed_count'],
                'total_tasks' => $totalTasks,
                'progress_pct' => (int) round(((int) $t['completed_count'] / $totalTasks) * 100),
                'total_time_sec' => (int) $t['total_time_sec'],
                'current_panel' => $t['current_panel'] !== null ? (int) $t['current_panel'] : null,
                'finished' => $t['finished_at'] !== null,
                'last_seen_at' => $t['last_seen_at'],
            ];
        }

        // Only opt-in selfies are displayed in the live gallery
        $selfieStmt = $db->prepare("
            SELECT s.id, s.file_path, s.caption, s.created_at,
                   t.name AS team_name, t.avatar_color,
                   e.panel_number, e.image_slot, e.title AS exhibit_title
            FROM selfies s
            JOIN teams t ON t.id = s.team_id
            JOIN exhibits e ON e.id = s.exhibit_id
            WHERE s.session_id = ? AND s.opt_in_gallery = 1
            ORDER BY s.created_at DESC
            LIMIT 24
        ");
        $selfieStmt->execute([$sessionId]);
        $selfies = $selfieStmt->fetchAll();

        $totalSelfies = (int) $db->query("SELECT COUNT(*) FROM selfies WHERE session_id = {$sessionId}")->fetchColumn();

        json_response([
            'ok' => true,
            'server_time' => gmdate('c'),
            'session' => $session,
            'teams' => $teams,
            'selfies' => $selfies,
            'total_selfies' => $totalSelfies,
        ]);
    }

    default:
        json_response(['error' => 'Unbekannte Aktion für api/session.php'], 400);
}

function fetch_session_by_id(PDO $db, int $sessionId): ?array
{
    $stmt = $db->prepare('SELECT * FROM sessions WHERE id = ?');
    $stmt->execute([$sessionId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function sanitize_session_for_player(array $session): array
{
    return [
        'id' => (int) $session['id'],
        'code' => $session['code'],
        'title' => $session['title'],
        'mode' => $session['mode'],
        'status' => $session['status'],
        'task_count' => (int) $session['task_count'],
        'allow_selfie_optin' => (bool) $session['allow_selfie_optin'],
        'started_at' => $session['started_at'],
        'ended_at' => $session['ended_at'],
    ];
}

function create_team_in_session(PDO $db, array $session, string $teamName): array
{
    $sessionId = (int) $session['id'];
    $countStmt = $db->prepare('SELECT COUNT(*) FROM teams WHERE session_id = ?');
    $countStmt->execute([$sessionId]);
    $teamIdx = (int) $countStmt->fetchColumn();

    $order = generate_team_exhibit_order($db, $session);
    $token = bin2hex(random_bytes(16));
    $color = pick_team_color($teamIdx);
    $now = gmdate('c');

    $stmt = $db->prepare("
        INSERT INTO teams (session_id, token, name, avatar_color, exhibit_order, last_seen_at, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $sessionId,
        $token,
        $teamName,
        $color,
        json_encode($order),
        $now,
        $now,
    ]);
    $teamId = (int) $db->lastInsertId();

    $progStmt = $db->prepare("
        INSERT INTO team_progress (team_id, exhibit_id, status) VALUES (?, ?, 'pending')
    ");
    foreach ($order as $exId) {
        $progStmt->execute([$teamId, $exId]);
    }

    return [
        'id' => $teamId,
        'token' => $token,
        'name' => $teamName,
        'avatar_color' => $color,
        'score' => 0,
        'completed_count' => 0,
        'total_tasks' => count($order),
    ];
}
