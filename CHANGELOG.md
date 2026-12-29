# Changelog

## 0.40.0 (Build 68) — 29.12.2026

- **Einrichtungsassistent im Konfigurator (ab Symcon 9.1, Mindestversion bleibt 9.0):** vier Seiten MQTT → Frigate-Adresse → Anmeldung → Ergebnis. Öffnet sich von selbst, solange keine Adresse gespeichert ist, später über „🧙 Einrichtungsassistent“. Eine Adresse ohne Port wird auf 5000 und dann 8971 versucht, http/https wählt der Assistent selbst, fremde Dienste auf dem Port werden erkannt (`/api/version`). Das Ergebnis zeigt die Kameras und aus `/api/config`, ob MQTT eingeschaltet ist und wohin Frigate sendet.
- Der Assistent füllt nur `ApiUrl` und `ApiBenutzer` im offenen Formular, gespeichert wird mit „Änderungen übernehmen“. Das Passwort wird nie gespeichert; Frigates Zugangsschlüssel liegt bis zum Abschluss im Attribut `AssistentEntwurf`, danach in `ApiZugang`.
- `FrigateHubApi`: Anmeldeversuch von `Anmelden()` getrennt (`anmeldeversuch()`), Verhalten unverändert.
- Prüfstand: neu `.tools/test-assistent.php` (82). Am Gerät noch nicht geprüft.

## 0.39.1 (Build 67) — 29.12.2026

- **Fix (Forum, chbe0602):** „Adresse für IPSView anzeigen“ tat in Kamera- und Server-Instanz nichts. Beginnt die Ausgabe eines Knopfs mit `http://`, öffnet die Konsole sie als Link statt sie anzuzeigen; mit dem Platzhalter `<Symcon-IP>` ist das kein gültiger Link. Beide Knöpfe haben jetzt `'link' => false`. Prüfstand prüft das in beiden Formularen.

## 0.39.0 (Build 66) — 23.12.2026

- **Aufnahme-Wächter erkennt ein hängendes Frigate (Ausfall 14.–23.12.2026 bei Dietmar):** `ws.send()` warf „Bad file descriptor“, Frigates Verteiler-Thread starb, danach neun Tage keine Erkennung und keine Ereignisse. Container und API antworteten weiter, `/api/stats` lieferte eingefrorene, gesund aussehende Werte. Neu: Ändert sich `service.last_updated` 5 Minuten nicht (normal alle ~15 s), gilt Frigate als hängend („⛔ Frigate hängt“). Verglichen wird der Zeitstempel mit sich selbst, nicht mit der Uhr (Symcon und Frigate auf verschiedenen Rechnern). Frigate ohne `last_updated`: keine Prüfung. In 0.18.4 steht der auslösende Code unverändert.
- **Automatischer Neustart, ab Werk aus:** Eigenschaft `HaengtNeustart`, `POST /api/restart` (nicht über MQTT, der Teil ist beim Hänger mit betroffen), höchstens einmal je Stunde. Ergebnis steht in der Meldung.
- **Abgelaufene Anmeldung ist nicht mehr „Frigate antwortet nicht“:** eigene Störung „FrigateHub ist seit … bei Frigate abgemeldet“ mit eigenem Titel „⚠️ Frigate: neu anmelden“.
- Prüfstand: `.tools/test-waechter.php` erweitert.

## 0.38.0 (Build 65) — 08.12.2026

- **Lizenzprüfung wie PV-Prognose/EMS (Entscheidung Dietmar 08.12.2026, über die EMS-Sitzung):** gewerblich bei mehr als 6 angelegten FrigateHub-Kamera-Instanzen (nicht Kameras in Frigate). Baustein `libs/NRGLicense.php` 1.4.0 unverändert aus NRG-Stack-Lizenz, Aufruf `NRGLicense::evaluateCount(…, 'cameras', …)` nur hinter `method_exists` (eine zuerst geladene ältere Kopie ohne evaluateCount gilt zugunsten des Nutzers als frei). Eigener Trait `libs/FrigateHubLizenz.php` in Kamera, Server und Konfigurator.
- Ablauf: Hinweis sofort (oben im Formular, Statuszeile unter „Dokumentation & Hilfe“ mit Schlüsselfeld `LicenseKey`), 30 Tage Probezeit, danach pausieren Kamera und Server vollständig: Empfang gesperrt, alle Timer aus, Status 205, Hooks antworten 503 mit dem Hinweis, `RequestAction`, `FRIG_MeldungMitSchnappschuss`, `FRIGS_MeldungLetzteKamera`, Wächter und Abgleich melden nur den Hinweis, `FRIGS_GetObservations` ohne Beobachtung. Für Alarmketten: „Kamera online“ und „Aufnahme in Ordnung“ = false (Störungseingänge des Vertrags cameras 1.1). Der Konfigurator pausiert nie, Instanzen bleiben anlegbar, nichts wird gelöscht.
- Pause nie still: Push 7 Tage vor Ende der Probezeit und am Tag der Pause, je Probezeit einmal, von der ersten FrigateHub-Instanz mit Meldezielen (Server vor Kameras), dazu ein Eintrag im Meldungsprotokoll. Stündlicher Timer `Lizenz` (`FRIG_/FRIGS_LizenzPruefen`) erkennt Wechsel zwischen Pause und Betrieb; ein gültiger Schlüssel weckt pausierte Instanzen sofort.
- `FRIG_/FRIGS_/FRIGC_GetLicenseSince($id)`: Beginn der Überschreitung für `NRGLicense::trialStart()` der anderen Module (nie zurückgesetzt).
- Prüfstand: neu `.tools/test-lizenz.php` (51), Stub um `IPS_GetInstanceList`/`IPS_GetConfiguration` ergänzt.

## 0.37.0 (Build 64) — 08.12.2026

- **Schnee auf PV-Modulen (Wunsch der Prognose-Sitzung für einen Nutzer mit großer Anlage, Dietmar 08.12.2026):** kleinster Teil von Stufe 1 aus `FrigateHub-Umweltbeobachtung-Konzept.md`. Fläche = eine Frigate-Zone (neue Eigenschaft `PvZone`, Auswahl aus den bekannten Zonen, Koordinaten aus `/api/config`, Pixelangaben über `detect.width/height`). Prüfung alle 5 min am Livebild (`latest.jpg`, 720 px): Anteil heller, farbloser Pixel in der Zone (Helligkeit ≥ 150, Buntheit ≤ 40), ab 20 % teilweise, ab 60 % bedeckt, Wechsel erst nach zwei gleichen Prüfungen. Nur im Farbbild (Buntheit ≥ 6) und mit Mindesthelligkeit, sonst keine Beobachtung. Variable `SchneePV` (0 frei, 1 teilweise, 2 bedeckt). Logik rein in `libs/FrigateHubPvSchnee.php`, Trait `FrigateHubKameraPvSchnee`.
- **Neuer Vertrag `observation` 1.0:** `FRIGS_GetObservations($id)` (Server-Instanz, rein lesend, Array) mit `areas` (stabile `areaId`, `areaType` `pv_modules`) und `observations` (bisher nur `snow_pv`: value 0/1/2, confidence, since, checkedAt, validUntil = Prüfung + 15 min, source `bild`, calibrated false, clearedAt, perArea). Fehlende Beobachtung = unbekannt. Format wie von der PV-Prognose (Build 167) erwartet. Kamera-intern dafür `FRIG_PvBeobachtung($id)`.
- **Schwellen ungemessen:** keine Kamera mit Dachblick vorhanden, geprüft nur an künstlichen Bildern. `calibrated` bleibt false.
- **Typ-Spalte lesbar (Verbundregel 24.11.2026):** „FrigateHub Kamera“, „FrigateHub Server“, „FrigateHub Konfigurator“ über locale.json, `module.json` unverändert.
- Prüfstand: neu `.tools/test-pvschnee.php` (46), `.tools/test-kachel.php` angepasst (14 Fachpanels).

## 0.36.0 (Build 63) — 20.11.2026

- **Livevideo zunächst ohne Tonspur (Forum, 20.11.2026):** Auf Echo-Show-Geräten (Kachel-Visualisierung in der WebView) hielt jedes laufende Livevideo die gleichzeitig laufende Musik an, auch stumm, weil die Kachel immer eine Tonspur anforderte. Kamera-Kachel: WebRTC-Angebot nur mit Video (`mitTon`), der erste Tipp auf 🔇 gibt das Video im Tipp frei (Safari), baut die Verbindung mit Tonspur neu auf und schaltet den Ton nach `playing` ein (`tonWunsch`); Tonprüfungen (keine Spur, Stille) erst mit Ton. Übersichtskachel: Livevideo immer ohne Tonspur (sie hat keinen Ton-Knopf). Wirkung auf dem Echo Show ungetestet.
- Im Browser geprüft (SDP ohne/mit `m=audio`, Neuverbindung beim Tipp).

## 0.35.0 (Build 62) — 20.11.2026

- **Zeitleiste ausblendbar (Wunsch aus dem Forum, 20.11.2026):** Übersichtskachel, je Ansicht unter „⚙ Anordnen“ neu „Zeitleiste: aus“ (`zeitleiste: "aus"`, `FrigateHubServerWerte::layout()` nimmt es an). Ausgeblendet im Raster und in der Ereignisliste; in der Großansicht einer Kamera bleibt sie zum Spulen. Die Daten lädt die Kachel weiter (Ereignisliste, ◀ ▶). Nebenbei: `.zl[hidden]` blendet die Zeitleiste jetzt auch unten sicher aus (vorher überschrieb `display: flex` das `hidden`).
- **Konfigurator, Spalte „Analyse (detect)“ statt „Auflösung“ (Forum, 20.11.2026):** Die Spalte zeigt Frigates `detect`-Auflösung und -Bildrate (meist 5 fps). Als „Auflösung“ las sie sich wie die Bildrate des Livevideos.
- Prüfstand: `.tools/test-server.php` (+1).

## 0.34.0 (Build 61) — 20.11.2026

- **Ereignisliste aller Kameras (Wunsch aus dem Forum, 20.11.2026):** Übersichtskachel, Knopf „🗂 Ereignisse“ (neuer Modus `ereignisse`): alle Ereignisse der Kameras der aktuellen Ansicht im Fenster der Zeitleiste (Daten aus `zlDaten`, wächst mit dem Nachladen), neueste zuerst, Vorschau über den Kamera-Hook (`bild=review`), Filter alle/nur Alarme/noch nicht gesehen. Tipp spielt ab und meldet „gesehen“, „🗂 Zurück zu den Ereignissen“ kehrt zur Liste zurück.
- **◀ ▶ zum früheren/späteren Ereignis (Wunsch aus dem Forum):** Übersichtskachel während einer Ereigniswiedergabe (über alle Kameras der Ansicht, aus der Liste mit deren Filter); Kamera-Kachel in der Großansicht eines Ereignisses (Leiste bzw. gefiltertes Archiv, neue Funktion `archivListe()`), ein laufender Clip startet beim Nachbarn gleich mit.
- Prüfstand: 2 angepasste Prüfungen in `.tools/test-frigatehub.php`; im Browser mit Testdaten geprüft (Liste, Filter, Abspielen, ◀ ▶ über Kameras, Zurück; Kamera-Kachel ◀ ▶ mit Clip, Ränder).

## 0.33.0 (Build 60) — 19.11.2026

- **Kamera-Kachel, Livebild ohne Seitenstreifen (Rückmeldung Dietmar 19.11.2026):** In breiten Kacheln setzt `seitenAnpassen()` die Breite des Livebilds aus dem Seitenverhältnis des Streams (Video `videoWidth/Height`, sonst Standbild `naturalWidth/Height`) bei voller Höhe; die Ereignisspalte bekommt den Rest (mindestens 244 px). Die Karten wachsen mit (`minmax(118px, 1fr)`, Vorschau 16:9). Neu berechnet bei Bild/Video-Wechsel und Größenänderung.
- Im Browser geprüft (2000 × 1080: Livebild 16:9 ohne Streifen, Karten 140 px statt 118 px).

## 0.32.0 (Build 59) — 19.11.2026

- **Kamera-Kachel, Ereignisse rechts (Rückmeldung Dietmar 19.11.2026):** Bei breiten Kacheln (≥ 900 px und ≥ 4:3, Media Query) stehen die Ereigniskarten in einer Spalte rechts neben Livebild und Schaltern (zwei Karten nebeneinander, senkrecht scrollbar); das Livebild wird höher. Schmale Kacheln unverändert.
- Im Browser geprüft (1400 × 800).

## 0.31.0 (Build 58) — 19.11.2026

- **Kamera-Kachel, Ablauf rechts (Rückmeldung Dietmar 19.11.2026):** Bei breiten Kacheln (≥ 900 px und Seitenverhältnis ≥ 4:3, per Media Query) steht der Ablauf je Objekt in einer Spalte (260 px) rechts neben Video bzw. Bild statt darunter; das Video nutzt die volle Höhe. Schmale Kacheln bleiben wie bisher. `.ablauf[hidden]` blendet die leere Leiste sicher aus.
- Im Browser geprüft (1400 × 820 rechts, schmal darunter).

## 0.30.0 (Build 57) — 19.11.2026

- **Zeitleiste rechts (Rückmeldung Dietmar 19.11.2026):** Die Zeitleiste der Übersichtskachel steht wahlweise senkrecht rechts neben Raster bzw. Großansicht – neueste Zeit oben, je Kamera eine Spalte, Achse links daneben, Breite 42 + 64 px je Kamera (170–420 px). Je Ansicht unter „⚙ Anordnen“: automatisch (rechts, wenn die Kachel ≥ 900 px breit und Breite/Höhe ≥ 1,45), unten oder rechts (`zeitleiste` in der Ansicht, `FrigateHubServerWerte::layout()` nimmt nur `unten`/`rechts`). Bedienung senkrecht: Ziehen nach unten = Richtung jetzt, Mausrad/zwei Finger zoomen um die Zeigerstelle, Tipp spielt ab, Hinweis seitlich. Gemeinsame Helfer `balken()`, `anteilBei()`.
- Prüfstand: `.tools/test-server.php` (95); im Browser geprüft (rechts bei 1400 × 760, unten bei 800 × 800, Zoom, Ziehen, Tipp auf Ereignis).

## 0.29.0 (Build 56) — 18.11.2026

- **Ansichten, Hotspot-Feld, breite/hohe Felder (Auftrag Dietmar 18.11.2026, Empfehlung nach Vergleich mit Blue Iris, UniFi Protect, Synology, Hikvision, Milestone, Frigate):**
  - **Ansichten:** bis 12 gespeicherte Ansichten mit Name, Reihenfolge, Feldformat, Raster und ausgeblendeten Kameras (👁). Umschalten im Kopf (je Gerät in `localStorage` gemerkt, sonst die erste). Kamerawahl der Großansicht und Zeitleiste folgen der Ansicht.
  - **Hotspot-Feld** (`_hotspot`, Vorbild Milestone): großes Feld mit der angetippten Kamera, Bild jede Sekunde; ein neuer Alarm einer Kamera der Ansicht setzt den Hotspot, statt in die Großansicht zu springen. Tipp auf den Hotspot bzw. Doppeltipp auf eine kleine Kamera öffnet die Großansicht.
  - **Feldformate** 1×1, 2×1, 1×2, 2×2, 3×2, 2×3, 3×3 (vorher nur quadratisch).
  - Datenmodell `KachelLayout` = `{ansichten: [{id, name, reihenfolge, groesse: {Schlüssel: "BxH"}, raster, aus}], aktiv}`; `FrigateHubServerWerte::layout()` übernimmt die Form aus 0.27/0.28 als eine Ansicht (Größe 2/3 → 2x2/3x3), `layoutLeer()` erkennt „nichts festgelegt“.
- Prüfstand: `.tools/test-server.php` Layout-Prüfungen neu (94), 2 angepasste in `.tools/test-frigatehub.php`; im Browser mit Testdaten geprüft (Hotspot hinzufügen, Kamera ausblenden, Format 2×1, zweite Ansicht, Speichern, Umschalten, Antippen → Hotspot, Alarm → Hotspot ohne Sprung, Zeitleiste je Ansicht).

## 0.28.0 (Build 55) — 18.11.2026

- **Festes Raster (Auftrag Dietmar 18.11.2026):** Unter „⚙ Anordnen“ Auswahl „Raster“: automatisch oder 1 × 1 … 6 × 6 (Spalten × Zeilen; angeboten 1×1, 2×1, 2×2, 3×2, 3×3, 4×2, 4×3, 4×4, 5×4, 5×5, 6×5, 6×6). Mit festem Raster füllt das Raster die Kachelhöhe über der Zeitleiste, die Zeilen teilen sich die Höhe (mind. 60 px); mehr Kameras als Felder werden gescrollt; Größe 2×/3× je Kamera bleibt (höchstens so breit wie die Spalten). Gespeichert als `raster` in `KachelLayout` (`FrigateHubServerWerte::layout()` nimmt nur `[1-6]x[1-6]`).
- Prüfstand: 2 neue, 3 angepasste Prüfungen in `.tools/test-server.php` (91); im Browser mit Testdaten geprüft (2 × 2 füllt die Höhe, Speichern sendet `raster`).

## 0.27.0 (Build 54) — 18.11.2026

- **Übersichtskachel anordnen (Auftrag Dietmar 18.11.2026):** Knopf „⚙ Anordnen“ im Kopf (nur Visualisierung): Reihenfolge per Ziehen (HTML5 Drag & Drop) oder ◀ ▶, Größe je Kamera 1×/2×/3× (belegt 2×2 bzw. 3×3 Felder), „✓ Fertig“ speichert, „✕ Abbrechen“, „↺ Standard“ (nach Name). Gespeichert in der Server-Instanz (Attribut `KachelLayout`, Aktion `Layout`, geprüft über `FrigateHubServerWerte::layout()` – nur bekannte Kameras und `_birdseye`, Größe 2–3), in den Kacheldaten als `layout`; die Kameraliste kommt schon sortiert, Kamerawahl und Zeitleiste folgen der Reihenfolge. Spalten: so viele, dass die Kameras die Breite füllen (größte Kamera bestimmt die Zeilen, übrige füllen daneben auf, höchstens 150 px je Spalte), Zeilenhöhe 16:9; Rasterbilder je Zelle in passender Höhe. Während des Anordnens springt die Kachel bei Alarm nicht in die Großansicht.
- **PTZ ohne Umschalten (Auftrag Dietmar 18.11.2026):** Ziehen mit gedrückter linker Maustaste bzw. einem Finger im Livebild dreht die Kamera in Zugrichtung (alle 400 ms ein `move_relative` proportional zum Abstand, ohne „pt-r-fov“ `MOVE_*` mit Stopp beim Loslassen), Mausrad bzw. zwei Finger zoomen. Klick ohne Zug bleibt wirkungslos, die Bedienleiste des Videos bleibt frei, nach einem Zug kein Klick (Pause/Vollbild). „🎮 Steuern“ (Klick/Rahmen) bleibt. Gesten hängen einmal am Behälter (`ptzGesten()`), der aktuelle Zustand in `_ptz` – beim Wechsel zu Clip/Bild in der Kamera-Kachel gelöscht.
- Prüfstand: 4 neue Prüfungen in `.tools/test-server.php` (89), 2 angepasste in `.tools/test-frigatehub.php`; im Browser mit Testdaten geprüft (Anordnen, Größe, Speichern; Ziehen, Klick ohne Wirkung, Mausrad, Steuern-Klick, Leiste ohne Geste).

## 0.26.0 (Build 53) — 17.11.2026

- **PTZ im Bild steuern (Auftrag Dietmar 17.11.2026), Kamera- und Übersichtskachel:** Knopf „🎮 Steuern“ macht das Livebild zur Steuerfläche wie in Frigates Oberfläche (v0.18.2, `LiveCameraView`): Klick schwenkt auf den Punkt (`move_relative_<x>_<y>`), ein aufgezogener Rahmen schwenkt auf seine Mitte und zoomt (`move_relative_<x>_<y>_<zoom>`, Zoom aus der Rahmengröße wie bei Frigate, links oben → rechts unten hinein, umgekehrt hinaus), Mausrad bzw. zwei Finger zoomen. Gerechnet wird im tatsächlich sichtbaren Bild (object-fit: contain), Klicks daneben bewirken nichts. Ohne Schalter bleibt ein Klick ins Bild wirkungslos – die Kamera dreht sich nicht versehentlich weg.
- Das Steuerkreuz entfällt; Kameras ohne „pt-r-fov“ bekommen Pfeiltasten (gedrückt halten). Zoom −/+ und Positionen liegen in der Kamera-Kachel in der Werkzeugleiste über dem Bild, in der Übersichtskachel oben rechts – nicht mehr auf der Laufleiste des Videos (Rückmeldung Dietmar).
- Gemeinsame JS-Funktion `ptzBedienung()` in beiden Kacheln; `FrigateHubTopics::ptzRelativ()` prüft `move_relative_…` (Werte −1…1), `Kachel_PTZ` nimmt es an. Grundlage nachgelesen im Frigate-Quellcode v0.18.2 (`comms/dispatcher.py` `_on_ptz_command`, `ptz/onvif.py` `_move_relative`).
- Eigenständige Seite: `requestAction` reicht Text-Werte jetzt unverändert weiter (vorher wurde jeder Wert zu 0/1, PTZ und andere Aktionen kamen dort falsch an).
- Prüfstand: 3 neue Prüfungen in `.tools/test-kachel.php` (199), 2 angepasste in `.tools/test-frigatehub.php`; Bedienung im Browser mit Testdaten geprüft (Klick, Rahmen hinein/hinaus, Mausrad, Pfeiltasten ohne pt-r-fov).

## 0.25.2 (Build 52) — 17.11.2026

- **PTZ-Positionen bereinigt (live 17.11.2026, Garten_Kamera Hikvision):** Frigate meldet bei Hikvision/Annke alle 300 Positionsplätze – unbelegte als „preset N“ und Sonderfunktionen wie „remote reboot“, „alarm light on“, „call patrol 1“, „set manual limits“ oder „call osd menu“. Die Auswahl zeigte damit 300 Einträge, und ein Fehlgriff hätte die Kamera neu starten können. Neu `FrigateHubTopics::ptzPositionen()`: nur belegte Positionen (z. B. „Vorbelegung 1“), höchstens 64.
- `Kachel_PTZ` nimmt Positionen nur noch aus der gemerkten Auswahl an, nicht mehr jeden Namen.
- Prüfstand: 3 neue Prüfungen in `.tools/test-kachel.php` (197).

## 0.25.1 (Build 51) — 17.11.2026

- **PTZ in der Übersichtskachel (Auftrag Dietmar 17.11.2026):** In der großen Liveansicht liegt bei Kameras, für die Frigate PTZ-Fähigkeiten meldet, das Steuerkreuz (▲◀■▶▼, gedrückt halten bewegt, Loslassen hält an), Zoom −/+ und die Auswahl der gespeicherten Positionen. Nur in der Visualisierung, nicht auf der eigenständigen Seite. Neue Server-Aktion `PTZ` („kamera|befehl“) → `Kachel_PTZ` der Kamera-Instanz, die den Befehl prüft und per MQTT an `frigate/<kamera>/ptz` sendet.
- `FRIG_KachelZugang()` liefert unter `ptz` jetzt die Fähigkeiten (`features`, `presets`) statt nur ja/nein; ändern sie sich, zeichnet die Kachel neu.
- Kamera-Kachel und Übersichtskachel senden STOP nur noch nach einem Druck (vorher bei jedem Überfahren mit der Maus).
- Befund live 17.11.2026: Die Garten_Kamera (192.168.2.43) antwortet „ONVIF integrate function is disabled“ – ONVIF ist in der Kamera abgeschaltet, Frigates `onvif:`-Eintrag stimmt bereits.
- Prüfstand: 2 neue Prüfungen in `.tools/test-kachel.php` (194).

## 0.25.0 (Build 50) — 15.11.2026

- **Person folgen (Stufe 2 der Übersichtskachel, Auftrag Dietmar 15.11.2026):** Tipp auf ein Ereignis mit Person in der Zeitleiste spielt es ab und folgt der Person automatisch über die Kameras: Verlässt sie eine Kamera, springt die Wiedergabe zur nächsten (beim Überschneiden der Sichtbereiche ab dem Wechsel). Knopf „👣 Person folgen“ im Kopf für jede andere Wiedergabe (ab der aktuellen Stelle).
- **Weg sichtbar:** Leiste über dem Video (z. B. „👣 Eingang 21:21:10 → 👁 Annke 21:21:32“, antippbar, „✕“ beendet) und Rahmen um die Abschnitte in den Spuren der Zeitleiste. Abgespielte Abschnitte gelten als gesehen (auch in Frigate).
- **Zuordnung** (neu `libs/FrigateHubFolgen.php`, Server-Hook `folgen=kamera|von|bis`): Personen-Ereignisse aller Kameras aus `/api/events?labels=person` ±30 min; Nachfolger beginnt höchstens 45 s nach dem Verlassen, neue IDs derselben Kamera (kurz verdeckt) werden zusammengefasst, Rückkehr zur ersten Kamera zählt, höchstens 12 Schritte je Richtung. Mehrere gleichzeitige Kandidaten: gleicher erkannter Name (Gesicht) → Aussehen über Frigates Ähnlichkeitssuche (`/api/events/search?search_type=similarity`, Bezug ist immer die Startperson; live 15.11.2026: 0,05 s) → Zeit, dann als „?“ (mehrdeutig) markiert. Ohne semantische Suche antwortet Frigate 400, dann entscheiden Name und Zeit.
- Zeitleisten-Ereignisse tragen das Flag `p` (Person dabei).
- Prüfstand: neu `.tools/test-folgen.php` (17), 4 Hook-Prüfungen in `.tools/test-server.php`, 1 in `.tools/test-kachel.php`.

## 0.24.1 (Build 49) — 15.11.2026

- **„Gesehen“ mit Frigate abgeglichen (Auftrag Dietmar 15.11.2026):** Bisher holte die Kamera-Instanz die Ereignisliste nur einmal, und eine Bestätigung in Frigates Oberfläche kam in Symcon nie an (Frigate meldet das nicht per MQTT). Jetzt fragt jede Kamera-Instanz jede Minute `/api/review?cameras=…&limit=8` und `/api/review/summary` ab (Timer `Ereignisse`, `FRIG_EreignisseAbgleichen()`); Frigate ist dabei die Wahrheit. Neue Variablen „Ungesehene Alarme (24 h)“ (`Ungesehen`) und „Ungesehene Erkennungen (24 h)“ (`UngesehenErk`) aus `last24Hours`.
- **Symcon → Frigate:** Tipp auf ein Ereignis in der Zeitleiste der Übersichtskachel markiert es in Frigate als angesehen (Server-Aktion `Gesehen` → `Kachel_Gesehen` der Kamera). Knopf „✓ Alle gesehen“ im Kopf (nur wenn etwas offen ist): je Kamera `/api/review?reviewed=0&after=<24 h>` holen und in einem `POST /api/reviews/viewed` bestätigen (neue Aktion `Kachel_AlleGesehen`).
- Übersichtskachel: ungesehene Ereignisse mit Rahmen, gesehene blass, Zähler „N ungesehen“ im Kopf; ändert sich ein Zähler (in Frigate bestätigt), lädt die Zeitleiste neu.
- **Clips großer Kameras:** Zeitraum-Clips gehen per `CURLOPT_FILE` direkt in die Zwischendatei statt durch den Speicher (vorher Fatal Error „Allowed memory size of 67108864 bytes“ bei 4K-Clips, live 15.11.2026), Zeitlimit 90 s; Wiedergabestücke 30 s statt 60 s.
- Kennzeichen: Frigate liefert `recognized_license_plate` teils als Liste – keine Warnung mehr.
- Prüfstand: 8 neue Prüfungen in `.tools/test-kachel.php` (191).

## 0.24.0 (Build 48) — 15.11.2026

- **Neue Übersichtskachel (Stufe 1 „Videorekorder“, Auftrag Dietmar 15.11.2026):** Die Kachel der Server-Instanz zeigt alle Kameras (Raster), jede Kamera groß (Livevideo per WebRTC, sonst Livebild jede Sekunde, Umschalten zwischen den Kameras) und darunter eine **Zeitleiste** mit einer Spur je Kamera: Aufnahme (grau), Erkennungen (blau), Alarme (rot). Zoom 24 h / 6 h / 1 h / 10 min, Mausrad und zwei Finger, Ziehen in die Vergangenheit, „⏭“ zurück zu jetzt. Beim Öffnen die letzten 24 h.
- **Wiedergabe:** Tipp auf eine Spur spielt die Aufnahme dieser Kamera ab der Stelle (Stücke à 60 s, laufen von selbst weiter), Tipp auf ein Ereignis dessen ganzen Zeitraum. Abspielpunkt in der Zeitleiste, „● Live“ zurück zum Livebild.
- **Alarm:** Bei einem neuen Alarm springt die Kachel 60 s auf die Kamera mit Alarm (groß) und kehrt dann zurück; jede Bedienung beendet den Rücksprung. Während einer Wiedergabe springt sie nicht.
- Technik: Die Kachel holt Livevideo, Clips und Zeitleiste über den WebHook der jeweiligen Kamera-Instanz (neu `FRIG_KachelZugang()` und Hook-Parameter `zeitleiste=von-bis`, höchstens 26 h). Logik in `libs/FrigateHubZeitleiste.php`. Live gemessen 15.11.2026: 26 h Daueraufnahme = ~9300 Teilstücke, 3,3 MB, 0,4 s; beim Folgen lädt die Kachel nur das neue Ende nach.
- Prüfstand: 13 neue Prüfungen in `.tools/test-kachel.php`; Kachel im Browser mit nachgebauten Daten geprüft (Desktop und Handy, Zoom, Ziehen, Wiedergabe, Alarm-Sprung und Rückkehr nach 60 s).

## 0.23.1 (Build 47) — 13.11.2026

- **Kacheln hell/dunkel nach Symcons Visualisierung (SUITE.md Stolperstein 30):** Kamera- und Server-Kachel lesen das Farbschema aus Symcons Kartenfarbe (`--card-color`, ersatzweise `--content-color`, die html-sdk.js auf `:root` setzt) statt aus der Geräteeinstellung (`prefers-color-scheme`). Vorher konnte bei heller Visualisierung und dunklem Gerät (oder umgekehrt) helle Schrift auf hellem Grund stehen. 8-stellige Werte mit führendem `ff` gelten als AARRGGBB, auch `rgb()` wird gelesen; ohne Symcon-Variablen (eigenständige Seite für IPSView) bleibt die Geräteeinstellung der Rückfall. Prüfung alle 5 s, damit ein Wechsel des Schemas ohne Neuladen greift.

## 0.23.0 (Build 46) — 12.11.2026

- **Licht bei Erkennung (neu, Auftrag Dietmar 12.11.2026):** Panel „Licht bei Erkennung“ je Kamera, standardmäßig aus. Frigate erkennt eine Person (Objekte und Zonen wählbar) → Licht an, nach der Nachlaufzeit (Standard 60 s) zurück in den Zustand von vorher. Standardmäßig nur bei Dunkelheit (Symcon-Standort, Variable `IsDay`; ohne Standort-Modul immer).
- **Zwei Arten Licht, herstellerneutral:** das eigene Weißlicht der Kamera (Hikvision/Annke, ISAPI `/ISAPI/Image/channels/1/supplementLight`, „an“ = `colorVuWhiteLight`, „aus“ = Modus von vorher) oder eine beliebige Symcon-Variable (Schalter oder Dimmer, `RequestAction`, danach zurück auf den alten Wert; war sie schon an, bleibt sie unberührt).
- Kamerazugang per Knopf „Kamerazugang aus Frigate übernehmen“ (aus `/api/config/raw`, Eingänge und go2rtc-Streams der Kamera, `%2F` → `/`) oder von Hand; Passwort nur im Attribut `LichtZugang`, nie in Property, Formular oder Protokoll.
- Variable „Licht bei Erkennung“ (Boolean, schaltbar: von Hand an bleibt an bis aus). Geparkte Autos halten das Licht nicht an, Fehlerkennungen zählen nicht, verlorene Objekte nach 150 s. Gescheitertes Zurückschalten wird alle 30 s wiederholt, auch nach einem Symcon-Neustart.
- Live geprüft 12.11.2026 an der Annke I91DQ (Firmware V5.7.3): Modi `eventIntelligence,colorVuWhiteLight,irLight,close`, PUT auf Weißlicht 200 OK in 72 ms und zurück, übrige Lichteinstellungen unverändert. Standort-Modul-GUID `{45E97A63-F870-408A-B259-2933F7EABF74}` mit `IsDay` bestätigt. Das Modul selbst ist live noch nicht gelaufen.
- Logik rein in `libs/FrigateHubLicht.php`, Trait `FrigateHubKameraLicht`; Prüfstand `.tools/test-licht.php` (49 Prüfungen, Gegenproben rot).

## 0.22.0 (Build 45) — 11.11.2026

- **Film nach dem Foto (neu, Auftrag Dietmar 11.11.2026):** Im Panel „Push und Meldungen“ Auswahl „Film für E-Mail-Ziele“: aus (Standard), bewegtes Bild (GIF) oder Videoclip (MP4), Länge 5–60 s (Standard 15) ab 3 s vor der Meldung. Symcon hängt je E-Mail genau ein Medienobjekt an (`SMTP_SendMailMedia`, Doku geprüft 11.11.2026), deshalb bleibt das Foto die sofortige erste Meldung und der Film folgt als zweite E-Mail nur an die SMTP-Ziele.
- **Quellen (Frigate v0.18.2 `frigate/api/media.py`, geprüft 11.11.2026):** GIF über `/api/<kamera>/start/<a>/end/<b>/preview.gif` aus den Vorschaubildern (klein, ~8 Bilder/s), 5 s nach Filmende; liegt der Start vor der laufenden vollen Stunde, ab dem 2. Versuch ab Stundenbeginn (die Stunden-Vorschau entsteht erst am Stundenende). Clip über `/api/<kamera>/start/<a>/end/<b>/clip.mp4` aus den Aufnahmen ohne Umrechnung, 25 s nach Filmende (Aufnahme-Abschnitte). Bis zu 3 Versuche im Abstand von 30 s, über 15 MB wird nicht verschickt. API-Zeitlimit für diese Abrufe 30 s statt 5 s.
- Medienobjekte „Meldungsfilm (GIF)“ bzw. „Meldungsclip“ (Typ Dokument, versteckt angelegt, gecacht). Ein offener Film wird von einem weiteren Alarm nicht ersetzt. Auch der Notfall-Push („Person liegt / Sturz“) und die Probemeldung schicken den Film. Status im Formular, Timer `Film`, `FRIG_FilmSenden()`.
- Logik rein in `libs/FrigateHubFilm.php`, Trait `FrigateHubKameraFilm`; 27 neue Prüfungen in `.tools/test-frigatehub.php`.
- „Was ist neu“ fragt im Forum, ob GIF oder Clip ankommen und abspielen.

## 0.21.0 (Build 44) — 11.11.2026

- **Person liegt / Sturz (neu, Auftrag Dietmar 11.11.2026):** Panel „Person liegt / Sturz“ je Kamera, standardmäßig aus. Logik rein in `libs/FrigateHubNotfall.php`, Trait `FrigateHubKameraNotfall`. Liegend = Rahmen Breite ≥ 1,2 × Höhe, reglos = `stationary` oder 15 s ohne Meldung (Frigate meldet jede Bewegung des Fußpunkts, `path_update`, Quellcode dev geprüft 11.11.2026). Notfall nach Wartezeit (Standard 60 s), nach Sturz/Hilferuf schon nach 15 s.
- **Sturz:** zuletzt aufrecht (Höhe ≥ 1,5 × Breite) und binnen 4 s liegend, Oberkante fällt um ≥ 40 % der alten Höhe. **Schneller Sturz (Leiter/Treppe):** Fußpunkt aus `path_data` fällt ≥ 15 % der Bildhöhe in ≤ 1,5 s.
- **Geräusche:** yell/scream, crying, groan, gasp, whimper, thump, bang, smash, breaking, slam aus Frigates Geräuscherkennung (±60 s ums Hinlegen) verkürzen die Wartezeit.
- Liegend verlorene Personen (das Modell erkennt Liegende schlechter) bleiben beobachtet, bis an der Stelle wieder eine aufrechte Person erscheint. Variablen „Notfall“ (0–3) und „Notfall: letzter Befund“, Push „🆘“ ohne Mindestabstand einmal je Person, `FRIG_NotfallQuittieren()`, Timer `Notfall` (5 s) nur solange jemand liegt.
- „Was ist neu“ fragt im Forum nach Erfahrungen mit der neuen Erkennung.
- Prüfstand `.tools/test-notfall.php` (42 Prüfungen).

## 0.20.1 (Build 43) — 10.11.2026

- **„Was ist neu“ mit Forums-Knopf:** Der Kasten erscheint nach jedem Update wieder und enthält jetzt eine Bitte um Rückmeldung mit Knopf „Zum Forum-Thema“. Die Bitte ist je Version wählbar (`$FRIGATEHUB_NEWS_BITTE`, gezeigt wird die der neuesten ungesehenen Version, sonst eine allgemeine); zu 0.20.0 die Frage nach Mäh-/Saugrobotern im Bild. Hintergrund: Der Rückmeldungs-Hinweis verschwindet nach „Verstanden“ für immer, neue Funktionen erreichten so nur Forumsleser.

## 0.20.0 (Build 42) — 10.11.2026

- **Roboter im Bild (neu, mit RoboHub abgestimmt 10.11.2026):** Ein fahrender Mäh- oder Saugroboter löst keinen Fehlalarm mehr aus. Zuordnung je Kamera im neuen Panel „Roboter im Bild“: aus (Standard), alle Mähroboter, alle Saugroboter, alle Roboter oder ausgewählte. RoboHub-Roboter findet FrigateHub selbst über die Modul-GUID von RoboHubGeraet und liest nur `ROBO_GetActivity()` (Vertrag `robot_activity` 1.x: `outsideStation`, `since`, `pollIntervalS`, `validUntil`) — keine Verknüpfung, kein Nachrichten-Abo. Aktiv = außerhalb der Station, Nachlauf max(60 s, 2 × Abfrageabstand) ab `since`. Veraltet (`validUntil` vorbei), unbekannt oder anderer Hauptvertrag → keine Unterdrückung.
- **Regeln (`FrigateHubRoboter::bewerten()`):** Unterdrückt wird ein Review nur, wenn JEDES Objekt darin als Roboter-Fehldeutung gilt. Mit Frigate+ (`robot_lawnmower`, fahrend) zählt die Überdeckung mit dem Mäher-Rahmen (Person ≥ 50 %, sonst ≥ 30 %); sonst nur flache Rahmen (Breite ≥ Höhe) bei aktivem RoboHub-Roboter. Nie unterdrückt: aufrechte Person, erkanntes Gesicht (`sub_label`), Fahrzeuge, Objekte ohne bekannten Rahmen. Der Mäher selbst ist nie ein Alarm. Ein geparkter Mäher (stationary) gibt keinen Rahmen frei.
- **Wirkung:** Push, OpenHomeAlarm-Ereignis, Variable „Alarm“ (damit auch der Melder in `FRIGS_GetCameras()`) und der Tageszähler „Alarme“ bleiben still; Aufzeichnung, Erkennung und Objekt-Variablen unverändert. Neue Variable „Nicht gemeldet (Roboter)“ mit Text und Grund. Kommt beim update desselben Reviews ein aufrechter Mensch dazu, wird der Alarm nachgeholt. Mit Zuordnung setzt `review_status` ALERT die Variable „Alarm“ nur, solange kein Roboter möglich ist — sonst entscheidet das Review.
- `robot_lawnmower` in der Objektauswahl von „In Frigate einstellen“ und in den Objektnamen („Mähroboter“).
- Prüfstand `.tools/test-roboter.php` (64 Prüfungen, Gegenprobe ohne Unterdrückung: 6 rot).

## 0.19.1 (Build 41) — 06.11.2026

- **Formular nicht selbst übersetzen (Store-Checkliste 25, SUITE.md):** 160 feste Formulartexte (`caption`, `confirm`, `label`, `suffix`) stehen wieder als englische Quelltexte im Formular; die Konsole übersetzt sie selbst über `locale.json` (Symcon-Review WPModbusHub 06.11.2026: „Das ist nicht erforderlich. Das macht die Konsole selbst“). Selbst übersetzt werden nur noch Texte mit eingesetzten Werten, Statuszeilen, Variablennamen, Meldungen, Kacheln und die Panelnamen in der Liste „Formular: Aufbau“ (Listenwerte übersetzt die Konsole nicht).
- Prüfstände: `FrigateHubText::$formularHaken` bildet im Stub die Konsolen-Übersetzung nach (im Betrieb leer); `test-englisch.php` prüft, dass jede feste Formular-Beschriftung eine deutsche Fassung in `locale.json` hat.

## 0.19.0 (Build 40) — 05.11.2026

- **Ganzes Ereignis abspielen (Kachel):** Ein abgeschlossenes Ereignis spielt die Aufnahme des ganzen Zeitraums (5 s davor bis 5 s danach, `/api/<kamera>/start/…/end/…/clip.mp4`) statt nur des Clips des ersten Objekts. Anlass Dietmar 05.11.2026: Alarm 13:09:17–13:10:32, Frigate verlor dieselbe Person nach 3 s und führte sie als zweites Objekt weiter — die Kachel spielte 9 s statt 69 s. Läuft das Ereignis noch, bleibt es beim Objekt-Clip. `reviewEintrag()` liefert dazu alle Objekte (`ereignisse`).
- **Ablauf je Objekt wie in Frigate:** Unter Bild/Video steht je Objekt „erkannt“, „betrat <Zone>“, „wurde stationär“, „wurde aktiv“, „<Merkmal> erkannt“, „hat sich entfernt“ mit Uhrzeit (`/api/timeline?source_id=`, neuer Hook `?ablauf=<ids>&bereich=`); ein Tipp springt im Video an die Stelle. Weil Frigates Zeitraum-Clip nur die aufgezeichneten Stücke aneinanderhängt, rechnet die Kachel über `/api/<kamera>/recordings` die Uhrzeit in die Videostelle um (`FrigateHubTopics::stuecke()`).
- **Bildprüfung ohne Fehlalarme bei Dämmerung:** Live 03.–05.11.2026 meldete sie viermal „verstellt“ (17:39, 17:41, 06:59, 09:19). Neu: „verstellt“ nur bei Farbbild (Tag, `farbe` ≥ 5; Infrarot gemessen 0–3,5, Tag 8–16) gegen eigene Tagesansichten (`tagansicht`) derselben und der Nachbarstunden, Vergleich als Korrelation (`aehnlichkeit()`, Helligkeit und Kontrast herausgerechnet) mit Grenze 0,45 — an 58 Bildern der Door-Cam kalibriert: Tagbilder 0,63–0,99, gespiegelt 0,26, verschoben 0,17. „Einfarbig/abgedeckt“ weiter rund um die Uhr. Alte gelernte Zustände bleiben gültig; die Tagesansichten lernen sich in den ersten Tagen neu.
- **Aufbewahrungsmodus in „In Frigate einstellen“:** `record.alerts|detections.retain.mode` — alles, nur mit Bewegung (Frigate-Standard) oder solange ein Objekt aktiv ist. „Nur mit Bewegung“ verwarf bei Dietmar 11 s mitten im Alarm, als die Person still stand.
- Enthält 0.18.3 (Übersetzung als Merkliste ohne eigenes Lesen der locale.json).

## 0.18.3 (Build 39) — 05.11.2026

- **Übersetzung ohne Dateizugriff (Merkliste):** `FrigateHubText::mitMerkliste()` ersetzt `mitTabelle()`. Jeder Text fragt Symcons `Translate()` höchstens einmal je Prozess und merkt sich die Antwort (Vorbild WPModbusHub). FrigateHub liest die `locale.json` nicht mehr selbst — die Store-Richtlinie erlaubt Dateizugriff nur als genehmigte Ausnahme (Entscheidung Dietmar, SUITE.md Stolperstein 24). Prüfstand: 600 Übersetzungen = 2 Fragen bei 2 Texten; kein Dateizugriff in `FrigateHubText`.

## 0.18.2 (Build 38) — 05.11.2026

- **Übersetzung ohne Bremse (SUITE.md Stolperstein 24):** Symcons `Translate()` liest bei jedem Aufruf `locale.json`. FrigateHub übersetzt je Formular, Kacheldaten und MQTT-Nachricht viele Texte; live bei Dietmar (Symcon auf Englisch) brauchte das Formular der Kamera über eine Minute, ein Messskript mit drei Formularen rund drei Minuten. Jetzt fragt `FrigateHubText::mitTabelle()` Symcon einmal je Lauf nach der Sprache: Deutsch liest die eigene Tabelle, Englisch nimmt den Quelltext, andere Sprachen fragen je Text einmal und merken es sich (Muster Automat 0.2.1). Prüfstand: 600 Übersetzungen = 1 Frage an Symcon.

## 0.18.1 (Build 37) — 04.11.2026

- **Datum im Englischen eindeutig:** Datum und Uhrzeit erscheinen auf Englisch als `2026-11-04 20:22:41` statt `04.11.2026` (las sich dort als 11. April). Die Formate laufen über die Übersetzung (`FrigateHubText::t('Y-m-d H:i:s')` → Deutsch `d.m.Y H:i:s`, ebenso `Y-m-d H:i` und `m-d H:i`); die Kachel zeigt auf Englisch `JJJJ-MM-TT`, im Archiv `MM-TT`. Auf Deutsch unverändert. Anlass: Live-Prüfung auf Englisch bei Dietmar.

## 0.18.0 (Build 36) — 04.11.2026

- **Englisch:** FrigateHub spricht die Sprache der Symcon-Installation. Quelltexte stehen englisch im Code, die deutsche Fassung in `locale.json` (Muster RoboHub 0.35): Formulare, Statuszeilen, Variablennamen, Darstellungsoptionen, Meldungen und Push-Texte, Wächter, Konfigurator, beide Kacheln (Konstante `KACHEL_TEXTE`, Funktion `T()` in `module.html`).
  - `libs/FrigateHubText.php`: Übersetzer für die reinen Klassen (Topics, Wächter, Sensor, Einstellungen, Serverwerte); jedes Modul setzt ihn im Konstruktor auf `$this->Translate`.
  - `locale.json` entsteht aus `.tools/locale-teile/*.json` per `php .tools/locale-bauen.php` und liegt in allen drei Modulordnern (Symcon liest sie nur dort).
  - Die deutsche Anzeige ist unverändert; die Prüfstände laufen weiter auf Deutsch (`FRIGATEHUB_SPRACHE=en` für Englisch).
  - Bereits angelegte Variablen behalten ihren Namen (gehören dem Nutzer); neue Instanzen bekommen Namen in der Sprache der Installation. Öffentliche Funktionen und `FRIGS_GetCameras()` (Vertrag 1.1) bleiben unverändert.
- `README.en.md`; README nennt Kameras, die sich sonst schwer einbinden lassen.

## 0.17.1 (Build 35) — 03.11.2026

- **Store-Richtlinie (Instanzeigenschaften gehören dem Nutzer):** Das Frigate-Passwort ist keine Property mehr. Bisher schrieb das Modul ein per „Übernehmen" gespeichertes Passwort mit `IPS_SetProperty`/`IPS_ApplyChanges` wieder leer. Jetzt steht das Passwortfeld ohne Property im Panel „🔑 Anmeldung an Frigate" (Kamera, Server und Konfigurator) und geht nur an `Anmelden()`; gespeichert wird weiterhin nur Frigates Zugangsschlüssel (Attribut). Der Benutzer bleibt oben im Formular. Die Property `ApiPasswort` entfällt; sie war nach jeder Anmeldung leer.
- Live geprüft 03.11.2026: „In Frigate einstellen" hat bei Dietmar `car` in der Zone Carport ergänzt — sofort in `/api/config`, in der config.yaml nur diese Stelle geändert, Frigate lief ohne Neustart weiter.
- **„In Frigate einstellen" und „Anmeldung an Frigate" stehen wieder in `elements`** bei den übrigen Fachpanels (Standard: vor „Formular: Aufbau"), nicht mehr ganz unten in `actions` (Dietmar 03.11.: Panel nicht gefunden). Belegt am Konsolen-Code (Symcon 9.0, `console-app.js`): „Übernehmen" übernimmt nur Formularfelder, deren Name eine Property ist (`for (e in configuration) if (werte.has(e))`), und Änderungen an anderen Feldern zählen nicht als ungespeichert. Knöpfe in `elements` lesen die Felder ihres Bereichs (`$FE_…`, `$ApiPasswort`). `IPS_SetConfiguration` mit unbekanntem Schlüssel meldet dagegen „Eigenschaft … nicht gefunden" (live geprüft) — das betrifft die Konsole nicht. Der Benutzer muss vor dem Anmelden nicht mehr übernommen werden.
- Neu-Texte nennen die Kamera-Instanz als Ort von „In Frigate einstellen" und „Kamera als Sensor".
- README: Abschnitt „Hinweise zur Store-Prüfung" (Temp-Dateien für Clips, WebHook-Eintrag).

## 0.17.0 (Build 34) — 03.11.2026

- **In Frigate einstellen** (Panel in den Aktionen der Kamera, Trait `libs/FrigateHubKameraEinstellungen.php`, Logik rein in `libs/FrigateHubEinstellungen.php`): liest beim Öffnen `/api/config`, zeigt Aufbewahrung (record.alerts/detections.retain.days, continuous/motion.days), `objects.track`, `review.alerts.labels`/`required_zones`, Zonen (`objects`, `loitering_time`), Schnappschüsse (`enabled`, `retain.default`), Stillstand (`detect.stationary.threshold`, in Sekunden über detect.fps), `lpr`/`face_recognition`/`audio.enabled`, `audio.listen`.
  - Schreiben wie Frigates eigene Oberfläche (`web/src/components/config-form/sections/BaseSection.tsx`, 0.18.2): `PUT /api/config/set` je Bereich mit `requires_restart: 0`, `update_topic: config/cameras/<kamera>/<bereich>`, nur geänderte Felder; vor dem Schreiben frisch gegen Frigate verglichen. Frigate prüft und stellt bei Fehler die alte Datei wieder her; dessen Meldung erscheint im Formular. 403 → Hinweis auf die Rolle admin.
  - Zonen anlegen/zeichnen und Kameras anlegen bewusst nicht (Polygone, Stream-Adressen mit Passwort).
  - Kennzeichen/Gesichter nur, wenn in Frigate global an; Geräusche-Schalter ohne Stream mit Rolle „audio" gesperrt.
- **Formular-Aufbau** steuert jetzt auch Panels im `actions`-Bereich (SUITE.md 3a, Eingabefelder ohne Property), Kennzeichnung „(unten bei den Aktionen)".
- Prüfstand `.tools/test-einstellungen.php` (29 Prüfungen, führt den Speichern-Knopf wie Symcon aus, Mutationsgegenprobe).
- Nicht gebaut: Frigate-Profile anlegen — deren Inhalt sind Abweichungen je Kamera, die in Frigates Oberfläche gepflegt werden; schalten geht seit 0.16.0.

## 0.16.0 (Build 33) — 03.11.2026

- **Kamera als Sensor** (Trait `libs/FrigateHubKameraSensor.php`, Bewertung rein in `libs/FrigateHubSensor.php`, Felder laut Frigate 0.18.2 `docs/integrations/mqtt.md`):
  - „Zustand <Modell>" aus `frigate/<kamera>/classification/<modell>` (Zustandsklassifizierung).
  - „<Objekt> steht seit" / „<Zone>: <Objekt> steht seit" (Datum/Uhrzeit, 0 = „-") aus `stationary` der Events; „Paket entfernt", wenn ein stehendes `package` endet.
  - „<Zone>: verweilt": ein Objekt der gewählten Klassen (Standard `person`) ist ≥ N s in der Zone (Standard 30, 0 = aus). Timer genau auf die nächste Schwelle, weil Frigate stillstehende Objekte nicht mehr meldet.
  - „Erkannte Person (Name)", „Unbekanntes Gesicht" (erst am Objektende: Versuche, aber kein Treffer), „Erkanntes Fahrzeug" (Name aus Frigates bekannten Kennzeichen, sonst Kennzeichen), „Unbekanntes Kennzeichen".
  - „Letzte Geschwindigkeit" (`average_estimated_speed`, Einheit aus `ui.unit_system`), „Auslöser <Name>" (`frigate/triggers`), „Gesprochener Text" (`audio/transcription`, bisher verworfen).
  - Tageszähler „Heute: <Objekte>" und „Heute: Alarme", Mitternacht auf 0.
  - Bildprüfung (Standard alle 5 min, braucht Frigate-Adresse und GD): 8×8-Graustufenraster gegen die gelernte Ansicht je Tagesstunde, ohne mittlere Helligkeit verglichen (Schwelle 30; an Dietmars Door-Cam 03.11.: gleiches Bild 0,2, gespiegelt 51, Streuung tags 40); „einfarbig" nur, wenn die Stunde sonst Struktur hat (Nacht); 3 Treffer in Folge; Dauerbewegung ab 15 min. „Bild auffällig"/„Bildzustand", Meldung an die Push-Ziele (abschaltbar), „Ansicht neu lernen".
- **Frigate-Server:** Profile (Frigate 0.18+): Variable „Frigate-Profil" (Aufzählung, schaltbar) aus `frigate/profile/state` und `/api/profiles`, `FRIGS_ProfilSetzen($id, $Profil)` (`frigate/profile/set`, nie retain, unbekannte Namen abgelehnt).
- **`FRIGS_GetCameras()` Vertrag 1.1** (rein ergänzend): `melder.verweilen`, `melder.geraeusche`, `melder.unbekanntesGesicht`, `melder.unbekanntesKennzeichen`, `sabotage`, `stoerung.offline`/`stoerung.aufnahme`, `zustaende` — für OpenHomeAlarm und Regelwerke.
- Darstellungen „Datum/Uhrzeit" und „Aufzählung" live geprüft (Symcon 9, 03.11.2026). Prüfstand `.tools/test-sensor.php` (76 Prüfungen, Mutationsgegenprobe), `test-server.php` um Vertrag 1.1 und Profile erweitert.

## 0.15.2 (Build 32) — 03.11.2026

- **Kachel der Kamera:** Oben rechts stehen jetzt Datum und Uhrzeit (`03.11.2026 10:31:14`), auch bei Livevideo — dann mit „Live“ davor und sekündlich mitlaufend; beim Standbild der Zeitpunkt des Bildes. In 0.15.1 fehlte die Uhrzeit bei Livevideo ganz (Dietmars Rückmeldung).
- Die Marke „● LIVE“ im Bild und der Chip „● online“ entfallen: Zwei Punkte für fast dasselbe verwirrten. Die Kopfzeile zeigt nur noch Störungen (Frigate nicht erreichbar, Kamera offline), Zähler und Warnungen.

## 0.15.1 (Build 31) — 03.11.2026

- **Kachel der Kamera:** Uhrzeit des Livebilds (18 px) und „📅 Archiv“ (farbiger Knopf) stehen oben rechts in der Kopfzeile, statt 11 px klein unten rechts im Bild bzw. unauffällig in der Schalterzeile (Wunsch Dietmar). Bei Livevideo bleibt die Uhrzeit wie bisher ausgeblendet. 8 px Abstand zum Vergrößern-Knopf von Symcon, damit der frei bleibt.
- **Aufnahme-Wächter:** Erste Prüfung 3 s nach dem Übernehmen statt nach einer Minute. Vorher stand „Aufnahme in Ordnung“ nach dem Update bis zu einer Minute fälschlich auf „gestört“ (live bemerkt).
- CI: PHP 8.2 statt 8.1 (Konstanten in Traits, seit 0.12 genutzt; die CI war seitdem rot), Prüfstand Kachel liest die Dateizeit nach `touch()` neu.

## 0.15.0 (Build 30) — 02.11.2026

- **Aufnahme-Wächter** in der Instanz Frigate-Server (neues Panel „🎥 Aufnahme-Wächter“, Bewertung rein in `libs/FrigateHubWaechter.php`): prüft jede Minute über die API, ob Frigate aufzeichnet. Anlass: Abriss der Aufnahme-SSD bei Dietmar am 31.10.2026, Frigate meldete weiter „healthy“, 75 min ohne Aufnahme.
  - Frigate antwortet 3 min nicht.
  - Schreibfehler aus `/api/logs/frigate?start=-300` (ab 3 neuen Zeilen „Error occurred when attempting to maintain recording cache“ / „Unable to store recording segment“ / „Unable to convert“ je Prüfung, behoben nach 2 Prüfungen ohne; Frigates „Last message repeated N times“ zählt den Zuwachs). Endpunkt laut Quellcode 0.18.2 nur Rolle admin; ohne Zugriff Hinweis im Formular.
  - Aufnahmespeicher gewechselt: Größe (> 2 %) oder `mount_type` von `/media/frigate/recordings` weicht vom gemerkten Stand ab; „Aktuellen Speicher übernehmen“ (`FRIGS_SpeicherUebernehmen`).
  - Alarm ohne Aufnahme: Alarm seit 2 min zu Ende, keine Teilstücke mit Inhalt (`/api/<kamera>/recordings`); nur Kameras mit `record.alerts.retain.days` > 0. Steht bis zum nächsten Alarm mit Aufnahme, höchstens 24 h.
  - Daueraufnahme steht: neueste Aufnahme älter als 5 min, nur bei `record.continuous.days` > 0 und Kamera liefert Bilder.
  - Meldung je neuer Störung, tägliche Erinnerung, Entwarnung; Variablen „Aufnahme in Ordnung“ und „Aufnahmezustand“; `FRIGS_AufnahmePruefen`, `FRIGS_PushTesten`. Abschaltbar („Aufnahme überwachen“).
- Push-Versand als gemeinsamer Baustein `libs/FrigateHubPush.php` für Kamera und Server; Verhalten der Kamera unverändert, außer: Der Wächter schickt E-Mails ohne Bild und ohne den Hinweis „Kein Bild verfügbar“.
- Prüfstand `.tools/test-waechter.php` (76 Prüfungen, mit den echten Protokollzeilen vom 31.10.2026), in der CI.

## 0.14.1 (Build 29) — 30.10.2026

- Panel „💬 Rückmeldungen“ verweist jetzt auf den Forum-Thread (community.symcon.de/t/144813) statt auf GitHub.
- OpenHomeAlarm-Kopplung hört nur noch auf dessen Zustandsvariablen (`State`, `Partition_<hex>_State`, laut Quellcode) statt auf alle ~22 Variablen; findet sie keine, wie bisher auf alle. Weniger Nachfragen, gleiches Verhalten.

## 0.14.0 (Build 28) — 29.10.2026

- **🪟 Formular: Aufbau** (SUITE.md 3a, Referenz Batteriewächter) in Frigate-Kamera und Frigate-Server: je Fachpanel aufgeklappt, zugeklappt oder ausgeblendet (`visible:false`, Werte bleiben und wirken weiter) und Position 1–99; Property `FormLayout`, stabile Schlüssel, unbekannte Schlüssel fallen auf Standard zurück; „↩️ Auf Standard zurücksetzen“ (`FRIG_/FRIGS_ResetFormLayout`). Der Konfigurator hat nur ein Fachpanel und bekommt es nicht.
- Neu-Panel um die Versionen 0.8.0 bis 0.14.0 ergänzt.

## 0.13.0 (Build 27) — 29.10.2026

- **Alarme an OpenHomeAlarm melden** über dessen neue Externe Alarmereignis-Schnittstelle (OpenHomeAlarm 1.423, `OHA_TriggerExternalAlarmEvent`, Ereignis-API 1, am Quellcode von Burki24 geprüft): je Kamera Quellen-ID und „Melden bei“ (Frigate-Alarm / auch Erkennung), einmal je Review, EventID = `frigate-<Review-ID>`. Statuszeile aus `OHA_GetExternalAlarmEventApi()` (Quelle eingetragen? Bereich, Modi), Ergebnis der letzten Meldung im Klartext. „Verbindung prüfen“ sendet ein Probeereignis nur bei unscharfem Bereich. Andere Ereignis-API-Version → Melden aus.

## 0.12.0 (Build 26) — 29.10.2026

- Build 26: Kopplung prüft OpenHomeAlarms eigene `ApiVersion` (Control-API 3, am Quellcode von `GetControlState()` bestätigt) statt eines erbetenen `contractVersion`; andere Version → Kopplung sichtbar aus.

- **OpenHomeAlarm finden (optional, mit Burki24 abgestimmt):** Die Kamera findet OpenHomeAlarm über dessen Modul-GUID und liest nur `OHA_GetControlState()` (`Partitions.<Bereich>.State.Name`). Neues Panel „🛡️ OpenHomeAlarm (optional)“ mit Statuszeile und Bereichsauswahl: beim tatsächlichen Wechsel auf scharf (`armed`, nicht schon in der Ausgangsverzögerung) Aufnahme und/oder Objekterkennung an, auf Wunsch beim Unscharfschalten wieder aus. Übernehmen schaltet nichts. Andere Vertrags-Hauptversion → Kopplung sichtbar aus.
- **`FRIGS_GetCameras()`** (Vertrag 1.0): neutrale Kameraliste mit Variablen für Melder, Schalter und Meldefunktion — für Alarmanlagen und Regelwerke, damit sie FrigateHub von selbst finden.
- **`FRIGS_MeldungLetzteKamera($id, $Text, $Livebild)`:** Bild der Kamera mit dem jüngsten Alarm (sonst Erkennung) — eine Alarmaktion für alle Kameras.

## 0.11.1 (Build 24) — 29.10.2026

- **Zeitstempel im Livebild:** neue Einstellung „Frigates Zeitstempel ins Livebild“ (Standard an) für Kachel, Meldungsbild und „Aktuelles Kamerabild holen“ (`latest.jpg?timestamp=1`, Aussehen über Frigates `timestamp_style`). Ausschalten, wenn die Kamera selbst schon die Uhrzeit einblendet (Wunsch Dietmar).

## 0.11.0 (Build 23) — 29.10.2026

- **`FRIG_MeldungMitSchnappschuss($id, $Text, $Livebild)`:** Meldung mit Kamerabild an alle Ziele, als Aktion für Alarmanlagen und Regeln (OpenHomeAlarm, Automat, Skripte). Das Livebild (mit Rahmen) kommt in ein eigenes Medienobjekt „Meldungsbild“, der Erkennungs-Schnappschuss bleibt unangetastet.
- **SMTP als Ziel:** Die Zielliste nimmt jetzt auch SMTP-Instanzen; jede Meldung (Alarm, Probe, KI, Meldung mit Schnappschuss) kommt dort als E-Mail mit Bild (`SMTP_SendMailMedia`). Das Bild wird nur geholt, wenn ein SMTP-Ziel eingetragen ist; ohne Bild als Text mit Hinweis.
- **Push öffnet die Kamera:** Kachel-Push-Meldungen tragen die Kamera-Instanz als Ziel, Antippen öffnet die Kachel (live bestätigt 29.10.2026, ebenso die E-Mail mit Bild); lehnt Symcon das ab, Rückfall auf die bisherige Meldung ohne Ziel.
- Panel heißt jetzt „🔔 Push und Meldungen“.

## 0.10.0 (Build 22) — 29.10.2026

- Build 22 (Live-Funde): Archiv-Karten zeigen ihr Vorschaubild wieder in der Karte (eine Regel der Großansicht legte sie übereinander), Objektfilter mit deutschen Namen.

- Build 21 (Live-Fund): Die Server-Kachel überspringt Kamera-Instanzen, die während einer Modulaktualisierung kurz nicht ansprechbar sind (Symcon meldete „InstanceInterface is not available").

- **Gesichter, Kennzeichen, Klassifizierung, KI:** `frigate/tracked_object_update` (face/lpr/classification/description) ergibt die Variablen „Erkannte Person“, „Kennzeichen“, „Klassifizierung“, „KI-Beschreibung“ (entstehen erst mit den ersten Daten; Beschreibungen ohne Kameraangabe werden über die eigenen Objekt-IDs zugeordnet). Frigates Review-`metadata` (GenAI: title, shortSummary, potential_threat_level) ergibt „KI-Beschreibung“ und „KI-Einschätzung“ (INTERVALS unauffällig/verdächtig/kritisch). Push: KI-Zusammenfassung zum gemeldeten Alarm nachreichen, verdächtige Erkennungen melden (Häkchen, Standard an, einmal je Review).
- **Archiv in der Kachel:** Tagesauswahl aus `/api/review/summary` (Anzahl, neu), Filter Alarm/Erkennung/ungesehen/KI-Verdacht/Objekt, Aufnahme eines Zeitraums (`/api/<kamera>/start/<s>/end/<e>/clip.mp4`, höchstens 1 h, stückweise wie Clips).
- **Kachel:** Warnmarken (Kamera/Erkennung/Aufnahme/Schnappschüsse aus), Schalter als „Frigate:“ gekennzeichnet, ungesehene Ereignisse markiert und beim Öffnen in Frigate als gesehen gemeldet (`POST /api/reviews/viewed`), Favorit ☆ (`/api/events/<id>/retain`), Export 💾 (`POST /api/export/…`), KI-Titel auf den Karten. Schreibende Aktionen über `requestAction` (Anmeldung der Visualisierung), auf der IPSView-Seite nur mit Freigabe.
- **PTZ und Bewegung:** Steuerkreuz und Voreinstellungen in der Liveansicht, wenn `/api/<kamera>/ptz/info` Fähigkeiten meldet (MQTT `…/ptz`); „Bewegungsschwelle“ und „Bewegung: Mindestfläche“ als Schieberegler (`…/motion_threshold`, `…/motion_contour_area`, folgen Frigates Bestätigung).
- **Frigate-Server als Übersichtskachel** aller Kameras (Livebild, Alarm, Personen, offline, gestörte Verbindung) mit Birdseye, wenn Frigate es liefert; eigene IPSView-Seite.
- **Aufräumen:** Beim Löschen einer Kamera- oder Server-Instanz entfernt FrigateHub ihren WebHook-Eintrag und zwischengespeicherte Clips (nicht beim Beenden von Symcon).

## 0.9.1 (Build 19) — 29.10.2026

- **Frigate-Server: Leistungswerte ins Formular** (Dietmars Wunsch): Als Variablen bleiben nur Frigate erreichbar, Neueste Version, Speicher Aufnahmen frei, Gestörte Kameras und Kamerazustand. Version, Laufzeit, CPU, Arbeitsspeicher, GPU, Erkennungszeit und belegter Speicher stehen im neuen Panel „📊 Übersicht“ (beim Öffnen frisch über `/api/stats`, sonst letzte MQTT-Statistik), dazu eine Liste je Kamera: Bilder/s von erwarteten, Erkennungen/s, Verbindung, Neuverbindungen und Aussetzer der letzten Stunde.
- Häkchen „Leistungswerte zusätzlich als Variablen“ (Standard aus) für Archiv und Diagramme. Vorhandene Leistungs-Variablen bleiben beim Ausschalten stehen und werden weiter aktualisiert; gelöschte kommen nicht wieder.

## 0.9.0 (Build 18) — 29.10.2026

- **Neue Instanz Frigate-Server** (`FrigateHubServer`, Präfix FRIGS, unter dem MQTT-Server): Frigate erreichbar, Version und „Neueste Version" (aus Frigates `latest_version`), Läuft seit, CPU-Last, Arbeitsspeicher, Erkennungszeit je Detektor, GPU-Last je GPU, Speicher Aufnahmen belegt/frei, „Gestörte Kameras" mit Klartext „Kamerazustand" (keine Bilder, Verbindung schlecht/unbrauchbar, Neuverbindungen der letzten Stunde). Quelle `frigate/stats` und `frigate/available`; mit Frigate-Adresse zusätzlich sofort über `/api/stats`. „Frigate neu starten" (`frigate/restart`, mit Rückfrage, nie retain). Feldnamen und Einheiten an Frigate 0.18.2 geprüft.
- Konfigurator: zusätzliche Zeile „Frigate-Server" zum Anlegen (eine je MQTT-Server). Die Server-Instanz teilt die Anmeldung über Port 8971 mit Kameras und Konfigurator.
- Neuer Prüfstand `.tools/test-server.php` (auch in der CI).

## 0.8.0 (Build 17) — 29.10.2026

- **Eigenständige Seite für IPSView/Browser** (RoboHub-Muster): `/hook/frigatehub<ID>?seite=1&k=<Schlüssel>` liefert die Kachel-Oberfläche mit Kameranamen und eigenem Hintergrund, Daten alle 5 s über `?daten=1`. Anders als bei RoboHub braucht schon die Anzeige den Schlüssel (Kamerabilder sind privat). Schalten über `POST ?schalten=<Ident>&wert=0|1` nur mit Freigabe „Schalter … auf der eigenständigen Seite bedienbar“ (Standard aus), nur die drei Kachel-Schalter, und nur bei aktiver MQTT-Instanz (sonst 502 statt scheinbarem Erfolg). Ohne Freigabe sind die Schalter gesperrt und erklären warum.
- Build 17 (Live-Fund): Die Seite gibt nur geänderte Daten an die Oberfläche weiter. Vorher zeichnete sie alle 5 s neu und lud dabei die Vorschaubilder der Ereignisse jedes Mal neu (schwarze Karten).
- Adresse auf Knopfdruck („Adresse für IPSView anzeigen“, `FRIG_SeiteAdresse`), damit der Schlüssel nicht im Formular steht.

## 0.7.2 (Build 15) — 29.10.2026

- **Kachel erkennt fehlenden Ton:** Kommen 5 s nach Videostart keine Tonpakete, hat der Stream keine abspielbare Tonspur (Kamera ohne Ton oder z. B. AAC). Nach dem Einschalten des Tons misst die Kachel 4 s lang den Pegel; bleibt er unverändert unter −60 dB, schickt die Kamera nur digitale Stille (typisch: Line-Eingang ohne Mikrofon). In beiden Fällen zeigt der Tonknopf „🔇 kein Ton" mit Erklärung. Fund an Dietmars Geutebrück EFD-2251 (nur Line-in, kein Mikrofon): Pegel konstant 0,00024 auch bei Eingangslautstärke 255.

## 0.7.1 (Build 14) — 29.10.2026

- Kachel-Großansicht: Die obere Leiste (Ereignistitel, Bild/Clip, ✕) lag über Symcons Kacheltitel und Vergrößern-Knopf. Sie beginnt jetzt wie die normale Ansicht 46 px tiefer (Fund Dietmar, 29.10.2026).

## 0.7.0 (Build 13) — 29.10.2026

- **Livevideo per WebRTC in der Kachel:** Der Verbindungsaufbau (SDP-Angebot/-Antwort) läuft über den WebHook (`?webrtc=1`, POST) an Frigates `POST /api/go2rtc/webrtc?src=<stream>` (nginx-Pfad der Home-Assistant-Integration, auf 8971 mit Anmeldung), das Video selbst direkt zwischen Browser und go2rtc (Port 8555). Stream-Name aus `cameras.<kamera>.live.streams`, sonst die Kamera-ID; angeboten nur, wenn `/api/go2rtc/streams` ihn kennt (geprüft beim Abgleich).
- Kachel: Video startet stumm (Browser-Vorgabe), 🔇/🔊 schaltet den Ton, Tipp vergrößert. Kein Bild binnen 10 s, Verbindungsfehler oder außerhalb des Heimnetzes → Standbild; höchstens 3 Versuche. Beim Ausblenden wird die Verbindung getrennt.
- Neue Einstellung „Livevideo" (Standard an) und Statuszeile im Panel „🖥️ Kachel".

## 0.6.0 (Build 12) — 29.10.2026

- **Kachel** (HTML-SDK, `FrigateHubKamera/module.html`, Trait `FrigateHubKachel`): Livebild im einstellbaren Takt (Standard 2 s, nur solange sichtbar, wahlweise mit Erkennungsrahmen `bbox`), Statuszeile (online, Alarm, Erkennung, Bewegung, Zähler je Objekt), Alarm-/Erkennungsrahmen, Schalter Erkennung/Aufnahme/Schnappschüsse (über `requestAction`, folgen der Bestätigung von Frigate), Ereignisleiste der letzten 8 Reviews mit Vorschaubild, Großansicht mit Ereignis-Schnappschuss (1080 px) und Clip.
- **WebHook** `/hook/frigatehub<ID>` reicht Bilder und Clips durch: `/api/<kamera>/latest.jpg`, `/clips/review/thumb-<kamera>-<id>.webp`, `/api/events/<id>/thumbnail.jpg|snapshot.jpg|clip.mp4`, mit Frigates Anmeldung und Range-Anfragen (Safari/iOS). Zugriff nur mit dem zufälligen Schlüssel der Instanz (Attribut, „Kachel-Schlüssel erneuern"), nur feste Pfade, IDs streng geprüft. Ohne Frigate-Adresse zeigt die Kachel den Schnappschuss aus dem Medienobjekt.
- Ereignisleiste aus MQTT-`reviews`; ist sie leer, füllt der Abgleich sie einmal über `/api/review`.
- Neuer Prüfstand `.tools/test-kachel.php` (auch in der CI).
- Build 12 (Live-Funde): Frigate 0.18 nimmt die Bildhöhe als `height=` und ignoriert `h=` — FrigateHub schickt beides (`FrigateHubTopics::hoehe()`). Clips: Symcon lieferte einen 1,7-MB-Clip über den WebHook leer aus, und Frigate kennt keine Teilabrufe. Der Hook holt den Clip deshalb einmal, legt ihn 10 min im Temp-Ordner ab und liefert ihn in Stücken von 512 KB (206, Range).

## 0.5.1 (Build 10) — 29.10.2026

- `http://…:8971`: nginx antwortet 400 „The plain HTTP request was sent to HTTPS port". Abgleich, Konfigurator und Anmelden nennen jetzt die richtige https-Adresse statt „nicht erreichbar (HTTP 400)"; die Statuszeile warnt schon vorher (Fund Dietmar, 29.10.2026).
- Der Zugang ist an Host und Port gebunden und wird nach einem Serverwechsel nicht mehr mitgeschickt.

## 0.5.0 (Build 9) — 29.10.2026

- **Anmeldung über Port 8971:** Neuer Trait-Teil in `FrigateHubApi` für Kamera und Konfigurator. `POST /api/login`, das JWT aus dem Set-Cookie (Name aus `auth.cookie_name`) liegt im Attribut `ApiZugang`, das Passwort wird nicht gespeichert (Property `ApiPasswort` nur als Durchreiche, nach der Anmeldung geleert). Anfragen schicken das Token als Cookie; Frigate verlängert es per Set-Cookie, der Timer „Anmeldung" fragt dafür alle 10 min `/api/version` ab. 401 mit Token → Zugang verworfen, Hinweis im Formular und Warnung im Meldungsfenster.
- Instanzen mit derselben https-Adresse teilen den Zugang (`FRIG_AnmeldungTeilen`/`FRIGC_AnmeldungTeilen`). Der Konfigurator gibt Benutzer und Zertifikatsprüfung an angelegte Kameras weiter.
- Frigates selbst signiertes Zertifikat wird standardmäßig angenommen (Schalter „Zertifikat prüfen").
- Neuer Prüfstand `.tools/test-anmeldung.php` (auch in der CI).
- Build 9: Bei HTTP 401 heißt es „antwortet, verlangt aber eine Anmeldung" statt „nicht erreichbar" (live-Fund am echten Port 8971).

## 0.4.0 (Build 7) — 29.10.2026

- **Push bei Alarm:** Neues Panel „🔔 Push bei Alarm" mit Zielliste (WebFront per `WFC_PushNotification`, Kachel-Visualisierung per `VISU_PostNotificationEx`), Ton und Mindestabstand (Standard 60 s). Auslöser ist ein Review mit `severity: alert` (`new` oder `update`), einmal je Review-ID; steigt eine Erkennung zum Alarm auf, kommt die Meldung dann. Titel = Instanzname, Text = Zeit, Objekte, Zonen; nach Bytes auf 32/256 gekürzt.
- `FRIG_PushTesten($id)` / Knopf „Probemeldung senden" mit Zustellstatus je Ziel; nicht zugestellte Meldungen landen als Warnung im Meldungsfenster.

## 0.3.0 (Build 6) — 29.10.2026

- **Neues Modul Frigate-Konfigurator** (`FrigateHubKonfigurator`, Präfix `FRIGC`): hängt unter dem MQTT-Server, liest die Kameras über `/api/config` und `/api/stats` und legt je Kamera eine Frigate-Kamera an, mit Kamera-ID, MQTT-Präfix (`mqtt.topic_prefix`) und Frigate-Adresse. Spalten: Name (friendly_name), Kamera-ID, Erkennung, Auflösung, Zonen, Zustand.
- Vorhandene Kameras werden über Kamera-ID und denselben MQTT-Elternteil erkannt; Instanzen ohne Kamera in Frigate erscheinen als „nicht mehr in Frigate".
- HTTP-Zugriff in den gemeinsamen Trait `FrigateHubApi` ausgelagert. Eigener Prüfstand `.tools/test-konfigurator.php` (auch in der CI).

## 0.2.1 (Build 5) — 28.10.2026

- **Schnappschuss in voller Größe:** Mit Frigate-Adresse holt die Instanz bei jedem MQTT-Schnappschuss `/api/<kamera>/<objekt>/snapshot.jpg` (live 1280×720 statt 270×270). Ist die API nicht erreichbar, bleibt es beim MQTT-Ausschnitt, im Bildstatus als „(Ausschnitt …)" gekennzeichnet.

## 0.2.0 (Build 4) — 28.10.2026

- **Medienobjekt „Schnappschuss"** (Ident `Schnappschuss`, Datei `media/FrigateHub_<InstanzID>.jpg`, gecacht): Frigates MQTT-Schnappschüsse (`frigate/<kamera>/<objekt>/snapshot`) landen darin. Symcons MQTT-Server reicht die JPEG-Bytes als UTF-8-Zeichen weiter; FrigateHub wandelt sie verlustfrei zurück.
- `FRIG_BildHolen($id)` / Knopf „Aktuelles Kamerabild holen": Livebild über `/api/<kamera>/latest.jpg?h=720` (braucht die Frigate-Adresse).
- Der Abgleich legt das Medienobjekt mit dem Livebild an, solange es noch keins gibt; einen vorhandenen Schnappschuss überschreibt er nicht.
- Neues Formular-Panel „🖼️ Schnappschuss" mit Zeit, Quelle und Größe des letzten Bilds.

## 0.1.1 (Build 3) — 28.10.2026

- **HTTP-Abgleich:** neue Eigenschaft „Frigate-Adresse" (`ApiUrl`, z. B. `http://192.168.1.20:5000`). Kurz nach dem Übernehmen und nach jedem Symcon-Start liest die Instanz `/api/config` (Schalter, Masken, Zonen) und `/api/stats` (Kamera liefert Bilder) und setzt „Frigate erreichbar". Grund: Frigate schickt Schalterzustände per MQTT nur beim Verbinden, `frigate/onConnect` beantwortet es damit nicht, und Symcons MQTT-Server gibt gespeicherte Nachrichten nicht an neue Instanzen weiter (live geprüft).
- Schonfrist 60 s: Frigates `/api/config` hinkt der MQTT-Bestätigung einige Sekunden hinterher (live: 2,5 s nach „an" noch „aus"). Ein gerade per MQTT bestätigter oder von Symcon geschalteter Schalter wird vom Abgleich nicht überschrieben.
- Knopf „Zustand jetzt abfragen" (`FRIG_ZustandAnfordern`) nutzt den Abgleich; ohne Adresse bleibt es bei `frigate/onConnect`.
- Masken- und Zonen-Schalter: Ident und Name ohne Doppelung (`Schalter_motion_mask_1`, „Bewegungsmaske 1"). Variablen aus 0.1.0 (`Schalter_motion_mask_motion_mask_1_…`) werden nicht übernommen und können gelöscht werden.
- Manuelle Ereignisse (`on_demand`) heißen „manuell ausgelöst".
- „Empfangene Nachrichten" zeigt Schnappschüsse als „(Bild, n Bytes)".

## 0.1.0 (Build 1) — 28.10.2026

- Erstes Modul **Frigate-Kamera** (`FrigateHubKamera`, Präfix `FRIG`): hängt unter Symcons MQTT-Server oder einem MQTT-Client, an den Frigate sendet.
- Feste Variablen: Frigate erreichbar, Kamera online, Bewegung, Alarm, Erkennung, Letzter Alarm, Letzte Erkennung, Letztes Objekt.
- Zähler je Objektklasse und je Zone entstehen beim ersten Topic; Zonen lernt die Instanz aus `frigate/events` und `frigate/reviews`.
- Schalter für alle `…/state`-Topics mit ON/OFF (Erkennung, Aufnahme, Schnappschüsse, Bewegungserkennung, Masken, Zonen …). Die Variable folgt der Bestätigung von Frigate, nicht dem Klick.
- Knöpfe „Zustand bei Frigate anfordern" (`frigate/onConnect`) und „Gelernte Zonen vergessen", Panel „Empfangene Nachrichten".
- Prüfstand `.tools/test-frigatehub.php` mit den echten Topics einer Frigate-0.18.2-Kamera.
