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
if ($exhibitCount === 0 && (in_array($action, ['create', 'start_free', 'join', 'quick_start', 'create_self_group'], true) || !empty($input['exhibit_code']))) {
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
            INSERT INTO sessions (code, title, mode, status, created_by, task_count, allow_selfie_optin, selfie_retention_minutes, is_public_join, started_at, created_at)
            VALUES (?, ?, 'free', 'active', NULL, ?, 1, 15, 0, ?, ?)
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
    // Public: List currently active open groups + optional Scan-to-Start exhibit preview
    // -------------------------------------------------------------------------
    case 'active_groups': {
        $cutoff = gmdate('c', time() - 8 * 3600);
        $stmt = $db->prepare("
            SELECT s.id, s.code, s.title, s.group_tag, s.mode, s.status, s.task_count, s.allow_selfie_optin, s.created_at,
                   (SELECT COUNT(*) FROM teams t WHERE t.session_id = s.id) AS team_count
            FROM sessions s
            WHERE s.is_public_join = 1
              AND s.status IN ('lobby', 'active')
              AND s.mode IN ('self_group', 'group')
              AND s.created_at >= ?
            ORDER BY s.id DESC
            LIMIT 12
        ");
        $stmt->execute([$cutoff]);
        $groups = array_map(static fn(array $r): array => [
            'id' => (int) $r['id'],
            'code' => $r['code'],
            'title' => $r['title'],
            'group_tag' => $r['group_tag'],
            'mode' => $r['mode'],
            'status' => $r['status'],
            'task_count' => (int) $r['task_count'],
            'allow_selfie_optin' => (bool) $r['allow_selfie_optin'],
            'team_count' => (int) $r['team_count'],
            'created_at' => $r['created_at'],
        ], $stmt->fetchAll());

        $exhibitPreview = null;
        $rawExCode = trim((string) ($input['exhibit_code'] ?? ''));
        if ($rawExCode !== '') {
            $exCode = extract_exhibit_code($rawExCode);
            if ($exCode !== '') {
                $eStmt = $db->prepare('SELECT id, code, panel_number, image_slot, title, year_label, task_type FROM exhibits WHERE code = ? AND is_active = 1');
                $eStmt->execute([$exCode]);
                $ex = $eStmt->fetch();
                if ($ex) {
                    $slotLetter = ((int) $ex['image_slot'] === 1) ? 'A' : 'B';
                    $exhibitPreview = [
                        'id' => (int) $ex['id'],
                        'code' => $ex['code'],
                        'panel_number' => (int) $ex['panel_number'],
                        'image_slot' => (int) $ex['image_slot'],
                        'panel_label' => 'Tafel ' . $ex['panel_number'] . $slotLetter,
                        'title' => $ex['title'],
                        'year_label' => $ex['year_label'],
                        'task_type_label' => task_type_label((string) $ex['task_type']),
                    ];
                }
            }
        }

        json_response([
            'ok' => true,
            'groups' => $groups,
            'exhibit_preview' => $exhibitPreview,
        ]);
    }

    // -------------------------------------------------------------------------
    // Player: Zero-Friction Quick Start (Solo, Class-Tag Auto-Group, Code-Join, Scan-to-Start)
    // -------------------------------------------------------------------------
    case 'quick_start': {
        if ($method !== 'POST') {
            json_response(['error' => 'POST erforderlich.'], 405);
        }
        $teamName = trim((string) ($input['team_name'] ?? ''));
        if ($teamName === '') {
            $teamName = random_team_name();
        }
        $teamName = mb_substr($teamName, 0, 32);

        $groupInput = trim((string) ($input['group_input'] ?? ''));
        $taskCount = max(4, min(40, (int) ($input['task_count'] ?? 10)));
        $exhibitCodeRaw = trim((string) ($input['exhibit_code'] ?? ''));
        $now = gmdate('c');

        $session = null;

        if ($groupInput !== '') {
            // 1. Exact session code match
            $upperCode = strtoupper($groupInput);
            $sStmt = $db->prepare("SELECT * FROM sessions WHERE code = ? AND status != 'finished' LIMIT 1");
            $sStmt->execute([$upperCode]);
            $session = $sStmt->fetch() ?: null;

            // 2. Normalized group_tag match among recent active/lobby self_groups (12h window)
            if (!$session) {
                $tag = normalize_group_tag($groupInput);
                if ($tag === '') {
                    json_response(['error' => 'Bitte gib ein Gruppen-Kürzel mit mindestens 2 Zeichen (z. B. 4B) oder einen gültigen Gruppen-Code ein.'], 400);
                }
                $cutoff = gmdate('c', time() - 12 * 3600);
                $tStmt = $db->prepare("
                    SELECT * FROM sessions
                    WHERE group_tag = ? AND mode IN ('self_group', 'group') AND is_public_join = 1 AND status IN ('lobby', 'active') AND created_at >= ?
                    ORDER BY id DESC LIMIT 1
                ");
                $tStmt->execute([$tag, $cutoff]);
                $session = $tStmt->fetch() ?: null;

                // 3. Auto-create new open self_group for this class/group tag
                if (!$session) {
                    $code = unique_session_code($db);
                    $title = mb_substr($groupInput, 0, 40);
                    $ins = $db->prepare("
                        INSERT INTO sessions (code, title, mode, status, created_by, task_count, allow_selfie_optin, selfie_retention_minutes, group_tag, is_public_join, started_at, created_at)
                        VALUES (?, ?, 'self_group', 'active', NULL, ?, 1, 180, ?, 1, ?, ?)
                    ");
                    $ins->execute([$code, $title, $taskCount, $tag, $now, $now]);
                    $session = fetch_session_by_id($db, (int) $db->lastInsertId());
                }
            }
        } else {
            // Individual solo exploration
            $code = unique_session_code($db);
            $ins = $db->prepare("
                INSERT INTO sessions (code, title, mode, status, created_by, task_count, allow_selfie_optin, selfie_retention_minutes, is_public_join, started_at, created_at)
                VALUES (?, ?, 'free', 'active', NULL, ?, 1, 15, 0, ?, ?)
            ");
            $ins->execute([$code, 'Einzel-Tour – ' . $teamName, $taskCount, $now, $now]);
            $session = fetch_session_by_id($db, (int) $db->lastInsertId());
        }

        $team = create_team_in_session($db, $session, $teamName);
        $unlockedExhibitId = null;

        if ($exhibitCodeRaw !== '' && $session['status'] === 'active') {
            $exCode = extract_exhibit_code($exhibitCodeRaw);
            if ($exCode !== '') {
                $eStmt = $db->prepare('SELECT id FROM exhibits WHERE code = ? AND is_active = 1');
                $eStmt->execute([$exCode]);
                $exId = (int) $eStmt->fetchColumn();
                if ($exId > 0) {
                    $allowed = true;
                    if (!empty($session['selected_exhibit_ids'])) {
                        $sel = json_decode((string) $session['selected_exhibit_ids'], true);
                        if (is_array($sel) && count($sel) > 0 && !in_array($exId, array_map('intval', $sel), true)) {
                            $allowed = false;
                        }
                    }
                    if ($allowed) {
                        unlock_exhibit_for_team($db, (int) $team['id'], $exId);
                        $unlockedExhibitId = $exId;
                    }
                }
            }
        }

        json_response([
            'ok' => true,
            'session' => sanitize_session_for_player($session),
            'team' => $team,
            'unlocked_exhibit_id' => $unlockedExhibitId,
        ], 201);
    }

    // -------------------------------------------------------------------------
    // Public: Self-Service Group Creation (without Admin Login, Way B)
    // -------------------------------------------------------------------------
    case 'create_self_group': {
        if ($method !== 'POST') {
            json_response(['error' => 'POST erforderlich.'], 405);
        }
        $title = trim((string) ($input['title'] ?? ''));
        if ($title === '') {
            $title = 'Gruppe ' . date('H:i');
        }
        $title = mb_substr($title, 0, 40);
        $taskCount = max(4, min(40, (int) ($input['task_count'] ?? 10)));
        $waitInLobby = !empty($input['wait_in_lobby']);
        $allowSelfieOptin = !isset($input['allow_selfie_optin']) || !empty($input['allow_selfie_optin']) ? 1 : 0;
        $isPublicJoin = !isset($input['is_public_join']) || !empty($input['is_public_join']) ? 1 : 0;
        $joinAsTeam = !empty($input['join_as_team']);

        $code = unique_session_code($db);
        $creatorToken = bin2hex(random_bytes(16));
        $groupTag = normalize_group_tag($title);
        $status = $waitInLobby ? 'lobby' : 'active';
        $now = gmdate('c');
        $startedAt = $waitInLobby ? null : $now;

        $stmt = $db->prepare("
            INSERT INTO sessions (
                code, title, mode, status, created_by, task_count, allow_selfie_optin,
                selfie_retention_minutes, group_tag, is_public_join, creator_token, started_at, created_at
            ) VALUES (?, ?, 'self_group', ?, NULL, ?, ?, 180, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $code,
            $title,
            $status,
            $taskCount,
            $allowSelfieOptin,
            $groupTag !== '' ? $groupTag : null,
            $isPublicJoin,
            $creatorToken,
            $startedAt,
            $now,
        ]);
        $session = fetch_session_by_id($db, (int) $db->lastInsertId());

        $team = null;
        if ($joinAsTeam) {
            $tName = trim((string) ($input['team_name'] ?? ''));
            if ($tName === '') {
                $tName = random_team_name();
            }
            $tName = mb_substr($tName, 0, 32);
            $team = create_team_in_session($db, $session, $tName);
        }

        json_response([
            'ok' => true,
            'session' => sanitize_session_for_player($session),
            'creator_token' => $creatorToken,
            'team' => $team,
        ], 201);
    }

    // -------------------------------------------------------------------------
    // Public: Creator starts a Self-Service Group that waited in Lobby
    // -------------------------------------------------------------------------
    case 'self_start': {
        if ($method !== 'POST') {
            json_response(['error' => 'POST erforderlich.'], 405);
        }
        $creatorToken = trim((string) ($input['creator_token'] ?? ''));
        $sessionId = (int) ($input['session_id'] ?? 0);
        $code = strtoupper(trim((string) ($input['code'] ?? '')));

        $session = null;
        if ($sessionId > 0) {
            $session = fetch_session_by_id($db, $sessionId);
        } elseif ($code !== '') {
            $sStmt = $db->prepare('SELECT * FROM sessions WHERE code = ?');
            $sStmt->execute([$code]);
            $session = $sStmt->fetch() ?: null;
        }
        if (!$session) {
            json_response(['error' => 'Gruppe nicht gefunden.'], 404);
        }
        if (empty($session['creator_token']) || $creatorToken === '' || !hash_equals((string) $session['creator_token'], $creatorToken)) {
            json_response(['error' => 'Keine Berechtigung zum Starten dieser Gruppe.'], 403);
        }

        $now = gmdate('c');
        $db->prepare("UPDATE sessions SET status = 'active', started_at = COALESCE(started_at, ?) WHERE id = ?")
            ->execute([$now, (int) $session['id']]);

        json_response([
            'ok' => true,
            'session' => sanitize_session_for_player(fetch_session_by_id($db, (int) $session['id'])),
        ]);
    }

    // -------------------------------------------------------------------------
    // Public: Live Group Leaderboard (for Phones, Tablets & Teachers without Admin Login)
    // -------------------------------------------------------------------------
    case 'leaderboard': {
        $token = trim((string) ($input['team_token'] ?? ''));
        $code = strtoupper(trim((string) ($input['code'] ?? $input['session_code'] ?? '')));
        $session = null;

        if ($token !== '') {
            $tStmt = $db->prepare('SELECT session_id FROM teams WHERE token = ?');
            $tStmt->execute([$token]);
            $sid = (int) $tStmt->fetchColumn();
            if ($sid > 0) {
                $session = fetch_session_by_id($db, $sid);
            }
        } elseif ($code !== '') {
            $sStmt = $db->prepare('SELECT * FROM sessions WHERE code = ?');
            $sStmt->execute([$code]);
            $session = $sStmt->fetch() ?: null;
        }

        if (!$session) {
            json_response(['error' => 'Gruppe nicht gefunden.'], 404);
        }

        $teamsStmt = $db->prepare("
            SELECT t.id, t.name, t.avatar_color, t.score, t.completed_count, t.total_time_sec,
                   t.finished_at, t.last_seen_at,
                   (SELECT e.panel_number FROM team_progress tp
                    JOIN exhibits e ON e.id = tp.exhibit_id
                    WHERE tp.team_id = t.id AND tp.status = 'unlocked'
                    ORDER BY tp.unlocked_at DESC LIMIT 1) AS current_panel
            FROM teams t
            WHERE t.session_id = ?
            ORDER BY t.score DESC, t.completed_count DESC, t.total_time_sec ASC, t.id ASC
        ");
        $teamsStmt->execute([(int) $session['id']]);
        $teamsRaw = $teamsStmt->fetchAll();

        $totalTasks = max(1, (int) $session['task_count']);
        $teams = [];
        foreach ($teamsRaw as $t) {
            $completed = (int) $t['completed_count'];
            $teams[] = [
                'id' => (int) $t['id'],
                'name' => $t['name'],
                'avatar_color' => $t['avatar_color'],
                'score' => (int) $t['score'],
                'completed_count' => $completed,
                'total_tasks' => $totalTasks,
                'progress_pct' => min(100, (int) round(($completed / $totalTasks) * 100)),
                'total_time_sec' => (int) $t['total_time_sec'],
                'current_panel' => $t['current_panel'] !== null ? (int) $t['current_panel'] : null,
                'finished' => ($completed >= $totalTasks || $t['finished_at'] !== null),
            ];
        }

        json_response([
            'ok' => true,
            'server_time' => gmdate('c'),
            'session' => sanitize_session_for_player($session),
            'teams' => $teams,
        ]);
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

        $totalTasks = max(1, (int) $session['task_count']);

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
        $totalTasks = max(1, (int) $session['task_count']);
        foreach ($teamsRaw as $t) {
            $completed = (int) $t['completed_count'];
            $teams[] = [
                'id' => (int) $t['id'],
                'name' => $t['name'],
                'avatar_color' => $t['avatar_color'],
                'score' => (int) $t['score'],
                'completed_count' => $completed,
                'total_tasks' => $totalTasks,
                'progress_pct' => min(100, (int) round(($completed / $totalTasks) * 100)),
                'total_time_sec' => (int) $t['total_time_sec'],
                'current_panel' => $t['current_panel'] !== null ? (int) $t['current_panel'] : null,
                'finished' => ($completed >= $totalTasks || $t['finished_at'] !== null),
                'last_seen_at' => $t['last_seen_at'],
            ];
        }

        // Only opt-in & approved selfies are displayed in the live gallery
        $selfieStmt = $db->prepare("
            SELECT s.id, s.file_path, s.caption, s.created_at,
                   t.name AS team_name, t.avatar_color,
                   e.panel_number, e.image_slot, e.title AS exhibit_title
            FROM selfies s
            JOIN teams t ON t.id = s.team_id
            JOIN exhibits e ON e.id = s.exhibit_id
            WHERE s.session_id = ? AND s.opt_in_gallery = 1 AND s.moderation_status = 'approved'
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
        'group_tag' => $session['group_tag'] ?? null,
        'is_public_join' => (bool) ($session['is_public_join'] ?? 1),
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
