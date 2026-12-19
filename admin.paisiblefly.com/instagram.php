<?php
require_once __DIR__ . '/bootstrap.php';
pf_sub_require_login();
require_once __DIR__ . '/lib/soc-hub.php';
pf_sub_soc_handle_ajax();
$socPlatform = 'instagram';
require __DIR__ . '/lib/soc-page.php';
