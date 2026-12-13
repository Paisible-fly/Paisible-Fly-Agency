<?php
/**
 * Bouton admin « Dossier en cours » (Visa V-XXX-XXX) :
 * statut espace, notifs, e-mail animé, SMS Infobip (1 SMS).
 */
class PfVoyageEnCoursNotify
{
    public const LOGIN_URL = 'https://paisiblefly.com/utilisateurs?view=login';
    public const SIGNUP_URL = 'https://paisiblefly.com/utilisateurs?view=signup';

    /**
     * @param array<string,mixed> $row
     * @param array<string,mixed>|null $cfg
     * @return array{ok:bool,mail?:bool,sms?:bool,espace?:int,admin?:bool,message?:string,sms_error?:string}
     */
    public static function dispatch(array $row, $cfg = null): array
    {
        $code = strtoupper(trim((string) ($row['code'] ?? '')));
        if (!preg_match('/^V-\d{3}-\d{3}$/', $code)) {
            return array('ok' => false, 'message' => 'Code invalide.');
        }
        $nom = trim((string) ($row['nom'] ?? $row['nom_complet'] ?? 'Client'));
        if ($nom === '') {
            $nom = 'Client';
        }
        $email = strtolower(trim((string) ($row['email'] ?? '')));
        $tel = self::smsTo($row);
        $dest = self::destinationLabel($row);
        $flag = self::flagUrl($row, $dest);
        $idx = self::variantIndex($code);

        $espace = 0;
        try {
            self::requireLib('PfEspaceDossiers.php');
            self::requireLib('PfEspaceNotif.php');
            $ids = array();
            if (class_exists('PfEspaceDossiers', false)) {
                if (method_exists('PfEspaceDossiers', 'userIdsOnDashboardForCode')) {
                    $ids = PfEspaceDossiers::userIdsOnDashboardForCode($code);
                } elseif (method_exists('PfEspaceDossiers', 'userIdsLinkedToCode')) {
                    $ids = PfEspaceDossiers::userIdsLinkedToCode($code);
                }
            }
            if (class_exists('PfEspaceNotif', false)) {
                if (empty($ids) && method_exists('PfEspaceNotif', 'safeNotifyDossier')) {
                    PfEspaceNotif::safeNotifyDossier(
                        $code,
                        'visa_en_cours',
                        'Dossier en cours — ' . $code,
                        'Votre dossier visa ' . $code . ' pour ' . $dest . ' est maintenant en cours.'
                    );
                }
                foreach ($ids as $uid) {
                    $okPush = PfEspaceNotif::push((int) $uid, array(
                        'id' => 'e:visa_en_cours:' . $code . ':' . date('YmdHis') . ':' . (int) $uid,
                        'type' => 'visa_en_cours',
                        'title' => 'Dossier en cours — ' . $code,
                        'body' => 'Votre dossier visa ' . $code . ' pour ' . $dest . ' est maintenant en cours.',
                        'dossier' => $code,
                        'action' => 'ouvrir_dossier',
                        'unread' => true,
                    ));
                    if ($okPush) {
                        $espace++;
                    }
                    try {
                        if (is_file(dirname(__DIR__) . '/includes/PfEspacePush.php') || is_file(__DIR__ . '/PfEspacePush.php')) {
                            self::requireLib('PfEspacePush.php');
                            if (class_exists('PfEspacePush', false)) {
                                PfEspacePush::notifyUser((string) (int) $uid, array(
                                    'title' => 'Dossier en cours — ' . $code,
                                    'body' => 'Votre dossier visa ' . $code . ' pour ' . $dest . ' est maintenant en cours.',
                                    'url' => '/utilisateurs',
                                ));
                            }
                        }
                    } catch (Throwable $ePush) {
                    }
                }
            }
        } catch (Throwable $e) {
        }

        $adminOk = false;
        try {
            self::requireLib('PfAdminNotif.php');
            if (class_exists('PfAdminNotif', false)) {
                $adminOk = (bool) PfAdminNotif::push(array(
                    'id' => 'visa:en_cours:' . $code . ':' . date('YmdHis'),
                    'type' => 'visa_en_cours',
                    'title' => 'Visa — dossier en cours',
                    'body' => $nom . ' · ' . $code . ' · ' . $dest . ' : statut passé en cours.',
                    'dossier' => $code,
                    'ref' => $code,
                    'action' => 'ouvrir_voyage',
                    'scope' => 'all',
                    'unread' => true,
                ));
            }
        } catch (Throwable $e) {
        }

        /* SMS d’abord (même envoi que le mail) : l’SMTP ne doit pas empêcher Infobip. */
        $smsOk = false;
        $smsErr = '';
        if ($tel !== '') {
            try {
                self::loadInfobip();
                if (class_exists('PfInfobip', false)) {
                    $sms = self::smsText($nom, $code, $dest, $idx);
                    $res = PfInfobip::sendSms($tel, $sms, is_array($cfg) ? $cfg : null);
                    $smsOk = !empty($res['success']);
                    if (!$smsOk) {
                        $smsErr = (string) ($res['message'] ?? 'SMS non envoyé');
                    }
                } else {
                    $smsErr = 'PfInfobip introuvable';
                }
            } catch (Throwable $e) {
                $smsErr = $e->getMessage();
            }
        } else {
            $smsErr = 'Numéro de téléphone absent du dossier';
        }

        $mailOk = false;
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            try {
                self::requireLib('PfMail.php');
                $tpl = self::mailTemplate($nom, $code, $dest, $flag, $idx);
                if (class_exists('PfMail', false)) {
                    PfMail::sendHtml($email, $nom, $tpl['subject'], $tpl['html']);
                    $mailOk = true;
                }
            } catch (Throwable $e) {
            }
        }

        return array(
            'ok' => true,
            'mail' => $mailOk,
            'sms' => $smsOk,
            'sms_to' => $tel,
            'sms_error' => $smsErr,
            'espace' => $espace,
            'admin' => $adminOk,
        );
    }

    /** Numéro international (chiffres) pour Infobip. */
    public static function smsTo(array $row): string
    {
        $tel = trim((string) ($row['telephone'] ?? $row['phone'] ?? ''));
        if ($tel === '' && is_array($row['payload'] ?? null)) {
            $tel = trim((string) ($row['payload']['telephone'] ?? $row['payload']['phone'] ?? ''));
        }
        $dial = trim((string) ($row['dial'] ?? $row['indicatif'] ?? '+243'));
        $d = preg_replace('/\D+/', '', $tel) ?? '';
        $dd = preg_replace('/\D+/', '', $dial) ?? '';
        if ($dd === '') {
            $dd = '243';
        }
        if ($d === '') {
            return '';
        }
        $d = ltrim($d, '0');
        if ($d === '') {
            return '';
        }
        if (strpos($d, $dd) === 0) {
            return $d;
        }
        if (strlen($d) >= 11) {
            return $d;
        }
        return $dd . $d;
    }

    private static function loadInfobip(): void
    {
        $files = array();
        if (function_exists('pf_sub_site_root')) {
            $files[] = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/includes/PfInfobip.php';
        }
        $files[] = dirname(__DIR__) . '/includes/PfInfobip.php';
        $files[] = __DIR__ . '/PfInfobip.php';
        $files[] = '/home/u764834466/domains/paisiblefly.com/public_html/includes/PfInfobip.php';
        foreach ($files as $f) {
            if (is_file($f)) {
                require_once $f;
                if (class_exists('PfInfobip', false)) {
                    return;
                }
            }
        }
    }

    private static function requireLib(string $name): bool
    {
        $files = array();
        if (function_exists('pf_sub_site_root')) {
            $files[] = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/includes/' . $name;
        }
        $files[] = __DIR__ . '/' . $name;
        $files[] = dirname(__DIR__) . '/includes/' . $name;
        $files[] = '/home/u764834466/domains/paisiblefly.com/public_html/includes/' . $name;
        foreach ($files as $f) {
            if (is_file($f)) {
                require_once $f;
                return true;
            }
        }
        return false;
    }

    /** @param array<string,mixed> $row */
    public static function destinationLabel(array $row): string
    {
        $pays = trim((string) ($row['pays'] ?? ''));
        $dest = trim((string) ($row['destination'] ?? ''));
        $offre = trim((string) ($row['offre_country'] ?? ''));
        $raw = $dest;
        if ($raw === '' || strcasecmp($raw, 'OFFRES') === 0 || strcasecmp($raw, 'Autre') === 0) {
            $raw = $offre !== '' ? $offre : $pays;
        }
        if (strcasecmp($raw, 'OFFRES') === 0 || strcasecmp($raw, 'Autre') === 0) {
            $raw = $offre;
        }
        if ($raw === '') {
            $raw = 'votre destination';
        }
        $pretty = array(
            'grece' => 'Grèce', 'greece' => 'Grèce',
            'dubai' => 'Dubaï', 'algerie' => 'Algérie',
            'etats-unis' => 'États-Unis', 'etats unis' => 'États-Unis',
            'coree du sud' => 'Corée du Sud', 'bresil' => 'Brésil',
            'thailande' => 'Thaïlande', 'georgie' => 'Géorgie',
        );
        $key = function_exists('mb_strtolower') ? mb_strtolower(trim($raw), 'UTF-8') : strtolower(trim($raw));
        $key = strtr($key, array('é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'ù' => 'u', 'ç' => 'c', 'ï' => 'i', 'ö' => 'o'));
        if (isset($pretty[$key])) {
            return $pretty[$key];
        }
        if (function_exists('mb_convert_case')) {
            return mb_convert_case($raw, MB_CASE_TITLE, 'UTF-8');
        }
        return ucwords(strtolower($raw));
    }

    /** @param array<string,mixed> $row */
    private static function flagUrl(array $row, string $dest): string
    {
        $iso = trim((string) ($row['dest_iso'] ?? ''));
        if ($iso === '' && !empty($row['dest_flag']) && preg_match('#/([a-z]{2})\.png#i', (string) $row['dest_flag'], $m)) {
            $iso = strtolower($m[1]);
        }
        if ($iso === '' && is_file(__DIR__ . '/PfVoyageReservation.php')) {
            require_once __DIR__ . '/PfVoyageReservation.php';
            if (class_exists('PfVoyageReservation', false)) {
                $iso = PfVoyageReservation::isoForCountry($dest);
                if ($iso === '') {
                    $iso = PfVoyageReservation::isoForCountry((string) ($row['offre_country'] ?? ''));
                }
            }
        }
        $iso = strtolower(preg_replace('/[^a-z]/', '', $iso) ?? '');
        if ($iso === '') {
            $iso = 'un';
        }
        return 'https://flagcdn.com/w80/' . $iso . '.png';
    }

    private static function variantIndex(string $code): int
    {
        try {
            return random_int(0, 11);
        } catch (Throwable $e) {
            return abs(crc32($code . '|' . microtime(true))) % 12;
        }
    }

    private static function greeting(): string
    {
        $h = (int) date('G');
        try {
            $tz = new DateTimeZone('Africa/Kinshasa');
            $h = (int) (new DateTime('now', $tz))->format('G');
        } catch (Throwable $e) {
        }
        return ($h >= 18 || $h < 6) ? 'Bonsoir' : 'Bonjour';
    }

    private static function firstName(string $nom): string
    {
        $nom = trim($nom);
        $parts = preg_split('/\s+/', $nom) ?: array($nom);
        $first = (string) ($parts[0] ?? $nom);
        if (function_exists('mb_strlen') && mb_strlen($first, 'UTF-8') > 18) {
            $first = mb_substr($first, 0, 18, 'UTF-8');
        } elseif (strlen($first) > 18) {
            $first = substr($first, 0, 18);
        }
        return $first !== '' ? $first : 'Client';
    }

    /**
     * @return array{subject:string,html:string}
     */
    public static function mailTemplate(string $nom, string $code, string $dest, string $flag, int $idx): array
    {
        $g = self::greeting();
        $safeNom = htmlspecialchars($nom, ENT_QUOTES, 'UTF-8');
        $safeCode = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
        $safeDest = htmlspecialchars($dest, ENT_QUOTES, 'UTF-8');
        $safeFlag = htmlspecialchars($flag, ENT_QUOTES, 'UTF-8');
        $login = htmlspecialchars(self::LOGIN_URL, ENT_QUOTES, 'UTF-8');
        $signup = htmlspecialchars(self::SIGNUP_URL, ENT_QUOTES, 'UTF-8');

        $subjects = array(
            'Dossier en cours',
            'Votre dossier est désormais en cours',
            'Mise à jour — dossier en cours',
            'Information : traitement de votre dossier',
            'Statut de votre demande visa',
            'Votre dossier avance — en cours',
            'Suivi visa : dossier en cours',
            'Paisible Fly — dossier en cours',
            'Nouveau statut : en cours',
            'Votre demande visa est prise en charge',
            'Avancement de votre dossier visa',
            'Notification — dossier en cours',
        );
        $intros = array(
            $g . ' ! <strong>' . $safeNom . '</strong>, nous venons vous informer que votre dossier <strong>' . $safeCode . '</strong> pour la destination',
            $g . ' <strong>' . $safeNom . '</strong>, l’équipe Paisible Fly vous confirme que le dossier <strong>' . $safeCode . '</strong> concernant',
            $g . ' ! Cher/Chère <strong>' . $safeNom . '</strong>, votre demande <strong>' . $safeCode . '</strong> liée à',
            $g . ' <strong>' . $safeNom . '</strong>, bonne nouvelle : le dossier <strong>' . $safeCode . '</strong> pour',
            $g . ' ! <strong>' . $safeNom . '</strong>, le suivi de <strong>' . $safeCode . '</strong> (destination',
            $g . ' <strong>' . $safeNom . '</strong>, nous actualisons le statut de <strong>' . $safeCode . '</strong> pour',
            $g . ' ! <strong>' . $safeNom . '</strong>, votre dossier visa <strong>' . $safeCode . '</strong> vers',
            $g . ' <strong>' . $safeNom . '</strong>, Paisible Fly vous écrit au sujet de <strong>' . $safeCode . '</strong> — destination',
        );
        $mids = array(
            'son statut est maintenant <strong>en cours</strong>.',
            'il est désormais <strong>en cours de traitement</strong>.',
            'passe à l’état <strong>en cours</strong>.',
            'est actuellement <strong>en cours</strong> auprès de nos agents.',
            ') est à présent <strong>en cours</strong>.',
            'est désormais <strong>en cours</strong>.',
            'est <strong>en cours</strong> dès maintenant.',
            'est marqué <strong>en cours</strong>.',
        );
        $follows = array(
            'Veuillez vous connecter sur votre espace pour le vérifier. Si vous n’avez pas encore créé de compte, créez-en un sur l’espace puis ajoutez votre dossier grâce à son numéro ' . $safeCode . '.',
            'Connectez-vous à votre espace utilisateur pour consulter le statut. Sans compte, inscrivez-vous puis rattachez le dossier avec le code ' . $safeCode . '.',
            'Rendez-vous dans l’espace client pour suivre l’avancement. Pas encore inscrit ? Créez un compte, puis ajoutez ' . $safeCode . '.',
            'Le tableau de bord de l’espace affiche ce statut. Ouvrez une session ou créez un compte, puis saisissez ' . $safeCode . '.',
            'Pour voir le détail, connectez-vous. Nouveau sur l’espace ? Créez un compte et liez le dossier ' . $safeCode . '.',
            'Vérifiez l’information dans votre espace. Compte inexistant : inscrivez-vous, puis ajoutez ' . $safeCode . '.',
            'L’espace utilisateur reflète ce changement. Connectez-vous, ou créez un compte puis ajoutez ' . $safeCode . '.',
            'Consultez votre espace. Si besoin, créez d’abord un compte, ensuite ajoutez le dossier ' . $safeCode . '.',
        );

        $intro = $intros[$idx % count($intros)] . ' <span style="white-space:nowrap;display:inline-flex;align-items:center;gap:6px;">'
            . '<img src="' . $safeFlag . '" width="28" height="20" alt="" style="vertical-align:middle;border-radius:3px;box-shadow:0 2px 6px rgba(0,0,0,.18);">'
            . ' <strong>' . $safeDest . '</strong></span>, ' . $mids[$idx % count($mids)];

        $html = '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Dossier en cours</title>'
            . '<style>'
            . '@keyframes pfSlide{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:none}}'
            . '@keyframes pfPulse{0%,100%{transform:scale(1)}50%{transform:scale(1.06)}}'
            . '@keyframes pfShine{0%{background-position:0% 50%}100%{background-position:100% 50%}}'
            . '.pf-wrap{font-family:Segoe UI,Roboto,Arial,sans-serif;background:#e8eef8;padding:24px 12px;margin:0}'
            . '.pf-card{max-width:640px;margin:0 auto;background:#fff;border-radius:18px;overflow:hidden;'
            . 'box-shadow:0 16px 40px rgba(6,16,42,.14);animation:pfSlide .7s ease both}'
            . '.pf-head{background:linear-gradient(120deg,#06102a,#0b3d6e 55%,#16305f);color:#fff;padding:26px 28px 18px}'
            . '.pf-badge{display:inline-block;margin-top:10px;padding:8px 16px;border-radius:999px;font-weight:800;font-size:12px;'
            . 'letter-spacing:.4px;background:linear-gradient(90deg,#e4c35a,#c9a227,#fde68a);background-size:200% 200%;'
            . 'color:#06102a;animation:pfShine 3s linear infinite}'
            . '.pf-body{padding:28px;color:#1e293b;font-size:15px;line-height:1.75}'
            . '.pf-flag{animation:pfPulse 2.2s ease-in-out infinite;display:inline-block}'
            . '.pf-btns{text-align:center;padding:8px 28px 28px}'
            . '.pf-btn{display:inline-block;margin:8px 6px;padding:14px 26px;border-radius:14px;font-weight:800;text-decoration:none;font-size:14px}'
            . '.pf-btn-a{background:linear-gradient(135deg,#1d4ed8,#0b3d6e);color:#fff;box-shadow:0 10px 22px rgba(11,61,110,.32)}'
            . '.pf-btn-b{background:linear-gradient(135deg,#e4c35a,#c9a227);color:#06102a;box-shadow:0 10px 22px rgba(201,162,39,.32)}'
            . '</style></head><body class="pf-wrap">'
            . '<div class="pf-card">'
            . '<div class="pf-head"><div style="font-size:11px;letter-spacing:1.4px;text-transform:uppercase;opacity:.88;font-weight:700;">Paisible Fly – Agency</div>'
            . '<div style="font-size:22px;font-weight:800;margin-top:8px;">Dossier en cours</div>'
            . '<span class="pf-badge">Statut · En cours · ' . $safeCode . '</span></div>'
            . '<div class="pf-body"><p>' . $intro . '</p><p>' . $follows[$idx % count($follows)] . '</p></div>'
            . '<div class="pf-btns">'
            . '<a class="pf-btn pf-btn-a" href="' . $login . '">Se connecter</a>'
            . '<a class="pf-btn pf-btn-b" href="' . $signup . '">Créer un compte</a>'
            . '</div>'
            . '<div style="padding:0 28px 22px;font-size:12px;color:#64748b;">110, Av. Lokolela, Kinshasa · infos@paisiblefly.com</div>'
            . '</div>'
            . '<script>(function(){try{var f=document.querySelector(".pf-flag");if(f){f.style.display="inline-block";}}catch(e){}})();</script>'
            . '</body></html>';

        /* Drapeau aussi dans l’intro via img ; classe pf-flag sur une image dédiée */
        $html = str_replace(
            '<img src="' . $safeFlag . '"',
            '<img class="pf-flag" src="' . $safeFlag . '"',
            $html
        );

        return array(
            'subject' => $subjects[$idx % count($subjects)],
            'html' => $html,
        );
    }

    public static function smsText(string $nom, string $code, string $dest, int $idx): string
    {
        $g = self::ascii(self::greeting());
        $prenom = self::ascii(self::firstName($nom));
        $pays = self::ascii($dest);
        $lines = array(
            $g . ' ' . $prenom . ' votre dossier ' . $code . ' pour visa de ' . $pays . ', son statut est en cours maintenant.',
            $g . ' ' . $prenom . ', dossier ' . $code . ' visa ' . $pays . ': statut en cours. Paisible Fly',
            $prenom . ', le dossier ' . $code . ' (' . $pays . ') est en cours. Paisible Fly',
            'Info ' . $prenom . ': ' . $code . ' visa ' . $pays . ' passe en cours. Paisible Fly',
            $g . ' ' . $prenom . ', visa ' . $pays . ' ' . $code . ' est en cours. Paisible Fly',
            $prenom . ', MAJ ' . $code . ' pour ' . $pays . ': en cours. Paisible Fly',
            $g . ' ' . $prenom . ', statut ' . $code . ' visa ' . $pays . ' en cours. Paisible Fly',
            'Paisible Fly: ' . $prenom . ' ' . $code . ' ' . $pays . ' est en cours. Merci.',
            $g . ' ' . $prenom . ' ' . $code . ' (' . $pays . ') traitement en cours.',
            $prenom . ', votre visa ' . $pays . ' ' . $code . ' est en cours.',
            $g . ' ' . $prenom . ', ' . $code . ' pour ' . $pays . ': en cours desormais.',
            'MAJ dossier ' . $code . ' ' . $prenom . ' visa ' . $pays . ' en cours. PF',
        );
        $txt = $lines[$idx % count($lines)];
        if (strlen($txt) > 153) {
            $txt = substr($txt, 0, 150) . '...';
        }
        return $txt;
    }

    private static function ascii(string $s): string
    {
        $s = trim($s);
        $map = array(
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n', 'œ' => 'oe', 'æ' => 'ae',
            'À' => 'A', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ç' => 'C',
        );
        $s = strtr($s, $map);
        $out = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        if (is_string($out) && $out !== '') {
            $s = $out;
        }
        $s = preg_replace('/[^A-Za-z0-9 .,\-\':]/', '', $s) ?? $s;
        return trim($s);
    }
}
