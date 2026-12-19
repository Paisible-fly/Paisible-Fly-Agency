<?php
$pfInIframe = (isset($_GET['from']) && (string) $_GET['from'] === 'iframe')
    || (isset($_POST['from_iframe']) && (string) $_POST['from_iframe'] === '1');
$pfWorkEmbed = isset($_GET['embed']) && (string) $_GET['embed'] === 'work';
if (!$pfInIframe && !$pfWorkEmbed && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    require_once __DIR__ . '/includes/PfOpenInShell.php';
    pfOpenInSiteShell('passeport');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assistance Passeport - Paisible Fly</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-main: #0f172a;
            --text-primary: #f8fafc;
            --text-secondary: #94a3b8;
            --header-color: #38bdf8;
            --accent-color: #0ea5e9;
            --card-bg: #1e293b;
            --navy: #0d1b3e;
            --step-shadow: 0 4px 15px rgba(0, 0, 0, 0.4);
            --box-shadow-hover: 0 8px 25px rgba(14, 165, 233, 0.2);
            --rdc-blue: #007fff;
            --rdc-yellow: #f7d618;
            --rdc-red: #ce1021;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 0;
            background-color: var(--bg-main);
            font-family: 'Poppins', sans-serif;
            color: var(--text-primary);
            line-height: 1.6;
            min-height: 0;
        }
        body.in-iframe { background-attachment: scroll; }
        html:has(body.is-work-embed),
        body.is-work-embed {
            background: transparent !important;
            background-color: transparent !important;
        }
        body.is-work-embed .header-section h1 { color: #111 !important; }
        body.is-work-embed .sub-title { color: #e11d48 !important; }
        body.is-work-embed #procedure h2 { color: #111 !important; }
        body.is-work-embed .steps {
            grid-template-columns: repeat(4, minmax(0, 1fr));
        }
        body.is-work-embed .step { min-width: 0; }
        .pricing-container:has(.pp-track) {
            display: block;
            position: relative;
            overflow: hidden;
            width: 100%;
            margin-bottom: 28px;
        }
        .pp-arrow {
            position: absolute;
            top: 50%;
            z-index: 6;
            width: 48px;
            height: 48px;
            margin-top: -24px;
            border: 0;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.16);
            color: #fff;
            font-size: 32px;
            line-height: 1;
            cursor: pointer;
        }
        .pp-arrow:hover { background: rgba(255, 255, 255, 0.32); }
        .pp-arrow.prev { left: 8px; }
        .pp-arrow.next { right: 8px; }
        .pp-track {
            display: flex;
            align-items: center;
            gap: 36px;
            transition: transform .55s cubic-bezier(.22, 1, .36, 1);
            will-change: transform;
        }
        .pp-track .pricing-card {
            flex: 0 0 320px;
            width: 300px;
            margin: 0;
            transform: scale(.86);
            opacity: .5;
            transition: transform .5s cubic-bezier(.22,1,.36,1), opacity .4s;
        }
        .pp-track .pricing-card.is-on,
        .pp-track .pricing-card.is-on:hover {
            transform: scale(1.04);
            opacity: 1;
        }
        .main-wrapper {
            max-width: 1100px;
            margin: 0 auto;
            padding: 20px 20px 60px;
        }
        .header-section {
            text-align: center;
            margin-bottom: 48px;
        }
        .drapeau {
            width: 72px;
            margin-bottom: 14px;
            filter: drop-shadow(0 4px 10px rgba(0,0,0,0.5));
            animation: fadeInDown 0.8s ease-out;
            border-radius: 4px;
        }
        h1 {
            font-size: 2.35rem;
            color: var(--header-color);
            margin: 0;
            text-transform: uppercase;
            letter-spacing: 2px;
            font-weight: 800;
        }
        .sub-title {
            font-size: 1.05rem;
            color: var(--text-secondary);
            font-weight: 400;
            margin-top: 10px;
        }
        @keyframes fadeInDown {
            0% { opacity: 0; transform: translateY(-20px); }
            100% { opacity: 1; transform: translateY(0); }
        }

        .pricing-container {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 1.75rem;
            margin-bottom: 64px;
        }
        .pricing-card {
            background-color: var(--card-bg);
            border-radius: 20px;
            width: 320px;
            box-shadow: var(--step-shadow);
            position: relative;
            transition: transform 0.3s ease, box-shadow 0.3s ease, border-color 0.3s ease;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.06);
        }
        .pricing-card:hover {
            transform: translateY(-10px);
            box-shadow: var(--box-shadow-hover);
            border-color: rgba(56, 189, 248, 0.35);
        }
        .card-header {
            padding: 36px 20px 56px;
            text-align: center;
            font-size: 1.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        .basic .card-header { background: linear-gradient(135deg, #ffdf00, #ff9800); color: #1a1a1a; }
        .standard .card-header { background: linear-gradient(135deg, #ff0080, #9c27b0); color: #fff; }
        .premium .card-header { background: linear-gradient(135deg, #38bdf8, #000046); color: #fff; }
        .credit .card-header { background: linear-gradient(135deg, #22c55e, #14532d); color: #fff; }

        .price-box {
            background-color: #000;
            color: #fff;
            font-size: 1.85rem;
            font-weight: 700;
            padding: 10px 32px;
            border-radius: 14px;
            position: absolute;
            top: 92px;
            left: 50%;
            transform: translateX(-50%);
            border: 4px solid var(--card-bg);
            z-index: 5;
            overflow: hidden;
            animation: glow-white 3s infinite alternate;
            white-space: nowrap;
        }
        .price-box::after {
            content: "";
            position: absolute;
            top: 0;
            left: -150%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.4), transparent);
            transform: skewX(-20deg);
            animation: shine-swipe 4s infinite;
        }
        @keyframes shine-swipe {
            0% { left: -150%; }
            20% { left: 150%; }
            100% { left: 150%; }
        }
        .pricing-card.basic:hover .price-box { animation: glow-yellow 1.5s infinite alternate; color: #ffdf00; }
        .pricing-card.standard:hover .price-box { animation: glow-pink 1.5s infinite alternate; color: #ff0080; }
        .pricing-card.premium:hover .price-box { animation: glow-blue 1.5s infinite alternate; color: #38bdf8; }
        .pricing-card.credit:hover .price-box { animation: glow-green 1.5s infinite alternate; color: #22c55e; }
        @keyframes glow-white {
            from { text-shadow: 0 0 5px #fff; box-shadow: 0 0 5px rgba(255,255,255,0.1); }
            to { text-shadow: 0 0 10px #fff, 0 0 20px var(--accent-color); box-shadow: 0 0 15px rgba(56, 189, 248, 0.3); }
        }
        @keyframes glow-yellow { to { text-shadow: 0 0 20px #ffdf00, 0 0 30px #ff9800; box-shadow: 0 0 20px rgba(255, 223, 0, 0.5); } }
        @keyframes glow-pink { to { text-shadow: 0 0 20px #ff0080, 0 0 30px #9c27b0; box-shadow: 0 0 20px rgba(255, 0, 128, 0.5); } }
        @keyframes glow-blue { to { text-shadow: 0 0 20px #38bdf8, 0 0 30px #0ea5e9; box-shadow: 0 0 20px rgba(56, 189, 248, 0.5); } }
        @keyframes glow-green { to { text-shadow: 0 0 20px #22c55e, 0 0 30px #15803d; box-shadow: 0 0 20px rgba(34, 197, 94, 0.5); } }

        .card-body { padding: 64px 28px 24px; flex-grow: 1; }
        .features-list { list-style: none; padding: 0; margin: 0; }
        .features-list li {
            font-size: 0.94rem;
            margin-bottom: 11px;
            display: flex;
            align-items: center;
            color: var(--text-secondary);
        }
        .icon { margin-right: 12px; font-weight: bold; flex-shrink: 0; font-family: Arial, Helvetica, sans-serif; font-variant-emoji: text; }
        .icon.check { color: #4caf50; -webkit-text-fill-color: #4caf50; }
        .icon.cross { color: #f44336; -webkit-text-fill-color: #f44336; }

        .card-footer { padding: 0 28px 36px; text-align: center; }
        .select-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            max-width: 220px;
            text-decoration: none;
            color: #fff;
            font-weight: 700;
            padding: 13px 28px;
            border-radius: 12px;
            transition: transform 0.2s ease, box-shadow 0.25s ease, filter 0.2s;
            cursor: pointer;
            border: none;
            font-family: 'Poppins', sans-serif;
            font-size: 0.95rem;
            letter-spacing: 0.3px;
            position: relative;
            overflow: hidden;
        }
        .select-btn::after {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(120deg, transparent 30%, rgba(255,255,255,.28) 50%, transparent 70%);
            transform: translateX(-120%);
            transition: transform .55s ease;
        }
        .select-btn:hover::after { transform: translateX(120%); }
        .select-btn:hover { transform: translateY(-2px); }
        .select-btn:active { transform: scale(0.97); }
        .basic .select-btn {
            background: linear-gradient(135deg, #ffdf00, #ff9800);
            color: #1a1a1a;
            box-shadow: 0 8px 20px rgba(255, 152, 0, 0.35);
        }
        .standard .select-btn {
            background: linear-gradient(135deg, #ff0080, #9c27b0);
            box-shadow: 0 8px 20px rgba(156, 39, 176, 0.35);
        }
        .premium .select-btn {
            background: linear-gradient(135deg, #38bdf8, #000046);
            box-shadow: 0 8px 20px rgba(56, 189, 248, 0.35);
        }
        .credit .select-btn {
            background: linear-gradient(135deg, #22c55e, #15803d);
            box-shadow: 0 8px 20px rgba(34, 197, 94, 0.35);
        }

        .download-section {
            margin-bottom: 56px;
            padding: 22px 24px;
            background: var(--card-bg);
            border-left: 4px solid var(--accent-color);
            border-radius: 12px;
            text-align: center;
            box-shadow: var(--step-shadow);
        }
        .download-section a {
            color: var(--header-color);
            font-weight: 600;
            font-size: 1.05rem;
            text-decoration: none;
            transition: color 0.3s ease;
        }
        .download-section a:hover { color: var(--text-primary); text-decoration: underline; }

        #procedure h2 {
            text-align: center;
            font-size: 1.65rem;
            margin-bottom: 36px;
            color: var(--header-color);
            font-weight: 700;
        }
        .steps {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 22px;
        }
        .step {
            background: var(--card-bg);
            padding: 28px 18px;
            border-radius: 15px;
            box-shadow: var(--step-shadow);
            text-align: center;
            transition: all 0.3s ease;
            border: 1px solid rgba(255,255,255,0.05);
        }
        .step:hover {
            transform: translateY(-8px);
            box-shadow: var(--box-shadow-hover);
            border-color: rgba(56, 189, 248, 0.3);
        }
        .step img {
            width: 56px;
            margin-bottom: 16px;
            background: rgba(255, 255, 255, 0.05);
            padding: 14px;
            border-radius: 50%;
            animation: pulse 3s infinite ease-in-out;
        }
        @keyframes pulse {
            0%, 100% { transform: scale(1); filter: opacity(0.85); }
            50% { transform: scale(1.08); filter: opacity(1); }
        }
        .step h3 { font-size: 1.1rem; margin: 0 0 12px; color: var(--text-primary); }
        .step p { font-size: 0.88rem; color: var(--text-secondary); margin: 0; }

        .reveal { opacity: 0; transform: translateY(28px); transition: all 0.75s ease-out; }
        .reveal.visible { opacity: 1; transform: translateY(0); }

        /* —— Modale NIF (professionnelle) —— */
        .modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(2, 8, 23, 0.78);
            z-index: 1000;
            align-items: center;
            justify-content: center;
            padding: 18px;
            backdrop-filter: blur(6px);
            -webkit-backdrop-filter: blur(6px);
        }
        .modal-overlay.active { display: flex; }
        .modal-box {
            background: linear-gradient(165deg, #1e293b 0%, #0f172a 100%);
            border-radius: 18px;
            padding: 0;
            max-width: 440px;
            width: 100%;
            box-shadow: 0 28px 64px rgba(0, 0, 0, 0.65);
            border: 1px solid rgba(56, 189, 248, 0.22);
            animation: modalIn 0.28s cubic-bezier(.2,.8,.2,1);
            overflow: hidden;
            text-align: center;
        }
        @keyframes modalIn {
            from { opacity: 0; transform: scale(0.94) translateY(14px); }
            to { opacity: 1; transform: scale(1) translateY(0); }
        }
        .modal-top {
            background: var(--navy);
            padding: 22px 24px 18px;
            position: relative;
        }
        .modal-top::after {
            content: '';
            display: flex;
            height: 3px;
            width: 100%;
            position: absolute;
            left: 0; bottom: 0;
            background: linear-gradient(90deg, var(--rdc-blue), var(--rdc-yellow), var(--rdc-red));
        }
        .modal-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 52px;
            height: 52px;
            border-radius: 14px;
            background: rgba(56, 189, 248, 0.12);
            border: 1px solid rgba(56, 189, 248, 0.28);
            font-size: 1.6rem;
            margin-bottom: 10px;
        }
        .modal-eyebrow {
            font-size: 0.68rem;
            letter-spacing: 1.6px;
            text-transform: uppercase;
            color: rgba(248, 250, 252, 0.55);
            margin: 0 0 4px;
            font-weight: 500;
        }
        .modal-tarif-pill {
            display: inline-block;
            margin-top: 8px;
            padding: 6px 14px;
            border-radius: 999px;
            background: #f7d618;
            color: #0d1b3e;
            font-weight: 800;
            font-size: 0.85rem;
            letter-spacing: 0.4px;
        }
        .modal-body { padding: 26px 28px 28px; }
        .modal-question {
            font-size: 1.02rem;
            font-weight: 600;
            color: var(--text-primary);
            line-height: 1.55;
            margin: 0 0 8px;
        }
        .modal-hint {
            font-size: 0.82rem;
            color: var(--text-secondary);
            margin: 0 0 24px;
            line-height: 1.5;
        }
        .modal-buttons {
            display: flex;
            gap: 12px;
            justify-content: center;
            flex-wrap: wrap;
        }
        .modal-btn {
            flex: 1;
            min-width: 128px;
            max-width: 180px;
            padding: 13px 18px;
            border-radius: 12px;
            border: none;
            font-family: 'Poppins', sans-serif;
            font-size: 0.95rem;
            font-weight: 700;
            cursor: pointer;
            transition: transform 0.18s, box-shadow 0.2s, filter 0.2s;
        }
        .modal-btn:hover { transform: translateY(-2px); }
        .modal-btn:active { transform: scale(0.97); }
        .modal-btn-oui {
            background: linear-gradient(135deg, #22c55e, #15803d);
            color: #fff;
            box-shadow: 0 8px 20px rgba(34, 197, 94, 0.35);
        }
        .modal-btn-non {
            background: linear-gradient(135deg, #f43f5e, #be123c);
            color: #fff;
            box-shadow: 0 8px 20px rgba(244, 63, 94, 0.35);
        }
        .modal-btn-oui:hover { box-shadow: 0 12px 26px rgba(34, 197, 94, 0.5); }
        .modal-btn-non:hover { box-shadow: 0 12px 26px rgba(244, 63, 94, 0.5); }
        .modal-close {
            position: absolute;
            top: 12px;
            right: 12px;
            width: 32px;
            height: 32px;
            border: none;
            border-radius: 8px;
            background: rgba(255,255,255,0.08);
            color: #fff;
            font-size: 1.2rem;
            line-height: 1;
            cursor: pointer;
            transition: background 0.2s;
        }
        .modal-close:hover { background: rgba(255,255,255,0.16); }

        @media (max-width: 768px) {
            h1 { font-size: 1.7rem; }
            .pricing-container { flex-direction: column; align-items: center; }
            .steps,
            body.is-work-embed .steps { grid-template-columns: 1fr; }
            .main-wrapper { padding: 14px 12px 40px; }
            .modal-box { width: min(94vw, 420px); margin: 12px; }
            .modal-buttons { flex-direction: column; gap: 10px; }
            .modal-btn { max-width: none; width: 100%; }
            .modal-hint { font-size: 13px; }
        }
        @media (max-width: 400px) {
            .pricing-card { width: 100%; max-width: 100%; }
        }
    </style>
    <script src="/assets/js/pf-passeport-thanks-loader.js"></script>
</head>
<body class="<?= ($pfInIframe || $pfWorkEmbed) ? 'in-iframe' : '' ?><?= $pfWorkEmbed ? ' is-work-embed' : '' ?>">
<?php
$pfPassAgent = strtoupper(trim((string) ($_GET['agent'] ?? '')));
if ($pfWorkEmbed && preg_match('/^(AT|AB)-\d{3}-\d{3}$/', $pfPassAgent)) {
    require_once __DIR__ . '/includes/pf-work-share.php';
    pf_work_share_button('', 'Demande Passeport', $pfPassAgent, [
        ['passeport-basic', 'Basic'],
        ['passeport-standard', 'Standard'],
        ['passeport-premium', 'Premium'],
        ['passeport-credit', 'À crédit'],
    ]);
}
?>

    <div class="modal-overlay" id="nif-modal" role="dialog" aria-modal="true" aria-labelledby="modal-question-text" hidden>
        <div class="modal-box" role="document">
            <div class="modal-top">
                <button type="button" class="modal-close" id="modal-close" aria-label="Fermer">×</button>
                <div class="modal-badge" aria-hidden="true">🪪</div>
                <p class="modal-eyebrow">Paisible Fly — Agency</p>
                <div class="modal-tarif-pill" id="modal-tarif-name">Basic</div>
            </div>
            <div class="modal-body">
                <p class="modal-question" id="modal-question-text">
                    Avez-vous déjà un numéro NIF délivré par notre agence ?
                </p>
                <p class="modal-hint">
                    Oui → formulaire du tarif choisi.&nbsp;&nbsp;Non → demande de numéro NIF d’abord.
                </p>
                <div class="modal-buttons">
                    <button type="button" class="modal-btn modal-btn-oui" id="modal-btn-oui">Oui, j’ai un NIF</button>
                    <button type="button" class="modal-btn modal-btn-non" id="modal-btn-non">Non, obtenir un NIF</button>
                </div>
            </div>
        </div>
    </div>

    <div class="main-wrapper">
        <header class="header-section">
            <img src="https://upload.wikimedia.org/wikipedia/commons/6/6f/Flag_of_the_Democratic_Republic_of_the_Congo.svg" alt="Drapeau RDC" class="drapeau" width="72" height="48">
            <h1>Assistance Passeport</h1>
            <p class="sub-title">Obtenez votre passeport avec Paisible Fly — Agency</p>
        </header>

        <section class="pricing-container" aria-label="Tarifs passeport">
            <div class="pricing-card basic reveal">
                <div class="card-header">Basic</div>
                <div class="price-box">$230</div>
                <div class="card-body">
                    <ul class="features-list">
                        <li><span class="icon check">✔︎</span> Demande NIF</li>
                        <li><span class="icon check">✔︎</span> Formulaire</li>
                        <li><span class="icon check">✔︎</span> Suivi avancé</li>
                        <li><span class="icon check">✔︎</span> Durée 15 jours</li>
                        <li><span class="icon check">✔︎</span> Retrait</li>
                        <li><span class="icon cross">✖︎</span> Prise photo</li>
                        <li><span class="icon cross">✖︎</span> Suivi élevé</li>
                    </ul>
                </div>
                <div class="card-footer">
                    <button type="button" class="select-btn" data-tarif="Basic" data-slug="passeport-basic">Sélectionner</button>
                </div>
            </div>

            <div class="pricing-card standard reveal">
                <div class="card-header">Standard</div>
                <div class="price-box">$170</div>
                <div class="card-body">
                    <ul class="features-list">
                        <li><span class="icon check">✔︎</span> Demande NIF</li>
                        <li><span class="icon check">✔︎</span> Formulaire</li>
                        <li><span class="icon check">✔︎</span> Suivi normal</li>
                        <li><span class="icon check">✔︎</span> Durée 30 jours</li>
                        <li><span class="icon cross">✖︎</span> Retrait</li>
                        <li><span class="icon cross">✖︎</span> Prise photo</li>
                        <li><span class="icon cross">✖︎</span> Suivi élevé</li>
                    </ul>
                </div>
                <div class="card-footer">
                    <button type="button" class="select-btn" data-tarif="Standard" data-slug="passeport-standard">Sélectionner</button>
                </div>
            </div>

            <div class="pricing-card premium reveal">
                <div class="card-header">Premium</div>
                <div class="price-box">$300</div>
                <div class="card-body">
                    <ul class="features-list">
                        <li><span class="icon check">✔︎</span> Demande NIF</li>
                        <li><span class="icon check">✔︎</span> Formulaire</li>
                        <li><span class="icon check">✔︎</span> Suivi élevé</li>
                        <li><span class="icon check">✔︎</span> Durée 3 – 5 jours</li>
                        <li><span class="icon check">✔︎</span> Retrait</li>
                        <li><span class="icon check">✔︎</span> Prise photo</li>
                        <li><span class="icon check">✔︎</span> Déplacement</li>
                    </ul>
                </div>
                <div class="card-footer">
                    <button type="button" class="select-btn" data-tarif="Premium" data-slug="passeport-premium">Sélectionner</button>
                </div>
            </div>

            <div class="pricing-card credit reveal">
                <div class="card-header">Credit</div>
                <div class="price-box">$200</div>
                <div class="card-body">
                    <ul class="features-list">
                        <li><span class="icon check">✔︎</span> Demande NIF</li>
                        <li><span class="icon check">✔︎</span> Formulaire</li>
                        <li><span class="icon check">✔︎</span> Suivi normal</li>
                        <li><span class="icon check">✔︎</span> Durée 30 jours</li>
                        <li><span class="icon check">✔︎</span> Passage ANR</li>
                        <li><span class="icon cross">✖︎</span> Prise de photo</li>
                        <li><span class="icon cross">✖︎</span> Suivi élevé</li>
                    </ul>
                </div>
                <div class="card-footer">
                    <button type="button" class="select-btn" data-tarif="Credit" data-slug="passeport-credit">Sélectionner</button>
                </div>
            </div>
        </section>

        <div class="download-section reveal">
            <a href="/telecharger-formulaire.php" target="_blank" rel="noopener">
                📄 Télécharger le formulaire de grands-parents ici…
            </a>
        </div>

        <section id="procedure" aria-label="Procédure d'obtention">
            <h2 class="reveal">Procédure d'obtention du passeport</h2>
            <div class="steps">
                <div class="step reveal">
                    <img src="https://cdn-icons-png.flaticon.com/512/3185/3185199.png" alt="" width="56" height="56">
                    <h3>1. Pré-enregistrement</h3>
                    <p>Remplissez vos informations personnelles en ligne ou au guichet.</p>
                </div>
                <div class="step reveal">
                    <img src="https://cdn-icons-png.flaticon.com/512/2920/2920064.png" alt="" width="56" height="56">
                    <h3>2. Capture biométrique</h3>
                    <p>Empreintes, photo et signature électronique dans un centre agréé.</p>
                </div>
                <div class="step reveal">
                    <img src="https://cdn-icons-png.flaticon.com/512/1792/1792670.png" alt="" width="56" height="56">
                    <h3>3. Paiement</h3>
                    <p>Paiement des frais selon les tarifs officiels.</p>
                </div>
                <div class="step reveal">
                    <img src="https://cdn-icons-png.flaticon.com/512/609/609803.png" alt="" width="56" height="56">
                    <h3>4. Retrait du passeport</h3>
                    <p>Retrait après traitement dans un délai moyen de 10 jours ouvrables.</p>
                </div>
            </div>
        </section>
    </div>

    <script>
    (function () {
        try { sessionStorage.setItem('currentPage', 'passeport'); } catch (e) {}

        var currentOuiSlug = '';
        var modal = document.getElementById('nif-modal');
        var tarifEl = document.getElementById('modal-tarif-name');

        function pfNotifyParentHeight() {
            try {
                if (!window.parent || window.parent === window) return;
                var h = Math.max(
                    document.documentElement.scrollHeight || 0,
                    document.body.scrollHeight || 0,
                    document.documentElement.offsetHeight || 0
                );
                window.parent.postMessage({ type: 'pf-iframe-height', height: Math.ceil(h) }, '*');
            } catch (e) {}
        }

        /** Navigation interne shell — ne quitte jamais le site */
        function pfGoIframe(slug) {
            if (!slug) return false;
            var work = document.body.classList.contains('is-work-embed');
            if (!work) {
                try {
                    if (window.parent && window.parent !== window && typeof window.parent.showIframe === 'function') {
                        var openParent = function () {
                            try { window.parent.showIframe(slug); } catch (eOpen) {}
                        };
                        if (navigator.serviceWorker && /^passeport-(basic|standard|premium|credit)$/.test(slug)) {
                            var opened = false;
                            function once() {
                                if (opened) return;
                                opened = true;
                                openParent();
                            }
                            navigator.serviceWorker.ready.then(once);
                            setTimeout(once, 700);
                            return true;
                        }
                        openParent();
                        return true;
                    }
                } catch (e) {}
            }
            try { sessionStorage.setItem('currentPage', slug); } catch (e2) {}
            try {
                if (work && window.parent && window.parent !== window) {
                    window.parent.postMessage({ type: 'pf-share-page', slug: slug }, '*');
                }
            } catch (eMsg) {}
            var url = '/' + slug + '.php?from=iframe' + (work ? '&embed=work' : '');
            var agent = '';
            try { agent = new URLSearchParams(location.search).get('agent') || ''; } catch (eAg) {}
            if (/^(AT|AB)-\d{3}-\d{3}$/.test(agent)) url += '&agent=' + encodeURIComponent(agent);
            if (navigator.serviceWorker && /^passeport-(basic|standard|premium|credit)$/.test(slug)) {
                var left = false;
                function leave() {
                    if (left) return;
                    left = true;
                    window.location.href = url;
                }
                navigator.serviceWorker.ready.then(leave);
                setTimeout(leave, 700);
                return true;
            }
            window.location.href = url;
            return true;
        }

        if (document.querySelector('.pricing-container')) {
            var stage = document.querySelector('.pricing-container');
            var cards = stage ? [].slice.call(stage.querySelectorAll('.pricing-card')) : [];
            if (stage && cards.length > 1) {
                var track = document.createElement('div');
                track.className = 'pp-track';
                cards.forEach(function (card) { track.appendChild(card); });
                stage.appendChild(track);
                var cur = 0;
                var cardW = 320;
                var gap = 36;
                var slot = cardW + gap;
                function layout(anim) {
                    if (!anim) track.style.transition = 'none';
                    var w = stage.clientWidth || window.innerWidth;
                    track.style.transform = 'translateX(' + ((w / 2) - (slot * cur + cardW / 2)) + 'px)';
                    cards.forEach(function (card, i) { card.classList.toggle('is-on', i === cur); });
                    if (!anim) requestAnimationFrame(function () { track.style.transition = ''; });
                }
                function go(i) {
                    cur = ((i % cards.length) + cards.length) % cards.length;
                    layout(true);
                }
                var auto = setInterval(function () { go(cur + 1); }, 5000);
                function arm() {
                    clearInterval(auto);
                    auto = setInterval(function () { go(cur + 1); }, 5000);
                }
                track.addEventListener('mouseenter', function () { clearInterval(auto); });
                track.addEventListener('mouseleave', arm);
                function arrow(label, cls, step) {
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'pp-arrow ' + cls;
                    btn.setAttribute('aria-label', label);
                    btn.textContent = cls === 'prev' ? '‹' : '›';
                    btn.addEventListener('click', function () {
                        go(cur + step);
                        arm();
                    });
                    stage.appendChild(btn);
                }
                arrow('Bloc précédent', 'prev', -1);
                arrow('Bloc suivant', 'next', 1);
                var tx = 0;
                track.addEventListener('touchstart', function (e) { tx = e.touches[0].clientX; }, { passive: true });
                track.addEventListener('touchend', function (e) {
                    var dx = tx - e.changedTouches[0].clientX;
                    if (Math.abs(dx) > 36) go(dx > 0 ? cur + 1 : cur - 1);
                }, { passive: true });
                window.addEventListener('resize', function () { layout(false); });
                layout(false);
            }
        }
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('/pf-work-embed-sw.js').catch(function () {});
        }

        function openModal(tarifName, ouiSlug) {
            currentOuiSlug = ouiSlug || '';
            if (tarifEl) tarifEl.textContent = tarifName || '';
            modal.hidden = false;
            modal.classList.add('active');
            document.body.style.overflow = 'hidden';
            var ouiBtn = document.getElementById('modal-btn-oui');
            if (ouiBtn) ouiBtn.focus();
            setTimeout(pfNotifyParentHeight, 60);
        }

        function closeModal() {
            modal.classList.remove('active');
            modal.hidden = true;
            document.body.style.overflow = '';
            currentOuiSlug = '';
            setTimeout(pfNotifyParentHeight, 60);
        }

        function armPageLoader() {
            if (!document.body.classList.contains('is-work-embed')) return;
            try { sessionStorage.setItem('pf-page-loader', String(Date.now())); } catch (eL) {}
            if (window.pfShowPageLoader) window.pfShowPageLoader();
        }

        function handleModalOui() {
            var slug = currentOuiSlug;
            armPageLoader();
            closeModal();
            if (slug) pfGoIframe(slug);
        }

        function handleModalNon() {
            armPageLoader();
            closeModal();
            pfGoIframe('nif');
        }

        document.querySelectorAll('.select-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                openModal(btn.getAttribute('data-tarif') || '', btn.getAttribute('data-slug') || '');
                if (window.pfSetSharePage) window.pfSetSharePage(btn.getAttribute('data-slug') || '');
            });
        });

        document.getElementById('modal-btn-oui').addEventListener('click', handleModalOui);
        document.getElementById('modal-btn-non').addEventListener('click', handleModalNon);
        document.getElementById('modal-close').addEventListener('click', closeModal);

        modal.addEventListener('click', function (e) {
            if (e.target === modal) closeModal();
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && modal.classList.contains('active')) closeModal();
        });

        document.addEventListener('DOMContentLoaded', function () {
            var reveals = document.querySelectorAll('.reveal');
            if ('IntersectionObserver' in window) {
                var observer = new IntersectionObserver(function (entries) {
                    entries.forEach(function (entry) {
                        if (entry.isIntersecting) entry.target.classList.add('visible');
                    });
                }, { threshold: 0.1 });
                reveals.forEach(function (el) { observer.observe(el); });
            } else {
                reveals.forEach(function (el) { el.classList.add('visible'); });
            }
            pfNotifyParentHeight();
            setTimeout(pfNotifyParentHeight, 400);
            setTimeout(pfNotifyParentHeight, 1200);
        });

        window.addEventListener('load', pfNotifyParentHeight);
        window.addEventListener('resize', pfNotifyParentHeight);
    })();
    </script>
<script src="/assets/js/pf-visitors.js?v=20260802v" defer></script>
</body>
</html>
