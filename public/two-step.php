<?php
require_once dirname(__DIR__) . '/config/config.php';
require_once SRC_PATH . '/classes/TwoFactor.php';

Auth::requireLogin();
$uid = (int) Auth::getUserId();
$db = getDbConnection();
$st = $db->prepare('SELECT id, email, password_hash FROM users WHERE id = ?'); $st->execute([$uid]); $me = $st->fetch();
$available = $me && TwoFactor::available($me);
$error = ''; $success = ''; $codes = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if (!CSRF::validatePost()) { $error = 'Please try again.'; }
    elseif (!$available) { $error = DEMO_MODE ? 'A shared demonstration account cannot use two-step sign-in.' : 'Two-step sign-in is not available for this account.'; }
    elseif ($action === 'start') { TwoFactor::begin($uid); }
    elseif ($action === 'enable') {
        $r = TwoFactor::enable($uid, (string) ($_POST['code'] ?? ''));
        if (is_array($r)) { $codes = $r; $success = 'Two-step sign-in is on.'; } else { $error = $r; }
    } elseif ($action === 'disable') {
        $r = TwoFactor::disable($uid, (string) ($_POST['password'] ?? ''));
        if ($r === true) { $success = 'Two-step sign-in is switched off.'; } else { $error = $r; }
    } elseif ($action === 'codes') {
        $r = TwoFactor::on($uid) ? TwoFactor::confirm($uid, (string) ($_POST['password'] ?? '')) : 'Two-step sign-in is not on.';
        if ($r === true) { $codes = TwoFactor::newRecoveryCodes($uid); } else { $error = $r; }
    }
}
$on = TwoFactor::on($uid);
$secret = (!$on && $available) ? TwoFactor::pendingSecret($uid) : null;
$pageTitle = 'Two-step sign-in';
include dirname(__DIR__) . '/includes/header.php';
?>
<div class="card" style="max-width:560px;margin:2rem auto">
    <h1>Two-step sign-in</h1>
    <?php if (TwoFactor::mustSetUp($uid)): ?><div class="alert alert-error" role="alert"><strong>Your organisation requires two-step sign-in.</strong> Set it up below before you carry on. Digital ID will not open anything else until you have.</div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error" role="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success" role="status"><?= htmlspecialchars($success) ?></div><?php endif; ?>
    <?php if ($codes): ?>
        <h2>Save your recovery codes</h2>
        <p>These eight codes are for the day you lose your phone. <strong>Each works once, and they will not be shown again.</strong> Keep them somewhere safe and apart from your password.</p>
        <ul data-recovery data-product="Digital ID" style="font-family:monospace;font-size:1.1rem;list-style:none;padding:0;columns:2"><?php foreach ($codes as $c): ?><li><?= htmlspecialchars($c) ?></li><?php endforeach; ?></ul>
        <script src="/assets/qr/recovery-codes.js"></script>
        <p><a class="btn btn-primary" href="<?= url('two-step.php') ?>">I have saved them</a></p>
    <?php elseif (!$available): ?>
        <p><?= DEMO_MODE ? 'A shared demonstration account cannot use two-step sign-in.' : 'Two-step sign-in is not available for this account.' ?></p>
    <?php elseif ($on): ?>
        <p><strong>It is on.</strong> When you sign in with your password or an emailed link, Digital ID also asks for a code from your authenticator app. You have <?= TwoFactor::recoveryLeft($uid) ?> recovery code<?= TwoFactor::recoveryLeft($uid) === 1 ? '' : 's' ?> left.</p>
        <form method="POST"><?= CSRF::tokenField() ?><input type="hidden" name="action" value="codes">
            <div class="form-group"><label for="pw1">Make new recovery codes: enter a code from your app, or your password</label><input type="password" id="pw1" name="password" required autocomplete="off"></div>
            <button class="btn btn-secondary" type="submit">New recovery codes</button></form>
        <form method="POST" style="margin-top:1.25rem"><?= CSRF::tokenField() ?><input type="hidden" name="action" value="disable">
            <div class="form-group"><label for="pw2">Switch it off: enter a code from your app, or your password</label><input type="password" id="pw2" name="password" required autocomplete="off"></div>
            <button class="btn btn-secondary" type="submit">Switch off two-step sign-in</button></form>
    <?php elseif ($secret): ?>
        <p>1. Open an authenticator app on your phone (such as Microsoft Authenticator or Google Authenticator), choose to add an account, and scan this code:</p>
        <?php $qrUri = Totp::uri($secret, (string) $me['email'], 'Digital ID'); ?>
        <div data-qr="<?= htmlspecialchars($qrUri) ?>" hidden></div>
        <details style="margin:.75rem 0"><summary>Cannot scan it? Type the key in instead</summary>
            <p style="font-family:monospace;font-size:1.15rem;letter-spacing:.08em"><strong><?= htmlspecialchars(trim(chunk_split($secret, 4, ' '))) ?></strong></p>
            <p class="small">On the phone that has the app, <a href="<?= htmlspecialchars($qrUri) ?>">this link</a> opens it directly.</p></details>
        <script src="/assets/qr/qrcode.js"></script><script src="/assets/qr/qr-init.js"></script>
        <p>2. Enter the 6-digit code it shows, to prove it works:</p>
        <form method="POST"><?= CSRF::tokenField() ?><input type="hidden" name="action" value="enable">
            <div class="form-group"><label for="code">Code</label><input type="text" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" required maxlength="7"></div>
            <button class="btn btn-primary" type="submit">Switch it on</button></form>
    <?php else: ?>
        <p>Add a second step to signing in: a 6-digit code from an authenticator app on your phone, as well as your password or emailed link. It is not on yet.</p>
        <form method="POST"><?= CSRF::tokenField() ?><input type="hidden" name="action" value="start"><button class="btn btn-primary" type="submit">Set it up</button></form>
    <?php endif; ?>
</div>
<?php include dirname(__DIR__) . '/includes/footer.php'; ?>
