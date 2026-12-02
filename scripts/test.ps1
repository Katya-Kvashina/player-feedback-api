$ErrorActionPreference = 'Stop'
$project = 'player-feedback-auto-' + [Guid]::NewGuid().ToString('N')
$compose = @('compose', '-p', $project, '--env-file', '.env.test', '-f', 'compose.yaml', '-f', 'compose.test.yaml')
$exitCode = 0

function Invoke-Compose {
    docker @compose @args
    if ($LASTEXITCODE -ne 0) {
        throw "Docker Compose failed ($LASTEXITCODE): $($args -join ' ')"
    }
}

Push-Location (Split-Path -Parent $PSScriptRoot)
try {
    Invoke-Compose up --build --wait --wait-timeout 60 nginx
    Invoke-Compose exec -T php php bin/migrate.php
    Invoke-Compose run --build --rm --no-deps -T tests
} catch {
    [Console]::Error.WriteLine($_.Exception.Message)
    $exitCode = 1
} finally {
    try {
        # The random project name scopes cleanup to this run's resources.
        Invoke-Compose down --volumes --rmi local
    } catch {
        [Console]::Error.WriteLine($_.Exception.Message)
        $exitCode = 1
    } finally {
        Pop-Location
    }
}

exit $exitCode
