<?php
/**
 * Chiffrement Web Push aes128gcm (RFC 8291) — sans dépendance Composer.
 */
class PfWebPushCrypto
{
    public static function b64urlDecode(string $data): string
    {
        $remainder = strlen($data) % 4;
        if ($remainder) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        $bin = base64_decode(strtr($data, '-_', '+/'), true);
        return $bin === false ? '' : $bin;
    }

    public static function b64urlEncode(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    /**
     * @return array{body:string,contentEncoding:string}|null
     */
    public static function encryptAes128Gcm(string $payload, string $p256dhB64, string $authB64): ?array
    {
        if ($payload === '' || !function_exists('openssl_pkey_new') || !function_exists('openssl_pkey_derive')) {
            return null;
        }
        $userPublic = self::b64urlDecode($p256dhB64);
        $authSecret = self::b64urlDecode($authB64);
        if (strlen($userPublic) !== 65 || $userPublic[0] !== "\x04" || strlen($authSecret) !== 16) {
            return null;
        }

        $local = openssl_pkey_new([
            'curve_name' => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ]);
        if (!$local) {
            return null;
        }
        $localDetails = openssl_pkey_get_details($local);
        if (!is_array($localDetails) || empty($localDetails['ec']['x']) || empty($localDetails['ec']['y'])) {
            return null;
        }
        $localPublic = "\x04" . $localDetails['ec']['x'] . $localDetails['ec']['y'];
        if (strlen($localPublic) !== 65) {
            return null;
        }

        $userPem = self::publicKeyToPem($userPublic);
        $userKey = openssl_pkey_get_public($userPem);
        if (!$userKey) {
            return null;
        }
        $shared = openssl_pkey_derive($userKey, $local);
        if ($shared === false || $shared === '') {
            return null;
        }

        $keyInfo = "WebPush: info\0" . $userPublic . $localPublic;
        $ikm = self::hkdf($authSecret, $shared, $keyInfo, 32);
        if ($ikm === '') {
            return null;
        }

        $salt = random_bytes(16);
        $cek = self::hkdf($salt, $ikm, "Content-Encoding: aes128gcm\0", 16);
        $nonce = self::hkdf($salt, $ikm, "Content-Encoding: nonce\0", 12);
        if ($cek === '' || $nonce === '') {
            return null;
        }

        /* Padding delimiter 0x02 (RFC 8291) — pas de padding supplémentaire */
        $plaintext = $payload . "\x02";
        $tag = '';
        $cipher = openssl_encrypt($plaintext, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($cipher === false || strlen($tag) !== 16) {
            return null;
        }

        /* Content-Coding Header (RFC 8188 / 8291) */
        $rs = 4096;
        $header = $salt . pack('N', $rs) . chr(strlen($localPublic)) . $localPublic;
        return [
            'body' => $header . $cipher . $tag,
            'contentEncoding' => 'aes128gcm',
        ];
    }

    private static function hkdf(string $salt, string $ikm, string $info, int $length): string
    {
        $prk = hash_hmac('sha256', $ikm, $salt, true);
        $t = '';
        $okm = '';
        $block = 0;
        while (strlen($okm) < $length) {
            $block++;
            $t = hash_hmac('sha256', $t . $info . chr($block), $prk, true);
            $okm .= $t;
        }
        return substr($okm, 0, $length);
    }

    private static function publicKeyToPem(string $uncompressed65): string
    {
        /* SubjectPublicKeyInfo for P-256 uncompressed point */
        $der = hex2bin(
            '3059301306072a8648ce3d020106082a8648ce3d030107034200'
        );
        if ($der === false) {
            return '';
        }
        $der .= $uncompressed65;
        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }
}
