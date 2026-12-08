<?php

declare(strict_types=1);

/**
 * Schnee auf den PV-Modulen (0.37.0) — reines PHP, vom Prüfstand direkt aufgerufen.
 *
 * Konzept: Nextcloud/Claude/FrigateHub-Umweltbeobachtung-Konzept.md, Abschnitte 4 (Stufe 1, nur
 * „Schnee auf PV-Modulen“), 8.2 (Vertrag `observation` 1.0) und 9.2 (Wunsch der Prognose).
 *
 * Fläche: eine Frigate-Zone, die der Nutzer um die Module zeichnet (Koordinaten aus /api/config,
 * normiert 0–1; ältere Frigate-Fassungen schreiben Pixel, dann wird über detect.width/height normiert).
 * Messung: Anteil „weißer“ Pixel in der Zone (hell und farblos). Module sind von Natur aus dunkel,
 * Schnee hell und farblos. Beurteilt wird nur im Farbbild bei ausreichend Licht; nachts (Infrarot)
 * oder in der Dämmerung entsteht keine Beobachtung — sie fehlt dann, statt „frei“ zu melden.
 *
 * Schwellen sind vorsichtige Standardwerte, NICHT an echten Schneebildern gemessen (Stand 08.12.2026,
 * Dietmar hat keine Kamera mit Dachblick). `calibrated` bleibt deshalb false.
 */
final class FrigateHubPvSchnee
{
    public const FREI = 0;
    public const TEILWEISE = 1;
    public const BEDECKT = 2;

    /** Prüftakt in Sekunden und Gültigkeit einer Prüfung (Takt × 3, Konzept 8.2). */
    public const TAKT = 300;
    public const GUELTIG = 900;

    /** Breite des verkleinerten Bildes für die Messung. */
    private const BREITE = 240;
    /** Weiß: Helligkeit (0–255) mindestens und Buntheit (max − min) höchstens. */
    private const WEISS_HELL = 150;
    private const WEISS_BUNT = 40;
    /** Anteil weißer Pixel: ab TEIL teilweise, ab VOLL bedeckt. */
    private const TEIL = 0.2;
    private const VOLL = 0.6;
    /** Farbbild ab dieser Buntheit des ganzen Bildes (Bildprüfung: Infrarot 0–3,5, Tag 8–16). */
    private const FARBE_MIN = 6.0;
    /** Mindesthelligkeit des ganzen Bildes, sonst zu dunkel (Dämmerung). */
    private const HELL_MIN = 50.0;
    /** So viele gleiche Ergebnisse nacheinander, bevor die Stufe wechselt (gegen Spiegelungen, Vögel …). */
    private const BESTAETIGEN = 2;

    /**
     * Zonen-Koordinaten aus Frigates Konfiguration → Punkte [[x, y], …] normiert 0–1, oder null.
     *
     * @param string|array $koordinaten "x1,y1,x2,y2,…" oder Liste solcher Texte/Zahlen
     */
    public static function polygon($koordinaten, ?int $breite = null, ?int $hoehe = null): ?array
    {
        if (is_array($koordinaten)) {
            $koordinaten = implode(',', array_map(fn ($t) => is_array($t) ? implode(',', $t) : (string)$t, $koordinaten));
        }
        $zahlen = array_values(array_filter(array_map('trim', explode(',', (string)$koordinaten)), fn ($t) => $t !== ''));
        if (count($zahlen) < 6 || count($zahlen) % 2 !== 0) {
            return null;
        }
        foreach ($zahlen as $t) {
            if (!is_numeric($t)) {
                return null;
            }
        }
        $zahlen = array_map('floatval', $zahlen);
        if (max($zahlen) > 1.0) {
            // Pixel-Koordinaten (ältere Frigate-Fassungen): nur mit bekannter Bildgröße umrechenbar
            if (($breite ?? 0) <= 0 || ($hoehe ?? 0) <= 0) {
                return null;
            }
        }
        $punkte = [];
        for ($i = 0; $i < count($zahlen); $i += 2) {
            $x = $zahlen[$i];
            $y = $zahlen[$i + 1];
            if (max($zahlen) > 1.0) {
                $x /= $breite;
                $y /= $hoehe;
            }
            $punkte[] = [max(0.0, min(1.0, $x)), max(0.0, min(1.0, $y))];
        }
        return $punkte;
    }

    /** Liegt der Punkt (normiert) im Vieleck? Strahlverfahren. */
    public static function innen(float $x, float $y, array $poly): bool
    {
        $innen = false;
        $n = count($poly);
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            [$xi, $yi] = $poly[$i];
            [$xj, $yj] = $poly[$j];
            if (($yi > $y) !== ($yj > $y) && $x < ($xj - $xi) * ($y - $yi) / (($yj - $yi) ?: 1e-12) + $xi) {
                $innen = !$innen;
            }
        }
        return $innen;
    }

    /**
     * Kennzahlen eines JPEG für die Zone, oder null (kein Bild, keine Bildfunktionen, Zone leer).
     *
     * @return array{farbe:float,hell:float,weiss:float,pixel:int}|null
     */
    public static function messen(string $jpeg, array $poly): ?array
    {
        if (!function_exists('imagecreatefromstring') || $jpeg === '' || count($poly) < 3) {
            return null;
        }
        $bild = @imagecreatefromstring($jpeg);
        if ($bild === false) {
            return null;
        }
        $w = self::BREITE;
        $h = max(1, (int)round(imagesy($bild) * $w / max(1, imagesx($bild))));
        $klein = imagecreatetruecolor($w, $h);
        imagecopyresampled($klein, $bild, 0, 0, 0, 0, $w, $h, imagesx($bild), imagesy($bild));
        $farbe = 0.0;
        $hell = 0.0;
        $pixel = 0;
        $weiss = 0;
        // Rahmen der Zone, damit nicht jedes Pixel gegen das Vieleck geprüft wird
        $xs = array_column($poly, 0);
        $ys = array_column($poly, 1);
        $x0 = (int)floor(min($xs) * $w);
        $x1 = (int)ceil(max($xs) * $w);
        $y0 = (int)floor(min($ys) * $h);
        $y1 = (int)ceil(max($ys) * $h);
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $rgb = imagecolorat($klein, $x, $y);
                $r = ($rgb >> 16) & 255;
                $g = ($rgb >> 8) & 255;
                $b = $rgb & 255;
                $hell += 0.299 * $r + 0.587 * $g + 0.114 * $b;
                $farbe += (abs($r - $g) + abs($g - $b) + abs($r - $b)) / 3;
                if ($x < $x0 || $x > $x1 || $y < $y0 || $y > $y1 || !self::innen(($x + 0.5) / $w, ($y + 0.5) / $h, $poly)) {
                    continue;
                }
                $pixel++;
                $l = 0.299 * $r + 0.587 * $g + 0.114 * $b;
                if ($l >= self::WEISS_HELL && max($r, $g, $b) - min($r, $g, $b) <= self::WEISS_BUNT) {
                    $weiss++;
                }
            }
        }
        if ($pixel === 0) {
            return null;
        }
        $alle = $w * $h;
        return ['farbe' => round($farbe / $alle, 1), 'hell' => round($hell / $alle, 1), 'weiss' => round($weiss / $pixel, 3), 'pixel' => $pixel];
    }

    /** Ist das Bild beurteilbar? Liefert null oder den Grund, warum nicht (englisch, für t()). */
    public static function nichtBeurteilbar(array $mess): ?string
    {
        if ($mess['farbe'] < self::FARBE_MIN) {
            return 'infrared image (night)';
        }
        if ($mess['hell'] < self::HELL_MIN) {
            return 'too dark';
        }
        return null;
    }

    /** Stufe und Sicherheit aus dem Weiß-Anteil. @return array{0:int,1:float} */
    public static function stufe(float $weiss): array
    {
        if ($weiss >= self::VOLL) {
            return [self::BEDECKT, round(min(0.95, 0.7 + ($weiss - self::VOLL) / (1 - self::VOLL) * 0.25), 2)];
        }
        if ($weiss < self::TEIL) {
            return [self::FREI, round(min(0.95, 0.7 + (self::TEIL - $weiss) / self::TEIL * 0.25), 2)];
        }
        return [self::TEILWEISE, 0.6];
    }

    /**
     * Eine Prüfung in den Zustand einrechnen. $mess = null oder nicht beurteilbar: Zustand bleibt,
     * checkedAt wird NICHT erneuert (die Beobachtung veraltet und fällt nach validUntil weg).
     *
     * Zustand: value, since, checkedAt, confidence, clearedAt, kandidat, kandidatZahl, weiss, grund.
     */
    public static function bewerten(array $z, ?array $mess, int $jetzt): array
    {
        if ($mess === null) {
            $z['grund'] = 'no image';
            return $z;
        }
        $grund = self::nichtBeurteilbar($mess);
        if ($grund !== null) {
            $z['grund'] = $grund;
            return $z;
        }
        [$stufe, $sicher] = self::stufe((float)$mess['weiss']);
        $z['grund'] = '';
        $z['weiss'] = (float)$mess['weiss'];
        $alt = isset($z['value']) ? (int)$z['value'] : null;
        $frisch = $alt === null || (int)($z['checkedAt'] ?? 0) < $jetzt - self::GUELTIG;
        if ($alt === null) {
            // Erste Prüfung: sofort übernehmen, aber bis zur Bestätigung mit gedämpfter Sicherheit
            $z['value'] = $stufe;
            $z['since'] = $jetzt;
            $z['confidence'] = round(min($sicher, 0.65), 2);
            $z['kandidat'] = $stufe;
            $z['kandidatZahl'] = 1;
        } elseif ($stufe === $alt) {
            $z['confidence'] = $sicher;
            $z['kandidat'] = $stufe;
            $z['kandidatZahl'] = self::BESTAETIGEN;
        } else {
            $zahl = (int)($z['kandidat'] ?? -1) === $stufe ? (int)($z['kandidatZahl'] ?? 0) + 1 : 1;
            $z['kandidat'] = $stufe;
            $z['kandidatZahl'] = $zahl;
            if ($zahl >= self::BESTAETIGEN || $frisch) {
                if ($stufe === self::FREI && $alt > self::FREI) {
                    $z['clearedAt'] = $jetzt;
                } elseif ($stufe > self::FREI) {
                    unset($z['clearedAt']);
                }
                $z['value'] = $stufe;
                $z['since'] = $jetzt;
                $z['confidence'] = $frisch && $zahl < self::BESTAETIGEN ? round(min($sicher, 0.65), 2) : $sicher;
            } else {
                // Abweichung noch unbestätigt: alter Wert bleibt, aber mit weniger Sicherheit
                $z['confidence'] = round(max(0.5, (float)($z['confidence'] ?? 0.6) - 0.15), 2);
            }
        }
        $z['checkedAt'] = $jetzt;
        return $z;
    }

    /**
     * Beobachtung `snow_pv` einer Fläche im Format von `perArea` (Vertrag observation 1.0), oder null,
     * wenn es keine gültige gibt (nie geprüft, veraltet).
     */
    public static function flaechenWert(array $z, string $areaId, int $jetzt): ?array
    {
        if (!isset($z['value'], $z['checkedAt']) || (int)$z['checkedAt'] + self::GUELTIG < $jetzt) {
            return null;
        }
        $o = [
            'areaId'     => $areaId,
            'value'      => (int)$z['value'],
            'confidence' => (float)$z['confidence'],
            'since'      => (int)$z['since'],
            'checkedAt'  => (int)$z['checkedAt'],
            'validUntil' => (int)$z['checkedAt'] + self::GUELTIG,
            'calibrated' => false,
        ];
        if ((int)$z['value'] === self::FREI && (int)($z['clearedAt'] ?? 0) > 0) {
            $o['clearedAt'] = (int)$z['clearedAt'];
        }
        return $o;
    }

    /**
     * Sammelwert über alle Flächen (Konzept 8.2: höchste Stufe zählt, bei gleicher Stufe die sicherere).
     *
     * @param array[] $flaechen Einträge aus flaechenWert()
     */
    public static function sammeln(array $flaechen): ?array
    {
        $flaechen = array_values(array_filter($flaechen, 'is_array'));
        if ($flaechen === []) {
            return null;
        }
        usort($flaechen, fn ($a, $b) => [$b['value'], $b['confidence']] <=> [$a['value'], $a['confidence']]);
        $top = $flaechen[0];
        $o = [
            'code'       => 'snow_pv',
            'value'      => $top['value'],
            'confidence' => $top['confidence'],
            'since'      => $top['since'],
            'checkedAt'  => max(array_column($flaechen, 'checkedAt')),
            'validUntil' => min(array_column($flaechen, 'validUntil')),
            'source'     => 'bild',
            'calibrated' => false,
            'perArea'    => $flaechen,
        ];
        if ($top['value'] === self::FREI) {
            $frei = array_filter(array_column($flaechen, 'clearedAt'));
            if ($frei !== []) {
                $o['clearedAt'] = max($frei);
            }
        }
        return $o;
    }
}
