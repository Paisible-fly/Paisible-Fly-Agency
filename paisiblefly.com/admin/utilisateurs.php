<?php
/**
 * Paramètres → Utilisateurs — même écran que admin.php (invitations 24 h).
 */
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();

$root = pf_sub_site_root();
$cfgLocal = (isset($cfg) && is_array($cfg)) ? $cfg : array();

function pf_adm_json_paths($root, $cfg)
{
    $root = rtrim(str_replace('\\', '/', (string) $root), '/');
    $paths = array(
        $root . '/generated/admin-users.json',
        $root . '/config/admin-users.json',
    );
    if (is_array($cfg) && !empty($cfg['paths']['generated'])) {
        $paths[] = rtrim(str_replace('\\', '/', (string) $cfg['paths']['generated']), '/') . '/admin-users.json';
    }
    if (class_exists('PfAdminUsers', false) && method_exists('PfAdminUsers', 'storePath')) {
        try {
            $paths[] = PfAdminUsers::storePath($cfg);
        } catch (Throwable $e) {
        }
    }
    return array_values(array_unique($paths));
}
function pf_adm_read($root, $cfg = null)
{
    $out = array();
    foreach (pf_adm_json_paths($root, $cfg) as $path) {
        if (!is_file($path)) {
            continue;
        }
        $raw = json_decode((string) @file_get_contents($path), true);
        if (!is_array($raw)) {
            continue;
        }
        $list = array();
        if (isset($raw['users']) && is_array($raw['users'])) {
            $list = $raw['users'];
        } elseif ($raw && array_keys($raw) === range(0, count($raw) - 1)) {
            $list = $raw;
        }
        foreach ($list as $u) {
            if (is_array($u)) {
                $out[] = $u;
            }
        }
    }
    return $out;
}
function pf_adm_write($root, array $users, $cfg = null)
{
    $json = json_encode(array('users' => array_values($users)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    foreach (pf_adm_json_paths($root, $cfg) as $path) {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($path, $json, LOCK_EX);
    }
    if (class_exists('PfAdminUsers', false) && method_exists('PfAdminUsers', 'save')) {
        try {
            PfAdminUsers::save(array('users' => array_values($users)), $cfg);
        } catch (Throwable $e) {
        }
    }
}
function pf_adm_boot($root)
{
    $f = rtrim((string) $root, '/\\') . '/includes/PfAdminUsers.php';
    if (!is_file($f)) {
        $local = dirname(__DIR__) . '/includes/PfAdminUsers.php';
        if (is_file($local)) {
            $f = $local;
        }
    }
    if (!is_file($f)) {
        return false;
    }
    try {
        require_once $f;
        return class_exists('PfAdminUsers', false);
    } catch (Throwable $e) {
        return false;
    }
}
function pf_adm_rows_from_any($tmp)
{
    if (!is_array($tmp) || !$tmp) {
        return array();
    }
    if (isset($tmp['ok']) && empty($tmp['ok']) && !isset($tmp['users']) && !isset($tmp[0])) {
        return array();
    }
    if (isset($tmp['users']) && is_array($tmp['users'])) {
        return $tmp['users'];
    }
    if (isset($tmp['data']) && is_array($tmp['data'])) {
        return $tmp['data'];
    }
    $keys = array_keys($tmp);
    if ($keys === range(0, count($tmp) - 1)) {
        return $tmp;
    }
    return array();
}
function pf_adm_public($root, $cfg)
{
    pf_adm_boot($root);
    $out = array();
    if (class_exists('PfAdminUsers', false)) {
        if (method_exists('PfAdminUsers', 'listPublic')) {
            try {
                $out = array_merge($out, pf_adm_rows_from_any(PfAdminUsers::listPublic($cfg)));
            } catch (Throwable $e) {
            }
        }
        if (!$out && method_exists('PfAdminUsers', 'load')) {
            try {
                $out = array_merge($out, pf_adm_rows_from_any(PfAdminUsers::load($cfg)));
            } catch (Throwable $e) {
            }
        }
    }
    $out = array_merge($out, pf_adm_read($root, $cfg));
    $norm = array();
    $seen = array();
    foreach ($out as $u) {
        if (!is_array($u)) {
            continue;
        }
        $id = (string) ($u['id'] ?? $u['email'] ?? '');
        $email = strtolower(trim((string) ($u['email'] ?? '')));
        $key = $id !== '' ? $id : $email;
        if ($key !== '' && isset($seen[$key])) {
            continue;
        }
        if ($email !== '' && isset($seen['e:' . $email])) {
            continue;
        }
        if ($key !== '') {
            $seen[$key] = true;
        }
        if ($email !== '') {
            $seen['e:' . $email] = true;
        }
        $norm[] = array(
            'id' => $id !== '' ? $id : ('u' . substr(sha1($email !== '' ? $email : microtime()), 0, 8)),
            'name' => (string) ($u['name'] ?? $u['nom'] ?? ''),
            'email' => $email,
            'role' => (string) ($u['role'] ?? $u['fonction'] ?? ''),
            'phone' => (string) ($u['phone'] ?? $u['telephone'] ?? ''),
            'access' => (string) ($u['access'] ?? $u['acces'] ?? 'gestion'),
            'active' => !isset($u['active']) || !empty($u['active']),
            'invite_pending' => !empty($u['invite_pending']) || (empty($u['password_hash']) && !empty($u['invite_token'])),
            'is_owner' => false,
        );
    }
    $ownerEmail = strtolower(trim((string) ($_SESSION['pf_admin_email'] ?? (is_array($cfg) ? ($cfg['agency_email'] ?? '') : ''))));
    $ownerName = trim((string) ($_SESSION['pf_admin_name'] ?? 'Tayler Lundvall'));
    $ownerPhone = trim((string) ($_SESSION['pf_admin_phone'] ?? ''));
    if ($ownerName === '') {
        $ownerName = 'Tayler Lundvall';
    }
    $ownerRow = array(
        'id' => 'owner',
        'name' => $ownerName,
        'email' => $ownerEmail,
        'role' => (string) ($_SESSION['pf_admin_role'] ?? 'Directeur'),
        'phone' => $ownerPhone,
        'access' => 'full',
        'active' => true,
        'invite_pending' => false,
        'is_owner' => true,
    );
    $hasOwner = false;
    foreach ($norm as $u) {
        if (!empty($u['is_owner']) || (string) ($u['id'] ?? '') === 'owner') {
            $hasOwner = true;
            break;
        }
        if ($ownerEmail !== '' && strcasecmp((string) ($u['email'] ?? ''), $ownerEmail) === 0) {
            $hasOwner = true;
            break;
        }
    }
    if (!$hasOwner && !empty($_SESSION['pf_admin_is_owner'])) {
        array_unshift($norm, $ownerRow);
    }
    return $norm;
}

$ajax = (string) ($_POST['ajax'] ?? $_GET['ajax'] ?? '');
if ($ajax !== '') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    try {
        if ($ajax === 'adm_list') {
            echo json_encode(array('success' => true, 'users' => pf_adm_public($root, $cfgLocal)), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'adm_invite') {
            $name = trim((string) ($_POST['name'] ?? ''));
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $role = trim((string) ($_POST['role'] ?? ''));
            $phone = trim((string) ($_POST['phone'] ?? ''));
            $access = trim((string) ($_POST['access'] ?? 'gestion'));
            $send = !empty($_POST['send_mail']);
            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '') {
                echo json_encode(array('success' => false, 'message' => 'Nom, e-mail et WhatsApp sont obligatoires.'), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $res = null;
            if (pf_adm_boot($root) && method_exists('PfAdminUsers', 'createAndInvite')) {
                try {
                    $res = PfAdminUsers::createAndInvite(array(
                        'name' => $name,
                        'email' => $email,
                        'role' => $role,
                        'phone' => $phone,
                        'access' => $access,
                    ), $cfgLocal);
                } catch (Throwable $eInv) {
                    $res = array('ok' => false, 'message' => $eInv->getMessage());
                }
            }
            if (!is_array($res) || (isset($res['ok']) && !$res['ok'] && empty($res['success']))) {
                $users = pf_adm_read($root, $cfgLocal);
                foreach ($users as $u) {
                    if (strcasecmp((string) ($u['email'] ?? ''), $email) === 0) {
                        echo json_encode(array('success' => false, 'message' => 'Cet e-mail est déjà administrateur.'), JSON_UNESCAPED_UNICODE);
                        exit;
                    }
                }
                $token = bin2hex(random_bytes(16));
                $users[] = array(
                    'id' => 'u' . substr($token, 0, 10),
                    'name' => $name,
                    'email' => $email,
                    'role' => $role,
                    'phone' => $phone,
                    'access' => $access,
                    'active' => true,
                    'invite_token' => $token,
                    'invite_expires' => date('c', time() + 86400),
                    'created_at' => date('c'),
                );
                pf_adm_write($root, $users, $cfgLocal);
                $res = array(
                    'ok' => true,
                    'mail_sent' => false,
                    'invite_url' => 'https://paisiblefly.com/admin-set-password.php?token=' . rawurlencode($token),
                    'message' => $send
                        ? 'Compte créé. L’e-mail d’invitation partira si le serveur mail du site principal est disponible.'
                        : 'Administrateur ajouté (sans e-mail).',
                );
            }
            $ok = !empty($res['ok']) || !empty($res['success']) || !empty($res['id']);
            echo json_encode(array(
                'success' => $ok,
                'message' => (string) ($res['message'] ?? ($ok ? 'Invitation enregistrée.' : 'Impossible d’ajouter.')),
                'invite_url' => (string) ($res['invite_url'] ?? ''),
                'users' => pf_adm_public($root, $cfgLocal),
            ), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'adm_save') {
            $id = trim((string) ($_POST['id'] ?? ''));
            if ($id === 'owner') {
                echo json_encode(array('success' => false, 'message' => 'Le compte directeur se modifie dans Profil.', 'users' => pf_adm_public($root, $cfgLocal)), JSON_UNESCAPED_UNICODE);
                exit;
            }
            $patch = array(
                'name' => trim((string) ($_POST['name'] ?? '')),
                'role' => trim((string) ($_POST['role'] ?? '')),
                'phone' => trim((string) ($_POST['phone'] ?? '')),
                'email' => strtolower(trim((string) ($_POST['email'] ?? ''))),
                'access' => trim((string) ($_POST['access'] ?? 'gestion')),
            );
            $found = false;
            if (pf_adm_boot($root) && method_exists('PfAdminUsers', 'load') && method_exists('PfAdminUsers', 'save')) {
                $pack = PfAdminUsers::load($cfgLocal);
                $list = isset($pack['users']) && is_array($pack['users']) ? $pack['users'] : array();
                foreach ($list as $i => $u) {
                    if (!is_array($u)) {
                        continue;
                    }
                    if ((string) ($u['id'] ?? '') !== $id && strcasecmp((string) ($u['email'] ?? ''), $id) !== 0) {
                        continue;
                    }
                    foreach ($patch as $k => $v) {
                        if ($v !== '' || $k === 'role' || $k === 'phone') {
                            $list[$i][$k] = $v;
                        }
                    }
                    $found = true;
                    break;
                }
                if ($found) {
                    PfAdminUsers::save(array('users' => $list), $cfgLocal);
                }
            }
            if (!$found) {
                $users = pf_adm_read($root, $cfgLocal);
                foreach ($users as $i => $u) {
                    if ((string) ($u['id'] ?? '') !== $id && strcasecmp((string) ($u['email'] ?? ''), $id) !== 0) {
                        continue;
                    }
                    $users[$i]['name'] = $patch['name'] !== '' ? $patch['name'] : (string) ($u['name'] ?? '');
                    $users[$i]['role'] = $patch['role'];
                    $users[$i]['phone'] = $patch['phone'];
                    $users[$i]['email'] = $patch['email'] !== '' ? $patch['email'] : (string) ($u['email'] ?? '');
                    $users[$i]['access'] = $patch['access'] !== '' ? $patch['access'] : (string) ($u['access'] ?? 'gestion');
                    $found = true;
                    break;
                }
                if ($found) {
                    pf_adm_write($root, $users, $cfgLocal);
                }
            }
            echo json_encode(array('success' => true, 'message' => 'Administrateur enregistré.', 'users' => pf_adm_public($root, $cfgLocal)), JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($ajax === 'adm_delete') {
            $id = trim((string) ($_POST['id'] ?? ''));
            if ($id === 'owner') {
                echo json_encode(array('success' => false, 'message' => 'Le compte directeur ne peut pas être retiré.', 'users' => pf_adm_public($root, $cfgLocal)), JSON_UNESCAPED_UNICODE);
                exit;
            }
            if (pf_adm_boot($root) && method_exists('PfAdminUsers', 'delete')) {
                try {
                    PfAdminUsers::delete($id, $cfgLocal);
                } catch (Throwable $eDel) {
                }
            }
            $users = pf_adm_read($root, $cfgLocal);
            $keep = array();
            foreach ($users as $u) {
                if ((string) ($u['id'] ?? '') === $id || strcasecmp((string) ($u['email'] ?? ''), $id) === 0) {
                    continue;
                }
                $keep[] = $u;
            }
            pf_adm_write($root, $keep, $cfgLocal);
            echo json_encode(array('success' => true, 'message' => 'Administrateur retiré.', 'users' => pf_adm_public($root, $cfgLocal)), JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode(array('success' => false, 'message' => 'Action inconnue.'), JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        echo json_encode(array('success' => false, 'message' => $e->getMessage()), JSON_UNESCAPED_UNICODE);
    }
    exit;
}

$users = pf_adm_public($root, $cfgLocal);
$pageTitle = 'Utilisateurs';
$pageSub = 'Ajouter et gérer';
$pageNav = 'set';
$pageSetTab = 'users';
require __DIR__ . '/layout/header.php';
?>
<style>
.pf-adm-page{display:flex;flex-direction:column;gap:.85rem;max-width:1100px;margin:0 auto;padding:.1rem .1rem 1.5rem}
.pf-adm-card{background:#fff;border:1px solid #e8eef7;border-radius:1.15rem;padding:1rem 1.15rem 1.1rem;box-shadow:0 10px 26px rgba(15,40,80,.06);position:relative;overflow:hidden}
.pf-adm-card.is-manage{box-shadow:0 10px 26px rgba(16,185,129,.08)}
.pf-adm-card.is-manage::before{content:'';position:absolute;left:0;top:0;bottom:0;width:4px;background:#16a34a}
.pf-adm-intro{display:flex;gap:.75rem;align-items:flex-start}
.pf-adm-ico{width:2.35rem;height:2.35rem;border-radius:.85rem;display:inline-flex;align-items:center;justify-content:center;flex:0 0 2.35rem;font-size:.95rem}
.pf-adm-ico.purple{background:#f3e8ff;color:#7c3aed}
.pf-adm-ico.blue{background:#dbeafe;color:#2563eb}
.pf-adm-ico.green{background:#dcfce7;color:#16a34a}
.pf-adm-card h3{margin:0 0 .35rem;color:#0b3d6e;font-size:1.02rem;font-weight:900;display:flex;align-items:center;gap:.5rem}
.pf-adm-card.is-manage h3{color:#15803d}
.pf-adm-intro h3{margin:0 0 .25rem}
.pf-adm-intro p,.pf-adm-card > p{margin:0;color:#64748b;font-size:.8rem;font-weight:650;line-height:1.45}
.pf-adm-grid{display:grid;grid-template-columns:1fr 1fr;gap:.7rem 1rem;margin-top:.85rem}
.pf-adm-field.wide{grid-column:1/-1}
.pf-adm-field label{display:block;font-size:.78rem;font-weight:800;color:#0b3d6e;margin-bottom:.28rem}
.pf-adm-input{position:relative}
.pf-adm-input i.lead{position:absolute;left:.7rem;top:50%;transform:translateY(-50%);color:#94a3b8}
.pf-adm-input input,.pf-adm-input select{width:100%;border:1.5px solid #e2e8f0;border-radius:.75rem;padding:.58rem .75rem;font-weight:700;background:#fff}
.pf-adm-input i.lead + input,.pf-adm-input i.lead + select{padding-left:2.1rem}
.pf-adm-hint{margin:.35rem 0 0;font-size:.72rem;color:#94a3b8;font-weight:650}
.pf-adm-foot{display:flex;flex-wrap:wrap;align-items:center;gap:.75rem;margin-top:1rem}
.pf-adm-invite{display:inline-flex;align-items:center;gap:.5rem;border:0;background:#10b981;color:#fff;border-radius:999px;padding:.55rem 1.05rem;font-weight:850;font-size:.88rem;cursor:pointer;box-shadow:0 8px 18px rgba(16,185,129,.28)}
.pf-adm-invite i.circ{width:1.45rem;height:1.45rem;border-radius:999px;background:rgba(255,255,255,.22);display:inline-flex;align-items:center;justify-content:center}
.pf-adm-check{display:flex;align-items:flex-start;gap:.45rem;font-size:.78rem;font-weight:700;color:#334155;max-width:28rem}
.pf-adm-check input{margin-top:.15rem}
.pf-adm-select{width:100%;border:1.5px solid #e2e8f0;border-radius:.85rem;padding:.7rem 2.2rem .7rem 2.4rem;font-weight:800;color:#0b3d6e;background:#fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%2394a3b8' stroke-width='1.6' fill='none'/%3E%3C/svg%3E") no-repeat right .9rem center;appearance:none;-webkit-appearance:none;cursor:pointer}
.pf-adm-sel-wrap{position:relative;margin-top:.75rem}
.pf-adm-sel-wrap > i{position:absolute;left:.85rem;top:50%;transform:translateY(-50%);color:#16a34a;pointer-events:none}
.pf-adm-edit{margin-top:.85rem;display:none}
.pf-adm-edit.on{display:block}
.pf-adm-actions{display:flex;flex-wrap:wrap;gap:.45rem;margin-top:.75rem}
.btn-navy{border:0;background:#0b3d6e;color:#fff;border-radius:.7rem;padding:.5rem .9rem;font-weight:800;cursor:pointer}
.btn-out{border:1.5px solid #cbd5e1;background:#fff;color:#0b3d6e;border-radius:.7rem;padding:.5rem .9rem;font-weight:800;cursor:pointer}
.btn-danger{border:1.5px solid #fecaca;background:#fff;color:#b91c1c;border-radius:.7rem;padding:.5rem .9rem;font-weight:800;cursor:pointer}
.flash{min-height:1rem;margin-top:.45rem;font-size:.78rem;font-weight:750;color:#0b3d6e}
@media(max-width:800px){.pf-adm-grid{grid-template-columns:1fr}.pf-adm-field.wide{grid-column:auto}}
</style>
<div class="pf-adm-page">
  <div class="pf-adm-card">
    <div class="pf-adm-intro">
      <span class="pf-adm-ico purple"><i class="fa-solid fa-users"></i></span>
      <div>
        <h3>Administrateurs</h3>
        <p>Ajoutez un administrateur : il reçoit un e-mail pour créer son mot de passe (lien valable 24&nbsp;h). Nom, e-mail, téléphone et fonction restent verrouillés une fois connecté ; seule sa photo personnelle est modifiable.</p>
      </div>
    </div>
  </div>

  <div class="pf-adm-card">
    <h3><span class="pf-adm-ico blue"><i class="fa-solid fa-user-plus"></i></span> Ajouter un administrateur</h3>
    <div class="pf-adm-grid">
      <div class="pf-adm-field">
        <label for="adm-name">Nom complet</label>
        <input id="adm-name" maxlength="80" placeholder="Ex. Jean Dupont">
      </div>
      <div class="pf-adm-field">
        <label for="adm-role">Fonction</label>
        <div class="pf-adm-input"><i class="fa-solid fa-briefcase lead"></i><input id="adm-role" placeholder="Ex. Responsable dossiers"></div>
      </div>
      <div class="pf-adm-field">
        <label for="adm-access">Accès</label>
        <div class="pf-adm-input">
          <i class="fa-solid fa-lock lead"></i>
          <select id="adm-access">
            <option value="gestion" selected>Gestion dossiers</option>
            <option value="full">Accès complet</option>
            <option value="lecture">Lecture seule</option>
          </select>
        </div>
      </div>
      <div class="pf-adm-field">
        <label for="adm-phone">WhatsApp (transferts Keyna)</label>
        <div class="pf-adm-input"><i class="fa-brands fa-whatsapp lead" style="color:#25d366"></i><input id="adm-phone" value="+243 84 444 4486"></div>
        <p class="pf-adm-hint">Obligatoire : Keyna alerte ce numéro lors d’un transfert humain.</p>
      </div>
      <div class="pf-adm-field wide">
        <label for="adm-email">E-mail</label>
        <div class="pf-adm-input"><i class="fa-regular fa-envelope lead"></i><input id="adm-email" type="email" placeholder="exemple@domaine.com"></div>
      </div>
    </div>
    <div class="pf-adm-foot">
      <button type="button" class="pf-adm-invite" id="adm-invite"><i class="fa-solid fa-user-plus circ"></i> Ajouter et envoyer l’invitation</button>
      <label class="pf-adm-check"><input type="checkbox" id="adm-send" checked> L’administrateur recevra un e-mail avec un lien pour créer son mot de passe (valable 24 h).</label>
    </div>
    <div class="flash" id="adm-flash"></div>
  </div>

  <div class="pf-adm-card is-manage">
    <h3><span class="pf-adm-ico green"><i class="fa-solid fa-user-group"></i></span> Gérer un administrateur</h3>
    <p>Choisissez un compte dans la liste, puis modifiez ses infos et ses autorisations.</p>
    <label class="pf-adm-hint" style="display:block;margin:.7rem 0 .25rem;color:#334155;font-weight:800">Liste des administrateurs</label>
    <div class="pf-adm-sel-wrap">
      <i class="fa-solid fa-user-group"></i>
      <select id="adm-pick" class="pf-adm-select">
        <option value="">— Sélectionner —</option>
        <?php foreach ($users as $u) {
            $lab = trim((string) (($u['name'] ?? '') !== '' ? $u['name'] : ($u['email'] ?? $u['id'] ?? '')));
            ?>
        <option value="<?= htmlspecialchars((string) ($u['id'] ?? '')) ?>"><?= htmlspecialchars($lab) ?></option>
        <?php } ?>
      </select>
    </div>
    <div class="pf-adm-edit" id="adm-edit">
      <div class="pf-adm-grid">
        <div class="pf-adm-field"><label>Nom complet</label><input id="ed-name"></div>
        <div class="pf-adm-field"><label>Fonction</label><input id="ed-role"></div>
        <div class="pf-adm-field">
          <label>Accès</label>
          <select id="ed-access">
            <option value="gestion">Gestion dossiers</option>
            <option value="full">Accès complet</option>
            <option value="lecture">Lecture seule</option>
          </select>
        </div>
        <div class="pf-adm-field"><label>WhatsApp</label><input id="ed-phone"></div>
        <div class="pf-adm-field wide"><label>E-mail</label><input id="ed-email" type="email"></div>
      </div>
      <div class="pf-adm-actions">
        <button type="button" class="btn-navy" id="ed-save">Enregistrer</button>
        <button type="button" class="btn-danger" id="ed-del">Retirer</button>
      </div>
    </div>
    <div class="flash" id="ed-flash"></div>
  </div>
</div>
<script>
(function () {
  var USERS = <?= json_encode($users, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0)) ?: '[]' ?>;
  function post(action, extra) {
    var fd = new FormData();
    fd.append('ajax', action);
    Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k] == null ? '' : String(extra[k])); });
    return fetch('/utilisateurs.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
  }
  function flash(id, msg, ok) {
    var el = document.getElementById(id);
    if (!el) return;
    el.textContent = msg || '';
    el.style.color = ok === false ? '#b91c1c' : '#047857';
  }
  function fillPick() {
    var sel = document.getElementById('adm-pick');
    var cur = sel.value;
    sel.innerHTML = '<option value="">— Sélectionner —</option>' + USERS.map(function (u) {
      var lab = String(u.name || u.email || u.id).replace(/</g, '');
      return '<option value="'+String(u.id).replace(/"/g,'')+'">'+lab+'</option>';
    }).join('');
    if (cur) sel.value = cur;
  }
  fillPick();
  document.getElementById('adm-pick').addEventListener('change', function () {
    var id = this.value;
    var box = document.getElementById('adm-edit');
    var u = USERS.filter(function (x) { return String(x.id) === String(id); })[0];
    if (!u) { box.classList.remove('on'); return; }
    document.getElementById('ed-name').value = u.name || '';
    document.getElementById('ed-role').value = u.role || '';
    document.getElementById('ed-phone').value = u.phone || '';
    document.getElementById('ed-email').value = u.email || '';
    document.getElementById('ed-access').value = u.access || 'gestion';
    box.classList.add('on');
    flash('ed-flash', '', true);
  });
  document.getElementById('adm-invite').addEventListener('click', function () {
    flash('adm-flash', 'Envoi…', true);
    post('adm_invite', {
      name: document.getElementById('adm-name').value,
      role: document.getElementById('adm-role').value,
      access: document.getElementById('adm-access').value,
      phone: document.getElementById('adm-phone').value,
      email: document.getElementById('adm-email').value,
      send_mail: document.getElementById('adm-send').checked ? '1' : ''
    }).then(function (d) {
      if (!d || !d.success) { flash('adm-flash', (d && d.message) || 'Échec.', false); return; }
      USERS = d.users || USERS;
      fillPick();
      document.getElementById('adm-name').value = '';
      document.getElementById('adm-role').value = '';
      document.getElementById('adm-email').value = '';
      document.getElementById('adm-phone').value = '+243 84 444 4486';
      flash('adm-flash', d.message || 'Invitation envoyée.', true);
    }).catch(function () { flash('adm-flash', 'Erreur réseau.', false); });
  });
  document.getElementById('ed-save').addEventListener('click', function () {
    post('adm_save', {
      id: document.getElementById('adm-pick').value,
      name: document.getElementById('ed-name').value,
      role: document.getElementById('ed-role').value,
      phone: document.getElementById('ed-phone').value,
      email: document.getElementById('ed-email').value,
      access: document.getElementById('ed-access').value
    }).then(function (d) {
      flash('ed-flash', (d && d.message) || '', !!(d && d.success));
      if (d && d.users) { USERS = d.users; fillPick(); }
    });
  });
  document.getElementById('ed-del').addEventListener('click', function () {
    if (!confirm('Retirer cet administrateur ?')) return;
    post('adm_delete', { id: document.getElementById('adm-pick').value }).then(function (d) {
      flash('ed-flash', (d && d.message) || '', !!(d && d.success));
      if (d && d.users) { USERS = d.users; fillPick(); document.getElementById('adm-edit').classList.remove('on'); }
    });
  });
})();
</script>
<?php require __DIR__ . '/layout/footer.php';
