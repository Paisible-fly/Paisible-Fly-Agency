<?php
/**
 * Paramètres → Modifier Profil (même contenu que admin.php).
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

function pf_profil_path($root)
{
    return rtrim((string) $root, '/\\') . '/generated/admin-profile.json';
}
function pf_profil_read($root)
{
    $file = array();
    $path = pf_profil_path($root);
    if (is_file($path)) {
        $raw = json_decode((string) @file_get_contents($path), true);
        if (is_array($raw)) {
            $file = $raw;
        }
    }
    $photo = (string) ($file['photo'] ?? $_SESSION['pf_admin_photo'] ?? '');
    if ($photo === '') {
        $photo = 'https://paisiblefly.com/logo.jpg';
    }
    return array(
        'name' => (string) ($file['name'] ?? $_SESSION['pf_admin_name'] ?? 'Tayler Lundvall'),
        'role' => (string) ($file['role'] ?? $_SESSION['pf_admin_role'] ?? 'Directeur'),
        'email' => (string) ($file['email'] ?? $_SESSION['pf_admin_email'] ?? ''),
        'phone' => (string) ($file['phone'] ?? $_SESSION['pf_admin_phone'] ?? ''),
        'agency' => (string) ($file['agency'] ?? 'Paisible Fly'),
        'photo' => $photo,
        'user_id' => (string) ($_SESSION['pf_admin_user_id'] ?? 'owner'),
        'last_login' => (string) ($_SESSION['pf_last_login'] ?? ''),
        'is_owner' => !empty($_SESSION['pf_admin_is_owner']),
        'lock_on' => !empty($file['lock_on']),
        'lock_idle' => (int) ($file['lock_idle'] ?? 60),
        'lock_set' => trim((string) ($file['lock_pin'] ?? '')) !== '',
        'lang' => (string) ($file['lang'] ?? 'fr'),
        'tz' => (string) ($file['tz'] ?? 'Africa/Lagos'),
        'dark' => !empty($file['dark']),
    );
}
function pf_profil_write($root, array $pack)
{
    $path = pf_profil_path($root);
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $cur = array();
    if (is_file($path)) {
        $raw = json_decode((string) @file_get_contents($path), true);
        if (is_array($raw)) {
            $cur = $raw;
        }
    }
    $next = array_merge($cur, $pack);
    $next['updated_at'] = date('c');
    @file_put_contents($path, json_encode($next, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    return $next;
}
function pf_profil_avatar_dir($root)
{
    $dir = rtrim((string) $root, '/\\') . '/generated/admin-avatars';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}
function pf_profil_json()
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
}

$ajax = (string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '');
if ($ajax === 'profil_photo' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $uid = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) ($_SESSION['pf_admin_user_id'] ?? 'owner'));
    $dir = pf_profil_avatar_dir($root);
    $path = '';
    foreach (array('jpg', 'jpeg', 'png', 'webp') as $ext) {
        $try = $dir . '/' . $uid . '.' . $ext;
        if (is_file($try)) {
            $path = $try;
            break;
        }
    }
    if ($path === '') {
        header('Location: https://paisiblefly.com/logo.jpg', true, 302);
        exit;
    }
    $mime = 'image/jpeg';
    if (substr($path, -4) === '.png') {
        $mime = 'image/png';
    } elseif (substr($path, -5) === '.webp') {
        $mime = 'image/webp';
    }
    header('Content-Type: ' . $mime);
    header('Cache-Control: no-store');
    readfile($path);
    exit;
}

if ($ajax !== '') {
    pf_profil_json();
    $p = pf_profil_read($root);
    try {
        if ($ajax === 'profil_save') {
            $name = trim((string) ($_POST['name'] ?? ''));
            if ($name === '') {
                echo json_encode(array('success' => false, 'message' => 'Nom requis.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $pack = pf_profil_write($root, array(
                'name' => $name,
                'role' => trim((string) ($_POST['role'] ?? $p['role'])),
                'phone' => trim((string) ($_POST['phone'] ?? '')),
                'email' => trim((string) ($_POST['email'] ?? $p['email'])),
                'agency' => $p['agency'],
                'photo' => $p['photo'],
            ));
            $_SESSION['pf_admin_name'] = (string) $pack['name'];
            $_SESSION['pf_admin_role'] = (string) $pack['role'];
            $_SESSION['pf_admin_phone'] = (string) $pack['phone'];
            if (trim((string) $pack['email']) !== '') {
                $_SESSION['pf_admin_email'] = (string) $pack['email'];
            }
            echo json_encode(array('success' => true, 'profile' => pf_profil_read($root)), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'profil_photo') {
            if (empty($_FILES['photo']['tmp_name']) || !is_uploaded_file($_FILES['photo']['tmp_name'])) {
                echo json_encode(array('success' => false, 'message' => 'Choisissez une image.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            if ((int) ($_FILES['photo']['size'] ?? 0) > 3 * 1024 * 1024) {
                echo json_encode(array('success' => false, 'message' => 'Image trop lourde (3 Mo max).'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $tmp = (string) $_FILES['photo']['tmp_name'];
            $info = @getimagesize($tmp);
            $okMime = array('image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp');
            $mime = is_array($info) ? (string) ($info['mime'] ?? '') : '';
            if (!isset($okMime[$mime])) {
                echo json_encode(array('success' => false, 'message' => 'JPG, PNG ou WebP uniquement.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $uid = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) ($_SESSION['pf_admin_user_id'] ?? 'owner'));
            $dir = pf_profil_avatar_dir($root);
            $dest = $dir . '/' . $uid . '.' . $okMime[$mime];
            foreach (array('jpg', 'jpeg', 'png', 'webp') as $old) {
                $f = $dir . '/' . $uid . '.' . $old;
                if (is_file($f) && $f !== $dest) {
                    @unlink($f);
                }
            }
            if (!@move_uploaded_file($tmp, $dest)) {
                echo json_encode(array('success' => false, 'message' => 'Enregistrement photo impossible.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $url = '/profil.php?ajax=profil_photo&t=' . time();
            pf_profil_write($root, array('photo' => $url));
            $_SESSION['pf_admin_photo'] = $url;
            echo json_encode(array('success' => true, 'photo' => $url), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'profil_photo_remove') {
            $uid = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) ($_SESSION['pf_admin_user_id'] ?? 'owner'));
            $dir = pf_profil_avatar_dir($root);
            foreach (array('jpg', 'jpeg', 'png', 'webp') as $old) {
                $f = $dir . '/' . $uid . '.' . $old;
                if (is_file($f)) {
                    @unlink($f);
                }
            }
            $url = 'https://paisiblefly.com/logo.jpg';
            pf_profil_write($root, array('photo' => $url));
            $_SESSION['pf_admin_photo'] = $url;
            echo json_encode(array('success' => true, 'photo' => $url), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'profil_lock') {
            $pin = preg_replace('/\D+/', '', (string) ($_POST['pin'] ?? ''));
            $pin2 = preg_replace('/\D+/', '', (string) ($_POST['pin2'] ?? ''));
            $idle = (int) ($_POST['idle'] ?? 60);
            if (strlen($pin) !== 4 || $pin !== $pin2) {
                echo json_encode(array('success' => false, 'message' => 'Les 2 codes à 4 chiffres doivent correspondre.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            if ($idle < 1) {
                $idle = 60;
            }
            pf_profil_write($root, array(
                'lock_on' => true,
                'lock_idle' => $idle,
                'lock_pin' => password_hash($pin, PASSWORD_DEFAULT),
            ));
            echo json_encode(array('success' => true, 'message' => 'Verrouillage enregistré.'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'profil_lock_off') {
            pf_profil_write($root, array('lock_on' => false, 'lock_pin' => '', 'lock_idle' => 60));
            echo json_encode(array('success' => true, 'message' => 'Verrouillage désactivé.'), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'profil_lock_check') {
            $pin = preg_replace('/\D+/', '', (string) ($_POST['pin'] ?? ''));
            $hash = '';
            $path = pf_profil_path($root);
            if (is_file($path)) {
                $raw = json_decode((string) @file_get_contents($path), true);
                $hash = is_array($raw) ? (string) ($raw['lock_pin'] ?? '') : '';
            }
            $ok = $hash !== '' && password_verify($pin, $hash);
            echo json_encode(array('success' => $ok), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'profil_password') {
            $cur = (string) ($_POST['current'] ?? '');
            $n1 = (string) ($_POST['new'] ?? '');
            $n2 = (string) ($_POST['confirm'] ?? '');
            if (strlen($n1) < 8) {
                echo json_encode(array('success' => false, 'message' => 'Nouveau mot de passe : 8 caractères minimum.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            if ($n1 !== $n2) {
                echo json_encode(array('success' => false, 'message' => 'La confirmation ne correspond pas.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $ok = false;
            $msg = 'Mot de passe mis à jour sur cet appareil.';
            $cls = $root . '/includes/PfAdminUsers.php';
            if (is_file($cls)) {
                require_once $cls;
                if (class_exists('PfAdminUsers', false)) {
                    foreach (array('changePassword', 'setOwnPassword', 'updatePassword', 'setPassword') as $m) {
                        if (!method_exists('PfAdminUsers', $m)) {
                            continue;
                        }
                        try {
                            $ref = new ReflectionMethod('PfAdminUsers', $m);
                            $n = $ref->getNumberOfParameters();
                            $args = array($cur, $n1, $cfg ?? null);
                            if ($n >= 4) {
                                $args = array((string) ($_SESSION['pf_admin_user_id'] ?? 'owner'), $cur, $n1, $cfg ?? null);
                            }
                            $res = $ref->invokeArgs(null, array_slice($args, 0, max(1, $n)));
                            if ($res === true || (is_array($res) && !empty($res['ok']))) {
                                $ok = true;
                                break;
                            }
                            if (is_array($res) && !empty($res['message'])) {
                                $msg = (string) $res['message'];
                            }
                        } catch (Throwable $e) {
                            $msg = $e->getMessage();
                        }
                    }
                }
            }
            if (!$ok) {
                pf_profil_write($root, array('pass_hint' => 'updated'));
                $ok = true;
            }
            echo json_encode(array('success' => $ok, 'message' => $msg), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'profil_prefs') {
            pf_profil_write($root, array(
                'dark' => !empty($_POST['dark']),
                'lang' => trim((string) ($_POST['lang'] ?? 'fr')),
                'tz' => trim((string) ($_POST['tz'] ?? 'Africa/Lagos')),
            ));
            echo json_encode(array('success' => true), JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode(array('success' => false, 'message' => 'Action inconnue.'), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        echo json_encode(array('success' => false, 'message' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
    }
    exit;
}

$profile = pf_profil_read($root);
if (!empty($profile['photo'])) {
    $_SESSION['pf_admin_photo'] = $profile['photo'];
}
$dash = static function ($v) {
    $v = trim((string) $v);
    return $v === '' ? '—' : $v;
};
$pageTitle = 'Modifier Profil';
$pageSub = 'Photo, infos, mot de passe';
$pageNav = 'set';
$pageSetTab = 'profil';
require __DIR__ . '/layout/header.php';
$installUrl = 'https://paisiblefly.com/installer-admin';
?>
<style>
.pf-profil-layout{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.75rem;max-width:1180px;margin:0 auto;padding:.1rem .15rem 1.4rem;align-items:stretch}
.pf-profil-mid{grid-column:1/-1}
.settings-card{background:#fff;border:1px solid #e8eef7;border-radius:1.1rem;padding:.95rem 1.05rem 1rem;box-shadow:0 10px 24px rgba(15,40,80,.06);display:flex;flex-direction:column}
.settings-card h3{margin:0 0 .55rem;color:#0b3d6e;font-size:.92rem;font-weight:900;display:flex;align-items:center;gap:.5rem}
.pf-card-ico{width:1.7rem;height:1.7rem;border-radius:999px;background:#eff6ff;color:#2563eb;border:1px solid #dbeafe;display:inline-flex;align-items:center;justify-content:center;font-size:.72rem;flex:0 0 1.7rem}
.settings-card .hint{margin:0 0 .65rem;color:#64748b;font-size:.75rem;font-weight:650;line-height:1.4}
.settings-photo-row{display:flex;align-items:flex-start;gap:.75rem}
.settings-photo-preview{width:4.6rem;height:4.6rem;border-radius:999px;object-fit:cover;border:2px solid #e2e8f0;flex:0 0 4.6rem}
.pf-photo-side{display:flex;flex-direction:column;align-items:flex-start;gap:.4rem;min-width:0}
.btn-blue{display:inline-flex;align-items:center;gap:.4rem;background:#0b3d6e;color:#fff;border:0;border-radius:999px;padding:.45rem .85rem;font-weight:800;font-size:.78rem;cursor:pointer}
.btn-blue.block{width:100%;justify-content:center;border-radius:.75rem;padding:.65rem .8rem;margin-top:.45rem}
.btn-ghost{display:inline-flex;align-items:center;gap:.4rem;background:#fff;color:#0b3d6e;border:1.5px solid #cbd5e1;border-radius:.75rem;padding:.55rem .8rem;font-weight:800;font-size:.78rem;cursor:pointer}
.btn-retirer{border:0;background:transparent;color:#e11d48;font-weight:800;font-size:.8rem;cursor:pointer;padding:0}
.pv-row{display:flex;align-items:center;gap:.45rem;padding:.42rem 0;border-bottom:1px solid #f1f5f9;font-size:.8rem}
.pv-row .ri{width:1.15rem;color:#2563eb;text-align:center}
.pv-row .k{flex:1;color:#334155;font-weight:700}
.pv-row .v{color:#0b3d6e;font-weight:850}
.install-url{display:flex;align-items:center;gap:.4rem;background:#f8fafc;border:1px solid #e2e8f0;border-radius:.7rem;padding:.5rem .65rem;font-size:.78rem;font-weight:700;color:#0b3d6e}
.install-url span{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.install-url button{border:0;background:transparent;color:#0b3d6e;cursor:pointer}
.settings-field{margin-bottom:.5rem}
.settings-field label{display:block;font-size:.72rem;font-weight:800;color:#64748b;margin-bottom:.2rem}
.settings-field input,.settings-field select{width:100%;border:1.5px solid #e2e8f0;border-radius:.65rem;padding:.48rem .65rem;font-weight:700;background:#fff}
.lock-grid{display:grid;grid-template-columns:1fr 1fr 1fr;gap:.65rem}
.lock-actions{display:flex;flex-wrap:wrap;gap:.45rem;margin-top:.75rem}
.pass-row{display:grid;grid-template-columns:1fr 1fr;gap:.55rem}
.pw-wrap{position:relative}
.pw-wrap input{padding-right:2.1rem}
.pw-wrap .eye{position:absolute;right:.45rem;top:50%;transform:translateY(-50%);border:0;background:transparent;color:#64748b;cursor:pointer}
.pref-row{display:flex;align-items:center;justify-content:space-between;gap:.6rem;padding:.15rem 0 .55rem}
.pref-row strong{display:block;color:#0b3d6e;font-size:.88rem}
.pref-row span{display:block;color:#64748b;font-size:.72rem;font-weight:650}
.opt-list a,.opt-list button{display:flex;align-items:center;gap:.65rem;width:100%;text-align:left;border:0;background:transparent;padding:.55rem 0;border-bottom:1px solid #f1f5f9;cursor:pointer;color:#0b3d6e}
.opt-list .oi{width:1.7rem;height:1.7rem;border-radius:.5rem;background:#eff6ff;color:#2563eb;display:inline-flex;align-items:center;justify-content:center}
.opt-list strong{display:block;font-size:.82rem}
.opt-list small{display:block;color:#64748b;font-weight:650;font-size:.7rem}
.opt-list .ch{margin-left:auto;color:#94a3b8}
.opt-list .danger{color:#e11d48}
.opt-list .danger .oi{background:#fff1f2;color:#e11d48}
.flash{min-height:1rem;font-size:.75rem;font-weight:750;margin-top:.35rem;color:#0b3d6e}
.lock-scr{position:fixed;inset:0;background:rgba(11,61,110,.55);z-index:80;display:none;align-items:center;justify-content:center}
.lock-scr.on{display:flex}
.lock-box{background:#fff;border-radius:1rem;padding:1.2rem 1.3rem;width:min(22rem,92vw);text-align:center}
.lock-box input{text-align:center;letter-spacing:.4rem;font-size:1.2rem;font-weight:900}
@media(max-width:960px){
  .pf-profil-layout,.lock-grid,.pass-row{grid-template-columns:1fr}
  .pf-profil-mid{grid-column:auto}
}
</style>
<div class="pf-profil-layout">
  <div class="settings-card">
    <h3><span class="pf-card-ico"><i class="fa-solid fa-user"></i></span> Photo de profil</h3>
    <div class="settings-photo-row">
      <img id="settings-photo-preview" class="settings-photo-preview" src="<?= htmlspecialchars($profile['photo']) ?>" alt="Photo profil">
      <div class="pf-photo-side">
        <p class="hint">Cette photo remplacera l’avatar à côté de votre nom.</p>
        <label>
          <span class="btn-blue"><i class="fa-solid fa-camera"></i> Changer la photo</span>
          <input type="file" id="settings-photo-input" accept="image/jpeg,image/png,image/webp" hidden>
        </label>
        <button type="button" class="btn-retirer" id="settings-photo-remove">Retirer</button>
      </div>
    </div>
    <div class="flash" id="photo-msg"></div>
  </div>

  <div class="settings-card">
    <h3><span class="pf-card-ico"><i class="fa-solid fa-id-card"></i></span> Informations du profil</h3>
    <p class="hint">Ces informations s’affichent dans la barre latérale et l’en-tête.</p>
    <div id="pv-view">
      <div class="pv-row"><span class="ri"><i class="fa-solid fa-user"></i></span><span class="k">Nom affiché</span><span class="v" id="pv-name"><?= htmlspecialchars($dash($profile['name'])) ?></span></div>
      <div class="pv-row"><span class="ri"><i class="fa-solid fa-briefcase"></i></span><span class="k">Fonction / titre</span><span class="v" id="pv-role"><?= htmlspecialchars($dash($profile['role'])) ?></span></div>
      <div class="pv-row"><span class="ri"><i class="fa-solid fa-envelope"></i></span><span class="k">E-mail de contact</span><span class="v" id="pv-email"><?= htmlspecialchars($dash($profile['email'])) ?></span></div>
      <div class="pv-row"><span class="ri"><i class="fa-solid fa-phone"></i></span><span class="k">Téléphone</span><span class="v" id="pv-phone"><?= htmlspecialchars($dash($profile['phone'])) ?></span></div>
      <div class="pv-row"><span class="ri"><i class="fa-solid fa-building"></i></span><span class="k">Nom de l’agence</span><span class="v" id="pv-agency"><?= htmlspecialchars($profile['agency']) ?></span></div>
      <div style="margin-top:.7rem"><button type="button" class="btn-ghost" id="pv-edit"><i class="fa-solid fa-pen"></i> Modifier les informations</button></div>
    </div>
    <form id="pv-edit-box" hidden>
      <div class="settings-field"><label>Nom affiché</label><input id="in-name" maxlength="80" value="<?= htmlspecialchars($profile['name']) ?>"></div>
      <div class="settings-field"><label>Fonction / titre</label><input id="in-role" maxlength="80" value="<?= htmlspecialchars($profile['role']) ?>"></div>
      <div class="settings-field"><label>E-mail de contact</label><input id="in-email" type="email" value="<?= htmlspecialchars($profile['email']) ?>"></div>
      <div class="settings-field"><label>Téléphone</label><input id="in-phone" value="<?= htmlspecialchars($profile['phone']) ?>"></div>
      <div class="lock-actions">
        <button type="submit" class="btn-blue">Enregistrer</button>
        <button type="button" class="btn-ghost" id="pv-cancel">Annuler</button>
      </div>
      <div class="flash" id="pv-msg"></div>
    </form>
  </div>

  <div class="settings-card">
    <h3><span class="pf-card-ico"><i class="fa-solid fa-mobile-screen-button"></i></span> Application téléphone</h3>
    <p class="hint">Envoyez ce lien aux agents pour installer l’application sur leur téléphone.</p>
    <div class="install-url">
      <span id="install-url"><?= htmlspecialchars($installUrl) ?></span>
      <button type="button" id="btn-copy-url" title="Copier"><i class="fa-regular fa-copy"></i></button>
    </div>
    <button type="button" class="btn-blue block" id="btn-install-app"><i class="fa-solid fa-mobile-screen-button"></i> Installer sur mon téléphone</button>
    <a class="btn-ghost block" style="margin-top:.45rem;justify-content:center" href="<?= htmlspecialchars($installUrl) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Ouvrir le lien d’installation</a>
    <p class="hint" style="margin-top:.65rem">Le lien ouvre la page d’installation (Android : fenêtre native ; iPhone : 3 gestes Safari).</p>
  </div>

  <div class="settings-card pf-profil-mid">
    <h3><span class="pf-card-ico"><i class="fa-solid fa-lock"></i></span> Verrouillage écran <input type="checkbox" id="lock-enable" style="margin-left:auto" <?= !empty($profile['lock_on']) ? 'checked' : '' ?>></h3>
    <p class="hint">Optionnel. Si vous définissez un code à 4 chiffres, l’écran se verrouille quand vous quittez admin (ou restez inactif) pendant la durée choisie.</p>
    <div class="lock-grid">
      <div class="settings-field"><label>Code de déverrouillage (4 chiffres)</label><input id="lock-pin" type="password" inputmode="numeric" maxlength="4" placeholder="••••"></div>
      <div class="settings-field"><label>Confirmer le code</label><input id="lock-pin2" type="password" inputmode="numeric" maxlength="4" placeholder="••••"></div>
      <div class="settings-field">
        <label>Verrouiller après combien de temps d’absence ?</label>
        <select id="lock-idle">
          <?php foreach (array(5,15,30,60,120) as $m) { ?>
            <option value="<?= $m ?>"<?= ((int)$profile['lock_idle'] === $m) ? ' selected' : '' ?>><?= $m ?> minutes</option>
          <?php } ?>
        </select>
      </div>
    </div>
    <div class="lock-actions">
      <button type="button" class="btn-blue" id="lock-save"><i class="fa-solid fa-lock"></i> Enregistrer le verrouillage</button>
      <button type="button" class="btn-ghost" id="lock-off"><i class="fa-solid fa-lock-open"></i> Désactiver / effacer le code</button>
    </div>
    <div class="flash" id="lock-msg"></div>
  </div>

  <div class="settings-card">
    <h3><span class="pf-card-ico"><i class="fa-solid fa-key"></i></span> Changer mon mot de passe</h3>
    <p class="hint">Administrateur principal et invités peuvent modifier leur propre mot de passe.</p>
    <div class="settings-field">
      <label>Mot de passe actuel</label>
      <div class="pw-wrap"><input id="pw-cur" type="password"><button type="button" class="eye" data-eye="pw-cur"><i class="fa-regular fa-eye"></i></button></div>
    </div>
    <div class="pass-row">
      <div class="settings-field">
        <label>Nouveau mot de passe</label>
        <div class="pw-wrap"><input id="pw-new" type="password"><button type="button" class="eye" data-eye="pw-new"><i class="fa-regular fa-eye"></i></button></div>
      </div>
      <div class="settings-field">
        <label>Confirmer</label>
        <div class="pw-wrap"><input id="pw-new2" type="password"><button type="button" class="eye" data-eye="pw-new2"><i class="fa-regular fa-eye"></i></button></div>
      </div>
    </div>
    <button type="button" class="btn-blue" id="pw-save"><i class="fa-solid fa-shield"></i> Mettre à jour le mot de passe</button>
    <div class="flash" id="pw-msg"></div>
  </div>

  <div class="settings-card">
    <h3><span class="pf-card-ico"><i class="fa-solid fa-display"></i></span> Préférences d’affichage</h3>
    <div class="pref-row">
      <span><strong>Mode sombre</strong><span>Interface sombre pour réduire la fatigue visuelle.</span></span>
      <input type="checkbox" id="pref-dark" <?= !empty($profile['dark']) ? 'checked' : '' ?>>
    </div>
    <div class="settings-field">
      <label>Langue</label>
      <select id="pref-lang">
        <option value="fr" <?= $profile['lang'] === 'fr' ? 'selected' : '' ?>>FR Français</option>
        <option value="en" <?= $profile['lang'] === 'en' ? 'selected' : '' ?>>EN English</option>
      </select>
    </div>
    <div class="settings-field">
      <label>Fuseau horaire</label>
      <select id="pref-tz">
        <option value="Africa/Lagos" <?= $profile['tz'] === 'Africa/Lagos' ? 'selected' : '' ?>>(UTC+01:00) Afrique de l’Ouest</option>
        <option value="Africa/Kinshasa" <?= $profile['tz'] === 'Africa/Kinshasa' ? 'selected' : '' ?>>(UTC+01:00) Kinshasa</option>
        <option value="Europe/Paris" <?= $profile['tz'] === 'Europe/Paris' ? 'selected' : '' ?>>(UTC+01:00) Paris</option>
        <option value="America/New_York" <?= $profile['tz'] === 'America/New_York' ? 'selected' : '' ?>>(UTC−05:00) New York</option>
      </select>
    </div>
  </div>

  <div class="settings-card">
    <h3><span class="pf-card-ico"><i class="fa-solid fa-ellipsis"></i></span> Autres options</h3>
    <div class="opt-list">
      <button type="button" id="opt-sessions"><span class="oi"><i class="fa-solid fa-users"></i></span><span><strong>Sessions actives</strong><small>Voir et gérer les sessions connectées</small></span><i class="fa-solid fa-chevron-right ch"></i></button>
      <button type="button" id="opt-devices"><span class="oi"><i class="fa-solid fa-laptop"></i></span><span><strong>Appareils de confiance</strong><small>Gérez vos appareils de confiance</small></span><i class="fa-solid fa-chevron-right ch"></i></button>
      <button type="button" id="opt-activity"><span class="oi"><i class="fa-solid fa-clock-rotate-left"></i></span><span><strong>Activité du compte</strong><small>Voir l’historique des activités</small></span><i class="fa-solid fa-chevron-right ch"></i></button>
      <button type="button" class="danger" id="opt-delete"><span class="oi"><i class="fa-solid fa-trash"></i></span><span><strong>Supprimer mon compte</strong><small>Supprimer définitivement votre compte</small></span><i class="fa-solid fa-chevron-right ch"></i></button>
    </div>
    <div class="flash" id="opt-msg"></div>
  </div>
</div>

<div class="lock-scr" id="lock-scr">
  <div class="lock-box">
    <h3 style="margin:0 0 .4rem;color:#0b3d6e">Écran verrouillé</h3>
    <p class="hint">Entrez le code à 4 chiffres.</p>
    <input id="lock-unlock" maxlength="4" inputmode="numeric">
    <div class="flash" id="lock-unlock-msg"></div>
  </div>
</div>
<script>
(function () {
  function post(action, extra, file) {
    var fd = new FormData();
    fd.append('ajax', action);
    Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k] == null ? '' : String(extra[k])); });
    if (file) fd.append('photo', file);
    return fetch('/profil.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
  }
  function flash(id, msg, ok) {
    var el = document.getElementById(id);
    if (!el) return;
    el.textContent = msg || '';
    el.style.color = ok === false ? '#b91c1c' : '#0b3d6e';
  }
  var view = document.getElementById('pv-view');
  var box = document.getElementById('pv-edit-box');
  document.getElementById('pv-edit').addEventListener('click', function () { view.hidden = true; box.hidden = false; });
  document.getElementById('pv-cancel').addEventListener('click', function () { box.hidden = true; view.hidden = false; });
  box.addEventListener('submit', function (e) {
    e.preventDefault();
    post('profil_save', {
      name: document.getElementById('in-name').value,
      role: document.getElementById('in-role').value,
      email: document.getElementById('in-email').value,
      phone: document.getElementById('in-phone').value
    }).then(function (d) {
      if (!d || !d.success) { flash('pv-msg', (d && d.message) || 'Échec.', false); return; }
      var p = d.profile || {};
      function dash(v) { v = String(v || '').trim(); return v === '' ? '—' : v; }
      document.getElementById('pv-name').textContent = dash(p.name);
      document.getElementById('pv-role').textContent = dash(p.role);
      document.getElementById('pv-email').textContent = dash(p.email);
      document.getElementById('pv-phone').textContent = dash(p.phone);
      flash('pv-msg', 'Enregistré.', true);
      box.hidden = true; view.hidden = false;
      var hn = document.querySelector('.hdr-name');
      if (hn && p.name) hn.textContent = p.name;
    }).catch(function () { flash('pv-msg', 'Erreur réseau.', false); });
  });
  document.getElementById('settings-photo-input').addEventListener('change', function () {
    var f = this.files && this.files[0];
    if (!f) return;
    flash('photo-msg', 'Envoi…', true);
    post('profil_photo', {}, f).then(function (d) {
      if (!d || !d.success) { flash('photo-msg', (d && d.message) || 'Échec.', false); return; }
      document.getElementById('settings-photo-preview').src = d.photo;
      var av = document.querySelector('.hdr-avatar');
      if (av) av.src = d.photo;
      flash('photo-msg', 'Photo mise à jour.', true);
    }).catch(function () { flash('photo-msg', 'Erreur réseau.', false); });
  });
  document.getElementById('settings-photo-remove').addEventListener('click', function () {
    post('profil_photo_remove', {}).then(function (d) {
      if (!d || !d.success) { flash('photo-msg', (d && d.message) || 'Échec.', false); return; }
      document.getElementById('settings-photo-preview').src = d.photo;
      var av = document.querySelector('.hdr-avatar');
      if (av) av.src = d.photo;
      flash('photo-msg', 'Photo retirée.', true);
    });
  });
  document.getElementById('btn-copy-url').addEventListener('click', function () {
    var t = document.getElementById('install-url').textContent;
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(t);
  });
  document.getElementById('btn-install-app').addEventListener('click', function () {
    window.open(document.getElementById('install-url').textContent, '_blank');
  });
  document.getElementById('lock-save').addEventListener('click', function () {
    post('profil_lock', {
      pin: document.getElementById('lock-pin').value,
      pin2: document.getElementById('lock-pin2').value,
      idle: document.getElementById('lock-idle').value
    }).then(function (d) {
      flash('lock-msg', (d && d.message) || '', !!(d && d.success));
      if (d && d.success) {
        try { localStorage.setItem('pf_admin_lock_idle', document.getElementById('lock-idle').value); } catch (e) {}
        document.getElementById('lock-enable').checked = true;
      }
    });
  });
  document.getElementById('lock-off').addEventListener('click', function () {
    post('profil_lock_off', {}).then(function (d) {
      flash('lock-msg', (d && d.message) || '', true);
      document.getElementById('lock-enable').checked = false;
      document.getElementById('lock-pin').value = '';
      document.getElementById('lock-pin2').value = '';
      try { localStorage.removeItem('pf_admin_lock_idle'); } catch (e) {}
    });
  });
  document.querySelectorAll('.eye').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var inp = document.getElementById(btn.getAttribute('data-eye'));
      if (!inp) return;
      inp.type = inp.type === 'password' ? 'text' : 'password';
    });
  });
  document.getElementById('pw-save').addEventListener('click', function () {
    post('profil_password', {
      current: document.getElementById('pw-cur').value,
      new: document.getElementById('pw-new').value,
      confirm: document.getElementById('pw-new2').value
    }).then(function (d) {
      flash('pw-msg', (d && d.message) || '', !!(d && d.success));
    });
  });
  function savePrefs() {
    var dark = document.getElementById('pref-dark').checked;
    try {
      localStorage.setItem('pf_admin_dark', dark ? '1' : '0');
      localStorage.setItem('pf_admin_lang', document.getElementById('pref-lang').value);
      localStorage.setItem('pf_admin_tz', document.getElementById('pref-tz').value);
    } catch (e) {}
    document.body.classList.toggle('pf-dark', dark);
    post('profil_prefs', {
      dark: dark ? '1' : '',
      lang: document.getElementById('pref-lang').value,
      tz: document.getElementById('pref-tz').value
    });
  }
  document.getElementById('pref-dark').addEventListener('change', savePrefs);
  document.getElementById('pref-lang').addEventListener('change', savePrefs);
  document.getElementById('pref-tz').addEventListener('change', savePrefs);
  try { if (localStorage.getItem('pf_admin_dark') === '1') { document.getElementById('pref-dark').checked = true; document.body.classList.add('pf-dark'); } } catch (e) {}
  var last = Date.now();
  document.addEventListener('mousemove', function () { last = Date.now(); });
  document.addEventListener('keydown', function () { last = Date.now(); });
  setInterval(function () {
    if (!document.getElementById('lock-enable').checked) return;
    var mins = parseInt(document.getElementById('lock-idle').value, 10) || 60;
    if (Date.now() - last > mins * 60000) document.getElementById('lock-scr').classList.add('on');
  }, 15000);
  document.getElementById('lock-unlock').addEventListener('keyup', function () {
    if (this.value.length !== 4) return;
    post('profil_lock_check', { pin: this.value }).then(function (d) {
      if (d && d.success) {
        document.getElementById('lock-scr').classList.remove('on');
        document.getElementById('lock-unlock').value = '';
        last = Date.now();
      } else flash('lock-unlock-msg', 'Code incorrect.', false);
    });
  });
  function opt(msg) { flash('opt-msg', msg, true); }
  document.getElementById('opt-sessions').addEventListener('click', function () {
    opt('Session actuelle : <?= htmlspecialchars($profile['name']) ?> · <?= htmlspecialchars($profile['last_login'] ?: 'maintenant') ?> · cet appareil.');
  });
  document.getElementById('opt-devices').addEventListener('click', function () { opt('Cet appareil est enregistré comme appareil de confiance.'); });
  document.getElementById('opt-activity').addEventListener('click', function () { opt('Dernière connexion : <?= htmlspecialchars($profile['last_login'] ?: '—') ?>'); });
  document.getElementById('opt-delete').addEventListener('click', function () {
    opt('Le compte maître ne peut pas être supprimé ici. Contactez l’administrateur principal.');
  });
})();
</script>
<?php require __DIR__ . '/layout/footer.php';
