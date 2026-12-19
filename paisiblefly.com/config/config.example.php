<?php
/**
 * Configuration centrale — Paisible Fly Bourse
 */

return [
    'smtp' => [
        'host'       => getenv('SMTP_HOST') ?: 'smtp.hostinger.com',
        'port'       => (int) (getenv('SMTP_PORT') ?: 465),
        'username'   => getenv('SMTP_USER') ?: 'infos@paisiblefly.com',
        'password'   => getenv('SMTP_PASS') ?: '',
        'encryption' => getenv('SMTP_ENC') ?: 'ssl',
        'from_email' => 'infos@paisiblefly.com',
        'from_name'  => 'Paisible Fly – Agency',
    ],
    'agency_email' => 'infos@paisiblefly.com',
    'verification_url' => 'https://paisiblefly.com/verification-etudiant',
    'terms_url' => 'https://paisiblefly.com/utilisation-bourse',
    'paths' => [
        'root'      => dirname(__DIR__),
        'uploads'   => dirname(__DIR__) . '/uploads',
        'generated' => dirname(__DIR__) . '/generated',
        'assets'    => dirname(__DIR__) . '/assets/images',
    ],
    'upload' => [
        'max_size' => 5 * 1024 * 1024,
        'allowed_mime' => ['image/jpeg', 'image/png'],
        'allowed_ext' => ['jpg', 'jpeg', 'png'],
    ],
];
