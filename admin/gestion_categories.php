<?php
// Database connection (already included via functions.php)
require_once __DIR__ . '/../includes/functions.php';
requireAdmin();

$action = $_GET['action'] ?? 'list';
$id = $_GET['id'] ?? null;

// Configuration for file uploads
$uploadDir = __DIR__ . '/../uploads/categories/';
$allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$maxSize = 2 * 1024 * 1024; // 2MB

// Create upload directory if it doesn't exist
if (!file_exists($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// Function to get image path based on slug
function getCategoryImagePath($slug) {
    $imageDir = '/uploads/categories/';
    $possibleExtensions = ['.jpg', '.jpeg', '.png', '.gif', '.webp'];
    
    foreach ($possibleExtensions as $ext) {
        $imagePath = $imageDir . $slug . $ext;
        if (file_exists(__DIR__ . '/..' . $imagePath)) {
            return $imagePath;
        }
    }
    
    return null;
}

// Function to delete category image by slug
function deleteCategoryImage($slug) {
    $imageDir = __DIR__ . '/../uploads/categories/';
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
            $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($fileInfo, $_FILES['image']['tmp_name']);
            finfo_close($fileInfo);

            if (!in_array($mime, $allowedTypes)) {
                $_SESSION['error'] = "Type de fichier non autorisé. Seuls JPEG, PNG, GIF et WEBP sont acceptés.";
                header("Location: gestion_categories.php?action=add");
                exit;
            }

            if ($_FILES['image']['size'] > $maxSize) {
                $_SESSION['error'] = "L'image est trop volumineuse. Taille maximale: 2MB.";
                header("Location: gestion_categories.php?action=add");
                exit;
            }

            $extension = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
            $filename = $slug . '.' . $extension;
            $destination = $uploadDir . $filename;

            if (!move_uploaded_file($_FILES['image']['tmp_name'], $destination)) {
                $_SESSION['error'] = "Erreur lors du téléchargement de l'image.";
                header("Location: gestion_categories.php?action=add");
                exit;
            }
        }

        $stmt = $db->prepare("INSERT INTO categories (nom, description, slug) VALUES (?, ?, ?)");
        $stmt->execute([
            sanitize($_POST['nom']),
            sanitize($_POST['description']),
            $slug
        ]);
        
        $_SESSION['success'] = "Catégorie ajoutée avec succès";
        header("Location: gestion_categories.php");
        exit;
    } elseif ($action === 'edit' && $id) {
        // Get current category data
        $currentCategory = $db->query("SELECT * FROM categories WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
        $oldSlug = $currentCategory['slug'];
        
        $slug = createSlug($_POST['nom']);
        
        // Handle file upload
        if (!empty($_FILES['image']['name'])) {
            $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($fileInfo, $_FILES['image']['tmp_name']);
            finfo_close($fileInfo);

            if (!in_array($mime, $allowedTypes)) {
                $_SESSION['error'] = "Type de fichier non autorisé. Seuls JPEG, PNG, GIF et WEBP sont acceptés.";
                header("Location: gestion_categories.php?action=edit&id=$id");
                exit;
            }

            if ($_FILES['image']['size'] > $maxSize) {
                $_SESSION['error'] = "L'image est trop volumineuse. Taille maximale: 2MB.";
                header("Location: gestion_categories.php?action=edit&id=$id");
                exit;
            }

            // Delete old image if it exists
            deleteCategoryImage($oldSlug);

            $extension = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
            $filename = $slug . '.' . $extension;
            $destination = $uploadDir . $filename;

            if (!move_uploaded_file($_FILES['image']['tmp_name'], $destination)) {
                $_SESSION['error'] = "Erreur lors du téléchargement de l'image.";
                header("Location: gestion_categories.php?action=edit&id=$id");
                exit;
            }
        } elseif ($oldSlug !== $slug) {
            // If slug changed but no new image uploaded, rename existing image
            $imageFound = false;
            $possibleExtensions = ['.jpg', '.jpeg', '.png', '.gif', '.webp'];
            
            foreach ($possibleExtensions as $ext) {
                $oldPath = $uploadDir . $oldSlug . $ext;
                if (file_exists($oldPath)) {
                    $newPath = $uploadDir . $slug . $ext;
                    rename($oldPath, $newPath);
                    $imageFound = true;
                    break;
                }
            }
        }

        // Handle image removal if checkbox is checked
        if (isset($_POST['remove_image']) && $_POST['remove_image'] == 1) {
            deleteCategoryImage($oldSlug);
        }

        $stmt = $db->prepare("UPDATE categories SET nom=?, description=?, slug=? WHERE id=?");
        $stmt->execute([
            sanitize($_POST['nom']),
            sanitize($_POST['description']),
            $slug,
            $id
        ]);
        
        $_SESSION['success'] = "Catégorie mise à jour avec succès";
        header("Location: gestion_categories.php");
        exit;
    }
}

// Delete category
if ($action === 'delete' && $id) {
    if (!verifyCsrfToken($_GET['csrf_token'])) {
        die("Erreur CSRF token invalide");
    }
    
    // Check if category is used in products table
    $used = $db->query("SELECT COUNT(*) FROM produits WHERE categorie_id = $id")->fetchColumn();
    
    if ($used > 0) {
        $_SESSION['error'] = "Cette catégorie ne peut pas être supprimée car elle est utilisée par des produits";
    } else {
        // Get slug to delete associated image
        $slug = $db->query("SELECT slug FROM categories WHERE id = $id")->fetchColumn();
        deleteCategoryImage($slug);
        
        $stmt = $db->prepare("DELETE FROM categories WHERE id = ?");
        $stmt->execute([$id]);
        $_SESSION['success'] = "Catégorie supprimée avec succès";
    }
    
    header("Location: gestion_categories.php");
    exit;
}

// Get categories with their images and product counts
$categories = $db->query("SELECT c.*, COUNT(p.id) as product_count 
                         FROM categories c 
                         LEFT JOIN produits p ON c.id = p.categorie_id 
                         GROUP BY c.id 
                         ORDER BY c.nom")->fetchAll(PDO::FETCH_ASSOC);

// Add image paths to categories
foreach ($categories as &$cat) {
    $cat['image_path'] = getCategoryImagePath($cat['slug']);
}
unset($cat);

// Get specific category for editing
$category = null;
if ($action === 'edit' && $id) {
    $category = $db->query("SELECT * FROM categories WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
    if ($category) {
        $category['image_path'] = getCategoryImagePath($category['slug']);
    }
}

include __DIR__ . '/../includes/header.php';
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
            --primary-color: #4e73df;
            --primary-hover: #3a5bc7;
            --secondary-color: #858796;
            --success-color: #1cc88a;
            --danger-color: #e74a3b;
            --warning-color: #f6c23e;
            --info-color: #36b9cc;
            --light-color: #f8f9fc;
            --dark-color: #5a5c69;
            --border-radius: 0.35rem;
            --box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15);
            --transition: all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1);
        }

        body {
            font-family: 'Nunito', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            color: var(--dark-color);
            background-color: #f8f9fc;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 15px;
        }

        .card {
            border: none;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            margin-bottom: 2rem;
            background: #fff;
            overflow: hidden;
            transition: var(--transition);
        }

        .card:hover {
            box-shadow: 0 0.5rem 2rem rgba(58, 59, 69, 0.2);
        }

        .card-header {
            background-color: #f8f9fc;
            border-bottom: 1px solid #e3e6f0;
            padding: 1.25rem 1.5rem;
            border-radius: var(--border-radius) var(--border-radius) 0 0 !important;
        }

        .card-header h2 {
            font-weight: 700;
            color: var(--dark-color);
            margin: 0;
            font-size: 1.5rem;
        }

        .card-body {
            padding: 1.5rem;
        }

        .table-responsive {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        .table {
            width: 100%;
            margin-bottom: 1rem;
            color: var(--dark-color);
            border-collapse: collapse;
        }

        .table th {
            background-color: #f8f9fc;
            color: var(--dark-color);
            font-weight: 700;
            padding: 1rem;
            vertical-align: middle;
            border-top: 1px solid #e3e6f0;
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 0.5px;
        }

        .table td {
            padding: 1rem;
            vertical-align: middle;
            border-top: 1px solid #e3e6f0;
        }

        .table tr:hover {
            background-color: rgba(0, 0, 0, 0.02);
        }

        .btn {
            border-radius: var(--border-radius);
            padding: 0.5rem 1rem;
            font-size: 0.875rem;
            line-height: 1.5;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            font-weight: 600;
            border: none;
            cursor: pointer;
        }

        .btn i {
            font-size: 0.8rem;
        }

        .btn-sm {
            padding: 0.375rem 0.75rem;
            font-size: 0.75rem;
        }

        .btn-primary {
            background-color: var(--primary-color);
            color: white;
        }

        .btn-primary:hover {
            background-color: var(--primary-hover);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(78, 115, 223, 0.3);
        }

        .btn-secondary {
            background-color: var(--secondary-color);
            color: white;
        }

        .btn-secondary:hover {
            background-color: #727482;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(133, 135, 150, 0.3);
        }

        .btn-warning {
            background-color: var(--warning-color);
            color: #000;
        }

        .btn-warning:hover {
            background-color: #e4b11a;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(246, 194, 62, 0.3);
        }

        .btn-danger {
            background-color: var(--danger-color);
            color: white;
        }

        .btn-danger:hover {
            background-color: #d62c1a;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(231, 74, 59, 0.3);
        }

        .alert {
            border-radius: var(--border-radius);
            padding: 1rem 1.5rem;
            margin-bottom: 1.5rem;
            border: 1px solid transparent;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .alert i {
            font-size: 1.25rem;
        }

        .alert-success {
            background-color: rgba(28, 200, 138, 0.1);
            border-color: rgba(28, 200, 138, 0.2);
            color: var(--success-color);
        }

        .alert-danger {
            background-color: rgba(231, 74, 59, 0.1);
            border-color: rgba(231, 74, 59, 0.2);
            color: var(--danger-color);
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-control {
            display: block;
            width: 100%;
            padding: 0.75rem 1rem;
            font-size: 0.875rem;
            line-height: 1.5;
            color: #6e707e;
            background-color: #fff;
            background-clip: padding-box;
            border: 1px solid #d1d3e2;
            border-radius: var(--border-radius);
            transition: border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out;
        }

        .form-control:focus {
            color: #6e707e;
            background-color: #fff;
            border-color: var(--primary-color);
            outline: 0;
            box-shadow: 0 0 0 0.2rem rgba(78, 115, 223, 0.25);
        }

        textarea.form-control {
            min-height: 120px;
            resize: vertical;
        }

        label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: var(--dark-color);
        }

        .img-thumbnail {
            padding: 0.25rem;
            background-color: #fff;
            border: 1px solid #dddfeb;
            border-radius: var(--border-radius);
            max-width: 100%;
            height: auto;
            transition: var(--transition);
        }

        .img-thumbnail:hover {
            transform: scale(1.03);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }

        .mb-0 {
            margin-bottom: 0 !important;
        }

        .mt-2 {
            margin-top: 0.5rem !important;
        }

        .mt-4 {
            margin-top: 1.5rem !important;
        }

        .text-muted {
            color: #858796 !important;
            font-size: 0.8rem;
        }

        .d-flex {
            display: flex !important;
        }

        .justify-content-between {
            justify-content: space-between !important;
        }

        .align-items-center {
            align-items: center !important;
        }

        .gap-2 {
            gap: 0.5rem !important;
        }

        .file-input-wrapper {
            position: relative;
            overflow: hidden;
            display: inline-block;
            width: 100%;
        }

        .file-input-wrapper input[type="file"] {
            position: absolute;
            font-size: 100px;
            opacity: 0;
            right: 0;
            top: 0;
            cursor: pointer;
            width: 100%;
            height: 100%;
        }

        .custom-file-label {
            display: block;
            padding: 0.75rem 1rem;
            line-height: 1.5;
            color: #6e707e;
            background-color: #fff;
            border: 1px solid #d1d3e2;
            border-radius: var(--border-radius);
            cursor: pointer;
            transition: var(--transition);
            text-overflow: ellipsis;
            white-space: nowrap;
            overflow: hidden;
        }

        .custom-file-label:hover {
            background-color: #f8f9fc;
            border-color: #bac8f3;
        }

        .custom-file-label::after {
            content: "Parcourir";
            display: inline-block;
            background: #f8f9fc;
            border-left: 1px solid #d1d3e2;
            padding: 0.75rem 1rem;
            margin: -0.75rem -1rem;
            margin-left: 1rem;
            float: right;
        }

        .image-preview-container {
            margin-top: 1rem;
            text-align: center;
        }

        .image-preview {
            max-width: 100%;
            max-height: 200px;
            border-radius: var(--border-radius);
            display: none;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes fadeOut {
            from { opacity: 1; }
            to { opacity: 0; }
        }

        .fade-in {
            animation: fadeIn 0.3s ease-out forwards;
        }

        .fade-out {
            animation: fadeOut 0.5s ease-out forwards;
        }

        .table tbody tr {
            animation: fadeIn 0.3s ease-out forwards;
        }

        @media (max-width: 768px) {
            .d-flex {
                flex-direction: column;
                gap: 1rem;
            }
            
            .table-responsive {
                border: 0;
            }
            
            .table thead {
                display: none;
            }
            
            .table tr {
                display: block;
                margin-bottom: 1.5rem;
                border: 1px solid #e3e6f0;
                border-radius: var(--border-radius);
                box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
                padding: 0.5rem;
            }
            
            .table td {
                display: flex;
                justify-content: space-between;
                align-items: center;
                border-top: 1px solid #e3e6f0;
                padding: 0.75rem;
            }
            
            .table td::before {
                content: attr(data-label);
                font-weight: bold;
                margin-right: 1rem;
                color: var(--primary-color);
                flex: 0 0 120px;
            }
            
            .table td:last-child {
                border-bottom: 0;
            }
            
            .table td[data-label="Actions"] {
                justify-content: flex-end;
            }
            
            .card-header h2 {
                font-size: 1.25rem;
            }
        }

        .spinner {
            display: inline-block;
            width: 1.5rem;
            height: 1.5rem;
            border: 3px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top-color: #fff;
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        html {
            scroll-behavior: smooth;
        }
    </style>
</head>
<body>
<div class="container mt-4">
    <div class="card">
        <div class="card-header">
            <h2 class="mb-0">Gestion des Catégories</h2>
        </div>
        
        <div class="card-body">
            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success" id="successAlert">
                    <i class="fas fa-check-circle"></i>
                    <?= $_SESSION['success'] ?>
                </div>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-danger" id="errorAlert">
                    <i class="fas fa-exclamation-circle"></i>
                    <?= $_SESSION['error'] ?>
                </div>
                <?php unset($_SESSION['error']); ?>
            <?php endif; ?>
            
            <?php if ($action === 'list'): ?>
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h3 class="mb-0">Liste des Catégories</h3>
                    <a href="gestion_categories.php?action=add" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Ajouter une Catégorie
                    </a>
                </div>
                
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Image</th>
                                <th>ID</th>
                                <th>Nom</th>
                                <th>Description</th>
                                <th>Slug</th>
                                <th>Produits</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($categories as $cat): ?>
                            <tr>
                                <td data-label="Image">
                                    <?php if ($cat['image_path']): ?>
                                        <img src="/<?= htmlspecialchars($cat['image_path']) ?>" 
                                             alt="<?= htmlspecialchars($cat['nom']) ?>" 
                                             class="img-thumbnail"
                                             style="width: 50px; height: 50px; object-fit: cover;">
                                    <?php else: ?>
                                        <span class="text-muted">Aucune image</span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="ID"><?= $cat['id'] ?></td>
                                <td data-label="Nom"><?= htmlspecialchars($cat['nom']) ?></td>
                                <td data-label="Description"><?= htmlspecialchars(substr($cat['description'], 0, 50)) ?>...</td>
                                <td data-label="Slug"><?= $cat['slug'] ?></td>
                                <td data-label="Produits"><?= $cat['product_count'] ?></td>
                                <td data-label="Actions">
                                    <div class="d-flex gap-2">
                                        <a href="gestion_categories.php?action=edit&id=<?= $cat['id'] ?>" 
                                           class="btn btn-sm btn-warning" 
                                           title="Éditer">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <a href="gestion_categories.php?action=delete&id=<?= $cat['id'] ?>&csrf_token=<?= generateCsrfToken() ?>" 
                                           class="btn btn-sm btn-danger" 
                                           onclick="return confirm('Êtes-vous sûr de vouloir supprimer cette catégorie?')"
                                           title="Supprimer">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            
            <?php elseif ($action === 'add' || $action === 'edit'): ?>
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h3 class="mb-0"><?= ($action === 'add') ? 'Ajouter une' : 'Modifier la' ?> Catégorie</h3>
                    <a href="gestion_categories.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Retour
                    </a>
                </div>
                
                <form method="POST" enctype="multipart/form-data" id="categoryForm">
                    <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                    
                    <div class="form-group mb-3">
                        <label>Nom</label>
                        <input type="text" name="nom" class="form-control" 
                               value="<?= htmlspecialchars($category['nom'] ?? '') ?>" required>
                    </div>
                    
                    <div class="form-group mb-3">
                        <label>Slug Preview</label>
                        <div class="form-control" id="slug-preview" style="background-color: #f8f9fa;">
                            <?= $category['slug'] ?? '' ?>
                        </div>
                        <small class="text-muted">This will be generated automatically from the name</small>
                    </div>
                    
                    <div class="form-group mb-3">
                        <label>Description</label>
                        <textarea name="description" class="form-control" rows="3"><?= htmlspecialchars($category['description'] ?? '') ?></textarea>
                    </div>
                    
                    <div class="form-group mb-3">
                        <label>Image</label>
                        <div class="file-input-wrapper">
                            <input type="file" name="image" id="image-upload" class="form-control" accept="image/*">
                            <label for="image-upload" class="custom-file-label">
                                <?= ($action === 'edit' && !empty($category['image_path'])) ? 
                                    'Replace current image' : 'Choose an image' ?>
                            </label>
                        </div>
                        <small class="text-muted">Formats acceptés: JPG, PNG, GIF, WEBP (max 2MB)</small>
                        
                        <?php if ($action === 'edit' && !empty($category['image_path'])): ?>
                            <div class="mt-3">
                                <p>Current Image:</p>
                                <img src="/<?= htmlspecialchars($category['image_path']) ?>" 
                                     alt="Current Image" 
                                     class="img-thumbnail"
                                     style="max-height: 200px;">
                                <div class="mt-2">
                                    <label class="d-inline-flex align-items-center">
                                        <input type="checkbox" name="remove_image" value="1" class="me-2">
                                        Remove current image
                                    </label>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="mt-4">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Enregistrer
                        </button>
                        <a href="gestion_categories.php" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Annuler
                        </a>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Auto-hide alerts after 5 seconds
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        setTimeout(() => {
            alert.classList.add('fade-out');
            setTimeout(() => alert.remove(), 500);
        }, 5000);
    });

    // Image preview for file uploads
    const fileInput = document.querySelector('input[type="file"]');
    if (fileInput) {
        const imagePreviewContainer = document.createElement('div');
        imagePreviewContainer.className = 'image-preview-container mt-3';
        
        const imagePreview = document.createElement('img');
        imagePreview.className = 'image-preview img-thumbnail';
        imagePreview.style.display = 'none';
        
        imagePreviewContainer.appendChild(imagePreview);
        fileInput.parentNode.insertBefore(imagePreviewContainer, fileInput.nextSibling);
        
        fileInput.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file && file.type.match('image.*')) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    imagePreview.src = e.target.result;
                    imagePreview.style.display = 'block';
                }
                
                reader.readAsDataURL(file);
            } else {
                imagePreview.style.display = 'none';
            }
        });
    }

    // Add data-labels for responsive table
    if (window.innerWidth <= 768) {
        const ths = document.querySelectorAll('thead th');
        const tds = document.querySelectorAll('tbody td');
        
        tds.forEach((td, index) => {
            const thIndex = index % ths.length;
            const label = ths[thIndex].textContent;
            td.setAttribute('data-label', label);
        });
    }

    // Form submission loading indicators
    const forms = document.querySelectorAll('form');
    forms.forEach(form => {
        form.addEventListener('submit', function() {
            const submitBtn = this.querySelector('button[type="submit"]');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner"></span> Processing...';
                
                // Show loading overlay
                const overlay = document.createElement('div');
                overlay.id = 'loading-overlay';
                overlay.style.position = 'fixed';
                overlay.style.top = '0';
                overlay.style.left = '0';
                overlay.style.width = '100%';
                overlay.style.height = '100%';
                overlay.style.backgroundColor = 'rgba(255,255,255,0.8)';
                overlay.style.display = 'flex';
                overlay.style.justifyContent = 'center';
                overlay.style.alignItems = 'center';
                overlay.style.zIndex = '9999';
                
                const spinner = document.createElement('div');
                spinner.className = 'spinner';
                spinner.style.width = '3rem';
                spinner.style.height = '3rem';
                spinner.style.borderWidth = '4px';
                
                overlay.appendChild(spinner);
                document.body.appendChild(overlay);
            }
        });
    });

    // Dynamic slug generation from name field
    const nameInput = document.querySelector('input[name="nom"]');
    if (nameInput) {
        nameInput.addEventListener('input', function() {
            const slugPreview = document.getElementById('slug-preview');
            if (!slugPreview) return;
            
            const slug = this.value.toLowerCase()
                .replace(/[^\w\s]/gi, '')
                .replace(/\s+/g, '-')
                .replace(/-+/g, '-');
            
            slugPreview.textContent = slug;
        });
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>