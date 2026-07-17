<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireRole(['super_admin']);

$pdo = getPDO();

$nbSocietes = (int) $pdo->query('SELECT COUNT(*) FROM societes')->fetchColumn();
$nbAdmins = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
$nbEmployes = (int) $pdo->query('SELECT COUNT(*) FROM employes')->fetchColumn();

$pageTitle = _t('Dashboard Super Admin');
$activeMenu = 'dashboard';
include __DIR__ . '/includes/header.php';
?>

<h1 class="page-title"><?= e($pageTitle) ?></h1>

<div class="row g-4 mb-4">
    <div class="col-md-4">
        <div class="stat-card stat-primary">
            <div class="stat-icon"><i class="bi bi-building"></i></div>
            <div class="stat-info">
                <h3><?= $nbSocietes ?></h3>
                <p><?= e(_t('Sociétés')) ?></p>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card stat-success">
            <div class="stat-icon"><i class="bi bi-shield-lock"></i></div>
            <div class="stat-info">
                <h3><?= $nbAdmins ?></h3>
                <p><?= e(_t('Admins Société')) ?></p>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card stat-warning">
            <div class="stat-icon"><i class="bi bi-people"></i></div>
            <div class="stat-info">
                <h3><?= $nbEmployes ?></h3>
                <p><?= e(_t('Employés')) ?></p>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white">
        <h5 class="mb-0"><i class="bi bi-info-circle"></i> <?= e(_t('Bienvenue Super Admin')) ?></h5>
    </div>
    <div class="card-body">
        <p><?= e(_t('Gérez l\'ensemble des sociétés, créez des administrateurs et supervisez la plateforme.')) ?></p>
        <a href="<?= e(BASE_URL) ?>/societes.php" class="btn btn-primary">
            <i class="bi bi-building-add"></i> <?= e(_t('Gérer les sociétés')) ?>
        </a>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
