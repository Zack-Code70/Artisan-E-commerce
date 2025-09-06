<?php
require_once '../../includes/db.php';
require_once '../../includes/functions.php';
//require_once '../../../includes/auth.php';

if (!isArtisan()) {
    header('Location: /public/login.php');
    exit;
}

$userId = $_SESSION['user_id'];

// Récupérer les catégories
$categories = $db->query("SELECT * FROM categories ORDER BY nom")->fetchAll(PDO::FETCH_ASSOC);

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
    $imagePrincipale = '';
    if (isset($_FILES['image_principale']) && $_FILES['image_principale']['error'] === UPLOAD_ERR_OK) {
        $uploadResult = uploadImage($_FILES['image_principale'], 'products');
        if ($uploadResult['success']) {
            $imagePrincipale = $uploadResult['filename'];
        } else {
            $errors[] = $uploadResult['error'];
        }
    } else {
        $errors[] = "L'image principale est obligatoire";
    }
    
    // Si pas d'erreurs, insertion en base
    if (empty($errors)) {
        $slug = createSlug($nom);
        
        try {
            $db->beginTransaction();
            
            // Insertion du produit principal
            $stmt = $db->prepare("
                INSERT INTO produits (artisan_id, categorie_id, nom, description, prix, stock, image_principale, slug)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $userId,
                $categorie_id,
                $nom,
                $description,
                $prix,
                $stock,
                $imagePrincipale,
                $slug
            ]);
            
            $productId = $db->lastInsertId();
            
            // Gestion des images supplémentaires
            if (!empty($_FILES['additional_images']['name'][0])) {
                $uploadError = false;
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
                            $db->rollBack();
                            $errors[] = "Erreur avec une image supplémentaire: " . $uploadResult['error'];
                            $uploadError = true;
                            break;
                        }
                    }
                }
                
                if ($uploadError) {
                    throw new Exception("Error uploading additional images");
                }
            }
            
            $db->commit();
            $_SESSION['success'] = "Produit ajouté avec succès";
            header('Location: index.php');
            exit;
        } catch (PDOException $e) {
            $db->rollBack();
            $errors[] = "Erreur lors de l'ajout du produit: " . $e->getMessage();
            
            // Nettoyage des images uploadées en cas d'erreur
            if (!empty($imagePrincipale) && file_exists("../../../images/products/$imagePrincipale")) {
                @unlink("../../../images/products/$imagePrincipale");
            }
        } catch (Exception $e) {
            $errors[] = $e->getMessage();
        }
    }
}

require_once '../../includes/header.php';
?>

<div class="container">
    <h1>Ajouter un produit</h1>
    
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
            <input type="text" id="nom" name="nom" value="<?= htmlspecialchars($_POST['nom'] ?? '') ?>" required>
        </div>
        
        <div class="form-group">
            <label for="description">Description *</label>
            <textarea id="description" name="description" rows="5" required><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>
        </div>
        
        <div class="form-row">
            <div class="form-group">
                <label for="prix">Prix (€) *</label>
                <input type="number" id="prix" name="prix" step="0.01" min="0" 
                       value="<?= htmlspecialchars($_POST['prix'] ?? '') ?>" required>
            </div>
            
            <div class="form-group">
                <label for="stock">Quantité en stock *</label>
                <input type="number" id="stock" name="stock" min="0" 
                       value="<?= htmlspecialchars($_POST['stock'] ?? '') ?>" required>
            </div>
            
            <div class="form-group">
                <label for="categorie_id">Catégorie *</label>
                <select id="categorie_id" name="categorie_id" required>
                    <option value="">Sélectionnez une catégorie</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= $category['id'] ?>" 
                            <?= ($_POST['categorie_id'] ?? '') == $category['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($category['nom']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        
        <div class="form-group">
            <label for="image_principale">Image principale *</label>
            <input type="file" id="image_principale" name="image_principale" accept="image/*" required>
            <small>Formats acceptés: JPG, PNG, WEBP, GIF, SVG. Taille max: 5MB</small>
        </div>
        
        <div class="form-group">
            <label for="additional_images">Images supplémentaires</label>
            <input type="file" id="additional_images" name="additional_images[]" accept="image/*" multiple>
            <small>Vous pouvez sélectionner plusieurs images (mêmes formats que ci-dessus)</small>
        </div>
        
        <button type="submit" class="btn">Ajouter le produit</button>
        <a href="index.php" class="btn cancel">Annuler</a>
    </form>
</div>

<?php require_once '../../includes/footer.php'; ?>