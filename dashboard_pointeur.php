<?php declare(strict_types=1);
 
require_once __DIR__ . '/includes/auth.php';
requireRole(['pointeur']);
 
$pdo = getPDO();
$societeId = societeIdOrFail();
$today = date('Y-m-d');

// Date filter for period stats
$dateDebut = get('date_debut', date('Y-m-01'));
$dateFin = get('date_fin', date('Y-m-t'));
 
$stmt = $pdo->prepare('SELECT COUNT(DISTINCT employe_id) FROM pointages WHERE societe_id = ? AND date_pointage = ?');
$stmt->execute([$societeId, $today]);
$nbPresents = (int) $stmt->fetchColumn();
 
$stmt = $pdo->prepare('SELECT COUNT(*) FROM employes WHERE societe_id = ?');
$stmt->execute([$societeId]);
$nbEmployes = (int) $stmt->fetchColumn();
$nbAbsents = max(0, $nbEmployes - $nbPresents);

// Hours of today (24h)
$stmt = $pdo->prepare('SELECT COALESCE(SUM(heures_travaillees), 0) FROM pointages WHERE societe_id = ? AND date_pointage = ?');
$stmt->execute([$societeId, $today]);
$heuresJour = (float) $stmt->fetchColumn();
 
// Period statistics
$stmt = $pdo->prepare('SELECT COALESCE(SUM(heures_travaillees), 0), 
    COALESCE(SUM(heures_normales), 0), 
    COALESCE(SUM(heures_supplementaires), 0)
    FROM pointages
    WHERE societe_id = ? AND date_pointage >= ? AND date_pointage <= ?');
$stmt->execute([$societeId, $dateDebut, $dateFin]);
[$heuresPeriode, $heuresNormalesPeriode, $heuresSuppPeriode] = array_map('floatval', $stmt->fetch(PDO::FETCH_NUM));
 
$stmt = $pdo->prepare('SELECT COALESCE(SUM(salaire_journalier), 0)
    FROM pointages
    WHERE societe_id = ? AND date_pointage >= ? AND date_pointage <= ?');
$stmt->execute([$societeId, $dateDebut, $dateFin]);
$masseSalariale = (float) $stmt->fetchColumn();
 
// List of presents today
$stmt = $pdo->prepare('SELECT e.matricule, e.nom, e.prenom, e.poste, p.heure_entree, p.heure_sortie, p.tache AS chantier
    FROM pointages p
    INNER JOIN employes e ON e.id = p.employe_id
    WHERE p.societe_id = ? AND p.date_pointage = ?
    ORDER BY p.heure_entree ASC');
$stmt->execute([$societeId, $today]);
$presentsList = $stmt->fetchAll();
 
// List of absents today
$stmt = $pdo->prepare('SELECT e.matricule, e.nom, e.prenom, e.poste
    FROM employes e
    WHERE e.societe_id = ? AND e.id NOT IN (
        SELECT p.employe_id FROM pointages p WHERE p.societe_id = ? AND p.date_pointage = ?
    )
    ORDER BY e.nom ASC, e.prenom ASC');
$stmt->execute([$societeId, $societeId, $today]);
$absentsList = $stmt->fetchAll();
 
$user = currentUser();
$pageTitle = _t('Dashboard Pointeur') . ' - ' . ($user['societe_nom'] ?? '');
$activeMenu = 'dashboard';

// Fetch pointages for the selected period to show at the bottom
$stmt = $pdo->prepare('SELECT p.*, e.nom, e.prenom, e.matricule, e.numero_badge
    FROM pointages p
    INNER JOIN employes e ON e.id = p.employe_id
    WHERE p.societe_id = ? AND p.date_pointage >= ? AND p.date_pointage <= ?
    ORDER BY p.date_pointage DESC, p.heure_entree DESC');
$stmt->execute([$societeId, $dateDebut, $dateFin]);
$pointagesPeriode = $stmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>
 
<h1 class="page-title"><?= e($pageTitle) ?></h1>

<!-- Date Range Filter Form -->
<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label fw-semibold text-muted small">De (Date début)</label>
                <input type="date" name="date_debut" class="form-control" value="<?= e($dateDebut) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label fw-semibold text-muted small">À (Date fin)</label>
                <input type="date" name="date_fin" class="form-control" value="<?= e($dateFin) ?>">
            </div>
            <div class="col-md-4">
                <button type="submit" class="btn btn-primary w-100 fw-semibold">
                    <i class="bi bi-filter"></i> Filtrer la Période
                </button>
            </div>
        </form>
    </div>
</div>
 
<div class="row g-4 mb-4">
    <div class="col-md-3" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="#presentsModal">
        <div class="stat-card stat-primary">
            <div class="stat-icon"><i class="bi bi-person-check"></i></div>
            <div class="stat-info">
                <h3><?= $nbPresents ?></h3>
                <p><?= e(_t('Présents aujourd\'hui')) ?></p>
            </div>
        </div>
    </div>
    <div class="col-md-3" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="#absentsModal">
        <div class="stat-card stat-warning">
            <div class="stat-icon"><i class="bi bi-person-x"></i></div>
            <div class="stat-info">
                <h3><?= $nbAbsents ?></h3>
                <p><?= e(_t('Absents aujourd\'hui')) ?></p>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card stat-success">
            <div class="stat-icon"><i class="bi bi-clock"></i></div>
            <div class="stat-info">
                <h3><?= number_format($heuresJour, 1) ?></h3>
                <p><?= e(_t('Heures du jour')) ?></p>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card stat-warning">
            <div class="stat-icon"><i class="bi bi-clock-history"></i></div>
            <div class="stat-info">
                <h3><?= number_format($heuresSuppPeriode, 1) ?></h3>
                <p><?= e(_t('Heures supp. (Période)')) ?></p>
            </div>
        </div>
    </div>
</div>
 
<div class="row g-4 mb-4">
    <div class="col-md-6">
        <div class="stat-card stat-success">
            <div class="stat-icon"><i class="bi bi-clock-history"></i></div>
            <div class="stat-info">
                <h3><?= number_format($heuresPeriode, 1) ?></h3>
                <p><?= e(_t('Heures travaillées (Période)')) ?></p>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="stat-card stat-primary">
            <div class="stat-icon"><i class="bi bi-cash-stack"></i></div>
            <div class="stat-info">
                <h3><?= number_format($masseSalariale, 0, ',', ' ') ?></h3>
                <p><?= e(_t('Masse salariale (Période) (DH)')) ?></p>
            </div>
        </div>
    </div>
</div>
 
<div class="card shadow-sm">
    <div class="card-header bg-white">
        <h5 class="mb-0"><i class="bi bi-clock-history"></i> <?= e(_t('Gestion des présences')) ?></h5>
    </div>
    <div class="card-body">
        <p><?= e(_t('Scannez le badge ou le QR code employé, renseignez le chantier et enregistrez les heures travaillées.')) ?></p>
        <a href="<?= e(BASE_URL) ?>/pointages.php" class="btn btn-primary">
            <i class="bi bi-clock"></i> <?= e(_t('Accéder aux pointages')) ?>
        </a>
        <a href="<?= e(BASE_URL) ?>/export_presence_excel.php?date_debut=<?= e($dateDebut) ?>&date_fin=<?= e($dateFin) ?>" class="btn btn-success ms-2">
            <i class="bi bi-file-earmark-excel"></i><?= e(_t('Export Excel')) ?></a>
    </div>
</div>

<!-- Liste des Pointages de la Période -->
<div class="card shadow-sm mt-4">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0 fw-bold text-dark"><i class="bi bi-list-stars text-primary me-2"></i><?= e(_t('Liste des Pointages de la Période')) ?></h5>
        <span class="badge bg-light text-dark border fw-semibold"><?= count($pointagesPeriode) ?> pointage(s)</span>
    </div>
    <div class="card-body p-0 table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th class="ps-3"><?= e(_t('Employé')) ?></th>
                    <th><?= e(_t('Date')) ?></th>
                    <th><?= e(_t('Entrée')) ?></th>
                    <th><?= e(_t('Sortie')) ?></th>
                    <th><?= e(_t('Chantier')) ?></th>
                    <th><?= e(_t('Serre / Bloc')) ?></th>
                    <th class="text-center"><?= e(_t('Heures Normales')) ?></th>
                    <th class="text-center"><?= e(_t('Heures Supp')) ?></th>
                    <th class="pe-3 text-end"><?= e(_t('Total')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($pointagesPeriode)): ?>
                    <tr><td colspan="9" class="text-center py-4 text-muted"><?= e(_t('Aucun pointage pour cette période')) ?></td></tr>
                <?php else: ?>
                    <?php foreach ($pointagesPeriode as $pt): ?>
                        <tr>
                            <td class="ps-3">
                                <span class="fw-semibold text-dark"><?= e($pt['nom']) ?> <?= e($pt['prenom']) ?></span><br>
                                <small class="text-muted font-monospace"><?= e($pt['numero_badge'] ?? $pt['matricule']) ?></small>
                            </td>
                            <td><?= e(date('d/m/Y', strtotime($pt['date_pointage']))) ?></td>
                            <td><span class="badge bg-success-subtle text-success border border-success-subtle"><?= e($pt['heure_entree']) ?></span></td>
                            <td>
                                <?php if (!empty($pt['heure_sortie'])): ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle"><?= e($pt['heure_sortie']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($pt['tache'] ?: '-') ?></td>
                            <td>
                                <?php if (!empty($pt['serie']) || !empty($pt['bloc'])): ?>
                                    <?= e($pt['serie'] ?? '') ?> <?= !empty($pt['bloc']) ? '/ ' . e($pt['bloc']) : '' ?>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center"><?= number_format((float)$pt['heures_normales'], 1) ?> h</td>
                            <td class="text-center"><?= number_format((float)$pt['heures_supplementaires'], 1) ?> h</td>
                            <td class="pe-3 text-end fw-bold"><?= number_format((float)$pt['heures_travaillees'], 1) ?> h</td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Presents Modal -->
<div class="modal fade" id="presentsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-success"><i class="bi bi-person-check-fill"></i> <?= e(_t('Employés Présents Aujourd\'hui')) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0 table-responsive">
                <table class="table table-striped align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3"><?= e(_t('Matricule')) ?></th>
                            <th><?= e(_t('Nom Complet')) ?></th>
                            <th><?= e(_t('Poste')) ?></th>
                            <th><?= e(_t('Entrée')) ?></th>
                            <th><?= e(_t('Chantier')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($presentsList)): ?>
                            <tr><td colspan="5" class="text-center py-4 text-muted"><?= e(_t('Aucun employé présent aujourd\'hui')) ?></td></tr>
                        <?php else: ?>
                            <?php foreach ($presentsList as $p): ?>
                                <tr>
                                    <td class="ps-3"><span class="badge bg-light text-dark border"><?= e($p['matricule']) ?></span></td>
                                    <td class="fw-semibold"><?= e($p['nom']) ?> <?= e($p['prenom']) ?></td>
                                    <td><?= e($p['poste'] ?: '-') ?></td>
                                    <td><span class="badge bg-success"><?= e($p['heure_entree']) ?></span></td>
                                    <td><?= e($p['chantier'] ?: '-') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= e(_t('Fermer')) ?></button>
            </div>
        </div>
    </div>
</div>

<!-- Absents Modal -->
<div class="modal fade" id="absentsModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-danger"><i class="bi bi-person-x-fill"></i> <?= e(_t('Employés Absents Aujourd\'hui')) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0 table-responsive">
                <table class="table table-striped align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3"><?= e(_t('Matricule')) ?></th>
                            <th><?= e(_t('Nom Complet')) ?></th>
                            <th><?= e(_t('Poste')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($absentsList)): ?>
                            <tr><td colspan="3" class="text-center py-4 text-muted"><?= e(_t('Aucun absent aujourd\'hui')) ?></td></tr>
                        <?php else: ?>
                            <?php foreach ($absentsList as $p): ?>
                                <tr>
                                    <td class="ps-3"><span class="badge bg-light text-dark border"><?= e($p['matricule']) ?></span></td>
                                    <td class="fw-semibold"><?= e($p['nom']) ?> <?= e($p['prenom']) ?></td>
                                    <td><?= e($p['poste'] ?: '-') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= e(_t('Fermer')) ?></button>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
