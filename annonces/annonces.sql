-- ============================================
-- MODULE PETITES ANNONCES
-- À ajouter à la base hotel_reservation
-- ============================================

CREATE TABLE IF NOT EXISTS annonces_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(100) NOT NULL,
    slug VARCHAR(120) NOT NULL UNIQUE,
    icone VARCHAR(10) DEFAULT '📋'
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS annonces (
    id INT AUTO_INCREMENT PRIMARY KEY,
    utilisateur_id INT NOT NULL,
    categorie_id INT,
    titre VARCHAR(200) NOT NULL,
    description TEXT NOT NULL,
    prix DECIMAL(12,0),
    type_prix ENUM('fixe','negociable','gratuit','a_discuter') DEFAULT 'fixe',
    localisation VARCHAR(200),
    image_url VARCHAR(500),
    image2_url VARCHAR(500),
    image3_url VARCHAR(500),
    statut ENUM('active','suspendue','vendue','expiree') DEFAULT 'active',
    vues INT DEFAULT 0,
    date_publication DATETIME DEFAULT CURRENT_TIMESTAMP,
    date_expiration DATE DEFAULT NULL,
    FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id),
    FOREIGN KEY (categorie_id) REFERENCES annonces_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS annonces_contacts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    annonce_id INT NOT NULL,
    expediteur_id INT,
    nom_expediteur VARCHAR(100),
    email_expediteur VARCHAR(150),
    message TEXT NOT NULL,
    date_envoi DATETIME DEFAULT CURRENT_TIMESTAMP,
    lu TINYINT(1) DEFAULT 0,
    FOREIGN KEY (annonce_id) REFERENCES annonces(id) ON DELETE CASCADE,
    FOREIGN KEY (expediteur_id) REFERENCES utilisateurs(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Données de démo
INSERT INTO annonces_categories (nom, slug, icone) VALUES
('Immobilier', 'immobilier', '🏠'),
('Véhicules', 'vehicules', '🚗'),
('Électronique', 'electronique', '📱'),
('Mode & Beauté', 'mode-beaute', '👗'),
('Mobilier & Déco', 'mobilier', '🛋️'),
('Emploi & Services', 'emploi', '💼'),
('Loisirs & Sport', 'loisirs', '⚽'),
('Divers', 'divers', '📦');
