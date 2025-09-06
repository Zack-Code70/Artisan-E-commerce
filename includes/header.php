
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Artisans Créateurs - Plateforme e-commerce</title>
    <link href="/artisan-ecommerce/assets/css/style.css?v=1.0" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <header>
        <div class="container">
            <div class="logo">
                <a href="/public/index.php">Artisans Créateurs</a>
            </div>
            <div class="search-bar">
                <form action="/public/index.php" method="get">
                    <input type="text" name="search" placeholder="Rechercher un produit...">
                    <button type="submit"><i class="fas fa-search"></i></button>
                </form>
            </div>
            <nav>
                <ul>
                    <li><a href="/artisan-ecommerce/public/index.php">Accueil</a></li>
                    <li><a href="/artisan-ecommerce/public/blog.php">Blog</a></li>
                    <li><a href="/artisan-ecommerce/public/contact.php">Contact</a></li>
                  
                    <?php if (isClient()): ?>
                        <li><a href="/artisan-ecommerce/public/compte.php">Mon compte</a></li>
                        <li><a href="/artisan-ecommerce/public/panier.php"><i class="fas fa-shopping-cart"></i></a></li>
                        <li><a href="/artisan-ecommerce/includes/logout.php">Déconnexion</a></li>
                   <?php elseif (isArtisan()): ?>
    <li class="artisan-nav"><a href="/artisan-ecommerce/artisan/dashboard.php"><i class="fas fa-tachometer-alt"></i> Tableau de bord</a></li>
    <li class="artisan-nav"><a href="/artisan-ecommerce/artisan/profil/profil.php"><i class="fas fa-user-circle"></i> Mon profil</a></li>
    <li class="artisan-nav"><a href="/artisan-ecommerce/artisan/commandes/gestion-commandes.php"><i class="fas fa-clipboard-list"></i> Commandes</a></li>
    <li class="artisan-nav"><a href="/artisan-ecommerce/artisan/produits/gestion-produits.php"><i class="fas fa-box"></i> Produits</a></li>
      <li class="artisan-nav"><a href="\artisan-ecommerce\artisan\produits\gestion_categories.php"><i class="fas fa-box"></i> categories</a></li>
    <li class="artisan-nav"><a href="/artisan-ecommerce/artisan/messages/index.php"><i class="fas fa-envelope"></i> Messages</a></li>
    <li><a href="/artisan-ecommerce/includes/logout.php"><i class="fas fa-sign-out-alt"></i> Déconnexion</a></li>
                    <?php elseif (isAdmin()): ?>
                        <li><a href="/artisan-ecommerce/admin/dashboard.php">Admin</a></li>
                        <li><a href="/artisan-ecommerce/includes/logout.php">Déconnexion</a></li>
                    <?php else: ?>
                        <li><a href="/artisan-ecommerce/public/login.php">Connexion</a></li>
                        <li><a href="/artisan-ecommerce/public/register.php">Inscription</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>
    </header>
    <main class="container">