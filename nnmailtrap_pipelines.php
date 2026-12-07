<?php
/**
 * Mailtrap pour Facteur : déclare la méthode d'envoi « mailtrap » (classe inc/Facteur/FacteurMailtrap.php).
 * Aucun mot de passe en base : le jeton vient de MAILTRAP_API_TOKEN (voir nnmailtrap_options.php).
 */
if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

function nnmailtrap_facteur_lister_methodes_mailer($flux) {
	$flux['data']['mailtrap'] = [
		'class' => 'FacteurMailtrap',
		'password' => [],
	];
	return $flux;
}
