-- ============================================
-- MODULE BLOG / CMS
-- À ajouter à la base hotel_reservation
-- ============================================

-- Catégories d'articles
CREATE TABLE IF NOT EXISTS blog_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(100) NOT NULL,
    slug VARCHAR(120) NOT NULL UNIQUE,
    couleur VARCHAR(20) DEFAULT '#C8A96E'
) ENGINE=InnoDB;

-- Articles
CREATE TABLE IF NOT EXISTS blog_articles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    categorie_id INT,
    auteur_id INT NOT NULL,
    titre VARCHAR(255) NOT NULL,
    slug VARCHAR(280) NOT NULL UNIQUE,
    resume TEXT,
    contenu LONGTEXT NOT NULL,
    image_url VARCHAR(500),
    statut ENUM('brouillon','publie','archive') DEFAULT 'brouillon',
    vues INT DEFAULT 0,
    date_creation DATETIME DEFAULT CURRENT_TIMESTAMP,
    date_publication DATETIME,
    FOREIGN KEY (categorie_id) REFERENCES blog_categories(id) ON DELETE SET NULL,
    FOREIGN KEY (auteur_id) REFERENCES utilisateurs(id)
) ENGINE=InnoDB;

-- Commentaires
CREATE TABLE IF NOT EXISTS blog_commentaires (
    id INT AUTO_INCREMENT PRIMARY KEY,
    article_id INT NOT NULL,
    utilisateur_id INT,
    auteur_nom VARCHAR(100),
    auteur_email VARCHAR(150),
    contenu TEXT NOT NULL,
    statut ENUM('attente','approuve','spam') DEFAULT 'attente',
    date_creation DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (article_id) REFERENCES blog_articles(id) ON DELETE CASCADE,
    FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Tags
CREATE TABLE IF NOT EXISTS blog_tags (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS blog_article_tags (
    article_id INT NOT NULL,
    tag_id INT NOT NULL,
    PRIMARY KEY (article_id, tag_id),
    FOREIGN KEY (article_id) REFERENCES blog_articles(id) ON DELETE CASCADE,
    FOREIGN KEY (tag_id) REFERENCES blog_tags(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Données de démo
INSERT INTO blog_categories (nom, slug, couleur) VALUES
('Actualités', 'actualites', '#C8A96E'),
('Gastronomie', 'gastronomie', '#E67E22'),
('Bien-être', 'bien-etre', '#27AE60'),
('Voyages', 'voyages', '#2980B9');

INSERT INTO blog_tags (nom) VALUES ('Luxe'),('Gastronomie'),('Spa'),('Voyage'),('Événement'),('Offre spéciale');
