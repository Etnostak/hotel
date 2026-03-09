# ============================================================
# GUIDE D'INTÉGRATION — EXTENSIONS HÔTEL LE GRAND LUXE
# ============================================================

## 📁 Structure des fichiers générés

```
hotel_extensions/
├── blog/
│   ├── blog.sql          → Tables SQL du blog
│   └── blog.php          → Module PHP complet
├── ecommerce/
│   ├── shop.sql          → Tables SQL boutique
│   └── shop.php          → Module PHP complet
├── rdv/
│   ├── rdv.sql           → Tables SQL rendez-vous
│   └── rdv.php           → Module PHP complet
├── annonces/
│   ├── annonces.sql      → Tables SQL annonces
│   └── annonces.php      → Module PHP complet
└── hotel_avance/
    ├── hotel_avance.sql  → Tables SQL (factures, CRM, extras)
    └── hotel_avance.php  → Module PHP complet
```

---

## 🚀 ÉTAPE 1 — Importer les bases de données

Dans phpMyAdmin ou MySQL CLI, exécutez dans l'ordre :

```sql
USE hotel_reservation;

-- Blog
SOURCE blog/blog.sql;

-- Boutique e-commerce
SOURCE ecommerce/shop.sql;

-- Rendez-vous
SOURCE rdv/rdv.sql;

-- Petites annonces
SOURCE annonces/annonces.sql;

-- Hôtel avancé (facturation, CRM, stats)
SOURCE hotel_avance/hotel_avance.sql;
```

---

## 🔧 ÉTAPE 2 — Modifier index.php

### 2a. Ajouter les includes en haut de index.php (après require_once 'config.php')

```php
// === EXTENSIONS ===
require_once 'modules/blog.php';
require_once 'modules/shop.php';
require_once 'modules/rdv.php';
require_once 'modules/annonces.php';
require_once 'modules/hotel_avance.php';
```

> Copiez les fichiers .php dans un dossier `modules/` à la racine.

### 2b. Ajouter les nouvelles pages dans $allowed_pages

```php
$allowed_pages = [
    'home', 'chambres', 'login', 'logout', 'register',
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
```

### 2c. Ajouter le routing des actions POST (dans le bloc if POST)

```php
// === EXTENSIONS ===
if (isset($_POST['action'])) {
    $act = clean($_POST['action'] ?? '');

    // Blog
    if (str_starts_with($act, 'blog_'))  blog_handle_post($db);

    // Shop
    if (str_starts_with($act, 'shop_'))  shop_handle_post($db);

    // RDV
    if (str_starts_with($act, 'rdv_'))   rdv_handle_post($db);

    // Annonces
    if (str_starts_with($act, 'ann_'))   ann_handle_post($db);

    // Hôtel avancé
    if (in_array($act, ['generer_facture','marquer_payee','add_extra','add_client_note']))
        hotel_avance_handle_post($db);
}
```

### 2d. Ajouter le rendu des pages (avant le endif final)

```php
// === BLOG ===
elseif ($page === 'blog') {
    blog_handle_post($db);  // actions POST blog
    blog_render($db);
}

// === BOUTIQUE ===
elseif (in_array($page, ['shop','shop_panier','shop_checkout','shop_commandes'])) {
    shop_handle_post($db);
    shop_render($db, $page);
}
elseif ($page === 'shop_admin') {
    shop_handle_post($db);
    shop_render($db, 'shop_admin');
}

// === RENDEZ-VOUS ===
elseif (in_array($page, ['rdv','rdv_booking','rdv_mes_rdv'])) {
    rdv_render($db, $page);
}
elseif ($page === 'rdv_admin') {
    rdv_render($db, 'rdv_admin');
}

// === ANNONCES ===
elseif (in_array($page, ['annonces','annonce_detail','annonce_new','annonce_mes'])) {
    ann_render($db, $page);
}
elseif ($page === 'annonces_admin') {
    ann_render($db, 'annonces_admin');
}

// === HÔTEL AVANCÉ ===
elseif ($page === 'facturation')     { page_facturation($db); }
elseif ($page === 'gestion_clients') { page_gestion_clients($db); }
elseif ($page === 'stats_avancees')  { page_stats_avancees($db); }
```

---

## 🧭 ÉTAPE 3 — Ajouter les liens dans la navigation

Dans le `<nav>` de index.php, ajoutez :

```php
// Nav links client
<a href="index.php?page=blog">Blog</a>
<a href="index.php?page=shop">Boutique</a>
<a href="index.php?page=rdv">Spa & RDV</a>
<a href="index.php?page=annonces">Annonces</a>

// Nav links admin (dans le bloc isAdmin())
<a href="index.php?page=facturation">Facturation</a>
<a href="index.php?page=gestion_clients">Clients CRM</a>
<a href="index.php?page=stats_avancees">Statistiques</a>
```

---

## 📋 RÉSUMÉ DES FONCTIONNALITÉS

### 1. 📝 Blog / Mini-CMS
| Page                              | Description                          |
|-----------------------------------|--------------------------------------|
| index.php?page=blog               | Liste des articles publiés           |
| index.php?page=blog&article=ID    | Détail d'un article + commentaires   |
| index.php?page=blog&tab=admin     | Admin : créer/modifier/supprimer     |
| index.php?page=blog&tab=admin&section=commentaires | Modération des commentaires |

**Fonctionnalités :**
- ✅ Publier / Modifier / Supprimer des articles
- ✅ Catégories et Tags
- ✅ Commentaires (approbation admin)
- ✅ Compteur de vues
- ✅ Articles liés
- ✅ Recherche par titre/résumé

---

### 2. 🛍️ E-commerce
| Page                              | Description                          |
|-----------------------------------|--------------------------------------|
| index.php?page=shop               | Catalogue produits                   |
| index.php?page=shop_panier        | Panier (stocké en session)           |
| index.php?page=shop_checkout      | Finalisation commande                |
| index.php?page=shop_commandes     | Mes commandes (client)               |
| index.php?page=shop_admin         | Admin : produits + commandes         |

**Fonctionnalités :**
- ✅ Catalogue avec catégories, filtres, recherche
- ✅ Panier session (ajout/modif/suppression)
- ✅ Commandes avec référence unique
- ✅ Gestion stock
- ✅ Prix promotionnels
- ✅ Admin : ajouter produits, gérer statuts commandes

---

### 3. 📅 Prise de rendez-vous (Spa)
| Page                              | Description                          |
|-----------------------------------|--------------------------------------|
| index.php?page=rdv                | Liste des soins/services             |
| index.php?page=rdv_booking&service=ID | Formulaire de réservation        |
| index.php?page=rdv_mes_rdv        | Mes rendez-vous (client)             |
| index.php?page=rdv_admin          | Admin : RDV + Services + Praticiens  |

**Fonctionnalités :**
- ✅ Catalogue soins avec catégories
- ✅ Choix date, heure, praticien
- ✅ Vérification disponibilité praticien
- ✅ Calcul automatique heure de fin
- ✅ Annulation client
- ✅ Admin : confirmation, gestion praticiens et services

---

### 4. 📋 Petites Annonces
| Page                              | Description                          |
|-----------------------------------|--------------------------------------|
| index.php?page=annonces           | Liste des annonces avec filtres      |
| index.php?page=annonce_detail&id=X| Détail + contact vendeur             |
| index.php?page=annonce_new        | Déposer une annonce                  |
| index.php?page=annonce_mes        | Mes annonces                         |
| index.php?page=annonces_admin     | Modération admin                     |

**Fonctionnalités :**
- ✅ Catégories, recherche, tri (date/prix/vues)
- ✅ 3 photos URL par annonce
- ✅ Prix : fixe / négociable / gratuit / à discuter
- ✅ Messagerie intégrée acheteur → vendeur
- ✅ Marquer vendu, date d'expiration
- ✅ Admin : suspension/activation, suppression

---

### 5. 🏨 Hôtel Avancé
| Page                              | Description                          |
|-----------------------------------|--------------------------------------|
| index.php?page=facturation        | Génération et suivi des factures     |
| index.php?page=facturation&tab=a_facturer | Réservations à facturer     |
| index.php?page=facturation&tab=extras | Gestion des extras/consommations|
| index.php?page=gestion_clients    | CRM : profils clients + notes        |
| index.php?page=stats_avancees     | Dashboard statistiques complet       |

**Fonctionnalités :**
- ✅ Génération factures (HT + TVA 18% + TTC)
- ✅ Lignes de facture détaillées
- ✅ Modes de paiement (espèces, carte, virement, mobile money)
- ✅ Extras / consommations ajoutés sur séjour
- ✅ CRM : historique complet par client
- ✅ Notes CRM (préférences, incidents, félicitations)
- ✅ Statistiques : graphique revenus mensuels (12 mois)
- ✅ Performance par chambre (taux d'occupation)
- ✅ Top 10 clients par dépense
- ✅ KPIs : taux conversion, durée moyenne séjour

---

## ⚠️ NOTES IMPORTANTES

1. **Tous les modules partagent** la table `utilisateurs` existante (même auth)
2. **Le panier e-commerce** est stocké en `$_SESSION` (côté serveur PHP)
3. **Les images** utilisent des URLs externes (Unsplash) — pour la production, ajoutez l'upload fichiers
4. **TVA factures** : configurée à 18% (modifiable dans `hotel_avance_handle_post`)
5. **Impressions factures** : le lien `?imprimer=ID` est prévu — ajoutez une vue d'impression CSS
6. **Mobile Money** est listé comme mode de paiement mais le traitement réel doit être intégré (CinetPay, Orange Money API, etc.)

---

*Généré pour Hôtel Le Grand Luxe — PHP/MySQL — Compatible avec le projet existant*
