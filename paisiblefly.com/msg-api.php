<?php
/**
 * API messages agence ↔ candidat
 * URL : /msg-api
 *
 * Admin  : action=load|save|delete_doc (+ session ou password)
 * Candidat: action=read|download|upload (+ dossier + email)
 */

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function pfj($data, $code = 200)
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    http_response_code((int) $code);
    if (!is_array($data)) {
        $data = array('success' => false, 'message' => 'Réponse invalide.');
    }
    /* Nettoyer les chaînes pour éviter un JSON vide (cause du "Impossible de charger (200)") */
    array_walk_recursive($data, static function (&$v) {
        if (!is_string($v)) {
            return;
        }
        if (function_exists('mb_check_encoding') && !mb_check_encoding($v, 'UTF-8')) {
            $v = function_exists('mb_convert_encoding')
                ? (string) @mb_convert_encoding($v, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252')
                : utf8_encode($v);
        }
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $v);
        $v = is_string($clean) ? $clean : '';
    });
    $flags = JSON_UNESCAPED_UNICODE;
    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
        $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
    }
    $json = json_encode($data, $flags);
    if ($json === false) {
        $json = '{"success":false,"message":"Erreur encodage JSON."}';
    }
    echo $json;
    exit;
}

function pf_find_email($root, $dossier)
{
    $paths = array(
        $root . '/generated/meta_' . $dossier . '.json',
        $root . '/generated/rappels/' . $dossier . '.json',
    );
    foreach ($paths as $p) {
        if (!is_file($p)) {
            continue;
        }
        $data = json_decode((string) @file_get_contents($p), true);
        if (!is_array($data)) {
            continue;
        }
        $email = strtolower(trim((string) (isset($data['email']) ? $data['email'] : '')));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $email;
        }
    }
    return null;
}

function pf_safe_name($name)
{
    $base = preg_replace('/[^A-Za-z0-9._\- ]+/', '_', basename((string) $name));
    $base = trim((string) $base);
    if ($base === '' || $base === '.' || $base === '..') {
        $base = 'fichier_' . date('Ymd_His');
    }
    return $base;
}

try {
    // Fichier à la racine (public_html/msg-api.php) OU dans /api/
    $root = is_file(__DIR__ . '/config/config.php') ? __DIR__ : dirname(__DIR__);
    $connexion = $root . '/connexion';
    $cfgFile = $root . '/config/config.php';
    $adminPass = '';
    if (is_file($cfgFile)) {
        $cfg = include $cfgFile;
        if (is_array($cfg)) {
            if (!empty($cfg['admin_messages_password'])) {
                $adminPass = (string) $cfg['admin_messages_password'];
            }
            if (!empty($cfg['paths']['connexion'])) {
                $connexion = (string) $cfg['paths']['connexion'];
            }
        }
    }
    // Si le chemin config pointe hors du site, forcer public_html/connexion
    if (!is_dir($connexion) && is_dir($root . '/connexion')) {
        $connexion = $root . '/connexion';
    }

    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }

    $action = '';
    if (isset($_POST['action'])) {
        $action = strtolower(trim((string) $_POST['action']));
    } elseif (isset($_GET['action'])) {
        $action = strtolower(trim((string) $_GET['action']));
    } elseif (isset($_GET['ping'])) {
        $action = 'ping';
    } else {
        $action = ($_SERVER['REQUEST_METHOD'] === 'POST') ? 'upload' : 'load';
    }

    if ($action === 'ping') {
        $msgSample = is_dir($connexion) ? (count(glob($connexion . '/B-*') ?: array())) : 0;
        pfj(array(
            'success' => true,
            'pong' => true,
            'api' => 'msg-api',
            'root' => $root,
            'php' => PHP_VERSION,
            'connexion' => $connexion,
            'connexion_ok' => is_dir($connexion),
            'dossiers' => $msgSample,
            'writable' => is_dir($connexion) ? is_writable($connexion) : false,
            'logged' => !empty($_SESSION['pf_admin_msg']),
        ));
    }

    $dossier = '';
    if (isset($_POST['dossier'])) {
        $dossier = strtoupper(trim((string) $_POST['dossier']));
    } elseif (isset($_GET['dossier'])) {
        $dossier = strtoupper(trim((string) $_GET['dossier']));
    }

    $email = '';
    if (isset($_POST['email'])) {
        $email = strtolower(trim((string) $_POST['email']));
    } elseif (isset($_GET['email'])) {
        $email = strtolower(trim((string) $_GET['email']));
    }

    /* ========== CANDIDAT (sans session admin) ========== */
    $candidatActions = array('read', 'c_read', 'mark_read', 'c_read_mark', 'download', 'c_dl', 'upload', 'c_up');
    if (in_array($action, $candidatActions, true)) {
        if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
            pfj(array('success' => false, 'message' => 'Dossier invalide.'), 400);
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            pfj(array('success' => false, 'message' => 'E-mail invalide.'), 400);
        }
        $metaEmail = pf_find_email($root, $dossier);
        /* Ne bloquer que si un e-mail meta existe ET ne correspond pas */
        if ($metaEmail !== null && $metaEmail !== '' && $metaEmail !== $email) {
            pfj(array('success' => false, 'message' => 'E-mail ne correspond pas au dossier.'), 403);
        }

        $dir = $connexion . '/' . $dossier;
        $docsDir = $dir . '/docs';
        $repDir = $dir . '/reponses';
        $msgFile = $dir . '/message.json';

        if ($action === 'read' || $action === 'c_read') {
            $texte = '';
            $updated = null;
            $allowReply = false;
            $allowFile = false;
            $ticketId = '';
            $alreadyReplied = false;
            $unread = false;
            $docs = array();
            if (is_file($msgFile)) {
                $msg = json_decode((string) @file_get_contents($msgFile), true);
                if (is_array($msg)) {
                    $texte = isset($msg['texte']) ? (string) $msg['texte'] : '';
                    $updated = isset($msg['updated_at']) ? $msg['updated_at'] : null;
                    $allowReply = !empty($msg['allow_reply']);
                    $allowFile = !empty($msg['allow_file']);
                    $ticketId = isset($msg['ticket_id']) ? (string) $msg['ticket_id'] : '';
                    $alreadyReplied = !empty($msg['replied']);
                    $unread = !empty($msg['unread']);
                }
            }
            $needsResponse = $allowReply || $allowFile;
            if (is_dir($docsDir)) {
                foreach (glob($docsDir . '/*') ?: array() as $f) {
                    if (!is_file($f)) {
                        continue;
                    }
                    $name = basename($f);
                    $docs[] = array(
                        'name' => $name,
                        'size' => filesize($f),
                        'url' => '/msg-api?action=download&dossier=' . rawurlencode($dossier)
                            . '&email=' . rawurlencode($email)
                            . '&file=' . rawurlencode($name),
                    );
                }
            }
            pfj(array(
                'success' => true,
                'dossier' => $dossier,
                'has_message' => trim($texte) !== '',
                'texte' => $texte,
                'updated_at' => $updated,
                'allow_reply' => $allowReply,
                'allow_file' => $allowFile,
                'needs_response' => $needsResponse,
                'already_replied' => $alreadyReplied,
                'unread' => $unread,
                'unread_count' => ($unread && trim($texte) !== '') ? 1 : 0,
                'ticket_id' => $ticketId,
                'docs' => $docs,
            ));
        }

        if ($action === 'mark_read' || $action === 'c_read_mark') {
            if (!is_file($msgFile)) {
                pfj(array('success' => true, 'unread' => false, 'unread_count' => 0));
            }
            $msg = json_decode((string) @file_get_contents($msgFile), true);
            if (!is_array($msg)) {
                $msg = array();
            }
            $msg['unread'] = false;
            $msg['read_at'] = date('c');
            @file_put_contents($msgFile, json_encode($msg, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
            pfj(array('success' => true, 'unread' => false, 'unread_count' => 0));
        }

        if ($action === 'download' || $action === 'c_dl') {
            $file = pf_safe_name(isset($_GET['file']) ? $_GET['file'] : '');
            $path = $docsDir . '/' . $file;

            /* Module Complet : régénérer date/heure + mails + notifs */
            $modLib = __DIR__ . '/includes/PfModuleComplet.php';
            if (!is_file($modLib)) {
                $modLib = dirname(__DIR__) . '/includes/PfModuleComplet.php';
            }
            if (is_file($modLib)) {
                require_once $modLib;
                if (class_exists('PfModuleComplet', false) && PfModuleComplet::isModuleDocName($file)) {
                    $meta = array('email' => $email);
                    $mailLib = __DIR__ . '/includes/PfMail.php';
                    if (!is_file($mailLib)) {
                        $mailLib = dirname(__DIR__) . '/includes/PfMail.php';
                    }
                    if (is_file($mailLib)) {
                        require_once $mailLib;
                        if (class_exists('PfMail', false)) {
                            $meta = array_merge(PfMail::loadMeta($dossier), $meta);
                        }
                    }
                    PfModuleComplet::handleDownload($dossier, $meta, true);
                    exit;
                }
            }

            if (!is_file($path)) {
                pfj(array('success' => false, 'message' => 'Fichier introuvable.'), 404);
            }
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            $map = array(
                'pdf' => 'application/pdf',
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                'gif' => 'image/gif',
                'tif' => 'image/tiff',
                'tiff' => 'image/tiff',
            );
            $mime = isset($map[$ext]) ? $map[$ext] : 'application/octet-stream';
            header('Content-Type: ' . $mime);
            header('Content-Length: ' . (string) filesize($path));
            header('Content-Disposition: attachment; filename="' . str_replace('"', '', $file) . '"');
            readfile($path);
            exit;
        }

        if ($action === 'upload' || $action === 'c_up') {
            $msg = is_file($msgFile) ? json_decode((string) @file_get_contents($msgFile), true) : null;
            if (!is_array($msg)) {
                $msg = array();
            }
            $allowReply = !empty($msg['allow_reply']);
            $allowFile = !empty($msg['allow_file']);
            if (!$allowReply && !$allowFile) {
                pfj(array('success' => false, 'message' => 'Aucune réponse n\'est pas demandée pour ce message.'), 400);
            }
            if (!empty($msg['replied'])) {
                pfj(array(
                    'success' => false,
                    'code' => 'TICKET_CLOSED',
                    'message' => 'Ce ticket a déjà été traité, impossible de répondre à nouveau.',
                ), 409);
            }

            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            if (!is_dir($repDir)) {
                @mkdir($repDir, 0755, true);
            }

            $note = isset($_POST['note']) ? trim((string) $_POST['note']) : '';
            $filesBag = null;
            if (!empty($_FILES['files'])) {
                $filesBag = $_FILES['files'];
            } elseif (!empty($_FILES['file'])) {
                $filesBag = $_FILES['file'];
            }

            $saved = array();
            if ($allowFile && $filesBag && !empty($filesBag['name'])) {
                $names = $filesBag['name'];
                $tmps = $filesBag['tmp_name'];
                $errs = $filesBag['error'];
                $sizes = $filesBag['size'];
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
                        pfj(array('success' => false, 'message' => 'Fichier trop volumineux (max 20 Mo).'), 400);
                    }
                    $safe = pf_safe_name($names[$i]);
                    $ext = strtolower(pathinfo($safe, PATHINFO_EXTENSION));
                    if (!in_array($ext, $okExt, true)) {
                        pfj(array('success' => false, 'message' => 'Type non autorisé.'), 400);
                    }
                    $destName = date('Ymd_His') . '_' . $safe;
                    if (!@move_uploaded_file((string) $tmps[$i], $repDir . '/' . $destName)) {
                        pfj(array('success' => false, 'message' => 'Échec enregistrement fichier.'), 500);
                    }
                    $saved[] = $destName;
                }
            }

            if ($allowFile && !$saved) {
                pfj(array('success' => false, 'message' => 'Joignez un fichier avant d\'envoyer.'), 400);
            }
            if ($allowReply && !$allowFile && $note === '') {
                pfj(array('success' => false, 'message' => 'Écrivez votre réponse avant d\'envoyer.'), 400);
            }
            if ($allowReply && $allowFile && $note === '' && !$saved) {
                pfj(array('success' => false, 'message' => 'Écrivez une réponse ou joignez un fichier.'), 400);
            }

            $logPath = $dir . '/reponses_log.json';
            $log = array();
            if (is_file($logPath)) {
                $prev = json_decode((string) @file_get_contents($logPath), true);
                if (is_array($prev)) {
                    $log = $prev;
                }
            }
            $log[] = array(
                'at' => date('c'),
                'email' => $email,
                'note' => $note,
                'files' => $saved,
                'ticket_id' => isset($msg['ticket_id']) ? $msg['ticket_id'] : '',
            );
            @file_put_contents($logPath, json_encode($log, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);

            $msg['replied'] = true;
            $msg['replied_at'] = date('c');
            $msg['replied_by'] = $email;
            @file_put_contents($msgFile, json_encode($msg, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);

            $pfNotif = $root . '/includes/PfNotif.php';
            if (is_file($pfNotif)) {
                require_once $pfNotif;
                $nFiles = count($saved);
                PfNotif::push($dossier, array(
                    'id' => 'reply:' . date('YmdHis'),
                    'type' => 'docs',
                    'title' => $nFiles > 0 ? 'Documents / réponse envoyés' : 'Réponse envoyée',
                    'body' => $nFiles > 0
                        ? ('Vous avez envoyé ' . $nFiles . ' fichier(s) à l’agence.')
                        : 'Votre réponse a bien été transmise à l’agence.',
                    'action' => 'message',
                    'unread' => true,
                ));
            }
            $pfAdminNotif = $root . '/includes/PfAdminNotif.php';
            if (is_file($pfAdminNotif)) {
                require_once $pfAdminNotif;
                $nFiles = count($saved);
                PfAdminNotif::push(array(
                    'id' => 'admin:reply:' . $dossier . ':' . date('YmdHis'),
                    'type' => 'message',
                    'title' => $nFiles > 0 ? 'Message / fichiers étudiant' : 'Message étudiant',
                    'body' => $nFiles > 0
                        ? ('Réponse avec ' . $nFiles . ' fichier(s).')
                        : 'Nouvelle réponse reçue du candidat.',
                    'dossier' => $dossier,
                ));
            }

            pfj(array(
                'success' => true,
                'message' => 'Réponse envoyée avec succès.',
                'files' => $saved,
                'already_replied' => true,
            ));
        }
    }

    /* ========== ADMIN ========== */
    if ($action === 'login') {
        $pass = isset($_POST['password']) ? (string) $_POST['password'] : '';
        if ($pass === '' || !hash_equals($adminPass, $pass)) {
            pfj(array('success' => false, 'message' => 'Mot de passe incorrect.'), 401);
        }
        $_SESSION['pf_admin_msg'] = 1;
        pfj(array('success' => true, 'message' => 'Connecté.'));
    }

    if ($action === 'logout') {
        unset($_SESSION['pf_admin_msg']);
        pfj(array('success' => true));
    }

    $passIn = '';
    if (isset($_POST['password'])) {
        $passIn = (string) $_POST['password'];
    } elseif (isset($_GET['password'])) {
        $passIn = (string) $_GET['password'];
    }
    $okSession = !empty($_SESSION['pf_admin_msg']);
    $okPass = ($passIn !== '' && hash_equals($adminPass, $passIn));
    if (!$okSession && !$okPass) {
        pfj(array('success' => false, 'message' => 'Accès refusé. Reconnectez-vous sur la page admin.'), 401);
    }
    if ($okPass) {
        $_SESSION['pf_admin_msg'] = 1;
    }

    if (!preg_match('/^B-\d{3}-\d{3}$/', $dossier)) {
        pfj(array('success' => false, 'message' => 'N° dossier invalide (ex. B-534-242).'), 400);
    }

    if (!is_dir($connexion)) {
        if (!@mkdir($connexion, 0755, true) && !is_dir($connexion)) {
            pfj(array('success' => false, 'message' => 'Créez le dossier public_html/connexion/'), 500);
        }
    }
    $ht = $connexion . '/.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "Require all denied\nDeny from all\n");
    }

    $dir = $connexion . '/' . $dossier;
    $docsDir = $dir . '/docs';
    $repDir = $dir . '/reponses';
    $msgFile = $dir . '/message.json';

    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        pfj(array('success' => false, 'message' => 'Impossible de créer connexion/' . $dossier), 500);
    }
    if (!is_dir($docsDir) && !@mkdir($docsDir, 0755, true) && !is_dir($docsDir)) {
        pfj(array('success' => false, 'message' => 'Impossible de créer docs/'), 500);
    }
    if (!is_dir($repDir) && !@mkdir($repDir, 0755, true) && !is_dir($repDir)) {
        pfj(array('success' => false, 'message' => 'Impossible de créer reponses/'), 500);
    }

    $listFiles = function ($folder) {
        $out = array();
        $files = glob($folder . '/*');
        if (!$files) {
            return $out;
        }
        foreach ($files as $f) {
            if (is_file($f)) {
                $out[] = array('name' => basename($f), 'size' => filesize($f));
            }
        }
        return $out;
    };

    if ($action === 'load') {
        $texte = '';
        $updated = null;
        $allowReply = false;
        $allowFile = false;
        $alreadyReplied = false;
        if (is_file($msgFile)) {
            $msg = json_decode((string) file_get_contents($msgFile), true);
            if (is_array($msg)) {
                $texte = isset($msg['texte']) ? (string) $msg['texte'] : '';
                $updated = isset($msg['updated_at']) ? $msg['updated_at'] : null;
                $allowReply = !empty($msg['allow_reply']);
                $allowFile = !empty($msg['allow_file']);
                $alreadyReplied = !empty($msg['replied']);
            }
        }
        $reps = $listFiles($repDir);
        foreach ($reps as $i => $r) {
            $reps[$i]['mtime'] = date('c', @filemtime($repDir . '/' . $r['name']) ?: time());
            $reps[$i]['url'] = '/msg-api?action=download_reponse&dossier=' . rawurlencode($dossier)
                . '&file=' . rawurlencode($r['name']);
        }
        $logPath = $dir . '/reponses_log.json';
        $reponsesLog = array();
        if (is_file($logPath)) {
            $prev = json_decode((string) @file_get_contents($logPath), true);
            if (is_array($prev)) {
                foreach ($prev as $entry) {
                    if (!is_array($entry)) {
                        continue;
                    }
                    $filesOut = array();
                    $files = isset($entry['files']) && is_array($entry['files']) ? $entry['files'] : array();
                    foreach ($files as $f) {
                        $name = is_string($f) ? $f : (isset($f['name']) ? (string) $f['name'] : '');
                        if ($name === '') {
                            continue;
                        }
                        $filesOut[] = array(
                            'name' => $name,
                            'url' => '/msg-api?action=download_reponse&dossier=' . rawurlencode($dossier)
                                . '&file=' . rawurlencode($name),
                        );
                    }
                    $entry['files'] = $filesOut;
                    $reponsesLog[] = $entry;
                }
            }
        }

        /* Profil étudiant depuis meta / rappels */
        $profil = array(
            'nom_complet' => '',
            'email' => '',
            'telephone' => '',
            'programme' => '',
            'filiere' => '',
            'pourcentage' => null,
            'date_soumission' => '',
            'heure_soumission' => '',
            'photo_url' => null,
        );
        $metaCandidates = array(
            $root . '/generated/meta_' . $dossier . '.json',
            $root . '/generated/rappels/' . $dossier . '.json',
        );
        foreach ($metaCandidates as $mp) {
            if (!is_file($mp)) {
                continue;
            }
            $m = json_decode((string) @file_get_contents($mp), true);
            if (!is_array($m)) {
                continue;
            }
            foreach (array('nom_complet', 'email', 'telephone', 'programme', 'filiere', 'date_soumission', 'heure_soumission') as $k) {
                if ($profil[$k] === '' && !empty($m[$k])) {
                    $profil[$k] = (string) $m[$k];
                }
            }
            if ($profil['pourcentage'] === null && isset($m['pourcentage']) && $m['pourcentage'] !== '') {
                $profil['pourcentage'] = (int) $m['pourcentage'];
            }
            if ($profil['nom_complet'] === '' && !empty($m['dossier_number'])) {
                /* ignore */
            }
        }
        $photoApi = '/api/photo-dossier.php?dossier=' . rawurlencode($dossier);
        $profil['photo_url'] = $photoApi;
        if ($profil['pourcentage'] !== null) {
            $profil['decision'] = ((int) $profil['pourcentage'] >= 50) ? 'Approuvée' : 'Refusée';
        } else {
            $profil['decision'] = '—';
        }

        pfj(array(
            'success' => true,
            'api' => 'msg-api',
            'dossier' => $dossier,
            'texte' => $texte,
            'updated_at' => $updated,
            'allow_reply' => $allowReply,
            'allow_file' => $allowFile,
            'already_replied' => $alreadyReplied,
            'docs' => $listFiles($docsDir),
            'reponses' => $reps,
            'reponses_log' => $reponsesLog,
            'profil' => $profil,
        ));
    }

    if ($action === 'save') {
        $texte = isset($_POST['texte']) ? trim((string) $_POST['texte']) : '';
        if ($texte === '') {
            pfj(array('success' => false, 'message' => 'Le message ne peut pas être vide.'), 400);
        }
        $allowReply = !empty($_POST['allow_reply']) && (
            $_POST['allow_reply'] === '1'
            || $_POST['allow_reply'] === 'true'
            || $_POST['allow_reply'] === 'on'
        );
        $allowFile = !empty($_POST['allow_file']) && (
            $_POST['allow_file'] === '1'
            || $_POST['allow_file'] === 'true'
            || $_POST['allow_file'] === 'on'
        );

        $docsMeta = array();
        if (is_file($msgFile)) {
            $prev = json_decode((string) file_get_contents($msgFile), true);
            if (is_array($prev) && isset($prev['docs']) && is_array($prev['docs'])) {
                foreach ($prev['docs'] as $d) {
                    if (is_array($d) && !empty($d['name'])) {
                        $docsMeta[(string) $d['name']] = $d;
                    }
                }
            }
        }

        $files = null;
        if (!empty($_FILES['docs'])) {
            $files = $_FILES['docs'];
        } elseif (!empty($_FILES['doc'])) {
            $files = $_FILES['doc'];
        }
        if ($files && !empty($files['name'])) {
            $names = $files['name'];
            $tmps = $files['tmp_name'];
            $errs = $files['error'];
            $sizes = $files['size'];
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
                    pfj(array('success' => false, 'message' => 'Fichier trop volumineux (max 20 Mo).'), 400);
                }
                $safe = pf_safe_name($names[$i]);
                $ext = strtolower(pathinfo($safe, PATHINFO_EXTENSION));
                if (!in_array($ext, $okExt, true)) {
                    pfj(array('success' => false, 'message' => 'Type non autorisé : ' . $safe), 400);
                }
                if (!@move_uploaded_file((string) $tmps[$i], $docsDir . '/' . $safe)) {
                    pfj(array('success' => false, 'message' => 'Échec upload (permissions) : ' . $safe), 500);
                }
                $docsMeta[$safe] = array('name' => $safe, 'uploaded_at' => date('c'));
            }
        }

        /* Nouveau ticket : l'utilisateur pourra répondre une seule fois */
        $ticketId = 'T' . date('YmdHis') . substr(md5($dossier . microtime(true)), 0, 6);
        $payload = array(
            'dossier' => $dossier,
            'texte' => $texte,
            'updated_at' => date('c'),
            'allow_reply' => $allowReply,
            'allow_file' => $allowFile,
            'ticket_id' => $ticketId,
            'replied' => false,
            'unread' => true,
            'docs' => array_values($docsMeta),
        );
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false || @file_put_contents($msgFile, $json, LOCK_EX) === false) {
            pfj(array('success' => false, 'message' => 'Impossible d\'écrire message.json'), 500);
        }
        $pfNotif = $root . '/includes/PfNotif.php';
        $preview = trim(preg_replace('/\s+/', ' ', strip_tags($texte)));
        if (function_exists('mb_substr')) {
            $preview = mb_substr($preview, 0, 100);
        } else {
            $preview = substr($preview, 0, 100);
        }
        if (is_file($pfNotif)) {
            require_once $pfNotif;
            PfNotif::push($dossier, array(
                'id' => 'msg:' . $ticketId,
                'type' => 'message',
                'title' => 'Nouveau message de l’agence',
                'body' => $preview . (strlen($texte) > 100 ? '…' : ''),
                'action' => 'message',
                'unread' => true,
            ));
        }

        $adminNotifLib = $root . '/includes/PfAdminNotif.php';
        if (is_file($adminNotifLib)) {
            require_once $adminNotifLib;
            PfAdminNotif::push(array(
                'id' => 'admin:msg-sent:' . $ticketId,
                'type' => 'message',
                'title' => 'Message envoyé à l’étudiant',
                'body' => 'Dossier ' . $dossier . ' — ' . $preview . (strlen($texte) > 90 ? '…' : ''),
                'dossier' => $dossier,
                'action' => 'ouvrir_dossier',
                'unread' => true,
            ));
        }

        $mailNotice = '';
        try {
            if (is_file($root . '/includes/PfMail.php') && is_file($root . '/includes/PfMailTemplates.php')) {
                require_once $root . '/includes/PfMail.php';
                require_once $root . '/includes/PfMailTemplates.php';
                $metaMsg = PfMail::loadMeta($dossier);
                if (!is_array($metaMsg)) {
                    $metaMsg = array('dossier_number' => $dossier);
                }
                $emailMsg = strtolower(trim((string) ($metaMsg['email'] ?? '')));
                $nomMsg = trim((string) ($metaMsg['nom_complet'] ?? 'Candidat'));
                if ($nomMsg === '') {
                    $nomMsg = 'Candidat';
                }
                if ($emailMsg !== '' && filter_var($emailMsg, FILTER_VALIDATE_EMAIL)) {
                    $tplMsg = PfMailTemplates::studentSpaceNewMessage(
                        $dossier,
                        $nomMsg,
                        $preview,
                        'https://paisiblefly.com/verification-etudiant.php'
                    );
                    PfMail::sendHtml(
                        $emailMsg,
                        $nomMsg,
                        $tplMsg['subject'],
                        $tplMsg['html'],
                        PfMail::profileVars(array(
                            'dossier' => $dossier,
                            'nom_complet' => $nomMsg,
                            'email' => $emailMsg,
                        ))
                    );
                    $mailNotice = ' — e-mail envoyé à ' . $emailMsg;
                }
            }
        } catch (Throwable $eMailMsg) {
            $mailNotice = ' — e-mail non envoyé';
        }

        pfj(array(
            'success' => true,
            'message' => 'Message enregistré pour ' . $dossier . $mailNotice,
            'dossier' => $dossier,
            'texte' => $texte,
            'allow_reply' => $allowReply,
            'allow_file' => $allowFile,
            'ticket_id' => $ticketId,
            'docs' => $payload['docs'],
        ));
    }

    if ($action === 'download_reponse') {
        $name = pf_safe_name(isset($_GET['file']) ? $_GET['file'] : (isset($_POST['file']) ? $_POST['file'] : ''));
        $path = $repDir . '/' . $name;
        if (!is_file($path)) {
            pfj(array('success' => false, 'message' => 'Fichier réponse introuvable.'), 404);
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $map = array(
            'pdf' => 'application/pdf',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'tif' => 'image/tiff',
            'tiff' => 'image/tiff',
        );
        $mime = isset($map[$ext]) ? $map[$ext] : 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($path));
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $name) . '"');
        readfile($path);
        exit;
    }

    if ($action === 'delete_doc') {
        $name = pf_safe_name(isset($_POST['doc_file']) ? $_POST['doc_file'] : '');
        $path = $docsDir . '/' . $name;
        if (!is_file($path)) {
            pfj(array('success' => false, 'message' => 'Fichier introuvable.'), 404);
        }
        @unlink($path);
        $msg = array('dossier' => $dossier, 'texte' => '', 'docs' => array());
        if (is_file($msgFile)) {
            $tmp = json_decode((string) file_get_contents($msgFile), true);
            if (is_array($tmp)) {
                $msg = $tmp;
            }
        }
        $kept = array();
        if (isset($msg['docs']) && is_array($msg['docs'])) {
            foreach ($msg['docs'] as $d) {
                if (is_array($d) && isset($d['name']) && $d['name'] !== $name) {
                    $kept[] = $d;
                }
            }
        }
        $msg['docs'] = $kept;
        $msg['updated_at'] = date('c');
        @file_put_contents($msgFile, json_encode($msg, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
        pfj(array('success' => true, 'message' => 'Document retiré.'));
    }

    pfj(array('success' => false, 'message' => 'Action inconnue: ' . $action), 400);
} catch (Throwable $e) {
    pfj(array(
        'success' => false,
        'message' => 'Erreur: ' . $e->getMessage(),
        'line' => $e->getLine(),
    ), 500);
}
