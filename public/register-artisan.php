<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

$errors = [];
$success = false;

// Common user fields
$nom = '';
$prenom = '';
$username = '';
$email = '';
$password = '';
$confirm_password = '';
$adresse = '';
$code_postal = '';
$ville = '';
$telephone = '';
$avatar = '';

// Artisan-specific fields
$nom_atelier = '';
$description = '';
$specialite = '';
$localisation = '';
$social_facebook = '';
$social_instagram = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Nettoyage des données communes
    $nom = sanitize($_POST['nom'] ?? '');
    $prenom = sanitize($_POST['prenom'] ?? '');
    $username = sanitize($_POST['username'] ?? '');
    $email = sanitize($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $adresse = sanitize($_POST['adresse'] ?? '');
    $code_postal = sanitize($_POST['code_postal'] ?? '');
    $ville = sanitize($_POST['ville'] ?? '');
    $telephone = sanitize($_POST['telephone'] ?? '');

    // Nettoyage des données spécifiques aux artisans
    $nom_atelier = sanitize($_POST['nom_atelier'] ?? '');
    $description = sanitize($_POST['description'] ?? '');
    $specialite = sanitize($_POST['specialite'] ?? '');
    $localisation = sanitize($_POST['localisation'] ?? '');
    $social_facebook = sanitize($_POST['social_facebook'] ?? '');
    $social_instagram = sanitize($_POST['social_instagram'] ?? '');

    // Validation des champs communs
    if (empty($prenom)) {
        $errors['prenom'] = "Le prénom est obligatoire";
    } elseif (strlen($prenom) > 100) {
        $errors['prenom'] = "Le prénom ne doit pas dépasser 100 caractères";
    }

    if (empty($nom)) {
        $errors['nom'] = "Le nom est obligatoire";
    } elseif (strlen($nom) > 100) {
        $errors['nom'] = "Le nom ne doit pas dépasser 100 caractères";
    }

    if (empty($username)) {
        $errors['username'] = "Le nom d'utilisateur est obligatoire";
    } elseif (strlen($username) > 50) {
        $errors['username'] = "Le nom d'utilisateur ne doit pas dépasser 50 caractères";
    } else {
        // Vérifier si le username existe déjà
        $stmt = $db->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            $errors['username'] = "Ce nom d'utilisateur est déjà utilisé";
        }
    }

    if (empty($email)) {
        $errors['email'] = "L'email est obligatoire";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = "L'email n'est pas valide";
    } elseif (strlen($email) > 100) {
        $errors['email'] = "L'email ne doit pas dépasser 100 caractères";
    } else {
        // Vérifier si l'email existe déjà
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $errors['email'] = "Cet email est déjà utilisé";
        }
    }

    if (empty($password)) {
        $errors['password'] = "Le mot de passe est obligatoire";
    } elseif (strlen($password) < 8) {
        $errors['password'] = "Le mot de passe doit contenir au moins 8 caractères";
    }

    if ($password !== $confirm_password) {
        $errors['confirm_password'] = "Les mots de passe ne correspondent pas";
    }

    if (!empty($telephone) && !preg_match('/^[0-9\s\+\(\)\.\-]{10,20}$/', $telephone)) {
        $errors['telephone'] = "Le numéro de téléphone n'est pas valide";
    }

    if (!isset($_POST['terms'])) {
        $errors['terms'] = "Vous devez accepter les conditions d'utilisation";
    }

    // Validation des champs spécifiques aux artisans
    if (empty($nom_atelier)) {
        $errors['nom_atelier'] = "Le nom de l'atelier est obligatoire";
    } elseif (strlen($nom_atelier) > 100) {
        $errors['nom_atelier'] = "Le nom de l'atelier ne doit pas dépasser 100 caractères";
    }

    if (!empty($social_facebook) && !filter_var($social_facebook, FILTER_VALIDATE_URL)) {
        $errors['social_facebook'] = "L'URL Facebook n'est pas valide";
    }

    if (!empty($social_instagram) && !filter_var($social_instagram, FILTER_VALIDATE_URL)) {
        $errors['social_instagram'] = "L'URL Instagram n'est pas valide";
    }

    // Traitement de l'avatar
    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
        $maxSize = 2 * 1024 * 1024; // 2MB
        
        $fileType = $_FILES['avatar']['type'];
        $fileSize = $_FILES['avatar']['size'];
        
        if (!in_array($fileType, $allowedTypes)) {
            $errors['avatar'] = "Seuls les fichiers JPEG, PNG et GIF sont autorisés";
        } elseif ($fileSize > $maxSize) {
            $errors['avatar'] = "Le fichier est trop volumineux (max 2MB)";
        } else {
            $uploadDir = __DIR__ . '/../uploads/avatars/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            
            $extension = pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION);
            $filename = uniqid('avatar_') . '.' . $extension;
            $destination = $uploadDir . $filename;
            
            if (move_uploaded_file($_FILES['avatar']['tmp_name'], $destination)) {
                $avatar = 'uploads/avatars/' . $filename;
            } else {
                $errors['avatar'] = "Erreur lors du téléchargement de l'avatar";
            }
        }
    }

    // Si pas d'erreurs, enregistrement en base
    if (empty($errors)) {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        
        try {
            $db->beginTransaction();
            
            // Créer l'utilisateur principal avec le rôle 'artisan'
            $stmt = $db->prepare("
                INSERT INTO users 
                (username, email, password, role, nom, prenom, adresse, code_postal, ville, telephone, avatar) 
                VALUES (?, ?, ?, 'artisan', ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $username,
                $email,
                $hashed_password,
                $nom,
                $prenom,
                $adresse,
                $code_postal,
                $ville,
                $telephone,
                $avatar
            ]);
            
            $userId = $db->lastInsertId();
            
            // Créer l'entrée dans la table artisans
            $stmt = $db->prepare("
                INSERT INTO artisans 
                (user_id, nom_atelier, description, specialite, localisation, social_facebook, social_instagram) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $userId,
                $nom_atelier,
                $description,
                $specialite,
                $localisation,
                $social_facebook,
                $social_instagram
            ]);
            
            $db->commit();
            
            $success = true;
            // Redirection après 3 secondes
            header("Refresh: 3; url=login.php");
        } catch (PDOException $e) {
            $db->rollBack();
            $errors['general'] = "Une erreur s'est produite lors de l'inscription: " . $e->getMessage();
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
    <title>Inscription Artisan - Artisans Créateurs</title>
    <link rel="stylesheet" href="/assets/css/style.css?v=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* Registration Page Specific Styles */
        .registration-page {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            background-color: #f9f9f9;
        }

        .registration-main {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem 0;
        }
        
        .registration-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            width: 100%;
            max-width: 600px;
            padding: 2.5rem;
            margin: 1rem;
        }
        
        .registration-header {
            text-align: center;
            margin-bottom: 2rem;
        }
        
        .registration-header h1 {
            color: #d97706;
            font-size: 1.8rem;
            margin-bottom: 0.5rem;
        }
        
        .registration-header p {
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
            border-color: #d97706;
            box-shadow: 0 0 0 3px rgba(217, 119, 6, 0.1);
            outline: none;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }
        
        .address-row {
            display: grid;
            grid-template-columns: 2fr 1fr 2fr;
            gap: 1rem;
        }
        
        .password-strength {
            height: 4px;
            background: #eee;
            margin-top: 0.5rem;
            border-radius: 2px;
        }
        
        .password-strength-bar {
            height: 100%;
            width: 0%;
            transition: width 0.3s;
        }
        
        .btn-primary {
            width: 100%;
            padding: 0.875rem;
            background-color: #d97706;
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.2s;
        }
        
        .btn-primary:hover {
            background-color: #b65c04;
        }
        
        .form-footer {
            text-align: center;
            margin-top: 1.5rem;
            color: #666;
        }
        
        .form-footer a {
            color: #d97706;
            font-weight: 500;
        }
        
        .alert {
            padding: 1rem;
            border-radius: 6px;
            margin-bottom: 1.5rem;
        }
        
        .alert-success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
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
        
        .terms-check {
            display: flex;
            align-items: center;
            margin: 1.5rem 0;
        }
        
        .terms-check input {
            margin-right: 0.5rem;
        }
        
        .avatar-preview {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            margin-bottom: 1rem;
            display: none;
        }
        
        .avatar-upload {
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        
        .avatar-label {
            cursor: pointer;
            display: inline-block;
            padding: 0.5rem 1rem;
            background-color: #f0f0f0;
            border-radius: 4px;
            margin-top: 0.5rem;
        }
        
        .artisan-fields {
            margin-top: 2rem;
            padding-top: 2rem;
            border-top: 1px solid #eee;
        }
        
        .artisan-fields h2 {
            color: #d97706;
            font-size: 1.25rem;
            margin-bottom: 1rem;
        }
        
        @media (max-width: 768px) {
            .form-row, .address-row {
                grid-template-columns: 1fr;
            }
            
            .registration-card {
                padding: 1.5rem;
            }
        }
    </style>
</head>
<body class="registration-page">
    <main class="registration-main">
        <div class="registration-card">
            <div class="registration-header">
                <h1>Inscription Artisan</h1>
                <p>Créez votre compte artisan pour présenter vos créations et services</p>
            </div>
            
            <?php if ($success): ?>
                <div class="alert alert-success">
                    Inscription réussie ! Redirection vers la page de connexion...
                </div>
            <?php elseif (isset($errors['general'])): ?>
                <div class="alert alert-error">
                    <?= htmlspecialchars($errors['general']) ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" class="registration-form" enctype="multipart/form-data">
                <div class="form-group avatar-upload">
                    <img id="avatar-preview" class="avatar-preview" src="#" alt="Aperçu de l'avatar">
                    <label for="avatar" class="avatar-label">
                        <i class="fas fa-camera"></i> Photo de profil
                    </label>
                    <input type="file" id="avatar" name="avatar" accept="image/*" style="display: none;">
                    <?php if (isset($errors['avatar'])): ?>
                        <p class="error-message"><?= htmlspecialchars($errors['avatar']) ?></p>
                    <?php endif; ?>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="prenom" class="form-label">Prénom *</label>
                        <input type="text" id="prenom" name="prenom" value="<?= htmlspecialchars($prenom) ?>" 
                               class="form-input <?= isset($errors['prenom']) ? 'border-red-500' : '' ?>" maxlength="100">
                        <?php if (isset($errors['prenom'])): ?>
                            <p class="error-message"><?= htmlspecialchars($errors['prenom']) ?></p>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-group">
                        <label for="nom" class="form-label">Nom *</label>
                        <input type="text" id="nom" name="nom" value="<?= htmlspecialchars($nom) ?>" 
                               class="form-input <?= isset($errors['nom']) ? 'border-red-500' : '' ?>" maxlength="100">
                        <?php if (isset($errors['nom'])): ?>
                            <p class="error-message"><?= htmlspecialchars($errors['nom']) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="username" class="form-label">Nom d'utilisateur *</label>
                    <input type="text" id="username" name="username" value="<?= htmlspecialchars($username) ?>" 
                           class="form-input <?= isset($errors['username']) ? 'border-red-500' : '' ?>" maxlength="50">
                    <?php if (isset($errors['username'])): ?>
                        <p class="error-message"><?= htmlspecialchars($errors['username']) ?></p>
                    <?php endif; ?>
                </div>
                
                <div class="form-group">
                    <label for="email" class="form-label">Email *</label>
                    <input type="email" id="email" name="email" value="<?= htmlspecialchars($email) ?>" 
                           class="form-input <?= isset($errors['email']) ? 'border-red-500' : '' ?>" maxlength="100">
                    <?php if (isset($errors['email'])): ?>
                        <p class="error-message"><?= htmlspecialchars($errors['email']) ?></p>
                    <?php endif; ?>
                </div>
                
                <div class="form-group">
                    <label for="telephone" class="form-label">Téléphone</label>
                    <input type="tel" id="telephone" name="telephone" value="<?= htmlspecialchars($telephone) ?>" 
                           class="form-input <?= isset($errors['telephone']) ? 'border-red-500' : '' ?>" 
                           placeholder="+33 6 12 34 56 78" maxlength="20">
                    <?php if (isset($errors['telephone'])): ?>
                        <p class="error-message"><?= htmlspecialchars($errors['telephone']) ?></p>
                    <?php endif; ?>
                </div>
                
                <div class="form-group">
                    <label for="adresse" class="form-label">Adresse</label>
                    <input type="text" id="adresse" name="adresse" value="<?= htmlspecialchars($adresse) ?>" 
                           class="form-input <?= isset($errors['adresse']) ? 'border-red-500' : '' ?>">
                </div>
                
                <div class="address-row">
                    <div class="form-group">
                        <label for="ville" class="form-label">Ville</label>
                        <input type="text" id="ville" name="ville" value="<?= htmlspecialchars($ville) ?>" 
                               class="form-input <?= isset($errors['ville']) ? 'border-red-500' : '' ?>" maxlength="50">
                    </div>
                    
                    <div class="form-group">
                        <label for="code_postal" class="form-label">Code postal</label>
                        <input type="text" id="code_postal" name="code_postal" value="<?= htmlspecialchars($code_postal) ?>" 
                               class="form-input <?= isset($errors['code_postal']) ? 'border-red-500' : '' ?>" maxlength="10">
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="password" class="form-label">Mot de passe *</label>
                    <input type="password" id="password" name="password" 
                           class="form-input <?= isset($errors['password']) ? 'border-red-500' : '' ?>">
                    <div class="password-strength">
                        <div class="password-strength-bar" id="password-strength-bar"></div>
                    </div>
                    <?php if (isset($errors['password'])): ?>
                        <p class="error-message"><?= htmlspecialchars($errors['password']) ?></p>
                    <?php else: ?>
                        <p class="text-xs text-gray-500 mt-1">Minimum 8 caractères</p>
                    <?php endif; ?>
                </div>
                
                <div class="form-group">
                    <label for="confirm_password" class="form-label">Confirmer le mot de passe *</label>
                    <input type="password" id="confirm_password" name="confirm_password" 
                           class="form-input <?= isset($errors['confirm_password']) ? 'border-red-500' : '' ?>">
                    <?php if (isset($errors['confirm_password'])): ?>
                        <p class="error-message"><?= htmlspecialchars($errors['confirm_password']) ?></p>
                    <?php endif; ?>
                </div>
                
                <!-- Artisan-specific fields -->
                <div class="artisan-fields">
                    <h2>Informations professionnelles</h2>
                    
                    <div class="form-group">
                        <label for="nom_atelier" class="form-label">Nom de l'atelier/entreprise *</label>
                        <input type="text" id="nom_atelier" name="nom_atelier" value="<?= htmlspecialchars($nom_atelier) ?>" 
                               class="form-input <?= isset($errors['nom_atelier']) ? 'border-red-500' : '' ?>" maxlength="100">
                        <?php if (isset($errors['nom_atelier'])): ?>
                            <p class="error-message"><?= htmlspecialchars($errors['nom_atelier']) ?></p>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-group">
                        <label for="specialite" class="form-label">Spécialité</label>
                        <input type="text" id="specialite" name="specialite" value="<?= htmlspecialchars($specialite) ?>" 
                               class="form-input <?= isset($errors['specialite']) ? 'border-red-500' : '' ?>" maxlength="100">
                        <p class="text-xs text-gray-500 mt-1">Ex: Menuiserie, Céramique, Couture...</p>
                    </div>
                    
                    <div class="form-group">
                        <label for="description" class="form-label">Description</label>
                        <textarea id="description" name="description" class="form-input" rows="4"><?= htmlspecialchars($description) ?></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="localisation" class="form-label">Localisation de l'atelier</label>
                        <input type="text" id="localisation" name="localisation" value="<?= htmlspecialchars($localisation) ?>" 
                               class="form-input <?= isset($errors['localisation']) ? 'border-red-500' : '' ?>">
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="social_facebook" class="form-label">Facebook</label>
                            <input type="url" id="social_facebook" name="social_facebook" value="<?= htmlspecialchars($social_facebook) ?>" 
                                   class="form-input <?= isset($errors['social_facebook']) ? 'border-red-500' : '' ?>" placeholder="https://">
                            <?php if (isset($errors['social_facebook'])): ?>
                                <p class="error-message"><?= htmlspecialchars($errors['social_facebook']) ?></p>
                            <?php endif; ?>
                        </div>
                        
                        <div class="form-group">
                            <label for="social_instagram" class="form-label">Instagram</label>
                            <input type="url" id="social_instagram" name="social_instagram" value="<?= htmlspecialchars($social_instagram) ?>" 
                                   class="form-input <?= isset($errors['social_instagram']) ? 'border-red-500' : '' ?>" placeholder="https://">
                            <?php if (isset($errors['social_instagram'])): ?>
                                <p class="error-message"><?= htmlspecialchars($errors['social_instagram']) ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <div class="terms-check">
                    <input type="checkbox" id="terms" name="terms" required>
                    <label for="terms">
                        J'accepte les <a href="/terms" class="text-blue-600">conditions d'utilisation</a> *
                    </label>
                    <?php if (isset($errors['terms'])): ?>
                        <p class="error-message"><?= htmlspecialchars($errors['terms']) ?></p>
                    <?php endif; ?>
                </div>
                
                <button type="submit" class="btn-primary">S'inscrire</button>
                
                <div class="form-footer">
                    Vous êtes un client ? <a href="register-client.php">Inscrivez-vous comme client</a>
                </div>
            </form>
        </div>
    </main>

    <script>
        // Password strength indicator
        document.getElementById('password').addEventListener('input', function(e) {
            const password = e.target.value;
            const strengthBar = document.getElementById('password-strength-bar');
            let strength = 0;
            
            if (password.length >= 8) strength += 1;
            if (password.match(/[a-z]/) && password.match(/[A-Z]/)) strength += 1;
            if (password.match(/[0-9]/)) strength += 1;
            if (password.match(/[^a-zA-Z0-9]/)) strength += 1;
            
            const width = strength * 25;
            strengthBar.style.width = width + '%';
            
            // Update color based on strength
            if (strength < 2) {
                strengthBar.style.backgroundColor = '#ef4444'; // red
            } else if (strength < 4) {
                strengthBar.style.backgroundColor = '#f59e0b'; // orange
            } else {
                strengthBar.style.backgroundColor = '#10b981'; // green
            }
        });
        
        // Avatar preview
        document.getElementById('avatar').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                const preview = document.getElementById('avatar-preview');
                
                reader.onload = function(event) {
                    preview.src = event.target.result;
                    preview.style.display = 'block';
                }
                
                reader.readAsDataURL(file);
            }
        });
        
        // Form validation
        document.querySelector('form').addEventListener('submit', function(e) {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (password !== confirmPassword) {
                e.preventDefault();
                alert('Les mots de passe ne correspondent pas');
                return false;
            }
            
            if (!document.getElementById('terms').checked) {
                e.preventDefault();
                alert('Vous devez accepter les conditions d\'utilisation');
                return false;
            }
            
            return true;
        });

        // Formatage automatique du téléphone
        document.getElementById('telephone').addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length > 0) {
                value = value.match(/.{1,2}/g).join(' ');
            }
            e.target.value = value;
        });
    </script>
</body>
</html>

<?php require_once '../includes/footer.php'; ?>