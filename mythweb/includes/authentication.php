<?php
require_once 'includes/permissions.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

define('SESSION_TIMEOUT_SECONDS', 7776000);
define('MAX_LOGIN_ATTEMPTS', 10);
define('LOCKOUT_TIME_SECONDS', 500);

function get_safe_redirect_url(?string $url): string {
    $default = 'index.php';
    if (empty($url)) return $default;
    $url = str_replace(["\r", "\n"], '', $url);
    if (preg_match('/^(\/|#|\?)/', $url) && !preg_match('/^[\/\\\\]{2,}/', $url)) {
        $parsed = parse_url($url);
        if (isset($parsed['host']) || isset($parsed['scheme'])) return $default;
        return filter_var($url, FILTER_DEFAULT);
    }
    return $default;
}

function get_client_ip(): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function is_valid_hex(string $hash, int $length = 64): bool {
    return (bool)preg_match('/^[a-f0-9]{' . $length . '}$/i', $hash);
}

function sanitize_username(string $username): string {
    return strtolower(preg_replace('/[^a-zA-Z0-9_\.\-]/', '', trim($username)));
}

header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("Referrer-Policy: strict-origin-when-cross-origin");

$client_ip = get_client_ip();
$remote_addr = $_SERVER['REMOTE_ADDR'] ?? '';
$is_whitelisted = in_array($remote_addr, ['127.0.0.1', '::1'], true);

$raw_redirect_uri = $_SERVER['REDIRECT_URL'] ?? $_SERVER['REQUEST_URI'] ?? '';
$redirect_uri = get_safe_redirect_url($raw_redirect_uri);

if (isset($_GET['logout'])) {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
    header("Location: " . root_url);
    exit();
}

global $db;
$db_error = null;

// Setup Tables
if (is_object($db)) {
    try {
        $db->query("CREATE TABLE IF NOT EXISTS mythweb_users (
            username VARCHAR(128) NOT NULL PRIMARY KEY,
            stored_key VARCHAR(64) NOT NULL,
			token VARCHAR(64) NOT NULL,
            isAdmin TINYINT(1) NOT NULL DEFAULT 0,
            allowRemote TINYINT(1) NOT NULL DEFAULT 1,
            allowMusic TINYINT(1) NOT NULL DEFAULT 1,
            allowVideo TINYINT(1) NOT NULL DEFAULT 1,
            allowDelete TINYINT(1) NOT NULL DEFAULT 1
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        $db->query("CREATE TABLE IF NOT EXISTS mythweb_ip_limits (
            ip_address VARCHAR(45) NOT NULL PRIMARY KEY,
            failed_attempts INT NOT NULL DEFAULT 0,
            last_failed INT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
    } catch (Exception $e) {
        $db_error = "Database setup failed.";
    }
} else {
    $db_error = "Global \$db handle unavailable.";
}

function get_db_ip_rate_limit(string $ip): array {
    global $db;
    if (!filter_var($ip, FILTER_VALIDATE_IP) || !is_object($db)) return ['count' => 0, 'last_failed' => 0];
    try {
        $result = $db->query("SELECT failed_attempts, last_failed FROM mythweb_ip_limits WHERE ip_address = ?", [$ip]);
        if ($result && $row = $result->fetch_assoc()) {
            return ['count' => (int)$row['failed_attempts'], 'last_failed' => (int)$row['last_failed']];
        }
    } catch (Exception $e) {}
    return ['count' => 0, 'last_failed' => 0];
}

function update_db_ip_rate_limit(string $ip, int $count, int $last_failed): void {
    global $db;
    if (!is_object($db)) return;
    try {
        if ($count <= 0) {
            $db->query("DELETE FROM mythweb_ip_limits WHERE ip_address = ?", [$ip]);
        } else {
            $db->query(
                "INSERT INTO mythweb_ip_limits (ip_address, failed_attempts, last_failed) 
                 VALUES (?, ?, ?) 
                 ON DUPLICATE KEY UPDATE failed_attempts = VALUES(failed_attempts), last_failed = VALUES(last_failed)",
                [$ip, $count, $last_failed]
            );
        }
    } catch (Exception $e) {}
}

$has_admin = false;
if (is_object($db) && $db_error === null) {
    try {
        $has_admin = (int)$db->query_col('SELECT COUNT(*) FROM mythweb_users WHERE isAdmin = 1') > 0;
    } catch (Exception $e) {
        $has_admin = false;
    }
}

$now = time();
$ip_limit_data = get_db_ip_rate_limit($client_ip);
$failed_attempts = $ip_limit_data['count'];
$last_failed_time = $ip_limit_data['last_failed'];

if (empty($_SESSION['authenticated']) && $failed_attempts >= MAX_LOGIN_ATTEMPTS
        && ($now - $last_failed_time) < LOCKOUT_TIME_SECONDS) {
    $remaining = ceil((LOCKOUT_TIME_SECONDS - ($now - $last_failed_time)) / 60);
    renderAuthPage("Too many failed attempts ({$failed_attempts}/" . MAX_LOGIN_ATTEMPTS . "). Account locked. Try again in {$remaining} minutes.");
}

// ACCOUNT CREATION - only from localhost, and only while there is no admin
if (isset($_POST['create_user'])) {
    if ($has_admin) {
        renderAuthPage("New accounts can only be created by an admin, under Settings > Security.");
    }
    if (!$is_whitelisted) {
        renderAuthPage("", true);
    }

    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        renderAuthPage("Invalid security token.", true);
    }

    $login = $_POST['access_login'] ?? '';
    try {
        // One at a time, so that two requests can't both create an admin.  Released when the request ends.
        $db->query_col('SELECT GET_LOCK("mythweb_first_admin", 10)');
        if ($db->query_col('SELECT COUNT(*) FROM mythweb_users WHERE isAdmin = 1')) {
            renderAuthPage("");
        }
        $error = add_account($login, $_POST['access_password'] ?? '',
                             ['isAdmin' => 1, 'allowRemote' => 1, 'allowMusic' => 1, 'allowVideo' => 1, 'allowDelete' => 1]);
        if ($error !== null) {
            renderAuthPage($error, true);
        }
        $token = $db->query_col('SELECT token FROM mythweb_users WHERE username = ?', sanitize_username($login));
    } catch (Exception $e) {
        renderAuthPage("A database error occurred while creating the user account.", true);
    }

    session_regenerate_id(true);
    update_db_ip_rate_limit($client_ip, 0, 0);
    $_SESSION['authenticated'] = true;
    $_SESSION['last_activity'] = time();
	$_SESSION['user_token']    = $token;

    header("Location: " . get_safe_redirect_url($redirect_uri));
    exit();
}

if (!$has_admin) {
    renderAuthPage($db_error ?? "", true);
}

// LOGIN VERIFICATION
if (isset($_POST['access_password'])) {
    $submitted_csrf = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $submitted_csrf)) {
        http_response_code(403);
        renderAuthPage("Invalid or expired session token (CSRF check failed).");
        exit();
    }

    $login           = sanitize_username($_POST['access_login'] ?? '');
    $submitted_proof = trim($_POST['access_password'] ?? '');
    $posted_nonce    = trim($_POST['submitted_nonce'] ?? '');
    
    $active_nonces   = $_SESSION['login_nonces'] ?? [];
    $db_stored_key   = null;

    $failed_attempts = MAX_LOGIN_ATTEMPTS + 1;
    try {
        $db->query('INSERT INTO mythweb_ip_limits (ip_address, failed_attempts, last_failed)
                    VALUES (?, 1, ?)
                    ON DUPLICATE KEY UPDATE
                        failed_attempts = IF(last_failed < ?, 1, failed_attempts + 1),
                        last_failed     = VALUES(last_failed)',
                   [$client_ip, $now, $now - LOCKOUT_TIME_SECONDS]);
        $failed_attempts = (int)$db->query_col('SELECT failed_attempts FROM mythweb_ip_limits WHERE ip_address = ?', [$client_ip]);
    } catch (Exception $e) {}
    if ($failed_attempts > MAX_LOGIN_ATTEMPTS) {
        unset($_SESSION['login_nonces']);
        renderAuthPage("Too many failed attempts (" . MAX_LOGIN_ATTEMPTS . "/" . MAX_LOGIN_ATTEMPTS . "). Account locked.");
    }

    if (is_object($db)) {
        try {
            $result = $db->query("SELECT stored_key, token FROM mythweb_users WHERE username = ?", [$login]);
            if ($result && $row = $result->fetch_assoc()) {
                $db_stored_key = $row['stored_key'];
				$db_user_token = $row['token'];
            }
        } catch (Exception $e) {}
    }

    $nonce_valid_in_session = in_array($posted_nonce, $active_nonces, true);
    $authenticated = false;

    if ($nonce_valid_in_session && is_valid_hex($submitted_proof, 64)) {
        if (!empty($db_stored_key)) {
            // 1. ClientSignature = HMAC-SHA256(data: hex2bin(posted_nonce), key: hex2bin(db_stored_key))
            $client_signature = hash_hmac('sha256', hex2bin($posted_nonce), hex2bin($db_stored_key), true);
            
            // 2. Recover ClientKey = ClientProof XOR ClientSignature
            $proof_bytes = hex2bin($submitted_proof);
            $recovered_client_key = $proof_bytes ^ $client_signature;

            // 3. Verify: SHA256(Recovered ClientKey) == db_stored_key
            $expected_stored_key = hash('sha256', $recovered_client_key);

            if (hash_equals(strtolower($db_stored_key), $expected_stored_key)) {
                $authenticated = true;
            }
        } else {
            // Constant-time execution path for invalid usernames
            $dummy_stored_key = hash('sha256', 'dummy_value');
            $dummy_sig = hash_hmac('sha256', hex2bin($posted_nonce), hex2bin($dummy_stored_key), true);
            $dummy_client_key = hex2bin($submitted_proof) ^ $dummy_sig;
            hash_equals($dummy_stored_key, hash('sha256', $dummy_client_key));
        }
    }

    unset($_SESSION['login_nonces']);

    if ($authenticated) {
        session_regenerate_id(true);
        update_db_ip_rate_limit($client_ip, 0, 0);
        $_SESSION['authenticated'] = true;
        $_SESSION['last_activity'] = time();
		$_SESSION['user_token'] = $db_user_token;

        header("Location: " . get_safe_redirect_url($redirect_uri));
        exit();
    } else {
        $remaining_attempts = MAX_LOGIN_ATTEMPTS - $failed_attempts;
        if ($remaining_attempts > 0) {
            renderAuthPage("Invalid username or password. ({$remaining_attempts} attempt(s) remaining)");
        } else {
            renderAuthPage("Too many failed attempts (" . MAX_LOGIN_ATTEMPTS . "/" . MAX_LOGIN_ATTEMPTS . "). Account locked.");
        }
    }
}

if (empty($_SESSION['authenticated']) || $_SESSION['authenticated'] !== true) {
    renderAuthPage("");
}

if (!current_account()) {
	$_SESSION = [];
	renderAuthPage("");
}

if (isset($_SESSION['last_activity']) && ($now - $_SESSION['last_activity'] > SESSION_TIMEOUT_SECONDS)) {
    $_SESSION = [];
    session_destroy();
    renderAuthPage("Your session has expired. Please log in again.");
}
$_SESSION['last_activity'] = $now;

function csrf_token(): string {
    return (string)($_SESSION['csrf_token'] ?? '');
}

function csrf_query(): string {
    return 'csrf_token=' . rawurlencode(csrf_token());
}

function csrf_request_valid(): bool {
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ($_GET['csrf_token'] ?? ''));
    return is_string($sent) && $sent !== '' && csrf_token() !== '' && hash_equals(csrf_token(), $sent);
}

function csrf_reject(): void {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Security token missing or out of date. Go back, reload the page and try again.');
}

// Every POST, and every GET that changes something, must carry the session token
$csrf_get_actions = array(
    'tv'       => array('delete', 'undelete', 'toggle_autoexpire', 'job', 'forget_old',
                        'never_record', 'default', 'dontrec', 'record', 'activate'),
    'settings' => array('save', 'delete'),
);
$csrf_module = (isset($Path) && is_array($Path)) ? (string)($Path[0] ?? '') : '';

// Feeds are read only
if ($csrf_module === 'rss' || $csrf_module === 'ical') {
    $feed_actions = array_flip($csrf_get_actions[$Path[1] ?? ''] ?? array());
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' || array_intersect_key($_GET, $feed_actions)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('Feeds are read only.');
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!csrf_request_valid())
        csrf_reject();
}
elseif (isset($csrf_get_actions[$csrf_module])) {
    foreach ($csrf_get_actions[$csrf_module] as $csrf_param) {
        if (isset($_GET[$csrf_param]) && !csrf_request_valid())
            csrf_reject();
    }
}

if (isset($_GET['TRIGGER_MYTHWEB_LOCKDOWN']) && !csrf_request_valid()) {
    unset($_GET['TRIGGER_MYTHWEB_LOCKDOWN'], $_REQUEST['TRIGGER_MYTHWEB_LOCKDOWN']);
}

function renderAuthPage(string $error_msg = '', bool $create_admin = false) {
    global $is_whitelisted;

    if (!isset($_SESSION['login_nonces']) || !is_array($_SESSION['login_nonces'])) {
        $_SESSION['login_nonces'] = [];
    }

    $nonce = bin2hex(random_bytes(32));
    $_SESSION['login_nonces'][] = $nonce;
    if (count($_SESSION['login_nonces']) > 5) {
        array_shift($_SESSION['login_nonces']);
    }
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Authentication Required</title>
  <meta name="robots" content="noindex, nofollow">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <style>
    body { background-color: #101a29; color: #ffffff; font-family: sans-serif; text-align: center; margin-top: 50px; }
    .card { background-color: #335555; border: 1px solid #9090b0; display: inline-block; padding: 20px; text-align: left; min-width: 340px; }
    .header { background-color: #265990; border: 1px solid #9090b0; padding: 10px; font-size: 24px; color: #ff5555; text-align: center; }
    .alert { background-color: #443300; border: 1px solid #ffdd55; color: #ffdd55; padding: 10px; margin-bottom: 15px; width: 340px; margin: 10px auto; }
    .error { color: #ff8888; font-weight: bold; margin-bottom: 10px; overflow-wrap: anywhere; }
    input[type="text"], input[type="password"] { width: 100%; padding: 8px; margin: 6px 0 15px 0; box-sizing: border-box; }
    input[type="submit"] { width: 100%; background-color: #226633; border: 1px solid #77bb88; color: #fff; padding: 10px; cursor: pointer; font-weight: bold; }
    input[type="submit"]:hover { background-color: #2e8b46; }

    @media screen and (max-width: 480px) {
        body { margin-top: 20px; padding: 0 10px; }
        .card, .alert, .header {
            min-width: 0;
            width: 100%;
            box-sizing: border-box;
        }
        input[type="text"], input[type="password"] {
            font-size: 16px; /* Prevents auto-zoom on mobile safari */
        }
    }
  </style>

<script src="<?php echo root_url.'js/crypto-js.min.js' ?>" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script src="<?php echo root_url.'js/account_keys.js' ?>"></script>

<script type="text/javascript">
  function generateLoginProof(clientKeyWA, storedKeyHex, nonceHex) {
      const nonceWA = hexToWordArray(nonceHex);
      const storedKeyWA = hexToWordArray(storedKeyHex);
      
      // ClientSignature = HMAC-SHA256(data: Nonce, key: StoredKey)
      const clientSignatureWA = CryptoJS.HmacSHA256(nonceWA, storedKeyWA);
      
      // Convert WordArrays to 32-byte Uint8Arrays for XOR
      const clientKeySigBytes = hexToBytes(wordArrayToHex(clientKeyWA));
      const clientSigBytes = hexToBytes(wordArrayToHex(clientSignatureWA));
      
      // ClientProof = ClientKey XOR ClientSignature
      const proofBytes = new Uint8Array(32);
      for (let i = 0; i < 32; i++) {
          proofBytes[i] = clientKeySigBytes[i] ^ clientSigBytes[i];
      }
      
      return bytesToHex(proofBytes);
  }

  function hexToBytes(hex) {
      const bytes = new Uint8Array(hex.length / 2);
      for (let i = 0; i < hex.length; i += 2) {
          bytes[i / 2] = parseInt(hex.substr(i, 2), 16);
      }
      return bytes;
  }

  function bytesToHex(bytes) {
      return Array.from(bytes).map(b => b.toString(16).padStart(2, '0')).join('');
  }

  let isProcessingAuth = false;

function handleFormSubmit(e) {
    e.preventDefault();

    if (isProcessingAuth) return false;

    const form = document.getElementById('authform');
    const userInput = document.getElementById('access_login');
    const passInput = document.getElementById('access_password');
    const confirmPassInput = document.getElementById('confirm_password');
    const nonceInput = document.getElementById('submitted_nonce');
    const createFlag = document.getElementById('create_user_flag');

    if (!passInput.value || (userInput && !userInput.value)) return false;

    if (createFlag && confirmPassInput) {
        if (passInput.value !== confirmPassInput.value) {
            alert("Passwords do not match.");
            return false;
        }
    }

    isProcessingAuth = true;

    const rawUser = userInput 
        ? userInput.value.trim().toLowerCase().replace(/[^a-zA-Z0-9_\.\-]/g, '') 
        : '';
        
    if (userInput) userInput.value = rawUser;
    const rawPass = passInput.value;

    try {
        if (createFlag) {
            if (confirmPassInput) confirmPassInput.value = '';

            const keys = deriveClientKeys(rawPass, ACCOUNT_SALT);
            passInput.value = keys.storedKeyHex;
            form.submit();
            return false;
        }

        const keys = deriveClientKeys(rawPass, ACCOUNT_SALT);
        const serverNonce = nonceInput ? nonceInput.value.trim() : '';

        // Generate SCRAM proof: ClientKey XOR HMAC(data: Nonce, key: StoredKey)
        const proof = generateLoginProof(keys.clientKeyWA, keys.storedKeyHex, serverNonce);
        passInput.value = proof;
        form.submit();
    } catch (err) {
        isProcessingAuth = false;
        alert("Authentication processing error: " + err.message);
    }

    return false;
}
</script>
</head>
<body>
  <div class="header">
    <?php echo $create_admin ? 'Create Admin' : 'Login'; ?>
  </div>
  <br />

  <?php if ($create_admin): ?>
    <div class="alert">
      <strong>Notice:</strong> No admin account exists.
    </div>
  <?php endif; ?>

  <?php if (!empty($error_msg)): ?>
    <div class="error"><?php echo htmlspecialchars($error_msg, ENT_QUOTES, 'UTF-8'); ?></div>
  <?php endif; ?>

  <div class="card">
    <?php if ($create_admin && $is_whitelisted): ?>
		<form method="post" id="authform" onsubmit="return handleFormSubmit(event);">
		  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>" />
		  <input type="hidden" id="create_user_flag" name="create_user" value="1" />
		  
		  <h3>Register Account</h3>
		  
		  <label for="access_login">Username:</label>
		  <input 
			type="text" 
			name="access_login" 
			id="access_login" 
			required 
			minlength="4" 
			pattern="[a-zA-Z0-9_\.\-]{4,}"
			title="Username must be at least 4 characters long." 
			autocomplete="username" 
			autofocus 
		  />
		  
		  <label for="access_password">Password:</label>
		  <input 
			type="password" 
			id="access_password" 
			name="access_password" 
			required 
			minlength="5" 
			title="Password must be at least 5 characters long." 
			autocomplete="new-password" 
		  />
		  
		 <label for="confirm_password">Confirm Password:</label>
		 <input 
		   type="password" 
		   id="confirm_password" 
		   required 
		   minlength="5" 
		   title="Password must be at least 5 characters long." 
		   autocomplete="new-password" 
		 />
					
		  <input type="submit" style="background-color: #0000FF;" value="Create User" />
		</form>

    <?php elseif ($create_admin): ?>
      <p style="color: #ffdd55;">New accounts can only be created on localhost.</p>

    <?php else: ?>
      <form method="post" id="authform" onsubmit="return handleFormSubmit(event);">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>" />
        <input type="hidden" name="submitted_nonce" id="submitted_nonce" value="<?php echo htmlspecialchars(trim($nonce), ENT_QUOTES, 'UTF-8'); ?>" />
		
        <label for="access_login">Username:</label>
        <input type="text" name="access_login" id="access_login" required autocomplete="username" autofocus />

        <label for="access_password">Password:</label>
        <input type="password" id="access_password" name="access_password" required autocomplete="current-password" />

        <input type="submit" value="Login" />
      </form>
    <?php endif; ?>
  </div>

</body>
</html>
<?php
    exit();
}