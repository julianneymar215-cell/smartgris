<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireRole(['rh']);

$pdo = getPDO();
$societeId = societeIdOrFail();

$stmt = $pdo->prepare('SELECT * FROM employes WHERE societe_id = ? ORDER BY created_at DESC');
$stmt->execute([$societeId]);
$employes = $stmt->fetchAll();

$pageTitle = _t('Employés Enregistrés');
$activeMenu = 'dashboard';
include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <h1 class="page-title mb-0"><?= e(_t('Employés Enregistrés')) ?></h1>
    <div class="d-flex gap-2">
        <?php if (!empty($employes)): ?>
            <a href="<?= e(BASE_URL) ?>/dossiers_tous_pdf.php" class="btn btn-primary fw-semibold" target="_blank">
                <i class="bi bi-file-earmark-pdf-fill me-1"></i> <?= e(_t('Dossiers de tous les employés')) ?>
            </a>
        <?php endif; ?>
        <a href="<?= e(BASE_URL) ?>/dashboard_rh.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i><?= e(_t('Retour')) ?></a>
    </div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="mb-0 fw-bold"><i class="bi bi-list-stars text-primary me-2"></i><?= e(_t('Historique d\'Enregistrement')) ?></h5>
        <div style="max-width: 300px; width: 100%;">
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                <input type="text" id="matriculeSearch" class="form-control" placeholder="<?= e(_t('Rechercher par matricule / badge...')) ?>">
            </div>
        </div>
    </div>
    <div class="card-body p-0 table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th class="ps-4"><?= e(_t('Date d\'Ajout')) ?></th>
                    <th><?= e(_t('Matricule')) ?></th>
                    <th><?= e(_t('Nom Complet')) ?></th>
                    <th><?= e(_t('CIN')) ?></th>
                    <th><?= e(_t('Poste')) ?></th>
                    <th><?= e(_t('Téléphone')) ?></th>
                    <th class="text-center"><?= e(_t('Actions')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($employes)): ?>
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted"><?= e(_t('Aucun employé enregistré.')) ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($employes as $emp): ?>
                        <tr>
                            <td class="ps-4 text-secondary">
                                <?= date('d/m/Y H:i', strtotime($emp['created_at'])) ?>
                            </td>
                            <td><span class="badge bg-light text-dark border"><?= e($emp['matricule']) ?></span></td>
                            <td class="fw-semibold"><?= e($emp['nom']) ?> <?= e($emp['prenom']) ?></td>
                            <td><?= e($emp['cin']) ?></td>
                            <td><?= e($emp['poste'] ?: '-') ?></td>
                            <td><?= e($emp['telephone'] ?: '-') ?></td>
                            <td class="text-center">
                                <a href="<?= e(BASE_URL) ?>/dossier_pdf.php?id=<?= (int) $emp['id'] ?>" class="btn btn-sm btn-primary fw-semibold" target="_blank">
                                    <i class="bi bi-file-earmark-pdf-fill me-1"></i> <?= e(_t('Télécharger dossier')) ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<script>
document.getElementById('matriculeSearch')?.addEventListener('keyup', function() {
    const filter = this.value.toLowerCase().trim();
    const rows = document.querySelectorAll('table tbody tr');
    
    rows.forEach(row => {
        if (row.querySelector('td[colspan]')) return;
        const matriculeCell = row.cells[1];
        if (matriculeCell) {
            const text = matriculeCell.textContent || matriculeCell.innerText;
            if (text.toLowerCase().includes(filter)) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        }
    });
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
