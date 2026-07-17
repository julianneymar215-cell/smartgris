<?php declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';

echo "<h1>Merge Mazout → Gazoil</h1>";

try {
    $pdo = getPDO();
    
    // Get all companies
    $stmt = $pdo->query("SELECT id FROM societes");
    $societes = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    foreach ($societes as $sid) {
        echo "<h2>Processing Société ID: $sid</h2>";
        
        // Step 1: Get or create Gazoil category
        $stmt = $pdo->prepare("SELECT id FROM categories_produits WHERE societe_id = ? AND nom = 'Gazoil' LIMIT 1");
        $stmt->execute([$sid]);
        $gazoil = $stmt->fetch();
        
        if (!$gazoil) {
            echo "<p style='color: orange;'>⚠️ Creating Gazoil category...</p>";
            $insert = $pdo->prepare("INSERT INTO categories_produits (societe_id, nom) VALUES (?, 'Gazoil')");
            $insert->execute([$sid]);
            $gazoilId = $pdo->lastInsertId();
            echo "<p style='color: green;'>✅ Gazoil category created with ID: $gazoilId</p>";
        } else {
            $gazoilId = $gazoil['id'];
            echo "<p style='color: blue;'>ℹ️ Gazoil category found with ID: $gazoilId</p>";
        }
        
        // Step 2: Find Mazout category
        $stmt = $pdo->prepare("SELECT id FROM categories_produits WHERE societe_id = ? AND nom = 'Mazout' LIMIT 1");
        $stmt->execute([$sid]);
        $mazout = $stmt->fetch();
        
        if ($mazout) {
            $mazoutId = $mazout['id'];
            echo "<p style='color: orange;'>⚠️ Found Mazout category with ID: $mazoutId</p>";
            
            // Step 3: Move all products from Mazout to Gazoil
            $update = $pdo->prepare("UPDATE produits SET categorie_id = ? WHERE societe_id = ? AND categorie_id = ?");
            $update->execute([$gazoilId, $sid, $mazoutId]);
            $productsMoved = $update->rowCount();
            echo "<p style='color: green;'>✅ Moved $productsMoved products from Mazout to Gazoil</p>";
            
            // Step 4: Delete Mazout category
            $delete = $pdo->prepare("DELETE FROM categories_produits WHERE id = ?");
            $delete->execute([$mazoutId]);
            echo "<p style='color: green;'>✅ Deleted Mazout category</p>";
        } else {
            echo "<p style='color: blue;'>ℹ️ No Mazout category found for this société</p>";
        }
        
        echo "<hr>";
    }
    
    echo "<h1 style='color: green;'>✅ All done!</h1>";
    
} catch (Throwable $e) {
    echo "<h1 style='color: red;'>❌ Error!</h1>";
    echo "<p>" . nl2br(htmlspecialchars($e->getMessage())) . "</p>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
}
?>
