param(
    [ValidateSet('start', 'stop', 'status')]
    [string]$Action = 'start'
)

$ErrorActionPreference = 'Stop'
$compose = @('compose', '-p', 'player-feedback-review', '--env-file', '.env.test', '-f', 'compose.yaml')

function Invoke-Compose {
    docker @compose @args
    if ($LASTEXITCODE -ne 0) {
        throw "Docker Compose failed ($LASTEXITCODE): $($args -join ' ')"
    }
}

Push-Location (Split-Path -Parent $PSScriptRoot)
try {
    switch ($Action) {
        'start' {
            Invoke-Compose up --build --wait --wait-timeout 60
            Invoke-Compose exec -T php php bin/migrate.php
            $address = Invoke-Compose port nginx 80
            Write-Output "Review API: http://$address"
        }
        'stop' { Invoke-Compose down }
        'status' { Invoke-Compose ps }
    }
} finally {
    Pop-Location
}
