<?php
require_once '../includes/db.php';
require_once '../includes/functions.php';


// Set French locale
setlocale(LC_TIME, 'fr_FR.UTF-8');
date_default_timezone_set('Europe/Paris');

// Handle category filter
$category = isset($_GET['category']) && $_GET['category'] !== '' ? (int)$_GET['category'] : 0;

$queryParams = [];
$whereClauses = ["p.stock > 0"]; // Only show available products

if ($category > 0) {
    $whereClauses[] = "p.categorie_id = :category";
    $queryParams[':category'] = $category;
}

$where = !empty($whereClauses) ? 'WHERE ' . implode(' AND ', $whereClauses) : '';

$stmt = $db->prepare("
    SELECT p.*, a.nom_atelier, c.nom as categorie_nom, 
           (SELECT AVG(note) FROM avis WHERE produit_id = p.id) as avg_rating,
           (SELECT COUNT(*) FROM avis WHERE produit_id = p.id) as review_count
    FROM produits p
    JOIN artisans a ON p.artisan_id = a.user_id
    LEFT JOIN categories c ON p.categorie_id = c.id
    $where
    ORDER BY p.created_at DESC
    LIMIT 12
");

$stmt->execute($queryParams);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

$categories = getCategories();
$popularProducts = getPopularProducts();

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
    --shadow-sm: 0 1px 3px rgba(0,0,0,0.12);
    --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.1);
    --shadow-lg: 0 10px 15px -3px rgba(0,0,0,0.1);
    --shadow-xl: 0 20px 25px -5px rgba(0,0,0,0.1);
    --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    --transition-slow: all 0.5s cubic-bezier(0.4, 0, 0.2, 1);
}

html, body {
    overflow-x: hidden;
    box-sizing: border-box;
    height: auto;
    min-height: 0;
    margin: 0;
    padding: 0;
}

body {
    display: block;
    min-height: 0;
}

.main-center {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    /* Remove min-height: 100vh; */
}

/* Hero Section */
.hero {
    width: 100%;
    margin: 0;
    background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
    color: white;
    padding: 2.5rem 1.5rem;
    min-height: 180px;
    text-align: center;
    border-radius: var(--border-radius);
    box-shadow: var(--shadow-lg);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    box-sizing: border-box;
}

.hero::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 0%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, rgba(255,255,255,0) 70%);
    transform: rotate(30deg);
}

.hero h1 {
    font-size: 2.3rem;
    margin-bottom: 1.2rem;
    position: relative;
    animation: fadeInUp 0.8s ease;
}

.hero p {
    font-size: 1.2rem;
    margin-bottom: 0;
    opacity: 0.95;
    position: relative;
    animation: fadeInUp 0.8s ease 0.2s both;
}

.hero .btn {
    background-color: white;
    color: var(--primary-dark);
    padding: 1rem 2.5rem;
    border-radius: 9999px;
    font-weight: 600;
    text-decoration: none;
    transition: var(--transition);
    position: relative;
    animation: fadeInUp 0.8s ease 0.4s both;
    box-shadow: var(--shadow-md);
}

.hero .btn:hover {
    transform: translateY(-5px) scale(1.05);
    box-shadow: var(--shadow-xl);
}

/* Categories Section */
.categories-section {
    margin: 5rem 0;
}

.section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 3rem;
}

.section-title {
    font-size: 2.2rem;
    color: var(--dark);
    margin: 0;
    position: relative;
    display: inline-block;
}

.section-title::after {
    content: '';
    position: absolute;
    left: 0;
    bottom: -0.5rem;
    width: 60px;
    height: 5px;
    background: var(--primary);
    border-radius: 2px;
    transition: var(--transition);
}

.section-title:hover::after {
    width: 100%;
}

.view-all {
    color: var(--primary);
    text-decoration: none;
    font-weight: 600;
    font-size: 1.1rem;
    transition: var(--transition);
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.view-all:hover {
    color: var(--primary-dark);
    transform: translateX(5px);
}

.view-all i {
    transition: var(--transition);
}

.view-all:hover i {
    transform: translateX(3px);
}

.categories-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 2rem;
}

/* Products Section */
.products-section {
    margin: 6rem 0;
}

.product-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 2.5rem;
}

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

.add-to-cart.loading {
    background-color: var(--gray-light);
    pointer-events: none;
}

.add-to-cart.loading::after {
    content: '';
    display: inline-block;
    width: 1rem;
    height: 1rem;
    border: 2px solid white;
    border-radius: 50%;
    border-top-color: transparent;
    animation: spin 0.8s linear infinite;
}

/* Product Link */
.product-link {
    text-decoration: none;
    color: inherit;
    display: block;
    flex: 1;
}

/* Empty State */
.empty-state {
    text-align: center;
    padding: 3rem;
    background: white;
    border-radius: var(--border-radius);
    box-shadow: var(--shadow-sm);
    grid-column: 1 / -1;
}

.empty-state i {
    font-size: 3rem;
    color: var(--gray-light);
    margin-bottom: 1.5rem;
}

.empty-state h3 {
    font-size: 1.5rem;
    color: var(--dark);
    margin-bottom: 1rem;
}

.empty-state p {
    color: var(--gray);
    margin-bottom: 2rem;
}

/* Animations */
@keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateY(20px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes pulse {
    0% {
        transform: scale(1);
    }
    50% {
        transform: scale(1.1);
    }
    100% {
        transform: scale(1);
    }
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

/* Responsive Adjustments */
@media (max-width: 1024px) {
    .hero {
        padding: 6rem 2rem;
    }
    
    .hero h1 {
        font-size: 2.5rem;
    }
    
    .hero p {
        font-size: 1.25rem;
    }
    
    .product-grid, .categories-grid {
        grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    }
}

@media (max-width: 768px) {
    .hero {
        padding: 5rem 1.5rem;
    }
    
    .hero h1 {
        font-size: 2rem;
    }
    
    .hero p {
        font-size: 1.1rem;
    }
    
    .section-title {
        font-size: 1.8rem;
    }
    
    .product-grid, .categories-grid {
        grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
        gap: 1.5rem;
    }
}

@media (max-width: 480px) {
    .hero {
        padding: 4rem 1rem;
    }
    
    .hero h1 {
        font-size: 1.8rem;
    }
    
    .hero p {
        font-size: 1rem;
    }
    
    .section-title {
        font-size: 1.5rem;
    }
    
    .product-grid, .categories-grid {
        grid-template-columns: 1fr;
    }
    
    .section-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 1rem;
    }
}

@media (max-width: 600px) {
    .hero {
        max-width: 100vw;
        width: 100vw;
        padding: 1.2rem 0 1.2rem 0;
        min-height: 140px;
    }
    .hero h1 {
        font-size: 1.3rem;
    }
    .hero p {
        font-size: 1rem;
    }
}

@media (max-width: 800px) {
    .hero {
        width: 100vw;
        padding: 1rem 0.5rem;
        min-height: 100px;
    }
}

.main-container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 0 1.5rem;
}
</style>

<body>
  <div class="main-center">
    <section class="hero">
      <h1>Découvrez des Créations Uniques d'Artisans Locaux</h1>
      <p>Soutenez l'artisanat marocain avec des pièces faites main et de qualité</p>
    </section>
  </div>

<!-- Categories Section -->
<section class="categories-section" id="categories">
    <div class="section-header">
        <h2 class="section-title">Nos Catégories</h2>
        <a href="categories.php" class="view-all">Voir toutes les catégories <i class="fas fa-arrow-right"></i></a>
    </div>
    
    <div class="categories-grid">
        <?php foreach ($categories as $cat): ?>
            <div class="product-card" tabindex="0" aria-label="Catégorie <?= htmlspecialchars($cat['nom']) ?>">
                <div class="product-image">
                    <img src="/images/categories/<?= $cat['image'] ?? 'default-category.jpg' ?>" alt="<?= htmlspecialchars($cat['nom']) ?>" loading="lazy">
                </div>
                <div class="product-info">
                    <h3><?= htmlspecialchars($cat['nom']) ?></h3>
                    <p class="artisan"><?= htmlspecialchars($cat['description'] ?? 'Découvrez nos produits dans cette catégorie') ?></p>
                    <a href="products.php?category=<?= $cat['id'] ?>" class="add-to-cart" aria-label="Voir les produits de la catégorie <?= htmlspecialchars($cat['nom']) ?>">Explorer</a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<!-- Products Section -->
<section class="products-section" id="products">
    <div class="section-header">
        <h2 class="section-title">Nos Produits Disponibles</h2>
        <a href="products.php" class="view-all">Voir tous les produits <i class="fas fa-arrow-right"></i></a>
    </div>
    
    <div class="product-grid">
        <?php if (empty($products)): ?>
            <div class="empty-state">
                <i class="fas fa-box-open"></i>
                <h3>Aucun produit disponible</h3>
                <p>Nous n'avons actuellement aucun produit en stock dans cette catégorie.</p>
                <a href="/artisan-ecommerce/public/products.php" class="add-to-cart">Voir tous les produits</a>
            </div>
        <?php else: ?>
            <?php foreach ($products as $product): ?>
                <div class="product-card">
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
                            <p class="artisan"><?= htmlspecialchars($product['nom_atelier']) ?></p>
                            
                            <div class="product-rating">
                                <div class="stars">
                                    <?php
                                    $avgRating = $product['avg_rating'] ?? 0;
                                    $fullStars = floor($avgRating);
                                    $halfStar = ($avgRating - $fullStars) >= 0.5;
                                    $emptyStars = 5 - $fullStars - ($halfStar ? 1 : 0);
                                    
                                    for ($i = 0; $i < $fullStars; $i++) {
                                        echo '<i class="fas fa-star"></i>';
                                    }
                                    if ($halfStar) {
                                        echo '<i class="fas fa-star-half-alt"></i>';
                                    }
                                    for ($i = 0; $i < $emptyStars; $i++) {
                                        echo '<i class="far fa-star"></i>';
                                    }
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
</section>

<!-- Popular Products Section -->
<section class="products-section">
    <div class="section-header">
        <h2 class="section-title">Produits Populaires</h2>
        <a href="products.php?sort=popular" class="view-all">Voir tous les populaires <i class="fas fa-arrow-right"></i></a>
    </div>
    
    <div class="product-grid">
        <?php foreach ($popularProducts as $product): ?>
            <?php if ($product['stock'] > 0): ?>
                <div class="product-card">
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
                            <p class="artisan"><?= htmlspecialchars($product['nom_atelier']) ?></p>
                            
                            <div class="product-rating">
                                <div class="stars">
                                    <?php
                                    $avgRating = $product['avg_rating'] ?? 0;
                                    $fullStars = floor($avgRating);
                                    $halfStar = ($avgRating - $fullStars) >= 0.5;
                                    $emptyStars = 5 - $fullStars - ($halfStar ? 1 : 0);
                                    
                                    for ($i = 0; $i < $fullStars; $i++) {
                                        echo '<i class="fas fa-star"></i>';
                                    }
                                    if ($halfStar) {
                                        echo '<i class="fas fa-star-half-alt"></i>';
                                    }
                                    for ($i = 0; $i < $emptyStars; $i++) {
                                        echo '<i class="far fa-star"></i>';
                                    }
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
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
</section>

<!-- Loading Overlay -->
<div class="loading-overlay" id="loadingOverlay">
    <div class="loading-spinner"></div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Smooth scrolling for anchor links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function(e) {
            e.preventDefault();
            
            const targetId = this.getAttribute('href');
            if (targetId === '#') return;
            
            const targetElement = document.querySelector(targetId);
            if (targetElement) {
                window.scrollTo({
                    top: targetElement.offsetTop - 100,
                    behavior: 'smooth'
                });
            }
        });
    });
    
    // Add animation to cards when they come into view
    const observerOptions = {
        threshold: 0.1
    };
    
    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.style.opacity = 1;
                entry.target.style.transform = 'translateY(0)';
            }
        });
    }, observerOptions);
    
    document.querySelectorAll('.product-card').forEach(card => {
        card.style.opacity = 0;
        card.style.transform = 'translateY(20px)';
        card.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
        observer.observe(card);
    });
});

// Simplified form handling - let the form submit normally
document.getElementById('searchForm').addEventListener('submit', function(e) {
    // No need to modify the form submission
});
</script>

<?php require_once '../includes/footer.php'; ?>
</body>