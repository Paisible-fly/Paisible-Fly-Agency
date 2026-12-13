<?php
/**
 * Autoload FPDI (Setasign) — fichiers dans vendor/setasign/fpdi/
 */
spl_autoload_register(static function ($class) {
    $prefix = 'setasign\\Fpdi\\';
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, $len));
    $base = __DIR__;
    $file = $base . '/' . $relative . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});
