<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireRole(['admin']);

$pdo = getPDO();
$societeId = societeIdOrFail();

$user = currentUser();
$pageTitle = _t('Dashboard Admin') . ' - ' . ($user['societe_nom'] ?? '');
$activeMenu = 'dashboard';
include __DIR__ . '/includes/header.php';
?>

<style>
    /* Custom ERP styling for Admin Dashboard Action Cards */
    .erp-action-card {
        text-decoration: none !important;
        display: block;
        background: var(--bg-card);
        border: 1px solid var(--border-color);
        border-radius: 16px;
        box-shadow: var(--card-shadow);
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        position: relative;
        overflow: hidden;
        border-top: 4px solid var(--accent-color);
    }
    .erp-action-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 12px 20px -8px rgba(0, 0, 0, 0.15);
        border-color: var(--accent-color);
    }
    .erp-action-icon {
        width: 56px;
        height: 56px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.6rem;
        transition: all 0.3s ease;
        background: rgba(var(--accent-rgb), 0.1);
        color: var(--accent-color);
    }
    .erp-action-card:hover .erp-action-icon {
        transform: scale(1.1) rotate(5deg);
        background: var(--accent-color);
        color: #fff;
    }
    
    .color-rh { --accent-color: #3b82f6; --accent-rgb: 59, 130, 246; }
    .color-pointeur { --accent-color: #10b981; --accent-rgb: 16, 185, 129; }
    .color-magasinier { --accent-color: #f59e0b; --accent-rgb: 245, 158, 11; }
    .color-stationnaire { --accent-color: #8b5cf6; --accent-rgb: 139, 92, 246; }

    .erp-card {
        background: var(--bg-card);
        border: 1px solid var(--border-color);
        border-radius: 14px;
        box-shadow: var(--card-shadow);
        transition: all 0.2s ease;
    }
    .erp-card-header {
        background: transparent;
        border-bottom: 1px solid var(--border-color);
        padding: 1.25rem 1.5rem;
    }
</style>

<h1 class="page-title"><?= e($pageTitle) ?></h1>

<div class="container-fluid px-4 py-4">
    <!-- Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <p class="text-muted mb-0"><?= e(_t('Bienvenue sur le tableau de bord d\'administration de la société')) ?> <strong><?= e($user['societe_nom'] ?? _t('Ma société')) ?></strong>.</p>
        </div>
    </div>

    <!-- Action Buttons Grid -->
    <div class="row g-3 mb-4">
        <!-- Responsable RH -->
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="<?= e(BASE_URL) ?>/voir_rh.php" class="card erp-action-card color-rh p-4 h-100">
                <div class="d-flex flex-column h-100 justify-content-between">
                    <div class="erp-action-icon mb-3">
                        <i class="bi bi-person-badge"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold text-dark mb-1"><?= e(_t('Responsable RH')) ?></h5>
                        <p class="text-secondary small mb-0"><?= e(_t('Consulter et gérer les données du personnel RH.')) ?></p>
                    </div>
                </div>
            </a>
        </div>
        
        <!-- Pointeur -->
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="<?= e(BASE_URL) ?>/voir_pointeur.php" class="card erp-action-card color-pointeur p-4 h-100">
                <div class="d-flex flex-column h-100 justify-content-between">
                    <div class="erp-action-icon mb-3">
                        <i class="bi bi-clock-history"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold text-dark mb-1"><?= e(_t('Pointeur')) ?></h5>
                        <p class="text-secondary small mb-0"><?= e(_t('Visualiser les pointages et les heures de présence.')) ?></p>
                    </div>
                </div>
            </a>
        </div>

        <!-- Magasinier -->
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="<?= e(BASE_URL) ?>/voir_magasinier.php" class="card erp-action-card color-magasinier p-4 h-100">
                <div class="d-flex flex-column h-100 justify-content-between">
                    <div class="erp-action-icon mb-3">
                        <i class="bi bi-boxes"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold text-dark mb-1"><?= e(_t('Magasinier')) ?></h5>
                        <p class="text-secondary small mb-0"><?= e(_t('Consulter l\'état des stocks et des mouvements.')) ?></p>
                    </div>
                </div>
            </a>
        </div>

        <!-- Stationnaire -->
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="<?= e(BASE_URL) ?>/voir_stationnaire.php" class="card erp-action-card color-stationnaire p-4 h-100">
                <div class="d-flex flex-column h-100 justify-content-between">
                    <div class="erp-action-icon mb-3">
                        <i class="bi bi-droplet-half"></i>
                    </div>
                    <div>
                        <h5 class="fw-bold text-dark mb-1"><?= e(_t('Stationnaire')) ?></h5>
                        <p class="text-secondary small mb-0"><?= e(_t('Consulter les données du module stationnaire.')) ?></p>
                    </div>
                </div>
            </a>
        </div>
    </div>

    <!-- Management Panel -->
    <div class="row g-4">
        <div class="col-12">
            <div class="card erp-card border-0">
                <div class="erp-card-header">
                    <h5 class="mb-0 fw-bold text-dark">
                        <i class="bi bi-building text-success me-2"></i><?= e($user['societe_nom'] ?? _t('Ma société')) ?>
                    </h5>
                </div>
                <div class="card-body p-4">
                    <p class="text-secondary mb-4"><?= e(_t('Configurez les comptes des collaborateurs (Ressources Humaines, Magasiniers et Pointeurs) affectés à votre entreprise.')) ?></p>
                    <div>
                        <a href="<?= e(BASE_URL) ?>/utilisateurs.php" class="btn btn-success px-4 py-2">
                            <i class="bi bi-people me-1"></i> <?= e(_t('Gérer les collaborateurs')) ?>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>

