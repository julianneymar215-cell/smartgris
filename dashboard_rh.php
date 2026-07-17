<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireRole(['rh']);

$pdo = getPDO();
$societeId = societeIdOrFail();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM employes WHERE societe_id = ?');
$stmt->execute([$societeId]);
$nbEmployes = (int) $stmt->fetchColumn();

$user = currentUser();
$pageTitle = 'Dashboard RH - ' . ($user['societe_nom'] ?? '');
$activeMenu = 'dashboard';
include __DIR__ . '/includes/header.php';
?>

<h1 class="page-title"><?= e($pageTitle) ?></h1>

<div class="row g-4 mb-4">
    <div class="col-md-12">
        <div class="stat-card stat-primary" style="cursor: pointer;" onclick="window.location.href='<?= e(BASE_URL) ?>/employes_enregistres.php';">
            <div class="stat-icon"><i class="bi bi-person-badge"></i></div>
            <div class="stat-info">
                <h3><?= $nbEmployes ?></h3>
                <p><?= e(_t('Employés enregistrés')) ?></p>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white">
        <h5 class="mb-0"><i class="bi bi-briefcase"></i> <?= e(_t('Espace Responsable RH')) ?></h5>
    </div>
    <div class="card-body">
        <p><?= e(_t('Ajoutez des employés, générez des badges et exportez les fiches en PDF.')) ?></p>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(BASE_URL) ?>/employes.php" class="btn btn-primary">
                <i class="bi bi-person-plus"></i> <?= e(_t('Gérer les employés')) ?>
            </a>
            <a href="<?= e(BASE_URL) ?>/rh_pointages.php" class="btn btn-outline-primary">
                <i class="bi bi-calendar-check"></i> <?= e(_t('Rapport de Pointage')) ?>
            </a>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
