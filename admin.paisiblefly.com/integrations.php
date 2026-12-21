<?php
/**
 * Paramètres → Intégrations — stores du site principal (admin.php).
 */
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();
$__st = __DIR__ . '/lib/settings-stores.php';
if (!is_file($__st)) {
    $__st = __DIR__ . '/settings-stores.php';
}
if (is_file($__st)) {
    require_once $__st;
}

$root = pf_sub_site_root();
$cfgLocal = (isset($cfg) && is_array($cfg)) ? $cfg : array();

function pf_integ_wa_paths($root)
{
    $root = rtrim(str_replace('\\', '/', (string) $root), '/');
    return array(
        $root . '/generated/whatsapp-meta.json',
        $root . '/config/whatsapp-meta.json',
    );
}
function pf_integ_wa_read($root)
{
    $best = array();
    foreach (pf_integ_wa_paths($root) as $path) {
        if (!is_file($path)) {
            continue;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (is_array($raw) && $raw) {
            $best = array_merge($best, $raw);
        }
    }
    return $best;
}
function pf_integ_wa_write($root, array $pack)
{
    $json = json_encode($pack, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    foreach (pf_integ_wa_paths($root) as $path) {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $tmp = $path . '.tmp';
        if (@file_put_contents($tmp, $json) === false) {
            continue;
        }
        if (!@rename($tmp, $path) && !@copy($tmp, $path)) {
            @unlink($tmp);
            continue;
        }
        @unlink($tmp);
    }
    return $pack;
}
function pf_integ_wa_is_default($id, $num)
{
    $id = preg_replace('/\D+/', '', (string) $id);
    $num = preg_replace('/\D+/', '', (string) $num);
    $skip = array('1318075988064309', '991454144062564', '12063363620', '12063363900');
    return in_array($id, $skip, true) || in_array($num, $skip, true);
}
function pf_integ_wa_fmt($num, $id)
{
    $raw = trim((string) $num);
    $digits = preg_replace('/\D+/', '', $raw !== '' ? $raw : (string) $id);
    if ($digits === '243860521395' || $id === '1490334064153583') {
        return '+243 860 521 395';
    }
    if ($raw !== '') {
        return $raw;
    }
    if (strlen($digits) === 11 && $digits[0] === '1') {
        return '+' . substr($digits, 0, 1) . ' ' . substr($digits, 1, 3) . ' ' . substr($digits, 4, 3) . ' ' . substr($digits, 7);
    }
    return $digits !== '' ? ('+' . $digits) : '';
}
function pf_integ_wa_phones($root)
{
    $s = pf_integ_wa_read($root);
    $out = array();
    $seen = array();
    $src = array();
    if (!empty($s['phones']) && is_array($s['phones'])) {
        $src = $s['phones'];
    }
    if (!$src) {
        foreach (array(
            array('display' => (string) ($s['phone_live_display'] ?? $s['display_phone'] ?? ''), 'id' => (string) ($s['phone_live_id'] ?? $s['phone_number_id'] ?? '')),
            array('display' => (string) ($s['phone_test_display'] ?? ''), 'id' => (string) ($s['phone_test_id'] ?? '')),
        ) as $row) {
            if (trim($row['display'] . $row['id']) !== '') {
                $src[] = $row;
            }
        }
    }
    foreach ($src as $p) {
        if (!is_array($p)) {
            continue;
        }
        $id = preg_replace('/\D+/', '', (string) ($p['phone_number_id'] ?? $p['id'] ?? ''));
        $num = (string) ($p['display'] ?? $p['number'] ?? $p['phone'] ?? '');
        if (pf_integ_wa_is_default($id, $num)) {
            continue;
        }
        $key = $id !== '' ? $id : preg_replace('/\D+/', '', $num);
        if ($key === '' || isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $out[] = array(
            'id' => $id,
            'display' => pf_integ_wa_fmt($num, $id),
        );
    }
    return $out;
}

function pf_aa_path($root)
{
    $root = rtrim(str_replace('\\', '/', (string) $root), '/');
    return $root . '/generated/agent-ai-pub.json';
}
function pf_aa_read($root)
{
    $best = array();
    $root = rtrim(str_replace('\\', '/', (string) $root), '/');
    foreach (array($root . '/generated/agent-ai-pub.json', $root . '/generated/agent-ai.json') as $path) {
        if (!is_file($path)) {
            continue;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (is_array($raw) && $raw) {
            $best = array_merge($best, $raw);
        }
    }
    return $best;
}
function pf_aa_write($root, array $pack)
{
    $next = array_merge(pf_aa_read($root), $pack);
    $next['updated_at'] = date('c');
    $path = pf_aa_path($root);
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $json = json_encode($next, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $tmp = $path . '.tmp';
    if (@file_put_contents($tmp, $json) !== false) {
        if (!@rename($tmp, $path)) {
            @copy($tmp, $path);
        }
        @unlink($tmp);
    }
    return $next;
}
function pf_aa_openai_ready($root)
{
    $root = rtrim(str_replace('\\', '/', (string) $root), '/');
    foreach (array($root . '/generated/openai.json', $root . '/config/openai.json') as $path) {
        if (!is_file($path)) {
            continue;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (is_array($raw) && trim((string) ($raw['api_key'] ?? $raw['openai_api_key'] ?? '')) !== '') {
            return true;
        }
    }
    return is_file($root . '/config/openai.key');
}
function pf_aa_pages()
{
    return array(
        array('id' => 'rendez-vous', 'title' => 'Rendez-vous'),
        array('id' => 'contacts', 'title' => 'Contact'),
        array('id' => 'faq', 'title' => 'FAQ'),
        array('id' => 'nos-service', 'title' => 'Nos services'),
        array('id' => 'formulaire-bourse', 'title' => 'Bourse (postuler)'),
        array('id' => 'qui-sommes-nous', 'title' => 'Qui sommes-nous'),
        array('id' => 'notre-equipe', 'title' => 'Notre équipe'),
        array('id' => 'nos-destinations', 'title' => 'Destinations'),
        array('id' => 'passeport', 'title' => 'Passeport'),
        array('id' => 'nif', 'title' => 'Demande NIF'),
        array('id' => 'immigration', 'title' => 'Immigration'),
        array('id' => 'assurances', 'title' => 'Assurance'),
    );
}
function pf_aa_public($root)
{
    $s = pf_aa_read($root);
    $enabledSet = !empty($s['enabled_set']);
    $on = $enabledSet ? !empty($s['enabled']) && $s['enabled'] !== '0' && $s['enabled'] !== 0 : true;
    $llm = pf_aa_openai_ready($root);
    $offers = (isset($s['offers']) && is_array($s['offers'])) ? $s['offers'] : array();
    $services = (isset($s['services']) && is_array($s['services'])) ? $s['services'] : array();
    $ins = (isset($s['instruction_entries']) && is_array($s['instruction_entries'])) ? $s['instruction_entries'] : array();
    $kb = (isset($s['knowledge_entries']) && is_array($s['knowledge_entries'])) ? $s['knowledge_entries'] : array();
    $pagesManual = (isset($s['pages_manual']) && is_array($s['pages_manual'])) ? $s['pages_manual'] : array();
    $stored = 0;
    foreach ($pagesManual as $t) {
        if (trim((string) $t) !== '') {
            $stored++;
        }
    }
    return array(
        'success' => true,
        'enabled' => $on,
        'enabled_set' => $enabledSet,
        'llm_ready' => $llm,
        'welcome_message' => (string) ($s['welcome_message'] ?? ''),
        'instruction_entries' => $ins,
        'knowledge_entries' => $kb,
        'offers' => $offers,
        'services' => $services,
        'pages_manual' => $pagesManual,
        'pages_stored' => $stored,
        'pages_total' => count(pf_aa_pages()),
        'tts_voice' => (string) ($s['tts_voice'] ?? 'oa:nova'),
        'tts_model' => (string) ($s['tts_model'] ?? 'tts-1'),
        'tts_instructions' => (string) ($s['tts_instructions'] ?? ''),
        'allow_call_transfer' => !isset($s['allow_call_transfer']) || $s['allow_call_transfer'] === '1' || $s['allow_call_transfer'] === true || $s['allow_call_transfer'] === 1,
        'wa_channel_invite_url' => (string) ($s['wa_channel_invite_url'] ?? ''),
        'agency_whatsapp_phone' => (string) ($s['agency_whatsapp_phone'] ?? ''),
        'owner_whatsapp_phone' => (string) ($s['owner_whatsapp_phone'] ?? ''),
        'wa_team_group_chat_id' => (string) ($s['wa_team_group_chat_id'] ?? ''),
        'hint' => $on ? ($llm ? 'Actif — prêt à répondre.' : 'Activé mais clé OpenAI manquante.') : 'Inactif — renseignez les informations puis activez.',
    );
}
function pf_integ_ms_paths($root)
{
    $root = rtrim(str_replace('\\', '/', (string) $root), '/');
    return array(
        $root . '/generated/meta-page.json',
        $root . '/config/meta-page.json',
    );
}
function pf_integ_ms_read($root)
{
    $best = array();
    foreach (pf_integ_ms_paths($root) as $path) {
        if (!is_file($path)) {
            continue;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (is_array($raw) && $raw) {
            $best = array_merge($best, $raw);
        }
    }
    return $best;
}
function pf_integ_ms_write($root, array $pack)
{
    $next = array_merge(pf_integ_ms_read($root), $pack);
    $next['updated_at'] = date('c');
    $json = json_encode($next, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    foreach (pf_integ_ms_paths($root) as $path) {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $tmp = $path . '.tmp';
        if (@file_put_contents($tmp, $json) === false) {
            continue;
        }
        if (!@rename($tmp, $path) && !@copy($tmp, $path)) {
            @unlink($tmp);
            continue;
        }
        @unlink($tmp);
    }
    return $next;
}
function pf_integ_ms_masked($value)
{
    $value = trim((string) $value);
    if ($value === '') {
        return false;
    }
    return (bool) preg_match('/^[•\.\*xX\s]+$/u', $value);
}
function pf_integ_ms_fmt_wa($wa)
{
    $wa = trim((string) $wa);
    if ($wa === '') {
        $wa = '12063363900';
    }
    $digits = preg_replace('/\D+/', '', $wa) ?: '';
    if (strlen($digits) === 11 && $digits[0] === '1') {
        return '+1 ' . substr($digits, 1, 3) . '-' . substr($digits, 4, 3) . '-' . substr($digits, 7, 4);
    }
    if ($digits !== '' && (isset($wa[0]) ? $wa[0] : '') !== '+') {
        return '+' . $digits;
    }
    return $wa !== '' ? $wa : '+1 206-336-3900';
}
function pf_integ_ms_public($root)
{
    $s = pf_integ_ms_read($root);
    $fb = array();
    $root = rtrim(str_replace('\\', '/', (string) $root), '/');
    foreach (array(
        'generated/facebook.json',
        'config/facebook.json',
        'generated/whatsapp-meta.json',
        'config/whatsapp-meta.json',
    ) as $rel) {
        $path = $root . '/' . $rel;
        if (!is_file($path)) {
            continue;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (is_array($raw) && $raw) {
            $fb = array_merge($fb, $raw);
        }
    }
    $token = trim((string) ($s['page_token'] ?? $s['access_token'] ?? ''));
    $verify = trim((string) ($s['verify_token'] ?? $fb['webhook_verify_token'] ?? $fb['verify_token'] ?? ''));
    return array(
        'success' => true,
        'page_name' => trim((string) ($s['page_name'] ?? 'Paisible Fly - Agency')) ?: 'Paisible Fly - Agency',
        'page_id' => preg_replace('/\D+/', '', (string) ($s['page_id'] ?? '')) ?: '1053401257857899',
        'page_token' => $token,
        'page_token_set' => $token !== '',
        'verify_token' => $verify,
        'webhook_url' => 'https://paisiblefly.com/whatsapp-webhook.php',
        'whatsapp_number' => pf_integ_ms_fmt_wa((string) ($s['whatsapp_number'] ?? $s['page_phone'] ?? '')),
        'messenger_keyna' => $token !== '' || !empty($s['messenger_keyna']),
        'comment_keyna' => $token !== '' || !empty($s['comment_keyna']),
        'subscribed' => !empty($s['subscribed']),
    );
}
function pf_integ_ms_save($root, array $post)
{
    $prev = pf_integ_ms_read($root);
    $token = trim((string) ($post['page_token'] ?? ''));
    if ($token === '' || pf_integ_ms_masked($token)) {
        $token = trim((string) ($prev['page_token'] ?? $prev['access_token'] ?? ''));
    }
    $pubNow = pf_integ_ms_public($root);
    $verify = trim((string) ($prev['verify_token'] ?? $pubNow['verify_token'] ?? ''));
    if ($verify === '') {
        $verify = bin2hex(random_bytes(16));
    }
    $pack = array(
        'page_name' => trim((string) ($post['page_name'] ?? 'Paisible Fly - Agency')) ?: 'Paisible Fly - Agency',
        'page_id' => preg_replace('/\D+/', '', (string) ($post['page_id'] ?? '')) ?: '1053401257857899',
        'verify_token' => $verify,
        'webhook_url' => 'https://paisiblefly.com/whatsapp-webhook.php',
        'messenger_keyna' => true,
        'comment_keyna' => true,
    );
    if ($token !== '') {
        $pack['page_token'] = $token;
    }
    pf_integ_ms_write($root, $pack);
    $note = 'Page Messenger enregistrée. Keyna répond aux messages et aux commentaires de la page.';
    $f = rtrim((string) $root, '/\\') . '/includes/PfMetaPage.php';
    if (!class_exists('PfMetaPage') && is_file($f)) {
        require_once $f;
    }
    if (class_exists('PfMetaPage') && method_exists('PfMetaPage', 'save')) {
        try {
            $st = PfMetaPage::save($pack);
            $note = trim((string) ($st['message'] ?? $note)) ?: $note;
        } catch (Throwable $eMs) {
        }
    }
    $pub = pf_integ_ms_public($root);
    $pub['success'] = true;
    $pub['message'] = $note;
    return $pub;
}

$ajax = (string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '');
if ($ajax !== '') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    try {
        if ($ajax === 'wa_integ_phones') {
            echo json_encode(array('success' => true, 'phones' => pf_integ_wa_phones($root)), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'wa_integ_disconnect') {
            $pid = preg_replace('/\D+/', '', (string) ($_POST['phone_id'] ?? ''));
            $s = pf_integ_wa_read($root);
            $kept = array();
            if (!empty($s['phones']) && is_array($s['phones'])) {
                foreach ($s['phones'] as $p) {
                    if (!is_array($p)) {
                        continue;
                    }
                    $id = preg_replace('/\D+/', '', (string) ($p['phone_number_id'] ?? $p['id'] ?? ''));
                    if ($pid !== '' && $id === $pid) {
                        continue;
                    }
                    $kept[] = $p;
                }
            }
            $s['phones'] = $kept;
            if (preg_replace('/\D+/', '', (string) ($s['phone_live_id'] ?? '')) === $pid) {
                $s['phone_live_id'] = '';
                $s['phone_live_display'] = '';
            }
            if (preg_replace('/\D+/', '', (string) ($s['phone_number_id'] ?? '')) === $pid) {
                $s['phone_number_id'] = '';
            }
            $s['updated_at'] = date('c');
            pf_integ_wa_write($root, $s);
            echo json_encode(array(
                'success' => true,
                'phones' => pf_integ_wa_phones($root),
                'message' => 'Numéro déconnecté.',
            ), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'whatsapp_meta_connect') {
            $cls = rtrim((string) $root, '/\\') . '/includes/PfWhatsAppMeta.php';
            if (!class_exists('PfWhatsAppMeta') && is_file($cls)) {
                require_once $cls;
            }
            if (!class_exists('PfWhatsAppMeta')) {
                echo json_encode(array('success' => false, 'message' => 'Enregistrez d’abord App ID / App Secret (Paramètres → API → Facebook).'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $mode = strtolower(trim((string) ($_POST['mode'] ?? 'coexistence')));
            if ($mode !== 'new') {
                $mode = 'coexistence';
            }
            $uid = (string) ($_SESSION['pf_admin_id'] ?? $_SESSION['admin_id'] ?? 'admin');
            $uname = (string) ($_SESSION['pf_admin_name'] ?? 'Admin');
            $st = PfWhatsAppMeta::beginOAuth($uid, $uname, $cfgLocal, $mode);
            $url = is_array($st) ? (string) ($st['url'] ?? '') : '';
            echo json_encode(array(
                'success' => $url !== '',
                'url' => $url,
                'message' => $url !== '' ? 'Ouverture de Facebook…' : 'Connexion Facebook impossible.',
            ), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'agentai_save') {
            $pack = array(
                'enabled' => (!empty($_POST['enabled']) && (string) $_POST['enabled'] !== '0') ? '1' : '0',
                'enabled_set' => '1',
                'welcome_message' => trim((string) ($_POST['welcome_message'] ?? '')),
                'wa_channel_invite_url' => trim((string) ($_POST['wa_channel_invite_url'] ?? '')),
                'agency_whatsapp_phone' => trim((string) ($_POST['agency_whatsapp_phone'] ?? '')),
                'owner_whatsapp_phone' => trim((string) ($_POST['owner_whatsapp_phone'] ?? '')),
                'wa_team_group_chat_id' => trim((string) ($_POST['wa_team_group_chat_id'] ?? '')),
                'allow_call_transfer' => (!empty($_POST['allow_call_transfer']) && (string) $_POST['allow_call_transfer'] !== '0') ? '1' : '0',
                'tts_voice' => trim((string) ($_POST['tts_voice'] ?? 'oa:nova')),
                'tts_model' => trim((string) ($_POST['tts_model'] ?? 'tts-1')),
                'tts_instructions' => trim((string) ($_POST['tts_instructions'] ?? '')),
            );
            foreach (array('instruction_entries' => 'instruction_entries_json', 'knowledge_entries' => 'knowledge_entries_json', 'offers' => 'offers_json', 'services' => 'services_json', 'pages_manual' => 'pages_manual_json') as $key => $postKey) {
                if (!isset($_POST[$postKey])) {
                    continue;
                }
                $dec = json_decode((string) $_POST[$postKey], true);
                if (is_array($dec)) {
                    $pack[$key] = $dec;
                }
            }
            $cls = rtrim((string) $root, '/\\') . '/includes/PfAgentAi.php';
            $ok = true;
            $msg = 'Agent AI enregistré.';
            if (!class_exists('PfAgentAi') && is_file($cls)) {
                try {
                    require_once $cls;
                } catch (Throwable $eBoot) {
                }
            }
            if (class_exists('PfAgentAi')) {
                try {
                    $in = $_POST;
                    $in['enabled_set'] = '1';
                    $st = PfAgentAi::saveFromRequest($in, $cfgLocal, 'pub');
                    if (is_array($st) && isset($st['success']) && !$st['success']) {
                        $ok = false;
                        $msg = (string) ($st['message'] ?? 'Enregistrement impossible.');
                    } elseif (is_array($st) && !empty($st['message'])) {
                        $msg = (string) $st['message'];
                    }
                } catch (Throwable $eSave) {
                    pf_aa_write($root, $pack);
                    $msg = 'Enregistré (copie locale).';
                }
            } else {
                pf_aa_write($root, $pack);
            }
            if (isset($pack['pages_manual'])) {
                pf_aa_write($root, array('pages_manual' => $pack['pages_manual']));
            }
            $pub = pf_aa_public($root);
            $pub['success'] = $ok;
            $pub['message'] = $msg;
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            echo json_encode($pub, JSON_UNESCAPED_UNICODE);
            if (function_exists('fastcgi_finish_request')) {
                @fastcgi_finish_request();
            } elseif (function_exists('litespeed_finish_request')) {
                @litespeed_finish_request();
            } else {
                while (ob_get_level() > 0) {
                    @ob_end_flush();
                }
                @flush();
            }
            @ignore_user_abort(true);
            if (class_exists('PfOfferAgentNotice', false) && method_exists('PfOfferAgentNotice', 'flushQueued')) {
                PfOfferAgentNotice::flushQueued();
            }
            exit;
        }
        if ($ajax === 'agentai_offer_image') {
            $cls = rtrim((string) $root, '/\\') . '/includes/PfAgentAi.php';
            if (!class_exists('PfAgentAi') && is_file($cls)) {
                require_once $cls;
            }
            if (!class_exists('PfAgentAi') || !method_exists('PfAgentAi', 'uploadOfferImage')) {
                echo json_encode(array('success' => false, 'message' => 'Upload image indisponible.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            try {
                $st = PfAgentAi::uploadOfferImage(isset($_FILES['image']) && is_array($_FILES['image']) ? $_FILES['image'] : array(), $cfgLocal, 'pub');
                $url = trim((string) ($st['url'] ?? ''));
                if ($url !== '' && strpos($url, 'http') !== 0) {
                    $url = 'https://paisiblefly.com' . (strpos($url, '/') === 0 ? $url : ('/' . $url));
                }
                echo json_encode(array(
                    'success' => true,
                    'file' => (string) ($st['file'] ?? ''),
                    'url' => $url,
                    'message' => 'Photo enregistrée.',
                ), JSON_UNESCAPED_UNICODE);
            } catch (Throwable $eUp) {
                echo json_encode(array('success' => false, 'message' => $eUp->getMessage()), JSON_UNESCAPED_UNICODE);
            }
            exit;
        }
        if ($ajax === 'messenger_save') {
            echo json_encode(pf_integ_ms_save($root, $_POST), JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode(array('success' => false, 'message' => 'Action inconnue.'), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        echo json_encode(array('success' => false, 'message' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
    }
    exit;
}

$pageInteg = strtolower(trim((string) ($_GET['p'] ?? '')));
$allowed = array('whatsapp', 'instagram', 'messenger', 'telegram', 'tiktok', 'webhook', 'agentai');
if (!in_array($pageInteg, $allowed, true)) {
    $pageInteg = '';
}

$pageTitle = 'Intégrations';
$pageSub = 'WhatsApp, Instagram, Messenger…';
$pageNav = 'set';
$pageSetTab = 'integration';
if ($pageInteg === 'whatsapp') {
    $pageTitle = 'WhatsApp';
    $pageSub = 'Lier un numéro Business';
} elseif ($pageInteg === 'agentai') {
    $pageTitle = 'Agent AI';
    $pageSub = 'Base de connaissance & offres';
} elseif ($pageInteg === 'messenger') {
    $pageTitle = 'Messenger';
    $pageSub = 'Messages de la page Facebook';
}
require __DIR__ . '/layout/header.php';

$wa = array('ok' => false, 'phones' => array(), 'app_id' => '', 'token_set' => false);
$meta = array();
$tt = array();
$ai = array();
try {
    if (function_exists('pf_set_wa_status')) {
        $wa = pf_set_wa_status($root);
    }
    if (function_exists('pf_set_meta_status')) {
        $meta = pf_set_meta_status($root);
    }
    if (function_exists('pf_set_tiktok')) {
        $tt = pf_set_tiktok($root);
    }
    if (function_exists('pf_set_agentai')) {
        $ai = pf_set_agentai($root, $cfgLocal);
    }
} catch (Throwable $e) {
    $ai['welcome'] = '';
}
$waPhones = ($pageInteg === 'whatsapp') ? pf_integ_wa_phones($root) : array();
$aaUi = ($pageInteg === 'agentai') ? pf_aa_public($root) : array();
$msUi = ($pageInteg === 'messenger') ? pf_integ_ms_public($root) : array();
?>
<style>
.set-wrap{max-width:860px;margin:0 auto;padding:.2rem .1rem 1.4rem}
.set-wrap.wa-integ,.set-wrap.aa-integ{max-width:none;padding:0 0 1.2rem}
.set-card{background:#fff;border:1px solid #e8eef7;border-radius:1rem;padding:.95rem 1rem;box-shadow:0 8px 20px rgba(15,40,80,.06);margin-bottom:.75rem}
.set-card h3{margin:0 0 .55rem;color:#0b3d6e;font-size:.95rem;font-weight:900;display:flex;align-items:center;justify-content:space-between;gap:.5rem}
.set-card h3 em{font-style:normal;font-size:.7rem;font-weight:800;color:#94a3b8;background:#f1f5f9;border-radius:.5rem;padding:.15rem .45rem}
.set-card h3 em.ok{color:#047857;background:#d1fae5}
.set-card .hint{margin:0;color:#64748b;font-size:.78rem;font-weight:650}
.set-row{display:flex;justify-content:space-between;gap:.6rem;padding:.4rem 0;border-bottom:1px solid #f1f5f9;font-size:.82rem}
.set-row .k{color:#64748b;font-weight:700}
.set-row .v{color:#0b3d6e;font-weight:850;text-align:right}
.pf-msg-pick{text-align:center;color:#0b3d6e;padding:2.4rem 1rem}
.pf-msg-pick h2{font-size:1.1rem;font-weight:800}
.wa-shell{position:relative;background:linear-gradient(180deg,#f7fff9 0%,#ffffff 42%);border-radius:1.45rem;overflow:hidden;box-shadow:0 16px 40px rgba(15,80,40,.06)}
.wa-shell:before{content:"";position:absolute;inset:0;pointer-events:none;background:
  radial-gradient(circle at 88% 18%,rgba(34,197,94,.16),transparent 28%),
  radial-gradient(circle at 8% 88%,rgba(74,222,128,.1),transparent 32%);
  z-index:0}
.wa-landing{position:relative;z-index:1;padding:1.55rem 1.6rem 1.7rem}
.wa-landing-hero{display:grid;grid-template-columns:minmax(0,1fr) 230px;gap:1.2rem;align-items:center}
.wa-landing-hero h2{margin:0 0 .55rem;color:#0f172a;font-size:clamp(1.35rem,2.4vw,1.85rem);font-weight:900;line-height:1.18;letter-spacing:-.02em}
.wa-landing-hero p{margin:0 0 1.05rem;color:#64748b;font-size:.92rem;font-weight:650;line-height:1.5;max-width:36rem}
.wa-landing-cta{display:inline-flex;align-items:center;gap:.5rem;border:0;background:#16a34a;color:#fff;border-radius:999px;padding:.72rem 1.25rem;font-weight:850;font-size:.95rem;cursor:pointer;box-shadow:0 10px 22px rgba(22,163,74,.28)}
.wa-orbit{position:relative;width:210px;height:210px;margin:0 auto}
.wa-orbit-glow{position:absolute;inset:18px;border-radius:50%;background:radial-gradient(circle,rgba(34,197,94,.45),rgba(34,197,94,.05) 70%);filter:blur(8px)}
.wa-orbit-core{position:absolute;left:50%;top:50%;width:92px;height:92px;margin:-46px 0 0 -46px;border-radius:50%;background:#22c55e;color:#fff;display:grid;place-items:center;font-size:2.4rem;box-shadow:0 12px 28px rgba(22,163,74,.35)}
.wa-orbit-logo{position:absolute;width:38px;height:38px;border-radius:50%;background:#fff;display:grid;place-items:center;font-size:1rem;box-shadow:0 8px 16px rgba(15,40,80,.12)}
.wa-orbit-logo.fb{top:8px;right:28px;color:#1877f2}
.wa-orbit-logo.ig{top:0;right:68px;color:#e1306c}
.wa-orbit-logo.meta{top:78px;right:0;color:#0081fb}
.wa-orbit-logo.tt{bottom:38px;left:8px;color:#111}
.wa-orbit-logo.msg{bottom:12px;right:18px;color:#0084ff}
.wa-orbit-logo.tg{bottom:52px;right:42px;color:#229ed9}
.wa-orbit-logo.x{display:none}
.pf-wa-connected-wrap{margin:1.15rem 0 0;padding:1rem 1.1rem 1.05rem;border:1px solid #e2e8f0;border-radius:1.05rem;background:#fff}
.pf-wa-connected-wrap h3{margin:0 0 .75rem;font-size:1rem;font-weight:900;color:#0f172a}
#pf-wa-connected-list{display:grid;gap:.55rem}
.pf-wa-connected-row{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:.75rem .9rem;border:1px solid #e2e8f0;border-radius:12px;background:#fff}
.pf-wa-connected-row strong{display:block;color:#0f172a;font-size:.98rem;font-weight:900}
.pf-wa-connected-row span{display:block;color:#94a3b8;font-size:.78rem;margin-top:2px;font-weight:700}
.pf-wa-disconnect{flex-shrink:0;border:1.5px solid #f04438;background:#fff;color:#e11d48;border-radius:999px;padding:.42rem 1rem;cursor:pointer;font-weight:800;font-size:.82rem}
.wa-landing-split{display:grid;grid-template-columns:1fr auto 1fr;gap:1.1rem;align-items:start;margin-top:1.25rem;padding-top:.2rem}
.wa-landing-col h3{margin:0 0 .4rem;color:#0f172a;font-size:1.05rem;font-weight:900}
.wa-landing-col p{margin:0 0 .85rem;color:#64748b;font-size:.84rem;font-weight:650;line-height:1.5}
.wa-landing-btns{display:flex;flex-direction:column;gap:.55rem}
.wa-landing-btn{display:flex;align-items:center;justify-content:center;gap:.5rem;border:1.6px solid #16a34a;color:#15803d;background:#fff;border-radius:.85rem;padding:.72rem 1rem;font-weight:800;font-size:.9rem;text-decoration:none}
.wa-landing-or{align-self:center;width:2.4rem;height:2.4rem;border-radius:50%;background:#ecfdf5;color:#16a34a;display:grid;place-items:center;font-size:.72rem;font-weight:900}
.wa-landing-qr{width:180px;height:180px;padding:.55rem;border:1px solid #e2e8f0;border-radius:1.1rem;background:#fff;box-shadow:0 8px 20px rgba(15,40,80,.06)}
.wa-landing-qr img{display:block;width:100%;height:100%;object-fit:contain}
.wa-coex-panel{display:none;position:relative;z-index:1;padding:.35rem .35rem 1.4rem;background:transparent}
.wa-coex-panel.is-on{display:block}
.wa-shell:has(#wa-coex-home.is-on){background:#f3f7fc;box-shadow:none}
.wa-landing-back{display:inline-flex;align-items:center;gap:.4rem;border:0;background:transparent;color:#0b3d6e;font-weight:800;cursor:pointer;margin:0 0 .85rem;font-size:.9rem}
.wa-coex-banner{background:#f1f5f9;color:#475569;border-radius:1rem;padding:.75rem 1rem;font-size:.82rem;font-weight:650;margin:0 0 1.15rem;display:flex;gap:.5rem;align-items:flex-start}
.wa-coex-banner i{color:#64748b;margin-top:.12rem}
.wa-coex-head{display:flex;flex-wrap:wrap;align-items:center;gap:.55rem .85rem;margin:0 0 1.15rem}
.wa-coex-head h2{margin:0;color:#0f172a;font-size:1.45rem;font-weight:900}
.wa-coex-badge{background:#dbeafe;color:#1d4ed8;border-radius:999px;padding:.22rem .7rem;font-size:.75rem;font-weight:800}
.wa-coex-badge.ok{background:#dcfce7;color:#15803d}
.wa-coex-helps{margin-left:auto;display:flex;flex-wrap:wrap;gap:.85rem}
.wa-coex-helps a{color:#0b3d6e;font-weight:750;font-size:.84rem;text-decoration:none;display:inline-flex;align-items:center;gap:.35rem}
.wa-coex-grid{display:grid;gap:1.5rem;grid-template-columns:minmax(0,1fr) minmax(280px,420px);align-items:start}
.wa-coex-logos{display:flex;align-items:center;gap:.65rem;margin:0 0 .85rem;font-size:1.65rem}
.wa-coex-logos .wa{color:#25d366}
.wa-coex-logos .arrow{color:#94a3b8;font-size:1rem}
.wa-coex-logos .meta{color:#0866ff}
.wa-coex-left h3{margin:0 0 .45rem;color:#0f172a;font-weight:900;font-size:1.15rem;line-height:1.35}
.wa-coex-left > p{margin:0 0 1.1rem;color:#64748b;font-size:.9rem;font-weight:650;line-height:1.5}
.wa-coex-left h4{margin:0 0 .55rem;color:#0f172a;font-weight:850;font-size:.95rem}
.wa-coex-benefits{list-style:none;margin:0;padding:0;display:grid;gap:.55rem}
.wa-coex-benefits li{display:flex;gap:.55rem;align-items:flex-start;color:#334155;font-size:.88rem;font-weight:650;line-height:1.4}
.wa-coex-benefits li i{color:#16a34a;margin-top:.15rem}
.wa-coex-invite{margin:1.1rem 0 0;color:#64748b;font-size:.84rem;font-weight:650;line-height:1.45}
.wa-coex-invite a{color:#1d4ed8;font-weight:800;text-decoration:underline}
.wa-coex-check{background:#fff;border:1px solid #e2e8f0;border-radius:1.15rem;padding:1.05rem 1.05rem 1.15rem;box-shadow:0 10px 24px rgba(15,40,80,.05)}
.wa-coex-check h3{margin:0 0 .85rem;color:#0f172a;font-size:.98rem;font-weight:900}
.wa-coex-opt{width:100%;text-align:left;border:1.5px solid #e2e8f0;background:#fff;border-radius:.95rem;padding:.9rem .95rem;cursor:pointer;display:flex;gap:.7rem;align-items:flex-start;margin:0 0 .65rem}
.wa-coex-opt .dot{flex:0 0 auto;width:1.15rem;height:1.15rem;margin-top:.12rem;border-radius:50%;border:2px solid #cbd5e1;background:#fff}
.wa-coex-opt .txt strong{display:block;color:#0f172a;font-size:.88rem;font-weight:850;line-height:1.35}
.wa-coex-opt .txt p{margin:.35rem 0 0;color:#64748b;font-size:.8rem;font-weight:650;line-height:1.45}
.wa-coex-opt .txt a{color:#2563eb;font-weight:750}
.wa-coex-opt .meta-line{margin:.4rem 0 0;color:#1e3a8a;font-size:.78rem;font-weight:750}
.wa-coex-opt.is-on{border-color:#86efac;background:#ecfdf5}
.wa-coex-opt.is-on .dot{border-color:#16a34a;background:#16a34a;box-shadow:inset 0 0 0 3px #fff}
.wa-coex-beta{display:inline-block;margin-left:.35rem;background:#dcfce7;color:#15803d;border-radius:.35rem;padding:.08rem .35rem;font-size:.65rem;font-weight:900;letter-spacing:.04em;vertical-align:middle}
.wa-coex-go{width:100%;margin-top:.35rem;border:0;background:#16a34a;color:#fff;border-radius:.85rem;padding:.85rem 1rem;font-weight:900;font-size:1rem;cursor:pointer}
@media(max-width:900px){.wa-coex-grid{grid-template-columns:1fr}.wa-coex-helps{margin-left:0;width:100%}}
.fb-toast-veil{position:fixed;inset:0;z-index:5000;background:rgba(8,18,40,.48);backdrop-filter:blur(8px);display:none;align-items:center;justify-content:center;padding:1.2rem}
.fb-toast-veil.is-on{display:flex}
.fb-toast{width:min(26rem,92vw);text-align:center;border-radius:1.35rem;padding:1.35rem 1.4rem;font-weight:800;color:#fff;box-shadow:0 24px 60px rgba(8,20,50,.35)}
.fb-toast.is-load{background:linear-gradient(145deg,#0b3d6e,#16a34a)}
.fb-toast.ok{background:linear-gradient(145deg,#047857,#10b981)}
.fb-toast.err{background:linear-gradient(145deg,#9f1239,#e11d48)}
.pf-api-spin{width:3rem;height:3rem;margin:0 auto .85rem;border:4px solid rgba(255,255,255,.28);border-top-color:#fff;border-radius:50%;animation:pfApiSpin .75s linear infinite}
.pf-api-toast-ico{width:3.2rem;height:3.2rem;margin:0 auto .7rem;border-radius:50%;display:grid;place-items:center;font-size:1.55rem;background:rgba(255,255,255,.18)}
.pf-api-toast-title{font-size:1.12rem;font-weight:900}
.pf-api-toast-txt{margin:.45rem 0 0;font-size:.84rem;font-weight:650;line-height:1.45}
.pf-api-bar{margin:1rem 0 0;height:.42rem;border-radius:999px;background:rgba(255,255,255,.22);overflow:hidden}
.pf-api-bar>i{display:block;height:100%;width:40%;border-radius:999px;background:#fff;animation:pfApiBar 1.1s ease-in-out infinite}
@keyframes pfApiSpin{to{transform:rotate(360deg)}}
@keyframes pfApiBar{from{width:0}to{width:100%}}
@media(max-width:820px){
  .wa-landing-hero,.wa-landing-split{grid-template-columns:1fr}
  .wa-landing-or{margin:.2rem auto}
  .wa-orbit{transform:scale(.9);transform-origin:center}
}
.aa-card{background:#fff;border-radius:1.35rem;padding:1.15rem 1.2rem 1.35rem;box-shadow:0 14px 36px rgba(15,40,80,.07);border:1px solid #e8eef7}
.aa-card h2{margin:0 0 .3rem;color:#0b3d6e;font-size:1.18rem;font-weight:900;display:flex;align-items:center;gap:.45rem}
.aa-card > .sub{margin:0 0 .95rem;color:#64748b;font-size:.84rem;font-weight:650;line-height:1.5}
.aa-card > .sub a{color:#2563eb;font-weight:800;text-decoration:none}
.agentai-toggle-row{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.55rem;border-radius:1rem;padding:.75rem .95rem;margin:0 0 .55rem;border:1px solid transparent}
.agentai-toggle-row.is-on{background:#ecfdf5;border-color:#86efac}
.agentai-toggle-row.is-off{background:#f8fafc;border-color:#e2e8f0}
.agentai-switch{display:flex;align-items:center;gap:.55rem;font-weight:850;color:#0f172a;cursor:pointer}
.agentai-switch input{width:1.15rem;height:1.15rem;accent-color:#16a34a}
.agentai-toggle-row .hint{margin:0;font-weight:750;font-size:.84rem}
.agentai-toggle-row.is-on .hint{color:#047857}
.agentai-toggle-row.is-off .hint{color:#64748b}
.agentai-block{border-radius:1.05rem;margin:0 0 .65rem;overflow:hidden;border:1px solid transparent}
.agentai-block[data-tone=navy]{background:#eef4ff;border-color:#c7d7fe}
.agentai-block[data-tone=teal]{background:#ecfdf5;border-color:#a7f3d0}
.agentai-block[data-tone=violet]{background:#f3e8ff;border-color:#e9d5ff}
.agentai-block[data-tone=amber]{background:#fffbeb;border-color:#fde68a}
.agentai-block[data-tone=rose]{background:#fff1f2;border-color:#fecdd3}
.agentai-block[data-tone=cyan]{background:#ecfeff;border-color:#a5f3fc}
.agentai-block-toggle{width:100%;display:flex;align-items:center;justify-content:space-between;gap:.6rem;border:0;background:transparent;cursor:pointer;padding:.85rem 1rem;text-align:left}
.agentai-sec{display:flex;align-items:center;gap:.55rem;font-size:.95rem;font-weight:900}
.agentai-n{display:inline-grid;place-items:center;width:1.55rem;height:1.55rem;border-radius:50%;color:#fff;font-size:.78rem;font-weight:900}
.agentai-block[data-tone=navy] .agentai-sec{color:#1e3a8a}
.agentai-block[data-tone=navy] .agentai-n{background:#2563eb}
.agentai-block[data-tone=teal] .agentai-sec{color:#047857}
.agentai-block[data-tone=teal] .agentai-n{background:#059669}
.agentai-block[data-tone=violet] .agentai-sec{color:#6d28d9}
.agentai-block[data-tone=violet] .agentai-n{background:#7c3aed}
.agentai-block[data-tone=amber] .agentai-sec{color:#b45309}
.agentai-block[data-tone=amber] .agentai-n{background:#d97706}
.agentai-block[data-tone=rose] .agentai-sec{color:#9f1239}
.agentai-block[data-tone=rose] .agentai-n{background:#e11d48}
.agentai-block[data-tone=cyan] .agentai-sec{color:#0e7490}
.agentai-block[data-tone=cyan] .agentai-n{background:#0891b2}
.agentai-chev{color:#64748b;transition:transform .15s}
.agentai-block[data-collapsed="1"] .agentai-block-body{display:none}
.agentai-block[data-collapsed="1"] .agentai-chev{transform:rotate(-90deg)}
.agentai-block-body{padding:0 1rem 1rem}
.agentai-block-body .hint{margin:0 0 .7rem;color:#475569;font-size:.8rem;font-weight:650;line-height:1.45}
.aa-grid{display:grid;grid-template-columns:1fr 1fr;gap:.65rem .8rem}
.aa-grid .full{grid-column:1/-1}
.aa-grid label{display:block;font-size:.76rem;font-weight:800;color:#0b3d6e;margin-bottom:.28rem}
.aa-grid input,.aa-grid select,.aa-grid textarea{width:100%;border:1.5px solid #e2e8f0;border-radius:.75rem;padding:.55rem .7rem;font-weight:700;background:#fff;color:#0b3d6e}
.aa-grid textarea{min-height:6.5rem;resize:vertical;font-weight:650}
.aa-actions{display:flex;flex-wrap:wrap;gap:.45rem;margin-top:.65rem}
.btn-save{display:inline-flex;align-items:center;gap:.4rem;border:0;background:#0b3d6e;color:#fff;border-radius:999px;padding:.52rem 1rem;font-weight:850;font-size:.84rem;cursor:pointer}
.btn-save.is-busy{opacity:.7;pointer-events:none}
.btn-fb{display:inline-flex;align-items:center;gap:.4rem;border:0;background:#2563eb;color:#fff;border-radius:999px;padding:.52rem 1rem;font-weight:850;font-size:.84rem;cursor:pointer}
.aa-xfer{width:100%;display:flex;align-items:center;gap:.7rem;border:1px solid #bbf7d0;background:#fff;border-radius:.9rem;padding:.7rem .85rem;cursor:pointer;text-align:left;margin:0 0 .75rem}
.aa-xfer.is-off{border-color:#e2e8f0;background:#f8fafc}
.aa-xfer-ico{width:2.2rem;height:2.2rem;border-radius:.7rem;display:grid;place-items:center;background:#dcfce7;color:#047857}
.aa-xfer.is-off .aa-xfer-ico{background:#e2e8f0;color:#64748b}
.aa-xfer strong{display:block;color:#0f172a;font-size:.88rem}
.aa-xfer em{display:block;font-style:normal;color:#64748b;font-size:.75rem;font-weight:650;margin-top:.12rem}
.aa-xfer-pill{margin-left:auto;background:#16a34a;color:#fff;border-radius:999px;padding:.18rem .55rem;font-size:.7rem;font-weight:900}
.aa-xfer.is-off .aa-xfer-pill{background:#94a3b8}
@media(max-width:720px){.aa-grid{grid-template-columns:1fr}}
.aa-off-found{margin:0 0 .7rem;color:#c2410c;font-size:.8rem;font-weight:800}
.aa-offer-pick{margin:0 0 .75rem}
.aa-offer-pick select{width:100%;border:1.5px solid #fde68a;border-radius:.7rem;padding:.55rem .7rem;font-weight:800;background:#fff;color:#0b3d6e}
.pf-offer-card{display:grid;grid-template-columns:110px 1fr;gap:.75rem;border:1px solid #fde68a;border-left:5px solid #d97706;border-radius:.9rem;background:#fff;padding:.75rem;min-height:12rem}
.pf-offer-thumb{width:110px;height:110px;border-radius:.7rem;background:#fff7ed;border:1px solid #fed7aa;object-fit:cover;display:block}
.pf-offer-thumb.is-empty{display:grid;place-items:center;color:#fdba74;font-size:1.6rem}
.pf-offer-fields label{display:block;font-size:.76rem;font-weight:800;color:#0b3d6e;margin:0 0 .28rem}
.pf-offer-code{display:flex;align-items:stretch;border:1.5px solid #e2e8f0;border-radius:.7rem;overflow:hidden;background:#fff}
.pf-offer-code input{flex:1;border:0;padding:.55rem .7rem;font-weight:800;color:#0b3d6e;min-width:0}
.pf-offer-code button{border:0;background:#0b3d6e;color:#fff;font-weight:850;padding:.55rem .9rem;cursor:pointer;white-space:nowrap}
.pf-offer-file{font-size:.8rem;font-weight:650;color:#334155}
.pf-offer-fields textarea{width:100%;border:1.5px solid #e2e8f0;border-radius:.7rem;padding:.55rem .7rem;font-weight:650;color:#0b3d6e;background:#fff}
.pf-offer-fields .aa-count{text-align:right;font-size:.72rem;font-weight:750;color:#64748b;margin:.25rem 0 0}
.aa-off-actions{display:flex;flex-wrap:wrap;gap:.5rem;margin:.85rem 0 0}
.btn-off-add{display:inline-flex;align-items:center;gap:.4rem;border:0;background:#2563eb;color:#fff;border-radius:999px;padding:.52rem 1rem;font-weight:850;font-size:.84rem;cursor:pointer}
@media(max-width:720px){.pf-offer-card{grid-template-columns:1fr}}
.wa-meta-card{background:#fff;border-radius:1.15rem;padding:.2rem 0 1rem}
.wa-meta-card h2{margin:0 0 .25rem;color:#0b3d6e;font-size:1.15rem;font-weight:900;display:flex;align-items:center;gap:.45rem}
.wa-meta-card > .sub{margin:0 0 .7rem;color:#64748b;font-size:.82rem;font-weight:650}
.wa-meta-bm{display:flex;flex-wrap:wrap;gap:.45rem;margin:0 0 .75rem}
.wa-meta-bm a{display:inline-flex;align-items:center;gap:.4rem;background:#eef6ff;color:#1d4ed8;border:1px solid #dbeafe;border-radius:999px;padding:.38rem .75rem;font-weight:800;font-size:.78rem}
.wa-meta-fields{display:grid;grid-template-columns:1fr 1fr;gap:.7rem .85rem}
.wa-meta-fields label{display:block;font-size:.76rem;font-weight:800;color:#0b3d6e;margin-bottom:.28rem}
.wa-meta-fields input{width:100%;border:1.5px solid #e2e8f0;border-radius:.7rem;padding:.55rem .7rem;font-weight:750;background:#fff;color:#0b3d6e}
.wa-meta-fields .hint{margin:.28rem 0 0;font-size:.72rem;color:#64748b;font-weight:650;line-height:1.4}
.ms-wa{grid-column:1/-1;display:flex;align-items:center;justify-content:space-between;gap:1rem;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:.75rem;padding:.75rem .9rem}
.pf-key-wrap{position:relative}
.pf-key-wrap input{padding-right:2.4rem}
.pf-key-toggle{position:absolute;right:.45rem;top:50%;transform:translateY(-50%);border:0;background:transparent;color:#64748b;cursor:pointer}
.wa-meta-actions{display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.85rem}
.fb-fold{border-radius:1rem;margin:0 0 .75rem;overflow:hidden;border:1px solid #e2e8f0}
.fb-fold[data-tone=navy]{background:#eef4ff;border-color:#c7d7fe}
.fb-fold[data-tone=teal]{background:#ecfdf5;border-color:#a7f3d0}
.fb-fold-toggle{width:100%;display:flex;align-items:center;justify-content:space-between;gap:.6rem;border:0;background:transparent;cursor:pointer;padding:.85rem 1rem;text-align:left}
.fb-fold-toggle strong{font-size:.95rem;font-weight:900}
.fb-fold[data-tone=navy] .fb-fold-toggle strong{color:#1e3a8a}
.fb-fold[data-tone=teal] .fb-fold-toggle strong{color:#047857}
.fb-fold-toggle .fb-chev{color:#64748b;transition:transform .15s}
.fb-fold[data-collapsed="1"] .fb-fold-body{display:none}
.fb-fold[data-collapsed="1"] .fb-chev{transform:rotate(-90deg)}
.fb-fold-body{padding:0 1rem 1rem}
.wa-meta-redir{background:#eef4ff;border-radius:.85rem;padding:.7rem .85rem;margin:0 0 .55rem}
.wa-redir-label{display:block;font-size:.76rem;font-weight:800;color:#0b3d6e;margin-bottom:.2rem}
.wa-meta-redir strong{display:block;font-size:.8rem;font-weight:750;color:#1d4ed8;word-break:break-all}
.wa-copy-btn{border:0;border-radius:.55rem;padding:.32rem .6rem;font-weight:800;font-size:.72rem;cursor:pointer;margin-top:.4rem;background:#e2e8f0;color:#0f172a}
@media(max-width:720px){.wa-meta-fields{grid-template-columns:1fr}}
</style>
<div class="set-wrap<?= $pageInteg === 'whatsapp' ? ' wa-integ' : ($pageInteg === 'agentai' ? ' aa-integ' : '') ?>">
<?php
if ($pageInteg === '') {
    echo '<div class="pf-msg-pick"><h2>Choisissez un canal dans le sous-menu Intégrations</h2></div>';
} elseif ($pageInteg === 'whatsapp') {
    ?>
  <div id="fb-toast-veil" class="fb-toast-veil" hidden>
    <div id="fb-toast" class="fb-toast" role="status"></div>
  </div>
  <div class="wa-shell">
    <div class="wa-landing" id="wa-landing">
      <div class="wa-landing-hero">
        <div>
          <h2>Connectez WhatsApp pour débloquer plus de 2 milliards d’utilisateurs</h2>
          <p>WhatsApp est l’application de messagerie la plus utilisée au monde. Reliez votre compte à Paisible Fly pour commencer à échanger avec vos clients.</p>
          <button type="button" class="wa-landing-cta" id="wa-landing-to-connect">
            <i class="fa-brands fa-whatsapp"></i> Numéro de connexion
          </button>
        </div>
        <div class="wa-orbit" aria-hidden="true">
          <div class="wa-orbit-glow"></div>
          <div class="wa-orbit-core"><i class="fa-brands fa-whatsapp"></i></div>
          <span class="wa-orbit-logo ig"><i class="fa-brands fa-instagram"></i></span>
          <span class="wa-orbit-logo fb"><i class="fa-brands fa-facebook"></i></span>
          <span class="wa-orbit-logo meta"><i class="fa-brands fa-meta"></i></span>
          <span class="wa-orbit-logo tt"><i class="fa-brands fa-tiktok"></i></span>
          <span class="wa-orbit-logo msg"><i class="fa-brands fa-facebook-messenger"></i></span>
          <span class="wa-orbit-logo tg"><i class="fa-brands fa-telegram"></i></span>
        </div>
      </div>
      <div class="pf-wa-connected-wrap" id="pf-wa-connected-wrap">
        <h3>Numéros connectés :</h3>
        <div id="pf-wa-connected-list">
          <?php foreach ($waPhones as $p) { ?>
            <div class="pf-wa-connected-row" data-phone-id="<?= htmlspecialchars((string) $p['id']) ?>">
              <div>
                <strong><?= htmlspecialchars((string) $p['display']) ?></strong>
                <?php if (!empty($p['id'])) { ?><span>ID <?= htmlspecialchars((string) $p['id']) ?></span><?php } ?>
              </div>
              <button type="button" class="pf-wa-disconnect" data-phone-id="<?= htmlspecialchars((string) $p['id']) ?>">Déconnecter</button>
            </div>
          <?php } ?>
        </div>
      </div>
      <div class="wa-landing-split">
        <div class="wa-landing-col">
          <h3>Envoyer un message</h3>
          <p>Utilisez les boutons ci-dessous pour ouvrir WhatsApp avec un message prérempli vers Paisible Fly. Vous pouvez aussi enregistrer <strong>+1 206 336 3900</strong> dans vos contacts.</p>
          <div class="wa-landing-btns">
            <a class="wa-landing-btn" id="wa-landing-web" href="https://wa.me/12063363900" target="_blank" rel="noopener">
              <i class="fa-solid fa-globe"></i> WhatsApp Web
            </a>
            <a class="wa-landing-btn" id="wa-landing-desktop" href="https://wa.me/12063363900" target="_blank" rel="noopener">
              <i class="fa-solid fa-desktop"></i> Application bureau WhatsApp
            </a>
          </div>
        </div>
        <div class="wa-landing-or">ou</div>
        <div class="wa-landing-col">
          <h3>Scannez le code QR</h3>
          <p>Scannez le code : WhatsApp s’ouvre sur notre numéro Paisible Fly. Appuyez sur Envoyer pour écrire à l’équipe.</p>
          <div class="wa-landing-qr">
            <img id="wa-landing-qr-img"
                 src="https://api.qrserver.com/v1/create-qr-code/?size=220x220&amp;margin=10&amp;data=https%3A%2F%2Fwa.me%2F12063363900"
                 width="180" height="180"
                 alt="QR code WhatsApp Paisible Fly" />
          </div>
        </div>
      </div>
    </div>
    <div class="wa-coex-panel" id="wa-coex-home">
      <button type="button" class="wa-landing-back" id="wa-home-back-landing"><i class="fa-solid fa-arrow-left"></i> Retour</button>
      <div class="wa-coex-banner"><i class="fa-solid fa-circle-info"></i> Vous testez actuellement notre forfait Business. Vous pouvez connecter plusieurs comptes sur chaque canal.</div>
      <div class="wa-coex-head">
        <h2>Compte de connexion</h2>
        <span class="wa-coex-badge" id="wa-coex-status-badge">Non démarré</span>
        <div class="wa-coex-helps">
          <a href="https://developers.facebook.com/docs/whatsapp/embedded-signup" target="_blank" rel="noopener"><i class="fa-solid fa-book"></i> Guide d’aide</a>
          <a href="https://developers.facebook.com/docs/whatsapp/cloud-api/get-started" target="_blank" rel="noopener"><i class="fa-solid fa-play"></i> Tutoriel vidéo</a>
        </div>
      </div>
      <div class="wa-coex-grid">
        <div class="wa-coex-left">
          <div class="wa-coex-logos">
            <i class="fa-brands fa-whatsapp wa"></i>
            <i class="fa-solid fa-arrow-right-arrow-left arrow"></i>
            <i class="fa-brands fa-meta meta"></i>
          </div>
          <h3>Pour utiliser la messagerie, connectez votre numéro WhatsApp</h3>
          <p>Une fois connecté, Keyna répond automatiquement sur chaque numéro WhatsApp de l’application Meta (numéro de test et numéro lié).</p>
          <h4>Avantages de connecter votre propre numéro</h4>
          <ul class="wa-coex-benefits">
            <li><i class="fa-solid fa-circle-check"></i><span>Keyna répond aux clients 24 h/24 via WhatsApp Cloud API</span></li>
            <li><i class="fa-solid fa-circle-check"></i><span>Envoyer des messages depuis le nom de votre marque</span></li>
            <li><i class="fa-solid fa-circle-check"></i><span>Crédits de test gratuits</span></li>
            <li><i class="fa-solid fa-circle-check"></i><span>Répondre à un nombre illimité de conversations initiées par les clients</span></li>
          </ul>
          <p class="wa-coex-invite">Si vous n’êtes pas l’administrateur de votre entreprise, veuillez <a href="/utilisateurs.php">inviter votre équipe</a>.</p>
        </div>
        <div class="wa-coex-check">
          <h3>Point clé à vérifier avant de vous connecter</h3>
          <div class="wa-coex-opt" id="wa-coex-opt-new" role="button" tabindex="0" aria-pressed="false">
            <span class="dot"></span>
            <span class="txt">
              <strong>Utilisez un numéro de téléphone non lié à un compte WhatsApp et gérez toutes vos conversations dans Paisible Fly - Agency.</strong>
              <p>Vous devez utiliser un numéro de téléphone qui n’est associé à aucun compte WhatsApp. Si votre numéro a déjà été utilisé avec WhatsApp Business, veuillez <a href="https://www.facebook.com/business/help/2058515294227817" target="_blank" rel="noopener">le désinscrire</a>.</p>
              <p class="meta-line">Meta : Commencez avec un nouveau numéro de téléphone WhatsApp</p>
            </span>
          </div>
          <div class="wa-coex-opt is-on" id="wa-coex-opt-coex" role="button" tabindex="0" aria-pressed="true">
            <span class="dot"></span>
            <span class="txt">
              <strong>Connectez votre application WhatsApp Business à Coexistence <em class="wa-coex-beta">BÊTA</em></strong>
              <p>Connectez votre application WhatsApp Business existante et continuez à l’utiliser sur votre mobile tout en gérant vos conversations en toute simplicité sur <em>Paisible Fly - Agency</em>.</p>
              <p class="meta-line">Meta : Associez votre application WhatsApp Business existante</p>
            </span>
          </div>
          <button type="button" class="wa-coex-go" id="wa-coex-go">Connecter</button>
        </div>
      </div>
    </div>
  </div>
  <script>
  (function () {
    function el(id) { return document.getElementById(id); }
    function flash(msg, ok) {
      var veil = el('fb-toast-veil');
      var box = el('fb-toast');
      if (!veil || !box) return;
      if (window.__pfApiFlashT) { clearTimeout(window.__pfApiFlashT); window.__pfApiFlashT = 0; }
      if (!msg) {
        veil.classList.remove('is-on');
        veil.hidden = true;
        box.innerHTML = '';
        return;
      }
      var isErr = ok === false;
      function showCard(kind, title, text) {
        box.className = 'fb-toast ' + kind;
        box.innerHTML = '<div class="pf-api-toast-ico"><i class="fa-solid ' + (kind === 'err' ? 'fa-circle-xmark' : 'fa-circle-check') + '"></i></div>'
          + '<div class="pf-api-toast-title"></div><p class="pf-api-toast-txt"></p>';
        box.querySelector('.pf-api-toast-title').textContent = title;
        box.querySelector('.pf-api-toast-txt').textContent = text;
      }
      veil.hidden = false;
      veil.classList.add('is-on');
      if (isErr) { showCard('err', 'Échec', msg); return; }
      box.className = 'fb-toast is-load';
      box.innerHTML = '<div class="pf-api-spin"></div><div class="pf-api-toast-title">Enregistrement…</div>'
        + '<p class="pf-api-toast-txt">Veuillez patienter 5 secondes</p><div class="pf-api-bar"><i></i></div>';
      window.__pfApiFlashT = setTimeout(function () {
        window.__pfApiFlashT = 0;
        showCard('ok', 'Enregistré avec succès', msg);
      }, 5000);
    }
    var veil = el('fb-toast-veil');
    if (veil) veil.addEventListener('click', function (e) { if (e.target === veil) flash('', true); });
    function post(action, extra) {
      var fd = new FormData();
      fd.append('ajax', action);
      Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k] == null ? '' : String(extra[k])); });
      return fetch('integrations.php?p=whatsapp', { method: 'POST', body: fd, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json(); });
    }
    function render(phones) {
      var list = el('pf-wa-connected-list');
      if (!list) return;
      phones = Array.isArray(phones) ? phones : [];
      list.innerHTML = phones.map(function (p) {
        var id = String(p.id || '').replace(/[^\d]/g, '');
        var disp = String(p.display || '').replace(/</g, '');
        return '<div class="pf-wa-connected-row" data-phone-id="' + id + '"><div><strong>' + disp + '</strong>'
          + (id ? '<span>ID ' + id + '</span>' : '') + '</div>'
          + '<button type="button" class="pf-wa-disconnect" data-phone-id="' + id + '">Déconnecter</button></div>';
      }).join('');
    }
    var landing = el('wa-landing');
    var coex = el('wa-coex-home');
    try { sessionStorage.setItem('pfWaConnectMode', sessionStorage.getItem('pfWaConnectMode') || 'coexistence'); } catch (e0) {}
    function pickMode(mode) {
      var on = el('wa-coex-opt-new');
      var oc = el('wa-coex-opt-coex');
      var isNew = mode === 'new';
      if (on) { on.classList.toggle('is-on', isNew); on.setAttribute('aria-pressed', isNew ? 'true' : 'false'); }
      if (oc) { oc.classList.toggle('is-on', !isNew); oc.setAttribute('aria-pressed', !isNew ? 'true' : 'false'); }
      try { sessionStorage.setItem('pfWaConnectMode', isNew ? 'new' : 'coexistence'); } catch (e1) {}
    }
    var cta = el('wa-landing-to-connect');
    if (cta) cta.addEventListener('click', function () {
      if (landing) landing.style.display = 'none';
      if (coex) coex.classList.add('is-on');
    });
    var back = el('wa-home-back-landing');
    if (back) back.addEventListener('click', function () {
      if (coex) coex.classList.remove('is-on');
      if (landing) landing.style.display = '';
    });
    var optNew = el('wa-coex-opt-new');
    var optCoex = el('wa-coex-opt-coex');
    if (optNew) optNew.addEventListener('click', function (e) { if (e.target.closest('a')) return; pickMode('new'); });
    if (optCoex) optCoex.addEventListener('click', function (e) { if (e.target.closest('a')) return; pickMode('coexistence'); });
    var go = el('wa-coex-go');
    if (go) go.addEventListener('click', function () {
      var mode = 'coexistence';
      try { mode = sessionStorage.getItem('pfWaConnectMode') || 'coexistence'; } catch (e2) {}
      go.disabled = true;
      post('whatsapp_meta_connect', { mode: mode }).then(function (j) {
        if (j && j.success && j.url) {
          window.location.href = j.url;
          return;
        }
        go.disabled = false;
        flash((j && j.message) || 'Connexion Facebook impossible.', false);
      }).catch(function () {
        go.disabled = false;
        flash('Erreur réseau.', false);
      });
    });
    document.addEventListener('click', function (e) {
      var btn = e.target.closest('.pf-wa-disconnect');
      if (!btn) return;
      var pid = btn.getAttribute('data-phone-id') || '';
      var row = btn.closest('.pf-wa-connected-row');
      btn.disabled = true;
      post('wa_integ_disconnect', { phone_id: pid }).then(function (j) {
        if (j && j.success) {
          if (row && row.parentNode) row.parentNode.removeChild(row);
          if (Array.isArray(j.phones)) render(j.phones);
          flash(j.message || 'Numéro déconnecté.', true);
          return;
        }
        btn.disabled = false;
        flash((j && j.message) || 'Déconnexion impossible.', false);
      }).catch(function () {
        btn.disabled = false;
        flash('Erreur réseau.', false);
      });
    });
  })();
  </script>
<?php
} elseif ($pageInteg === 'messenger') {
    $m = is_array($msUi) ? $msUi : array();
    ?>
  <div id="fb-toast-veil" class="fb-toast-veil" hidden>
    <div id="fb-toast" class="fb-toast" role="status"></div>
  </div>
  <div class="wa-meta-card" id="ms-api-card">
    <h2><i class="fa-brands fa-facebook-messenger" style="color:#0084ff"></i> Messenger</h2>
    <p class="sub">Messages de la page Facebook. Collez ces valeurs dans Meta → Paramètres de Messenger API.</p>
    <div class="wa-meta-bm">
      <a href="https://developers.facebook.com/apps/" target="_blank" rel="noopener"><i class="fa-brands fa-meta"></i> Meta for Developers</a>
      <a href="https://business.facebook.com/" target="_blank" rel="noopener"><i class="fa-brands fa-facebook-messenger"></i> Messenger API</a>
    </div>
    <div class="wa-meta-fields">
      <div>
        <label for="ms-page-name">Nom de la Page</label>
        <input type="text" id="ms-page-name" autocomplete="off" value="<?= htmlspecialchars((string) ($m['page_name'] ?? 'Paisible Fly - Agency')) ?>" />
      </div>
      <div>
        <label for="ms-page-id">ID de la Page</label>
        <input type="text" id="ms-page-id" inputmode="numeric" autocomplete="off" value="<?= htmlspecialchars((string) ($m['page_id'] ?? '1053401257857899')) ?>" />
      </div>
      <div class="ms-wa">
        <div>
          <label style="margin:0">Numéro WhatsApp de la page</label>
          <p class="hint" style="margin:.2rem 0 0">Keyna répond sur ce numéro WhatsApp et sur Messenger.</p>
        </div>
        <strong id="ms-page-wa" style="flex:0 0 auto;font-size:1.2rem;color:#047857;white-space:nowrap"><?= htmlspecialchars((string) ($m['whatsapp_number'] ?? '+1 206-336-3900')) ?></strong>
      </div>
      <div style="grid-column:1/-1">
        <label for="ms-page-token">Jeton de la Page</label>
        <div class="pf-key-wrap">
          <input type="password" id="ms-page-token" autocomplete="off" placeholder="Générer un token dans Meta, puis collez-le ici" value="<?= htmlspecialchars((string) ($m['page_token'] ?? '')) ?>" />
          <button type="button" class="pf-key-toggle" id="ms-page-token-toggle" title="Afficher / masquer"><i class="fa-solid fa-eye"></i></button>
        </div>
        <p class="hint" id="ms-page-token-hint"><?= !empty($m['page_token_set']) ? 'Jeton enregistré. Il reste affiché dans le champ.' : 'Meta → Paramètres de Messenger API → Générer un token sur Paisible Fly - Agency.' ?></p>
      </div>
    </div>
    <div class="wa-meta-actions">
      <button type="button" class="btn-save" id="ms-page-save"><i class="fa-solid fa-floppy-disk"></i> Enregistrer</button>
    </div>
    <div class="fb-fold" data-tone="navy" data-collapsed="1" style="margin-top:1.15rem">
      <button type="button" class="fb-fold-toggle" aria-expanded="false">
        <strong>URL de rappel</strong>
        <i class="fa-solid fa-chevron-down fb-chev"></i>
      </button>
      <div class="fb-fold-body">
        <div class="wa-meta-redir">
          <span class="wa-redir-label">URL de rappel (Meta → Configurer les webhooks)</span>
          <strong id="ms-page-webhook">https://paisiblefly.com/whatsapp-webhook.php</strong>
          <button type="button" class="wa-copy-btn" data-copy="#ms-page-webhook">Copier</button>
        </div>
      </div>
    </div>
    <div class="fb-fold" data-tone="teal" data-collapsed="1">
      <button type="button" class="fb-fold-toggle" aria-expanded="false">
        <strong>Vérifier le token</strong>
        <i class="fa-solid fa-chevron-down fb-chev"></i>
      </button>
      <div class="fb-fold-body">
        <div class="wa-meta-redir" style="background:#ecfdf5">
          <span class="wa-redir-label">Vérifier le token</span>
          <input type="text" id="ms-page-verify" readonly value="<?= htmlspecialchars((string) ($m['verify_token'] ?? '')) ?>" style="width:100%;margin-top:.35rem;font-family:ui-monospace,Consolas,monospace;font-size:.78rem;font-weight:800;color:#0b3d6e;border:1px solid #cbd5e1;border-radius:.5rem;padding:.45rem .55rem;background:#fff;" />
          <button type="button" class="wa-copy-btn" data-copy="#ms-page-verify" style="margin-top:.4rem">Copier le jeton</button>
        </div>
      </div>
    </div>
  </div>
  <script>
  (function () {
    function el(id) { return document.getElementById(id); }
    function flash(msg, ok) {
      var veil = el('fb-toast-veil');
      var box = el('fb-toast');
      if (!veil || !box) return;
      if (window.__pfApiFlashT) { clearTimeout(window.__pfApiFlashT); window.__pfApiFlashT = 0; }
      if (!msg) { veil.classList.remove('is-on'); veil.hidden = true; box.innerHTML = ''; return; }
      function showCard(kind, title, text) {
        box.className = 'fb-toast ' + kind;
        box.innerHTML = '<div class="pf-api-toast-ico"><i class="fa-solid ' + (kind === 'err' ? 'fa-circle-xmark' : 'fa-circle-check') + '"></i></div>'
          + '<div class="pf-api-toast-title"></div><p class="pf-api-toast-txt"></p>';
        box.querySelector('.pf-api-toast-title').textContent = title;
        box.querySelector('.pf-api-toast-txt').textContent = text;
      }
      veil.hidden = false;
      veil.classList.add('is-on');
      if (ok === false) { showCard('err', 'Échec', msg); return; }
      var plain = String(msg).toLowerCase().replace(/é/g, 'e');
      if (plain.indexOf('copi') === 0) { showCard('ok', 'Copié', msg); return; }
      box.className = 'fb-toast is-load';
      box.innerHTML = '<div class="pf-api-spin"></div><div class="pf-api-toast-title">Enregistrement…</div><p class="pf-api-toast-txt">Veuillez patienter 5 secondes</p><div class="pf-api-bar"><i></i></div>';
      window.__pfApiFlashT = setTimeout(function () { window.__pfApiFlashT = 0; showCard('ok', 'Enregistré avec succès', msg); }, 5000);
    }
    var veil = el('fb-toast-veil');
    if (veil) veil.addEventListener('click', function (e) { if (e.target === veil) flash('', true); });
    function post(extra) {
      var fd = new FormData();
      fd.append('ajax', 'messenger_save');
      Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k] == null ? '' : String(extra[k])); });
      return fetch('integrations.php?p=messenger', { method: 'POST', body: fd, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json(); });
    }
    document.querySelectorAll('#ms-api-card .fb-fold-toggle').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var block = btn.closest('.fb-fold');
        if (!block) return;
        var closed = block.getAttribute('data-collapsed') !== '1';
        block.setAttribute('data-collapsed', closed ? '1' : '0');
        btn.setAttribute('aria-expanded', closed ? 'false' : 'true');
      });
    });
    var tog = el('ms-page-token-toggle'), inp = el('ms-page-token');
    if (tog && inp) {
      tog.addEventListener('click', function (e) {
        e.preventDefault();
        inp.type = inp.type === 'password' ? 'text' : 'password';
        var ico = tog.querySelector('i');
        if (ico) ico.className = inp.type === 'password' ? 'fa-solid fa-eye' : 'fa-solid fa-eye-slash';
      });
    }
    document.querySelectorAll('#ms-api-card .wa-copy-btn[data-copy]').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        var node = document.querySelector(btn.getAttribute('data-copy'));
        var txt = node ? ((node.value || node.textContent || '') + '').trim() : '';
        if (!txt) return;
        if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(txt);
        flash('Copié.', true);
      });
    });
    var busy = false;
    var saveBtn = el('ms-page-save');
    if (saveBtn) saveBtn.addEventListener('click', function () {
      if (busy) return;
      busy = true;
      post({
        page_name: (el('ms-page-name') && el('ms-page-name').value) || '',
        page_id: (el('ms-page-id') && el('ms-page-id').value) || '',
        page_token: (el('ms-page-token') && el('ms-page-token').value) || ''
      }).then(function (j) {
        if (j && j.verify_token && el('ms-page-verify')) el('ms-page-verify').value = j.verify_token;
        if (j && j.whatsapp_number && el('ms-page-wa')) el('ms-page-wa').textContent = j.whatsapp_number;
        if (j && j.page_token && el('ms-page-token')) el('ms-page-token').value = j.page_token;
        if (j && j.success && el('ms-page-token-hint')) el('ms-page-token-hint').textContent = 'Jeton enregistré. Il reste affiché dans le champ.';
        flash((j && j.message) || (j && j.success ? 'Page Messenger enregistrée.' : 'Enregistrement impossible.'), !!(j && j.success));
      }).catch(function () { flash('Erreur réseau.', false); }).then(function () { busy = false; });
    });
  })();
  </script>
<?php
} elseif ($pageInteg === 'instagram') {
    pf_set_card('Instagram', !empty($meta['page_token_set']), array(
        'Page' => (string) ($meta['page_name'] ?? ''),
        'Page ID' => (string) ($meta['page_id'] ?? ''),
        'Jeton page' => (string) ($meta['page_token_hint'] ?? ''),
        'Keyna' => !empty($meta['messenger_keyna']) ? 'Active' : 'Off',
        'Webhook' => (string) ($meta['webhook_url'] ?? ''),
    ));
} elseif ($pageInteg === 'tiktok') {
    pf_set_card('TikTok', !empty($tt['configured']), array(
        'Client Key' => (string) ($tt['client_key_hint'] ?? ''),
        'Open ID' => (string) ($tt['open_id'] ?? ''),
        'Statut' => (string) ($tt['status'] ?? ''),
    ));
} elseif ($pageInteg === 'telegram') {
    pf_set_card('Telegram', false, array());
} elseif ($pageInteg === 'webhook') {
    pf_set_card('Webhook TikTok', true, array(
        'URL de rappel' => 'https://paisiblefly.com/webhook.php',
    ));
} elseif ($pageInteg === 'agentai') {
    $a = is_array($aaUi) ? $aaUi : array();
    $aaOn = !empty($a['enabled']);
    $nOff = count(is_array($a['offers'] ?? null) ? $a['offers'] : array());
    $aaPages = pf_aa_pages();
    $kbCats = array(
        'services' => 'Services', 'tarifs' => 'Tarifs', 'horaires' => 'Horaires', 'procedures' => 'Procédures',
        'visa' => 'Visa / Voyage', 'bourse' => 'Bourse d’études', 'passeport' => 'Passeport', 'nif' => 'NIF',
        'rdv' => 'Rendez-vous', 'contact' => 'Contact / Adresses', 'faq' => 'FAQ', 'equipe' => 'Équipe', 'autre' => 'Autre',
    );
    ?>
  <div id="fb-toast-veil" class="fb-toast-veil" hidden>
    <div id="fb-toast" class="fb-toast" role="status"></div>
  </div>
  <div class="aa-card" id="agentai-card">
    <h2><i class="fa-solid fa-robot" style="color:#38bdf8"></i> Agent AI — Keyna</h2>
    <p class="sub">Instructions, base de reconnaissance, pages et offres — tout en listes déroulantes pour gagner de la place. Clés : <a href="/api.php?p=openai">API → OpenAI</a>.</p>
    <div class="agentai-toggle-row<?= $aaOn ? ' is-on' : ' is-off' ?>" id="agentai-toggle-row">
      <label class="agentai-switch">
        <input type="checkbox" id="agentai-enabled"<?= $aaOn ? ' checked' : '' ?> />
        <span>Activer l’Agent AI</span>
      </label>
      <span class="hint" id="agentai-status-hint"><?= htmlspecialchars((string) ($a['hint'] ?? '')) ?></span>
    </div>
    <p class="hint" style="margin:0 0 .85rem;color:#64748b;font-size:.8rem;font-weight:650">Clé OpenAI : à configurer dans API → OpenAI.</p>

    <div class="agentai-block" data-tone="navy" data-collapsed="1">
      <button type="button" class="agentai-block-toggle" aria-expanded="false">
        <span class="agentai-sec"><span class="agentai-n">1</span> Instructions à l’Agent</span>
        <i class="fa-solid fa-chevron-down agentai-chev"></i>
      </button>
      <div class="agentai-block-body">
        <p class="hint">Les consignes Keyna déjà configurées sont dans la liste. Ajoutez-en d’autres si besoin.</p>
        <div class="aa-grid">
          <div class="full">
            <label for="agentai-welcome">Message de bienvenue</label>
            <textarea id="agentai-welcome" maxlength="500" placeholder="Bonjour, je suis Keyna…"><?= htmlspecialchars((string) ($a['welcome_message'] ?? '')) ?></textarea>
          </div>
          <div>
            <label for="agentai-ins-title">Nom de l’instruction</label>
            <input type="text" id="agentai-ins-title" maxlength="120" placeholder="Ex. Ton de réponse, Escalade humaine…" />
          </div>
          <div>
            <label for="agentai-ins-pick">Instructions enregistrées</label>
            <select id="agentai-ins-pick"><option value="">— Aucune encore —</option></select>
          </div>
          <div class="full">
            <label for="agentai-ins-body">Texte de l’instruction</label>
            <textarea id="agentai-ins-body" maxlength="12000" placeholder="Collez ici ce que Keyna doit respecter…"></textarea>
          </div>
        </div>
        <div class="aa-actions">
          <button type="button" class="btn-save" id="agentai-ins-add"><i class="fa-solid fa-plus"></i> Ajouter</button>
          <button type="button" class="btn-fb" id="agentai-ins-del" hidden><i class="fa-solid fa-trash"></i> Retirer de la liste</button>
        </div>
      </div>
    </div>

    <div class="agentai-block" data-tone="teal" data-collapsed="1">
      <button type="button" class="agentai-block-toggle" aria-expanded="false">
        <span class="agentai-sec"><span class="agentai-n">2</span> Base de reconnaissance</span>
        <i class="fa-solid fa-chevron-down agentai-chev"></i>
      </button>
      <div class="agentai-block-body">
        <p class="hint">Type + nom + contenu → Ajouter. Les fiches sont dans la liste déroulante.</p>
        <button type="button" class="aa-xfer<?= !empty($a['allow_call_transfer']) ? '' : ' is-off' ?>" id="agentai-allow-call-transfer" aria-pressed="<?= !empty($a['allow_call_transfer']) ? 'true' : 'false' ?>">
          <span class="aa-xfer-ico"><i class="fa-solid fa-phone-volume"></i></span>
          <span><strong>Transfert d’appel vers un agent</strong><em id="agentai-xfer-hint"><?= !empty($a['allow_call_transfer']) ? 'Activé — Keyna peut transférer l’appel à un conseiller.' : 'Désactivé.' ?></em></span>
          <span class="aa-xfer-pill" id="agentai-xfer-pill"><?= !empty($a['allow_call_transfer']) ? 'ON' : 'OFF' ?></span>
        </button>
        <div class="aa-grid">
          <div class="full">
            <label for="agentai-wa-channel-url">Lien d’invitation Canal WhatsApp</label>
            <input type="url" id="agentai-wa-channel-url" value="<?= htmlspecialchars((string) ($a['wa_channel_invite_url'] ?? '')) ?>" placeholder="https://www.whatsapp.com/channel/…" />
          </div>
          <div>
            <label for="agentai-agency-phone">Numéro à enregistrer (contacts clients)</label>
            <input type="text" id="agentai-agency-phone" value="<?= htmlspecialchars((string) ($a['agency_whatsapp_phone'] ?? '')) ?>" placeholder="+1 206 336 3900" />
          </div>
          <div>
            <label for="agentai-owner-wa">WhatsApp admin principal</label>
            <input type="text" id="agentai-owner-wa" value="<?= htmlspecialchars((string) ($a['owner_whatsapp_phone'] ?? '')) ?>" placeholder="+243 … / +1 …" />
          </div>
          <div class="full">
            <label for="agentai-wa-team-group">ID chat groupe WhatsApp équipe</label>
            <input type="text" id="agentai-wa-team-group" value="<?= htmlspecialchars((string) ($a['wa_team_group_chat_id'] ?? '')) ?>" placeholder="ID Unipile du groupe" />
          </div>
          <div>
            <label for="agentai-kb-category">Type d’information</label>
            <select id="agentai-kb-category">
              <?php foreach ($kbCats as $cid => $clab) { ?><option value="<?= htmlspecialchars($cid) ?>"><?= htmlspecialchars($clab) ?></option><?php } ?>
            </select>
          </div>
          <div>
            <label for="agentai-kb-title">Nom de la fiche</label>
            <input type="text" id="agentai-kb-title" maxlength="120" placeholder="Ex. Horaires Kinshasa…" />
          </div>
          <div class="full">
            <label for="agentai-kb-body">Informations à coller</label>
            <textarea id="agentai-kb-body" maxlength="20000" placeholder="Collez ici le texte que Keyna doit connaître…"></textarea>
          </div>
          <div class="full">
            <label for="agentai-kb-pick">Fiches enregistrées</label>
            <select id="agentai-kb-pick"><option value="">— Aucune fiche —</option></select>
          </div>
        </div>
        <div class="aa-actions">
          <button type="button" class="btn-save" id="agentai-kb-add"><i class="fa-solid fa-plus"></i> Ajouter</button>
          <button type="button" class="btn-fb" id="agentai-kb-del" hidden><i class="fa-solid fa-trash"></i> Retirer la fiche</button>
        </div>
      </div>
    </div>

    <div class="agentai-block" data-tone="violet" data-collapsed="1">
      <button type="button" class="agentai-block-toggle" aria-expanded="false">
        <span class="agentai-sec"><span class="agentai-n">3</span> Pages du site</span>
        <i class="fa-solid fa-chevron-down agentai-chev"></i>
      </button>
      <div class="agentai-block-body">
        <p class="hint">Choisissez une page, collez le contenu, enregistrez.</p>
        <p class="hint" id="agentai-pages-progress" style="font-weight:800;color:#0f172a"><?= (int) ($a['pages_stored'] ?? 0) ?> / <?= (int) ($a['pages_total'] ?? 0) ?> pages enregistrées</p>
        <div class="aa-grid">
          <div class="full">
            <label for="agentai-page-id">Page (liste déroulante)</label>
            <select id="agentai-page-id">
              <?php foreach ($aaPages as $pg) { ?><option value="<?= htmlspecialchars($pg['id']) ?>"><?= htmlspecialchars($pg['title']) ?></option><?php } ?>
            </select>
          </div>
          <div class="full">
            <label for="agentai-page-source">Code ou texte de la page</label>
            <textarea id="agentai-page-source" placeholder="Collez ici le code source (Ctrl+U) ou le texte visible…"></textarea>
          </div>
        </div>
        <div class="aa-actions">
          <button type="button" class="btn-save" id="agentai-page-save"><i class="fa-solid fa-floppy-disk"></i> Enregistrer cette page</button>
          <button type="button" class="btn-fb" id="agentai-page-clear"><i class="fa-solid fa-eraser"></i> Vider</button>
        </div>
      </div>
    </div>

    <div class="agentai-block" data-tone="amber" data-collapsed="1">
      <button type="button" class="agentai-block-toggle" aria-expanded="false">
        <span class="agentai-sec"><span class="agentai-n">4</span> Offres de l’agence<?= $nOff ? ' <em style="font-style:normal;font-weight:800;opacity:.75">(' . (int) $nOff . ' enregistrée' . ($nOff > 1 ? 's' : '') . ')</em>' : '' ?></span>
        <i class="fa-solid fa-chevron-down agentai-chev"></i>
      </button>
      <div class="agentai-block-body">
        <p class="hint">Créez le code promo (CP-XXX-XXX), ajoutez la photo, collez le <strong>lien pub</strong> (Facebook / Instagram…), puis les infos de l’offre. Quand un client envoie ce lien sur WhatsApp, Keyna reconnaît automatiquement l’offre.</p>
        <p class="aa-off-found" id="agentai-off-found"><?= (int) $nOff ?> offre<?= $nOff > 1 ? 's' : '' ?> trouvée<?= $nOff > 1 ? 's' : '' ?> dans agent-ai.json.</p>
        <div class="aa-offer-pick">
          <label for="agentai-off-pick" style="display:block;font-size:.76rem;font-weight:800;color:#0b3d6e;margin:0 0 .28rem">Offres enregistrées</label>
          <select id="agentai-off-pick"><option value="">— Aucune offre —</option></select>
        </div>
        <div class="pf-offer-card" id="agentai-off-card">
          <img class="pf-offer-thumb is-empty" id="agentai-off-thumb" alt="" />
          <div class="pf-offer-fields">
            <label for="agentai-off-code">Code promo</label>
            <div class="pf-offer-code">
              <input type="text" id="agentai-off-code" maxlength="24" placeholder="CP-XXX-XXX" autocomplete="off" />
              <button type="button" id="agentai-off-gen">Générer</button>
            </div>
            <label for="agentai-off-file" style="margin-top:.7rem">Photo du code</label>
            <input type="file" class="pf-offer-file" id="agentai-off-file" accept="image/jpeg,image/png,image/webp,image/gif" />
            <input type="hidden" id="agentai-off-image" value="" />
            <input type="hidden" id="agentai-off-image-file" value="" />
            <label for="agentai-off-pubs" style="margin-top:.7rem">Lien pub (Facebook, Instagram, TikTok… — une URL par ligne)</label>
            <textarea id="agentai-off-pubs" rows="3" placeholder="Collez le lien EXACT de la pub…"></textarea>
            <label for="agentai-off-body" style="margin-top:.7rem">Informations de l’offre (jusqu’à 10 000 caractères)</label>
            <textarea id="agentai-off-body" rows="8" maxlength="10000" placeholder="Titre de l’offre sur la 1re ligne, puis le détail…"></textarea>
            <p class="aa-count" id="agentai-off-count">0 / 10 000 caractères</p>
          </div>
        </div>
        <div class="aa-off-actions">
          <button type="button" class="btn-save" id="agentai-off-save"><i class="fa-solid fa-floppy-disk"></i> Enregistrer l’offre</button>
          <button type="button" class="btn-off-add" id="agentai-off-add"><i class="fa-solid fa-plus"></i> Ajouter une offre</button>
          <button type="button" class="btn-fb" id="agentai-off-del" hidden><i class="fa-solid fa-trash"></i> Retirer</button>
        </div>
      </div>
    </div>

    <div class="agentai-block" data-tone="rose" data-collapsed="1">
      <button type="button" class="agentai-block-toggle" aria-expanded="false">
        <span class="agentai-sec"><span class="agentai-n">5</span> Services de l’agence</span>
        <i class="fa-solid fa-chevron-down agentai-chev"></i>
      </button>
      <div class="agentai-block-body">
        <p class="hint">Visa, passeport, bourse, NIF… Keyna s’en sert pour orienter le client.</p>
        <div class="aa-grid">
          <div class="full">
            <label for="agentai-svc-title">Nom du service</label>
            <input type="text" id="agentai-svc-title" maxlength="160" placeholder="Ex. Passeport Premium" />
          </div>
          <div class="full">
            <label for="agentai-svc-body">Description</label>
            <textarea id="agentai-svc-body" placeholder="Ce que le service comprend…"></textarea>
          </div>
          <div class="full">
            <label for="agentai-svc-pick">Services enregistrés</label>
            <select id="agentai-svc-pick"><option value="">— Aucun service —</option></select>
          </div>
        </div>
        <div class="aa-actions">
          <button type="button" class="btn-save" id="agentai-svc-add"><i class="fa-solid fa-plus"></i> Ajouter</button>
          <button type="button" class="btn-fb" id="agentai-svc-del" hidden><i class="fa-solid fa-trash"></i> Retirer</button>
        </div>
      </div>
    </div>

    <div class="agentai-block" data-tone="cyan" data-collapsed="1">
      <button type="button" class="agentai-block-toggle" aria-expanded="false">
        <span class="agentai-sec"><span class="agentai-n">6</span> Voix OpenAI (appels &amp; lecture)</span>
        <i class="fa-solid fa-chevron-down agentai-chev"></i>
      </button>
      <div class="agentai-block-body">
        <p class="hint">Voix utilisée pour les appels et la lecture à voix haute. La clé se configure dans API → OpenAI.</p>
        <div class="aa-grid">
          <div>
            <label for="agentai-tts-voice">Voix</label>
            <select id="agentai-tts-voice">
              <?php
                $voices = array('oa:nova' => 'Nova', 'oa:alloy' => 'Alloy', 'oa:shimmer' => 'Shimmer', 'oa:coral' => 'Coral', 'oa:sage' => 'Sage', 'oa:verse' => 'Verse');
                $curV = (string) ($a['tts_voice'] ?? 'oa:nova');
                foreach ($voices as $vid => $vlab) {
                    echo '<option value="' . htmlspecialchars($vid) . '"' . ($curV === $vid ? ' selected' : '') . '>' . htmlspecialchars($vlab) . '</option>';
                }
              ?>
            </select>
          </div>
          <div>
            <label for="agentai-tts-model">Modèle</label>
            <select id="agentai-tts-model">
              <?php
                $models = array('tts-1' => 'tts-1', 'tts-1-hd' => 'tts-1-hd', 'gpt-4o-mini-tts' => 'gpt-4o-mini-tts');
                $curM = (string) ($a['tts_model'] ?? 'tts-1');
                foreach ($models as $mid => $mlab) {
                    echo '<option value="' . htmlspecialchars($mid) . '"' . ($curM === $mid ? ' selected' : '') . '>' . htmlspecialchars($mlab) . '</option>';
                }
              ?>
            </select>
          </div>
          <div class="full">
            <label for="agentai-tts-ins">Consignes de voix</label>
            <textarea id="agentai-tts-ins" placeholder="Parle en français, voix de femme adulte, ton chaleureux…"><?= htmlspecialchars((string) ($a['tts_instructions'] ?? '')) ?></textarea>
          </div>
        </div>
      </div>
    </div>

    <div class="aa-actions" style="margin-top:.85rem">
      <button type="button" class="btn-save" id="agentai-save-all"><i class="fa-solid fa-floppy-disk"></i> Enregistrer tout</button>
    </div>
  </div>
  <script>
  (function () {
    var BOOT = <?= json_encode($a, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?: '{}' ?>;
    function el(id) { return document.getElementById(id); }
    function openVeil() {
      var veil = el('fb-toast-veil');
      var box = el('fb-toast');
      if (!veil || !box) return null;
      veil.hidden = false;
      veil.removeAttribute('hidden');
      veil.classList.add('is-on');
      return box;
    }
    function showLoading() {
      if (window.__pfApiFlashT) { clearTimeout(window.__pfApiFlashT); window.__pfApiFlashT = 0; }
      var box = openVeil();
      if (!box) return;
      box.className = 'fb-toast is-load';
      box.innerHTML = '<div class="pf-api-spin"></div><div class="pf-api-toast-title">Enregistrement…</div><p class="pf-api-toast-txt">Veuillez patienter</p><div class="pf-api-bar"><i></i></div>';
    }
    function flash(msg, ok) {
      var veil = el('fb-toast-veil');
      var box = el('fb-toast');
      if (!veil || !box) return;
      if (window.__pfApiFlashT) { clearTimeout(window.__pfApiFlashT); window.__pfApiFlashT = 0; }
      if (!msg) { veil.classList.remove('is-on'); veil.hidden = true; box.innerHTML = ''; return; }
      box = openVeil();
      if (!box) return;
      box.className = 'fb-toast ' + (ok === false ? 'err' : 'ok');
      box.innerHTML = '<div class="pf-api-toast-ico"><i class="fa-solid ' + (ok === false ? 'fa-circle-xmark' : 'fa-circle-check') + '"></i></div>'
        + '<div class="pf-api-toast-title"></div><p class="pf-api-toast-txt"></p>';
      box.querySelector('.pf-api-toast-title').textContent = ok === false ? 'Échec' : 'Enregistré avec succès';
      box.querySelector('.pf-api-toast-txt').textContent = msg;
    }
    var veil = el('fb-toast-veil');
    if (veil) veil.addEventListener('click', function (e) { if (e.target === veil) flash('', true); });
    function post(extra) {
      var fd = new FormData();
      fd.append('ajax', 'agentai_save');
      Object.keys(extra || {}).forEach(function (k) {
        var v = extra[k];
        fd.append(k, typeof v === 'string' ? v : JSON.stringify(v));
      });
      return fetch('integrations.php?p=agentai', { method: 'POST', body: fd, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.text(); })
        .then(function (t) {
          try { return JSON.parse(t); }
          catch (e) { throw new Error('json'); }
        });
    }
    document.querySelectorAll('.agentai-block-toggle').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var block = btn.closest('.agentai-block');
        if (!block) return;
        var closed = block.getAttribute('data-collapsed') !== '1';
        block.setAttribute('data-collapsed', closed ? '1' : '0');
        btn.setAttribute('aria-expanded', closed ? 'false' : 'true');
      });
    });
    var ins = Array.isArray(BOOT.instruction_entries) ? BOOT.instruction_entries.slice() : [];
    var kb = Array.isArray(BOOT.knowledge_entries) ? BOOT.knowledge_entries.slice() : [];
    var offers = Array.isArray(BOOT.offers) ? BOOT.offers.slice() : [];
    var services = Array.isArray(BOOT.services) ? BOOT.services.slice() : [];
    var pages = BOOT.pages_manual && typeof BOOT.pages_manual === 'object' ? BOOT.pages_manual : {};
    function fillSelect(sel, list, emptyLabel, labelFn) {
      if (!sel) return;
      var cur = sel.value;
      sel.innerHTML = '<option value="">' + emptyLabel + '</option>' + list.map(function (row, i) {
        var id = String(row.id || i);
        return '<option value="' + id.replace(/"/g, '') + '">' + String(labelFn(row, i)).replace(/</g, '') + '</option>';
      }).join('');
      if (cur) sel.value = cur;
    }
    function offerTitle(r) {
      var code = String((r && (r.promo_code || r.newsletter_code)) || '').trim();
      var t = String((r && (r.text || r.body || r.title || r.name)) || '').trim();
      var first = t.split(/\n/)[0] || '';
      if (code && first) return code + ' — ' + first;
      return code || first || 'Offre';
    }
    function absMedia(url) {
      url = String(url || '').trim();
      if (!url) return '';
      if (url.indexOf('http') === 0) return url;
      return 'https://paisiblefly.com' + (url.charAt(0) === '/' ? url : '/' + url);
    }
    function countOff() {
      var t = (el('agentai-off-body') && el('agentai-off-body').value) || '';
      var n = t.length;
      if (el('agentai-off-count')) el('agentai-off-count').textContent = n.toLocaleString('fr-FR') + ' / 10 000 caractères';
    }
    function setThumb(url) {
      var img = el('agentai-off-thumb');
      if (!img) return;
      url = absMedia(url);
      if (!url) {
        img.removeAttribute('src');
        img.classList.add('is-empty');
        return;
      }
      img.src = url;
      img.classList.remove('is-empty');
    }
    function fillOffer(r) {
      el('agentai-off-del').hidden = !r;
      var code = r ? String(r.promo_code || r.newsletter_code || '').trim() : '';
      var pubs = r ? (Array.isArray(r.pub_urls) ? r.pub_urls.join('\n') : String(r.url_pub || r.pub_urls || '')) : '';
      var text = r ? String(r.text || ((r.title || '') + (r.body ? ('\n' + r.body) : ''))).trim() : '';
      var img = r ? String(r.promo_image_url || r.newsletter_image_url || r.image_url || '').trim() : '';
      if (el('agentai-off-code')) el('agentai-off-code').value = code;
      if (el('agentai-off-pubs')) el('agentai-off-pubs').value = pubs;
      if (el('agentai-off-body')) el('agentai-off-body').value = text;
      if (el('agentai-off-image')) el('agentai-off-image').value = img;
      if (el('agentai-off-image-file')) el('agentai-off-image-file').value = r ? String(r.image || '') : '';
      setThumb(img);
      countOff();
    }
    function collectOffer(id) {
      var pubs = String((el('agentai-off-pubs') && el('agentai-off-pubs').value) || '').trim();
      var img = String((el('agentai-off-image') && el('agentai-off-image').value) || '').trim();
      var file = String((el('agentai-off-image-file') && el('agentai-off-image-file').value) || '').trim();
      var code = String((el('agentai-off-code') && el('agentai-off-code').value) || '').trim().toUpperCase();
      return {
        id: id || uid('off_'),
        text: String((el('agentai-off-body') && el('agentai-off-body').value) || '').trim(),
        promo_code: code,
        newsletter_code: code,
        pub_urls: pubs,
        url_pub: pubs,
        promo_image_url: img,
        newsletter_image_url: img,
        image_url: img,
        image: file,
        agent: 'pub'
      };
    }
    function offerTime(r) {
      var t = Date.parse((r && (r.updated_at || r.created_at)) || '');
      return isNaN(t) ? 0 : t;
    }
    function sortOffersNewestFirst() {
      var decorated = offers.map(function (r, i) { return { r: r, i: i, t: offerTime(r) }; });
      var any = decorated.some(function (d) { return d.t > 0; });
      if (!any) decorated.reverse();
      else decorated.sort(function (a, b) {
        if (a.t !== b.t) return b.t - a.t;
        return a.i - b.i;
      });
      var base = Date.now() - (decorated.length * 1000);
      offers.length = 0;
      decorated.forEach(function (d, pos) {
        if (!offerTime(d.r)) d.r.updated_at = new Date(base + ((decorated.length - pos) * 1000)).toISOString();
        offers.push(d.r);
      });
    }
    function blankOfferForm() {
      if (el('agentai-off-pick')) el('agentai-off-pick').value = '';
      fillOffer(null);
      if (el('agentai-off-file')) el('agentai-off-file').value = '';
    }
    function stampOffer(row, previous) {
      var now = new Date().toISOString();
      row.updated_at = now;
      row.created_at = (previous && (previous.created_at || previous.updated_at)) || row.created_at || now;
      return row;
    }
    function refreshLists() {
      sortOffersNewestFirst();
      fillSelect(el('agentai-ins-pick'), ins, '— Aucune encore —', function (r) { return r.title || 'Instruction'; });
      fillSelect(el('agentai-kb-pick'), kb, '— Aucune fiche —', function (r) { return (r.title || 'Fiche') + (r.category ? ' · ' + r.category : ''); });
      fillSelect(el('agentai-off-pick'), offers, '— Aucune offre —', offerTitle);
      if (el('agentai-off-found')) el('agentai-off-found').textContent = offers.length + ' offre' + (offers.length > 1 ? 's' : '') + ' trouvée' + (offers.length > 1 ? 's' : '') + ' dans agent-ai.json.';
      var head = document.querySelector('.agentai-block[data-tone=amber] .agentai-sec');
      if (head) {
        var nHtml = '<span class="agentai-n">4</span> Offres de l’agence';
        if (offers.length) nHtml += ' <em style="font-style:normal;font-weight:800;opacity:.75">(' + offers.length + ' enregistrée' + (offers.length > 1 ? 's' : '') + ')</em>';
        head.innerHTML = nHtml;
      }
      fillSelect(el('agentai-svc-pick'), services, '— Aucun service —', function (r) { return r.title || r.name || 'Service'; });
      var n = 0; Object.keys(pages).forEach(function (k) { if (String(pages[k] || '').trim()) n++; });
      if (el('agentai-pages-progress')) el('agentai-pages-progress').textContent = n + ' / <?= (int) count($aaPages) ?> pages enregistrées';
    }
    refreshLists();
    function uid(prefix) { return prefix + Math.random().toString(16).slice(2, 10); }
    function bindPick(selId, list, fill) {
      var sel = el(selId);
      if (!sel) return;
      sel.addEventListener('change', function () {
        var id = sel.value;
        var row = list.filter(function (r) { return String(r.id) === id; })[0];
        fill(row || null);
      });
    }
    bindPick('agentai-ins-pick', ins, function (r) {
      el('agentai-ins-del').hidden = !r;
      if (!r) return;
      el('agentai-ins-title').value = r.title || '';
      el('agentai-ins-body').value = r.body || '';
    });
    bindPick('agentai-kb-pick', kb, function (r) {
      el('agentai-kb-del').hidden = !r;
      if (!r) return;
      el('agentai-kb-title').value = r.title || '';
      el('agentai-kb-body').value = r.body || '';
      if (r.category && el('agentai-kb-category')) el('agentai-kb-category').value = r.category;
    });
    bindPick('agentai-off-pick', offers, fillOffer);
    bindPick('agentai-svc-pick', services, function (r) {
      el('agentai-svc-del').hidden = !r;
      if (!r) return;
      el('agentai-svc-title').value = r.title || r.name || '';
      el('agentai-svc-body').value = r.body || r.description || '';
    });
    function addOrUpdate(list, selId, row) {
      var id = (el(selId) && el(selId).value) || '';
      var idx = -1;
      list.forEach(function (r, i) { if (String(r.id) === id) idx = i; });
      if (idx >= 0) list[idx] = Object.assign({}, list[idx], row, { id: list[idx].id });
      else { if (!row.id) row.id = uid('x_'); list.push(row); }
      refreshLists();
    }
    function removeSel(list, selId) {
      var id = el(selId) && el(selId).value;
      var next = list.filter(function (r) { return String(r.id) !== id; });
      list.length = 0; next.forEach(function (r) { list.push(r); });
      refreshLists();
    }
    el('agentai-ins-add').addEventListener('click', function () {
      var title = (el('agentai-ins-title').value || '').trim();
      var body = (el('agentai-ins-body').value || '').trim();
      if (!title && !body) return;
      addOrUpdate(ins, 'agentai-ins-pick', { title: title || 'Instruction', body: body, created_at: new Date().toISOString() });
    });
    el('agentai-ins-del').addEventListener('click', function () { removeSel(ins, 'agentai-ins-pick'); el('agentai-ins-del').hidden = true; });
    el('agentai-kb-add').addEventListener('click', function () {
      var title = (el('agentai-kb-title').value || '').trim();
      var body = (el('agentai-kb-body').value || '').trim();
      if (!title && !body) return;
      addOrUpdate(kb, 'agentai-kb-pick', { title: title || 'Fiche', body: body, category: el('agentai-kb-category').value, created_at: new Date().toISOString() });
    });
    el('agentai-kb-del').addEventListener('click', function () { removeSel(kb, 'agentai-kb-pick'); el('agentai-kb-del').hidden = true; });
    var busy = false;
    function setSaving(on) {
      ['agentai-off-save', 'agentai-off-del', 'agentai-save-all'].forEach(function (id) {
        var b = el(id);
        if (!b) return;
        b.disabled = !!on;
        b.classList.toggle('is-busy', !!on);
      });
    }
    function persistAll(msg) {
      if (busy) return Promise.resolve();
      busy = true;
      showLoading();
      setSaving(true);
      return post({
        enabled: (el('agentai-enabled') && el('agentai-enabled').checked) ? '1' : '0',
        enabled_set: '1',
        welcome_message: el('agentai-welcome').value || '',
        instruction_entries_json: JSON.stringify(ins),
        knowledge_entries_json: JSON.stringify(kb),
        offers_json: JSON.stringify(offers),
        services_json: JSON.stringify(services),
        pages_manual_json: JSON.stringify(pages),
        tts_voice: el('agentai-tts-voice').value || 'oa:nova',
        tts_model: el('agentai-tts-model').value || 'tts-1',
        tts_instructions: el('agentai-tts-ins').value || '',
        wa_channel_invite_url: el('agentai-wa-channel-url').value || '',
        agency_whatsapp_phone: el('agentai-agency-phone').value || '',
        owner_whatsapp_phone: el('agentai-owner-wa').value || '',
        wa_team_group_chat_id: el('agentai-wa-team-group').value || '',
        allow_call_transfer: (xfer && xfer.getAttribute('aria-pressed') === 'true') ? '1' : '0'
      }).then(function (j) {
        var ok = !!(j && j.success !== false);
        flash((j && j.message) || msg || (ok ? 'Offre enregistrée.' : 'Enregistrement impossible.'), ok);
        return j;
      }).catch(function () {
        flash('Erreur réseau. Réessayez.', false);
      }).then(function (j) {
        busy = false;
        setSaving(false);
        return j;
      });
    }
    if (el('agentai-off-body')) el('agentai-off-body').addEventListener('input', countOff);
    if (el('agentai-off-gen')) el('agentai-off-gen').addEventListener('click', function () {
      var a = Math.floor(Math.random() * 1000), b = Math.floor(Math.random() * 1000);
      el('agentai-off-code').value = 'CP-' + String(a).padStart(3, '0') + '-' + String(b).padStart(3, '0');
    });
    if (el('agentai-off-file')) el('agentai-off-file').addEventListener('change', function () {
      var f = el('agentai-off-file').files && el('agentai-off-file').files[0];
      if (!f) return;
      var fd = new FormData();
      fd.append('ajax', 'agentai_offer_image');
      fd.append('image', f);
      fetch('integrations.php?p=agentai', { method: 'POST', body: fd, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j || !j.success || !j.url) { flash((j && j.message) || 'Photo non enregistrée.', false); return; }
          el('agentai-off-image').value = j.url;
          if (j.file) el('agentai-off-image-file').value = j.file;
          setThumb(j.url);
          flash('Photo enregistrée.', true);
        }).catch(function () { flash('Erreur réseau.', false); });
    });
    var saveOfferBtn = el('agentai-off-save');
    if (saveOfferBtn) saveOfferBtn.addEventListener('click', function () {
      try {
        var id = (el('agentai-off-pick') && el('agentai-off-pick').value) || '';
        var previous = offers.filter(function (r) { return String(r.id) === String(id); })[0] || null;
        var row = stampOffer(collectOffer(id), previous);
        if (!row.text && !row.promo_code) { flash('Ajoutez le code ou les informations de l’offre.', false); return; }
        addOrUpdate(offers, 'agentai-off-pick', row);
        blankOfferForm();
        persistAll('Offre enregistrée.');
      } catch (err) {
        flash('Enregistrement impossible.', false);
      }
    });
    el('agentai-off-add').addEventListener('click', function () {
      if (el('agentai-off-pick')) el('agentai-off-pick').value = '';
      fillOffer(null);
      var a = Math.floor(Math.random() * 1000), b = Math.floor(Math.random() * 1000);
      if (el('agentai-off-code')) el('agentai-off-code').value = 'CP-' + String(a).padStart(3, '0') + '-' + String(b).padStart(3, '0');
      if (el('agentai-off-file')) el('agentai-off-file').value = '';
    });
    el('agentai-off-del').addEventListener('click', function () {
      removeSel(offers, 'agentai-off-pick');
      fillOffer(null);
      persistAll('Offre retirée.');
    });
    blankOfferForm();
    el('agentai-svc-add').addEventListener('click', function () {
      var title = (el('agentai-svc-title').value || '').trim();
      if (!title) return;
      addOrUpdate(services, 'agentai-svc-pick', { title: title, body: el('agentai-svc-body').value });
    });
    el('agentai-svc-del').addEventListener('click', function () { removeSel(services, 'agentai-svc-pick'); el('agentai-svc-del').hidden = true; });
    if (el('agentai-page-id')) {
      el('agentai-page-id').addEventListener('change', function () {
        el('agentai-page-source').value = pages[el('agentai-page-id').value] || '';
      });
      el('agentai-page-source').value = pages[el('agentai-page-id').value] || '';
    }
    el('agentai-page-save').addEventListener('click', function () {
      var id = el('agentai-page-id').value;
      pages[id] = el('agentai-page-source').value || '';
      refreshLists();
      flash('Page enregistrée dans la liste. Cliquez Enregistrer tout pour la garder.', true);
    });
    el('agentai-page-clear').addEventListener('click', function () { el('agentai-page-source').value = ''; });
    var xfer = el('agentai-allow-call-transfer');
    if (xfer) xfer.addEventListener('click', function () {
      var on = xfer.getAttribute('aria-pressed') !== 'true';
      xfer.setAttribute('aria-pressed', on ? 'true' : 'false');
      xfer.classList.toggle('is-off', !on);
      el('agentai-xfer-pill').textContent = on ? 'ON' : 'OFF';
      el('agentai-xfer-hint').textContent = on ? 'Activé — Keyna peut transférer l’appel à un conseiller.' : 'Désactivé.';
    });
    function syncToggle() {
      var on = !!(el('agentai-enabled') && el('agentai-enabled').checked);
      var row = el('agentai-toggle-row');
      if (row) { row.classList.toggle('is-on', on); row.classList.toggle('is-off', !on); }
      if (el('agentai-status-hint')) el('agentai-status-hint').textContent = on ? (BOOT.llm_ready ? 'Actif — prêt à répondre.' : 'Activé mais clé OpenAI manquante.') : 'Inactif — renseignez les informations puis activez.';
    }
    if (el('agentai-enabled')) el('agentai-enabled').addEventListener('change', syncToggle);
    el('agentai-save-all').addEventListener('click', function () {
      var id = (el('agentai-off-pick') && el('agentai-off-pick').value) || '';
      var previous = offers.filter(function (r) { return String(r.id) === String(id); })[0] || null;
      var row = stampOffer(collectOffer(id), previous);
      if (row.text || row.promo_code) {
        addOrUpdate(offers, 'agentai-off-pick', row);
        if (el('agentai-off-pick')) el('agentai-off-pick').value = row.id;
        fillOffer(offers.filter(function (r) { return String(r.id) === String(row.id); })[0] || row);
      }
      persistAll('Agent AI enregistré.');
    });
  })();
  </script>
<?php
}
?>
</div>
<?php require __DIR__ . '/layout/footer.php';
