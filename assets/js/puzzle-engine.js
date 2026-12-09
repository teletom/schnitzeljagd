/**
 * Interactive Touch-Friendly Photo Puzzle Engine (3x3 / 4x4 tile swap on Canvas).
 */
export class QuestPuzzleEngine {
  constructor(mountEl, { imageUrl, gridSize = 3, onSolved }) {
    this.mountEl = mountEl;
    this.imageUrl = imageUrl;
    this.gridSize = Math.max(2, Math.min(4, Number(gridSize) || 3));
    this.onSolved = onSolved;
    this.tiles = [];
    this.selectedIdx = null;
    this.moves = 0;
    this.solved = false;
    this.img = null;
    this.previewVisible = false;
  }

  async init() {
    this.mountEl.innerHTML = '<p aria-busy="true">Foto-Puzzle wird vorbereitet…</p>';
    this.img = await this.#loadImage(this.imageUrl);

    const total = this.gridSize * this.gridSize;
    this.tiles = Array.from({ length: total }, (_, i) => i);
    this.#shuffle();
    this.moves = 0;
    this.selectedIdx = null;
    this.solved = false;

    this.#render();
  }

  #loadImage(src) {
    return new Promise((resolve, reject) => {
      const img = new Image();
      img.crossOrigin = 'anonymous';
      img.onload = () => resolve(img);
      img.onerror = () => reject(new Error('Exponat-Bild konnte für das Puzzle nicht geladen werden.'));
      img.src = src;
    });
  }

  #shuffle() {
    // Fisher-Yates shuffle ensuring puzzle isn't already solved
    for (let attempt = 0; attempt < 10; attempt++) {
      for (let i = this.tiles.length - 1; i > 0; i--) {
        const j = Math.floor(Math.random() * (i + 1));
        [this.tiles[i], this.tiles[j]] = [this.tiles[j], this.tiles[i]];
      }
      if (!this.#isSolved()) break;
    }
  }

  #isSolved() {
    return this.tiles.every((val, idx) => val === idx);
  }

  #render() {
    const n = this.gridSize;
    const correctCount = this.tiles.filter((v, i) => v === i).length;
    const total = n * n;

    this.mountEl.innerHTML = `
      <div style="display:flex; justify-content:space-between; align-items:center; gap:.5rem; flex-wrap:wrap; margin-bottom:.4rem;">
        <span class="aq-pill aq-pill-gold">Züge: <strong id="aq-puz-moves">${this.moves}</strong></span>
        <span class="aq-pill aq-pill-green">Richtig: <strong>${correctCount}/${total}</strong></span>
        <button type="button" class="outline secondary" id="aq-puz-preview-btn" style="padding:.25rem .65rem; font-size:.8rem; margin:0;">
          ${this.previewVisible ? 'Vorschau aus' : 'Original ansehen'}
        </button>
      </div>
      ${this.previewVisible ? `<img src="${this.imageUrl}" alt="Originalvorschau" class="aq-exhibit-img" style="max-height:170px; object-fit:contain;">` : ''}
      <div class="aq-puzzle-grid" style="grid-template-columns: repeat(${n}, 1fr);" id="aq-puz-board"></div>
      <p style="font-size:.82rem; color:var(--aq-muted); margin:.35rem 0 0;">
        Tippe zwei Kacheln nacheinander an, um sie zu tauschen.
      </p>
    `;

    this.mountEl.querySelector('#aq-puz-preview-btn')?.addEventListener('click', () => {
      this.previewVisible = !this.previewVisible;
      this.#render();
    });

    const board = this.mountEl.querySelector('#aq-puz-board');
    const srcW = this.img.naturalWidth || 800;
    const srcH = this.img.naturalHeight || 560;
    const tileSrcW = srcW / n;
    const tileSrcH = srcH / n;

    this.tiles.forEach((origIdx, currentPos) => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'aq-puzzle-tile';
      if (this.selectedIdx === currentPos) btn.classList.add('selected');
      if (origIdx === currentPos) btn.classList.add('correct-pos');
      btn.setAttribute('aria-label', `Kachel ${currentPos + 1}`);

      const canvas = document.createElement('canvas');
      canvas.width = 240;
      canvas.height = Math.round(240 * (tileSrcH / tileSrcW));
      const ctx = canvas.getContext('2d');
      const sx = (origIdx % n) * tileSrcW;
      const sy = Math.floor(origIdx / n) * tileSrcH;
      ctx.drawImage(this.img, sx, sy, tileSrcW, tileSrcH, 0, 0, canvas.width, canvas.height);

      btn.appendChild(canvas);
      btn.addEventListener('click', () => this.#handleTileTap(currentPos));
      board.appendChild(btn);
    });
  }

  #handleTileTap(pos) {
    if (this.solved) return;
    if (this.selectedIdx === null) {
      this.selectedIdx = pos;
      this.#render();
      return;
    }
    if (this.selectedIdx === pos) {
      this.selectedIdx = null;
      this.#render();
      return;
    }

    const a = this.selectedIdx;
    const b = pos;
    [this.tiles[a], this.tiles[b]] = [this.tiles[b], this.tiles[a]];
    this.selectedIdx = null;
    this.moves += 1;
    this.#render();

    if (this.#isSolved()) {
      this.solved = true;
      this.onSolved?.({ moves: this.moves });
    }
  }
}
