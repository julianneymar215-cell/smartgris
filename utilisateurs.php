<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/stationnaire_helper.php';
requireRole(['admin']);

$pdo = getPDO();
ensureStationnaireSchema($pdo);
$societeId = societeIdOrFail();
$pageTitle = _t('Gestion des Collaborateurs');
$activeMenu = 'utilisateurs';

$rolesLabels = [
    'rh'         => _t('Responsable RH'),
    'pointeur'   => _t('Pointeur'),
    'magasinier' => _t('Magasinier'),
    'stationnaire' => _t('Stationnaire'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');

    try {
        if ($action === 'add') {
            $nom = post('nom');
            $login = post('login');
            $password = post('password');
            $role = post('role');

            if ($nom === '' || $login === '' || $password === '' || !isset($rolesLabels[$role])) {
                throw new RuntimeException(_t('Veuillez remplir tous les champs correctement.'));
            }

            $stmt = $pdo->prepare('SELECT id FROM utilisateurs WHERE login = ?');
            $stmt->execute([$login]);
            if ($stmt->fetch()) {
                throw new RuntimeException(_t('Ce login existe déjà.'));
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare('INSERT INTO utilisateurs (societe_id, nom, login, password, role) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$societeId, $nom, $login, $hash, $role]);
            adminAudit($pdo, 'utilisateurs', 'creation_utilisateur', sprintf('Création du compte %s (%s).', $nom, $rolesLabels[$role]));
            setFlash('success', _t('Utilisateur ajouté avec succès.'));
        }

        if ($action === 'edit') {
            $id = (int) post('id');
            $nom = post('nom');
            $login = post('login');
            $role = post('role');
            $password = post('password');

            if ($id <= 0 || $nom === '' || $login === '' || !isset($rolesLabels[$role])) {
                throw new RuntimeException(_t('Données invalides.'));
            }

            $stmt = $pdo->prepare('SELECT id FROM utilisateurs WHERE login = ? AND id != ?');
            $stmt->execute([$login, $id]);
            if ($stmt->fetch()) {
                throw new RuntimeException(_t('Ce login est déjà utilisé.'));
            }

            if ($password !== '') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare('UPDATE utilisateurs SET nom = ?, login = ?, password = ?, role = ? WHERE id = ? AND societe_id = ?');
                $stmt->execute([$nom, $login, $hash, $role, $id, $societeId]);
            } else {
                $stmt = $pdo->prepare('UPDATE utilisateurs SET nom = ?, login = ?, role = ? WHERE id = ? AND societe_id = ?');
                $stmt->execute([$nom, $login, $role, $id, $societeId]);
            }
            adminAudit($pdo, 'utilisateurs', 'modification_utilisateur', sprintf('Modification du compte #%d (%s).', $id, $rolesLabels[$role]));
            setFlash('success', _t('Utilisateur modifié.'));
        }

        if ($action === 'delete') {
            $id = (int) post('id');
            $stmt = $pdo->prepare('SELECT nom, role FROM utilisateurs WHERE id = ? AND societe_id = ?');
            $stmt->execute([$id, $societeId]);
            $utilisateurSupprime = $stmt->fetch();

            $stmt = $pdo->prepare('DELETE FROM utilisateurs WHERE id = ? AND societe_id = ?');
            $stmt->execute([$id, $societeId]);
            if ($utilisateurSupprime) {
                adminAudit($pdo, 'utilisateurs', 'suppression_utilisateur', sprintf(
                    'Suppression du compte %s (%s).',
                    $utilisateurSupprime['nom'],
                    $rolesLabels[$utilisateurSupprime['role']] ?? $utilisateurSupprime['role']
                ));
            }
            setFlash('success', _t('Utilisateur supprimé.'));
        }
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
    }

    redirect(BASE_URL . '/utilisateurs.php');
}

$stmt = $pdo->prepare('SELECT * FROM utilisateurs WHERE societe_id = ? ORDER BY nom ASC');
$stmt->execute([$societeId]);
$utilisateurs = $stmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<style>
    /* Custom ERP styling for Gestion des Utilisateurs */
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
    .badge-role-rh {
        background-color: #ecfdf5;
        color: #10b981;
        border: 1px solid #a7f3d0;
    }
    .badge-role-pointeur {
        background-color: #fffbeb;
        color: #f59e0b;
        border: 1px solid #fde68a;
    }
    .badge-role-magasinier {
        background-color: #eff6ff;
        color: #3b82f6;
        border: 1px solid #bfdbfe;
    }
    .badge-role-stationnaire {
        background-color: #eefbf4;
        color: #0f9f6e;
        border: 1px solid #b8f0d4;
    }
</style>

<h1 class="page-title">Gestion des Collaborateurs</h1>

<div class="container-fluid px-4 py-4">
    <!-- Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <p class="text-muted mb-0">Ajoutez et configurez les rôles d'accès des différents profils utilisateurs.</p>
        </div>
    </div>

    <!-- Layout Grid -->
    <div class="row g-4">
        <!-- Add User Card (Left Column) -->
        <div class="col-lg-4">
            <div class="card erp-card border-0">
                <div class="erp-card-header">
                    <h5 class="mb-0 fw-bold text-dark"><i class="bi bi-person-plus text-primary me-2"></i>Ajouter collaborateur</h5>
                </div>
                <div class="card-body p-4">
                    <form method="post">
                        <input type="hidden" name="action" value="add">
                        <div class="mb-3">
                            <label class="form-label text-muted small fw-semibold">Nom complet *</label>
                            <input type="text" name="nom" class="form-control" placeholder="<?= e(_t('Nom')) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-muted small fw-semibold">Login d'accès *</label>
                            <input type="text" name="login" class="form-control" placeholder="Ex: collaborateur" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-muted small fw-semibold">Mot de passe *</label>
                            <div class="input-group">
                                <input type="password" name="password" id="user_password_add" class="form-control" placeholder="••••••••" required>
                                <button class="btn btn-outline-secondary" type="button" onclick="togglePasswordVisibility('user_password_add')">
                                    <i class="bi bi-eye" id="toggle_user_password_add"></i>
                                </button>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-muted small fw-semibold">Rôle attribué *</label>
                            <select name="role" class="form-select" required>
                                <?php foreach ($rolesLabels as $key => $label): ?>
                                    <option value="<?= e($key) ?>"><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-primary w-100 fw-semibold py-2 mt-2">
                            <i class="bi bi-save me-1"></i><?= e(_t('Enregistrer')) ?></button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Users List (Right Column) -->
        <div class="col-lg-8">
            <div class="card erp-card border-0">
                <div class="erp-card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold text-dark"><i class="bi bi-table text-primary me-2"></i>Liste des utilisateurs</h5>
                    <span class="badge bg-light text-dark border fw-semibold"><?= count($utilisateurs) ?> utilisateur(s)</span>
                </div>
                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover table-erp align-middle mb-0">
                        <thead>
                            <tr>
                                <th class="ps-4">Nom complet</th>
                                <th>Login</th>
                                <th><?= e(_t('Rôle')) ?></th>
                                <th class="pe-4 text-center"><?= e(_t('Actions')) ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($utilisateurs)): ?>
                                <tr>
                                    <td colspan="4" class="text-center py-5 text-muted">
                                        <i class="bi bi-people fs-1 mb-2 d-block text-secondary"></i>
                                        <p class="mb-0 fw-medium">Aucun utilisateur enregistré</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($utilisateurs as $u): ?>
                                    <tr>
                                        <td class="ps-4 fw-semibold text-dark"><?= e($u['nom']) ?></td>
                                        <td class="font-monospace text-secondary"><?= e($u['login']) ?></td>
                                        <td>
                                            <?php 
                                                $badgeStyle = 'badge-role-' . $u['role'];
                                            ?>
                                            <span class="badge rounded-pill px-3 py-1.5 <?= $badgeStyle ?>">
                                                <?= e($rolesLabels[$u['role']] ?? $u['role']) ?>
                                            </span>
                                        </td>
                                        <td class="pe-4 text-center">
                                            <div class="d-flex justify-content-center gap-2">
                                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editUser<?= (int) $u['id'] ?>">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <form method="post" class="d-inline" onsubmit="return confirm('Voulez-vous vraiment supprimer cet utilisateur ?');">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>

                                    <!-- Edit User Modal -->
                                    <div class="modal fade" id="editUser<?= (int) $u['id'] ?>" tabindex="-1">
                                        <div class="modal-dialog">
                                            <div class="modal-content border-0 shadow-lg" style="border-radius: 14px;">
                                                <form method="post">
                                                    <input type="hidden" name="action" value="edit">
                                                    <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                                    <div class="modal-header border-bottom-0 p-4">
                                                        <h5 class="modal-title fw-bold text-dark">
                                                            <i class="bi bi-pencil-square text-primary me-2"></i><?= e(_t('Modifier')) ?><?= e($u['nom']) ?>
                                                        </h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                    </div>
                                                    <div class="modal-body px-4 py-0">
                                                        <div class="mb-3">
                                                            <label class="form-label text-muted small fw-semibold"><?= e(_t('Nom')) ?></label>
                                                            <input type="text" name="nom" class="form-control" value="<?= e($u['nom']) ?>" required>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label text-muted small fw-semibold">Login</label>
                                                            <input type="text" name="login" class="form-control" value="<?= e($u['login']) ?>" required>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label text-muted small fw-semibold">Nouveau mot de passe (optionnel)</label>
                                                            <div class="input-group">
                                                                <input type="password" name="password" id="user_password_edit<?= (int) $u['id'] ?>" class="form-control" placeholder="Laisser vide pour ne pas modifier">
                                                                <button class="btn btn-outline-secondary" type="button" onclick="togglePasswordVisibility('user_password_edit<?= (int) $u['id'] ?>')">
                                                                    <i class="bi bi-eye" id="toggle_user_password_edit<?= (int) $u['id'] ?>"></i>
                                                                </button>
                                                            </div>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label text-muted small fw-semibold"><?= e(_t('Rôle')) ?></label>
                                                            <select name="role" class="form-select" required>
                                                                <?php foreach ($rolesLabels as $key => $label): ?>
                                                                    <option value="<?= e($key) ?>" <?= $u['role'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer border-top-0 p-4">
                                                        <button type="button" class="btn btn-light" data-bs-dismiss="modal"><?= e(_t('Annuler')) ?></button>
                                                        <button type="submit" class="btn btn-primary px-4"><?= e(_t('Enregistrer')) ?></button>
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
function togglePasswordVisibility(id) {
    const input = document.getElementById(id);
    const icon = document.getElementById('toggle_' + id);
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('bi-eye');
        icon.classList.add('bi-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.remove('bi-eye-slash');
        icon.classList.add('bi-eye');
    }
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
