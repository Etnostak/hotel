-- ============================================
-- BASE DE DONNÉES : HOTEL RESERVATION SYSTEM
-- ============================================
CREATE DATABASE IF NOT EXISTS hotel_reservation
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE hotel_reservation;

-- TABLE : utilisateurs
CREATE TABLE IF NOT EXISTS utilisateurs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(100) NOT NULL,
    prenom VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    mot_de_passe VARCHAR(255) NOT NULL,
    telephone VARCHAR(20),
    role ENUM('admin', 'user') DEFAULT 'user',
    date_inscription DATETIME DEFAULT CURRENT_TIMESTAMP,
    actif TINYINT(1) DEFAULT 1
) ENGINE=InnoDB;

-- TABLE : categories_chambres
CREATE TABLE IF NOT EXISTS categories_chambres (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(100) NOT NULL,
    description TEXT,
    icone VARCHAR(50)
) ENGINE=InnoDB;

-- TABLE : chambres
CREATE TABLE IF NOT EXISTS chambres (
    id INT AUTO_INCREMENT PRIMARY KEY,
    numero VARCHAR(10) NOT NULL UNIQUE,
    categorie_id INT NOT NULL,
    nom VARCHAR(150) NOT NULL,
    description TEXT,
    prix_nuit DECIMAL(12,0) NOT NULL,
    capacite INT NOT NULL DEFAULT 2,
    superficie INT,
    etage INT DEFAULT 1,
    disponible TINYINT(1) DEFAULT 1,
    equipements TEXT,
    date_creation DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (categorie_id) REFERENCES categories_chambres(id)
) ENGINE=InnoDB;

-- TABLE : reservations
CREATE TABLE IF NOT EXISTS reservations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(20) NOT NULL UNIQUE,
    utilisateur_id INT NOT NULL,
    chambre_id INT NOT NULL,
    date_arrivee DATE NOT NULL,
    date_depart DATE NOT NULL,
    nb_personnes INT NOT NULL DEFAULT 1,
    prix_total DECIMAL(14,0) NOT NULL,
    statut ENUM('en_attente','confirmee','annulee','terminee') DEFAULT 'en_attente',
    message TEXT,
    date_reservation DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id),
    FOREIGN KEY (chambre_id) REFERENCES chambres(id)
) ENGINE=InnoDB;

-- ============================================
-- AUCUN COMPTE PAR DÉFAUT
-- Les comptes sont créés via la page d'inscription (index.php?page=register)
-- Pour créer un compte Admin, choisir "Administrateur" et saisir la clé admin
-- La clé admin est définie dans includes/config.php : ADMIN_SECRET_KEY
-- ============================================

-- Catégories
INSERT INTO categories_chambres (nom, description, icone) VALUES
('Standard', 'Chambre confortable avec équipements essentiels', '🛏️'),
('Supérieure', 'Chambre spacieuse avec équipements premium', '⭐'),
('Suite', 'Suite luxueuse avec salon séparé', '👑'),
('Familiale', 'Grande chambre pour les familles', '👨‍👩‍👧‍👦'),
('Penthouse', 'Suite panoramique au dernier étage', '🏙️');

-- Chambres en FCFA
INSERT INTO chambres (numero, categorie_id, nom, description, prix_nuit, capacite, superficie, etage, equipements) VALUES
('101', 1, 'Chambre Standard Jardin', 'Chambre cosy avec vue sur le jardin intérieur. Idéale pour les séjours courts.', 25000, 2, 22, 1, 'WiFi gratuit,TV 40",Climatisation,Salle de bain privée,Coffre-fort'),
('102', 1, 'Chambre Standard Confort', 'Chambre standard rénovée avec literie de qualité et décoration moderne.', 30000, 2, 24, 1, 'WiFi gratuit,TV 40",Climatisation,Salle de bain privée,Mini-bar'),
('103', 1, 'Chambre Standard Classique', 'Chambre standard élégante avec tout le confort essentiel.', 28000, 2, 20, 1, 'WiFi gratuit,TV,Climatisation,Douche'),
('201', 2, 'Chambre Supérieure Vue Piscine', 'Superbe chambre avec vue sur la piscine. Profitez du cadre tropical depuis votre balcon.', 55000, 2, 32, 2, 'WiFi gratuit,TV 50",Climatisation,Balcon,Baignoire,Mini-bar,Peignoirs'),
('202', 2, 'Chambre Supérieure Deluxe', 'Chambre supérieure avec lit king-size et espace de travail aménagé.', 65000, 2, 35, 2, 'WiFi gratuit,TV 55",Climatisation,Bureau,Baignoire,Douche séparée,Mini-bar'),
('203', 2, 'Chambre Supérieure Panoramique', 'Vue imprenable sur la ville depuis cette chambre lumineuse au 2e étage.', 60000, 2, 30, 2, 'WiFi gratuit,TV 50",Climatisation,Balcon,Mini-bar,Coffre-fort'),
('301', 3, 'Suite Junior', 'Suite élégante avec salon attenant, parfaite pour un séjour d\'affaires ou romantique.', 95000, 2, 55, 3, 'WiFi gratuit,TV 65",Climatisation,Salon séparé,Baignoire balnéo,Mini-bar complet,Peignoirs,Pantoufles'),
('302', 3, 'Suite Prestige', 'Notre suite la plus populaire avec jacuzzi privatif et service en chambre 24h/24.', 130000, 3, 75, 3, 'WiFi gratuit,TV 75",Climatisation,Jacuzzi privatif,Salon,Mini-bar premium,Service en chambre,Conciergerie'),
('303', 3, 'Suite Royale', 'Suite royale avec décoration haut de gamme, salle à manger privée et terrasse.', 180000, 4, 95, 3, 'WiFi fibré,2x TV,Climatisation,Terrasse privée,Salle à manger,Jacuzzi,Butler sur demande'),
('401', 4, 'Chambre Familiale Standard', 'Spacieuse chambre familiale avec deux zones de couchage distinctes.', 75000, 4, 48, 4, 'WiFi gratuit,2x TV,Climatisation,2 salles de bain,Lits superposés,Mini-cuisine'),
('402', 4, 'Chambre Familiale Deluxe', 'Grande suite familiale avec espace jeux pour enfants et cuisine équipée.', 95000, 5, 60, 4, 'WiFi gratuit,2x TV,Climatisation,2 salles de bain,Coin jeux,Cuisine équipée,Baignoire'),
('501', 5, 'Penthouse Royal', 'L\'expérience ultime ! Terrasse panoramique à 360°, piscine privée et butler personnel.', 350000, 4, 150, 5, 'WiFi fibré,Home cinéma,Climatisation multi-zones,Piscine privée,Terrasse 360°,Butler personnel,Cuisine équipée,Bar privé,Jacuzzi');

-- VUE
CREATE OR REPLACE VIEW vue_reservations AS
SELECT
    r.id, r.reference, r.date_arrivee, r.date_depart,
    DATEDIFF(r.date_depart, r.date_arrivee) AS nb_nuits,
    r.nb_personnes, r.prix_total, r.statut, r.message, r.date_reservation,
    u.id AS utilisateur_id, u.nom AS client_nom, u.prenom AS client_prenom,
    u.email AS client_email, u.telephone AS client_telephone,
    c.id AS chambre_id, c.numero AS chambre_numero, c.nom AS chambre_nom, c.prix_nuit,
    cat.nom AS categorie_nom
FROM reservations r
JOIN utilisateurs u ON r.utilisateur_id = u.id
JOIN chambres c ON r.chambre_id = c.id
JOIN categories_chambres cat ON c.categorie_id = cat.id;
