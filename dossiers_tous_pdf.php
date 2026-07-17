<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/stationnaire_helper.php';
requireRole(['rh', 'admin']);

$pdo = getPDO();
ensureStationnaireSchema($pdo);
$societeId = societeIdOrFail();

// Fetch all employees for this society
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

startSession();
$lang = $_SESSION['lang'] ?? 'fr';
$dir = $lang === 'ar' ? 'rtl' : 'ltr';
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>" dir="<?= $dir ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dossiers Complets - Tous les employés</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="<?= e(BASE_URL) ?>/assets/css/style.css" rel="stylesheet">
    <style>
        body {
            background-color: #f1f5f9;
            color: #1e293b;
            font-family: 'Plus Jakarta Sans', sans-serif;
            scroll-behavior: smooth;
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
        .employee-index-card {
            max-width: 1000px;
            margin: 20px auto;
            background-color: #ffffff;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 12px rgba(0,0,0,0.03);
            padding: 24px;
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
        
        /* Page 1: Badge Specific Styles */
        .badge-page-container {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-height: 250mm;
        }

        /* Page 3: Contract Specific Styles */
        .contract-section {
            font-family: 'Cairo', 'Tahoma', sans-serif;
            direction: rtl;
            text-align: right;
        }
        .contract-header {
            border-bottom: 2px solid #0f766e;
            padding-bottom: 20px;
            margin-bottom: 30px;
        }
        .contract-header h1 {
            font-size: 24px;
            color: #0f766e;
            font-weight: 700;
            margin: 0;
        }
        .contract-header p {
            margin: 5px 0 0;
            color: #475569;
            font-size: 13px;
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

        /* Single printing styles */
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
            
            /* If printing a single employee only, hide all pages that are not of that employee */
            body.printing-single .dossier-page:not(.print-target) {
                display: none !important;
            }
        }
    </style>
</head>
<body>

<!-- Header controls -->
<div class="pdf-toolbar no-print d-flex justify-content-between align-items-center">
    <div>
        <h4 class="mb-0 fw-bold text-dark"><i class="bi bi-folder2-open text-primary me-2"></i><?= e(_t('Dossiers des employés')) ?> (<?= count($employes) ?>)</h4>
    </div>
    <div>
        <button onclick="window.print()" class="btn btn-danger px-4 fw-bold">
            <i class="bi bi-printer me-2"></i>Télécharger / Imprimer TOUS les dossiers
        </button>
        <a href="<?= e(BASE_URL) ?>/employes_enregistres.php" class="btn btn-secondary ms-2"><?= e(_t('Retour')) ?></a>
    </div>
</div>

<!-- Index Table (Visible on screen, hidden on print) -->
<div class="employee-index-card no-print mt-4">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <h5 class="fw-bold mb-0 text-secondary"><i class="bi bi-person-lines-fill me-2"></i>Sélectionner un employé pour imprimer ou visualiser</h5>
        <div style="max-width: 300px; width: 100%;">
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                <input type="text" id="dossierMatriculeSearch" class="form-control" placeholder="Rechercher par matricule...">
            </div>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="dossiersTable">
            <thead class="table-light">
                <tr>
                    <th>Matricule</th>
                    <th>Nom Complet</th>
                    <th>Poste</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($employes as $emp): 
                    $empName = trim(($emp['nom'] ?? '') . ' ' . ($emp['prenom'] ?? ''));
                ?>
                    <tr>
                        <td><span class="badge bg-light text-dark border"><?= e($emp['matricule']) ?></span></td>
                        <td class="fw-bold text-primary"><?= e($empName) ?></td>
                        <td class="text-secondary"><?= e($emp['poste'] ?: '-') ?></td>
                        <td class="text-end">
                            <div class="btn-group">
                                <button onclick="scrollToEmployee('emp-sec-<?= (int)$emp['id'] ?>')" class="btn btn-sm btn-outline-primary fw-semibold">
                                    <i class="bi bi-eye me-1"></i> Visualiser
                                </button>
                                <button onclick="printSingleEmployee(<?= (int)$emp['id'] ?>)" class="btn btn-sm btn-success fw-semibold">
                                    <i class="bi bi-printer me-1"></i> Imprimer ce dossier
                                </button>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<hr class="no-print my-5">

<!-- Dossier Renderings -->
<?php 
$totalCount = count($employes);
$idx = 0;
foreach ($employes as $emp):
    $idx++;
    $empId = (int) $emp['id'];
    $contrat = getEmployeContract($pdo, $societeId, $empId);
    $photoUrl = !empty($emp['photo']) ? UPLOAD_URL . $emp['photo'] : '';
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
    
    // Page break behavior: only suppress page break after the very last page of the very last employee
    $isLastEmployee = ($idx === $totalCount);
?>

    <!-- Wrapper Anchor for navigation -->
    <div class="employee-dossier-wrapper" data-matricule="<?= e(strtolower($emp['matricule'])) ?>">
        <div id="emp-sec-<?= $empId ?>" class="no-print text-center mt-5 mb-2 pt-4 border-top">
            <span class="badge bg-secondary px-3 py-2 fs-6">Dossier de : <?= e($nomComplet) ?> (<?= $idx ?> / <?= $totalCount ?>)</span>
        </div>

    <!-- PAGE 1: BADGE -->
    <div class="dossier-page emp-dossier-pages-<?= $empId ?>">
        <div class="badge-page-container">
            <h4 class="text-muted mb-4 text-center no-print">PAGE 1: BADGE EMPLOYÉ</h4>
            <div class="badge-container" style="box-shadow: none; border: 1px solid #e2e8f0;">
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
                                <p class="badge-poste"><small>Badge : <?= e($emp['numero_badge']) ?></small></p>
                            <?php endif; ?>
                            <p class="badge-poste"><?= e($emp['poste']) ?></p>
                        </div>
                        <div class="badge-qr">
                            <img src="<?= e($qrUrl) ?>" alt="QR Code">
                            <small><?= e(_t('Scanner pour vérifier')) ?></small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- PAGE 2: FICHE DE TRAVAIL -->
    <div class="dossier-page emp-dossier-pages-<?= $empId ?>">
        <h4 class="text-muted mb-4 text-center no-print">PAGE 2: FICHE DE TRAVAIL</h4>
        <div class="pdf-document" style="box-shadow: none; border: none; width: 100%; padding: 0; margin: 0;">
            <div class="pdf-title-section" style="display: flex; justify-content: space-between; align-items: center; border-bottom: 3px solid #4f46e5; padding-bottom: 0.5rem; margin-bottom: 1.5rem;">
                <h2 style="font-size: 1.5rem; font-weight: 700; color: #4f46e5; margin: 0;">FICHE EMPLOYÉ</h2>
                <span style="font-size: 0.95rem; color: #64748b; font-weight: 600;"><?= e(date('d/m/Y')) ?></span>
            </div>

            <div class="cin-placeholder" style="height: 8cm; margin-bottom: 2rem;">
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
                    <tr><th>Situation familiale</th><td><?= e($emp['situation_familiale'] ?: '-') ?></td></tr>
                    <tr><th>Nombre d'enfants</th><td><?= (int) ($emp['nombre_enfants'] ?? 0) ?></td></tr>
                    <tr><th>Mode de paiement</th><td><?= e(ucfirst($emp['mode_paiement'] ?? '-')) ?></td></tr>
                    <tr><th>Niveau scolaire</th><td><?= e($emp['niveau_scolaire'] ?: '-') ?></td></tr>
                    <tr><th><?= e(_t('Date naissance')) ?></th><td><?= $emp['date_naissance'] ? e(date('d/m/Y', strtotime($emp['date_naissance']))) : '-' ?></td></tr>
                    <tr><th><?= e(_t('Date embauche')) ?></th><td><?= $emp['date_embauche'] ? e(date('d/m/Y', strtotime($emp['date_embauche']))) : '-' ?></td></tr>
                    <tr><th><?= e(_t('Poste')) ?></th><td><?= e($emp['poste']) ?></td></tr>
                    <?php if (strtolower($emp['mode_paiement'] ?? '') === 'mensuel'): ?>
                        <tr><th>Salaire (mensuel)</th><td><?= number_format((float) $emp['salaire'], 2, ',', ' ') ?> DH/mois</td></tr>
                    <?php elseif (strtolower($emp['mode_paiement'] ?? '') === 'quinzainier'): ?>
                        <tr><th>Salaire (quinzainier)</th><td><?= number_format((float) $emp['salaire_horaire'], 2, ',', ' ') ?> DH/h</td></tr>
                    <?php else: ?>
                        <tr><th><?= e(_t('Salaire')) ?></th><td><?= number_format((float) $emp['salaire'], 2, ',', ' ') ?> DH</td></tr>
                    <?php endif; ?>
                    <tr><th>Date de sortie</th><td>.............................................</td></tr>
                </table>
            </div>
        </div>
    </div>

    <!-- PAGE 3: CONTRAT -->
    <div class="dossier-page emp-dossier-pages-<?= $empId ?>" style="<?= $isLastEmployee ? 'page-break-after: avoid; break-after: avoid;' : '' ?>">
        <h4 class="text-muted mb-4 text-center no-print">PAGE 3: CONTRAT DE TRAVAIL</h4>
        <div class="contract-section">
            <div class="contract-title">عقد عمل موسمي في القطاع الفلاحي</div>

            <div class="contract-body">
                <p class="mb-4">طبقا للفصل 723 من قانون الالتزامات والعقود والفصول 15 / 16 / 17 / 20 / 24 من قانون 65/99 تم إبرام هذا العقد بين:</p>
                
                <div class="party-box">
                    <span class="party-title">الطرف الأول:</span> شركة <strong><?= e($societeNom) ?></strong>، رقم انخراطها في صندوق الضمان الاجتماعي: <strong><?= e($societeCnssLabel) ?></strong>.
                </div>

                <div class="party-box">
                    <span class="party-title">الطرف الثاني السيد:</span> <strong><?= e($nomComplet) ?></strong>، 
                    تاريخ الازدياد: <strong><?= e($dateNaissance) ?></strong>، 
                    بطاقته الوطنية: <strong><?= e($cin) ?></strong>، 
                    انخراطه بصندوق الضمان الاجتماعي: <strong><?= e($cnssLabel) ?></strong>، 
                    الرقم الترتيبي بالضيعة: <strong><?= e($matricule) ?></strong>.
                </div>

                <p class="mb-3">تم التعاقد بين الطرفين على ما يلي:</p>

                <div class="clause-item">
                    <strong>مدة العقد:</strong> تبتدئ من <strong><?= e($dateDebut) ?></strong> إلى <strong><?= e($dateFin) ?></strong> وينتهي بانتهاء الموسم الفلاحي أو الشغل الموكل للعامل أو ارتكاب خطأ جسيم وفي حالة القوة القاهرة ويمكن للطرفين إنهاء عقد العمل دون أخطار ولا تعويض.
                </div>

                <div class="clause-item">
                    • ابتداء من التحاق الطرف الثاني بعمله تحدد فترة اختبار في 15 يوما.
                </div>

                <div class="clause-item">
                    • يلتزم الطرف الثاني باحترام ضوابط العمل شروط الصحة والسلامة المهنية وتوقيت العمل وتنفيذ أوامر مرؤوسيه في إطار العمل والحفاظ على ممتلكات الشركة من الأدوات التي في عهدته.
                </div>

                <div class="clause-item">
                    • الأجر محدد مع مراعاة الأحكام القانونية المتعلقة بالحد الأدنى للأجر بعد خصم الاقتطاعات المحددة طبقا للقوانين الجاري بها العمل.
                </div>

                <div class="clause-item">
                    • نظام ثمن الساعات هو المعمول به و استثناءا يمكن للمشغل في حالة الخوف على المنتج أو في وقت الذروة أن يطلب من الأجير العمل لساعات إضافية أو أيام العطل بما في ذلك العطلة الأسبوعية.
                </div>

                <div class="clause-item">
                    • يحق للأجير الاستفادة من العطلة السنوية المدفوعة الأجر وفقا قانون الشغل.
                </div>

                <div class="clause-item">
                    • لا يمكن للطرف الثاني أن يدعي أن هذا العقد يمكن أن يتحول بشكل ضمني إلى عقد غير محدد المدة.
                </div>

                <div class="clause-item">
                    • يشهد الطرف الثاني أنه اطلع على محتوى هذا العقد ووافق عليه عن حسن نية دون إكراه أو غبن أو تدليس أو غلط قبل المصادقة عليه.
                </div>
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
    </div>
<?php endforeach; ?>

<script>
function scrollToEmployee(id) {
    const el = document.getElementById(id);
    if (el) {
        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

function printSingleEmployee(empId) {
    // Remove print-target class from all pages
    document.querySelectorAll('.dossier-page').forEach(page => {
        page.classList.remove('print-target');
    });
    
    // Add print-target class to the pages of this employee only
    document.querySelectorAll('.emp-dossier-pages-' + empId).forEach(page => {
        page.classList.add('print-target');
    });
    
    // Add single printing class to body
    document.body.classList.add('printing-single');
    
    // Trigger print
    window.print();
    
    // Clean up classes after print dialog opens
    setTimeout(() => {
        document.body.classList.remove('printing-single');
        document.querySelectorAll('.dossier-page').forEach(page => {
            page.classList.remove('print-target');
        });
    }, 1000);
}

document.getElementById('dossierMatriculeSearch')?.addEventListener('keyup', function() {
    const filter = this.value.toLowerCase().trim();
    
    // Filter index table rows
    const rows = document.querySelectorAll('#dossiersTable tbody tr');
    rows.forEach(row => {
        const matriculeCell = row.cells[0];
        if (matriculeCell) {
            const text = matriculeCell.textContent || matriculeCell.innerText;
            if (text.toLowerCase().includes(filter)) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        }
    });
    
    // Filter employee dossier wrapper sections
    const wrappers = document.querySelectorAll('.employee-dossier-wrapper');
    wrappers.forEach(wrapper => {
        const matricule = wrapper.getAttribute('data-matricule') || '';
        if (matricule.includes(filter)) {
            wrapper.style.display = '';
        } else {
            wrapper.style.display = 'none';
        }
    });
});
</script>

</body>
</html>
