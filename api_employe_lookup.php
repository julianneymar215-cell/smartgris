<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Non authentifié']);
    exit;
}

$user = currentUser();
$role = $user['role'] ?? $user['type'] ?? '';
if (!in_array($role, ['pointeur'], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Accès refusé']);
    exit;
}

$societeId = societeIdOrFail();
$pdo = getPDO();

$badge = get('badge');
$matricule = get('matricule');
$qr = get('qr');

if ($qr !== '') {
    $parsed = parseEmployeQrData($qr);
    if ($parsed !== null) {
        if ((int) $parsed['societe_id'] !== $societeId) {
            echo json_encode(['success' => false, 'message' => 'Ce badge appartient à une autre société.']);
            exit;
        }
        $matricule = $parsed['matricule'];
        $badge = '';
    } elseif (str_contains($qr, '|')) {
        $parts = explode('|', $qr, 2);
        $matricule = trim($parts[0]);
    } else {
        $badge = trim($qr);
    }
}

$search = $badge !== '' ? $badge : $matricule;

if ($search === '') {
    echo json_encode(['success' => false, 'message' => 'Badge ou matricule requis.']);
    exit;
}

$stmt = $pdo->prepare('SELECT id, nom, prenom, matricule, numero_badge, poste, photo,
    COALESCE(salaire_horaire, salaire, 0) AS salaire_horaire
    FROM employes
    WHERE societe_id = ? AND (numero_badge = ? OR matricule = ?)
    LIMIT 1');
$stmt->execute([$societeId, $search, $search]);
$emp = $stmt->fetch();

if (!$emp) {
    echo json_encode(['success' => false, 'message' => 'Employé introuvable pour ce badge.']);
    exit;
}

$photoUrl = !empty($emp['photo']) ? UPLOAD_URL . $emp['photo'] : '';

echo json_encode([
    'success' => true,
    'employe' => [
        'id'             => (int) $emp['id'],
        'nom'            => $emp['nom'],
        'prenom'         => $emp['prenom'],
        'matricule'      => $emp['matricule'],
        'numero_badge'   => $emp['numero_badge'] ?? $emp['matricule'],
        'poste'          => $emp['poste'],
        'photo_url'      => $photoUrl,
        'salaire_horaire'=> (float) $emp['salaire_horaire'],
    ],
]);
