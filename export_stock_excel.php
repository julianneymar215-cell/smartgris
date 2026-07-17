<?php declare(strict_types=1);
ob_start();

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/excel_helper.php';

requireRole(['magasinier', 'admin']);

$pdo = getPDO();
$societeId = societeIdOrFail();
$categorieId = isset($_GET['categorie_id']) ? (int)$_GET['categorie_id'] : 0;
$exportAll = isset($_GET['export_all']) && $_GET['export_all'] === '1';

// Get categories to export
$categories = [];
if ($exportAll) {
    $stmt = $pdo->prepare('SELECT id, nom FROM categories_produits WHERE societe_id = ? ORDER BY nom ASC');
    $stmt->execute([$societeId]);
    $categories = $stmt->fetchAll();
} elseif ($categorieId > 0) {
    $stmt = $pdo->prepare('SELECT id, nom FROM categories_produits WHERE societe_id = ? AND id = ?');
    $stmt->execute([$societeId, $categorieId]);
    $categories = $stmt->fetchAll();
}

if (empty($categories)) {
    // Fallback if no categories exist
    $stmt = $pdo->prepare('SELECT id, nom FROM categories_produits WHERE societe_id = ? ORDER BY nom ASC');
    $stmt->execute([$societeId]);
    $categories = $stmt->fetchAll();
}

if (ob_get_length()) {
    ob_clean();
}

$filename = 'Export_Stock_' . date('Y-m-d_His') . '.xls';
excelSendHeaders($filename);
excelDocumentStart('Rapport Stock ERP');

foreach ($categories as $cat) {
    $catId = (int) $cat['id'];
    $catNom = $cat['nom'];

    // Get products in this category
    $stmt = $pdo->prepare('SELECT p.id, p.nom, p.quantite AS stock_restant,
        COALESCE(SUM(CASE WHEN m.type = "entree" THEN m.quantite ELSE 0 END), 0) AS total_entrees,
        COALESCE(SUM(CASE WHEN m.type = "sortie" THEN m.quantite ELSE 0 END), 0) AS total_sorties
        FROM produits p
        LEFT JOIN mouvements_stock m ON m.produit_id = p.id AND m.societe_id = p.societe_id
        WHERE p.societe_id = ? AND p.categorie_id = ?
        GROUP BY p.id, p.nom, p.quantite
        ORDER BY p.nom ASC');
    $stmt->execute([$societeId, $catId]);
    $produits = $stmt->fetchAll();

    // Limit sheet name to 31 chars as required by Excel
    $sheetName = mb_substr(preg_replace('/[\\\\\\/*?:\\[\\]]/', '', $catNom) ?: 'Feuille', 0, 31);
    
    excelWorksheetStart($sheetName);
    
    // Set column widths
    echo '<Column ss:Width="250"/>' . "\n"; // Produit
    echo '<Column ss:Width="100"/>' . "\n"; // Entrées
    echo '<Column ss:Width="100"/>' . "\n"; // Sorties
    echo '<Column ss:Width="120"/>' . "\n"; // Stock restant

    // Title & Date block
    excelRow(['RAPPORT DE STOCK - ' . mb_strtoupper($catNom)], 'title');
    excelRow(['Exporté le : ' . date('d/m/Y H:i')], 'subtitle');
    excelRow([]);

    // Table headers
    excelRow(['Produit', 'Entrées', 'Sorties', 'Stock Restant'], 'header');

    if (empty($produits)) {
        excelRow(['Aucun produit dans cette catégorie', 0, 0, 0], 'row-normal');
    } else {
        foreach ($produits as $index => $p) {
            $style = ($index % 2 === 0) ? 'row-normal' : 'row-alt';
            excelRow([
                $p['nom'],
                (int)$p['total_entrees'],
                (int)$p['total_sorties'],
                (int)$p['stock_restant']
            ], $style);
        }
    }

    excelWorksheetEnd();
}

excelDocumentEnd();
