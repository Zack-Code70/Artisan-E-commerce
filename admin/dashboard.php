<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

if (!isAdmin()) {
    header('Location: /public/login.php');
    exit;
}

// Statistiques principales
try {
    $stats = [
        'total_users' => $db->query("SELECT COUNT(*) FROM users")->fetchColumn(),
        'total_artisans' => $db->query("SELECT COUNT(*) FROM artisans")->fetchColumn(),
        'total_products' => $db->query("SELECT COUNT(*) FROM produits")->fetchColumn(),
        'total_orders' => $db->query("SELECT COUNT(*) FROM commandes")->fetchColumn(),
        'monthly_revenue' => $db->query("SELECT SUM(total) FROM commandes WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn(),
        'active_users' => $db->query("SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn(),
        'recent_orders' => $db->query("SELECT c.id, u.username, c.total, c.statut FROM commandes c JOIN users u ON c.user_id = u.id ORDER BY c.created_at DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC)
    ];
} catch(PDOException $e) {
    die("Erreur de base de données : " . $e->getMessage());
}

// Revenus des 30 derniers jours
$revenues = [];
$labels = [];
setlocale(LC_TIME, 'fr_FR.UTF-8');
for ($i = 29; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $labels[] = strftime('%d %b', strtotime($date));
    $stmt = $db->prepare("SELECT SUM(total) as total FROM commandes WHERE DATE(created_at) = :date");
    $stmt->execute([':date' => $date]);
    $revenues[] = (float)($stmt->fetchColumn() ?: 0);
}

// Activité récente dynamique
$recentActivities = [];

// Nouveaux utilisateurs
$stmt = $db->query("SELECT 'user' AS type, username, created_at FROM users ORDER BY created_at DESC LIMIT 3");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $recentActivities[] = [
        'type' => 'user',
        'label' => "<strong>Nouvel utilisateur</strong> inscrit : <b>{$row['username']}</b>",
        'time' => $row['created_at'],
        'icon' => 'fa-user-plus',
        'color' => 'bg-primary'
    ];
}
// Nouvelles commandes
$stmt = $db->query("SELECT 'order' AS type, id, created_at FROM commandes ORDER BY created_at DESC LIMIT 3");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $recentActivities[] = [
        'type' => 'order',
        'label' => "<strong>Nouvelle commande</strong> #{$row['id']}",
        'time' => $row['created_at'],
        'icon' => 'fa-shopping-cart',
        'color' => 'bg-success'
    ];
}
// Nouveaux produits
$stmt = $db->query("SELECT 'product' AS type, nom, created_at FROM produits ORDER BY created_at DESC LIMIT 2");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $recentActivities[] = [
        'type' => 'product',
        'label' => "<strong>Nouveau produit</strong> ajouté : <b>{$row['nom']}</b>",
        'time' => $row['created_at'],
        'icon' => 'fa-box',
        'color' => 'bg-info'
    ];
}
// Nouvelles catégories
$stmt = $db->query("SELECT 'category' AS type, nom, created_at FROM categories ORDER BY created_at DESC LIMIT 2");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $recentActivities[] = [
        'type' => 'category',
        'label' => "<strong>Nouvelle catégorie</strong> créée : <b>{$row['nom']}</b>",
        'time' => $row['created_at'],
        'icon' => 'fa-tag',
        'color' => 'bg-warning'
    ];
}
// Tri et limitation
usort($recentActivities, function($a, $b) { return strtotime($b['time']) - strtotime($a['time']); });
$recentActivities = array_slice($recentActivities, 0, 8);

// Helper: "il y a ..." en français
function timeAgoFr($datetime) {
    $time = strtotime($datetime);
    $diff = time() - $time;
    if ($diff < 60) return "il y a $diff secondes";
    $mins = floor($diff / 60);
    if ($mins < 60) return "il y a $mins minute" . ($mins > 1 ? "s" : "");
    $hours = floor($mins / 60);
    if ($hours < 24) return "il y a $hours heure" . ($hours > 1 ? "s" : "");
    $days = floor($hours / 24);
    if ($days < 7) return "il y a $days jour" . ($days > 1 ? "s" : "");
    return strftime('%d %b %Y', $time);
}

$pageTitle = "Tableau de bord administrateur";
require_once '../includes/header.php';
?>

<style>
:root {
    --primary: #6366f1;
    --primary-light: #a5b4fc;
    --primary-dark: #4f46e5;
    --success: #10b981;
    --info: #3b82f6;
    --warning: #f59e0b;
    --danger: #ef4444;
    --light: #f8fafc;
    --dark: #1e293b;
    --gray: #64748b;
    --gray-light: #e2e8f0;
    --border-radius: 12px;
    --card-shadow: 0 1px 3px rgba(0,0,0,0.12), 0 1px 2px rgba(0,0,0,0.24);
    --card-shadow-hover: 0 14px 28px rgba(0,0,0,0.12), 0 10px 10px rgba(0,0,0,0.08);
    --transition: all 0.3s cubic-bezier(.25,.8,.25,1);
}
body {
    background-color: #f1f5f9;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    color: var(--dark);
    min-height: 100vh;
}
.container-fluid {
    max-width: 1400px;
    margin: 0 auto;
}
.dashboard-header {
    background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
    color: white;
    border-radius: var(--border-radius);
    padding: 2rem;
    margin-bottom: 2rem;
    box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1), 0 2px 4px -1px rgba(0,0,0,0.06);
    position: relative;
    overflow: hidden;
}
.dashboard-header::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 100%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, rgba(255,255,255,0) 70%);
    transform: rotate(30deg);
}
.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 1.5rem;
    margin-bottom: 2rem;
}
.stat-card {
    background: rgba(255,255,255,0.95);
    border-radius: var(--border-radius);
    box-shadow: var(--card-shadow);
    padding: 1.5rem;
    transition: var(--transition);
    position: relative;
    overflow: hidden;
    border-left: 4px solid;
}
.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: var(--card-shadow-hover);
}
.stat-card.primary { border-left-color: var(--primary); }
.stat-card.success { border-left-color: var(--success); }
.stat-card.info { border-left-color: var(--info); }
.stat-card.warning { border-left-color: var(--warning); }
.stat-card.danger { border-left-color: var(--danger); }
.stat-icon {
    width: 48px; height: 48px; border-radius: 50%; display: flex; align-items: center; justify-content: center;
    font-size: 1.25rem; margin-bottom: 1rem; color: white;
}
.stat-icon.primary { background-color: var(--primary); }
.stat-icon.success { background-color: var(--success); }
.stat-icon.info { background-color: var(--info); }
.stat-icon.warning { background-color: var(--warning); }
.stat-icon.danger { background-color: var(--danger); }
.stat-value {
    font-size: 1.75rem; font-weight: 700; margin-bottom: 0.25rem;
    background: linear-gradient(to right, var(--dark), var(--gray));
    -webkit-background-clip: text; background-clip: text; color: transparent;
}
.stat-label { font-size: 0.875rem; color: var(--gray); margin-bottom: 1rem; }
.stat-trend {
    display: inline-flex; align-items: center; font-size: 0.75rem; font-weight: 500;
    padding: 0.25rem 0.5rem; border-radius: 9999px;
}
.trend-up { background-color: rgba(16,185,129,0.1); color: var(--success); }
.trend-down { background-color: rgba(239,68,68,0.1); color: var(--danger); }
.dashboard-card {
    background: rgba(255,255,255,0.97);
    border-radius: var(--border-radius);
    box-shadow: var(--card-shadow);
    margin-bottom: 2rem;
    overflow: hidden;
    transition: var(--transition);
}
.dashboard-card:hover { box-shadow: var(--card-shadow-hover); }
.dashboard-card-header {
    padding: 1.25rem 1.5rem; border-bottom: 1px solid var(--gray-light);
    display: flex; justify-content: space-between; align-items: center;
}
.dashboard-card-title { font-size: 1.125rem; font-weight: 600; margin: 0; color: var(--dark); }
.orders-table { width: 100%; border-collapse: collapse; }
.orders-table th {
    padding: 1rem; text-align: left; font-size: 0.75rem; font-weight: 600; color: var(--gray);
    text-transform: uppercase; letter-spacing: 0.05em; background-color: var(--light);
}
.orders-table td { padding: 1rem; border-bottom: 1px solid var(--gray-light); vertical-align: middle; }
.orders-table tr:last-child td { border-bottom: none; }
.orders-table tr:hover td { background-color: rgba(99,102,241,0.05); }
.status-badge {
    display: inline-flex; align-items: center; padding: 0.35rem 0.75rem; border-radius: 9999px;
    font-size: 0.75rem; font-weight: 600; text-transform: capitalize;
}
.badge-warning { background-color: rgba(245,158,11,0.1); color: var(--warning); }
.badge-success { background-color: rgba(16,185,129,0.1); color: var(--success); }
.badge-primary { background-color: rgba(99,102,241,0.1); color: var(--primary-dark); }
.badge-info { background-color: rgba(59,130,246,0.1); color: var(--info-dark); }
.badge-danger { background-color: rgba(239,68,68,0.1); color: var(--danger); }
.quick-actions {
    display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;
}
.action-card {
    background: rgba(255,255,255,0.98);
    border-radius: var(--border-radius);
    box-shadow: var(--card-shadow);
    padding: 1.5rem; transition: var(--transition); text-align: center; cursor: pointer;
}
.action-card:hover { transform: translateY(-5px); box-shadow: var(--card-shadow-hover); }
.action-card i { font-size: 1.75rem; margin-bottom: 1rem; display: inline-block; }
.action-card.primary i { color: var(--primary); }
.action-card.success i { color: var(--success); }
.action-card.info i { color: var(--info); }
.action-card.warning i { color: var(--warning); }
.action-title { font-size: 0.875rem; font-weight: 600; margin-bottom: 0.5rem; color: var(--dark); }
.action-desc { font-size: 0.75rem; color: var(--gray); }
.chart-container { height: 300px; width: 100%; position: relative; }
.activity-item { display: flex; margin-bottom: 1rem; }
.avatar { width: 36px; height: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 0.875rem; flex-shrink: 0; }
.stat-card-link {
    text-decoration: none;
    color: inherit;
    display: block;
    transition: box-shadow 0.2s;
}
.stat-card-link:focus .stat-card,
.stat-card-link:hover .stat-card {
    box-shadow: var(--card-shadow-hover);
    outline: none;
}
@media (max-width: 1024px) { .stats-grid { grid-template-columns: repeat(2, 1fr); } .quick-actions { grid-template-columns: 1fr; } }
@media (max-width: 640px) { .stats-grid { grid-template-columns: 1fr; } .dashboard-header { padding: 1.5rem; } .dashboard-card-header { flex-direction: column; align-items: flex-start; gap: 0.5rem; } }
</style>

<div class="container-fluid px-4 py-4">
    <div class="dashboard-header fade-in">
        <div>
            <h1 class="mb-1 text-white"><?= $pageTitle ?></h1>
            <p class="mb-0 text-white text-opacity-80">Vue d'ensemble des activités et statistiques de la plateforme</p>
        </div>
    </div>
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show fade-in glass-card" role="alert">
            <div class="d-flex align-items-center">
                <i class="fas fa-check-circle me-2"></i>
                <div><?= $_SESSION['success'] ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
            </div>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>
    <div class="stats-grid">
        <a href="gestion_utilisateurs.php" class="stat-card-link">
            <div class="stat-card primary fade-in" style="animation-delay: 0.1s">
                <div class="stat-icon primary"><i class="fas fa-users"></i></div>
                <h3 class="stat-value"><?= $stats['total_users'] ?></h3>
                <p class="stat-label">Utilisateurs inscrits</p>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="stat-trend trend-up"><i class="fas fa-arrow-up me-1"></i> 12%</span>
                </div>
            </div>
        </a>
        <a href="gestion_utilisateurs.php?role=artisan" class="stat-card-link">
            <div class="stat-card success fade-in" style="animation-delay: 0.2s">
                <div class="stat-icon success"><i class="fas fa-hammer"></i></div>
                <h3 class="stat-value"><?= $stats['total_artisans'] ?></h3>
                <p class="stat-label">Artisans</p>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="stat-trend trend-up"><i class="fas fa-arrow-up me-1"></i> 8%</span>
                </div>
            </div>
        </a>
        <a href="gestion-produits.php" class="stat-card-link">
            <div class="stat-card info fade-in" style="animation-delay: 0.3s">
                <div class="stat-icon info"><i class="fas fa-boxes"></i></div>
                <h3 class="stat-value"><?= $stats['total_products'] ?></h3>
                <p class="stat-label">Produits</p>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="stat-trend trend-up"><i class="fas fa-arrow-up me-1"></i> 15%</span>
                </div>
            </div>
        </a>
        <a href="gestion_commandes.php" class="stat-card-link">
            <div class="stat-card warning fade-in" style="animation-delay: 0.4s">
                <div class="stat-icon warning"><i class="fas fa-shopping-cart"></i></div>
                <h3 class="stat-value"><?= $stats['total_orders'] ?></h3>
                <p class="stat-label">Commandes</p>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="stat-trend trend-down"><i class="fas fa-arrow-down me-1"></i> 3%</span>
                </div>
            </div>
        </a>
    </div>
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="dashboard-card fade-in">
                <div class="dashboard-card-header">
                    <h3 class="dashboard-card-title">Commandes récentes</h3>
                    <a href="gestion_commandes.php" class="btn btn-sm btn-outline-primary ripple">Voir tout <i class="fas fa-chevron-right ms-1"></i></a>
                </div>
                <div class="table-responsive">
                    <table class="orders-table">
                        <thead>
                            <tr><th>ID</th><th>Client</th><th>Total</th><th>Statut</th><th>Actions</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($stats['recent_orders'] as $order): ?>
                            <tr class="fade-in">
                                <td class="fw-bold">#<?= $order['id'] ?></td>
                                <td><?= htmlspecialchars($order['username']) ?></td>
                                <td><?= number_format($order['total'], 2, ',', ' ') ?> DHs</td>
                                <td><span class="status-badge badge-<?= $order['statut'] === 'en attente' ? 'warning' : ($order['statut'] === 'payée' ? 'success' : ($order['statut'] === 'expédiée' ? 'primary' : ($order['statut'] === 'livrée' ? 'info' : 'danger'))) ?>"><?= ucfirst($order['statut']) ?></span></td>
                                <td><a href="gestion_commandes.php?action=view&id=<?= $order['id'] ?>" class="btn btn-sm btn-outline-secondary ripple" title="Voir les détails" data-bs-toggle="tooltip"><i class="fas fa-eye"></i></a></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="dashboard-card fade-in" style="animation-delay: 0.2s">
                <div class="dashboard-card-header">
                    <h3 class="dashboard-card-title">Revenus des 30 derniers jours</h3>
                    <span class="badge bg-primary" style="font-size:1.1rem;">
                        <?= number_format($stats['monthly_revenue'], 2, ',', ' ') ?> DHs
                    </span>
                </div>
                <div class="p-4">
                    <div style="margin-bottom:1rem;">
                        <span class="text-success" style="font-weight:600;">+8% <i class="fas fa-arrow-up"></i></span>
                        <span class="text-muted">par rapport au mois précédent</span>
                    </div>
                    <div class="chart-container">
                        <canvas id="revenueChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="dashboard-card fade-in" style="animation-delay: 0.1s">
                <div class="dashboard-card-header">
                    <h3 class="dashboard-card-title">Actions rapides</h3>
                </div>
                <div class="p-4">
                    <div class="quick-actions">
                        <a href="gestion_utilisateurs.php?action=add" class="action-card primary ripple"><i class="fas fa-user-plus"></i><h4 class="action-title">Ajouter un utilisateur</h4><p class="action-desc">Créer un nouveau compte utilisateur</p></a>
                        <a href="gestion_categories.php?action=add" class="action-card success ripple"><i class="fas fa-tag"></i><h4 class="action-title">Ajouter une catégorie</h4><p class="action-desc">Créer une nouvelle catégorie de produits</p></a>
                        <a href="gestion_contenu.php" class="action-card info ripple"><i class="fas fa-file-alt"></i><h4 class="action-title">Modifier le contenu</h4><p class="action-desc">Gérer le contenu du site</p></a>
                        <a href="gestion-produits.php" class="action-card warning ripple"><i class="fas fa-box-open"></i><h4 class="action-title">Ajouter un produit</h4><p class="action-desc">Ajouter un nouveau produit au catalogue</p></a>
                    </div>
                </div>
            </div>
            <div class="dashboard-card fade-in" style="animation-delay: 0.3s">
                <div class="dashboard-card-header">
                    <h3 class="dashboard-card-title">Activité récente (<?= count($recentActivities) ?>)</h3>
                </div>
                <div class="p-4">
                    <div class="activity-feed">
                        <?php foreach ($recentActivities as $activity): ?>
                            <div class="activity-item">
                                <div class="avatar <?= $activity['color'] ?>">
                                    <i class="fas <?= $activity['icon'] ?>"></i>
                                </div>
                                <div class="flex-grow-1 ms-3">
                                    <p class="mb-0 small"><?= $activity['label'] ?></p>
                                    <p class="text-muted small mb-0"><?= timeAgoFr($activity['time']) ?></p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    const revenueLabels = <?= json_encode($labels) ?>;
    const revenueData = <?= json_encode($revenues) ?>;
</script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('revenueChart').getContext('2d');
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: revenueLabels,
            datasets: [{
                label: 'Revenus (DHs)',
                data: revenueData,
                backgroundColor: 'rgba(99, 102, 241, 0.1)',
                borderColor: 'rgba(99, 102, 241, 1)',
                borderWidth: 2,
                tension: 0.4,
                fill: true,
                pointBackgroundColor: 'rgba(99, 102, 241, 1)',
                pointRadius: 4,
                pointHoverRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: 'rgba(30, 41, 59, 0.95)',
                    titleColor: '#f8fafc',
                    bodyColor: '#f8fafc',
                    borderColor: 'rgba(148, 163, 184, 0.1)',
                    borderWidth: 1,
                    padding: 12,
                    usePointStyle: true,
                    callbacks: {
                        label: function(context) {
                            return ' ' + context.parsed.y + ' DHs';
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: {
                        color: 'rgba(226, 232, 240, 0.5)',
                        drawBorder: false
                    },
                    ticks: {
                        callback: function(value) {
                            return value + ' DHs';
                        }
                    }
                },
                x: {
                    grid: {
                        display: false,
                        drawBorder: false
                    }
                }
            }
        }
    });
});
</script>
<?php require_once '../includes/footer.php'; ?>
