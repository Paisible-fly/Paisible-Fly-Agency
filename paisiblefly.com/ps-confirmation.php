<?php
/**
 * Confirmation paiement Passeport Standard (hors shell site) — cible du QR PDF
 * URL : /ps-confirmation.php?code=PS-XXX-XXX
 */
declare(strict_types=1);

require_once __DIR__ . '/includes/PfPasseportStandardStore.php';

$code = PfPasseportStandardStore::normalizeCode((string) ($_GET['code'] ?? $_POST['code'] ?? ''));
$row = preg_match('/^PS-\d{3}-\d{3}$/', $code) ? PfPasseportStandardStore::findByCode($code) : null;
$error = '';
$okProof = false;
$price = PfPasseportStandardStore::PRICE;
if (is_array($row)) {
    $payload = json_decode((string) ($row['payload_json'] ?? '{}'), true);
    if (!is_array($payload)) {
        $payload = [];
    }
    if (!empty($payload['prix_service'])) {
        $price = (string) $payload['prix_service'];
    } else {
        $price = PfPasseportStandardStore::priceFor('standard', (string) ($payload['localisation'] ?? ''));
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $row) {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'upload_proof') {
        try {
            if (empty($_FILES['preuve'])) {
                throw new RuntimeException('Veuillez joindre votre preuve de paiement.');
            }
            PfPasseportStandardStore::savePaymentProof($code, $_FILES['preuve']);
            $okProof = true;
            $row = PfPasseportStandardStore::findByCode($code);
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Confirmation paiement — <?= h($code ?: 'Passeport Standard') ?></title>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
  <style>
    :root {
      --navy: #0d1b3e;
      --blue: #007fff;
      --yellow: #f7d618;
      --red: #ce1021;
      --ok: #15803d;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      min-height: 100vh;
      font-family: Poppins, system-ui, sans-serif;
      background: linear-gradient(160deg, #0d1b3e 0%, #124070 45%, #1a5f9e 100%);
      color: #0f172a;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 24px 14px;
    }
    .card {
      width: 100%;
      max-width: 520px;
      background: #fff;
      border-radius: 22px;
      box-shadow: 0 28px 80px rgba(0,0,0,.35);
      overflow: hidden;
      animation: rise .55s cubic-bezier(.2,.8,.2,1);
    }
    @keyframes rise {
      from { opacity: 0; transform: translateY(22px) scale(.97); }
      to { opacity: 1; transform: none; }
    }
    .head {
      background: var(--navy);
      color: #fff;
      padding: 22px 24px;
      position: relative;
      overflow: hidden;
    }
    .head::after {
      content: '';
      position: absolute;
      right: -30px; top: -30px;
      width: 120px; height: 120px;
      border-radius: 50%;
      background: rgba(0,127,255,.25);
    }
    .head .brand { font-size: .72rem; letter-spacing: 1.5px; text-transform: uppercase; opacity: .7; }
    .head h1 { font-size: 1.25rem; margin-top: 6px; font-weight: 800; }
    .head .code {
      display: inline-block;
      margin-top: 12px;
      background: var(--yellow);
      color: var(--navy);
      font-weight: 800;
      letter-spacing: 1px;
      padding: 8px 12px;
      border-radius: 10px;
      font-size: .95rem;
    }
    .body { padding: 24px; }
    .msg {
      font-size: .95rem;
      line-height: 1.65;
      color: #334155;
      margin-bottom: 18px;
    }
    .msg strong { color: var(--navy); }
    .alert {
      background: #fff7ed;
      border-left: 4px solid #f59e0b;
      padding: 12px 14px;
      border-radius: 0 12px 12px 0;
      font-size: .86rem;
      color: #9a3412;
      margin-bottom: 16px;
      line-height: 1.5;
    }
    .err {
      background: #fef2f2;
      border-left: 4px solid var(--red);
      color: #991b1b;
      padding: 12px 14px;
      border-radius: 0 12px 12px 0;
      margin-bottom: 14px;
      font-size: .88rem;
    }
    .ok {
      background: #f0fdf4;
      border-left: 4px solid var(--ok);
      color: #166534;
      padding: 14px;
      border-radius: 0 12px 12px 0;
      margin-bottom: 16px;
      font-size: .9rem;
      line-height: 1.55;
    }
    .btns { display: grid; gap: 10px; }
    .btn {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      width: 100%;
      border: 0;
      border-radius: 12px;
      padding: 14px 16px;
      font-weight: 700;
      font-size: .95rem;
      font-family: inherit;
      cursor: pointer;
      text-decoration: none;
      transition: transform .2s, box-shadow .25s;
    }
    .btn:hover { transform: translateY(-2px); }
    .btn-yes { background: linear-gradient(135deg, #15803d, #22c55e); color: #fff; }
    .btn-no { background: #f1f5f9; color: var(--navy); }
    .btn-bureau { background: linear-gradient(135deg, #007fff, #005fcc); color: #fff; }
    .btn-distance { background: linear-gradient(135deg, #ce1021, #a80019); color: #fff; }
    .btn-account { background: linear-gradient(135deg, #0d1b3e, #1a2d5a); color: #fff; }
    .panel {
      display: none;
      margin-top: 16px;
      padding-top: 16px;
      border-top: 1px solid #e2e8f0;
      animation: fade .35s ease;
    }
    .panel.is-on { display: block; }
    @keyframes fade {
      from { opacity: 0; transform: translateY(8px); }
      to { opacity: 1; transform: none; }
    }
    .q { font-weight: 700; color: var(--navy); margin-bottom: 12px; font-size: .92rem; line-height: 1.45; }
    label.file {
      display: block;
      border: 2px dashed #93c5fd;
      background: #f0f7ff;
      border-radius: 12px;
      padding: 16px;
      text-align: center;
      cursor: pointer;
      margin-bottom: 12px;
      font-size: .86rem;
      color: #1e40af;
    }
    input[type=file] { display: none; }
    .hint { font-size: .78rem; color: #64748b; margin-bottom: 12px; }
    .missing {
      text-align: center;
      padding: 40px 24px;
      color: #64748b;
    }
  </style>
</head>
<body>
  <div class="card">
    <div class="head">
      <div class="brand">Paisible Fly – Agency</div>
      <h1>Confirmation de paiement</h1>
      <?php if ($code !== ''): ?>
        <div class="code"><?= h($code) ?></div>
      <?php endif; ?>
    </div>
    <div class="body">
      <?php if (!$row): ?>
        <div class="missing">
          <p>Dossier introuvable. Vérifiez le numéro <strong>PS-XXX-XXX</strong> sur votre PDF.</p>
        </div>
      <?php elseif ($okProof): ?>
        <div class="ok">
          Merci. Votre preuve de paiement a bien été enregistrée pour le dossier <strong><?= h($code) ?></strong>.
          Créez maintenant votre compte pour suivre votre dossier en temps réel.
        </div>
        <div class="btns">
          <a class="btn btn-account" href="<?= h(PfPasseportStandardStore::ACCOUNT_URL) ?>">Créer mon compte / Suivre mon dossier</a>
        </div>
        <script>
          setTimeout(function () {
            window.location.href = <?= json_encode(PfPasseportStandardStore::ACCOUNT_URL, JSON_UNESCAPED_UNICODE) ?>;
          }, 2200);
        </script>
      <?php else: ?>
        <p class="msg">
          Nous devons confirmer si votre demande de <strong>Passeport Standard</strong>
          (dossier <strong><?= h($code) ?></strong>) a bien été payée.
          Merci de nous le confirmer ci-dessous.
        </p>
        <?php if ($error !== ''): ?><div class="err"><?= h($error) ?></div><?php endif; ?>

        <div class="btns" id="step-paid">
          <button type="button" class="btn btn-yes" id="btn-paid-yes">Oui, j’ai payé</button>
          <button type="button" class="btn btn-no" id="btn-paid-no">Non, je n’ai pas payé</button>
        </div>

        <div class="panel" id="panel-proof">
          <p class="q">Joignez la capture de votre preuve de paiement</p>
          <p class="hint">JPG, PNG, WEBP ou PDF — max. 10 Mo. Après envoi, vous pourrez créer votre compte de suivi.</p>
          <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="code" value="<?= h($code) ?>" />
            <input type="hidden" name="action" value="upload_proof" />
            <label class="file">
              <input type="file" name="preuve" accept="image/jpeg,image/png,image/webp,application/pdf" required />
              <span id="file-label">Choisir le fichier…</span>
            </label>
            <button type="submit" class="btn btn-account">Envoyer la preuve puis créer mon compte</button>
          </form>
        </div>

        <div class="panel" id="panel-unpaid">
          <p class="q">
            Voulez-vous régler votre paiement de <strong><?= h($price) ?></strong>
            (Passeport Standard) depuis notre bureau ou à distance ?
          </p>
          <div class="btns">
            <a class="btn btn-bureau" href="<?= h(PfPasseportStandardStore::RDV_URL) ?>">Au bureau — Prendre rendez-vous</a>
            <a class="btn btn-distance" href="<?= h(PfPasseportStandardStore::PAY_URL) ?>">En distance — Payer en ligne</a>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
  <script>
    (function () {
      var yes = document.getElementById('btn-paid-yes');
      var no = document.getElementById('btn-paid-no');
      var proof = document.getElementById('panel-proof');
      var unpaid = document.getElementById('panel-unpaid');
      var step = document.getElementById('step-paid');
      if (yes) yes.addEventListener('click', function () {
        if (step) step.style.display = 'none';
        if (unpaid) unpaid.classList.remove('is-on');
        if (proof) proof.classList.add('is-on');
      });
      if (no) no.addEventListener('click', function () {
        if (step) step.style.display = 'none';
        if (proof) proof.classList.remove('is-on');
        if (unpaid) unpaid.classList.add('is-on');
      });
      var input = document.querySelector('input[name="preuve"]');
      var label = document.getElementById('file-label');
      if (input && label) {
        input.addEventListener('change', function () {
          label.textContent = (input.files && input.files[0]) ? input.files[0].name : 'Choisir le fichier…';
        });
      }
    })();
  </script>
</body>
</html>
