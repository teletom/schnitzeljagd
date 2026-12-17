# Admin-Anleitung – Arbeitswelten-Quest

Kurzanleitung für Ausstellungsleitung, Kulturvermittlung und Lehrkräfte zur Verwaltung der **Arbeitswelten-Quest** (*„Zeitreise Arbeit“*, AK Kärnten).

> **Hinweis zum Ausstellungsbetrieb:** Schulklassen und Besucher:innen können Gruppen auch völlig selbstständig ohne Admin-Login starten (per Klassen-Kürzel oder über „Neue Gruppe mit eigenem QR-Code erstellen“ direkt in der App). Der Admin-Bereich bleibt zusätzlich für kuratierte Führungen, das Beamer-Dashboard und die Verwaltung der 40 Exponate verfügbar.

---

## 1. Anmeldung & Multi-Admin-Verwaltung
1. Öffne den Admin-Bereich unter `/admin/index.php` (Link **„Admin-Bereich“** unten auf der Startseite der App).
   - Bei einer komplett frischen Datenbank ohne Admin-Konto erscheint einmalig die Ersteinrichtung zur Anlage des ersten Superadmin-Zugangs.
2. **Passwort ändern & weitere Konten anlegen:** Öffne unten auf der Admin-Startseite den Bereich **„🔐 Multi-Admin-Verwaltung & Passwort ändern“**.
   - Lege für Lehrkräfte oder Vermittler:innen eigene Konten mit Rolle `moderator` (Sessions & Exponate verwalten) oder `superadmin` an.

---

## 2. Exponate verwalten (20 Schautafeln × 2 Bilder = 40 Exponate)
Klicke oben auf **„40 Exponate“** (`/admin/exhibits.php`):
- **Testdaten-Generator:** Mit **„⚡ 40 Demo-Exponate“** lassen sich auf Knopfdruck 40 vollständige Beispiel-Exponate inkl. Vorschaubildern und Demo-Audio für Tests oder Vorführungen anlegen.
- **Exponat bearbeiten / anlegen:** Klicke auf **„✏ Bearbeiten“** bzw. **„➕ Neues Exponat“**:
  - **Zuordnung:** Schautafel (`1–20`), Bild-Slot (`A` oder `B`), 4-stelliger Code (wird bei leerem Feld automatisch eindeutig erzeugt), Punkte.
  - **Inhalte:** Titel, Jahr, Epoche, Kurzbeschreibung und der historische Fakt (*„Wusstest du schon?“* nach dem Lösen).
  - **Aufgabentyp:** `quiz`, `detail`, `compare`, `puzzle`, `audio` oder `selfie` – die passenden Felder (Antwortoptionen, richtige Antwort, Transkript, Puzzle-Raster) blenden sich automatisch ein.
  - **Medien-Uploads:** Historisches Foto, Detail-Ausschnitt, modernes Vergleichsbild (JPG/PNG/WebP/SVG) sowie Audio-Datei (MP3/WAV/OGG/M4A).
- **QR-Codes drucken:** Klicke auf **„🖨 QR-Codes drucken“**, um einen druckfertigen Bogen mit QR-Code und großem 4-stelligem Code für alle Exponate zu erzeugen.

---

## 3. Sessions & Gruppen im Überblick
Auf `/admin/index.php` erscheinen sowohl **admin-geführte Sessions (`Gruppe (Admin)`)** als auch **selbst erstellte Gruppen (`Gruppe (selbst)`)** und **Einzel-Touren (`Frei`)**.

### Moderierte Gruppen-Session anlegen
1. Bezeichnung eingeben (z. B. *„4B HAK Klagenfurt“*).
2. **Stationen pro Team** festlegen (z. B. `8–12` für 35–45 Minuten, bis `40` für Komplett-Tour).
3. **Selfie-Freigabe** aktivieren oder für strenge Datenschutz-Gruppen deaktivieren.
4. **Selfie-Auto-Löschung (Min.)** einstellen (Standard: `30` Minuten nach Session-Ende; `0` = sofortige Löschung bei Session-Ende).
5. **Beamer-Dashboard öffnen:** In der Session-Tabelle auf **„📺 Dashboard“** klicken.
   - Über **„🌙 Beamer-Modus“** (kontrastreiches Dunkel-Design) und **„⛶ Vollbild“** optimal für Projektoren darstellen.
   - Teams scannen den großen **Beitritts-QR-Code** am Beamer oder tippen den **4-stelligen Session-Code** ein.
6. **Quest starten:** Auf **„▶ Quest für alle starten“** klicken. Teams erhalten versetzte Startvorschläge, können bei Bedarf aber jederzeit auf eine andere freie Schautafel ausweichen.

---

## 4. Live-Moderation & Datenschutz (Selfie-Cleanup)
- **Live-Ansicht:** Ranking, Fortschrittsbalken, aktuelle Schautafel und freiwillig freigegebene Fotos (`moderation_status = approved`) aktualisieren sich automatisch alle 2,5 Sekunden.
- **Selfie-Moderation:** Jedes Foto in der Live-Galerie hat ein **„✖“**-Symbol, mit dem es bei Bedarf sofort aus der Galerie und vom Server gelöscht wird.
- **Session beenden:** Klicke auf **„⏹ Session beenden“**. Du wirst gefragt, ob alle temporären Team-Selfies dieser Session **sofort** gelöscht werden sollen oder erst nach der eingestellten Ablaufzeit (Auto-Cleanup).
- **Manuelle Bereinigung:** Mit **„🧹 Selfies löschen“** (im Dashboard) bzw. **„🧹 Abgelaufene Selfies bereinigen“** (in der Übersicht) lassen sich temporäre Selfies jederzeit sofort entfernen.

---

## 5. Technischer Hinweis (Betrieb & Datensicherung)
- Die Datenbank liegt in `data/quest.sqlite` (per `.htaccess` vor Webzugriff geschützt) und wird bei Deployments über GitHub Actions nicht überschrieben.
- Uploads liegen in `uploads/exhibits/` (dauerhafte Exponat-Medien) und `uploads/selfies/` (temporär, mit Auto-Cleanup).
- Keine Zugangsdaten oder Secrets im Git-Repository ablegen – Deployment-Zugangsdaten gehören ausschließlich in die GitHub Repository Secrets.
