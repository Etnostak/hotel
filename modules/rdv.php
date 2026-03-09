<?php
/**
 * ============================================
 * MODULE PRISE DE RENDEZ-VOUS (SPA / SERVICES)
 * Hôtel Le Grand Luxe
 * ============================================
 * Pages : rdv, rdv_booking, rdv_mes_rdv, rdv_admin
 */

function rdv_handle_post($db) {
    $action = clean($_POST['action'] ?? '');

    if ($action === 'rdv_book') {
        requireLogin();
        $service_id   = (int)($_POST['service_id'] ?? 0);
        $praticien_id = (int)($_POST['praticien_id'] ?? 0) ?: null;
        $date_rdv     = clean($_POST['date_rdv'] ?? '');
        $heure        = clean($_POST['heure_debut'] ?? '');
        $note         = clean($_POST['note'] ?? '');

        if (!$service_id || !$date_rdv || !$heure) {
            setFlash('error', 'Veuillez remplir tous les champs.');
            redirect('index.php?page=rdv_booking&service=' . $service_id);
        }
        if (strtotime($date_rdv) < strtotime('today')) {
            setFlash('error', 'La date ne peut pas être dans le passé.');
            redirect('index.php?page=rdv_booking&service=' . $service_id);
        }

        // Calculer heure_fin
        $s = $db->prepare("SELECT duree_minutes FROM rdv_services WHERE id=?");
        $s->execute([$service_id]);
        $service = $s->fetch();
        if (!$service) { setFlash('error', 'Service introuvable.'); redirect('index.php?page=rdv'); }

        $heure_fin = date('H:i:s', strtotime($heure) + $service['duree_minutes']*60);

        // Vérif double réservation praticien
        if ($praticien_id) {
            $chk = $db->prepare("SELECT id FROM rdv_rendez_vous WHERE praticien_id=? AND date_rdv=? AND statut NOT IN('annule') AND NOT (heure_fin<=? OR heure_debut>=?)");
            $chk->execute([$praticien_id, $date_rdv, $heure, $heure_fin]);
            if ($chk->fetch()) {
                setFlash('error', 'Ce praticien n\'est pas disponible à cet horaire.');
                redirect('index.php?page=rdv_booking&service=' . $service_id);
            }
        }

        $ref = 'RDV-' . strtoupper(substr(md5(uniqid(rand(),true)),0,7));
        $db->prepare("INSERT INTO rdv_rendez_vous (reference,utilisateur_id,service_id,praticien_id,date_rdv,heure_debut,heure_fin,note) VALUES (?,?,?,?,?,?,?,?)")
           ->execute([$ref,$_SESSION['user_id'],$service_id,$praticien_id,$date_rdv,$heure,$heure_fin,$note]);
        setFlash('success', "✅ Rendez-vous <strong>$ref</strong> réservé ! Nous confirmerons dans les 24h.");
        redirect('index.php?page=rdv_mes_rdv');
    }

    if ($action === 'rdv_annuler') {
        requireLogin();
        $id = (int)($_POST['rdv_id'] ?? 0);
        $chk = $db->prepare("SELECT id FROM rdv_rendez_vous WHERE id=? AND utilisateur_id=? AND statut IN('en_attente','confirme')");
        $chk->execute([$id, $_SESSION['user_id']]);
        if (!$chk->fetch()) { setFlash('error', 'Impossible d\'annuler.'); redirect('index.php?page=rdv_mes_rdv'); }
        $db->prepare("UPDATE rdv_rendez_vous SET statut='annule' WHERE id=?")->execute([$id]);
        setFlash('success', 'Rendez-vous annulé.');
        redirect('index.php?page=rdv_mes_rdv');
    }

    if ($action === 'rdv_admin_update') {
        requireAdmin();
        $id     = (int)($_POST['rdv_id'] ?? 0);
        $statut = clean($_POST['statut'] ?? '');
        $valid  = ['en_attente','confirme','annule','termine'];
        if ($id && in_array($statut, $valid)) {
            $db->prepare("UPDATE rdv_rendez_vous SET statut=? WHERE id=?")->execute([$statut,$id]);
            setFlash('success', 'Statut mis à jour.');
        }
        redirect('index.php?page=rdv_admin');
    }

    if ($action === 'rdv_add_service') {
        requireAdmin();
        $nom   = clean($_POST['nom'] ?? '');
        $duree = (int)($_POST['duree_minutes'] ?? 60);
        $prix  = (int)($_POST['prix'] ?? 0);
        $cat   = clean($_POST['categorie'] ?? '');
        $desc  = clean($_POST['description'] ?? '');
        $img   = clean($_POST['image_url'] ?? '');
        if (!$nom || !$prix) { setFlash('error', 'Nom et prix requis.'); redirect('index.php?page=rdv_admin'); }
        $db->prepare("INSERT INTO rdv_services (nom,description,duree_minutes,prix,categorie,image_url) VALUES (?,?,?,?,?,?)")
           ->execute([$nom,$desc,$duree,$prix,$cat,$img]);
        setFlash('success', 'Service ajouté.');
        redirect('index.php?page=rdv_admin');
    }
}

function rdv_render($db, $page_name) {
    switch($page_name) {
        case 'rdv':         rdv_render_liste($db); break;
        case 'rdv_booking': rdv_render_booking($db); break;
        case 'rdv_mes_rdv': rdv_render_mes_rdv($db); break;
        case 'rdv_admin':   rdv_render_admin($db); break;
    }
}

function rdv_render_liste($db) {
    $cat   = clean($_GET['cat'] ?? '');
    $where = $cat ? "WHERE actif=1 AND categorie=?" : "WHERE actif=1";
    $stmt  = $db->prepare("SELECT * FROM rdv_services $where ORDER BY categorie, prix ASC");
    $stmt->execute($cat ? [$cat] : []);
    $services = $stmt->fetchAll();

    $cats = $db->query("SELECT DISTINCT categorie FROM rdv_services WHERE actif=1 AND categorie IS NOT NULL ORDER BY categorie")->fetchAll(PDO::FETCH_COLUMN);
    ?>
<div style="background:var(--dark);padding:3rem 2rem;text-align:center">
    <div class="section-label" style="color:var(--gold)">Détente & Bien-être</div>
    <h2 style="font-size:clamp(2rem,5vw,3.5rem);color:var(--white);font-weight:300">Spa & <em style="color:var(--gold)">Services</em></h2>
    <p style="color:rgba(255,255,255,.4);margin-top:.8rem">Réservez vos soins et prestations en quelques clics</p>
</div>

<!-- Filtres catégories -->
<div style="background:var(--cream2);padding:1rem 2rem;display:flex;gap:.8rem;flex-wrap:wrap;justify-content:center">
    <a href="index.php?page=rdv" class="btn btn-sm <?= !$cat?'btn-gold':'btn-outline-gold' ?>">Tous</a>
    <?php foreach($cats as $c): ?>
    <a href="index.php?page=rdv&cat=<?= urlencode($c) ?>" class="btn btn-sm <?= $cat===$c?'btn-gold':'btn-outline-gold' ?>"><?= clean($c) ?></a>
    <?php endforeach; ?>
    <?php if(isLoggedIn()): ?>
    <a href="index.php?page=rdv_mes_rdv" class="btn btn-dark btn-sm" style="margin-left:auto">📅 Mes rendez-vous</a>
    <?php endif; ?>
    <?php if(isAdmin()): ?>
    <a href="index.php?page=rdv_admin" class="btn btn-gold btn-sm">⚙️ Admin</a>
    <?php endif; ?>
</div>

<div class="section section-cream">
<div class="container">
    <?php if(empty($services)): ?>
    <div class="empty"><p>Aucun service disponible.</p></div>
    <?php else: ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:1.5rem">
        <?php foreach($services as $svc): ?>
        <div style="background:var(--white);box-shadow:var(--shadow);overflow:hidden;transition:transform .25s" onmouseover="this.style.transform='translateY(-5px)'" onmouseout="this.style.transform=''">
            <?php if($svc['image_url']): ?>
            <div style="height:200px;overflow:hidden"><img src="<?= clean($svc['image_url']) ?>" style="width:100%;height:100%;object-fit:cover" loading="lazy"></div>
            <?php endif; ?>
            <div style="padding:1.2rem">
                <div style="font-size:.65rem;color:var(--gold);text-transform:uppercase;letter-spacing:.15em;margin-bottom:.3rem"><?= clean($svc['categorie']??'') ?></div>
                <div style="font-size:1.1rem;font-weight:500;margin-bottom:.5rem"><?= clean($svc['nom']) ?></div>
                <p style="font-size:.78rem;color:var(--textl);margin-bottom:.8rem;line-height:1.6"><?= clean(mb_substr($svc['description']??'',0,100)) ?>...</p>
                <div style="display:flex;gap:1rem;margin-bottom:.8rem">
                    <span style="font-size:.78rem;color:var(--textl)">⏱ <?= $svc['duree_minutes'] ?> min</span>
                </div>
                <div style="display:flex;justify-content:space-between;align-items:center">
                    <div style="font-family:'Cormorant Garamond',serif;font-size:1.4rem;color:var(--gold)"><?= number_format($svc['prix'],0,',',' ') ?> <span style="font-size:.75rem;color:var(--textl)">FCFA</span></div>
                    <a href="<?= isLoggedIn()?'index.php?page=rdv_booking&service='.$svc['id']:'index.php?page=login' ?>" class="btn btn-gold btn-sm">Réserver</a>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
</div>
    <?php
}

function rdv_render_booking($db) {
    requireLogin();
    $sid  = (int)($_GET['service'] ?? 0);
    $stmt = $db->prepare("SELECT * FROM rdv_services WHERE id=? AND actif=1");
    $stmt->execute([$sid]);
    $service = $stmt->fetch();
    if (!$service) { echo '<div class="section"><div class="empty"><p>Service introuvable.</p><a href="index.php?page=rdv" class="btn btn-gold">Retour</a></div></div>'; return; }

    $praticiens = $db->query("SELECT * FROM rdv_praticiens WHERE actif=1 ORDER BY prenom")->fetchAll();
    // Créneaux horaires génériques
    $creneaux = [];
    for ($h = 9; $h <= 17; $h++) {
        $creneaux[] = sprintf('%02d:00', $h);
        $creneaux[] = sprintf('%02d:30', $h);
    }
    ?>
<div style="background:var(--dark);padding:2rem;text-align:center">
    <h2 style="font-size:2rem;color:var(--white);font-weight:300">Réserver un soin</h2>
</div>
<div class="section section-cream">
<div class="container" style="max-width:680px">
    <!-- Info service -->
    <div style="background:var(--dark);color:var(--white);padding:1.2rem 1.5rem;margin-bottom:1.8rem;display:flex;gap:1rem;align-items:center">
        <?php if($service['image_url']): ?><img src="<?= clean($service['image_url']) ?>" style="width:70px;height:70px;object-fit:cover;flex-shrink:0"><?php endif; ?>
        <div>
            <div style="font-size:.7rem;color:var(--gold);text-transform:uppercase;letter-spacing:.15em"><?= clean($service['categorie']??'') ?></div>
            <div style="font-family:'Cormorant Garamond',serif;font-size:1.5rem"><?= clean($service['nom']) ?></div>
            <div style="font-size:.8rem;color:rgba(255,255,255,.5)">⏱ <?= $service['duree_minutes'] ?> min — <?= number_format($service['prix'],0,',',' ') ?> FCFA</div>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h3>Choisir date & horaire</h3></div>
        <div class="card-body">
            <form method="POST" action="index.php">
                <input type="hidden" name="action" value="rdv_book">
                <input type="hidden" name="service_id" value="<?= $service['id'] ?>">

                <?php if(!empty($praticiens)): ?>
                <div class="form-group">
                    <label>Praticien (optionnel)</label>
                    <select name="praticien_id">
                        <option value="">Premier disponible</option>
                        <?php foreach($praticiens as $p): ?>
                        <option value="<?= $p['id'] ?>"><?= clean($p['prenom'].' '.$p['nom']) ?> — <?= clean($p['specialite']??'') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>

                <div class="grid-2">
                    <div class="form-group">
                        <label>Date *</label>
                        <input type="date" name="date_rdv" required min="<?= date('Y-m-d', strtotime('+1 day')) ?>" value="<?= date('Y-m-d', strtotime('+1 day')) ?>">
                    </div>
                    <div class="form-group">
                        <label>Heure *</label>
                        <select name="heure_debut" required>
                            <?php foreach($creneaux as $cr): ?>
                            <option value="<?= $cr ?>"><?= $cr ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group"><label>Note / Demandes spéciales</label><textarea name="note" rows="2" placeholder="Allergies, préférences, ..."></textarea></div>
                <div style="display:flex;gap:1rem;flex-wrap:wrap">
                    <button type="submit" class="btn btn-gold">✅ Confirmer le rendez-vous</button>
                    <a href="index.php?page=rdv" class="btn btn-dark">← Retour</a>
                </div>
            </form>
        </div>
    </div>
</div>
</div>
    <?php
}

function rdv_render_mes_rdv($db) {
    requireLogin();
    $stmt = $db->prepare("SELECT r.*, s.nom AS service_nom, s.duree_minutes, s.prix, s.categorie, CONCAT(p.prenom,' ',p.nom) AS praticien_nom FROM rdv_rendez_vous r JOIN rdv_services s ON r.service_id=s.id LEFT JOIN rdv_praticiens p ON r.praticien_id=p.id WHERE r.utilisateur_id=? ORDER BY r.date_rdv DESC");
    $stmt->execute([$_SESSION['user_id']]);
    $rdvs = $stmt->fetchAll();
    $bclass = ['en_attente'=>'badge-attente','confirme'=>'badge-confirmee','annule'=>'badge-annulee','termine'=>'badge-terminee'];
    $blabel = ['en_attente'=>'En attente','confirme'=>'Confirmé ✅','annule'=>'Annulé','termine'=>'Terminé'];
    ?>
<div class="dash-header">
    <h2>Mes <span>Rendez-vous</span></h2>
    <p>Soins & Services Spa — Hôtel Le Grand Luxe</p>
</div>
<div style="padding:2rem;max-width:900px;margin:0 auto">
    <div style="text-align:right;margin-bottom:1.2rem">
        <a href="index.php?page=rdv" class="btn btn-gold btn-sm">+ Nouveau rendez-vous</a>
    </div>
    <?php if(empty($rdvs)): ?>
    <div class="empty"><div class="empty-icon">📅</div><p>Aucun rendez-vous.</p><a href="index.php?page=rdv" class="btn btn-gold" style="margin-top:1rem">Découvrir nos soins</a></div>
    <?php else: ?>
    <div class="card">
        <div class="card-body">
            <table>
                <thead><tr><th>Référence</th><th>Service</th><th>Date</th><th>Heure</th><th>Praticien</th><th>Prix</th><th>Statut</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach($rdvs as $r): ?>
                <tr>
                    <td><strong><?= clean($r['reference']) ?></strong></td>
                    <td><?= clean($r['service_nom']) ?><br><small style="color:var(--textl)"><?= clean($r['categorie']??'') ?></small></td>
                    <td><?= formatDate($r['date_rdv']) ?></td>
                    <td><?= substr($r['heure_debut'],0,5) ?> – <?= substr($r['heure_fin'],0,5) ?></td>
                    <td><?= clean($r['praticien_nom']??'À définir') ?></td>
                    <td><?= number_format($r['prix'],0,',',' ') ?> FCFA</td>
                    <td><span class="badge <?= $bclass[$r['statut']] ?>"><?= $blabel[$r['statut']] ?></span></td>
                    <td>
                        <?php if(in_array($r['statut'],['en_attente','confirme'])): ?>
                        <form method="POST" onsubmit="return confirm('Annuler ce rendez-vous ?')">
                            <input type="hidden" name="action" value="rdv_annuler">
                            <input type="hidden" name="rdv_id" value="<?= $r['id'] ?>">
                            <button type="submit" class="btn btn-red btn-sm">Annuler</button>
                        </form>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>
    <?php
}

function rdv_render_admin($db) {
    requireAdmin();
    $tab = clean($_GET['tab'] ?? 'rdvs');
    $bclass = ['en_attente'=>'badge-attente','confirme'=>'badge-confirmee','annule'=>'badge-annulee','termine'=>'badge-terminee'];
    $blabel = ['en_attente'=>'En attente','confirme'=>'Confirmé','annule'=>'Annulé','termine'=>'Terminé'];
    ?>
<div class="dash-header">
    <h2>Rendez-vous <span>Grand Luxe</span> — Admin</h2>
</div>
<div style="padding:2rem;max-width:1100px;margin:0 auto">
    <div style="display:flex;gap:1rem;margin-bottom:2rem;flex-wrap:wrap">
        <a href="index.php?page=rdv_admin" class="btn btn-sm <?= $tab==='rdvs'?'btn-gold':'btn-outline-gold' ?>">📅 Rendez-vous</a>
        <a href="index.php?page=rdv_admin&tab=services" class="btn btn-sm <?= $tab==='services'?'btn-gold':'btn-outline-gold' ?>">💆 Services</a>
        <a href="index.php?page=rdv_admin&tab=praticiens" class="btn btn-sm <?= $tab==='praticiens'?'btn-gold':'btn-outline-gold' ?>">👥 Praticiens</a>
        <a href="index.php?page=rdv" class="btn btn-dark btn-sm" style="margin-left:auto">← Retour</a>
    </div>

    <?php if ($tab === 'rdvs'):
        $rdvs = $db->query("SELECT r.*, s.nom AS service_nom, u.prenom, u.nom AS u_nom, CONCAT(p.prenom,' ',p.nom) AS praticien_nom FROM rdv_rendez_vous r JOIN rdv_services s ON r.service_id=s.id JOIN utilisateurs u ON r.utilisateur_id=u.id LEFT JOIN rdv_praticiens p ON r.praticien_id=p.id ORDER BY r.date_rdv DESC")->fetchAll();
    ?>
    <div class="card">
        <div class="card-head"><h3>📅 Tous les rendez-vous (<?= count($rdvs) ?>)</h3></div>
        <div class="card-body">
            <?php if(empty($rdvs)): ?><div class="empty"><p>Aucun rendez-vous.</p></div><?php else: ?>
            <table>
                <thead><tr><th>Référence</th><th>Client</th><th>Service</th><th>Date</th><th>Heure</th><th>Praticien</th><th>Statut</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach($rdvs as $r): ?>
                <tr>
                    <td><strong><?= clean($r['reference']) ?></strong></td>
                    <td><?= clean($r['prenom'].' '.$r['u_nom']) ?></td>
                    <td><?= clean($r['service_nom']) ?></td>
                    <td><?= formatDate($r['date_rdv']) ?></td>
                    <td><?= substr($r['heure_debut'],0,5) ?></td>
                    <td><?= clean($r['praticien_nom']??'—') ?></td>
                    <td><span class="badge <?= $bclass[$r['statut']] ?>"><?= $blabel[$r['statut']] ?></span></td>
                    <td>
                        <form method="POST" style="display:flex;gap:.3rem">
                            <input type="hidden" name="action" value="rdv_admin_update">
                            <input type="hidden" name="rdv_id" value="<?= $r['id'] ?>">
                            <select name="statut" style="font-size:.75rem;padding:.3rem;font-family:'Jost',sans-serif;border:1px solid rgba(0,0,0,.15)">
                                <?php foreach($blabel as $k=>$v): ?><option value="<?= $k ?>" <?= $r['statut']===$k?'selected':'' ?>><?= $v ?></option><?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-gold btn-sm">OK</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>

    <?php elseif ($tab === 'services'):
        $services = $db->query("SELECT * FROM rdv_services ORDER BY categorie,nom")->fetchAll();
    ?>
    <div class="add-form-box" style="margin-bottom:1.5rem">
        <h4>➕ Nouveau service</h4>
        <form method="POST" action="index.php?page=rdv_admin&tab=services">
            <input type="hidden" name="action" value="rdv_add_service">
            <div class="grid-4">
                <div class="form-group"><label>Nom *</label><input type="text" name="nom" required placeholder="Massage relaxant"></div>
                <div class="form-group"><label>Catégorie</label><input type="text" name="categorie" placeholder="Massages"></div>
                <div class="form-group"><label>Durée (min) *</label><input type="number" name="duree_minutes" value="60" min="15" step="15"></div>
                <div class="form-group"><label>Prix (FCFA) *</label><input type="number" name="prix" required min="0"></div>
            </div>
            <div class="form-group"><label>Description</label><input type="text" name="description" placeholder="Description..."></div>
            <div class="form-group"><label>Image URL</label><input type="text" name="image_url" placeholder="https://..."></div>
            <button type="submit" class="btn btn-gold">Ajouter</button>
        </form>
    </div>
    <div class="card">
        <div class="card-head"><h3>💆 Services (<?= count($services) ?>)</h3></div>
        <div class="card-body">
            <table>
                <thead><tr><th>Nom</th><th>Catégorie</th><th>Durée</th><th>Prix</th><th>Statut</th></tr></thead>
                <tbody>
                <?php foreach($services as $s): ?>
                <tr>
                    <td><?= clean($s['nom']) ?></td>
                    <td><?= clean($s['categorie']??'') ?></td>
                    <td><?= $s['duree_minutes'] ?> min</td>
                    <td><?= number_format($s['prix'],0,',',' ') ?> FCFA</td>
                    <td><span class="badge <?= $s['actif']?'badge-confirmee':'badge-annulee' ?>"><?= $s['actif']?'Actif':'Inactif' ?></span></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php elseif ($tab === 'praticiens'):
        $praticiens = $db->query("SELECT p.*, COUNT(r.id) AS nb_rdv FROM rdv_praticiens p LEFT JOIN rdv_rendez_vous r ON r.praticien_id=p.id GROUP BY p.id ORDER BY p.prenom")->fetchAll();
    ?>
    <div class="card">
        <div class="card-head"><h3>👥 Praticiens (<?= count($praticiens) ?>)</h3></div>
        <div class="card-body">
            <table>
                <thead><tr><th>Nom</th><th>Spécialité</th><th>RDV total</th><th>Statut</th></tr></thead>
                <tbody>
                <?php foreach($praticiens as $p): ?>
                <tr>
                    <td><strong><?= clean($p['prenom'].' '.$p['nom']) ?></strong></td>
                    <td><?= clean($p['specialite']??'') ?></td>
                    <td><?= $p['nb_rdv'] ?></td>
                    <td><span class="badge <?= $p['actif']?'badge-confirmee':'badge-annulee' ?>"><?= $p['actif']?'Actif':'Inactif' ?></span></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>
    <?php
}
