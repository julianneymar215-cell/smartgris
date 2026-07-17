<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireRole(['magasinier']);

$pdo = getPDO();
$societeId = societeIdOrFail();

// Fetch categories for the filter
$stmt = $pdo->prepare('SELECT id, nom FROM categories_produits WHERE societe_id = ? ORDER BY nom ASC');
$stmt->execute([$societeId]);
$categories = $stmt->fetchAll();

$categorieFiltre = (int) get('categorie_id', 0);

if ($categorieFiltre > 0) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM produits WHERE societe_id = ? AND categorie_id = ?');
    $stmt->execute([$societeId, $categorieFiltre]);
    $nbProduits = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare('SELECT COALESCE(SUM(quantite), 0) FROM produits WHERE societe_id = ? AND categorie_id = ?');
    $stmt->execute([$societeId, $categorieFiltre]);
    $totalStock = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare('SELECT p.nom, p.quantite, c.nom AS categorie_nom 
        FROM produits p 
        LEFT JOIN categories_produits c ON c.id = p.categorie_id 
        WHERE p.societe_id = ? AND p.categorie_id = ? 
        ORDER BY p.nom ASC');
    $stmt->execute([$societeId, $categorieFiltre]);
    $produitsDetailList = $stmt->fetchAll();
} else {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM produits WHERE societe_id = ?');
    $stmt->execute([$societeId]);
    $nbProduits = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare('SELECT COALESCE(SUM(quantite), 0) FROM produits WHERE societe_id = ?');
    $stmt->execute([$societeId]);
    $totalStock = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare('SELECT p.nom, p.quantite, c.nom AS categorie_nom 
        FROM produits p 
        LEFT JOIN categories_produits c ON c.id = p.categorie_id 
        WHERE p.societe_id = ? 
        ORDER BY c.nom ASC, p.nom ASC');
    $stmt->execute([$societeId]);
    $produitsDetailList = $stmt->fetchAll();
}

$user = currentUser();
$pageTitle = _t('Dashboard Magasinier') . ' - ' . ($user['societe_nom'] ?? '');
$activeMenu = 'dashboard';
include __DIR__ . '/includes/header.php';
?>

<h1 class="page-title"><?= e($pageTitle) ?></h1>

<!-- Category Filter -->
<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-md-8">
                <label class="form-label fw-semibold text-muted small">Filtrer par Catégorie de Produit (Kilo/Litre/Pièce se calculent séparément)</label>
                <select name="categorie_id" class="form-select" onchange="this.form.submit()">
                    <option value="0">Toutes les catégories (Tous les produits)</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int) $cat['id'] ?>" <?= $categorieFiltre === (int) $cat['id'] ? 'selected' : '' ?>>
                            <?= e($cat['nom']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <a href="dashboard_magasinier.php" class="btn btn-outline-secondary w-100">
                    <i class="bi bi-arrow-clockwise"></i> Réinitialiser
                </a>
            </div>
        </form>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-md-6" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="#detailsModal">
        <div class="stat-card stat-primary">
            <div class="stat-icon"><i class="bi bi-box-seam"></i></div>
            <div class="stat-info">
                <h3><?= $nbProduits ?></h3>
                <p><?= e(_t('Produits référencés')) ?></p>
            </div>
        </div>
    </div>
    <div class="col-md-6" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="#detailsModal">
        <div class="stat-card stat-warning">
            <div class="stat-icon"><i class="bi bi-stack"></i></div>
            <div class="stat-info">
                <h3><?= $totalStock ?></h3>
                <p><?= e(_t('Quantité totale en stock')) ?></p>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white">
        <h5 class="mb-0"><i class="bi bi-boxes"></i> <?= e(_t('Gestion du stock')) ?></h5>
    </div>
    <div class="card-body">
        <p><?= e(_t('Ajoutez des produits, enregistrez les entrées et sorties de stock.')) ?></p>
        <a href="<?= e(BASE_URL) ?>/stock.php" class="btn btn-primary">
            <i class="bi bi-plus-circle"></i> <?= e(_t('Gérer le stock')) ?>
        </a>
        <a href="<?= e(BASE_URL) ?>/export_stock_excel.php" class="btn btn-success ms-2">
            <i class="bi bi-file-earmark-excel"></i> <?= e(_t('Export Excel')) ?>
        </a>
    </div>
</div>

<!-- Details Modal -->
<div class="modal fade" id="detailsModal" tabindex="-1" aria-labelledby="detailsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-primary" id="detailsModalLabel">
                    <i class="bi bi-box-seam text-primary me-2"></i>Détail des Produits en Stock
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <div class="table-responsive">
                    <table class="table table-striped align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Catégorie</th>
                                <th>Nom du Produit</th>
                                <th class="text-end pe-3">Quantité en Stock</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($produitsDetailList)): ?>
                                <tr><td colspan="3" class="text-center py-4 text-muted">Aucun produit trouvé.</td></tr>
                            <?php else: ?>
                                <?php foreach ($produitsDetailList as $p): ?>
                                    <tr>
                                        <td class="ps-3"><span class="badge bg-light text-dark border"><?= e($p['categorie_nom']) ?></span></td>
                                        <td><strong class="text-dark"><?= e($p['nom']) ?></strong></td>
                                        <td class="text-end pe-3">
                                            <span class="badge rounded-pill px-3 py-1.5 fs-6 <?= (int) $p['quantite'] <= 5 ? 'bg-danger-subtle text-danger' : 'bg-primary-subtle text-primary' ?>">
                                                <?= (int) $p['quantite'] ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fermer</button>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
