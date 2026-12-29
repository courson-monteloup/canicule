<?php
/**
 * Gabarit : copier en import_config.php (ignoré par git) et remplacer la valeur.
 * Générer un token : openssl rand -hex 32
 * Un token de moins de 32 caractères laisse l'import désactivé.
 */
define('IMPORT_TOKEN', 'A_REMPLIR');
