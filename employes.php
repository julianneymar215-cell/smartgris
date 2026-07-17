<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/stationnaire_helper.php';
requireRole(['rh']);

$pdo = getPDO();
ensureStationnaireSchema($pdo);
$societeId = societeIdOrFail();
$pageTitle = _t('Gestion des Employés');
$activeMenu = 'employes';

$validationErrors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');

    try {
        if ($action === 'add') {
            $nom = post('nom');
            $prenom = post('prenom');
            $cin = post('cin');
            $cnss = post('cnss');
            $telephone = post('telephone');
            $adresse = post('adresse');
            $dateNaissance = post('date_naissance');
            $dateEmbauche = post('date_embauche');
            $dateDebutContrat = post('date_debut_contrat');
            $dateFinContrat = post('date_fin_contrat');
            $salaire = (float) post('salaire');
            $salaireHoraire = (float) post('salaire_horaire');
            $poste = post('poste');
            $situationFamiliale = post('situation_familiale');
            $nombreEnfants = (int) post('nombre_enfants', 0);
            $modePaiement = post('mode_paiement');
            $niveauScolaire = post('niveau_scolaire');
            $dateSortie = post('date_sortie');

            if ($nom === '') {
                $validationErrors['nom'] = _t('Le nom est obligatoire.');
            }
            if ($prenom === '') {
                $validationErrors['prenom'] = _t('Le prénom est obligatoire.');
            }
            if ($cin === '') {
                $validationErrors['cin'] = _t('Le CIN est obligatoire.');
            } else {
                $stmt = $pdo->prepare('SELECT id FROM employes WHERE cin = ? AND societe_id = ?');
                $stmt->execute([$cin, $societeId]);
                if ($stmt->fetch()) {
                    $validationErrors['cin'] = _t('Un employé avec ce CIN existe déjà.');
                }
            }

            $matricule = post('matricule');
            if ($matricule !== '') {
                $stmt = $pdo->prepare('SELECT id FROM employes WHERE matricule = ? AND societe_id = ?');
                $stmt->execute([$matricule, $societeId]);
                if ($stmt->fetch()) {
                    $validationErrors['matricule'] = _t('Ce matricule est déjà utilisé.');
                }
            }

            $numeroBadge = post('numero_badge');
            if ($numeroBadge !== '') {
                $stmt = $pdo->prepare('SELECT id FROM employes WHERE numero_badge = ? AND societe_id = ?');
                $stmt->execute([$numeroBadge, $societeId]);
                if ($stmt->fetch()) {
                    $validationErrors['numero_badge'] = _t('Ce numéro de badge est déjà utilisé.');
                }
            }

            if (!empty($validationErrors)) {
                throw new RuntimeException(_t('Veuillez corriger les erreurs dans le formulaire.'));
            }

            $pdo->beginTransaction();
            $contractFlashSuffix = '';

            $photo = null;
            if (!empty($_FILES['photo']['name'])) {
                $photo = uploadPhoto($_FILES['photo']);
            }

            if ($matricule === '') {
                $matricule = genererMatricule($pdo, $societeId);
            }
            if ($numeroBadge === '') {
                $numeroBadge = genererNumeroBadge($matricule);
            }

            if ($salaireHoraire <= 0 && $salaire > 0) {
                $salaireHoraire = $salaire;
            }

            $stmt = $pdo->prepare('INSERT INTO employes
                (societe_id, matricule, numero_badge, nom, prenom, cin, cnss, telephone, adresse, date_naissance, date_embauche, salaire, salaire_horaire, poste, photo, situation_familiale, nombre_enfants, mode_paiement, niveau_scolaire, date_sortie)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([
                $societeId,
                $matricule,
                $numeroBadge,
                $nom,
                $prenom,
                $cin,
                $cnss !== '' ? $cnss : null,
                $telephone,
                $adresse,
                $dateNaissance ?: null,
                $dateEmbauche ?: null,
                $salaire,
                $salaireHoraire,
                $poste,
                $photo,
                $situationFamiliale !== '' ? $situationFamiliale : null,
                $nombreEnfants,
                $modePaiement !== '' ? $modePaiement : null,
                $niveauScolaire !== '' ? $niveauScolaire : null,
                $dateSortie ?: null
            ]);

            $employeId = (int) $pdo->lastInsertId();
            createDefaultEmployeContract($pdo, $societeId, $employeId, [
                'date_embauche' => $dateEmbauche ?: null,
                'date_debut_contrat' => $dateDebutContrat ?: null,
                'date_fin_contrat' => $dateFinContrat ?: null,
                'poste' => $poste,
                'salaire' => $salaire,
                'salaire_horaire' => $salaireHoraire,
            ]);

            $pdfPath = generateEmployeContractPdf($pdo, $societeId, $employeId);
            if ($pdfPath) {
                $contractFlashSuffix = ' — contrat PDF généré automatiquement.';
            } else {
                $contractFlashSuffix = ' — contrat créé, PDF régénérable depuis la fiche contrat.';
            }

            recordAction($pdo, 'rh', 'creation_employe', sprintf(
                'Création de l’employé %s %s (%s).',
                $nom,
                $prenom,
                $matricule
            ));
            recordAction($pdo, 'rh', 'generation_contrat', sprintf(
                'Contrat initial %s pour %s %s.',
                $pdfPath ? 'généré en PDF' : 'créé sans PDF',
                $nom,
                $prenom
            ));

            $pdo->commit();

            setFlash('success', 'Employé enregistré avec succès. Matricule : ' . $matricule . $contractFlashSuffix);
        }

        if ($action === 'edit') {
            $id = (int) post('id');
            $nom = post('nom');
            $prenom = post('prenom');
            $cin = post('cin');
            $cnss = post('cnss');
            $telephone = post('telephone');
            $adresse = post('adresse');
            $dateNaissance = post('date_naissance');
            $dateEmbauche = post('date_embauche');
            $dateDebutContrat = post('date_debut_contrat');
            $dateFinContrat = post('date_fin_contrat');
            $salaire = (float) post('salaire');
            $salaireHoraire = (float) post('salaire_horaire');
            $poste = post('poste');
            $situationFamiliale = post('situation_familiale');
            $nombreEnfants = (int) post('nombre_enfants', 0);
            $modePaiement = post('mode_paiement');
            $niveauScolaire = post('niveau_scolaire');
            $dateSortie = post('date_sortie');

            $matricule = post('matricule');
            $numeroBadge = post('numero_badge');
            if ($matricule === '') {
                throw new RuntimeException('Le matricule est obligatoire.');
            }
            $stmt = $pdo->prepare('SELECT id FROM employes WHERE matricule = ? AND societe_id = ? AND id != ?');
            $stmt->execute([$matricule, $societeId, $id]);
            if ($stmt->fetch()) {
                throw new RuntimeException('Ce matricule est déjà utilisé.');
            }
            if ($numeroBadge !== '') {
                $stmt = $pdo->prepare('SELECT id FROM employes WHERE numero_badge = ? AND societe_id = ? AND id != ?');
                $stmt->execute([$numeroBadge, $societeId, $id]);
                if ($stmt->fetch()) {
                    throw new RuntimeException('Ce numéro de badge est déjà utilisé.');
                }
            }
            if ($numeroBadge === '') {
                $numeroBadge = genererNumeroBadge($matricule);
            }

            $pdo->beginTransaction();

            $photo = null;
            if (!empty($_FILES['photo']['name'])) {
                $photo = uploadPhoto($_FILES['photo']);
                $stmt = $pdo->prepare('SELECT photo FROM employes WHERE id = ? AND societe_id = ?');
                $stmt->execute([$id, $societeId]);
                $oldPhoto = $stmt->fetchColumn();
                if ($oldPhoto && file_exists(UPLOAD_DIR . $oldPhoto)) {
                    @unlink(UPLOAD_DIR . $oldPhoto);
                }
            }

            if ($salaireHoraire <= 0 && $salaire > 0) {
                $salaireHoraire = $salaire;
            }

            if ($photo) {
                $stmt = $pdo->prepare('UPDATE employes SET matricule = ?, numero_badge = ?, nom = ?, prenom = ?, cin = ?, cnss = ?, telephone = ?, adresse = ?, date_naissance = ?, date_embauche = ?, salaire = ?, salaire_horaire = ?, poste = ?, photo = ?, situation_familiale = ?, nombre_enfants = ?, mode_paiement = ?, niveau_scolaire = ?, date_sortie = ? WHERE id = ? AND societe_id = ?');
                $stmt->execute([$matricule, $numeroBadge, $nom, $prenom, $cin, $cnss !== '' ? $cnss : null, $telephone, $adresse, $dateNaissance ?: null, $dateEmbauche ?: null, $salaire, $salaireHoraire, $poste, $photo, $situationFamiliale !== '' ? $situationFamiliale : null, $nombreEnfants, $modePaiement !== '' ? $modePaiement : null, $niveauScolaire !== '' ? $niveauScolaire : null, $dateSortie ?: null, $id, $societeId]);
            } else {
                $stmt = $pdo->prepare('UPDATE employes SET matricule = ?, numero_badge = ?, nom = ?, prenom = ?, cin = ?, cnss = ?, telephone = ?, adresse = ?, date_naissance = ?, date_embauche = ?, salaire = ?, salaire_horaire = ?, poste = ?, situation_familiale = ?, nombre_enfants = ?, mode_paiement = ?, niveau_scolaire = ?, date_sortie = ? WHERE id = ? AND societe_id = ?');
                $stmt->execute([$matricule, $numeroBadge, $nom, $prenom, $cin, $cnss !== '' ? $cnss : null, $telephone, $adresse, $dateNaissance ?: null, $dateEmbauche ?: null, $salaire, $salaireHoraire, $poste, $situationFamiliale !== '' ? $situationFamiliale : null, $nombreEnfants, $modePaiement !== '' ? $modePaiement : null, $niveauScolaire !== '' ? $niveauScolaire : null, $dateSortie ?: null, $id, $societeId]);
            }

            $stmt = $pdo->prepare('SELECT id FROM contrats_employes WHERE employe_id = ? AND societe_id = ? LIMIT 1');
            $stmt->execute([$id, $societeId]);
            $contratRow = $stmt->fetch();

            if ($contratRow) {
                $stmt = $pdo->prepare('UPDATE contrats_employes SET date_debut = ?, date_fin = ?, poste = ?, salaire_base = ?, salaire_horaire = ? WHERE id = ?');
                $stmt->execute([$dateDebutContrat ?: $dateEmbauche ?: date('Y-m-d'), $dateFinContrat ?: null, $poste, $salaire, $salaireHoraire, (int)$contratRow['id']]);
            } else {
                createDefaultEmployeContract($pdo, $societeId, $id, [
                    'date_embauche' => $dateEmbauche ?: null,
                    'date_debut_contrat' => $dateDebutContrat ?: null,
                    'date_fin_contrat' => $dateFinContrat ?: null,
                    'poste' => $poste,
                    'salaire' => $salaire,
                    'salaire_horaire' => $salaireHoraire,
                ]);
            }

            generateEmployeContractPdf($pdo, $societeId, $id);

            $pdo->commit();
            setFlash('success', 'Employé et contrat mis à jour avec succès.');
        }

        if ($action === 'delete') {
            $id = (int) post('id');
            $stmt = $pdo->prepare('SELECT photo FROM employes WHERE id = ? AND societe_id = ?');
            $stmt->execute([$id, $societeId]);
            $emp = $stmt->fetch();

            if ($emp) {
                if (!empty($emp['photo']) && file_exists(UPLOAD_DIR . $emp['photo'])) {
                    unlink(UPLOAD_DIR . $emp['photo']);
                }
                $stmt = $pdo->prepare('DELETE FROM employes WHERE id = ? AND societe_id = ?');
                $stmt->execute([$id, $societeId]);
                setFlash('success', 'Employé supprimé.');
            }
        }
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', $e->getMessage());
    }

    if (empty($validationErrors)) {
        redirect(BASE_URL . '/employes.php');
    }
}

$stmt = $pdo->prepare('SELECT e.*, c.date_debut AS date_debut_contrat, c.date_fin AS date_fin_contrat
    FROM employes e
    LEFT JOIN contrats_employes c ON c.employe_id = e.id AND c.societe_id = e.societe_id
    WHERE e.societe_id = ?
    ORDER BY e.created_at DESC');
$stmt->execute([$societeId]);
$employes = $stmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<style>
    /* Custom ERP styling for Gestion des Employés */
    .erp-card {
        background: #ffffff;
        border: none;
        border-radius: 14px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.03);
        margin-bottom: 1.5rem;
    }
    .erp-card-header {
        background: transparent;
        border-bottom: 1px solid #f1f5f9;
        padding: 1.25rem 1.5rem;
    }
    .table-erp th {
        font-weight: 600;
        color: #475569;
        background-color: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        padding: 0.85rem 1rem;
    }
    .table-erp td {
        padding: 0.85rem 1rem;
        vertical-align: middle;
    }
    .emp-photo-circle {
        width: 44px;
        height: 44px;
        border-radius: 50%;
        object-fit: cover;
        border: 2px solid #e2e8f0;
    }
    .emp-photo-placeholder {
        width: 44px;
        height: 44px;
        border-radius: 50%;
        background-color: #f1f5f9;
        color: #94a3b8;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.25rem;
        border: 2px solid #e2e8f0;
    }
    .badge-code {
        font-family: var(--bs-font-monospace);
        font-size: 0.85rem;
        background-color: #f8fafc;
        color: #475569;
        border: 1px solid #e2e8f0;
        padding: 0.25rem 0.5rem;
        border-radius: 6px;
    }
</style>

<h1 class="page-title">Gestion des Employés</h1>

<div class="container-fluid px-4 py-4">
    <!-- Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <p class="text-muted mb-0">Enregistrez de nouveaux employés et configurez leurs fiches RH et taux horaires.</p>
        </div>
    </div>

    <!-- Main Grid Layout -->
    <div class="row g-4">
        <!-- Form Add Employee (Left Column) -->
        <div class="col-lg-4">
            <div class="card erp-card border-0">
                <div class="erp-card-header">
                    <h5 class="mb-0 fw-bold text-dark"><i class="bi bi-person-plus text-primary me-2"></i><?= e(_t('Ajouter un Employé')) ?></h5>
                </div>
                <div class="card-body p-4">
                    <form method="post" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="add">
                        
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label text-muted small fw-semibold">Nom *</label>
                                <input type="text" name="nom" class="form-control <?= isset($validationErrors['nom']) ? 'is-invalid' : '' ?>" placeholder="<?= e(_t('Nom')) ?>" value="<?= e($_POST['nom'] ?? '') ?>" required>
                                <?php if (isset($validationErrors['nom'])): ?>
                                    <div class="invalid-feedback"><?= e($validationErrors['nom']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label text-muted small fw-semibold">Prénom *</label>
                                <input type="text" name="prenom" class="form-control <?= isset($validationErrors['prenom']) ? 'is-invalid' : '' ?>" placeholder="<?= e(_t('Prénom')) ?>" value="<?= e($_POST['prenom'] ?? '') ?>" required>
                                <?php if (isset($validationErrors['prenom'])): ?>
                                    <div class="invalid-feedback"><?= e($validationErrors['prenom']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label text-muted small fw-semibold">CIN (Carte d'identité) *</label>
                            <input type="text" name="cin" class="form-control <?= isset($validationErrors['cin']) ? 'is-invalid' : '' ?>" placeholder="Ex: AB12345" value="<?= e($_POST['cin'] ?? '') ?>" required>
                            <?php if (isset($validationErrors['cin'])): ?>
                                <div class="invalid-feedback"><?= e($validationErrors['cin']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label text-muted small fw-semibold">N° Matricule (Optionnel)</label>
                                <input type="text" name="matricule" class="form-control <?= isset($validationErrors['matricule']) ? 'is-invalid' : '' ?>" placeholder="Laisser vide pour auto" value="<?= e($_POST['matricule'] ?? '') ?>">
                                <?php if (isset($validationErrors['matricule'])): ?>
                                    <div class="invalid-feedback"><?= e($validationErrors['matricule']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label text-muted small fw-semibold">N° Badge (Optionnel)</label>
                                <input type="text" name="numero_badge" class="form-control <?= isset($validationErrors['numero_badge']) ? 'is-invalid' : '' ?>" placeholder="Laisser vide pour auto" value="<?= e($_POST['numero_badge'] ?? '') ?>">
                                <?php if (isset($validationErrors['numero_badge'])): ?>
                                    <div class="invalid-feedback"><?= e($validationErrors['numero_badge']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label text-muted small fw-semibold">Immatriculation CNSS</label>
                            <input type="text" name="cnss" class="form-control" placeholder="Ex: 123456789" value="<?= e($_POST['cnss'] ?? '') ?>">
                        </div>

                        <div class="mb-3">
                            <label class="form-label text-muted small fw-semibold"><?= e(_t('Téléphone')) ?></label>
                            <input type="text" name="telephone" class="form-control" placeholder="Ex: 0612345678" value="<?= e($_POST['telephone'] ?? '') ?>">
                        </div>

                        <div class="mb-3">
                            <label class="form-label text-muted small fw-semibold"><?= e(_t('Adresse')) ?></label>
                            <textarea name="adresse" class="form-control" rows="2" placeholder="Adresse complète"><?= e($_POST['adresse'] ?? '') ?></textarea>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label text-muted small fw-semibold">Situation familiale</label>
                                <select name="situation_familiale" class="form-select">
                                    <option value="">Sélectionner...</option>
                                    <option value="Célibataire" <?= ($_POST['situation_familiale'] ?? '') === 'Célibataire' ? 'selected' : '' ?>>Célibataire</option>
                                    <option value="Marié(e)" <?= ($_POST['situation_familiale'] ?? '') === 'Marié(e)' ? 'selected' : '' ?>>Marié(e)</option>
                                    <option value="Divorcé(e)" <?= ($_POST['situation_familiale'] ?? '') === 'Divorcé(e)' ? 'selected' : '' ?>>Divorcé(e)</option>
                                    <option value="Veuf(ve)" <?= ($_POST['situation_familiale'] ?? '') === 'Veuf(ve)' ? 'selected' : '' ?>>Veuf(ve)</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label text-muted small fw-semibold">Nombre d'enfants</label>
                                <input type="number" name="nombre_enfants" class="form-control" min="0" value="<?= e($_POST['nombre_enfants'] ?? '0') ?>">
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label text-muted small fw-semibold">Mode de paiement</label>
                                <select name="mode_paiement" class="form-select payment-mode-select" id="add_mode_paiement">
                                    <option value="">Sélectionner...</option>
                                    <option value="quinzainier" <?= ($_POST['mode_paiement'] ?? '') === 'quinzainier' ? 'selected' : '' ?>><?= e(_t('Quinzainier')) ?></option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label text-muted small fw-semibold">Niveau scolaire</label>
                                <input type="text" name="niveau_scolaire" class="form-control" placeholder="Ex: Bac, Licence..." value="<?= e($_POST['niveau_scolaire'] ?? '') ?>">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label text-muted small fw-semibold">Date de sortie (optionnel)</label>
                            <input type="date" name="date_sortie" class="form-control" value="<?= e($_POST['date_sortie'] ?? '') ?>">
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label text-muted small fw-semibold"><?= e(_t('Date de Naissance')) ?></label>
                                <input type="date" name="date_naissance" class="form-control" value="<?= e($_POST['date_naissance'] ?? '') ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label text-muted small fw-semibold"><?= e(_t('Date d\'Embauche')) ?></label>
                                <input type="date" name="date_embauche" class="form-control" value="<?= e($_POST['date_embauche'] ?? date('Y-m-d')) ?>">
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label text-muted small fw-semibold">Date début contrat</label>
                                <input type="date" name="date_debut_contrat" class="form-control" value="<?= e($_POST['date_debut_contrat'] ?? date('Y-m-d')) ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label text-muted small fw-semibold">Date fin contrat</label>
                                <input type="date" name="date_fin_contrat" class="form-control" value="<?= e($_POST['date_fin_contrat'] ?? '') ?>">
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label text-muted small fw-semibold wage-label" id="add_salaire_label">Salaire de Base (DH)</label>
                                <input type="number" step="0.01" name="salaire" class="form-control wage-input" id="add_salaire" value="<?= e($_POST['salaire'] ?? '0') ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label text-muted small fw-semibold hourly-label" id="add_salaire_horaire_label">Taux Horaire (DH/h) *</label>
                                <input type="number" step="0.01" name="salaire_horaire" class="form-control hourly-input" id="add_salaire_horaire" value="<?= e($_POST['salaire_horaire'] ?? '0') ?>" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label text-muted small fw-semibold">Poste / Fonction</label>
                            <input type="text" name="poste" class="form-control" placeholder="Ex: Ouvrier agricole" value="<?= e($_POST['poste'] ?? '') ?>">
                        </div>

                        <div class="mb-4">
                            <label class="form-label text-muted small fw-semibold">Photo de profil</label>
                            <input type="file" name="photo" class="form-control" accept="image/*">
                        </div>

                        <button type="submit" class="btn btn-primary w-100 fw-semibold py-2">
                            <i class="bi bi-save me-1"></i> Enregistrer l'employé
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Employee List (Right Column) -->
        <div class="col-lg-8">
            <div class="card erp-card border-0">
                <div class="erp-card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold text-dark"><i class="bi bi-table text-primary me-2"></i>Liste des Employés</h5>
                    <span class="badge bg-light text-dark border fw-semibold"><?= count($employes) ?> employé(s)</span>
                </div>
                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover table-erp align-middle mb-0">
                        <thead>
                            <tr>
                                <th class="ps-4"><?= e(_t('Photo')) ?></th>
                                <th><?= e(_t('Matricule')) ?></th>
                                <th><?= e(_t('Badge')) ?></th>
                                <th><?= e(_t('Nom Complet')) ?></th>
                                <th><?= e(_t('Poste')) ?></th>
                                <th>Salaire / Rémunération</th>
                                <th class="pe-4 text-center"><?= e(_t('Actions')) ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($employes)): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-5 text-muted">
                                        <i class="bi bi-people fs-1 mb-2 d-block text-secondary"></i>
                                        <p class="mb-0 fw-medium">Aucun employé enregistré</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($employes as $emp): ?>
                                    <tr>
                                        <td class="ps-4">
                                            <?php if (!empty($emp['photo'])): ?>
                                                <img src="<?= e(UPLOAD_URL . $emp['photo']) ?>" alt=_t('Photo') class="emp-photo-circle">
                                            <?php else: ?>
                                                <div class="emp-photo-placeholder"><i class="bi bi-person"></i></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge-code"><?= e($emp['matricule']) ?></span>
                                        </td>
                                        <td>
                                            <span class="badge-code"><?= e($emp['numero_badge'] ?? $emp['matricule']) ?></span>
                                        </td>
                                        <td>
                                            <span class="fw-semibold text-dark"><?= e($emp['nom']) ?> <?= e($emp['prenom']) ?></span><br>
                                            <small class="text-muted">CIN: <?= e($emp['cin']) ?><?php if (!empty($emp['cnss'])): ?> · CNSS: <?= e($emp['cnss']) ?><?php endif; ?></small>
                                        </td>
                                        <td>
                                            <span class="text-secondary"><?= e($emp['poste'] ?: '-') ?></span>
                                        </td>
                                        <td class="fw-semibold text-dark">
                                            <?php if (strtolower($emp['mode_paiement'] ?? '') === 'mensuel'): ?>
                                                <?= number_format((float)$emp['salaire'], 2, ',', ' ') ?> DH/mois
                                            <?php elseif (strtolower($emp['mode_paiement'] ?? '') === 'quinzainier'): ?>
                                                <?= number_format((float)$emp['salaire_horaire'], 2, ',', ' ') ?> DH/h
                                            <?php else: ?>
                                                <?= number_format((float)($emp['salaire_horaire'] ?? $emp['salaire']), 2, ',', ' ') ?> DH/h
                                            <?php endif; ?>
                                        </td>
                                        <td class="pe-4 text-center">
                                            <div class="d-flex justify-content-center gap-1">
                                                <a href="<?= e(BASE_URL) ?>/dossier_pdf.php?id=<?= (int) $emp['id'] ?>" class="btn btn-sm btn-outline-info" target="_blank" title="Dossier Complet">
                                                    <i class="bi bi-folder2-open"></i>
                                                </a>
                                                <a href="<?= e(BASE_URL) ?>/employe_pdf.php?id=<?= (int) $emp['id'] ?>" class="btn btn-sm btn-outline-danger" target="_blank" title="Fiche PDF">
                                                    <i class="bi bi-file-pdf"></i>
                                                </a>
                                                <a href="<?= e(BASE_URL) ?>/badge.php?id=<?= (int) $emp['id'] ?>" class="btn btn-sm btn-outline-success" target="_blank" title="<?= e(_t('Badge')) ?>">
                                                    <i class="bi bi-person-vcard"></i>
                                                </a>
                                                <a href="<?= e(BASE_URL) ?>/employe_contrat.php?id=<?= (int) $emp['id'] ?>" class="btn btn-sm btn-outline-primary" target="_blank" title="<?= e(_t('Contrat')) ?>">
                                                    <i class="bi bi-file-earmark-text"></i>
                                                </a>
                                                <button type="button" class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#editModal<?= (int) $emp['id'] ?>" title="<?= e(_t('Modifier')) ?>">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <form method="post" class="d-inline" onsubmit="return confirm('Voulez-vous vraiment supprimer cet employé ?');">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="id" value="<?= (int) $emp['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="<?= e(_t('Supprimer')) ?>">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>

                                    <!-- Edit Modal -->
                                    <div class="modal fade text-start" id="editModal<?= (int) $emp['id'] ?>" tabindex="-1" aria-labelledby="editModalLabel<?= (int) $emp['id'] ?>" aria-hidden="true" style="direction: ltr;">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title fw-bold" id="editModalLabel<?= (int) $emp['id'] ?>"><i class="bi bi-pencil-square text-warning me-2"></i>Modifier l'Employé & Contrat</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <form method="post" enctype="multipart/form-data">
                                                    <div class="modal-body">
                                                        <input type="hidden" name="action" value="edit">
                                                        <input type="hidden" name="id" value="<?= (int) $emp['id'] ?>">

                                                        <div class="row g-2 mb-3">
                                                            <div class="col-md-6">
                                                                <label class="form-label text-muted small fw-semibold">Nom *</label>
                                                                <input type="text" name="nom" class="form-control" value="<?= e($emp['nom']) ?>" required>
                                                            </div>
                                                            <div class="col-md-6">
                                                                <label class="form-label text-muted small fw-semibold">Prénom *</label>
                                                                <input type="text" name="prenom" class="form-control" value="<?= e($emp['prenom']) ?>" required>
                                                            </div>
                                                        </div>

                                                        <div class="mb-3">
                                                            <label class="form-label text-muted small fw-semibold">CIN *</label>
                                                            <input type="text" name="cin" class="form-control" value="<?= e($emp['cin']) ?>" required>
                                                        </div>

                                                        <div class="row g-2 mb-3">
                                                            <div class="col-md-6">
                                                                <label class="form-label text-muted small fw-semibold">N° Matricule *</label>
                                                                <input type="text" name="matricule" class="form-control" value="<?= e($emp['matricule']) ?>" required>
                                                            </div>
                                                            <div class="col-md-6">
                                                                <label class="form-label text-muted small fw-semibold">N° Badge</label>
                                                                <input type="text" name="numero_badge" class="form-control" value="<?= e($emp['numero_badge'] ?? $emp['matricule']) ?>">
                                                            </div>
                                                        </div>

                                                        <div class="mb-3">
                                                            <label class="form-label text-muted small fw-semibold">Immatriculation CNSS</label>
                                                            <input type="text" name="cnss" class="form-control" value="<?= e($emp['cnss'] ?? '') ?>">
                                                        </div>

                                                        <div class="mb-3">
                                                            <label class="form-label text-muted small fw-semibold"><?= e(_t('Téléphone')) ?></label>
                                                            <input type="text" name="telephone" class="form-control" value="<?= e($emp['telephone'] ?? '') ?>">
                                                        </div>

                                                        <div class="mb-3">
                                                            <label class="form-label text-muted small fw-semibold"><?= e(_t('Adresse')) ?></label>
                                                            <textarea name="adresse" class="form-control" rows="2"><?= e($emp['adresse'] ?? '') ?></textarea>
                                                        </div>

                                                        <div class="row g-2 mb-3">
                                                            <div class="col-md-6">
                                                                <label class="form-label text-muted small fw-semibold">Situation familiale</label>
                                                                <select name="situation_familiale" class="form-select">
                                                                    <option value="">Sélectionner...</option>
                                                                    <option value="Célibataire" <?= ($emp['situation_familiale'] ?? '') === 'Célibataire' ? 'selected' : '' ?>>Célibataire</option>
                                                                    <option value="Marié(e)" <?= ($emp['situation_familiale'] ?? '') === 'Marié(e)' ? 'selected' : '' ?>>Marié(e)</option>
                                                                    <option value="Divorcé(e)" <?= ($emp['situation_familiale'] ?? '') === 'Divorcé(e)' ? 'selected' : '' ?>>Divorcé(e)</option>
                                                                    <option value="Veuf(ve)" <?= ($emp['situation_familiale'] ?? '') === 'Veuf(ve)' ? 'selected' : '' ?>>Veuf(ve)</option>
                                                                </select>
                                                            </div>
                                                            <div class="col-md-6">
                                                                <label class="form-label text-muted small fw-semibold">Nombre d'enfants</label>
                                                                <input type="number" name="nombre_enfants" class="form-control" min="0" value="<?= (int)($emp['nombre_enfants'] ?? 0) ?>">
                                                            </div>
                                                        </div>

                                                        <div class="row g-2 mb-3">
                                                            <div class="col-md-6">
                                                                <label class="form-label text-muted small fw-semibold">Mode de paiement</label>
                                                                <select name="mode_paiement" class="form-select payment-mode-select">
                                                                    <option value="">Sélectionner...</option>
                                                                    <option value="quinzainier" <?= ($emp['mode_paiement'] ?? '') === 'quinzainier' ? 'selected' : '' ?>><?= e(_t('Quinzainier')) ?></option>
                                                                </select>
                                                            </div>
                                                            <div class="col-md-6">
                                                                <label class="form-label text-muted small fw-semibold">Niveau scolaire</label>
                                                                <input type="text" name="niveau_scolaire" class="form-control" value="<?= e($emp['niveau_scolaire'] ?? '') ?>" placeholder="Ex: Bac, Licence...">
                                                            </div>
                                                        </div>

                                                        <div class="mb-3">
                                                            <label class="form-label text-muted small fw-semibold">Date de sortie (optionnel)</label>
                                                            <input type="date" name="date_sortie" class="form-control" value="<?= e($emp['date_sortie'] ?? '') ?>">
                                                        </div>

                                                        <div class="row g-2 mb-3">
                                                            <div class="col-md-6">
                                                                <label class="form-label text-muted small fw-semibold"><?= e(_t('Date de Naissance')) ?></label>
                                                                <input type="date" name="date_naissance" class="form-control" value="<?= e($emp['date_naissance'] ?? '') ?>">
                                                            </div>
                                                            <div class="col-md-6">
                                                                <label class="form-label text-muted small fw-semibold"><?= e(_t('Date d\'Embauche')) ?></label>
                                                                <input type="date" name="date_embauche" class="form-control" value="<?= e($emp['date_embauche'] ?? '') ?>">
                                                            </div>
                                                        </div>

                                                        <div class="row g-2 mb-3">
                                                            <div class="col-md-6">
                                                                <label class="form-label text-muted small fw-semibold">Début contrat</label>
                                                                <input type="date" name="date_debut_contrat" class="form-control" value="<?= e($emp['date_debut_contrat'] ?? '') ?>">
                                                            </div>
                                                            <div class="col-md-6">
                                                                <label class="form-label text-muted small fw-semibold">Fin contrat</label>
                                                                <input type="date" name="date_fin_contrat" class="form-control" value="<?= e($emp['date_fin_contrat'] ?? '') ?>">
                                                            </div>
                                                        </div>

                                                        <div class="row g-2 mb-3">
                                                            <div class="col-md-6">
                                                                <label class="form-label text-muted small fw-semibold wage-label">Salaire de Base (DH)</label>
                                                                <input type="number" step="0.01" name="salaire" class="form-control wage-input" value="<?= (float)($emp['salaire'] ?? 0) ?>">
                                                            </div>
                                                            <div class="col-md-6">
                                                                <label class="form-label text-muted small fw-semibold hourly-label">Taux Horaire (DH/h) *</label>
                                                                <input type="number" step="0.01" name="salaire_horaire" class="form-control hourly-input" value="<?= (float)($emp['salaire_horaire'] ?? 0) ?>" required>
                                                            </div>
                                                        </div>

                                                        <div class="mb-3">
                                                            <label class="form-label text-muted small fw-semibold">Poste / Fonction</label>
                                                            <input type="text" name="poste" class="form-control" value="<?= e($emp['poste'] ?? '') ?>">
                                                        </div>

                                                        <div class="mb-3">
                                                            <label class="form-label text-muted small fw-semibold">Photo de profil (optionnel)</label>
                                                            <input type="file" name="photo" class="form-control" accept="image/*">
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
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    function toggleSalaryFields(selectEl) {
        // Find the form container
        const form = selectEl.closest('form');
        if (!form) return;

        const wageLabel = form.querySelector('.wage-label');
        const wageInput = form.querySelector('.wage-input');
        const hourlyLabel = form.querySelector('.hourly-label');
        const hourlyInput = form.querySelector('.hourly-input');

        if (!wageLabel || !wageInput || !hourlyLabel || !hourlyInput) return;

        const mode = selectEl.value;
        const wageCol = wageInput.closest('.col-md-6');
        const hourlyCol = hourlyInput.closest('.col-md-6');

        if (mode === 'mensuel') {
            wageLabel.innerHTML = 'Salaire (DH/mois) <span class="text-danger">*</span>';
            wageInput.required = true;
            if (wageCol) wageCol.style.display = 'block';
            if (hourlyCol) hourlyCol.style.display = 'none';
            hourlyInput.required = false;
            hourlyInput.value = '0';
        } else if (mode === 'quinzainier') {
            if (wageCol) wageCol.style.display = 'none';
            wageInput.required = false;
            wageInput.value = '0';
            if (hourlyCol) hourlyCol.style.display = 'block';
            hourlyLabel.innerHTML = 'Taux Horaire (DH/h) <span class="text-danger">*</span>';
            hourlyInput.required = true;
        } else {
            if (wageCol) wageCol.style.display = 'none';
            wageInput.required = false;
            wageInput.value = '0';
            if (hourlyCol) hourlyCol.style.display = 'block';
            hourlyLabel.innerHTML = 'Taux Horaire (DH/h) <span class="text-danger">*</span>';
            hourlyInput.required = true;
        }
    }

    // Bind event listeners to all payment mode selects (add form and edit modals)
    document.querySelectorAll('.payment-mode-select').forEach(select => {
        select.addEventListener('change', function() {
            toggleSalaryFields(this);
        });
        // Run once on load to set initial state
        toggleSalaryFields(select);
    });
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
