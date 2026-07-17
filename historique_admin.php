<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/stationnaire_helper.php';
requireRole(['admin']);

$pdo = getPDO();
ensureStationnaireSchema($pdo);
$societeId = societeIdOrFail();
$pageTitle = _t('Historique admin');
$activeMenu = 'historique_admin';

$module = trim(get('module'));
$dateJour = get('date_jour');

$sql = 'SELECT * FROM admin_action_logs WHERE societe_id = ?';
$params = [$societeId];

if ($module !== '') {
    $sql .= ' AND module = ?';
    $params[] = $module;
}

if ($dateJour !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateJour)) {
    $sql .= ' AND DATE(created_at) = ?';
    $params[] = $dateJour;
}

$sql .= ' ORDER BY created_at DESC LIMIT 200';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$modules = $pdo->prepare('SELECT DISTINCT module FROM admin_action_logs WHERE societe_id = ? ORDER BY module ASC');
$modules->execute([$societeId]);
$listeModules = $modules->fetchAll(PDO::FETCH_COLUMN);

include __DIR__ . '/includes/header.php';
?>

<style>
    .erp-card {
        background: #ffffff;
        border: none;
        border-radius: 14px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.03);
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

<h1 class="page-title"><?= e(_t('Historique admin')) ?></h1>

<div class="container-fluid px-4 py-4">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <p class="text-muted mb-0">Date, heure, utilisateur, rôle et action de toutes les opérations journalisées, visibles par l’admin.</p>
        </div>
        <div class="d-flex flex-wrap gap-2 no-print">
            <button type="button" class="btn btn-outline-primary" onclick="window.print()">
                <i class="bi bi-printer me-1"></i><?= e(_t('Imprimer')) ?></button>
        </div>
    </div>

    <div class="card erp-card border-0 mb-4 no-print">
        <div class="erp-card-header">
            <h5 class="mb-0 fw-bold text-dark"><i class="bi bi-funnel text-primary me-2"></i><?= e(_t('Filtres')) ?></h5>
        </div>
        <div class="card-body p-4">
            <form method="get" class="row g-3">
                <div class="col-md-5">
                    <label class="form-label small fw-semibold text-muted"><?= e(_t('Module')) ?></label>
                    <select name="module" class="form-select">
                        <option value=""><?= e(_t('Tous les modules')) ?></option>
                        <?php foreach ($listeModules as $moduleOption): ?>
                            <option value="<?= e($moduleOption) ?>" <?= $module === $moduleOption ? 'selected' : '' ?>><?= e($moduleOption) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold text-muted"><?= e(_t('Jour')) ?></label>
                    <input type="date" name="date_jour" class="form-control" value="<?= e($dateJour) ?>">
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100"><?= e(_t('Filtrer')) ?></button>
                </div>
            </form>
        </div>
    </div>

    <div class="card erp-card border-0">
        <div class="erp-card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-bold text-dark"><i class="bi bi-journal-text text-primary me-2"></i>Journal des actions</h5>
            <span class="badge bg-light text-dark border"><?= count($logs) ?> événement(s)</span>
        </div>
        <div class="card-body p-0 table-responsive">
            <table class="table table-hover table-erp align-middle mb-0">
                <thead>
                    <tr>
                        <th class="ps-4"><?= e(_t('Date')) ?></th>
                        <th>Heure</th>
                        <th><?= e(_t('Utilisateur')) ?></th>
                        <th><?= e(_t('Rôle')) ?></th>
                        <th>Module</th>
                        <th>Action</th>
                        <th>Détail</th>
                        <th class="pe-4">IP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr><td colspan="8" class="text-center py-5 text-muted">Aucune action trouvée.</td></tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td class="ps-4"><?= e(date('d/m/Y', strtotime($log['created_at']))) ?></td>
                                <td><?= e(date('H:i:s', strtotime($log['created_at']))) ?></td>
                                <td><?= e($log['user_nom'] ?? $log['admin_nom'] ?? _t('Utilisateur')) ?></td>
                                <td><?= e($log['user_role'] ?? 'admin') ?></td>
                                <td><span class="badge bg-light text-dark border"><?= e($log['module']) ?></span></td>
                                <td><?= e($log['action_type']) ?></td>
                                <td><?= e($log['details'] ?: '-') ?></td>
                                <td class="pe-4"><?= e($log['ip_address'] ?: '-') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
