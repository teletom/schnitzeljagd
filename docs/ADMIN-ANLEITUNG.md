# Admin-Anleitung – Arbeitswelten-Quest

Kurzanleitung für Ausstellungsleitung, Kulturvermittlung und Lehrkräfte zur Verwaltung der **Arbeitswelten-Quest** (*„Zeitreise Arbeit“*, AK Kärnten).

---

## 1. Anmeldung & Multi-Admin-Verwaltung
1. Öffne den Admin-Bereich unter `/admin/index.php` (Link **„Admin“** rechts oben in der App) und melde dich mit deinem persönlichen Zugang an.
2. **Passwort ändern & weitere Konten anlegen:** Öffne unten auf der Admin-Startseite den Bereich **„🔐 Multi-Admin-Verwaltung & Passwort ändern“**.
   - Ändere nach der Ersteinrichtung unbedingt das eigene Passwort.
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

## 3. Moderierte Gruppen-Session durchführen
1. **Session anlegen** (`/admin/index.php`):
   - Bezeichnung eingeben (z. B. *„4B HAK Klagenfurt“*).
   - **Stationen pro Team** festlegen (z. B. `8–12` für 45 Minuten, bis `40` für Komplett-Tour).
   - **Selfie-Opt-in** aktivieren oder für strenge Datenschutz-Gruppen deaktivieren.
   - **Selfie-Auto-Löschung (Min.)** einstellen (Standard: `30` Minuten nach Session-Ende; `0` = sofortige Löschung bei Session-Ende).
2. **Beamer-Dashboard öffnen:** In der Session-Tabelle auf **„📺 Dashboard“** klicken.
   - Über **„🌙 Beamer-Modus“** (kontrastreiches Dunkel-Design) und **„⛶ Vollbild“** optimal für Projektoren darstellen.
   - Teams scannen den großen **Beitritts-QR-Code** am Beamer oder tippen den **4-stelligen Session-Code** ein.
3. **Quest starten:** Sobald alle Teams in der Lobby sichtbar sind, auf **„▶ Quest für alle starten“** klicken. Alle verbundenen Smartphones wechseln binnen 2–3 Sekunden automatisch ins Spiel.
   - Teams erhalten automatisch gegeneinander versetzte Routen, um Staus vor einzelnen Tafeln zu vermeiden.

---

## 4. Live-Moderation, Beenden & Datenschutz (Selfie-Cleanup)
- **Live-Ansicht:** Ranking, Fortschrittsbalken, aktuelle Schautafel und freigegebene Opt-in-Selfies aktualisieren sich automatisch alle 2,5 Sekunden.
- **Selfie-Moderation:** Jedes Foto in der Live-Galerie hat ein **„✖“**-Symbol, mit dem es bei Bedarf sofort aus der Galerie und vom Server gelöscht wird.
- **Session beenden:** Klicke auf **„⏹ Session beenden“**. Du wirst gefragt, ob alle temporären Team-Selfies dieser Session **sofort** gelöscht werden sollen oder erst nach der eingestellten Ablaufzeit (Auto-Cleanup).
- **Manuelle Bereinigung:** Mit **„🧹 Selfies löschen“** (im Dashboard) bzw. **„🧹 Abgelaufene Selfies bereinigen“** (in der Übersicht) lassen sich temporäre Selfies jederzeit sofort entfernen.

---

## 5. Technischer Hinweis (Betrieb & Datensicherung)
- Die Datenbank liegt in `data/quest.sqlite` (per `.htaccess` vor Webzugriff geschützt) und wird bei Deployments über GitHub Actions nicht überschrieben.
- Uploads liegen in `uploads/exhibits/` (dauerhafte Exponat-Medien) und `uploads/selfies/` (temporär, mit Auto-Cleanup).
- Keine Zugangsdaten oder Secrets im Git-Repository ablegen – Deployment-Zugangsdaten gehören ausschließlich in die GitHub Repository Secrets.
