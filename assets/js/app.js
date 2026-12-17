import { QuestQrScanner } from './qr-scanner.js';
import { QuestPuzzleEngine } from './puzzle-engine.js';
import { QuestAudioPlayer } from './audio-player.js';
import { QuestSelfieStudio } from './selfie-studio.js';

const BASE = window.AQUEST_BASE || '';
const STORAGE_KEY = 'aquest_player_session_v1';
const A11Y_KEY = 'aquest_a11y_v1';
const CREATOR_KEY = 'aquest_creator_tokens_v1';

const appEl = document.getElementById('aq-app');

let savedAuth = loadJson(STORAGE_KEY, null);
let a11yState = loadJson(A11Y_KEY, { largeText: false, highContrast: false });
let pollTimer = null;
let activeScanner = null;
let activeAudio = null;
let activeSelfie = null;
let activeSpeakBtn = null;
let lastResolution = null; // { feedback, historical_fact, points_earned }
let lastGameState = null;
let bonusMode = false;

const urlParams = new URLSearchParams(window.location.search);
let pendingQrCode = urlParams.get('code') || '';
const prefillJoinCode = (urlParams.get('join') || '').toUpperCase();
const urlGroupCode = (urlParams.get('group') || '').toUpperCase();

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

function loadJson(key, fallback) {
  try {
    const raw = localStorage.getItem(key);
    return raw ? JSON.parse(raw) : fallback;
  } catch {
    return fallback;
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

function saveCreatorToken(code, token) {
  if (!code || !token) return;
  const map = loadJson(CREATOR_KEY, {});
  map[String(code).toUpperCase()] = token;
  localStorage.setItem(CREATOR_KEY, JSON.stringify(map));
}

function getCreatorToken(code) {
  if (!code) return null;
  const map = loadJson(CREATOR_KEY, {});
  return map[String(code).toUpperCase()] || null;
}

function rollTeamName() {
  const adj = ['Flinke', 'Schlaue', 'Mutige', 'Wache', 'Goldene', 'Kärntner', 'Neugierige', 'Starke'];
  const nouns = ['Zeitfüchse', 'Zahnräder', 'Entdecker', 'Spürnasen', 'Uhrwerke', 'Kompasse', 'Tüftler', 'Werkbänke'];
  return `${adj[Math.floor(Math.random() * adj.length)]} ${nouns[Math.floor(Math.random() * nouns.length)]}`;
}

async function apiFetch(endpoint, options = {}) {
  const res = await fetch(url(endpoint), options);
  const data = await res.json().catch(() => ({ error: 'Unerwartete Serverantwort.' }));
  if (!res.ok) {
    throw new Error(data.error || `HTTP ${res.status}`);
  }
  return data;
}

// ============================================================================
// Accessibility: Font Size, High Contrast & Text-to-Speech
// ============================================================================
function applyA11y() {
  document.documentElement.classList.toggle('aq-large-text', Boolean(a11yState.largeText));
  document.body.classList.toggle('aq-high-contrast', Boolean(a11yState.highContrast));

  const fontBtn = document.getElementById('btn-a11y-font');
  const contrastBtn = document.getElementById('btn-a11y-contrast');
  if (fontBtn) fontBtn.setAttribute('aria-pressed', a11yState.largeText ? 'true' : 'false');
  if (contrastBtn) contrastBtn.setAttribute('aria-pressed', a11yState.highContrast ? 'true' : 'false');
}

function initA11y() {
  applyA11y();
  document.getElementById('btn-a11y-font')?.addEventListener('click', () => {
    a11yState.largeText = !a11yState.largeText;
    localStorage.setItem(A11Y_KEY, JSON.stringify(a11yState));
    applyA11y();
  });
  document.getElementById('btn-a11y-contrast')?.addEventListener('click', () => {
    a11yState.highContrast = !a11yState.highContrast;
    localStorage.setItem(A11Y_KEY, JSON.stringify(a11yState));
    applyA11y();
  });
}

function stopSpeech() {
  if ('speechSynthesis' in window) {
    window.speechSynthesis.cancel();
  }
  if (activeSpeakBtn) {
    activeSpeakBtn.setAttribute('aria-pressed', 'false');
    activeSpeakBtn.textContent = activeSpeakBtn.dataset.label || '🔊 Vorlesen';
    activeSpeakBtn = null;
  }
}

function speakText(text, btnEl) {
  if (!('speechSynthesis' in window) || !text) return;
  const wasSame = activeSpeakBtn === btnEl && window.speechSynthesis.speaking;
  stopSpeech();
  if (wasSame) return;

  const utt = new SpeechSynthesisUtterance(text);
  utt.lang = 'de-AT';
  utt.rate = 0.98;
  utt.onend = () => stopSpeech();
  utt.onerror = () => stopSpeech();

  if (btnEl) {
    activeSpeakBtn = btnEl;
    btnEl.setAttribute('aria-pressed', 'true');
    btnEl.textContent = '⏹ Stoppen';
  }
  window.speechSynthesis.speak(utt);
}

function speakBtnHtml(id, label = '🔊 Vorlesen') {
  if (!('speechSynthesis' in window)) return '';
  return `<button type="button" id="${id}" class="outline secondary aq-speak-btn" aria-pressed="false" data-label="${esc(label)}">${label}</button>`;
}

function cleanupEngines() {
  stopSpeech();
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

function renderQrSvg(containerEl, text, cellSize = 4) {
  if (!containerEl || typeof window.qrcode === 'undefined') return;
  const qr = window.qrcode(0, 'M');
  qr.addData(text);
  qr.make();
  containerEl.innerHTML = qr.createSvgTag(cellSize, 0);
}

// ============================================================================
// Bootstrapping
// ============================================================================
async function boot() {
  initA11y();

  if (urlGroupCode) {
    await enterGroupView(urlGroupCode, false);
    return;
  }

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
  renderHome();
}

// ============================================================================
// View 1: Zero-Friction Home / Entry
// ============================================================================
function renderHome(errorMsg = '', prefillGroup = prefillJoinCode) {
  stopPolling();
  cleanupEngines();

  const initialTeamName = rollTeamName();

  appEl.innerHTML = `
    <section class="aq-hero">
      <span class="aq-kicker">AK Kärnten · Zeitreise Arbeit</span>
      <h2 style="margin:0 0 .25rem; font-size:1.38rem;">Arbeitswelten-Quest – in 3 Schritten los</h2>
      <ol class="aq-steps-3">
        <li><span class="aq-step-num">1</span><span>Teamnamen würfeln oder selbst eintippen.</span></li>
        <li><span class="aq-step-num">2</span><span>Als Klasse euer Kürzel (z. B. <strong>4B</strong>) wählen – oder allein starten.</span></li>
        <li><span class="aq-step-num">3</span><span>Beliebige Schautafel scannen, Aufgabe lösen &amp; Punkte sammeln!</span></li>
      </ol>
    </section>

    <div id="aq-scan-preview"></div>

    <div class="aq-card">
      ${errorMsg ? `<div class="aq-alert aq-alert-error" role="alert">${esc(errorMsg)}</div>` : ''}

      <form id="form-quick-start">
        <label for="inp-team-name">
          Euer Teamname
        </label>
        <div style="display:grid; grid-template-columns:1fr auto; gap:.5rem; margin-bottom:.85rem;">
          <input type="text" id="inp-team-name" name="team_name" maxlength="32" value="${esc(initialTeamName)}" required style="margin:0;">
          <button type="button" id="btn-roll-name" class="outline secondary" title="Neuen Teamnamen würfeln" style="margin:0; padding-inline:.85rem; white-space:nowrap;">🎲 Würfeln</button>
        </div>

        <label for="inp-group">
          Gruppe / Klasse <span style="font-weight:400; color:var(--aq-muted);">(freiwillig – leer lassen für Einzel-Tour)</span>
        </label>
        <input type="text" id="inp-group" name="group_input" maxlength="32"
               placeholder="z. B. 4B oder 4-stelligen Code"
               value="${esc(prefillGroup)}" autocomplete="off" style="margin-bottom:.35rem;">

        <div id="aq-active-groups" style="margin-bottom:.9rem;"></div>

        <details style="margin-bottom:.95rem; font-size:.9rem;">
          <summary style="cursor:pointer; color:var(--aq-muted); font-weight:600;">⚙️ Tour-Umfang anpassen (Standard: 10 Stationen)</summary>
          <label style="margin-top:.5rem; margin-bottom:0;">
            Wie viele Stationen wollt ihr mindestens lösen?
            <select name="task_count" style="margin-top:.3rem; margin-bottom:0;">
              <option value="8">Kurz-Tour (8 Stationen)</option>
              <option value="10" selected>Standard-Tour (10 Stationen)</option>
              <option value="15">Große Tour (15 Stationen)</option>
              <option value="40">Alle 40 Exponate (Komplett)</option>
            </select>
          </label>
        </details>

        <button type="submit" id="btn-quick-start" class="aq-primary-cta">
          ▶ Sofort loslegen
        </button>
      </form>
    </div>

    <details class="aq-card" style="padding:.95rem 1.15rem;">
      <summary style="font-weight:700; cursor:pointer;">
        ➕ Neue Gruppe mit eigenem QR-Code erstellen (z. B. für Lehrkräfte)
      </summary>
      <p style="font-size:.86rem; color:var(--aq-muted); margin:.65rem 0;">
        Ideal, wenn alle Teams einer Klasse per QR-Code beitreten und eine gemeinsame Live-Rangliste sehen sollen – ohne Login.
      </p>
      <form id="form-create-group">
        <label>
          Gruppenname / Klasse
          <input type="text" name="title" maxlength="40" placeholder="z. B. 4B HAK Klagenfurt" required>
        </label>
        <label>
          Ziel-Stationen pro Team
          <select name="task_count">
            <option value="8">8 Stationen (ca. 25 Min.)</option>
            <option value="10" selected>10 Stationen (ca. 35 Min.)</option>
            <option value="15">15 Stationen (ca. 50 Min.)</option>
            <option value="40">Alle 40 Exponate</option>
          </select>
        </label>
        <label style="display:flex; align-items:flex-start; gap:.55rem; font-size:.9rem;">
          <input type="checkbox" name="allow_selfie_optin" checked style="margin-top:.2rem;">
          <span>Freiwillige Foto-Freigabe für die spätere Ausstellungs-Galerie erlauben</span>
        </label>
        <label style="display:flex; align-items:flex-start; gap:.55rem; font-size:.9rem; margin-bottom:.9rem;">
          <input type="checkbox" name="wait_in_lobby" style="margin-top:.2rem;">
          <span>Erst gemeinsam starten, wenn alle im Warteraum sind</span>
        </label>

        <div style="display:grid; gap:.55rem;">
          <button type="submit" data-join="0" class="outline" style="margin:0;">
            📱 Gruppe erstellen &amp; QR-Code / Rangliste anzeigen
          </button>
          <button type="submit" data-join="1" style="margin:0;">
            🚀 Gruppe erstellen &amp; direkt mitspielen
          </button>
        </div>
      </form>
    </details>

    <p style="text-align:center; font-size:.82rem; color:var(--aq-muted); margin-top:1.15rem;">
      Ausstellungsleitung &amp; 40 Exponate: <a href="${url('admin/index.php')}">Admin-Bereich</a>
    </p>
  `;

  const teamInput = appEl.querySelector('#inp-team-name');
  const groupInput = appEl.querySelector('#inp-group');

  appEl.querySelector('#btn-roll-name').addEventListener('click', () => {
    teamInput.value = rollTeamName();
  });

  // Hydrate active open groups + optional Scan-to-Start preview
  hydrateHomeMeta(groupInput);

  appEl.querySelector('#form-quick-start').addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.currentTarget);
    const btn = appEl.querySelector('#btn-quick-start');
    btn.setAttribute('aria-busy', 'true');
    btn.disabled = true;
    try {
      const data = await apiFetch('api/session.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'quick_start',
          team_name: String(fd.get('team_name') || '').trim(),
          group_input: String(fd.get('group_input') || '').trim(),
          task_count: Number(fd.get('task_count') || 10),
          exhibit_code: pendingQrCode,
        }),
      });
      saveAuth({ team_token: data.team.token, session_code: data.session.code });
      pendingQrCode = '';
      if (window.location.search) {
        history.replaceState({}, '', url(''));
      }
      if (data.session.status === 'lobby') {
        const st = await apiFetch(`api/session.php?action=status&team_token=${encodeURIComponent(data.team.token)}`);
        enterLobby(st);
      } else {
        await enterGame();
      }
    } catch (err) {
      renderHome(err.message, String(fd.get('group_input') || '').trim());
    }
  });

  const createForm = appEl.querySelector('#form-create-group');
  createForm.querySelectorAll('button[type="submit"]').forEach((submitBtn) => {
    submitBtn.addEventListener('click', () => {
      createForm.dataset.join = submitBtn.dataset.join || '0';
    });
  });

  createForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(e.currentTarget);
    const joinAsTeam = e.currentTarget.dataset.join === '1';
    const buttons = e.currentTarget.querySelectorAll('button[type="submit"]');
    buttons.forEach((b) => { b.disabled = true; });

    try {
      const data = await apiFetch('api/session.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'create_self_group',
          title: String(fd.get('title') || '').trim(),
          task_count: Number(fd.get('task_count') || 10),
          allow_selfie_optin: fd.get('allow_selfie_optin') === 'on',
          wait_in_lobby: fd.get('wait_in_lobby') === 'on',
          join_as_team: joinAsTeam,
          team_name: teamInput.value.trim() || rollTeamName(),
        }),
      });
      saveCreatorToken(data.session.code, data.creator_token);
      if (data.team) {
        saveAuth({ team_token: data.team.token, session_code: data.session.code });
        if (data.session.status === 'lobby') {
          const st = await apiFetch(`api/session.php?action=status&team_token=${encodeURIComponent(data.team.token)}`);
          enterLobby(st);
        } else {
          await enterGame();
        }
      } else {
        await enterGroupView(data.session.code, false);
      }
    } catch (err) {
      renderHome(err.message);
    }
  });
}

async function hydrateHomeMeta(groupInput) {
  try {
    const query = pendingQrCode
      ? `api/session.php?action=active_groups&exhibit_code=${encodeURIComponent(pendingQrCode)}`
      : 'api/session.php?action=active_groups';
    const data = await apiFetch(query);

    const previewEl = document.getElementById('aq-scan-preview');
    const ctaBtn = document.getElementById('btn-quick-start');
    if (data.exhibit_preview && previewEl) {
      const ex = data.exhibit_preview;
      previewEl.innerHTML = `
        <div class="aq-card" style="background:#fffbeb; border-color:#fcd34d; padding:.9rem 1.05rem;">
          <div style="display:flex; justify-content:space-between; align-items:center; gap:.5rem; flex-wrap:wrap;">
            <span class="aq-pill aq-pill-gold">📍 Schautafel erkannt</span>
            <span class="aq-pill">${esc(ex.task_type_label)}</span>
          </div>
          <p style="margin:.45rem 0 0; font-size:.95rem;">
            <strong>${esc(ex.panel_label)} · ${esc(ex.title)}</strong>${ex.year_label ? ` (${esc(ex.year_label)})` : ''}<br>
            <span style="font-size:.86rem; color:var(--aq-muted);">Nach dem Start öffnet sich diese Station sofort.</span>
          </p>
        </div>
      `;
      if (ctaBtn) {
        ctaBtn.textContent = `▶ Loslegen & ${ex.panel_label} öffnen`;
      }
    }

    const groupsEl = document.getElementById('aq-active-groups');
    if (groupsEl && Array.isArray(data.groups) && data.groups.length > 0) {
      groupsEl.innerHTML = `
        <div style="font-size:.8rem; font-weight:700; color:var(--aq-muted);">Gerade aktive Gruppen (antippen zum Beitreten):</div>
        <div class="aq-chip-group">
          ${data.groups.map((g) => `
            <button type="button" class="aq-chip" data-code="${esc(g.code)}">
              <span>${esc(g.title)}</span>
              <span style="opacity:.7; font-size:.78rem;">(${g.team_count})</span>
            </button>
          `).join('')}
        </div>
      `;
      groupsEl.querySelectorAll('.aq-chip').forEach((chip) => {
        if (groupInput.value.trim().toUpperCase() === chip.dataset.code) {
          chip.classList.add('active');
        }
        chip.addEventListener('click', () => {
          groupsEl.querySelectorAll('.aq-chip').forEach((c) => c.classList.remove('active'));
          chip.classList.add('active');
          groupInput.value = chip.dataset.code;
        });
      });
    }
  } catch {
    // Non-blocking enhancement
  }
}

// ============================================================================
// View 2: Waiting Room (Warteraum)
// ============================================================================
function enterLobby(initialStatus) {
  stopPolling();
  cleanupEngines();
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
  const creatorToken = getCreatorToken(st.session.code);
  const joinUrl = `${window.location.origin}${url(`?join=${encodeURIComponent(st.session.code)}`)}`;

  appEl.innerHTML = `
    <div class="aq-card" style="text-align:center;">
      <span class="aq-pill aq-pill-gold">⏳ Warteraum</span>
      <h2 style="margin:.6rem 0 .25rem;">${esc(st.session.title)}</h2>
      <p style="margin:0 0 .75rem; color:var(--aq-muted); font-size:.92rem;">
        Gruppen-Code: <strong style="font-family:monospace; font-size:1.25rem; color:var(--aq-red);">${esc(st.session.code)}</strong>
        · ${st.session.task_count} Stationen
      </p>
      <div id="lobby-qr-box" style="display:inline-block; background:#fff; padding:8px; border-radius:10px; border:1px solid var(--aq-border); margin-bottom:.65rem;"></div>
      <p aria-busy="true" style="margin:0; font-size:.88rem; color:var(--aq-muted);">
        Sobald die Gruppe gestartet wird, beginnt eure Tour automatisch.
      </p>
      ${creatorToken ? `
        <button type="button" id="btn-creator-start-lobby" style="width:100%; margin-top:.85rem;">
          ▶ Quest jetzt für alle starten
        </button>
      ` : ''}
    </div>

    <div class="aq-card">
      <h3 style="font-size:1rem; margin-top:0;">Euer Teamname</h3>
      <form id="form-rename" style="display:flex; gap:.5rem;">
        <input type="text" name="name" maxlength="32" value="${esc(team.name)}" required style="margin:0;">
        <button type="submit" class="outline" style="margin:0; white-space:nowrap;">Ändern</button>
      </form>
      <div id="rename-msg"></div>
    </div>

    <div class="aq-card">
      <div style="display:flex; justify-content:space-between; align-items:center;">
        <h3 style="font-size:1rem; margin:0;">Teams im Warteraum</h3>
        <span class="aq-pill" id="lobby-count">${st.teams.length}</span>
      </div>
      <div class="aq-team-list" id="lobby-teams"></div>
      <button type="button" id="btn-leave-lobby" class="outline secondary" style="width:100%; margin-top:.6rem; font-size:.85rem;">
        Gruppe verlassen
      </button>
    </div>
  `;

  renderQrSvg(appEl.querySelector('#lobby-qr-box'), joinUrl, 3);
  updateLobbyTeams(st);

  appEl.querySelector('#btn-creator-start-lobby')?.addEventListener('click', async () => {
    try {
      await apiFetch('api/session.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'self_start', code: st.session.code, creator_token: creatorToken }),
      });
      await enterGame();
    } catch (err) {
      alert(err.message);
    }
  });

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
    renderHome();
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
// View 3: Active Game & Free Station Choice
// ============================================================================
async function enterGame() {
  stopPolling();
  bonusMode = false;
  const state = await apiFetch(`api/game.php?action=state&team_token=${encodeURIComponent(savedAuth.team_token)}`);
  lastGameState = state;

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
  const totalGoal = team.goal_tasks || team.total_tasks || 1;
  const pct = Math.min(100, Math.round((team.completed_count / totalGoal) * 100));
  const showFinish = session.status === 'finished' || (team.goal_reached && !task && !bonusMode);

  let bodyHtml = '';

  if (lastResolution) {
    bodyHtml += `
      <div class="aq-card" style="border-color:#86efac; background:#f0fdf4;">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:.5rem; flex-wrap:wrap;">
          <strong style="color:#166534;">🎉 ${esc(lastResolution.feedback)}</strong>
          <div style="display:flex; gap:.35rem; align-items:center;">
            ${lastResolution.historical_fact ? speakBtnHtml('btn-speak-res', '🔊 Vorlesen') : ''}
            <button type="button" id="btn-dismiss-res" class="outline" style="padding:.22rem .55rem; font-size:.78rem; margin:0;">OK</button>
          </div>
        </div>
        ${lastResolution.historical_fact ? `
          <p style="margin:.6rem 0 0; font-size:.92rem; color:#1f2937;">
            <strong>Wusstest du schon?</strong> ${esc(lastResolution.historical_fact)}
          </p>
        ` : ''}
      </div>
    `;
  }

  if (showFinish) {
    bodyHtml += renderFinishCard(state);
  } else if (task) {
    bodyHtml += renderActiveTaskCard(task);
  } else if (target) {
    bodyHtml += renderFinderCard(target, unlockError);
  }

  bodyHtml += `
    <details class="aq-card" style="padding:.85rem 1.05rem;">
      <summary style="font-weight:700; cursor:pointer;">
        🗺️ Eure Ausstellungs-Tour (${team.completed_count}/${totalGoal} Ziel-Stationen)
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
      <div style="margin-top:.85rem; display:flex; justify-content:space-between; gap:.5rem; flex-wrap:wrap;">
        ${session.mode !== 'free' ? `
          <button type="button" id="btn-route-rank" class="outline" style="font-size:.82rem; padding:.38rem .75rem; margin:0;">
            🏆 Gruppen-Rangliste &amp; QR-Code
          </button>
        ` : '<span></span>'}
        <button type="button" id="btn-quit-quest" class="outline secondary" style="font-size:.82rem; padding:.38rem .75rem; margin:0;">
          Quest verlassen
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
        <span class="aq-pill aq-pill-dark">${team.completed_count}/${totalGoal}</span>
        ${session.mode !== 'free' ? `<button type="button" id="btn-hud-rank" class="aq-pill aq-pill-gold" style="border:none; cursor:pointer; margin:0;" title="Gruppen-Rangliste &amp; Code teilen">🏆 #${team.rank}</button>` : ''}
      </div>
    </div>
    ${bodyHtml}
  `;

  appEl.querySelector('#btn-dismiss-res')?.addEventListener('click', () => {
    lastResolution = null;
    renderGame(state);
  });

  appEl.querySelector('#btn-speak-res')?.addEventListener('click', (e) => {
    if (lastResolution) {
      speakText(`${lastResolution.feedback}. Wusstest du schon? ${lastResolution.historical_fact || ''}`, e.currentTarget);
    }
  });

  const openRank = () => enterGroupView(session.code, true);
  appEl.querySelector('#btn-hud-rank')?.addEventListener('click', openRank);
  appEl.querySelector('#btn-route-rank')?.addEventListener('click', openRank);
  appEl.querySelector('#btn-finish-rank')?.addEventListener('click', openRank);

  appEl.querySelector('#btn-bonus-continue')?.addEventListener('click', () => {
    bonusMode = true;
    renderGame(state);
  });

  appEl.querySelector('#btn-quit-quest')?.addEventListener('click', () => {
    if (confirm('Aktuelle Quest auf diesem Gerät wirklich verlassen?')) {
      lastResolution = null;
      bonusMode = false;
      saveAuth(null);
      renderHome();
    }
  });

  appEl.querySelector('#btn-new-quest')?.addEventListener('click', () => {
    lastResolution = null;
    bonusMode = false;
    saveAuth(null);
    renderHome();
  });

  if (task && !showFinish) {
    bindActiveTaskHandlers(task, state);
  } else if (target && !showFinish) {
    bindFinderHandlers();
  }
}

function renderFinderCard(target, unlockError) {
  return `
    <div class="aq-card">
      <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:.4rem;">
        <span class="aq-pill aq-pill-red">📍 Vorschlag für eure nächste Station</span>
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
        Geht zu <strong>${esc(target.panel_label)}</strong> – <strong>oder scannt einfach eine beliebige freie Schautafel</strong>, wenn vor dieser Tafel gerade viel los ist!
      </p>

      ${unlockError ? `<div class="aq-alert aq-alert-error" role="alert">${esc(unlockError)}</div>` : ''}

      <button type="button" id="btn-toggle-qr" style="width:100%; margin-bottom:.7rem; min-height:50px;">
        📷 QR-Code an einer Schautafel scannen
      </button>
      <div id="aq-qr-wrap" class="aq-qr-box hidden"></div>
      <div id="aq-qr-err"></div>

      <form id="form-unlock-code" style="margin-top:.75rem;">
        <label style="font-size:.86rem; font-weight:700; margin-bottom:.35rem;">
          Oder 4-stelligen Tafel-Code eingeben:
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
      qrBtn.textContent = '📷 QR-Code an einer Schautafel scannen';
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
        qrBtn.textContent = '📷 QR-Code an einer Schautafel scannen';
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

function renderActiveTaskCard(task) {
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
          Ohne Foto weiter (reduzierte Punkte)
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
        <div style="display:flex; gap:.35rem; align-items:center;">
          <span class="aq-pill aq-pill-gold">${esc(task.task_type_label)} · ${task.points} Pkt.</span>
          ${speakBtnHtml('btn-speak-task', '🔊 Vorlesen')}
        </div>
      </div>
      <h2 style="margin:.6rem 0 .25rem; font-size:1.35rem;">${esc(task.title)}</h2>
      ${task.description ? `<p style="font-size:.9rem; color:var(--aq-muted); margin:0 0 .6rem;">${esc(task.description)}</p>` : ''}

      ${mediaHtml}

      <p style="font-weight:700; font-size:1.05rem; margin:.8rem 0 .4rem;">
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

  appEl.querySelector('#btn-speak-task')?.addEventListener('click', (e) => {
    const cfg = task.task_config || {};
    const parts = [task.title, task.description, task.task_prompt];
    if (Array.isArray(cfg.options)) {
      cfg.options.forEach((opt, i) => parts.push(`Option ${String.fromCharCode(65 + i)}: ${opt}`));
    }
    if (cfg.transcript) parts.push(cfg.transcript);
    speakText(parts.filter(Boolean).join('. '), e.currentTarget);
  });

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
        feedbackEl.innerHTML = `<div class="aq-alert aq-alert-error" role="alert">${esc(res.feedback)}</div>`;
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

  appEl.querySelectorAll('#aq-quiz-options .aq-option-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const idx = Number(btn.dataset.index);
      btn.classList.add('selected');
      await submitSolution({ answer_index: idx });
    });
  });

  if (task.task_type === 'audio') {
    const mount = appEl.querySelector('#aq-audio-mount');
    activeAudio = new QuestAudioPlayer(mount, {
      audioUrl: task.audio_path ? url(task.audio_path) : '',
      transcript: task.task_config?.transcript || '',
    });
    activeAudio.init();
  }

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

  if (task.task_type === 'selfie') {
    const mount = appEl.querySelector('#aq-selfie-mount');
    activeSelfie = new QuestSelfieStudio(mount, {
      historicUrl: task.image_path ? url(task.image_path) : '',
      overlayUrl: url(task.task_config?.overlay || 'assets/overlays/quest-frame.png'),
      exhibitTitle: task.title,
      teamName: state.team.name,
      allowGalleryOptIn: state.session.allow_selfie_optin,
      onUploadReady: async ({ imageData, optInGallery }) => {
        try {
          if (optInGallery && state.session.allow_selfie_optin) {
            feedbackEl.innerHTML = '<p aria-busy="true">Collage wird für die Ausstellungs-Galerie gespeichert…</p>';
            const uploaded = await apiFetch('api/selfie.php', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({
                team_token: savedAuth.team_token,
                exhibit_id: task.exhibit_id,
                image_data: imageData,
                opt_in_gallery: true,
                caption: task.title,
              }),
            });
            await submitSolution({ selfie_id: uploaded.selfie_id, collage_created: true });
          } else {
            await submitSolution({ collage_created: true });
          }
        } catch (err) {
          feedbackEl.innerHTML = `<div class="aq-alert aq-alert-error">${esc(err.message)}</div>`;
        }
      },
    });
    activeSelfie.init();

    appEl.querySelector('#btn-selfie-no-photo')?.addEventListener('click', () => {
      submitSolution({ selfie_id: null, collage_created: false });
    });
  }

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
  const goalTasks = team.goal_tasks || team.total_tasks;
  return `
    <div class="aq-hero" style="text-align:center;">
      <span class="aq-kicker">${session.status === 'finished' ? 'Tour beendet' : 'Etappenziel erreicht'}</span>
      <h2 style="font-size:1.65rem; margin:.35rem 0;">🏆 Großartig, ${esc(team.name)}!</h2>
      <p style="margin:0 0 1rem; opacity:.92;">
        ${session.status === 'finished'
          ? 'Diese Gruppen-Tour wurde beendet.'
          : `Ihr habt euer Ziel von ${goalTasks} Stationen geschafft!`}
      </p>
      <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:.5rem; background:rgba(255,255,255,.12); padding:.85rem; border-radius:14px;">
        <div>
          <div style="font-size:1.45rem; font-weight:900; color:#fde68a;">${team.score}</div>
          <div style="font-size:.75rem; opacity:.85;">Punkte</div>
        </div>
        <div>
          <div style="font-size:1.45rem; font-weight:900;">${team.completed_count}/${goalTasks}</div>
          <div style="font-size:.75rem; opacity:.85;">Stationen</div>
        </div>
        <div>
          <div style="font-size:1.45rem; font-weight:900;">${session.mode !== 'free' ? `#${team.rank}` : formatTime(team.total_time_sec)}</div>
          <div style="font-size:.75rem; opacity:.85;">${session.mode !== 'free' ? `von ${team.team_total}` : 'Zeit'}</div>
        </div>
      </div>

      <div style="display:grid; gap:.55rem; margin-top:1rem;">
        ${team.can_continue_bonus ? `
          <button type="button" id="btn-bonus-continue" style="margin:0; background:#fbbf24; color:#111827; border:none; font-weight:800;">
            🧭 Weiter entdecken (Bonus-Stationen)
          </button>
        ` : ''}
        ${session.mode !== 'free' ? `
          <button type="button" id="btn-finish-rank" style="margin:0; background:rgba(255,255,255,.18); color:#fff; border:1px solid rgba(255,255,255,.45); font-weight:700;">
            🏆 Live-Rangliste &amp; QR-Code
          </button>
        ` : ''}
        <button type="button" id="btn-new-quest" style="margin:0; background:#ffffff; color:#1b222c; border:none; font-weight:800;">
          Neue Tour starten
        </button>
      </div>
    </div>
  `;
}

// ============================================================================
// View 4: Public Group View & Live Leaderboard (for Teachers, Phones, Tablets)
// ============================================================================
async function enterGroupView(code, returnToGame = false) {
  stopPolling();
  cleanupEngines();

  const renderLeaderboard = async () => {
    try {
      const data = await apiFetch(`api/session.php?action=leaderboard&code=${encodeURIComponent(code)}`);
      const s = data.session;
      const teams = data.teams || [];
      const creatorToken = getCreatorToken(s.code);
      const joinUrl = `${window.location.origin}${url(`?join=${encodeURIComponent(s.code)}`)}`;
      const medals = ['🥇', '🥈', '🥉'];

      appEl.innerHTML = `
        <div class="aq-card" style="text-align:center;">
          <div style="display:flex; justify-content:space-between; align-items:center; gap:.5rem; margin-bottom:.6rem; flex-wrap:wrap;">
            <span class="aq-pill ${s.status === 'active' ? 'aq-pill-green' : (s.status === 'lobby' ? 'aq-pill-gold' : '')}">
              ${s.status === 'active' ? '● Läuft gerade' : (s.status === 'lobby' ? '⏳ Warteraum' : '🏁 Beendet')}
            </span>
            ${returnToGame || savedAuth?.session_code === s.code ? `
              <button type="button" id="btn-back-to-game" class="outline" style="padding:.28rem .7rem; font-size:.82rem; margin:0;">
                ← Zurück zum Spiel
              </button>
            ` : `
              <button type="button" id="btn-back-home" class="outline secondary" style="padding:.28rem .7rem; font-size:.82rem; margin:0;">
                ← Startseite
              </button>
            `}
          </div>

          <h2 style="margin:.2rem 0;">${esc(s.title)}</h2>
          <div style="font-size:.85rem; color:var(--aq-muted); margin-bottom:.75rem;">
            Code zum Mitspielen für andere Teams:
          </div>
          <div class="aq-join-code-giant" style="font-size:2.4rem; margin-bottom:.6rem;">${esc(s.code)}</div>
          <div id="group-join-qr" style="display:inline-block; background:#fff; padding:8px; border-radius:10px; border:1px solid var(--aq-border); margin-bottom:.6rem;"></div>
          <div style="display:flex; gap:.5rem; justify-content:center; flex-wrap:wrap;">
            <button type="button" id="btn-copy-join-link" class="outline secondary" style="padding:.32rem .75rem; font-size:.82rem; margin:0;">
              🔗 Beitritts-Link kopieren
            </button>
            ${!savedAuth?.team_token && s.status !== 'finished' ? `
              <button type="button" id="btn-join-this-group" style="padding:.32rem .85rem; font-size:.82rem; margin:0;">
                👥 Mit Team beitreten
              </button>
            ` : ''}
          </div>
          ${creatorToken && s.status === 'lobby' ? `
            <button type="button" id="btn-creator-start" style="width:100%; margin-top:.8rem;">
              ▶ Quest jetzt für alle Teams starten
            </button>
          ` : ''}
        </div>

        <div class="aq-card">
          <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:.75rem;">
            <h3 style="margin:0; font-size:1.15rem;">🏆 Live-Rangliste</h3>
            <span class="aq-pill aq-pill-gold">${teams.length} Teams</span>
          </div>
          ${teams.length === 0 ? '<p style="color:var(--aq-muted); margin:0;">Noch keine Teams beigetreten. Teilt einfach den Code oder QR-Code oben!</p>' : `
            <div style="display:grid; gap:.55rem;">
              ${teams.map((t, idx) => `
                <div style="padding:.65rem .8rem; border:1px solid var(--aq-border); border-radius:12px; background:#faf7f2;">
                  <div style="display:flex; justify-content:space-between; align-items:center; gap:.5rem;">
                    <div style="display:flex; align-items:center; gap:.45rem; min-width:0;">
                      <strong style="min-width:1.6rem;">${medals[idx] || `#${idx + 1}`}</strong>
                      <span class="aq-dot" style="background:${esc(t.avatar_color)}; border-color:#fff;"></span>
                      <strong style="overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">${esc(t.name)}</strong>
                      ${t.current_panel ? `<span class="aq-pill">Tafel ${t.current_panel}</span>` : ''}
                      ${t.finished ? '<span class="aq-pill aq-pill-green">Ziel ✓</span>' : ''}
                    </div>
                    <div style="white-space:nowrap; font-size:.9rem;">
                      <strong>${t.score} Pkt.</strong>
                      <span style="color:var(--aq-muted); font-size:.78rem;">(${t.completed_count}/${t.total_tasks})</span>
                    </div>
                  </div>
                  <div class="aq-progress-track" style="margin:.4rem 0 0;"><div class="aq-progress-fill" style="width:${t.progress_pct}%;"></div></div>
                </div>
              `).join('')}
            </div>
          `}
        </div>
      `;

      renderQrSvg(appEl.querySelector('#group-join-qr'), joinUrl, 3);

      appEl.querySelector('#btn-back-to-game')?.addEventListener('click', () => enterGame());
      appEl.querySelector('#btn-back-home')?.addEventListener('click', () => {
        if (window.location.search) history.replaceState({}, '', url(''));
        renderHome();
      });
      appEl.querySelector('#btn-join-this-group')?.addEventListener('click', () => {
        stopPolling();
        renderHome('', s.code);
      });
      appEl.querySelector('#btn-copy-join-link')?.addEventListener('click', async (e) => {
        const b = e.currentTarget;
        try {
          await navigator.clipboard.writeText(joinUrl);
          b.textContent = '✓ Link kopiert!';
        } catch {
          prompt('Link kopieren:', joinUrl);
        }
      });
      appEl.querySelector('#btn-creator-start')?.addEventListener('click', async () => {
        try {
          await apiFetch('api/session.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'self_start', code: s.code, creator_token: creatorToken }),
          });
          await renderLeaderboard();
        } catch (err) {
          alert(err.message);
        }
      });
    } catch (err) {
      stopPolling();
      renderHome(err.message);
    }
  };

  await renderLeaderboard();
  pollTimer = setInterval(renderLeaderboard, 2500);
}

boot();
