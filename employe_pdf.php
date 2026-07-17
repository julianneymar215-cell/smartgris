<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireRole(['rh']);

$pdo = getPDO();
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
    redirect(BASE_URL . '/employes.php');
}

$photoUrl = !empty($emp['photo']) ? UPLOAD_URL . $emp['photo'] : '';
?>
<!DOCTYPE html>
<html lang="fr">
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
        <?= e(_t('Télécharger / Imprimer PDF')) ?>
    </button>
    <a href="<?= e(BASE_URL) ?>/employes.php" class="btn btn-secondary ms-2"><?= e(_t('Retour')) ?></a>
</div>

<div class="pdf-document">
    <div class="pdf-title-section" style="display: flex; justify-content: space-between; align-items: center; border-bottom: 3px solid #4f46e5; padding-bottom: 0.5rem; margin-bottom: 1.5rem;">
        <h2 style="font-size: 1.5rem; font-weight: 700; color: #4f46e5; margin: 0;"><?= e(_t('FICHE EMPLOYÉ')) ?></h2>
        <span style="font-size: 0.95rem; color: #64748b; font-weight: 600;"><?= e(date('d/m/Y')) ?></span>
    </div>

    <div class="cin-placeholder" style="height: 10cm; margin-bottom: 2rem;">
    </div>

    <div class="pdf-content">
        <table class="pdf-table">
            <tr><th><?= e(_t('Matricule')) ?></th><td><?= e($emp['matricule']) ?></td></tr>
            <tr><th><?= e(_t('Nom')) ?></th><td><?= e($emp['nom']) ?></td></tr>
            <tr><th><?= e(_t('Prénom')) ?></th><td><?= e($emp['prenom']) ?></td></tr>
            <tr><th><?= e(_t('CIN')) ?></th><td><?= e($emp['cin']) ?></td></tr>
            <tr><th><?= e(_t('CNSS')) ?></th><td><?= e($emp['cnss'] ?: '-') ?></td></tr>
            <tr><th><?= e(_t('Téléphone')) ?></th><td><?= e($emp['telephone']) ?></td></tr>
            <tr><th><?= e(_t('Adresse')) ?></th><td><?= e($emp['adresse']) ?></td></tr>
            <tr><th><?= e(_t('Situation familiale')) ?></th><td><?= e($emp['situation_familiale'] ?: '-') ?></td></tr>
            <tr><th><?= e(_t('Nombre d\'enfants')) ?></th><td><?= (int) ($emp['nombre_enfants'] ?? 0) ?></td></tr>
            <tr><th><?= e(_t('Mode de paiement')) ?></th><td><?= e(ucfirst($emp['mode_paiement'] ?? '-')) ?></td></tr>
            <tr><th><?= e(_t('Niveau scolaire')) ?></th><td><?= e($emp['niveau_scolaire'] ?: '-') ?></td></tr>
            <tr><th><?= e(_t('Date naissance')) ?></th><td><?= $emp['date_naissance'] ? e(date('d/m/Y', strtotime($emp['date_naissance']))) : '-' ?></td></tr>
            <tr><th><?= e(_t('Date embauche')) ?></th><td><?= $emp['date_embauche'] ? e(date('d/m/Y', strtotime($emp['date_embauche']))) : '-' ?></td></tr>
            <tr><th><?= e(_t('Poste')) ?></th><td><?= e($emp['poste']) ?></td></tr>
            <?php if (strtolower($emp['mode_paiement'] ?? '') === 'mensuel'): ?>
                <tr><th><?= e(_t('Salaire (mensuel)')) ?></th><td><?= number_format((float) $emp['salaire'], 2, ',', ' ') ?> DH/mois</td></tr>
            <?php elseif (strtolower($emp['mode_paiement'] ?? '') === 'quinzainier'): ?>
                <tr><th><?= e(_t('Salaire (quinzainier)')) ?></th><td><?= number_format((float) $emp['salaire_horaire'], 2, ',', ' ') ?> DH/h</td></tr>
            <?php else: ?>
                <tr><th><?= e(_t('Salaire')) ?></th><td><?= number_format((float) $emp['salaire'], 2, ',', ' ') ?> DH</td></tr>
            <?php endif; ?>
            <tr><th><?= e(_t('Date de sortie')) ?></th><td>.............................................</td></tr>
        </table>
    </div>
</div>
</body>
</html>
