<?php
/**
 * Réception POST des candidatures (URL sans .php).
 * Hostinger LiteSpeed renvoie 403 sur POST vers *.php (from-jobs.php, from-jobs-post.php).
 */
declare(strict_types=1);
require dirname(__DIR__) . '/from-jobs.php';
