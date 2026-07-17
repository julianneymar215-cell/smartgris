<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireRole(['admin']);

$pdo = getPDO();
$societeId = societeIdOrFail();
$pageTitle = _t('Consultation Pointeur (lecture seule)');
$activeMenu = 'voir_pointeur';

// Retrieve parameters
$dateDebut = get('date_debut', '');
$dateFin = get('date_fin', '');
$employeId = (int) get('employe_id', 0);
$tache = get('tache', '');
$serie = get('serie', '');
$bloc = get('bloc', '');
$badge = get('badge', '');
$page = max(1, (int) get('page', 1));
$perPage = 50;
$offset = ($page - 1) * $perPage;

// Get employees for dropdown
$stmt = $pdo->prepare('SELECT id, nom, prenom, matricule FROM employes WHERE societe_id = ? ORDER BY nom, prenom');
$stmt->execute([$societeId]);
$employes = $stmt->fetchAll();

// Build query conditions
$whereClauses = ['p.societe_id = ?'];
$params = [$societeId];

if ($dateDebut) {
    $whereClauses[] = 'p.date_pointage >= ?';
    $params[] = $dateDebut;
}

if ($dateFin) {
    $whereClauses[] = 'p.date_pointage <= ?';
    $params[] = $dateFin;
}

if ($employeId > 0) {
    $whereClauses[] = 'p.employe_id = ?';
    $params[] = $employeId;
}

if ($badge !== '') {
    $whereClauses[] = '(e.numero_badge = ? OR e.matricule = ?)';
    $params[] = $badge;
    $params[] = $badge;
}

if ($tache) {
    $whereClauses[] = 'p.tache LIKE ?';
    $params[] = '%' . $tache . '%';
}

if ($serie) {
    $whereClauses[] = 'p.serie LIKE ?';
    $params[] = '%' . $serie . '%';
}

if ($bloc) {
    $whereClauses[] = 'p.bloc LIKE ?';
    $params[] = '%' . $bloc . '%';
}

$whereSql = implode(' AND ', $whereClauses);

// Count total records
$countStmt = $pdo->prepare('SELECT COUNT(*) FROM pointages p INNER JOIN employes e ON e.id = p.employe_id WHERE ' . $whereSql);
$countStmt->execute($params);
$totalPointages = (int) $countStmt->fetchColumn();
$totalPages = (int) ceil($totalPointages / $perPage);

// Calculate filtered stats (total pointages and sum of hours worked on the filtered subset)
$statsStmt = $pdo->prepare('SELECT COUNT(*), COALESCE(SUM(p.heures_travaillees), 0) FROM pointages p INNER JOIN employes e ON e.id = p.employe_id WHERE ' . $whereSql);
$statsStmt->execute($params);
[$statTotalPointages, $statTotalHeures] = $statsStmt->fetch(PDO::FETCH_NUM);
$statTotalPointages = (int) $statTotalPointages;
$statTotalHeures = (float) $statTotalHeures;

// Fetch paginated pointages
$pointagesStmt = $pdo->prepare('
    SELECT p.*, e.nom, e.prenom, e.matricule
    FROM pointages p
    INNER JOIN employes e ON e.id = p.employe_id
    WHERE ' . $whereSql . '
    ORDER BY p.date_pointage DESC, p.heure_entree DESC
    LIMIT ? OFFSET ?
');
$params[] = $perPage;
$params[] = $offset;
$pointagesStmt->execute($params);
$pointages = $pointagesStmt->fetchAll();

// Calculate total hours on this page
$totalHeuresPage = array_sum(array_column($pointages, 'heures_travaillees'));

include __DIR__ . '/includes/header.php';
?>

<style>
    /* Custom ERP styling for Read-Only Pointeur */
    .erp-stat-card {
        background: #ffffff;
        border: none;
        border-radius: 14px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.03);
        border-left: 4px solid #8b5cf6;
        transition: all 0.25s ease;
    }
    .erp-stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.06);
    }
    .erp-stat-icon {
        width: 52px;
        height: 52px;
        border-radius: 12px;
        background-color: #f5f3ff;
        color: #8b5cf6;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
    }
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
</style>

<h1 class="page-title">Consultation Pointeur (lecture seule)</h1>

<div class="container-fluid px-4 py-4">
    <!-- Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <p class="text-muted mb-0">
                <span class="badge bg-light text-dark border"><i class="bi bi-eye"></i><?= e(_t('Lecture seule')) ?></span>
                Historique complet des pointages et présences.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2 no-print">
            <a href="<?= e(BASE_URL) ?>/voir_pointeur.php" class="btn btn-outline-secondary px-3">
                <i class="bi bi-arrow-clockwise me-1"></i> Actualiser
            </a>
            <a href="<?= e(BASE_URL) ?>/dossiers_tous_pdf.php" target="_blank" class="btn btn-outline-danger px-3">
                <i class="bi bi-file-earmark-pdf-fill me-1"></i> Tous les dossiers
            </a>
            <a href="<?= e(BASE_URL) ?>/export_presence_excel.php?<?= http_build_query($_GET) ?>" class="btn btn-success px-3">
                <i class="bi bi-file-earmark-excel me-1"></i> Exporter Excel
            </a>
        </div>
    </div>
    <!-- Filters Card -->
    <div class="card erp-card border-0 no-print">
        <div class="erp-card-header">
            <h5 class="mb-0 fw-bold text-dark"><i class="bi bi-filter text-primary me-2"></i>Filtres de recherche</h5>
        </div>
        <div class="card-body p-4">
            <form method="get" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label text-muted small fw-semibold">Date début</label>
                    <input type="date" name="date_debut" class="form-control" value="<?= e($dateDebut) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label text-muted small fw-semibold">Date fin</label>
                    <input type="date" name="date_fin" class="form-control" value="<?= e($dateFin) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label text-muted small fw-semibold">Employé</label>
                    <select name="employe_id" class="form-select">
                        <option value="">Tous les employés</option>
                        <?php foreach ($employes as $emp): ?>
                            <option value="<?= (int) $emp['id'] ?>" <?= $employeId === (int) $emp['id'] ? 'selected' : '' ?>>
                                <?= e($emp['prenom']) ?> <?= e($emp['nom']) ?> (<?= e($emp['matricule']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label text-muted small fw-semibold">N° de Badge</label>
                    <input type="text" name="badge" class="form-control" value="<?= e($badge) ?>" placeholder="Ex: 7">
                </div>
                <div class="col-md-3">
                    <label class="form-label text-muted small fw-semibold"><?= e(_t('Tâche')) ?></label>
                    <input type="text" name="tache" class="form-control" value="<?= e($tache) ?>" placeholder="Ex: Récolte">
                </div>
                <div class="col-md-3">
                    <label class="form-label text-muted small fw-semibold"><?= e(_t('Serre')) ?></label>
                    <input type="text" name="serie" class="form-control" value="<?= e($serie) ?>" placeholder="Ex: Serre A">
                </div>
                <div class="col-md-3">
                    <label class="form-label text-muted small fw-semibold"><?= e(_t('Bloc')) ?></label>
                    <input type="text" name="bloc" class="form-control" value="<?= e($bloc) ?>" placeholder="Ex: Bloc 2">
                </div>
                <div class="col-md-3 d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-primary px-3 w-50 text-nowrap">
                        <i class="bi bi-search me-1"></i><?= e(_t('Filtrer')) ?></button>
                    <a href="<?= e(BASE_URL) ?>/voir_pointeur.php" class="btn btn-outline-secondary px-2 w-50 text-nowrap text-center">
                        <i class="bi bi-x-circle me-1"></i> Réinitialiser
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Data Table Card -->
    <div class="card erp-card border-0">
        <div class="erp-card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-bold text-dark"><i class="bi bi-list-check text-primary me-2"></i>Liste des Pointages</h5>
            <span class="badge bg-light text-dark border fw-semibold">Page <?= $page ?> / <?= max(1, $totalPages) ?></span>
        </div>
        <div class="card-body p-0 table-responsive">
            <table class="table table-hover table-erp align-middle mb-0">
                <thead>
                    <tr>
                        <th class="ps-4">Employé</th>
                        <th><?= e(_t('Date')) ?></th>
                        <th><?= e(_t('Entrée')) ?></th>
                        <th><?= e(_t('Sortie')) ?></th>
                        <th><?= e(_t('Tâche')) ?></th>
                        <th><?= e(_t('Serre')) ?></th>
                        <th><?= e(_t('Bloc')) ?></th>
                        <th class="text-center">Heures Totales</th>
                        <th class="text-center">Normales</th>
                        <th class="text-center">Supplémentaires</th>
                        <th class="text-end">Salaire Jour</th>
                        <th class="pe-4 text-center no-print">Dossier</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($pointages)): ?>
                        <tr><td colspan="12" class="text-center py-5 text-muted">Aucun pointage trouvé</td></tr>
                    <?php else: ?>
                        <?php foreach ($pointages as $p): ?>
                            <tr>
                                <td class="ps-4">
                                    <span class="fw-semibold text-dark"><?= e($p['prenom']) ?> <?= e($p['nom']) ?></span><br>
                                    <small class="text-muted font-monospace"><?= e($p['matricule']) ?></small>
                                </td>
                                <td><?= e(date('d/m/Y', strtotime($p['date_pointage']))) ?></td>
                                <td><?= e($p['heure_entree']) ?></td>
                                <td><?= e($p['heure_sortie'] ?? '-') ?></td>
                                <td><?= e($p['tache'] ?? '-') ?></td>
                                <td><?= e($p['serie'] ?? '-') ?></td>
                                <td><?= e($p['bloc'] ?? '-') ?></td>
                                <td class="text-center"><span class="badge bg-info-subtle text-info border border-info px-2.5"><?= number_format((float) $p['heures_travaillees'], 2) ?>h</span></td>
                                <td class="text-center"><span class="badge bg-primary-subtle text-primary border border-primary px-2.5"><?= number_format((float) $p['heures_normales'], 2) ?>h</span></td>
                                <td class="text-center">
                                    <?php if ((float)$p['heures_supplementaires'] > 0): ?>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning px-2.5"><?= number_format((float) $p['heures_supplementaires'], 2) ?>h</span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-bold text-dark"><?= number_format((float) $p['salaire_journalier'], 2, ',', ' ') ?> DH</td>
                                <td class="pe-4 text-center no-print">
                                    <a href="<?= e(BASE_URL) ?>/dossier_pdf.php?id=<?= (int) $p['employe_id'] ?>" target="_blank" class="btn btn-sm btn-outline-danger" title="<?= e(_t('Dossier complet')) ?>">
                                        <i class="bi bi-folder2-open"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
        <nav aria-label="Pagination" class="no-print mt-2">
            <ul class="pagination justify-content-center">
                <li class="page-item <?= $page === 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= e(BASE_URL) ?>/voir_pointeur.php?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>" aria-label="Précédent">
                        <span aria-hidden="true">&laquo;</span>
                    </a>
                </li>
                <?php
                $startPage = max(1, $page - 3);
                $endPage = min($totalPages, $page + 3);
                for ($i = $startPage; $i <= $endPage; $i++):
                ?>
                    <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                        <a class="page-link" href="<?= e(BASE_URL) ?>/voir_pointeur.php?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= (int) $i ?></a>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?= $page === $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= e(BASE_URL) ?>/voir_pointeur.php?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>" aria-label="Suivant">
                        <span aria-hidden="true">&raquo;</span>
                    </a>
                </li>
            </ul>
        </nav>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
