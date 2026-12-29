<?php

declare(strict_types=1);

/**
 * Einrichtungsassistent des Konfigurators (0.40.0): MQTT → Adresse → Anmeldung → Ergebnis.
 *
 * Mehrseitige Popups gibt es ab Symcon 9.1, vorher bleibt das gewohnte Formular. Der Assistent speichert
 * keine Eigenschaft (Store-Regel): er füllt Adresse und Benutzer ins offene Formular, der Nutzer bestätigt
 * mit „Änderungen übernehmen“. Regeln aus SUITE.md „Einrichtungsassistent“: feste Seitenfolge, Seitenskripte
 * nur mit Variablen der eigenen Seite, alle Parameter ausgeschrieben, Zustand im Attribut AssistentEntwurf.
 *
 * Der Entwurf enthält nie das Passwort, nach der Anmeldung aber Frigates Zugangsschlüssel (wie das Attribut
 * ApiZugang) — deshalb wird er nach dem Abschluss geleert und nie ausgegeben.
 *
 * Braucht FrigateHubApi. Die FRIGC_Assistent*-Funktionen sind fürs Formular da, kein Vertrag.
 */
trait FrigateHubAssistent
{
    /** In Create() aufrufen. */
    protected function assistentRegistrieren(): void
    {
        $this->RegisterAttributeString('AssistentEntwurf', '{}');
    }

    private function assistentVerfuegbar(): bool
    {
        return version_compare((string)IPS_GetKernelVersion(), '9.1', '>=');
    }

    private function assistentLesen(): array
    {
        $e = json_decode($this->ReadAttributeString('AssistentEntwurf'), true);
        return is_array($e) ? $e : [];
    }

    private function assistentSchreiben(array $entwurf): void
    {
        $this->WriteAttributeString('AssistentEntwurf', (string)json_encode((object)$entwurf));
    }

    /** Formularteile: Popup (öffnet sich von selbst, solange keine Adresse gespeichert ist) und Knopf; [] vor Symcon 9.1. */
    private function assistentFormular(): array
    {
        if (!$this->assistentVerfuegbar()) {
            return [];
        }
        $adresse = trim((string)$this->ReadPropertyString('ApiUrl'));
        if ($adresse === '') {
            $this->assistentSchreiben([]);   // öffnet sich von selbst: neuer Durchgang
        }
        $label = fn (string $text): array => ['type' => 'Label', 'caption' => $text];
        $seiten = [
            [
                'name' => 'mqtt', 'caption' => FrigateHubText::t('Step 1 of 4 · MQTT'),
                'items' => [
                    $label(FrigateHubText::t('This assistant connects FrigateHub to Frigate. It only fills in the form — nothing is saved until you click “Apply changes” at the end.')),
                    $label($this->assistentMqttText()),
                    $label(FrigateHubText::t('Frigate sends its events by MQTT. Its configuration needs a section “mqtt” with “enabled: true”, “host” (the IP address of this MQTT server) and “port”; user and password only if the MQTT server requires them.')),
                ],
            ],
            [
                'name' => 'adresse', 'caption' => FrigateHubText::t('Step 2 of 4 · Frigate address'),
                'items' => [
                    $label(FrigateHubText::t('IP address or name of the computer Frigate runs on. Without a port the assistant tries port 5000 (without sign-in) and then 8971 (with sign-in).')),
                    ['type' => 'ValidationTextBox', 'name' => 'WizAdresse', 'caption' => FrigateHubText::t('Address, e.g. 192.168.1.20'), 'value' => $adresse],
                    $label(FrigateHubText::t('“Next” checks the connection, this can take a few seconds.')),
                ],
                'validate'  => 'return FRIGC_AssistentAdresse($id, (string)$WizAdresse);',
                'onConfirm' => 'FRIGC_AssistentAnmeldungZeigen($id);',
                'onUndo'    => '// Nichts rückgängig zu machen',
            ],
            [
                'name' => 'anmeldung', 'caption' => FrigateHubText::t('Step 3 of 4 · Sign-in'),
                'items' => [
                    ['type' => 'Label', 'name' => 'WizAnmeldeInfo', 'caption' => ''],
                    ['type' => 'ValidationTextBox', 'name' => 'WizBenutzer', 'caption' => FrigateHubText::t('Frigate user'), 'value' => (string)$this->ReadPropertyString('ApiBenutzer')],
                    ['type' => 'PasswordTextBox', 'name' => 'WizPasswort', 'caption' => FrigateHubText::t('Password (not stored)')],
                ],
                'validate'  => 'return FRIGC_AssistentAnmelden($id, (string)$WizBenutzer, (string)$WizPasswort);',
                'onConfirm' => 'FRIGC_AssistentErgebnisZeigen($id);',
                'onUndo'    => 'FRIGC_AssistentAnmeldungZeigen($id);',
            ],
            [
                'name' => 'ergebnis', 'caption' => FrigateHubText::t('Step 4 of 4 · Result'),
                'items' => [
                    ['type' => 'Label', 'name' => 'WizErgebnis', 'caption' => ''],
                    $label(FrigateHubText::t('“OK” fills in the form. Then click “Apply changes”; after that the cameras are in the list and can be created there.')),
                ],
                'nextPage'  => -1,
                'onConfirm' => 'echo FRIGC_AssistentUebernehmen($id);',
            ],
        ];
        return [
            'popup' => [
                'type' => 'PopupAlert', 'name' => 'Assistent', 'visible' => $adresse === '',
                'popup' => ['caption' => FrigateHubText::t('Setup assistant'), 'width' => '700px', 'closeCaption' => FrigateHubText::t('Cancel'),
                    'initialPage' => 'mqtt', 'pages' => $seiten],
            ],
            'knopf' => ['type' => 'Button', 'caption' => '🧙 Setup assistant', 'onClick' => 'FRIGC_AssistentOeffnen($id);'],
        ];
    }

    private function assistentMqttText(): string
    {
        $eltern = (int)(IPS_GetInstance($this->InstanceID)['ConnectionID'] ?? 0);
        if ($eltern === 0) {
            return FrigateHubText::t('⚠️ This configurator has no parent instance yet. Close the assistant and select the MQTT server Frigate sends to as the parent instance.');
        }
        return $this->HasActiveParent()
            ? FrigateHubText::t('✅ Connected to “%s”, the instance is active. Frigate must send to exactly this MQTT server.', IPS_GetName($eltern))
            : FrigateHubText::t('⚠️ Connected to “%s”, but that instance is not active. Cameras receive nothing until it runs.', IPS_GetName($eltern));
    }

    /** Knopf im Formular: immer ab Seite 1, alter Entwurf verworfen. */
    public function AssistentOeffnen(): void
    {
        $this->assistentSchreiben([]);
        $this->UpdateFormField('Assistent', 'popup.initialPage', 'mqtt');
        $this->UpdateFormField('Assistent', 'visible', true);
    }

    /**
     * Eingabe → Adressen in der Reihenfolge, in der sie versucht werden.
     *
     * @return string[]
     */
    private static function assistentKandidaten(string $eingabe): array
    {
        // Aus dem Browser kopierte Adressen haben oft noch einen Pfad („…:8971/review“): nur Host und Port zählen
        if (!preg_match('#^(?:(https?)://)?([^\s/:@?\#]+|\[[0-9a-f:.]+\])(?::(\d{1,5}))?(?:[/?\#]\S*)?$#i', trim($eingabe), $m)) {
            return [];
        }
        $schema = strtolower($m[1]);
        $host = $m[2];
        $port = $m[3] ?? '';
        if ($port === '') {
            // Mit Schema und ohne Port kann ein Reverse-Proxy davorstehen: erst die Adresse wie eingegeben
            return array_merge($schema !== '' ? [$schema . '://' . $host] : [], ['http://' . $host . ':5000', 'https://' . $host . ':8971']);
        }
        if ($port === '8971') {
            return ['https://' . $host . ':8971', 'http://' . $host . ':8971'];   // http nur, wenn TLS in Frigate abgeschaltet ist
        }
        if ($schema !== '') {
            return [$schema . '://' . $host . ':' . $port];
        }
        return ['http://' . $host . ':' . $port, 'https://' . $host . ':' . $port];
    }

    /** Seite „Adresse“, validate: '' = Frigate gefunden, sonst die Meldung (Symcon bleibt dann auf der Seite). */
    public function AssistentAdresse(string $Adresse): string
    {
        $kandidaten = self::assistentKandidaten($Adresse);
        if ($kandidaten === []) {
            return FrigateHubText::t('Please enter the address of Frigate, e.g. 192.168.1.20 or https://192.168.1.20:8971.');
        }
        $gruende = [];
        foreach ($kandidaten as $url) {
            $this->apiUrlEntwurf = $url;
            $zugang = $this->apiZugang();
            $a = $this->apiAnfrage('GET', '/api/version', array_merge(['Accept: text/plain'], self::assistentCookie($zugang)), null);
            $version = trim((string)$a['body']);
            $offen = $a['code'] === 200 && preg_match('/^\d+\.\d+/', $version) === 1;
            if ($offen || $a['code'] === 401) {
                $entwurf = ['url' => $url, 'anmeldung' => !$offen];
                if ($offen && $zugang !== null) {
                    $entwurf['zugang'] = $zugang;   // vorhandene Anmeldung an genau diesem Frigate gilt weiter
                }
                $alt = $this->assistentLesen();
                if (($alt['url'] ?? '') === $url && isset($alt['zugang'])) {
                    $entwurf = $alt;   // „Zurück“ und wieder „Weiter“ ohne Änderung: Anmeldung behalten
                }
                $this->apiUrlEntwurf = '';
                $this->assistentSchreiben($entwurf);
                return '';
            }
            $gruende[] = $url . ': ' . ($a['code'] === 0 ? ($a['fehler'] !== '' ? $a['fehler'] : FrigateHubText::t('no response'))
                : ($a['code'] === 200 ? FrigateHubText::t('answers, but is not Frigate') : 'HTTP ' . $a['code']));
        }
        $this->apiUrlEntwurf = '';
        return FrigateHubText::t('Frigate was not found: %s. Is the address correct, and is the port exposed in the Docker command?', implode('; ', $gruende));
    }

    /** Vor Seite „Anmeldung“: sagen, ob Benutzer und Passwort gebraucht werden. */
    public function AssistentAnmeldungZeigen(): void
    {
        $e = $this->assistentLesen();
        $url = (string)($e['url'] ?? '');
        if (isset($e['zugang'])) {
            $text = FrigateHubText::t('✅ Already signed in at %s. Leave the password empty and click “Next”.', $url);
        } elseif (!empty($e['anmeldung'])) {
            $text = FrigateHubText::t('🔑 Frigate at %s requires a sign-in. The password is only used for this sign-in and is not stored.', $url);
        } else {
            $text = FrigateHubText::t('✅ Frigate at %s works without sign-in. Leave both fields as they are and click “Next”.', $url);
        }
        $this->UpdateFormField('WizAnmeldeInfo', 'caption', $text);
    }

    /** Seite „Anmeldung“, validate: '' = weiter, sonst die Meldung. */
    public function AssistentAnmelden(string $Benutzer, string $Passwort): string
    {
        $e = $this->assistentLesen();
        if (empty($e['url'])) {
            return FrigateHubText::t('Please start the assistant again.');
        }
        if (empty($e['anmeldung']) && !isset($e['zugang'])) {
            return '';
        }
        if ($Passwort === '' && isset($e['zugang'])) {
            return '';
        }
        $this->apiUrlEntwurf = (string)$e['url'];
        [$zugang, $meldung, $ohne] = $this->anmeldeversuch(trim($Benutzer), $Passwort);
        $this->apiUrlEntwurf = '';
        if ($zugang !== null) {
            $e['zugang'] = $zugang;
        } elseif ($ohne) {
            $e['anmeldung'] = false;
            unset($e['zugang']);
        } else {
            return $meldung;
        }
        $this->assistentSchreiben($e);
        return '';
    }

    /** Vor Seite „Ergebnis“: Kameras und MQTT-Einstellung aus Frigates Konfiguration zeigen, Passwortfeld leeren. */
    public function AssistentErgebnisZeigen(): void
    {
        $this->UpdateFormField('WizPasswort', 'value', '');
        $e = $this->assistentLesen();
        $url = (string)($e['url'] ?? '');
        $this->apiUrlEntwurf = $url;
        $a = $this->apiAnfrage('GET', '/api/config', array_merge(['Accept: application/json'], self::assistentCookie($e['zugang'] ?? null)), null);
        $this->apiUrlEntwurf = '';
        $config = $a['code'] === 200 ? json_decode((string)$a['body'], true) : null;
        $zeilen = [FrigateHubText::t('🔗 Address: %s', $url)];
        if (isset($e['zugang']['benutzer'])) {
            $zeilen[] = FrigateHubText::t('🔑 Signed in as %s', (string)$e['zugang']['benutzer']);
        }
        if (!is_array($config)) {
            $zeilen[] = FrigateHubText::t('⚠️ The camera list could not be read (%s). You can still take over the address.', $a['code'] > 0 ? 'HTTP ' . $a['code'] : $a['fehler']);
        } else {
            $namen = array_column(FrigateHubTopics::kamerasAusConfig($config, null), 'name');
            $zeilen[] = $namen === []
                ? FrigateHubText::t('⚠️ Frigate has no cameras yet.')
                : FrigateHubText::t('📷 Cameras in Frigate (%d): %s', count($namen), implode(', ', array_slice($namen, 0, 12)) . (count($namen) > 12 ? ' …' : ''));
            if (($config['mqtt']['enabled'] ?? null) === false) {
                $zeilen[] = FrigateHubText::t('⛔ MQTT is switched off in Frigate — without it no events arrive. Set “mqtt: enabled: true” in Frigate and restart it.');
            } elseif (is_string($config['mqtt']['host'] ?? null) && $config['mqtt']['host'] !== '') {
                $zeilen[] = FrigateHubText::t('📡 Frigate sends by MQTT to %s — this must be the MQTT server of this configurator.', $config['mqtt']['host'] . ':' . (int)($config['mqtt']['port'] ?? 1883));
            }
        }
        if (!$this->HasActiveParent()) {
            $zeilen[] = $this->assistentMqttText();
        }
        $this->UpdateFormField('WizErgebnis', 'caption', implode("\n", $zeilen));
    }

    /** Letzte Seite „OK“: Adresse und Benutzer ins offene Formular, Zugangsschlüssel ins Attribut. */
    public function AssistentUebernehmen(): string
    {
        $e = $this->assistentLesen();
        $url = (string)($e['url'] ?? '');
        if ($url === '') {
            return FrigateHubText::t('⚠️ Nothing to take over — please start the assistant again.');
        }
        $geaendert = $url !== rtrim(trim((string)$this->ReadPropertyString('ApiUrl')), '/');
        $this->UpdateFormField('ApiUrl', 'value', $url);
        if (is_array($e['zugang'] ?? null)) {
            $benutzer = (string)$e['zugang']['benutzer'];
            $geaendert = $geaendert || $benutzer !== (string)$this->ReadPropertyString('ApiBenutzer');
            $this->UpdateFormField('ApiBenutzer', 'value', $benutzer);
            $this->apiUrlEntwurf = $url;   // der Schlüssel gehört zur neuen Adresse
            $this->zugangSpeichern($e['zugang']);
            $this->apiUrlEntwurf = '';
        }
        $this->assistentSchreiben([]);
        return $geaendert
            ? FrigateHubText::t('✅ The form is filled in. Now click “Apply changes” — after that the cameras appear in the list.')
            : FrigateHubText::t('✅ Address and user were already saved. Close the form and open it again to see the current camera list.');
    }

    /** @return string[] Cookie-Kopf zum Zugang oder [] */
    private static function assistentCookie(?array $zugang): array
    {
        return isset($zugang['cookie'], $zugang['token']) ? ['Cookie: ' . $zugang['cookie'] . '=' . $zugang['token']] : [];
    }
}
