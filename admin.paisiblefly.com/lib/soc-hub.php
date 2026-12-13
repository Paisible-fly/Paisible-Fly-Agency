<?php
/**
 * AJAX TikTok / Instagram / Messenger — mêmes sources que admin.php.
 */
function pf_sub_soc_platform($raw): string
{
    $p = strtolower(trim((string) $raw));
    return in_array($p, array('tiktok', 'instagram', 'messenger'), true) ? $p : '';
}

function pf_sub_soc_is_window_err($msg): bool
{
    $m = strtolower((string) $msg);
    return strpos($m, '(#10)') !== false
        || strpos($m, 'délai autorisé') !== false
        || strpos($m, 'delai autorise') !== false
        || strpos($m, 'outside of allowed') !== false
        || strpos($m, 'outside the allowed') !== false
        || strpos($m, 'policy-overview') !== false;
}

function pf_sub_soc_graph_send(string $token, string $pageId, string $peer, string $text, string $mode): array
{
    $url = 'https://graph.facebook.com/v21.0/' . ($pageId !== '' ? rawurlencode($pageId) : 'me') . '/messages';
    $body = array(
        'recipient' => array('id' => $peer),
        'message' => array('text' => $text),
        'access_token' => $token,
    );
    if ($mode === 'human') {
        $body['messaging_type'] = 'MESSAGE_TAG';
        $body['tag'] = 'HUMAN_AGENT';
    } else {
        $body['messaging_type'] = 'RESPONSE';
    }
    $ch = curl_init($url);
    if ($ch === false) {
        return array('code' => 0, 'json' => array());
    }
    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($body),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json'),
    ));
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = json_decode((string) $raw, true);
    return array('code' => $code, 'json' => is_array($json) ? $json : array());
}

function pf_sub_soc_store_out(string $platform, string $peer, string $text, string $mid): void
{
    $path = pf_sub_site_root() . '/generated/meta-page-inbox.json';
    $box = is_file($path) ? json_decode((string) @file_get_contents($path), true) : array();
    if (!is_array($box)) {
        $box = array();
    }
    $convs = is_array($box['conversations'] ?? null) ? $box['conversations'] : array();
    $msgs = is_array($box['messages'] ?? null) ? $box['messages'] : array();
    $at = date('c');
    $found = false;
    foreach ($convs as &$c) {
        if (!is_array($c)) {
            continue;
        }
        if ((string) ($c['platform'] ?? '') === $platform && (string) ($c['peer_id'] ?? '') === $peer) {
            $c['last_body'] = $text;
            $c['last_at'] = $at;
            $found = true;
            break;
        }
    }
    unset($c);
    if (!$found) {
        $convs[] = array(
            'platform' => $platform,
            'peer_id' => $peer,
            'name' => $peer,
            'last_body' => $text,
            'last_at' => $at,
            'unread' => 0,
        );
    }
    $msgs[] = array(
        'platform' => $platform,
        'id' => $mid,
        'peer_id' => $peer,
        'from' => $peer,
        'body' => $text,
        'direction' => 'out',
        'created_at' => $at,
        'actor' => 'human',
    );
    if (count($msgs) > 800) {
        $msgs = array_slice($msgs, -800);
    }
    @file_put_contents($path, json_encode(array(
        'conversations' => $convs,
        'messages' => $msgs,
    ), JSON_UNESCAPED_UNICODE), LOCK_EX);
}

function pf_sub_soc_handle_ajax(): void
{
    global $cfg;
    $ajax = (string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '');
    if ($ajax === '') {
        return;
    }
    $root = pf_sub_site_root();
    $cfgLocal = isset($cfg) && is_array($cfg) ? $cfg : array();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }

    $socFile = $root . '/includes/PfSocialInbox.php';
    $metaFile = $root . '/includes/PfMetaPage.php';
    if (is_file($socFile)) {
        require_once $socFile;
    }
    if (is_file($metaFile)) {
        require_once $metaFile;
    }

    try {
        if ($ajax === 'social_status') {
            $platform = pf_sub_soc_platform($_POST['platform'] ?? $_GET['platform'] ?? '');
            $connected = false;
            if ($platform !== '' && class_exists('PfSocialInbox', false) && method_exists('PfSocialInbox', 'isConnected')) {
                $connected = PfSocialInbox::isConnected($platform, $cfgLocal);
            }
            if (($platform === 'messenger' || $platform === 'instagram') && class_exists('PfMetaPage', false)) {
                $st = PfMetaPage::load();
                if (trim((string) ($st['page_token'] ?? $st['page_id'] ?? '')) !== '') {
                    $connected = true;
                }
            }
            echo json_encode(array('success' => true, 'platform' => $platform, 'connected' => $connected), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'social_inbox') {
            $platform = pf_sub_soc_platform($_POST['platform'] ?? $_GET['platform'] ?? '');
            if ($platform === '') {
                echo json_encode(array('success' => false, 'message' => 'Plateforme invalide.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $force = ((string) ($_POST['force'] ?? '') === '1');
            $sync = $platform === 'tiktok' && ((string) ($_POST['sync'] ?? '1') !== '0');
            $pack = array(
                'success' => true,
                'connected' => false,
                'conversations' => array(),
                'messages' => array(),
            );
            if ($platform === 'messenger' && class_exists('PfMetaPage', false)) {
                $pack = PfMetaPage::mergeInbox('messenger', $pack, $force);
            } else {
                if (class_exists('PfSocialInbox', false) && method_exists('PfSocialInbox', 'publicInbox')) {
                    try {
                        $pack = PfSocialInbox::publicInbox($platform, $cfgLocal, $sync, $force);
                    } catch (Throwable $eSoc) {
                        $pack['hint'] = 'Lecture impossible pour le moment.';
                    }
                }
                if (($platform === 'instagram' || $platform === 'messenger') && class_exists('PfMetaPage', false)) {
                    $pack = PfMetaPage::mergeInbox($platform, is_array($pack) ? $pack : array(), $force);
                }
            }
            if (!is_array($pack)) {
                $pack = array('success' => true, 'connected' => false, 'conversations' => array(), 'messages' => array());
            }
            $pack['success'] = true;
            echo json_encode($pack, JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'social_mark_read') {
            $platform = pf_sub_soc_platform($_POST['platform'] ?? '');
            $peerId = trim((string) ($_POST['peer_id'] ?? ''));
            if ($platform === '' || $peerId === '') {
                echo json_encode(array('success' => false, 'message' => 'Paramètres invalides.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            if (class_exists('PfSocialInbox', false) && method_exists('PfSocialInbox', 'markRead')) {
                PfSocialInbox::markRead($platform, $peerId, $cfgLocal);
            }
            if (($platform === 'messenger' || $platform === 'instagram') && class_exists('PfMetaPage', false)) {
                PfMetaPage::markRead($platform, $peerId);
            }
            echo json_encode(array('success' => true), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'meta_page_send') {
            $platform = pf_sub_soc_platform($_POST['platform'] ?? 'messenger');
            if ($platform === '') {
                $platform = 'messenger';
            }
            $peer = trim((string) ($_POST['peer_id'] ?? ''));
            $text = trim((string) ($_POST['text'] ?? ''));
            if ($text === '' && trim((string) ($_POST['text_b64'] ?? '')) !== '') {
                $dec = base64_decode((string) $_POST['text_b64'], true);
                if (is_string($dec) && $dec !== '') {
                    $text = trim($dec);
                }
            }
            if (!class_exists('PfMetaPage', false)) {
                echo json_encode(array('success' => false, 'message' => 'PfMetaPage introuvable.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $res = PfMetaPage::sendText($platform, $peer, $text, 'human');
            if (empty($res['success']) && pf_sub_soc_is_window_err((string) ($res['message'] ?? ''))) {
                $s = PfMetaPage::load();
                $token = trim((string) ($s['page_token'] ?? ''));
                $pageId = preg_replace('/\D+/', '', (string) ($s['page_id'] ?? '')) ?: '';
                $g = pf_sub_soc_graph_send($token, $pageId, $peer, $text, 'human');
                $mid = is_array($g['json']) ? trim((string) ($g['json']['message_id'] ?? '')) : '';
                if ((int) $g['code'] < 400 && $mid !== '') {
                    pf_sub_soc_store_out($platform, $peer, $text, $mid);
                    $res = array('success' => true, 'message' => 'Envoyé.');
                } else {
                    $err = is_array($g['json']) ? trim((string) ($g['json']['error']['message'] ?? '')) : '';
                    $res = array(
                        'success' => false,
                        'message' => $err !== '' ? $err : 'Meta refuse l’envoi hors fenêtre 24 h. Le client doit vous réécrire d’abord.',
                    );
                }
            }
            echo json_encode($res, JSON_UNESCAPED_UNICODE);
            exit;
        }
    } catch (Throwable $e) {
        echo json_encode(array('success' => false, 'message' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
        exit;
    }
}
