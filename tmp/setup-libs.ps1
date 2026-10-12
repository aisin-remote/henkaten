$base = 'd:\fabian\00_Project\henkaten'
New-Item -ItemType Directory -Force -Path "$base\public\dist\libs\select2\dist\js" | Out-Null
New-Item -ItemType Directory -Force -Path "$base\public\dist\libs\select2\dist\css" | Out-Null
New-Item -ItemType Directory -Force -Path "$base\public\dist\libs\jquery\dist" | Out-Null
New-Item -ItemType Directory -Force -Path "$base\public\dist\libs\bootstrap\dist\js" | Out-Null

$log = "$base\tmp\lib-download-log.txt"
$errors = @()

function Download-File($uri, $dest) {
    try {
        Invoke-WebRequest -Uri $uri -OutFile $dest -UseBasicParsing
        return $true
    } catch {
        $script:errors += "FAILED: $uri -> $dest : $($_.Exception.Message)"
        return $false
    }
}

Download-File 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.full.min.js' "$base\public\dist\libs\select2\dist\js\select2.full.min.js"
Download-File 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css' "$base\public\dist\libs\select2\dist\css\select2.min.css"
Download-File 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js' "$base\public\dist\libs\bootstrap\dist\js\bootstrap.bundle.min.js"

if (Test-Path "$base\public\js\jquery-3.6.3.min.js") {
    Copy-Item "$base\public\js\jquery-3.6.3.min.js" "$base\public\dist\libs\jquery\dist\jquery.min.js" -Force
    "jquery: copied from public\js\jquery-3.6.3.min.js" | Out-File $log -Encoding utf8
} else {
    Download-File 'https://cdn.jsdelivr.net/npm/jquery@3.6.3/dist/jquery.min.js' "$base\public\dist\libs\jquery\dist\jquery.min.js"
    "jquery: downloaded from CDN" | Out-File $log -Encoding utf8
}

Get-ChildItem "$base\public\dist\libs\select2","$base\public\dist\libs\jquery","$base\public\dist\libs\bootstrap" -Recurse -File |
    ForEach-Object { "$($_.FullName)`t$($_.Length)" } |
    Add-Content $log -Encoding utf8

if ($errors.Count -gt 0) {
    $errors | Add-Content $log -Encoding utf8
}
