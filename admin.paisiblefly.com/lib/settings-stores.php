<?php
/**
 * Paramètres — lecture seule des JSON du site principal (pas les classes lourdes).
 */
if (!function_exists('pf_set_json')) {
    function pf_set_json($path)
    {
        $path = (string) $path;
        if ($path === '' || !is_file($path)) {
            return array();
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        return is_array($raw) ? $raw : array();
    }
}
if (!function_exists('pf_set_mask')) {
    function pf_set_mask($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        $len = strlen($value);
        if ($len <= 8) {
            return '********';
        }
        return substr($value, 0, 4) . '...' . substr($value, -4);
    }
}
if (!function_exists('pf_set_first_json')) {
    function pf_set_first_json($root, $relatives)
    {
        $root = rtrim(str_replace('\\', '/', (string) $root), '/');
        foreach ((array) $relatives as $rel) {
            $pack = pf_set_json($root . '/' . ltrim((string) $rel, '/'));
            if ($pack) {
                return $pack;
            }
        }
        return array();
    }
}
if (!function_exists('pf_set_profile_path')) {
    function pf_set_profile_path($root)
    {
        return rtrim((string) $root, '/\\') . '/generated/admin-profile.json';
    }
}
if (!function_exists('pf_set_profile')) {
    function pf_set_profile($root)
    {
        $file = pf_set_json(pf_set_profile_path($root));
        return array(
            'name' => (string) ($file['name'] ?? $_SESSION['pf_admin_name'] ?? 'Tayler Lundvall'),
            'role' => (string) ($file['role'] ?? $_SESSION['pf_admin_role'] ?? 'Directeur'),
            'email' => (string) ($file['email'] ?? $_SESSION['pf_admin_email'] ?? ''),
            'phone' => (string) ($file['phone'] ?? $_SESSION['pf_admin_phone'] ?? ''),
            'agency' => (string) ($file['agency'] ?? 'Paisible Fly'),
            'photo' => (string) ($file['photo'] ?? 'https://paisiblefly.com/logo.jpg'),
            'user_id' => (string) ($_SESSION['pf_admin_user_id'] ?? ''),
            'last_login' => (string) ($_SESSION['pf_last_login'] ?? ''),
            'is_owner' => !empty($_SESSION['pf_admin_is_owner']),
        );
    }
}
if (!function_exists('pf_set_admin_users')) {
    function pf_set_admin_users($root, $cfg = null)
    {
        $raw = pf_set_first_json($root, array('generated/admin-users.json', 'config/admin-users.json'));
        $list = array();
        if (isset($raw['users']) && is_array($raw['users'])) {
            $list = $raw['users'];
        } elseif ($raw && array_keys($raw) === range(0, count($raw) - 1)) {
            $list = $raw;
        }
        $norm = array();
        $seen = array();
        foreach ($list as $u) {
            if (!is_array($u)) {
                continue;
            }
            $id = (string) ($u['id'] ?? $u['email'] ?? '');
            $email = (string) ($u['email'] ?? '');
            $key = $id !== '' ? $id : $email;
            if ($key !== '' && isset($seen[$key])) {
                continue;
            }
            if ($key !== '') {
                $seen[$key] = true;
            }
            $norm[] = array(
                'id' => $id,
                'name' => (string) ($u['name'] ?? $u['nom'] ?? ''),
                'email' => $email,
                'role' => (string) ($u['role'] ?? $u['fonction'] ?? ''),
                'phone' => (string) ($u['phone'] ?? $u['telephone'] ?? ''),
                'access' => (string) ($u['access'] ?? $u['acces'] ?? ''),
                'active' => !isset($u['active']) || !empty($u['active']),
            );
        }
        return $norm;
    }
}
if (!function_exists('pf_set_wa_status')) {
    function pf_set_wa_status($root)
    {
        $store = pf_set_first_json($root, array('generated/whatsapp-meta.json', 'config/whatsapp-meta.json'));
        $phones = array();
        if (!empty($store['phones']) && is_array($store['phones'])) {
            foreach ($store['phones'] as $p) {
                if (is_array($p)) {
                    $phones[] = array(
                        'label' => (string) ($p['label'] ?? $p['name'] ?? ''),
                        'number' => (string) ($p['number'] ?? $p['display'] ?? $p['phone'] ?? ''),
                        'id' => (string) ($p['phone_number_id'] ?? $p['id'] ?? ''),
                    );
                } elseif (is_string($p) && $p !== '') {
                    $phones[] = array('label' => '', 'number' => $p, 'id' => '');
                }
            }
        }
        if (!$phones && trim((string) ($store['display_phone'] ?? $store['phone'] ?? $store['display_phone_number'] ?? '')) !== '') {
            $phones[] = array(
                'label' => '',
                'number' => (string) ($store['display_phone'] ?? $store['phone'] ?? $store['display_phone_number']),
                'id' => (string) ($store['phone_number_id'] ?? ''),
            );
        }
        return array(
            'ok' => trim((string) ($store['access_token'] ?? '')) !== '' || $phones || trim((string) ($store['app_id'] ?? '')) !== '',
            'app_id' => (string) ($store['app_id'] ?? ''),
            'token_set' => trim((string) ($store['access_token'] ?? '')) !== '',
            'phones' => $phones,
        );
    }
}
if (!function_exists('pf_set_meta_status')) {
    function pf_set_meta_status($root)
    {
        $root = rtrim(str_replace('\\', '/', (string) $root), '/');
        $s = array();
        foreach (array('generated/meta-page.json', 'config/meta-page.json') as $rel) {
            $pack = pf_set_json($root . '/' . $rel);
            if ($pack) {
                $s = array_merge($s, $pack);
            }
        }
        $fb = array();
        foreach (array(
            'generated/facebook.json',
            'config/facebook.json',
            'generated/whatsapp-meta.json',
            'config/whatsapp-meta.json',
        ) as $rel) {
            $pack = pf_set_json($root . '/' . $rel);
            if ($pack) {
                $fb = array_merge($fb, $pack);
            }
        }
        $token = trim((string) ($s['page_token'] ?? $s['access_token'] ?? ''));
        $verify = trim((string) ($s['verify_token'] ?? $fb['webhook_verify_token'] ?? $fb['verify_token'] ?? ''));
        $wa = trim((string) ($s['whatsapp_number'] ?? $s['page_phone'] ?? ''));
        if ($wa === '') {
            $wa = '12063363900';
        }
        $digits = preg_replace('/\D+/', '', $wa) ?: '';
        if (strlen($digits) === 11 && $digits[0] === '1') {
            $wa = '+1 ' . substr($digits, 1, 3) . '-' . substr($digits, 4, 3) . '-' . substr($digits, 7, 4);
        } elseif ($digits !== '' && $wa[0] !== '+') {
            $wa = '+' . $digits;
        }
        $pageId = preg_replace('/\D+/', '', (string) ($s['page_id'] ?? '')) ?: '1053401257857899';
        $pageName = trim((string) ($s['page_name'] ?? '')) ?: 'Paisible Fly - Agency';
        return array(
            'page_id' => $pageId,
            'page_name' => $pageName,
            'page_token_set' => $token !== '',
            'page_token_hint' => $token !== '' ? pf_set_mask($token) : '',
            'verify_token' => $verify,
            'whatsapp_number' => $wa,
            'webhook_url' => 'https://paisiblefly.com/whatsapp-webhook.php',
            'messenger_keyna' => $token !== '' || !empty($s['messenger_keyna']),
            'comment_keyna' => $token !== '' || !empty($s['comment_keyna']),
            'subscribed' => !empty($s['subscribed']),
        );
    }
}
if (!function_exists('pf_set_infobip_status')) {
    function pf_set_infobip_status($root, $cfg = null)
    {
        $c = pf_set_first_json($root, array('generated/infobip.json', 'config/infobip.json'));
        $key = (string) ($c['api_key'] ?? '');
        return array(
            'success' => true,
            'base_url' => (string) ($c['base_url'] ?? ''),
            'sender' => (string) ($c['sender'] ?? $c['from'] ?? 'PaisibleFly'),
            'api_key_set' => $key !== '',
            'api_key_hint' => pf_set_mask($key),
        );
    }
}
if (!function_exists('pf_set_openai')) {
    function pf_set_openai($root)
    {
        $raw = pf_set_first_json($root, array('generated/openai.json', 'config/openai.json'));
        $key = (string) ($raw['api_key'] ?? $raw['key'] ?? '');
        return array(
            'key_set' => $key !== '',
            'key_hint' => pf_set_mask($key),
            'model' => (string) ($raw['model'] ?? $raw['chat_model'] ?? ''),
            'stt_model' => (string) ($raw['stt_model'] ?? $raw['whisper'] ?? ''),
        );
    }
}
if (!function_exists('pf_set_tiktok')) {
    function pf_set_tiktok($root)
    {
        $raw = pf_set_first_json($root, array(
            'generated/tiktok.json',
            'generated/tiktok-login.json',
            'config/tiktok.json',
        ));
        $key = (string) ($raw['client_key'] ?? $raw['app_id'] ?? '');
        $open = (string) ($raw['open_id'] ?? $raw['openid'] ?? '');
        return array(
            'configured' => $key !== '' || $open !== '',
            'client_key_hint' => pf_set_mask($key),
            'open_id' => $open,
            'status' => (string) ($raw['status'] ?? ($open !== '' ? 'lie' : '')),
        );
    }
}
if (!function_exists('pf_set_agentai')) {
    function pf_set_agentai($root, $cfg = null)
    {
        $raw = pf_set_first_json($root, array('generated/agent-ai-pub.json', 'generated/agent-ai.json'));
        return array(
            'enabled' => !empty($raw['enabled']) || !empty($raw['active']),
            'name' => (string) ($raw['name'] ?? $raw['agent_name'] ?? 'Keyna'),
            'model' => (string) ($raw['model'] ?? ''),
            'welcome' => (string) ($raw['welcome'] ?? $raw['welcome_message'] ?? ''),
        );
    }
}
if (!function_exists('pf_set_card')) {
    function pf_set_card($title, $ok, $rows, $okLabel = 'Actif', $koLabel = 'Non lie')
    {
        echo '<div class="set-card">';
        echo '<h3>' . htmlspecialchars((string) $title) . ' <em class="' . ($ok ? 'ok' : '') . '">' . htmlspecialchars($ok ? $okLabel : $koLabel) . '</em></h3>';
        $rows = is_array($rows) ? $rows : array();
        if (!$rows) {
            echo '<p class="hint">Aucune donnee enregistree sur le site principal.</p>';
        } else {
            foreach ($rows as $k => $v) {
                $v = trim((string) $v);
                if ($v === '') {
                    $v = '-';
                }
                echo '<div class="set-row"><span class="k">' . htmlspecialchars((string) $k) . '</span><span class="v">' . htmlspecialchars($v) . '</span></div>';
            }
        }
        echo '</div>';
    }
}
if (!function_exists('pf_set_load_lib')) {
    function pf_set_load_lib($dir)
    {
        return true;
    }
}
