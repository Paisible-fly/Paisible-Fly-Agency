<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';
pf_sub_require_login();
$pfSuiviAgent = defined('PF_SUIVI_AGENT') && PF_SUIVI_AGENT;
$GLOBALS['pfSuiviAgent'] = $pfSuiviAgent;
$pageTitle = $pfSuiviAgent ? 'Suivi Agent' : 'Agent Terrain';
$pageNav = 'agents';
if ($pfSuiviAgent) {
    $pageAgent = 'suivi';
} else {
    $pageAgentKind = 'terrain';
}
$pageSub = $pfSuiviAgent ? 'Blocs et agents de terrain' : 'Zones de Kinshasa';

function pf_work_accounts(): array
{
    static $accounts = null;
    if (is_array($accounts)) {
        return $accounts;
    }
    $accounts = array();
    $site = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $files = array(
        dirname($site, 2) . '/work.paisiblefly.com/public_html/data/comptes.json',
        dirname($site) . '/../work.paisiblefly.com/public_html/data/comptes.json',
        '/home/u764834466/domains/work.paisiblefly.com/public_html/data/comptes.json',
    );
    foreach ($files as $file) {
        if (!is_file($file)) {
            continue;
        }
        $raw = json_decode((string) @file_get_contents($file), true);
        if (!is_array($raw)) {
            continue;
        }
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $code = strtoupper((string) preg_replace('/\s+/', '', trim((string) ($row['code'] ?? ''))));
            $email = strtolower(trim((string) ($row['email'] ?? '')));
            if ($code !== '' && $email !== '') {
                $accounts[$code . '|' . $email] = true;
            }
            $seen = strtotime((string) ($row['last_seen'] ?? ''));
            if ($seen === false) {
                $seen = strtotime((string) ($row['created_at'] ?? ''));
            }
            if ($seen !== false) {
                if ($code !== '' && $seen > (int) ($accounts['@' . $code] ?? 0)) {
                    $accounts['@' . $code] = $seen;
                }
                if ($email !== '' && $seen > (int) ($accounts['#' . $email] ?? 0)) {
                    $accounts['#' . $email] = $seen;
                }
            }
        }
    }
    return $accounts;
}

function pf_terrain_presence(): array
{
    $site = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $files = array(
        dirname($site, 2) . '/work.paisiblefly.com/public_html/data/presence.json',
        dirname($site) . '/../work.paisiblefly.com/public_html/data/presence.json',
        '/home/u764834466/domains/work.paisiblefly.com/public_html/data/presence.json',
    );
    $found = array();
    foreach ($files as $file) {
        if (!is_file($file)) {
            continue;
        }
        $raw = json_decode((string) @file_get_contents($file), true);
        if (!is_array($raw)) {
            continue;
        }
        foreach ($raw as $code => $row) {
            $code = strtoupper((string) preg_replace('/\s+/', '', trim((string) $code)));
            $at = is_array($row) ? (string) ($row['at'] ?? '') : (string) $row;
            $ts = strtotime($at);
            if ($code !== '' && $ts !== false && $ts > (int) ($found[$code] ?? 0)) {
                $found[$code] = $ts;
            }
        }
    }
    return $found;
}

function pf_suivi_fee_part(string $type): float
{
    if ($type === 'couple') {
        return 4.42;
    }
    if ($type === 'famille' || $type === 'enfants_uniquement') {
        return 6.63;
    }
    return 2.21;
}

function pf_suivi_fee_fiche(string $type): float
{
    if ($type === 'couple') {
        return 20.0;
    }
    if ($type === 'famille' || $type === 'enfants_uniquement') {
        return 30.0;
    }
    return 10.0;
}

function pf_suivi_money(float $amount): string
{
    $amount = round(max(0, $amount), 2);
    $text = number_format($amount, 2, '.', '');
    $bits = explode('.', $text);
    $whole = $bits[0];
    if (strlen($whole) < 2) {
        $whole = str_pad($whole, 2, '0', STR_PAD_LEFT);
    }
    return $whole . '.' . ($bits[1] ?? '00') . ' $';
}

/** 32,8 % des frais validés, seulement si le dossier TV est en présence approuvée. */
function pf_suivi_recettes(): array
{
    $site = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $dir = $site . '/generated/tombola';
    $out = array();
    foreach (glob($dir . '/TV-*.json') ?: array() as $file) {
        $data = json_decode((string) @file_get_contents($file), true);
        if (!is_array($data)) {
            continue;
        }
        $payload = is_array($data['payload'] ?? null) ? $data['payload'] : array();
        $bloc = strtolower(trim((string) ($data['tv_bloc'] ?? ($payload['tv_bloc'] ?? ''))));
        $presence = !empty($data['presence_ok']) || !empty($payload['presence_ok'])
            || in_array($bloc, array('approuve', 'approuvé'), true);
        if (!$presence) {
            continue;
        }
        $owner = '';
        foreach (array($data['agent_code'] ?? '', $payload['agent_code'] ?? '', $payload['agent'] ?? '') as $rawCode) {
            $try = strtoupper(trim((string) $rawCode));
            if (preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $try)) {
                $owner = $try;
                break;
            }
        }
        if ($owner === '') {
            continue;
        }
        $type = strtolower(trim((string) ($payload['type'] ?? 'individuel')));
        $gain = 0.0;
        if (!empty($data['frais_participation_paye']) || !empty($payload['frais_participation_paye'])) {
            $gain += pf_suivi_fee_part($type) * 0.328;
        }
        if (!empty($data['frais_fiche_paye']) || !empty($payload['frais_fiche_paye'])) {
            $gain += pf_suivi_fee_fiche($type) * 0.328;
        }
        $out[$owner] = ($out[$owner] ?? 0) + $gain;
    }
    return $out;
}

/** Jours où l’agent AT ou AB a enregistré des dossiers TV, depuis le premier. */
function pf_suivi_jours(): array
{
    $site = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $dir = $site . '/generated/tombola';
    $tz = new DateTimeZone('Africa/Kinshasa');
    $mois = array('janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre');
    $noms = array('Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi');
    $counts = array();
    foreach (glob($dir . '/TV-*.json') ?: array() as $file) {
        $data = json_decode((string) @file_get_contents($file), true);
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
        if ($owner === '') {
            continue;
        }
        $raw = trim((string) ($data['date_soumission'] ?? $data['created_at'] ?? ''));
        if ($raw === '') {
            continue;
        }
        try {
            $when = (new DateTimeImmutable($raw))->setTimezone($tz);
        } catch (Throwable $e) {
            continue;
        }
        $day = $when->format('Y-m-d');
        if (!isset($counts[$owner][$day])) {
            $counts[$owner][$day] = 0;
        }
        $counts[$owner][$day]++;
    }
    $out = array();
    foreach ($counts as $owner => $days) {
        ksort($days);
        $list = array();
        foreach ($days as $day => $n) {
            $when = new DateTimeImmutable($day . ' 12:00:00', $tz);
            $list[] = array(
                'n' => (int) $n,
                'mois' => $mois[(int) $when->format('n') - 1],
                'label' => $noms[(int) $when->format('w')] . ', ' . $when->format('d/m/Y'),
            );
        }
        $out[$owner] = $list;
    }
    return $out;
}

function pf_suivi_owner(array $data): string
{
    $payload = is_array($data['payload'] ?? null) ? $data['payload'] : array();
    foreach (array($data['agent_code'] ?? '', $payload['agent_code'] ?? '', $payload['agent'] ?? '', $data['agent'] ?? '') as $raw) {
        $try = strtoupper(trim((string) $raw));
        if (preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $try)) {
            return $try;
        }
    }
    return '';
}

function pf_suivi_truthy($value): bool
{
    if (is_bool($value)) {
        return $value;
    }
    if (is_int($value) || is_float($value)) {
        return (int) $value === 1;
    }
    $text = strtolower(trim((string) $value));
    return in_array($text, array('1', 'oui', 'yes', 'true', 'paye', 'payé'), true);
}

/** Un dossier est payé quand ses frais sont enregistrés. Pour Tombola, les deux frais comptent. */
function pf_suivi_dossier_paye(array $data): bool
{
    $payload = is_array($data['payload'] ?? null) ? $data['payload'] : array();
    $bags = array($data, $payload);
    $sawTvFee = false;
    $fiche = false;
    $part = false;
    foreach ($bags as $bag) {
        if (array_key_exists('frais_fiche_paye', $bag) || array_key_exists('frais_participation_paye', $bag)) {
            $sawTvFee = true;
        }
        if (pf_suivi_truthy($bag['frais_fiche_paye'] ?? null)) {
            $fiche = true;
        }
        if (pf_suivi_truthy($bag['frais_participation_paye'] ?? null)) {
            $part = true;
        }
    }
    if ($sawTvFee) {
        return $fiche && $part;
    }
    foreach ($bags as $bag) {
        foreach (array('declared_paid', 'frais_paye', 'is_paye', 'frais_dossier_paye', 'frais_dossier_confirme', 'pay_frais_dossier') as $key) {
            if (pf_suivi_truthy($bag[$key] ?? null)) {
                return true;
            }
        }
        foreach (array('deja-paye', 'deja_paye') as $key) {
            if (pf_suivi_truthy($bag[$key] ?? null)) {
                return true;
            }
        }
        $mails = is_array($bag['mails'] ?? null) ? $bag['mails'] : array();
        if (pf_suivi_truthy($mails['frais_admin_verified'] ?? null)) {
            return true;
        }
        if (in_array(strtolower(trim((string) ($bag['pay_frais'] ?? ''))), array('deja_paye'), true)) {
            return true;
        }
    }
    return false;
}

/** Dossiers clients liés au compte AT ou AB, et ceux déjà payés. */
function pf_suivi_dossiers(): array
{
    $site = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $dirs = array(
        $site . '/generated/tombola',
        $site . '/generated/nif',
        $site . '/generated/voyage-reservations',
        $site . '/generated/passeport-credit',
        $site . '/generated/passeport-basic',
        $site . '/generated/passeport-standard',
        $site . '/generated/passeport-premium',
        $site . '/generated/passeports',
        $site . '/generated',
    );
    $codeRe = '/^(EEC|TV|DV|PB|PP|PS|PC|TC|TA|BH|BB|AV|N|V|B|P)-\d{3}-\d{3}$/';
    $seen = array();
    $out = array();
    foreach ($dirs as $dir) {
        if (!is_dir($dir)) {
            continue;
        }
        foreach (glob($dir . '/*.json') ?: array() as $file) {
            $base = strtoupper((string) pathinfo($file, PATHINFO_FILENAME));
            if (!preg_match($codeRe, $base) || isset($seen[$base])) {
                continue;
            }
            $seen[$base] = true;
            $data = json_decode((string) @file_get_contents($file), true);
            if (!is_array($data)) {
                continue;
            }
            $owner = pf_suivi_owner($data);
            if ($owner === '') {
                continue;
            }
            if (!isset($out[$owner])) {
                $out[$owner] = array('total' => 0, 'payes' => 0);
            }
            $out[$owner]['total']++;
            if (pf_suivi_dossier_paye($data)) {
                $out[$owner]['payes']++;
            }
        }
    }
    return $out;
}

function pf_terrain_jobs_dir(): string
{
    return rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/generated/jobs';
}

function pf_terrain_message_path(string $file): string
{
    $file = basename($file);
    if ($file === '' || !preg_match('/^[A-Za-z0-9._\-]+$/', $file)) {
        return '';
    }
    $site = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $candidates = array(
        $site . '/generated/jobs/messages/' . $file,
        dirname($site) . '/work/generated/jobs/messages/' . $file,
        dirname($site, 2) . '/work.paisiblefly.com/public_html/generated/jobs/messages/' . $file,
        '/home/u764834466/domains/paisiblefly.com/public_html/generated/jobs/messages/' . $file,
        '/home/u764834466/domains/work.paisiblefly.com/public_html/generated/jobs/messages/' . $file,
    );
    foreach ($candidates as $path) {
        if (is_file($path)) {
            return $path;
        }
    }
    return '';
}

function pf_terrain_echange(array $row): array
{
    $message = '';
    $publieFichier = '';
    $publieNom = '';
    $list = is_array($row['agent_messages'] ?? null) ? $row['agent_messages'] : array();
    foreach ($list as $item) {
        if (!is_array($item) || (string) ($item['from'] ?? 'agence') === 'agent') {
            continue;
        }
        $message = trim((string) ($item['message'] ?? ''));
        $publieFichier = basename((string) ($item['fichier'] ?? ''));
        $publieNom = trim((string) ($item['nom'] ?? ''));
    }
    $reply = is_array($row['agent_msg_reply'] ?? null) ? $row['agent_msg_reply'] : array();
    $reponse = trim((string) ($reply['message'] ?? ''));
    $reponseFichier = basename((string) ($reply['fichier'] ?? ''));
    $reponseNom = trim((string) ($reply['nom'] ?? ''));
    return array(
        'message' => $message,
        'publie_fichier' => $publieFichier,
        'publie_nom' => $publieNom !== '' ? $publieNom : $publieFichier,
        'publie_ok' => $publieFichier !== '' && pf_terrain_message_path($publieFichier) !== '',
        'reponse' => $reponse,
        'reponse_fichier' => $reponseFichier,
        'reponse_nom' => $reponseNom !== '' ? $reponseNom : $reponseFichier,
        'reponse_at' => (string) ($reply['at'] ?? ''),
        'reponse_ok' => $reponseFichier !== '' && pf_terrain_message_path($reponseFichier) !== '',
    );
}

function pf_terrain_agents(): array
{
    $out = array('lukunga' => array(), 'mont-amba' => array(), 'tshangu' => array(), 'funa' => array());
    $recettes = !empty($GLOBALS['pfSuiviAgent']) ? pf_suivi_recettes() : array();
    $jours = !empty($GLOBALS['pfSuiviAgent']) ? pf_suivi_jours() : array();
    $dossiers = !empty($GLOBALS['pfSuiviAgent']) ? pf_suivi_dossiers() : array();
    $parrainN = pf_terrain_parrain_counts();
    $presence = pf_terrain_presence();
    $dir = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/generated/jobs';
    $seen = array();
    foreach (glob($dir . '/AT-*.json') ?: array() as $file) {
        $row = json_decode((string) @file_get_contents($file), true);
        if (!is_array($row) || empty($row['agent_valide'])) {
            continue;
        }
        $st = strtolower(trim((string) ($row['status'] ?? '')));
        if (in_array($st, array('rejete', 'rejeté', 'refuse', 'refusé', 'rejected', 'non_retenu', 'non-retenu'), true)) {
            continue;
        }
        $code = strtoupper(trim((string) ($row['code'] ?? '')));
        if ($code === '' || isset($seen[$code])) {
            continue;
        }
        $seen[$code] = true;
        $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        $workActif = pf_terrain_work_on($row);
        $seenAt = strtotime((string) ($row['work_seen_at'] ?? ''));
        $seenAt = $seenAt === false ? 0 : (int) $seenAt;
        $accounts = pf_work_accounts();
        $fromCompte = (int) ($accounts['@' . $code] ?? 0);
        $fromFile = (int) ($presence[$code] ?? 0);
        if ($fromCompte > $seenAt) {
            $seenAt = $fromCompte;
        }
        if ($fromFile > $seenAt) {
            $seenAt = $fromFile;
        }
        foreach (array($row, $pl, is_array($row['work_compte'] ?? null) ? $row['work_compte'] : array()) as $bag) {
            foreach (array('email', 'mail', 'e_mail', 'courriel') as $key) {
                $value = strtolower(trim((string) ($bag[$key] ?? '')));
                $mailTs = (int) ($accounts['#' . $value] ?? 0);
                if ($mailTs > $seenAt) {
                    $seenAt = $mailTs;
                }
            }
        }
        $files = $dir . '/files';
        $has = array('photo' => false, 'cv' => false, 'piece' => false);
        foreach ($has as $kind => $unused) {
            $key = $kind === 'photo' ? 'photo_path' : ($kind === 'cv' ? 'cv_path' : 'piece_path');
            $saved = str_replace('\\', '/', trim((string) ($row[$key] ?? '')));
            if ($saved !== '' && is_file($saved)) {
                $has[$kind] = true;
                continue;
            }
            $has[$kind] = (bool) (glob($files . '/' . $code . '-' . $kind . '.*') ?: array());
        }
        $card = array(
            'code' => $code,
            'at' => $code,
            'offre' => strtoupper(trim((string) ($row['offre_code'] ?? ($pl['offre_code'] ?? '')))),
            'nom' => trim((string) ($pl['nom_complet'] ?? '')),
            'tel' => trim((string) ($pl['telephone'] ?? '')),
            'email' => trim((string) ($pl['email'] ?? '')),
            'commune' => trim((string) ($pl['commune'] ?? '')),
            'zones' => trim((string) ($pl['zones'] ?? '')),
            'age' => trim((string) ($pl['age'] ?? '')),
            'genre' => trim((string) ($pl['genre'] ?? ($pl['sexe'] ?? ''))),
            'work_actif' => $workActif,
            'presence_at' => $seenAt,
            'en_ligne' => $seenAt > 0 && (time() - $seenAt) <= 120,
            'parrains' => (int) ($parrainN[$code] ?? 0),
            'chef' => pf_terrain_secteur_key((string) ($row['chef_secteur'] ?? '')),
            'contrat' => pf_terrain_contrat_key((string) ($row['contrat_paiement'] ?? '')),
            'valide' => !empty($row['agent_valide']),
            'has_photo' => $has['photo'],
            'has_cv' => $has['cv'],
            'has_piece' => $has['piece'],
            'echange' => pf_terrain_echange($row),
            'recettes' => pf_suivi_money((float) ($recettes[$code] ?? 0)),
            'jours' => $jours[$code] ?? array(),
            'dossiers' => (int) ($dossiers[$code]['total'] ?? 0),
            'payes' => (int) ($dossiers[$code]['payes'] ?? 0),
        );
        $blocs = is_array($row['agent_blocs'] ?? null) ? $row['agent_blocs'] : array();
        foreach ($blocs as $bloc) {
            $bloc = (string) $bloc;
            if (isset($out[$bloc])) {
                $out[$bloc][] = $card;
            }
        }
    }
    return $out;
}

function pf_terrain_first(string $nom): string
{
    $parts = preg_split('/\s+/', trim($nom)) ?: array();
    $first = trim((string) ($parts[0] ?? ''));
    return $first !== '' ? $first : 'bonjour';
}

function pf_terrain_sms(string $nom, string $code): string
{
    $first = str_replace(
        array('é', 'è', 'ê', 'ë', 'à', 'â', 'ù', 'û', 'ô', 'î', 'ï', 'ç', 'É', 'À'),
        array('e', 'e', 'e', 'e', 'a', 'a', 'u', 'u', 'o', 'i', 'i', 'c', 'E', 'A'),
        pf_terrain_first($nom)
    );
    $link = 'https://work.paisiblefly.com';
    $v = abs((int) sprintf('%u', crc32($code . '|' . $nom . '|' . microtime(true)))) % 6;
    $texts = array(
        'Bonjour ' . $first . ', vous avez un nouveau message sur votre espace de travail. Connectez-vous : ' . $link,
        'Bonjour ' . $first . '. Paisible Fly vous a ecrit sur votre espace de travail. Ouvrez-le ici : ' . $link,
        'Salut ' . $first . ', un nouveau message vous attend sur votre espace de travail. Voyez-le : ' . $link,
        'Bonjour ' . $first . ', message recu sur votre espace de travail Paisible Fly. Connectez-vous ' . $link,
        'Bonjour ' . $first . ', consultez votre espace de travail : un nouveau message vient d arriver. ' . $link,
        'Bonjour ' . $first . ', votre espace de travail a un nouveau message. Connectez-vous sur ' . $link,
    );
    $text = $texts[$v];
    if (strlen($text) > 160) {
        $text = 'Bonjour ' . $first . ', nouveau message sur votre espace de travail. ' . $link;
    }
    return $text;
}

function pf_terrain_mail(string $to, string $nom, string $code): bool
{
    $n = htmlspecialchars(trim($nom) !== '' ? trim($nom) : 'Bonjour', ENT_QUOTES, 'UTF-8');
    $v = abs((int) sprintf('%u', crc32($code . '|' . $to . '|' . microtime(true)))) % 6;
    $greets = array(
        'Bonjour ' . $n . ',',
        'Bonjour ' . $n . ', nous vous écrivons,',
        $n . ', bonjour,',
        'Cher ' . $n . ', bonjour,',
        'Bonjour ' . $n . ', une information pour vous,',
        'Bonjour ' . $n . ', Paisible Fly vous contacte,',
    );
    $bodies = array(
        'Vous venez de recevoir un nouveau message sur votre espace de travail, de la part de Paisible Fly. Connectez-vous pour le lire.',
        'Un nouveau message de Paisible Fly est arrivé dans votre espace de travail. Ouvrez votre compte pour le consulter.',
        'Paisible Fly vient de déposer un message dans votre espace de travail. Il vous suffit de vous connecter pour le voir.',
        'Votre espace de travail contient un nouveau message envoyé par Paisible Fly. Connectez-vous afin de le découvrir.',
        'Nous venons de vous adresser un message sur votre espace de travail. La connexion à votre compte permet de le lire.',
        'Un message tout juste envoyé par Paisible Fly vous attend sur votre espace de travail. Connectez-vous pour en prendre connaissance.',
    );
    $subjects = array(
        'Nouveau message sur votre espace de travail',
        'Paisible Fly vous a écrit sur votre espace de travail',
        'Un message vous attend sur work',
        'Votre espace de travail a un nouveau message',
        'Message reçu — espace de travail Paisible Fly',
        'Connectez-vous : nouveau message de Paisible Fly',
    );
    $html = '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><style>'
        . '@keyframes pfIn{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:none}}'
        . '@keyframes pfBtn{0%{transform:translateY(0)}50%{transform:translateY(-3px)}100%{transform:translateY(0)}}'
        . '.card{animation:pfIn .6s ease both}.go{animation:pfBtn 1.6s ease-in-out infinite}'
        . '</style></head><body style="margin:0;background:#e8eef8;font-family:Segoe UI,Arial,sans-serif;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#e8eef8;padding:28px 12px;">'
        . '<tr><td align="center"><table class="card" role="presentation" width="640" style="max-width:640px;background:#fff;border-radius:18px;overflow:hidden;border:1px solid #dbe4ee;">'
        . '<tr><td style="background:linear-gradient(90deg,#0b3d6e,#2563eb);padding:22px 28px;color:#fff;">'
        . '<div style="font-size:12px;letter-spacing:.16em;font-weight:800;">PAISIBLE FLY</div>'
        . '<div style="font-size:22px;font-weight:800;margin-top:6px;">Espace de travail</div></td></tr>'
        . '<tr><td style="padding:26px 28px;color:#0f172a;font-size:16px;line-height:1.65;">'
        . '<p style="margin:0 0 14px;font-size:18px;">' . $greets[$v] . '</p>'
        . '<p style="margin:0 0 22px;">' . $bodies[$v] . '</p>'
        . '<p style="margin:0;text-align:center;">'
        . '<a class="go" id="pf-work" href="https://work.paisiblefly.com" style="display:inline-block;background:linear-gradient(135deg,#2563eb,#1d4ed8);color:#ffffff;text-decoration:none;font-weight:800;padding:14px 28px;border-radius:999px;">Se connecter</a>'
        . '</p></td></tr>'
        . '<tr><td style="padding:14px 28px;background:#f8fafc;color:#64748b;font-size:12px;">Paisible Fly — Agency</td></tr>'
        . '</table></td></tr></table>'
        . '<script>(function(){var b=document.getElementById("pf-work");if(!b)return;'
        . 'b.addEventListener("mouseenter",function(){b.style.transform="translateY(-4px) scale(1.05)";});'
        . 'b.addEventListener("mouseleave",function(){b.style.transform="";});})();</script>'
        . '</body></html>';
    $text = $greets[$v] . "\n\n" . $bodies[$v] . "\n\nSe connecter : https://work.paisiblefly.com\n\nPaisible Fly — Agency";
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $mailFile = $root . '/includes/PfMail.php';
    if (is_file($mailFile)) {
        require_once $mailFile;
    }
    try {
        if (class_exists('PfMail', false) && method_exists('PfMail', 'createMailer')) {
            $m = PfMail::createMailer();
            $m->clearAddresses();
            if (method_exists($m, 'setFrom')) {
                $m->setFrom('noreply@paisiblefly.com', 'Paisible Fly - Agency');
            }
            $m->addAddress($to, $nom);
            $m->Subject = $subjects[$v];
            if (method_exists($m, 'isHTML')) {
                $m->isHTML(true);
            }
            $m->Body = $html;
            $m->AltBody = $text;
            $m->send();
            return true;
        }
    } catch (Throwable $e) {
        return false;
    }
    $headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: Paisible Fly - Agency <noreply@paisiblefly.com>\r\n";
    return (bool) @mail($to, '=?UTF-8?B?' . base64_encode($subjects[$v]) . '?=', $html, $headers);
}

function pf_terrain_work_on(array $row): bool
{
    $code = strtoupper(trim((string) ($row['code'] ?? '')));
    $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
    $emails = array();
    foreach (array($row, $pl) as $bag) {
        foreach (array('email', 'mail', 'e_mail', 'courriel') as $key) {
            $value = strtolower(trim((string) ($bag[$key] ?? '')));
            if ($value !== '') {
                $emails[$value] = true;
            }
        }
    }
    $compte = is_array($row['work_compte'] ?? null) ? $row['work_compte'] : array();
    $compteCode = strtoupper((string) preg_replace('/\s+/', '', trim((string) ($compte['code'] ?? ''))));
    $compteEmail = strtolower(trim((string) ($compte['email'] ?? '')));
    if ($compteEmail !== '' && isset($emails[$compteEmail]) && ($compteCode === '' || $compteCode === $code)) {
        return true;
    }
    $accounts = pf_work_accounts();
    foreach (array_keys($emails) as $value) {
        if ($code !== '' && !empty($accounts[$code . '|' . $value])) {
            return true;
        }
    }
    return false;
}

function pf_terrain_parrain_counts(): array
{
    $dir = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/generated/jobs';
    $seen = array();
    $files = array_merge(
        glob($dir . '/OE-*.json') ?: array(),
        glob($dir . '/AT-*.json') ?: array(),
        glob($dir . '/AB-*.json') ?: array()
    );
    foreach ($files as $file) {
        $row = json_decode((string) @file_get_contents($file), true);
        if (!is_array($row)) {
            continue;
        }
        $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        $parrain = strtoupper(trim((string) ($pl['code_agent'] ?? '')));
        $who = trim((string) ($pl['parrain'] ?? ''));
        if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $parrain) || strcasecmp($who, 'Un Agent') !== 0) {
            continue;
        }
        $code = strtoupper(trim((string) ($row['code'] ?? '')));
        $offre = strtoupper(trim((string) ($row['offre_code'] ?? ($pl['offre_code'] ?? ''))));
        $key = $offre !== '' ? $offre : $code;
        if ($key === '' || $key === $parrain) {
            continue;
        }
        $seen[$parrain][$key] = true;
    }
    $out = array();
    foreach ($seen as $code => $keys) {
        $out[$code] = count($keys);
    }
    return $out;
}

function pf_terrain_parraines(string $sponsor): array
{
    $sponsor = strtoupper(trim($sponsor));
    if (!preg_match('/^(AT|AB|OE)-\d{3}-\d{3}$/', $sponsor)) {
        return array();
    }
    $dir = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/generated/jobs';
    $best = array();
    $files = array_merge(
        glob($dir . '/OE-*.json') ?: array(),
        glob($dir . '/AT-*.json') ?: array(),
        glob($dir . '/AB-*.json') ?: array()
    );
    foreach ($files as $file) {
        $row = json_decode((string) @file_get_contents($file), true);
        if (!is_array($row)) {
            continue;
        }
        $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
        $parrain = strtoupper(trim((string) ($pl['code_agent'] ?? '')));
        $who = trim((string) ($pl['parrain'] ?? ''));
        if ($parrain !== $sponsor || strcasecmp($who, 'Un Agent') !== 0) {
            continue;
        }
        $code = strtoupper(trim((string) ($row['code'] ?? '')));
        $offre = strtoupper(trim((string) ($row['offre_code'] ?? ($pl['offre_code'] ?? ''))));
        $key = $offre !== '' ? $offre : $code;
        if ($key === '' || $key === $sponsor) {
            continue;
        }
        $created = trim((string) ($row['created_at'] ?? ($pl['created_at'] ?? '')));
        $ts = $created !== '' ? strtotime($created) : false;
        $day = trim((string) ($pl['date_candidature'] ?? ''));
        if ($ts === false && $day !== '') {
            $ts = strtotime($day . ' 00:00:00');
        }
        $item = array(
            'code' => $code,
            'offre' => $offre,
            'nom' => trim((string) ($pl['nom_complet'] ?? '')),
            'date' => $ts ? date('Y-m-d', $ts) : $day,
            'valide' => !empty($row['agent_valide']),
            'heures' => $ts ? (int) floor((time() - $ts) / 3600) : 0,
            'actif' => pf_terrain_work_on($row),
            'open' => preg_match('/^OE-\d{3}-\d{3}$/', $offre) ? $offre : (preg_match('/^OE-\d{3}-\d{3}$/', $code) ? $code : $offre),
        );
        if (!isset($best[$key])) {
            $best[$key] = $item;
            continue;
        }
        $prev = $best[$key];
        if ($item['valide']) {
            $prev['valide'] = true;
        }
        if ($item['actif']) {
            $prev['actif'] = true;
        }
        if ($prev['code'] === '' || (strpos($item['code'], 'AT-') === 0 || strpos($item['code'], 'AB-') === 0)) {
            $prev['code'] = $item['code'];
        }
        if ($prev['nom'] === '' && $item['nom'] !== '') {
            $prev['nom'] = $item['nom'];
        }
        if ($prev['date'] === '' && $item['date'] !== '') {
            $prev['date'] = $item['date'];
            $prev['heures'] = $item['heures'];
        }
        if ($prev['open'] === '' && $item['open'] !== '') {
            $prev['open'] = $item['open'];
        }
        $best[$key] = $prev;
    }
    return array_values($best);
}

/** @return array<string,string> */
function pf_terrain_contrats(): array
{
    return array(
        'semaine' => 'Chaque semaine',
        'deux-semaines' => 'Toutes les deux semaines',
        'mois' => 'Chaque mois',
    );
}

function pf_terrain_contrat_phrase(string $key): string
{
    $phrases = array(
        'semaine' => 'par semaine',
        'deux-semaines' => 'toutes les deux semaines',
        'mois' => 'chaque mois',
    );
    return $phrases[$key] ?? '';
}

function pf_terrain_contrat_mail(string $nom, string $code, string $phrase): string
{
    $nomSafe = htmlspecialchars($nom !== '' ? $nom : 'agent', ENT_QUOTES, 'UTF-8');
    $codeSafe = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
    $phraseSafe = htmlspecialchars($phrase, ENT_QUOTES, 'UTF-8');
    $inner = '<p style="margin:0 0 16px 0;font-size:15px;line-height:1.75;color:#1e293b;">Bonjour cher agent ' . $nomSafe . ',</p>'
        . '<p style="margin:0 0 16px 0;font-size:15px;line-height:1.75;color:#1e293b;">Votre contrat a bien été mis à jour dans la base de données de l’agence, ainsi que votre modalité de paiement <strong>' . $phraseSafe . '</strong>.</p>'
        . '<p style="margin:0 0 16px 0;font-size:15px;line-height:1.75;color:#1e293b;">Le matricule enregistré est <strong>' . $codeSafe . '</strong>.</p>'
        . '<p style="margin:0 0 16px 0;font-size:15px;line-height:1.75;color:#1e293b;">Nous vous remercions pour votre confiance et restons à votre disposition pour la suite de votre collaboration.</p>'
        . '<p style="margin:0;font-size:15px;line-height:1.75;color:#0b3d6e;font-weight:800;">Paisible Fly – Agency</p>';
    if (class_exists('PfMailTemplates', false)) {
        return PfMailTemplates::wrap('Enregistrement de votre contrat', $inner, 'success');
    }
    return '<!DOCTYPE html><html lang="fr"><body style="margin:0;padding:24px;background:#e8eef8;font-family:Segoe UI,Arial,sans-serif;">'
        . '<div style="max-width:640px;margin:0 auto;background:#fff;border-radius:18px;padding:28px;">' . $inner . '</div></body></html>';
}

function pf_terrain_contrat_key(string $raw): string
{
    $value = strtolower(trim($raw));
    return isset(pf_terrain_contrats()[$value]) ? $value : '';
}

/** @return array<string,string> */
function pf_terrain_secteurs(): array
{
    return array(
        'tshangu' => 'Tshangu',
        'mont-amba' => 'Mont-Amba',
        'funa' => 'Funa',
        'lukunga' => 'Lukunga',
    );
}

function pf_terrain_secteur_key(string $raw): string
{
    $value = strtolower(trim($raw));
    $value = strtr($value, array('é' => 'e', 'è' => 'e', 'ê' => 'e'));
    $value = (string) preg_replace('/\s+/', '-', $value);
    if ($value === 'montamba') {
        $value = 'mont-amba';
    }
    return isset(pf_terrain_secteurs()[$value]) ? $value : '';
}

/** @return array<string,string> secteur => code AT */
function pf_terrain_chefs(): array
{
    $dir = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/generated/jobs';
    $out = array();
    foreach (glob($dir . '/AT-*.json') ?: array() as $file) {
        $row = json_decode((string) @file_get_contents($file), true);
        if (!is_array($row)) {
            continue;
        }
        $code = strtoupper(trim((string) ($row['code'] ?? '')));
        $key = pf_terrain_secteur_key((string) ($row['chef_secteur'] ?? ''));
        if (!preg_match('/^AT-\d{3}-\d{3}$/', $code) || $key === '' || isset($out[$key])) {
            continue;
        }
        $out[$key] = $code;
    }
    return $out;
}

/** @return list<string> */
function pf_terrain_agents_du_secteur(string $key, string $except): array
{
    $dir = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/generated/jobs';
    $out = array();
    $except = strtoupper(trim($except));
    foreach (glob($dir . '/AT-*.json') ?: array() as $file) {
        $row = json_decode((string) @file_get_contents($file), true);
        if (!is_array($row) || empty($row['agent_valide'])) {
            continue;
        }
        $st = strtolower(trim((string) ($row['status'] ?? '')));
        if (in_array($st, array('rejete', 'rejeté', 'refuse', 'refusé', 'rejected', 'non_retenu', 'non-retenu'), true)) {
            continue;
        }
        $code = strtoupper(trim((string) ($row['code'] ?? '')));
        if (!preg_match('/^AT-\d{3}-\d{3}$/', $code) || $code === $except || isset($out[$code])) {
            continue;
        }
        $blocs = is_array($row['agent_blocs'] ?? null) ? $row['agent_blocs'] : array();
        $in = false;
        foreach ($blocs as $bloc) {
            if (pf_terrain_secteur_key((string) $bloc) === $key) {
                $in = true;
                break;
            }
        }
        if ($in) {
            $out[$code] = true;
        }
    }
    return array_keys($out);
}

function pf_terrain_work_push(string $agent, string $body, string $id): void
{
    try {
        pf_sub_require('includes/PfWorkNotif.php');
    } catch (Throwable $e) {
    }
    if (!class_exists('PfWorkNotif', false)) {
        return;
    }
    try {
        PfWorkNotif::push($agent, 'Chef de secteur', $body, $id);
    } catch (Throwable $e) {
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && (string) ($_POST['ajax'] ?? '') === 'chef_retrait') {
    header('Content-Type: application/json; charset=utf-8');
    $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
    $names = pf_terrain_secteurs();
    if (!preg_match('/^AT-\d{3}-\d{3}$/', $code)) {
        echo json_encode(array('success' => false, 'message' => 'Agent introuvable.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $dir = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/generated/jobs';
    $path = $dir . '/' . $code . '.json';
    $row = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;
    if (!is_array($row)) {
        echo json_encode(array('success' => false, 'message' => 'Dossier introuvable.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $key = pf_terrain_secteur_key((string) ($row['chef_secteur'] ?? ''));
    if ($key === '') {
        echo json_encode(array('success' => false, 'message' => 'Cet agent n’est pas chef de secteur.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    unset($row['chef_secteur']);
    $row['chef_secteur_retire_at'] = date('c');
    $saved = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($saved === false || @file_put_contents($path, $saved, LOCK_EX) === false) {
        echo json_encode(array('success' => false, 'message' => 'Retrait impossible.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $stamp = date('YmdHis');
    $nom = $names[$key];
    pf_terrain_work_push(
        $code,
        'L’agence Paisible Fly vient de vous retirer vos fonctions de chef des agents. Si cette décision ne vous a pas été communiquée en présentiel, veuillez contacter l’agence.',
        'chef-off:' . $code . ':' . $stamp
    );
    foreach (pf_terrain_agents_du_secteur($key, $code) as $peer) {
        pf_terrain_work_push(
            $peer,
            'L’agence vient de retirer les fonctions de votre chef ' . $code . ' pour le secteur de ' . $nom . '. Il n’est plus votre chef à ce jour.',
            'chef-off:' . $code . ':' . $peer . ':' . $stamp
        );
    }
    echo json_encode(array('success' => true, 'chef' => ''), JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && (string) ($_POST['ajax'] ?? '') === 'chef_secteur') {
    header('Content-Type: application/json; charset=utf-8');
    $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
    $key = pf_terrain_secteur_key((string) ($_POST['secteur'] ?? ''));
    $names = pf_terrain_secteurs();
    if (!preg_match('/^AT-\d{3}-\d{3}$/', $code) || $key === '') {
        echo json_encode(array('success' => false, 'message' => 'Secteur introuvable.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $dir = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/generated/jobs';
    $path = $dir . '/' . $code . '.json';
    $row = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;
    if (!is_array($row)) {
        echo json_encode(array('success' => false, 'message' => 'Dossier introuvable.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $holder = '';
    foreach (pf_terrain_chefs() as $secteur => $owner) {
        if ($secteur === $key && $owner !== $code) {
            $holder = $owner;
            break;
        }
    }
    if ($holder !== '') {
        echo json_encode(array(
            'success' => false,
            'message' => 'Désolé, il existe déjà un chef pour le secteur de ' . $names[$key] . ' (' . $holder . '). Veuillez choisir une autre option disponible.',
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $previous = pf_terrain_secteur_key((string) ($row['chef_secteur'] ?? ''));
    $row['chef_secteur'] = $key;
    $row['chef_secteur_at'] = date('c');
    @file_put_contents($path, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    if ($previous !== $key) {
        $stamp = date('YmdHis');
        $nom = $names[$key];
        pf_terrain_work_push(
            $code,
            'L’agence Paisible Fly vient de vous nommer chef des agents du secteur de ' . $nom . '.',
            'chef-on:' . $code . ':' . $stamp
        );
        foreach (pf_terrain_agents_du_secteur($key, $code) as $peer) {
            pf_terrain_work_push(
                $peer,
                'L’agence vient de désigner ' . $code . ' comme votre chef pour le secteur de ' . $nom . '.',
                'chef-on:' . $code . ':' . $peer . ':' . $stamp
            );
        }
    }
    echo json_encode(array(
        'success' => true,
        'chef' => $key,
        'message' => $names[$key] . ' est réservé à ' . $code . '.',
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && (string) ($_POST['ajax'] ?? '') === 'contrat') {
    header('Content-Type: application/json; charset=utf-8');
    $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
    $key = pf_terrain_contrat_key((string) ($_POST['type'] ?? ''));
    $labels = pf_terrain_contrats();
    if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $code) || $key === '') {
        echo json_encode(array('success' => false, 'message' => 'Choix introuvable.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $dir = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/generated/jobs';
    $path = $dir . '/' . $code . '.json';
    $row = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;
    if (!is_array($row)) {
        echo json_encode(array('success' => false, 'message' => 'Dossier introuvable.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $row['contrat_paiement'] = $key;
    $row['contrat_paiement_at'] = date('c');
    $saved = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($saved === false || @file_put_contents($path, $saved, LOCK_EX) === false) {
        echo json_encode(array('success' => false, 'message' => 'Enregistrement impossible.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
    $nom = trim((string) ($pl['nom_complet'] ?? ''));
    $email = '';
    foreach (array($row, $pl) as $bag) {
        foreach (array('email', 'mail', 'e_mail', 'courriel') as $mailKey) {
            $try = trim((string) ($bag[$mailKey] ?? ''));
            if ($try !== '' && filter_var($try, FILTER_VALIDATE_EMAIL)) {
                $email = $try;
                break 2;
            }
        }
    }
    $phrase = pf_terrain_contrat_phrase($key);
    $whoId = (string) ($_SESSION['pf_admin_user_id'] ?? '');
    $whoName = trim((string) ($_SESSION['pf_admin_name'] ?? ''));
    if ($whoName === '') {
        $whoName = 'Admin';
    }
    $stamp = date('YmdHis');
    try {
        pf_sub_require('includes/PfAdminNotif.php');
    } catch (Throwable $e) {
    }
    if (class_exists('PfAdminNotif', false)) {
        try {
            PfAdminNotif::push(array(
                'id' => 'contrat:' . $code . ':' . $stamp,
                'type' => 'agent_contrat',
                'title' => 'Contrat enregistré',
                'body' => 'Vous venez d’enregistrer le contrat et la modalité de paiement pour l’agent ' . $code . '.',
                'action' => 'ouvrir_admin',
                'ref' => '/agents/terrain.php',
                'actor_id' => $whoId,
                'actor_name' => $whoName,
            ));
        } catch (Throwable $e) {
        }
    }
    try {
        pf_sub_require('includes/PfWorkNotif.php');
    } catch (Throwable $e) {
    }
    if (class_exists('PfWorkNotif', false)) {
        try {
            PfWorkNotif::push(
                $code,
                'Contrat enregistré',
                'L’administration de l’agence Paisible Fly vient d’enregistrer votre contrat dans sa base de données, avec la modalité de paiement indiquée sur le contrat.',
                'contrat:' . $code . ':' . $stamp
            );
        } catch (Throwable $e) {
        }
    }
    $mailOk = false;
    $mailNote = '';
    if ($email === '') {
        $mailNote = ' Aucune adresse e-mail n’est enregistrée pour cet agent.';
    } else {
        try {
            pf_sub_require('includes/PfMail.php');
        } catch (Throwable $e) {
        }
        if (class_exists('PfMail', false)) {
            try {
                PfMail::sendHtml(
                    $email,
                    $nom !== '' ? $nom : $code,
                    'Enregistrement du contrat de l’agent ' . $code,
                    pf_terrain_contrat_mail($nom, $code, $phrase)
                );
                $mailOk = true;
            } catch (Throwable $e) {
                $mailNote = ' L’e-mail n’a pas pu être envoyé.';
            }
        } else {
            $mailNote = ' L’e-mail n’a pas pu être envoyé.';
        }
    }
    $message = 'Le contrat de l’agent ' . $code . ' est enregistré. La modalité de paiement retenue est : ' . $labels[$key] . '.' . $mailNote;
    echo json_encode(array(
        'success' => true,
        'contrat' => $key,
        'label' => $labels[$key],
        'badge' => 'CDI - ' . $labels[$key],
        'message' => $message,
        'mail' => $mailOk,
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && (string) ($_POST['ajax'] ?? '') === 'parrainages') {
    header('Content-Type: application/json; charset=utf-8');
    $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
    echo json_encode(array('success' => true, 'items' => pf_terrain_parraines($code)), JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && (string) ($_POST['ajax'] ?? '') === 'agent_message') {
    header('Content-Type: application/json; charset=utf-8');
    $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
    $message = trim((string) ($_POST['message'] ?? ''));
    $dir = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/generated/jobs';
    $path = $dir . '/' . preg_replace('/[^A-Z0-9\-]/', '', $code) . '.json';
    $row = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;
    if (!is_array($row)) {
        echo json_encode(array('success' => false, 'message' => 'Dossier introuvable.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($message === '') {
        echo json_encode(array('success' => false, 'message' => 'Écrivez le message.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $savedName = '';
    $savedLabel = '';
    if (!empty($_FILES['fichier']['tmp_name']) && is_uploaded_file((string) $_FILES['fichier']['tmp_name'])) {
        $ext = strtolower((string) pathinfo((string) ($_FILES['fichier']['name'] ?? ''), PATHINFO_EXTENSION));
        $ext = preg_replace('/[^a-z0-9]/', '', $ext) ?: 'bin';
        $box = $dir . '/messages';
        if (!is_dir($box)) {
            @mkdir($box, 0755, true);
        }
        $savedName = preg_replace('/[^A-Z0-9\-]/', '', $code) . '-' . date('YmdHis') . '.' . $ext;
        $savedLabel = trim((string) ($_FILES['fichier']['name'] ?? ''));
        if (!@move_uploaded_file((string) $_FILES['fichier']['tmp_name'], $box . '/' . $savedName)) {
            $savedName = '';
            $savedLabel = '';
        }
    }
    $row['agent_messages'] = array(array(
        'message' => $message,
        'fichier' => $savedName,
        'nom' => $savedLabel,
        'at' => date('c'),
        'reponse' => !empty($_POST['ecrire']),
        'envoi_fichier' => !empty($_POST['fichier_agent']),
        'from' => 'agence',
    ));
    $row['agent_msg_replied'] = false;
    $row['agent_msg_opened'] = false;
    $row['agent_msg_reply'] = '';
    @file_put_contents($path, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    $msgNotifId = 'msg:' . $code . ':' . date('YmdHis');
    try {
        pf_sub_require('includes/PfWorkNotif.php');
    } catch (Throwable $e) {
    }
    if (class_exists('PfWorkNotif', false)) {
        try {
            PfWorkNotif::push(
                $code,
                'Nouveau message',
                'Vous avez un nouveau message de la part de l\'Agence Paisible Fly vérifiez votre icône de message.',
                $msgNotifId
            );
            $row['work_msg_notifs'] = array($msgNotifId);
            @file_put_contents($path, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
        } catch (Throwable $e) {
        }
    }
    $pl = is_array($row['payload'] ?? null) ? $row['payload'] : array();
    $nom = trim((string) ($pl['nom_complet'] ?? ''));
    $email = trim((string) ($pl['email'] ?? ''));
    $tel = trim((string) ($pl['telephone'] ?? ($pl['whatsapp'] ?? ($pl['tel'] ?? ''))));
    $sent = false;
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $sent = pf_terrain_mail($email, $nom, $code);
    }
    $smsOk = false;
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $smsLib = $root . '/includes/PfInfobip.php';
    if ($tel !== '' && is_file($smsLib)) {
        require_once $smsLib;
        if (class_exists('PfInfobip', false)) {
            $cfg = array();
            if (is_file($root . '/config/config.php')) {
                $loaded = @include $root . '/config/config.php';
                if (is_array($loaded)) {
                    $cfg = $loaded;
                }
            }
            $sms = PfInfobip::sendSms($tel, pf_terrain_sms($nom, $code), $cfg);
            $smsOk = !empty($sms['success']);
        }
    }
    $note = 'Message enregistré.';
    if ($sent && $smsOk) {
        $note = 'Message enregistré. Le mail et le SMS ont été envoyés.';
    } elseif ($sent) {
        $note = 'Message enregistré. Le mail a été envoyé.';
    } elseif ($smsOk) {
        $note = 'Message enregistré. Le SMS a été envoyé.';
    }
    echo json_encode(array(
        'success' => true,
        'message' => $note,
        'echange' => pf_terrain_echange($row),
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

if ((string) ($_GET['ajax'] ?? '') === 'agent_echange') {
    header('Content-Type: application/json; charset=utf-8');
    $code = strtoupper(trim((string) ($_GET['code'] ?? '')));
    $path = pf_terrain_jobs_dir() . '/' . preg_replace('/[^A-Z0-9\-]/', '', $code) . '.json';
    $row = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;
    if (!is_array($row)) {
        echo json_encode(array('success' => false, 'message' => 'Dossier introuvable.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo json_encode(array('success' => true, 'echange' => pf_terrain_echange($row)), JSON_UNESCAPED_UNICODE);
    exit;
}

if ((string) ($_GET['ajax'] ?? '') === 'agent_fichier') {
    $code = strtoupper(trim((string) ($_GET['code'] ?? '')));
    $kind = (string) ($_GET['kind'] ?? '');
    $pathJson = pf_terrain_jobs_dir() . '/' . preg_replace('/[^A-Z0-9\-]/', '', $code) . '.json';
    $row = is_file($pathJson) ? json_decode((string) @file_get_contents($pathJson), true) : null;
    if (!is_array($row) || !in_array($kind, array('publie', 'reponse'), true)) {
        http_response_code(404);
        exit;
    }
    $echange = pf_terrain_echange($row);
    $file = $kind === 'publie' ? (string) $echange['publie_fichier'] : (string) $echange['reponse_fichier'];
    $label = $kind === 'publie' ? (string) $echange['publie_nom'] : (string) $echange['reponse_nom'];
    $path = pf_terrain_message_path($file);
    if ($path === '') {
        http_response_code(404);
        exit;
    }
    $safeName = str_replace(array('"', "\r", "\n"), '', $label !== '' ? $label : $file);
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $safeName . '"');
    header('Content-Length: ' . (string) filesize($path));
    readfile($path);
    exit;
}

function pf_terrain_wa_digits(string $raw): string
{
    $digits = preg_replace('/\D+/', '', $raw) ?? '';
    if (strpos($digits, '00') === 0) {
        $digits = substr($digits, 2);
    }
    if (strlen($digits) === 10 && $digits[0] === '0') {
        $digits = '243' . substr($digits, 1);
    } elseif (strlen($digits) === 9 && ($digits[0] === '8' || $digits[0] === '9')) {
        $digits = '243' . $digits;
    }
    if (strlen($digits) < 8 || strlen($digits) > 15) {
        return '';
    }
    return $digits;
}

function pf_terrain_agent_phone(array $row): string
{
    $bags = array($row);
    if (is_array($row['payload'] ?? null)) {
        $bags[] = $row['payload'];
    }
    if (is_array($row['work_compte'] ?? null)) {
        $bags[] = $row['work_compte'];
    }
    foreach ($bags as $bag) {
        if (!is_array($bag)) {
            continue;
        }
        foreach (array('whatsapp', 'telephone', 'tel', 'phone', 'mobile') as $key) {
            $digits = pf_terrain_wa_digits((string) ($bag[$key] ?? ''));
            if ($digits !== '') {
                return $digits;
            }
        }
    }
    return '';
}

/** Même ligne que la discussion ouverte dans WhatsApp admin. */
function pf_terrain_wa_route(string $phone): array
{
    $waId = $phone;
    $line = '991454144062564';
    $root = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/');
    $file = $root . '/includes/PfWhatsAppMeta.php';
    if (!is_file($file)) {
        return array('wa_id' => $waId, 'phone_number_id' => $line);
    }
    require_once $file;
    if (!class_exists('PfWhatsAppMeta', false) || !method_exists('PfWhatsAppMeta', 'loadInbox')) {
        return array('wa_id' => $waId, 'phone_number_id' => $line);
    }
    $box = PfWhatsAppMeta::loadInbox();
    $rows = is_array($box['conversations'] ?? null) ? $box['conversations'] : array();
    $tail = substr($phone, -9);
    foreach ($rows as $c) {
        if (!is_array($c)) {
            continue;
        }
        $id = preg_replace('/\D+/', '', (string) ($c['wa_id'] ?? '')) ?: '';
        if ($id === '' || ($id !== $phone && substr($id, -9) !== $tail)) {
            continue;
        }
        $waId = $id;
        $found = preg_replace('/\D+/', '', (string) ($c['phone_number_id'] ?? '')) ?: '';
        if ($found !== '') {
            $line = $found;
        }
        break;
    }
    return array('wa_id' => $waId, 'phone_number_id' => $line);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && (string) ($_POST['ajax'] ?? '') === 'whatsapp') {
    header('Content-Type: application/json; charset=utf-8');
    $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
    $message = trim((string) ($_POST['message'] ?? ''));
    if (!preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $code)) {
        echo json_encode(array('success' => false, 'message' => 'Agent introuvable.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($message === '') {
        echo json_encode(array('success' => false, 'message' => 'Écrivez le message.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (function_exists('mb_strlen') && mb_strlen($message, 'UTF-8') > 1000) {
        echo json_encode(array('success' => false, 'message' => 'Le message est trop long.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $dir = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/generated/jobs';
    $path = $dir . '/' . $code . '.json';
    $row = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;
    if (!is_array($row)) {
        echo json_encode(array('success' => false, 'message' => 'Dossier introuvable.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $phone = pf_terrain_agent_phone($row);
    if ($phone === '') {
        echo json_encode(array('success' => false, 'message' => 'Aucun numéro n’est enregistré sur le dossier de cet agent.'), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $route = pf_terrain_wa_route($phone);
    echo json_encode(array(
        'success' => true,
        'wa_id' => $route['wa_id'],
        'phone_number_id' => $route['phone_number_id'],
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

$pfTerrain = pf_terrain_agents();
$pfChefs = pf_terrain_chefs();
$pfTerrainJson = json_encode($pfTerrain, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS);
$pfChefsJson = json_encode($pfChefs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS);
if ($pfChefsJson === false) {
    $pfChefsJson = '{}';
}
if ($pfTerrainJson === false) {
    $pfTerrainJson = '{}';
}
require dirname(__DIR__) . '/layout/header.php';
$pfLoaderFile = rtrim(str_replace('\\', '/', pf_sub_site_root()), '/') . '/includes/pf-loader.php';
if (is_file($pfLoaderFile)) {
    require_once $pfLoaderFile;
}
?>
<style>
.ag-terrain{position:relative;min-height:calc(100vh - 92px);margin:-.2rem -1rem -1.5rem;padding:1.2rem 1rem 2rem;overflow:hidden}
.ag-terrain-video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:0}
.ag-terrain-shade{position:absolute;inset:0;z-index:1;background:linear-gradient(160deg,rgba(7,18,48,.45),rgba(11,61,110,.28))}
.ag-terrain-in{position:relative;z-index:2}
.ag-blocs{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:1rem;width:100%}
.hub-bloc{--bloc-accent:#2563eb;position:relative;background:#fff;border-radius:1.35rem;border:1px solid #e8eef7;padding:1.2rem 1.05rem 1.05rem 1.2rem;min-height:112px;overflow:hidden;box-shadow:0 10px 26px rgba(15,40,80,.08);cursor:pointer}
.hub-bloc::before{content:'';position:absolute;left:0;top:0;bottom:0;width:5px;background:var(--bloc-accent)}
.hub-bloc-tag{position:absolute;top:0;left:0;padding:.3rem .7rem;border-radius:0 0 .85rem 0;font-size:.62rem;font-weight:900;letter-spacing:.08em;color:#fff;background:var(--bloc-accent)}
.hub-bloc-body{display:flex;align-items:center;gap:.75rem;margin-top:1.4rem}
.hub-bloc-ico{width:2.7rem;height:2.7rem;border-radius:.9rem;display:inline-flex;align-items:center;justify-content:center;font-size:1.25rem;color:var(--bloc-accent);background:#eff6ff}
.hub-bloc-label{flex:1;font-size:.95rem;font-weight:800;color:#0f172a;line-height:1.25}
.hub-bloc-num{margin-left:auto;min-width:1.6rem;text-align:right;font-size:1.65rem;font-weight:900;color:var(--bloc-accent);line-height:1}
.b-luk{--bloc-accent:#2563eb}
.b-mba{--bloc-accent:#059669}
.b-mba .hub-bloc-ico{background:#ecfdf5}
.b-tsh{--bloc-accent:#d97706}
.b-tsh .hub-bloc-ico{background:#fff7ed}
.b-fun{--bloc-accent:#e11d48}
.b-fun .hub-bloc-ico{background:#fff1f2}
.hub-bloc.is-on{outline:2px solid var(--bloc-accent);outline-offset:2px}
#modal-hub-list{display:none;position:fixed;inset:0;z-index:280;align-items:center;justify-content:center;padding:1rem}
#modal-hub-list.is-on{display:flex}
.hub-list-veil{position:absolute;inset:0;z-index:0;background:rgba(2,12,27,.55);backdrop-filter:blur(3px)}
.hub-list-panel{position:relative;z-index:2;width:min(640px,100%);max-height:min(82vh,720px);background:#fff;border-radius:1.15rem;box-shadow:0 24px 60px rgba(2,12,27,.28);display:flex;flex-direction:column;overflow:hidden}
.hub-list-head{padding:1rem 1.15rem .85rem;border-bottom:1px solid #e2e8f0;display:flex;align-items:flex-start;gap:.75rem}
.hub-list-head h3{margin:0;font-size:1.05rem;font-weight:900;color:#0b3d6e}
.hub-list-head p{margin:.2rem 0 0;font-size:.8rem;color:#64748b}
.hub-list-search-wrap{padding:.75rem 1rem;border-bottom:1px solid #e2e8f0}
.hub-list-search{width:100%;border:1px solid #cbd5e1;border-radius:10px;padding:.55rem .75rem;font-size:.9rem;font-weight:700}
.hub-list-close{margin-left:auto;color:#94a3b8;font-size:1.15rem;background:transparent;border:0;cursor:pointer}
.hub-list-body{overflow:auto;padding:.65rem .85rem .85rem;flex:1}
.hub-list-row{display:grid;grid-template-columns:1fr auto;gap:.35rem .75rem;padding:.7rem .75rem;border:1px solid #e2e8f0;border-radius:.75rem;margin-bottom:.5rem;background:#f8fafc;width:100%;text-align:left;font:inherit;cursor:pointer}
.hub-list-row:hover{border-color:#93c5fd;background:#eff6ff}
.hub-list-code{font-weight:900;color:#0b3d6e;font-size:.88rem}
.hub-list-name{font-weight:750;color:#0f172a}
.hub-list-meta{font-size:.74rem;color:#64748b;grid-column:1/-1}
.hub-list-open{font-size:.72rem;font-weight:800;color:#2563eb}
.hub-list-empty{text-align:center;color:#94a3b8;padding:1.5rem}
.ag-detail{display:none;background:rgba(255,255,255,.96);border-radius:1.15rem;padding:1rem 1.05rem 1.15rem;box-shadow:0 16px 40px rgba(15,23,42,.18)}
.ag-detail.is-on{display:block}
.ag-detail-head{display:flex;justify-content:space-between;gap:.75rem;align-items:center;margin-bottom:.8rem}
.ag-detail-head strong{color:#0b3d6e;font-size:1.05rem}
.ag-detail-head button{border:0;background:#0b3d6e;color:#fff;border-radius:.7rem;padding:.45rem .8rem;font-weight:800;cursor:pointer}
.ag-id{display:flex;gap:.75rem;align-items:center;margin-bottom:.8rem}
.ag-photo{border:0;padding:0;width:72px;height:72px;border-radius:1rem;overflow:hidden;cursor:zoom-in;box-shadow:0 8px 18px rgba(11,61,110,.18);background:#e2e8f0}
.ag-photo img{width:100%;height:100%;object-fit:cover;display:block}
.ag-zoom{display:none;position:fixed;inset:0;z-index:80;background:rgba(6,14,32,.84);align-items:center;justify-content:center}
.ag-zoom.is-on{display:flex}
.ag-zoom img{max-width:88vw;max-height:78vh;border-radius:1rem;transform-origin:center;box-shadow:0 24px 60px rgba(0,0,0,.4)}
.ag-zoom-bar{position:absolute;bottom:22px;display:flex;gap:8px}
.ag-zoom-bar button{border:0;background:#fff;color:#0b3d6e;border-radius:.7rem;min-width:44px;height:40px;font:inherit;font-weight:800;cursor:pointer}
.ag-id b{display:block;color:#0f172a}
.ag-id span{display:block;color:#64748b;font-size:.84rem}
.ag-dl{display:grid;grid-template-columns:8.5rem 1fr;gap:.35rem .6rem;margin:0}
.ag-dl dt{color:#64748b;font-size:.75rem;font-weight:800}
.ag-dl dd{margin:0;color:#0f172a;font-weight:700}
.ag-dl dd.is-actif{color:#15803d}
.ag-dl dd.is-inactif{color:#b91c1c}
.ag-live{display:inline-flex;align-items:center;gap:.4rem;color:#15803d;font-weight:800}
.ag-live i{width:.55rem;height:.55rem;border-radius:999px;background:#22c55e;box-shadow:0 0 0 0 rgba(34,197,94,.7);animation:ag-live 1.4s ease-out infinite}
@keyframes ag-live{70%{box-shadow:0 0 0 7px rgba(34,197,94,0)}}
.ag-body{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(220px,.85fr);gap:1.2rem 1.6rem;align-items:start}
.ag-msg label{display:block;font-weight:800;color:#0f172a;margin-bottom:.35rem}
.ag-msg textarea{width:100%;min-height:96px;border:2px solid #111;background:#d9d9d9;padding:.55rem .65rem;font:inherit;resize:vertical}
.ag-choice{display:grid;grid-template-columns:1fr 1fr;gap:.65rem;margin:.75rem 0}
.ag-choice label{display:flex;gap:.55rem;align-items:flex-start;margin:0;background:#f4f0ff;border:1px solid #e4def8;border-radius:.85rem;padding:.7rem .75rem;font-weight:500;cursor:pointer}
.ag-choice input{margin-top:.2rem;width:1rem;height:1rem;accent-color:#4f46e5}
.ag-choice b{display:block;color:#1e1b4b;font-size:.84rem}
.ag-choice span{display:block;margin-top:.15rem;color:#64748b;font-size:.72rem;font-weight:600;line-height:1.35}
.ag-msg textarea::placeholder{color:#4b5563}
.ag-file-row{display:flex;align-items:center;gap:.65rem;margin:.7rem 0 .75rem}
.ag-file-row > span:first-child{font-weight:800;color:#0f172a;white-space:nowrap}
.ag-file-slot{flex:1;min-height:2.15rem;background:#f4f7fb;border-radius:.35rem;color:#475569;font-size:.78rem;font-weight:650;display:flex;align-items:center;padding:0 .55rem;overflow:hidden}
.ag-msg .ag-file{display:inline-flex;align-items:center;gap:.35rem;margin:0;color:#0284c7;font-weight:800;font-size:.82rem;cursor:pointer;white-space:nowrap}
.ag-file input{display:none}
.ag-send{width:100%;border:0;background:#22c55e;color:#fff;font:inherit;font-weight:800;border-radius:.4rem;padding:.7rem .8rem;cursor:pointer}
.ag-msg-note{margin:.45rem 0 0;font-size:.82rem;font-weight:700;color:#166534}
@media(max-width:800px){.ag-body{grid-template-columns:1fr}}
.ag-docs{display:flex;flex-direction:column;gap:.55rem;margin-top:.9rem}
.ag-doc{display:flex;align-items:center;gap:.65rem;border:1px solid #dbeafe;border-radius:1rem;padding:.7rem .8rem;background:#f0f7ff}
.ag-doc.is-off{opacity:.65}
.ag-doc > i{width:2.5rem;height:2.5rem;border-radius:.8rem;display:inline-flex;align-items:center;justify-content:center;background:#e0f2fe;color:#0369a1;flex:none}
.ag-doc b{display:block;color:#0b3d6e;font-size:.86rem}
.ag-doc span{display:block;color:#64748b;font-size:.73rem;font-weight:600}
.ag-doc a{margin-left:auto;color:#0369a1;font-size:.75rem;font-weight:800;text-decoration:none;white-space:nowrap}
.ag-doc a.is-off{color:#94a3b8;pointer-events:none}
.ag-ex-btns{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.55rem;margin-top:.95rem}
.ag-ex-btn{border:0;border-radius:.85rem;padding:.72rem .55rem;font:inherit;font-weight:800;font-size:.8rem;cursor:pointer;color:#fff;background:#94a3b8;display:inline-flex;align-items:center;justify-content:center;gap:.4rem;box-shadow:0 8px 16px rgba(15,23,42,.08)}
.ag-ex-btn.c6,.ag-ex-btn.c1.is-on{background:linear-gradient(135deg,#f97316,#ea580c)}
.ag-ex-btn.c3.is-on{background:linear-gradient(135deg,#0f766e,#0b3d6e)}
.ag-ex-btn.c2{background:linear-gradient(135deg,#e879f9,#7c3aed 48%,#6d28d9);box-shadow:0 0 18px rgba(192,132,252,.95),0 0 34px rgba(124,58,237,.55),0 10px 18px rgba(76,29,149,.35)}
.ag-parrain-n{display:inline-flex;align-items:center;justify-content:center;min-width:1.45rem;height:1.25rem;padding:0 .38rem;border-radius:999px;background:rgba(255,255,255,.28);font-size:.78rem;line-height:1;box-shadow:0 0 10px rgba(255,255,255,.45)}
.ag-ex-btn.c4{line-height:1.25;text-align:center}
.ag-ex-btn.c4.is-on{background:linear-gradient(135deg,#475569,#1e293b)}
.ag-contrat-go{width:100%;margin-top:.55rem;border:0;border-radius:.8rem;padding:.72rem .6rem;font:inherit;font-weight:800;color:#fff;background:#0b3d6e;cursor:pointer}
.ag-ex-btn.c5{background:linear-gradient(135deg,#0ea5e9,#0369a1)}
.ag-ex-btn.c7{background:linear-gradient(135deg,#1d4ed8,#0b3d6e)}
.ag-parrain{position:fixed;inset:0;z-index:80;display:none;align-items:center;justify-content:center;padding:1.2rem;background:rgba(8,18,40,.48)}
.ag-parrain.is-on{display:flex}
.ag-parrain-card{position:relative;width:min(42rem,100%);max-height:min(78vh,640px);overflow:auto;background:#fff;border-radius:1.35rem;padding:1.15rem 1.15rem 1rem;box-shadow:0 28px 70px rgba(15,23,42,.28)}
.ag-parrain-head{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,.9fr) minmax(0,.8fr);align-items:start;gap:.4rem;padding-right:2.4rem}
.ag-parrain-head h3{margin:0;font-size:1.02rem;color:#0f172a}
.ag-parrain-head h3:nth-child(2),.ag-parrain-head h3:nth-child(3){text-align:center}
.ag-parrain-card p{margin:.2rem 0 .15rem;color:#64748b;font-size:.84rem}
.ag-parrain-x{position:absolute;top:.7rem;right:.7rem;z-index:3;width:1.85rem;height:1.85rem;border:0;border-radius:999px;background:#ef4444;color:#fff;font-size:1.05rem;font-weight:800;line-height:1;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;box-shadow:0 6px 14px rgba(239,68,68,.35)}
.ag-parrain-one{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,.9fr) minmax(0,.8fr);align-items:center;gap:.4rem;padding:.72rem 0;border-top:1px solid #e8eef7}
.ag-parrain-name{border:0;background:transparent;padding:0;text-align:left;font:inherit;font-weight:800;color:#0f172a;cursor:pointer}
.ag-parrain-name:hover{color:#1d4ed8;text-decoration:underline}
.ag-parrain-meta{display:block;margin-top:.15rem;color:#64748b;font-size:.78rem;font-weight:600}
.ag-parrain-dot{width:.85rem;height:.85rem;border-radius:999px;justify-self:center}
.ag-parrain-dot.rouge{background:#ef4444}
.ag-parrain-dot.orange{background:#f59e0b}
.ag-parrain-dot.vert{background:#22c55e}
.ag-parrain-co{text-align:center;font-size:.92rem;font-weight:800}
.ag-parrain-co.is-actif{color:#16a34a}
.ag-parrain-co.is-inactif{color:#dc2626}
.ag-parrain-empty{margin:.8rem 0 0;color:#64748b}
.ag-chef{position:fixed;inset:0;z-index:85;display:none;align-items:center;justify-content:center;padding:1.2rem;background:rgba(8,18,40,.48)}
.ag-chef.is-on{display:flex}
.ag-chef-card{position:relative;width:min(22rem,100%);background:#fff;border-radius:1.2rem;padding:1.05rem 1rem .9rem;box-shadow:0 24px 60px rgba(15,23,42,.28)}
.ag-chef-card h3{margin:0 1.6rem .2rem 0;font-size:1.02rem;color:#0f172a}
.ag-chef-card > p{margin:.15rem 0 .7rem;color:#64748b;font-size:.82rem}
.ag-chef-one{width:100%;display:flex;align-items:center;justify-content:space-between;gap:.6rem;margin:0 0 .45rem;border:1px solid #dbe3ef;border-radius:.8rem;background:#f8fafc;padding:.7rem .8rem;font:inherit;font-weight:800;color:#0f172a;cursor:pointer;text-align:left}
.ag-chef-one.is-mine{background:#0b3d6e;border-color:#0b3d6e;color:#fff}
.ag-chef-one.is-taken{background:#f1f5f9;color:#64748b}
.ag-chef-one small{font-weight:700;font-size:.72rem}
.ag-chef-note{min-height:2.6rem;margin:.35rem 0 0;font-size:.82rem;font-weight:700;color:#b91c1c}
.ag-chef-note.is-ok{color:#166534}
.ag-chef-ask{margin:0 1.4rem .9rem 0;color:#0f172a;font-size:.95rem;font-weight:750;line-height:1.45}
.ag-chef-actions{display:grid;grid-template-columns:1fr 1fr;gap:.55rem}
.ag-chef-actions button{border:0;border-radius:.8rem;padding:.72rem .6rem;font:inherit;font-weight:800;color:#fff;cursor:pointer}
.ag-chef-actions .is-yes{background:#b91c1c}
.ag-chef-actions .is-no{background:#64748b}
#pf-load.pf-ld-overlay{display:none;z-index:100000}
#pf-load.pf-ld-overlay.is-on{display:flex}
@media(max-width:640px){
.ag-ex-btns{grid-template-columns:1fr}
.ag-ex-btn.c1{order:1}
.ag-ex-btn.c2{order:2}
.ag-ex-btn.c3{order:3}
.ag-ex-btn.c4{order:4}
.ag-ex-btn.c7{order:5}
.ag-ex-btn.c5{order:6}
.ag-ex-btn.c6{order:7}
}
.ag-io-grid{display:grid;grid-template-columns:1fr 1fr;gap:.75rem;margin-top:.95rem}
.ag-io{background:#fff;border:1px solid #e2e8f0;border-radius:1rem;padding:.85rem .95rem;position:relative;overflow:hidden}
.ag-io::before{content:'';position:absolute;left:0;right:0;top:0;height:3px}
.ag-io.files::before{background:linear-gradient(90deg,#38bdf8,#7c3aed)}
.ag-io.msgs::before{background:linear-gradient(90deg,#34d399,#0d9488)}
.ag-io-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:.65rem}
.ag-io h4{margin:0;color:#0b3d6e;font-size:.95rem}
.ag-io.msgs h4{color:#065f46;margin:0 0 .65rem}
.ag-io-dl{display:inline-flex;align-items:center;gap:.35rem;border-radius:999px;padding:.28rem .7rem;background:#e0f2fe;color:#0369a1;font-size:.68rem;font-weight:850;text-decoration:none}
.ag-io-dl.is-off{background:#f1f5f9;color:#94a3b8;pointer-events:none}
.ag-io .lab{margin:0 0 .25rem;font-size:.72rem;font-weight:800;color:#475569}
.ag-io .muted{margin:0 0 .65rem;font-size:.82rem;color:#94a3b8;font-weight:650}
.ag-io .muted:last-child{margin-bottom:0}
.ag-io-preview{border:1px solid #d1fae5;border-radius:.75rem;padding:.65rem .75rem;background:#f8fafc;margin-bottom:.7rem}
.ag-io-preview small{display:block;font-size:.68rem;font-weight:800;color:#94a3b8;margin-bottom:.2rem}
.ag-io-preview p{margin:0;font-size:.86rem;color:#334155;font-weight:700;white-space:pre-wrap}
.ag-io-proofs{margin:0 0 .65rem;padding:0;list-style:none}
.ag-io-proofs a{color:#0369a1;font-size:.82rem;font-weight:750}
@media(max-width:800px){.ag-io-grid{grid-template-columns:1fr}}
@media(max-width:900px){.ag-blocs{grid-template-columns:1fr}}
.ag-terrain.is-board{background:#e7e9f8;overflow:visible}
.ag-terrain.is-board .ag-terrain-video,.ag-terrain.is-board .ag-terrain-shade{display:none}
.ag-detail.is-sv{background:transparent;box-shadow:none;padding:0;border-radius:0}
.sv{color:#1e2433;padding:.15rem .15rem 1.2rem}
.sv-back{border:0;background:transparent;color:#6d7690;font:inherit;font-weight:800;font-size:.82rem;cursor:pointer;padding:0 0 .85rem}
.sv-hero-wrap{position:relative;margin:0 0 .15rem}
.sv-hero{display:flex;align-items:center;gap:1.4rem;background:linear-gradient(180deg,#2c354a 0%,#1a2133 100%);color:#fff;border-radius:28px;padding:1.15rem 1.35rem 1.15rem 1.2rem;box-shadow:0 22px 40px rgba(28,36,64,.16)}
.sv-who{display:flex;align-items:center;gap:.9rem;min-width:0;flex:1.15}
.sv-avatar{position:relative;width:78px;height:78px;border-radius:50%;flex:none;display:flex;align-items:center;justify-content:center;background:transparent;animation:sv-aura 2.4s ease-in-out infinite}
.sv-avatar::before{content:"";position:absolute;inset:0;border-radius:50%;background:conic-gradient(from 210deg,#8af4ff 0 26%,#7dffb2 26% 48%,#ff4fd8 48% 72%,rgba(255,255,255,.2) 72% 100%);animation:sv-spin 2.8s linear infinite}
.sv-avatar img,.sv-avatar > span{position:relative;z-index:1;width:66px;height:66px;border-radius:50%;display:flex;align-items:center;justify-content:center;object-fit:cover;background:#243049;color:#fff;font-weight:800;font-size:1.35rem}
.sv-name{display:flex;align-items:center;gap:.45rem;font-size:1.22rem;font-weight:800;letter-spacing:-.02em}
.sv-pin{width:1.15rem;height:1.15rem;border-radius:.35rem;display:inline-flex;align-items:center;justify-content:center;background:#ff4f9a;color:#fff;font-size:.62rem;box-shadow:0 0 10px rgba(255,79,154,.65)}
.sv-role{margin-top:.12rem;color:#aeb6c9;font-size:.78rem;font-weight:650}
.sv-meta{margin-top:.28rem;color:#8b93a7;font-size:.72rem;font-weight:650}
.sv-metric{display:flex;flex-direction:column;align-items:center;gap:.35rem;min-width:4.2rem}
.sv-metric b{font-size:2.7rem;line-height:.9;font-weight:800;letter-spacing:-.04em}
.sv-metric b.sv-money{font-size:1.55rem;letter-spacing:-.03em;white-space:nowrap}
.sv-metric > span,.sv-att > span{font-size:.62rem;font-weight:800;letter-spacing:.12em;color:#9aa3b5}
.sv-bars{display:flex;align-items:flex-end;gap:5px;height:46px}
.sv-bars i{display:block;width:6px;height:100%;border-radius:7px;background:linear-gradient(180deg,#d8ff8a,#3dffb0);box-shadow:0 0 10px rgba(80,255,170,.85);transform-origin:bottom;animation:sv-freq .9s ease-in-out infinite}
.sv-bars i:nth-child(1){animation-duration:.52s}
.sv-bars i:nth-child(2){animation-duration:.74s;animation-delay:-.18s}
.sv-bars i:nth-child(3){animation-duration:.61s;animation-delay:-.4s}
.sv-bars i:nth-child(4){animation-duration:.88s;animation-delay:-.12s}
.sv-bars i:nth-child(5){animation-duration:.47s;animation-delay:-.33s}
.sv-bars i:nth-child(6){animation-duration:.7s;animation-delay:-.55s}
.sv-bars i:nth-child(7){animation-duration:.58s;animation-delay:-.26s}
@keyframes sv-freq{0%,100%{transform:scaleY(.18)}30%{transform:scaleY(1)}62%{transform:scaleY(.42)}80%{transform:scaleY(.78)}}
@keyframes sv-spin{to{transform:rotate(360deg)}}
@keyframes sv-aura{0%,100%{box-shadow:0 0 0 6px rgba(90,220,255,.18),0 0 18px rgba(90,220,255,.6)}40%{box-shadow:0 0 0 9px rgba(125,255,178,.22),0 0 28px rgba(80,255,170,.8)}70%{box-shadow:0 0 0 7px rgba(255,79,216,.22),0 0 26px rgba(255,79,216,.65)}}
@media (prefers-reduced-motion: reduce){
  .sv-avatar,.sv-avatar::before,.sv-bars i,.sv-donut,.sv-stat,.sv-stat-ico,.sv-stat-ico i,.sv-contact.sv-wa{animation:none}
  .sv-bars i:nth-child(odd){transform:scaleY(.45)}
  .sv-bars i:nth-child(even){transform:scaleY(.85)}
}
.sv-donut{width:58px;height:58px;border-radius:50%;background:conic-gradient(#ff4fd8 0 74%,#3a3148 74% 100%);box-shadow:0 0 16px rgba(255,79,216,.55);position:relative;animation:sv-spin 3.2s linear infinite,sv-notes 2.2s ease-in-out infinite}
@keyframes sv-notes{0%,100%{box-shadow:0 0 14px rgba(255,79,216,.45)}50%{box-shadow:0 0 24px rgba(255,79,216,.85)}}
.sv-donut::after{content:'';position:absolute;inset:9px;border-radius:50%;background:#1a2133}
.sv-all{position:absolute;right:-58px;top:50%;transform:translateY(-50%);width:78px;min-height:92px;border:0;border-radius:22px;background:linear-gradient(180deg,#ddd2ff,#c4b4f6);color:#6d5cae;box-shadow:0 14px 26px rgba(120,100,190,.22);display:flex;flex-direction:column;align-items:center;justify-content:center;gap:.35rem;font:inherit;font-size:.58rem;font-weight:800;letter-spacing:.06em;line-height:1.15;cursor:pointer}
.sv-all i{font-size:1.15rem}
.sv-grid{display:grid;grid-template-columns:minmax(0,.9fr) minmax(0,1.15fr) minmax(0,1.15fr);gap:1rem;align-items:stretch;margin-top:1.35rem}
.sv-help h2{margin:.35rem 0 .45rem;font-size:1.55rem;letter-spacing:-.03em;color:#1b2437}
.sv-help p{margin:0;color:#8b93a7;font-size:.92rem;line-height:1.45;max-width:18rem}
.sv-contact{margin-top:1rem;border:0;background:#4c6fff;color:#fff;font:inherit;font-weight:800;border-radius:14px;padding:.72rem 1rem;cursor:pointer;box-shadow:0 10px 18px rgba(76,111,255,.28)}
.sv-contact.sv-wa{display:inline-flex;align-items:center;justify-content:center;gap:.45rem;background:linear-gradient(180deg,#3ee87a,#149444);box-shadow:0 10px 18px rgba(20,148,68,.32);animation:sv-wa 2.2s ease-in-out infinite}
.sv-contact.sv-wa i{font-size:1.05rem}
@keyframes sv-wa{0%,100%{box-shadow:0 8px 16px rgba(37,211,102,.32),0 0 0 0 rgba(37,211,102,.2)}50%{box-shadow:0 14px 26px rgba(37,211,102,.5),0 0 20px rgba(37,211,102,.7);transform:translateY(-1px)}}
.sv-contact.sv-contrat{display:block;margin-top:.45rem;background:#334155;box-shadow:0 10px 18px rgba(51,65,85,.22);animation:none}
.ag-wa-card{width:min(26rem,100%)}
.ag-wa-card textarea{width:100%;min-height:8.5rem;margin-top:.35rem;resize:vertical;border:1px solid #dbe3ef;border-radius:.85rem;padding:.75rem .8rem;font:inherit;color:#0f172a;box-sizing:border-box}
.ag-wa-send{margin-top:.75rem;width:100%;border:0;border-radius:.85rem;background:#128c4a;color:#fff;font:inherit;font-weight:800;padding:.78rem 1rem;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:.45rem;box-shadow:0 10px 18px rgba(18,140,74,.28)}
.sv-hours{display:block;margin-top:.55rem;color:#a0a8bb;font-size:.75rem;font-weight:650}
.sv-card{background:#fff;border-radius:22px;padding:1rem 1rem .85rem;box-shadow:0 16px 34px rgba(40,50,90,.06)}
.sv-card-h{display:flex;justify-content:space-between;align-items:center;color:#9aa3b5;font-size:.68rem;font-weight:800;letter-spacing:.12em}
.sv-card-h em{font-style:normal;letter-spacing:0;font-weight:700}
.sv-stats{display:grid;grid-template-columns:1fr 1fr;gap:.7rem;height:100%}
.sv-stat{position:relative;overflow:hidden;display:flex;flex-direction:column;align-items:center;text-align:center;background:#fff;border-radius:22px;padding:1.15rem .55rem 4.1rem;box-shadow:0 14px 28px rgba(40,70,140,.08)}
.sv-stat-ico{position:relative;z-index:1;width:54px;height:54px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;color:#fff;font-size:1.15rem}
.sv-stat-ico i{animation:sv-ico 2.4s ease-in-out infinite}
.sv-stat b{position:relative;z-index:1;display:block;margin-top:.85rem;font-size:2.55rem;line-height:.9;letter-spacing:-.04em;font-weight:800}
.sv-stat small{position:relative;z-index:1;display:block;margin-top:.55rem;font-size:.92rem;font-weight:800;letter-spacing:-.02em}
.sv-stat::after{content:'';position:absolute;left:0;right:0;bottom:0;height:68px;background-repeat:no-repeat;background-position:center bottom;background-size:100% 68px}
.sv-stat.is-clients{animation:sv-card-blue 2.6s ease-in-out infinite}
.sv-stat.is-clients .sv-stat-ico{background:linear-gradient(180deg,#5b9bff,#1d4ed8);animation:sv-glow-blue 2.2s ease-in-out infinite}
.sv-stat.is-clients b,.sv-stat.is-clients small{color:#102047}
.sv-stat.is-clients::after{background-image:url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 240 68' preserveAspectRatio='none'><path d='M0 34C46 12 86 50 132 26C174 6 208 30 240 16V68H0Z' fill='%2393c5fd'/><path d='M0 46C58 28 104 58 162 40C198 28 222 46 240 36V68H0Z' fill='%233b82f6'/></svg>")}
.sv-stat.is-payes{animation:sv-card-green 2.8s ease-in-out infinite}
.sv-stat.is-payes .sv-stat-ico{background:linear-gradient(160deg,#b6ff62,#22c55e 58%,#16a34a);animation:sv-glow-green 2.2s ease-in-out infinite}
.sv-stat.is-payes .sv-stat-ico i{animation-delay:-.6s}
.sv-stat.is-payes b{color:#16a34a}
.sv-stat.is-payes b::after{content:'';display:block;width:2.4rem;height:2px;margin:.42rem auto 0;border-radius:2px;background:#16a34a;box-shadow:0 0 8px rgba(22,163,74,.75)}
.sv-stat.is-payes small{color:#15244a}
.sv-stat.is-payes::after{background-image:url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 240 68' preserveAspectRatio='none'><path d='M0 36C50 14 92 52 140 28C182 8 210 32 240 18V68H0Z' fill='%2386efac'/><path d='M0 48C62 30 108 60 168 42C202 30 224 48 240 38V68H0Z' fill='%2322c55e'/></svg>")}
@keyframes sv-glow-blue{0%,100%{box-shadow:0 0 0 6px rgba(59,130,246,.16),0 0 16px rgba(37,99,235,.45);transform:translateY(0) scale(1)}50%{box-shadow:0 0 0 11px rgba(147,197,253,.38),0 0 28px rgba(37,99,235,.9);transform:translateY(-2px) scale(1.06)}}
@keyframes sv-glow-green{0%,100%{box-shadow:0 0 0 6px rgba(34,197,94,.16),0 0 16px rgba(22,163,74,.45);transform:translateY(0) scale(1)}50%{box-shadow:0 0 0 11px rgba(134,239,172,.4),0 0 28px rgba(22,163,74,.9);transform:translateY(-2px) scale(1.06)}}
@keyframes sv-ico{0%,100%{transform:translateY(0) rotate(0)}50%{transform:translateY(-2px) rotate(-8deg)}}
@keyframes sv-card-blue{0%,100%{box-shadow:0 12px 26px rgba(37,99,235,.1)}50%{box-shadow:0 16px 34px rgba(37,99,235,.28),0 0 22px rgba(96,165,250,.45)}}
@keyframes sv-card-green{0%,100%{box-shadow:0 12px 26px rgba(22,163,74,.1)}50%{box-shadow:0 16px 34px rgba(22,163,74,.28),0 0 22px rgba(74,222,128,.45)}}
.sv-class{display:flex;align-items:center;gap:.65rem;border-radius:16px;padding:.72rem .75rem;margin-top:.55rem}
.sv-class.c-pink{background:#fff1f4}
.sv-class.c-mint{background:#eefbf3}
.sv-class.c-amber{background:#fff6e8}
.sv-class > i:first-child{width:1.7rem;height:1.7rem;border-radius:9px;display:inline-flex;align-items:center;justify-content:center;color:#fff;font-size:.75rem;flex:none}
.sv-class.c-pink > i:first-child{background:#ff5b7a}
.sv-class.c-mint > i:first-child{background:#3dcb7a}
.sv-class.c-amber > i:first-child{background:#f5a524}
.sv-class b{flex:1;font-size:.92rem;color:#1b2437}
.sv-class em{font-style:normal;color:#8b93a7;font-size:.78rem;font-weight:700}
.sv-class .fa-clock{color:#c5cad6}
.sv-kicker{margin:1.35rem 0 .65rem;color:#8b93a7;font-size:.68rem;font-weight:800;letter-spacing:.14em}
.sv-days{display:grid;grid-template-columns:repeat(auto-fill,minmax(158px,1fr));gap:.7rem}
.sv-day{position:relative;background:#fff;border-radius:18px;padding:1.15rem .8rem .9rem;box-shadow:0 12px 26px rgba(40,50,90,.05);min-height:112px}
.sv-day b{display:block;font-size:1.85rem;line-height:1;color:#1b2437;letter-spacing:-.03em}
.sv-day span{display:block;margin-top:.2rem;color:#1b2437;font-size:.82rem;font-weight:650}
.sv-day em{display:block;margin-top:.35rem;color:#6d7690;font-style:normal;font-size:.72rem;font-weight:800;letter-spacing:0;line-height:1.35}
.sv-day-empty{margin:0;color:#6d7690;font-size:.88rem;font-weight:700}
.sv-day-tag{position:absolute;top:.55rem;left:.75rem;font-size:.58rem;font-weight:800;letter-spacing:.08em;color:transparent}
.sv-day.is-on{background:linear-gradient(180deg,#8af0c8 0%,#3dcea0 100%);box-shadow:0 14px 26px rgba(61,206,160,.28)}
.sv-day.is-on b,.sv-day.is-on span,.sv-day.is-on em{color:#fff}
.sv-day.is-on em{opacity:.85}
.sv-day.is-on .sv-day-tag{color:rgba(255,255,255,.92)}
@media(max-width:980px){
  .sv-hero-wrap{margin-right:0}
  .sv-hero{flex-wrap:wrap;border-radius:22px}
  .sv-all{position:static;transform:none;width:auto;min-height:0;flex-direction:row;padding:.7rem 1rem;margin-top:.7rem}
  .sv-grid{grid-template-columns:1fr}
  .sv-days{grid-template-columns:repeat(2,minmax(0,1fr))}
}
</style>
<div class="ag-zoom" id="ag-zoom" aria-hidden="true">
  <img id="ag-zoom-img" alt="">
  <div class="ag-zoom-bar">
    <button type="button" id="ag-zoom-out">−</button>
    <button type="button" id="ag-zoom-in">+</button>
    <button type="button" id="ag-zoom-close">Fermer</button>
  </div>
</div>
<section class="ag-terrain">
  <video class="ag-terrain-video" autoplay muted loop playsinline preload="auto" aria-hidden="true">
    <source src="https://paisiblefly.com/univer-3.mp4" type="video/mp4">
  </video>
  <div class="ag-terrain-shade"></div>
  <div class="ag-terrain-in">
<section class="ag-blocs" id="ag-blocs">
  <article class="hub-bloc b-luk" data-bloc="lukunga">
    <span class="hub-bloc-tag">BLOC 01</span>
    <div class="hub-bloc-body">
      <span class="hub-bloc-ico"><i class="fa-solid fa-location-dot"></i></span>
      <span class="hub-bloc-label">Lukunga</span>
      <span class="hub-bloc-num"><?= count($pfTerrain['lukunga'] ?? array()) ?></span>
    </div>
  </article>
  <article class="hub-bloc b-mba" data-bloc="mont-amba">
    <span class="hub-bloc-tag">BLOC 02</span>
    <div class="hub-bloc-body">
      <span class="hub-bloc-ico"><i class="fa-solid fa-location-dot"></i></span>
      <span class="hub-bloc-label">Mont Amba</span>
      <span class="hub-bloc-num"><?= count($pfTerrain['mont-amba'] ?? array()) ?></span>
    </div>
  </article>
  <article class="hub-bloc b-tsh" data-bloc="tshangu">
    <span class="hub-bloc-tag">BLOC 03</span>
    <div class="hub-bloc-body">
      <span class="hub-bloc-ico"><i class="fa-solid fa-location-dot"></i></span>
      <span class="hub-bloc-label">Tshangu</span>
      <span class="hub-bloc-num"><?= count($pfTerrain['tshangu'] ?? array()) ?></span>
    </div>
  </article>
  <article class="hub-bloc b-fun" data-bloc="funa">
    <span class="hub-bloc-tag">BLOC 04</span>
    <div class="hub-bloc-body">
      <span class="hub-bloc-ico"><i class="fa-solid fa-location-dot"></i></span>
      <span class="hub-bloc-label">Funa</span>
      <span class="hub-bloc-num"><?= count($pfTerrain['funa'] ?? array()) ?></span>
    </div>
  </article>
</section>
<article class="ag-detail" id="ag-detail"></article>
  </div>
</section>
<div class="ag-parrain" id="ag-parrain" aria-hidden="true">
  <div class="ag-parrain-card" role="dialog" aria-modal="true" aria-labelledby="ag-parrain-title">
    <button type="button" class="ag-parrain-x" id="ag-parrain-x" aria-label="Fermer">×</button>
    <div class="ag-parrain-head">
      <h3 id="ag-parrain-title">Parrainages</h3>
      <h3>Approbations</h3>
      <h3>Connexion</h3>
    </div>
    <p id="ag-parrain-sub">Agents inscrits avec ce code.</p>
    <div id="ag-parrain-list"></div>
  </div>
</div>
<div class="ag-chef" id="ag-chef" aria-hidden="true">
  <div class="ag-chef-card" role="dialog" aria-modal="true" aria-labelledby="ag-chef-title">
    <button type="button" class="ag-parrain-x" id="ag-chef-x" aria-label="Fermer">×</button>
    <h3 id="ag-chef-title">Chef de secteur</h3>
    <p>Un seul chef par secteur.</p>
    <div id="ag-chef-list"></div>
    <p class="ag-chef-note" id="ag-chef-note"></p>
  </div>
</div>
<div class="ag-chef" id="ag-contrat-ask" aria-hidden="true">
  <div class="ag-chef-card" role="dialog" aria-modal="true" aria-labelledby="ag-contrat-ask-text">
    <p class="ag-chef-ask" id="ag-contrat-ask-text">Assurez-vous que cette personne a bien signé son contrat physique.</p>
    <div class="ag-chef-actions">
      <button type="button" class="is-no" id="ag-contrat-no">Non</button>
      <button type="button" class="is-yes" id="ag-contrat-yes">Oui</button>
    </div>
  </div>
</div>
<div class="ag-chef" id="ag-contrat" aria-hidden="true">
  <div class="ag-chef-card" role="dialog" aria-modal="true" aria-labelledby="ag-contrat-title">
    <button type="button" class="ag-parrain-x" id="ag-contrat-x" aria-label="Fermer">×</button>
    <h3 id="ag-contrat-title">Choisissez le type de paiement de l’agent.</h3>
    <div id="ag-contrat-list" style="margin-top:.85rem"></div>
    <p class="ag-chef-note" id="ag-contrat-note"></p>
    <button type="button" class="ag-contrat-go" id="ag-contrat-go">Valider</button>
  </div>
</div>
<div class="ag-chef" id="ag-wa" aria-hidden="true">
  <div class="ag-chef-card ag-wa-card" role="dialog" aria-modal="true" aria-labelledby="ag-wa-title">
    <button type="button" class="ag-parrain-x" id="ag-wa-x" aria-label="Fermer">×</button>
    <h3 id="ag-wa-title">Message</h3>
    <p>Écrivez le message. Il part sur le WhatsApp de cet agent.</p>
    <textarea id="ag-wa-text" maxlength="1000" placeholder="Votre message ici..."></textarea>
    <p class="ag-chef-note" id="ag-wa-note"></p>
    <button type="button" class="ag-wa-send" id="ag-wa-send"><i class="fa-brands fa-whatsapp"></i> Envoyer</button>
  </div>
</div>
<div class="ag-chef" id="ag-wa-ok" aria-hidden="true">
  <div class="ag-chef-card" role="dialog" aria-modal="true" aria-labelledby="ag-wa-ok-title">
    <button type="button" class="ag-parrain-x" id="ag-wa-ok-x" aria-label="Fermer">×</button>
    <h3 id="ag-wa-ok-title">Message envoyé</h3>
    <p class="ag-chef-ask" id="ag-wa-ok-text"></p>
  </div>
</div>
<div class="ag-chef" id="ag-contrat-ok" aria-hidden="true">
  <div class="ag-chef-card" role="dialog" aria-modal="true" aria-labelledby="ag-contrat-ok-title">
    <button type="button" class="ag-parrain-x" id="ag-contrat-ok-x" aria-label="Fermer">×</button>
    <h3 id="ag-contrat-ok-title">Contrat enregistré</h3>
    <p class="ag-chef-ask" id="ag-contrat-ok-text"></p>
  </div>
</div>
<div class="ag-chef" id="ag-chef-off" aria-hidden="true">
  <div class="ag-chef-card" role="dialog" aria-modal="true" aria-labelledby="ag-chef-off-text">
    <p class="ag-chef-ask" id="ag-chef-off-text"></p>
    <div class="ag-chef-actions">
      <button type="button" class="is-yes" id="ag-chef-off-yes">Oui</button>
      <button type="button" class="is-no" id="ag-chef-off-no">Non</button>
    </div>
  </div>
</div>
<?php
if (function_exists('pf_loader_css')) {
    echo '<style>' . pf_loader_css() . '</style>';
}
if (function_exists('pf_loader_markup')) {
    echo pf_loader_markup(array('id' => 'pf-load', 'text' => 'Chargement…'));
}
?>
<div id="modal-hub-list" aria-hidden="true">
  <div class="hub-list-veil" id="hub-list-veil"></div>
  <div class="hub-list-panel" role="dialog">
    <div class="hub-list-head">
      <div>
        <h3 id="hub-list-title">Dossiers</h3>
        <p id="hub-list-desc"></p>
      </div>
      <button type="button" class="hub-list-close" id="hub-list-close" aria-label="Fermer"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="hub-list-search-wrap">
      <input type="search" id="hub-list-search" class="hub-list-search" placeholder="Code, nom ou e-mail…" autocomplete="off">
    </div>
    <div class="hub-list-body" id="hub-list-body"></div>
  </div>
</div>
<script>
(function () {
  var data = <?= $pfTerrainJson ?>;
  var chefs = <?= $pfChefsJson ?>;
  var suiviBoard = <?= $pfSuiviAgent ? 'true' : 'false' ?>;
  var secteurNoms = { tshangu: 'Tshangu', 'mont-amba': 'Mont-Amba', funa: 'Funa', lukunga: 'Lukunga' };
  var secteurOrdre = ['tshangu', 'mont-amba', 'funa', 'lukunga'];
  var names = { lukunga: 'Lukunga', 'mont-amba': 'Mont Amba', tshangu: 'Tshangu', funa: 'Funa' };
  var current = [];
  var currentBloc = '';
  var body = document.getElementById('hub-list-body');
  var modal = document.getElementById('modal-hub-list');
  var detail = document.getElementById('ag-detail');
  function parrainLabel(n) {
    n = parseInt(n, 10) || 0;
    if (n <= 0) return '0';
    return (n < 10 ? '0' : '') + n;
  }
  function connexionLabel(d) {
    if (d.en_ligne) return '<span class="ag-live"><i></i> En ligne</span>';
    var ts = parseInt(d.presence_at, 10) || 0;
    if (!ts) return '—';
    var txt = new Date(ts * 1000).toLocaleString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' });
    return esc(txt);
  }
  function esc(s) {
    return String(s || '').replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
  }
  function fichierHref(code, kind) {
    return '/agents/terrain.php?ajax=agent_fichier&code=' + encodeURIComponent(code) + '&kind=' + encodeURIComponent(kind);
  }
  function echangeHtml(d) {
    var ex = d.echange || {};
    var code = d.at || d.code || '';
    var publie = String(ex.publie_fichier || '');
    var recu = String(ex.reponse_fichier || '');
    var dlOk = !!(ex.reponse_ok && recu);
    var publieHtml = publie
      ? (ex.publie_ok
        ? '<p class="muted"><a href="' + fichierHref(code, 'publie') + '" download="' + esc(ex.publie_nom || publie) + '">' + esc(ex.publie_nom || publie) + '</a></p>'
        : '<p class="muted">' + esc(ex.publie_nom || publie) + '</p>')
      : '<p class="muted">Aucun</p>';
    var recuHtml = recu
      ? (ex.reponse_ok
        ? '<ul class="ag-io-proofs"><li><a href="' + fichierHref(code, 'reponse') + '" download="' + esc(ex.reponse_nom || recu) + '">' + esc((ex.reponse_at ? String(ex.reponse_at).replace('T', ' ').slice(0, 16) + ' — ' : '') + (ex.reponse_nom || recu)) + '</a></li></ul>'
        : '<p class="muted">' + esc(ex.reponse_nom || recu) + '</p>')
      : '<p class="muted">Aucun fichier reçu</p>';
    var adminMsg = String(ex.message || '').trim() || 'Aucun message';
    var reponse = String(ex.reponse || '').trim() || 'Aucune';
    return '<div class="ag-io-grid" id="ag-io">'
      + '<div class="ag-io files"><div class="ag-io-head"><h4>Fichiers</h4>'
      + '<a class="ag-io-dl' + (dlOk ? '' : ' is-off') + '" href="' + (dlOk ? fichierHref(code, 'reponse') : '#') + '"' + (dlOk ? ' download="' + esc(ex.reponse_nom || recu) + '"' : ' aria-disabled="true"') + '><i class="fa-solid fa-cloud-arrow-down"></i> TÉLÉCHARGER</a></div>'
      + '<p class="lab">Documents publiés pour le demandeur</p>' + publieHtml
      + '<p class="lab">Fichiers envoyés par le demandeur</p>' + recuHtml + '</div>'
      + '<div class="ag-io msgs"><h4>Messages</h4><div class="ag-io-preview"><small>Message admin actuel</small><p>' + esc(adminMsg) + '</p></div>'
      + '<p class="lab">Réponses reçues du demandeur</p><p class="muted">' + esc(reponse) + '</p></div></div>';
  }
  function paintEchange(d) {
    var box = document.getElementById('ag-io');
    if (!box) return;
    box.outerHTML = echangeHtml(d);
  }
  function refreshEchange(d) {
    var code = d.at || d.code || '';
    if (!code) return;
    fetch('/agents/terrain.php?ajax=agent_echange&code=' + encodeURIComponent(code), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j || !j.success || !j.echange) return;
        d.echange = j.echange;
        paintEchange(d);
      })
      .catch(function () {});
  }
  function paint(rows) {
    if (!rows.length) {
      body.innerHTML = '<p class="hub-list-empty">Aucun dossier dans ce bloc.</p>';
      return;
    }
    body.innerHTML = rows.map(function (r) {
      var code = r.code || r.at || '';
      var extra = [r.tel, r.email, r.commune].filter(Boolean).join(' · ');
      return '<button type="button" class="hub-list-row" data-open="' + esc(code) + '">'
        + '<span class="hub-list-code">' + esc(code) + '</span>'
        + '<span class="hub-list-open">Ouvrir</span>'
        + '<span class="hub-list-name">' + esc(r.nom || '—') + '</span>'
        + '<span class="hub-list-meta">' + esc(extra) + '</span></button>';
    }).join('');
  }
  function closeList() {
    modal.classList.remove('is-on');
    modal.setAttribute('aria-hidden', 'true');
  }
  function closeParrainages() {
    var box = document.getElementById('ag-parrain');
    if (box) { box.classList.remove('is-on'); box.setAttribute('aria-hidden', 'true'); }
  }
  function closeChef() {
    var box = document.getElementById('ag-chef');
    if (box) { box.classList.remove('is-on'); box.setAttribute('aria-hidden', 'true'); }
  }
  var contrats = { semaine: 'Chaque semaine', 'deux-semaines': 'Toutes les deux semaines', mois: 'Chaque mois' };
  var contratAgent = null;
  var contratPick = '';
  var contratBusy = false;
  function contratTexte(d) {
    return (d && d.contrat && contrats[d.contrat]) ? ('CDI - ' + contrats[d.contrat]) : '-';
  }
  function paiementTexte(d) {
    return (d && d.contrat && contrats[d.contrat]) ? contrats[d.contrat] : '-';
  }
  function closeContratAsk() {
    var box = document.getElementById('ag-contrat-ask');
    if (box) { box.classList.remove('is-on'); box.setAttribute('aria-hidden', 'true'); }
  }
  function closeContrat() {
    var box = document.getElementById('ag-contrat');
    if (box) { box.classList.remove('is-on'); box.setAttribute('aria-hidden', 'true'); }
  }
  function closeContratOk() {
    var box = document.getElementById('ag-contrat-ok');
    if (box) { box.classList.remove('is-on'); box.setAttribute('aria-hidden', 'true'); }
  }
  function openContratOk(message) {
    var text = document.getElementById('ag-contrat-ok-text');
    if (text) text.textContent = message || 'Le contrat est enregistré.';
    var box = document.getElementById('ag-contrat-ok');
    if (box) { box.classList.add('is-on'); box.setAttribute('aria-hidden', 'false'); }
  }
  function refreshContratUi(d) {
    var btn = document.getElementById('ag-contrat-btn');
    var on = !!(d && d.contrat && contrats[d.contrat]);
    if (btn) {
      btn.classList.toggle('is-on', on);
      if (btn.classList.contains('ag-ex-btn')) {
        btn.innerHTML = '<i class="fa-solid fa-file-contract"></i> ' + esc(contratTexte(d));
      } else {
        btn.textContent = 'PRIME : 00,00 $';
      }
    }
    var field = document.getElementById('ag-paiement');
    if (field) field.textContent = paiementTexte(d);
    var role = document.getElementById('ag-role');
    if (role && d) role.textContent = roleSuivi(d);
  }
  function paintContrat() {
    var list = document.getElementById('ag-contrat-list');
    var note = document.getElementById('ag-contrat-note');
    if (note) { note.textContent = ''; note.classList.remove('is-ok'); }
    if (!list) return;
    list.innerHTML = Object.keys(contrats).map(function (key) {
      var on = contratPick === key;
      return '<button type="button" class="ag-chef-one' + (on ? ' is-mine' : '') + '" data-contrat="' + esc(key) + '"><span>' + esc(contrats[key]) + '</span></button>';
    }).join('');
  }
  function openContrat(d) {
    contratAgent = d;
    contratPick = (d && d.contrat && contrats[d.contrat]) ? d.contrat : '';
    paintContrat();
    var box = document.getElementById('ag-contrat');
    if (box) { box.classList.add('is-on'); box.setAttribute('aria-hidden', 'false'); }
  }
  function askContrat(d) {
    contratAgent = d;
    if (d && d.contrat && contrats[d.contrat]) {
      openContrat(d);
      return;
    }
    var box = document.getElementById('ag-contrat-ask');
    if (box) { box.classList.add('is-on'); box.setAttribute('aria-hidden', 'false'); }
  }
  function saveContrat(key) {
    if (!contratAgent || contratBusy || !contrats[key]) return;
    var note = document.getElementById('ag-contrat-note');
    var code = contratAgent.at || contratAgent.code || '';
    contratBusy = true;
    closeContrat();
    var load = document.getElementById('pf-load');
    if (load) load.classList.add('is-on');
    setTimeout(function () {
      var fd = new FormData();
      fd.append('ajax', 'contrat');
      fd.append('code', code);
      fd.append('type', key);
      fetch('/agents/terrain.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          contratBusy = false;
          if (load) load.classList.remove('is-on');
          if (!j || !j.success) {
            openContrat(contratAgent);
            if (note) note.textContent = (j && j.message) || 'Enregistrement impossible.';
            return;
          }
          contratAgent.contrat = key;
          refreshContratUi(contratAgent);
          openContratOk(j.message || '');
        })
        .catch(function () {
          contratBusy = false;
          if (load) load.classList.remove('is-on');
          openContrat(contratAgent);
          if (note) note.textContent = 'Erreur réseau.';
        });
    }, 5000);
  }
  var waAgent = null;
  var waBusy = false;
  function closeWa() {
    var box = document.getElementById('ag-wa');
    if (box) { box.classList.remove('is-on'); box.setAttribute('aria-hidden', 'true'); }
  }
  function closeWaOk() {
    var box = document.getElementById('ag-wa-ok');
    if (box) { box.classList.remove('is-on'); box.setAttribute('aria-hidden', 'true'); }
  }
  function openWa(d) {
    waAgent = d;
    var parts = String((d && d.nom) || '').trim().split(/\s+/);
    var who = parts[0] || 'l’agent';
    var title = document.getElementById('ag-wa-title');
    if (title) title.textContent = 'Message à ' + who;
    var area = document.getElementById('ag-wa-text');
    if (area) area.value = '';
    var note = document.getElementById('ag-wa-note');
    if (note) { note.textContent = ''; note.classList.remove('is-ok'); }
    var box = document.getElementById('ag-wa');
    if (box) { box.classList.add('is-on'); box.setAttribute('aria-hidden', 'false'); }
    if (area) area.focus();
  }
  function openWaOk(message) {
    var text = document.getElementById('ag-wa-ok-text');
    if (text) text.textContent = message || 'Le message a été envoyé sur WhatsApp.';
    var box = document.getElementById('ag-wa-ok');
    if (box) { box.classList.add('is-on'); box.setAttribute('aria-hidden', 'false'); }
  }
  function sendWa() {
    if (!waAgent || waBusy) return;
    var area = document.getElementById('ag-wa-text');
    var note = document.getElementById('ag-wa-note');
    var message = area ? String(area.value || '').trim() : '';
    if (!message) {
      if (note) note.textContent = 'Écrivez le message.';
      return;
    }
    var code = waAgent.at || waAgent.code || '';
    waBusy = true;
    closeWa();
    var load = document.getElementById('pf-load');
    if (load) load.classList.add('is-on');
    setTimeout(function () {
      function fail(text) {
        waBusy = false;
        if (load) load.classList.remove('is-on');
        openWa(waAgent);
        if (area) area.value = message;
        if (note) note.textContent = text || 'Envoi impossible.';
      }
      function readJson(text) {
        var raw = String(text || '').replace(/^\uFEFF/, '').trim();
        try { return JSON.parse(raw); } catch (e) {}
        var a = raw.indexOf('{');
        var b = raw.lastIndexOf('}');
        if (a >= 0 && b > a) {
          try { return JSON.parse(raw.slice(a, b + 1)); } catch (e2) {}
        }
        return null;
      }
      var fd = new FormData();
      fd.append('ajax', 'whatsapp');
      fd.append('code', code);
      fd.append('message', message);
      fetch('/agents/terrain.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j || !j.success || !j.wa_id) {
            fail((j && j.message) || 'Envoi impossible.');
            return null;
          }
          var send = new FormData();
          send.append('ajax', 'whatsapp_meta_send');
          send.append('wa_id', j.wa_id);
          send.append('text_b64', btoa(unescape(encodeURIComponent(message))));
          send.append('phone_number_id', j.phone_number_id || '');
          return fetch('/whatsapp.php', {
            method: 'POST',
            body: send,
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { Accept: 'application/json' }
          }).then(function (r) { return r.text(); });
        })
        .then(function (text) {
          if (text == null) return;
          var st = readJson(text);
          waBusy = false;
          if (load) load.classList.remove('is-on');
          if (!st || !st.success) {
            fail((st && (st.message || st.error)) || 'Envoi impossible.');
            return;
          }
          openWaOk(st.message || 'Le message a été envoyé sur WhatsApp.');
        })
        .catch(function () { fail('Erreur réseau.'); });
    }, 5000);
  }
  function paintChef(agent) {
    var list = document.getElementById('ag-chef-list');
    var note = document.getElementById('ag-chef-note');
    if (note) { note.textContent = ''; note.classList.remove('is-ok'); }
    if (!list) return;
    var code = agent.at || agent.code || '';
    list.innerHTML = secteurOrdre.map(function (key) {
      var nom = secteurNoms[key] || key;
      var owner = chefs[key] || '';
      var mine = owner !== '' && owner === code;
      var taken = owner !== '' && owner !== code;
      var cls = mine ? ' is-mine' : (taken ? ' is-taken' : '');
      var side = mine ? 'Attribué' : (taken ? owner : 'Disponible');
      return '<button type="button" class="ag-chef-one' + cls + '" data-secteur="' + esc(key) + '"><span>' + esc(nom) + '</span><small>' + esc(side) + '</small></button>';
    }).join('');
  }
  var chefAgent = null;
  var chefOffAgent = null;
  function closeChefOff() {
    var box = document.getElementById('ag-chef-off');
    if (box) { box.classList.remove('is-on'); box.setAttribute('aria-hidden', 'true'); }
  }
  function openChefOff(agent) {
    chefOffAgent = agent;
    var box = document.getElementById('ag-chef-off');
    var text = document.getElementById('ag-chef-off-text');
    var code = agent.at || agent.code || '';
    var nom = secteurNoms[agent.chef] || agent.chef || '';
    if (text) text.textContent = 'Voulez-vous réellement retirer l’agent ' + code + ' de ses fonctions de chef du secteur de ' + nom + ' ?';
    if (box) { box.classList.add('is-on'); box.setAttribute('aria-hidden', 'false'); }
  }
  function openChef(agent) {
    chefAgent = agent;
    var box = document.getElementById('ag-chef');
    var list = document.getElementById('ag-chef-list');
    if (!box || !list) return;
    paintChef(agent);
    box.classList.add('is-on');
    box.setAttribute('aria-hidden', 'false');
    if (list.dataset.bound === '1') return;
    list.dataset.bound = '1';
    list.addEventListener('click', function (e) {
      var agent = chefAgent;
      if (!agent) return;
      var btn = e.target && e.target.closest ? e.target.closest('[data-secteur]') : null;
      if (!btn || btn.disabled) return;
      var key = btn.getAttribute('data-secteur') || '';
      var note = document.getElementById('ag-chef-note');
      var code = agent.at || agent.code || '';
      btn.disabled = true;
      var fd = new FormData();
      fd.append('ajax', 'chef_secteur');
      fd.append('code', code);
      fd.append('secteur', key);
      fetch('/agents/terrain.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          btn.disabled = false;
          if (!j || !j.success) {
            if (note) {
              note.classList.remove('is-ok');
              note.textContent = (j && j.message) || 'Attribution impossible.';
            }
            return;
          }
          Object.keys(chefs).forEach(function (k) {
            if (chefs[k] === code) delete chefs[k];
          });
          chefs[j.chef] = code;
          agent.chef = j.chef;
          var chefBtn = document.getElementById('ag-chef-btn');
          if (chefBtn) {
            chefBtn.classList.add('is-on');
            chefBtn.innerHTML = '<i class="fa-solid fa-location-dot"></i> Chef de secteur <b class="ag-parrain-n">' + esc(secteurNoms[j.chef] || '') + '</b>';
          }
          paintChef(agent);
          if (note) {
            note.classList.add('is-ok');
            note.textContent = j.message || '';
          }
        })
        .catch(function () {
          btn.disabled = false;
          if (note) note.textContent = 'Erreur réseau.';
        });
    });
  }
  function openParrainages(code) {
    var box = document.getElementById('ag-parrain');
    var list = document.getElementById('ag-parrain-list');
    var sub = document.getElementById('ag-parrain-sub');
    if (sub) sub.textContent = 'Agents inscrits avec le code ' + code + '.';
    if (list) list.innerHTML = '<p class="ag-parrain-empty">Chargement…</p>';
    if (box) { box.classList.add('is-on'); box.setAttribute('aria-hidden', 'false'); }
    var fd = new FormData();
    fd.append('ajax', 'parrainages');
    fd.append('code', code);
    fetch('/agents/terrain.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        var items = (j && j.items) || [];
        if (!list) return;
        if (!items.length) {
          list.innerHTML = '<p class="ag-parrain-empty">Aucun agent n’a encore été parrainé avec ce code.</p>';
          return;
        }
        list.innerHTML = items.map(function (r) {
          var bits = [r.offre, r.code && r.code !== r.offre ? r.code : '', r.date].filter(Boolean);
          var dot = r.valide ? 'vert' : ((r.heures || 0) >= 24 ? 'orange' : 'rouge');
          var on = !!r.actif;
          var open = r.open || r.offre || '';
          return '<div class="ag-parrain-one"><div><button type="button" class="ag-parrain-name" data-open="' + esc(open) + '">' + esc(r.nom || '—') + '</button>'
            + '<span class="ag-parrain-meta">' + esc(bits.join(' · ')) + '</span></div>'
            + '<span class="ag-parrain-dot ' + dot + '"></span>'
            + '<span class="ag-parrain-co ' + (on ? 'is-actif' : 'is-inactif') + '">' + (on ? 'Actif' : 'Inactif') + '</span></div>';
        }).join('');
      })
      .catch(function () {
        if (list) list.innerHTML = '<p class="ag-parrain-empty">Impossible de charger les parrainages.</p>';
      });
  }
  var parrainClose = document.getElementById('ag-parrain-x');
  if (parrainClose) parrainClose.addEventListener('click', closeParrainages);
  var contratAsk = document.getElementById('ag-contrat-ask');
  if (contratAsk) contratAsk.addEventListener('click', function (e) {
    if (e.target === contratAsk) closeContratAsk();
  });
  var contratNo = document.getElementById('ag-contrat-no');
  if (contratNo) contratNo.addEventListener('click', closeContratAsk);
  var contratYes = document.getElementById('ag-contrat-yes');
  if (contratYes) contratYes.addEventListener('click', function () {
    closeContratAsk();
    if (contratAgent) openContrat(contratAgent);
  });
  var contratClose = document.getElementById('ag-contrat-x');
  if (contratClose) contratClose.addEventListener('click', closeContrat);
  var contratBox = document.getElementById('ag-contrat');
  if (contratBox) {
    contratBox.addEventListener('click', function (e) {
      if (e.target === contratBox) closeContrat();
    });
    var contratList = document.getElementById('ag-contrat-list');
    if (contratList) contratList.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-contrat]');
      if (!btn) return;
      var key = btn.getAttribute('data-contrat') || '';
      if (!contrats[key]) return;
      contratPick = key;
      paintContrat();
    });
  }
  var contratGo = document.getElementById('ag-contrat-go');
  if (contratGo) contratGo.addEventListener('click', function () {
    var note = document.getElementById('ag-contrat-note');
    if (!contratPick || !contrats[contratPick]) {
      if (note) note.textContent = 'Choisissez une modalité de paiement.';
      return;
    }
    saveContrat(contratPick);
  });
  var contratOk = document.getElementById('ag-contrat-ok');
  if (contratOk) contratOk.addEventListener('click', function (e) {
    if (e.target === contratOk) closeContratOk();
  });
  var contratOkX = document.getElementById('ag-contrat-ok-x');
  if (contratOkX) contratOkX.addEventListener('click', closeContratOk);
  var waBox = document.getElementById('ag-wa');
  if (waBox) waBox.addEventListener('click', function (e) {
    if (e.target === waBox) closeWa();
  });
  var waX = document.getElementById('ag-wa-x');
  if (waX) waX.addEventListener('click', closeWa);
  var waSend = document.getElementById('ag-wa-send');
  if (waSend) waSend.addEventListener('click', sendWa);
  var waOk = document.getElementById('ag-wa-ok');
  if (waOk) waOk.addEventListener('click', function (e) {
    if (e.target === waOk) closeWaOk();
  });
  var waOkX = document.getElementById('ag-wa-ok-x');
  if (waOkX) waOkX.addEventListener('click', closeWaOk);
  var chefClose = document.getElementById('ag-chef-x');
  if (chefClose) chefClose.addEventListener('click', closeChef);
  var chefOffNo = document.getElementById('ag-chef-off-no');
  if (chefOffNo) chefOffNo.addEventListener('click', closeChefOff);
  var chefOffYes = document.getElementById('ag-chef-off-yes');
  if (chefOffYes) chefOffYes.addEventListener('click', function () {
    var agent = chefOffAgent;
    if (!agent || chefOffYes.disabled) return;
    var code = agent.at || agent.code || '';
    var secteur = agent.chef || '';
    chefOffYes.disabled = true;
    chefOffYes.textContent = '…';
    var fd = new FormData();
    fd.append('ajax', 'chef_retrait');
    fd.append('code', code);
    fetch('/agents/terrain.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        chefOffYes.disabled = false;
        chefOffYes.textContent = 'Oui';
        if (!j || !j.success) return;
        if (chefs[secteur] === code) delete chefs[secteur];
        agent.chef = '';
        var chefBtn = document.getElementById('ag-chef-btn');
        if (chefBtn) {
          chefBtn.classList.remove('is-on');
          chefBtn.innerHTML = '<i class="fa-solid fa-location-dot"></i> Chef de secteur';
        }
        closeChefOff();
      })
      .catch(function () {
        chefOffYes.disabled = false;
        chefOffYes.textContent = 'Oui';
      });
  });
  var chefBox = document.getElementById('ag-chef');
  if (chefBox) chefBox.addEventListener('click', function (e) {
    if (e.target === chefBox) closeChef();
  });
  var parrainList = document.getElementById('ag-parrain-list');
  if (parrainList) parrainList.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-open]');
    if (!btn) return;
    var code = btn.getAttribute('data-open') || '';
    if (!/^OE-\d{3}-\d{3}$/.test(code)) return;
    var load = document.getElementById('pf-load');
    if (load) load.classList.add('is-on');
    setTimeout(function () {
      window.location.href = '/offre-emploi.php?dossier=' + encodeURIComponent(code);
    }, 5000);
  });
  function roleSuivi(d) {
    var key = currentBloc && names[currentBloc] ? currentBloc : '';
    var code = d.at || d.code || '';
    if (!key) {
      Object.keys(names).forEach(function (k) {
        if (key) return;
        (data[k] || []).forEach(function (r) {
          if ((r.code || r.at || '') === code) key = k;
        });
      });
    }
    var base = (d.chef && names[d.chef]) ? ('Chef de ' + names[d.chef]) : ('Agent de ' + (names[key] || d.zones || 'terrain'));
    var cdi = { semaine: 'Chaque semaine', 'deux-semaines': 'Après deux semaines', mois: 'Chaque mois' };
    if (d.contrat && cdi[d.contrat]) {
      return base + ' · CDI - ' + cdi[d.contrat];
    }
    return base;
  }
  function openList(key) {
    currentBloc = key || '';
    current = data[key] || [];
    document.getElementById('hub-list-title').textContent = names[key] || 'Dossiers';
    document.getElementById('hub-list-desc').textContent = current.length + ' dossier(s) dans ce bloc.';
    document.getElementById('hub-list-search').value = '';
    paint(current);
    modal.classList.add('is-on');
    modal.setAttribute('aria-hidden', 'false');
  }
  function showSuiviBoard(d) {
    var oe = d.offre || d.code || '';
    var code = d.at || d.code || '';
    var nom = d.nom || 'Agent';
    var parts = String(nom).trim().split(/\s+/);
    var prenom = parts[0] || 'l’agent';
    var initial = (parts[0] || 'A').charAt(0).toUpperCase();
    var photo = d.has_photo ? '/offre-emploi.php?ajax=file&code=' + encodeURIComponent(oe) + '&kind=photo&inline=1' : '';
    var role = roleSuivi(d);
    var recettes = d.recettes || '00.00 $';
    var meta = [code, d.commune, d.tel].filter(Boolean).join(' · ');
    var inscrits = Array.isArray(d.jours) ? d.jours : [];
    var joursHtml = '';
    if (!inscrits.length) {
      joursHtml = '<p class="sv-day-empty">Aucun dossier enregistré.</p>';
    } else {
      inscrits.forEach(function (j, i) {
        joursHtml += '<article class="sv-day' + (i === inscrits.length - 1 ? ' is-on' : '') + '">'
          + '<b>' + esc(j.n) + '</b><span>' + esc(j.mois) + '</span><em>' + esc(j.label) + '</em></article>';
      });
    }
    detail.innerHTML = '<div class="sv">'
      + '<button type="button" class="sv-back" id="ag-detail-close">← Blocs</button>'
      + '<div class="sv-hero-wrap"><div class="sv-hero">'
      + '<div class="sv-who"><div class="sv-avatar">' + (photo ? '<img src="' + esc(photo) + '" alt="">' : '<span>' + esc(initial) + '</span>') + '</div>'
      + '<div><div class="sv-name">' + esc(nom) + ' <span class="sv-pin"><i class="fa-solid fa-chart-simple"></i></span></div>'
      + '<div class="sv-role" id="ag-role">' + esc(role) + '</div>'
      + '<div class="sv-meta">' + esc(meta) + '</div></div></div>'
      + '<div class="sv-metric"><b class="sv-money">' + esc(recettes) + '</b><span>RECETTES</span></div>'
      + '<div class="sv-metric sv-att"><div class="sv-bars" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i></div><span>FRÉQUENCE</span></div>'
      + '<div class="sv-metric"><div class="sv-donut" aria-hidden="true"></div><span>NOTES</span></div>'
      + '</div></div>'
      + '<div class="sv-grid"><section class="sv-help"><h2>Besoin de lui contacter ?</h2>'
      + '<p>Veuillez utiliser le bouton pour envoyer un message à ' + esc(prenom) + '</p>'
      + '<button type="button" class="sv-contact sv-wa" id="ag-wa-btn"><i class="fa-brands fa-whatsapp"></i> Envoyer message</button>'
      + '<button type="button" class="sv-contact sv-contrat" id="ag-contrat-btn">PRIME : 00,00 $</button>'
      + '<span class="sv-hours">Disponible de 11h à 16h.</span></section>'
      + '<div class="sv-stats"><article class="sv-stat is-clients"><span class="sv-stat-ico" aria-hidden="true"><i class="fa-solid fa-user-group"></i></span><b>' + (parseInt(d.dossiers, 10) || 0) + '</b><small>Dossiers clients</small></article>'
      + '<article class="sv-stat is-payes"><span class="sv-stat-ico" aria-hidden="true"><i class="fa-solid fa-wallet"></i></span><b>' + (parseInt(d.payes, 10) || 0) + '</b><small>Déjà payés</small></article></div>'
      + '<section class="sv-card"><div class="sv-card-h"><span>PROCHAINS COURS</span><em>3 aujourd’hui</em></div>'
      + '<div class="sv-class c-pink"><i class="fa-solid fa-microchip"></i><b>Multiprocesseurs</b><em>2 heures</em><i class="fa-regular fa-clock"></i></div>'
      + '<div class="sv-class c-mint"><i class="fa-solid fa-shield-halved"></i><b>Sécurité de l’information</b><em>2 heures</em><i class="fa-regular fa-clock"></i></div>'
      + '<div class="sv-class c-amber"><i class="fa-solid fa-chart-line"></i><b>Apprentissage statistique</b><em>1 heure</em><i class="fa-regular fa-clock"></i></div>'
      + '</section></div>'
      + '<p class="sv-kicker">EMPLOI DU TEMPS</p><div class="sv-days">' + joursHtml + '</div></div>';
    detail.classList.add('is-on', 'is-sv');
    var terrain = document.querySelector('.ag-terrain');
    if (terrain) terrain.classList.add('is-board');
    var blocs = document.getElementById('ag-blocs');
    if (blocs) blocs.style.display = 'none';
    var contratBtn = document.getElementById('ag-contrat-btn');
    if (contratBtn) contratBtn.addEventListener('click', function () { askContrat(d); });
    var waBtn = document.getElementById('ag-wa-btn');
    if (waBtn) waBtn.addEventListener('click', function () { openWa(d); });
    var close = document.getElementById('ag-detail-close');
    if (close) close.addEventListener('click', function () {
      detail.classList.remove('is-on', 'is-sv');
      detail.innerHTML = '';
      if (terrain) terrain.classList.remove('is-board');
      if (blocs) blocs.style.display = '';
    });
  }
  function showDossier(d) {
    if (suiviBoard) {
      showSuiviBoard(d);
      return;
    }
    var oe = d.offre || d.code || '';
    var photo = d.has_photo ? '/offre-emploi.php?ajax=file&code=' + encodeURIComponent(oe) + '&kind=photo&inline=1' : '';
    detail.innerHTML = '<div class="ag-detail-head"><strong>' + esc(d.at || oe) + '</strong>'
      + '<button type="button" id="ag-detail-close">Fermer</button></div>'
      + '<div class="ag-body"><div>'
      + '<div class="ag-id">' + (photo ? '<button type="button" class="ag-photo" id="ag-photo"><img src="' + esc(photo) + '" alt="Photo de l’agent"></button>' : '')
      + '<div><b>' + esc(d.nom || '—') + '</b><span>' + esc(d.tel || '') + '</span><span>' + esc(d.email || '') + '</span></div></div>'
      + '<dl class="ag-dl">'
      + '<dt>Offre</dt><dd>' + esc(d.offre || '—') + '</dd>'
      + '<dt>Téléphone</dt><dd>' + esc(d.tel || '—') + '</dd>'
      + '<dt>E-mail</dt><dd>' + esc(d.email || '—') + '</dd>'
      + '<dt>Commune</dt><dd>' + esc(d.commune || '—') + '</dd>'
      + '<dt>Secteur</dt><dd>' + esc(d.zones || '—') + '</dd>'
      + '<dt>Âge</dt><dd>' + esc(d.age || '—') + '</dd>'
      + '<dt>Sexe</dt><dd>' + esc(d.genre || '—') + '</dd>'
      + '<dt>Espace Agent</dt><dd class="' + (d.work_actif ? 'is-actif' : 'is-inactif') + '">' + (d.work_actif ? 'Actif' : 'Inactif') + '</dd>'
      + '<dt>Type de paiement</dt><dd id="ag-paiement">' + esc(paiementTexte(d)) + '</dd>'
      + '<dt>Dernière connexion</dt><dd>' + connexionLabel(d) + '</dd>'
      + '</dl></div>'
      + '<form class="ag-msg" id="ag-msg">'
      + '<label for="ag-message">Message :</label>'
      + '<textarea id="ag-message" name="message" placeholder="Votre message ici..."></textarea>'
      + '<div class="ag-choice">'
      + '<label><input type="checkbox" name="ecrire" value="1"><span><b>L\'utilisateur vous écrit ?</b><span>Case vide = champ écriture invisible chez le demandeur</span></span></label>'
      + '<label><input type="checkbox" name="fichier_agent" value="1"><span><b>Il vous envoie un fichier ?</b><span>Case vide = zone upload invisible chez le demandeur</span></span></label>'
      + '</div>'
      + '<div class="ag-file-row"><span>Fichier :</span><span class="ag-file-slot" id="ag-fichier-name"></span>'
      + '<label class="ag-file"><i class="fa-solid fa-download"></i> Télécharger<input type="file" name="fichier" id="ag-fichier"></label></div>'
      + '<button class="ag-send" type="submit">Enregistrer et envoyé</button>'
      + '<p class="ag-msg-note" id="ag-msg-note"></p>'
      + '</form></div>'
      + '<div class="ag-docs">'
      + '<div class="ag-doc' + (d.has_cv ? '' : ' is-off') + '"><i class="fa-solid fa-file-pdf"></i><div><b>CV joint</b><span>' + (d.has_cv ? 'PDF du candidat' : 'Aucun CV') + '</span></div>'
      + '<a class="' + (d.has_cv ? '' : 'is-off') + '" href="' + (d.has_cv ? '/offre-emploi.php?ajax=file&code=' + encodeURIComponent(oe) + '&kind=cv' : '#') + '"' + (d.has_cv ? ' download' : '') + '><i class="fa-solid fa-download"></i> Télécharger</a></div>'
      + '<div class="ag-doc' + (d.has_piece ? '' : ' is-off') + '"><i class="fa-solid fa-id-card"></i><div><b>Pièce d’identité</b><span>' + (d.has_piece ? 'Document du candidat' : 'Aucune pièce') + '</span></div>'
      + '<a class="' + (d.has_piece ? '' : 'is-off') + '" href="' + (d.has_piece ? '/offre-emploi.php?ajax=file&code=' + encodeURIComponent(oe) + '&kind=piece' : '#') + '"' + (d.has_piece ? ' download' : '') + '><i class="fa-solid fa-download"></i> Télécharger</a></div>'
      + '</div>'
      + '<div class="ag-ex-btns">'
      + '<button type="button" class="ag-ex-btn c1' + (d.valide ? ' is-on' : '') + '"><i class="fa-solid fa-circle-check"></i> Validation</button>'
      + '<button type="button" class="ag-ex-btn c2" id="ag-parrain-btn"><i class="fa-solid fa-user-group"></i> Parrainages <b class="ag-parrain-n">' + parrainLabel(d.parrains) + '</b></button>'
      + '<button type="button" class="ag-ex-btn c3' + (d.chef ? ' is-on' : '') + '" id="ag-chef-btn"><i class="fa-solid fa-location-dot"></i> Chef de secteur' + (d.chef ? ' <b class="ag-parrain-n">' + esc(secteurNoms[d.chef] || '') + '</b>' : '') + '</button>'
      + '<button type="button" class="ag-ex-btn c4' + (d.contrat ? ' is-on' : '') + '" id="ag-contrat-btn"><i class="fa-solid fa-file-contract"></i> ' + esc(contratTexte(d)) + '</button>'
      + '<button type="button" class="ag-ex-btn c5"><i class="fa-solid fa-file-signature"></i> Exemple 5</button>'
      + '<button type="button" class="ag-ex-btn c6"><i class="fa-solid fa-receipt"></i> Exemple 6</button>'
      + '<button type="button" class="ag-ex-btn c7" id="ag-carte-btn"><i class="fa-solid fa-id-badge"></i> Carte de service</button>'
      + '</div>'
      + echangeHtml(d);
    detail.classList.add('is-on');
    refreshEchange(d);
    var blocs = document.getElementById('ag-blocs');
    if (blocs) blocs.style.display = 'none';
    var file = document.getElementById('ag-fichier');
    var fileName = document.getElementById('ag-fichier-name');
    if (file && fileName) {
      file.addEventListener('change', function () {
        fileName.textContent = file.files && file.files[0] ? file.files[0].name : '';
      });
    }
    var form = document.getElementById('ag-msg');
    if (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var note = document.getElementById('ag-msg-note');
        var fd = new FormData(form);
        fd.append('ajax', 'agent_message');
        fd.append('code', d.at || oe);
        fetch('/agents/terrain.php', { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            if (note) note.textContent = (j && j.message) || (j && j.success ? 'Message enregistré et envoyé.' : 'Envoi impossible.');
            if (j && j.success) {
              form.reset();
              if (j.echange) {
                d.echange = j.echange;
                paintEchange(d);
              }
            }
            if (fileName) fileName.textContent = '';
          })
          .catch(function () { if (note) note.textContent = 'Erreur réseau.'; });
      });
    }
    var parrainBtn = document.getElementById('ag-parrain-btn');
    if (parrainBtn) parrainBtn.addEventListener('click', function () { openParrainages(d.at || oe); });
    var chefBtn = document.getElementById('ag-chef-btn');
    if (chefBtn) chefBtn.addEventListener('click', function () {
      if (d.chef) openChefOff(d);
      else openChef(d);
    });
    var contratBtn = document.getElementById('ag-contrat-btn');
    if (contratBtn) contratBtn.addEventListener('click', function () { askContrat(d); });
    var photoBtn = document.getElementById('ag-photo');
    var zoomBox = document.getElementById('ag-zoom');
    var zoomPic = document.getElementById('ag-zoom-img');
    var zoomScale = 1;
    function setZoom(n) {
      zoomScale = Math.max(1, Math.min(4, n));
      if (zoomPic) zoomPic.style.transform = 'scale(' + zoomScale + ')';
    }
    if (photoBtn && zoomBox && zoomPic) {
      photoBtn.addEventListener('click', function () {
        var img = photoBtn.querySelector('img');
        if (!img) return;
        zoomPic.src = img.src;
        setZoom(1);
        zoomBox.classList.add('is-on');
      });
    }
    var zoomIn = document.getElementById('ag-zoom-in');
    var zoomOut = document.getElementById('ag-zoom-out');
    var zoomClose = document.getElementById('ag-zoom-close');
    if (zoomIn) zoomIn.onclick = function () { setZoom(zoomScale + 0.25); };
    if (zoomOut) zoomOut.onclick = function () { setZoom(zoomScale - 0.25); };
    if (zoomClose) zoomClose.onclick = function () { zoomBox.classList.remove('is-on'); };
    if (zoomPic) zoomPic.onwheel = function (e) { e.preventDefault(); setZoom(zoomScale + (e.deltaY < 0 ? 0.2 : -0.2)); };
    var close = document.getElementById('ag-detail-close');
    if (close) close.addEventListener('click', function () {
      detail.classList.remove('is-on');
      detail.innerHTML = '';
      if (blocs) blocs.style.display = '';
    });
  }
  document.querySelectorAll('.hub-bloc').forEach(function (bloc) {
    bloc.addEventListener('click', function () {
      document.querySelectorAll('.hub-bloc').forEach(function (el) { el.classList.remove('is-on'); });
      bloc.classList.add('is-on');
      openList(bloc.getAttribute('data-bloc') || '');
    });
  });
  document.getElementById('hub-list-close').addEventListener('click', closeList);
  document.getElementById('hub-list-veil').addEventListener('click', closeList);
  document.getElementById('hub-list-search').addEventListener('input', function () {
    var q = String(this.value || '').toLowerCase();
    paint(current.filter(function (r) {
      return ((r.code || '') + ' ' + (r.offre || '') + ' ' + (r.nom || '') + ' ' + (r.email || '')).toLowerCase().indexOf(q) !== -1;
    }));
  });
  var openCode = <?= json_encode(isset($_GET['dossier']) ? strtoupper(trim((string) $_GET['dossier'])) : '') ?>;
  if (/^AT-\d{3}-\d{3}$/.test(openCode)) {
    var openRow = null;
    Object.keys(data).forEach(function (k) {
      (data[k] || []).forEach(function (r) {
        if ((r.code || r.at || '') === openCode) openRow = r;
      });
    });
    if (openRow) showDossier(openRow);
  }
  body.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-open]');
    if (!btn) return;
    e.preventDefault();
    e.stopPropagation();
    var code = btn.getAttribute('data-open') || '';
    var row = null;
    current.forEach(function (r) {
      if ((r.code || r.at || '') === code) row = r;
    });
    if (!row) { alert('Dossier introuvable.'); return; }
    closeList();
    showDossier(row);
  });
})();
</script>
<?php require dirname(__DIR__) . '/layout/footer.php'; ?>
