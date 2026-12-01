<?php
require_once dirname(__DIR__) . '/config/config.php';

$error = '';
$success = '';
if (!empty($_SESSION['cc_flash'])) { $error = (string) $_SESSION['cc_flash']; unset($_SESSION['cc_flash']); }   // a message from the Care Core sign-in

// Rate limiting for login attempts
require_once SRC_PATH . '/classes/RateLimiter.php';
$clientId = RateLimiter::getClientIdentifier();
$rateLimitKey = 'login_' . $clientId;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Check rate limit before processing
    if (RateLimiter::isRateLimited($rateLimitKey, 5, 900)) { // 5 attempts per 15 minutes
        $resetTime = RateLimiter::getResetTime($rateLimitKey);
        $minutes = ceil($resetTime / 60);
        $error = "Too many login attempts. Please try again in {$minutes} minute" . ($minutes !== 1 ? 's' : '') . ".";
    } elseif (!CSRF::validatePost()) {
        // Regenerate token to invalidate the old form
        unset($_SESSION[CSRF_TOKEN_NAME]);
        $error = 'Invalid security token. Please try again.';
    } else {
        $email = $_POST['email'] ?? '';
        $password = $_POST['password'] ?? '';
        
        $result = Auth::login($email, $password);

        if (is_array($result) && ($result['error'] ?? '') === 'second_step_required') {
            // The password was right; one more step before anyone is signed in.
            RateLimiter::reset($rateLimitKey);
            header('Location: ' . url('login-2fa.php'));
            exit;
        }

        if ($result === true) {
            // If this organisation is connected to the Staff Service, verify the user is active there
            if (!StaffServiceClient::verifyUser($email)) {
                Auth::logout();
                $error = 'Your account is not active in the staff directory. Please contact your administrator.';
            } else {
                // Successful login - reset rate limit
                RateLimiter::reset($rateLimitKey);
                header('Location: ' . url('id-card.php'));
                exit;
            }
        } else {
            // Local auth failed — try PMS if this organisation is connected. Not when the sign-in was refused for a reason (a switched-off
            // account, "Care Core only"), and not where staff come from Care Core: the older password must not get round either.
            $known = getDbConnection()->prepare('SELECT organisation_id FROM users WHERE email = ? LIMIT 1');
            $known->execute([$email]);
            $knownOrg = (int) $known->fetchColumn();
            $pmsUser = is_array($result) || ($knownOrg && CareCore::managed($knownOrg)) ? false : StaffServiceClient::authenticateUser($email, $password);

            if ($pmsUser) {
                // PMS confirmed credentials — create or reactivate the local account
                try {
                    $db   = getDbConnection();
                    $stmt = $db->prepare("SELECT id, organisation_id FROM users WHERE email = ? LIMIT 1");
                    $stmt->execute([$email]);
                    $existingUser = $stmt->fetch();

                    $newHash = password_hash($password, PASSWORD_DEFAULT);

                    if ($existingUser) {
                        // Reactivate and sync name + password so local login works next time
                        $stmt = $db->prepare("
                            UPDATE users
                            SET is_active = 1, email_verified = 1,
                                first_name = ?, last_name = ?,
                                password_hash = ?, last_login = NOW()
                            WHERE id = ?
                        ");
                        $stmt->execute([$pmsUser['first_name'], $pmsUser['last_name'], $newHash, $existingUser['id']]);
                        $userId = $existingUser['id'];
                    } else {
                        // New user — find the local organisation by email domain
                        $domain = ltrim(strrchr($email, '@'), '@');
                        $stmt   = $db->prepare("SELECT id FROM organisations WHERE domain = ? LIMIT 1");
                        $stmt->execute([$domain]);
                        $org = $stmt->fetch();

                        if (!$org) {
                            throw new Exception('Organisation not found in Digital ID for domain: ' . $domain);
                        }

                        $stmt = $db->prepare("
                            INSERT INTO users
                                (email, password_hash, first_name, last_name, organisation_id, is_active, email_verified, created_at, last_login)
                            VALUES (?, ?, ?, ?, ?, 1, 1, NOW(), NOW())
                        ");
                        $stmt->execute([$email, $newHash, $pmsUser['first_name'], $pmsUser['last_name'], $org['id']]);
                        $userId = $db->lastInsertId();
                    }

                    // Load full user record and set session exactly as Auth::login() does
                    $stmt = $db->prepare("
                        SELECT u.*, o.id AS organisation_id, o.name AS organisation_name
                        FROM users u
                        LEFT JOIN organisations o ON u.organisation_id = o.id
                        WHERE u.id = ?
                    ");
                    $stmt->execute([$userId]);
                    $user = $stmt->fetch();

                    if ($user) {
                        // Someone who has switched on two-step sign-in cannot get round it through the older Staff Service password.
                        require_once SRC_PATH . '/classes/TwoFactor.php';
                        if (TwoFactor::on((int) $user['id'])) {
                            TwoFactor::startPending((int) $user['id']);
                            RateLimiter::reset($rateLimitKey);
                            header('Location: ' . url('login-2fa.php'));
                            exit;
                        }
                        session_regenerate_id(true);
                        $_SESSION['user_id']       = $user['id'];
                        $_SESSION['organisation_id'] = $user['organisation_id'];
                        $_SESSION['email']         = $user['email'];
                        $_SESSION['user_data']     = $user;

                        RateLimiter::reset($rateLimitKey);
                        header('Location: ' . url('id-card.php'));
                        exit;
                    }
                } catch (Exception $e) {
                    error_log('PMS user provisioning error: ' . $e->getMessage());
                }
            }

            // PMS also failed (or not connected) — show the original local-auth error
            if (is_array($result) && isset($result['error'])) {
                $error = $result['message'];
            } else {
                $error = 'Invalid email or password.';
                $remaining = RateLimiter::getRemainingAttempts($rateLimitKey, 5);
                if ($remaining > 0) {
                    $error .= " You have {$remaining} attempt" . ($remaining !== 1 ? 's' : '') . " remaining.";
                }
            }
        }
    }
}

if (!empty($_SESSION['demo_entry_error'])) { $error = (string) $_SESSION['demo_entry_error']; unset($_SESSION['demo_entry_error']); }
$pageTitle = 'Login';
include INCLUDES_PATH . '/header.php';
?>

<div class="card">
    <h1>Login</h1>
    
    <?php if ($error): ?>
        <div class="alert alert-error" role="alert" aria-live="assertive"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>
    
    <?php if ($success): ?>
        <div class="alert alert-success" role="alert" aria-live="polite"><?php echo htmlspecialchars($success); ?></div>
    <?php endif; ?>
    
    <?php if (DEMO_MODE): ?>
    <form method="POST" action="<?php echo htmlspecialchars(url('demo-enter.php')); ?>" class="demo-enter" aria-labelledby="demo-enter-h">
        <?php echo CSRF::tokenField(); ?><?php echo demo_entry_fields(); ?>
        <h2 id="demo-enter-h">Explore the demonstration in one click</h2>
        <p class="demo-muted">No sign-up and nothing to type. It is full of invented people, and it resets every night.</p>
        <div class="demo-enter__btns">
            <button class="btn btn-primary" type="submit" name="role" value="admin">Explore as an administrator<span>Manage staff and cards, run a check-in, read the audit trail</span></button>
            <button class="btn btn-secondary" type="submit" name="role" value="staff">Explore as a member of staff<span>See your own ID card and its QR code</span></button>
        </div>
    </form>
    <div class="demo-login-help">
        <h2>Or sign in with a demo account</h2>
        <p>Sign in with either account. The password for both is <strong><?php echo htmlspecialchars(DEMO_PASSWORD); ?></strong></p>
        <ul>
            <?php foreach (demo_accounts() as [$label, $demoEmail]): ?>
                <li><?php echo htmlspecialchars($label); ?>: <strong><?php echo htmlspecialchars($demoEmail); ?></strong></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <?php ob_start(); ?>
    <form method="POST" action="" autocomplete="off">
        <?php echo CSRF::tokenField(); 
        ?>
        
        <div class="form-group">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" required>
        </div>
        
        <div class="form-group">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" required>
        </div>
        
        <button type="submit" class="btn btn-primary">Login</button>
    </form>
    <?php $passwordForm = ob_get_clean(); ob_start(); ?>
    <?php $ccOrgs = CareCoreSignIn::organisations(); if ($ccOrgs): ?>
    <div style="margin: 1.5rem 0">
        <?php if (count($ccOrgs) === 1): ?>
            <a class="btn btn-secondary" href="<?php echo htmlspecialchars(url('care-core-login.php?start=1&org=' . (int) $ccOrgs[0]['id'])); ?>">Sign in with Care Core</a>
        <?php else: ?>
            <form method="GET" action="<?php echo htmlspecialchars(url('care-core-login.php')); ?>"><input type="hidden" name="start" value="1">
                <label for="cc-org">Your organisation</label>
                <select id="cc-org" name="org"><?php foreach ($ccOrgs as $o): ?><option value="<?php echo (int) $o['id']; ?>"><?php echo htmlspecialchars($o['name']); ?></option><?php endforeach; ?></select>
                <button class="btn btn-secondary" type="submit">Sign in with Care Core</button></form>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php $careCoreBlock = ob_get_clean(); ?>
    <?php if (DEMO_MODE): ?>
        <?php echo $passwordForm . $careCoreBlock; ?>
    <?php else: ?>
        <?php /* A real installation: its people sign in through Care Core or an emailed link; a password is the exception, so it comes last. */ ?>
        <?php echo $careCoreBlock; ?>
        <p style="margin: 1rem 0"><a class="btn btn-secondary" href="<?php echo url('login-link.php'); ?>">Email me a sign-in link</a></p>
        <details<?php echo !empty($error) ? ' open' : ''; ?> style="margin-top: 1.5rem">
            <summary>I have a password</summary>
            <?php echo $passwordForm; ?>
            <p class="hint">Most accounts have no password: use Sign in with Care Core or an emailed link above.</p>
        </details>
    <?php endif; ?>
    
    <?php
    // Check if Entra login is available
    $organisationId = null;
    if (isset($_GET['org_id'])) {
        $organisationId = $_GET['org_id'];
    } else {
        // Try to detect organisation from email domain if provided
        $email = $_POST['email'] ?? '';
        if ($email) {
            $domain = substr(strrchr($email, '@'), 1);
            $db = getDbConnection();
            $stmt = $db->prepare("SELECT id FROM organisations WHERE domain = ?");
            $stmt->execute([$domain]);
            $org = $stmt->fetch();
            if ($org) {
                $organisationId = $org['id'];
            }
        }
    }
    
    if ($organisationId && EntraIntegration::isEnabled($organisationId)):
    ?>
        <div style="margin: 1.5rem 0; text-align: center;">
            <div style="margin: 1rem 0; display: flex; align-items: center;">
                <div style="flex: 1; height: 1px; background: #dcd8cd;"></div>
                <span style="padding: 0 1rem; color: #4a5a5c;">or</span>
                <div style="flex: 1; height: 1px; background: #dcd8cd;"></div>
            </div>
            <a href="<?php echo url('entra-login.php?org_id=' . $organisationId); ?>" class="btn btn-secondary">
                Login with Microsoft 365
            </a>
        </div>
    <?php endif; ?>
    
    <?php if (DEMO_MODE): ?>
    <div style="margin-top: 2rem; padding-top: 2rem; border-top: 1px solid #dcd8cd;">
        <p style="margin-bottom: 1rem; text-align: center; color: #2f484b; font-weight: 500;">Don't have an account?</p>
        <a href="<?php echo url('register.php'); ?>" class="btn btn-primary" style="width: 100%; display: block; text-align: center;">
            <i class="fas fa-user-plus"></i> Register Now
        </a>
    </div>
    <p style="margin-top: 1rem; text-align: center; color: #4a5a5c; font-size: 0.875rem;">
        <strong>New organisation?</strong> <a href="<?php echo url('request-access.php'); ?>">Request access</a> for your organisation first.
    </p>
    <?php else: ?>
    <p style="margin-top: 2rem; text-align: center; color: #4a5a5c;">No account yet? Your organisation adds you. Ask your manager or administrator.</p>
    <?php endif; ?>
</div>

<?php include INCLUDES_PATH . '/footer.php'; ?>

