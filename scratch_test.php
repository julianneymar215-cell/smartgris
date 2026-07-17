<?php
require 'config.php';
require 'database.php';
$pdo = getPDO();
$societeId = 1; // Let's check what societe_ids exist
$res = $pdo->query("SELECT * FROM pointages")->fetchAll();
echo "All pointages:\n";
print_r($res);
