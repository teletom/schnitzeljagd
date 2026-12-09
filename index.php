<?php
declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');

$checks = [];

// 1. PHP Version
$phpVersion = PHP_VERSION;
$checks[] = [
    'name' => 'PHP-Version (>= 8.4 empfohlen)',
    'ok' => version_compare($phpVersion, '8.4.0', '>='),
    'detail' => $phpVersion,
];

// 2. PDO SQLite Extension
$hasPdoSqlite = extension_loaded('pdo_sqlite');
$checks[] = [
    'name' => 'PDO SQLite Extension (pdo_sqlite)',
    'ok' => $hasPdoSqlite,
    'detail' => $hasPdoSqlite ? 'geladen' : 'FEHLT',
];

// 3. Laufzeitverzeichnisse anlegen/prüfen
$dirs = [
    'data' => __DIR__ . '/data',
    'uploads/exhibits' => __DIR__ . '/uploads/exhibits',
    'uploads/selfies' => __DIR__ . '/uploads/selfies',
];
foreach ($dirs as $label => $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $writable = is_dir($dir) && is_writable($dir);
    $checks[] = [
        'name' => "Verzeichnis {$label}/ beschreibbar",
        'ok' => $writable,
        'detail' => $writable ? 'OK' : 'nicht beschreibbar oder fehlt',
    ];
}

// 4. SQLite WAL + Foreign Keys Test
$sqliteDetail = 'übersprungen';
$sqliteOk = false;
if ($hasPdoSqlite && is_writable(__DIR__ . '/data')) {
    $testDbPath = __DIR__ . '/data/_healthcheck.sqlite';
    try {
        $pdo = new PDO('sqlite:' . $testDbPath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $pdo->exec('PRAGMA journal_mode=WAL;');
        $pdo->exec('PRAGMA foreign_keys=ON;');
        $mode = (string) $pdo->query('PRAGMA journal_mode;')->fetchColumn();
        $fk = (int) $pdo->query('PRAGMA foreign_keys;')->fetchColumn();
        $ver = (string) $pdo->query('SELECT sqlite_version();')->fetchColumn();
        $pdo = null;
        @unlink($testDbPath);
        @unlink($testDbPath . '-wal');
        @unlink($testDbPath . '-shm');
        $sqliteOk = (strtolower($mode) === 'wal' && $fk === 1);
        $sqliteDetail = "SQLite {$ver}, journal_mode={$mode}, foreign_keys={$fk}";
    } catch (Throwable $e) {
        $sqliteDetail = $e->getMessage();
    }
}
$checks[] = [
    'name' => 'SQLite WAL-Modus & Foreign Keys',
    'ok' => $sqliteOk,
    'detail' => $sqliteDetail,
];

// 5. Schutz von data/.htaccess
$dataHtaccess = is_file(__DIR__ . '/data/.htaccess');
$checks[] = [
    'name' => 'Schutzdatei data/.htaccess vorhanden',
    'ok' => $dataHtaccess,
    'detail' => $dataHtaccess ? 'vorhanden' : 'fehlt (lokal via router.php geschützt)',
];

$allOk = !in_array(false, array_column($checks, 'ok'), true);
if (isset($_GET['format']) && $_GET['format'] === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status' => $allOk ? 'ok' : 'warning',
        'project' => 'Arbeitswelten-Quest (Deployment-Check)',
        'timestamp' => gmdate('c'),
        'checks' => $checks,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}
?>
<!doctype html>
<html lang="de">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Arbeitswelten-Quest – System- &amp; Deploy-Check</title>
  <style>
    body { font-family: system-ui, -apple-system, sans-serif; max-width: 720px; margin: 2rem auto; padding: 0 1rem; line-height: 1.5; color: #1f2937; background: #f9fafb; }
    .card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 1.5rem; box-shadow: 0 1px 3px rgba(0,0,0,.05); }
    h1 { margin-top: 0; font-size: 1.5rem; }
    table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
    th, td { text-align: left; padding: .6rem .5rem; border-bottom: 1px solid #e5e7eb; }
    .ok { color: #15803d; font-weight: 600; }
    .warn { color: #b45309; font-weight: 600; }
    .meta { font-size: .85rem; color: #6b7280; margin-top: 1rem; }
  </style>
</head>
<body>
  <div class="card">
    <h1>Arbeitswelten-Quest – System- &amp; Deploy-Check</h1>
    <p>Verbindungstest für GitHub Actions → Hoststar SFTP und PHP/SQLite-Laufzeitumgebung.</p>
    <table>
      <thead>
        <tr><th>Prüfung</th><th>Status</th><th>Details</th></tr>
      </thead>
      <tbody>
        <?php foreach ($checks as $check): ?>
          <tr>
            <td><?= htmlspecialchars($check['name'], ENT_QUOTES, 'UTF-8') ?></td>
            <td class="<?= $check['ok'] ? 'ok' : 'warn' ?>"><?= $check['ok'] ? 'OK' : 'PRÜFEN' ?></td>
            <td><code><?= htmlspecialchars($check['detail'], ENT_QUOTES, 'UTF-8') ?></code></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <p class="meta">Zeitstempel (UTC): <?= htmlspecialchars(gmdate('Y-m-d H:i:s'), ENT_QUOTES, 'UTF-8') ?> · JSON-Ausgabe: <a href="?format=json">?format=json</a></p>
  </div>
</body>
</html>
