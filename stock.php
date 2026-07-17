<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireRole(['magasinier', 'admin']);

$pdo = getPDO();
try {
    @$pdo->exec("ALTER TABLE produits ADD COLUMN diametre VARCHAR(50) NULL");
} catch (PDOException $e) {
    // Column already exists or error
}
try {
    @$pdo->exec("ALTER TABLE mouvements_stock ADD COLUMN serre VARCHAR(120) NULL");
    @$pdo->exec("ALTER TABLE mouvements_stock ADD COLUMN bloc VARCHAR(120) NULL");
} catch (PDOException $e) {
    // Columns already exist or error
}
$societeId = societeIdOrFail();
$pageTitle = _t('Gestion du Stock');
$activeMenu = 'stock';

function recalculateProductStock(PDO $pdo, int $produitId) {
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(CASE WHEN type = "entree" THEN quantite ELSE -quantite END), 0) 
        FROM mouvements_stock 
        WHERE produit_id = ?');
    $stmt->execute([$produitId]);
    $newQty = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare('UPDATE produits SET quantite = ? WHERE id = ?');
    $stmt->execute([$newQty, $produitId]);
}

// --- Category deduplication and merging routine ---
try {
    $pdo->beginTransaction();

    // 1. Fetch current categories for this society
    $stmt = $pdo->prepare('SELECT id, nom FROM categories_produits WHERE societe_id = ? ORDER BY id ASC');
    $stmt->execute([$societeId]);
    $rawCategories = $stmt->fetchAll();

    // 2. Identify duplicates & merge them
    $seenNames = [];
    $categoriesToDelete = [];
    foreach ($rawCategories as $cat) {
        $normalizedName = trim($cat['nom']);
        $lowerName = mb_strtolower($normalizedName);
        
        if (isset($seenNames[$lowerName])) {
            // Duplicate category: update products pointing to this category ID to point to the original category ID instead
            $originalId = $seenNames[$lowerName];
            $stmtUpdate = $pdo->prepare('UPDATE produits SET categorie_id = ? WHERE categorie_id = ? AND societe_id = ?');
            $stmtUpdate->execute([$originalId, $cat['id'], $societeId]);
            
            $categoriesToDelete[] = $cat['id'];
        } else {
            $seenNames[$lowerName] = $cat['id'];
        }
    }

    if (!empty($categoriesToDelete)) {
        $placeholders = implode(',', array_fill(0, count($categoriesToDelete), '?'));
        $stmtDel = $pdo->prepare("DELETE FROM categories_produits WHERE id IN ($placeholders) AND societe_id = ?");
        $stmtDel->execute(array_merge($categoriesToDelete, [$societeId]));
    }

    // 3. Ensure we have all default categories
    $defaultCategories = [_t('Engrais'), _t('Gazoil'), _t('Essence'), _t('Matériel'), _t('Produits Phyto')];
    foreach ($defaultCategories as $defCat) {
        $lowerDef = mb_strtolower($defCat);
        if (!isset($seenNames[$lowerDef])) {
            $stmtInsert = $pdo->prepare('INSERT INTO categories_produits (societe_id, nom) VALUES (?, ?)');
            $stmtInsert->execute([$societeId, $defCat]);
        }
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    setFlash('danger', _t('Erreur d\'initialisation des catégories : ') . $e->getMessage());
}

// Re-fetch clean categories
$stmt = $pdo->prepare('SELECT id, nom FROM categories_produits WHERE societe_id = ? ORDER BY nom ASC');
$stmt->execute([$societeId]);
$allCategories = $stmt->fetchAll();

// Handle form submissions
$categorieFiltre = (int) get('categorie_id', 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');

    try {
        $pdo->beginTransaction();

        if ($action === 'add_categorie') {
            $nom = post('nom');
            if ($nom === '') {
                throw new RuntimeException('Nom de la catégorie obligatoire.');
            }
            $stmt = $pdo->prepare('INSERT INTO categories_produits (societe_id, nom) VALUES (?, ?)');
            $stmt->execute([$societeId, $nom]);
            setFlash('success', 'Catégorie ajoutée avec succès.');
        }

        if ($action === 'edit_categorie') {
            $id = (int) post('id');
            $nom = post('nom');
            if ($id <= 0 || $nom === '') {
                throw new RuntimeException('Tous les champs sont obligatoires.');
            }
            $stmt = $pdo->prepare('UPDATE categories_produits SET nom = ? WHERE id = ? AND societe_id = ?');
            $stmt->execute([$nom, $id, $societeId]);
            setFlash('success', 'Catégorie modifiée avec succès.');
        }

        if ($action === 'delete_categorie') {
            $id = (int) post('id');
            if ($id <= 0) {
                throw new RuntimeException('Catégorie invalide.');
            }
            $stmt = $pdo->prepare('DELETE FROM produits WHERE categorie_id = ? AND societe_id = ?');
            $stmt->execute([$id, $societeId]);
            
            $stmt = $pdo->prepare('DELETE FROM categories_produits WHERE id = ? AND societe_id = ?');
            $stmt->execute([$id, $societeId]);
            setFlash('success', 'Catégorie supprimée avec succès.');
        }

        if ($action === 'add_produit') {
            $nom = post('nom');
            $categorieId = (int) post('categorie_id');
            $diametre = post('diametre');
            
            if ($nom === '' || $categorieId <= 0) {
                throw new RuntimeException(_t('Nom du produit et catégorie sont obligatoires.'));
            }
            
            $stmt = $pdo->prepare('INSERT INTO produits (societe_id, categorie_id, nom, diametre, quantite, prix_achat, prix_vente) VALUES (?, ?, ?, ?, 0, 0, 0)');
            $stmt->execute([$societeId, $categorieId, $nom, $diametre]);
            
            setFlash('success', _t('Produit ajouté avec succès.'));
        }

        if ($action === 'edit_produit') {
            $id = (int) post('id');
            $nom = post('nom');
            $categorieId = (int) post('categorie_id');
            $diametre = post('diametre');
            
            if ($id <= 0 || $nom === '' || $categorieId <= 0) {
                throw new RuntimeException(_t('Tous les champs sont obligatoires.'));
            }
            
            $stmt = $pdo->prepare('UPDATE produits SET nom = ?, categorie_id = ?, diametre = ? WHERE id = ? AND societe_id = ?');
            $stmt->execute([$nom, $categorieId, $diametre, $id, $societeId]);
            
            setFlash('success', _t('Produit modifié avec succès.'));
        }

        if ($action === 'mouvement') {
            $produitId = (int) post('produit_id');
            $type = post('type');
            $quantite = (int) post('quantite_mvt');
            $dateMvt = post('date_mouvement') ?: date('Y-m-d');
            $numeroBon = post('numero_bon');
            $matriculeTransport = post('matricule_transport');
            $serre = post('serre');
            $bloc = post('bloc');
            
            if ($produitId <= 0 || $quantite <= 0 || !in_array($type, ['entree', 'sortie'], true)) {
                throw new RuntimeException('Données de mouvement invalides.');
            }
            
            $stmt = $pdo->prepare('INSERT INTO mouvements_stock
                (societe_id, produit_id, type, quantite, date_mouvement, numero_bon, matricule_transport, serre, bloc)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$societeId, $produitId, $type, $quantite, $dateMvt, $numeroBon, $matriculeTransport, $serre !== '' ? $serre : null, $bloc !== '' ? $bloc : null]);
            
            recalculateProductStock($pdo, $produitId);

            $stmtCheck = $pdo->prepare('SELECT quantite, nom FROM produits WHERE id = ?');
            $stmtCheck->execute([$produitId]);
            $prodCheck = $stmtCheck->fetch();
            if ($prodCheck && (int)$prodCheck['quantite'] < 0) {
                throw new RuntimeException(sprintf('Stock insuffisant pour le produit "%s". Stock restant ne peut pas être négatif (%d).', $prodCheck['nom'], (int)$prodCheck['quantite']));
            }
            
            setFlash('success', 'Mouvement de stock enregistré avec succès.');
        }

        if ($action === 'edit_mouvement') {
            $mvtId = (int) post('id');
            $produitId = (int) post('produit_id');
            $type = post('type');
            $quantite = (int) post('quantite_mvt');
            $dateMvt = post('date_mouvement') ?: date('Y-m-d');
            $numeroBon = post('numero_bon');
            $matriculeTransport = post('matricule_transport');
            $serre = post('serre');
            $bloc = post('bloc');
            
            if ($mvtId <= 0 || $produitId <= 0 || $quantite <= 0 || !in_array($type, ['entree', 'sortie'], true)) {
                throw new RuntimeException('Données de mouvement invalides.');
            }
            
            // Get old product ID
            $stmt = $pdo->prepare('SELECT produit_id FROM mouvements_stock WHERE id = ? AND societe_id = ?');
            $stmt->execute([$mvtId, $societeId]);
            $oldMvt = $stmt->fetch();
            if (!$oldMvt) {
                throw new RuntimeException('Mouvement introuvable.');
            }
            $oldProduitId = (int) $oldMvt['produit_id'];
            
            // Update movement
            $stmt = $pdo->prepare('UPDATE mouvements_stock SET
                produit_id = ?,
                type = ?,
                quantite = ?,
                date_mouvement = ?,
                numero_bon = ?,
                matricule_transport = ?,
                serre = ?,
                bloc = ?
                WHERE id = ? AND societe_id = ?');
            $stmt->execute([$produitId, $type, $quantite, $dateMvt, $numeroBon, $matriculeTransport, $serre !== '' ? $serre : null, $bloc !== '' ? $bloc : null, $mvtId, $societeId]);
            
            recalculateProductStock($pdo, $oldProduitId);
            
            $stmtCheck = $pdo->prepare('SELECT quantite, nom FROM produits WHERE id = ?');
            $stmtCheck->execute([$oldProduitId]);
            $prodCheck = $stmtCheck->fetch();
            if ($prodCheck && (int)$prodCheck['quantite'] < 0) {
                throw new RuntimeException(sprintf('Stock insuffisant pour le produit "%s" après modification.', $prodCheck['nom']));
            }

            if ($oldProduitId !== $produitId) {
                recalculateProductStock($pdo, $produitId);
                
                $stmtCheck = $pdo->prepare('SELECT quantite, nom FROM produits WHERE id = ?');
                $stmtCheck->execute([$produitId]);
                $prodCheck = $stmtCheck->fetch();
                if ($prodCheck && (int)$prodCheck['quantite'] < 0) {
                    throw new RuntimeException(sprintf('Stock insuffisant pour le produit "%s" après modification.', $prodCheck['nom']));
                }
            }
            
            setFlash('success', 'Mouvement modifié avec succès.');
        }

        if ($action === 'delete_mouvement') {
            $mvtId = (int) post('id');
            
            $stmt = $pdo->prepare('SELECT produit_id FROM mouvements_stock WHERE id = ? AND societe_id = ?');
            $stmt->execute([$mvtId, $societeId]);
            $mvt = $stmt->fetch();
            if (!$mvt) {
                throw new RuntimeException('Mouvement introuvable.');
            }
            $produitId = (int) $mvt['produit_id'];
            
            $stmt = $pdo->prepare('DELETE FROM mouvements_stock WHERE id = ? AND societe_id = ?');
            $stmt->execute([$mvtId, $societeId]);
            
            recalculateProductStock($pdo, $produitId);

            $stmtCheck = $pdo->prepare('SELECT quantite, nom FROM produits WHERE id = ?');
            $stmtCheck->execute([$produitId]);
            $prodCheck = $stmtCheck->fetch();
            if ($prodCheck && (int)$prodCheck['quantite'] < 0) {
                throw new RuntimeException(sprintf('Impossible de supprimer ce mouvement car le stock restant pour "%s" deviendrait négatif (%d).', $prodCheck['nom'], (int)$prodCheck['quantite']));
            }
            
            setFlash('success', 'Mouvement supprimé avec succès.');
        }

        if ($action === 'delete_produit') {
            $id = (int) post('id');
            $stmt = $pdo->prepare('DELETE FROM produits WHERE id = ? AND societe_id = ?');
            $stmt->execute([$id, $societeId]);
            setFlash('success', 'Produit supprimé.');
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', $e->getMessage());
    }

    $redirectUrl = BASE_URL . '/stock.php';
    $queryParams = [];
    if ($categorieFiltre > 0) {
        $queryParams['categorie_id'] = $categorieFiltre;
    }
    $dateFiltreParam = get('date_filtre');
    if ($dateFiltreParam !== '') {
        $queryParams['date_filtre'] = $dateFiltreParam;
    }
    if (!empty($queryParams)) {
        $redirectUrl .= '?' . http_build_query($queryParams);
    }
    redirect($redirectUrl);
}

$dateFiltre = get('date_filtre');

// Fetch products with entry and exit summaries
$sqlProduits = 'SELECT p.id, p.nom, p.diametre, p.quantite AS stock_restant, p.categorie_id, c.nom AS categorie_nom,
    COALESCE(SUM(CASE WHEN m.type = "entree" THEN m.quantite ELSE 0 END), 0) AS total_entrees,
    COALESCE(SUM(CASE WHEN m.type = "sortie" THEN m.quantite ELSE 0 END), 0) AS total_sorties
    FROM produits p
    LEFT JOIN mouvements_stock m ON m.produit_id = p.id AND m.societe_id = p.societe_id AND (? = "" OR m.date_mouvement = ?)
    LEFT JOIN categories_produits c ON c.id = p.categorie_id
    WHERE p.societe_id = ?';
$paramsProduits = [$dateFiltre, $dateFiltre, $societeId];

if ($categorieFiltre > 0) {
    $sqlProduits .= ' AND p.categorie_id = ?';
    $paramsProduits[] = $categorieFiltre;
}

$sqlProduits .= ' GROUP BY p.id, p.nom, p.diametre, p.quantite, p.categorie_id, c.nom ORDER BY c.nom ASC, p.nom ASC';

$stmt = $pdo->prepare($sqlProduits);
$stmt->execute($paramsProduits);
$produits = $stmt->fetchAll();

// Statistics calculations
if ($categorieFiltre > 0) {
    $stmtStats = $pdo->prepare('SELECT COUNT(*) FROM produits WHERE societe_id = ? AND categorie_id = ?');
    $stmtStats->execute([$societeId, $categorieFiltre]);
} else {
    $stmtStats = $pdo->prepare('SELECT COUNT(*) FROM produits WHERE societe_id = ?');
    $stmtStats->execute([$societeId]);
}
$statTotalProduits = (int) $stmtStats->fetchColumn();

// New filters for movements log
$filterDateDebut = get('date_debut');
$filterDateFin = get('date_fin');
$filterCategorieId = (int) get('filter_categorie_id', 0);
$rechercheProduit = get('q_produit', '');
$filterNumeroBon = get('filter_numero_bon');

// Fetch movements matching filters
$mouvementsParams = [$societeId];
$mouvementsSql = '
    SELECT m.*, p.nom AS produit_nom, c.nom AS categorie_nom
    FROM mouvements_stock m
    JOIN produits p ON m.produit_id = p.id
    LEFT JOIN categories_produits c ON p.categorie_id = c.id
    WHERE m.societe_id = ?';

if ($filterDateDebut !== '') {
    $mouvementsSql .= ' AND m.date_mouvement >= ?';
    $mouvementsParams[] = $filterDateDebut;
}
if ($filterDateFin !== '') {
    $mouvementsSql .= ' AND m.date_mouvement <= ?';
    $mouvementsParams[] = $filterDateFin;
}
if ($filterCategorieId > 0) {
    $mouvementsSql .= ' AND p.categorie_id = ?';
    $mouvementsParams[] = $filterCategorieId;
}
if ($rechercheProduit !== '') {
    $mouvementsSql .= ' AND p.nom LIKE ?';
    $mouvementsParams[] = '%' . $rechercheProduit . '%';
}
if ($filterNumeroBon !== '') {
    $mouvementsSql .= ' AND m.numero_bon LIKE ?';
    $mouvementsParams[] = '%' . $filterNumeroBon . '%';
}

$mouvementsSql .= ' ORDER BY m.date_mouvement DESC, m.id DESC LIMIT 1000';

$stmtMvts = $pdo->prepare($mouvementsSql);
$stmtMvts->execute($mouvementsParams);
$mouvements = $stmtMvts->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<style>
    /* ERP Modern Dashboard styles */
    .erp-stat-card {
        background: #ffffff;
        border: none;
        border-radius: 14px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.03);
        transition: all 0.25s ease;
        border-left: 4px solid transparent;
    }
    .erp-stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.06);
    }
    .erp-stat-card.blue { border-left-color: #3b82f6; }
    .erp-stat-card.green { border-left-color: #10b981; }
    .erp-stat-card.orange { border-left-color: #f59e0b; }
    .erp-stat-card.purple { border-left-color: #8b5cf6; }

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
    .erp-stat-card.purple .erp-stat-icon { background-color: #f5f3ff; color: #8b5cf6; }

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
    .erp-tab-link {
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }
    .category-actions-inline {
        display: inline-flex;
        gap: 6px;
        opacity: 0.6;
        transition: opacity 0.2s ease;
    }
    .category-actions-inline:hover {
        opacity: 1;
    }
    .text-muted-hover {
        color: inherit !important;
    }
    .text-muted-hover:hover {
        color: #3b82f6 !important;
    }
    .text-danger-hover:hover {
        color: #ef4444 !important;
    }
    .cursor-pointer {
        cursor: pointer;
    }
    .table-erp th {
        font-weight: 600;
        color: #475569;
        background-color: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        padding: 1rem 0.75rem;
    }
    .table-erp td {
        padding: 1rem 0.75rem;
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

<h1 class="page-title">Gestion du Stock</h1>

<div class="container-fluid px-4 py-4">
    <!-- Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <p class="text-muted mb-0">Visualisez et gérez votre catalogue de produits et les mouvements de stock</p>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <div class="d-flex align-items-center gap-2 border rounded px-2 bg-white" style="height: 38px;">
                <i class="bi bi-calendar3 text-muted"></i>
                <input type="date" id="header-date-filter" class="form-control form-control-sm border-0 bg-transparent px-0" value="<?= e($dateFiltre) ?>" onchange="filterByDate(this.value)" style="width: 140px; box-shadow: none;">
                <?php if ($dateFiltre !== ''): ?>
                    <button type="button" class="btn btn-link btn-sm text-danger p-0" onclick="filterByDate('')" title="Réinitialiser la date">
                        <i class="bi bi-x-circle-fill"></i>
                    </button>
                <?php endif; ?>
            </div>
            <a href="<?= e(BASE_URL) ?>/stock.php" class="btn btn-outline-secondary px-3">
                <i class="bi bi-arrow-clockwise me-1"></i> Actualiser
            </a>
            <?php if ($categorieFiltre > 0): ?>
                <?php 
                    $activeCatName = '';
                    foreach ($allCategories as $c) {
                        if ((int)$c['id'] === $categorieFiltre) {
                            $activeCatName = $c['nom'];
                            break;
                        }
                    }
                ?>
                <a href="<?= e(BASE_URL) ?>/export_stock_excel.php?categorie_id=<?= $categorieFiltre ?>" class="btn btn-success px-3">
                    <i class="bi bi-file-earmark-excel me-1"></i> Export <?= e($activeCatName) ?>
                </a>
            <?php endif; ?>
            <a href="<?= e(BASE_URL) ?>/export_stock_excel.php?export_all=1" class="btn btn-primary px-3">
                <i class="bi bi-file-earmark-excel me-1"></i> Export Global
            </a>
        </div>
    </div>

    <!-- Statistics Section -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-6 col-lg-4">
            <div class="card erp-stat-card blue p-3 h-100" style="cursor: pointer;" onclick="openCategoryFilterModal();" title="Cliquer pour filtrer par catégorie">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-muted small fw-medium">Total Produits</span>
                        <h4 class="fw-bold text-dark mt-1 mb-0"><?= $statTotalProduits ?></h4>
                    </div>
                    <div class="erp-stat-icon">
                        <i class="bi bi-tags"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Category Tabs Navigation -->
    <div class="card erp-card border-0 mb-4">
        <div class="card-body p-2">
            <ul class="nav nav-pills flex-wrap gap-2 erp-tab-nav">
                <li class="nav-item">
                    <a href="<?= e(BASE_URL) ?>/stock.php" 
                       class="nav-link erp-tab-link <?= $categorieFiltre === 0 ? 'active' : '' ?>">
                        Tous les produits
                    </a>
                </li>
                <?php foreach ($allCategories as $cat): ?>
                    <li class="nav-item">
                        <a href="<?= e(BASE_URL) ?>/stock.php?categorie_id=<?= (int) $cat['id'] ?>" 
                           class="nav-link erp-tab-link <?= $categorieFiltre === (int) $cat['id'] ? 'active' : '' ?>">
                            <span><?= e($cat['nom']) ?></span>
                            <span class="category-actions-inline">
                                <span onclick="event.preventDefault(); event.stopPropagation(); openEditCategoryModal(<?= (int)$cat['id'] ?>, '<?= e(addslashes($cat['nom'])) ?>')" class="text-muted-hover cursor-pointer" title="Modifier">
                                    <i class="bi bi-pencil" style="font-size: 0.75rem;"></i>
                                </span>
                                <span onclick="event.preventDefault(); event.stopPropagation(); deleteCategory(<?= (int)$cat['id'] ?>, '<?= e(addslashes($cat['nom'])) ?>')" class="text-danger-hover cursor-pointer" title="Supprimer">
                                    <i class="bi bi-trash" style="font-size: 0.75rem;"></i>
                                </span>
                            </span>
                        </a>
                    </li>
                <?php endforeach; ?>
                <li class="nav-item">
                    <button type="button" class="btn btn-outline-primary erp-tab-link border px-3" onclick="openAddCategoryModal()" style="border-radius: 30px; height: 38px;">
                        <i class="bi bi-plus-circle"></i> Catégorie
                    </button>
                </li>
            </ul>
        </div>
    </div>

    <!-- Main Section Grid -->
    <div class="row g-4">
        <!-- Forms Panel (Left Column) -->
        <div class="col-lg-4 d-flex flex-column gap-4">
            <!-- Add Product Card -->
            <div class="card erp-card border-0">
                <div class="erp-card-header">
                    <h5 class="mb-0 fw-bold text-dark">
                        <i class="bi bi-plus-circle text-primary me-2"></i><?= e(_t('Ajouter un Produit')) ?></h5>
                </div>
                <div class="card-body p-4">
                    <form method="post">
                        <input type="hidden" name="action" value="add_produit">
                        <div class="mb-3">
                            <label class="form-label fw-semibold text-muted small">Catégorie *</label>
                            <select name="categorie_id" class="form-select" required>
                                <option value="">-- Sélectionner --</option>
                                <?php foreach ($allCategories as $cat): ?>
                                    <option value="<?= (int) $cat['id'] ?>" <?= $categorieFiltre === (int) $cat['id'] ? 'selected' : '' ?>>
                                        <?= e($cat['nom']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold text-muted small">Nom du Produit *</label>
                            <input type="text" name="nom" class="form-control" placeholder="Ex: Ammonix 27%" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold text-muted small">Diamètre</label>
                            <input type="text" name="diametre" class="form-control" placeholder="Ex: 16mm (ou vide)">
                        </div>
                        <button type="submit" class="btn btn-primary w-100 fw-semibold py-2">
                            <i class="bi bi-check-lg me-1"></i> Ajouter Produit
                        </button>
                    </form>
                </div>
            </div>

            <!-- Record Stock Movement Card -->
            <div class="card erp-card border-0">
                <div class="erp-card-header">
                    <h5 class="mb-0 fw-bold text-dark">
                        <i class="bi bi-arrow-left-right text-success me-2"></i>Mouvement Stock
                    </h5>
                </div>
                <div class="card-body p-4">
                    <form method="post">
                        <input type="hidden" name="action" value="mouvement">
                        
                        <div class="mb-3">
                            <label class="form-label fw-semibold text-muted small">Produit *</label>
                            <select name="produit_id" class="form-select" required>
                                <option value="">-- Sélectionner --</option>
                                <?php foreach ($produits as $p): ?>
                                    <option value="<?= (int) $p['id'] ?>">
                                        <?= e($p['categorie_nom']) ?> - <?= e($p['nom']) ?> (Stock: <?= (int) $p['stock_restant'] ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold text-muted small">Type Mouvement *</label>
                            <select name="type" class="form-select" required>
                                <option value="entree">Entrée stock (+)</option>
                                <option value="sortie">Sortie stock (-)</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold text-muted small">Quantité *</label>
                            <input type="number" name="quantite_mvt" class="form-control" min="1" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold text-muted small">N° Bon *</label>
                            <input type="text" name="numero_bon" class="form-control" placeholder="N° Bon de Livraison / Sortie" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold text-muted small">Véhicule de Transport</label>
                            <input type="text" name="matricule_transport" class="form-control" placeholder="Ex: 12-A-3456">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold text-muted small">Serre</label>
                            <input type="text" name="serre" class="form-control" placeholder="Ex: Serre 1">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold text-muted small">Bloc</label>
                            <input type="text" name="bloc" class="form-control" placeholder="Ex: Bloc A">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold text-muted small">Date Mouvement *</label>
                            <input type="date" name="date_mouvement" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <button type="submit" class="btn btn-success w-100 fw-semibold py-2">
                            <i class="bi bi-save me-1"></i><?= e(_t('Enregistrer')) ?></button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Products List Panel (Right Column) -->
        <div class="col-lg-8">
            <div class="card erp-card border-0 h-100">
                <div class="erp-card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold text-dark">
                        <i class="bi bi-list-task text-primary me-2"></i>Liste des Produits
                    </h5>
                    <span class="badge bg-light text-dark fw-semibold"><?= count($produits) ?> Produit(s)</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover table-erp align-middle mb-0">
                            <thead>
                                <tr>
                                    <th class="ps-4">Produit</th>
                                    <th><?= e(_t('Catégorie')) ?></th>
                                    <th class="text-center">Entrées</th>
                                    <th class="text-center">Sorties</th>
                                    <th class="text-center">Stock Restant</th>
                                    <th class="pe-4 text-center"><?= e(_t('Actions')) ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($produits)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center py-5 text-muted">
                                            <i class="bi bi-inbox fs-1 mb-2 d-block text-secondary"></i>
                                            <p class="mb-0 fw-medium">Aucun produit trouvé</p>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($produits as $p): ?>
                                        <tr>
                                            <td class="ps-4">
                                                <span class="fw-semibold text-dark"><?= e($p['nom']) ?></span>
                                                <?php if (!empty($p['diametre'])): ?>
                                                    <div class="small text-muted"><i class="bi bi-circle-fill me-1" style="font-size: 0.5rem; vertical-align: middle;"></i>Ø: <?= e($p['diametre']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-light text-secondary border"><?= e($p['categorie_nom']) ?></span>
                                            </td>
                                            <td class="text-center">
                                                <span class="text-success fw-bold">+<?= (int) $p['total_entrees'] ?></span>
                                            </td>
                                            <td class="text-center">
                                                <span class="text-warning fw-bold">-<?= (int) $p['total_sorties'] ?></span>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge rounded-pill fs-6 px-3 py-1.5 <?= (int) $p['stock_restant'] <= 5 ? 'stock-badge-low' : 'stock-badge-healthy' ?>">
                                                    <?= (int) $p['stock_restant'] ?>
                                                </span>
                                            </td>
                                            <td class="pe-4 text-center">
                                                <div class="d-flex justify-content-center gap-2">
                                                    <button type="button" 
                                                            class="btn btn-sm btn-outline-primary"
                                                            onclick="openEditModal(<?= $p['id'] ?>, '<?= e(addslashes($p['nom'])) ?>', <?= $p['categorie_id'] ?>, '<?= e(addslashes($p['diametre'] ?? '')) ?>')"
                                                            title="<?= e(_t('Modifier')) ?>">
                                                        <i class="bi bi-pencil"></i>
                                                    </button>
                                                    <form method="post" onsubmit="return confirm('Voulez-vous vraiment supprimer ce produit ?');" class="d-inline">
                                                        <input type="hidden" name="action" value="delete_produit">
                                                        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="<?= e(_t('Supprimer')) ?>">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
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
</div>

<!-- Date Movements Log Table -->
<div class="row g-4 mt-3">
    <div class="col-12">
        <div class="card erp-card border-0">
            <div class="erp-card-header d-flex flex-wrap justify-content-between align-items-center gap-3">
                <h5 class="mb-0 fw-bold text-dark">
                    <i class="bi bi-calendar-range text-info me-2"></i>Historique des Mouvements
                </h5>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <span class="badge bg-light text-dark border fw-semibold"><?= count($mouvements) ?> Mouvement(s)</span>
                    <a href="<?= e(BASE_URL) ?>/mouvement_dossiers_tous.php?date_debut=<?= urlencode($filterDateDebut) ?>&date_fin=<?= urlencode($filterDateFin) ?>&filter_categorie_id=<?= $filterCategorieId ?>&q_produit=<?= urlencode($rechercheProduit) ?>&filter_numero_bon=<?= urlencode($filterNumeroBon) ?>" target="_blank" class="btn btn-sm btn-outline-danger">
                        <i class="bi bi-file-earmark-pdf-fill me-1"></i>Télécharger tous les dossiers
                    </a>
                </div>
            </div>
            
            <!-- Filters bar for movements -->
            <div class="card-body border-bottom bg-light bg-opacity-50">
                <form method="get" class="row g-2 align-items-end">
                    <!-- Preserve category_id active tab parameter if needed -->
                    <input type="hidden" name="categorie_id" value="<?= $categorieFiltre ?>">
                    
                    <div class="col-md-2">
                        <label class="form-label text-muted small fw-semibold mb-1">Catégorie</label>
                        <select name="filter_categorie_id" id="filter-categorie-id" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="0">Toutes</option>
                            <?php foreach ($allCategories as $cat): ?>
                                <option value="<?= (int) $cat['id'] ?>" <?= $filterCategorieId === (int) $cat['id'] ? 'selected' : '' ?>>
                                    <?= e($cat['nom']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label text-muted small fw-semibold mb-1">Produit</label>
                        <input type="text" name="q_produit" class="form-control form-control-sm" placeholder="Rechercher produit..." value="<?= e($rechercheProduit) ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label text-muted small fw-semibold mb-1">N° Bon</label>
                        <input type="text" name="filter_numero_bon" class="form-control form-control-sm" placeholder="Rechercher N° Bon" value="<?= e($filterNumeroBon) ?>">
                    </div>
                    <div class="col-md-2 col-6">
                        <label class="form-label text-muted small fw-semibold mb-1">Date Début</label>
                        <input type="date" name="date_debut" class="form-control form-control-sm" value="<?= e($filterDateDebut) ?>">
                    </div>
                    <div class="col-md-2 col-6">
                        <label class="form-label text-muted small fw-semibold mb-1">Date Fin</label>
                        <input type="date" name="date_fin" class="form-control form-control-sm" value="<?= e($filterDateFin) ?>">
                    </div>
                    <div class="col-md-2 d-flex gap-1">
                        <button type="submit" class="btn btn-sm btn-primary w-100"><i class="bi bi-filter"></i> Filtrer</button>
                        <a href="<?= e(BASE_URL) ?>/stock.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-x-circle"></i></a>
                    </div>
                </form>
            </div>

            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-erp align-middle mb-0">
                        <thead>
                            <tr>
                                <th class="ps-4">Date</th>
                                <th>Catégorie</th>
                                <th>Produit</th>
                                <th class="text-center">Type</th>
                                <th class="text-center">Quantité</th>
                                <th class="text-center">N° Bon</th>
                                <th>Véhicule de Transport</th>
                                <th>Serre / Bloc</th>
                                <th class="pe-4 text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($mouvements)): ?>
                                <tr>
                                    <td colspan="9" class="text-center py-5 text-muted">
                                        <i class="bi bi-info-circle fs-1 mb-2 d-block text-secondary"></i>
                                        <p class="mb-0 fw-medium">Aucun mouvement enregistré</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($mouvements as $mvt): ?>
                                    <tr>
                                        <td class="ps-4 text-secondary small">
                                            <?= e(date('d/m/Y', strtotime($mvt['date_mouvement']))) ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-secondary border"><?= e($mvt['categorie_nom']) ?></span>
                                        </td>
                                        <td>
                                            <span class="fw-semibold text-dark"><?= e($mvt['produit_nom']) ?></span>
                                        </td>
                                        <td class="text-center">
                                            <?php if ($mvt['type'] === 'entree'): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle px-2.5 py-1">
                                                    <i class="bi bi-plus-lg me-1"></i>Entrée
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-2.5 py-1">
                                                    <i class="bi bi-dash-lg me-1"></i>Sortie
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center fw-bold">
                                            <?= (int) $mvt['quantite'] ?>
                                        </td>
                                        <td class="text-center text-muted small">
                                            <?= e($mvt['numero_bon']) ?>
                                        </td>
                                        <td class="text-secondary">
                                            <?= e($mvt['matricule_transport'] ?: '-') ?>
                                        </td>
                                        <td class="text-secondary">
                                            <?php 
                                                $parts = [];
                                                if (!empty($mvt['serre'])) $parts[] = 'Serre: ' . $mvt['serre'];
                                                if (!empty($mvt['bloc'])) $parts[] = 'Bloc: ' . $mvt['bloc'];
                                                echo !empty($parts) ? e(implode(' / ', $parts)) : '-';
                                            ?>
                                        </td>
                                        <td class="pe-4 text-center">
                                            <div class="d-flex justify-content-center gap-1">
                                                <a href="<?= e(BASE_URL) ?>/mouvement_dossier.php?id=<?= (int)$mvt['id'] ?>&print=1" target="_blank" class="btn btn-sm btn-outline-danger" title="Télécharger dossier">
                                                    <i class="bi bi-file-earmark-pdf"></i> Dossier
                                                </a>
                                                <button type="button" 
                                                        class="btn btn-sm btn-outline-primary"
                                                        onclick="openEditMvtModal(<?= $mvt['id'] ?>, <?= $mvt['produit_id'] ?>, '<?= $mvt['type'] ?>', <?= $mvt['quantite'] ?>, '<?= e(addslashes($mvt['numero_bon'])) ?>', '<?= e(addslashes($mvt['matricule_transport'])) ?>', '<?= $mvt['date_mouvement'] ?>', '<?= e(addslashes($mvt['serre'] ?? '')) ?>', '<?= e(addslashes($mvt['bloc'] ?? '')) ?>')"
                                                        title="Modifier Mouvement">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <form method="post" onsubmit="return confirm('Voulez-vous vraiment supprimer ce mouvement ?');" class="d-inline">
                                                    <input type="hidden" name="action" value="delete_mouvement">
                                                    <input type="hidden" name="id" value="<?= (int) $mvt['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Supprimer Mouvement">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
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

<!-- Category Filter Modal -->
<div class="modal fade" id="categoryFilterModal" tabindex="-1" aria-labelledby="categoryFilterModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 14px;">
            <div class="modal-header border-bottom-0 p-4">
                <h5 class="modal-title fw-bold text-dark" id="categoryFilterModalLabel">
                    <i class="bi bi-filter text-primary me-2"></i>Filtrer par Catégorie
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body px-4 py-0">
                <div class="mb-4">
                    <label class="form-label fw-semibold text-muted small">Sélectionner la catégorie *</label>
                    <select id="modal-filter-categorie-id" class="form-select">
                        <option value="0">Tous les produits</option>
                        <?php foreach ($allCategories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= $categorieFiltre === (int) $cat['id'] ? 'selected' : '' ?>>
                                <?= e($cat['nom']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="modal-footer border-top-0 p-4">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                <button type="button" class="btn btn-primary px-4" onclick="applyCategoryFilterFromModal()">OK</button>
            </div>
        </div>
    </div>
</div>

<!-- Edit Product Modal -->
<div class="modal fade" id="editProduitModal" tabindex="-1" aria-labelledby="editProduitModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post">
            <input type="hidden" name="action" value="edit_produit">
            <input type="hidden" name="id" id="edit-id">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 14px;">
                <div class="modal-header border-bottom-0 p-4">
                    <h5 class="modal-title fw-bold text-dark" id="editProduitModalLabel">
                        <i class="bi bi-pencil-square text-primary me-2"></i><?= e(_t('Modifier le Produit')) ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body px-4 py-0">
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted small">Catégorie *</label>
                        <select name="categorie_id" id="edit-categorie-id" class="form-select" required>
                            <option value="">-- Sélectionner --</option>
                            <?php foreach ($allCategories as $cat): ?>
                                <option value="<?= (int) $cat['id'] ?>">
                                    <?= e($cat['nom']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted small">Nom du Produit *</label>
                        <input type="text" name="nom" id="edit-nom" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted small">Diamètre</label>
                        <input type="text" name="diametre" id="edit-diametre" class="form-control" placeholder="Ex: 16mm (ou vide)">
                    </div>
                </div>
                <div class="modal-footer border-top-0 p-4">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal"><?= e(_t('Annuler')) ?></button>
                    <button type="submit" class="btn btn-primary px-4">Enregistrer les modifications</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Edit Mouvement Modal -->
<div class="modal fade" id="editMouvementModal" tabindex="-1" aria-labelledby="editMouvementModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post">
            <input type="hidden" name="action" value="edit_mouvement">
            <input type="hidden" name="id" id="edit-mvt-id">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 14px;">
                <div class="modal-header border-bottom-0 p-4">
                    <h5 class="modal-title fw-bold text-dark" id="editMouvementModalLabel">
                        <i class="bi bi-pencil-square text-primary me-2"></i>Modifier le Mouvement</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body px-4 py-0">
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted small">Produit *</label>
                        <select name="produit_id" id="edit-mvt-produit-id" class="form-select" required>
                            <option value="">-- Sélectionner --</option>
                            <?php foreach ($produits as $p): ?>
                                <option value="<?= (int) $p['id'] ?>">
                                    <?= e($p['categorie_nom']) ?> - <?= e($p['nom']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted small">Type Mouvement *</label>
                        <select name="type" id="edit-mvt-type" class="form-select" required>
                            <option value="entree">Entrée stock (+)</option>
                            <option value="sortie">Sortie stock (-)</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted small">Quantité *</label>
                        <input type="number" name="quantite_mvt" id="edit-mvt-quantite" class="form-control" min="1" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted small">N° Bon *</label>
                        <input type="text" name="numero_bon" id="edit-mvt-bon" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted small">Véhicule de Transport</label>
                        <input type="text" name="matricule_transport" id="edit-mvt-transport" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted small">Serre</label>
                        <input type="text" name="serre" id="edit-mvt-serre" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted small">Bloc</label>
                        <input type="text" name="bloc" id="edit-mvt-bloc" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted small">Date Mouvement *</label>
                        <input type="date" name="date_mouvement" id="edit-mvt-date" class="form-control" required>
                    </div>
                </div>
                <div class="modal-footer border-top-0 p-4">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary px-4">Enregistrer</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Add Category Modal -->
<div class="modal fade" id="addCategorieModal" tabindex="-1" aria-labelledby="addCategorieModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post">
            <input type="hidden" name="action" value="add_categorie">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 14px;">
                <div class="modal-header border-bottom-0 p-4">
                    <h5 class="modal-title fw-bold text-dark" id="addCategorieModalLabel">
                        <i class="bi bi-plus-circle text-primary me-2"></i>Ajouter une Catégorie
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body px-4 py-0">
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted small">Nom de la Catégorie *</label>
                        <input type="text" name="nom" class="form-control" placeholder="Ex: Gazoil" required>
                    </div>
                </div>
                <div class="modal-footer border-top-0 p-4">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary px-4">Ajouter</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Edit Category Modal -->
<div class="modal fade" id="editCategorieModal" tabindex="-1" aria-labelledby="editCategorieModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post">
            <input type="hidden" name="action" value="edit_categorie">
            <input type="hidden" name="id" id="edit-cat-id">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 14px;">
                <div class="modal-header border-bottom-0 p-4">
                    <h5 class="modal-title fw-bold text-dark" id="editCategorieModalLabel">
                        <i class="bi bi-pencil-square text-primary me-2"></i>Modifier la Catégorie
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body px-4 py-0">
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted small">Nom de la Catégorie *</label>
                        <input type="text" name="nom" id="edit-cat-nom" class="form-control" required>
                    </div>
                </div>
                <div class="modal-footer border-top-0 p-4">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary px-4">Enregistrer</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
    function openEditMvtModal(id, produitId, type, quantite, bon, transport, date, serre, bloc) {
        document.getElementById('edit-mvt-id').value = id;
        document.getElementById('edit-mvt-produit-id').value = produitId;
        document.getElementById('edit-mvt-type').value = type;
        document.getElementById('edit-mvt-quantite').value = quantite;
        document.getElementById('edit-mvt-bon').value = bon;
        document.getElementById('edit-mvt-transport').value = transport;
        document.getElementById('edit-mvt-serre').value = serre || '';
        document.getElementById('edit-mvt-bloc').value = bloc || '';
        document.getElementById('edit-mvt-date').value = date;
        
        var modal = new bootstrap.Modal(document.getElementById('editMouvementModal'));
        modal.show();
    }

    function openEditModal(id, nom, categorieId, diametre) {
        document.getElementById('edit-id').value = id;
        document.getElementById('edit-nom').value = nom;
        document.getElementById('edit-categorie-id').value = categorieId;
        document.getElementById('edit-diametre').value = diametre || '';
        
        var modal = new bootstrap.Modal(document.getElementById('editProduitModal'));
        modal.show();
    }

    function openCategoryFilterModal() {
        var modal = new bootstrap.Modal(document.getElementById('categoryFilterModal'));
        modal.show();
    }

    function applyCategoryFilterFromModal() {
        var catId = document.getElementById('modal-filter-categorie-id').value;
        const url = new URL(window.location.href);
        if (catId > 0) {
            url.searchParams.set('categorie_id', catId);
        } else {
            url.searchParams.delete('categorie_id');
        }
        window.location.href = url.toString();
    }

    function filterByDate(val) {
        const url = new URL(window.location.href);
        if (val) {
            url.searchParams.set('date_filtre', val);
        } else {
            url.searchParams.delete('date_filtre');
        }
        window.location.href = url.toString();
    }

    function openAddCategoryModal() {
        var modal = new bootstrap.Modal(document.getElementById('addCategorieModal'));
        modal.show();
    }

    function openEditCategoryModal(id, nom) {
        document.getElementById('edit-cat-id').value = id;
        document.getElementById('edit-cat-nom').value = nom;
        var modal = new bootstrap.Modal(document.getElementById('editCategorieModal'));
        modal.show();
    }

    function deleteCategory(id, nom) {
        if (confirm("Voulez-vous vraiment supprimer la catégorie \"" + nom + "\" ? Tous ses produits seront également supprimés.")) {
            var form = document.createElement('form');
            form.method = 'POST';
            form.style.display = 'none';
            
            var actionInput = document.createElement('input');
            actionInput.name = 'action';
            actionInput.value = 'delete_categorie';
            form.appendChild(actionInput);
            
            var idInput = document.createElement('input');
            idInput.name = 'id';
            idInput.value = id;
            form.appendChild(idInput);
            
            document.body.appendChild(form);
            form.submit();
        }
    }
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
