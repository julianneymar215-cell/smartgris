<?php declare(strict_types=1);

/**
 * Script d'installation rapide — exécuter une seule fois :
 * http://localhost/gestion_societe/install.php
 */

require_once __DIR__ . '/config.php';

$messages = [];
$ok = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $dsn = sprintf('mysql:host=%s;port=%d;charset=%s', DB_HOST, DB_PORT, DB_CHARSET);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        $sqlFile = __DIR__ . '/sql/gestion_societe.sql';
        if (!is_file($sqlFile)) {
            throw new RuntimeException('Fichier SQL introuvable : sql/gestion_societe.sql');
        }

        $sql = file_get_contents($sqlFile);
        if ($sql === false || trim($sql) === '') {
            throw new RuntimeException('Impossible de lire le fichier SQL.');
        }

        $pdo->exec($sql);
        $messages[] = 'Base de données installée avec succès.';
        $ok = true;
    } catch (Throwable $e) {
        $messages[] = 'Erreur : ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Installation - <?= htmlspecialchars(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light py-5">
<div class="container" style="max-width:600px">
    <div class="card shadow">
        <div class="card-header"><strong>Installation <?= htmlspecialchars(APP_NAME) ?></strong></div>
        <div class="card-body">
            <?php foreach ($messages as $msg): ?>
                <div class="alert alert-<?= $ok ? 'success' : 'danger' ?>"><?= htmlspecialchars($msg) ?></div>
            <?php endforeach; ?>

            <?php if ($ok): ?>
                <p>Connexion Super Admin : <code>superadmin</code> / <code>admin123</code></p>
                <a href="<?= htmlspecialchars(BASE_URL) ?>/login.php" class="btn btn-primary">Aller au login</a>
            <?php else: ?>
                <p>Ce script crée la base <strong><?= htmlspecialchars(DB_NAME) ?></strong> et importe toutes les tables.</p>
                <p class="text-muted small">Assurez-vous que MySQL est démarré dans XAMPP.</p>
                <form method="post">
                    <button type="submit" class="btn btn-success">Installer la base de données</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>
