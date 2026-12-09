<?php
declare(strict_types=1);

/**
 * Generates realistic demo exhibits (20 panels x 2 images = 40 exhibits)
 * for „Zeitreise Arbeit“ (AK Kärnten), including local SVG preview images
 * and a playable demo WAV file so every task type works out-of-the-box.
 */
function seed_demo_exhibits(PDO $db, bool $overwrite = false): array
{
    ensure_runtime_dirs();

    $existing = (int) $db->query('SELECT COUNT(*) FROM exhibits')->fetchColumn();
    if ($existing > 0 && !$overwrite) {
        return ['created' => 0, 'skipped' => $existing, 'message' => 'Es sind bereits Exponate vorhanden.'];
    }

    if ($overwrite) {
        $db->exec('DELETE FROM exhibits');
    }

    // Generate playable WAV demo audio for audio exhibits
    $demoAudioRel = 'uploads/exhibits/demo-zeitzeuge.wav';
    $demoAudioFull = APP_ROOT . '/' . $demoAudioRel;
    if (!is_file($demoAudioFull)) {
        generate_demo_wav($demoAudioFull);
    }

    $panels = [
        [1, 'Bergbau in Bleiberg', '1895', 'Industrialisierung', 'quiz', 'detail',
            'Knappen vor dem Antonischacht', 'Was war 1895 die übliche Schichtdauer im Kärntner Blei- und Zinkbergbau?',
            ['10 bis 12 Stunden unter Tage', '6 Stunden mit Mittagspause', '8 Stunden gesetzlich garantiert', 'Nur 4 Stunden wegen Grubenluft'], 0,
            'Erst 1919 wurde der Achtstundentag für gewerbliche Betriebe in Österreich gesetzlich verankert.',
            'Grubenlampe und Werkzeuge im Stollen', 'Welches Sicherheitsmerkmal ist im Detail-Ausschnitt der Grubenlampe erkennbar?',
            ['Schutzgitter gegen Schlagwetter', 'Elektrischer Laserpointer', 'Solarkollektor am Deckel', 'Kunststoffgehäuse'], 0,
            'Die Davysche Sicherheitslampe verhinderte durch feines Drahtgewebe verheerende Grubengas-Explosionen.'],

        [2, 'Bäuerliche Ernte im Lavanttal', '1908', 'Agrargesellschaft', 'compare', 'puzzle',
            'Heuernte mit Sense und Rechen', 'Vergleiche Damals & Heute: Wie viele Arbeitskräfte brauchte man um 1908 für ein Hektar Getreideernte im Vergleich zu heute?',
            ['Rund 20-mal so viele Menschen', 'Ungefähr gleich viele', 'Weniger als heute', 'Gar keine Handarbeit mehr'], 0,
            'Mechanisierung und Mähdrescher reduzierten den Arbeitszeitbedarf pro Hektar von über 100 auf unter 2 Stunden.',
            'Dreschmaschine am Hof', 'Setze das historische Foto der ersten Dampf-Dreschmaschine im Lavanttal wieder zusammen!',
            [], 0,
            'Mobile Lohndreschmaschinen waren ab ca. 1900 ein gesellschaftliches Großereignis im Dorf.'],

        [3, 'Bau der Tauernbahn', '1906', 'Infrastruktur & Bahn', 'audio', 'selfie',
            'Mineure am Tauerntunnel-Portal', 'Höre den Zeitzeugen-Bericht zum Tunnelbau. Was war die größte Sorge der Arbeiter in Mallnitz?',
            ['Sicherheit bei Sprengungen und Wassereinbrüchen', 'Fehlendes WLAN im Lager', 'Zu kurze Arbeitswege', 'Überschuss an Wohnraum'], 0,
            'Tausende Arbeiter aus der gesamten Monarchie schufen unter schwersten Bedingungen die Nord-Süd-Verbindung durch die Alpen.',
            'Gleisbau-Kolonne beim Vermessen', 'Stellt die stolze Pose der Eisenbahnbauer-Gruppe nach und macht euer Team-Foto!',
            [], 0,
            'Die 1909 eröffnete Tauernbahn verband Kärnten direkt mit Salzburg und dem zentralen Bahnnetz.'],

        [4, 'Textil- und Kleidermacherinnen', '1912', 'Frauenarbeit', 'quiz', 'detail',
            'Nähstube in Klagenfurt', 'Wie hoch war der durchschnittliche Lohn einer Näherin um 1912 im Vergleich zu männlichen Facharbeitern?',
            ['Oft nur etwa die Hälfte', 'Exakt gleich hoch', 'Rund 20 % höher', 'Sie arbeiteten nur ehrenamtlich'], 0,
            'Gleicher Lohn für gleiche Arbeit blieb über Jahrzehnte eine zentrale Forderung der Arbeiterinnenbewegung.',
            'Tret-Nähmaschine im Detail', 'Wodurch wurde die gezeigte Nähmaschine in der Werkstatt angetrieben?',
            ['Mechanisches Fußpedal mit Riemen', 'Drehstrom-Servomotor', 'USB-C-Akku', 'Dampfturbine'], 0,
            'Fußbetriebene Gusseisen-Nähmaschinen verlangten stundenlange, rhythmische Körperarbeit.'],

        [5, 'Gründung der Arbeiterkammer', '1920', 'Sozialrechte', 'quiz', 'audio',
            'Erste Vollversammlung der AK Kärnten', 'In welchem Jahr wurde das Gesetz zur Errichtung der Arbeiterkammern in Österreich beschlossen?',
            ['1920', '1848', '1955', '1975'], 0,
            'Am 26. Februar 1920 beschloss die Konstituierende Nationalversammlung das Arbeiterkammergesetz als demokratische Interessenvertretung.',
            'Beratungsstelle für Arbeitsrecht', 'Höre den Audiobeitrag: Welche Hilfe suchten Arbeitnehmer:innen am häufigsten in den 1920er-Jahren?',
            ['Rechtsberatung zu Lohn, Kündigung und Unfallschutz', 'Aktienberatung', 'Reisebüro-Buchungen', 'Kfz-Zulassungen'], 0,
            'Kostenlose arbeits- und sozialrechtliche Beratung ist bis heute das Herzstück der AK-Leistungen.'],

        [6, 'Holzwirtschaft & Flößerei an der Drau', '1926', 'Forst & Handwerk', 'puzzle', 'selfie',
            'Holzknechte beim Holztransport', 'Puzzle-Aufgabe: Bringe das historische Bild der Kärntner Holzknechte in die richtige Reihenfolge!',
            [], 0,
            'Im Winter wurden Baumstämme auf vereisten Ziehwegen mit Hörnerschlitten ins Tal gebracht.',
            'Sägewerk an der Drau', 'Nachgestellt! Stellt zu zweit oder im Team die Arbeit an der großen Zugsäge nach!',
            [], 0,
            'Wasserkraftbetriebene Sägewerke prägten jahrhundertelang die Täler Kärntens.'],

        [7, 'Weltwirtschaftskrise & Arbeitslosigkeit', '1932', 'Zwischenkriegszeit', 'detail', 'quiz',
            'Warteschlange vor dem Arbeitsamt', 'Welches Dokument hält der Arbeitssuchende im Detail-Ausschnitt in der Hand?',
            ['Stempelkarte (Arbeitslosenausweis)', 'Einen Reisepass', 'Eine Theaterkarte', 'Ein Sparbuch'], 0,
            'In den 1930er-Jahren stieg die Arbeitslosigkeit in Österreich dramatisch an – „Ausgesteuerte“ verloren jeden Anspruch auf Unterstützung.',
            'Notstandsarbeiten im Straßenbau', 'Was bezeichnete man in der Zwischenkriegszeit als „Notstandsarbeiten“?',
            ['Staatliche Beschäftigungsprojekte für Arbeitslose', 'Überstunden in Banken', 'Freiwillige Feuerwehrübungen', 'Nachtschichten im Theater'], 0,
            'Großprojekte wie die Großglockner Hochalpenstraße wurden auch zur Bekämpfung der Massenarbeitslosigkeit gestartet.'],

        [8, 'Wiederaufbau nach 1945', '1947', 'Nachkriegszeit', 'compare', 'quiz',
            'Trümmerräumung am Bahnhof Villach', 'Vergleiche den Villacher Bahnhof 1947 und heute. Wer leistete einen enormen Anteil der ersten Aufräumarbeiten?',
            ['Vor allem Frauen und Jugendliche neben Rückkehrern', 'Ausschließlich Schwerindustrie-Roboter', 'Nur ausländische Baufirmen', 'Es gab keine Schäden'], 0,
            'Villach war als Eisenbahnknotenpunkt einer der am stärksten zerstörten Orte Österreichs.',
            'Rationierungskarten für Lebensmittel', 'Warum waren Lebensmittelmarken bis Anfang der 1950er-Jahre überlebenswichtig?',
            ['Sie sicherten eine Grundversorgung trotz Knappheit', 'Sie dienten als Sammelbilder', 'Man bezahlte damit Zugtickets', 'Sie ersetzten Schulzeugnisse'], 0,
            'Erst mit dem wirtschaftlichen Aufschwung ab 1950/53 wurden die letzten Rationierungen aufgehoben.'],

        [9, 'Kraftwerksbau in den Alpen', '1954', 'Energie & Aufbau', 'puzzle', 'detail',
            'Staumauer-Baustelle im Hochgebirge', 'Füge die 9 Kacheln des monumentalen Kraftwerksbaus in den Kärntner Bergen zusammen!',
            [], 0,
            'Hochgebirgskraftwerke wie Reißeck-Kreuzeck lieferten die elektrische Energie für Industrie und Haushalte.',
            'Schaltschrank & Turbinenhalle', 'Welche Messinstrumente sind im Detailbild der Schaltwarte von 1954 zu sehen?',
            ['Analoge Zeiger-Voltmeter und Drehschalter', 'Touchscreen-Tablets', 'Lochkartenleser', 'Mechanische Schreibmaschinen'], 0,
            'In den 1950er-Jahren überwachten Schichttechniker die Netzfrequenz rund um die Uhr an riesigen Schalttafeln.'],

        [10, 'Lehrlingsausbildung im Wandel', '1959', 'Bildung & Beruf', 'audio', 'selfie',
            'Lehrwerkstätte für Metalltechnik', 'Höre den Bericht eines ehemaligen Lehrlings aus 1959. Was änderte sich durch das Berufsausbildungsgesetz?',
            ['Klare Ausbildungspläne statt bloßer Hilfsarbeiten', 'Abschaffung der Berufsschule', 'Verkürzung auf 2 Monate', 'Verbot von Werkstätten'], 0,
            'Die duale Ausbildung (Betrieb + Berufsschule) entwickelte sich zu einem internationalen Erfolgsmodell.',
            'Gesellenprüfung an der Werkbank', 'Nachgestellt! Zeigt im Selfie-Studio eure beste Handwerks- oder Erfinder-Pose!',
            [], 0,
            'Seit den 1960er-Jahren kämpften Jugendvertrauensräte erfolgreich für bessere Lehrlingsrechte und höhere Entschädigungen.'],

        [11, 'Wirtschaftswunder & Industrie', '1963', 'Wirtschaftswunder', 'quiz', 'compare',
            'Fließbandproduktion in der Fabrik', 'Welche Arbeitszeit-Reform wurde in Österreich ab 1959 schrittweise umgesetzt?',
            ['Die 45-Stunden-Woche (später 40 Stunden)', 'Die 60-Stunden-Woche', 'Die 20-Stunden-Woche', 'Die Abschaffung des Wochenendes'], 0,
            '1959 kam die 45-Stunden-Woche, 1975 schließlich die gesetzliche 40-Stunden-Woche.',
            'Leder- und Zellstoffindustrie einst & heute', 'Vergleiche den Arbeitsschutz im historischen Werk und in modernen Anlagen. Was fällt sofort auf?',
            ['Persönliche Schutzausrüstung, Absaugung und Ergonomie', 'Weniger Beleuchtung heute', 'Mehr offene Riemenantriebe heute', 'Kein Unterschied'], 0,
            'Arbeitnehmer:innenschutz und Arbeitsmedizin reduzierten schwere Arbeitsunfälle drastisch.'],

        [12, 'Tourismusboom an den Kärntner Seen', '1968', 'Tourismus & Gastro', 'detail', 'selfie',
            'Service-Personal am Wörthersee', 'Was trägt die Kellnerin im Detail-Ausschnitt auf ihrem Tablett?',
            ['Klassische Kaffeekannen und Porzellantassen', 'Ein mobiles Kassenterminal', 'Ein Funkgerät', 'Einen Laptop'], 0,
            'In den 1960er-Jahren entwickelte sich Kärnten zu einer der beliebtesten Sommerurlaubsregionen Europas.',
            'Strandbad-Bademeister und Gäste', 'Nachgestellt! Macht eine Urlaubs- vs. Arbeitsalltag-Pose wie am Wörthersee 1968!',
            [], 0,
            'Hinter der Urlaubsidylle standen oft lange Saison-Arbeitszeiten ohne freie Wochenenden.'],

        [13, 'Vom Schreibmaschinensaal zum Büro', '1973', 'Bürowelt', 'compare', 'puzzle',
            'Großraumbüro mit mechanischen Schreibmaschinen', 'Vergleiche den Schreibtisch 1973 und heute: Welches Gerät ersetzte Durchschlagpapier und Tipp-Ex?',
            ['Personal Computer und Textverarbeitung', 'Das Grammophon', 'Der Fernschreiber', 'Die Rechenschieber-Walze'], 0,
            'Schreibsäle waren laut und stark arbeitsteilig organisiert – meist arbeiteten dort fast ausschließlich Frauen.',
            'Telefonvermittlung mit Steckbrett', 'Setze das Puzzle der historischen Telefonvermittlung wieder zusammen!',
            [], 0,
            'Bis zur Vollautomatisierung verbanden „Fräulein vom Amt“ jedes Ferngespräch manuell per Kabelstecker.'],

        [14, 'Arbeitszeit & Freizeitkultur', '1975', 'Gesellschaft', 'quiz', 'audio',
            'Einführung der 40-Stunden-Woche', 'Ab welchem Jahr galt in Österreich flächendeckend die 40-Stunden-Normalarbeitszeit?',
            ['1975', '1945', '1995', '2008'], 0,
            'Zugleich wurde der gesetzliche Mindesturlaub schrittweise bis auf 5 Wochen (1986) ausgebaut.',
            'Betriebsausflug und Arbeiterurlaub', 'Höre den Audioclip: Welche Bedeutung hatte das AK-Urlaubs- und Kulturangebot für Familien?',
            ['Erstmals leistbarer Erholungsurlaub für Arbeiterfamilien', 'Nur für Firmenchefs zugänglich', 'Pflichtteilnahme am Sonntag', 'Ersatz für Lohnzahlungen'], 0,
            'Erholung, Weiterbildung und Kultur wurden als Grundpfeiler guter Arbeit anerkannt.'],

        [15, 'Gesundheit, Pflege & Spital', '1981', 'Care-Arbeit', 'detail', 'quiz',
            'Krankenpflegeschule Klagenfurt', 'Welches charakteristische Kleidungsstück aus den 1980er-Jahren ist im Detailbild noch sichtbar?',
            ['Die gestärkte Schwesternhaube', 'Ein Schutzvisier aus Acryl', 'Eine Warnweste', 'Ein Smart-Ring'], 0,
            'Die Pflege entwickelte sich von einem streng hierarchischen Hilfsberuf zu einer hochqualifizierten Gesundheitsprofession.',
            'Nachtdienst auf der Station', 'Was gilt als eine der größten Belastungen im Schicht- und Nachtdienst?',
            ['Störung des Biorhythmus und Vereinbarkeit mit Familie', 'Zu wenig Bewegung', 'Fehlender Patientenkontakt', 'Lange Mittagspausen'], 0,
            'Gute Dienstpläne, ausreichend Personal und Entlastungstage sind entscheidend für gesunde Pflegearbeit.'],

        [16, 'Einzug der ersten Computer', '1986', 'Computerisierung', 'puzzle', 'compare',
            'Rechenzentrum mit Großrechner und Magnetbändern', 'Puzzle: Rekonstruiere das Rechenzentrum aus den 1980er-Jahren!',
            [], 0,
            'Ein ganzer Raum voller Schränke hatte damals weniger Rechenleistung als heutige Smartphones.',
            'CAD-Arbeitsplatz vs. Zeichentisch', 'Was veränderte CAD-Software ab den späten 1980er-Jahren für technische Zeichner:innen?',
            ['Änderungen konnten digital statt per Rasierklinge am Transparentpapier erfolgen', 'Zeichnungen wurden nur noch gemalt', 'Baupläne wurden abgeschafft', 'Computer funktionierten ohne Strom'], 0,
            'Technologischer Wandel veränderte Berufsbilder rasant – lebenslanges Lernen wurde zur Schlüsselkompetenz.'],

        [17, 'EU-Beitritt & Grenzüberschreitung', '1995', 'Alpen-Adria', 'quiz', 'audio',
            'Grenzübergang Karawanken & Arnoldstein', 'Was bedeutete der EU-Beitritt 1995 für Pendler:innen und Betriebe im Alpen-Adria-Raum?',
            ['Freier Personen- und Warenverkehr sowie neue Kooperationen', 'Schließung aller Grenzübergänge', 'Ende des Tourismus', 'Rückkehr zu Zollschranken'], 0,
            'Kärnten rückte vom Rand wieder ins Zentrum des grenzüberschreitenden Wirtschaftsraums mit Slowenien und Italien.',
            'Lkw-Logistik und Fernverkehr', 'Höre das Interview eines Berufskraftfahrers: Welche Erfindung schützt heute vor Übermüdung am Steuer?',
            ['Digitaler Fahrtenschreiber und gesetzliche Ruhezeiten', 'Längere Autobahnen', 'Größere Rückspiegel', 'Koffein-Automaten'], 0,
            'Klare Lenk- und Ruhezeiten sowie faire Entlohnung sind essenziell gegen Lohndumping im Transportsektor.'],

        [18, 'Handel, Kassa & Dienstleistung', '2004', 'Dienstleistung', 'detail', 'selfie',
            'Vom Greißler zum Scanner-Supermarkt', 'Welches technische Detail beschleunigte ab den 1990ern/2000ern den Kassiervorgang massiv?',
            ['Laser-Barcodescanner', 'Abakus-Rechenbrett', 'Rohrpost-Kapsel', 'Preisschild-Stempel'], 0,
            'Gleichzeitig stiegen Taktung, Stress und Arbeitsdruck im Einzelhandel spürbar an.',
            'Teamgeist im Verkauf', 'Nachgestellt! Stellt eine typische Szene aus Handel oder Kundenservice nach!',
            [], 0,
            'Im Handel arbeiten überdurchschnittlich viele Frauen – oft in Teilzeit mit anspruchsvollen Öffnungszeiten.'],

        [19, 'Homeoffice & Digitale Arbeit', '2020', 'Digitalisierung', 'compare', 'quiz',
            'Küchentisch als Büro im Lockdown', 'Vergleiche Büro 1973 und Homeoffice 2020: Welche neue Herausforderung entstand durch ständige Erreichbarkeit?',
            ['Entgrenzung zwischen Arbeit und Freizeit', 'Mangel an Internetkabeln', 'Kein Bedarf mehr an Computern', 'Fehlende Stühle'], 0,
            'Das „Recht auf Nicht-Erreichbarkeit“ und klare Telearbeits-Regeln wurden zu zentralen arbeitsrechtlichen Themen.',
            'Plattformarbeit & Lieferdienste', 'Warum ist klare rechtliche Absicherung bei Plattform- und App-Arbeit so wichtig?',
            ['Für Sozialversicherung, Unfallschutz und faire Bezahlung', 'Damit Apps bunter werden', 'Um Fahrräder zu verbieten', 'Nur für Großkonzerne relevant'], 0,
            'Auch in neuen digitalen Geschäftsmodellen müssen soziale Standards und Mitbestimmung gelten.'],

        [20, 'Arbeit der Zukunft: KI & Klimawandel', '2026', 'Zukunft der Arbeit', 'quiz', 'selfie',
            'Photovoltaik-Technik & Robotik-Assistenz', 'Was bleibt auch in einer Arbeitswelt mit Künstlicher Intelligenz unverzichtbar?',
            ['Menschliche Verantwortung, Kreativität, Empathie und Mitbestimmung', 'Papier-Lochkarten', 'Abschaffung aller Ausbildungen', '24-Stunden-Arbeitstage'], 0,
            'Technik soll den Menschen entlasten – gute Arbeitsbedingungen entstehen durch aktive Gestaltung und Solidarität.',
            'Deine Arbeitswelt von morgen', 'Finale Foto-Challenge! Stellt gemeinsam dar, wie gute Arbeit der Zukunft für euch aussieht!',
            [], 0,
            'Danke für eure Teilnahme an der „Arbeitswelten-Quest“ – gestaltet die Zukunft der Arbeit aktiv mit!'],
    ];

    $insert = $db->prepare("
        INSERT INTO exhibits (
            panel_number, image_slot, code, title, year_label, era, description, historical_fact,
            task_type, task_prompt, task_config, points,
            image_path, detail_image_path, modern_image_path, audio_path, is_active, updated_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
    ");

    $created = 0;
    $now = gmdate('c');

    foreach ($panels as $p) {
        [
            $panelNum, $panelTopic, $year, $era, $type1, $type2,
            $t1Title, $t1Prompt, $t1Options, $t1Correct, $t1Fact,
            $t2Title, $t2Prompt, $t2Options, $t2Correct, $t2Fact
        ] = $p;

        $slots = [
            [1, $type1, $t1Title, $t1Prompt, $t1Options, $t1Correct, $t1Fact],
            [2, $type2, $t2Title, $t2Prompt, $t2Options, $t2Correct, $t2Fact],
        ];

        foreach ($slots as [$slot, $taskType, $title, $prompt, $options, $correctIdx, $fact]) {
            $code = unique_exhibit_code($db);
            $slug = sprintf('p%02d-s%d', $panelNum, $slot);

            $histRel = "uploads/exhibits/{$slug}-historic.svg";
            generate_exhibit_svg(APP_ROOT . '/' . $histRel, $panelNum, $slot, $title, $year, $era, 'historic');

            $detailRel = null;
            $modernRel = null;
            $audioRel = null;

            if ($taskType === 'detail') {
                $detailRel = "uploads/exhibits/{$slug}-detail.svg";
                generate_exhibit_svg(APP_ROOT . '/' . $detailRel, $panelNum, $slot, $title, $year, 'Detail-Ausschnitt', 'detail');
            }
            if ($taskType === 'compare') {
                $modernRel = "uploads/exhibits/{$slug}-modern.svg";
                generate_exhibit_svg(APP_ROOT . '/' . $modernRel, $panelNum, $slot, $title, 'Heute (2026)', 'Moderne Arbeitswelt', 'modern');
            }
            if ($taskType === 'audio') {
                $audioRel = $demoAudioRel;
            }

            $config = match ($taskType) {
                'quiz', 'detail', 'compare' => [
                    'options' => $options,
                    'correct_index' => $correctIdx,
                ],
                'audio' => [
                    'options' => $options,
                    'correct_index' => $correctIdx,
                    'transcript' => "Zeitzeugen-Auszug ({$year}, {$panelTopic}): „Wir spürten damals jeden Tag, wie sehr sich die Arbeitsbedingungen auf unsere Familien auswirkten. {$fact}“",
                ],
                'puzzle' => [
                    'grid_size' => 3,
                    'hint' => 'Tippe zwei benachbarte Kacheln neben dem freien Feld an (oder tausche zwei Kacheln im Tausch-Modus), um das historische Bild wiederherzustellen.',
                ],
                'selfie' => [
                    'instruction' => $prompt,
                    'overlay' => 'assets/overlays/quest-frame.png',
                ],
                default => [],
            };

            $points = match ($taskType) {
                'puzzle' => 140,
                'selfie' => 120,
                'audio' => 110,
                default => 100,
            };

            $description = "Schautafel {$panelNum} ({$panelTopic}) – Exponat " . ($slot === 1 ? 'A' : 'B') . " aus der Epoche „{$era}“ ({$year}).";

            $insert->execute([
                $panelNum,
                $slot,
                $code,
                $title,
                $year,
                $era,
                $description,
                $fact,
                $taskType,
                $prompt,
                json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $points,
                $histRel,
                $detailRel,
                $modernRel,
                $audioRel,
                $now,
            ]);
            $created++;
        }
    }

    return [
        'created' => $created,
        'skipped' => 0,
        'message' => "{$created} Demo-Exponate (20 Schautafeln × 2 Bilder) wurden erfolgreich erstellt.",
    ];
}

function generate_exhibit_svg(string $path, int $panel, int $slot, string $title, string $year, string $subtitle, string $variant): void
{
    $slotLetter = $slot === 1 ? 'A' : 'B';
    $safeTitle = htmlspecialchars($title, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $safeYear = htmlspecialchars($year, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $safeSub = htmlspecialchars($subtitle, ENT_XML1 | ENT_QUOTES, 'UTF-8');

    $palettes = [
        'historic' => ['#2b2118', '#5c4632', '#e8dcc8', '#c8102e', '#d99b26'],
        'detail'   => ['#1e293b', '#334155', '#f1f5f9', '#d99b26', '#f59e0b'],
        'modern'   => ['#0f172a', '#1d4ed8', '#eff6ff', '#0ea5e9', '#38bdf8'],
    ];
    [$bg1, $bg2, $ink, $accent, $accent2] = $palettes[$variant] ?? $palettes['historic'];

    // Deterministic geometric motif per panel/slot so every puzzle & exhibit looks distinct
    $seed = ($panel * 17 + $slot * 7);
    $cx1 = 160 + (($seed * 29) % 240);
    $cy1 = 140 + (($seed * 19) % 150);
    $cx2 = 420 + (($seed * 23) % 240);
    $cy2 = 170 + (($seed * 31) % 140);

    $badge = match ($variant) {
        'detail' => "DETAIL-AUSSCHNITT · TAFEL {$panel}{$slotLetter}",
        'modern' => "HEUTE · VERGLEICH · TAFEL {$panel}{$slotLetter}",
        default  => "ARCHIVFOTO · TAFEL {$panel}{$slotLetter} · {$safeYear}",
    };

    $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 560" width="800" height="560">
  <defs>
    <linearGradient id="bg" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0%" stop-color="{$bg1}"/>
      <stop offset="100%" stop-color="{$bg2}"/>
    </linearGradient>
    <pattern id="grid" width="40" height="40" patternUnits="userSpaceOnUse">
      <path d="M 40 0 L 0 0 0 40" fill="none" stroke="{$ink}" stroke-opacity="0.07" stroke-width="1"/>
    </pattern>
  </defs>
  <rect width="800" height="560" fill="url(#bg)"/>
  <rect width="800" height="560" fill="url(#grid)"/>
  <circle cx="{$cx1}" cy="{$cy1}" r="120" fill="{$accent}" fill-opacity="0.22"/>
  <circle cx="{$cx2}" cy="{$cy2}" r="92" fill="{$accent2}" fill-opacity="0.20"/>
  <rect x="28" y="28" width="744" height="504" rx="18" fill="none" stroke="{$ink}" stroke-opacity="0.35" stroke-width="2"/>
  <rect x="52" y="54" width="380" height="36" rx="18" fill="{$accent}" fill-opacity="0.9"/>
  <text x="72" y="78" fill="#ffffff" font-family="system-ui, -apple-system, sans-serif" font-size="16" font-weight="700" letter-spacing="1">{$badge}</text>
  <g transform="translate(56, 130)">
    <rect x="0" y="0" width="210" height="220" rx="14" fill="{$ink}" fill-opacity="0.12" stroke="{$ink}" stroke-opacity="0.3"/>
    <circle cx="105" cy="84" r="42" fill="{$accent2}" fill-opacity="0.65"/>
    <rect x="44" y="142" width="122" height="50" rx="25" fill="{$ink}" fill-opacity="0.55"/>
    <rect x="240" y="14" width="440" height="24" rx="6" fill="{$ink}" fill-opacity="0.18"/>
    <rect x="240" y="56" width="360" height="18" rx="6" fill="{$ink}" fill-opacity="0.12"/>
    <rect x="240" y="96" width="410" height="110" rx="12" fill="{$bg1}" fill-opacity="0.45" stroke="{$accent2}" stroke-opacity="0.45"/>
    <text x="262" y="145" fill="{$accent2}" font-family="Georgia, serif" font-size="44" font-weight="700">{$safeYear}</text>
    <text x="262" y="182" fill="{$ink}" font-family="system-ui, sans-serif" font-size="20" opacity="0.88">{$safeSub}</text>
  </g>
  <rect x="52" y="388" width="696" height="116" rx="14" fill="#000000" fill-opacity="0.38"/>
  <text x="76" y="438" fill="#ffffff" font-family="system-ui, -apple-system, sans-serif" font-size="28" font-weight="700">{$safeTitle}</text>
  <text x="76" y="476" fill="{$ink}" font-family="system-ui, sans-serif" font-size="17" opacity="0.85">Zeitreise Arbeit · AK Kärnten · Platzhalter-Exponat (im Admin-Bereich durch Originalfoto ersetzbar)</text>
</svg>
SVG;

    @file_put_contents($path, $svg);
}

/**
 * Generates a short (~4.5s) pleasant synthetic WAV audio clip so audio stations
 * work immediately during testing before curators upload oral-history MP3s.
 */
function generate_demo_wav(string $path): void
{
    $sampleRate = 16000;
    $durationSec = 4.5;
    $numSamples = (int) ($sampleRate * $durationSec);
    $notes = [
        [0.0, 0.7, 329.63],  // E4
        [0.75, 1.45, 392.00], // G4
        [1.5, 2.3, 440.00],  // A4
        [2.4, 3.2, 523.25],  // C5
        [3.3, 4.3, 440.00],  // A4
    ];

    $pcm = '';
    for ($i = 0; $i < $numSamples; $i++) {
        $t = $i / $sampleRate;
        $val = 0.0;
        foreach ($notes as [$start, $end, $freq]) {
            if ($t >= $start && $t <= $end) {
                $local = $t - $start;
                $len = $end - $start;
                $env = min(1.0, $local / 0.04) * min(1.0, ($len - $local) / 0.12);
                $val += 0.35 * $env * (sin(2 * M_PI * $freq * $t) + 0.3 * sin(4 * M_PI * $freq * $t));
            }
        }
        $sample = max(-32767, min(32767, (int) round($val * 32767)));
        $pcm .= pack('v', $sample & 0xFFFF);
    }

    $dataSize = strlen($pcm);
    $header = 'RIFF'
        . pack('V', 36 + $dataSize)
        . 'WAVEfmt '
        . pack('V', 16)       // PCM chunk size
        . pack('v', 1)        // PCM format
        . pack('v', 1)        // mono
        . pack('V', $sampleRate)
        . pack('V', $sampleRate * 2)
        . pack('v', 2)
        . pack('v', 16)
        . 'data'
        . pack('V', $dataSize);

    @file_put_contents($path, $header . $pcm);
}
