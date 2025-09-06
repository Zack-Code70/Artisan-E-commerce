<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';



// Démarrer la session si elle n'est pas déjà active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Détruire complètement la session
$_SESSION = array();

// Si vous voulez détruire complètement la session, effacez également
// le cookie de session.
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(), 
        '', 
        time() - 42000,
        $params["path"], 
        $params["domain"],
        $params["secure"], 
        $params["httponly"]
    );
}

// Finalement, détruire la session
session_destroy();
// Prevent caching
header("Cache-Control: no-store, no-cache, must-revalidate");
header("Expires: Thu, 01 Jan 1970 00:00:00 GMT");

// Redirection après déconnexion
header('Refresh: 3; URL=../public/index.php');
require_once '../includes/header.php';
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Déconnexion - Artisans Créateurs</title>
    <link rel="stylesheet" href="/artisan-ecommerce/assets/css/style.css?v=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* Logout Page Specific Styles */
        .logout-page {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            background-color: #f9f9f9;
        }
        
        .logout-main {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem;
            text-align: center;
        }
        
        .logout-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            width: 100%;
            max-width: 500px;
            padding: 3rem 2rem;
            margin: 1rem;
        }
        
        .logout-icon {
            font-size: 3.5rem;
            color: #4a6fa5;
            margin-bottom: 1.5rem;
            animation: fadeInOut 2s infinite;
        }
        
        .logout-header h1 {
            color: #333;
            font-size: 1.8rem;
            margin-bottom: 1rem;
        }
        
        .logout-header p {
            color: #666;
            font-size: 1.1rem;
            margin-bottom: 2rem;
        }
        
        .progress-bar {
            height: 6px;
            background: #eee;
            border-radius: 3px;
            margin: 2rem 0;
            overflow: hidden;
        }
        
        .progress-bar-fill {
            height: 100%;
            width: 100%;
            background-color: #4a6fa5;
            animation: progressBar 3s linear forwards;
            transform-origin: left;
        }
        
        .btn {
            display: inline-block;
            padding: 0.75rem 1.5rem;
            border-radius: 6px;
            font-size: 1rem;
            font-weight: 500;
            text-decoration: none;
            transition: all 0.2s;
        }
        
        .btn-primary {
            background-color: #4a6fa5;
            color: white;
        }
        
        .btn-primary:hover {
            background-color: #3a5a8a;
        }
        
        @keyframes fadeInOut {
            0% { opacity: 0.6; transform: scale(0.95); }
            50% { opacity: 1; transform: scale(1); }
            100% { opacity: 0.6; transform: scale(0.95); }
        }
        
        @keyframes progressBar {
            0% { transform: scaleX(1); }
            100% { transform: scaleX(0); }
        }
        
        @media (max-width: 640px) {
            .logout-card {
                padding: 2rem 1.5rem;
            }
            
            .logout-icon {
                font-size: 2.5rem;
            }
            
            .logout-header h1 {
                font-size: 1.5rem;
            }
        }
    </style>
</head>
<body class="logout-page">
    <!-- Header is included via header.php -->
    
    <main class="logout-main">
        <div class="logout-card">
            <div class="logout-icon">
                <i class="fas fa-sign-out-alt"></i>
            </div>
            
            <div class="logout-header">
                <h1>Vous êtes déconnecté</h1>
                <p>Merci pour votre visite. Vous allez être redirigé vers la page d'accueil.</p>
            </div>
            
            <div class="progress-bar">
                <div class="progress-bar-fill"></div>
            </div>
            
            <p style="color: #666; margin-bottom: 1.5rem;">
                Redirection en cours...
            </p>
            
            <a href="../public/index.php" class="btn btn-primary">
                <i class="fas fa-home"></i> Retour à l'accueil maintenant
            </a>
        </div>
    </main>
    
    <!-- Footer is included via footer.php -->
    
    <script>
        // Animation de la barre de progression
        document.addEventListener('DOMContentLoaded', function() {
            // Compte à rebours facultatif
            let countdown = 3;
            const countdownElement = document.createElement('div');
            countdownElement.style.marginTop = '1rem';
            countdownElement.style.color = '#666';
            document.querySelector('.logout-card').appendChild(countdownElement);
            
            const timer = setInterval(function() {
                countdown--;
                countdownElement.textContent = `Redirection dans ${countdown} seconde${countdown > 1 ? 's' : ''}...`;
                
                if (countdown <= 0) {
                    clearInterval(timer);
                }
            }, 1000);
        });
    </script>
</body>
</html>

<?php require_once '../includes/footer.php'; ?>
