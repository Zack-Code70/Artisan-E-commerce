<?php
require_once '../includes/db.php';
require_once '../includes/functions.php';

setlocale(LC_TIME, 'fr_FR.UTF-8');
date_default_timezone_set('Europe/Paris');

// Handle filters/search/sort
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
$category = isset($_GET['category']) ? (int)$_GET['category'] : 0;
$sort = isset($_GET['sort']) ? $_GET['sort'] : '';

$categories = getCategories();

// Use the new getAllProducts function
$products = getAllProducts($search, $category, $sort);

require_once '../includes/header.php';
?>

<style>
/* Use the same design system as index.php */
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
    --shadow-sm: 0 1px 3px rgba(0,0,0,0.12);
    --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.1);
    --shadow-lg: 0 10px 15px -3px rgba(0,0,0,0.1);
    --shadow-xl: 0 20px 25px -5px rgba(0,0,0,0.1);
    --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    --transition-slow: all 0.5s cubic-bezier(0.4, 0, 0.2, 1);
}
.products-header {
    display: flex;
    flex-wrap: wrap;
    gap: 1rem;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 2rem;
}
.products-header form {
    display: flex;
    gap: 1rem;
    flex-wrap: wrap;
    width: 100%;
    max-width: 700px;
}
.products-header input,
.products-header select {
    padding: 0.75rem 1rem;
    border-radius: 8px;
    border: 1px solid #ddd;
    font-size: 1rem;
}
.products-header button {
    padding: 0.75rem 2rem;
    border-radius: 8px;
    background: var(--primary);
    color: white;
    border: none;
    font-weight: 600;
    cursor: pointer;
    transition: var(--transition);
}
.products-header button:hover {
    background: var(--primary-dark);
}
.product-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 2.5rem;
}

/* Product Card Styles (copied from index.php) */
.product-card {
    background: white;
    border-radius: var(--border-radius);
    overflow: hidden;
    box-shadow: var(--shadow-sm);
    transition: var(--transition-slow);
    position: relative;
    display: flex;
    flex-direction: column;
    height: 100%;
    transform: translateY(0);
    border: 1px solid var(--gray-light);
}

.product-card:hover {
    transform: translateY(-10px);
    box-shadow: var(--shadow-xl);
    border-color: var(--primary-light);
}

.product-badge {
    position: absolute;
    top: 1rem;
    right: 1rem;
    background: var(--success);
    color: white;
    padding: 0.5rem 1rem;
    border-radius: var(--border-radius);
    font-size: 0.85rem;
    font-weight: 600;
    z-index: 1;
    transform: translateY(0);
    transition: var(--transition);
    box-shadow: var(--shadow-sm);
}

.product-card:hover .product-badge {
    transform: translateY(-5px);
}

.stock-warning {
    background: var(--warning);
}

.stock-danger {
    background: var(--danger);
}

.product-image {
    height: 250px;
    overflow: hidden;
    position: relative;
}

.product-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: var(--transition-slow);
}

.product-card:hover .product-image img {
    transform: scale(1.1);
}

.product-info {
    padding: 1.75rem;
    flex: 1;
    display: flex;
    flex-direction: column;
}

.product-category {
    font-size: 0.85rem;
    color: var(--primary);
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 0.75rem;
    font-weight: 600;
}

.product-card h3 {
    margin: 0 0 1rem;
    font-size: 1.3rem;
    color: var(--dark);
    line-height: 1.4;
    transition: var(--transition);
}

.product-card:hover h3 {
    color: var(--primary);
}

.product-card .artisan {
    color: var(--gray);
    font-size: 0.95rem;
    margin-bottom: 1rem;
    position: relative;
    padding-left: 1.5rem;
}

.product-card .artisan::before {
    content: '\f007';
    font-family: 'Font Awesome 5 Free';
    font-weight: 900;
    position: absolute;
    left: 0;
    top: 0;
    color: var(--primary-light);
}

.product-card .price {
    font-weight: 700;
    color: var(--primary-dark);
    font-size: 1.5rem;
    margin-bottom: 1.5rem;
    transition: var(--transition);
}

.product-card:hover .price {
    transform: scale(1.05);
}

.product-rating {
    display: flex;
    align-items: center;
    margin-bottom: 1.5rem;
}

.stars {
    color: var(--warning);
    margin-right: 0.75rem;
    font-size: 1rem;
}

.review-count {
    font-size: 0.9rem;
    color: var(--gray);
}

.product-actions {
    margin-top: auto;
}

.add-to-cart {
    width: 100%;
    padding: 1rem;
    border: none;
    font-weight: 600;
    cursor: pointer;
    transition: var(--transition);
    border-radius: var(--border-radius);
    font-size: 1rem;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.75rem;
    background-color: var(--primary);
    color: white;
}

.add-to-cart:hover {
    background-color: var(--primary-dark);
    transform: translateY(-3px);
    box-shadow: var(--shadow-md);
}

/* Product Link */
.product-link {
    text-decoration: none;
    color: inherit;
    display: block;
    flex: 1;
}
@media (max-width: 768px) {
    .product-grid {
        grid-template-columns: 1fr;
        gap: 1.5rem;
    }
}
</style>

<main class="container" style="padding:3rem 0;">
    <div class="products-header">
        <h1 style="margin:0;font-size:2.2rem;">Tous les Produits</h1>
        <form method="get" action="products.php" aria-label="Filtrer et rechercher les produits">
            <input type="text" name="search" placeholder="Rechercher..." value="<?= htmlspecialchars($search) ?>" aria-label="Rechercher un produit ou artisan">
            <select name="category" aria-label="Filtrer par catégorie">
                <option value="">Toutes les catégories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= $cat['id'] ?>" <?= $category == $cat['id'] ? 'selected' : '' ?>><?= htmlspecialchars($cat['nom']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="sort" aria-label="Trier par">
                <option value="">Trier par</option>
                <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Prix croissant</option>
                <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Prix décroissant</option>
                <option value="popular" <?= $sort === 'popular' ? 'selected' : '' ?>>Populaires</option>
            </select>
            <button type="submit">Filtrer</button>
        </form>
    </div>
    <div class="product-grid">
        <?php if (empty($products)): ?>
            <div class="empty-state" style="grid-column:1/-1;">
                <i class="fas fa-box-open"></i>
                <h3>Aucun produit trouvé</h3>
                <p>Essayez d'autres critères de recherche ou explorez toutes les catégories.</p>
                <a href="products.php" class="add-to-cart">Voir tous les produits</a>
            </div>
        <?php else: ?>
            <?php foreach ($products as $product): ?>
                <div class="product-card" tabindex="0" aria-label="Produit <?= htmlspecialchars($product['nom']) ?>">
                    <?php if ($product['stock'] <= 5): ?>
                        <span class="product-badge <?= $product['stock'] <= 3 ? 'stock-danger' : 'stock-warning' ?>">
                            <?= $product['stock'] == 1 ? 'Dernier disponible' : ($product['stock'] <= 5 ? 'Seulement ' . $product['stock'] . ' restants' : '') ?>
                        </span>
                    <?php endif; ?>
                    
                    <a href="produit-detail.php?id=<?= $product['id'] ?>" class="product-link">
                        <div class="product-image">
                            <img src="/images/products/<?= $product['image_principale'] ?>" alt="<?= htmlspecialchars($product['nom']) ?>" loading="lazy">
                        </div>
                        <div class="product-info">
                            <span class="product-category"><?= !empty($product['categorie_nom']) ? htmlspecialchars($product['categorie_nom']) : 'Non catégorisé' ?></span>
                            <h3><?= htmlspecialchars($product['nom']) ?></h3>
                            <p class="artisan">Artisan: <?= htmlspecialchars($product['nom_atelier']) ?></p>
                            <div class="product-rating">
                                <div class="stars">
                                    <?php
                                    $avgRating = $product['avg_rating'] ?? 0;
                                    $fullStars = floor($avgRating);
                                    $halfStar = ($avgRating - $fullStars) >= 0.5;
                                    $emptyStars = 5 - $fullStars - ($halfStar ? 1 : 0);
                                    for ($i = 0; $i < $fullStars; $i++) echo '<i class="fas fa-star"></i>';
                                    if ($halfStar) echo '<i class="fas fa-star-half-alt"></i>';
                                    for ($i = 0; $i < $emptyStars; $i++) echo '<i class="far fa-star"></i>';
                                    ?>
                                </div>
                                <span class="review-count">(<?= $product['review_count'] ?? 0 ?> avis)</span>
                            </div>
                            <p class="price"><?= number_format($product['prix'], 2, ',', ' ') ?> DHs</p>
                        </div>
                    </a>
                    
                    <div class="product-actions">
                        <form method="post" action="panier.php" style="display:inline;">
                            <input type="hidden" name="add_to_cart" value="1">
                            <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
                            <input type="hidden" name="quantity" value="1">
                            <button type="submit" class="add-to-cart">
                                <i class="fas fa-shopping-cart"></i> Ajouter au panier
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</main>
<?php require_once '../includes/footer.php'; ?> 