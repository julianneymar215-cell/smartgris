<?php declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';

echo "<h1>Nettoyage des catégories dupliquées</h1>";
echo "<hr>";

try {
    $pdo = getPDO();
    
    // Récupérer toutes les sociétés
    $stmt = $pdo->query("SELECT id FROM societes");
    $societes = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    foreach ($societes as $societeId) {
        echo "<h3>Société ID: $societeId</h3>";
        
        // Récupérer les catégories
        $stmt = $pdo->prepare("SELECT id, nom FROM categories_produits WHERE societe_id = ? ORDER BY nom, id ASC");
        $stmt->execute([$societeId]);
        $categories = $stmt->fetchAll();
        
        $seen = [];
        $toDelete = [];
        
        foreach ($categories as $cat) {
            $nom = $cat['nom'];
            if (isset($seen[$nom])) {
                // Cette catégorie est un doublon
                $toDelete[] = $cat['id'];
                echo "<p style='color: orange;'>Doublon trouvé: {$cat['nom']} (ID: {$cat['id']}) à supprimer</p>";
            } else {
                $seen[$nom] = $cat['id'];
            }
        }
        
        if (!empty($toDelete)) {
            // Supprimer les doublons
            $placeholders = implode(',', array_fill(0, count($toDelete), '?'));
            $stmt = $pdo->prepare("DELETE FROM categories_produits WHERE id IN ($placeholders)");
            $stmt->execute($toDelete);
            echo "<p style='color: green;'>" . count($toDelete) . " doublons supprimés!</p>";
        } else {
            echo "<p style='color: green;'>Aucun doublon trouvé.</p>";
        }
        
        echo "<hr>";
    }
    
    echo "<h2 style='color: green;'>Nettoyage terminé !</h2>";
    echo "<a href='" . BASE_URL . "/stock.php' class='btn btn-primary'>Retour au stock</a>";
    
} catch (Throwable $e) {
    echo "<h2 style='color: red;'>Erreur !</h2>";
    echo "<p>" . nl2br(htmlspecialchars($e->getMessage())) . "</p>";
}
