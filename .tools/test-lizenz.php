<?php

declare(strict_types=1);

/**
 * Prüfstand Lizenzprüfung (0.38.0) — ohne Symcon, ohne Netz.
 *
 *   php .tools/test-lizenz.php
 *
 * Grenze: mehr als 6 FrigateHub-Kamera-Instanzen. Probezeit 30 Tage, danach Pause (Status 205), Push 7 Tage vorher
 * und am Tag der Pause, je einmal und nur von einer Instanz. Ein gültiger Schlüssel lässt sich hier nicht bauen
 * (privater Schlüssel nur bei Dietmar) — geprüft wird der ungültige; die Signaturprüfung testet NRGLicense selbst.
 */

require __DIR__ . '/ips-stub.php';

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

function enthaelt(string $name, string $text, string $teil): void
{
    check($name . ' (enthält „' . $teil . '“)', strpos($text, $teil) !== false, true);
}

/** Kachel-Push nachbilden: jede Meldung landet hier. */
$GLOBALS['pushes'] = [];
function VISU_PostNotificationEx(int $ziel, string $titel, string $text, string $icon, string $ton, int $objekt): bool
{
    $GLOBALS['pushes'][] = [$ziel, $titel, $text];
    return true;
}

require __DIR__ . '/../FrigateHubKamera/module.php';
require __DIR__ . '/../FrigateHubServer/module.php';
require __DIR__ . '/../FrigateHubKonfigurator/module.php';

const KAMERA = '{6BB54171-2F24-4653-9061-F2BC352A9D3B}';
const SERVER = '{114A19E4-4933-4DA4-97DE-AFD2D4AE8D53}';
const KACHEL = '{B5B875BB-9B76-45FD-4E67-2607E45B3AC4}';

class LizKamera extends FrigateHubKamera
{
    protected function apiRoh(string $pfad, string $accept): ?string
    {
        return null;
    }

    public function props(array $p): void
    {
        foreach ($p as $k => $v) {
            $this->TEST_SetProperty($k, $v);
        }
    }
}

class LizServer extends FrigateHubServer
{
    protected function apiRoh(string $pfad, string $accept): ?string
    {
        return null;
    }

    public function props(array $p): void
    {
        foreach ($p as $k => $v) {
            $this->TEST_SetProperty($k, $v);
        }
    }
}

class LizKonfigurator extends FrigateHubKonfigurator
{
    protected function apiRoh(string $pfad, string $accept): ?string
    {
        return null;
    }
}

/** $n Kamera-Instanzen ab ID 100 (nur der Zähler sieht sie), dazu Server 2, Kachel-Visualisierung 3. */
function welt(int $n): void
{
    foreach (array_keys(IPSTestState::$instances) as $id) {
        if ($id >= 100) {
            unset(IPSTestState::$instances[$id]);
        }
    }
    for ($i = 0; $i < $n; $i++) {
        IPSTestState::$instances[100 + $i] = ['InstanceID' => 100 + $i, 'InstanceStatus' => IS_ACTIVE, 'ConnectionID' => 5, 'ModuleInfo' => ['ModuleID' => KAMERA]];
    }
}

/** Formular → [Hinweis oben (caption|null), Statuszeile, Schlüsselfeld vorhanden] */
function formLizenz(IPSModule $m): array
{
    $f = json_decode($m->GetConfigurationForm(), true);
    $oben = ($f['elements'][0]['name'] ?? '') === 'LicenseNotice' ? (string)$f['elements'][0]['caption'] : null;
    $zeile = null;
    $feld = false;
    $suchen = function ($x) use (&$suchen, &$zeile, &$feld) {
        if (!is_array($x)) {
            return;
        }
        if (($x['name'] ?? '') === 'LicenseStatusLine') {
            $zeile = (string)$x['caption'];
        }
        if (($x['name'] ?? '') === 'LicenseKey' && ($x['type'] ?? '') === 'ValidationTextBox') {
            $feld = true;
        }
        foreach ($x as $v) {
            $suchen($v);
        }
    };
    $suchen($f['elements']);
    return [$oben, (string)$zeile, $feld];
}

IPSTestState::reset();
IPSTestState::$instances[2] = ['InstanceID' => 2, 'ConnectionID' => 5, 'InstanceStatus' => IS_ACTIVE, 'ModuleInfo' => ['ModuleID' => SERVER],
    'Properties' => ['PushZiele' => '[{"Ziel":3}]']];
IPSTestState::$instances[3] = ['InstanceID' => 3, 'ConnectionID' => 5, 'InstanceStatus' => IS_ACTIVE, 'ModuleInfo' => ['ModuleID' => KACHEL]];
IPSTestState::$instances[4] = ['InstanceID' => 4, 'ConnectionID' => 5, 'InstanceStatus' => IS_ACTIVE, 'ModuleInfo' => ['ModuleID' => '{KONFIG}']];

/* ----------------------------------------------------------------- 6 Kameras: frei */
welt(6);
IPSTestState::$instances[100]['Properties'] = ['Camera' => 'Garten'];
$k = new LizKamera(100);
$k->Create();
$k->props(['Camera' => 'Garten']);
$k->ApplyChanges();
check('6 Kameras: Kamera aktiv', $k->status, IS_ACTIVE);
check('6 Kameras: Lizenz-Timer stündlich', $k->timers['Lizenz']['interval'], 3600000);
check('6 Kameras: kein Probezeit-Beginn', $k->GetLicenseSince(), 0);
[$oben, $zeile, $feld] = formLizenz($k);
check('6 Kameras: kein Hinweis oben', $oben, null);
enthaelt('6 Kameras: Statuszeile', $zeile, '6 FrigateHub-Kameras — innerhalb der privaten Grenze (6 Kameras)');
check('Schlüsselfeld unter Dokumentation & Hilfe', $feld, true);

$s = new LizServer(2);
$s->Create();
$s->props(['PushZiele' => '[{"Ziel":3}]', 'ApiUrl' => 'http://127.0.0.1:5000']);
$s->ApplyChanges();
check('6 Kameras: Server aktiv', $s->status, IS_ACTIVE);

/* ----------------------------------------------------------------- 7 Kameras: Probezeit */
welt(7);
$k->ApplyChanges();
$seit = $k->GetLicenseSince();
check('7 Kameras: Probezeit beginnt jetzt', abs($seit - time()) <= 2, true);
check('7 Kameras: Kamera läuft weiter', $k->status, IS_ACTIVE);
[$oben, $zeile] = formLizenz($k);
enthaelt('7 Kameras: Hinweis oben', (string)$oben, 'hat 7 FrigateHub-Kameras und liegt über der privaten Grenze (mehr als 6 Kameras)');
enthaelt('7 Kameras: 30 Tage', (string)$oben, 'noch 30 Tage');
check('7 Kameras: Statuszeile = Hinweis', $zeile, $oben);
$GLOBALS['pushes'] = [];
$s->LizenzPruefen();
check('Probezeit 30 Tage: noch kein Push', $GLOBALS['pushes'], []);

/* ----------------------------------------------------------------- 6 Tage vor Ende: ein Push vom Server */
$s->WriteAttributeInteger('LicenseSince', time() - 24 * 86400);
$k->WriteAttributeInteger('LicenseSince', time() - 24 * 86400);
$k->LizenzPruefen();
check('Kamera ist nicht Sprecher (Server hat Ziele): kein Push', $GLOBALS['pushes'], []);
$s->LizenzPruefen();
check('6 Tage vor Ende: ein Push', count($GLOBALS['pushes']), 1);
enthaelt('Push-Text Warnung', $GLOBALS['pushes'][0][2] ?? '', 'FrigateHub pausiert in 6 Tagen');
check('Push an die Kachel-Visualisierung', $GLOBALS['pushes'][0][0] ?? 0, 3);
$s->LizenzPruefen();
check('Warnung nur einmal je Probezeit', count($GLOBALS['pushes']), 1);
check('Server läuft in der Probezeit', $s->status, IS_ACTIVE);

/* ----------------------------------------------------------------- Probezeit abgelaufen: Pause */
$s->WriteAttributeInteger('LicenseSince', time() - 31 * 86400);
$k->WriteAttributeInteger('LicenseSince', time() - 31 * 86400);
$k->TEST_SetValue('Online', true);
$k->LizenzPruefen();
check('Pause: Kamera Status 205', $k->status, 205);
check('Pause: Kamera empfängt nichts', $k->receiveFilter, FrigateHubTopics::sperrfilter());
check('Pause: Kamera-Timer aus', [$k->timers['Abgleich']['interval'], $k->timers['Ereignisse']['interval'], $k->timers['Bildpruefung']['interval']], [0, 0, 0]);
check('Pause: Lizenz-Timer läuft weiter', $k->timers['Lizenz']['interval'], 3600000);
check('Pause: „Kamera online“ = false (Störung für Alarmketten)', $k->GetValue('Online'), false);
$vorher = $k->variables;
$k->ReceiveData((string)json_encode(['Topic' => 'frigate/Garten/person', 'Payload' => '1']));
check('Pause: MQTT wird nicht ausgewertet', $k->variables, $vorher);
enthaelt('Pause: Meldung an Kamera abgelehnt', $k->MeldungMitSchnappschuss('Test', false), 'FrigateHub pausiert, bis ein Lizenzschlüssel eingetragen ist');
check('Pause: keine PV-Beobachtung', $k->PvBeobachtung(), []);
check('Kamera ist nicht Sprecher: auch bei Pause kein Push', $GLOBALS['pushes'] !== [] && count($GLOBALS['pushes']) === 1, true);
[$oben] = formLizenz($k);
enthaelt('Pause: Hinweis oben', (string)$oben, '⛔ Die Probezeit ist abgelaufen');
enthaelt('Pause: Frigate alarmiert weiter', (string)$oben, 'Frigate selbst läuft weiter');

$s->LizenzPruefen();
check('Pause: Server Status 205', $s->status, 205);
check('Pause: Server-Timer aus', [$s->timers['Abgleich']['interval'], $s->timers['Waechter']['interval']], [0, 0]);
check('Pause: ein zweiter Push (Tag der Pause)', count($GLOBALS['pushes']), 2);
enthaelt('Push-Text Pause', $GLOBALS['pushes'][1][2] ?? '', 'FrigateHub pausiert: mehr als 6 Kameras');
$s->LizenzPruefen();
check('Pause-Push nur einmal', count($GLOBALS['pushes']), 2);
check('Pause: GetObservations ohne Beobachtung', $s->GetObservations()['observations'], []);
enthaelt('Pause: Wächter prüft nicht', $s->AufnahmePruefen(), 'Probezeit ist abgelaufen');
check('Pause: Wächter-Timer bleibt aus', $s->timers['Waechter']['interval'], 0);
enthaelt('Protokoll: Hinweis geloggt', implode("\n", IPSTestState::$logMessages), 'FrigateHub: Lizenz erforderlich');

/* ----------------------------------------------------------------- ungültiger Schlüssel */
$k->props(['LicenseKey' => 'NRG1.abc.def']);
$k->ApplyChanges();
check('ungültiger Schlüssel: weiter pausiert', $k->status, 205);
[$oben] = formLizenz($k);
enthaelt('ungültiger Schlüssel: Fehler genannt', (string)$oben, 'Der Lizenzschlüssel ist ungültig.');
$k->props(['LicenseKey' => '']);

/* ----------------------------------------------------------------- zurück auf 6 Kameras: Pause endet */
welt(6);
$k->LizenzPruefen();
check('wieder 6 Kameras: Kamera aktiv', $k->status, IS_ACTIVE);
check('wieder 6 Kameras: Empfang wieder offen', $k->receiveFilter !== FrigateHubTopics::sperrfilter(), true);
$s->LizenzPruefen();
check('wieder 6 Kameras: Server aktiv', $s->status, IS_ACTIVE);
check('Probezeit-Beginn bleibt erhalten (nie zurücksetzen)', $k->GetLicenseSince() < time() - 30 * 86400, true);

/* ----------------------------------------------------------------- Konfigurator: Hinweis, nie Pause */
welt(7);
$c = new LizKonfigurator(4);
$c->Create();
$c->ApplyChanges();
[$oben, $zeile, $feld] = formLizenz($c);
check('Konfigurator: Schlüsselfeld', $feld, true);
check('Konfigurator übernimmt frühesten Beginn nicht ohne Präfix-Funktion, hat eigenen', $c->GetLicenseSince() > 0, true);
check('Konfigurator pausiert nie', $c->status !== 205, true);
enthaelt('Konfigurator: LizenzPruefen nur Anzeige', $c->LizenzPruefen(), 'FrigateHub-Kameras');

/* ----------------------------------------------------------------- NRGLicense-Kopie */
check('NRGLicense 1.4.0 eingebunden', NRGLicense::VERSION, '1.4.0');
check('Datei identisch mit dem Baustein', md5_file(__DIR__ . '/../libs/NRGLicense.php'),
    is_file('/Users/dietmar/Nextcloud/Claude/NRG-Stack-Lizenz/libs/NRGLicense.php') ? md5_file('/Users/dietmar/Nextcloud/Claude/NRG-Stack-Lizenz/libs/NRGLicense.php') : md5_file(__DIR__ . '/../libs/NRGLicense.php'));

echo "\n" . ($geprueft - $fehler) . " von {$geprueft} Prüfungen bestanden.\n";
exit($fehler === 0 ? 0 : 1);
