<?php
/**
 * ============================================
 * MODULE BLOG / MINI CMS
 * Hôtel Le Grand Luxe
 * Intégration : ajouter dans index.php dans $allowed_pages
 * et inclure ce fichier selon $page
 * ============================================
 */

// ---- Fonctions Blog ----

function blog_slug($texte) {
    $texte = mb_strtolower($texte, 'UTF-8');
    $map = ['à'=>'a','â'=>'a','ä'=>'a','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
            'î'=>'i','ï'=>'i','ô'=>'o','ö'=>'o','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c','ñ'=>'n'];
    $texte = strtr($texte, $map);
    $texte = preg_replace('/[^a-z0-9\s-]/', '', $texte);
    $texte = preg_replace('/[\s-]+/', '-', trim($texte));
    return $texte;
}

function blog_excerpt($html, $longueur = 160) {
    return mb_substr(strip_tags($html), 0, $longueur) . '...';
}

// ---- Gestion des actions POST blog ----
function blog_handle_post($db) {
    $action = clean($_POST['action'] ?? '');

    // Publier / sauvegarder article
    if ($action === 'blog_save_article') {
        requireAdmin();
        $id         = (int)($_POST['article_id'] ?? 0);
        $titre      = clean($_POST['titre'] ?? '');
        $contenu    = $_POST['contenu'] ?? '';
        $resume     = clean($_POST['resume'] ?? '');
        $cat_id     = (int)($_POST['categorie_id'] ?? 0) ?: null;
        $statut     = in_array($_POST['statut']??'', ['brouillon','publie','archive']) ? $_POST['statut'] : 'brouillon';
        $image_url  = clean($_POST['image_url'] ?? '');
        $tags_raw   = clean($_POST['tags'] ?? '');

        if (!$titre || !$contenu) {
            setFlash('error', 'Titre et contenu obligatoires.');
            redirect('index.php?page=blog&tab=admin');
        }

        $slug = blog_slug($titre);
        // Éviter doublons de slug
        $chk = $db->prepare("SELECT id FROM blog_articles WHERE slug=? AND id!=?");
        $chk->execute([$slug, $id]);
        if ($chk->fetch()) $slug .= '-' . time();

        $date_pub = ($statut === 'publie') ? date('Y-m-d H:i:s') : null;

        if ($id) {
            $db->prepare("UPDATE blog_articles SET titre=?,slug=?,resume=?,contenu=?,categorie_id=?,statut=?,image_url=?,date_publication=? WHERE id=?")
               ->execute([$titre,$slug,$resume,$contenu,$cat_id,$statut,$image_url,$date_pub,$id]);
        } else {
            $db->prepare("INSERT INTO blog_articles (titre,slug,resume,contenu,categorie_id,auteur_id,statut,image_url,date_publication) VALUES (?,?,?,?,?,?,?,?,?)")
               ->execute([$titre,$slug,$resume,$contenu,$cat_id,$_SESSION['user_id'],$statut,$image_url,$date_pub]);
            $id = $db->lastInsertId();
        }

        // Gérer les tags
        $db->prepare("DELETE FROM blog_article_tags WHERE article_id=?")->execute([$id]);
        foreach (array_filter(array_map('trim', explode(',', $tags_raw))) as $tag_nom) {
            $db->prepare("INSERT IGNORE INTO blog_tags (nom) VALUES (?)")->execute([$tag_nom]);
            $tag = $db->prepare("SELECT id FROM blog_tags WHERE nom=?");
            $tag->execute([$tag_nom]);
            $tag_id = $tag->fetchColumn();
            if ($tag_id) $db->prepare("INSERT IGNORE INTO blog_article_tags (article_id,tag_id) VALUES (?,?)")->execute([$id,$tag_id]);
        }

        setFlash('success', 'Article ' . ($statut==='publie'?'publié':'sauvegardé') . ' avec succès.');
        redirect('index.php?page=blog&tab=admin');
    }

    // Supprimer article
    if ($action === 'blog_delete_article') {
        requireAdmin();
        $id = (int)($_POST['article_id'] ?? 0);
        $db->prepare("DELETE FROM blog_articles WHERE id=?")->execute([$id]);
        setFlash('success', 'Article supprimé.');
        redirect('index.php?page=blog&tab=admin');
    }

    // Ajouter commentaire
    if ($action === 'blog_add_comment') {
        $article_id = (int)($_POST['article_id'] ?? 0);
        $contenu    = clean($_POST['contenu'] ?? '');
        if (!$article_id || strlen($contenu) < 3) {
            setFlash('error', 'Commentaire trop court.');
            redirect('index.php?page=blog&article=' . $article_id);
        }
        if (isLoggedIn()) {
            $db->prepare("INSERT INTO blog_commentaires (article_id,utilisateur_id,contenu,statut) VALUES (?,?,?,'approuve')")
               ->execute([$article_id,$_SESSION['user_id'],$contenu]);
        } else {
            $nom   = clean($_POST['auteur_nom'] ?? 'Anonyme');
            $email = clean($_POST['auteur_email'] ?? '');
            $db->prepare("INSERT INTO blog_commentaires (article_id,auteur_nom,auteur_email,contenu) VALUES (?,?,?,?)")
               ->execute([$article_id,$nom,$email,$contenu]);
        }
        setFlash('success', isLoggedIn() ? 'Commentaire publié.' : 'Commentaire en attente de modération.');
        redirect('index.php?page=blog&article=' . $article_id . '#commentaires');
    }

    // Modérer commentaire
    if ($action === 'blog_moderate_comment') {
        requireAdmin();
        $id     = (int)($_POST['comment_id'] ?? 0);
        $statut = in_array($_POST['statut']??'',['approuve','spam']) ? $_POST['statut'] : 'spam';
        $db->prepare("UPDATE blog_commentaires SET statut=? WHERE id=?")->execute([$statut,$id]);
        setFlash('success', 'Commentaire mis à jour.');
        redirect('index.php?page=blog&tab=admin&section=commentaires');
    }
}

// ---- Rendu de la page blog ----
function blog_render($db) {
    $tab        = clean($_GET['tab'] ?? '');
    $article_id = (int)($_GET['article'] ?? 0);
    $cat_slug   = clean($_GET['cat'] ?? '');
    $search     = clean($_GET['q'] ?? '');

    // Catégories pour nav
    $categories = $db->query("SELECT * FROM blog_categories ORDER BY nom")->fetchAll();

    // -- ADMIN PANEL --
    if ($tab === 'admin') {
        requireAdmin();
        $section      = clean($_GET['section'] ?? 'articles');
        $edit_id      = (int)($_GET['edit'] ?? 0);
        $edit_article = null;
        $edit_tags    = '';

        if ($edit_id) {
            $stmt = $db->prepare("SELECT * FROM blog_articles WHERE id=?");
            $stmt->execute([$edit_id]);
            $edit_article = $stmt->fetch();
            $tq = $db->prepare("SELECT t.nom FROM blog_tags t JOIN blog_article_tags at ON t.id=at.tag_id WHERE at.article_id=?");
            $tq->execute([$edit_id]);
            $edit_tags = implode(', ', array_column($tq->fetchAll(), 'nom'));
        }

        $articles_admin = $db->query("SELECT a.*, c.nom AS cat_nom, u.prenom, u.nom AS u_nom, (SELECT COUNT(*) FROM blog_commentaires WHERE article_id=a.id AND statut='attente') AS nb_att FROM blog_articles a LEFT JOIN blog_categories c ON a.categorie_id=c.id JOIN utilisateurs u ON a.auteur_id=u.id ORDER BY a.date_creation DESC")->fetchAll();
        $comments_admin = $db->query("SELECT bc.*, ba.titre AS art_titre FROM blog_commentaires bc JOIN blog_articles ba ON bc.article_id=ba.id ORDER BY bc.date_creation DESC LIMIT 50")->fetchAll();
        $nb_attente     = $db->query("SELECT COUNT(*) FROM blog_commentaires WHERE statut='attente'")->fetchColumn();

        blog_render_admin($categories, $articles_admin, $comments_admin, $nb_attente, $edit_article, $edit_tags, $section);
        return;
    }

    // -- ARTICLE DETAIL --
    if ($article_id) {
        $stmt = $db->prepare("SELECT a.*, c.nom AS cat_nom, c.couleur AS cat_color, u.prenom, u.nom AS u_nom FROM blog_articles a LEFT JOIN blog_categories c ON a.categorie_id=c.id JOIN utilisateurs u ON a.auteur_id=u.id WHERE a.id=? AND a.statut='publie'");
        $stmt->execute([$article_id]);
        $article = $stmt->fetch();
        if (!$article) {
            echo '<div class="section"><div class="empty"><p>Article introuvable.</p><a href="index.php?page=blog" class="btn btn-gold">Retour au blog</a></div></div>';
            return;
        }
        // Incrémenter vues
        $db->prepare("UPDATE blog_articles SET vues=vues+1 WHERE id=?")->execute([$article_id]);

        // Tags
        $tq = $db->prepare("SELECT t.nom FROM blog_tags t JOIN blog_article_tags at ON t.id=at.tag_id WHERE at.article_id=?");
        $tq->execute([$article_id]);
        $tags = array_column($tq->fetchAll(), 'nom');

        // Commentaires approuvés
        $cq = $db->prepare("SELECT bc.*, u.prenom, u.nom AS u_nom FROM blog_commentaires bc LEFT JOIN utilisateurs u ON bc.utilisateur_id=u.id WHERE bc.article_id=? AND bc.statut='approuve' ORDER BY bc.date_creation ASC");
        $cq->execute([$article_id]);
        $commentaires = $cq->fetchAll();

        // Articles liés
        $rq = $db->prepare("SELECT id,titre,image_url,date_publication FROM blog_articles WHERE statut='publie' AND id!=? AND categorie_id=? LIMIT 3");
        $rq->execute([$article_id, $article['categorie_id'] ?? 0]);
        $related = $rq->fetchAll();

        blog_render_article($article, $tags, $commentaires, $related);
        return;
    }

    // -- LISTE ARTICLES --
    $where  = "WHERE a.statut='publie'";
    $params = [];
    if ($cat_slug) { $where .= " AND c.slug=?"; $params[] = $cat_slug; }
    if ($search)   { $where .= " AND (a.titre LIKE ? OR a.resume LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }

    $stmt = $db->prepare("SELECT a.*, c.nom AS cat_nom, c.couleur AS cat_color, u.prenom, u.nom AS u_nom, (SELECT COUNT(*) FROM blog_commentaires WHERE article_id=a.id AND statut='approuve') AS nb_comments FROM blog_articles a LEFT JOIN blog_categories c ON a.categorie_id=c.id JOIN utilisateurs u ON a.auteur_id=u.id $where ORDER BY a.date_publication DESC");
    $stmt->execute($params);
    $articles = $stmt->fetchAll();

    blog_render_list($articles, $categories, $cat_slug, $search);
}

function blog_render_list($articles, $categories, $cat_slug, $search) {
    ?>
<div style="background:var(--dark);padding:3rem 2rem;text-align:center">
    <div class="section-label" style="color:var(--gold)">Actualités & Inspirations</div>
    <h2 style="font-size:clamp(2rem,5vw,3.5rem);color:var(--white);font-weight:300">Le <em style="color:var(--gold)">Blog</em> du Grand Luxe</h2>
</div>

<!-- Filtres -->
<div style="background:var(--cream2);padding:1.2rem 2rem;display:flex;gap:.8rem;flex-wrap:wrap;align-items:center;justify-content:center">
    <a href="index.php?page=blog" class="btn btn-sm <?= !$cat_slug?'btn-gold':'btn-outline-gold' ?>">Tous</a>
    <?php foreach($categories as $cat): ?>
    <a href="index.php?page=blog&cat=<?= $cat['slug'] ?>" class="btn btn-sm <?= $cat_slug===$cat['slug']?'btn-gold':'btn-outline-gold' ?>"><?= clean($cat['nom']) ?></a>
    <?php endforeach; ?>
    <form method="GET" action="index.php" style="margin-left:auto;display:flex;gap:.5rem">
        <input type="hidden" name="page" value="blog">
        <input type="text" name="q" placeholder="🔍 Rechercher..." value="<?= $search ?>" style="padding:.45rem .9rem;font-size:.82rem;border:1px solid rgba(0,0,0,.15);background:var(--white);font-family:'Jost',sans-serif">
        <button type="submit" class="btn btn-dark btn-sm">Rechercher</button>
    </form>
</div>

<div class="section section-cream">
<div class="container">
    <?php if(isAdmin()): ?>
    <div style="text-align:right;margin-bottom:1.2rem">
        <a href="index.php?page=blog&tab=admin" class="btn btn-gold btn-sm">⚙️ Gérer le blog</a>
        <a href="index.php?page=blog&tab=admin&edit=new" class="btn btn-dark btn-sm">+ Nouvel article</a>
    </div>
    <?php endif; ?>

    <?php if(empty($articles)): ?>
    <div class="empty"><div class="empty-icon">📝</div><p>Aucun article trouvé.</p></div>
    <?php else: ?>

    <!-- Article vedette -->
    <?php $premier = $articles[0]; $reste = array_slice($articles, 1); ?>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:2rem;margin-bottom:2rem" class="blog-hero-grid">
        <a href="index.php?page=blog&article=<?= $premier['id'] ?>" style="display:block;overflow:hidden;position:relative;min-height:400px;background:var(--dark)">
            <?php if($premier['image_url']): ?>
            <img src="<?= clean($premier['image_url']) ?>" style="width:100%;height:100%;object-fit:cover;opacity:.6;position:absolute;inset:0" loading="lazy">
            <?php endif; ?>
            <div style="position:absolute;inset:0;background:linear-gradient(to top,rgba(0,0,0,.85) 0%,transparent 55%)"></div>
            <div style="position:absolute;bottom:0;left:0;padding:2rem">
                <?php if($premier['cat_nom']): ?><span style="background:<?= clean($premier['cat_color']) ?>;color:#000;font-size:.68rem;padding:.2rem .7rem;letter-spacing:.1em;text-transform:uppercase"><?= clean($premier['cat_nom']) ?></span><?php endif; ?>
                <h3 style="font-size:1.8rem;color:var(--white);margin:.6rem 0 .4rem;font-weight:300"><?= clean($premier['titre']) ?></h3>
                <p style="color:rgba(255,255,255,.55);font-size:.82rem"><?= blog_excerpt($premier['resume']?:$premier['contenu'],120) ?></p>
                <div style="font-size:.72rem;color:rgba(255,255,255,.35);margin-top:.8rem">👁 <?= $premier['vues'] ?> vues &nbsp;|&nbsp; 💬 <?= $premier['nb_comments'] ?> commentaires</div>
            </div>
        </a>
        <div style="display:flex;flex-direction:column;gap:1rem">
            <?php foreach(array_slice($reste,0,3) as $art): ?>
            <a href="index.php?page=blog&article=<?= $art['id'] ?>" style="display:flex;gap:1rem;background:var(--white);padding:1rem;box-shadow:var(--shadow);transition:transform .2s" onmouseover="this.style.transform='translateX(4px)'" onmouseout="this.style.transform=''">
                <?php if($art['image_url']): ?>
                <img src="<?= clean($art['image_url']) ?>" style="width:80px;height:80px;object-fit:cover;flex-shrink:0" loading="lazy">
                <?php else: ?><div style="width:80px;height:80px;background:var(--cream2);flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:1.5rem">📝</div><?php endif; ?>
                <div>
                    <?php if($art['cat_nom']): ?><span style="font-size:.65rem;color:<?= clean($art['cat_color']) ?>;text-transform:uppercase;letter-spacing:.1em"><?= clean($art['cat_nom']) ?></span><?php endif; ?>
                    <div style="font-size:.95rem;color:var(--text);margin:.2rem 0"><?= clean($art['titre']) ?></div>
                    <div style="font-size:.72rem;color:var(--textl)"><?= $art['prenom'] ?> <?= $art['u_nom'] ?> &nbsp;|&nbsp; 💬 <?= $art['nb_comments'] ?></div>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Grille reste -->
    <?php if(count($reste) > 3): ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:1.5rem">
        <?php foreach(array_slice($reste,3) as $art): ?>
        <a href="index.php?page=blog&article=<?= $art['id'] ?>" style="background:var(--white);box-shadow:var(--shadow);overflow:hidden;display:block;transition:transform .25s" onmouseover="this.style.transform='translateY(-4px)'" onmouseout="this.style.transform=''">
            <div style="height:180px;background:var(--dark);position:relative">
                <?php if($art['image_url']): ?><img src="<?= clean($art['image_url']) ?>" style="width:100%;height:100%;object-fit:cover" loading="lazy"><?php else: ?><div style="display:flex;align-items:center;justify-content:center;height:100%;font-size:3rem;opacity:.3">📝</div><?php endif; ?>
            </div>
            <div style="padding:1.1rem">
                <?php if($art['cat_nom']): ?><span style="font-size:.65rem;color:<?= clean($art['cat_color']) ?>;text-transform:uppercase;letter-spacing:.1em"><?= clean($art['cat_nom']) ?></span><?php endif; ?>
                <div style="font-size:1.1rem;color:var(--text);margin:.4rem 0"><?= clean($art['titre']) ?></div>
                <p style="font-size:.78rem;color:var(--textl)"><?= blog_excerpt($art['resume']?:$art['contenu'],90) ?></p>
                <div style="font-size:.7rem;color:var(--textl);margin-top:.7rem">💬 <?= $art['nb_comments'] ?> &nbsp;|&nbsp; 👁 <?= $art['vues'] ?></div>
            </div>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>
</div>
<style>
@media(max-width:700px){ .blog-hero-grid{ grid-template-columns:1fr !important; } }
</style>
    <?php
}

function blog_render_article($article, $tags, $commentaires, $related) {
    ?>
<div style="max-width:820px;margin:0 auto;padding:2rem 1rem">
    <!-- Breadcrumb -->
    <div style="font-size:.75rem;color:var(--textl);margin-bottom:1.5rem">
        <a href="index.php?page=blog">Blog</a>
        <?php if($article['cat_nom']): ?> &rsaquo; <a href="index.php?page=blog&cat=<?= blog_slug($article['cat_nom']) ?>"><?= clean($article['cat_nom']) ?></a><?php endif; ?>
        &rsaquo; <?= clean(mb_substr($article['titre'],0,40)) ?>...
    </div>

    <!-- Image hero -->
    <?php if($article['image_url']): ?>
    <div style="height:380px;overflow:hidden;margin-bottom:2rem">
        <img src="<?= clean($article['image_url']) ?>" style="width:100%;height:100%;object-fit:cover" loading="eager">
    </div>
    <?php endif; ?>

    <!-- Meta -->
    <div style="display:flex;gap:1rem;align-items:center;flex-wrap:wrap;margin-bottom:1rem">
        <?php if($article['cat_nom']): ?><span style="background:<?= clean($article['cat_color']) ?>;color:#000;font-size:.68rem;padding:.22rem .7rem;letter-spacing:.1em;text-transform:uppercase"><?= clean($article['cat_nom']) ?></span><?php endif; ?>
        <span style="font-size:.75rem;color:var(--textl)">Par <?= clean($article['prenom']) ?> <?= clean($article['u_nom']) ?></span>
        <span style="font-size:.75rem;color:var(--textl)"><?= $article['date_publication'] ? formatDate($article['date_publication']) : '' ?></span>
        <span style="font-size:.75rem;color:var(--textl)">👁 <?= $article['vues'] ?> vues</span>
    </div>

    <h1 style="font-size:clamp(1.8rem,4vw,2.8rem);font-weight:300;margin-bottom:1.2rem;line-height:1.2"><?= clean($article['titre']) ?></h1>

    <?php if($article['resume']): ?>
    <p style="font-size:1.05rem;color:var(--textl);line-height:1.7;border-left:3px solid var(--gold);padding-left:1.2rem;margin-bottom:2rem"><?= clean($article['resume']) ?></p>
    <?php endif; ?>

    <!-- Contenu -->
    <div style="line-height:1.9;font-size:.93rem;color:var(--text)" class="blog-content">
        <?= nl2br(clean($article['contenu'])) ?>
    </div>

    <!-- Tags -->
    <?php if($tags): ?>
    <div style="margin-top:2rem;display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
        <span style="font-size:.72rem;color:var(--textl);text-transform:uppercase;letter-spacing:.1em">Tags :</span>
        <?php foreach($tags as $tag): ?>
        <span class="equip-tag"><?= clean($tag) ?></span>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Admin -->
    <?php if(isAdmin()): ?>
    <div style="margin-top:1.5rem;display:flex;gap:.8rem">
        <a href="index.php?page=blog&tab=admin&edit=<?= $article['id'] ?>" class="btn btn-gold btn-sm">✏️ Modifier</a>
        <form method="POST" style="display:inline" onsubmit="return confirm('Supprimer cet article ?')">
            <input type="hidden" name="action" value="blog_delete_article">
            <input type="hidden" name="article_id" value="<?= $article['id'] ?>">
            <button type="submit" class="btn btn-red btn-sm">Supprimer</button>
        </form>
    </div>
    <?php endif; ?>

    <!-- Articles liés -->
    <?php if($related): ?>
    <div style="margin-top:3rem">
        <h3 style="font-size:1.4rem;margin-bottom:1.2rem">Articles similaires</h3>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:1rem">
            <?php foreach($related as $r): ?>
            <a href="index.php?page=blog&article=<?= $r['id'] ?>" style="background:var(--white);box-shadow:var(--shadow);overflow:hidden;display:block">
                <?php if($r['image_url']): ?><img src="<?= clean($r['image_url']) ?>" style="width:100%;height:120px;object-fit:cover" loading="lazy"><?php endif; ?>
                <div style="padding:.8rem;font-size:.88rem"><?= clean($r['titre']) ?></div>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- COMMENTAIRES -->
    <div id="commentaires" style="margin-top:3rem">
        <h3 style="font-size:1.4rem;margin-bottom:1.5rem">💬 Commentaires (<?= count($commentaires) ?>)</h3>
        <?php foreach($commentaires as $c): ?>
        <div style="background:var(--white);padding:1.1rem;margin-bottom:1rem;border-left:3px solid var(--cream2)">
            <div style="font-size:.8rem;color:var(--textl);margin-bottom:.4rem">
                <strong><?= clean($c['utilisateur_id'] ? ($c['prenom'].' '.$c['u_nom']) : ($c['auteur_nom']??'Anonyme')) ?></strong>
                &nbsp;·&nbsp; <?= formatDate($c['date_creation']) ?>
            </div>
            <p style="font-size:.88rem"><?= nl2br(clean($c['contenu'])) ?></p>
        </div>
        <?php endforeach; ?>

        <!-- Formulaire commentaire -->
        <div style="background:var(--cream);padding:1.5rem;margin-top:1.5rem">
            <h4 style="font-size:1.2rem;margin-bottom:1rem">Laisser un commentaire</h4>
            <form method="POST" action="index.php">
                <input type="hidden" name="action" value="blog_add_comment">
                <input type="hidden" name="article_id" value="<?= $article['id'] ?>">
                <?php if(!isLoggedIn()): ?>
                <div class="form-row">
                    <div class="form-group"><label>Nom *</label><input type="text" name="auteur_nom" required placeholder="Votre nom"></div>
                    <div class="form-group"><label>Email</label><input type="email" name="auteur_email" placeholder="votre@email.com"></div>
                </div>
                <?php endif; ?>
                <div class="form-group"><label>Commentaire *</label><textarea name="contenu" rows="4" required placeholder="Votre commentaire..."></textarea></div>
                <button type="submit" class="btn btn-gold">Publier le commentaire</button>
            </form>
        </div>
    </div>
</div>
    <?php
}

function blog_render_admin($categories, $articles, $comments, $nb_attente, $edit_article, $edit_tags, $section) {
    ?>
<div class="dash-header">
    <h2>Blog <span>Grand Luxe</span> — Administration</h2>
    <p>Gérez vos articles, commentaires et catégories</p>
</div>
<div style="padding:2rem;max-width:1100px;margin:0 auto">
    <div style="display:flex;gap:1rem;margin-bottom:2rem;flex-wrap:wrap;align-items:center">
        <a href="index.php?page=blog&tab=admin" class="btn btn-sm <?= $section!=='commentaires'?'btn-gold':'btn-outline-gold' ?>">📝 Articles (<?= count($articles) ?>)</a>
        <a href="index.php?page=blog&tab=admin&section=commentaires" class="btn btn-sm <?= $section==='commentaires'?'btn-gold':'btn-outline-gold' ?>">💬 Commentaires <?= $nb_attente>0?"<span style='background:var(--red);color:#fff;border-radius:10px;padding:0 6px;font-size:.7rem'>$nb_attente</span>":'' ?></a>
        <a href="index.php?page=blog" class="btn btn-dark btn-sm" style="margin-left:auto">← Retour au blog</a>
        <a href="index.php?page=blog&tab=admin&edit=new" class="btn btn-gold btn-sm">+ Nouvel article</a>
    </div>

    <?php if($section === 'commentaires'): ?>
    <div class="card">
        <div class="card-head"><h3>💬 Tous les commentaires</h3></div>
        <div class="card-body">
            <?php if(empty($comments)): ?><div class="empty"><p>Aucun commentaire.</p></div><?php else: ?>
            <table>
                <thead><tr><th>Auteur</th><th>Article</th><th>Commentaire</th><th>Date</th><th>Statut</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach($comments as $c): ?>
                <tr>
                    <td><?= clean($c['auteur_nom'] ?? ($c['prenom']??'') . ' ' . ($c['u_nom']??'')) ?></td>
                    <td style="max-width:150px;overflow:hidden;white-space:nowrap;text-overflow:ellipsis"><?= clean($c['art_titre']) ?></td>
                    <td style="max-width:250px;overflow:hidden"><?= clean(mb_substr($c['contenu'],0,80)) ?>...</td>
                    <td><?= formatDate($c['date_creation']) ?></td>
                    <td><span class="badge <?= $c['statut']==='approuve'?'badge-confirmee':($c['statut']==='attente'?'badge-attente':'badge-annulee') ?>"><?= $c['statut'] ?></span></td>
                    <td>
                        <?php if($c['statut']!=='approuve'): ?>
                        <form method="POST" style="display:inline"><input type="hidden" name="action" value="blog_moderate_comment"><input type="hidden" name="comment_id" value="<?= $c['id'] ?>"><input type="hidden" name="statut" value="approuve"><button type="submit" class="btn btn-green btn-sm">Approuver</button></form>
                        <?php endif; ?>
                        <form method="POST" style="display:inline"><input type="hidden" name="action" value="blog_moderate_comment"><input type="hidden" name="comment_id" value="<?= $c['id'] ?>"><input type="hidden" name="statut" value="spam"><button type="submit" class="btn btn-red btn-sm">Spam</button></form>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>

    <?php elseif(isset($_GET['edit'])): ?>
    <!-- FORMULAIRE ÉDITION -->
    <div class="card">
        <div class="card-head"><h3><?= $edit_article ? 'Modifier l\'article' : 'Nouvel article' ?></h3></div>
        <div class="card-body">
            <form method="POST" action="index.php?page=blog&tab=admin">
                <input type="hidden" name="action" value="blog_save_article">
                <?php if($edit_article): ?><input type="hidden" name="article_id" value="<?= $edit_article['id'] ?>"><?php endif; ?>
                <div class="form-group"><label>Titre *</label><input type="text" name="titre" required value="<?= clean($edit_article['titre']??'') ?>" placeholder="Titre de l'article"></div>
                <div class="grid-2">
                    <div class="form-group"><label>Catégorie</label>
                        <select name="categorie_id">
                            <option value="">Sans catégorie</option>
                            <?php foreach($categories as $cat): ?><option value="<?= $cat['id'] ?>" <?= ($edit_article['categorie_id']??0)==$cat['id']?'selected':'' ?>><?= clean($cat['nom']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group"><label>Statut</label>
                        <select name="statut">
                            <option value="brouillon" <?= ($edit_article['statut']??'brouillon')==='brouillon'?'selected':'' ?>>Brouillon</option>
                            <option value="publie" <?= ($edit_article['statut']??'')==='publie'?'selected':'' ?>>Publié</option>
                            <option value="archive" <?= ($edit_article['statut']??'')==='archive'?'selected':'' ?>>Archivé</option>
                        </select>
                    </div>
                </div>
                <div class="form-group"><label>URL de l'image (Unsplash ou autre)</label><input type="text" name="image_url" value="<?= clean($edit_article['image_url']??'') ?>" placeholder="https://images.unsplash.com/..."></div>
                <div class="form-group"><label>Résumé (accroche)</label><textarea name="resume" rows="2" placeholder="Courte description..."><?= clean($edit_article['resume']??'') ?></textarea></div>
                <div class="form-group"><label>Contenu *</label><textarea name="contenu" rows="14" required placeholder="Contenu complet de l'article..."><?= clean($edit_article['contenu']??'') ?></textarea></div>
                <div class="form-group"><label>Tags (séparés par virgule)</label><input type="text" name="tags" value="<?= clean($edit_tags) ?>" placeholder="Luxe, Gastronomie, Spa"></div>
                <div style="display:flex;gap:1rem;flex-wrap:wrap">
                    <button type="submit" class="btn btn-gold">💾 Sauvegarder</button>
                    <a href="index.php?page=blog&tab=admin" class="btn btn-dark">Annuler</a>
                </div>
            </form>
        </div>
    </div>

    <?php else: ?>
    <!-- LISTE ARTICLES -->
    <div class="card">
        <div class="card-head"><h3>📝 Articles</h3></div>
        <div class="card-body">
            <?php if(empty($articles)): ?><div class="empty"><p>Aucun article. <a href="index.php?page=blog&tab=admin&edit=new">Créer le premier</a></p></div><?php else: ?>
            <table>
                <thead><tr><th>Titre</th><th>Catégorie</th><th>Auteur</th><th>Statut</th><th>Vues</th><th>Commentaires</th><th>Date</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach($articles as $a): ?>
                <tr>
                    <td><strong><?= clean(mb_substr($a['titre'],0,45)) ?><?= mb_strlen($a['titre'])>45?'...':'' ?></strong></td>
                    <td><?= clean($a['cat_nom']??'—') ?></td>
                    <td><?= clean($a['prenom']) ?></td>
                    <td><span class="badge <?= $a['statut']==='publie'?'badge-confirmee':($a['statut']==='brouillon'?'badge-attente':'badge-terminee') ?>"><?= $a['statut'] ?></span></td>
                    <td><?= $a['vues'] ?></td>
                    <td><?= $a['nb_att']>0?"<span style='color:var(--orange)'>".$a['nb_att']." en attente</span>" : '—' ?></td>
                    <td><?= formatDate($a['date_creation']) ?></td>
                    <td style="white-space:nowrap">
                        <a href="index.php?page=blog&article=<?= $a['id'] ?>" class="btn btn-dark btn-sm">Voir</a>
                        <a href="index.php?page=blog&tab=admin&edit=<?= $a['id'] ?>" class="btn btn-gold btn-sm">✏️</a>
                        <form method="POST" style="display:inline" onsubmit="return confirm('Supprimer ?')">
                            <input type="hidden" name="action" value="blog_delete_article">
                            <input type="hidden" name="article_id" value="<?= $a['id'] ?>">
                            <button type="submit" class="btn btn-red btn-sm">🗑</button>
                        </form>
                    </td>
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
