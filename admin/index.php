<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$admin = current_admin();
$needsSetup = !$admin && ((int) get_db()->query('SELECT COUNT(*) FROM admins')->fetchColumn() === 0);
$base = base_path();
$csrf = $admin ? csrf_token() : '';
?>
<!doctype html>
<html lang="de" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Admin – Arbeitswelten-Quest</title>
  <link rel="icon" href="<?= h(app_url('assets/icons/icon.svg')) ?>" type="image/svg+xml">
  <link rel="stylesheet" href="<?= h(app_url('assets/css/pico.min.css')) ?>">
  <link rel="stylesheet" href="<?= h(app_url('assets/css/app.css')) ?>">
</head>
<body>
  <div class="<?= $admin ? 'aq-shell-wide' : 'aq-shell' ?>">
    <header class="aq-brand-header">
      <a class="aq-brand-title" href="<?= h(app_url('admin/index.php')) ?>">
        <img src="<?= h(app_url('assets/icons/icon.svg')) ?>" alt="Logo">
        <div>
          <h1>Arbeitswelten-Quest · Admin</h1>
          <small>Zeitreise Arbeit · Multi-Admin &amp; Sessions</small>
        </div>
      </a>
      <nav style="display:flex; gap:.5rem; align-items:center; flex-wrap:wrap;">
        <a href="<?= h(app_url('')) ?>" class="aq-pill" style="text-decoration:none;">Spieler-App</a>
        <?php if ($admin): ?>
          <a href="<?= h(app_url('admin/exhibits.php')) ?>" class="aq-pill aq-pill-gold" style="text-decoration:none;">40 Exponate</a>
          <button type="button" id="btn-logout" class="outline secondary" style="padding:.28rem .7rem; font-size:.82rem; margin:0;">Logout (<?= h($admin['username']) ?>)</button>
        <?php endif; ?>
      </nav>
    </header>

    <?php if ($needsSetup): ?>
      <main class="aq-card">
        <h2 style="margin-top:0;">Ersteinrichtung – Admin-Konto anlegen</h2>
        <p style="font-size:.9rem; color:var(--aq-muted);">
          Es existiert noch kein Admin-Konto. Lege jetzt den ersten Superadmin-Zugang fest.
        </p>
        <div id="login-msg"></div>
        <form id="form-setup">
          <label>
            Benutzername
            <input type="text" name="username" required value="admin">
          </label>
          <label>
            Anzeigename
            <input type="text" name="display_name" required value="Ausstellungsleitung">
          </label>
          <label>
            Passwort (mind. 8 Zeichen)
            <input type="password" name="password" minlength="8" autocomplete="new-password" required>
          </label>
          <button type="submit" style="width:100%;">Admin-Konto erstellen &amp; anmelden</button>
        </form>
      </main>
    <?php elseif (!$admin): ?>
      <main class="aq-card">
        <h2 style="margin-top:0;">Admin-Anmeldung</h2>
        <p style="font-size:.9rem; color:var(--aq-muted);">
          Melde dich an, um Ausstellungs-Sessions zu moderieren, das Beamer-Dashboard zu öffnen oder die 40 Exponate zu pflegen.
        </p>
        <div id="login-msg"></div>
        <form id="form-login">
          <label>
            Benutzername
            <input type="text" name="username" autocomplete="username" required>
          </label>
          <label>
            Passwort
            <input type="password" name="password" autocomplete="current-password" required placeholder="Passwort eingeben">
          </label>
          <button type="submit" style="width:100%; margin-bottom:0;">Anmelden</button>
        </form>
      </main>
    <?php else: ?>
      <main>
        <div id="admin-flash"></div>

        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(310px, 1fr)); gap:1rem; margin-bottom:1rem;">
          <section class="aq-card" style="margin-bottom:0;">
            <h2 style="font-size:1.15rem; margin-top:0;">➕ Neue Session erstellen</h2>
            <form id="form-create-session">
              <label>
                Bezeichnung (z. B. Schulklasse / Gruppe)
                <input type="text" name="title" placeholder="z. B. 4B HAK Klagenfurt" required>
              </label>
              <div style="display:grid; grid-template-columns:1fr 1fr; gap:.6rem;">
                <label>
                  Stationen pro Team
                  <input type="number" name="task_count" min="1" max="40" value="10" required>
                </label>
                <label>
                  Selfie-Auto-Löschung (Min.)
                  <input type="number" name="selfie_retention_minutes" min="0" max="1440" value="30" required>
                </label>
              </div>
              <label style="display:flex; align-items:center; gap:.5rem; margin-bottom:.85rem;">
                <input type="checkbox" name="allow_selfie_optin" checked style="margin:0;">
                <span>„Nachgestellt!“-Selfie-Galerie (Opt-in) erlauben</span>
              </label>
              <button type="submit" style="width:100%; margin-bottom:0;">Session anlegen &amp; Code erzeugen</button>
            </form>
          </section>

          <section class="aq-card" style="margin-bottom:0;">
            <h2 style="font-size:1.15rem; margin-top:0;">🖼️ Ausstellungs-Status</h2>
            <p id="exhibit-stats" style="font-size:.95rem;">Lade Exponate-Status…</p>
            <div style="display:flex; flex-wrap:wrap; gap:.5rem;">
              <a href="<?= h(app_url('admin/exhibits.php')) ?>" role="button" style="margin:0;">Exponate &amp; QR-Codes verwalten</a>
              <button type="button" id="btn-seed-demo" class="outline" style="margin:0;">⚡ 40 Demo-Exponate generieren</button>
              <button type="button" id="btn-cleanup-all" class="outline secondary" style="margin:0;">🧹 Abgelaufene Selfies bereinigen</button>
            </div>
            <p style="font-size:.8rem; color:var(--aq-muted); margin:.8rem 0 0;">
              Eingeloggt als <strong><?= h($admin['display_name']) ?></strong> (<code><?= h($admin['username']) ?></code> · <?= h($admin['role']) ?>).
            </p>
          </section>
        </div>

        <section class="aq-card">
          <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:.5rem; margin-bottom:.75rem;">
            <h2 style="font-size:1.2rem; margin:0;">📋 Sessions &amp; Live-Dashboards</h2>
            <button type="button" id="btn-refresh-sessions" class="outline secondary" style="padding:.3rem .7rem; font-size:.82rem; margin:0;">Aktualisieren</button>
          </div>
          <div style="overflow-x:auto;">
            <table>
              <thead>
                <tr>
                  <th>Code</th>
                  <th>Titel</th>
                  <th>Modus</th>
                  <th>Status</th>
                  <th>Teams</th>
                  <th>Selfies</th>
                  <th>Aktionen</th>
                </tr>
              </thead>
              <tbody id="sessions-tbody">
                <tr><td colspan="7" aria-busy="true">Sessions werden geladen…</td></tr>
              </tbody>
            </table>
          </div>
        </section>

        <details class="aq-card">
          <summary style="font-weight:700; cursor:pointer;">🔐 Multi-Admin-Verwaltung &amp; Passwort ändern</summary>
          <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(280px, 1fr)); gap:1rem; margin-top:1rem;">
            <div>
              <h3 style="font-size:1rem;">Aktive Admin-Konten</h3>
              <div id="admins-list"></div>
            </div>
            <div>
              <h3 style="font-size:1rem;">Neues Admin-Konto anlegen</h3>
              <form id="form-create-admin">
                <input type="text" name="username" placeholder="Benutzername (z. B. lehrkraft1)" required>
                <input type="text" name="display_name" placeholder="Anzeigename" required>
                <input type="password" name="password" placeholder="Passwort (min. 6 Zeichen)" required minlength="6">
                <select name="role">
                  <option value="moderator">Moderator:in (Sessions &amp; Exponate)</option>
                  <option value="superadmin">Superadmin</option>
                </select>
                <button type="submit" class="outline" style="width:100%;">Admin anlegen</button>
              </form>
            </div>
            <div>
              <h3 style="font-size:1rem;">Eigenes Passwort ändern</h3>
              <form id="form-change-pw">
                <input type="password" name="new_password" placeholder="Neues Passwort (min. 6 Zeichen)" required minlength="6">
                <button type="submit" class="outline secondary" style="width:100%;">Passwort speichern</button>
              </form>
            </div>
          </div>
        </details>
      </main>
    <?php endif; ?>
  </div>

  <script>
    const BASE = <?= json_encode($base, JSON_UNESCAPED_SLASHES) ?>;
    const CSRF = <?= json_encode($csrf, JSON_UNESCAPED_SLASHES) ?>;
    const IS_AUTH = <?= $admin ? 'true' : 'false' ?>;

    const u = (p) => `${BASE}/${p.replace(/^\/+/, '')}`;
    const esc = (s) => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');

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

    function flash(msg, isError = false) {
      const el = document.getElementById('admin-flash');
      if (!el) return;
      el.innerHTML = `<div class="aq-alert ${isError ? 'aq-alert-error' : 'aq-alert-ok'}">${esc(msg)}</div>`;
      setTimeout(() => { if (el.textContent === msg) el.innerHTML = ''; }, 5000);
    }

    if (!IS_AUTH) {
      const setupForm = document.getElementById('form-setup');
      if (setupForm) {
        setupForm.addEventListener('submit', async (e) => {
          e.preventDefault();
          const fd = new FormData(e.currentTarget);
          const msg = document.getElementById('login-msg');
          try {
            await api('api/admin.php', {
              action: 'setup_initial_admin',
              username: fd.get('username'),
              display_name: fd.get('display_name'),
              password: fd.get('password'),
            });
            location.reload();
          } catch (err) {
            msg.innerHTML = `<div class="aq-alert aq-alert-error">${esc(err.message)}</div>`;
          }
        });
      }
      const loginForm = document.getElementById('form-login');
      if (loginForm) {
        loginForm.addEventListener('submit', async (e) => {
          e.preventDefault();
          const fd = new FormData(e.currentTarget);
          const msg = document.getElementById('login-msg');
          try {
            await api('api/admin.php', {
              action: 'login',
              username: fd.get('username'),
              password: fd.get('password'),
            });
            location.reload();
          } catch (err) {
            msg.innerHTML = `<div class="aq-alert aq-alert-error">${esc(err.message)}</div>`;
          }
        });
      }
    } else {
      document.getElementById('btn-logout').addEventListener('click', async () => {
        await api('api/admin.php', { action: 'logout' });
        location.reload();
      });

      async function loadSessions() {
        const data = await api('api/admin.php?action=list_sessions');
        const stats = data.stats;
        document.getElementById('exhibit-stats').innerHTML =
          `<strong>${stats.exhibits_active}</strong> aktive Exponate (gesamt ${stats.exhibits_total} / 40 Ziel-Exponate auf 20 Schautafeln).`;

        const tbody = document.getElementById('sessions-tbody');
        if (!data.sessions.length) {
          tbody.innerHTML = '<tr><td colspan="7" style="color:var(--aq-muted);">Noch keine Sessions erstellt.</td></tr>';
          return;
        }
        tbody.innerHTML = data.sessions.map((s) => {
          const statusBadge = s.status === 'active'
            ? '<span class="aq-pill aq-pill-green">Aktiv</span>'
            : (s.status === 'lobby' ? '<span class="aq-pill aq-pill-gold">Lobby</span>' : '<span class="aq-pill">Beendet</span>');
          return `
            <tr>
              <td><strong style="font-family:monospace; font-size:1.05rem;">${esc(s.code)}</strong></td>
              <td>${esc(s.title)}<div style="font-size:.75rem; color:var(--aq-muted);">${s.task_count} Stationen</div></td>
              <td>${s.mode === 'free' ? 'Frei' : (s.mode === 'self_group' ? 'Gruppe (selbst)' : 'Gruppe (Admin)')}</td>
              <td>${statusBadge}</td>
              <td>${s.team_count}</td>
              <td>${s.selfie_count}</td>
              <td style="white-space:nowrap;">
                <a href="${u('admin/dashboard.php?session_id=' + s.id)}" role="button" style="padding:.25rem .6rem; font-size:.8rem; margin:0 .25rem 0 0;">📺 Dashboard</a>
                ${s.status === 'lobby' ? `<button type="button" class="outline" data-act="start" data-id="${s.id}" style="padding:.25rem .55rem; font-size:.8rem; margin:0 .25rem 0 0;">▶ Start</button>` : ''}
                ${s.status !== 'finished' ? `<button type="button" class="outline secondary" data-act="finish" data-id="${s.id}" style="padding:.25rem .55rem; font-size:.8rem; margin:0 .25rem 0 0;">⏹ Ende</button>` : ''}
                <button type="button" class="outline secondary" data-act="delete" data-id="${s.id}" style="padding:.25rem .55rem; font-size:.8rem; margin:0;">🗑</button>
              </td>
            </tr>
          `;
        }).join('');

        tbody.querySelectorAll('button[data-act]').forEach((btn) => {
          btn.addEventListener('click', async () => {
            const act = btn.dataset.act;
            const id = Number(btn.dataset.id);
            try {
              if (act === 'start') {
                await api('api/session.php', { action: 'start', session_id: id });
                flash('Session gestartet!');
              } else if (act === 'finish') {
                const delNow = confirm('Session beenden? Klicke OK, um auch temporäre Team-Selfies dieser Session sofort zu löschen (Abbrechen = nur Session beenden, Auto-Cleanup später).');
                await api('api/session.php', { action: 'finish', session_id: id, cleanup_selfies_now: delNow });
                flash('Session beendet.');
              } else if (act === 'delete') {
                if (!confirm('Session inkl. Teams und Selfies endgültig löschen?')) return;
                await api('api/admin.php', { action: 'delete_session', session_id: id });
                flash('Session gelöscht.');
              }
              loadSessions();
            } catch (err) {
              flash(err.message, true);
            }
          });
        });
      }

      async function loadAdmins() {
        const data = await api('api/admin.php?action=list_admins');
        document.getElementById('admins-list').innerHTML = data.admins.map((a) => `
          <div class="aq-team-row" style="margin-bottom:.4rem;">
            <div>
              <strong>${esc(a.display_name)}</strong>
              <div style="font-size:.78rem; color:var(--aq-muted);"><code>${esc(a.username)}</code> · ${esc(a.role)}</div>
            </div>
            <button type="button" class="outline secondary" data-del-admin="${a.id}" style="padding:.2rem .5rem; font-size:.75rem; margin:0;">Entfernen</button>
          </div>
        `).join('');
        document.querySelectorAll('button[data-del-admin]').forEach((b) => {
          b.addEventListener('click', async () => {
            if (!confirm('Dieses Admin-Konto entfernen?')) return;
            try {
              await api('api/admin.php', { action: 'delete_admin', admin_id: Number(b.dataset.delAdmin) });
              flash('Admin entfernt.');
              loadAdmins();
            } catch (err) {
              flash(err.message, true);
            }
          });
        });
      }

      document.getElementById('form-create-session').addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.currentTarget);
        try {
          const res = await api('api/session.php', {
            action: 'create',
            title: fd.get('title'),
            task_count: Number(fd.get('task_count')),
            selfie_retention_minutes: Number(fd.get('selfie_retention_minutes')),
            allow_selfie_optin: fd.get('allow_selfie_optin') === 'on',
          });
          flash(`Session „${res.session.title}“ angelegt! Code: ${res.session.code}`);
          e.currentTarget.reset();
          loadSessions();
        } catch (err) {
          flash(err.message, true);
        }
      });

      document.getElementById('btn-seed-demo').addEventListener('click', async () => {
        try {
          const res = await api('api/admin.php', { action: 'seed_demo', overwrite: false });
          flash(res.message);
          loadSessions();
        } catch (err) {
          flash(err.message, true);
        }
      });

      document.getElementById('btn-cleanup-all').addEventListener('click', async () => {
        try {
          const res = await api('api/admin.php', { action: 'cleanup_selfies' });
          flash(`Bereinigung abgeschlossen (${res.deleted_files} Dateien entfernt).`);
          loadSessions();
        } catch (err) {
          flash(err.message, true);
        }
      });

      document.getElementById('form-create-admin').addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.currentTarget);
        try {
          await api('api/admin.php', {
            action: 'create_admin',
            username: fd.get('username'),
            display_name: fd.get('display_name'),
            password: fd.get('password'),
            role: fd.get('role'),
          });
          flash('Neues Admin-Konto erstellt.');
          e.currentTarget.reset();
          loadAdmins();
        } catch (err) {
          flash(err.message, true);
        }
      });

      document.getElementById('form-change-pw').addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(e.currentTarget);
        try {
          await api('api/admin.php', { action: 'change_password', new_password: fd.get('new_password') });
          flash('Passwort erfolgreich geändert.');
          e.currentTarget.reset();
        } catch (err) {
          flash(err.message, true);
        }
      });

      document.getElementById('btn-refresh-sessions').addEventListener('click', loadSessions);

      loadSessions();
      loadAdmins();
    }
  </script>
</body>
</html>
