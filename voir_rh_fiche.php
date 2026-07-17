<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireRole(['admin']);
require_once __DIR__ . '/includes/stationnaire_helper.php';

$pdo = getPDO();
ensureStationnaireSchema($pdo);
$societeId = societeIdOrFail();
$id = (int) get('id');

$stmt = $pdo->prepare('SELECT e.*, s.nom AS societe_nom, s.adresse AS societe_adresse, s.telephone AS societe_tel
    FROM employes e
    INNER JOIN societes s ON s.id = e.societe_id
    WHERE e.id = ? AND e.societe_id = ?');
$stmt->execute([$id, $societeId]);
$emp = $stmt->fetch();

if (!$emp) {
    setFlash('danger', _t('Employé introuvable.'));
    redirect(BASE_URL . '/voir_rh.php');
}

$photoUrl = !empty($emp['photo']) ? UPLOAD_URL . $emp['photo'] : '';

startSession();
$lang = $_SESSION['lang'] ?? 'fr';
$dir = $lang === 'ar' ? 'rtl' : 'ltr';
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>" dir="<?= $dir ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e(_t('Fiche Employé')) ?> - <?= e($emp['matricule']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?= e(BASE_URL) ?>/assets/css/style.css" rel="stylesheet">
</head>
<body class="pdf-page">
<div class="pdf-toolbar no-print">
    <button onclick="window.print()" class="btn btn-danger">
        <?= e(_t('Imprimer')) ?>
    </button>
    <a href="<?= e(BASE_URL) ?>/voir_rh.php" class="btn btn-secondary ms-2"><?= e(_t('Retour')) ?></a>
</div>

<div class="pdf-document">
    <div class="pdf-header">
        <div>
            <h1><?= e($emp['societe_nom']) ?></h1>
            <p><?= e($emp['societe_adresse']) ?></p>
            <p><?= e(_t('Téléphone')) ?> : <?= e($emp['societe_tel']) ?></p>
        </div>
        <div class="pdf-title">
            <h2><?= e(_t('FICHE EMPLOYÉ')) ?></h2>
            <p><?= e(date('d/m/Y')) ?></p>
        </div>
    </div>

    <div class="pdf-content">
        <div class="pdf-photo-box">
            <?php if ($photoUrl): ?>
                <img src="<?= e($photoUrl) ?>" alt="Photo">
            <?php else: ?>
                <div class="pdf-photo-placeholder"><?= e(_t('Pas de photo')) ?></div>
            <?php endif; ?>
        </div>
        <table class="pdf-table">
            <tr><th><?= e(_t('Matricule')) ?></th><td><?= e($emp['matricule']) ?></td></tr>
            <tr><th><?= e(_t('Nom')) ?></th><td><?= e($emp['nom']) ?></td></tr>
            <tr><th><?= e(_t('Prénom')) ?></th><td><?= e($emp['prenom']) ?></td></tr>
            <tr><th><?= e(_t('CIN')) ?></th><td><?= e($emp['cin']) ?></td></tr>
            <tr><th><?= e(_t('CNSS')) ?></th><td><?= e($emp['cnss'] ?? '-') ?></td></tr>
            <tr><th><?= e(_t('Téléphone')) ?></th><td><?= e($emp['telephone']) ?></td></tr>
            <tr><th><?= e(_t('Adresse')) ?></th><td><?= e($emp['adresse']) ?></td></tr>
            <tr><th><?= e(_t('Date naissance')) ?></th><td><?= $emp['date_naissance'] ? e(date('d/m/Y', strtotime($emp['date_naissance']))) : '-' ?></td></tr>
            <tr><th><?= e(_t('Date embauche')) ?></th><td><?= $emp['date_embauche'] ? e(date('d/m/Y', strtotime($emp['date_embauche']))) : '-' ?></td></tr>
            <tr><th><?= e(_t('Poste')) ?></th><td><?= e($emp['poste']) ?></td></tr>
            <tr><th><?= e(_t('Salaire')) ?></th><td><?= number_format((float) $emp['salaire'], 2, ',', ' ') ?> DH</td></tr>
        </table>
    </div>

    <div class="pdf-footer">
        <p><?= e(_t('Document généré par')) ?> <?= e(APP_NAME) ?> — <?= e(_t('Consultation Admin Société')) ?></p>
    </div>
</div>
</body>
</html>
