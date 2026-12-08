<?php

declare(strict_types=1);

require_once __DIR__ . '/NRGLicense.php';
require_once __DIR__ . '/FrigateHubText.php';
require_once __DIR__ . '/FrigateHubTopics.php';

/**
 * Lizenzprüfung (0.38.0, Entscheidung Dietmar 08.12.2026, NRG-Stack-Baustein NRGLicense 1.4.0).
 *
 * Gewerblich ab MEHR ALS 10 angelegten FrigateHub-Kamera-Instanzen (nicht Kameras in Frigate). Ablauf wie in
 * PV-Prognose/EMS: Hinweis sofort (Formular oben + Statuszeile), 30 Tage Probezeit, danach pausiert FrigateHub
 * vollständig (Kamera und Server: kein MQTT, keine Timer, keine Meldungen, Instanzstatus 205). Frigate selbst
 * alarmiert weiter. Nie Instanzen sperren oder löschen; Instanzen bleiben anlegbar.
 *
 * Pause nie still: Push 7 Tage vor Ende der Probezeit und am Tag der Pause (über die erste Instanz mit
 * Meldezielen), Meldung im Protokoll, Status 205, „Kamera online“ und „Aufnahme in Ordnung“ auf false
 * (Störungseingänge einer Alarmkette, Vertrag cameras 1.1).
 *
 * Nutzende Klasse: frigatehubPrefix(), frigatehubBibliothek() (FrigateHubFormular). Kamera und Server rufen
 * lizenzRegistrieren(true) in Create und lizenzAnwenden() am Ende von ApplyChanges; der Konfigurator nur
 * lizenzRegistrieren(false) (zeigt den Hinweis, pausiert nicht).
 */
trait FrigateHubLizenz
{
    private static $LIZENZ_KAMERA_GUID = '{6BB54171-2F24-4653-9061-F2BC352A9D3B}';
    private static $LIZENZ_SERVER_GUID = '{114A19E4-4933-4DA4-97DE-AFD2D4AE8D53}';
    /** Gewerbegrenze: mehr als so viele Kamera-Instanzen. Eigene Zahl, weil eine ältere NRGLicense-Kopie (< 1.4.0) LIMIT_CAMERAS nicht kennt. */
    private static $LIZENZ_GRENZE = 6;
    /** Instanzstatus während der Pause (≥ 200 = Fehler, rot in der Konsole). */
    private static $LIZENZ_STATUS = 205;
    private static $LIZENZ_TAKT = 3600;
    private static $LIZENZ_KONTAKT = 'dietmar@gureth.eu';

    /** [Zeit, Ergebnis] — 60 s je Objekt, damit Formular und Empfang nicht jedes Mal alle Instanzen durchsuchen. */
    private $lizenzCache = null;

    protected function lizenzRegistrieren(bool $mitPause): void
    {
        $this->RegisterPropertyString('LicenseKey', '');
        // Beginn der Überschreitung (Probezeit), wird nie zurückgesetzt; GetLicenseSince() gibt ihn an andere Module weiter.
        $this->RegisterAttributeInteger('LicenseSince', 0);
        if ($mitPause) {
            $this->RegisterAttributeString('LizenzZustand', 'free');
            // Bereits verschickte Hinweise: ['warnung' => Probezeit-Beginn, 'pause' => Probezeit-Beginn]
            $this->RegisterAttributeString('LizenzMeldungen', '{}');
            $this->RegisterTimer('Lizenz', 0, $this->frigatehubPrefix() . '_LizenzPruefen($_IPS[\'TARGET\']);');
        }
    }

    /**
     * <Präfix>_GetLicenseSince($id): Zeitpunkt (Unix) des ersten Überschreitens, 0 = nie. Rein lesend; für
     * NRGLicense::trialStart() der anderen DG65-Module (Neuinstallation eines Moduls verlängert die Probezeit nicht).
     */
    public function GetLicenseSince(): int
    {
        return $this->ReadAttributeInteger('LicenseSince');
    }

    /** Angelegte FrigateHub-Kamera-Instanzen — das, was die Grenze zählt. */
    protected static function lizenzKameras(): int
    {
        return count(IPS_GetInstanceListByModuleID(self::$LIZENZ_KAMERA_GUID));
    }

    /**
     * Ergebnis wie NRGLicense::evaluate() (state free|trial|licensed|paused, daysLeft, licensee, expires, reason,
     * text, licensed) plus 'kameras'. Ein Fehler in der Prüfung pausiert NIE (dann frei).
     */
    protected function lizenzInfo(): array
    {
        if (is_array($this->lizenzCache) && (time() - $this->lizenzCache[0]) < 60) {
            return $this->lizenzCache[1];
        }
        $anzahl = self::lizenzKameras();
        $info = ['state' => 'free', 'daysLeft' => 0, 'licensee' => '', 'expires' => '', 'reason' => '', 'text' => '', 'licensed' => true];
        // NRGLicense durchsucht fremde Instanzen; Warnungen dürfen nie ins Formular-JSON geraten.
        set_error_handler(fn () => true);
        try {
            // Wegen class_exists gewinnt die zuerst geladene Kopie: ohne evaluateCount (EMS/Prognose < 1.4.0) zugunsten des Nutzers frei.
            if ($anzahl > self::$LIZENZ_GRENZE && method_exists('NRGLicense', 'evaluateCount')) {
                $jetzt = time();
                $eigen = $this->ReadAttributeInteger('LicenseSince');
                $seit = NRGLicense::trialStart($eigen);
                if ($seit <= 0) {
                    $seit = $jetzt;
                }
                if ($seit !== $eigen) {
                    $this->WriteAttributeInteger('LicenseSince', $seit);
                }
                $schluessel = trim($this->ReadPropertyString('LicenseKey'));
                if ($schluessel === '') {
                    $schluessel = NRGLicense::findKey();
                }
                $lib = $this->frigatehubBibliothek();
                $info = NRGLicense::evaluateCount($schluessel, 'eu.dg.frigatehub', (string)($lib['Version'] ?? '0'), (int)($lib['Date'] ?? 0),
                    $anzahl, self::$LIZENZ_GRENZE, 'cameras', $jetzt, $seit) + $info;
            }
        } catch (\Throwable $e) {
            $this->SendDebug('Lizenz', 'Prüfung fehlgeschlagen: ' . $e->getMessage(), 0);
        } finally {
            restore_error_handler();
        }
        $info['kameras'] = $anzahl;
        $this->lizenzCache = [time(), $info];
        return $info;
    }

    protected function lizenzPausiert(): bool
    {
        return !$this->lizenzInfo()['licensed'];
    }

    /** Läuft die Pause schon (Status gesetzt)? Billig, für ReceiveData und Hooks. */
    protected function lizenzRuht(): bool
    {
        return $this->GetStatus() === self::$LIZENZ_STATUS;
    }

    /** Fehlertext eines nicht akzeptierten Schlüssels (englisches Prüfergebnis), übersetzt. */
    private function lizenzSchluesselFehler(array $info): string
    {
        $grund = (string)$info['reason'];
        if (preg_match('/; The test licen[cs]e expired on (\d{4}-\d{2}-\d{2})\.$/', $grund, $x)) {
            return FrigateHubText::t('The test license expired on %s.', $x[1]);
        }
        if (!preg_match('/; (The licen[cs]e key [^;]*)$/', $grund, $m)) {
            return '';
        }
        if (strpos($m[1], 'different Symcon licen') !== false) {
            return FrigateHubText::t('The license key belongs to a different Symcon license.');
        }
        if (preg_match('/covers version (\d+)\.x only/', $m[1], $v)) {
            return FrigateHubText::t('The license key covers version %d.x only.', (int)$v[1]);
        }
        return FrigateHubText::t('The license key is invalid.');
    }

    /** Hinweis zur Lizenzlage; '' = unter der Grenze, nichts zu melden. */
    protected function lizenzText(array $info): string
    {
        switch ($info['state']) {
            case 'trial':
                $text = '⚠️ ' . FrigateHubText::t('This installation has %d FrigateHub cameras and exceeds the private-use limit (more than %d cameras). Commercial use requires a license. Trial: %d days left. Contact: %s',
                    (int)$info['kameras'], self::$LIZENZ_GRENZE, (int)$info['daysLeft'], self::$LIZENZ_KONTAKT);
                break;
            case 'paused':
                $text = '⛔ ' . FrigateHubText::t('The trial has ended. FrigateHub is paused until a license key is entered: no detections, switches, messages or images. Frigate itself keeps running and keeps alerting (e.g. web push). No instance and no data is deleted. Contact: %s',
                    self::$LIZENZ_KONTAKT);
                break;
            case 'licensed':
                // 'expires' fehlt, wenn eine ältere NRGLicense-Kopie zuerst geladen wurde.
                $bis = (string)($info['expires'] ?? '');
                if (strpos((string)$info['text'], 'cannot be verified') !== false) {
                    $text = '✅ ' . FrigateHubText::t('License key present but cannot be verified (PHP sodium missing).');
                } elseif ($bis !== '') {
                    $text = '✅ ' . FrigateHubText::t('Test license for %s until %s.', $info['licensee'], $bis);
                } else {
                    $text = '✅ ' . ($info['licensee'] !== '' ? FrigateHubText::t('Licensed to %s.', $info['licensee']) : FrigateHubText::t('Licensed.'));
                }
                break;
            default:
                return '';
        }
        $fehler = $this->lizenzSchluesselFehler($info);
        return $fehler === '' ? $text : $text . ' ' . $fehler;
    }

    /** Statuszeile unter „Dokumentation & Hilfe“ (immer sichtbar). */
    protected function lizenzStatuszeile(array $info): string
    {
        $text = $this->lizenzText($info);
        return $text !== '' ? $text
            : '✅ ' . FrigateHubText::t('%d FrigateHub cameras — within the private-use limit (%d cameras), no license key is needed.', (int)$info['kameras'], self::$LIZENZ_GRENZE);
    }

    /** Formularteile: Hinweis ganz oben (oder null) und die Zeilen für „Dokumentation & Hilfe“. */
    protected function lizenzFormular(): array
    {
        $info = $this->lizenzInfo();
        $text = $this->lizenzText($info);
        $oben = in_array($info['state'], ['trial', 'paused'], true)
            ? ['type' => 'Label', 'name' => 'LicenseNotice', 'caption' => $text, 'color' => $info['state'] === 'paused' ? 0xC62828 : 0xE65100]
            : null;
        return [
            'oben' => $oben,
            'doku' => [
                ['type' => 'Label', 'name' => 'LicenseStatusLine', 'caption' => $this->lizenzStatuszeile($info)],
                ['type' => 'ValidationTextBox', 'name' => 'LicenseKey', 'caption' => 'License key (commercial use only)'],
                ['type' => 'Label', 'name' => 'LicenseKeyHint', 'caption' => FrigateHubText::t('Free for private use up to %d cameras. One key covers all NRG-Stack and FrigateHub modules; it is enough to enter it in one instance.', self::$LIZENZ_GRENZE)],
            ],
        ];
    }

    /**
     * Am Ende von ApplyChanges (Kamera, Server). Rückgabe true = pausiert: Empfang gesperrt, die genannten Timer aus,
     * Status 205 — die nutzende Klasse kehrt dann sofort zurück.
     *
     * @param string[] $timer alle Timer der Instanz außer „Lizenz“ und „Anmeldung“
     */
    protected function lizenzAnwenden(array $timer): bool
    {
        $this->lizenzCache = null;
        $info = $this->lizenzInfo();
        $this->WriteAttributeString('LizenzZustand', (string)$info['state']);
        $this->SetTimerInterval('Lizenz', self::$LIZENZ_TAKT * 1000);
        $this->lizenzAndereWecken($info);
        if ($info['licensed']) {
            return false;
        }
        $this->SetReceiveDataFilter(FrigateHubTopics::sperrfilter());
        foreach ($timer as $name) {
            $this->SetTimerInterval($name, 0);
        }
        $this->lizenzStoerungMelden();
        $this->SetStatus(self::$LIZENZ_STATUS);
        $this->SendDebug('Lizenz', 'pausiert: ' . $info['reason'], 0);
        return true;
    }

    /** Pause sichtbar für Alarmketten: „Kamera online“ bzw. „Aufnahme in Ordnung“ auf false (Störung). */
    private function lizenzStoerungMelden(): void
    {
        foreach (['Online', 'AufnahmeOk'] as $ident) {
            if (@$this->GetIDForIdent($ident) !== false) {
                $this->SetValue($ident, false);
            }
        }
        if (@$this->GetIDForIdent('Aufnahmezustand') !== false) {
            $this->SetValue('Aufnahmezustand', FrigateHubText::t('FrigateHub paused: license required'));
        }
    }

    /**
     * Wurde hier ein gültiger Schlüssel eingetragen, warten pausierte FrigateHub-Instanzen nicht bis zu einer Stunde:
     * sie prüfen sofort neu (nur Instanzen dieser Bibliothek, rein über ihre eigene öffentliche Funktion).
     */
    private function lizenzAndereWecken(array $info): void
    {
        if (!$info['licensed'] || trim($this->ReadPropertyString('LicenseKey')) === '') {
            return;
        }
        foreach ([self::$LIZENZ_KAMERA_GUID => 'FRIG_LizenzPruefen', self::$LIZENZ_SERVER_GUID => 'FRIGS_LizenzPruefen'] as $guid => $fn) {
            foreach (IPS_GetInstanceListByModuleID($guid) as $id) {
                if ($id !== $this->InstanceID && function_exists($fn) && (int)(IPS_GetInstance($id)['InstanceStatus'] ?? 0) === self::$LIZENZ_STATUS) {
                    @$fn($id);
                }
            }
        }
    }

    /**
     * <Präfix>_LizenzPruefen($id), stündlich: Lage neu bewerten, beim Wechsel zwischen Pause und Betrieb die Instanz
     * neu einrichten, fällige Hinweise verschicken. Rückgabe: Text fürs Formular.
     */
    public function LizenzPruefen(): string
    {
        $this->lizenzCache = null;
        $info = $this->lizenzInfo();
        if (!method_exists($this, 'pushZiele')) {
            return $this->lizenzStatuszeile($info);   // Konfigurator: zeigt nur an, pausiert nicht
        }
        $warPausiert = $this->ReadAttributeString('LizenzZustand') === 'paused';
        if ($warPausiert === $info['licensed']) {
            // Wechsel Pause ↔ Betrieb: alles neu einrichten (Filter, Timer, Status).
            $this->ApplyChanges();
        } else {
            $this->WriteAttributeString('LizenzZustand', (string)$info['state']);
        }
        $this->lizenzMelden($info);
        $text = $this->lizenzStatuszeile($info);
        $this->UpdateFormField('LicenseStatusLine', 'caption', $text);
        return $text;
    }

    /**
     * Die Instanz, die Hinweise verschickt: die erste (Server vor Kameras, dann nach ID) mit eingetragenen Meldezielen,
     * sonst die erste überhaupt (dann nur Protokoll). So kommt jeder Hinweis genau einmal.
     */
    private static function lizenzSprecher(): int
    {
        $alle = [];
        foreach ([self::$LIZENZ_SERVER_GUID, self::$LIZENZ_KAMERA_GUID] as $guid) {
            $ids = IPS_GetInstanceListByModuleID($guid);
            sort($ids);
            $alle = array_merge($alle, $ids);
        }
        foreach ($alle as $id) {
            $ziele = json_decode((string)@IPS_GetProperty($id, 'PushZiele'), true);
            if (is_array($ziele) && $ziele !== []) {
                return $id;
            }
        }
        return $alle[0] ?? 0;
    }

    /** Push 7 Tage vor Ende der Probezeit und am Tag der Pause — je Probezeit einmal, nur vom Sprecher. */
    private function lizenzMelden(array $info): void
    {
        if (!in_array($info['state'], ['trial', 'paused'], true) || self::lizenzSprecher() !== $this->InstanceID) {
            return;
        }
        $seit = $this->ReadAttributeInteger('LicenseSince');
        $gemeldet = json_decode($this->ReadAttributeString('LizenzMeldungen'), true);
        $gemeldet = is_array($gemeldet) ? $gemeldet : [];
        if ($info['state'] === 'paused') {
            $art = 'pause';
            $text = FrigateHubText::t('FrigateHub is paused: more than %d cameras need a license for commercial use. Frigate itself keeps alerting. Contact: %s', self::$LIZENZ_GRENZE, self::$LIZENZ_KONTAKT);
        } elseif ((int)$info['daysLeft'] <= 7) {
            $art = 'warnung';
            $text = FrigateHubText::t('FrigateHub pauses in %d days: more than %d cameras need a license for commercial use. Frigate itself keeps alerting. Contact: %s', (int)$info['daysLeft'], self::$LIZENZ_GRENZE, self::$LIZENZ_KONTAKT);
        } else {
            return;
        }
        if ((int)($gemeldet[$art] ?? 0) === $seit) {
            return;
        }
        $gemeldet[$art] = $seit;
        $this->WriteAttributeString('LizenzMeldungen', (string)json_encode($gemeldet));
        $titel = FrigateHubText::t('FrigateHub: license required');
        $this->LogMessage($titel . ' — ' . $text, KL_WARNING);
        if ($this->pushZiele() !== []) {
            $this->pushSenden('⛔ ' . $titel, $text);
        }
    }
}
