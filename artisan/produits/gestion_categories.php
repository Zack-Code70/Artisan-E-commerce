<?php
require_once '../../includes/functions.php';
requireArtisan();

$action = $_GET['action'] ?? 'list';
$id = $_GET['id'] ?? null;
$userId = $_SESSION['user_id'];

// Configuration for file uploads
$uploadDir = __DIR__ . '/../../images/categories/';
$allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$maxSize = 2 * 1024 * 1024; // 2MB

// Create upload directory if it doesn't exist
if (!file_exists($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// Function to get category image path
function getCategoryImagePath($slug) {
    $imageDir = '/images/categories/';
    $possibleExtensions = ['.jpg', '.jpeg', '.png', '.gif', '.webp'];
    
    foreach ($possibleExtensions as $ext) {
        $imagePath = $imageDir . $slug . $ext;
        if (file_exists(__DIR__ . '/../..' . $imagePath)) {
            return $imagePath;
        }
    }
    
    return null;
}

// Function to delete category image
function deleteCategoryImage($slug) {
    $imageDir = __DIR__ . '/../../images/categories/';
    $possibleExtensions = ['.jpg', '.jpeg', '.png', '.gif', '.webp'];
    
    foreach ($possibleExtensions as $ext) {
        $imagePath = $imageDir . $slug . $ext;
        if (file_exists($imagePath)) {
            unlink($imagePath);
            return true;
        }
    }
    
    return false;
}

// Process forms
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'])) {
        die("Erreur CSRF token invalide");
    }

    if ($action === 'add') {
        $slug = createSlug($_POST['nom']);
        
        // Handle file upload
        if (!empty($_FILES['image']['name'])) {
            $uploadResult = uploadImage($_FILES['image'], 'categories');
            
            if (!$uploadResult['success']) {
                $_SESSION['error'] = $uploadResult['error'];
                header("Location: gestion_categories.php?action=add");
                exit;
            }
            
            $imageFilename = $uploadResult['filename'];
        } else {
            $imageFilename = null;
        }

        try {
            $db->beginTransaction();
            
            $stmt = $db->prepare("INSERT INTO categories (nom, description, slug, image) VALUES (?, ?, ?, ?)");
            $stmt->execute([
                sanitize($_POST['nom']),
                sanitize($_POST['description']),
                $slug,
                $imageFilename
            ]);
            
            $db->commit();
            $_SESSION['success'] = "Catégorie ajoutée avec succès";
            header("Location: gestion_categories.php");
            exit;
        } catch (PDOException $e) {
            $db->rollBack();
            $_SESSION['error'] = "Erreur lors de l'ajout de la catégorie: " . $e->getMessage();
            header("Location: gestion_categories.php?action=add");
            exit;
        }
    } elseif ($action === 'edit' && $id) {
        // Get current category data
        $currentCategory = $db->query("SELECT * FROM categories WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
        $oldSlug = $currentCategory['slug'];
        
        $slug = createSlug($_POST['nom']);
        
        try {
            $db->beginTransaction();
            
            // Handle file upload
            $imageFilename = $currentCategory['image'];
            
            if (!empty($_FILES['image']['name'])) {
                $uploadResult = uploadImage($_FILES['image'], 'categories');
                
                if (!$uploadResult['success']) {
                    $_SESSION['error'] = $uploadResult['error'];
                    header("Location: gestion_categories.php?action=edit&id=$id");
                    exit;
                }
                
                // Delete old image if it exists
                if (!empty($currentCategory['image'])) {
                    @unlink($uploadDir . $currentCategory['image']);
                }
                
                $imageFilename = $uploadResult['filename'];
            } elseif (isset($_POST['remove_image']) && $_POST['remove_image'] == 1) {
                // Remove image if checkbox is checked
                if (!empty($currentCategory['image'])) {
                    @unlink($uploadDir . $currentCategory['image']);
                    $imageFilename = null;
                }
            } elseif ($oldSlug !== $slug && !empty($currentCategory['image'])) {
                // If slug changed but no new image uploaded, rename existing image
                $extension = pathinfo($currentCategory['image'], PATHINFO_EXTENSION);
                $newFilename = $slug . '.' . $extension;
                rename($uploadDir . $currentCategory['image'], $uploadDir . $newFilename);
                $imageFilename = $newFilename;
            }

            $stmt = $db->prepare("UPDATE categories SET nom=?, description=?, slug=?, image=? WHERE id=?");
            $stmt->execute([
                sanitize($_POST['nom']),
                sanitize($_POST['description']),
                $slug,
                $imageFilename,
                $id
            ]);
            
            $db->commit();
            $_SESSION['success'] = "Catégorie mise à jour avec succès";
            header("Location: gestion_categories.php");
            exit;
        } catch (PDOException $e) {
            $db->rollBack();
            $_SESSION['error'] = "Erreur lors de la mise à jour de la catégorie: " . $e->getMessage();
            header("Location: gestion_categories.php?action=edit&id=$id");
            exit;
        }
    }
}

// Delete category
if ($action === 'delete' && $id) {
    if (!verifyCsrfToken($_GET['csrf_token'])) {
        die("Erreur CSRF token invalide");
    }
    
    // Check if category is used in products table
    $used = $db->query("SELECT COUNT(*) FROM produits WHERE categorie_id = $id AND artisan_id = $userId")->fetchColumn();
    
    if ($used > 0) {
        $_SESSION['error'] = "Cette catégorie ne peut pas être supprimée car elle est utilisée par vos produits";
    } else {
        try {
            $db->beginTransaction();
            
            // Get category to delete image
            $category = $db->query("SELECT * FROM categories WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
            
            if ($category && !empty($category['image'])) {
                @unlink($uploadDir . $category['image']);
            }
            
            $stmt = $db->prepare("DELETE FROM categories WHERE id = ?");
            $stmt->execute([$id]);
            
            $db->commit();
            $_SESSION['success'] = "Catégorie supprimée avec succès";
        } catch (PDOException $e) {
            $db->rollBack();
            $_SESSION['error'] = "Erreur lors de la suppression: " . $e->getMessage();
        }
    }
    
    header("Location: gestion_categories.php");
    exit;
}

// Get categories with product counts for this artisan
$categories = $db->query("
    SELECT c.*, COUNT(p.id) as product_count 
    FROM categories c 
    LEFT JOIN produits p ON c.id = p.categorie_id AND p.artisan_id = $userId
    GROUP BY c.id 
    ORDER BY c.nom
")->fetchAll(PDO::FETCH_ASSOC);

// Get specific category for editing
$category = null;
if ($action === 'edit' && $id) {
    $category = $db->query("SELECT * FROM categories WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
}

// Display success/error messages from session
$success = $_SESSION['success'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['success'], $_SESSION['error']);

require_once '../../includes/header.php';
?>


<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des Catégories</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #4a6fa5;
            --secondary-color: #166088;
            --success-color: #28a745;
            --danger-color: #dc3545;
            --warning-color: #ffc107;
            --light-color: #f8f9fa;
            --dark-color: #343a40;
            --border-radius: 4px;
            --box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            --transition: all 0.3s ease;
        }
        
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            line-height: 1.6;
            color: #333;
            background-color: #f5f5f5;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }
        
        h1, h2, h3 {
            color: var(--secondary-color);
            margin-bottom: 20px;
        }
        
        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: var(--border-radius);
            position: relative;
        }
        
        .alert.success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert.danger {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .alert ul {
            margin-bottom: 0;
            padding-left: 20px;
        }
        
        .btn {
            display: inline-block;
            padding: 10px 20px;
            background-color: var(--primary-color);
            color: white;
            text-decoration: none;
            border-radius: var(--border-radius);
            border: none;
            cursor: pointer;
            transition: var(--transition);
            font-size: 16px;
        }
        
        .btn:hover {
            background-color: var(--secondary-color);
            transform: translateY(-2px);
            box-shadow: var(--box-shadow);
        }
        
        .btn-secondary {
            background-color: #6c757d;
        }
        
        .btn-secondary:hover {
            background-color: #5a6268;
        }
        
        .btn-danger {
            background-color: var(--danger-color);
        }
        
        .btn-danger:hover {
            background-color: #c82333;
        }
        
        .btn-small {
            padding: 5px 10px;
            font-size: 14px;
        }
        
        .toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            flex-wrap: wrap;
            gap: 15px;
        }
        
        .stats {
            display: flex;
            gap: 20px;
        }
        
        .stat-item {
            display: flex;
            align-items: center;
            gap: 5px;
            font-size: 14px;
            color: #555;
        }
        
        .table-responsive {
            overflow-x: auto;
        }
        
        .categories-table {
            width: 100%;
            border-collapse: collapse;
            background-color: white;
            box-shadow: var(--box-shadow);
            border-radius: var(--border-radius);
        }
        
        .categories-table th, 
        .categories-table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        
        .categories-table th {
            background-color: var(--primary-color);
            color: white;
            font-weight: 600;
        }
        
        .categories-table tr:hover {
            background-color: rgba(0, 0, 0, 0.02);
        }
        
        .image-col {
            width: 80px;
        }
        
        .products-col {
            width: 100px;
            text-align: center;
        }
        
        .actions-col {
            width: 120px;
        }
        
        .category-image {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 3px;
        }
        
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            background-color: white;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
        }
        
        .empty-state i {
            color: var(--primary-color);
            margin-bottom: 15px;
        }
        
        .empty-state p {
            color: #666;
            margin-bottom: 20px;
        }
        
        /* Form styles */
        .form-group {
            margin-bottom: 20px;
        }
        
        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
        }
        
        input[type="text"],
        input[type="file"],
        select,
        textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: var(--border-radius);
            font-size: 16px;
            transition: var(--transition);
        }
        
        input[type="text"]:focus,
        select:focus,
        textarea:focus {
            border-color: var(--primary-color);
            outline: none;
            box-shadow: 0 0 0 3px rgba(74, 111, 165, 0.2);
        }
        
        textarea {
            min-height: 150px;
            resize: vertical;
        }
        
        small {
            display: block;
            margin-top: 5px;
            color: #666;
            font-size: 13px;
        }
        
        .current-image {
            margin-top: 10px;
        }
        
        .current-image img {
            max-width: 150px;
            height: auto;
            border-radius: var(--border-radius);
            border: 1px solid #ddd;
        }
        
        .image-preview-container {
            margin-top: 15px;
        }
        
        .image-preview {
            max-width: 200px;
            max-height: 200px;
            border-radius: var(--border-radius);
            border: 1px solid #ddd;
            display: none;
        }
        
        .form-actions {
            display: flex;
            gap: 10px;
            margin-top: 30px;
        }
        
        /* Responsive styles */
        @media (max-width: 768px) {
            .categories-table {
                font-size: 14px;
            }
            
            .categories-table th, 
            .categories-table td {
                padding: 8px 10px;
            }
            
            .toolbar {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .stats {
                width: 100%;
                justify-content: space-between;
            }
            
            .categories-table td::before {
                content: attr(data-label);
                font-weight: bold;
                display: inline-block;
                width: 120px;
                color: var(--primary-color);
            }
            
            .categories-table td {
                display: flex;
                align-items: center;
            }
            
            .categories-table tr {
                display: block;
                margin-bottom: 15px;
                border: 1px solid #ddd;
                border-radius: var(--border-radius);
            }
            
            .categories-table thead {
                display: none;
            }
        }
        
        @media (max-width: 576px) {
            .container {
                padding: 15px;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .form-actions .btn {
                width: 100%;
            }
        }
        
        /* Animations */
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        .fade-in {
            animation: fadeIn 0.3s ease-out;
        }
        
        @keyframes fadeOut {
            from { opacity: 1; }
            to { opacity: 0; }
        }
        
        .fade-out {
            animation: fadeOut 0.5s ease-out;
        }
        
        /* Loading spinner */
        .spinner {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255,255,255,0.3);
            border-radius: 50%;
            border-top-color: #fff;
            animation: spin 1s ease-in-out infinite;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Gestion des Catégories</h1>
        
        <?php if ($success): ?>
            <div class="alert success fade-in">
                <i class="fas fa-check-circle"></i> <?= $success ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert danger fade-in">
                <i class="fas fa-exclamation-circle"></i> <?= $error ?>
            </div>
        <?php endif; ?>
        
        <?php if ($action === 'list'): ?>
            <div class="toolbar">
                <a href="gestion_categories.php?action=add" class="btn">
                    <i class="fas fa-plus"></i> Ajouter une catégorie
                </a>
                <div class="stats">
                    <span class="stat-item">
                        <i class="fas fa-tags"></i> <?= count($categories) ?> catégorie(s)
                    </span>
                    <span class="stat-item">
                        <i class="fas fa-box-open"></i> <?= array_sum(array_column($categories, 'product_count')) ?> produit(s) au total
                    </span>
                </div>
            </div>
            
            <?php if (!empty($categories)): ?>
                <div class="table-responsive">
                    <table class="categories-table">
                        <thead>
                            <tr>
                                <th class="image-col">Image</th>
                                <th>Nom</th>
                                <th class="products-col">Produits</th>
                                <th class="actions-col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($categories as $cat): ?>
                                <tr class="fade-in">
                                    <td class="image-col" data-label="Image">
                                        <?php if ($cat['image']): ?>
                                            <img src="/images/categories/<?= htmlspecialchars($cat['image']) ?>" 
                                                 alt="<?= htmlspecialchars($cat['nom']) ?>" 
                                                 class="category-image">
                                        <?php else: ?>
                                            <div style="width:60px;height:60px;background:#eee;display:flex;align-items:center;justify-content:center;border-radius:3px;">
                                                <i class="fas fa-image" style="color:#999;"></i>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Nom">
                                        <strong><?= htmlspecialchars($cat['nom']) ?></strong>
                                        <?php if ($cat['description']): ?>
                                            <p style="color:#666;margin-top:5px;font-size:14px;">
                                                <?= htmlspecialchars(substr($cat['description'], 0, 50)) ?>
                                                <?= strlen($cat['description']) > 50 ? '...' : '' ?>
                                            </p>
                                        <?php endif; ?>
                                    </td>
                                    <td class="products-col" data-label="Produits">
                                        <span style="display:inline-block;width:30px;height:30px;line-height:30px;background:<?= $cat['product_count'] > 0 ? '#d4edda' : '#f8d7da' ?>;color:<?= $cat['product_count'] > 0 ? '#155724' : '#721c24' ?>;border-radius:50%;">
                                            <?= $cat['product_count'] ?>
                                        </span>
                                    </td>
                                    <td class="actions-col" data-label="Actions">
                                        <div style="display:flex;gap:5px;">
                                            <a href="gestion_categories.php?action=edit&id=<?= $cat['id'] ?>" class="btn btn-small" title="Éditer">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <a href="gestion_categories.php?action=delete&id=<?= $cat['id'] ?>&csrf_token=<?= generateCsrfToken() ?>" 
                                               class="btn btn-small danger" 
                                               title="Supprimer"
                                               onclick="return confirm('Êtes-vous sûr de vouloir supprimer cette catégorie?')">
                                                <i class="fas fa-trash-alt"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-tags fa-4x"></i>
                    <h3>Aucune catégorie enregistrée</h3>
                    <p>Commencez par ajouter votre première catégorie</p>
                    <a href="gestion_categories.php?action=add" class="btn">
                        <i class="fas fa-plus"></i> Ajouter une catégorie
                    </a>
                </div>
            <?php endif; ?>
            
        <?php elseif ($action === 'add' || $action === 'edit'): ?>
            <div class="toolbar">
                <h2><?= $action === 'add' ? 'Ajouter une catégorie' : 'Modifier la catégorie' ?></h2>
                <a href="gestion_categories.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Retour
                </a>
            </div>
            
            <form method="post" enctype="multipart/form-data" id="categoryForm">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                
                <div class="form-group">
                    <label for="nom">Nom *</label>
                    <input type="text" id="nom" name="nom" 
                           value="<?= htmlspecialchars($category['nom'] ?? '') ?>" required>
                </div>
                
                <div class="form-group">
                    <label for="description">Description</label>
                    <textarea id="description" name="description" rows="5"><?= 
                        htmlspecialchars($category['description'] ?? '') 
                    ?></textarea>
                </div>
                
                <div class="form-group">
                    <label for="image">Image</label>
                    <input type="file" id="image" name="image" accept="image/*">
                    <small>Formats acceptés: JPG, PNG, WEBP, GIF. Taille max: 2MB</small>
                    
                    <?php if ($action === 'edit' && !empty($category['image'])): ?>
                        <div class="current-image">
                            <p>Image actuelle:</p>
                            <img src="/images/categories/<?= htmlspecialchars($category['image']) ?>" 
                                 alt="Image actuelle" 
                                 width="150">
                            <div style="margin-top:10px;">
                                <label>
                                    <input type="checkbox" name="remove_image" value="1">
                                    Supprimer cette image
                                </label>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <div class="image-preview-container">
                        <img id="imagePreview" class="image-preview" alt="Aperçu de l'image">
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" class="btn" id="submitBtn">
                        <?= $action === 'add' ? 'Ajouter' : 'Mettre à jour' ?>
                    </button>
                    <a href="gestion_categories.php" class="btn btn-secondary">Annuler</a>
                </div>
            </form>
            
            <script>
                // Auto-hide alerts after 5 seconds
                setTimeout(() => {
                    const alerts = document.querySelectorAll('.alert');
                    alerts.forEach(alert => {
                        alert.classList.add('fade-out');
                        setTimeout(() => alert.remove(), 500);
                    });
                }, 5000);
                
                // Image preview
                const imageInput = document.getElementById('image');
                const imagePreview = document.getElementById('imagePreview');
                
                if (imageInput && imagePreview) {
                    imageInput.addEventListener('change', function(e) {
                        const file = e.target.files[0];
                        if (file) {
                            const reader = new FileReader();
                            reader.onload = function(e) {
                                imagePreview.src = e.target.result;
                                imagePreview.style.display = 'block';
                            };
                            reader.readAsDataURL(file);
                        } else {
                            imagePreview.style.display = 'none';
                        }
                    });
                }
                
                // Form submission handling
                const form = document.getElementById('categoryForm');
                if (form) {
                    form.addEventListener('submit', function() {
                        const submitBtn = document.getElementById('submitBtn');
                        if (submitBtn) {
                            submitBtn.disabled = true;
                            submitBtn.innerHTML = '<span class="spinner"></span> En cours...';
                        }
                    });
                }
                
                // Auto-generate slug from name
                const nameInput = document.getElementById('nom');
                if (nameInput) {
                    nameInput.addEventListener('input', function() {
                        // You could add a slug preview here if needed
                    });
                }
            </script>
        <?php endif; ?>
    </div>
    
    <?php require_once '../../includes/footer.php'; ?>
</body>
</html>