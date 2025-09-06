<?php
require_once '../includes/db.php';
require_once '../includes/functions.php';

setlocale(LC_TIME, 'fr_FR.UTF-8');
date_default_timezone_set('Europe/Paris');

$popularProducts = getPopularProducts(12);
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
.products-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 2rem;
}
.products-header h1 {
    font-size: 2.2rem;
    margin: 0;
}
.product-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 2.5rem;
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
        <h1>Produits Populaires</h1>
    </div>
    <div class="product-grid">
        <?php if (empty($popularProducts)): ?>
            <div class="empty-state" style="grid-column:1/-1;">
                <i class="fas fa-box-open"></i>
                <h3>Aucun produit populaire trouvé</h3>
                <p>Essayez d'autres critères ou revenez plus tard.</p>
                <a href="products.php" class="add-to-cart">Voir tous les produits</a>
            </div>
        <?php else: ?>
            <?php foreach ($popularProducts as $product): ?>
                <?php if ($product['stock'] > 0): ?>
                <div class="product-card" tabindex="0" aria-label="Produit <?= htmlspecialchars($product['nom']) ?>">
                    <?php if ($product['stock'] <= 5): ?>
                        <span class="product-badge <?= $product['stock'] <= 3 ? 'stock-danger' : 'stock-warning' ?>">
                            <?= $product['stock'] == 1 ? 'Dernier disponible' : ($product['stock'] <= 5 ? 'Seulement ' . $product['stock'] . ' restants' : '') ?>
                        </span>
                    <?php endif; ?>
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
                        <p class="price"><?= number_format($product['prix'], 2, ',', ' ') ?> €</p>
                        <div class="product-actions">
                            <button class="add-to-cart" data-id="<?= $product['id'] ?>">
                                <i class="fas fa-shopping-cart"></i> Ajouter au panier
                            </button>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</main>
<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.add-to-cart').forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            const productId = this.getAttribute('data-id');
            const button = this;
            button.classList.add('loading');
            button.innerHTML = '<span>Ajout en cours...</span>';
            fetch('add_to_cart.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `product_id=${productId}&quantity=1`
            })
            .then(response => response.json())
            .then(data => {
                button.classList.remove('loading');
                button.innerHTML = '<i class="fas fa-shopping-cart"></i> Ajouter au panier';
                if (data.success) {
                    const cartCount = document.querySelector('.cart-count');
                    if (cartCount) {
                        cartCount.textContent = data.cart_count;
                        cartCount.classList.add('pulse');
                        setTimeout(() => { cartCount.classList.remove('pulse'); }, 500);
                    }
                    showToast('Produit ajouté au panier');
                } else {
                    showToast(data.message || 'Erreur', true);
                }
            })
            .catch(error => {
                button.classList.remove('loading');
                button.innerHTML = '<i class="fas fa-shopping-cart"></i> Ajouter au panier';
                showToast('Une erreur est survenue', true);
            });
        });
    });
    function showToast(message, isError = false) {
        let toast = document.getElementById('toast');
        if (!toast) {
            toast = document.createElement('div');
            toast.id = 'toast';
            toast.className = 'toast';
            document.body.appendChild(toast);
        }
        toast.textContent = message;
        toast.classList.toggle('error', isError);
        toast.classList.add('show');
        setTimeout(() => { toast.classList.remove('show'); }, 3000);
    }
});
</script>
<?php require_once '../includes/footer.php'; ?> 