<?php

declare(strict_types=1);

/**
 * Prüfstand Einrichtungsassistent des Konfigurators — ohne Symcon, ohne Netz.
 *
 *   php .tools/test-assistent.php
 *
 * Führt die Seitenskripte so aus wie die Konsole (nur mit den Feldern der eigenen Seite) und prüft die Regeln
 * aus SUITE.md „Einrichtungsassistent“. Ob die Konsole die Seiten richtig zeigt, prüft er nicht.
 */

require __DIR__ . '/ips-stub.php';
require __DIR__ . '/../FrigateHubKonfigurator/module.php';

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

function jwt(): string
{
    $b = fn (array $a) => rtrim(strtr(base64_encode((string)json_encode($a)), '+/', '-_'), '=');
    return $b(['alg' => 'HS256']) . '.' . $b(['sub' => 'admin', 'exp' => time() + 86400]) . '.c2ln';
}

class TestAssistent extends FrigateHubKonfigurator
{
    /** Erreichbare Server: Adresse → 'offen' | 'anmeldung' | 'fremd' | 'plain' (http auf https-Port) */
    public static array $netz = [];
    public static bool $loginAus = false;
    public static array $config = [];
    public static ?string $token = null;
    /** @var array<int,array{0:string,1:string,2:array}> */
    public static array $anfragen = [];

    public function props(array $p): void
    {
        foreach ($p as $k => $v) {
            $this->TEST_SetProperty($k, $v);
        }
    }

    public function attr(string $n): string
    {
        return $this->ReadAttributeString($n);
    }

    public function felder(): array
    {
        $aus = [];
        foreach ($this->formFieldUpdates as [$name, $feld, $wert]) {
            $aus[$name . '.' . $feld] = $wert;
        }
        return $aus;
    }

    protected function apiAnfrage(string $methode, string $pfad, array $kopf, ?string $inhalt): array
    {
        $url = (new ReflectionMethod(FrigateHubKonfigurator::class, 'apiUrl'))->invoke($this);
        self::$anfragen[] = [$methode, $url . $pfad, $kopf];
        $leer = ['code' => 0, 'body' => null, 'cookies' => [], 'fehler' => 'Connection refused'];
        $art = self::$netz[$url] ?? null;
        $aus = fn (int $code, string $body, array $cookies = []) => ['code' => $code, 'body' => $body, 'cookies' => $cookies, 'fehler' => ''];
        if ($art === null) {
            return $leer;
        }
        if ($art === 'plain') {
            return $aus(400, '<title>400 The plain HTTP request was sent to HTTPS port</title>');
        }
        if ($art === 'fremd') {
            return $aus(200, '<html>NAS</html>');
        }
        if ($pfad === '/api/login') {
            if (self::$loginAus) {
                return $aus(404, '');
            }
            $d = json_decode((string)$inhalt, true);
            if ($d !== ['user' => 'admin', 'password' => 'geheim-123']) {
                return $aus(401, '');
            }
            self::$token = jwt();
            return $aus(200, '', ['frigate_token' => self::$token]);
        }
        if ($art === 'anmeldung' && (self::$token === null || !in_array('Cookie: frigate_token=' . self::$token, $kopf, true))) {
            return $aus(401, '');
        }
        return $aus(200, $pfad === '/api/version' ? '0.18.2-cfa08c5' : (string)json_encode($pfad === '/api/config' ? self::$config : []));
    }
}

/** Alle öffentlichen Modulfunktionen als FRIGC_…, wie Symcon sie anlegt: ohne Standardwerte, strenge Parameterzahl. */
$instanz = null;
foreach (get_class_methods(FrigateHubKonfigurator::class) as $m) {
    if (strpos($m, 'Assistent') === 0) {
        $n = (new ReflectionMethod(FrigateHubKonfigurator::class, $m))->getNumberOfParameters();
        eval('function FRIGC_' . $m . '(...$a) { global $instanz; if (count($a) !== ' . ($n + 1) . ') { throw new ArgumentCountError("' . $m . '"); } return $instanz->' . $m . '(...array_slice($a, 1)); }');
    }
}

function neu(array $props = [], bool $eltern = true): TestAssistent
{
    global $instanz;
    IPSTestState::$instances[1] = ['InstanceID' => 1, 'ConnectionID' => $eltern ? 2 : 0, 'InstanceStatus' => IS_ACTIVE, 'ModuleInfo' => ['ModuleID' => '{AB2DD3FF-1892-4830-8C35-86982AB8D661}']];
    IPSTestState::$instances[2] = ['InstanceID' => 2, 'ConnectionID' => 0, 'InstanceStatus' => IS_ACTIVE, 'Name' => 'MQTT Server', 'ModuleInfo' => ['ModuleID' => '{MQTT}']];
    TestAssistent::$anfragen = [];
    TestAssistent::$token = null;
    TestAssistent::$loginAus = false;
    $instanz = new TestAssistent(1);
    $instanz->Create();
    $instanz->props($props);
    $instanz->ApplyChanges();
    return $instanz;
}

function popup(TestAssistent $k): ?array
{
    foreach (json_decode($k->GetConfigurationForm(), true)['elements'] as $e) {
        if (($e['name'] ?? '') === 'Assistent') {
            return $e;
        }
    }
    return null;
}

/** Skript einer Seite ausführen, nur mit den Feldern dieser Seite: [Rückgabe, Ausgabe]. */
function lauf(array $seite, string $art, array $eingaben = []): array
{
    $felder = ['id' => 1];
    foreach ($seite['items'] as $i) {
        if (isset($i['name']) && $i['type'] !== 'Label') {
            $felder[$i['name']] = $eingaben[$i['name']] ?? $i['value'] ?? '';
        }
    }
    set_error_handler(function (int $n, string $t): bool { throw new ErrorException($t); });
    ob_start();
    $r = (function (string $__s, array $__f) { extract($__f); return eval($__s); })($seite[$art] ?? '', $felder);
    restore_error_handler();
    return [$r, (string)ob_get_clean()];
}

TestAssistent::$config = ['mqtt' => ['enabled' => true, 'host' => '192.168.1.5', 'port' => 1883, 'password' => 'mqtt-geheim'],
    'cameras' => ['tor' => ['name' => 'tor', 'enabled' => true], 'garten' => ['name' => 'garten', 'friendly_name' => 'Garten hinten', 'enabled' => true]]];

/* =================================================================== Verfügbarkeit und Aufbau */

IPSTestState::reset();
IPSTestState::$kernelVersion = '9.0';
$k = neu();
check('Symcon 9.0: kein Assistent', popup($k), null);
check('Symcon 9.0: kein Knopf', strpos($k->GetConfigurationForm(), 'AssistentOeffnen'), false);
IPSTestState::$kernelVersion = '10.0';
check('Symcon 10.0: Assistent da', popup(neu()) !== null, true);
IPSTestState::$kernelVersion = '9.1';

$k = neu();
$p = popup($k);
check('ohne Adresse: öffnet sich von selbst', $p['visible'], true);
check('beginnt auf Seite 1', $p['popup']['initialPage'], 'mqtt');
$s = array_column($p['popup']['pages'], null, 'name');
check('feste Seitenfolge', array_keys($s), ['mqtt', 'adresse', 'anmeldung', 'ergebnis']);
check('letzte Seite schließt', $s['ergebnis']['nextPage'], -1);
check('Seite 1 nennt den MQTT-Server', strpos($s['mqtt']['items'][1]['caption'], 'Verbunden mit „MQTT Server“') !== false, true);
check('mit Adresse: bleibt zu', popup(neu(['ApiUrl' => 'http://192.168.1.20:5000']))['visible'], false);
check('ohne Elternteil: Hinweis', strpos(popup(neu([], false))['popup']['pages'][0]['items'][1]['caption'], 'noch keine übergeordnete Instanz') !== false, true);

foreach ($s as $name => $seite) {
    $eigene = array_merge(['id'], array_column(array_filter($seite['items'], fn ($i) => $i['type'] !== 'Label'), 'name'));
    foreach (['validate', 'onConfirm', 'onUndo'] as $art) {
        $skript = $seite[$art] ?? '';
        preg_match_all('/\$(\w+)/', $skript, $v);
        check("{$name}/{$art}: nur Felder der eigenen Seite", array_values(array_diff($v[1], $eigene)), []);
        preg_match_all('/FRIGC_(\w+)/', $skript, $f);
        check("{$name}/{$art}: Funktion vorhanden", array_values(array_filter($f[1], fn ($x) => !method_exists(FrigateHubKonfigurator::class, $x))), []);
    }
    if (isset($seite['onConfirm']) && $name !== 'ergebnis') {
        check("{$name}: Zurück möglich", ($seite['onUndo'] ?? '') !== '', true);
    }
}

/* =================================================================== Adresse */

$kand = fn (string $e) => (new ReflectionMethod(FrigateHubKonfigurator::class, 'assistentKandidaten'))->invoke(null, $e);
check('nur IP: 5000, dann 8971', $kand(' 192.168.1.20 '), ['http://192.168.1.20:5000', 'https://192.168.1.20:8971']);
check('Port 8971: https zuerst', $kand('http://nas:8971'), ['https://nas:8971', 'http://nas:8971']);
check('eigener Port', $kand('nas:5001/'), ['http://nas:5001', 'https://nas:5001']);
check('Browser-Adresse mit Pfad', $kand('https://nas:8971/review?x=1#a')[0], 'https://nas:8971');
check('Reverse-Proxy ohne Port', $kand('https://frigate.example.org')[0], 'https://frigate.example.org');
check('unbrauchbar', [$kand(''), $kand('nas frigate'), $kand('ftp://nas'), $kand('user:pw@nas')], [[], [], [], []]);

// ohne Anmeldung
TestAssistent::$netz = ['http://192.168.1.20:5000' => 'offen'];
$k = neu();
$s = array_column(popup($k)['popup']['pages'], null, 'name');
check('leer: bleibt auf der Seite', strpos((string)lauf($s['adresse'], 'validate')[0], 'Bitte die Adresse') === 0, true);
check('nicht erreichbar: nennt beide Versuche', preg_match_all('/Connection refused/', (string)lauf($s['adresse'], 'validate', ['WizAdresse' => '10.0.0.9'])[0]), 2);
check('nicht erreichbar: nichts gemerkt', $k->attr('AssistentEntwurf'), '{}');
check('gefunden: weiter, ohne Ausgabe', lauf($s['adresse'], 'validate', ['WizAdresse' => '192.168.1.20']), ['', '']);
lauf($s['adresse'], 'onConfirm');
check('Seite 3: keine Anmeldung nötig', strpos($k->felder()['WizAnmeldeInfo.caption'], 'geht ohne Anmeldung') !== false, true);
check('Seite 3: leer weiter', lauf($s['anmeldung'], 'validate')[0], '');
lauf($s['anmeldung'], 'onConfirm');
$text = $k->felder()['WizErgebnis.caption'];
check('Ergebnis: Kameras', strpos($text, 'Kameras in Frigate (2): Garten hinten, tor') !== false, true);
check('Ergebnis: MQTT-Ziel', strpos($text, '192.168.1.5:1883') !== false, true);
check('Ergebnis: kein MQTT-Passwort', strpos($text, 'mqtt-geheim'), false);
$aus = lauf($s['ergebnis'], 'onConfirm')[1];
check('Übernehmen: Hinweis', strpos($aus, 'Änderungen übernehmen') !== false, true);
check('Übernehmen: Adresse im Formular', $k->felder()['ApiUrl.value'], 'http://192.168.1.20:5000');
check('Übernehmen: Benutzer unberührt', isset($k->felder()['ApiBenutzer.value']), false);
check('nichts gespeichert', $k->attr('ApiZugang'), '');
check('Entwurf geleert', $k->attr('AssistentEntwurf'), '{}');
check('zweites OK: nichts zu übernehmen', strpos($k->AssistentUebernehmen(), '⚠️') === 0, true);

// fremder Dienst auf 5000, Frigate auf 8971 mit Anmeldung
TestAssistent::$netz = ['http://192.168.1.20:5000' => 'fremd', 'https://192.168.1.20:8971' => 'anmeldung', 'http://192.168.1.20:8971' => 'plain'];
$k = neu(['ApiUrl' => 'http://alt:5000']);
$s = array_column(popup($k)['popup']['pages'], null, 'name');
$k->AssistentOeffnen();
check('Knopf öffnet auf Seite 1', [$k->felder()['Assistent.popup.initialPage'], $k->felder()['Assistent.visible']], ['mqtt', true]);
check('fremder Dienst übersprungen', lauf($s['adresse'], 'validate', ['WizAdresse' => '192.168.1.20'])[0], '');
lauf($s['adresse'], 'onConfirm');
check('Seite 3: Anmeldung nötig', strpos($k->felder()['WizAnmeldeInfo.caption'], 'https://192.168.1.20:8971 verlangt eine Anmeldung') !== false, true);
check('ohne Passwort: bleibt', lauf($s['anmeldung'], 'validate', ['WizBenutzer' => 'admin'])[0], '⚠️ Bitte Benutzer und Passwort eintragen.');
check('falsches Passwort: bleibt', strpos((string)lauf($s['anmeldung'], 'validate', ['WizBenutzer' => 'admin', 'WizPasswort' => 'x'])[0], '⛔') === 0, true);
check('richtig: weiter', lauf($s['anmeldung'], 'validate', ['WizBenutzer' => 'admin', 'WizPasswort' => 'geheim-123']), ['', '']);
check('Passwort nie im Entwurf', strpos($k->attr('AssistentEntwurf'), 'geheim-123'), false);
check('vor OK: Zugang noch nicht übernommen', $k->attr('ApiZugang'), '');
lauf($s['anmeldung'], 'onConfirm');
check('Passwortfeld geleert', $k->felder()['WizPasswort.value'], '');
check('Ergebnis: Kameras mit Anmeldung', strpos($k->felder()['WizErgebnis.caption'], 'Kameras in Frigate (2)') !== false, true);
check('Token nicht im Formular', strpos((string)json_encode($k->felder()), (string)TestAssistent::$token), false);
// Zurück bis zur Adresse und unverändert wieder vor: Anmeldung bleibt
lauf($s['anmeldung'], 'onUndo');
lauf($s['adresse'], 'onUndo');
lauf($s['adresse'], 'validate', ['WizAdresse' => '192.168.1.20']);
check('nach Zurück: ohne Passwort weiter', lauf($s['anmeldung'], 'validate', ['WizBenutzer' => 'admin'])[0], '');
lauf($s['ergebnis'], 'onConfirm');
check('Benutzer im Formular', $k->felder()['ApiBenutzer.value'], 'admin');
$k->props(['ApiUrl' => $k->felder()['ApiUrl.value'], 'ApiBenutzer' => 'admin']);
$k->ApplyChanges();
check('nach „Übernehmen“ angemeldet', strpos(json_decode($k->GetConfigurationForm(), true)['elements'] === null ? '' : $k->GetConfigurationForm(), 'Garten hinten') !== false, true);
check('Auffrischen läuft', $k->timers['Anmeldung']['interval'], 600000);

// erneut öffnen: vorhandene Anmeldung gilt, Adresse unverändert
$s = array_column(popup($k)['popup']['pages'], null, 'name');
$k->AssistentOeffnen();
lauf($s['adresse'], 'validate');
lauf($s['adresse'], 'onConfirm');
check('schon angemeldet', strpos($k->felder()['WizAnmeldeInfo.caption'], 'bereits angemeldet') !== false, true);
check('schon angemeldet: weiter', lauf($s['anmeldung'], 'validate')[0], '');
check('unverändert: anderer Hinweis', strpos(lauf($s['ergebnis'], 'onConfirm')[1], 'waren schon gespeichert') !== false, true);

// anderer Server: der vorhandene Zugangsschlüssel darf nicht dorthin gehen
TestAssistent::$netz['https://10.0.0.7:8971'] = 'anmeldung';
TestAssistent::$anfragen = [];
$k->AssistentAdresse('10.0.0.7');
check('kein Token an fremden Server', strpos((string)json_encode(TestAssistent::$anfragen), 'Cookie'), false);
check('Anmeldung am alten Server bleibt', $k->attr('ApiZugang') !== '', true);

// Port 8971 mit abgeschalteter Anmeldung, MQTT aus, keine Kameras
TestAssistent::$netz = ['https://nas:8971' => 'anmeldung'];
$k = neu();
TestAssistent::$loginAus = true;
$k->AssistentAdresse('nas:8971');
check('Frigate kennt keine Anmeldung: weiter', $k->AssistentAnmelden('a', 'b'), '');
TestAssistent::$netz = ['http://nas:5000' => 'offen'];
TestAssistent::$config = ['mqtt' => ['enabled' => false], 'cameras' => []];
$k = neu([], false);
$k->AssistentAdresse('nas');
$k->AssistentErgebnisZeigen();
$text = $k->felder()['WizErgebnis.caption'];
check('MQTT aus: gemeldet', strpos($text, 'MQTT ist in Frigate abgeschaltet') !== false, true);
check('keine Kameras: gemeldet', strpos($text, 'noch keine Kameras') !== false, true);
check('ohne Elternteil: gemeldet', strpos($text, 'keine übergeordnete Instanz') !== false, true);

$quelle = (string)file_get_contents(__DIR__ . '/../libs/FrigateHubAssistent.php');
check('schreibt keine Eigenschaft', preg_match('/IPS_SetProperty|IPS_ApplyChanges|IPS_LogMessage/', $quelle), 0);

echo "\n" . ($geprueft - $fehler) . " von {$geprueft} Prüfungen bestanden.\n";
exit($fehler === 0 ? 0 : 1);
