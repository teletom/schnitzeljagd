<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$db = get_db();

if ($method !== 'POST') {
    json_response(['error' => 'POST erforderlich.'], 405);
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
$isMultipart = str_contains($contentType, 'multipart/form-data');
$input = $isMultipart ? $_POST : json_input();
$action = (string) ($input['action'] ?? 'upload');

if ($action === 'delete') {
    require_admin_api();
    verify_csrf();
    $selfieId = (int) ($input['selfie_id'] ?? 0);
    $stmt = $db->prepare('SELECT file_path FROM selfies WHERE id = ?');
    $stmt->execute([$selfieId]);
    $row = $stmt->fetch();
    if (!$row) {
        json_response(['error' => 'Selfie nicht gefunden.'], 404);
    }
    delete_selfie_file((string) $row['file_path']);
    $db->prepare('DELETE FROM selfies WHERE id = ?')->execute([$selfieId]);
    json_response(['ok' => true]);
}

// Upload „Nachgestellt!“-Collage
$token = trim((string) ($input['team_token'] ?? ''));
$exhibitId = (int) ($input['exhibit_id'] ?? 0);
$caption = mb_substr(trim((string) ($input['caption'] ?? '')), 0, 140);
$optInRequested = !empty($input['opt_in_gallery']) && (string) $input['opt_in_gallery'] !== '0' && (string) $input['opt_in_gallery'] !== 'false';

if ($token === '' || $exhibitId <= 0) {
    json_response(['error' => 'team_token und exhibit_id erforderlich.'], 400);
}

$tStmt = $db->prepare('SELECT * FROM teams WHERE token = ?');
$tStmt->execute([$token]);
$team = $tStmt->fetch();
if (!$team) {
    json_response(['error' => 'Team nicht gefunden.'], 404);
}

$sStmt = $db->prepare('SELECT * FROM sessions WHERE id = ?');
$sStmt->execute([(int) $team['session_id']]);
$session = $sStmt->fetch();
if (!$session || $session['status'] === 'finished') {
    json_response(['error' => 'Session nicht aktiv.'], 409);
}

// Opt-in is only stored as gallery-visible if BOTH session allows it AND team explicitly opted in
$optInStored = ($optInRequested && (int) $session['allow_selfie_optin'] === 1) ? 1 : 0;

$rawImage = null;
$ext = 'jpg';

if ($isMultipart && isset($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
    if ((int) $_FILES['image']['size'] > 4 * 1024 * 1024) {
        json_response(['error' => 'Bild ist größer als 4 MB.'], 413);
    }
    $rawImage = file_get_contents($_FILES['image']['tmp_name']);
} elseif (!empty($input['image_data']) && is_string($input['image_data'])) {
    $dataUri = $input['image_data'];
    if (!preg_match('#^data:image/(jpeg|jpg|png|webp);base64,([A-Za-z0-9+/=\s]+)$#', $dataUri, $m)) {
        json_response(['error' => 'Ungültiges Bildformat (JPEG, PNG oder WebP erwartet).'], 400);
    }
    $rawImage = base64_decode($m[2], true);
    if ($rawImage === false || strlen($rawImage) > 4 * 1024 * 1024) {
        json_response(['error' => 'Bilddaten ungültig oder größer als 4 MB.'], 400);
    }
} else {
    json_response(['error' => 'Keine Bilddaten übermittelt.'], 400);
}

if ($rawImage === false || $rawImage === '' || strlen($rawImage) < 100) {
    json_response(['error' => 'Bilddatei ist leer oder beschädigt.'], 400);
}

// Verify genuine image magic bytes via finfo
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->buffer($rawImage);
$ext = match ($mime) {
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
    default => null,
};
if ($ext === null) {
    json_response(['error' => 'Dateityp nicht erlaubt (nur JPEG, PNG, WebP).'], 400);
}

ensure_runtime_dirs();
$fileName = sprintf('s%d_t%d_e%d_%s.%s', (int) $session['id'], (int) $team['id'], $exhibitId, bin2hex(random_bytes(5)), $ext);
$relPath = 'uploads/selfies/' . $fileName;
$fullPath = APP_ROOT . '/' . $relPath;

if (file_put_contents($fullPath, $rawImage) === false) {
    json_response(['error' => 'Selfie konnte am Server nicht gespeichert werden.'], 500);
}

$stmt = $db->prepare("
    INSERT INTO selfies (session_id, team_id, exhibit_id, file_path, opt_in_gallery, moderation_status, caption, created_at)
    VALUES (?, ?, ?, ?, ?, 'approved', ?, ?)
");
$stmt->execute([
    (int) $session['id'],
    (int) $team['id'],
    $exhibitId,
    $relPath,
    $optInStored,
    $caption,
    gmdate('c'),
]);
$selfieId = (int) $db->lastInsertId();

json_response([
    'ok' => true,
    'selfie_id' => $selfieId,
    'file_path' => $relPath,
    'opt_in_gallery' => (bool) $optInStored,
], 201);
