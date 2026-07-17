<?php declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

startSession();

if (isset($_GET['lang'])) {
    $l = strtolower(trim($_GET['lang']));
    if (in_array($l, ['fr', 'ar'], true)) {
        $_SESSION['lang'] = $l;
        setcookie('lang', $l, time() + 30 * 86400, BASE_URL, '', false, true);
    }
}

// Redirect back to referring page or default to dashboard
$referer = $_SERVER['HTTP_REFERER'] ?? '';
if ($referer && strpos($referer, BASE_URL) === 0) {
    // Remove lang parameter from referer if present
    $referer = preg_replace('/[?&]lang=[^&]*/', '', $referer);
    $referer = str_replace(['?&', '&?'], '?', $referer);
    header('Location: ' . $referer);
} else {
    header('Location: ' . BASE_URL . '/index.php');
}
exit;
