<?php
/**
 * ============================================
 * MODULE PETITES ANNONCES
 * Pages : annonces, annonce_detail, annonce_new, annonce_mes, annonces_admin
 * ============================================
 */

function ann_handle_post($db) {
    $action = clean($_POST['action'] ?? '');

    if ($action === 'ann_publish') {
        requireLogin();
        $titre    = clean($_POST['titre'] ?? '');
        $cat_id   = (int)($_POST['categorie_id'] ?? 0) ?: null;
        $desc     = clean($_POST['description'] ?? '');
        $prix     = (int)($_POST['prix'] ?? 0) ?: null;
        $tp       = in_array($_POST['type_prix']??'',['fixe','negociable','gratuit','a_discuter']) ? $_POST['type_prix'] : 'fixe';
        $loc      = clean($_POST['localisation'] ?? '');
        $img1     = clean($_POST['image_url'] ?? '');
        $img2     = clean($_POST['image2_url'] ?? '');
        $img3     = clean($_POST['image3_url'] ?? '');
        $exp_date = clean($_POST['date_expiration'] ?? '') ?: null;

        if (!$titre || strlen($desc) < 10) { setFlash('error', 'Titre et description requis (min. 10 caractères).'); redirect('index.php?page=annonce_new'); }

        $db->prepare("INSERT INTO annonces (utilisateur_id,categorie_id,titre,description,prix,type_prix,localisation,image_url,image2_url,image3_url,date_expiration) VALUES (?,?,?,?,?,?,?,?,?,?,?)")
           ->execute([$_SESSION['user_id'],$cat_id,$titre,$desc,$prix,$tp,$loc,$img1,$img2,$img3,$exp_date]);
        setFlash('success', '✅ Annonce publiée avec succès !');
        redirect('index.php?page=annonce_mes');
    }

    if ($action === 'ann_delete') {
        requireLogin();
        $id = (int)($_POST['annonce_id'] ?? 0);
        $chk = isAdmin()
            ? $db->prepare("SELECT id FROM annonces WHERE id=?")
            : $db->prepare("SELECT id FROM annonces WHERE id=? AND utilisateur_id=" . $_SESSION['user_id']);
        $p = isAdmin() ? [$id] : [$id];
        $chk->execute($p);
        if ($chk->fetch()) { $db->prepare("DELETE FROM annonces WHERE id=?")->execute([$id]); setFlash('success', 'Annonce supprimée.'); }
        redirect(isAdmin() ? 'index.php?page=annonces_admin' : 'index.php?page=annonce_mes');
    }

    if ($action === 'ann_mark_sold') {
        requireLogin();
        $id = (int)($_POST['annonce_id'] ?? 0);
        $db->prepare("UPDATE annonces SET statut='vendue' WHERE id=? AND utilisateur_id=?")->execute([$id,$_SESSION['user_id']]);
        setFlash('success', 'Annonce marquée comme vendue.');
        redirect('index.php?page=annonce_mes');
    }

    if ($action === 'ann_contact') {
        $annonce_id = (int)($_POST['annonce_id'] ?? 0);
        $message    = clean($_POST['message'] ?? '');
        if (!$annonce_id || strlen($message) < 5) { setFlash('error', 'Message trop court.'); redirect('index.php?page=annonce_detail&id=' . $annonce_id); }
        if (isLoggedIn()) {
            $db->prepare("INSERT INTO annonces_contacts (annonce_id,expediteur_id,message) VALUES (?,?,?)")->execute([$annonce_id,$_SESSION['user_id'],$message]);
        } else {
            $nom   = clean($_POST['nom'] ?? '');
            $email = clean($_POST['email'] ?? '');
            $db->prepare("INSERT INTO annonces_contacts (annonce_id,nom_expediteur,email_expediteur,message) VALUES (?,?,?,?)")->execute([$annonce_id,$nom,$email,$message]);
        }
        setFlash('success', 'Message envoyé au vendeur !');
        redirect('index.php?page=annonce_detail&id=' . $annonce_id);
    }

    if ($action === 'ann_admin_toggle') {
        requireAdmin();
        $id = (int)($_POST['annonce_id'] ?? 0);
        $db->prepare("UPDATE annonces SET statut=IF(statut='active','suspendue','active') WHERE id=?")->execute([$id]);
        setFlash('success', 'Statut modifié.');
        redirect('index.php?page=annonces_admin');
    }
}

function ann_render($db, $page_name) {
    $cats = $db->query("SELECT * FROM annonces_categories ORDER BY nom")->fetchAll();
    switch ($page_name) {
        case 'annonces':        ann_render_liste($db, $cats); break;
        case 'annonce_detail':  ann_render_detail($db); break;
        case 'annonce_new':     ann_render_new($db, $cats); break;
        case 'annonce_mes':     ann_render_mes($db); break;
        case 'annonces_admin':  ann_render_admin($db, $cats); break;
    }
}

function ann_render_liste($db, $cats) {
    $cat_slug = clean($_GET['cat'] ?? '');
    $search   = clean($_GET['q'] ?? '');
    $tri      = in_array($_GET['tri']??'',['date','prix_asc','prix_desc','vues']) ? $_GET['tri'] : 'date';

    $where  = "WHERE a.statut='active'";
    $params = [];
    if ($cat_slug) { $where .= " AND c.slug=?"; $params[] = $cat_slug; }
    if ($search)   { $where .= " AND (a.titre LIKE ? OR a.description LIKE ?)"; $params[]= "%$search%"; $params[]="%$search%"; }

    $order = match($tri) {
        'prix_asc'  => 'a.prix ASC',
        'prix_desc' => 'a.prix DESC',
        'vues'      => 'a.vues DESC',
        default     => 'a.date_publication DESC',
    };

    $stmt = $db->prepare("SELECT a.*, c.nom AS cat_nom, c.icone AS cat_icone, u.prenom, u.nom AS u_nom FROM annonces a LEFT JOIN annonces_categories c ON a.categorie_id=c.id JOIN utilisateurs u ON a.utilisateur_id=u.id $where ORDER BY $order");
    $stmt->execute($params);
    $annonces = $stmt->fetchAll();
    ?>
<div style="background:var(--dark);padding:3rem 2rem;text-align:center">
    <div class="section-label" style="color:var(--gold)">Marketplace</div>
    <h2 style="font-size:clamp(2rem,5vw,3.5rem);color:var(--white);font-weight:300">Petites <em style="color:var(--gold)">Annonces</em></h2>
</div>

<!-- Barre recherche + filtres -->
<div style="background:var(--dark2);padding:1.2rem 2rem;border-bottom:1px solid rgba(200,169,110,.15)">
    <form method="GET" action="index.php" style="display:flex;gap:.7rem;flex-wrap:wrap;max-width:1100px;margin:0 auto">
        <input type="hidden" name="page" value="annonces">
        <input type="text" name="q" placeholder="🔍 Que cherchez-vous ?" value="<?= $search ?>" style="flex:1;min-width:200px;padding:.55rem 1rem;font-size:.9rem;background:rgba(255,255,255,.06);border:1px solid rgba(200,169,110,.2);color:var(--white);font-family:'Jost',sans-serif">
        <select name="cat" style="padding:.55rem .9rem;background:rgba(255,255,255,.06);border:1px solid rgba(200,169,110,.2);color:var(--white);font-family:'Jost',sans-serif" onchange="this.form.submit()">
            <option value="">Toutes catégories</option>
            <?php foreach($cats as $cat): ?><option value="<?= $cat['slug'] ?>" <?= $cat_slug===$cat['slug']?'selected':'' ?>><?= clean($cat['icone'].' '.$cat['nom']) ?></option><?php endforeach; ?>
        </select>
        <select name="tri" style="padding:.55rem .9rem;background:rgba(255,255,255,.06);border:1px solid rgba(200,169,110,.2);color:var(--white);font-family:'Jost',sans-serif" onchange="this.form.submit()">
            <option value="date" <?= $tri==='date'?'selected':'' ?>>Plus récentes</option>
            <option value="prix_asc" <?= $tri==='prix_asc'?'selected':'' ?>>Prix croissant</option>
            <option value="prix_desc" <?= $tri==='prix_desc'?'selected':'' ?>>Prix décroissant</option>
            <option value="vues" <?= $tri==='vues'?'selected':'' ?>>Plus vues</option>
        </select>
        <button type="submit" class="btn btn-gold btn-sm">Rechercher</button>
        <?php if(isLoggedIn()): ?><a href="index.php?page=annonce_new" class="btn btn-dark btn-sm">+ Déposer annonce</a><?php endif; ?>
    </form>
</div>

<!-- Catégories rapides -->
<div style="background:var(--cream2);padding:.8rem 2rem;display:flex;gap:.5rem;overflow-x:auto;white-space:nowrap">
    <a href="index.php?page=annonces" style="display:inline-block;font-size:.78rem;padding:.3rem .8rem;background:<?= !$cat_slug?'var(--gold)':'var(--white)' ?>;color:<?= !$cat_slug?'#000':'var(--text)' ?>">Tout</a>
    <?php foreach($cats as $cat): ?>
    <a href="index.php?page=annonces&cat=<?= $cat['slug'] ?>" style="display:inline-block;font-size:.78rem;padding:.3rem .8rem;background:<?= $cat_slug===$cat['slug']?'var(--gold)':'var(--white)' ?>;color:<?= $cat_slug===$cat['slug']?'#000':'var(--text)' ?>"><?= clean($cat['icone'].' '.$cat['nom']) ?></a>
    <?php endforeach; ?>
</div>

<div class="section section-cream">
<div class="container">
    <div style="font-size:.82rem;color:var(--textl);margin-bottom:1.2rem"><?= count($annonces) ?> annonce(s) trouvée(s)</div>
    <?php if(empty($annonces)): ?>
    <div class="empty"><div class="empty-icon">📋</div><p>Aucune annonce trouvée.</p></div>
    <?php else: ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:1.2rem">
        <?php foreach($annonces as $ann): ?>
        <a href="index.php?page=annonce_detail&id=<?= $ann['id'] ?>" style="background:var(--white);box-shadow:var(--shadow);overflow:hidden;display:block;transition:transform .25s;color:inherit" onmouseover="this.style.transform='translateY(-4px)'" onmouseout="this.style.transform=''">
            <div style="height:180px;background:var(--dark2);position:relative;overflow:hidden">
                <?php if($ann['image_url']): ?><img src="<?= clean($ann['image_url']) ?>" style="width:100%;height:100%;object-fit:cover" loading="lazy"><?php else: ?><div style="display:flex;align-items:center;justify-content:center;height:100%;font-size:3rem;opacity:.25"><?= clean($ann['cat_icone']??'📋') ?></div><?php endif; ?>
                <?php if($ann['statut']==='vendue'): ?><div style="position:absolute;inset:0;background:rgba(0,0,0,.6);display:flex;align-items:center;justify-content:center;color:#fff;font-weight:600;font-size:1.1rem">VENDU</div><?php endif; ?>
                <span style="position:absolute;bottom:.6rem;left:.6rem;background:rgba(0,0,0,.7);color:#fff;font-size:.65rem;padding:.15rem .5rem"><?= clean($ann['cat_icone']??'') ?> <?= clean($ann['cat_nom']??'Divers') ?></span>
            </div>
            <div style="padding:1rem">
                <div style="font-weight:500;font-size:.95rem;margin-bottom:.4rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= clean($ann['titre']) ?></div>
                <div style="font-size:.75rem;color:var(--textl);margin-bottom:.6rem">📍 <?= clean($ann['localisation']??'Abidjan') ?></div>
                <div style="display:flex;justify-content:space-between;align-items:center">
                    <div>
                        <?php if($ann['type_prix']==='gratuit'): ?>
                        <span style="font-family:'Cormorant Garamond',serif;font-size:1.3rem;color:var(--green)">Gratuit</span>
                        <?php elseif($ann['type_prix']==='a_discuter'): ?>
                        <span style="font-size:.88rem;color:var(--textl);font-style:italic">À discuter</span>
                        <?php else: ?>
                        <span style="font-family:'Cormorant Garamond',serif;font-size:1.3rem;color:var(--gold)"><?= number_format($ann['prix']??0,0,',',' ') ?></span>
                        <span style="font-size:.7rem;color:var(--textl)"> FCFA<?= $ann['type_prix']==='negociable'?' (nég.)':'' ?></span>
                        <?php endif; ?>
                    </div>
                    <span style="font-size:.7rem;color:var(--textl)">👁 <?= $ann['vues'] ?></span>
                </div>
            </div>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
</div>
    <?php
}

function ann_render_detail($db) {
    $id   = (int)($_GET['id'] ?? 0);
    $stmt = $db->prepare("SELECT a.*, c.nom AS cat_nom, c.icone AS cat_icone, u.prenom, u.nom AS u_nom, u.telephone, u.email FROM annonces a LEFT JOIN annonces_categories c ON a.categorie_id=c.id JOIN utilisateurs u ON a.utilisateur_id=u.id WHERE a.id=?");
    $stmt->execute([$id]);
    $ann = $stmt->fetch();
    if (!$ann) { echo '<div class="section"><div class="empty"><p>Annonce introuvable.</p><a href="index.php?page=annonces" class="btn btn-gold">Retour</a></div></div>'; return; }
    // Incrémenter vues
    $db->prepare("UPDATE annonces SET vues=vues+1 WHERE id=?")->execute([$id]);

    // Annonces similaires
    $sim = $db->prepare("SELECT id,titre,image_url,prix,type_prix FROM annonces WHERE statut='active' AND id!=? AND categorie_id=? LIMIT 4");
    $sim->execute([$id,$ann['categorie_id']]);
    $similaires = $sim->fetchAll();
    ?>
<div class="section section-cream">
<div class="container" style="max-width:900px">
    <!-- Breadcrumb -->
    <div style="font-size:.75rem;color:var(--textl);margin-bottom:1.2rem">
        <a href="index.php?page=annonces">Annonces</a> &rsaquo; <?= clean($ann['cat_nom']??'') ?> &rsaquo; <?= clean(mb_substr($ann['titre'],0,40)) ?>
    </div>

    <div style="display:grid;grid-template-columns:2fr 1fr;gap:2rem" class="ann-detail-grid">
        <!-- Gauche : contenu -->
        <div>
            <!-- Photos -->
            <?php $imgs = array_filter([$ann['image_url'],$ann['image2_url'],$ann['image3_url']]); ?>
            <?php if($imgs): ?>
            <div style="display:grid;grid-template-columns:<?= count($imgs)>1?'1fr 1fr':'1fr' ?>;gap:.5rem;margin-bottom:1.5rem">
                <?php foreach($imgs as $i=>$img): ?>
                <div style="height:<?= $i===0&&count($imgs)>1?'260px':'200px' ?>;overflow:hidden;<?= $i===0&&count($imgs)>1?'grid-column:1/-1':'' ?>">
                    <img src="<?= clean($img) ?>" style="width:100%;height:100%;object-fit:cover" loading="<?= $i===0?'eager':'lazy' ?>">
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <div style="display:flex;gap:.6rem;align-items:center;margin-bottom:.8rem;flex-wrap:wrap">
                <span style="font-size:.7rem;background:var(--dark);color:var(--gold);padding:.2rem .7rem;letter-spacing:.1em;text-transform:uppercase"><?= clean($ann['cat_icone']??'') ?> <?= clean($ann['cat_nom']??'Divers') ?></span>
                <?php if($ann['statut']==='vendue'): ?><span class="badge badge-annulee">VENDU</span><?php endif; ?>
            </div>
            <h1 style="font-size:1.8rem;font-weight:400;margin-bottom:.5rem"><?= clean($ann['titre']) ?></h1>
            <div style="font-size:.8rem;color:var(--textl);margin-bottom:1.2rem">
                📍 <?= clean($ann['localisation']??'') ?> &nbsp;|&nbsp;
                📅 <?= formatDate($ann['date_publication']) ?> &nbsp;|&nbsp;
                👁 <?= $ann['vues'] ?> vues
            </div>
            <!-- Prix -->
            <div style="background:var(--dark);padding:1rem 1.4rem;margin-bottom:1.5rem">
                <?php if($ann['type_prix']==='gratuit'): ?>
                <span style="font-family:'Cormorant Garamond',serif;font-size:2rem;color:var(--green)">Gratuit</span>
                <?php elseif($ann['type_prix']==='a_discuter'): ?>
                <span style="font-size:1.1rem;color:rgba(255,255,255,.6);font-style:italic">Prix à discuter</span>
                <?php else: ?>
                <span style="font-family:'Cormorant Garamond',serif;font-size:2rem;color:var(--gold)"><?= number_format($ann['prix']??0,0,',',' ') ?> FCFA</span>
                <?php if($ann['type_prix']==='negociable'): ?><span style="font-size:.8rem;color:rgba(255,255,255,.4);margin-left:.6rem">Négociable</span><?php endif; ?>
                <?php endif; ?>
            </div>
            <!-- Description -->
            <div style="line-height:1.9;font-size:.92rem;white-space:pre-line"><?= clean($ann['description']) ?></div>

            <!-- Actions vendeur -->
            <?php if(isLoggedIn() && $_SESSION['user_id'] == $ann['utilisateur_id']): ?>
            <div style="margin-top:1.5rem;display:flex;gap:.8rem;flex-wrap:wrap">
                <form method="POST" style="display:inline">
                    <input type="hidden" name="action" value="ann_mark_sold">
                    <input type="hidden" name="annonce_id" value="<?= $ann['id'] ?>">
                    <button type="submit" class="btn btn-green btn-sm" <?= $ann['statut']==='vendue'?'disabled':'' ?>>✅ Marquer vendu</button>
                </form>
                <form method="POST" style="display:inline" onsubmit="return confirm('Supprimer cette annonce ?')">
                    <input type="hidden" name="action" value="ann_delete">
                    <input type="hidden" name="annonce_id" value="<?= $ann['id'] ?>">
                    <button type="submit" class="btn btn-red btn-sm">🗑 Supprimer</button>
                </form>
            </div>
            <?php endif; ?>
        </div>

        <!-- Droite : vendeur + contact -->
        <div>
            <!-- Vendeur -->
            <div style="background:var(--white);box-shadow:var(--shadow);padding:1.4rem;margin-bottom:1.2rem">
                <h4 style="font-size:1.2rem;margin-bottom:1rem">Vendeur</h4>
                <div style="font-weight:600;margin-bottom:.4rem">👤 <?= clean($ann['prenom'].' '.$ann['u_nom']) ?></div>
                <?php if($ann['telephone']): ?>
                <a href="tel:<?= clean($ann['telephone']) ?>" class="btn btn-green" style="width:100%;display:block;text-align:center;margin-bottom:.5rem">📞 Appeler</a>
                <?php endif; ?>
                <a href="mailto:<?= clean($ann['email']) ?>" class="btn btn-dark" style="width:100%;display:block;text-align:center">✉️ Email</a>
            </div>

            <!-- Formulaire contact -->
            <?php if(!isLoggedIn() || $_SESSION['user_id'] != $ann['utilisateur_id']): ?>
            <div style="background:var(--white);box-shadow:var(--shadow);padding:1.4rem">
                <h4 style="font-size:1.1rem;margin-bottom:1rem">Envoyer un message</h4>
                <form method="POST" action="index.php">
                    <input type="hidden" name="action" value="ann_contact">
                    <input type="hidden" name="annonce_id" value="<?= $ann['id'] ?>">
                    <?php if(!isLoggedIn()): ?>
                    <div class="form-group"><label>Votre nom</label><input type="text" name="nom" placeholder="Nom" required></div>
                    <div class="form-group"><label>Email</label><input type="email" name="email" placeholder="email@..." required></div>
                    <?php endif; ?>
                    <div class="form-group"><label>Message *</label><textarea name="message" rows="4" required placeholder="Bonjour, je suis intéressé(e) par votre annonce..."></textarea></div>
                    <button type="submit" class="btn btn-gold" style="width:100%">Envoyer</button>
                </form>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Similaires -->
    <?php if($similaires): ?>
    <div style="margin-top:3rem">
        <h3 style="font-size:1.4rem;margin-bottom:1.2rem">Annonces similaires</h3>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:1rem">
            <?php foreach($similaires as $s): ?>
            <a href="index.php?page=annonce_detail&id=<?= $s['id'] ?>" style="background:var(--white);box-shadow:var(--shadow);overflow:hidden;display:block">
                <?php if($s['image_url']): ?><img src="<?= clean($s['image_url']) ?>" style="width:100%;height:130px;object-fit:cover" loading="lazy"><?php endif; ?>
                <div style="padding:.8rem"><div style="font-size:.88rem;font-weight:500"><?= clean($s['titre']) ?></div>
                <div style="font-family:'Cormorant Garamond',serif;color:var(--gold);font-size:1.1rem"><?= $s['type_prix']==='gratuit'?'Gratuit':number_format($s['prix']??0,0,',',' ').' FCFA' ?></div></div>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
</div>
<style>@media(max-width:700px){.ann-detail-grid{grid-template-columns:1fr!important}}</style>
    <?php
}

function ann_render_new($db, $cats) {
    requireLogin();
    ?>
<div style="background:var(--dark);padding:2rem;text-align:center"><h2 style="font-size:2rem;color:var(--white);font-weight:300">Déposer une <em style="color:var(--gold)">annonce</em></h2></div>
<div class="section section-cream">
<div class="container" style="max-width:720px">
    <div class="card">
        <div class="card-head"><h3>Informations de l'annonce</h3></div>
        <div class="card-body">
            <form method="POST" action="index.php">
                <input type="hidden" name="action" value="ann_publish">
                <div class="form-group"><label>Titre *</label><input type="text" name="titre" required placeholder="Ex: iPhone 14 Pro Max 256Go comme neuf" maxlength="200"></div>
                <div class="grid-2">
                    <div class="form-group"><label>Catégorie</label>
                        <select name="categorie_id"><option value="">Choisir...</option>
                        <?php foreach($cats as $c): ?><option value="<?= $c['id'] ?>"><?= clean($c['icone'].' '.$c['nom']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group"><label>Localisation</label><input type="text" name="localisation" placeholder="Ex: Abidjan, Cocody"></div>
                </div>
                <div class="form-group"><label>Description *</label><textarea name="description" rows="6" required placeholder="Décrivez votre article en détail : état, caractéristiques, raison de la vente..."></textarea></div>
                <div class="grid-2">
                    <div class="form-group"><label>Prix (FCFA)</label><input type="number" name="prix" min="0" step="100" placeholder="Ex: 150000"></div>
                    <div class="form-group"><label>Type de prix</label>
                        <select name="type_prix">
                            <option value="fixe">Prix fixe</option>
                            <option value="negociable">Négociable</option>
                            <option value="gratuit">Gratuit</option>
                            <option value="a_discuter">À discuter</option>
                        </select>
                    </div>
                </div>
                <div class="form-group"><label>Image principale (URL)</label><input type="text" name="image_url" placeholder="https://..."></div>
                <div class="grid-2">
                    <div class="form-group"><label>Photo 2 (URL)</label><input type="text" name="image2_url" placeholder="https://..."></div>
                    <div class="form-group"><label>Photo 3 (URL)</label><input type="text" name="image3_url" placeholder="https://..."></div>
                </div>
                <div class="form-group"><label>Date d'expiration (optionnel)</label><input type="date" name="date_expiration" min="<?= date('Y-m-d',strtotime('+7 day')) ?>"></div>
                <div style="display:flex;gap:1rem;flex-wrap:wrap;margin-top:1rem">
                    <button type="submit" class="btn btn-gold">✅ Publier l'annonce</button>
                    <a href="index.php?page=annonces" class="btn btn-dark">Annuler</a>
                </div>
            </form>
        </div>
    </div>
</div>
</div>
    <?php
}

function ann_render_mes($db) {
    requireLogin();
    $stmt = $db->prepare("SELECT a.*, c.nom AS cat_nom FROM annonces a LEFT JOIN annonces_categories c ON a.categorie_id=c.id WHERE a.utilisateur_id=? ORDER BY a.date_publication DESC");
    $stmt->execute([$_SESSION['user_id']]);
    $annonces = $stmt->fetchAll();
    $bclass = ['active'=>'badge-confirmee','suspendue'=>'badge-attente','vendue'=>'badge-terminee','expiree'=>'badge-annulee'];
    $blabel = ['active'=>'Active','suspendue'=>'Suspendue','vendue'=>'Vendue','expiree'=>'Expirée'];
    ?>
<div class="dash-header"><h2>Mes <span>Annonces</span></h2></div>
<div style="padding:2rem;max-width:1000px;margin:0 auto">
    <div style="text-align:right;margin-bottom:1.2rem">
        <a href="index.php?page=annonce_new" class="btn btn-gold btn-sm">+ Nouvelle annonce</a>
    </div>
    <?php if(empty($annonces)): ?>
    <div class="empty"><div class="empty-icon">📋</div><p>Aucune annonce.</p><a href="index.php?page=annonce_new" class="btn btn-gold" style="margin-top:1rem">Déposer ma 1ère annonce</a></div>
    <?php else: ?>
    <div class="card"><div class="card-body">
        <table>
            <thead><tr><th>Titre</th><th>Catégorie</th><th>Prix</th><th>Vues</th><th>Statut</th><th>Date</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach($annonces as $ann): ?>
            <tr>
                <td><a href="index.php?page=annonce_detail&id=<?= $ann['id'] ?>"><?= clean(mb_substr($ann['titre'],0,40)) ?><?= mb_strlen($ann['titre'])>40?'...':'' ?></a></td>
                <td><?= clean($ann['cat_nom']??'—') ?></td>
                <td><?= $ann['type_prix']==='gratuit'?'Gratuit':($ann['prix']?number_format($ann['prix'],0,',',' ').' FCFA':'—') ?></td>
                <td><?= $ann['vues'] ?></td>
                <td><span class="badge <?= $bclass[$ann['statut']] ?>"><?= $blabel[$ann['statut']] ?></span></td>
                <td><?= formatDate($ann['date_publication']) ?></td>
                <td style="display:flex;gap:.3rem;flex-wrap:wrap">
                    <?php if($ann['statut']==='active'): ?>
                    <form method="POST" style="display:inline"><input type="hidden" name="action" value="ann_mark_sold"><input type="hidden" name="annonce_id" value="<?= $ann['id'] ?>"><button type="submit" class="btn btn-green btn-sm">✅ Vendu</button></form>
                    <?php endif; ?>
                    <form method="POST" style="display:inline" onsubmit="return confirm('Supprimer ?')"><input type="hidden" name="action" value="ann_delete"><input type="hidden" name="annonce_id" value="<?= $ann['id'] ?>"><button type="submit" class="btn btn-red btn-sm">🗑</button></form>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div></div>
    <?php endif; ?>
</div>
    <?php
}

function ann_render_admin($db, $cats) {
    requireAdmin();
    $annonces = $db->query("SELECT a.*, c.nom AS cat_nom, u.prenom, u.nom AS u_nom FROM annonces a LEFT JOIN annonces_categories c ON a.categorie_id=c.id JOIN utilisateurs u ON a.utilisateur_id=u.id ORDER BY a.date_publication DESC")->fetchAll();
    $bclass = ['active'=>'badge-confirmee','suspendue'=>'badge-attente','vendue'=>'badge-terminee','expiree'=>'badge-annulee'];
    $blabel = ['active'=>'Active','suspendue'=>'Suspendue','vendue'=>'Vendue','expiree'=>'Expirée'];
    $nb_actives  = count(array_filter($annonces, fn($a)=>$a['statut']==='active'));
    $total_vues  = array_sum(array_column($annonces, 'vues'));
    ?>
<div class="dash-header"><h2>Annonces <span>Grand Luxe</span> — Admin</h2></div>
<div style="padding:2rem;max-width:1100px;margin:0 auto">
    <div class="stats-grid" style="grid-template-columns:repeat(3,1fr);margin-bottom:2rem">
        <div class="stat-card"><div class="stat-val"><?= count($annonces) ?></div><div class="stat-lbl">Total annonces</div></div>
        <div class="stat-card"><div class="stat-val"><?= $nb_actives ?></div><div class="stat-lbl">Actives</div></div>
        <div class="stat-card"><div class="stat-val"><?= $total_vues ?></div><div class="stat-lbl">Vues totales</div></div>
    </div>
    <div class="card"><div class="card-head"><h3>📋 Toutes les annonces</h3></div><div class="card-body">
        <table>
            <thead><tr><th>Titre</th><th>Vendeur</th><th>Catégorie</th><th>Prix</th><th>Vues</th><th>Statut</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach($annonces as $ann): ?>
            <tr>
                <td><a href="index.php?page=annonce_detail&id=<?= $ann['id'] ?>"><?= clean(mb_substr($ann['titre'],0,35)) ?>...</a></td>
                <td><?= clean($ann['prenom'].' '.$ann['u_nom']) ?></td>
                <td><?= clean($ann['cat_nom']??'—') ?></td>
                <td><?= $ann['type_prix']==='gratuit'?'Gratuit':($ann['prix']?number_format($ann['prix'],0,',',' ').' FCFA':'—') ?></td>
                <td><?= $ann['vues'] ?></td>
                <td><span class="badge <?= $bclass[$ann['statut']] ?>"><?= $blabel[$ann['statut']] ?></span></td>
                <td style="display:flex;gap:.3rem;flex-wrap:wrap">
                    <form method="POST" style="display:inline"><input type="hidden" name="action" value="ann_admin_toggle"><input type="hidden" name="annonce_id" value="<?= $ann['id'] ?>"><button type="submit" class="btn <?= $ann['statut']==='active'?'btn-orange':'btn-green' ?> btn-sm"><?= $ann['statut']==='active'?'Suspendre':'Activer' ?></button></form>
                    <form method="POST" style="display:inline" onsubmit="return confirm('Supprimer ?')"><input type="hidden" name="action" value="ann_delete"><input type="hidden" name="annonce_id" value="<?= $ann['id'] ?>"><button type="submit" class="btn btn-red btn-sm">🗑</button></form>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div></div>
</div>
    <?php
}
