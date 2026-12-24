<?php
declare(strict_types=1);

function pf_work_years(): int
{
    return 60 * 60 * 24 * 365 * 10;
}

function pf_work_https(): bool
{
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    $pfLife = pf_work_years();
    ini_set('session.gc_maxlifetime', (string) $pfLife);
    ini_set('session.cookie_lifetime', (string) $pfLife);
    session_set_cookie_params(array(
        'lifetime' => $pfLife,
        'path' => '/',
        'secure' => pf_work_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ));
    session_start();
}
date_default_timezone_set('Africa/Kinshasa');

function pf_h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function pf_dir(): string
{
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

function pf_users(): array
{
    $file = pf_dir() . '/comptes.json';
    if (!is_file($file)) {
        return array();
    }
    $raw = json_decode((string) @file_get_contents($file), true);
    return is_array($raw) ? $raw : array();
}

function pf_save(array $users): void
{
    @file_put_contents(
        pf_dir() . '/comptes.json',
        json_encode(array_values($users), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        LOCK_EX
    );
    pf_work_sync_comptes($users);
}

function pf_work_touch(string $code): void
{
    $code = pf_norm_code($code);
    if (!pf_code_ok($code)) {
        return;
    }
    $stamp = date('c');
    $now = time();
    $users = pf_users();
    $fresh = false;
    foreach ($users as $i => $row) {
        if (!is_array($row) || pf_norm_code((string) ($row['code'] ?? '')) !== $code) {
            continue;
        }
        $last = strtotime((string) ($row['last_seen'] ?? ''));
        if ($last !== false && ($now - $last) < 20) {
            $fresh = true;
            break;
        }
        $users[$i]['last_seen'] = $stamp;
        pf_save($users);
        break;
    }
    $box = pf_dir() . '/presence.json';
    $all = array();
    if (is_file($box)) {
        $raw = json_decode((string) @file_get_contents($box), true);
        if (is_array($raw)) {
            $all = $raw;
        }
    }
    $all[$code] = array('at' => $fresh ? (string) (($all[$code]['at'] ?? '') ?: $stamp) : $stamp);
    if (!$fresh) {
        @file_put_contents($box, json_encode($all, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
    if ($fresh) {
        return;
    }
    $path = pf_agent_dossier_file($code);
    if ($path === '') {
        return;
    }
    $dossier = json_decode((string) @file_get_contents($path), true);
    if (!is_array($dossier)) {
        return;
    }
    $dossier['work_seen_at'] = $stamp;
    $json = json_encode($dossier, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if (!is_string($json)) {
        return;
    }
    @file_put_contents($path, $json, LOCK_EX);
    $pl = is_array($dossier['payload'] ?? null) ? $dossier['payload'] : array();
    $oe = strtoupper(trim((string) ($dossier['offre_code'] ?? ($pl['offre_code'] ?? ''))));
    if (!preg_match('/^OE-\d{3}-\d{3}$/', $oe)) {
        return;
    }
    $oePath = dirname($path) . '/' . $oe . '.json';
    if ($oePath === $path || !is_file($oePath)) {
        return;
    }
    $oeRow = json_decode((string) @file_get_contents($oePath), true);
    if (!is_array($oeRow) || pf_norm_code((string) ($oeRow['code'] ?? '')) !== $code) {
        return;
    }
    $oeRow['work_seen_at'] = $stamp;
    $oeJson = json_encode($oeRow, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if (is_string($oeJson)) {
        @file_put_contents($oePath, $oeJson, LOCK_EX);
    }
}

function pf_work_stamp_dossier(string $code, string $stamp): void
{
    $code = pf_norm_code($code);
    $ts = strtotime($stamp);
    if (!pf_code_ok($code) || $ts === false) {
        return;
    }
    $iso = date('c', $ts);
    $path = pf_agent_dossier_file($code);
    if ($path === '') {
        return;
    }
    $dossier = json_decode((string) @file_get_contents($path), true);
    if (!is_array($dossier)) {
        return;
    }
    $cur = strtotime((string) ($dossier['work_seen_at'] ?? ''));
    if ($cur !== false && $cur >= $ts) {
        return;
    }
    $dossier['work_seen_at'] = $iso;
    $json = json_encode($dossier, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if (!is_string($json)) {
        return;
    }
    @file_put_contents($path, $json, LOCK_EX);
    $pl = is_array($dossier['payload'] ?? null) ? $dossier['payload'] : array();
    $oe = strtoupper(trim((string) ($dossier['offre_code'] ?? ($pl['offre_code'] ?? ''))));
    if (!preg_match('/^OE-\d{3}-\d{3}$/', $oe)) {
        return;
    }
    $oePath = dirname($path) . '/' . $oe . '.json';
    if ($oePath === $path || !is_file($oePath)) {
        return;
    }
    $oeRow = json_decode((string) @file_get_contents($oePath), true);
    if (!is_array($oeRow) || pf_norm_code((string) ($oeRow['code'] ?? '')) !== $code) {
        return;
    }
    $oeRow['work_seen_at'] = $iso;
    $oeJson = json_encode($oeRow, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if (is_string($oeJson)) {
        @file_put_contents($oePath, $oeJson, LOCK_EX);
    }
}

function pf_work_seed_all(): void
{
    $lock = pf_dir() . '/.seen-seed-2';
    $last = is_file($lock) ? (int) @file_get_contents($lock) : 0;
    if ($last > 0 && (time() - $last) < 60) {
        return;
    }
    @file_put_contents($lock, (string) time());
    $users = pf_users();
    $changed = false;
    $presence = array();
    foreach ($users as $i => $row) {
        if (!is_array($row)) {
            continue;
        }
        $code = pf_norm_code((string) ($row['code'] ?? ''));
        if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $code)) {
            continue;
        }
        $stamp = trim((string) ($row['last_seen'] ?? ''));
        if ($stamp === '') {
            $stamp = trim((string) ($row['created_at'] ?? ''));
            if ($stamp !== '') {
                $users[$i]['last_seen'] = $stamp;
                $changed = true;
            }
        }
        if ($stamp === '') {
            continue;
        }
        $presence[$code] = array('at' => $stamp);
        pf_work_stamp_dossier($code, $stamp);
    }
    if ($presence !== array()) {
        @file_put_contents(pf_dir() . '/presence.json', json_encode($presence, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
    if ($changed) {
        pf_save($users);
    }
}

function pf_norm_code(string $code): string
{
    $code = strtoupper(trim($code));
    return (string) preg_replace('/\s+/', '', $code);
}

function pf_code_ok(string $code): bool
{
    return (bool) preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $code);
}

function pf_find_code(string $code): ?array
{
    $code = pf_norm_code($code);
    foreach (pf_users() as $row) {
        if (is_array($row) && pf_norm_code((string) ($row['code'] ?? '')) === $code) {
            return $row;
        }
    }
    return null;
}

function pf_find_email(string $email): ?array
{
    $email = strtolower(trim($email));
    foreach (pf_users() as $row) {
        if (is_array($row) && strtolower((string) ($row['email'] ?? '')) === $email) {
            return $row;
        }
    }
    return null;
}

function pf_work_row_bags(array $row): array
{
    $bags = array($row);
    if (is_array($row['payload'] ?? null)) {
        $bags[] = $row['payload'];
    }
    return $bags;
}

function pf_work_row_agent(array $row): string
{
    foreach (pf_work_row_bags($row) as $bag) {
        foreach (array('agent_code', 'agent') as $key) {
            $code = pf_norm_code((string) ($bag[$key] ?? ''));
            if (pf_code_ok($code)) {
                return $code;
            }
        }
    }
    return '';
}

function pf_work_row_contact(array $row): array
{
    $email = '';
    $tel = '';
    $adresse = '';
    foreach (pf_work_row_bags($row) as $bag) {
        if ($email === '') {
            foreach (array('email', 'mail', 'courriel') as $key) {
                $value = strtolower(trim((string) ($bag[$key] ?? '')));
                if ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $email = $value;
                    break;
                }
            }
        }
        if ($tel === '') {
            foreach (array('telephone', 'tel', 'phone', 'mobile', 'whatsapp') as $key) {
                $value = trim((string) ($bag[$key] ?? ''));
                $digits = preg_replace('/\D/', '', $value) ?? '';
                if (strlen($digits) >= 8) {
                    $tel = $value;
                    break;
                }
            }
        }
        if ($adresse === '') {
            foreach (array('adresse', 'address', 'adresse_physique') as $key) {
                $value = trim((string) ($bag[$key] ?? ''));
                if ($value !== '') {
                    $adresse = $value;
                    break;
                }
            }
            if ($adresse === '') {
                $parts = array();
                foreach (array('avenue', 'quartier', 'commune', 'ville') as $key) {
                    $value = trim((string) ($bag[$key] ?? ''));
                    if ($value !== '') {
                        $parts[] = $value;
                    }
                }
                $adresse = implode(', ', $parts);
            }
        }
    }
    return array('email' => $email, 'tel' => $tel, 'adresse' => $adresse);
}

function pf_work_row_name(array $row): string
{
    foreach (pf_work_row_bags($row) as $bag) {
        $full = trim((string) ($bag['nom_complet'] ?? ''));
        if ($full !== '') {
            return $full;
        }
        $prenom = trim((string) ($bag['prenom'] ?? ($bag['Prenom'] ?? '')));
        $nom = trim((string) ($bag['nom'] ?? ($bag['Nom'] ?? '')));
        $post = trim((string) ($bag['postnom'] ?? ($bag['PostNom'] ?? '')));
        $built = trim(preg_replace('/\s+/', ' ', $prenom . ' ' . $nom . ' ' . $post) ?? '');
        if ($built !== '') {
            return $built;
        }
    }
    return '';
}

function pf_work_rdv_people(string $agent): array
{
    $agent = pf_norm_code($agent);
    $clients = array();
    $parrains = array();
    $emptyMoi = array('code' => $agent, 'nom' => '', 'email' => '', 'tel' => '', 'adresse' => '');
    if (!pf_code_ok($agent)) {
        return array('clients' => array(), 'parrains' => array(), 'moi' => $emptyMoi);
    }
    pf_work_boot();
    $site = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
    if ($site === '') {
        return array('clients' => array(), 'parrains' => array(), 'moi' => $emptyMoi);
    }
    $dirs = array(
        $site . '/generated/nif',
        $site . '/generated/tombola',
        $site . '/generated/voyage-reservations',
        $site . '/generated/passeport-credit',
        $site . '/generated/passeport-basic',
        $site . '/generated/passeport-standard',
        $site . '/generated/passeport-premium',
        $site . '/generated/passeports',
    );
    foreach ($dirs as $dir) {
        foreach (glob($dir . '/*.json') ?: array() as $file) {
            $base = strtoupper((string) pathinfo($file, PATHINFO_FILENAME));
            if (!preg_match('/^(N|V|TV|PB|PP|PS|PC)-\d{3}-\d{3}$/', $base)) {
                continue;
            }
            $row = json_decode((string) @file_get_contents($file), true);
            if (!is_array($row) || pf_work_row_agent($row) !== $agent) {
                continue;
            }
            $contact = pf_work_row_contact($row);
            $clients[$base] = array('code' => $base, 'nom' => pf_work_row_name($row), 'email' => $contact['email'], 'tel' => $contact['tel'], 'adresse' => $contact['adresse']);
        }
    }
    $jobs = $site . '/generated/jobs';
    foreach (array_merge(glob($jobs . '/OE-*.json') ?: array(), glob($jobs . '/AT-*.json') ?: array(), glob($jobs . '/AB-*.json') ?: array()) as $file) {
        $row = json_decode((string) @file_get_contents($file), true);
        if (!is_array($row)) {
            continue;
        }
        $bags = pf_work_row_bags($row);
        $sponsor = '';
        foreach ($bags as $bag) {
            $sponsor = pf_norm_code((string) ($bag['code_agent'] ?? ''));
            if (pf_code_ok($sponsor)) {
                break;
            }
        }
        if ($sponsor !== $agent) {
            continue;
        }
        $own = pf_norm_code((string) ($row['code'] ?? ''));
        $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        $oe = pf_norm_code((string) ($row['offre_code'] ?? ($pl['offre_code'] ?? '')));
        $show = pf_code_ok($own) ? $own : $oe;
        if ($show === '' || $show === $agent) {
            continue;
        }
        $contact = pf_work_row_contact($row);
        $parrains[$show] = array('code' => $show, 'nom' => pf_work_row_name($row), 'email' => $contact['email'], 'tel' => $contact['tel'], 'adresse' => $contact['adresse']);
    }
    $clients = array_values($clients);
    $parrains = array_values($parrains);
    usort($clients, static function ($a, $b) {
        return strcmp((string) $a['code'], (string) $b['code']);
    });
    usort($parrains, static function ($a, $b) {
        return strcmp((string) $a['code'], (string) $b['code']);
    });
    $me = pf_find_code($agent);
    $profile = pf_work_profile(is_array($me) ? $me : array('code' => $agent));
    $mine = pf_agent_dossier($agent);
    $mineContact = is_array($mine) ? pf_work_row_contact($mine) : array('email' => '', 'tel' => '', 'adresse' => '');
    $moi = array(
        'code' => $agent,
        'nom' => (string) ($profile['nom'] ?? ''),
        'email' => $mineContact['email'] !== '' ? $mineContact['email'] : (string) ($profile['email'] ?? ''),
        'tel' => $mineContact['tel'] !== '' ? $mineContact['tel'] : (string) ($profile['tel'] ?? ''),
        'adresse' => $mineContact['adresse'],
    );
    return array('clients' => $clients, 'parrains' => $parrains, 'moi' => $moi);
}

function pf_mail_mask(string $email): string
{
    $email = strtolower(trim($email));
    $at = strrpos($email, '@');
    if ($at === false || $at < 1) {
        return '';
    }
    $local = substr($email, 0, $at);
    $domain = substr($email, $at);
    $first = substr($local, 0, 1);
    if (strlen($local) < 2) {
        return $first . $domain;
    }
    return $first . '..........' . substr($local, -1) . $domain;
}

function pf_find_pair(string $email, string $code): ?array
{
    $email = strtolower(trim($email));
    $code = pf_norm_code($code);
    foreach (pf_users() as $row) {
        if (!is_array($row)) {
            continue;
        }
        if (strtolower((string) ($row['email'] ?? '')) === $email && pf_norm_code((string) ($row['code'] ?? '')) === $code) {
            return $row;
        }
    }
    return null;
}

function pf_work_origin(): string
{
    $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? 'work.paisiblefly.com')));
    $host = preg_replace('/[^a-z0-9\.\-:]/', '', $host) ?? '';
    if ($host === '') {
        $host = 'work.paisiblefly.com';
    }
    return 'https://' . $host;
}

function pf_reset_load(): array
{
    $file = pf_dir() . '/resets.json';
    if (!is_file($file)) {
        return array();
    }
    $raw = json_decode((string) @file_get_contents($file), true);
    return is_array($raw) ? $raw : array();
}

function pf_reset_save(array $rows): void
{
    $now = time();
    $keep = array();
    foreach ($rows as $row) {
        if (!is_array($row) || (int) ($row['exp'] ?? 0) <= $now) {
            continue;
        }
        $keep[] = $row;
    }
    @file_put_contents(
        pf_dir() . '/resets.json',
        json_encode(array_values($keep), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        LOCK_EX
    );
}

function pf_reset_issue(string $code, string $email): string
{
    $code = pf_norm_code($code);
    $token = bin2hex(random_bytes(32));
    $left = array();
    foreach (pf_reset_load() as $row) {
        if (!is_array($row) || pf_norm_code((string) ($row['code'] ?? '')) === $code) {
            continue;
        }
        $left[] = $row;
    }
    $left[] = array(
        'code' => $code,
        'email' => strtolower(trim($email)),
        'hash' => hash('sha256', $token),
        'exp' => time() + 300,
    );
    pf_reset_save($left);
    return $token;
}

function pf_reset_lookup(string $token): ?array
{
    $token = strtolower(trim($token));
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $hash = hash('sha256', $token);
    $now = time();
    foreach (pf_reset_load() as $row) {
        if (!is_array($row) || (int) ($row['exp'] ?? 0) <= $now) {
            continue;
        }
        if (hash_equals((string) ($row['hash'] ?? ''), $hash)) {
            return $row;
        }
    }
    return null;
}

function pf_reset_take(string $token): void
{
    $token = strtolower(trim($token));
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return;
    }
    $hash = hash('sha256', $token);
    $left = array();
    foreach (pf_reset_load() as $row) {
        if (!is_array($row) || hash_equals((string) ($row['hash'] ?? ''), $hash)) {
            continue;
        }
        $left[] = $row;
    }
    pf_reset_save($left);
}

function pf_mail_line(array $lines): string
{
    $n = count($lines);
    if ($n < 1) {
        return '';
    }
    return (string) $lines[random_int(0, $n - 1)];
}

function pf_mail_reset(string $kind, string $name, string $code, string $href, string $button): string
{
    $nameH = pf_h($name);
    $codeH = pf_h($code);
    $hrefH = pf_h($href);
    $buttonH = pf_h($button);
    $greet = pf_mail_line(array(
        'Bonjour ' . $nameH . ',',
        'Bonjour,',
        'Cher agent,',
    ));
    if ($kind === 'done') {
        $intro = pf_mail_line(array(
            'Votre nouveau mot de passe a été validé et enregistré avec succès pour le compte ' . $codeH . '.',
            'Le mot de passe du compte ' . $codeH . ' vient d’être modifié et enregistré.',
            'La modification du mot de passe du compte ' . $codeH . ' est confirmée et enregistrée.',
        ));
        $extra = pf_mail_line(array(
            'Vous pouvez dès maintenant vous connecter à l’espace de travail avec ce nouveau mot de passe.',
            'La connexion se fait avec le code ' . $codeH . ' et le mot de passe que vous venez d’enregistrer.',
            'Le bouton ci-dessous ramène à la page de connexion de l’espace de travail.',
        ));
    } else {
        $intro = pf_mail_line(array(
            'Votre demande de réinitialisation du mot de passe du compte ' . $codeH . ' a bien été prise en compte.',
            'Nous avons bien enregistré la demande de nouveau mot de passe pour le compte ' . $codeH . '.',
            'La demande concernant le mot de passe du compte ' . $codeH . ' est bien reçue.',
        ));
        $extra = pf_mail_line(array(
            'Le lien ci-dessous expire dans 5 minutes.',
            'Ce lien reste valable pendant 5 minutes seulement.',
            'Passé ce délai de 5 minutes, le lien ne pourra plus être utilisé.',
        ));
    }
    $close = pf_mail_line(array(
        'Cordialement,',
        'Bien à vous,',
        'Avec nos salutations,',
    ));
    $mark = pf_h(bin2hex(random_bytes(8)) . '-' . (string) microtime(true));
    return '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . $buttonH . '</title>'
        . '<style>'
        . '@keyframes pfBadge{0%,100%{transform:scale(1)}50%{transform:scale(1.05)}}'
        . '@keyframes pfCta{0%,100%{box-shadow:0 8px 18px rgba(20,92,40,.28)}50%{box-shadow:0 12px 24px rgba(11,61,110,.32)}}'
        . '.pf-badge{display:inline-block;animation:pfBadge 2.6s ease-in-out infinite}'
        . '.pf-cta{animation:pfCta 2.4s ease-in-out infinite}'
        . '@media (prefers-reduced-motion:reduce){.pf-badge,.pf-cta{animation:none}}'
        . '</style></head>'
        . '<body style="margin:0;padding:24px 12px;background:#eef6f0;font-family:Segoe UI,Roboto,Arial,sans-serif;">'
        . '<!-- pf:' . $mark . ' -->'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">'
        . '<tr><td align="center">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;border-collapse:separate;background:#ffffff;border:1px solid #d7eadc;border-radius:18px;overflow:hidden;box-shadow:0 16px 36px rgba(16,46,24,.12);">'
        . '<tr><td style="height:8px;background:linear-gradient(90deg,#145c28,#3dce6a,#0b3d6e,#f5c542);font-size:0;line-height:0;">&nbsp;</td></tr>'
        . '<tr><td style="padding:28px 26px 24px;">'
        . '<p class="pf-badge" style="margin:0 0 14px;display:inline-block;padding:6px 12px;border-radius:999px;background:linear-gradient(90deg,#145c28,#1f8a3b);color:#ffffff;font-size:12px;font-weight:800;letter-spacing:.08em;">PAISIBLE FLY - AGENCY</p>'
        . '<p style="margin:0 0 12px;font-size:16px;line-height:1.55;color:#16331f;">' . $greet . '</p>'
        . '<p style="margin:0 0 12px;font-size:16px;line-height:1.6;color:#1d3a24;">' . $intro . '</p>'
        . '<p style="margin:0 0 18px;font-size:16px;line-height:1.6;color:#1d3a24;">' . $extra . '</p>'
        . '<p style="margin:0 0 18px;font-size:15px;color:#16331f;"><strong>Compte :</strong> ' . $codeH . '</p>'
        . '<p style="margin:0 0 22px;"><a class="pf-cta" href="' . $hrefH . '" style="display:inline-block;padding:14px 22px;border-radius:12px;background:#0f5c24;color:#ffffff;font-size:16px;font-weight:800;text-decoration:none;box-shadow:0 8px 18px rgba(20,92,40,.28);">' . $buttonH . '</a></p>'
        . '<p style="margin:0 0 4px;font-size:15px;line-height:1.5;color:#3d5a48;">' . $close . '</p>'
        . '<p style="margin:0;font-size:15px;font-weight:700;color:#145c28;">Paisible Fly - Agency</p>'
        . '</td></tr></table></td></tr></table></body></html>';
}

function pf_csrf(): string
{
    if (empty($_SESSION['pf_work_csrf'])) {
        $_SESSION['pf_work_csrf'] = bin2hex(random_bytes(16));
    }
    return (string) $_SESSION['pf_work_csrf'];
}

function pf_csrf_ok(): bool
{
    $sent = (string) ($_POST['csrf'] ?? '');
    $real = (string) ($_SESSION['pf_work_csrf'] ?? '');
    return $sent !== '' && $real !== '' && hash_equals($real, $sent);
}

/** @return array{nom:string,flag:string} */
function pf_work_tombola_pays(string $pays): array
{
    $fold = trim($pays);
    $fold = strtr($fold, array(
        'É' => 'e', 'È' => 'e', 'Ê' => 'e', 'Ë' => 'e',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'À' => 'a', 'Â' => 'a', 'Ä' => 'a',
        'à' => 'a', 'â' => 'a', 'ä' => 'a',
        'Î' => 'i', 'Ï' => 'i', 'î' => 'i', 'ï' => 'i',
        'Ô' => 'o', 'Ö' => 'o', 'ô' => 'o', 'ö' => 'o',
        'Ù' => 'u', 'Û' => 'u', 'Ü' => 'u',
        'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'Ç' => 'c', 'ç' => 'c',
    ));
    $fold = strtolower($fold);
    $map = array(
        'suisse' => array('Suisse', 'ch'),
        'russie' => array('Russie', 'ru'),
        'egypte' => array('Égypte', 'eg'),
        'algerie' => array('Algérie', 'dz'),
        'maroc' => array('Maroc', 'ma'),
        'coree du sud' => array('Corée du Sud', 'kr'),
        'dubai' => array('Japon', 'jp'),
        'japon' => array('Japon', 'jp'),
        'malaisie' => array('Malaisie', 'my'),
        'turquie' => array('Turquie', 'tr'),
        'bresil' => array('Brésil', 'br'),
        'canada' => array('Canada', 'ca'),
    );
    if (isset($map[$fold])) {
        return array('nom' => $map[$fold][0], 'flag' => $map[$fold][1]);
    }
    return array('nom' => trim($pays), 'flag' => '');
}

function pf_work_pay_part_usd(string $type): float
{
    if ($type === 'couple') {
        return 4.42;
    }
    if ($type === 'famille' || $type === 'enfants_uniquement') {
        return 6.63;
    }
    return 2.21;
}

function pf_work_pay_fiche_usd(string $type): float
{
    if ($type === 'couple') {
        return 20.0;
    }
    if ($type === 'famille' || $type === 'enfants_uniquement') {
        return 30.0;
    }
    return 10.0;
}

function pf_work_pay_label(float $amount): string
{
    $amount = round(max(0, $amount), 2);
    $text = number_format($amount, 2, '.', '');
    $bits = explode('.', $text);
    $whole = $bits[0];
    if (strlen($whole) < 2) {
        $whole = str_pad($whole, 2, '0', STR_PAD_LEFT);
    }
    return $whole . '.' . ($bits[1] ?? '00');
}

/** Encaissement : 32,8 % des frais activés sur les dossiers TV de cet agent. */
function pf_work_encaissement(string $agent): float
{
    $agent = strtoupper(trim($agent));
    if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agent)) {
        return 0.0;
    }
    pf_work_boot();
    $root = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
    if ($root === '' || !is_dir($root . '/generated/tombola')) {
        return 0.0;
    }
    $files = glob($root . '/generated/tombola/TV-*.json');
    if (!is_array($files)) {
        return 0.0;
    }
    $sum = 0.0;
    foreach ($files as $file) {
        if (!is_file($file)) {
            continue;
        }
        $raw = @file_get_contents($file);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            continue;
        }
        $payload = is_array($data['payload'] ?? null) ? $data['payload'] : array();
        $owner = '';
        foreach (array($data['agent_code'] ?? '', $payload['agent_code'] ?? '', $payload['agent'] ?? '') as $rawCode) {
            $try = strtoupper(trim((string) $rawCode));
            if (preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $try)) {
                $owner = $try;
                break;
            }
        }
        if ($owner !== $agent) {
            continue;
        }
        $type = strtolower(trim((string) ($payload['type'] ?? 'individuel')));
        $gain = 0.0;
        if (!empty($data['frais_participation_paye'])) {
            $gain += pf_work_pay_part_usd($type) * 0.328;
        }
        if (!empty($data['frais_fiche_paye'])) {
            $gain += pf_work_pay_fiche_usd($type) * 0.328;
        }
        $sum += $gain;
    }
    return round($sum, 2);
}

/** Vrai si cet agent a été parrainé par un autre compte AT ou AB. */
function pf_work_a_parrain(string $agent): bool
{
    $agent = strtoupper(trim($agent));
    if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agent)) {
        return false;
    }
    $row = pf_agent_dossier($agent);
    if (!is_array($row)) {
        return false;
    }
    foreach (pf_work_row_bags($row) as $bag) {
        if (strcasecmp(trim((string) ($bag['parrain'] ?? '')), 'Un Agent') !== 0) {
            continue;
        }
        $sponsor = strtoupper(trim((string) ($bag['code_agent'] ?? '')));
        if (preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $sponsor) && $sponsor !== $agent) {
            return true;
        }
    }
    return false;
}

/** 5 % de l’encaissement quand l’agent a un parrain, sinon 0. */
function pf_work_parrain_usd(string $agent, float $encaissement): float
{
    if (!pf_work_a_parrain($agent)) {
        return 0.0;
    }
    return round(max(0, $encaissement) * 0.05, 2);
}

/** Total net : encaissement moins parrain, puis moins 8 % de ce qui reste. */
function pf_work_net_usd(float $encaissement, float $parrain): float
{
    $reste = round(max(0, $encaissement - $parrain), 2);
    $part = round($reste * 0.08, 2);
    return round(max(0, $reste - $part), 2);
}

/** 10 dossiers ou plus : 100 %. De 6 à 9 : 80 %. De 1 à 5 : 30 %. Aucun : 0 %. */
function pf_work_session_level(int $count): int
{
    if ($count >= 10) {
        return 100;
    }
    if ($count >= 6) {
        return 80;
    }
    if ($count >= 1) {
        return 30;
    }
    return 0;
}

/** Argent : 9 dossiers payés ou plus à 100 %, de 6 à 8 à 80 %, de 1 à 5 à 30 %. */
function pf_work_money_level(int $count): int
{
    if ($count >= 9) {
        return 100;
    }
    if ($count >= 6) {
        return 80;
    }
    if ($count >= 1) {
        return 30;
    }
    return 0;
}

/** Présence approuvée et paiement signalé par l’admin. */
function pf_work_session_encaisse(array $data): bool
{
    $payload = is_array($data['payload'] ?? null) ? $data['payload'] : array();
    $presence = !empty($data['presence_ok']) || !empty($payload['presence_ok']);
    $paid = false;
    foreach (array($data, $payload) as $bag) {
        foreach (array('frais_participation_paye', 'frais_fiche_paye', 'frais_dossier_paye', 'frais_dossier_confirme') as $key) {
            if (!empty($bag[$key])) {
                $paid = true;
            }
        }
        $mails = is_array($bag['mails'] ?? null) ? $bag['mails'] : array();
        if (!empty($mails['frais_admin_verified'])) {
            $paid = true;
        }
    }
    return $presence && $paid;
}

/** Niveaux du mois : dossiers enregistrés, et dossiers payés avec présence approuvée. */
function pf_work_sessions(string $agent, int $year, int $month): array
{
    $agent = strtoupper(trim($agent));
    $dim = 0;
    if ($year >= 2020 && $year <= 2100 && $month >= 1 && $month <= 12) {
        $dim = (int) date('t', strtotime(sprintf('%04d-%02d-01', $year, $month)));
    }
    $zeros = $dim > 0 ? array_fill(0, $dim, 0) : array();
    $empty = array('levels' => $zeros, 'money' => $zeros);
    if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agent) || $dim < 1) {
        return $empty;
    }
    pf_work_boot();
    $root = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
    if ($root === '' || !is_dir($root . '/generated')) {
        return $empty;
    }
    $prefix = '/^(EEC|TV|DV|PB|PP|PS|PC|TC|TA|BH|BB|AV|N|V|B)-\d{3}-\d{3}$/';
    $seen = array();
    $counts = array_fill(0, $dim, 0);
    $paidCounts = array_fill(0, $dim, 0);
    $want = sprintf('%04d-%02d-', $year, $month);
    foreach (glob($root . '/generated/*', GLOB_ONLYDIR) ?: array() as $dir) {
        foreach (glob($dir . '/*.json') ?: array() as $file) {
            $base = strtoupper((string) pathinfo($file, PATHINFO_FILENAME));
            if (!preg_match($prefix, $base) || isset($seen[$base])) {
                continue;
            }
            $seen[$base] = true;
            $raw = @file_get_contents($file);
            $data = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($data)) {
                continue;
            }
            $payload = is_array($data['payload'] ?? null) ? $data['payload'] : array();
            $owner = '';
            foreach (array($data['agent_code'] ?? '', $payload['agent_code'] ?? '', $payload['agent'] ?? '', $data['agent'] ?? '') as $rawCode) {
                $try = strtoupper(trim((string) $rawCode));
                if (preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $try)) {
                    $owner = $try;
                    break;
                }
            }
            if ($owner !== $agent) {
                continue;
            }
            $day = '';
            foreach (array($data['created_at'] ?? '', $data['date_soumission'] ?? '', $payload['created_at'] ?? '') as $stamp) {
                $stamp = trim((string) $stamp);
                if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $stamp, $found)) {
                    $day = $found[1];
                    break;
                }
            }
            if ($day === '' || strpos($day, $want) !== 0) {
                continue;
            }
            $n = (int) substr($day, 8, 2);
            if ($n >= 1 && $n <= $dim) {
                $counts[$n - 1]++;
                if (pf_work_session_encaisse($data)) {
                    $paidCounts[$n - 1]++;
                }
            }
        }
    }
    $levels = array();
    $money = array();
    foreach ($counts as $i => $n) {
        $levels[$i] = pf_work_session_level((int) $n);
        $money[$i] = pf_work_money_level((int) $paidCounts[$i]);
    }
    return array('levels' => $levels, 'money' => $money);
}

/** @return list<array{nom:string,code:string,email:string,tel:string,femme:bool,deadline:int,selected:bool,rejected:bool,pays:string,flag:string}> */
function pf_work_tombola_dossiers(string $agent): array
{
    pf_work_boot();
    $agent = strtoupper(trim($agent));
    if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agent)) {
        return array();
    }
    $root = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
    if ($root === '' || !is_dir($root . '/generated/tombola')) {
        return array();
    }
    $files = glob($root . '/generated/tombola/TV-*.json');
    if (!is_array($files)) {
        return array();
    }
    $rows = array();
    foreach ($files as $file) {
        if (!is_file($file)) {
            continue;
        }
        $raw = @file_get_contents($file);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            continue;
        }
        $paysNow = trim((string) ($data['pays_attribue'] ?? ''));
        $paysFold = strtolower(strtr($paysNow, array('ï' => 'i', 'Ï' => 'i')));
        if ($paysFold === 'dubai') {
            $data['pays_attribue'] = 'Japon';
            $saved = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            if (is_string($saved)) {
                @file_put_contents($file, $saved, LOCK_EX);
            }
        }
        $owner = strtoupper(trim((string) ($data['agent_code'] ?? '')));
        $payload = is_array($data['payload'] ?? null) ? $data['payload'] : array();
        if ($owner === '') {
            $owner = strtoupper(trim((string) ($payload['agent_code'] ?? ($payload['agent'] ?? ''))));
        }
        if ($owner !== $agent) {
            continue;
        }
        $foldSt = static function (string $value): string {
            $value = trim($value);
            $value = strtr($value, array(
                'É' => 'e', 'È' => 'e', 'Ê' => 'e', 'Ë' => 'e',
                'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
                'À' => 'a', 'Â' => 'a', 'à' => 'a', 'â' => 'a',
                'Ù' => 'u', 'Û' => 'u', 'ù' => 'u', 'û' => 'u',
                'Ô' => 'o', 'ô' => 'o', 'Î' => 'i', 'Ï' => 'i', 'î' => 'i', 'ï' => 'i',
                'Ç' => 'c', 'ç' => 'c',
            ));
            return strtolower($value);
        };
        $bloc = $foldSt((string) ($data['tv_bloc'] ?? ''));
        $st = $foldSt((string) ($data['status'] ?? ''));
        $rejected = in_array($bloc, array('refuse', 'rejete'), true)
            || in_array($st, array('refuse', 'rejete', 'non_selectionne'), true);
        $selected = !$rejected && (
            in_array($bloc, array('approuve'), true)
            || in_array($st, array('approuve', 'selectionne'), true)
        );
        $sexe = strtolower(trim((string) ($payload['sexe'] ?? '')));
        $sexe = strtr($sexe, array('é' => 'e', 'è' => 'e', 'ê' => 'e'));
        $created = trim((string) ($data['created_at'] ?? ($data['date_soumission'] ?? '')));
        $ts = strtotime($created);
        $paysInfo = pf_work_tombola_pays((string) ($data['pays_attribue'] ?? ''));
        $rows[] = array(
            'nom' => trim((string) ($data['nom'] ?? ($payload['nom_complet'] ?? ''))),
            'code' => trim((string) ($data['code'] ?? '')),
            'email' => trim((string) ($payload['email'] ?? '')),
            'tel' => trim((string) ($payload['telephone'] ?? '')),
            'femme' => $sexe !== '' && ($sexe[0] === 'f'),
            'deadline' => $ts !== false ? $ts + 86400 : 0,
            'selected' => $selected,
            'rejected' => $rejected,
            'pays' => $paysInfo['nom'],
            'flag' => $paysInfo['flag'],
            'presence' => !empty($data['presence_ok']),
            'notified' => !empty($data['mail_envoye']) || !empty($data['sms_envoye']) || !empty($data['tv_wa_client_ok']),
            'at' => $created,
        );
    }
    usort($rows, static function (array $a, array $b): int {
        return strcmp((string) $b['at'], (string) $a['at']);
    });
    foreach ($rows as &$row) {
        unset($row['at']);
    }
    unset($row);
    return $rows;
}

/** @return list<array{id:string,title:string,body:string,at:string}> */
function pf_work_tombola_approved_notifs(string $agent): array
{
    pf_work_boot();
    $agent = strtoupper(trim($agent));
    if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agent)) {
        return array();
    }
    $root = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
    if ($root === '' || !is_dir($root . '/generated/tombola')) {
        return array();
    }
    $files = glob($root . '/generated/tombola/TV-*.json');
    if (!is_array($files)) {
        return array();
    }
    $out = array();
    foreach ($files as $file) {
        if (!is_file($file)) {
            continue;
        }
        $raw = @file_get_contents($file);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            continue;
        }
        $owner = strtoupper(trim((string) ($data['agent_code'] ?? '')));
        if ($owner === '') {
            $payload = is_array($data['payload'] ?? null) ? $data['payload'] : array();
            $owner = strtoupper(trim((string) ($payload['agent_code'] ?? ($payload['agent'] ?? ''))));
        }
        if ($owner !== $agent) {
            continue;
        }
        $bloc = strtolower(trim((string) ($data['tv_bloc'] ?? '')));
        $st = strtolower(trim((string) ($data['status'] ?? '')));
        if (!in_array($bloc, array('approuve', 'approuvé'), true) && !in_array($st, array('approuve', 'approuvé'), true)) {
            continue;
        }
        $code = strtoupper(trim((string) ($data['code'] ?? '')));
        if (!preg_match('/^TV-\d{3}-\d{3}$/', $code)) {
            continue;
        }
        $at = trim((string) ($data['approuve_at'] ?? ''));
        if ($at === '') {
            $mtime = @filemtime($file);
            $at = $mtime ? date('Y-m-d H:i:s', (int) $mtime) : (string) ($data['created_at'] ?? '');
        }
        $out[] = array(
            'id' => 'tv-ok:' . $code,
            'title' => 'Tombola Visa',
            'body' => "✅ Le dossier de votre client " . $code . " a été approuvé.\nVeuillez prévenir votre client.",
            'at' => $at,
        );
    }
    return $out;
}

function pf_work_boot(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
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
        if (!is_file($dir . '/includes/PfOtp.php')) {
            continue;
        }
        require_once $dir . '/includes/PfOtp.php';
        if (is_file($dir . '/includes/PfMail.php')) {
            require_once $dir . '/includes/PfMail.php';
        }
        $cfg = array();
        if (is_file($dir . '/config/config.php')) {
            $loaded = @include $dir . '/config/config.php';
            if (is_array($loaded)) {
                $cfg = $loaded;
            }
        }
        $GLOBALS['pf_work_site'] = $dir;
        $GLOBALS['pf_work_cfg'] = $cfg;
        return;
    }
    $GLOBALS['pf_work_site'] = '';
    $GLOBALS['pf_work_cfg'] = array();
}

function pf_admin_ready(): bool
{
    pf_work_boot();
    return (string) ($GLOBALS['pf_work_site'] ?? '') !== '';
}

function pf_agent_est_valide(array $row, string $code): bool
{
    if (empty($row['agent_valide'])) {
        return false;
    }
    $kind = strtoupper(trim((string) ($row['agent_kind'] ?? '')));
    if (strpos($code, 'AT-') === 0) {
        return $kind === 'AT';
    }
    if (strpos($code, 'AB-') === 0) {
        return $kind === 'AB';
    }
    return false;
}

function pf_agent_dossier(string $code): ?array
{
    pf_work_boot();
    $root = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
    if ($root === '' || !pf_code_ok($code)) {
        return null;
    }
    $safe = preg_replace('/[^A-Z0-9\-]/', '', $code) ?? '';
    $paths = array(
        $root . '/generated/jobs/' . $safe . '.json',
        $root . '/generated/agents/' . $safe . '.json',
        $root . '/generated/' . $safe . '.json',
    );
    foreach ($paths as $path) {
        if (!is_file($path)) {
            continue;
        }
        $row = json_decode((string) @file_get_contents($path), true);
        if (is_array($row)) {
            return $row;
        }
    }
    foreach (glob($root . '/generated/jobs/OE-*.json') ?: array() as $file) {
        $row = json_decode((string) @file_get_contents($file), true);
        if (!is_array($row)) {
            continue;
        }
        $agent = preg_replace('/[^A-Z0-9\-]/', '', strtoupper((string) ($row['code'] ?? ''))) ?? '';
        if ($agent === $safe) {
            return $row;
        }
    }
    return null;
}

function pf_agent_dossier_file(string $code): string
{
    pf_work_boot();
    $root = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
    if ($root === '' || !pf_code_ok($code)) {
        return '';
    }
    $safe = preg_replace('/[^A-Z0-9\-]/', '', $code) ?? '';
    $paths = array(
        $root . '/generated/jobs/' . $safe . '.json',
        $root . '/generated/agents/' . $safe . '.json',
        $root . '/generated/' . $safe . '.json',
    );
    foreach ($paths as $path) {
        if (is_file($path)) {
            return $path;
        }
    }
    foreach (glob($root . '/generated/jobs/OE-*.json') ?: array() as $file) {
        $row = json_decode((string) @file_get_contents($file), true);
        if (!is_array($row)) {
            continue;
        }
        $agent = preg_replace('/[^A-Z0-9\-]/', '', strtoupper((string) ($row['code'] ?? ''))) ?? '';
        if ($agent === $safe) {
            return $file;
        }
    }
    return '';
}

function pf_work_notify_admin_reply(string $code): void
{
    $code = pf_norm_code($code);
    if ($code === '' || !preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $code)) {
        return;
    }
    pf_work_boot();
    $root = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
    if ($root === '' || !is_file($root . '/includes/PfAdminNotif.php')) {
        return;
    }
    try {
        require_once $root . '/includes/PfAdminNotif.php';
        if (!class_exists('PfAdminNotif', false)) {
            return;
        }
        PfAdminNotif::push(array(
            'id' => 'agent-reply:' . $code . ':' . date('YmdHis') . ':' . substr(md5((string) microtime(true)), 0, 6),
            'type' => 'agent_reply',
            'title' => 'Message agent',
            'body' => 'Vous venez de recevoir un message pour l\'agent ' . $code,
            'action' => 'ouvrir_work',
            'ref' => $code,
            'unread' => true,
        ));
    } catch (Throwable $e) {
    }
}

function pf_work_notify_admin(string $code, string $nom, string $email): void
{
    $code = pf_norm_code($code);
    $nom = trim($nom);
    if ($code === '' || $nom === '') {
        return;
    }
    pf_work_boot();
    $root = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
    if ($root === '' || !is_file($root . '/includes/PfAdminNotif.php')) {
        return;
    }
    try {
        require_once $root . '/includes/PfAdminNotif.php';
        if (!class_exists('PfAdminNotif', false)) {
            return;
        }
        PfAdminNotif::push(array(
            'id' => 'work:compte:' . $code . ':' . date('YmdHis'),
            'type' => 'work_compte',
            'title' => 'Nouveau compte work',
            'body' => $nom . ' (' . $code . ') vient de créer son compte sur work.',
            'action' => 'ouvrir_work',
            'ref' => $code,
            'unread' => true,
        ));
    } catch (Throwable $e) {
    }
}

function pf_work_sync_comptes(array $users): void
{
    foreach ($users as $user) {
        if (!is_array($user)) {
            continue;
        }
        $code = pf_norm_code((string) ($user['code'] ?? ''));
        $email = strtolower(trim((string) ($user['email'] ?? '')));
        if ($code === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            continue;
        }
        $path = pf_agent_dossier_file($code);
        if ($path === '') {
            continue;
        }
        $row = json_decode((string) @file_get_contents($path), true);
        if (!is_array($row) || !in_array($email, pf_dossier_emails($row), true)) {
            continue;
        }
        $current = is_array($row['work_compte'] ?? null) ? $row['work_compte'] : array();
        if (strtolower((string) ($current['email'] ?? '')) === $email && pf_norm_code((string) ($current['code'] ?? '')) === $code) {
            continue;
        }
        $row['work_compte'] = array('code' => $code, 'email' => $email);
        @file_put_contents($path, json_encode($row, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
}

function pf_work_messages(array $user): array
{
    $code = pf_norm_code((string) ($user['code'] ?? ''));
    $row = pf_agent_dossier($code);
    $list = is_array($row) && is_array($row['agent_messages'] ?? null) ? $row['agent_messages'] : array();
    $out = array();
    foreach ($list as $item) {
        if (!is_array($item)) {
            continue;
        }
        $text = trim((string) ($item['message'] ?? ''));
        $file = basename((string) ($item['fichier'] ?? ''));
        if ($text === '' && $file === '') {
            continue;
        }
        $label = trim((string) ($item['nom'] ?? ''));
        if ((string) ($item['from'] ?? 'agence') === 'agent') {
            continue;
        }
        $out = array(array(
            'message' => $text,
            'fichier' => $file,
            'nom' => $label !== '' ? $label : $file,
            'at' => (string) ($item['at'] ?? ''),
            'reponse' => !empty($item['reponse']),
            'envoi_fichier' => !empty($item['envoi_fichier']),
            'from' => 'agence',
        ));
    }
    return $out;
}

function pf_work_msg_replied(array $row): bool
{
    if (empty($row['agent_msg_replied'])) {
        return false;
    }
    $list = is_array($row['agent_messages'] ?? null) ? $row['agent_messages'] : array();
    $lastAt = '';
    foreach ($list as $item) {
        if (!is_array($item) || (string) ($item['from'] ?? 'agence') === 'agent') {
            continue;
        }
        $lastAt = (string) ($item['at'] ?? $lastAt);
    }
    $replyAt = is_array($row['agent_msg_reply'] ?? null) ? (string) ($row['agent_msg_reply']['at'] ?? '') : '';
    if ($replyAt !== '' && $lastAt !== '' && strcmp($replyAt, $lastAt) < 0) {
        return false;
    }
    return true;
}

function pf_work_notifs(array $user): array
{
    $code = pf_norm_code((string) ($user['code'] ?? ''));
    $row = pf_agent_dossier($code);
    $out = array();
    $created = trim((string) ($user['created_at'] ?? ''));
    $out[] = array(
        'id' => 'compte',
        'title' => 'Bienvenue',
        'body' => 'Bienvenue à l’espace Work de Paisible Fly.',
        'at' => $created !== '' ? $created : date('Y-m-d H:i:s'),
    );
    if (is_array($row)) {
        if (!empty($row['agent_valide'])) {
            $out[] = array(
                'id' => 'valide',
                'title' => 'Dossier validé',
                'body' => 'Le dossier ' . $code . ' est validé. L’espace agent est actif.',
                'at' => (string) ($row['agent_valide_at'] ?? $created),
            );
        }
        $st = strtolower(trim((string) ($row['status'] ?? '')));
        if (in_array($st, array('rejete', 'rejeté', 'refuse', 'refusé', 'réfusé'), true)) {
            $out[] = array(
                'id' => 'decision',
                'title' => 'Décision finale',
                'body' => 'La décision finale du dossier ' . $code . ' est réfusée.',
                'at' => (string) ($row['status_at'] ?? ''),
            );
        }
        if (!empty($row['decision_mail_at'])) {
            $out[] = array(
                'id' => 'mail-decision',
                'title' => 'Mail de décision',
                'body' => 'Le mail de décision finale a été envoyé pour ' . $code . '.',
                'at' => (string) $row['decision_mail_at'],
            );
        }
        $pushedMessage = false;
        foreach (is_array($row['work_msg_notifs'] ?? null) ? $row['work_msg_notifs'] : array() as $noteId) {
            if (is_string($noteId) && $noteId !== '') {
                $pushedMessage = true;
                break;
            }
        }
        if (!$pushedMessage) {
            foreach (pf_work_messages($user) as $i => $item) {
                $out[] = array(
                    'id' => 'msg-' . $i,
                    'title' => 'Nouveau message',
                    'body' => 'Vous avez un nouveau message de la part de l\'Agence Paisible Fly vérifiez votre icône de message.',
                    'at' => (string) ($item['at'] ?? ''),
                );
            }
        }
        foreach (is_array($row['parrain_notifs'] ?? null) ? $row['parrain_notifs'] : array() as $note) {
            if (!is_array($note)) {
                continue;
            }
            $body = trim((string) ($note['body'] ?? ''));
            if ($body === '') {
                continue;
            }
            $out[] = array(
                'id' => (string) ($note['id'] ?? 'parrain'),
                'title' => trim((string) ($note['title'] ?? '')) !== '' ? trim((string) $note['title']) : 'Parrainage',
                'body' => $body,
                'at' => (string) ($note['at'] ?? ''),
            );
        }
    }
    $agentCode = strtoupper(trim((string) ($user['code'] ?? '')));
    if (strpos($agentCode, 'AB-') === 0) {
        pf_work_boot();
        $site = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
        $noteFile = $site . '/generated/admin-notifications.json';
        $notes = ($site !== '' && is_file($noteFile)) ? json_decode((string) @file_get_contents($noteFile), true) : null;
        if (is_array($notes)) {
            foreach ($notes as $note) {
                    if (!is_array($note) || !in_array((string) ($note['type'] ?? ''), array('tv_frais', 'tv_frais_off'), true)) {
                    continue;
                }
                $body = trim((string) ($note['body'] ?? ''));
                if ($body === '') {
                    continue;
                }
                $out[] = array(
                    'id' => (string) ($note['id'] ?? 'tv-frais'),
                    'title' => 'Frais de participation',
                    'body' => $body,
                    'at' => (string) ($note['at'] ?? ''),
                );
            }
        }
    }
    $agentCode = strtoupper(trim((string) ($user['code'] ?? '')));
    if (preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $agentCode)) {
        pf_work_boot();
        $site = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
        $cfg = is_array($GLOBALS['pf_work_cfg'] ?? null) ? $GLOBALS['pf_work_cfg'] : array();
        $gen = trim((string) ($cfg['paths']['generated'] ?? ''));
        if ($gen === '') {
            $gen = $site . '/generated';
        }
        $gen = rtrim(str_replace('\\', '/', $gen), '/');
        $box = $gen . '/work-notifications.json';
        $rows = ($gen !== '' && is_file($box)) ? json_decode((string) @file_get_contents($box), true) : null;
        if (is_array($rows)) {
            foreach ($rows as $note) {
                if (!is_array($note) || strtoupper(trim((string) ($note['agent'] ?? ''))) !== $agentCode) {
                    continue;
                }
                $body = trim((string) ($note['body'] ?? ''));
                if ($body === '') {
                    continue;
                }
                $out[] = array(
                    'id' => (string) ($note['id'] ?? ''),
                    'title' => trim((string) ($note['title'] ?? '')) !== '' ? trim((string) $note['title']) : 'Notification',
                    'body' => $body,
                    'at' => (string) ($note['at'] ?? ''),
                    'unread' => !empty($note['unread']),
                );
            }
        }
    }
    foreach (pf_work_tombola_approved_notifs($agentCode) as $note) {
        $out[] = $note;
    }
    $since = $created !== '' ? strtotime($created) : time();
    $kept = array();
    foreach ($out as $item) {
        if (!is_array($item)) {
            continue;
        }
        $itemId = (string) ($item['id'] ?? '');
        if ($itemId === 'compte' || strpos($itemId, 'rdv:') === 0 || strpos($itemId, 'wn:') === 0 || strpos($itemId, 'msg:') === 0 || strpos($itemId, 'tv-ok:') === 0 || strpos($itemId, 'tv-fiche:') === 0 || strpos($itemId, 'tv-presence:') === 0 || strpos($itemId, 'chef-off:') === 0 || strpos($itemId, 'chef-on:') === 0) {
            $kept[] = $item;
            continue;
        }
        if ($since === false) {
            continue;
        }
        $at = strtotime((string) ($item['at'] ?? ''));
        if ($at !== false && $at >= $since) {
            $kept[] = $item;
        }
    }
    usort($kept, static function ($a, $b) {
        $ta = strtotime((string) ($a['at'] ?? '')) ?: 0;
        $tb = strtotime((string) ($b['at'] ?? '')) ?: 0;
        if ($ta === $tb) {
            return 0;
        }
        return $tb <=> $ta;
    });
    $welcome = array();
    $rest = array();
    foreach ($kept as $item) {
        if ((string) ($item['id'] ?? '') === 'compte') {
            $welcome[] = $item;
        } else {
            $rest[] = $item;
        }
    }
    return array_merge($rest, $welcome);
}

function pf_work_pick(array $row, array $keys): string
{
    $bags = array($row);
    if (is_array($row['payload'] ?? null)) {
        $bags[] = $row['payload'];
    }
    foreach ($bags as $bag) {
        foreach ($keys as $key) {
            $value = trim((string) ($bag[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }
    }
    return '';
}

function pf_work_photo_file(array $row): string
{
    pf_work_boot();
    $root = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
    $rootReal = $root !== '' ? realpath($root) : false;
    if ($root === '' || $rootReal === false) {
        return '';
    }
    $rootReal = rtrim(str_replace('\\', '/', $rootReal), '/');
    $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
    $candidates = array();
    $stored = trim((string) ($row['photo_path'] ?? ($pl['photo_path'] ?? '')));
    if ($stored !== '') {
        $candidates[] = $stored;
    }
    $codes = array(
        pf_norm_code((string) ($row['code'] ?? '')),
        strtoupper(trim((string) ($row['offre_code'] ?? ($pl['offre_code'] ?? '')))),
    );
    foreach ($codes as $code) {
        $code = preg_replace('/[^A-Z0-9\-]/', '', $code) ?? '';
        if ($code === '') {
            continue;
        }
        foreach (glob($root . '/generated/jobs/files/' . $code . '-photo.*') ?: array() as $file) {
            $candidates[] = (string) $file;
        }
    }
    foreach ($candidates as $path) {
        if (!is_file($path)) {
            continue;
        }
        $real = realpath($path);
        if ($real === false) {
            continue;
        }
        $real = str_replace('\\', '/', $real);
        if (strpos($real, $rootReal . '/') === 0) {
            return $real;
        }
    }
    return '';
}

function pf_work_profile(array $user): array
{
    $code = pf_norm_code((string) ($user['code'] ?? ''));
    $row = pf_agent_dossier($code);
    $row = is_array($row) ? $row : array();
    $nom = pf_work_pick($row, array('nom_complet', 'nom'));
    if ($nom === '') {
        $nom = trim((string) ($user['prenom'] ?? '') . ' ' . (string) ($user['nom'] ?? ''));
    }
    $email = pf_work_pick($row, array('email', 'mail', 'courriel'));
    if ($email === '') {
        $email = (string) ($user['email'] ?? '');
    }
    $age = pf_work_pick($row, array('age', 'âge'));
    if ($age !== '' && !preg_match('/ans/i', $age)) {
        $age .= ' ans';
    }
    return array(
        'code' => $code,
        'nom' => $nom,
        'email' => $email,
        'tel' => pf_work_pick($row, array('telephone', 'tel', 'phone', 'whatsapp')),
        'commune' => pf_work_pick($row, array('commune')),
        'secteur' => pf_work_pick($row, array('zones', 'secteur', 'zone')),
        'age' => $age,
        'sexe' => pf_work_pick($row, array('sexe', 'genre', 'sex')),
        'offre' => strtoupper(pf_work_pick($row, array('offre_code', 'offre'))),
        'photo' => pf_work_photo_file($row) !== '',
    );
}

function pf_dossier_emails(array $row): array
{
    $bags = array($row);
    if (is_array($row['payload'] ?? null)) {
        $bags[] = $row['payload'];
    }
    $found = array();
    foreach ($bags as $bag) {
        foreach (array('email', 'mail', 'e_mail', 'courriel') as $key) {
            $value = strtolower(trim((string) ($bag[$key] ?? '')));
            if ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $found[$value] = true;
            }
        }
    }
    return array_keys($found);
}

function pf_dossier_phone(array $row): string
{
    $bags = array($row);
    if (is_array($row['payload'] ?? null)) {
        $bags[] = $row['payload'];
    }
    foreach ($bags as $bag) {
        foreach (array('telephone', 'tel', 'phone', 'mobile', 'whatsapp') as $key) {
            $value = trim((string) ($bag[$key] ?? ''));
            $digits = preg_replace('/\D/', '', $value) ?? '';
            if (strlen($digits) >= 8) {
                return $value;
            }
        }
    }
    return '';
}

function pf_agency_email(): string
{
    pf_work_boot();
    $cfg = is_array($GLOBALS['pf_work_cfg'] ?? null) ? $GLOBALS['pf_work_cfg'] : array();
    $mail = trim((string) ($cfg['agency_email'] ?? ''));
    return $mail !== '' ? $mail : 'infos@paisiblefly.com';
}

function pf_work_send(string $to, string $toName, string $subject, string $html): bool
{
    pf_work_boot();
    if (class_exists('PfMail', false) && method_exists('PfMail', 'createMailer')) {
        try {
            $m = PfMail::createMailer();
            $fromMail = (isset($m->From) && is_string($m->From)) ? $m->From : '';
            if ($fromMail !== '' && method_exists($m, 'setFrom')) {
                $m->setFrom($fromMail, 'Paisible Fly - Agency');
            } elseif (property_exists($m, 'FromName')) {
                $m->FromName = 'Paisible Fly - Agency';
            }
            if (method_exists($m, 'clearAddresses')) {
                $m->clearAddresses();
            }
            $m->addAddress($to, $toName);
            $m->Subject = $subject;
            if (method_exists($m, 'isHTML')) {
                $m->isHTML(true);
            }
            $m->Body = $html;
            $m->AltBody = trim(html_entity_decode(strip_tags(str_replace(array('<br>', '<br/>', '<br />'), "\n", $html)), ENT_QUOTES, 'UTF-8'));
            $m->send();
            return true;
        } catch (Throwable $e) {
        }
    }
    if (class_exists('PfMail', false) && method_exists('PfMail', 'sendHtml')) {
        try {
            PfMail::sendHtml($to, $toName, $subject, $html);
            return true;
        } catch (Throwable $e) {
        }
    }
    $encoded = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $headers = "MIME-Version: 1.0\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "From: Paisible Fly - Agency <noreply@paisiblefly.com>\r\n";
    return (bool) @mail($to, $encoded, $html, $headers);
}

function pf_mail_shell(string $title, string $intro, string $name, string $code): string
{
    $titleH = pf_h($title);
    $introH = pf_h($intro);
    $nameH = pf_h($name);
    $codeH = pf_h($code);
    return '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8">'
        . '<style>'
        . '@keyframes pfShift{0%{background-position:0% 50%}50%{background-position:100% 50%}100%{background-position:0% 50%}}'
        . '@keyframes pfPop{0%{transform:scale(1)}50%{transform:scale(1.04)}100%{transform:scale(1)}}'
        . '.pf-bar{height:8px;border-radius:99px;background:linear-gradient(90deg,#145c28,#3dce6a,#0b3d6e,#f5c542,#145c28);background-size:300% 100%;animation:pfShift 3.2s ease infinite}'
        . '.pf-code{display:inline-block;animation:pfPop 1.8s ease infinite;color:#145c28;font-weight:800;letter-spacing:.04em}'
        . '</style>'
        . '<script>'
        . 'document.addEventListener("DOMContentLoaded",function(){'
        . 'var el=document.getElementById("pf-live");if(!el)return;'
        . 'var colors=["#145c28","#1f8a3b","#0b3d6e","#b45309"];var i=0;'
        . 'setInterval(function(){el.style.color=colors[i%colors.length];i++;},800);'
        . '});'
        . '</script></head><body style="margin:0;padding:24px;background:#eef6f0;font-family:Segoe UI,Roboto,sans-serif;">'
        . '<div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:18px;overflow:hidden;border:1px solid #d7eadc;">'
        . '<div class="pf-bar" style="height:8px;background:linear-gradient(90deg,#145c28,#3dce6a,#0b3d6e);"></div>'
        . '<div style="padding:28px 26px 22px;">'
        . '<p style="margin:0 0 8px;font-size:13px;font-weight:800;letter-spacing:.08em;color:#17833a;">PAISIBLE FLY - AGENCY</p>'
        . '<h1 id="pf-live" style="margin:0 0 12px;font-size:24px;color:#12351c;">' . $titleH . '</h1>'
        . '<p style="margin:0 0 16px;font-size:16px;line-height:1.55;color:#1d3a24;">' . $introH . '</p>'
        . '<p style="margin:0 0 8px;font-size:16px;color:#16331f;"><strong>Nom :</strong> ' . $nameH . '</p>'
        . '<p style="margin:0 0 18px;font-size:16px;color:#16331f;"><strong>Code agent :</strong> <span class="pf-code">' . $codeH . '</span></p>'
        . '<p style="margin:0;font-size:14px;color:#4b6354;">Paisible Fly — Espace de travail</p>'
        . '</div></div></body></html>';
}

function pf_work_cookie(string $name, string $value, int $expires): void
{
    setcookie($name, $value, array(
        'expires' => $expires,
        'path' => '/',
        'secure' => pf_work_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ));
}

function pf_work_auth_load(): array
{
    $file = pf_dir() . '/auth.json';
    if (!is_file($file)) {
        return array();
    }
    $raw = json_decode((string) @file_get_contents($file), true);
    return is_array($raw) ? $raw : array();
}

function pf_work_auth_save(array $rows): void
{
    $now = time();
    $keep = array();
    foreach ($rows as $row) {
        if (!is_array($row) || (int) ($row['exp'] ?? 0) <= $now) {
            continue;
        }
        $keep[] = $row;
    }
    @file_put_contents(
        pf_dir() . '/auth.json',
        json_encode(array_values($keep), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        LOCK_EX
    );
}

function pf_work_hold(): void
{
    if (session_status() === PHP_SESSION_ACTIVE && session_id() !== '') {
        pf_work_cookie(session_name(), session_id(), time() + pf_work_years());
    }
    $raw = (string) ($_COOKIE['pf_work_keep'] ?? '');
    if (preg_match('/^(?:AT|AB)-\d{3}-\d{3}\.[a-f0-9]{64}$/', $raw)) {
        pf_work_cookie('pf_work_keep', $raw, time() + pf_work_years());
    }
}

function pf_work_persist(array $user): void
{
    $code = pf_norm_code((string) ($user['code'] ?? ''));
    if (!pf_code_ok($code)) {
        return;
    }
    $token = bin2hex(random_bytes(32));
    $rows = pf_work_auth_load();
    $rows[] = array(
        'code' => $code,
        'hash' => hash('sha256', $token),
        'exp' => time() + pf_work_years(),
    );
    pf_work_auth_save($rows);
    $value = $code . '.' . $token;
    pf_work_cookie('pf_work_keep', $value, time() + pf_work_years());
    $_COOKIE['pf_work_keep'] = $value;
    pf_work_hold();
}

function pf_work_forget(): void
{
    $raw = (string) ($_COOKIE['pf_work_keep'] ?? '');
    if (preg_match('/\.([a-f0-9]{64})$/', $raw, $m)) {
        $hash = hash('sha256', $m[1]);
        $left = array();
        foreach (pf_work_auth_load() as $row) {
            if (!is_array($row) || !hash_equals((string) ($row['hash'] ?? ''), $hash)) {
                $left[] = $row;
            }
        }
        pf_work_auth_save($left);
    }
    pf_work_cookie('pf_work_keep', '', time() - 42000);
    unset($_COOKIE['pf_work_keep']);
}

function pf_work_restore(): void
{
    if (!empty($_SESSION['pf_work_user']) && is_array($_SESSION['pf_work_user'])) {
        return;
    }
    $raw = (string) ($_COOKIE['pf_work_keep'] ?? '');
    if (!preg_match('/^((?:AT|AB)-\d{3}-\d{3})\.([a-f0-9]{64})$/', $raw, $m)) {
        return;
    }
    $hash = hash('sha256', $m[2]);
    $now = time();
    $ok = false;
    foreach (pf_work_auth_load() as $row) {
        if (!is_array($row)) {
            continue;
        }
        if ((string) ($row['code'] ?? '') !== $m[1] || (int) ($row['exp'] ?? 0) <= $now) {
            continue;
        }
        if (hash_equals((string) ($row['hash'] ?? ''), $hash)) {
            $ok = true;
            break;
        }
    }
    if (!$ok) {
        pf_work_cookie('pf_work_keep', '', time() - 42000);
        return;
    }
    $account = pf_find_code($m[1]);
    if (!is_array($account)) {
        pf_work_forget();
        return;
    }
    $_SESSION['pf_work_user'] = array(
        'email' => (string) ($account['email'] ?? ''),
        'nom' => (string) ($account['nom'] ?? ''),
        'prenom' => (string) ($account['prenom'] ?? ''),
        'code' => $m[1],
    );
}

function pf_clear_auth(): void
{
    $_SESSION = array();
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], (bool) $p['secure'], (bool) $p['httponly']);
    }
    session_destroy();
}

if ((string) ($_GET['ajax'] ?? '') === 'mail_mask') {
    header('Content-Type: application/json; charset=utf-8');
    $code = pf_norm_code((string) ($_GET['code'] ?? ''));
    $row = pf_code_ok($code) ? pf_find_code($code) : null;
    $mask = is_array($row) ? pf_mail_mask((string) ($row['email'] ?? '')) : '';
    echo json_encode(array('ok' => $mask !== '', 'mask' => $mask), JSON_UNESCAPED_UNICODE);
    exit;
}

$vue = (string) ($_GET['vue'] ?? 'connexion');
if (!in_array($vue, array('connexion', 'compte', 'oublie', 'reinit'), true)) {
    $vue = 'connexion';
}
$error = '';
$info = '';
$old = array('prenom' => '', 'nom' => '', 'email' => '', 'code' => '');
if (!empty($_SESSION['pf_work_info'])) {
    $info = (string) $_SESSION['pf_work_info'];
    unset($_SESSION['pf_work_info']);
}
if (!empty($_SESSION['pf_work_error'])) {
    $error = (string) $_SESSION['pf_work_error'];
    unset($_SESSION['pf_work_error']);
}

if (isset($_GET['sortie'])) {
    pf_work_forget();
    pf_clear_auth();
    header('Location: /', true, 303);
    exit;
}

pf_work_restore();
pf_work_sync_comptes(pf_users());

$rememberCode = '';
if (!empty($_COOKIE['pf_work_code'])) {
    $rememberCode = pf_norm_code((string) $_COOKIE['pf_work_code']);
    if (!pf_code_ok($rememberCode)) {
        $rememberCode = '';
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if (!pf_csrf_ok()) {
        $error = 'La page a expiré. Rechargez-la et réessayez.';
    } elseif ($action === 'otp_cancel') {
        unset($_SESSION['pf_work_otp']);
        header('Location: /', true, 303);
        exit;
    } elseif ($action === 'otp_resend') {
        $pending = is_array($_SESSION['pf_work_otp'] ?? null) ? $_SESSION['pf_work_otp'] : array();
        $chal = (string) ($pending['challenge'] ?? '');
        try {
            pf_work_boot();
            if (!class_exists('PfOtp', false)) {
                throw new RuntimeException('Module OTP introuvable.');
            }
            $otp = PfOtp::resend($chal);
            $_SESSION['pf_work_otp']['challenge'] = $otp['challenge_id'];
            $_SESSION['pf_work_otp']['email_masked'] = $otp['email_masked'];
            if (!empty($otp['phone_masked'])) {
                $_SESSION['pf_work_otp']['phone_masked'] = $otp['phone_masked'];
            }
            $_SESSION['pf_work_otp']['sms_ok'] = !empty($otp['phone_masked']) && !empty($otp['sms_ok']);
            $_SESSION['pf_work_info'] = !empty($_SESSION['pf_work_otp']['sms_ok'])
                ? 'Nouveau code envoyé par e-mail et par SMS — valable 5 minutes.'
                : 'Nouveau code envoyé par e-mail — valable 5 minutes.';
        } catch (Throwable $e) {
            $_SESSION['pf_work_error'] = 'OTP non renvoyé : ' . $e->getMessage();
        }
        header('Location: /', true, 303);
        exit;
    } elseif ($action === 'otp') {
        $pending = is_array($_SESSION['pf_work_otp'] ?? null) ? $_SESSION['pf_work_otp'] : array();
        $chal = (string) ($pending['challenge'] ?? '');
        $codeAgent = pf_norm_code((string) ($pending['code'] ?? ''));
        try {
            pf_work_boot();
            if (!class_exists('PfOtp', false)) {
                throw new RuntimeException('Module OTP introuvable.');
            }
            $check = PfOtp::verify($chal, (string) ($_POST['otp_code'] ?? ''), 'work', $codeAgent);
        } catch (Throwable $e) {
            $check = array('ok' => false, 'message' => $e->getMessage());
        }
        if (empty($check['ok'])) {
            $error = (string) ($check['message'] ?? 'Code OTP incorrect.');
        } else {
            $_SESSION['pf_work_user'] = array(
                'email' => (string) ($pending['email'] ?? ''),
                'nom' => (string) ($pending['nom'] ?? ''),
                'prenom' => (string) ($pending['prenom'] ?? ''),
                'code' => $codeAgent,
            );
            unset($_SESSION['pf_work_otp']);
            pf_work_persist($_SESSION['pf_work_user']);
            $_SESSION['pf_work_loading'] = 1;
            header('Location: /', true, 303);
            exit;
        }
    } elseif ($action === 'connexion') {
        $vue = 'connexion';
        $code = pf_norm_code((string) ($_POST['code'] ?? ''));
        $old['code'] = $code;
        $pass = (string) ($_POST['password'] ?? '');
        $row = pf_find_code($code);
        if (!pf_code_ok($code)) {
            $error = 'Indiquez un code AT-XXX-XXX ou AB-XXX-XXX.';
        } elseif (!$row || !password_verify($pass, (string) ($row['password'] ?? ''))) {
            $error = 'Code agent ou mot de passe incorrect.';
        } else {
            if (!empty($_POST['remember'])) {
                setcookie('pf_work_code', $code, time() + 60 * 60 * 24 * 30, '/', '', !empty($_SERVER['HTTPS']), true);
            }
            $full = trim((string) ($row['prenom'] ?? '') . ' ' . (string) ($row['nom'] ?? ''));
            $dossier = pf_agent_dossier($code);
            $phone = is_array($dossier) ? pf_dossier_phone($dossier) : '';
            try {
                pf_work_boot();
                if (!class_exists('PfOtp', false)) {
                    throw new RuntimeException('Module OTP introuvable sur le serveur.');
                }
                $otp = PfOtp::issueAndSend('work', $code, (string) $row['email'], $full, 'email', $phone);
                if (isset($otp['send_ok']) && $otp['send_ok'] === false) {
                    throw new RuntimeException((string) ($otp['send_error'] ?? 'envoi impossible'));
                }
                $_SESSION['pf_work_otp'] = array(
                    'challenge' => $otp['challenge_id'],
                    'email_masked' => $otp['email_masked'],
                    'phone_masked' => (string) ($otp['phone_masked'] ?? ''),
                    'sms_ok' => $phone !== '' && (empty($otp['sms_ok']) ? false : true),
                    'email' => (string) $row['email'],
                    'nom' => (string) ($row['nom'] ?? ''),
                    'prenom' => (string) ($row['prenom'] ?? ''),
                    'code' => $code,
                );
                $_SESSION['pf_work_info'] = ($phone !== '' && !empty($otp['sms_ok']))
                    ? 'Code envoyé par e-mail et par SMS — valable 5 minutes.'
                    : 'Code envoyé par e-mail — valable 5 minutes.';
            } catch (Throwable $e) {
                $_SESSION['pf_work_error'] = 'OTP non envoyé : ' . $e->getMessage();
            }
            header('Location: /', true, 303);
            exit;
        }
    } elseif ($action === 'compte') {
        $vue = 'compte';
        $old['prenom'] = trim((string) ($_POST['prenom'] ?? ''));
        $old['nom'] = trim((string) ($_POST['nom'] ?? ''));
        $old['email'] = trim((string) ($_POST['email'] ?? ''));
        $old['code'] = pf_norm_code((string) ($_POST['code'] ?? ''));
        $email = strtolower($old['email']);
        $pass = (string) ($_POST['password'] ?? '');
        $pass2 = (string) ($_POST['password2'] ?? '');
        $len = function ($s) {
            return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s);
        };
        if ($len($old['prenom']) < 2 || $len($old['nom']) < 2) {
            $error = 'Indiquez le nom et le prénom.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Indiquez un e-mail valide.';
        } elseif (!pf_code_ok($old['code'])) {
            $error = 'Le code agent doit être AT-XXX-XXX ou AB-XXX-XXX.';
        } elseif (!pf_admin_ready()) {
            $error = 'La base admin est inaccessible pour le moment.';
        } elseif (($dossier = pf_agent_dossier($old['code'])) === null) {
            $error = 'Ce code agent est incorrect ou n\'existe pas dans la base admin.';
        } elseif (!pf_agent_est_valide($dossier, $old['code'])) {
            $error = 'Nous avons bien pris en compte votre code fourni ' . $old['code'] . ', mais il semble que l\'administration n\'a pas encore validé votre dossier en tant qu\'agent de Paisible Fly. Veuillez soit patienter, soit contacter le service client.';
        } elseif (!in_array($email, pf_dossier_emails($dossier), true)) {
            $error = 'Cet e-mail n\'est pas lié à ce code agent dans le dossier admin.';
        } elseif (strlen($pass) < 8) {
            $error = 'Le mot de passe doit contenir au moins 8 caractères.';
        } elseif ($pass !== $pass2) {
            $error = 'Les deux mots de passe ne correspondent pas.';
        } elseif (empty($_POST['terms'])) {
            $error = 'Acceptez les conditions pour créer le compte.';
        } elseif (pf_find_pair($email, $old['code'])) {
            $error = 'Ce compte existe déjà pour cet e-mail et ce code agent.';
        } elseif (pf_find_code($old['code'])) {
            $error = 'Ce code agent est déjà utilisé.';
        } else {
            $users = pf_users();
            $users[] = array(
                'prenom' => $old['prenom'],
                'nom' => $old['nom'],
                'email' => $email,
                'code' => $old['code'],
                'password' => password_hash($pass, PASSWORD_DEFAULT),
                'created_at' => date('Y-m-d H:i:s'),
            );
            pf_save($users);
            pf_work_notify_admin($old['code'], trim($old['prenom'] . ' ' . $old['nom']), $email);
            $full = trim($old['prenom'] . ' ' . $old['nom']);
            $agentHtml = pf_mail_shell(
                'Inscription confirmée',
                'Votre inscription a bien été faite. Vous pouvez commencer à travailler et à faire les rapports sur ce même compte.',
                $full,
                $old['code']
            );
            $agencyHtml = pf_mail_shell(
                'Nouvelle inscription',
                'Un de vos agents vient de s\'inscrire dans l\'espace de travail.',
                $full,
                $old['code']
            );
            $okAgent = pf_work_send($email, $full, 'Inscription espace travail Agent ' . $old['code'], $agentHtml);
            $okAgency = pf_work_send(pf_agency_email(), 'Paisible Fly - Agency', 'Nouvelle Inscription Agent', $agencyHtml);
            $_SESSION['pf_work_info'] = ($okAgent && $okAgency)
                ? 'Compte créé. Les e-mails de confirmation ont été envoyés. Connectez-vous avec votre code agent.'
                : 'Compte créé. Connectez-vous avec votre code agent. L\'envoi d\'un e-mail a échoué.';
            header('Location: /', true, 303);
            exit;
        }
    } elseif ($action === 'oublie') {
        $vue = 'oublie';
        $old['code'] = pf_norm_code((string) ($_POST['code'] ?? ''));
        if (!pf_code_ok($old['code'])) {
            $error = 'Indiquez un code AT-XXX-XXX ou AB-XXX-XXX.';
        } else {
            $row = pf_find_code($old['code']);
            $email = strtolower(trim((string) (is_array($row) ? ($row['email'] ?? '') : '')));
            if ($row === null || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Ce code agent n\'a pas de compte.';
            } else {
                $token = pf_reset_issue($old['code'], $email);
                $name = trim((string) ($row['prenom'] ?? '') . ' ' . (string) ($row['nom'] ?? ''));
                $link = pf_work_origin() . '/?vue=reinit&token=' . rawurlencode($token);
                $html = pf_mail_reset('ask', $name !== '' ? $name : 'agent', $old['code'], $link, 'Modifier mot de passe');
                $sent = pf_work_send($email, $name !== '' ? $name : $email, 'Réinitialisation mot de passe compte ' . $old['code'], $html);
                $_SESSION['pf_work_info'] = $sent
                    ? 'Votre demande a bien été prise en compte. Un e-mail vient de partir : le lien expire dans 5 minutes.'
                    : 'La demande est enregistrée, mais l’e-mail n’a pas pu partir. Réessayez dans un instant.';
                header('Location: /?vue=oublie', true, 303);
                exit;
            }
        }
    } elseif ($action === 'reinit') {
        $vue = 'reinit';
        $token = strtolower(trim((string) ($_POST['token'] ?? '')));
        $pass = (string) ($_POST['password'] ?? '');
        $pass2 = (string) ($_POST['password2'] ?? '');
        $ajax = (string) ($_POST['ajax'] ?? '') === '1';
        $fail = '';
        $row = pf_reset_lookup($token);
        if ($row === null) {
            $fail = 'Ce lien a expiré ou n’est plus valable. Il n’est utilisable que pendant 5 minutes.';
        } elseif (strlen($pass) < 8) {
            $fail = 'Le mot de passe doit contenir au moins 8 caractères.';
        } elseif ($pass !== $pass2) {
            $fail = 'Les deux mots de passe ne correspondent pas.';
        } else {
            $code = pf_norm_code((string) ($row['code'] ?? ''));
            $users = pf_users();
            $found = false;
            $userRow = array();
            foreach ($users as $i => $userRow) {
                if (!is_array($userRow) || pf_norm_code((string) ($userRow['code'] ?? '')) !== $code) {
                    continue;
                }
                $users[$i]['password'] = password_hash($pass, PASSWORD_DEFAULT);
                $users[$i]['password_reset_at'] = date('Y-m-d H:i:s');
                $userRow = $users[$i];
                $found = true;
                break;
            }
            if (!$found) {
                $fail = 'Ce compte est introuvable.';
            } else {
                pf_save($users);
                pf_reset_take($token);
                unset($_SESSION['pf_work_user'], $_SESSION['pf_work_otp']);
                pf_work_forget();
                $emailTo = strtolower((string) ($row['email'] ?? ''));
                $name = trim((string) ($userRow['prenom'] ?? '') . ' ' . (string) ($userRow['nom'] ?? ''));
                $link = pf_work_origin() . '/';
                $html = pf_mail_reset('done', $name !== '' ? $name : 'agent', $code, $link, 'Se connecter');
                pf_work_send($emailTo, $name !== '' ? $name : $emailTo, 'Confirmation de modification de mot de passe - Compte ' . $code, $html);
                $_SESSION['pf_work_info'] = 'Votre mot de passe a été enregistré. Vous pouvez vous connecter.';
                if ($ajax) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(array('ok' => true), JSON_UNESCAPED_UNICODE);
                    exit;
                }
                header('Location: /', true, 303);
                exit;
            }
        }
        if ($ajax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(array('ok' => false, 'message' => $fail), JSON_UNESCAPED_UNICODE);
            exit;
        }
        $error = $fail;
    }
}

$resetToken = trim((string) ($_POST['token'] ?? $_GET['token'] ?? ''));
if ($resetToken !== '') {
    $vue = 'reinit';
}
$resetOk = $vue === 'reinit' && $resetToken !== '' && pf_reset_lookup($resetToken) !== null;
if ($vue === 'reinit' && !$resetOk && $error === '') {
    $error = 'Ce lien a expiré ou n’est plus valable. Il n’est utilisable que pendant 5 minutes.';
}

$user = is_array($_SESSION['pf_work_user'] ?? null) ? $_SESSION['pf_work_user'] : null;
$pfMsgBureau = (bool) preg_match('/^AB-\d{3}-\d{3}$/', strtoupper(trim((string) (is_array($user) ? ($user['code'] ?? '') : ''))));
pf_work_seed_all();
if ($user) {
    pf_work_touch((string) ($user['code'] ?? ''));
}
require_once __DIR__ . '/PfWorkPush.php';
$pfPushAjax = (string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '');
if ($pfPushAjax === 'push_key') {
    header('Content-Type: application/json; charset=utf-8');
    $vapid = PfWorkPush::vapid();
    echo json_encode(array('success' => !empty($vapid['public']), 'public' => (string) ($vapid['public'] ?? '')), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($pfPushAjax === 'push_tick') {
    header('Content-Type: application/json; charset=utf-8');
    $vapid = PfWorkPush::vapid();
    $key = (string) ($_GET['key'] ?? '');
    if ($key === '' || empty($vapid['secret']) || !hash_equals((string) $vapid['secret'], $key)) {
        http_response_code(403);
        echo json_encode(array('success' => false, 'message' => 'Clé refusée.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    pf_work_boot();
    $root = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
    $extra = array();
    foreach (PfWorkPush::codes() as $code) {
        $agent = null;
        foreach (pf_users() as $row) {
            if (is_array($row) && strcasecmp((string) ($row['code'] ?? ''), $code) === 0) {
                $agent = $row;
                break;
            }
        }
        if (!is_array($agent)) {
            continue;
        }
        foreach (pf_work_notifs($agent) as $note) {
            $extra[] = array(
                'id' => 'bell:' . $code . ':' . (string) ($note['id'] ?? ''),
                'channel' => 'alerte',
                'title' => 'Paisible Fly',
                'body' => 'Notification : ' . (string) ($note['title'] ?? 'Agence') . "\n" . (string) ($note['body'] ?? ''),
                'url' => '/',
                'at' => (string) ($note['at'] ?? ''),
            );
        }
    }
    $report = PfWorkPush::dispatch($root, false, $extra);
    $report['success'] = true;
    echo json_encode($report, JSON_UNESCAPED_UNICODE);
    exit;
}
if ($pfPushAjax === 'push_now') {
    header('Content-Type: application/json; charset=utf-8');
    $vapid = PfWorkPush::vapid();
    $key = (string) ($_GET['key'] ?? '');
    if ($key === '' || empty($vapid['secret']) || !hash_equals((string) $vapid['secret'], $key)) {
        http_response_code(403);
        echo json_encode(array('success' => false), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $raw = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($raw)) {
        $raw = array();
    }
    pf_work_boot();
    $root = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
    $sent = PfWorkPush::sendNow($root, $raw);
    echo json_encode(array('success' => true, 'sent' => $sent), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($user && $pfPushAjax === 'push_subscribe' && (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST')) {
    header('Content-Type: application/json; charset=utf-8');
    if (!pf_csrf_ok()) {
        echo json_encode(array('success' => false, 'message' => 'Page expirée. Rechargez.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $raw = json_decode((string) ($_POST['sub'] ?? ''), true);
    $ok = PfWorkPush::saveSubscription(is_array($raw) ? $raw : array(), (string) ($user['code'] ?? ''));
    $vapid = PfWorkPush::vapid();
    echo json_encode(array(
        'success' => $ok,
        'message' => $ok ? 'Appareil enregistré pour les notifications, même écran verrouillé.' : 'Abonnement incomplet.',
        'tick' => $ok ? ('https://work.paisiblefly.com/?ajax=push_tick&key=' . rawurlencode((string) ($vapid['secret'] ?? ''))) : '',
    ), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($user && $pfPushAjax === 'push_test' && (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST')) {
    header('Content-Type: application/json; charset=utf-8');
    if (!pf_csrf_ok()) {
        echo json_encode(array('success' => false, 'message' => 'Page expirée. Rechargez.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $sent = PfWorkPush::broadcast(array(
        'title' => 'Paisible Fly',
        'body' => 'Notification de test — elle doit apparaître même si l’application est fermée.',
        'tag' => 'pf-test-' . time(),
        'url' => '/',
        'channel' => 'alerte',
    ));
    echo json_encode(array(
        'success' => $sent > 0,
        'sent' => $sent,
        'message' => $sent > 0 ? 'Notification envoyée sur l’appareil.' : 'Aucun appareil abonné. Activez les notifications puis réessayez.',
    ), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($user) {
    $keep = (string) ($_COOKIE['pf_work_keep'] ?? '');
    if (!preg_match('/^(?:AT|AB)-\d{3}-\d{3}\.[a-f0-9]{64}$/', $keep)) {
        pf_work_persist($user);
    } else {
        pf_work_hold();
    }
}
if ($user && (string) ($_POST['ajax'] ?? '') === 'profil_save') {
    header('Content-Type: application/json; charset=utf-8');
    if (!pf_csrf_ok()) {
        echo json_encode(array('success' => false, 'message' => 'Page expirée. Rechargez.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $nom = trim((string) ($_POST['nom'] ?? ''));
    if ($nom === '') {
        echo json_encode(array('success' => false, 'message' => 'Indiquez le nom du profil.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $parts = preg_split('/\s+/', $nom) ?: array();
    $prenom = (string) array_shift($parts);
    $reste = trim(implode(' ', $parts));
    $code = pf_norm_code((string) ($user['code'] ?? ''));
    $users = pf_users();
    foreach ($users as $i => $row) {
        if (!is_array($row) || pf_norm_code((string) ($row['code'] ?? '')) !== $code) {
            continue;
        }
        $users[$i]['prenom'] = $prenom;
        $users[$i]['nom'] = $reste;
        break;
    }
    pf_save($users);
    $_SESSION['pf_work_user']['prenom'] = $prenom;
    $_SESSION['pf_work_user']['nom'] = $reste;
    if (!empty($_FILES['photo']['tmp_name']) && is_uploaded_file((string) $_FILES['photo']['tmp_name'])) {
        $ext = strtolower((string) pathinfo((string) ($_FILES['photo']['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($ext, array('jpg', 'jpeg', 'png', 'gif', 'webp'), true)) {
            $ext = 'jpg';
        }
        $box = pf_dir() . '/avatars';
        if (!is_dir($box)) {
            @mkdir($box, 0755, true);
        }
        $safe = preg_replace('/[^A-Z0-9\-]/', '', $code) ?? '';
        foreach (glob($box . '/' . $safe . '.*') ?: array() as $oldFile) {
            @unlink($oldFile);
        }
        @move_uploaded_file((string) $_FILES['photo']['tmp_name'], $box . '/' . $safe . '.' . $ext);
    }
    echo json_encode(array('success' => true, 'message' => 'Profil enregistré.'), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($user && (string) ($_POST['ajax'] ?? '') === 'password_save') {
    header('Content-Type: application/json; charset=utf-8');
    if (!pf_csrf_ok()) {
        echo json_encode(array('success' => false, 'message' => 'Page expirée. Rechargez.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $cur = (string) ($_POST['current'] ?? '');
    $new = (string) ($_POST['password'] ?? '');
    $new2 = (string) ($_POST['password2'] ?? '');
    $code = pf_norm_code((string) ($user['code'] ?? ''));
    $users = pf_users();
    $found = null;
    foreach ($users as $i => $row) {
        if (is_array($row) && pf_norm_code((string) ($row['code'] ?? '')) === $code) {
            $found = $i;
            break;
        }
    }
    if ($found === null || !password_verify($cur, (string) ($users[$found]['password'] ?? ''))) {
        echo json_encode(array('success' => false, 'message' => 'Mot de passe actuel incorrect.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (strlen($new) < 8) {
        echo json_encode(array('success' => false, 'message' => 'Le nouveau mot de passe doit contenir au moins 8 caractères.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($new !== $new2) {
        echo json_encode(array('success' => false, 'message' => 'Les deux mots de passe ne correspondent pas.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $users[$found]['password'] = password_hash($new, PASSWORD_DEFAULT);
    pf_save($users);
    echo json_encode(array('success' => true, 'message' => 'Mot de passe mis à jour.'), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($user && (string) ($_GET['ajax'] ?? '') === 'profil') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('success' => true, 'profil' => pf_work_profile($user)), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($user && (string) ($_GET['ajax'] ?? '') === 'photo') {
    $code = pf_norm_code((string) ($user['code'] ?? ''));
    $safe = preg_replace('/[^A-Z0-9\-]/', '', $code) ?? '';
    $path = '';
    foreach (glob(pf_dir() . '/avatars/' . $safe . '.*') ?: array() as $own) {
        if (is_file($own)) {
            $path = $own;
            break;
        }
    }
    if ($path === '') {
        $row = pf_agent_dossier($code);
        $path = is_array($row) ? pf_work_photo_file($row) : '';
    }
    if ($path === '' || !is_file($path)) {
        http_response_code(404);
        exit;
    }
    $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
    $types = array('jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif');
    header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
    header('Content-Length: ' . (string) filesize($path));
    header('Cache-Control: private, max-age=300');
    readfile($path);
    exit;
}
if ($user && (string) ($_POST['ajax'] ?? '') === 'message_reply') {
    header('Content-Type: application/json; charset=utf-8');
    if (!pf_csrf_ok()) {
        echo json_encode(array('success' => false, 'message' => 'Page expirée. Rechargez.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $code = pf_norm_code((string) ($user['code'] ?? ''));
    $path = pf_agent_dossier_file($code);
    $row = $path !== '' && is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;
    if (!is_array($row)) {
        echo json_encode(array('success' => false, 'message' => 'Dossier introuvable.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $list = is_array($row['agent_messages'] ?? null) ? $row['agent_messages'] : array();
    $last = null;
    foreach ($list as $item) {
        if (is_array($item) && (string) ($item['from'] ?? 'agence') !== 'agent') {
            $last = $item;
        }
    }
    $prev = is_array($row['agent_msg_reply'] ?? null) ? $row['agent_msg_reply'] : array();
    $prevText = trim((string) ($prev['message'] ?? ''));
    $prevFile = basename((string) ($prev['fichier'] ?? ''));
    $prevNom = trim((string) ($prev['nom'] ?? ''));
    if (pf_work_msg_replied($row)) {
        echo json_encode(array('success' => false, 'message' => 'Ce ticket a déjà été traité, impossible de répondre à nouveau.', 'already_replied' => true), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $text = trim((string) ($_POST['message'] ?? ''));
    $savedName = '';
    $savedLabel = '';
    $wantsFile = !empty($last['envoi_fichier']);
    $wantsText = !empty($last['reponse']);
    if ($wantsText && $prevText !== '' && $text !== '') {
        echo json_encode(array('success' => false, 'message' => 'Votre message a déjà été envoyé.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($wantsFile && $prevFile !== '' && isset($_FILES['fichier']) && (int) ($_FILES['fichier']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        echo json_encode(array('success' => false, 'message' => 'Votre fichier a déjà été envoyé.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $uploadError = isset($_FILES['fichier']) ? (int) ($_FILES['fichier']['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
    if ($uploadError !== UPLOAD_ERR_NO_FILE) {
        if (!$wantsFile) {
            echo json_encode(array('success' => false, 'message' => 'L’envoi de fichier n’est pas ouvert.'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
            echo json_encode(array('success' => false, 'message' => 'Le fichier est trop lourd.'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($uploadError !== UPLOAD_ERR_OK || empty($_FILES['fichier']['tmp_name']) || !is_uploaded_file((string) $_FILES['fichier']['tmp_name'])) {
            echo json_encode(array('success' => false, 'message' => 'L’envoi du fichier a échoué. Réessayez.'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        $ext = strtolower((string) pathinfo((string) ($_FILES['fichier']['name'] ?? ''), PATHINFO_EXTENSION));
        $ext = preg_replace('/[^a-z0-9]/', '', $ext) ?: 'bin';
        pf_work_boot();
        $root = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
        if ($root === '') {
            echo json_encode(array('success' => false, 'message' => 'Dossier du site introuvable. Réessayez.'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        $box = $root . '/generated/jobs/messages';
        if (!is_dir($box) && !@mkdir($box, 0755, true) && !is_dir($box)) {
            echo json_encode(array('success' => false, 'message' => 'Impossible d’enregistrer le fichier. Réessayez.'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        $savedName = preg_replace('/[^A-Z0-9\-]/', '', $code) . '-rep-' . date('YmdHis') . '.' . $ext;
        $savedLabel = trim((string) ($_FILES['fichier']['name'] ?? 'fichier'));
        if (!@move_uploaded_file((string) $_FILES['fichier']['tmp_name'], $box . '/' . $savedName)) {
            echo json_encode(array('success' => false, 'message' => 'Impossible d’enregistrer le fichier. Réessayez.'), JSON_UNESCAPED_UNICODE);
            exit;
        }
    } elseif ($text === '') {
        $hint = ($wantsFile && !$wantsText)
            ? 'Choisissez un fichier avant d’envoyer.'
            : 'Écrivez votre réponse.';
        echo json_encode(array('success' => false, 'message' => $hint), JSON_UNESCAPED_UNICODE);
        exit;
    } elseif (!$wantsText) {
        echo json_encode(array('success' => false, 'message' => 'La réponse n’est pas ouverte.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $replyText = $text !== '' ? $text : $prevText;
    $replyFile = $savedName !== '' ? $savedName : $prevFile;
    $replyNom = $savedLabel !== '' ? $savedLabel : $prevNom;
    $complete = (!$wantsText || $replyText !== '') && (!$wantsFile || $replyFile !== '');
    $row['agent_msg_reply'] = array(
        'message' => $replyText,
        'fichier' => $replyFile,
        'nom' => $replyNom,
        'at' => date('c'),
    );
    $row['agent_msg_replied'] = $complete;
    $row['agent_msg_opened'] = true;
    @file_put_contents($path, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    pf_work_notify_admin_reply($code);
    $done = $savedName !== '' ? 'Fichier envoyé.' : 'Message envoyé.';
    if (!$complete) {
        $done .= $wantsFile && $replyFile === '' ? ' Envoyez aussi le fichier demandé.' : ' Envoyez aussi votre message.';
    }
    echo json_encode(array('success' => true, 'message' => $done, 'already_replied' => $complete), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($user && (string) ($_POST['ajax'] ?? '') === 'message_open') {
    header('Content-Type: application/json; charset=utf-8');
    if (!pf_csrf_ok()) {
        echo json_encode(array('success' => false), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $code = pf_norm_code((string) ($user['code'] ?? ''));
    $path = pf_agent_dossier_file($code);
    $row = $path !== '' && is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;
    if (is_array($row) && pf_work_messages($user)) {
        $row['agent_msg_opened'] = true;
        $row['agent_msg_opened_at'] = (string) ($row['agent_msg_opened_at'] ?? date('c'));
        @file_put_contents($path, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    }
    echo json_encode(array(
        'success' => true,
        'already_replied' => is_array($row) && pf_work_msg_replied($row),
    ), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($user && (string) ($_GET['ajax'] ?? '') === 'messages') {
    header('Content-Type: application/json; charset=utf-8');
    $code = pf_norm_code((string) ($user['code'] ?? ''));
    $path = pf_agent_dossier_file($code);
    $row = $path !== '' && is_file($path) ? json_decode((string) @file_get_contents($path), true) : pf_agent_dossier($code);
    if (is_array($row) && is_array($row['agent_messages'] ?? null)) {
        $last = null;
        foreach ($row['agent_messages'] as $item) {
            if (!is_array($item) || (string) ($item['from'] ?? 'agence') === 'agent') {
                continue;
            }
            $text = trim((string) ($item['message'] ?? ''));
            $file = basename((string) ($item['fichier'] ?? ''));
            if ($text === '' && $file === '') {
                continue;
            }
            $last = $item;
        }
        if ($last !== null && count($row['agent_messages']) !== 1 && $path !== '') {
            $row['agent_messages'] = array($last);
            @file_put_contents($path, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
        }
    }
    echo json_encode(array(
        'success' => true,
        'messages' => pf_work_messages($user),
        'already_replied' => is_array($row) && pf_work_msg_replied($row),
        'reply' => is_array($row) && is_array($row['agent_msg_reply'] ?? null) ? $row['agent_msg_reply'] : null,
        'opened' => is_array($row) && !empty($row['agent_msg_opened']),
    ), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($user && (string) ($_GET['ajax'] ?? '') === 'channels') {
    header('Content-Type: application/json; charset=utf-8');
    pf_work_boot();
    $root = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
    $feed = PfWorkPush::feed($root);
    $fresh = $feed['fresh'];
    usort($fresh, static function ($a, $b) {
        return strcmp((string) ($a['at'] ?? ''), (string) ($b['at'] ?? ''));
    });
    $latest = array_slice($fresh, -15);
    echo json_encode(array('success' => true, 'channels' => $feed['channels'], 'total' => $feed['total'], 'latest' => $latest), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($user && (string) ($_GET['ajax'] ?? '') === 'call_ring') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    pf_work_boot();
    $root = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
    if ($root !== '' && is_file($root . '/includes/PfWhatsAppMeta.php')) {
        require_once $root . '/includes/PfWhatsAppMeta.php';
    }
    $pack = class_exists('PfWhatsAppMeta', false) ? PfWhatsAppMeta::ringingPageCalls() : array('calls' => array());
    echo json_encode(array('success' => true, 'calls' => $pack['calls'] ?? array(), 'watch' => $pack['watch'] ?? array()), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($user && (string) ($_POST['ajax'] ?? '') === 'call_act') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    pf_work_boot();
    $root = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
    if ($root !== '' && is_file($root . '/includes/PfWhatsAppMeta.php')) {
        require_once $root . '/includes/PfWhatsAppMeta.php';
    }
    $id = trim((string) ($_POST['id'] ?? ''));
    $do = strtolower(trim((string) ($_POST['do'] ?? '')));
    if (!class_exists('PfWhatsAppMeta', false) || $id === '') {
        echo json_encode(array('success' => false, 'message' => 'Appel introuvable.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $action = $do === 'accept' ? 'accept' : ($do === 'end' ? 'terminate' : 'reject');
    $sdp = $action === 'accept' ? (string) ($_POST['sdp'] ?? '') : '';
    $agent = trim((string) ($user['nom'] ?? ''));
    if ($agent === '') {
        $agent = 'Agent';
    }
    $desk = trim((string) ($_POST['desk'] ?? ''));
    echo json_encode(PfWhatsAppMeta::signalPageCall($id, $action, $sdp, $agent, $desk), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($user && in_array((string) ($_POST['ajax'] ?? $_GET['ajax'] ?? ''), array('channel_inbox', 'channel_read', 'channel_send', 'channel_ping'), true)) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (!$pfMsgBureau) {
        echo json_encode(array('ok' => false, 'error' => 'interdit'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $act = (string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '');
    $platform = strtolower(trim((string) ($_POST['platform'] ?? $_GET['platform'] ?? '')));
    $peer = trim((string) ($_POST['peer'] ?? ''));
    if ($act !== 'channel_inbox' && !pf_csrf_ok()) {
        echo json_encode(array('success' => false, 'message' => 'Page expirée. Rechargez.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    pf_work_boot();
    $root = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
    $cfgLocal = is_array($GLOBALS['pf_work_cfg'] ?? null) ? $GLOBALS['pf_work_cfg'] : array();
    if ($root !== '' && is_file($root . '/includes/PfWhatsAppMeta.php')) {
        require_once $root . '/includes/PfWhatsAppMeta.php';
    }
    if ($root !== '' && is_file($root . '/includes/PfSocialInbox.php')) {
        require_once $root . '/includes/PfSocialInbox.php';
    }
    if ($root !== '' && is_file($root . '/includes/PfMetaPage.php')) {
        require_once $root . '/includes/PfMetaPage.php';
    }
    if ($act === 'channel_read') {
        if ($platform === 'whatsapp' && class_exists('PfWhatsAppMeta', false)) {
            PfWhatsAppMeta::markThreadRead($peer);
        } else {
            if (class_exists('PfSocialInbox', false) && method_exists('PfSocialInbox', 'markRead')) {
                PfSocialInbox::markRead($platform, $peer, $cfgLocal);
            }
            if (class_exists('PfMetaPage', false) && ($platform === 'messenger' || $platform === 'instagram')) {
                PfMetaPage::markThreadRead($platform, $peer);
            }
        }
        echo json_encode(array('success' => true), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($act === 'channel_send') {
        $text = trim((string) ($_POST['text'] ?? ''));
        if ($text === '' && trim((string) ($_POST['text_b64'] ?? '')) !== '') {
            $dec = base64_decode((string) $_POST['text_b64'], true);
            if (is_string($dec)) {
                $text = trim($dec);
            }
        }
        if ($platform === 'whatsapp' && class_exists('PfWhatsAppMeta', false)) {
            echo json_encode(PfWhatsAppMeta::sendManual($peer, $text, (string) ($_POST['phone_number_id'] ?? ''), $cfgLocal), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (($platform === 'messenger' || $platform === 'instagram') && class_exists('PfMetaPage', false)) {
            echo json_encode(PfMetaPage::sendText($platform, $peer, $text, 'human'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode(array('success' => false, 'message' => 'Réponse indisponible sur ce canal.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($act === 'channel_ping') {
        $rev = (int) ($_POST['rev'] ?? 0);
        $since = trim((string) ($_POST['since'] ?? ''));
        $files = $platform === 'whatsapp'
            ? array($root . '/generated/whatsapp-meta-inbox.json', $root . '/config/whatsapp-meta-inbox.json')
            : array(
                $root . '/generated/meta-page-inbox.json',
                $root . '/generated/tiktok-inbox.json',
                $root . '/generated/unipile-inbox.json',
                $root . '/generated/social-inbox.json',
            );
        $mtime = 0;
        $present = array();
        $dirty = $rev <= 0;
        foreach ($files as $file) {
            if ($root === '' || !is_file($file)) {
                continue;
            }
            $t = (int) @filemtime($file);
            if ($t > $mtime) {
                $mtime = $t;
            }
            if ($rev <= 0 || $t > $rev) {
                $dirty = true;
            }
            $present[] = $file;
        }
        if (!$dirty) {
            echo json_encode(array('success' => true, 'unchanged' => true, 'rev' => $mtime), JSON_UNESCAPED_UNICODE);
            exit;
        }
        $boxes = array();
        foreach ($present as $file) {
            $decoded = json_decode((string) @file_get_contents($file), true);
            if (is_array($decoded)) {
                $boxes[] = $decoded;
            }
        }
        $convs = array();
        $msgs = array();
        $statusOnly = array();
        $seenConv = array();
        $seenMsg = array();
        foreach ($boxes as $raw) {
        foreach ((array) ($raw['conversations'] ?? array()) as $c) {
            if (!is_array($c)) {
                continue;
            }
            if ($platform !== 'whatsapp' && strtolower((string) ($c['platform'] ?? '')) !== $platform) {
                continue;
            }
            $convs[] = array(
                'wa_id' => (string) ($c['wa_id'] ?? ''),
                'peer_id' => (string) ($c['peer_id'] ?? $c['id'] ?? ''),
                'name' => (string) ($c['name'] ?? ''),
                'last_body' => (string) ($c['last_body'] ?? ''),
                'last_at' => (string) ($c['last_at'] ?? ''),
                'unread' => (int) ($c['unread'] ?? 0),
                'last_seen' => (string) ($c['last_seen'] ?? ''),
                'online' => !empty($c['online']),
                'platform' => (string) ($c['platform'] ?? $platform),
            );
            $cid = (string) ($convs[count($convs) - 1]['wa_id'] !== '' ? $convs[count($convs) - 1]['wa_id'] : $convs[count($convs) - 1]['peer_id']);
            if ($cid !== '' && isset($seenConv[$cid])) {
                array_pop($convs);
                continue;
            }
            if ($cid !== '') {
                $seenConv[$cid] = true;
            }
        }
        }
        usort($convs, static function (array $a, array $b): int {
            return strcmp((string) ($b['last_at'] ?? ''), (string) ($a['last_at'] ?? ''));
        });
        $convs = array_slice($convs, 0, 50);
        foreach ($boxes as $raw) {
        foreach ((array) ($raw['messages'] ?? array()) as $m) {
            if (!is_array($m)) {
                continue;
            }
            if ($platform !== 'whatsapp' && strtolower((string) ($m['platform'] ?? $platform)) !== $platform) {
                continue;
            }
            $at = (string) ($m['created_at'] ?? $m['at'] ?? '');
            $mid = (string) ($m['id'] ?? '');
            $delivery = (string) ($m['delivery_status'] ?? '');
            if ($since !== '' && strcmp($at, $since) <= 0) {
                if ($mid !== '' && $delivery !== '') {
                    $statusOnly[] = array('id' => $mid, 'delivery_status' => $delivery);
                }
                continue;
            }
            if ($mid !== '' && isset($seenMsg[$mid])) {
                continue;
            }
            if ($mid !== '') {
                $seenMsg[$mid] = true;
            }
            $mediaUrl = (string) ($m['media_url'] ?? '');
            $mediaFile = basename((string) ($m['media_file'] ?? ''));
            $mediaKind = (string) ($m['media_kind'] ?? '');
            if ($mediaUrl === '' && $mediaFile !== '' && preg_match('/^[A-Za-z0-9_\-]{6,80}\.(ogg|mp3|opus|m4a|aac|webm|jpg|jpeg|png|webp|gif|pdf|mp4|doc|docx)$/', $mediaFile)) {
                $mediaUrl = '/?ajax=channel_media&f=' . rawurlencode($mediaFile);
                if ($mediaKind === '') {
                    if (preg_match('/\.(ogg|mp3|opus|m4a|aac)$/i', $mediaFile)) {
                        $mediaKind = 'audio';
                    } elseif (preg_match('/\.(jpg|jpeg|png|webp|gif)$/i', $mediaFile)) {
                        $mediaKind = 'image';
                    } elseif (preg_match('/\.mp4$/i', $mediaFile)) {
                        $mediaKind = 'video';
                    } else {
                        $mediaKind = 'document';
                    }
                }
            }
            $one = array(
                'id' => (string) ($m['id'] ?? ''),
                'wa_id' => (string) ($m['wa_id'] ?? ''),
                'peer_id' => (string) ($m['peer_id'] ?? ''),
                'from' => (string) ($m['from'] ?? ''),
                'to' => (string) ($m['to'] ?? ''),
                'name' => (string) ($m['name'] ?? ''),
                'body' => (string) ($m['body'] ?? $m['text'] ?? ''),
                'direction' => (string) ($m['direction'] ?? 'in'),
                'created_at' => $at,
                'platform' => (string) ($m['platform'] ?? $platform),
                'actor' => (string) ($m['actor'] ?? ''),
                'media_kind' => $mediaKind,
                'media_url' => $mediaUrl,
                'media_name' => (string) ($m['media_name'] ?? ''),
                'delivery_status' => (string) ($m['delivery_status'] ?? ''),
            );
            if (!empty($m['buttons']) && is_array($m['buttons'])) {
                $one['buttons'] = array_values($m['buttons']);
            }
            if (!empty($m['cards']) && is_array($m['cards'])) {
                $one['cards'] = array_values($m['cards']);
            }
            $msgs[] = $one;
        }
        }
        if (count($msgs) > 80) {
            $msgs = array_slice($msgs, -80);
        }
        echo json_encode(array(
            'success' => true,
            'unchanged' => false,
            'rev' => $mtime,
            'conversations' => $convs,
            'messages' => $msgs,
            'statuses' => array_slice($statusOnly, -80),
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $pack = array('success' => true, 'connected' => false, 'conversations' => array(), 'messages' => array());
    try {
        if ($platform === 'whatsapp' && class_exists('PfWhatsAppMeta', false)) {
            $pack = PfWhatsAppMeta::publicInbox($cfgLocal);
        } elseif ($platform === 'messenger' && class_exists('PfMetaPage', false)) {
            $pack = PfMetaPage::mergeInbox('messenger', $pack, true);
        } else {
            if (class_exists('PfSocialInbox', false) && method_exists('PfSocialInbox', 'publicInbox')) {
                $pack = PfSocialInbox::publicInbox($platform, $cfgLocal, $platform === 'tiktok', true);
            }
            if (($platform === 'instagram' || $platform === 'messenger') && class_exists('PfMetaPage', false)) {
                $pack = PfMetaPage::mergeInbox($platform, is_array($pack) ? $pack : array(), true);
            }
        }
    } catch (Throwable $e) {
        $pack['hint'] = 'Lecture impossible pour le moment.';
    }
    if (!is_array($pack)) {
        $pack = array('success' => false, 'conversations' => array(), 'messages' => array());
    }
    $pack['success'] = !empty($pack['conversations']) || !empty($pack['messages']) || !isset($pack['success']) ? true : !empty($pack['success']);
    if (!isset($pack['conversations'])) {
        $pack['conversations'] = array();
    }
    if (!isset($pack['messages'])) {
        $pack['messages'] = array();
    }
    if ($root !== '' && empty($pack['conversations'])) {
        $rawBox = null;
        if ($platform === 'whatsapp') {
            foreach (array($root . '/generated/whatsapp-meta-inbox.json', $root . '/config/whatsapp-meta-inbox.json') as $file) {
                if (!is_file($file)) {
                    continue;
                }
                $rawBox = json_decode((string) @file_get_contents($file), true);
                break;
            }
            if (is_array($rawBox)) {
                $pack['conversations'] = array_values(array_filter((array) ($rawBox['conversations'] ?? array()), 'is_array'));
                $pack['messages'] = array_values(array_filter((array) ($rawBox['messages'] ?? array()), 'is_array'));
                $pack['connected'] = true;
            }
        } else {
            $convs = array();
            $msgs = array();
            $seenPeer = array();
            $seenMsg = array();
            foreach (array($root . '/generated/meta-page-inbox.json', $root . '/generated/tiktok-inbox.json', $root . '/generated/unipile-inbox.json', $root . '/generated/social-inbox.json') as $metaFile) {
                if (!is_file($metaFile)) {
                    continue;
                }
                $rawBox = json_decode((string) @file_get_contents($metaFile), true);
                foreach ((array) (is_array($rawBox) ? ($rawBox['conversations'] ?? array()) : array()) as $c) {
                    if (!is_array($c) || strtolower((string) ($c['platform'] ?? '')) !== $platform) {
                        continue;
                    }
                    $peer = (string) ($c['peer_id'] ?? $c['id'] ?? '');
                    if ($peer !== '' && isset($seenPeer[$peer])) {
                        continue;
                    }
                    if ($peer !== '') {
                        $seenPeer[$peer] = true;
                    }
                    $convs[] = $c;
                }
                foreach ((array) (is_array($rawBox) ? ($rawBox['messages'] ?? array()) : array()) as $m) {
                    if (!is_array($m) || strtolower((string) ($m['platform'] ?? $platform)) !== $platform) {
                        continue;
                    }
                    $mid = (string) ($m['id'] ?? '');
                    if ($mid !== '' && isset($seenMsg[$mid])) {
                        continue;
                    }
                    if ($mid !== '') {
                        $seenMsg[$mid] = true;
                    }
                    $msgs[] = $m;
                }
            }
            if ($convs || $msgs) {
                $pack['conversations'] = $convs;
                $pack['messages'] = $msgs;
                $pack['connected'] = true;
            }
        }
    }
    if (count($pack['conversations']) > 50) {
        usort($pack['conversations'], static function (array $a, array $b): int {
            return strcmp((string) ($b['last_at'] ?? ''), (string) ($a['last_at'] ?? ''));
        });
        $pack['conversations'] = array_slice($pack['conversations'], 0, 50);
    }
    if (count($pack['messages']) > 400) {
        $pack['messages'] = array_slice($pack['messages'], -400);
    }
    echo json_encode($pack, JSON_UNESCAPED_UNICODE);
    exit;
}
if ($user && (string) ($_POST['ajax'] ?? '') === 'notif_read') {
    header('Content-Type: application/json; charset=utf-8');
    $agentCode = pf_norm_code((string) ($user['code'] ?? ''));
    pf_work_boot();
    $site = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
    $lib = $site . '/includes/PfWorkNotif.php';
    if ($site !== '' && is_file($lib)) {
        require_once $lib;
    }
    if (class_exists('PfWorkNotif', false) && pf_code_ok($agentCode)) {
        if ((string) ($_POST['all'] ?? '') === '1') {
            PfWorkNotif::markAllRead($agentCode);
        } else {
            PfWorkNotif::markRead($agentCode, (string) ($_POST['id'] ?? ''));
        }
    }
    echo json_encode(array('success' => true, 'notifs' => pf_work_notifs($user)), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($user && (string) ($_POST['ajax'] ?? '') === 'rdv_booked_notif') {
    header('Content-Type: application/json; charset=utf-8');
    if (!hash_equals((string) ($_SESSION['pf_work_csrf'] ?? ''), (string) ($_POST['csrf'] ?? ''))) {
        echo json_encode(array('success' => false, 'message' => 'Page expirée. Rechargez.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $agentCode = pf_norm_code((string) ($user['code'] ?? ''));
    $rdvCode = strtoupper(trim((string) ($_POST['code'] ?? '')));
    if (!preg_match('/^RDV-\d{3}-\d{3}$/', $rdvCode) || !pf_code_ok($agentCode)) {
        echo json_encode(array('success' => false, 'message' => 'Code invalide.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $pour = strtolower(trim((string) ($_POST['pour'] ?? 'moi')));
    if (!in_array($pour, array('moi', 'client', 'parrain'), true)) {
        $pour = 'moi';
    }
    $nom = trim((string) ($_POST['nom'] ?? ''));
    $dossier = strtoupper(trim((string) ($_POST['dossier'] ?? '')));
    $who = trim($nom . ($dossier !== '' ? ' / ' . $dossier : ''));
    if ($pour === 'client') {
        $workBody = 'Votre prise de rendez-vous pour le client ' . ($who !== '' ? $who : $rdvCode) . ' a été enregistrée avec succès';
    } elseif ($pour === 'parrain') {
        $workBody = 'Votre prise de rendez-vous pour l\'agent parrainé ' . ($who !== '' ? $who : $rdvCode) . ' a été enregistrée avec succès';
    } else {
        $workBody = 'Votre prise de rendez-vous a été enregistré avec succès';
    }
    pf_work_boot();
    $site = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
    $workLib = $site . '/includes/PfWorkNotif.php';
    $adminLib = $site . '/includes/PfAdminNotif.php';
    if ($site !== '' && is_file($workLib)) {
        require_once $workLib;
    }
    if ($site !== '' && is_file($adminLib)) {
        require_once $adminLib;
    }
    $workOk = false;
    if (class_exists('PfWorkNotif', false)) {
        $workOk = (bool) PfWorkNotif::push($agentCode, 'Rendez-vous', $workBody, 'rdv:' . $rdvCode);
    }
    $adminOk = false;
    if (class_exists('PfAdminNotif', false)) {
        if ($pour === 'client') {
            $adminBody = 'L\'agent ' . $agentCode . ' vient de prendre un rendez-vous pour un client lié avec le dossier ' . ($dossier !== '' ? $dossier : $rdvCode);
        } elseif ($pour === 'parrain') {
            $adminBody = 'Le parrain ' . $agentCode . ' vient de réserver un rendez-vous pour son parrainage identifié par ' . ($dossier !== '' ? $dossier : $rdvCode);
        } else {
            $adminBody = 'Votre agent ' . $agentCode . ' a pris un rendez-vous lui-même';
        }
        $adminOk = (bool) PfAdminNotif::push(array(
            'id' => 'rdv:new:' . $rdvCode,
            'type' => 'rdv_new',
            'title' => 'Nouveau rendez-vous',
            'body' => $adminBody,
            'action' => 'ouvrir_rdv',
            'ref' => $rdvCode,
            'unread' => true,
            'scope' => 'all',
            'at' => date('c'),
        ));
    }
    echo json_encode(array(
        'success' => true,
        'work' => $workOk,
        'admin' => $adminOk,
        'notifs' => pf_work_notifs($user),
    ), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($user && (string) ($_GET['ajax'] ?? '') === 'rdv_personnes') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('success' => true) + pf_work_rdv_people((string) ($user['code'] ?? '')), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($user && (string) ($_GET['ajax'] ?? '') === 'encaissement') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $code = (string) ($user['code'] ?? '');
    $amount = pf_work_encaissement($code);
    $parrain = pf_work_parrain_usd($code, $amount);
    $net = pf_work_net_usd($amount, $parrain);
    echo json_encode(array(
        'success' => true,
        'amount' => $amount,
        'label' => pf_work_pay_label($amount) . ' $',
        'parrain' => $parrain,
        'parrain_label' => pf_work_pay_label($parrain) . ' $',
        'net' => $net,
        'net_label' => pf_work_pay_label($net) . ' $',
        'parraine' => pf_work_a_parrain($code),
    ), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($user && (string) ($_GET['ajax'] ?? '') === 'sessions') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $year = (int) ($_GET['year'] ?? 0);
    $month = (int) ($_GET['month'] ?? 0);
    $sessions = pf_work_sessions((string) ($user['code'] ?? ''), $year, $month);
    echo json_encode(array(
        'success' => true,
        'year' => $year,
        'month' => $month,
        'levels' => $sessions['levels'],
        'money' => $sessions['money'],
    ), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($user && (string) ($_GET['ajax'] ?? '') === 'suivi_tombola') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array(
        'success' => true,
        'dossiers' => pf_work_tombola_dossiers((string) ($user['code'] ?? '')),
    ), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($user && (string) ($_GET['ajax'] ?? '') === 'notifs') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array('success' => true, 'notifs' => pf_work_notifs($user)), JSON_UNESCAPED_UNICODE);
    exit;
}
if ($user && (string) ($_GET['ajax'] ?? '') === 'channel_media') {
    if (!$pfMsgBureau) {
        http_response_code(403);
        exit;
    }
    $file = basename((string) ($_GET['f'] ?? ''));
    if (!preg_match('/^[A-Za-z0-9_\-]{6,80}\.(ogg|mp3|opus|m4a|aac|webm|jpg|jpeg|png|webp|gif|pdf|mp4|doc|docx)$/', $file)) {
        http_response_code(404);
        exit;
    }
    pf_work_boot();
    $root = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
    $path = '';
    foreach (array('wa-voices', 'wa-media') as $dir) {
        $try = $root . '/generated/' . $dir . '/' . $file;
        if ($root !== '' && is_file($try)) {
            $path = $try;
            break;
        }
    }
    if ($path === '') {
        http_response_code(404);
        exit;
    }
    $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
    $types = array(
        'ogg' => 'audio/ogg', 'mp3' => 'audio/mpeg', 'opus' => 'audio/ogg', 'm4a' => 'audio/mp4',
        'aac' => 'audio/aac', 'webm' => 'video/webm', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'pdf' => 'application/pdf',
        'mp4' => 'video/mp4', 'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    );
    header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
    header('Content-Length: ' . (string) filesize($path));
    header('Cache-Control: private, max-age=300');
    readfile($path);
    exit;
}
if ($user && (string) ($_GET['ajax'] ?? '') === 'message_file') {
    $want = basename((string) ($_GET['f'] ?? ''));
    $label = $want;
    $allowed = false;
    foreach (pf_work_messages($user) as $item) {
        if ($want !== '' && $item['fichier'] === $want) {
            $allowed = true;
            $label = (string) $item['nom'];
            break;
        }
    }
    pf_work_boot();
    $root = rtrim(str_replace('\\', '/', (string) ($GLOBALS['pf_work_site'] ?? '')), '/');
    $path = $root . '/generated/jobs/messages/' . $want;
    if (!$allowed || $root === '' || !is_file($path)) {
        http_response_code(404);
        exit;
    }
    $safeName = str_replace(array('"', "\r", "\n"), '', $label);
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $safeName . '"');
    header('Content-Length: ' . (string) filesize($path));
    readfile($path);
    exit;
}
$otp = is_array($_SESSION['pf_work_otp'] ?? null) ? $_SESSION['pf_work_otp'] : null;
if ($vue === 'reinit') {
    $otp = null;
}
$csrf = pf_csrf();
$authTitle = 'Connexion';
if ($vue === 'compte') {
    $authTitle = 'Créer un compte';
} elseif ($vue === 'oublie') {
    $authTitle = 'Mot de passe oublié';
} elseif ($vue === 'reinit') {
    $authTitle = 'Nouveau mot de passe';
}
$showLoader = $user && !empty($_SESSION['pf_work_loading']);
unset($_SESSION['pf_work_loading']);
$otpLine = '';
if (is_array($otp)) {
    $otpLine = 'Un code à 4 chiffres a été envoyé par e-mail';
    if (!empty($otp['email_masked'])) {
        $otpLine .= ' (' . (string) $otp['email_masked'] . ')';
    }
    if (!empty($otp['phone_masked']) && !empty($otp['sms_ok'])) {
        $otpLine .= ' et par SMS au ' . (string) $otp['phone_masked'];
    } elseif (!empty($otp['phone_masked'])) {
        $otpLine .= '. Le SMS n\'a pas pu être envoyé au ' . (string) $otp['phone_masked'];
    } else {
        $otpLine .= '. Aucun numéro n\'est lié à ce dossier pour le SMS';
    }
    $otpLine .= '. Valable 5 minutes.';
}
if ($old['code'] === '' && $rememberCode !== '') {
    $old['code'] = $rememberCode;
}
$prenomHello = trim((string) ($user['prenom'] ?? ''));
if ($prenomHello === '') {
    $prenomHello = trim((string) ($user['nom'] ?? 'Agent'));
}
try {
    $hour = (int) (new DateTimeImmutable('now', new DateTimeZone('Africa/Kinshasa')))->format('G');
} catch (Throwable $e) {
    $hour = (int) date('G');
}
$hello = ($hour < 18) ? 'Bonjour' : 'Bonsoir';
$mois = array('janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre');
$moisLabel = ucfirst($mois[(int) date('n') - 1]) . ' ' . date('Y');
$pfMsgChannel = strtolower(trim((string) ($_GET['channel'] ?? '')));
$pfMsgEmbed = (string) ($_GET['embed'] ?? '') === 'channel' && in_array($pfMsgChannel, array('whatsapp', 'tiktok', 'instagram', 'messenger'), true);
$pfMsgBlocked = !$pfMsgBureau && $pfMsgEmbed;
if (!$pfMsgBureau) {
    $pfMsgEmbed = false;
    $pfMsgChannel = '';
}
?><!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#e60023">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <meta name="apple-mobile-web-app-title" content="Work Paisible Fly">
  <meta name="application-name" content="Work Paisible Fly">
  <link rel="manifest" href="/manifest.webmanifest?v=4">
  <link rel="apple-touch-icon" href="https://paisiblefly.com/logo-app.jpg">
  <script>
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.getRegistrations().then(function (regs) {
      var bad = [];
      regs.forEach(function (reg) {
        var url = (reg.active && reg.active.scriptURL) || (reg.waiting && reg.waiting.scriptURL) || '';
        if (url.indexOf('pf-notify.js') === -1) bad.push(reg);
      });
      var tries = 0;
      try { tries = parseInt(sessionStorage.getItem('pf_sw_reset') || '0', 10) || 0; } catch (e) {}
      if (bad.length && tries < 1) {
        try { sessionStorage.setItem('pf_sw_reset', '1'); } catch (e2) {}
        Promise.all(bad.map(function (reg) { return reg.unregister(); })).then(function () { location.reload(); });
        return;
      }
      navigator.serviceWorker.register('/pf-notify.js', { scope: '/' }).catch(function () {});
    }).catch(function () {});
  }
  </script>
  <link rel="apple-touch-icon" href="https://paisiblefly.com/favicon.png">
  <title><?= ($user && $vue !== 'reinit') ? 'Espace de travail' : pf_h($authTitle) ?> — Paisible Fly</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
  <style>
    *{box-sizing:border-box;margin:0;padding:0}
    body.auth{min-height:100vh;font-family:"Segoe UI",Roboto,sans-serif;color:#14301c;display:flex;align-items:center;justify-content:center;padding:48px 16px 28px;background:#1c682b}
    .bg{position:fixed;inset:0;z-index:0;width:100%;height:100%;object-fit:cover;pointer-events:none;background:#1c682b}
    .card{position:relative;z-index:1;width:min(430px,100%);margin-top:36px;padding:62px 28px 26px;border-radius:28px;
      background:linear-gradient(180deg, rgba(255,255,255,.72), rgba(255,255,255,.55));
      border:1px solid rgba(255,255,255,.72);box-shadow:0 22px 48px rgba(10,40,16,.28);backdrop-filter:blur(8px)}
    .avatar{position:absolute;left:50%;top:0;transform:translate(-50%,-50%);width:96px;height:96px;border-radius:50%;
      background:#143d22;color:#fff;display:flex;align-items:center;justify-content:center;font-size:40px;
      box-shadow:0 10px 22px rgba(0,0,0,.22)}
    h1{text-align:center;font-size:1.75rem;letter-spacing:-.02em;color:#12351c}
    .sub{text-align:center;margin:4px 0 18px;color:#314d38;font-size:.98rem}
    .field{display:flex;align-items:center;gap:10px;background:#fff;border-radius:12px;padding:0 12px;margin:0 0 12px;min-height:50px;border:1px solid #e7e7e7}
    .field i{color:#1c1c1c;width:18px;text-align:center}
    .field input{flex:1;border:0;outline:none;font:inherit;font-size:15px;background:transparent;padding:13px 0;color:#1a1a1a;width:100%}
    .eye{border:0;background:transparent;cursor:pointer;color:#222;padding:8px}
    .row{display:flex;align-items:center;justify-content:space-between;gap:10px;margin:2px 2px 16px;font-size:.88rem}
    .check{display:flex;align-items:flex-start;gap:8px;color:#16331f;font-weight:650}
    .check input{accent-color:#178033;width:16px;height:16px;margin-top:2px;flex:none}
    .link{color:#17833a;font-weight:800;text-decoration:none}
    .btn{width:100%;border:0;border-radius:12px;background:#0f5c24;color:#fff;font:inherit;font-weight:800;font-size:1.05rem;
      padding:14px 16px;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:10px}
    .btn.ghost-btn{margin-top:10px;background:transparent;color:#146b2c;border:1.5px solid #1c7a34}
    .or{display:flex;align-items:center;gap:12px;margin:16px 0 14px;color:#31523a;font-size:.92rem}
    .or:before,.or:after{content:"";flex:1;height:1px;background:rgba(20,50,25,.28)}
    .foot{text-align:center;color:#1d3a24;font-size:.95rem}
    .ghost{display:inline-flex;margin-left:8px;border:1.5px solid #1c7a34;color:#146b2c;background:rgba(255,255,255,.45);
      border-radius:999px;padding:7px 14px;font-weight:800;text-decoration:none}
    .err{background:#fff1f2;color:#9f1239;border-radius:10px;padding:10px 12px;margin:0 0 12px;font-size:.86rem;font-weight:700}
    .ok{background:#ecfdf3;color:#166534;border-radius:10px;padding:10px 12px;margin:0 0 12px;font-size:.86rem;font-weight:700}
    .terms{margin:2px 2px 14px}
    .terms span{font-size:.86rem;line-height:1.45;font-weight:650}
    .otp-input{letter-spacing:.4em;text-align:center;font-size:1.3rem;font-weight:800}
    body.app{min-height:100vh;font-family:"Segoe UI",Roboto,sans-serif;background:#0b1c33;color:#1e2433;padding:18px}
    .app-bg{position:fixed;inset:0;z-index:0;width:100%;height:100%;object-fit:cover;pointer-events:none;background:#0b1c33}
    .shell{position:relative;z-index:1;display:flex;gap:16px;min-height:calc(100vh - 36px)}
    .side{width:232px;flex:none;border-radius:28px;padding:22px 16px;color:#fff;display:flex;flex-direction:column;
      background:linear-gradient(180deg,#6a78ff 0%,#8a62f0 38%,#e85aa8 100%)}
    .brand{display:flex;align-items:center;gap:10px;font-weight:800;font-size:1.15rem;margin:4px 8px 22px}
    .brand i{font-size:1.2rem}
    .nav-btn{display:flex;align-items:center;gap:10px;width:100%;border:0;background:transparent;color:#fff;font:inherit;font-weight:650;
      text-align:left;padding:11px 12px;border-radius:12px;margin:0 0 4px;cursor:pointer}
    .nav-btn.is-on{background:#fff;color:#2a2458;font-weight:800}
    .nav-label{flex:1;text-align:left}
    .nav-chev{margin-left:auto;font-size:.72rem;opacity:.85;transition:transform .16s}
    .nav-btn[aria-expanded="true"] .nav-chev{transform:rotate(180deg)}
    .nav-sub{display:flex;flex-direction:column;gap:2px;margin:0 0 6px 6px}
    .nav-sub[hidden]{display:none}
    .nav-sub-item{display:flex;align-items:flex-start;gap:10px;width:100%;border:0;background:transparent;color:#fff;font:inherit;font-weight:650;text-align:left;padding:8px 10px;border-radius:12px;cursor:pointer}
    .nav-sub-item.is-on,.nav-sub-item:hover{background:rgba(255,255,255,.16)}
    .nav-sub-item > i{width:1.15rem;text-align:center;margin-top:.2rem;flex:none}
    .nav-sub-item > span:not(.nav-msg-count){display:block;min-width:0;flex:1}
    .nav-sub-item .sub{display:block;font-size:.68rem;font-weight:600;opacity:.75;margin-top:.12rem}
    .nav-msg-count,.nav-btn.is-on .nav-msg-count{margin-left:auto;min-width:1.35rem;height:1.35rem;padding:0 .38rem;border-radius:999px;background:#e11d48;color:#fff;font-size:.68rem;font-weight:800;display:inline-flex;align-items:center;justify-content:center;align-self:center;flex:none}
    .nav-msg-count[hidden]{display:none !important}
    #side-main{display:flex;flex-direction:column;flex:1;min-height:0}
    .side.is-msg #side-main,.side.is-work #side-main,.side.is-parrain #side-main{display:none}
    #work-msg-nav,#work-job-nav,#work-parrain-nav{display:none;flex-direction:column;gap:.35rem;flex:1;min-height:0;overflow:auto}
    .side.is-msg #work-msg-nav,.side.is-work #work-job-nav,.side.is-parrain #work-parrain-nav{display:flex}
    #work-job-list,#work-job-autres{display:flex;flex-direction:column;gap:.35rem;min-height:0}
    #work-job-autres[hidden]{display:none !important}
    #work-job-nav.is-autres #work-job-list{display:none}
    #work-msg-nav .msg-back,#work-job-nav .msg-back,#work-parrain-nav .msg-back{display:flex;align-items:center;gap:.65rem;width:100%;border:0;cursor:pointer;text-align:left;background:rgba(255,255,255,.14);color:#fff;border-radius:.85rem;padding:.7rem .9rem;font:inherit;font-weight:800;font-size:.86rem;margin-bottom:.35rem}
    #work-msg-nav .msg-head,#work-job-nav .msg-head,#work-parrain-nav .msg-head{padding:.15rem .35rem .45rem;font-size:.68rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:rgba(255,255,255,.55)}
    .work-ch{display:flex;align-items:center;gap:.7rem;width:100%;border:0;cursor:pointer;text-align:left;color:rgba(255,255,255,.92);background:transparent;border-radius:.85rem;padding:.72rem .8rem;font:inherit;font-weight:750;font-size:.88rem}
    .work-ch i{width:1.35rem;text-align:center;flex:none}
    .work-ch > span:not(.nav-msg-count){display:block;min-width:0;flex:1}
    .work-ch .sub{display:block;font-size:.7rem;font-weight:600;opacity:.7;margin-top:.15rem}
    .work-ch.is-on{background:rgba(255,255,255,.2);color:#fff}
    .work-ch:hover{background:rgba(255,255,255,.12);color:#fff}
    #work-inbox{height:calc(100vh - 88px);min-height:420px}
    #work-inbox[hidden]{display:none}
    .ch-app{display:grid;grid-template-columns:minmax(280px,360px) minmax(0,1fr);height:100%;min-height:0;background:#fff;color:#111b21;border-radius:16px;overflow:hidden;box-shadow:0 18px 40px rgba(15,23,42,.18)}
    .ch-side{display:flex;flex-direction:column;min-height:0;height:100%;overflow:hidden;background:#fff;border-right:1px solid #e9edef}
    .ch-side-head{display:flex;align-items:center;justify-content:space-between;flex:none;padding:.85rem 1rem .35rem}
    .ch-side-head h2{margin:0;font-size:1.05rem;display:flex;align-items:center;gap:.45rem}
    .ch-search{margin:0 .75rem .55rem;flex:none;display:flex;align-items:center;gap:.45rem;background:#f0f2f5;border-radius:10px;padding:.55rem .7rem}
    .ch-search input{flex:1;border:0;background:transparent;outline:none;font:inherit;font-size:.86rem}
    .ch-list{flex:1;min-height:0;overflow-x:hidden;overflow-y:scroll;padding:0 0 .4rem;scrollbar-color:#c5cdd6 transparent}
    .ch-list::-webkit-scrollbar,.ch-thread::-webkit-scrollbar{width:8px}
    .ch-list::-webkit-scrollbar-thumb,.ch-thread::-webkit-scrollbar-thumb{background:#c5cdd6;border-radius:8px}
    .ch-item{display:flex;gap:.7rem;align-items:center;width:100%;border:0;border-bottom:1px solid #f0f2f5;background:transparent;text-align:left;padding:.7rem .9rem;cursor:pointer;font:inherit;color:inherit}
    .ch-item.is-on,.ch-item:hover{background:#f0f2f5}
    .ch-item .av{width:2.55rem;height:2.55rem;border-radius:999px;background:#dfe5e7;color:#54656f;display:inline-flex;align-items:center;justify-content:center;font-weight:800;font-size:.72rem;flex:none}
    .ch-item .meta{min-width:0;flex:1}
    .ch-item .ch-line{display:flex;align-items:baseline;justify-content:space-between;gap:.5rem}
    .ch-item .n{flex:1;font-weight:700;font-size:.9rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .ch-item .t{flex:none;font-size:.68rem;color:#667781}
    .ch-item .ch-subline{display:flex;align-items:center;gap:.4rem;margin-top:.12rem}
    .ch-item .p{flex:1;font-size:.78rem;color:#667781;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .ch-item .badge{min-width:1.2rem;height:1.2rem;border-radius:999px;background:#25d366;color:#fff;font-size:.62rem;font-weight:800;display:inline-flex;align-items:center;justify-content:center;padding:0 .3rem;flex:none}
    .ch-main{display:flex;flex-direction:column;min-width:0;min-height:0;height:100%;overflow:hidden;background:#efeae2}
    .ch-head{display:flex;align-items:center;gap:.6rem;flex:none;padding:.7rem 1rem;background:#f0f2f5;border-bottom:1px solid #e9edef}
    .ch-head h3{margin:0;font-size:.95rem}
    #ch-sub.is-live{color:#25d366;font-weight:650}
    .ch-thread{flex:1;min-height:0;overflow-x:hidden;overflow-y:scroll;padding:1rem .9rem;display:flex;flex-direction:column;gap:.35rem;scrollbar-color:#b8c0c8 transparent}
    #ch-jump{align-self:center;margin:0 0 .35rem;border:0;border-radius:999px;background:#111b21;color:#fff;font:inherit;font-size:.75rem;font-weight:700;padding:.35rem .7rem;cursor:pointer}
    .ch-bubble{max-width:min(75%,420px);width:fit-content;padding:.4rem .6rem .25rem;border-radius:8px;font-size:.9rem;line-height:1.4;word-break:break-word;box-shadow:0 1px 1px rgba(0,0,0,.08)}
    .ch-bubble.in{align-self:flex-start;background:#fff;border-top-left-radius:0}
    .ch-bubble.out{align-self:flex-end;background:#d9fdd3;border-top-right-radius:0}
    .ch-bubble small,.ch-meta time{display:block;font-size:.66rem;color:#667781}
    .ch-meta{display:flex;align-items:center;justify-content:flex-end;gap:.28rem;margin-top:.12rem}
    .ch-bell{font-size:.68rem;color:#98a2ab;line-height:1}
    .ch-bell.is-read{color:#53bdeb}
    .ch-ticks{font-size:.72rem;color:#8696a0;line-height:1;letter-spacing:-.08em}
    .ch-ticks.is-read{color:#53bdeb}
    .ch-photo{display:block;width:100%;max-width:280px;height:auto;min-height:140px;object-fit:cover;border-radius:8px;margin:0 0 .35rem;background:#dfe5e7}
    .ch-bubble.has-photo,.ch-bubble.has-cards{width:300px;max-width:92%;box-sizing:border-box}
    .ch-video{display:block;width:auto;max-width:min(320px,100%);max-height:360px;border-radius:8px;margin:.15rem 0;background:#111}
    .ch-file{display:flex;align-items:center;gap:.45rem;min-width:180px;max-width:280px;margin:.2rem 0;padding:.45rem .6rem;border-radius:8px;background:rgba(255,255,255,.72);color:#0b3d6e;font-weight:750;font-size:.82rem;text-decoration:none}
    .ch-cta{display:flex;align-items:center;justify-content:center;width:100%;box-sizing:border-box;margin-top:.35rem;padding:.42rem .65rem;border:0;border-top:1px solid rgba(0,0,0,.06);border-radius:8px;background:transparent;color:#128C7E;font:inherit;font-weight:750;font-size:.78rem;text-decoration:none;cursor:pointer}
    .ch-cta.is-used,.ch-bubble.out .ch-cta.is-used{color:#111}
    .ch-copy{white-space:pre-wrap}
    .ch-bubble.has-cards{width:320px;max-width:92%;box-sizing:border-box;padding:.35rem .35rem .15rem}
    .ch-cards{display:flex;gap:.4rem;width:100%;overflow-x:auto;padding:.1rem 0 .25rem;scroll-snap-type:x mandatory;-webkit-overflow-scrolling:touch;scrollbar-width:none}
    .ch-cards::-webkit-scrollbar{display:none}
    .ch-card{flex:0 0 100%;width:100%;min-width:100%;scroll-snap-align:start;margin:0;border-radius:10px;overflow:hidden;background:#fff;color:#111}
    .ch-card img{display:block;width:100%;height:200px;min-height:200px;object-fit:cover;object-position:center;border-radius:0;margin:0;background:#dfe5e7}
    .ch-card b{display:block;padding:.45rem .6rem .15rem;font-size:.82rem;line-height:1.3;white-space:pre-wrap}
    .ch-card .ch-cta{margin:0;border-radius:0;color:#00a884;background:#fff;border-top:1px solid #e9edef}
    .ch-audio{display:flex;align-items:center;gap:.45rem;min-width:210px;max-width:280px}
    .ch-audio button{width:34px;height:34px;border:0;border-radius:50%;background:#00a884;color:#fff;cursor:pointer;flex:none;font-size:.85rem}
    .ch-wave{position:relative;flex:1;height:28px;cursor:pointer}
    .ch-wave-base,.ch-wave-on{position:absolute;left:0;top:0;height:100%;display:flex;align-items:center;gap:2px}
    .ch-wave-base{right:0}
    .ch-wave i{display:block;width:3px;border-radius:2px;background:rgba(17,27,33,.28);flex:none}
    .ch-wave-on{width:0;overflow:hidden}
    .ch-wave-on i{background:#027a68}
    .ch-dur{flex:none;min-width:2.2rem;font-size:.68rem;color:#667781;font-variant-numeric:tabular-nums}
    @media(max-width:900px){.ch-bubble{max-width:92%}.ch-bubble.has-cards{width:min(320px,92vw)}.ch-photo{max-width:100%}}
    .ch-empty{text-align:center;color:#667781;padding:2rem 1rem}
    .ch-compose{display:flex;gap:.45rem;align-items:center;flex:none;padding:.55rem .7rem;background:#f0f2f5;border-top:1px solid #e9edef}
    .ch-compose input{flex:1;border:0;border-radius:10px;background:#fff;padding:.7rem .9rem;font:inherit;outline:none}
    .ch-compose button{width:2.6rem;height:2.6rem;border:0;border-radius:999px;background:#00a884;color:#fff;cursor:pointer;flex:none}
    .ch-compose button:disabled,.ch-compose input:disabled{opacity:.5;cursor:default}
    .ch-app.is-instagram .ch-bubble.out{background:#3797f0;color:#fff}
    .ch-app.is-instagram .ch-bubble.out small{color:rgba(255,255,255,.8)}
    .ch-app.is-instagram .ch-compose button{background:#0095f6}
    .ch-app.is-instagram .ch-item .badge{background:#e1306c}
    .ch-app.is-messenger .ch-bubble.out{background:#0084ff;color:#fff}
    .ch-app.is-messenger .ch-bubble.out small{color:rgba(255,255,255,.8)}
    .ch-app.is-messenger .ch-main{background:#fff}
    .ch-app.is-messenger .ch-compose button{background:#0084ff}
    .ch-app.is-messenger .ch-item .badge{background:#0084ff}
    .ch-app.is-tiktok .ch-bubble.out{background:#fe2c55;color:#fff}
    .ch-app.is-tiktok .ch-bubble.out small{color:rgba(255,255,255,.8)}
    .ch-app.is-tiktok .ch-main{background:#f8f8f8}
    .ch-app.is-tiktok .ch-compose button{background:#111}
    .ch-app.is-tiktok .ch-item .badge{background:#fe2c55}
    #ch-thread-back{display:none;border:0;background:transparent;color:#111b21;cursor:pointer;font-size:1rem}
    @media(max-width:900px){#ch-thread-back{display:inline-flex}.ch-app{grid-template-columns:1fr}.ch-app .ch-main{display:none}.ch-app.is-thread .ch-main{display:flex}.ch-app.is-thread .ch-side{display:none}}
    .side-card{margin-top:auto;background:rgba(255,255,255,.18);border-radius:18px;padding:14px}
    .side-card strong{display:block;margin-bottom:4px}
    .side-card p{font-size:.82rem;line-height:1.35;margin-bottom:10px}
    .side-card .espace-nom{display:block;text-align:center;color:#fff;font-weight:800;padding:4px 0 2px}
    .main{flex:1;background:transparent;border-radius:28px;padding:26px 28px 22px;min-width:0}
    .top{display:flex;align-items:flex-start;justify-content:space-between;gap:16px}
    .top.is-off{display:none !important}
    .top h1{text-align:left;font-size:1.7rem;color:#2a3142}
    .top p{color:#6b728c;margin-top:4px}
    .top-tools{display:flex;align-items:center;gap:10px}
    .new-task{border:0;background:#fff;border-radius:14px;padding:12px 16px;font:inherit;font-weight:800;color:#2a3142;box-shadow:0 8px 20px rgba(40,50,90,.08)}
    .search,.ico-btn{width:42px;height:42px;border-radius:14px;border:0;background:rgba(255,255,255,.94);color:#0b3d6e;box-shadow:0 8px 22px rgba(15,40,80,.12);display:inline-flex;align-items:center;justify-content:center;cursor:pointer;transition:transform .16s,box-shadow .16s}
    .search{border-radius:14px}
    .search:hover,.ico-btn:hover{transform:translateY(-2px);box-shadow:0 12px 26px rgba(15,40,80,.18)}
    .search i{color:#0b3d6e;font-size:.95rem}
    #btn-install[hidden]{display:none !important}
    #btn-install i{color:#0b3d6e;font-size:1.05rem}
    .pf-tip{position:fixed;z-index:72;width:min(280px,calc(100vw - 20px));background:#fff;color:#1e2433;border:1px solid #e2e8f0;border-radius:16px;box-shadow:0 16px 36px rgba(15,23,42,.16);padding:14px 14px 12px;font-family:"Segoe UI",Roboto,sans-serif;opacity:0;transform:scale(.94);transition:opacity .22s ease,transform .22s ease;pointer-events:none}
    .pf-tip.is-on{opacity:1;transform:scale(1);pointer-events:auto}
    .pf-tip.is-out{opacity:0;transform:scale(.94);pointer-events:none}
    .pf-tip p{margin:0 0 12px;font-size:.9rem;line-height:1.45;font-weight:650}
    .pf-tip .pf-tip-ok{border:0;border-radius:10px;background:#0b3d6e;color:#fff;font:inherit;font-weight:800;font-size:.86rem;padding:8px 16px;cursor:pointer}
    .pf-tip-arrow{position:absolute;width:14px;height:14px;background:#fff;border:1px solid #e2e8f0;transform:rotate(45deg)}
    .pf-tip[data-arrow="up"] .pf-tip-arrow{top:-8px;border-right:0;border-bottom:0}
    .pf-tip[data-arrow="down"] .pf-tip-arrow{bottom:-8px;border-left:0;border-top:0}
    .pf-tip[data-arrow="left"] .pf-tip-arrow{left:-8px;border-right:0;border-top:0}
    .pf-tip[data-arrow="right"] .pf-tip-arrow{right:-8px;border-left:0;border-bottom:0}
    #install-sheet{position:fixed;inset:0;z-index:80;background:rgba(6,14,32,.45);display:flex;align-items:flex-end;justify-content:center;padding:16px}
    #install-sheet[hidden]{display:none !important}
    #install-sheet div{width:min(420px,100%);background:#fff;border-radius:18px;padding:18px 16px 14px;box-shadow:0 16px 40px rgba(15,23,42,.2)}
    #install-sheet p{margin:0 0 12px;color:#0f172a;font-weight:650;line-height:1.45}
    #install-sheet button{border:0;border-radius:12px;background:#0b3d6e;color:#fff;font:inherit;font-weight:800;padding:10px 16px;cursor:pointer}
    .search.is-on{background:#0b3d6e;color:#fff;box-shadow:0 0 0 3px #2563eb}
    .search.is-on i{color:#fff}
    .top-tools{position:relative}
    .work-search{display:none;position:absolute;top:calc(100% + 8px);left:0;z-index:45;width:min(420px,calc(100vw - 28px));background:#fff;border-radius:16px;border:1px solid #e2e8f0;box-shadow:0 20px 50px rgba(15,23,42,.18);padding:10px}
    .work-search.is-on{display:block}
    .work-search input{width:100%;border:1.5px solid #dbe4ee;border-radius:12px;padding:12px;font:inherit;font-size:16px;outline:none;color:#0f172a}
    .work-search input:focus{border-color:#2563eb}
    .work-search ul{list-style:none;margin:8px 0 0;max-height:min(52vh,360px);overflow:auto}
    .work-search li button{width:100%;text-align:left;border:0;background:transparent;border-radius:10px;padding:10px;cursor:pointer;font:inherit}
    .work-search li button:hover,.work-search li button:focus{background:#eff6ff}
    .work-search b{display:block;color:#0f172a;font-size:.92rem}
    .work-search em{display:block;margin-top:2px;color:#64748b;font-size:.75rem;font-style:normal}
    .work-search .empty{color:#64748b;font-size:.86rem;padding:8px 4px}
    .is-find{box-shadow:0 0 0 3px #2563eb !important;border-radius:14px}
    .who{position:relative;width:44px;height:44px;border-radius:50%;background:linear-gradient(145deg,#0b3d6e,#1d4ed8);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:800;border:2px solid #fff;cursor:pointer;overflow:hidden;box-shadow:0 8px 20px rgba(11,61,110,.28);padding:0}
    .who img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:center 20%;display:block}
    .hello-card{display:flex;align-items:center;gap:16px;background:rgba(255,255,255,.78);border:1px solid rgba(255,255,255,.8);border-radius:22px;padding:14px 16px;box-shadow:0 14px 34px rgba(15,40,80,.08)}
    .hello-card[hidden]{display:none !important}
    .hello-photo{position:relative;width:74px;height:74px;border-radius:50%;border:0;padding:0;overflow:hidden;cursor:zoom-in;background:#0b3d6e;color:#fff;font-size:1.6rem;font-weight:800;display:flex;align-items:center;justify-content:center;flex:none;box-shadow:0 10px 24px rgba(11,61,110,.25)}
    .hello-photo img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:center 20%;display:block;border-radius:50%}
    .hello-card h1{font-size:1.45rem}
    .hello-card p{max-width:62ch;line-height:1.45}
    .hello-card .hello-code{font-size:inherit;font-weight:inherit;letter-spacing:inherit;color:#0b3d6e}
    #work-job-view{width:100%;height:calc(100vh - 48px);min-height:680px;border:0;background:transparent;border-radius:18px}
    #work-job-view[hidden]{display:none !important}
    /* pf-share-v7 */
    #pf-job-share{position:fixed;z-index:47;top:max(10px, env(safe-area-inset-top));right:12px;display:flex;flex-direction:column;align-items:flex-end;gap:8px}
    #pf-job-share[hidden]{display:none !important}
    #pf-job-share .pf-share-btn{height:34px;border:0;border-radius:999px;padding:0 11px 0 9px;background:linear-gradient(180deg,#ff4d4d,#e10600);color:#fff;display:inline-flex;align-items:center;gap:6px;cursor:pointer;box-shadow:0 8px 18px rgba(225,6,0,.35);font:800 .78rem "Segoe UI",sans-serif}
    #pf-job-share .pf-share-btn i{font-size:.85rem}
    #pf-job-share .pf-share-menu{min-width:210px;padding:8px;border-radius:16px;background:#fff;box-shadow:0 18px 40px rgba(15,23,42,.18);display:flex;flex-direction:column;gap:4px}
    #pf-job-share .pf-share-menu[hidden]{display:none !important}
    #pf-job-share .pf-share-menu button{display:flex;align-items:center;gap:10px;width:100%;border:0;background:transparent;border-radius:12px;padding:10px 12px;font:750 .92rem "Segoe UI",sans-serif;color:#0f172a;cursor:pointer;text-align:left}
    #pf-job-share .pf-share-menu button i{width:18px;text-align:center}
    #pf-job-share .pf-share-menu button.is-on{background:#eff6ff;color:#0b3d6e}
    #pf-job-share .pf-share-menu button:hover{background:#f8fafc}
    #pfJobShareToast{position:fixed;z-index:47;left:50%;bottom:max(24px, env(safe-area-inset-bottom));transform:translateX(-50%);background:#0b3d6e;color:#fff;border-radius:999px;padding:10px 16px;font:700 .86rem "Segoe UI",sans-serif}
    @media(max-width:900px){
      #pf-job-share{top:14px;right:max(12px, env(safe-area-inset-right));z-index:80}
      body.app.is-app #pf-job-share{top:calc(max(36px, env(safe-area-inset-top)) + 10px)}
      body.app.is-form #pf-job-share{display:flex !important}
      #pf-job-share .pf-share-btn{height:42px;padding:0 14px;background:#fff;color:#e10600;box-shadow:0 8px 20px rgba(15,23,42,.28)}
      #pf-job-share .pf-share-btn i{color:#e10600}
    }
    #pfJobShareToast[hidden]{display:none !important}
    body.app.is-tv{overflow:hidden;height:100dvh}
    body.app.is-tv .shell{height:calc(100dvh - 36px);min-height:0;overflow:hidden}
    body.app.is-tv .main{display:flex;flex-direction:column;min-height:0;overflow:hidden;height:100%}
    body.app.is-tv #work-job-view{flex:1;height:auto;min-height:0;max-height:100%}
    body.app.is-tv .mob-menu{display:none !important}
    .tv-veil{display:none}
    body.app.is-tv .tv-veil{display:block !important;position:fixed;inset:0;z-index:1;pointer-events:none;background:linear-gradient(180deg, rgba(238,242,247,.62), rgba(238,242,247,.74));-webkit-transform:translate3d(0,0,0);transform:translate3d(0,0,0)}
    body.app.is-form .tv-veil{display:none !important}
    body.app.is-form #work-job-view{background:transparent}
    body.app.is-tv .app-bg{-webkit-transform:translateZ(0);transform:translateZ(0)}
    body.app.is-tv .shell{position:relative;z-index:2}
    #work-profil{display:none}
    #work-profil.is-on{display:block}
    #dash-home.is-off{display:none}
    .settings-page{max-width:920px}
    .settings-page h2{text-align:left;font-size:1.55rem;color:#fff;margin:0 0 6px}
    .settings-page .subh{color:#fff;margin:0 0 18px}
    .set-card{background:#fff;border-radius:18px;padding:22px;box-shadow:0 12px 32px rgba(15,23,42,.06);border:1px solid rgba(15,23,42,.04)}
    .set-profile{display:grid;grid-template-columns:auto 1fr auto;gap:20px 28px;align-items:end}
    .set-photo-block{display:flex;align-items:center;gap:16px}
    .set-ava{width:72px;height:72px;border-radius:50%;overflow:hidden;background:linear-gradient(145deg,#38bdf8,#1d4ed8);display:grid;place-items:center;color:#fff;font-weight:800;font-size:1.15rem;border:3px solid #e2e8f0;flex:none}
    .set-ava img{width:100%;height:100%;object-fit:cover;display:block}
    .set-photo-actions{display:flex;flex-direction:column;gap:6px}
    .set-photo-actions .hint{font-size:.75rem;color:#94a3b8;margin:0}
    .btn-ghost{display:inline-flex;align-items:center;gap:8px;background:#fff;border:1px solid #dbe3ef;border-radius:10px;padding:9px 14px;font:inherit;font-size:.84rem;font-weight:650;color:#0b3d6e;cursor:pointer}
    .btn-ghost svg{width:16px;height:16px}
    .set-fields{display:grid;grid-template-columns:1fr 1fr;gap:14px;min-width:0}
    .set-field label{display:block;font-size:.78rem;font-weight:700;color:#475569;margin-bottom:6px}
    .set-field input{width:100%;border:1px solid #dbe3ef;border-radius:10px;padding:11px 12px;font:inherit;font-size:.9rem;color:#0f172a;background:#fff}
    .set-field input[readonly]{background:#f8fafc;color:#64748b}
    .btn-primary{border:0;border-radius:10px;padding:12px 18px;background:#0b3d6e;color:#fff;font:inherit;font-weight:700;font-size:.88rem;cursor:pointer;white-space:nowrap}
    .set-back{margin:0 0 14px;border:0;background:transparent;color:#e8eef7;font:inherit;font-weight:700;cursor:pointer}
    .set-msg{margin:10px 0 0;font-size:.84rem;font-weight:700;color:#166534}
    @media(max-width:800px){.set-profile,.set-fields{grid-template-columns:1fr}.btn-primary{width:100%}}
    #work-profil{display:none}
    #work-profil.is-on{display:block}
    #dash-home.is-off{display:none}
    .settings-page{max-width:920px}
    .settings-page > h1{text-align:left;font-size:1.75rem;color:#ffffff !important;margin:0 0 6px;font-weight:800}
    .settings-page > .subh{color:#ffffff !important;margin:0 0 22px}
    .set-card{background:#fff;border-radius:18px;padding:22px 22px 20px;box-shadow:0 12px 32px rgba(15,23,42,.06);border:1px solid rgba(15,23,42,.04)}
    .set-profile{display:grid;grid-template-columns:auto 1fr auto;gap:20px 28px;align-items:end}
    .set-photo-block{display:flex;align-items:center;gap:16px}
    .set-ava{width:72px;height:72px;border-radius:50%;overflow:hidden;background:linear-gradient(145deg,#38bdf8,#1d4ed8);display:grid;place-items:center;color:#fff;font-weight:800;font-size:1.15rem;border:3px solid #e2e8f0;flex:none}
    .set-ava img{width:100%;height:100%;object-fit:cover;display:block}
    .set-photo-actions{display:flex;flex-direction:column;gap:6px}
    .set-photo-actions .hint{font-size:.75rem;color:#94a3b8;margin:0}
    .btn-ghost{display:inline-flex;align-items:center;gap:8px;background:#fff;border:1px solid #dbe3ef;border-radius:10px;padding:9px 14px;font:inherit;font-size:.84rem;font-weight:650;color:#0b3d6e;cursor:pointer}
    .btn-ghost svg{width:16px;height:16px}
    .set-fields{display:grid;grid-template-columns:1fr 1fr;gap:14px;min-width:0}
    .set-field label{display:block;font-size:.78rem;font-weight:700;color:#475569;margin-bottom:6px}
    .set-field input{width:100%;border:1px solid #dbe3ef;border-radius:10px;padding:11px 12px;font:inherit;font-size:.9rem;color:#0f172a;background:#fff}
    .set-field input[readonly]{background:#f8fafc;color:#64748b}
    .btn-primary{border:0;border-radius:10px;padding:12px 18px;background:#0b3d6e;color:#fff;font:inherit;font-weight:700;font-size:.88rem;cursor:pointer;white-space:nowrap}
    .set-back{border:0;background:transparent;color:#e8eef7;font:inherit;font-weight:700;cursor:pointer;margin:0 0 14px;padding:0}
    .set-msg{margin:10px 0 0;font-size:.84rem;font-weight:700;color:#166534}
    .set-field select{width:100%;border:1px solid #dbe3ef;border-radius:10px;padding:11px 12px;font:inherit;font-size:.9rem;color:#0f172a;background:#fff}
    .set-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-top:16px}
    .set-card h2{margin:0 0 16px;font-size:1.05rem;color:#0b3d6e;font-weight:800;display:flex;align-items:center;gap:10px;text-align:left}
    .set-card h2 .ico{width:34px;height:34px;border-radius:10px;flex:none;background:#eff6ff;color:#2563eb;display:grid;place-items:center}
    .set-card h2 .ico svg{width:18px;height:18px}
    .pw-wrap{position:relative}
    .pw-wrap input{padding-right:42px}
    .pw-wrap .eye-set{position:absolute;right:8px;top:50%;transform:translateY(-50%);border:0;background:transparent;color:#94a3b8;cursor:pointer;font-size:1rem}
    .seg{display:flex;background:#f1f5f9;border-radius:10px;padding:3px;gap:2px}
    .seg button{flex:1;border:0;background:transparent;border-radius:8px;padding:8px 10px;font:inherit;font-size:.8rem;font-weight:650;color:#64748b;cursor:pointer}
    .seg button.is-on{background:#0b3d6e;color:#fff}
    .btn-primary.block,.btn-ghost.block{width:100%;justify-content:center;margin-top:14px}
    .set-card .subh{color:#64748b;font-size:.88rem;line-height:1.45}
    @media(max-width:900px){.set-profile,.set-fields,.set-grid{grid-template-columns:1fr}.btn-primary{width:100%}}
    #pf-at-msg{position:fixed;inset:0;z-index:120;display:flex;align-items:center;justify-content:center;padding:18px;background:rgba(6,14,32,.55)}
    #pf-at-msg[hidden]{display:none !important}
    #pf-at-msg .pf-at-msg-card{width:min(100%,380px);background:#fff;color:#0f172a;border-radius:22px;padding:22px 20px 18px;box-shadow:0 24px 60px rgba(15,23,42,.28);text-align:center}
    #pf-at-msg h2{margin:0 0 10px;color:#0b3d6e;font-size:1.15rem}
    #pf-at-msg p{margin:0 0 16px;color:#334155;line-height:1.45;font-size:.95rem}
    #pf-at-msg button{border:0;border-radius:12px;background:#0b3d6e;color:#fff;font:inherit;font-weight:800;min-width:96px;padding:10px 28px;cursor:pointer}
    #pf-at-rdv{position:fixed;inset:0;z-index:120;display:flex;align-items:center;justify-content:center;padding:18px;background:rgba(6,14,32,.55)}
    #pf-at-rdv[hidden]{display:none !important}
    #pf-at-rdv .pf-at-rdv-card{width:min(100%,420px);background:linear-gradient(180deg,#ffffff,#f3f8ff);color:#0f172a;border-radius:24px;padding:26px 22px 20px;box-shadow:0 24px 60px rgba(15,23,42,.28);text-align:center;animation:pfAtRdvIn .35s ease}
    #pf-at-rdv h2{margin:0 0 8px;color:#0b3d6e;font-size:1.2rem}
    #pf-at-rdv p{margin:0 0 16px;color:#334155;line-height:1.45;font-size:.98rem}
    #pf-at-rdv select{width:100%;border:1.5px solid #bfdbfe;border-radius:14px;background:#fff;color:#0b3d6e;font:inherit;font-weight:750;padding:12px 14px;margin:0 0 16px}
    #pf-at-rdv button{border:0;border-radius:12px;background:#0b3d6e;color:#fff;font:inherit;font-weight:800;min-width:120px;padding:10px 22px;cursor:pointer}
    #pf-at-rdv button[hidden],#pf-at-rdv-next[hidden]{display:none !important}
    #work-suivi-pop{position:fixed;inset:0;z-index:130;display:flex;align-items:center;justify-content:center;padding:18px;background:rgba(6,14,32,.55)}
    #work-suivi-pop[hidden]{display:none !important}
    #work-suivi-pop .work-suivi-card{position:relative;width:min(100%,400px);background:linear-gradient(180deg,#ffffff,#f3f8ff);color:#0f172a;border-radius:24px;padding:26px 22px 18px;box-shadow:0 24px 60px rgba(15,23,42,.28);animation:pfAtRdvIn .35s ease}
    #work-suivi-pop h2{margin:0 36px 14px 0;color:#0b3d6e;font-size:1.2rem}
    #work-suivi-pop ul{list-style:none;margin:0;display:flex;flex-direction:column;gap:8px}
    #work-suivi-pop li{display:flex;align-items:center;gap:10px;border-radius:14px;background:#fff;border:1px solid #dbe7f5;padding:12px 14px;font-weight:750;color:#0f172a}
    #work-suivi-pop .work-suivi-go{display:flex;align-items:center;gap:10px;width:100%;border:0;background:transparent;padding:0;font:inherit;font-weight:750;color:inherit;cursor:pointer;text-align:left}
    #work-suivi-pop li i{width:18px;text-align:center;color:#0b3d6e}
    #work-suivi-close{position:absolute;top:12px;right:12px;width:36px;height:36px;border:0;border-radius:50%;background:#f1f5f9;color:#64748b;font-size:1.2rem;cursor:pointer}
    @keyframes pfAtRdvIn{from{opacity:0;transform:translateY(12px) scale(.96)}to{opacity:1;transform:none}}
    #photo-zoom{display:none;position:fixed;inset:0;z-index:90;background:rgba(6,14,32,.82);align-items:center;justify-content:center}
    #photo-zoom.is-on{display:flex}
    #photo-zoom img{max-width:86vw;max-height:78vh;border-radius:18px;box-shadow:0 24px 60px rgba(0,0,0,.4);transform-origin:center center;cursor:grab;user-select:none}
    .zoom-bar{position:absolute;bottom:22px;display:flex;gap:8px}
    .zoom-bar button{border:0;background:#fff;color:#0b3d6e;border-radius:12px;min-width:44px;height:40px;font:inherit;font-weight:800;cursor:pointer}
    .menu-wrap{position:relative}
    .ico-btn{width:42px;height:42px;border-radius:50%;border:0;background:#fff;box-shadow:0 8px 20px rgba(40,50,90,.08);display:flex;align-items:center;justify-content:center;cursor:pointer;position:relative}
    .ico-btn svg{width:18px;height:18px;stroke:#0b3a6e}
    #btn-messages .dot{display:none}
    .ico-count{position:absolute;top:-7px;right:-8px;min-width:18px;height:18px;padding:0 4px;border-radius:999px;background:#e11d48;color:#fff;font-size:10px;font-weight:800;line-height:18px;text-align:center;box-shadow:0 0 0 2px #fff}
    .ico-count[hidden]{display:none}
    @keyframes espMsgIcoRing{0%,100%{box-shadow:0 8px 20px rgba(15,23,42,.06)}50%{box-shadow:0 0 0 4px rgba(37,99,235,.18),0 10px 24px rgba(37,99,235,.18)}}
    #espace-modal-message{display:none;position:fixed;inset:0;z-index:80;align-items:center;justify-content:center;padding:16px}
    #espace-modal-message.is-open{display:flex}
    .esp-msg-veil{position:absolute;inset:0;background:radial-gradient(ellipse at 15% 85%,rgba(59,130,246,.22),transparent 45%),radial-gradient(ellipse at 88% 12%,rgba(37,99,235,.28),transparent 48%),rgba(8,20,48,.52);backdrop-filter:blur(8px)}
    .esp-msg-card{position:relative;z-index:1;width:min(100%,440px);max-height:min(92vh,760px);overflow:auto;background:radial-gradient(ellipse 70% 45% at 8% 0%,rgba(147,197,253,.45),transparent 55%),#fff;border-radius:28px;padding:1.6rem 1.3rem 1.3rem;box-shadow:0 28px 70px rgba(15,23,42,.28)}
    .esp-msg-close{position:absolute;top:12px;right:12px;width:36px;height:36px;border:0;border-radius:50%;background:#f1f5f9;color:#94a3b8;cursor:pointer}
    .esp-msg-hero{width:82px;height:82px;margin:0 auto 1rem;border-radius:50%;background:linear-gradient(145deg,#60a5fa,#2563eb);color:#fff;display:grid;place-items:center;box-shadow:0 0 0 10px rgba(59,130,246,.12)}
    .esp-msg-hero svg{width:36px;height:36px}
    .esp-msg-title{text-align:center;letter-spacing:.08em;color:#0b3d6e;font-size:1.45rem}
    .esp-msg-sub{text-align:center;color:#64748b;font-size:.88rem;margin:.45rem auto 1rem;max-width:34ch}
    .esp-msg-box{display:flex;gap:.75rem;border:1.5px solid #bfdbfe;border-radius:16px;padding:.9rem;background:#f8fbff;margin-bottom:.75rem}
    .esp-msg-box.is-locked{border-color:#e2e8f0;background:#f8fafc}
    .esp-msg-ico{width:38px;height:38px;border-radius:50%;flex:none;background:linear-gradient(145deg,#60a5fa,#2563eb);color:#fff;display:grid;place-items:center}
    .esp-msg-box.is-locked .esp-msg-ico{background:#e2e8f0;color:#94a3b8}
    .esp-msg-ico svg{width:17px;height:17px}
    #esp-msg-admin-text{font-size:.94rem;color:#0f172a;line-height:1.5;white-space:pre-wrap;font-weight:600}
    #esp-msg-admin-text.is-empty{color:#94a3b8;font-style:italic;font-weight:500}
    .esp-msg-one{padding:.35rem 0;border-top:1px solid #e2e8f0}
    .esp-msg-one:first-child{border-top:0;padding-top:0}
    .esp-msg-time{display:block;margin-top:.2rem;font-size:.72rem;color:#64748b;font-weight:650}
    .esp-msg-docs{display:none;flex-direction:column;gap:.55rem;margin-bottom:.9rem}
    .esp-msg-docs.is-on{display:flex}
    .esp-msg-reply,.esp-msg-upload{display:flex;flex-direction:column;gap:.45rem;margin-top:.75rem}
    .esp-msg-reply[hidden],.esp-msg-upload[hidden]{display:none}
    .esp-msg-reply textarea{min-height:80px;border:1.5px solid #bfdbfe;border-radius:12px;padding:.6rem;font:inherit}
    .esp-msg-reply button,.esp-msg-upload button{border:0;border-radius:999px;background:#2563eb;color:#fff;font-weight:800;padding:.65rem 1rem;cursor:pointer}
    .esp-msg-reply button:disabled,.esp-msg-upload button:disabled{opacity:.65;cursor:wait}
    .esp-msg-upload label{font-size:.82rem;font-weight:700;color:#0b3d6e}
    .esp-send-note{margin:0;min-height:1.1em;font-size:.8rem;font-weight:700;color:#b45309}
    .esp-send-note.is-ok{color:#15803d}
    .esp-msg-doc{display:flex;align-items:center;gap:.7rem;padding:.7rem .75rem;border-radius:16px;background:#f8fbff;border:1.5px solid #bfdbfe;color:#0b3d6e;text-decoration:none;font-weight:750}
    .esp-msg-lock-hint{display:none;margin:.15rem 0 .75rem;font-size:.78rem;color:#b45309;background:#fffbeb;border:1px solid #fde68a;border-radius:12px;padding:.55rem .7rem;font-weight:650}
    .esp-msg-lock-hint.is-on{display:block}
    .user-menu-dd,.notif-dd{display:none;position:absolute;top:calc(100% + 10px);right:0;z-index:40;background:#fff;border-radius:16px;border:1px solid #e2e8f0;box-shadow:0 20px 50px rgba(15,23,42,.16)}
    .user-menu-dd.is-open{display:block}
    .user-menu-dd{width:min(280px,calc(100vw - 32px));padding:10px}
    .user-menu-head{padding:10px 12px 12px;border-bottom:1px solid #eef2f7;margin-bottom:6px}
    .user-menu-head strong{display:block;font-size:.9rem;font-weight:800;color:#0f172a;text-transform:uppercase;letter-spacing:.03em}
    .user-menu-head span{display:block;margin-top:3px;font-size:.75rem;color:#64748b;word-break:break-all}
    .user-menu-dd button,.user-menu-dd a{display:flex;align-items:center;gap:10px;width:100%;border:0;background:transparent;border-radius:10px;padding:10px 12px;font:inherit;font-size:.86rem;font-weight:600;color:#334155;cursor:pointer;text-align:left;text-decoration:none}
    .user-menu-dd button:hover,.user-menu-dd a:hover{background:#f1f5f9;color:#0b3d6e}
    .user-menu-dd .is-danger{color:#dc2626}
    .user-menu-dd .is-danger:hover{background:#fef2f2;color:#dc2626}
    .user-menu-dd svg{width:16px;height:16px;flex:none}
    .notif-dd{width:min(22rem,86vw);max-height:22rem;overflow:hidden;display:none;flex-direction:column;z-index:80}
    .notif-dd.is-open{display:flex}
    #notif-list{overflow:auto;min-height:0;-webkit-overflow-scrolling:touch}
    .notif-dd-head{display:flex;align-items:center;justify-content:space-between;padding:14px 16px;border-bottom:1px solid #eef2f7}
    .notif-dd-head strong{font-size:.95rem;color:#0f172a}
    .notif-dd-head button{border:0;background:transparent;color:#0d9488;font-weight:750;font-size:.78rem;cursor:pointer}
    .notif-empty{padding:28px 18px;text-align:center;color:#64748b;font-size:.88rem}
    .notif-one{padding:12px 16px;border-bottom:1px solid #eef2f7;border-left:4px solid transparent;font-size:.84rem;color:#64748b;line-height:1.4;cursor:pointer}
    .notif-one b{font-weight:500;color:#64748b}
    .notif-one.is-unread{background:#dbeafe;border-left-color:#1d4ed8;color:#0f172a}
    .notif-one.is-unread b{font-weight:800;color:#0b3d6e}
    .notif-one span{display:block;margin-top:4px;color:#64748b;font-size:.72rem}
    .block-title{margin:22px 0 12px;font-size:1.05rem;color:#fff;text-shadow:0 1px 3px rgba(0,0,0,.55)}
    .projects{display:grid;grid-template-columns:repeat(3,1fr);gap:14px}
    .proj{border-radius:18px;color:#fff;padding:16px;min-height:132px;display:flex;flex-direction:column;justify-content:space-between}
    .proj b{font-size:1.02rem}
    .proj span{opacity:.9;font-size:.86rem}
    .proj .plus{align-self:flex-end;width:28px;height:28px;border-radius:50%;border:0;background:rgba(255,255,255,.25);color:#fff;font-weight:800}
    .p1{background:linear-gradient(135deg,#ff6d88,#ff4d6d)}
    .p2{background:linear-gradient(135deg,#8b6cff,#6a4dff)}
    .p3{background:linear-gradient(135deg,#89a6ff,#6d8ef5)}
    .split{display:grid;grid-template-columns:1fr 1.35fr;gap:14px}
    .panel{background:#fff;border-radius:18px;padding:16px 16px 12px;box-shadow:0 10px 24px rgba(40,50,90,.05)}
    #work-pay{display:block}
    #work-pay[hidden]{display:none !important}
    /* Tableau Paiement : blanc / bleu, ombres douces, animations courtes. */
    .pay-board{background:linear-gradient(180deg,#f4f9ff 0%,#e7f1ff 100%);border-radius:22px;padding:16px;color:#1e2a44}
    .pay-kpis{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
    .pay-kpi,.pay-card,.pay-promo{position:relative;overflow:hidden}
    .pay-kpi,.pay-card{background:#fff;border-radius:22px;box-shadow:0 10px 28px rgba(37,99,235,.07)}
    .pay-kpi{display:flex;align-items:center;gap:14px;padding:16px 128px 16px 18px;min-height:108px}
    .pay-kpi.is-cash{background:linear-gradient(102deg,#ffffff 0%,#f7fbff 38%,#dbeafe 72%,#93c5fd 100%);box-shadow:0 12px 28px rgba(37,99,235,.16),0 0 0 1px rgba(147,197,253,.55),0 0 26px rgba(59,130,246,.28)}
    .pay-kpi.is-parrain{background:linear-gradient(102deg,#ffffff 0%,#f4fff9 40%,#dcfce7 74%,#86efac 100%);box-shadow:0 12px 28px rgba(22,163,74,.14),0 0 0 1px rgba(134,239,172,.6),0 0 26px rgba(34,197,94,.26)}
    .pay-kpi.is-cash::before,.pay-kpi.is-parrain::before{content:"";position:absolute;inset:0;pointer-events:none;background:radial-gradient(90px 70px at 88% 18%,rgba(255,255,255,.85),transparent 70%)}
    .pay-spark{position:absolute;right:6px;top:50%;width:124px;height:74px;transform:translateY(-50%);pointer-events:none;z-index:1}
    .pay-ico{position:relative;z-index:1;width:54px;height:54px;border-radius:50%;background:linear-gradient(180deg,#7dd3fc,#2563eb);color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:1.15rem;flex:none;box-shadow:0 8px 16px rgba(37,99,235,.4),0 0 16px rgba(125,211,252,.75)}
    .pay-kpi.is-parrain .pay-ico{background:linear-gradient(180deg,#86efac,#16a34a);box-shadow:0 8px 16px rgba(22,163,74,.4),0 0 16px rgba(134,239,172,.8)}
    .pay-kpi small,.pay-sessions small{display:block;color:#8b95ad;font-size:.78rem;font-weight:650}
    .pay-kpi strong{display:block;margin-top:2px;color:#17233f;font-size:1.75rem;line-height:1.1;letter-spacing:-.03em}
    .pay-up,.pay-down{display:inline-flex;align-items:center;gap:3px;margin-left:8px;font-size:.78rem;font-weight:800;vertical-align:middle}
    .pay-up{color:#1f9d55}
    .pay-down{color:#e23b4a}
    .pay-grid{display:grid;grid-template-columns:minmax(0,1.05fr) minmax(0,.95fr);gap:14px;margin-top:14px}
    .pay-col{display:flex;flex-direction:column;gap:14px;min-width:0}
    .pay-card{padding:16px 18px 14px}
    .pay-card-top{display:flex;align-items:center;justify-content:space-between;gap:10px}
    .pay-card h3,.pay-promo h3{margin:0;color:#17233f;font-size:1rem}
    .pay-h{display:flex;align-items:center;gap:8px}
    .pay-h > i{width:28px;height:28px;border-radius:50%;background:#e7f0ff;color:#2f6bff;display:inline-flex;align-items:center;justify-content:center;font-size:.78rem;flex:none}
    .pay-pill,.pay-go,.pay-days button{border:0;font:inherit;cursor:pointer}
    .pay-pill{background:#eef3fb;color:#5b6b88;border-radius:999px;padding:8px 14px;font-size:.78rem;font-weight:750;display:inline-flex;align-items:center;gap:6px;transition:background-color .4s ease,box-shadow .4s ease,color .4s ease}
    .pay-pill.is-link{background:#2f6bff;color:#fff;box-shadow:0 8px 16px rgba(47,107,255,.22)}
    .pay-pill.is-link:hover{background:#1d4ed8;box-shadow:0 10px 20px rgba(37,99,235,.32)}
    .pay-shift{display:inline-block;transition:transform .4s cubic-bezier(0.22,1,0.36,1)}
    .pay-pill:hover .pay-shift,.pay-go:hover .pay-shift{transform:translateX(4px)}
    .pay-sessions{display:flex;align-items:center;gap:14px;margin-top:18px}
    .pay-tva{display:inline-flex;flex-direction:column;align-items:center;gap:1px;line-height:1.05}
    .pay-tva small{display:block;color:#8b95ad;font-size:.68rem;font-weight:800;letter-spacing:.04em}
    .pay-sessions b{display:block;color:#17233f;font-size:2rem;line-height:1}
    .pay-side{margin-left:auto;padding-left:16px;border-left:1px solid #e6edf7;color:#17233f;font-size:1.15rem;font-weight:800;display:flex;align-items:center;gap:8px}
    .pay-side i{color:#8b95ad}
    .pay-chart{width:100%;height:176px;margin-top:8px;display:block}
    #pay-chart-card .pay-time-title{display:flex;align-items:center;gap:10px;margin:0;color:#17233f;font-size:1.05rem;font-weight:800}
    #pay-chart-card .pay-time-ico{width:36px;height:36px;border-radius:12px;background:linear-gradient(180deg,#60a5fa,#1d4ed8);color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:.95rem;box-shadow:0 8px 16px rgba(37,99,235,.35);flex:none}
    #pay-chart-card .pay-time-bar{width:1px;height:22px;background:#d5e0ef;flex:none}
    #pay-chart-card .pay-pill{background:#fff;color:#1e3a8a;border:1px solid #e7eef8;box-shadow:0 8px 18px rgba(37,99,235,.08);border-radius:14px}
    #pay-chart-card .pay-legend{gap:8px}
    #pay-chart-card .pay-chip{display:inline-flex;align-items:center;gap:6px;background:#f3f6fb;border-radius:999px;padding:5px 10px;color:#1e2a44;font-weight:750}
    #pay-chart-card .pay-days > button{background:#fff;border:1px solid #e7eef8;box-shadow:0 4px 10px rgba(37,99,235,.06);color:#64748b}
    #pay-chart-card .pay-day-list button{width:auto;min-width:28px;height:36px;padding:0 6px;border-radius:12px;background:transparent;border:0;box-shadow:none;color:#1e2a44}
    #pay-chart-card .pay-day-list button.is-on{background:#2563eb;color:#fff;min-width:44px;padding:0 12px;border-radius:14px;box-shadow:0 8px 16px rgba(37,99,235,.32)}
    .pay-days{display:flex;align-items:center;justify-content:space-between;gap:6px;margin-top:4px;color:#8b95ad;font-weight:750}
    .pay-days button{background:transparent;color:#8b95ad;width:32px;height:32px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;transition:background-color .28s ease,color .28s ease,transform .16s ease}
    .pay-days button.is-on{background:#2f6bff;color:#fff}
    .pay-days button.is-press,.pay-pill.is-press{transform:scale(.96)}
    .pay-days button:disabled{opacity:.35;cursor:default}
    .pay-day-list{flex:1;display:flex;justify-content:space-between;align-items:center;min-width:0}
    .pay-day-list button{font-weight:800;font-size:.82rem;color:#5b6b88;animation:pay-day-in .35s cubic-bezier(0.22,1,0.36,1)}
    .pay-month-wrap{position:relative;flex:none}
    .pay-card.is-cal-open{overflow:visible;z-index:6}
    .pay-cal{position:absolute;top:calc(100% + 8px);right:0;width:268px;background:#fff;color:#17233f;border-radius:18px;box-shadow:0 18px 40px rgba(29,78,216,.18);padding:12px 12px 14px;animation:pay-cal-in .32s cubic-bezier(0.22,1,0.36,1)}
    .pay-cal-head{display:flex;align-items:center;justify-content:space-between;gap:8px;font-weight:800}
    .pay-cal-head button{border:0;background:#eef3fb;color:#1d4ed8;width:28px;height:28px;border-radius:50%;cursor:pointer}
    .pay-cal-grid{display:grid;grid-template-columns:repeat(7,1fr);gap:4px;margin-top:10px;text-align:center}
    .pay-cal-grid span{font-size:.68rem;color:#8b95ad;font-weight:700;line-height:24px}
    .pay-cal-grid button{border:0;background:transparent;border-radius:50%;height:32px;font:inherit;font-weight:750;color:#17233f;cursor:pointer;transition:background-color .2s ease,transform .16s ease}
    .pay-cal-grid button:hover{background:#e7f0ff}
    .pay-cal-grid button.is-on,.pay-cal-grid button.is-on:hover{background:#2f6bff;color:#fff}
    .pay-cal-grid button:disabled,.pay-cal-grid button:disabled:hover{background:transparent;color:#c5cedd;cursor:default;opacity:.45}
    .pay-cal-head button:disabled{opacity:.35;cursor:default}
    @keyframes pay-cal-in{from{opacity:0;transform:translateY(8px) scale(.98)}to{opacity:1;transform:none}}
    @keyframes pay-day-in{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}
    .pay-promo{border-radius:22px;min-height:176px;padding:22px 20px;color:#fff;background:radial-gradient(220px 140px at 88% 78%,rgba(125,211,252,.55),transparent 60%),linear-gradient(115deg,#0b2f86 0%,#1d4ed8 42%,#38bdf8 100%);box-shadow:0 16px 34px rgba(29,78,216,.38),0 0 28px rgba(56,189,248,.4)}
    .pay-crown{position:absolute;right:146px;top:16px;z-index:2;color:#fde68a;font-size:1.25rem;filter:drop-shadow(0 0 8px rgba(250,204,21,.95))}
    .pay-promo h3{color:#fff;font-size:1.28rem;margin-bottom:6px}
    .pay-promo h3 i{color:#fde68a;margin-right:6px;filter:drop-shadow(0 0 6px rgba(250,204,21,.8))}
    .pay-promo p{margin:0;max-width:220px;color:rgba(255,255,255,.88);font-size:.92rem}
    .pay-go{margin-top:16px;border-radius:999px;background:#fff;color:#1d4ed8;font-weight:800;padding:10px 16px;display:inline-flex;align-items:center;gap:8px;box-shadow:0 6px 16px rgba(15,40,90,.12)}
    .pay-art{position:absolute;right:6px;bottom:8px;width:168px;height:140px;pointer-events:none}
    .pay-gauge{width:100%;height:148px;display:block}
    .pay-gauge-label{margin-top:-22px;text-align:center}
    .pay-gauge-label b{display:block;color:#17233f;font-size:1.85rem;letter-spacing:-.03em}
    .pay-foot{display:flex;justify-content:space-between;gap:12px;margin-top:14px;padding-top:12px;border-top:1px solid #e8eef7;color:#5b6b88;font-size:.82rem;font-weight:700}
    .pay-foot b{color:#17233f}
    .pay-kpi::after,.pay-card::after,.pay-promo::after{content:"";position:absolute;inset:0;background:linear-gradient(105deg,transparent 34%,rgba(255,255,255,.42) 50%,transparent 66%);transform:translateX(-130%);pointer-events:none}
    .pay-kpi:hover::after,.pay-card:hover::after,.pay-promo:hover::after{animation:pay-sheen .72s ease}
    .pay-kpi,.pay-card,.pay-promo{transition:transform .4s cubic-bezier(0.22,1,0.36,1),box-shadow .4s ease}
    .pay-kpi:hover,.pay-card:hover{transform:translateY(-3px);box-shadow:0 16px 34px rgba(37,99,235,.16)}
    .pay-promo:hover{transform:translateY(-3px);box-shadow:0 18px 36px rgba(29,78,216,.34)}
    .pay-rise.is-in{opacity:1;transform:none}
    .pay-rise.is-in.pay-kpi:hover,.pay-rise.is-in.pay-card:hover{transform:translateY(-3px);box-shadow:0 16px 34px rgba(37,99,235,.16)}
    .pay-rise.is-in.pay-promo:hover{transform:translateY(-3px);box-shadow:0 18px 36px rgba(29,78,216,.34)}
    #work-pay .pay-board.is-live .pay-rise:not(.is-in){opacity:0;transform:translateY(14px);animation:pay-rise .64s cubic-bezier(0.22,1,0.36,1) forwards;animation-delay:var(--pay-d,0ms)}
    #work-pay .pay-board.is-live .pay-kpi .pay-ico{animation:pay-breathe 2.8s ease-in-out infinite,pay-ico-burn 2.4s ease-in-out infinite}
    #work-pay .pay-board.is-live .pay-kpi.is-parrain .pay-ico{animation:pay-breathe 2.8s ease-in-out infinite,pay-ico-burn-green 2.4s ease-in-out infinite}
    #work-pay .pay-board.is-live .pay-spark{animation:pay-spark-float 3.2s ease-in-out infinite}
    #work-pay .pay-board.is-live .pay-kpi.is-cash::after,#work-pay .pay-board.is-live .pay-kpi.is-parrain::after,#work-pay .pay-board.is-live .pay-promo::after{animation:pay-sheen-loop 3.6s ease-in-out infinite}
    #work-pay .pay-board.is-live .pay-crown{animation:pay-float 2.2s ease-in-out infinite}
    #work-pay .pay-board.is-live .pay-up,#work-pay .pay-board.is-live .pay-down{animation:pay-pop .5s cubic-bezier(0.22,1,0.36,1) both;animation-delay:calc(var(--pay-d,0ms) + 180ms)}
    #work-pay .pay-board.is-live .pay-up i,#work-pay .pay-board.is-live .pay-down i{display:inline-block;animation:pay-float 2.6s ease-in-out infinite}
    .pay-legend{display:flex;gap:14px;margin:10px 2px 0;color:#5b6b88;font-size:.75rem;font-weight:750}
    .pay-legend b{width:8px;height:8px;border-radius:50%;display:inline-block;margin-right:6px}
    .pay-legend .is-blue{background:#2f6bff}
    .pay-legend .is-green{background:#16a34a}
    .pay-line{filter:drop-shadow(0 0 5px rgba(37,99,235,.65))}
    .pay-money{filter:drop-shadow(0 0 7px rgba(34,197,94,.9))}
    .pay-gauge-arc{filter:drop-shadow(0 0 6px rgba(37,99,235,.55))}
    .pay-line,.pay-money,.pay-gauge-arc{stroke-dashoffset:1}
    .pay-gauge-arc{stroke-dashoffset:58.19}
    .pay-area{opacity:0}
    .pay-node,.pay-money-node,.pay-bar{opacity:0}
    .pay-bar{transform-box:fill-box;transform-origin:center bottom;transform:scaleY(0);opacity:1}
    .pay-node,.pay-money-node{transform-box:fill-box;transform-origin:center;transform:scale(.4)}
    #work-pay .pay-board.is-live .pay-line{animation:pay-draw .9s cubic-bezier(0.22,1,0.36,1) forwards;animation-delay:calc(var(--pay-d,0ms) + 80ms)}
    #work-pay .pay-board.is-live .pay-money{animation:pay-draw .9s cubic-bezier(0.22,1,0.36,1) forwards;animation-delay:calc(var(--pay-d,0ms) + 260ms)}
    #work-pay .pay-board.is-live .pay-area{animation:pay-fade .7s ease forwards;animation-delay:calc(var(--pay-d,0ms) + 280ms)}
    #work-pay .pay-board.is-live .pay-node,#work-pay .pay-board.is-live .pay-money-node{animation:pay-node .28s cubic-bezier(0.22,1,0.36,1) forwards;animation-delay:calc(var(--pay-d,0ms) + 420ms + var(--node-d,0ms))}
    #work-pay .pay-board.is-live .pay-gauge-arc{animation:pay-gauge .9s cubic-bezier(0.22,1,0.36,1) forwards;animation-delay:calc(var(--pay-d,0ms) + 40ms)}
    #work-pay .pay-board.is-live .pay-bar{animation:pay-grow .7s cubic-bezier(0.22,1,0.36,1) forwards;animation-delay:calc(var(--pay-d,0ms) + var(--bar-d,0ms))}
    #work-pay .pay-board.is-live .pay-arrow{transform-box:fill-box;transform-origin:center;animation:pay-float 2.4s ease-in-out infinite;animation-delay:calc(var(--pay-d,0ms) + 500ms)}
    #work-pay .pay-board.is-live .pay-go{animation:pay-glow 2.2s ease-in-out infinite}
    @keyframes pay-rise{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:translateY(0)}}
    @keyframes pay-sheen{to{transform:translateX(130%)}}
    @keyframes pay-breathe{0%,100%{transform:scale(1)}50%{transform:scale(1.04)}}
    @keyframes pay-pop{0%{opacity:0;transform:translateY(6px) scale(.86)}65%{transform:translateY(-2px) scale(1.05)}100%{opacity:1;transform:none}}
    @keyframes pay-float{0%,100%{transform:translateY(0)}50%{transform:translateY(-2px)}}
    @keyframes pay-draw{to{stroke-dashoffset:0}}
    @keyframes pay-fade{to{opacity:1}}
    @keyframes pay-node{to{opacity:1;transform:scale(1)}}
    @keyframes pay-gauge{to{stroke-dashoffset:0}}
    @keyframes pay-grow{to{transform:scaleY(1)}}
    @keyframes pay-glow{0%,100%{box-shadow:0 6px 16px rgba(15,40,90,.12),0 0 0 0 rgba(255,255,255,0)}50%{box-shadow:0 8px 22px rgba(255,255,255,.45),0 0 18px rgba(255,255,255,.55)}}
    @keyframes pay-sheen-loop{0%{transform:translateX(-130%)}42%,100%{transform:translateX(130%)}}
    @keyframes pay-spark-float{0%,100%{transform:translateY(-50%)}50%{transform:translateY(calc(-50% - 4px))}}
    @keyframes pay-ico-burn{0%,100%{box-shadow:0 8px 16px rgba(37,99,235,.4),0 0 8px rgba(125,211,252,.45)}50%{box-shadow:0 8px 22px rgba(37,99,235,.62),0 0 20px rgba(186,230,253,.95)}}
    @keyframes pay-ico-burn-green{0%,100%{box-shadow:0 8px 16px rgba(22,163,74,.4),0 0 8px rgba(134,239,172,.5)}50%{box-shadow:0 8px 22px rgba(22,163,74,.62),0 0 20px rgba(187,247,208,.95)}}
    @media(max-width:640px){.pay-kpi{padding-right:18px}.pay-spark,.pay-crown{display:none}}
    @media(prefers-reduced-motion:reduce){
      .pay-rise,.pay-line,.pay-money,.pay-area,.pay-node,.pay-money-node,.pay-gauge-arc,.pay-bar,.pay-arrow,.pay-up,.pay-down,.pay-up i,.pay-down i,.pay-ico,.pay-go,.pay-cal,.pay-day-list button,.pay-spark,.pay-crown,.pay-kpi.is-cash::after,.pay-kpi.is-parrain::after,.pay-promo::after{animation:none !important;opacity:1 !important;stroke-dashoffset:0 !important}
      .pay-kpi:hover,.pay-card:hover,.pay-promo:hover{transform:none}
    }
    #work-parrains,#work-suivi-tv{display:none}
    #work-parrains.is-on,#work-suivi-tv.is-on{display:block}
    #work-suivi-tv.is-on{display:flex;flex-direction:column;min-height:0}
    #work-suivi-tv .block-title,#work-suivi-tv .tv-find{flex:none}
    #work-suivi-tv-list{max-height:calc(100dvh - 210px);overflow-x:hidden;overflow-y:auto;-webkit-overflow-scrolling:touch}
    #work-suivi-tv.is-on ~ #work-job-view,
    #work-suivi-tv.is-on ~ #pf-job-share,
    #work-suivi-tv.is-on ~ #pfJobShareToast,
    #work-parrains.is-on ~ #work-job-view,
    #work-parrains.is-on ~ #pf-job-share,
    #work-parrains.is-on ~ #pfJobShareToast{display:none !important}
    .parrain-one{padding:12px 0;border-top:1px solid #eef2f7}
    .parrain-one:first-child{border-top:0;padding-top:0}
    .parrain-one b{display:block;color:#0f172a;font-size:.95rem}
    .parrain-one span{display:block;margin-top:2px;color:#64748b;font-size:.82rem}
    .tv-row{display:grid;grid-template-columns:minmax(0,1.5fr) auto auto auto;align-items:center;gap:0;padding:14px 4px;border-top:1px solid #e8edf5}
    .tv-row:first-child{border-top:0;padding-top:4px}
    .tv-who{min-width:0;padding-right:16px}
    .tv-who b{display:block;color:#0f172a;font-size:.98rem}
    .tv-who span{display:block;margin-top:3px;color:#64748b;font-size:.78rem;line-height:1.35;overflow-wrap:anywhere}
    .tv-col{display:flex;align-items:center;gap:8px;min-width:0;padding:0 16px;border-left:1px solid #e2e8f0;color:#0f172a;font-size:.9rem;font-weight:800}
    .tv-pending,.tv-pays{color:#1d4ed8}
    .tv-dash{color:#0f172a}
    .tv-flag{width:18px;height:13px;object-fit:cover;border-radius:2px;vertical-align:-2px;margin-left:4px;box-shadow:0 0 0 1px rgba(15,23,42,.12)}
    .tv-find{display:flex;align-items:center;gap:8px;width:100%;box-sizing:border-box;margin:0 0 12px;background:#fff;border-radius:18px;padding:14px 16px;box-shadow:0 10px 24px rgba(40,50,90,.05)}
    .tv-find i{color:#0b3d6e}
    .tv-find-prefix{font-weight:800;color:#0f172a;letter-spacing:.04em}
    .tv-find input{flex:1;width:auto;min-width:8ch;border:0;outline:none;background:transparent;font:800 1rem "Segoe UI",sans-serif;color:#0f172a;letter-spacing:.04em}
    .tv-find input::placeholder{color:#94a3b8;font-weight:700}
    .tv-chrono{color:#1d4ed8;font-variant-numeric:tabular-nums}
    .tv-chrono.is-last{color:#dc2626}
    .tv-ok{color:#16a34a}
    .tv-no{color:#dc2626}
    .tv-wa{color:#128C7E;font-weight:750;text-decoration:underline;text-underline-offset:2px}
    .tv-wa.is-locked{color:#64748b;text-decoration:none;cursor:default;pointer-events:none}
    .tv-dot{width:11px;height:11px;border-radius:50%;background:#dc2626;box-shadow:0 0 0 3px rgba(220,38,38,.16);flex:none}
    .tv-dot.is-wait{background:#f97316;box-shadow:0 0 0 3px rgba(249,115,22,.18)}
    .tv-dot.is-in{background:#22c55e;box-shadow:0 0 0 3px rgba(34,197,94,.16)}
    .panel h3{font-size:1.15rem;color:#2a3142}
    .muted{color:#8b93a7;font-size:.86rem;margin:2px 0 12px}
    .task{display:flex;gap:10px;align-items:flex-start;padding:8px 0;color:#5c657a}
    .task i{margin-top:2px;color:#c5cad6}
    .cal-top{display:flex;justify-content:space-between;align-items:center}
    .cal-top button{border:0;background:#f4f6fb;width:28px;height:28px;border-radius:8px}
    .empty-line{color:#8b93a7;font-size:.92rem;padding:8px 0 4px}
    .mob-menu,.side-veil,.side-close{display:none}
    .app-tab{display:none}
    @media(max-width:900px){
      body.auth{min-height:100dvh;padding:28px 12px;align-items:center;justify-content:center}
      body.auth .card{width:100%;padding:56px 16px 18px;border-radius:22px;margin-top:48px;margin-bottom:48px}
      body.auth .row{flex-direction:column;align-items:flex-start;gap:8px}
      body.auth .field input,body.auth .btn{font-size:16px}
      body.app{padding:8px;overflow-x:hidden}
      body.app.menu-lock{overflow:hidden}
      .shell{display:block;min-height:calc(100vh - 16px)}
      .mob-menu{display:inline-flex;position:fixed;z-index:46;top:14px;left:14px;width:46px;height:46px;border:0;border-radius:14px;background:#fff;color:#0b3d6e;align-items:center;justify-content:center;font-size:1.15rem;box-shadow:0 8px 22px rgba(15,40,80,.22)}
      body.app.is-channel .mob-menu{display:none !important}
      .shell.is-menu .mob-menu{z-index:60}
      .shell.is-menu .brand{padding-left:54px}
      .side{position:fixed;z-index:50;top:0;left:0;bottom:0;width:min(300px,88vw);border-radius:0 24px 24px 0;transform:translateX(-110%);transition:transform .22s ease;overflow:auto;padding-top:18px}
      .shell.is-menu .side{transform:none}
      .side-close{display:inline-flex;margin-left:auto;width:36px;height:36px;border:0;border-radius:10px;background:rgba(255,255,255,.2);color:#fff;align-items:center;justify-content:center;cursor:pointer}
      .side-veil{display:block;position:fixed;inset:0;z-index:48;background:rgba(6,14,32,.5);opacity:0;pointer-events:none}
      .shell.is-menu .side-veil{opacity:1;pointer-events:auto}
      .main{padding:62px 12px 118px;border-radius:18px}
      .pay-kpis,.pay-grid{grid-template-columns:1fr}
      .pay-board{padding:12px}
      #work-suivi-tv .panel{padding:12px 12px 8px}
      body.app:has(#work-suivi-tv.is-on){overflow:hidden;height:100dvh}
      body.app:has(#work-suivi-tv.is-on) .main{overflow:hidden}
      #work-suivi-tv.is-on{overflow:hidden}
      #work-suivi-tv-list{max-height:none;overflow-x:hidden;overflow-y:auto;-webkit-overflow-scrolling:touch;overscroll-behavior:contain}
      .tv-row{grid-template-columns:1fr 1fr;gap:8px 10px;padding:12px 0 14px}
      .tv-who{grid-column:1 / -1;padding-right:0}
      .tv-col{grid-column:auto;border-left:0;padding:8px 10px;border-radius:12px;background:#f8fafc;font-size:.84rem;white-space:normal}
      .tv-col.tv-statut{grid-column:1 / -1}
      body.app.is-tv{position:fixed;inset:0;width:100%;height:100dvh;overflow:hidden;padding:0}
      body.app.is-tv .shell{height:100%;min-height:0}
      body.app.is-tv .main{display:flex;flex-direction:column;padding:0 0 calc(92px + env(safe-area-inset-bottom));height:100%;min-height:0;overflow:hidden}
      body.app.is-app.is-tv .main{padding-top:max(36px, env(safe-area-inset-top))}
      body.app.is-tv .tv-veil{display:block !important}
      body.app.is-form .tv-veil{display:none !important}
      body.app.is-tv #work-job-view{position:relative;z-index:1;flex:1 1 auto;left:auto;right:auto;top:auto;bottom:auto;width:100%;height:100%;min-height:0;max-height:none;border-radius:0}
      #work-inbox{height:calc(100vh - 196px)}
      .app-tab{display:flex;position:fixed;z-index:55;left:10px;right:10px;bottom:max(10px,env(safe-area-inset-bottom));align-items:center;gap:2px;min-height:74px;padding:8px 8px 8px 6px;background:#e60023;border-radius:32px;box-shadow:0 14px 34px rgba(160,0,24,.38)}
      .app-logo{width:58px;height:58px;border:0;border-radius:50%;background:#fff;flex:none;padding:0;overflow:hidden;box-shadow:0 6px 16px rgba(0,0,0,.16);cursor:pointer}
      .app-logo img{width:100%;height:100%;object-fit:cover;display:block}
      .app-tab-btn{position:relative;flex:1;min-width:0;border:0;background:transparent;color:#fff;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;padding:8px 2px 6px;border-radius:18px;font:inherit;font-size:.58rem;font-weight:700;line-height:1.05;cursor:pointer}
      .app-tab-btn i{font-size:1rem;line-height:1}
      .app-tab-btn[data-tab="board"] i{font-size:1.45rem}
      .app-tab-btn span{max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
      .app-tab-btn.is-on{background:#ff4d62}
      .app-tab-btn.is-on::after{content:"";width:4px;height:4px;border-radius:50%;background:#fff}
      .app-tab-count{position:absolute;top:3px;left:50%;margin-left:7px;min-width:16px;height:16px;padding:0 4px;border-radius:999px;background:#fff;color:#e60023;font-size:10px;font-weight:800;line-height:16px;text-align:center;pointer-events:none;z-index:2;animation:pf-tab-badge 1.15s ease-in-out infinite}
      @keyframes pf-tab-badge{0%,100%{transform:scale(1)}35%{transform:scale(1.22)}55%{transform:scale(.94)}75%{transform:scale(1.12)}}
      .app-tab-count[hidden]{display:none !important}
      .nav-msg-count{flex:none;white-space:nowrap}
      .top{flex-direction:column}
      .top-tools{position:fixed;z-index:46;top:14px;right:14px;width:auto;justify-content:flex-end;flex-wrap:nowrap}
      body.app.is-app::before{content:"";position:fixed;z-index:70;top:0;left:0;right:0;height:max(36px,env(safe-area-inset-top));background:#e60023;pointer-events:none}
      body.app.is-app .mob-menu,body.app.is-app .top-tools{top:calc(max(36px,env(safe-area-inset-top)) + 10px)}
      body.app.is-app .main{padding-top:calc(72px + max(36px,env(safe-area-inset-top)))}
      body.app.is-app .side{padding-top:calc(18px + max(36px,env(safe-area-inset-top)))}
      body.app.is-app .user-menu-dd,body.app.is-app .notif-dd,body.app.is-app .work-search{top:calc(78px + max(36px,env(safe-area-inset-top)))}
      .top h1,.hello-card h1{font-size:1.25rem}
      .hello-card{flex-direction:column;align-items:flex-start}
      .hello-card p{max-width:none}
      .projects,.split,.set-profile,.set-fields,.set-grid{grid-template-columns:1fr}
      .btn-primary,.btn-ghost.block{width:100%}
      .set-card{padding:16px}
      .set-field input,.set-field select,body.app input,body.app select,body.app textarea{font-size:16px}
      .settings-page h1{font-size:1.45rem}
      .user-menu-dd,.notif-dd{position:fixed;top:68px;right:10px;left:auto;width:min(320px,calc(100vw - 20px));max-height:min(70vh,520px);overflow:auto}
      .work-search{position:fixed;top:68px;left:10px;right:10px;width:auto;max-height:min(70vh,520px);overflow:auto}
      .esp-msg-card{width:100%;max-height:calc(100vh - 24px);border-radius:20px;padding:1.3rem 1rem 1rem}
      #photo-zoom img{max-width:94vw;max-height:70vh}
      .zoom-bar{left:12px;right:12px;justify-content:center;flex-wrap:wrap}
      .nav-btn{min-height:44px}
      body.app.is-channel{position:fixed;inset:0;width:100%;height:100%;overflow:hidden}
      body.app.is-channel #work-inbox{position:fixed;z-index:30;left:10px;right:10px;top:calc(max(36px, env(safe-area-inset-top)) + 12px);bottom:calc(96px + env(safe-area-inset-bottom));height:auto;margin:0}
      body.app.is-channel .ch-app{height:100%}
      body.app.is-channel .ch-list,body.app.is-channel .ch-thread{overscroll-behavior:contain;-webkit-overflow-scrolling:touch}
    }
    body.app.is-channel .mob-menu{display:none !important}
    body.app.is-msg-file .side,body.app.is-msg-file #dash-top,body.app.is-msg-file #dash-home,body.app.is-msg-file #work-profil,body.app.is-msg-file .app-bg,body.app.is-msg-file .tv-veil,body.app.is-msg-file .mob-menu,body.app.is-msg-file #app-tab{display:none !important}
    body.app.is-msg-file #work-inbox,body.app.is-msg-file.is-channel #work-inbox{display:block !important;position:fixed;z-index:30;left:0;right:0;top:0;bottom:0;width:auto;height:auto;margin:0}
  </style>
</head>
<?php if ($user && $vue !== 'reinit'): ?>
<body class="app<?= $pfMsgEmbed ? ' is-msg-file' : '' ?>">
  <video class="app-bg" autoplay muted loop playsinline webkit-playsinline preload="auto" aria-hidden="true" src="https://paisiblefly.com/passe.mp4"></video>
  <div class="tv-veil" aria-hidden="true"></div>
  <script>if(window.matchMedia('(display-mode: standalone)').matches||window.navigator.standalone)document.body.classList.add('is-app');document.querySelectorAll('video.app-bg').forEach(function(v){v.muted=true;var p=v.play();if(p&&p.catch)p.catch(function(){});});</script>
  <?php
    pf_work_boot();
    $pfLoaderFile = rtrim((string) ($GLOBALS['pf_work_site'] ?? ''), '/') . '/includes/pf-loader.php';
    if (!is_file($pfLoaderFile)) {
        $pfLoaderFile = __DIR__ . '/includes/pf-loader.php';
    }
    if (is_file($pfLoaderFile)) {
        require_once $pfLoaderFile;
    }
    if (function_exists('pf_loader_css') && function_exists('pf_loader_markup')) {
        echo '<style>' . pf_loader_css() . '#pf-load.pf-ld-overlay{display:none;background:#fff;z-index:100000}#pf-load.pf-ld-overlay.is-on{display:flex}#pf-load.pf-ld-overlay.is-blur{background:rgba(255,255,255,.28);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px)}#pf-load .pf-ld-text{color:#0b3d6e}</style>';
        $pfLoad = pf_loader_markup(array('id' => 'pf-load', 'text' => 'Chargement…'));
        echo str_replace('class="pf-ld-overlay"', 'class="pf-ld-overlay is-on"', $pfLoad);
        echo '<script>setTimeout(function(){var el=document.getElementById("pf-load");if(el&&(el.getAttribute("data-job")==="1"||el.getAttribute("data-suivi")==="1"))return;if(el)el.classList.remove("is-on");},5000);</script>';
    }
  ?>
  <div class="shell" id="work-shell">
    <button class="mob-menu" id="mob-menu" type="button" aria-label="Ouvrir le menu" aria-expanded="false"><i class="fa-solid fa-bars"></i></button>
    <div class="side-veil" id="side-veil"></div>
    <aside class="side">
      <div class="brand"><i class="fa-solid fa-paper-plane"></i> Paisible Fly <button class="side-close" id="side-close" type="button" aria-label="Fermer le menu"><i class="fa-solid fa-xmark"></i></button></div>
      <div id="side-main">
      <button class="nav-btn is-on" id="btn-nav-board" type="button"><i class="fa-solid fa-table-cells-large"></i> Tableau de bord</button>
      <button class="nav-btn" id="btn-nav-work" type="button"><i class="fa-solid fa-briefcase"></i> Travail</button>
      <button class="nav-btn" id="btn-nav-sec" type="button"><i class="fa-solid fa-folder-open"></i> Secrétariat</button>
      <button class="nav-btn" id="btn-nav-rdv" type="button"><i class="fa-regular fa-calendar-check"></i> Rendez-vous<?php if ($pfMsgBureau): ?><span class="nav-msg-count" id="work-rdv-count" hidden>0</span><?php endif; ?></button>
      <button class="nav-btn" type="button"><i class="fa-regular fa-file-lines"></i> Rapport</button>
      <button class="nav-btn" id="btn-nav-pay" type="button"><i class="fa-solid fa-wallet"></i> Paiement</button>
      <button class="nav-btn" id="btn-nav-parrain" type="button"><i class="fa-solid fa-users"></i> Parrainages</button>
      <button class="nav-btn" id="btn-nav-suivi-list" type="button"><i class="fa-solid fa-list-check"></i> Suivi</button>
      <button class="nav-btn" id="btn-nav-msg" type="button"><i class="fa-regular fa-comment"></i> Messages<span class="nav-msg-count" id="work-msg-total" hidden>0</span></button>
      <button class="nav-btn" id="btn-reglages" type="button"><i class="fa-solid fa-gear"></i> Réglages</button>
      <div class="side-card">
        <p>Vos rapports se feront sur ce compte <?= pf_h((string) ($user['code'] ?? '')) ?>.</p>
        <span class="espace-nom">Espace Agent</span>
      </div>
      </div>
      <nav id="work-job-nav" aria-label="Menu Travail">
        <div id="work-job-list">
        <button type="button" class="msg-back" id="work-job-back"><i class="fa-solid fa-arrow-left"></i> Retour au menu</button>
        <div class="msg-head">Travail</div>
        <button type="button" class="work-ch" data-job="eec"><i class="fa-solid fa-plane"></i><span>Entrée Express Canada</span></button>
        <button type="button" class="work-ch" data-job="dv"><i class="fa-solid fa-ticket"></i><span>DV Lottery</span></button>
        <button type="button" class="work-ch" data-job="tv"><i class="fa-solid fa-gift"></i><span>Tombola Visa</span></button>
        <button type="button" class="work-ch" data-job="autres"><i class="fa-solid fa-ellipsis"></i><span>Autres</span></button>
        </div>
        <div id="work-job-autres" hidden>
        <button type="button" class="msg-back" id="work-job-autres-back"><i class="fa-solid fa-arrow-left"></i> Retour</button>
        <div class="msg-head">Autres</div>
        <button type="button" class="work-ch" data-job="nif"><i class="fa-solid fa-id-card"></i><span>Demande NIF</span></button>
        <button type="button" class="work-ch" data-job="passeport"><i class="fa-solid fa-passport"></i><span>Demande Passeport</span></button>
        <button type="button" class="work-ch" data-job="visa"><i class="fa-solid fa-stamp"></i><span>Demande Visa</span></button>
        </div>
      </nav>
      <nav id="work-parrain-nav" aria-label="Menu Parrainages">
        <button type="button" class="msg-back" id="work-parrain-back"><i class="fa-solid fa-arrow-left"></i> Retour au menu</button>
        <div class="msg-head">Parrainages</div>
        <button type="button" class="work-ch" id="btn-nav-agents"><i class="fa-solid fa-user-plus"></i><span>Agents parrainés</span></button>
        <button type="button" class="work-ch" id="btn-nav-formulaire"><i class="fa-solid fa-file-pen"></i><span>Formulaire</span></button>
        <button type="button" class="work-ch" id="btn-nav-suivi"><i class="fa-solid fa-chart-line"></i><span>Suivi</span></button>
      </nav>
      <nav id="work-msg-nav" aria-label="Menu Messages">
        <button type="button" class="msg-back" id="work-msg-back"><i class="fa-solid fa-arrow-left"></i> Retour au menu</button>
        <div class="msg-head">Messages</div>
        <button type="button" class="work-ch" data-channel="whatsapp"><i class="fa-brands fa-whatsapp" style="color:#25d366"></i><span>WhatsApp</span><span class="nav-msg-count" id="work-msg-whatsapp" hidden>0</span></button>
        <button type="button" class="work-ch" data-channel="tiktok"><i class="fa-brands fa-tiktok"></i><span>TikTok</span><span class="nav-msg-count" id="work-msg-tiktok" hidden>0</span></button>
        <button type="button" class="work-ch" data-channel="instagram"><i class="fa-brands fa-instagram" style="color:#e1306c"></i><span>Instagram</span><span class="nav-msg-count" id="work-msg-instagram" hidden>0</span></button>
        <button type="button" class="work-ch" data-channel="messenger"><i class="fa-brands fa-facebook-messenger" style="color:#0084ff"></i><span>Messenger</span><span class="nav-msg-count" id="work-msg-messenger" hidden>0</span></button>
      </nav>
    </aside>
    <main class="main">
      <div class="top" id="dash-top">
        <div class="hello-card">
          <button class="hello-photo" id="hello-photo" type="button" aria-label="Agrandir la photo">
            <img id="hello-img" alt="" hidden>
            <span id="hello-letter"><?= pf_h(strtoupper(substr($prenomHello, 0, 1))) ?></span>
          </button>
          <div>
            <?php
              $pfProfil = pf_work_profile($user);
              $pfSexe = strtolower((string) ($pfProfil['sexe'] ?? ''));
              $pfFemme = (bool) preg_match('/femme|f[eé]minin|female|^f$/', $pfSexe);
              $pfRole = (strpos((string) ($pfProfil['code'] ?? ''), 'AB-') === 0) ? 'agent de bureau' : 'agent de terrain';
              $pfCode = (string) ($pfProfil['code'] ?? '');
              $pfAccueil = 'Vous êtes ' . ($pfFemme ? 'la bienvenue' : 'le bienvenu')
                . ' dans l\'espace de travail de Paisible Fly. Votre dossier est enregistré en tant qu\''
                . $pfRole . ', numéro ';
            ?>
            <h1 id="hello-greet"><?= pf_h($hello) ?>, <?= pf_h($prenomHello) ?> !</h1>
            <p><?= pf_h($pfAccueil) ?><?php if ($pfCode !== ''): ?><span class="hello-code"><?= pf_h($pfCode) ?></span><?php endif; ?>.</p>
          </div>
        </div>
        <div class="top-tools">
          <button class="search" id="btn-search" type="button" aria-label="Recherche" aria-expanded="false" aria-controls="work-search"><i class="fa-solid fa-magnifying-glass"></i></button>
          <button class="search" id="btn-install" type="button" title="Ajouter à l’écran d’accueil" aria-label="Ajouter à l’écran d’accueil"><i class="fa-solid fa-mobile-screen-button"></i></button>
          <div class="work-search" id="work-search">
            <input id="work-search-input" type="search" placeholder="Rechercher dans tout l’espace…" autocomplete="off">
            <div id="work-search-list"></div>
          </div>
          <button class="ico-btn" id="btn-messages" type="button" title="Messages" aria-label="Messages"><span class="ico-count" id="msg-count" hidden>0</span>
            <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 7 9-7"/></svg>
          </button>
          <div class="menu-wrap">
            <button class="ico-btn" id="btn-notif" type="button" aria-label="Notifications" aria-expanded="false">
              <span class="ico-count" id="notif-count" hidden>0</span>
              <svg viewBox="0 0 24 24" fill="none" stroke-width="1.8"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 7 3 9H3s3-2 3-9"/><path d="M10 20a2 2 0 0 0 4 0"/></svg>
            </button>
            <div class="notif-dd" id="notif-dd">
              <div class="notif-dd-head"><strong>Notifications</strong><button type="button" id="notif-allread">Tout lu</button></div>
              <div id="notif-list"><div class="notif-empty">Aucune notification pour le moment.</div></div>
            </div>
          </div>
          <?php $pfFull = trim($prenomHello . ' ' . (string) ($user['nom'] ?? '')); ?>
          <div class="menu-wrap">
            <button class="who" id="btn-user-menu" type="button" aria-label="Profil" aria-expanded="false"><img id="who-photo" alt="" hidden><span id="who-letter"><?= pf_h(strtoupper(substr($prenomHello, 0, 1))) ?></span></button>
            <div class="user-menu-dd" id="user-menu-dd" role="menu">
              <div class="user-menu-head">
                <strong><?= pf_h($pfFull) ?></strong>
                <span><?= pf_h((string) ($user['email'] ?? '')) ?></span>
              </div>
              <button type="button" id="btn-open-profil" role="menuitem"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="8" r="3.5"/><path d="M5 19.5c1.5-3.2 4-4.5 7-4.5s5.5 1.3 7 4.5"/></svg> Mon profil</button>
              <button type="button" id="btn-menu-edit" role="menuitem"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg> Modifier mes informations</button>
              <button type="button" id="btn-menu-sec" role="menuitem"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg> Sécurité et mot de passe</button>
              <button type="button" id="btn-menu-pref" role="menuitem"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="3"/><path d="M4 12h2m12 0h2M12 4v2m0 12v2"/></svg> Préférences</button>
              <a class="is-danger" href="/?sortie=1" role="menuitem"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg> Se déconnecter</a>
            </div>
          </div>
        </div>
      </div>
      <div id="dash-home">
      <h2 class="block-title">Vos espaces</h2>
      <div class="projects">
        <article class="proj p1"><div><b>Rapports</b><br><span>Comptes rendus de l'agent</span></div><button class="plus" type="button">+</button></article>
        <article class="proj p2"><div><b>Dossiers</b><br><span>Suivi des dossiers en cours</span></div><button class="plus" type="button">+</button></article>
        <article class="proj p3"><div><b>Équipe</b><br><span><?= pf_h((string) ($user['code'] ?? '')) ?></span></div><button class="plus" type="button">+</button></article>
      </div>
      <div class="split">
        <section>
          <h2 class="block-title">Tâches du jour</h2>
          <div class="panel">
            <h3>0 tâche</h3>
            <p class="muted">Les tâches du jour s'afficheront ici.</p>
          </div>
        </section>
        <section>
          <h2 class="block-title">Vue chronologique</h2>
          <div class="panel">
            <div class="cal-top">
              <div>
                <h3><?= pf_h($moisLabel) ?></h3>
                <p class="muted">Agenda de l'espace</p>
              </div>
              <div>
                <button type="button" aria-label="Précédent"><i class="fa-solid fa-chevron-left"></i></button>
                <button type="button" aria-label="Suivant"><i class="fa-solid fa-chevron-right"></i></button>
              </div>
            </div>
            <p class="empty-line">Aucun créneau placé pour le moment.</p>
          </div>
        </section>
      </div>
      </div>
      <section id="work-pay" hidden aria-label="Paiement">
        <div class="pay-board">
          <div class="pay-kpis">
            <article class="pay-kpi is-cash pay-rise" style="--pay-d:0ms">
              <span class="pay-ico"><i class="fa-solid fa-dollar-sign"></i></span>
              <div><small>Encaissement</small><strong><span id="pay-encaissement" data-pay-count="0" data-pay-dec="2" data-pay-pad="2" data-pay-suffix=" $">00.00 $</span> <span class="pay-up"><i class="fa-solid fa-arrow-up"></i> 32,8%</span></strong></div>
              <svg class="pay-spark" viewBox="0 0 124 74" aria-hidden="true"><path d="M6 54 C28 52 36 28 56 30 C74 32 82 16 112 10" fill="none" stroke="#2563eb" stroke-width="3.5" stroke-linecap="round"/><path d="M96 4 L116 10 L100 26" fill="none" stroke="#2563eb" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/><circle cx="56" cy="30" r="4" fill="#3b82f6"/></svg>
            </article>
            <article class="pay-kpi is-parrain pay-rise" style="--pay-d:70ms">
              <span class="pay-ico"><i class="fa-solid fa-user-group"></i></span>
              <div><small>Parrain</small><strong><span id="pay-parrain" data-pay-count="0" data-pay-dec="2" data-pay-pad="2" data-pay-suffix=" $">00.00 $</span> <span class="pay-down"><i class="fa-solid fa-arrow-down"></i> 5%</span></strong></div>
              <svg class="pay-spark" viewBox="0 0 124 74" aria-hidden="true"><path d="M6 50 C28 48 42 30 64 28 C84 26 96 16 116 8" fill="none" stroke="#16a34a" stroke-width="3.5" stroke-linecap="round"/><circle cx="78" cy="24" r="8" fill="#86efac"/><circle cx="98" cy="18" r="10" fill="#4ade80"/><path d="M66 52 a12 10 0 0 1 24 0z" fill="#86efac"/><path d="M84 54 a14 12 0 0 1 28 0z" fill="#4ade80"/></svg>
            </article>
          </div>
          <div class="pay-grid">
            <div class="pay-col">
              <article class="pay-card pay-rise" style="--pay-d:210ms">
                <div class="pay-card-top"><h3 class="pay-h"><i class="fa-solid fa-money-bill-wave"></i> Total Net</h3><button class="pay-pill is-link" type="button">Voir le rapport <i class="fa-solid fa-arrow-right pay-shift"></i></button></div>
                <div class="pay-sessions">
                  <span class="pay-ico"><i class="fa-solid fa-user-group"></i></span>
                  <div><small>Agent</small><b id="pay-net" data-pay-count="0" data-pay-dec="2" data-pay-pad="2" data-pay-suffix=" $">00.00 $</b></div>
                  <span class="pay-tva"><span class="pay-down"><i class="fa-solid fa-arrow-down"></i> 8%</span><small>TVA</small></span>
                  <span class="pay-side"><i class="fa-regular fa-calendar"></i> <b data-pay-count="26">26</b> <span class="pay-down"><i class="fa-solid fa-arrow-down"></i> 1,6%</span></span>
                </div>
              </article>
              <article class="pay-card pay-rise" id="pay-chart-card" style="--pay-d:350ms">
                <div class="pay-card-top">
                  <h3 class="pay-time-title"><span class="pay-time-ico"><i class="fa-regular fa-clock"></i></span><span class="pay-time-bar"></span> Sessions dans le temps</h3>
                  <div class="pay-month-wrap">
                    <button class="pay-pill" id="pay-month" type="button" aria-expanded="false" aria-haspopup="dialog"><i class="fa-regular fa-calendar"></i> <span id="pay-month-label"><?php $pfPayMonths = array('Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'); echo pf_h($pfPayMonths[(int) date('n') - 1]); ?></span> <i class="fa-solid fa-chevron-down"></i></button>
                    <div id="pay-cal" class="pay-cal" hidden role="dialog" aria-label="Choisir une date"></div>
                  </div>
                </div>
                <div class="pay-legend"><span class="pay-chip"><b class="is-blue"></b>Dossiers</span><span class="pay-chip"><b class="is-green"></b>Argent</span></div>
                <svg class="pay-chart" id="pay-chart" viewBox="0 0 340 188" role="img" aria-label="Courbe des dossiers et de l’argent du mois">
                  <defs>
                    <linearGradient id="pay-line-grad" x1="0" y1="0" x2="1" y2="0">
                      <stop offset="0" stop-color="#7eb6ff"/>
                      <stop offset="1" stop-color="#1d4ed8"/>
                    </linearGradient>
                    <linearGradient id="pay-fill-grad" x1="0" y1="0" x2="0" y2="1">
                      <stop offset="0" stop-color="#2f6bff" stop-opacity=".28"/>
                      <stop offset="1" stop-color="#2f6bff" stop-opacity="0"/>
                    </linearGradient>
                  </defs>
                  <line x1="54" y1="36" x2="328" y2="36" stroke="#e6eef8" stroke-width="1"/>
                  <line x1="54" y1="72" x2="328" y2="72" stroke="#e6eef8" stroke-width="1"/>
                  <line x1="54" y1="112" x2="328" y2="112" stroke="#e6eef8" stroke-width="1"/>
                  <line x1="54" y1="152" x2="328" y2="152" stroke="#e6eef8" stroke-width="1"/>
                  <text x="50" y="40" text-anchor="end" fill="#9aa6bd" font-size="10">100%</text>
                  <text x="50" y="76" text-anchor="end" fill="#9aa6bd" font-size="10">80%</text>
                  <text x="50" y="116" text-anchor="end" fill="#9aa6bd" font-size="10">30%</text>
                  <text x="50" y="156" text-anchor="end" fill="#9aa6bd" font-size="10">0%</text>
                  <g id="pay-plot"></g>
                </svg>
                <div class="pay-days" id="pay-days">
                  <button type="button" id="pay-day-prev" aria-label="Jours précédents"><i class="fa-solid fa-chevron-left"></i></button>
                  <div class="pay-day-list" id="pay-day-list"></div>
                  <button type="button" id="pay-day-next" aria-label="Jours suivants"><i class="fa-solid fa-chevron-right"></i></button>
                </div>
              </article>
            </div>
            <div class="pay-col">
              <article class="pay-promo pay-rise" style="--pay-d:280ms">
                <i class="fa-solid fa-crown pay-crown" aria-hidden="true"></i>
                <h3><i class="fa-solid fa-trophy"></i> Besoin de plus de stats ?</h3>
                <p>Passez en Pro pour plus d’avantages.</p>
                <button class="pay-go" type="button"><i class="fa-solid fa-crown"></i> Passer en Pro <i class="fa-solid fa-arrow-right pay-shift"></i></button>
                <svg class="pay-art" viewBox="0 0 180 140" aria-hidden="true">
                  <rect class="pay-bar" style="--bar-d:80ms" x="28" y="78" width="22" height="46" rx="6" fill="rgba(255,255,255,.42)"/>
                  <rect class="pay-bar" style="--bar-d:160ms" x="58" y="58" width="22" height="66" rx="6" fill="rgba(255,255,255,.62)"/>
                  <rect class="pay-bar" style="--bar-d:240ms" x="88" y="38" width="22" height="86" rx="6" fill="rgba(255,255,255,.82)"/>
                  <rect class="pay-bar" style="--bar-d:320ms" x="118" y="18" width="22" height="106" rx="6" fill="#fff"/>
                  <path class="pay-arrow" d="M24 74 C70 78 92 36 150 16" fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round"/>
                  <path class="pay-arrow" d="M136 8 L154 14 L140 30" fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
              </article>
              <article class="pay-card pay-rise" style="--pay-d:420ms">
                <h3 class="pay-h"><i class="fa-solid fa-arrows-rotate"></i> Conversion</h3>
                <svg class="pay-gauge" viewBox="0 0 220 130" role="img" aria-label="Conversion 58,19 pour cent">
                  <defs>
                    <linearGradient id="pay-gauge-grad" x1="0" y1="0" x2="1" y2="0">
                      <stop offset="0" stop-color="#93c5fd"/>
                      <stop offset="1" stop-color="#1d4ed8"/>
                    </linearGradient>
                  </defs>
                  <path d="M24 112 A86 86 0 0 1 196 112" fill="none" stroke="#e7eef8" stroke-width="16" stroke-linecap="round"/>
                  <path class="pay-gauge-arc" pathLength="100" stroke-dasharray="58.19 100" d="M24 112 A86 86 0 0 1 196 112" fill="none" stroke="url(#pay-gauge-grad)" stroke-width="16" stroke-linecap="round"/>
                </svg>
                <div class="pay-gauge-label"><b data-pay-count="58.19" data-pay-dec="2" data-pay-comma="1" data-pay-suffix="%">58,19%</b><span class="pay-up"><i class="fa-solid fa-arrow-up"></i> 3,5%</span></div>
                <div class="pay-foot">
                  <span><i class="fa-solid fa-circle-check" style="color:#1f9d55"></i> Revenus <b data-pay-count="542317" data-pay-space="1" data-pay-suffix=" $">542 317 $</b></span>
                  <span><i class="fa-solid fa-arrow-trend-up" style="color:#8b95ad"></i> Dépenses <b data-pay-count="497456" data-pay-space="1" data-pay-suffix=" $">497 456 $</b></span>
                </div>
              </article>
            </div>
          </div>
        </div>
      </section>
      <section id="work-parrains" aria-label="Agents parrainés">
        <h2 class="block-title">Agents parrainés</h2>
        <div class="panel" id="work-parrain-list"><p class="muted">Chargement…</p></div>
      </section>
      <section id="work-suivi-tv" aria-label="Tombola Visa">
        <h2 class="block-title">Tombola Visa</h2>
        <label class="tv-find" for="tv-find">
          <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
          <span class="tv-find-prefix">TV-</span>
          <input id="tv-find" type="text" inputmode="numeric" maxlength="7" placeholder="XXX-XXX" autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" aria-label="Rechercher un code TV">
        </label>
        <div class="panel" id="work-suivi-tv-list"><p class="muted">Chargement…</p></div>
      </section>
      <iframe id="work-job-view" title="Tombola Visa" hidden allow="autoplay; web-share; clipboard-write"></iframe>
      <div id="pf-job-share" hidden>
        <button type="button" class="pf-share-btn" id="pfJobShareBtn" aria-expanded="false" aria-haspopup="true" aria-label="Partager">
          <i class="fa-solid fa-share" aria-hidden="true"></i>
          <span>Partage</span>
        </button>
        <div class="pf-share-menu" id="pfJobShareMenu" hidden></div>
      </div>
      <p id="pfJobShareToast" hidden>Lien copié</p>
      <section id="work-inbox" hidden>
        <div class="ch-app" id="ch-app">
          <aside class="ch-side">
            <div class="ch-side-head"><h2 id="ch-title">Messages</h2><button type="button" id="ch-refresh" aria-label="Actualiser"><i class="fa-solid fa-rotate"></i></button></div>
            <div class="ch-search"><i class="fa-solid fa-magnifying-glass"></i><input id="ch-search" type="search" placeholder="Rechercher" autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" readonly></div>
            <div class="ch-list" id="ch-list"><div class="ch-empty">Chargement des messages…</div></div>
          </aside>
          <div class="ch-main">
            <div class="ch-head">
              <button type="button" id="ch-thread-back" aria-label="Discussions"><i class="fa-solid fa-arrow-left"></i></button>
              <div><h3 id="ch-who">Sélectionnez une conversation</h3><p class="muted" id="ch-sub"></p></div>
            </div>
            <div class="ch-thread" id="ch-thread"><div class="ch-empty">Sélectionnez une conversation</div></div>
            <button type="button" id="ch-jump" hidden>Nouveau message</button>
            <p class="ch-empty" id="ch-note" hidden style="padding:.2rem 1rem;text-align:left"></p>
            <form class="ch-compose" id="ch-compose">
              <input id="ch-input" type="text" placeholder="Sélectionnez une conversation…" disabled>
              <button type="submit" id="ch-send" disabled aria-label="Envoyer"><i class="fa-solid fa-paper-plane"></i></button>
            </form>
          </div>
        </div>
      </section>
      <section id="work-profil" class="settings-page">
        <h1>Paramètres</h1>
        <p class="subh">Gérez vos informations personnelles et les paramètres de votre compte.</p>
        <form class="set-card" id="form-profil">
          <div class="set-profile">
            <div class="set-photo-block">
              <div class="set-ava" id="set-ava"><?= pf_h(strtoupper(substr($prenomHello, 0, 1))) ?></div>
              <div class="set-photo-actions">
                <button type="button" class="btn-ghost" id="btn-change-photo">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 16V8m0 0-3 3m3-3 3 3"/><path d="M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>
                  Changer la photo
                </button>
                <input id="set-photo" name="photo" type="file" accept="image/jpeg,image/png,image/gif,image/webp" hidden>
                <p class="hint">JPG, PNG ou GIF. Max 2Mo.</p>
              </div>
            </div>
            <div class="set-fields">
              <div class="set-field">
                <label for="set-nom">Nom du profil</label>
                <input id="set-nom" name="nom" type="text" maxlength="120" value="<?= pf_h($pfFull) ?>">
              </div>
              <div class="set-field">
                <label for="set-mail">Adresse e-mail</label>
                <input id="set-mail" type="email" readonly value="<?= pf_h((string) ($user['email'] ?? '')) ?>">
              </div>
            </div>
            <button type="submit" class="btn-primary" id="btn-save-profile">Enregistrer les modifications</button>
          </div>
          <p class="set-msg" id="set-msg"></p>
        </form>
        <div class="set-grid">
          <div class="set-card">
            <h2><span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg></span>Changer le mot de passe</h2>
            <div class="set-field" style="margin-bottom:12px">
              <label for="pw-cur">Mot de passe actuel</label>
              <div class="pw-wrap"><input id="pw-cur" type="password" autocomplete="current-password"><button type="button" class="eye-set" data-eye-set="pw-cur" aria-label="Afficher">👁</button></div>
            </div>
            <div class="set-field" style="margin-bottom:12px">
              <label for="pw-new">Nouveau mot de passe</label>
              <div class="pw-wrap"><input id="pw-new" type="password" autocomplete="new-password"><button type="button" class="eye-set" data-eye-set="pw-new" aria-label="Afficher">👁</button></div>
            </div>
            <div class="set-field">
              <label for="pw-new2">Confirmer le nouveau mot de passe</label>
              <div class="pw-wrap"><input id="pw-new2" type="password" autocomplete="new-password"><button type="button" class="eye-set" data-eye-set="pw-new2" aria-label="Afficher">👁</button></div>
            </div>
            <button type="button" class="btn-primary block" id="btn-save-pw">Mettre à jour le mot de passe</button>
            <p class="set-msg" id="pw-msg"></p>
          </div>
          <div class="set-card">
            <h2><span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="4" width="20" height="14" rx="2"/><path d="M8 20h8"/></svg></span>Préférences d’affichage</h2>
            <div class="set-field" style="margin-bottom:14px">
              <label for="pref-lang">Langue</label>
              <select id="pref-lang"><option value="fr">Français</option><option value="en">English</option></select>
            </div>
            <div class="set-field" style="margin-bottom:14px">
              <label>Mode d’affichage</label>
              <div class="seg" id="pref-theme" role="group">
                <button type="button" data-theme="light">Clair</button>
                <button type="button" data-theme="dark" class="is-on">Sombre</button>
              </div>
            </div>
            <div class="set-field" style="margin-bottom:14px">
              <label>Densité d’affichage</label>
              <div class="seg" id="pref-density" role="group">
                <button type="button" data-density="comfortable" class="is-on">Confortable</button>
                <button type="button" data-density="compact">Compact</button>
                <button type="button" data-density="spacious">Spacieux</button>
              </div>
            </div>
            <div class="set-field">
              <label for="pref-tz">Fuseau horaire</label>
              <select id="pref-tz">
                <option value="Africa/Kinshasa">(UTC+01:00) Afrique de l’Ouest</option>
                <option value="Africa/Lagos">(UTC+01:00) Afrique / Lagos</option>
                <option value="Europe/Paris">(UTC+01:00) Europe / Paris</option>
                <option value="UTC">(UTC+00:00) UTC</option>
              </select>
            </div>
          </div>
          <div class="set-card">
            <h2><span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 7 3 9H3s3-2 3-9"/><path d="M10 20a2 2 0 0 0 4 0"/></svg></span>Notifications navigateur</h2>
            <p class="subh">Recevez une alerte même si l’onglet est fermé (Web Push + Service Worker).</p>
            <button type="button" class="btn-primary block" id="btn-push-enable">Activer les notifications</button>
            <button type="button" class="btn-ghost block" id="btn-push-test">Envoyer une notification de test</button>
            <p class="set-msg" id="push-msg"></p>
          </div>
        </div>
      </section>
    </main>
  </div>
  <div id="photo-zoom" aria-hidden="true">
    <img id="photo-zoom-img" alt="Photo de profil">
    <div class="zoom-bar">
      <button type="button" id="zoom-out" aria-label="Réduire">−</button>
      <button type="button" id="zoom-in" aria-label="Agrandir">+</button>
      <button type="button" id="zoom-close">Fermer</button>
    </div>
  </div>
  <div id="pf-at-msg" hidden>
    <div class="pf-at-msg-card" role="dialog" aria-modal="true" aria-labelledby="pf-at-msg-title">
      <h2 id="pf-at-msg-title">Accès interdit</h2>
      <p>L'accès aux messages avec les clients est interdit pour les agents AT. Il est ouvert seulement pour les Agents de Bureau.</p>
      <button type="button" id="pf-at-msg-ok">OK</button>
    </div>
  </div>
  <div id="work-suivi-pop" hidden>
    <div class="work-suivi-card" role="dialog" aria-modal="true" aria-labelledby="work-suivi-title">
      <button type="button" id="work-suivi-close" aria-label="Fermer">×</button>
      <h2 id="work-suivi-title">Suivi</h2>
      <ul>
        <li><button type="button" class="work-suivi-go" id="btn-suivi-tombola"><i class="fa-solid fa-gift" aria-hidden="true"></i> Tombola Visa</button></li>
        <li><i class="fa-solid fa-plane" aria-hidden="true"></i> Entrée Express Canada</li>
        <li><i class="fa-solid fa-ticket" aria-hidden="true"></i> DV Lottery</li>
        <li><i class="fa-solid fa-stamp" aria-hidden="true"></i> Demande Visa</li>
        <li><i class="fa-solid fa-passport" aria-hidden="true"></i> Passeport</li>
      </ul>
    </div>
  </div>
  <div id="pf-at-rdv" hidden>
    <div class="pf-at-rdv-card" role="dialog" aria-modal="true" aria-labelledby="pf-at-rdv-title">
      <h2 id="pf-at-rdv-title">Rendez-vous</h2>
      <p>Veuillez choisir pour qui vous reservez ce rendez-vous ?</p>
      <select id="pf-at-rdv-qui" aria-label="Pour qui réservez-vous ce rendez-vous">
        <option value="">Choisir</option>
        <option value="moi">Moi même</option>
        <option value="client">Un client</option>
        <option value="parrain">Agent Parrainé</option>
      </select>
      <div id="pf-at-rdv-next" hidden>
        <p id="pf-at-rdv-next-label"></p>
        <select id="pf-at-rdv-qui2" aria-label="Personne choisie"></select>
        <p id="pf-at-rdv-empty" hidden></p>
      </div>
      <button type="button" id="pf-at-rdv-go" hidden>Continuer</button>
    </div>
  </div>
  <div id="espace-modal-message" aria-hidden="true" role="dialog" aria-labelledby="esp-msg-title">
    <div class="esp-msg-veil" id="esp-msg-veil"></div>
    <div class="esp-msg-card">
      <button type="button" class="esp-msg-close" id="esp-msg-close" aria-label="Fermer">×</button>
      <div class="esp-msg-hero" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 12a8.5 8.5 0 0 1-8.5 8.5c-1.3 0-2.5-.3-3.6-.8L3 21l1.4-4.6A8.4 8.4 0 0 1 3.5 12 8.5 8.5 0 0 1 12 3.5 8.5 8.5 0 0 1 21 12z"/></svg>
      </div>
      <h2 id="esp-msg-title" class="esp-msg-title">MESSAGE</h2>
      <p class="esp-msg-sub">Message de l’agence pour votre dossier agent.</p>
      <div class="esp-msg-box is-locked" id="esp-msg-box">
        <span class="esp-msg-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 12a8.5 8.5 0 0 1-8.5 8.5c-1.3 0-2.5-.3-3.6-.8L3 21l1.4-4.6A8.4 8.4 0 0 1 3.5 12 8.5 8.5 0 0 1 12 3.5 8.5 8.5 0 0 1 21 12z"/></svg></span>
        <div id="esp-msg-admin-text" class="is-empty">Aucun message de l’agence pour le moment. Cette case s’activera lorsque l’administrateur vous écrira.</div>
      </div>
      <div class="esp-msg-lock-hint is-on" id="esp-msg-lock-hint">Case désactivée : en attente d’un message de l’administrateur pour votre dossier.</div>
      <div class="esp-msg-docs" id="esp-msg-docs"></div>
      <form class="esp-msg-reply" id="esp-msg-reply" method="post" action="/" hidden>
        <input type="hidden" name="csrf" value="<?= pf_h($csrf) ?>">
        <label for="esp-reply">Votre message</label>
        <textarea id="esp-reply" name="message" placeholder="Écrivez votre réponse..."></textarea>
        <button type="submit">Envoyer</button>
        <p class="esp-send-note" id="esp-reply-note"></p>
      </form>
      <form class="esp-msg-upload" id="esp-msg-upload" method="post" action="/" enctype="multipart/form-data" hidden>
        <input type="hidden" name="csrf" value="<?= pf_h($csrf) ?>">
        <label>Envoyer un fichier<input type="file" name="fichier" id="esp-reply-file"></label>
        <button type="submit">Envoyer le fichier</button>
        <p class="esp-send-note" id="esp-upload-note"></p>
      </form>
      <div class="esp-msg-lock-hint" id="esp-msg-done">Vous avez déjà répondu à ce message.</div>
    </div>
  </div>
  <nav class="app-tab" id="app-tab" aria-label="Application">
    <button class="app-logo" id="app-tab-logo" type="button" aria-label="Paisible Fly"><img src="https://paisiblefly.com/logo-app.jpg" alt="Paisible Fly"></button>
    <button class="app-tab-btn" type="button" data-tab="msg"><i class="fa-regular fa-comment"></i><b class="app-tab-count" id="app-tab-msg" hidden>0</b><span>Messages</span></button>
    <button class="app-tab-btn is-on" type="button" data-tab="board"><i class="fa-solid fa-house"></i><span>Accueil</span></button>
    <button class="app-tab-btn" type="button" data-tab="work"><i class="fa-solid fa-briefcase"></i><span>Travail</span></button>
    <button class="app-tab-btn" type="button" data-tab="reglages"><i class="fa-solid fa-gear"></i><span>Paramètre</span></button>
  </nav>
  <script>
  (function () {
    var greet = document.getElementById('hello-greet');
    if (greet) {
      var word = new Date().getHours() < 18 ? 'Bonjour' : 'Bonsoir';
      greet.textContent = greet.textContent.replace(/^(Bonjour|Bonsoir)/, word);
    }
    var userBtn = document.getElementById('btn-user-menu');
    var userDd = document.getElementById('user-menu-dd');
    var notifBtn = document.getElementById('btn-notif');
    var notifDd = document.getElementById('notif-dd');
    function shut(except) {
      [userDd, notifDd].forEach(function (dd) {
        if (!dd || dd === except) return;
        dd.classList.remove('is-open');
      });
      if (userBtn && except !== userDd) userBtn.setAttribute('aria-expanded', 'false');
      if (notifBtn && except !== notifDd) notifBtn.setAttribute('aria-expanded', 'false');
    }
    function toggle(btn, dd) {
      if (!btn || !dd) return;
      var open = !dd.classList.contains('is-open');
      shut(open ? dd : null);
      dd.classList.toggle('is-open', open);
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    if (userBtn) userBtn.addEventListener('click', function (e) { e.stopPropagation(); toggle(userBtn, userDd); });
    if (notifBtn) notifBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      var opening = notifDd && !notifDd.classList.contains('is-open');
      toggle(notifBtn, notifDd);
      if (!opening) return;
      loadNotifs();
    });
    var notifAll = document.getElementById('notif-allread');
    function markServerRead(id, all) {
      var fd = new FormData();
      fd.append('ajax', 'notif_read');
      fd.append('csrf', <?= json_encode($csrf) ?>);
      if (all) fd.append('all', '1');
      else fd.append('id', id || '');
      fetch('/', { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true }).catch(function () {});
    }
    if (notifAll) notifAll.addEventListener('click', function (e) {
      e.stopPropagation();
      var map = {};
      (lastRawNotifs || []).forEach(function (it) {
        if (!it || !it.id) return;
        map[String(it.id)] = 1;
        it.unread = false;
      });
      try { localStorage.setItem('pf_work_notif_read', JSON.stringify(map)); } catch (err) {}
      paintNotifs(lastRawNotifs);
      markServerRead('', true);
    });
    var notifListEl = document.getElementById('notif-list');
    if (notifListEl) notifListEl.addEventListener('click', function (e) {
      var el = e.target && e.target.closest ? e.target.closest('.notif-one') : null;
      if (!el || !el.classList.contains('is-unread')) return;
      var id = el.getAttribute('data-id') || '';
      if (!id) return;
      var map = {};
      try { map = JSON.parse(localStorage.getItem('pf_work_notif_read') || '{}') || {}; } catch (err) {}
      map[id] = 1;
      try { localStorage.setItem('pf_work_notif_read', JSON.stringify(map)); } catch (err) {}
      (lastRawNotifs || []).forEach(function (it) {
        if (it && String(it.id || '') === id) it.unread = false;
      });
      markServerRead(id, false);
      el.classList.remove('is-unread');
      var badge = document.getElementById('notif-count');
      if (badge && !badge.hidden && badge.textContent !== '99+') {
        var n = (parseInt(badge.textContent, 10) || 1) - 1;
        paintBadge('notif-count', n);
      }
    });
    document.addEventListener('click', function () { shut(null); });

    var msgBtn = document.getElementById('btn-messages');
    var msgModal = document.getElementById('espace-modal-message');
    var msgText = document.getElementById('esp-msg-admin-text');
    var msgBox = document.getElementById('esp-msg-box');
    var msgLock = document.getElementById('esp-msg-lock-hint');
    var msgDocs = document.getElementById('esp-msg-docs');
    function esc(s) {
      return String(s || '').replace(/[&<>"']/g, function (c) {
        return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
      });
    }
    function countAfter(items, seen) {
      if (!items.length) return 0;
      if (!seen) return items.length;
      var last = String(items[items.length - 1].at || items.length);
      if (seen === last) return 0;
      var n = 0;
      var passed = false;
      items.forEach(function (it) {
        var mark = String(it.at || '');
        if (!passed) {
          if (mark !== '' && mark === seen) passed = true;
          return;
        }
        n++;
      });
      return passed ? n : items.length;
    }
    function paintBadge(id, n) {
      var el = document.getElementById(id);
      if (!el) return;
      n = parseInt(n, 10) || 0;
      if (n < 1) {
        el.hidden = true;
        el.textContent = '';
      } else {
        el.hidden = false;
        el.textContent = n > 99 ? '99+' : String(n);
      }
    }
    var lastRawNotifs = [];
    function paintNotifs(items) {
      items = items || [];
      lastRawNotifs = items;
      var list = document.getElementById('notif-list');
      var readMap = {};
      var seen = '';
      var seenAt = '';
      try { readMap = JSON.parse(localStorage.getItem('pf_work_notif_read') || '{}') || {}; } catch (e) {}
      try { seen = localStorage.getItem('pf_work_notif_seen') || ''; } catch (e) {}
      items.forEach(function (it) {
        if (String(it.id || '') === seen) seenAt = String(it.at || '');
      });
      if (!list) return items.length ? String(items[items.length - 1].id || '') : '';
      if (!items.length) {
        list.innerHTML = '<div class="notif-empty">Aucune notification pour le moment.</div>';
        return '';
      }
      var rows = items.map(function (it) {
        var at = String(it.at || '');
        var id = String(it.id || '');
        var explicit = it.unread === true || it.unread === false || it.unread === 1 || it.unread === 0;
        var already = explicit
          ? (it.unread === false || it.unread === 0 || !!readMap[id])
          : (!!readMap[id] || (!!seenAt && !!at && at <= seenAt));
        return { id: id, title: it.title, body: it.body, at: at, unread: !already };
      }).sort(function (a, b) {
        if (a.id === 'compte' && b.id !== 'compte') return 1;
        if (b.id === 'compte' && a.id !== 'compte') return -1;
        var ta = a.at ? new Date(String(a.at).replace(' ', 'T')).getTime() : 0;
        var tb = b.at ? new Date(String(b.at).replace(' ', 'T')).getTime() : 0;
        if (isNaN(ta)) ta = 0;
        if (isNaN(tb)) tb = 0;
        return tb - ta;
      });
      var unreadN = rows.filter(function (it) { return it.unread; }).length;
      paintBadge('notif-count', unreadN);
      list.innerHTML = rows.map(function (it) {
        var when = '';
        if (it.at) {
          var d = new Date(it.at);
          when = isNaN(d.getTime()) ? '' : d.toLocaleString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
        }
        return '<div class="notif-one' + (it.unread ? ' is-unread' : '') + '" data-id="' + esc(it.id || '') + '"><b>' + esc(it.title || 'Notification') + '</b>'
          + (when ? '<span>' + esc(when) + '</span>' : '')
          + '<br>' + esc(it.body || '').replace(/\n/g, '<br>') + '</div>';
      }).join('');
      var lastId = String(rows[0].id || '');
      pingPhone(rows);
      return lastId;
    }
    function playChime() {
      try {
        var t = Date.now();
        if (playChime._last && (t - playChime._last) < 2500) return;
        playChime._last = t;
        var Ctx = window.AudioContext || window.webkitAudioContext;
        if (!Ctx) return;
        var ctx = playChime.ctx || (playChime.ctx = new Ctx());
        if (ctx.state === 'suspended') ctx.resume();
        var now = ctx.currentTime;
        [880, 1174].forEach(function (freq, i) {
          var osc = ctx.createOscillator();
          var gain = ctx.createGain();
          osc.type = 'sine';
          osc.frequency.value = freq;
          gain.gain.setValueAtTime(0.0001, now);
          gain.gain.exponentialRampToValueAtTime(0.18, now + 0.02 + i * 0.12);
          gain.gain.exponentialRampToValueAtTime(0.0001, now + 0.28 + i * 0.12);
          osc.connect(gain);
          gain.connect(ctx.destination);
          osc.start(now + i * 0.12);
          osc.stop(now + 0.32 + i * 0.12);
        });
      } catch (e) {}
    }
    function showPhoneNotif(it) {
      var title = 'Paisible Fly';
      var body = String((it && it.body) || '');
      var tag = String((it && (it.tag || it.id)) || ('pf-' + Date.now()));
      var url = String((it && it.url) || '/');
      if (!('Notification' in window) || Notification.permission !== 'granted') return;
      var opts = { body: body, tag: tag, data: { url: url, badge: appBadgeCount } };
      var shown = false;
      if (navigator.serviceWorker) {
        navigator.serviceWorker.ready.then(function (reg) {
          return reg.showNotification(title, opts);
        }).then(function () { shown = true; }).catch(function () {
          if (!shown) { try { new Notification(title, { body: body, tag: tag }); } catch (err) {} }
        });
        return;
      }
      try { new Notification(title, { body: body, tag: tag }); } catch (err) {}
    }
    function pingPhone(items) {
      items = items || [];
      var seen = {};
      var first = false;
      try {
        var raw = localStorage.getItem('pf_work_notif_seen_ids');
        first = raw === null || raw === '';
        if (!first) seen = JSON.parse(raw) || {};
      } catch (e) {
        seen = {};
        first = true;
      }
      if (!seen || typeof seen !== 'object') seen = {};
      var news = [];
      items.forEach(function (it) {
        var id = String((it && it.id) || '');
        if (!id || seen[id]) return;
        seen[id] = 1;
        news.push(it);
      });
      try { localStorage.setItem('pf_work_notif_seen_ids', JSON.stringify(seen)); } catch (e) {}
      if (first || !news.length) return;
      playChime();
    }
    if ('serviceWorker' in navigator) {
      navigator.serviceWorker.register('/pf-notify.js', { scope: '/' }).then(function () {
        if (window.Notification && Notification.permission === 'granted') subscribePush();
      }).catch(function () {});
      navigator.serviceWorker.addEventListener('message', function (ev) {
        if (!ev.data || ev.data.type !== 'pf-push') return;
        loadChannels();
        loadNotifs();
      });
    }
    function pfB64Url(base64String) {
      var padding = '='.repeat((4 - base64String.length % 4) % 4);
      var base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
      var raw = atob(base64);
      var out = new Uint8Array(raw.length);
      for (var i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);
      return out;
    }
    function subscribePush() {
      if (!('serviceWorker' in navigator) || !('PushManager' in window)) return Promise.resolve(null);
      return navigator.serviceWorker.register('/pf-notify.js', { scope: '/' }).then(function (reg) {
        function ready() {
          return reg.active && String(reg.active.scriptURL || '').indexOf('pf-notify.js') !== -1;
        }
        function run() {
          var target = (reg.active && String(reg.active.scriptURL || '').indexOf('pf-notify.js') !== -1) ? reg : null;
          var start = target ? Promise.resolve(target) : navigator.serviceWorker.ready;
          return start.then(function (useReg) {
            return fetch('/?ajax=push_key', { credentials: 'same-origin' })
              .then(function (r) { return r.json(); })
              .then(function (j) {
                if (!j || !j.public) return null;
                return useReg.pushManager.getSubscription().then(function (existing) {
                  if (existing) return existing;
                  return useReg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: pfB64Url(j.public) });
                }).then(function (sub) {
                  if (!sub) return null;
                  var fd = new FormData();
                  fd.append('ajax', 'push_subscribe');
                  fd.append('csrf', workCsrf);
                  fd.append('sub', JSON.stringify(sub));
                  return fetch('/', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
                });
              });
          });
        }
        if (ready()) return run();
        return new Promise(function (resolve) {
          var tries = 0;
          var timer = setInterval(function () {
            tries += 1;
            if (ready() || tries > 20) {
              clearInterval(timer);
              resolve(run());
            }
          }, 300);
        });
      }).catch(function () { return null; });
    }
    var appBadgeCount = 0;
    var lastAgency = [];
    var channelBell = [];
    function localActs() {
      try {
        var raw = JSON.parse(localStorage.getItem('pf_work_acts') || '[]');
        return Array.isArray(raw) ? raw : [];
      } catch (e) { return []; }
    }
    function pushAct(title, body) {
      var list = localActs();
      var item = { id: 'act-' + Date.now(), title: title, body: body, at: new Date().toISOString() };
      list.push(item);
      if (list.length > 40) list = list.slice(list.length - 40);
      try { localStorage.setItem('pf_work_acts', JSON.stringify(list)); } catch (e) {}
      paintNotifs(bellItems());
      showPhoneNotif(item);
      playChime();
    }
    var lastRdvNotes = [];
    var accountSince = <?= json_encode((string) ($user['created_at'] ?? ''), JSON_UNESCAPED_UNICODE) ?>;
    function afterSignup(it) {
      var id = String((it && it.id) || '');
      if (id === 'compte' || id.indexOf('rdv:') === 0 || id.indexOf('wn:') === 0 || id.indexOf('msg:') === 0 || id.indexOf('tv-ok:') === 0 || id.indexOf('tv-fiche:') === 0 || id.indexOf('tv-presence:') === 0 || id.indexOf('chef-off:') === 0 || id.indexOf('chef-on:') === 0) return true;
      if (!accountSince) return false;
      var limit = new Date(String(accountSince).replace(' ', 'T'));
      var at = new Date(String((it && it.at) || '').replace(' ', 'T'));
      if (isNaN(limit.getTime()) || isNaN(at.getTime())) return false;
      return at.getTime() >= limit.getTime();
    }
    function bellItems() {
      return lastAgency.concat(localActs(), lastRdvNotes).filter(afterSignup);
    }
    window.addEventListener('message', function (e) {
      if (!e || (e.origin !== 'https://paisiblefly.com' && e.origin !== 'https://work.paisiblefly.com')) return;
      var data = e.data || {};
      if (data.type !== 'pf-work-act') return;
      pushAct(String(data.title || 'Travail'), String(data.body || ''));
    });
    function rdvNotes(j) {
      var out = [];
      if (!j || !j.success) return out;
      var today = parseInt(j.today, 10) || 0;
      var key = String(j.today_key || '');
      if (today > 0) {
        out.push({
          id: 'rdv-jour-' + key + '-' + today,
          title: 'Rendez-vous du jour',
          body: today === 1 ? "Aujourd'hui vous avez 1 rendez-vous." : "Aujourd'hui vous avez " + today + " rendez-vous.",
          at: key ? (key + 'T08:00:00') : new Date().toISOString()
        });
      }
      (j.soon || []).forEach(function (s) {
        var mins = parseInt(s.minutes, 10) || 30;
        var who = String(s.nom || '').trim() || 'un client';
        var code = String(s.code || '').trim();
        out.push({
          id: 'rdv-30-' + code + '-' + key,
          title: 'Rendez-vous dans ' + mins + ' min',
          body: 'Il reste ' + mins + ' minute' + (mins > 1 ? 's' : '') + ' avant le rendez-vous de ' + who + (code ? ' (' + code + ').' : '.'),
          at: key + 'T' + String(s.heure || '00:00')
        });
      });
      return out;
    }
    function loadNotifs() {
      return Promise.all([
        fetch('/?ajax=notifs', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).catch(function () { return { notifs: [] }; }),
        fetch('/rendez-vous.php?ajax=badge', { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); }).catch(function () { return null; })
      ]).then(function (pair) {
        lastAgency = (pair[0] && pair[0].notifs) || [];
        var notes = pair[1] ? rdvNotes(pair[1]) : lastRdvNotes;
        if (pair[1]) lastRdvNotes = notes;
        var lastId = paintNotifs(bellItems());
        var seenRdv = {};
        var firstRdv = false;
        try {
          var rawRdv = localStorage.getItem('pf_work_rdv_seen_ids');
          firstRdv = rawRdv === null || rawRdv === '';
          if (!firstRdv) seenRdv = JSON.parse(rawRdv) || {};
        } catch (e) {
          seenRdv = {};
          firstRdv = true;
        }
        if (!seenRdv || typeof seenRdv !== 'object') seenRdv = {};
        var rdvNews = [];
        notes.forEach(function (it) {
          var id = String((it && it.id) || '');
          if (!id || seenRdv[id]) return;
          seenRdv[id] = 1;
          rdvNews.push(it);
        });
        try { localStorage.setItem('pf_work_rdv_seen_ids', JSON.stringify(seenRdv)); } catch (e) {}
        if (!firstRdv && rdvNews.length) {
          playChime();
          showPhoneNotif(rdvNews[0]);
        }
        return { lastId: lastId, rdvN: notes.length };
      }).catch(function () {
        return { lastId: paintNotifs(bellItems()), rdvN: 0 };
      });
    }
    function paintMessages(items, already, reply) {
      items = (items || []).filter(function (it) { return (it.from || 'agence') !== 'agent'; });
      if (items.length > 1) items = items.slice(-1);
      var has = items.length > 0;
      if (msgBox) msgBox.classList.toggle('is-locked', !has);
      if (msgLock) msgLock.classList.toggle('is-on', !has);
      if (msgText) {
        if (!has) {
          msgText.className = 'is-empty';
          msgText.textContent = 'Aucun message de l’agence pour le moment. Cette case s’activera lorsque l’administrateur vous écrira.';
        } else {
          msgText.className = '';
          msgText.innerHTML = items.slice().reverse().map(function (it) {
            var when = '';
            if (it.at) {
              var d = new Date(it.at);
              when = isNaN(d.getTime()) ? '' : d.toLocaleString('fr-FR', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
            }
            return '<div class="esp-msg-one">' + esc(it.message || '') + (when ? '<span class="esp-msg-time">' + esc(when) + '</span>' : '') + '</div>';
          }).join('');
        }
      }
      if (msgDocs) {
        msgDocs.innerHTML = '';
        items.forEach(function (it) {
          if (!it.fichier) return;
          var a = document.createElement('a');
          a.className = 'esp-msg-doc';
          a.href = '/?ajax=message_file&f=' + encodeURIComponent(it.fichier);
          a.textContent = 'Télécharger : ' + (it.nom || it.fichier);
          msgDocs.appendChild(a);
        });
        msgDocs.classList.toggle('is-on', !!msgDocs.children.length);
      }
      var gate = null;
      items.forEach(function (it) {
        if ((it.from || 'agence') !== 'agent') gate = it;
      });
      var replyForm = document.getElementById('esp-msg-reply');
      var up = document.getElementById('esp-msg-upload');
      var done = document.getElementById('esp-msg-done');
      var sub = document.querySelector('.esp-msg-sub');
      var canWrite = !!(gate && gate.reponse);
      var canFile = !!(gate && gate.envoi_fichier);
      if (sub) {
        if (!has) sub.textContent = 'Message de l’agence pour votre dossier agent.';
        else if (canWrite && canFile) sub.textContent = 'Lu le message, répondez à ce message et envoyez le fichier demandé.';
        else if (canWrite) sub.textContent = 'Lu le message et répondez à ce message.';
        else if (canFile) sub.textContent = 'Lisez le message et envoyez le fichier demandé.';
        else sub.textContent = 'L’autorisation de réponse est désactivée, lisez simplement.';
      }
      var sentText = !!(reply && String(reply.message || '').trim());
      var sentFile = !!(reply && String(reply.fichier || '').trim());
      if (replyForm) replyForm.hidden = !canWrite || !!already || sentText;
      if (up) up.hidden = !canFile || !!already || sentFile;
      if (done) done.classList.toggle('is-on', !!(already && has));
      var last = has ? String(items[items.length - 1].at || items.length) : '';
      var seen = '';
      try { seen = localStorage.getItem('pf_work_msg_seen') || ''; } catch (e) {}
      paintBadge('msg-count', countAfter(items, seen));
      return last;
    }
    function loadMessages() {
      return fetch('/?ajax=messages', { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) { return paintMessages(j && j.messages, !!(j && j.already_replied), j && j.reply); })
        .catch(function () { return paintMessages([], false, null); });
    }
    function openMsg() {
      if (!msgModal) return;
      shut(null);
      msgModal.classList.add('is-open');
      msgModal.setAttribute('aria-hidden', 'false');
      var openFd = new FormData();
      openFd.append('ajax', 'message_open');
      var openCsrf = document.querySelector('#esp-msg-reply input[name="csrf"]');
      if (openCsrf) openFd.append('csrf', openCsrf.value);
      fetch('/', { method: 'POST', body: openFd, credentials: 'same-origin' }).catch(function () {});
      loadMessages().then(function (last) {
        if (!last) return;
        try { localStorage.setItem('pf_work_msg_seen', last); } catch (e) {}
        paintBadge('msg-count', 0);
      });
    }
    function closeMsg() {
      if (!msgModal) return;
      msgModal.classList.remove('is-open');
      msgModal.setAttribute('aria-hidden', 'true');
    }
    if (msgBtn) msgBtn.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); openMsg(); });
    var msgClose = document.getElementById('esp-msg-close');
    var msgVeil = document.getElementById('esp-msg-veil');
    if (msgClose) msgClose.addEventListener('click', closeMsg);
    if (msgVeil) msgVeil.addEventListener('click', closeMsg);
    loadMessages();
    loadNotifs();
    function sendReply(form) {
      var note = form.querySelector('.esp-send-note');
      var fileInput = form.querySelector('input[type="file"]');
      var btn = form.querySelector('button[type="submit"]');
      var btnLabel = btn ? btn.textContent : '';
      function say(text, ok) {
        if (!note) return;
        note.textContent = text || '';
        note.classList.toggle('is-ok', !!ok);
      }
      if (fileInput && (!fileInput.files || !fileInput.files.length)) {
        say('Choisissez un fichier avant d’envoyer.', false);
        return;
      }
      var fd = new FormData(form);
      fd.set('ajax', 'message_reply');
      if (btn) {
        btn.disabled = true;
        btn.textContent = 'Envoi…';
      }
      fetch('/', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          var ok = !!(j && j.success);
          say((j && j.message) || (ok ? 'Envoyé.' : 'Envoi impossible.'), ok);
          if (ok) {
            form.reset();
            loadMessages();
            loadNotifs();
            pushAct('Message', 'Votre réponse a été envoyée à l’agence.');
          }
        })
        .catch(function () { say('Erreur réseau. Réessayez.', false); })
        .then(function () {
          if (btn) {
            btn.disabled = false;
            btn.textContent = btnLabel;
          }
        });
    }
    var replyForm = document.getElementById('esp-msg-reply');
    var uploadForm = document.getElementById('esp-msg-upload');
    if (replyForm) replyForm.addEventListener('submit', function (e) { e.preventDefault(); sendReply(replyForm); });
    if (uploadForm) uploadForm.addEventListener('submit', function (e) { e.preventDefault(); sendReply(uploadForm); });
    setInterval(function () { loadMessages(); loadNotifs(); loadChannels(); loadRdvCount(); }, 8000);
    setInterval(pollChannel, 2000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) pollChannel(); });
    window.addEventListener('message', function (ev) {
      var data = ev && ev.data ? ev.data : null;
      if (!data || data.type !== 'pf-work-rdv-booked') return;
      var fd = new FormData();
      fd.append('ajax', 'rdv_booked_notif');
      fd.append('csrf', workCsrf || <?= json_encode($csrf) ?>);
      fd.append('code', String(data.code || ''));
      fd.append('pour', String(data.pour || 'moi'));
      fd.append('nom', String(data.nom || ''));
      fd.append('dossier', String(data.dossier || ''));
      fetch('/', { method: 'POST', body: fd, credentials: 'same-origin', cache: 'no-store' })
        .then(function (r) { return r.json(); })
        .then(function () {
          loadNotifs();
          if (typeof loadRdvCount === 'function') loadRdvCount();
        })
        .catch(function () { loadNotifs(); });
      setTimeout(loadNotifs, 1200);
      setTimeout(loadNotifs, 3500);
    });

    var zoom = document.getElementById('photo-zoom');
    var zoomImg = document.getElementById('photo-zoom-img');
    var scale = 1;
    function setScale(n) {
      scale = Math.max(1, Math.min(4, n));
      if (zoomImg) zoomImg.style.transform = 'scale(' + scale + ')';
    }
    function openZoom(src) {
      if (!zoom || !zoomImg || !src) return;
      zoomImg.src = src;
      setScale(1);
      zoom.classList.add('is-on');
      zoom.setAttribute('aria-hidden', 'false');
    }
    function closeZoom() {
      if (!zoom) return;
      zoom.classList.remove('is-on');
      zoom.setAttribute('aria-hidden', 'true');
    }
    if (zoomImg) {
      zoomImg.addEventListener('wheel', function (e) {
        e.preventDefault();
        setScale(scale + (e.deltaY < 0 ? 0.2 : -0.2));
      }, { passive: false });
    }
    var zin = document.getElementById('zoom-in');
    var zout = document.getElementById('zoom-out');
    var zclose = document.getElementById('zoom-close');
    if (zin) zin.addEventListener('click', function () { setScale(scale + 0.25); });
    if (zout) zout.addEventListener('click', function () { setScale(scale - 0.25); });
    if (zclose) zclose.addEventListener('click', closeZoom);
    if (zoom) zoom.addEventListener('click', function (e) { if (e.target === zoom) closeZoom(); });
    var helloPhoto = document.getElementById('hello-photo');
    if (helloPhoto) helloPhoto.addEventListener('click', function () {
      var img = document.getElementById('hello-img');
      if (img && img.getAttribute('src')) openZoom(img.getAttribute('src'));
    });
    var openProfil = document.getElementById('btn-open-profil');
    var dashHome = document.getElementById('dash-home');
    var workProfil = document.getElementById('work-profil');
    var workBg = document.querySelector('video.app-bg');
    var workBgSrc = workBg ? (workBg.getAttribute('src') || 'https://paisiblefly.com/passe.mp4') : '';
    function useTvBg(on) {
      if (!workBg) return;
      var next = on ? 'https://paisiblefly.com/tv.mp4' : workBgSrc;
      if (workBg.getAttribute('src') !== next) {
        workBg.src = next;
        try { workBg.load(); } catch (eBg) {}
      }
      workBg.muted = true;
      var playBg = workBg.play();
      if (playBg && playBg.catch) playBg.catch(function () {});
    }
    function hideWorkJob() {
      var frame = document.getElementById('work-job-view');
      if (!frame) return;
      frame.hidden = true;
      frame.classList.remove('is-on');
      document.body.classList.remove('is-tv', 'is-form');
      useTvBg(false);
      if (typeof setJobShare === 'function') setJobShare('');
      var pay = document.getElementById('work-pay');
      if (pay && !pay.hidden) {
        pay.hidden = true;
        var topBack = document.getElementById('dash-top');
        if (topBack) topBack.classList.remove('is-off');
        document.querySelectorAll('#side-main .nav-btn').forEach(function (b) {
          b.classList.toggle('is-on', b.id === 'btn-nav-board');
        });
      }
    }
    var pfShareAgent = <?php $pfAg = is_array($user ?? null) ? strtoupper((string) ($user['code'] ?? '')) : ''; echo json_encode(preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $pfAg) ? $pfAg : ''); ?>;
    var pfShareBox = document.getElementById('pf-job-share');
    var pfShareBtn = document.getElementById('pfJobShareBtn');
    var pfShareMenu = document.getElementById('pfJobShareMenu');
    var pfShareToast = document.getElementById('pfJobShareToast');
    var pfShareSlug = '';
    var pfShareLive = '';
    var pfShareJob = '';
    var pfFormShareUrl = '';
    var pfShareNames = {
      nif: 'Demande NIF',
      'reservez-voyage': 'Demande Visa',
      'passeport-basic': 'Passeport Basic',
      'passeport-standard': 'Passeport Standard',
      'passeport-premium': 'Passeport Premium',
      'passeport-credit': 'Passeport à crédit'
    };
    function pfShareUrl(slug) {
      return 'https://paisiblefly.com/' + slug + '/?agent=' + pfShareAgent;
    }
    function pfSharePhone() {
      return window.matchMedia('(max-width: 900px)').matches || window.navigator.standalone;
    }
    function pfShareTitle(slug) {
      return pfShareNames[slug] || 'Paisible Fly';
    }
    function pfShareOpen(slug) {
      var link = pfShareUrl(slug);
      var title = pfShareTitle(slug);
      if (pfSharePhone() && navigator.share) {
        navigator.share({ title: title, text: title, url: link }).catch(function (err) {
          if (err && err.name === 'AbortError') return;
          if (pfShareMenu) pfShareMenu.hidden = false;
          if (pfShareBtn) pfShareBtn.setAttribute('aria-expanded', 'true');
        });
        return;
      }
      pfShareCopy(link);
    }
    function pfShareCopied(text) {
      if (!pfShareToast) return;
      pfShareToast.textContent = text || 'Lien copié';
      pfShareToast.hidden = false;
      setTimeout(function () { pfShareToast.hidden = true; pfShareToast.textContent = 'Lien copié'; }, 2200);
    }
    function pfShareCopy(link) {
      if (!link) { pfShareCopied('Choisissez Basic, Standard, Premium ou Crédit'); return; }
      var area = document.createElement('textarea');
      area.value = link;
      area.setAttribute('readonly', 'readonly');
      area.style.cssText = 'position:fixed;top:8px;left:8px;width:2px;height:2px;opacity:0;';
      document.body.appendChild(area);
      area.focus();
      area.select();
      try { area.setSelectionRange(0, link.length); } catch (e) {}
      var ok = false;
      try { ok = document.execCommand('copy'); } catch (e2) {}
      area.remove();
      if (ok) { pfShareCopied('Lien copié'); return; }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(link).then(function () { pfShareCopied('Lien copié'); }).catch(function () { pfShareCopied(link); });
        return;
      }
      pfShareCopied(link);
    }
    function pfShareCurrentSlug() {
      if (pfShareLive) return pfShareLive;
      if (pfShareSlug) return pfShareSlug;
      var on = pfShareMenu ? pfShareMenu.querySelector('[data-page].is-on') : null;
      return on ? on.getAttribute('data-page') : '';
    }
    function pfShareCurrent() {
      if (pfShareJob === 'formulaire') return pfFormShareUrl;
      var slug = pfShareCurrentSlug();
      return slug ? pfShareUrl(slug) : '';
    }
    function pfShareNeed() {
      return 'Choisissez Basic, Standard, Premium ou Crédit';
    }
    function pfShareText(link) {
      if (pfShareJob === 'formulaire') return 'Postulez chez Paisible Fly : ' + link;
      return link;
    }
    function setJobShare(job) {
      if (!pfShareBox || !pfShareMenu) return;
      if (job === 'formulaire') {
        if (!pfShareAgent) {
          pfShareBox.hidden = true;
          pfShareMenu.hidden = true;
          pfShareSlug = '';
          pfShareJob = '';
          pfFormShareUrl = '';
          return;
        }
        pfShareJob = 'formulaire';
        pfShareSlug = '';
        pfShareLive = '';
        pfFormShareUrl = 'https://paisiblefly.com/from-jobs/?agent=' + encodeURIComponent(pfShareAgent);
        pfShareMenu.innerHTML = ''
          + '<button type="button" data-share="whatsapp"><i class="fa-brands fa-whatsapp" style="color:#25d366"></i> WhatsApp</button>'
          + '<button type="button" data-share="instagram"><i class="fa-brands fa-instagram" style="color:#e1306c"></i> Instagram</button>'
          + '<button type="button" data-share="copy"><i class="fa-solid fa-link" style="color:#2563eb"></i> Copier le lien</button>';
        pfShareMenu.hidden = true;
        if (pfShareBtn) pfShareBtn.setAttribute('aria-expanded', 'false');
        pfShareBox.hidden = false;
        return;
      }
      var pages = {
        passeport: [['passeport-basic', 'Basic'], ['passeport-standard', 'Standard'], ['passeport-premium', 'Premium'], ['passeport-credit', 'À crédit']],
        nif: 'nif',
        visa: 'reservez-voyage'
      };
      var spec = pages[job];
      if (!spec || !pfShareAgent) {
        pfShareBox.hidden = true;
        pfShareMenu.hidden = true;
        pfShareSlug = '';
        pfShareJob = '';
        pfFormShareUrl = '';
        return;
      }
      pfShareJob = '';
      pfShareSlug = typeof spec !== 'string' ? '' : spec;
      pfShareLive = '';
      pfFormShareUrl = '';
      var html = '';
      if (!pfShareSlug) {
        spec.forEach(function (page) {
          html += '<button type="button" data-page="' + page[0] + '">' + page[1] + '</button>';
        });
      }
      html += '<button type="button" data-share="whatsapp">WhatsApp</button>';
      html += '<button type="button" data-share="instagram">Instagram</button>';
      html += '<button type="button" data-share="copy">Copier le lien</button>';
      pfShareMenu.innerHTML = html;
      pfShareMenu.hidden = true;
      if (pfShareBtn) pfShareBtn.setAttribute('aria-expanded', 'false');
      pfShareBox.hidden = false;
    }
    window.addEventListener('message', function (e) {
      var data = e.data || {};
      if (data.type !== 'pf-share-page') return;
      var slug = String(data.slug || '');
      if (!pfShareNames[slug] || slug.indexOf('passeport-') !== 0) return;
      pfShareLive = slug;
    });
    if (pfShareBtn && pfShareMenu) {
      pfShareBtn.addEventListener('click', function () {
        var slug = pfShareCurrentSlug();
        if (pfSharePhone() && navigator.share && slug) {
          pfShareOpen(slug);
          return;
        }
        if (pfSharePhone() && navigator.share && pfShareJob === 'formulaire' && pfFormShareUrl) {
          navigator.share({
            title: 'Offre d’emploi · Agent de terrain',
            text: 'Postulez chez Paisible Fly.',
            url: pfFormShareUrl
          }).catch(function (err) {
            if (err && err.name === 'AbortError') return;
            pfShareMenu.hidden = false;
            pfShareBtn.setAttribute('aria-expanded', 'true');
          });
          return;
        }
        var open = pfShareMenu.hidden;
        pfShareMenu.hidden = !open;
        pfShareBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
      pfShareMenu.addEventListener('click', function (e) {
        var page = e.target.closest('[data-page]');
        if (page) {
          pfShareMenu.querySelectorAll('[data-page]').forEach(function (b) {
            b.classList.toggle('is-on', b === page);
          });
          pfShareLive = page.getAttribute('data-page');
          if (pfSharePhone() && navigator.share) pfShareOpen(pfShareLive);
          return;
        }
        var b = e.target.closest('[data-share]');
        if (!b) return;
        var link = pfShareCurrent();
        var kind = b.getAttribute('data-share');
        if (!link) { pfShareCopied(pfShareNeed()); return; }
        if (kind === 'whatsapp') {
          window.open('https://wa.me/?text=' + encodeURIComponent(pfShareText(link)), '_blank', 'noopener');
        } else if (kind === 'instagram' && navigator.share) {
          navigator.share({ title: 'Paisible Fly', text: pfShareText(link), url: link }).catch(function () { pfShareCopy(pfShareText(link)); });
        } else {
          pfShareCopy(link);
        }
        if (kind !== 'copy') {
          pfShareMenu.hidden = true;
          pfShareBtn.setAttribute('aria-expanded', 'false');
        }
      });
      document.addEventListener('click', function (e) {
        if (!pfShareBox || pfShareBox.hidden) return;
        if (!pfShareBox.contains(e.target)) {
          pfShareMenu.hidden = true;
          pfShareBtn.setAttribute('aria-expanded', 'false');
        }
      });
    }
    function showProfil(on) {
      hideWorkJob();
      var box = document.getElementById('work-inbox');
      if (box) box.hidden = true;
      document.body.classList.remove('is-channel');
      var top = document.getElementById('dash-top');
      if (top) top.classList.remove('is-off');
      if (dashHome) dashHome.classList.toggle('is-off', on);
      if (workProfil) workProfil.classList.toggle('is-on', on);
      var parrainBox = document.getElementById('work-parrains');
      if (parrainBox) parrainBox.classList.remove('is-on');
      var suiviTv = document.getElementById('work-suivi-tv');
      if (suiviTv) suiviTv.classList.remove('is-on');
      var hello = document.querySelector('.hello-card');
      if (hello) hello.hidden = !!on;
    }
    if (openProfil) openProfil.addEventListener('click', function () { openAccount('form-profil'); });
    var shell = document.getElementById('work-shell');
    function setMenu(on) {
      if (!shell) return;
      shell.classList.toggle('is-menu', !!on);
      document.body.classList.toggle('menu-lock', !!on);
      var opener = document.getElementById('mob-menu');
      if (opener) opener.setAttribute('aria-expanded', on ? 'true' : 'false');
    }
    var mobMenu = document.getElementById('mob-menu');
    var sideVeil = document.getElementById('side-veil');
    var sideClose = document.getElementById('side-close');
    if (mobMenu) mobMenu.addEventListener('click', function () { setMenu(!shell.classList.contains('is-menu')); });
    if (sideVeil) sideVeil.addEventListener('click', function () { setMenu(false); });
    if (sideClose) sideClose.addEventListener('click', function () { setMenu(false); });
    var navPay = document.getElementById('btn-nav-pay');
    function showPay() {
      hideWorkJob();
      var box = document.getElementById('work-inbox');
      if (box) box.hidden = true;
      document.body.classList.remove('is-channel');
      var top = document.getElementById('dash-top');
      if (top) top.classList.add('is-off');
      if (dashHome) dashHome.classList.add('is-off');
      if (workProfil) workProfil.classList.remove('is-on');
      var parrainBox = document.getElementById('work-parrains');
      if (parrainBox) parrainBox.classList.remove('is-on');
      var suiviTv = document.getElementById('work-suivi-tv');
      if (suiviTv) suiviTv.classList.remove('is-on');
      var side = document.querySelector('.side');
      if (side) side.classList.remove('is-msg', 'is-work', 'is-parrain');
      var pay = document.getElementById('work-pay');
      if (pay) pay.hidden = false;
      if (typeof playPayMotion === 'function') playPayMotion();
      if (typeof loadEncaissement === 'function') loadEncaissement();
      if (typeof loadPaySessions === 'function') loadPaySessions();
      document.querySelectorAll('#side-main .nav-btn').forEach(function (b) {
        b.classList.toggle('is-on', b.id === 'btn-nav-pay');
      });
      setMenu(false);
    }
    if (navPay) navPay.addEventListener('click', showPay);
    var boardBtn = document.getElementById('btn-nav-board');
    if (boardBtn) boardBtn.addEventListener('click', function () {
      var side = document.querySelector('.side');
      if (side) side.classList.remove('is-msg', 'is-work', 'is-parrain');
      showProfil(false);
      document.querySelectorAll('#side-main .nav-btn').forEach(function (b) {
        b.classList.toggle('is-on', b.id === 'btn-nav-board');
      });
      setMenu(false);
    });
    var parrainBtn = document.getElementById('btn-nav-parrain');
    function setParrainMenu(on) {
      var side = document.querySelector('.side');
      if (side) {
        side.classList.toggle('is-parrain', !!on);
        if (on) side.classList.remove('is-msg', 'is-work');
      }
      if (on && window.matchMedia('(max-width: 900px)').matches) setMenu(true);
    }
    function markParrain(id) {
      document.querySelectorAll('#work-parrain-nav .work-ch').forEach(function (b) {
        b.classList.toggle('is-on', b.id === id);
      });
    }
    function paintAgents(list) {
      var box = document.getElementById('work-parrain-list');
      if (!box) return;
      list = list || [];
      if (!list.length) {
        box.innerHTML = '<p class="muted">Aucun agent parrainé pour le moment.</p>';
        return;
      }
      box.innerHTML = list.map(function (p) {
        var bits = [];
        if (p.email) bits.push(esc(p.email));
        if (p.tel) bits.push(esc(p.tel));
        return '<div class="parrain-one"><b>' + esc(p.nom || 'Agent') + '</b><span>' + esc(p.code || '') + (bits.length ? ' · ' + bits.join(' · ') : '') + '</span></div>';
      }).join('');
    }
    function showAgents() {
      hideWorkJob();
      var side = document.querySelector('.side');
      if (side) side.classList.remove('is-msg', 'is-work', 'is-parrain');
      var inbox = document.getElementById('work-inbox');
      if (inbox) inbox.hidden = true;
      document.body.classList.remove('is-channel');
      var top = document.getElementById('dash-top');
      if (top) top.classList.add('is-off');
      if (dashHome) dashHome.classList.add('is-off');
      if (workProfil) workProfil.classList.remove('is-on');
      var hello = document.querySelector('.hello-card');
      if (hello) hello.hidden = true;
      var panel = document.getElementById('work-parrains');
      if (panel) panel.classList.add('is-on');
      var suiviTv = document.getElementById('work-suivi-tv');
      if (suiviTv) suiviTv.classList.remove('is-on');
      setParrainMenu(true);
      markParrain('btn-nav-agents');
      setMenu(false);
      var box = document.getElementById('work-parrain-list');
      if (box) box.innerHTML = '<p class="muted">Chargement…</p>';
      fetch('/?ajax=rdv_personnes', { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) { paintAgents(j && j.parrains); })
        .catch(function () {
          if (box) box.innerHTML = '<p class="muted">Impossible de charger les agents parrainés.</p>';
        });
    }
    if (parrainBtn) parrainBtn.addEventListener('click', function () { setParrainMenu(true); });
    var parrainBack = document.getElementById('work-parrain-back');
    if (parrainBack) parrainBack.addEventListener('click', function () { setParrainMenu(false); });
    var agentsBtn = document.getElementById('btn-nav-agents');
    if (agentsBtn) agentsBtn.addEventListener('click', showAgents);
    var formBtn = document.getElementById('btn-nav-formulaire');
    if (formBtn) formBtn.addEventListener('click', function () {
      setParrainMenu(true);
      markParrain('btn-nav-formulaire');
      openWorkJob('formulaire');
    });
    var suiviListBtn = document.getElementById('btn-nav-suivi-list');
    var suiviPop = document.getElementById('work-suivi-pop');
    function closeSuiviPop() {
      if (suiviPop) suiviPop.hidden = true;
    }
    function openSuiviList() {
      setMenu(false);
      if (suiviPop) suiviPop.hidden = false;
    }
    var tvTick = 0;
    var tvCache = [];
    function tvMask(raw) {
      var d = String(raw || '').replace(/\D/g, '').slice(0, 6);
      if (d.length <= 3) return d;
      return d.slice(0, 3) + '-' + d.slice(3);
    }
    function tvQueryDigits() {
      var input = document.getElementById('tv-find');
      return input ? String(input.value || '').replace(/\D/g, '').slice(0, 6) : '';
    }
    function tvVisible(list) {
      var q = tvQueryDigits();
      list = list || [];
      if (!q) return list;
      return list.filter(function (p) {
        return String(p.code || '').replace(/\D/g, '').indexOf(q) === 0;
      });
    }
    function stopTvChrono() {
      if (tvTick) clearInterval(tvTick);
      tvTick = 0;
    }
    function tvChrono(deadline) {
      var left = Math.floor((parseInt(deadline, 10) || 0) - (Date.now() / 1000));
      if (left < 0) left = 0;
      var h = Math.floor(left / 3600);
      var m = Math.floor((left % 3600) / 60);
      var s = left % 60;
      function pad(n) { return (n < 10 ? '0' : '') + n; }
      return pad(h) + ' : ' + pad(m) + ' : ' + pad(s);
    }
    function tvWon(femme) {
      return '<span class="tv-ok">' + (femme ? 'Approuvée' : 'Approuvé') + '</span>';
    }
    function tvLost(femme) {
      return '<span class="tv-no">' + (femme ? 'Rejetée' : 'Rejeté') + '</span>';
    }
    function tvPicked(femme) {
      return '<span class="tv-ok">' + (femme ? 'Approuvée' : 'Approuvé') + '</span>';
    }
    function tvPaysHtml(name, code) {
      name = String(name || '');
      code = String(code || '').toLowerCase();
      if (!name) return '<span class="tv-pays">—</span>';
      var flag = /^[a-z]{2}$/.test(code)
        ? ' <img class="tv-flag" src="https://flagcdn.com/w40/' + code + '.png" alt="">'
        : '';
      return '<span class="tv-pays">' + esc(name) + flag + '</span>';
    }
    function tvLeft(deadline) {
      return Math.floor((parseInt(deadline, 10) || 0) - (Date.now() / 1000));
    }
    function tickTombola() {
      var panel = document.getElementById('work-suivi-tv');
      if (!panel || !panel.classList.contains('is-on')) {
        stopTvChrono();
        return;
      }
      var nodes = panel.querySelectorAll('[data-tv-deadline]');
      if (!nodes.length) {
        stopTvChrono();
        return;
      }
      nodes.forEach(function (el) {
        var left = tvLeft(el.getAttribute('data-tv-deadline'));
        if (left > 0) {
          el.textContent = tvChrono(el.getAttribute('data-tv-deadline'));
          el.classList.toggle('is-last', left <= 3600);
          return;
        }
        var femme = el.getAttribute('data-tv-femme') === '1';
        el.className = 'tv-ok';
        el.textContent = femme ? 'Approuvée' : 'Approuvé';
        el.removeAttribute('data-tv-deadline');
        var row = el.closest ? el.closest('.tv-row') : null;
        var phone = row ? row.querySelector('a.tv-wa') : null;
        if (phone) {
          phone.classList.remove('is-locked');
          phone.removeAttribute('aria-disabled');
          phone.removeAttribute('tabindex');
        }
        var paysCol = row ? row.querySelector('.tv-select') : null;
        var pending = paysCol ? paysCol.querySelector('.tv-pending') : null;
        if (pending && paysCol.getAttribute('data-tv-pays')) {
          pending.outerHTML = tvPaysHtml(paysCol.getAttribute('data-tv-pays'), paysCol.getAttribute('data-tv-flag'));
          paysCol.removeAttribute('data-tv-pays');
          paysCol.removeAttribute('data-tv-flag');
        }
        var dot = row ? row.querySelector('.tv-dot') : null;
        if (dot && !dot.classList.contains('is-in') && dot.getAttribute('data-tv-notified') === '1') {
          dot.classList.add('is-wait');
        }
      });
    }
    function tvBureau(p) {
      if (p.presence) return 'is-in';
      if (p.notified && tvLeft(p.deadline) <= 0) return 'is-wait';
      return '';
    }
    function paintTombola(list) {
      var box = document.getElementById('work-suivi-tv-list');
      if (!box) return;
      stopTvChrono();
      list = list || [];
      if (!list.length) {
        box.innerHTML = tvQueryDigits()
          ? '<p class="muted">Aucun dossier pour ce code.</p>'
          : '<p class="muted">Aucun dossier Tombola Visa pour le moment.</p>';
        return;
      }
      box.innerHTML = list.map(function (p) {
        var femme = !!p.femme;
        var bits = [];
        if (p.code) bits.push(esc(p.code));
        if (p.email) bits.push(esc(p.email));
        var running = !p.rejected && !p.selected && tvLeft(p.deadline) > 0;
        if (p.tel) bits.push('<a class="tv-wa' + (running ? ' is-locked' : '') + '" href="#" data-tel="' + esc(p.tel) + '" data-femme="' + (femme ? '1' : '0') + '"' + (running ? ' aria-disabled="true" tabindex="-1"' : '') + '>' + esc(p.tel) + '</a>');
        var left = tvLeft(p.deadline);
        var statut = p.rejected
          ? tvLost(femme)
          : (p.selected ? tvPicked(femme) : (running
            ? '<span class="tv-chrono' + (left <= 3600 ? ' is-last' : '') + '" data-tv-deadline="' + esc(String(p.deadline || 0)) + '" data-tv-femme="' + (femme ? '1' : '0') + '">' + esc(tvChrono(p.deadline || 0)) + '</span>'
            : tvWon(femme)));
        var pays = p.rejected
          ? '<span class="tv-dash">-</span>'
          : (running ? '<span class="tv-pending">En cours</span>' : tvPaysHtml(p.pays, p.flag));
        var paysHold = running
          ? ' data-tv-pays="' + esc(p.pays || '') + '" data-tv-flag="' + esc(p.flag || '') + '"'
          : '';
        return '<article class="tv-row"><div class="tv-who"><b>' + esc(p.nom || 'Participant') + '</b><span>' + bits.join(' · ') + '</span></div>'
          + '<div class="tv-col tv-statut">Statut : ' + statut + '</div>'
          + '<div class="tv-col tv-bureau">Bureau<i class="tv-dot ' + tvBureau(p) + '"' + (p.notified ? ' data-tv-notified="1"' : '') + ' aria-hidden="true"></i></div>'
          + '<div class="tv-col tv-select"' + paysHold + '>Pays : ' + pays + '</div></article>';
      }).join('');
      if (box.querySelector('[data-tv-deadline]')) tvTick = setInterval(tickTombola, 1000);
      tvFitList();
    }
    function tvFitList() {
      var box = document.getElementById('work-suivi-tv-list');
      if (!box) return;
      if (!window.matchMedia('(max-width: 900px)').matches) {
        box.style.height = '';
        box.style.maxHeight = '';
        return;
      }
      var rows = box.querySelectorAll('.tv-row');
      if (!rows.length) {
        box.style.height = '';
        box.style.maxHeight = '';
        return;
      }
      var n = Math.min(3, rows.length);
      var h = 0;
      var i;
      for (i = 0; i < n; i++) h += rows[i].getBoundingClientRect().height;
      var cs = window.getComputedStyle(box);
      var extra = (parseFloat(cs.paddingTop) || 0) + (parseFloat(cs.paddingBottom) || 0) + (parseFloat(cs.borderTopWidth) || 0) + (parseFloat(cs.borderBottomWidth) || 0);
      var wanted = Math.ceil(h + extra);
      var room = window.innerHeight - box.getBoundingClientRect().top - 118;
      if (room > 80) wanted = Math.min(wanted, Math.floor(room));
      box.style.height = wanted + 'px';
      box.style.maxHeight = wanted + 'px';
    }
    window.addEventListener('resize', tvFitList);
    var tvFind = document.getElementById('tv-find');
    if (tvFind) tvFind.addEventListener('input', function () {
      var masked = tvMask(tvFind.value);
      if (tvFind.value !== masked) tvFind.value = masked;
      paintTombola(tvVisible(tvCache));
    });
    var tvList = document.getElementById('work-suivi-tv-list');
    if (tvList) tvList.addEventListener('click', function (e) {
      var link = e.target && e.target.closest ? e.target.closest('a.tv-wa') : null;
      if (!link) return;
      e.preventDefault();
      if (link.classList.contains('is-locked')) return;
      var digits = String(link.getAttribute('data-tel') || '').replace(/\D/g, '');
      if (!digits) return;
      var hour = new Date().getHours();
      var hello = (hour >= 18 || hour < 5) ? 'Bonsoir' : 'Bonjour';
      var who = link.getAttribute('data-femme') === '1' ? 'sélectionnée' : 'sélectionné';
      var text = hello + ',\n\n'
        + 'Félicitations, votre participation au Jeu Tombola Visa a été aboutie et vous êtes ' + who + '.\n\n'
        + 'Veuillez prendre rendez-vous pour passer au bureau car vous n’avez que 48h pour passer au bureau.\n\n'
        + 'Cliquez sur ce lien pour prendre rendez-vous directement. Voilà le lien :\n'
        + 'https://paisiblefly.com/rendez-vous';
      var open = document.createElement('a');
      open.href = 'https://wa.me/' + digits + '?text=' + encodeURIComponent(text);
      open.target = '_blank';
      open.rel = 'noopener';
      document.body.appendChild(open);
      open.click();
      open.remove();
    });
    function showTombola() {
      hideWorkJob();
      closeSuiviPop();
      var side = document.querySelector('.side');
      if (side) side.classList.remove('is-msg', 'is-work', 'is-parrain');
      var inbox = document.getElementById('work-inbox');
      if (inbox) inbox.hidden = true;
      document.body.classList.remove('is-channel');
      var top = document.getElementById('dash-top');
      if (top) top.classList.add('is-off');
      if (dashHome) dashHome.classList.add('is-off');
      if (workProfil) workProfil.classList.remove('is-on');
      var hello = document.querySelector('.hello-card');
      if (hello) hello.hidden = true;
      var parrainPanel = document.getElementById('work-parrains');
      if (parrainPanel) parrainPanel.classList.remove('is-on');
      var panel = document.getElementById('work-suivi-tv');
      if (panel) panel.classList.add('is-on');
      setMenu(false);
      var box = document.getElementById('work-suivi-tv-list');
      if (box) box.innerHTML = '<p class="muted">Chargement…</p>';
      var find = document.getElementById('tv-find');
      if (find) find.value = '';
      fetch('/?ajax=suivi_tombola', { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          tvCache = (j && j.dossiers) || [];
          paintTombola(tvVisible(tvCache));
        })
        .catch(function () {
          if (box) box.innerHTML = '<p class="muted">Impossible de charger les dossiers Tombola Visa.</p>';
        });
    }
    if (suiviListBtn) suiviListBtn.addEventListener('click', openSuiviList);
    var tombolaSuiviBtn = document.getElementById('btn-suivi-tombola');
    if (tombolaSuiviBtn) tombolaSuiviBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      showTombola();
    });
    var suiviClose = document.getElementById('work-suivi-close');
    if (suiviClose) suiviClose.addEventListener('click', closeSuiviPop);
    if (suiviPop) suiviPop.addEventListener('click', function (e) {
      if (e.target === suiviPop) closeSuiviPop();
    });
    var suiviBtn = document.getElementById('btn-nav-suivi');
    if (suiviBtn) suiviBtn.addEventListener('click', function () {
      showProfil(false);
      setParrainMenu(true);
      markParrain('btn-nav-suivi');
      setMenu(false);
      var card = document.querySelector('.proj.p2');
      if (card && card.scrollIntoView) {
        setTimeout(function () { card.scrollIntoView({ behavior: 'smooth', block: 'center' }); }, 40);
      }
    });
    var reglages = document.getElementById('btn-reglages');
    if (reglages) reglages.addEventListener('click', function () {
      var side = document.querySelector('.side');
      if (side) side.classList.remove('is-msg', 'is-work', 'is-parrain');
      showProfil(true);
      setMenu(false);
    });
    var navMsg = document.getElementById('btn-nav-msg');
    var workCsrf = <?= json_encode($csrf) ?>;
    var chApp = document.getElementById('ch-app');
    var chCache = { conversations: [], messages: [], connected: false };
    var chPlatform = '';
    var chSelected = '';
    function setMsgMenu(on) {
      var side = document.querySelector('.side');
      if (side) {
        side.classList.toggle('is-msg', !!on);
        if (on) side.classList.remove('is-work', 'is-parrain');
      }
      if (on && window.matchMedia('(max-width: 900px)').matches) setMenu(true);
    }
    function setWorkMenu(on) {
      var side = document.querySelector('.side');
      if (side) {
        side.classList.toggle('is-work', !!on);
        if (on) side.classList.remove('is-msg', 'is-parrain');
      }
      if (on && window.matchMedia('(max-width: 900px)').matches) setMenu(true);
    }
    var navRdv = document.getElementById('btn-nav-rdv');
    if (navRdv) navRdv.addEventListener('click', function () {
      var side = document.querySelector('.side');
      if (side) side.classList.remove('is-msg', 'is-work', 'is-parrain');
      setMenu(false);
      if (!pfMsgBureau) {
        var ask = document.getElementById('pf-at-rdv');
        var qui = document.getElementById('pf-at-rdv-qui');
        var next = document.getElementById('pf-at-rdv-next');
        var go = document.getElementById('pf-at-rdv-go');
        if (qui) qui.value = '';
        if (next) next.hidden = true;
        if (go) go.hidden = true;
        if (ask) ask.hidden = false;
        return;
      }
      openWorkJob('rdv');
    });
    var navWork = document.getElementById('btn-nav-work');
    if (navWork) navWork.addEventListener('click', function () { setWorkMenu(true); });
    var jobBack = document.getElementById('work-job-back');
    var jobNav = document.getElementById('work-job-nav');
    var jobAutres = document.getElementById('work-job-autres');
    function setJobAutres(on) {
      if (jobNav) jobNav.classList.toggle('is-autres', !!on);
      if (jobAutres) jobAutres.hidden = !on;
    }
    if (jobBack) jobBack.addEventListener('click', function () { setJobAutres(false); setWorkMenu(false); });
    var jobAutresBack = document.getElementById('work-job-autres-back');
    if (jobAutresBack) jobAutresBack.addEventListener('click', function () { setJobAutres(false); });
    var pfMsgBureau = <?= $pfMsgBureau ? 'true' : 'false' ?>;
    function showAtMsgBlock() {
      var box = document.getElementById('pf-at-msg');
      if (box) box.hidden = false;
    }
    var pfAtRdvBox = document.getElementById('pf-at-rdv');
    var pfAtRdvQui = document.getElementById('pf-at-rdv-qui');
    var pfAtRdvNext = document.getElementById('pf-at-rdv-next');
    var pfAtRdvLabel = document.getElementById('pf-at-rdv-next-label');
    var pfAtRdvQui2 = document.getElementById('pf-at-rdv-qui2');
    var pfAtRdvEmpty = document.getElementById('pf-at-rdv-empty');
    var pfAtRdvGo = document.getElementById('pf-at-rdv-go');
    var pfAtRdvLists = null;
    function pfAtRdvShowGo() {
      if (!pfAtRdvGo || !pfAtRdvQui) return;
      var who = pfAtRdvQui.value;
      if (who === 'moi') {
        pfAtRdvGo.hidden = false;
        return;
      }
      pfAtRdvGo.hidden = !(pfAtRdvQui2 && pfAtRdvQui2.value);
    }
    function pfAtRdvFill(list, label, emptyText) {
      if (pfAtRdvLabel) pfAtRdvLabel.textContent = label;
      if (pfAtRdvQui2) {
        pfAtRdvQui2.innerHTML = '';
        var first = document.createElement('option');
        first.value = '';
        first.textContent = 'Choisir';
        pfAtRdvQui2.appendChild(first);
        (list || []).forEach(function (p) {
          var opt = document.createElement('option');
          opt.value = String(p.code || '');
          opt.textContent = String(p.code || '') + (p.nom ? ' — ' + p.nom : '');
          opt.setAttribute('data-nom', String(p.nom || ''));
          opt.setAttribute('data-email', String(p.email || ''));
          opt.setAttribute('data-tel', String(p.tel || ''));
          opt.setAttribute('data-adresse', String(p.adresse || ''));
          pfAtRdvQui2.appendChild(opt);
        });
      }
      if (pfAtRdvEmpty) {
        pfAtRdvEmpty.hidden = !!(list && list.length);
        pfAtRdvEmpty.textContent = emptyText;
      }
      if (pfAtRdvNext) pfAtRdvNext.hidden = false;
      pfAtRdvShowGo();
    }
    function pfAtRdvOpenSpace(who, code, nom, email, tel, adresse) {
      if (pfAtRdvBox) pfAtRdvBox.hidden = true;
      var frame = document.getElementById('work-job-view');
      var loadEl = document.getElementById('pf-load');
      var box = document.getElementById('work-inbox');
      if (box) box.hidden = true;
      document.body.classList.remove('is-channel');
      document.body.classList.add('is-tv');
      if (typeof useTvBg === 'function') useTvBg(false);
      setMenu(false);
      if (dashHome) dashHome.classList.add('is-off');
      if (workProfil) workProfil.classList.remove('is-on');
      var parrainPanel = document.getElementById('work-parrains');
      if (parrainPanel) parrainPanel.classList.remove('is-on');
      var suiviTv = document.getElementById('work-suivi-tv');
      if (suiviTv) suiviTv.classList.remove('is-on');
      var payPanel = document.getElementById('work-pay');
      if (payPanel) payPanel.hidden = true;
      var top = document.getElementById('dash-top');
      if (top) top.classList.add('is-off');
      var hello = document.querySelector('.hello-card');
      if (hello) hello.hidden = true;
      if (typeof setJobShare === 'function') setJobShare('');
      if (frame) {
        frame.hidden = true;
        frame.classList.remove('is-on');
      }
      if (loadEl) {
        var label = loadEl.querySelector('.pf-ld-text');
        if (label) label.textContent = 'Chargement…';
        loadEl.setAttribute('data-job', '1');
        loadEl.classList.add('is-on');
      }
      var url = 'https://paisiblefly.com/rendez-vous.php?from=iframe&embed=work&pour=' + encodeURIComponent(who || 'moi');
      url += '&work_agent=' + encodeURIComponent(<?= json_encode(pf_norm_code((string) ($user['code'] ?? ''))) ?>);
      if (code) url += '&code=' + encodeURIComponent(code);
      if (nom) url += '&nom=' + encodeURIComponent(nom);
      if (email) url += '&email=' + encodeURIComponent(email);
      if (tel) url += '&tel=' + encodeURIComponent(tel);
      if (adresse) url += '&adresse=' + encodeURIComponent(adresse);
      setTimeout(function () {
        if (loadEl) {
          loadEl.classList.remove('is-on');
          loadEl.classList.remove('is-blur');
          loadEl.removeAttribute('data-job');
        }
        if (!frame) return;
        frame.title = 'Rendez-vous';
        frame.src = url;
        frame.hidden = false;
        frame.classList.add('is-on');
      }, 5000);
    }
    if (pfAtRdvQui) pfAtRdvQui.addEventListener('change', function () {
      var who = pfAtRdvQui.value;
      if (pfAtRdvNext) pfAtRdvNext.hidden = true;
      if (pfAtRdvQui2) pfAtRdvQui2.value = '';
      if (who !== 'client' && who !== 'parrain') {
        pfAtRdvShowGo();
        return;
      }
      if (pfAtRdvGo) pfAtRdvGo.hidden = true;
      var apply = function (data) {
        var list = who === 'client' ? (data.clients || []) : (data.parrains || []);
        pfAtRdvFill(
          list,
          who === 'client' ? 'Choisissez le client' : 'Choisissez l\'agent parrainé',
          who === 'client' ? 'Aucun client enregistré depuis votre lien.' : 'Aucun agent parrainé pour le moment.'
        );
      };
      if (pfAtRdvLists) {
        apply(pfAtRdvLists);
        return;
      }
      fetch('/?ajax=rdv_personnes', { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          pfAtRdvLists = j || { clients: [], parrains: [] };
          apply(pfAtRdvLists);
        })
        .catch(function () { apply({ clients: [], parrains: [] }); });
    });
    if (pfAtRdvQui2) pfAtRdvQui2.addEventListener('change', pfAtRdvShowGo);
    function pfAtRdvOpenFrom(who, person) {
      person = person || {};
      pfAtRdvOpenSpace(who, person.code || '', person.nom || '', person.email || '', person.tel || '', person.adresse || '');
    }
    if (pfAtRdvGo) pfAtRdvGo.addEventListener('click', function () {
      var who = pfAtRdvQui ? pfAtRdvQui.value : '';
      if (who === 'moi') {
        var openMoi = function (data) {
          pfAtRdvOpenFrom('moi', (data && data.moi) || {});
        };
        if (pfAtRdvLists && pfAtRdvLists.moi) {
          openMoi(pfAtRdvLists);
          return;
        }
        fetch('/?ajax=rdv_personnes', { credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            pfAtRdvLists = j || { clients: [], parrains: [], moi: {} };
            openMoi(pfAtRdvLists);
          })
          .catch(function () { openMoi({}); });
        return;
      }
      var opt = pfAtRdvQui2 ? pfAtRdvQui2.options[pfAtRdvQui2.selectedIndex] : null;
      if (!opt || !opt.value) return;
      pfAtRdvOpenFrom(who, {
        code: opt.value,
        nom: opt.getAttribute('data-nom') || '',
        email: opt.getAttribute('data-email') || '',
        tel: opt.getAttribute('data-tel') || '',
        adresse: opt.getAttribute('data-adresse') || ''
      });
    });
    var pfAtMsgOk = document.getElementById('pf-at-msg-ok');
    if (pfAtMsgOk) pfAtMsgOk.addEventListener('click', function () {
      var box = document.getElementById('pf-at-msg');
      if (box) box.hidden = true;
    });
    if (<?= $pfMsgBlocked ? 'true' : 'false' ?>) showAtMsgBlock();
    function pfMsgJob(job) {
      return job === 'whatsapp' || job === 'tiktok' || job === 'instagram' || job === 'messenger';
    }
    function openWorkJob(job) {
      if (!pfMsgBureau && pfMsgJob(job)) {
        showAtMsgBlock();
        return;
      }
      var jobs = {
        eec: ['/canada.php', 'Entrée Express Canada', false],
        dv: ['/lottery.php', 'DV Lottery', false],
        tv: ['/tombola.php', 'Tombola Visa', false],
        whatsapp: ['/whatsapp.php', 'WhatsApp', false],
        tiktok: ['/tiktok.php', 'TikTok', false],
        instagram: ['/instagram.php', 'Instagram', false],
        messenger: ['/messanger.php', 'Messenger', false],
        rdv: [pfMsgBureau ? '/rendez-vous.php' : 'https://paisiblefly.com/rendez-vous.php?from=iframe&embed=work', 'Rendez-vous', false],
        passeport: ['https://paisiblefly.com/passeport.php?from=iframe&embed=work<?php $pfAg = is_array($user ?? null) ? strtoupper((string) ($user['code'] ?? '')) : ''; echo preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $pfAg) ? ('&agent=' . rawurlencode($pfAg)) : ''; ?>', 'Demande Passeport', false],
        visa: ['https://paisiblefly.com/reservez-voyage.php?from=iframe&embed=work<?php echo preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $pfAg) ? ('&agent=' . rawurlencode($pfAg)) : ''; ?>', 'Demande Visa', false],
        nif: ['https://paisiblefly.com/nif.php?from=iframe&embed=work<?php echo preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $pfAg) ? ('&agent=' . rawurlencode($pfAg)) : ''; ?>', 'Demande NIF', false],
        formulaire: ['https://paisiblefly.com/from-jobs.php?from=iframe&embed=work&v=6<?php echo preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $pfAg) ? ('&agent=' . rawurlencode($pfAg)) : ''; ?>', 'Formulaire', false]
      };
      var spec = jobs[job];
      var frame = document.getElementById('work-job-view');
      if (!spec || !frame) {
        hideWorkJob();
        return;
      }
      var box = document.getElementById('work-inbox');
      if (box) box.hidden = true;
      document.body.classList.remove('is-channel');
      document.body.classList.add('is-tv');
      document.body.classList.toggle('is-form', job === 'formulaire');
      useTvBg(!!spec[2]);
      setMenu(false);
      if (dashHome) dashHome.classList.add('is-off');
      if (workProfil) workProfil.classList.remove('is-on');
      var parrainPanel = document.getElementById('work-parrains');
      if (parrainPanel) parrainPanel.classList.remove('is-on');
      var suiviTv = document.getElementById('work-suivi-tv');
      if (suiviTv) suiviTv.classList.remove('is-on');
      var payPanel = document.getElementById('work-pay');
      if (payPanel) payPanel.hidden = true;
      var top = document.getElementById('dash-top');
      if (top) top.classList.add('is-off');
      var hello = document.querySelector('.hello-card');
      if (hello) hello.hidden = true;
      frame.title = spec[1];
      setJobShare(job);
      var formJob = job === 'passeport' || job === 'visa' || job === 'nif' || job === 'formulaire' || job === 'eec' || job === 'dv' || job === 'tv' || job === 'rdv' || job === 'whatsapp' || job === 'tiktok' || job === 'instagram' || job === 'messenger';
      var loadEl = document.getElementById('pf-load');
      function revealJob() {
        if (loadEl) {
          loadEl.classList.remove('is-on');
          loadEl.classList.remove('is-blur');
          loadEl.removeAttribute('data-job');
        }
        frame.hidden = false;
        frame.classList.add('is-on');
      }
      if (formJob && loadEl) {
        frame.hidden = true;
        frame.classList.remove('is-on');
        loadEl.setAttribute('data-job', '1');
        loadEl.classList.add('is-blur');
        loadEl.classList.add('is-on');
        var revealed = false;
        function once() {
          if (revealed) return;
          revealed = true;
          revealJob();
        }
        frame.onload = once;
        if (frame.getAttribute('src') !== spec[0]) frame.src = spec[0];
        else once();
        setTimeout(once, 12000);
        return;
      }
      if (frame.getAttribute('src') !== spec[0]) frame.src = spec[0];
      frame.hidden = false;
      frame.classList.add('is-on');
    }
    if (jobNav) jobNav.addEventListener('click', function (e) {
      var b = e.target && e.target.closest ? e.target.closest('.work-ch') : null;
      if (!b || !jobNav.contains(b)) return;
      var job = b.getAttribute('data-job') || '';
      if (job === 'autres') { setJobAutres(true); return; }
      jobNav.querySelectorAll('.work-ch').forEach(function (x) { x.classList.toggle('is-on', x === b); });
      openWorkJob(job);
    });
    function chEsc(s) {
      return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function chHm(raw) {
      if (!raw) return '';
      var d = new Date(raw);
      if (isNaN(d.getTime())) {
        var bit = String(raw).match(/(\d{2}):(\d{2})/);
        return bit ? bit[1] + ':' + bit[2] : '';
      }
      var h = d.getHours();
      var mi = d.getMinutes();
      return (h < 10 ? '0' : '') + h + ':' + (mi < 10 ? '0' : '') + mi;
    }
    function chClock(sec) {
      sec = Math.max(0, Math.floor(sec || 0));
      return Math.floor(sec / 60) + ':' + ((sec % 60) < 10 ? '0' : '') + (sec % 60);
    }
    function chCtaKey(url, label) {
      return String(url || '') + '|' + String(label || '').trim();
    }
    function chCtaUsed(url, label) {
      try {
        return (localStorage.getItem('pf_cta_used') || '\n').indexOf('\n' + chCtaKey(url, label) + '\n') >= 0;
      } catch (e) { return false; }
    }
    function chCtaMark(el) {
      if (!el) return;
      el.classList.add('is-used');
      var url = el.getAttribute('href') || '';
      var label = String(el.textContent || '').trim();
      try {
        var cur = localStorage.getItem('pf_cta_used') || '\n';
        var key = chCtaKey(url, label);
        if (cur.indexOf('\n' + key + '\n') < 0) localStorage.setItem('pf_cta_used', cur + key + '\n');
      } catch (e) {}
    }
    function chUnreadKeys(msgs, conv) {
      var keys = {};
      var n = conv ? (parseInt(conv.unread, 10) || 0) : 0;
      if (n <= 0) return keys;
      var incoming = [];
      (msgs || []).forEach(function (m) {
        if (String(m.direction || 'in') !== 'out') incoming.push(m);
      });
      incoming.slice(-n).forEach(function (m) { keys[chMsgKey(m)] = 1; });
      return keys;
    }
    function chIsRead(m, unreadKeys) {
      if (String(m.direction || 'in') === 'out') {
        return String(m.delivery_status || '').toLowerCase() === 'read';
      }
      return !unreadKeys[chMsgKey(m)];
    }
    function chListRead(c) {
      var id = chId(c);
      var want = chPlatform === 'whatsapp' ? String(id).replace(/\D+/g, '') : id;
      var last = null;
      (chCache.messages || []).forEach(function (m) {
        if (chPeer(m) !== want || String(m.direction || 'in') !== 'out') return;
        last = m;
      });
      if (last) return String(last.delivery_status || '').toLowerCase() === 'read';
      return (parseInt(c.unread, 10) || 0) === 0;
    }
    function chTime(raw) {
      if (!raw) return '';
      var d = new Date(raw);
      if (isNaN(d.getTime())) return String(raw).replace('T', ' ').slice(11, 16);
      return d.toLocaleString('fr-FR', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
    }
    function chPeer(m) {
      if (chPlatform === 'whatsapp') {
        var dir = String(m.direction || 'in');
        return String(dir === 'out' ? (m.to || m.wa_id || '') : (m.from || m.wa_id || '')).replace(/\D+/g, '');
      }
      return String(m.peer_id || m.from || '');
    }
    function chId(c) {
      return String(c.wa_id || c.peer_id || '');
    }
    function chPresence(conv, msgs) {
      if (conv && conv.online) return 'en ligne';
      var last = conv && conv.last_seen ? String(conv.last_seen) : '';
      (msgs || []).forEach(function (m) {
        if (String(m.direction || 'in') === 'out') return;
        var at = String(m.created_at || m.at || '');
        if (at && at > last) last = at;
      });
      if (!last && conv && conv.last_at) last = String(conv.last_at);
      var ts = last ? Date.parse(last) : NaN;
      if (!isNaN(ts) && (Date.now() - ts) <= 180000) return 'en ligne';
      return last ? chTime(last) : '';
    }
    function chBtnLabel(url) {
      var u = String(url || '').toLowerCase();
      if (u.indexOf('rendez-vous') >= 0) return 'Rendez-vous';
      if (u.indexOf('bourse') >= 0 || u.indexOf('verification-etudiant') >= 0) return 'Bourse';
      if (u.indexOf('voyage') >= 0) return 'Voyage';
      if (u.indexOf('offre') >= 0) return 'Voir l’offre';
      if (/\.pdf(\?|$)/i.test(u)) return 'Document';
      return 'Ouvrir';
    }
    function chFormatText(text) {
      var raw = String(text || '').replace(/\s*\[WA_CARDS:[^\]]*\]/g, '');
      if (!raw.trim()) return '';
      return '<span class="ch-copy">' + chEsc(raw).replace(/\*([^*\n]{1,240})\*/g, '<strong>$1</strong>').replace(/_([^_\n]{1,240})_/g, '<em>$1</em>').replace(/~([^~\n]{1,240})~/g, '<s>$1</s>') + '</span>';
    }
    function chRich(m) {
      var body = String(m.body || m.text || '');
      var buttons = Array.isArray(m.buttons) ? m.buttons.slice() : [];
      var cards = Array.isArray(m.cards) ? m.cards : [];
      var kind = String(m.media_kind || '');
      var voice = kind === 'audio' || /note vocale|\[(?:média\s+)?audio\]|\[message vocal\]/i.test(body);
      var images = [];
      var seen = {};
      function chIsImg(url) {
        return /\.(jpe?g|png|gif|webp)(\?|$)/i.test(url) || /[?&]f=[^&]+\.(jpe?g|png|gif|webp)/i.test(url);
      }
      function chAddImg(url, force) {
        url = String(url || '').trim();
        if (!url || seen[url]) return;
        if (!force && !chIsImg(url)) return;
        if (!/^https?:\/\//i.test(url) && url.charAt(0) !== '/' && url.indexOf('f=') < 0) return;
        seen[url] = true;
        images.push(url);
      }
      if (kind === 'image' || kind === 'sticker') chAddImg(m.media_url, true);
      else if (chIsImg(m.media_url) || (m.media_url && /^https?:\/\//i.test(m.media_url) && kind !== 'audio' && kind !== 'video' && kind !== 'document')) chAddImg(m.media_url, true);
      function chCleanUrl(raw) {
        return String(raw || '').replace(/[.,;:!?)]+$/, '');
      }
      body = body.replace(/https?:\/\/[^\s<>"']+/gi, function (raw) {
        var url = chCleanUrl(raw);
        if (seen[url]) return '';
        if (/\.(jpe?g|png|gif|webp)(\?|$)/i.test(url)) { chAddImg(url); return ''; }
        seen[url] = true;
        if (/\.(mp3|ogg|opus|m4a)(\?|$)/i.test(url)) return '';
        buttons.push({ label: chBtnLabel(url), url: url });
        return '';
      });
      body = body.replace(/\s*\[WA_CARDS:[^\]]*\]/g, '').replace(/^\s*\[Message vocal\]\s*/i, '').replace(/\s*\[Note vocale(?: Keyna)?\]\s*/ig, '').replace(/^\s*\[(?:média\s+)?(?:audio|image|sticker|video|document)\]\s*/i, '').replace(/\s*\[image\]\s*/ig, '');
      buttons = buttons.filter(function (b) {
        var act = String((b && b.action) || '').toLowerCase();
        var img = String((b && (b.image || b.image_url)) || '').trim();
        if (act === 'show_image') { chAddImg(img || (b && b.url), true); return false; }
        return true;
      });
      var btnIds = buttons.map(function (b) { return String((b && (b.id || b.action)) || '').toLowerCase(); }).filter(Boolean).sort();
      if (!images.length && btnIds.join(',') === 'cat_site,cat_special') {
        chAddImg('https://paisiblefly.com/menu-visa.jpeg', true);
      }
      function chMediaSrc(url) {
        var s = String(url || '');
        if (!/whatsapp_voice|channel_media/.test(s)) return s;
        var file = s.match(/[?&]f=([^&]+)/);
        if (file) return '/?ajax=channel_media&f=' + file[1];
        return s;
      }
      var audioUrl = '';
      if (voice) {
        audioUrl = chMediaSrc(m.media_url || '');
      }
      var html = '';
      if (voice) {
        var bars = '';
        var seed = audioUrl || body || 'audio';
        var n = 7;
        for (var wi = 0; wi < 28; wi++) {
          n = (n * 33 + seed.charCodeAt(wi % seed.length)) % 17;
          bars += '<i style="height:' + (6 + n) + 'px"></i>';
        }
        html += '<div class="ch-audio"><button type="button" data-audio="' + chEsc(audioUrl) + '" aria-label="Lire">▶</button>'
          + '<span class="ch-wave" data-wave><span class="ch-wave-base">' + bars + '</span><span class="ch-wave-on">' + bars + '</span></span>'
          + '<span class="ch-dur">0:00</span></div>';
      }
      var catIds = buttons.map(function (b) { return String((b && (b.id || b.action)) || '').toLowerCase(); }).filter(Boolean).sort();
      if (!images.length && catIds.length === 2 && catIds[0] === 'cat_site' && catIds[1] === 'cat_special') {
        images.push('https://paisiblefly.com/menu-visa.jpeg');
      }
      images.forEach(function (url) { html += '<img class="ch-photo" src="' + chEsc(chMediaSrc(url)) + '" alt="">'; });
      if (kind === 'video' && m.media_url) {
        html += '<video class="ch-video" src="' + chEsc(chMediaSrc(m.media_url)) + '" controls playsinline></video>';
      }
      if (kind === 'document' && m.media_url) {
        var docName = String(m.media_name || 'Document');
        html += '<a class="ch-file" href="' + chEsc(chMediaSrc(m.media_url)) + '" target="_blank" rel="noopener"><i class="fa-solid fa-file"></i> ' + chEsc(docName) + '</a>';
      }
      if (body) html += chFormatText(body);
      if (cards.length) {
        html += '<div class="ch-cards">';
        cards.forEach(function (c) {
          var rawImg = c && (c.image || c.image_url || c.photo || c.img || c.src || c.media || '');
          if (rawImg && typeof rawImg === 'object') rawImg = rawImg.link || rawImg.url || '';
          if (!rawImg && c && c.header && typeof c.header === 'object') {
            var hi = c.header.image || c.header;
            rawImg = (hi && (hi.link || hi.url)) || '';
          }
          var img = String(rawImg || '').trim();
          if (img.indexOf('//') === 0) img = 'https:' + img;
          else if (img.charAt(0) === '/') img = 'https://paisiblefly.com' + img;
          var title = String((c && c.title) || '');
          var btn = String((c && (c.button || c.label || c.title_btn)) || '');
          var curl = String((c && (c.url || c.link)) || '').trim();
          html += '<div class="ch-card">';
          if (/^https?:\/\//i.test(img)) html += '<img src="' + chEsc(img) + '" alt="">';
          if (title) html += '<b>' + chEsc(title) + '</b>';
          if (btn) {
            var used = chCtaUsed(curl, btn) ? ' is-used' : '';
            html += /^https?:\/\//i.test(curl)
              ? '<a class="ch-cta' + used + '" href="' + chEsc(curl) + '" target="_blank" rel="noopener">' + chEsc(btn) + '</a>'
              : '<button type="button" class="ch-cta' + used + '" data-reply="' + chEsc(btn) + '">' + chEsc(btn) + '</button>';
          }
          html += '</div>';
        });
        html += '</div>';
      }
      buttons.forEach(function (b) {
        var label = String((b && (b.label || b.title || b.display_text || b.text)) || '').trim();
        var url = String((b && (b.url || b.link)) || '').trim();
        if (!label && url) label = chBtnLabel(url);
        if (!label) return;
        var usedBtn = chCtaUsed(url, label) ? ' is-used' : '';
        html += /^https?:\/\//i.test(url)
          ? '<a class="ch-cta' + usedBtn + '" href="' + chEsc(url) + '" target="_blank" rel="noopener">' + chEsc(label) + '</a>'
          : '<button type="button" class="ch-cta' + usedBtn + '" data-reply="' + chEsc(label) + '">' + chEsc(label) + '</button>';
      });
      return html;
    }
    function paintThread() {
      var who = document.getElementById('ch-who');
      var sub = document.getElementById('ch-sub');
      var box = document.getElementById('ch-thread');
      var input = document.getElementById('ch-input');
      var send = document.getElementById('ch-send');
      var conv = (chCache.conversations || []).filter(function (c) { return chId(c) === chSelected; })[0];
      var title = conv ? String(conv.name || chId(conv)) : '';
      if (who) who.textContent = title || 'Sélectionnez une conversation';
      if (sub && !chSelected) { sub.textContent = ''; sub.classList.remove('is-live'); }
      if (!box) return;
      if (!chSelected) {
        box.innerHTML = '<div class="ch-empty">Sélectionnez une conversation</div>';
        if (input) { input.disabled = true; input.placeholder = 'Sélectionnez une conversation…'; }
        if (send) send.disabled = true;
        return;
      }
      var want = chPlatform === 'whatsapp' ? String(chSelected).replace(/\D+/g, '') : chSelected;
      var msgs = (chCache.messages || []).filter(function (m) { return chPeer(m) === want; });
      if (sub) {
        if (chPlatform === 'whatsapp') {
          var presence = chPresence(conv, msgs);
          sub.textContent = presence || chSelected;
          sub.classList.toggle('is-live', presence === 'en ligne');
        } else {
          sub.textContent = chPlatform + ' · ' + chSelected;
          sub.classList.remove('is-live');
        }
      }
      var stick = box.scrollHeight < 8 || (box.scrollHeight - box.scrollTop - box.clientHeight) < 90;
      var prevCount = box.querySelectorAll('.ch-bubble').length;
      var unreadKeys = chUnreadKeys(msgs, conv);
      var hadUnread = !!(conv && (parseInt(conv.unread, 10) || 0) > 0);
      if (!msgs.length) box.innerHTML = '<div class="ch-empty">Pas encore de messages</div>';
      else {
        box.innerHTML = msgs.map(function (m) {
          var dir = String(m.direction || 'in') === 'out' ? 'out' : 'in';
          var inner = chRich(m);
          if (!inner) return '';
          var meta = '<span class="ch-meta"><time>' + chEsc(chHm(m.created_at || m.at || '')) + '</time>'
            + '<i class="fa-solid fa-check-double ch-ticks' + (chIsRead(m, unreadKeys) ? ' is-read' : '') + '" aria-hidden="true"></i></span>';
          return '<div class="ch-bubble ' + dir + (inner.indexOf('ch-cards') >= 0 ? ' has-cards' : '') + (inner.indexOf('ch-photo') >= 0 ? ' has-photo' : '') + '">' + inner + meta + '</div>';
        }).join('');
        if (chThread && chThread._armAudio) chThread._armAudio(box);
        if (stick) box.scrollTop = box.scrollHeight;
        if (hadUnread) {
          conv.unread = 0;
          var readNow = Date.now();
          if (!conv._readAt || readNow - conv._readAt > 2000) {
            conv._readAt = readNow;
            var fdRead = new FormData();
            fdRead.append('ajax', 'channel_read');
            fdRead.append('csrf', workCsrf);
            fdRead.append('platform', chPlatform);
            fdRead.append('peer', chSelected);
            fetch('/', { method: 'POST', body: fdRead, credentials: 'same-origin' }).then(function () {
              loadChannels();
              paintThread();
            });
          }
        }
      }
      var jump = document.getElementById('ch-jump');
      if (jump) jump.hidden = stick || msgs.length <= prevCount;
      var canSend = !!chSelected && chPlatform !== 'tiktok' && (chPlatform === 'whatsapp' || !!chCache.connected);
      if (input) {
        input.disabled = !canSend;
        input.placeholder = canSend ? 'Écrire un message…' : (chPlatform === 'tiktok' ? 'Réponse TikTok bientôt' : 'Sélectionnez une conversation…');
      }
      if (send) send.disabled = !canSend;
    }
    var chThread = document.getElementById('ch-thread');
    if (chThread && !chThread._audio) {
      chThread._audio = true;
      var current = null;
      function paintAudio(btn, audio) {
        var box = btn.parentNode;
        var dur = box ? box.querySelector('.ch-dur') : null;
        var on = box ? box.querySelector('.ch-wave-on') : null;
        var total = audio && isFinite(audio.duration) ? audio.duration : 0;
        var now = audio ? audio.currentTime : 0;
        if (dur) dur.textContent = chClock(audio && !audio.paused ? now : (total || now));
        if (on && total) on.style.width = Math.min(100, (now / total) * 100) + '%';
        btn.textContent = audio && !audio.paused ? '❚❚' : '▶';
      }
      chThread.addEventListener('click', function (e) {
        var cta = e.target.closest ? e.target.closest('.ch-cta') : null;
        if (cta) {
          chCtaMark(cta);
          var reply = cta.getAttribute('data-reply') || '';
          if (reply && cta.tagName !== 'A') {
            e.preventDefault();
            var input = document.getElementById('ch-input');
            if (input && !input.disabled) {
              input.value = reply;
              if (chCompose) chCompose.dispatchEvent(new Event('submit', { cancelable: true }));
            }
          }
          return;
        }
        var wave = e.target.closest ? e.target.closest('[data-wave]') : null;
        var btn = e.target.closest ? e.target.closest('[data-audio]') : null;
        if (wave && !btn) btn = wave.parentNode.querySelector('[data-audio]');
        if (!btn) return;
        var url = btn.getAttribute('data-audio') || '';
        if (!url) return;
        if (wave && btn._audio && btn._audio.duration) {
          var rect = wave.getBoundingClientRect();
          var ratio = rect.width ? (e.clientX - rect.left) / rect.width : 0;
          btn._audio.currentTime = Math.max(0, Math.min(btn._audio.duration, ratio * btn._audio.duration));
        }
        if (current && current !== btn._audio) {
          current.pause();
          if (current._btn) paintAudio(current._btn, current);
        }
        var audio = btn._audio;
        if (!audio) {
          audio = new Audio(url);
          btn._audio = audio;
          audio._btn = btn;
          audio.addEventListener('loadedmetadata', function () { paintAudio(btn, audio); });
          audio.addEventListener('timeupdate', function () { paintAudio(btn, audio); });
          audio.addEventListener('ended', function () { audio.currentTime = 0; paintAudio(btn, audio); });
        }
        if (audio.paused) { audio.play(); current = audio; }
        else { audio.pause(); }
        paintAudio(btn, audio);
      });
      function armOne(btn) {
        var url = btn.getAttribute('data-audio') || '';
        if (!url || btn._audio) return;
        var audio = new Audio();
        audio.preload = 'metadata';
        btn._audio = audio;
        audio._btn = btn;
        audio.addEventListener('loadedmetadata', function () { paintAudio(btn, audio); });
        audio.addEventListener('timeupdate', function () { paintAudio(btn, audio); });
        audio.addEventListener('ended', function () { audio.currentTime = 0; paintAudio(btn, audio); });
        audio.src = url;
      }
      chThread._armAudio = function (root) {
        if (!root) return;
        root.querySelectorAll('[data-audio]').forEach(armOne);
      };
    }
    var chRev = 0;
    function chMsgKey(m) {
      var id = String((m && m.id) || '');
      if (id) return id;
      return String((m && (m.created_at || m.at)) || '') + '|' + String((m && (m.body || m.text)) || '') + '|' + String((m && m.direction) || '');
    }
    function chCacheKey() { return 'pf_ch_list_' + (chPlatform || ''); }
    function showCachedList() {
      if (!chPlatform) return;
      try {
        var raw = localStorage.getItem(chCacheKey());
        var saved = raw ? JSON.parse(raw) : null;
        if (!saved || !saved.conversations || !saved.conversations.length) return;
        chCache.conversations = saved.conversations;
        if (!chCache.messages) chCache.messages = [];
        paintChList();
      } catch (e) {}
    }
    function rememberList() {
      if (!chPlatform) return;
      try {
        localStorage.setItem(chCacheKey(), JSON.stringify({ conversations: (chCache.conversations || []).slice(0, 50) }));
      } catch (e) {}
    }
    function chLatestAt() {
      var max = '';
      (chCache.messages || []).forEach(function (m) {
        var at = String(m.created_at || m.at || '');
        if (at > max) max = at;
      });
      return max;
    }
    function mergeInbox(j) {
      var convs = chCache.conversations || [];
      var byId = {};
      convs.forEach(function (c, i) { byId[chId(c)] = i; });
      (j.conversations || []).forEach(function (c) {
        var id = chId(c);
        if (!id) return;
        if (byId[id] == null) convs.push(c);
        else {
          var prev = convs[byId[id]];
          prev.last_body = c.last_body || prev.last_body;
          prev.last_at = c.last_at || prev.last_at;
          prev.unread = c.unread;
          if (c.name) prev.name = c.name;
          if (c.last_seen) prev.last_seen = c.last_seen;
          prev.online = !!c.online;
        }
      });
      chCache.conversations = convs;
      var seen = {};
      (chCache.messages || []).forEach(function (m) { seen[chMsgKey(m)] = 1; });
      (j.messages || []).forEach(function (m) {
        var key = chMsgKey(m);
        if (seen[key]) {
          if (m.delivery_status) {
            (chCache.messages || []).forEach(function (prev) {
              if (chMsgKey(prev) === key) prev.delivery_status = m.delivery_status;
            });
          }
          return;
        }
        seen[key] = 1;
        chCache.messages.push(m);
      });
      (j.statuses || []).forEach(function (st) {
        var id = String(st.id || '');
        if (!id) return;
        (chCache.messages || []).forEach(function (prev) {
          if (String(prev.id || '') === id) prev.delivery_status = st.delivery_status || prev.delivery_status;
        });
      });
      if ((chCache.messages || []).length > 400) chCache.messages = chCache.messages.slice(-400);
      rememberList();
      paintChList();
    }
    function pollChannel() {
      if (!chPlatform || document.hidden) return;
      var fd = new FormData();
      fd.append('ajax', 'channel_ping');
      fd.append('csrf', workCsrf);
      fd.append('platform', chPlatform);
      fd.append('rev', String(chRev || 0));
      fd.append('since', chLatestAt());
      fetch('/', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j || !j.success) return;
          if (j.rev) chRev = j.rev;
          if (j.unchanged) return;
          mergeInbox(j);
        })
        .catch(function () {});
    }
    function paintChList() {
      var list = document.getElementById('ch-list');
      if (!list) return;
      var q = String((document.getElementById('ch-search') || {}).value || '').toLowerCase();
      var convs = chCache.conversations || [];
      if (q) convs = convs.filter(function (c) {
        return (String(c.name || '') + ' ' + chId(c) + ' ' + String(c.last_body || '')).toLowerCase().indexOf(q) !== -1;
      });
      if (!convs.length) {
        list.innerHTML = '<div class="ch-empty">' + (chCache.hint ? chEsc(chCache.hint) : 'Aucun message pour l’instant.') + '</div>';
        paintThread();
        return;
      }
      convs = convs.slice().sort(function (a, b) {
        return String(b.last_at || '').localeCompare(String(a.last_at || ''));
      });
      list.innerHTML = convs.map(function (c) {
        var id = chId(c);
        var name = String(c.name || id || 'Contact');
        var ini = name.replace(/[^A-Za-zÀ-ÿ0-9]/g, ' ').trim().split(/\s+/).slice(0, 2).map(function (p) { return p.charAt(0).toUpperCase(); }).join('') || '•';
        var unread = parseInt(c.unread, 10) || 0;
        var ticksOn = chListRead(c);
        return '<button type="button" class="ch-item' + (id === chSelected ? ' is-on' : '') + '" data-peer="' + chEsc(id) + '">'
          + '<span class="av">' + chEsc(ini) + '</span><span class="meta">'
          + '<span class="ch-line"><span class="n">' + chEsc(name) + '</span><span class="t">' + chEsc(chHm(c.last_at || '')) + ' <i class="fa-solid fa-check-double ch-ticks' + (ticksOn ? ' is-read' : '') + '"></i></span></span>'
          + '<span class="ch-subline"><span class="p">' + chEsc(c.last_body || '') + '</span>'
          + (unread > 0 ? '<span class="badge">' + (unread > 99 ? '99+' : unread) + '</span>' : '')
          + '</span></span></button>';
      }).join('');
      paintThread();
    }
    function loadChannel(force) {
      if (!chPlatform) return;
      var fd = new FormData();
      fd.append('ajax', 'channel_inbox');
      fd.append('platform', chPlatform);
      if (force) fd.append('force', '1');
      var list = document.getElementById('ch-list');
      if (list && !(chCache.conversations || []).length) list.innerHTML = '<div class="ch-empty">Chargement des messages…</div>';
      fetch('/', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          chCache = j || { conversations: [], messages: [] };
          if (!chCache.conversations) chCache.conversations = [];
          if (!chCache.messages) chCache.messages = [];
          if (!chCache.conversations.length && chCache.messages.length) {
            var built = {};
            chCache.messages.forEach(function (m) {
              var id = chPeer(m);
              if (!id) return;
              var prev = built[id];
              var at = String(m.created_at || m.at || '');
              if (!prev || at >= String(prev.last_at || '')) {
                built[id] = {
                  wa_id: id,
                  peer_id: id,
                  name: String(m.name || (prev && prev.name) || id),
                  last_body: String(m.body || m.text || ''),
                  last_at: at,
                  unread: prev ? prev.unread : 0
                };
              }
            });
            chCache.conversations = Object.keys(built).map(function (k) { return built[k]; });
          }
          paintChList();
          rememberList();
          loadChannels();
        })
        .catch(function () {
          if (list) list.innerHTML = '<div class="ch-empty">Chargement impossible.</div>';
        });
    }
    function openChannel(key) {
      if (!pfMsgBureau && pfMsgJob(key)) {
        showAtMsgBlock();
        return;
      }
      hideWorkJob();
      chPlatform = key;
      chSelected = '';
      chCache = { conversations: [], messages: [], connected: false };
      showCachedList();
      document.querySelectorAll('#work-msg-nav .work-ch').forEach(function (b) {
        b.classList.toggle('is-on', b.getAttribute('data-channel') === key);
      });
      var names = { whatsapp: 'WhatsApp', tiktok: 'TikTok', instagram: 'Instagram', messenger: 'Messenger' };
      var title = document.getElementById('ch-title');
      if (title) title.textContent = names[key] || 'Messages';
      if (chApp) {
        chApp.className = 'ch-app is-' + key;
        chApp.classList.remove('is-thread');
      }
      showProfil(false);
      if (dashHome) dashHome.classList.add('is-off');
      var top = document.getElementById('dash-top');
      if (top) top.classList.add('is-off');
      var search = document.getElementById('ch-search');
      if (search) {
        search.value = '';
        setTimeout(clearAgentAutofill, 200);
      }
      var box = document.getElementById('work-inbox');
      if (box) box.hidden = false;
      document.body.classList.add('is-channel');
      if (window.matchMedia('(max-width: 900px)').matches) setMenu(false);
      loadChannel(true);
    }
    if (navMsg) navMsg.addEventListener('click', function () { setMsgMenu(true); });
    var msgBack = document.getElementById('work-msg-back');
    if (msgBack) msgBack.addEventListener('click', function () {
      setMsgMenu(false);
      showProfil(false);
    });
    var msgNav = document.getElementById('work-msg-nav');
    if (msgNav) msgNav.addEventListener('click', function (e) {
      var b = e.target && e.target.closest ? e.target.closest('.work-ch') : null;
      if (!b || !msgNav.contains(b)) return;
      if (!pfMsgBureau) {
        showAtMsgBlock();
        return;
      }
      msgNav.querySelectorAll('.work-ch').forEach(function (x) { x.classList.toggle('is-on', x === b); });
      openWorkJob(b.getAttribute('data-channel') || '');
    });
    var chList = document.getElementById('ch-list');
    if (chList) chList.addEventListener('click', function (e) {
      var b = e.target && e.target.closest ? e.target.closest('.ch-item') : null;
      if (!b) return;
      chSelected = b.getAttribute('data-peer') || '';
      if (chApp) chApp.classList.add('is-thread');
      var conv = (chCache.conversations || []).filter(function (c) { return chId(c) === chSelected; })[0];
      if (conv && (parseInt(conv.unread, 10) || 0) > 0) {
        var wasUnread = parseInt(conv.unread, 10) || 0;
        conv.unread = 0;
        appBadgeCount = Math.max(0, (appBadgeCount || 0) - wasUnread);
        try {
          if (navigator.setAppBadge) {
            if (appBadgeCount > 0) navigator.setAppBadge(appBadgeCount);
            else if (navigator.clearAppBadge) navigator.clearAppBadge();
          }
        } catch (errBadge) {}
        var fd = new FormData();
        fd.append('ajax', 'channel_read');
        fd.append('csrf', workCsrf);
        fd.append('platform', chPlatform);
        fd.append('peer', chSelected);
        fetch('/', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function () { loadChannels(); });
      }
      paintChList();
    });
    var chSearch = document.getElementById('ch-search');
    function clearAgentAutofill() {
      if (!chSearch) return;
      if (/^(AT|AB)-\d{3}-\d{3}$/i.test(String(chSearch.value || '').trim())) {
        chSearch.value = '';
        paintChList();
      }
    }
    if (chSearch) {
      chSearch.addEventListener('focus', function () { chSearch.removeAttribute('readonly'); });
      chSearch.addEventListener('input', function () { clearAgentAutofill(); paintChList(); });
      clearAgentAutofill();
      setTimeout(clearAgentAutofill, 400);
      setTimeout(clearAgentAutofill, 1200);
    }
    var chRefresh = document.getElementById('ch-refresh');
    if (chRefresh) chRefresh.addEventListener('click', function () { loadChannel(true); });
    var chJump = document.getElementById('ch-jump');
    if (chJump) chJump.addEventListener('click', function () {
      var box = document.getElementById('ch-thread');
      if (box) box.scrollTop = box.scrollHeight;
      chJump.hidden = true;
    });
    var chThreadBack = document.getElementById('ch-thread-back');
    if (chThreadBack) chThreadBack.addEventListener('click', function () {
      chSelected = '';
      if (chApp) chApp.classList.remove('is-thread');
      paintChList();
    });
    var chCompose = document.getElementById('ch-compose');
    if (chCompose) chCompose.addEventListener('submit', function (e) {
      e.preventDefault();
      var input = document.getElementById('ch-input');
      var text = input ? String(input.value || '').trim() : '';
      var note = document.getElementById('ch-note');
      if (!text || !chSelected) return;
      var fd = new FormData();
      fd.append('ajax', 'channel_send');
      fd.append('csrf', workCsrf);
      fd.append('platform', chPlatform);
      fd.append('peer', chSelected);
      fd.append('text', text);
      try { fd.append('text_b64', btoa(unescape(encodeURIComponent(text)))); } catch (err) {}
      fetch('/', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (note) { note.hidden = false; note.textContent = (j && j.success) ? 'Envoyé.' : ((j && j.message) || 'Envoi impossible.'); }
          if (j && j.success && input) { input.value = ''; loadChannel(true); }
        })
        .catch(function () { if (note) { note.hidden = false; note.textContent = 'Erreur réseau.'; } });
    });
    function paintChannels(counts, total) {
      counts = counts || {};
      var sum = 0;
      ['whatsapp', 'messenger', 'tiktok', 'instagram'].forEach(function (key) {
        var el = document.getElementById('work-msg-' + key);
        var n = Number(counts[key] || 0);
        sum += n;
        if (!el) return;
        if (n > 0) {
          el.hidden = false;
          el.textContent = n > 99 ? '99+' : String(n);
        } else {
          el.hidden = true;
          el.textContent = '0';
        }
      });
      var all = document.getElementById('work-msg-total');
      var shown = Number(total);
      if (!shown) shown = sum;
      if (all) {
        if (shown > 0) {
          all.hidden = false;
          all.textContent = shown > 99 ? '99+' : String(shown);
        } else {
          all.hidden = true;
          all.textContent = '0';
        }
      }
      appBadgeCount = shown > 0 ? shown : 0;
      try {
        if (navigator.setAppBadge) {
          if (appBadgeCount > 0) navigator.setAppBadge(appBadgeCount);
          else if (navigator.clearAppBadge) navigator.clearAppBadge();
        }
      } catch (e) {}
      var dot = document.getElementById('app-tab-msg');
      if (dot) {
        if (shown > 0) {
          dot.hidden = false;
          dot.textContent = shown > 99 ? '99+' : String(shown);
        } else {
          dot.hidden = true;
          dot.textContent = '0';
        }
      }
    }
    function pingLatest(items) {
      items = items || [];
      var seen = {};
      var raw = '';
      try { raw = localStorage.getItem('pf_work_chan_seen') || ''; } catch (e) {}
      var first = raw === '';
      if (raw) { try { seen = JSON.parse(raw) || {}; } catch (e) { seen = {}; } }
      var news = [];
      items.forEach(function (it) {
        if (!it || !it.id || seen[it.id]) return;
        seen[it.id] = 1;
        news.push(it);
      });
      try { localStorage.setItem('pf_work_chan_seen', JSON.stringify(seen)); } catch (e) {}
      if (first || !news.length) return;
      news = news.filter(function (it) {
        var at = Date.parse(it.at || '');
        return isNaN(at) || (Date.now() - at) < 120000;
      });
      if (!news.length) return;
      playChime();
    }
    function loadChannels() {
      return fetch('/?ajax=channels', { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) { paintChannels(j && j.channels, j && j.total); pingLatest(j && j.latest); })
        .catch(function () { paintChannels({}); });
    }
    function paintRdvCount(n) {
      var el = document.getElementById('work-rdv-count');
      if (!el) return;
      n = Number(n) || 0;
      if (n > 0) {
        el.hidden = false;
        el.textContent = n > 99 ? '99+' : String(n);
      } else {
        el.hidden = true;
        el.textContent = '0';
      }
    }
    function payEase(t) {
      return 1 - Math.pow(1 - t, 3);
    }
    function payFormatCount(n, el) {
      var dec = parseInt(el.getAttribute('data-pay-dec') || '0', 10) || 0;
      var pad = parseInt(el.getAttribute('data-pay-pad') || '0', 10) || 0;
      var suffix = el.getAttribute('data-pay-suffix') || '';
      var comma = el.getAttribute('data-pay-comma') === '1';
      var space = el.getAttribute('data-pay-space') === '1';
      var num = dec ? n.toFixed(dec) : String(Math.round(n));
      if (pad) {
        var bits = num.split('.');
        while (bits[0].length < pad) bits[0] = '0' + bits[0];
        num = bits.join('.');
      }
      if (space) {
        var cut = num.indexOf('.');
        var whole = cut === -1 ? num : num.slice(0, cut);
        var rest = cut === -1 ? '' : num.slice(cut);
        whole = whole.replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
        num = whole + rest;
      }
      if (comma) num = num.replace('.', ',');
      return num + suffix;
    }
    function payCountOne(el) {
      if (!el) return;
      var token = (parseInt(el.getAttribute('data-pay-run') || '0', 10) || 0) + 1;
      el.setAttribute('data-pay-run', String(token));
      var target = parseFloat(el.getAttribute('data-pay-count') || '0');
      if (!isFinite(target)) target = 0;
      if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        el.textContent = payFormatCount(target, el);
        return;
      }
      var start = performance.now();
      function frame(now) {
        if (el.getAttribute('data-pay-run') !== String(token)) return;
        var t = Math.min(1, (now - start) / 800);
        el.textContent = payFormatCount(target * payEase(t), el);
        if (t < 1) requestAnimationFrame(frame);
      }
      requestAnimationFrame(frame);
    }
    function playPayMotion() {
      var board = document.querySelector('#work-pay .pay-board');
      if (!board) return;
      var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      board.classList.remove('is-live');
      board.querySelectorAll('.pay-rise').forEach(function (el) {
        el.classList.remove('is-in');
      });
      void board.offsetWidth;
      board.classList.add('is-live');
      var run = (board._payRun || 0) + 1;
      board._payRun = run;
      board.querySelectorAll('.pay-rise').forEach(function (el) {
        if (reduce) {
          el.classList.add('is-in');
          return;
        }
        el.addEventListener('animationend', function done(ev) {
          if (ev.target !== el || ev.animationName !== 'pay-rise') return;
          el.classList.add('is-in');
          el.removeEventListener('animationend', done);
        });
      });
      if (!reduce) {
        window.setTimeout(function () {
          if (board._payRun !== run) return;
          board.querySelectorAll('.pay-rise').forEach(function (el) { el.classList.add('is-in'); });
        }, 1300);
      }
      board.querySelectorAll('[data-pay-count]').forEach(payCountOne);
    }
    var payMonths = ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];
    var payWeek = ['Lu', 'Ma', 'Me', 'Je', 'Ve', 'Sa', 'Di'];
    var paySessions = {};
    var payView = null;
    function payDim(year, month) {
      return new Date(year, month, 0).getDate();
    }
    function payToday() {
      var now = new Date();
      return { year: now.getFullYear(), month: now.getMonth() + 1, day: now.getDate() };
    }
    function payLastDay(year, month) {
      var dim = payDim(year, month);
      var today = payToday();
      if (year > today.year || (year === today.year && month > today.month)) return 0;
      if (year === today.year && month === today.month) return Math.min(dim, today.day);
      return dim;
    }
    function payFuture(year, month) {
      var today = payToday();
      return year > today.year || (year === today.year && month > today.month);
    }
    function payWindow(year, month, day) {
      var last = payLastDay(year, month);
      if (last < 1) last = 1;
      if (day < 1) day = 1;
      if (day > last) day = last;
      var maxStart = Math.max(1, last - 4);
      var start = day - 2;
      if (day === last) start = maxStart;
      if (start < 1) start = 1;
      if (start > maxStart) start = maxStart;
      return { start: start, focus: day };
    }
    function payEnsure() {
      if (payView) return;
      var now = new Date();
      var year = now.getFullYear();
      var month = now.getMonth() + 1;
      var win = payWindow(year, month, now.getDate());
      payView = { year: year, month: month, start: win.start, focus: win.focus, levels: [], money: [] };
    }
    function payLevelY(level) {
      if (level >= 100) return 36;
      if (level >= 80) return 72;
      if (level >= 30) return 112;
      return 152;
    }
    function payVisibleDays() {
      payEnsure();
      var last = payLastDay(payView.year, payView.month);
      if (last < 1) last = 1;
      var maxStart = Math.max(1, last - 4);
      if (payView.start < 1) payView.start = 1;
      if (payView.start > maxStart) payView.start = maxStart;
      if (payView.focus < 1) payView.focus = 1;
      if (payView.focus > last) payView.focus = last;
      if (payView.focus < payView.start) payView.focus = payView.start;
      if (payView.focus > payView.start + 4) payView.focus = Math.min(last, payView.start + 4);
      var days = [];
      for (var d = payView.start; d <= last && days.length < 5; d++) days.push(d);
      return days;
    }
    function paintPayChart() {
      payEnsure();
      var label = document.getElementById('pay-month-label');
      if (label) label.textContent = payMonths[payView.month - 1] || '';
      var days = payVisibleDays();
      var list = document.getElementById('pay-day-list');
      var prev = document.getElementById('pay-day-prev');
      var next = document.getElementById('pay-day-next');
      var last = payLastDay(payView.year, payView.month);
      if (prev) prev.disabled = payView.start <= 1;
      if (next) next.disabled = payView.start + 4 >= last;
      if (list) {
        list.innerHTML = days.map(function (d) {
          var on = d === payView.focus ? ' is-on' : '';
          var text = d < 10 ? '0' + d : String(d);
          return '<button type="button" class="' + on.trim() + '" data-pay-day="' + d + '">' + text + '</button>';
        }).join('');
        list.querySelectorAll('[data-pay-day]').forEach(function (btn) {
          btn.addEventListener('click', function () {
            payView.focus = parseInt(btn.getAttribute('data-pay-day'), 10) || 1;
            btn.classList.add('is-press');
            paintPayChart();
          });
        });
      }
      var plot = document.getElementById('pay-plot');
      if (!plot) return;
      function paySeries(source) {
        return days.map(function (d, i) {
          var level = Number(source[d - 1]) || 0;
          var x = days.length === 1 ? 190 : 72 + (244 * i / (days.length - 1));
          return { x: Math.round(x), y: payLevelY(level), on: d === payView.focus, i: i, level: level };
        });
      }
      function payCurve(pts) {
        if (!pts.length) return '';
        var d = 'M' + pts[0].x + ' ' + pts[0].y;
        for (var p = 0; p < pts.length - 1; p++) {
          var a = pts[p], b = pts[p + 1], c = (b.x - a.x) / 2;
          d += ' C' + (a.x + c) + ' ' + a.y + ' ' + (b.x - c) + ' ' + b.y + ' ' + b.x + ' ' + b.y;
        }
        return d;
      }
      var pts = paySeries(payView.levels || []);
      var cash = paySeries(payView.money || []).map(function (pt, i) {
        var other = pts[i];
        var moneyLevel = Number((payView.money || [])[days[i] - 1]) || 0;
        if (moneyLevel <= 0) {
          if (other && Math.abs(other.y - pt.y) < 8) {
            return { x: pt.x, y: pt.y - 4, on: pt.on, i: pt.i, level: pt.level };
          }
          return pt;
        }
        if (other && Math.abs(other.y - pt.y) < 14) {
          return { x: pt.x, y: Math.max(18, pt.y - 14), on: pt.on, i: pt.i, level: pt.level };
        }
        return pt;
      });
      var line = payCurve(pts);
      var money = payCurve(cash);
      var base = payLevelY(0);
      var area = pts.length ? line + ' L' + pts[pts.length - 1].x + ' ' + base + ' L' + pts[0].x + ' ' + base + ' Z' : '';
      function payBadge(x, y, text, fill) {
        var w = Math.max(28, text.length * 7 + 12);
        if (y < 12) y = 12;
        if (y > base - 4) y = base - 8;
        if (x < 66) x = 66;
        if (x > 316) x = 316;
        return '<g><rect x="' + (x - w / 2) + '" y="' + (y - 8) + '" width="' + w + '" height="16" rx="8" fill="' + fill + '"/><text x="' + x + '" y="' + (y + 3.4) + '" text-anchor="middle" fill="#fff" font-size="9" font-weight="800">' + text + '</text></g>';
      }
      var greenPos = cash.map(function (pt) {
        return { x: pt.x, y: pt.y - 16 < 12 ? pt.y + 16 : pt.y - 16 };
      });
      var nodes = pts.map(function (pt, i) {
        var dot = '<circle cx="' + pt.x + '" cy="' + pt.y + '" r="5" fill="#fff" stroke="#2f6bff" stroke-width="2.5"/>';
        var cashPt = cash[i];
        if (cashPt && pt.level === 0 && cashPt.level === 0) {
          return '<g class="pay-node" style="--node-d:' + (pt.i * 70) + 'ms">' + dot + '</g>';
        }
        var above = { x: pt.x, y: pt.y - 16 };
        var green = greenPos[i];
        var close = green && Math.abs(above.y - green.y) < 20 && Math.abs(pt.x - cashPt.x) < 10;
        var pos = close ? { x: pt.x + 36, y: pt.y } : above;
        return '<g class="pay-node" style="--node-d:' + (pt.i * 70) + 'ms">' + dot + payBadge(pos.x, pos.y, pt.level + '%', '#2563eb') + '</g>';
      }).join('');
      var dollars = cash.map(function (pt, i) {
        var pos = greenPos[i];
        return '<g class="pay-money-node" style="--node-d:' + (pt.i * 70 + 80) + 'ms"><circle cx="' + pt.x + '" cy="' + pt.y + '" r="5.5" fill="#fff" stroke="#16a34a" stroke-width="2.5"/>' + payBadge(pos.x, pos.y, pt.level + '%', '#16a34a') + '</g>';
      }).join('');
      plot.innerHTML = (area ? '<path class="pay-area" d="' + area + '" fill="url(#pay-fill-grad)"/>' : '')
        + (money ? '<path class="pay-money" pathLength="1" stroke-dasharray="1" d="' + money + '" fill="none" stroke="#fff" stroke-width="6" stroke-linecap="round"/>' : '')
        + (money ? '<path class="pay-money" pathLength="1" stroke-dasharray="1" d="' + money + '" fill="none" stroke="#16a34a" stroke-width="3" stroke-linecap="round"/>' : '')
        + (line ? '<path class="pay-line" pathLength="1" stroke-dasharray="1" d="' + line + '" fill="none" stroke="url(#pay-line-grad)" stroke-width="3" stroke-linecap="round"/>' : '')
        + nodes
        + dollars;
    }
    function paintPayCal() {
      payEnsure();
      var cal = document.getElementById('pay-cal');
      if (!cal) return;
      var dim = payDim(payView.year, payView.month);
      var last = payLastDay(payView.year, payView.month);
      var pad = (new Date(payView.year, payView.month - 1, 1).getDay() + 6) % 7;
      var cells = payWeek.map(function (w) { return '<span>' + w + '</span>'; }).join('');
      for (var i = 0; i < pad; i++) cells += '<span></span>';
      for (var d = 1; d <= dim; d++) {
        var off = d > last ? ' disabled' : '';
        var on = d === payView.focus ? ' class="is-on"' : '';
        cells += '<button type="button" data-cal-day="' + d + '"' + on + off + '>' + d + '</button>';
      }
      var nextMonth = payView.month + 1;
      var nextYear = payView.year;
      if (nextMonth > 12) { nextMonth = 1; nextYear += 1; }
      var nextOff = payFuture(nextYear, nextMonth) ? ' disabled' : '';
      cal.innerHTML = '<div class="pay-cal-head"><button type="button" data-cal-dir="-1" aria-label="Mois précédent"><i class="fa-solid fa-chevron-left"></i></button><b>'
        + payMonths[payView.month - 1] + ' ' + payView.year
        + '</b><button type="button" data-cal-dir="1" aria-label="Mois suivant"' + nextOff + '><i class="fa-solid fa-chevron-right"></i></button></div><div class="pay-cal-grid">'
        + cells + '</div>';
    }
    function payShiftMonth(dir) {
      payEnsure();
      var month = payView.month + dir;
      var year = payView.year;
      if (month < 1) { month = 12; year -= 1; }
      if (month > 12) { month = 1; year += 1; }
      if (payFuture(year, month)) return;
      payView.year = year;
      payView.month = month;
      var today = new Date();
      var win = (year === today.getFullYear() && month === today.getMonth() + 1)
        ? payWindow(year, month, today.getDate())
        : { start: 1, focus: 1 };
      payView.start = win.start;
      payView.focus = win.focus;
      var cachedMonth = paySessions[year + '-' + month];
      payView.levels = cachedMonth && cachedMonth.levels ? cachedMonth.levels : [];
      payView.money = cachedMonth && cachedMonth.money ? cachedMonth.money : [];
      paintPayChart();
      paintPayCal();
      loadPaySessions();
    }
    function loadPaySessions() {
      payEnsure();
      var year = payView.year;
      var month = payView.month;
      var key = year + '-' + month;
      if (paySessions[key]) {
        payView.levels = paySessions[key].levels || [];
        payView.money = paySessions[key].money || [];
        paintPayChart();
        return;
      }
      return fetch('/?ajax=sessions&year=' + year + '&month=' + month, { credentials: 'same-origin', cache: 'no-store' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          var levels = j && Array.isArray(j.levels) ? j.levels.map(function (n) { return Number(n) || 0; }) : [];
          var money = j && Array.isArray(j.money) ? j.money.map(function (n) { return Number(n) || 0; }) : [];
          paySessions[key] = { levels: levels, money: money };
          if (payView.year + '-' + payView.month === key) {
            payView.levels = levels;
            payView.money = money;
            paintPayChart();
          }
        })
        .catch(function () {});
    }
    function closePayCal() {
      var cal = document.getElementById('pay-cal');
      var month = document.getElementById('pay-month');
      var card = document.getElementById('pay-chart-card');
      if (cal) cal.hidden = true;
      if (month) month.setAttribute('aria-expanded', 'false');
      if (card) card.classList.remove('is-cal-open');
    }
    function bindPayDays() {
      var box = document.getElementById('pay-days');
      if (!box || box.getAttribute('data-bound') === '1') return;
      box.setAttribute('data-bound', '1');
      payEnsure();
      paintPayChart();
      var prev = document.getElementById('pay-day-prev');
      var next = document.getElementById('pay-day-next');
      if (prev) prev.addEventListener('click', function () {
        payView.start -= 1;
        paintPayChart();
      });
      if (next) next.addEventListener('click', function () {
        var last = payLastDay(payView.year, payView.month);
        if (payView.start + 4 >= last) return;
        payView.start += 1;
        paintPayChart();
      });
      var monthBtn = document.getElementById('pay-month');
      var cal = document.getElementById('pay-cal');
      if (monthBtn) monthBtn.addEventListener('click', function () {
        var open = cal && cal.hidden;
        if (!open) { closePayCal(); return; }
        paintPayCal();
        cal.hidden = false;
        monthBtn.setAttribute('aria-expanded', 'true');
        var card = document.getElementById('pay-chart-card');
        if (card) card.classList.add('is-cal-open');
      });
      if (cal) cal.addEventListener('click', function (ev) {
        var dirBtn = ev.target.closest('[data-cal-dir]');
        if (dirBtn) {
          payShiftMonth(parseInt(dirBtn.getAttribute('data-cal-dir'), 10) || 1);
          return;
        }
        var dayBtn = ev.target.closest('[data-cal-day]');
        if (!dayBtn || dayBtn.disabled) return;
        var day = parseInt(dayBtn.getAttribute('data-cal-day'), 10) || 1;
        var last = payLastDay(payView.year, payView.month);
        if (day > last) return;
        var win = payWindow(payView.year, payView.month, day);
        payView.focus = win.focus;
        payView.start = win.start;
        paintPayChart();
        closePayCal();
      });
      document.addEventListener('click', function (ev) {
        var wrap = document.querySelector('.pay-month-wrap');
        if (!wrap || wrap.contains(ev.target)) return;
        closePayCal();
      });
    }
    function loadEncaissement() {
      var el = document.getElementById('pay-encaissement');
      var parrain = document.getElementById('pay-parrain');
      return fetch('/?ajax=encaissement', { credentials: 'same-origin', cache: 'no-store' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (el && j && j.amount != null) el.setAttribute('data-pay-count', String(j.amount));
          if (parrain && j && j.parrain != null) parrain.setAttribute('data-pay-count', String(j.parrain));
          var netEl = document.getElementById('pay-net');
          if (netEl && j && j.net != null) netEl.setAttribute('data-pay-count', String(j.net));
          var pay = document.getElementById('work-pay');
          if (pay && !pay.hidden) {
            payCountOne(el);
            payCountOne(parrain);
            payCountOne(netEl);
          }
        })
        .catch(function () {});
    }
    function loadRdvCount() {
      if (!pfMsgBureau) return;
      return fetch('/rendez-vous.php?ajax=badge', { credentials: 'same-origin', cache: 'no-store' })
        .then(function (r) { return r.json(); })
        .then(function (j) { paintRdvCount(j && j.count); })
        .catch(function () {});
    }
    loadChannels();
    bindPayDays();
    loadPaySessions();
    loadEncaissement();
    if (pfMsgBureau) loadRdvCount();
    try {
      var startCh = new URLSearchParams(location.search).get('channel') || <?= json_encode($pfMsgChannel, JSON_UNESCAPED_UNICODE) ?>;
      if (/^(whatsapp|messenger|instagram|tiktok)$/.test(startCh)) {
        setMsgMenu(true);
        openChannel(startCh);
      }
    } catch (errCh) {}
    var appTab = document.getElementById('app-tab');
    function setAppTab(name) {
      if (!appTab) return;
      appTab.querySelectorAll('.app-tab-btn').forEach(function (b) {
        b.classList.toggle('is-on', b.getAttribute('data-tab') === name);
      });
    }
    function askPhoneNotif() {
      if (!('Notification' in window) || Notification.permission === 'denied') return;
      var done = function () { if (Notification.permission === 'granted') subscribePush(); };
      if (Notification.permission === 'granted') { done(); return; }
      Notification.requestPermission().then(done).catch(function () {});
    }
    if (appTab) appTab.addEventListener('click', function (e) {
      var logo = e.target && e.target.closest ? e.target.closest('#app-tab-logo') : null;
      var btn = e.target && e.target.closest ? e.target.closest('.app-tab-btn') : null;
      if (!logo && !btn) return;
      askPhoneNotif();
      var tab = logo ? 'board' : (btn.getAttribute('data-tab') || 'board');
      setAppTab(tab);
      if (tab === 'board') {
        var board = document.getElementById('btn-nav-board');
        if (board) board.click();
      } else if (tab === 'suivi') {
        var home = document.getElementById('btn-nav-board');
        if (home) home.click();
        setAppTab('suivi');
        var card = document.querySelector('.proj.p2');
        if (card) {
          setTimeout(function () {
            try { card.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (err) {}
            card.classList.add('is-find');
            setTimeout(function () { card.classList.remove('is-find'); }, 1600);
          }, 40);
        }
      } else if (tab === 'work') {
        setWorkMenu(true);
      } else if (tab === 'msg') {
        setMsgMenu(true);
      } else if (tab === 'reglages') {
        var gear = document.getElementById('btn-reglages');
        if (gear) gear.click();
      }
    });
    function openAccount(anchor) {
      shut(null);
      var gear = document.getElementById('btn-reglages');
      if (gear) gear.click();
      else showProfil(true);
      setAppTab('reglages');
      setMenu(false);
      setTimeout(function () {
        var el = document.getElementById(anchor);
        if (!el) return;
        var card = el.closest ? (el.closest('.set-card') || el) : el;
        if (card.scrollIntoView) card.scrollIntoView({ behavior: 'smooth', block: 'start' });
        if (el.focus) try { el.focus(); } catch (err) {}
      }, 80);
    }
    var menuEdit = document.getElementById('btn-menu-edit');
    var menuSec = document.getElementById('btn-menu-sec');
    var menuPref = document.getElementById('btn-menu-pref');
    if (menuEdit) menuEdit.addEventListener('click', function () { openAccount('set-nom'); });
    if (menuSec) menuSec.addEventListener('click', function () { openAccount('pw-cur'); });
    if (menuPref) menuPref.addEventListener('click', function () { openAccount('pref-lang'); });
    var searchBtn = document.getElementById('btn-search');
    var searchBox = document.getElementById('work-search');
    var searchInput = document.getElementById('work-search-input');
    var searchList = document.getElementById('work-search-list');
    function fold(s) {
      return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    }
    function markFind(el) {
      if (!el || !el.classList) return;
      el.classList.add('is-find');
      try { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e) {}
      setTimeout(function () { el.classList.remove('is-find'); }, 1600);
    }
    function searchGo(kind, el) {
      setSearch(false);
      setMenu(false);
      if (kind === 'messages') { openMsg(); return; }
      if (kind === 'msgmenu') {
        setMsgMenu(true);
        if (el && el.getAttribute && el.getAttribute('data-channel')) openChannel(el.getAttribute('data-channel'));
        return;
      }
      if (kind === 'workmenu') {
        setWorkMenu(true);
        if (el && el.classList && el.classList.contains('work-ch')) el.click();
        return;
      }
      if (kind === 'notifs') {
        showProfil(false);
        if (notifBtn) notifBtn.click();
        return;
      }
      if (kind === 'parrainmenu') { setParrainMenu(true); return; }
      if (kind === 'suivilist') { openSuiviList(); return; }
      if (kind === 'agents') { showAgents(); return; }
      if (kind === 'formulaire') { setParrainMenu(true); markParrain('btn-nav-formulaire'); openWorkJob('formulaire'); return; }
      if (kind === 'suivi') { if (suiviBtn) suiviBtn.click(); return; }
      if (kind === 'pay') { showPay(); return; }
      if (kind === 'board') { showProfil(false); markFind(el); return; }
      if (kind === 'reglages') {
        showProfil(true);
        setTimeout(function () { markFind(el); }, 40);
        var field = null;
        if (el && el.matches && el.matches('input,select,textarea')) field = el;
        else if (el && el.querySelector) field = el.querySelector('input,select,textarea');
        if (!field && el && el.getAttribute) {
          var id = el.getAttribute('for');
          field = id ? document.getElementById(id) : null;
        }
        if (field) try { field.focus(); } catch (e) {}
        return;
      }
      if (kind === 'out' && el && el.href) window.location.href = el.href;
    }
    function searchIndex() {
      var rows = [];
      function push(label, hint, kind, el) {
        label = String(label || '').replace(/\s+/g, ' ').trim();
        if (label.length < 2) return;
        if (label.length > 90) label = label.slice(0, 87) + '…';
        rows.push({ label: label, hint: hint, kind: kind, el: el || null });
      }
      document.querySelectorAll('.side .nav-btn').forEach(function (btn) {
        var name = btn.textContent || '';
        var kind = 'board';
        var target = document.getElementById('dash-home');
        if (btn.id === 'btn-nav-pay') { kind = 'pay'; target = null; }
        else if (btn.id === 'btn-nav-msg') { kind = 'msgmenu'; target = null; }
        else if (btn.id === 'btn-nav-work') { kind = 'workmenu'; target = null; }
        else if (btn.id === 'btn-nav-parrain') { kind = 'parrainmenu'; target = null; }
        else if (btn.id === 'btn-nav-suivi-list') { kind = 'suivilist'; target = null; }
        else if (btn.id === 'btn-reglages') { kind = 'reglages'; target = workProfil; }
        else if (/travail/i.test(name)) target = document.querySelector('.cal-top');
        else if (/rapport/i.test(name)) target = document.querySelector('.proj.p1');
        else if (/suivi/i.test(name)) target = document.querySelector('.projects');
        push(name, 'Menu', kind, target);
      });
      document.querySelectorAll('#work-parrain-nav .work-ch').forEach(function (btn) {
        var title = btn.querySelector('span');
        var name = title ? title.textContent : btn.textContent;
        if (btn.id === 'btn-nav-agents') push(name, 'Parrainages', 'agents', null);
        else if (btn.id === 'btn-nav-formulaire') push(name, 'Parrainages', 'formulaire', null);
        else if (btn.id === 'btn-nav-suivi') push(name, 'Parrainages', 'suivi', document.querySelector('.proj.p2'));
      });
      document.querySelectorAll('#work-job-nav .work-ch').forEach(function (btn) {
        var title = btn.querySelector('span');
        push(title ? title.textContent : btn.textContent, 'Travail', 'workmenu', btn);
      });
      document.querySelectorAll('#work-msg-nav .work-ch').forEach(function (btn) {
        var title = btn.querySelector('span');
        var name = title ? title.childNodes[0].textContent : btn.textContent;
        push(name, 'Messages', 'msgmenu', btn);
      });
      document.querySelectorAll('#dash-home .proj, #dash-home section').forEach(function (el) {
        var title = el.querySelector('b, h2, h3');
        push(title ? title.textContent : '', 'Tableau de bord', 'board', el);
      });
      document.querySelectorAll('#work-profil .set-card, #work-profil h1, #work-profil label').forEach(function (el) {
        var title = el.matches('h1') || el.matches('label') ? el : el.querySelector('h2');
        push(title ? title.textContent : el.textContent, 'Réglages', 'reglages', el);
      });
      var hello = document.querySelector('.hello-card');
      if (hello) push(hello.textContent, 'Accueil', 'board', hello);
      document.querySelectorAll('#user-menu-dd button, #user-menu-dd a').forEach(function (el) {
        var name = el.textContent || '';
        if (/d[eé]connecter/i.test(name)) { push(name, 'Compte', 'out', el); return; }
        if (/pr[eé]f[eé]rence/i.test(name)) { push(name, 'Compte', 'reglages', document.getElementById('pref-lang')); return; }
        if (/s[eé]curit|mot de passe/i.test(name)) { push(name, 'Compte', 'reglages', document.getElementById('pw-cur')); return; }
        push(name, 'Compte', 'reglages', document.getElementById('set-nom'));
      });
      document.querySelectorAll('#esp-msg-admin-text .esp-msg-one').forEach(function (el) {
        push(el.textContent, 'Messages', 'messages', null);
      });
      document.querySelectorAll('#notif-list .notif-one').forEach(function (el) {
        push(el.textContent, 'Notifications', 'notifs', null);
      });
      var sideCard = document.querySelector('.side-card');
      if (sideCard) push(sideCard.textContent, 'Espace agent', 'board', document.getElementById('dash-home'));
      return rows;
    }
    function paintSearch() {
      if (!searchList) return;
      var q = fold(searchInput ? searchInput.value : '');
      var rows = searchIndex().filter(function (row) {
        if (!q) return true;
        return fold(row.label + ' ' + row.hint).indexOf(q) !== -1;
      }).slice(0, 12);
      if (!rows.length) {
        searchList.innerHTML = '<p class="empty">Aucun résultat dans l’espace de travail.</p>';
        return;
      }
      searchList.innerHTML = '<ul>' + rows.map(function (row, i) {
        return '<li><button type="button" data-i="' + i + '"><b>' + esc(row.label) + '</b><em>' + esc(row.hint) + '</em></button></li>';
      }).join('') + '</ul>';
      searchList._rows = rows;
    }
    function setSearch(on) {
      if (!searchBox || !searchBtn) return;
      searchBox.classList.toggle('is-on', !!on);
      searchBtn.classList.toggle('is-on', !!on);
      searchBtn.setAttribute('aria-expanded', on ? 'true' : 'false');
      if (on) {
        shut(null);
        paintSearch();
        if (searchInput) try { searchInput.focus(); } catch (e) {}
      }
    }
    if (searchBtn) searchBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      setSearch(!searchBox.classList.contains('is-on'));
    });
    if (searchInput) searchInput.addEventListener('input', paintSearch);
    if (searchList) searchList.addEventListener('click', function (e) {
      var b = e.target && e.target.closest ? e.target.closest('button') : null;
      if (!b) return;
      var row = (searchList._rows || [])[Number(b.getAttribute('data-i'))];
      if (row) searchGo(row.kind, row.el);
    });
    document.addEventListener('click', function (e) {
      if (!searchBox || !searchBox.classList.contains('is-on')) return;
      if (searchBox.contains(e.target) || (searchBtn && searchBtn.contains(e.target))) return;
      setSearch(false);
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') setSearch(false);
    });
    document.querySelectorAll('.eye-set').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var inp = document.getElementById(btn.getAttribute('data-eye-set'));
        if (!inp) return;
        inp.type = inp.type === 'password' ? 'text' : 'password';
      });
    });
    document.querySelectorAll('.seg').forEach(function (seg) {
      seg.addEventListener('click', function (e) {
        var b = e.target && e.target.closest ? e.target.closest('button') : null;
        if (!b || !seg.contains(b)) return;
        seg.querySelectorAll('button').forEach(function (x) { x.classList.remove('is-on'); });
        b.classList.add('is-on');
        var prefs = {};
        try { prefs = JSON.parse(localStorage.getItem('pf_work_prefs') || '{}') || {}; } catch (err) {}
        if (b.getAttribute('data-theme')) prefs.theme = b.getAttribute('data-theme');
        if (b.getAttribute('data-density')) prefs.density = b.getAttribute('data-density');
        try { localStorage.setItem('pf_work_prefs', JSON.stringify(prefs)); } catch (err2) {}
        if (prefs.theme) document.body.setAttribute('data-theme', prefs.theme);
        pushAct('Préférences', 'Vos préférences d’affichage ont été mises à jour.');
      });
    });
    (function () {
      var prefs = {};
      try { prefs = JSON.parse(localStorage.getItem('pf_work_prefs') || '{}') || {}; } catch (err) {}
      function mark(groupId, attr, value) {
        var group = document.getElementById(groupId);
        if (!group || !value) return;
        group.querySelectorAll('button').forEach(function (x) {
          x.classList.toggle('is-on', x.getAttribute(attr) === value);
        });
      }
      mark('pref-theme', 'data-theme', prefs.theme);
      mark('pref-density', 'data-density', prefs.density);
      if (prefs.theme) document.body.setAttribute('data-theme', prefs.theme);
      var lang = document.getElementById('pref-lang');
      var tz = document.getElementById('pref-tz');
      if (lang && prefs.lang) lang.value = prefs.lang;
      if (tz && prefs.tz) tz.value = prefs.tz;
      function saveSelect(key, el) {
        if (!el) return;
        el.addEventListener('change', function () {
          var box = {};
          try { box = JSON.parse(localStorage.getItem('pf_work_prefs') || '{}') || {}; } catch (e) {}
          box[key] = el.value;
          try { localStorage.setItem('pf_work_prefs', JSON.stringify(box)); } catch (e2) {}
          pushAct('Préférences', 'Vos préférences d’affichage ont été mises à jour.');
        });
      }
      saveSelect('lang', lang);
      saveSelect('tz', tz);
    })();
    var savePw = document.getElementById('btn-save-pw');
    if (savePw) savePw.addEventListener('click', function () {
      var note = document.getElementById('pw-msg');
      var fd = new FormData();
      fd.append('ajax', 'password_save');
      fd.append('csrf', <?= json_encode($csrf) ?>);
      fd.append('current', (document.getElementById('pw-cur') || {}).value || '');
      fd.append('password', (document.getElementById('pw-new') || {}).value || '');
      fd.append('password2', (document.getElementById('pw-new2') || {}).value || '');
      fetch('/', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (note) note.textContent = (j && j.message) || '';
          if (j && j.success) pushAct('Sécurité', 'Votre mot de passe a été mis à jour.');
        })
        .catch(function () { if (note) note.textContent = 'Mise à jour impossible.'; });
    });
    var pushBtn = document.getElementById('btn-push-enable');
    var pushTest = document.getElementById('btn-push-test');
    var pushMsg = document.getElementById('push-msg');
    if (pushBtn) pushBtn.addEventListener('click', function () {
      if (!('Notification' in window) || !('PushManager' in window)) { if (pushMsg) pushMsg.textContent = 'Ce navigateur ne propose pas les notifications push.'; return; }
      Notification.requestPermission().then(function (state) {
        if (state !== 'granted') { if (pushMsg) pushMsg.textContent = 'Notifications non autorisées.'; return; }
        subscribePush().then(function (j) {
          showPhoneNotif({ id: 'pf-on-' + Date.now(), title: 'Paisible Fly', body: 'Les notifications de l’espace agent sont activées.', url: '/' });
          if (!pushMsg) return;
          var ios = /iPhone|iPad|iPod/i.test(navigator.userAgent);
          var alone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone;
          pushMsg.textContent = (j && j.message) || 'Notifications activées.';
          if (ios && !alone) pushMsg.textContent = 'Sur iPhone, ouvrez work depuis l’icône de l’écran d’accueil, puis activez les notifications ici.';
          else if (j && j.tick) pushMsg.textContent += ' Tâche cron chaque minute : ' + j.tick;
        });
      }).catch(function () { if (pushMsg) pushMsg.textContent = 'Autorisation impossible.'; });
    });
    if (pushTest) pushTest.addEventListener('click', function () {
      if (!('Notification' in window)) { if (pushMsg) pushMsg.textContent = 'Notifications indisponibles.'; return; }
      Notification.requestPermission().then(function (state) {
        if (state !== 'granted') { if (pushMsg) pushMsg.textContent = 'Autorisez les notifications pour ce site.'; return; }
        showPhoneNotif({ id: 'pf-test-' + Date.now(), title: 'Paisible Fly', body: 'Notification de test — elle doit apparaître sur l’écran du téléphone.', url: '/' });
        playChime();
        if (pushMsg) pushMsg.textContent = 'Notification envoyée sur l’écran du téléphone.';
        subscribePush();
      }).catch(function () { if (pushMsg) pushMsg.textContent = 'Autorisation impossible.'; });
    });
    var changePhoto = document.getElementById('btn-change-photo');
    var photoInput = document.getElementById('set-photo');
    if (changePhoto && photoInput) changePhoto.addEventListener('click', function () { photoInput.click(); });
    if (photoInput) photoInput.addEventListener('change', function () {
      var file = photoInput.files && photoInput.files[0];
      if (!file) return;
      var ava = document.getElementById('set-ava');
      var img = ava ? ava.querySelector('img') : null;
      if (!img && ava) {
        img = document.createElement('img');
        img.alt = '';
        ava.textContent = '';
        ava.appendChild(img);
      }
      if (img) img.src = URL.createObjectURL(file);
    });
    var formProfil = document.getElementById('form-profil');
    if (formProfil) formProfil.addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(formProfil);
      fd.append('ajax', 'profil_save');
      fd.append('csrf', <?= json_encode($csrf) ?>);
      var note = document.getElementById('set-msg');
      fetch('/', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (note) note.textContent = (j && j.message) || '';
          if (j && j.success) {
            pushAct('Profil', 'Vos informations ont été enregistrées.');
            var strong = document.querySelector('.user-menu-head strong');
            var nom = document.getElementById('set-nom');
            if (strong && nom) strong.textContent = nom.value;
            var stamp = '/?ajax=photo&t=' + Date.now();
            ['hello-img', 'who-photo'].forEach(function (id) {
              var el = document.getElementById(id);
              if (!el) return;
              el.onload = function () { el.hidden = false; var letter = document.getElementById(id === 'hello-img' ? 'hello-letter' : 'who-letter'); if (letter) letter.hidden = true; };
              el.src = stamp;
            });
          }
        })
        .catch(function () { if (note) note.textContent = 'Enregistrement impossible.'; });
    });
    fetch('/?ajax=profil', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        var p = j && j.profil ? j.profil : null;
        if (!p) return;
        if (p.nom) {
          var strong = document.querySelector('.user-menu-head strong');
          if (strong) strong.textContent = p.nom;
          var setNom = document.getElementById('set-nom');
          if (setNom) setNom.value = p.nom;
        }
        if (p.email) {
          var setMail = document.getElementById('set-mail');
          if (setMail) setMail.value = p.email;
        }
        if (!p.photo) return;
        var ava = document.getElementById('set-ava');
        if (ava) {
          ava.textContent = '';
          var pic = document.createElement('img');
          pic.alt = '';
          pic.src = '/?ajax=photo';
          ava.appendChild(pic);
        }
        ['hello-img', 'who-photo'].forEach(function (id) {
          var el = document.getElementById(id);
          if (!el) return;
          el.src = '/?ajax=photo';
          el.hidden = false;
          var letter = document.getElementById(id === 'hello-img' ? 'hello-letter' : 'who-letter');
          if (letter) letter.hidden = true;
        });
      })
      .catch(function () {});
  })();
  </script>
  <div id="pf-call" hidden data-ring="/?ajax=call_ring" data-act="/" data-ajax="call_act">
    <div class="pf-call-card">
      <p id="pf-call-title">Appel entrant</p>
      <span class="pf-call-av"><i class="fa-solid fa-user"></i></span>
      <strong id="pf-call-who">WhatsApp</strong>
      <b id="pf-call-time" hidden>00:00</b>
      <p id="pf-call-err"></p>
      <div class="pf-call-actions" id="pf-call-ring">
        <button type="button" id="pf-call-no"><i class="fa-solid fa-phone-slash"></i><small>Annuler</small></button>
        <button type="button" id="pf-call-yes"><i class="fa-solid fa-phone"></i><small>Répondre</small></button>
      </div>
      <div class="pf-call-actions" id="pf-call-live" hidden>
        <button type="button" id="pf-call-end"><i class="fa-solid fa-phone-slash"></i><small>Raccrocher</small></button>
      </div>
      <audio id="pf-call-audio" autoplay playsinline></audio>
    </div>
  </div>
  <style>
    #pf-call{position:fixed;inset:0;z-index:2147483646;display:flex;align-items:center;justify-content:center;width:100%;height:100%;height:100dvh;background:#111;padding:1rem;touch-action:manipulation}
    #pf-call[hidden]{display:none !important}
    .pf-call-card{width:min(360px,100%);background:#1c1c1e;color:#fff;border-radius:28px;padding:2rem 1.2rem 1.5rem;text-align:center;box-shadow:0 20px 50px rgba(0,0,0,.35)}
    #pf-call-title{margin:0 0 1.2rem;font-size:1.35rem}
    .pf-call-av{width:74px;height:74px;border-radius:50%;border:2px solid rgba(255,255,255,.35);display:inline-flex;align-items:center;justify-content:center;font-size:1.6rem;color:rgba(255,255,255,.8)}
    #pf-call-who{display:block;margin:.8rem 0 .4rem;font-size:1rem}
    #pf-call-time{display:block;margin:.2rem 0 .8rem;font-size:2rem;letter-spacing:.06em}
    #pf-call-time[hidden]{display:none !important}
    #pf-call-err{min-height:1.1rem;margin:0 0 .5rem;color:#fecaca;font-size:.85rem}
    .pf-call-actions{display:flex;justify-content:center;gap:2.2rem}
    .pf-call-actions[hidden]{display:none !important}
    .pf-call-actions button{appearance:none;-webkit-appearance:none;border:0;background:transparent;color:#fff;display:flex;flex-direction:column;align-items:center;gap:.45rem;font:inherit;cursor:pointer;padding:.5rem .7rem;touch-action:manipulation}
    .pf-call-actions button i{width:72px;height:72px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:1.35rem;pointer-events:none}
    .pf-call-actions small{pointer-events:none;font-size:.85rem}
    #pf-call-no i,#pf-call-end i{background:#e53935}
    #pf-call-yes i{background:#43a047}
  </style>
  <script>
  (function () {
    var box = document.getElementById('pf-call');
    if (!box) return;
    document.documentElement.appendChild(box);
    var title = document.getElementById('pf-call-title');
    var who = document.getElementById('pf-call-who');
    var timeEl = document.getElementById('pf-call-time');
    var err = document.getElementById('pf-call-err');
    var ring = document.getElementById('pf-call-ring');
    var live = document.getElementById('pf-call-live');
    var audio = document.getElementById('pf-call-audio');
    var current = '';
    var offer = '';
    var phase = '';
    var pc = null;
    var mic = null;
    var tick = null;
    function deskId() {
      try {
        var v = sessionStorage.getItem('pf-call-desk');
        if (!v) {
          v = 'd' + Date.now().toString(36) + Math.random().toString(36).slice(2, 8);
          sessionStorage.setItem('pf-call-desk', v);
        }
        return v;
      } catch (e) { return 'desk'; }
    }
    function note(msg) { if (err) err.textContent = msg || ''; }
    function show(call) {
      if (phase === 'live') return;
      if (!call || !call.id) {
        if (phase === 'ring') return;
        box.hidden = true;
        return;
      }
      phase = 'ring';
      current = String(call.id);
      if (call.sdp) offer = String(call.sdp);
      who.textContent = call.from || 'WhatsApp';
      title.textContent = 'Appel entrant';
      timeEl.hidden = true;
      ring.hidden = false;
      live.hidden = true;
      box.hidden = false;
    }
    function applyWatch(j) {
      var watch = (j && j.watch) || [];
      var row = null;
      var i;
      for (i = 0; i < watch.length; i++) {
        if (String(watch[i].id) === current) { row = watch[i]; break; }
      }
      if (!row || !current) return false;
      if (row.status === 'ended') {
        var msg = row.ended_by === 'caller' ? 'Appel terminé par l’appelant.' : 'Appel terminé.';
        note(msg);
        title.textContent = msg;
        ring.hidden = true;
        live.hidden = true;
        phase = 'busy';
        stopMedia();
        setTimeout(closeScreen, 1100);
        return true;
      }
      if ((row.status === 'live' || row.status === 'claimed') && row.desk && row.desk !== deskId()) {
        note('Pris en charge par ' + (row.taken_by || 'un agent'));
        title.textContent = 'Pris en charge';
        ring.hidden = true;
        live.hidden = true;
        phase = 'busy';
        stopMedia();
        setTimeout(closeScreen, 1100);
        return true;
      }
      return false;
    }
    function pull() {
      fetch(box.getAttribute('data-ring'), { credentials: 'same-origin', cache: 'no-store' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (current && applyWatch(j)) return;
          if (phase === 'live' || phase === 'busy') return;
          var list = (j && j.calls) || [];
          show(list.length ? list[0] : null);
        })
        .catch(function () {});
    }
    function post(kind, sdp) {
      var fd = new FormData();
      var ajax = box.getAttribute('data-ajax') || '';
      if (ajax) fd.append('ajax', ajax);
      fd.append('id', current);
      fd.append('do', kind);
      fd.append('desk', deskId());
      if (sdp) fd.append('sdp', sdp);
      return fetch(box.getAttribute('data-act'), { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
    }
    function stopMedia() {
      if (tick) clearInterval(tick);
      tick = null;
      if (mic) mic.getTracks().forEach(function (t) { t.stop(); });
      mic = null;
      if (pc) { try { pc.close(); } catch (e) {} }
      pc = null;
      if (audio) audio.srcObject = null;
    }
    function closeScreen() {
      stopMedia();
      phase = '';
      current = '';
      offer = '';
      note('');
      box.hidden = true;
    }
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function startCount() {
      var t0 = Date.now();
      title.textContent = 'En appel';
      timeEl.hidden = false;
      timeEl.textContent = '00:00';
      ring.hidden = true;
      live.hidden = false;
      phase = 'live';
      if (tick) clearInterval(tick);
      tick = setInterval(function () {
        var s = Math.floor((Date.now() - t0) / 1000);
        timeEl.textContent = pad(Math.floor(s / 60)) + ':' + pad(s % 60);
      }, 250);
    }
    function waitIce(conn) {
      return new Promise(function (resolve) {
        if (conn.iceGatheringState === 'complete') { resolve(); return; }
        var done = function () {
          if (conn.iceGatheringState !== 'complete') return;
          conn.removeEventListener('icegatheringstatechange', done);
          resolve();
        };
        conn.addEventListener('icegatheringstatechange', done);
        setTimeout(resolve, 2500);
      });
    }
    function answer() {
      if (!current || phase === 'live') return;
      note('');
      if (!navigator.mediaDevices || !window.RTCPeerConnection) {
        note('Ce téléphone ne peut pas prendre l’appel.');
        return;
      }
      if (!offer) {
        note('L’appel arrive. Réessayez dans une seconde.');
        pull();
        return;
      }
      navigator.mediaDevices.getUserMedia({ audio: true, video: false }).then(function (stream) {
        mic = stream;
        pc = new RTCPeerConnection({ iceServers: [{ urls: 'stun:stun.l.google.com:19302' }] });
        pc.ontrack = function (ev) {
          if (!audio) return;
          audio.srcObject = ev.streams[0];
          var play = audio.play();
          if (play && play.catch) play.catch(function () {});
        };
        stream.getTracks().forEach(function (t) { pc.addTrack(t, stream); });
        return pc.setRemoteDescription({ type: 'offer', sdp: offer });
      }).then(function () {
        return pc.createAnswer();
      }).then(function (ans) {
        return pc.setLocalDescription(ans);
      }).then(function () {
        return waitIce(pc);
      }).then(function () {
        return post('accept', pc.localDescription ? pc.localDescription.sdp : '');
      }).then(function (j) {
        if (!j || !j.success) {
          stopMedia();
          note((j && j.message) || 'L’appel n’a pas pu être pris.');
          if (j && j.taken) setTimeout(closeScreen, 1100);
          return;
        }
        startCount();
      }).catch(function (e) {
        stopMedia();
        note(e && e.name === 'NotAllowedError' ? 'Autorisez le micro pour répondre.' : 'Connexion de l’appel impossible.');
      });
    }
    document.getElementById('pf-call-no').addEventListener('click', function () {
      post('reject').then(closeScreen, closeScreen);
    });
    document.getElementById('pf-call-yes').addEventListener('click', answer);
    document.getElementById('pf-call-end').addEventListener('click', function () {
      post('end').then(function (j) {
        if (!j || !j.success) { note((j && j.message) || 'Raccrochage impossible.'); return; }
        closeScreen();
      }, function () { note('Raccrochage impossible.'); });
    });
    if (navigator.serviceWorker) {
      navigator.serviceWorker.addEventListener('message', function (e) {
        var d = e.data || {};
        if (d.type !== 'pf-call' || !d.id || phase === 'live') return;
        show({ id: d.id, from: d.from || 'WhatsApp', sdp: offer });
        pull();
      });
    }
    pull();
    setInterval(pull, 1000);
    var q = new URLSearchParams(location.search).get('call');
    if (q) show({ id: q, from: 'WhatsApp' });
  })();
  </script>
  <div id="install-sheet" hidden>
    <div>
      <p id="install-text"></p>
      <button type="button" id="install-close">Fermer</button>
    </div>
  </div>
  <script>
  (function () {
    var btn = document.getElementById('btn-install');
    if (!btn) return;
    if (window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone) {
      btn.hidden = true;
      return;
    }
    var deferred = null;
    var sheet = document.getElementById('install-sheet');
    var text = document.getElementById('install-text');
    window.addEventListener('beforeinstallprompt', function (e) {
      e.preventDefault();
      deferred = e;
    });
    btn.addEventListener('click', function () {
      if (deferred) {
        deferred.prompt();
        deferred.userChoice.finally(function () { deferred = null; });
        return;
      }
      var ios = /iPad|iPhone|iPod/.test(navigator.userAgent || '') || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
      if (text) {
        text.textContent = ios
          ? 'Sur iPhone : touchez Partager, puis « Sur l’écran d’accueil ».'
          : 'Sur Android : ouvrez le menu du navigateur, puis « Ajouter à l’écran d’accueil » ou « Installer l’application ».';
      }
      if (sheet) sheet.hidden = false;
    });
    var close = document.getElementById('install-close');
    if (close && sheet) close.addEventListener('click', function () { sheet.hidden = true; });
  })();
  </script>
  <div class="pf-tip" id="pf-tip" hidden>
    <p id="pf-tip-text"></p>
    <button type="button" class="pf-tip-ok" id="pf-tip-ok">OK</button>
    <i class="pf-tip-arrow" aria-hidden="true"></i>
  </div>
  <script>
  (function () {
    var tips = [
      {
        id: 'install',
        target: '#btn-install',
        arrow: 'auto',
        text: 'Cliquez sur cette icône pour installer l’application sur votre téléphone et y accéder plus rapidement.'
      }
    ];
    var storeKey = 'pf-work-tips';
    var box = document.getElementById('pf-tip');
    var label = document.getElementById('pf-tip-text');
    var ok = document.getElementById('pf-tip-ok');
    if (!box || !label || !ok) return;
    var current = null;
    var hideTimer = 0;

    function readSeen() {
      try { return JSON.parse(localStorage.getItem(storeKey) || '{}') || {}; } catch (e) { return {}; }
    }
    function markSeen(id) {
      var all = readSeen();
      all[id] = 1;
      try { localStorage.setItem(storeKey, JSON.stringify(all)); } catch (e) {}
    }
    function targetOf(step) {
      var el = document.querySelector(step.target);
      if (!el || el.hidden) return null;
      var r = el.getBoundingClientRect();
      if (r.width < 2 || r.height < 2) return null;
      return el;
    }
    function chooseArrow(step, rect) {
      var want = step.arrow || 'auto';
      if (want === 'up' || want === 'down' || want === 'left' || want === 'right') return want;
      var below = window.innerHeight - rect.bottom;
      var above = rect.top;
      var side = Math.max(rect.left, window.innerWidth - rect.right);
      if (below >= 150) return 'up';
      if (above >= 150) return 'down';
      if (side >= 220 && rect.left > window.innerWidth - rect.right) return 'right';
      if (side >= 220) return 'left';
      return below >= above ? 'up' : 'down';
    }
    function place(step) {
      var el = targetOf(step);
      if (!el) return false;
      label.textContent = step.text;
      box.hidden = false;
      box.classList.remove('is-out');
      box.setAttribute('data-arrow', 'up');
      var rect = el.getBoundingClientRect();
      var arrow = chooseArrow(step, rect);
      box.setAttribute('data-arrow', arrow);
      var gap = 12;
      var w = box.offsetWidth;
      var h = box.offsetHeight;
      var top = 0;
      var left = 0;
      if (arrow === 'up') {
        top = rect.bottom + gap;
        left = rect.left + rect.width / 2 - w / 2;
      } else if (arrow === 'down') {
        top = rect.top - h - gap;
        left = rect.left + rect.width / 2 - w / 2;
      } else if (arrow === 'left') {
        left = rect.right + gap;
        top = rect.top + rect.height / 2 - h / 2;
      } else {
        left = rect.left - w - gap;
        top = rect.top + rect.height / 2 - h / 2;
      }
      left = Math.max(8, Math.min(left, window.innerWidth - w - 8));
      top = Math.max(8, Math.min(top, window.innerHeight - h - 8));
      box.style.left = left + 'px';
      box.style.top = top + 'px';
      var point = document.querySelector('.pf-tip-arrow');
      if (point) {
        if (arrow === 'up' || arrow === 'down') {
          var x = rect.left + rect.width / 2 - left - 7;
          x = Math.max(16, Math.min(x, w - 28));
          point.style.left = x + 'px';
          point.style.top = '';
          point.style.right = '';
          point.style.bottom = '';
        } else {
          var y = rect.top + rect.height / 2 - top - 7;
          y = Math.max(16, Math.min(y, h - 28));
          point.style.top = y + 'px';
          point.style.left = '';
          point.style.right = '';
          point.style.bottom = '';
        }
      }
      requestAnimationFrame(function () { box.classList.add('is-on'); });
      return true;
    }
    function show(id, force) {
      var step = null;
      var i;
      for (i = 0; i < tips.length; i++) {
        if (!id || tips[i].id === id) { step = tips[i]; break; }
      }
      if (!step) return;
      if (!force && readSeen()[step.id]) return;
      if (!targetOf(step)) return;
      current = step;
      clearTimeout(hideTimer);
      box.classList.remove('is-on', 'is-out');
      place(step);
    }
    function showNext() {
      var seen = readSeen();
      var i;
      for (i = 0; i < tips.length; i++) {
        if (seen[tips[i].id]) continue;
        if (targetOf(tips[i])) { show(tips[i].id, false); return; }
      }
    }
    function closeTip() {
      if (!current) return;
      var id = current.id;
      box.classList.remove('is-on');
      box.classList.add('is-out');
      markSeen(id);
      current = null;
      clearTimeout(hideTimer);
      hideTimer = setTimeout(function () {
        box.hidden = true;
        box.classList.remove('is-out');
        showNext();
      }, 220);
    }
    ok.addEventListener('click', closeTip);
    window.addEventListener('resize', function () { if (current) place(current); });
    window.addEventListener('scroll', function () { if (current) place(current); }, true);
    window.pfWorkTips = {
      steps: tips,
      show: show,
      reset: function () {
        try { localStorage.removeItem(storeKey); } catch (e) {}
        showNext();
      }
    };
    setTimeout(showNext, 500);
  })();
  </script>
</body>
<?php else: ?>
<body class="auth">
  <?php if ($vue === 'reinit'): ?>
    <?php
      pf_work_boot();
      $pfLoaderFile = rtrim((string) ($GLOBALS['pf_work_site'] ?? ''), '/') . '/includes/pf-loader.php';
      if (!is_file($pfLoaderFile)) {
          $pfLoaderFile = __DIR__ . '/includes/pf-loader.php';
      }
      if (is_file($pfLoaderFile)) {
          require_once $pfLoaderFile;
      }
      if (function_exists('pf_loader_css') && function_exists('pf_loader_markup')) {
          echo '<style>' . pf_loader_css() . '#pf-load.pf-ld-overlay{display:none;background:#fff;z-index:100000}#pf-load.pf-ld-overlay.is-on{display:flex}#pf-load .pf-ld-text{color:#0b3d6e}</style>';
          echo pf_loader_markup(array('id' => 'pf-load', 'text' => 'Réinitialisation en cours....'));
      }
    ?>
  <?php endif; ?>
  <video class="bg" autoplay muted loop playsinline aria-hidden="true">
    <source src="https://paisiblefly.com/work.mp4" type="video/mp4">
  </video>
  <?php if ($otp): ?>
    <form class="card" method="post" action="/" autocomplete="one-time-code">
      <div class="avatar" aria-hidden="true"><i class="fa-solid fa-shield-halved"></i></div>
      <h1>Vérification OTP</h1>
      <p class="sub"><?= pf_h($otpLine) ?></p>
      <?php if ($info !== ''): ?><div class="ok"><?= pf_h($info) ?></div><?php endif; ?>
      <?php if ($error !== ''): ?><div class="err"><?= pf_h($error) ?></div><?php endif; ?>
      <input type="hidden" name="csrf" value="<?= pf_h($csrf) ?>">
      <input type="hidden" name="action" value="otp">
      <label class="field"><input class="otp-input" name="otp_code" inputmode="numeric" maxlength="4" required placeholder="••••" autocomplete="one-time-code"></label>
      <button class="btn" type="submit">Valider le code</button>
      <button class="btn ghost-btn" type="submit" name="action" value="otp_resend" formnovalidate>Renvoyer le code</button>
      <button class="btn ghost-btn" type="submit" name="action" value="otp_cancel" formnovalidate>Retour</button>
    </form>
  <?php elseif ($vue === 'compte'): ?>
    <form class="card" method="post" action="/?vue=compte">
      <div class="avatar" aria-hidden="true"><i class="fa-regular fa-user"></i></div>
      <h1>Créer un compte</h1>
      <p class="sub">Inscrivez-vous pour commencer</p>
      <?php if ($error !== ''): ?><div class="err"><?= pf_h($error) ?></div><?php endif; ?>
      <input type="hidden" name="csrf" value="<?= pf_h($csrf) ?>">
      <input type="hidden" name="action" value="compte">
      <label class="field"><i class="fa-regular fa-user"></i><input name="prenom" required placeholder="Prénom" value="<?= pf_h($old['prenom']) ?>"></label>
      <label class="field"><i class="fa-regular fa-user"></i><input name="nom" required placeholder="Nom" value="<?= pf_h($old['nom']) ?>"></label>
      <label class="field"><i class="fa-regular fa-envelope"></i><input type="email" name="email" required placeholder="Email" value="<?= pf_h($old['email']) ?>"></label>
      <label class="field"><i class="fa-solid fa-id-badge"></i><input name="code" required placeholder="AT-XXX-XXX ou AB-XXX-XXX" value="<?= pf_h($old['code']) ?>" autocapitalize="characters" maxlength="10" data-agent-code></label>
      <label class="field"><i class="fa-solid fa-lock"></i><input type="password" name="password" required minlength="8" placeholder="Mot de passe" data-pass><button type="button" class="eye" aria-label="Afficher le mot de passe"><i class="fa-regular fa-eye"></i></button></label>
      <label class="field"><i class="fa-solid fa-lock"></i><input type="password" name="password2" required minlength="8" placeholder="Confirmer le mot de passe" data-pass><button type="button" class="eye" aria-label="Afficher le mot de passe"><i class="fa-regular fa-eye"></i></button></label>
      <label class="check terms"><input type="checkbox" name="terms" value="1" required><span>J'accepte les <a class="link" href="https://paisiblefly.com" target="_blank" rel="noopener">conditions d'utilisation</a> et la <a class="link" href="https://paisiblefly.com" target="_blank" rel="noopener">politique de confidentialité</a>.</span></label>
      <button class="btn" type="submit">Créer mon compte <i class="fa-solid fa-arrow-right"></i></button>
      <p class="foot" style="margin-top:16px">Déjà un compte ? <a class="link" href="/">Se connecter</a></p>
    </form>
  <?php elseif ($vue === 'oublie'): ?>
    <form class="card" id="pf-oublie" method="post" action="/?vue=oublie">
      <div class="avatar" aria-hidden="true"><i class="fa-regular fa-user"></i></div>
      <h1>Mot de passe oublié</h1>
      <p class="sub">Indiquez le code du compte à modifier</p>
      <?php if ($info !== ''): ?><div class="ok"><?= pf_h($info) ?></div><?php endif; ?>
      <?php if ($error !== ''): ?><div class="err"><?= pf_h($error) ?></div><?php endif; ?>
      <input type="hidden" name="csrf" value="<?= pf_h($csrf) ?>">
      <input type="hidden" name="action" value="oublie">
      <label class="field"><i class="fa-solid fa-id-badge"></i><input name="code" required placeholder="AT-XXX-XXX ou AB-XXX-XXX" value="<?= pf_h($old['code']) ?>" autocapitalize="characters" maxlength="10" data-agent-code></label>
      <p class="sub" id="pf-mask-line" hidden>Un e-mail sera envoyé à l'adresse suivante <strong id="pf-mask"></strong></p>
      <button class="btn" type="submit">Recevoir le lien</button>
      <p class="foot" style="margin-top:16px"><a class="link" href="/">Retour à la connexion</a></p>
    </form>
  <?php elseif ($vue === 'reinit'): ?>
    <form class="card" id="pf-reinit" method="post" action="/?vue=reinit&amp;token=<?= pf_h(rawurlencode($resetToken)) ?>">
      <div class="avatar" aria-hidden="true"><i class="fa-solid fa-lock"></i></div>
      <h1>Nouveau mot de passe</h1>
      <p class="sub">Choisissez le mot de passe de ce compte</p>
      <?php if ($info !== ''): ?><div class="ok"><?= pf_h($info) ?></div><?php endif; ?>
      <div class="err" id="pf-reinit-err"<?= $error === '' ? ' hidden' : '' ?>><?= pf_h($error) ?></div>
      <?php if ($resetOk): ?>
        <input type="hidden" name="csrf" value="<?= pf_h($csrf) ?>">
        <input type="hidden" name="action" value="reinit">
        <input type="hidden" name="token" value="<?= pf_h($resetToken) ?>">
        <label class="field"><i class="fa-solid fa-lock"></i><input type="password" name="password" required minlength="8" placeholder="Nouveau mot de passe" data-pass autocomplete="new-password"><button type="button" class="eye" aria-label="Afficher le mot de passe"><i class="fa-regular fa-eye"></i></button></label>
        <label class="field"><i class="fa-solid fa-lock"></i><input type="password" name="password2" required minlength="8" placeholder="Confirmer le nouveau mot de passe" data-pass autocomplete="new-password"><button type="button" class="eye" aria-label="Afficher le mot de passe"><i class="fa-regular fa-eye"></i></button></label>
        <button class="btn" type="submit">Enregistrer</button>
      <?php endif; ?>
      <p class="foot" style="margin-top:16px"><a class="link" href="/">Retour à la connexion</a></p>
    </form>
  <?php else: ?>
    <form class="card" method="post" action="/">
      <div class="avatar" aria-hidden="true"><i class="fa-regular fa-user"></i></div>
      <h1>Connexion</h1>
      <p class="sub">Connectez-vous à votre compte</p>
      <?php if ($info !== ''): ?><div class="ok"><?= pf_h($info) ?></div><?php endif; ?>
      <?php if ($error !== ''): ?><div class="err"><?= pf_h($error) ?></div><?php endif; ?>
      <input type="hidden" name="csrf" value="<?= pf_h($csrf) ?>">
      <input type="hidden" name="action" value="connexion">
      <label class="field"><i class="fa-solid fa-id-badge"></i><input name="code" required placeholder="AT-XXX-XXX ou AB-XXX-XXX" value="<?= pf_h($old['code']) ?>" autocapitalize="characters" maxlength="10" data-agent-code></label>
      <label class="field"><i class="fa-solid fa-lock"></i><input type="password" name="password" required placeholder="Password" data-pass><button type="button" class="eye" aria-label="Afficher le mot de passe"><i class="fa-regular fa-eye"></i></button></label>
      <div class="row">
        <label class="check"><input type="checkbox" name="remember" value="1" <?= $rememberCode !== '' ? 'checked' : '' ?>> Se souvenir de moi</label>
        <a class="link" href="/?vue=oublie">Mot de passe oublié ?</a>
      </div>
      <button class="btn" type="submit">Se connecter <i class="fa-solid fa-arrow-right"></i></button>
      <div class="or">Ou</div>
      <p class="foot">Vous n'avez pas de compte ? <a class="ghost" href="/?vue=compte">Créer un compte</a></p>
    </form>
  <?php endif; ?>
  <script>
  document.querySelectorAll('.eye').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var input = btn.parentElement.querySelector('[data-pass]');
      if (!input) return;
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.innerHTML = show ? '<i class="fa-regular fa-eye-slash"></i>' : '<i class="fa-regular fa-eye"></i>';
    });
  });
  var otp = document.querySelector('.otp-input');
  if (otp) {
    otp.focus();
    otp.addEventListener('input', function () { this.value = this.value.replace(/\D/g, '').slice(0, 4); });
  }
  function pfFormatAgentCode(raw) {
    var clean = String(raw || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
    if (!clean || clean.charAt(0) !== 'A') return '';
    var prefix = 'A';
    var rest = clean.slice(1);
    if (rest.charAt(0) === 'T' || rest.charAt(0) === 'B') {
      prefix += rest.charAt(0);
      rest = rest.slice(1);
    } else {
      rest = rest.replace(/[^0-9]/g, '');
    }
    if (prefix.length < 2) return 'A';
    var digits = rest.replace(/\D/g, '').slice(0, 6);
    var out = prefix + '-' + digits.slice(0, 3);
    if (digits.length >= 3) out += '-' + digits.slice(3);
    return out;
  }
  document.querySelectorAll('[data-agent-code]').forEach(function (input) {
    input.value = pfFormatAgentCode(input.value);
    input.addEventListener('keydown', function (e) {
      if (e.key !== 'Backspace') return;
      var v = input.value;
      var pos = input.selectionStart || 0;
      if ((input.selectionEnd || 0) !== pos || pos < 1 || v.charAt(pos - 1) !== '-') return;
      e.preventDefault();
      input.value = pfFormatAgentCode(v.slice(0, pos - 2) + v.slice(pos));
    });
    input.addEventListener('input', function () {
      var end = (input.selectionStart || 0) >= input.value.length;
      input.value = pfFormatAgentCode(input.value);
      if (end) input.setSelectionRange(input.value.length, input.value.length);
    });
  });
  var forget = document.getElementById('pf-oublie');
  if (forget) {
    var codeInput = forget.querySelector('[data-agent-code]');
    var maskLine = document.getElementById('pf-mask-line');
    var maskEl = document.getElementById('pf-mask');
    function showMask() {
      var code = codeInput ? codeInput.value : '';
      if (!/^(AT|AB)-\d{3}-\d{3}$/.test(code)) {
        if (maskLine) maskLine.hidden = true;
        return;
      }
      fetch('/?ajax=mail_mask&code=' + encodeURIComponent(code), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j || !j.ok || !j.mask) {
            if (maskLine) maskLine.hidden = true;
            return;
          }
          if (maskEl) maskEl.textContent = j.mask;
          if (maskLine) maskLine.hidden = false;
        })
        .catch(function () {
          if (maskLine) maskLine.hidden = true;
        });
    }
    if (codeInput) {
      codeInput.addEventListener('input', showMask);
      showMask();
    }
  }
  var reinit = document.getElementById('pf-reinit');
  if (reinit) {
    reinit.addEventListener('submit', function (e) {
      e.preventDefault();
      var p1 = reinit.querySelector('[name="password"]');
      var p2 = reinit.querySelector('[name="password2"]');
      var err = document.getElementById('pf-reinit-err');
      function showErr(msg) {
        if (!err) return;
        err.hidden = false;
        err.textContent = msg;
      }
      if (!p1 || !p2 || p1.value.length < 8) {
        showErr('Le mot de passe doit contenir au moins 8 caractères.');
        return;
      }
      if (p1.value !== p2.value) {
        showErr('Les deux mots de passe ne correspondent pas.');
        return;
      }
      if (err) err.hidden = true;
      var load = document.getElementById('pf-load');
      var label = load ? load.querySelector('.pf-ld-text') : null;
      if (label) label.textContent = 'Réinitialisation en cours....';
      if (load) {
        load.setAttribute('aria-label', 'Réinitialisation en cours....');
        load.classList.add('is-on');
      }
      var fd = new FormData(reinit);
      fd.set('ajax', '1');
      var t0 = Date.now();
      fetch(reinit.getAttribute('action') || '/?vue=reinit', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j || !j.ok) {
            if (load) load.classList.remove('is-on');
            showErr((j && j.message) ? j.message : 'La réinitialisation n’a pas abouti.');
            return;
          }
          var left = 5000 - (Date.now() - t0);
          setTimeout(function () { window.location.href = '/'; }, Math.max(0, left));
        })
        .catch(function () {
          if (load) load.classList.remove('is-on');
          showErr('La réinitialisation n’a pas abouti. Réessayez.');
        });
    });
  }
  </script>
</body>
<?php endif; ?>
</html>
