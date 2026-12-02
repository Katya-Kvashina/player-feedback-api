$ErrorActionPreference = 'Stop'

function New-Secret {
    $bytes = New-Object byte[] 32
    $rng = [Security.Cryptography.RandomNumberGenerator]::Create()
    try {
        $rng.GetBytes($bytes)
        [BitConverter]::ToString($bytes).Replace('-', '').ToLowerInvariant()
    } finally {
        $rng.Dispose()
    }
}

Push-Location (Split-Path -Parent $PSScriptRoot)
try {
    if (-not (Test-Path -LiteralPath .env)) {
        $template = Get-Content -Raw -Encoding UTF8 -LiteralPath .env.example
        $config = $template -replace '(?m)^DB_PASSWORD=[^\r\n]*', "DB_PASSWORD=$(New-Secret)"
        $config = $config -replace '(?m)^JWT_SECRET=[^\r\n]*', "JWT_SECRET=$(New-Secret)"
        $file = [IO.File]::Open((Join-Path $PWD '.env'), [IO.FileMode]::CreateNew)
        try {
            $bytes = [Text.Encoding]::UTF8.GetBytes($config)
            $file.Write($bytes, 0, $bytes.Length)
        } finally {
            $file.Dispose()
        }
    }

    docker compose up -d --build --wait --wait-timeout 90
    exit $LASTEXITCODE
} finally {
    Pop-Location
}
