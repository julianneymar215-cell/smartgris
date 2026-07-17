<?php declare(strict_types=1);

require_once __DIR__ . '/config.php';

function getPDO(): PDO
{
    static $pdo = null;

    if ($pdo !== null) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    if (defined('PDO::MYSQL_ATTR_CONNECT_TIMEOUT')) {
        $options[PDO::MYSQL_ATTR_CONNECT_TIMEOUT] = 5;
    }

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        $code = (int) ($e->errorInfo[1] ?? 0);

        if ($code === 1049) {
            throw new RuntimeException(
                'La base de données "' . DB_NAME . '" n\'existe pas. Importez le fichier sql/gestion_societe.sql via phpMyAdmin.'
            );
        }

        if ($code === 2002 || $code === 2003 || str_contains($e->getMessage(), 'Connection refused')) {
            throw new RuntimeException(
                'MySQL ne répond pas. Démarrez MySQL dans le panneau XAMPP, puis réessayez.'
            );
        }

        throw new RuntimeException('Erreur de connexion MySQL : ' . $e->getMessage());
    }

    return $pdo;
}

function dbAvailable(): bool
{
    try {
        getPDO();
        return true;
    } catch (Throwable) {
        return false;
    }
}
