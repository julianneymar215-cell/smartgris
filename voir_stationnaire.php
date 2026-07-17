<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/stationnaire_helper.php';
requireRole(['admin']);

$pdo = getPDO();
ensureStationnaireSchema($pdo);
$societeId = societeIdOrFail();
$pageTitle = _t('Consultation Stationnaire');
$activeMenu = 'voir_stationnaire';

$selectedDate = get('date') ?: date('Y-m-d');

// Fetch irrigation records for this date
$stmt = $pdo->prepare('SELECT * FROM stationnaire_irrigations WHERE societe_id = ? AND date_irrigation = ?');
$stmt->execute([$societeId, $selectedDate]);
$irrigationRows = $stmt->fetchAll();

$gridData = [];
$bassinVal = '-';
$secteurVal = '-';
$responsableVal = '-';

foreach ($irrigationRows as $row) {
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

// Fetch mixing records for this date
$stmt = $pdo->prepare('SELECT * FROM stationnaire_melanges WHERE societe_id = ? AND date_melange = ? AND nom_produit IS NOT NULL AND nom_produit != \'\' ORDER BY id ASC');
$stmt->execute([$societeId, $selectedDate]);
$melanges = $stmt->fetchAll();

adminAudit($pdo, 'stationnaire', 'consultation_stationnaire', sprintf(_t('Consultation de la grille stationnaire pour le %s.'), $selectedDate));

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
        font-size: 11px;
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
        font-size: 11px;
    }
    .label-col {
        background-color: #f2f2f2;
        text-align: left;
        font-weight: bold;
        padding-left: 8px;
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
    .white-bg {
        background-color: #ffffff;
    }
    .val-cell {
        font-weight: bold;
        color: #0f172a;
    }
    /* Side-by-side mélanges styles */
    .melange-title-green {
        background-color: #C6EFCE;
        color: #006100;
        font-weight: bold;
        text-align: center;
        font-size: 12px;
    }
    .melange-title-blue {
        background-color: #8EA9DB;
        color: #1F4E78;
        font-weight: bold;
        text-align: center;
        font-size: 12px;
    }
    .melange-hdr-green {
        background-color: #E2EFDA;
        color: #375623;
        font-weight: bold;
    }
    .melange-hdr-blue {
        background-color: #D9E1F2;
        color: #1F4E78;
        font-weight: bold;
    }
</style>

<div class="container-fluid px-4 py-4">
    <!-- Header -->
    <div class="row align-items-center mb-4 g-3">
        <div class="col-12 col-md-6">
            <h1 class="page-title mb-1">Consultation Stationnaire (Lecture seule)</h1>
            <p class="text-muted mb-0">Suivi et supervision de l'activité d'irrigation et de mélange.</p>
        </div>
        <div class="col-12 col-md-6 text-md-end no-print">
            <div class="d-inline-flex flex-wrap gap-2">
                <a href="<?= e(BASE_URL) ?>/export_stationnaire_excel.php?module=irrigation&date_debut=<?= e($selectedDate) ?>&date_fin=<?= e($selectedDate) ?>" class="btn btn-success">
                    <i class="bi bi-file-earmark-excel me-1"></i> Excel Irrigation
                </a>
                <a href="<?= e(BASE_URL) ?>/export_stationnaire_excel.php?module=melange&date_debut=<?= e($selectedDate) ?>&date_fin=<?= e($selectedDate) ?>" class="btn btn-success">
                    <i class="bi bi-file-earmark-excel me-1"></i> Excel Mélange
                </a>
            </div>
        </div>
    </div>

    <!-- Date selector -->
    <div class="card erp-card border-0 mb-4 p-3 no-print">
        <form method="get" class="row align-items-end g-3" id="adminDateForm">
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted">Choisir la date d'observation</label>
                <input type="date" name="date" class="form-control" value="<?= e($selectedDate) ?>" onchange="document.getElementById('adminDateForm').submit()">
            </div>
        </form>
    </div>

    <!-- Nav tabs -->
    <ul class="nav nav-tabs mb-4 no-print" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active fw-bold" id="irrigation-tab" data-bs-toggle="tab" data-bs-target="#irrigation-panel" type="button" role="tab"><i class="bi bi-droplet me-1"></i> Grille d'Irrigation</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-bold" id="melange-tab" data-bs-toggle="tab" data-bs-target="#melange-panel" type="button" role="tab"><i class="bi bi-bezier2 me-1"></i> Suivi Mélange</button>
        </li>
    </ul>

    <!-- Tab content -->
    <div class="tab-content">
        <!-- Irrigation Grid Panel -->
        <div class="tab-pane fade show active" id="irrigation-panel" role="tabpanel">
            <div class="excel-container">
                <!-- Metadata top block -->
                <div class="row g-3 align-items-start mb-3">
                    <div class="col-md-6">
                        <table class="meta-table">
                            <tr>
                                <td class="meta-hdr">Ferme</td>
                                <td class="meta-val">Ferme Principale</td>
                            </tr>
                            <tr>
                                <td class="meta-hdr"><?= e(_t('Date')) ?></td>
                                <td class="meta-val"><?= date('d/m/Y', strtotime($selectedDate)) ?></td>
                            </tr>
                            <tr>
                                <td class="meta-hdr"><?= e(_t('Source d\'eau')) ?></td>
                                <td class="meta-val">Forage / Dessalement</td>
                            </tr>
                        </table>
                    </div>
                    <div class="col-md-6 text-md-end d-flex justify-content-md-end">
                        <table class="meta-table">
                            <tr>
                                <td class="meta-hdr" style="background-color: #e2efda;">Bassin</td>
                                <td class="meta-val"><?= e($bassinVal) ?></td>
                            </tr>
                            <tr>
                                <td class="meta-hdr" style="background-color: #fff2cc;"><?= e(_t('Secteur')) ?></td>
                                <td class="meta-val"><?= e($secteurVal) ?></td>
                            </tr>
                            <tr>
                                <td class="meta-hdr" style="background-color: #f2f2f2;"><?= e(_t('Responsable')) ?></td>
                                <td class="meta-val"><?= e($responsableVal) ?></td>
                            </tr>
                        </table>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="grid-table">
                        <thead>
                            <tr>
                                <th style="width: 35px;"></th>
                                <th style="width: 70px;"><?= e(_t('Serre')) ?></th>
                                <th style="width: 140px;"><?= e(_t('Secteur')) ?></th>
                                <?php for ($c = 1; $c <= 10; $c++): ?>
                                    <th style="width: 60px;"><?= e(_t('Cycle')) ?><?= $c ?></th>
                                <?php endfor; ?>
                                <th style="width: 15px; border:none; background:transparent;"></th>
                                <th style="width: 50px;" class="green-hdr">S1</th>
                                <th style="width: 50px;" class="green-hdr"><?= e(_t('EC')) ?></th>
                                <th style="width: 50px;" class="green-hdr"><?= e(_t('PH')) ?></th>
                                <th style="width: 15px; border:none; background:transparent;"></th>
                                <th style="width: 90px;" class="blue-hdr">serre</th>
                                <th style="width: 75px;" class="blue-hdr">TOTAL APPORT</th>
                                <th style="width: 75px;" class="blue-hdr">TOTAL DRAINAG</th>
                                <th style="width: 65px;" class="blue-hdr">TOTAL %</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php for ($s = 1; $s <= 10; $s++):
                                $serreData = $gridData[$s] ?? [];
                                $ecApp = $serreData['ec_apport'] ?? 0;
                                $phApp = $serreData['ph_apport'] ?? 0;
                                $ecDr = $serreData['ec_drainage'] ?? 0;
                                $phDr = $serreData['ph_drainage'] ?? 0;

                                $totApp = 0.0;
                                $totDr = 0.0;
                                for ($c = 1; $c <= 10; $c++) {
                                    $totApp += (float)($serreData['cycles'][$c]['apport'] ?? 0);
                                    $totDr += (float)($serreData['cycles'][$c]['drainage'] ?? 0);
                                }
                                $totPct = $totApp > 0 ? ($totDr / $totApp) * 100 : 0;
                            ?>
                                <tr>
                                    <td rowspan="5" class="vertical-header">Irrigation N°</td>
                                    <td rowspan="5" class="white-bg fw-bold"><?= e(_t('Serre')) ?><?= $s ?></td>
                                    <td class="label-col">Valeur tensiomètre</td>
                                    <?php for ($c = 1; $c <= 10; $c++): 
                                        $tVal = $serreData['cycles'][$c]['tensiometre'] ?? 0;
                                    ?>
                                        <td class="val-cell"><?= (float)$tVal > 0 ? number_format((float)$tVal, 1) : '-' ?></td>
                                    <?php endfor; ?>
                                    <td style="border:none; background:transparent;"></td>
                                    <td class="fw-bold bg-light">APP</td>
                                    <td class="val-cell yellow-input"><?= (float)$ecApp > 0 ? number_format((float)$ecApp, 2) : '-' ?></td>
                                    <td class="val-cell yellow-input"><?= (float)$phApp > 0 ? number_format((float)$phApp, 2) : '-' ?></td>
                                    <td style="border:none; background:transparent;"></td>
                                    <td rowspan="2" class="fw-bold bg-light">serre<?= $s ?></td>
                                    <td rowspan="2" class="fw-bold text-center"><?= number_format($totApp, 1) ?></td>
                                    <td rowspan="2" class="fw-bold text-center"><?= number_format($totDr, 1) ?></td>
                                    <td rowspan="2" class="fw-bold text-center" style="color: <?= $totPct < 10 ? '#ef4444' : ($totPct > 35 ? '#f59e0b' : '#10b981') ?>"><?= number_format($totPct, 1) ?>%</td>
                                </tr>
                                
                                <tr>
                                    <td class="label-col">Durée</td>
                                    <?php for ($c = 1; $c <= 10; $c++): ?>
                                        <td class="val-cell"><?= (int)($serreData['cycles'][$c]['duree'] ?? 0) ?></td>
                                    <?php endfor; ?>
                                    <td style="border:none; background:transparent;"></td>
                                    <td class="fw-bold bg-light">DR</td>
                                    <td class="val-cell yellow-input"><?= (float)$ecDr > 0 ? number_format((float)$ecDr, 2) : '-' ?></td>
                                    <td class="val-cell yellow-input"><?= (float)$phDr > 0 ? number_format((float)$phDr, 2) : '-' ?></td>
                                    <td style="border:none; background:transparent;"></td>
                                </tr>

                                <tr>
                                    <td class="label-col">Volume Apport</td>
                                    <?php for ($c = 1; $c <= 10; $c++): ?>
                                        <td class="val-cell"><?= number_format((float)($serreData['cycles'][$c]['apport'] ?? 0), 1) ?></td>
                                    <?php endfor; ?>
                                    <td style="border:none; background:transparent;"></td>
                                    <td class="fw-bold bg-light">DELTA</td>
                                    <td class="val-cell bg-light"><?= number_format((float)($ecDr - $ecApp), 2) ?></td>
                                    <td style="border:none; background:transparent;"></td>
                                    <td colspan="4" style="border:none; background:transparent;"></td>
                                </tr>

                                <tr>
                                    <td class="label-col">Volume Drainage</td>
                                    <?php for ($c = 1; $c <= 10; $c++): ?>
                                        <td class="val-cell"><?= number_format((float)($serreData['cycles'][$c]['drainage'] ?? 0), 1) ?></td>
                                    <?php endfor; ?>
                                    <td colspan="9" style="border:none; background:transparent;"></td>
                                </tr>

                                <tr>
                                    <td class="label-col">% Drainage</td>
                                    <?php for ($c = 1; $c <= 10; $c++): 
                                        $app = (float)($serreData['cycles'][$c]['apport'] ?? 0);
                                        $dr = (float)($serreData['cycles'][$c]['drainage'] ?? 0);
                                        $pct = $app > 0 ? ($dr / $app) * 100 : 0;
                                    ?>
                                        <td class="fw-bold" style="color: <?= $pct == 0 ? '#bfbfbf' : ($pct < 10 ? '#ef4444' : ($pct > 35 ? '#f59e0b' : '#10b981')) ?>"><?= number_format($pct, 1) ?>%</td>
                                    <?php endfor; ?>
                                    <td colspan="9" style="border:none; background:transparent;"></td>
                                </tr>

                                <tr style="height: 15px; border:none; background:transparent;"><td colspan="23" style="border:none; background:transparent;"></td></tr>
                            <?php endfor; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Mélange Panel -->
        <div class="tab-pane fade" id="melange-panel" role="tabpanel">
            <div class="excel-container">
                <div class="table-responsive">
                    <table class="grid-table" style="max-width: 800px; margin: 0 auto;">
                        <thead>
                            <tr>
                                <th colspan="5" class="melange-title-green" style="height: 30px;">SUIVI MELANGE ANGRIE</th>
                            </tr>
                            <tr>
                                <th class="melange-hdr-green" style="width: 150px;">date</th>
                                <th class="melange-hdr-green" style="width: 250px;">Nom de Produit</th>
                                <th class="melange-hdr-green" style="width: 120px;">BAC A</th>
                                <th class="melange-hdr-green" style="width: 120px;">BAC B</th>
                                <th class="melange-hdr-green" style="width: 120px;">BAC ACIDE</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($melanges)): ?>
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-muted">Aucun mélange enregistré à cette date.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($melanges as $row): ?>
                                    <tr>
                                        <td><?= date('d/m/Y', strtotime($row['date_melange'])) ?></td>
                                        <td class="text-start fw-bold"><?= e($row['nom_produit'] ?? '-') ?></td>
                                        <td class="val-cell text-end"><?= number_format((float)$row['bag_a'], 2) ?></td>
                                        <td class="val-cell text-end"><?= number_format((float)$row['bag_b'], 2) ?></td>
                                        <td class="val-cell text-end"><?= number_format((float)$row['bag_acide'], 2) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
