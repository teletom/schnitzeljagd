<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$input = $method === 'GET' ? $_GET : json_input();
$action = (string) ($input['action'] ?? $_GET['action'] ?? 'state');
$token = trim((string) ($input['team_token'] ?? $_GET['team_token'] ?? ''));

if ($token === '') {
    json_response(['error' => 'team_token erforderlich.'], 400);
}

$db = get_db();
$tStmt = $db->prepare('SELECT * FROM teams WHERE token = ?');
$tStmt->execute([$token]);
$team = $tStmt->fetch();
if (!$team) {
    json_response(['error' => 'Team nicht gefunden. Bitte neu beitreten.'], 404);
}

$sStmt = $db->prepare('SELECT * FROM sessions WHERE id = ?');
$sStmt->execute([(int) $team['session_id']]);
$session = $sStmt->fetch();
if (!$session) {
    json_response(['error' => 'Session nicht gefunden.'], 404);
}

// Keep team heartbeat fresh
$db->prepare('UPDATE teams SET last_seen_at = ? WHERE id = ?')->execute([gmdate('c'), (int) $team['id']]);

switch ($action) {
    // -------------------------------------------------------------------------
    // Load current game state & next task (or active unlocked task)
    // -------------------------------------------------------------------------
    case 'state':
    case 'next': {
        json_response(build_game_state($db, $session, $team));
    }

    // -------------------------------------------------------------------------
    // Verify QR / 4-char Exhibit Code and unlock station
    // -------------------------------------------------------------------------
    case 'unlock': {
        if ($method !== 'POST') {
            json_response(['error' => 'POST erforderlich.'], 405);
        }
        if ($session['status'] === 'lobby') {
            json_response(['error' => 'Die Session wurde noch nicht gestartet.'], 409);
        }
        if ($session['status'] === 'finished') {
            json_response(['error' => 'Die Session wurde bereits beendet.'], 409);
        }

        $rawCode = (string) ($input['code'] ?? '');
        $code = extract_exhibit_code($rawCode);
        if ($code === '') {
            json_response(['error' => 'Bitte einen gültigen 4-stelligen Code oder QR-Code eingeben.'], 400);
        }

        $eStmt = $db->prepare('SELECT * FROM exhibits WHERE code = ? AND is_active = 1');
        $eStmt->execute([$code]);
        $exhibit = $eStmt->fetch();
        if (!$exhibit) {
            json_response(['error' => "Code „{$code}“ wurde keinem Exponat zugeordnet. Bitte prüfen."], 404);
        }

        $exhibitId = (int) $exhibit['id'];
        $teamId = (int) $team['id'];

        $pStmt = $db->prepare('SELECT * FROM team_progress WHERE team_id = ? AND exhibit_id = ?');
        $pStmt->execute([$teamId, $exhibitId]);
        $prog = $pStmt->fetch();

        if (!$prog) {
            // In Free Mode, allow unlocking any exhibit spontaneously by adding it to the team's route
            if ($session['mode'] === 'free') {
                $order = json_decode((string) $team['exhibit_order'], true) ?: [];
                array_unshift($order, $exhibitId);
                $db->prepare('UPDATE teams SET exhibit_order = ? WHERE id = ?')
                    ->execute([json_encode(array_values(array_unique($order))), $teamId]);
                $db->prepare("INSERT OR IGNORE INTO team_progress (team_id, exhibit_id, status) VALUES (?, ?, 'pending')")
                    ->execute([$teamId, $exhibitId]);
                $pStmt->execute([$teamId, $exhibitId]);
                $prog = $pStmt->fetch();
            } else {
                $panelLabel = 'Tafel ' . $exhibit['panel_number'] . ($exhibit['image_slot'] == 1 ? 'A' : 'B');
                json_response([
                    'error' => "Das ist {$panelLabel} („{$exhibit['title']}“) – diese Station gehört nicht zu eurer Route. Sucht eure angezeigte Schautafel!",
                ], 400);
            }
        }

        if ($prog['status'] === 'completed' || $prog['status'] === 'skipped') {
            json_response([
                'error' => "Ihr habt „{$exhibit['title']}“ bereits abgeschlossen! Weiter zur nächsten Station.",
            ], 409);
        }

        // Lock any other previously unlocked (uncompleted) station back to pending so only 1 is active
        $db->prepare("UPDATE team_progress SET status = 'pending' WHERE team_id = ? AND status = 'unlocked' AND exhibit_id != ?")
            ->execute([$teamId, $exhibitId]);

        $now = gmdate('c');
        $db->prepare("UPDATE team_progress SET status = 'unlocked', unlocked_at = COALESCE(unlocked_at, ?) WHERE team_id = ? AND exhibit_id = ?")
            ->execute([$now, $teamId, $exhibitId]);

        // Refresh team row and return full game state
        $tStmt->execute([$token]);
        $team = $tStmt->fetch();
        $state = build_game_state($db, $session, $team);
        $state['unlocked_exhibit_id'] = $exhibitId;
        json_response($state);
    }

    // -------------------------------------------------------------------------
    // Submit Task Solution (quiz, detail, compare, audio, puzzle, selfie)
    // -------------------------------------------------------------------------
    case 'submit': {
        if ($method !== 'POST') {
            json_response(['error' => 'POST erforderlich.'], 405);
        }
        if ($session['status'] === 'finished') {
            json_response(['error' => 'Die Session wurde bereits beendet.'], 409);
        }

        $exhibitId = (int) ($input['exhibit_id'] ?? 0);
        $teamId = (int) $team['id'];

        $pStmt = $db->prepare('SELECT * FROM team_progress WHERE team_id = ? AND exhibit_id = ?');
        $pStmt->execute([$teamId, $exhibitId]);
        $prog = $pStmt->fetch();
        if (!$prog) {
            json_response(['error' => 'Station nicht gefunden.'], 404);
        }
        if ($prog['status'] === 'completed') {
            json_response(['error' => 'Diese Aufgabe wurde bereits gelöst.'], 409);
        }
        if ($prog['status'] !== 'unlocked') {
            json_response(['error' => 'Bitte schalte die Station zuerst per QR-Code oder 4-stelligem Code frei.'], 400);
        }

        $eStmt = $db->prepare('SELECT * FROM exhibits WHERE id = ?');
        $eStmt->execute([$exhibitId]);
        $exhibit = $eStmt->fetch();
        if (!$exhibit) {
            json_response(['error' => 'Exponat nicht gefunden.'], 404);
        }

        $config = json_decode((string) $exhibit['task_config'], true) ?: [];
        $attempts = (int) $prog['attempts'] + 1;
        $basePoints = (int) $exhibit['points'];
        $taskType = (string) $exhibit['task_type'];

        $unlockedTs = $prog['unlocked_at'] ? strtotime((string) $prog['unlocked_at']) : time();
        $clientDur = isset($input['duration_sec']) ? (int) $input['duration_sec'] : null;
        $serverDur = max(1, time() - ($unlockedTs ?: time()));
        $durationSec = ($clientDur !== null && $clientDur > 0 && $clientDur < 3600) ? $clientDur : min($serverDur, 3600);

        $isCorrect = false;
        $feedback = '';
        $pointsEarned = 0;

        if (in_array($taskType, ['quiz', 'detail', 'compare', 'audio'], true)) {
            $selectedIndex = isset($input['answer_index']) ? (int) $input['answer_index'] : -1;
            $correctIndex = (int) ($config['correct_index'] ?? 0);
            $isCorrect = ($selectedIndex === $correctIndex);

            if (!$isCorrect) {
                $db->prepare('UPDATE team_progress SET attempts = ? WHERE id = ?')
                    ->execute([$attempts, (int) $prog['id']]);
                json_response([
                    'ok' => true,
                    'correct' => false,
                    'attempts' => $attempts,
                    'feedback' => 'Noch nicht ganz richtig – schau noch einmal genau auf die Schautafel und versuche es erneut!',
                ]);
            }

            // Deduct 20% per extra attempt (minimum 40% of base points) + small speed bonus
            $penaltyFactor = max(0.4, 1.0 - ($attempts - 1) * 0.2);
            $speedBonus = ($durationSec <= 25 && $attempts === 1) ? 20 : (($durationSec <= 45 && $attempts === 1) ? 10 : 0);
            $pointsEarned = (int) round($basePoints * $penaltyFactor) + $speedBonus;
            $feedback = $attempts === 1
                ? "Perfekt beim ersten Versuch! (+{$pointsEarned} Punkte)"
                : "Richtig gelöst! (+{$pointsEarned} Punkte)";
        } elseif ($taskType === 'puzzle') {
            $moves = max(1, (int) ($input['moves'] ?? 20));
            $solved = !empty($input['solved']);
            if (!$solved) {
                json_response(['error' => 'Das Puzzle ist noch nicht vollständig gelöst.'], 400);
            }
            $isCorrect = true;
            $moveBonus = $moves <= 18 ? 30 : ($moves <= 30 ? 15 : 0);
            $pointsEarned = $basePoints + $moveBonus;
            $feedback = "Foto-Puzzle in {$moves} Zügen gelöst! (+{$pointsEarned} Punkte)";
        } elseif ($taskType === 'selfie') {
            $isCorrect = true;
            $hasSelfie = !empty($input['selfie_id']);
            $pointsEarned = $hasSelfie ? $basePoints : (int) round($basePoints * 0.7);
            $feedback = $hasSelfie
                ? "Stark nachgestellt! Collage gespeichert (+{$pointsEarned} Punkte)."
                : "Station ohne Foto-Upload abgeschlossen (+{$pointsEarned} Punkte).";
        } else {
            $isCorrect = true;
            $pointsEarned = $basePoints;
            $feedback = "Aufgabe abgeschlossen! (+{$pointsEarned} Punkte)";
        }

        $now = gmdate('c');
        $answerJson = json_encode([
            'task_type' => $taskType,
            'answer_index' => $input['answer_index'] ?? null,
            'moves' => $input['moves'] ?? null,
            'selfie_id' => $input['selfie_id'] ?? null,
        ], JSON_UNESCAPED_UNICODE);

        $db->beginTransaction();
        try {
            $db->prepare("
                UPDATE team_progress
                SET status = 'completed', attempts = ?, points_earned = ?, duration_sec = ?, answer_data = ?, completed_at = ?
                WHERE id = ?
            ")->execute([$attempts, $pointsEarned, $durationSec, $answerJson, $now, (int) $prog['id']]);

            // Recalculate team totals atomically
            $totals = $db->prepare("
                SELECT COALESCE(SUM(points_earned), 0) AS total_score,
                       COUNT(*) AS done_count,
                       COALESCE(SUM(duration_sec), 0) AS total_sec
                FROM team_progress
                WHERE team_id = ? AND status = 'completed'
            ");
            $totals->execute([$teamId]);
            $agg = $totals->fetch();

            $remaining = (int) $db->query(
                "SELECT COUNT(*) FROM team_progress WHERE team_id = {$teamId} AND status IN ('pending', 'unlocked')"
            )->fetchColumn();

            $finishedAt = $remaining === 0 ? $now : null;
            $db->prepare("
                UPDATE teams
                SET score = ?, completed_count = ?, total_time_sec = ?, finished_at = COALESCE(finished_at, ?), last_seen_at = ?
                WHERE id = ?
            ")->execute([
                (int) $agg['total_score'],
                (int) $agg['done_count'],
                (int) $agg['total_sec'],
                $finishedAt,
                $now,
                $teamId,
            ]);

            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            json_response(['error' => 'Fehler beim Speichern: ' . $e->getMessage()], 500);
        }

        $tStmt->execute([$token]);
        $team = $tStmt->fetch();

        json_response([
            'ok' => true,
            'correct' => $isCorrect,
            'points_earned' => $pointsEarned,
            'duration_sec' => $durationSec,
            'feedback' => $feedback,
            'historical_fact' => $exhibit['historical_fact'],
            'state' => build_game_state($db, $session, $team),
        ]);
    }

    // -------------------------------------------------------------------------
    // Skip a station (e.g. exhibit blocked/unavailable)
    // -------------------------------------------------------------------------
    case 'skip': {
        if ($method !== 'POST') {
            json_response(['error' => 'POST erforderlich.'], 405);
        }
        $exhibitId = (int) ($input['exhibit_id'] ?? 0);
        $teamId = (int) $team['id'];
        $db->prepare("UPDATE team_progress SET status = 'skipped', completed_at = ? WHERE team_id = ? AND exhibit_id = ? AND status != 'completed'")
            ->execute([gmdate('c'), $teamId, $exhibitId]);

        $remaining = (int) $db->query(
            "SELECT COUNT(*) FROM team_progress WHERE team_id = {$teamId} AND status IN ('pending', 'unlocked')"
        )->fetchColumn();
        if ($remaining === 0) {
            $db->prepare('UPDATE teams SET finished_at = COALESCE(finished_at, ?) WHERE id = ?')
                ->execute([gmdate('c'), $teamId]);
        }

        $tStmt->execute([$token]);
        $team = $tStmt->fetch();
        json_response(build_game_state($db, $session, $team));
    }

    default:
        json_response(['error' => 'Unbekannte Aktion für api/game.php'], 400);
}

function build_game_state(PDO $db, array $session, array $team): array
{
    $teamId = (int) $team['id'];
    $order = json_decode((string) $team['exhibit_order'], true) ?: [];

    $stmt = $db->prepare("
        SELECT tp.*, e.panel_number, e.image_slot, e.code, e.title, e.year_label, e.era,
               e.description, e.historical_fact, e.task_type, e.task_prompt, e.task_config,
               e.points, e.image_path, e.detail_image_path, e.modern_image_path, e.audio_path
        FROM team_progress tp
        JOIN exhibits e ON e.id = tp.exhibit_id
        WHERE tp.team_id = ?
    ");
    $stmt->execute([$teamId]);
    $rowsByExId = [];
    foreach ($stmt->fetchAll() as $r) {
        $rowsByExId[(int) $r['exhibit_id']] = $r;
    }

    $route = [];
    $unlockedTask = null;
    $nextPending = null;

    foreach ($order as $exId) {
        if (!isset($rowsByExId[$exId])) {
            continue;
        }
        $r = $rowsByExId[$exId];
        $slotLetter = ((int) $r['image_slot'] === 1) ? 'A' : 'B';

        $summary = [
            'exhibit_id' => (int) $r['exhibit_id'],
            'panel_number' => (int) $r['panel_number'],
            'image_slot' => (int) $r['image_slot'],
            'panel_label' => 'Tafel ' . $r['panel_number'] . $slotLetter,
            'title' => $r['title'],
            'year_label' => $r['year_label'],
            'era' => $r['era'],
            'task_type' => $r['task_type'],
            'task_type_label' => task_type_label((string) $r['task_type']),
            'points' => (int) $r['points'],
            'status' => $r['status'],
            'points_earned' => (int) $r['points_earned'],
            'detail_image_path' => $r['task_type'] === 'detail' ? $r['detail_image_path'] : null,
        ];
        $route[] = $summary;

        if ($r['status'] === 'unlocked' && $unlockedTask === null) {
            $config = json_decode((string) $r['task_config'], true) ?: [];
            // Never leak correct_index to client!
            $safeConfig = $config;
            unset($safeConfig['correct_index']);

            $unlockedTask = [
                'exhibit_id' => (int) $r['exhibit_id'],
                'panel_number' => (int) $r['panel_number'],
                'image_slot' => (int) $r['image_slot'],
                'panel_label' => 'Tafel ' . $r['panel_number'] . $slotLetter,
                'title' => $r['title'],
                'year_label' => $r['year_label'],
                'era' => $r['era'],
                'description' => $r['description'],
                'task_type' => $r['task_type'],
                'task_type_label' => task_type_label((string) $r['task_type']),
                'task_prompt' => $r['task_prompt'],
                'task_config' => $safeConfig,
                'points' => (int) $r['points'],
                'attempts' => (int) $r['attempts'],
                'unlocked_at' => $r['unlocked_at'],
                'image_path' => $r['image_path'],
                'detail_image_path' => $r['detail_image_path'],
                'modern_image_path' => $r['modern_image_path'],
                'audio_path' => $r['audio_path'],
            ];
        } elseif ($r['status'] === 'pending' && $nextPending === null) {
            $nextPending = $summary;
        }
    }

    // Compute rank within session
    $rankStmt = $db->prepare("
        SELECT id FROM teams
        WHERE session_id = ?
        ORDER BY score DESC, completed_count DESC, total_time_sec ASC, id ASC
    ");
    $rankStmt->execute([(int) $session['id']]);
    $rankIds = $rankStmt->fetchAll(PDO::FETCH_COLUMN);
    $rank = array_search($teamId, array_map('intval', $rankIds), true);

    return [
        'ok' => true,
        'server_time' => gmdate('c'),
        'session' => [
            'id' => (int) $session['id'],
            'code' => $session['code'],
            'title' => $session['title'],
            'mode' => $session['mode'],
            'status' => $session['status'],
            'allow_selfie_optin' => (bool) $session['allow_selfie_optin'],
        ],
        'team' => [
            'id' => $teamId,
            'name' => $team['name'],
            'avatar_color' => $team['avatar_color'],
            'score' => (int) $team['score'],
            'completed_count' => (int) $team['completed_count'],
            'total_tasks' => count($route),
            'total_time_sec' => (int) $team['total_time_sec'],
            'rank' => $rank !== false ? ($rank + 1) : 1,
            'team_total' => count($rankIds),
            'finished' => $team['finished_at'] !== null || ($unlockedTask === null && $nextPending === null),
        ],
        'active_task' => $unlockedTask,
        'next_target' => $nextPending,
        'route' => $route,
    ];
}
