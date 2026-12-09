<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$admin = require_admin_page();
$base = base_path();
$csrf = csrf_token();
$sessionId = (int) ($_GET['session_id'] ?? 0);
?>
<!doctype html>
<html lang="de" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Beamer-Dashboard – Arbeitswelten-Quest</title>
  <link rel="icon" href="<?= h(app_url('assets/icons/icon.svg')) ?>" type="image/svg+xml">
  <link rel="stylesheet" href="<?= h(app_url('assets/css/pico.min.css')) ?>">
  <link rel="stylesheet" href="<?= h(app_url('assets/css/app.css')) ?>">
</head>
<body>
  <div class="aq-shell-wide">
    <header class="aq-brand-header">
      <div class="aq-brand-title">
        <img src="<?= h(app_url('assets/icons/icon.svg')) ?>" alt="Logo">
        <div>
          <h1 id="dash-title">Live-Dashboard</h1>
          <small id="dash-sub">Arbeitswelten-Quest · Zeitreise Arbeit</small>
        </div>
      </div>
      <div style="display:flex; gap:.45rem; flex-wrap:wrap; align-items:center;">
        <button type="button" id="btn-beamer" class="outline" style="padding:.35rem .7rem; font-size:.82rem; margin:0;">🌙 Beamer-Modus</button>
        <button type="button" id="btn-fullscreen" class="outline secondary" style="padding:.35rem .7rem; font-size:.82rem; margin:0;">⛶ Vollbild</button>
        <a href="<?= h(app_url('admin/index.php')) ?>" role="button" class="outline secondary" style="padding:.35rem .7rem; font-size:.82rem; margin:0;">← Sessions</a>
      </div>
    </header>

    <div id="dash-alert"></div>

    <!-- Top Control & Join Bar -->
    <section class="aq-card" style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:1rem;">
      <div style="display:flex; align-items:center; gap:1.1rem; flex-wrap:wrap;">
        <div id="join-qr" style="background:#fff; padding:8px; border-radius:10px; border:1px solid #e2dacd;"></div>
        <div>
          <div style="font-size:.82rem; text-transform:uppercase; letter-spacing:.08em; opacity:.75; font-weight:700;">Session-Code zum Beitreten</div>
          <div class="aq-join-code-giant" id="dash-code">----</div>
          <div style="font-size:.86rem; opacity:.85;" id="dash-join-url"></div>
        </div>
      </div>

      <div style="display:flex; flex-direction:column; gap:.5rem; min-width:210px;">
        <div id="dash-status-badge" style="text-align:right;"></div>
        <div style="display:flex; gap:.5rem; flex-wrap:wrap; justify-content:flex-end;">
          <button type="button" id="btn-start-session" class="hidden" style="margin:0;">▶ Quest für alle starten</button>
          <button type="button" id="btn-finish-session" class="outline secondary hidden" style="margin:0;">⏹ Session beenden</button>
          <button type="button" id="btn-clean-selfies" class="outline secondary" style="margin:0; font-size:.82rem;">🧹 Selfies löschen</button>
        </div>
      </div>
    </section>

    <div class="aq-beamer-grid">
      <!-- Live Ranking & Team Progress -->
      <section class="aq-card">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:.75rem;">
          <h2 style="margin:0; font-size:1.25rem;">🏆 Live-Ranking &amp; Fortschritt</h2>
          <span class="aq-pill aq-pill-gold" id="team-count-pill">0 Teams</span>
        </div>
        <div id="ranking-list">
          <p aria-busy="true">Warte auf Teams…</p>
        </div>
      </section>

      <!-- Live Opt-in Selfie Gallery -->
      <section class="aq-card">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:.75rem;">
          <h2 style="margin:0; font-size:1.25rem;">📸 „Nachgestellt!“-Galerie</h2>
          <span class="aq-pill" id="selfie-count-pill">0 Fotos</span>
        </div>
        <div id="selfie-gallery" class="aq-selfie-gallery">
          <p style="opacity:.75; font-size:.9rem;">Noch keine freigegebenen Team-Collagen (Opt-in).</p>
        </div>
      </section>
    </div>
  </div>

  <script src="<?= h(app_url('assets/js/vendor/qrcode.min.js')) ?>"></script>
  <script>
    const BASE = <?= json_encode($base, JSON_UNESCAPED_SLASHES) ?>;
    const CSRF = <?= json_encode($csrf, JSON_UNESCAPED_SLASHES) ?>;
    const SESSION_ID = <?= $sessionId ?>;

    const u = (p) => `${BASE}/${p.replace(/^\/+/, '')}`;
    const esc = (s) => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    let qrRenderedFor = null;

    async function api(endpoint, payload = null) {
      const opts = payload ? {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
        body: JSON.stringify(payload),
      } : { method: 'GET' };
      const res = await fetch(u(endpoint), opts);
      const data = await res.json().catch(() => ({ error: 'Serverfehler' }));
      if (!res.ok) throw new Error(data.error || `HTTP ${res.status}`);
      return data;
    }

    function fmtTime(sec) {
      const m = Math.floor(sec / 60);
      const s = sec % 60;
      return `${m}:${String(s).padStart(2, '0')}`;
    }

    function renderJoinQr(joinUrl) {
      if (qrRenderedFor === joinUrl || typeof window.qrcode === 'undefined') return;
      qrRenderedFor = joinUrl;
      const qr = window.qrcode(0, 'M');
      qr.addData(joinUrl);
      qr.make();
      document.getElementById('join-qr').innerHTML = qr.createSvgTag(4, 0);
    }

    async function pollDashboard() {
      if (!SESSION_ID) {
        document.getElementById('dash-alert').innerHTML = '<div class="aq-alert aq-alert-error">Keine session_id angegeben. Bitte wähle eine Session in der Übersicht.</div>';
        return;
      }
      try {
        const data = await api(`api/session.php?action=dashboard&session_id=${SESSION_ID}`);
        const s = data.session;
        document.getElementById('dash-title').textContent = s.title;
        document.getElementById('dash-code').textContent = s.code;

        const joinUrl = `${location.origin}${BASE}/?join=${encodeURIComponent(s.code)}`;
        document.getElementById('dash-join-url').textContent = joinUrl;
        renderJoinQr(joinUrl);

        const badge = s.status === 'active'
          ? '<span class="aq-pill aq-pill-green" style="font-size:.9rem;">● LIVE · Quest läuft</span>'
          : (s.status === 'lobby'
            ? '<span class="aq-pill aq-pill-gold" style="font-size:.9rem;">⏳ LOBBY · Teams treten bei</span>'
            : '<span class="aq-pill" style="font-size:.9rem;">🏁 BEENDET</span>');
        document.getElementById('dash-status-badge').innerHTML = badge;

        document.getElementById('btn-start-session').classList.toggle('hidden', s.status !== 'lobby');
        document.getElementById('btn-finish-session').classList.toggle('hidden', s.status === 'finished');

        // Ranking
        const teams = data.teams || [];
        document.getElementById('team-count-pill').textContent = `${teams.length} Teams`;
        const rankEl = document.getElementById('ranking-list');
        if (!teams.length) {
          rankEl.innerHTML = '<p style="opacity:.75;">Noch keine Teams beigetreten. QR-Code scannen oder Session-Code eingeben!</p>';
        } else {
          const medals = ['🥇', '🥈', '🥉'];
          rankEl.innerHTML = teams.map((t, idx) => `
            <div style="padding:.75rem .85rem; border:1px solid rgba(148,163,184,.3); border-radius:12px; margin-bottom:.6rem;">
              <div style="display:flex; justify-content:space-between; align-items:center; gap:.5rem;">
                <div style="display:flex; align-items:center; gap:.55rem;">
                  <strong style="font-size:1.15rem; min-width:1.8rem;">${medals[idx] || `#${idx + 1}`}</strong>
                  <span class="aq-dot" style="background:${esc(t.avatar_color)}; width:14px; height:14px;"></span>
                  <strong style="font-size:1.05rem;">${esc(t.name)}</strong>
                  ${t.current_panel ? `<span class="aq-pill">Tafel ${t.current_panel}</span>` : ''}
                  ${t.finished ? '<span class="aq-pill aq-pill-green">Fertig</span>' : ''}
                </div>
                <div style="text-align:right; white-space:nowrap;">
                  <strong style="font-size:1.15rem;">${t.score} Pkt.</strong>
                  <span style="font-size:.8rem; opacity:.75; margin-left:.4rem;">(${t.completed_count}/${t.total_tasks} · ${fmtTime(t.total_time_sec)})</span>
                </div>
              </div>
              <div class="aq-progress-track">
                <div class="aq-progress-fill" style="width:${t.progress_pct}%;"></div>
              </div>
            </div>
          `).join('');
        }

        // Selfie Gallery
        const selfies = data.selfies || [];
        document.getElementById('selfie-count-pill').textContent = `${selfies.length} Opt-in (${data.total_selfies} ges.)`;
        const galEl = document.getElementById('selfie-gallery');
        if (!selfies.length) {
          galEl.innerHTML = '<p style="opacity:.75; font-size:.9rem; grid-column:1/-1;">Noch keine freigegebenen Team-Collagen (Opt-in).</p>';
        } else {
          galEl.innerHTML = selfies.map((sf) => `
            <figure class="aq-selfie-card" style="margin:0;">
              <img src="${u(sf.file_path)}" alt="${esc(sf.exhibit_title)}" loading="lazy">
              <figcaption style="display:flex; justify-content:space-between; align-items:center; gap:.4rem;">
                <div>
                  <strong>${esc(sf.team_name)}</strong>
                  <div style="font-size:.75rem; opacity:.75;">Tafel ${sf.panel_number}${sf.image_slot == 1 ? 'A' : 'B'} · ${esc(sf.exhibit_title)}</div>
                </div>
                <button type="button" class="outline secondary" data-del-selfie="${sf.id}" title="Foto entfernen" style="padding:.15rem .45rem; font-size:.75rem; margin:0;">✖</button>
              </figcaption>
            </figure>
          `).join('');

          galEl.querySelectorAll('button[data-del-selfie]').forEach((b) => {
            b.addEventListener('click', async () => {
              if (!confirm('Dieses Foto aus der Galerie und vom Server löschen?')) return;
              await api('api/selfie.php', { action: 'delete', selfie_id: Number(b.dataset.delSelfie) });
              pollDashboard();
            });
          });
        }
      } catch (err) {
        document.getElementById('dash-alert').innerHTML = `<div class="aq-alert aq-alert-error">${esc(err.message)}</div>`;
      }
    }

    document.getElementById('btn-start-session').addEventListener('click', async () => {
      await api('api/session.php', { action: 'start', session_id: SESSION_ID });
      pollDashboard();
    });

    document.getElementById('btn-finish-session').addEventListener('click', async () => {
      const cleanupNow = confirm('Session beenden?\n\nOK = Session beenden UND alle Selfies sofort löschen.\nAbbrechen = Session beenden (Selfies werden nach Ablauf automatisch gelöscht).');
      await api('api/session.php', { action: 'finish', session_id: SESSION_ID, cleanup_selfies_now: cleanupNow });
      pollDashboard();
    });

    document.getElementById('btn-clean-selfies').addEventListener('click', async () => {
      if (!confirm('Alle temporären Team-Selfies dieser Session jetzt sofort löschen?')) return;
      await api('api/admin.php', { action: 'cleanup_selfies', session_id: SESSION_ID });
      pollDashboard();
    });

    document.getElementById('btn-beamer').addEventListener('click', () => {
      document.body.classList.toggle('beamer-mode');
    });

    document.getElementById('btn-fullscreen').addEventListener('click', () => {
      if (!document.fullscreenElement) {
        document.documentElement.requestFullscreen?.();
      } else {
        document.exitFullscreen?.();
      }
    });

    pollDashboard();
    setInterval(pollDashboard, 2500);
  </script>
</body>
</html>
