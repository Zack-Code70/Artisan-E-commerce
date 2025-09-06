<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
//require_once __DIR__ . '/../includes/auth.php';
function checkAccountStatus($status) {
    if ($status !== 'active') {
        header('Location: /artisan-ecommerce/public/account_status.php');
        exit;
    }
}

$errors = [];
$success = false;

// Initialize variables
$email = '';
$password = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Clean data
    $email = sanitize($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // Validation
    if (empty($email)) {
        $errors['email'] = "L'email est obligatoire";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = "L'email n'est pas valide";
    }

    if (empty($password)) {
        $errors['password'] = "Le mot de passe est obligatoire";
    }

    // If no errors, verify credentials
    if (empty($errors)) {
        $stmt = $db->prepare("SELECT id, email, password, role, nom, prenom, avatar FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // Start session if not already started
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
            
            // Successful login - store user data in session
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['user_name'] = ($user['prenom'] ?? '') . ' ' . ($user['nom'] ?? '');
            $_SESSION['avatar'] = $user['avatar'];  // Store avatar path in session
            // Check account status before redirecting
    if ($user['status'] !== 'active') {
        header('Location:\artisan-ecommerce\public\account_status.php');
        exit;
    }
            // Role-based redirection
            if ($user['role'] === 'admin') {
                header('Location: /artisan-ecommerce/admin/dashboard.php');
            } elseif ($user['role'] === 'artisan') {
                header('Location: /artisan-ecommerce/artisan/dashboard.php');
            } else {
                header('Location: /artisan-ecommerce/public/compte.php');
            }
            exit();
        } else {
            $errors['general'] = "Email ou mot de passe incorrect";
        }
    }
}

require_once '../includes/header.php';
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion - Artisans Créateurs</title>
    <link rel="stylesheet" href="/assets/css/style.css?v=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* Login Page Specific Styles */
        .login-page {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            background-color: #f9f9f9;
        }
        
        .login-main {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem 0;
        }
        
        .login-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            width: 100%;
            max-width: 500px;
            padding: 2.5rem;
            margin: 1rem;
        }
        
        .login-header {
            text-align: center;
            margin-bottom: 2rem;
        }
        
        .login-header h1 {
            color: #4a6fa5;
            font-size: 1.8rem;
            margin-bottom: 0.5rem;
        }
        
        .login-header p {
            color: #666;
            font-size: 1rem;
        }
        
        .form-group {
            margin-bottom: 1.25rem;
        }
        
        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            color: #444;
        }
        
        .form-input {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 1rem;
            transition: all 0.2s;
        }
        
        .form-input:focus {
            border-color: #4a6fa5;
            box-shadow: 0 0 0 3px rgba(74, 111, 165, 0.1);
            outline: none;
        }
        
        .btn-primary {
            width: 100%;
            padding: 0.875rem;
            background-color: #4a6fa5;
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.2s;
        }
        
        .btn-primary:hover {
            background-color: #3a5a8a;
        }
        
        .form-footer {
            text-align: center;
            margin-top: 1.5rem;
            color: #666;
        }
        
        .form-footer a {
            color: #4a6fa5;
            font-weight: 500;
            text-decoration: none;
        }
        
        .alert {
            padding: 1rem;
            border-radius: 6px;
            margin-bottom: 1.5rem;
        }
        
        .alert-error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .error-message {
            color: #dc3545;
            font-size: 0.875rem;
            margin-top: 0.25rem;
        }
        
        .password-toggle {
            position: relative;
        }
        
        .password-toggle-icon {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #666;
        }
        
        @media (max-width: 640px) {
            .login-card {
                padding: 1.5rem;
            }
        }
    </style>
</head>
<body class="login-page">
    <!-- Header is included via header.php -->
    
    <main class="login-main">
        <div class="login-card">
            <div class="login-header">
                <h1>Connectez-vous</h1>
                <p>Accédez à votre compte Artisans Créateurs</p>
            </div>
            
            <?php if (isset($errors['general'])): ?>
                <div class="alert alert-error">
                    <?= htmlspecialchars($errors['general']) ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" class="login-form">
                <div class="form-group">
                    <label for="email" class="form-label">Email *</label>
                    <input type="email" id="email" name="email" value="<?= htmlspecialchars($email) ?>" 
                           class="form-input <?= isset($errors['email']) ? 'border-red-500' : '' ?>" 
                           placeholder="votre@email.com" required>
                    <?php if (isset($errors['email'])): ?>
                        <p class="error-message"><?= htmlspecialchars($errors['email']) ?></p>
                    <?php endif; ?>
                </div>
                
                <div class="form-group password-toggle">
                    <label for="password" class="form-label">Mot de passe *</label>
                    <input type="password" id="password" name="password" 
                           class="form-input <?= isset($errors['password']) ? 'border-red-500' : '' ?>" 
                           placeholder="Votre mot de passe" required>
                    <i class="fas fa-eye password-toggle-icon" id="togglePassword"></i>
                    <?php if (isset($errors['password'])): ?>
                        <p class="error-message"><?= htmlspecialchars($errors['password']) ?></p>
                    <?php endif; ?>
                </div>
                
                <div class="form-group" style="text-align: right;">
                    <a href="forgot-password.php" class="text-sm">Mot de passe oublié ?</a>
                </div>
                
                <button type="submit" class="btn-primary">Se connecter</button>
                
                <div class="form-footer">
                    Pas encore de compte ? <a href="register.php">Inscrivez-vous</a>
                </div>
            </form>
        </div>
    </main>
    
    <!-- Footer is included via footer.php -->
    
    <script>
        // Toggle password visibility
        const togglePassword = document.querySelector('#togglePassword');
        const password = document.querySelector('#password');
        
        togglePassword.addEventListener('click', function() {
            const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
            password.setAttribute('type', type);
            this.classList.toggle('fa-eye-slash');
        });
        
        // Form validation
        document.querySelector('form').addEventListener('submit', function(e) {
            const email = document.getElementById('email').value;
            const password = document.getElementById('password').value;
            
            if (!email) {
                e.preventDefault();
                alert('Veuillez entrer votre email');
                return false;
            }
            
            if (!password) {
                e.preventDefault();
                alert('Veuillez entrer votre mot de passe');
                return false;
            }
            
            return true;
        });
    </script>
</body>
</html>

<?php require_once '../includes/footer.php'; ?>