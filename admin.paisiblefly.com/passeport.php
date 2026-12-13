<?php
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();
require_once __DIR__ . '/lib/pp-hub.php';
pf_sub_pp_handle_ajax();
$pageTitle = 'Passeports';
$pageNav = 'services';
$pageService = 'passeport';
$pagePasseport = 'passeports';
$ppMode = 'passeports';
require __DIR__ . '/layout/header.php';
require __DIR__ . '/lib/pp-page.php';
require __DIR__ . '/layout/footer.php';
