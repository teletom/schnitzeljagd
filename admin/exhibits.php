<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$admin = require_admin_page();
$base = base_path();
$csrf = csrf_token();
?>
<!doctype html>
<html lang="de" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Exponate (40) – Arbeitswelten-Quest</title>
  <link rel="icon" href="<?= h(app_url('assets/icons/icon.svg')) ?>" type="image/svg+xml">
  <link rel="stylesheet" href="<?= h(app_url('assets/css/pico.min.css')) ?>">
  <link rel="stylesheet" href="<?= h(app_url('assets/css/app.css')) ?>">
</head>
<body>
  <div class="aq-shell-wide">
    <header class="aq-brand-header no-print">
      <div class="aq-brand-title">
        <img src="<?= h(app_url('assets/icons/icon.svg')) ?>" alt="Logo">
        <div>
          <h1>Exponate &amp; Aufgabentypen (20 Tafeln × 2)</h1>
          <small>Verwaltung der 40 Ausstellungs-Exponate &amp; QR-Codes</small>
        </div>
      </div>
      <div style="display:flex; gap:.45rem; flex-wrap:wrap;">
        <button type="button" id="btn-new-exhibit" style="padding:.35rem .75rem; font-size:.85rem; margin:0;">➕ Neues Exponat</button>
        <button type="button" id="btn-seed-fresh" class="outline" style="padding:.35rem .75rem; font-size:.85rem; margin:0;">⚡ 40 Demo-Exponate</button>
        <button type="button" id="btn-print-qr" class="outline secondary" style="padding:.35rem .75rem; font-size:.85rem; margin:0;">🖨 QR-Codes drucken</button>
        <a href="<?= h(app_url('admin/index.php')) ?>" role="button" class="outline secondary" style="padding:.35rem .75rem; font-size:.85rem; margin:0;">← Admin</a>
      </div>
    </header>

    <div id="ex-flash" class="no-print"></div>

    <!-- Filter Bar -->
    <section class="aq-card no-print" style="display:flex; gap:.75rem; flex-wrap:wrap; align-items:center; padding:.85rem 1rem;">
      <input type="search" id="filter-q" placeholder="Suche nach Titel, Code, Epoche…" style="margin:0; flex:1 1 220px;">
      <select id="filter-type" style="margin:0; width:auto; min-width:180px;">
        <option value="">Alle Aufgabentypen</option>
        <option value="quiz">Quiz &amp; Schätzfrage</option>
        <option value="detail">Detail-Sucher</option>
        <option value="compare">Damals &amp; Heute</option>
        <option value="puzzle">Foto-Puzzle</option>
        <option value="audio">Zeitzeug:innen-Audio</option>
        <option value="selfie">Nachgestellt! (Selfie)</option>
      </select>
      <span class="aq-pill aq-pill-gold" id="ex-count-pill">0 / 40 Exponate</span>
    </section>

    <!-- Exhibits Table -->
    <section class="aq-card no-print" style="overflow-x:auto;">
      <table>
        <thead>
          <tr>
            <th>Tafel</th>
            <th>Code</th>
            <th>Vorschau</th>
            <th>Titel &amp; Epoche</th>
            <th>Aufgabentyp</th>
            <th>Punkte</th>
            <th>Aktionen</th>
          </tr>
        </thead>
        <tbody id="exhibits-tbody">
          <tr><td colspan="7" aria-busy="true">Exponate werden geladen…</td></tr>
        </tbody>
      </table>
    </section>

    <!-- Printable QR Code Sheet (hidden on screen unless toggled, visible in print) -->
    <section id="qr-print-section" class="aq-card hidden">
      <div class="no-print" style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;">
        <h2 style="margin:0;">🖨 Druckbogen: QR-Codes &amp; 4-stellige Codes</h2>
        <div style="display:flex; gap:.5rem;">
          <button type="button" onclick="window.print()" style="margin:0;">Jetzt drucken</button>
          <button type="button" id="btn-close-qr" class="outline secondary" style="margin:0;">Schließen</button>
        </div>
      </div>
      <div id="qr-print-grid" class="qr-print-grid" style="display:grid; grid-template-columns:repeat(auto-fill, minmax(190px, 1fr)); gap:12px;"></div>
    </section>
  </div>

  <!-- Exhibit Editor Modal -->
  <dialog id="ex-dialog">
    <article style="max-width:740px; width:96vw;">
      <header style="display:flex; justify-content:space-between; align-items:center;">
        <strong id="dlg-title">Exponat bearbeiten</strong>
        <button type="button" aria-label="Schließen" rel="prev" id="dlg-close" style="margin:0;"></button>
      </header>
      <form id="form-exhibit" enctype="multipart/form-data">
        <input type="hidden" name="id" id="f-id" value="0">
        <input type="hidden" name="action" value="save_exhibit">
        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(130px, 1fr)); gap:.65rem;">
          <label>Schautafel (1–20)
            <input type="number" name="panel_number" id="f-panel" min="1" max="20" value="1" required>
          </label>
          <label>Bild-Slot
            <select name="image_slot" id="f-slot">
              <option value="1">Bild A (1)</option>
              <option value="2">Bild B (2)</option>
            </select>
          </label>
          <label>4-stelliger Code
            <input type="text" name="code" id="f-code" maxlength="6" placeholder="Auto" style="text-transform:uppercase; font-family:monospace;">
          </label>
          <label>Punkte
            <input type="number" name="points" id="f-points" min="10" max="1000" value="100">
          </label>
        </div>

        <div style="display:grid; grid-template-columns:2fr 1fr 1fr; gap:.65rem;">
          <label>Titel des Exponats
            <input type="text" name="title" id="f-title" required>
          </label>
          <label>Jahr / Zeitraum
            <input type="text" name="year_label" id="f-year" placeholder="z. B. 1924">
          </label>
          <label>Epoche
            <input type="text" name="era" id="f-era" placeholder="z. B. Aufbau">
          </label>
        </div>

        <label>Kurzbeschreibung
          <textarea name="description" id="f-desc" rows="2"></textarea>
        </label>

        <label>Historischer Hintergrund (erscheint nach dem Lösen als „Wusstest du schon?“)
          <textarea name="historical_fact" id="f-fact" rows="2"></textarea>
        </label>

        <div style="display:grid; grid-template-columns:1fr 2fr; gap:.65rem;">
          <label>Aufgabentyp
            <select name="task_type" id="f-type">
              <option value="quiz">Quiz &amp; Schätzfrage</option>
              <option value="detail">Detail-Sucher</option>
              <option value="compare">Damals &amp; Heute (Slider)</option>
              <option value="puzzle">Foto-Puzzle (Canvas)</option>
              <option value="audio">Zeitzeug:innen-Audio</option>
              <option value="selfie">Nachgestellt! (Selfie-Collage)</option>
            </select>
          </label>
          <label>Aufgabenstellung / Frage
            <input type="text" name="task_prompt" id="f-prompt" required>
          </label>
        </div>

        <!-- Dynamic Task Config -->
        <fieldset id="cfg-options-box" style="background:#faf7f2; padding:.8rem; border-radius:10px; border:1px solid var(--aq-border);">
          <legend style="font-size:.85rem; font-weight:700;">Antwortmöglichkeiten (Multiple Choice)</legend>
          <div style="display:grid; grid-template-columns:1fr 1fr; gap:.5rem;">
            <input type="text" id="opt-0" placeholder="Antwort A">
            <input type="text" id="opt-1" placeholder="Antwort B">
            <input type="text" id="opt-2" placeholder="Antwort C">
            <input type="text" id="opt-3" placeholder="Antwort D">
          </div>
          <label style="margin-bottom:0;">Richtige Antwort
            <select id="opt-correct" style="margin-bottom:0;">
              <option value="0">Antwort A</option>
              <option value="1">Antwort B</option>
              <option value="2">Antwort C</option>
              <option value="3">Antwort D</option>
            </select>
          </label>
        </fieldset>

        <div id="cfg-audio-box" class="hidden">
          <label>Audio-Transkript (barrierefrei)
            <textarea id="f-transcript" rows="2" placeholder="Text des Zeitzeug:innen-Berichts…"></textarea>
          </label>
        </div>

        <div id="cfg-puzzle-box" class="hidden">
          <label>Puzzle-Raster
            <select id="f-grid-size">
              <option value="3">3 × 3 Kacheln (empfohlen)</option>
              <option value="4">4 × 4 Kacheln (schwer)</option>
            </select>
          </label>
        </div>

        <!-- Media Uploads -->
        <fieldset style="background:#f8fafc; padding:.8rem; border-radius:10px; border:1px solid var(--aq-border);">
          <legend style="font-size:.85rem; font-weight:700;">Medien-Uploads (optional – ersetzen bestehende Dateien)</legend>
          <div style="display:grid; grid-template-columns:1fr 1fr; gap:.6rem; font-size:.85rem;">
            <label>Historisches Foto (JPG/PNG/WebP/SVG)
              <input type="file" name="image_file" accept="image/*">
            </label>
            <label>Detail-Ausschnitt (für Detail-Sucher)
              <input type="file" name="detail_file" accept="image/*">
            </label>
            <label>Modernes Vergleichsbild (für Damals &amp; Heute)
              <input type="file" name="modern_file" accept="image/*">
            </label>
            <label>Audio-Datei (MP3/WAV/OGG/M4A)
              <input type="file" name="audio_file" accept="audio/*">
            </label>
          </div>
        </fieldset>

        <div style="display:flex; justify-content:space-between; align-items:center; gap:.5rem;">
          <label style="display:flex; align-items:center; gap:.4rem; margin:0;">
            <input type="checkbox" id="f-active" checked style="margin:0;"> Exponat aktiv
          </label>
          <div style="display:flex; gap:.5rem;">
            <button type="button" id="dlg-cancel" class="outline secondary" style="margin:0;">Abbrechen</button>
            <button type="submit" style="margin:0;">💾 Speichern</button>
          </div>
        </div>
      </form>
    </article>
  </dialog>

  <script src="<?= h(app_url('assets/js/vendor/qrcode.min.js')) ?>"></script>
  <script>
    const BASE = <?= json_encode($base, JSON_UNESCAPED_SLASHES) ?>;
    const CSRF = <?= json_encode($csrf, JSON_UNESCAPED_SLASHES) ?>;
    const u = (p) => `${BASE}/${p.replace(/^\/+/, '')}`;
    const esc = (s) => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');

    const typeLabels = {
      quiz: 'Quiz',
      detail: 'Detail-Sucher',
      compare: 'Damals & Heute',
      puzzle: 'Foto-Puzzle',
      audio: 'Audio',
      selfie: 'Nachgestellt!',
    };

    let allExhibits = [];
    const dialog = document.getElementById('ex-dialog');

    function flash(msg, isError = false) {
      document.getElementById('ex-flash').innerHTML = `<div class="aq-alert ${isError ? 'aq-alert-error' : 'aq-alert-ok'}">${esc(msg)}</div>`;
    }

    async function apiJson(endpoint, payload = null) {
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

    async function loadExhibits() {
      const data = await apiJson('api/admin.php?action=list_exhibits');
      allExhibits = data.exhibits || [];
      document.getElementById('ex-count-pill').textContent = `${allExhibits.length} / 40 Exponate`;
      renderTable();
    }

    function renderTable() {
      const q = document.getElementById('filter-q').value.trim().toLowerCase();
      const t = document.getElementById('filter-type').value;
      const filtered = allExhibits.filter((e) => {
        if (t && e.task_type !== t) return false;
        if (q) {
          const hay = `${e.panel_number} ${e.code} ${e.title} ${e.era} ${e.year_label}`.toLowerCase();
          if (!hay.includes(q)) return false;
        }
        return true;
      });

      const tbody = document.getElementById('exhibits-tbody');
      if (!filtered.length) {
        tbody.innerHTML = '<tr><td colspan="7" style="color:var(--aq-muted);">Keine Exponate gefunden. Klicke oben auf „⚡ 40 Demo-Exponate“, um sofort 40 Beispiel-Exponate zu erzeugen.</td></tr>';
        return;
      }

      tbody.innerHTML = filtered.map((e) => `
        <tr>
          <td><strong>Tafel ${e.panel_number}${e.image_slot == 1 ? 'A' : 'B'}</strong></td>
          <td><code style="font-weight:800; font-size:1rem;">${esc(e.code)}</code></td>
          <td>${e.image_path ? `<img src="${u(e.image_path)}" alt="" style="width:72px; height:50px; object-fit:cover; border-radius:6px;">` : '–'}</td>
          <td>
            <strong>${esc(e.title)}</strong>
            <div style="font-size:.78rem; color:var(--aq-muted);">${esc(e.year_label)} · ${esc(e.era)} ${e.is_active ? '' : '· (inaktiv)'}</div>
          </td>
          <td><span class="aq-pill">${esc(typeLabels[e.task_type] || e.task_type)}</span></td>
          <td>${e.points}</td>
          <td style="white-space:nowrap;">
            <button type="button" class="outline" data-edit="${e.id}" style="padding:.25rem .55rem; font-size:.8rem; margin:0 .25rem 0 0;">✏ Bearbeiten</button>
            <button type="button" class="outline secondary" data-del="${e.id}" style="padding:.25rem .55rem; font-size:.8rem; margin:0;">🗑</button>
          </td>
        </tr>
      `).join('');

      tbody.querySelectorAll('button[data-edit]').forEach((b) => {
        b.addEventListener('click', () => {
          const ex = allExhibits.find((x) => x.id === Number(b.dataset.edit));
          if (ex) openEditor(ex);
        });
      });

      tbody.querySelectorAll('button[data-del]').forEach((b) => {
        b.addEventListener('click', async () => {
          if (!confirm('Dieses Exponat wirklich löschen?')) return;
          try {
            await apiJson('api/admin.php', { action: 'delete_exhibit', id: Number(b.dataset.del) });
            flash('Exponat gelöscht.');
            loadExhibits();
          } catch (err) {
            flash(err.message, true);
          }
        });
      });
    }

    function updateTaskTypeFields() {
      const t = document.getElementById('f-type').value;
      document.getElementById('cfg-options-box').classList.toggle('hidden', !['quiz', 'detail', 'compare', 'audio'].includes(t));
      document.getElementById('cfg-audio-box').classList.toggle('hidden', t !== 'audio');
      document.getElementById('cfg-puzzle-box').classList.toggle('hidden', t !== 'puzzle');
    }

    function openEditor(ex = null) {
      document.getElementById('form-exhibit').reset();
      document.getElementById('dlg-title').textContent = ex ? `Exponat bearbeiten (Tafel ${ex.panel_number}${ex.image_slot == 1 ? 'A' : 'B'})` : 'Neues Exponat anlegen';
      document.getElementById('f-id').value = ex ? ex.id : 0;
      document.getElementById('f-panel').value = ex ? ex.panel_number : 1;
      document.getElementById('f-slot').value = ex ? ex.image_slot : 1;
      document.getElementById('f-code').value = ex ? ex.code : '';
      document.getElementById('f-points').value = ex ? ex.points : 100;
      document.getElementById('f-title').value = ex ? ex.title : '';
      document.getElementById('f-year').value = ex ? ex.year_label : '';
      document.getElementById('f-era').value = ex ? ex.era : '';
      document.getElementById('f-desc').value = ex ? ex.description : '';
      document.getElementById('f-fact').value = ex ? ex.historical_fact : '';
      document.getElementById('f-type').value = ex ? ex.task_type : 'quiz';
      document.getElementById('f-prompt').value = ex ? ex.task_prompt : '';
      document.getElementById('f-active').checked = ex ? Boolean(ex.is_active) : true;

      const cfg = ex?.task_config || {};
      const opts = Array.isArray(cfg.options) ? cfg.options : ['', '', '', ''];
      for (let i = 0; i < 4; i++) {
        document.getElementById(`opt-${i}`).value = opts[i] || '';
      }
      document.getElementById('opt-correct').value = String(cfg.correct_index ?? 0);
      document.getElementById('f-transcript').value = cfg.transcript || '';
      document.getElementById('f-grid-size').value = String(cfg.grid_size || 3);

      updateTaskTypeFields();
      dialog.showModal();
    }

    document.getElementById('f-type').addEventListener('change', updateTaskTypeFields);
    document.getElementById('btn-new-exhibit').addEventListener('click', () => openEditor(null));
    document.getElementById('dlg-close').addEventListener('click', () => dialog.close());
    document.getElementById('dlg-cancel').addEventListener('click', () => dialog.close());

    document.getElementById('form-exhibit').addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(e.currentTarget);
      const t = fd.get('task_type');
      const cfg = {};
      if (['quiz', 'detail', 'compare', 'audio'].includes(t)) {
        cfg.options = [0, 1, 2, 3].map((i) => document.getElementById(`opt-${i}`).value.trim()).filter((v) => v !== '');
        cfg.correct_index = Number(document.getElementById('opt-correct').value);
      }
      if (t === 'audio') cfg.transcript = document.getElementById('f-transcript').value.trim();
      if (t === 'puzzle') cfg.grid_size = Number(document.getElementById('f-grid-size').value);
      if (t === 'selfie') cfg.overlay = 'assets/overlays/quest-frame.png';

      fd.set('task_config', JSON.stringify(cfg));
      fd.set('is_active', document.getElementById('f-active').checked ? '1' : '0');

      try {
        const res = await fetch(u('api/admin.php'), {
          method: 'POST',
          headers: { 'X-CSRF-Token': CSRF },
          body: fd,
        });
        const data = await res.json();
        if (!res.ok) throw new Error(data.error || 'Speichern fehlgeschlagen');
        dialog.close();
        flash(`Exponat „${data.exhibit.title}“ (Code ${data.exhibit.code}) gespeichert.`);
        loadExhibits();
      } catch (err) {
        alert(err.message);
      }
    });

    document.getElementById('btn-seed-fresh').addEventListener('click', async () => {
      const overwrite = allExhibits.length > 0
        ? confirm('Es existieren bereits Exponate. Sollen alle bestehenden Exponate durch 40 frische Demo-Exponate ersetzt werden? (Abbrechen = nichts überschreiben)')
        : false;
      if (allExhibits.length > 0 && !overwrite) return;
      try {
        const res = await apiJson('api/admin.php', { action: 'seed_demo', overwrite });
        flash(res.message);
        loadExhibits();
      } catch (err) {
        flash(err.message, true);
      }
    });

    document.getElementById('btn-print-qr').addEventListener('click', () => {
      const sec = document.getElementById('qr-print-section');
      const grid = document.getElementById('qr-print-grid');
      sec.classList.remove('hidden');
      grid.innerHTML = allExhibits.map((e) => {
        const qr = window.qrcode(0, 'M');
        const targetUrl = `${location.origin}${BASE}/?code=${encodeURIComponent(e.code)}`;
        qr.addData(targetUrl);
        qr.make();
        return `
          <div class="qr-print-card" style="border:1px solid #cbd5e1; border-radius:10px; padding:10px; text-align:center; background:#fff;">
            <div style="font-weight:800; font-size:.9rem;">Tafel ${e.panel_number}${e.image_slot == 1 ? 'A' : 'B'}</div>
            <div style="font-size:.75rem; color:#475569; margin-bottom:6px;">${esc(e.title)}</div>
            <div style="display:inline-block;">${qr.createSvgTag(3, 0)}</div>
            <div style="font-family:monospace; font-size:1.25rem; font-weight:900; letter-spacing:.15em; margin-top:4px;">${esc(e.code)}</div>
          </div>
        `;
      }).join('');
      sec.scrollIntoView({ behavior: 'smooth' });
    });

    document.getElementById('btn-close-qr').addEventListener('click', () => {
      document.getElementById('qr-print-section').classList.add('hidden');
    });

    document.getElementById('filter-q').addEventListener('input', renderTable);
    document.getElementById('filter-type').addEventListener('change', renderTable);

    loadExhibits();
  </script>
</body>
</html>
