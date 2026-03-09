-- ============================================
-- MODULE PRISE DE RENDEZ-VOUS (SPA / SERVICES)
-- À ajouter à la base hotel_reservation
-- ============================================

CREATE TABLE IF NOT EXISTS rdv_services (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(150) NOT NULL,
    description TEXT,
    duree_minutes INT NOT NULL DEFAULT 60,
    prix DECIMAL(12,0) NOT NULL,
    categorie VARCHAR(80),
    image_url VARCHAR(500),
    actif TINYINT(1) DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rdv_praticiens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    prenom VARCHAR(80) NOT NULL,
    nom VARCHAR(80) NOT NULL,
    specialite VARCHAR(150),
    bio TEXT,
    photo_url VARCHAR(500),
    actif TINYINT(1) DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rdv_horaires (
    id INT AUTO_INCREMENT PRIMARY KEY,
    praticien_id INT NOT NULL,
    jour_semaine TINYINT NOT NULL COMMENT '1=Lun ... 7=Dim',
    heure_debut TIME NOT NULL,
    heure_fin TIME NOT NULL,
    FOREIGN KEY (praticien_id) REFERENCES rdv_praticiens(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rdv_rendez_vous (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(20) NOT NULL UNIQUE,
    utilisateur_id INT NOT NULL,
    service_id INT NOT NULL,
    praticien_id INT,
    date_rdv DATE NOT NULL,
    heure_debut TIME NOT NULL,
    heure_fin TIME NOT NULL,
    statut ENUM('en_attente','confirme','annule','termine') DEFAULT 'en_attente',
    note TEXT,
    date_reservation DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id),
    FOREIGN KEY (service_id) REFERENCES rdv_services(id),
    FOREIGN KEY (praticien_id) REFERENCES rdv_praticiens(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Données de démo
INSERT INTO rdv_services (nom, description, duree_minutes, prix, categorie, image_url) VALUES
('Massage Relaxant', 'Massage corps entier aux huiles essentielles pour une détente profonde.', 60, 35000, 'Massages', 'https://images.unsplash.com/photo-1544161515-4ab6ce6db874?w=600&q=80'),
('Massage Hot Stone', 'Massage aux pierres chaudes volcanique, libère les tensions musculaires.', 90, 55000, 'Massages', 'https://images.unsplash.com/photo-1600334129128-685c5582fd35?w=600&q=80'),
('Soin Visage Signature', 'Soin visage personnalisé avec produits haut de gamme.', 75, 45000, 'Soins visage', 'https://images.unsplash.com/photo-1570172619644-dfd03ed5d881?w=600&q=80'),
('Manucure & Pédicure', 'Soin complet des mains et des pieds avec vernis gel.', 90, 28000, 'Beauté', 'https://images.unsplash.com/photo-1604654894610-df63bc536371?w=600&q=80'),
('Hammam & Gommage', 'Séance hammam traditionnelle suivie d\'un gommage revitalisant.', 60, 32000, 'Spa', 'https://images.unsplash.com/photo-1540555700478-4be289fbecef?w=600&q=80'),
('Yoga Matinal', 'Séance de yoga personnalisée en terrasse, face au paysage.', 60, 20000, 'Bien-être', 'https://images.unsplash.com/photo-1506126613408-eca07ce68773?w=600&q=80');

INSERT INTO rdv_praticiens (prenom, nom, specialite, bio) VALUES
('Aminata', 'Coulibaly', 'Masseuse & Thérapeute', 'Spécialiste en massage relaxant et thérapies holistiques, 8 ans d\'expérience.'),
('Jean-Marc', 'Dupont', 'Kiné & Spa Therapist', 'Expert en récupération musculaire et soins du corps deep tissue.'),
('Fatou', 'Diallo', 'Esthéticienne', 'Spécialiste en soins visage et techniques de beauté asiatiques.');

INSERT INTO rdv_horaires (praticien_id, jour_semaine, heure_debut, heure_fin) VALUES
(1,1,'09:00','18:00'),(1,2,'09:00','18:00'),(1,3,'09:00','18:00'),(1,4,'09:00','18:00'),(1,5,'09:00','17:00'),
(2,1,'10:00','19:00'),(2,2,'10:00','19:00'),(2,3,'10:00','19:00'),(2,5,'10:00','19:00'),(2,6,'10:00','16:00'),
(3,1,'09:00','17:00'),(3,2,'09:00','17:00'),(3,3,'09:00','17:00'),(3,4,'09:00','17:00'),(3,6,'10:00','16:00');
