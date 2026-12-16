<?php

namespace App\Services\Mon\Concerns;

/**
 * Разбор XML статуса HP DesignJet (DevMgmt/ProductUsageDyn.xml и др.).
 */
trait ParsesHpDesignJetInkXml
{
    /**
     * @return array<string, int> цвет/слот => процент 0–100
     */
    protected function parseInkLevelsFromHpXml(string $xml): array
    {
        $out = [];
        $previous = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($doc === false) {
            return $out;
        }

        $nodes = $doc->xpath('//*[local-name()="Consumable"]');
        if (! is_array($nodes)) {
            return $out;
        }

        foreach ($nodes as $consumable) {
            $pctNodes = $consumable->xpath('.//*[local-name()="ConsumableRawPercentageLevelRemaining"]');
            $colorNodes = $consumable->xpath('.//*[local-name()="MarkerColor"]');
            $labelNodes = $consumable->xpath('.//*[local-name()="ConsumableLabelCode"]');

            $pct = isset($pctNodes[0]) ? (int) (string) $pctNodes[0] : null;
            if ($pct === null || $pct < 0 || $pct > 100) {
                continue;
            }

            $label = '';
            if (isset($colorNodes[0])) {
                $label = $this->normalizeHpInkColorKey((string) $colorNodes[0]);
            } elseif (isset($labelNodes[0])) {
                $label = $this->normalizeHpInkColorKey((string) $labelNodes[0]);
            }
            if ($label === '') {
                $label = 'slot_'.(count($out) + 1);
            }

            $out[$label] = $pct;
        }

        return $out;
    }

    protected function normalizeHpInkColorKey(string $raw): string
    {
        $s = mb_strtolower(trim($raw));
        if ($s === '') {
            return '';
        }

        return match (true) {
            str_contains($s, 'black') || $s === 'k' || str_contains($s, 'черн') => 'black',
            str_contains($s, 'cyan') || $s === 'c' || str_contains($s, 'голуб') => 'cyan',
            str_contains($s, 'magenta') || $s === 'm' || str_contains($s, 'пурпур') => 'magenta',
            str_contains($s, 'yellow') || $s === 'y' || str_contains($s, 'желт') || str_contains($s, 'жёлт') => 'yellow',
            default => preg_replace('/[^a-z0-9_]+/u', '_', $s) ?? $s,
        };
    }

    protected function fetchHpDesignJetXml(string $url): ?string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->httpTimeoutSeconds,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_HTTPHEADER => ['Accept: application/xml, text/xml, */*'],
            ];
            if ($this->httpUsername !== '' || $this->httpPassword !== '') {
                $opts[CURLOPT_HTTPAUTH] = CURLAUTH_ANY;
                $opts[CURLOPT_USERPWD] = $this->httpUsername.':'.$this->httpPassword;
            }
            curl_setopt_array($ch, $opts);
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($body !== false && $code >= 200 && $code < 400) {
                return (string) $body;
            }
        }

        $headers = "Accept: application/xml, text/xml, */*\r\n";
        if ($this->httpUsername !== '' || $this->httpPassword !== '') {
            $headers .= 'Authorization: Basic '.base64_encode($this->httpUsername.':'.$this->httpPassword)."\r\n";
        }
        $ctx = stream_context_create([
            'http' => ['timeout' => $this->httpTimeoutSeconds, 'header' => $headers],
            'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
        ]);
        $body = @file_get_contents($url, false, $ctx);

        return is_string($body) && $body !== '' ? $body : null;
    }
}
