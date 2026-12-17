<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$base = base_path();
?>
<!doctype html>
<html lang="de" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#c8102e">
  <title>Arbeitswelten-Quest – Zeitreise Arbeit (AK Kärnten)</title>
  <link rel="manifest" href="<?= h(app_url('manifest.json')) ?>">
  <link rel="icon" href="<?= h(app_url('assets/icons/icon.svg')) ?>" type="image/svg+xml">
  <link rel="apple-touch-icon" href="<?= h(app_url('assets/icons/icon-192.png')) ?>">
  <link rel="stylesheet" href="<?= h(app_url('assets/css/pico.min.css')) ?>">
  <link rel="stylesheet" href="<?= h(app_url('assets/css/app.css')) ?>">
</head>
<body>
  <div class="aq-shell">
    <header class="aq-brand-header">
      <a class="aq-brand-title" href="<?= h(app_url('')) ?>">
        <img src="<?= h(app_url('assets/icons/icon.svg')) ?>" alt="Arbeitswelten-Quest Logo">
        <div>
          <h1>Arbeitswelten-Quest</h1>
          <small>Zeitreise Arbeit · AK Kärnten</small>
        </div>
      </a>
      <div style="display:flex; gap:.4rem; align-items:center;">
        <button type="button" id="btn-a11y-font" class="aq-a11y-btn" aria-pressed="false" title="Größere Schrift umschalten">A+</button>
        <button type="button" id="btn-a11y-contrast" class="aq-a11y-btn" aria-pressed="false" title="Hohen Kontrast umschalten">◐</button>
      </div>
    </header>

    <main id="aq-app" aria-live="polite">
      <article class="aq-card" aria-busy="true">Arbeitswelten-Quest wird geladen…</article>
    </main>
  </div>

  <script>
    window.AQUEST_BASE = <?= json_encode($base, JSON_UNESCAPED_SLASHES) ?>;
  </script>
  <script src="<?= h(app_url('assets/js/vendor/qrcode.min.js')) ?>" defer></script>
  <script src="<?= h(app_url('assets/js/vendor/html5-qrcode.min.js')) ?>" defer></script>
  <script type="module" src="<?= h(app_url('assets/js/app.js')) ?>"></script>
</body>
</html>
