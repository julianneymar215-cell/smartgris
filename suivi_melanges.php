<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/stationnaire_helper.php';
requireRole(['stationnaire']);

$pdo = getPDO();
ensureStationnaireSchema($pdo);

// Ensure nom_produit column exists in stationnaire_melanges
$dbCheck = $pdo->query("SHOW COLUMNS FROM stationnaire_melanges LIKE 'nom_produit'");
if (!$dbCheck->fetch()) {
    $pdo->exec("ALTER TABLE stationnaire_melanges ADD COLUMN nom_produit VARCHAR(255) NULL AFTER date_melange");
}

$societeId = societeIdOrFail();
$pageTitle = _t('Suivi mélange');
$activeMenu = 'suivi_melanges';

// Default date range is first day of current month to today
[$dateDebut, $dateFin] = stationnaireResolveDateRange(get('date_debut'), get('date_fin'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');

    try {
        if ($action === 'save_grid') {
            $pdo->beginTransaction();
            
            // Delete existing mix records in this range to avoid duplicates
            $stmt = $pdo->prepare('DELETE FROM stationnaire_melanges WHERE societe_id = ? AND date_melange BETWEEN ? AND ? AND nom_produit IS NOT NULL AND nom_produit != \'\'');
            $stmt->execute([$societeId, $dateDebut, $dateFin]);

            $grid = $_POST['grid'] ?? [];
            $responsable = post('responsable') ?: stationnaireCurrentUserLabel();

            foreach ($grid as $data) {
                $date = $data['date_melange'] ?? '';
                $nomProduit = trim($data['nom_produit'] ?? '');
                $bagA = $data['bag_a'] !== '' ? (float)$data['bag_a'] : null;
                $bagB = $data['bag_b'] !== '' ? (float)$data['bag_b'] : null;
                $bagAcide = $data['bag_acide'] !== '' ? (float)$data['bag_acide'] : null;

                // Insert if date is specified and at least one other field is filled
                if ($date !== '' && ($nomProduit !== '' || $bagA !== null || $bagB !== null || $bagAcide !== null)) {
                    $stmt = $pdo->prepare('INSERT INTO stationnaire_melanges
                        (societe_id, date_melange, nom_produit, bag_a, bag_b, bag_acide, irrigation, puits, desalement, responsable, created_by_user_id, created_by_nom)
                        VALUES (?, ?, ?, ?, ?, ?, 0.0, 0.0, 0.0, ?, ?, ?)');
                    $stmt->execute([
                        $societeId,
                        $date,
                        $nomProduit !== '' ? $nomProduit : null,
                        $bagA ?? 0.0,
                        $bagB ?? 0.0,
                        $bagAcide ?? 0.0,
                        $responsable,
                        (int)(currentUser()['id'] ?? 0),
                        stationnaireCurrentUserLabel()
                    ]);
                }
            }

            $pdo->commit();
            recordAction($pdo, 'stationnaire_melange', 'save_grid', sprintf(_t('Grille de mélange enregistrée pour la période du %s au %s.'), $dateDebut, $dateFin));
            setFlash('success', _t('Grille de suivi mélange enregistrée avec succès.'));
            redirect(BASE_URL . '/suivi_melanges.php?date_debut=' . urlencode($dateDebut) . '&date_fin=' . urlencode($dateFin));
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', $e->getMessage());
    }
}

// Load existing mix data in the range and pad to at least 15 rows
$stmt = $pdo->prepare('SELECT * FROM stationnaire_melanges WHERE societe_id = ? AND date_melange BETWEEN ? AND ? AND nom_produit IS NOT NULL AND nom_produit != \'\' ORDER BY date_melange ASC, id ASC');
$stmt->execute([$societeId, $dateDebut, $dateFin]);
$existingRows = $stmt->fetchAll();

$displayRows = [];
$responsableVal = stationnaireCurrentUserLabel();
foreach ($existingRows as $row) {
    $displayRows[] = $row;
    if ($row['responsable']) {
        $responsableVal = $row['responsable'];
    }
}

$defaultDate = $dateFin;
while (count($displayRows) < 15) {
    $displayRows[] = [
        'id' => 0,
        'date_melange' => $defaultDate,
        'nom_produit' => '',
        'bag_a' => '',
        'bag_b' => '',
        'bag_acide' => ''
    ];
}

include __DIR__ . '/includes/header.php';
?>

<style>
    .excel-container {
        background-color: #fff;
        padding: 20px;
        border-radius: 8px;
        box-shadow: 0 4px 24px rgba(0,0,0,0.03);
    }
    .meta-table, .grid-table {
        border-collapse: collapse;
        font-family: Arial, sans-serif;
        font-size: 15px;
    }
    .meta-table td {
        border: 1px solid #a1a1a1;
        padding: 5px 8px;
        height: 24px;
        vertical-align: middle;
    }
    .meta-hdr {
        background-color: #f2f2f2;
        font-weight: bold;
        width: 100px;
    }
    .meta-val {
        min-width: 150px;
    }
    .grid-table {
        width: 100%;
        margin-top: 15px;
    }
    .grid-table th, .grid-table td {
        border: 1px solid #bfbfbf;
        padding: 4px 6px;
        text-align: center;
        vertical-align: middle;
        height: 28px;
    }
    .green-hdr {
        background-color: #c6e0b4 !important;
        color: #375623 !important;
        font-weight: bold;
    }
    .blue-hdr {
        background-color: #b4c6e7 !important;
        color: #1f4e78 !important;
        font-weight: bold;
    }
    .grid-table input {
        width: 100%;
        border: none;
        outline: none;
        padding: 2px;
        font-size: 18px;
        font-weight: bold;
        text-align: center;
        background: transparent;
    }
    .grid-table input:focus {
        background-color: #fffbeb;
    }
</style>

<div class="container-fluid px-4 py-4">
    <!-- Page Header -->
    <div class="row align-items-center mb-4 g-3 no-print">
        <div class="col-12 col-md-6">
            <h1 class="page-title mb-1">Suivi mélange</h1>
            <p class="text-muted mb-0">Saisie et calculs conformes au modèle Excel de suivi mélange et consommations d'eau.</p>
        </div>
        <div class="col-12 col-md-6 text-md-end">
            <div class="d-inline-flex flex-wrap gap-2">
                <a href="<?= e(BASE_URL) ?>/export_stationnaire_excel.php?module=melange&date_debut=<?= e($dateDebut) ?>&date_fin=<?= e($dateFin) ?>" class="btn btn-success px-3">
                    <i class="bi bi-file-earmark-excel me-1"></i> Télécharger Excel
                </a>
            </div>
        </div>
    </div>

    <!-- Period filter -->
    <div class="card erp-card border-0 mb-4 p-3 no-print">
        <form method="get" class="row align-items-end g-3" id="periodSelectorForm">
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted">Date début</label>
                <input type="date" name="date_debut" class="form-control" value="<?= e($dateDebut) ?>" onchange="document.getElementById('periodSelectorForm').submit()">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted">Date fin</label>
                <input type="date" name="date_fin" class="form-control" value="<?= e($dateFin) ?>" onchange="document.getElementById('periodSelectorForm').submit()">
            </div>
        </form>
    </div>

    <form method="post">
        <input type="hidden" name="action" value="save_grid">

        <div class="excel-container">
            <!-- Metadata top block -->
            <div class="row g-3 align-items-start mb-3">
                <div class="col-md-6">
                    <table class="meta-table">
                        <tr>
                            <td class="meta-hdr">Responsable</td>
                            <td class="meta-val"><input type="text" name="responsable" value="<?= e($responsableVal) ?>" placeholder="Nom" style="border:none; outline:none; font-size:11px; width:100%;"></td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- Grid -->
            <div class="table-responsive">
                <table class="grid-table" style="max-width: 800px; margin: 0 auto;">
                    <thead>
                        <tr>
                            <th colspan="5" class="green-hdr text-center">SUIVI MELANGE ANGRIE</th>
                        </tr>
                        <tr>
                            <th style="width: 150px;" class="green-hdr">date</th>
                            <th style="width: 200px;" class="green-hdr">Nom de Produit</th>
                            <th style="width: 120px;" class="green-hdr">BAG A</th>
                            <th style="width: 120px;" class="green-hdr">BAG B</th>
                            <th style="width: 120px;" class="green-hdr">BAG ACIDE</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($displayRows as $idx => $row): 
                            $dateMelange = $row['date_melange'] ?? '';
                            $nomProduit = $row['nom_produit'] ?? '';
                            $bagA = $row['bag_a'] ?? '';
                            $bagB = $row['bag_b'] ?? '';
                            $bagAcide = $row['bag_acide'] ?? '';
                        ?>
                            <tr>
                                <td><input type="date" name="grid[<?= $idx ?>][date_melange]" value="<?= e($dateMelange) ?>"></td>
                                <td><input type="text" name="grid[<?= $idx ?>][nom_produit]" value="<?= e($nomProduit) ?>" placeholder="Ex: Ammonix 27%" style="text-align: left;"></td>
                                <td><input type="number" step="0.01" name="grid[<?= $idx ?>][bag_a]" value="<?= e((string)$bagA) ?>" placeholder="0.00"></td>
                                <td><input type="number" step="0.01" name="grid[<?= $idx ?>][bag_b]" value="<?= e((string)$bagB) ?>" placeholder="0.00"></td>
                                <td><input type="number" step="0.01" name="grid[<?= $idx ?>][bag_acide]" value="<?= e((string)$bagAcide) ?>" placeholder="0.00"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Submit button -->
            <div class="text-end mt-4 no-print">
                <button type="submit" class="btn btn-primary btn-lg px-5 shadow-sm fw-bold">
                    <i class="bi bi-save me-1"></i> Enregistrer la grille
                </button>
            </div>
        </div>
    </form>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
