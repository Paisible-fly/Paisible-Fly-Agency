<?php
/**
 * WhatsApp après une demande de passeport : un bloc, texte varié, bouton de vérification.
 */
class PfPasseportWaNotice
{
    public static function notify(string $phone, string $nom, string $type, string $price, string $nif, string $code): void
    {
        $code = strtoupper(trim($code));
        if (!preg_match('/^(PS|PB|PP|PC)-\d{3}-\d{3}$/', $code)) {
            return;
        }
        $phone = trim($phone);
        if ($phone === '') {
            return;
        }
        $meta = __DIR__ . '/PfWhatsAppMeta.php';
        if (!is_file($meta)) {
            return;
        }
        require_once $meta;
        if (!class_exists('PfWhatsAppMeta', false) || !method_exists('PfWhatsAppMeta', 'sendPassportConfirm')) {
            return;
        }
        $body = self::message($nom, $type, $price, $nif, $code);
        $url = 'https://paisiblefly.com/checking?code=' . rawurlencode($code);
        PfWhatsAppMeta::sendPassportConfirm($phone, $body, $url, $code, $nom);
    }

    private static function message(string $nom, string $type, string $price, string $nif, string $code): string
    {
        $nom = trim(preg_replace('/\s+/u', ' ', $nom) ?? $nom);
        if ($nom === '') {
            $nom = 'cher client';
        }
        $type = trim($type) !== '' ? trim($type) : 'Passeport';
        $amount = preg_replace('/\D+/', '', $price) ?? '';
        $prix = $amount !== '' ? ($amount . ' $') : trim($price);
        if ($prix === '') {
            $prix = 'le tarif indiqué';
        }
        $nif = strtoupper(trim(preg_replace('/\s+/', '', $nif) ?? ''));
        $hour = (int) (new DateTime('now', new DateTimeZone('Africa/Kinshasa')))->format('G');
        $greet = ($hour >= 18 || $hour < 5) ? 'Bonsoir' : 'Bonjour';
        $lines = array(
            $greet . ' ' . $nom . ', nous confirmons votre demande de passeport ' . $type . '. Le prix de ce service est de ' . $prix . '.',
            $greet . ' ' . $nom . ', votre demande de passeport ' . $type . ' est bien enregistrée. Ce service est à ' . $prix . '.',
            $greet . ' ' . $nom . ', nous avons reçu la demande de passeport ' . $type . '. Le montant de ce service s’élève à ' . $prix . '.',
            $greet . ' ' . $nom . ', la demande de passeport ' . $type . ' est confirmée. Le tarif de cette prestation est de ' . $prix . '.',
            $greet . ' ' . $nom . ', votre dossier de passeport ' . $type . ' est ouvert sous le numéro ' . $code . '. Le prix annoncé est de ' . $prix . '.',
            $greet . ' ' . $nom . ', nous accusons réception du passeport ' . $type . '. Vous trouverez le prix de ce service : ' . $prix . '.',
            $greet . ' ' . $nom . ', la formule ' . $type . ' de votre passeport est prise en compte. Ce service coûte ' . $prix . '.',
            $greet . ' ' . $nom . ', nous validons la demande de passeport ' . $type . ' pour le dossier ' . $code . '. Prix du service : ' . $prix . '.',
        );
        $pick = abs((int) crc32($code . '|' . $nom)) % count($lines);
        $text = $lines[$pick];
        if ($nif !== '') {
            $nifLines = array(
                ' Votre numéro NIF est ' . $nif . '.',
                ' Le NIF indiqué est ' . $nif . '.',
                ' Voici le NIF lié à cette demande : ' . $nif . '.',
                ' Conservez votre NIF ' . $nif . '.',
            );
            $text .= $nifLines[$pick % count($nifLines)];
        }
        $closings = array(
            ' Le bouton ci-dessous ouvre la vérification du dossier ' . $code . '.',
            ' Vérifiez le dossier ' . $code . ' avec le bouton.',
            ' Le dossier ' . $code . ' se consulte depuis le bouton de vérification.',
            ' Appuyez sur le bouton pour contrôler le dossier ' . $code . '.',
        );
        return $text . $closings[$pick % count($closings)];
    }
}
