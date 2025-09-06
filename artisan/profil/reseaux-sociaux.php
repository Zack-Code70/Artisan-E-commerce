<?php
require_once '../../includes/db.php';
require_once '../../includes/functions.php';
//require_once '../../../includes/auth.php';

if (!isArtisan()) {
    header('Location: /public/login.php');
    exit;
}

$userId = $_SESSION['user_id'];

// Récupérer les infos de l'artisan
$stmt = $db->prepare("
    SELECT social_facebook, social_instagram
    FROM artisans WHERE user_id = ?
");
$stmt->execute([$userId]);
$social = $stmt->fetch(PDO::FETCH_ASSOC);

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $errors = [];
    
    // Récupération des données
    $facebook = sanitize($_POST['social_facebook'] ?? '');
    $instagram = sanitize($_POST['social_instagram'] ?? '');
    
    // Validation des URLs
    $socialUrls = [
        'facebook' => $facebook,
        'instagram' => $instagram
    ];

    foreach ($socialUrls as $network => $url) {
        if (!empty($url)) {
            if (!filter_var($url, FILTER_VALIDATE_URL)) {
                $errors[] = "L'URL pour " . ucfirst($network) . " n'est pas valide";
            }
        }
    }
    
    // Si pas d'erreurs, mise à jour en base
    if (empty($errors)) {
        try {
            $stmt = $db->prepare("
                UPDATE artisans 
                SET social_facebook = ?, social_instagram = ?
                WHERE user_id = ?
            ");
            $stmt->execute([
                $facebook, $instagram,
                $userId
            ]);
            
            $_SESSION['success'] = "Réseaux sociaux mis à jour avec succès";
            header("Location: reseaux-sociaux.php");
            exit;
        } catch (PDOException $e) {
            $errors[] = "Erreur lors de la mise à jour: " . $e->getMessage();
        }
    }
}

require_once '../../includes/header.php';
?>

<div class="container">
    <h1>Gérer les réseaux sociaux</h1>
    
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
    
    <form method="post" enctype="multipart/form-data">
        <div class="social-grid">
            <!-- Facebook -->
            <div class="social-card">
                <div class="social-header">
                    <i class="fab fa-facebook"></i>
                    <h3>Facebook</h3>
                </div>
                <div class="form-group">
                    <input type="url" name="social_facebook" placeholder="https://facebook.com/votre-page" 
                           value="<?= htmlspecialchars($social['social_facebook'] ?? '') ?>">
                </div>
            </div>
            
            <!-- Instagram -->
            <div class="social-card">
                <div class="social-header">
                    <i class="fab fa-instagram"></i>
                    <h3>Instagram</h3>
                </div>
                <div class="form-group">
                    <input type="url" name="social_instagram" placeholder="https://instagram.com/votre-compte" 
                           value="<?= htmlspecialchars($social['social_instagram'] ?? '') ?>">
                </div>
            </div>
        </div>
        
        <div class="form-actions">
            <button type="submit" class="btn">Enregistrer</button>
            <a href="profil.php" class="btn">Retour au profil</a>
        </div>
    </form>
</div>

<style>
.social-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.social-card {
    border: 1px solid #ddd;
    border-radius: 8px;
    padding: 15px;
    background: #fff;
}

.social-header {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 15px;
}

.social-header i {
    font-size: 24px;
    color: #555;
}
</style>

<?php require_once '../../includes/footer.php'; ?>