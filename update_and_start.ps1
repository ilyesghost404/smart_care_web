# 1. Detect current IPv4 addresses
$allIps = Get-NetIPAddress -AddressFamily IPv4 | Where-Object { 
    $_.InterfaceAlias -notmatch "Loopback|Tailscale|Virtual|Nord|VPN|Bluetooth|OpenVPN" -and $_.IPAddress -notmatch "^169\."
}

# Prioritize VMware adapters for private and secure VM networks
$vmwareIp = ($allIps | Where-Object { $_.InterfaceAlias -like "*VMnet*" -or $_.InterfaceAlias -like "*VMware*" } | Select-Object -First 1).IPAddress
$wifiIp = ($allIps | Where-Object { $_.InterfaceAlias -notlike "*VMnet*" -and $_.InterfaceAlias -notlike "*VMware*" } | Select-Object -First 1).IPAddress

# Choose the preferred IP for URL representation (VMware is prioritized for security)
$ip = $vmwareIp
if (-not $ip) {
    $ip = $wifiIp
}
if (-not $ip) {
    Write-Host "[!] Could not detect an external network IP. Defaulting to 127.0.0.1." -ForegroundColor Yellow
    $ip = "127.0.0.1"
}

Write-Host "[+] SmartCare Firewall: Securing local server access..." -ForegroundColor Green
if ($vmwareIp) { Write-Host "[i] Detected VMware Adapter: $vmwareIp" -ForegroundColor Cyan }
if ($wifiIp) { Write-Host "[i] Detected Wireless/LAN Adapter: $wifiIp" -ForegroundColor Cyan }
Write-Host "[*] Selected Primary IP: $ip" -ForegroundColor White

# 2. Update .env file
$envFile = Join-Path $PSScriptRoot ".env"
if (Test-Path $envFile) {
    $content = Get-Content $envFile
    $newUrl = "DEFAULT_URI=https://smartcare.com:8000"
    $newContent = $content -replace "DEFAULT_URI=.*", $newUrl
    $newContent | Set-Content $envFile
    Write-Host "[+] .env updated with Primary HTTPS URI: smartcare.com" -ForegroundColor Green
}

# 3. Automatic SSL Certificate Management
$certFile = Join-Path $PSScriptRoot "cert.p12"
if (-not (Test-Path $certFile)) {
    Write-Host "[...] Generating self-signed SSL certificate for HTTPS..." -ForegroundColor Yellow
    
    # Multi-SANs covering localhost, smartcare.com, VMware IP and WiFi IP
    $dnsNames = @("localhost", "127.0.0.1", "smartcare.com", "www.smartcare.com", "smartcare.$ip.nip.io")
    if ($vmwareIp) { $dnsNames += "smartcare.$vmwareIp.nip.io"; $dnsNames += $vmwareIp }
    if ($wifiIp) { $dnsNames += "smartcare.$wifiIp.nip.io"; $dnsNames += $wifiIp }
    
    try {
        $cert = New-SelfSignedCertificate -DnsName $dnsNames -CertStoreLocation "Cert:\CurrentUser\My" -Subject "CN=SmartCare Dev Certificate" -KeyUsage KeyEncipherment,DigitalSignature -Type Custom -TextExtension @("2.5.29.37={text}1.3.6.1.5.5.7.3.1") -ErrorAction Stop
        
        # Automatically register in Trusted Roots so browsers show Green Lock
        Write-Host "[*] Registering certificate in Windows Trusted Root store..." -ForegroundColor Yellow
        $store = New-Object System.Security.Cryptography.X509Certificates.X509Store("Root", "CurrentUser")
        $store.Open("ReadWrite")
        $store.Add($cert)
        $store.Close()

        # Export as PFX/PKCS12 with empty password using .NET runtime (compatible with Symfony CLI)
        [System.IO.File]::WriteAllBytes($certFile, $cert.Export([System.Security.Cryptography.X509Certificates.X509ContentType]::Pfx, ""))
        
        Write-Host "[+] SSL Certificate created and trusted successfully at $certFile" -ForegroundColor Green
    } catch {
        Write-Host "[-] Failed to generate SSL certificate: $_" -ForegroundColor Red
    }
}

# 4. Automatic Port Reclaiming (Port 8000)
Write-Host "[*] Checking port 8000 to ensure there are no old servers running..." -ForegroundColor Gray
try {
    $portProc = Get-NetTCPConnection -LocalPort 8000 -State Listen -ErrorAction SilentlyContinue
    if ($portProc) {
        foreach ($p in $portProc) {
            $pidToKill = $p.OwningProcess
            $processName = (Get-Process -Id $pidToKill -ErrorAction SilentlyContinue).ProcessName
            Write-Host "[!] Terminating existing $processName on port 8000 (PID $pidToKill)..." -ForegroundColor Yellow
            Stop-Process -Id $pidToKill -Force -ErrorAction SilentlyContinue
        }
        Start-Sleep -Seconds 1
    }
} catch {
    Write-Host "[!] Could not clear port 8000 automatically." -ForegroundColor Yellow
}

# 5. Run Server
Write-Host ""
Write-Host "============================================================" -ForegroundColor Magenta
Write-Host ">> Launching SmartCare HTTPS Web Server" -ForegroundColor Magenta
Write-Host "============================================================" -ForegroundColor Magenta
Write-Host "-> Protocol   : HTTPS (TLS Enabled)" -ForegroundColor Green
Write-Host "-> Domain     : smartcare.com" -ForegroundColor Cyan
Write-Host "-> Login URL  : https://smartcare.com:8000/login" -ForegroundColor White
Write-Host "============================================================" -ForegroundColor Magenta
Write-Host "[i] Target Host Mapping: $ip -> smartcare.com" -ForegroundColor White
Write-Host "[i] Browser Setup: Bypass the 'Your connection is not private' warning on first access." -ForegroundColor DarkYellow
Write-Host ""

# Ensure standard cleanup
& symfony server:stop | Out-Null

# Start serving over HTTPS with the custom certificate!
& symfony serve --port=8000 --listen-ip=0.0.0.0 --p12=$certFile
