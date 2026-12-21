<?php
/**
 * Client Duffel REST v2 — le jeton ne quitte jamais le serveur.
 */
class PfDuffel
{
    public static function cfg(): array
    {
        $file = dirname(__DIR__) . '/config/config.php';
        $c = [];
        if (is_file($file)) {
            try {
                $raw = require $file;
                if (is_array($raw)) {
                    $c = $raw;
                }
            } catch (Throwable $e) {
                $c = [];
            }
        }
        $d = isset($c['duffel']) && is_array($c['duffel']) ? $c['duffel'] : [];
        $token = trim((string) ($d['token'] ?? getenv('DUFFEL_ACCESS_TOKEN') ?: ''));
        return [
            'token' => $token,
            'base' => rtrim((string) ($d['base'] ?? 'https://api.duffel.com'), '/'),
            'version' => (string) ($d['version'] ?? 'v2'),
        ];
    }

    /**
     * @return array{ok:bool,status:int,data:?array,errors:array}
     */
    public static function request(string $method, string $path, ?array $body = null, array $query = []): array
    {
        $cfg = self::cfg();
        if ($cfg['token'] === '') {
            return ['ok' => false, 'status' => 0, 'data' => null, 'errors' => [['message' => 'Jeton Duffel manquant (config).']]];
        }
        $url = $cfg['base'] . '/' . ltrim($path, '/');
        if ($query) {
            $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($query);
        }
        $ch = curl_init($url);
        $headers = [
            'Accept: application/json',
            'Duffel-Version: ' . $cfg['version'],
            'Authorization: Bearer ' . $cfg['token'],
        ];
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_ENCODING => '',
        ];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $opts[CURLOPT_HTTPHEADER] = $headers;
            $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE);
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            return ['ok' => false, 'status' => 0, 'data' => null, 'errors' => [['message' => 'Réseau Duffel : ' . $cerr]]];
        }
        $json = json_decode((string) $raw, true);
        if (!is_array($json)) {
            return ['ok' => false, 'status' => $status, 'data' => null, 'errors' => [['message' => 'Réponse Duffel illisible.']]];
        }
        $errors = isset($json['errors']) && is_array($json['errors']) ? $json['errors'] : [];
        $ok = $status >= 200 && $status < 300 && $errors === [];
        return [
            'ok' => $ok,
            'status' => $status,
            'data' => isset($json['data']) ? $json['data'] : $json,
            'errors' => $errors,
        ];
    }

    public static function errorMessage(array $res): string
    {
        $err = $res['errors'][0] ?? null;
        if (is_array($err)) {
            $m = trim((string) ($err['message'] ?? ($err['title'] ?? '')));
            if ($m !== '') {
                return $m;
            }
        }
        return 'Recherche vols indisponible (HTTP ' . (int) ($res['status'] ?? 0) . ').';
    }

    /** @return list<array{iata:string,name:string,city:string}> */
    public static function places(string $q): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return [];
        }
        $res = self::request('GET', '/places/suggestions', null, ['query' => $q]);
        $out = [];
        $rows = [];
        if (isset($res['data']) && is_array($res['data'])) {
            $rows = $res['data'];
        }
        foreach ($rows as $p) {
            if (!is_array($p)) {
                continue;
            }
            $iata = strtoupper(trim((string) ($p['iata_code'] ?? '')));
            if ($iata === '') {
                continue;
            }
            $out[] = [
                'iata' => $iata,
                'name' => (string) ($p['name'] ?? $iata),
                'city' => (string) ($p['city_name'] ?? ($p['city']['name'] ?? '')),
            ];
        }
        return $out;
    }

    public static function searchOffers(string $origin, string $dest, string $date, int $adults, ?string $returnDate = null): array
    {
        $origin = strtoupper(trim($origin));
        $dest = strtoupper(trim($dest));
        if (preg_match('/([A-Z]{3})/', $origin, $m)) {
            $origin = $m[1];
        }
        if (preg_match('/([A-Z]{3})/', $dest, $m)) {
            $dest = $m[1];
        }
        if (strlen($origin) !== 3 || strlen($dest) !== 3) {
            throw new InvalidArgumentException('Indiquez des aéroports (code IATA à 3 lettres, ex. FIH, CDG).');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) < strtotime('today')) {
            throw new InvalidArgumentException('Date de départ invalide.');
        }
        $adults = max(1, min(9, $adults));
        $slices = [[
            'origin' => $origin,
            'destination' => $dest,
            'departure_date' => $date,
        ]];
        if ($returnDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $returnDate)) {
            $slices[] = [
                'origin' => $dest,
                'destination' => $origin,
                'departure_date' => $returnDate,
            ];
        }
        $passengers = [];
        for ($i = 0; $i < $adults; $i++) {
            $passengers[] = ['type' => 'adult'];
        }
        $res = self::request('POST', '/air/offer_requests', [
            'data' => [
                'slices' => $slices,
                'passengers' => $passengers,
                'cabin_class' => 'economy',
            ],
        ], [
            'return_offers' => 'true',
            'supplier_timeout' => 20000,
        ]);
        if (!$res['ok']) {
            throw new RuntimeException(self::errorMessage($res));
        }
        $data = is_array($res['data']) ? $res['data'] : [];
        $offers = isset($data['offers']) && is_array($data['offers']) ? $data['offers'] : [];
        usort($offers, static function ($a, $b) {
            return ((float) ($a['total_amount'] ?? 0)) <=> ((float) ($b['total_amount'] ?? 0));
        });
        $offers = array_slice($offers, 0, 25);
        $list = [];
        foreach ($offers as $o) {
            if (!is_array($o)) {
                continue;
            }
            $list[] = self::summarizeOffer($o);
        }
        return [
            'request_id' => (string) ($data['id'] ?? ''),
            'offers' => $list,
        ];
    }

    /** @param array<string,mixed> $o */
    public static function summarizeOffer(array $o): array
    {
        $slices = isset($o['slices']) && is_array($o['slices']) ? $o['slices'] : [];
        $legs = [];
        foreach ($slices as $sl) {
            $segs = isset($sl['segments']) && is_array($sl['segments']) ? $sl['segments'] : [];
            $first = $segs[0] ?? [];
            $last = $segs ? $segs[count($segs) - 1] : [];
            $carrier = $first['marketing_carrier'] ?? ($first['operating_carrier'] ?? []);
            $legs[] = [
                'from' => (string) ($first['origin']['iata_code'] ?? ($sl['origin']['iata_code'] ?? '')),
                'to' => (string) ($last['destination']['iata_code'] ?? ($sl['destination']['iata_code'] ?? '')),
                'depart' => (string) ($first['departing_at'] ?? ''),
                'arrive' => (string) ($last['arriving_at'] ?? ''),
                'airline' => (string) ($carrier['name'] ?? ''),
                'airline_iata' => (string) ($carrier['iata_code'] ?? ''),
                'flight' => (string) (($carrier['iata_code'] ?? '') . ($first['marketing_carrier_flight_number'] ?? '')),
                'duration' => (string) ($sl['duration'] ?? ''),
                'stops' => max(0, count($segs) - 1),
            ];
        }
        $passengers = [];
        foreach (isset($o['passengers']) && is_array($o['passengers']) ? $o['passengers'] : [] as $p) {
            if (is_array($p) && !empty($p['id'])) {
                $passengers[] = (string) $p['id'];
            }
        }
        return [
            'id' => (string) ($o['id'] ?? ''),
            'amount' => (string) ($o['total_amount'] ?? ''),
            'currency' => (string) ($o['total_currency'] ?? ''),
            'expires_at' => (string) ($o['expires_at'] ?? ''),
            'owner' => (string) (($o['owner']['name'] ?? '') ?: ''),
            'legs' => $legs,
            'passenger_ids' => $passengers,
        ];
    }

    /**
     * @param list<array{id:string,given_name:string,family_name:string,born_on:string,gender:string,title:string,email:string,phone:string}> $pax
     */
    public static function createOrder(string $offerId, array $pax): array
    {
        $offerId = trim($offerId);
        if ($offerId === '' || strpos($offerId, 'off_') !== 0) {
            throw new InvalidArgumentException('Offre invalide.');
        }
        $got = self::request('GET', '/air/offers/' . rawurlencode($offerId));
        if (!$got['ok'] || !is_array($got['data'])) {
            throw new RuntimeException(self::errorMessage($got));
        }
        $offer = $got['data'];
        $amount = (string) ($offer['total_amount'] ?? '');
        $currency = (string) ($offer['total_currency'] ?? '');
        $ids = [];
        foreach (isset($offer['passengers']) && is_array($offer['passengers']) ? $offer['passengers'] : [] as $p) {
            if (is_array($p) && !empty($p['id'])) {
                $ids[] = (string) $p['id'];
            }
        }
        if ($ids === [] || count($pax) < count($ids)) {
            throw new InvalidArgumentException('Renseignez les passagers (un par siège).');
        }
        $passengers = [];
        foreach ($ids as $i => $pid) {
            $row = $pax[$i];
            $passengers[] = [
                'id' => $pid,
                'given_name' => trim((string) $row['given_name']),
                'family_name' => trim((string) $row['family_name']),
                'born_on' => (string) $row['born_on'],
                'gender' => (string) $row['gender'],
                'title' => (string) $row['title'],
                'email' => (string) $row['email'],
                'phone_number' => (string) $row['phone'],
            ];
        }
        $res = self::request('POST', '/air/orders', [
            'data' => [
                'selected_offers' => [$offerId],
                'passengers' => $passengers,
                'payments' => [[
                    'type' => 'balance',
                    'amount' => $amount,
                    'currency' => $currency,
                ]],
                'type' => 'instant',
            ],
        ]);
        if (!$res['ok']) {
            throw new RuntimeException(self::errorMessage($res));
        }
        $ord = is_array($res['data']) ? $res['data'] : [];
        return [
            'id' => (string) ($ord['id'] ?? ''),
            'booking_reference' => (string) ($ord['booking_reference'] ?? ''),
            'amount' => $amount,
            'currency' => $currency,
        ];
    }
}
