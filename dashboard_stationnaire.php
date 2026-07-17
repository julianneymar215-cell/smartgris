<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/stationnaire_helper.php';
requireRole(['stationnaire']);

$pdo = getPDO();
ensureStationnaireSchema($pdo);
$societeId = societeIdOrFail();
$user = currentUser();
$pageTitle = _t('Dashboard Stationnaire');
$activeMenu = 'dashboard';

[$dateDebut, $dateFin] = stationnaireResolveDateRange(date('Y-m-01'), date('Y-m-d'));
$summary = getStationnaireSummary($pdo, $societeId, $dateDebut, $dateFin);

$stmt = $pdo->prepare('SELECT serre, secteur, irrigation_numero, date_irrigation
    FROM stationnaire_irrigations
    WHERE societe_id = ?
    ORDER BY date_irrigation DESC, id DESC
    LIMIT 1');
$stmt->execute([$societeId]);
$derniereIrrigation = $stmt->fetch();

$stmt = $pdo->prepare('SELECT bag_a, bag_b, bag_acide, date_melange
    FROM stationnaire_melanges
    WHERE societe_id = ?
    ORDER BY date_melange DESC, id DESC
    LIMIT 1');
$stmt->execute([$societeId]);
$dernierMelange = $stmt->fetch();

include __DIR__ . '/includes/header.php';
?>

<style>
    .erp-stat-card {
        background: #ffffff;
        border: none;
        border-radius: 14px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.03);
        transition: all 0.25s ease;
        border-left: 4px solid transparent;
    }
    .erp-stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.06);
    }
    .erp-stat-card.blue { border-left-color: #3b82f6; }
    .erp-stat-card.green { border-left-color: #10b981; }
    .erp-stat-card.orange { border-left-color: #f59e0b; }
    .erp-stat-card.purple { border-left-color: #8b5cf6; }
    .erp-stat-icon {
        width: 52px;
        height: 52px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
    }
    .erp-stat-card.blue .erp-stat-icon { background-color: #eff6ff; color: #3b82f6; }
    .erp-stat-card.green .erp-stat-icon { background-color: #ecfdf5; color: #10b981; }
    .erp-stat-card.orange .erp-stat-icon { background-color: #fffbeb; color: #f59e0b; }
    .erp-stat-card.purple .erp-stat-icon { background-color: #f5f3ff; color: #8b5cf6; }
    .erp-card {
        background: #ffffff;
        border: none;
        border-radius: 14px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.03);
    }
    .erp-card-header {
        background: transparent;
        border-bottom: 1px solid #f1f5f9;
        padding: 1.25rem 1.5rem;
    }
</style>

<h1 class="page-title"><?= e(_t('Dashboard Stationnaire')) ?></h1>

<div class="container-fluid px-4 py-4">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <p class="text-muted mb-0">Bienvenue <?= e($user['nom'] ?? '') ?>. Centralisez ici le suivi irrigation et les mélanges préparés sur la station.</p>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-md-12">
            <div class="card erp-card border-0">
                <div class="erp-card-header">
                    <h5 class="mb-0 fw-bold text-dark"><i class="bi bi-file-earmark-bar-graph text-warning me-2"></i>Rapports & exports</h5>
                </div>
                <div class="card-body p-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <p class="text-secondary mb-0">Accédez aux exports Excel, PDF et aux impressions pour l’irrigation et le mélange.</p>
                    <a href="<?= e(BASE_URL) ?>/rapports_stationnaire.php" class="btn btn-warning text-white">
                        <i class="bi bi-arrow-right-circle me-1"></i> Ouvrir les rapports
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
