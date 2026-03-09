-- ============================================
-- MODULE E-COMMERCE / BOUTIQUE
-- À ajouter à la base hotel_reservation
-- ============================================

CREATE TABLE IF NOT EXISTS shop_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(100) NOT NULL,
    slug VARCHAR(120) NOT NULL UNIQUE,
    description TEXT,
    icone VARCHAR(10) DEFAULT '🛍️'
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS shop_produits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    categorie_id INT,
    nom VARCHAR(200) NOT NULL,
    slug VARCHAR(250) NOT NULL UNIQUE,
    description TEXT,
    prix DECIMAL(12,0) NOT NULL,
    prix_promo DECIMAL(12,0) DEFAULT NULL,
    stock INT DEFAULT 0,
    image_url VARCHAR(500),
    actif TINYINT(1) DEFAULT 1,
    vedette TINYINT(1) DEFAULT 0,
    date_creation DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (categorie_id) REFERENCES shop_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS shop_commandes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(25) NOT NULL UNIQUE,
    utilisateur_id INT NOT NULL,
    montant_total DECIMAL(14,0) NOT NULL,
    statut ENUM('en_attente','payee','expediee','livree','annulee') DEFAULT 'en_attente',
    adresse_livraison TEXT,
    note TEXT,
    date_commande DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS shop_commande_lignes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    commande_id INT NOT NULL,
    produit_id INT NOT NULL,
    nom_produit VARCHAR(200) NOT NULL,
    prix_unitaire DECIMAL(12,0) NOT NULL,
    quantite INT NOT NULL DEFAULT 1,
    FOREIGN KEY (commande_id) REFERENCES shop_commandes(id) ON DELETE CASCADE,
    FOREIGN KEY (produit_id) REFERENCES shop_produits(id)
) ENGINE=InnoDB;

-- Données de démo
INSERT INTO shop_categories (nom, slug, description, icone) VALUES
('Soins & Beauté', 'soins-beaute', 'Produits de soins haut de gamme', '✨'),
('Gastronomie', 'gastronomie', 'Produits fins et gourmet', '🍾'),
('Décoration', 'decoration', 'Art de vivre et décoration', '🏺'),
('Vêtements & Accessoires', 'vetements', 'Mode et accessoires de luxe', '👗');

INSERT INTO shop_produits (categorie_id, nom, slug, description, prix, stock, image_url, vedette) VALUES
(1, 'Set Spa Luxe Grand Luxe', 'set-spa-luxe', 'Coffret de produits de soin exclusifs : huile de massage, masque visage, sel de bain.', 45000, 25, 'https://images.unsplash.com/photo-1608248597279-f99d160bfcbc?w=600&q=80', 1),
(1, 'Parfum Signature Hôtel', 'parfum-signature', 'Notre parfum exclusif, la fragrance emblématique du Grand Luxe.', 65000, 15, 'https://images.unsplash.com/photo-1541643600914-78b084683702?w=600&q=80', 1),
(2, 'Coffret Chocolats Belges', 'chocolats-belges', 'Assortiment de 24 chocolats artisanaux sélectionnés par notre chef pâtissier.', 18000, 40, 'https://images.unsplash.com/photo-1481391319762-47dff72954d9?w=600&q=80', 0),
(2, 'Champagne Prestige', 'champagne-prestige', 'Bouteille de champagne Grand Cru, sélection exclusive de notre sommelier.', 95000, 10, 'https://images.unsplash.com/photo-1547595628-c61a32f82dd9?w=600&q=80', 1),
(3, 'Bougie Parfumée Artisanale', 'bougie-parfumee', 'Bougie en cire de soja, parfum fleur d\'oranger, 60h de combustion.', 22000, 50, 'https://images.unsplash.com/photo-1602178506590-f0193d85ba96?w=600&q=80', 0),
(4, 'Peignoir Éponge 5 Étoiles', 'peignoir-eponge', 'Peignoir 100% coton égyptien, identique à ceux de nos suites.', 38000, 30, 'https://images.unsplash.com/photo-1585771724684-38269d6639fd?w=600&q=80', 1);
