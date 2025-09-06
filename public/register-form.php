<?php
// PHP logic remains the same as your original
require_once DIR . '/../includes/db.php';
require_once DIR . '/../includes/functions.php';

$errors = [];
$success = false;

// Initialization and validation logic here...
?>

<main class="registration-container">
    <div class="registration-card">
        <?php if ($success): ?>
            <div class="success-message">
                Inscription réussie ! Redirection vers la page de connexion...
            </div>
        <?php elseif (isset($errors['general'])): ?>
            <div class="error-message">
                <?= htmlspecialchars($errors['general']) ?>
            </div>
        <?php endif; ?>
        
        <div class="registration-title">
            <h1>Créez votre compte</h1>
            <p>Rejoignez notre communauté d'artisans et de créateurs</p>
        </div>
        
        <form method="POST" class="registration-form">
            <!-- Form fields remain the same as your original -->
            <div class="form-row">
                <div class="form-group">
                    <label for="prenom">Prénom *</label>
                    <input type="text" id="prenom" name="prenom" value="<?= htmlspecialchars($prenom) ?>" 
                           class="form-control <?= isset($errors['prenom']) ? 'is-invalid' : '' ?>">
                    <?php if (isset($errors['prenom'])): ?>
                        <div class="error-message"><?= htmlspecialchars($errors['prenom']) ?></div>
                    <?php endif; ?>
                </div>
                
                <!-- Other form fields... -->
            </div>
            
            <button type="submit" class="btn-register">S'inscrire</button>
            
            <div class="login-link">
                Déjà un compte ? <a href="/public/login.php">Connectez-vous</a>
            </div>
        </form>
    </div>
</main>