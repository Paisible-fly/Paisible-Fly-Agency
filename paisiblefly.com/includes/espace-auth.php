<?php
/**
 * API espace utilisateur — inscription, connexion OTP, reset.
 * POST JSON { action, csrf, ... }
 */
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

function pf_espace_json(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$root = dirname(__DIR__);
require_once $root . '/includes/PfEspaceUsers.php';
require_once $root . '/includes/PfEspaceOAuth.php';
require_once $root . '/includes/PfOtp.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['serve']) && (string) $_GET['serve'] === 'photo') {
    $user = PfEspaceUsers::currentUser();
    if (!$user) {
        http_response_code(401);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Non connecté.';
        exit;
    }
    $path = PfEspaceUsers::photoPathForId((int) $user['id']);
    if ($path === null || !is_file($path)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Aucune photo.';
        exit;
    }
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $mime = 'image/jpeg';
    if ($ext === 'png') {
        $mime = 'image/png';
    } elseif ($ext === 'webp') {
        $mime = 'image/webp';
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string) filesize($path));
    header('Cache-Control: private, max-age=60');
    readfile($path);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $user = PfEspaceUsers::currentUser();
    pf_espace_json([
        'success' => true,
        'csrf' => PfEspaceUsers::csrfToken(),
        'user' => $user ? [
            'id' => (int) $user['id'],
            'nom' => (string) $user['nom'],
            'email' => (string) $user['email'],
            'has_photo' => PfEspaceUsers::hasPhoto((int) $user['id']),
        ] : null,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    pf_espace_json(['success' => false, 'message' => 'Méthode non autorisée.'], 405);
}

$raw = file_get_contents('php://input');
$body = json_decode((string) $raw, true);
if (!is_array($body)) {
    $body = $_POST;
}

$action = strtolower(trim((string) ($body['action'] ?? '')));
$csrf = (string) ($body['csrf'] ?? '');
if ($action !== 'session' && !PfEspaceUsers::csrfCheck($csrf)) {
    pf_espace_json(['success' => false, 'message' => 'Session expirée. Rechargez la page.'], 403);
}

try {
    if ($action === 'signup') {
        $created = PfEspaceUsers::startSignup(
            (string) ($body['nom'] ?? ''),
            (string) ($body['email'] ?? ''),
            (string) ($body['telephone'] ?? ''),
            (string) ($body['password'] ?? ''),
            (string) ($body['password2'] ?? ''),
            (string) ($body['dial'] ?? '+243')
        );
        pf_espace_json([
            'success' => true,
            'step' => 'login',
            'email' => $created['email'],
            'message' => 'Compte créé. Un e-mail de confirmation vous a été envoyé. Connectez-vous pour accéder à votre espace (un code OTP vous sera demandé).',
        ]);
    }

    if ($action === 'login') {
        $otp = PfEspaceUsers::startLogin(
            (string) ($body['email'] ?? ''),
            (string) ($body['password'] ?? '')
        );
        $where = ((string) ($otp['otp_channel'] ?? '') === 'sms')
            ? ('par SMS' . (!empty($otp['phone_masked']) ? (' au ' . $otp['phone_masked']) : ''))
            : ('à ' . $otp['email_masked']);
        $msg = 'Un code à 6 chiffres a été envoyé ' . $where;
        if (!empty($otp['whatsapp_ok'])) {
            $msg .= ', et aussi sur WhatsApp';
        }
        pf_espace_json([
            'success' => true,
            'step' => 'otp',
            'message' => $msg . '.',
            'challenge_id' => $otp['challenge_id'],
            'expires_in' => $otp['expires_in'],
            'email_masked' => $otp['email_masked'],
            'phone_masked' => $otp['phone_masked'] ?? '',
            'otp_channel' => $otp['otp_channel'] ?? 'email',
            'whatsapp_ok' => !empty($otp['whatsapp_ok']),
        ]);
    }

    if ($action === 'login_otp_fallback_whatsapp' || $action === 'otp_fallback_whatsapp') {
        $otp = PfEspaceUsers::loginOtpFallbackWhatsapp((string) ($body['challenge_id'] ?? ''));
        pf_espace_json([
            'success' => true,
            'message' => 'Un code WhatsApp à 6 chiffres a été envoyé' . (!empty($otp['phone_masked']) ? (' au ' . $otp['phone_masked']) : '') . '.',
            'challenge_id' => $otp['challenge_id'],
            'expires_in' => $otp['expires_in'],
            'email_masked' => $otp['email_masked'] ?? '',
            'phone_masked' => $otp['phone_masked'] ?? '',
            'otp_channel' => 'whatsapp',
            'whatsapp_ok' => true,
        ]);
    }

    if ($action === 'login_otp_fallback_sms' || $action === 'otp_fallback_sms') {
        $otp = PfEspaceUsers::loginOtpFallbackSms((string) ($body['challenge_id'] ?? ''));
        $msg = 'Un code SMS à 6 chiffres a été envoyé' . (!empty($otp['phone_masked']) ? (' au ' . $otp['phone_masked']) : '');
        if (!empty($otp['whatsapp_ok'])) {
            $msg .= ', et aussi sur WhatsApp';
        }
        pf_espace_json([
            'success' => true,
            'message' => $msg . '.',
            'challenge_id' => $otp['challenge_id'],
            'expires_in' => $otp['expires_in'],
            'email_masked' => $otp['email_masked'] ?? '',
            'phone_masked' => $otp['phone_masked'] ?? '',
            'otp_channel' => 'sms',
            'whatsapp_ok' => !empty($otp['whatsapp_ok']),
        ]);
    }

    if ($action === 'login_otp_fallback_email' || $action === 'otp_fallback_email') {
        $otp = PfEspaceUsers::loginOtpFallbackEmail((string) ($body['challenge_id'] ?? ''));
        $msg = 'Un code à 6 chiffres a été envoyé à ' . ($otp['email_masked'] ?? 'votre e-mail');
        if (!empty($otp['whatsapp_ok'])) {
            $msg .= ', et aussi sur WhatsApp';
        }
        pf_espace_json([
            'success' => true,
            'message' => $msg . '.',
            'challenge_id' => $otp['challenge_id'],
            'expires_in' => $otp['expires_in'],
            'email_masked' => $otp['email_masked'] ?? '',
            'phone_masked' => $otp['phone_masked'] ?? '',
            'otp_channel' => 'email',
            'whatsapp_ok' => !empty($otp['whatsapp_ok']),
        ]);
    }

    if ($action === 'otp_verify') {
        $out = PfEspaceUsers::verifyOtp(
            (string) ($body['challenge_id'] ?? ''),
            (string) ($body['code'] ?? ($body['otp'] ?? ''))
        );
        pf_espace_json([
            'success' => true,
            'step' => 'done',
            'message' => 'Connexion réussie.',
            'user' => $out['user'],
            'csrf' => PfEspaceUsers::csrfToken(),
        ]);
    }

    if ($action === 'otp_resend') {
        $otp = PfOtp::resend((string) ($body['challenge_id'] ?? ''));
        $msg = 'Nouveau code envoyé à ' . $otp['email_masked'];
        if (!empty($otp['whatsapp_ok'])) {
            $msg .= ', et aussi sur WhatsApp';
        }
        pf_espace_json([
            'success' => true,
            'message' => $msg . '.',
            'challenge_id' => $otp['challenge_id'],
            'expires_in' => $otp['expires_in'],
            'email_masked' => $otp['email_masked'],
            'phone_masked' => $otp['phone_masked'] ?? '',
            'otp_channel' => $otp['otp_channel'] ?? 'email',
            'whatsapp_ok' => !empty($otp['whatsapp_ok']),
        ]);
    }

    if ($action === 'forgot') {
        PfEspaceUsers::forgot((string) ($body['email'] ?? ''));
        pf_espace_json([
            'success' => true,
            'message' => 'Si un compte existe pour cet e-mail, un lien de réinitialisation vient d’être envoyé.',
        ]);
    }

    if ($action === 'reset') {
        PfEspaceUsers::resetPassword(
            (string) ($body['token'] ?? ''),
            (string) ($body['password'] ?? ''),
            (string) ($body['password2'] ?? '')
        );
        pf_espace_json([
            'success' => true,
            'message' => 'Mot de passe mis à jour. Vous pouvez vous connecter.',
            'step' => 'login',
        ]);
    }

    if ($action === 'logout') {
        PfEspaceUsers::logout();
        pf_espace_json([
            'success' => true,
            'message' => 'Vous êtes déconnecté.',
            'csrf' => PfEspaceUsers::csrfToken(),
        ]);
    }

    if ($action === 'photo') {
        $u = PfEspaceUsers::currentUser();
        if (!$u) {
            pf_espace_json(['success' => false, 'message' => 'Connectez-vous.'], 401);
        }
        if (empty($_FILES['photo']) || !is_array($_FILES['photo'])) {
            pf_espace_json(['success' => false, 'message' => 'Choisissez une photo.'], 400);
        }
        PfEspaceUsers::savePhoto((int) $u['id'], $_FILES['photo']);
        pf_espace_json([
            'success' => true,
            'message' => 'Photo de profil enregistrée.',
            'user' => [
                'id' => (int) $u['id'],
                'nom' => (string) $u['nom'],
                'email' => (string) $u['email'],
                'has_photo' => true,
            ],
        ]);
    }

    if ($action === 'profile_update') {
        $u = PfEspaceUsers::currentUser();
        if (!$u) {
            pf_espace_json(['success' => false, 'message' => 'Connectez-vous.'], 401);
        }
        $user = PfEspaceUsers::updateProfile((int) $u['id'], (string) ($body['nom'] ?? ''));
        pf_espace_json([
            'success' => true,
            'message' => 'Profil mis à jour.',
            'user' => $user,
        ]);
    }

    if ($action === 'password_change') {
        $u = PfEspaceUsers::currentUser();
        if (!$u) {
            pf_espace_json(['success' => false, 'message' => 'Connectez-vous.'], 401);
        }
        PfEspaceUsers::changePassword(
            (int) $u['id'],
            (string) ($body['password_current'] ?? ''),
            (string) ($body['password'] ?? ''),
            (string) ($body['password2'] ?? '')
        );
        pf_espace_json([
            'success' => true,
            'message' => 'Mot de passe mis à jour.',
        ]);
    }

    if ($action === 'voyage_mine') {
        $u = PfEspaceUsers::currentUser();
        if (!$u) {
            pf_espace_json(['success' => false, 'message' => 'Connectez-vous.'], 401);
        }
        require_once $root . '/includes/PfVoyageStore.php';
        $rows = PfVoyageStore::listByEmail((string) ($u['email'] ?? ''));
        $safe = [];
        foreach ($rows as $r) {
            $safe[] = [
                'code' => (string) ($r['code'] ?? ''),
                'destination' => (string) ($r['destination'] ?? ''),
                'type_visa' => (string) ($r['type_visa'] ?? ''),
                'status' => (string) ($r['status'] ?? 'recu'),
                'status_label' => (string) ($r['status_label'] ?? 'Reçu'),
                'created_at' => (string) ($r['created_at'] ?? ''),
                'allow_reply' => !empty($r['allow_reply']),
                'messages' => $r['messages'] ?? [],
            ];
        }
        pf_espace_json(['success' => true, 'dossiers' => $safe]);
    }

    if ($action === 'voyage_reply') {
        $u = PfEspaceUsers::currentUser();
        if (!$u) {
            pf_espace_json(['success' => false, 'message' => 'Connectez-vous.'], 401);
        }
        require_once $root . '/includes/PfVoyageStore.php';
        $code = (string) ($body['code'] ?? '');
        $row = PfVoyageReservation::loadRow($code);
        if ($row === null || strtolower((string) ($row['email'] ?? '')) !== strtolower((string) ($u['email'] ?? ''))) {
            pf_espace_json(['success' => false, 'message' => 'Dossier introuvable.'], 404);
        }
        PfVoyageStore::addMessage($code, 'client', (string) ($body['texte'] ?? ''), (string) ($u['nom'] ?? ''));
        $full = PfVoyageStore::get($code);
        pf_espace_json([
            'success' => true,
            'message' => 'Message envoyé.',
            'dossier' => $full ? [
                'code' => (string) ($full['code'] ?? ''),
                'allow_reply' => !empty($full['allow_reply']),
                'messages' => $full['messages'] ?? [],
                'status' => (string) ($full['status'] ?? 'recu'),
                'status_label' => (string) ($full['status_label'] ?? ''),
            ] : null,
        ]);
    }

    if ($action === 'oauth_start') {
        $p = strtolower(trim((string) ($body['provider'] ?? '')));
        if ($p === 'google') {
            pf_espace_json(['success' => true, 'url' => PfEspaceOAuth::startUrl('google')]);
        }
        throw new RuntimeException('La connexion ' . ($p !== '' ? $p : 'réseau social') . ' sera activée ensuite. Utilisez e-mail + mot de passe pour le moment.');
    }

    if ($action === 'dossiers_mine') {
        $u = PfEspaceUsers::currentUser();
        if (!$u) {
            pf_espace_json(['success' => false, 'message' => 'Connectez-vous.'], 401);
        }
        require_once $root . '/includes/PfEspaceDossiers.php';
        $items = PfEspaceDossiers::hydrateForUser((int) $u['id'], (string) ($u['email'] ?? ''));
        pf_espace_json(['success' => true, 'dossiers' => $items]);
    }

    if ($action === 'dossier_link') {
        $u = PfEspaceUsers::currentUser();
        if (!$u) {
            pf_espace_json(['success' => false, 'message' => 'Connectez-vous.'], 401);
        }
        require_once $root . '/includes/PfEspaceDossiers.php';
        $kind = strtolower(trim((string) ($body['kind'] ?? 'visa')));
        $code = (string) ($body['code'] ?? '');
        $accountEmail = (string) ($u['email'] ?? '');
        if (trim($accountEmail) === '') {
            pf_espace_json([
                'success' => false,
                'message' => 'Compte sans adresse e-mail. Impossible d’ajouter un dossier.',
            ], 400);
        }
        if ($kind === 'visa') {
            $res = PfEspaceDossiers::linkVisa((int) $u['id'], $code, $accountEmail);
        } elseif ($kind === 'passeport') {
            $res = PfEspaceDossiers::linkPasseport((int) $u['id'], $code, $accountEmail);
        } elseif ($kind === 'nif') {
            $res = PfEspaceDossiers::linkNif((int) $u['id'], $code, $accountEmail);
        } else {
            pf_espace_json(['success' => false, 'message' => 'Type de dossier inconnu.'], 400);
        }
        if (empty($res['ok'])) {
            pf_espace_json([
                'success' => false,
                'message' => (string) ($res['message'] ?? 'Échec.'),
                'code' => 'security_email_mismatch',
            ], 403);
        }
        pf_espace_json([
            'success' => true,
            'message' => (string) ($res['message'] ?? 'OK'),
            'item' => $res['item'] ?? null,
        ]);
    }

    pf_espace_json(['success' => false, 'message' => 'Action invalide.'], 400);
} catch (InvalidArgumentException $e) {
    $out = ['success' => false, 'message' => $e->getMessage()];
    if ($e->getMessage() === PfEspaceUsers::MSG_EMAIL_TAKEN) {
        $out['code'] = 'email_taken';
    }
    pf_espace_json($out, 400);
} catch (Throwable $e) {
    pf_espace_json(['success' => false, 'message' => $e->getMessage()], 400);
}
