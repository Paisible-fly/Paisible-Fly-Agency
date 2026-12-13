<?php
require_once __DIR__ . '/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (empty($logged)) {
    echo json_encode(array('success' => false, 'calls' => array()), JSON_UNESCAPED_UNICODE);
    exit;
}
$root = pf_sub_site_root();
$file = $root . '/includes/PfWhatsAppMeta.php';
if (is_file($file)) {
    require_once $file;
}
if (!class_exists('PfWhatsAppMeta', false)) {
    echo json_encode(array('success' => false, 'calls' => array()), JSON_UNESCAPED_UNICODE);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $id = trim((string) ($_POST['id'] ?? ''));
    $do = strtolower(trim((string) ($_POST['do'] ?? '')));
    $action = $do === 'accept' ? 'accept' : ($do === 'end' ? 'terminate' : 'reject');
    $sdp = $action === 'accept' ? (string) ($_POST['sdp'] ?? '') : '';
    $agent = trim((string) ($_SESSION['pf_admin_name'] ?? 'Admin'));
    $desk = trim((string) ($_POST['desk'] ?? ''));
    echo json_encode($id === '' ? array('success' => false) : PfWhatsAppMeta::signalPageCall($id, $action, $sdp, $agent !== '' ? $agent : 'Admin', $desk), JSON_UNESCAPED_UNICODE);
    exit;
}
$pack = PfWhatsAppMeta::ringingPageCalls();
echo json_encode(array('success' => true, 'calls' => $pack['calls'] ?? array(), 'watch' => $pack['watch'] ?? array()), JSON_UNESCAPED_UNICODE);
