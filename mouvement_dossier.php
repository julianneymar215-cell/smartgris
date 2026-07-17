<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireRole(['magasinier', 'admin']);

$pdo = getPDO();
$societeId = societeIdOrFail();

$id = (int) get('id');

// Fetch movement details with product, category and society
$stmt = $pdo->prepare('
    SELECT m.*, p.nom AS produit_nom, p.diametre AS produit_diametre, c.nom AS categorie_nom,
           s.nom AS societe_nom, s.adresse AS societe_adresse, s.telephone AS societe_tel
    FROM mouvements_stock m
    JOIN produits p ON m.produit_id = p.id
    LEFT JOIN categories_produits c ON p.categorie_id = c.id
    JOIN societes s ON m.societe_id = s.id
    WHERE m.id = ? AND m.societe_id = ?
');
$stmt->execute([$id, $societeId]);
$mvt = $stmt->fetch();

if (!$mvt) {
    die("Mouvement introuvable.");
}

$pageTitle = "Dossier Mouvement - " . $mvt['numero_bon'];
?>
<!DOCTYPE html>
<html lang="fr" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body {
            background-color: #f1f5f9;
            color: #1e293b;
            font-family: 'Plus Jakarta Sans', sans-serif;
        }
        .pdf-toolbar {
            background-color: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            padding: 15px 30px;
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);
        }
        .dossier-page {
            background-color: #ffffff;
            width: 210mm;
            min-height: 297mm;
            margin: 30px auto;
            padding: 20mm;
            box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1);
            border-radius: 8px;
            border: 1px solid #e2e8f0;
            position: relative;
        }
        .header-box {
            border-bottom: 2px solid #3b82f6;
            padding-bottom: 20px;
            margin-bottom: 30px;
        }
        .company-name {
            font-size: 24px;
            font-weight: 800;
            color: #1e3a8a;
        }
        .document-title {
            font-size: 22px;
            font-weight: 700;
            text-transform: uppercase;
            color: #3b82f6;
            margin-top: 10px;
        }
        .info-table th {
            width: 35%;
            font-weight: 600;
            color: #475569;
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            padding: 12px;
        }
        .info-table td {
            border: 1px solid #cbd5e1;
            padding: 12px;
            font-weight: 500;
        }
        .signatures-section {
            margin-top: 80px;
        }
        .signature-box {
            text-align: center;
            border-top: 1px dashed #cbd5e1;
            padding-top: 15px;
            margin-top: 60px;
            width: 80%;
            margin-left: auto;
            margin-right: auto;
        }
        @media print {
            body {
                background-color: #ffffff;
                padding: 0;
                margin: 0;
            }
            .no-print {
                display: none !important;
            }
            .dossier-page {
                margin: 0;
                padding: 15mm;
                box-shadow: none;
                border: none;
                width: 100%;
                min-height: auto;
            }
        }
    </style>
</head>
<body>

<div class="pdf-toolbar no-print d-flex justify-content-between align-items-center">
    <div>
        <h5 class="mb-0 fw-bold"><i class="bi bi-file-earmark-pdf text-primary me-2"></i>Dossier de Mouvement</h5>
        <small class="text-muted">Bon N°: <?= e($mvt['numero_bon']) ?></small>
    </div>
    <div>
        <button onclick="window.print()" class="btn btn-danger px-4 fw-bold">
            <i class="bi bi-printer me-2"></i>Imprimer / Télécharger PDF
        </button>
        <a href="<?= e(BASE_URL) ?>/stock.php" class="btn btn-secondary ms-2">Retour</a>
    </div>
</div>

<div class="dossier-page">
    <div class="header-box d-flex justify-content-between align-items-start">
        <div>
            <div class="company-name"><?= e($mvt['societe_nom']) ?></div>
            <div class="text-muted small mt-1">
                <i class="bi bi-geo-alt me-1"></i><?= e($mvt['societe_adresse'] ?: 'Adresse non renseignée') ?><br>
                <i class="bi bi-telephone me-1"></i><?= e($mvt['societe_tel'] ?: 'Téléphone non renseigné') ?>
            </div>
        </div>
        <div class="text-end">
            <div class="document-title"><?= $mvt['type'] === 'entree' ? 'Bon de Réception' : 'Bon de Sortie' ?></div>
            <div class="fw-semibold text-secondary mt-1">N° Bon: <span class="text-dark"><?= e($mvt['numero_bon']) ?></span></div>
            <div class="text-muted small mt-1">Date: <?= date('d/m/Y', strtotime($mvt['date_mouvement'])) ?></div>
        </div>
    </div>

    <div class="content-section">
        <h5 class="fw-bold mb-3 text-dark"><i class="bi bi-info-circle text-primary me-2"></i>Détails du Mouvement</h5>
        <table class="table table-bordered info-table">
            <tr>
                <th>Produit</th>
                <td>
                    <strong><?= e($mvt['produit_nom']) ?></strong>
                    <?php if (!empty($mvt['produit_diametre'])): ?>
                        <span class="text-muted ms-2">(Ø: <?= e($mvt['produit_diametre']) ?>)</span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th>Catégorie</th>
                <td><?= e($mvt['categorie_nom']) ?></td>
            </tr>
            <tr>
                <th>Type de Mouvement</th>
                <td>
                    <?php if ($mvt['type'] === 'entree'): ?>
                        <span class="text-success fw-bold"><i class="bi bi-plus-circle me-1"></i>Entrée en stock</span>
                    <?php else: ?>
                        <span class="text-warning fw-bold"><i class="bi bi-dash-circle me-1"></i>Sortie du stock</span>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th>Quantité</th>
                <td class="fs-5 fw-bold text-primary"><?= (int)$mvt['quantite'] ?></td>
            </tr>
            <tr>
                <th>Véhicule de Transport</th>
                <td><?= e($mvt['matricule_transport'] ?: '-') ?></td>
            </tr>
            <?php if (!empty($mvt['serre'])): ?>
            <tr>
                <th>Serre</th>
                <td><?= e($mvt['serre']) ?></td>
            </tr>
            <?php endif; ?>
            <?php if (!empty($mvt['bloc'])): ?>
            <tr>
                <th>Bloc</th>
                <td><?= e($mvt['bloc']) ?></td>
            </tr>
            <?php endif; ?>
        </table>
    </div>

    <div class="signatures-section row">
        <div class="col-6">
            <div class="fw-bold text-center text-secondary">Le Magasinier</div>
            <div class="signature-box">Signature & Cachet</div>
        </div>
        <div class="col-6">
            <div class="fw-bold text-center text-secondary"><?= $mvt['type'] === 'entree' ? 'Le Livreur / Fournisseur' : 'Le Réceptionnaire' ?></div>
            <div class="signature-box">Signature</div>
        </div>
    </div>
</div>

<script>
window.addEventListener('DOMContentLoaded', (event) => {
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('print') === '1') {
        setTimeout(() => {
            window.print();
        }, 300);
    }
});
</script>
</body>
</html>
