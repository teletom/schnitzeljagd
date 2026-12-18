# Arbeitswelten-Quest – Interaktive Ausstellungs-PWA („Zeitreise Arbeit“)

Schlanke, mobile-first Progressive Web App (PWA) für die historische Fotoausstellung **„Zeitreise Arbeit“** der AK Kärnten. Besucher:innen und Schulklassen erkunden **20 Schautafeln mit je 2 Bildern (40 Exponate)** interaktiv mit ihrem Smartphone – ohne App-Store-Installation und ohne verpflichtende Anmeldung.

---

## Anleitungen

- **[Spielanleitung (für Besucher:innen & Schulklassen)](docs/SPIELANLEITUNG.md)**
- **[Admin-Anleitung (für Ausstellungsleitung & Lehrkräfte)](docs/ADMIN-ANLEITUNG.md)**

---

## Funktionsumfang

### 1. Barrierefreier „3-Sätze-und-los“-Einstieg (ohne Admin-Zwang)
- **Sofortiger Start:** Vorausgefüllter Zufalls-Teamname (`🎲 Würfeln`) oder eigener Name – kein Registrierungs- oder Login-Zwang.
- **Zwei flexible Wege zur Gruppenbildung:**
  - **Klassen-Kürzel & aktive Gruppen-Chips (Null-Setup):** Das erste Team tippt z. B. `4B` ein (Eingaben wie `4. b` oder `4b` werden automatisch auf `4B` normalisiert). Weitere Teams sehen die aktive Gruppe sofort als anklickbaren Chip (*„Gerade aktiv“*) und treten mit einem Tipp bei.
  - **Self-Service-Gruppe mit eigenem QR-Code:** Jede Person (z. B. Lehrkraft) kann ohne Admin-Login eine Gruppe samt 4-stelligem Code und QR-Code anlegen – wahlweise mit Sofortstart oder gemeinsamem Warteraum (`creator_token` im Browser).
- **Einzel-Tour:** Ohne Gruppeneingabe startet sofort eine persönliche Ausstellungs-Tour (Tour-Umfang 8, 10, 15 oder alle 40 Exponate).
- **Scan-to-Start direkt an der Schautafel:** Wird ein QR-Code einer Tafel (`?code=XXXX`) gescannt, erkennt die Startseite die Tafel vorab und öffnet nach dem Start unmittelbar diese Station.

### 2. Freie Stationswahl & Anti-Stau-Logik
- **Rotierte Vorschläge statt Zwangsroute:** Jedes Team erhält versetzt vorgeschlagene nächste Tafeln, damit sich Schulklassen gleichmäßig im Ausstellungsraum verteilen.
- **Kein „Falsche Tafel“-Frust:** Ist eine vorgeschlagene Tafel belegt, kann jedes Team einfach eine **beliebige freie aktive Schautafel** scannen und freischalten (solange keine kuratierte Admin-Vorauswahl `selected_exhibit_ids` aktiv ist).
- **Etappenziel & Bonus-Stationen:** Nach Erreichen der vereinbarten Stationszahl (`goal_tasks`) erscheint die Auswertung; auf Wunsch können weitere Tafeln als Bonus-Stationen entdeckt werden.
- **Öffentliche Live-Rangliste & QR-Sharing:** Über `?group=CODE` oder das Pokal-Symbol im Spiel-HUD ist die Live-Rangliste samt Beitritts-QR-Code für Nachzügler jederzeit auf Smartphones und Tablets abrufbar (ohne Admin-Rechte und ohne geleakte Team-Tokens).

### 3. Die 6 interaktiven Aufgabentypen
- **Quiz & Schätzfrage (`quiz`):** Multiple-Choice-Frage mit Erstversuchs- und Zeitbonus sowie historischem Fakt (*„Wusstest du schon?“*) nach der Lösung.
- **Detail-Sucher (`detail`):** Suchhinweis über einen Detail-Ausschnitt des Ausstellungsfotos.
- **Damals & Heute (`compare`):** Interaktiver Vorher/Nachher-Vergleichsslider zwischen historischem Foto und moderner Arbeitswelt.
- **Foto-Puzzle (`puzzle`):** Touch-optimiertes Canvas-Kachel-Puzzle (3×3 oder 4×4) mit Zugzähler und Originalvorschau.
- **Zeitzeug:innen-Audio (`audio`):** Eigener Audio-Player (Play/Pause, Seek, 1.0×/1.25×) mit einblendbarem barrierefreiem Transkript.
- **Nachgestellt! Selfie-Studio (`selfie`):** Canvas-Collage aus historischem Bild (links), Team-Selfie (rechts) und transparentem Branding-Overlay (`assets/overlays/quest-frame.png`).

### 4. Freiwillige Foto-Freigabe & Datenschutz
- **Kein Upload-Zwang & kein Punktabzug:** Teams können ihre Collage direkt aufs eigene Smartphone herunterladen (`⬇ Speichern`) und erhalten die volle Punktzahl auch ohne Server-Upload (`collage_created`).
- **Freiwillige Galerie-Freigabe:** Nur wenn das ausdrückliche Häkchen gesetzt wird und die Session dies erlaubt (`allow_selfie_optin`), speichert der Server das Bild in `uploads/selfies/` mit `opt_in_gallery = 1` und `moderation_status = 'approved'` – vorbereitet für das Beamer-Dashboard und eine spätere öffentliche Ausstellungs-Galerie.
- **Auto-Cleanup & Moderation:** Beamer-Galerie ermöglicht sofortiges Entfernen einzelner Fotos; nach Session-Ende räumt die automatische Bereinigung temporäre Selfies nach Ablauf der konfigurierten Frist auf.

### 5. Barrierefreiheit
- **Größere Schrift (`A+`) & hoher Kontrast (`◐`):** Direkt im Header umschaltbar und im Browser gespeichert.
- **Vorlese-Funktion (`🔊`):** Browser-Sprachausgabe (`speechSynthesis`, `de-AT`) für Aufgabenstellungen, Antwortoptionen, Transkripte und historische Auflösungen.
- **Alltagssprache & Alternativwege:** Klare Fokus-Ringe, große Touch-Flächen, 4-stellige Codes gleichwertig zum Kamera-QR-Scanner sowie Audio-Transkripte.

### 6. Multi-Admin-Bereich & Exponat-Verwaltung
- **Ersteinrichtung ohne hartcodiertes Passwort:** Bei leerer `admins`-Tabelle erscheint einmalig ein Setup-Formular zur Anlage des ersten Superadmin-Kontos.
- **Multi-Admin:** Verwaltung weiterer `moderator`- und `superadmin`-Konten sowie Passwortänderung unter `admin/index.php`.
- **Beamer-Dashboard (`admin/dashboard.php`):** Live-Ranking mit Fortschrittsbalken, großer Beitritts-QR-Code, umschaltbarer dunkler Beamer-Modus, Vollbild und Selfie-Galerie.
- **40 Exponate (`admin/exhibits.php`):** Vollständiges CRUD für alle 20 Tafeln × 2 Bilder inkl. Bild-/Audio-Uploads, 1-Klick-Demo-Generator (40 Beispiel-Exponate + SVG-Vorschauen + Demo-WAV) und druckfertigem QR-Code-Bogen.

---

## Tech-Stack & Architektur

- **Backend:** Reines **PHP 8.4** ohne Framework + **SQLite** (`pdo_sqlite`, `PRAGMA journal_mode=WAL;`, `PRAGMA foreign_keys=ON;`, `busy_timeout=5000`). Keine Node.js-Runtime am Produktivserver.
- **Schema-Kompatibilität:** Idempotente SQLite-Migration (`migrate_schema()` in `includes/db.php` mit `PRAGMA table_info` + `ALTER TABLE ... ADD COLUMN`), kompatibel ab SQLite 3.31.1.
- **Frontend:** Semantisches HTML5, **Pico CSS v2** (lokal unter `assets/css/pico.min.css`), **Vanilla JavaScript (ES6+ Module)** ohne Build-Step.
- **PWA & Bibliotheken:** `manifest.json`, Service Worker (`sw.js`) mit App-Shell-Caching, nativer `BarcodeDetector` mit lokal gebündeltem `html5-qrcode`-Fallback sowie `qrcode-generator` für QR-Erzeugung im Browser.
- **Echtzeit-Sync:** Klassisches HTTP-Polling (alle 2,5–3 Sekunden per `fetch` gegen JSON-Endpoints) für Warteraum, Spielstatus, Live-Rangliste und Beamer-Dashboard.

---

## Verzeichnisstruktur

```text
/
├── index.php                 # Einstieg & Spieler-PWA (Quick-Start, Warteraum, Spiel, Rangliste)
├── manifest.json             # PWA-Manifest
├── sw.js                     # Service Worker (App-Shell-Cache)
├── .htaccess                 # Schutz für data/, includes/, deploy/ & Uploads-Ausführungssperre
├── api/
│   ├── session.php           # quick_start, active_groups, create_self_group, self_start, leaderboard, join, status, dashboard
│   ├── game.php              # state, unlock (freie Stationswahl), submit, skip
│   ├── selfie.php            # Validierter Collage-Upload (JPEG/PNG/WebP via finfo) & Admin-Löschung
│   └── admin.php             # Erst-Setup, Multi-Admin-Auth, Exponate-CRUD, Testdaten-Seeder, Cleanup
├── admin/
│   ├── index.php             # Admin-Login, Session-Übersicht & Multi-Admin-Verwaltung
│   ├── dashboard.php         # Beamer-Live-Dashboard (Ranking, QR-Code, Opt-in-Galerie)
│   └── exhibits.php          # Verwaltung der 40 Exponate & druckbarer QR-Code-Bogen
├── includes/
│   ├── bootstrap.php         # Einstiegspunkt für DB-Init & opportunistisches Selfie-Cleanup
│   ├── db.php                # SQLite-Verbindung, Schema & idempotente Migration
│   ├── helpers.php           # Code-/Gruppen-Normalisierung, Anti-Stau-Order, Unlock- & Cleanup-Helper
│   ├── auth.php              # Admin-Session-Handling & CSRF-Schutz
│   └── seeder.php            # Generator für 40 Demo-Exponate inkl. SVG-Grafiken & Demo-WAV
├── assets/
│   ├── css/                  # pico.min.css & app.css (inkl. A+ & High-Contrast-Modi)
│   ├── js/                   # app.js, qr-scanner.js, puzzle-engine.js, audio-player.js, selfie-studio.js
│   ├── js/vendor/            # html5-qrcode.min.js & qrcode.min.js
│   ├── icons/                # SVG- & PNG-App-Icons (192×192, 512×512)
│   └── overlays/             # Transparentes PNG-Branding-Overlay (quest-frame.png)
├── deploy/
│   └── data.htaccess         # Schutzdatei für data/.htaccess beim Server-Deploy
├── docs/
│   ├── SPIELANLEITUNG.md     # Anleitung für Besucher:innen & Schulklassen
│   └── ADMIN-ANLEITUNG.md    # Anleitung für Ausstellungsleitung & Lehrkräfte
├── data/                     # Laufzeit-Datenbank quest.sqlite (nicht im Git)
└── uploads/                  # Exponat-Medien (exhibits/) & temporäre Selfies (selfies/, nicht im Git)
```

---

## API-Übersicht

| Endpoint | Wichtige Aktionen | Zweck |
|---|---|---|
| `api/session.php` | `active_groups`, `quick_start`, `create_self_group`, `self_start`, `leaderboard`, `join`, `start_free`, `status`, `rename_team`, `create`, `start`, `finish`, `dashboard` | Gruppenbildung (mit & ohne Admin), Warteraum-Polling, öffentliche Rangliste & Beamer-Daten |
| `api/game.php` | `state`, `unlock`, `submit`, `skip` | Aufgabenstatus laden, Station per QR/4-Zeichen-Code freischalten, Lösungen prüfen & Punkte buchen |
| `api/selfie.php` | `upload` (Default), `delete` | Validierter Upload freigegebener „Nachgestellt!“-Collagen & Moderations-Löschung |
| `api/admin.php` | `setup_initial_admin`, `login`, `logout`, `me`, `list_sessions`, `delete_session`, `cleanup_selfies`, `list_admins`, `create_admin`, `change_password`, `delete_admin`, `list_exhibits`, `save_exhibit`, `delete_exhibit`, `seed_demo` | Admin-Authentifizierung, Multi-Admin-Verwaltung, 40 Exponate & Demo-Generator |

---

## Sicherheit & Datenschutz

- **Dateischutz:** `.htaccess` blockiert direkten HTTP-Zugriff auf `data/`, `includes/`, `deploy/`, `.sqlite*`-Dateien sowie versteckte/lokale Konfigurationsdateien und verhindert PHP-Ausführung in `uploads/`.
- **CSRF & Passwörter:** Admin-Mutationen erfordern gültige Session-Cookies und ein `X-CSRF-Token`; Passwörter werden mit `password_hash()`/`password_verify()` gespeichert.
- **Upload-Prüfung:** Bild- und Audio-Uploads prüfen Dateigröße und echte MIME-Magic-Bytes mittels `finfo`.
- **Keine Secrets im Repository:** Sämtliche Zugangsdaten und lokale Entwicklungskonfigurationen bleiben außerhalb des Git-Repositories.

---

## Deployment (GitHub Actions → Hoststar SFTP)

Der Workflow `.github/workflows/deploy.yml` läuft bei jedem Push auf `main` sowie manuell (`workflow_dispatch`) mit `concurrency` (`cancel-in-progress: false`):
1. **`lint`-Job:** Prüft alle `*.php`-Dateien unter **PHP 8.4** per `php -l`.
2. **`deploy`-Job:** Validiert die 4 Pflicht-Secrets und spiegelt den Stand per `lftp mirror -R --delete` über **SFTP (Port 5544, `ssh-rsa`)** auf den Webserver.
   - Benötigte GitHub Repository Secrets: `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, `FTP_REMOTE_PATH`.
   - Laufzeitordner (`data/`, `uploads/`, `*.sqlite*`), Meta-/Doku-Dateien (`README.md`, `docs/`, `localdev.md`, `.git/`, `.github/`) und lokale Hilfsdateien bleiben beim Mirror geschützt und unberührt.
