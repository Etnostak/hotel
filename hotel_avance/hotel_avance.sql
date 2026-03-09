-- ============================================
-- MODULE HÔTEL AVANCÉ : Facturation + Stats + Clients
-- À ajouter à la base hotel_reservation
-- ============================================

-- Factures
CREATE TABLE IF NOT EXISTS factures (
    id INT AUTO_INCREMENT PRIMARY KEY,
    numero VARCHAR(20) NOT NULL UNIQUE,
    reservation_id INT NOT NULL,
    utilisateur_id INT NOT NULL,
    montant_ht DECIMAL(14,0) NOT NULL,
    tva_taux DECIMAL(5,2) DEFAULT 18.00,
    montant_tva DECIMAL(14,0) NOT NULL,
    montant_ttc DECIMAL(14,0) NOT NULL,
    statut ENUM('emise','payee','annulee') DEFAULT 'emise',
    mode_paiement ENUM('especes','carte','virement','mobile_money') DEFAULT 'especes',
    date_emission DATETIME DEFAULT CURRENT_TIMESTAMP,
    date_paiement DATETIME DEFAULT NULL,
    notes TEXT,
    FOREIGN KEY (reservation_id) REFERENCES reservations(id),
    FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id)
) ENGINE=InnoDB;

-- Lignes de facture (pour extras)
CREATE TABLE IF NOT EXISTS facture_lignes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    facture_id INT NOT NULL,
    description VARCHAR(200) NOT NULL,
    quantite INT DEFAULT 1,
    prix_unitaire DECIMAL(12,0) NOT NULL,
    FOREIGN KEY (facture_id) REFERENCES factures(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Notes sur clients (CRM)
CREATE TABLE IF NOT EXISTS client_notes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    client_id INT NOT NULL,
    auteur_id INT NOT NULL,
    note TEXT NOT NULL,
    type ENUM('general','preference','incident','felicitation') DEFAULT 'general',
    date_creation DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES utilisateurs(id),
    FOREIGN KEY (auteur_id) REFERENCES utilisateurs(id)
) ENGINE=InnoDB;

-- Extras / Consommations sur réservation
CREATE TABLE IF NOT EXISTS reservation_extras (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT NOT NULL,
    description VARCHAR(150) NOT NULL,
    montant DECIMAL(12,0) NOT NULL,
    date_ajout DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reservation_id) REFERENCES reservations(id)
) ENGINE=InnoDB;

-- Vue analyse mensuelle revenus
CREATE OR REPLACE VIEW vue_revenus_mensuels AS
SELECT
    YEAR(date_reservation) AS annee,
    MONTH(date_reservation) AS mois,
    COUNT(*) AS nb_reservations,
    SUM(CASE WHEN statut IN ('confirmee','terminee') THEN prix_total ELSE 0 END) AS revenus,
    SUM(CASE WHEN statut='annulee' THEN 1 ELSE 0 END) AS nb_annulations
FROM reservations
GROUP BY YEAR(date_reservation), MONTH(date_reservation)
ORDER BY annee DESC, mois DESC;
