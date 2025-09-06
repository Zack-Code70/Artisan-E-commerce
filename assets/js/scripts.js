// Fonctionnalités générales
document.addEventListener('DOMContentLoaded', function() {
    // Menu responsive
    const menuToggle = document.createElement('div');
    menuToggle.className = 'menu-toggle';
    menuToggle.innerHTML = '<i class="fas fa-bars"></i>';
    document.querySelector('header .container').appendChild(menuToggle);
    
    menuToggle.addEventListener('click', function() {
        document.querySelector('nav ul').classList.toggle('active');
    });
    
    // Système d'onglets
    const tabs = document.querySelectorAll('.account-nav a');
    if (tabs.length > 0) {
        tabs.forEach(tab => {
            tab.addEventListener('click', function(e) {
                e.preventDefault();
                const target = this.getAttribute('href').substring(1);
                
                // Masquer tous les contenus d'onglets
                document.querySelectorAll('.tab-content').forEach(content => {
                    content.classList.remove('active');
                });
                
                // Désactiver tous les onglets
                document.querySelectorAll('.account-nav li').forEach(li => {
                    li.classList.remove('active');
                });
                
                // Activer l'onglet courant
                this.parentElement.classList.add('active');
                
                // Afficher le contenu cible
                document.getElementById(target).classList.add('active');
            });
        });
    }
    
    // Système de notation
    const ratingStars = document.querySelectorAll('.rating-input i');
    if (ratingStars.length > 0) {
        ratingStars.forEach(star => {
            star.addEventListener('click', function() {
                const rating = parseInt(this.getAttribute('data-rating'));
                const ratingInput = document.getElementById('rating-value');
                
                // Mettre à jour l'affichage des étoiles
                ratingStars.forEach((s, index) => {
                    if (index < rating) {
                        s.classList.remove('far');
                        s.classList.add('fas');
                    } else {
                        s.classList.remove('fas');
                        s.classList.add('far');
                    }
                });
                
                // Mettre à jour la valeur cachée
                ratingInput.value = rating;
            });
        });
    }
    
    // Quantité des produits
    const minusButtons = document.querySelectorAll('.quantity .minus');
    const plusButtons = document.querySelectorAll('.quantity .plus');
    
    minusButtons.forEach(button => {
        button.addEventListener('click', function() {
            const input = this.nextElementSibling;
            if (parseInt(input.value) > parseInt(input.getAttribute('min'))) {
                input.value = parseInt(input.value) - 1;
            }
        });
    });
    
    plusButtons.forEach(button => {
        button.addEventListener('click', function() {
            const input = this.previousElementSibling;
            if (parseInt(input.value) < parseInt(input.getAttribute('max'))) {
                input.value = parseInt(input.value) + 1;
            }
        });
    });
    
    // Ajout au panier
    const addToCartButtons = document.querySelectorAll('.add-to-cart, .add-to-cart-btn');
    addToCartButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            if (this.tagName === 'FORM') {
                e.preventDefault();
                const form = this;
                const productId = form.querySelector('input[name="product_id"]').value;
                const quantity = form.querySelector('input[name="quantity"]').value;
                
                addToCart(productId, quantity);
            } else {
                const productId = this.getAttribute('data-id');
                addToCart(productId, 1);
            }
        });
    });
    
    function addToCart(productId, quantity) {
        // Envoyer une requête AJAX ou gérer via session
        fetch('/includes/add_to_cart.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                product_id: productId,
                quantity: quantity
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Mettre à jour le compteur du panier
                const cartCount = document.querySelector('.fa-shopping-cart + span') || document.createElement('span');
                cartCount.textContent = data.cart_count;
                if (!document.querySelector('.fa-shopping-cart + span')) {
                    document.querySelector('.fa-shopping-cart').after(cartCount);
                }
                
                // Afficher une notification
                alert('Produit ajouté au panier');
            } else {
                alert('Erreur: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
        });
    }
    
    // Galerie d'images produit
    const thumbnails = document.querySelectorAll('.thumbnail-images img');
    const mainImage = document.querySelector('.main-image img');
    
    if (thumbnails.length > 0 && mainImage) {
        thumbnails.forEach(thumbnail => {
            thumbnail.addEventListener('click', function() {
                mainImage.src = this.src;
            });
        });
    }
});


// Force hard reload when logging out
document.querySelectorAll('.logout-link').forEach(link => {
    link.addEventListener('click', function(e) {
        if(confirm('Êtes-vous sûr de vouloir vous déconnecter?')) {
            // Add cache-buster and force reload
            window.location.href = this.href + '?nocache=' + new Date().getTime();
        } else {
            e.preventDefault();
        }
    });
});