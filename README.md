# 🏨 Hôtel Le Grand Luxe — Application PHP

## Fichiers

```
hotel/
├── index.php           → Application complète (toutes les pages)
├── database.sql        → Création de la base de données
├── includes/
│   └── config.php      → Configuration BDD + clé admin secrète
└── README.md
```

---

## ⚙️ Installation (3 étapes)

### 1. Créer la base de données
Ouvrir **phpMyAdmin** et exécuter `database.sql`

### 2. Configurer la connexion
Modifier `includes/config.php` :
```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'hotel_reservation');

// Clé secrète pour créer un compte Admin via l'inscription
define('ADMIN_SECRET_KEY', 'hotel-admin-2024'); // ← changez cette valeur
```

### 3. Créer votre premier compte
Accéder à `index.php?page=register` et :
- Choisir **Client** pour un compte normal
- Choisir **Administrateur** + saisir la clé secrète pour un compte admin

---

## 👤 Aucun compte par défaut
Tous les comptes sont créés librement via la page d'inscription.
Pour créer un compte Admin, il faut saisir la clé définie dans `config.php`.

---

## 💰 Prix en FCFA — 12 chambres incluses
- Standard : 25 000 – 30 000 FCFA/nuit
- Supérieure : 55 000 – 65 000 FCFA/nuit
- Suite : 95 000 – 180 000 FCFA/nuit
- Familiale : 75 000 – 95 000 FCFA/nuit
- Penthouse : 350 000 FCFA/nuit
