<?php
/**
 * Visa / réservations voyage — un fichier à la racine du sous-domaine.
 * URL : https://admin.paisiblefly.com/visa.php
 * Données : PfVoyageStore (mêmes dossiers V-XXX-XXX que admin.php).
 */
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();
$pfLoaderFile = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/includes/pf-loader.php';
if (is_file($pfLoaderFile)) {
    require_once $pfLoaderFile;
}

function pf_visa_json($out): void
{
    $flags = JSON_UNESCAPED_UNICODE;
    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
        $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($out, $flags);
    exit;
}

function pf_visa_store(): bool
{
    $path = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/includes/PfVoyageStore.php';
    if (!is_file($path)) {
        return false;
    }
    require_once $path;
    return class_exists('PfVoyageStore', false);
}

function pf_visa_bloc(array $row): string
{
    $st = strtolower(trim((string) ($row['status'] ?? $row['etat'] ?? $row['bloc'] ?? 'recu')));
    if (in_array($st, array('refuse', 'refus', 'rejected'), true)) {
        return 'refus';
    }
    if (in_array($st, array('valide', 'approuve', 'approved', 'ok'), true)) {
        return 'approuve';
    }
    if (in_array($st, array('en_cours', 'rdv', 'cours', 'traitement'), true)) {
        return 'en_cours';
    }
    if (in_array($st, array('non_confirme', 'nonconfirme', 'non-confirme'), true)) {
        return 'non_confirme';
    }
    if (in_array($st, array('supprime', 'supprimer', 'deleted'), true)) {
        return 'supprime';
    }
    if (in_array($st, array('nouveaux', 'en_cours', 'refus', 'approuve', 'non_confirme', 'supprime'), true)) {
        return $st;
    }
    return 'nouveaux';
}

function pf_visa_espace_client_status(array $row): string
{
    $email = strtolower(trim((string) ($row['email'] ?? $row['email_client'] ?? '')));
    $code = strtoupper(trim((string) ($row['code'] ?? '')));
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $uFile = $root . '/includes/PfEspaceUsers.php';
    if (is_file($uFile)) {
        require_once $uFile;
    }
    if (class_exists('PfEspaceUsers', false) && method_exists('PfEspaceUsers', 'espaceClientStatusForEmail')) {
        $st = PfEspaceUsers::espaceClientStatusForEmail($email);
        if ($st !== 'Aucune connexion') {
            return $st;
        }
    }
    if (class_exists('PfEspaceUsers', false) && method_exists('PfEspaceUsers', 'findByEmail') && $email !== '') {
        try {
            $user = PfEspaceUsers::findByEmail($email);
            if (is_array($user) && !empty($user['id'])) {
                return 'Déjà connecté';
            }
        } catch (Throwable $eMail) {
        }
    }
    $dFile = $root . '/includes/PfEspaceDossiers.php';
    if ($code !== '' && is_file($dFile)) {
        require_once $dFile;
        if (class_exists('PfEspaceDossiers', false) && method_exists('PfEspaceDossiers', 'userIdsLinkedToCode')) {
            try {
                $ids = PfEspaceDossiers::userIdsLinkedToCode($code);
                if (is_array($ids) && $ids) {
                    return 'Déjà connecté';
                }
            } catch (Throwable $eLink) {
            }
        }
    }
    return 'Aucune connexion';
}

function pf_visa_attach_espace(array $row): array
{
    $row['espace_client_status'] = pf_visa_espace_client_status($row);
    return $row;
}

function pf_visa_list_payload(): array
{
    $list = array();
    $counts = array(
        'nouveaux' => 0, 'en_cours' => 0, 'refus' => 0, 'approuve' => 0, 'non_confirme' => 0, 'supprime' => 0,
    );
    $lists = array(
        'nouveaux' => array(), 'en_cours' => array(), 'refus' => array(),
        'approuve' => array(), 'non_confirme' => array(), 'supprime' => array(),
    );
    if (pf_visa_store() && method_exists('PfVoyageStore', 'listAll')) {
        $raw = PfVoyageStore::listAll();
        if (is_array($raw)) {
            $list = $raw;
        }
    }
    foreach ($list as $i => $row) {
        if (!is_array($row)) {
            continue;
        }
        $bloc = pf_visa_bloc($row);
        $list[$i]['bloc'] = $bloc;
        if (isset($counts[$bloc])) {
            $counts[$bloc]++;
            $lists[$bloc][] = array(
                'code' => (string) ($row['code'] ?? ''),
                'nom' => (string) ($row['nom'] ?? $row['nom_complet'] ?? ''),
                'email' => (string) ($row['email'] ?? ''),
                'telephone' => trim((string) (($row['dial'] ?? '') . ' ' . ($row['telephone'] ?? ''))),
                'destination' => (string) ($row['destination'] ?? $row['pays'] ?? ''),
                'type_visa' => (string) ($row['type_visa'] ?? ''),
                'status' => (string) ($row['status'] ?? ''),
                'status_label' => (string) ($row['status_label'] ?? ''),
            );
        }
    }
    return array(
        'success' => true,
        'items' => $list,
        'counts' => $counts,
        'lists' => $lists,
    );
}

function pf_visa_send_restore_mail(string $email, string $nom, string $code): bool
{
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !is_file($root . '/includes/PfMail.php')) {
        return false;
    }
    try {
        require_once $root . '/includes/PfMail.php';
        if (!class_exists('PfMail', false) || !method_exists('PfMail', 'sendHtml')) {
            return false;
        }
        $safeNom = htmlspecialchars($nom !== '' ? $nom : 'Client', ENT_QUOTES, 'UTF-8');
        $safeCode = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
        $login = 'https://paisiblefly.com/utilisateurs.php?view=login';
        $signup = 'https://paisiblefly.com/utilisateurs.php?view=signup';
        $html = '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Dossier restauré</title></head>'
            . '<body style="margin:0;padding:0;background:#eef3f8;font-family:Segoe UI,Arial,sans-serif;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef3f8;padding:24px 12px;">'
            . '<tr><td align="center">'
            . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #dbe4ee;">'
            . '<tr><td style="background:#0b3d6e;padding:18px 24px;color:#fff;font-size:18px;font-weight:800;">Paisible Fly — Agency</td></tr>'
            . '<tr><td style="padding:28px 24px 8px;color:#0f172a;font-size:16px;line-height:1.55;">'
            . '<p style="margin:0 0 12px;">Bonjour ' . $safeNom . ',</p>'
            . '<p style="margin:0 0 12px;">Votre dossier <strong style="color:#0b3d6e;">' . $safeCode . '</strong> a été <strong>restauré</strong> par l’administration de Paisible Fly.</p>'
            . '<p style="margin:0 0 18px;">Vous pouvez maintenant suivre l’évolution de votre dossier depuis l’espace utilisateurs, en vous connectant ou en créant un compte.</p>'
            . '</td></tr>'
            . '<tr><td align="center" style="padding:0 24px 28px;">'
            . '<table role="presentation" cellpadding="0" cellspacing="0"><tr>'
            . '<td style="padding:0 6px;"><a href="' . htmlspecialchars($login, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#0b3d6e;color:#ffffff;text-decoration:none;font-weight:800;font-size:14px;padding:12px 18px;border-radius:999px;">Se connecter</a></td>'
            . '<td style="padding:0 6px;"><a href="' . htmlspecialchars($signup, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#e61e25;color:#ffffff;text-decoration:none;font-weight:800;font-size:14px;padding:12px 18px;border-radius:999px;">Créer compte</a></td>'
            . '</tr></table>'
            . '</td></tr>'
            . '<tr><td style="padding:0 24px 22px;color:#64748b;font-size:13px;">Paisible Fly – Agency<br>infos@paisiblefly.com</td></tr>'
            . '</table></td></tr></table></body></html>';
        PfMail::sendHtml($email, $nom !== '' ? $nom : 'Client', 'Votre dossier ' . $code . ' a été restauré', $html);
        return true;
    } catch (Throwable $eMail) {
        return false;
    }
}

function pf_visa_first_name(string $nom): string
{
    $nom = trim(preg_replace('/\s+/u', ' ', $nom) ?? $nom);
    if ($nom === '') {
        return 'Client';
    }
    $parts = preg_split('/\s+/u', $nom) ?: array();
    $first = trim((string) ($parts[0] ?? ''));
    if (function_exists('mb_strlen') && mb_strlen($first, 'UTF-8') > 18) {
        $first = mb_substr($first, 0, 18, 'UTF-8');
    } elseif (strlen($first) > 18) {
        $first = substr($first, 0, 18);
    }
    if ($first === '') {
        return 'Client';
    }
    if (function_exists('mb_convert_case')) {
        $first = mb_convert_case(mb_strtolower($first, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    } else {
        $first = ucfirst(strtolower($first));
    }
    return $first;
}

function pf_visa_greeting(): string
{
    try {
        $h = (int) (new DateTime('now', new DateTimeZone('Africa/Kinshasa')))->format('G');
    } catch (Throwable $e) {
        $h = (int) date('G');
    }
    return ($h >= 17 || $h < 5) ? 'Bonsoir' : 'Bonjour';
}

function pf_visa_sms_to(array $row): string
{
    $tel = trim((string) ($row['telephone'] ?? $row['phone'] ?? ''));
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
    if (strpos($d, $dd) === 0 || strlen($d) >= 11) {
        return $d;
    }
    return $dd . $d;
}

function pf_visa_auth_mail_html(string $nom, string $code, int $idx): string
{
    $safeNom = htmlspecialchars($nom !== '' ? $nom : 'Client', ENT_QUOTES, 'UTF-8');
    $safeCode = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
    $g = htmlspecialchars(pf_visa_greeting(), ENT_QUOTES, 'UTF-8');
    $url = 'https://paisiblefly.com/utilisateurs.php';
    $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    $bodies = array(
        $g . ' <strong>' . $safeNom . '</strong>, un nouveau message vient d’être déposé sur votre compte utilisateur, pour le dossier <strong>' . $safeCode . '</strong>. Connectez-vous afin de le lire.',
        $g . ' <strong>' . $safeNom . '</strong>, votre espace client contient un message récent lié au dossier <strong>' . $safeCode . '</strong>. Ouvrez votre session pour le consulter.',
        $g . ' <strong>' . $safeNom . '</strong>, l’agence vous a adressé un message dans votre espace, concernant le dossier <strong>' . $safeCode . '</strong>. Identifiez-vous pour en prendre connaissance.',
        $g . ' <strong>' . $safeNom . '</strong>, un courrier interne vous attend sur votre compte, au sujet du dossier <strong>' . $safeCode . '</strong>. Passez par la connexion pour le voir.',
        $g . ' <strong>' . $safeNom . '</strong>, nous venons de laisser un message dans votre espace utilisateur pour le dossier <strong>' . $safeCode . '</strong>. Connectez-vous pour le découvrir.',
        $g . ' <strong>' . $safeNom . '</strong>, votre dossier <strong>' . $safeCode . '</strong> a reçu un nouveau message sur l’espace client. Entrez dans votre compte pour le lire.',
    );
    $body = $bodies[$idx % count($bodies)];
    return '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Nouveau message espace client</title>'
        . '<style>'
        . '@keyframes pfIn{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}'
        . '@keyframes pfShine{0%{background-position:0% 50%}50%{background-position:100% 50%}100%{background-position:0% 50%}}'
        . '@keyframes pfPulse{0%,100%{transform:scale(1);box-shadow:0 10px 22px rgba(11,61,110,.28)}50%{transform:scale(1.05);box-shadow:0 14px 28px rgba(230,30,37,.35)}}'
        . '.pf-wrap{margin:0;background:#e8eef8;padding:24px 12px;font-family:Segoe UI,Roboto,Arial,sans-serif}'
        . '.pf-card{max-width:560px;margin:0 auto;background:#fff;border-radius:18px;overflow:hidden;animation:pfIn .6s ease both;box-shadow:0 16px 40px rgba(6,16,42,.14)}'
        . '.pf-head{background:linear-gradient(120deg,#06102a,#0b3d6e 55%,#16305f);color:#fff;padding:22px 26px}'
        . '.pf-body{padding:24px 26px 8px;color:#0f172a;font-size:15px;line-height:1.7}'
        . '.pf-btns{text-align:center;padding:8px 26px 26px}'
        . '.pf-btn{display:inline-block;padding:14px 28px;border-radius:999px;font-weight:800;text-decoration:none;color:#fff !important;'
        . 'background:linear-gradient(90deg,#0b3d6e,#1d4ed8,#e61e25,#0b3d6e);background-size:220% 220%;'
        . 'animation:pfShine 3.2s linear infinite,pfPulse 2.4s ease-in-out infinite}'
        . '</style></head><body class="pf-wrap"><div class="pf-card">'
        . '<div class="pf-head"><div style="font-size:11px;letter-spacing:1.4px;text-transform:uppercase;opacity:.88">Paisible Fly - Agency</div>'
        . '<div style="font-size:20px;font-weight:800;margin-top:8px">Nouveau message</div></div>'
        . '<div class="pf-body"><p>' . $body . '</p></div>'
        . '<div class="pf-btns"><a id="pf-login-btn" class="pf-btn" href="' . $safeUrl . '">Se connecter</a></div>'
        . '<div style="padding:0 26px 20px;font-size:12px;color:#64748b">Paisible Fly - Agency · infos@paisiblefly.com</div>'
        . '</div>'
        . '<script>(function(){var b=document.getElementById("pf-login-btn");if(!b)return;'
        . 'b.addEventListener("mouseenter",function(){b.style.transform="scale(1.08)";});'
        . 'b.addEventListener("mouseleave",function(){b.style.transform="";});})();</script>'
        . '</body></html>';
}

function pf_visa_auth_sms(string $nom, string $code, int $idx): string
{
    $g = pf_visa_greeting();
    $p = pf_visa_first_name($nom);
    $url = 'https://paisiblefly.com/utilisateurs';
    $lines = array(
        $g . ' ' . $p . ', nouveau message sur votre espace client, dossier ' . $code . '. ' . $url,
        $g . ' ' . $p . ', un message vous attend pour le dossier ' . $code . '. ' . $url,
        $g . ' ' . $p . ', consultez le message de votre compte ' . $code . '. ' . $url,
        $g . ' ' . $p . ', message recu dans votre espace, dossier ' . $code . '. ' . $url,
        $g . ' ' . $p . ', ouvrez votre espace client, dossier ' . $code . '. ' . $url,
        $g . ' ' . $p . ', lisez le nouveau message du dossier ' . $code . '. ' . $url,
    );
    $text = $lines[$idx % count($lines)];
    $len = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
    if ($len > 150) {
        $text = $g . ' ' . $p . ', message espace client ' . $code . '. ' . $url;
    }
    return $text;
}

/**
 * @param array<string,mixed> $row
 * @return array{mail:bool,sms:bool}
 */
function pf_visa_dispatch_auth_notice(array $row, string $code): array
{
    $nom = trim((string) ($row['nom'] ?? $row['nom_complet'] ?? 'Client'));
    if ($nom === '') {
        $nom = 'Client';
    }
    $email = strtolower(trim((string) ($row['email'] ?? '')));
    $idx = abs((int) crc32($code . '|' . date('YmdHis'))) % 6;
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $mailOk = false;
    $smsOk = false;
    $subject = 'Nouveau Message Espace Client pour dossier ' . $code;
    $html = pf_visa_auth_mail_html($nom, $code, $idx);
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && is_file($root . '/includes/PfMail.php')) {
        try {
            require_once $root . '/includes/PfMail.php';
            if (class_exists('PfMail', false) && method_exists('PfMail', 'createMailer')) {
                $m = PfMail::createMailer();
                $fromMail = (isset($m->From) && is_string($m->From) && $m->From !== '') ? $m->From : 'infos@paisiblefly.com';
                if (method_exists($m, 'setFrom')) {
                    $m->setFrom($fromMail, 'Paisible Fly - Agency');
                } elseif (property_exists($m, 'FromName')) {
                    $m->FromName = 'Paisible Fly - Agency';
                }
                $m->clearAddresses();
                $m->addAddress($email, $nom);
                $m->Subject = $subject;
                $m->isHTML(true);
                $m->Body = $html;
                $m->AltBody = pf_visa_greeting() . ' ' . $nom . ', un nouveau message vous attend sur votre espace client pour le dossier ' . $code . '. Connectez-vous : https://paisiblefly.com/utilisateurs.php';
                $mailOk = (bool) $m->send();
            } elseif (class_exists('PfMail', false) && method_exists('PfMail', 'sendHtml')) {
                PfMail::sendHtml($email, $nom, $subject, $html);
                $mailOk = true;
            }
        } catch (Throwable $eMail) {
            $mailOk = false;
        }
    }
    $tel = pf_visa_sms_to($row);
    if ($tel !== '' && is_file($root . '/includes/PfInfobip.php')) {
        try {
            require_once $root . '/includes/PfInfobip.php';
            if (class_exists('PfInfobip', false)) {
                $cfgSms = (isset($GLOBALS['cfg']) && is_array($GLOBALS['cfg'])) ? $GLOBALS['cfg'] : null;
                $res = PfInfobip::sendSms($tel, pf_visa_auth_sms($nom, $code, $idx), $cfgSms);
                $smsOk = !empty($res['success']);
            }
        } catch (Throwable $eSms) {
            $smsOk = false;
        }
    }
    if (is_file($root . '/includes/PfAdminNotif.php')) {
        try {
            require_once $root . '/includes/PfAdminNotif.php';
            if (class_exists('PfAdminNotif', false)) {
                $bits = array();
                $bits[] = $mailOk ? 'e-mail envoyé' : 'e-mail non envoyé';
                $bits[] = $smsOk ? 'SMS envoyé' : 'SMS non envoyé';
                PfAdminNotif::push(array(
                    'id' => 'visa:msg:' . $code . ':' . date('YmdHis'),
                    'type' => 'visa_message',
                    'title' => 'Message espace client — ' . $code,
                    'body' => $nom . ' · ' . $code . ' : ' . implode(', ', $bits) . '.',
                    'dossier' => $code,
                    'ref' => $code,
                    'action' => 'ouvrir_voyage',
                    'scope' => 'all',
                    'unread' => true,
                ));
            }
        } catch (Throwable $eN) {
        }
    }
    return array('mail' => $mailOk, 'sms' => $smsOk);
}

if (isset($_POST['ajax']) || isset($_GET['ajax'])) {
    $ajax = (string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '');
    if (!pf_visa_store()) {
        if ($ajax === 'voyage_file') {
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Store visa introuvable.';
            exit;
        }
        pf_visa_json(array('success' => false, 'message' => 'Module visa introuvable (PfVoyageStore).'));
    }
    $adminBy = (string) ($_SESSION['pf_admin_name'] ?? $_SESSION['pf_admin_email'] ?? 'Admin');
    try {
        if ($ajax === 'voyage_file') {
            $code = strtoupper(trim((string) ($_GET['code'] ?? ($_POST['code'] ?? ''))));
            $kind = strtolower(trim((string) ($_GET['kind'] ?? ($_POST['kind'] ?? 'pdf'))));
            if (!method_exists('PfVoyageStore', 'validCode') || !PfVoyageStore::validCode($code)
                || !in_array($kind, array('pdf', 'zip', 'photo', 'preuve'), true)) {
                http_response_code(400);
                header('Content-Type: text/plain; charset=utf-8');
                echo 'Fichier invalide.';
                exit;
            }
            if ($kind === 'pdf') {
                $path = method_exists('PfVoyageStore', 'ensurePdf') ? PfVoyageStore::ensurePdf($code) : '';
                if ($path === '' || !is_file($path)) {
                    http_response_code(404);
                    header('Content-Type: text/plain; charset=utf-8');
                    echo 'PDF introuvable.';
                    exit;
                }
                header('Content-Type: application/pdf');
                header('Content-Disposition: attachment; filename="' . $code . '-reservation.pdf"');
                header('Content-Length: ' . (string) filesize($path));
                header('Cache-Control: no-store');
                readfile($path);
                exit;
            }
            if ($kind === 'photo') {
                $photo = method_exists('PfVoyageStore', 'profilePhotoPath') ? PfVoyageStore::profilePhotoPath($code) : null;
                if ($photo === null || !is_file($photo)) {
                    http_response_code(404);
                    header('Content-Type: text/plain; charset=utf-8');
                    echo 'Photo introuvable.';
                    exit;
                }
                $ext = strtolower(pathinfo($photo, PATHINFO_EXTENSION));
                $mime = 'image/jpeg';
                if ($ext === 'png') {
                    $mime = 'image/png';
                } elseif ($ext === 'webp') {
                    $mime = 'image/webp';
                } elseif ($ext === 'gif') {
                    $mime = 'image/gif';
                }
                header('Content-Type: ' . $mime);
                header('Content-Disposition: inline; filename="' . $code . '-photo.' . $ext . '"');
                header('Content-Length: ' . (string) filesize($photo));
                readfile($photo);
                exit;
            }
            if ($kind === 'preuve') {
                $which = strtolower(trim((string) ($_GET['which'] ?? ($_POST['which'] ?? ''))));
                if (!in_array($which, array('frais', 'acompte', 'totalite'), true)) {
                    http_response_code(400);
                    header('Content-Type: text/plain; charset=utf-8');
                    echo 'Preuve invalide.';
                    exit;
                }
                $path = method_exists('PfVoyageStore', 'proofPath') ? PfVoyageStore::proofPath($code, $which) : null;
                if ($path === null || !is_file($path)) {
                    http_response_code(404);
                    header('Content-Type: text/plain; charset=utf-8');
                    echo 'Preuve introuvable.';
                    exit;
                }
                $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                if ($ext === '') {
                    $ext = 'pdf';
                }
                $disp = ($which === 'acompte') ? 'preuve_acompte' : (($which === 'totalite') ? 'preuve_totalite' : 'preuve_frais_dossier');
                $mime = ($ext === 'pdf') ? 'application/pdf' : 'application/octet-stream';
                if (in_array($ext, array('jpg', 'jpeg'), true)) {
                    $mime = 'image/jpeg';
                } elseif ($ext === 'png') {
                    $mime = 'image/png';
                }
                header('Content-Type: ' . $mime);
                header('Content-Disposition: attachment; filename="' . $disp . '.' . $ext . '"');
                header('Content-Length: ' . (string) filesize($path));
                readfile($path);
                exit;
            }
            $zip = method_exists('PfVoyageStore', 'zipUploads') ? PfVoyageStore::zipUploads($code) : null;
            if ($zip === null || !is_file($zip)) {
                http_response_code(404);
                header('Content-Type: text/plain; charset=utf-8');
                echo 'Aucune pièce jointe.';
                exit;
            }
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . $code . '-pieces.zip"');
            header('Content-Length: ' . (string) filesize($zip));
            readfile($zip);
            exit;
        }

        if ($ajax === 'voyage_list') {
            pf_visa_json(pf_visa_list_payload());
        }
        $code = strtoupper(trim((string) ($_POST['code'] ?? $_GET['code'] ?? '')));
        if ($ajax === 'voyage_get') {
            $row = PfVoyageStore::get($code);
            if ($row === null) {
                pf_visa_json(array('success' => false, 'message' => 'Dossier introuvable.'));
            }
            pf_visa_json(array('success' => true, 'dossier' => pf_visa_attach_espace($row)));
        }
        if ($ajax === 'voyage_status') {
            $prev = PfVoyageStore::get($code);
            try {
                $row = PfVoyageStore::setStatus($code, (string) ($_POST['status'] ?? ''));
            } catch (Throwable $eSt) {
                pf_visa_json(array('success' => false, 'message' => $eSt->getMessage()));
            }
            $notify = array();
            $newSt = strtolower((string) ($row['status'] ?? ''));
            $oldSt = is_array($prev) ? strtolower((string) ($prev['status'] ?? '')) : '';
            if ($newSt === 'en_cours' && $oldSt !== 'en_cours' && $oldSt !== 'rdv') {
                @ignore_user_abort(true);
                @set_time_limit(90);
                $nFile = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/includes/PfVoyageEnCoursNotify.php';
                if (!is_file($nFile)) {
                    $nFile = __DIR__ . '/includes/PfVoyageEnCoursNotify.php';
                }
                if (is_file($nFile)) {
                    require_once $nFile;
                    if (class_exists('PfVoyageEnCoursNotify', false)) {
                        $cfgNotify = (isset($cfg) && is_array($cfg)) ? $cfg : array();
                        $dispatchRow = is_array($row) ? $row : array();
                        if (is_array($prev)) {
                            if (trim((string) ($dispatchRow['telephone'] ?? '')) === '') {
                                $dispatchRow['telephone'] = (string) ($prev['telephone'] ?? '');
                            }
                            if (trim((string) ($dispatchRow['dial'] ?? '')) === '') {
                                $dispatchRow['dial'] = (string) ($prev['dial'] ?? '');
                            }
                        }
                        $notify = PfVoyageEnCoursNotify::dispatch($dispatchRow, $cfgNotify);
                    }
                }
            }
            pf_visa_json(array('success' => true, 'dossier' => pf_visa_attach_espace($row), 'notify' => $notify));
        }
        if ($ajax === 'voyage_delete') {
            $prev = PfVoyageStore::get($code);
            if (!is_array($prev)) {
                pf_visa_json(array('success' => false, 'message' => 'Dossier introuvable.'));
            }
            $oldSt = strtolower((string) ($prev['status'] ?? ''));
            if ($oldSt === 'supprime' || pf_visa_bloc($prev) === 'supprime') {
                pf_visa_json(array('success' => true, 'dossier' => pf_visa_attach_espace($prev), 'already' => true, 'mail' => false));
            }
            try {
                if (method_exists('PfVoyageStore', 'markDeleted')) {
                    $row = PfVoyageStore::markDeleted($code);
                } else {
                    $row = $prev;
                    $oldKeep = strtolower(trim((string) ($prev['status'] ?? 'recu')));
                    if ($oldKeep === '' || $oldKeep === 'supprime') {
                        $oldKeep = 'recu';
                    }
                    $row['status_before_delete'] = $oldKeep;
                    $row['status'] = 'supprime';
                    $row['status_label'] = 'Supprimé';
                    $row['status_at'] = date('c');
                    $row['deleted_at'] = date('c');
                    $row['admin_changed'] = true;
                    PfVoyageStore::saveRow($row);
                    $fresh = PfVoyageStore::get($code);
                    if (is_array($fresh)) {
                        $row = $fresh;
                    }
                }
            } catch (Throwable $eDel) {
                pf_visa_json(array('success' => false, 'message' => $eDel->getMessage()));
            }
            $mailOk = false;
            $email = strtolower(trim((string) ($row['email'] ?? $prev['email'] ?? '')));
            $nom = trim((string) ($row['nom'] ?? $prev['nom'] ?? 'Client'));
            if ($nom === '') {
                $nom = 'Client';
            }
            $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && is_file($root . '/includes/PfMail.php')) {
                try {
                    require_once $root . '/includes/PfMail.php';
                    if (class_exists('PfMail', false)) {
                        $safeNom = htmlspecialchars($nom, ENT_QUOTES, 'UTF-8');
                        $safeCode = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
                        $html = '<div style="font-family:Segoe UI,Arial,sans-serif;color:#0f172a;line-height:1.55">'
                            . '<p>Bonjour ' . $safeNom . ',</p>'
                            . '<p>Votre dossier de réservation <strong>' . $safeCode . '</strong> a été <strong>supprimé</strong>, car vous ne vous êtes jamais présenté(e) au bureau pour commencer vos démarches.</p>'
                            . '<p>Pour toute question, contactez Paisible Fly – Agency.</p>'
                            . '<p style="color:#64748b;font-size:13px">Paisible Fly – Agency<br>infos@paisiblefly.com</p>'
                            . '</div>';
                        PfMail::sendHtml($email, $nom, 'Votre dossier ' . $code . ' a été supprimé', $html);
                        $mailOk = true;
                    }
                } catch (Throwable $eMail) {
                }
            }
            pf_visa_json(array('success' => true, 'dossier' => pf_visa_attach_espace($row), 'mail' => $mailOk));
        }
        if ($ajax === 'voyage_restore') {
            $prev = PfVoyageStore::get($code);
            if (!is_array($prev)) {
                pf_visa_json(array('success' => false, 'message' => 'Dossier introuvable.'));
            }
            $oldSt = strtolower((string) ($prev['status'] ?? ''));
            if ($oldSt !== 'supprime' && pf_visa_bloc($prev) !== 'supprime') {
                pf_visa_json(array('success' => true, 'dossier' => pf_visa_attach_espace($prev), 'already' => true, 'mail' => false));
            }
            try {
                if (method_exists('PfVoyageStore', 'restoreDeleted')) {
                    $row = PfVoyageStore::restoreDeleted($code);
                } else {
                    $row = $prev;
                    $back = strtolower(trim((string) ($prev['status_before_delete'] ?? 'recu')));
                    if ($back === '' || $back === 'supprime' || $back === 'supprimer' || $back === 'deleted') {
                        $back = 'recu';
                    }
                    $row['status'] = $back;
                    $row['status_label'] = $back === 'recu' ? 'Nouveau' : $back;
                    $row['status_at'] = date('c');
                    $row['restored_at'] = date('c');
                    $row['admin_changed'] = true;
                    unset($row['deleted_at'], $row['deleted_reason']);
                    PfVoyageStore::saveRow($row);
                    $fresh = PfVoyageStore::get($code);
                    if (is_array($fresh)) {
                        $row = $fresh;
                    }
                }
            } catch (Throwable $eRest) {
                pf_visa_json(array('success' => false, 'message' => $eRest->getMessage()));
            }
            $email = strtolower(trim((string) ($row['email'] ?? $prev['email'] ?? '')));
            $nom = trim((string) ($row['nom'] ?? $prev['nom'] ?? 'Client'));
            $mailOk = pf_visa_send_restore_mail($email, $nom, $code);
            pf_visa_json(array('success' => true, 'dossier' => pf_visa_attach_espace($row), 'mail' => $mailOk));
        }
        if ($ajax === 'voyage_pay') {
            $on = !empty($_POST['on']) && in_array((string) $_POST['on'], array('1', 'true', 'on'), true);
            $row = PfVoyageStore::setPayFlag($code, (string) ($_POST['flag'] ?? ''), $on);
            pf_visa_json(array('success' => true, 'dossier' => pf_visa_attach_espace($row)));
        }
        if ($ajax === 'voyage_reduction') {
            $pct = (int) ($_POST['pct'] ?? 0);
            $row = PfVoyageStore::setReductionPct($code, $pct);
            pf_visa_json(array('success' => true, 'dossier' => pf_visa_attach_espace($row)));
        }
        if ($ajax === 'voyage_auth_message') {
            $texte = trim((string) ($_POST['texte'] ?? ''));
            $allowReply = !empty($_POST['allow_reply']) && in_array((string) $_POST['allow_reply'], array('1', 'true', 'on'), true);
            $allowFile = !empty($_POST['allow_file']) && in_array((string) $_POST['allow_file'], array('1', 'true', 'on'), true);
            $docsMeta = array();
            $docsDir = method_exists('PfVoyageStore', 'authDocsDir') ? PfVoyageStore::authDocsDir($code) : '';
            if ($docsDir !== '' && !empty($_FILES['docs']) && !empty($_FILES['docs']['name'])) {
                $names = $_FILES['docs']['name'];
                $tmps = $_FILES['docs']['tmp_name'];
                $errs = $_FILES['docs']['error'];
                $sizes = $_FILES['docs']['size'];
                if (!is_array($names)) {
                    $names = array($names);
                    $tmps = array($tmps);
                    $errs = array($errs);
                    $sizes = array($sizes);
                }
                $okExt = array('jpg', 'jpeg', 'png', 'gif', 'tif', 'tiff', 'pdf');
                $max = 20 * 1024 * 1024;
                for ($i = 0, $n = count($names); $i < $n; $i++) {
                    if ((int) $errs[$i] !== UPLOAD_ERR_OK) {
                        continue;
                    }
                    if ((int) $sizes[$i] > $max) {
                        throw new InvalidArgumentException('Fichier trop volumineux (max 20 Mo).');
                    }
                    $safe = preg_replace('/[^A-Za-z0-9._\- ]+/', '_', basename((string) $names[$i]));
                    $ext = strtolower(pathinfo((string) $safe, PATHINFO_EXTENSION));
                    if (!in_array($ext, $okExt, true)) {
                        throw new InvalidArgumentException('Type non autorisé : ' . $safe);
                    }
                    if (!@move_uploaded_file((string) $tmps[$i], $docsDir . DIRECTORY_SEPARATOR . $safe)) {
                        throw new RuntimeException('Échec upload : ' . $safe);
                    }
                    $docsMeta[] = array('name' => $safe, 'uploaded_at' => date('c'));
                }
            }
            $row = null;
            if (method_exists('PfVoyageStore', 'saveAuthMessage')) {
                try {
                    $row = PfVoyageStore::saveAuthMessage($code, $texte, $allowReply, $allowFile, $docsMeta);
                } catch (Throwable $eSave) {
                    $row = null;
                }
            }
            if (!is_array($row)) {
                $row = PfVoyageStore::get($code);
                if (!is_array($row)) {
                    pf_visa_json(array('success' => false, 'message' => 'Dossier introuvable.'));
                }
                $docs = is_array($row['auth_docs'] ?? null) ? $row['auth_docs'] : array();
                foreach ($docsMeta as $doc) {
                    if (is_array($doc) && trim((string) ($doc['name'] ?? '')) !== '') {
                        $docs[] = $doc;
                    }
                }
                $row['auth_texte'] = $texte;
                $row['allow_reply'] = $allowReply;
                $row['allow_file'] = $allowFile;
                $row['auth_docs'] = $docs;
                $row['auth_updated_at'] = date('c');
                $row['auth_replied'] = false;
                $row['auth_reply_note'] = '';
                $row['admin_changed'] = true;
                PfVoyageStore::saveRow($row);
                $fresh = PfVoyageStore::get($code);
                if (is_array($fresh)) {
                    $row = $fresh;
                }
            }
            $notice = array('mail' => false, 'sms' => false);
            if ($texte !== '') {
                if (method_exists('PfVoyageStore', 'addMessage')) {
                    try {
                        PfVoyageStore::addMessage($code, 'admin', $texte, $adminBy);
                    } catch (Throwable $eMsg) {
                    }
                }
                $notice = pf_visa_dispatch_auth_notice($row, $code);
            }
            $done = 'Message enregistré dans l’espace client.';
            $done .= !empty($notice['mail']) ? ' E-mail envoyé.' : ' E-mail non envoyé.';
            $done .= !empty($notice['sms']) ? ' SMS envoyé.' : ' SMS non envoyé.';
            pf_visa_json(array(
                'success' => true,
                'dossier' => pf_visa_attach_espace($row),
                'message' => $done,
                'mail' => !empty($notice['mail']),
                'sms' => !empty($notice['sms']),
            ));
        }
        pf_visa_json(array('success' => false, 'message' => 'Action inconnue.'));
    } catch (Throwable $e) {
        pf_visa_json(array('success' => false, 'message' => $e->getMessage()));
    }
}

$boot = pf_visa_list_payload();
$c = $boot['counts'];
$bootJson = json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS);
if ($bootJson === false) {
    $bootJson = '{"success":false,"items":[],"counts":{},"lists":{}}';
}

$pageTitle = 'Visa';
$pageNav = 'services';
$pageService = 'visa';
require __DIR__ . '/layout/header.php';
?>
<style>
.app-content{padding:0 !important;background:#070b1c}
#view-visa{
  position:relative;overflow:hidden;min-height:calc(100vh - 72px);
  padding:.9rem 1rem 1.4rem;background:#070b1c;
}
#view-visa .visa-bg-video{
  position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:center;
  z-index:0;pointer-events:none;background:#070b1c;
}
#view-visa::after{
  content:'';position:absolute;inset:0;z-index:1;pointer-events:none;
  background:rgba(7,11,28,.22);
}
.visa-wrap{position:relative;z-index:2;display:flex;flex-direction:column;gap:1rem;max-width:1180px;margin:0 auto}
@media (prefers-reduced-motion: reduce){
  #view-visa .visa-bg-video{display:none}
}
#visa-browse{display:flex;flex-direction:column;gap:0}
#visa-browse .rdv-search-bar{margin:0 !important}
.visa-search-spacer{height:3.25rem;width:100%;flex:0 0 3.25rem}
.rdv-search-bar{margin:0;padding:1rem 1.1rem;border-radius:16px;background:linear-gradient(180deg,#fff,#f8fafc);border:1px solid #e2e8f0;box-shadow:0 8px 24px rgba(15,23,42,.04)}
.rdv-search-label{font-size:.78rem;font-weight:800;color:#334155}
.rdv-search-row{display:flex;gap:.5rem;margin-top:.4rem}
.rdv-search-input{flex:1;border:1px solid #cbd5e1;border-radius:.8rem;padding:.65rem .9rem;font-weight:700}
.rdv-search-btn{border:0;border-radius:.8rem;padding:.65rem 1rem;font-weight:800;cursor:pointer;color:#fff;background:#0b3d6e}
.rdv-search-hint{margin:.45rem 0 0;font-size:.78rem;color:#64748b;min-height:0}
.rdv-search-hint:empty{display:none}
.rdv-search-hint.is-err{color:#b91c1c;font-weight:700}
.rdv-search-hint.is-ok{color:#047857;font-weight:700}
#view-visa .hub-blocs,#visa-kpis.hub-blocs{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:1rem;max-width:920px;width:100%;margin:0 auto}
.hub-bloc{--bloc-accent:#0b3d6e;position:relative;background:#fff;border-radius:1rem;border:1px solid #e8eef7;padding:1.15rem 1rem 1rem 1.15rem;min-height:108px;overflow:hidden;box-shadow:0 8px 22px rgba(15,40,80,.08);cursor:pointer}
.hub-bloc::before{content:'';position:absolute;left:0;top:0;bottom:0;width:5px;background:var(--bloc-accent)}
.hub-bloc::after{content:'';position:absolute;left:0;right:0;bottom:0;height:4px;background:linear-gradient(90deg,var(--bloc-accent),transparent 85%)}
.hub-bloc-tag{position:absolute;top:0;left:0;padding:.28rem .65rem;border-radius:0 0 .75rem 0;font-size:.62rem;font-weight:900;letter-spacing:.06em;color:#fff;background:var(--bloc-accent)}
.hub-bloc-body{display:flex;align-items:center;gap:.75rem;margin-top:1.35rem}
.hub-bloc-ico{width:2.6rem;height:2.6rem;border-radius:.85rem;display:inline-flex;align-items:center;justify-content:center;font-size:1.25rem;color:var(--bloc-accent);background:#f8fafc}
.hub-bloc-label{flex:1;font-size:.92rem;font-weight:800;color:var(--bloc-accent)}
.hub-bloc-num{font-size:1.65rem;font-weight:900;color:var(--bloc-accent)}
.hub-bloc.is-on{outline:2px solid var(--bloc-accent);outline-offset:2px}
.b-visa-new{--bloc-accent:#2563eb}.b-visa-cours{--bloc-accent:#f97316}.b-visa-refus{--bloc-accent:#e11d48}
.b-visa-ok{--bloc-accent:#22c55e}.b-visa-nc{--bloc-accent:#64748b}.b-visa-del{--bloc-accent:#b91c1c}
.hub-del-card{display:flex;align-items:center;gap:.75rem;padding:.75rem;border:1px solid #fecaca;background:#fff7f7;border-radius:.75rem;margin:.15rem 0 .5rem}
.hub-del-card .meta{flex:1;min-width:0}
.hub-del-card .code{font-weight:900;color:#9f1239}
.hub-del-card .name{display:block;font-weight:750;color:#0f172a}
.hub-del-card .sub{display:block;font-size:.74rem;color:#64748b}
.hub-del-go{flex:0 0 auto;background:#b91c1c;color:#fff;border:0;border-radius:.65rem;padding:.5rem .85rem;font-weight:800;cursor:pointer}
.hub-del-note{font-size:.78rem;color:#64748b;margin:.2rem 0 .5rem}
#modal-hub-list{display:none;position:fixed;inset:0;z-index:280;align-items:center;justify-content:center;padding:1rem}
#modal-hub-list.is-on{display:flex}
.hub-list-veil{position:absolute;inset:0;background:rgba(2,12,27,.55);backdrop-filter:blur(3px)}
.hub-list-panel{position:relative;z-index:1;width:min(640px,100%);max-height:min(82vh,720px);background:#fff;border-radius:1.15rem;box-shadow:0 24px 60px rgba(2,12,27,.28);display:flex;flex-direction:column;overflow:hidden}
.hub-list-head{padding:1rem 1.15rem .85rem;border-bottom:1px solid #e2e8f0;display:flex;align-items:flex-start;gap:.75rem}
.hub-list-head h3{margin:0;font-size:1.05rem;font-weight:900;color:#0b3d6e}
.hub-list-head p{margin:.2rem 0 0;font-size:.8rem;color:#64748b}
.hub-list-search-wrap{padding:0 1rem .65rem;border-bottom:1px solid #e2e8f0}
.hub-list-search{width:100%;border:1px solid #cbd5e1;border-radius:10px;padding:.55rem .75rem;font-size:.9rem;font-weight:700}
.hub-list-close{margin-left:auto;color:#94a3b8;font-size:1.15rem;background:transparent;border:0;cursor:pointer}
.hub-list-body{overflow:auto;padding:.65rem .85rem .85rem;flex:1}
.hub-list-row{display:grid;grid-template-columns:1fr auto;gap:.35rem .75rem;padding:.7rem .75rem;border:1px solid #e2e8f0;border-radius:.75rem;margin-bottom:.5rem;background:#f8fafc;width:100%;text-align:left;font:inherit;cursor:pointer}
.hub-list-row:hover{border-color:#93c5fd;background:#eff6ff}
.hub-list-code{font-weight:900;color:#0b3d6e;font-size:.88rem}
.hub-list-name{font-weight:750;color:#0f172a}
.hub-list-meta{font-size:.74rem;color:#64748b;grid-column:1/-1}
.hub-list-open{font-size:.72rem;font-weight:800;color:#2563eb}
.hub-list-row-del{cursor:default;grid-template-columns:1fr auto;align-items:center}
.hub-list-row-del:hover{border-color:#fecaca;background:#fff7f7}
.hub-rest-go{flex:0 0 auto;background:#047857;color:#fff;border:0;border-radius:.65rem;padding:.5rem .85rem;font-weight:800;cursor:pointer}
.hub-list-empty{text-align:center;color:#94a3b8;padding:1.5rem}
.visa-detail{display:none}
.visa-detail.is-on{display:flex;flex-direction:column;gap:.85rem}
#visa-browse.is-off{display:none}
.visa-detail-head{display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap;align-items:center}
.visa-detail-head strong{color:#fff;font-size:1.25rem;font-weight:900;letter-spacing:.04em;text-shadow:0 1px 8px rgba(0,0,0,.45)}
.visa-detail-head button{background:#0b3d6e;border:0;color:#fff;border-radius:.7rem;padding:.45rem .9rem;font-weight:800;cursor:pointer}
.pp-dossier-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:.9rem}
.pp-col{position:relative;display:flex;flex-direction:column;border:1px solid rgba(148,163,184,.28);border-radius:1.15rem;background:linear-gradient(165deg,#fff,#f8fbff);padding:.85rem .9rem 1rem;box-shadow:0 12px 28px rgba(11,61,110,.07);overflow:hidden}
.pp-col::before{content:'';position:absolute;top:0;left:0;right:0;height:3px;background:linear-gradient(90deg,#0b3d6e,#0ea5e9 55%,#14b8a6)}
.pp-col.docs::before{background:linear-gradient(90deg,#0f766e,#0891b2 50%,#2563eb)}
.pp-col h3{margin:0 0 .55rem;color:#0b3d6e;font-size:.95rem}
.pp-info-list{display:flex;flex-direction:column}
.pp-info-row{display:grid;grid-template-columns:minmax(0,38%) minmax(0,1fr);gap:.2rem .5rem;align-items:center;padding:.18rem .3rem;border-radius:.4rem;font-size:.8rem}
.pp-info-row .k{color:#64748b;font-weight:700;font-size:.65rem;letter-spacing:.02em;text-transform:uppercase}
.pp-info-row .v{color:#0f172a;font-weight:750;word-break:break-word}
.pp-status-pill{display:inline-flex;padding:.15rem .5rem;border-radius:999px;font-size:.72rem;font-weight:800;background:#ffedd5;color:#c2410c}
.pp-status-pill.is-done{background:#d1fae5;color:#047857}
.pp-status-pill.is-new{background:#dbeafe;color:#1d4ed8}
.visa-id{display:flex;align-items:center;gap:.7rem;margin-bottom:.45rem;padding-bottom:.45rem;border-bottom:1px solid #e2e8f0;flex-wrap:wrap}
.visa-id img{width:3.4rem;height:3.4rem;border-radius:.9rem;object-fit:cover;border:2px solid #bae6fd;flex-shrink:0}
.visa-id img.visa-id-zoomable{cursor:zoom-in}
.visa-id-meta{min-width:0;flex:1}
.visa-id-meta b{display:block;color:#0b3d6e;font-size:.95rem}
.visa-id-meta span{display:block;color:#64748b;font-size:.75rem;font-weight:650}
.visa-id-price{margin-left:auto;text-align:right;padding:.35rem .55rem;border:1.5px solid #0b3d6e;border-radius:.45rem;background:#f8fafc}
.visa-id-price small{display:block;color:#64748b;font-size:.62rem;font-weight:800;text-transform:uppercase}
.visa-id-price b{display:block;color:#0b3d6e;font-size:1.05rem}
.visa-flag{width:22px;height:15px;object-fit:cover;border-radius:2px;vertical-align:middle;margin-right:.35rem}
.visa-st-btns,.visa-pay-btns{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.55rem;margin:.55rem 0}
.visa-st-btn,.visa-pay-btn{border:0;border-radius:.8rem;padding:.7rem .6rem;font-weight:850;font-size:.8rem;cursor:pointer;color:#fff;background:#94a3b8;display:inline-flex;align-items:center;justify-content:center;gap:.4rem}
.visa-st-btn.st-cours.is-on{background:linear-gradient(135deg,#f97316,#ea580c)}
.visa-st-btn.st-refus.is-on{background:linear-gradient(135deg,#e11d48,#be123c)}
.visa-st-btn.st-reduc.is-on{background:linear-gradient(135deg,#8b5cf6,#6d28d9)}
.visa-st-btn.st-ok.is-on{background:linear-gradient(135deg,#22c55e,#15803d)}
.visa-pay-btn.pay-frais.is-on{background:linear-gradient(135deg,#0ea5e9,#0369a1)}
.visa-pay-btn.pay-acompte.is-on{background:linear-gradient(135deg,#fdba74,#ea580c)}
.visa-pay-btn.pay-total.is-on{background:linear-gradient(135deg,#14b8a6,#0f766e)}
.visa-demarches{background:linear-gradient(180deg,#faf5ff,#fff);border:1px solid #e9d5ff;border-radius:.9rem;padding:.65rem .75rem;margin-top:.55rem}
.visa-demarches h4{margin:0 0 .5rem;color:#6d28d9;font-size:.78rem;font-weight:900;letter-spacing:.06em;text-transform:uppercase}
.visa-dem-grid{display:grid;grid-template-columns:1fr;gap:.45rem}
.visa-dem-card{display:flex;align-items:center;gap:.5rem;border:1px solid #e9d5ff;border-radius:.65rem;padding:.5rem .6rem;background:#fff;font-size:.8rem;font-weight:750}
.visa-sq{width:1.15rem;height:1.15rem;flex-shrink:0;border:2px solid #cbd5e1;border-radius:.22rem;background:#fff;display:inline-flex;align-items:center;justify-content:center}
.visa-sq.is-on{background:#22c55e;border-color:#16a34a}
.visa-sq.is-on::after{content:'';width:.38rem;height:.62rem;margin-top:-.12rem;border:solid #fff;border-width:0 2.4px 2.4px 0;transform:rotate(45deg)}
.pp-docs-stack{display:flex;flex-direction:column;gap:.65rem;margin-bottom:.65rem}
.pp-doc-card{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:.65rem .75rem;align-items:center;border:1px solid #e2e8f0;border-radius:1rem;padding:.75rem .85rem;background:#fff}
.pp-doc-card.is-missing{opacity:.72}
.pp-doc-ico{width:2.4rem;height:2.4rem;border-radius:.8rem;display:inline-flex;align-items:center;justify-content:center;background:#e0f2fe;color:#0369a1}
.pp-doc-title{font-weight:800;color:#0b3d6e;font-size:.86rem}
.pp-doc-meta{margin:.15rem 0 0;font-size:.74rem;color:#64748b}
.pp-doc-dl{color:#0369a1;font-size:.75rem;font-weight:800;text-decoration:none}
.pp-doc-dl.is-off{color:#94a3b8;pointer-events:none}
.visa-auth{background:linear-gradient(180deg,#faf5ff,#fff);border:1px solid #e9d5ff;border-radius:.9rem;padding:.65rem .7rem}
.visa-auth h4{margin:0 0 .5rem;color:#6d28d9;font-size:.78rem;font-weight:900;letter-spacing:.06em;text-transform:uppercase}
.visa-auth-checks{display:grid;grid-template-columns:1fr 1fr;gap:.4rem;margin-bottom:.5rem}
.visa-chk{display:flex;align-items:flex-start;gap:.4rem;border:1px solid #e9d5ff;border-radius:.65rem;padding:.4rem .5rem;background:#fff;cursor:pointer;margin:0}
.visa-chk b{display:block;font-size:.76rem}
.visa-chk small{display:block;font-size:.65rem;color:#64748b;font-weight:600}
.visa-auth-grid{display:grid;grid-template-columns:1.2fr .9fr;gap:.5rem}
.visa-auth-grid textarea{width:100%;min-height:64px;border:1px solid #ddd6fe;border-radius:.6rem;padding:.45rem .55rem;font:inherit;font-size:.8rem}
.visa-auth-save{margin-top:.55rem;width:100%;border:0;border-radius:.7rem;padding:.55rem .8rem;font-weight:900;font-size:.78rem;color:#fff;background:#10b981;cursor:pointer}
.visa-auth-status{margin:.35rem 0 0;text-align:center;font-size:.72rem;font-weight:700;color:#64748b}
.visa-auth-status.ok{color:#15803d}
.visa-io-grid{display:grid;grid-template-columns:1fr 1fr;gap:.75rem}
.visa-io{background:#fff;border:1px solid #e2e8f0;border-radius:1rem;padding:.85rem .95rem;position:relative;overflow:hidden}
.visa-io::before{content:'';position:absolute;left:0;right:0;top:0;height:3px}
.visa-io.files::before{background:linear-gradient(90deg,#38bdf8,#7c3aed)}
.visa-io.msgs::before{background:linear-gradient(90deg,#34d399,#0d9488)}
.visa-io-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:.65rem}
.visa-io h4{margin:0;color:#0b3d6e;font-size:.95rem}
.visa-io.msgs h4{color:#065f46;margin:0 0 .65rem}
.visa-io-dl{display:inline-flex;align-items:center;gap:.35rem;border-radius:999px;padding:.28rem .7rem;background:#e0f2fe;color:#0369a1;font-size:.68rem;font-weight:850;text-decoration:none}
.visa-io-dl.is-off{background:#f1f5f9;color:#94a3b8;pointer-events:none}
.visa-io .lab{margin:0 0 .25rem;font-size:.72rem;font-weight:800;color:#475569}
.visa-io .muted{margin:0 0 .65rem;font-size:.82rem;color:#94a3b8}
.visa-io-preview{border:1px solid #d1fae5;border-radius:.75rem;padding:.65rem .75rem;background:#f8fafc;margin-bottom:.7rem}
.visa-io-preview small{display:block;font-size:.68rem;font-weight:800;color:#94a3b8;margin-bottom:.2rem}
.visa-io-preview p{margin:0;font-size:.86rem;color:#334155;font-weight:700;white-space:pre-wrap}
.visa-io-proofs{margin:0;padding:0;list-style:none}
.visa-io-proofs a{color:#0369a1;font-size:.82rem;font-weight:750}
.visa-reduc-modal{position:fixed;inset:0;z-index:90;background:rgba(15,23,42,.55);display:none;align-items:center;justify-content:center;padding:1.2rem}
.visa-reduc-modal.is-on{display:flex}
.visa-reduc-box{width:min(440px,100%);background:#fff;border-radius:1rem;padding:1.15rem 1.2rem;box-shadow:0 24px 50px rgba(15,23,42,.28)}
.visa-reduc-actions{display:flex;gap:.5rem;justify-content:flex-end}
.visa-reduc-go{background:#0b3d6e;color:#fff;border:0;border-radius:.65rem;padding:.55rem .9rem;font-weight:800;cursor:pointer}
.visa-reduc-no{background:#e2e8f0;color:#334155;border:0;border-radius:.65rem;padding:.55rem .9rem;font-weight:800;cursor:pointer}
.visa-off-modal{position:fixed;inset:0;z-index:320;background:rgba(15,23,42,.55);display:none;align-items:center;justify-content:center;padding:1.2rem}
.visa-off-modal.is-on{display:flex}
.visa-off-box{width:min(420px,100%);background:#fff;border-radius:1rem;padding:1.2rem 1.25rem;box-shadow:0 24px 50px rgba(15,23,42,.28)}
.visa-off-box h3{margin:0 0 .55rem;font-size:1.05rem;font-weight:900;color:#0b3d6e}
.visa-off-box p{margin:0 0 1rem;font-size:.92rem;line-height:1.5;font-weight:650;color:#1e293b}
.visa-off-actions{display:flex;gap:.5rem;justify-content:flex-end}
.visa-off-yes{background:#0b3d6e;color:#fff;border:0;border-radius:.65rem;padding:.55rem 1.1rem;font-weight:800;cursor:pointer}
.visa-off-no{background:#e2e8f0;color:#334155;border:0;border-radius:.65rem;padding:.55rem 1.1rem;font-weight:800;cursor:pointer}
.visa-photo-zoom{position:fixed;inset:0;z-index:80;background:rgba(15,23,42,.72);display:none;align-items:center;justify-content:center;padding:1.5rem}
.visa-photo-zoom.is-on{display:flex}
.visa-photo-zoom img{max-width:min(92vw,640px);max-height:88vh;border-radius:1rem}
.visa-photo-zoom button{position:absolute;top:1rem;right:1rem;width:2.4rem;height:2.4rem;border:0;border-radius:999px;background:#fff;font-size:1.4rem;cursor:pointer}
@media(max-width:1200px){.visa-st-btns,.visa-pay-btns{grid-template-columns:1fr 1fr}}
@media(max-width:980px){.pp-dossier-grid,.visa-auth-checks,.visa-auth-grid,.visa-io-grid{grid-template-columns:1fr}}
@media(max-width:900px){.hub-blocs{grid-template-columns:1fr}}
@media(max-width:560px){.visa-st-btns,.visa-pay-btns{grid-template-columns:1fr}}
<?php if (function_exists('pf_loader_css')) echo pf_loader_css(); ?>
#pf-load.pf-ld-overlay{display:none}
#pf-load.pf-ld-overlay.is-on{display:flex}
</style>
<section id="view-visa" class="is-on">
  <video class="visa-bg-video" id="visa-bg-video" autoplay muted loop playsinline preload="auto" aria-hidden="true">
    <source src="https://paisiblefly.com/visa.mp4" type="video/mp4">
  </video>
  <div class="visa-wrap">
    <div id="visa-browse">
      <div class="rdv-search-bar">
        <label class="rdv-search-label" for="visa-search-input">Numéro de dossier</label>
        <div class="rdv-search-row">
          <input type="text" id="visa-search-input" class="rdv-search-input" maxlength="9" placeholder="V-XXX-XXX" autocomplete="off">
          <button type="button" id="visa-search-btn" class="rdv-search-btn">Rechercher</button>
        </div>
        <p class="rdv-search-hint" id="visa-search-hint"></p>
      </div>
      <div class="visa-search-spacer" aria-hidden="true"></div>
      <div class="visa-kpis visa-blocs hub-blocs" id="visa-kpis">
        <article class="hub-bloc b-visa-new is-on" role="button" tabindex="0" data-visa-filter="nouveaux">
          <span class="hub-bloc-tag">BLOC 01</span>
          <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-star"></i></span><span class="hub-bloc-label">Nouveaux dossiers</span><span class="hub-bloc-num" id="visa-c-nouveaux"><?= (int) ($c['nouveaux'] ?? 0) ?></span></div>
        </article>
        <article class="hub-bloc b-visa-cours" role="button" tabindex="0" data-visa-filter="en_cours">
          <span class="hub-bloc-tag">BLOC 02</span>
          <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-spinner"></i></span><span class="hub-bloc-label">Dossier en cours</span><span class="hub-bloc-num" id="visa-c-en_cours"><?= (int) ($c['en_cours'] ?? 0) ?></span></div>
        </article>
        <article class="hub-bloc b-visa-refus" role="button" tabindex="0" data-visa-filter="refus">
          <span class="hub-bloc-tag">BLOC 03</span>
          <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-ban"></i></span><span class="hub-bloc-label">Dossier Refus</span><span class="hub-bloc-num" id="visa-c-refus"><?= (int) ($c['refus'] ?? 0) ?></span></div>
        </article>
        <article class="hub-bloc b-visa-ok" role="button" tabindex="0" data-visa-filter="approuve">
          <span class="hub-bloc-tag">BLOC 04</span>
          <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-circle-check"></i></span><span class="hub-bloc-label">Dossier Approuvé</span><span class="hub-bloc-num" id="visa-c-approuve"><?= (int) ($c['approuve'] ?? 0) ?></span></div>
        </article>
        <article class="hub-bloc b-visa-nc" role="button" tabindex="0" data-visa-filter="non_confirme">
          <span class="hub-bloc-tag">BLOC 05</span>
          <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-regular fa-clock"></i></span><span class="hub-bloc-label">Dossier non confirmé</span><span class="hub-bloc-num" id="visa-c-non_confirme"><?= (int) ($c['non_confirme'] ?? 0) ?></span></div>
        </article>
        <article class="hub-bloc b-visa-del" role="button" tabindex="0" data-visa-filter="supprime">
          <span class="hub-bloc-tag">BLOC 06</span>
          <div class="hub-bloc-body"><span class="hub-bloc-ico"><i class="fa-solid fa-trash"></i></span><span class="hub-bloc-label">Supprimer dossier</span><span class="hub-bloc-num" id="visa-c-supprime"><?= (int) ($c['supprime'] ?? 0) ?></span></div>
        </article>
      </div>
    </div>
    <div class="visa-detail" id="visa-detail"></div>
  </div>
</section>
<div id="modal-hub-list" aria-hidden="true">
  <div class="hub-list-veil" id="hub-list-veil"></div>
  <div class="hub-list-panel" role="dialog">
    <div class="hub-list-head">
      <div>
        <h3 id="hub-list-title">Dossiers visa</h3>
        <p id="hub-list-desc">Liste déroulante des dossiers de ce bloc.</p>
      </div>
      <button type="button" class="hub-list-close" id="hub-list-close" aria-label="Fermer"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="hub-list-search-wrap">
      <label for="hub-list-search" id="hub-list-search-label" style="display:block;font-size:.72rem;font-weight:800;color:#334155;margin-bottom:.3rem">Rechercher un dossier</label>
      <input type="search" id="hub-list-search" class="hub-list-search" placeholder="Ex. V-123-456, nom ou e-mail…" autocomplete="off" />
      <div id="hub-del-hit" hidden></div>
    </div>
    <div class="hub-list-body" id="hub-list-body"></div>
  </div>
</div>
<div id="visa-off-modal" class="visa-off-modal" aria-hidden="true">
  <div class="visa-off-box" role="dialog" aria-modal="true">
    <h3 id="visa-off-title">Confirmation</h3>
    <p id="visa-off-msg"></p>
    <div class="visa-off-actions">
      <button type="button" class="visa-off-no" id="visa-off-no">Non</button>
      <button type="button" class="visa-off-yes" id="visa-off-yes">Oui</button>
    </div>
  </div>
</div>
<script>
window.PF_VISA_BOOT = <?= $bootJson ?>;
(function () {
  var boot = window.PF_VISA_BOOT || {};
  var items = Array.isArray(boot.items) ? boot.items : [];
  var lists = boot.lists || {};
  var filter = 'nouveaux';
  var currentRows = [];
  var titles = {
    nouveaux: 'Nouveaux dossiers', en_cours: 'Dossier en cours', refus: 'Dossier Refus',
    approuve: 'Dossier Approuvé', non_confirme: 'Dossier non confirmé',
    supprime: 'Supprimer dossier'
  };
  var $ = function (id) { return document.getElementById(id); };
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
  }
  function formatVisaCode(v) {
    var d = String(v || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
    if (d.charAt(0) === 'V') d = d.slice(1);
    d = d.replace(/\D/g, '').slice(0, 6);
    if (!d) return '';
    if (d.length <= 3) return 'V-' + d;
    return 'V-' + d.slice(0, 3) + '-' + d.slice(3);
  }
  function visaBlocOf(it) {
    var b = String((it && it.bloc) || '').toLowerCase();
    if (['nouveaux', 'en_cours', 'refus', 'approuve', 'non_confirme', 'supprime'].indexOf(b) >= 0) return b;
    var st = String((it && (it.status || it.etat)) || 'recu').toLowerCase();
    if (st === 'refuse' || st === 'refus' || st === 'rejected') return 'refus';
    if (st === 'valide' || st === 'approuve' || st === 'approved') return 'approuve';
    if (st === 'en_cours' || st === 'rdv' || st === 'cours') return 'en_cours';
    if (st === 'non_confirme' || st === 'nonconfirme') return 'non_confirme';
    if (st === 'supprime' || st === 'supprimer' || st === 'deleted') return 'supprime';
    return 'nouveaux';
  }
  var visaBusy = false;
  function visaLoaderOn() {
    var el = document.getElementById('pf-load');
    if (el) el.classList.add('is-on');
  }
  function visaLoaderOff() {
    var el = document.getElementById('pf-load');
    if (el) el.classList.remove('is-on');
  }
  function confirmVisaOff(label, onYes, opts) {
    var modal = $('visa-off-modal');
    if (!modal) return;
    opts = opts || {};
    var title = $('visa-off-title');
    var msg = $('visa-off-msg');
    if (title) title.textContent = opts.title || label || 'Confirmation';
    if (msg) {
      msg.textContent = opts.message || ('Une fois le bouton « ' + (label || 'cette option') + ' » désactivé, le client recevra une notification dans son espace. Êtes-vous sûr de le désactiver ?');
    }
    function closeOff() {
      modal.classList.remove('is-on');
      modal.setAttribute('aria-hidden', 'true');
    }
    var noBtn = $('visa-off-no');
    var yesBtn = $('visa-off-yes');
    if (noBtn) {
      noBtn.style.display = '';
      noBtn.textContent = 'Non';
      noBtn.onclick = function () { closeOff(); };
    }
    if (yesBtn) {
      yesBtn.style.display = '';
      yesBtn.textContent = 'Oui';
      yesBtn.onclick = function () {
        closeOff();
        if (typeof onYes === 'function') onYes();
      };
    }
    modal.onclick = function (ev) { if (ev.target === modal) closeOff(); };
    modal.classList.add('is-on');
    modal.setAttribute('aria-hidden', 'false');
  }
  function showVisaOk(text, title) {
    var modal = $('visa-off-modal');
    if (!modal) return;
    var t = $('visa-off-title');
    var msg = $('visa-off-msg');
    if (t) t.textContent = title || 'Information';
    if (msg) msg.textContent = text || 'Opération réussie.';
    var noBtn = $('visa-off-no');
    var yesBtn = $('visa-off-yes');
    if (noBtn) noBtn.style.display = 'none';
    if (yesBtn) {
      yesBtn.style.display = '';
      yesBtn.textContent = 'OK';
      yesBtn.onclick = function () {
        modal.classList.remove('is-on');
        modal.setAttribute('aria-hidden', 'true');
        if (noBtn) noBtn.style.display = '';
        yesBtn.textContent = 'Oui';
      };
    }
    modal.classList.add('is-on');
    modal.setAttribute('aria-hidden', 'false');
  }
  function visaLoaderWait(thenFn) {
    if (visaBusy) return;
    visaBusy = true;
    visaLoaderOn();
    var ms = 3000 + Math.floor(Math.random() * 2001);
    setTimeout(function () {
      Promise.resolve(typeof thenFn === 'function' ? thenFn() : null)
        .catch(function () {})
        .then(function () {
          visaLoaderOff();
          visaBusy = false;
        });
    }, ms);
  }
  function fdAjax(action, extra) {
    var fd = new FormData();
    fd.append('ajax', action);
    if (extra) Object.keys(extra).forEach(function (k) { fd.append(k, extra[k]); });
    return fetch('/visa.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.text(); })
      .then(function (txt) {
        try { return JSON.parse(txt); }
        catch (e) { return { success: false, message: 'Réponse invalide' }; }
      });
  }
  function paintCounts(c) {
    c = c || {};
    ['nouveaux', 'en_cours', 'refus', 'approuve', 'non_confirme', 'supprime'].forEach(function (k) {
      var el = $('visa-c-' + k);
      if (el) el.textContent = String(c[k] || 0);
    });
  }
  function setHint(msg, err) {
    var h = $('visa-search-hint');
    if (!h) return;
    h.textContent = msg || '';
    h.classList.toggle('is-err', !!err);
    h.classList.toggle('is-ok', !!msg && !err);
  }
  function showBrowse(on) {
    var browse = $('visa-browse');
    var detail = $('visa-detail');
    if (browse) browse.classList.toggle('is-off', !on);
    if (!on) return;
    if (detail) { detail.classList.remove('is-on'); detail.innerHTML = ''; }
  }
  function closeModal() {
    var m = $('modal-hub-list');
    if (m) { m.classList.remove('is-on'); m.setAttribute('aria-hidden', 'true'); }
  }
  function paintRows(rows) {
    var body = $('hub-list-body');
    if (!body) return;
    if (!rows.length) {
      body.innerHTML = '<p class="hub-list-empty">Aucun dossier dans ce bloc.</p>';
      return;
    }
    body.innerHTML = rows.map(function (r) {
      var code = String(r.code || '');
      var extra = [r.destination || '', r.type_visa || '', r.email || ''].filter(Boolean).join(' · ');
      if (filter === 'supprime') {
        return '<div class="hub-list-row hub-list-row-del">'
          + '<div class="meta"><span class="hub-list-code">' + esc(code || '—') + '</span>'
          + '<span class="hub-list-name">' + esc(r.nom || '—') + '</span>'
          + '<span class="hub-list-meta">' + esc(extra) + '</span></div>'
          + '<button type="button" class="hub-rest-go" data-restore="' + esc(code) + '">Restaurer</button></div>';
      }
      return '<button type="button" class="hub-list-row" data-open="' + esc(code) + '">'
        + '<span class="hub-list-code">' + esc(code || '—') + '</span>'
        + '<span class="hub-list-open">Ouvrir</span>'
        + '<span class="hub-list-name">' + esc(r.nom || '—') + '</span>'
        + '<span class="hub-list-meta">' + esc(extra) + '</span></button>';
    }).join('');
  }
  function openList(key) {
    filter = key;
    document.querySelectorAll('#visa-kpis [data-visa-filter]').forEach(function (b) {
      b.classList.toggle('is-on', b.getAttribute('data-visa-filter') === key);
    });
    currentRows = lists[key] || items.filter(function (it) { return visaBlocOf(it) === key; });
    $('hub-list-title').textContent = titles[key] || 'Dossiers visa';
    var lab = $('hub-list-search-label');
    var inp = $('hub-list-search');
    var hit = $('hub-del-hit');
    if (key === 'supprime') {
      $('hub-list-desc').textContent = 'Cherchez un code V-XXX-XXX, puis supprimez le dossier s’il existe.';
      if (lab) lab.textContent = 'Rechercher uniquement le code V-XXX-XXX';
      if (inp) { inp.placeholder = 'V-XXX-XXX'; inp.value = ''; }
      if (hit) { hit.hidden = false; hit.innerHTML = '<p class="hub-del-note">Saisissez le numéro complet. Les dossiers déjà supprimés apparaissent ci-dessous.</p>'; }
    } else {
      $('hub-list-desc').textContent = currentRows.length + ' dossier(s) dans ce bloc.';
      if (lab) lab.textContent = 'Rechercher un dossier';
      if (inp) { inp.placeholder = 'Ex. V-123-456, nom ou e-mail…'; inp.value = ''; }
      if (hit) { hit.hidden = true; hit.innerHTML = ''; }
    }
    paintRows(currentRows);
    var m = $('modal-hub-list');
    m.classList.add('is-on');
    m.setAttribute('aria-hidden', 'false');
  }
  function visaDestView(d) {
    var raw = String((d && (d.destination || d.pays)) || '').trim();
    var flagSrc = (d && d.dest_flag) || '';
    var flagHtml = flagSrc ? '<img class="visa-flag" src="' + esc(flagSrc) + '" alt="">' : '';
    return { html: (flagHtml ? flagHtml + ' ' : '') + esc(raw || '—') };
  }
  function renderDetail(d) {
    var detailEl = $('visa-detail');
    if (!d || !detailEl) return;
    closeModal();
    showBrowse(false);
    var nFiles = parseInt(d.files_count || (Array.isArray(d.files) ? d.files.length : 0), 10) || 0;
    var pdfOk = !!d.has_pdf;
    var zipOk = nFiles > 0;
    var cur = (d.status === 'rdv') ? 'en_cours' : (d.status || 'recu');
    var st = d.status || 'recu';
    var pillClass = st === 'valide' ? ' is-done' : (st === 'en_cours' || st === 'rdv' ? '' : (st === 'recu' ? ' is-new' : ''));
    var tel = String((d.dial || '') + ' ' + (d.telephone || '')).trim() || '—';
    function infoRow(k, vHtml) {
      return '<div class="pp-info-row"><span class="k">' + esc(k) + '</span><span class="v">' + vHtml + '</span></div>';
    }
    var base = '/visa.php';
    var pdfHref = base + '?ajax=voyage_file&code=' + encodeURIComponent(d.code) + '&kind=pdf';
    var zipHref = base + '?ajax=voyage_file&code=' + encodeURIComponent(d.code) + '&kind=zip';
    var photoHref = d.has_photo
      ? (base + '?ajax=voyage_file&code=' + encodeURIComponent(d.code) + '&kind=photo')
      : ('https://ui-avatars.com/api/?name=' + encodeURIComponent(d.nom || 'Client') + '&background=0b3d6e&color=fff&size=128');
    var zipMeta = zipOk ? (nFiles + ' document' + (nFiles > 1 ? 's' : '') + ' — ZIP ' + d.code) : 'Aucune pièce jointe fournie';
    var proofs = Array.isArray(d.proofs) ? d.proofs : [];
    var sentHtml = '';
    if (proofs.length) {
      sentHtml = '<ul class="visa-io-proofs">';
      proofs.forEach(function (p) {
        var w = encodeURIComponent(p.which || '');
        var nm = String(p.name || 'preuve.pdf');
        var href = base + '?ajax=voyage_file&code=' + encodeURIComponent(d.code) + '&kind=preuve&which=' + w;
        sentHtml += '<li><a href="' + href + '" download="' + esc(nm) + '">' + esc((p.sent_at ? (String(p.sent_at) + ' — ') : '') + nm) + '</a></li>';
      });
      sentHtml += '</ul>';
    } else {
      sentHtml = '<p class="muted">' + (zipOk ? esc(zipMeta) : 'Aucun fichier reçu') + '</p>';
    }
    var created = (d.created_at || '').replace('T', ' ').slice(0, 16);
    var msgs = Array.isArray(d.messages) ? d.messages : [];
    var adminMsg = String(d.auth_texte || '').trim() || 'Aucun message';
    var replies = [];
    msgs.forEach(function (m) {
      var txt = String((m && m.text) || '').trim();
      if (!txt) return;
      if (String((m && m.from) || '') === 'admin') {
        if (!String(d.auth_texte || '').trim()) adminMsg = txt;
      } else replies.push(txt);
    });
    if (d.auth_message && d.auth_message.reply_note) replies.unshift(String(d.auth_message.reply_note));
    var repliesHtml = replies.length ? replies.join(' · ') : 'Aucune';
    function payBtn(flag, cls, ico, lab, on) {
      return '<button type="button" class="visa-pay-btn ' + cls + (on ? ' is-on' : '') + '" data-visa-pay="' + flag + '"><i class="fa-solid ' + ico + '"></i> ' + lab + '</button>';
    }
    function stBtn(val, cls, ico, lab) {
      return '<button type="button" class="visa-st-btn ' + cls + (cur === val ? ' is-on' : '') + '" data-visa-st="' + val + '"><i class="fa-solid ' + ico + '"></i> ' + lab + '</button>';
    }
    var payFrais = !!d.pay_frais_dossier, payAcompte = !!d.pay_acompte, payTotal = !!d.pay_totalite;
    function visaMoney(n) {
      var x = Math.max(0, parseInt(n, 10) || 0);
      return x.toFixed(2).replace('.', ',') + ' $';
    }
    var totAv = parseInt(d.prix_avance, 10) || 0;
    var totAp = parseInt(d.prix_apres_visa, 10) || 0;
    var totOu = parseInt(d.prix_ouverture, 10) || 0;
    var totAll = totAv + totAp + totOu;
    var reducPct = parseInt(d.reduction_pct, 10) || 0;
    if (reducPct < 0) reducPct = 0;
    if (reducPct > 100) reducPct = 100;
    var keep = (100 - reducPct) / 100;
    var avNet = Math.round(totAv * keep);
    var apNet = Math.round(totAp * keep);
    var restPay = avNet + apNet + totOu;
    if (payFrais) restPay -= totOu;
    if (payAcompte) restPay -= avNet;
    if (payTotal) restPay -= apNet;
    if (restPay < 0) restPay = 0;
    var reducLabel = reducPct > 0 ? ('- ' + reducPct + ' %') : 'Aucune';
    var prixTotalTxt = (d.prix_total_a_payer && d.prix_total_a_payer !== '—') ? d.prix_total_a_payer : (totAll > 0 ? visaMoney(totAll) : '—');
    var prixRestTxt = (d.prix_a_payer && d.prix_a_payer !== '—') ? d.prix_a_payer : (totAll > 0 ? visaMoney(restPay) : '—');
    var destHtml = visaDestView(d).html;
    var ecsRaw = String(d.espace_client_status || 'Aucune connexion');
    var ecsOk = (ecsRaw === 'Connecté' || ecsRaw === 'Déjà connecté');
    var ecs = esc(ecsOk ? 'Déjà connecté' : (ecsRaw || 'Aucune connexion'));
    var ecPill = ecsOk ? ' is-done' : '';
    detailEl.innerHTML = '<div class="visa-detail-head"><div><strong>' + esc(d.code) + '</strong></div>'
      + '<div style="display:flex;gap:.45rem;flex-wrap:wrap">'
      + '<button type="button" id="visa-detail-change">Changer dossier</button>'
      + '<button type="button" id="visa-detail-close">Fermer</button></div></div>'
      + '<div class="pp-dossier-grid">'
      + '<div class="pp-col info"><h3><i class="fa-solid fa-user"></i> Informations client</h3>'
      + '<div class="visa-id"><img src="' + esc(photoHref) + '" alt="Photo"' + (d.has_photo ? ' class="visa-id-zoomable"' : '') + '>'
      + '<div class="visa-id-meta"><b>' + esc(d.nom || '—') + '</b><span>' + esc(tel) + '</span><span>' + esc(d.email || '') + '</span></div>'
      + '<div class="visa-id-price"><small>Reste à payer</small><b>' + esc(prixRestTxt) + '</b></div></div>'
      + '<div class="pp-info-list">'
      + infoRow('Naissance', esc(d.date_naissance))
      + infoRow('Genre', esc(d.genre))
      + infoRow('État civil', esc(d.etat_civil))
      + infoRow('Destination', destHtml)
      + infoRow('Type de visa', esc(d.type_visa))
      + infoRow('Voyage avec', esc(d.type_voyage))
      + infoRow('Soumission', esc(created))
      + infoRow('Prix Total à payer', esc(prixTotalTxt))
      + infoRow('Reduction %', esc(reducLabel))
      + infoRow('Frais d\'ouverture de dossier', esc(d.frais_ouverture || '—'))
      + '<div class="pp-info-row"><span class="k">Espace client</span><span class="v"><span class="pp-status-pill' + ecPill + '">' + ecs + '</span></span></div>'
      + '<div class="pp-info-row"><span class="k">Statut</span><span class="v"><span class="pp-status-pill' + pillClass + '">' + esc(d.status_label || st) + '</span></span></div>'
      + '</div>'
      + '<div class="visa-demarches"><h4>Frais de démarches</h4><div class="visa-dem-grid">'
      + '<div class="visa-dem-card"><span class="visa-sq' + (payAcompte ? ' is-on' : '') + '"></span>Le demandeur a payé l\'acompte ?</div>'
      + '<div class="visa-dem-card"><span class="visa-sq' + (payTotal ? ' is-on' : '') + '"></span>Le demandeur a payé la totalité ?</div>'
      + '</div></div></div>'
      + '<div class="pp-col docs"><h3><i class="fa-solid fa-paperclip"></i> Documents &amp; pièces jointes</h3>'
      + '<div class="pp-docs-stack">'
      + '<div class="pp-doc-card' + (pdfOk ? '' : ' is-missing') + '"><span class="pp-doc-ico"><i class="fa-solid fa-file-pdf"></i></span><div class="pp-doc-body"><div class="pp-doc-title">Formulaire PDF</div><p class="pp-doc-meta">Dossier complet soumis — ' + esc(d.code) + '</p></div>'
      + '<a class="pp-doc-dl' + (pdfOk ? '' : ' is-off') + '" href="' + (pdfOk ? pdfHref : '#') + '"' + (pdfOk ? ' download' : ' aria-disabled="true"') + '><i class="fa-solid fa-download"></i> Télécharger</a></div>'
      + '<div class="pp-doc-card' + (zipOk ? '' : ' is-missing') + '"><span class="pp-doc-ico"><i class="fa-solid fa-folder-open"></i></span><div class="pp-doc-body"><div class="pp-doc-title">Pièces jointes client</div><p class="pp-doc-meta">' + esc(zipMeta) + '</p></div>'
      + '<a class="pp-doc-dl' + (zipOk ? '' : ' is-off') + '" href="' + (zipOk ? zipHref : '#') + '"' + (zipOk ? ' download' : ' aria-disabled="true"') + '><i class="fa-solid fa-download"></i> Télécharger</a></div>'
      + '</div>'
      + '<div class="visa-auth"><h4>Autorisations</h4><div class="visa-auth-checks">'
      + '<label class="visa-chk"><input type="checkbox" id="visa-allow-reply"' + (d.allow_reply ? ' checked' : '') + '><span><b>L\'utilisateur vous écrit ?</b><small>Case vide = champ écriture invisible chez le demandeur</small></span></label>'
      + '<label class="visa-chk"><input type="checkbox" id="visa-allow-file"' + (d.allow_file ? ' checked' : '') + '><span><b>Il vous envoie un fichier ?</b><small>Case vide = zone upload invisible chez le demandeur</small></span></label>'
      + '</div><div class="visa-auth-grid"><div><label class="lab" for="visa-auth-text">Message pour le demandeur</label>'
      + '<textarea id="visa-auth-text">' + esc(String(d.auth_texte || '')) + '</textarea></div>'
      + '<div><label class="lab" for="visa-auth-docs">Documents à télécharger (optionnel)</label>'
      + '<input id="visa-auth-docs" type="file" multiple accept=".jpg,.jpeg,.png,.gif,.tif,.tiff,.pdf,image/*,application/pdf">'
      + '<p class="visa-auth-hint">JPG, PNG, GIF, TIFF, PDF — max 20 Mo / fichier</p></div></div>'
      + '<button type="button" class="visa-auth-save" id="visa-auth-save"><i class="fa-solid fa-paper-plane"></i> ENREGISTRER LE MESSAGE</button>'
      + '<p class="visa-auth-status" id="visa-auth-status">Dossier prêt.</p></div></div></div>'
      + '<div class="visa-st-btns">'
      + stBtn('en_cours', 'st-cours', 'fa-spinner', 'Dossier en cours')
      + stBtn('refuse', 'st-refus', 'fa-ban', 'Dossier Refus')
      + '<button type="button" class="visa-st-btn st-reduc' + (reducPct > 0 ? ' is-on' : '') + '" id="visa-btn-reduc"><i class="fa-solid fa-percent"></i> % Réductions</button>'
      + stBtn('valide', 'st-ok', 'fa-circle-check', 'Dossier Approuvé')
      + '</div>'
      + '<div class="visa-pay-btns">'
      + payBtn('contrat', '', 'fa-file-signature', 'Envoyer le contrat', false)
      + payBtn('frais_dossier', 'pay-frais', 'fa-receipt', 'Frais de dossier', payFrais)
      + payBtn('acompte', 'pay-acompte', 'fa-coins', 'Acompte', payAcompte)
      + payBtn('totalite', 'pay-total', 'fa-sack-dollar', 'Totalité', payTotal)
      + '</div>'
      + '<div class="visa-io-grid"><div class="visa-io files"><div class="visa-io-head"><h4>Fichiers</h4>'
      + '<a class="visa-io-dl' + (zipOk ? '' : ' is-off') + '" href="' + (zipOk ? zipHref : '#') + '"' + (zipOk ? ' download' : ' aria-disabled="true"') + '><i class="fa-solid fa-cloud-arrow-down"></i> TÉLÉCHARGER</a></div>'
      + '<p class="lab">Documents publiés pour le demandeur</p><p class="muted">Aucun</p>'
      + '<p class="lab">Fichiers envoyés par le demandeur</p>' + sentHtml + '</div>'
      + '<div class="visa-io msgs"><h4>Messages</h4><div class="visa-io-preview"><small>Message admin actuel</small><p>' + esc(adminMsg) + '</p></div>'
      + '<p class="lab">Réponses reçues du demandeur</p><p class="muted">' + esc(repliesHtml) + '</p></div></div>';
    detailEl.classList.add('is-on');
    detailEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
    $('visa-detail-close').onclick = function () { showBrowse(true); };
    $('visa-detail-change').onclick = function () { showBrowse(true); openList(filter); };
    detailEl.querySelectorAll('[data-visa-st]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var val = btn.getAttribute('data-visa-st') || '';
        if (!val) return;
        var lab = (btn.textContent || '').replace(/\s+/g, ' ').trim() || 'ce bouton';
        var run = function (next) {
          visaLoaderWait(function () {
            return fdAjax('voyage_status', { code: d.code, status: next }).then(function (res) {
              if (res && res.success && res.dossier) renderDetail(res.dossier);
              else alert((res && res.message) || 'Erreur statut');
            });
          });
        };
        if (btn.classList.contains('is-on')) {
          confirmVisaOff(lab, function () { run('recu'); });
          return;
        }
        run(val);
      });
    });
    var reducBtn = $('visa-btn-reduc');
    if (reducBtn) reducBtn.onclick = function () { openVisaReducModal(d); };
    detailEl.querySelectorAll('[data-visa-pay]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var flag = btn.getAttribute('data-visa-pay') || '';
        if (flag === 'contrat' || flag === '') return;
        var lab = (btn.textContent || '').replace(/\s+/g, ' ').trim() || 'ce bouton';
        var run = function (on) {
          visaLoaderWait(function () {
            return fdAjax('voyage_pay', { code: d.code, flag: flag, on: on }).then(function (res) {
              if (res && res.success && res.dossier) renderDetail(res.dossier);
              else alert((res && res.message) || 'Erreur');
            });
          });
        };
        if (btn.classList.contains('is-on')) {
          confirmVisaOff(lab, function () { run('0'); });
          return;
        }
        run('1');
      });
    });
    var saveAuth = $('visa-auth-save');
    if (saveAuth) saveAuth.onclick = function () {
      var stEl = $('visa-auth-status');
      var fd = new FormData();
      fd.append('ajax', 'voyage_auth_message');
      fd.append('code', d.code || '');
      fd.append('texte', ($('visa-auth-text') || {}).value || '');
      fd.append('allow_reply', ($('visa-allow-reply') && $('visa-allow-reply').checked) ? '1' : '0');
      fd.append('allow_file', ($('visa-allow-file') && $('visa-allow-file').checked) ? '1' : '0');
      var docsInp = $('visa-auth-docs');
      if (docsInp && docsInp.files) {
        for (var i = 0; i < docsInp.files.length; i++) fd.append('docs[]', docsInp.files[i]);
      }
      if (stEl) { stEl.textContent = 'Enregistrement…'; stEl.classList.remove('ok'); }
      fetch('/visa.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (res && res.success && res.dossier) {
            renderDetail(res.dossier);
            var done = $('visa-auth-status');
            if (done) {
              done.textContent = res.message || 'Message enregistré dans l’espace client.';
              done.classList.add('ok');
            }
          } else if (stEl) stEl.textContent = (res && res.message) || 'Erreur enregistrement';
        })
        .catch(function () {
          if (stEl) stEl.textContent = 'Erreur réseau.';
        });
    };
    var zImg = detailEl.querySelector('img.visa-id-zoomable');
    if (zImg) {
      zImg.addEventListener('click', function () {
        var box = $('visa-photo-zoom');
        if (!box) {
          box = document.createElement('div');
          box.id = 'visa-photo-zoom';
          box.className = 'visa-photo-zoom';
          box.innerHTML = '<button type="button">×</button><img alt="Photo">';
          document.body.appendChild(box);
          box.addEventListener('click', function (ev) {
            if (ev.target === box || (ev.target && ev.target.tagName === 'BUTTON')) box.classList.remove('is-on');
          });
        }
        var big = box.querySelector('img');
        if (big) big.src = zImg.src;
        box.classList.add('is-on');
      });
    }
  }
  function openVisaReducModal(d) {
    var modal = $('visa-reduc-modal');
    if (!modal) {
      modal = document.createElement('div');
      modal.id = 'visa-reduc-modal';
      modal.className = 'visa-reduc-modal';
      modal.innerHTML = '<div class="visa-reduc-box"><div id="visa-reduc-step1"><p>Cette réduction l\'unique personne qui peut le faire c\'est Monsieur Tayler assurez-vous avoir son autorisation avant d\'agir.</p><div class="visa-reduc-actions"><button type="button" class="visa-reduc-no" id="visa-reduc-cancel">Annuler</button><button type="button" class="visa-reduc-go" id="visa-reduc-continue">Continuer</button></div></div><div id="visa-reduc-step2" hidden><label for="visa-reduc-pct">Pourcentage de réduction</label><input id="visa-reduc-pct" type="number" min="0" max="100" step="1"><div class="visa-reduc-actions"><button type="button" class="visa-reduc-no" id="visa-reduc-back">Annuler</button><button type="button" class="visa-reduc-go" id="visa-reduc-ok">Valider</button></div></div></div>';
      document.body.appendChild(modal);
    }
    var step1 = $('visa-reduc-step1'), step2 = $('visa-reduc-step2'), inp = $('visa-reduc-pct');
    function closeM() { modal.classList.remove('is-on'); }
    if (step1) step1.hidden = false;
    if (step2) step2.hidden = true;
    if (inp) inp.value = (parseInt(d.reduction_pct, 10) > 0) ? String(parseInt(d.reduction_pct, 10)) : '';
    modal.classList.add('is-on');
    $('visa-reduc-cancel').onclick = closeM;
    $('visa-reduc-back').onclick = closeM;
    modal.onclick = function (ev) { if (ev.target === modal) closeM(); };
    $('visa-reduc-continue').onclick = function () { step1.hidden = true; step2.hidden = false; };
    $('visa-reduc-ok').onclick = function () {
      var n = parseInt(inp && inp.value ? inp.value : '0', 10);
      if (isNaN(n) || n < 0 || n > 100) { alert('Indiquez un pourcentage entre 0 et 100.'); return; }
      fdAjax('voyage_reduction', { code: d.code, pct: String(n) }).then(function (res) {
        if (res && res.success && res.dossier) { closeM(); renderDetail(res.dossier); }
        else alert((res && res.message) || 'Erreur réduction');
      });
    };
  }
  function openVisaCode(code) {
    var c = formatVisaCode(code);
    if (!/^V-\d{3}-\d{3}$/.test(c)) {
      setHint('Format invalide. Utilisez V-XXX-XXX.', true);
      return;
    }
    setHint('Ouverture…');
    fdAjax('voyage_get', { code: c }).then(function (res) {
      if (!res || !res.success || !res.dossier) {
        setHint('ce dossier n\'existe pas sur las base des données, veuillez vérifier le numéro et reessayer à nouveau.', true);
        return;
      }
      setHint('');
      renderDetail(res.dossier);
    });
  }
  document.querySelectorAll('#visa-kpis [data-visa-filter]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      openList(btn.getAttribute('data-visa-filter') || 'nouveaux');
    });
  });
  $('hub-list-close').addEventListener('click', closeModal);
  $('hub-list-veil').addEventListener('click', closeModal);
  function showDelHit(d) {
    var hit = $('hub-del-hit');
    if (!hit) return;
    if (!d) {
      hit.innerHTML = '<p class="hub-del-note">Aucun dossier ne correspond à ce code.</p>';
      return;
    }
    var already = String(d.status || '') === 'supprime' || visaBlocOf(d) === 'supprime';
    var extra = [d.destination || d.pays || '', d.email || ''].filter(Boolean).join(' · ');
    var btn = already
      ? '<span class="hub-del-note">Déjà dans ce bloc.</span>'
      : '<button type="button" class="hub-del-go" data-del="' + esc(d.code || '') + '">Supprimer</button>';
    hit.innerHTML = '<div class="hub-del-card"><div class="meta"><span class="code">' + esc(d.code || '') + '</span>'
      + '<span class="name">' + esc(d.nom || d.nom_complet || '—') + '</span>'
      + '<span class="sub">' + esc(extra) + '</span></div>' + btn + '</div>';
  }
  function refreshVisaLists() {
    return fdAjax('voyage_list', {}).then(function (res) {
      if (!res || !res.success) return res;
      items = res.items || [];
      lists = res.lists || lists;
      paintCounts(res.counts || {});
      return res;
    });
  }
  function deleteVisaCode(code) {
    var c = formatVisaCode(code);
    if (!/^V-\d{3}-\d{3}$/.test(c)) return;
    visaLoaderWait(function () {
      return fdAjax('voyage_delete', { code: c }).then(function (res) {
        if (!res || !res.success) {
          showVisaOk((res && res.message) || 'Suppression impossible.');
          return;
        }
        return refreshVisaLists().then(function () {
          openList('supprime');
          showVisaOk('Dossier ' + c + ' supprimé avec succès.', 'Suppression');
        });
      }).catch(function () {
        showVisaOk('Suppression impossible.');
      });
    });
  }
  $('hub-list-search').addEventListener('input', function () {
    if (filter === 'supprime') {
      this.value = formatVisaCode(this.value);
      var code = String(this.value || '');
      if (!/^V-\d{3}-\d{3}$/.test(code)) {
        var hit = $('hub-del-hit');
        if (hit) hit.innerHTML = '<p class="hub-del-note">Saisissez le numéro complet V-XXX-XXX.</p>';
        paintRows(currentRows);
        return;
      }
      fdAjax('voyage_get', { code: code }).then(function (res) {
        if (!res || !res.success || !res.dossier) showDelHit(null);
        else showDelHit(res.dossier);
      });
      return;
    }
    var q = String(this.value || '').toLowerCase();
    paintRows(currentRows.filter(function (r) {
      return [r.code, r.nom, r.email, r.destination, r.telephone].join(' ').toLowerCase().indexOf(q) !== -1;
    }));
  });
  $('hub-del-hit').addEventListener('click', function (e) {
    var btn = e.target.closest('[data-del]');
    if (!btn) return;
    var code = btn.getAttribute('data-del') || '';
    closeModal();
    confirmVisaOff('Supprimer dossier', function () {
      deleteVisaCode(code);
    }, {
      title: 'Supprimer dossier',
      message: 'Ce dossier sera placé dans « Supprimer dossier » et un e-mail sera envoyé au client. Confirmez-vous la suppression de ' + code + ' ?'
    });
  });
  function restoreVisaCode(code) {
    var c = formatVisaCode(code);
    if (!/^V-\d{3}-\d{3}$/.test(c)) return;
    visaLoaderWait(function () {
      return fdAjax('voyage_restore', { code: c }).then(function (res) {
        if (!res || !res.success) {
          showVisaOk((res && res.message) || 'Restauration impossible.', 'Restaurer');
          return;
        }
        return refreshVisaLists().then(function () {
          openList('supprime');
          showVisaOk('Dossier ' + c + ' restauré avec succès. Un e-mail a été envoyé au client.', 'Restaurer');
        });
      }).catch(function () {
        showVisaOk('Restauration impossible.', 'Restaurer');
      });
    });
  }
  $('hub-list-body').addEventListener('click', function (e) {
    var rest = e.target.closest('[data-restore]');
    if (rest) {
      e.preventDefault();
      e.stopPropagation();
      var code = rest.getAttribute('data-restore') || '';
      confirmVisaOff('Restaurer', function () {
        restoreVisaCode(code);
      }, {
        title: 'Restaurer le dossier',
        message: 'Ce dossier doit être récupéré. Voulez-vous le restaurer ?'
      });
      return;
    }
    var row = e.target.closest('[data-open]');
    if (!row) return;
    openVisaCode(row.getAttribute('data-open') || '');
  });
  var visaInp = $('visa-search-input');
  var visaBtn = $('visa-search-btn');
  if (visaInp) {
    visaInp.addEventListener('input', function () { visaInp.value = formatVisaCode(visaInp.value); });
    visaInp.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); if (visaBtn) visaBtn.click(); } });
  }
  if (visaBtn) visaBtn.addEventListener('click', function () { openVisaCode((visaInp && visaInp.value) || ''); });
  var visaVid = document.getElementById('visa-bg-video');
  if (visaVid) {
    visaVid.muted = true;
    var vp = visaVid.play();
    if (vp && vp.catch) vp.catch(function () {});
  }
  fdAjax('voyage_list', {}).then(function (res) {
    if (!res || !res.success) return;
    items = res.items || [];
    lists = res.lists || lists;
    paintCounts(res.counts || {});
  });
})();
</script>
<?php
if (function_exists('pf_loader_markup')) {
    echo pf_loader_markup(array('id' => 'pf-load', 'text' => 'Chargement…'));
}
require __DIR__ . '/layout/footer.php';
?>
