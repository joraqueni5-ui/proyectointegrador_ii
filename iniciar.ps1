# Inicia el Sistema PROINPA en esta computadora (sin Docker).
#   - Servicio CNN (FastAPI)  -> http://localhost:8001  (ventana propia)
#   - Backend Laravel         -> http://localhost:8000  (ventana propia)
#   - Frontend Vue (Vite)     -> http://localhost:5173  (ventana propia)
# Revisa /health de cada servicio y abre el navegador.
#
# Uso (desde la carpeta del proyecto):
#   powershell -ExecutionPolicy Bypass -File .\iniciar.ps1
#
# Requisitos: PostgreSQL encendido con la base del .env de backend, PHP 8.2+, Node 20+ y el
# entorno virtual de cnn_service creado (ver README). No modifica datos ni ejecuta migraciones.

$ErrorActionPreference = 'Stop'
$raiz = Split-Path -Parent $MyInvocation.MyCommand.Path

function Test-Puerto([int]$puerto) {
    $cliente = New-Object System.Net.Sockets.TcpClient
    try {
        $cliente.Connect('127.0.0.1', $puerto)
        return $true
    } catch {
        return $false
    } finally {
        $cliente.Close()
    }
}

function Start-Servicio([string]$titulo, [string]$carpeta, [string]$comando, [int]$puerto) {
    if (Test-Puerto $puerto) {
        Write-Host "  $titulo ya está corriendo en el puerto $puerto." -ForegroundColor Yellow
        return
    }

    $script = "`$Host.UI.RawUI.WindowTitle = 'PROINPA - $titulo'; Set-Location '$carpeta'; $comando"
    Start-Process powershell -ArgumentList '-NoExit', '-ExecutionPolicy', 'Bypass', '-Command', $script | Out-Null
    Write-Host "  $titulo iniciándose en el puerto $puerto..." -ForegroundColor Cyan
}

function Wait-Salud([string]$nombre, [string]$url, [int]$segundos) {
    $limite = (Get-Date).AddSeconds($segundos)

    while ((Get-Date) -lt $limite) {
        try {
            $r = Invoke-WebRequest -Uri $url -UseBasicParsing -TimeoutSec 5
            if ($r.StatusCode -ge 200 -and $r.StatusCode -lt 500) {
                Write-Host ("  [OK] {0}: {1}" -f $nombre, $url) -ForegroundColor Green
                return $r
            }
        } catch {
            Start-Sleep -Seconds 2
        }
    }

    Write-Host ("  [!] {0} no respondió en {1} s ({2}). Revisa su ventana." -f $nombre, $segundos, $url) -ForegroundColor Red
    return $null
}

Write-Host ''
Write-Host 'Sistema PROINPA - inicio local' -ForegroundColor Green
Write-Host ''

# Comprobaciones mínimas
$python = Join-Path $raiz 'cnn_service\.venv\Scripts\python.exe'
if (-not (Test-Path $python)) {
    Write-Host "No existe el entorno virtual de cnn_service ($python). Créalo como dice el README." -ForegroundColor Red
    exit 1
}
if (-not (Test-Path (Join-Path $raiz 'backend\.env'))) {
    Write-Host 'Falta backend\.env (copia .env.example y configura la base de datos).' -ForegroundColor Red
    exit 1
}
if (-not (Test-Path (Join-Path $raiz 'frontend\node_modules'))) {
    Write-Host 'Instalando dependencias del frontend (npm install)...' -ForegroundColor Cyan
    Push-Location (Join-Path $raiz 'frontend')
    npm install
    Pop-Location
}

Write-Host 'Iniciando servicios:'
Start-Servicio 'Servicio CNN' (Join-Path $raiz 'cnn_service') "& '$python' -m uvicorn app.main:app --host 127.0.0.1 --port 8001" 8001
Start-Servicio 'Backend Laravel' (Join-Path $raiz 'backend') 'php artisan serve --host=127.0.0.1 --port=8000' 8000
Start-Servicio 'Frontend Vue' (Join-Path $raiz 'frontend') 'npm run dev -- --port 5173 --strictPort' 5173

Write-Host ''
Write-Host 'Revisando que respondan (el modelo CNN puede tardar hasta 1 minuto en cargar):'
$cnn = Wait-Salud 'Servicio CNN' 'http://127.0.0.1:8001/health' 120
Wait-Salud 'Backend Laravel' 'http://127.0.0.1:8000/up' 60 | Out-Null
Wait-Salud 'Frontend Vue' 'http://localhost:5173/' 60 | Out-Null

if ($cnn) {
    try {
        $salud = $cnn.Content | ConvertFrom-Json
        Write-Host ("  Modelo activo: {0} (estado: {1})" -f $salud.model_version, $salud.status) -ForegroundColor Green
    } catch {}
}

Write-Host ''
Write-Host 'Abriendo http://localhost:5173 ...' -ForegroundColor Green
Start-Process 'http://localhost:5173'
Write-Host 'Para detener el sistema, cierra las 3 ventanas "PROINPA - ...".'
Write-Host ''
