<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/stationnaire_helper.php';
requireRole(['stationnaire']);

$pdo = getPDO();
ensureStationnaireSchema($pdo);
$societeId = societeIdOrFail();
$pageTitle = _t('Rapports');
$activeMenu = 'rapports_stationnaire';

[$dateDebut, $dateFin] = stationnaireResolveDateRange(get('date_debut'), get('date_fin'));
$summary = getStationnaireSummary($pdo, $societeId, $dateDebut, $dateFin);

include __DIR__ . '/includes/header.php';
?>

<style>
    .erp-card {
        background: #ffffff;
        border: none;
        border-radius: 14px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.03);
    }
    .erp-card-header {
        background: transparent;
        border-bottom: 1px solid #f1f5f9;
        padding: 1.25rem 1.5rem;
    }
</style>

<h1 class="page-title"><?= e(_t('Rapports Stationnaire')) ?></h1>

<div class="container-fluid px-4 py-4">
    <div class="card erp-card border-0 mb-4">
        <div class="erp-card-header">
            <h5 class="mb-0 fw-bold text-dark"><i class="bi bi-funnel text-primary me-2"></i><?= e(_t('Période')) ?></h5>
        </div>
        <div class="card-body p-4">
            <form method="get" class="row g-3">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold text-muted"><?= e(_t('Date début')) ?></label>
                    <input type="date" name="date_debut" class="form-control" value="<?= e($dateDebut) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold text-muted"><?= e(_t('Date fin')) ?></label>
                    <input type="date" name="date_fin" class="form-control" value="<?= e($dateFin) ?>">
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100"><?= e(_t('Actualiser')) ?></button>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card erp-card border-0 h-100">
                <div class="erp-card-header">
                    <h5 class="mb-0 fw-bold text-dark"><i class="bi bi-droplet-half text-primary me-2"></i><?= e(_t('Rapports irrigation')) ?></h5>
                </div>
                <div class="card-body p-4">
                    <p class="text-secondary mb-3"><?= e(_t('Interventions:')) ?> <strong><?= $summary['irrigations']['count'] ?></strong></p>
                    <p class="text-secondary mb-4 small"><span class="badge bg-light text-dark border"><i class="bi bi-info-circle me-1"></i>Les serres sont séparées, les totaux ne sont pas cumulés.</span></p>
                    
                    <div class="mb-4">
                        <a href="<?= e(BASE_URL) ?>/suivi_irrigation.php?date_debut=<?= e($dateDebut) ?>&date_fin=<?= e($dateFin) ?>" class="btn btn-primary w-100 fw-bold">
                            <i class="bi bi-file-earmark-ruled me-1"></i> Voir le fichier (Détails des Irrigations)
                        </a>
                    </div>
                    
                    <div class="d-flex flex-wrap gap-2">
                        <a href="<?= e(BASE_URL) ?>/export_stationnaire_excel.php?module=irrigation&date_debut=<?= e($dateDebut) ?>&date_fin=<?= e($dateFin) ?>" class="btn btn-success btn-sm">
                            <i class="bi bi-file-earmark-excel me-1"></i> <?= e(_t('Excel')) ?>
                        </a>
                        <a href="<?= e(BASE_URL) ?>/export_stationnaire_pdf.php?module=irrigation&date_debut=<?= e($dateDebut) ?>&date_fin=<?= e($dateFin) ?>" class="btn btn-danger btn-sm">
                            <i class="bi bi-file-earmark-pdf me-1"></i> <?= e(_t('PDF')) ?>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card erp-card border-0 h-100">
                <div class="erp-card-header">
                    <h5 class="mb-0 fw-bold text-dark"><i class="bi bi-bezier2 text-success me-2"></i><?= e(_t('Rapports mélange')) ?></h5>
                </div>
                <div class="card-body p-4">
                    <p class="text-secondary mb-3"><?= e(_t('Préparations:')) ?> <strong><?= $summary['melanges']['count'] ?></strong></p>
                    <p class="text-secondary mb-4 small"><span class="badge bg-light text-dark border"><i class="bi bi-info-circle me-1"></i>Les engrais sont séparés, les totaux ne sont pas cumulés.</span></p>
                    
                    <div class="mb-4">
                        <a href="<?= e(BASE_URL) ?>/suivi_melanges.php?date_debut=<?= e($dateDebut) ?>&date_fin=<?= e($dateFin) ?>" class="btn btn-success w-100 fw-bold text-white">
                            <i class="bi bi-file-earmark-ruled me-1"></i> Voir le fichier (Détails des Mélanges)
                        </a>
                    </div>
                    
                    <div class="d-flex flex-wrap gap-2">
                        <a href="<?= e(BASE_URL) ?>/export_stationnaire_excel.php?module=melange&date_debut=<?= e($dateDebut) ?>&date_fin=<?= e($dateFin) ?>" class="btn btn-success btn-sm">
                            <i class="bi bi-file-earmark-excel me-1"></i> <?= e(_t('Excel')) ?>
                        </a>
                        <a href="<?= e(BASE_URL) ?>/export_stationnaire_pdf.php?module=melange&date_debut=<?= e($dateDebut) ?>&date_fin=<?= e($dateFin) ?>" class="btn btn-danger btn-sm">
                            <i class="bi bi-file-earmark-pdf me-1"></i> <?= e(_t('PDF')) ?>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
