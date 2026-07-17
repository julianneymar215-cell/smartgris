<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/stationnaire_helper.php';
requireRole(['stationnaire']);

$pdo = getPDO();
ensureStationnaireSchema($pdo);
$societeId = societeIdOrFail();
$pageTitle = _t('Suivi irrigation');
$activeMenu = 'suivi_irrigation';

$selectedDate = get('date') ?: date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');

    try {
        if ($action === 'save_grid') {
            $dateIrrigation = post('date_irrigation') ?: $selectedDate;
            $bassin = post('bassin') ?: _t('Bassin A');
            $secteur = post('secteur') ?: _t('Gen');
            $responsable = post('responsable') ?: stationnaireCurrentUserLabel();
            
            // Delete existing records for this date to avoid duplicates
            $stmt = $pdo->prepare('DELETE FROM stationnaire_irrigations WHERE societe_id = ? AND date_irrigation = ?');
            $stmt->execute([$societeId, $dateIrrigation]);

            $grid = $_POST['grid'] ?? [];
            foreach ($grid as $serreIndex => $data) {
                $serreName = _t('Serre') . $serreIndex;
                $ecApp = (float)($data['ec_apport'] ?? 0);
                $phApp = (float)($data['ph_apport'] ?? 0);
                $ecDr = (float)($data['ec_drainage'] ?? 0);
                $phDr = (float)($data['ph_drainage'] ?? 0);

                for ($cycle = 1; $cycle <= 10; $cycle++) {
                    $duree = (int)($data['cycles'][$cycle]['duree'] ?? 0);
                    $apport = (float)($data['cycles'][$cycle]['apport'] ?? 0);
                    $drainage = (float)($data['cycles'][$cycle]['drainage'] ?? 0);
                    $tensiometre = (float)($data['cycles'][$cycle]['tensiometre'] ?? 0);

                    // Insert if there's any active data for this cycle or greenhouse
                    if ($duree > 0 || $apport > 0 || $drainage > 0 || $ecApp > 0 || $phApp > 0 || $tensiometre > 0) {
                        $stmt = $pdo->prepare('INSERT INTO stationnaire_irrigations
                            (societe_id, date_irrigation, serre, secteur, bassin, irrigation_numero, duree_minutes, ec, ph, ec_apport, ph_apport, ec_drainage, ph_drainage, apport, drainage, tensiometre, responsable, created_by_user_id, created_by_nom)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                        $stmt->execute([
                            $societeId,
                            $dateIrrigation,
                            $serreName,
                            $secteur,
                            $bassin,
                            "N°" . $cycle,
                            $duree,
                            $ecApp, // ec fallback
                            $phApp, // ph fallback
                            $ecApp,
                            $phApp,
                            $ecDr,
                            $phDr,
                            $apport,
                            $drainage,
                            $tensiometre,
                            $responsable,
                            (int)(currentUser()['id'] ?? 0),
                            stationnaireCurrentUserLabel()
                        ]);
                    }
                }
            }

            recordAction($pdo, 'stationnaire_irrigation', 'save_grid', sprintf(_t('Grille d\'irrigation enregistrée pour le %s.'), $dateIrrigation));
            setFlash('success', 'Grille d’irrigation enregistrée avec succès.');
            redirect(BASE_URL . '/suivi_irrigation.php?date=' . urlencode($dateIrrigation));
        }
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
    }
}

// Load existing data for the selected date
$stmt = $pdo->prepare('SELECT * FROM stationnaire_irrigations WHERE societe_id = ? AND date_irrigation = ?');
$stmt->execute([$societeId, $selectedDate]);
$existingRows = $stmt->fetchAll();

$gridData = [];
$bassinVal = '';
$secteurVal = 'Gen';
$responsableVal = stationnaireCurrentUserLabel();

foreach ($existingRows as $row) {
    $serre = $row['serre'];
    $bassinVal = $row['bassin'];
    $secteurVal = $row['secteur'];
    if ($row['responsable']) {
        $responsableVal = $row['responsable'];
    }

    $cycleNum = 1;
    if (preg_match('/(\d+)/', $row['irrigation_numero'], $m)) {
        $cycleNum = (int) $m[1];
    }

    // Extract index number from "Serre X"
    $serreIndex = 1;
    if (preg_match('/(\d+)/', $serre, $m)) {
        $serreIndex = (int) $m[1];
    }

    if (!isset($gridData[$serreIndex])) {
        $gridData[$serreIndex] = [
            'ec_apport' => $row['ec_apport'],
            'ph_apport' => $row['ph_apport'],
            'ec_drainage' => $row['ec_drainage'],
            'ph_drainage' => $row['ph_drainage'],
            'cycles' => []
        ];
    }

    $gridData[$serreIndex]['cycles'][$cycleNum] = [
        'duree' => $row['duree_minutes'],
        'apport' => $row['apport'],
        'drainage' => $row['drainage'],
        'tensiometre' => $row['tensiometre'] ?? 0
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
        min-width: 1450px;
    }
    .grid-table th, .grid-table td {
        border: 1px solid #bfbfbf;
        padding: 4px 4px;
        text-align: center;
        vertical-align: middle;
    }
    .grid-table th {
        background-color: #bdd7ee;
        color: #000;
        font-weight: bold;
    }
    .vertical-header {
        background-color: #e2efda;
        color: #375623;
        font-weight: bold;
        writing-mode: vertical-rl;
        transform: rotate(180deg);
        width: 35px;
        font-size: 12px;
    }
    .label-col {
        background-color: #f2f2f2;
        text-align: left;
        font-weight: bold;
        padding-left: 8px;
    }
    .grid-table input {
        width: 100%;
        box-sizing: border-box;
        border: none;
        outline: none;
        padding: 2px 4px;
        font-size: 15px;
        font-weight: bold;
        text-align: center;
        background: transparent;
    }
    .grid-table input:focus {
        background-color: #fffbeb;
    }
    /* Hide spin-buttons f Chrome, Safari, Edge, Opera */
    .grid-table input::-webkit-outer-spin-button,
    .grid-table input::-webkit-inner-spin-button {
        -webkit-appearance: none;
        margin: 0;
    }
    /* Hide spin-buttons f Firefox */
    .grid-table input[type=number] {
        -moz-appearance: textfield;
        appearance: textfield;
        padding-left: 2px;
        padding-right: 2px;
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
    .yellow-input {
        background-color: #fff2cc !important;
    }
    .white-bg {
        background-color: #ffffff;
    }
</style>

<div class="container-fluid px-4 py-4">
    <!-- Page Header -->
    <div class="row align-items-center mb-4 g-3 no-print">
        <div class="col-12 col-md-6">
            <h1 class="page-title mb-1"><?= e(_t('Grille d\'irrigation')) ?></h1>
            <p class="text-muted mb-0">Saisie et calculs conformes au modèle Excel d'irrigation.</p>
        </div>
        <div class="col-12 col-md-6 text-md-end">
            <div class="d-inline-flex flex-wrap gap-2">
                <a href="<?= e(BASE_URL) ?>/export_stationnaire_excel.php?module=irrigation&date_debut=<?= e($selectedDate) ?>&date_fin=<?= e($selectedDate) ?>" class="btn btn-success px-3">
                    <i class="bi bi-file-earmark-excel me-1"></i> Télécharger Excel
                </a>
            </div>
        </div>
    </div>

    <!-- Date selector -->
    <div class="card erp-card border-0 mb-4 p-3 no-print">
        <form method="get" class="row align-items-end g-3" id="dateSelectorForm">
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted">Choisir la date</label>
                <input type="date" name="date" class="form-control" value="<?= e($selectedDate) ?>" onchange="document.getElementById('dateSelectorForm').submit()">
            </div>
        </form>
    </div>

    <form method="post">
        <input type="hidden" name="action" value="save_grid">
        <input type="hidden" name="date_irrigation" value="<?= e($selectedDate) ?>">

        <div class="excel-container">
            <!-- Metadata top block -->
            <div class="row g-3 align-items-start">
                <div class="col-md-6">
                    <table class="meta-table">
                        <tr>
                            <td class="meta-hdr">Ferme</td>
                            <td class="meta-val"><input type="text" name="ferme" value="Ferme Principale" style="border:none; outline:none; font-size:11px; width:100%;"></td>
                        </tr>
                        <tr>
                            <td class="meta-hdr"><?= e(_t('Date')) ?></td>
                            <td class="meta-val"><?= date('d/m/Y', strtotime($selectedDate)) ?></td>
                        </tr>
                        <tr>
                            <td class="meta-hdr"><?= e(_t('Source d\'eau')) ?></td>
                            <td class="meta-val"><input type="text" name="source_eau" value="Forage / Dessalement" style="border:none; outline:none; font-size:11px; width:100%;"></td>
                        </tr>
                    </table>
                </div>
                <div class="col-md-6 text-md-end d-flex justify-content-md-end">
                    <table class="meta-table">
                        <tr>
                            <td class="meta-hdr" style="background-color: #e2efda;">Bassin</td>
                            <td class="meta-val"><input type="text" name="bassin" value="<?= e($bassinVal) ?>" placeholder="Bassin A" style="border:none; outline:none; font-size:11px; width:100%;"></td>
                        </tr>
                        <tr>
                            <td class="meta-hdr" style="background-color: #fff2cc;"><?= e(_t('Secteur')) ?></td>
                            <td class="meta-val"><input type="text" name="secteur" value="<?= e($secteurVal) ?>" placeholder="Gen" style="border:none; outline:none; font-size:11px; width:100%;"></td>
                        </tr>
                        <tr>
                            <td class="meta-hdr" style="background-color: #f2f2f2;"><?= e(_t('Responsable')) ?></td>
                            <td class="meta-val"><input type="text" name="responsable" value="<?= e($responsableVal) ?>" placeholder="<?= e(_t('Nom')) ?>" style="border:none; outline:none; font-size:11px; width:100%;"></td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- Cycle Grid -->
            <div class="table-responsive">
                <table class="grid-table">
                    <thead>
                        <tr>
                            <th style="width: 35px;"></th> <!-- vertical header column -->
                            <th style="width: 70px;"><?= e(_t('Serre')) ?></th>
                            <th style="width: 140px;"><?= e(_t('Secteur')) ?></th>
                            <?php for ($c = 1; $c <= 10; $c++): ?>
                                <th style="width: 60px;"><?= e(_t('Cycle')) ?><?= $c ?></th>
                            <?php endfor; ?>
                            <th style="width: 15px; border:none; background:transparent;"></th> <!-- empty gap -->
                            <th style="width: 65px;" class="green-hdr">S1</th>
                            <th style="width: 90px;" class="green-hdr"><?= e(_t('EC')) ?></th>
                            <th style="width: 90px;" class="green-hdr"><?= e(_t('PH')) ?></th>
                            <th style="width: 15px; border:none; background:transparent;"></th> <!-- empty gap -->
                            <th style="width: 90px;" class="blue-hdr">serre</th>
                            <th style="width: 75px;" class="blue-hdr">TOTAL APPORT</th>
                            <th style="width: 75px;" class="blue-hdr">TOTAL DRAINAG</th>
                            <th style="width: 65px;" class="blue-hdr">TOTAL %</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php for ($s = 1; $s <= 10; $s++):
                            $serreData = $gridData[$s] ?? [];
                            $ecApp = $serreData['ec_apport'] ?? '';
                            $ecDr = $serreData['ec_drainage'] ?? '';
                            $phApp = $serreData['ph_apport'] ?? '';
                            $phDr = $serreData['ph_drainage'] ?? '';
                        ?>
                            <!-- Row 1: Valeur tensiomètre -->
                            <tr>
                                <td rowspan="5" class="vertical-header">Irrigation N°</td>
                                <td rowspan="5" class="white-bg fw-bold"><?= e(_t('Serre')) ?><?= $s ?></td>
                                <td class="label-col">Valeur tensiomètre</td>
                                <?php for ($c = 1; $c <= 10; $c++): 
                                    $tensVal = $serreData['cycles'][$c]['tensiometre'] ?? '';
                                ?>
                                    <td><input type="text" name="grid[<?= $s ?>][cycles][<?= $c ?>][tensiometre]" value="<?= e((string)$tensVal) ?>" placeholder="0.0"></td>
                                <?php endfor; ?>
                                <td style="border:none; background:transparent;"></td> <!-- gap -->
                                <td class="fw-bold bg-light">APP</td>
                                <td class="yellow-input"><input type="number" step="0.01" name="grid[<?= $s ?>][ec_apport]" value="<?= e((string)$ecApp) ?>" placeholder="0.00"></td>
                                <td class="yellow-input"><input type="number" step="0.01" name="grid[<?= $s ?>][ph_apport]" value="<?= e((string)$phApp) ?>" placeholder="0.00"></td>
                                <td style="border:none; background:transparent;"></td> <!-- gap -->
                                <td rowspan="2" class="fw-bold bg-light">serre<?= $s ?></td>
                                <td rowspan="2" class="fw-bold text-center" id="tot-app-<?= $s ?>">0.00</td>
                                <td rowspan="2" class="fw-bold text-center" id="tot-dr-<?= $s ?>">0.00</td>
                                <td rowspan="2" class="fw-bold text-center" id="tot-pct-<?= $s ?>">0.0%</td>
                            </tr>
                            
                            <!-- Row 2: Durée -->
                            <tr>
                                <td class="label-col">Durée</td>
                                <?php for ($c = 1; $c <= 10; $c++): 
                                    $dureeVal = $serreData['cycles'][$c]['duree'] ?? '';
                                ?>
                                    <td><input type="number" name="grid[<?= $s ?>][cycles][<?= $c ?>][duree]" value="<?= e((string)$dureeVal) ?>"></td>
                                <?php endfor; ?>
                                <td style="border:none; background:transparent;"></td> <!-- gap -->
                                <td class="fw-bold bg-light">DR</td>
                                <td class="yellow-input"><input type="number" step="0.01" name="grid[<?= $s ?>][ec_drainage]" value="<?= e((string)$ecDr) ?>" placeholder="0.00"></td>
                                <td class="yellow-input"><input type="number" step="0.01" name="grid[<?= $s ?>][ph_drainage]" value="<?= e((string)$phDr) ?>" placeholder="0.00"></td>
                                <td style="border:none; background:transparent;"></td> <!-- gap -->
                            </tr>

                            <!-- Row 3: Volume Apport -->
                            <tr>
                                <td class="label-col">Volume Apport</td>
                                <?php for ($c = 1; $c <= 10; $c++): 
                                    $apportVal = $serreData['cycles'][$c]['apport'] ?? '';
                                ?>
                                    <td><input type="number" step="0.1" name="grid[<?= $s ?>][cycles][<?= $c ?>][apport]" value="<?= e((string)$apportVal) ?>" class="apport-input" data-serre="<?= $s ?>"></td>
                                <?php endfor; ?>
                                <td style="border:none; background:transparent;"></td> <!-- gap -->
                                <td class="fw-bold bg-light">DELTA</td>
                                <td class="fw-bold text-center bg-light" id="delta-ec-<?= $s ?>">0.00</td>
                                <td style="border:none; background:transparent;"></td> <!-- gap -->
                                <td colspan="4" style="border:none; background:transparent;"></td>
                            </tr>

                            <!-- Row 4: Volume Drainage -->
                            <tr>
                                <td class="label-col">Volume Drainage</td>
                                <?php for ($c = 1; $c <= 10; $c++): 
                                    $drainageVal = $serreData['cycles'][$c]['drainage'] ?? '';
                                ?>
                                    <td><input type="number" step="0.1" name="grid[<?= $s ?>][cycles][<?= $c ?>][drainage]" value="<?= e((string)$drainageVal) ?>" class="drainage-input" data-serre="<?= $s ?>"></td>
                                <?php endfor; ?>
                                <td colspan="8" style="border:none; background:transparent;"></td> <!-- gap / empty right space -->
                            </tr>

                            <!-- Row 5: % Drainage -->
                            <tr>
                                <td class="label-col">% Drainage</td>
                                <?php for ($c = 1; $c <= 10; $c++): ?>
                                    <td class="fw-bold" id="pct-<?= $s ?>-<?= $c ?>">0.0%</td>
                                <?php endfor; ?>
                                <td colspan="8" style="border:none; background:transparent;"></td> <!-- gap / empty right space -->
                            </tr>

                            <!-- Spacer row -->
                            <tr style="height: 15px; border:none; background:transparent;"><td colspan="21" style="border:none; background:transparent;"></td></tr>
                        <?php endfor; ?>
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

<script>
document.addEventListener('DOMContentLoaded', function() {
    function calculateGrid() {
        for (let s = 1; s <= 10; s++) {
            let totApport = 0;
            let totDrainage = 0;

            for (let c = 1; c <= 10; c++) {
                let appInput = document.querySelector(`input[name="grid[${s}][cycles][${c}][apport]"]`);
                let drInput = document.querySelector(`input[name="grid[${s}][cycles][${c}][drainage]"]`);
                let pctCell = document.getElementById(`pct-${s}-${c}`);

                let appVal = parseFloat(appInput ? appInput.value : 0) || 0;
                let drVal = parseFloat(drInput ? drInput.value : 0) || 0;

                totApport += appVal;
                totDrainage += drVal;

                let cyclePct = appVal > 0 ? (drVal / appVal) * 100 : 0;
                if (pctCell) {
                    pctCell.textContent = cyclePct.toFixed(1) + '%';
                    if (cyclePct === 0) {
                        pctCell.style.color = '#bfbfbf';
                    } else if (cyclePct < 10) {
                        pctCell.style.color = '#ef4444'; // Red
                    } else if (cyclePct >= 10 && cyclePct < 20) {
                        pctCell.style.color = '#f59e0b'; // Orange
                    } else if (cyclePct >= 20 && cyclePct <= 35) {
                        pctCell.style.color = '#10b981'; // Green
                    } else {
                        pctCell.style.color = '#f59e0b'; // Orange (> 35)
                    }
                }
            }

            let totAppCell = document.getElementById(`tot-app-${s}`);
            let totDrCell = document.getElementById(`tot-dr-${s}`);
            let totPctCell = document.getElementById(`tot-pct-${s}`);

            if (totAppCell) totAppCell.textContent = totApport.toFixed(1);
            if (totDrCell) totDrCell.textContent = totDrainage.toFixed(1);

            let globalPct = totApport > 0 ? (totDrainage / totApport) * 100 : 0;
            if (totPctCell) {
                totPctCell.textContent = globalPct.toFixed(1) + '%';
                if (globalPct === 0) {
                    totPctCell.style.color = '#475569';
                } else if (globalPct < 10) {
                    totPctCell.style.color = '#ef4444'; // Red
                } else if (globalPct >= 10 && globalPct < 20) {
                    totPctCell.style.color = '#f59e0b'; // Orange
                } else if (globalPct >= 20 && globalPct <= 35) {
                    totPctCell.style.color = '#10b981'; // Green
                } else {
                    totPctCell.style.color = '#f59e0b'; // Orange (> 35)
                }
            }

            // Calculate EC Delta (DR - APP)
            let ecAppInput = document.querySelector(`input[name="grid[${s}][ec_apport]"]`);
            let ecDrInput = document.querySelector(`input[name="grid[${s}][ec_drainage]"]`);

            let ecAppVal = parseFloat(ecAppInput ? ecAppInput.value : 0) || 0;
            let ecDrVal = parseFloat(ecDrInput ? ecDrInput.value : 0) || 0;

            let deltaEcCell = document.getElementById(`delta-ec-${s}`);

            if (deltaEcCell) {
                let deltaEc = ecDrVal - ecAppVal;
                deltaEcCell.textContent = deltaEc.toFixed(2);
            }
        }
    }

    document.querySelectorAll('.apport-input, .drainage-input, input[name*="ec_"]').forEach(input => {
        input.addEventListener('input', calculateGrid);
    });

    calculateGrid();
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>



