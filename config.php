<?php
// ============================================
// CONFIGURATION BASE DE DONNÉES
// ============================================
define('DB_HOST', 'localhost');
define('DB_USER', 'root');          // ← Votre utilisateur MySQL
define('DB_PASS', '');              // ← Votre mot de passe MySQL
define('DB_NAME', 'hotel_reservation');
define('DB_CHARSET', 'utf8mb4');

define('SITE_NAME', 'Hôtel Le Grand Luxe');
define('DEVISE', 'FCFA');

// Clé secrète pour créer un compte Administrateur
// Changez cette valeur avant de déployer !
define('ADMIN_SECRET_KEY', 'hotel-admin-2024');

// Session sécurisée
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    session_start();
}

// ============================================
// CONNEXION PDO
// ============================================
function getDB() {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            die('<div style="font-family:Arial;background:#fee;padding:20px;border:2px solid red;max-width:600px;margin:40px auto">
                <h3>❌ Erreur de connexion à la base de données</h3>
                <p><strong>Message :</strong> ' . htmlspecialchars($e->getMessage()) . '</p>
                <p>Vérifiez les paramètres dans <code>includes/config.php</code></p>
                <p>Puis exécutez <a href="setup.php">setup.php</a></p>
            </div>');
        }
    }
    return $pdo;
}

// ============================================
// FONCTIONS UTILITAIRES
// ============================================
function isLoggedIn()  { return isset($_SESSION['user_id']); }
function isAdmin()     { return isset($_SESSION['role']) && $_SESSION['role'] === 'admin'; }

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: index.php?page=login');
        exit;
    }
}

function requireAdmin() {
    requireLogin();
    if (!isAdmin()) {
        header('Location: index.php?page=home&error=acces_refuse');
        exit;
    }
}

function generateReference() {
    return 'RES-' . strtoupper(substr(md5(uniqid(rand(), true)), 0, 8));
}

function clean($v) {
    return htmlspecialchars(strip_tags(trim((string)$v)), ENT_QUOTES, 'UTF-8');
}

function formatFCFA($montant) {
    return number_format((float)$montant, 0, ',', ' ') . ' FCFA';
}

function formatDate($d) {
    if (!$d) return '—';
    $dt = new DateTime($d);
    $mois = ['','Jan','Fév','Mar','Avr','Mai','Jun','Jul','Aoû','Sep','Oct','Nov','Déc'];
    return $dt->format('d') . ' ' . $mois[(int)$dt->format('m')] . ' ' . $dt->format('Y');
}

function redirect($url) {
    header('Location: ' . $url);
    exit;
}

function setFlash($type, $msg) {
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function getFlash() {
    if (isset($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}
