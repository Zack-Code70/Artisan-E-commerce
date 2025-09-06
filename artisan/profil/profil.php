<?php
require_once '../../includes/db.php';
require_once '../../includes/functions.php';
requireArtisan();

// Get current artisan data
$user_id = $_SESSION['user_id'];
$artisan = $db->query("SELECT * FROM artisans WHERE user_id = $user_id")->fetch(PDO::FETCH_ASSOC);
$user = $db->query("SELECT * FROM users WHERE id = $user_id")->fetch(PDO::FETCH_ASSOC);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'])) {
        die("Erreur CSRF token invalide");
    }

    try {
        $db->beginTransaction();

        // Update users table
        $stmt = $db->prepare("UPDATE users SET 
                            username = ?,
                            nom = ?, 
                            prenom = ?, 
                            email = ?, 
                            telephone = ?, 
                            adresse = ?, 
                            code_postal = ?, 
                            ville = ? 
                            WHERE id = ?");
        $stmt->execute([
            sanitize($_POST['username']),
            sanitize($_POST['nom']),
            sanitize($_POST['prenom']),
            sanitize($_POST['email']),
            sanitize($_POST['telephone']),
            sanitize($_POST['adresse']),
            sanitize($_POST['code_postal']),
            sanitize($_POST['ville']),
            $user_id
        ]);

        // Update password if provided
        if (!empty($_POST['password'])) {
            $hashed_password = password_hash($_POST['password'], PASSWORD_DEFAULT);
            $db->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$hashed_password, $user_id]);
        }

        // Update artisans table
        $stmt = $db->prepare("UPDATE artisans SET 
                            nom_atelier = ?, 
                            description = ?, 
                            specialite = ?, 
                            localisation = ?,
                            social_facebook = ?,
                            social_instagram = ?
                            WHERE user_id = ?");
        $stmt->execute([
            sanitize($_POST['nom_atelier']),
            sanitize($_POST['description']),
            sanitize($_POST['specialite']),
            sanitize($_POST['localisation']),
            sanitize($_POST['social_facebook']),
            sanitize($_POST['social_instagram']),
            $user_id
        ]);

        // Handle avatar upload
        if (!empty($_FILES['avatar']['name'])) {
            $uploadResult = uploadImage($_FILES['avatar'], 'avatars');
            
            if ($uploadResult['success']) {
                // Delete old avatar if exists
                if (!empty($user['avatar'])) {
                    $oldAvatarPath = __DIR__ . '/../../images/uploads/avatars/' . $user['avatar'];
                    if (file_exists($oldAvatarPath)) {
                        unlink($oldAvatarPath);
                    }
                }
                
                // Update avatar in database
                $db->prepare("UPDATE users SET avatar = ? WHERE id = ?")->execute([
                    $uploadResult['filename'],
                    $user_id
                ]);
                
                $_SESSION['avatar'] = $uploadResult['filename'];
            } else {
                $_SESSION['error'] = $uploadResult['error'] ?? "Erreur lors du téléchargement de l'avatar";
            }
        }

        $db->commit();
        $_SESSION['success'] = "Profil mis à jour avec succès";
        
        // Refresh data
        $artisan = $db->query("SELECT * FROM artisans WHERE user_id = $user_id")->fetch(PDO::FETCH_ASSOC);
        $user = $db->query("SELECT * FROM users WHERE id = $user_id")->fetch(PDO::FETCH_ASSOC);
        
    } catch(PDOException $e) {
        $db->rollBack();
        $_SESSION['error'] = "Erreur lors de la mise à jour: " . $e->getMessage();
    }
}

include '../../includes/header.php';
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mon Profil Artisan</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #4361ee;
            --secondary-color: #3f37c9;
            --accent-color: #4cc9f0;
            --light-color: #f8f9fa;
            --dark-color: #212529;
            --success-color: #4bb543;
            --danger-color: #f44336;
            --warning-color: #ff9800;
            --info-color: #2196f3;
            --border-radius: 12px;
            --box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
            --transition: all 0.3s ease;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background-color: #f5f7fa;
            color: var(--dark-color);
            line-height: 1.6;
        }

        .profile-container {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 0 1rem;
        }

        .alert {
            padding: 1rem;
            border-radius: var(--border-radius);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .alert-success {
            background-color: rgba(75, 181, 67, 0.1);
            border-left: 4px solid var(--success-color);
            color: var(--success-color);
        }

        .alert-danger {
            background-color: rgba(244, 67, 54, 0.1);
            border-left: 4px solid var(--danger-color);
            color: var(--danger-color);
        }

        .alert-info {
            background-color: rgba(33, 150, 243, 0.1);
            border-left: 4px solid var(--info-color);
            color: var(--info-color);
        }

        .alert-icon {
            font-size: 1.25rem;
        }

        .profile-card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            overflow: hidden;
        }

        .profile-header {
            text-align: center;
            padding: 2rem 1rem;
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            position: relative;
        }

        .avatar-upload {
            position: relative;
            width: 150px;
            height: 150px;
            margin: 0 auto 1.5rem;
        }

        .profile-avatar {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 50%;
            border: 4px solid white;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.15);
        }

        .avatar-edit {
            position: absolute;
            right: 10px;
            bottom: 10px;
            background: var(--accent-color);
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: var(--transition);
        }

        .avatar-edit:hover {
            transform: scale(1.1);
        }

        .avatar-edit input {
            display: none;
        }

        .avatar-edit label {
            cursor: pointer;
            color: white;
        }

        .profile-name {
            font-size: 1.75rem;
            margin-bottom: 0.5rem;
            font-weight: 600;
        }

        .profile-title {
            font-size: 1.1rem;
            opacity: 0.9;
            margin-bottom: 0.75rem;
        }

        .profile-badge {
            display: inline-block;
            background: rgba(255, 255, 255, 0.2);
            padding: 0.35rem 1rem;
            border-radius: 50px;
            font-size: 0.85rem;
            font-weight: 500;
        }

        .profile-body {
            padding: 2rem;
        }

        .tabs {
            display: flex;
            border-bottom: 1px solid #e0e0e0;
            margin-bottom: 2rem;
            flex-wrap: wrap;
        }

        .tab {
            padding: 0.75rem 1.5rem;
            cursor: pointer;
            font-weight: 500;
            color: #666;
            position: relative;
            transition: var(--transition);
        }

        .tab:hover {
            color: var(--primary-color);
        }

        .tab.active {
            color: var(--primary-color);
        }

        .tab.active::after {
            content: '';
            position: absolute;
            bottom: -1px;
            left: 0;
            width: 100%;
            height: 3px;
            background: var(--primary-color);
            border-radius: 3px 3px 0 0;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .section-title {
            font-size: 1.5rem;
            margin-bottom: 1.5rem;
            color: var(--dark-color);
            font-weight: 600;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            color: #444;
        }

        .form-control {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 1px solid #ddd;
            border-radius: var(--border-radius);
            font-size: 1rem;
            transition: var(--transition);
        }

        .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.2);
            outline: none;
        }

        textarea.form-control {
            min-height: 120px;
            resize: vertical;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.75rem 1.5rem;
            border-radius: var(--border-radius);
            font-size: 1rem;
            font-weight: 500;
            cursor: pointer;
            transition: var(--transition);
            border: none;
            gap: 0.5rem;
        }

        .btn-primary {
            background-color: var(--primary-color);
            color: white;
        }

        .btn-primary:hover {
            background-color: var(--secondary-color);
            transform: translateY(-2px);
        }

        .btn-outline {
            background: transparent;
            color: var(--primary-color);
            border: 1px solid var(--primary-color);
        }

        .btn-outline:hover {
            background: rgba(67, 97, 238, 0.1);
        }

        .profile-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-item {
            background: white;
            padding: 1.5rem;
            border-radius: var(--border-radius);
            text-align: center;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
            transition: var(--transition);
        }

        .stat-item:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
        }

        .stat-value {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 0.5rem;
        }

        .stat-label {
            color: #666;
            font-size: 0.9rem;
        }

        .spinner {
            display: inline-block;
            width: 1rem;
            height: 1rem;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .profile-header {
                padding: 1.5rem 1rem;
            }
            
            .avatar-upload {
                width: 120px;
                height: 120px;
            }
            
            .profile-name {
                font-size: 1.5rem;
            }
            
            .profile-body {
                padding: 1.5rem;
            }
            
            .tab {
                padding: 0.5rem 1rem;
                font-size: 0.9rem;
            }
            
            .grid {
                grid-template-columns: 1fr;
            }
            
            .profile-stats {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 480px) {
            .profile-container {
                padding: 0 0.5rem;
            }
            
            .profile-header {
                padding: 1rem 0.5rem;
            }
            
            .profile-body {
                padding: 1rem;
            }
            
            .stat-value {
                font-size: 2rem;
            }
            
            .btn {
                width: 100%;
                margin-bottom: 0.5rem;
            }
        }
    </style>
</head>
<body>
<div class="profile-container">
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle alert-icon"></i>
            <?= htmlspecialchars($_SESSION['success']) ?>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle alert-icon"></i>
            <?= htmlspecialchars($_SESSION['error']) ?>
        </div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <div class="profile-card">
        <div class="profile-header">
            <form id="avatarForm" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                <div class="avatar-upload">
                    <img src="/artisan-ecommerce/images/uploads/avatars/<?= htmlspecialchars($user['avatar'] ?? 'default-avatar.jpg') ?>" 
                         class="profile-avatar" 
                         id="avatar-preview"
                         alt="Avatar">
                    <div class="avatar-edit">
                        <input type="file" id="avatar-upload" name="avatar" accept="image/*">
                        <label for="avatar-upload" title="Changer la photo">
                            <i class="fas fa-camera"></i>
                        </label>
                    </div>
                </div>
            </form>
            <h1 class="profile-name"><?= htmlspecialchars($user['prenom'] . ' ' . $user['nom']) ?></h1>
            <div class="profile-title"><?= htmlspecialchars($artisan['nom_atelier']) ?></div>
            <div class="profile-badge">Artisan</div>
        </div>

        <div class="profile-body">
            <div class="tabs">
                <div class="tab active" data-tab="profile">Profil</div>
                <div class="tab" data-tab="atelier">Atelier</div>
                <div class="tab" data-tab="security">Sécurité</div>
                <div class="tab" data-tab="stats">Statistiques</div>
            </div>

            <form method="POST" enctype="multipart/form-data" id="profileForm">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">

                <div class="tab-content active" id="profile-tab">
                    <h2 class="section-title">Informations Personnelles</h2>
                    
                    <div class="grid">
                        <div class="form-group">
                            <label class="form-label" for="nom">Nom</label>
                            <input type="text" class="form-control" id="nom" name="nom" 
                                   value="<?= htmlspecialchars($user['nom'] ?? '') ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label" for="prenom">Prénom</label>
                            <input type="text" class="form-control" id="prenom" name="prenom" 
                                   value="<?= htmlspecialchars($user['prenom'] ?? '') ?>" required>
                        </div>
                    </div>
                    
                    <div class="grid">
                        <div class="form-group">
                            <label class="form-label" for="username">Nom d'utilisateur</label>
                            <input type="text" class="form-control" id="username" name="username" 
                                   value="<?= htmlspecialchars($user['username'] ?? '') ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label" for="email">Email</label>
                            <input type="email" class="form-control" id="email" name="email" 
                                   value="<?= htmlspecialchars($user['email'] ?? '') ?>" required>
                        </div>
                    </div>
                    
                    <div class="grid">
                        <div class="form-group">
                            <label class="form-label" for="telephone">Téléphone</label>
                            <input type="tel" class="form-control" id="telephone" name="telephone" 
                                   value="<?= htmlspecialchars($user['telephone'] ?? '') ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="adresse">Adresse</label>
                        <input type="text" class="form-control" id="adresse" name="adresse" 
                               value="<?= htmlspecialchars($user['adresse'] ?? '') ?>">
                    </div>
                    
                    <div class="grid">
                        <div class="form-group">
                            <label class="form-label" for="code_postal">Code Postal</label>
                            <input type="text" class="form-control" id="code_postal" name="code_postal" 
                                   value="<?= htmlspecialchars($user['code_postal'] ?? '') ?>">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label" for="ville">Ville</label>
                            <input type="text" class="form-control" id="ville" name="ville" 
                                   value="<?= htmlspecialchars($user['ville'] ?? '') ?>">
                        </div>
                    </div>
                </div>

                <div class="tab-content" id="atelier-tab">
                    <h2 class="section-title">Informations sur l'Atelier</h2>
                    
                    <div class="form-group">
                        <label class="form-label" for="nom_atelier">Nom de l'Atelier</label>
                        <input type="text" class="form-control" id="nom_atelier" name="nom_atelier" 
                               value="<?= htmlspecialchars($artisan['nom_atelier'] ?? '') ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="specialite">Spécialité</label>
                        <input type="text" class="form-control" id="specialite" name="specialite" 
                               value="<?= htmlspecialchars($artisan['specialite'] ?? '') ?>">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="localisation">Localisation</label>
                        <input type="text" class="form-control" id="localisation" name="localisation" 
                               value="<?= htmlspecialchars($artisan['localisation'] ?? '') ?>">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="social_facebook">Facebook</label>
                        <input type="url" class="form-control" id="social_facebook" name="social_facebook" 
                               value="<?= htmlspecialchars($artisan['social_facebook'] ?? '') ?>"
                               placeholder="https://facebook.com/votre-page">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="social_instagram">Instagram</label>
                        <input type="url" class="form-control" id="social_instagram" name="social_instagram" 
                               value="<?= htmlspecialchars($artisan['social_instagram'] ?? '') ?>"
                               placeholder="https://instagram.com/votre-compte">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="description">Description</label>
                        <textarea class="form-control" id="description" name="description"><?= htmlspecialchars($artisan['description'] ?? '') ?></textarea>
                    </div>
                </div>

                <div class="tab-content" id="security-tab">
                    <h2 class="section-title">Sécurité</h2>
                    
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle alert-icon"></i>
                        Laissez ces champs vides si vous ne souhaitez pas modifier votre mot de passe.
                    </div>
                    
                    <div class="grid">
                        <div class="form-group">
                            <label class="form-label" for="current_password">Mot de passe actuel</label>
                            <input type="password" class="form-control" id="current_password" name="current_password">
                        </div>
                    </div>
                    
                    <div class="grid">
                        <div class="form-group">
                            <label class="form-label" for="password">Nouveau mot de passe</label>
                            <input type="password" class="form-control" id="password" name="password">
                            <div class="password-strength" style="margin-top: 0.5rem; display: none;">
                                <div class="strength-bar" style="height: 4px; background: #eee; border-radius: 2px; overflow: hidden;">
                                    <div class="strength-indicator" style="height: 100%; width: 0%; transition: width 0.3s;"></div>
                                </div>
                                <div class="strength-text" style="font-size: 0.8rem; color: #666; margin-top: 0.25rem;"></div>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label" for="password_confirm">Confirmer le nouveau mot de passe</label>
                            <input type="password" class="form-control" id="password_confirm" name="password_confirm">
                        </div>
                    </div>
                </div>

                <div class="tab-content" id="stats-tab">
                    <h2 class="section-title">Statistiques</h2>
                    
                    <div class="profile-stats">
                        <div class="stat-item">
                            <div class="stat-value" id="product-count">0</div>
                            <div class="stat-label">Produits</div>
                        </div>
                        
                        <div class="stat-item">
                            <div class="stat-value" id="order-count">0</div>
                            <div class="stat-label">Commandes</div>
                        </div>
                        
                        <div class="stat-item">
                            <div class="stat-value" id="review-count">0</div>
                            <div class="stat-label">Avis</div>
                        </div>
                        
                        <div class="stat-item">
                            <div class="stat-value" id="rating">0.0</div>
                            <div class="stat-label">Note moyenne</div>
                        </div>
                    </div>
                    
                    <div class="chart-container" style="margin-top: 2rem; height: 300px;">
                        <canvas id="statsChart"></canvas>
                    </div>
                    
                    <div class="alert alert-info" style="margin-top: 1.5rem;">
                        <i class="fas fa-info-circle alert-icon"></i>
                        Ces statistiques sont mises à jour quotidiennement.
                    </div>
                </div>

                <div class="form-group" style="margin-top: 2rem;">
                    <button type="submit" class="btn btn-primary" id="submit-btn">
                        <i class="fas fa-save"></i> Enregistrer les modifications
                    </button>
                    <a href="/artisan-ecommerce/artisan/dashboard.php" class="btn btn-outline">
                        <i class="fas fa-arrow-left"></i> Retour au tableau de bord
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/js/all.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Tab functionality
    const tabs = document.querySelectorAll('.tab');
    tabs.forEach(tab => {
        tab.addEventListener('click', function() {
            // Remove active class from all tabs and contents
            document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
            document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
            
            // Add active class to clicked tab and corresponding content
            this.classList.add('active');
            const tabId = this.getAttribute('data-tab');
            document.getElementById(tabId + '-tab').classList.add('active');
            
            // If stats tab is opened, update chart
            if (tabId === 'stats') {
                updateChart();
            }
        });
    });

    // Avatar preview and upload
    const avatarUpload = document.getElementById('avatar-upload');
    const avatarPreview = document.getElementById('avatar-preview');
    const avatarForm = document.getElementById('avatarForm');
    
    if (avatarUpload) {
        avatarUpload.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file && file.type.match('image.*')) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    avatarPreview.src = e.target.result;
                    
                    // Create FormData and submit the avatar form
                    const formData = new FormData(avatarForm);
                    
                    fetch('', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => {
                        if (response.ok) {
                            window.location.reload();
                        } else {
                            console.error('Error uploading avatar');
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                    });
                }
                
                reader.readAsDataURL(file);
            }
        });
    }

    // Form submission loading indicator
    const form = document.getElementById('profileForm');
    if (form) {
        form.addEventListener('submit', function() {
            const submitBtn = document.getElementById('submit-btn');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner"></span> Enregistrement...';
            }
        });
    }

    // Password confirmation validation
    const password = document.getElementById('password');
    const passwordConfirm = document.getElementById('password_confirm');
    
    if (password && passwordConfirm) {
        function validatePassword() {
            if (password.value !== passwordConfirm.value) {
                passwordConfirm.setCustomValidity("Les mots de passe ne correspondent pas");
            } else {
                passwordConfirm.setCustomValidity('');
            }
        }
        
        password.addEventListener('change', validatePassword);
        passwordConfirm.addEventListener('keyup', validatePassword);
    }

    // Password strength indicator
    if (password) {
        const strengthBar = document.querySelector('.strength-indicator');
        const strengthText = document.querySelector('.strength-text');
        const strengthContainer = document.querySelector('.password-strength');
        
        password.addEventListener('input', function() {
            const value = this.value;
            strengthContainer.style.display = value ? 'block' : 'none';
            
            // Calculate strength
            let strength = 0;
            if (value.length >= 8) strength += 1;
            if (value.match(/[a-z]/)) strength += 1;
            if (value.match(/[A-Z]/)) strength += 1;
            if (value.match(/[0-9]/)) strength += 1;
            if (value.match(/[^a-zA-Z0-9]/)) strength += 1;
            
            // Update UI
            const width = (strength / 5) * 100;
            strengthBar.style.width = width + '%';
            
            // Set color and text based on strength
            let color, text;
            if (strength <= 1) {
                color = '#f44336';
                text = 'Faible';
            } else if (strength <= 3) {
                color = '#ff9800';
                text = 'Moyen';
            } else {
                color = '#4bb543';
                text = 'Fort';
            }
            
            strengthBar.style.backgroundColor = color;
            strengthText.textContent = text;
            strengthText.style.color = color;
        });
    }

    // Load statistics
    loadStatistics();

    // Auto-format phone number
    const phoneInput = document.getElementById('telephone');
    if (phoneInput) {
        phoneInput.addEventListener('input', function(e) {
            const value = this.value.replace(/\D/g, '');
            let formattedValue = '';
            
            if (value.length > 0) {
                formattedValue = value.substring(0, 2);
                if (value.length > 2) {
                    formattedValue += ' ' + value.substring(2, 4);
                    if (value.length > 4) {
                        formattedValue += ' ' + value.substring(4, 6);
                        if (value.length > 6) {
                            formattedValue += ' ' + value.substring(6, 8);
                            if (value.length > 8) {
                                formattedValue += ' ' + value.substring(8, 10);
                            }
                        }
                    }
                }
            }
            
            this.value = formattedValue;
        });
    }

    // Chart initialization
    let statsChart;
    function initChart() {
        const ctx = document.getElementById('statsChart').getContext('2d');
        statsChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: ['Produits', 'Commandes', 'Avis', 'Note moyenne'],
                datasets: [{
                    label: 'Statistiques',
                    data: [0, 0, 0, 0],
                    backgroundColor: [
                        'rgba(67, 97, 238, 0.7)',
                        'rgba(76, 201, 240, 0.7)',
                        'rgba(63, 55, 201, 0.7)',
                        'rgba(111, 66, 193, 0.7)'
                    ],
                    borderColor: [
                        'rgba(67, 97, 238, 1)',
                        'rgba(76, 201, 240, 1)',
                        'rgba(63, 55, 201, 1)',
                        'rgba(111, 66, 193, 1)'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true
                    }
                },
                plugins: {
                    legend: {
                        display: false
                    }
                }
            }
        });
    }

    function updateChart() {
        if (!statsChart) {
            initChart();
        }
        
        // Get the current values
        const productCount = parseInt(document.getElementById('product-count').textContent);
        const orderCount = parseInt(document.getElementById('order-count').textContent);
        const reviewCount = parseInt(document.getElementById('review-count').textContent);
        const rating = parseFloat(document.getElementById('rating').textContent);
        
        // Update chart data
        statsChart.data.datasets[0].data = [productCount, orderCount, reviewCount, rating];
        statsChart.update();
    }

    function loadStatistics() {
        // In a real application, you would fetch this data via AJAX
        // For demo purposes, we'll simulate with random numbers
        
        setTimeout(() => {
            const productCount = Math.floor(Math.random() * 50) + 5;
            const orderCount = Math.floor(Math.random() * 100) + 10;
            const reviewCount = Math.floor(Math.random() * 30) + 3;
            const rating = (Math.random() * 2 + 3).toFixed(1);
            
            // Animate numbers
            animateValue('product-count', 0, productCount, 1000);
            animateValue('order-count', 0, orderCount, 1000);
            animateValue('review-count', 0, reviewCount, 1000);
            animateValue('rating', 0, parseFloat(rating), 1000);
            
            // Initialize chart if stats tab is active
            if (document.querySelector('.tab[data-tab="stats"]').classList.contains('active')) {
                initChart();
                setTimeout(updateChart, 1000);
            }
        }, 500);
    }

    function animateValue(id, start, end, duration) {
        const obj = document.getElementById(id);
        let startTimestamp = null;
        const step = (timestamp) => {
            if (!startTimestamp) startTimestamp = timestamp;
            const progress = Math.min((timestamp - startTimestamp) / duration, 1);
            
            if (id === 'rating') {
                obj.innerHTML = (progress * (end - start) + start).toFixed(1);
            } else {
                obj.innerHTML = Math.floor(progress * (end - start) + start);
            }
            
            if (progress < 1) {
                window.requestAnimationFrame(step);
            }
        };
        window.requestAnimationFrame(step);
    }
});
</script>

<?php include '../../includes/footer.php'; ?>
</body>
</html>