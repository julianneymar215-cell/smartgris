<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/stationnaire_helper.php';
requireRole(['stationnaire']);

$pdo = getPDO();
ensureStationnaireSchema($pdo);

$societeId = societeIdOrFail();
$pageTitle = _t('Suivi de consommation d\'eau');
$activeMenu = 'suivi_eau';

$dateDebut = get('date_debut');
$dateFin = get('date_fin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');

    try {
        if ($action === 'save_entry') {
            $date = post('date_melange');
            if ($date === '') {
                throw new Exception(_t('La date est obligatoire.'));
            }
            $irrigation = (float) post('irrigation', 0);
            $puits = (float) post('puits', 0);
            $desalement = (float) post('desalement', 0);
            $responsable = post('responsable') ?: stationnaireCurrentUserLabel();

            $stmt = $pdo->prepare('SELECT id FROM stationnaire_melanges WHERE societe_id = ? AND date_melange = ? AND (nom_produit IS NULL OR nom_produit = \'\')');
            $stmt->execute([$societeId, $date]);
            $existing = $stmt->fetch();

            if ($existing) {
                $stmt = $pdo->prepare('UPDATE stationnaire_melanges SET irrigation = ?, puits = ?, desalement = ?, responsable = ? WHERE id = ?');
                $stmt->execute([$irrigation, $puits, $desalement, $responsable, $existing['id']]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO stationnaire_melanges (societe_id, date_melange, irrigation, puits, desalement, responsable, created_by_user_id, created_by_nom) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([$societeId, $date, $irrigation, $puits, $desalement, $responsable, (int)(currentUser()['id'] ?? 0), stationnaireCurrentUserLabel()]);
            }

            recordAction($pdo, 'stationnaire_eau', 'save_entry', sprintf(_t('Entrée consommation d\'eau enregistrée pour le %s.'), $date));
            setFlash('success', _t('Entrée enregistrée avec succès.'));
            redirect(BASE_URL . '/suivi_eau.php');
        }
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
    }
}

$isRange = $dateDebut !== '' && $dateFin !== '' && $dateDebut !== $dateFin;
$hasFilter = $dateDebut !== '' && $dateFin !== '';

if ($hasFilter && $dateDebut > $dateFin) {
    [$dateDebut, $dateFin] = [$dateFin, $dateDebut];
}

$today = date('Y-m-d');

// Load today's entry for the default form
$stmt = $pdo->prepare('SELECT * FROM stationnaire_melanges WHERE societe_id = ? AND date_melange = ? AND (nom_produit IS NULL OR nom_produit = \'\')');
$stmt->execute([$societeId, $today]);
$todayEntry = $stmt->fetch();

$irrigation = $todayEntry ? $todayEntry['irrigation'] : '';
$puits = $todayEntry ? $todayEntry['puits'] : '';
$desalement = $todayEntry ? $todayEntry['desalement'] : '';
$responsableVal = $todayEntry ? $todayEntry['responsable'] : stationnaireCurrentUserLabel();

// Load history if range filter is active
$historyRecords = [];
if ($isRange) {
    $stmt = $pdo->prepare('SELECT * FROM stationnaire_melanges WHERE societe_id = ? AND date_melange BETWEEN ? AND ? AND (nom_produit IS NULL OR nom_produit = \'\') ORDER BY date_melange ASC');
    $stmt->execute([$societeId, $dateDebut, $dateFin]);
    $historyRecords = $stmt->fetchAll();
}

include __DIR__ . '/includes/header.php';
?>

<style>
    .entry-card {
        background-color: #fff;
        border-radius: 12px;
        box-shadow: 0 2px 16px rgba(0,0,0,0.04);
        max-width: 600px;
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
        padding: 24px 20px;
    }
    .entry-card .form-label {
        font-size: 0.85rem;
        font-weight: 600;
        color: #374151;
        margin-bottom: 2px;
    }
    .entry-card .form-control, .entry-card .form-select {
        font-size: 1rem;
        font-weight: 600;
        text-align: center;
        height: 44px;
    }
    .entry-card .form-control:focus {
        background-color: #fffbeb;
    }
    .entry-card .input-group-text {
        font-weight: 600;
        font-size: 0.9rem;
        min-width: 100px;
        background: #f3f4f6;
        border-color: #d1d5db;
    }
    .history-table {
        border-collapse: collapse;
        font-size: 0.95rem;
    }
    .history-table th {
        background: #b4c6e7;
        color: #1f4e78;
        font-weight: bold;
        text-align: center;
        padding: 10px 12px;
        border: 1px solid #9bb3d6;
    }
    .history-table td {
        text-align: center;
        padding: 8px 12px;
        border: 1px solid #d1d5db;
        font-weight: 600;
    }
    .history-table tr:nth-child(even) {
        background: #f9fafb;
    }
</style>

<div class="container-fluid px-4 py-4">
    <!-- Header -->
    <div class="row align-items-center mb-3 g-3 no-print">
        <div class="col-12 col-md-6">
            <h1 class="page-title mb-1">Suivi Consommation d'eau</h1>
            <p class="text-muted mb-0">Entrée quotidienne</p>
        </div>
        <div class="col-12 col-md-6 text-md-end">
            <a href="<?= e(BASE_URL) ?>/export_stationnaire_excel.php?module=melange&date_debut=<?= e($dateDebut ?: $today) ?>&date_fin=<?= e($dateFin ?: $today) ?>" class="btn btn-success btn-sm">
                <i class="bi bi-file-earmark-excel me-1"></i> Excel
            </a>
        </div>
    </div>

    <!-- Date range filter for viewing history -->
    <div class="card erp-card border-0 mb-3 p-3 no-print">
        <form method="get" class="row align-items-end g-3" id="historyForm">
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted">Date début</label>
                <input type="date" name="date_debut" class="form-control form-control-sm" value="<?= e($dateDebut) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted">Date fin</label>
                <input type="date" name="date_fin" class="form-control form-control-sm" value="<?= e($dateFin) ?>">
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-search"></i> Voir historique</button>
                <a href="<?= e(BASE_URL) ?>/suivi_eau.php" class="btn btn-sm btn-outline-secondary ms-1">Aujourd'hui</a>
            </div>
        </form>
    </div>

    <?php if ($isRange): ?>
        <!-- History view -->
        <div class="entry-card">
            <div class="card-header text-center">HISTORIQUE CONSOMMATION D'EAU</div>
            <div class="card-body p-3">
                <?php if (empty($historyRecords)): ?>
                    <p class="text-center text-muted py-4 mb-0">Aucune donnée pour cette période.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="history-table w-100">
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
                                <?php foreach ($historyRecords as $r): ?>
                                    <tr>
                                        <td><?= date('d/m/Y', strtotime($r['date_melange'])) ?></td>
                                        <td><?= number_format((float)$r['irrigation'], 2) ?></td>
                                        <td><?= number_format((float)$r['puits'], 2) ?></td>
                                        <td><?= number_format((float)$r['desalement'], 2) ?></td>
                                        <td><?= e($r['responsable'] ?? '-') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="text-center mt-3">
                        <a href="<?= e(BASE_URL) ?>/suivi_eau.php" class="btn btn-primary btn-sm px-4">
                            <i class="bi bi-plus-circle"></i> Nouvelle entrée
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <!-- Single entry form -->
        <div class="entry-card">
            <div class="card-header text-center">ENTRÉE DU JOUR</div>
            <div class="card-body">
                <form method="post">
                    <input type="hidden" name="action" value="save_entry">

                    <div class="mb-3 text-center">
                        <label class="form-label">Date</label>
                        <input type="date" name="date_melange" class="form-control text-center fw-bold" value="<?= e($today) ?>" id="entryDate">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">IRRIGATION (m³)</label>
                        <input type="number" step="0.01" name="irrigation" class="form-control" value="<?= e((string)$irrigation) ?>" placeholder="0.00">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">PUITS (m³)</label>
                        <input type="number" step="0.01" name="puits" class="form-control" value="<?= e((string)$puits) ?>" placeholder="0.00">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">DESALEMENT (m³)</label>
                        <input type="number" step="0.01" name="desalement" class="form-control" value="<?= e((string)$desalement) ?>" placeholder="0.00">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Responsable</label>
                        <input type="text" name="responsable" class="form-control" value="<?= e($responsableVal) ?>" placeholder="Nom">
                    </div>

                    <div class="text-center mt-4">
                        <button type="submit" class="btn btn-primary btn-lg px-5 shadow-sm fw-bold">
                            <i class="bi bi-save me-1"></i> Enregistrer
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
(function() {
    const dateInput = document.getElementById('entryDate');
    if (dateInput) {
        function updateDate() {
            const now = new Date();
            const y = now.getFullYear();
            const m = String(now.getMonth() + 1).padStart(2, '0');
            const d = String(now.getDate()).padStart(2, '0');
            dateInput.value = y + '-' + m + '-' + d;
        }
        updateDate();
        setInterval(updateDate, 60000);
    }
})();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
