<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireRole(['rh']);

$pdo = getPDO();
$societeId = societeIdOrFail();
$id = (int) get('id');

$stmt = $pdo->prepare('SELECT e.*, s.nom AS societe_nom FROM employes e
    INNER JOIN societes s ON s.id = e.societe_id
    WHERE e.id = ? AND e.societe_id = ?');
$stmt->execute([$id, $societeId]);
$emp = $stmt->fetch();

if (!$emp) {
    setFlash('danger', _t('Employé introuvable.'));
    redirect(BASE_URL . '/employes.php');
}

$photoUrl = !empty($emp['photo']) ? UPLOAD_URL . $emp['photo'] : '';
$qrData = employeQrData((int) $emp['societe_id'], $emp['matricule']);
$qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=120x120&data=' . urlencode($qrData);
startSession();
$lang = $_SESSION['lang'] ?? 'fr';
$dir = $lang === 'ar' ? 'rtl' : 'ltr';
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>" dir="<?= $dir ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e(_t('Badge')) ?> - <?= e($emp['matricule']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?= e(BASE_URL) ?>/assets/css/style.css" rel="stylesheet">
</head>
<body class="badge-page">
<div class="badge-container">
    <div class="employee-badge">
        <div class="badge-header"><?= e($emp['societe_nom']) ?></div>
        <div class="badge-body">
            <div class="badge-photo">
                <?php if ($photoUrl): ?>
                    <img src="<?= e($photoUrl) ?>" alt="<?= e(_t('Photo')) ?>">
                <?php else: ?>
                    <div class="badge-photo-placeholder"><i class="bi bi-person"></i></div>
                <?php endif; ?>
            </div>
            <div class="badge-info">
                <h2><?= e($emp['nom'] . ' ' . $emp['prenom']) ?></h2>
                <p class="badge-matricule"><?= e($emp['matricule']) ?></p>
                <?php if (!empty($emp['numero_badge']) && $emp['numero_badge'] !== $emp['matricule']): ?>
                    <p class="badge-poste"><small><?= e(_t('Badge')) ?> : <?= e($emp['numero_badge']) ?></small></p>
                <?php endif; ?>
                <p class="badge-poste"><?= e($emp['poste']) ?></p>
            </div>
            <div class="badge-qr">
                <img src="<?= e($qrUrl) ?>" alt="QR Code">
            </div>
        </div>
    </div>
    <div class="text-center mt-4 no-print">
        <button onclick="window.print()" class="btn btn-primary me-2">
            <i class="bi bi-printer"></i><?= e(_t('Imprimer le badge')) ?></button>
        <a href="<?= e(BASE_URL) ?>/employes.php" class="btn btn-secondary"><?= e(_t('Retour')) ?></a>
    </div>
</div>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
</body>
</html>
