<?php
declare(strict_types=1);

// Imprime le shell HTML du build statique (utilisé par tools/build_static.mjs).
require __DIR__ . '/../src/bootstrap.php';

$csp = "default-src 'none'; script-src 'self' 'wasm-unsafe-eval'; style-src 'self'; connect-src 'self'; img-src 'self'; base-uri 'none'; form-action 'none'";
$html = View\shell('static');

$meta = '<meta http-equiv="Content-Security-Policy" content="' . View\e($csp) . '">';
$count = 0;
$html = str_replace('<meta charset="utf-8">', '<meta charset="utf-8">' . "\n" . $meta, $html, $count);
if ($count !== 1) {
    fwrite(STDERR, "render_shell: meta charset introuvable\n");
    exit(1);
}
$html = str_replace('<script src="js/boot-prefs.js"></script>', '<script src="js/static/shim.js"></script>' . "\n" . '<script src="js/boot-prefs.js"></script>', $html, $count);
if ($count !== 1) {
    fwrite(STDERR, "render_shell: boot-prefs introuvable\n");
    exit(1);
}
echo $html;
