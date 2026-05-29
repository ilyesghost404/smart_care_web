<?php

use App\Kernel;

require_once dirname(__DIR__).'/vendor/autoload_runtime.php';

return static function (array $context) {
    // ==========================================
    // 🔒 SmartCare Application Firewall
    // ==========================================
    $clientIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    
    // Allowed IP Prefixes (Localhost and Private VMware networks)
    $allowedPrefixes = [
        '127.0.0.',     // Localhost
        '::1',          // IPv6 Localhost
        '192.168.64.',  // VMware VMnet8
        '192.168.238.', // VMware VMnet1
    ];
    
    $cookieName = 'smartcare_fw_bypass';
    $secretHash = 'd113f74c0a46bb9a0d16314444e8377a'; // Secure bypass token
    $authError = null;

    // 1. Check for Login POST Attempt from the Intercept Form
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['fw_user']) && isset($_POST['fw_pass'])) {
        if ($_POST['fw_user'] === 'admin' && $_POST['fw_pass'] === '94124764a') {
            // Grant access for 30 days
            setcookie($cookieName, $secretHash, time() + (86400 * 30), "/");
            header("Location: " . ($_SERVER['REQUEST_URI'] ?: '/login'));
            exit;
        } else {
            $authError = "Contrôle d'accès : Identifiant ou mot de passe incorrect.";
        }
    }

    $isAllowed = false;

    // 2. Verify IP Address whitelist (Automatic)
    foreach ($allowedPrefixes as $prefix) {
        if (str_starts_with($clientIp, $prefix)) {
            $isAllowed = true;
            break;
        }
    }

    // 3. Verify Existing Bypass Cookie
    if (isset($_COOKIE[$cookieName]) && $_COOKIE[$cookieName] === $secretHash) {
        $isAllowed = true;
    }

    if (!$isAllowed) {
        // Return realistic Fortinet Firewall Intercept response
        header('HTTP/1.1 403 Forbidden');
        header('Content-Type: text/html; charset=utf-8');
        ?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Authentication Required</title>
    <style>
        body {
            font-family: Arial, Helvetica, sans-serif;
            background-color: #ffffff;
            color: #333333;
            margin: 0;
            padding: 0;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }
        .portal-container {
            max-width: 960px;
            margin: 40px auto;
            padding: 20px 40px;
        }
        .logo-area {
            margin-bottom: 35px;
        }
        /* Fortinet Style Logo Replica */
        .forti-logo {
            display: grid;
            grid-template-columns: repeat(3, 22px);
            grid-template-rows: repeat(3, 12px);
            gap: 4px;
            width: fit-content;
        }
        .forti-logo div {
            background-color: #e32526;
            border-radius: 2px;
        }
        .cell-hide {
            background-color: transparent !important;
        }
        .header-title {
            font-size: 32px;
            font-weight: bold;
            color: #555555;
            margin: 0 0 25px 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .instruction-block {
            font-size: 14px;
            line-height: 1.7;
            color: #666666;
            margin-bottom: 30px;
        }
        .instruction-block strong {
            color: #444444;
        }
        .email-highlight {
            color: #0056b3;
            text-decoration: none;
        }
        .form-container {
            margin-top: 25px;
            max-width: 400px;
        }
        .form-row {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
        }
        .form-label {
            width: 110px;
            font-size: 14px;
            color: #444444;
        }
        .form-input {
            flex: 1;
            padding: 5px 8px;
            font-size: 14px;
            border: 1px solid #cccccc;
            background-color: #ffffff;
            color: #333333;
            outline: none;
        }
        .submit-btn {
            background-color: #337ab7;
            color: #ffffff;
            border: 1px solid #2e6da4;
            padding: 6px 16px;
            font-size: 14px;
            cursor: pointer;
            border-radius: 4px;
            margin-top: 10px;
            margin-left: 110px;
            transition: background-color 0.2s;
        }
        .submit-btn:hover {
            background-color: #286090;
        }
        .ip-footer {
            margin-top: 50px;
            font-size: 12px;
            color: #bbbbbb;
            border-top: 1px solid #eeeeee;
            padding-top: 10px;
        }
    </style>
</head>
<body>
    <div class="portal-container">
        <div class="logo-area">
            <div class="forti-logo">
                <div></div><div class="cell-hide"></div><div></div>
                <div></div><div></div><div></div>
                <div></div><div class="cell-hide"></div><div></div>
            </div>
        </div>
        <h1 class="header-title">Authentication Required</h1>
        <div class="instruction-block">
            <strong>Instructions de connexion à Internet :</strong><br><br>
            <strong>Nom d'utilisateur (Username) :</strong> Il correspond à la première partie de votre adresse e-mail, avant le symbole "@". Par exemple, si votre adresse e-mail est : <span class="email-highlight">admin@smartcare.com</span>,<br><br>
            votre nom d'utilisateur sera admin.<br><br>
            <strong>Mot de passe (Password) :</strong> Il s'agit de votre identifiant réseau.<br><br>
            En cas de réclamation ou problème technique, merci d'envoyer un e-mail à : <a href="#" class="email-highlight">support@smartcare.com</a><br><br>
            Please enter your username and password to continue.
        </div>
        <div class="form-container">
            <?php if ($authError): ?>
            <div style="background-color: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; padding: 10px; margin-bottom: 15px; border-radius: 4px; font-size: 12.5px; text-align: center; font-family: sans-serif;">
                <?= htmlspecialchars($authError) ?>
            </div>
            <?php endif; ?>
            <form action="" method="POST">
                <div class="form-row">
                    <label class="form-label">Username</label>
                    <input type="text" name="fw_user" class="form-input" autocomplete="off" required>
                </div>
                <div class="form-row">
                    <label class="form-label">Password</label>
                    <input type="password" name="fw_pass" class="form-input" autocomplete="off" required>
                </div>
                <button type="submit" class="submit-btn">Continue</button>
            </form>
        </div>
        <div class="ip-footer">
            Client Identification ID: <?= htmlspecialchars($clientIp) ?> | Firewall Intercept Level 3
        </div>
    </div>
</body>
</html>
        <?php
        exit;
    }
    
    // Dynamically detect protocol (HTTP or HTTPS)
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') 
               || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
               || (!empty($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
    
    $scheme = $isHttps ? 'https' : 'http';
    
    // Dynamically detect domain/host
    $host = $_SERVER['HTTP_HOST'] ?? null;
    
    if ($host) {
        $dynamicUri = $scheme . '://' . $host;
    } else {
        // Fallback if executed without HTTP request (CLI)
        $localIp = gethostbyname(gethostname());
        if (!$localIp || $localIp === '127.0.0.1') {
            $localIp = '127.0.0.1';
        }
        $dynamicUri = $scheme . '://smartcare.' . $localIp . '.nip.io:8000';
    }
    
    $_SERVER['DEFAULT_URI'] = $dynamicUri;
    $_ENV['DEFAULT_URI'] = $dynamicUri;

    static $printed = false;
    if (!$printed && PHP_SAPI === 'cli-server') {
        error_log("\n======================================================================");
        error_log("🚀 [SMARTCARE] ACCÈS MOBILE & PC : $dynamicUri");
        error_log("======================================================================\n");
        $printed = true;
    }

    return new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
};
