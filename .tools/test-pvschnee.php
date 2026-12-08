<?php

declare(strict_types=1);

/**
 * Prüfstand „Schnee auf den PV-Modulen" (0.37.0) — ohne Symcon, ohne Netz.
 *
 *   php .tools/test-pvschnee.php
 *
 * Bilder entstehen hier künstlich (GD): Himmel, Wiese, dunkelblaue Module, Schnee. Das prüft die Rechnung,
 * NICHT die Schwellen an echten Schneebildern — die sind noch ungemessen (Stand 08.12.2026).
 * Der zweite Teil prüft Kamera-Instanz (PV-Zone, Variable) und FRIGS_GetObservations über den Stub.
 */

require __DIR__ . '/ips-stub.php';
require __DIR__ . '/../libs/FrigateHubPvSchnee.php';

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

$P = 'FrigateHubPvSchnee';

/**
 * Künstliches Kamerabild 640×360: Himmel oben, Wiese unten, Moduldach im Rechteck 200–440 × 100–220.
 * $schnee = Anteil der Modulfläche (von links) mit Schnee, $ir = graues Infrarotbild, $licht = Helligkeitsfaktor.
 */
function bild(float $schnee = 0.0, bool $ir = false, float $licht = 1.0, bool $spiegelung = false): string
{
    $b = imagecreatetruecolor(640, 360);
    $f = function (int $r, int $g, int $bl) use ($b, $ir, $licht) {
        if ($ir) {
            $grau = (int)((0.3 * $r + 0.59 * $g + 0.11 * $bl) * $licht);
            return imagecolorallocate($b, $grau, $grau, $grau);
        }
        return imagecolorallocate($b, (int)($r * $licht), (int)($g * $licht), (int)($bl * $licht));
    };
    imagefilledrectangle($b, 0, 0, 639, 99, $f(120, 170, 230));     // Himmel
    imagefilledrectangle($b, 0, 100, 639, 359, $f(70, 140, 60));    // Wiese
    imagefilledrectangle($b, 200, 100, 440, 220, $f(30, 40, 70));   // Module dunkelblau
    if ($schnee > 0) {
        imagefilledrectangle($b, 200, 100, 200 + (int)round(240 * $schnee) - 1, 220, $f(235, 238, 242));
    }
    if ($spiegelung) {
        imagefilledellipse($b, 320, 160, 40, 30, $f(255, 255, 255)); // kleine Sonnenspiegelung
    }
    ob_start();
    imagejpeg($b, null, 92);
    return (string)ob_get_clean();
}

// Zone genau um die Module, normiert (Frigate-Format "x,y,x,y,…")
$zone = '0.3125,0.2778,0.6875,0.2778,0.6875,0.6111,0.3125,0.6111';
$poly = $P::polygon($zone);

check('Zone: 4 Punkte normiert', count($poly), 4);
check('Zone: zu wenige Zahlen → null', $P::polygon('0.1,0.2,0.3,0.4'), null);
check('Zone: Unsinn → null', $P::polygon('a,b,c,d,e,f'), null);
check('Zone: Pixel ohne Bildgröße → null', $P::polygon('200,100,440,100,440,220'), null);
check('Zone: Pixel mit detect 640×360 → normiert', $P::polygon('200,100,440,100,440,220', 640, 360)[1], [0.6875, 0.2777777777777778]);
check('Zone: Liste statt Text', count($P::polygon(['0.1,0.1', '0.9,0.1', '0.5,0.9'])), 3);
check('Innen/außen', [$P::innen(0.5, 0.45, $poly), $P::innen(0.1, 0.1, $poly)], [true, false]);

$m0 = $P::messen(bild(0.0), $poly);
$m1 = $P::messen(bild(0.45), $poly);
$m2 = $P::messen(bild(1.0), $poly);
$mIr = $P::messen(bild(1.0, true), $poly);
$mDunkel = $P::messen(bild(1.0, false, 0.25), $poly);
$mSpiegel = $P::messen(bild(0.0, false, 1.0, true), $poly);
check('Messen: freie Module kaum weiß', $m0['weiss'] < 0.05, true);
check('Messen: halb bedeckt', $m1['weiss'] > 0.35 && $m1['weiss'] < 0.55, true);
check('Messen: ganz bedeckt', $m2['weiss'] > 0.9, true);
check('Messen: Farbbild erkannt', $P::nichtBeurteilbar($m2), null);
check('Messen: Infrarot → nicht beurteilbar', $P::nichtBeurteilbar($mIr), 'infrared image (night)');
check('Messen: zu dunkel → nicht beurteilbar', $P::nichtBeurteilbar($mDunkel), 'too dark');
check('Messen: kleine Spiegelung bleibt frei', $P::stufe($mSpiegel['weiss'])[0], 0);
check('Messen: kein Bild → null', $P::messen('kein jpeg', $poly), null);

check('Stufe: frei/teilweise/bedeckt', [$P::stufe(0.02)[0], $P::stufe(0.4)[0], $P::stufe(0.95)[0]], [0, 1, 2]);
check('Stufe: Sicherheit bedeckt ≥ 0,7', $P::stufe(0.6)[1] >= 0.7 && $P::stufe(1.0)[1] === 0.95, true);
check('Stufe: teilweise nur 0,6', $P::stufe(0.4)[1], 0.6);

// Verlauf: frei → Schnee (Bestätigung nötig) → bedeckt → wieder frei (clearedAt)
$t = 1796000000;
$z = $P::bewerten([], $m0, $t);
check('Erste Prüfung: frei, Sicherheit gedämpft', [$z['value'], $z['confidence'], $z['since']], [0, 0.65, $t]);
$z = $P::bewerten($z, $m0, $t + 300);
check('Zweite gleiche Prüfung: volle Sicherheit', $z['confidence'] >= 0.9, true);
$z = $P::bewerten($z, $m2, $t + 600);
check('Einmal Schnee: noch frei, weniger sicher', [$z['value'], $z['confidence'] < 0.9], [0, true]);
$z = $P::bewerten($z, $m2, $t + 900);
check('Zweimal Schnee: bedeckt', [$z['value'], $z['since'], isset($z['clearedAt'])], [2, $t + 900, false]);
$z = $P::bewerten($z, $mIr, $t + 1200);
check('Nacht: Zustand bleibt, checkedAt nicht erneuert', [$z['value'], $z['checkedAt'], $z['grund']], [2, $t + 900, 'infrared image (night)']);
$z = $P::bewerten($z, $m0, $t + 1500);
$z = $P::bewerten($z, $m0, $t + 1800);
check('Wieder frei mit clearedAt', [$z['value'], $z['clearedAt'] ?? null], [0, $t + 1800]);

// Nach langer Pause (veraltet) zählt die neue Prüfung sofort, aber gedämpft
$z2 = $P::bewerten(['value' => 0, 'since' => $t, 'checkedAt' => $t, 'confidence' => 0.9], $m2, $t + 20000);
check('Nach Pause: sofort bedeckt, gedämpft', [$z2['value'], $z2['confidence']], [2, 0.65]);

// Vertrag
$w = $P::flaechenWert($z, 'a1b2c3', $t + 1900);
check('Flächenwert: Felder', array_keys($w), ['areaId', 'value', 'confidence', 'since', 'checkedAt', 'validUntil', 'calibrated', 'clearedAt']);
check('Flächenwert: validUntil = Prüfung + 15 min', $w['validUntil'], $t + 1800 + 900);
check('Flächenwert: veraltet → null', $P::flaechenWert($z, 'a1b2c3', $t + 1800 + 901), null);
check('Flächenwert: nie geprüft → null', $P::flaechenWert([], 'x', $t), null);
$b = $P::flaechenWert($P::bewerten($P::bewerten([], $m2, $t), $m2, $t + 300), 'd4e5f6', $t + 400);
$s = $P::sammeln([$w, $b]);
check('Sammeln: höchste Stufe gewinnt', [$s['code'], $s['value'], $s['source'], count($s['perArea'])], ['snow_pv', 2, 'bild', 2]);
check('Sammeln: value ist Integer, kein Bool', is_int($s['value']), true);
check('Sammeln: clearedAt nur wenn frei', isset($s['clearedAt']), false);
check('Sammeln: alle frei → clearedAt', $P::sammeln([$w])['clearedAt'] ?? null, $t + 1800);
check('Sammeln: leer → null', $P::sammeln([]), null);

/* ------------------------------------------------------------- Kamera und Server */

require __DIR__ . '/../FrigateHubKamera/module.php';
require __DIR__ . '/../FrigateHubServer/module.php';

class PvKamera extends FrigateHubKamera
{
    public static array $api = [];
    public static string $bild = '';

    protected function apiRoh(string $pfad, string $accept): ?string
    {
        if (strpos($pfad, '/latest.jpg') !== false) {
            return self::$bild === '' ? null : self::$bild;
        }
        $a = self::$api[strtok($pfad, '?')] ?? null;
        return is_array($a) ? (string)json_encode($a) : $a;
    }

    public function props(array $p): void
    {
        foreach ($p as $k => $v) {
            $this->TEST_SetProperty($k, $v);
        }
    }
}

class PvServer extends FrigateHubServer
{
    protected function apiRoh(string $pfad, string $accept): ?string
    {
        return null;
    }
}

IPSTestState::reset();
IPSTestState::$instances[1] = ['InstanceID' => 1, 'ConnectionID' => 5, 'InstanceStatus' => IS_ACTIVE, 'ModuleInfo' => ['ModuleID' => '{6BB54171-2F24-4653-9061-F2BC352A9D3B}'],
    'Properties' => ['Camera' => 'Dach']];
IPSTestState::$instances[2] = ['InstanceID' => 2, 'ConnectionID' => 5, 'InstanceStatus' => IS_ACTIVE, 'ModuleInfo' => ['ModuleID' => '{114A19E4-4933-4DA4-97DE-AFD2D4AE8D53}']];
$k = new PvKamera(1);
$k->Create();
$k->props(['Camera' => 'Dach', 'ApiUrl' => 'http://127.0.0.1:5000']);
$k->ApplyChanges();
check('ohne PV-Zone: kein Timer, keine Variable, keine Fläche', [$k->timers['PvSchnee']['interval'] ?? null, array_key_exists('SchneePV', $k->variables), $k->PvBeobachtung()], [0, false, []]);

PvKamera::$api['/api/config'] = ['cameras' => ['Dach' => ['detect' => ['width' => 640, 'height' => 360],
    'zones' => ['PV' => ['coordinates' => $zone], 'Einfahrt' => ['coordinates' => '0,0.7,1,0.7,1,1,0,1']]]]];
$k->props(['PvZone' => 'PV']);
$k->ApplyChanges();
check('mit PV-Zone: Timer 5 min, Variable angelegt', [$k->timers['PvSchnee']['interval'] ?? null, array_key_exists('SchneePV', $k->variables)], [300000, true]);
$flaeche = $k->PvBeobachtung();
check('Fläche im Katalog, noch ohne Wert', [$flaeche['area']['areaType'], $flaeche['area']['name'], strlen($flaeche['area']['areaId']), $flaeche['perArea']], ['pv_modules', 'PV', 6, null]);

PvKamera::$bild = bild(1.0);
$text1 = $k->PvSchneePruefen();
$text2 = $k->PvSchneePruefen();
check('Prüfen: Text nennt Bedeckung', strpos($text2, 'bedeckt') !== false, true);
check('Prüfen: Variable bedeckt', $k->GetValue('SchneePV'), 2);
check('Prüfen: Koordinaten aus /api/config gelernt', json_decode($k->ReadAttributeString('PvFlaeche'), true)['zone'], 'PV');

PvKamera::$bild = bild(1.0, true);
$text3 = $k->PvSchneePruefen();
check('Nacht: Hinweis, Variable bleibt', [strpos($text3, 'Infrarot') !== false, $k->GetValue('SchneePV')], [true, 2]);

function FRIG_PvBeobachtung(int $id): array
{
    global $k;
    return $k->PvBeobachtung();
}
$s = new PvServer(2);
$s->Create();
$s->ApplyChanges();
$o = $s->GetObservations();
check('Server: Vertrag 1.0, ein Eintrag snow_pv, eine Fläche', [$o['contractVersion'], count($o['areas']), $o['observations'][0]['code'] ?? null, $o['observations'][0]['value'] ?? null],
    ['1.0', 1, 'snow_pv', 2]);
check('Server: Felder wie von der Prognose erwartet', array_diff(['code', 'value', 'confidence', 'since', 'checkedAt', 'validUntil', 'source', 'calibrated', 'perArea'],
    array_keys($o['observations'][0])), []);
check('Server: Sicherheit bedeckt ≥ 0,7 (Prognose kürzt ab 0,7)', $o['observations'][0]['confidence'] >= 0.7, true);

// Ohne gültige Prüfung (veraltet): Fläche bleibt im Katalog, Beobachtung fehlt
$alt = json_decode($k->ReadAttributeString('PvSchnee'), true);
$alt['checkedAt'] = time() - 3600;
$k->WriteAttributeString('PvSchnee', (string)json_encode($alt));
$o = $s->GetObservations();
check('Server: veraltet → keine Beobachtung, Fläche bleibt', [count($o['areas']), $o['observations']], [1, []]);

$form = json_encode(json_decode((string)$k->GetConfigurationForm(), true), JSON_UNESCAPED_UNICODE);
check('Formular: Panel und Zonenauswahl', [strpos($form, 'Schnee auf PV-Modulen') !== false, strpos($form, '"PvZoneHint"') !== false, strpos($form, '"Einfahrt"') !== false], [true, true, true]);

echo "\n" . ($geprueft - $fehler) . " von {$geprueft} Prüfungen bestanden.\n";
exit($fehler === 0 ? 0 : 1);
