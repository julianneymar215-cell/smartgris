<?php declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';

echo "<h1>Update Categories: Mazout → Gazoil</h1>";

try {
    $pdo = getPDO();
    
    // Update all categories named Mazout to Gazoil
    $stmt = $pdo->prepare("UPDATE categories_produits SET nom = 'Gazoil' WHERE nom = 'Mazout'");
    $stmt->execute();
    $count = $stmt->rowCount();
    
    echo "<p style='color: green;'>✅ Updated $count categories from 'Mazout' to 'Gazoil'!</p>";
    
} catch (Throwable $e) {
    echo "<h1 style='color: red;'>❌ Error!</h1>";
    echo "<p>" . nl2br(htmlspecialchars($e->getMessage())) . "</p>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
}
?>
