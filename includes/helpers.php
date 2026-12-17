<?php
declare(strict_types=1);

function base_path(): string
{
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $base = preg_replace('#/(api|admin)/[^/]+$#', '', $script);
    if ($base === $script) {
        $base = dirname($script);
    }
    $base = rtrim((string) $base, '/');
    return ($base === '.' || $base === '/') ? '' : $base;
}

function app_url(string $path = ''): string
{
    $prefix = base_path();
    $clean = '/' . ltrim($path, '/');
    return $prefix . ($path === '' ? '/' : $clean);
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_input(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return $_POST;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : $_POST;
}

function generate_code(int $length = 4): string
{
    // Unambiguous uppercase alphanumeric characters (no 0/O, 1/I/L)
    $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $max = strlen($alphabet) - 1;
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[random_int(0, $max)];
    }
    return $out;
}

function unique_session_code(PDO $db): string
{
    $stmt = $db->prepare('SELECT 1 FROM sessions WHERE code = ?');
    for ($i = 0; $i < 30; $i++) {
        $code = generate_code(4);
        $stmt->execute([$code]);
        if (!$stmt->fetchColumn()) {
            return $code;
        }
    }
    return generate_code(6);
}

function unique_exhibit_code(PDO $db): string
{
    $stmt = $db->prepare('SELECT 1 FROM exhibits WHERE code = ?');
    for ($i = 0; $i < 50; $i++) {
        $code = generate_code(4);
        $stmt->execute([$code]);
        if (!$stmt->fetchColumn()) {
            return $code;
        }
    }
    return generate_code(5);
}

function pick_team_color(int $index): string
{
    $palette = [
        '#c8102e', '#1d4ed8', '#047857', '#b45309',
        '#6d28d9', '#0e7490', '#be185d', '#3f6212',
        '#c2410c', '#4338ca', '#0f766e', '#991b1b',
    ];
    return $palette[$index % count($palette)];
}

/**
 * Generates an anti-crowding exhibit order for a team.
 * Shifts starting offset by current team count so school groups spread across panels.
 */
function generate_team_exhibit_order(PDO $db, array $session): array
{
    $selectedIds = null;
    if (!empty($session['selected_exhibit_ids'])) {
        $decoded = json_decode((string) $session['selected_exhibit_ids'], true);
        if (is_array($decoded) && count($decoded) > 0) {
            $selectedIds = array_values(array_unique(array_map('intval', $decoded)));
        }
    }

    if ($selectedIds !== null) {
        $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
        $stmt = $db->prepare("SELECT id, panel_number, image_slot FROM exhibits WHERE is_active = 1 AND id IN ($placeholders) ORDER BY panel_number ASC, image_slot ASC");
        $stmt->execute($selectedIds);
        $rows = $stmt->fetchAll();
    } else {
        $rows = $db->query('SELECT id, panel_number, image_slot FROM exhibits WHERE is_active = 1 ORDER BY panel_number ASC, image_slot ASC')->fetchAll();
    }

    $allIds = array_map(static fn(array $r): int => (int) $r['id'], $rows);
    $total = count($allIds);
    if ($total === 0) {
        return [];
    }

    $taskCount = max(1, min((int) ($session['task_count'] ?? 10), $total));

    $teamCountStmt = $db->prepare('SELECT COUNT(*) FROM teams WHERE session_id = ?');
    $teamCountStmt->execute([(int) $session['id']]);
    $teamIndex = (int) $teamCountStmt->fetchColumn();

    // Rotate starting position evenly across exhibition panels to prevent bottlenecks
    $step = max(1, (int) floor($total / max(1, $taskCount)));
    $offset = ($teamIndex * 3) % $total;

    $ordered = [];
    $used = [];
    for ($i = 0; $i < $total && count($ordered) < $taskCount; $i++) {
        $idx = ($offset + $i * $step) % $total;
        $id = $allIds[$idx];
        if (!isset($used[$id])) {
            $used[$id] = true;
            $ordered[] = $id;
        }
    }
    // Fill any remaining slots if GCD caused repeats
    for ($i = 0; $i < $total && count($ordered) < $taskCount; $i++) {
        $idx = ($offset + $i) % $total;
        $id = $allIds[$idx];
        if (!isset($used[$id])) {
            $used[$id] = true;
            $ordered[] = $id;
        }
    }

    return $ordered;
}

/**
 * Removes temporary selfie image files and DB entries for ended sessions whose retention elapsed,
 * or immediately for a specific session when $forceSessionId is given.
 */
function cleanup_expired_selfies(PDO $db, ?int $forceSessionId = null): int
{
    $deletedFiles = 0;

    if ($forceSessionId !== null) {
        $stmt = $db->prepare('SELECT id, file_path FROM selfies WHERE session_id = ?');
        $stmt->execute([$forceSessionId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as $row) {
            $deletedFiles += delete_selfie_file((string) $row['file_path']);
        }
        $db->prepare('DELETE FROM selfies WHERE session_id = ?')->execute([$forceSessionId]);
        $db->prepare('UPDATE sessions SET selfies_cleaned_at = ? WHERE id = ?')->execute([gmdate('c'), $forceSessionId]);
        return $deletedFiles;
    }

    // Automatic cleanup for finished sessions past retention window
    $sessions = $db->query(
        "SELECT id, ended_at, selfie_retention_minutes FROM sessions WHERE status = 'finished' AND ended_at IS NOT NULL AND selfies_cleaned_at IS NULL"
    )->fetchAll();

    $now = time();
    foreach ($sessions as $s) {
        $endedTs = strtotime((string) $s['ended_at']);
        $retentionSec = max(0, (int) $s['selfie_retention_minutes']) * 60;
        if ($endedTs !== false && ($now - $endedTs) >= $retentionSec) {
            $deletedFiles += cleanup_expired_selfies($db, (int) $s['id']);
        }
    }

    return $deletedFiles;
}

function delete_selfie_file(string $relativePath): int
{
    $clean = ltrim(str_replace('\\', '/', $relativePath), '/');
    if (!str_starts_with($clean, 'uploads/selfies/')) {
        return 0;
    }
    $full = APP_ROOT . '/' . $clean;
    if (is_file($full) && @unlink($full)) {
        return 1;
    }
    return 0;
}

function extract_exhibit_code(string $rawInput): string
{
    $trimmed = trim($rawInput);
    if ($trimmed === '') {
        return '';
    }
    // Support full URL QR codes like https://dev.mltm.at/aquest/?code=K4P8
    if (preg_match('/[?&]code=([A-Za-z0-9]{4,6})/i', $trimmed, $m)) {
        return strtoupper($m[1]);
    }
    // Support plain 4-char code or prefixed string like "QUEST:K4P8"
    if (preg_match('/(?:QUEST:)?([A-Za-z0-9]{4,6})$/i', $trimmed, $m)) {
        return strtoupper($m[1]);
    }
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $trimmed) ?? '');
}

function task_type_label(string $type): string
{
    return match ($type) {
        'quiz' => 'Quiz & Schätzfrage',
        'detail' => 'Detail-Sucher',
        'compare' => 'Damals & Heute',
        'puzzle' => 'Foto-Puzzle',
        'audio' => 'Zeitzeug:innen-Audio',
        'selfie' => 'Nachgestellt! (Selfie)',
        default => ucfirst($type),
    };
}

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function normalize_group_tag(string $raw): string
{
    $upper = mb_strtoupper(trim($raw), 'UTF-8');
    $clean = preg_replace('/[^A-Z0-9ÄÖÜ]/u', '', $upper) ?? '';
    $tag = mb_substr($clean, 0, 16, 'UTF-8');
    return mb_strlen($tag, 'UTF-8') < 2 ? '' : $tag;
}

function random_team_name(): string
{
    $adjectives = [
        'Flinke', 'Schlaue', 'Mutige', 'Wache',
        'Goldene', 'Kärntner', 'Neugierige', 'Starke',
    ];
    $nouns = [
        'Zeitfüchse', 'Zahnräder', 'Entdecker', 'Spürnasen',
        'Uhrwerke', 'Kompasse', 'Tüftler', 'Werkbänke',
    ];
    return $adjectives[random_int(0, count($adjectives) - 1)] . ' ' . $nouns[random_int(0, count($nouns) - 1)];
}

/**
 * Adds an exhibit to a team's route if not present, resets any other unlocked station,
 * and marks the target exhibit as unlocked.
 */
function unlock_exhibit_for_team(PDO $db, int $teamId, int $exhibitId): void
{
    $stmt = $db->prepare('SELECT exhibit_order FROM teams WHERE id = ?');
    $stmt->execute([$teamId]);
    $orderJson = $stmt->fetchColumn();
    $order = json_decode((string) $orderJson, true) ?: [];

    if (!in_array($exhibitId, $order, true)) {
        array_unshift($order, $exhibitId);
        $db->prepare('UPDATE teams SET exhibit_order = ? WHERE id = ?')
            ->execute([json_encode(array_values($order)), $teamId]);
    }

    $db->prepare("INSERT OR IGNORE INTO team_progress (team_id, exhibit_id, status) VALUES (?, ?, 'pending')")
        ->execute([$teamId, $exhibitId]);

    $db->prepare("UPDATE team_progress SET status = 'pending' WHERE team_id = ? AND status = 'unlocked' AND exhibit_id != ?")
        ->execute([$teamId, $exhibitId]);

    $db->prepare("UPDATE team_progress SET status = 'unlocked', unlocked_at = COALESCE(unlocked_at, ?) WHERE team_id = ? AND exhibit_id = ?")
        ->execute([gmdate('c'), $teamId, $exhibitId]);
}
