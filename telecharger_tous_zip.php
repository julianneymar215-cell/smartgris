<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/stationnaire_helper.php';
requireRole(['rh', 'admin']);

$pdo = getPDO();
ensureStationnaireSchema($pdo);
$societeId = societeIdOrFail();

// Fetch all employees
$stmt = $pdo->prepare('SELECT e.*, s.nom AS societe_nom, s.adresse AS societe_adresse, s.telephone AS societe_tel, s.cnss_affiliation AS societe_cnss
    FROM employes e
    INNER JOIN societes s ON s.id = e.societe_id
    WHERE e.societe_id = ?
    ORDER BY e.created_at DESC');
$stmt->execute([$societeId]);
$employes = $stmt->fetchAll();

if (empty($employes)) {
    setFlash('danger', _t('Aucun employé trouvé.'));
    redirect(BASE_URL . '/employes_enregistres.php');
}

// Load CSS content to embed for styling
$cssContent = '';
if (file_exists(__DIR__ . '/assets/css/style.css')) {
    $cssContent = file_get_contents(__DIR__ . '/assets/css/style.css');
}

// Create ZIP archive
$zip = new ZipArchive();
$tempFile = tempnam(sys_get_temp_dir(), 'zip');

if ($zip->open($tempFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    die("Impossible de créer le fichier ZIP temporaire.");
}

foreach ($employes as $emp) {
    $empId = (int) $emp['id'];
    $contrat = getEmployeContract($pdo, $societeId, $empId);
    
    // Photo URLs: use absolute URL so it loads correctly when opened locally
    $photoUrl = '';
    if (!empty($emp['photo'])) {
        $photoUrl = BASE_URL . '/' . UPLOAD_URL . $emp['photo'];
    }
    
    $qrData = employeQrData((int) $emp['societe_id'], $emp['matricule']);
    $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=120x120&data=' . urlencode($qrData);

    $nomComplet = trim(($emp['nom'] ?? '') . ' ' . ($emp['prenom'] ?? ''));
    $dateNaissance = !empty($emp['date_naissance']) ? date('d/m/Y', strtotime((string) $emp['date_naissance'])) : '...................';
    $dateDebut = ($contrat && !empty($contrat['date_debut'])) ? date('d/m/Y', strtotime((string) $contrat['date_debut'])) : '...................';
    $dateFin = ($contrat && !empty($contrat['date_fin'])) ? date('d/m/Y', strtotime((string) $contrat['date_fin'])) : '...................';
    $matricule = (string) ($emp['matricule'] ?? '...................');
    $cin = (string) ($emp['cin'] ?? '...................');
    $cnss = trim((string) ($emp['cnss'] ?? ''));
    $cnssLabel = ($cnss !== '') ? $cnss : '...................';
    $societeNom = (string) ($emp['societe_nom'] ?? '...................');
    $societeCnss = trim((string) ($emp['societe_cnss'] ?? ''));
    $societeCnssLabel = ($societeCnss !== '') ? $societeCnss : '...................';

    // Build the standalone HTML dossier for this employee
    $html = '<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Dossier - ' . htmlspecialchars($nomComplet) . '</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        ' . $cssContent . '
        body {
            background-color: #f1f5f9;
            color: #1e293b;
            font-family: "Plus Jakarta Sans", sans-serif;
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
        .badge-page-container {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-height: 250mm;
        }
        .contract-section {
            font-family: "Cairo", "Tahoma", sans-serif;
            direction: rtl;
            text-align: right;
        }
        .contract-title {
            text-align: center;
            font-size: 20px;
            font-weight: 700;
            margin: 30px 0;
            color: #0f766e;
            text-decoration: underline;
        }
        .party-box {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 15px 20px;
            margin-bottom: 20px;
            line-height: 1.8;
        }
        .party-title {
            font-weight: 700;
            color: #0f766e;
            margin-left: 5px;
        }
        .clause-item {
            margin-bottom: 15px;
            padding-right: 15px;
            line-height: 1.8;
            text-align: justify;
        }
        .signatures-table {
            width: 100%;
            margin-top: 50px;
        }
        .signatures-table td {
            width: 50%;
            text-align: center;
            padding-top: 10px;
        }
        .signature-title {
            font-weight: 700;
            color: #0f766e;
            margin-bottom: 70px;
        }
        .signature-line {
            border-top: 1px dashed #cbd5e1;
            width: 60%;
            margin: 0 auto;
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
                page-break-after: always;
                break-after: page;
            }
            .dossier-page:last-child {
                page-break-after: avoid;
                break-after: avoid;
            }
        }
    </style>
</head>
<body>

<div class="pdf-toolbar no-print d-flex justify-content-between align-items-center">
    <div>
        <h4 class="mb-0 fw-bold text-dark"><i class="bi bi-folder2-open text-primary me-2"></i>Dossier de ' . htmlspecialchars($nomComplet) . '</h4>
    </div>
    <div>
        <button onclick="window.print()" class="btn btn-danger px-4 fw-bold">
            <i class="bi bi-printer me-2"></i>Télécharger / Imprimer le Dossier
        </button>
    </div>
</div>

<div class="dossier-page">
    <div class="badge-page-container">
        <h4 class="text-muted mb-4 text-center no-print">PAGE 1: BADGE EMPLOYÉ</h4>
        <div class="badge-container" style="box-shadow: none; border: 1px solid #e2e8f0;">
            <div class="employee-badge">
                <div class="badge-header">' . htmlspecialchars($emp['societe_nom']) . '</div>
                <div class="badge-body">
                    <div class="badge-photo">
                        ' . ($photoUrl ? '<img src="' . htmlspecialchars($photoUrl) . '" alt="Photo">' : '<div class="badge-photo-placeholder"><i class="bi bi-person"></i></div>') . '
                    </div>
                    <div class="badge-info">
                        <h2>' . htmlspecialchars($emp['nom'] . ' ' . $emp['prenom']) . '</h2>
                        <p class="badge-matricule">' . htmlspecialchars($emp['matricule']) . '</p>
                        ' . ((!empty($emp['numero_badge']) && $emp['numero_badge'] !== $emp['matricule']) ? '<p class="badge-poste"><small>Badge : ' . htmlspecialchars($emp['numero_badge']) . '</small></p>' : '') . '
                        <p class="badge-poste">' . htmlspecialchars($emp['poste']) . '</p>
                    </div>
                    <div class="badge-qr">
                        <img src="' . htmlspecialchars($qrUrl) . '" alt="QR Code">
                        <small>Scanner pour vérifier</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="dossier-page">
    <h4 class="text-muted mb-4 text-center no-print">PAGE 2: FICHE DE TRAVAIL</h4>
    <div class="pdf-document" style="box-shadow: none; border: none; width: 100%; padding: 0; margin: 0;">
        <div class="pdf-title-section" style="display: flex; justify-content: space-between; align-items: center; border-bottom: 3px solid #4f46e5; padding-bottom: 0.5rem; margin-bottom: 1.5rem;">
            <h2 style="font-size: 1.5rem; font-weight: 700; color: #4f46e5; margin: 0;">FICHE EMPLOYÉ</h2>
            <span style="font-size: 0.95rem; color: #64748b; font-weight: 600;">' . date('d/m/Y') . '</span>
        </div>

        <div class="cin-placeholder" style="height: 8cm; margin-bottom: 2rem;"></div>

        <div class="pdf-content">
            <table class="pdf-table">
                <tr><th>Matricule</th><td>' . htmlspecialchars($emp['matricule']) . '</td></tr>
                <tr><th>Nom</th><td>' . htmlspecialchars($emp['nom']) . '</td></tr>
                <tr><th>Prénom</th><td>' . htmlspecialchars($emp['prenom']) . '</td></tr>
                <tr><th>CIN</th><td>' . htmlspecialchars($emp['cin']) . '</td></tr>
                <tr><th>CNSS</th><td>' . htmlspecialchars($emp['cnss'] ?: '-') . '</td></tr>
                <tr><th>Téléphone</th><td>' . htmlspecialchars($emp['telephone']) . '</td></tr>
                <tr><th>Adresse</th><td>' . htmlspecialchars($emp['adresse']) . '</td></tr>
                <tr><th>Situation familiale</th><td>' . htmlspecialchars($emp['situation_familiale'] ?: '-') . '</td></tr>
                <tr><th>Nombre d\'enfants</th><td>' . (int)($emp['nombre_enfants'] ?? 0) . '</td></tr>
                <tr><th>Mode de paiement</th><td>' . htmlspecialchars(ucfirst($emp['mode_paiement'] ?? '-')) . '</td></tr>
                <tr><th>Niveau scolaire</th><td>' . htmlspecialchars($emp['niveau_scolaire'] ?: '-') . '</td></tr>
                <tr><th>Date naissance</th><td>' . ($emp['date_naissance'] ? date('d/m/Y', strtotime($emp['date_naissance'])) : '-') . '</td></tr>
                <tr><th>Date embauche</th><td>' . ($emp['date_embauche'] ? date('d/m/Y', strtotime($emp['date_embauche'])) : '-') . '</td></tr>
                <tr><th>Poste</th><td>' . htmlspecialchars($emp['poste']) . '</td></tr>
                <tr><th>Salaire</th><td>' . number_format((float)$emp['salaire'], 2, ',', ' ') . ' DH</td></tr>
                <tr><th>Date de sortie</th><td>.............................................</td></tr>
            </table>
        </div>
    </div>
</div>

<div class="dossier-page" style="page-break-after: avoid; break-after: avoid;">
    <h4 class="text-muted mb-4 text-center no-print">PAGE 3: CONTRAT DE TRAVAIL</h4>
    <div class="contract-section">
        <div class="contract-title">عقد عمل موسمي في القطاع الفلاحي</div>
        <div class="contract-body">
            <p class="mb-4">طبقا للفصل 723 من قانون الالتزامات والعقود والفصول 15 / 16 / 17 / 20 / 24 من قانون 65/99 تم إبرام هذا العقد بين:</p>
            <div class="party-box font-semibold">
                <span class="party-title">الطرف الأول:</span> شركة <strong>' . htmlspecialchars($societeNom) . '</strong>، رقم انخراطها في صندوق الضمان الاجتماعي: <strong>' . htmlspecialchars($societeCnssLabel) . '</strong>.
            </div>
            <div class="party-box">
                <span class="party-title">الطرف الثاني السيد:</span> <strong>' . htmlspecialchars($nomComplet) . '</strong>، 
                تاريخ الازدياد: <strong>' . htmlspecialchars($dateNaissance) . '</strong>، 
                بطاقته الوطنية: <strong>' . htmlspecialchars($cin) . '</strong>، 
                انخراطه بصندوق الضمان الاجتماعي: <strong>' . htmlspecialchars($cnssLabel) . '</strong>، 
                الرقم الترتيبي بالضيعة: <strong>' . htmlspecialchars($matricule) . '</strong>.
            </div>
            <p class="mb-3">تم التعاقد بين الطرفين على ما يلي:</p>
            <div class="clause-item">
                <strong>مدة العقد:</strong> تبتدئ من <strong>' . htmlspecialchars($dateDebut) . '</strong> إلى <strong>' . htmlspecialchars($dateFin) . '</strong> وينتهي بانتهاء الموسم الفلاحي أو الشغل الموكل للعامل أو ارتكاب خطأ جسيم وفي حالة القوة القاهرة ويمكن للطرفين إنهاء عقد العمل دون أخطار ولا تعويض.
            </div>
            <div class="clause-item">• ابتداء من التحاق الطرف الثاني بعمله تحدد فترة اختبار في 15 يوما.</div>
            <div class="clause-item">• يلتزم الطرف الثاني باحترام ضوابط العمل شروط الصحة والسلامة المهنية وتوقيت العمل وتنفيذ أوامر مرؤوسيه في إطار العمل والحفاظ على ممتلكات الشركة من الأدوات التي في عهدته.</div>
            <div class="clause-item">• الأجر محدد مع مراعاة الأحكام القانونية المتعلقة بالحد الأدنى للأجر بعد خصم الاقتطاعات المحددة طبقا للقوانين الجاري بها العمل.</div>
            <div class="clause-item">• نظام ثمن الساعات هو المعمول به و استثناءا يمكن للمشغل في حالة الخوف على المنتج أو في وقت الذروة أن يطلب من الأجير العمل لساعات إضافية أو أيام العطل بما في ذلك العطلة الأسبوعية.</div>
            <div class="clause-item">• يحق للأجير الاستفادة من العطلة السنوية المدفوعة الأجر وفقا قانون الشغل.</div>
            <div class="clause-item">• لا يمكن للطرف الثاني أن يدعي أن هذا العقد يمكن أن يتحول بشكل ضمني إلى عقد غير محدد المدة.</div>
            <div class="clause-item">• يشهد الطرف الثاني أنه اطلع على محتوى هذا العقد ووافق عليه عن حسن نية دون إكراه أو غبن أو تدليس أو غلط قبل المصادقة عليه.</div>
        </div>
        <table class="signatures-table">
            <tr>
                <td>
                    <div class="signature-title">الإدارة: الموارد البشرية</div>
                    <div class="signature-line"></div>
                </td>
                <td>
                    <div class="signature-title">الأجير</div>
                    <div class="signature-line"></div>
                </td>
            </tr>
        </table>
    </div>
</div>

</body>
</html>';

    // Normalize filename for the ZIP
    $safeName = preg_replace('/[^A-Za-z0-9_\-]/', '_', $emp['nom'] . '_' . $emp['prenom']);
    $filename = 'dossier_' . $safeName . '_' . $emp['matricule'] . '.html';
    
    // Add file to ZIP inside a subdirectory for clean organization
    $zip->addFromString('dossiers/' . $filename, $html);
}

$zip->close();

// Send ZIP to browser
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="dossiers_employes_' . date('Ymd_His') . '.zip"');
header('Content-Length: ' . filesize($tempFile));
readfile($tempFile);

// Clean up
unlink($tempFile);
exit;
