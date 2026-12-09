import { QuestQrScanner } from './qr-scanner.js';
import { QuestPuzzleEngine } from './puzzle-engine.js';
import { QuestAudioPlayer } from './audio-player.js';
import { QuestSelfieStudio } from './selfie-studio.js';

const BASE = window.AQUEST_BASE || '';
const STORAGE_KEY = 'aquest_player_session_v1';

const appEl = document.getElementById('aq-app');

let savedAuth = loadSavedAuth();
let pollTimer = null;
let currentView = null;
let activeScanner = null;
let activeAudio = null;
let activeSelfie = null;
let lastResolution = null; // { feedback, historical_fact, points_earned }
let lastGameState = null;
let pendingQrCode = new URLSearchParams(window.location.search).get('code') || '';
const prefillJoinCode = (new URLSearchParams(window.location.search).get('join') || '').toUpperCase();

// Register PWA Service Worker
if ('serviceWorker' in navigator) {
  navigator.serviceWorker.register(`${BASE}/sw.js`).catch(() => {});
}

// Utility helpers
function url(path) {
  return `${BASE}/${path.replace(/^\/+/, '')}`;
}

function esc(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function formatTime(sec) {
  const s = Math.max(0, Number(sec) || 0);
  const m = Math.floor(s / 60);
  const r = s % 60;
  return `${m}:${String(r).padStart(2, '0')} Min.`;
}

function loadSavedAuth() {
  try {
    const raw = localStorage.getItem(STORAGE_KEY);
    return raw ? JSON.parse(raw) : null;
  } catch {
    return null;
  }
}

function saveAuth(auth) {
  savedAuth = auth;
  if (auth) {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(auth));
  } else {
    localStorage.removeItem(STORAGE_KEY);
  }
}

async function apiFetch(endpoint, options = {}) {
  const res = await fetch(url(endpoint), options);
  const data = await res.json().catch(() => ({ error: 'Unerwartete Serverantwort.' }));
  if (!res.ok) {
    throw new Error(data.error || `HTTP ${res.status}`);
  }
  return data;
}

function cleanupEngines() {
  if (activeScanner) {
    activeScanner.stop();
    activeScanner = null;
  }
  if (activeAudio) {
    activeAudio.destroy();
    activeAudio = null;
  }
  if (activeSelfie) {
    activeSelfie.destroy();
    activeSelfie = null;
  }
}

function stopPolling() {
  if (pollTimer) {
    clearInterval(pollTimer);
    pollTimer = null;
  }
}

// ============================================================================
// Bootstrapping
// ============================================================================
async function boot() {
  if (savedAuth?.team_token) {
    try {
      const status = await apiFetch(`api/session.php?action=status&team_token=${encodeURIComponent(savedAuth.team_token)}`);
      if (status.session.status === 'lobby') {
        enterLobby(status);
        return;
      }
      await enterGame();
      return;
    } catch {
      saveAuth(null);
    }
  }
  renderHome('join');
}

// ============================================================================
// View 1: Home / Entry (Join Session, Free Mode, Admin Link)
// ============================================================================
function renderHome(tab = 'join', errorMsg = '') {
  stopPolling();
  cleanupEngines();
  currentView = 'home';

  appEl.innerHTML = `
    <section class="aq-hero">
      <span class="aq-kicker">AK Kärnten · Fotoausstellung</span>
      <h2 style="margin:0 0 .35rem; font-size:1.45rem;">Zeitreise Arbeit – Arbeitswelten-Quest</h2>
      <p style="margin:0; font-size:.92rem; opacity:.92;">
        Erkunde 20 Schautafeln &amp; 40 historische Exponate interaktiv mit QR-Scanner, Foto-Puzzles, Zeitzeug:innen-Audios und Selfie-Studio.
      </p>
    </section>

    <div class="aq-card">
      <div class="aq-tabs" role="tablist">
        <button type="button" id="tab-join" class="${tab === 'join' ? '' : 'inactive'}">👥 Session beitreten</button>
        <button type="button" id="tab-free" class="${tab === 'free' ? '' : 'inactive'}">🧭 Freier Modus</button>
      </div>

      ${errorMsg ? `<div class="aq-alert aq-alert-error">${esc(errorMsg)}</div>` : ''}

      <form id="form-join" class="${tab === 'join' ? '' : 'hidden'}">
        <label>
          Session-Code (vom Beamer / Leitung)
          <input type="text" name="session_code" class="aq-code-input" maxlength="6" placeholder="z. B. K4P8"
                 value="${esc(prefillJoinCode)}" autocomplete="off" required>
        </label>
        <label>
          Euer Teamname
          <input type="text" name="team_name" maxlength="32" placeholder="z. B. Die Zeitreisenden" required>
        </label>
        <button type="submit" style="width:100%; margin-bottom:0;">🚀 In die Lobby eintreten</button>
      </form>

      <form id="form-free" class="${tab === 'free' ? '' : 'hidden'}">
        <p style="font-size:.9rem; color:var(--aq-muted); margin-top:0;">
          Ideal für Einzelbesucher:innen oder Familien: Starte sofort ohne moderierte Session und erkunde beliebige Schautafeln in deinem Tempo.
        </p>
        <label>
          Dein Name / Teamname
          <input type="text" name="team_name" maxlength="32" placeholder="z. B. Entdecker-Team" value="Entdecker:in" required>
        </label>
        <label>
          Umfang deiner Quest-Route
          <select name="task_count">
            <option value="8">Kurz-Tour (8 Exponate)</option>
            <option value="12" selected>Standard-Tour (12 Exponate)</option>
            <option value="20">Große Tour (20 Exponate)</option>
            <option value="40">Alle 40 Exponate (Komplett)</option>
          </select>
        </label>
        <button type="submit" style="width:100%; margin-bottom:0;">🧭 Freien Modus starten</button>
      </form>
    </div>

    <div class="aq-card" style="display:flex; align-items:center; justify-content:space-between; gap:.75rem; padding:.85rem 1.1rem;">
      <div>
        <strong style="font-size:.92rem;">Ausstellungsleitung &amp; Lehrkräfte</strong>
        <div style="font-size:.8rem; color:var(--aq-muted);">Sessions erstellen, Beamer-Dashboard &amp; 40 Exponate verwalten</div>
      </div>
      <a href="${url('admin/index.php')}" role="button" class="outline secondary" style="margin:0; white-space:nowrap; font-size:.85rem; padding:.45rem .85rem;">
        Admin-Login
      </a>
    </div>
  `;

  appEl.querySelector('#tab-join').addEventListener('click', () => renderHome('join'));
  appEl.querySelector('#tab-free').addEventListener('click', () => renderHome('free'));

  appEl.querySelector('#form-join').addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.currentTarget);
    const btn = e.currentTarget.querySelector('button[type="submit"]');
    btn.setAttribute('aria-busy', 'true');
    btn.disabled = true;
    try {
      const data = await apiFetch('api/session.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'join',
          session_code: String(fd.get('session_code') || '').trim().toUpperCase(),
          team_name: String(fd.get('team_name') || '').trim(),
        }),
      });
      saveAuth({ team_token: data.team.token, session_code: data.session.code });
      if (data.session.status === 'active') {
        await enterGame();
      } else {
        const st = await apiFetch(`api/session.php?action=status&team_token=${encodeURIComponent(data.team.token)}`);
        enterLobby(st);
      }
    } catch (err) {
      renderHome('join', err.message);
    }
  });

  appEl.querySelector('#form-free').addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.currentTarget);
    const btn = e.currentTarget.querySelector('button[type="submit"]');
    btn.setAttribute('aria-busy', 'true');
    btn.disabled = true;
    try {
      const data = await apiFetch('api/session.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'start_free',
          team_name: String(fd.get('team_name') || '').trim(),
          task_count: Number(fd.get('task_count') || 12),
        }),
      });
      saveAuth({ team_token: data.team.token, session_code: data.session.code });
      await enterGame();
    } catch (err) {
      renderHome('free', err.message);
    }
  });
}

// ============================================================================
// View 2: Waiting Lobby (Live Polling every 2.5s + Team Rename)
// ============================================================================
function enterLobby(initialStatus) {
  stopPolling();
  cleanupEngines();
  currentView = 'lobby';
  renderLobby(initialStatus);

  pollTimer = setInterval(async () => {
    if (!savedAuth?.team_token) return;
    try {
      const st = await apiFetch(`api/session.php?action=status&team_token=${encodeURIComponent(savedAuth.team_token)}`);
      if (st.session.status === 'active' || st.session.status === 'finished') {
        stopPolling();
        await enterGame();
        return;
      }
      updateLobbyTeams(st);
    } catch {
      // Keep retrying silently on brief Wi-Fi drops
    }
  }, 2500);
}

function renderLobby(st) {
  const team = st.team;
  appEl.innerHTML = `
    <div class="aq-card" style="text-align:center;">
      <span class="aq-pill aq-pill-gold">⏳ Warte auf Startsignal…</span>
      <h2 style="margin:.6rem 0 .25rem;">${esc(st.session.title)}</h2>
      <p style="margin:0 0 .75rem; color:var(--aq-muted); font-size:.9rem;">
        Session-Code: <strong style="font-family:monospace; font-size:1.1rem; color:var(--aq-red);">${esc(st.session.code)}</strong>
        · ${st.session.task_count} Stationen
      </p>
      <p aria-busy="true" style="margin:0; font-size:.88rem; color:var(--aq-muted);">
        Sobald die Leitung startet, beginnt eure Quest automatisch.
      </p>
    </div>

    <div class="aq-card">
      <h3 style="font-size:1rem; margin-top:0;">Euer Teamname</h3>
      <form id="form-rename" style="display:flex; gap:.5rem;">
        <input type="text" name="name" maxlength="32" value="${esc(team.name)}" required style="margin:0;">
        <button type="submit" class="outline" style="margin:0; white-space:nowrap;">Umbenennen</button>
      </form>
      <div id="rename-msg"></div>
    </div>

    <div class="aq-card">
      <div style="display:flex; justify-content:space-between; align-items:center;">
        <h3 style="font-size:1rem; margin:0;">Teams in der Lobby</h3>
        <span class="aq-pill" id="lobby-count">${st.teams.length}</span>
      </div>
      <div class="aq-team-list" id="lobby-teams"></div>
      <button type="button" id="btn-leave-lobby" class="outline secondary" style="width:100%; margin-top:.6rem; font-size:.85rem;">
        Session verlassen
      </button>
    </div>
  `;

  updateLobbyTeams(st);

  appEl.querySelector('#form-rename').addEventListener('submit', async (e) => {
    e.preventDefault();
    const name = String(new FormData(e.currentTarget).get('name') || '').trim();
    const msgEl = appEl.querySelector('#rename-msg');
    try {
      await apiFetch('api/session.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'rename_team', team_token: savedAuth.team_token, name }),
      });
      msgEl.innerHTML = '<div class="aq-alert aq-alert-ok" style="margin-bottom:0;">Teamname aktualisiert!</div>';
    } catch (err) {
      msgEl.innerHTML = `<div class="aq-alert aq-alert-error" style="margin-bottom:0;">${esc(err.message)}</div>`;
    }
  });

  appEl.querySelector('#btn-leave-lobby').addEventListener('click', () => {
    saveAuth(null);
    renderHome('join');
  });
}

function updateLobbyTeams(st) {
  const listEl = document.getElementById('lobby-teams');
  const countEl = document.getElementById('lobby-count');
  if (!listEl) return;
  if (countEl) countEl.textContent = `${st.teams.length} Teams`;
  listEl.innerHTML = st.teams.map((t) => `
    <div class="aq-team-row">
      <div style="display:flex; align-items:center; gap:.55rem;">
        <span class="aq-dot" style="background:${esc(t.avatar_color)}; border-color:#fff; box-shadow:0 0 0 1px #cbd5e1;"></span>
        <strong>${esc(t.name)}</strong>
        ${st.team && t.id === st.team.id ? '<span class="aq-pill aq-pill-red">Ihr</span>' : ''}
      </div>
      <span style="font-size:.8rem; color:var(--aq-muted);">bereit</span>
    </div>
  `).join('');
}

// ============================================================================
// View 3: Active Game & Stations
// ============================================================================
async function enterGame() {
  stopPolling();
  currentView = 'game';
  const state = await apiFetch(`api/game.php?action=state&team_token=${encodeURIComponent(savedAuth.team_token)}`);
  lastGameState = state;

  // If URL had ?code=XXXX, try auto-unlocking right away
  if (pendingQrCode && !state.active_task && !state.team.finished && state.session.status === 'active') {
    const codeToTry = pendingQrCode;
    pendingQrCode = '';
    try {
      const unlocked = await apiFetch('api/game.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'unlock', team_token: savedAuth.team_token, code: codeToTry }),
      });
      lastGameState = unlocked;
    } catch {
      // Ignore if code wasn't applicable
    }
  }

  renderGame(lastGameState);

  // Light polling every 3s to sync session finish & live rank without disturbing active task inputs
  pollTimer = setInterval(async () => {
    if (!savedAuth?.team_token) return;
    try {
      const st = await apiFetch(`api/session.php?action=status&team_token=${encodeURIComponent(savedAuth.team_token)}`);
      if (st.session.status === 'finished' && lastGameState?.session?.status !== 'finished') {
        const fresh = await apiFetch(`api/game.php?action=state&team_token=${encodeURIComponent(savedAuth.team_token)}`);
        lastGameState = fresh;
        renderGame(fresh);
      } else if (st.team) {
        const scoreEl = document.getElementById('hud-score');
        if (scoreEl) scoreEl.textContent = `${st.team.score} Pkt.`;
      }
    } catch {
      // ignore transient offline
    }
  }, 3000);
}

function renderGame(state, unlockError = '') {
  cleanupEngines();

  const { session, team, active_task: task, next_target: target, route } = state;
  const pct = team.total_tasks > 0 ? Math.round((team.completed_count / team.total_tasks) * 100) : 0;

  let bodyHtml = '';

  // Resolution banner from just-completed station
  if (lastResolution) {
    bodyHtml += `
      <div class="aq-card" style="border-color:#86efac; background:#f0fdf4;">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:.5rem;">
          <strong style="color:#166534;">🎉 ${esc(lastResolution.feedback)}</strong>
          <button type="button" id="btn-dismiss-res" class="outline" style="padding:.15rem .5rem; font-size:.75rem; margin:0;">OK</button>
        </div>
        ${lastResolution.historical_fact ? `
          <p style="margin:.6rem 0 0; font-size:.9rem; color:#1f2937;">
            <strong>Wusstest du schon?</strong> ${esc(lastResolution.historical_fact)}
          </p>
        ` : ''}
      </div>
    `;
  }

  // Case A: Finished (either all tasks done or Admin ended session)
  if (team.finished || session.status === 'finished') {
    bodyHtml += renderFinishCard(state);
  }
  // Case B: Active Unlocked Task
  else if (task) {
    bodyHtml += renderActiveTaskCard(task, session);
  }
  // Case C: Next Station Finder (QR Scanner + 4-Char Code Input)
  else if (target) {
    bodyHtml += renderFinderCard(target, session, unlockError);
  }

  // Collapsible Route Overview
  bodyHtml += `
    <details class="aq-card" style="padding:.85rem 1.05rem;">
      <summary style="font-weight:700; cursor:pointer;">
        🗺️ Eure Ausstellungs-Route (${team.completed_count}/${team.total_tasks} erledigt)
      </summary>
      <div class="aq-progress-track"><div class="aq-progress-fill" style="width:${pct}%;"></div></div>
      <div class="aq-route-list" style="margin-top:.7rem;">
        ${route.map((r) => `
          <div class="aq-route-item ${esc(r.status)}">
            <div>
              <strong>${esc(r.panel_label)}</strong> · ${esc(r.title)}
              <div style="font-size:.76rem; color:var(--aq-muted);">${esc(r.task_type_label)} · ${esc(r.year_label)}</div>
            </div>
            <span class="aq-pill ${r.status === 'completed' ? 'aq-pill-green' : (r.status === 'unlocked' ? 'aq-pill-red' : '')}">
              ${r.status === 'completed' ? `✓ +${r.points_earned}` : (r.status === 'unlocked' ? 'Aktiv' : 'Offen')}
            </span>
          </div>
        `).join('')}
      </div>
      <div style="margin-top:.85rem; display:flex; justify-content:flex-end;">
        <button type="button" id="btn-quit-quest" class="outline secondary" style="font-size:.8rem; padding:.35rem .7rem; margin:0;">
          Quest verlassen / Neu starten
        </button>
      </div>
    </details>
  `;

  appEl.innerHTML = `
    <div class="aq-hud">
      <div class="aq-hud-team">
        <span class="aq-dot" style="background:${esc(team.avatar_color)};"></span>
        <span class="aq-hud-name">${esc(team.name)}</span>
      </div>
      <div class="aq-hud-stats">
        <span class="aq-pill aq-pill-dark" id="hud-score">${team.score} Pkt.</span>
        <span class="aq-pill aq-pill-dark">${team.completed_count}/${team.total_tasks}</span>
        ${session.mode === 'group' ? `<span class="aq-pill aq-pill-gold">#${team.rank}</span>` : ''}
      </div>
    </div>
    ${bodyHtml}
  `;

  // Bind common handlers
  appEl.querySelector('#btn-dismiss-res')?.addEventListener('click', () => {
    lastResolution = null;
    renderGame(state);
  });
  appEl.querySelector('#btn-quit-quest')?.addEventListener('click', () => {
    if (confirm('Aktuelle Quest auf diesem Gerät wirklich verlassen?')) {
      lastResolution = null;
      saveAuth(null);
      renderHome('join');
    }
  });
  appEl.querySelector('#btn-new-quest')?.addEventListener('click', () => {
    lastResolution = null;
    saveAuth(null);
    renderHome('join');
  });

  if (task && !team.finished && session.status !== 'finished') {
    bindActiveTaskHandlers(task, state);
  } else if (target && !team.finished && session.status !== 'finished') {
    bindFinderHandlers(target);
  }
}

function renderFinderCard(target, session, unlockError) {
  return `
    <div class="aq-card">
      <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:.4rem;">
        <span class="aq-pill aq-pill-red">📍 Nächste Station</span>
        <span class="aq-pill aq-pill-gold">${esc(target.task_type_label)} · ${target.points} Pkt.</span>
      </div>

      <h2 style="margin:.65rem 0 .2rem; font-size:1.45rem;">${esc(target.panel_label)}</h2>
      <p style="margin:0 0 .75rem; font-size:.98rem;">
        <strong>${esc(target.title)}</strong>
        ${target.year_label ? `<span style="color:var(--aq-muted);"> (${esc(target.year_label)})</span>` : ''}
      </p>

      ${target.detail_image_path ? `
        <div style="margin-bottom:.85rem;">
          <small style="font-weight:700; color:var(--aq-gold);">🔍 Such-Hinweis (Detail-Ausschnitt):</small>
          <img src="${url(target.detail_image_path)}" alt="Detail-Ausschnitt" class="aq-exhibit-img">
        </div>
      ` : ''}

      <p style="font-size:.9rem; color:var(--aq-muted); margin-bottom:.75rem;">
        Gehe zu <strong>${esc(target.panel_label)}</strong> in der Ausstellung und scanne den QR-Code am Bild – oder gib den 4-stelligen Code ein.
        ${session.mode === 'free' ? '<br><em>Im Freien Modus kannst du auch jede andere Schautafel direkt scannen!</em>' : ''}
      </p>

      ${unlockError ? `<div class="aq-alert aq-alert-error">${esc(unlockError)}</div>` : ''}

      <button type="button" id="btn-toggle-qr" style="width:100%; margin-bottom:.7rem;">
        📷 QR-Code an der Schautafel scannen
      </button>
      <div id="aq-qr-wrap" class="aq-qr-box hidden"></div>
      <div id="aq-qr-err"></div>

      <form id="form-unlock-code" style="margin-top:.75rem;">
        <label style="font-size:.86rem; font-weight:700; margin-bottom:.35rem;">
          Oder 4-stelligen Exponat-Code eingeben:
        </label>
        <div class="aq-code-row">
          <input type="text" name="code" class="aq-code-input" maxlength="6" placeholder="K4P8" autocomplete="off" required>
          <button type="submit">Freischalten</button>
        </div>
      </form>
    </div>
  `;
}

function bindFinderHandlers() {
  const qrWrap = appEl.querySelector('#aq-qr-wrap');
  const qrBtn = appEl.querySelector('#btn-toggle-qr');
  const qrErr = appEl.querySelector('#aq-qr-err');
  const codeForm = appEl.querySelector('#form-unlock-code');

  const submitCode = async (rawCode) => {
    try {
      const freshState = await apiFetch('api/game.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'unlock',
          team_token: savedAuth.team_token,
          code: rawCode,
        }),
      });
      lastResolution = null;
      lastGameState = freshState;
      renderGame(freshState);
    } catch (err) {
      renderGame(lastGameState, err.message);
    }
  };

  qrBtn?.addEventListener('click', async () => {
    qrErr.innerHTML = '';
    if (activeScanner?.active) {
      await activeScanner.stop();
      qrWrap.classList.add('hidden');
      qrBtn.textContent = '📷 QR-Code an der Schautafel scannen';
      return;
    }
    qrWrap.classList.remove('hidden');
    qrBtn.textContent = '✖ Kamera-Scanner schließen';
    activeScanner = new QuestQrScanner(
      qrWrap,
      (decoded) => {
        qrWrap.classList.add('hidden');
        submitCode(decoded);
      },
      (errMsg) => {
        qrWrap.classList.add('hidden');
        qrBtn.textContent = '📷 QR-Code an der Schautafel scannen';
        qrErr.innerHTML = `<div class="aq-alert aq-alert-error">${esc(errMsg)}</div>`;
      }
    );
    await activeScanner.start();
  });

  codeForm?.addEventListener('submit', (e) => {
    e.preventDefault();
    const code = String(new FormData(e.currentTarget).get('code') || '').trim().toUpperCase();
    if (code) submitCode(code);
  });
}

function renderActiveTaskCard(task, session) {
  const cfg = task.task_config || {};
  let mediaHtml = '';
  let interactionHtml = '';

  if (task.task_type === 'compare' && task.image_path && task.modern_image_path) {
    mediaHtml = `
      <div class="aq-compare-labels">
        <span>◀ Damals (${esc(task.year_label)})</span>
        <span>Heute ▶</span>
      </div>
      <div class="aq-compare-wrap" id="aq-cmp-box">
        <img src="${url(task.modern_image_path)}" alt="Moderne Vergleichsansicht">
        <img src="${url(task.image_path)}" alt="Historisches Foto" class="aq-compare-top" id="aq-cmp-top">
        <div class="aq-compare-divider" id="aq-cmp-div"></div>
      </div>
      <input type="range" id="aq-cmp-range" min="0" max="100" value="50" aria-label="Damals und Heute vergleichen">
    `;
  } else if (task.task_type === 'detail') {
    mediaHtml = `
      <div style="display:grid; grid-template-columns:1fr 1fr; gap:.5rem;">
        ${task.detail_image_path ? `<img src="${url(task.detail_image_path)}" alt="Detail" class="aq-exhibit-img" style="margin:0;">` : ''}
        ${task.image_path ? `<img src="${url(task.image_path)}" alt="Exponat" class="aq-exhibit-img" style="margin:0;">` : ''}
      </div>
    `;
  } else if (task.task_type === 'audio') {
    mediaHtml = `
      ${task.image_path ? `<img src="${url(task.image_path)}" alt="${esc(task.title)}" class="aq-exhibit-img">` : ''}
      <div id="aq-audio-mount"></div>
    `;
  } else if (task.task_type === 'puzzle') {
    mediaHtml = `<div id="aq-puzzle-mount"></div>`;
  } else if (task.task_type === 'selfie') {
    mediaHtml = `
      ${task.image_path ? `<img src="${url(task.image_path)}" alt="Vorlage" class="aq-exhibit-img" style="max-height:220px; object-fit:contain;">` : ''}
      <div id="aq-selfie-mount"></div>
    `;
  } else if (task.image_path) {
    mediaHtml = `<img src="${url(task.image_path)}" alt="${esc(task.title)}" class="aq-exhibit-img">`;
  }

  // Multiple-choice answer UI for quiz, detail, compare, audio
  if (['quiz', 'detail', 'compare', 'audio'].includes(task.task_type)) {
    const options = Array.isArray(cfg.options) ? cfg.options : [];
    interactionHtml = `
      <div class="aq-options" id="aq-quiz-options">
        ${options.map((opt, idx) => `
          <button type="button" class="aq-option-btn" data-index="${idx}">
            ${String.fromCharCode(65 + idx)}) ${esc(opt)}
          </button>
        `).join('')}
      </div>
      <div id="aq-task-feedback"></div>
    `;
  } else if (task.task_type === 'selfie') {
    interactionHtml = `
      <div id="aq-task-feedback"></div>
      <div style="margin-top:.75rem; text-align:center;">
        <button type="button" id="btn-selfie-no-photo" class="outline secondary" style="font-size:.82rem; padding:.35rem .75rem; margin:0;">
          Ohne Foto abschließen (reduzierte Punkte)
        </button>
      </div>
    `;
  } else {
    interactionHtml = `<div id="aq-task-feedback"></div>`;
  }

  return `
    <div class="aq-card">
      <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:.4rem;">
        <span class="aq-pill aq-pill-red">${esc(task.panel_label)} · ${esc(task.year_label)}</span>
        <span class="aq-pill aq-pill-gold">${esc(task.task_type_label)} · ${task.points} Pkt.</span>
      </div>
      <h2 style="margin:.6rem 0 .25rem; font-size:1.35rem;">${esc(task.title)}</h2>
      ${task.description ? `<p style="font-size:.88rem; color:var(--aq-muted); margin:0 0 .6rem;">${esc(task.description)}</p>` : ''}

      ${mediaHtml}

      <p style="font-weight:700; font-size:1.02rem; margin:.8rem 0 .4rem;">
        ${esc(task.task_prompt)}
      </p>

      ${interactionHtml}

      <div style="display:flex; justify-content:flex-end; margin-top:.75rem;">
        <button type="button" id="btn-skip-task" class="outline secondary" style="font-size:.78rem; padding:.3rem .65rem; margin:0;">
          Station überspringen
        </button>
      </div>
    </div>
  `;
}

function bindActiveTaskHandlers(task, state) {
  const startedAt = Date.now();
  const feedbackEl = appEl.querySelector('#aq-task-feedback');

  const submitSolution = async (payload) => {
    const durationSec = Math.max(1, Math.round((Date.now() - startedAt) / 1000));
    try {
      const res = await apiFetch('api/game.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'submit',
          team_token: savedAuth.team_token,
          exhibit_id: task.exhibit_id,
          duration_sec: durationSec,
          ...payload,
        }),
      });
      if (!res.correct) {
        feedbackEl.innerHTML = `<div class="aq-alert aq-alert-error">${esc(res.feedback)}</div>`;
        return;
      }
      lastResolution = {
        feedback: res.feedback,
        historical_fact: res.historical_fact,
        points_earned: res.points_earned,
      };
      lastGameState = res.state;
      renderGame(res.state);
    } catch (err) {
      feedbackEl.innerHTML = `<div class="aq-alert aq-alert-error">${esc(err.message)}</div>`;
    }
  };

  // Compare slider
  const cmpRange = appEl.querySelector('#aq-cmp-range');
  const cmpTop = appEl.querySelector('#aq-cmp-top');
  const cmpDiv = appEl.querySelector('#aq-cmp-div');
  if (cmpRange && cmpTop && cmpDiv) {
    cmpRange.addEventListener('input', () => {
      const val = Number(cmpRange.value);
      cmpTop.style.clipPath = `inset(0 ${100 - val}% 0 0)`;
      cmpDiv.style.left = `${val}%`;
    });
  }

  // Multiple-choice options
  appEl.querySelectorAll('#aq-quiz-options .aq-option-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const idx = Number(btn.dataset.index);
      btn.classList.add('selected');
      await submitSolution({ answer_index: idx });
    });
  });

  // Audio player
  if (task.task_type === 'audio') {
    const mount = appEl.querySelector('#aq-audio-mount');
    activeAudio = new QuestAudioPlayer(mount, {
      audioUrl: task.audio_path ? url(task.audio_path) : '',
      transcript: task.task_config?.transcript || '',
    });
    activeAudio.init();
  }

  // Puzzle engine
  if (task.task_type === 'puzzle') {
    const mount = appEl.querySelector('#aq-puzzle-mount');
    const puzzle = new QuestPuzzleEngine(mount, {
      imageUrl: task.image_path ? url(task.image_path) : url('assets/icons/icon-512.png'),
      gridSize: task.task_config?.grid_size || 3,
      onSolved: ({ moves }) => submitSolution({ solved: true, moves }),
    });
    puzzle.init().catch((err) => {
      feedbackEl.innerHTML = `<div class="aq-alert aq-alert-error">${esc(err.message)}</div>`;
    });
  }

  // Selfie studio
  if (task.task_type === 'selfie') {
    const mount = appEl.querySelector('#aq-selfie-mount');
    activeSelfie = new QuestSelfieStudio(mount, {
      historicUrl: task.image_path ? url(task.image_path) : '',
      overlayUrl: url(task.task_config?.overlay || 'assets/overlays/quest-frame.png'),
      exhibitTitle: task.title,
      teamName: state.team.name,
      allowGalleryOptIn: state.session.allow_selfie_optin,
      onUploadReady: async ({ imageData, optInGallery }) => {
        feedbackEl.innerHTML = '<p aria-busy="true">Collage wird hochgeladen…</p>';
        try {
          const uploaded = await apiFetch('api/selfie.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
              team_token: savedAuth.team_token,
              exhibit_id: task.exhibit_id,
              image_data: imageData,
              opt_in_gallery: optInGallery,
              caption: task.title,
            }),
          });
          await submitSolution({ selfie_id: uploaded.selfie_id });
        } catch (err) {
          feedbackEl.innerHTML = `<div class="aq-alert aq-alert-error">${esc(err.message)}</div>`;
        }
      },
    });
    activeSelfie.init();

    appEl.querySelector('#btn-selfie-no-photo')?.addEventListener('click', () => {
      submitSolution({ selfie_id: null });
    });
  }

  // Skip button
  appEl.querySelector('#btn-skip-task')?.addEventListener('click', async () => {
    if (!confirm('Diese Station wirklich ohne Punkte überspringen?')) return;
    try {
      const fresh = await apiFetch('api/game.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'skip',
          team_token: savedAuth.team_token,
          exhibit_id: task.exhibit_id,
        }),
      });
      lastGameState = fresh;
      renderGame(fresh);
    } catch (err) {
      feedbackEl.innerHTML = `<div class="aq-alert aq-alert-error">${esc(err.message)}</div>`;
    }
  });
}

function renderFinishCard(state) {
  const { team, session } = state;
  return `
    <div class="aq-hero" style="text-align:center;">
      <span class="aq-kicker">Quest abgeschlossen</span>
      <h2 style="font-size:1.7rem; margin:.35rem 0;">🏆 Großartig, ${esc(team.name)}!</h2>
      <p style="margin:0 0 1rem; opacity:.92;">
        ${session.status === 'finished' ? 'Die Ausstellungs-Session wurde beendet.' : 'Ihr habt alle Stationen eurer Zeitreise absolviert!'}
      </p>
      <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:.5rem; background:rgba(255,255,255,.1); padding:.85rem; border-radius:14px;">
        <div>
          <div style="font-size:1.45rem; font-weight:900; color:#fde68a;">${team.score}</div>
          <div style="font-size:.75rem; opacity:.85;">Punkte</div>
        </div>
        <div>
          <div style="font-size:1.45rem; font-weight:900;">${team.completed_count}/${team.total_tasks}</div>
          <div style="font-size:.75rem; opacity:.85;">Stationen</div>
        </div>
        <div>
          <div style="font-size:1.45rem; font-weight:900;">${session.mode === 'group' ? `#${team.rank}` : formatTime(team.total_time_sec)}</div>
          <div style="font-size:.75rem; opacity:.85;">${session.mode === 'group' ? `von ${team.team_total}` : 'Zeit'}</div>
        </div>
      </div>
      <button type="button" id="btn-new-quest" style="margin-top:1rem; background:#ffffff; color:#1b222c; border:none; font-weight:800;">
        Neue Quest starten
      </button>
    </div>
  `;
}

boot();
