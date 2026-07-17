<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireRole(['pointeur']);

$pdo = getPDO();
$societeId = societeIdOrFail();
$pageTitle = _t('Gestion des Pointages');
$activeMenu = 'pointages';
$extraScripts = [
    'https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js',
];

// Get all tasks grouped by category
$stmt = $pdo->prepare("SELECT * FROM taches WHERE societe_id = ? ORDER BY code ASC");
$stmt->execute([$societeId]);
$taches = $stmt->fetchAll();

$tachesParCategorie = [];
$tachesParCode = [];
foreach ($taches as $t) {
    if (!isset($tachesParCategorie[$t['categorie']])) {
        $tachesParCategorie[$t['categorie']] = [];
    }
    $tachesParCategorie[$t['categorie']][] = $t;
    $tachesParCode[$t['code']] = $t;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');

    try {
        if ($action === 'add') {
            $employeId = (int) post('employe_id');
            $tache = post('tache');
            $categorie = post('categorie');
            $serie = post('serie');
            $bloc = post('bloc');
            $heuresNonTravaillees = (float) post('heures_non_travaillees', 0.0);
            $heuresSupplementaires = (float) post('heures_supplementaires', 0.0);

            if ($employeId <= 0) {
                throw new RuntimeException(_t('Employé est obligatoire.'));
            }

            // Combine category and task
            $finalTache = '';
            if (!empty($categorie)) {
                $finalTache = $categorie;
                if (!empty($tache)) {
                    $finalTache .= ' - ' . $tache;
                }
            } else {
                $finalTache = $tache;
            }

            // Check if already scanned today
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM pointages WHERE employe_id = ? AND date_pointage = ?");
            $stmt->execute([$employeId, date('Y-m-d')]);
            if ((int) $stmt->fetchColumn() > 0) {
                throw new RuntimeException(_t('Cet employé a déjà été scanné aujourd\'hui.'));
            }

            // Get employee details
            $stmt = $pdo->prepare("SELECT id, nom, prenom, matricule, poste, salaire_horaire, salaire FROM employes WHERE id = ? AND societe_id = ?");
            $stmt->execute([$employeId, $societeId]);
            $employe = $stmt->fetch();

            if (!$employe) {
                throw new RuntimeException(_t('Employé invalide.'));
            }

            $salaireHoraire = (float) ($employe['salaire_horaire'] ?? $employe['salaire'] ?? 0);
            if ($salaireHoraire <= 0) {
                throw new RuntimeException(_t('Le salaire horaire de l\'employé n\'est pas défini.'));
            }

            // Calculate hours
            $heuresBase = 8.0;
            $heuresTravaillees = max(0, $heuresBase - $heuresNonTravaillees + $heuresSupplementaires);
            $heuresNormales = min($heuresTravaillees, $heuresBase);
            $heuresSupp = max(0, $heuresTravaillees - $heuresBase);
            $salaireJournalier = ($heuresNormales + $heuresSupp) * $salaireHoraire;

            $stmt = $pdo->prepare("INSERT INTO pointages
                (societe_id, employe_id, date_pointage, heure_entree, heures_travaillees, heures_normales, heures_supplementaires, salaire_journalier, tache, serie, bloc)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                heure_entree = VALUES(heure_entree),
                heures_travaillees = VALUES(heures_travaillees),
                heures_normales = VALUES(heures_normales),
                heures_supplementaires = VALUES(heures_supplementaires),
                salaire_journalier = VALUES(salaire_journalier),
                tache = VALUES(tache),
                serie = VALUES(serie),
                bloc = VALUES(bloc)");
            $stmt->execute([
                $societeId,
                $employeId,
                date('Y-m-d'),
                date('H:i:s'),
                $heuresTravaillees,
                $heuresNormales,
                $heuresSupp,
                $salaireJournalier,
                $finalTache ?: null,
                $serie ?: null,
                $bloc ?: null,
            ]);

            setFlash('success', 'Pointage enregistré avec succès!');
        }

        if ($action === 'edit') {
            $id = (int) post('id');
            $datePointage = post('date_pointage');
            $heureEntree = post('heure_entree');
            $tache = post('tache');
            $categorie = post('categorie');
            $serie = post('serie');
            $bloc = post('bloc');
            $heuresNormales = (float) post('heures_normales');
            $heuresSupplementaires = (float) post('heures_supplementaires');

            if ($id <= 0 || empty($datePointage) || empty($heureEntree)) {
                throw new RuntimeException(_t('Champs obligatoires manquants.'));
            }

            // Combine category and task
            $finalTache = '';
            if (!empty($categorie)) {
                if (empty($tache)) {
                    $finalTache = $categorie;
                } else {
                    $catPrefix = substr($categorie, 0, 2); // e.g. "A1"
                    if (stripos($tache, $catPrefix) === 0) {
                        $finalTache = $tache;
                    } else {
                        $finalTache = $categorie . ' - ' . $tache;
                    }
                }
            } else {
                $finalTache = $tache;
            }

            // Retrieve employee id and wage
            $stmt = $pdo->prepare("SELECT p.employe_id, e.salaire_horaire, e.salaire 
                FROM pointages p 
                INNER JOIN employes e ON e.id = p.employe_id 
                WHERE p.id = ? AND p.societe_id = ?");
            $stmt->execute([$id, $societeId]);
            $info = $stmt->fetch();
            if (!$info) {
                throw new RuntimeException('Pointage introuvable.');
            }

            $salaireHoraire = (float) ($info['salaire_horaire'] ?? $info['salaire'] ?? 0);
            if ($salaireHoraire <= 0) {
                throw new RuntimeException('Le salaire horaire de l\'employé n\'est pas défini.');
            }

            $heuresTravaillees = $heuresNormales + $heuresSupplementaires;
            $salaireJournalier = $heuresTravaillees * $salaireHoraire;

            $stmt = $pdo->prepare("UPDATE pointages SET
                date_pointage = ?,
                heure_entree = ?,
                tache = ?,
                serie = ?,
                bloc = ?,
                heures_normales = ?,
                heures_supplementaires = ?,
                heures_travaillees = ?,
                salaire_journalier = ?
                WHERE id = ? AND societe_id = ?");
            $stmt->execute([
                $datePointage,
                $heureEntree,
                $finalTache,
                $serie ?: null,
                $bloc ?: null,
                $heuresNormales,
                $heuresSupplementaires,
                $heuresTravaillees,
                $salaireJournalier,
                $id,
                $societeId
            ]);

            setFlash('success', 'Pointage modifié avec succès!');
        }

        if ($action === 'delete') {
            $id = (int) post('id');
            $stmt = $pdo->prepare("DELETE FROM pointages WHERE id = ? AND societe_id = ?");
            $stmt->execute([$id, $societeId]);
            setFlash('success', 'Pointage supprimé avec succès!');
        }
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
    }

    redirect(BASE_URL . '/pointages.php');
}

// Get today's pointages with pagination
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 10;
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare("SELECT SQL_CALC_FOUND_ROWS p.*, e.nom, e.prenom, e.matricule, e.numero_badge
    FROM pointages p
    INNER JOIN employes e ON e.id = p.employe_id
    WHERE p.societe_id = ? AND p.date_pointage = ?
    ORDER BY p.heure_entree DESC
    LIMIT ? OFFSET ?");
$stmt->execute([$societeId, date('Y-m-d'), $perPage, $offset]);
$pointages = $stmt->fetchAll();

$stmt = $pdo->query("SELECT FOUND_ROWS()");
$total = (int)$stmt->fetchColumn();
$totalPages = ceil($total / $perPage);

include __DIR__ . '/includes/header.php';
?>
<script>
window.tachesParCategorie = <?= json_encode($tachesParCategorie) ?>;
</script>

<h1 class="page-title">Gestion des Pointages</h1>

<div class="container-fluid">
    <div class="row g-4">
        <!-- LEFT: Pointage Form -->
        <div class="col-lg-5">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-gradient-primary text-white d-flex align-items-center gap-2">
                    <i class="bi bi-person-clock fs-4"></i>
                    <h5 class="mb-0"><?= e(_t('Nouveau Pointage')) ?></h5>
                </div>
                <div class="card-body">
                    <form method="post" id="formPointage">
                        <input type="hidden" name="action" value="add">
                        <input type="hidden" name="employe_id" id="employeId" value="">

                        <!-- Badge Input -->
                        <div class="mb-3">
                            <label class="form-label fw-semibold">
                                <i class="bi bi-upc-scan me-1"></i> <?= e(_t('Badge Employé')) ?>
                            </label>
                            <div class="input-group input-group-lg">
                                <input type="text" id="badgeInput" class="form-control" 
                                       placeholder="<?= e(_t('Scanner ou saisir le badge')) ?>" 
                                       autocomplete="off" autofocus>
                                <button type="button" class="btn btn-outline-primary" id="startScanBtn" title="Scanner avec la caméra">
                                    <i class="bi bi-camera"></i>
                                </button>
                                <button type="button" class="btn btn-outline-danger" id="clearBadgeBtn">
                                    <i class="bi bi-x-circle"></i>
                                </button>
                            </div>
                        </div>

                        <!-- QR Code Scanner Modal -->
                        <div class="modal fade" id="scannerModal" tabindex="-1" aria-labelledby="scannerModalLabel" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content shadow-lg border-0">
                                    <div class="modal-header bg-gradient-primary text-white">
                                        <h5 class="modal-title" id="scannerModalLabel"><i class="bi bi-camera me-2"></i>Scanner le Badge QR</h5>
                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <div class="modal-body text-center p-4">
                                        <div id="reader" style="width: 100%; max-width: 350px; margin: 0 auto; border-radius: 12px; overflow: hidden; border: 1px solid #dee2e6;"></div>
                                        <div id="scannerFeedback" class="mt-3 text-muted small fw-semibold">Initialisation de la caméra...</div>
                                    </div>
                                    <div class="modal-footer border-0">
                                        <button type="button" class="btn btn-secondary w-100" data-bs-dismiss="modal"><?= e(_t('Fermer')) ?></button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Employee Preview -->
                        <div id="employeePreview" class="mb-3 d-none">
                            <div class="card bg-light border-0">
                                <div class="card-body py-3">
                                    <h6 class="mb-0" id="employeeName">Nom Prénom</h6>
                                    <small class="text-muted" id="employeeDetails">Matricule: 0000 | Poste: -</small>
                                </div>
                            </div>
                        </div>
                        <!-- Category Selection -->
                        <div class="mb-3">
                            <label class="form-label fw-semibold">
                                <i class="bi bi-grid-3x3-gap me-1"></i> <?= e(_t('Catégorie')) ?>
                            </label>
                            <div class="d-flex flex-wrap gap-2 mb-2">
                                <button type="button" class="category-btn btn btn-outline-primary rounded-pill px-4" data-category="A1 - Entretien Ferme">A1</button>
                                <button type="button" class="category-btn btn btn-outline-primary rounded-pill px-4" data-category="A2 - Préparation du sol">A2</button>
                                <button type="button" class="category-btn btn btn-outline-primary rounded-pill px-4" data-category="A3 - Entretien Culture">A3</button>
                                <button type="button" class="category-btn btn btn-outline-primary rounded-pill px-4" data-category="A4 - Cueillette">A4</button>
                            </div>
                            <div id="selectedCategoryDisplay" class="text-primary fw-semibold small mt-1"></div>
                            <input type="hidden" name="categorie" id="categorieInput" value="">
                        </div>

                        <!-- Task Input -->
                        <div class="mb-3">
                            <label class="form-label fw-semibold">
                                <i class="bi bi-tag me-1"></i> <?= e(_t('Tâche')) ?>
                            </label>
                            <input type="text" name="tache" id="tacheInputText" class="form-control form-control-lg" placeholder="<?= e(_t('Saisir la tâche...')) ?>">
                        </div>

                        <!-- Optional Fields -->
                        <div class="row g-2 mb-3">
                            <div class="col-sm-6">
                                <label class="form-label fw-semibold"><?= e(_t('Serre')) ?></label>
                                <input type="text" name="serie" class="form-control" placeholder="Optionnel">
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label fw-semibold"><?= e(_t('Bloc')) ?></label>
                                <input type="text" name="bloc" class="form-control" placeholder="Optionnel">
                            </div>
                        </div>

                        <!-- Hours Fields -->
                        <div class="row g-2 mb-3">
                            <input type="hidden" name="heures_non_travaillees" id="heuresNonTravaillees" value="0.0">
                            <div class="col-sm-12">
                                <label class="form-label fw-semibold"><?= e(_t('Heures supplémentaires')) ?></label>
                                <input type="number" step="0.5" min="0" 
                                       name="heures_supplementaires" id="heuresSupplementaires" 
                                       class="form-control" value="0.0">
                            </div>
                        </div>

                        <!-- Hours Summary -->
                        <div class="mb-4 p-3 bg-light rounded-3 border">
                            <div class="d-flex justify-content-around text-center">
                                <div>
                                    <div class="fw-semibold text-muted small"><?= e(_t('Heures totales')) ?></div>
                                    <div class="fs-3 text-primary" id="heuresTotales">8.0</div>
                                </div>
                                <div>
                                    <div class="fw-semibold text-muted small"><?= e(_t('Heures normales')) ?></div>
                                    <div class="fs-3 text-success" id="heuresNormales">8.0</div>
                                </div>
                                <div>
                                    <div class="fw-semibold text-muted small"><?= e(_t('Heures supp')) ?></div>
                                    <div class="fs-3 text-warning" id="heuresSupp">0.0</div>
                                </div>
                            </div>
                        </div>

                        <!-- Submit Button -->
                        <button type="submit" id="submitBtn" 
                                class="btn btn-success btn-lg w-100 d-flex align-items-center justify-content-center gap-2" 
                                disabled>
                            <i class="bi bi-check-circle"></i>
                            <?= e(_t('Enregistrer le pointage')) ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- RIGHT: Today's Pointages -->
        <div class="col-lg-7">
            <div class="card shadow-sm border-0">
                <div class="card-header d-flex justify-content-between align-items-center bg-white border-bottom">
                    <h5 class="mb-0 d-flex align-items-center gap-2">
                        <i class="bi bi-calendar-check text-primary"></i>
                        <?= e(_t('Pointages du jour')) ?>
                    </h5>
                    <div>
                        <span class="badge bg-primary me-1"><?= e(_t('Total')) ?>: <?= $total ?></span>
                    </div>
                </div>

                <!-- Pointages List -->
                <div class="card-body">
                    <?php if (empty($pointages)): ?>
                        <div class="text-center py-5 text-muted">
                            <i class="bi bi-inbox fs-1 mb-3 d-block"></i>
                            <?= e(_t("Aucun pointage aujourd'hui")) ?>
                        </div>
                    <?php else: ?>
                        <div class="mb-3">
                            <div class="input-group">
                                <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                                <input type="text" id="searchPointageBadge" class="form-control border-start-0" placeholder="Rechercher par badge ou matricule...">
                            </div>
                        </div>
                        <div class="list-group list-group-flush">
                            <?php foreach ($pointages as $p): ?>
                                <div class="list-group-item px-2 py-3 border-0 border-bottom pointage-item" data-badge="<?= e($p['numero_badge'] ?? '') ?>" data-matricule="<?= e($p['matricule']) ?>">
                                    <div class="row g-3 align-items-center">
                                        <div class="col-12 col-md-7">
                                            <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                                                <h6 class="mb-0 fw-semibold text-dark"><?= e($p['nom'] . ' ' . $p['prenom']) ?></h6>
                                                <span class="badge bg-light text-dark border">#<?= e($p['matricule']) ?></span>
                                            </div>
                                            <p class="mb-1 text-secondary small text-wrap">
                                                <i class="bi bi-tag-fill text-primary me-1"></i><?= e($p['tache']) ?>
                                                <?php if ($p['serie']): ?> • Serre: <strong><?= e($p['serie']) ?></strong><?php endif; ?>
                                                <?php if ($p['bloc']): ?> • Bloc: <strong><?= e($p['bloc']) ?></strong><?php endif; ?>
                                            </p>
                                            <small class="text-muted d-block mt-1">
                                                <i class="bi bi-clock-fill text-muted me-1"></i><?= e(date('H:i', strtotime($p['heure_entree']))) ?>
                                            </small>
                                        </div>
                                        <div class="col-12 col-md-5">
                                            <div class="d-flex align-items-center justify-content-md-end gap-3 flex-wrap mb-2">
                                                <div class="text-center px-2 py-1 bg-light rounded" style="min-width: 60px;">
                                                    <div class="text-muted" style="font-size: 0.75rem;"><?= e(_t('Heure travaillé')) ?></div>
                                                    <div class="fw-semibold text-success small"><?= number_format((float)$p['heures_normales'], 1) ?>h</div>
                                                </div>
                                                <div class="text-center px-2 py-1 bg-light rounded" style="min-width: 60px;">
                                                    <div class="text-muted" style="font-size: 0.75rem;">Supp</div>
                                                    <div class="fw-semibold text-warning small"><?= number_format((float)$p['heures_supplementaires'], 1) ?>h</div>
                                                </div>
                                                <div class="text-center px-2 py-1 bg-light rounded" style="min-width: 70px;">
                                                    <div class="text-muted" style="font-size: 0.75rem;"><?= e(_t('Salaire')) ?></div>
                                                    <div class="fw-bold text-primary small"><?= number_format((float)$p['salaire_journalier'], 2) ?> DH</div>
                                                </div>
                                            </div>
                                            <div class="d-flex justify-content-md-end gap-2">
                                                <button type="button" class="btn btn-sm btn-outline-warning" 
                                                        data-bs-toggle="modal" data-bs-target="#editPointageModal<?= (int)$p['id'] ?>"
                                                        title="<?= e(_t('Modifier')) ?>">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <form method="post" class="d-inline">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" 
                                                            onclick="return confirm(_t('Supprimer ce pointage ?'))">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Edit Pointage Modal -->
                                <div class="modal fade text-start" id="editPointageModal<?= (int)$p['id'] ?>" tabindex="-1" aria-labelledby="editPointageModalLabel<?= (int)$p['id'] ?>" aria-hidden="true">
                                    <div class="modal-dialog modal-dialog-centered">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title fw-bold" id="editPointageModalLabel<?= (int)$p['id'] ?>"><i class="bi bi-pencil-square text-warning me-2"></i>Modifier le Pointage</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <form method="post">
                                                <div class="modal-body">
                                                    <input type="hidden" name="action" value="edit">
                                                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">

                                                    <div class="mb-3">
                                                        <label class="form-label text-muted small fw-semibold">Employé</label>
                                                        <input type="text" class="form-control" value="<?= e($p['nom'] . ' ' . $p['prenom'] . ' (#' . $p['matricule'] . ')') ?>" readonly disabled>
                                                    </div>

                                                    <div class="row g-2 mb-3">
                                                        <div class="col-md-6">
                                                            <label class="form-label text-muted small fw-semibold">Date de pointage</label>
                                                            <input type="date" name="date_pointage" class="form-control" value="<?= e($p['date_pointage']) ?>" required>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <label class="form-label text-muted small fw-semibold"><?= e(_t('Heure d\'entrée')) ?></label>
                                                            <input type="time" name="heure_entree" class="form-control" value="<?= e(date('H:i', strtotime($p['heure_entree']))) ?>" required>
                                                        </div>
                                                    </div>
                                                                               <?php
                                                     $currentCatKey = '';
                                                     $displayTache = $p['tache'];
                                                     if ($p['tache']) {
                                                         if (strpos($p['tache'], 'A1') === 0 || strpos($p['tache'], 'A1') !== false) {
                                                             $currentCatKey = 'A1 - Entretien Ferme';
                                                         } elseif (strpos($p['tache'], 'A2') === 0 || strpos($p['tache'], 'A2') !== false) {
                                                             $currentCatKey = 'A2 - Préparation du sol';
                                                         } elseif (strpos($p['tache'], 'A3') === 0 || strpos($p['tache'], 'A3') !== false) {
                                                             $currentCatKey = 'A3 - Entretien Culture';
                                                         } elseif (strpos($p['tache'], 'A4') === 0 || strpos($p['tache'], 'A4') !== false) {
                                                             $currentCatKey = 'A4 - Cueillette';
                                                         }
                                                         
                                                         if ($currentCatKey) {
                                                             if ($displayTache === $currentCatKey) {
                                                                 $displayTache = '';
                                                             } else {
                                                                 $prefixToStrip = $currentCatKey . ' - ';
                                                                 if (strpos($displayTache, $prefixToStrip) === 0) {
                                                                     $displayTache = substr($displayTache, strlen($prefixToStrip));
                                                                 }
                                                             }
                                                         }
                                                     }
                                                     ?>
                                                     <div class="mb-3">
                                                         <label class="form-label text-muted small fw-semibold">
                                                             <i class="bi bi-grid-3x3-gap me-1"></i> <?= e(_t('Catégorie')) ?>
                                                         </label>
                                                         <div class="d-flex flex-wrap gap-2 mb-2">
                                                             <button type="button" class="edit-category-btn-<?= $p['id'] ?> btn btn-outline-primary rounded-pill px-3 py-1 text-sm" data-category="A1 - Entretien Ferme">A1</button>
                                                             <button type="button" class="edit-category-btn-<?= $p['id'] ?> btn btn-outline-primary rounded-pill px-3 py-1 text-sm" data-category="A2 - Préparation du sol">A2</button>
                                                             <button type="button" class="edit-category-btn-<?= $p['id'] ?> btn btn-outline-primary rounded-pill px-3 py-1 text-sm" data-category="A3 - Entretien Culture">A3</button>
                                                             <button type="button" class="edit-category-btn-<?= $p['id'] ?> btn btn-outline-primary rounded-pill px-3 py-1 text-sm" data-category="A4 - Cueillette">A4</button>
                                                         </div>
                                                         <div id="editSelectedCategoryDisplay<?= $p['id'] ?>" class="text-primary fw-semibold small mt-1"></div>
                                                         <input type="hidden" name="categorie" id="editCategorieInput<?= $p['id'] ?>" value="">
                                                     </div>

                                                     <div class="mb-3">
                                                         <label class="form-label text-muted small fw-semibold">
                                                             <i class="bi bi-tag me-1"></i> <?= e(_t('Tâche')) ?>
                                                         </label>
                                                         <input type="text" name="tache" id="editTacheInputText<?= $p['id'] ?>" class="form-control" placeholder="<?= e(_t('Saisir la tâche...')) ?>" value="<?= e($displayTache) ?>" autocomplete="off">
                                                     </div>

                                                     <script>
                                                     document.addEventListener('DOMContentLoaded', function() {
                                                         const modalId = <?= (int)$p['id'] ?>;
                                                         const btns = document.querySelectorAll('.edit-category-btn-' + modalId);
                                                         const categoryInput = document.getElementById('editCategorieInput' + modalId);
                                                         const categoryDisplay = document.getElementById('editSelectedCategoryDisplay' + modalId);
                                                         const taskInput = document.getElementById('editTacheInputText' + modalId);
                                                         
                                                         btns.forEach(btn => {
                                                             btn.addEventListener('click', function() {
                                                                 const cat = this.dataset.category;
                                                                 categoryInput.value = cat;
                                                                 categoryDisplay.textContent = cat;
                                                                 
                                                                 btns.forEach(b => {
                                                                     b.classList.remove('btn-primary', 'active');
                                                                     b.classList.add('btn-outline-primary');
                                                                 });
                                                                 this.classList.remove('btn-outline-primary');
                                                                 this.classList.add('btn-primary', 'active');
                                                                 
                                                                 taskInput.value = '';
                                                             });
                                                         });

                                                         const initialCat = "<?= e($currentCatKey) ?>";
                                                         if (initialCat) {
                                                             const activeBtn = Array.from(btns).find(b => b.dataset.category === initialCat);
                                                             if (activeBtn) {
                                                                 activeBtn.classList.remove('btn-outline-primary');
                                                                 activeBtn.classList.add('btn-primary', 'active');
                                                                 categoryInput.value = initialCat;
                                                                 categoryDisplay.textContent = initialCat;
                                                             }
                                                         }
                                                     });
                                                     </script>

                                                    <div class="row g-2 mb-3">
                                                        <div class="col-md-6">
                                                            <label class="form-label text-muted small fw-semibold"><?= e(_t('Serre')) ?></label>
                                                            <input type="text" name="serie" class="form-control" value="<?= e($p['serie'] ?? '') ?>">
                                                        </div>
                                                        <div class="col-md-6">
                                                            <label class="form-label text-muted small fw-semibold"><?= e(_t('Bloc')) ?></label>
                                                            <input type="text" name="bloc" class="form-control" value="<?= e($p['bloc'] ?? '') ?>">
                                                        </div>
                                                    </div>

                                                    <div class="row g-2 mb-3">
                                                        <div class="col-md-6">
                                                            <label class="form-label text-muted small fw-semibold">Heures travaillées</label>
                                                            <input type="number" step="0.5" min="0" max="8" name="heures_normales" class="form-control" value="<?= (float)$p['heures_normales'] ?>" required>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <label class="form-label text-muted small fw-semibold">Heures Supplémentaires</label>
                                                            <input type="number" step="0.5" min="0" name="heures_supplementaires" class="form-control" value="<?= (float)$p['heures_supplementaires'] ?>" required>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= e(_t('Annuler')) ?></button>
                                                    <button type="submit" class="btn btn-warning text-white fw-bold"><?= e(_t('Modifier')) ?></button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Pagination -->
                        <?php if ($totalPages > 1): ?>
                            <nav class="mt-4 d-flex justify-content-center">
                                <ul class="pagination pagination-sm">
                                    <?php if ($page > 1): ?>
                                        <li class="page-item">
                                            <a class="page-link" href="?page=<?= $page - 1 ?>">&laquo;</a>
                                        </li>
                                    <?php endif; ?>

                                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                                        <li class="page-item <?= $page === $i ? 'active' : '' ?>">
                                            <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
                                        </li>
                                    <?php endfor; ?>

                                    <?php if ($page < $totalPages): ?>
                                        <li class="page-item">
                                            <a class="page-link" href="?page=<?= $page + 1 ?>">&raquo;</a>
                                        </li>
                                    <?php endif; ?>
                                </ul>
                            </nav>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const tachesParCategorie = <?= json_encode($tachesParCategorie) ?>;
    const badgeInput = document.getElementById('badgeInput');
    const employeePreview = document.getElementById('employeePreview');
    const employeeIdInput = document.getElementById('employeId');
    const submitBtn = document.getElementById('submitBtn');
    const categoryBtns = document.querySelectorAll('.category-btn');
    const tacheInputText = document.getElementById('tacheInputText');
    const heuresNonTravailleesInput = document.getElementById('heuresNonTravaillees');
    const heuresSupplementairesInput = document.getElementById('heuresSupplementaires');
    const heuresTotalesDisplay = document.getElementById('heuresTotales');
    const heuresNormalesDisplay = document.getElementById('heuresNormales');
    const heuresSuppDisplay = document.getElementById('heuresSupp');

    let selectedCategory = null;

    // --- Employee Search ---
    const debounceSearch = debounce(function(val) {
        if (val.length < 1) {
            resetEmployeeSelection();
            return;
        }
        searchEmployee(val);
    }, 300);

    badgeInput.addEventListener('input', function() {
        const value = badgeInput.value.trim();
        if (value.startsWith('EMP:')) {
            searchEmployee(value);
        } else {
            debounceSearch(value);
        }
    });

    badgeInput.addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            const value = badgeInput.value.trim();
            if (value.length >= 1) {
                searchEmployee(value);
            }
        }
    });

    document.getElementById('clearBadgeBtn').addEventListener('click', function() {
        badgeInput.value = '';
        resetEmployeeSelection();
    });

    function resetEmployeeSelection() {
        employeePreview.classList.add('d-none');
        employeeIdInput.value = '';
        updateSubmitButtonState();
    }

    function searchEmployee(query) {
        fetch('<?= e(BASE_URL) ?>/api_employe_lookup.php?qr=' + encodeURIComponent(query))
            .then(response => response.json())
            .then(data => {
                if (data.success && data.employe) {
                    displayEmployee(data.employe);
                } else {
                    resetEmployeeSelection();
                }
            })
            .catch(() => resetEmployeeSelection());
    }

    function displayEmployee(emp) {
        document.getElementById('employeeName').textContent = emp.nom + ' ' + emp.prenom;
        document.getElementById('employeeDetails').innerHTML = 
            'Matricule: ' + emp.matricule + 
            (emp.poste ? ' | Poste: ' + emp.poste : '');
        employeeIdInput.value = emp.id;
        employeePreview.classList.remove('d-none');
        
        // If query was formatted QR, clean up to show badge/matricule
        if (badgeInput.value.startsWith('EMP:')) {
            badgeInput.value = emp.numero_badge || emp.matricule;
        }
        
        updateSubmitButtonState();
    }

    // --- QR Code Scanner Modal ---
    const scannerModalEl = document.getElementById('scannerModal');
    let scannerModal = null;
    let html5QrcodeScanner = null;

    if (scannerModalEl) {
        scannerModal = new bootstrap.Modal(scannerModalEl);

        document.getElementById('startScanBtn').addEventListener('click', function() {
            scannerModal.show();
        });

        scannerModalEl.addEventListener('shown.bs.modal', function () {
            const feedback = document.getElementById('scannerFeedback');
            feedback.textContent = "Initialisation de la caméra...";
            
            html5QrcodeScanner = new Html5Qrcode("reader");
            html5QrcodeScanner.start(
                { facingMode: "environment" },
                {
                    fps: 10,
                    qrbox: { width: 220, height: 220 }
                },
                qrCodeMessage => {
                    badgeInput.value = qrCodeMessage;
                    searchEmployee(qrCodeMessage);
                    
                    if (navigator.vibrate) {
                        navigator.vibrate(100);
                    }
                    
                    stopScanner().then(() => {
                        scannerModal.hide();
                    });
                },
                errorMessage => {
                    // Ignore parse errors to avoid spamming console
                }
            ).then(() => {
                feedback.textContent = "Caméra prête. Alignez le QR code dans le cadre.";
            }).catch(err => {
                feedback.textContent = "Erreur d'accès à la caméra: " + err;
            });
        });

        scannerModalEl.addEventListener('hidden.bs.modal', function () {
            stopScanner();
        });
    }

    function stopScanner() {
        if (html5QrcodeScanner && html5QrcodeScanner.isScanning) {
            return html5QrcodeScanner.stop().then(() => {
                html5QrcodeScanner = null;
            });
        }
        return Promise.resolve();
    }

    // --- Category & Task Selection ---
    const selectedCategoryDisplay = document.getElementById('selectedCategoryDisplay');
    const categorieInput = document.getElementById('categorieInput');

    categoryBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            selectedCategory = this.dataset.category;
            
            // Update button styles
            categoryBtns.forEach(b => {
                b.classList.remove('btn-primary', 'active');
                b.classList.add('btn-outline-primary');
            });
            this.classList.remove('btn-outline-primary');
            this.classList.add('btn-primary', 'active');

            // Set category display and hidden input
            selectedCategoryDisplay.textContent = this.dataset.category;
            categorieInput.value = this.dataset.category;

            sessionStorage.setItem('persist_category', this.dataset.category);
            updateSubmitButtonState();
        });
    });

    tacheInputText.addEventListener('input', function() {
        sessionStorage.setItem('persist_tache', this.value);
    });

    function updateSubmitButtonState() {
        const hasEmployee = employeeIdInput.value && parseInt(employeeIdInput.value) > 0;
        submitBtn.disabled = !hasEmployee;
    }

    // --- Hours Calculation ---
    heuresNonTravailleesInput.addEventListener('input', calculateHours);
    heuresSupplementairesInput.addEventListener('input', calculateHours);

    function calculateHours() {
        const heuresBase = 8.0;
        const heuresNonTravaillees = parseFloat(heuresNonTravailleesInput.value) || 0.0;
        const heuresSupplementaires = parseFloat(heuresSupplementairesInput.value) || 0.0;
        
        const heuresTotales = Math.max(0, heuresBase - heuresNonTravaillees + heuresSupplementaires);
        const heuresNormales = Math.min(heuresTotales, heuresBase);
        const heuresSupp = Math.max(0, heuresTotales - heuresBase);

        heuresTotalesDisplay.textContent = heuresTotales.toFixed(1);
        heuresNormalesDisplay.textContent = heuresNormales.toFixed(1);
        heuresSuppDisplay.textContent = heuresSupp.toFixed(1);
    }

    // --- Session Persistence for Multi-Scan ---
    const serieInput = document.querySelector('input[name="serie"]');
    if (serieInput) {
        serieInput.addEventListener('input', function() {
            sessionStorage.setItem('persist_serie', this.value);
        });
    }

    const blocInput = document.querySelector('input[name="bloc"]');
    if (blocInput) {
        blocInput.addEventListener('input', function() {
            sessionStorage.setItem('persist_bloc', this.value);
        });
    }

    heuresSupplementairesInput.addEventListener('input', function() {
        sessionStorage.setItem('persist_heures_supp', this.value);
    });

    // Restore saved selections on load
    const savedCat = sessionStorage.getItem('persist_category');
    const savedTache = sessionStorage.getItem('persist_tache');
    const savedSerie = sessionStorage.getItem('persist_serie');
    const savedBloc = sessionStorage.getItem('persist_bloc');
    const savedHeuresSupp = sessionStorage.getItem('persist_heures_supp');

    if (savedCat) {
        const btn = document.querySelector(`.category-btn[data-category="${savedCat}"]`);
        if (btn) {
            btn.classList.remove('btn-outline-primary');
            btn.classList.add('btn-primary', 'active');
            selectedCategoryDisplay.textContent = savedCat;
            categorieInput.value = savedCat;
        }
    }
    if (savedTache !== null) {
        tacheInputText.value = savedTache;
    }
    if (savedSerie !== null && serieInput) {
        serieInput.value = savedSerie;
    }
    if (savedBloc !== null && blocInput) {
        blocInput.value = savedBloc;
    }
    if (savedHeuresSupp !== null) {
        heuresSupplementairesInput.value = savedHeuresSupp;
        calculateHours();
    }

    // Force focus on badge input
    if (badgeInput) {
        badgeInput.focus();
    }

    // --- Search Pointages list by badge/matricule ---
    const searchInput = document.getElementById('searchPointageBadge');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const query = this.value.trim().toLowerCase();
            const items = document.querySelectorAll('.pointage-item');
            items.forEach(item => {
                const badge = (item.dataset.badge || '').toLowerCase();
                const matricule = (item.dataset.matricule || '').toLowerCase();
                if (badge.includes(query) || matricule.includes(query)) {
                    item.classList.remove('d-none');
                } else {
                    item.classList.add('d-none');
                }
            });
        });
    }

    // --- Helper ---
    function debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>