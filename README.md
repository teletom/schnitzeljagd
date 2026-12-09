# Arbeitswelten-Quest – Interaktive Ausstellungs-PWA („Zeitreise Arbeit“)

Mobile-first Progressive Web App (PWA) für die historische Fotoausstellung **„Zeitreise Arbeit“** der AK Kärnten. Besucher:innen und Schulklassen erkunden 20 Schautafeln mit je 2 Bildern (40 Exponate) interaktiv über ihr Smartphone.

## Anleitungen
- **[Spielanleitung (für Besucher:innen & Schulklassen)](docs/SPIELANLEITUNG.md)**
- **[Admin-Anleitung (für Ausstellungsleitung & Lehrkräfte)](docs/ADMIN-ANLEITUNG.md)**

## Tech-Stack
- **Backend:** Reines PHP 8.4 + SQLite (`pdo_sqlite`, `WAL`, `foreign_keys=ON`) – kein Framework, kein Node.js am Server
- **Frontend:** Semantisches HTML5, Pico CSS v2 (lokal gebündelt), Vanilla JS (ES6+) ohne Build-Step
- **PWA & Sensoren:** `manifest.json`, Service Worker (`sw.js`), QR-Scanner (`BarcodeDetector` + `html5-qrcode`-Fallback), Canvas-Puzzle-Engine, Audio-Player mit Transkript, Canvas-Selfie-Studio mit Branding-Overlay
- **Echtzeit-Sync:** HTTP-Polling (2–3 s) für Lobby, Spielstatus und Beamer-Dashboard

## Lokale Entwicklungsumgebung
```bash
php -S 127.0.0.1:8080 router.php
```
Danach erreichbar unter `http://127.0.0.1:8080` (Admin: `http://127.0.0.1:8080/admin/index.php`).

## Deployment
Erfolgt automatisch bei Push auf `main` über `.github/workflows/deploy.yml` (PHP-8.4-Syntax-Check + SFTP-Deploy via `lftp` auf Port 5544). Laufzeitdaten (`data/`, `uploads/`) sowie Repository-Dokumentation sind vom Mirror ausgeschlossen.
