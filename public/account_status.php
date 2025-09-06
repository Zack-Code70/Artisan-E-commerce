<?php
// artisan-ecommerce/public/account_status.php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

// Start session securely
if (session_status() === PHP_SESSION_NONE) {
    session_start([
        'cookie_lifetime' => 86400, // 1 day
        'cookie_secure' => true,    // Requires HTTPS
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax'
    ]);
}

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: /artisan-ecommerce/public/login.php');
    exit;
}

// Get global $db variable
global $db;

// Get user account status and role from database
$stmt = $db->prepare("SELECT status, role FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

// If user not found, log them out
if (!$user) {
    session_destroy();
    header('Location: /artisan-ecommerce/public/login.php');
    exit;
}

// Define status messages
$statusMessages = [
    'pending' => [
        'title' => 'Compte en attente de validation',
        'message' => 'Votre compte est en cours de validation par notre équipe. Vous recevrez un email une fois votre compte activé.'
    ],
    'suspended' => [
        'title' => 'Compte suspendu',
        'message' => 'Votre compte a été suspendu. Veuillez contacter le support pour plus d\'informations.'
    ],
    'rejected' => [
        'title' => 'Compte rejeté',
        'message' => 'Votre demande de création de compte a été rejetée. Contactez-nous pour plus de détails.'
    ],
    'active' => [
        'title' => 'Compte actif',
        'message' => 'Redirection en cours vers votre tableau de bord...'
    ]
];

// Set default status if not found
$currentStatus = $user['status'] ?? 'pending';
$statusInfo = $statusMessages[$currentStatus] ?? $statusMessages['pending'];

// Handle active account redirection IMMEDIATELY
if ($currentStatus === 'active') {
    $redirectUrl = '/artisan-ecommerce/public/compte.php';
    
    // Use role from session if available, otherwise from database
    $role = $_SESSION['user_role'] ?? $user['role'];
    
    if ($role === 'admin') {
        $redirectUrl = '/artisan-ecommerce/admin/dashboard.php';
    } elseif ($role === 'artisan') {
        $redirectUrl = '/artisan-ecommerce/artisan/dashboard.php';
    }
    
    // Immediate redirect
    header("Location: $redirectUrl");
    exit;
}

// Only load HTML if account is not active
require_once __DIR__ . '/../includes/header.php';
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Statut du compte - Artisans Créateurs</title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        .status-container {
            max-width: 600px;
            margin: 2rem auto;
            padding: 2rem;
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            text-align: center;
        }
        
        .status-icon {
            font-size: 3rem;
            margin-bottom: 1rem;
        }
        
        .pending { color: #FFC107; }
        .active { color: #28A745; }
        .suspended { color: #DC3545; }
        .rejected { color: #6C757D; }
        
        .status-message {
            margin: 1.5rem 0;
            line-height: 1.6;
        }
        
        .support-link {
            display: inline-block;
            margin-top: 1rem;
            color: #4a6fa5;
            text-decoration: none;
            font-weight: 500;
        }
        
        .support-link:hover {
            text-decoration: underline;
        }
        
        .btn-outline {
            display: inline-block;
            padding: 0.5rem 1rem;
            border: 1px solid #4a6fa5;
            border-radius: 4px;
            color: #4a6fa5;
            text-decoration: none;
            transition: all 0.2s;
        }
        
        .btn-outline:hover {
            background-color: #4a6fa5;
            color: white;
        }
    </style>
</head>
<body>
    <div class="status-container">
        <div class="status-icon <?= htmlspecialchars($currentStatus) ?>">
            <?php if ($currentStatus === 'pending'): ?>
                <i class="fas fa-hourglass-half"></i>
            <?php elseif ($currentStatus === 'active'): ?>
                <i class="fas fa-check-circle"></i>
            <?php elseif ($currentStatus === 'suspended'): ?>
                <i class="fas fa-ban"></i>
            <?php else: ?>
                <i class="fas fa-times-circle"></i>
            <?php endif; ?>
        </div>
        
        <h1><?= htmlspecialchars($statusInfo['title']) ?></h1>
        
        <div class="status-message">
            <?= htmlspecialchars($statusInfo['message']) ?>
        </div>
        
        <?php if ($currentStatus !== 'active'): ?>
            <a href="/artisan-ecommerce/public/contact.php" class="support-link">
                <i class="fas fa-envelope"></i> Contacter le support
            </a>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['user_id'])): ?>
            <div style="margin-top: 2rem;">
                <a href="/artisan-ecommerce/public/logout.php" class="btn-outline">
                    <i class="fas fa-sign-out-alt"></i> Déconnecter
                </a>
            </div>
        <?php endif; ?>
    </div>
    
    <script>
        // Auto-redirect for active accounts if JavaScript is enabled
        <?php if ($currentStatus === 'active'): ?>
            setTimeout(function() {
                window.location.href = "<?= $redirectUrl ?>";
            }, 3000);
        <?php endif; ?>
    </script>
</body>
</html>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>