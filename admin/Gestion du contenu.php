<?php
require_once '../config.php';
require_once 'admin_auth.php';

// Configuration des pages statiques disponibles
$static_pages = [
    'about' => [
        'title' => 'À propos',
        'file' => '../content/about.html'
    ],
    'terms' => [
        'title' => 'Conditions générales',
        'file' => '../content/terms.html'
    ],
    'privacy' => [
        'title' => 'Politique de confidentialité',
        'file' => '../content/privacy.html'
    ],
    'contact' => [
        'title' => 'Contact',
        'file' => '../content/contact.html'
    ],
    'faq' => [
        'title' => 'FAQ',
        'file' => '../content/faq.html'
    ]
];

$page_id = $_GET['page'] ?? 'about';
$current_page = $static_pages[$page_id] ?? $static_pages['about'];

// Sauvegarde du contenu
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['content'])) {
    // Vérifier que le répertoire content existe
    if (!file_exists('../content')) {
        mkdir('../content', 0755, true);
    }
    
    // Sauvegarder le contenu dans le fichier
    file_put_contents($current_page['file'], $_POST['content']);
    
    $_SESSION['success'] = "Contenu sauvegardé avec succès";
    header("Location: gestion_contenu.php?page=$page_id");
    exit;
}

// Charger le contenu actuel
$content = '';
if (file_exists($current_page['file'])) {
    $content = file_get_contents($current_page['file']);
}

include 'header.php';
?>

<div class="container mt-4">
    <h2>Gestion du Contenu Statique</h2>
    
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success"><?= $_SESSION['success'] ?></div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>
    
    <div class="row">
        <div class="col-md-3">
            <div class="list-group">
                <?php foreach ($static_pages as $id => $page): ?>
                    <a href="gestion_contenu.php?page=<?= $id ?>" 
                       class="list-group-item list-group-item-action <?= $id === $page_id ? 'active' : '' ?>">
                        <?= $page['title'] ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        
        <div class="col-md-9">
            <div class="card">
                <div class="card-header">
                    Édition de la page: <?= $current_page['title'] ?>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <div class="form-group">
                            <textarea id="editor" name="content" class="form-control" rows="15"><?= htmlspecialchars($content) ?></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">Enregistrer</button>
                    </form>
                </div>
            </div>
            
            <div class="card mt-3">
                <div class="card-header">
                    Aperçu du contenu
                </div>
                <div class="card-body" id="preview">
                    <?= $content ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- CKEditor pour l'édition riche -->
<script src="https://cdn.ckeditor.com/4.16.2/standard/ckeditor.js"></script>
<script>
    CKEDITOR.replace('editor', {
        toolbar: [
            { name: 'basicstyles', items: ['Bold', 'Italic', 'Underline', 'Strike', '-', 'RemoveFormat'] },
            { name: 'paragraph', items: ['NumberedList', 'BulletedList', '-', 'Blockquote'] },
            { name: 'links', items: ['Link', 'Unlink'] },
            { name: 'insert', items: ['Image', 'Table', 'HorizontalRule'] },
            { name: 'styles', items: ['Styles', 'Format'] },
            { name: 'document', items: ['Source'] }
        ],
        contentsCss: '../css/styles.css',
        filebrowserUploadUrl: 'upload.php',
        filebrowserUploadMethod: 'form',
        height: 300
    });
    
    // Mise à jour de l'aperçu en temps réel
    CKEDITOR.instances.editor.on('change', function() {
        document.getElementById('preview').innerHTML = this.getData();
    });
</script>

<?php include 'footer.php'; ?>