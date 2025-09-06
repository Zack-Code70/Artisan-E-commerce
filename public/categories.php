<?php
require_once '../includes/db.php';
require_once '../includes/functions.php';

$categories = getCategories();
require_once '../includes/header.php';
?>
<style>
:root {
    --primary: #6366f1;
    --primary-dark: #4f46e5;
    --primary-light: #a5b4fc;
    --light: #f8fafc;
    --dark: #1e293b;
    --gray: #64748b;
    --gray-light: #e2e8f0;
    --border-radius: 16px;
    --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.1);
    --shadow-xl: 0 20px 25px -5px rgba(0,0,0,0.1);
    --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

.categories-hero {
    background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
    color: white;
    padding: 4rem 2rem 2.5rem 2rem;
    text-align: center;
    border-radius: var(--border-radius);
    margin-bottom: 2.5rem;
    box-shadow: var(--shadow-xl);
}

.categories-hero h1 {
    font-size: 2.3rem;
    margin-bottom: 0.7rem;
}

.categories-hero p {
    font-size: 1.1rem;
    opacity: 0.95;
}

.categories-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 2rem;
    margin-bottom: 3rem;
}

.product-card {
    background: white;
    border-radius: var(--border-radius);
    box-shadow: var(--shadow-md);
    overflow: hidden;
    display: flex;
    flex-direction: column;
    transition: var(--transition);
    border: 1px solid var(--gray-light);
    position: relative;
    opacity: 0;
    transform: translateY(30px);
}

.product-card.visible {
    opacity: 1;
    transform: translateY(0);
    transition: opacity 0.7s cubic-bezier(0.4,0,0.2,1), transform 0.7s cubic-bezier(0.4,0,0.2,1);
}

.product-card:hover {
    transform: translateY(-8px) scale(1.02);
    box-shadow: var(--shadow-xl);
    border-color: var(--primary-light);
}

.product-image {
    width: 100%;
    height: 180px;
    background: var(--gray-light);
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
}

.product-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: var(--transition);
}

.product-card:hover .product-image img {
    transform: scale(1.08);
}

.product-info {
    padding: 1.5rem;
    flex: 1;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}

.product-info h3 {
    font-size: 1.2rem;
    color: var(--dark);
    margin-bottom: 0.7rem;
}

.product-info p {
    color: var(--gray);
    font-size: 1rem;
    margin-bottom: 1.2rem;
    flex: 1;
}

.add-to-cart {
    background: var(--primary);
    color: white;
    border: none;
    border-radius: 9999px;
    padding: 0.7rem 2rem;
    font-weight: 600;
    font-size: 1rem;
    text-decoration: none;
    transition: var(--transition);
    box-shadow: var(--shadow-md);
    display: inline-block;
    text-align: center;
}

.add-to-cart:hover {
    background: var(--primary-dark);
    transform: translateY(-2px) scale(1.04);
    box-shadow: var(--shadow-xl);
}

.empty-state {
    text-align: center;
    padding: 3rem;
    background: white;
    border-radius: var(--border-radius);
    box-shadow: var(--shadow-md);
    grid-column: 1 / -1;
}

.empty-state i {
    font-size: 3rem;
    color: var(--gray-light);
    margin-bottom: 1.5rem;
}

@media (max-width: 900px) {
    .categories-grid {
        grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
        gap: 1.2rem;
    }
}
@media (max-width: 600px) {
    .categories-hero {
        padding: 2rem 0.5rem 1.5rem 0.5rem;
    }
    .categories-hero h1 {
        font-size: 1.5rem;
    }
    .categories-grid {
        grid-template-columns: 1fr;
        gap: 1rem;
    }
}
</style>

<section class="categories-hero">
    <h1>Nos Catégories</h1>
    <p>Explorez toutes nos catégories et trouvez des créations uniques adaptées à vos envies.</p>
    <form id="categorySearchForm" style="max-width:400px;margin:2rem auto 0;display:flex;gap:1rem;">
        <input type="text" id="categorySearchInput" placeholder="Rechercher une catégorie..." aria-label="Rechercher une catégorie" style="flex:1;padding:0.75rem 1rem;border-radius:8px;border:1px solid #ddd;font-size:1rem;">
    </form>
</section>

<main class="container" style="padding:2rem 0;">
    <div class="categories-grid" id="categoriesGrid">
        <?php if (empty($categories)): ?>
            <div class="empty-state">
                <i class="fas fa-box-open"></i>
                <h3>Aucune catégorie trouvée</h3>
                <p>Essayez d'ajouter des catégories ou revenez plus tard.</p>
                <a href="index.php" class="add-to-cart">Retour à l'accueil</a>
            </div>
        <?php else: ?>
            <?php foreach ($categories as $cat): ?>
                <div class="product-card" tabindex="0" aria-label="Catégorie <?= htmlspecialchars($cat['nom']) ?>" data-category-name="<?= htmlspecialchars(mb_strtolower($cat['nom'])) ?>">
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
        <?php endif; ?>
    </div>
</main>

<script>
// Animate cards on scroll into view
// Uses Intersection Observer for smooth entrance
// Remove if you want no animation

document.addEventListener('DOMContentLoaded', function() {
    const cards = document.querySelectorAll('.product-card');
    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.classList.add('visible');
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.1 });
    cards.forEach(card => observer.observe(card));

    // Category search filter
    const searchInput = document.getElementById('categorySearchInput');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const value = this.value.trim().toLowerCase();
            let anyVisible = false;
            document.querySelectorAll('.product-card[data-category-name]').forEach(card => {
                const name = card.getAttribute('data-category-name');
                if (name.includes(value)) {
                    card.style.display = '';
                    anyVisible = true;
                } else {
                    card.style.display = 'none';
                }
            });
            // Show/hide empty state if needed
            const emptyState = document.querySelector('.empty-state');
            if (emptyState) {
                emptyState.style.display = anyVisible ? 'none' : '';
            }
        });
    }
});
</script>

<?php require_once '../includes/footer.php'; ?> 