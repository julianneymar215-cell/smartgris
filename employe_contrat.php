<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/stationnaire_helper.php';
requireRole(['rh', 'admin']);

$pdo = getPDO();
ensureStationnaireSchema($pdo);
$societeId = societeIdOrFail();
$id = (int) get('id');

$contrat = getEmployeContract($pdo, $societeId, $id);

if (!$contrat) {
    setFlash('danger', _t('Contrat introuvable.'));
    redirect(BASE_URL . (userRole() === 'rh' ? '/employes.php' : '/voir_rh.php'));
}

$nomComplet = trim(($contrat['nom'] ?? '') . ' ' . ($contrat['prenom'] ?? ''));
$dateNaissance = !empty($contrat['date_naissance']) ? date('d/m/Y', strtotime((string) $contrat['date_naissance'])) : '...................';
$dateDebut = !empty($contrat['date_debut']) ? date('d/m/Y', strtotime((string) $contrat['date_debut'])) : '...................';
$dateFin = !empty($contrat['date_fin']) ? date('d/m/Y', strtotime((string) $contrat['date_fin'])) : '...................';
$matricule = (string) ($contrat['matricule'] ?? '...................');
$cin = (string) ($contrat['cin'] ?? '...................');
$cnss = trim((string) ($contrat['cnss'] ?? ''));
$cnssLabel = ($cnss !== '') ? $cnss : '...................';
$societeNom = (string) ($contrat['societe_nom'] ?? '...................');
$societeCnss = trim((string) ($contrat['societe_cnss'] ?? ''));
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
    <title><?= e(_t('عقد عمل موسمي')) ?> - <?= e($nomComplet) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php if ($lang === 'ar'): ?>
        <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
        <style>
            body { font-family: 'Cairo', 'Tahoma', sans-serif; }
        </style>
    <?php else: ?>
        <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700&display=swap" rel="stylesheet">
        <style>
            body { font-family: 'Plus Jakarta Sans', sans-serif; }
        </style>
    <?php endif; ?>
    <style>
        body {
            background-color: #f8fafc;
            color: #1e293b;
        }
        .pdf-toolbar {
            background-color: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            padding: 15px 30px;
            position: sticky;
            top: 0;
            z-index: 100;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);
        }
        .pdf-document {
            background-color: #ffffff;
            width: 210mm;
            min-height: 297mm;
            margin: 30px auto;
            padding: 25mm 20mm;
            box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1);
            border-radius: 8px;
            position: relative;
        }
        .contract-title {
            text-align: center;
            font-size: 20px;
            font-weight: 700;
            color: #0f766e;
            border-bottom: 2px solid #0f766e;
            padding-bottom: 10px;
            margin-bottom: 40px;
        }
        .contract-body {
            font-size: 14px;
            line-height: 1.8;
        }
        .party-box {
            background-color: #f0fdfa;
            border: 1px solid #ccfbf1;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
        }
        .party-title {
            font-weight: 700;
            color: #0f766e;
            margin-left: 5px;
            margin-right: 5px;
        }
        .clause-item {
            margin-bottom: 15px;
            line-height: 1.8;
            text-align: justify;
        }
        html[dir="rtl"] .clause-item {
            padding-right: 15px;
        }
        html[dir="ltr"] .clause-item {
            padding-left: 15px;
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
        .pdf-footer {
            margin-top: 50px;
            text-align: center;
            font-size: 11px;
            color: #94a3b8;
            border-top: 1px solid #e2e8f0;
            padding-top: 15px;
        }
        @media print {
            body {
                background-color: #ffffff;
            }
            .no-print {
                display: none !important;
            }
            .pdf-document {
                margin: 0;
                padding: 0;
                box-shadow: none;
                border: none;
                width: 100%;
                min-height: auto;
            }
        }
        .text-teal {
            color: #0f766e !important;
        }
        .btn-teal-gradient {
            background: linear-gradient(135deg, #0f766e 0%, #0d9488 100%);
        }
        .btn-teal-gradient:hover {
            background: linear-gradient(135deg, #0d9488 0%, #14b8a6 100%);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(13, 148, 136, 0.3) !important;
        }
        .btn-emerald-gradient {
            background: linear-gradient(135deg, #047857 0%, #10b981 100%);
        }
        .btn-emerald-gradient:hover {
            background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3) !important;
        }
    </style>
</head>
<body>

<div class="pdf-toolbar no-print">
    <div class="container d-flex justify-content-between align-items-center">
        <div>
            <h5 class="mb-0 fw-bold"><?= e(_t('معاينة عقد العمل')) ?></h5>
            <small class="text-muted"><?= e(_t('مطبوع رسمي للطرفين')) ?></small>
        </div>
        <div class="d-flex gap-2">
            <button data-bs-toggle="modal" data-bs-target="#langModal" class="btn btn-primary px-4 fw-semibold">
                <i class="bi bi-printer me-1"></i> <?= e(_t('تحميل / طباعة العقد')) ?>
            </button>
            <a href="<?= e(BASE_URL) ?>/<?= userRole() === 'rh' ? 'employes.php' : 'voir_rh.php' ?>" class="btn btn-secondary px-4">
                <?= e(_t('رجوع')) ?>
            </a>
        </div>
    </div>
</div>

<div class="pdf-document">

    <div class="contract-title"><?= e(_t('عقد عمل موسمي في القطاع الفلاحي')) ?></div>

    <div class="contract-body">
        <p class="mb-4"><?= e(_t('طبقا للفصل 723 من قانون الالتزامات والعقود والفصول 15 / 16 / 17 / 20 / 24 من قانون 65/99 تم إبرام هذا العقد بين:')) ?></p>
        
        <div class="party-box">
            <span class="party-title"><?= e(_t('الطرف الأول:')) ?></span> <?= e(_t('شركة')) ?> <strong><?= e($societeNom) ?></strong>، <?= e(_t('رقم انخراطها في صندوق الضمان الاجتماعي:')) ?> <strong><?= e($societeCnssLabel) ?></strong>.
        </div>

        <div class="party-box">
            <span class="party-title"><?= e(_t('الطرف الثاني السيد:')) ?></span> <strong><?= e($nomComplet) ?></strong>، 
            <?= e(_t('تاريخ الازدياد:')) ?> <strong><?= e($dateNaissance) ?></strong>، 
            <?= e(_t('بطاقته الوطنية:')) ?> <strong><?= e($cin) ?></strong>، 
            <?= e(_t('انخراطه بصندوق الضمان الاجتماعي:')) ?> <strong><?= e($cnssLabel) ?></strong>، 
            <?= e(_t('الرقم الترتيبي بالضيعة:')) ?> <strong><?= e($matricule) ?></strong>.
        </div>

        <p class="mb-3"><?= e(_t('تم التعاقد بين الطرفين على ما يلي:')) ?></p>

        <div class="clause-item">
            <strong><?= e(_t('مدة العقد:')) ?></strong> <?= sprintf(e(_t('تبتدئ من %s إلى %s وينتهي بانتهاء الموسم الفلاحي أو الشغل الموكل للعامل أو ارتكاب خطأ جسيم وفي حالة القوة القاهرة ويمكن للطرفين إنهاء عقد العمل دون أخطار ولا تعويض.')), '<strong>' . e($dateDebut) . '</strong>', '<strong>' . e($dateFin) . '</strong>') ?>
        </div>

        <div class="clause-item">
            <?= e(_t('• ابتداء من التحاق الطرف الثاني بعمله تحدد فترة اختبار في 15 يوما.')) ?>
        </div>

        <div class="clause-item">
            <?= e(_t('• يلتزم الطرف الثاني باحترام ضوابط العمل شروط الصحة والسلامة المهنية وتوقيت العمل وتنفيذ أوامر مرؤوسيه في إطار العمل والحفاظ على ممتلكات الشركة من الأدوات التي في عهدته.')) ?>
        </div>

        <div class="clause-item">
            <?= e(_t('• الأجر محدد مع مراعاة الأحكام القانونية المتعلقة بالحد الأدنى للأجر بعد خصم الاقتطاعات المحددة طبقا للقوانين الجاري بها العمل.')) ?>
        </div>

        <div class="clause-item">
            <?= e(_t('• نظام ثمن الساعات هو المعمول به و استثناءا يمكن للمشغل في حالة الخوف على المنتج أو في وقت الذروة أن يطلب من الأجير العمل لساعات إضافية أو أيام العطل بما في ذلك العطلة الأسبوعية.')) ?>
        </div>

        <div class="clause-item">
            <?= e(_t('• يحق للأجير الاستفادة من العطلة السنوية المدفوعة الأجر وفقا قانون الشغل.')) ?>
        </div>

        <div class="clause-item">
            <?= e(_t('• لا يمكن للطرف الثاني أن يدعي أن هذا العقد يمكن أن يتحول بشكل ضمني إلى عقد غير محدد المدة.')) ?>
        </div>

        <div class="clause-item">
            <?= e(_t('• يشهد الطرف الثاني أنه اطلع على محتوى هذا العقد ووافق عليه عن حسن نية دون إكراه أو غبن أو تدليس أو غلط قبل المصادقة عليه.')) ?>
        </div>
    </div>

    <table class="signatures-table">
        <tr>
            <td>
                <div class="signature-title"><?= e(_t('الإدارة: الموارد البشرية')) ?></div>
                <div class="signature-line"></div>
            </td>
            <td>
                <div class="signature-title"><?= e(_t('الأجير')) ?></div>
                <div class="signature-line"></div>
            </td>
        </tr>
    </table>
</div>

<!-- Modal de Sélection de Langue -->
<div class="modal fade" id="langModal" tabindex="-1" aria-labelledby="langModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
            <div class="modal-header border-0 bg-light py-3 px-4">
                <h5 class="modal-title fw-bold text-teal" id="langModalLabel">
                    <span class="text-secondary fs-6 d-block mb-1">Langue du contrat / لغة العقد</span>
                    Sélectionner la langue / اختر لغة
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <p class="text-muted mb-4">
                    Voulez-vous imprimer ou télécharger ce contrat en français ou en arabe ?<br>
                    هل تريد طباعة أو تحميل هذا العقد باللغة الفرنسية أم العربية؟
                </p>
                <div class="d-flex flex-column gap-3">
                    <button onclick="printContract('fr')" class="btn btn-teal-gradient py-3 fw-bold text-white shadow-sm border-0" style="border-radius: 12px; transition: all 0.3s ease;">
                        🇫🇷 Français
                    </button>
                    <button onclick="printContract('ar')" class="btn btn-emerald-gradient py-3 fw-bold text-white shadow-sm border-0" style="border-radius: 12px; transition: all 0.3s ease; font-family: 'Cairo', sans-serif;">
                        🇲🇦 العربية
                    </button>
                </div>
            </div>
            <div class="modal-footer border-0 bg-light py-3 px-4 justify-content-center">
                <button type="button" class="btn btn-link text-decoration-none text-muted" data-bs-dismiss="modal">
                    Annuler / إلغاء
                </button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function printContract(lang) {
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
    }
});
</script>
</body>
</html>
