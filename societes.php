<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireRole(['super_admin']);

$pdo = getPDO();

// Auto-migration for statut and cnss_affiliation columns in societes table
try {
    $stmt = $pdo->query("SHOW COLUMNS FROM societes LIKE 'statut'");
    if (!$stmt->fetch()) {
        $pdo->exec("ALTER TABLE societes ADD COLUMN statut ENUM('actif', 'bloque') DEFAULT 'actif'");
    }

    $stmt = $pdo->query("SHOW COLUMNS FROM societes LIKE 'cnss_affiliation'");
    if (!$stmt->fetch()) {
        $pdo->exec("ALTER TABLE societes ADD COLUMN cnss_affiliation VARCHAR(100) NULL AFTER email");
    }
} catch (Throwable $e) {
    // Fail silently
}

$pageTitle = _t('Gestion des Sociétés');
$activeMenu = 'societes';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');

    try {
        if ($action === 'toggle_status') {
            $id = (int) post('id');
            if ($id <= 0) {
                throw new RuntimeException('Société invalide.');
            }
            $stmt = $pdo->prepare('SELECT statut FROM societes WHERE id = ?');
            $stmt->execute([$id]);
            $current = $stmt->fetchColumn();

            $newStatus = ($current === 'bloque') ? 'actif' : 'bloque';
            $stmt = $pdo->prepare('UPDATE societes SET statut = ? WHERE id = ?');
            $stmt->execute([$newStatus, $id]);

            $msg = ($newStatus === 'bloque') ? _t('Société bloquée avec succès.') : _t('Société activée avec succès.');
            setFlash('success', $msg);
        }

        if ($action === 'add_societe') {
            $nom = post('nom');
            $adresse = post('adresse');
            $telephone = post('telephone');
            $email = post('email');
            $cnss_affiliation = post('cnss_affiliation');

            if ($nom === '') {
                throw new RuntimeException(_t('Le nom de la société est obligatoire.'));
            }

            $stmt = $pdo->prepare('INSERT INTO societes (nom, adresse, telephone, email, cnss_affiliation) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$nom, $adresse, $telephone, $email, $cnss_affiliation]);
            setFlash('success', _t('Société ajoutée avec succès.'));
        }

        if ($action === 'edit_societe') {
            $id = (int) post('id');
            $nom = post('nom');
            $adresse = post('adresse');
            $telephone = post('telephone');
            $email = post('email');
            $cnss_affiliation = post('cnss_affiliation');

            if ($nom === '' || $id <= 0) {
                throw new RuntimeException(_t('Données invalides.'));
            }

            $stmt = $pdo->prepare('UPDATE societes SET nom = ?, adresse = ?, telephone = ?, email = ?, cnss_affiliation = ? WHERE id = ?');
            $stmt->execute([$nom, $adresse, $telephone, $email, $cnss_affiliation, $id]);
            setFlash('success', _t('Société modifiée avec succès.'));
        }

        if ($action === 'delete_societe') {
            $id = (int) post('id');
            if ($id <= 0) {
                throw new RuntimeException(_t('Société invalide.'));
            }
            $stmt = $pdo->prepare('DELETE FROM societes WHERE id = ?');
            $stmt->execute([$id]);
            setFlash('success', _t('Société supprimée.'));
        }

        if ($action === 'add_admin') {
            $societeId = (int) post('societe_id');
            $nom = post('admin_nom');
            $login = post('admin_login');
            $password = post('admin_password');

            if ($societeId <= 0 || $nom === '' || $login === '' || $password === '') {
                throw new RuntimeException(_t('Tous les champs admin sont obligatoires.'));
            }

            $stmt = $pdo->prepare('SELECT id FROM admins WHERE login = ?');
            $stmt->execute([$login]);
            if ($stmt->fetch()) {
                throw new RuntimeException('Ce login admin existe déjà.');
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare('INSERT INTO admins (societe_id, nom, login, password) VALUES (?, ?, ?, ?)');
            $stmt->execute([$societeId, $nom, $login, $hash]);
            setFlash('success', 'Administrateur de société créé avec succès.');
        }

        if ($action === 'edit_admin') {
            $adminId = (int) post('admin_id');
            $nom = post('admin_nom');
            $login = post('admin_login');
            $password = post('admin_password');

            if ($adminId <= 0 || $nom === '' || $login === '') {
                throw new RuntimeException('Le nom et le login sont obligatoires.');
            }

            $stmt = $pdo->prepare('SELECT id FROM admins WHERE login = ? AND id != ?');
            $stmt->execute([$login, $adminId]);
            if ($stmt->fetch()) {
                throw new RuntimeException('Ce login admin existe déjà.');
            }

            if ($password !== '') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare('UPDATE admins SET nom = ?, login = ?, password = ? WHERE id = ?');
                $stmt->execute([$nom, $login, $hash, $adminId]);
            } else {
                $stmt = $pdo->prepare('UPDATE admins SET nom = ?, login = ? WHERE id = ?');
                $stmt->execute([$nom, $login, $adminId]);
            }
            setFlash('success', 'Administrateur de société modifié avec succès.');
        }

        if ($action === 'delete_admin') {
            $adminId = (int) post('admin_id');
            if ($adminId <= 0) {
                throw new RuntimeException('Administrateur invalide.');
            }
            $stmt = $pdo->prepare('DELETE FROM admins WHERE id = ?');
            $stmt->execute([$adminId]);
            setFlash('success', 'Administrateur supprimé.');
        }
    } catch (Throwable $e) {
        setFlash('danger', $e->getMessage());
    }

    redirect(BASE_URL . '/societes.php');
}

$societes = $pdo->query('SELECT s.*, (SELECT COUNT(*) FROM admins a WHERE a.societe_id = s.id) AS nb_admins,
    (SELECT COUNT(*) FROM employes e WHERE e.societe_id = s.id) AS nb_employes
    FROM societes s ORDER BY s.nom ASC')->fetchAll();

$admins = $pdo->query('SELECT a.*, s.nom AS societe_nom FROM admins a
    INNER JOIN societes s ON s.id = a.societe_id ORDER BY a.nom ASC')->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<h1 class="page-title">Gestion des Sociétés</h1>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="bi bi-building-add"></i><?= e(_t('Ajouter une société')) ?></h5>
            </div>
            <div class="card-body">
                <form method="post">
                    <input type="hidden" name="action" value="add_societe">
                    <div class="mb-3">
                        <label class="form-label">Nom société *</label>
                        <input type="text" name="nom" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= e(_t('Adresse')) ?></label>
                        <textarea name="adresse" class="form-control" rows="2"></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= e(_t('Téléphone')) ?></label>
                        <input type="text" name="telephone" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= e(_t('Email')) ?></label>
                        <input type="email" name="email" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">N° Affiliation CNSS</label>
                        <input type="text" name="cnss_affiliation" class="form-control" placeholder="Ex: Affiliation de la société">
                    </div>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-plus-lg"></i><?= e(_t('Enregistrer')) ?></button>
                </form>
            </div>
        </div>

        <div class="card shadow-sm mt-4">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="bi bi-person-plus"></i> Créer Admin Société</h5>
            </div>
            <div class="card-body">
                <form method="post">
                    <input type="hidden" name="action" value="add_admin">
                    <div class="mb-3">
                        <label class="form-label">Société *</label>
                        <select name="societe_id" class="form-select" required>
                            <option value="">-- Choisir --</option>
                            <?php foreach ($societes as $s): ?>
                                <option value="<?= (int) $s['id'] ?>"><?= e($s['nom']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Nom *</label>
                        <input type="text" name="admin_nom" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Login *</label>
                        <input type="text" name="admin_login" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Mot de passe *</label>
                        <div class="input-group">
                            <input type="password" name="admin_password" id="admin_password_add" class="form-control" required>
                            <button class="btn btn-outline-secondary" type="button" onclick="togglePasswordVisibility('admin_password_add')">
                                <i class="bi bi-eye" id="toggle_admin_password_add"></i>
                            </button>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-success w-100">
                        <i class="bi bi-shield-lock"></i> Créer l'admin
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="bi bi-list-ul"></i> Liste des sociétés</h5>
            </div>
            <div class="card-body table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Nom / Affiliation</th>
                            <th>Contact</th>
                            <th>Stats</th>
                            <th><?= e(_t('Actions')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($societes)): ?>
                            <tr><td colspan="4" class="text-center text-muted">Aucune société</td></tr>
                        <?php else: ?>
                            <?php foreach ($societes as $s): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($s['nom']) ?></strong>
                                        <?php if (($s['statut'] ?? 'actif') === 'bloque'): ?>
                                            <span class="badge bg-danger ms-1"><i class="bi bi-lock-fill"></i><?= e(_t('Bloqué')) ?></span>
                                        <?php else: ?>
                                            <span class="badge bg-success ms-1"><i class="bi bi-shield-check"></i><?= e(_t('Actif')) ?></span>
                                        <?php endif; ?>
                                        <br>
                                        <small class="text-muted"><?= e($s['adresse'] ?? '') ?></small><br>
                                        <small class="text-info">CNSS: <?= e($s['cnss_affiliation'] ?? 'Non configuré') ?></small>
                                    </td>
                                    <td>
                                        <?= e($s['telephone'] ?? '') ?><br>
                                        <?= e($s['email'] ?? '') ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-primary"><?= (int) $s['nb_admins'] ?> admins</span>
                                        <span class="badge bg-secondary"><?= (int) $s['nb_employes'] ?> employés</span>
                                    </td>
                                    <td>
                                        <form method="post" class="d-inline" onsubmit="return confirm('<?= ($s['statut'] ?? 'actif') === 'bloque' ? 'Activer cette société ?' : 'Bloquer cette société ?' ?>');">
                                            <input type="hidden" name="action" value="toggle_status">
                                            <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                                            <?php if (($s['statut'] ?? 'actif') === 'bloque'): ?>
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Activer la société (Débloquer)">
                                                    <i class="bi bi-lock-fill"></i>
                                                </button>
                                            <?php else: ?>
                                                <button type="submit" class="btn btn-sm btn-outline-success" title="Bloquer la société (Verrouiller)">
                                                    <i class="bi bi-unlock-fill"></i>
                                                </button>
                                            <?php endif; ?>
                                        </form>
                                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editModal<?= (int) $s['id'] ?>">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <form method="post" class="d-inline" onsubmit="return confirm('Supprimer cette société ?');">
                                            <input type="hidden" name="action" value="delete_societe">
                                            <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>

                                <div class="modal fade" id="editModal<?= (int) $s['id'] ?>" tabindex="-1">
                                    <div class="modal-dialog">
                                        <div class="modal-content">
                                            <form method="post">
                                                <input type="hidden" name="action" value="edit_societe">
                                                <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                                                <div class="modal-header">
                                                    <h5 class="modal-title"><?= e(_t('Modifier')) ?><?= e($s['nom']) ?></h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <div class="mb-3">
                                                        <label class="form-label"><?= e(_t('Nom')) ?></label>
                                                        <input type="text" name="nom" class="form-control" value="<?= e($s['nom']) ?>" required>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label"><?= e(_t('Adresse')) ?></label>
                                                        <textarea name="adresse" class="form-control" rows="2"><?= e($s['adresse'] ?? '') ?></textarea>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label"><?= e(_t('Téléphone')) ?></label>
                                                        <input type="text" name="telephone" class="form-control" value="<?= e($s['telephone'] ?? '') ?>">
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label"><?= e(_t('Email')) ?></label>
                                                        <input type="email" name="email" class="form-control" value="<?= e($s['email'] ?? '') ?>">
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label">N° Affiliation CNSS</label>
                                                        <input type="text" name="cnss_affiliation" class="form-control" value="<?= e($s['cnss_affiliation'] ?? '') ?>">
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= e(_t('Annuler')) ?></button>
                                                    <button type="submit" class="btn btn-primary"><?= e(_t('Enregistrer')) ?></button>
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

        <div class="card shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="bi bi-shield-check"></i> Administrateurs de société</h5>
            </div>
            <div class="card-body table-responsive">
                <table class="table table-striped align-middle">
                    <thead>
                        <tr>
                            <th><?= e(_t('Nom')) ?></th>
                            <th>Login</th>
                            <th>Société</th>
                            <th><?= e(_t('Actions')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($admins)): ?>
                            <tr><td colspan="4" class="text-center text-muted">Aucun admin</td></tr>
                        <?php else: ?>
                            <?php foreach ($admins as $a): ?>
                                <tr>
                                    <td><?= e($a['nom']) ?></td>
                                    <td><?= e($a['login']) ?></td>
                                    <td><?= e($a['societe_nom']) ?></td>
                                    <td>
                                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editAdminModal<?= (int) $a['id'] ?>">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <form method="post" class="d-inline" onsubmit="return confirm('Supprimer cet administrateur ?');">
                                            <input type="hidden" name="action" value="delete_admin">
                                            <input type="hidden" name="admin_id" value="<?= (int) $a['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>

                                <!-- Edit Admin Modal -->
                                <div class="modal fade" id="editAdminModal<?= (int) $a['id'] ?>" tabindex="-1">
                                    <div class="modal-dialog">
                                        <div class="modal-content">
                                            <form method="post">
                                                <input type="hidden" name="action" value="edit_admin">
                                                <input type="hidden" name="admin_id" value="<?= (int) $a['id'] ?>">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Modifier Admin - <?= e($a['nom']) ?></h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <div class="mb-3">
                                                        <label class="form-label"><?= e(_t('Nom')) ?></label>
                                                        <input type="text" name="admin_nom" class="form-control" value="<?= e($a['nom']) ?>" required>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label">Login</label>
                                                        <input type="text" name="admin_login" class="form-control" value="<?= e($a['login']) ?>" required>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label class="form-label">Nouveau mot de passe (optionnel)</label>
                                                        <div class="input-group">
                                                            <input type="password" name="admin_password" id="admin_password_edit<?= (int) $a['id'] ?>" class="form-control" placeholder="Laisser vide pour ne pas modifier">
                                                            <button class="btn btn-outline-secondary" type="button" onclick="togglePasswordVisibility('admin_password_edit<?= (int) $a['id'] ?>')">
                                                                <i class="bi bi-eye" id="toggle_admin_password_edit<?= (int) $a['id'] ?>"></i>
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= e(_t('Annuler')) ?></button>
                                                    <button type="submit" class="btn btn-primary"><?= e(_t('Enregistrer')) ?></button>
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
