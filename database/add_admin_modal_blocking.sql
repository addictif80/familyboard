-- Modale bloquante : empêche toute navigation (réaffichée sur chaque page, sans bouton de
-- fermeture) tant que ses conditions tiennent — distinct des modales classiques, affichées une
-- seule fois par connexion sur le seul tableau de bord et toujours fermables. Voir
-- AdminModal::blockingModalForUser() et templates/partials/admin_modal_blocking.php.
ALTER TABLE admin_modals ADD COLUMN IF NOT EXISTS is_blocking TINYINT(1) NOT NULL DEFAULT 0;

-- Échappatoire volontaire : un bouton de déconnexion additionnel (en plus du bouton
-- personnalisé) peut être affiché dans une modale bloquante, pour éviter qu'une condition mal
-- réglée n'enferme totalement un utilisateur. Activé par défaut côté formulaire admin pour une
-- nouvelle modale bloquante, mais reste décochable par l'admin au cas par cas.
ALTER TABLE admin_modals ADD COLUMN IF NOT EXISTS show_logout_button TINYINT(1) NOT NULL DEFAULT 1;
