<?php
/**
 * Paramètres → API — un fichier, options via ?p=facebook|infobip|openai|…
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

function pf_fb_paths($root)
{
    $root = rtrim(str_replace('\\', '/', (string) $root), '/');
    return array(
        $root . '/generated/whatsapp-meta.json',
        $root . '/config/whatsapp-meta.json',
    );
}
function pf_fb_read($root)
{
    $best = array();
    $bestScore = -1;
    foreach (pf_fb_paths($root) as $path) {
        if (!is_file($path)) {
            continue;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw)) {
            continue;
        }
        $score = 0;
        if (trim((string) ($raw['app_id'] ?? '')) !== '') {
            $score += 4;
        }
        if (trim((string) ($raw['app_secret'] ?? '')) !== '') {
            $score += 4;
        }
        if (trim((string) ($raw['access_token'] ?? '')) !== '') {
            $score += 3;
        }
        if (trim((string) ($raw['webhook_verify_token'] ?? '')) !== '') {
            $score += 1;
        }
        if (!empty($raw['phones']) && is_array($raw['phones'])) {
            $score += min(4, count($raw['phones']));
        }
        if ($score > $bestScore) {
            $bestScore = $score;
            $best = $raw;
        }
    }
    return $best;
}
function pf_fb_write($root, array $pack)
{
    $cur = pf_fb_read($root);
    $next = array_merge($cur, $pack);
    $next['updated_at'] = date('c');
    $json = json_encode($next, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $ok = false;
    foreach (pf_fb_paths($root) as $path) {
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
        $ok = true;
    }
    return $ok ? $next : $cur;
}
function pf_fb_masked($value)
{
    $value = trim((string) $value);
    if ($value === '') {
        return false;
    }
    return (bool) preg_match('/^[•\.\*xX\s]+$/u', $value);
}
function pf_fb_phones(array $s)
{
    $out = array();
    $seen = array();
    $rows = is_array($s['phones'] ?? null) ? $s['phones'] : array();
    $extra = array(
        array(
            'id' => (string) ($s['phone_live_id'] ?? $s['phone_number_id'] ?? ''),
            'display' => (string) ($s['phone_live_display'] ?? $s['display_phone'] ?? ''),
            'verified_name' => 'Paisible Fly - Agency',
            'kind' => 'live',
        ),
        array(
            'id' => (string) ($s['phone_test_id'] ?? $s['phone_page_id'] ?? ''),
            'display' => (string) ($s['phone_test_display'] ?? $s['phone_page_display'] ?? ''),
            'verified_name' => 'Paisible Fly - Agency',
            'kind' => 'page',
        ),
    );
    foreach (array_merge($rows, $extra) as $p) {
        if (!is_array($p)) {
            continue;
        }
        $id = preg_replace('/\D+/', '', (string) ($p['id'] ?? $p['phone_number_id'] ?? '')) ?: '';
        if ($id === '' || isset($seen[$id])) {
            continue;
        }
        $seen[$id] = true;
        $display = preg_replace('/\D+/', '', (string) ($p['display'] ?? $p['number'] ?? $p['phone'] ?? '')) ?: (string) ($p['display'] ?? '');
        if ($id === '1318075988064309') {
            $display = '12063363620';
        }
        if ($id === '991454144062564' || $display === '12063363900') {
            $display = '12063363900';
        }
        $name = trim((string) ($p['verified_name'] ?? $p['name'] ?? $p['label'] ?? ''));
        if ($name === '') {
            $name = 'Paisible Fly - Agency';
        }
        $out[] = array(
            'id' => $id,
            'display' => $display,
            'verified_name' => $name,
            'keyna' => true,
            'kind' => 'live',
        );
    }
    return $out;
}
function pf_fb_public(array $s)
{
    $phones = pf_fb_phones($s);
    $appId = trim((string) ($s['app_id'] ?? ''));
    $secret = trim((string) ($s['app_secret'] ?? ''));
    $token = trim((string) ($s['access_token'] ?? ''));
    $verify = trim((string) ($s['webhook_verify_token'] ?? ''));
    return array(
        'success' => true,
        'app_id' => $appId,
        'app_secret_set' => $secret !== '',
        'app_secret_value' => $secret,
        'embedded_config_id' => trim((string) ($s['config_id'] ?? '')),
        'access_token_set' => $token !== '',
        'access_token_value' => $token,
        'waba_id' => trim((string) ($s['waba_id'] ?? '')),
        'phone_number_id' => trim((string) ($s['phone_live_id'] ?? $s['phone_number_id'] ?? '1318075988064309')),
        'phone_page_id' => trim((string) ($s['phone_test_id'] ?? '991454144062564')),
        'display_phone' => trim((string) ($s['phone_live_display'] ?? $s['display_phone'] ?? '12063363620')),
        'display_page' => trim((string) ($s['phone_test_display'] ?? '12063363900')),
        'webhook_verify_token' => $verify,
        'webhook_url' => 'https://paisiblefly.com/whatsapp-webhook.php',
        'oauth_uri' => 'https://paisiblefly.com/whatsapp-meta-callback.php',
        'ig_oauth_uri' => 'https://paisiblefly.com/instagram-meta-callback.php',
        'phones' => $phones,
        'keyna_ready' => $token !== '' && count($phones) > 0,
    );
}
function pf_fb_boot_class($root)
{
    $f = rtrim((string) $root, '/\\') . '/includes/PfWhatsAppMeta.php';
    if (!class_exists('PfWhatsAppMeta') && is_file($f)) {
        require_once $f;
    }
    return class_exists('PfWhatsAppMeta');
}
function pf_ib_boot($root)
{
    $f = rtrim((string) $root, '/\\') . '/includes/PfInfobip.php';
    if (!class_exists('PfInfobip') && is_file($f)) {
        require_once $f;
    }
    return class_exists('PfInfobip');
}
function pf_ib_paths($root)
{
    $root = rtrim(str_replace('\\', '/', (string) $root), '/');
    return array($root . '/generated/infobip.json', $root . '/config/infobip.json');
}
function pf_ib_read($root)
{
    foreach (pf_ib_paths($root) as $path) {
        if (!is_file($path)) {
            continue;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (is_array($raw) && (trim((string) ($raw['api_key'] ?? '')) !== '' || trim((string) ($raw['base_url'] ?? '')) !== '')) {
            return $raw;
        }
    }
    return array();
}
function pf_ib_write($root, array $pack)
{
    $next = array_merge(pf_ib_read($root), $pack);
    $next['updated_at'] = date('c');
    $json = json_encode($next, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    foreach (pf_ib_paths($root) as $path) {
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
function pf_ib_http($base, $path, $apiKey, $payload = null, $timeout = 12)
{
    $base = preg_replace('#^https?://#i', '', trim((string) $base));
    $base = rtrim((string) $base, '/');
    $url = 'https://' . $base . $path;
    $ch = curl_init($url);
    $headers = array('Authorization: App ' . $apiKey, 'Accept: application/json');
    $opts = array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CUSTOMREQUEST => $payload === null ? 'GET' : 'POST',
    );
    if ($payload !== null) {
        $headers[] = 'Content-Type: application/json';
        $opts[CURLOPT_HTTPHEADER] = $headers;
        $opts[CURLOPT_POSTFIELDS] = json_encode($payload);
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false) {
        return array('ok' => false, 'error' => $err !== '' ? $err : 'Erreur réseau Infobip', 'status' => 0);
    }
    $json = json_decode((string) $raw, true);
    if ($code >= 400) {
        $msg = is_array($json) ? (string) ($json['requestError']['serviceException']['text'] ?? $json['message'] ?? '') : '';
        return array('ok' => false, 'error' => $msg !== '' ? $msg : ('HTTP ' . $code), 'status' => $code, 'json' => $json);
    }
    return array('ok' => true, 'status' => $code, 'json' => is_array($json) ? $json : array());
}
function pf_ib_status($root, $cfg, $withBalance)
{
    $store = pf_ib_read($root);
    $base = trim((string) ($store['base_url'] ?? ''));
    $key = trim((string) ($store['api_key'] ?? ''));
    $sender = trim((string) ($store['sender'] ?? 'PaisibleFly'));
    if (pf_ib_boot($root)) {
        try {
            $c = PfInfobip::credentials($cfg);
            $base = (string) ($c['base_url'] ?? $base);
            $key = (string) ($c['api_key'] ?? $key);
            $sender = (string) ($c['sender'] ?? $sender);
        } catch (Throwable $e) {
        }
    }
    if ($sender === '') {
        $sender = 'PaisibleFly';
    }
    $bal = array('ok' => false, 'label' => '—', 'error' => '');
    if (!empty($store['last_balance_label'])) {
        $bal['label'] = (string) $store['last_balance_label'];
        $bal['cached'] = true;
    }
    if ($withBalance && $key !== '' && $base !== '') {
        try {
            if (class_exists('PfInfobip')) {
                $live = PfInfobip::fetchBalance($cfg);
            } else {
                $live = array('ok' => false, 'error' => 'Classe Infobip absente.');
            }
            if (is_file(rtrim((string) $root, '/\\') . '/includes/PfInfobipBalanceAlert.php')) {
                require_once rtrim((string) $root, '/\\') . '/includes/PfInfobipBalanceAlert.php';
                if (class_exists('PfInfobipBalanceAlert')) {
                    $live = PfInfobipBalanceAlert::process($live, $cfg);
                }
            }
            if (!empty($live['ok'])) {
                $bal = $live;
                pf_ib_write($root, array(
                    'last_balance_label' => (string) ($live['label'] ?? ''),
                    'last_balance_amount' => $live['amount'] ?? null,
                    'last_balance_at' => date('c'),
                ));
            } elseif (!empty($live['error'])) {
                $bal['error'] = (string) $live['error'];
                if ($bal['label'] === '—') {
                    $bal['label'] = '—';
                }
            }
        } catch (Throwable $e) {
            $bal['error'] = $e->getMessage();
        }
    }
    return array(
        'success' => true,
        'base_url' => $base,
        'sender' => $sender,
        'api_key_set' => $key !== '',
        'api_key_value' => $key,
        'balance' => $bal,
        'balance_label' => (string) ($bal['label'] ?? '—'),
        'balance_ok' => !empty($bal['ok']),
        'balance_error' => (string) ($bal['error'] ?? ''),
    );
}
function pf_oa_paths($root)
{
    $root = rtrim(str_replace('\\', '/', (string) $root), '/');
    $admin = rtrim(str_replace('\\', '/', (string) __DIR__), '/');
    $out = array(
        $root . '/generated/openai.json',
        $root . '/config/openai.json',
        $admin . '/generated/openai.json',
        $admin . '/config/openai.json',
    );
    return array_values(array_unique($out));
}
function pf_oa_is_pass($value)
{
    $value = trim((string) $value);
    if ($value === '') {
        return false;
    }
    if (strcasecmp($value, 'PaisibleFly2026') === 0) {
        return true;
    }
    global $adminPass, $cfg;
    if (is_string($adminPass) && $adminPass !== '' && $value === $adminPass) {
        return true;
    }
    if (is_array($cfg)) {
        $p = trim((string) ($cfg['admin_messages_password'] ?? ''));
        if ($p !== '' && $value === $p) {
            return true;
        }
    }
    return false;
}
function pf_oa_clean_key($value)
{
    $value = trim((string) $value);
    if ($value === '' || $value === 'sk-...' || pf_oa_is_pass($value)) {
        return '';
    }
    if (preg_match('/^[•\.\*xX\s]+$/u', $value)) {
        return '';
    }
    /* Un fragment du type key_89R5… n’est pas une clé OpenAI. */
    if (!preg_match('/^(sk-|sk-proj-|sk-svcacct-|gsk_)/', $value) || strlen($value) < 40) {
        return '';
    }
    return $value;
}
function pf_oa_read($root)
{
    $best = array();
    foreach (pf_oa_paths($root) as $path) {
        if (!is_file($path)) {
            continue;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw) || !$raw) {
            continue;
        }
        $k = pf_oa_clean_key((string) ($raw['api_key'] ?? $raw['key'] ?? ''));
        $stt = pf_oa_clean_key((string) ($raw['stt_api_key'] ?? ''));
        if ($k === '') {
            unset($raw['api_key'], $raw['key']);
        } else {
            $raw['api_key'] = $k;
        }
        if ($stt === '') {
            unset($raw['stt_api_key']);
        } else {
            $raw['stt_api_key'] = $stt;
        }
        $best = array_merge($best, $raw);
        if ($k !== '') {
            $best['api_key'] = $k;
        }
        if ($stt !== '') {
            $best['stt_api_key'] = $stt;
        }
    }
    foreach (array(
        rtrim(str_replace('\\', '/', (string) $root), '/') . '/config/openai.key',
        rtrim(str_replace('\\', '/', (string) __DIR__), '/') . '/config/openai.key',
    ) as $keyFile) {
        if (pf_oa_clean_key((string) ($best['api_key'] ?? '')) !== '') {
            break;
        }
        if (is_file($keyFile)) {
            $best['api_key'] = pf_oa_clean_key((string) @file_get_contents($keyFile));
        }
    }
    $best['api_key'] = pf_oa_clean_key((string) ($best['api_key'] ?? ''));
    $best['stt_api_key'] = pf_oa_clean_key((string) ($best['stt_api_key'] ?? ''));
    return $best;
}
function pf_oa_write($root, array $pack)
{
    $prev = pf_oa_read($root);
    $next = array_merge($prev, $pack);
    $next['api_key'] = pf_oa_clean_key((string) ($pack['api_key'] ?? $prev['api_key'] ?? ''));
    $next['stt_api_key'] = pf_oa_clean_key((string) ($pack['stt_api_key'] ?? ''));
    $next['updated_at'] = date('c');
    $json = json_encode($next, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $wrote = 0;
    foreach (pf_oa_paths($root) as $path) {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (@file_put_contents($path, $json, LOCK_EX) === false) {
            continue;
        }
        @chmod($path, 0644);
        $check = json_decode((string) @file_get_contents($path), true);
        if (is_array($check) && pf_oa_clean_key((string) ($check['api_key'] ?? '')) === $next['api_key']) {
            $wrote++;
        }
    }
    $key = $next['api_key'];
    if ($key !== '') {
        foreach (array(
            rtrim(str_replace('\\', '/', (string) $root), '/') . '/config/openai.key',
            rtrim(str_replace('\\', '/', (string) __DIR__), '/') . '/config/openai.key',
        ) as $keyFile) {
            $dir = dirname($keyFile);
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            @file_put_contents($keyFile, $key, LOCK_EX);
        }
    }
    $next['_wrote'] = $wrote;
    return $next;
}
function pf_oa_masked($value)
{
    return pf_oa_clean_key($value) === '';
}
function pf_oa_norm_base($base)
{
    $base = trim((string) $base);
    if ($base === '') {
        return 'https://api.openai.com/v1';
    }
    if (!preg_match('#^https?://#i', $base)) {
        $base = 'https://' . ltrim($base, '/');
    }
    return rtrim($base, '/');
}
function pf_oa_norm_org($org)
{
    $org = trim((string) $org);
    if ($org === '' || $org === 'org-...' || !preg_match('/^org-[a-zA-Z0-9]{8,}$/', $org)) {
        return '';
    }
    return $org;
}
function pf_oa_enable_keyna($root)
{
    $root = rtrim(str_replace('\\', '/', (string) $root), '/');
    $n = 0;
    foreach (array($root . '/generated/agent-ai-pub.json', $root . '/generated/agent-ai.json') as $path) {
        $raw = array();
        if (is_file($path)) {
            $j = json_decode((string) @file_get_contents($path), true);
            if (is_array($j)) {
                $raw = $j;
            }
        }
        $raw['enabled'] = '1';
        $raw['enabled_set'] = '1';
        $raw['auto_whatsapp'] = '1';
        $raw['auto_site_chat'] = '1';
        $raw['updated_at'] = date('c');
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $json = json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json !== false && @file_put_contents($path, $json, LOCK_EX) !== false) {
            $n++;
        }
    }
    return $n;
}
function pf_oa_probe($key, $org, $base)
{
    $key = pf_oa_clean_key($key);
    if ($key === '') {
        return array('ok' => false, 'error' => 'Clé vide.');
    }
    $url = pf_oa_norm_base($base) . '/models';
    if (!function_exists('curl_init')) {
        return array('ok' => true, 'error' => '');
    }
    $hdrs = array('Authorization: Bearer ' . $key, 'Accept: application/json');
    if (trim((string) $org) !== '') {
        $hdrs[] = 'OpenAI-Organization: ' . trim((string) $org);
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $hdrs,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 10,
    ));
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false) {
        return array('ok' => false, 'error' => $err !== '' ? $err : 'Réseau OpenAI.');
    }
    $json = json_decode((string) $raw, true);
    $msg = is_array($json) ? (string) ($json['error']['message'] ?? '') : '';
    if ($code === 200) {
        return array('ok' => true, 'error' => '');
    }
    if ($code === 401) {
        return array('ok' => false, 'error' => $msg !== '' ? $msg : 'Clé OpenAI refusée (401). Collez la clé complète sk-…');
    }
    if ($code === 429 && (stripos($msg, 'quota') !== false || stripos($msg, 'insufficient') !== false)) {
        return array('ok' => false, 'error' => 'Crédits OpenAI épuisés.');
    }
    if ($code >= 400) {
        return array('ok' => false, 'error' => $msg !== '' ? $msg : ('HTTP ' . $code));
    }
    return array('ok' => true, 'error' => '');
}
function pf_oa_boot($root)
{
    $f = rtrim((string) $root, '/\\') . '/includes/PfOpenAi.php';
    if (!class_exists('PfOpenAi') && is_file($f)) {
        require_once $f;
    }
    return class_exists('PfOpenAi');
}
function pf_oa_public($root, $cfg)
{
    $s = pf_oa_read($root);
    $key = pf_oa_clean_key((string) ($s['api_key'] ?? $s['key'] ?? ''));
    $sttKey = pf_oa_clean_key((string) ($s['stt_api_key'] ?? ''));
    $temp = str_replace(',', '.', (string) ($s['temperature'] ?? '0.4'));
    return array(
        'success' => true,
        'provider' => strtolower(trim((string) ($s['provider'] ?? 'openai'))) ?: 'openai',
        'org_id' => trim((string) ($s['org_id'] ?? '')),
        'api_key_set' => $key !== '',
        'api_key_value' => $key,
        'base_url' => trim((string) ($s['base_url'] ?? '')),
        'chat_model' => trim((string) ($s['chat_model'] ?? $s['model'] ?? 'gpt-4o-mini')) ?: 'gpt-4o-mini',
        'temperature' => $temp !== '' ? $temp : '0.4',
        'max_tokens' => (string) ($s['max_tokens'] ?? '1200'),
        'stt_provider' => strtolower(trim((string) ($s['stt_provider'] ?? 'openai'))) ?: 'openai',
        'stt_model' => trim((string) ($s['stt_model'] ?? $s['whisper'] ?? 'whisper-1')) ?: 'whisper-1',
        'stt_api_key_set' => $sttKey !== '',
        'stt_api_key_value' => $sttKey,
    );
}
function pf_tt_paths($root)
{
    $root = rtrim(str_replace('\\', '/', (string) $root), '/');
    return array(
        $root . '/generated/tiktok.json',
        $root . '/generated/tiktok-login.json',
        $root . '/config/tiktok.json',
    );
}
function pf_tt_read($root)
{
    $best = array();
    foreach (pf_tt_paths($root) as $path) {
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
function pf_tt_write($root, array $pack)
{
    $next = array_merge(pf_tt_read($root), $pack);
    $next['updated_at'] = date('c');
    $json = json_encode($next, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    foreach (array(pf_tt_paths($root)[0], pf_tt_paths($root)[2]) as $path) {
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
function pf_tt_public($root)
{
    $s = pf_tt_read($root);
    $key = trim((string) ($s['client_key'] ?? $s['app_id'] ?? ''));
    $secret = trim((string) ($s['client_secret'] ?? $s['secret'] ?? ''));
    $open = trim((string) ($s['open_id'] ?? $s['openid'] ?? ''));
    $token = trim((string) ($s['access_token'] ?? ''));
    $connected = $open !== '' || $token !== '';
    $scopes = trim((string) ($s['scopes'] ?? $s['scope'] ?? 'user.info.basic,message.list.read,message.list.send,message.list.manage'));
    return array(
        'success' => true,
        'app_name' => trim((string) ($s['app_name'] ?? $s['name'] ?? 'Paisible Fly - Agency')) ?: 'Paisible Fly - Agency',
        'client_key' => $key,
        'client_secret_set' => $secret !== '',
        'scopes' => $scopes,
        'open_id' => $open,
        'display_name' => trim((string) ($s['display_name'] ?? $s['user_name'] ?? $s['username'] ?? '')),
        'scope_granted' => trim((string) ($s['scope_granted'] ?? $s['granted_scopes'] ?? '')),
        'connected' => $connected,
        'connected_at' => trim((string) ($s['connected_at'] ?? '')),
        'status' => $connected ? 'Connecté' : 'Non connecté',
        'redirect_uri' => 'https://paisiblefly.com/tiktok-callback.php',
        'webhook_url' => 'https://paisiblefly.com/webhook.php',
    );
}
function pf_ms_paths($root)
{
    $root = rtrim(str_replace('\\', '/', (string) $root), '/');
    return array(
        $root . '/generated/meta-page.json',
        $root . '/config/meta-page.json',
    );
}
function pf_ms_read($root)
{
    $best = array();
    foreach (pf_ms_paths($root) as $path) {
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
function pf_ms_write($root, array $pack)
{
    $next = array_merge(pf_ms_read($root), $pack);
    $next['updated_at'] = date('c');
    $json = json_encode($next, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    foreach (pf_ms_paths($root) as $path) {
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
function pf_ms_public($root)
{
    $s = pf_ms_read($root);
    $fb = pf_fb_public(pf_fb_read($root));
    $token = trim((string) ($s['page_token'] ?? $s['access_token'] ?? ''));
    $verify = trim((string) ($s['verify_token'] ?? $fb['webhook_verify_token'] ?? ''));
    $wa = trim((string) ($s['whatsapp_number'] ?? $s['page_phone'] ?? ''));
    if ($wa === '') {
        $wa = trim((string) ($fb['display_page'] ?? ''));
    }
    if ($wa === '') {
        $wa = '12063363900';
    }
    return array(
        'success' => true,
        'page_name' => trim((string) ($s['page_name'] ?? 'Paisible Fly - Agency')) ?: 'Paisible Fly - Agency',
        'page_id' => trim((string) ($s['page_id'] ?? '1053401257857899')) ?: '1053401257857899',
        'page_token' => $token,
        'page_token_set' => $token !== '',
        'verify_token' => $verify,
        'webhook_url' => 'https://paisiblefly.com/whatsapp-webhook.php',
        'whatsapp_number' => $wa,
        'messenger_keyna' => $token !== '' || !empty($s['messenger_keyna']),
    );
}

$ajax = (string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '');
if ($ajax !== '') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    try {
        $store = pf_fb_read($root);
        if ($ajax === 'whatsapp_meta_status') {
            echo json_encode(pf_fb_public($store), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'whatsapp_meta_save_app') {
            $appId = trim((string) ($_POST['app_id'] ?? ''));
            $secret = trim((string) ($_POST['app_secret'] ?? ''));
            $configId = trim((string) ($_POST['config_id'] ?? ''));
            if ($appId === '') {
                $appId = trim((string) ($store['app_id'] ?? ''));
            }
            if ($secret === '' || pf_fb_masked($secret)) {
                $secret = trim((string) ($store['app_secret'] ?? ''));
            }
            if ($configId === '' || pf_fb_masked($configId)) {
                $configId = trim((string) ($store['config_id'] ?? ''));
            }
            if ($appId === '' || $secret === '') {
                echo json_encode(array('success' => false, 'message' => 'App ID et App Secret sont obligatoires.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $pack = array('app_id' => $appId, 'app_secret' => $secret);
            if ($configId !== '') {
                $pack['config_id'] = $configId;
            }
            if (trim((string) ($store['webhook_verify_token'] ?? '')) === '') {
                $pack['webhook_verify_token'] = bin2hex(random_bytes(16));
            }
            $next = pf_fb_write($root, $pack);
            $pub = pf_fb_public($next);
            $pub['message'] = 'App ID et App Secret enregistrés.';
            echo json_encode($pub, JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'whatsapp_meta_save_cloud') {
            $token = trim((string) ($_POST['access_token'] ?? $_POST['token'] ?? ''));
            if ($token === '' || pf_fb_masked($token)) {
                $token = trim((string) ($store['access_token'] ?? ''));
            }
            $waba = preg_replace('/\D+/', '', (string) ($_POST['waba_id'] ?? '')) ?: trim((string) ($store['waba_id'] ?? ''));
            $liveId = preg_replace('/\D+/', '', (string) ($_POST['phone_live_id'] ?? $_POST['phone_number_id'] ?? '')) ?: trim((string) ($store['phone_live_id'] ?? $store['phone_number_id'] ?? ''));
            $pageId = preg_replace('/\D+/', '', (string) ($_POST['phone_page_id'] ?? $_POST['phone_test_id'] ?? '')) ?: trim((string) ($store['phone_test_id'] ?? ''));
            $liveDisp = preg_replace('/\D+/', '', (string) ($_POST['display_live'] ?? $_POST['display_phone'] ?? '')) ?: trim((string) ($store['phone_live_display'] ?? $store['display_phone'] ?? ''));
            $pageDisp = preg_replace('/\D+/', '', (string) ($_POST['display_page'] ?? $_POST['display_test'] ?? '')) ?: trim((string) ($store['phone_test_display'] ?? ''));
            $pack = array();
            if ($token !== '') {
                $pack['access_token'] = $token;
            }
            if ($waba !== '') {
                $pack['waba_id'] = $waba;
            }
            if ($liveId !== '') {
                $pack['phone_number_id'] = $liveId;
                $pack['phone_live_id'] = $liveId;
            }
            if ($liveDisp !== '') {
                $pack['display_phone'] = $liveDisp;
                $pack['phone_live_display'] = $liveDisp;
            }
            if ($pageId !== '') {
                $pack['phone_test_id'] = $pageId;
            }
            if ($pageDisp !== '') {
                $pack['phone_test_display'] = $pageDisp;
            }
            $phones = array();
            if ($liveId !== '') {
                $phones[] = array('id' => $liveId, 'display' => $liveDisp, 'verified_name' => 'Paisible Fly - Agency', 'waba_id' => $waba, 'kind' => 'live', 'keyna' => true);
            }
            if ($pageId !== '' && $pageId !== $liveId) {
                $phones[] = array('id' => $pageId, 'display' => $pageDisp, 'verified_name' => 'Paisible Fly - Agency', 'waba_id' => $waba, 'kind' => 'live', 'keyna' => true);
            }
            if ($phones) {
                $pack['phones'] = $phones;
                $pack['keyna'] = true;
            }
            $next = pf_fb_write($root, $pack);
            $pub = pf_fb_public($next);
            $n = count($pub['phones']);
            $pub['message'] = $n ? ('Jeton enregistré. ' . $n . ' numéro(s) · Keyna active.') : 'Jeton enregistré.';
            echo json_encode($pub, JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'whatsapp_meta_regen_token') {
            $tok = bin2hex(random_bytes(16));
            $next = pf_fb_write($root, array('webhook_verify_token' => $tok));
            $pub = pf_fb_public($next);
            $pub['message'] = 'Nouveau verify token généré. Copiez-le dans Meta → WhatsApp → Configuration.';
            echo json_encode($pub, JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'whatsapp_meta_refresh_phones') {
            $pub = pf_fb_public($store);
            if (pf_fb_boot_class($root)) {
                try {
                    $rec = PfWhatsAppMeta::ensureReception(array('force_refresh_phones' => true));
                    $store2 = pf_fb_read($root);
                    $pub = pf_fb_public($store2);
                    if (is_array($rec) && !empty($rec['phone_list']) && is_array($rec['phone_list'])) {
                        $pub['phones'] = $rec['phone_list'];
                    }
                    $pub['message'] = (string) ($rec['message'] ?? (count($pub['phones']) . ' numéro(s) — Keyna répond sur chacun (y compris page Facebook si lié au même WABA / jeton).'));
                } catch (Throwable $e) {
                    $pub['message'] = count($pub['phones']) . ' numéro(s) déjà enregistrés.';
                }
            } else {
                $pub['message'] = count($pub['phones']) . ' numéro(s) — Keyna répond sur chacun (y compris page Facebook si lié au même WABA / jeton).';
            }
            echo json_encode($pub, JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'infobip_save') {
            $base = trim((string) ($_POST['base_url'] ?? ''));
            $key = trim((string) ($_POST['api_key'] ?? ''));
            $sender = trim((string) ($_POST['sender'] ?? 'PaisibleFly'));
            if (pf_fb_masked($key) || $key === '') {
                $prev = pf_ib_read($root);
                $key = trim((string) ($prev['api_key'] ?? ''));
            }
            $st = array('success' => false, 'message' => 'Impossible d’enregistrer.');
            if (pf_ib_boot($root)) {
                $st = PfInfobip::saveCredentials($base, $key, $sender, $cfgLocal);
            } else {
                if ($base === '') {
                    $st = array('success' => false, 'message' => 'Indiquez la Base URL Infobip.');
                } elseif ($key === '') {
                    $st = array('success' => false, 'message' => 'Collez la nouvelle clé API puis Enregistrer.');
                } else {
                    pf_ib_write($root, array('base_url' => $base, 'api_key' => $key, 'sender' => ($sender !== '' ? $sender : 'PaisibleFly')));
                    $st = array('success' => true, 'message' => 'Identifiants Infobip enregistrés.');
                }
            }
            if (!empty($st['success'])) {
                $full = pf_ib_status($root, $cfgLocal, true);
                $st = array_merge($full, $st);
                $st['success'] = true;
                $st['message'] = 'Enregistré : Base URL, expéditeur (From) et clé API Infobip sont bien enregistrés sur le serveur.';
                if (!empty($full['balance_ok'])) {
                    $st['message'] .= ' Solde : ' . (string) $full['balance_label'] . '.';
                }
            }
            echo json_encode($st, JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'infobip_balance') {
            $full = pf_ib_status($root, $cfgLocal, true);
            $full['success'] = !empty($full['balance_ok']);
            $full['message'] = !empty($full['balance_ok'])
                ? ('Solde : ' . (string) $full['balance_label'])
                : ((string) ($full['balance_error'] ?? 'Solde indisponible'));
            echo json_encode($full, JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'infobip_rtc_test') {
            $visitor = trim((string) ($_POST['visitor_id'] ?? 'demo_visitor')) ?: 'demo_visitor';
            $agent = trim((string) ($_POST['agent_id'] ?? 'demo_agent')) ?: 'demo_agent';
            $vname = trim((string) ($_POST['client_name'] ?? 'Client test')) ?: 'Client test';
            $aname = trim((string) ($_POST['agent_name'] ?? 'Agent test')) ?: 'Agent test';
            $pair = array('success' => false, 'message' => 'Impossible de générer les tokens.');
            $rtcFile = rtrim((string) $root, '/\\') . '/includes/PfInfobipRtc.php';
            if (is_file($rtcFile)) {
                require_once $rtcFile;
            }
            if (class_exists('PfInfobipRtc')) {
                $pair = PfInfobipRtc::generateTestPair($visitor, $agent, $vname, $aname, $cfgLocal);
            } else {
                $st = pf_ib_status($root, $cfgLocal, false);
                $key = (string) ($st['api_key_value'] ?? '');
                $base = (string) ($st['base_url'] ?? '');
                if ($key === '' || $base === '') {
                    $pair = array('success' => false, 'message' => 'Enregistrez d’abord Base URL et API Key.');
                } else {
                    $mk = static function ($id, $name) use ($base, $key) {
                        $res = pf_ib_http($base, '/webrtc/1/token', $key, array(
                            'identity' => $id,
                            'displayName' => $name,
                            'timeToLive' => 43200,
                        ), 15);
                        if (empty($res['ok'])) {
                            return array('ok' => false, 'error' => (string) ($res['error'] ?? 'Token refusé'));
                        }
                        $tok = (string) (($res['json']['token'] ?? '') ?: ($res['json']['accessToken'] ?? ''));
                        return array('ok' => $tok !== '', 'identity' => $id, 'token' => $tok, 'error' => $tok === '' ? 'Réponse sans token' : '');
                    };
                    $c = $mk($visitor, $vname);
                    $a = $mk($agent, $aname);
                    $pair = array(
                        'success' => !empty($c['ok']) && !empty($a['ok']),
                        'client' => $c,
                        'agent' => $a,
                        'message' => (!empty($c['ok']) && !empty($a['ok']))
                            ? ('Paire de tokens WebRTC générée pour ' . $visitor . ' et ' . $agent . '.')
                            : (string) ($c['error'] ?? $a['error'] ?? 'Tokens refusés. Vérifiez les scopes webrtc:manage et webrtc:identity:manage.'),
                    );
                }
            }
            foreach (array('client', 'agent') as $side) {
                if (!empty($pair[$side]['token']) && is_string($pair[$side]['token'])) {
                    $t = $pair[$side]['token'];
                    $pair[$side]['token_preview'] = substr($t, 0, 10) . '…' . substr($t, -6);
                    $pair[$side]['token_ok'] = true;
                    unset($pair[$side]['token']);
                }
            }
            if (empty($pair['message']) && !empty($pair['success'])) {
                $pair['message'] = 'Paire de tokens WebRTC générée pour ' . $visitor . ' et ' . $agent . '.';
            }
            echo json_encode($pair, JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'openai_status') {
            echo json_encode(pf_oa_public($root, $cfgLocal), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'openai_save') {
            $prev = pf_oa_read($root);
            $posted = trim((string) ($_POST['api_key'] ?? ''));
            $key = pf_oa_clean_key($posted);
            if ($posted !== '' && $key === '' && !pf_oa_masked($posted)) {
                echo json_encode(array(
                    'success' => false,
                    'message' => 'Ce n’est pas une clé OpenAI. Collez la clé complète qui commence par sk- ou sk-proj- (plateforme OpenAI → API keys). Un extrait du type key_… est refusé.',
                ), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $sttKey = pf_oa_clean_key((string) ($_POST['stt_api_key'] ?? ''));
            if ($key === '') {
                $key = pf_oa_clean_key((string) ($prev['api_key'] ?? ''));
            }
            $temp = str_replace(',', '.', trim((string) ($_POST['temperature'] ?? '0.4')));
            $pack = array(
                'provider' => strtolower(trim((string) ($_POST['provider'] ?? 'openai'))) ?: 'openai',
                'org_id' => pf_oa_norm_org((string) ($_POST['org_id'] ?? '')),
                'api_key' => $key,
                'base_url' => pf_oa_norm_base((string) ($_POST['base_url'] ?? '')),
                'chat_model' => trim((string) ($_POST['chat_model'] ?? 'gpt-4o-mini')) ?: 'gpt-4o-mini',
                'temperature' => $temp !== '' ? $temp : '0.4',
                'max_tokens' => preg_replace('/\D+/', '', (string) ($_POST['max_tokens'] ?? '1200')) ?: '1200',
                'stt_provider' => strtolower(trim((string) ($_POST['stt_provider'] ?? 'openai'))) ?: 'openai',
                'stt_model' => trim((string) ($_POST['stt_model'] ?? 'whisper-1')) ?: 'whisper-1',
                'stt_api_key' => $sttKey,
            );
            $written = pf_oa_write($root, $pack);
            pf_oa_enable_keyna($root);
            if (pf_oa_boot($root) && method_exists('PfOpenAi', 'saveFromRequest')) {
                try {
                    PfOpenAi::saveFromRequest(array_merge($_POST, $pack), $cfgLocal);
                    pf_oa_write($root, $pack);
                } catch (Throwable $e) {
                    pf_oa_write($root, $pack);
                }
            }
            $pub = pf_oa_public($root, $cfgLocal);
            $savedKey = pf_oa_clean_key((string) ($pub['api_key_value'] ?? $key));
            $wroteOk = $savedKey !== '' && (int) ($written['_wrote'] ?? 0) > 0;
            $probe = $wroteOk ? pf_oa_probe($savedKey, $pack['org_id'], $pack['base_url']) : array('ok' => false, 'error' => '');
            $pub['success'] = $wroteOk && !empty($probe['ok']);
            $pub['api_key_set'] = $savedKey !== '';
            $pub['api_key_value'] = $savedKey;
            $pub['stt_api_key_value'] = pf_oa_clean_key((string) ($pub['stt_api_key_value'] ?? $sttKey));
            $pub['base_url'] = $pack['base_url'];
            if (!$wroteOk) {
                $pub['message'] = 'Impossible d’écrire openai.json sur le serveur. Droits du dossier generated/ ou config/.';
            } elseif (empty($probe['ok'])) {
                $pub['message'] = 'Clé enregistrée dans le fichier, mais OpenAI la refuse : ' . (string) ($probe['error'] ?? 'erreur');
            } else {
                $pub['message'] = 'Clé LLM enregistrée et acceptée par OpenAI. Keyna peut l’utiliser.';
            }
            echo json_encode($pub, JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'tiktok_save') {
            $prev = pf_tt_read($root);
            $secret = trim((string) ($_POST['client_secret'] ?? ''));
            if ($secret === '' || pf_fb_masked($secret)) {
                $secret = trim((string) ($prev['client_secret'] ?? $prev['secret'] ?? ''));
            }
            $key = trim((string) ($_POST['client_key'] ?? ''));
            if ($key === '') {
                $key = trim((string) ($prev['client_key'] ?? $prev['app_id'] ?? ''));
            }
            $pack = array(
                'app_name' => trim((string) ($_POST['app_name'] ?? 'Paisible Fly - Agency')) ?: 'Paisible Fly - Agency',
                'client_key' => $key,
                'scopes' => trim((string) ($_POST['scopes'] ?? 'user.info.basic,message.list.read,message.list.send,message.list.manage')),
            );
            if ($secret !== '') {
                $pack['client_secret'] = $secret;
            }
            pf_tt_write($root, $pack);
            $pub = pf_tt_public($root);
            $pub['success'] = true;
            $pub['message'] = 'Enregistré : nom d’app, Client Key' . ($secret !== '' ? ' et Client Secret' : '') . ' TikTok sont bien enregistrés.';
            echo json_encode($pub, JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'tiktok_connect') {
            $prev = pf_tt_read($root);
            $key = trim((string) ($_POST['client_key'] ?? ''));
            if ($key === '') {
                $key = trim((string) ($prev['client_key'] ?? $prev['app_id'] ?? ''));
            }
            $scopesIn = trim((string) ($_POST['scopes'] ?? ''));
            $nameIn = trim((string) ($_POST['app_name'] ?? ''));
            $secretIn = trim((string) ($_POST['client_secret'] ?? ''));
            $pack = array();
            if ($key !== '') {
                $pack['client_key'] = $key;
            }
            if ($scopesIn !== '') {
                $pack['scopes'] = $scopesIn;
            }
            if ($nameIn !== '') {
                $pack['app_name'] = $nameIn;
            }
            if ($secretIn !== '' && !pf_fb_masked($secretIn)) {
                $pack['client_secret'] = $secretIn;
            }
            if ($pack) {
                pf_tt_write($root, $pack);
            }
            $s = pf_tt_read($root);
            $key = trim((string) ($s['client_key'] ?? $s['app_id'] ?? ''));
            if ($key === '') {
                echo json_encode(array('success' => false, 'message' => 'Enregistrez d’abord le Client Key.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $scopes = trim((string) ($s['scopes'] ?? 'user.info.basic,message.list.read,message.list.send,message.list.manage'));
            $state = bin2hex(random_bytes(16));
            pf_tt_write($root, array('oauth_state' => $state));
            $url = 'https://www.tiktok.com/v2/auth/authorize/?' . http_build_query(array(
                'client_key' => $key,
                'scope' => $scopes,
                'response_type' => 'code',
                'redirect_uri' => 'https://paisiblefly.com/tiktok-callback.php',
                'state' => $state,
            ));
            echo json_encode(array('success' => true, 'oauth_url' => $url, 'message' => 'Ouverture de la connexion TikTok…'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'tiktok_disconnect') {
            $cur = pf_tt_read($root);
            unset($cur['access_token'], $cur['refresh_token'], $cur['open_id'], $cur['openid'], $cur['display_name'], $cur['user_name'], $cur['connected_at'], $cur['scope_granted']);
            $cur['status'] = '';
            pf_tt_write($root, $cur);
            $pub = pf_tt_public($root);
            $pub['success'] = true;
            $pub['connected'] = false;
            $pub['message'] = 'Compte TikTok déconnecté. Les identifiants Client Key / Secret sont conservés.';
            echo json_encode($pub, JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'tiktok_refresh') {
            $s = pf_tt_read($root);
            $refresh = trim((string) ($s['refresh_token'] ?? ''));
            $key = trim((string) ($s['client_key'] ?? ''));
            $secret = trim((string) ($s['client_secret'] ?? ''));
            if ($refresh === '' || $key === '' || $secret === '') {
                echo json_encode(array('success' => false, 'message' => 'Aucun jeton à rafraîchir. Connectez d’abord le compte.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            if (!function_exists('curl_init')) {
                echo json_encode(array('success' => false, 'message' => 'cURL indisponible sur le serveur.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $ch = curl_init('https://open.tiktokapis.com/v2/oauth/token/');
            curl_setopt_array($ch, array(
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => array('Content-Type: application/x-www-form-urlencoded'),
                CURLOPT_POSTFIELDS => http_build_query(array(
                    'client_key' => $key,
                    'client_secret' => $secret,
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $refresh,
                )),
                CURLOPT_TIMEOUT => 20,
            ));
            $raw = curl_exec($ch);
            curl_close($ch);
            $json = json_decode((string) $raw, true);
            $data = is_array($json['data'] ?? null) ? $json['data'] : (is_array($json) ? $json : array());
            $tok = trim((string) ($data['access_token'] ?? ''));
            if ($tok === '') {
                echo json_encode(array('success' => false, 'message' => 'Rafraîchissement refusé par TikTok.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $pack = array('access_token' => $tok, 'connected_at' => date('c'));
            if (!empty($data['refresh_token'])) {
                $pack['refresh_token'] = (string) $data['refresh_token'];
            }
            pf_tt_write($root, $pack);
            $pub = pf_tt_public($root);
            $pub['success'] = true;
            $pub['message'] = 'Jeton TikTok rafraîchi.';
            echo json_encode($pub, JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'messenger_save' || $ajax === 'instagram_save') {
            $prev = pf_ms_read($root);
            $token = trim((string) ($_POST['page_token'] ?? ''));
            if ($token === '' || pf_fb_masked($token)) {
                $token = trim((string) ($prev['page_token'] ?? $prev['access_token'] ?? ''));
            }
            $fb = pf_fb_read($root);
            $verify = trim((string) ($prev['verify_token'] ?? $fb['webhook_verify_token'] ?? ''));
            if ($verify === '') {
                $verify = bin2hex(random_bytes(16));
            }
            $pack = array(
                'page_name' => trim((string) ($_POST['page_name'] ?? 'Paisible Fly - Agency')) ?: 'Paisible Fly - Agency',
                'page_id' => preg_replace('/\D+/', '', (string) ($_POST['page_id'] ?? '')) ?: '1053401257857899',
                'verify_token' => $verify,
                'webhook_url' => 'https://paisiblefly.com/whatsapp-webhook.php',
            );
            if ($token !== '') {
                $pack['page_token'] = $token;
                $pack['messenger_keyna'] = true;
            }
            pf_ms_write($root, $pack);
            $note = '';
            $f = rtrim((string) $root, '/\\') . '/includes/PfMetaPage.php';
            if (!class_exists('PfMetaPage') && is_file($f)) {
                require_once $f;
            }
            if (class_exists('PfMetaPage') && method_exists('PfMetaPage', 'save')) {
                try {
                    $st = PfMetaPage::save($pack);
                    $note = trim((string) ($st['message'] ?? ''));
                } catch (Throwable $eMs) {
                    $note = '';
                }
            }
            $pub = pf_ms_public($root);
            $pub['success'] = true;
            $pub['message'] = $note !== ''
                ? $note
                : (($ajax === 'instagram_save')
                    ? ('Page Instagram enregistrée.' . ($token !== '' ? ' Keyna peut répondre.' : ''))
                    : ('Page Messenger enregistrée. Keyna répond aux messages et aux commentaires de la page. Dans Meta, abonnez aussi le champ feed.'));
            echo json_encode($pub, JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode(array('success' => false, 'message' => 'Action inconnue.'), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        echo json_encode(array('success' => false, 'message' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
    }
    exit;
}

$pageApi = strtolower(trim((string) ($_GET['p'] ?? '')));
$allowed = array('facebook', 'infobip', 'openai', 'tiktok', 'messenger', 'instagram');
if ($pageApi === '' || !in_array($pageApi, $allowed, true)) {
    $pageApi = 'facebook';
}

$pageTitle = 'API';
$pageSub = 'Facebook, Infobip, TikTok…';
if ($pageApi === 'facebook') {
    $pageTitle = 'API FACEBOOK';
    $pageSub = 'App ID, Secret, webhooks';
} elseif ($pageApi === 'infobip') {
    $pageTitle = 'Infobip';
    $pageSub = 'SMS + tokens RTC Infobip';
} elseif ($pageApi === 'openai') {
    $pageTitle = 'OpenAI';
    $pageSub = 'Clés API, modèles, STT';
} elseif ($pageApi === 'tiktok') {
    $pageTitle = 'TikTok';
    $pageSub = 'Client Key, Secret, OAuth';
} elseif ($pageApi === 'messenger') {
    $pageTitle = 'Messenger';
    $pageSub = 'Page Facebook, jeton, webhooks';
} elseif ($pageApi === 'instagram') {
    $pageTitle = 'Instagram';
    $pageSub = 'Compte lié à la page';
}
$pageNav = 'set';
$pageSetTab = 'api';
require __DIR__ . '/layout/header.php';

$wa = array();
$meta = array();
$ib = array();
$oa = array();
$tt = array();
try {
    if (function_exists('pf_set_wa_status')) {
        $wa = pf_set_wa_status($root);
    }
    if (function_exists('pf_set_meta_status')) {
        $meta = pf_set_meta_status($root);
    }
    if (function_exists('pf_set_infobip_status')) {
        $ib = pf_set_infobip_status($root, $cfgLocal);
    }
    if (function_exists('pf_set_openai')) {
        $oa = pf_set_openai($root);
    }
    if (function_exists('pf_set_tiktok')) {
        $tt = pf_set_tiktok($root);
    }
} catch (Throwable $e) {
}

$fb = ($pageApi === 'facebook') ? pf_fb_public(pf_fb_read($root)) : array();
$ibUi = ($pageApi === 'infobip') ? pf_ib_status($root, $cfgLocal, true) : array();
$oaUi = ($pageApi === 'openai') ? pf_oa_public($root, $cfgLocal) : array();
$ttUi = ($pageApi === 'tiktok') ? pf_tt_public($root) : array();
$msUi = ($pageApi === 'messenger' || $pageApi === 'instagram') ? pf_ms_public($root) : array();
?>
<style>
.set-wrap{max-width:980px;margin:0 auto;padding:.15rem .1rem 1.6rem}
.set-card{background:#fff;border:1px solid #e8eef7;border-radius:1rem;padding:.95rem 1rem;box-shadow:0 8px 20px rgba(15,40,80,.06);margin-bottom:.75rem}
.set-card h3{margin:0 0 .55rem;color:#0b3d6e;font-size:.95rem;font-weight:900;display:flex;align-items:center;justify-content:space-between}
.set-card h3 em{font-style:normal;font-size:.7rem;font-weight:800;color:#94a3b8;background:#f1f5f9;border-radius:.5rem;padding:.15rem .45rem}
.set-card h3 em.ok{color:#047857;background:#d1fae5}
.set-row{display:flex;justify-content:space-between;gap:.6rem;padding:.4rem 0;border-bottom:1px solid #f1f5f9;font-size:.82rem}
.set-row .k{color:#64748b;font-weight:700}
.set-row .v{color:#0b3d6e;font-weight:850;text-align:right;word-break:break-all}
.wa-meta-card{background:#fff;border-radius:1.15rem;padding:.2rem 0 1rem}
.wa-meta-card h2{margin:0 0 .25rem;color:#0b3d6e;font-size:1.15rem;font-weight:900;display:flex;align-items:center;gap:.45rem}
.wa-meta-card > .sub{margin:0 0 .7rem;color:#64748b;font-size:.82rem;font-weight:650}
.wa-meta-bm{display:flex;flex-wrap:wrap;gap:.45rem;margin:0 0 .75rem}
.wa-meta-bm a{display:inline-flex;align-items:center;gap:.4rem;background:#eef6ff;color:#1d4ed8;border:1px solid #dbeafe;border-radius:999px;padding:.38rem .75rem;font-weight:800;font-size:.78rem}
.fb-toast-veil{position:fixed;inset:0;z-index:90;background:rgba(8,18,40,.48);backdrop-filter:blur(8px);display:none;align-items:center;justify-content:center;padding:1.2rem}
.fb-toast-veil.is-on{display:flex}
.fb-toast{width:min(26rem,92vw);text-align:center;border-radius:1.35rem;padding:1.35rem 1.4rem 1.25rem;font-weight:800;color:#fff;box-shadow:0 24px 60px rgba(8,20,50,.35);animation:pfToastIn .35s ease}
.fb-toast.is-load{background:linear-gradient(145deg,#0b3d6e 0%,#1d4ed8 55%,#38bdf8 140%);color:#fff}
.fb-toast.ok{background:linear-gradient(145deg,#047857 0%,#10b981 60%,#6ee7b7 140%);color:#fff}
.fb-toast.err{background:linear-gradient(145deg,#9f1239 0%,#e11d48 60%,#fb7185 140%);color:#fff}
.pf-api-spin{width:3rem;height:3rem;margin:0 auto .85rem;border:4px solid rgba(255,255,255,.28);border-top-color:#fff;border-radius:50%;animation:pfApiSpin .75s linear infinite}
.pf-api-toast-ico{width:3.2rem;height:3.2rem;margin:0 auto .7rem;border-radius:50%;display:grid;place-items:center;font-size:1.55rem;background:rgba(255,255,255,.18)}
.pf-api-toast-title{font-size:1.12rem;font-weight:900;letter-spacing:.01em}
.pf-api-toast-txt{margin:.45rem 0 0;font-size:.84rem;font-weight:650;line-height:1.45;opacity:.95}
.pf-api-bar{margin:1rem 0 0;height:.42rem;border-radius:999px;background:rgba(255,255,255,.22);overflow:hidden}
.pf-api-bar>i{display:block;height:100%;width:0;border-radius:999px;background:#fff;animation:pfApiBar 5s linear forwards}
.ms-wa{grid-column:1/-1;display:flex;align-items:center;justify-content:space-between;gap:1rem;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:.75rem;padding:.75rem .9rem}
@keyframes pfApiSpin{to{transform:rotate(360deg)}}
@keyframes pfApiBar{from{width:0}to{width:100%}}
@keyframes pfToastIn{from{transform:translateY(12px) scale(.96);opacity:0}to{transform:none;opacity:1}}
.infobip-card{background:#fff;border-radius:1.2rem;padding:1.05rem 1.15rem 1.2rem;box-shadow:0 10px 24px rgba(15,40,80,.06)}
.infobip-card h2{margin:0 0 .25rem;color:#0b3d6e;font-size:1.15rem;font-weight:900;display:flex;align-items:center;gap:.45rem}
.infobip-card > .sub{margin:0 0 .85rem;color:#64748b;font-size:.82rem;font-weight:650;line-height:1.45}
.infobip-balance{background:#fff4e5;border:1px solid #fed7aa;border-radius:1rem;padding:.85rem 1rem;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.7rem;margin:0 0 .45rem}
.infobip-balance-left{display:flex;align-items:center;gap:.55rem;min-width:0}
.infobip-balance-label{color:#9a3412;font-weight:850;font-size:.88rem;display:flex;align-items:center;gap:.4rem}
.infobip-balance-value{font-weight:900;color:#0b3d6e;font-size:1.05rem}
.infobip-balance-actions{display:flex;flex-wrap:wrap;gap:.4rem}
.infobip-balance-portal{display:inline-flex;align-items:center;gap:.35rem;background:#0b3d6e;color:#fff;border-radius:999px;padding:.42rem .85rem;font-weight:850;font-size:.8rem}
.infobip-balance-refresh{display:inline-flex;align-items:center;gap:.35rem;background:#fff;color:#0b3d6e;border:1.5px solid #cbd5e1;border-radius:999px;padding:.4rem .85rem;font-weight:850;font-size:.8rem;cursor:pointer}
.infobip-balance-hint{margin:0 0 .75rem;color:#c2410c;font-size:.75rem;font-weight:650;line-height:1.4;padding:0 .15rem}
.infobip-err{display:none;background:#ffe4e6;color:#be123c;border-radius:.85rem;padding:.65rem .85rem;font-weight:800;font-size:.85rem;margin:0 0 .75rem}
.infobip-err.is-on{display:block}
.infobip-fields{display:grid;grid-template-columns:1fr 1fr;gap:.7rem .85rem}
.infobip-fields label{display:block;font-size:.76rem;font-weight:800;color:#0b3d6e;margin-bottom:.28rem}
.infobip-fields input{width:100%;border:1.5px solid #e2e8f0;border-radius:.75rem;padding:.55rem .7rem;font-weight:750;background:#f8fafc;color:#0b3d6e}
.infobip-fields .wide{grid-column:1/-1}
.infobip-fields .hint{margin:.28rem 0 0;font-size:.72rem;color:#64748b;font-weight:650}
.infobip-rtc{margin-top:1.15rem;padding-top:.2rem}
.infobip-rtc h3{margin:0 0 .4rem;color:#0b3d6e;font-size:.95rem;font-weight:900}
.infobip-rtc p{margin:0 0 .75rem;color:#334155;font-size:.8rem;font-weight:650;line-height:1.45}
@media(max-width:720px){.infobip-fields,.oa-grid{grid-template-columns:1fr}}
.oa-card{background:#fff;border-radius:1.2rem;padding:1.05rem 1.15rem 1.25rem;box-shadow:0 10px 24px rgba(15,40,80,.06)}
.oa-card h2{margin:0 0 .25rem;color:#0b3d6e;font-size:1.12rem;font-weight:900;display:flex;align-items:center;gap:.45rem}
.oa-card > .sub{margin:0 0 .9rem;color:#64748b;font-size:.82rem;font-weight:650;line-height:1.45}
.oa-grid{display:grid;grid-template-columns:1fr 1fr;gap:.7rem .9rem}
.oa-grid .wide{grid-column:1/-1}
.oa-grid label{display:block;font-size:.76rem;font-weight:800;color:#0b3d6e;margin-bottom:.28rem}
.oa-grid input,.oa-grid select{width:100%;border:1.5px solid #e2e8f0;border-radius:.75rem;padding:.55rem .7rem;font-weight:750;background:#f8fafc;color:#0b3d6e}
.oa-grid .hint{margin:.28rem 0 0;font-size:.72rem;color:#64748b;font-weight:650}
.oa-actions{display:flex;flex-wrap:wrap;gap:.5rem;margin-top:1rem}
.btn-ai{display:inline-flex;align-items:center;gap:.4rem;border:0;background:#2563eb;color:#fff;border-radius:999px;padding:.52rem 1.05rem;font-weight:850;font-size:.84rem;cursor:pointer}
.btn-tt{display:inline-flex;align-items:center;gap:.4rem;border:0;background:#111;color:#fff;border-radius:999px;padding:.52rem 1.05rem;font-weight:850;font-size:.84rem;cursor:pointer}
.tt-warn{margin:.65rem 0 .85rem;color:#b45309;font-weight:650;font-size:.82rem;line-height:1.4}
.tt-linked{margin:1rem 0 0;padding:.85rem 1rem;border-radius:.75rem;background:#f8fafc;border:1px solid #e2e8f0;font-size:.88rem;color:#334155;font-weight:650;line-height:1.55}
.tt-linked[hidden]{display:none}
.wa-meta-redir{background:#eef4ff;border-radius:.85rem;padding:.7rem .85rem;margin:0 0 .55rem}
.wa-redir-label{display:block;font-size:.76rem;font-weight:800;color:#0b3d6e;margin-bottom:.2rem}
.wa-meta-redir strong{display:block;font-size:.8rem;font-weight:750;color:#1d4ed8;word-break:break-all}
.fb-diag{background:#ecfdf5;border:1px solid #a7f3d0;border-radius:1rem;padding:.85rem 1rem;margin:0 0 .85rem}
.fb-diag h3{margin:0 0 .55rem;color:#15803d;font-size:.95rem;font-weight:900}
.fb-diag ul{margin:0;padding:0;list-style:none;display:grid;grid-template-columns:1fr 1fr;gap:.35rem .9rem}
.fb-diag li{color:#166534;font-size:.82rem;font-weight:750;display:flex;gap:.4rem;align-items:flex-start}
.fb-diag li i{color:#16a34a;margin-top:.15rem}
.fb-diag p{margin:.55rem 0 0;color:#166534;font-size:.75rem;font-weight:650;grid-column:1/-1}
.fb-fold{border-radius:1rem;margin:0 0 .75rem;overflow:hidden;border:1px solid #e2e8f0}
.fb-fold[data-tone=navy]{background:#eef4ff;border-color:#c7d7fe}
.fb-fold[data-tone=teal]{background:#ecfdf5;border-color:#a7f3d0}
.fb-fold[data-tone=violet]{background:#f3e8ff;border-color:#e9d5ff}
.fb-fold[data-tone=amber]{background:#fffbeb;border-color:#fde68a}
.fb-fold-toggle{width:100%;display:flex;align-items:center;justify-content:space-between;gap:.6rem;border:0;background:transparent;cursor:pointer;padding:.85rem 1rem;text-align:left}
.fb-fold-toggle strong{font-size:.95rem;font-weight:900}
.fb-fold[data-tone=navy] .fb-fold-toggle strong{color:#1e3a8a}
.fb-fold[data-tone=teal] .fb-fold-toggle strong{color:#047857}
.fb-fold[data-tone=violet] .fb-fold-toggle strong{color:#6d28d9}
.fb-fold[data-tone=amber] .fb-fold-toggle strong{color:#b45309}
.fb-fold-toggle .fb-chev{color:#64748b;transition:transform .15s}
.fb-fold[data-collapsed="1"] .fb-fold-body{display:none}
.fb-fold[data-collapsed="1"] .fb-chev{transform:rotate(-90deg)}
.fb-fold-body{padding:0 1rem 1rem}
.wa-meta-fields{display:grid;grid-template-columns:1fr 1fr;gap:.7rem .85rem}
.wa-meta-fields label{display:block;font-size:.76rem;font-weight:800;color:#0b3d6e;margin-bottom:.28rem}
.wa-meta-fields input{width:100%;border:1.5px solid #e2e8f0;border-radius:.7rem;padding:.55rem .7rem;font-weight:750;background:#fff;color:#0b3d6e}
.wa-meta-fields .hint{margin:.28rem 0 0;font-size:.72rem;color:#64748b;font-weight:650;line-height:1.4}
.pf-key-wrap{position:relative}
.pf-key-wrap input{padding-right:2.4rem}
.pf-key-toggle{position:absolute;right:.45rem;top:50%;transform:translateY(-50%);border:0;background:transparent;color:#64748b;cursor:pointer}
.wa-meta-actions{display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.85rem}
.btn-save{display:inline-flex;align-items:center;gap:.4rem;border:0;background:#0b3d6e;color:#fff;border-radius:999px;padding:.52rem 1rem;font-weight:850;font-size:.84rem;cursor:pointer}
.btn-fb{display:inline-flex;align-items:center;gap:.4rem;border:0;background:#2563eb;color:#fff;border-radius:999px;padding:.52rem 1rem;font-weight:850;font-size:.84rem;cursor:pointer}
.btn-fb.ghost{background:transparent;color:#0b3d6e;padding:.35rem 0}
.btn-reset{display:inline-flex;align-items:center;gap:.4rem;border:0;background:transparent;color:#0b3d6e;font-weight:850;font-size:.84rem;cursor:pointer;padding:.52rem .4rem}
.wa-meta-phones{display:flex;flex-direction:column;gap:.55rem}
.wa-phone{background:#fff;border-radius:.9rem;padding:.75rem .9rem;box-shadow:0 4px 12px rgba(15,40,80,.05)}
.wa-phone .top{display:flex;flex-wrap:wrap;align-items:center;gap:.4rem}
.wa-phone .num{font-weight:900;color:#0b3d6e;font-size:.95rem}
.wa-badge{font-size:.68rem;font-weight:800;border-radius:999px;padding:.12rem .45rem}
.wa-badge.prod{background:#dbeafe;color:#1d4ed8}
.wa-badge.keyna{background:#dcfce7;color:#15803d}
.wa-phone .meta{margin:.28rem 0 0;color:#94a3b8;font-size:.75rem;font-weight:700}
.wa-phone .name{margin:.1rem 0 0;color:#64748b;font-size:.78rem;font-weight:700}
.wa-url{background:#fff;border-radius:.85rem;padding:.7rem .8rem;margin:0 0 .55rem}
.wa-url .k{font-size:.76rem;font-weight:800;color:#334155;margin-bottom:.2rem}
.wa-url .u{font-size:.8rem;font-weight:750;color:#1d4ed8;word-break:break-all}
.wa-copy-btn,.wa-regen-btn{border:0;border-radius:.55rem;padding:.32rem .6rem;font-weight:800;font-size:.72rem;cursor:pointer;margin-top:.4rem;margin-right:.35rem}
.wa-copy-btn{background:#e2e8f0;color:#0f172a}
.wa-regen-btn{background:#ffe4e6;color:#be123c}
.wa-meta-verify-len{margin-left:.35rem;font-size:.72rem;font-weight:700;color:#15803d}
@media(max-width:720px){.fb-diag ul,.wa-meta-fields{grid-template-columns:1fr}}
</style>
<script>
window.pfApiFlash = function (msg, ok) {
  var veil = document.getElementById('fb-toast-veil');
  var box = document.getElementById('fb-toast');
  if (!veil || !box) return;
  if (window.__pfApiFlashT) { clearTimeout(window.__pfApiFlashT); window.__pfApiFlashT = 0; }
  function close() {
    veil.classList.remove('is-on');
    veil.hidden = true;
    box.className = 'fb-toast';
    box.innerHTML = '';
  }
  if (!msg) { close(); return; }
  var isErr = ok === false;
  var plain = String(msg).toLowerCase().replace(/é/g, 'e');
  var isCopy = !isErr && plain.indexOf('copi') === 0;
  function showCard(kind, title, text) {
    box.className = 'fb-toast ' + kind;
    box.innerHTML = '<div class="pf-api-toast-ico"><i class="fa-solid ' + (kind === 'err' ? 'fa-circle-xmark' : 'fa-circle-check') + '"></i></div>'
      + '<div class="pf-api-toast-title"></div><p class="pf-api-toast-txt"></p>';
    box.querySelector('.pf-api-toast-title').textContent = title;
    box.querySelector('.pf-api-toast-txt').textContent = text;
  }
  veil.hidden = false;
  veil.classList.add('is-on');
  if (isErr) {
    showCard('err', 'Échec', msg);
    return;
  }
  if (isCopy) {
    showCard('ok', 'Copié', msg);
    return;
  }
  box.className = 'fb-toast is-load';
  box.innerHTML = '<div class="pf-api-spin"></div><div class="pf-api-toast-title">Enregistrement…</div>'
    + '<p class="pf-api-toast-txt">Veuillez patienter 5 secondes</p><div class="pf-api-bar"><i></i></div>';
  window.__pfApiFlashT = setTimeout(function () {
    window.__pfApiFlashT = 0;
    showCard('ok', 'Enregistré avec succès', msg);
  }, 5000);
};
document.addEventListener('click', function (e) {
  var veil = document.getElementById('fb-toast-veil');
  if (veil && e.target === veil) window.pfApiFlash('', true);
});
</script>
<div class="set-wrap">
<?php if ($pageApi === 'facebook') { ?>
  <div class="wa-meta-card" id="wa-api-card">
    <h2><i class="fa-brands fa-facebook" style="color:#1877f2"></i> API FACEBOOK</h2>
    <p class="sub">Identifiants Meta (App ID, App Secret) et URLs techniques pour WhatsApp, Instagram et Messenger.</p>
    <div class="wa-meta-bm">
      <a href="https://developers.facebook.com/apps/" target="_blank" rel="noopener"><i class="fa-brands fa-meta"></i> Meta for Developers</a>
      <a href="https://business.facebook.com/" target="_blank" rel="noopener"><i class="fa-brands fa-meta"></i> Meta Business Manager</a>
    </div>
    <div id="fb-toast-veil" class="fb-toast-veil" hidden>
      <div id="fb-toast" class="fb-toast" role="status"></div>
    </div>

    <div class="fb-diag">
      <h3>État des clés Meta</h3>
      <ul>
        <li><i class="fa-solid fa-circle"></i> <span>App ID enregistré : <span id="fb-st-app"><?= $fb['app_id'] !== '' ? htmlspecialchars($fb['app_id']) : '—' ?></span></span></li>
        <li><i class="fa-solid fa-circle"></i> <span>App Secret <?= !empty($fb['app_secret_set']) ? 'enregistré sur le serveur' : 'manquant' ?></span></li>
        <li><i class="fa-solid fa-circle"></i> <span>Jeton Cloud API : <?= !empty($fb['access_token_set']) ? 'présent' : 'absent' ?></span></li>
        <li><i class="fa-solid fa-circle"></i> <span>Numéros WhatsApp : <span id="fb-st-n"><?= count($fb['phones']) ?></span></span></li>
        <li><i class="fa-solid fa-circle"></i> <span>Keyna : <?= !empty($fb['keyna_ready']) ? 'prête à répondre' : 'en attente' ?></span></li>
      </ul>
      <p>Les points dans App Secret sont un placeholder. Si App ID reste vide après Ctrl+F5, la clé n’est pas enregistrée.</p>
    </div>

    <div class="fb-fold" data-tone="navy" data-collapsed="1">
      <button type="button" class="fb-fold-toggle" aria-expanded="false">
        <strong>Identifiants de l’app</strong>
        <i class="fa-solid fa-chevron-down fb-chev"></i>
      </button>
      <div class="fb-fold-body">
        <div class="wa-meta-fields">
          <div>
            <label for="wa-meta-app-id">App ID Meta</label>
            <input type="text" id="wa-meta-app-id" inputmode="numeric" autocomplete="off" value="<?= htmlspecialchars((string) $fb['app_id']) ?>" />
          </div>
          <div>
            <label for="wa-meta-app-secret">App Secret Meta</label>
            <div class="pf-key-wrap">
              <input type="password" id="wa-meta-app-secret" autocomplete="off" value="<?= htmlspecialchars((string) $fb['app_secret_value']) ?>" />
              <button type="button" class="pf-key-toggle" id="wa-meta-secret-toggle" title="Afficher / masquer"><i class="fa-solid fa-eye"></i></button>
            </div>
            <p class="hint">Conservé uniquement sur le serveur. Collez un nouveau secret pour le remplacer.</p>
          </div>
          <div style="grid-column:1/-1">
            <label for="wa-meta-config-id">Config ID Embedded Signup (recommandé)</label>
            <input type="text" id="wa-meta-config-id" inputmode="numeric" autocomplete="off" value="<?= htmlspecialchars((string) $fb['embedded_config_id']) ?>" />
            <p class="hint">Meta for Developers → Facebook Login for Business → Configurations → WhatsApp Embedded Signup. Sans Config ID, la connexion utilise les droits WhatsApp classiques.</p>
          </div>
        </div>
        <div class="wa-meta-actions">
          <button type="button" class="btn-save" id="wa-meta-save"><i class="fa-solid fa-floppy-disk"></i> Enregistrer l’app</button>
          <a class="btn-fb" href="/integrations.php?p=whatsapp"><i class="fa-brands fa-whatsapp"></i> Aller à WhatsApp</a>
        </div>
        <p id="wa-api-busy" class="hint" style="display:none;margin:.35rem 0 0;font-weight:800;color:#0b3d6e;">Enregistrement…</p>
      </div>
    </div>

    <div class="fb-fold" data-tone="teal" data-collapsed="1">
      <button type="button" class="fb-fold-toggle" aria-expanded="false">
        <strong>Numéros Meta + jeton (Keyna)</strong>
        <i class="fa-solid fa-chevron-down fb-chev"></i>
      </button>
      <div class="fb-fold-body">
        <p class="hint" style="margin:0 0 .7rem;color:#047857;font-size:.8rem;font-weight:650">Tous les numéros WhatsApp du portefeuille Business et celui lié à votre page Facebook peuvent être écoutés. Keyna répond sur le numéro qui a reçu le message (texte + audio).</p>
        <div id="wa-cloud-portfolio" class="wa-meta-phones"></div>
        <button type="button" class="btn-fb ghost" id="wa-cloud-refresh-phones"><i class="fa-solid fa-rotate"></i> Actualiser numéros portefeuille / page</button>
        <p class="hint" id="wa-cloud-portfolio-hint" style="margin:.4rem 0 0;color:#047857;font-size:.78rem;font-weight:650"></p>
      </div>
    </div>

    <div class="fb-fold" data-tone="violet" data-collapsed="1">
      <button type="button" class="fb-fold-toggle" aria-expanded="false">
        <strong>Compte WhatsApp et jeton</strong>
        <i class="fa-solid fa-chevron-down fb-chev"></i>
      </button>
      <div class="fb-fold-body">
        <div class="wa-meta-fields">
          <div>
            <label for="wa-cloud-waba">WABA ID (compte WhatsApp)</label>
            <input type="text" id="wa-cloud-waba" inputmode="numeric" autocomplete="off" value="<?= htmlspecialchars((string) $fb['waba_id']) ?>" />
          </div>
          <div>
            <label for="wa-cloud-phone-live">Phone number ID — numéro lié</label>
            <input type="text" id="wa-cloud-phone-live" inputmode="numeric" autocomplete="off" value="<?= htmlspecialchars((string) $fb['phone_number_id']) ?>" />
          </div>
          <div>
            <label for="wa-cloud-phone-page">Phone number ID — numéro Page</label>
            <input type="text" id="wa-cloud-phone-page" inputmode="numeric" autocomplete="off" value="<?= htmlspecialchars((string) $fb['phone_page_id']) ?>" />
          </div>
          <div>
            <label for="wa-cloud-display-live">Affichage numéro lié (optionnel)</label>
            <input type="text" id="wa-cloud-display-live" autocomplete="off" value="<?= htmlspecialchars((string) $fb['display_phone']) ?>" />
          </div>
          <div style="grid-column:1/-1">
            <label for="wa-cloud-display-page">Affichage numéro Page</label>
            <input type="text" id="wa-cloud-display-page" autocomplete="off" value="<?= htmlspecialchars((string) $fb['display_page']) ?>" />
          </div>
          <div style="grid-column:1/-1">
            <label for="wa-cloud-token">Jeton d’accès WhatsApp (permanent)</label>
            <div class="pf-key-wrap">
              <input type="password" id="wa-cloud-token" autocomplete="off" value="<?= htmlspecialchars((string) $fb['access_token_value']) ?>" />
              <button type="button" class="pf-key-toggle" id="wa-cloud-token-toggle" title="Afficher / masquer"><i class="fa-solid fa-eye"></i></button>
            </div>
            <p class="hint" id="wa-cloud-token-hint"><?= !empty($fb['access_token_set']) ? 'Jeton déjà enregistré. Utilisez l’œil pour afficher ou masquer.' : 'Collez le jeton permanent (System User).' ?></p>
          </div>
        </div>
        <div class="wa-meta-actions">
          <button type="button" class="btn-save" id="wa-cloud-save"><i class="fa-solid fa-floppy-disk"></i> Enregistrer IDs + jeton</button>
        </div>
        <p id="wa-cloud-busy" class="hint" style="display:none;margin:.35rem 0 0;font-weight:800;color:#0b3d6e;">Enregistrement du jeton…</p>
      </div>
    </div>

    <div class="fb-fold" data-tone="amber" data-collapsed="1">
      <button type="button" class="fb-fold-toggle" aria-expanded="false">
        <strong>URLs et verify token</strong>
        <i class="fa-solid fa-chevron-down fb-chev"></i>
      </button>
      <div class="fb-fold-body">
        <div class="wa-url">
          <div class="k">URI OAuth (Facebook Login)</div>
          <div class="u" id="wa-url-oauth"><?= htmlspecialchars((string) $fb['oauth_uri']) ?></div>
          <button type="button" class="wa-copy-btn" data-copy="#wa-url-oauth">Copier</button>
        </div>
        <div class="wa-url">
          <div class="k">URI OAuth Instagram (Facebook Login → Valid OAuth Redirect URIs)</div>
          <div class="u" id="wa-url-ig"><?= htmlspecialchars((string) $fb['ig_oauth_uri']) ?></div>
          <button type="button" class="wa-copy-btn" data-copy="#wa-url-ig">Copier</button>
        </div>
        <div class="wa-url">
          <div class="k">Callback webhook (messages entrants)</div>
          <div class="u" id="wa-url-hook"><?= htmlspecialchars((string) $fb['webhook_url']) ?></div>
          <button type="button" class="wa-copy-btn" data-copy="#wa-url-hook">Copier</button>
        </div>
        <div class="wa-url">
          <div class="k">Verify token (à coller dans Meta → WhatsApp → Configuration)</div>
          <input type="text" id="wa-meta-verify" readonly value="<?= htmlspecialchars((string) $fb['webhook_verify_token']) ?>" style="margin-top:.35rem;width:100%;border:1.5px solid #e2e8f0;border-radius:.65rem;padding:.5rem .7rem;font-weight:750" />
          <button type="button" class="wa-copy-btn" id="wa-copy-verify">Copier le jeton complet</button>
          <button type="button" class="wa-regen-btn" id="wa-meta-regen-token"><i class="fa-solid fa-rotate"></i> Régénérer le jeton</button>
          <span id="wa-meta-verify-len" class="wa-meta-verify-len"></span>
          <p style="margin:.55rem 0 0;font-size:.75rem;color:#64748b;font-weight:650;line-height:1.4;">
            Dans Meta, collez <strong>exactement</strong> le jeton ci-dessus (bouton Copier), puis Vérifier et enregistrer.
            Si Meta affiche « Accès restreint à l’API », cliquez d’abord <strong>Voir les actions requises</strong>.
          </p>
        </div>
      </div>
    </div>
  </div>
  <script>
  (function () {
    var BOOT = <?= json_encode($fb, JSON_UNESCAPED_UNICODE) ?>;
    function el(id) { return document.getElementById(id); }
    function flash(msg, ok) {
      if (window.pfApiFlash) window.pfApiFlash(msg, ok);
    }
    var toastVeil = el('fb-toast-veil');
    if (toastVeil) {
      toastVeil.addEventListener('click', function (e) {
        if (e.target === toastVeil) flash('', true);
      });
    }
    function post(action, extra) {
      var fd = new FormData();
      fd.append('ajax', action);
      Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k] == null ? '' : String(extra[k])); });
      return fetch('api.php?p=facebook', { method: 'POST', body: fd, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json(); });
    }
    document.querySelectorAll('.fb-fold-toggle').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var block = btn.closest('.fb-fold');
        if (!block) return;
        var closed = block.getAttribute('data-collapsed') !== '1';
        block.setAttribute('data-collapsed', closed ? '1' : '0');
        btn.setAttribute('aria-expanded', closed ? 'false' : 'true');
      });
    });
    function bindEye(btnId, inputId) {
      var btn = el(btnId), input = el(inputId);
      if (!btn || !input) return;
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        input.type = input.type === 'password' ? 'text' : 'password';
        var ico = btn.querySelector('i');
        if (ico) ico.className = input.type === 'password' ? 'fa-solid fa-eye' : 'fa-solid fa-eye-slash';
      });
    }
    bindEye('wa-meta-secret-toggle', 'wa-meta-app-secret');
    bindEye('wa-cloud-token-toggle', 'wa-cloud-token');
    function paintPhones(list) {
      var box = el('wa-cloud-portfolio');
      var hint = el('wa-cloud-portfolio-hint');
      var nEl = el('fb-st-n');
      list = Array.isArray(list) ? list : [];
      if (nEl) nEl.textContent = String(list.length);
      if (!box) return;
      box.innerHTML = list.map(function (p) {
        var num = String(p.display || p.number || '');
        var id = String(p.id || '');
        var name = String(p.verified_name || p.name || 'Paisible Fly - Agency');
        return '<div class="wa-phone"><div class="top"><span class="num">'+num.replace(/</g,'')+'</span>'
          + '<span class="wa-badge prod">Production / page</span>'
          + '<span class="wa-badge keyna">Keyna active</span></div>'
          + '<div class="meta">ID '+id.replace(/</g,'')+'</div>'
          + '<div class="name">'+name.replace(/</g,'')+'</div></div>';
      }).join('');
      if (hint) hint.textContent = list.length
        ? (list.length + ' numéro(s) — Keyna répond sur chacun (y compris page Facebook si lié au même WABA / jeton).')
        : 'Aucun numéro enregistré.';
    }
    function paintVerify(tok) {
      var inp = el('wa-meta-verify');
      var len = el('wa-meta-verify-len');
      tok = String(tok || '');
      if (inp) inp.value = tok;
      if (len) {
        len.textContent = tok ? (tok.length + ' caractères — prêt à coller') : '';
        len.style.color = tok.length === 32 ? '#15803d' : '#b45309';
      }
    }
    paintPhones(BOOT.phones || []);
    paintVerify(BOOT.webhook_verify_token || '');
    function copyText(text, btn) {
      if (!text) return;
      var done = function () {
        if (btn) { var old = btn.textContent; btn.textContent = 'Copié'; setTimeout(function () { btn.textContent = old; }, 1200); }
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done).catch(function () {
          var t = document.createElement('textarea'); t.value = text; document.body.appendChild(t); t.select(); document.execCommand('copy'); document.body.removeChild(t); done();
        });
      }
    }
    document.querySelectorAll('.wa-copy-btn[data-copy]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var n = document.querySelector(btn.getAttribute('data-copy'));
        copyText(n ? (n.textContent || n.value || '') : '', btn);
      });
    });
    var copyV = el('wa-copy-verify');
    if (copyV) copyV.addEventListener('click', function () { copyText((el('wa-meta-verify') && el('wa-meta-verify').value) || '', copyV); });
    var saveApp = el('wa-meta-save');
    if (saveApp) saveApp.addEventListener('click', function () {
      if (window.__pfFbBusy) return;
      window.__pfFbBusy = 1;
      var busy = el('wa-api-busy');
      if (busy) busy.style.display = 'block';
      post('whatsapp_meta_save_app', {
        app_id: (el('wa-meta-app-id') && el('wa-meta-app-id').value) || '',
        app_secret: (el('wa-meta-app-secret') && el('wa-meta-app-secret').value) || '',
        config_id: (el('wa-meta-config-id') && el('wa-meta-config-id').value) || ''
      }).then(function (j) {
        flash((j && j.message) || ((j && j.success) ? 'Enregistré.' : 'Impossible d’enregistrer.'), !!(j && j.success));
        if (j && j.app_id && el('fb-st-app')) el('fb-st-app').textContent = j.app_id;
        if (j && j.webhook_verify_token) paintVerify(j.webhook_verify_token);
      }).catch(function () { flash('Erreur réseau.', false); })
        .then(function () { window.__pfFbBusy = 0; if (busy) busy.style.display = 'none'; });
    });
    var saveCloud = el('wa-cloud-save');
    if (saveCloud) saveCloud.addEventListener('click', function () {
      if (window.__pfFbBusy) return;
      window.__pfFbBusy = 1;
      var busy = el('wa-cloud-busy');
      if (busy) busy.style.display = 'block';
      post('whatsapp_meta_save_cloud', {
        waba_id: (el('wa-cloud-waba') && el('wa-cloud-waba').value) || '',
        phone_live_id: (el('wa-cloud-phone-live') && el('wa-cloud-phone-live').value) || '',
        phone_page_id: (el('wa-cloud-phone-page') && el('wa-cloud-phone-page').value) || '',
        display_live: (el('wa-cloud-display-live') && el('wa-cloud-display-live').value) || '',
        display_page: (el('wa-cloud-display-page') && el('wa-cloud-display-page').value) || '',
        access_token: (el('wa-cloud-token') && el('wa-cloud-token').value) || ''
      }).then(function (j) {
        flash((j && j.message) || 'Enregistré.', !!(j && j.success !== false));
        if (j && j.phones) paintPhones(j.phones);
      }).catch(function () { flash('Erreur réseau.', false); })
        .then(function () { window.__pfFbBusy = 0; if (busy) busy.style.display = 'none'; });
    });
    var refresh = el('wa-cloud-refresh-phones');
    if (refresh) refresh.addEventListener('click', function () {
      if (window.__pfFbBusy) return;
      window.__pfFbBusy = 1;
      post('whatsapp_meta_refresh_phones', { force: '1' }).then(function (j) {
        if (j && j.phones) paintPhones(j.phones);
        var hint = el('wa-cloud-portfolio-hint');
        if (hint) hint.textContent = (j && j.message) || '';
      }).catch(function () {})
        .then(function () { window.__pfFbBusy = 0; });
    });
    var regen = el('wa-meta-regen-token');
    if (regen) regen.addEventListener('click', function () {
      if (!confirm('Régénérer le verify token ? Il faudra le recopier dans Meta.')) return;
      post('whatsapp_meta_regen_token', {}).then(function (j) {
        if (j && j.webhook_verify_token) paintVerify(j.webhook_verify_token);
        flash((j && j.message) || 'Jeton régénéré.', true);
      });
    });
  })();
  </script>
<?php
} elseif ($pageApi === 'infobip') {
    $baseShow = (string) ($ibUi['base_url'] ?? '');
    $senderShow = (string) ($ibUi['sender'] ?? 'PaisibleFly');
    $keyShow = (string) ($ibUi['api_key_value'] ?? '');
    $balLabel = (string) ($ibUi['balance_label'] ?? '—');
    if ($balLabel === '') {
        $balLabel = '—';
    }
    $balErr = (string) ($ibUi['balance_error'] ?? '');
    ?>
  <div class="infobip-card" id="infobip-card">
    <div id="fb-toast-veil" class="fb-toast-veil" hidden>
      <div id="fb-toast" class="fb-toast" role="status"></div>
    </div>
    <h2><i class="fa-solid fa-comment-sms" style="color:#ff5a00"></i> Infobip</h2>
    <p class="sub">SMS + tokens WebRTC (Base URL + API Key). Pour les appels : scopes <strong>webrtc:manage</strong> et <strong>webrtc:identity:manage</strong>.</p>

    <div class="infobip-balance">
      <div class="infobip-balance-left">
        <div class="infobip-balance-label"><i class="fa-solid fa-wallet"></i> Crédits / solde</div>
        <div class="infobip-balance-value" id="infobip-balance-value"><?= htmlspecialchars($balLabel) ?></div>
      </div>
      <div class="infobip-balance-actions">
        <a class="infobip-balance-portal" href="https://portal.infobip.com/login" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-arrow-up-right-from-square"></i> Portail Infobip</a>
        <button type="button" class="infobip-balance-refresh" id="infobip-balance-refresh"><i class="fa-solid fa-rotate"></i> Actualiser</button>
      </div>
    </div>
    <p class="infobip-balance-hint" id="infobip-balance-hint"><?php
    if ($balErr !== '') {
        echo htmlspecialchars($balErr);
    } else {
        echo 'Pour afficher le solde, la clé API Infobip doit inclure le scope account-management:manage (portail Infobip → Developer Tools → API Keys). Alertes automatiques à 5 USD et 3 USD.';
    }
    ?></p>
    <div class="infobip-err<?= $baseShow === '' ? ' is-on' : '' ?>" id="infobip-url-err">Indiquez la Base URL Infobip.</div>

    <div class="infobip-fields">
      <div>
        <label for="ib-base-url">Base URL</label>
        <div class="pf-key-wrap">
          <input type="text" id="ib-base-url" autocomplete="off" value="<?= htmlspecialchars($baseShow) ?>" placeholder="xxxx.api.infobip.com" />
          <button type="button" class="pf-key-toggle" id="ib-base-eye" title="Afficher / masquer"><i class="fa-solid fa-eye"></i></button>
        </div>
      </div>
      <div>
        <label for="ib-sender">Expéditeur (From)</label>
        <input type="text" id="ib-sender" autocomplete="off" value="<?= htmlspecialchars($senderShow !== '' ? $senderShow : 'PaisibleFly') ?>" />
      </div>
      <div class="wide">
        <label for="ib-api-key">API Key</label>
        <div class="pf-key-wrap">
          <input type="password" id="ib-api-key" autocomplete="off" value="<?= htmlspecialchars($keyShow) ?>" placeholder="Collez ici la nouvelle clé API" />
          <button type="button" class="pf-key-toggle" id="ib-key-eye" title="Afficher / masquer"><i class="fa-solid fa-eye"></i></button>
        </div>
        <p class="hint">Collez un nouveau code, cliquez sur l’œil pour le voir, puis Enregistrer.</p>
      </div>
    </div>
    <div class="wa-meta-actions">
      <button type="button" class="btn-save" id="ib-save"><i class="fa-solid fa-floppy-disk"></i> Enregistrer</button>
    </div>

    <div class="infobip-rtc">
      <h3><i class="fa-solid fa-phone" style="color:#ff5a00"></i> RTC — tokens de test</h3>
      <p>Étape 1 : vérifie que le compte Infobip peut émettre des tokens WebRTC (sans brancher encore le SDK dans l’appel Keyna).</p>
      <div class="infobip-fields">
        <div>
          <label for="ib-visitor">ID visiteur (test)</label>
          <input type="text" id="ib-visitor" value="demo_visitor" />
        </div>
        <div>
          <label for="ib-agent">ID agent (test)</label>
          <input type="text" id="ib-agent" value="demo_agent" />
        </div>
      </div>
      <div class="wa-meta-actions">
        <button type="button" class="btn-save" id="ib-rtc-gen"><i class="fa-solid fa-key"></i> Générer paire de tokens</button>
      </div>
    </div>
  </div>
  <script>
  (function () {
    function el(id) { return document.getElementById(id); }
    function flash(msg, ok) {
      if (window.pfApiFlash) window.pfApiFlash(msg, ok);
    }
    var veil = el('fb-toast-veil');
    if (veil) veil.addEventListener('click', function (e) { if (e.target === veil) flash('', true); });
    function post(action, extra) {
      var fd = new FormData();
      fd.append('ajax', action);
      Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k] == null ? '' : String(extra[k])); });
      return fetch('api.php?p=infobip', { method: 'POST', body: fd, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json(); });
    }
    function bindEye(btnId, inputId) {
      var btn = el(btnId), input = el(inputId);
      if (!btn || !input) return;
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        input.type = input.type === 'password' ? 'text' : 'password';
        var ico = btn.querySelector('i');
        if (ico) ico.className = input.type === 'password' ? 'fa-solid fa-eye' : 'fa-solid fa-eye-slash';
      });
    }
    bindEye('ib-base-eye', 'ib-base-url');
    bindEye('ib-key-eye', 'ib-api-key');
    function paintBal(j) {
      var val = el('infobip-balance-value');
      var hint = el('infobip-balance-hint');
      var label = (j && (j.balance_label || (j.balance && j.balance.label))) || '';
      if (val && label) val.textContent = label;
      if (hint && j) {
        if (j.balance_ok) hint.textContent = 'Solde lu sur Infobip. Alertes automatiques à 5 USD et 3 USD.';
        else if (j.balance_error) hint.textContent = j.balance_error;
      }
    }
    function loadBalance() {
      var val = el('infobip-balance-value');
      if (val && (val.textContent === '—' || val.textContent === '')) val.textContent = '…';
      post('infobip_balance', {}).then(function (j) { paintBal(j); }).catch(function () {});
    }
    loadBalance();
    var ref = el('infobip-balance-refresh');
    if (ref) ref.addEventListener('click', function () { loadBalance(); });
    var save = el('ib-save');
    if (save) save.addEventListener('click', function () {
      var base = ((el('ib-base-url') && el('ib-base-url').value) || '').trim();
      var err = el('infobip-url-err');
      if (err) err.classList.toggle('is-on', base === '');
      if (base === '') {
        flash('Indiquez la Base URL Infobip.', false);
        return;
      }
      post('infobip_save', {
        base_url: base,
        sender: (el('ib-sender') && el('ib-sender').value) || '',
        api_key: (el('ib-api-key') && el('ib-api-key').value) || ''
      }).then(function (j) {
        flash((j && j.message) || (j && j.success ? 'Identifiants Infobip enregistrés.' : 'Impossible d’enregistrer.'), !!(j && j.success));
        paintBal(j || {});
      }).catch(function () { flash('Erreur réseau.', false); });
    });
    var gen = el('ib-rtc-gen');
    if (gen) gen.addEventListener('click', function () {
      post('infobip_rtc_test', {
        visitor_id: (el('ib-visitor') && el('ib-visitor').value) || 'demo_visitor',
        agent_id: (el('ib-agent') && el('ib-agent').value) || 'demo_agent'
      }).then(function (j) {
        flash((j && j.message) || (j && j.success ? 'Paire de tokens WebRTC générée.' : 'Tokens non générés.'), !!(j && j.success));
      }).catch(function () { flash('Erreur réseau.', false); });
    });
  })();
  </script>
<?php
} elseif ($pageApi === 'openai') {
    $oa = $oaUi;
    $models = array('gpt-4o-mini', 'gpt-4o', 'gpt-4.1-mini', 'gpt-4.1', 'gpt-4-turbo', 'o4-mini');
    $sttModels = array('whisper-1', 'gpt-4o-mini-transcribe', 'gpt-4o-transcribe');
    if (!empty($oa['chat_model']) && !in_array($oa['chat_model'], $models, true)) {
        $models[] = $oa['chat_model'];
    }
    if (!empty($oa['stt_model']) && !in_array($oa['stt_model'], $sttModels, true)) {
        $sttModels[] = $oa['stt_model'];
    }
    ?>
  <div class="oa-card" id="openai-card">
    <div id="fb-toast-veil" class="fb-toast-veil" hidden>
      <div id="fb-toast" class="fb-toast" role="status"></div>
    </div>
    <h2><i class="fa-solid fa-brain" style="color:#10a37f"></i> OpenAI</h2>
    <p class="sub">Clés API partagées pour Agent AI et le chat assistance. La base de connaissance se remplit dans Intégrations → Agent AI.</p>
    <div class="oa-grid">
      <div>
        <label for="openai-provider">Fournisseur LLM</label>
        <select id="openai-provider">
          <option value="openai"<?= (($oa['provider'] ?? '') === 'openai') ? ' selected' : '' ?>>OpenAI</option>
          <option value="azure"<?= (($oa['provider'] ?? '') === 'azure') ? ' selected' : '' ?>>Azure OpenAI</option>
          <option value="compatible"<?= (($oa['provider'] ?? '') === 'compatible') ? ' selected' : '' ?>>Compatible OpenAI</option>
        </select>
      </div>
      <div>
        <label for="openai-org">Organization ID (optionnel)</label>
        <input type="text" id="openai-org" autocomplete="off" placeholder="org-..." value="<?= htmlspecialchars((string) ($oa['org_id'] ?? '')) ?>" />
      </div>
      <div class="wide">
        <label for="openai-api-key">Clé API (LLM)</label>
        <div class="pf-key-wrap">
          <input type="text" id="openai-api-key" autocomplete="off" spellcheck="false" placeholder="sk-..." value="<?= htmlspecialchars((string) ($oa['api_key_value'] ?? '')) ?>" />
          <button type="button" class="pf-key-toggle" id="openai-key-toggle" title="Afficher / masquer"><i class="fa-solid fa-eye"></i></button>
        </div>
        <p class="hint"><?php
            $oaKey = trim((string) ($oa['api_key_value'] ?? ''));
            if ($oaKey !== '') {
                echo 'Enregistrée sur le serveur · se termine par <strong>' . htmlspecialchars(substr($oaKey, -4)) . '</strong>.';
            } else {
                echo 'Collez la clé sk-… puis Enregistrer. Elle doit rester après actualisation.';
            }
        ?></p>
      </div>
      <div class="wide">
        <label for="openai-base-url">Base URL / Endpoint (optionnel)</label>
        <input type="text" id="openai-base-url" autocomplete="off" placeholder="https://api.openai.com/v1" value="<?= htmlspecialchars((string) ($oa['base_url'] ?? '')) ?>" />
      </div>
      <div>
        <label for="openai-chat-model">Modèle chat</label>
        <select id="openai-chat-model">
          <?php foreach ($models as $m) { ?>
            <option value="<?= htmlspecialchars($m) ?>"<?= (($oa['chat_model'] ?? '') === $m) ? ' selected' : '' ?>><?= htmlspecialchars($m) ?></option>
          <?php } ?>
        </select>
      </div>
      <div>
        <label for="openai-temperature">Température (0–2)</label>
        <input type="text" id="openai-temperature" inputmode="decimal" value="<?= htmlspecialchars((string) ($oa['temperature'] ?? '0.4')) ?>" />
      </div>
      <div>
        <label for="openai-max-tokens">Max tokens</label>
        <input type="text" id="openai-max-tokens" inputmode="numeric" value="<?= htmlspecialchars((string) ($oa['max_tokens'] ?? '1200')) ?>" />
      </div>
      <div>
        <label for="openai-stt-provider">Fournisseur STT</label>
        <select id="openai-stt-provider">
          <option value="openai"<?= (($oa['stt_provider'] ?? '') === 'openai') ? ' selected' : '' ?>>OpenAI Whisper</option>
          <option value="groq"<?= (($oa['stt_provider'] ?? '') === 'groq') ? ' selected' : '' ?>>Groq</option>
        </select>
      </div>
      <div class="wide">
        <label for="openai-stt-model">Modèle STT</label>
        <input type="text" id="openai-stt-model" list="oa-stt-list" value="<?= htmlspecialchars((string) ($oa['stt_model'] ?? 'whisper-1')) ?>" />
        <datalist id="oa-stt-list">
          <?php foreach ($sttModels as $m) { ?>
            <option value="<?= htmlspecialchars($m) ?>"></option>
          <?php } ?>
        </datalist>
      </div>
      <div class="wide">
        <label for="openai-stt-key">Clé API STT (optionnel)</label>
        <div class="pf-key-wrap">
          <input type="text" id="openai-stt-key" autocomplete="off" spellcheck="false" placeholder="Laissez vide = même clé LLM" value="<?= htmlspecialchars((string) ($oa['stt_api_key_value'] ?? '')) ?>" />
          <button type="button" class="pf-key-toggle" id="openai-stt-toggle" title="Afficher / masquer"><i class="fa-solid fa-eye"></i></button>
        </div>
        <p class="hint"><?php
            $oaStt = trim((string) ($oa['stt_api_key_value'] ?? ''));
            echo $oaStt !== ''
                ? ('STT enregistrée · se termine par <strong>' . htmlspecialchars(substr($oaStt, -4)) . '</strong>.')
                : 'Optionnel. Vide = la clé LLM. Ne pas mettre le mot de passe admin.';
        ?></p>
      </div>
    </div>
    <div class="oa-actions">
      <button type="button" class="btn-save" id="openai-save"><i class="fa-solid fa-floppy-disk"></i> Enregistrer</button>
      <a class="btn-ai" href="/integrations.php?p=agentai"><i class="fa-solid fa-robot"></i> Agent AI</a>
    </div>
  </div>
  <script>
  (function () {
    function el(id) { return document.getElementById(id); }
    function flash(msg, ok) {
      if (window.pfApiFlash) window.pfApiFlash(msg, ok);
    }
    var veil = el('fb-toast-veil');
    if (veil) veil.addEventListener('click', function (e) { if (e.target === veil) flash('', true); });
    function post(action, extra) {
      var fd = new FormData();
      fd.append('ajax', action);
      Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k] == null ? '' : String(extra[k])); });
      return fetch('api.php?p=openai', { method: 'POST', body: fd, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json(); });
    }
    function bindEye(btnId, inputId) {
      var btn = el(btnId), input = el(inputId);
      if (!btn || !input) return;
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        input.type = input.type === 'password' ? 'text' : 'password';
        var ico = btn.querySelector('i');
        if (ico) ico.className = input.type === 'password' ? 'fa-solid fa-eye' : 'fa-solid fa-eye-slash';
      });
    }
    bindEye('openai-key-toggle', 'openai-api-key');
    bindEye('openai-stt-toggle', 'openai-stt-key');
    var saved = <?= json_encode(array(
        'api_key_value' => (string) ($oa['api_key_value'] ?? ''),
        'stt_api_key_value' => (string) ($oa['stt_api_key_value'] ?? ''),
        'org_id' => (string) ($oa['org_id'] ?? ''),
        'base_url' => (string) ($oa['base_url'] ?? ''),
        'chat_model' => (string) ($oa['chat_model'] ?? 'gpt-4o-mini'),
        'temperature' => (string) ($oa['temperature'] ?? '0.4'),
        'max_tokens' => (string) ($oa['max_tokens'] ?? '1200'),
        'provider' => (string) ($oa['provider'] ?? 'openai'),
        'stt_provider' => (string) ($oa['stt_provider'] ?? 'openai'),
        'stt_model' => (string) ($oa['stt_model'] ?? 'whisper-1'),
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    function applySaved(src) {
      src = src || saved;
      function set(id, v) { if (el(id) && v != null) el(id).value = String(v); }
      set('openai-api-key', src.api_key_value || '');
      set('openai-stt-key', src.stt_api_key_value || '');
      set('openai-org', src.org_id || '');
      set('openai-base-url', src.base_url || '');
      set('openai-chat-model', src.chat_model || 'gpt-4o-mini');
      set('openai-temperature', src.temperature || '0.4');
      set('openai-max-tokens', src.max_tokens || '1200');
      set('openai-provider', src.provider || 'openai');
      set('openai-stt-provider', src.stt_provider || 'openai');
      set('openai-stt-model', src.stt_model || 'whisper-1');
    }
    applySaved(saved);
    window.addEventListener('pageshow', function () { applySaved(saved); });
    var save = el('openai-save');
    if (save) save.addEventListener('click', function () {
      post('openai_save', {
        provider: (el('openai-provider') && el('openai-provider').value) || 'openai',
        org_id: (el('openai-org') && el('openai-org').value) || '',
        api_key: (el('openai-api-key') && el('openai-api-key').value) || '',
        base_url: (el('openai-base-url') && el('openai-base-url').value) || '',
        chat_model: (el('openai-chat-model') && el('openai-chat-model').value) || '',
        temperature: (el('openai-temperature') && el('openai-temperature').value) || '0.4',
        max_tokens: (el('openai-max-tokens') && el('openai-max-tokens').value) || '1200',
        stt_provider: (el('openai-stt-provider') && el('openai-stt-provider').value) || 'openai',
        stt_model: (el('openai-stt-model') && el('openai-stt-model').value) || 'whisper-1',
        stt_api_key: (el('openai-stt-key') && el('openai-stt-key').value) || ''
      }).then(function (j) {
        if (j) {
          saved.api_key_value = j.api_key_value || '';
          saved.stt_api_key_value = j.stt_api_key_value || '';
          applySaved(saved);
        }
        flash((j && j.message) || (j && j.success ? 'Paramètres OpenAI enregistrés.' : 'Impossible d’enregistrer.'), !!(j && j.success));
      }).catch(function () { flash('Erreur réseau.', false); });
    });
  })();
  </script>
<?php
} elseif ($pageApi === 'tiktok') {
    $t = is_array($ttUi) ? $ttUi : array();
    $ttConnected = !empty($t['connected']);
    ?>
  <div id="fb-toast-veil" class="fb-toast-veil" hidden>
    <div id="fb-toast" class="fb-toast" role="status"></div>
  </div>
  <div class="wa-meta-card" id="tiktok-card">
    <h2><i class="fa-brands fa-tiktok"></i> TikTok</h2>
    <p class="sub">Business Messaging — App ID / Client Key, Secret et OAuth (messages privés Discussion).</p>
    <div class="wa-meta-bm">
      <a href="https://business-api.tiktok.com/portal" target="_blank" rel="noopener"><i class="fa-brands fa-tiktok"></i> TikTok API for Business</a>
      <a href="https://business-api.tiktok.com/portal/bm-api/education-hub" target="_blank" rel="noopener"><i class="fa-solid fa-book"></i> Business Messaging</a>
      <a href="https://developers.tiktok.com/apps" target="_blank" rel="noopener"><i class="fa-solid fa-key"></i> Developers</a>
    </div>
    <p class="tt-warn">Les messages privés exigent une app avec <strong>Business Messaging</strong> approuvé. Une app Login Kit seule (Client Key <code>sbaw…</code>) provoque l’erreur « Invalid app id » et ne remplit pas Discussion.</p>
    <div class="wa-meta-fields">
      <div>
        <label for="tiktok-app-name">Nom de l’application</label>
        <input type="text" id="tiktok-app-name" autocomplete="off" placeholder="Paisible Fly - Agency" value="<?= htmlspecialchars((string) ($t['app_name'] ?? 'Paisible Fly - Agency')) ?>" />
      </div>
      <div>
        <label for="tiktok-scopes">Scopes OAuth</label>
        <input type="text" id="tiktok-scopes" autocomplete="off" placeholder="user.info.basic,message.list.read,…" value="<?= htmlspecialchars((string) ($t['scopes'] ?? '')) ?>" />
        <p class="hint">Séparés par des virgules. Doivent être activés dans l’app TikTok.</p>
      </div>
      <div style="grid-column:1/-1">
        <label for="tiktok-client-key">Client Key</label>
        <input type="text" id="tiktok-client-key" autocomplete="off" placeholder="Votre Client Key" value="<?= htmlspecialchars((string) ($t['client_key'] ?? '')) ?>" />
      </div>
      <div style="grid-column:1/-1">
        <label for="tiktok-client-secret">Client Secret</label>
        <input type="password" id="tiktok-client-secret" autocomplete="new-password" placeholder="<?= !empty($t['client_secret_set']) ? '••••••••••••••••' : 'Votre Client Secret' ?>" />
        <p class="hint">Conservé sur le serveur. Laissez vide pour ne pas le modifier.</p>
      </div>
    </div>
    <div class="wa-meta-actions">
      <button type="button" class="btn-save" id="tiktok-save"><i class="fa-solid fa-lock"></i> Enregistrer</button>
      <button type="button" class="btn-tt" id="tiktok-connect"><i class="fa-brands fa-tiktok"></i> Connecter le compte</button>
      <button type="button" class="btn-reset" id="tiktok-disconnect">Déconnecter</button>
      <button type="button" class="btn-fb" id="tiktok-refresh"><i class="fa-solid fa-rotate"></i> Rafraîchir le jeton</button>
    </div>
    <div class="tt-linked" id="tiktok-linked"<?= $ttConnected ? '' : ' hidden' ?>>
      <div>Statut : <strong id="tiktok-link-status" style="color:#059669"><?= htmlspecialchars((string) ($t['status'] ?? 'Connecté')) ?></strong></div>
      <div>Compte : <strong id="tiktok-display-name"><?= htmlspecialchars((string) (($t['display_name'] ?? '') !== '' ? $t['display_name'] : '—')) ?></strong></div>
      <div>Open ID : <code id="tiktok-open-id" style="font-size:.78rem"><?= htmlspecialchars((string) (($t['open_id'] ?? '') !== '' ? $t['open_id'] : '—')) ?></code></div>
      <div>Scopes accordés : <span id="tiktok-scope-granted"><?= htmlspecialchars((string) (($t['scope_granted'] ?? '') !== '' ? $t['scope_granted'] : '—')) ?></span></div>
      <div>Connecté le : <span id="tiktok-connected-at"><?= htmlspecialchars((string) (($t['connected_at'] ?? '') !== '' ? $t['connected_at'] : '—')) ?></span></div>
    </div>
    <div class="wa-meta-tech" style="margin-top:1.15rem">
      <div class="wa-meta-redir">
        <span class="wa-redir-label">Redirect URI (à coller dans TikTok → Login Kit)</span>
        <strong id="tiktok-redirect">https://paisiblefly.com/tiktok-callback.php</strong>
        <button type="button" class="wa-copy-btn" data-copy="#tiktok-redirect">Copier</button>
      </div>
      <div class="wa-meta-redir">
        <span class="wa-redir-label">Webhook — URL de rappel</span>
        <strong id="tiktok-webhook-url">https://paisiblefly.com/webhook.php</strong>
        <button type="button" class="wa-copy-btn" data-copy="#tiktok-webhook-url">Copier</button>
      </div>
      <p style="margin:.65rem 0 0;font-size:.75rem;color:#64748b;font-weight:650;line-height:1.45">Login Kit : Redirect URI ci-dessus. Webhooks : collez l’URL de rappel dans TikTok → Webhooks (voir aussi <strong>Intégrations → Webhook</strong>).</p>
    </div>
  </div>
  <script>
  (function () {
    function el(id) { return document.getElementById(id); }
    function flash(msg, ok) {
      if (window.pfApiFlash) window.pfApiFlash(msg, ok);
    }
    var veil = el('fb-toast-veil');
    if (veil) veil.addEventListener('click', function (e) { if (e.target === veil) flash('', true); });
    function post(action, extra) {
      var fd = new FormData();
      fd.append('ajax', action);
      Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k] == null ? '' : String(extra[k])); });
      return fetch('api.php?p=tiktok', { method: 'POST', body: fd, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json(); });
    }
    function paint(st) {
      if (!st) return;
      if (el('tiktok-app-name') && st.app_name) el('tiktok-app-name').value = st.app_name;
      if (el('tiktok-scopes') && st.scopes) el('tiktok-scopes').value = st.scopes;
      if (el('tiktok-client-key') && st.client_key) el('tiktok-client-key').value = st.client_key;
      var box = el('tiktok-linked');
      if (box) {
        if (st.connected) box.hidden = false;
        else box.hidden = true;
      }
      if (el('tiktok-link-status')) el('tiktok-link-status').textContent = st.status || (st.connected ? 'Connecté' : 'Non connecté');
      if (el('tiktok-display-name')) el('tiktok-display-name').textContent = st.display_name || '—';
      if (el('tiktok-open-id')) el('tiktok-open-id').textContent = st.open_id || '—';
      if (el('tiktok-scope-granted')) el('tiktok-scope-granted').textContent = st.scope_granted || '—';
      if (el('tiktok-connected-at')) el('tiktok-connected-at').textContent = st.connected_at || '—';
    }
    document.querySelectorAll('.wa-copy-btn[data-copy]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var node = document.querySelector(btn.getAttribute('data-copy'));
        var txt = node ? (node.textContent || '').trim() : '';
        if (!txt) return;
        if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(txt);
        flash('Copié.', true);
      });
    });
    var busy = false;
    el('tiktok-save').addEventListener('click', function () {
      if (busy) return;
      busy = true;
      post('tiktok_save', {
        app_name: (el('tiktok-app-name') && el('tiktok-app-name').value) || '',
        scopes: (el('tiktok-scopes') && el('tiktok-scopes').value) || '',
        client_key: (el('tiktok-client-key') && el('tiktok-client-key').value) || '',
        client_secret: (el('tiktok-client-secret') && el('tiktok-client-secret').value) || ''
      }).then(function (j) {
        if (j && j.success && el('tiktok-client-secret')) el('tiktok-client-secret').value = '';
        paint(j);
        flash((j && j.message) || (j && j.success ? 'Identifiants TikTok enregistrés.' : 'Enregistrement impossible.'), !!(j && j.success));
      }).catch(function () { flash('Erreur réseau.', false); }).then(function () { busy = false; });
    });
    el('tiktok-connect').addEventListener('click', function () {
      if (busy) return;
      busy = true;
      post('tiktok_connect', {
        app_name: (el('tiktok-app-name') && el('tiktok-app-name').value) || '',
        scopes: (el('tiktok-scopes') && el('tiktok-scopes').value) || '',
        client_key: (el('tiktok-client-key') && el('tiktok-client-key').value) || '',
        client_secret: (el('tiktok-client-secret') && el('tiktok-client-secret').value) || ''
      }).then(function (j) {
        if (j && j.success && j.oauth_url) {
          window.location.href = j.oauth_url;
          return;
        }
        flash((j && j.message) || 'Connexion impossible.', false);
      }).catch(function () { flash('Erreur réseau.', false); }).then(function () { busy = false; });
    });
    el('tiktok-disconnect').addEventListener('click', function () {
      if (busy) return;
      busy = true;
      post('tiktok_disconnect', {}).then(function (j) {
        paint(j);
        flash((j && j.message) || (j && j.success ? 'Déconnecté.' : 'Impossible de déconnecter.'), !!(j && j.success));
      }).catch(function () { flash('Erreur réseau.', false); }).then(function () { busy = false; });
    });
    el('tiktok-refresh').addEventListener('click', function () {
      if (busy) return;
      busy = true;
      post('tiktok_refresh', {}).then(function (j) {
        paint(j);
        flash((j && j.message) || (j && j.success ? 'Jeton rafraîchi.' : 'Rafraîchissement impossible.'), !!(j && j.success));
      }).catch(function () { flash('Erreur réseau.', false); }).then(function () { busy = false; });
    });
  })();
  </script>
<?php
} elseif ($pageApi === 'messenger') {
    $m = is_array($msUi) ? $msUi : array();
    ?>
  <div id="fb-toast-veil" class="fb-toast-veil" hidden>
    <div id="fb-toast" class="fb-toast" role="status"></div>
  </div>
  <div class="wa-meta-card" id="ms-api-card">
    <h2><i class="fa-brands fa-facebook-messenger" style="color:#0084ff"></i> Messenger</h2>
    <p class="sub">Messages Messenger et commentaires de la page. Même webhook que WhatsApp. Désactivez l’assistant IA Meta sur la Page.</p>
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
          <p class="hint" style="margin:.2rem 0 0">Lecture du numéro affiché à droite sur la page Facebook.</p>
        </div>
        <strong id="ms-page-wa" style="flex:0 0 auto;font-size:1.2rem;color:#047857;white-space:nowrap"><?= htmlspecialchars((string) ($m['whatsapp_number'] ?? '12063363900')) ?></strong>
      </div>
      <div style="grid-column:1/-1">
        <label for="ms-page-token">Jeton de la Page</label>
        <div class="pf-key-wrap">
          <input type="text" id="ms-page-token" autocomplete="off" placeholder="Générer un token dans Meta, puis collez-le ici" value="<?= htmlspecialchars((string) ($m['page_token'] ?? '')) ?>" />
          <button type="button" class="pf-key-toggle" id="ms-page-token-toggle" title="Afficher / masquer"><i class="fa-solid fa-eye"></i></button>
        </div>
        <p class="hint" id="ms-page-token-hint"><?= !empty($m['page_token_set']) ? 'Jeton enregistré. Laissez vide pour le garder.' : 'Meta → Paramètres de Messenger API → Générer un token sur Paisible Fly - Agency.' ?></p>
      </div>
    </div>
    <div class="wa-meta-actions">
      <button type="button" class="btn-save" id="ms-page-save"><i class="fa-solid fa-floppy-disk"></i> Enregistrer</button>
    </div>
    <div class="fb-fold" data-tone="navy" data-collapsed="1" style="margin-top:1.15rem">
      <button type="button" class="fb-fold-toggle" aria-expanded="false">
        <strong>1 URL de rappel</strong>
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
        <strong>2 Vérifier le token</strong>
        <i class="fa-solid fa-chevron-down fb-chev"></i>
      </button>
      <div class="fb-fold-body">
        <div class="wa-meta-redir">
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
    function flash(msg, ok) { if (window.pfApiFlash) window.pfApiFlash(msg, ok); }
    function post(action, extra) {
      var fd = new FormData();
      fd.append('ajax', action);
      Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k] == null ? '' : String(extra[k])); });
      return fetch('api.php?p=messenger', { method: 'POST', body: fd, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json(); });
    }
    document.querySelectorAll('.fb-fold-toggle').forEach(function (btn) {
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
    document.querySelectorAll('.wa-copy-btn[data-copy]').forEach(function (btn) {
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
    el('ms-page-save').addEventListener('click', function () {
      if (busy) return;
      busy = true;
      post('messenger_save', {
        page_name: (el('ms-page-name') && el('ms-page-name').value) || '',
        page_id: (el('ms-page-id') && el('ms-page-id').value) || '',
        page_token: (el('ms-page-token') && el('ms-page-token').value) || ''
      }).then(function (j) {
        if (j && j.verify_token && el('ms-page-verify')) el('ms-page-verify').value = j.verify_token;
        if (j && j.whatsapp_number && el('ms-page-wa')) el('ms-page-wa').textContent = j.whatsapp_number;
        if (j && j.success && el('ms-page-token-hint')) el('ms-page-token-hint').textContent = 'Jeton enregistré. Laissez vide pour le garder.';
        flash((j && j.message) || (j && j.success ? 'Page Messenger enregistrée.' : 'Enregistrement impossible.'), !!(j && j.success));
      }).catch(function () { flash('Erreur réseau.', false); }).then(function () { busy = false; });
    });
  })();
  </script>
<?php
} elseif ($pageApi === 'instagram') {
    $g = is_array($msUi) ? $msUi : array();
    ?>
  <div id="fb-toast-veil" class="fb-toast-veil" hidden>
    <div id="fb-toast" class="fb-toast" role="status"></div>
  </div>
  <div class="wa-meta-card" id="ig-api-card">
    <h2><i class="fa-brands fa-instagram" style="color:#e1306c"></i> Instagram</h2>
    <p class="sub">Messages Instagram liés à la même page Facebook. Collez l’URL et le jeton dans Meta → Paramètres Instagram.</p>
    <div class="wa-meta-bm">
      <a href="https://developers.facebook.com/apps/" target="_blank" rel="noopener"><i class="fa-brands fa-meta"></i> Meta for Developers</a>
      <a href="https://www.facebook.com/settings?tab=instagram_platform" target="_blank" rel="noopener"><i class="fa-brands fa-instagram"></i> Instagram</a>
    </div>
    <div class="wa-meta-fields">
      <div>
        <label for="ig-page-name">Nom de la Page</label>
        <input type="text" id="ig-page-name" autocomplete="off" value="<?= htmlspecialchars((string) ($g['page_name'] ?? 'Paisible Fly - Agency')) ?>" />
      </div>
      <div>
        <label for="ig-page-id">ID de la Page</label>
        <input type="text" id="ig-page-id" inputmode="numeric" autocomplete="off" value="<?= htmlspecialchars((string) ($g['page_id'] ?? '1053401257857899')) ?>" />
      </div>
      <div style="grid-column:1/-1">
        <label for="ig-page-token">Jeton de la Page</label>
        <div class="pf-key-wrap">
          <input type="text" id="ig-page-token" autocomplete="off" placeholder="Même jeton que Messenger, après Générer un token" value="<?= htmlspecialchars((string) ($g['page_token'] ?? '')) ?>" />
          <button type="button" class="pf-key-toggle" id="ig-page-token-toggle" title="Afficher / masquer"><i class="fa-solid fa-eye"></i></button>
        </div>
        <p class="hint" id="ig-page-token-hint"><?= !empty($g['page_token_set']) ? 'Jeton enregistré. Laissez vide pour le garder.' : 'La page Paisible Fly - Agency (1053401257857899) sert aussi à Instagram. Laissez vide pour garder le jeton déjà enregistré.' ?></p>
      </div>
    </div>
    <div class="wa-meta-actions">
      <button type="button" class="btn-save" id="ig-page-save"><i class="fa-solid fa-floppy-disk"></i> Enregistrer</button>
    </div>
    <div class="fb-fold" data-tone="navy" data-collapsed="1" style="margin-top:1.15rem">
      <button type="button" class="fb-fold-toggle" aria-expanded="false">
        <strong>1 URL de rappel</strong>
        <i class="fa-solid fa-chevron-down fb-chev"></i>
      </button>
      <div class="fb-fold-body">
        <div class="wa-meta-redir">
          <span class="wa-redir-label">URL de rappel (Meta → Paramètres Instagram → Ajouter une URL de rappel)</span>
          <strong id="ig-page-webhook">https://paisiblefly.com/whatsapp-webhook.php</strong>
          <button type="button" class="wa-copy-btn" data-copy="#ig-page-webhook">Copier</button>
        </div>
      </div>
    </div>
    <div class="fb-fold" data-tone="teal" data-collapsed="1">
      <button type="button" class="fb-fold-toggle" aria-expanded="false">
        <strong>2 Vérifier le token</strong>
        <i class="fa-solid fa-chevron-down fb-chev"></i>
      </button>
      <div class="fb-fold-body">
        <div class="wa-meta-redir">
          <span class="wa-redir-label">Vérifier le token</span>
          <input type="text" id="ig-page-verify" readonly value="<?= htmlspecialchars((string) ($g['verify_token'] ?? '')) ?>" style="width:100%;margin-top:.35rem;font-family:ui-monospace,Consolas,monospace;font-size:.78rem;font-weight:800;color:#0b3d6e;border:1px solid #cbd5e1;border-radius:.5rem;padding:.45rem .55rem;background:#fff;" />
          <button type="button" class="wa-copy-btn" data-copy="#ig-page-verify" style="margin-top:.4rem">Copier le jeton</button>
        </div>
      </div>
    </div>
  </div>
  <script>
  (function () {
    function el(id) { return document.getElementById(id); }
    function flash(msg, ok) { if (window.pfApiFlash) window.pfApiFlash(msg, ok); }
    function post(action, extra) {
      var fd = new FormData();
      fd.append('ajax', action);
      Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k] == null ? '' : String(extra[k])); });
      return fetch('api.php?p=instagram', { method: 'POST', body: fd, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json(); });
    }
    document.querySelectorAll('.fb-fold-toggle').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var block = btn.closest('.fb-fold');
        if (!block) return;
        var closed = block.getAttribute('data-collapsed') !== '1';
        block.setAttribute('data-collapsed', closed ? '1' : '0');
        btn.setAttribute('aria-expanded', closed ? 'false' : 'true');
      });
    });
    var tog = el('ig-page-token-toggle'), inp = el('ig-page-token');
    if (tog && inp) {
      tog.addEventListener('click', function (e) {
        e.preventDefault();
        inp.type = inp.type === 'password' ? 'text' : 'password';
        var ico = tog.querySelector('i');
        if (ico) ico.className = inp.type === 'password' ? 'fa-solid fa-eye' : 'fa-solid fa-eye-slash';
      });
    }
    document.querySelectorAll('.wa-copy-btn[data-copy]').forEach(function (btn) {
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
    el('ig-page-save').addEventListener('click', function () {
      if (busy) return;
      busy = true;
      post('instagram_save', {
        page_name: (el('ig-page-name') && el('ig-page-name').value) || '',
        page_id: (el('ig-page-id') && el('ig-page-id').value) || '',
        page_token: (el('ig-page-token') && el('ig-page-token').value) || ''
      }).then(function (j) {
        if (j && j.verify_token && el('ig-page-verify')) el('ig-page-verify').value = j.verify_token;
        if (j && j.success && el('ig-page-token-hint')) el('ig-page-token-hint').textContent = 'Jeton enregistré. Laissez vide pour le garder.';
        flash((j && j.message) || (j && j.success ? 'Page Instagram enregistrée.' : 'Enregistrement impossible.'), !!(j && j.success));
      }).catch(function () { flash('Erreur réseau.', false); }).then(function () { busy = false; });
    });
  })();
  </script>
<?php
}
?>
</div>
<?php require __DIR__ . '/layout/footer.php';
