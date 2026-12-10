param(
    [Parameter(Mandatory)] [string]$Python,
    [Parameter(Mandatory)] [string]$Salida,
    [ValidateRange(1024, 65535)] [int]$Puerto = 18780
)

$ErrorActionPreference = 'Stop'
$repo = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '../..')).Path
$destino = (New-Item -ItemType Directory -Path $Salida -Force).FullName
$proyecto = 'rnf01-' + [guid]::NewGuid().ToString('N').Substring(0, 12)
$argumentos = @('compose', '-p', $proyecto,
    '-f', (Join-Path $PSScriptRoot 'compose.laboratorio.yaml'),
    '-f', (Join-Path $PSScriptRoot 'compose.local.yaml'),
    '-f', (Join-Path $PSScriptRoot 'compose.conteo.yaml'))

$env:PT01_PORT = "$Puerto"
$env:QA_DB_ROOT_PASSWORD = [guid]::NewGuid().ToString('N')
$env:QA_DB_PASSWORD = [guid]::NewGuid().ToString('N')
$env:QA_JWT_SECRET = [guid]::NewGuid().ToString('N') + [guid]::NewGuid().ToString('N')
$env:QA_ADMIN_PASSWORD = [guid]::NewGuid().ToString('N')
$env:PILOTO_PERFIL_APACHE = (Join-Path $repo 'backend/docker/apache/mpm_prefork_50.conf').Replace('\', '/')
$env:ERP_ENSAYO_MOVIMIENTOS = (Join-Path $PSScriptRoot 'RepositorioMovimientosConteo.php').Replace('\', '/')
$env:PT01_PROCESOS = '50'
$env:PT01_VERSION = git -C $repo rev-parse HEAD
if ($LASTEXITCODE -ne 0) { throw 'No se identificó el commit del ensayo.' }
$env:PT01_OUTPUT = $destino

function Invoke-LabDocker {
    & docker @args
    if ($LASTEXITCODE -ne 0) { throw "Docker terminó con código $LASTEXITCODE." }
}

$esperada = 'sha256:3190ad7533fedab618d4102b685a245c8d179fb6652c6ead600c1caf4640c06a'
$imagen = Invoke-LabDocker image inspect erp-tesis-pt01-api:latest --format '{{.Id}}'
if ($imagen -ne $esperada) { throw "Se requiere la imagen histórica del ensayo: $esperada" }

try {
    Invoke-LabDocker @argumentos up -d --wait --wait-timeout 90 --no-build
    $php = Invoke-LabDocker @argumentos exec -T api php -r 'echo PHP_VERSION, PHP_EOL, ini_get("opcache.enable"), PHP_EOL, ini_get("opcache.validate_timestamps"), PHP_EOL;'
    $apache = Invoke-LabDocker @argumentos exec -T api cat /etc/apache2/mods-available/mpm_prefork.conf
    if ($php[0] -ne '8.3.37' -or $php[1] -ne '1' -or $php[2] -ne '0' -or $apache -notcontains 'MaxRequestWorkers 50') {
        throw 'PHP u Apache difieren del ensayo original.'
    }
    @("Fecha: $(Get-Date -Format o)", "Proyecto: $proyecto", "Variante: $env:PT01_VERSION", "Imagen: $imagen", "PHP: $($php[0])", 'OPcache activo: 1', 'Validación OPcache: 0') + $apache |
        Set-Content -LiteralPath (Join-Path $destino 'entorno.txt') -Encoding utf8NoBOM
    Invoke-LabDocker @argumentos exec -T api php scripts/semilla_pt01.php sembrar
    Get-Content -Raw -LiteralPath (Join-Path $PSScriptRoot 'conteo_por_tipo.sql') |
        & docker @argumentos exec -T db sh -c 'exec mysql -uroot -p"$MYSQL_ROOT_PASSWORD" erp_validacion'
    if ($LASTEXITCODE -ne 0) { throw 'No se aplicó el conteo transaccional.' }
    $controles = Get-Content -Raw -LiteralPath (Join-Path $PSScriptRoot 'verificar_conteo.sql') |
        & docker @argumentos exec -T db sh -c 'exec mysql --batch --skip-column-names -uroot -p"$MYSQL_ROOT_PASSWORD" erp_validacion'
    if ($LASTEXITCODE -ne 0 -or ($controles -join ',') -ne '1,1,1,1,1') { throw 'El conteo difiere del historial.' }
    $controles | Set-Content -LiteralPath (Join-Path $destino 'integridad_conteo.txt') -Encoding utf8NoBOM

    foreach ($escenario in @('indices_tablero', 'todos_en_alerta', 'uno_de_cinco')) {
        Get-Content -Raw -LiteralPath (Join-Path $PSScriptRoot 'indice_catalogo.php') |
            & docker @argumentos exec -T api php -- $escenario |
            Set-Content -LiteralPath (Join-Path $destino "plan_$escenario.txt") -Encoding utf8NoBOM
        if ($LASTEXITCODE -ne 0) { throw "Falló la configuración de $escenario." }
        if ($escenario -eq 'indices_tablero') { continue }
        $env:PT01_ESCENARIO = $escenario
        foreach ($serie in @('1', '2')) {
            $env:PT01_SERIE = $serie
            & $Python -X utf8 (Join-Path $PSScriptRoot 'medir_estres_docker.py')
            if ($LASTEXITCODE -ne 0) { throw "Falló el escenario $escenario, serie $serie." }
        }
    }
} finally {
    Invoke-LabDocker @argumentos down --volumes --timeout 5
}
