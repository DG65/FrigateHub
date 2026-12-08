<?php

declare(strict_types=1);

require_once __DIR__ . '/FrigateHubPvSchnee.php';
require_once __DIR__ . '/FrigateHubTopics.php';

/**
 * Schnee auf den PV-Modulen (0.37.0) für FrigateHubKamera. Rechnung in libs/FrigateHubPvSchnee.php.
 * Der Nutzer zeichnet in Frigate eine Zone um die Module und wählt sie hier aus. Alle 5 Minuten wird
 * das Livebild ausgewertet; die Server-Instanz sammelt die Ergebnisse aller Kameras in
 * FRIGS_GetObservations() (Vertrag `observation` 1.0, Code `snow_pv`).
 *
 * Erwartet aus der Klasse: kamera(), apiUrl(), apiRoh(), apiHolen(), variableAnlegen(), zonen(), anzeigeStufen().
 */
trait FrigateHubKameraPvSchnee
{
    protected function pvSchneeRegistrieren(): void
    {
        $this->RegisterPropertyString('PvZone', '');
        $this->RegisterAttributeString('PvSchnee', '{}');
        $this->RegisterAttributeString('PvFlaeche', '{}');
        $this->RegisterAttributeString('PvFlaecheId', '');
        $this->RegisterTimer('PvSchnee', 0, 'FRIG_PvSchneePruefen($_IPS[\'TARGET\']);');
    }

    protected function pvSchneeUebernehmen(): void
    {
        $zone = $this->pvZone();
        if ($zone === '') {
            $this->SetTimerInterval('PvSchnee', 0);
            return;
        }
        if ($this->ReadAttributeString('PvFlaecheId') === '') {
            // stabile Flächen-ID (Konzept 8.2): einmal vergeben, übersteht Umbenennen der Zone
            $this->WriteAttributeString('PvFlaecheId', bin2hex(random_bytes(3)));
        }
        $f = json_decode($this->ReadAttributeString('PvFlaeche'), true);
        if (($f['zone'] ?? null) !== $zone) {
            // andere Zone gewählt: alter Zustand gilt nicht mehr
            $this->WriteAttributeString('PvSchnee', '{}');
        }
        $this->variableAnlegen('SchneePV', FrigateHubText::t('Snow on PV modules'), VARIABLETYPE_INTEGER, self::anzeigeStufen([
            FrigateHubPvSchnee::FREI      => FrigateHubText::t('clear'),
            FrigateHubPvSchnee::TEILWEISE => FrigateHubText::t('partly covered'),
            FrigateHubPvSchnee::BEDECKT   => FrigateHubText::t('covered'),
        ]), self::POS_SENSOR + 95);
        $this->SetTimerInterval('PvSchnee', $this->kamera() !== '' && $this->apiUrl() !== '' ? FrigateHubPvSchnee::TAKT * 1000 : 0);
    }

    /** FRIG_PvSchneePruefen($id): Livebild auswerten (Timer alle 5 min, auch von Hand). Liefert den Klartext. */
    public function PvSchneePruefen(): string
    {
        $zone = $this->pvZone();
        if ($zone === '') {
            return FrigateHubText::t('ℹ️ Choose a Frigate zone around the PV modules first.');
        }
        if ($this->kamera() === '' || $this->apiUrl() === '') {
            return FrigateHubText::t('ℹ️ This needs the camera ID and the Frigate address.');
        }
        if (!function_exists('imagecreatefromstring')) {
            return FrigateHubText::t('⛔ Symcon has no image functions (PHP extension GD) — the check is not possible.');
        }
        $poly = $this->pvPolygon($zone);
        if ($poly === null) {
            return $this->pvStatusSetzen(FrigateHubText::t('⛔ Frigate has no zone "%s" with usable coordinates for this camera.', $zone));
        }
        $bild = $this->apiRoh('/api/' . rawurlencode($this->kamera()) . '/latest.jpg?' . FrigateHubTopics::hoehe(720), 'image/jpeg');
        $mess = $bild === null ? null : FrigateHubPvSchnee::messen($bild, $poly);
        $alt = json_decode($this->ReadAttributeString('PvSchnee'), true);
        $z = FrigateHubPvSchnee::bewerten(is_array($alt) ? $alt : [], $mess, time());
        $this->WriteAttributeString('PvSchnee', (string)json_encode($z));
        $this->SendDebug('PV-Schnee', (string)json_encode(['mess' => $mess, 'zustand' => $z]), 0);
        if ($z['grund'] === '' && @$this->GetIDForIdent('SchneePV') !== false && $this->GetValue('SchneePV') !== (int)$z['value']) {
            $this->SetValue('SchneePV', (int)$z['value']);
        }
        return $this->pvStatusSetzen($this->pvText($z));
    }

    /**
     * FRIG_PvBeobachtung($id): Fläche und aktuelle Beobachtung dieser Kamera für die Server-Instanz
     * (FRIGS_GetObservations). Leer, wenn keine PV-Zone gewählt ist.
     *
     * @return array{area?:array,perArea?:array|null}
     */
    public function PvBeobachtung(): array
    {
        if ($this->lizenzRuht()) {
            return [];
        }
        $zone = $this->pvZone();
        $id = $this->ReadAttributeString('PvFlaecheId');
        if ($zone === '' || $id === '') {
            return [];
        }
        $z = json_decode($this->ReadAttributeString('PvSchnee'), true);
        return [
            'area'    => ['areaId' => $id, 'areaType' => 'pv_modules', 'name' => $zone, 'instanceID' => $this->InstanceID],
            'perArea' => FrigateHubPvSchnee::flaechenWert(is_array($z) ? $z : [], $id, time()),
        ];
    }

    /** Beim Abgleich mit Frigate die Koordinaten der gewählten Zone mitnehmen (detect-Größe für Pixelangaben). */
    protected function pvFlaecheLernen(array $kameraConfig): void
    {
        $zone = $this->pvZone();
        if ($zone === '') {
            return;
        }
        $koord = $kameraConfig['zones'][$zone]['coordinates'] ?? null;
        $poly = $koord === null ? null : FrigateHubPvSchnee::polygon($koord,
            (int)($kameraConfig['detect']['width'] ?? 0) ?: null, (int)($kameraConfig['detect']['height'] ?? 0) ?: null);
        $this->WriteAttributeString('PvFlaeche', (string)json_encode(['zone' => $zone, 'poly' => $poly]));
    }

    private function pvZone(): string
    {
        return trim($this->ReadPropertyString('PvZone'));
    }

    /** Vieleck der Zone; fehlt es oder gehört es zu einer anderen Zone, einmal bei Frigate nachfragen. */
    private function pvPolygon(string $zone): ?array
    {
        $f = json_decode($this->ReadAttributeString('PvFlaeche'), true);
        if (($f['zone'] ?? null) !== $zone || !is_array($f['poly'] ?? null)) {
            $config = $this->apiHolen('/api/config');
            if (is_array($config['cameras'][$this->kamera()] ?? null)) {
                $this->pvFlaecheLernen($config['cameras'][$this->kamera()]);
                $f = json_decode($this->ReadAttributeString('PvFlaeche'), true);
            }
        }
        return is_array($f['poly'] ?? null) && count($f['poly']) >= 3 ? $f['poly'] : null;
    }

    private function pvText(array $z): string
    {
        $stufen = [FrigateHubText::t('clear'), FrigateHubText::t('partly covered'), FrigateHubText::t('covered')];
        $zeit = date(FrigateHubText::t('Y-m-d H:i:s'));
        if ($z['grund'] !== '') {
            $grund = ['no image' => FrigateHubText::t('no image from Frigate'), 'infrared image (night)' => FrigateHubText::t('infrared image (night)'),
                'too dark' => FrigateHubText::t('too dark')][$z['grund']] ?? $z['grund'];
            return 'ℹ️ ' . FrigateHubText::t('%s: not assessable (%s) — no observation until the next daylight check.', $zeit, $grund);
        }
        return (int)$z['value'] === FrigateHubPvSchnee::FREI ? '✅ ' . FrigateHubText::t('%s: modules %s (white share %s %%, certainty %s).', $zeit, $stufen[0],
            number_format((float)$z['weiss'] * 100, 0), number_format((float)$z['confidence'], 2))
            : '❄️ ' . FrigateHubText::t('%s: modules %s (white share %s %%, certainty %s).', $zeit, $stufen[(int)$z['value']],
            number_format((float)$z['weiss'] * 100, 0), number_format((float)$z['confidence'], 2));
    }

    private function pvStatusSetzen(string $text): string
    {
        $this->SetBuffer('PvStatus', $text);
        $this->UpdateFormField('PvStatus', 'caption', $text);
        return $text;
    }

    /** Formular-Panel. */
    protected function pvSchneePanel(): array
    {
        $optionen = [['caption' => FrigateHubText::t('(off)'), 'value' => '']];
        $zonen = $this->zonen();
        $gewaehlt = $this->pvZone();
        if ($gewaehlt !== '' && !in_array($gewaehlt, $zonen, true)) {
            $zonen[] = $gewaehlt;
        }
        foreach ($zonen as $z) {
            $optionen[] = ['caption' => $z, 'value' => $z];
        }
        $status = $this->GetBuffer('PvStatus');
        return [
            'type' => 'ExpansionPanel', 'expanded' => false, 'caption' => '❄️  Snow on PV modules',
            'items' => [
                ['type' => 'Label', 'caption' => 'For cameras that see PV modules: reports whether snow lies on them (clear / partly / covered). Other modules can use it, e.g. the PV forecast via FRIGS_GetObservations of the server instance.'],
                ['type' => 'Select', 'name' => 'PvZone', 'caption' => 'PV modules: Frigate zone', 'options' => $optionen],
                ['type' => 'Label', 'name' => 'PvZoneHint', 'caption' => 'Draw a zone tightly around the modules in Frigate (Settings → Masks/Zones, no objects needed), then "Query state now" here and select it.'],
                ['type' => 'Label', 'caption' => 'Checked every 5 minutes, only in the color image with enough light. At night (infrared) and at dusk there is no observation — it is missing rather than reporting "clear". The thresholds are cautious defaults and not yet verified on real snow images; feedback with a picture is very welcome in the forum.'],
                ['type' => 'Label', 'name' => 'PvStatus', 'caption' => $status !== '' ? $status : FrigateHubText::t('Not checked yet.')],
                ['type' => 'Button', 'caption' => 'Check now', 'onClick' => 'echo FRIG_PvSchneePruefen($id);'],
            ],
        ];
    }
}
