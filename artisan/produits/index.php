<?php
require_once '../../includes/db.php';
require_once '../../includes/functions.php';
//require_once '../../../includes/auth.php';

if (!isArtisan()) {
    header('Location: /public/login.php');
    exit;
}

$userId = $_SESSION['user_id'];

// Récupérer les produits de l'artisan avec le nombre d'images supplémentaires
$stmt = $db->prepare("
    SELECT p.*, c.nom as categorie_nom, 
           (SELECT COUNT(*) FROM produit_images WHERE produit_id = p.id) as nb_images
    FROM produits p
    JOIN categories c ON p.categorie_id = c.id
    WHERE p.artisan_id = ?
    ORDER BY p.created_at DESC
");
$stmt->execute([$userId]);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Messages de succès/erreur
$success = $_SESSION['success'] ?? null;
$error = $_SESSION['error'] ?? null;
unset($_SESSION['success'], $_SESSION['error']);

require_once '../../includes/header.php';
?>

<div class="container">
    <h1>Mes produits</h1>
    
    <?php if ($success): ?>
        <div class="alert success">
            <?= $success ?>
        </div>
    <?php endif; ?>
    
    <?php if ($error): ?>
        <div class="alert danger">
            <?= $error ?>
        </div>
    <?php endif; ?>
    
    <div class="toolbar">
        <a href="ajouter.php" class="btn btn-primary">
            <i class="fas fa-plus"></i> Ajouter un produit
        </a>
        <div class="stats">
            <span class="stat-item">
                <i class="fas fa-box-open"></i> <?= count($products) ?> produit(s)
            </span>
            <span class="stat-item">
                <i class="fas fa-check-circle"></i> <?= array_reduce($products, fn($carry, $item) => $carry + ($item['stock'] > 0 ? 1 : 0), 0) ?> disponible(s)
            </span>
        </div>
    </div>
    
    <?php if (!empty($products)): ?>
        <div class="table-responsive">
            <table class="products-table">
                <thead>
                    <tr>
                        <th class="image-col">Image</th>
                        <th>Nom</th>
                        <th>Catégorie</th>
                        <th class="price-col">Prix</th>
                        <th class="stock-col">Stock</th>
                        <th class="status-col">Statut</th>
                        <th class="actions-col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($products as $product): ?>
                        <tr>
                            <td class="image-col">
                                <div class="product-image-container">
                                    <img src="/images/products/<?= htmlspecialchars($product['image_principale']) ?>" 
                                         alt="<?= htmlspecialchars($product['nom']) ?>" 
                                         class="product-thumb">
                                    <?php if ($product['nb_images'] > 0): ?>
                                        <span class="image-badge" title="<?= $product['nb_images'] ?> image(s) supplémentaire(s)">
                                            <i class="fas fa-images"></i> <?= $product['nb_images'] ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <a href="editer.php?id=<?= $product['id'] ?>" class="product-name">
                                    <?= htmlspecialchars($product['nom']) ?>
                                </a>
                            </td>
                            <td><?= htmlspecialchars($product['categorie_nom']) ?></td>
                            <td class="price-col"><?= number_format($product['prix'], 2, ',', ' ') ?> €</td>
                            <td class="stock-col"><?= $product['stock'] ?></td>
                            <td class="status-col">
                                <span class="status-badge <?= $product['stock'] > 0 ? 'success' : 'danger' ?>">
                                    <?= $product['stock'] > 0 ? 'Disponible' : 'Rupture' ?>
                                </span>
                            </td>
                            <td class="actions-col">
                                <div class="action-buttons">
                                    <a href="editer.php?id=<?= $product['id'] ?>" class="btn-small" title="Éditer">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="supprimer.php?id=<?= $product['id'] ?>" 
                                       class="btn-small danger" 
                                       title="Supprimer"
                                       onclick="return confirm('Êtes-vous sûr de vouloir supprimer ce produit?')">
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
            <i class="fas fa-box-open fa-4x"></i>
            <h3>Aucun produit enregistré</h3>
            <p>Commencez par ajouter votre premier produit</p>
            <a href="ajouter.php" class="btn btn-primary">
                <i class="fas fa-plus"></i> Ajouter un produit
            </a>
        </div>
    <?php endif; ?>
</div>

<?php require_once '../../includes/footer.php'; ?>