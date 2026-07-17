<?php declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';

echo "<h1>ULTIMATE MAZOUT REMOVER</h1>";

try {
    $pdo = getPDO();
    
    echo "<h2>Step 1: Checking database structure</h2>";
    
    // Step 1: Get all companies
    $stmt = $pdo->query("SELECT id, nom FROM societes");
    $societes = $stmt->fetchAll();
    echo "<p>Found " . count($societes) . " companies</p>";
    
    foreach ($societes as $soc) {
        $sid = $soc['id'];
        $sname = $soc['nom'];
        echo "<hr><h3>Processing Company: $sname (ID: $sid)</h3>";
        
        // Step 2: Find Gazoil category, create if missing
        $stmtGaz = $pdo->prepare("SELECT id FROM categories_produits WHERE societe_id = ? AND nom = 'Gazoil' LIMIT 1");
        $stmtGaz->execute([$sid]);
        $gazoil = $stmtGaz->fetch();
        
        if (!$gazoil) {
            echo "<p style='color: orange;'>⚠️ Creating Gazoil category...</p>";
            $insertGaz = $pdo->prepare("INSERT INTO categories_produits (societe_id, nom) VALUES (?, 'Gazoil')");
            $insertGaz->execute([$sid]);
            $gazoilId = $pdo->lastInsertId();
            echo "<p style='color: green;'>✅ Gazoil category created (ID: $gazoilId)</p>";
        } else {
            $gazoilId = $gazoil['id'];
            echo "<p style='color: blue;'>ℹ️ Gazoil category already exists (ID: $gazoilId)</p>";
        }
        
        // Step 3: Find any Mazout-like categories (case-insensitive)
        $stmtMaz = $pdo->prepare("SELECT id, nom FROM categories_produits WHERE societe_id = ? AND LOWER(nom) = 'mazout'");
        $stmtMaz->execute([$sid]);
        $mazCategories = $stmtMaz->fetchAll();
        
        if (!empty($mazCategories)) {
            foreach ($mazCategories as $mazCat) {
                $mazId = $mazCat['id'];
                $mazName = $mazCat['nom'];
                echo "<p style='color: red;'>🚨 Found Mazout-like category: '$mazName' (ID: $mazId)</p>";
                
                // Step 4: Move all products from Mazout to Gazoil
                $updateProds = $pdo->prepare("UPDATE produits SET categorie_id = ? WHERE societe_id = ? AND categorie_id = ?");
                $updateProds->execute([$gazoilId, $sid, $mazId]);
                $prodCount = $updateProds->rowCount();
                echo "<p style='color: green;'>✅ Moved $prodCount products from '$mazName' to Gazoil</p>";
                
                // Step 5: Delete the Mazout category
                $deleteCat = $pdo->prepare("DELETE FROM categories_produits WHERE id = ?");
                $deleteCat->execute([$mazId]);
                echo "<p style='color: green;'>✅ Deleted category '$mazName' (ID: $mazId)</p>";
            }
        } else {
            echo "<p style='color: blue;'>ℹ️ No Mazout categories found for this company</p>";
        }
    }
    
    echo "<hr><h2>Step 2: Verifying final categories</h2>";
    
    // Verify final categories
    foreach ($societes as $soc) {
        $sid = $soc['id'];
        $sname = $soc['nom'];
        
        $stmtFinal = $pdo->prepare("SELECT id, nom FROM categories_produits WHERE societe_id = ? ORDER BY nom");
        $stmtFinal->execute([$sid]);
        $finalCats = $stmtFinal->fetchAll();
        
        echo "<h3>Company: $sname</h3>";
        echo "<ul>";
        foreach ($finalCats as $fc) {
            echo "<li>✅ " . htmlspecialchars($fc['nom']) . "</li>";
        }
        echo "</ul>";
    }
    
    echo "<hr><h1 style='color: green;'>✅ DONE! Mazout is GONE! Refresh your stock page!</h1>";
    
} catch (Throwable $e) {
    echo "<h1 style='color: red;'>❌ ERROR!</h1>";
    echo "<p>" . nl2br(htmlspecialchars($e->getMessage())) . "</p>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
}
?>
