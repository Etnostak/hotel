<?php
require_once 'config.php';
require_once 'modules/blog.php';
require_once 'modules/shop.php';
require_once 'modules/rdv.php';
require_once 'modules/annonces.php';
require_once 'modules/hotel_avance.php';

// ============================================
// IMAGE D'UNE CHAMBRE (depuis BDD ou fallback)
// ============================================
function getChambreImage($image_url = '', $categorie = '') {
    if ($image_url) return $image_url;
    $fallbacks = [
        'Standard'   => 'https://images.unsplash.com/photo-1631049307264-da0ec9d70304?w=800&q=80',
        'Supérieure' => 'https://images.unsplash.com/photo-1566195992011-5f6b21e539aa?w=800&q=80',
        'Suite'      => 'https://images.unsplash.com/photo-1578683010236-d716f9a3f461?w=800&q=80',
        'Familiale'  => 'https://images.unsplash.com/photo-1611892440504-42a792e24d32?w=800&q=80',
        'Penthouse'  => 'https://images.unsplash.com/photo-1520250497591-112f2f40a3f4?w=800&q=80',
    ];
    return $fallbacks[$categorie] ?? 'https://images.unsplash.com/photo-1631049307264-da0ec9d70304?w=800&q=80';
}

// ✅ INITIALISATION DE LA DB TÔT (CORRECTION PRINCIPALE)
$db_ok = true;
$db = null;
try { $db = getDB(); } catch (Exception $e) { $db_ok = false; }

$page = clean($_GET['page'] ?? 'home');
$hotel_slug = clean($_GET['hotel'] ?? '');

$allowed_pages = [
    'home', 'hotels', 'chambres', 'login', 'logout', 'register',
    'dashboard', 'admin', 'reserver', 'annuler',
    // 📝 Blog
    'blog', 'blog_admin',
    // 🛍️ E-commerce
    'shop', 'shop_panier', 'shop_checkout', 'shop_commandes', 'shop_admin',
    // 📅 Rendez-vous
    'rdv', 'rdv_booking', 'rdv_mes_rdv', 'rdv_admin',
    // 📋 Annonces
    'annonces', 'annonce_detail', 'annonce_new', 'annonce_mes', 'annonces_admin',
    // 🏨 Hôtel avancé
    'facturation', 'gestion_clients', 'stats_avancees',
];
if (!in_array($page, $allowed_pages)) $page = 'home';

// Actions POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = clean($_POST['action'] ?? '');
    
    // LOGIN
    if ($action === 'login') {
        $email    = clean($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        if (!$email || !$password) {
            setFlash('error', 'Email et mot de passe requis.');
            redirect('index.php?page=login');
        }
        $db   = getDB();
        $stmt = $db->prepare("SELECT * FROM utilisateurs WHERE email = ? AND actif = 1 LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if (!$user) {
            setFlash('error', 'Email ou mot de passe incorrect.');
            redirect('index.php?page=login');
        }
        if (!password_verify($password, $user['mot_de_passe'])) {
            setFlash('error', 'Email ou mot de passe incorrect.');
            redirect('index.php?page=login');
        }
        $_SESSION['user_id']     = $user['id'];
        $_SESSION['user_nom']    = $user['nom'];
        $_SESSION['user_prenom'] = $user['prenom'];
        $_SESSION['user_email']  = $user['email'];
        $_SESSION['role']        = $user['role'];
        setFlash('success', 'Bienvenue, ' . $user['prenom'] . ' !');
        redirect($user['role'] === 'admin' ? 'index.php?page=admin' : 'index.php?page=dashboard');
    }
    
    // REGISTER
    if ($action === 'register') {
        $nom        = clean($_POST['nom'] ?? '');
        $prenom     = clean($_POST['prenom'] ?? '');
        $email      = clean($_POST['email'] ?? '');
        $telephone  = clean($_POST['telephone'] ?? '');
        $password   = $_POST['password'] ?? '';
        $confirm    = $_POST['confirm_password'] ?? '';
        $role       = ($_POST['role'] ?? 'user') === 'admin' ? 'admin' : 'user';
        $admin_key  = $_POST['admin_key'] ?? '';
        
        if (!$nom || !$prenom || !$email || !$password) {
            setFlash('error', 'Tous les champs obligatoires doivent être remplis.');
            redirect('index.php?page=register');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            setFlash('error', 'Adresse email invalide.');
            redirect('index.php?page=register');
        }
        if (strlen($password) < 6) {
            setFlash('error', 'Le mot de passe doit contenir au moins 6 caractères.');
            redirect('index.php?page=register');
        }
        if ($password !== $confirm) {
            setFlash('error', 'Les mots de passe ne correspondent pas.');
            redirect('index.php?page=register');
        }
        // Vérification clé admin
        if ($role === 'admin') {
            if (empty($admin_key)) {
                setFlash('error', 'La clé administrateur est requise pour créer un compte Admin.');
                redirect('index.php?page=register');
            }
            if ($admin_key !== ADMIN_SECRET_KEY) {
                setFlash('error', 'Clé administrateur incorrecte.');
                redirect('index.php?page=register');
            }
        }
        $db = getDB();
        $chk = $db->prepare("SELECT id FROM utilisateurs WHERE email = ?");
        $chk->execute([$email]);
        if ($chk->fetch()) {
            setFlash('error', 'Cet email est déjà utilisé.');
            redirect('index.php?page=register');
        }
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $db->prepare("INSERT INTO utilisateurs (nom, prenom, email, telephone, mot_de_passe, role) VALUES (?,?,?,?,?,?)");
        $stmt->execute([$nom, $prenom, $email, $telephone, $hash, $role]);
        $id = $db->lastInsertId();
        $_SESSION['user_id']     = $id;
        $_SESSION['user_nom']    = $nom;
        $_SESSION['user_prenom'] = $prenom;
        $_SESSION['user_email']  = $email;
        $_SESSION['role']        = $role;
        $label = $role === 'admin' ? 'Administrateur' : 'Client';
        setFlash('success', 'Compte ' . $label . ' créé avec succès ! Bienvenue, ' . $prenom . ' !');
        redirect($role === 'admin' ? 'index.php?page=admin' : 'index.php?page=dashboard');
    }
    
    // RÉSERVATION
    if ($action === 'reserver') {
        requireLogin();
        $chambre_id  = (int)($_POST['chambre_id'] ?? 0);
        $date_arr    = clean($_POST['date_arrivee'] ?? '');
        $date_dep    = clean($_POST['date_depart'] ?? '');
        $nb_pers     = (int)($_POST['nb_personnes'] ?? 1);
        $message     = clean($_POST['message'] ?? '');
        $hotel_slug_r = clean($_POST['hotel_slug'] ?? '');
        
        if (!$chambre_id || !$date_arr || !$date_dep) {
            setFlash('error', 'Veuillez remplir tous les champs.');
            redirect('index.php?page=hotels');
        }
        if (strtotime($date_arr) < strtotime('today')) {
            setFlash('error', 'La date d\'arrivée ne peut pas être dans le passé.');
            redirect('index.php?page=chambres&hotel=' . $hotel_slug_r);
        }
        if (strtotime($date_dep) <= strtotime($date_arr)) {
            setFlash('error', 'La date de départ doit être après la date d\'arrivée.');
            redirect('index.php?page=reserver&id=' . $chambre_id . '&hotel=' . $hotel_slug_r);
        }
        $db = getDB();
        $ch = $db->prepare("SELECT c.*, h.id AS hotel_id FROM chambres c JOIN hotels h ON c.hotel_id=h.id WHERE c.id = ? AND c.disponible = 1");
        $ch->execute([$chambre_id]);
        $chambre = $ch->fetch();
        if (!$chambre) {
            setFlash('error', 'Chambre introuvable ou indisponible.');
            redirect('index.php?page=hotels');
        }
        if ($nb_pers > $chambre['capacite']) {
            setFlash('error', 'Nombre de personnes dépasse la capacité de la chambre (' . $chambre['capacite'] . ' pers. max).');
            redirect('index.php?page=reserver&id=' . $chambre_id . '&hotel=' . $hotel_slug_r);
        }
        // Vérif dispo
        $dispo = $db->prepare("SELECT COUNT(*) FROM reservations WHERE chambre_id=? AND statut NOT IN ('annulee') AND NOT (date_depart<=? OR date_arrivee>=?)");
        $dispo->execute([$chambre_id, $date_arr, $date_dep]);
        if ($dispo->fetchColumn() > 0) {
            setFlash('error', 'Cette chambre n\'est pas disponible pour les dates sélectionnées.');
            redirect('index.php?page=reserver&id=' . $chambre_id . '&hotel=' . $hotel_slug_r);
        }
        $nuits     = (strtotime($date_dep) - strtotime($date_arr)) / 86400;
        $total     = $nuits * $chambre['prix_nuit'];
        $reference = generateReference();
        $ins = $db->prepare("INSERT INTO reservations (reference, utilisateur_id, chambre_id, hotel_id, date_arrivee, date_depart, nb_personnes, prix_total, message) VALUES (?,?,?,?,?,?,?,?,?)");
        $ins->execute([$reference, $_SESSION['user_id'], $chambre_id, $chambre['hotel_id'], $date_arr, $date_dep, $nb_pers, $total, $message]);
        setFlash('success', '✅ Réservation confirmée ! Référence : <strong>' . $reference . '</strong>');
        redirect('index.php?page=dashboard');
    }
    
    // ANNULER RÉSERVATION (client)
    if ($action === 'annuler') {
        requireLogin();
        $id = (int)($_POST['res_id'] ?? 0);
        $db = getDB();
        $chk = $db->prepare("SELECT id, statut FROM reservations WHERE id=? AND utilisateur_id=?");
        $chk->execute([$id, $_SESSION['user_id']]);
        $res = $chk->fetch();
        if (!$res) { setFlash('error', 'Réservation introuvable.'); redirect('index.php?page=dashboard'); }
        if (in_array($res['statut'], ['annulee','terminee'])) { setFlash('error', 'Impossible d\'annuler cette réservation.'); redirect('index.php?page=dashboard'); }
        $db->prepare("UPDATE reservations SET statut='annulee' WHERE id=?")->execute([$id]);
        setFlash('success', 'Réservation annulée.');
        redirect('index.php?page=dashboard');
    }
    
    // ADMIN: Ajouter chambre
    if ($action === 'add_chambre') {
        requireAdmin();
        $hotel_id    = (int)($_POST['hotel_id'] ?? 0);
        $numero      = clean($_POST['numero'] ?? '');
        $nom         = clean($_POST['nom'] ?? '');
        $cat_id      = (int)($_POST['categorie_id'] ?? 0);
        $prix        = (int)($_POST['prix_nuit'] ?? 0);
        $capacite    = (int)($_POST['capacite'] ?? 2);
        $superficie  = (int)($_POST['superficie'] ?? 0);
        $etage       = (int)($_POST['etage'] ?? 1);
        $desc        = clean($_POST['description'] ?? '');
        $equip       = clean($_POST['equipements'] ?? '');
        $image_url   = clean($_POST['image_url'] ?? '');
        
        if (!$hotel_id || !$numero || !$nom || !$cat_id || !$prix) {
            setFlash('error', 'Champs obligatoires manquants (hôtel, numéro, nom, catégorie, prix).');
            redirect('index.php?page=admin&tab=chambres');
        }
        $db = getDB();
        $chk = $db->prepare("SELECT id FROM chambres WHERE numero=? AND hotel_id=?");
        $chk->execute([$numero, $hotel_id]);
        if ($chk->fetch()) { setFlash('error', 'Ce numéro de chambre existe déjà dans cet hôtel.'); redirect('index.php?page=admin&tab=chambres'); }
        $db->prepare("INSERT INTO chambres (hotel_id,numero,nom,categorie_id,prix_nuit,capacite,superficie,etage,description,equipements,image_url) VALUES (?,?,?,?,?,?,?,?,?,?,?)")
           ->execute([$hotel_id,$numero,$nom,$cat_id,$prix,$capacite,$superficie,$etage,$desc,$equip,$image_url]);
        setFlash('success', 'Chambre n°' . $numero . ' ajoutée avec succès.');
        redirect('index.php?page=admin&tab=chambres&hotel_id=' . $hotel_id);
    }
    
    // ADMIN: Toggle disponibilité
    if ($action === 'toggle_dispo') {
        requireAdmin();
        $id = (int)($_POST['chambre_id'] ?? 0);
        $db = getDB();
        $db->prepare("UPDATE chambres SET disponible = 1 - disponible WHERE id=?")->execute([$id]);
        setFlash('success', 'Disponibilité mise à jour.');
        redirect('index.php?page=admin&tab=chambres');
    }
    
    // ADMIN: Supprimer chambre
    if ($action === 'delete_chambre') {
        requireAdmin();
        $id = (int)($_POST['chambre_id'] ?? 0);
        $db = getDB();
        $chk = $db->prepare("SELECT id FROM reservations WHERE chambre_id=? AND statut IN ('en_attente','confirmee')");
        $chk->execute([$id]);
        if ($chk->fetch()) { setFlash('error', 'Impossible : des réservations actives existent pour cette chambre.'); redirect('index.php?page=admin&tab=chambres'); }
        $db->prepare("DELETE FROM chambres WHERE id=?")->execute([$id]);
        setFlash('success', 'Chambre supprimée.');
        redirect('index.php?page=admin&tab=chambres');
    }
    
    // ADMIN: Changer statut réservation
    if ($action === 'update_statut') {
        requireAdmin();
        $id     = (int)($_POST['res_id'] ?? 0);
        $statut = clean($_POST['statut'] ?? '');
        $valid  = ['en_attente','confirmee','annulee','terminee'];
        if (!$id || !in_array($statut, $valid)) { setFlash('error', 'Données invalides.'); redirect('index.php?page=admin&tab=reservations'); }
        getDB()->prepare("UPDATE reservations SET statut=? WHERE id=?")->execute([$statut, $id]);
        $labels = ['en_attente'=>'En attente','confirmee'=>'Confirmée ✅','annulee'=>'Annulée ❌','terminee'=>'Terminée'];
        setFlash('success', 'Réservation marquée : ' . ($labels[$statut] ?? $statut));
        redirect('index.php?page=admin&tab=reservations');
    }
    
    // ADMIN: Confirmer réservation (raccourci)
    if ($action === 'confirmer_res') {
        requireAdmin();
        $id = (int)($_POST['res_id'] ?? 0);
        if (!$id) { setFlash('error', 'ID invalide.'); redirect('index.php?page=admin&tab=reservations'); }
        getDB()->prepare("UPDATE reservations SET statut='confirmee' WHERE id=?")->execute([$id]);
        setFlash('success', '✅ Réservation confirmée avec succès.');
        redirect('index.php?page=admin&tab=reservations');
    }
    
    // ADMIN: Annuler réservation (raccourci)
    if ($action === 'annuler_res_admin') {
        requireAdmin();
        $id = (int)($_POST['res_id'] ?? 0);
        if (!$id) { setFlash('error', 'ID invalide.'); redirect('index.php?page=admin&tab=reservations'); }
        getDB()->prepare("UPDATE reservations SET statut='annulee' WHERE id=?")->execute([$id]);
        setFlash('success', 'Réservation annulée.');
        redirect('index.php?page=admin&tab=reservations');
    }
    
    // === EXTENSIONS ===
    if (str_starts_with($action, 'blog_'))  blog_handle_post($db ?? getDB());
    if (str_starts_with($action, 'shop_'))  shop_handle_post($db ?? getDB());
    if (str_starts_with($action, 'rdv_'))   rdv_handle_post($db ?? getDB());
    if (str_starts_with($action, 'ann_'))   ann_handle_post($db ?? getDB());
    if (in_array($action, ['generer_facture','marquer_payee','add_extra','add_client_note']))
        hotel_avance_handle_post($db ?? getDB());
    
    // ADMIN: Envoyer message au client (mailto redirect)
    if ($action === 'contacter_client') {
        requireAdmin();
        $res_id = (int)($_POST['res_id'] ?? 0);
        $db = getDB();
        $stmt = $db->prepare("SELECT u.email, u.prenom, u.nom, r.reference FROM reservations r JOIN utilisateurs u ON r.utilisateur_id=u.id WHERE r.id=?");
        $stmt->execute([$res_id]);
        $data = $stmt->fetch();
        if (!$data) { setFlash('error', 'Réservation introuvable.'); redirect('index.php?page=admin&tab=reservations'); }
        $sujet   = urlencode('[Hôtel Le Grand Luxe] Votre réservation ' . $data['reference']);
        $corps   = urlencode("Bonjour " . $data['prenom'] . " " . $data['nom'] . ",\nConcernant votre réservation " . $data['reference'] . " :\n");
        $mailto  = 'mailto:' . $data['email'] . '?subject=' . $sujet . '&body=' . $corps;
        $_SESSION['mailto_redirect'] = $mailto;
        redirect('index.php?page=admin&tab=reservations&mailto=1');
    }
}

// LOGOUT
if ($page === 'logout') {
    session_destroy();
    redirect('index.php?page=home');
}

// Protection pages privées
if ($page === 'dashboard') requireLogin();
if ($page === 'admin') requireAdmin();

// ✅ $db est déjà initialisé plus haut, on garde juste le fallback si besoin
if ($db === null) {
    try { $db = getDB(); $db_ok = true; } catch (Exception $e) { $db_ok = false; }
}

$flash = getFlash();
$currentUser = isLoggedIn() ? ['id' => $_SESSION['user_id'], 'nom' => $_SESSION['user_nom'], 'prenom' => $_SESSION['user_prenom'], 'email' => $_SESSION['user_email'], 'role' => $_SESSION['role']] : null;

// Gestion redirect mailto
$mailto_url = '';
if (!empty($_GET['mailto']) && !empty($_SESSION['mailto_redirect'])) {
    $mailto_url = $_SESSION['mailto_redirect'];
    unset($_SESSION['mailto_redirect']);
}

// Données selon la page
$chambres = []; $categories = []; $hotels = []; $hotel_courant = null; $chambre_detail = null;
$mes_reservations = []; $all_reservations = []; $admin_stats = [];
$tab = clean($_GET['tab'] ?? 'stats'); $detail_res = null;

if ($db_ok) {
    $categories = $db->query("SELECT * FROM categories_chambres ORDER BY id")->fetchAll();
    $hotels     = $db->query("SELECT * FROM hotels WHERE actif=1 ORDER BY id")->fetchAll();
    
    if ($hotel_slug) {
        $hs = $db->prepare("SELECT * FROM hotels WHERE slug=? AND actif=1");
        $hs->execute([$hotel_slug]);
        $hotel_courant = $hs->fetch();
    }
    
    if ($page === 'home') {
        $stmt = $db->prepare("SELECT c.*, cat.nom as categorie_nom, h.nom as hotel_nom, h.slug as hotel_slug FROM chambres c JOIN categories_chambres cat ON c.categorie_id=cat.id JOIN hotels h ON c.hotel_id=h.id WHERE c.disponible=1 ORDER BY h.id, c.prix_nuit ASC LIMIT 6");
        $stmt->execute();
        $chambres = $stmt->fetchAll();
    }
    if ($page === 'chambres') {
        $where  = "WHERE c.disponible = 1"; $params = [];
        if ($hotel_courant) { $where .= " AND c.hotel_id = ?"; $params[] = $hotel_courant['id']; }
        if (!empty($_GET['categorie'])) { $where .= " AND c.categorie_id = ?"; $params[] = (int)$_GET['categorie']; }
        if (!empty($_GET['prix_max']))   { $where .= " AND c.prix_nuit <= ?";   $params[] = (int)$_GET['prix_max']; }
        $stmt = $db->prepare("SELECT c.*, cat.nom as categorie_nom, h.nom as hotel_nom, h.slug as hotel_slug, h.ville as hotel_ville FROM chambres c JOIN categories_chambres cat ON c.categorie_id=cat.id JOIN hotels h ON c.hotel_id=h.id $where ORDER BY c.prix_nuit ASC");
        $stmt->execute($params);
        $chambres = $stmt->fetchAll();
    }
    if ($page === 'reserver') {
        $cid = (int)($_GET['id'] ?? 0);
        $stmt = $db->prepare("SELECT c.*, cat.nom as categorie_nom, h.nom as hotel_nom, h.slug as hotel_slug, h.ville as hotel_ville FROM chambres c JOIN categories_chambres cat ON c.categorie_id=cat.id JOIN hotels h ON c.hotel_id=h.id WHERE c.id=? AND c.disponible=1");
        $stmt->execute([$cid]);
        $chambre_detail = $stmt->fetch();
        if ($chambre_detail) $hotel_courant = ['slug' => $chambre_detail['hotel_slug'], 'nom' => $chambre_detail['hotel_nom']];
    }
    if ($page === 'dashboard') {
        $stmt = $db->prepare("SELECT * FROM vue_reservations WHERE utilisateur_id=? ORDER BY date_reservation DESC");
        $stmt->execute([$_SESSION['user_id']]);
        $mes_reservations = $stmt->fetchAll();
    }
    if ($page === 'admin') {
        $admin_hotel_id = (int)($_GET['hotel_id'] ?? 0);
        if ($tab === 'stats' || $tab === '') {
            $admin_stats = [
                'total_reservations'      => $db->query("SELECT COUNT(*) FROM reservations")->fetchColumn(),
                'reservations_confirmees' => $db->query("SELECT COUNT(*) FROM reservations WHERE statut='confirmee'")->fetchColumn(),
                'reservations_attente'    => $db->query("SELECT COUNT(*) FROM reservations WHERE statut='en_attente'")->fetchColumn(),
                'reservations_annulees'   => $db->query("SELECT COUNT(*) FROM reservations WHERE statut='annulee'")->fetchColumn(),
                'total_chambres'          => $db->query("SELECT COUNT(*) FROM chambres")->fetchColumn(),
                'chambres_disponibles'    => $db->query("SELECT COUNT(*) FROM chambres WHERE disponible=1")->fetchColumn(),
                'total_clients'           => $db->query("SELECT COUNT(*) FROM utilisateurs WHERE role='user'")->fetchColumn(),
                'total_hotels'            => $db->query("SELECT COUNT(*) FROM hotels WHERE actif=1")->fetchColumn(),
                'revenus_total'           => $db->query("SELECT COALESCE(SUM(prix_total),0) FROM reservations WHERE statut IN ('confirmee','terminee')")->fetchColumn(),
                'revenus_mois'            => $db->query("SELECT COALESCE(SUM(prix_total),0) FROM reservations WHERE statut IN ('confirmee','terminee') AND MONTH(date_reservation)=MONTH(NOW()) AND YEAR(date_reservation)=YEAR(NOW())")->fetchColumn(),
            ];
            $recent_reservations = $db->query("SELECT * FROM vue_reservations ORDER BY date_reservation DESC LIMIT 8")->fetchAll();
        }
        if ($tab === 'reservations') {
            $where  = "WHERE 1=1"; $params = [];
            if (!empty($_GET['statut']))   { $where .= " AND statut=?"; $params[] = $_GET['statut']; }
            if (!empty($_GET['hotel_id'])) { $where .= " AND hotel_id=?"; $params[] = (int)$_GET['hotel_id']; }
            if (!empty($_GET['q']))        { $where .= " AND (client_nom LIKE ? OR client_email LIKE ? OR reference LIKE ?)"; $s = '%'.$_GET['q'].'%'; array_push($params,$s,$s,$s); }
            $stmt = $db->prepare("SELECT * FROM vue_reservations $where ORDER BY date_reservation DESC");
            $stmt->execute($params);
            $all_reservations = $stmt->fetchAll();
            if (!empty($_GET['detail'])) {
                $dstmt = $db->prepare("SELECT * FROM vue_reservations WHERE id=?");
                $dstmt->execute([(int)$_GET['detail']]);
                $detail_res = $dstmt->fetch();
            }
        }
        if ($tab === 'chambres') {
            $where  = "WHERE 1=1"; $params = [];
            if ($admin_hotel_id) { $where .= " AND c.hotel_id=?"; $params[] = $admin_hotel_id; }
            $stmt = $db->prepare("SELECT c.*, cat.nom as categorie_nom, h.nom as hotel_nom FROM chambres c JOIN categories_chambres cat ON c.categorie_id=cat.id JOIN hotels h ON c.hotel_id=h.id $where ORDER BY h.id, c.numero ASC");
            $stmt->execute($params);
            $chambres = $stmt->fetchAll();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Hôtel Le Grand Luxe<?= $page !== 'home' ? ' — ' . ucfirst($page) : '' ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300;0,400;0,600;1,300;1,400&family=Jost:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{--gold:#C8A96E;--gold-l:#E8D5A8;--gold-d:#8B6914;--dark:#0D0D0D;--dark2:#1A1714;--dark3:#252220;--cream:#F5F0E8;--cream2:#EDE6D6;--text:#2C2420;--textl:#7A6E65;--white:#FAFAF8;--red:#C0392B;--green:#27AE60;--blue:#2980B9;--orange:#E67E22;--shadow:0 4px 24px rgba(0,0,0,0.10)}
html{scroll-behavior:smooth}
body{font-family:'Jost',sans-serif;background:var(--cream);color:var(--text);min-height:100vh}
h1,h2,h3,h4,h5{font-family:'Cormorant Garamond',serif;font-weight:400}
a{color:inherit;text-decoration:none}
img{max-width:100%}
nav{position:sticky;top:0;z-index:200;background:rgba(13,13,13,0.97);backdrop-filter:blur(10px);border-bottom:1px solid rgba(200,169,110,0.2);height:68px;display:flex;align-items:center;justify-content:space-between;padding:0 2rem;gap:1rem}
.nav-logo{font-family:'Cormorant Garamond',serif;font-size:1.55rem;color:var(--gold);letter-spacing:.08em;cursor:pointer;white-space:nowrap}
.nav-logo span{color:var(--white);font-weight:300}
.nav-links{display:flex;gap:1.5rem;align-items:center;flex-wrap:wrap}
.nav-links a{color:rgba(255,255,255,.65);font-size:.82rem;letter-spacing:.1em;text-transform:uppercase;transition:color .25s}
.nav-links a:hover,.nav-links a.active{color:var(--gold)}
.nav-right{display:flex;align-items:center;gap:.8rem;flex-shrink:0}
.nav-user-name{color:var(--gold);font-size:.82rem;white-space:nowrap}
.btn-nav{background:transparent;border:1px solid var(--gold);color:var(--gold);padding:.38rem 1.1rem;font-family:'Jost',sans-serif;font-size:.78rem;letter-spacing:.1em;text-transform:uppercase;cursor:pointer;transition:all .25s;white-space:nowrap}
.btn-nav:hover{background:var(--gold);color:var(--dark)}
.btn-nav.solid{background:var(--gold);color:var(--dark)}
.btn-nav.solid:hover{background:var(--gold-l)}
.flash{padding:.9rem 1.4rem;margin:1rem auto;max-width:900px;font-size:.88rem;border-left:3px solid;border-radius:0}
.flash.success{background:#e9f7ef;border-color:var(--green);color:#1a5e30}
.flash.error{background:#fdedec;border-color:var(--red);color:#7b241c}
.flash.info{background:#ebf5fb;border-color:var(--blue);color:#1a4a6e}
.btn{display:inline-block;padding:.7rem 1.8rem;font-family:'Jost',sans-serif;font-size:.82rem;letter-spacing:.12em;text-transform:uppercase;cursor:pointer;border:none;transition:all .25s}
.btn-gold{background:var(--gold);color:var(--dark)}
.btn-gold:hover{background:var(--gold-l);transform:translateY(-1px)}
.btn-outline-gold{background:transparent;border:1px solid var(--gold);color:var(--gold-d)}
.btn-outline-gold:hover{background:var(--gold);color:var(--dark)}
.btn-dark{background:var(--dark);color:var(--white)}
.btn-dark:hover{background:var(--dark3)}
.btn-red{background:var(--red);color:#fff}
.btn-red:hover{background:#a93226}
.btn-green{background:var(--green);color:#fff}
.btn-green:hover{background:#229954}
.btn-orange{background:var(--orange);color:#fff}
.btn-orange:hover{background:#ca6f1e}
.btn-sm{padding:.35rem .9rem;font-size:.75rem}
.form-group{display:flex;flex-direction:column;gap:.35rem;margin-bottom:1rem}
label{font-size:.72rem;letter-spacing:.14em;text-transform:uppercase;color:var(--textl)}
input,select,textarea{border:1px solid rgba(0,0,0,.12);background:var(--cream);padding:.72rem 1rem;font-family:'Jost',sans-serif;font-size:.88rem;color:var(--text);outline:none;transition:border-color .25s;width:100%}
input:focus,select:focus,textarea:focus{border-color:var(--gold)}
textarea{resize:vertical}
.form-row{display:grid;grid-template-columns:1fr 1fr;gap:1rem}
.form-row-3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:1rem}
.hero{min-height:88vh;background:linear-gradient(135deg,var(--dark) 0%,var(--dark2) 55%,#201810 100%);display:flex;align-items:center;justify-content:center;position:relative;overflow:hidden;padding:2rem}
.hero-bg{position:absolute;inset:0;background-image:url('https://images.unsplash.com/photo-1542314831-068cd1dbfeeb?w=1600&q=80');background-size:cover;background-position:center;opacity:.18}
.hero::before{content:'';position:absolute;inset:0;background:linear-gradient(135deg,rgba(13,13,13,.92) 0%,rgba(26,23,20,.85) 55%,rgba(32,24,16,.90) 100%);z-index:0}
.hero-content{text-align:center;z-index:1;max-width:780px;position:relative}
.hero-badge{display:inline-block;border:1px solid var(--gold);color:var(--gold);font-size:.68rem;letter-spacing:.3em;text-transform:uppercase;padding:.38rem 1.4rem;margin-bottom:1.8rem}
.hero h1{font-size:clamp(2.8rem,7vw,5.5rem);color:var(--white);font-weight:300;line-height:1.1;margin-bottom:1.4rem}
.hero h1 em{color:var(--gold);font-style:italic}
.hero p{color:rgba(255,255,255,.55);font-size:.95rem;line-height:1.7;margin-bottom:2.5rem}
.hero-btns{display:flex;gap:1rem;justify-content:center;flex-wrap:wrap}
.section{padding:4rem 2rem}
.section-dark{background:var(--dark);color:var(--white)}
.section-cream{background:var(--cream)}
.section-white{background:var(--white)}
.section-header{text-align:center;margin-bottom:2.5rem}
.section-label{display:inline-block;color:var(--gold);font-size:.68rem;letter-spacing:.3em;text-transform:uppercase;margin-bottom:.7rem}
.section-title{font-size:clamp(1.8rem,3.5vw,2.8rem)}
.section-title em{color:var(--gold);font-style:italic}
.divider{width:50px;height:1px;background:var(--gold);margin:.9rem auto}
.container{max-width:1180px;margin:0 auto}
.chambres-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:1.8rem}
.card-chambre{background:var(--white);box-shadow:var(--shadow);transition:transform .28s,box-shadow .28s;overflow:hidden}
.card-chambre:hover{transform:translateY(-6px);box-shadow:0 16px 48px rgba(0,0,0,.14)}
.card-chambre-img{height:220px;background:linear-gradient(135deg,var(--dark3),var(--dark2));display:flex;align-items:center;justify-content:center;position:relative;overflow:hidden}
.card-chambre-img img{width:100%;height:100%;object-fit:cover;display:block;transition:transform .5s ease}
.card-chambre:hover .card-chambre-img img{transform:scale(1.07)}
.card-chambre-img-overlay{position:absolute;inset:0;background:linear-gradient(to bottom,transparent 40%,rgba(0,0,0,.45) 100%)}
.card-chambre-img-icon{font-size:3.5rem;opacity:.35;position:absolute}
.card-chambre-badge{position:absolute;top:.9rem;right:.9rem;background:var(--gold);color:var(--dark);font-size:.68rem;letter-spacing:.1em;text-transform:uppercase;padding:.25rem .7rem}
.card-chambre-body{padding:1.4rem}
.card-chambre-cat{font-size:.68rem;letter-spacing:.2em;text-transform:uppercase;color:var(--gold);margin-bottom:.4rem}
.card-chambre-name{font-size:1.35rem;color:var(--text);margin-bottom:.6rem}
.card-chambre-desc{font-size:.82rem;color:var(--textl);line-height:1.6;margin-bottom:.9rem}
.card-chambre-meta{font-size:.78rem;color:var(--textl);margin-bottom:.9rem;display:flex;gap:.8rem;flex-wrap:wrap}
.equip-list{display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:1rem}
.equip-tag{font-size:.72rem;background:var(--cream);color:var(--textl);padding:.22rem .65rem}
.card-chambre-footer{display:flex;justify-content:space-between;align-items:center;border-top:1px solid var(--cream2);padding-top:1rem}
.prix{font-family:'Cormorant Garamond',serif;font-size:1.55rem;color:var(--gold)}
.prix small{font-family:'Jost',sans-serif;font-size:.72rem;color:var(--textl)}
.filters{display:flex;gap:.8rem;flex-wrap:wrap;align-items:center;margin-bottom:1.8rem}
.filters select,.filters input[type=text]{border:1px solid rgba(0,0,0,.1);background:var(--white);padding:.55rem .9rem;font-family:'Jost',sans-serif;font-size:.85rem;outline:none;min-width:160px}
.filters select:focus,.filters input:focus{border-color:var(--gold)}
.feats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:2rem;text-align:center}
.feat-icon{font-size:2.4rem;margin-bottom:.9rem}
.feat-title{font-family:'Cormorant Garamond',serif;font-size:1.2rem;color:var(--gold);margin-bottom:.4rem}
.feat-desc{font-size:.82rem;color:rgba(255,255,255,.45);line-height:1.6}
.auth-wrap{min-height:calc(100vh - 68px);background:linear-gradient(135deg,var(--dark),var(--dark2));display:flex;align-items:center;justify-content:center;padding:2rem}
.auth-box{background:rgba(255,255,255,.04);border:1px solid rgba(200,169,110,.18);padding:2.5rem;width:100%;max-width:440px}
.auth-logo{text-align:center;margin-bottom:2rem}
.auth-logo h2{font-family:'Cormorant Garamond',serif;font-size:2.2rem;color:var(--gold)}
.auth-logo p{color:rgba(255,255,255,.35);font-size:.75rem;letter-spacing:.15em}
.auth-box label{color:rgba(255,255,255,.55)}
.auth-box input{background:rgba(255,255,255,.06);border:1px solid rgba(200,169,110,.2);color:var(--white)}
.auth-box input::placeholder{color:rgba(255,255,255,.2)}
.auth-box input:focus{border-color:var(--gold);background:rgba(200,169,110,.07)}
.auth-link{text-align:center;margin-top:1.2rem;font-size:.82rem;color:rgba(255,255,255,.4)}
.auth-link a{color:var(--gold)}
.dash-header{background:var(--dark);padding:2.5rem 2rem}
.dash-header h2{font-size:2.2rem;color:var(--white);font-weight:300}
.dash-header h2 span{color:var(--gold);font-style:italic}
.dash-header p{color:rgba(255,255,255,.4);margin-top:.4rem;font-size:.85rem}
.dash-tabs{display:flex;border-bottom:2px solid var(--cream2);margin-bottom:2rem;overflow-x:auto}
.dash-tab{padding:.75rem 1.4rem;font-size:.78rem;letter-spacing:.1em;text-transform:uppercase;color:var(--textl);cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;white-space:nowrap;transition:all .25s}
.dash-tab.active,.dash-tab:hover{color:var(--gold-d);border-bottom-color:var(--gold)}
a.dash-tab{display:block}
.stats-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:1.2rem;margin-bottom:2.5rem}
.stat-card{background:var(--white);padding:1.4rem;box-shadow:var(--shadow);border-left:3px solid var(--gold)}
.stat-icon{font-size:1.4rem;margin-bottom:.6rem}
.stat-val{font-family:'Cormorant Garamond',serif;font-size:2rem;color:var(--gold);line-height:1}
.stat-lbl{font-size:.7rem;color:var(--textl);text-transform:uppercase;letter-spacing:.1em;margin-top:.4rem}
.card{background:var(--white);box-shadow:var(--shadow);overflow:hidden;margin-bottom:1.8rem}
.card-head{background:var(--dark);padding:.9rem 1.4rem;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem}
.card-head h3{font-family:'Cormorant Garamond',serif;color:var(--gold);font-size:1.25rem;font-weight:400}
.card-body{padding:1.4rem;overflow-x:auto}
table{width:100%;border-collapse:collapse;font-size:.82rem}
th{background:var(--cream);padding:.7rem 1rem;text-align:left;font-size:.68rem;letter-spacing:.1em;text-transform:uppercase;color:var(--textl);white-space:nowrap}
td{padding:.75rem 1rem;border-bottom:1px solid var(--cream2);vertical-align:middle}
tr:last-child td{border-bottom:none}
tr:hover td{background:#fdfcfa}
.badge{display:inline-block;padding:.2rem .65rem;font-size:.68rem;letter-spacing:.05em;text-transform:uppercase;border-radius:20px}
.badge-attente{background:#fef9e7;color:#D68910}
.badge-confirmee{background:#e9f7ef;color:#1E8449}
.badge-annulee{background:#fdedec;color:#C0392B}
.badge-terminee{background:#ebf5fb;color:#1A5276}
.badge-dispo{background:#e9f7ef;color:#1E8449}
.badge-indispo{background:#fdedec;color:#C0392B}
.reserver-wrap{max-width:780px;margin:2rem auto;padding:0 1rem}
.reserver-info{background:var(--dark);color:var(--white);padding:1.5rem;margin-bottom:1.8rem;display:flex;gap:1.2rem;align-items:center;flex-wrap:wrap}
.reserver-info-icon{font-size:2.8rem;opacity:.6}
.reserver-info-body{}
.reserver-info-cat{font-size:.7rem;letter-spacing:.2em;text-transform:uppercase;color:var(--gold);margin-bottom:.3rem}
.reserver-info-name{font-family:'Cormorant Garamond',serif;font-size:1.6rem;color:var(--white);margin-bottom:.3rem}
.reserver-info-prix{font-family:'Cormorant Garamond',serif;font-size:1.5rem;color:var(--gold)}
.total-box{background:var(--dark);color:var(--white);padding:1.1rem 1.4rem;margin-top:1rem}
.total-label{font-size:.72rem;color:rgba(255,255,255,.45);letter-spacing:.15em;text-transform:uppercase}
.total-val{font-family:'Cormorant Garamond',serif;font-size:2rem;color:var(--gold)}
.empty{text-align:center;padding:3rem 1rem;color:var(--textl)}
.empty-icon{font-size:3rem;opacity:.35;margin-bottom:.8rem}
.empty p{font-size:.88rem}
.add-form-box{background:var(--cream);border-left:3px solid var(--gold);padding:1.8rem;margin-bottom:1.8rem}
.add-form-box h4{font-family:'Cormorant Garamond',serif;font-size:1.3rem;color:var(--gold-d);margin-bottom:1.2rem}
.grid-2{display:grid;grid-template-columns:1fr 1fr;gap:1rem}
.grid-3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:1rem}
.grid-4{display:grid;grid-template-columns:1fr 1fr 1fr 1fr;gap:1rem}
.col-full{grid-column:1/-1}
footer{background:var(--dark);color:rgba(255,255,255,.35);text-align:center;padding:1.8rem;font-size:.78rem}
footer .foot-logo{font-family:'Cormorant Garamond',serif;font-size:1.4rem;color:var(--gold);margin-bottom:.5rem}
@media(max-width:700px){.nav-links{display:none}.form-row,.form-row-3,.grid-2,.grid-3,.grid-4{grid-template-columns:1fr}.hero h1{font-size:2.6rem}.chambres-grid{grid-template-columns:1fr}}
.role-card{cursor:pointer;display:block}.role-card input[type=radio]{display:none}.role-card-inner{border:1px solid rgba(200,169,110,.2);padding:.9rem;text-align:center;color:rgba(255,255,255,.55);transition:all .2s;background:rgba(255,255,255,.03)}.role-card:hover .role-card-inner{border-color:rgba(200,169,110,.5);color:rgba(255,255,255,.8)}.role-card input:checked + .role-card-inner{border-color:var(--gold);background:rgba(200,169,110,.1);color:var(--white);box-shadow:0 0 0 1px var(--gold)}
.res-card{background:var(--white);box-shadow:var(--shadow);margin-bottom:1.2rem;border-left:3px solid rgba(0,0,0,.08);overflow:hidden}.res-card-urgent{border-left-color:var(--orange)}.res-card-head{display:flex;justify-content:space-between;align-items:center;padding:.9rem 1.4rem;background:var(--cream);border-bottom:1px solid var(--cream2);flex-wrap:wrap;gap:.5rem}.res-card-ref{display:flex;align-items:center;gap:.8rem;font-size:.9rem}.res-card-body{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:0}.res-info-block{padding:1rem 1.4rem;border-right:1px solid var(--cream2)}.res-info-block:last-child{border-right:none}.res-info-label{font-size:.68rem;letter-spacing:.15em;text-transform:uppercase;color:var(--textl);margin-bottom:.4rem}.res-info-value{font-size:.9rem;color:var(--text);margin-bottom:.2rem}.res-info-sub{font-size:.78rem;color:var(--textl)}.res-message-box{padding:.8rem 1.4rem;background:#fef9e7;border-top:1px solid #fdebc3;font-size:.82rem;color:#7d6608}.res-card-actions{padding:.9rem 1.4rem;background:var(--dark);display:flex;gap:1.5rem;align-items:center;flex-wrap:wrap;border-top:1px solid rgba(255,255,255,.05)}.res-actions-group{display:flex;align-items:center;gap:.5rem;flex-wrap:wrap}.contact-link{color:var(--gold-d);font-size:.78rem;text-decoration:none}.contact-link:hover{text-decoration:underline;color:var(--gold)}@media(max-width:600px){.res-card-body{grid-template-columns:1fr 1fr}.res-info-block{border-right:none;border-bottom:1px solid var(--cream2)}}
</style>
</head>
<body>
<!-- NAV -->
<nav>
<a href="index.php" class="nav-logo">✦ <span>Hôtel</span> Grand Luxe</a>
<div class="nav-links">
<a href="index.php?page=home" <?= $page==='home'?'class="active"':'' ?>>Accueil</a>
<a href="index.php?page=hotels" <?= $page==='hotels'||$page==='chambres'?'class="active"':'' ?>>Nos Hôtels</a>
<a href="index.php?page=blog" <?= $page==='blog'?'class="active"':'' ?>>Blog</a>
<a href="index.php?page=shop" <?= in_array($page,['shop','shop_panier','shop_checkout','shop_commandes'])?'class="active"':'' ?>>Boutique</a>
<a href="index.php?page=rdv" <?= in_array($page,['rdv','rdv_booking','rdv_mes_rdv'])?'class="active"':'' ?>>Spa & RDV</a>
<a href="index.php?page=annonces" <?= in_array($page,['annonces','annonce_detail','annonce_new','annonce_mes'])?'class="active"':'' ?>>Annonces</a>
<?php if(isAdmin()): ?>
<a href="index.php?page=admin" <?= $page==='admin'?'class="active"':'' ?>>Administration</a>
<a href="index.php?page=facturation" <?= $page==='facturation'?'class="active"':'' ?>>Facturation</a>
<a href="index.php?page=gestion_clients" <?= $page==='gestion_clients'?'class="active"':'' ?>>Clients CRM</a>
<a href="index.php?page=stats_avancees" <?= $page==='stats_avancees'?'class="active"':'' ?>>Statistiques</a>
<?php elseif(isLoggedIn()): ?>
<a href="index.php?page=dashboard" <?= $page==='dashboard'?'class="active"':'' ?>>Mon espace</a>
<?php endif; ?>
</div>
<div class="nav-right">
<?php if(isLoggedIn()): ?>
<span class="nav-user-name"><?= clean($_SESSION['user_prenom']) ?> <?= clean($_SESSION['user_nom']) ?></span>
<a href="index.php?page=logout" class="btn-nav">Déconnexion</a>
<?php else: ?>
<a href="index.php?page=login" class="btn-nav">Connexion</a>
<a href="index.php?page=register" class="btn-nav solid">Inscription</a>
<?php endif; ?>
</div>
</nav>
<?php if($flash): ?>
<div class="flash <?= $flash['type'] ?>"><?= $flash['msg'] ?></div>
<?php endif; ?>
<?php
// =============================================
// PAGE HOME
// =============================================
if ($page === 'home'):
?>
<div class="hero"><div class="hero-bg"></div><div class="hero-content"><div class="hero-badge">✦ Groupe Hôtelier Grand Luxe ✦</div><h1>L'Art de<br><em>l'Hospitalité</em><br>Raffinée</h1><p>4 hôtels d'exception à travers la Côte d'Ivoire.<br>Abidjan · Yamoussoukro · San-Pédro · Bouaké</p><div class="hero-btns"><a href="index.php?page=hotels" class="btn btn-gold">Découvrir nos hôtels</a><a href="#hotels" class="btn" style="border:1px solid rgba(255,255,255,.35);color:#fff;background:transparent">Réserver maintenant</a></div></div></div>
<div class="section section-cream" id="hotels"><div class="container"><div class="section-header"><div class="section-label">Nos établissements</div><h2 class="section-title">Choisissez votre <em>destination</em></h2><div class="divider"></div></div><div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:1.8rem"><?php foreach($hotels as $h): ?><div style="background:var(--white);box-shadow:var(--shadow);overflow:hidden;transition:transform .28s" onmouseover="this.style.transform='translateY(-6px)'" onmouseout="this.style.transform=''"><div style="height:200px;overflow:hidden;position:relative"><img src="<?= clean($h['image_thumb'] ?: $h['image_hero']) ?>" alt="<?= clean($h['nom']) ?>" style="width:100%;height:100%;object-fit:cover;transition:transform .5s" loading="lazy" onmouseover="this.style.transform='scale(1.06)'" onmouseout="this.style.transform=''"><div style="position:absolute;inset:0;background:linear-gradient(to bottom,transparent 40%,rgba(0,0,0,.55))"></div><div style="position:absolute;bottom:.8rem;left:1rem"><div style="font-size:.62rem;color:var(--gold);letter-spacing:.2em;text-transform:uppercase"><?= clean($h['ville']) ?></div><div style="color:rgba(255,255,255,.9);font-size:.8rem"><?php for($i=0;$i<$h['etoiles'];$i++) echo '★'; ?></div></div></div><div style="padding:1.3rem"><div style="font-family:'Cormorant Garamond',serif;font-size:1.25rem;margin-bottom:.4rem"><?= clean($h['nom']) ?></div><p style="font-size:.78rem;color:var(--textl);line-height:1.55;margin-bottom:1rem"><?= clean(mb_substr($h['description']??'',0,100)) ?>…</p><a href="index.php?page=chambres&hotel=<?= $h['slug'] ?>" class="btn btn-gold btn-sm">Voir les chambres →</a></div></div><?php endforeach; ?></div></div></div>
<div class="section section-dark"><div class="container"><div class="section-header"><div class="section-label" style="color:var(--gold)">Le groupe</div><h2 class="section-title" style="color:var(--white)">Une expérience <em>incomparable</em></h2><div class="divider"></div></div><div class="feats-grid"><div><div class="feat-icon">🌟</div><div class="feat-title">Service 5 étoiles</div><p class="feat-desc">Un personnel dédié à votre satisfaction 24h/24</p></div><div><div class="feat-icon">🏨</div><div class="feat-title">4 destinations</div><p class="feat-desc">Abidjan, Yamoussoukro, San-Pédro et Bouaké</p></div><div><div class="feat-icon">🏊</div><div class="feat-title">Piscines & Spas</div><p class="feat-desc">Détente et bien-être dans chaque établissement</p></div><div><div class="feat-icon">📶</div><div class="feat-title">WiFi haut débit</div><p class="feat-desc">Connexion fibre dans toutes les chambres</p></div></div></div></div>
<footer><div class="foot-logo">✦ Groupe Hôtelier Le Grand Luxe ✦</div><p>© <?= date('Y') ?> Hôtel Le Grand Luxe. Tous droits réservés.</p></footer>
<?php elseif ($page === 'hotels'): ?>
<div style="background:var(--dark);padding:2.5rem 2rem;text-align:center"><div class="section-label" style="color:var(--gold)">Groupe Grand Luxe</div><h2 style="font-size:clamp(2rem,5vw,3rem);color:var(--white);font-weight:300">Nos <em style="color:var(--gold)">Hôtels</em></h2></div>
<div class="section section-cream"><div class="container"><?php foreach($hotels as $h): $nb_ch = $db->prepare("SELECT COUNT(*) FROM chambres WHERE hotel_id=? AND disponible=1"); $nb_ch->execute([$h['id']]); $dispo = $nb_ch->fetchColumn(); $prix_min = $db->prepare("SELECT MIN(prix_nuit) FROM chambres WHERE hotel_id=? AND disponible=1"); $prix_min->execute([$h['id']]); $pmin = $prix_min->fetchColumn(); ?><div style="background:var(--white);box-shadow:var(--shadow);margin-bottom:2rem;overflow:hidden;display:grid;grid-template-columns:360px 1fr;gap:0" class="hotel-card"><div style="position:relative;height:100%;min-height:260px"><img src="<?= clean($h['image_hero']) ?>" alt="<?= clean($h['nom']) ?>" style="width:100%;height:100%;object-fit:cover;display:block"><div style="position:absolute;top:1rem;left:1rem;background:var(--dark);color:var(--gold);font-size:.65rem;padding:.3rem .8rem;letter-spacing:.15em;text-transform:uppercase"><?php for($i=0;$i<$h['etoiles'];$i++) echo '★'; ?> <?= $h['etoiles'] ?> étoiles</div></div><div style="padding:2rem;display:flex;flex-direction:column;justify-content:space-between"><div><div style="font-size:.68rem;color:var(--gold);letter-spacing:.2em;text-transform:uppercase;margin-bottom:.4rem">📍 <?= clean($h['ville']) ?>, <?= clean($h['pays']) ?></div><h3 style="font-family:'Cormorant Garamond',serif;font-size:1.7rem;margin-bottom:.8rem;font-weight:400"><?= clean($h['nom']) ?></h3><p style="color:var(--textl);font-size:.85rem;line-height:1.65;margin-bottom:1.2rem"><?= clean($h['description']) ?></p><div style="display:flex;gap:1.5rem;font-size:.78rem;color:var(--textl);margin-bottom:1.4rem;flex-wrap:wrap"><span>🛏️ <strong><?= $dispo ?></strong> chambre<?= $dispo>1?'s':'' ?> disponible<?= $dispo>1?'s':'' ?></span><?php if($pmin): ?><span>💰 À partir de <strong style="color:var(--gold-d)"><?= number_format($pmin,0,',',' ') ?> FCFA</strong>/nuit</span><?php endif; ?><?php if($h['telephone']): ?><span>📞 <?= clean($h['telephone']) ?></span><?php endif; ?></div></div><div style="display:flex;gap:.8rem;flex-wrap:wrap"><a href="index.php?page=chambres&hotel=<?= $h['slug'] ?>" class="btn btn-gold">🛏️ Voir les chambres</a><?php if($h['email']): ?><a href="mailto:<?= clean($h['email']) ?>" class="btn btn-dark btn-sm">✉️ Contact</a><?php endif; ?></div></div></div><?php endforeach; ?></div></div>
<style>@media(max-width:700px){ .hotel-card { grid-template-columns:1fr!important } }</style>
<footer><div class="foot-logo">✦ Groupe Le Grand Luxe ✦</div></footer>
<?php elseif ($page === 'chambres'):
$chambres_par_hotel = []; foreach ($chambres as $c) { $hid = $c['hotel_id']; if (!isset($chambres_par_hotel[$hid])) $chambres_par_hotel[$hid] = []; $chambres_par_hotel[$hid][] = $c; }
$hotel_accents = []; if ($db_ok) { foreach ($db->query("SELECT id, couleur_accent, image_hero FROM hotels") as $hrow) { $hotel_accents[$hrow['id']] = ['couleur' => $hrow['couleur_accent'], 'hero' => $hrow['image_hero']]; } }
?>
<?php if ($hotel_courant): ?>
<div style="position:relative;height:320px;overflow:hidden"><?php $hero_url = $hotel_accents[$hotel_courant['id']]['hero'] ?? ''; ?><?php if($hero_url): ?><img src="<?= clean($hero_url) ?>" alt="<?= clean($hotel_courant['nom']) ?>" style="width:100%;height:100%;object-fit:cover;display:block"><?php endif; ?><div style="position:absolute;inset:0;background:linear-gradient(to bottom,rgba(0,0,0,.35) 0%,rgba(0,0,0,.75) 100%)"></div><div style="position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:2rem"><div class="section-label" style="color:var(--gold)">📍 <?= clean($hotel_courant['ville'] ?? '') ?></div><h2 style="font-size:clamp(1.8rem,4vw,3rem);color:var(--white);font-weight:300;margin:.5rem 0"><?= clean($hotel_courant['nom']) ?></h2><p style="color:rgba(255,255,255,.65);font-size:.9rem;max-width:500px;margin-bottom:1.2rem"><?= clean(mb_substr($hotel_courant['description']??'',0,120)) ?>…</p><a href="index.php?page=hotels" style="color:rgba(255,255,255,.5);font-size:.75rem;letter-spacing:.1em;text-transform:uppercase">← Tous nos hôtels</a></div></div>
<?php else: ?>
<div style="background:var(--dark);padding:2.5rem 2rem;text-align:center"><div class="section-label" style="color:var(--gold)">Groupe Grand Luxe — 4 destinations</div><h2 style="font-size:clamp(2rem,5vw,3rem);color:var(--white);font-weight:300">Toutes nos <em style="color:var(--gold)">Chambres</em></h2><p style="color:rgba(255,255,255,.45);font-size:.85rem;margin-top:.5rem">Abidjan · Yamoussoukro · San-Pédro · Bouaké</p></div>
<?php endif; ?>
<div class="section section-cream"><div class="container">
<form method="GET" action="index.php" style="margin-bottom:2rem"><input type="hidden" name="page" value="chambres"><?php if($hotel_slug): ?><input type="hidden" name="hotel" value="<?= clean($hotel_slug) ?>"><?php endif; ?><div class="filters" style="flex-wrap:wrap;gap:.6rem"><?php if(!$hotel_slug): ?><select name="hotel" onchange="this.form.submit()" style="min-width:200px"><option value="">🏨 Tous les hôtels</option><?php foreach($hotels as $h): ?><option value="<?= $h['slug'] ?>" <?= $hotel_slug===$h['slug']?'selected':'' ?>><?= clean($h['nom']) ?> — <?= clean($h['ville']) ?></option><?php endforeach; ?></select><?php endif; ?><select name="categorie" onchange="this.form.submit()"><option value="">Toutes catégories</option><?php foreach($categories as $cat): ?><option value="<?= $cat['id'] ?>" <?= ($_GET['categorie']??'')==$cat['id']?'selected':'' ?>><?= clean($cat['icone']??'') ?> <?= clean($cat['nom']) ?></option><?php endforeach; ?></select><select name="prix_max" onchange="this.form.submit()"><option value="">Tous les prix</option><option value="30000"  <?= ($_GET['prix_max']??'')==='30000' ?'selected':'' ?>>≤ 30 000 FCFA/nuit</option><option value="60000"  <?= ($_GET['prix_max']??'')==='60000' ?'selected':'' ?>>≤ 60 000 FCFA/nuit</option><option value="100000" <?= ($_GET['prix_max']??'')==='100000'?'selected':'' ?>>≤ 100 000 FCFA/nuit</option><option value="200000" <?= ($_GET['prix_max']??'')==='200000'?'selected':'' ?>>≤ 200 000 FCFA/nuit</option></select><?php if(!empty($_GET['categorie'])||!empty($_GET['prix_max'])): ?><a href="index.php?page=chambres<?= $hotel_slug?'&hotel='.$hotel_slug:'' ?>" class="btn btn-dark btn-sm">✕ Réinitialiser</a><?php endif; ?><span style="font-size:.78rem;color:var(--textl);margin-left:auto;align-self:center"><?= count($chambres) ?> chambre<?= count($chambres)>1?'s':'' ?></span></div></form>
<?php if(empty($chambres)): ?><div class="empty"><div class="empty-icon">🔍</div><p>Aucune chambre trouvée pour ces critères.</p><a href="index.php?page=hotels" class="btn btn-gold" style="margin-top:1rem">← Retour aux hôtels</a></div>
<?php elseif($hotel_courant): ?>
<div class="chambres-grid"><?php foreach($chambres as $c): $equips = array_filter(array_map('trim', explode(',', $c['equipements'] ?? ''))); $imgUrl = getChambreImage($c['image_url'] ?? '', $c['categorie_nom']); $accent = $hotel_accents[$c['hotel_id']]['couleur'] ?? 'var(--gold)'; ?><div class="card-chambre"><div class="card-chambre-img"><img src="<?= clean($imgUrl) ?>" alt="<?= clean($c['nom']) ?>" loading="lazy" onerror="this.src='https://images.unsplash.com/photo-1631049307264-da0ec9d70304?w=800&q=80'"><div class="card-chambre-img-overlay"></div><span class="card-chambre-badge" style="background:<?= $accent ?>"><?= clean($c['categorie_nom']) ?></span><span style="position:absolute;bottom:.7rem;left:.9rem;font-size:.65rem;color:rgba(255,255,255,.7);background:rgba(0,0,0,.45);padding:.2rem .55rem;letter-spacing:.05em">🏢 Étage <?= $c['etage'] ?> · N°<?= clean($c['numero']) ?></span></div><div class="card-chambre-body"><div class="card-chambre-cat" style="color:<?= $accent ?>"><?= clean($c['categorie_nom']) ?></div><div class="card-chambre-name"><?= clean($c['nom']) ?></div><p class="card-chambre-desc"><?= clean(mb_substr($c['description']??'',0,115)) ?>…</p><div class="card-chambre-meta">👥 <?= $c['capacite'] ?> pers. &nbsp;|&nbsp; 📐 <?= $c['superficie'] ?> m²</div><div class="equip-list"><?php foreach(array_slice($equips,0,4) as $e): ?><span class="equip-tag"><?= clean($e) ?></span><?php endforeach; ?><?php if(count($equips)>4): ?><span class="equip-tag" style="opacity:.55">+<?= count($equips)-4 ?></span><?php endif; ?></div><div class="card-chambre-footer"><div class="prix" style="color:<?= $accent ?>"><?= number_format($c['prix_nuit'],0,',',' ') ?> <small style="color:var(--textl)">FCFA / nuit</small></div><a href="index.php?page=reserver&id=<?= $c['id'] ?>&hotel=<?= clean($c['hotel_slug']) ?>" class="btn btn-gold btn-sm">Réserver</a></div></div></div><?php endforeach; ?></div>
<?php else: ?>
<?php foreach($chambres_par_hotel as $hid => $hchambres): $premier = $hchambres[0]; $accent  = $hotel_accents[$hid]['couleur'] ?? '#C8A96E'; $hero    = $hotel_accents[$hid]['hero'] ?? ''; ?>
<div style="margin-bottom:3.5rem"><div style="display:flex;align-items:center;gap:1.5rem;margin-bottom:1.4rem;padding:1.2rem 1.5rem;background:var(--dark);position:relative;overflow:hidden"><?php if($hero): ?><img src="<?= clean($hero) ?>" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;opacity:.12" alt=""><?php endif; ?><div style="position:relative;z-index:1;flex:1"><div style="font-size:.65rem;color:<?= $accent ?>;letter-spacing:.2em;text-transform:uppercase;margin-bottom:.2rem">📍 <?= clean($premier['hotel_ville'] ?? '') ?></div><div style="font-family:'Cormorant Garamond',serif;font-size:1.45rem;color:var(--white)"><?= clean($premier['hotel_nom']) ?></div></div><div style="position:relative;z-index:1;display:flex;gap:.8rem;align-items:center;flex-shrink:0"><span style="font-size:.75rem;color:rgba(255,255,255,.45)"><?= count($hchambres) ?> chambre<?= count($hchambres)>1?'s':'' ?></span><a href="index.php?page=chambres&hotel=<?= clean($premier['hotel_slug']) ?>" style="font-size:.73rem;color:<?= $accent ?>;letter-spacing:.08em;border:1px solid <?= $accent ?>;padding:.35rem .85rem;white-space:nowrap">Voir tout →</a></div></div><div class="chambres-grid"><?php foreach(array_slice($hchambres, 0, 4) as $c): $equips = array_filter(array_map('trim', explode(',', $c['equipements'] ?? ''))); $imgUrl = getChambreImage($c['image_url'] ?? '', $c['categorie_nom']); ?><div class="card-chambre"><div class="card-chambre-img"><img src="<?= clean($imgUrl) ?>" alt="<?= clean($c['nom']) ?>" loading="lazy" onerror="this.src='https://images.unsplash.com/photo-1631049307264-da0ec9d70304?w=800&q=80'"><div class="card-chambre-img-overlay"></div><span class="card-chambre-badge" style="background:<?= $accent ?>"><?= clean($c['categorie_nom']) ?></span></div><div class="card-chambre-body"><div class="card-chambre-cat" style="color:<?= $accent ?>"><?= clean($c['categorie_nom']) ?></div><div class="card-chambre-name"><?= clean($c['nom']) ?></div><p class="card-chambre-desc"><?= clean(mb_substr($c['description']??'',0,100)) ?>…</p><div class="card-chambre-meta">👥 <?= $c['capacite'] ?> pers. &nbsp;|&nbsp; 📐 <?= $c['superficie'] ?> m²</div><div class="equip-list"><?php foreach(array_slice($equips,0,3) as $e): ?><span class="equip-tag"><?= clean($e) ?></span><?php endforeach; ?></div><div class="card-chambre-footer"><div class="prix" style="color:<?= $accent ?>"><?= number_format($c['prix_nuit'],0,',',' ') ?> <small style="color:var(--textl)">FCFA / nuit</small></div><a href="index.php?page=reserver&id=<?= $c['id'] ?>&hotel=<?= clean($c['hotel_slug']) ?>" class="btn btn-gold btn-sm">Réserver</a></div></div></div><?php endforeach; ?></div><?php if(count($hchambres) > 4): ?><div style="text-align:center;margin-top:1rem"><a href="index.php?page=chambres&hotel=<?= clean($premier['hotel_slug']) ?>" class="btn btn-outline-gold">Voir les <?= count($hchambres) ?> chambres de <?= clean($premier['hotel_nom']) ?> →</a></div><?php endif; ?></div><?php endforeach; ?>
<?php endif; ?>
</div></div>
<footer><div class="foot-logo">✦ Groupe Le Grand Luxe ✦</div><p style="margin-top:.4rem;font-size:.8rem;opacity:.4">Abidjan · Yamoussoukro · San-Pédro · Bouaké</p></footer>
<?php elseif ($page === 'login'): ?>
<div class="auth-wrap"><div class="auth-box"><div class="auth-logo"><h2>✦ Grand Luxe</h2><p>ESPACE CLIENT</p></div><form method="POST" action="index.php?page=login"><input type="hidden" name="action" value="login"><div class="form-group"><label>Email *</label><input type="email" name="email" required placeholder="votre@email.com" value="<?= clean($_POST['email']??'') ?>"></div><div class="form-group"><label>Mot de passe *</label><input type="password" name="password" required placeholder="••••••••"></div><button type="submit" class="btn btn-gold" style="width:100%;margin-top:.5rem">Se connecter</button></form><div class="auth-link">Pas encore de compte ? <a href="index.php?page=register">Créer un compte</a></div></div></div>
<?php elseif ($page === 'register'): ?>
<div class="auth-wrap"><div class="auth-box" style="max-width:520px"><div class="auth-logo"><h2>✦ Grand Luxe</h2><p>CRÉER UN COMPTE</p></div><form method="POST" action="index.php?page=register" id="form-register"><input type="hidden" name="action" value="register"><div style="margin-bottom:1.5rem"><label style="font-size:.72rem;letter-spacing:.14em;text-transform:uppercase;color:rgba(255,255,255,.5);display:block;margin-bottom:.6rem">Type de compte *</label><div style="display:grid;grid-template-columns:1fr 1fr;gap:.8rem"><label class="role-card" for="role-user"><input type="radio" name="role" id="role-user" value="user" checked onchange="toggleAdminKey()"><div class="role-card-inner"><div style="font-size:1.8rem;margin-bottom:.4rem">👤</div><div style="font-weight:600;font-size:.88rem">Client</div><div style="font-size:.75rem;opacity:.6;margin-top:.2rem">Réserver des chambres</div></div></label><label class="role-card" for="role-admin"><input type="radio" name="role" id="role-admin" value="admin" onchange="toggleAdminKey()"><div class="role-card-inner"><div style="font-size:1.8rem;margin-bottom:.4rem">👑</div><div style="font-weight:600;font-size:.88rem">Administrateur</div><div style="font-size:.75rem;opacity:.6;margin-top:.2rem">Gérer l'hôtel</div></div></label></div></div><div id="admin-key-section" style="display:none;margin-bottom:1rem"><div class="form-group" style="margin:0"><label style="color:rgba(255,255,255,.55)">Clé administrateur *</label><input type="password" name="admin_key" id="admin-key" placeholder="Entrez la clé secrète admin"></div><div style="font-size:.73rem;color:rgba(200,169,110,.6);margin-top:.4rem;padding:.5rem .7rem;background:rgba(200,169,110,.06);border-left:2px solid rgba(200,169,110,.3)">🔑 La clé admin est définie dans <code style="color:rgba(200,169,110,.8)">includes/config.php</code></div></div><div class="grid-2"><div class="form-group"><label style="color:rgba(255,255,255,.55)">Nom *</label><input type="text" name="nom" required placeholder="Koné" value="<?= clean($_POST['nom']??'') ?>"></div><div class="form-group"><label style="color:rgba(255,255,255,.55)">Prénom *</label><input type="text" name="prenom" required placeholder="Moussa" value="<?= clean($_POST['prenom']??'') ?>"></div></div><div class="form-group"><label style="color:rgba(255,255,255,.55)">Email *</label><input type="email" name="email" required placeholder="moussa@email.com" value="<?= clean($_POST['email']??'') ?>"></div><div class="form-group"><label style="color:rgba(255,255,255,.55)">Téléphone</label><input type="tel" name="telephone" placeholder="+225 07 00 00 00 00" value="<?= clean($_POST['telephone']??'') ?>"></div><div class="grid-2"><div class="form-group"><label style="color:rgba(255,255,255,.55)">Mot de passe * <span style="opacity:.5">(min. 6 car.)</span></label><input type="password" name="password" required placeholder="••••••••"></div><div class="form-group"><label style="color:rgba(255,255,255,.55)">Confirmer *</label><input type="password" name="confirm_password" required placeholder="••••••••"></div></div><button type="submit" class="btn btn-gold" style="width:100%;margin-top:.5rem">Créer mon compte</button></form><div class="auth-link" style="color:rgba(255,255,255,.4)">Déjà un compte ? <a href="index.php?page=login" style="color:var(--gold)">Se connecter</a></div></div></div>
<script>function toggleAdminKey(){const isAdmin=document.getElementById('role-admin').checked;const section=document.getElementById('admin-key-section');const input=document.getElementById('admin-key');section.style.display=isAdmin?'block':'none';input.required=isAdmin;}</script>
<?php elseif ($page === 'reserver'):
if (!isLoggedIn()) { redirect('index.php?page=login'); }
if (!$chambre_detail):
?><div class="section"><div class="empty"><div class="empty-icon">🔍</div><p>Chambre introuvable ou indisponible.</p><a href="index.php?page=hotels" class="btn btn-gold" style="margin-top:1rem">Retour aux hôtels</a></div></div>
<?php else:
$imgUrl  = getChambreImage($chambre_detail['image_url'] ?? '', $chambre_detail['categorie_nom']);
$equips  = array_filter(array_map('trim', explode(',', $chambre_detail['equipements']??'')));
$h_slug  = clean($chambre_detail['hotel_slug'] ?? $hotel_slug);
$h_nom   = clean($chambre_detail['hotel_nom'] ?? '');
$h_ville = clean($chambre_detail['hotel_ville'] ?? '');
$accent  = $hotel_accents[$chambre_detail['hotel_id']]['couleur'] ?? '#C8A96E';
?>
<div style="background:var(--dark);padding:1.5rem 2rem;text-align:center;border-bottom:1px solid rgba(200,169,110,.15)"><div style="font-size:.65rem;color:<?= $accent ?>;letter-spacing:.2em;text-transform:uppercase;margin-bottom:.3rem">📍 <?= $h_ville ?> — <?= $h_nom ?></div><h2 style="font-size:1.8rem;color:var(--white);font-weight:300">Réservation</h2></div>
<div class="section section-cream"><div class="reserver-wrap">
<div style="height:280px;overflow:hidden;position:relative;margin-bottom:1.5rem"><img src="<?= $imgUrl ?>" alt="<?= clean($chambre_detail['nom']) ?>" style="width:100%;height:100%;object-fit:cover;display:block" loading="eager"><div style="position:absolute;inset:0;background:linear-gradient(to top,rgba(0,0,0,.75) 0%,transparent 55%)"></div><div style="position:absolute;bottom:1.2rem;left:1.4rem"><div style="font-size:.62rem;letter-spacing:.2em;text-transform:uppercase;color:<?= $accent ?>;margin-bottom:.2rem"><?= $h_nom ?> · <?= clean($chambre_detail['categorie_nom']) ?> · N°<?= clean($chambre_detail['numero']) ?> · Étage <?= $chambre_detail['etage'] ?></div><div style="font-family:'Cormorant Garamond',serif;font-size:1.8rem;color:var(--white);font-weight:300"><?= clean($chambre_detail['nom']) ?></div></div></div>
<div class="reserver-info"><div class="reserver-info-body" style="width:100%"><div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:1rem"><div><div class="reserver-info-prix" style="color:<?= $accent ?>"><?= number_format($chambre_detail['prix_nuit'],0,',',' ') ?> FCFA <span style="font-size:.8rem;color:rgba(255,255,255,.4)">/nuit</span></div><div style="font-size:.78rem;color:rgba(255,255,255,.4);margin-top:.4rem">👥 <?= $chambre_detail['capacite'] ?> pers. max &nbsp;|&nbsp; 📐 <?= $chambre_detail['superficie'] ?>m² &nbsp;|&nbsp; Étage <?= $chambre_detail['etage'] ?></div></div><?php if(!empty($equips)): ?><div class="equip-list" style="margin:0"><?php foreach(array_slice($equips,0,4) as $e): ?><span class="equip-tag" style="background:rgba(255,255,255,.1);color:rgba(255,255,255,.7)"><?= clean($e) ?></span><?php endforeach; ?></div><?php endif; ?></div></div></div>
<div class="card"><div class="card-head"><h3>Informations de réservation</h3></div><div class="card-body"><form method="POST" action="index.php" id="form-res"><input type="hidden" name="action" value="reserver"><input type="hidden" name="chambre_id" value="<?= $chambre_detail['id'] ?>"><input type="hidden" name="hotel_slug" value="<?= $h_slug ?>"><div class="grid-2"><div class="form-group"><label>Date d'arrivée *</label><input type="date" name="date_arrivee" id="date-arr" required min="<?= date('Y-m-d') ?>" value="<?= clean($_POST['date_arrivee']??'') ?>"></div><div class="form-group"><label>Date de départ *</label><input type="date" name="date_depart" id="date-dep" required min="<?= date('Y-m-d', strtotime('+1 day')) ?>" value="<?= clean($_POST['date_depart']??'') ?>"></div></div><div class="form-group"><label>Nombre de personnes</label><select name="nb_personnes" id="nb-pers"><?php for($i=1;$i<=$chambre_detail['capacite'];$i++): ?><option value="<?= $i ?>" <?= ($i==2)?'selected':'' ?>><?= $i ?> personne<?= $i>1?'s':'' ?></option><?php endfor; ?></select></div><div class="form-group"><label>Message / Demandes spéciales</label><textarea name="message" rows="3" placeholder="Heure d'arrivée estimée, préférences particulières..."></textarea></div><div id="total-box" style="display:none" class="total-box"><div class="total-label">Montant total estimé</div><div class="total-val" id="total-val">—</div><div style="font-size:.75rem;color:rgba(255,255,255,.4);margin-top:.3rem" id="total-detail"></div></div><div style="display:flex;gap:1rem;margin-top:1.5rem;flex-wrap:wrap"><button type="submit" class="btn btn-gold">✓ Confirmer la réservation</button><a href="index.php?page=chambres&hotel=<?= $h_slug ?>" class="btn btn-dark">← Retour aux chambres</a></div></form></div></div>
</div></div>
<script>const prixNuit=<?= (int)$chambre_detail['prix_nuit'] ?>;function updateTotal(){const a=document.getElementById('date-arr').value;const d=document.getElementById('date-dep').value;if(!a||!d){document.getElementById('total-box').style.display='none';return}const nuits=Math.round((new Date(d)-new Date(a))/86400000);if(nuits<=0){document.getElementById('total-box').style.display='none';return}const total=nuits*prixNuit;document.getElementById('total-box').style.display='block';document.getElementById('total-val').textContent=total.toLocaleString('fr-FR')+' FCFA';document.getElementById('total-detail').textContent=nuits+' nuit'+(nuits>1?'s':'')+' × '+prixNuit.toLocaleString('fr-FR')+' FCFA'}document.getElementById('date-arr').addEventListener('change',function(){const arr=new Date(this.value);arr.setDate(arr.getDate()+1);document.getElementById('date-dep').min=arr.toISOString().split('T')[0];updateTotal()});document.getElementById('date-dep').addEventListener('change',updateTotal);</script>
<?php endif; ?>
<?php elseif ($page === 'dashboard'): ?>
<div class="dash-header"><h2>Bonjour, <span><?= clean($_SESSION['user_prenom']) ?></span> 👋</h2><p>Votre espace client — Gérez vos réservations</p></div>
<div style="padding:2rem;max-width:1100px;margin:0 auto"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1.5rem;flex-wrap:wrap;gap:.8rem"><h3 style="font-size:1.6rem">Mes Réservations</h3><a href="index.php?page=chambres" class="btn btn-gold btn-sm">+ Nouvelle réservation</a></div>
<?php if(empty($mes_reservations)): ?><div class="empty"><div class="empty-icon">📋</div><p>Vous n'avez pas encore de réservation.</p><a href="index.php?page=chambres" class="btn btn-gold" style="margin-top:1rem">Découvrir nos chambres</a></div>
<?php else: ?>
<div class="card"><div class="card-body"><table><thead><tr><th>Référence</th><th>Chambre</th><th>Arrivée</th><th>Départ</th><th>Nuits</th><th>Total</th><th>Statut</th><th>Action</th></tr></thead><tbody><?php foreach($mes_reservations as $r): ?><tr><td><strong><?= clean($r['reference']) ?></strong></td><td><?= clean($r['chambre_nom']) ?><br><small style="color:var(--textl)"><?= clean($r['categorie_nom']) ?></small></td><td><?= formatDate($r['date_arrivee']) ?></td><td><?= formatDate($r['date_depart']) ?></td><td><?= $r['nb_nuits'] ?></td><td><strong><?= number_format($r['prix_total'],0,',',' ') ?> FCFA</strong></td><td><?php $bclass=['en_attente'=>'badge-attente','confirmee'=>'badge-confirmee','annulee'=>'badge-annulee','terminee'=>'badge-terminee'];$blabel=['en_attente'=>'En attente','confirmee'=>'Confirmée','annulee'=>'Annulée','terminee'=>'Terminée'];?><span class="badge <?= $bclass[$r['statut']]??'' ?>"><?= $blabel[$r['statut']]??$r['statut'] ?></span></td><td><?php if(in_array($r['statut'],['en_attente','confirmee'])): ?><form method="POST" style="display:inline" onsubmit="return confirm('Annuler cette réservation ?')"><input type="hidden" name="action" value="annuler"><input type="hidden" name="res_id" value="<?= $r['id'] ?>"><button type="submit" class="btn btn-red btn-sm">Annuler</button></form><?php else: ?>—<?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php endif; ?></div>
<?php elseif ($page === 'admin'): ?>
<div class="dash-header"><h2>Administration <span>Grand Luxe</span> 👑</h2><p>Tableau de bord — Gestion complète de l'hôtel</p></div>
<div style="padding:2rem;max-width:1200px;margin:0 auto">
<div class="dash-tabs"><a href="index.php?page=admin&tab=stats" class="dash-tab <?= $tab==='stats'||$tab===''?'active':'' ?>">📊 Tableau de bord</a><a href="index.php?page=admin&tab=reservations" class="dash-tab <?= $tab==='reservations'?'active':'' ?>">📋 Réservations</a><a href="index.php?page=admin&tab=chambres" class="dash-tab <?= $tab==='chambres'?'active':'' ?>">🏨 Chambres</a><a href="index.php?page=admin&tab=hotels" class="dash-tab <?= $tab==='hotels'?'active':'' ?>">🌍 Hôtels</a></div>
<?php if ($tab === 'stats' || $tab === ''): ?>
<div class="stats-grid"><div class="stat-card"><div class="stat-icon">💰</div><div class="stat-val"><?= number_format($admin_stats['revenus_total'],0,',',' ') ?></div><div class="stat-lbl">Revenus totaux (FCFA)</div></div><div class="stat-card"><div class="stat-icon">📈</div><div class="stat-val"><?= number_format($admin_stats['revenus_mois'],0,',',' ') ?></div><div class="stat-lbl">Revenus ce mois (FCFA)</div></div><div class="stat-card"><div class="stat-icon">🌍</div><div class="stat-val"><?= $admin_stats['total_hotels'] ?></div><div class="stat-lbl">Hôtels actifs</div></div><div class="stat-card"><div class="stat-icon">📋</div><div class="stat-val"><?= $admin_stats['total_reservations'] ?></div><div class="stat-lbl">Total réservations</div></div><div class="stat-card"><div class="stat-icon">✅</div><div class="stat-val"><?= $admin_stats['reservations_confirmees'] ?></div><div class="stat-lbl">Confirmées</div></div><div class="stat-card"><div class="stat-icon">⏳</div><div class="stat-val"><?= $admin_stats['reservations_attente'] ?></div><div class="stat-lbl">En attente</div></div><div class="stat-card"><div class="stat-icon">🏨</div><div class="stat-val"><?= $admin_stats['total_chambres'] ?></div><div class="stat-lbl">Chambres totales</div></div><div class="stat-card"><div class="stat-icon">🟢</div><div class="stat-val"><?= $admin_stats['chambres_disponibles'] ?></div><div class="stat-lbl">Disponibles</div></div><div class="stat-card"><div class="stat-icon">👥</div><div class="stat-val"><?= $admin_stats['total_clients'] ?></div><div class="stat-lbl">Clients</div></div></div>
<div class="card"><div class="card-head"><h3>🕒 Dernières réservations</h3></div><div class="card-body"><?php if(empty($recent_reservations)): ?><div class="empty"><p>Aucune réservation.</p></div><?php else: ?><table><thead><tr><th>Référence</th><th>Client</th><th>Chambre</th><th>Arrivée</th><th>Départ</th><th>Total</th><th>Statut</th></tr></thead><tbody><?php foreach($recent_reservations as $r):$bclass=['en_attente'=>'badge-attente','confirmee'=>'badge-confirmee','annulee'=>'badge-annulee','terminee'=>'badge-terminee'];$blabel=['en_attente'=>'En attente','confirmee'=>'Confirmée','annulee'=>'Annulée','terminee'=>'Terminée'];?><tr><td><strong><?= clean($r['reference']) ?></strong></td><td><?= clean($r['client_prenom']) ?> <?= clean($r['client_nom']) ?></td><td><?= clean($r['chambre_nom']) ?></td><td><?= formatDate($r['date_arrivee']) ?></td><td><?= formatDate($r['date_depart']) ?></td><td><?= number_format($r['prix_total'],0,',',' ') ?> FCFA</td><td><span class="badge <?= $bclass[$r['statut']]??'' ?>"><?= $blabel[$r['statut']]??$r['statut'] ?></span></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></div></div>
<?php elseif ($tab === 'reservations'): ?>
<?php if($mailto_url): ?><script>window.location.href = <?= json_encode($mailto_url) ?>;</script><?php endif; ?>
<form method="GET" action="index.php" style="margin-bottom:1.5rem"><input type="hidden" name="page" value="admin"><input type="hidden" name="tab" value="reservations"><div class="filters"><select name="statut" onchange="this.form.submit()"><option value="">Tous statuts</option><option value="en_attente" <?= ($_GET['statut']??'')==='en_attente'?'selected':'' ?>>⏳ En attente</option><option value="confirmee"  <?= ($_GET['statut']??'')==='confirmee'?'selected':'' ?>>✅ Confirmée</option><option value="annulee"    <?= ($_GET['statut']??'')==='annulee'?'selected':'' ?>>❌ Annulée</option><option value="terminee"   <?= ($_GET['statut']??'')==='terminee'?'selected':'' ?>>🏁 Terminée</option></select><input type="text" name="q" placeholder="🔍 Nom, email, référence..." value="<?= clean($_GET['q']??'') ?>" style="min-width:220px"><button type="submit" class="btn btn-gold btn-sm">Filtrer</button><a href="index.php?page=admin&tab=reservations" class="btn btn-dark btn-sm">Réinitialiser</a></div></form>
<?php if(empty($all_reservations)): ?><div class="empty"><div class="empty-icon">📋</div><p>Aucune réservation trouvée.</p></div><?php else: ?>
<div style="margin-bottom:.8rem;font-size:.82rem;color:var(--textl)"><?= count($all_reservations) ?> réservation(s) trouvée(s)<?php $nb_att = count(array_filter($all_reservations, fn($r)=>$r['statut']==='en_attente')); if($nb_att>0): ?>— <strong style="color:var(--orange)"><?= $nb_att ?> en attente de confirmation</strong><?php endif; ?></div>
<?php foreach($all_reservations as $r):$bclass=['en_attente'=>'badge-attente','confirmee'=>'badge-confirmee','annulee'=>'badge-annulee','terminee'=>'badge-terminee'];$blabel=['en_attente'=>'En attente','confirmee'=>'Confirmée','annulee'=>'Annulée','terminee'=>'Terminée'];$isDetail=isset($detail_res)&&$detail_res&&$detail_res['id']==$r['id'];?>
<div class="res-card <?= $r['statut']==='en_attente' ? 'res-card-urgent' : '' ?>"><div class="res-card-head"><div class="res-card-ref"><strong><?= clean($r['reference']) ?></strong><span class="badge <?= $bclass[$r['statut']] ?>"><?= $blabel[$r['statut']] ?></span></div><div class="res-card-date" style="font-size:.75rem;color:var(--textl)">Réservé le <?= formatDate($r['date_reservation']) ?></div></div><div class="res-card-body"><div class="res-info-block"><div class="res-info-label">👤 Client</div><div class="res-info-value"><strong><?= clean($r['client_prenom']) ?> <?= clean($r['client_nom']) ?></strong></div><div class="res-info-sub"><a href="mailto:<?= clean($r['client_email']) ?>?subject=<?= urlencode('[Hôtel Le Grand Luxe] Réservation '.$r['reference']) ?>&body=<?= urlencode('Bonjour '.$r['client_prenom'].' '.$r['client_nom'].",\nConcernant votre réservation ".$r['reference']." :\n") ?>" class="contact-link" title="Envoyer un email">✉️ <?= clean($r['client_email']) ?></a></div><?php if(!empty($r['client_telephone'])): ?><div class="res-info-sub"><a href="tel:<?= clean($r['client_telephone']) ?>" class="contact-link" title="Appeler">📞 <?= clean($r['client_telephone']) ?></a></div><?php endif; ?></div><div class="res-info-block"><div class="res-info-label">🏨 Chambre</div><div class="res-info-value"><strong><?= clean($r['chambre_nom']) ?></strong></div><div class="res-info-sub"><?= clean($r['categorie_nom']) ?> — N°<?= clean($r['chambre_numero']) ?></div></div><div class="res-info-block"><div class="res-info-label">📅 Dates</div><div class="res-info-value"><?= formatDate($r['date_arrivee']) ?></div><div class="res-info-sub">→ <?= formatDate($r['date_depart']) ?> <span style="color:var(--gold-d);font-weight:600">(<?= $r['nb_nuits'] ?> nuit<?= $r['nb_nuits']>1?'s':'' ?>)</span></div><div class="res-info-sub">👥 <?= $r['nb_personnes'] ?> personne<?= $r['nb_personnes']>1?'s':'' ?></div></div><div class="res-info-block"><div class="res-info-label">💰 Montant</div><div class="res-info-value" style="font-family:'Cormorant Garamond',serif;font-size:1.5rem;color:var(--gold)"><?= number_format($r['prix_total'],0,',',' ') ?> FCFA</div><div class="res-info-sub"><?= number_format($r['prix_nuit'],0,',',' ') ?> FCFA × <?= $r['nb_nuits'] ?> nuit<?= $r['nb_nuits']>1?'s':'' ?></div></div></div><?php if(!empty($r['message'])): ?><div class="res-message-box"><strong>💬 Message du client :</strong> <?= clean($r['message']) ?></div><?php endif; ?><div class="res-card-actions"><div class="res-actions-group"><span style="font-size:.72rem;color:var(--textl);text-transform:uppercase;letter-spacing:.1em">Contacter :</span><a href="mailto:<?= clean($r['client_email']) ?>?subject=<?= urlencode('[Hôtel Grand Luxe] Votre réservation '.$r['reference']) ?>&body=<?= urlencode('Bonjour '.$r['client_prenom'].' '.$r['client_nom'].",\nConcernant votre réservation ".$r['reference']." :\n") ?>" class="btn btn-dark btn-sm">✉️ Email</a><?php if(!empty($r['client_telephone'])): ?><a href="tel:<?= clean($r['client_telephone']) ?>" class="btn btn-dark btn-sm">📞 Appeler</a><?php endif; ?><button class="btn btn-dark btn-sm" onclick="copierEmail('<?= clean($r['client_email']) ?>')">📋 Copier email</button></div><div class="res-actions-group"><span style="font-size:.72rem;color:var(--textl);text-transform:uppercase;letter-spacing:.1em">Statut :</span><?php if($r['statut'] === 'en_attente'): ?><form method="POST" style="display:inline"><input type="hidden" name="action" value="confirmer_res"><input type="hidden" name="res_id" value="<?= $r['id'] ?>"><button type="submit" class="btn btn-green btn-sm">✅ Confirmer</button></form><form method="POST" style="display:inline" onsubmit="return confirm('Annuler cette réservation ?')"><input type="hidden" name="action" value="annuler_res_admin"><input type="hidden" name="res_id" value="<?= $r['id'] ?>"><button type="submit" class="btn btn-red btn-sm">❌ Annuler</button></form><?php elseif($r['statut'] === 'confirmee'): ?><form method="POST" style="display:inline"><input type="hidden" name="action" value="update_statut"><input type="hidden" name="res_id" value="<?= $r['id'] ?>"><input type="hidden" name="statut" value="terminee"><button type="submit" class="btn btn-dark btn-sm">🏁 Marquer terminée</button></form><form method="POST" style="display:inline" onsubmit="return confirm('Annuler cette réservation confirmée ?')"><input type="hidden" name="action" value="annuler_res_admin"><input type="hidden" name="res_id" value="<?= $r['id'] ?>"><button type="submit" class="btn btn-red btn-sm">❌ Annuler</button></form><?php elseif($r['statut'] === 'annulee'): ?><form method="POST" style="display:inline"><input type="hidden" name="action" value="confirmer_res"><input type="hidden" name="res_id" value="<?= $r['id'] ?>"><button type="submit" class="btn btn-green btn-sm">↩️ Rétablir & Confirmer</button></form><?php else: ?><span style="font-size:.8rem;color:var(--textl);font-style:italic">Séjour terminé</span><?php endif; ?><form method="POST" style="display:inline;margin-left:.5rem"><input type="hidden" name="action" value="update_statut"><input type="hidden" name="res_id" value="<?= $r['id'] ?>"><select name="statut" style="font-size:.75rem;padding:.32rem .5rem;border:1px solid rgba(0,0,0,.15);background:var(--white);font-family:'Jost',sans-serif" onchange="this.form.submit()"><option value="">— Changer statut —</option><option value="en_attente"  <?= $r['statut']==='en_attente'?'disabled':'' ?>>En attente</option><option value="confirmee"   <?= $r['statut']==='confirmee'?'disabled':'' ?>>Confirmée</option><option value="annulee"     <?= $r['statut']==='annulee'?'disabled':'' ?>>Annulée</option><option value="terminee"    <?= $r['statut']==='terminee'?'disabled':'' ?>>Terminée</option></select></form></div></div></div><?php endforeach; ?>
<?php endif; ?>
<script>function copierEmail(email){navigator.clipboard.writeText(email).then(()=>{const btn=event.target;const orig=btn.textContent;btn.textContent='✓ Copié !';btn.style.background='var(--green)';setTimeout(()=>{btn.textContent=orig;btn.style.background='';},2000);}).catch(()=>{prompt('Copiez cet email :',email);});}</script>
<?php elseif ($tab === 'chambres'): ?>
<div style="display:flex;gap:.8rem;margin-bottom:1.5rem;flex-wrap:wrap;align-items:center"><?php foreach($hotels as $hf): ?><a href="index.php?page=admin&tab=chambres&hotel_id=<?= $hf['id'] ?>" class="btn btn-sm <?= $admin_hotel_id===$hf['id']?'btn-gold':'btn-outline-gold' ?>">🏨 <?= clean($hf['ville']) ?></a><?php endforeach; ?><?php if($admin_hotel_id): ?><a href="index.php?page=admin&tab=chambres" class="btn btn-dark btn-sm">✕ Tous</a><?php endif; ?><span style="font-size:.78rem;color:var(--textl);margin-left:auto"><?= count($chambres) ?> chambre<?= count($chambres)>1?'s':'' ?></span><button class="btn btn-gold btn-sm" onclick="document.getElementById('add-form').style.display=document.getElementById('add-form').style.display==='none'?'block':'none'">+ Ajouter une chambre</button></div>
<div class="add-form-box" id="add-form" style="display:none;margin-bottom:1.8rem"><h4>➕ Nouvelle chambre</h4><form method="POST" action="index.php?page=admin&tab=chambres"><input type="hidden" name="action" value="add_chambre"><div class="grid-4"><div class="form-group"><label>Hôtel *</label><select name="hotel_id" required><option value="">Choisir l'hôtel...</option><?php foreach($hotels as $hf): ?><option value="<?= $hf['id'] ?>" <?= $admin_hotel_id===$hf['id']?'selected':'' ?>><?= clean($hf['nom']) ?> — <?= clean($hf['ville']) ?></option><?php endforeach; ?></select></div><div class="form-group"><label>Catégorie *</label><select name="categorie_id" required><option value="">Choisir...</option><?php foreach($categories as $cat): ?><option value="<?= $cat['id'] ?>"><?= clean($cat['icone']??'') ?> <?= clean($cat['nom']) ?></option><?php endforeach; ?></select></div><div class="form-group"><label>Prix/nuit (FCFA) *</label><input type="number" name="prix_nuit" required placeholder="45000" min="1000" step="500"></div><div class="form-group"><label>Capacité</label><input type="number" name="capacite" value="2" min="1" max="10"></div></div><div class="grid-2"><div class="form-group"><label>Numéro de chambre *</label><input type="text" name="numero" required placeholder="ex: 205 (unique par hôtel)"></div><div class="form-group"><label>Nom de la chambre *</label><input type="text" name="nom" required placeholder="ex: Suite Deluxe Vue Piscine"></div></div><div class="grid-2"><div class="form-group"><label>Superficie (m²)</label><input type="number" name="superficie" placeholder="35"></div><div class="form-group"><label>Étage</label><input type="number" name="etage" value="1" min="0" max="50"></div></div><div class="form-group"><label>Image URL (Unsplash recommandé)</label><input type="text" name="image_url" placeholder="https://images.unsplash.com/..."></div><div class="form-group"><label>Description</label><textarea name="description" rows="3" placeholder="Description détaillée de la chambre..."></textarea></div><div class="form-group"><label>Équipements (séparés par virgule)</label><input type="text" name="equipements" placeholder="WiFi gratuit,TV 50&quot;,Climatisation,Balcon,Mini-bar"></div><div style="display:flex;gap:1rem;margin-top:.5rem;flex-wrap:wrap"><button type="submit" class="btn btn-gold">✓ Ajouter la chambre</button><button type="button" class="btn btn-dark" onclick="document.getElementById('add-form').style.display='none'">Annuler</button></div></form></div>
<?php if(empty($chambres)): ?><div class="empty"><div class="empty-icon">🏨</div><p>Aucune chambre<?= $admin_hotel_id?' pour cet hôtel':'' ?>.</p></div><?php else:$ch_par_hotel=[];foreach($chambres as $c){$ch_par_hotel[$c['hotel_nom']][]=$c;}foreach($ch_par_hotel as $hnom=>$hchambres):$first=$hchambres[0];?>
<div style="margin-bottom:2rem"><div style="background:var(--dark);padding:.8rem 1.2rem;display:flex;justify-content:space-between;align-items:center;margin-bottom:.8rem"><div style="font-family:'Cormorant Garamond',serif;font-size:1.1rem;color:var(--gold)"><?= clean($hnom) ?></div><span style="font-size:.72rem;color:rgba(255,255,255,.4)"><?= count($hchambres) ?> chambre<?= count($hchambres)>1?'s':'' ?></span></div><div class="card"><div class="card-body" style="padding:0"><table><thead><tr><th>N°</th><th>Nom</th><th>Catégorie</th><th>Prix/nuit</th><th>Cap.</th><th>Étage</th><th>Statut</th><th>Actions</th></tr></thead><tbody><?php foreach($hchambres as $c): ?><tr><td><strong><?= clean($c['numero']) ?></strong></td><td style="max-width:180px"><?php if($c['image_url']): ?><img src="<?= clean($c['image_url']) ?>" style="width:36px;height:36px;object-fit:cover;vertical-align:middle;margin-right:.5rem"><?php endif; ?><?= clean($c['nom']) ?></td><td><?= clean($c['categorie_nom']) ?></td><td style="white-space:nowrap"><strong style="color:var(--gold-d)"><?= number_format($c['prix_nuit'],0,',',' ') ?> FCFA</strong></td><td><?= $c['capacite'] ?> pers.</td><td>Ét. <?= $c['etage'] ?></td><td><span class="badge <?= $c['disponible']?'badge-dispo':'badge-indispo' ?>"><?= $c['disponible']?'Dispo':'Indispo' ?></span></td><td style="display:flex;gap:.3rem;flex-wrap:wrap"><form method="POST" style="display:inline"><input type="hidden" name="action" value="toggle_dispo"><input type="hidden" name="chambre_id" value="<?= $c['id'] ?>"><button type="submit" class="btn <?= $c['disponible']?'btn-orange':'btn-green' ?> btn-sm"><?= $c['disponible']?'Bloquer':'Activer' ?></button></form><form method="POST" style="display:inline" onsubmit="return confirm('Supprimer la chambre n°<?= clean($c['numero']) ?> ?')"><input type="hidden" name="action" value="delete_chambre"><input type="hidden" name="chambre_id" value="<?= $c['id'] ?>"><button type="submit" class="btn btn-red btn-sm">✕</button></form></td></tr><?php endforeach; ?></tbody></table></div></div></div><?php endforeach; ?><?php endif; ?>
<?php elseif ($tab === 'hotels'): ?>
<div style="margin-bottom:1.5rem;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.8rem"><h3 style="font-size:1.5rem">🌍 Gestion des hôtels (<?= count($hotels) ?>)</h3></div>
<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:1.5rem"><?php foreach($hotels as $h):$nb_total=$db->prepare("SELECT COUNT(*) FROM chambres WHERE hotel_id=?");$nb_total->execute([$h['id']]);$nbt=$nb_total->fetchColumn();$nb_dispo=$db->prepare("SELECT COUNT(*) FROM chambres WHERE hotel_id=? AND disponible=1");$nb_dispo->execute([$h['id']]);$nbd=$nb_dispo->fetchColumn();$rev_h=$db->prepare("SELECT COALESCE(SUM(prix_total),0) FROM reservations WHERE hotel_id=? AND statut IN ('confirmee','terminee')");$rev_h->execute([$h['id']]);$rev=$rev_h->fetchColumn();$res_h=$db->prepare("SELECT COUNT(*) FROM reservations WHERE hotel_id=?");$res_h->execute([$h['id']]);$nres=$res_h->fetchColumn();?>
<div class="card" style="overflow:hidden"><div style="height:120px;position:relative;background:var(--dark2)"><?php if($h['image_hero']): ?><img src="<?= clean($h['image_hero']) ?>" style="width:100%;height:100%;object-fit:cover;opacity:.6"><?php endif; ?><div style="position:absolute;inset:0;padding:1rem 1.2rem;display:flex;flex-direction:column;justify-content:flex-end"><div style="font-size:.6rem;color:<?= clean($h['couleur_accent']) ?>;letter-spacing:.2em;text-transform:uppercase">📍 <?= clean($h['ville']) ?></div><div style="font-family:'Cormorant Garamond',serif;font-size:1.15rem;color:var(--white)"><?= clean($h['nom']) ?></div></div><span style="position:absolute;top:.8rem;right:.8rem;background:<?= $h['actif']?'rgba(39,174,96,.8)':'rgba(192,57,43,.8)' ?>;color:#fff;font-size:.62rem;padding:.2rem .6rem;border-radius:2px"><?= $h['actif']?'Actif':'Inactif' ?></span></div><div class="card-body" style="padding:1rem 1.2rem"><div style="display:grid;grid-template-columns:1fr 1fr;gap:.6rem;margin-bottom:1rem;font-size:.82rem"><div style="text-align:center;padding:.5rem;background:var(--cream)"><div style="font-size:1.2rem;font-weight:600;color:var(--gold-d)"><?= $nbt ?></div><div style="font-size:.68rem;color:var(--textl)">Chambres</div></div><div style="text-align:center;padding:.5rem;background:var(--cream)"><div style="font-size:1.2rem;font-weight:600;color:var(--green)"><?= $nbd ?></div><div style="font-size:.68rem;color:var(--textl)">Disponibles</div></div><div style="text-align:center;padding:.5rem;background:var(--cream)"><div style="font-size:1.2rem;font-weight:600"><?= $nres ?></div><div style="font-size:.68rem;color:var(--textl)">Réservations</div></div><div style="text-align:center;padding:.5rem;background:var(--cream)"><div style="font-size:.85rem;font-weight:600;color:var(--gold-d)"><?= number_format($rev,0,',',' ') ?></div><div style="font-size:.68rem;color:var(--textl)">Revenus FCFA</div></div></div><div style="display:flex;gap:.5rem;flex-wrap:wrap"><a href="index.php?page=chambres&hotel=<?= $h['slug'] ?>" target="_blank" class="btn btn-dark btn-sm">🛏️ Voir</a><a href="index.php?page=admin&tab=chambres&hotel_id=<?= $h['id'] ?>" class="btn btn-gold btn-sm">⚙️ Chambres</a><a href="index.php?page=admin&tab=reservations&hotel_id=<?= $h['id'] ?>" class="btn btn-outline-gold btn-sm">📋 Réservations</a></div></div></div><?php endforeach; ?></div>
<?php endif; ?>
</div>
<?php endif; ?>

<!-- === MODULES EXTENSIONS === -->
<?php
// === BLOG ===
if ($page === 'blog' || $page === 'blog_admin'):
    if (isset($db)) blog_handle_post($db);
    blog_render($db ?? getDB());
endif;

// === BOUTIQUE ===
if (in_array($page, ['shop','shop_panier','shop_checkout','shop_commandes'])):
    if (isset($db)) shop_handle_post($db);
    shop_render($db ?? getDB(), $page);
endif;
if ($page === 'shop_admin'):
    if (isset($db)) shop_handle_post($db);
    shop_render($db ?? getDB(), 'shop_admin');
endif;

// === RENDEZ-VOUS ===
if (in_array($page, ['rdv','rdv_booking','rdv_mes_rdv'])):
    rdv_render($db ?? getDB(), $page);
endif;
if ($page === 'rdv_admin'):
    rdv_render($db ?? getDB(), 'rdv_admin');
endif;

// === ANNONCES ===
if (in_array($page, ['annonces','annonce_detail','annonce_new','annonce_mes'])):
    ann_render($db ?? getDB(), $page);
endif;
if ($page === 'annonces_admin'):
    ann_render($db ?? getDB(), 'annonces_admin');
endif;

// === HÔTEL AVANCÉ ===
if ($page === 'facturation'):     page_facturation($db ?? getDB()); endif;
if ($page === 'gestion_clients'): page_gestion_clients($db ?? getDB()); endif;
if ($page === 'stats_avancees'):  page_stats_avancees($db ?? getDB()); endif;
?>
</body>
</html>