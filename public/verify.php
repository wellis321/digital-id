<?php
require_once dirname(__DIR__) . '/config/config.php';
require_once SRC_PATH . '/classes/RateLimiter.php';

$verificationResult = null;
$token = $_GET['token'] ?? '';
$type = $_GET['type'] ?? 'qr';
$organisationName = trim($_POST['organisation_name'] ?? '');
$employeeReference = $_POST['employee_reference'] ?? '';

$clientId = RateLimiter::getClientIdentifier();

// Verify by token (QR or NFC)
if ($token) {
    $tokenRateLimitKey = 'verify_token_' . $clientId;
    if (RateLimiter::isRateLimited($tokenRateLimitKey, 30, 900)) { // 30 attempts per 15 minutes
        $resetTime = RateLimiter::getResetTime($tokenRateLimitKey);
        $minutes = ceil($resetTime / 60);
        $verificationResult = [
            'success' => false,
            'message' => "Too many verification attempts. Please try again in {$minutes} minute" . ($minutes !== 1 ? 's' : '') . "."
        ];
    } else {
        $verificationResult = VerificationService::verifyByToken($token, $type);
    }
}
// Verify by reference (manual lookup)
elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $organisationName && $employeeReference) {
    $referenceRateLimitKey = 'verify_ref_' . $clientId;
    if (RateLimiter::isRateLimited($referenceRateLimitKey, 10, 900)) { // 10 attempts per 15 minutes
        $resetTime = RateLimiter::getResetTime($referenceRateLimitKey);
        $minutes = ceil($resetTime / 60);
        $verificationResult = [
            'success' => false,
            'message' => "Too many verification attempts. Please try again in {$minutes} minute" . ($minutes !== 1 ? 's' : '') . "."
        ];
    } elseif (!CSRF::validatePost()) {
        $verificationResult = [
            'success' => false,
            'message' => 'Invalid security token.'
        ];
    } elseif (RateLimiter::isRateLimited('verify_ref_org_' . strtolower($organisationName), 300, 3600)) {
        // Backstop: however many addresses someone uses, one organisation's staff cannot be walked through faster than this. A family
        // checking a visitor needs one lookup; the QR code (which needs no lookup at all) is unaffected.
        $verificationResult = [
            'success' => false,
            'message' => 'Too many manual lookups for this organisation just now. Please try again later, or ask the person to show you their QR code.'
        ];
    } else {
        $verificationResult = VerificationService::verifyByReference($organisationName, $employeeReference);
    }
}

$pageTitle = 'Verify Digital ID';
include dirname(__DIR__) . '/includes/header.php';
?>

<div class="card">
    <h1>Verify Digital ID</h1>
    
    <?php if ($verificationResult): ?>
        <?php if ($verificationResult['success']): ?>
            <div class="verification-result">
                <div class="verification-success"><i class="fas fa-check-circle"></i> Verification Successful</div>
                
                <div class="id-card" style="margin: 2rem auto;">
                    <div class="id-card-header">
                        <?php
                        // Get organisation logo if available
                        $orgLogoPath = null;
                        if (!empty($verificationResult['employee']['organisation_id'])) {
                            $db = getDbConnection();
                            $stmt = $db->prepare("SELECT logo_path FROM organisations WHERE id = ?");
                            $stmt->execute([$verificationResult['employee']['organisation_id']]);
                            $orgData = $stmt->fetch();
                            if ($orgData && $orgData['logo_path'] && file_exists(dirname(__DIR__) . '/' . $orgData['logo_path'])) {
                                $orgLogoPath = ImageAccess::link($orgData['logo_path']);   // a short-lived link: the check has just succeeded
                            }
                        }
                        ?>
                        <div style="display: flex; align-items: center; gap: 1rem; margin-bottom: 0.5rem;">
                            <?php if ($orgLogoPath): ?>
                                <img src="<?php echo htmlspecialchars($orgLogoPath); ?>" 
                                     alt="<?php echo htmlspecialchars($verificationResult['employee']['organisation_name']); ?> Logo" 
                                     style="max-height: 50px; max-width: 150px; object-fit: contain;">
                            <?php endif; ?>
                            <div style="flex: 1;">
                                <h2 style="margin: 0;"><?php echo htmlspecialchars($verificationResult['employee']['organisation_name']); ?></h2>
                                <p style="margin: 0;">Verified Employee</p>
                            </div>
                        </div>
                    </div>
                    
                    <?php 
                    // Only show approved photos
                    $verifiedPhotoPath = null;
                    if (($verificationResult['employee']['photo_approval_status'] ?? 'none') === 'approved' && 
                        $verificationResult['employee']['photo_path'] && 
                        file_exists(dirname(__DIR__) . '/' . $verificationResult['employee']['photo_path'])) {
                        $verifiedPhotoPath = $verificationResult['employee']['photo_path'];
                    }
                    ?>
                    <?php if ($verifiedPhotoPath): ?>
                        <?php
                        // Use image viewer for photos outside public directory
                        $photoUrl = strpos($verifiedPhotoPath, 'uploads/') === 0 
                            ? ImageAccess::link($verifiedPhotoPath)
                            : $verifiedPhotoPath;
                        ?>
                        <img src="<?php echo htmlspecialchars((string) $photoUrl); ?>" alt="Photo" class="id-card-photo">
                    <?php else: ?>
                        <div class="id-card-photo" style="background-color: #f6f5f1; border: 3px solid #dcd8cd; display: flex; align-items: center; justify-content: center; color: #4a5a5c;">
                            No Photo
                        </div>
                    <?php endif; ?>
                    
                    <div class="id-card-details">
                        <p><strong>Name:</strong> <?php echo htmlspecialchars($verificationResult['employee']['first_name'] . ' ' . $verificationResult['employee']['last_name']); ?></p>
                        <p><strong>Reference:</strong> <?php echo htmlspecialchars($verificationResult['employee']['display_reference'] ?? $verificationResult['employee']['employee_reference'] ?? 'N/A'); ?></p>
                        <p><strong>Organisation:</strong> <?php echo htmlspecialchars($verificationResult['employee']['organisation_name']); ?></p>
                        <p><strong>Verification Method:</strong> <?php echo strtoupper($verificationResult['verification_type']); ?></p>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="verification-result">
                <div class="verification-failed"><i class="fas fa-times-circle"></i> Verification Failed</div>
                <p><?php echo htmlspecialchars($verificationResult['message'] ?? 'Verification failed.'); ?></p>
            </div>
        <?php endif; ?>
    <?php endif; ?>
    
    <div class="card" style="margin-top: 2rem;">
        <h2>Manual Lookup</h2>
        <p>Enter employee details to verify their identity:</p>
        
        <form method="POST" action="">
            <?php echo CSRF::tokenField(); ?>
            
            <div class="form-group">
                <label for="organisation_name">Organisation</label>
                <input type="text" id="organisation_name" name="organisation_name" value="<?php echo htmlspecialchars($organisationName); ?>" required>
                <small>Enter the organisation name exactly as shown on the person's digital ID card</small>
            </div>
            
            <div class="form-group">
                <label for="employee_reference">Employee Reference</label>
                <input type="text" id="employee_reference" name="employee_reference" value="<?php echo htmlspecialchars($employeeReference); ?>" required>
            </div>
            
            <button type="submit" class="btn btn-primary">Verify</button>
        </form>
    </div>
</div>

<?php include dirname(__DIR__) . '/includes/footer.php'; ?>

