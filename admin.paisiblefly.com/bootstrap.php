<?php
/**
 * Point commun du sous-domaine admin.paisiblefly.com
 * Lit config / OTP / mails du site principal SANS le modifier.
 */
declare(strict_types=1);

function pf_sub_site_root(): string
{
    static $root = null;
    if (is_string($root)) {
        return $root;
    }
    $here = str_replace('\\', '/', __DIR__);
    $doc = str_replace('\\', '/', (string) ($_SERVER['DOCUMENT_ROOT'] ?? $here));
    $candidates = array(
        $here,
        dirname($here),
        dirname($here, 2) . '/paisiblefly.com/public_html',
        dirname($here, 3) . '/paisiblefly.com/public_html',
        dirname($doc) . '/paisiblefly.com/public_html',
        dirname($doc, 2) . '/paisiblefly.com/public_html',
        dirname($doc, 3) . '/paisiblefly.com/public_html',
        '/home/u764834466/domains/paisiblefly.com/public_html',
    );
    foreach ($candidates as $dir) {
        $dir = rtrim(str_replace('\\', '/', $dir), '/');
        if (is_dir($dir . '/includes') && (is_file($dir . '/config/config.php') || is_file($dir . '/admin.php'))) {
            $root = $dir;
            return $root;
        }
    }
    $root = dirname($here);
    return $root;
}

function pf_sub_home_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    $host = preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'admin.paisiblefly.com'));
    return ($https ? 'https://' : 'http://') . $host . '/';
}

function pf_sub_redirect(string $to = ''): void
{
    $url = $to !== '' ? $to : pf_sub_home_url();
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Location: ' . $url, true, 303);
    exit;
}

function pf_sub_admin_note(string $title, string $body, string $href = ''): void
{
    $title = trim($title);
    $body = trim($body);
    if ($title === '') {
        return;
    }
    if ($href !== '' && strpos($href, '/') !== 0) {
        $href = '';
    }
    try {
        pf_sub_require('includes/PfAdminNotif.php');
    } catch (Throwable $e) {
        return;
    }
    if (!class_exists('PfAdminNotif', false)) {
        return;
    }
    try {
        PfAdminNotif::push(array(
            'id' => 'adm:' . date('YmdHis') . ':' . substr(md5($title . '|' . $body . '|' . microtime(true)), 0, 8),
            'type' => 'admin_move',
            'title' => $title,
            'body' => $body,
            'action' => $href !== '' ? 'ouvrir_admin' : '',
            'ref' => $href,
            'unread' => true,
        ));
    } catch (Throwable $e) {
    }
}

function pf_sub_admin_move_is_read(string $ajax): bool
{
    return in_array(strtolower(trim($ajax)), array(
        'admin_notifs', 'admin_notifs_read', 'admin_notif_read',
        'get', 'list', 'file',
        'voyage_list', 'voyage_get', 'voyage_file',
        'sms_dossier_lookup', 'sms_dossier_search', 'sms_contacts_directory', 'sms_bloc_catalog', 'sms_bloc_preview', 'sms_bloc_contacts',
        'wa_mkt_img', 'wa_mkt_contacts', 'wa_mkt_queue',
        'newsletter_list',
        'adm_list',
        'whatsapp_inbox', 'whatsapp_meta_status', 'whatsapp_contact_photo', 'whatsapp_voice', 'whatsapp_voice_speak', 'whatsapp_meta_ensure',
        'wa_integ_phones',
        'infobip_balance', 'infobip_rtc_test', 'openai_status', 'tiktok_refresh',
        'disc_inbox',
        'whatsapp_inbox', 'whatsapp_mark_read', 'whatsapp_meta_status',
        'social_inbox', 'social_mark_read', 'social_status',
    ), true);
}

function pf_sub_admin_trace(string $ajax): void
{
    $ajax = strtolower(trim($ajax));
    $labels = array(
        'validate_agent' => 'Agent validé',
        'reject' => 'Dossier rejeté',
        'restore' => 'Dossier remis en cours',
        'force_mail24' => 'Mails 24 h forcés',
        'rappel_approuve' => 'Rappel envoyé',
        'edit_link' => 'Lien du dossier modifié',
        'voyage_status' => 'Statut visa modifié',
        'voyage_delete' => 'Dossier visa supprimé',
        'voyage_restore' => 'Dossier visa restauré',
        'voyage_pay' => 'Paiement visa enregistré',
        'voyage_reduction' => 'Réduction visa enregistrée',
        'voyage_auth_message' => 'Message visa envoyé',
        'send_candidat_mail' => 'Mail candidat envoyé',
        'sauver_message' => 'Message de dossier enregistré',
        'confirm_frais_paye' => 'Frais confirmés payés',
        'ouvrir_dossier' => 'Dossier bourse ouvert',
        'infobip_send_sms' => 'SMS envoyé',
        'wa_mkt_send' => 'WhatsApp marketing envoyé',
        'newsletter_send' => 'Newsletter envoyée',
        'newsletter_send_cancel' => 'Envoi newsletter annulé',
        'newsletter_delete' => 'Newsletter supprimée',
        'newsletter_code_create' => 'Code newsletter créé',
        'newsletter_code_delete' => 'Code newsletter supprimé',
        'adm_invite' => 'Administrateur invité',
        'adm_save' => 'Compte administrateur modifié',
        'adm_delete' => 'Compte administrateur supprimé',
        'whatsapp_meta_send' => 'Message WhatsApp envoyé',
        'whatsapp_meta_keyna' => 'Keyna activée sur WhatsApp',
        'disc_send' => 'Message de discussion envoyé',
        'agentai_save' => 'Réglage Keyna enregistré',
        'wa_integ_disconnect' => 'Numéro WhatsApp déconnecté',
        'whatsapp_meta_connect' => 'WhatsApp connecté',
        'messenger_save' => 'Messenger enregistré',
        'openai_save' => 'Réglage OpenAI enregistré',
        'infobip_save' => 'Réglage SMS enregistré',
        'tiktok_save' => 'TikTok enregistré',
        'tiktok_connect' => 'TikTok connecté',
        'tiktok_disconnect' => 'TikTok déconnecté',
    );
    $script = basename(str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? 'admin')));
    $pages = array(
        'offre-emploi.php' => 'Offre d’emploi',
        'visa.php' => 'Visa',
        'rendez-vous.php' => 'Rendez-vous',
        'bourse.php' => 'Bourse',
        'sms.php' => 'SMS',
        'whatsapp.php' => 'WhatsApp',
        'wa-marketing.php' => 'WhatsApp marketing',
        'newsletter.php' => 'Newsletter',
        'utilisateurs.php' => 'Utilisateurs',
        'integrations.php' => 'Intégrations',
        'discussion.php' => 'Discussion',
        'terrain.php' => 'Agent de terrain',
        'bureau.php' => 'Agent de bureau',
        'recherche.php' => 'Recherche agent',
        'passeport.php' => 'Passeport',
        'nif.php' => 'NIF',
        'profil.php' => 'Profil',
        'parametres.php' => 'Paramètres',
        'reglage.php' => 'Réglages',
        'index.php' => 'Tableau de bord',
    );
    $page = $pages[$script] ?? $script;
    $title = $labels[$ajax] ?? ($ajax !== '' ? ('Action : ' . str_replace('_', ' ', $ajax)) : ('Mouvement sur ' . $page));
    $who = trim((string) ($_SESSION['pf_admin_name'] ?? 'Admin'));
    $code = strtoupper(trim((string) ($_POST['code'] ?? $_POST['dossier'] ?? $_POST['ref'] ?? '')));
    if (!preg_match('/^[A-Z]{1,3}-\d{3}-\d{2,3}$/', $code)) {
        $code = '';
    }
    $body = $who . ' — ' . $page;
    if ($code !== '') {
        $body .= ' · ' . $code;
    }
    $href = '/' . $script;
    if ($script === 'index.php') {
        $href = '/';
    }
    if ($code !== '') {
        $href .= '?dossier=' . rawurlencode($code);
    }
    pf_sub_admin_note($title, $body, $href);
}

function pf_sub_channel_is(array $row): bool
{
    $type = strtolower((string) ($row['type'] ?? ''));
    $action = strtolower((string) ($row['action'] ?? ''));
    return in_array($type, array('whatsapp', 'messenger', 'instagram', 'tiktok', 'whatsapp_new', 'messenger_new', 'instagram_new', 'tiktok_new'), true)
        || in_array($action, array('ouvrir_whatsapp', 'ouvrir_messenger', 'ouvrir_instagram', 'ouvrir_tiktok'), true);
}

/** @return array{whatsapp:int,tiktok:int,instagram:int,messenger:int,total:int,items:list<array<string,mixed>>} */
function pf_sub_channel_board(): array
{
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $counts = array('whatsapp' => 0, 'tiktok' => 0, 'instagram' => 0, 'messenger' => 0);
    $rows = array();
    foreach (array($root . '/generated/whatsapp-meta-inbox.json', $root . '/config/whatsapp-meta-inbox.json') as $file) {
        if (!is_file($file)) {
            continue;
        }
        $raw = json_decode((string) @file_get_contents($file), true);
        foreach ((array) (is_array($raw) ? ($raw['conversations'] ?? array()) : array()) as $c) {
            if (!is_array($c)) {
                continue;
            }
            $n = max(0, (int) ($c['unread'] ?? 0));
            if ($n < 1) {
                continue;
            }
            $counts['whatsapp'] += $n;
            $who = trim((string) ($c['name'] ?? $c['wa_id'] ?? 'WhatsApp'));
            $rows[] = array(
                'id' => 'ch:whatsapp:' . (string) ($c['wa_id'] ?? ''),
                'title' => 'WhatsApp - ' . $who,
                'body' => trim((string) ($c['last_body'] ?? 'Nouveau message')),
                'unread' => true,
                'action' => 'ouvrir_whatsapp',
                'ref' => (string) ($c['wa_id'] ?? ''),
                'at' => (string) ($c['last_at'] ?? ''),
            );
        }
        break;
    }
    $metaFile = $root . '/generated/meta-page-inbox.json';
    if (is_file($metaFile)) {
        $raw = json_decode((string) @file_get_contents($metaFile), true);
        foreach ((array) (is_array($raw) ? ($raw['conversations'] ?? array()) : array()) as $c) {
            if (!is_array($c)) {
                continue;
            }
            $platform = strtolower((string) ($c['platform'] ?? ''));
            if (!isset($counts[$platform])) {
                continue;
            }
            $n = max(0, (int) ($c['unread'] ?? 0));
            if ($n < 1) {
                continue;
            }
            $counts[$platform] += $n;
            $labels = array('instagram' => 'Instagram', 'messenger' => 'Messenger', 'tiktok' => 'TikTok');
            $who = trim((string) ($c['name'] ?? $c['peer_id'] ?? $platform));
            $rows[] = array(
                'id' => 'ch:' . $platform . ':' . (string) ($c['peer_id'] ?? ''),
                'title' => ($labels[$platform] ?? $platform) . ' - ' . $who,
                'body' => trim((string) ($c['last_body'] ?? 'Nouveau message')),
                'unread' => true,
                'action' => 'ouvrir_' . $platform,
                'ref' => (string) ($c['peer_id'] ?? ''),
                'at' => (string) ($c['last_at'] ?? ''),
            );
        }
    }
    usort($rows, static function ($a, $b) {
        return strcmp((string) ($b['at'] ?? ''), (string) ($a['at'] ?? ''));
    });
    $counts['total'] = $counts['whatsapp'] + $counts['tiktok'] + $counts['instagram'] + $counts['messenger'];
    $counts['items'] = array_slice($rows, 0, 30);
    return $counts;
}

function pf_sub_incoming_messages(bool $isOwner): int
{
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $inbox = 0;
    foreach (array($root . '/generated/whatsapp-meta-inbox.json', $root . '/config/whatsapp-meta-inbox.json') as $file) {
        if (!is_file($file)) {
            continue;
        }
        $raw = json_decode((string) @file_get_contents($file), true);
        foreach ((array) (is_array($raw) ? ($raw['conversations'] ?? array()) : array()) as $c) {
            if (is_array($c)) {
                $inbox += max(0, (int) ($c['unread'] ?? 0));
            }
        }
        break;
    }
    $metaFile = $root . '/generated/meta-page-inbox.json';
    if (is_file($metaFile)) {
        $raw = json_decode((string) @file_get_contents($metaFile), true);
        foreach ((array) (is_array($raw) ? ($raw['conversations'] ?? array()) : array()) as $c) {
            if (!is_array($c)) {
                continue;
            }
            $platform = strtolower((string) ($c['platform'] ?? ''));
            if (!in_array($platform, array('instagram', 'messenger', 'tiktok'), true)) {
                continue;
            }
            $inbox += max(0, (int) ($c['unread'] ?? 0));
        }
    }
    $fromNotif = 0;
    if (class_exists('PfAdminNotif', false)) {
        foreach (PfAdminNotif::forViewer($isOwner) as $row) {
            if (!is_array($row) || empty($row['unread'])) {
                continue;
            }
            $type = strtolower((string) ($row['type'] ?? ''));
            $action = strtolower((string) ($row['action'] ?? ''));
            $isChannel = in_array($type, array('whatsapp', 'messenger', 'instagram', 'tiktok', 'whatsapp_new', 'messenger_new', 'instagram_new', 'tiktok_new'), true)
                || in_array($action, array('ouvrir_whatsapp', 'ouvrir_messenger', 'ouvrir_instagram', 'ouvrir_tiktok'), true);
            if ($isChannel) {
                $fromNotif++;
            }
        }
    }
    return max($inbox, $fromNotif);
}

function pf_sub_require($relative): void
{
    $rel = ltrim(str_replace('\\', '/', (string) $relative), '/');
    $bases = array(
        pf_sub_site_root(),
        __DIR__,
        dirname(__DIR__),
    );
    foreach ($bases as $base) {
        $path = rtrim(str_replace('\\', '/', (string) $base), '/') . '/' . $rel;
        if (is_file($path)) {
            require_once $path;
            return;
        }
    }
    throw new RuntimeException('Fichier introuvable : ' . $relative);
}

$PF_SITE_ROOT = pf_sub_site_root();
$cfgFile = $PF_SITE_ROOT . '/config/config.php';
$cfg = is_file($cfgFile) ? @include $cfgFile : array();
if (!is_array($cfg)) {
    $cfg = array();
}
$adminPass = (string) ($cfg['admin_messages_password'] ?? 'PaisibleFly2026');
$agencyEmail = (string) ($cfg['agency_email'] ?? 'infos@paisiblefly.com');
$pfAdminVideo = 'https://paisiblefly.com/admin-a.mp4';
$pfAccueilVideo = 'https://paisiblefly.com/accueil-adm.mp4';

if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    $life = 60 * 60 * 24 * 365 * 10;
    @session_set_cookie_params(array(
        'lifetime' => $life,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ));
    @ini_set('session.gc_maxlifetime', (string) $life);
    @ini_set('session.cookie_lifetime', (string) $life);
    @ini_set('display_errors', '0');
    @session_start();
}

require_once __DIR__ . '/lib/security-stub.php';

$logged = !empty($_SESSION['pf_admin_msg']);
$loginError = '';
$otpInfo = '';
$loginEmailPrefill = '';
$loginSuccessInfo = '';
if (!empty($_SESSION['pf_login_error'])) {
    $loginError = (string) $_SESSION['pf_login_error'];
    unset($_SESSION['pf_login_error']);
}
if (!empty($_SESSION['pf_otp_info'])) {
    $otpInfo = (string) $_SESSION['pf_otp_info'];
    unset($_SESSION['pf_otp_info']);
}
if (!empty($_SESSION['pf_login_email_prefill'])) {
    $loginEmailPrefill = (string) $_SESSION['pf_login_email_prefill'];
    unset($_SESSION['pf_login_email_prefill']);
}
if (!empty($_SESSION['pf_password_activated'])) {
    $loginSuccessInfo = (string) $_SESSION['pf_password_activated'];
    unset($_SESSION['pf_password_activated']);
}

$authFile = __DIR__ . '/auth.php';
if (!is_file($authFile)) {
    throw new RuntimeException('Déposez aussi auth.php dans le même dossier que index.php (racine du sous-domaine).');
}
require_once $authFile;
try {
    pf_sub_handle_auth($cfg, $adminPass, $agencyEmail);
} catch (Throwable $e) {
    $loginError = 'Connexion : ' . $e->getMessage();
}
$logged = !empty($_SESSION['pf_admin_msg']);
if ($logged && method_exists('PfAdminSecurity', 'holdSession')) {
    PfAdminSecurity::holdSession();
}
$otpPending = !$logged && !empty($_SESSION['pf_admin_otp_challenge']);
$otpEmailMasked = (string) ($_SESSION['pf_admin_otp_email_masked'] ?? '');

if ($logged) {
    $pfAjaxN = (string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '');
    if ($pfAjaxN === 'admin_notifs' || $pfAjaxN === 'admin_notifs_read' || $pfAjaxN === 'admin_notif_read') {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $isOwner = !empty($_SESSION['pf_admin_is_owner']);
        try {
            pf_sub_require('includes/PfAdminNotif.php');
        } catch (Throwable $e) {
        }
        if (!class_exists('PfAdminNotif', false)) {
            echo json_encode(array('success' => false, 'items' => array(), 'unread' => 0), JSON_UNESCAPED_UNICODE);
            exit;
        }
        $board = pf_sub_channel_board();
        if ($pfAjaxN === 'admin_notif_read') {
            $oneId = trim((string) ($_POST['id'] ?? ''));
            $oneAt = trim((string) ($_POST['at'] ?? ''));
            if (strpos($oneId, 'ch:') === 0) {
                $hideOne = is_array($_SESSION['pf_admin_bell_hide'] ?? null) ? $_SESSION['pf_admin_bell_hide'] : array();
                $hideOne[$oneId] = $oneAt !== '' ? $oneAt : date('c');
                $_SESSION['pf_admin_bell_hide'] = $hideOne;
            } elseif ($oneId !== '' && strpos($oneId, 'rdv-') !== 0) {
                PfAdminNotif::markRead($oneId);
            }
        }
        if ($pfAjaxN === 'admin_notifs_read') {
            $hide = array();
            foreach ($board['items'] as $ch) {
                if (!is_array($ch)) {
                    continue;
                }
                $hide[(string) ($ch['id'] ?? '')] = (string) ($ch['at'] ?? '');
            }
            $_SESSION['pf_admin_bell_hide'] = $hide;
            PfAdminNotif::markAllReadForViewer($isOwner);
        }
        $hide = is_array($_SESSION['pf_admin_bell_hide'] ?? null) ? $_SESSION['pf_admin_bell_hide'] : array();
        $bellCh = array();
        foreach ($board['items'] as $ch) {
            if (!is_array($ch)) {
                continue;
            }
            $cid = (string) ($ch['id'] ?? '');
            $cat = (string) ($ch['at'] ?? '');
            if ($cid !== '' && isset($hide[$cid]) && strcmp($cat, (string) $hide[$cid]) <= 0) {
                $ch['unread'] = false;
            }
            $bellCh[] = $ch;
        }
        $frais = array();
        $rdvItems = array();
        $rest = array();
        $unreadN = 0;
        foreach (PfAdminNotif::forViewer($isOwner) as $row) {
            if (!is_array($row) || pf_sub_channel_is($row)) {
                continue;
            }
            $body = (string) ($row['body'] ?? '');
            $type = (string) ($row['type'] ?? '');
            $action = (string) ($row['action'] ?? '');
            if ($type === 'tv_frais' || $type === 'tv_frais_off') {
                $actorId = (string) ($row['actor_id'] ?? '');
                $me = (string) ($_SESSION['pf_admin_user_id'] ?? '');
                if ($actorId !== '' && $actorId === $me && preg_match('/TV-\d{3}-\d{3}/', $body, $pfTvCode)) {
                    $body = $type === 'tv_frais'
                        ? ('vous avez valider le frais de participation pour le dossier ' . $pfTvCode[0])
                        : ('vous avez désactivé le frais de participation pour le dossier ' . $pfTvCode[0]);
                }
            }
            $isUnread = !empty($row['unread']);
            if ($isUnread) {
                $unreadN++;
            }
            $item = array(
                'id' => (string) ($row['id'] ?? ''),
                'title' => (string) ($row['title'] ?? ''),
                'body' => $body,
                'unread' => $isUnread,
                'action' => $action,
                'ref' => (string) ($row['ref'] ?? $row['dossier'] ?? ''),
                'at' => (string) ($row['at'] ?? ''),
                'type' => $type,
            );
            if ($type === 'tv_frais' || $type === 'tv_frais_off') {
                $frais[] = $item;
            } elseif ($type === 'rdv_new' || $action === 'ouvrir_rdv') {
                $rdvItems[] = $item;
            } else {
                $rest[] = $item;
            }
        }
        foreach ($bellCh as $ch) {
            if (!empty($ch['unread'])) {
                $unreadN++;
            }
        }
        $items = array_merge(array_slice($frais, 0, 15), array_slice($rdvItems, 0, 20), $bellCh, array_slice($rest, 0, 15));
        echo json_encode(array(
            'success' => true,
            'items' => $items,
            'unread' => $unreadN,
            'msg_unread' => (int) $board['total'],
            'msg_channels' => array(
                'whatsapp' => (int) $board['whatsapp'],
                'tiktok' => (int) $board['tiktok'],
                'instagram' => (int) $board['instagram'],
                'messenger' => (int) $board['messenger'],
            ),
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }
}

if ($logged && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') {
    $pfMoveAjax = strtolower(trim((string) ($_POST['ajax'] ?? '')));
    $pfMoveKeys = array_diff(array_keys($_POST), array('ajax', 'csrf', 'pf_csrf', '_token'));
    if (!pf_sub_admin_move_is_read($pfMoveAjax) && ($pfMoveAjax !== '' || $pfMoveKeys !== array())) {
        register_shutdown_function(static function () use ($pfMoveAjax): void {
            pf_sub_admin_trace($pfMoveAjax);
        });
    }
}
