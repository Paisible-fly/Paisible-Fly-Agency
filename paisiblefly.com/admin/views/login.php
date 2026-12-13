<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Admin Paisible Fly</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" />
  <link rel="stylesheet" href="/assets/app.css?v=mob1" />
</head>
<body>
  <div class="login-shell">
    <video class="login-bg-video" src="<?= htmlspecialchars($pfAdminVideo, ENT_QUOTES, 'UTF-8') ?>"
           autoplay muted loop playsinline preload="auto"></video>
    <?php if (!empty($otpPending)): ?>
    <form method="post" class="login-card" autocomplete="one-time-code">
      <?= PfAdminSecurity::csrfField() ?>
      <div class="otp-icon"><i class="fa-solid fa-shield-halved"></i></div>
      <h1>Vérification OTP</h1>
      <p class="login-sub">Un code à <strong>4 chiffres</strong> a été envoyé par e-mail<?= $otpEmailMasked !== '' ? (' (' . htmlspecialchars($otpEmailMasked) . ')') : '' ?>.</p>
      <p class="login-msg-warn">Valable <strong>5 minutes</strong> seulement</p>
      <?php if ($otpInfo !== ''): ?><p class="login-msg-ok"><?= htmlspecialchars($otpInfo) ?></p><?php endif; ?>
      <?php if ($loginError !== ''): ?><p class="login-msg-err"><?= htmlspecialchars($loginError) ?></p><?php endif; ?>
      <label for="otp_code">Code OTP</label>
      <input id="otp_code" name="otp_code" type="text" inputmode="numeric" maxlength="4" required
             autocomplete="one-time-code" placeholder="••••" class="otp-input" />
      <button type="submit" class="btn-primary">Valider le code</button>
      <button type="submit" name="otp_resend" value="1" formnovalidate class="btn-ghost">Renvoyer le code</button>
      <button type="submit" name="otp_cancel" value="1" formnovalidate class="btn-text">← Retour</button>
    </form>
    <?php else: ?>
    <div id="login-role-pick" class="login-card">
      <img class="login-agency-logo" src="https://paisiblefly.com/logo.jpg" alt="Paisible Fly" width="68" height="68" />
      <h1>Admin Paisible Fly</h1>
      <p class="login-sub">Espace gestion client</p>
      <p class="login-hint login-question">Vous êtes Admin Principal&nbsp;?</p>
      <div class="login-role-btns">
        <button type="button" id="login-role-no" class="login-role-no">Invité</button>
        <button type="button" id="login-role-yes" class="login-role-yes">Oui</button>
      </div>
    </div>
    <form method="post" id="login-form" class="login-card is-hidden" autocomplete="off">
      <?= PfAdminSecurity::csrfField() ?>
      <img class="login-agency-logo" src="https://paisiblefly.com/logo.jpg" alt="Paisible Fly" width="68" height="68" />
      <h1>Admin Paisible Fly</h1>
      <p class="login-sub" id="login-form-sub">Veuillez vous connecter à votre espace de travail</p>
      <?php if ($loginSuccessInfo !== ''): ?><p class="login-msg-ok"><?= htmlspecialchars($loginSuccessInfo) ?></p><?php endif; ?>
      <?php if ($loginError !== ''): ?><p class="login-msg-err"><?= htmlspecialchars($loginError) ?></p><?php endif; ?>
      <div id="login-email-wrap">
        <label for="login_email">E-mail</label>
        <input id="login_email" type="email" name="login_email" autocomplete="username"
               placeholder="infos@paisiblefly.com" value="<?= htmlspecialchars($loginEmailPrefill) ?>" />
      </div>
      <label for="login_password">Mot de passe</label>
      <div class="pass-wrap">
        <input id="login_password" type="password" name="login_password" required autocomplete="current-password" />
        <button type="button" id="btn-toggle-pass" class="pass-toggle" aria-label="Afficher"><i class="fa-regular fa-eye"></i></button>
      </div>
      <button type="submit" class="btn-primary">Se connecter</button>
      <button type="button" id="login-back-role" class="btn-text">← Retour</button>
    </form>
    <?php endif; ?>
  </div>
  <script>
  (function () {
    var otp = document.getElementById('otp_code');
    if (otp) {
      otp.focus();
      otp.addEventListener('input', function () { this.value = this.value.replace(/\D/g, '').slice(0, 4); });
    }
    var btn = document.getElementById('btn-toggle-pass');
    var input = document.getElementById('login_password');
    if (btn && input) {
      btn.addEventListener('click', function () {
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.querySelector('i').className = show ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye';
      });
    }
    var rolePick = document.getElementById('login-role-pick');
    var loginForm = document.getElementById('login-form');
    var emailWrap = document.getElementById('login-email-wrap');
    var emailInput = document.getElementById('login_email');
    function showLogin(role) {
      if (!rolePick || !loginForm) return;
      rolePick.classList.add('is-hidden');
      loginForm.classList.remove('is-hidden');
      var isOwner = role === 'owner';
      if (emailWrap) emailWrap.classList.toggle('is-hidden', isOwner);
      if (emailInput) {
        emailInput.disabled = isOwner;
        emailInput.required = !isOwner;
        if (isOwner) emailInput.removeAttribute('name');
        else emailInput.setAttribute('name', 'login_email');
      }
      var sub = document.getElementById('login-form-sub');
      if (sub) sub.textContent = isOwner ? 'Connexion administrateur principal' : 'Veuillez vous connecter à votre espace de travail';
    }
    var yes = document.getElementById('login-role-yes');
    var no = document.getElementById('login-role-no');
    var back = document.getElementById('login-back-role');
    if (yes) yes.addEventListener('click', function () { showLogin('owner'); });
    if (no) no.addEventListener('click', function () { showLogin('guest'); });
    if (back && rolePick && loginForm) {
      back.addEventListener('click', function () {
        loginForm.classList.add('is-hidden');
        rolePick.classList.remove('is-hidden');
      });
    }
    <?php if ($loginError !== '' || $loginSuccessInfo !== ''): ?>
    showLogin(<?= json_encode($loginEmailPrefill !== '' ? 'guest' : 'owner') ?>);
    <?php endif; ?>
  })();
  </script>
</body>
</html>
