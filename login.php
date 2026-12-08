<?php
require __DIR__ . '/includes/bootstrap.php';

$host = strtolower((string)parse_url('http://' . (string)($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
$demoForgotEnabled = in_array($host, ['localhost', '127.0.0.1', '::1'], true)
    && getenv('APP_DEMO_FORGOT_PASSWORD_ENABLED') === 'true';

if (isset($_GET['cancel_forgot'])) {
    unset($_SESSION['forgot_reset_username'], $_SESSION['forgot_stage']);
    redirect('login.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? 'login');

    if (!isset($_SESSION['auth_csrf'])) {
        $_SESSION['auth_csrf'] = bin2hex(random_bytes(32));
    }
    $csrfToken = (string)$_SESSION['auth_csrf'];

    if ($action === 'forgot') {
        if (!$demoForgotEnabled) {
            $_SESSION['forgot_error'] = 'Demo password reset ay available lamang sa local testing.';
            unset($_SESSION['forgot_reset_username'], $_SESSION['forgot_stage']);
        } else {
            $identifier = trim((string)($_POST['identifier'] ?? ''));
            $user = user_by_username($identifier);

            if ($user === null) {
                $_SESSION['forgot_error'] = 'Walang account na tumutugma sa username o number na ito.';
                $_SESSION['forgot_stage'] = 'identify';
            } else {
                $_SESSION['forgot_reset_username'] = (string)($user['username'] ?? $identifier);
                $_SESSION['forgot_stage'] = 'reset';
            }
        }

        redirect('login.php');
    }

    if ($action === 'reset-password') {
        if (!$demoForgotEnabled) {
            $_SESSION['forgot_error'] = 'Demo password reset ay available lamang sa local testing.';
            unset($_SESSION['forgot_reset_username'], $_SESSION['forgot_stage']);
        } elseif (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
            $_SESSION['forgot_error'] = 'Nag-expire ang reset form. Subukan muli.';
        } else {
            $username = (string)($_SESSION['forgot_reset_username'] ?? '');
            $newPassword = (string)($_POST['new_password'] ?? '');
            $confirmPassword = (string)($_POST['confirm_password'] ?? '');

            if ($username === '') {
                $_SESSION['forgot_error'] = 'Simulan muli ang forgot password process.';
                unset($_SESSION['forgot_stage']);
            } elseif (strlen($newPassword) < 8) {
                $_SESSION['forgot_error'] = 'Dapat hindi bababa sa 8 character ang password.';
                $_SESSION['forgot_stage'] = 'reset';
            } elseif ($newPassword !== $confirmPassword) {
                $_SESSION['forgot_error'] = 'Hindi magkapareho ang new password at confirm password.';
                $_SESSION['forgot_stage'] = 'reset';
            } else {
                $users = load_json('users');
                $accountFound = false;

                foreach ($users as $index => $user) {
                    if (strtolower((string)($user['username'] ?? '')) === strtolower($username)) {
                        $users[$index]['password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);
                        $accountFound = true;
                        break;
                    }
                }

                if (!$accountFound) {
                    $_SESSION['forgot_error'] = 'Hindi natagpuan ang account.';
                    unset($_SESSION['forgot_stage']);
                } else {
                    save_json('users', $users);
                    unset($_SESSION['forgot_reset_username'], $_SESSION['forgot_stage']);
                    $_SESSION['signup_success'] = 'Napalitan na ang password. Maaari ka nang mag-login.';
                }
            }
        }

        redirect('login.php');
    }

    if ($action === 'signup') {
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $number = trim((string)($_POST['number'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
            $_SESSION['signup_error'] = 'Nag-expire ang form. I-refresh ang page at subukan muli.';
        } elseif ($fullName === '' || preg_match('/^[0-9]{11}$/', $number) !== 1) {
            $_SESSION['signup_error'] = 'Ilagay ang full name at eksaktong 11-digit na number.';
        } elseif (strlen($password) < 8) {
            $_SESSION['signup_error'] = 'Dapat hindi bababa sa 8 character ang password.';
        } else {
            $tenants = load_json('tenants');
            $normalizeName = static fn (string $value): string =>
                strtolower(trim((string)preg_replace('/\s+/', ' ', $value)));
            $matchingTenants = [];
            $contactInUse = false;
            foreach ($tenants as $tenant) {
                if (trim((string)($tenant['contact'] ?? '')) !== $number) {
                    continue;
                }

                $contactInUse = true;
                if (strtolower((string)($tenant['status'] ?? 'Active')) === 'pending'
                    && $normalizeName((string)($tenant['full_name'] ?? '')) === $normalizeName($fullName)) {
                    $matchingTenants[] = $tenant;
                }
            }

            if (count($matchingTenants) > 1) {
                $_SESSION['signup_error'] = 'May higit sa isang tenant profile na tugma. Makipag-ugnayan sa admin.';
            } elseif (!$matchingTenants && $contactInUse) {
                $_SESSION['signup_error'] = 'Nagamit na ang number na ito sa ibang tenant profile. Makipag-ugnayan sa admin.';
            } else {
                $matchingTenant = $matchingTenants[0] ?? null;
                $users = load_json('users');
                $numberInUse = false;
                $tenantHasAccount = false;

                foreach ($users as $user) {
                    if (strtolower((string)($user['username'] ?? '')) === strtolower($number)) {
                        $numberInUse = true;
                    }
                    if ($matchingTenants
                        && ($user['role'] ?? '') === 'tenant'
                        && (string)($user['tenant_id'] ?? '') === (string)$matchingTenant['id']) {
                        $tenantHasAccount = true;
                    }
                }

                if ($numberInUse) {
                    $_SESSION['signup_error'] = 'May account na gumagamit ng number na ito.';
                } elseif ($tenantHasAccount) {
                    $_SESSION['signup_error'] = 'May account na ang tenant na ito. Mag-login gamit ang username na nakatalaga o makipag-ugnayan sa admin.';
                } else {
                    if ($matchingTenant === null) {
                        $matchingTenant = [
                            'id' => 'T-' . date('ymdHis') . strtoupper(bin2hex(random_bytes(3))),
                            'full_name' => $fullName,
                            'contact' => $number,
                            'emergency_contact' => '',
                            'move_in_date' => date('Y-m-d'),
                            'room_id' => '',
                            'status' => 'Pending',
                        ];
                        $tenants[] = $matchingTenant;
                        save_json('tenants', $tenants);
                        $matchingTenant = get_tenant_by_id((string)$matchingTenant['id']);
                    }

                    if ($matchingTenant === null) {
                        $_SESSION['signup_error'] = 'Hindi ma-save ang tenant profile. Subukan muli.';
                    } else {
                        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                        if ($passwordHash === false) {
                            $_SESSION['signup_error'] = 'Hindi ma-save ang password. Subukan muli.';
                        } else {
                            $users[] = [
                                'id' => 'U-' . date('ymdHis') . strtoupper(bin2hex(random_bytes(3))),
                                'username' => $number,
                                'password_hash' => $passwordHash,
                                'role' => 'tenant',
                                'name' => (string)$matchingTenant['full_name'],
                                'tenant_id' => (string)$matchingTenant['id'],
                            ];

                            save_json('users', $users);
                            $createdUser = user_by_username($number);
                            $createdTenant = $createdUser ? tenant_by_user($createdUser) : null;
                            if ($createdUser === null
                                || $createdTenant === null
                                || !password_verify($password, (string)($createdUser['password_hash'] ?? ''))) {
                                $_SESSION['signup_error'] = 'Hindi ma-save ang account. Subukan muli.';
                            } else {
                                unset($_SESSION['user']);
                                $_SESSION['signup_success'] = 'Matagumpay ang sign up. Maaari ka nang mag-login.';
                                redirect('login.php');
                            }
                        }
                    }
                }
            }
        }

        redirect('login.php');
    }

    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    $authenticatedUsers = array_values(array_filter(
        users_by_login_identifier($username),
        static fn (array $candidate): bool => password_verify(
            $password,
            (string)($candidate['password_hash'] ?? '')
        )
    ));
    if (count($authenticatedUsers) === 1) {
        $user = $authenticatedUsers[0];
        $_SESSION['user'] = $user;
        if (($user['role'] ?? '') === 'admin') {
            redirect('admin.php');
        }

        redirect('tenant.php');
    }

    $_SESSION['login_error'] = 'Invalid username, number, or password.';
}

if (!isset($_SESSION['auth_csrf'])) {
    $_SESSION['auth_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = (string)$_SESSION['auth_csrf'];
$error = $_SESSION['login_error'] ?? null;
unset($_SESSION['login_error']);
$success = $_SESSION['signup_success'] ?? null;
unset($_SESSION['signup_success']);
$signupError = $_SESSION['signup_error'] ?? null;
unset($_SESSION['signup_error']);
$forgotError = $_SESSION['forgot_error'] ?? null;
unset($_SESSION['forgot_error']);
$forgotStageName = (string)($_SESSION['forgot_stage'] ?? '');
$forgotStage = $forgotStageName === 'reset';
$forgotMode = $forgotStageName === 'identify' || $forgotStage;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Golden Haven</title>
    <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body class="auth-page">
    <div class="auth-card">
        <?php if (!$forgotMode): ?>
            <div class="auth-header">
                <p class="eyebrow">Secure access</p>
                <h1>Boarding House Portal</h1>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="demo-box"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>
        <?php if ($signupError): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($signupError) ?></div>
        <?php endif; ?>
        <?php if ($forgotError): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($forgotError) ?></div>
        <?php endif; ?>

        <?php if ($forgotStage): ?>
            <div class="auth-header">
                <p class="eyebrow">Password reset</p>
                <h2>New Password</h2>
            </div>
            <form method="post" class="auth-form">
                <input type="hidden" name="action" value="reset-password">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <label>
                    New Password
                    <span class="password-field">
                        <input type="password" name="new_password" placeholder="Enter new password" minlength="8" autocomplete="new-password" required>
                        <button class="password-toggle" type="button" aria-label="Show password" aria-pressed="false" title="Show password">
                            <svg class="password-icon-show" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"></path><circle cx="12" cy="12" r="3"></circle><path class="password-icon-slash" d="m3 3 18 18"></path></svg>
                        </button>
                    </span>
                </label>
                <label>
                    Confirm Password
                    <span class="password-field">
                        <input type="password" name="confirm_password" placeholder="Confirm new password" minlength="8" autocomplete="new-password" required>
                        <button class="password-toggle" type="button" aria-label="Show password" aria-pressed="false" title="Show password">
                            <svg class="password-icon-show" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"></path><circle cx="12" cy="12" r="3"></circle><path class="password-icon-slash" d="m3 3 18 18"></path></svg>
                        </button>
                    </span>
                </label>
                <button type="submit" class="btn btn-primary full-width">Save New Password</button>
            </form>
        <?php else: ?>
            <div class="auth-tabs" role="tablist" aria-label="Login and sign up">
                <button type="button" class="auth-tab active" id="login-tab" role="tab" aria-selected="true" aria-controls="login-panel" data-panel="login-panel">Login</button>
                <button type="button" class="auth-tab" id="signup-tab" role="tab" aria-selected="false" aria-controls="signup-panel" data-panel="signup-panel">Sign Up</button>
            </div>

            <div id="login-panel" class="auth-panel" role="tabpanel" aria-labelledby="login-tab">
                <form method="post" class="auth-form">
                    <input type="hidden" name="action" value="login">
                    <label>
                        Number
                        <input type="text" name="username" placeholder="Enter number" autocomplete="username" required>
                    </label>
                    <label>
                        Password
                        <span class="password-field">
                            <input type="password" name="password" placeholder="Enter password" autocomplete="current-password" required>
                            <button class="password-toggle" type="button" aria-label="Show password" aria-pressed="false" title="Show password">
                                <svg class="password-icon-show" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"></path><circle cx="12" cy="12" r="3"></circle><path class="password-icon-slash" d="m3 3 18 18"></path></svg>
                            </button>
                        </span>
                    </label>
                    <button type="submit" class="btn btn-primary full-width">Login</button>
                </form>
                <p class="back-link"><button type="button" class="text-button" id="forgot-toggle">Forgot Password?</button></p>
            </div>

            <div id="signup-panel" class="auth-panel" role="tabpanel" aria-labelledby="signup-tab" hidden>
                <p class="muted">Kung wala pang tenant profile na tugma, gagawa ng pending account. Maaari ka nang mag-login habang hinihintay ang room assignment ng admin.</p>
                <form method="post" class="auth-form">
                    <input type="hidden" name="action" value="signup">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                    <label>
                        Full Name
                        <input type="text" name="full_name" placeholder="Enter full name" autocomplete="name" required>
                    </label>
                    <label>
                        Number
                        <input type="tel" name="number" placeholder="Enter 11-digit number" inputmode="numeric" pattern="[0-9]{11}" minlength="11" maxlength="11" autocomplete="tel" required>
                    </label>
                    <label>
                        Password
                        <span class="password-field">
                            <input type="password" name="password" placeholder="Create password" minlength="8" autocomplete="new-password" required>
                            <button class="password-toggle" type="button" aria-label="Show password" aria-pressed="false" title="Show password">
                                <svg class="password-icon-show" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"></path><circle cx="12" cy="12" r="3"></circle><path class="password-icon-slash" d="m3 3 18 18"></path></svg>
                            </button>
                        </span>
                    </label>
                    <button type="submit" class="btn btn-primary full-width">Sign Up</button>
                </form>
            </div>

            <div id="forgot-panel" class="auth-panel" role="tabpanel" hidden>
                <div class="auth-header">
                    <p class="eyebrow">Account recovery</p>
                    <h2>Forgot Password</h2>
                </div>
                <form method="post" class="auth-form">
                    <input type="hidden" name="action" value="forgot">
                    <label>
                        Number
                        <input type="text" name="identifier" placeholder="Enter number" autocomplete="username" required>
                    </label>
                    <button type="submit" class="btn btn-primary full-width">Continue</button>
                </form>
                <p class="back-link"><button type="button" class="text-button" id="forgot-back">Back to Login</button></p>
            </div>
        <?php endif; ?>

        <?php if (!$forgotStage): ?>
            <p class="back-link"><a href="index.php">Return to landing page</a></p>
        <?php else: ?>
            <p class="back-link"><a class="text-button" href="login.php?cancel_forgot=1">Back</a></p>
        <?php endif; ?>
    </div>
    <script src="assets/js/password-toggle.js"></script>
    <script>
        document.querySelectorAll('.auth-tab').forEach(function (tab) {
            tab.addEventListener('click', function () {
                document.querySelectorAll('.auth-tab').forEach(function (item) {
                    item.classList.remove('active');
                    item.setAttribute('aria-selected', 'false');
                });
                document.querySelectorAll('.auth-panel').forEach(function (panel) {
                    panel.hidden = true;
                });

                tab.classList.add('active');
                tab.setAttribute('aria-selected', 'true');
                document.getElementById(tab.dataset.panel).hidden = false;
            });
        });
        const signupTab = document.getElementById('signup-tab');
        if (signupTab && window.location.hash === '#signup') {
            signupTab.click();
        }

        const forgotToggle = document.getElementById('forgot-toggle');
        const forgotBack = document.getElementById('forgot-back');
        if (forgotToggle) {
            forgotToggle.addEventListener('click', function () {
                const authHeader = document.querySelector('.auth-card > .auth-header');
                if (authHeader) {
                    authHeader.hidden = true;
                }
                document.querySelectorAll('.auth-tab').forEach(function (tab) {
                    tab.hidden = true;
                });
                document.getElementById('login-panel').hidden = true;
                document.getElementById('signup-panel').hidden = true;
                document.getElementById('forgot-panel').hidden = false;
            });
        }
        if (forgotBack) {
            forgotBack.addEventListener('click', function () {
                const authHeader = document.querySelector('.auth-card > .auth-header');
                if (authHeader) {
                    authHeader.hidden = false;
                }
                document.querySelectorAll('.auth-tab').forEach(function (tab) {
                    tab.hidden = false;
                });
                document.getElementById('forgot-panel').hidden = true;
                document.getElementById('login-panel').hidden = false;
            });
        }

    </script>
</body>
</html>
