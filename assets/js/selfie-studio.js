/**
 * Canvas Selfie Studio for „Nachgestellt!“ Photo Collages.
 * Combines the historical exhibit photo (left) + team selfie (right)
 * + transparent PNG branding overlay (assets/overlays/quest-frame.png).
 */
export class QuestSelfieStudio {
  constructor(mountEl, { historicUrl, overlayUrl, exhibitTitle, teamName, allowGalleryOptIn, onUploadReady }) {
    this.mountEl = mountEl;
    this.historicUrl = historicUrl;
    this.overlayUrl = overlayUrl;
    this.exhibitTitle = exhibitTitle;
    this.teamName = teamName;
    this.allowGalleryOptIn = allowGalleryOptIn;
    this.onUploadReady = onUploadReady;

    this.stream = null;
    this.facingMode = 'user';
    this.collageDataUrl = null;
  }

  init() {
    this.mountEl.innerHTML = `
      <div class="aq-selfie-stage" id="aq-sf-stage">
        <video id="aq-sf-video" playsinline muted class="hidden"></video>
        <canvas id="aq-sf-canvas" width="1200" height="800" class="hidden"></canvas>
        <div id="aq-sf-placeholder" style="padding:1.25rem; text-align:center; color:#e2e8f0;">
          <p style="margin-bottom:.65rem; color:#f8fafc;">Stellt das historische Foto nach – mit Live-Kamera oder Handykamera!</p>
          <div style="display:flex; gap:.5rem; justify-content:center; flex-wrap:wrap;">
            <button type="button" id="aq-sf-open-cam" style="margin:0;">📷 Live-Kamera starten</button>
            <label for="aq-sf-file" role="button" class="secondary" style="margin:0; cursor:pointer;">📁 Foto aufnehmen / wählen</label>
            <input type="file" id="aq-sf-file" accept="image/*" capture="user" class="hidden">
          </div>
        </div>
      </div>

      <div id="aq-sf-cam-controls" class="aq-selfie-actions hidden">
        <button type="button" id="aq-sf-shoot">📸 Collage aufnehmen</button>
        <button type="button" id="aq-sf-flip" class="secondary outline">🔄 Kamera wechseln</button>
      </div>

      <div id="aq-sf-result-controls" class="hidden">
        <div class="aq-selfie-actions">
          <button type="button" id="aq-sf-retake" class="secondary outline">↺ Neu aufnehmen</button>
          <a id="aq-sf-download" role="button" class="outline" download="arbeitswelten-collage.jpg" style="margin:0; flex:1 1 130px; text-align:center;">⬇ Speichern</a>
        </div>

        ${this.allowGalleryOptIn ? `
          <div class="aq-optin-box">
            <label>
              <input type="checkbox" id="aq-sf-optin" style="margin-top:.2rem;">
              <span>
                <strong>Foto für den Ausstellungs-Monitor freigeben (freiwillig):</strong> Unser „Nachgestellt!“-Foto darf in der Ausstellungs-Galerie gezeigt werden. Du kannst das Foto über „⬇ Speichern“ auch einfach nur auf dein eigenes Handy laden.
              </span>
            </label>
          </div>
        ` : `
          <p style="font-size:.82rem; color:var(--aq-muted); margin:.6rem 0;">
            Hinweis: Eure Collage bleibt privat auf eurem Handy – ihr könnt sie über „⬇ Speichern“ direkt herunterladen.
          </p>
        `}

        <button type="button" id="aq-sf-submit" style="width:100%; margin-top:.4rem;">
          ✅ Collage fertig &amp; Punkte sammeln
        </button>
      </div>

      <div id="aq-sf-msg"></div>
    `;

    this.mountEl.querySelector('#aq-sf-open-cam')?.addEventListener('click', () => this.#startCamera());
    this.mountEl.querySelector('#aq-sf-flip')?.addEventListener('click', async () => {
      this.facingMode = this.facingMode === 'user' ? 'environment' : 'user';
      await this.#startCamera();
    });
    this.mountEl.querySelector('#aq-sf-shoot')?.addEventListener('click', () => this.#captureFromVideo());
    this.mountEl.querySelector('#aq-sf-file')?.addEventListener('change', (e) => this.#captureFromFile(e));
    this.mountEl.querySelector('#aq-sf-retake')?.addEventListener('click', () => this.#reset());
    this.mountEl.querySelector('#aq-sf-submit')?.addEventListener('click', () => {
      const optIn = Boolean(this.mountEl.querySelector('#aq-sf-optin')?.checked);
      if (this.collageDataUrl) {
        this.onUploadReady?.({ imageData: this.collageDataUrl, optInGallery: optIn });
      }
    });
  }

  async #startCamera() {
    this.#setMessage('');
    this.stopCamera();
    if (!navigator.mediaDevices?.getUserMedia) {
      this.#setMessage('Live-Kamera nicht verfügbar – nutze einfach „Foto aufnehmen / wählen“.', true);
      return;
    }
    try {
      this.stream = await navigator.mediaDevices.getUserMedia({
        video: { facingMode: { ideal: this.facingMode }, width: { ideal: 1280 }, height: { ideal: 960 } },
        audio: false,
      });
      const video = this.mountEl.querySelector('#aq-sf-video');
      video.srcObject = this.stream;
      await video.play();
      video.classList.remove('hidden');
      this.mountEl.querySelector('#aq-sf-placeholder').classList.add('hidden');
      this.mountEl.querySelector('#aq-sf-canvas').classList.add('hidden');
      this.mountEl.querySelector('#aq-sf-cam-controls').classList.remove('hidden');
      this.mountEl.querySelector('#aq-sf-result-controls').classList.add('hidden');
    } catch {
      this.#setMessage('Kamerazugriff nicht möglich (z. B. fehlende Freigabe). Nutze „Foto aufnehmen / wählen“!', true);
    }
  }

  async #captureFromVideo() {
    const video = this.mountEl.querySelector('#aq-sf-video');
    if (!video || !video.videoWidth) return;
    await this.#composeCollage(video, video.videoWidth, video.videoHeight, this.facingMode === 'user');
    this.stopCamera();
  }

  async #captureFromFile(event) {
    const file = event.target.files?.[0];
    if (!file) return;
    const objUrl = URL.createObjectURL(file);
    try {
      const img = await this.#loadImage(objUrl);
      await this.#composeCollage(img, img.naturalWidth, img.naturalHeight, false);
    } catch {
      this.#setMessage('Foto konnte nicht verarbeitet werden.', true);
    } finally {
      URL.revokeObjectURL(objUrl);
    }
  }

  async #composeCollage(selfieSource, srcW, srcH, mirrorX) {
    const canvas = this.mountEl.querySelector('#aq-sf-canvas');
    const ctx = canvas.getContext('2d');
    const W = 1200;
    const H = 800;
    const contentH = H - 92;
    const halfW = W / 2;

    ctx.fillStyle = '#161b24';
    ctx.fillRect(0, 0, W, H);

    // 1. Left half: historic exhibit photo
    try {
      const histImg = await this.#loadImage(this.historicUrl);
      this.#drawCover(ctx, histImg, histImg.naturalWidth || 800, histImg.naturalHeight || 560, 0, 0, halfW, contentH, false);
    } catch {
      ctx.fillStyle = '#2d241b';
      ctx.fillRect(0, 0, halfW, contentH);
    }

    // 2. Right half: team selfie
    this.#drawCover(ctx, selfieSource, srcW, srcH, halfW, 0, halfW, contentH, mirrorX);

    // 3. Transparent PNG branding overlay
    try {
      const overlay = await this.#loadImage(this.overlayUrl);
      ctx.drawImage(overlay, 0, 0, W, H);
    } catch {
      // Fallback footer bar if overlay fails
      ctx.fillStyle = 'rgba(22, 27, 36, 0.92)';
      ctx.fillRect(0, H - 88, W, 88);
    }

    // 4. Crisp canvas labels
    ctx.textAlign = 'center';
    ctx.fillStyle = '#ffffff';
    ctx.font = 'bold 20px system-ui, -apple-system, sans-serif';
    ctx.fillText('DAMALS   |   HEUTE', W / 2, 44);

    ctx.textAlign = 'left';
    ctx.fillStyle = '#fde68a';
    ctx.font = 'bold 17px system-ui, -apple-system, sans-serif';
    ctx.fillText('ZEITREISE ARBEIT · AK KÄRNTEN · NACHGESTELLT!', 34, H - 52);

    ctx.fillStyle = '#ffffff';
    ctx.font = 'bold 26px system-ui, -apple-system, sans-serif';
    const captionText = `${this.exhibitTitle}`.slice(0, 48);
    ctx.fillText(captionText, 34, H - 18);

    ctx.textAlign = 'right';
    ctx.fillStyle = '#e2e8f0';
    ctx.font = '600 20px system-ui, -apple-system, sans-serif';
    ctx.fillText(`Team: ${this.teamName}`.slice(0, 32), W - 28, H - 22);

    this.collageDataUrl = canvas.toDataURL('image/jpeg', 0.86);

    canvas.classList.remove('hidden');
    this.mountEl.querySelector('#aq-sf-video').classList.add('hidden');
    this.mountEl.querySelector('#aq-sf-placeholder').classList.add('hidden');
    this.mountEl.querySelector('#aq-sf-cam-controls').classList.add('hidden');
    this.mountEl.querySelector('#aq-sf-result-controls').classList.remove('hidden');
    const dl = this.mountEl.querySelector('#aq-sf-download');
    if (dl) dl.href = this.collageDataUrl;
  }

  #drawCover(ctx, source, sw, sh, dx, dy, dw, dh, mirrorX) {
    const srcRatio = sw / sh;
    const dstRatio = dw / dh;
    let sx = 0, sy = 0, cw = sw, ch = sh;
    if (srcRatio > dstRatio) {
      cw = sh * dstRatio;
      sx = (sw - cw) / 2;
    } else {
      ch = sw / dstRatio;
      sy = (sh - ch) / 2;
    }
    ctx.save();
    ctx.beginPath();
    ctx.rect(dx, dy, dw, dh);
    ctx.clip();
    if (mirrorX) {
      ctx.translate(dx + dw, dy);
      ctx.scale(-1, 1);
      ctx.drawImage(source, sx, sy, cw, ch, 0, 0, dw, dh);
    } else {
      ctx.drawImage(source, sx, sy, cw, ch, dx, dy, dw, dh);
    }
    ctx.restore();
  }

  #loadImage(src) {
    return new Promise((resolve, reject) => {
      const img = new Image();
      img.crossOrigin = 'anonymous';
      img.onload = () => resolve(img);
      img.onerror = reject;
      img.src = src;
    });
  }

  #reset() {
    this.collageDataUrl = null;
    this.mountEl.querySelector('#aq-sf-canvas').classList.add('hidden');
    this.mountEl.querySelector('#aq-sf-result-controls').classList.add('hidden');
    this.mountEl.querySelector('#aq-sf-placeholder').classList.remove('hidden');
  }

  #setMessage(text, isError = false) {
    const el = this.mountEl.querySelector('#aq-sf-msg');
    if (!el) return;
    el.innerHTML = text ? `<div class="aq-alert ${isError ? 'aq-alert-error' : 'aq-alert-info'}">${text}</div>` : '';
  }

  stopCamera() {
    if (this.stream) {
      this.stream.getTracks().forEach((t) => t.stop());
      this.stream = null;
    }
  }

  destroy() {
    this.stopCamera();
  }
}
