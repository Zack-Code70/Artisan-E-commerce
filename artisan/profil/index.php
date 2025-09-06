<?php
require_once '../../includes/db.php';
require_once '../../includes/functions.php';
require_once '../../includes/auth.php';

/*if (!isArtisan()) {
    header('Location: /public/login.php');
    exit;
}*/

$userId = $_SESSION['user_id'];

// Get artisan info
$stmt = $db->prepare("
    SELECT u.*, a.* 
    FROM users u
    JOIN artisans a ON u.id = a.user_id
    WHERE u.id = ?
");
$stmt->execute([$userId]);
$artisan = $stmt->fetch(PDO::FETCH_ASSOC);

// Form processing
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $errors = [];
    
    // Data validation
    $nom = sanitize($_POST['nom'] ?? '');
    $prenom = sanitize($_POST['prenom'] ?? '');
    $email = sanitize($_POST['email'] ?? '');
    $telephone = sanitize($_POST['telephone'] ?? '');
    $adresse = sanitize($_POST['adresse'] ?? '');
    $code_postal = sanitize($_POST['code_postal'] ?? '');
    $ville = sanitize($_POST['ville'] ?? '');
    $nom_atelier = sanitize($_POST['nom_atelier'] ?? '');
    $description = sanitize($_POST['description'] ?? '');
    $specialite = sanitize($_POST['specialite'] ?? '');
    $localisation = sanitize($_POST['localisation'] ?? '');
    
    if (empty($nom)) $errors[] = "Le nom est obligatoire";
    if (empty($prenom)) $errors[] = "Le prénom est obligatoire";
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "L'email n'est pas valide";
    if (empty($nom_atelier)) $errors[] = "Le nom de l'atelier est obligatoire";
    
    // Avatar handling
    $avatar = $artisan['avatar'];
    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
        $uploadResult = uploadImage($_FILES['avatar'], 'avatars');
        
        if ($uploadResult['success']) {
            $avatar = $uploadResult['filename'];
            
            // Create thumbnail (100x100)
            createThumbnail(
                $uploadResult['filepath'], 
                dirname($uploadResult['filepath']) . '/thumb_' . $uploadResult['filename'], 
                100, 
                100
            );
            
            // Delete old avatar if not default
            if (!empty($artisan['avatar']) && $artisan['avatar'] !== 'default.jpg') {
                @unlink("../../images/avatars/" . $artisan['avatar']);
                @unlink("../../images/avatars/thumb_" . $artisan['avatar']);
            }
        } else {
            $errors[] = $uploadResult['error'];
        }
    }
    
    // Workshop photos handling
    $atelierPhotos = json_decode($artisan['photos_atelier'] ?? '[]', true) ?: [];
    
    if (!empty($_FILES['photos_atelier'])) {
        foreach ($_FILES['photos_atelier']['tmp_name'] as $key => $tmpName) {
            if ($_FILES['photos_atelier']['error'][$key] === UPLOAD_ERR_OK) {
                $file = [
                    'name' => $_FILES['photos_atelier']['name'][$key],
                    'type' => $_FILES['photos_atelier']['type'][$key],
                    'tmp_name' => $tmpName,
                    'error' => $_FILES['photos_atelier']['error'][$key],
                    'size' => $_FILES['photos_atelier']['size'][$key]
                ];
                
                $uploadResult = uploadImage($file, 'atelier');
                
                if ($uploadResult['success']) {
                    // Create thumbnail
                    createThumbnail(
                        $uploadResult['filepath'], 
                        dirname($uploadResult['filepath']) . '/thumb_' . $uploadResult['filename'], 
                        300, 
                        200
                    );
                    
                    $atelierPhotos[] = [
                        'filename' => $uploadResult['filename'],
                        'original_name' => $file['name'],
                        'mime_type' => $uploadResult['mime_type'],
                        'size' => $file['size'],
                        'uploaded_at' => date('Y-m-d H:i:s')
                    ];
                } else {
                    $errors[] = "Erreur sur la photo " . ($key + 1) . ": " . $uploadResult['error'];
                }
            }
        }
    }
    
    // Handle photo deletions
    if (!empty($_POST['deleted_photos'])) {
        $deletedPhotos = json_decode($_POST['deleted_photos'], true);
        foreach ($deletedPhotos as $photoIndex) {
            if (isset($atelierPhotos[$photoIndex])) {
                $photo = $atelierPhotos[$photoIndex];
                @unlink("../../images/atelier/" . $photo['filename']);
                @unlink("../../images/atelier/thumb_" . $photo['filename']);
                unset($atelierPhotos[$photoIndex]);
            }
        }
        $atelierPhotos = array_values($atelierPhotos); // Reindex array
    }
    
    // If no errors, update database
    if (empty($errors)) {
        try {
            // Update users table
            $stmt = $db->prepare("
                UPDATE users 
                SET nom = ?, prenom = ?, email = ?, telephone = ?, adresse = ?, code_postal = ?, ville = ?, avatar = ?
                WHERE id = ?
            ");
            $stmt->execute([
                $nom, $prenom, $email, $telephone, $adresse, $code_postal, $ville, $avatar, $userId
            ]);
            
            // Update artisans table
            $stmt = $db->prepare("
                UPDATE artisans 
                SET nom_atelier = ?, description = ?, specialite = ?, localisation = ?, photos_atelier = ?
                WHERE user_id = ?
            ");
            $stmt->execute([
                $nom_atelier, $description, $specialite, $localisation, 
                !empty($atelierPhotos) ? json_encode($atelierPhotos) : null, 
                $userId
            ]);
            
            $_SESSION['success'] = "Profil mis à jour avec succès";
            header("Location: index.php");
            exit;
        } catch (PDOException $e) {
            $errors[] = "Erreur lors de la mise à jour du profil: " . $e->getMessage();
        }
    }
}

require_once '../../includes/header.php';
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mon Profil Artisan</title>
    <style>
        :root {
            --primary-color: #4a6fa5;
            --secondary-color: #166088;
            --accent-color: #4fc3f7;
            --success-color: #4caf50;
            --danger-color: #f44336;
            --warning-color: #ff9800;
            --light-gray: #f5f5f5;
            --medium-gray: #e0e0e0;
            --dark-gray: #757575;
            --text-color: #333;
            --text-light: #fff;
            --border-radius: 8px;
            --box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            --transition: all 0.3s ease;
        }

        body {
            font-family: 'Segoe UI', Roboto, 'Helvetica Neue', sans-serif;
            line-height: 1.6;
            color: var(--text-color);
            background-color: #f9f9f9;
            margin: 0;
            padding: 0;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }

        h1, h2, h3, h4 {
            color: var(--secondary-color);
            margin-top: 0;
        }

        h1 {
            font-size: 2.2rem;
            margin-bottom: 1.5rem;
            border-bottom: 2px solid var(--accent-color);
            padding-bottom: 10px;
        }

        h2 {
            font-size: 1.8rem;
            margin: 1.5rem 0 1rem;
            color: var(--primary-color);
        }

        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: var(--border-radius);
            font-weight: 500;
        }

        .alert.danger {
            background-color: #ffebee;
            color: var(--danger-color);
            border-left: 4px solid var(--danger-color);
        }

        .alert.success {
            background-color: #e8f5e9;
            color: var(--success-color);
            border-left: 4px solid var(--success-color);
        }

        form {
            background: white;
            padding: 30px;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            margin-bottom: 30px;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-row {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            margin-bottom: 1.5rem;
        }

        .form-row .form-group {
            flex: 1;
            min-width: 250px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: var(--secondary-color);
        }

        input[type="text"],
        input[type="email"],
        input[type="tel"],
        input[type="password"],
        textarea,
        select {
            width: 100%;
            padding: 12px;
            border: 1px solid var(--medium-gray);
            border-radius: var(--border-radius);
            font-size: 16px;
            transition: var(--transition);
        }

        input[type="text"]:focus,
        input[type="email"]:focus,
        input[type="tel"]:focus,
        input[type="password"]:focus,
        textarea:focus,
        select:focus {
            border-color: var(--accent-color);
            outline: none;
            box-shadow: 0 0 0 3px rgba(79, 195, 247, 0.2);
        }

        textarea {
            min-height: 120px;
            resize: vertical;
        }

        input[type="file"] {
            width: 100%;
            padding: 10px 0;
        }

        .current-avatar {
            margin: 15px 0;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .current-avatar img {
            border-radius: 50%;
            object-fit: cover;
        }

        small {
            display: block;
            margin-top: 5px;
            color: var(--dark-gray);
            font-size: 0.85rem;
        }

        .photos-gallery {
            margin-top: 20px;
        }

        .photos-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }

        .photo-item {
            position: relative;
            border: 1px solid var(--medium-gray);
            border-radius: var(--border-radius);
            overflow: hidden;
            transition: var(--transition);
        }

        .photo-item:hover {
            transform: translateY(-3px);
            box-shadow: var(--box-shadow);
        }

        .photo-item img {
            width: 100%;
            height: 150px;
            object-fit: cover;
            display: block;
        }

        .photo-actions {
            display: flex;
            justify-content: space-between;
            padding: 10px;
            background: white;
        }

        .btn {
            display: inline-block;
            padding: 12px 24px;
            background-color: var(--primary-color);
            color: white;
            border: none;
            border-radius: var(--border-radius);
            font-size: 16px;
            cursor: pointer;
            text-decoration: none;
            text-align: center;
            transition: var(--transition);
        }

        .btn:hover {
            background-color: var(--secondary-color);
            transform: translateY(-2px);
        }

        .btn-small {
            padding: 6px 12px;
            font-size: 14px;
        }

        .btn.danger {
            background-color: var(--danger-color);
        }

        .btn.danger:hover {
            background-color: #d32f2f;
        }

        .profile-actions {
            display: flex;
            gap: 15px;
            margin-top: 30px;
            flex-wrap: wrap;
        }

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .form-row {
                flex-direction: column;
                gap: 0;
            }
            
            .form-row .form-group {
                width: 100%;
            }
            
            .photos-grid {
                grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            }
            
            .profile-actions {
                flex-direction: column;
            }
        }

        @media (max-width: 480px) {
            .container {
                padding: 15px;
            }
            
            form {
                padding: 20px;
            }
            
            .photo-actions {
                flex-direction: column;
                gap: 5px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Mon profil Artisan</h1>
        
        <?php if (!empty($errors)): ?>
            <div class="alert danger">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= htmlspecialchars($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php elseif (isset($_SESSION['success'])): ?>
            <div class="alert success">
                <?= htmlspecialchars($_SESSION['success']) ?>
            </div>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>
        
        <form method="post" enctype="multipart/form-data" id="profile-form">
            <input type="hidden" name="deleted_photos" id="deleted-photos" value="">
            
            <div class="form-row">
                <div class="form-group">
                    <label for="nom">Nom *</label>
                    <input type="text" id="nom" name="nom" value="<?= htmlspecialchars($artisan['nom']) ?>" required>
                </div>
                
                <div class="form-group">
                    <label for="prenom">Prénom *</label>
                    <input type="text" id="prenom" name="prenom" value="<?= htmlspecialchars($artisan['prenom']) ?>" required>
                </div>
            </div>
            
            <div class="form-group">
                <label for="email">Email *</label>
                <input type="email" id="email" name="email" value="<?= htmlspecialchars($artisan['email']) ?>" required>
            </div>
            
            <div class="form-group">
                <label for="telephone">Téléphone</label>
                <input type="tel" id="telephone" name="telephone" value="<?= htmlspecialchars($artisan['telephone']) ?>">
            </div>
            
            <div class="form-group">
                <label for="adresse">Adresse</label>
                <input type="text" id="adresse" name="adresse" value="<?= htmlspecialchars($artisan['adresse']) ?>">
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <label for="code_postal">Code postal</label>
                    <input type="text" id="code_postal" name="code_postal" value="<?= htmlspecialchars($artisan['code_postal']) ?>">
                </div>
                
                <div class="form-group">
                    <label for="ville">Ville</label>
                    <input type="text" id="ville" name="ville" value="<?= htmlspecialchars($artisan['ville']) ?>">
                </div>
            </div>
            
            <div class="form-group">
                <label for="avatar">Photo de profil</label>
                <input type="file" id="avatar" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif">
                <?php if (!empty($artisan['avatar'])): ?>
                    <div class="current-avatar">
                        <img src="/images/avatars/<?= htmlspecialchars($artisan['avatar']) ?>" 
                             alt="Avatar actuel" width="100">
                        <small>Image actuelle</small>
                    </div>
                <?php endif; ?>
                <small>Formats acceptés: JPG, PNG, WEBP, GIF. Taille max: 5MB</small>
            </div>
            
            <h2>Informations de l'atelier</h2>
            
            <div class="form-group">
                <label for="nom_atelier">Nom de l'atelier *</label>
                <input type="text" id="nom_atelier" name="nom_atelier" value="<?= htmlspecialchars($artisan['nom_atelier']) ?>" required>
            </div>
            
            <div class="form-group">
                <label for="description">Description</label>
                <textarea id="description" name="description" rows="5"><?= htmlspecialchars($artisan['description']) ?></textarea>
            </div>
            
            <div class="form-group">
                <label for="specialite">Spécialité</label>
                <input type="text" id="specialite" name="specialite" value="<?= htmlspecialchars($artisan['specialite']) ?>">
            </div>
            
            <div class="form-group">
                <label for="localisation">Localisation (ville/région)</label>
                <input type="text" id="localisation" name="localisation" value="<?= htmlspecialchars($artisan['localisation']) ?>">
            </div>
            
            <div class="form-group">
                <label for="photos_atelier">Photos de l'atelier</label>
                <input type="file" id="photos_atelier" name="photos_atelier[]" multiple 
                       accept="image/jpeg,image/png,image/webp,image/gif">
                <small>Vous pouvez sélectionner plusieurs photos. Formats acceptés: JPG, PNG, WEBP, GIF. Taille max par fichier: 5MB</small>
                
                <?php 
                $atelierPhotos = json_decode($artisan['photos_atelier'] ?? '[]', true) ?: [];
                if (!empty($atelierPhotos)): ?>
                    <div class="photos-gallery">
                        <h4>Photos actuelles</h4>
                        <div class="photos-grid">
                            <?php foreach ($atelierPhotos as $index => $photo): ?>
                                <div class="photo-item" id="photo-<?= $index ?>">
                                    <img src="/images/atelier/thumb_<?= htmlspecialchars($photo['filename']) ?>" 
                                         alt="Photo de l'atelier">
                                    <div class="photo-actions">
                                        <a href="/images/atelier/<?= htmlspecialchars($photo['filename']) ?>" 
                                           target="_blank" class="btn-small">Voir</a>
                                        <button type="button" class="btn-small danger delete-photo" 
                                                data-index="<?= $index ?>">Supprimer</button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            
            <button type="submit" class="btn">Enregistrer les modifications</button>
        </form>
        
        <div class="profile-actions">
            <a href="reseaux-sociaux.php" class="btn">Gérer les réseaux sociaux</a>
            <a href="/public/compte.php?section=password" class="btn">Changer mon mot de passe</a>
        </div>
    </div>

    <script>
        // Photo deletion management
        document.addEventListener('DOMContentLoaded', function() {
            const deletedPhotos = [];
            const deletedPhotosInput = document.getElementById('deleted-photos');
            
            document.querySelectorAll('.delete-photo').forEach(button => {
                button.addEventListener('click', function() {
                    const index = this.getAttribute('data-index');
                    const photoItem = document.getElementById(`photo-${index}`);
                    
                    if (photoItem && confirm('Êtes-vous sûr de vouloir supprimer cette photo ?')) {
                        // Add to deleted photos array
                        if (!deletedPhotos.includes(index)) {
                            deletedPhotos.push(index);
                            deletedPhotosInput.value = JSON.stringify(deletedPhotos);
                        }
                        
                        // Hide the photo visually
                        photoItem.style.opacity = '0.5';
                        photoItem.style.pointerEvents = 'none';
                        this.textContent = 'Supprimé';
                        this.classList.remove('danger');
                        this.disabled = true;
                    }
                });
            });
            
            // Form submission confirmation
            const form = document.getElementById('profile-form');
            form.addEventListener('submit', function(e) {
                if (deletedPhotos.length > 0) {
                    if (!confirm('Vous avez marqué des photos pour suppression. Continuer la mise à jour ?')) {
                        e.preventDefault();
                    }
                }
            });
            
            // File input validation
            const avatarInput = document.getElementById('avatar');
            const photosInput = document.getElementById('photos_atelier');
            
            if (avatarInput) {
                avatarInput.addEventListener('change', function() {
                    const file = this.files[0];
                    if (file) {
                        const validTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
                        if (!validTypes.includes(file.type)) {
                            alert('Format de fichier non supporté. Veuillez choisir une image JPG, PNG, WEBP ou GIF.');
                            this.value = '';
                        }
                        
                        if (file.size > 5 * 1024 * 1024) { // 5MB
                            alert('La taille du fichier ne doit pas dépasser 5MB.');
                            this.value = '';
                        }
                    }
                });
            }
            
            if (photosInput) {
                photosInput.addEventListener('change', function() {
                    const files = this.files;
                    if (files.length > 0) {
                        const validTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
                        
                        for (let i = 0; i < files.length; i++) {
                            const file = files[i];
                            
                            if (!validTypes.includes(file.type)) {
                                alert(`Le fichier "${file.name}" n'est pas un format supporté. Seules les images JPG, PNG, WEBP ou GIF sont acceptées.`);
                                this.value = '';
                                break;
                            }
                            
                            if (file.size > 5 * 1024 * 1024) { // 5MB
                                alert(`Le fichier "${file.name}" est trop volumineux. La taille maximale est de 5MB.`);
                                this.value = '';
                                break;
                            }
                        }
                    }
                });
            }
        });
    </script>

    <?php require_once '../../includes/footer.php'; ?>
</body>
</html>