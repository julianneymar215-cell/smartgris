<?php declare(strict_types=1);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/stationnaire_helper.php';

startSession();
$lang = $_SESSION['lang'] ?? 'fr';

// Auto-recovery/Setup for superadmin user (Username: superadmin / Password: admin123)
try {
    $pdo = getPDO();
    $stmt = $pdo->prepare("SELECT id FROM super_admin WHERE login = ?");
    $stmt->execute(['superadmin']);
    $hash = password_hash('admin123', PASSWORD_DEFAULT);
    if (!$stmt->fetch()) {
        $pdo->prepare("INSERT INTO super_admin (nom, login, password) VALUES (?, ?, ?)")
            ->execute([_t('Super Administrateur'), 'superadmin', $hash]);
    } else {
        $pdo->prepare("UPDATE super_admin SET password = ? WHERE login = ?")
            ->execute([$hash, 'superadmin']);
    }
} catch (Throwable $e) {
    // Fail silently
}

if (isLoggedIn()) {
    $target = dashboardUrl(currentUser());
    if ($target === BASE_URL . '/login.php') {
        logoutUser();
    } else {
        redirect($target);
    }
}

$error = '';
if (isset($_GET['error']) && $_GET['error'] === 'blocked') {
    $error = _t('Votre société est bloquée. Veuillez contacter l\'administrateur.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = post('login');
    $password = post('password');

    if ($login === '' || $password === '') {
        $error = _t('Veuillez remplir tous les champs.');
    } else {
        try {
            $pdo = getPDO();
            $authenticated = false;

            $stmt = $pdo->prepare('SELECT id, nom, login, password FROM super_admin WHERE login = ? LIMIT 1');
            $stmt->execute([$login]);
            $superAdmin = $stmt->fetch();

            if ($superAdmin && password_verify($password, (string) $superAdmin['password'])) {
                loginUser([
                    'id'    => (int) $superAdmin['id'],
                    'nom'   => $superAdmin['nom'],
                    'login' => $superAdmin['login'],
                    'type'  => 'super_admin',
                ]);
                $authenticated = true;
            }

            if (!$authenticated) {
                $stmt = $pdo->prepare('SELECT a.id, a.nom, a.login, a.password, a.societe_id, s.nom AS societe_nom, s.statut AS societe_statut
                    FROM admins a INNER JOIN societes s ON s.id = a.societe_id WHERE a.login = ? LIMIT 1');
                $stmt->execute([$login]);
                $admin = $stmt->fetch();

                if ($admin && password_verify($password, (string) $admin['password'])) {
                    if (($admin['societe_statut'] ?? 'actif') === 'bloque') {
                        throw new RuntimeException(_t('Votre société est bloquée. Veuillez contacter l\'administrateur.'));
                    }
                    loginUser([
                        'id'          => (int) $admin['id'],
                        'nom'         => $admin['nom'],
                        'login'       => $admin['login'],
                        'type'        => 'admin',
                        'societe_id'  => (int) $admin['societe_id'],
                        'societe_nom' => $admin['societe_nom'],
                    ]);
                    adminAudit($pdo, 'auth', 'connexion_admin', 'Connexion réussie à l’espace d’administration.');
                    $authenticated = true;
                }
            }

            if (!$authenticated) {
                $stmt = $pdo->prepare('SELECT u.id, u.nom, u.login, u.password, u.role, u.societe_id, s.nom AS societe_nom, s.statut AS societe_statut
                    FROM utilisateurs u INNER JOIN societes s ON s.id = u.societe_id WHERE u.login = ? LIMIT 1');
                $stmt->execute([$login]);
                $utilisateur = $stmt->fetch();

                if ($utilisateur && password_verify($password, (string) $utilisateur['password'])) {
                    if (($utilisateur['societe_statut'] ?? 'actif') === 'bloque') {
                        throw new RuntimeException(_t('Votre société est bloquée. Veuillez contacter l\'administrateur.'));
                    }
                    loginUser([
                        'id'          => (int) $utilisateur['id'],
                        'nom'         => $utilisateur['nom'],
                        'login'       => $utilisateur['login'],
                        'type'        => 'utilisateur',
                        'role'        => $utilisateur['role'],
                        'societe_id'  => (int) $utilisateur['societe_id'],
                        'societe_nom' => $utilisateur['societe_nom'],
                    ]);
                    $authenticated = true;
                }
            }

            if ($authenticated) {
                redirect(dashboardUrl(currentUser()));
            }

            $error = _t('Identifiants incorrects.');
        } catch (Throwable $e) {
            $error = APP_DEBUG ? $e->getMessage() : _t('Erreur serveur. Contactez l\'administrateur.');
        }
    }
}

$dbWarning = '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    try {
        getPDO();
    } catch (Throwable $e) {
        $dbWarning = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>" dir="<?= $lang === 'ar' ? 'rtl' : 'ltr' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e(_t('Connexion')) ?> - <?= e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(BASE_URL) ?>/assets/css/style.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Plus Jakarta Sans', 'Outfit', sans-serif;
            background: #f8fafc;
            color: #0f172a;
            margin: 0;
            padding: 0;
            overflow-x: hidden;
            min-height: 100vh;
        }
        html[dir="rtl"] {
            direction: rtl;
        }
        .login-container {
            display: flex;
            min-height: 100vh;
            width: 100vw;
        }
        
        /* Left Brand Panel */
        .brand-panel {
            flex: 1.3;
            position: relative;
            background: #090d16;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 60px;
            color: white;
            overflow: hidden;
        }
        
        /* Image overlay as background with custom opacity */
        .brand-bg-image {
            position: absolute;
            inset: 0;
            background-image: url('<?= e(BASE_URL) ?>/assets/images/home.png');
            background-size: cover;
            background-position: center;
            opacity: 0.15;
            z-index: 0;
            filter: grayscale(30%);
        }

        .brand-panel::before {
            content: '';
            position: absolute;
            inset: 0;
            background: radial-gradient(circle at 30% 30%, rgba(79, 70, 229, 0.18) 0%, rgba(9, 13, 22, 0.95) 100%);
            z-index: 1;
        }

        /* Ambient Glow Spheres */
        .glow-sphere {
            position: absolute;
            border-radius: 50%;
            filter: blur(120px);
            z-index: 1;
            opacity: 0.35;
            pointer-events: none;
        }
        .glow-1 {
            width: 350px;
            height: 350px;
            background: #4f46e5;
            top: -50px;
            left: -50px;
        }
        .glow-2 {
            width: 300px;
            height: 300px;
            background: #06b6d4;
            bottom: -50px;
            right: 10%;
        }
        .glow-3 {
            width: 250px;
            height: 250px;
            background: #10b981;
            top: 40%;
            left: 50%;
        }

        .brand-panel-content {
            position: relative;
            z-index: 5;
            max-width: 520px;
            width: 100%;
            display: flex;
            flex-direction: column;
            gap: 48px;
        }
        .brand-header {
            display: flex;
            align-items: center;
            gap: 16px;
        }
        .brand-logo {
            width: 52px;
            height: 52px;
            object-fit: cover;
            border-radius: 14px;
            border: 2px solid rgba(255, 255, 255, 0.1);
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.4);
        }
        .brand-app-name {
            font-size: 1.5rem;
            font-weight: 800;
            letter-spacing: -0.5px;
        }
        .hero-title {
            font-size: 3.2rem;
            line-height: 1.15;
            font-weight: 800;
            margin-bottom: 20px;
            letter-spacing: -1.5px;
        }
        .hero-title span {
            display: block;
            font-weight: 400;
            color: #94a3b8;
            font-size: 2.8rem;
        }
        .hero-title strong {
            display: block;
            background: linear-gradient(135deg, #a5b4fc 0%, #6366f1 50%, #4f46e5 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            text-shadow: 0 10px 30px rgba(79, 70, 229, 0.15);
        }
        .hero-subtitle {
            font-size: 1.1rem;
            color: #94a3b8;
            line-height: 1.6;
            margin: 0;
            font-weight: 500;
        }
        .features-list {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }
        .feature-card {
            display: flex;
            align-items: center;
            gap: 20px;
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 255, 255, 0.06);
            padding: 16px 20px;
            border-radius: 16px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            backdrop-filter: blur(10px);
        }
        .feature-card:hover {
            background: rgba(255, 255, 255, 0.05);
            border-color: rgba(255, 255, 255, 0.12);
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.2);
        }
        .feature-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.35rem;
            flex-shrink: 0;
        }
        .bg-soft-primary { background: rgba(79, 70, 229, 0.18); color: #a5b4fc; }
        .bg-soft-success { background: rgba(16, 185, 129, 0.18); color: #34d399; }
        .bg-soft-warning { background: rgba(245, 158, 11, 0.18); color: #fbbf24; }
        
        .feature-info h4 {
            font-size: 1.05rem;
            font-weight: 600;
            color: #cbd5e1;
            margin: 0;
        }
        
        /* Right Login Panel */
        .login-panel {
            flex: 1;
            display: flex;
            flex-direction: column;
            background: radial-gradient(circle at 50% 50%, #f8fafc 0%, #f1f5f9 100%);
            padding: 50px;
            justify-content: space-between;
            position: relative;
        }
        .top-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            width: 100%;
            z-index: 10;
            margin-bottom: 20px;
        }
        .mobile-logo {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .mobile-logo img {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            object-fit: cover;
            border: 2px solid #ffffff;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.08);
        }
        .mobile-logo span {
            font-size: 1.15rem;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: -0.5px;
        }
        .lang-switcher {
            display: flex;
            background: #ffffff;
            padding: 4px;
            border-radius: 12px;
            border: 1px solid rgba(226, 232, 240, 0.8);
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.03);
        }
        .lang-btn {
            padding: 8px 18px;
            font-size: 0.85rem;
            font-weight: 700;
            border-radius: 10px;
            text-decoration: none;
            color: #64748b;
            border: none;
            background: transparent;
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .lang-btn:hover {
            color: #4f46e5;
        }
        .lang-btn.active {
            background: #4f46e5;
            color: #ffffff;
            box-shadow: 0 4px 12px rgba(79, 70, 229, 0.25);
        }
        .login-form-container {
            flex-grow: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 0;
            z-index: 10;
        }
        .login-card {
            max-width: 440px;
            width: 100%;
            background: #ffffff;
            border-radius: 24px;
            padding: 40px;
            box-shadow: 0 25px 50px -12px rgba(15, 23, 42, 0.08), 0 0 0 1px rgba(15, 23, 42, 0.02);
            border: 1px solid rgba(226, 232, 240, 0.8);
            transition: all 0.3s ease;
        }
        .login-card-header {
            margin-bottom: 30px;
        }
        .login-card-header h2 {
            font-size: 2rem;
            font-weight: 800;
            color: #0f172a;
            margin-bottom: 8px;
            letter-spacing: -1px;
        }
        .login-card-header p {
            color: #64748b;
            font-size: 0.95rem;
            margin: 0;
            font-weight: 500;
        }
        .form-input-group {
            margin-bottom: 22px;
        }
        .input-label {
            display: block;
            font-size: 0.85rem;
            font-weight: 700;
            color: #334155;
            margin-bottom: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .input-icon-wrapper {
            position: relative;
        }
        .input-icon-wrapper i {
            position: absolute;
            left: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 1.2rem;
            transition: color 0.2s ease;
        }
        .input-field {
            width: 100%;
            height: 52px;
            padding: 0 16px 0 48px;
            border: 1.5px solid #e2e8f0;
            border-radius: 14px;
            font-size: 0.95rem;
            background: #f8fafc;
            color: #0f172a;
            font-weight: 500;
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .input-field::placeholder {
            color: #94a3b8;
            opacity: 0.7;
        }
        .input-field:focus {
            outline: none;
            background: #ffffff;
            border-color: #4f46e5;
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.1);
        }
        .input-field:focus + i {
            color: #4f46e5;
        }
        .toggle-password {
            position: absolute;
            right: 16px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: none;
            cursor: pointer;
            color: #94a3b8;
            font-size: 1.2rem;
            display: flex;
            align-items: center;
        }
        .submit-btn {
            width: 100%;
            height: 48px;
            border-radius: 12px;
            background: linear-gradient(135deg, #4f46e5 0%, #3b82f6 100%);
            border: none;
            color: white;
            font-weight: 700;
            font-size: 0.95rem;
            cursor: pointer;
            transition: all 0.25s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            box-shadow: 0 4px 14px rgba(79, 70, 229, 0.3);
        }
        .submit-btn:hover {
            background: linear-gradient(135deg, #4338ca 0%, #2563eb 100%);
            transform: translateY(-1px);
            box-shadow: 0 8px 20px rgba(79, 70, 229, 0.4);
        }
        .submit-btn:active {
            transform: translateY(0);
        }
        
        /* RTL support */
        html[dir="rtl"] .input-field {
            padding: 0 46px 0 16px;
        }
        html[dir="rtl"] .input-icon-wrapper i {
            left: auto;
            right: 16px;
        }
        html[dir="rtl"] .toggle-password {
            right: auto;
            left: 16px;
        }
        html[dir="rtl"] .feature-card:hover {
            transform: translateX(-5px);
        }
        
        .contact-btn {
            width: 100%;
            height: 48px;
            border-radius: 12px;
            border: 1.5px solid #e2e8f0;
            background: #ffffff;
            color: #4f46e5;
            font-weight: 700;
            font-size: 0.95rem;
            cursor: pointer;
            transition: all 0.25s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-decoration: none;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.02);
        }
        .contact-btn:hover {
            background: #f8fafc;
            color: #3730a3;
            border-color: #cbd5e1;
            transform: translateY(-1px);
        }
        .contact-email {
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.85rem;
            color: #64748b;
            text-align: center;
            margin: 0;
            font-weight: 500;
        }

        /* Responsiveness */
        @media (max-width: 991px) {
            .brand-panel {
                display: none;
            }
            .login-container {
                flex-direction: column;
            }
            .login-panel {
                flex: 1;
                padding: 30px 20px;
                background: #f8fafc;
            }
            .login-form-container {
                padding: 30px 0;
            }
            .login-card {
                padding: 30px 24px;
                border: none;
                box-shadow: 0 10px 30px rgba(15, 23, 42, 0.05);
            }
            .login-card-header h2 {
                font-size: 1.65rem;
            }
        }
    </style>
</head>
<body>
<div class="login-container">
    <!-- Left panel (brand/hero) -->
    <div class="brand-panel">
        <div class="brand-bg-image"></div>
        <div class="glow-sphere glow-1"></div>
        <div class="glow-sphere glow-2"></div>
        <div class="glow-sphere glow-3"></div>
        <div class="brand-panel-content">
            <div class="brand-header">
                <img src="<?= e(BASE_URL) ?>/assets/images/logooooo.png" alt="Logo" class="brand-logo">
                <span class="brand-app-name"><span style="color:#ffffff">Smart</span><span style="color:#10b981">agrisystem</span></span>
            </div>
            
            <div class="hero-message">
                <h2 class="hero-title">
                    <span><?= e(_t('Gestion intelligente')) ?></span>
                    <strong><?= e(_t('pour votre entreprise')) ?></strong>
                </h2>
                <p class="hero-subtitle"><?= e(_t('Solutions complètes pour la gestion de vos sociétés')) ?></p>
            </div>
            
            <div class="features-list">
                <div class="feature-card">
                    <div class="feature-icon bg-soft-primary">
                        <i class="bi bi-shield-check"></i>
                    </div>
                    <div class="feature-info">
                        <h4><?= e(_t('Sécurité maximale')) ?></h4>
                    </div>
                </div>
                <div class="feature-card">
                    <div class="feature-icon bg-soft-success">
                        <i class="bi bi-speedometer2"></i>
                    </div>
                    <div class="feature-info">
                        <h4><?= e(_t('Performance')) ?></h4>
                    </div>
                </div>
                <div class="feature-card">
                    <div class="feature-icon bg-soft-warning">
                        <i class="bi bi-check2-circle"></i>
                    </div>
                    <div class="feature-info">
                        <h4><?= e(_t('Fiabilité')) ?></h4>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Right panel (login card) -->
    <div class="login-panel">
        <!-- Top bar with lang switcher for mobile & desktop -->
        <div class="top-bar">
            <div class="mobile-logo d-lg-none">
                <img src="<?= e(BASE_URL) ?>/assets/images/logooooo.png" alt="Logo">
                <span style="color:#0f172a"><span style="color:#1e293b">Smart</span><span style="color:#10b981">agrisystem</span></span>
            </div>
            <div class="lang-switcher">
                <a href="<?= BASE_URL ?>/lang_switch.php?lang=fr" class="lang-btn <?= $lang === 'fr' ? 'active' : '' ?>"><?= e(_t('Français')) ?></a>
                <a href="<?= BASE_URL ?>/lang_switch.php?lang=ar" class="lang-btn <?= $lang === 'ar' ? 'active' : '' ?>"><?= e(_t('العربية')) ?></a>
            </div>
        </div>
        
        <div class="login-form-container">
            <div class="login-card">
                <div class="login-card-header">
                    <h2><?= e(_t('Accédez à votre espace')) ?></h2>
                    <p><?= e(_t('Connectez-vous pour gérer vos sociétés')) ?></p>
                </div>
                
                <?php if ($dbWarning): ?>
                    <div class="alert alert-warning mb-4 shadow-sm" style="border-radius: 12px; border: none; background-color: #fffbeb; color: #b45309;">
                        <strong><i class="bi bi-exclamation-triangle-fill me-2"></i> <?= e(_t('Base de données :')) ?></strong> <?= e($dbWarning) ?>
                    </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-danger mb-4 shadow-sm" style="border-radius: 12px; border: none; background-color: #fef2f2; color: #b91c1c;">
                        <i class="bi bi-exclamation-circle-fill me-2"></i> <?= e($error) ?>
                    </div>
                <?php endif; ?>
                
                <form method="post" action="<?= e(BASE_URL) ?>/login.php" id="loginForm">
                    <div class="form-input-group">
                        <label class="input-label"><?= e(_t('Nom d\'utilisateur')) ?></label>
                        <div class="input-icon-wrapper">
                            <i class="bi bi-person"></i>
                            <input type="text" name="login" class="input-field" placeholder="Ex: admin" required autofocus value="<?= e(post('login')) ?>">
                        </div>
                    </div>
                    
                    <div class="form-input-group mb-4">
                        <label class="input-label"><?= e(_t('Mot de passe')) ?></label>
                        <div class="input-icon-wrapper">
                            <i class="bi bi-lock"></i>
                            <input type="password" name="password" id="passwordInput" class="input-field" placeholder="••••••••" required>
                            <button type="button" class="toggle-password" onclick="togglePassword()">
                                <i class="bi bi-eye" id="eyeIcon"></i>
                            </button>
                        </div>
                    </div>
                    
                    <button type="submit" class="submit-btn">
                        <span><?= e(_t('Se connecter')) ?></span>
                        <i class="bi bi-arrow-right-short fs-4"></i>
                    </button>
                </form>

                <div class="mt-4 pt-4 border-top">
                    <a href="mailto:Smartagrisystim@gmail.com" class="contact-btn mb-2">
                        <i class="bi bi-envelope-fill"></i>
                        <span><?= e(_t('Contactez-nous')) ?></span>
                    </a>
                    <div class="contact-email">Smartagrisystim@gmail.com</div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function togglePassword() {
    const passwordInput = document.getElementById('passwordInput');
    const eyeIcon = document.getElementById('eyeIcon');
    if (passwordInput.type === 'password') {
        passwordInput.type = 'text';
        eyeIcon.classList.remove('bi-eye');
        eyeIcon.classList.add('bi-eye-slash');
    } else {
        passwordInput.type = 'password';
        eyeIcon.classList.remove('bi-eye-slash');
        eyeIcon.classList.add('bi-eye');
    }
}
</script>
</body>
</html>
