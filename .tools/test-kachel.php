<?php

declare(strict_types=1);

/**
 * Prüfstand Kachel und WebHook der Frigate-Kamera — ohne Symcon, ohne Netz.
 *
 *   php .tools/test-kachel.php
 *
 * Review- und ID-Formate wie von Dietmars Frigate 0.18.2 am 29.10.2026 geliefert
 * (/api/review, /api/events/<id>/…, /clips/review/thumb-<kamera>-<id>.webp).
 */

require __DIR__ . '/ips-stub.php';
require __DIR__ . '/../FrigateHubKamera/module.php';

$fehler = 0;
$geprueft = 0;

function check(string $name, $ist, $soll): void
{
    global $fehler, $geprueft;
    $geprueft++;
    if ($ist !== $soll) {
        $fehler++;
        echo "✗ {$name}\n    ist:  " . var_export($ist, true) . "\n    soll: " . var_export($soll, true) . "\n";
    }
}

function paket(string $topic, string $payload): string
{
    return (string)json_encode([
        'DataID' => '{7F7632D9-FA40-4F38-8DEA-C83CD4325A32}', 'PacketType' => 3, 'QualityOfService' => 0,
        'Retain' => false, 'Topic' => $topic, 'Payload' => $payload,
    ]);
}

class TestKachel extends FrigateHubKamera
{
    public static array $api = [];
    /** Antwort für apiDurchreichen je Pfad; fehlt = 404. */
    public static array $frigate = [];
    public static array $durchgereicht = [];
    public array $antworten = [];
    public static string $eingang = '';
    public static array $webrtc = [];
    public static array $webrtcAntwort = ['code' => 201, 'body' => "v=0\r\no=- 1 1 IN IP4 0.0.0.0\r\n"];
    public int $gesendet = 0;

    protected function apiRoh(string $pfad, string $accept): ?string
    {
        $a = self::$api[$pfad] ?? null;
        return is_array($a) ? (string)json_encode($a) : $a;
    }

    public static array $geschrieben = [];
    public static array $schreibAntwort = ['code' => 200, 'body' => '{"success":true}'];

    protected function apiSchreiben(string $methode, string $pfad, ?array $json): array
    {
        self::$geschrieben[] = [$methode, $pfad, $json];
        return self::$schreibAntwort;
    }

    protected function apiDurchreichen(string $pfad, string $range, int $zeitlimit): array
    {
        self::$durchgereicht[] = [$pfad, $range, $zeitlimit];
        return self::$frigate[$pfad] ?? ['code' => 404, 'body' => '', 'kopf' => []];
    }

    protected function hookEingang(): string
    {
        return self::$eingang;
    }

    protected function apiInDatei(string $pfad, string $datei, int $zeitlimit): array
    {
        self::$durchgereicht[] = [$pfad, '', $zeitlimit];
        $a = self::$frigate[$pfad] ?? ['code' => 404, 'body' => ''];
        if ($a['code'] !== 200 || $a['body'] === '') {
            return ['code' => $a['code'], 'fehler' => (string)(json_decode($a['body'], true)['message'] ?? '')];
        }
        file_put_contents($datei, $a['body']);
        return ['code' => 200, 'fehler' => ''];
    }

    protected function apiWebrtc(string $stream, string $angebot): array
    {
        self::$webrtc[] = [$stream, $angebot];
        return self::$webrtcAntwort;
    }

    protected function hookAntwort(int $code, array $kopf, string $inhalt): void
    {
        $this->antworten[] = ['code' => $code, 'kopf' => $kopf, 'inhalt' => $inhalt];
    }

    protected function UpdateVisualizationValue(string $value): void
    {
        $this->gesendet++;
        parent::UpdateVisualizationValue($value);
    }

    public function props(array $p): void
    {
        foreach ($p as $k => $v) {
            $this->TEST_SetProperty($k, $v);
        }
    }

    public function hook(array $get, array $server = []): array
    {
        $_GET = $get;
        $_SERVER = $server;
        $this->antworten = [];
        $this->ProcessHookData();
        return $this->antworten[0];
    }

    public function daten(): array
    {
        return json_decode(IPSTestState::$visualization, true);
    }
}

$ID = '1793259219.675514-nm2in4';
$EV = '1793259219.675514-v5y8hh';
$review = ['id' => $ID, 'camera' => 'Door-Cam', 'start_time' => 1793259219.675514, 'end_time' => 1793259224, 'severity' => 'alert',
    'thumb_path' => '/media/frigate/clips/review/thumb-Door-Cam-' . $ID . '.webp',
    'data' => ['detections' => [$EV], 'objects' => ['on_demand'], 'verified_objects' => [], 'sub_labels' => [], 'zones' => [], 'audio' => []]];

/* ------------------------------------------------------------- reine Hilfen */

check('ID gültig', FrigateHubTopics::idGueltig($ID), true);
foreach (['', '../../api/config', $ID . '/../x', $ID . '.webp', '1793259219-abc', 'abc.123-x', $ID . "\n"] as $schlecht) {
    check('ID ungültig: ' . json_encode($schlecht), FrigateHubTopics::idGueltig($schlecht), false);
}
$e = FrigateHubTopics::reviewEintrag($review);
check('Eintrag aus echtem Review', $e, ['id' => $ID, 'start' => 1793259219, 'ende' => 1793259224, 'stufe' => 'alarm',
    'text' => 'manuell ausgelöst', 'zonen' => [], 'ereignis' => $EV, 'ereignisse' => [$EV], 'labels' => ['on_demand'], 'ki' => null, 'gesehen' => false]);
// Live 05.11.2026 13:09: dieselbe Person, von Frigate nach 3 s verloren und neu erkannt → zwei Objekte in einem Ereignis
$zwei = FrigateHubTopics::reviewEintrag(['id' => '1793880557.1-abcd', 'start_time' => 1793880557.1, 'end_time' => 1793880632.4, 'severity' => 'alert',
    'data' => ['objects' => ['person'], 'detections' => ['1793880557.2-dpvzoo', '1793880579.5-18675p', '1793880557.2-dpvzoo', '../x']]]);
check('Ereignis mit zwei Objekten: beide im Eintrag (erstes bleibt ereignis)', [$zwei['ereignis'], $zwei['ereignisse']],
    ['1793880557.2-dpvzoo', ['1793880557.2-dpvzoo', '1793880579.5-18675p']]);
$ablauf = FrigateHubTopics::ablauf([
    ['timestamp' => 1793880579.6, 'class_type' => 'visible', 'data' => ['label' => 'person', 'zones' => []]],
    ['timestamp' => 1793880627.0, 'class_type' => 'stationary', 'data' => ['label' => 'person']],
    ['timestamp' => 1793880579.7, 'class_type' => 'entered_zone', 'data' => ['label' => 'person', 'zones' => ['Eingangsbereich']]],
    ['timestamp' => 1793880629.0, 'class_type' => 'active', 'data' => ['label' => 'person']],
    ['timestamp' => 1793880600.0, 'class_type' => 'attribute', 'data' => ['label' => 'person', 'attribute' => 'face']],
    ['timestamp' => 1793880632.0, 'class_type' => 'gone', 'data' => ['label' => 'person']],
    ['timestamp' => 1793880633.0, 'class_type' => 'unbekannt', 'data' => ['label' => 'person']],
    'kaputt',
]);
check('Ablauf wie Frigates Lebenszyklus, sortiert, Unbekanntes übergangen', [$ablauf['name'], array_column($ablauf['eintraege'], 'text')],
    ['Person', ['Person erkannt', 'Person betrat Eingangsbereich', 'Person: Gesicht erkannt', 'Person wurde stationär', 'Person wurde aktiv', 'Person hat sich entfernt']]);
check('Aufnahmestücke: zugeschnitten, sortiert, leere verworfen', FrigateHubTopics::stuecke([
    ['start_time' => 1793880576, 'end_time' => 1793880586], ['start_time' => 1793880555, 'end_time' => 1793880565],
    ['start_time' => 1793880640, 'end_time' => 1793880650], ['start_time' => 1793880600, 'duration' => 10], 'x'], 1793880552, 1793880637),
    [[1793880555.0, 1793880565.0], [1793880576.0, 1793880586.0], [1793880600.0, 1793880610.0]]);
check('Eintrag: Erkennung, läuft noch', array_intersect_key((array)FrigateHubTopics::reviewEintrag(['id' => '1793259300.1-ab', 'start_time' => 1793259300.1,
    'end_time' => null, 'severity' => 'detection', 'data' => ['objects' => ['person', 'car'], 'zones' => ['einfahrt']]]), ['stufe' => 1, 'ende' => 1, 'text' => 1, 'zonen' => 1]),
    ['ende' => null, 'stufe' => 'erkennung', 'text' => 'Person, Auto', 'zonen' => ['einfahrt']]);
check('Eintrag: kaputte ID', FrigateHubTopics::reviewEintrag(['id' => '../x', 'start_time' => 1]), null);
check('Eintrag: Ereignis-ID geprüft', FrigateHubTopics::reviewEintrag(['id' => $ID, 'start_time' => 1, 'data' => ['detections' => ['../../x']]])['ereignis'], '');
$liste = [];
for ($i = 0; $i < 10; $i++) {
    $liste = FrigateHubTopics::reviewsMerken($liste, ['id' => 'r' . $i, 'start' => 1000 + $i], 8);
}
check('Liste: höchstens 8, neueste zuerst', array_column($liste, 'id'), ['r9', 'r8', 'r7', 'r6', 'r5', 'r4', 'r3', 'r2']);
$liste = FrigateHubTopics::reviewsMerken($liste, ['id' => 'r5', 'start' => 1005, 'ende' => 1010], 8);
check('Liste: gleiche ID ersetzt', [count($liste), $liste[4]['ende'] ?? null], [8, 1010]);

/* ------------------------------------------------------------- Modul */

IPSTestState::reset();
IPSTestState::$instances[1] = ['InstanceID' => 1, 'ConnectionID' => 0, 'InstanceStatus' => IS_ACTIVE, 'ModuleInfo' => ['ModuleID' => '{6BB54171-2F24-4653-9061-F2BC352A9D3B}']];
IPSTestState::$instances[90] = ['InstanceID' => 90, 'ConnectionID' => 0, 'InstanceStatus' => IS_ACTIVE, 'ModuleInfo' => ['ModuleID' => '{015A6EB8-D6E5-4B93-B496-0D3F77AE9FE1}'],
    'Properties' => ['Hooks' => json_encode([['Hook' => '/hook/anderes', 'TargetID' => 5]])]];
$k = new TestKachel(1);
$k->Create();
$k->props(['Camera' => 'Door-Cam']);
$k->ApplyChanges();
$schluessel = $k->ReadAttributeString('HookSchluessel');
check('Schlüssel: 32 Hex-Zeichen', (bool)preg_match('/^[0-9a-f]{32}$/', $schluessel), true);
check('WebHook eingetragen, fremder bleibt', json_decode((string)end(IPSTestState::$setProperties)[2], true),
    [['Hook' => '/hook/anderes', 'TargetID' => 5], ['Hook' => '/hook/frigatehub1', 'TargetID' => 1]]);
$k->ApplyChanges();
check('Schlüssel bleibt beim Übernehmen', $k->ReadAttributeString('HookSchluessel'), $schluessel);
$d = $k->daten();
check('Daten: Hook und Schlüssel', [$d['hook'], $d['k']], ['/hook/frigatehub1', $schluessel]);
check('ohne Adresse: kein Livebild', [$d['api'], $d['live']], [false, 0]);

// Ohne Schlüssel nichts
check('Hook ohne Schlüssel: 403', $k->hook(['bild' => 'live'])['code'], 403);
check('Hook falscher Schlüssel: 403', $k->hook(['k' => str_repeat('0', 32), 'bild' => 'live'])['code'], 403);
check('Hook Schlüssel als Array: 403', $k->hook(['k' => [$schluessel], 'bild' => 'live'])['code'], 403);
check('ohne Adresse: Livebild 404', $k->hook(['k' => $schluessel, 'bild' => 'live'])['code'], 404);
check('ohne Adresse: kein Schnappschuss → 404', $k->hook(['k' => $schluessel, 'bild' => 'schnappschuss'])['code'], 404);

// Schnappschuss per MQTT, dann über den Hook
$jpeg = "\xFF\xD8\xFF\xE0" . str_repeat("\x11", 60) . "\xFF\xD9";
$k->ReceiveData(paket('frigate/Door-Cam/person/snapshot', mb_convert_encoding($jpeg, 'UTF-8', 'ISO-8859-1')));
$a = $k->hook(['k' => $schluessel, 'bild' => 'schnappschuss']);
check('Schnappschuss über Hook', [$a['code'], $a['kopf']['Content-Type'], $a['inhalt'] === $jpeg], [200, 'image/jpeg', true]);
check('Daten: Schnappschuss-Text', strpos($k->daten()['schnappschuss'], 'Ausschnitt') !== false, true);
check('Hook ohne Adresse fragt Frigate nie', TestKachel::$durchgereicht, []);

/* ------------------------------------------------------------- mit Frigate-Adresse */

$k->props(['ApiUrl' => 'http://127.0.0.1:5000']);
$k->ApplyChanges();
check('mit Adresse: Livebild alle 2 s', [$k->daten()['api'], $k->daten()['live']], [true, 2]);
$k->props(['KachelLiveTakt' => 600]);
$k->ApplyChanges();
check('Takt höchstens 60 s', $k->daten()['live'], 60);
$k->props(['KachelLiveTakt' => 2]);
$k->ApplyChanges();

TestKachel::$frigate['/api/Door-Cam/latest.jpg?height=480&h=480&bbox=1&timestamp=1'] = ['code' => 200, 'body' => 'JPEG', 'kopf' => ['content-type' => 'image/jpeg']];
$a = $k->hook(['k' => $schluessel, 'bild' => 'live']);
check('Livebild mit Rahmen', [$a['code'], $a['inhalt'], $a['kopf']['Cache-Control']], [200, 'JPEG', 'no-store']);
$k->hook(['k' => $schluessel, 'bild' => 'live', 'rahmen' => '0', 'h' => '5000']);
check('ohne Rahmen, Höhe begrenzt', end(TestKachel::$durchgereicht)[0], '/api/Door-Cam/latest.jpg?height=1080&h=1080&timestamp=1');
$k->hook(['k' => $schluessel, 'bild' => 'live', 'h' => '-5']);
check('Höhe mindestens 120', end(TestKachel::$durchgereicht)[0], '/api/Door-Cam/latest.jpg?height=120&h=120&bbox=1&timestamp=1');
$k->props(['Zeitstempel' => false]);
$k->hook(['bild' => 'live', 'h' => '120', 'k' => $k->ReadAttributeString('HookSchluessel')]);
check('Zeitstempel aus: ohne timestamp', strpos(end(TestKachel::$durchgereicht)[0], 'timestamp'), false);
$k->props(['Zeitstempel' => true]);
$k->hook(['k' => $schluessel, 'bild' => 'review', 'id' => $ID]);
check('Review-Vorschau', end(TestKachel::$durchgereicht)[0], '/clips/review/thumb-Door-Cam-' . $ID . '.webp');
$k->hook(['k' => $schluessel, 'bild' => 'vorschau', 'id' => $EV]);
check('Objekt-Vorschau', end(TestKachel::$durchgereicht)[0], '/api/events/' . $EV . '/thumbnail.jpg');
$k->hook(['k' => $schluessel, 'bild' => 'ereignis', 'id' => $EV, 'h' => '1080']);
check('Ereignis-Schnappschuss', end(TestKachel::$durchgereicht)[0], '/api/events/' . $EV . '/snapshot.jpg?height=1080&h=1080');

// Keine fremden Pfade
$vorher = count(TestKachel::$durchgereicht);
foreach ([['bild' => 'review', 'id' => '../../api/config'], ['bild' => 'ereignis', 'id' => $EV . '/../../../api/config'],
    ['clip' => '../api/stats'], ['bild' => 'config'], ['pfad' => '/api/config'], []] as $get) {
    check('abgelehnt: ' . json_encode($get), $k->hook(['k' => $schluessel] + $get)['code'], 404);
}
check('abgelehnte Anfragen erreichen Frigate nicht', count(TestKachel::$durchgereicht), $vorher);

// Clip: einmal von Frigate holen, stückweise ausliefern (Symcon gab 1,7 MB leer aus; Frigate kennt kein Range)
foreach (glob(sys_get_temp_dir() . '/frigatehub_1_*.mp4') ?: [] as $f) { unlink($f); }
$mp4 = '';
for ($i = 0; strlen($mp4) < 1258291; $i++) { $mp4 .= sprintf('%08d', $i); }
$mp4 = substr($mp4, 0, 1258291);
TestKachel::$frigate['/api/events/' . $EV . '/clip.mp4'] = ['code' => 200, 'body' => $mp4, 'kopf' => ['content-type' => 'video/mp4']];
$vorher = count(TestKachel::$durchgereicht);
$a = $k->hook(['k' => $schluessel, 'clip' => $EV]);
check('Clip ohne Range: erstes Stück 206', [$a['code'], $a['kopf']['Content-Range'], $a['kopf']['Accept-Ranges'], $a['kopf']['Content-Type'], $a['inhalt'] === substr($mp4, 0, 524288)],
    [206, 'bytes 0-524287/1258291', 'bytes', 'video/mp4', true]);
check('Clip bei Frigate ohne Range, 90 s, direkt in die Datei', array_slice(end(TestKachel::$durchgereicht), 0), ['/api/events/' . $EV . '/clip.mp4', '', 90]);
$a = $k->hook(['k' => $schluessel, 'clip' => $EV], ['HTTP_RANGE' => 'bytes=524288-']);
check('Clip: zweites Stück', [$a['kopf']['Content-Range'], $a['inhalt'] === substr($mp4, 524288, 524288)], ['bytes 524288-1048575/1258291', true]);
$a = $k->hook(['k' => $schluessel, 'clip' => $EV], ['HTTP_RANGE' => 'bytes=1048576-']);
check('Clip: letztes Stück', [$a['kopf']['Content-Range'], $a['inhalt'] === substr($mp4, 1048576)], ['bytes 1048576-1258290/1258291', true]);
$a = $k->hook(['k' => $schluessel, 'clip' => $EV], ['HTTP_RANGE' => 'bytes=0-1']);
check('Clip: Safari-Probe 0-1', [$a['kopf']['Content-Range'], $a['inhalt']], ['bytes 0-1/1258291', '00']);
$a = $k->hook(['k' => $schluessel, 'clip' => $EV], ['HTTP_RANGE' => 'bytes=-8']);
check('Clip: letzte 8 Bytes', $a['inhalt'], substr($mp4, -8));
check('Clip: außerhalb → 416', $k->hook(['k' => $schluessel, 'clip' => $EV], ['HTTP_RANGE' => 'bytes=9999999-'])['code'], 416);
check('Clip nur einmal bei Frigate geholt', count(TestKachel::$durchgereicht) - $vorher, 1);
foreach (glob(sys_get_temp_dir() . '/frigatehub_1_*.mp4') ?: [] as $f) { touch($f, time() - 700); }
clearstatcache();   // PHP 8.2 (CI) hielt sonst die alte Dateizeit im Zwischenspeicher
$k->hook(['k' => $schluessel, 'clip' => $EV]);
check('alter Clip wird neu geholt', count(TestKachel::$durchgereicht) - $vorher, 2);
TestKachel::$frigate['/api/events/1793259000.1-weg/clip.mp4'] = ['code' => 404, 'body' => '', 'kopf' => []];
check('Clip fehlt bei Frigate → 404', $k->hook(['k' => $schluessel, 'clip' => '1793259000.1-weg'])['code'], 404);
check('Bereich: Unsinn → erstes Stück', FrigateHubTopics::bereich('bytes=abc', 100, 40), [0, 39]);
check('Bereich: rückwärts → ungültig', FrigateHubTopics::bereich('bytes=5-2', 100, 40), null);
check('Bereich: leere Datei', FrigateHubTopics::bereich('', 0, 40), null);
check('Bereich: Ende begrenzt', FrigateHubTopics::bereich('bytes=90-500', 100, 40), [90, 99]);
$k->hook(['k' => $schluessel, 'bild' => 'live']);
check('Bild: kein Range an Frigate', end(TestKachel::$durchgereicht)[1], '');
TestKachel::$frigate['/api/events/' . $EV . '/thumbnail.jpg'] = ['code' => 500, 'body' => 'kaputt', 'kopf' => []];
$a = $k->hook(['k' => $schluessel, 'bild' => 'vorschau', 'id' => $EV]);
check('Frigate-Fehler → 502 ohne Inhalt von Frigate', [$a['code'], strpos($a['inhalt'], 'kaputt')], [502, false]);
TestKachel::$frigate['/api/events/' . $EV . '/thumbnail.jpg'] = ['code' => 0, 'body' => '', 'kopf' => []];
check('Frigate nicht erreichbar → 502', $k->hook(['k' => $schluessel, 'bild' => 'vorschau', 'id' => $EV])['code'], 502);

/* ------------------------------------------------------------- Daten für die Kachel */

$k->gesendet = 0;
$k->ReceiveData(paket('frigate/Door-Cam/person', '2'));
$k->ReceiveData(paket('frigate/Door-Cam/car', '0'));
$k->ReceiveData(paket('frigate/Door-Cam/all', '2'));
check('Zähler: nur > 0, ohne „gesamt"', $k->daten()['zaehler'], [['name' => 'Personen', 'anzahl' => 2]]);
$k->ReceiveData(paket('frigate/Door-Cam/car', '1'));
check('Zähler: Einzahl bei 1', $k->daten()['zaehler'][1] ?? null, ['name' => 'Auto', 'anzahl' => 1]);
$k->ReceiveData(paket('frigate/Door-Cam/car', '0'));
$n = $k->gesendet;
$k->ReceiveData(paket('frigate/Door-Cam/person', '2'));
check('unveränderte Daten werden nicht erneut gesendet', $k->gesendet, $n);
$k->ReceiveData(paket('frigate/Door-Cam/person', '0'));
check('Zähler auf 0 verschwindet', $k->daten()['zaehler'], []);
check('Schalter unbekannt = null', $k->daten()['schalter'], ['detect' => null, 'recordings' => null, 'snapshots' => null]);
$k->ReceiveData(paket('frigate/Door-Cam/detect/state', 'ON'));
$k->ReceiveData(paket('frigate/Door-Cam/recordings/state', 'OFF'));
check('Schalter aus MQTT', $k->daten()['schalter'], ['detect' => true, 'recordings' => false, 'snapshots' => null]);
$k->ReceiveData(paket('frigate/Door-Cam/review_status', 'ALERT'));
check('Alarm in den Daten', [$k->daten()['alarm'], $k->daten()['erkennung']], [true, true]);

// Ereignisse aus MQTT
$k->ReceiveData(paket('frigate/reviews', (string)json_encode(['type' => 'new', 'before' => [], 'after' => ['end_time' => null] + $review])));
$ev = $k->daten()['ereignisse'];
check('Ereignis aus MQTT', [count($ev), $ev[0]['id'], $ev[0]['dauer'], $ev[0]['zeit']], [1, $ID, null, date(date('Ymd', 1793259219) === date('Ymd') ? 'H:i' : 'd.m. H:i', 1793259219)]);
$k->ReceiveData(paket('frigate/reviews', (string)json_encode(['type' => 'end', 'before' => [], 'after' => $review])));
check('Ende ersetzt den Eintrag', [count($k->daten()['ereignisse']), $k->daten()['ereignisse'][0]['dauer']], [1, 5]);
$fremd = $review;
$fremd['camera'] = 'Garten';
$fremd['id'] = '1793259999.1-zz';
$k->ReceiveData(paket('frigate/reviews', (string)json_encode(['type' => 'new', 'before' => [], 'after' => $fremd])));
check('fremde Kamera nicht in der Leiste', count($k->daten()['ereignisse']), 1);
$heute = $review;
$heute['id'] = sprintf('%d.5-heute1', time() - 60);
$heute['start_time'] = time() - 60;
$k->ReceiveData(paket('frigate/reviews', (string)json_encode(['type' => 'new', 'before' => [], 'after' => $heute])));
check('heute nur Uhrzeit', $k->daten()['ereignisse'][0]['zeit'], date('H:i', time() - 60));

// Leere Leiste füllt der Abgleich aus der API, eine volle nicht
$k2 = new TestKachel(2);
IPSTestState::$instances[2] = ['InstanceID' => 2, 'ConnectionID' => 0, 'InstanceStatus' => IS_ACTIVE, 'ModuleInfo' => ['ModuleID' => '{6BB54171-2F24-4653-9061-F2BC352A9D3B}']];
$k2->Create();
$k2->props(['Camera' => 'Door-Cam', 'ApiUrl' => 'http://127.0.0.1:5000']);
$k2->ApplyChanges();
TestKachel::$api = ['/api/config' => ['cameras' => ['Door-Cam' => ['enabled' => true]]], '/api/stats' => ['cameras' => ['Door-Cam' => ['camera_fps' => 5.0]]],
    '/api/Door-Cam/latest.jpg?height=720&h=720&timestamp=1' => $jpeg, '/api/review?cameras=Door-Cam&limit=8' => [$review, $fremd]];
$k2->ZustandAnfordern();
check('Abgleich füllt die Leiste (nur eigene Kamera)', array_column($k2->daten()['ereignisse'], 'id'), [$ID]);
TestKachel::$api['/api/review?cameras=Door-Cam&limit=8'] = [];
$k2->ZustandAnfordern();
check('volle Leiste bleibt', count($k2->daten()['ereignisse']), 1);

/* ------------------------------------------------------------- Livevideo (WebRTC über go2rtc) */

$k2s = $k2->ReadAttributeString('HookSchluessel');
check('ohne go2rtc-Stream: kein Video', $k2->daten()['video'], false);
check('ohne Stream: WebRTC 404', $k2->hook(['k' => $k2s, 'webrtc' => '1'])['code'], 404);
check('Formular: kein Stream erklärt', strpos((string)json_encode(json_decode($k2->GetConfigurationForm(), true), JSON_UNESCAPED_UNICODE), 'Kein Livevideo: Frigates go2rtc hat') !== false, true);
TestKachel::$api['/api/config'] = ['cameras' => ['Door-Cam' => ['enabled' => true, 'live' => ['streams' => ['Haupt' => 'tuer_haupt']]]]];
TestKachel::$api['/api/go2rtc/streams'] = ['tuer_haupt' => ['producers' => []], 'andere' => []];
$k2->ZustandAnfordern();
check('Stream aus live.streams erkannt', [$k2->ReadAttributeString('Livestream'), $k2->daten()['video']], ['tuer_haupt', true]);
check('Formular: Livevideo bereit', strpos((string)json_encode(json_decode($k2->GetConfigurationForm(), true), JSON_UNESCAPED_UNICODE), '✅ Livevideo über go2rtc-Stream „tuer_haupt') !== false, true);
TestKachel::$eingang = 'kein sdp';
check('WebRTC: Unsinn → 400', $k2->hook(['k' => $k2s, 'webrtc' => '1'])['code'], 400);
TestKachel::$eingang = 'v=0' . str_repeat('x', 40000);
check('WebRTC: zu groß → 400', $k2->hook(['k' => $k2s, 'webrtc' => '1'])['code'], 400);
check('ungültige Angebote erreichen go2rtc nicht', TestKachel::$webrtc, []);
TestKachel::$eingang = "v=0\r\no=- 42 2 IN IP4 127.0.0.1\r\n";
$a = $k2->hook(['k' => $k2s, 'webrtc' => '1']);
check('WebRTC: Angebot an den richtigen Stream', TestKachel::$webrtc, [['tuer_haupt', TestKachel::$eingang]]);
check('WebRTC: Antwort durchgereicht', [$a['code'], $a['kopf']['Content-Type'], $a['inhalt']], [200, 'application/sdp', TestKachel::$webrtcAntwort['body']]);
check('WebRTC ohne Schlüssel: 403', $k2->hook(['webrtc' => '1'])['code'], 403);
TestKachel::$webrtcAntwort = ['code' => 404, 'body' => 'stream not found'];
check('go2rtc-Fehler → 502', $k2->hook(['k' => $k2s, 'webrtc' => '1'])['code'], 502);
TestKachel::$webrtcAntwort = ['code' => 200, 'body' => '<html>Login</html>'];
check('keine SDP-Antwort → 502', $k2->hook(['k' => $k2s, 'webrtc' => '1'])['code'], 502);
$k2->props(['KachelVideo' => false]);
$k2->ApplyChanges();
check('Video ausgeschaltet', [$k2->daten()['video'], $k2->hook(['k' => $k2s, 'webrtc' => '1'])['code']], [false, 404]);
TestKachel::$api['/api/go2rtc/streams'] = [];
$k2->props(['KachelVideo' => true]);
$k2->ZustandAnfordern();
check('Stream verschwunden → kein Video', $k2->daten()['video'], false);

/* ------------------------------------------------------------- Eigenständige Seite (IPSView) */

$ks = $k->ReadAttributeString('HookSchluessel');
check('Seite ohne Schlüssel: 403', $k->hook(['seite' => '1'])['code'], 403);
check('Daten ohne Schlüssel: 403', $k->hook(['daten' => '1'])['code'], 403);
check('Schalten ohne Schlüssel: 403', $k->hook(['schalten' => 'Schalter_detect', 'wert' => '0'], ['REQUEST_METHOD' => 'POST'])['code'], 403);
$seite = $k->hook(['seite' => '1', 'k' => $ks]);
check('Seite: 200 HTML ohne Zwischenspeicher', [$seite['code'], $seite['kopf']['Content-Type'], $seite['kopf']['Cache-Control']],
    [200, 'text/html; charset=utf-8', 'no-store']);
check('Seite: Kachel-HTML mit Startdaten und Abfrage', [strpos($seite['inhalt'], '<div class="bild" id="bild">') !== false,
    strpos($seite['inhalt'], 'handleMessage(seiteStand)') !== false, strpos($seite['inhalt'], 'function requestAction(') !== false,
    strpos($seite['inhalt'], 'setInterval(') !== false], [true, true, true, true]);
// Startdaten müssen zeichengleich mit ?daten=1 sein, sonst zeichnet die Seite nach 5 s grundlos neu
preg_match('/var seiteStand=("(?:[^"\\\\]|\\\\.)*");/', $seite['inhalt'], $m);
check('Seite: Startdaten = Abfragedaten', json_decode($m[1] ?? '""'), $k->hook(['daten' => '1', 'k' => $ks])['inhalt']);
$d = json_decode($k->hook(['daten' => '1', 'k' => $ks])['inhalt'], true);
check('Seiten-Daten: eigen, Name, ohne Freigabe nicht bedienbar', [$d['eigen'], $d['name'] !== '', $d['bedienung'], $d['k']], [true, true, false, $ks]);
check('Kachel-Daten: nicht eigen, bedienbar', [$k->daten()['eigen'], $k->daten()['name'], $k->daten()['bedienung']], [false, '', true]);
IPSTestState::$sentPackets = [];
$a = $k->hook(['schalten' => 'Schalter_detect', 'wert' => '0', 'k' => $ks], ['REQUEST_METHOD' => 'POST']);
check('Schalten ohne Freigabe: 403, nichts gesendet', [$a['code'], json_decode($a['inhalt'], true)['ok'], count(IPSTestState::$sentPackets)], [403, false, 0]);
$k->props(['SeiteBedienung' => true]);
check('mit Freigabe: Daten bedienbar', json_decode($k->hook(['daten' => '1', 'k' => $ks])['inhalt'], true)['bedienung'], true);
check('Schalten per GET: 405', $k->hook(['schalten' => 'Schalter_detect', 'wert' => '0', 'k' => $ks], ['REQUEST_METHOD' => 'GET'])['code'], 405);
check('fremder Schalter: 400', $k->hook(['schalten' => 'Schalter_motion', 'wert' => '0', 'k' => $ks], ['REQUEST_METHOD' => 'POST'])['code'], 400);
check('Schalter ohne Variable: 400', $k->hook(['schalten' => 'Schalter_snapshots', 'wert' => '1', 'k' => $ks], ['REQUEST_METHOD' => 'POST'])['code'], 400);
check('ungültiger Wert: 400', $k->hook(['schalten' => 'Schalter_detect', 'wert' => 'true', 'k' => $ks], ['REQUEST_METHOD' => 'POST'])['code'], 400);
check('nichts gesendet', count(IPSTestState::$sentPackets), 0);
$a = $k->hook(['schalten' => 'Schalter_detect', 'wert' => '0', 'k' => $ks], ['REQUEST_METHOD' => 'POST']);
check('ohne MQTT-Instanz: 502 statt scheinbarem Erfolg', [$a['code'], count(IPSTestState::$sentPackets)], [502, 0]);
IPSTestState::$instances[95] = ['InstanceID' => 95, 'ConnectionID' => 0, 'InstanceStatus' => IS_ACTIVE, 'ModuleInfo' => ['ModuleID' => '{C6D2AEB3-6E1F-4B2E-8E69-3A1A00246850}']];
IPSTestState::$instances[1]['ConnectionID'] = 95;
$a = $k->hook(['schalten' => 'Schalter_detect', 'wert' => '0', 'k' => $ks], ['REQUEST_METHOD' => 'POST']);
IPSTestState::$instances[1]['ConnectionID'] = 0;
$p = IPSTestState::$sentPackets[0] ?? [];
check('Schalten: 200 und MQTT detect/set OFF', [$a['code'], $p['Topic'] ?? '', $p['Payload'] ?? ''], [200, 'frigate/Door-Cam/detect/set', 'OFF']);
check('Variable folgt erst Frigates Bestätigung', $k->GetValue('Schalter_detect'), true);
$k->props(['SeiteBedienung' => false]);
check('Formular: IPSView-Knopf statt Schlüssel', [strpos((string)$k->GetConfigurationForm(), 'FRIG_SeiteAdresse') !== false,
    strpos($k->SeiteAdresse(), '/hook/frigatehub1?seite=1&k=' . $ks) !== false], [true, true]);

// Die Konsole öffnet Ausgaben mit http:// als Link, wenn „link“ fehlt: Die Adresse mit <Symcon-IP> erschien nie (Forum 29.12.2026)
$knopf = function (string $datei, string $aufruf): bool {
    return preg_match('/' . preg_quote($aufruf, '/') . "', 'link' => false\\]/", (string)file_get_contents(__DIR__ . '/../' . $datei)) === 1;
};
check('Knopf „Adresse für IPSView“ zeigt an statt zu öffnen (Kamera, Server)', [$knopf('FrigateHubKamera/module.php', 'echo FRIG_SeiteAdresse($id);'),
    $knopf('FrigateHubServer/module.php', 'echo FRIGS_SeiteAdresse($id);')], [true, true]);

/* ------------------------------------------------------------- Archiv, Zeitraum, Aktionen */

check('Tag gültig', FrigateHubTopics::tagBeginn('2026-10-29'), mktime(0, 0, 0, 10, 29, 2026));
check('Tag ungültig', [FrigateHubTopics::tagBeginn('2026-02-30'), FrigateHubTopics::tagBeginn('29.10.2026'), FrigateHubTopics::tagBeginn("2026-10-29\n")], [null, null, null]);
$t = time() - 3600;
$hik = array_merge(['vorbelegung 1', 'Vorbelegung 2', 'back to origin', 'call patrol 1', 'day mode', 'night mode', 'one-touch patrol', 'day/night auto mode',
    'alarm light on', 'alarm light off', 'set manual limits', 'save manual limits', 'remote reboot', 'call osd menu', 'Einfahrt', 'Tor_links'], array_map(fn ($i) => 'preset ' . $i, range(3, 300)));
check('PTZ-Positionen: Hikvision-Platzhalter und Sonderfunktionen weg', FrigateHubTopics::ptzPositionen($hik), ['vorbelegung 1', 'Vorbelegung 2', 'Einfahrt', 'Tor_links']);
check('PTZ-Positionen: höchstens 64, keine Doppelten', [count(FrigateHubTopics::ptzPositionen(array_map(fn ($i) => 'Platz ' . $i, range(1, 100)))), FrigateHubTopics::ptzPositionen(['A', 'A', 7])], [64, ['A']]);
check('PTZ relativ: gültig', array_map([FrigateHubTopics::class, 'ptzRelativ'], ['move_relative_0.5_-0.25', 'move_relative_-1_1_0.3', 'move_relative_0_0_-0.05']), [true, true, true]);
check('PTZ relativ: ungültig', array_map([FrigateHubTopics::class, 'ptzRelativ'], ['move_relative_1.5_0', 'move_relative_0_0_0_0', 'move_relative_a_b', 'move_relative_0.5', 'move_relative_0_0;x', 'move_relative_-1.0001_0']), [false, false, false, false, false, false]);
check('Zeitraum gültig', FrigateHubTopics::zeitraum($t . '-' . ($t + 60), 3600), [$t, $t + 60]);
check('Zeitraum zu lang / verkehrt / Zukunft / Müll', [FrigateHubTopics::zeitraum($t . '-' . ($t + 3601), 3600), FrigateHubTopics::zeitraum(($t + 5) . '-' . $t, 3600),
    FrigateHubTopics::zeitraum((time() + 100) . '-' . (time() + 160), 3600), FrigateHubTopics::zeitraum('1-2;rm', 3600)], [null, null, null, null]);
// echte Antwort /api/review/summary (gekürzt, live 29.10.2026)
check('Archivtage', FrigateHubTopics::archivTage(['last24Hours' => ['total_alert' => 11], '2026-10-28' => ['total_alert' => 5, 'total_detection' => 1, 'reviewed_alert' => 2, 'reviewed_detection' => 0],
    '2026-10-29' => ['day' => '2026-10-29', 'total_alert' => 6, 'total_detection' => 0, 'reviewed_alert' => 0, 'reviewed_detection' => 0]]),
    [['tag' => '2026-10-29', 'alarme' => 6, 'erkennungen' => 0, 'offen' => 6], ['tag' => '2026-10-28', 'alarme' => 5, 'erkennungen' => 1, 'offen' => 4]]);

$ks = $k->ReadAttributeString('HookSchluessel');
$tag = mktime(0, 0, 0, 10, 28, 2026);
TestKachel::$api['/api/review?cameras=Door-Cam&after=' . $tag . '&before=' . ($tag + 86400) . '&limit=500'] = [$review, ['id' => 'kaputt']];
TestKachel::$api['/api/review/summary?cameras=Door-Cam'] = ['2026-10-28' => ['total_alert' => 1]];
$a = $k->hook(['archiv' => '1', 'tag' => '2026-10-28', 'k' => $ks]);
$d = json_decode($a['inhalt'], true);
check('Archiv: Tag, ein gültiger Eintrag mit Zeit, Tage', [$a['code'], $d['tag'], count($d['eintraege']), $d['eintraege'][0]['zeit'] ?? null, $d['tage'][0]['tag'] ?? null],
    [200, '2026-10-28', 1, date(date('Ymd', 1793259219) === date('Ymd') ? 'H:i' : 'd.m. H:i', 1793259219), '2026-10-28']);
check('Archiv ohne Schlüssel: 403', $k->hook(['archiv' => '1', 'tag' => '2026-10-28'])['code'], 403);
check('Archiv: Frigate nicht erreichbar → 502', $k->hook(['archiv' => '1', 'tag' => '2026-10-27', 'k' => $ks])['code'], 502);

$z = (time() - 600) . '-' . (time() - 540);
[$zs, $ze] = explode('-', $z);
TestKachel::$frigate['/api/Door-Cam/start/' . $zs . '/end/' . $ze . '/clip.mp4'] = ['code' => 200, 'body' => str_repeat('z', 1000), 'kopf' => []];
$a = $k->hook(['zeitraum' => $z, 'k' => $ks]);
check('Zeitraum-Clip: 206 aus Frigates start/end-Pfad', [$a['code'], strlen($a['inhalt'])], [206, 1000]);
TestKachel::$durchgereicht = [];
check('Zeitraum ungültig: 404, nichts abgerufen', [$k->hook(['zeitraum' => '1-99999999999', 'k' => $ks])['code'], TestKachel::$durchgereicht], [404, []]);
TestKachel::$frigate['/api/Door-Cam/start/' . ($zs - 5) . '/end/' . $ze . '/clip.mp4'] = ['code' => 400, 'body' => '{"success":false,"message":"No recordings found for the specified time range"}', 'kopf' => []];
$a = $k->hook(['zeitraum' => ($zs - 5) . '-' . $ze, 'k' => $ks]);
check('keine Aufnahme im Zeitraum: 404 mit Frigates Grund', [$a['code'], strpos($a['inhalt'], 'No recordings found') !== false], [404, true]);

TestKachel::$api['/api/events/' . $EV] = ['id' => $EV, 'retain_indefinitely' => true, 'sub_label' => ['Dietmar', 0.9], 'data' => ['description' => 'Jemand klingelt.']];
check('Info: Favorit, Name, Beschreibung', json_decode($k->hook(['info' => $EV, 'k' => $ks])['inhalt'], true), ['favorit' => true, 'beschreibung' => 'Jemand klingelt.', 'name' => 'Dietmar']);
check('Info: kaputte ID 404', $k->hook(['info' => '../x', 'k' => $ks])['code'], 404);

TestKachel::$geschrieben = [];
// Frigate liefert nach dem POST den Eintrag als angesehen (der Abgleich danach liest das zurück)
TestKachel::$api['/api/review?cameras=Door-Cam&limit=8'] = [['has_been_reviewed' => true] + $review];
$k->RequestAction('Kachel_Gesehen', $ID);
check('gesehen: POST /api/reviews/viewed', TestKachel::$geschrieben, [['POST', '/api/reviews/viewed', ['ids' => [$ID]]]]);
check('gesehen: Eintrag markiert', array_values(array_filter($k->daten()['ereignisse'], fn ($e) => $e['id'] === $ID))[0]['gesehen'] ?? null, true);
$k->RequestAction('Kachel_Favorit', $EV . ':1');
$k->RequestAction('Kachel_Favorit', $EV . ':0');
check('Favorit: POST und DELETE retain', array_map(fn ($g) => $g[0] . ' ' . $g[1], array_slice(TestKachel::$geschrieben, 1)),
    ['POST /api/events/' . $EV . '/retain', 'DELETE /api/events/' . $EV . '/retain']);
check('Favorit: Rückmeldung an die Kachel', strpos($k->daten()['meldung']['text'] ?? '', '☆') === 0, true);
$k->RequestAction('Kachel_Export', $z);
check('Export: Pfad und Name', [TestKachel::$geschrieben[3][1] ?? null, strpos(TestKachel::$geschrieben[3][2]['name'] ?? '', date('d.m.Y', (int)$zs)) !== false],
    ['/api/export/Door-Cam/start/' . $zs . '/end/' . $ze, true]);
TestKachel::$schreibAntwort = ['code' => 400, 'body' => '{"success":false,"message":"No recordings found"}'];
$fehlerText = '';
try { $k->RequestAction('Kachel_Export', $z); } catch (Throwable $ex) { $fehlerText = $ex->getMessage(); }
check('Export abgelehnt: Fehler mit Grund, auch in der Kachel', [strpos($fehlerText, 'No recordings found') !== false, strpos($k->daten()['meldung']['text'] ?? '', '⛔') === 0], [true, true]);
TestKachel::$schreibAntwort = ['code' => 200, 'body' => '{"success":true}'];
foreach (['Kachel_Gesehen' => '../x', 'Kachel_Favorit' => $EV . ':2', 'Kachel_Export' => '1-2', 'Kachel_PTZ' => 'rm -rf'] as $aktion => $schlecht) {
    $geworfen = false;
    try { $k->RequestAction($aktion, $schlecht); } catch (Throwable $ex) { $geworfen = true; }
    check('ungültig abgewiesen: ' . $aktion, $geworfen, true);
}
IPSTestState::$sentPackets = [];
IPSTestState::$instances[96] = ['InstanceID' => 96, 'ConnectionID' => 0, 'InstanceStatus' => IS_ACTIVE, 'ModuleInfo' => ['ModuleID' => '{C6D2AEB3-6E1F-4B2E-8E69-3A1A00246850}']];
IPSTestState::$instances[1]['ConnectionID'] = 96;
$k->WriteAttributeString('Ptz', '{"features":["pt"],"presets":["Einfahrt"]}');
$geworfen = false;
try { $k->RequestAction('Kachel_PTZ', 'preset_remote reboot'); } catch (Throwable $ex) { $geworfen = true; }
check('PTZ: nur gemerkte Positionen, keine Sonderfunktion', [$geworfen, count(IPSTestState::$sentPackets)], [true, 0]);
$k->RequestAction('Kachel_PTZ', 'MOVE_LEFT');
$k->RequestAction('Kachel_PTZ', 'preset_Einfahrt');
$k->RequestAction('Kachel_PTZ', 'move_relative_0.5_-0.2_0.3');
$k->RequestAction('Zahl_motion_threshold', 999);
check('PTZ und Schwelle per MQTT (Schwelle begrenzt)', array_map(fn ($p) => $p['Topic'] . '=' . $p['Payload'], IPSTestState::$sentPackets),
    ['frigate/Door-Cam/ptz=MOVE_LEFT', 'frigate/Door-Cam/ptz=preset_Einfahrt', 'frigate/Door-Cam/ptz=move_relative_0.5_-0.2_0.3', 'frigate/Door-Cam/motion_threshold/set=255']);
// Seite: Aktion nur mit Freigabe, dann wie in der Kachel
IPSTestState::$sentPackets = [];
check('Seite: PTZ ohne Freigabe 403', $k->hook(['schalten' => 'Kachel_PTZ', 'wert' => 'STOP', 'k' => $ks], ['REQUEST_METHOD' => 'POST'])['code'], 403);
$k->props(['SeiteBedienung' => true]);
check('Seite: PTZ mit Freigabe', [$k->hook(['schalten' => 'Kachel_PTZ', 'wert' => 'STOP', 'k' => $ks], ['REQUEST_METHOD' => 'POST'])['code'], IPSTestState::$sentPackets[0]['Payload'] ?? null], [200, 'STOP']);
check('Seite: ungültige Aktion → Fehler, nichts gesendet', [$k->hook(['schalten' => 'Kachel_PTZ', 'wert' => 'BOOM', 'k' => $ks], ['REQUEST_METHOD' => 'POST'])['code'], count(IPSTestState::$sentPackets)], [502, 1]);
$k->props(['SeiteBedienung' => false]);
IPSTestState::$instances[1]['ConnectionID'] = 0;

// Warnmarken
$k->ReceiveData(paket('frigate/Door-Cam/recordings/state', 'OFF'));
check('Warnmarke Aufnahme aus', in_array('Aufnahme aus', $k->daten()['warnungen'], true), true);
$k->ReceiveData(paket('frigate/Door-Cam/recordings/state', 'ON'));
check('Warnmarke weg', in_array('Aufnahme aus', $k->daten()['warnungen'], true), false);

/* ------------------------------------------------------------- 🪟 Formular: Aufbau (SUITE.md 3a) */

$panels = function () use ($k): array {
    $out = [];
    foreach (json_decode((string)$k->GetConfigurationForm(), true)['elements'] as $e) {
        if (($e['type'] ?? '') === 'ExpansionPanel') {
            $out[] = ['c' => trim((string)preg_replace('/^[^\p{L}\p{N}]+/u', '', (string)$e['caption'])), 'auf' => $e['expanded'] ?? null, 'sichtbar' => $e['visible'] ?? true, 'e' => $e];
        }
    }
    return $out;
};
$fachNamen = ['Frigate-Kamera', 'Schnappschuss', 'Push und Meldungen', 'Kachel und IPSView', 'OpenHomeAlarm (optional)', 'Zonen', 'Empfangene Nachrichten'];
$nur = fn (array $ps) => array_values(array_filter(array_column($ps, 'c'), fn ($c) => in_array($c, $fachNamen, true) || strpos($c, 'Formular: Aufbau') === 0));
check('Standard: Fachpanels in Standardreihenfolge, Aufbau danach', $nur($panels()), array_merge($fachNamen, ['Formular: Aufbau']));
$ps = $panels();
$idx = array_flip(array_column($ps, 'c'));
check('Aufbau-Panel zugeklappt, vor Forum/Über dieses Modul', [$ps[$idx['Formular: Aufbau'] ?? -1]['auf'] ?? null, ($idx['Formular: Aufbau'] ?? 999) < ($idx['Über dieses Modul'] ?? 999)], [false, true]);
$k->props(['FormLayout' => json_encode([
    ['Key' => 'zonen', 'Pos' => 1, 'Opened' => true],
    ['Key' => 'kamera', 'Pos' => 5, 'Closed' => true],
    ['Key' => 'nachrichten', 'Pos' => 2, 'Hidden' => true, 'Opened' => true],
    ['Key' => 'gibtsnicht', 'Pos' => 1, 'Hidden' => true],
])]);
$ps = $panels();
// Ohne Eintrag gilt die Standardposition (Schnappschuss 2 …); bei gleicher Zahl die Standardreihenfolge
check('Reihenfolge nach Position, gleiche Zahl stabil', $nur($ps), ['Zonen', 'Schnappschuss', 'Empfangene Nachrichten', 'Frigate-Kamera', 'Push und Meldungen', 'Kachel und IPSView', 'OpenHomeAlarm (optional)', 'Formular: Aufbau (1 ausgeblendet)']);
$c = array_column($ps, null, 'c');
check('Aufgeklappt / Zugeklappt', [$c['Zonen']['auf'] ?? null, $c['Frigate-Kamera']['auf'] ?? null], [true, false]);
check('Ausgeblendet = visible:false, Felder bleiben, Vorrang vor Aufgeklappt', [$c['Empfangene Nachrichten']['sichtbar'] ?? null, count($c['Empfangene Nachrichten']['e']['items'] ?? []) > 0, $c['Empfangene Nachrichten']['auf'] ?? null], [false, true, false]);
$liste = null;
foreach ($c['Formular: Aufbau (1 ausgeblendet)']['e']['items'] ?? [] as $it) { if (($it['name'] ?? '') === 'FormLayout') { $liste = $it; } }
check('Liste: alle Fachpanels, unbekannter Schlüssel fällt weg, Schlüssel gespeichert', [count($liste['values'] ?? []), in_array('gibtsnicht', array_column($liste['values'] ?? [], 'Key'), true),
    array_values(array_filter($liste['columns'] ?? [], fn ($s) => $s['name'] === 'Key'))[0]['save'] ?? null], [14, false, true]);
check('Panel „In Frigate einstellen" steht in der Liste wie jedes Fachpanel', in_array('⚙️  In Frigate einstellen', array_column($liste['values'] ?? [], 'Panel'), true), true);
check('Hinweiszeile nennt den ausgeblendeten Bereich', strpos($c['Formular: Aufbau (1 ausgeblendet)']['e']['items'][0]['caption'] ?? '', 'Ausgeblendet: Empfangene Nachrichten') !== false, true);
$k->formFieldUpdates = [];
$text = $k->ResetFormLayout();
$r = end($k->formFieldUpdates);
$werte = json_decode((string)$r[2], true);
check('Zurücksetzen: Liste auf Standard im offenen Formular, Hinweis zum Übernehmen', [$r[0], $r[1], array_column($werte, 'Pos'), array_sum(array_map(fn ($w) => (int)$w['Opened'] + (int)$w['Closed'] + (int)$w['Hidden'], $werte)), strpos($text, 'Übernehmen') !== false],
    ['FormLayout', 'values', [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14], 0, true]);
check('Zurücksetzen speichert nicht selbst', json_decode((string)$k->ReadPropertyString('FormLayout'), true)[0]['Key'] ?? null, 'zonen');
check('Neu-Panel kennt 0.14.0', strpos((string)file_get_contents(__DIR__ . '/../libs/FrigateHubFormular.php'), "'0.14.0' =>") !== false, true);
$k->props(['FormLayout' => '[]']);

/* ------------------------------------------------------------- Aufräumen beim Löschen */

// Der Stand protokolliert IPS_SetProperty nur: zuletzt gesetzte Hook-Liste übernehmen
$hookListe = function (): array {
    foreach (array_reverse(IPSTestState::$setProperties) as $p) {
        if ($p[0] === 90 && $p[1] === 'Hooks') {
            IPSTestState::$instances[90]['Properties']['Hooks'] = $p[2];
            break;
        }
    }
    IPSTestState::$setProperties = [];
    return array_column(json_decode((string)IPSTestState::$instances[90]['Properties']['Hooks'], true), 'Hook');
};
$k->ApplyChanges();
$hookListe();
$clip = sys_get_temp_dir() . '/frigatehub_1_test.mp4';
file_put_contents($clip, 'x');
$k->Destroy();
check('Destroy beim Beenden (Instanz existiert): Hook bleibt', in_array('/hook/frigatehub1', $hookListe(), true), true);
IPSTestState::$runlevel = 10101;
$gesichert = IPSTestState::$instances[1];
unset(IPSTestState::$instances[1]);
$k->Destroy();
check('Destroy während Start/Stopp: Hook bleibt', in_array('/hook/frigatehub1', $hookListe(), true), true);
IPSTestState::$runlevel = KR_READY;
$k->Destroy();
check('Destroy nach Löschen: eigener Hook weg, fremder bleibt, Clip weg', [in_array('/hook/frigatehub1', $hookListe(), true), in_array('/hook/anderes', $hookListe(), true), is_file($clip)], [false, true, false]);
IPSTestState::$instances[1] = $gesichert;
$k->ApplyChanges();
check('wieder angelegt: Hook wieder da', in_array('/hook/frigatehub1', $hookListe(), true), true);

/* ------------------------------------------------------------- Schlüssel, Kachel, Formular */

$text = $k->KachelSchluesselErneuern();
check('neuer Schlüssel', [strpos($text, '✅') === 0, $k->ReadAttributeString('HookSchluessel') !== $schluessel], [true, true]);
check('alter Schlüssel gilt nicht mehr', $k->hook(['k' => $schluessel, 'bild' => 'live'])['code'], 403);
check('Kachel bekommt neuen Schlüssel', $k->daten()['k'], $k->ReadAttributeString('HookSchluessel'));
$kachel = $k->GetVisualizationTile();
check('Kachel: HTML mit Startdaten', [strpos($kachel, '<div class="bild" id="bild">') !== false, strpos($kachel, '<script>handleMessage({') !== false], [true, true]);
$form = json_encode(json_decode($k->GetConfigurationForm(), true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
check('Formular: Kachel-Panel mit Hook', strpos($form, 'Die Bilder laufen über den WebHook /hook/frigatehub1') !== false, true);
check('Formular: kein Schlüssel im Formular', strpos($form, $k->ReadAttributeString('HookSchluessel')), false);

// Symcon-Start: Hook erst bei KR_READY
IPSTestState::$runlevel = 10101;
IPSTestState::$setProperties = [];
$k3 = new TestKachel(3);
IPSTestState::$instances[3] = ['InstanceID' => 3, 'ConnectionID' => 0, 'InstanceStatus' => IS_ACTIVE, 'ModuleInfo' => ['ModuleID' => '{6BB54171-2F24-4653-9061-F2BC352A9D3B}']];
$k3->Create();
$k3->ApplyChanges();
check('beim Start: Hook wartet', [IPSTestState::$setProperties, isset(IPSTestState::$registeredMessages[0][IPS_KERNELMESSAGE])], [[], true]);
IPSTestState::$runlevel = KR_READY;
$k3->MessageSink(0, 0, IPS_KERNELMESSAGE, [KR_READY]);
check('KR_READY: Hook eingetragen', count(IPSTestState::$setProperties), 1);

foreach (glob(sys_get_temp_dir() . '/frigatehub_*.mp4') ?: [] as $f) { unlink($f); }

// Uhrzeit und Archiv oben rechts in der Kopfzeile, nicht klein im Bild (Wunsch Dietmar 03.11.2026)
$html = (string)file_get_contents(__DIR__ . '/../FrigateHubKamera/module.html');
preg_match('#<div class="rechts">(.*?)</div>#s', $html, $rechts);
check('Kopfzeile rechts: Uhrzeit und Archiv', [strpos($rechts[1] ?? '', 'id="zeit"') !== false, strpos($rechts[1] ?? '', 'id="archiv"') !== false], [true, true]);
preg_match('#<div class="bild" id="bild">(.*?)\n        </div>#s', $html, $bild);
check('keine LIVE-Marke und kein „online"-Chip mehr (doppelte Anzeige verwirrte)', [strpos($html, 'class="marke"'), strpos($html, "chip('online'")], [false, false]);
check('Datum und Uhrzeit, bei Video mit „Live" und mitlaufend', [strpos($html, "zeitZeigen('Live', new Date())") !== false, strpos($html, 'd.getFullYear()') !== false], [true, true]);
check('Uhrzeit nicht mehr im Livebild', isset($bild[1]) && strpos($bild[1], 'id="zeit"') === false, true);

// Englisch: jeder T('…')-Text der Kachel steht in KACHEL_TEXTE (sonst bliebe er englisch) und hat eine deutsche Fassung;
// keine deutschen Texte mehr im Kachel-Skript und -Gerüst (Kommentare und CSS ausgenommen). Muster RoboHub test-englisch.inc.php.
$enDe = json_decode((string)file_get_contents(__DIR__ . '/../libs/locale.json'), true)['translations']['de'] ?? [];
$enKachel = (new ReflectionClassConstant('FrigateHubKamera', 'KACHEL_TEXTE'))->getValue();
preg_match_all("/\\bT\\('((?:[^'\\\\]|\\\\.)*)'/u", $html, $enT);
preg_match_all("/\\bT\\(([^()]*\\?[^()]*)\\)/u", $html, $enTernaer);
foreach ($enTernaer[1] as $enAusdruck) {
    preg_match_all("/'([^']*)'/", $enAusdruck, $enTeile);
    $enT[1] = array_merge($enT[1], $enTeile[1]);
}
$enAlle = array_unique($enT[1]);
$enOhne = array_values(array_filter($enAlle, fn ($s) => !in_array($s, $enKachel, true) || !isset($enDe[$s])));
check('Kachel: jeder T()-Text in KACHEL_TEXTE und locale.json (' . count($enAlle) . ')', [count($enAlle) >= 30, $enOhne], [true, []]);
check('Kachel: jeder KACHEL_TEXTE-Eintrag hat eine deutsche Fassung', array_values(array_filter($enKachel, fn ($s) => !isset($enDe[$s]))), []);
$enSkript = preg_replace(['~<style>.*?</style>~s', '~^\s*//.*$~m', '~/\*.*?\*/~s', '~ // .*$~m'], '', $html);
preg_match_all("/'[^'\\n]*([äöüÄÖÜß]|\\b(Uhr|nicht|kein|keine|Aufnahme|Ereignis|Ereignisse|Archiv|Bild|Lade|Livebild|Ton)\\b)[^'\\n]*'|>[^<]*[äöüÄÖÜß][^<]*</u", $enSkript, $enReste);
check('Kachel: keine deutschen Texte im Skript und im HTML-Gerüst', $enReste[0], []);
$enDaten = $k->daten()['texte'] ?? [];
check('Kachel-Daten: Übersetzungstabelle dabei, Sprache deutsch', [count($enDaten) === count($enKachel), $enDaten['language code: en'] ?? null, $enDaten['📅 Archive'] ?? null],
    [true, getenv('FRIGATEHUB_SPRACHE') === 'en' ? 'language code: en' : 'de', getenv('FRIGATEHUB_SPRACHE') === 'en' ? '📅 Archive' : '📅 Archiv']);


/* =================================================================== Zeitleiste der Übersichtskachel (0.24.0) */

$Z = 'FrigateHubZeitleiste';
$j = 1800000000;
check('Fenster: gültig', $Z::fenster(($j - 3600) . '-' . $j, $j), [$j - 3600, $j]);
check('Fenster: zu lang, verkehrt, Zukunft', [$Z::fenster(($j - 100000) . '-' . $j, $j), $Z::fenster($j . '-' . ($j - 5), $j), $Z::fenster(($j + 10) . '-' . ($j + 20), $j)], [null, null, null]);
check('Fenster: Ende höchstens 60 s nach jetzt', $Z::fenster(($j - 60) . '-' . ($j + 3600), $j), [$j - 60, $j + 60]);
check('Fenster: Unsinn', $Z::fenster('1-2;x', $j), null);
$stuecke = [['start_time' => 100.2, 'end_time' => 110.1], ['start_time' => 110.5, 'end_time' => 120.0], ['start_time' => 150, 'end_time' => 160], ['start_time' => 300, 'duration' => 10], ['kaputt' => 1]];
check('Abdeckung: kleine Lücken zusammen, große getrennt, Dauer statt Ende', $Z::abdeckung($stuecke, 0, 1000), [[100, 120], [150, 160], [300, 310]]);
check('Abdeckung: am Fenster abgeschnitten', $Z::abdeckung($stuecke, 105, 155), [[105, 120], [150, 155]]);
$rev = [
    ['id' => '1800000000.1-abc', 'start_time' => 1799999000.5, 'end_time' => 1799999030.2, 'severity' => 'alert', 'data' => ['objects' => ['person'], 'zones' => ['Weg']]],
    ['id' => '1799990000.1-def', 'start_time' => 1799990000, 'end_time' => null, 'severity' => 'detection', 'data' => ['objects' => ['car']]],
    ['id' => 'kaputt', 'start_time' => 1],
];
$ev = $Z::ereignisse($rev, $j - 20000, $j);
check('Ereignisse: sortiert, Alarm erkannt, laufend ohne Ende, Zonen', [count($ev), $ev[0]['s'], $ev[0]['e'], $ev[0]['a'], $ev[1]['a'], $ev[1]['e'], $ev[1]['z']], [2, 1799990000, null, false, true, 1799999031, ['Weg']]);
check('Ereignisse: Text mit Objekt', strpos($ev[1]['t'], 'Person') !== false, true);
check('Ereignisse: beendetes außerhalb fällt weg, laufendes bleibt', array_column($Z::ereignisse($rev, $j - 500, $j), 'id'), ['1799990000.1-def']);

$jetzt = time();
$von = $jetzt - 3600;
TestKachel::$api['/api/Door-Cam/recordings?after=' . $von . '&before=' . $jetzt] = [['start_time' => $von + 10, 'end_time' => $von + 20], ['start_time' => $von + 21, 'end_time' => $von + 30]];
TestKachel::$api['/api/review?cameras=Door-Cam&after=' . $von . '&before=' . $jetzt . '&limit=1000'] = [['id' => ($von + 100) . '.5-xyz', 'start_time' => $von + 100, 'end_time' => $von + 110, 'severity' => 'alert', 'data' => ['objects' => ['person']]]];
$a = $k->hook(['k' => $k->ReadAttributeString('HookSchluessel'), 'zeitleiste' => $von . '-' . $jetzt]);
$z = json_decode($a['inhalt'], true);
check('Hook Zeitleiste: Aufnahme und Ereignis', [$a['code'], $z['aufnahme'], count($z['ereignisse']), $z['ereignisse'][0]['a'] ?? null], [200, [[$von + 10, $von + 30]], 1, true]);
check('Hook Zeitleiste: falsches Fenster 404', $k->hook(['k' => $k->ReadAttributeString('HookSchluessel'), 'zeitleiste' => 'x'])['code'], 404);
check('Hook Zeitleiste: ohne Schlüssel 403', $k->hook(['zeitleiste' => $von . '-' . $jetzt])['code'], 403);
$zg = json_decode($k->KachelZugang(), true);
check('KachelZugang: Hook, Schlüssel, Fähigkeiten', [$zg['hook'], $zg['k'] === $k->ReadAttributeString('HookSchluessel'), array_keys($zg)], ['/hook/frigatehub1', true, ['hook', 'k', 'api', 'video', 'ptz']]);
$k->WriteAttributeString('Ptz', '{"features":["pt","zoom"],"presets":["Einfahrt"]}');
check('KachelZugang: PTZ-Fähigkeiten für die Übersichtskachel', json_decode($k->KachelZugang(), true)['ptz'], ['features' => ['pt', 'zoom'], 'presets' => ['Einfahrt']]);
$k->WriteAttributeString('Ptz', '');
check('KachelZugang: ohne PTZ null', json_decode($k->KachelZugang(), true)['ptz'], null);

// Abgleich „gesehen" mit Frigate (0.24.1): Frigate ist die Wahrheit, Zähler aus /api/review/summary
$kg = new TestKachel(5);
IPSTestState::$instances[5] = ['InstanceID' => 5, 'ConnectionID' => 0, 'InstanceStatus' => IS_ACTIVE, 'ModuleInfo' => ['ModuleID' => '{6BB54171-2F24-4653-9061-F2BC352A9D3B}']];
$kg->Create();
check('Abgleich ohne Adresse: Hinweis, keine Variable', [strpos($kg->EreignisseAbgleichen(), 'ℹ️') === 0, @IPS_GetObjectIDByIdent('Ungesehen', 5)], [true, false]);
$kg->props(['Camera' => 'Door-Cam', 'ApiUrl' => 'http://127.0.0.1:5000']);
$kg->ApplyChanges();
$offen = ['has_been_reviewed' => false] + $review;
TestKachel::$api['/api/review?cameras=Door-Cam&limit=8'] = [$offen, $fremd];
TestKachel::$api['/api/review/summary?cameras=Door-Cam'] = ['last24Hours' => ['total_alert' => 3, 'reviewed_alert' => 1, 'total_detection' => 5, 'reviewed_detection' => 5], '2026-10-28' => ['total_alert' => 1]];
$kg->EreignisseAbgleichen();
check('Abgleich: ungesehene Alarme/Erkennungen, Eintrag offen', [$kg->GetValue('Ungesehen'), $kg->GetValue('UngesehenErk'), array_column($kg->daten()['ereignisse'], 'gesehen')], [2, 0, [false]]);
// in Frigate bestätigt → Symcon folgt beim nächsten Abgleich
TestKachel::$api['/api/review?cameras=Door-Cam&limit=8'] = [['has_been_reviewed' => true] + $review];
TestKachel::$api['/api/review/summary?cameras=Door-Cam'] = ['last24Hours' => ['total_alert' => 3, 'reviewed_alert' => 3, 'total_detection' => 5, 'reviewed_detection' => 5]];
$kg->EreignisseAbgleichen();
check('In Frigate bestätigt: Symcon folgt', [$kg->GetValue('Ungesehen'), array_column($kg->daten()['ereignisse'], 'gesehen')], [0, [true]]);
check('erneuter Abgleich: ✅, Liste bleibt', [strpos($kg->EreignisseAbgleichen(), '✅') === 0, count($kg->daten()['ereignisse'])], [true, 1]);
TestKachel::$api['/api/review?cameras=Door-Cam&limit=8'] = null;
TestKachel::$api['/api/review/summary?cameras=Door-Cam'] = null;
check('Frigate weg: Fehlermeldung, Liste unverändert', [strpos($kg->EreignisseAbgleichen(), '⛔') === 0, count($kg->daten()['ereignisse'])], [true, 1]);
// „Alle gesehen": offene Reviews der letzten 24 h holen und als angesehen melden
$offenPfad = '/api/review?cameras=Door-Cam&reviewed=0&after=' . (time() - 86400) . '&limit=500';
TestKachel::$api[$offenPfad] = [['id' => '1793259300.1-aa'], ['id' => '../böse'], ['id' => '1793259400.2-bb']];
TestKachel::$api['/api/review?cameras=Door-Cam&limit=8'] = [];
TestKachel::$geschrieben = [];
$kg->RequestAction('Kachel_AlleGesehen', '1');
check('Alle gesehen: ein POST mit gültigen IDs', TestKachel::$geschrieben, [['POST', '/api/reviews/viewed', ['ids' => ['1793259300.1-aa', '1793259400.2-bb']]]]);
TestKachel::$api[$offenPfad] = [];
TestKachel::$geschrieben = [];
$kg->RequestAction('Kachel_AlleGesehen', '1');
check('Alle gesehen: nichts offen → kein POST', TestKachel::$geschrieben, []);
$ze = FrigateHubZeitleiste::ereignisse([['has_been_reviewed' => true] + $review, $offen], 0, PHP_INT_MAX);
check('Zeitleiste: Flag g', array_column($ze, 'g'), [true, false]);
check('Zeitleiste: Flag p (Person dabei)', [FrigateHubZeitleiste::ereignisse([['data' => ['objects' => ['person', 'car']] + $review['data']] + $review], 0, PHP_INT_MAX)[0]['p'] ?? null, $ze[0]['p']], [true, false]);

echo "\n" . ($geprueft - $fehler) . " von {$geprueft} Prüfungen bestanden.\n";
exit($fehler === 0 ? 0 : 1);
