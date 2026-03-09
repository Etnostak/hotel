<?php
/**
 * ============================================
 * MODULE E-COMMERCE / BOUTIQUE — GRAND LUXE
 * ============================================
 * Pages : shop, shop_panier, shop_checkout, shop_commandes, shop_facture
 * Admin : shop_admin
 */

// ---- Panier (session) ----
function shop_panier_get() {
    return $_SESSION['panier'] ?? [];
}
function shop_panier_set($panier) {
    $_SESSION['panier'] = $panier;
}
function shop_panier_total($panier, $db) {
    $total = 0;
    foreach ($panier as $pid => $qte) {
        $s = $db->prepare("SELECT prix, prix_promo FROM shop_produits WHERE id=?");
        $s->execute([$pid]);
        $p = $s->fetch();
        if ($p) $total += ($p['prix_promo'] ?: $p['prix']) * $qte;
    }
    return $total;
}

// ---- Générer référence facture ----
function shop_gen_facture_ref() {
    return 'FAC-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid(rand(),true)),0,5));
}

// ---- Actions POST ----
function shop_handle_post($db) {
    $action = clean($_POST['action'] ?? '');

    // Ajouter au panier
    if ($action === 'shop_add_cart') {
        $pid = (int)($_POST['produit_id'] ?? 0);
        $qte = max(1, (int)($_POST['quantite'] ?? 1));
        $s   = $db->prepare("SELECT id, stock, actif FROM shop_produits WHERE id=?");
        $s->execute([$pid]);
        $p = $s->fetch();
        if (!$p || !$p['actif']) { setFlash('error', 'Produit indisponible.'); redirect('index.php?page=shop'); }
        $panier = shop_panier_get();
        $panier[$pid] = min(($panier[$pid] ?? 0) + $qte, $p['stock']);
        shop_panier_set($panier);
        setFlash('success', '✅ Produit ajouté au panier ! <a href="index.php?page=shop_panier" style="color:var(--gold-d);font-weight:600">Voir le panier →</a>');
        redirect('index.php?page=shop');
    }

    // Mettre à jour panier
    if ($action === 'shop_update_cart') {
        $panier = shop_panier_get();
        foreach ($_POST['qte'] ?? [] as $pid => $qte) {
            $pid = (int)$pid; $qte = max(0, (int)$qte);
            if ($qte === 0) unset($panier[$pid]); else $panier[$pid] = $qte;
        }
        shop_panier_set($panier);
        setFlash('success', 'Panier mis à jour.');
        redirect('index.php?page=shop_panier');
    }

    // Passer commande avec mode de paiement
    if ($action === 'shop_checkout') {
        requireLogin();
        $panier = shop_panier_get();
        if (empty($panier)) { setFlash('error', 'Panier vide.'); redirect('index.php?page=shop_panier'); }
        $adresse       = clean($_POST['adresse'] ?? '');
        $note          = clean($_POST['note'] ?? '');
        $mode_paiement = clean($_POST['mode_paiement'] ?? 'en_attente');
        $tel_mobile    = clean($_POST['tel_mobile'] ?? '');
        $valid_modes   = ['wave','orange_money','moov_money','carte_bancaire','especes','virement'];
        if (!in_array($mode_paiement, $valid_modes)) $mode_paiement = 'en_attente';
        if (!$adresse) { setFlash('error', 'Adresse de livraison requise.'); redirect('index.php?page=shop_checkout'); }

        // Valider numéro mobile si paiement mobile
        $mobiles = ['wave','orange_money','moov_money'];
        if (in_array($mode_paiement, $mobiles) && !$tel_mobile) {
            setFlash('error', 'Numéro de téléphone requis pour le paiement mobile.');
            redirect('index.php?page=shop_checkout');
        }

        $total = shop_panier_total($panier, $db);
        $ref   = 'CMD-' . strtoupper(substr(md5(uniqid(rand(),true)),0,8));

        // Statut selon mode paiement (carte/mobile = "payée" directement, autres = en_attente)
        $statut_cmd = in_array($mode_paiement, ['wave','orange_money','moov_money','carte_bancaire']) ? 'payee' : 'en_attente';

        $db->prepare("INSERT INTO shop_commandes (reference, utilisateur_id, montant_total, adresse_livraison, note, mode_paiement, tel_paiement, statut) VALUES (?,?,?,?,?,?,?,?)")
           ->execute([$ref, $_SESSION['user_id'], $total, $adresse, $note, $mode_paiement, $tel_mobile, $statut_cmd]);
        $cmd_id = $db->lastInsertId();

        foreach ($panier as $pid => $qte) {
            $s = $db->prepare("SELECT nom, prix, prix_promo FROM shop_produits WHERE id=?");
            $s->execute([$pid]);
            $p = $s->fetch();
            if ($p) {
                $pu = $p['prix_promo'] ?: $p['prix'];
                $db->prepare("INSERT INTO shop_commande_lignes (commande_id,produit_id,nom_produit,prix_unitaire,quantite) VALUES (?,?,?,?,?)")
                   ->execute([$cmd_id,$pid,$p['nom'],$pu,$qte]);
                $db->prepare("UPDATE shop_produits SET stock=stock-? WHERE id=?")->execute([$qte,$pid]);
            }
        }

        // Générer facture automatiquement
        $fac_ref = shop_gen_facture_ref();
        $db->prepare("INSERT INTO shop_factures (reference, commande_id, montant_ht, tva, montant_ttc, mode_paiement) VALUES (?,?,?,?,?,?)")
           ->execute([$fac_ref, $cmd_id, round($total/1.18), round($total - $total/1.18), $total, $mode_paiement]);

        shop_panier_set([]);
        $labels_mode = ['wave'=>'Wave','orange_money'=>'Orange Money','moov_money'=>'Moov Money','carte_bancaire'=>'Carte bancaire','especes'=>'Espèces','virement'=>'Virement bancaire'];
        $label_m = $labels_mode[$mode_paiement] ?? $mode_paiement;
        setFlash('success', "✅ Commande <strong>$ref</strong> confirmée ! Mode de paiement : <strong>$label_m</strong>. <a href='index.php?page=shop_commandes' style='color:var(--gold-d)'>Voir mes commandes →</a>");
        redirect('index.php?page=shop_commandes');
    }

    // Admin : ajouter produit
    if ($action === 'shop_add_produit') {
        requireAdmin();
        $nom     = clean($_POST['nom'] ?? '');
        $cat_id  = (int)($_POST['categorie_id'] ?? 0) ?: null;
        $prix    = (int)($_POST['prix'] ?? 0);
        $promo   = (int)($_POST['prix_promo'] ?? 0) ?: null;
        $stock   = (int)($_POST['stock'] ?? 0);
        $desc    = clean($_POST['description'] ?? '');
        $img     = clean($_POST['image_url'] ?? '');
        $vedette = (int)(!empty($_POST['vedette']));
        $slug    = blog_slug($nom) . '-' . time();
        if (!$nom || !$prix) { setFlash('error', 'Nom et prix requis.'); redirect('index.php?page=shop_admin'); }
        $db->prepare("INSERT INTO shop_produits (nom,slug,categorie_id,prix,prix_promo,stock,description,image_url,vedette) VALUES (?,?,?,?,?,?,?,?,?)")
           ->execute([$nom,$slug,$cat_id,$prix,$promo,$stock,$desc,$img,$vedette]);
        setFlash('success', 'Produit ajouté.');
        redirect('index.php?page=shop_admin');
    }

    // Admin : toggle actif produit
    if ($action === 'shop_toggle_produit') {
        requireAdmin();
        $id = (int)($_POST['produit_id'] ?? 0);
        $db->prepare("UPDATE shop_produits SET actif=1-actif WHERE id=?")->execute([$id]);
        redirect('index.php?page=shop_admin');
    }

    // Admin : supprimer produit
    if ($action === 'shop_delete_produit') {
        requireAdmin();
        $id = (int)($_POST['produit_id'] ?? 0);
        $db->prepare("DELETE FROM shop_produits WHERE id=?")->execute([$id]);
        setFlash('success', 'Produit supprimé.');
        redirect('index.php?page=shop_admin');
    }

    // Admin : changer statut commande
    if ($action === 'shop_update_commande') {
        requireAdmin();
        $id     = (int)($_POST['commande_id'] ?? 0);
        $statut = clean($_POST['statut'] ?? '');
        $valid  = ['en_attente','payee','expediee','livree','annulee'];
        if ($id && in_array($statut, $valid)) {
            $db->prepare("UPDATE shop_commandes SET statut=? WHERE id=?")->execute([$statut,$id]);
            setFlash('success', 'Statut mis à jour.');
        }
        redirect('index.php?page=shop_admin&tab=commandes');
    }

    // Initialiser les produits de démo si la table est vide
    if ($action === 'shop_init_produits') {
        requireAdmin();
        shop_insert_demo_produits($db);
        setFlash('success', '✅ Catalogue démo chargé avec succès !');
        redirect('index.php?page=shop_admin');
    }
}

// ---- Insérer produits de démo ----
function shop_insert_demo_produits($db) {
    // Vérifier/créer les catégories
    $cats_def = [
        ['Parfums & Cosmétiques', 'parfums', '🌸'],
        ['Épicerie Fine',         'epicerie', '🍾'],
        ['Bien-être & Spa',       'spa',      '🧖'],
        ['Mode & Accessoires',    'mode',     '👜'],
        ['Art & Décoration',      'deco',     '🎨'],
        ['Coffrets Cadeaux',      'cadeaux',  '🎁'],
    ];
    $cat_ids = [];
    foreach ($cats_def as [$nom, $slug, $icone]) {
        $chk = $db->prepare("SELECT id FROM shop_categories WHERE slug=?");
        $chk->execute([$slug]);
        $row = $chk->fetch();
        if ($row) {
            $cat_ids[$slug] = $row['id'];
        } else {
            $db->prepare("INSERT INTO shop_categories (nom,slug,icone) VALUES (?,?,?)")->execute([$nom,$slug,$icone]);
            $cat_ids[$slug] = $db->lastInsertId();
        }
    }

    // Produits (nom, cat_slug, prix, prix_promo, stock, description, image_url, vedette)
    $produits = [
        // === PARFUMS & COSMÉTIQUES ===
        ['Eau de Parfum Rose Oud 100ml', 'parfums', 45000, null, 25,
         'Fragrance orientale luxueuse aux notes de rose de Damas et oud. Longue tenue 24h.',
         'https://images.unsplash.com/photo-1523293182086-7651a899d37f?w=500&q=80', 1],
        ['Coffret Parfum Prestige', 'parfums', 85000, 72000, 10,
         'Coffret exclusif : eau de parfum 50ml + lotion corps + savon artisanal.',
         'https://images.unsplash.com/photo-1541643600914-78b084683702?w=500&q=80', 1],
        ['Savon Artisanal au Karité', 'parfums', 4500, null, 80,
         'Savon surgras au beurre de karité du Burkina Faso. Peau douce et nourrie.',
         'https://images.unsplash.com/photo-1607006483924-1c5ab2f9e7e7?w=500&q=80', 0],
        ['Huile Précieuse Argan & Rose', 'parfums', 18000, null, 30,
         'Huile sèche multi-usages visage, corps et cheveux. 100% naturelle.',
         'https://images.unsplash.com/photo-1608248543803-ba4f8c70ae0b?w=500&q=80', 0],
        ['Crème Hydratante Luxe', 'parfums', 22000, 18000, 20,
         'Crème riche à la bave d\'escargot et acide hyaluronique. Anti-âge.',
         'https://images.unsplash.com/photo-1620916566398-39f1143ab7be?w=500&q=80', 0],
        ['Gel Douche Premium Oud', 'parfums', 8500, null, 50,
         'Gel douche onctueux aux extraits d\'oud et bois de santal. 300ml.',
         'https://images.unsplash.com/photo-1556228720-195a672e8a03?w=500&q=80', 0],
        ['Baume Lèvres Miel & Vanille', 'parfums', 3200, null, 100,
         'Baume nourrissant et réparateur au miel et beurre de cacao.',
         'https://images.unsplash.com/photo-1583449457439-c5cbdb7da2b3?w=500&q=80', 0],
        ['Masque Visage Or 24K', 'parfums', 35000, 28000, 15,
         'Masque peel-off à la poudre d\'or. Éclat et fermeté garantis.',
         'https://images.unsplash.com/photo-1596755389378-c31d21fd1273?w=500&q=80', 1],

        // === ÉPICERIE FINE ===
        ['Coffret Thés du Monde', 'epicerie', 28000, null, 20,
         'Sélection de 12 thés premium : Darjeeling, Gyokuro, Earl Grey blue flower.',
         'https://images.unsplash.com/photo-1556679343-c7306c1976bc?w=500&q=80', 1],
        ['Champagne Brut Millésimé 2019', 'epicerie', 95000, null, 8,
         'Champagne grand cru, notes d\'agrumes et brioche. Bouteille 75cl.',
         'https://images.unsplash.com/photo-1578911373434-0cb395d2cbfb?w=500&q=80', 1],
        ['Miel Pur du Terroir 500g', 'epicerie', 12000, null, 40,
         'Miel toutes fleurs récolté localement. Non pasteurisé, brut et naturel.',
         'https://images.unsplash.com/photo-1471943038374-23f8e57adc64?w=500&q=80', 0],
        ['Café Grand Cru Éthiopie 250g', 'epicerie', 15000, null, 35,
         'Arabica Yirgacheffe, notes de jasmin et pêche. Torréfaction artisanale.',
         'https://images.unsplash.com/photo-1447933601403-0c6688de566e?w=500&q=80', 0],
        ['Confiture Artisanale Mangue-Passion', 'epicerie', 7500, null, 60,
         'Confiture maison à la mangue Amélie et fruit de la passion. 300g.',
         'https://images.unsplash.com/photo-1586201375761-83865001e31c?w=500&q=80', 0],
        ['Huile d\'Olive Extra Vierge Premium', 'epicerie', 18000, null, 25,
         'Huile d\'olive AOP première pression à froid. Bouteille 500ml.',
         'https://images.unsplash.com/photo-1474979266404-7eaacbcd87c5?w=500&q=80', 0],
        ['Chocolat Noir Grand Cru 85%', 'epicerie', 9500, null, 45,
         'Tablette de chocolat noir single origin Ghana. Notes fruitées intenses.',
         'https://images.unsplash.com/photo-1606312619070-d48b4c652a52?w=500&q=80', 0],
        ['Assortiment Biscuits Fins', 'epicerie', 11000, 9000, 30,
         'Boîte métal de 24 biscuits artisanaux : sablés, tuiles, langues de chat.',
         'https://images.unsplash.com/photo-1558961363-fa8fdf82db35?w=500&q=80', 0],
        ['Vinaigre Balsamique 25 ans', 'epicerie', 55000, null, 6,
         'Aceto Balsamico Tradizionale di Modena, vieilli 25 ans en barriques. 100ml.',
         'https://images.unsplash.com/photo-1573482567689-d60033d21f89?w=500&q=80', 0],
        ['Rhum Arrangé Maison Vanille', 'epicerie', 38000, null, 12,
         'Rhum blanc arrangé à la vanille de Madagascar. Bouteille 70cl, 40°.',
         'https://images.unsplash.com/photo-1527281400683-1aae777175f8?w=500&q=80', 0],

        // === BIEN-ÊTRE & SPA ===
        ['Coffret Hammam Complet', 'spa', 65000, 55000, 12,
         'Gant kessa, savon beldi noir, rhassoul, huile d\'argan. Rituel hammam complet.',
         'https://images.unsplash.com/photo-1540555700478-4be289fbecef?w=500&q=80', 1],
        ['Bougie Parfumée Soja & Bambou', 'spa', 14000, null, 40,
         'Bougie artisanale au soja, 50h de combustion, parfum bambou et vétiver.',
         'https://images.unsplash.com/photo-1602874801007-bd458b432e49?w=500&q=80', 0],
        ['Diffuseur Huiles Essentielles', 'spa', 28000, null, 18,
         'Diffuseur ultrasonique en bois de bambou avec 6 huiles essentielles BIO.',
         'https://images.unsplash.com/photo-1608571423902-eed4a5ad8108?w=500&q=80', 0],
        ['Sel de Bain Rose Himalaya 500g', 'spa', 8500, null, 55,
         'Cristaux de sel rose de l\'Himalaya aux pétales de rose séchés. Détox.',
         'https://images.unsplash.com/photo-1600428610165-e5cc55d05e74?w=500&q=80', 0],
        ['Kit Yoga Premium', 'spa', 45000, 38000, 8,
         'Tapis antidérapant 6mm + 2 blocs + sangle + sac de transport. Natural rubber.',
         'https://images.unsplash.com/photo-1544367567-0f2fcb009e0b?w=500&q=80', 0],
        ['Tisanes Bio Relaxation x20', 'spa', 6500, null, 70,
         'Mélange camomille, lavande, mélisse. Idéal avant coucher. Agriculture BIO.',
         'https://images.unsplash.com/photo-1564890369478-c89ca3bf545e?w=500&q=80', 0],
        ['Gua Sha Quartz Rose', 'spa', 12000, null, 30,
         'Outil de massage facial en quartz rose authentique. Drainage lymphatique.',
         'https://images.unsplash.com/photo-1615396062064-3f2a2f4aa91a?w=500&q=80', 0],

        // === MODE & ACCESSOIRES ===
        ['Sac en Cuir Tressé Artisanal', 'mode', 75000, null, 8,
         'Sac à main en cuir véritable tressé main par artisans locaux. Plusieurs coloris.',
         'https://images.unsplash.com/photo-1548036328-c9fa89d128fa?w=500&q=80', 1],
        ['Foulard Soie Pure 90x90', 'mode', 35000, 28000, 15,
         'Carré de soie imprimé motifs africains. 90×90 cm. Twill de soie 100%.',
         'https://images.unsplash.com/photo-1601762603339-fd61e28b698a?w=500&q=80', 0],
        ['Bracelet Or 18K & Diamant', 'mode', 185000, null, 4,
         'Bracelet chaîne en or 18 carats, sertissage diamant 0.10ct. Fermoir sécurisé.',
         'https://images.unsplash.com/photo-1611591437281-460bfbe1220a?w=500&q=80', 1],
        ['Chapeau Panama Artisanal', 'mode', 42000, null, 10,
         'Panama hat véritable, tressé main en Équateur. Classe 8. Ruban marine.',
         'https://images.unsplash.com/photo-1521369909029-2afed882baee?w=500&q=80', 0],
        ['Lunettes de Soleil Luxe UV400', 'mode', 55000, 45000, 12,
         'Monture acétate, verres polarisants catégorie 3. Protection UV400 totale.',
         'https://images.unsplash.com/photo-1511499767150-a48a237f0083?w=500&q=80', 0],
        ['Ceinture Cuir Crocodile Print', 'mode', 22000, null, 20,
         'Ceinture en cuir véritable finition crocodile. Boucle dorée. Largeur 3cm.',
         'https://images.unsplash.com/photo-1624222247344-550fb60583dc?w=500&q=80', 0],
        ['Portefeuille Cuir RFID', 'mode', 28000, null, 25,
         'Portefeuille slim en cuir nappa avec protection RFID. 8 emplacements cartes.',
         'https://images.unsplash.com/photo-1627123424574-724758594e93?w=500&q=80', 0],

        // === ART & DÉCORATION ===
        ['Tableau Batik Africain 50x70', 'deco', 55000, null, 6,
         'Œuvre originale sur tissu batik, thème savane africaine. Encadrée.',
         'https://images.unsplash.com/photo-1578301978693-85fa9c0320b9?w=500&q=80', 1],
        ['Sculpture Bronze Femme', 'deco', 145000, null, 3,
         'Statuette en bronze coulé à la cire perdue. Artisan local. H.30cm.',
         'https://images.unsplash.com/photo-1558618666-fcd25c85cd64?w=500&q=80', 1],
        ['Vase Céramique Fait Main', 'deco', 32000, null, 12,
         'Vase en céramique émaillée motifs géométriques, collection exclusive.',
         'https://images.unsplash.com/photo-1565193566173-7a0ee3dbe261?w=500&q=80', 0],
        ['Photophore Cuivre Martelé', 'deco', 18500, null, 20,
         'Porte-bougie en cuivre martelé à la main. Jeu d\'ombres décoratif.',
         'https://images.unsplash.com/photo-1543946207-39bd91e70ca7?w=500&q=80', 0],
        ['Tapis Berbère Laine 120x180', 'deco', 125000, 98000, 4,
         'Tapis berbère tissé main, laine naturelle, motifs géométriques. 120×180cm.',
         'https://images.unsplash.com/photo-1558618047-3c8c76ca7d13?w=500&q=80', 0],
        ['Coussin Brodé Soie', 'deco', 22000, null, 15,
         'Coussin 45×45cm en soie brodée motifs floraux. Garnissage plumes.',
         'https://images.unsplash.com/photo-1567016432779-094069958ea5?w=500&q=80', 0],

        // === COFFRETS CADEAUX ===
        ['Coffret Gastronomie Prestige', 'cadeaux', 115000, null, 5,
         'Champagne + foie gras + caviar + chocolats. Présentation coffret bois.',
         'https://images.unsplash.com/photo-1549465220-1a8b9238cd48?w=500&q=80', 1],
        ['Box Spa Couple', 'cadeaux', 88000, 75000, 8,
         'Coffret couple : 2 accès spa + massage 30min + champagne + chocolats.',
         'https://images.unsplash.com/photo-1560750588-73207b1ef5b8?w=500&q=80', 1],
        ['Coffret Petit Déjeuner Luxe', 'cadeaux', 45000, null, 10,
         'Confitures artisanales, thés premium, miel, biscuits, livraison en chambre.',
         'https://images.unsplash.com/photo-1528735602780-2552fd46c7af?w=500&q=80', 0],
        ['Carte Cadeau 50 000 FCFA', 'cadeaux', 50000, null, 999,
         'Carte cadeau valable boutique, restaurant et spa. Valable 12 mois.',
         'https://images.unsplash.com/photo-1607082349566-187342175e2f?w=500&q=80', 0],
        ['Carte Cadeau 100 000 FCFA', 'cadeaux', 100000, null, 999,
         'Carte cadeau premium. Utilisable en plusieurs fois. Valable 18 mois.',
         'https://images.unsplash.com/photo-1607082349566-187342175e2f?w=500&q=80', 0],
        ['Séjour Romantique Week-end', 'cadeaux', 250000, null, 5,
         'Coffret : 2 nuits suite + dîner aux chandelles + spa + bouquet de fleurs.',
         'https://images.unsplash.com/photo-1578683010236-d716f9a3f461?w=500&q=80', 1],
    ];

    foreach ($produits as [$nom, $cat_slug, $prix, $promo, $stock, $desc, $img, $vedette]) {
        // Vérifier si le produit existe déjà
        $chk = $db->prepare("SELECT id FROM shop_produits WHERE nom=?");
        $chk->execute([$nom]);
        if ($chk->fetch()) continue;

        $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', iconv('UTF-8','ASCII//TRANSLIT',$nom))) . '-' . rand(100,999);
        $db->prepare("INSERT INTO shop_produits (nom,slug,categorie_id,prix,prix_promo,stock,description,image_url,vedette) VALUES (?,?,?,?,?,?,?,?,?)")
           ->execute([$nom, $slug, $cat_ids[$cat_slug], $prix, $promo, $stock, $desc, $img, $vedette]);
    }
}

// ---- Rendu principal ----
function shop_render($db, $page_name) {

    // Créer table factures si elle n'existe pas
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS shop_factures (
            id INT AUTO_INCREMENT PRIMARY KEY,
            reference VARCHAR(30) NOT NULL UNIQUE,
            commande_id INT NOT NULL,
            montant_ht DECIMAL(14,0) NOT NULL,
            tva DECIMAL(14,0) NOT NULL,
            montant_ttc DECIMAL(14,0) NOT NULL,
            mode_paiement VARCHAR(30),
            date_facture DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB");

        // Ajouter colonnes si manquantes
        try { $db->exec("ALTER TABLE shop_commandes ADD COLUMN mode_paiement VARCHAR(30) DEFAULT 'en_attente'"); } catch(Exception $e) {}
        try { $db->exec("ALTER TABLE shop_commandes ADD COLUMN tel_paiement VARCHAR(30) DEFAULT NULL"); } catch(Exception $e) {}
    } catch(Exception $e) {}

    // Affichage facture (impression)
    if (isset($_GET['facture']) && isLoggedIn()) {
        shop_render_facture($db, (int)$_GET['facture']);
        return;
    }

    $cats   = $db->query("SELECT * FROM shop_categories ORDER BY nom")->fetchAll();
    $panier = shop_panier_get();
    $nb_pan = array_sum($panier);

    // Vérifier si des produits existent
    $nb_produits = $db->query("SELECT COUNT(*) FROM shop_produits")->fetchColumn();
    ?>
<div style="background:var(--dark);padding:2rem 2rem 0;text-align:center">
    <div class="section-label" style="color:var(--gold)">Boutique exclusive</div>
    <h2 style="font-size:clamp(2rem,5vw,3rem);color:var(--white);font-weight:300">La <em style="color:var(--gold)">Boutique</em> Grand Luxe</h2>
    <nav style="display:flex;gap:1.5rem;justify-content:center;padding:1.2rem 0;flex-wrap:wrap;border-top:1px solid rgba(200,169,110,.1);margin-top:1rem">
        <a href="index.php?page=shop" style="color:<?= $page_name==='shop'?'var(--gold)':'rgba(255,255,255,.55)' ?>;font-size:.78rem;letter-spacing:.1em;text-transform:uppercase">Tous les produits</a>
        <?php foreach($cats as $cat): ?>
        <a href="index.php?page=shop&cat=<?= $cat['slug'] ?>" style="color:<?= ($_GET['cat']??'')===$cat['slug']?'var(--gold)':'rgba(255,255,255,.45)' ?>;font-size:.75rem;letter-spacing:.05em"><?= clean($cat['icone'].' '.$cat['nom']) ?></a>
        <?php endforeach; ?>
        <?php if(isLoggedIn()): ?>
        <a href="index.php?page=shop_commandes" style="color:rgba(255,255,255,.45);font-size:.75rem">📦 Mes commandes</a>
        <?php endif; ?>
        <a href="index.php?page=shop_panier" style="color:var(--gold);font-size:.78rem;font-weight:600;letter-spacing:.05em">🛒 Panier<?= $nb_pan>0?" <span style='background:var(--gold);color:#000;border-radius:50%;padding:.1rem .45rem;font-size:.7rem'>$nb_pan</span>":" (vide)" ?></a>
        <?php if(isAdmin()): ?><a href="index.php?page=shop_admin" style="color:rgba(200,169,110,.5);font-size:.72rem">⚙️ Admin</a><?php endif; ?>
    </nav>
</div>
    <?php

    switch ($page_name) {
        case 'shop':           shop_render_liste($db, $cats, $nb_produits); break;
        case 'shop_panier':    shop_render_panier($db); break;
        case 'shop_checkout':  shop_render_checkout($db); break;
        case 'shop_commandes': shop_render_mes_commandes($db); break;
        case 'shop_admin':     shop_render_admin($db, $cats); break;
    }
}

// ---- Page liste produits ----
function shop_render_liste($db, $cats, $nb_produits) {
    $cat_slug = clean($_GET['cat'] ?? '');
    $search   = clean($_GET['q'] ?? '');
    $where    = "WHERE p.actif=1";
    $params   = [];
    if ($cat_slug) { $where .= " AND c.slug=?"; $params[] = $cat_slug; }
    if ($search)   { $where .= " AND (p.nom LIKE ? OR p.description LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }

    $stmt = $db->prepare("SELECT p.*, c.nom AS cat_nom, c.icone AS cat_icone FROM shop_produits p LEFT JOIN shop_categories c ON p.categorie_id=c.id $where ORDER BY p.vedette DESC, p.date_creation DESC");
    $stmt->execute($params);
    $produits = $stmt->fetchAll();
    ?>
<div class="section section-cream">
<div class="container">

    <?php if($nb_produits == 0 && isAdmin()): ?>
    <!-- Bouton d'initialisation démo -->
    <div style="text-align:center;padding:3rem;background:var(--white);box-shadow:var(--shadow);margin-bottom:2rem">
        <div style="font-size:3rem;margin-bottom:1rem">🛍️</div>
        <h3 style="font-family:'Cormorant Garamond',serif;font-size:1.8rem;margin-bottom:.8rem">Boutique vide</h3>
        <p style="color:var(--textl);margin-bottom:1.5rem">Chargez le catalogue démo avec 40+ produits pour démarrer.</p>
        <form method="POST" action="index.php?page=shop_admin">
            <input type="hidden" name="action" value="shop_init_produits">
            <button type="submit" class="btn btn-gold">🚀 Charger le catalogue démo (40+ produits)</button>
        </form>
    </div>
    <?php endif; ?>

    <!-- Filtres + recherche -->
    <div style="display:flex;gap:.8rem;flex-wrap:wrap;margin-bottom:1.8rem;align-items:center">
        <form method="GET" action="index.php" style="display:flex;gap:.8rem;flex:1;min-width:260px">
            <input type="hidden" name="page" value="shop">
            <?php if($cat_slug): ?><input type="hidden" name="cat" value="<?= clean($cat_slug) ?>"><?php endif; ?>
            <input type="text" name="q" placeholder="🔍 Rechercher..." value="<?= $search ?>" style="flex:1;padding:.55rem .9rem;font-size:.85rem;border:1px solid rgba(0,0,0,.12);background:var(--white)">
            <button type="submit" class="btn btn-gold btn-sm">Rechercher</button>
        </form>
        <?php if($search || $cat_slug): ?>
        <a href="index.php?page=shop" class="btn btn-dark btn-sm">✕ Réinitialiser</a>
        <?php endif; ?>
        <span style="color:var(--textl);font-size:.8rem;margin-left:auto"><?= count($produits) ?> produit<?= count($produits)>1?'s':'' ?></span>
    </div>

    <!-- Catégories pills -->
    <?php if(!$search): ?>
    <div style="display:flex;gap:.6rem;flex-wrap:wrap;margin-bottom:1.8rem">
        <a href="index.php?page=shop" style="display:inline-block;padding:.35rem 1rem;font-size:.73rem;letter-spacing:.08em;text-transform:uppercase;border:1px solid <?= !$cat_slug?'var(--gold)':'rgba(0,0,0,.15)' ?>;color:<?= !$cat_slug?'var(--gold-d)':'var(--textl)' ?>;background:<?= !$cat_slug?'rgba(200,169,110,.08)':'transparent' ?>">Tout</a>
        <?php foreach($cats as $cat): ?>
        <a href="index.php?page=shop&cat=<?= $cat['slug'] ?>" style="display:inline-block;padding:.35rem 1rem;font-size:.73rem;border:1px solid <?= $cat_slug===$cat['slug']?'var(--gold)':'rgba(0,0,0,.15)' ?>;color:<?= $cat_slug===$cat['slug']?'var(--gold-d)':'var(--textl)' ?>;background:<?= $cat_slug===$cat['slug']?'rgba(200,169,110,.08)':'transparent' ?>"><?= clean($cat['icone'].' '.$cat['nom']) ?></a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if(empty($produits)): ?>
    <div class="empty"><div class="empty-icon">🛍️</div><p>Aucun produit trouvé.</p></div>
    <?php else: ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:1.5rem">
        <?php foreach($produits as $p):
            $pu = $p['prix_promo'] ?: $p['prix'];
            $pct = $p['prix_promo'] ? round((1 - $p['prix_promo']/$p['prix'])*100) : 0;
        ?>
        <div style="background:var(--white);box-shadow:var(--shadow);overflow:hidden;transition:transform .25s,box-shadow .25s;display:flex;flex-direction:column" onmouseover="this.style.transform='translateY(-5px)';this.style.boxShadow='0 16px 48px rgba(0,0,0,.14)'" onmouseout="this.style.transform='';this.style.boxShadow='var(--shadow)'">
            <!-- Image -->
            <div style="height:230px;position:relative;background:var(--dark2);overflow:hidden">
                <?php if($p['image_url']): ?>
                <img src="<?= clean($p['image_url']) ?>" alt="<?= clean($p['nom']) ?>" style="width:100%;height:100%;object-fit:cover;transition:transform .5s" loading="lazy" onmouseover="this.style.transform='scale(1.06)'" onmouseout="this.style.transform=''">
                <?php else: ?>
                <div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-size:3rem;opacity:.2">🛍️</div>
                <?php endif; ?>
                <?php if($p['vedette']): ?><span style="position:absolute;top:.8rem;left:.8rem;background:var(--gold);color:#000;font-size:.62rem;padding:.25rem .65rem;letter-spacing:.1em;text-transform:uppercase;font-weight:600">⭐ Vedette</span><?php endif; ?>
                <?php if($pct > 0): ?><span style="position:absolute;top:.8rem;right:.8rem;background:var(--red);color:#fff;font-size:.65rem;padding:.25rem .6rem;font-weight:600">-<?= $pct ?>%</span><?php endif; ?>
                <?php if($p['stock'] == 0): ?><div style="position:absolute;inset:0;background:rgba(0,0,0,.65);display:flex;align-items:center;justify-content:center"><span style="color:rgba(255,255,255,.85);font-size:.88rem;letter-spacing:.1em;text-transform:uppercase;border:1px solid rgba(255,255,255,.4);padding:.4rem 1rem">Épuisé</span></div><?php endif; ?>
            </div>
            <!-- Contenu -->
            <div style="padding:1.2rem;flex:1;display:flex;flex-direction:column">
                <?php if($p['cat_nom']): ?><div style="font-size:.63rem;color:var(--gold);text-transform:uppercase;letter-spacing:.18em;margin-bottom:.3rem"><?= clean($p['cat_icone']??'') ?> <?= clean($p['cat_nom']) ?></div><?php endif; ?>
                <div style="font-size:1rem;color:var(--text);margin-bottom:.4rem;font-weight:500;line-height:1.3"><?= clean($p['nom']) ?></div>
                <p style="font-size:.77rem;color:var(--textl);margin-bottom:.9rem;line-height:1.55;flex:1"><?= clean(mb_substr($p['description']??'',0,95)) ?><?= mb_strlen($p['description']??'')>95?'…':'' ?></p>
                <div style="display:flex;justify-content:space-between;align-items:center;border-top:1px solid var(--cream2);padding-top:.9rem;margin-top:auto">
                    <div>
                        <div style="font-family:'Cormorant Garamond',serif;font-size:1.5rem;color:var(--gold);line-height:1"><?= number_format($pu,0,',',' ') ?></div>
                        <div style="font-size:.68rem;color:var(--textl)"><?php if($p['prix_promo']): ?><span style="text-decoration:line-through"><?= number_format($p['prix'],0,',',' ') ?></span> <?php endif; ?>FCFA</div>
                    </div>
                    <?php if($p['stock'] > 0): ?>
                    <form method="POST" action="index.php">
                        <input type="hidden" name="action" value="shop_add_cart">
                        <input type="hidden" name="produit_id" value="<?= $p['id'] ?>">
                        <input type="hidden" name="quantite" value="1">
                        <button type="submit" class="btn btn-gold btn-sm">🛒 Ajouter</button>
                    </form>
                    <?php else: ?>
                    <span class="badge badge-annulee">Épuisé</span>
                    <?php endif; ?>
                </div>
                <?php if($p['stock'] > 0 && $p['stock'] <= 5): ?><div style="font-size:.7rem;color:var(--orange);margin-top:.4rem">⚠️ Plus que <?= $p['stock'] ?> en stock</div><?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

</div>
</div>
    <?php
}

// ---- Panier ----
function shop_render_panier($db) {
    $panier = shop_panier_get();
    ?>
<div class="section section-cream">
<div class="container" style="max-width:920px">
    <h3 style="font-size:1.8rem;margin-bottom:1.5rem">🛒 Mon Panier</h3>
    <?php if(empty($panier)): ?>
    <div class="empty"><div class="empty-icon">🛍️</div><p>Votre panier est vide.</p><a href="index.php?page=shop" class="btn btn-gold" style="margin-top:1rem">Découvrir la boutique</a></div>
    <?php else: ?>
    <form method="POST" action="index.php">
        <input type="hidden" name="action" value="shop_update_cart">
        <div class="card" style="margin-bottom:1.5rem">
            <div class="card-body">
                <table>
                    <thead><tr><th>Produit</th><th>Prix unitaire</th><th>Quantité</th><th>Sous-total</th><th></th></tr></thead>
                    <tbody>
                    <?php $grand_total = 0; foreach($panier as $pid => $qte):
                        $s = $db->prepare("SELECT * FROM shop_produits WHERE id=?");
                        $s->execute([$pid]);
                        $p = $s->fetch();
                        if (!$p) continue;
                        $pu = $p['prix_promo'] ?: $p['prix'];
                        $ligne = $pu * $qte;
                        $grand_total += $ligne;
                    ?>
                    <tr>
                        <td>
                            <div style="display:flex;gap:.9rem;align-items:center">
                                <?php if($p['image_url']): ?><img src="<?= clean($p['image_url']) ?>" style="width:60px;height:60px;object-fit:cover;flex-shrink:0"><?php endif; ?>
                                <div>
                                    <div style="font-weight:500;font-size:.9rem"><?= clean($p['nom']) ?></div>
                                    <div style="font-size:.72rem;color:var(--textl);margin-top:.2rem">Stock dispo : <?= $p['stock'] ?></div>
                                </div>
                            </div>
                        </td>
                        <td style="white-space:nowrap">
                            <?php if($p['prix_promo']): ?><span style="font-size:.75rem;text-decoration:line-through;color:var(--textl)"><?= number_format($p['prix'],0,',',' ') ?></span><br><?php endif; ?>
                            <strong><?= number_format($pu,0,',',' ') ?> FCFA</strong>
                        </td>
                        <td><input type="number" name="qte[<?= $pid ?>]" value="<?= $qte ?>" min="0" max="<?= $p['stock'] ?>" style="width:72px;padding:.38rem;font-family:'Jost',sans-serif;border:1px solid rgba(0,0,0,.15);text-align:center"></td>
                        <td><strong><?= number_format($ligne,0,',',' ') ?> FCFA</strong></td>
                        <td><button type="submit" name="qte[<?= $pid ?>]" value="0" class="btn btn-red btn-sm" title="Retirer">✕</button></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:1rem">
            <button type="submit" class="btn btn-dark">🔄 Mettre à jour</button>
            <div style="text-align:right">
                <div style="font-size:.78rem;color:var(--textl)">Total TTC</div>
                <div style="font-family:'Cormorant Garamond',serif;font-size:2.2rem;color:var(--gold)"><?= number_format($grand_total,0,',',' ') ?> FCFA</div>
                <a href="index.php?page=shop_checkout" class="btn btn-gold" style="margin-top:.6rem">Passer la commande →</a>
            </div>
        </div>
    </form>
    <?php endif; ?>
</div>
</div>
    <?php
}

// ---- Checkout avec modes de paiement ----
function shop_render_checkout($db) {
    requireLogin();
    $panier = shop_panier_get();
    if (empty($panier)) { redirect('index.php?page=shop_panier'); }
    $total = shop_panier_total($panier, $db);
    $tva   = round($total - $total/1.18);
    $ht    = $total - $tva;
    ?>
<div class="section section-cream">
<div class="container" style="max-width:800px">
    <h3 style="font-size:1.8rem;margin-bottom:1.5rem">✅ Finaliser la commande</h3>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:2rem;align-items:start">

        <!-- Récapitulatif -->
        <div>
            <div class="card" style="margin-bottom:1.2rem">
                <div class="card-head"><h3>📋 Récapitulatif</h3></div>
                <div class="card-body">
                    <?php foreach($panier as $pid => $qte):
                        $s = $db->prepare("SELECT nom,prix,prix_promo,image_url FROM shop_produits WHERE id=?");
                        $s->execute([$pid]);
                        $p = $s->fetch();
                        if (!$p) continue;
                        $pu = $p['prix_promo']?:$p['prix'];
                    ?>
                    <div style="display:flex;gap:.8rem;align-items:center;padding:.5rem 0;border-bottom:1px solid var(--cream2)">
                        <?php if($p['image_url']): ?><img src="<?= clean($p['image_url']) ?>" style="width:42px;height:42px;object-fit:cover;flex-shrink:0"><?php endif; ?>
                        <div style="flex:1;font-size:.83rem"><?= clean($p['nom']) ?> ×<?= $qte ?></div>
                        <strong style="white-space:nowrap;font-size:.83rem"><?= number_format($pu*$qte,0,',',' ') ?> FCFA</strong>
                    </div>
                    <?php endforeach; ?>
                    <div style="margin-top:1rem;font-size:.82rem;color:var(--textl)">
                        <div style="display:flex;justify-content:space-between;padding:.3rem 0"><span>Sous-total HT</span><span><?= number_format($ht,0,',',' ') ?> FCFA</span></div>
                        <div style="display:flex;justify-content:space-between;padding:.3rem 0"><span>TVA 18%</span><span><?= number_format($tva,0,',',' ') ?> FCFA</span></div>
                        <div style="display:flex;justify-content:space-between;padding:.5rem 0;border-top:2px solid var(--gold);margin-top:.3rem;font-size:1rem;color:var(--text)"><strong>Total TTC</strong><strong style="color:var(--gold-d)"><?= number_format($total,0,',',' ') ?> FCFA</strong></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Formulaire livraison & paiement -->
        <div>
            <div class="card">
                <div class="card-head"><h3>💳 Livraison & Paiement</h3></div>
                <div class="card-body">
                    <form method="POST" action="index.php" id="form-checkout">
                        <input type="hidden" name="action" value="shop_checkout">

                        <div class="form-group">
                            <label>Adresse de livraison *</label>
                            <textarea name="adresse" rows="2" required placeholder="Adresse, quartier, ville..."></textarea>
                        </div>
                        <div class="form-group">
                            <label>Note</label>
                            <input type="text" name="note" placeholder="Instructions particulières...">
                        </div>

                        <!-- Modes de paiement -->
                        <label style="font-size:.72rem;letter-spacing:.14em;text-transform:uppercase;color:var(--textl);display:block;margin-bottom:.8rem">Mode de paiement *</label>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:.6rem;margin-bottom:1.2rem" id="payment-methods">

                            <!-- Wave -->
                            <label class="pay-card" for="pay-wave" style="cursor:pointer;display:block">
                                <input type="radio" name="mode_paiement" id="pay-wave" value="wave" required onchange="toggleMobileTel(this)">
                                <div class="pay-inner" style="border:2px solid rgba(0,0,0,.1);padding:.9rem;border-radius:2px;transition:all .2s;text-align:center">
                                    <div style="font-size:1.6rem;margin-bottom:.3rem">🌊</div>
                                    <div style="font-weight:600;font-size:.85rem;color:var(--text)">Wave</div>
                                    <div style="font-size:.7rem;color:var(--textl)">Mobile Money</div>
                                </div>
                            </label>

                            <!-- Orange Money -->
                            <label class="pay-card" for="pay-orange" style="cursor:pointer;display:block">
                                <input type="radio" name="mode_paiement" id="pay-orange" value="orange_money" onchange="toggleMobileTel(this)">
                                <div class="pay-inner" style="border:2px solid rgba(0,0,0,.1);padding:.9rem;border-radius:2px;transition:all .2s;text-align:center">
                                    <div style="font-size:1.6rem;margin-bottom:.3rem">🟠</div>
                                    <div style="font-weight:600;font-size:.85rem;color:var(--text)">Orange Money</div>
                                    <div style="font-size:.7rem;color:var(--textl)">Mobile Money</div>
                                </div>
                            </label>

                            <!-- Moov Money -->
                            <label class="pay-card" for="pay-moov" style="cursor:pointer;display:block">
                                <input type="radio" name="mode_paiement" id="pay-moov" value="moov_money" onchange="toggleMobileTel(this)">
                                <div class="pay-inner" style="border:2px solid rgba(0,0,0,.1);padding:.9rem;border-radius:2px;transition:all .2s;text-align:center">
                                    <div style="font-size:1.6rem;margin-bottom:.3rem">🔵</div>
                                    <div style="font-weight:600;font-size:.85rem;color:var(--text)">Moov Money</div>
                                    <div style="font-size:.7rem;color:var(--textl)">Mobile Money</div>
                                </div>
                            </label>

                            <!-- Carte bancaire -->
                            <label class="pay-card" for="pay-carte" style="cursor:pointer;display:block">
                                <input type="radio" name="mode_paiement" id="pay-carte" value="carte_bancaire" onchange="toggleMobileTel(this)">
                                <div class="pay-inner" style="border:2px solid rgba(0,0,0,.1);padding:.9rem;border-radius:2px;transition:all .2s;text-align:center">
                                    <div style="font-size:1.6rem;margin-bottom:.3rem">💳</div>
                                    <div style="font-weight:600;font-size:.85rem;color:var(--text)">Carte bancaire</div>
                                    <div style="font-size:.7rem;color:var(--textl)">Visa / Mastercard</div>
                                </div>
                            </label>

                            <!-- Espèces -->
                            <label class="pay-card" for="pay-especes" style="cursor:pointer;display:block">
                                <input type="radio" name="mode_paiement" id="pay-especes" value="especes" onchange="toggleMobileTel(this)">
                                <div class="pay-inner" style="border:2px solid rgba(0,0,0,.1);padding:.9rem;border-radius:2px;transition:all .2s;text-align:center">
                                    <div style="font-size:1.6rem;margin-bottom:.3rem">💵</div>
                                    <div style="font-weight:600;font-size:.85rem;color:var(--text)">Espèces</div>
                                    <div style="font-size:.7rem;color:var(--textl)">À la livraison</div>
                                </div>
                            </label>

                            <!-- Virement -->
                            <label class="pay-card" for="pay-virement" style="cursor:pointer;display:block">
                                <input type="radio" name="mode_paiement" id="pay-virement" value="virement" onchange="toggleMobileTel(this)">
                                <div class="pay-inner" style="border:2px solid rgba(0,0,0,.1);padding:.9rem;border-radius:2px;transition:all .2s;text-align:center">
                                    <div style="font-size:1.6rem;margin-bottom:.3rem">🏦</div>
                                    <div style="font-weight:600;font-size:.85rem;color:var(--text)">Virement</div>
                                    <div style="font-size:.7rem;color:var(--textl)">Bancaire</div>
                                </div>
                            </label>
                        </div>

                        <!-- Champ numéro mobile (apparaît selon choix) -->
                        <div id="mobile-tel-block" style="display:none;margin-bottom:1.2rem">
                            <div class="form-group" style="margin:0">
                                <label>Numéro de téléphone *</label>
                                <input type="tel" name="tel_mobile" id="tel_mobile" placeholder="+225 07 00 00 00 00">
                            </div>
                            <div style="font-size:.72rem;color:var(--textl);margin-top:.3rem">Le paiement sera initié sur ce numéro.</div>
                        </div>

                        <!-- Info carte bancaire -->
                        <div id="carte-info" style="display:none;background:var(--cream);padding:.8rem;margin-bottom:1.2rem;font-size:.78rem;color:var(--textl);border-left:3px solid var(--gold)">
                            💳 Vous serez redirigé vers notre terminal de paiement sécurisé après confirmation.
                        </div>

                        <!-- Info virement -->
                        <div id="virement-info" style="display:none;background:var(--cream);padding:.8rem;margin-bottom:1.2rem;font-size:.78rem;color:var(--textl);border-left:3px solid var(--blue)">
                            🏦 <strong>Coordonnées bancaires :</strong><br>
                            IBAN : CI93 CI00 6001 0000 0000 0000 000<br>
                            BIC : BICICIAB<br>
                            Référence : votre nom + montant
                        </div>

                        <button type="submit" class="btn btn-gold" style="width:100%;padding:.9rem">✅ Confirmer — <?= number_format($total,0,',',' ') ?> FCFA</button>
                        <a href="index.php?page=shop_panier" class="btn btn-dark" style="width:100%;text-align:center;margin-top:.5rem;display:block">← Retour au panier</a>
                    </form>
                </div>
            </div>
        </div>

    </div>
</div>
</div>
<style>
.pay-card input[type=radio] { position:absolute;opacity:0;pointer-events:none }
.pay-card input:checked + .pay-inner { border-color:var(--gold)!important; background:rgba(200,169,110,.07); }
.pay-card:hover .pay-inner { border-color:rgba(200,169,110,.5)!important; }
</style>
<script>
function toggleMobileTel(el) {
    const mobiles = ['wave','orange_money','moov_money'];
    const val = el.value;
    document.getElementById('mobile-tel-block').style.display = mobiles.includes(val) ? 'block' : 'none';
    document.getElementById('carte-info').style.display      = val === 'carte_bancaire' ? 'block' : 'none';
    document.getElementById('virement-info').style.display   = val === 'virement' ? 'block' : 'none';
    document.getElementById('tel_mobile').required            = mobiles.includes(val);
}
// Sélectionner visuellement au clic
document.querySelectorAll('.pay-card').forEach(card => {
    card.addEventListener('click', () => {
        document.querySelectorAll('.pay-inner').forEach(i => {
            i.style.borderColor = 'rgba(0,0,0,.1)';
            i.style.background  = '';
        });
        card.querySelector('.pay-inner').style.borderColor = 'var(--gold)';
        card.querySelector('.pay-inner').style.background  = 'rgba(200,169,110,.07)';
    });
});
</script>
    <?php
}

// ---- Mes commandes + facture ----
function shop_render_mes_commandes($db) {
    requireLogin();
    $stmt = $db->prepare("SELECT c.*, f.reference AS fac_ref, f.id AS fac_id FROM shop_commandes c LEFT JOIN shop_factures f ON f.commande_id=c.id WHERE c.utilisateur_id=? ORDER BY c.date_commande DESC");
    $stmt->execute([$_SESSION['user_id']]);
    $commandes = $stmt->fetchAll();
    $bclass = ['en_attente'=>'badge-attente','payee'=>'badge-confirmee','expediee'=>'badge-confirmee','livree'=>'badge-terminee','annulee'=>'badge-annulee'];
    $blabel = ['en_attente'=>'⏳ En attente','payee'=>'✅ Payée','expediee'=>'📦 Expédiée','livree'=>'🎉 Livrée','annulee'=>'❌ Annulée'];
    $icons_pay = ['wave'=>'🌊 Wave','orange_money'=>'🟠 Orange Money','moov_money'=>'🔵 Moov Money','carte_bancaire'=>'💳 Carte','especes'=>'💵 Espèces','virement'=>'🏦 Virement'];
    ?>
<div class="section section-cream">
<div class="container" style="max-width:950px">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1.5rem;flex-wrap:wrap;gap:.8rem">
        <h3 style="font-size:1.8rem">📦 Mes Commandes</h3>
        <a href="index.php?page=shop" class="btn btn-outline-gold btn-sm">← Continuer les achats</a>
    </div>
    <?php if(empty($commandes)): ?>
    <div class="empty"><div class="empty-icon">📦</div><p>Aucune commande.</p><a href="index.php?page=shop" class="btn btn-gold" style="margin-top:1rem">Découvrir la boutique</a></div>
    <?php else: ?>
    <?php foreach($commandes as $cmd):
        $lignes_stmt = $db->prepare("SELECT * FROM shop_commande_lignes WHERE commande_id=?");
        $lignes_stmt->execute([$cmd['id']]);
        $lignes = $lignes_stmt->fetchAll();
    ?>
    <div class="card" style="margin-bottom:1.5rem">
        <div class="card-head">
            <div style="display:flex;gap:1rem;align-items:center;flex-wrap:wrap">
                <strong style="color:var(--white);font-size:.95rem"><?= clean($cmd['reference']) ?></strong>
                <span class="badge <?= $bclass[$cmd['statut']] ?>"><?= $blabel[$cmd['statut']] ?></span>
                <?php if(!empty($cmd['mode_paiement']) && isset($icons_pay[$cmd['mode_paiement']])): ?>
                <span style="font-size:.72rem;color:rgba(255,255,255,.5)"><?= $icons_pay[$cmd['mode_paiement']] ?></span>
                <?php endif; ?>
                <span style="color:rgba(255,255,255,.35);font-size:.72rem"><?= formatDate($cmd['date_commande']) ?></span>
            </div>
            <div style="display:flex;align-items:center;gap:1rem">
                <div style="font-family:'Cormorant Garamond',serif;font-size:1.5rem;color:var(--gold)"><?= number_format($cmd['montant_total'],0,',',' ') ?> FCFA</div>
                <?php if($cmd['fac_id']): ?>
                <a href="index.php?page=shop_commandes&facture=<?= $cmd['fac_id'] ?>" target="_blank" class="btn btn-gold btn-sm" style="white-space:nowrap">🖨️ Facture</a>
                <?php endif; ?>
            </div>
        </div>
        <div class="card-body">
            <?php foreach($lignes as $l): ?>
            <div style="display:flex;justify-content:space-between;padding:.35rem 0;border-bottom:1px solid var(--cream2);font-size:.84rem">
                <span><?= clean($l['nom_produit']) ?> <span style="color:var(--textl)">×<?= $l['quantite'] ?></span></span>
                <strong><?= number_format($l['prix_unitaire']*$l['quantite'],0,',',' ') ?> FCFA</strong>
            </div>
            <?php endforeach; ?>
            <?php if($cmd['adresse_livraison']): ?>
            <div style="font-size:.76rem;color:var(--textl);margin-top:.8rem">📍 <?= clean($cmd['adresse_livraison']) ?></div>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
</div>
</div>
    <?php
}

// ---- Génération facture (page imprimable) ----
function shop_render_facture($db, $fac_id) {
    // Récupérer la facture
    $stmt = $db->prepare("SELECT f.*, c.reference AS cmd_ref, c.adresse_livraison, c.date_commande, c.mode_paiement, c.utilisateur_id, u.nom AS cl_nom, u.prenom AS cl_prenom, u.email AS cl_email, u.telephone AS cl_tel FROM shop_factures f JOIN shop_commandes c ON f.commande_id=c.id JOIN utilisateurs u ON c.utilisateur_id=u.id WHERE f.id=?");
    $stmt->execute([$fac_id]);
    $f = $stmt->fetch();

    if (!$f) { echo '<div class="section"><div class="empty"><p>Facture introuvable.</p></div></div>'; return; }

    // Vérifier accès : proprio ou admin
    if (!isAdmin() && $f['utilisateur_id'] != $_SESSION['user_id']) {
        echo '<div class="section"><div class="empty"><p>Accès refusé.</p></div></div>'; return;
    }

    $lignes_stmt = $db->prepare("SELECT * FROM shop_commande_lignes WHERE commande_id=?");
    $lignes_stmt->execute([$f['commande_id']]);
    $lignes = $lignes_stmt->fetchAll();

    $icons_pay = ['wave'=>'🌊 Wave','orange_money'=>'🟠 Orange Money','moov_money'=>'🔵 Moov Money','carte_bancaire'=>'💳 Carte bancaire','especes'=>'💵 Espèces','virement'=>'🏦 Virement bancaire'];
    $label_mode = $icons_pay[$f['mode_paiement']] ?? ucfirst($f['mode_paiement'] ?? '—');
    ?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Facture <?= clean($f['reference']) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@300;400;600&family=Jost:wght@300;400;500&display=swap" rel="stylesheet">
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Jost',sans-serif;background:#fff;color:#2C2420;font-size:13px}
.page{max-width:800px;margin:0 auto;padding:2.5rem}
.header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:2.5rem;padding-bottom:1.5rem;border-bottom:2px solid #C8A96E}
.logo{font-family:'Cormorant Garamond',serif;font-size:2rem;color:#C8A96E;line-height:1}
.logo small{display:block;font-size:.85rem;color:#7A6E65;letter-spacing:.2em;text-transform:uppercase;margin-top:.2rem}
.fac-title{text-align:right}
.fac-title h1{font-family:'Cormorant Garamond',serif;font-size:2.2rem;color:#0D0D0D;font-weight:300}
.fac-ref{font-size:.75rem;color:#7A6E65;letter-spacing:.15em;text-transform:uppercase;margin-top:.2rem}
.infos{display:grid;grid-template-columns:1fr 1fr;gap:2rem;margin-bottom:2rem}
.info-box{padding:1rem;background:#F5F0E8}
.info-box h4{font-size:.65rem;color:#C8A96E;text-transform:uppercase;letter-spacing:.2em;margin-bottom:.6rem}
.info-box p{font-size:.85rem;color:#2C2420;line-height:1.6}
table{width:100%;border-collapse:collapse;margin-bottom:1.5rem}
thead tr{background:#0D0D0D;color:#C8A96E}
thead th{padding:.7rem 1rem;text-align:left;font-size:.68rem;letter-spacing:.12em;text-transform:uppercase;font-weight:500}
tbody tr{border-bottom:1px solid #EDE6D6}
tbody td{padding:.7rem 1rem;font-size:.88rem}
tbody tr:last-child{border-bottom:none}
.totaux{margin-left:auto;width:300px}
.tot-line{display:flex;justify-content:space-between;padding:.35rem 0;font-size:.88rem;color:#7A6E65}
.tot-line.total{border-top:2px solid #C8A96E;margin-top:.4rem;padding-top:.6rem;font-size:1.05rem;color:#0D0D0D;font-weight:600}
.mode-pay{background:#F5F0E8;padding:.8rem 1rem;margin-top:1.5rem;font-size:.82rem;border-left:3px solid #C8A96E}
.footer{text-align:center;margin-top:2.5rem;padding-top:1.5rem;border-top:1px solid #EDE6D6;font-size:.75rem;color:#7A6E65}
.stamp{display:inline-block;border:2px solid #27AE60;color:#27AE60;padding:.3rem 1rem;font-size:.78rem;letter-spacing:.15em;text-transform:uppercase;transform:rotate(-5deg);margin-top:.5rem}
.print-btn{position:fixed;bottom:2rem;right:2rem;background:#C8A96E;color:#000;border:none;padding:.8rem 1.5rem;font-family:'Jost',sans-serif;font-size:.85rem;cursor:pointer;letter-spacing:.1em;text-transform:uppercase;box-shadow:0 4px 20px rgba(0,0,0,.2)}
@media print{
    .print-btn{display:none}
    .page{padding:1.5cm}
    body{font-size:11px}
}
</style>
</head>
<body>
<div class="page">
    <!-- En-tête -->
    <div class="header">
        <div class="logo">
            ✦ Hôtel Le Grand Luxe
            <small>Boutique Exclusive</small>
            <div style="font-size:.72rem;color:#7A6E65;margin-top:.5rem;font-family:'Jost',sans-serif;font-weight:300">
                Abidjan, Côte d'Ivoire<br>
                contact@grandluxe.ci — (+225) 27 00 00 00 00
            </div>
        </div>
        <div class="fac-title">
            <h1>FACTURE</h1>
            <div class="fac-ref"><?= clean($f['reference']) ?></div>
            <div style="font-size:.78rem;color:#7A6E65;margin-top:.3rem">Commande : <?= clean($f['cmd_ref']) ?></div>
            <div style="font-size:.78rem;color:#7A6E65">Date : <?= formatDate($f['date_facture']) ?></div>
            <?php if($f['mode_paiement'] === 'payee' || in_array($f['mode_paiement'], ['wave','orange_money','moov_money','carte_bancaire'])): ?>
            <div class="stamp">✓ Payée</div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Infos client / hôtel -->
    <div class="infos">
        <div class="info-box">
            <h4>Facturé à</h4>
            <p>
                <strong><?= clean($f['cl_prenom'].' '.$f['cl_nom']) ?></strong><br>
                <?= clean($f['cl_email']) ?><br>
                <?php if($f['cl_tel']): ?><?= clean($f['cl_tel']) ?><br><?php endif; ?>
                <?php if($f['adresse_livraison']): ?><?= nl2br(clean($f['adresse_livraison'])) ?><?php endif; ?>
            </p>
        </div>
        <div class="info-box">
            <h4>Informations</h4>
            <p>
                <strong>N° Facture :</strong> <?= clean($f['reference']) ?><br>
                <strong>Date :</strong> <?= formatDate($f['date_facture']) ?><br>
                <strong>Commande :</strong> <?= clean($f['cmd_ref']) ?><br>
                <strong>Paiement :</strong> <?= clean($label_mode) ?>
            </p>
        </div>
    </div>

    <!-- Tableau des lignes -->
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Désignation</th>
                <th style="text-align:right">Prix unit. HT</th>
                <th style="text-align:center">Qté</th>
                <th style="text-align:right">Total HT</th>
            </tr>
        </thead>
        <tbody>
        <?php $i=1; foreach($lignes as $l):
            $pu_ht = round($l['prix_unitaire'] / 1.18);
            $tot_ht = $pu_ht * $l['quantite'];
        ?>
        <tr>
            <td style="color:#7A6E65"><?= $i++ ?></td>
            <td><?= clean($l['nom_produit']) ?></td>
            <td style="text-align:right"><?= number_format($pu_ht,0,',',' ') ?> FCFA</td>
            <td style="text-align:center"><?= $l['quantite'] ?></td>
            <td style="text-align:right"><strong><?= number_format($tot_ht,0,',',' ') ?> FCFA</strong></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <!-- Totaux -->
    <div class="totaux">
        <div class="tot-line"><span>Sous-total HT</span><span><?= number_format($f['montant_ht'],0,',',' ') ?> FCFA</span></div>
        <div class="tot-line"><span>TVA 18%</span><span><?= number_format($f['tva'],0,',',' ') ?> FCFA</span></div>
        <div class="tot-line total"><span>TOTAL TTC</span><span><?= number_format($f['montant_ttc'],0,',',' ') ?> FCFA</span></div>
    </div>

    <!-- Mode de paiement -->
    <div class="mode-pay">
        💳 <strong>Mode de paiement :</strong> <?= clean($label_mode) ?>
        <?php if(in_array($f['mode_paiement'],['wave','orange_money','moov_money','carte_bancaire'])): ?>
        — <span style="color:#27AE60;font-weight:600">✓ Paiement confirmé</span>
        <?php else: ?>
        — <span style="color:#D68910">Paiement en attente de confirmation</span>
        <?php endif; ?>
    </div>

    <!-- Pied de page -->
    <div class="footer">
        <p>Hôtel Le Grand Luxe — RCCM : CI-ABJ-2024-B-001234 — NIF : CI-1234567890</p>
        <p>Cette facture est générée automatiquement et fait foi de reçu.</p>
        <p style="margin-top:.4rem;color:#C8A96E">Merci pour votre confiance ✦</p>
    </div>
</div>

<button class="print-btn" onclick="window.print()">🖨️ Imprimer / PDF</button>
</body>
</html>
    <?php
    exit; // Pas de layout hôtel pour la page facture
}

// ---- Admin boutique ----
function shop_render_admin($db, $cats) {
    requireAdmin();
    $tab = clean($_GET['tab'] ?? 'produits');
    ?>
<div class="dash-header">
    <h2>Boutique <span>Grand Luxe</span> — Admin</h2>
</div>
<div style="padding:2rem;max-width:1150px;margin:0 auto">
    <div style="display:flex;gap:.8rem;margin-bottom:2rem;flex-wrap:wrap;align-items:center">
        <a href="index.php?page=shop_admin" class="btn btn-sm <?= $tab==='produits'?'btn-gold':'btn-outline-gold' ?>">🛍️ Produits</a>
        <a href="index.php?page=shop_admin&tab=commandes" class="btn btn-sm <?= $tab==='commandes'?'btn-gold':'btn-outline-gold' ?>">📦 Commandes</a>
        <a href="index.php?page=shop_admin&tab=factures" class="btn btn-sm <?= $tab==='factures'?'btn-gold':'btn-outline-gold' ?>">🧾 Factures</a>
        <a href="index.php?page=shop" class="btn btn-dark btn-sm" style="margin-left:auto">← Boutique</a>
    </div>

    <?php if ($tab === 'produits'): ?>
    <!-- Formulaire ajout -->
    <div class="add-form-box" style="margin-bottom:1.8rem">
        <h4>➕ Nouveau produit</h4>
        <form method="POST" action="index.php?page=shop_admin">
            <input type="hidden" name="action" value="shop_add_produit">
            <div class="grid-4">
                <div class="form-group"><label>Nom *</label><input type="text" name="nom" required placeholder="Nom du produit"></div>
                <div class="form-group"><label>Catégorie</label>
                    <select name="categorie_id"><option value="">Sans catégorie</option>
                    <?php foreach($cats as $c): ?><option value="<?= $c['id'] ?>"><?= clean($c['icone']??'') ?> <?= clean($c['nom']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group"><label>Prix (FCFA) *</label><input type="number" name="prix" required min="0" step="100"></div>
                <div class="form-group"><label>Prix promo (FCFA)</label><input type="number" name="prix_promo" min="0" step="100" placeholder="Laisser vide si aucun"></div>
            </div>
            <div class="grid-2">
                <div class="form-group"><label>Stock</label><input type="number" name="stock" value="10" min="0"></div>
                <div class="form-group"><label>Image URL</label><input type="text" name="image_url" placeholder="https://images.unsplash.com/..."></div>
            </div>
            <div class="form-group"><label>Description</label><input type="text" name="description" placeholder="Description courte..."></div>
            <div style="display:flex;gap:1.5rem;align-items:center;margin-top:.5rem;flex-wrap:wrap">
                <label style="display:flex;align-items:center;gap:.5rem;font-size:.82rem;cursor:pointer"><input type="checkbox" name="vedette" value="1"> ⭐ Mettre en vedette</label>
                <button type="submit" class="btn btn-gold">Ajouter le produit</button>
                <form method="POST" action="index.php?page=shop_admin" style="margin:0">
                    <input type="hidden" name="action" value="shop_init_produits">
                    <button type="submit" class="btn btn-outline-gold btn-sm" onclick="return confirm('Charger 40+ produits démo ?')">🚀 Charger catalogue démo</button>
                </form>
            </div>
        </form>
    </div>

    <?php
    $produits = $db->query("SELECT p.*, c.nom AS cat_nom FROM shop_produits p LEFT JOIN shop_categories c ON p.categorie_id=c.id ORDER BY p.vedette DESC, p.date_creation DESC")->fetchAll();
    ?>
    <div class="card">
        <div class="card-head"><h3>🛍️ Produits (<?= count($produits) ?>)</h3></div>
        <div class="card-body">
            <table>
                <thead><tr><th>Img</th><th>Nom</th><th>Catégorie</th><th>Prix</th><th>Promo</th><th>Stock</th><th>Vedette</th><th>Statut</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach($produits as $p): ?>
                <tr>
                    <td><?php if($p['image_url']): ?><img src="<?= clean($p['image_url']) ?>" style="width:45px;height:45px;object-fit:cover"><?php else: ?>—<?php endif; ?></td>
                    <td><strong style="font-size:.88rem"><?= clean($p['nom']) ?></strong></td>
                    <td><small><?= clean($p['cat_nom']??'—') ?></small></td>
                    <td style="white-space:nowrap"><?= number_format($p['prix'],0,',',' ') ?></td>
                    <td style="white-space:nowrap"><?= $p['prix_promo']?number_format($p['prix_promo'],0,',',' '):'—' ?></td>
                    <td><strong <?= $p['stock']<=5?'style="color:var(--red)"':'' ?>><?= $p['stock'] ?></strong></td>
                    <td><?= $p['vedette']?'⭐':'' ?></td>
                    <td><span class="badge <?= $p['actif']?'badge-confirmee':'badge-annulee' ?>"><?= $p['actif']?'Actif':'Inactif' ?></span></td>
                    <td style="display:flex;gap:.3rem;flex-wrap:wrap">
                        <form method="POST" style="display:inline">
                            <input type="hidden" name="action" value="shop_toggle_produit">
                            <input type="hidden" name="produit_id" value="<?= $p['id'] ?>">
                            <button type="submit" class="btn <?= $p['actif']?'btn-orange':'btn-green' ?> btn-sm"><?= $p['actif']?'Désact.':'Activer' ?></button>
                        </form>
                        <form method="POST" style="display:inline" onsubmit="return confirm('Supprimer ce produit ?')">
                            <input type="hidden" name="action" value="shop_delete_produit">
                            <input type="hidden" name="produit_id" value="<?= $p['id'] ?>">
                            <button type="submit" class="btn btn-red btn-sm">✕</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php elseif($tab === 'commandes'): ?>
    <?php
    $commandes = $db->query("SELECT c.*, u.prenom, u.nom AS u_nom, u.email, f.reference AS fac_ref, f.id AS fac_id FROM shop_commandes c JOIN utilisateurs u ON c.utilisateur_id=u.id LEFT JOIN shop_factures f ON f.commande_id=c.id ORDER BY c.date_commande DESC")->fetchAll();
    $bclass = ['en_attente'=>'badge-attente','payee'=>'badge-confirmee','expediee'=>'badge-confirmee','livree'=>'badge-terminee','annulee'=>'badge-annulee'];
    $blabel = ['en_attente'=>'En attente','payee'=>'Payée','expediee'=>'Expédiée','livree'=>'Livrée','annulee'=>'Annulée'];
    $icons_pay = ['wave'=>'🌊','orange_money'=>'🟠','moov_money'=>'🔵','carte_bancaire'=>'💳','especes'=>'💵','virement'=>'🏦'];
    ?>
    <div class="card">
        <div class="card-head"><h3>📦 Commandes (<?= count($commandes) ?>)</h3></div>
        <div class="card-body">
            <table>
                <thead><tr><th>Référence</th><th>Client</th><th>Montant</th><th>Paiement</th><th>Statut</th><th>Date</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach($commandes as $c): ?>
                <tr>
                    <td><strong><?= clean($c['reference']) ?></strong></td>
                    <td><?= clean($c['prenom'].' '.$c['u_nom']) ?><br><small style="color:var(--textl)"><?= clean($c['email']) ?></small></td>
                    <td style="white-space:nowrap"><strong><?= number_format($c['montant_total'],0,',',' ') ?> FCFA</strong></td>
                    <td style="white-space:nowrap;font-size:.82rem"><?= $icons_pay[$c['mode_paiement']??'']??'—' ?> <?= ucfirst(str_replace('_',' ',$c['mode_paiement']??'')) ?></td>
                    <td><span class="badge <?= $bclass[$c['statut']] ?>"><?= $blabel[$c['statut']] ?></span></td>
                    <td style="font-size:.8rem"><?= formatDate($c['date_commande']) ?></td>
                    <td>
                        <div style="display:flex;gap:.3rem;flex-wrap:wrap;align-items:center">
                            <form method="POST" style="display:flex;gap:.3rem">
                                <input type="hidden" name="action" value="shop_update_commande">
                                <input type="hidden" name="commande_id" value="<?= $c['id'] ?>">
                                <select name="statut" style="font-size:.72rem;padding:.28rem;font-family:'Jost',sans-serif;border:1px solid rgba(0,0,0,.15)">
                                    <?php foreach($blabel as $k=>$v): ?><option value="<?= $k ?>" <?= $c['statut']===$k?'selected':'' ?>><?= $v ?></option><?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-gold btn-sm">OK</button>
                            </form>
                            <?php if($c['fac_id']): ?>
                            <a href="index.php?page=shop_commandes&facture=<?= $c['fac_id'] ?>" target="_blank" class="btn btn-dark btn-sm" title="Voir facture">🧾</a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php elseif($tab === 'factures'): ?>
    <?php
    try {
        $factures = $db->query("SELECT f.*, c.reference AS cmd_ref, u.prenom, u.nom AS u_nom FROM shop_factures f JOIN shop_commandes c ON f.commande_id=c.id JOIN utilisateurs u ON c.utilisateur_id=u.id ORDER BY f.date_facture DESC")->fetchAll();
    } catch(Exception $e) { $factures = []; }
    $icons_pay = ['wave'=>'🌊 Wave','orange_money'=>'🟠 Orange Money','moov_money'=>'🔵 Moov Money','carte_bancaire'=>'💳 Carte','especes'=>'💵 Espèces','virement'=>'🏦 Virement'];
    ?>
    <div class="card">
        <div class="card-head"><h3>🧾 Factures (<?= count($factures) ?>)</h3></div>
        <div class="card-body">
            <?php if(empty($factures)): ?>
            <div class="empty"><p>Aucune facture générée.</p></div>
            <?php else: ?>
            <table>
                <thead><tr><th>N° Facture</th><th>Commande</th><th>Client</th><th>HT</th><th>TVA</th><th>TTC</th><th>Paiement</th><th>Date</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach($factures as $f): ?>
                <tr>
                    <td><strong><?= clean($f['reference']) ?></strong></td>
                    <td><small><?= clean($f['cmd_ref']) ?></small></td>
                    <td><?= clean($f['prenom'].' '.$f['u_nom']) ?></td>
                    <td style="white-space:nowrap"><?= number_format($f['montant_ht'],0,',',' ') ?> FCFA</td>
                    <td style="white-space:nowrap"><?= number_format($f['tva'],0,',',' ') ?> FCFA</td>
                    <td style="white-space:nowrap"><strong><?= number_format($f['montant_ttc'],0,',',' ') ?> FCFA</strong></td>
                    <td style="font-size:.78rem"><?= $icons_pay[$f['mode_paiement']]??'—' ?></td>
                    <td style="font-size:.78rem"><?= formatDate($f['date_facture']) ?></td>
                    <td><a href="index.php?page=shop_commandes&facture=<?= $f['id'] ?>" target="_blank" class="btn btn-gold btn-sm">🖨️ Voir</a></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

</div>
    <?php
}
