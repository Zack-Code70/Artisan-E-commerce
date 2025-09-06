<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
//require_once __DIR__ . '/../includes/auth.php';

require_once '../includes/header.php';
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Choix d'inscription - Artisans Créateurs</title>
    <link rel="stylesheet" href="/assets/css/style.css?v=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        .registration-choice {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-height: 80vh;
            padding: 2rem;
            background-color: #f9f9f9;
        }
        
        .choice-container {
            max-width: 800px;
            width: 100%;
            text-align: center;
        }
        
        .choice-header {
            margin-bottom: 2rem;
        }
        
        .choice-header h1 {
            color: #4a6fa5;
            font-size: 2rem;
            margin-bottom: 1rem;
        }
        
        .choice-header p {
            color: #666;
            font-size: 1.1rem;
        }
        
        .choice-cards {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
            margin-top: 2rem;
        }
        
        .choice-card {
            background: white;
            border-radius: 12px;
            padding: 2rem;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            transition: transform 0.3s, box-shadow 0.3s;
            cursor: pointer;
            border: 2px solid transparent;
        }
        
        .choice-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 6px 25px rgba(0, 0, 0, 0.12);
            border-color: #4a6fa5;
        }
        
        .choice-card i {
            font-size: 2.5rem;
            color: #4a6fa5;
            margin-bottom: 1rem;
        }
        
        .choice-card h3 {
            color: #333;
            margin-bottom: 1rem;
        }
        
        .choice-card p {
            color: #666;
            margin-bottom: 1.5rem;
        }
        
        .btn-choice {
            display: inline-block;
            padding: 0.75rem 1.5rem;
            background-color: #4a6fa5;
            color: white;
            border-radius: 6px;
            text-decoration: none;
            font-weight: 600;
            transition: background-color 0.2s;
        }
        
        .btn-choice:hover {
            background-color: #3a5a8a;
        }
        
        .login-link {
            margin-top: 3rem;
            color: #666;
        }
        
        .login-link a {
            color: #4a6fa5;
            font-weight: 500;
        }
        
        @media (max-width: 768px) {
            .choice-cards {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="registration-choice">
        <div class="choice-container">
            <div class="choice-header">
                <h1>Rejoignez notre communauté</h1>
                <p>Choisissez le type de compte que vous souhaitez créer</p>
            </div>
            
            <div class="choice-cards">
                <div class="choice-card" onclick="window.location.href='register-client.php'">
                    <i class="fas fa-user"></i>
                    <h3>Je suis un client</h3>
                    <p>Je cherche des artisans et créateurs pour mes projets</p>
                    <a href="register-client.php" class="btn-choice">S'inscrire comme client</a>
                </div>
                
                <div class="choice-card" onclick="window.location.href='register-artisan.php'">
                    <i class="fas fa-hammer"></i>
                    <h3>Je suis un artisan</h3>
                    <p>Je propose mes services et créations sur la plateforme</p>
                    <a href="register-artisan.php" class="btn-choice">S'inscrire comme artisan</a>
                </div>
            </div>
            
            <div class="login-link">
                Déjà un compte ? <a href="login.php">Connectez-vous</a>
            </div>
        </div>
    </div>
    
    <?php require_once __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>