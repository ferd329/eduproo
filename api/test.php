<?php
require_once __DIR__ . '/config.php';
if (!IS_LOCAL_ENV) {
    http_response_code(404);
    exit;
}
header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html lang="es">
<head><meta charset="UTF-8"><title>Diagnóstico API</title>
<style>body{font-family:monospace;max-width:700px;margin:30px auto;padding:20px}
h2{color:#2563eb}.ok{color:#2563eb;font-weight:bold}.err{color:#2563eb;font-weight:bold}
table{width:100%;border-collapse:collapse}td,th{padding:8px 12px;border:1px solid #e2e8f0;text-align:left}
th{background:#f8fafc}.code{background:#0f172a;color:#e2e8f0;padding:16px;border-radius:8px;white-space:pre;overflow-x:auto;font-size:.85rem}
</style></head>
<body>
<h2>⚗️ EduPro – Diagnóstico del API</h2>

<?php
$ok  = fn($t) => "<span class='ok'>✓ $t</span>";
$err = fn($t) => "<span class='err'>✗ $t</span>";

echo "<h3>PHP</h3><table>";
echo "<tr><th>Versión</th><td>" . PHP_VERSION . " " . (version_compare(PHP_VERSION,'7.4','>=') ? $ok('OK') : $err('Necesita 7.4+')) . "</td></tr>";
echo "<tr><th>Extension json</th><td>" . (extension_loaded('json')     ? $ok('Cargada') : $err('No disponible')) . "</td></tr>";
echo "<tr><th>Extension openssl</th><td>" . (extension_loaded('openssl')  ? $ok('Cargada') : $err('NO cargada – necesaria para correos')) . "</td></tr>";
echo "<tr><th>Extension sockets</th><td>" . (function_exists('stream_socket_client') ? $ok('stream_socket_client OK') : $err('No disponible')) . "</td></tr>";
echo "</table>";

echo "<h3>Archivos API</h3><table>";
$files = ['config.php','auth.php','users.php','mailer.php'];
foreach ($files as $f) {
    $path = __DIR__ . '/' . $f;
    echo "<tr><th>$f</th><td>" . (file_exists($path) ? $ok('Existe') : $err('NO EXISTE')) . "</td></tr>";
}
echo "</table>";

$dataDir = __DIR__ . '/data/';
echo "<h3>Directorio data/</h3><table>";
echo "<tr><th>Existe</th><td>" . (is_dir($dataDir)       ? $ok('Sí') : $err('No')) . "</td></tr>";
echo "<tr><th>Escritura</th><td>" . (is_writable($dataDir)  ? $ok('Sí') : $err('No tiene permisos – PHP no puede escribir')) . "</td></tr>";
echo "<tr><th>users.json</th><td>" . (file_exists($dataDir.'users.json') ? $ok('Existe: '.filesize($dataDir.'users.json').' bytes') : "<span style='color:#3b82f6'>⚠ Aún no creado (se creará al primer registro)</span>") . "</td></tr>";
echo "</table>";

// Intentar crear el directorio si no existe
if (!is_dir($dataDir)) {
    if (mkdir($dataDir, 0750, true)) echo "<p class='ok'>✓ Directorio data/ creado ahora.</p>";
    else echo "<p class='err'>✗ No se pudo crear data/. Créalo manualmente en: $dataDir</p>";
}

// Test rápido de config
echo "<h3>Configuración (config.php)</h3>";
try {
    echo "<table>";
    echo "<tr><th>MAIL_USERNAME</th><td>" . MAIL_USERNAME . " " . $ok('OK') . "</td></tr>";
    echo "<tr><th>ADMIN_EMAIL</th><td>"   . ADMIN_EMAIL   . " " . $ok('OK') . "</td></tr>";
    echo "<tr><th>DATA_DIR</th><td>"      . DATA_DIR      . "</td></tr>";
    echo "</table>";
} catch (Throwable $e) {
    echo "<p class='err'>Error en config.php: " . $e->getMessage() . "</p>";
}

// Test endpoint register (GET para probar)
echo "<h3>Test rápido del endpoint</h3>";
$apiTestPath = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/api/auth.php?action=test';
echo "<p>Abre esta URL para probar: <a href='{$apiTestPath}' target='_blank'>{$apiTestPath}</a></p>";
?>

<h3>Próximos pasos</h3>
<ol>
<li>Verifica que todos los checks de arriba estén en <span class='ok'>verde</span></li>
<li>Si <strong>data/</strong> no tiene permisos de escritura: en XAMPP en Windows casi siempre funciona – si no, crea la carpeta manualmente</li>
<li>Si <strong>openssl</strong> no está cargado: abre <code>php.ini</code> en XAMPP y quita el <code>;</code> de <code>extension=openssl</code></li>
<li>Elimina este archivo cuando todo funcione</li>
</ol>
</body></html>
