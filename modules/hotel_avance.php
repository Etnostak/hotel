<?php
/**
 * ============================================
 * MODULE HÔTEL AVANCÉ : Facturation, CRM Clients, Stats avancées
 * Pages : facturation, gestion_clients, stats_avancees
 * ============================================
 */

function hotel_avance_handle_post($db) {
    $action = clean($_POST['action'] ?? '');

    // Générer une facture depuis une réservation
    if ($action === 'generer_facture') {
        requireAdmin();
        $res_id = (int)($_POST['res_id'] ?? 0);

        // Récupérer réservation
        $stmt = $db->prepare("SELECT * FROM vue_reservations WHERE id=?");
        $stmt->execute([$res_id]);
        $res = $stmt->fetch();
        if (!$res) { setFlash('error', 'Réservation introuvable.'); redirect('index.php?page=facturation'); }

        // Vérif pas déjà facturée
        $chk = $db->prepare("SELECT id FROM factures WHERE reservation_id=?");
        $chk->execute([$res_id]);
        if ($chk->fetch()) { setFlash('error', 'Facture déjà générée pour cette réservation.'); redirect('index.php?page=facturation'); }

        // Extras éventuels
        $extras = $db->prepare("SELECT COALESCE(SUM(montant),0) FROM reservation_extras WHERE reservation_id=?");
        $extras->execute([$res_id]);
        $montant_extras = (int)$extras->fetchColumn();

        $montant_base = $res['prix_total'] + $montant_extras;
        $tva_taux     = 18.00;
        $montant_ht   = round($montant_base / (1 + $tva_taux/100));
        $montant_tva  = $montant_base - $montant_ht;
        $num_facture  = 'FAC-' . date('Y') . '-' . str_pad($db->query("SELECT COUNT(*)+1 FROM factures")->fetchColumn(), 4, '0', STR_PAD_LEFT);

        $db->prepare("INSERT INTO factures (numero,reservation_id,utilisateur_id,montant_ht,tva_taux,montant_tva,montant_ttc) VALUES (?,?,?,?,?,?,?)")
           ->execute([$num_facture,$res_id,$res['utilisateur_id'],$montant_ht,$tva_taux,$montant_tva,$montant_base]);
        $fac_id = $db->lastInsertId();

        // Ligne principale
        $db->prepare("INSERT INTO facture_lignes (facture_id,description,quantite,prix_unitaire) VALUES (?,?,?,?)")
           ->execute([$fac_id, "Séjour {$res['chambre_nom']} ({$res['nb_nuits']} nuit(s))", $res['nb_nuits'], $res['prix_nuit']]);

        // Lignes extras
        $ext_list = $db->prepare("SELECT * FROM reservation_extras WHERE reservation_id=?");
        $ext_list->execute([$res_id]);
        foreach ($ext_list->fetchAll() as $ext) {
            $db->prepare("INSERT INTO facture_lignes (facture_id,description,quantite,prix_unitaire) VALUES (?,?,1,?)")
               ->execute([$fac_id, $ext['description'], $ext['montant']]);
        }

        setFlash('success', "Facture <strong>$num_facture</strong> générée avec succès.");
        redirect('index.php?page=facturation');
    }

    // Marquer facture payée
    if ($action === 'marquer_payee') {
        requireAdmin();
        $id  = (int)($_POST['facture_id'] ?? 0);
        $mdp = clean($_POST['mode_paiement'] ?? 'especes');
        $db->prepare("UPDATE factures SET statut='payee', mode_paiement=?, date_paiement=NOW() WHERE id=?")->execute([$mdp,$id]);
        setFlash('success', 'Facture marquée comme payée.');
        redirect('index.php?page=facturation');
    }

    // Ajouter extra sur réservation
    if ($action === 'add_extra') {
        requireAdmin();
        $res_id = (int)($_POST['res_id'] ?? 0);
        $desc   = clean($_POST['description'] ?? '');
        $mnt    = (int)($_POST['montant'] ?? 0);
        if (!$res_id || !$desc || $mnt <= 0) { setFlash('error', 'Données invalides.'); redirect('index.php?page=facturation'); }
        $db->prepare("INSERT INTO reservation_extras (reservation_id,description,montant) VALUES (?,?,?)")->execute([$res_id,$desc,$mnt]);
        // Mettre à jour prix_total réservation
        $db->prepare("UPDATE reservations SET prix_total=prix_total+? WHERE id=?")->execute([$mnt,$res_id]);
        setFlash('success', 'Extra ajouté.');
        redirect('index.php?page=facturation');
    }

    // Ajouter note client CRM
    if ($action === 'add_client_note') {
        requireAdmin();
        $client_id = (int)($_POST['client_id'] ?? 0);
        $note      = clean($_POST['note'] ?? '');
        $type      = in_array($_POST['type']??'',['general','preference','incident','felicitation']) ? $_POST['type'] : 'general';
        if (!$client_id || strlen($note) < 3) { setFlash('error', 'Note invalide.'); redirect('index.php?page=gestion_clients'); }
        $db->prepare("INSERT INTO client_notes (client_id,auteur_id,note,type) VALUES (?,?,?,?)")->execute([$client_id,$_SESSION['user_id'],$note,$type]);
        setFlash('success', 'Note ajoutée.');
        redirect('index.php?page=gestion_clients&client=' . $client_id);
    }
}

// ============================================================
// PAGE FACTURATION
// ============================================================
function page_facturation($db) {
    requireAdmin();
    $tab = clean($_GET['tab'] ?? 'factures');
    ?>
<div class="dash-header">
    <h2>Facturation <span>Grand Luxe</span></h2>
    <p>Génération et gestion des factures clients</p>
</div>
<div style="padding:2rem;max-width:1150px;margin:0 auto">
    <div style="display:flex;gap:1rem;margin-bottom:2rem;flex-wrap:wrap">
        <a href="index.php?page=facturation" class="btn btn-sm <?= $tab==='factures'?'btn-gold':'btn-outline-gold' ?>">🧾 Factures</a>
        <a href="index.php?page=facturation&tab=a_facturer" class="btn btn-sm <?= $tab==='a_facturer'?'btn-gold':'btn-outline-gold' ?>">⏳ À facturer</a>
        <a href="index.php?page=facturation&tab=extras" class="btn btn-sm <?= $tab==='extras'?'btn-gold':'btn-outline-gold' ?>">➕ Extras</a>
    </div>

    <?php if ($tab === 'factures'):
        $factures = $db->query("SELECT f.*, u.prenom, u.nom AS u_nom, u.email, r.reference AS ref_res, r.date_arrivee, r.date_depart FROM factures f JOIN utilisateurs u ON f.utilisateur_id=u.id JOIN reservations r ON f.reservation_id=r.id ORDER BY f.date_emission DESC")->fetchAll();
        $total_emises = $db->query("SELECT COALESCE(SUM(montant_ttc),0) FROM factures WHERE statut='emise'")->fetchColumn();
        $total_payees = $db->query("SELECT COALESCE(SUM(montant_ttc),0) FROM factures WHERE statut='payee'")->fetchColumn();
    ?>
    <div class="stats-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:1.8rem">
        <div class="stat-card"><div class="stat-val"><?= count($factures) ?></div><div class="stat-lbl">Total factures</div></div>
        <div class="stat-card"><div class="stat-val"><?= count(array_filter($factures,fn($f)=>$f['statut']==='payee')) ?></div><div class="stat-lbl">Payées</div></div>
        <div class="stat-card"><div class="stat-val"><?= number_format($total_payees,0,',',' ') ?></div><div class="stat-lbl">Encaissé (FCFA)</div></div>
        <div class="stat-card" style="border-left-color:var(--orange)"><div class="stat-val"><?= number_format($total_emises,0,',',' ') ?></div><div class="stat-lbl">En attente (FCFA)</div></div>
    </div>
    <div class="card">
        <div class="card-head"><h3>🧾 Toutes les factures</h3></div>
        <div class="card-body">
            <?php if(empty($factures)): ?><div class="empty"><p>Aucune facture générée.</p></div><?php else: ?>
            <table>
                <thead><tr><th>Numéro</th><th>Client</th><th>Réservation</th><th>HT</th><th>TVA</th><th>TTC</th><th>Statut</th><th>Paiement</th><th>Action</th></tr></thead>
                <tbody>
                <?php
                $bclass_f = ['emise'=>'badge-attente','payee'=>'badge-confirmee','annulee'=>'badge-annulee'];
                $blabel_f = ['emise'=>'Émise','payee'=>'Payée ✅','annulee'=>'Annulée'];
                $modes = ['especes'=>'💵 Espèces','carte'=>'💳 Carte','virement'=>'🏦 Virement','mobile_money'=>'📱 Mobile Money'];
                foreach($factures as $f): ?>
                <tr>
                    <td><strong><?= clean($f['numero']) ?></strong></td>
                    <td><?= clean($f['prenom'].' '.$f['u_nom']) ?><br><small><?= clean($f['email']) ?></small></td>
                    <td><?= clean($f['ref_res']) ?><br><small><?= formatDate($f['date_arrivee']) ?> → <?= formatDate($f['date_depart']) ?></small></td>
                    <td><?= number_format($f['montant_ht'],0,',',' ') ?></td>
                    <td><?= number_format($f['montant_tva'],0,',',' ') ?> (<?= $f['tva_taux'] ?>%)</td>
                    <td><strong><?= number_format($f['montant_ttc'],0,',',' ') ?> FCFA</strong></td>
                    <td><span class="badge <?= $bclass_f[$f['statut']] ?>"><?= $blabel_f[$f['statut']] ?></span></td>
                    <td><?= $f['statut']==='payee' ? clean($modes[$f['mode_paiement']]??$f['mode_paiement']) : '—' ?></td>
                    <td>
                        <?php if($f['statut']==='emise'): ?>
                        <form method="POST" style="display:flex;gap:.3rem;flex-wrap:wrap">
                            <input type="hidden" name="action" value="marquer_payee">
                            <input type="hidden" name="facture_id" value="<?= $f['id'] ?>">
                            <select name="mode_paiement" style="font-size:.72rem;padding:.3rem;font-family:'Jost',sans-serif;border:1px solid rgba(0,0,0,.15)">
                                <?php foreach($modes as $k=>$v): ?><option value="<?= $k ?>"><?= $v ?></option><?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-green btn-sm">✅ Payer</button>
                        </form>
                        <?php else: ?>
                        <a href="index.php?page=facturation&imprimer=<?= $f['id'] ?>" class="btn btn-dark btn-sm" target="_blank">🖨️ Imprimer</a>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>

    <?php elseif ($tab === 'a_facturer'):
        // Réservations confirmées/terminées sans facture
        $a_facturer = $db->query("SELECT vr.* FROM vue_reservations vr LEFT JOIN factures f ON f.reservation_id=vr.id WHERE f.id IS NULL AND vr.statut IN('confirmee','terminee') ORDER BY vr.date_arrivee DESC")->fetchAll();
    ?>
    <div class="card">
        <div class="card-head"><h3>⏳ Réservations à facturer (<?= count($a_facturer) ?>)</h3></div>
        <div class="card-body">
            <?php if(empty($a_facturer)): ?><div class="empty"><p>Toutes les réservations ont été facturées. ✅</p></div><?php else: ?>
            <table>
                <thead><tr><th>Référence</th><th>Client</th><th>Chambre</th><th>Séjour</th><th>Nuits</th><th>Montant</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach($a_facturer as $r): ?>
                <tr>
                    <td><strong><?= clean($r['reference']) ?></strong></td>
                    <td><?= clean($r['client_prenom'].' '.$r['client_nom']) ?></td>
                    <td><?= clean($r['chambre_nom']) ?></td>
                    <td><?= formatDate($r['date_arrivee']) ?> → <?= formatDate($r['date_depart']) ?></td>
                    <td><?= $r['nb_nuits'] ?> nuit<?= $r['nb_nuits']>1?'s':'' ?></td>
                    <td><strong><?= number_format($r['prix_total'],0,',',' ') ?> FCFA</strong></td>
                    <td>
                        <form method="POST">
                            <input type="hidden" name="action" value="generer_facture">
                            <input type="hidden" name="res_id" value="<?= $r['id'] ?>">
                            <button type="submit" class="btn btn-gold btn-sm">🧾 Générer facture</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>

    <?php elseif ($tab === 'extras'):
        $res_avec_extras = $db->query("SELECT vr.*, COALESCE((SELECT SUM(montant) FROM reservation_extras WHERE reservation_id=vr.id),0) AS total_extras FROM vue_reservations vr WHERE vr.statut IN('confirmee','terminee') ORDER BY vr.date_arrivee DESC LIMIT 30")->fetchAll();
    ?>
    <div class="add-form-box" style="margin-bottom:1.5rem">
        <h4>➕ Ajouter un extra / consommation</h4>
        <form method="POST" action="index.php?page=facturation&tab=extras">
            <input type="hidden" name="action" value="add_extra">
            <div class="grid-3">
                <div class="form-group"><label>Réservation</label>
                    <select name="res_id" required>
                        <option value="">Choisir...</option>
                        <?php foreach($res_avec_extras as $r): ?><option value="<?= $r['id'] ?>"><?= clean($r['reference']) ?> — <?= clean($r['client_prenom'].' '.$r['client_nom']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group"><label>Description</label><input type="text" name="description" required placeholder="Room service, Minibar, Pressing..."></div>
                <div class="form-group"><label>Montant (FCFA)</label><input type="number" name="montant" required min="100" step="100"></div>
            </div>
            <button type="submit" class="btn btn-gold">Ajouter l'extra</button>
        </form>
    </div>
    <div class="card">
        <div class="card-head"><h3>Extras par réservation</h3></div>
        <div class="card-body">
            <table>
                <thead><tr><th>Réservation</th><th>Client</th><th>Chambre</th><th>Base séjour</th><th>Extras</th><th>Total</th></tr></thead>
                <tbody>
                <?php foreach(array_filter($res_avec_extras,fn($r)=>$r['total_extras']>0) as $r): ?>
                <tr>
                    <td><strong><?= clean($r['reference']) ?></strong></td>
                    <td><?= clean($r['client_prenom'].' '.$r['client_nom']) ?></td>
                    <td><?= clean($r['chambre_nom']) ?></td>
                    <td><?= number_format($r['prix_total']-$r['total_extras'],0,',',' ') ?> FCFA</td>
                    <td style="color:var(--orange)">+<?= number_format($r['total_extras'],0,',',' ') ?> FCFA</td>
                    <td><strong style="color:var(--gold)"><?= number_format($r['prix_total'],0,',',' ') ?> FCFA</strong></td>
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

// ============================================================
// PAGE GESTION CLIENTS (CRM)
// ============================================================
function page_gestion_clients($db) {
    requireAdmin();
    $search    = clean($_GET['q'] ?? '');
    $client_id = (int)($_GET['client'] ?? 0);

    $where  = "WHERE u.role='user'";
    $params = [];
    if ($search) { $where .= " AND (u.nom LIKE ? OR u.prenom LIKE ? OR u.email LIKE ?)"; $params = ["%$search%","%$search%","%$search%"]; }

    $stmt = $db->prepare("SELECT u.*, COUNT(r.id) AS nb_res, COALESCE(SUM(CASE WHEN r.statut IN('confirmee','terminee') THEN r.prix_total ELSE 0 END),0) AS total_depense FROM utilisateurs u LEFT JOIN reservations r ON r.utilisateur_id=u.id $where GROUP BY u.id ORDER BY nb_res DESC");
    $stmt->execute($params);
    $clients = $stmt->fetchAll();

    $client_detail = null;
    $client_reservations = [];
    $client_notes_list = [];
    if ($client_id) {
        $cd = $db->prepare("SELECT * FROM utilisateurs WHERE id=?");
        $cd->execute([$client_id]);
        $client_detail = $cd->fetch();

        $cr = $db->prepare("SELECT * FROM vue_reservations WHERE utilisateur_id=? ORDER BY date_reservation DESC");
        $cr->execute([$client_id]);
        $client_reservations = $cr->fetchAll();

        $cn = $db->prepare("SELECT cn.*, u.prenom AS auteur_prenom FROM client_notes cn JOIN utilisateurs u ON cn.auteur_id=u.id WHERE cn.client_id=? ORDER BY cn.date_creation DESC");
        $cn->execute([$client_id]);
        $client_notes_list = $cn->fetchAll();
    }
    ?>
<div class="dash-header">
    <h2>Gestion <span>Clients</span> — CRM</h2>
    <p>Profils clients, historique des séjours et notes personnalisées</p>
</div>
<div style="padding:2rem;max-width:1150px;margin:0 auto;display:grid;grid-template-columns:<?= $client_id?'340px 1fr':'1fr' ?>;gap:2rem" class="crm-grid">
    <!-- Liste clients -->
    <div>
        <form method="GET" action="index.php" style="display:flex;gap:.5rem;margin-bottom:1.2rem">
            <input type="hidden" name="page" value="gestion_clients">
            <input type="text" name="q" value="<?= $search ?>" placeholder="🔍 Nom, email..." style="flex:1;padding:.5rem .8rem;font-size:.85rem;border:1px solid rgba(0,0,0,.15)">
            <button type="submit" class="btn btn-gold btn-sm">Chercher</button>
        </form>
        <div style="background:var(--white);box-shadow:var(--shadow);overflow:hidden">
            <div style="background:var(--dark);padding:.8rem 1.2rem;font-family:'Cormorant Garamond',serif;color:var(--gold);font-size:1.1rem">👥 <?= count($clients) ?> clients</div>
            <div style="max-height:65vh;overflow-y:auto">
                <?php foreach($clients as $cl):
                    $is_active = $client_id === (int)$cl['id'];
                ?>
                <a href="index.php?page=gestion_clients&client=<?= $cl['id'] ?>&q=<?= urlencode($search) ?>" style="display:flex;gap:.8rem;padding:.9rem 1.1rem;border-bottom:1px solid var(--cream2);align-items:center;background:<?= $is_active?'var(--cream)':'var(--white)' ?>;color:inherit;transition:background .15s" onmouseover="this.style.background='var(--cream)'" onmouseout="this.style.background='<?= $is_active?'var(--cream)':'var(--white)' ?>'">
                    <div style="width:38px;height:38px;border-radius:50%;background:var(--gold);display:flex;align-items:center;justify-content:center;color:#000;font-weight:600;font-size:.9rem;flex-shrink:0"><?= strtoupper(substr($cl['prenom'],0,1).substr($cl['nom'],0,1)) ?></div>
                    <div style="flex:1;min-width:0">
                        <div style="font-weight:500;font-size:.9rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= clean($cl['prenom'].' '.$cl['nom']) ?></div>
                        <div style="font-size:.72rem;color:var(--textl)"><?= clean($cl['email']) ?></div>
                        <div style="font-size:.7rem;color:var(--gold-d)"><?= $cl['nb_res'] ?> séjour(s) — <?= number_format($cl['total_depense'],0,',',' ') ?> FCFA</div>
                    </div>
                    <?php if($is_active): ?><span style="color:var(--gold)">›</span><?php endif; ?>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Détail client -->
    <?php if ($client_detail): ?>
    <div>
        <!-- En-tête profil -->
        <div style="background:var(--dark);padding:1.4rem;display:flex;gap:1rem;align-items:center;margin-bottom:1.2rem">
            <div style="width:55px;height:55px;border-radius:50%;background:var(--gold);display:flex;align-items:center;justify-content:center;color:#000;font-size:1.4rem;font-weight:700;flex-shrink:0"><?= strtoupper(substr($client_detail['prenom'],0,1).substr($client_detail['nom'],0,1)) ?></div>
            <div style="flex:1">
                <div style="font-family:'Cormorant Garamond',serif;font-size:1.6rem;color:var(--white)"><?= clean($client_detail['prenom'].' '.$client_detail['nom']) ?></div>
                <div style="font-size:.78rem;color:rgba(255,255,255,.4)">✉️ <?= clean($client_detail['email']) ?> <?= $client_detail['telephone']?' &nbsp;|&nbsp; 📞 '.clean($client_detail['telephone']):'' ?></div>
                <div style="font-size:.72rem;color:rgba(255,255,255,.3)">Inscrit le <?= formatDate($client_detail['date_inscription']) ?></div>
            </div>
            <div style="text-align:right">
                <div style="font-family:'Cormorant Garamond',serif;font-size:1.8rem;color:var(--gold)"><?= count($client_reservations) ?></div>
                <div style="font-size:.68rem;color:rgba(255,255,255,.4)">SÉJOURS</div>
            </div>
        </div>

        <!-- Stats client -->
        <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:.8rem;margin-bottom:1.2rem">
            <?php
            $confirms = array_filter($client_reservations, fn($r)=>in_array($r['statut'],['confirmee','terminee']));
            $annules  = array_filter($client_reservations, fn($r)=>$r['statut']==='annulee');
            $revenu   = array_sum(array_column($confirms,'prix_total'));
            ?>
            <div class="stat-card"><div class="stat-val"><?= count($confirms) ?></div><div class="stat-lbl">Confirmées</div></div>
            <div class="stat-card"><div class="stat-val"><?= count($annules) ?></div><div class="stat-lbl">Annulées</div></div>
            <div class="stat-card"><div class="stat-val"><?= number_format($revenu,0,',',' ') ?></div><div class="stat-lbl">Total FCFA</div></div>
        </div>

        <!-- Historique séjours -->
        <div class="card" style="margin-bottom:1.2rem">
            <div class="card-head"><h3>🏨 Historique des séjours</h3></div>
            <div class="card-body">
                <?php if(empty($client_reservations)): ?><div class="empty"><p>Aucune réservation.</p></div><?php else: ?>
                <table>
                    <thead><tr><th>Réf</th><th>Chambre</th><th>Dates</th><th>Nuits</th><th>Total</th><th>Statut</th></tr></thead>
                    <tbody>
                    <?php
                    $bclass = ['en_attente'=>'badge-attente','confirmee'=>'badge-confirmee','annulee'=>'badge-annulee','terminee'=>'badge-terminee'];
                    $blabel = ['en_attente'=>'En attente','confirmee'=>'Confirmée','annulee'=>'Annulée','terminee'=>'Terminée'];
                    foreach($client_reservations as $r): ?>
                    <tr>
                        <td><?= clean($r['reference']) ?></td>
                        <td><?= clean($r['chambre_nom']) ?></td>
                        <td><?= formatDate($r['date_arrivee']) ?></td>
                        <td><?= $r['nb_nuits'] ?>n</td>
                        <td><?= number_format($r['prix_total'],0,',',' ') ?></td>
                        <td><span class="badge <?= $bclass[$r['statut']] ?>"><?= $blabel[$r['statut']] ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>

        <!-- Notes CRM -->
        <div class="card">
            <div class="card-head"><h3>📝 Notes & Préférences</h3></div>
            <div class="card-body">
                <!-- Ajouter note -->
                <form method="POST" action="index.php?page=gestion_clients&client=<?= $client_id ?>" style="margin-bottom:1.2rem">
                    <input type="hidden" name="action" value="add_client_note">
                    <input type="hidden" name="client_id" value="<?= $client_id ?>">
                    <div class="grid-2">
                        <div class="form-group"><label>Type de note</label>
                            <select name="type">
                                <option value="general">💬 Général</option>
                                <option value="preference">⭐ Préférence</option>
                                <option value="incident">⚠️ Incident</option>
                                <option value="felicitation">🎉 Félicitation</option>
                            </select>
                        </div>
                        <div></div>
                    </div>
                    <div class="form-group"><label>Note *</label><textarea name="note" rows="2" required placeholder="Ex: Préfère chambre côté jardin, allergique au latex..."></textarea></div>
                    <button type="submit" class="btn btn-gold btn-sm">Ajouter la note</button>
                </form>
                <!-- Liste notes -->
                <?php if(empty($client_notes_list)): ?>
                <div class="empty" style="padding:1rem"><p>Aucune note pour ce client.</p></div>
                <?php else: ?>
                <?php
                $note_icons = ['general'=>'💬','preference'=>'⭐','incident'=>'⚠️','felicitation'=>'🎉'];
                $note_colors = ['general'=>'var(--cream)','preference'=>'#fef9e7','incident'=>'#fdedec','felicitation'=>'#e9f7ef'];
                foreach($client_notes_list as $note): ?>
                <div style="background:<?= $note_colors[$note['type']] ?>;padding:.8rem 1rem;margin-bottom:.6rem;border-left:3px solid var(--gold)">
                    <div style="font-size:.7rem;color:var(--textl);margin-bottom:.3rem">
                        <?= $note_icons[$note['type']] ?> <?= ucfirst($note['type']) ?> &nbsp;|&nbsp;
                        Par <?= clean($note['auteur_prenom']) ?> &nbsp;|&nbsp;
                        <?= formatDate($note['date_creation']) ?>
                    </div>
                    <div style="font-size:.85rem"><?= clean($note['note']) ?></div>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php else: ?>
    <div style="display:flex;align-items:center;justify-content:center;background:var(--cream);font-size:.9rem;color:var(--textl);flex-direction:column;gap:.8rem">
        <div style="font-size:3rem;opacity:.3">👤</div>
        <p>Sélectionnez un client pour voir son profil</p>
    </div>
    <?php endif; ?>
</div>
<style>@media(max-width:768px){.crm-grid{grid-template-columns:1fr!important}}</style>
    <?php
}

// ============================================================
// PAGE STATISTIQUES AVANCÉES
// ============================================================
function page_stats_avancees($db) {
    requireAdmin();

    // Revenus 12 derniers mois
    $revenus_mois = $db->query("SELECT annee, mois, revenus, nb_reservations, nb_annulations FROM vue_revenus_mensuels LIMIT 12")->fetchAll();

    // Taux d'occupation par chambre
    $taux_occ = $db->query("
        SELECT c.numero, c.nom, c.prix_nuit, cat.nom AS cat_nom,
               COUNT(r.id) AS nb_res,
               COALESCE(SUM(DATEDIFF(r.date_depart,r.date_arrivee)),0) AS nuits_reservees,
               COALESCE(SUM(CASE WHEN r.statut IN('confirmee','terminee') THEN r.prix_total ELSE 0 END),0) AS revenus
        FROM chambres c
        LEFT JOIN categories_chambres cat ON c.categorie_id=cat.id
        LEFT JOIN reservations r ON r.chambre_id=c.id
        GROUP BY c.id
        ORDER BY revenus DESC
    ")->fetchAll();

    // Top clients
    $top_clients = $db->query("
        SELECT u.prenom, u.nom, u.email, COUNT(r.id) AS nb_res,
               COALESCE(SUM(CASE WHEN r.statut IN('confirmee','terminee') THEN r.prix_total ELSE 0 END),0) AS total
        FROM utilisateurs u
        LEFT JOIN reservations r ON r.utilisateur_id=u.id
        WHERE u.role='user'
        GROUP BY u.id
        ORDER BY total DESC
        LIMIT 10
    ")->fetchAll();

    // KPIs globaux
    $kpi = [
        'revenu_total'    => $db->query("SELECT COALESCE(SUM(prix_total),0) FROM reservations WHERE statut IN('confirmee','terminee')")->fetchColumn(),
        'revenu_annee'    => $db->query("SELECT COALESCE(SUM(prix_total),0) FROM reservations WHERE statut IN('confirmee','terminee') AND YEAR(date_reservation)=YEAR(NOW())")->fetchColumn(),
        'taux_conversion' => $db->query("SELECT ROUND(100*COUNT(CASE WHEN statut='confirmee' THEN 1 END)/NULLIF(COUNT(*),0),1) FROM reservations")->fetchColumn(),
        'duree_moy'       => $db->query("SELECT ROUND(AVG(DATEDIFF(date_depart,date_arrivee)),1) FROM reservations WHERE statut NOT IN('annulee')")->fetchColumn(),
        'nb_clients'      => $db->query("SELECT COUNT(*) FROM utilisateurs WHERE role='user'")->fetchColumn(),
        'nb_chambres'     => $db->query("SELECT COUNT(*) FROM chambres")->fetchColumn(),
    ];

    $mois_labels = ['','Jan','Fév','Mar','Avr','Mai','Jun','Jul','Aoû','Sep','Oct','Nov','Déc'];
    ?>
<div class="dash-header">
    <h2>Statistiques <span>Avancées</span></h2>
    <p>Analyse des performances de l'Hôtel Le Grand Luxe</p>
</div>
<div style="padding:2rem;max-width:1150px;margin:0 auto">

    <!-- KPIs -->
    <div class="stats-grid" style="grid-template-columns:repeat(auto-fill,minmax(170px,1fr));margin-bottom:2rem">
        <div class="stat-card"><div class="stat-icon">💰</div><div class="stat-val" style="font-size:1.3rem"><?= number_format($kpi['revenu_total'],0,',',' ') ?></div><div class="stat-lbl">Revenus totaux (FCFA)</div></div>
        <div class="stat-card"><div class="stat-icon">📅</div><div class="stat-val" style="font-size:1.3rem"><?= number_format($kpi['revenu_annee'],0,',',' ') ?></div><div class="stat-lbl">Revenus <?= date('Y') ?></div></div>
        <div class="stat-card"><div class="stat-icon">✅</div><div class="stat-val"><?= $kpi['taux_conversion'] ?>%</div><div class="stat-lbl">Taux de confirmation</div></div>
        <div class="stat-card"><div class="stat-icon">🌙</div><div class="stat-val"><?= $kpi['duree_moy'] ?></div><div class="stat-lbl">Nuits moyennes/séjour</div></div>
        <div class="stat-card"><div class="stat-icon">👥</div><div class="stat-val"><?= $kpi['nb_clients'] ?></div><div class="stat-lbl">Clients inscrits</div></div>
        <div class="stat-card"><div class="stat-icon">🏨</div><div class="stat-val"><?= $kpi['nb_chambres'] ?></div><div class="stat-lbl">Chambres</div></div>
    </div>

    <!-- Graphique revenus mensuels (HTML/CSS pur) -->
    <?php if(!empty($revenus_mois)): ?>
    <div class="card" style="margin-bottom:1.8rem">
        <div class="card-head"><h3>📈 Revenus par mois</h3></div>
        <div class="card-body">
            <?php
            $max_rev = max(array_column($revenus_mois,'revenus')) ?: 1;
            $rev_reversed = array_reverse($revenus_mois);
            ?>
            <div style="display:flex;align-items:flex-end;gap:.6rem;height:180px;padding:.5rem 0;overflow-x:auto">
                <?php foreach($rev_reversed as $m): ?>
                <?php $h = max(4, round(($m['revenus']/$max_rev)*160)); ?>
                <div style="display:flex;flex-direction:column;align-items:center;gap:.4rem;flex-shrink:0;min-width:50px">
                    <div style="font-size:.65rem;color:var(--textl)"><?= number_format($m['revenus']/1000,0) ?>k</div>
                    <div style="width:40px;height:<?= $h ?>px;background:linear-gradient(to top,var(--gold-d),var(--gold));position:relative" title="<?= number_format($m['revenus'],0,',',' ') ?> FCFA — <?= $m['nb_reservations'] ?> rés."></div>
                    <div style="font-size:.68rem;color:var(--textl);white-space:nowrap"><?= $mois_labels[$m['mois']] ?> <?= $m['annee'] ?></div>
                    <div style="font-size:.65rem;color:var(--gold-d)"><?= $m['nb_reservations'] ?> rés.</div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1.8rem" class="stats-2col">
        <!-- Performance par chambre -->
        <div class="card">
            <div class="card-head"><h3>🏨 Performance par chambre</h3></div>
            <div class="card-body">
                <table>
                    <thead><tr><th>N°</th><th>Nom</th><th>Cat.</th><th>Réservations</th><th>Revenus</th></tr></thead>
                    <tbody>
                    <?php foreach($taux_occ as $c): ?>
                    <tr>
                        <td><?= clean($c['numero']) ?></td>
                        <td style="max-width:120px;overflow:hidden;white-space:nowrap;text-overflow:ellipsis"><?= clean($c['nom']) ?></td>
                        <td><?= clean($c['cat_nom']) ?></td>
                        <td>
                            <div style="display:flex;align-items:center;gap:.5rem">
                                <div style="width:<?= min(60,max(4,$c['nb_res']*8)) ?>px;height:6px;background:var(--gold);border-radius:3px"></div>
                                <?= $c['nb_res'] ?>
                            </div>
                        </td>
                        <td style="color:var(--gold-d);font-weight:500"><?= number_format($c['revenus'],0,',',' ') ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Top clients -->
        <div class="card">
            <div class="card-head"><h3>⭐ Top 10 Clients</h3></div>
            <div class="card-body">
                <table>
                    <thead><tr><th>#</th><th>Client</th><th>Séjours</th><th>Total dépensé</th></tr></thead>
                    <tbody>
                    <?php foreach($top_clients as $i=>$cl): ?>
                    <tr>
                        <td><strong style="color:var(--gold)"><?= $i+1 ?></strong></td>
                        <td><?= clean($cl['prenom'].' '.$cl['nom']) ?><br><small style="color:var(--textl)"><?= clean($cl['email']) ?></small></td>
                        <td><?= $cl['nb_res'] ?></td>
                        <td><strong><?= number_format($cl['total'],0,',',' ') ?> FCFA</strong></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<style>@media(max-width:768px){.stats-2col{grid-template-columns:1fr!important}}</style>
    <?php
}
