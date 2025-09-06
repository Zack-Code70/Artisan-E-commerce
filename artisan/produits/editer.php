<?php
require_once '../../includes/db.php';
require_once '../../includes/functions.php';
require_once '../../includes/auth.php';

if (!isArtisan()) {
    header('Location: /public/login.php');
    exit;
}

$userId = $_SESSION['user_id'];
$productId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Vérifier que le produit appartient à l'artisan
$stmt = $db->prepare("SELECT * FROM produits WHERE id = ? AND artisan_id = ?");
$stmt->execute([$productId, $userId]);
$product = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$product) {
    header('Location: index.php');
    exit;
}

// Récupérer les catégories et les images supplémentaires
$categories = $db->query("SELECT * FROM categories ORDER BY nom")->fetchAll(PDO::FETCH_ASSOC);
$images = $db->prepare("SELECT * FROM produit_images WHERE produit_id = ?");
$images->execute([$productId]);
$additionalImages = $images->fetchAll(PDO::FETCH_ASSOC);

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $errors = [];
    
    // Validation des données
    $nom = sanitize($_POST['nom'] ?? '');
    $description = sanitize($_POST['description'] ?? '');
    $prix = floatval($_POST['prix'] ?? 0);
    $stock = intval($_POST['stock'] ?? 0);
    $categorie_id = intval($_POST['categorie_id'] ?? 0);
    
    if (empty($nom)) $errors[] = "Le nom du produit est obligatoire";
    if (empty($description)) $errors[] = "La description est obligatoire";
    if ($prix <= 0) $errors[] = "Le prix doit être supérieur à 0";
    if ($stock < 0) $errors[] = "Le stock ne peut pas être négatif";
    if ($categorie_id <= 0) $errors[] = "Veuillez sélectionner une catégorie";
    
    // Gestion de l'image principale
    $imagePrincipale = $product['image_principale'];
    if (isset($_FILES['image_principale']) && $_FILES['image_principale']['error'] === UPLOAD_ERR_OK) {
        $uploadResult = uploadImage($_FILES['image_principale'], 'products');
        if ($uploadResult['success']) {
            // Supprimer l'ancienne image si elle existe
            if (!empty($product['image_principale']) && file_exists("../../images/products/" . $product['image_principale'])) {
                @unlink("../../images/products/" . $product['image_principale']);
            }
            $imagePrincipale = $uploadResult['filename'];
        } else {
            $errors[] = $uploadResult['error'];
        }
    }
    
    // Gestion des images supplémentaires
    $deletedImages = $_POST['deleted_images'] ?? [];
    $uploadErrors = [];
    
    try {
        $db->beginTransaction();
        
        // Suppression des images marquées pour suppression
        if (!empty($deletedImages)) {
            foreach ($deletedImages as $imageId) {
                $imageId = (int)$imageId;
                $stmt = $db->prepare("SELECT image_path FROM produit_images WHERE id = ? AND produit_id = ?");
                $stmt->execute([$imageId, $productId]);
                if ($image = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    if (file_exists("../../images/products/" . $image['image_path'])) {
                        @unlink("../../images/products/" . $image['image_path']);
                    }
                    $db->prepare("DELETE FROM produit_images WHERE id = ?")->execute([$imageId]);
                }
            }
        }
        
        // Ajout de nouvelles images
        if (!empty($_FILES['additional_images']['name'][0])) {
            foreach ($_FILES['additional_images']['tmp_name'] as $key => $tmpName) {
                if ($_FILES['additional_images']['error'][$key] === UPLOAD_ERR_OK) {
                    $uploadResult = uploadImage([
                        'name' => $_FILES['additional_images']['name'][$key],
                        'type' => $_FILES['additional_images']['type'][$key],
                        'tmp_name' => $tmpName,
                        'error' => $_FILES['additional_images']['error'][$key],
                        'size' => $_FILES['additional_images']['size'][$key]
                    ], 'products');
                    
                    if ($uploadResult['success']) {
                        $stmt = $db->prepare("INSERT INTO produit_images (produit_id, image_path) VALUES (?, ?)");
                        $stmt->execute([$productId, $uploadResult['filename']]);
                    } else {
                        $uploadErrors[] = $uploadResult['error'];
                    }
                }
            }
            
            if (!empty($uploadErrors)) {
                throw new Exception(implode("\n", $uploadErrors));
            }
        }
        
        // Si pas d'erreurs, mise à jour en base
        if (empty($errors)) {
            $slug = createSlug($nom);
            
            $stmt = $db->prepare("
                UPDATE produits 
                SET nom = ?, description = ?, prix = ?, stock = ?, categorie_id = ?, 
                    image_principale = ?, slug = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ");
            $stmt->execute([
                $nom, $description, $prix, $stock, $categorie_id, 
                $imagePrincipale, $slug, $productId
            ]);
            
            $db->commit();
            $_SESSION['success'] = "Produit mis à jour avec succès";
            header('Location: index.php');
            exit;
        } else {
            $db->rollBack();
        }
    } catch (Exception $e) {
        $db->rollBack();
        $errors[] = "Erreur lors de la mise à jour du produit: " . $e->getMessage();
        
        // Nettoyage des images uploadées en cas d'erreur
        if (isset($uploadResult)) {
            @unlink($uploadResult['filepath'] ?? '');
        }
    }
}

require_once '../../includes/header.php';
?>

<div class="container">
    <h1>Éditer le produit</h1>
    
    <?php if (!empty($errors)): ?>
        <div class="alert danger">
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
    
    <form method="post" enctype="multipart/form-data">
        <div class="form-group">
            <label for="nom">Nom du produit *</label>
            <input type="text" id="nom" name="nom" value="<?= htmlspecialchars($product['nom']) ?>" required>
        </div>
        
        <div class="form-group">
            <label for="description">Description *</label>
            <textarea id="description" name="description" rows="5" required><?= htmlspecialchars($product['description']) ?></textarea>
        </div>
        
        <div class="form-row">
            <div class="form-group">
                <label for="prix">Prix (€) *</label>
                <input type="number" id="prix" name="prix" step="0.01" min="0" value="<?= htmlspecialchars($product['prix']) ?>" required>
            </div>
            
            <div class="form-group">
                <label for="stock">Quantité en stock *</label>
                <input type="number" id="stock" name="stock" min="0" value="<?= htmlspecialchars($product['stock']) ?>" required>
            </div>
            
            <div class="form-group">
                <label for="categorie_id">Catégorie *</label>
                <select id="categorie_id" name="categorie_id" required>
                    <option value="">Sélectionnez une catégorie</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= $category['id'] ?>" <?= $category['id'] == $product['categorie_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($category['nom']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        
        <div class="form-group">
            <label for="image_principale">Image principale</label>
            <input type="file" id="image_principale" name="image_principale" accept="image/*">
            <small>Formats acceptés: JPG, PNG, WEBP, GIF, SVG. Taille max: 5MB</small>
            <?php if (!empty($product['image_principale'])): ?>
                <div class="current-image">
                    <img src="/images/products/<?= htmlspecialchars($product['image_principale']) ?>" alt="Image actuelle" width="150">
                </div>
            <?php endif; ?>
        </div>
        
        <div class="form-group">
            <label>Images supplémentaires</label>
            <?php if (!empty($additionalImages)): ?>
                <div class="additional-images">
                    <?php foreach ($additionalImages as $image): ?>
                        <div class="image-item">
                            <img src="/images/products/<?= htmlspecialchars($image['image_path']) ?>" width="100" class="thumbnail">
                            <label class="delete-checkbox">
                                <input type="checkbox" name="deleted_images[]" value="<?= $image['id'] ?>">
                                Supprimer
                            </label>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p>Aucune image supplémentaire</p>
            <?php endif; ?>
            
            <label for="additional_images">Ajouter des images</label>
            <input type="file" id="additional_images" name="additional_images[]" accept="image/*" multiple>
            <small>Formats acceptés: JPG, PNG, WEBP, GIF, SVG. Taille max: 5MB par fichier</small>
        </div>
        
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Mettre à jour</button>
            <a href="index.php" class="btn btn-secondary">Annuler</a>
        </div>
    </form>
</div>

<?php require_once '../../includes/footer.php'; ?>