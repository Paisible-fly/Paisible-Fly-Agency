<?php
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && isset($_POST['pf_jobs_ab_form'])
    && is_file(__DIR__ . '/from-jobs-ab.php')) {
    require __DIR__ . '/from-jobs-ab.php';
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && isset($_POST['pf_jobs_form'])
    && is_file(__DIR__ . '/from-jobs.php')) {
    require __DIR__ . '/from-jobs.php';
    exit;
}
$pfUriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$pfUriPath = trim((string) $pfUriPath, '/');
if (preg_match('#^([a-z0-9\-]+)/agent=((?:AT|AB)-\d{3}-\d{3})$#i', $pfUriPath, $pfAgentPath)) {
    $_GET['agent'] = strtoupper($pfAgentPath[2]);
    $pfUriPath = $pfAgentPath[1];
}
$pfSlug = strtolower($pfUriPath);
if ($pfSlug !== '' && substr($pfSlug, -4) === '.php') {
    $pfSlug = substr($pfSlug, 0, -4);
}
if (strpos($pfSlug, '/') !== false) {
    $pfSlug = explode('/', $pfSlug, 2)[0];
}
$pfSkip = ['', 'index', 'admin', 'admin-set-password', 'api', 'formulaire-bourse', 'verification-etudiant', 'installer-admin', 'from-jobs', 'from-jobs-ab', 'jobs-send', 'tombola-visa', 'nif', 'reservez-voyage', 'passeport-basic', 'passeport-standard', 'passeport-premium', 'passeport-credit'];
$pfOpenPage = $pfSlug !== ''
    && !in_array($pfSlug, $pfSkip, true)
    && (bool) preg_match('/^[a-z0-9\-]+$/', $pfSlug);
$pfIframeSrc = '';
if ($pfOpenPage) {
    $qs = $_GET;
    $qs['from'] = 'iframe';
    $pfIframeSrc = '/' . $pfSlug . '.php?' . http_build_query($qs);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && $pfSlug === 'from-jobs'
    && is_file(__DIR__ . '/from-jobs.php')) {
    require __DIR__ . '/from-jobs.php';
    exit;
}
if (($pfSlug === 'from-jobs' || $pfSlug === 'jobs-send') && is_file(__DIR__ . '/from-jobs.php')) {
    require __DIR__ . '/from-jobs.php';
    exit;
}
if ($pfSlug === 'from-jobs-ab' && is_file(__DIR__ . '/from-jobs-ab.php')) {
    require __DIR__ . '/from-jobs-ab.php';
    exit;
}
if ($pfSlug === 'tombola-visa' && is_file(__DIR__ . '/tombola-visa.php')) {
    require __DIR__ . '/tombola-visa.php';
    exit;
}
$pfFormPages = ['nif', 'reservez-voyage', 'passeport-basic', 'passeport-standard', 'passeport-premium', 'passeport-credit'];
$pfPassportBg = ['passeport-basic', 'passeport-standard', 'passeport-premium', 'passeport-credit'];
if (in_array($pfSlug, $pfFormPages, true)) {
    $pfFormFile = __DIR__ . '/' . $pfSlug . '.php';
    if (is_file($pfFormFile)) {
        if (!in_array($pfSlug, $pfPassportBg, true)) {
            require $pfFormFile;
            exit;
        }
        ob_start();
        require $pfFormFile;
        $pfHtml = ob_get_clean();
        if (!is_string($pfHtml)) {
            $pfHtml = '';
        }
        if (stripos($pfHtml, '<body') !== false) {
            $pfHtml = preg_replace_callback('/<body\b([^>]*)>/i', static function (array $m): string {
                $attrs = $m[1];
                if (preg_match('/\bclass\s*=\s*(["\'])(.*?)\1/i', $attrs)) {
                    $attrs = preg_replace('/\bclass\s*=\s*(["\'])(.*?)\1/i', 'class=$1$2 pf-ext-video$1', $attrs, 1);
                } else {
                    $attrs .= ' class="pf-ext-video"';
                }
                return '<body' . $attrs . '>';
            }, $pfHtml, 1);
            $pfBg = '<style>html,body.pf-ext-video{background:transparent!important;background-image:none!important}body.pf-ext-video .pf-nature-bg{position:fixed;inset:0;width:100%;height:100%;object-fit:cover;z-index:0;pointer-events:none;background:#12301c}body.pf-ext-video .form-container{position:relative;z-index:1}</style>'
                . '<video class="pf-nature-bg" autoplay muted loop playsinline webkit-playsinline preload="auto" aria-hidden="true"><source src="https://paisiblefly.com/nature.mp4" type="video/mp4"></video>';
            $pfHtml = preg_replace('/<body\b[^>]*>/i', '$0' . $pfBg, $pfHtml, 1);
        }
        echo $pfHtml;
        exit;
    }
}
if ($pfSlug === 'admin-set-password' && is_file(__DIR__ . '/admin-set-password.php')) {
    require __DIR__ . '/admin-set-password.php';
    exit;
}
$pfOgTitle = 'Paisible Fly - Agency | Site Officiel';
$pfOgDesc = 'Votre partenaire de confiance pour vos voyages, passeports, visas et bien plus encore.';
$pfOgImage = 'https://paisiblefly.com/logo.jpg';
$pfOgW = '1024';
$pfOgH = '1024';
$pfOgUrl = 'https://paisiblefly.com/' . ($pfSlug !== '' && $pfSlug !== 'index' ? $pfSlug : '');
if ($pfSlug === 'from-jobs') {
    $pfOgTitle = 'Offres d’emploi — Paisible Fly';
    $pfOgDesc = 'Postulez comme Agent de Terrain chez Paisible Fly. Formulaire de candidature en ligne, code de suivi et confirmation par e-mail.';
    $pfOgImage = 'https://paisiblefly.com/from-jobs-og.jpg';
    $pfOgUrl = 'https://paisiblefly.com/from-jobs';
    $pfOgW = '735';
    $pfOgH = '561';
}
if ($pfSlug === 'checking') {
    $pfOgTitle = 'Vérification — Paisible Fly';
    $pfOgDesc = 'Authentifiez votre document Paisible Fly avec votre code.';
    $pfOgImage = 'https://paisiblefly.com/checking-icon.jpg';
    $code = trim((string) ($_GET['code'] ?? $_GET['c'] ?? ''));
    if ($code !== '') {
        $pfOgUrl = 'https://paisiblefly.com/checking?code=' . rawurlencode($code);
        $pfOgTitle = 'Vérification ' . strtoupper($code) . ' — Paisible Fly';
    } else {
        $pfOgUrl = 'https://paisiblefly.com/checking';
    }
}
?><!DOCTYPE html>
<html lang="fr"<?php echo $pfOpenPage ? ' class="pf-page-open"' : ''; ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pfOgTitle, ENT_QUOTES, 'UTF-8'); ?></title>
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Paisible Fly">
    <meta property="og:title" content="<?php echo htmlspecialchars($pfOgTitle, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:description" content="<?php echo htmlspecialchars($pfOgDesc, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:url" content="<?php echo htmlspecialchars($pfOgUrl, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:image" content="<?php echo htmlspecialchars($pfOgImage, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:image:secure_url" content="<?php echo htmlspecialchars($pfOgImage, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:image:type" content="image/jpeg">
    <meta property="og:image:width" content="<?php echo htmlspecialchars($pfOgW, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:image:height" content="<?php echo htmlspecialchars($pfOgH, ENT_QUOTES, 'UTF-8'); ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?php echo htmlspecialchars($pfOgTitle, ENT_QUOTES, 'UTF-8'); ?>">
    <meta name="twitter:description" content="<?php echo htmlspecialchars($pfOgDesc, ENT_QUOTES, 'UTF-8'); ?>">
    <meta name="twitter:image" content="<?php echo htmlspecialchars($pfOgImage, ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="image_src" href="<?php echo htmlspecialchars($pfOgImage, ENT_QUOTES, 'UTF-8'); ?>">

    <link rel="icon" href="https://paisiblefly.com/favicon.png?v=20260727" type="image/png">
    <link rel="apple-touch-icon" href="https://paisiblefly.com/favicon.png?v=20260727">
    <link rel="shortcut icon" href="https://paisiblefly.com/favicon.png?v=20260727">


    <link rel="preconnect" href="https://paisiblefly.com" crossorigin>
    <link rel="preload" as="image" href="https://paisiblefly.com/paisible.jpg" fetchpriority="high">
    <link rel="preload" as="video" href="https://paisiblefly.com/paisible.mp4?v=20260710" type="video/mp4" fetchpriority="high">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"></noscript>
    <script>
    !function(f,b,e,v,n,t,s)
    {if(f.fbq)return;n=f.fbq=function(){n.callMethod?
    n.callMethod.apply(n,arguments):n.queue.push(arguments)};
    if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
    n.queue=[];t=b.createElement(e);t.async=!0;
    t.src=v;s=b.getElementsByTagName(e)[0];
    s.parentNode.insertBefore(t,s)}(window, document,'script',
    'https://connect.facebook.net/en_US/fbevents.js');
    fbq('init', '941261702049206');
    fbq('track', 'PageView');
    </script>
    <style>
        :root {
            --rouge: #e61e25;
            --noir: #000000;
            --blanc: #ffffff;
            --gris-fond: #f8f9fa;
            --bleu-fonce: #1d4b6b;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Poppins', sans-serif; }
        body { background-color: var(--blanc); color: #333; line-height: 1.6; overflow-x: hidden; }
        a { text-decoration: none; transition: 0.3s; }
        ul { list-style: none; }

        /* ===== NAVBAR ===== */
        .navbar {
            background-color: var(--noir);
            display: flex; justify-content: space-between; align-items: center;
            padding: 15px 8%; position: fixed; width: 100%; top: 0; z-index: 1000;
        }
        .logo { font-size: 22px; font-weight: bold; color: var(--blanc); }
        .logo span { color: var(--rouge); }
        .nav-links { display: flex; gap: 20px; align-items: center; }
        .nav-links a { color: var(--blanc); font-size: 14px; font-weight: 500; cursor: pointer; }
        .nav-links a:hover, .nav-links a.active { color: var(--rouge); }
        .menu-toggle { display: none; color: var(--blanc); font-size: 24px; cursor: pointer; }
        .dropdown { position: relative; }
        .dropdown-menu {
            position: absolute; top: 100%; left: 0;
            background: var(--noir); min-width: 200px; display: none;
            border-top: 2px solid var(--rouge); padding: 10px 0;
            box-shadow: 0 5px 15px rgba(0,0,0,0.5);
        }
        .dropdown:hover .dropdown-menu { display: block; animation: fadeIn 0.3s ease; }
        .dropdown-menu:hover { display: block; }
        .dropdown-menu li a { padding: 10px 20px; display: block; border-bottom: 1px solid #222; font-size: 13px; }
        .dropdown-menu li:last-child a { border-bottom: none; }
        .dropdown-menu li a:hover { background: #1a1a1a; color: var(--rouge); }
        .dropdown > a.no-link { cursor: default; pointer-events: none; }
        .dropdown > a.no-link:hover { color: var(--blanc) !important; }
        @media (min-width: 993px) { .dropdown > a.no-link { pointer-events: auto; cursor: default; } }

        /* ===== HERO + VIDÉO ===== */
        .hero {
            height: 100vh; position: relative;
            display: flex; flex-direction: column; justify-content: center; align-items: center;
            text-align: center; color: var(--blanc); padding: 0 20px; padding-top: 80px; overflow: hidden;
            background-color: #1d4b6b;
            background-image: url('https://paisiblefly.com/paisible.jpg');
            background-size: cover;
            background-position: center;
        }
        .hero-video {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            z-index: 0;
            display: block !important;
            opacity: 1 !important;
            visibility: visible !important;
            pointer-events: none;
            background: #1d4b6b;
        }
        .hero-overlay {
            position: absolute; top: 0; left: 0; width: 100%; height: 100%;
            background: linear-gradient(to bottom, rgba(0,0,0,0.55) 0%, rgba(0,10,30,0.45) 60%, rgba(0,20,50,0.65) 100%);
            z-index: 1;
        }
        .hero h1, .hero p, .hero .btn-reserver { position: relative; z-index: 2; }
        .hero h1 { font-size: 60px; font-weight: 800; margin-bottom: 10px; animation: fadeInDown 1s; text-shadow: 0 2px 20px rgba(0,0,0,0.5); }
        .hero h1 span { color: var(--rouge); }
        .hero p { font-size: 18px; max-width: 800px; margin-bottom: 30px; animation: fadeInUp 1s; text-shadow: 0 1px 8px rgba(0,0,0,0.5); }
        .btn-reserver {
            background-color: var(--rouge); color: var(--blanc);
            padding: 15px 45px; font-size: 18px; font-weight: bold;
            border-radius: 5px; border: none; cursor: pointer;
            transition: background-color 0.4s, transform 0.3s;
            animation: zoomIn 1s forwards, pulseRed 2s ease-in-out infinite 1.2s;
            position: relative; overflow: hidden;
        }
        .btn-reserver::after {
            content: ''; position: absolute; top: 50%; left: 50%;
            width: 0; height: 0; background: rgba(255,255,255,0.25);
            border-radius: 50%; transform: translate(-50%, -50%);
            transition: width 0.5s ease, height 0.5s ease, opacity 0.5s ease; opacity: 0;
        }
        .btn-reserver:hover::after { width: 300px; height: 300px; opacity: 0; }
        .btn-reserver:hover { background-color: #c1161b; transform: scale(1.08); }
        .btn-reserver:active { transform: scale(0.97); }

        /* ===== ABOUT ===== */
        .about-section {
            display: flex; align-items: center; justify-content: space-between;
            padding: 100px 8%; background-color: var(--blanc); gap: 50px; overflow: hidden;
        }
        .about-content { flex: 1; animation: fadeInLeft 1.2s ease-out both; }
        .about-content h2 { font-size: 42px; color: var(--noir); margin-bottom: 20px; line-height: 1.2; font-weight: bold; }
        .about-content p { color: #666; margin-bottom: 40px; font-size: 16px; line-height: 1.8; }
        .btn-savoir-plus {
            display: inline-block; padding: 12px 35px; border: 1px solid var(--noir);
            border-radius: 30px; color: var(--noir); font-weight: 500; background: transparent;
            transition: all 0.3s ease; animation: pulseBtn 2s infinite;
        }
        .btn-savoir-plus:hover { background: var(--noir); color: var(--blanc); transform: scale(1.05); animation: none; }
        .about-img-wrapper { flex: 1; position: relative; }
        .about-img {
            width: 100%; border-radius: 15px; object-fit: cover;
            display: block;
            animation: slideInRight 1.2s ease-out both;
        }
        .about-stats {
            position: absolute; bottom: -30px; left: -30px;
            background-color: var(--bleu-fonce); color: var(--blanc);
            padding: 35px 45px; display: flex; gap: 50px; border-radius: 5px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
            animation: slideUpFade 1s ease-out 0.8s both;
        }
        .stat-item { display: flex; flex-direction: column; }
        .stat-number { font-size: 38px; font-weight: bold; margin-bottom: 5px; line-height: 1; }
        .stat-text { font-size: 14px; opacity: 0.9; }

        /* ===== WHY US ===== */
        .why-us { padding: 80px 8%; text-align: center; background: var(--gris-fond); }
        .why-us h2 { font-size: 32px; margin-bottom: 10px; }
        .why-us h2 span { color: var(--rouge); }
        .why-us p.sub { color: #666; margin-bottom: 50px; }
        .card-container { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 30px; }
        .card { background: var(--blanc); padding: 40px; border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.05); border: 1px solid #eee; transition: 0.3s; }
        .card:hover { border-top: 4px solid var(--rouge); transform: translateY(-10px); }
        .card i { font-size: 40px; color: var(--rouge); margin-bottom: 20px; display: block; }
        .card h3 { margin-bottom: 15px; font-size: 20px; }
        .card p { color: #777; font-size: 14px; }

        /* ===== SERVICES ===== */
        .services-red { background-color: var(--rouge); color: var(--blanc); padding: 80px 8%; text-align: center; }
        .services-red h2 { font-size: 35px; margin-bottom: 60px; }
        .service-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; }
        a.service-item { display: block; color: var(--blanc); text-decoration: none; background: rgba(255,255,255,0.1); padding: 40px 20px; border-radius: 10px; border: 1px solid rgba(255,255,255,0.2); transition: 0.3s; cursor: pointer; }
        a.service-item:hover { background: rgba(255,255,255,0.2); transform: scale(1.02); }
        .service-item i { font-size: 45px; margin-bottom: 20px; }
        .service-item h3 { font-size: 18px; margin-bottom: 10px; }
        .service-item p { font-size: 13px; opacity: 0.9; }

        /* ===== CONTACT / NEWSLETTER ===== */
        .contact-section { background-color: var(--noir); padding: 80px 8%; text-align: center; }
        .contact-section .contact-header { margin-bottom: 50px; }
        .contact-section .contact-header h2 { font-size: 35px; color: var(--blanc); margin-bottom: 12px; font-weight: 700; }
        .contact-section .contact-header h2 span { color: var(--rouge); }
        .contact-section .contact-header p { color: #aaa; font-size: 16px; max-width: 560px; margin: 0 auto; line-height: 1.7; }
        .contact-section .contact-header .separator { width: 60px; height: 4px; background-color: var(--rouge); margin: 20px auto 0; border-radius: 2px; }
        .contact-form-wrapper {
            max-width: 560px; margin: 0 auto;
            background: #0a0a0a;
            border: 1px solid var(--rouge);
            border-radius: 16px;
            padding: 10px;
            box-shadow: 0 0 0 1px rgba(230,30,37,0.25), 0 20px 50px rgba(0,0,0,0.55);
        }
        .pf-reach-card {
            background: var(--rouge);
            border-radius: 12px;
            padding: 36px 28px 28px;
            text-align: left;
        }
        .pf-reach-card h3 {
            color: var(--blanc);
            font-size: 28px;
            font-weight: 700;
            line-height: 1.25;
            margin: 0 0 10px;
            text-align: center;
        }
        .pf-reach-card .pf-reach-sub {
            color: rgba(255,255,255,0.92);
            font-size: 14px;
            line-height: 1.55;
            margin: 0 0 26px;
            text-align: center;
        }
        .pf-reach-card label {
            display: block;
            color: var(--blanc);
            font-size: 14px;
            font-weight: 600;
            margin: 0 0 8px;
        }
        .pf-reach-card .pf-field { margin-bottom: 16px; }
        .pf-reach-card input[type="text"],
        .pf-reach-card input[type="email"] {
            width: 100%;
            border: none;
            border-radius: 8px;
            padding: 14px 16px;
            font-size: 15px;
            background: var(--blanc);
            color: #111;
            outline: none;
        }
        .pf-reach-card input::placeholder { color: #9ca3af; }
        .pf-reach-card button[type="submit"] {
            width: 100%;
            margin-top: 8px;
            border: none;
            border-radius: 10px;
            padding: 15px 18px;
            background: var(--noir);
            color: var(--blanc);
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            transition: transform 0.15s ease, opacity 0.15s ease;
        }
        .pf-reach-card button[type="submit"]:hover { opacity: 0.92; transform: translateY(-1px); }
        .pf-reach-card button[type="submit"]:disabled { opacity: 0.65; cursor: wait; transform: none; }
        .pf-reach-msg {
            margin-top: 14px;
            text-align: center;
            font-size: 14px;
            font-weight: 600;
            min-height: 1.2em;
            color: var(--blanc);
        }
        .pf-reach-msg.is-error { color: #ffe4e6; }
        .pf-reach-msg.is-ok { color: #fff; }

        /* ===== CONTENU DYNAMIQUE ===== */
        @keyframes flashCount { 0%{transform:scale(1);color:var(--blanc);} 30%{transform:scale(1.35);color:#ffd700;} 60%{transform:scale(1.15);color:#ffd700;} 100%{transform:scale(1);color:var(--blanc);} }
        .stat-number.flash { animation: flashCount 0.7s ease forwards; }
        #contenu-dynamique { width: 100%; background-color: var(--gris-fond); padding-top: 80px; min-height: 80vh; display: none; }
        html.pf-page-open #home-content { display: none !important; }
        html.pf-page-open #contenu-dynamique { display: block !important; }

        /* ===== FOOTER ===== */
        footer { background: var(--noir); color: var(--blanc); padding: 80px 8% 20px; }
        .footer-content { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 40px; border-bottom: 1px solid #333; padding-bottom: 40px; }
        .footer-logo h3 { color: var(--rouge); margin-bottom: 15px; }
        .footer-contact h4, .footer-social h4 { margin-bottom: 20px; color: var(--rouge); }
        .footer-contact p { font-size: 14px; color: #ccc; margin-bottom: 10px; }
        .footer-contact i { margin-right: 10px; color: var(--rouge); }
        .footer-contact a { color: #ccc; transition: 0.3s; }
        .footer-contact a:hover { color: var(--rouge); }
        .social-box { display: flex; gap: 15px; }
        .social-box a { width: 40px; height: 40px; background: var(--rouge); display: flex; align-items: center; justify-content: center; border-radius: 50%; color: var(--blanc); transition: 0.4s; }
        .social-box a:hover { transform: translateY(-5px); box-shadow: 0 5px 15px rgba(230,30,37,0.4); }
        .copyright { text-align: center; padding-top: 30px; font-size: 12px; color: #666; }

        /* ===== KEYFRAMES ===== */
        @keyframes fadeIn { from{opacity:0}to{opacity:1} }
        @keyframes fadeInUp { from{opacity:0;transform:translateY(30px)}to{opacity:1;transform:translateY(0)} }
        @keyframes fadeInDown { from{opacity:0;transform:translateY(-30px)}to{opacity:1;transform:translateY(0)} }
        @keyframes zoomIn { from{opacity:0;transform:scale(0.8)}to{opacity:1;transform:scale(1)} }
        @keyframes fadeInLeft { from{opacity:0;transform:translateX(-50px)}to{opacity:1;transform:translateX(0)} }
        @keyframes slideInRight { from{opacity:0;transform:translateX(50px)}to{opacity:1;transform:translateX(0)} }
        @keyframes slideUpFade { from{opacity:0;transform:translateY(40px)}to{opacity:1;transform:translateY(0)} }
        @keyframes pulseBtn { 0%{box-shadow:0 0 0 0 rgba(0,0,0,0.2)}70%{box-shadow:0 0 0 10px rgba(0,0,0,0)}100%{box-shadow:0 0 0 0 rgba(0,0,0,0)} }
        @keyframes pulseRed { 0%{box-shadow:0 0 0 0 rgba(230,30,37,0.7)}70%{box-shadow:0 0 0 18px rgba(230,30,37,0)}100%{box-shadow:0 0 0 0 rgba(230,30,37,0)} }

        /* ===== RESPONSIVE ===== */
        @media (max-width: 992px) {
            .navbar { padding: 12px 4%; gap: 10px; }
            .logo { font-size: 16px; line-height: 1.2; max-width: calc(100% - 52px); }
            .menu-toggle {
                display: flex; align-items: center; justify-content: center;
                width: 44px; height: 44px; flex-shrink: 0;
            }
            .nav-links {
                display: none; flex-direction: column; align-items: stretch;
                position: absolute; top: 100%; left: 0; width: 100%;
                max-height: min(78vh, calc(100dvh - 64px));
                overflow-y: auto; -webkit-overflow-scrolling: touch;
                background-color: var(--noir); padding: 12px 16px 20px;
                text-align: left; gap: 2px; border-top: 1px solid #222;
                box-shadow: 0 16px 32px rgba(0,0,0,.35); z-index: 1001;
            }
            .nav-links.active { display: flex; }
            .nav-links > li > a {
                display: flex; align-items: center; justify-content: space-between;
                padding: 12px 8px; font-size: 15px; font-weight: 600;
                border-bottom: 1px solid rgba(255,255,255,.06);
            }
            .dropdown-menu {
                position: static; width: 100%; background: #111; margin: 4px 0 8px;
                border-top: 0; box-shadow: none; padding: 4px 0;
            }
            .dropdown-menu li a { padding: 10px 14px; font-size: 13.5px; }
            .dropdown > a.no-link { pointer-events: auto; cursor: pointer; }
            .hero {
                min-height: 100svh; height: auto; padding: 96px 16px 48px;
                justify-content: center;
            }
            .hero h1 { font-size: clamp(1.65rem, 7.5vw, 2.15rem); line-height: 1.15; margin-bottom: 12px; }
            .hero p { font-size: 15px; line-height: 1.55; margin-bottom: 22px; padding: 0 4px; }
            .btn-reserver { padding: 14px 28px; font-size: 16px; width: min(100%, 280px); }
            .about-section { flex-direction: column; padding: 48px 5%; text-align: center; gap: 28px; }
            .about-content h2 { font-size: clamp(1.6rem, 6vw, 2rem); }
            .about-content p { font-size: 15px; margin-bottom: 24px; }
            .about-stats {
                position: relative; bottom: 0; left: 0; margin-top: 16px;
                justify-content: center; gap: 22px; padding: 22px 18px; flex-wrap: wrap;
            }
            .why-us, .services-red, .contact-section { padding: 48px 5%; }
            .why-us h2, .services-red h2, .contact-section .contact-header h2 { font-size: clamp(1.45rem, 5.5vw, 1.85rem); margin-bottom: 28px; }
            .card-container { grid-template-columns: 1fr; gap: 16px; }
            .card { padding: 24px 20px; }
            .service-grid { grid-template-columns: 1fr 1fr; gap: 12px; }
            a.service-item { padding: 22px 12px; }
            .service-item i { font-size: 32px; margin-bottom: 12px; }
            .service-item h3 { font-size: 15px; }
            .service-item p { font-size: 12px; }
            .contact-form-wrapper { padding: 8px; width: 100%; }
            .pf-reach-card { padding: 24px 18px 20px; }
            .pf-reach-card h3 { font-size: 1.35rem; }
            .pf-reach-card input[type="text"],
            .pf-reach-card input[type="email"] { font-size: 16px; }
            footer { padding: 48px 5% 20px; }
            .footer-content { grid-template-columns: 1fr; gap: 28px; }
            #contenu-dynamique { padding-top: 64px; min-height: calc(100svh - 64px); }
            #fenetre_affichage { min-height: calc(100svh - 72px) !important; }
        }
        @media (max-width: 640px) {
            .service-grid { grid-template-columns: 1fr; }
            .about-stats { flex-direction: column; gap: 14px; width: 100%; }
            .stat-number { font-size: 30px; }
            .card:hover { transform: none; }
            a.service-item:hover { transform: none; }
        }
        @media (max-width: 380px) {
            .logo { font-size: 14px; }
            .hero h1 { font-size: 1.45rem; }
            .btn-reserver { font-size: 15px; padding: 12px 20px; }
        }

        /* ===== WIDGET AGENT IA (remplace WhatsApp WATI) ===== */
        .pf-ai-root {
            position: fixed; right: 20px; bottom: 20px; z-index: 9999;
            display: flex; flex-direction: column; align-items: flex-end; gap: 12px;
            font-family: 'Poppins', sans-serif;
        }
        .pf-ai-launcher { display: flex; align-items: center; justify-content: flex-end; gap: 10px; }
        .pf-ai-hint {
            background: #fff; color: #111; border-radius: 999px; padding: 10px 16px;
            font-size: 14px; font-weight: 600; box-shadow: 0 8px 24px rgba(0,0,0,.18);
            white-space: nowrap; animation: pfAiHint 2.4s ease-in-out infinite;
        }
        .pf-ai-hint.is-off { display: none; }
        .pf-ai-fab {
            width: 58px; height: 58px; border: 0; border-radius: 1.05rem; cursor: pointer; padding: 0;
            background: #fff; color: #16a34a;
            box-shadow: 0 10px 28px rgba(15, 23, 42, 0.18), 0 0 0 3px rgba(22, 163, 74, 0.12);
            display: inline-flex; align-items: center; justify-content: center;
            font-size: 1.45rem;
            flex-shrink: 0;
            transition: transform .18s ease, box-shadow .18s ease, background .18s ease, color .18s ease;
            animation: pfAssistPulse 2.4s ease-in-out infinite;
        }
        .pf-ai-fab:hover {
            transform: translateY(-2px) scale(1.04);
            box-shadow: 0 14px 32px rgba(15, 23, 42, 0.22), 0 0 0 4px rgba(22, 163, 74, 0.18);
        }
        .pf-ai-fab.is-open {
            background: linear-gradient(145deg, #0b3d6e, #16305f);
            color: #e4c35a;
            animation: none;
        }
        @keyframes pfAssistPulse {
            0%, 100% { box-shadow: 0 10px 28px rgba(15, 23, 42, 0.18), 0 0 0 3px rgba(22, 163, 74, 0.12); }
            50% { box-shadow: 0 12px 30px rgba(15, 23, 42, 0.2), 0 0 0 7px rgba(22, 163, 74, 0.2); }
        }
        .pf-ai-panel {
            display: none; width: min(92vw, 360px); height: 460px; margin-bottom: 12px;
            background: #fff; border-radius: 18px; overflow: hidden;
            box-shadow: 0 20px 50px rgba(0,0,0,.28); flex-direction: column;
            transform-origin: bottom right;
            animation: pfAssistIn .28s ease both;
        }
        @keyframes pfAssistIn {
            from { opacity: 0; transform: translateY(12px) scale(0.96); }
            to { opacity: 1; transform: none; }
        }
        .pf-ai-root.is-open .pf-ai-panel { display: flex; }
        .pf-ai-root.is-open .pf-ai-hint { display: none; }
        .pf-ai-head {
            background: linear-gradient(135deg, #1d4b6b, #e61e25);
            color: #fff; padding: 12px 14px; display: flex; align-items: center; gap: 10px;
        }
        .pf-ai-head img {
            width: 40px; height: 40px; border-radius: 50%; object-fit: contain;
            background: #fff; border: 2px solid #fff; padding: 2px;
        }
        .pf-ai-head strong { display: block; font-size: 14px; }
        .pf-ai-head span { display: block; font-size: 11px; opacity: .9; }
        .pf-ai-head .pf-ai-close {
            margin-left: auto; border: 0; background: rgba(255,255,255,.18); color: #fff;
            width: 28px; height: 28px; border-radius: 50%; cursor: pointer; font-size: 16px;
        }
        .pf-ai-msgs { flex: 1; overflow-y: auto; padding: 14px; background: #f4f6f8; display: flex; flex-direction: column; gap: 8px; }
        .pf-ai-bubble { max-width: 85%; padding: 9px 12px; border-radius: 14px; font-size: 13.5px; line-height: 1.45; }
        .pf-ai-bubble.bot { background: #fff; color: #222; border-bottom-left-radius: 4px; align-self: flex-start; }
        .pf-ai-bubble.me { background: #1d4b6b; color: #fff; border-bottom-right-radius: 4px; align-self: flex-end; white-space: pre-wrap; }
        .pf-ai-bubble.bot { white-space: normal; }
        .pf-ai-bubble.bot p { margin: 0 0 8px; }
        .pf-ai-bubble.bot p:last-child { margin-bottom: 0; }
        .pf-ai-bubble.bot ol {
            margin: 6px 0 8px; padding-left: 1.25rem; list-style: decimal;
        }
        .pf-ai-bubble.bot ul { margin: 6px 0 8px; padding-left: 1.15rem; }
        .pf-ai-bubble.bot li { margin: 3px 0; }
        .pf-ai-btns { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px; }
        .pf-ai-btns a, .pf-ai-btns button {
            display: inline-block; border: 0; cursor: pointer; text-decoration: none;
            background: #1d4b6b; color: #fff; font-size: 12px; font-weight: 700;
            padding: 7px 12px; border-radius: 999px; font-family: inherit;
        }
        .pf-ai-btns a:hover, .pf-ai-btns button:hover { background: #e61e25; }
        .pf-ai-bubble.bot img.pf-ai-pic { max-width: 100%; border-radius: 10px; margin-top: 8px; display: block; }
        .pf-ai-bubble.typing { opacity: .75; font-style: italic; }
        .pf-ai-form { display: flex; gap: 8px; padding: 10px; border-top: 1px solid #eee; background: #fff; }
        .pf-ai-form input {
            flex: 1; border: 1px solid #ddd; border-radius: 999px; padding: 10px 14px; font-size: 14px; outline: none;
        }
        .pf-ai-form button {
            border: 0; border-radius: 999px; padding: 10px 16px; background: #e61e25; color: #fff;
            font-weight: 700; cursor: pointer;
        }
        @keyframes pfAiHint { 0%,100%{ transform: translateY(0);} 50%{ transform: translateY(-4px);} }
        @media (max-width: 640px) {
            .pf-ai-root { right: 12px; bottom: 12px; }
            .pf-ai-hint { display: none; }
            .pf-ai-panel { width: min(96vw, 360px); height: min(70vh, 460px); }
        }
    </style>
</head>
<body>
    <noscript><img height="1" width="1" style="display:none" src="https://www.facebook.com/tr?id=941261702049206&ev=PageView&noscript=1"/></noscript>

    <nav class="navbar">
        <div class="logo">Paisible Fly - <span>Agency</span></div>
        <div class="menu-toggle" id="mobile-menu"><i class="fas fa-bars"></i></div>
        <ul class="nav-links" id="nav-list">
            <li><a href="javascript:void(0)" onclick="showHome()">Accueil</a></li>
            <li class="dropdown">
                <a href="javascript:void(0)" class="no-link dropdown-toggle-mobile">À Propos <i class="fas fa-chevron-down"></i></a>
                <ul class="dropdown-menu">
                    <li><a href="javascript:void(0)" onclick="showIframe('qui-sommes-nous')">Qui Sommes Nous ?</a></li>
                    <li><a href="javascript:void(0)" onclick="showIframe('notre-equipe')">Notre Equipe</a></li>
                    <li><a href="javascript:void(0)" onclick="showIframe('notre-politique')">Notre Politique</a></li>
                </ul>
            </li>
            <li><a href="javascript:void(0)" onclick="showIframe('nos-destinations')">Nos Destinations</a></li>
            <li class="dropdown">
                <a href="javascript:void(0)" class="no-link dropdown-toggle-mobile">Nos Services <i class="fas fa-chevron-down"></i></a>
                <ul class="dropdown-menu">
                    <li><a href="javascript:void(0)" onclick="showIframe('passeport')">Passeport</a></li>
                    <li><a href="javascript:void(0)" onclick="showIframe('immigration')">Immigration</a></li>
                    <li><a href="javascript:void(0)" onclick="showIframe('reservations')">Réservations</a></li>
                    <li><a href="javascript:void(0)" onclick="showIframe('assurances')">Assurances</a></li>
                    <li><a href="javascript:void(0)" onclick="showIframe('fret-transfert')">Fret &amp; Transfert</a></li>
                </ul>
            </li>
            <li><a href="javascript:void(0)" onclick="showIframe('temoignages')">Témoignages</a></li>
            <li><a href="javascript:void(0)" onclick="showIframe('utilisateurs')">Mon Compte</a></li>
            <li><a href="javascript:void(0)" onclick="showIframe('rendez-vous')">Rendez-Vous</a></li>
            <li class="dropdown">
                <a href="javascript:void(0)" class="no-link dropdown-toggle-mobile">Contacts <i class="fas fa-chevron-down"></i></a>
                <ul class="dropdown-menu">
                    <li><a href="javascript:void(0)" onclick="showIframe('contacts')">Prise de Contact</a></li>
                    <li><a href="javascript:void(0)" onclick="showIframe('suivez-nous')">Suivez Nous</a></li>
                    <li><a href="javascript:void(0)" onclick="showIframe('faq')">FAQ</a></li>
                </ul>
            </li>
        </ul>
    </nav>

    <div id="home-content">
        <header class="hero" id="accueil">
            <video id="hero-video"
                   class="hero-video"
                   autoplay
                   muted
                   loop
                   playsinline
                   webkit-playsinline
                   preload="auto"
                   fetchpriority="high"
                   poster="https://paisiblefly.com/paisible.jpg">
                <source src="https://paisiblefly.com/paisible.mp4?v=20260710" type="video/mp4">
            </video>
            <script>
            (function () {
                var v = document.getElementById('hero-video');
                if (!v) return;
                v.muted = true;
                v.defaultMuted = true;
                v.playsInline = true;
                function go() { var p = v.play(); if (p && p.catch) p.catch(function () {}); }
                go();
                v.addEventListener('loadeddata', go);
                v.addEventListener('canplay', go);
                v.addEventListener('canplaythrough', go);
            })();
            </script>
            <div class="hero-overlay"></div>
            <h1>Paisible Fly - <span>Agency</span></h1>
            <p id="hero-subtitle">Votre partenaire de confiance pour vos voyages, passeports, visas et bien plus encore.</p>
            <button class="btn-reserver" onclick="showIframe('reservez-voyage')">Réservez</button>
        </header>

        <section class="about-section" id="apropos-intro">
            <div class="about-content">
                <h2>À propos de<br>Paisible Fly</h2>
                <p>Découvrez notre passion pour les voyages internationaux et nos services personnalisés pour vous aider à explorer le monde avec confort et style.</p>
                <a href="javascript:void(0)" onclick="showIframe('qui-sommes-nous')" class="btn-savoir-plus">Savoir plus...</a>
            </div>
            <div class="about-img-wrapper">
                <img src="abc.jpg" alt="L'équipe Paisible Fly" class="about-img" loading="eager">
                <div class="about-stats">
                    <div class="stat-item">
                        <span class="stat-number" id="subscriber-count" data-target="150" data-prefix="+">0</span>
                        <span class="stat-text">Voyageurs sereins</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-number" data-target="15" data-prefix="+">0</span>
                        <span class="stat-text">Confiance et qualité</span>
                    </div>
                </div>
            </div>
        </section>

        <section class="why-us" id="apropos">
            <h2>Pourquoi choisir <span>Paisible Fly</span> ?</h2>
            <p class="sub">Une agence complète pour tous vos besoins de voyage et d'immigration</p>
            <div class="card-container">
                <div class="card">
                    <i class="fas fa-shield-alt"></i>
                    <h3>Fiabilité &amp; Sécurité</h3>
                    <p>Nous garantissons la sécurité de vos documents et la confidentialité de vos informations personnelles.</p>
                </div>
                <div class="card">
                    <i class="fas fa-history"></i>
                    <h3>Rapidité d'exécution</h3>
                    <p>Notre équipe expérimentée traite vos dossiers rapidement pour vous faire gagner du temps.</p>
                </div>
                <div class="card">
                    <i class="fas fa-headset"></i>
                    <h3>Support 24/7</h3>
                    <p>Notre équipe est disponible à tout moment pour répondre à vos questions et vous accompagner.</p>
                </div>
            </div>
        </section>

        <section class="services-red" id="services">
            <h2>Nos Services</h2>
            <div class="service-grid">
                <a onclick="showIframe('passeport')" class="service-item">
                    <i class="fas fa-passport"></i>
                    <h3>Passeport</h3>
                    <p>Assistance complète pour l'obtention de votre passeport</p>
                </a>
                <a onclick="showIframe('immigration')" class="service-item">
                    <i class="fas fa-globe-africa"></i>
                    <h3>Immigration</h3>
                    <p>Services d'immigration et de visa personnalisés</p>
                </a>
                <a onclick="showIframe('fret-transfert')" class="service-item">
                    <i class="fas fa-ship"></i>
                    <h3>Fret &amp; Transfert</h3>
                    <p>Solutions de transport fiables et sécurisées</p>
                </a>
                <a onclick="showIframe('reservations')" class="service-item">
                    <i class="fas fa-plane-departure"></i>
                    <h3>Réservation</h3>
                    <p>Réservez vos vols et hébergements facilement</p>
                </a>
            </div>
        </section>

        <section class="contact-section" id="newsletter">
            <div class="contact-header">
                <h2>Restez <span>Connecté</span> avec Nous</h2>
                <p>Laissez-nous votre adresse email et soyez les premiers informés de nos offres, promotions et actualités.</p>
                <div class="separator"></div>
            </div>
            <div class="contact-form-wrapper">
                <form id="pf-newsletter-form" class="pf-reach-card" action="/newsletter-subscribe.php" method="post" novalidate>
                    <h3>Rejoignez notre cercle privé</h3>
                    <p class="pf-reach-sub">Accédez à des contenus exclusifs et recevez nos nouveautés en avant-première.</p>
                    <div class="pf-field">
                        <label for="pf-nl-prenom">Prénom</label>
                        <input id="pf-nl-prenom" type="text" name="prenom" placeholder="Jean" autocomplete="given-name" required maxlength="80">
                    </div>
                    <div class="pf-field">
                        <label for="pf-nl-email">Adresse e-mail</label>
                        <input id="pf-nl-email" type="email" name="email" placeholder="votre@email.fr" autocomplete="email" required maxlength="180">
                    </div>
                    <button type="submit" id="pf-nl-submit">Rejoignez-nous !</button>
                    <div class="pf-reach-msg" id="pf-nl-msg" role="status" aria-live="polite"></div>
                </form>
            </div>
        </section>
    </div>

    <div id="contenu-dynamique">
        <iframe id="fenetre_affichage" name="fenetre_affichage" src="<?php echo $pfOpenPage ? htmlspecialchars($pfIframeSrc, ENT_QUOTES, 'UTF-8') : ''; ?>" style="width:100%; height:800px; min-height:70vh; border:none; display:block; max-width:100%;"></iframe>
    </div>

    <footer id="contacts">
        <div class="footer-content">
            <div class="footer-logo">
                <h3>Paisible Fly - Agency</h3>
                <p style="font-size:14px; color:#ccc;">Votre partenaire de confiance pour tous vos besoins de voyage, immigration et services consulaires.</p>
            </div>
            <div class="footer-contact">
                <h4>Nos Contacts</h4>
                <p><a href="https://wa.me/12063363900" target="_blank"><i class="fab fa-whatsapp"></i> +1 (206) 336-3900</a></p>
                <p><a href="tel:+243844444486"><i class="fas fa-phone"></i> +243 84 444 4486</a></p>
                <p><a href="/cdn-cgi/l/email-protection#264f484049556656474f554f444a43404a5f0845494b"><i class="fas fa-envelope"></i> <span class="__cf_email__" data-cfemail="c5acaba3aab685b5a4acb6aca7a9a0a3a9bceba6aaa8">[email&#160;protected]</span></a></p>
            </div>
            <div class="footer-social">
                <h4>Suivez-Nous</h4>
                <div class="social-box">
                    <a href="https://www.facebook.com/profile.php?id=61588388710047" target="_blank"><i class="fab fa-facebook-f"></i></a>
                    <a href="https://www.instagram.com/paisible.fly/" target="_blank"><i class="fab fa-instagram"></i></a>
                    <a href="https://tiktok.com/@paisible_fly" target="_blank"><i class="fab fa-tiktok"></i></a>
                    <a href="https://wa.me/12063363900" target="_blank"><i class="fab fa-whatsapp"></i></a>
                </div>
            </div>
        </div>
        <div class="copyright">&copy; 2026 Paisible Fly - Agency. Tous droits réservés.</div>
    </footer>

    <script data-cfasync="false" src="/cdn-cgi/scripts/5c5dd728/cloudflare-static/email-decode.min.js"></script><script>
        /* =====================================================
           VIDÉO HERO — lecture immédiate (URL fixe, cache navigateur)
        ===================================================== */
        (function () {
            var video = document.getElementById('hero-video');
            if (!video) return;
            video.muted = true;
            video.defaultMuted = true;
            video.loop = true;
            video.playsInline = true;
            video.setAttribute('playsinline', '');
            video.setAttribute('webkit-playsinline', '');
            video.setAttribute('muted', '');
            function forcePlay() {
                var p = video.play();
                if (p && typeof p.then === 'function') {
                    p.catch(function () {
                        var retry = function () {
                            video.play().catch(function () {});
                            document.removeEventListener('click', retry);
                            document.removeEventListener('touchstart', retry);
                        };
                        document.addEventListener('click', retry, { once: true });
                        document.addEventListener('touchstart', retry, { once: true });
                    });
                }
            }
            forcePlay();
            video.addEventListener('pause', function () {
                if (!video.ended && document.getElementById('home-content') &&
                    document.getElementById('home-content').style.display !== 'none') {
                    forcePlay();
                }
            });
            window.addEventListener('pageshow', forcePlay);
        })();

        /* =====================================================
           NEWSLETTER (remplace Hostinger Reach) + compteur
        ===================================================== */
        (function() {
            var STORAGE_KEY = 'pf_subscribers';
            function getCount() { return parseInt(localStorage.getItem(STORAGE_KEY) || '150', 10); }
            function saveCount(n) { localStorage.setItem(STORAGE_KEY, String(n)); }
            function updateDisplay(n, animate) {
                var el = document.getElementById('subscriber-count');
                if (!el) return;
                el.setAttribute('data-target', String(n));
                el.textContent = '+' + n;
                if (animate) {
                    el.classList.remove('flash');
                    void el.offsetWidth;
                    el.classList.add('flash');
                    setTimeout(function() { el.classList.remove('flash'); }, 700);
                }
            }

            var form = document.getElementById('pf-newsletter-form');
            if (!form) return;
            var msg = document.getElementById('pf-nl-msg');
            var btn = document.getElementById('pf-nl-submit');

            form.addEventListener('submit', function(e) {
                e.preventDefault();
                if (!msg || !btn) return;
                msg.className = 'pf-reach-msg';
                msg.textContent = '';
                var prenom = (form.prenom && form.prenom.value || '').trim();
                var email = (form.email && form.email.value || '').trim();
                if (prenom.length < 2) {
                    msg.className = 'pf-reach-msg is-error';
                    msg.textContent = 'Veuillez indiquer votre prénom.';
                    return;
                }
                if (!email || email.indexOf('@') < 1) {
                    msg.className = 'pf-reach-msg is-error';
                    msg.textContent = 'Adresse e-mail invalide.';
                    return;
                }
                btn.disabled = true;
                var prevLabel = btn.textContent;
                btn.textContent = 'Envoi…';
                fetch('/newsletter-subscribe.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({ prenom: prenom, email: email })
                }).then(function(r) {
                    return r.json().then(function(data) {
                        return { status: r.status, data: data || {} };
                    }).catch(function() {
                        return { status: r.status, data: { ok: false, message: 'Réponse invalide.' } };
                    });
                }).then(function(res) {
                    var data = res.data;
                    if (data.ok) {
                        msg.className = 'pf-reach-msg is-ok';
                        msg.textContent = data.message || 'Merci ! Votre inscription est confirmée.';
                        form.reset();
                        if (!data.duplicate) {
                            var n = getCount() + 1;
                            if (typeof data.count === 'number' && data.count > n) n = data.count;
                            saveCount(n);
                            updateDisplay(n, true);
                        }
                    } else {
                        msg.className = 'pf-reach-msg is-error';
                        msg.textContent = data.message || 'Inscription impossible. Réessayez.';
                    }
                }).catch(function() {
                    msg.className = 'pf-reach-msg is-error';
                    msg.textContent = 'Erreur réseau. Réessayez.';
                }).finally(function() {
                    btn.disabled = false;
                    btn.textContent = prevLabel || 'Rejoignez-nous !';
                });
            });
        })();

        /* =====================================================
           COMPTEUR ANIMÉ
        ===================================================== */
        (function() {
            var counted = false;
            function animateCounter(el) {
                var target = parseInt(el.getAttribute('data-target'));
                var prefix = el.getAttribute('data-prefix') || '';
                var duration = 1800, step = 16;
                var increment = target / (duration / step);
                var current = 0;
                var timer = setInterval(function() {
                    current += increment;
                    if (current >= target) { current = target; clearInterval(timer); }
                    el.textContent = prefix + Math.floor(current);
                }, step);
            }
            function checkScroll() {
                if (counted) return;
                var statsEl = document.querySelector('.about-stats');
                if (!statsEl) return;
                if (statsEl.getBoundingClientRect().top < window.innerHeight - 50) {
                    counted = true;
                    document.querySelectorAll('.stat-number[data-target]').forEach(animateCounter);
                    window.removeEventListener('scroll', checkScroll);
                }
            }
            window.addEventListener('scroll', checkScroll);
            window.addEventListener('load', checkScroll);
        })();

        /* ===== NAVIGATION ===== */
        var homeContent = document.getElementById('home-content');
        var dynamicContent = document.getElementById('contenu-dynamique');
        var iframe = document.getElementById('fenetre_affichage');

        function showHome() {
            document.documentElement.classList.remove('pf-page-open');
            homeContent.style.display = 'block';
            dynamicContent.style.display = 'none';
            sessionStorage.removeItem('currentPage');
            history.pushState(null, document.title, '/');
            window.scrollTo({ top: 0, behavior: 'smooth' });
            var v = document.getElementById('hero-video');
            if (v) v.play().catch(function () {});
        }

        function showIframe(page, replaceUrl) {
            if (!page) return;
            page = String(page).replace(/^\//, '').replace(/\.php$/i, '').split('?')[0].split('#')[0];
            if (!page || page === 'index') return;
            if (page === 'from-jobs') {
                window.location.href = '/jobs-send/';
                return;
            }
            if (page === 'from-jobs-ab') {
                window.location.href = '/from-jobs-ab/';
                return;
            }
            if (page === 'tombola-visa') {
                window.location.href = '/tombola-visa';
                return;
            }
            document.documentElement.classList.add('pf-page-open');
            homeContent.style.display = 'none';
            dynamicContent.style.display = 'block';
            var params = new URLSearchParams(window.location.search || '');
            params.set('from', 'iframe');
            var nextSrc = page + '.php?' + params.toString();
            var cur = iframe.getAttribute('src') || '';
            if (cur.indexOf(page + '.php') === -1) {
                iframe.src = nextSrc;
            }
            sessionStorage.setItem('currentPage', page);
            var pretty = '/' + page;
            if (replaceUrl) history.replaceState(null, document.title, pretty + (location.search || ''));
            else if (location.pathname.replace(/\/$/, '') !== pretty) history.pushState(null, document.title, pretty);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        window.addEventListener('message', function (e) {
            if (!e.data || e.data.type !== 'pf-iframe-height') return;
            var h = parseInt(e.data.height, 10);
            if (!h || h < 80) return;
            if (e.data.compact) {
                iframe.style.height = Math.max(h, 120) + 'px';
                return;
            }
            if (h < 200) return;
            var minH = Math.max(420, (window.innerHeight || 640) - 72);
            iframe.style.height = Math.max(h, minH) + 'px';
        });

        function scrollToSection(id) {
            showHome();
            setTimeout(function() {
                var t = document.getElementById(id);
                if (t) window.scrollTo({ top: t.offsetTop - 70, behavior: 'smooth' });
            }, 100);
        }

        function fixIframeLinks() {
            try {
                var iframeDoc = iframe.contentDocument || iframe.contentWindow.document;
                var links = iframeDoc.querySelectorAll('a');
                links.forEach(function(link) {
                    var href = link.getAttribute('href');
                    if (!href) return;
                    var isExternal = href.startsWith('http') ||
                                     href.startsWith('//') ||
                                     href.startsWith('mailto:') ||
                                     href.startsWith('tel:');
                    if (isExternal) {
                        link.setAttribute('target', '_blank');
                    } else {
                        link.removeAttribute('target');
                        if (!href.startsWith('javascript') && !href.startsWith('#')) {
                            (function(h) {
                                link.addEventListener('click', function(e) {
                                    e.preventDefault();
                                    var pageName = h.replace(/\.php$/, '').replace(/^\//, '').split('?')[0];
                                    parent.showIframe(pageName);
                                });
                            })(href);
                        }
                    }
                });
            } catch(e) {}
        }

        iframe.addEventListener('load', fixIframeLinks);

        (function bootRoute() {
            var path = window.location.pathname.replace(/^\//, '').trim().replace(/\.php$/i, '');
            var savedPage = null;
            try { savedPage = sessionStorage.getItem('currentPage'); } catch (e) {}
            if (path && path !== '' && path !== 'index' && path !== 'index.html') showIframe(path, true);
            else if (savedPage) showIframe(savedPage, true);
        })();

        window.addEventListener('popstate', function() {
            var path = window.location.pathname.replace(/^\//, '').trim().replace(/\.php$/i, '');
            if (path && path !== '' && path !== 'index.php' && path !== 'index.html' && path !== 'index') {
                showIframe(path, true);
            } else {
                showHome();
            }
        });

        /* ===== MENU MOBILE ===== */
        var mobileMenu = document.getElementById('mobile-menu');
        var navList = document.getElementById('nav-list');
        mobileMenu.addEventListener('click', function() {
            navList.classList.toggle('active');
            var icon = mobileMenu.querySelector('i');
            icon.classList.toggle('fa-bars');
            icon.classList.toggle('fa-times');
        });
        document.querySelectorAll('.nav-links a:not(.no-link)').forEach(function(link) {
            link.addEventListener('click', function() {
                navList.classList.remove('active');
                var icon = mobileMenu.querySelector('i');
                if (icon.classList.contains('fa-times')) {
                    icon.classList.add('fa-bars');
                    icon.classList.remove('fa-times');
                }
            });
        });

        /* ===== DROPDOWN MOBILE ===== */
        document.querySelectorAll('.dropdown-toggle-mobile').forEach(function(toggle) {
            toggle.addEventListener('click', function(e) {
                if (window.innerWidth <= 992) {
                    e.preventDefault();
                    var parent = this.closest('.dropdown');
                    var menu = parent.querySelector('.dropdown-menu');
                    var isOpen = menu.style.display === 'block';
                    document.querySelectorAll('.dropdown-menu').forEach(function(m) { m.style.display = 'none'; });
                    menu.style.display = isOpen ? 'none' : 'block';
                }
            });
        });
    </script>

    <!-- ===== AGENT IA (WATI WhatsApp retiré) ===== -->
    <div class="pf-ai-root" id="pfAiRoot">
        <div class="pf-ai-panel" id="pfAiPanel" role="dialog" aria-label="Discussion avec Keyna">
            <div class="pf-ai-head">
                <img src="https://paisiblefly.com/logo.jpg" alt="Paisible Fly">
                <div>
                    <strong>Paisible Fly - Agency</strong>
                    <span>Keyna · Conseillère Paisible Fly</span>
                </div>
                <button type="button" class="pf-ai-close" id="pfAiClose" aria-label="Fermer">×</button>
            </div>
            <div class="pf-ai-msgs" id="pfAiMsgs"></div>
            <form class="pf-ai-form" id="pfAiForm">
                <input type="text" id="pfAiInput" placeholder="Écrire un message…" autocomplete="off" maxlength="2000">
                <button type="submit">Envoyer</button>
            </form>
        </div>
        <div class="pf-ai-launcher">
            <div class="pf-ai-hint" id="pfAiHint">Besoin d'aide ?</div>
            <button type="button" class="pf-ai-fab" id="pfAiFab" aria-label="Ouvrir l’assistante IA">
                <i class="fas fa-headset" id="pfAiFabIco"></i>
            </button>
        </div>
    </div>
    <script>
    (function () {
        var API = '/api/agent-chat.php';
        var root = document.getElementById('pfAiRoot');
        var fab = document.getElementById('pfAiFab');
        var ico = document.getElementById('pfAiFabIco');
        var closeBtn = document.getElementById('pfAiClose');
        var hint = document.getElementById('pfAiHint');
        var msgs = document.getElementById('pfAiMsgs');
        var form = document.getElementById('pfAiForm');
        var input = document.getElementById('pfAiInput');
        var sendBtn = form ? form.querySelector('button') : null;
        if (!root || !fab || !form) return;

        var history = [];
        var busy = false;

        function visitorId() {
            try {
                var id = localStorage.getItem('pf_ai_visitor_v1');
                if (!id || id.length < 8) {
                    id = 'k_' + Math.random().toString(36).slice(2) + Date.now().toString(36);
                    localStorage.setItem('pf_ai_visitor_v1', id);
                }
                return id;
            } catch (e) {
                return 'k_web';
            }
        }

        function escapeHtml(s) {
            return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }
        function slugFromUrl(url) {
            var m = String(url || '').match(/paisiblefly\.com\/(?:index\.php\/)?([a-z0-9\-]+)(?:\.php)?(?:[/?#]|$)/i);
            return m ? m[1].toLowerCase() : '';
        }
        function openSiteLink(url) {
            var slug = slugFromUrl(url);
            var skip = { index: 1, www: 1, api: 1 };
            if (slug && !skip[slug] && typeof window.showIframe === 'function') {
                window.showIframe(slug);
                return;
            }
            window.open(url, '_blank', 'noopener');
        }
        function labelFromUrl(url) {
            var slug = slugFromUrl(url);
            if (slug) {
                return slug.replace(/-/g, ' ').replace(/\b\w/g, function (c) { return c.toUpperCase(); });
            }
            try { return new URL(url).hostname.replace(/^www\./, ''); } catch (e) { return 'Ouvrir'; }
        }
        function collectLinks(text, uiButtons) {
            var out = [];
            var seen = {};
            function add(label, url, action, image) {
                url = String(url || '').trim();
                if (!url && action !== 'show_image') return;
                var key = (action || 'link') + '|' + url + '|' + (image || '');
                if (seen[key]) return;
                seen[key] = 1;
                out.push({ label: String(label || '').trim() || labelFromUrl(url), url: url, action: action || 'link', image: image || '' });
            }
            (uiButtons || []).forEach(function (b) {
                if (!b) return;
                add(b.label, b.url || b.image, b.action, b.image || b.url);
            });
            String(text || '').replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/gi, function (_, lab, u) {
                add(lab, u, 'link', '');
                return _;
            });
            String(text || '').replace(/https?:\/\/[^\s<>"')\]]+/gi, function (u) {
                u = u.replace(/[.,;:!?)]+$/, '');
                add(labelFromUrl(u), u, 'link', '');
                return u;
            });
            return out;
        }
        function formatBotHtml(raw) {
            var t = String(raw || '');
            t = t.replace(/\[\[UI:\{[\s\S]*?\}\]\]/g, '');
            t = t.replace(/!\[[^\]]*\]\([^)]+\)/g, '');
            t = t.replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, '$1');
            t = t.replace(/https?:\/\/[^\s<>"')\]]+/gi, '');
            t = t.replace(/\*\*(.+?)\*\*/g, '$1').replace(/`+/g, '');
            t = t.replace(/\r\n/g, '\n').replace(/[ \t]+\n/g, '\n');
            t = t.replace(/\s+(\d+[\.\)])\s+/g, '\n$1 ');
            t = t.replace(/\n{3,}/g, '\n\n').trim();
            var lines = t.split('\n');
            var html = '';
            var mode = '';
            function closeList() {
                if (mode === 'ol') html += '</ol>';
                if (mode === 'ul') html += '</ul>';
                mode = '';
            }
            lines.forEach(function (line) {
                var s = line.trim();
                var num = s.match(/^(\d+)[\.\)\-]\s+(.+)$/);
                var bullet = s.match(/^[-*•]\s+(.+)$/);
                if (!s) { closeList(); return; }
                if (num) {
                    if (mode !== 'ol') { closeList(); html += '<ol start="' + num[1] + '">'; mode = 'ol'; }
                    html += '<li>' + escapeHtml(num[2]) + '</li>';
                    return;
                }
                if (bullet) {
                    if (mode !== 'ul') { closeList(); html += '<ul>'; mode = 'ul'; }
                    html += '<li>' + escapeHtml(bullet[1]) + '</li>';
                    return;
                }
                closeList();
                html += '<p>' + escapeHtml(s) + '</p>';
            });
            closeList();
            return html || '<p></p>';
        }
        function addBubble(text, who, ui) {
            var d = document.createElement('div');
            d.className = 'pf-ai-bubble ' + who;
            if (who.indexOf('bot') === 0 && who.indexOf('typing') === -1) {
                d.innerHTML = formatBotHtml(text);
                var links = collectLinks(text, ui && ui.buttons);
                var imgs = [];
                var btns = [];
                links.forEach(function (b) {
                    if (b.action === 'show_image' && (b.image || b.url)) imgs.push(b);
                    else if (b.url) btns.push(b);
                });
                imgs.forEach(function (b) {
                    var img = document.createElement('img');
                    img.className = 'pf-ai-pic';
                    img.src = b.image || b.url;
                    img.alt = b.label || '';
                    d.appendChild(img);
                });
                if (btns.length) {
                    var wrap = document.createElement('div');
                    wrap.className = 'pf-ai-btns';
                    btns.forEach(function (b) {
                        var a = document.createElement('a');
                        a.href = b.url;
                        a.textContent = b.label;
                        a.addEventListener('click', function (ev) {
                            ev.preventDefault();
                            openSiteLink(b.url);
                        });
                        wrap.appendChild(a);
                    });
                    d.appendChild(wrap);
                }
            } else {
                d.textContent = text;
            }
            msgs.appendChild(d);
            msgs.scrollTop = msgs.scrollHeight;
            return d;
        }

        function openChat() {
            root.classList.add('is-open');
            fab.classList.add('is-open');
            if (hint) hint.classList.add('is-off');
            if (ico) ico.className = 'fas fa-xmark';
            fab.setAttribute('aria-label', 'Fermer l’assistante IA');
            if (!msgs.childElementCount) {
                var hello = 'Bonjour, je suis Keyna, conseillère chez Paisible Fly - Agency. Dites-moi ce dont vous avez besoin.';
                addBubble(hello, 'bot');
                history.push({ role: 'assistant', content: hello });
            }
            setTimeout(function () { input.focus(); }, 80);
        }
        function closeChat() {
            root.classList.remove('is-open');
            fab.classList.remove('is-open');
            if (ico) ico.className = 'fas fa-headset';
            fab.setAttribute('aria-label', 'Ouvrir l’assistante IA');
        }

        fab.addEventListener('click', function () {
            if (root.classList.contains('is-open')) closeChat();
            else openChat();
        });
        closeBtn.addEventListener('click', closeChat);

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var text = (input.value || '').trim();
            if (!text || busy) return;
            addBubble(text, 'me');
            history.push({ role: 'user', content: text });
            if (history.length > 40) history = history.slice(-40);
            input.value = '';
            busy = true;
            if (sendBtn) sendBtn.disabled = true;
            var typing = addBubble('Keyna écrit…', 'bot typing');
            var prev = history.slice(0, -1);

            fetch(API, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({
                    agent_id: 'pub',
                    visitor_id: visitorId(),
                    message: text,
                    history: prev,
                    language: 'fr',
                    channel: 'chat',
                    local_hour: new Date().getHours()
                })
            }).then(function (r) { return r.json(); }).then(function (data) {
                if (typing && typing.parentNode) typing.parentNode.removeChild(typing);
                var reply = '';
                if (data && (data.reply || data.message)) {
                    reply = String(data.reply || data.message).trim();
                }
                if (!reply) {
                    reply = 'Je n’ai pas pu répondre pour le moment. Pouvez-vous reformuler ?';
                }
                addBubble(reply, 'bot', data && data.ui ? data.ui : null);
                history.push({ role: 'assistant', content: reply });
            }).catch(function () {
                if (typing && typing.parentNode) typing.parentNode.removeChild(typing);
                addBubble('Connexion difficile. Réessayez dans un instant.', 'bot');
            }).then(function () {
                busy = false;
                if (sendBtn) sendBtn.disabled = false;
                input.focus();
            });
        });
    })();
    </script>

    <!-- Suivi Visiteurs (admin) -->
    <script src="/assets/js/pf-visitors.js?v=20260802v" defer></script>
</body>
</html>