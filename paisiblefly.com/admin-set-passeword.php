<?php
$token = '';
if (isset($_GET['token'])) {
    $token = preg_replace('/[^a-f0-9]/', '', strtolower((string) $_GET['token']));
} elseif (isset($_GET['invite_token'])) {
    $token = preg_replace('/[^a-f0-9]/', '', strtolower((string) $_GET['invite_token']));
}
$target = '/admin';
if ($token !== '') {
    $target .= '?invite_token=' . rawurlencode($token);
}
header('Cache-Control: no-store');
header('Location: ' . $target, true, 302);
exit;
