<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireRole(['admin']);

$pdo = getPDO();
$societeId = societeIdOrFail();
$pageTitle = _t('Consultation Magasinier (lecture seule)');
$activeMenu = 'voir_magasinier';

// Get all categories
$stmt = $pdo->prepare('SELECT id, nom FROM categories_produits WHERE societe_id = ? ORDER BY nom ASC');
$stmt->execute([$societeId]);
$allCategories = $stmt->fetchAll();

$categorieFiltre = (int) get('categorie_id', 0);
$rechercheProduit = get('q');
$typeFiltre = get('type');
$dateDebut = get('date_debut');
$dateFin = get('date_fin');
$rechercheProduitMvt = get('q_produit', '');
$numeroBonFiltre = get('numero_bon');
$filterCategorieId = (int) get('filter_categorie_id', 0);

// Query products
$sqlProduits = 'SELECT p.id, p.nom, p.quantite AS stock_restant, p.categorie_id, c.nom AS categorie_nom,
    COALESCE(SUM(CASE WHEN m.type = "entree" THEN m.quantite ELSE 0 END), 0) AS total_entrees,
    COALESCE(SUM(CASE WHEN m.type = "sortie" THEN m.quantite ELSE 0 END), 0) AS total_sorties
    FROM produits p
    LEFT JOIN mouvements_stock m ON m.produit_id = p.id AND m.societe_id = p.societe_id
    LEFT JOIN categories_produits c ON c.id = p.categorie_id
    WHERE p.societe_id = ?';
$paramsProduits = [$societeId];

if ($categorieFiltre > 0) {
    $sqlProduits .= ' AND p.categorie_id = ?';
    $paramsProduits[] = $categorieFiltre;
}

if ($rechercheProduit !== '') {
    $sqlProduits .= ' AND p.nom LIKE ?';
    $paramsProduits[] = '%' . $rechercheProduit . '%';
}

$sqlProduits .= ' GROUP BY p.id, p.nom, p.quantite, p.categorie_id, c.nom ORDER BY c.nom ASC, p.nom ASC';

$stmt = $pdo->prepare($sqlProduits);
$stmt->execute($paramsProduits);
$produits = $stmt->fetchAll();

// Group products by category
$produitsParCategorie = [];
foreach ($produits as $p) {
    $catNom = $p['categorie_nom'] ?? _t('Sans catégorie');
    if (!isset($produitsParCategorie[$catNom])) {
        $produitsParCategorie[$catNom] = [];
    }
    $produitsParCategorie[$catNom][] = $p;
}

// Query movements
$sqlMvt = 'SELECT m.*, p.nom AS produit_nom, c.nom AS categorie_nom FROM mouvements_stock m
    INNER JOIN produits p ON p.id = m.produit_id
    LEFT JOIN categories_produits c ON c.id = p.categorie_id
    WHERE m.societe_id = ?';
$paramsMvt = [$societeId];

if ($typeFiltre !== '' && in_array($typeFiltre, ['entree', 'sortie'], true)) {
    $sqlMvt .= ' AND m.type = ?';
    $paramsMvt[] = $typeFiltre;
}

if ($dateDebut !== '') {
    $sqlMvt .= ' AND m.date_mouvement >= ?';
    $paramsMvt[] = $dateDebut;
}

if ($dateFin !== '') {
    $sqlMvt .= ' AND m.date_mouvement <= ?';
    $paramsMvt[] = $dateFin;
}

if ($rechercheProduitMvt !== '') {
    $sqlMvt .= ' AND p.nom LIKE ?';
    $paramsMvt[] = '%' . $rechercheProduitMvt . '%';
}

if ($filterCategorieId > 0) {
    $sqlMvt .= ' AND p.categorie_id = ?';
    $paramsMvt[] = $filterCategorieId;
} elseif ($categorieFiltre > 0) {
    $sqlMvt .= ' AND p.categorie_id = ?';
    $paramsMvt[] = $categorieFiltre;
}

if ($numeroBonFiltre !== '') {
    $sqlMvt .= ' AND m.numero_bon LIKE ?';
    $paramsMvt[] = '%' . $numeroBonFiltre . '%';
}

$sqlMvt .= ' ORDER BY m.created_at DESC LIMIT 100';

$stmt = $pdo->prepare($sqlMvt);
$stmt->execute($paramsMvt);
$mouvements = $stmt->fetchAll();

// Stats calculation
if ($categorieFiltre > 0) {
    $stmtStats = $pdo->prepare('SELECT COUNT(*) FROM produits WHERE societe_id = ? AND categorie_id = ?');
    $stmtStats->execute([$societeId, $categorieFiltre]);
    $statTotalProduits = (int) $stmtStats->fetchColumn();

    $stmtStats = $pdo->prepare('SELECT COALESCE(SUM(m.quantite), 0) FROM mouvements_stock m JOIN produits p ON m.produit_id = p.id WHERE m.societe_id = ? AND p.categorie_id = ? AND m.type = "entree"');
    $stmtStats->execute([$societeId, $categorieFiltre]);
    $statTotalEntrees = (int) $stmtStats->fetchColumn();

    $stmtStats = $pdo->prepare('SELECT COALESCE(SUM(m.quantite), 0) FROM mouvements_stock m JOIN produits p ON m.produit_id = p.id WHERE m.societe_id = ? AND p.categorie_id = ? AND m.type = "sortie"');
    $stmtStats->execute([$societeId, $categorieFiltre]);
    $statTotalSorties = (int) $stmtStats->fetchColumn();

    $stmt = $pdo->prepare('SELECT p.nom, p.quantite, c.nom AS categorie_nom 
        FROM produits p 
        LEFT JOIN categories_produits c ON c.id = p.categorie_id 
        WHERE p.societe_id = ? AND p.categorie_id = ? 
        ORDER BY p.nom ASC');
    $stmt->execute([$societeId, $categorieFiltre]);
    $produitsDetailList = $stmt->fetchAll();
} else {
    $stmtStats = $pdo->prepare('SELECT COUNT(*) FROM produits WHERE societe_id = ?');
    $stmtStats->execute([$societeId]);
    $statTotalProduits = (int) $stmtStats->fetchColumn();

    $stmtStats = $pdo->prepare('SELECT COALESCE(SUM(quantite), 0) FROM mouvements_stock WHERE societe_id = ? AND type = "entree"');
    $stmtStats->execute([$societeId]);
    $statTotalEntrees = (int) $stmtStats->fetchColumn();

    $stmtStats = $pdo->prepare('SELECT COALESCE(SUM(quantite), 0) FROM mouvements_stock WHERE societe_id = ? AND type = "sortie"');
    $stmtStats->execute([$societeId]);
    $statTotalSorties = (int) $stmtStats->fetchColumn();

    $stmt = $pdo->prepare('SELECT p.nom, p.quantite, c.nom AS categorie_nom 
        FROM produits p 
        LEFT JOIN categories_produits c ON c.id = p.categorie_id 
        WHERE p.societe_id = ? 
        ORDER BY c.nom ASC, p.nom ASC');
    $stmt->execute([$societeId]);
    $produitsDetailList = $stmt->fetchAll();
}

include __DIR__ . '/includes/header.php';
?>

<style>
    /* Custom ERP styling for Read-Only Stock */
    .erp-stat-card {
        background: #ffffff;
        border: none;
        border-radius: 14px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.03);
        border-left: 4px solid transparent;
        transition: all 0.25s ease;
    }
    .erp-stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.06);
    }
    .erp-stat-card.blue { border-left-color: #3b82f6; }
    .erp-stat-card.green { border-left-color: #10b981; }
    .erp-stat-card.orange { border-left-color: #f59e0b; }

    .erp-stat-icon {
        width: 52px;
        height: 52px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
    }
    .erp-stat-card.blue .erp-stat-icon { background-color: #eff6ff; color: #3b82f6; }
    .erp-stat-card.green .erp-stat-icon { background-color: #ecfdf5; color: #10b981; }
    .erp-stat-card.orange .erp-stat-icon { background-color: #fffbeb; color: #f59e0b; }

    .erp-card {
        background: #ffffff;
        border: none;
        border-radius: 14px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.03);
        margin-bottom: 1.5rem;
    }
    .erp-card-header {
        background: transparent;
        border-bottom: 1px solid #f1f5f9;
        padding: 1.25rem 1.5rem;
    }
    .erp-tab-link {
        border: 1px solid transparent !important;
        border-radius: 30px !important;
        padding: 0.5rem 1.25rem !important;
        font-weight: 500;
        color: #64748b !important;
        transition: all 0.2s ease;
    }
    .erp-tab-link:hover {
        background-color: #f1f5f9;
        color: #334155 !important;
    }
    .erp-tab-link.active {
        background-color: #4f46e5 !important;
        color: #ffffff !important;
        box-shadow: 0 4px 12px rgba(79, 70, 229, 0.2);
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
    .stock-badge-low {
        background-color: #fee2e2;
        color: #ef4444;
    }
    .stock-badge-healthy {
        background-color: #e0e7ff;
        color: #4f46e5;
    }
</style>

<h1 class="page-title">Consultation Magasinier (lecture seule)</h1>

<div class="container-fluid px-4 py-4">
    <!-- Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <p class="text-muted mb-0">
                <span class="badge bg-light text-dark border"><i class="bi bi-eye"></i><?= e(_t('Lecture seule')) ?></span>
                Consultez l'état général du stock et l'historique complet des mouvements.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2 no-print">
            <a href="<?= e(BASE_URL) ?>/voir_magasinier.php" class="btn btn-outline-secondary px-3">
                <i class="bi bi-arrow-clockwise me-1"></i> Actualiser
            </a>
            <a href="<?= e(BASE_URL) ?>/mouvement_dossiers_tous.php?date_debut=<?= urlencode($dateDebut) ?>&date_fin=<?= urlencode($dateFin) ?>&filter_categorie_id=<?= $filterCategorieId ?>&q_produit=<?= urlencode($rechercheProduitMvt) ?>&filter_numero_bon=<?= urlencode($numeroBonFiltre) ?>" target="_blank" class="btn btn-outline-danger px-3">
                <i class="bi bi-file-earmark-pdf-fill me-1"></i> Tous les dossiers
            </a>
            <?php if ($categorieFiltre > 0): ?>
                <a href="<?= e(BASE_URL) ?>/export_stock_excel.php?categorie_id=<?= $categorieFiltre ?>" class="btn btn-success px-3">
                    <i class="bi bi-file-earmark-excel me-1"></i> Export Excel Catégorie
                </a>
            <?php endif; ?>
            <a href="<?= e(BASE_URL) ?>/export_stock_excel.php?export_all=1" class="btn btn-primary px-3">
                <i class="bi bi-file-earmark-excel me-1"></i> Export Excel Global
            </a>
            <button type="button" class="btn btn-outline-primary px-3" onclick="window.print()">
                <i class="bi bi-printer me-1"></i><?= e(_t('Imprimer')) ?></button>
        </div>
    </div>

    <!-- Filters Block (Category -> Product) -->
    <div class="card erp-card border-0 mb-4 no-print shadow-sm" style="border-radius: 14px;">
        <div class="card-body p-4">
            <form method="get" id="mainFilterForm" class="row g-3 align-items-end">
                <div class="col-md-5">
                    <label class="form-label text-muted small fw-semibold"><i class="bi bi-folder2 me-1"></i>Catégorie (Fiea)</label>
                    <select name="categorie_id" class="form-select" onchange="this.form.submit()">
                        <option value="0">Toutes les catégories</option>
                        <?php foreach ($allCategories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= $categorieFiltre === (int) $cat['id'] ? 'selected' : '' ?>>
                                <?= e($cat['nom']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label text-muted small fw-semibold"><i class="bi bi-box-seam me-1"></i>Produit</label>
                    <div class="input-group">
                        <input type="text" name="q_produit" class="form-control" placeholder="Rechercher produit..." value="<?= e($rechercheProduitMvt) ?>">
                        <button type="submit" class="btn btn-outline-primary"><i class="bi bi-search"></i></button>
                    </div>
                </div>
                <div class="col-md-2">
                    <a href="<?= e(BASE_URL) ?>/voir_magasinier.php" class="btn btn-outline-secondary w-100"><i class="bi bi-arrow-clockwise me-1"></i>Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="#detailsModal">
            <div class="card erp-stat-card blue p-3 h-100">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-medium">Total Produits</span>
                        <h4 class="fw-bold text-dark mt-1 mb-0"><?= $statTotalProduits ?></h4>
                    </div>
                    <div class="erp-stat-icon">
                        <i class="bi bi-tags text-primary"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="#detailsModal">
            <div class="card erp-stat-card green p-3 h-100">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-medium">Cumul Entrées</span>
                        <h4 class="fw-bold text-dark mt-1 mb-0"><?= $statTotalEntrees ?></h4>
                    </div>
                    <div class="erp-stat-icon">
                        <i class="bi bi-arrow-down-left-circle text-success"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="#detailsModal">
            <div class="card erp-stat-card orange p-3 h-100">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-medium">Cumul Sorties</span>
                        <h4 class="fw-bold text-dark mt-1 mb-0"><?= $statTotalSorties ?></h4>
                    </div>
                    <div class="erp-stat-icon">
                        <i class="bi bi-arrow-up-right-circle text-warning"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Category tabs navigation -->
    <div class="card erp-card border-0 mb-4 no-print">
        <div class="card-body p-2">
            <ul class="nav nav-pills flex-wrap gap-2 erp-tab-nav">
                <li class="nav-item">
                    <a href="<?= e(BASE_URL) ?>/voir_magasinier.php" 
                       class="nav-link erp-tab-link <?= $categorieFiltre === 0 ? 'active' : '' ?>">
                        Tous les produits
                    </a>
                </li>
                <?php foreach ($allCategories as $cat): ?>
                    <li class="nav-item">
                        <a href="<?= e(BASE_URL) ?>/voir_magasinier.php?categorie_id=<?= (int) $cat['id'] ?>" 
                           class="nav-link erp-tab-link <?= $categorieFiltre === (int) $cat['id'] ? 'active' : '' ?>">
                            <?= e($cat['nom']) ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>

    <!-- Products Tables per category -->
    <div class="row">
        <div class="col-12">
            <?php foreach ($produitsParCategorie as $catNom => $produitsCat): ?>
                <div class="card erp-card border-0 mb-4">
                    <div class="erp-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <h5 class="mb-0 fw-bold text-dark"><i class="bi bi-folder2-open text-primary me-2"></i><?= e($catNom) ?></h5>
                        
                        <form method="get" class="d-flex gap-2 no-print">
                            <?php if ($categorieFiltre > 0): ?>
                                <input type="hidden" name="categorie_id" value="<?= $categorieFiltre ?>">
                            <?php endif; ?>
                            <input type="text" name="q" class="form-control form-control-sm" style="max-width: 200px;" placeholder="Filtrer produit..." value="<?= e($rechercheProduit) ?>">
                            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-funnel"></i></button>
                            <?php if ($rechercheProduit !== ''): ?>
                                <a href="<?= e(BASE_URL) ?>/voir_magasinier.php<?= $categorieFiltre > 0 ? '?categorie_id=' . $categorieFiltre : '' ?>" class="btn btn-sm btn-outline-secondary"><?= e(_t('Effacer')) ?></a>
                            <?php endif; ?>
                        </form>
                    </div>
                    <div class="card-body p-0 table-responsive">
                        <table class="table table-hover table-erp align-middle mb-0">
                            <thead>
                                <tr>
                                    <th class="ps-4">Nom du produit</th>
                                    <th class="text-center">Total entrées</th>
                                    <th class="text-center">Total sorties</th>
                                    <th class="pe-4 text-center">Stock restant</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($produitsCat as $p): ?>
                                    <tr>
                                        <td class="ps-4 fw-semibold text-dark"><?= e($p['nom']) ?></td>
                                        <td class="text-center"><span class="text-success fw-bold">+<?= (int) $p['total_entrees'] ?></span></td>
                                        <td class="text-center"><span class="text-warning fw-bold">-<?= (int) $p['total_sorties'] ?></span></td>
                                        <td class="pe-4 text-center">
                                            <span class="badge rounded-pill fs-6 px-3 py-1.5 <?= (int) $p['stock_restant'] <= 5 ? 'stock-badge-low' : 'stock-badge-healthy' ?>">
                                                <?= (int) $p['stock_restant'] ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>

            <?php if (empty($produits)): ?>
                <div class="card erp-card border-0 p-5 text-center text-muted">
                    <i class="bi bi-inbox fs-1 mb-2 text-secondary"></i>
                    <p class="mb-0 fw-medium">Aucun produit ne correspond à ces critères.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Mouvements Stock History Panel -->
    <div class="card erp-card border-0 mt-2">
        <div class="erp-card-header bg-white">
            <h5 class="mb-0 fw-bold text-dark"><i class="bi bi-clock-history text-secondary me-2"></i>Historique des Mouvements</h5>
        </div>
        <div class="card-body p-4">
            <form method="get" class="row g-2 mb-4 no-print">
                <div class="col-md-2">
                    <label class="form-label text-muted small fw-semibold">Catégorie</label>
                    <select name="filter_categorie_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="0">-- Toutes --</option>
                        <?php foreach ($allCategories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= $filterCategorieId === (int) $cat['id'] ? 'selected' : '' ?>>
                                <?= e($cat['nom']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label text-muted small fw-semibold">Produit</label>
                    <input type="text" name="q_produit" class="form-control form-control-sm" placeholder="Rechercher..." value="<?= e($rechercheProduitMvt) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label text-muted small fw-semibold">N° Bon</label>
                    <input type="text" name="numero_bon" class="form-control form-control-sm" placeholder="Rechercher N° Bon" value="<?= e($numeroBonFiltre) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label text-muted small fw-semibold">Type</label>
                    <select name="type" class="form-select form-select-sm">
                        <option value="">-- Tous --</option>
                        <option value="entree" <?= $typeFiltre === 'entree' ? 'selected' : '' ?>><?= e(_t('Entrée')) ?></option>
                        <option value="sortie" <?= $typeFiltre === 'sortie' ? 'selected' : '' ?>><?= e(_t('Sortie')) ?></option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label text-muted small fw-semibold">Date début</label>
                    <input type="date" name="date_debut" class="form-control form-control-sm" value="<?= e($dateDebut) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label text-muted small fw-semibold">Date fin</label>
                    <input type="date" name="date_fin" class="form-control form-control-sm" value="<?= e($dateFin) ?>">
                </div>
                <div class="col-12 d-flex justify-content-end gap-2 mt-2">
                    <?php if ($categorieFiltre > 0): ?>
                        <input type="hidden" name="categorie_id" value="<?= $categorieFiltre ?>">
                    <?php endif; ?>
                    <button type="submit" class="btn btn-sm btn-primary px-3"><i class="bi bi-funnel"></i> <?= e(_t('Filtrer')) ?></button>
                    <a href="<?= e(BASE_URL) ?>/voir_magasinier.php<?= $categorieFiltre > 0 ? '?categorie_id=' . $categorieFiltre : '' ?>" class="btn btn-sm btn-outline-secondary px-3"><?= e(_t('Effacer')) ?></a>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-hover table-erp align-middle mb-0">
                    <thead>
                        <tr>
                            <th><?= e(_t('Date')) ?></th>
                            <th><?= e(_t('Catégorie')) ?></th>
                            <th>Produit</th>
                            <th class="text-center"><?= e(_t('Quantité')) ?></th>
                            <th class="text-center">Type</th>
                            <th>N° Bon</th>
                            <th>Matricule transport</th>
                            <th class="pe-4 text-center no-print"><?= e(_t('Actions')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($mouvements)): ?>
                            <tr><td colspan="8" class="text-center py-4 text-muted">Aucun mouvement enregistré</td></tr>
                        <?php else: ?>
                            <?php foreach ($mouvements as $m): ?>
                                <tr>
                                    <td><?= e(date('d/m/Y', strtotime($m['date_mouvement']))) ?></td>
                                    <td><span class="badge bg-light text-secondary border"><?= e($m['categorie_nom'] ?? '-') ?></span></td>
                                    <td class="fw-semibold text-dark"><?= e($m['produit_nom']) ?></td>
                                    <td class="text-center font-monospace fw-bold"><?= (int) $m['quantite'] ?></td>
                                    <td class="text-center">
                                        <span class="badge px-3 py-1.5 <?= $m['type'] === 'entree' ? 'bg-success-subtle text-success border border-success' : 'bg-warning-subtle text-warning-emphasis border border-warning' ?>">
                                            <?= $m['type'] === 'entree' ? _t('Entrée') : _t('Sortie') ?>
                                        </span>
                                    </td>
                                    <td><span class="badge bg-light text-dark border"><?= e($m['numero_bon'] ?? '-') ?></span></td>
                                    <td><?= e($m['matricule_transport'] ?? '-') ?></td>
                                    <td class="pe-4 text-center no-print">
                                        <a href="<?= e(BASE_URL) ?>/mouvement_dossier.php?id=<?= (int) $m['id'] ?>&print=1" target="_blank" class="btn btn-sm btn-outline-danger" title="Télécharger dossier">
                                            <i class="bi bi-file-earmark-pdf"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <p class="text-muted small mt-3 mb-0">Note : Affichage limité aux 100 derniers mouvements enregistrés.</p>
        </div>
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
