<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/stationnaire_helper.php';

requireRole(['stationnaire', 'admin']);

$pdo = getPDO();
ensureStationnaireSchema($pdo);
$societeId = societeIdOrFail();
$module = stationnaireResolveModule(get('module'), 'irrigation');
[$dateDebut, $dateFin] = stationnaireResolveDateRange(get('date_debut'), get('date_fin'));

$relativePath = generateStationnaireReportPdf($pdo, $societeId, $module, $dateDebut, $dateFin);
if ($relativePath && is_file(stationnaireUploadRelativeToAbsolute($relativePath))) {
    recordAction($pdo, 'stationnaire_' . $module, 'export_pdf', sprintf('Export PDF du %s au %s.', $dateDebut, $dateFin));
    redirect(stationnaireUploadRelativeToUrl($relativePath));
}

setFlash('danger', 'Impossible de générer le PDF pour le moment.');
redirect(BASE_URL . ($module === 'melange' ? '/suivi_melanges.php' : '/suivi_irrigation.php') . '?date_debut=' . urlencode($dateDebut) . '&date_fin=' . urlencode($dateFin));
