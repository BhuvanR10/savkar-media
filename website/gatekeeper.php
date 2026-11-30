<?php
/**
 * ======================================================================
 * SAVKAR MEDIA — AUTOMATED SYSTEM GATEKEEPER & REMOTE SWITCH
 * ======================================================================
 * Allows remote toggle of website status between "active" and "disabled"
 * (Scheduled Maintenance) via GitHub remote config or local config.
 */

// 1. CONFIGURATION
define('REMOTE_CONFIG_URL', 'https://raw.githubusercontent.com/BhuvanR10/savkar-media/main/website/site-control.json');
define('CACHE_FILE', __DIR__ . '/.sys_cache_status.json');
define('CACHE_LIFETIME_SECONDS', 20);
define('ADMIN_BYPASS_TOKEN', 'savkar_admin_preview_2026');

// 2. CHECK ADMIN BYPASS (Cookie or Query Param)
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

$isAdmin = false;

// Clear preview if requested (?clear_preview=1 or ?preview=clear)
if (isset($_GET['clear_preview']) || (isset($_GET['preview']) && $_GET['preview'] === 'clear')) {
    unset($_SESSION['savkar_admin_bypass']);
    @setcookie('savkar_admin_bypass', '', time() - 3600, '/');
    $isAdmin = false;
} elseif (isset($_GET['preview']) && $_GET['preview'] === ADMIN_BYPASS_TOKEN) {
    $_SESSION['savkar_admin_bypass'] = ADMIN_BYPASS_TOKEN;
    @setcookie('savkar_admin_bypass', ADMIN_BYPASS_TOKEN, time() + (86400 * 7), '/');
    $isAdmin = true;
} elseif ((isset($_SESSION['savkar_admin_bypass']) && $_SESSION['savkar_admin_bypass'] === ADMIN_BYPASS_TOKEN) ||
          (isset($_COOKIE['savkar_admin_bypass']) && $_COOKIE['savkar_admin_bypass'] === ADMIN_BYPASS_TOKEN)) {
    $isAdmin = true;
}

// 3. FETCH OR LOAD STATUS
$statusData = null;
$now = time();

// A. Check local site-control.json directly first
if (file_exists(__DIR__ . '/site-control.json')) {
    $localJson = @file_get_contents(__DIR__ . '/site-control.json');
    if ($localJson) {
        $localData = @json_decode($localJson, true);
        if ($localData && isset($localData['status']) && in_array($localData['status'], ['disabled', 'maintenance'])) {
            $statusData = $localData;
        }
    }
}

// B. If not disabled locally, check cache or remote GitHub
if (!$statusData) {
    if (file_exists(CACHE_FILE) && ($now - filemtime(CACHE_FILE) < CACHE_LIFETIME_SECONDS)) {
        $cached = @file_get_contents(CACHE_FILE);
        if ($cached) {
            $statusData = @json_decode($cached, true);
        }
    }

    if (!$statusData || !isset($statusData['status'])) {
        $remoteData = null;
        
        // Attempt cURL if available
        if (function_exists('curl_init')) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, REMOTE_CONFIG_URL . '?_t=' . $now);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 3);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_USERAGENT, 'SavkarMediaGatekeeper/1.0');
            $resp = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            if ($httpCode === 200 && $resp) {
                $remoteData = @json_decode($resp, true);
            }
        }
        
        // Fallback to file_get_contents
        if (!$remoteData && ini_get('allow_url_fopen')) {
            $ctx = stream_context_create([
                'http' => [
                    'timeout' => 3,
                    'header'  => "User-Agent: SavkarMediaGatekeeper/1.0\r\n"
                ]
            ]);
            $resp = @file_get_contents(REMOTE_CONFIG_URL . '?_t=' . $now, false, $ctx);
            if ($resp) {
                $remoteData = @json_decode($resp, true);
            }
        }
        
        if ($remoteData && isset($remoteData['status'])) {
            $statusData = $remoteData;
            @file_put_contents(CACHE_FILE, json_encode($statusData));
        } elseif (file_exists(CACHE_FILE)) {
            $cached = @file_get_contents(CACHE_FILE);
            $statusData = @json_decode($cached, true);
        }
    }
}

// Default to active if network or parse error occurs (fail-open safety)
if (!$statusData || !isset($statusData['status'])) {
    if (file_exists(__DIR__ . '/site-control.json')) {
        $localJson = @file_get_contents(__DIR__ . '/site-control.json');
        if ($localJson) {
            $statusData = @json_decode($localJson, true);
        }
    }
    if (!$statusData || !isset($statusData['status'])) {
        $statusData = [
            'status' => 'active',
            'maintenance_title' => 'Website Under Scheduled Maintenance',
            'maintenance_subtitle' => 'We are currently performing routine system upgrades and performance enhancements.',
            'maintenance_message' => 'Our digital platform is temporarily paused for scheduled maintenance. All services, portfolios, and customer portals will be restored shortly.',
            'contact_phone' => '+91 97431 55527',
            'contact_whatsapp' => 'https://wa.me/919743155527'
        ];
    }
}

$isSiteActive = ($statusData['status'] === 'active');

// 4. IF DISABLED AND NOT ADMIN -> RENDER HIGH-END MAINTENANCE SCREEN
if (!$isSiteActive && !$isAdmin) {
    http_response_code(503);
    header('Retry-After: 3600');
    header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    $title = htmlspecialchars($statusData['maintenance_title'] ?? 'Website Under Scheduled Maintenance');
    $subtitle = htmlspecialchars($statusData['maintenance_subtitle'] ?? 'We are currently performing routine system upgrades and performance enhancements.');
    $message = htmlspecialchars($statusData['maintenance_message'] ?? 'Our digital platform is temporarily paused for scheduled maintenance. All services, portfolios, and customer portals will be restored shortly.');
    $phone = htmlspecialchars($statusData['contact_phone'] ?? '+91 97431 55527');
    $whatsapp = htmlspecialchars($statusData['contact_whatsapp'] ?? 'https://wa.me/919743155527');
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $title; ?> — SAVKAR MEDIA</title>
    <link rel="icon" type="image/png" href="assets/savkar_logo_circle.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Space+Mono:ital,wght@0,400;0,700;1,400&family=Syne:wght@700;800;900&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-dark: #060608;
            --accent-lime: #a8ff53;
            --accent-glow: rgba(168, 255, 83, 0.4);
            --text-primary: #ffffff;
            --text-secondary: rgba(255, 255, 255, 0.65);
        }
        * { margin:0; padding:0; box-sizing:border-box; }
        body {
            background-color: var(--bg-dark);
            color: var(--text-primary);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem 1.5rem;
            position: relative;
            overflow-x: hidden;
        }
        body::before {
            content: '';
            position: absolute;
            top: 25%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 600px;
            height: 600px;
            background: radial-gradient(circle, rgba(168, 255, 83, 0.08) 0%, rgba(6, 6, 8, 0) 70%);
            pointer-events: none;
            z-index: 0;
        }
        .maint-container {
            max-width: 620px;
            width: 100%;
            text-align: center;
            position: relative;
            z-index: 1;
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 24px;
            padding: 3.5rem 2.5rem;
            box-shadow: 0 30px 60px rgba(0, 0, 0, 0.8), 0 0 40px rgba(168, 255, 83, 0.05);
            backdrop-filter: blur(12px);
        }
        .logo-wrap {
            margin-bottom: 2rem;
            position: relative;
            display: inline-block;
        }
        .logo-img {
            width: 90px;
            height: 90px;
            border-radius: 50%;
            border: 2px solid var(--accent-lime);
            box-shadow: 0 0 25px var(--accent-glow);
            animation: pulse-glow 3s infinite alternate;
        }
        @keyframes pulse-glow {
            0% { transform: scale(1); box-shadow: 0 0 20px var(--accent-glow); }
            100% { transform: scale(1.04); box-shadow: 0 0 35px rgba(168, 255, 83, 0.7); }
        }
        .badge-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 14px;
            background: rgba(168, 255, 83, 0.1);
            border: 1px solid rgba(168, 255, 83, 0.35);
            border-radius: 20px;
            font-family: 'Space Mono', monospace;
            font-size: 0.7rem;
            letter-spacing: 0.1em;
            color: var(--accent-lime);
            text-transform: uppercase;
            margin-bottom: 1.5rem;
        }
        .pulse-dot {
            width: 7px;
            height: 7px;
            background: var(--accent-lime);
            border-radius: 50%;
            box-shadow: 0 0 8px var(--accent-lime);
            animation: blink 1.5s infinite;
        }
        @keyframes blink {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.3; }
        }
        h1 {
            font-family: 'Syne', sans-serif;
            font-size: 2.2rem;
            font-weight: 900;
            line-height: 1.15;
            letter-spacing: -0.02em;
            margin-bottom: 1rem;
            text-transform: uppercase;
        }
        p.subtitle {
            font-size: 1.05rem;
            color: #ffffff;
            font-weight: 500;
            line-height: 1.6;
            margin-bottom: 0.75rem;
        }
        p.desc {
            font-size: 0.88rem;
            color: var(--text-secondary);
            line-height: 1.65;
            margin-bottom: 2.2rem;
        }
        .status-box {
            background: rgba(0, 0, 0, 0.4);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 12px;
            padding: 12px 16px;
            font-family: 'Space Mono', monospace;
            font-size: 0.72rem;
            color: var(--text-secondary);
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 2.2rem;
        }
        .status-box span.active-tag {
            color: var(--accent-lime);
            font-weight: 700;
        }
        .actions-row {
            display: flex;
            gap: 1rem;
            justify-content: center;
            flex-wrap: wrap;
        }
        .btn-whatsapp {
            background: var(--accent-lime);
            color: #000000;
            border: 1px solid var(--accent-lime);
            padding: 13px 24px;
            border-radius: 12px;
            font-family: 'Space Mono', monospace;
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.25s ease;
        }
        .btn-whatsapp:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(168, 255, 83, 0.4);
        }
        .btn-call {
            background: rgba(255, 255, 255, 0.04);
            color: #ffffff;
            border: 1px solid rgba(255, 255, 255, 0.15);
            padding: 13px 22px;
            border-radius: 12px;
            font-family: 'Space Mono', monospace;
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.25s ease;
        }
        .btn-call:hover {
            border-color: rgba(255, 255, 255, 0.4);
            background: rgba(255, 255, 255, 0.08);
        }
        .footer-note {
            margin-top: 2.5rem;
            font-family: 'Space Mono', monospace;
            font-size: 0.65rem;
            color: rgba(255, 255, 255, 0.35);
            letter-spacing: 0.06em;
        }
        @media (max-width: 600px) {
            .maint-container { padding: 2.5rem 1.5rem; }
            h1 { font-size: 1.65rem; }
            .actions-row { flex-direction: column; }
            .btn-whatsapp, .btn-call { width: 100%; justify-content: center; }
        }
    </style>
</head>
<body>
    <div class="maint-container">
        <div class="logo-wrap">
            <img src="assets/savkar_logo_circle.png" alt="Savkar Media" class="logo-img" onerror="this.style.display='none'">
        </div>
        <div class="badge-pill">
            <span class="pulse-dot"></span>
            <span>SYSTEM NOTICE</span>
        </div>
        <h1><?php echo $title; ?></h1>
        <p class="subtitle"><?php echo $subtitle; ?></p>
        <p class="desc"><?php echo $message; ?></p>
        <div class="status-box">
            <span>PLATFORM STATUS:</span>
            <span class="active-tag">UPGRADE IN PROGRESS</span>
        </div>
        <div class="actions-row">
            <a href="<?php echo $whatsapp; ?>" target="_blank" rel="noopener noreferrer" class="btn-whatsapp">
                <span>CONNECT ON WHATSAPP</span>
                <span>↗</span>
            </a>
            <a href="tel:<?php echo preg_replace('/[^0-9+]/', '', $phone); ?>" class="btn-call">
                <span>CALL DIRECT (<?php echo $phone; ?>)</span>
            </a>
        </div>
        <div class="footer-note">
            SAVKAR MEDIA ARCHITECTURE · ALL RIGHTS RESERVED
        </div>
    </div>
</body>
</html>
    <?php
    exit;
}

// 5. IF ACTIVE -> DISPATCH THE REQUESTED PAGE
$requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$requestUri = trim($requestUri, '/');

if ($requestUri === '' || $requestUri === 'index.html' || $requestUri === 'index.php') {
    $targetFile = __DIR__ . '/index.html';
} elseif ($requestUri === 'web-clients' || $requestUri === 'web-clients.html') {
    $targetFile = __DIR__ . '/web-clients.html';
} elseif ($requestUri === 'terms' || $requestUri === 'terms.html') {
    $targetFile = __DIR__ . '/terms.html';
} else {
    if (file_exists(__DIR__ . '/' . $requestUri) && is_file(__DIR__ . '/' . $requestUri)) {
        $targetFile = __DIR__ . '/' . $requestUri;
    } else {
        $targetFile = __DIR__ . '/index.html';
    }
}

if (file_exists($targetFile)) {
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    readfile($targetFile);
    exit;
} else {
    http_response_code(404);
    echo "Page not found";
    exit;
}
