<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireRole(['admin']);

$pdo = getPDO();
$societeId = societeIdOrFail();
$pageTitle = _t('Feuille de Présence');
$activeMenu = 'voir_presence';

$periode = get('periode', '1');
$mois = get('mois', date('Y-m'));

list($annee, $moisNum) = explode('-', $mois);
$dernierJourMois = (int)date('t', strtotime($mois . '-01'));

if ($periode === '1') {
    $dateDebut = $annee . '-' . $moisNum . '-01';
    $dateFin = $annee . '-' . $moisNum . '-15';
    $joursRange = range(1, 15);
} elseif ($periode === '2') {
    $dateDebut = $annee . '-' . $moisNum . '-16';
    $dateFin = date('Y-m-t', strtotime($mois . '-01'));
    $joursRange = range(16, $dernierJourMois);
} elseif (str_starts_with($periode, 'd-')) {
    $day = (int)substr($periode, 2);
    if ($day < 1) $day = 1;
    if ($day > $dernierJourMois) $day = $dernierJourMois;
    $dateDebut = sprintf('%s-%s-%02d', $annee, $moisNum, $day);
    $dateFin = $dateDebut;
    $joursRange = [$day];
} else {
    $dateDebut = $annee . '-' . $moisNum . '-01';
    $dateFin = $annee . '-' . $moisNum . '-15';
    $joursRange = range(1, 15);
}

$totalJoursInPeriod = count($joursRange);

// Fetch all active employees
$stmt = $pdo->prepare('SELECT id, nom, prenom, matricule, numero_badge FROM employes WHERE societe_id = ? ORDER BY nom, prenom');
$stmt->execute([$societeId]);
$activeEmployes = $stmt->fetchAll();

$totauxParEmploye = [];
foreach ($activeEmployes as $e) {
    $totauxParEmploye[$e['id']] = [
        'id' => $e['id'],
        'nom' => $e['nom'],
        'prenom' => $e['prenom'],
        'matricule' => $e['matricule'],
        'heures_normales' => 0,
        'heures_supplementaires' => 0,
        'salaire_total' => 0,
        'jours_travailles' => 0,
        'jours' => []
    ];
}

// Fetch pointages in period
$stmt = $pdo->prepare('SELECT p.* FROM pointages p WHERE p.societe_id = ? AND p.date_pointage BETWEEN ? AND ?');
$stmt->execute([$societeId, $dateDebut, $dateFin]);
$pointages = $stmt->fetchAll();

foreach ($pointages as $p) {
    $empId = $p['employe_id'];
    if (!isset($totauxParEmploye[$empId])) {
        continue;
    }
    
    $totauxParEmploye[$empId]['heures_normales'] += $p['heures_normales'];
    $totauxParEmploye[$empId]['heures_supplementaires'] += $p['heures_supplementaires'];
    $totauxParEmploye[$empId]['salaire_total'] += $p['salaire_journalier'];
    
    $jourNum = (int)date('j', strtotime($p['date_pointage']));
    $totauxParEmploye[$empId]['jours'][$jourNum] = $p['heures_travaillees'];
}

// Post-calculate presence counts
foreach ($totauxParEmploye as $empId => $data) {
    $presentDays = 0;
    foreach ($data['jours'] as $jVal) {
        if ($jVal > 0) {
            $presentDays++;
        }
    }
    $totauxParEmploye[$empId]['jours_travailles'] = $presentDays;
}

$totalHeuresNormales = 0;
$totalHeuresSupp = 0;
$totalSalaire = 0;
$totalJours = 0;
$totalAbsences = 0;
foreach ($totauxParEmploye as $emp) {
    $totalHeuresNormales += $emp['heures_normales'];
    $totalHeuresSupp += $emp['heures_supplementaires'];
    $totalSalaire += $emp['salaire_total'];
    $totalJours += $emp['jours_travailles'];
    $totalAbsences += ($totalJoursInPeriod - $emp['jours_travailles']);
}

include __DIR__ . '/includes/header.php';
?>

<h1 class="page-title"><?= e(_t('Feuille de Présence')) ?></h1>

<!-- Section 1: Filters Bar -->
<div class="card shadow-sm mb-3">
    <div class="card-body py-3 px-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <h6 class="fw-semibold mb-0 text-secondary">
                <i class="bi bi-calendar-range text-primary"></i> 
                <?= e(_t('Période:')) ?> <span class="text-dark"><?= e(date('d/m/Y', strtotime($dateDebut))) ?> - <?= e(date('d/m/Y', strtotime($dateFin))) ?></span>
            </h6>
            <form method="get" class="d-flex flex-wrap gap-2">
                <select name="periode" class="form-select" style="width: 150px;">
                    <option value="1" <?= $periode === '1' ? 'selected' : '' ?>><?= e(_t('1er au 15')) ?></option>
                    <option value="2" <?= $periode === '2' ? 'selected' : '' ?>><?= e(_t('16 à la fin')) ?></option>
                    <optgroup label="<?= e(_t('Jour par jour')) ?>">
                        <?php for ($i = 1; $i <= $dernierJourMois; $i++): ?>
                            <option value="d-<?= $i ?>" <?= $periode === "d-$i" ? 'selected' : '' ?>><?= e(_t('Jour ' . $i)) ?></option>
                        <?php endfor; ?>
                    </optgroup>
                </select>
                <input type="month" name="mois" class="form-control" style="width: 150px;" value="<?= e($mois) ?>">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-filter"></i><?= e(_t('Filtrer')) ?></button>
                <a href="<?= e(BASE_URL) ?>/export_rh_excel.php?periode=<?= e($periode) ?>&mois=<?= e($mois) ?>" class="btn btn-success">
                    <i class="bi bi-file-earmark-excel"></i><?= e(_t('Export Excel')) ?></a>
            </form>
        </div>
    </div>
</div>

<!-- Section 2: KPI Cards (4 cards, single line) -->
<div class="row g-3 mb-3">
    <div class="col-md-3 col-6">
        <div class="card shadow-sm h-100 border-0">
            <div class="card-body p-3 d-flex align-items-center gap-3">
                <div class="p-3 rounded-3 bg-success bg-opacity-10 text-success">
                    <i class="bi bi-check-circle fs-2"></i>
                </div>
                <div class="flex-grow-1">
                    <small class="text-muted"><?= e(_t('Présences')) ?></small>
                    <h3 class="fw-bold mb-0 text-success"><?= e((string)$totalJours) ?></h3>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card shadow-sm h-100 border-0">
            <div class="card-body p-3 d-flex align-items-center gap-3">
                <div class="p-3 rounded-3 bg-primary bg-opacity-10 text-primary">
                    <i class="bi bi-calendar-check fs-2"></i>
                </div>
                <div class="flex-grow-1">
                    <small class="text-muted">Jours Travaillés</small>
                    <h3 class="fw-bold mb-0 text-primary"><?= e((string)$totalJours) ?></h3>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card shadow-sm h-100 border-0">
            <div class="card-body p-3 d-flex align-items-center gap-3">
                <div class="p-3 rounded-3 bg-warning bg-opacity-10 text-warning-emphasis">
                    <i class="bi bi-bag-plus fs-2"></i>
                </div>
                <div class="flex-grow-1">
                    <small class="text-muted">Heures Supp</small>
                    <h3 class="fw-bold mb-0 text-warning-emphasis"><?= number_format((float)$totalHeuresSupp, 1) ?></h3>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="card shadow-sm h-100 border-0">
            <div class="card-body p-3 d-flex align-items-center gap-3">
                <div class="p-3 rounded-3 bg-info bg-opacity-10 text-info">
                    <i class="bi bi-cash-stack fs-2"></i>
                </div>
                <div class="flex-grow-1">
                    <small class="text-muted">Masse Salariale</small>
                    <h5 class="fw-bold mb-0 text-info"><?= number_format((float)$totalSalaire, 0, ',', ' ') ?> DH</h5>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Section 3: Main Table -->
<div class="card shadow-sm border-0">
    <div class="card-header bg-white px-4 py-3 d-flex flex-wrap justify-content-between align-items-center gap-2 border-0 border-bottom">
        <h5 class="mb-0 fw-semibold">
            <i class="bi bi-people text-primary"></i> Liste des Employés
        </h5>
        <div>
            <div class="input-group input-group-sm" style="width: 250px;">
                <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                <input type="text" id="employeeSearch" class="form-control border-start-0 ps-0" placeholder="Rechercher un employé...">
            </div>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="px-4">Employé</th>
                        <th class="px-3 text-nowrap"><?= e(_t('Matricule')) ?></th>
                        <th class="px-3 text-center">Jours</th>
                        <th class="px-3 text-center">H. Normales</th>
                        <th class="px-3 text-center">H. Supplémentaires</th>
                        <th class="px-3 text-center">Total (<?= $totalJoursInPeriod ?>j)</th>
                        <th class="px-4 text-end"></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($totauxParEmploye)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-1 mb-2 d-block"></i>
                                Aucun pointage pour cette période
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($totauxParEmploye as $emp): ?>
                            <tr class="employee-row" data-name="<?= e(strtolower($emp['prenom'] . ' ' . $emp['nom'])) ?>" data-matricule="<?= e(strtolower($emp['matricule'])) ?>">
                                <td class="px-4">
                                    <strong><?= e($emp['prenom'] . ' ' . $emp['nom']) ?></strong>
                                </td>
                                <td class="px-3 text-nowrap"><code class="text-primary"><?= e($emp['matricule']) ?></code></td>
                                <td class="px-3 text-center"><span class="badge bg-info-subtle text-info-emphasis px-3 py-1 rounded-pill"><?= e((string)$emp['jours_travailles']) ?></span></td>
                                <td class="px-3 text-center fw-semibold"><?= number_format((float)$emp['heures_normales'], 1) ?> h</td>
                                <td class="px-3 text-center fw-semibold text-warning-emphasis"><?= number_format((float)$emp['heures_supplementaires'], 1) ?> h</td>
                                <td class="px-3 text-center fw-semibold text-primary"><?= number_format((float)$emp['salaire_total'], 0, ',', ' ') ?> DH</td>
                                <td class="px-4 text-end">
                                    <button class="btn btn-outline-primary btn-sm" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#detailsModal"
                                            data-employe='<?= json_encode($emp, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>'
                                            data-jours='<?= json_encode($joursRange, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>'>
                                        <i class="bi bi-eye"></i> Détails
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot class="table-light fw-bold border-top border-2">
                    <tr>
                        <td class="px-4">Total</td>
                        <td class="px-3"></td>
                        <td class="px-3 text-center"><span class="badge bg-primary px-3 py-1 rounded-pill"><?= $totalJours ?> j</span></td>
                        <td class="px-3 text-center"><?= number_format($totalHeuresNormales, 1) ?> h</td>
                        <td class="px-3 text-center text-warning-emphasis"><?= number_format($totalHeuresSupp, 1) ?> h</td>
                        <td class="px-3 text-center text-primary"><?= number_format($totalSalaire, 0, ',', ' ') ?> DH</td>
                        <td class="px-4"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<!-- Section 4: Details Modal -->
<div class="modal fade" id="detailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-light border-0">
                <h5 class="modal-title fw-semibold" id="detailsModalLabel">
                    <i class="bi bi-person-lines-fill text-primary"></i> Feuille de Présence
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="detailsModalBody">
                <!-- Content will be injected via JS -->
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= e(_t('Fermer')) ?></button>
            </div>
        </div>
    </div>
</div>

<script>
const detailsModal = document.getElementById('detailsModal');
detailsModal.addEventListener('show.bs.modal', function (event) {
    const button = event.relatedTarget;
    const employe = JSON.parse(button.getAttribute('data-employe'));
    const joursRange = JSON.parse(button.getAttribute('data-jours'));
    
    document.getElementById('detailsModalLabel').innerHTML = 
        '<i class="bi bi-person-lines-fill text-primary"></i> Feuille de Présence: ' + employe.prenom + ' ' + employe.nom;
    
    let html = '<div class="mb-3"><small class="text-muted">Matricule:</small> <strong class="ms-2"><code class="text-primary">' + employe.matricule + '</code></strong></div>';
    html += '<div class="table-responsive">';
    html += '<table class="table table-bordered align-middle">';
    html += '<thead class="table-light"><tr><th>Jour</th><th><?= e(_t('Statut')) ?></th></tr></thead>';
    html += '<tbody>';
    
    joursRange.forEach(jour => {
        let statusClass = 'table-danger';
        let statusText = 'Absent';
        let heuresText = '';
        
        if (employe.jours[jour] && employe.jours[jour] > 0) {
            statusClass = 'table-success';
            statusText = 'Présent';
            heuresText = ' (' + Number(employe.jours[jour]).toFixed(1) + 'h)';
        }
        
        html += '<tr class="' + statusClass + '">';
        html += '<td class="fw-semibold">Jour ' + jour + '</td>';
        html += '<td class="fw-semibold">' + statusText + heuresText + '</td>';
        html += '</tr>';
    });
    
    html += '</tbody></table></div>';
    
    document.getElementById('detailsModalBody').innerHTML = html;
});

// Employee list real-time search
document.getElementById('employeeSearch').addEventListener('input', function() {
    const q = this.value.toLowerCase().trim();
    const rows = document.querySelectorAll('.employee-row');
    rows.forEach(row => {
        const name = row.getAttribute('data-name');
        const matricule = row.getAttribute('data-matricule');
        if (name.includes(q) || matricule.includes(q)) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
