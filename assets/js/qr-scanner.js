/**
 * Client-side QR Scanner using native BarcodeDetector API with Html5Qrcode fallback.
 */
export class QuestQrScanner {
  constructor(containerEl, onCodeDetected, onError) {
    this.containerEl = containerEl;
    this.onCodeDetected = onCodeDetected;
    this.onError = onError;
    this.active = false;
    this.stream = null;
    this.rafId = null;
    this.html5Scanner = null;
  }

  async start() {
    if (this.active) return;
    this.active = true;
    this.containerEl.innerHTML = '';

    // 1. Try native BarcodeDetector first (fast, lightweight)
    if ('BarcodeDetector' in window && navigator.mediaDevices?.getUserMedia) {
      try {
        const formats = await window.BarcodeDetector.getSupportedFormats();
        if (formats.includes('qr_code')) {
          await this.#startNative();
          return;
        }
      } catch {
        // Fall through to html5-qrcode
      }
    }

    // 2. Fallback to bundled html5-qrcode library
    if (typeof window.Html5Qrcode !== 'undefined') {
      try {
        await this.#startHtml5Qrcode();
        return;
      } catch (err) {
        this.active = false;
        this.onError?.(this.#formatError(err));
        return;
      }
    }

    this.active = false;
    this.onError?.('Kamera-Scanner auf diesem Gerät nicht verfügbar. Bitte den 4-stelligen Code direkt eingeben.');
  }

  async #startNative() {
    const detector = new window.BarcodeDetector({ formats: ['qr_code'] });
    this.stream = await navigator.mediaDevices.getUserMedia({
      video: { facingMode: { ideal: 'environment' } },
      audio: false,
    });

    const video = document.createElement('video');
    video.setAttribute('playsinline', '');
    video.muted = true;
    video.srcObject = this.stream;
    this.containerEl.appendChild(video);
    await video.play();

    const scanLoop = async () => {
      if (!this.active) return;
      try {
        const codes = await detector.detect(video);
        if (codes.length > 0 && codes[0].rawValue) {
          const val = codes[0].rawValue;
          await this.stop();
          this.onCodeDetected?.(val);
          return;
        }
      } catch {
        // Ignore single frame detection glitches
      }
      this.rafId = requestAnimationFrame(scanLoop);
    };
    this.rafId = requestAnimationFrame(scanLoop);
  }

  async #startHtml5Qrcode() {
    const regionId = 'aq-html5-qr-' + Math.random().toString(36).slice(2, 8);
    const div = document.createElement('div');
    div.id = regionId;
    this.containerEl.appendChild(div);

    this.html5Scanner = new window.Html5Qrcode(regionId);
    await this.html5Scanner.start(
      { facingMode: 'environment' },
      { fps: 10, qrbox: { width: 220, height: 220 } },
      async (decodedText) => {
        if (!this.active) return;
        await this.stop();
        this.onCodeDetected?.(decodedText);
      },
      () => {}
    );
  }

  async stop() {
    this.active = false;
    if (this.rafId) {
      cancelAnimationFrame(this.rafId);
      this.rafId = null;
    }
    if (this.stream) {
      this.stream.getTracks().forEach((t) => t.stop());
      this.stream = null;
    }
    if (this.html5Scanner) {
      try {
        await this.html5Scanner.stop();
        await this.html5Scanner.clear();
      } catch {
        // Ignore stop errors if already stopped
      }
      this.html5Scanner = null;
    }
    this.containerEl.innerHTML = '';
  }

  #formatError(err) {
    const msg = String(err?.message || err || '');
    if (msg.includes('NotAllowedError') || msg.includes('Permission')) {
      return 'Kamerazugriff wurde verweigert. Nutze einfach das 4-stellige Code-Feld darunter.';
    }
    if (msg.includes('NotFoundError')) {
      return 'Keine Kamera gefunden. Bitte den 4-stelligen Code direkt eingeben.';
    }
    return 'Kamera konnte nicht gestartet werden (HTTPS erforderlich). Bitte 4-stelligen Code eingeben.';
  }
}
