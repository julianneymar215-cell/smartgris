<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/stationnaire_helper.php';
requireRole(['rh', 'admin']);

$pdo = getPDO();
ensureStationnaireSchema($pdo);
$societeId = societeIdOrFail();
$id = (int) get('id');

// Fetch employee details
$stmt = $pdo->prepare('SELECT e.*, s.nom AS societe_nom, s.adresse AS societe_adresse, s.telephone AS societe_tel, s.cnss_affiliation AS societe_cnss
    FROM employes e
    INNER JOIN societes s ON s.id = e.societe_id
    WHERE e.id = ? AND e.societe_id = ?');
$stmt->execute([$id, $societeId]);
$emp = $stmt->fetch();

if (!$emp) {
    setFlash('danger', _t('Employé introuvable.'));
    redirect(BASE_URL . '/employes.php');
}

// Fetch contract details
$contrat = getEmployeContract($pdo, $societeId, $id);

$photoUrl = !empty($emp['photo']) ? UPLOAD_URL . $emp['photo'] : '';
$qrData = employeQrData((int) $emp['societe_id'], $emp['matricule']);
$qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=120x120&data=' . urlencode($qrData);

// Contract variables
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

startSession();
if (isset($_GET['lang']) && in_array($_GET['lang'], ['fr', 'ar'], true)) {
    $_SESSION['lang'] = $_GET['lang'];
    setcookie('lang', $_GET['lang'], time() + 30 * 86400, BASE_URL, '', false, true);
}
$lang = $_SESSION['lang'] ?? 'fr';
$dir = $lang === 'ar' ? 'rtl' : 'ltr';
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>" dir="<?= $dir ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dossier Complet - <?= e($emp['matricule']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="<?= e(BASE_URL) ?>/assets/css/style.css" rel="stylesheet">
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
        <h4 class="mb-0 fw-bold text-dark"><i class="bi bi-folder2-open text-primary me-2"></i><?= e(_t('Dossier de l\'employé')) ?></h4>
    </div>
    <div>
        <button data-bs-toggle="modal" data-bs-target="#langModal" class="btn btn-danger px-4 fw-bold">
            <i class="bi bi-printer me-2"></i><?= e(_t('Télécharger / Imprimer Dossier')) ?>
        </button>
        <a href="javascript:window.close();" class="btn btn-secondary ms-2"><?= e(_t('Fermer')) ?></a>
    </div>
</div>

<!-- PAGE 1: BADGE -->
<div class="dossier-page">
    <div class="badge-page-container">
        <h4 class="text-muted mb-4 text-center no-print">PAGE 1: BADGE EMPLOYÉ</h4>
        <div class="badge-container" style="box-shadow: none; border: 1px solid #e2e8f0;">
            <div class="employee-badge">
                <div class="badge-header"><?= e($emp['societe_nom']) ?></div>
                <div class="badge-body">
                    <div class="badge-photo">
                        <?php if ($photoUrl): ?>
                            <img src="<?= e($photoUrl) ?>" alt=_t('Photo')>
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
<div class="dossier-page">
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
<div class="dossier-page">
    <h4 class="text-muted mb-4 text-center no-print">PAGE 3: CONTRAT DE TRAVAIL</h4>
    <?php if ($lang === 'fr'): ?>
    <div class="contract-section" style="direction: ltr; text-align: left; font-family: 'Plus Jakarta Sans', sans-serif;">
        <div class="contract-title" style="text-align: center; font-family: 'Plus Jakarta Sans', sans-serif;">CONTRAT DE TRAVAIL SAISONNIER DANS LE SECTEUR AGRICOLE</div>

        <div class="contract-body">
            <p class="mb-4">Conformément à l'article 723 du Code des Obligations et des Contrats et aux articles 15 / 16 / 17 / 20 / 24 de la Loi 65/99, le présent contrat est établi entre :</p>
            
            <div class="party-box">
                <span class="party-title">Première partie :</span> La société <strong><?= e($societeNom) ?></strong>, n° d'affiliation à la CNSS : <strong><?= e($societeCnssLabel) ?></strong>.
            </div>

            <div class="party-box">
                <span class="party-title">Deuxième partie :</span> <strong><?= e($nomComplet) ?></strong>, 
                né le : <strong><?= e($dateNaissance) ?></strong>, 
                CIN : <strong><?= e($cin) ?></strong>, 
                n° CNSS : <strong><?= e($cnssLabel) ?></strong>, 
                matricule : <strong><?= e($matricule) ?></strong>.
            </div>

            <p class="mb-3">Il a été convenu entre les parties ce qui suit :</p>

            <div class="clause-item">
                <strong>Durée du contrat :</strong> du <strong><?= e($dateDebut) ?></strong> au <strong><?= e($dateFin) ?></strong>. Le contrat prend fin à l'issue de la saison agricole ou de la mission confiée au travailleur, en cas de faute grave ou de force majeure. Les deux parties peuvent mettre fin au contrat sans préavis ni indemnité.
            </div>

            <div class="clause-item">
                • À compter de l'arrivée du travailleur, une période d'essai de 15 jours est fixée.
            </div>

            <div class="clause-item">
                • Le travailleur s'engage à respecter les règles de travail, les conditions d'hygiène et de sécurité professionnelle, les horaires de travail, à exécuter les ordres de ses supérieurs dans le cadre du travail, et à préserver les biens de l'entreprise ainsi que les outils confiés à sa garde.
            </div>

            <div class="clause-item">
                • Le salaire est déterminé conformément aux dispositions légales relatives au salaire minimum, après déduction des retenues prévues par les lois en vigueur.
            </div>

            <div class="clause-item">
                • Le système de rémunération horaire est appliqué. Exceptionnellement, l'employeur peut, en cas de risque sur la production ou en période de pointe, demander au travailleur d'effectuer des heures supplémentaires ou de travailler les jours fériés, y compris le repos hebdomadaire.
            </div>

            <div class="clause-item">
                • Le travailleur a droit au congé annuel payé conformément au Code du Travail.
            </div>

            <div class="clause-item">
                • La deuxième partie ne peut prétendre que ce contrat puisse se transformer implicitement en contrat à durée indéterminée.
            </div>

            <div class="clause-item">
                • La deuxième partie atteste avoir pris connaissance du contenu de ce contrat et l'avoir accepté de bonne foi, sans contrainte, lésion, dol ou erreur avant sa signature.
            </div>
        </div>

        <table class="signatures-table">
            <tr>
                <td>
                    <div class="signature-title">L'Administration : Ressources Humaines</div>
                    <div class="signature-line"></div>
                </td>
                <td>
                    <div class="signature-title">Le Travailleur</div>
                    <div class="signature-line"></div>
                </td>
            </tr>
        </table>
    </div>
    <?php else: ?>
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
    <?php endif; ?>
</div>

<!-- Modal de Sélection de Langue -->
<div class="modal fade" id="langModal" tabindex="-1" aria-labelledby="langModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
            <div class="modal-header border-0 bg-light py-3 px-4">
                <h5 class="modal-title fw-bold text-teal" id="langModalLabel">
                    <span class="text-secondary fs-6 d-block mb-1"><?= e(_t('Langue du dossier')) ?> / لغة الملف</span>
                    <?= e(_t('Sélectionner la langue')) ?> / اختر لغة
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <p class="text-muted mb-4">
                    <?= e(_t('Voulez-vous imprimer ou télécharger ce dossier en français ou en arabe ?')) ?><br>
                    هل تريد طباعة أو تحميل هذا الملف باللغة الفرنسية أم العربية؟
                </p>
                <div class="d-flex flex-column gap-3">
                    <button onclick="printDossier('fr')" class="btn btn-teal-gradient py-3 fw-bold text-white shadow-sm border-0" style="border-radius: 12px; transition: all 0.3s ease;">
                        Français
                    </button>
                    <button onclick="printDossier('ar')" class="btn btn-emerald-gradient py-3 fw-bold text-white shadow-sm border-0" style="border-radius: 12px; transition: all 0.3s ease; font-family: 'Cairo', sans-serif;">
                        العربية
                    </button>
                </div>
            </div>
            <div class="modal-footer border-0 bg-light py-3 px-4 justify-content-center">
                <button type="button" class="btn btn-link text-decoration-none text-muted" data-bs-dismiss="modal">
                    <?= e(_t('Annuler')) ?> / إلغاء
                </button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function printDossier(lang) {
    const modalElement = document.getElementById('langModal');
    const modal = bootstrap.Modal.getInstance(modalElement) || new bootstrap.Modal(modalElement);
    modal.hide();

    const url = new URL(window.location.href);
    url.searchParams.set('lang', lang);
    url.searchParams.set('print', '1');
    
    window.location.href = url.toString();
}

window.addEventListener('DOMContentLoaded', (event) => {
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('print') === '1') {
        setTimeout(() => {
            window.print();
            const url = new URL(window.location.href);
            url.searchParams.delete('print');
            window.history.replaceState({}, '', url.toString());
        }, 300);
    } else {
        // Auto-show language modal on page load
        const modalElement = document.getElementById('langModal');
        const modal = new bootstrap.Modal(modalElement);
        modal.show();
    }
});
</script>

<style>
    .text-teal {
        color: #0f766e !important;
    }
    .btn-teal-gradient {
        background: linear-gradient(135deg, #0f766e 0%, #0d9488 100%);
        border: none;
    }
    .btn-teal-gradient:hover {
        background: linear-gradient(135deg, #0d9488 0%, #14b8a6 100%);
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(13, 148, 136, 0.3) !important;
    }
    .btn-emerald-gradient {
        background: linear-gradient(135deg, #047857 0%, #10b981 100%);
        border: none;
    }
    .btn-emerald-gradient:hover {
        background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3) !important;
    }
</style>
</body>
</html>
