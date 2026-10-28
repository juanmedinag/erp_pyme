<?php

/**
 * PT-01: prueba de rendimiento (RNF01).
 * Criterio: promedio menor a 200 ms con 50 consultas concurrentes.
 *
 * Cada consulta se hace desde un proceso PHP distinto para que la
 * concurrencia sea real.
 *
 *   php scripts/pt01_rendimiento.php [--consultas=50] [--url=http://localhost:8100]
 */

declare(strict_types=1);

use ErpPyme\Core\Config;

require dirname(__DIR__) . '/vendor/autoload.php';

$opciones = getopt('', ['consultas::', 'url::', 'email::', 'password::', 'ruta::', 'hijo::']);

$consultas = max(1, (int) ($opciones['consultas'] ?? 50));
$base = rtrim((string) ($opciones['url'] ?? Config::texto('ERP_API_URL', 'http://localhost:8100')), '/');
$ruta = (string) ($opciones['ruta'] ?? '/api/productos?porPagina=50');
$email = (string) ($opciones['email'] ?? Config::texto('ERP_ADMIN_EMAIL', 'admin@erppyme.cl'));
$password = (string) ($opciones['password'] ?? Config::texto('ERP_ADMIN_PASSWORD', 'Inventario2026'));

function salir(string $mensaje): never
{
    fwrite(STDERR, $mensaje . PHP_EOL);
    exit(1);
}

/** Hace una petición y devuelve "milisegundos codigoHttp". */
function medirUna(string $url, string $token): string
{
    $manejador = curl_init($url);
    curl_setopt_array($manejador, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ["Authorization: Bearer {$token}"],
        CURLOPT_TIMEOUT => 60,
    ]);
    curl_exec($manejador);
    $ms = curl_getinfo($manejador, CURLINFO_TOTAL_TIME) * 1000;
    $codigo = (int) curl_getinfo($manejador, CURLINFO_RESPONSE_CODE);
    curl_close($manejador);

    return sprintf('%.3f %d', $ms, $codigo);
}

// Proceso hijo: una petición y termina.
if (isset($opciones['hijo'])) {
    echo medirUna($base . $ruta, (string) $opciones['hijo']), PHP_EOL;
    exit(0);
}

// Login
$sesion = curl_init("{$base}/api/auth/login");
curl_setopt_array($sesion, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS => json_encode(['email' => $email, 'password' => $password]),
    CURLOPT_TIMEOUT => 15,
]);
$respuesta = curl_exec($sesion);
$estado = curl_getinfo($sesion, CURLINFO_RESPONSE_CODE);
curl_close($sesion);

if ($respuesta === false || $estado !== 200) {
    salir("No se pudo autenticar contra {$base} (HTTP {$estado}). ¿Está levantada la API?");
}

$token = json_decode((string) $respuesta, true)['accessToken'] ?? null;
if (!is_string($token)) {
    salir('La respuesta de login no trajo accessToken.');
}

/**
 * Lanza los procesos hijos a la vez y luego lee sus resultados.
 *
 * @param array<string,mixed> $opciones
 * @return array{tiempos:list<float>,fallidas:int}
 */
function rafaga(int $cantidad, string $token, array $opciones): array
{
    $comando = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__)
        . ' --hijo=' . escapeshellarg($token);
    foreach (['url', 'ruta'] as $clave) {
        if (isset($opciones[$clave])) {
            $comando .= ' --' . $clave . '=' . escapeshellarg((string) $opciones[$clave]);
        }
    }

    $descriptores = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $procesos = [];
    $tuberias = [];

    for ($i = 0; $i < $cantidad; $i++) {
        $tubos = [];
        $proceso = proc_open($comando, $descriptores, $tubos);
        if (!is_resource($proceso)) {
            salir('No se pudo lanzar el proceso hijo número ' . ($i + 1) . '.');
        }
        $procesos[] = $proceso;
        $tuberias[] = $tubos;
    }

    $tiempos = [];
    $fallidas = 0;
    foreach ($procesos as $indice => $proceso) {
        $salida = trim((string) stream_get_contents($tuberias[$indice][1]));
        fclose($tuberias[$indice][1]);
        fclose($tuberias[$indice][2]);
        proc_close($proceso);

        $partes = explode(' ', $salida);
        if (count($partes) !== 2 || (int) $partes[1] !== 200) {
            $fallidas++;
            continue;
        }
        $tiempos[] = (float) $partes[0];
    }

    return ['tiempos' => $tiempos, 'fallidas' => $fallidas];
}

// Una primera ráfaga de calentamiento que no se mide.
rafaga($consultas, $token, $opciones);

// Medición
$resultado = rafaga($consultas, $token, $opciones);
$tiempos = $resultado['tiempos'];
$fallidas = $resultado['fallidas'];

if ($tiempos === []) {
    salir('Ninguna consulta respondió 200.');
}

sort($tiempos);
$promedio = array_sum($tiempos) / count($tiempos);
$mediana = $tiempos[intdiv(count($tiempos), 2)];
$p95 = $tiempos[max(0, (int) ceil(count($tiempos) * 0.95) - 1)];

$cifra = static fn (float $ms): string => number_format($ms, 1, ',', '.') . ' ms';

printf("PT-01 - Prueba de rendimiento (RNF01)%s", PHP_EOL);
printf("Objetivo         : %s%s", $base . $ruta, PHP_EOL);
printf("Concurrencia     : %d procesos simultáneos%s", $consultas, PHP_EOL);
printf("Respuestas 200   : %d%s", count($tiempos), PHP_EOL);
printf("Fallidas         : %d%s", $fallidas, PHP_EOL);
printf("Mínimo           : %s%s", $cifra($tiempos[0]), PHP_EOL);
printf("Promedio         : %s%s", $cifra($promedio), PHP_EOL);
printf("Mediana          : %s%s", $cifra($mediana), PHP_EOL);
printf("Percentil 95     : %s%s", $cifra($p95), PHP_EOL);
printf("Máximo           : %s%s", $cifra($tiempos[count($tiempos) - 1]), PHP_EOL);
printf("Criterio (<200ms): %s%s", $promedio < 200 ? 'CUMPLE' : 'NO CUMPLE', PHP_EOL);

exit($promedio < 200 && $fallidas === 0 ? 0 : 1);
