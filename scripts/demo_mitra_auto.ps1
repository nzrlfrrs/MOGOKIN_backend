# MOGOKIN Demo: Mitra Auto-Responder
# Pantau order user, lalu otomatis accept + update status sebagai mitra.
# Jalankan: pwsh -NoProfile -File scripts\demo_mitra_auto.ps1 [-TargetOrderId 11]

param(
    [string]$BaseUrl = "https://unrivaled-tattle-culture.ngrok-free.dev/api",
    [int]$PollIntervalSeconds = 3,
    [int]$TargetOrderId = 0,
    [string]$UserEmail = "user@mogokin.id"
)

$ErrorActionPreference = 'Continue'
$script:bodyFile = Join-Path $env:TEMP 'mogokin_demo_body.json'

function Write-DemoLog {
    param([string]$Message, [string]$Color = 'White')
    Write-Host ("[{0}] " -f (Get-Date -Format 'HH:mm:ss')) -NoNewline -ForegroundColor Gray
    Write-Host $Message -ForegroundColor $Color
}

# curl.exe dipakai karena HttpClient .NET kena proxy sistem Windows (0.0.0.10:80)
function Invoke-Api {
    param([string]$Method, [string]$Path, [string]$Token = '', [string]$JsonBody = '')
    $a = @('-s','--noproxy','*','--max-time','25','-X',$Method, "$BaseUrl$Path",
           '-H','ngrok-skip-browser-warning: 1','-H','Accept: application/json')
    if ($Token) { $a += @('-H', "Authorization: Bearer $Token") }
    if ($JsonBody) {
        Set-Content -Path $script:bodyFile -Value $JsonBody -Encoding utf8 -NoNewline
        $a += @('-H','Content-Type: application/json','--data-binary',"@$script:bodyFile")
    }
    $out = & curl.exe @a 2>&1
    return ($out -join "`n")
}

function J { param([string]$Raw) try { $Raw | ConvertFrom-Json } catch { $null } }

function Get-Token {
    param([string]$Email)
    $res = J (Invoke-Api -Method POST -Path '/login' -JsonBody ('{"email":"' + $Email + '","password":"password123"}'))
    if ($res -and $res.data -and $res.data.token) { return $res.data.token }
    return $null
}

function Get-Order {
    param([string]$Token, [int]$Id)
    if ($Id -gt 0) { return (J (Invoke-Api -Method GET -Path "/service-requests/$Id" -Token $Token)).data }
    $res = J (Invoke-Api -Method GET -Path '/service-requests' -Token $Token)
    if ($res -and $res.data -and $res.data.Count -gt 0) { return $res.data[0] }
    return $null
}

# Sama seperti _parseStatus() di app Flutter: is_active dulu, lalu log terbaru
function Get-Status {
    param($Order)
    if ($Order.active_status_log -and $Order.active_status_log.status) { return $Order.active_status_log.status }
    $logs = @($Order.status_logs)
    if ($logs.Count -gt 0) {
        $active = $logs | Where-Object { $_.is_active -eq $true } | Select-Object -First 1
        if ($active) { return $active.status }
        return $logs[0].status
    }
    return '?'
}

function Accept-Order {
    param([string]$Token, [int]$Id)
    $res = J (Invoke-Api -Method POST -Path "/mitra/orders/$Id/accept" -Token $Token)
    if ($res -and $res.success) { return $true }
    Write-DemoLog ("  accept gagal: " + $(if ($res) { $res.message } else { 'no json' })) 'Red'
    return $false
}

function Set-Status {
    param([string]$Token, [int]$Id, [string]$Status, [string]$Notes)
    $res = J (Invoke-Api -Method PATCH -Path "/mitra/orders/$Id/status" -Token $Token `
        -JsonBody ('{"status":"' + $Status + '","notes":"' + $Notes + '"}'))
    if ($res -and $res.success) { return $true }
    Write-DemoLog ("  $Status gagal: " + $(if ($res) { $res.message } else { 'no json' })) 'Red'
    return $false
}

function Send-Inspection {
    param([string]$Token, [int]$Id)
    $res = J (Invoke-Api -Method POST -Path "/mitra/orders/$Id/inspection" -Token $Token `
        -JsonBody '{"diagnosis":"Ban bocor kena paku, perlu tambal + balancing","call_fee":"50000","service_items":[{"item_name":"Tambal ban tubeless","item_price":"40000","quantity":1},{"item_name":"Balancing roda","item_price":"35000","quantity":1}]}')
    if ($res -and $res.success) { return $true }
    Write-DemoLog ("  inspection gagal: " + $(if ($res) { $res.message } else { 'no json' })) 'Red'
    return $false
}

# ---- Main ----
Write-Host ''
Write-Host '========================================' -ForegroundColor Cyan
Write-Host '  MOGOKIN DEMO - Mitra Auto-Responder' -ForegroundColor Cyan
Write-Host '========================================' -ForegroundColor Cyan
Write-Host ''

Write-DemoLog 'Login user + mitra ...' 'Cyan'
$userToken  = Get-Token $UserEmail
$mitraToken = Get-Token 'mitra@mogokin.id'
if (-not $userToken -or -not $mitraToken) {
    Write-DemoLog 'LOGIN gagal. Pastikan backend + ngrok hidup.' 'Red'
    exit 1
}
Write-DemoLog "Login OK sebagai $UserEmail. Poll tiap $PollIntervalSeconds detik." 'Green'
if ($TargetOrderId -gt 0) { Write-DemoLog "Target: order #$TargetOrderId" 'Yellow' }
Write-Host ''

$done = @{}

while ($true) {
    $order = Get-Order -Token $userToken -Id $TargetOrderId
    if (-not $order -or -not $order.id) {
        Start-Sleep -Seconds $PollIntervalSeconds
        continue
    }

    $oid    = [int]$order.id
    $status = Get-Status $order

    if (-not $done.ContainsKey($oid)) {
        Write-DemoLog ("Order #$oid " + $order.service_code + " status=" + $status) 'Yellow'
        $done[$oid] = $status
    }
    elseif ($done[$oid] -ne $status) {
        Write-DemoLog ("Order #$oid status -> $status") 'Yellow'
        $done[$oid] = $status
    }

    switch ($status) {
        'mencari_montir' {
            Write-DemoLog 'Mitra menerima order ...' 'Cyan'
            if (Accept-Order -Token $mitraToken -Id $oid) { Write-DemoLog 'OK diterima' 'Green' }
        }
        'diterima' {
            Write-DemoLog 'Montir berangkat ...' 'Cyan'
            if (Set-Status -Token $mitraToken -Id $oid -Status 'menuju_lokasi' -Notes 'Montir menuju lokasi') {
                Write-DemoLog 'OK -> menuju_lokasi' 'Green'
            }
        }
        'menuju_lokasi' {
            Write-DemoLog 'Simulasi perjalanan 8 detik ...' 'Gray'
            Start-Sleep -Seconds 8
            if (Set-Status -Token $mitraToken -Id $oid -Status 'tiba' -Notes 'Montir telah tiba') {
                Write-DemoLog 'OK -> tiba' 'Green'
            }
        }
        'tiba' {
            Write-DemoLog 'Montir mulai inspeksi ...' 'Cyan'
            if (Set-Status -Token $mitraToken -Id $oid -Status 'inspeksi' -Notes 'Montir memeriksa kendaraan') {
                Write-DemoLog 'OK -> inspeksi' 'Green'
            }
        }
        'inspeksi' {
            Write-DemoLog 'Simulasi pemeriksaan 5 detik ...' 'Gray'
            Start-Sleep -Seconds 5
            if (Send-Inspection -Token $mitraToken -Id $oid) {
                Write-DemoLog 'OK inspeksi terkirim: total Rp 125.000' 'Green'
            }
        }
        'menunggu_pembayaran' {
            if ($done[$oid] -eq 'menunggu_pembayaran') {
                Write-DemoLog 'Menunggu user bayar di HP ...' 'Yellow'
                $done[$oid] = 'menunggu_pembayaran_logged'
            }
        }
        'selesai' {
            if ($done[$oid] -ne 'selesai_logged') {
                Write-DemoLog 'ORDER SELESAI. User sudah bayar.' 'Green'
                $done[$oid] = 'selesai_logged'
            }
        }
    }

    Start-Sleep -Seconds $PollIntervalSeconds
}