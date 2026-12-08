<?php
require __DIR__ . '/includes/bootstrap.php';

$host = strtolower((string)parse_url('http://' . (string)($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
$demoEnabled = in_array($host, ['localhost', '127.0.0.1', '::1'], true)
    && getenv('APP_DEMO_SIGNUP_ENABLED') === 'true';

if (!$demoEnabled) {
    http_response_code(403);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Sign Up Unavailable | Golden Haven</title>
        <link rel="stylesheet" href="assets/css/styles.css">
    </head>
    <body class="auth-page">
        <div class="auth-card">
            <p class="eyebrow">Local demo only</p>
            <h1>Sign-up is unavailable here</h1>
            <p>The demo verification code does not verify Gmail ownership. For safety, this flow only runs on localhost when explicitly enabled.</p>
            <p>Run the PHP app locally with <code>APP_DEMO_SIGNUP_ENABLED=true</code> and open <code>http://localhost:8000/signup.php</code>.</p>
            <p class="back-link"><a href="login.php">Return to login</a></p>
        </div>
    </body>
    </html>
    <?php
    exit;
}

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$normalizeName = static function (string $name): string {
    return strtolower(trim((string)preg_replace('/\s+/', ' ', $name)));
};

if (!isset($_SESSION['signup_csrf'])) {
    $_SESSION['signup_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = (string)$_SESSION['signup_csrf'];
$signup = $_SESSION['local_signup'] ?? null;
$stage = is_array($signup) ? (!empty($signup['verified']) ? 'password' : 'verify') : 'start';
$error = '';
$notice = '';
$demoCode = is_array($signup) ? (string)($signup['demo_code'] ?? '') : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Nag-expire ang form. I-refresh ang page at subukan muli.';
    } else {
        $action = (string)($_POST['action'] ?? '');

        if ($action === 'begin') {
            unset($_SESSION['local_signup']);
            $fullName = trim((string)($_POST['full_name'] ?? ''));
            $email = normalize_gmail_address((string)($_POST['email'] ?? ''));
            $matches = [];

            if ($fullName === '' || $email === null) {
                $error = 'Ilagay ang buong pangalan at valid na Gmail address.';
            } else {
                foreach (load_json('tenants') as $tenant) {
                    if (($tenant['status'] ?? 'Active') === 'Active'
                        && strtolower(trim((string)($tenant['email'] ?? ''))) === $email
                        && $normalizeName((string)($tenant['full_name'] ?? '')) === $normalizeName($fullName)) {
                        $matches[] = $tenant;
                    }
                }

                if (count($matches) !== 1) {
                    $error = 'Walang iisang active tenant profile na tugma. Ipa-update muna sa admin ang pangalan at Gmail sa tenant record.';
                } else {
                    $demoCode = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                    $codeHash = password_hash($demoCode, PASSWORD_DEFAULT);
                    if ($codeHash === false) {
                        $error = 'Hindi makagawa ng demo verification code. Subukan muli.';
                    } else {
                        $_SESSION['local_signup'] = [
                            'tenant_id' => (string)$matches[0]['id'],
                            'full_name' => (string)$matches[0]['full_name'],
                            'email' => $email,
                            'demo_code' => $demoCode,
                            'code_hash' => $codeHash,
                            'expires_at' => time() + 600,
                            'verified' => false,
                        ];
                        $signup = $_SESSION['local_signup'];
                        $stage = 'verify';
                        $notice = 'Demo-only ito: ilagay ang code na ipinapakita sa ibaba. Walang email na ipinadala.';
                    }
                }
            }
        } elseif ($action === 'verify') {
            $signup = $_SESSION['local_signup'] ?? null;
            if (!is_array($signup) || time() > (int)($signup['expires_at'] ?? 0)) {
                unset($_SESSION['local_signup']);
                $signup = null;
                $stage = 'start';
                $demoCode = '';
                $error = 'Nag-expire ang demo code. Simulan muli ang sign-up.';
            } elseif (password_verify(trim((string)($_POST['verification_code'] ?? '')), (string)($signup['code_hash'] ?? ''))) {
                $_SESSION['local_signup']['verified'] = true;
                $signup = $_SESSION['local_signup'];
                $stage = 'password';
                $notice = 'Na-verify ang demo code. Gumawa ng bagong password.';
            } else {
                $stage = 'verify';
                $demoCode = (string)($signup['demo_code'] ?? '');
                $error = 'Mali ang demo code. Subukan muli.';
            }
        } elseif ($action === 'set-password') {
            $signup = $_SESSION['local_signup'] ?? null;
            if (!is_array($signup) || empty($signup['verified']) || time() > (int)($signup['expires_at'] ?? 0)) {
                unset($_SESSION['local_signup']);
                $signup = null;
                $stage = 'start';
                $demoCode = '';
                $error = 'Nag-expire ang sign-up session. Simulan muli.';
            } else {
                $password = (string)($_POST['new_password'] ?? '');
                $confirmPassword = (string)($_POST['confirm_password'] ?? '');

                if (strlen($password) < 8) {
                    $stage = 'password';
                    $error = 'Dapat hindi bababa sa 8 character ang password.';
                } elseif ($password !== $confirmPassword) {
                    $stage = 'password';
                    $error = 'Hindi magkapareho ang password at confirmation.';
                } else {
                    $tenants = load_json('tenants');
                    $tenantExists = false;
                    foreach ($tenants as $tenant) {
                        if ((string)($tenant['id'] ?? '') === (string)$signup['tenant_id']
                            && strtolower(trim((string)($tenant['email'] ?? ''))) === (string)$signup['email']
                            && $normalizeName((string)($tenant['full_name'] ?? '')) === $normalizeName((string)$signup['full_name'])
                            && ($tenant['status'] ?? 'Active') === 'Active') {
                            $tenantExists = true;
                            break;
                        }
                    }

                    $users = load_json('users');
                    $accountIndex = null;
                    $emailInUse = false;
                    foreach ($users as $index => $user) {
                        $belongsToTenant = ($user['role'] ?? '') === 'tenant'
                            && (string)($user['tenant_id'] ?? '') === (string)$signup['tenant_id'];
                        $usesEmail = strtolower((string)($user['email'] ?? '')) === (string)$signup['email']
                            || strtolower((string)($user['username'] ?? '')) === (string)$signup['email'];

                        if ($usesEmail && !$belongsToTenant) {
                            $emailInUse = true;
                        }
                        if ($belongsToTenant && $accountIndex === null) {
                            $accountIndex = $index;
                        }
                    }

                    if (!$tenantExists || $emailInUse) {
                        unset($_SESSION['local_signup']);
                        $signup = null;
                        $stage = 'start';
                        $error = 'Hindi na tugma ang tenant profile. Makipag-ugnayan sa admin.';
                    } else {
                        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                        if ($passwordHash === false) {
                            $stage = 'password';
                            $error = 'Hindi ma-save ang password. Subukan muli.';
                        } else {
                            if ($accountIndex === null) {
                                $users[] = [
                                    'id' => 'U-' . date('ymdHis') . strtoupper(bin2hex(random_bytes(3))),
                                    'username' => (string)$signup['email'],
                                    'password_hash' => $passwordHash,
                                    'role' => 'tenant',
                                    'name' => (string)$signup['full_name'],
                                    'tenant_id' => (string)$signup['tenant_id'],
                                    'email' => (string)$signup['email'],
                                ];
                            } else {
                                $users[$accountIndex]['password_hash'] = $passwordHash;
                                $users[$accountIndex]['email'] = (string)$signup['email'];
                            }
                            save_json('users', $users);
                            unset($_SESSION['local_signup']);
                            $_SESSION['signup_success'] = 'Na-set na ang bagong password. Mag-login gamit ang Gmail address at password mo.';
                            redirect('login.php');
                        }
                    }
                }
            }
        } else {
            $error = 'Hindi kilalang sign-up request.';
        }
    }
}

$signup = $_SESSION['local_signup'] ?? null;
if (is_array($signup)) {
    $stage = !empty($signup['verified']) ? 'password' : 'verify';
    $demoCode = (string)($signup['demo_code'] ?? '');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up | Golden Haven</title>
    <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body class="auth-page">
    <div class="auth-card">
        <div class="auth-header">
            <p class="eyebrow">Local demo only</p>
            <h1><?= $stage === 'password' ? 'Set New Password' : 'Tenant Sign Up' ?></h1>
        </div>
        <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?= $escape($error) ?></div>
        <?php endif; ?>
        <?php if ($notice !== ''): ?>
            <div class="demo-box"><p><?= $escape($notice) ?></p></div>
        <?php endif; ?>

        <?php if ($stage === 'start'): ?>
            <form method="post" class="auth-form">
                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                <input type="hidden" name="action" value="begin">
                <label>Full name
                    <input type="text" name="full_name" autocomplete="name" required>
                </label>
                <label>Gmail
                    <input type="email" name="email" placeholder="name@gmail.com" autocomplete="email" required>
                </label>
                <button type="submit" class="btn btn-primary full-width">Continue</button>
            </form>
        <?php elseif ($stage === 'verify'): ?>
            <div class="demo-box">
                <p><strong>Local demo verification code</strong></p>
                <p><?= $escape($demoCode) ?></p>
                <p>Hindi ito ipinadala sa Gmail at hindi dapat gamitin sa public account.</p>
            </div>
            <form method="post" class="auth-form">
                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                <input type="hidden" name="action" value="verify">
                <label>Verification code
                    <input type="text" name="verification_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required>
                </label>
                <button type="submit" class="btn btn-primary full-width">Verify Demo Code</button>
            </form>
        <?php else: ?>
            <form method="post" class="auth-form">
                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                <input type="hidden" name="action" value="set-password">
                <label>New password
                    <span class="password-field">
                        <input type="password" name="new_password" minlength="8" autocomplete="new-password" required>
                        <button class="password-toggle" type="button" aria-label="Show password" aria-pressed="false" title="Show password">
                            <svg class="password-icon-show" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"></path><circle cx="12" cy="12" r="3"></circle><path class="password-icon-slash" d="m3 3 18 18"></path></svg>
                        </button>
                    </span>
                </label>
                <label>Confirm password
                    <span class="password-field">
                        <input type="password" name="confirm_password" minlength="8" autocomplete="new-password" required>
                        <button class="password-toggle" type="button" aria-label="Show password" aria-pressed="false" title="Show password">
                            <svg class="password-icon-show" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"></path><circle cx="12" cy="12" r="3"></circle><path class="password-icon-slash" d="m3 3 18 18"></path></svg>
                        </button>
                    </span>
                </label>
                <button type="submit" class="btn btn-primary full-width">Save New Password</button>
            </form>
        <?php endif; ?>

        <p class="back-link"><a href="login.php">Return to login</a></p>
    </div>
    <script src="assets/js/password-toggle.js"></script>
</body>
</html>
