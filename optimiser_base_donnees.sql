-- Optimisation des performances pour la table pointages
-- Création des index sur les colonnes fréquemment utilisées pour les filtres et les tris

-- Index pour societe_id et date_pointage (pour les requêtes de période)
CREATE INDEX IF NOT EXISTS idx_pointages_societe_date ON pointages(societe_id, date_pointage);

-- Index pour societe_id et employe_id
CREATE INDEX IF NOT EXISTS idx_pointages_societe_employe ON pointages(societe_id, employe_id);

-- Index pour societe_id et tâche
CREATE INDEX IF NOT EXISTS idx_pointages_societe_tache ON pointages(societe_id, tache);

-- Index pour societe_id et série
CREATE INDEX IF NOT EXISTS idx_pointages_societe_serie ON pointages(societe_id, serie);

-- Index pour societe_id et bloc
CREATE INDEX IF NOT EXISTS idx_pointages_societe_bloc ON pointages(societe_id, bloc);

-- Vérification des index créés
SHOW INDEX FROM pointages;
