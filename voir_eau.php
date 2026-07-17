<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/stationnaire_helper.php';
requireRole(['admin']);

$pdo = getPDO();
ensureStationnaireSchema($pdo);
$societeId = societeIdOrFail();
$pageTitle = _t('Consultation Consommation d\'eau');
$activeMenu = 'voir_eau';

list($dateDebut, $dateFin) = stationnaireResolveDateRange(get('date_debut'), get('date_fin'));

if ($dateDebut > $dateFin) {
    list($dateDebut, $dateFin) = array($dateFin, $dateDebut);
}

$stmt = $pdo->prepare('SELECT * FROM stationnaire_melanges WHERE societe_id = ? AND date_melange BETWEEN ? AND ? AND (nom_produit IS NULL OR nom_produit = \'\') ORDER BY date_melange ASC');
$stmt->execute([$societeId, $dateDebut, $dateFin]);
$records = $stmt->fetchAll();

adminAudit($pdo, 'stationnaire', 'consultation_eau', sprintf(_t('Consultation de la consommation d\'eau du %s au %s.'), $dateDebut, $dateFin));

include __DIR__ . '/includes/header.php';
?>

<style>
    .entry-card {
        background-color: #fff;
        border-radius: 12px;
        box-shadow: 0 2px 16px rgba(0,0,0,0.04);
        max-width: 700px;
        margin: 0 auto;
    }
    .entry-card .card-header {
        background: #b4c6e7;
        color: #1f4e78;
        font-weight: bold;
        font-size: 1.1rem;
        border-radius: 12px 12px 0 0 !important;
        padding: 14px 20px;
    }
    .entry-card .card-body {
        padding: 20px;
    }
    .data-table {
        border-collapse: collapse;
        font-size: 0.95rem;
        width: 100%;
    }
    .data-table th {
        background: #b4c6e7;
        color: #1f4e78;
        font-weight: bold;
        text-align: center;
        padding: 10px 12px;
        border: 1px solid #9bb3d6;
    }
    .data-table td {
        text-align: center;
        padding: 8px 12px;
        border: 1px solid #d1d5db;
        font-weight: 600;
    }
    .data-table tr:nth-child(even) {
        background: #f9fafb;
    }
</style>

<div class="container-fluid px-4 py-4">
    <div class="row align-items-center mb-3 g-3 no-print">
        <div class="col-12 col-md-6">
            <h1 class="page-title mb-1">Consommation d'eau (Lecture seule)</h1>
            <p class="text-muted mb-0">Historique de consommation d'eau.</p>
        </div>
        <div class="col-12 col-md-6 text-md-end">
            <a href="<?= e(BASE_URL) ?>/export_stationnaire_excel.php?module=melange&date_debut=<?= e($dateDebut) ?>&date_fin=<?= e($dateFin) ?>" class="btn btn-success btn-sm">
                <i class="bi bi-file-earmark-excel me-1"></i> Excel
            </a>
        </div>
    </div>

    <div class="card erp-card border-0 mb-3 p-3 no-print">
        <form method="get" class="row align-items-end g-3" id="adminDateForm">
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted">Date début</label>
                <input type="date" name="date_debut" class="form-control form-control-sm" value="<?= e($dateDebut) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted">Date fin</label>
                <input type="date" name="date_fin" class="form-control form-control-sm" value="<?= e($dateFin) ?>">
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-search"></i> Afficher</button>
            </div>
        </form>
    </div>

    <div class="entry-card">
        <div class="card-header text-center">CONSOMMATION D'EAU</div>
        <div class="card-body">
            <?php if (empty($records)): ?>
                <p class="text-center text-muted py-4 mb-0">Aucune donnée de consommation d'eau enregistrée pour cette période.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>DATE</th>
                                <th>IRRIGATION</th>
                                <th>PUITS</th>
                                <th>DESALEMENT</th>
                                <th>RESPONSABLE</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($records as $row): ?>
                                <tr>
                                    <td><?= date('d/m/Y', strtotime($row['date_melange'])) ?></td>
                                    <td><?= number_format((float)$row['irrigation'], 2) ?></td>
                                    <td><?= number_format((float)$row['puits'], 2) ?></td>
                                    <td><?= number_format((float)$row['desalement'], 2) ?></td>
                                    <td><?= e($row['responsable'] ?? '-') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
