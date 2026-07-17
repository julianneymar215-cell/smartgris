<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/stationnaire_helper.php';
requireRole(['admin']);

$pdo = getPDO();
ensureStationnaireSchema($pdo);
$societeId = societeIdOrFail();
$pageTitle = _t('Consultation RH (lecture seule)');
$activeMenu = 'voir_rh';

$recherche = get('q');

if ($recherche !== '') {
    $stmtExact = $pdo->prepare('SELECT * FROM employes WHERE societe_id = ? AND (numero_badge = ? OR matricule = ? OR cin = ?)');
    $stmtExact->execute([$societeId, $recherche, $recherche, $recherche]);
    $exactMatches = $stmtExact->fetchAll();
    
    if (!empty($exactMatches)) {
        $employes = $exactMatches;
    } else {
        $sql = 'SELECT * FROM employes WHERE societe_id = ? AND (nom LIKE ? OR prenom LIKE ? OR matricule LIKE ? OR numero_badge LIKE ? OR cin LIKE ? OR poste LIKE ?)';
        $like = '%' . $recherche . '%';
        $stmt = $pdo->prepare($sql . ' ORDER BY created_at DESC');
        $stmt->execute([$societeId, $like, $like, $like, $like, $like, $like]);
        $employes = $stmt->fetchAll();
    }
} else {
    $stmt = $pdo->prepare('SELECT * FROM employes WHERE societe_id = ? ORDER BY created_at DESC');
    $stmt->execute([$societeId]);
    $employes = $stmt->fetchAll();
}

$stmt = $pdo->prepare('SELECT COUNT(*) FROM employes WHERE societe_id = ?');
$stmt->execute([$societeId]);
$nbTotal = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM employes WHERE societe_id = ? AND photo IS NOT NULL AND photo != ""');
$stmt->execute([$societeId]);
$nbAvecPhoto = (int) $stmt->fetchColumn();

include __DIR__ . '/includes/header.php';
?>

<style>
    /* Custom ERP styling for Read-Only RH */
    .erp-stat-card {
        background: #ffffff;
        border: none;
        border-radius: 14px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.03);
        border-left: 4px solid transparent;
        transition: all 0.25s ease;
    }
    .erp-stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.06);
    }
    .erp-stat-card.blue { border-left-color: #3b82f6; }
    .erp-stat-card.green { border-left-color: #10b981; }
    .erp-stat-card.orange { border-left-color: #f59e0b; }

    .erp-stat-icon {
        width: 52px;
        height: 52px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
    }
    .erp-stat-card.blue .erp-stat-icon { background-color: #eff6ff; color: #3b82f6; }
    .erp-stat-card.green .erp-stat-icon { background-color: #ecfdf5; color: #10b981; }
    .erp-stat-card.orange .erp-stat-icon { background-color: #fffbeb; color: #f59e0b; }

    .erp-card {
        background: #ffffff;
        border: none;
        border-radius: 14px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.03);
        margin-bottom: 1.5rem;
    }
    .erp-card-header {
        background: transparent;
        border-bottom: 1px solid #f1f5f9;
        padding: 1.25rem 1.5rem;
    }
    .table-erp th {
        font-weight: 600;
        color: #475569;
        background-color: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        padding: 0.85rem 1rem;
    }
    .table-erp td {
        padding: 0.85rem 1rem;
        vertical-align: middle;
    }
    .emp-photo-circle {
        width: 44px;
        height: 44px;
        border-radius: 50%;
        object-fit: cover;
        border: 2px solid #e2e8f0;
    }
    .emp-photo-placeholder {
        width: 44px;
        height: 44px;
        border-radius: 50%;
        background-color: #f1f5f9;
        color: #94a3b8;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.25rem;
        border: 2px solid #e2e8f0;
    }
    .badge-code {
        font-family: var(--bs-font-monospace);
        font-size: 0.85rem;
        background-color: #f8fafc;
        color: #475569;
        border: 1px solid #e2e8f0;
        padding: 0.25rem 0.5rem;
        border-radius: 6px;
    }
</style>

<h1 class="page-title"><?= e(_t('Consultation RH (lecture seule)')) ?></h1>

<div class="container-fluid px-4 py-4">
    <!-- Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <p class="text-muted mb-0">
                <span class="badge bg-light text-dark border"><i class="bi bi-eye"></i><?= e(_t('Lecture seule')) ?></span>
                Consultez les informations de base des employés enregistrés dans le système.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2 no-print">
            <a href="<?= e(BASE_URL) ?>/dossiers_tous_pdf.php" target="_blank" class="btn btn-outline-danger px-3">
                <i class="bi bi-file-earmark-pdf-fill me-1"></i><?= e(_t('Tous les dossiers')) ?></a>
            <button type="button" class="btn btn-outline-primary px-3" onclick="window.print()">
                <i class="bi bi-printer me-1"></i><?= e(_t('Imprimer')) ?></button>
            <a href="<?= e(BASE_URL) ?>/export_rh_excel.php<?= $recherche !== '' ? '?q=' . urlencode($recherche) : '' ?>" class="btn btn-success px-3">
                <i class="bi bi-file-earmark-excel me-1"></i><?= e(_t('Export Excel')) ?></a>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-6">
            <div class="card erp-stat-card blue p-3 h-100">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-medium"><?= e(_t('Total Employés')) ?></span>
                        <h4 class="fw-bold text-dark mt-1 mb-0"><?= $nbTotal ?></h4>
                    </div>
                    <div class="erp-stat-icon">
                        <i class="bi bi-people"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-6">
            <div class="card erp-stat-card orange p-3 h-100">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-medium"><?= e(_t('Résultats Affichés')) ?></span>
                        <h4 class="fw-bold text-dark mt-1 mb-0"><?= count($employes) ?></h4>
                    </div>
                    <div class="erp-stat-icon">
                        <i class="bi bi-search"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Data Table Card -->
    <div class="card erp-card border-0">
        <div class="erp-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h5 class="mb-0 fw-bold text-dark"><i class="bi bi-table text-primary me-2"></i>Liste des Employés</h5>
            
            <form method="get" class="d-flex gap-2 no-print">
                <input type="text" name="q" class="form-control form-control-sm" style="max-width: 220px;" placeholder="<?= e(_t('Rechercher...')) ?>" value="<?= e($recherche) ?>">
                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-search"></i></button>
                <?php if ($recherche !== ''): ?>
                    <a href="<?= e(BASE_URL) ?>/voir_rh.php" class="btn btn-sm btn-outline-secondary"><?= e(_t('Effacer')) ?></a>
                <?php endif; ?>
            </form>
        </div>
        <div class="card-body p-0 table-responsive">
            <table class="table table-hover table-erp align-middle mb-0">
                <thead>
                    <tr>
                        <th class="ps-4"><?= e(_t('Photo')) ?></th>
                        <th><?= e(_t('Matricule')) ?></th>
                        <th><?= e(_t('Badge')) ?></th>
                        <th><?= e(_t('Nom Complet')) ?></th>
                        <th><?= e(_t('Poste')) ?></th>
                        <th><?= e(_t('Date d\'Embauche')) ?></th>
                        <th><?= e(_t('Taux Horaire')) ?></th>
                        <th class="pe-4 text-center no-print"><?= e(_t('Consultation')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($employes)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">
                                <i class="bi bi-person-x fs-1 mb-2 d-block text-secondary"></i>
                                <p class="mb-0 fw-medium"><?= e(_t('Aucun employé trouvé')) ?></p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($employes as $emp): ?>
                            <tr>
                                <td class="ps-4">
                                    <?php if (!empty($emp['photo'])): ?>
                                        <img src="<?= e(UPLOAD_URL . $emp['photo']) ?>" alt=_t('Photo') class="emp-photo-circle">
                                    <?php else: ?>
                                        <div class="emp-photo-placeholder"><i class="bi bi-person"></i></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge-code"><?= e($emp['matricule']) ?></span>
                                </td>
                                <td>
                                    <span class="badge-code"><?= e($emp['numero_badge'] ?? $emp['matricule']) ?></span>
                                </td>
                                <td>
                                    <span class="fw-semibold text-dark"><?= e($emp['nom']) ?> <?= e($emp['prenom']) ?></span><br>
                                    <small class="text-muted">CIN: <?= e($emp['cin']) ?><?php if (!empty($emp['cnss'])): ?> · CNSS: <?= e($emp['cnss']) ?><?php endif; ?></small>
                                </td>
                                <td>
                                    <span class="text-secondary"><?= e($emp['poste'] ?: '-') ?></span>
                                </td>
                                <td>
                                    <?= $emp['date_embauche'] ? e(date('d/m/Y', strtotime($emp['date_embauche']))) : '-' ?>
                                </td>
                                <td class="fw-semibold text-dark">
                                    <?= number_format((float) ($emp['salaire_horaire'] ?? $emp['salaire']), 2, ',', ' ') ?> DH/h
                                </td>
                                <td class="pe-4 text-center no-print">
                                    <div class="d-flex justify-content-center gap-1">
                                        <a href="<?= e(BASE_URL) ?>/dossier_pdf.php?id=<?= (int) $emp['id'] ?>" class="btn btn-sm btn-outline-danger" target="_blank" title="<?= e(_t('Dossier complet')) ?>">
                                            <i class="bi bi-folder2-open"></i>
                                        </a>
                                        <a href="<?= e(BASE_URL) ?>/voir_rh_fiche.php?id=<?= (int) $emp['id'] ?>" class="btn btn-sm btn-outline-danger" target="_blank" title="<?= e(_t('Fiche employé')) ?>">
                                            <i class="bi bi-file-pdf"></i>
                                        </a>
                                        <a href="<?= e(BASE_URL) ?>/voir_rh_badge.php?id=<?= (int) $emp['id'] ?>" class="btn btn-sm btn-outline-success" target="_blank" title="<?= e(_t('Badge')) ?>">
                                            <i class="bi bi-person-vcard"></i>
                                        </a>
                                        <a href="<?= e(BASE_URL) ?>/employe_contrat.php?id=<?= (int) $emp['id'] ?>" class="btn btn-sm btn-outline-primary" target="_blank" title="<?= e(_t('Contrat')) ?>">
                                            <i class="bi bi-file-earmark-text"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
