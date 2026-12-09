<?php

/** Actualización CLI de una base PostgreSQL existente mediante un archivo privado. */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$archivo = $argv[1] ?? '';
if ($archivo === '' || ! is_file($archivo) || ! is_readable($archivo)) {
    fwrite(STDERR, "Uso: php despliegue/actualizar-neon.php /ruta/privada/sipac-vercel.env\n");
    exit(1);
}
$permitidas = ['SIPAC_DATABASE_URL', 'SIPAC_BASE_URL', 'SIPAC_HISTORIAL_PERIODO'];
$variables = [];
foreach (file($archivo, FILE_IGNORE_NEW_LINES) as $linea) {
    $linea = trim($linea);
    if ($linea === '' || str_starts_with($linea, '#') || ! str_contains($linea, '=')) {
        continue;
    }
    [$clave, $valor] = explode('=', $linea, 2);
    $clave = trim($clave);
    $valor = trim($valor);
    if (strlen($valor) >= 2 && (($valor[0] === '"' && str_ends_with($valor, '"'))
        || ($valor[0] === "'" && str_ends_with($valor, "'")))) {
        $valor = substr($valor, 1, -1);
    }
    if (in_array($clave, $permitidas, true)) {
        $variables[$clave] = $valor;
    }
}
$url = $variables['SIPAC_DATABASE_URL'] ?? '';
$partes = parse_url($url);
if ($partes === false || ! in_array($partes['scheme'] ?? '', ['postgres', 'postgresql'], true)
    || empty($partes['host']) || empty($partes['path']) || $partes['path'] === '/' || str_contains($url, "\0")) {
    fwrite(STDERR, "Completa SIPAC_DATABASE_URL en el archivo privado con la cadena postgresql:// de Neon. No se ejecutó ninguna actualización.\n");
    exit(1);
}
if (! extension_loaded('pgsql')) {
    fwrite(STDERR, "Este PHP necesita la extensión pgsql.\n");
    exit(1);
}
$raiz = dirname(__DIR__);
$entorno = array_merge(getenv(), $variables, [
    'CI_ENVIRONMENT' => 'production', 'SIPAC_DEPLOYMENT' => 'vercel',
    'DATABASE_URL' => '', 'DATABASE_URL_UNPOOLED' => '',
]);
$entorno['SIPAC_BASE_URL'] = $variables['SIPAC_BASE_URL'] ?? 'https://sipac-mvc.vercel.app/';

// Los comandos se pasan como argumentos, sin evaluar el archivo como código de shell.
foreach ([['migrate', '--all'], ['db:seed', 'HistorialPresupuestarioSeeder']] as $argumentos) {
    $comando = [PHP_BINARY, '-d', 'variables_order=EGPCS', $raiz . '/spark', ...$argumentos];
    $proceso = proc_open($comando, [STDIN, STDOUT, STDERR], $tuberias, $raiz, $entorno);
    if (! is_resource($proceso)) {
        fwrite(STDERR, "No se pudo iniciar la actualización.\n");
        exit(1);
    }
    $codigo = proc_close($proceso);
    if ($codigo !== 0) {
        fwrite(STDERR, "La actualización no terminó. Revisa el error anterior antes de publicar el código.\n");
        exit($codigo > 0 ? $codigo : 1);
    }
}
echo "Neon actualizado. Ya puedes subir el código a GitHub.\n";
