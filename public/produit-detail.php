<?php
require_once '../includes/db.php';
require_once '../includes/functions.php';

// Get product ID from URL
$productId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$productId) {
    header('Location: index.php');
    exit();
}

// Get product details
$product = getProductDetails($productId);
if (!$product) {
    header('Location: index.php');
    exit();
}

// Get product images
$productImages = getProductImages($productId);

// Get related products (same category, excluding current product)
$stmt = $db->prepare("
    SELECT p.*, a.nom_atelier, c.nom as categorie_nom,
           (SELECT AVG(note) FROM avis WHERE produit_id = p.id) as avg_rating,
           (SELECT COUNT(*) FROM avis WHERE produit_id = p.id) as review_count
    FROM produits p
    JOIN artisans a ON p.artisan_id = a.user_id
    LEFT JOIN categories c ON p.categorie_id = c.id
    WHERE p.categorie_id = ? AND p.id != ? AND p.stock > 0
    ORDER BY p.created_at DESC
    LIMIT 4
");
$stmt->execute([$product['categorie_id'], $productId]);
$relatedProducts = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get product reviews
$stmt = $db->prepare("
    SELECT a.*, u.username, u.avatar
    FROM avis a
    JOIN users u ON a.user_id = u.id
    WHERE a.produit_id = ?
    ORDER BY a.created_at DESC
    LIMIT 10
");
$stmt->execute([$productId]);
$reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get artisan details
$stmt = $db->prepare("
    SELECT a.*, u.username, u.email, u.avatar
    FROM artisans a
    JOIN users u ON a.user_id = u.id
    WHERE a.user_id = ?
");
$stmt->execute([$product['artisan_id']]);
$artisan = $stmt->fetch(PDO::FETCH_ASSOC);

// Get average rating
$stmt = $db->prepare("SELECT AVG(note) as avg_rating, COUNT(*) as review_count FROM avis WHERE produit_id = ?");
$stmt->execute([$productId]);
$ratingData = $stmt->fetch(PDO::FETCH_ASSOC);

require_once '../includes/header.php';
?>

<style>
:root {
    --primary: #6366f1;
    --primary-light: #a5b4fc;
    --primary-dark: #4f46e5;
    --success: #10b981;
    --warning: #f59e0b;
    --danger: #ef4444;
    --light: #f8fafc;
    --dark: #1e293b;
    --gray: #64748b;
    --gray-light: #e2e8f0;
    --border-radius: 16px;
    --border-radius-lg: 24px;
    --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.1);
    --shadow-xl: 0 20px 25px -5px rgba(0,0,0,0.1);
    --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    --gradient-primary: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    --gradient-price: linear-gradient(90deg, #ff8a00 0%, #e52e71 100%);
}
body {
    background: linear-gradient(120deg, #f8fafc 0%, #e2e8f0 100%);
    font-family: 'Inter', Arial, sans-serif;
}
.product-detail-page {
    max-width: 1200px;
    margin: 2rem auto;
    padding: 2.5rem 1.5rem;
    background: white;
    border-radius: var(--border-radius-lg);
    box-shadow: var(--shadow-xl);
}
.breadcrumb {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    margin-bottom: 2rem;
    font-size: 0.95rem;
    color: var(--gray);
}
.breadcrumb a {
    color: var(--primary);
    text-decoration: none;
    font-weight: 500;
}
.breadcrumb a:hover {
    color: var(--primary-dark);
    text-decoration: underline;
}
.breadcrumb .separator {
    color: var(--gray-light);
    font-size: 0.8rem;
}
.breadcrumb .current {
    color: var(--dark);
    font-weight: 600;
}
.product-main {
    display: grid;
    grid-template-columns: 1fr;
    gap: 3rem;
    margin-bottom: 4rem;
}
@media (min-width: 1024px) {
    .product-main {
        grid-template-columns: 1fr 1fr;
        gap: 4rem;
    }
}
.product-gallery {
    background: var(--light);
    border-radius: var(--border-radius-lg);
    box-shadow: var(--shadow-md);
    overflow: hidden;
}
.main-image-container {
    position: relative;
    width: 100%;
    height: 0;
    padding-bottom: 100%;
    overflow: hidden;
    border-radius: var(--border-radius-lg) var(--border-radius-lg) 0 0;
    background: #f3f4f6;
}
.main-image {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: var(--transition);
}
.thumbnail-section {
    padding: 1.5rem;
    background: var(--light);
}
.thumbnail-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(80px, 1fr));
    gap: 1rem;
    max-width: 400px;
}
.thumbnail {
    aspect-ratio: 1;
    border-radius: var(--border-radius);
    overflow: hidden;
    cursor: pointer;
    border: 3px solid transparent;
    transition: var(--transition);
    background: white;
}
.thumbnail.active {
    border-color: var(--primary);
    transform: scale(1.05);
}
.thumbnail:hover {
    border-color: var(--primary-light);
    transform: scale(1.05);
}
.thumbnail img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.product-info {
    display: flex;
    flex-direction: column;
    gap: 2rem;
}
.product-title {
    font-size: 2.5rem;
    font-weight: 700;
    color: var(--dark);
    margin: 0;
}
@media (max-width: 768px) {
    .product-title { font-size: 2rem; }
}
.product-meta {
    display: flex;
    align-items: center;
    gap: 1.5rem;
    flex-wrap: wrap;
}
.rating-container {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.5rem 1rem;
    background: var(--light);
    border-radius: var(--border-radius);
    border: 1px solid var(--gray-light);
}
.stars {
    display: flex;
    gap: 2px;
}
.star {
    color: #fbbf24;
    font-size: 1rem;
}
.star.empty {
    color: var(--gray-light);
}
.review-count {
    color: var(--gray);
    font-size: 0.9rem;
    font-weight: 500;
}
.category-badge {
    background: var(--gradient-primary);
    color: white;
    padding: 0.5rem 1rem;
    border-radius: var(--border-radius);
    font-size: 0.85rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.price-section {
    background: var(--gradient-primary);
    color: white;
    padding: 2rem;
    border-radius: var(--border-radius-lg);
    text-align: center;
    box-shadow: var(--shadow-md);
}
.price {
    font-size: 3rem;
    font-weight: 800;
    margin-bottom: 0.5rem;
    text-shadow: 0 2px 4px rgba(0,0,0,0.1);
}
.stock-status {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    font-size: 1rem;
    font-weight: 600;
}
.stock-status.in-stock { color: var(--success); }
.stock-status.low-stock { color: var(--warning); font-weight: 700; }
.stock-status.out-of-stock { color: var(--danger); font-weight: 700; }
.add-to-cart-section {
    background: white;
    padding: 2rem;
    border-radius: var(--border-radius-lg);
    box-shadow: var(--shadow-md);
    border: 1px solid var(--gray-light);
}
.quantity-selector {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 1rem;
    margin-bottom: 2rem;
    padding: 1rem;
    background: var(--light);
    border-radius: var(--border-radius);
}
.quantity-btn {
    width: 50px;
    height: 50px;
    border: 2px solid var(--primary);
    background: white;
    border-radius: var(--border-radius);
    cursor: pointer;
    transition: var(--transition);
    font-size: 1.2rem;
    font-weight: 600;
    color: var(--primary);
}
.quantity-btn:hover {
    background: var(--primary);
    color: white;
    transform: scale(1.1);
}
.quantity-input {
    width: 80px;
    height: 50px;
    text-align: center;
    border: 2px solid var(--gray-light);
    border-radius: var(--border-radius);
    font-size: 1.2rem;
    font-weight: 600;
    background: white;
}
.add-to-cart-btn {
    width: 100%;
    padding: 1.25rem 2rem;
    background: var(--gradient-primary);
    color: white;
    border: none;
    border-radius: var(--border-radius);
    font-size: 1.2rem;
    font-weight: 700;
    cursor: pointer;
    transition: var(--transition);
    text-transform: uppercase;
    letter-spacing: 0.5px;
    box-shadow: var(--shadow-md);
}
.add-to-cart-btn:hover {
    transform: translateY(-3px);
    box-shadow: var(--shadow-xl);
}
.add-to-cart-btn:disabled {
    background: var(--gray);
    cursor: not-allowed;
    transform: none;
    box-shadow: none;
}
.tabs-section {
    background: white;
    border-radius: var(--border-radius-lg);
    box-shadow: var(--shadow-lg);
    overflow: hidden;
    margin-bottom: 4rem;
}
.tabs-nav {
    display: flex;
    background: var(--light);
    border-bottom: 1px solid var(--gray-light);
    overflow-x: auto;
}
.tab-btn {
    padding: 1.5rem 2rem;
    background: none;
    border: none;
    cursor: pointer;
    font-size: 1rem;
    font-weight: 600;
    color: var(--gray);
    border-bottom: 3px solid transparent;
    transition: var(--transition);
    white-space: nowrap;
    min-width: 150px;
    text-align: center;
}
.tab-btn.active {
    color: var(--primary);
    border-bottom-color: var(--primary);
    background: white;
}
.tab-btn:hover {
    color: var(--primary-dark);
    background: rgba(99, 102, 241, 0.05);
}
.tab-content {
    display: none;
    padding: 3rem;
    animation: fadeIn 0.3s ease;
}
.tab-content.active {
    display: block;
}
@keyframes fadeIn {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
}
.description {
    line-height: 1.8;
    color: var(--dark);
    font-size: 1.1rem;
}
.artisan-card {
    display: flex;
    align-items: center;
    gap: 2rem;
    padding: 2.5rem;
    background: var(--light);
    border-radius: var(--border-radius-lg);
    border: 1px solid var(--gray-light);
}
.artisan-avatar {
    width: 100px;
    height: 100px;
    border-radius: 50%;
    overflow: hidden;
    flex-shrink: 0;
    border: 4px solid white;
    box-shadow: var(--shadow-md);
}
.artisan-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.artisan-info h3 {
    margin: 0 0 1rem 0;
    color: var(--dark);
    font-size: 1.5rem;
    font-weight: 700;
}
.artisan-info p {
    margin: 0 0 0.5rem 0;
    color: var(--gray);
    font-size: 1.1rem;
    line-height: 1.6;
}
.artisan-info .location {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    color: var(--primary);
    font-weight: 600;
}
.reviews-section {
    display: flex;
    flex-direction: column;
    gap: 1.5rem;
}
.review-item {
    padding: 2rem;
    border: 1px solid var(--gray-light);
    border-radius: var(--border-radius-lg);
    background: white;
    transition: var(--transition);
}
.review-item:hover {
    box-shadow: var(--shadow-md);
    border-color: var(--primary-light);
}
.review-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 1.5rem;
}
.reviewer-info {
    display: flex;
    align-items: center;
    gap: 1rem;
}
.reviewer-avatar {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    overflow: hidden;
    border: 2px solid var(--primary-light);
}
.reviewer-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.reviewer-details h4 {
    margin: 0 0 0.25rem 0;
    color: var(--dark);
    font-weight: 600;
}
.review-stars {
    display: flex;
    gap: 2px;
}
.review-date {
    color: var(--gray);
    font-size: 0.9rem;
    font-weight: 500;
}
.review-content {
    line-height: 1.7;
    color: var(--dark);
    font-size: 1rem;
}
.shipping-info {
    background: var(--light);
    padding: 2rem;
    border-radius: var(--border-radius-lg);
    border: 1px solid var(--gray-light);
}
.shipping-info h3 {
    margin: 0 0 1.5rem 0;
    color: var(--dark);
    font-size: 1.5rem;
    font-weight: 700;
}
.shipping-info ul {
    list-style: none;
    padding: 0;
    margin: 0;
    display: flex;
    flex-direction: column;
    gap: 1rem;
}
.shipping-info li {
    display: flex;
    align-items: center;
    gap: 1rem;
    padding: 1rem;
    background: white;
    border-radius: var(--border-radius);
    border: 1px solid var(--gray-light);
    font-size: 1rem;
    line-height: 1.6;
}
.shipping-info li strong {
    color: var(--primary-dark);
    min-width: 120px;
}
.related-section {
    margin-top: 5rem;
}
.related-section h2 {
    font-size: 2.5rem;
    color: var(--dark);
    margin-bottom: 2rem;
    text-align: center;
    font-weight: 700;
}
.related-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 2rem;
    margin-top: 2rem;
}
.related-product {
    background: white;
    border-radius: var(--border-radius-lg);
    overflow: hidden;
    box-shadow: var(--shadow-md);
    transition: var(--transition);
    text-decoration: none;
    color: inherit;
    border: 1px solid var(--gray-light);
}
.related-product:hover {
    transform: translateY(-8px);
    box-shadow: var(--shadow-xl);
    border-color: var(--primary-light);
}
.related-product img {
    width: 100%;
    height: 250px;
    object-fit: cover;
    transition: var(--transition);
}
.related-product:hover img {
    transform: scale(1.05);
}
.related-product-info {
    padding: 1.5rem;
}
.related-product-info h3 {
    margin: 0 0 0.75rem 0;
    font-size: 1.2rem;
    color: var(--dark);
    font-weight: 600;
    line-height: 1.4;
}
.related-product-info .price {
    font-size: 1.5rem;
    color: var(--primary-dark);
    margin: 0;
    font-weight: 700;
}
.enhanced-price {
    background: var(--gradient-price);
    color: #fff;
    padding: 1rem 2.5rem;
    border-radius: 2rem;
    font-size: 3.2rem;
    font-weight: 900;
    margin-bottom: 0.5rem;
    box-shadow: 0 4px 24px 0 rgba(229,46,113,0.15);
    letter-spacing: 1px;
    text-shadow: 0 2px 8px rgba(229,46,113,0.12);
    display: inline-block;
}
.modern-stock-alert {
    background: linear-gradient(90deg, #fffbe6 0%, #ffe5e5 100%);
    color: #b45309;
    border-radius: 1.5rem;
    padding: 0.75rem 1.5rem;
    font-size: 1.1rem;
    font-weight: 700;
    box-shadow: 0 2px 8px rgba(245,158,11,0.08);
    display: inline-flex;
    align-items: center;
    gap: 0.75rem;
    margin-top: 1rem;
}
</style>

<div class="product-detail-page">
    <!-- Breadcrumb -->
    <div class="breadcrumb">
        <a href="index.php">Accueil</a>
        <span class="separator">›</span>
        <a href="categories.php?id=<?= $product['categorie_id'] ?>"><?= htmlspecialchars($product['categorie_nom']) ?></a>
        <span class="separator">›</span>
        <span class="current"><?= htmlspecialchars($product['nom']) ?></span>
    </div>
    <!-- Main Product Section -->
    <div class="product-main">
        <!-- Product Gallery -->
        <div class="product-gallery">
            <div class="main-image-container">
                <img id="mainImage" class="main-image"
                     src="/images/products/<?= htmlspecialchars($product['image_principale']) ?>"
                     alt="<?= htmlspecialchars($product['nom']) ?>"
                     onerror="this.onerror=null;this.src='/assets/images/default-product.png';">
            </div>
            <?php if (!empty($productImages)): ?>
            <div class="thumbnail-section">
                <div class="thumbnail-grid">
                    <div class="thumbnail active" onclick="changeImage('/images/products/<?= htmlspecialchars($product['image_principale']) ?>', this)">
                        <img src="/images/products/<?= htmlspecialchars($product['image_principale']) ?>"
                             alt="<?= htmlspecialchars($product['nom']) ?>"
                             onerror="this.onerror=null;this.src='/assets/images/default-product.png';">
                    </div>
                    <?php foreach ($productImages as $image): ?>
                    <div class="thumbnail" onclick="changeImage('/images/products/<?= htmlspecialchars($image['image_path']) ?>', this)">
                        <img src="/images/products/<?= htmlspecialchars($image['image_path']) ?>"
                             alt="<?= htmlspecialchars($product['nom']) ?>"
                             onerror="this.onerror=null;this.src='/assets/images/default-product.png';">
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <!-- Product Info -->
        <div class="product-info">
            <div class="product-header">
                <h1 class="product-title"><?= htmlspecialchars($product['nom']) ?></h1>
                <div class="product-meta">
                    <div class="rating-container">
                        <div class="stars">
                            <?php
                            $avgRating = $ratingData['avg_rating'] ?? 0;
                            for ($i = 1; $i <= 5; $i++) {
                                if ($i <= $avgRating) {
                                    echo '<i class="fas fa-star star"></i>';
                                } else {
                                    echo '<i class="fas fa-star star empty"></i>';
                                }
                            }
                            ?>
                        </div>
                        <span class="review-count">(<?= $ratingData['review_count'] ?? 0 ?> avis)</span>
                    </div>
                    <span class="category-badge"><?= htmlspecialchars($product['categorie_nom']) ?></span>
                </div>
            </div>
            <div class="price-section">
                <div class="price enhanced-price"><?= number_format($product['prix'], 2, ',', ' ') ?> DHs</div>
                <?php if ($product['stock'] > 10): ?>
                    <div class="stock-status in-stock">
                        <i class="fas fa-check-circle"></i> En stock
                    </div>
                <?php elseif ($product['stock'] > 0): ?>
                    <div class="stock-status low-stock modern-stock-alert">
                        <i class="fas fa-exclamation-triangle"></i>
                        <span>Plus que <strong><?= $product['stock'] ?></strong> article<?= $product['stock'] > 1 ? 's' : '' ?> en stock</span>
                    </div>
                <?php else: ?>
                    <div class="stock-status out-of-stock">
                        <i class="fas fa-times-circle"></i> Rupture de stock
                    </div>
                <?php endif; ?>
            </div>
            <div class="add-to-cart-section">
                <div class="quantity-selector">
                    <button class="quantity-btn" onclick="changeQuantity(-1)">-</button>
                    <input type="number" id="quantity" class="quantity-input" value="1" min="1" max="<?= $product['stock'] ?>">
                    <button class="quantity-btn" onclick="changeQuantity(1)">+</button>
                </div>
                <form method="post" action="panier.php" id="addToCartForm">
                    <input type="hidden" name="add_to_cart" value="1">
                    <input type="hidden" name="product_id" value="<?= $productId ?>">
                    <input type="hidden" name="quantity" id="quantityInput" value="1">
                    <button type="submit" class="add-to-cart-btn" <?= $product['stock'] <= 0 ? 'disabled' : '' ?>>
                        <i class="fas fa-shopping-cart"></i>
                        <?= $product['stock'] > 0 ? 'Ajouter au panier' : 'Rupture de stock' ?>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Tabs Section -->
    <div class="tabs-section">
        <div class="tabs-nav">
            <button class="tab-btn active" onclick="showTab('description')">
                <i class="fas fa-info-circle"></i> Description
            </button>
            <button class="tab-btn" onclick="showTab('artisan')">
                <i class="fas fa-user"></i> Artisan
            </button>
            <button class="tab-btn" onclick="showTab('reviews')">
                <i class="fas fa-star"></i> Avis (<?= $ratingData['review_count'] ?? 0 ?>)
            </button>
            <button class="tab-btn" onclick="showTab('shipping')">
                <i class="fas fa-truck"></i> Livraison
            </button>
        </div>

        <!-- Description Tab -->
        <div id="description" class="tab-content active">
            <div class="description">
                <?= nl2br(htmlspecialchars($product['description'])) ?>
            </div>
        </div>

        <!-- Artisan Tab -->
        <div id="artisan" class="tab-content">
            <div class="artisan-card">
                <div class="artisan-avatar">
                    <img src="/images/uploads/<?= htmlspecialchars($artisan['avatar']) ?>"
                         alt="<?= htmlspecialchars($artisan['nom_atelier']) ?>"
                         onerror="this.onerror=null;this.src='/assets/images/default-avatar.png';">
                </div>
                <div class="artisan-info">
                    <h3><?= htmlspecialchars($artisan['nom_atelier']) ?></h3>
                    <p><?= htmlspecialchars($artisan['description'] ?? 'Artisan passionné créant des pièces uniques avec amour et savoir-faire.') ?></p>
                    <?php if (!empty($artisan['adresse'])): ?>
                    <p class="location">
                        <i class="fas fa-map-marker-alt"></i> 
                        <?= htmlspecialchars($artisan['adresse']) ?>
                    </p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Reviews Tab -->
        <div id="reviews" class="tab-content">
            <div class="reviews-section">
                <?php if (empty($reviews)): ?>
                    <div style="text-align: center; padding: 3rem; color: var(--gray);">
                        <i class="fas fa-star" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.3;"></i>
                        <h3>Aucun avis pour le moment</h3>
                        <p>Soyez le premier à donner votre avis !</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($reviews as $review): ?>
                    <div class="review-item">
                        <div class="review-header">
                            <div class="reviewer-info">
                                <div class="reviewer-avatar">
                                    <img src="/images/uploads/<?= htmlspecialchars($review['avatar']) ?>"
                                         alt="<?= htmlspecialchars($review['username']) ?>"
                                         onerror="this.onerror=null;this.src='/assets/images/default-avatar.png';">
                                </div>
                                <div class="reviewer-details">
                                    <h4><?= htmlspecialchars($review['username']) ?></h4>
                                    <div class="review-stars">
                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                            <i class="fas fa-star star <?= $i <= $review['note'] ? '' : 'empty' ?>"></i>
                                        <?php endfor; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="review-date">
                                <?= date('d/m/Y', strtotime($review['created_at'])) ?>
                            </div>
                        </div>
                        <div class="review-content">
                            <?= nl2br(htmlspecialchars($review['commentaire'])) ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Shipping Tab -->
        <div id="shipping" class="tab-content">
            <div class="shipping-info">
                <h3>Informations de livraison</h3>
                <ul>
                    <li><strong>Délai de livraison :</strong> 3-5 jours ouvrés</li>
                    <li><strong>Frais de livraison :</strong> 5,90 DHs (gratuit à partir de 50 Dhs)</li>
                    <li><strong>Livraison :</strong> Colissimo avec suivi</li>
                    <li><strong>Retour :</strong> 14 jours pour changer d'avis</li>
                    <li><strong>Emballage :</strong> Éco-responsable et sécurisé</li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Related Products -->
    <?php if (!empty($relatedProducts)): ?>
    <div class="related-section">
        <h2>Produits similaires</h2>
        <div class="related-grid">
            <?php foreach ($relatedProducts as $related): ?>
            <a href="produit-detail.php?id=<?= $related['id'] ?>" class="related-product">
                <img src="/images/products/<?= htmlspecialchars($related['image_principale']) ?>"
                     alt="<?= htmlspecialchars($related['nom']) ?>"
                     onerror="this.onerror=null;this.src='/assets/images/default-product.png';">
                <div class="related-product-info">
                    <h3><?= htmlspecialchars($related['nom']) ?></h3>
                    <div class="price"><?= number_format($related['prix'], 2, ',', ' ') ?> DHs</div>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
// Image gallery
function changeImage(src, thumbnail) {
    document.getElementById('mainImage').src = src;
    
    // Update active thumbnail
    document.querySelectorAll('.thumbnail').forEach(thumb => {
        thumb.classList.remove('active');
    });
    thumbnail.classList.add('active');
}

// Quantity selector
function changeQuantity(delta) {
    const input = document.getElementById('quantity');
    const hiddenInput = document.getElementById('quantityInput');
    const newValue = parseInt(input.value) + delta;
    const max = parseInt(input.max);
    
    if (newValue >= 1 && newValue <= max) {
        input.value = newValue;
        hiddenInput.value = newValue;
    }
}

// Tabs
function showTab(tabName) {
    // Hide all tab contents
    document.querySelectorAll('.tab-content').forEach(content => {
        content.classList.remove('active');
    });
    
    // Remove active class from all tab buttons
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.classList.remove('active');
    });
    
    // Show selected tab content
    document.getElementById(tabName).classList.add('active');
    
    // Add active class to clicked button
    event.target.closest('.tab-btn').classList.add('active');
}

// Form submission with success message
document.getElementById('addToCartForm').addEventListener('submit', function(e) {
    const quantity = document.getElementById('quantity').value;
    const max = document.getElementById('quantity').max;
    
    if (quantity < 1 || quantity > max) {
        e.preventDefault();
        alert('Veuillez sélectionner une quantité valide');
        return;
    }
    
    // Show success message after form submission
    setTimeout(() => {
        const successMessage = document.getElementById('successMessage');
        successMessage.style.display = 'block';
        
        setTimeout(() => {
            successMessage.style.display = 'none';
        }, 3000);
    }, 100);
});

// Initialize quantity input validation
document.getElementById('quantity').addEventListener('input', function() {
    const value = parseInt(this.value);
    const max = parseInt(this.max);
    const hiddenInput = document.getElementById('quantityInput');
    
    if (value < 1) {
        this.value = 1;
        hiddenInput.value = 1;
    }
    if (value > max) {
        this.value = max;
        hiddenInput.value = max;
    }
    hiddenInput.value = this.value;
});

// Check if coming from cart with success message
const urlParams = new URLSearchParams(window.location.search);
if (urlParams.get('added') === '1') {
    const successMessage = document.getElementById('successMessage');
    successMessage.style.display = 'block';
    
    setTimeout(() => {
        successMessage.style.display = 'none';
    }, 3000);
}

// Smooth scroll to tabs when clicking on tab buttons
document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const tabsSection = document.querySelector('.tabs-section');
        tabsSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
});
</script>

<?php require_once '../includes/footer.php'; ?>