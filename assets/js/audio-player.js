/**
 * Custom Mobile-First Oral-History Audio Player with Transcript Toggle.
 */
export class QuestAudioPlayer {
  constructor(mountEl, { audioUrl, transcript = '' }) {
    this.mountEl = mountEl;
    this.audioUrl = audioUrl;
    this.transcript = transcript;
    this.audio = null;
    this.rate = 1.0;
  }

  init() {
    const hasAudio = Boolean(this.audioUrl);
    this.mountEl.innerHTML = `
      <div class="aq-audio-box">
        ${hasAudio ? `
          <div class="aq-audio-controls">
            <button type="button" class="aq-audio-play" id="aq-aud-toggle" aria-label="Abspielen oder Pausieren">▶</button>
            <div class="aq-audio-meta">
              <input type="range" id="aq-aud-seek" min="0" max="100" value="0" step="0.5" style="margin:0; width:100%;">
              <div class="aq-audio-times">
                <span id="aq-aud-cur">0:00</span>
                <span>
                  <button type="button" id="aq-aud-rate" class="outline" style="padding:.1rem .45rem; font-size:.72rem; margin:0; color:#fff; border-color:rgba(255,255,255,.35);">1.0×</button>
                </span>
                <span id="aq-aud-dur">--:--</span>
              </div>
            </div>
          </div>
        ` : '<p style="margin:0; color:#fde68a;">Kein Audioclip hinterlegt – nutze das Transkript unten.</p>'}
        ${this.transcript ? `
          <div style="margin-top:.65rem;">
            <button type="button" id="aq-aud-tx-btn" class="outline" style="padding:.3rem .65rem; font-size:.8rem; margin:0; color:#f8fafc; border-color:rgba(255,255,255,.3);">
              Transkript einblenden (barrierefrei)
            </button>
            <div id="aq-aud-tx" class="aq-transcript hidden"></div>
          </div>
        ` : ''}
      </div>
    `;

    const txBox = this.mountEl.querySelector('#aq-aud-tx');
    const txBtn = this.mountEl.querySelector('#aq-aud-tx-btn');
    if (txBox && txBtn) {
      txBox.textContent = this.transcript;
      txBtn.addEventListener('click', () => {
        const hidden = txBox.classList.toggle('hidden');
        txBtn.textContent = hidden ? 'Transkript einblenden (barrierefrei)' : 'Transkript ausblenden';
      });
    }

    if (!hasAudio) return;

    this.audio = new Audio(this.audioUrl);
    this.audio.preload = 'metadata';

    const toggleBtn = this.mountEl.querySelector('#aq-aud-toggle');
    const seek = this.mountEl.querySelector('#aq-aud-seek');
    const curEl = this.mountEl.querySelector('#aq-aud-cur');
    const durEl = this.mountEl.querySelector('#aq-aud-dur');
    const rateBtn = this.mountEl.querySelector('#aq-aud-rate');

    const fmt = (sec) => {
      if (!Number.isFinite(sec)) return '--:--';
      const m = Math.floor(sec / 60);
      const s = Math.floor(sec % 60);
      return `${m}:${String(s).padStart(2, '0')}`;
    };

    this.audio.addEventListener('loadedmetadata', () => {
      durEl.textContent = fmt(this.audio.duration);
    });

    this.audio.addEventListener('timeupdate', () => {
      curEl.textContent = fmt(this.audio.currentTime);
      if (this.audio.duration > 0) {
        seek.value = String((this.audio.currentTime / this.audio.duration) * 100);
      }
    });

    this.audio.addEventListener('ended', () => {
      toggleBtn.textContent = '▶';
    });

    toggleBtn.addEventListener('click', async () => {
      if (this.audio.paused) {
        try {
          await this.audio.play();
          toggleBtn.textContent = '❚❚';
        } catch {
          toggleBtn.textContent = '▶';
        }
      } else {
        this.audio.pause();
        toggleBtn.textContent = '▶';
      }
    });

    seek.addEventListener('input', () => {
      if (this.audio.duration > 0) {
        this.audio.currentTime = (Number(seek.value) / 100) * this.audio.duration;
      }
    });

    rateBtn.addEventListener('click', () => {
      this.rate = this.rate === 1.0 ? 1.25 : 1.0;
      this.audio.playbackRate = this.rate;
      rateBtn.textContent = `${this.rate.toFixed(2).replace(/\.00$/, '.0')}×`;
    });
  }

  destroy() {
    if (this.audio) {
      this.audio.pause();
      this.audio.src = '';
      this.audio = null;
    }
  }
}
