<?php
/**
 * Mailtrap pour Facteur : réglages.
 *
 * Secret (jamais en base, jamais dans une page) :
 *   MAILTRAP_API_TOKEN : jeton d'API Mailtrap (Sending Domains > Integration > API, ou Settings > API Tokens).
 *   Lu d'abord dans la variable d'environnement, sinon dans la constante NN_MAILTRAP_API_TOKEN de config/api.php.
 *
 * Réglages (config/api.php, facultatifs) :
 *   NN_MAILTRAP_API_URL   adresse d'envoi ; défaut : flux transactionnel https://send.api.mailtrap.io/api/send
 *                         (bac à sable : https://sandbox.api.mailtrap.io/api/send/<numéro de la sandbox>)
 *   NN_MAILTRAP_CATEGORIE catégorie affichée dans les journaux Mailtrap ; défaut : nom court du site tiré de
 *                         adresse_site (« exemple » pour https://www.exemple.com), sinon « spip ».
 *
 * Pour envoyer : espace privé > Configuration > Facteur > « Utiliser Mailtrap (API) ».
 * L'adresse d'envoi doit appartenir à un domaine vérifié dans Mailtrap.
 */
if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

const NNMAILTRAP_URL_DEFAUT = 'https://send.api.mailtrap.io/api/send';

/** Jeton d'API : variable d'environnement, sinon constante de config/api.php ; '' si absent. */
function nnmailtrap_jeton(): string {
	$v = getenv('MAILTRAP_API_TOKEN');
	if (is_string($v) && trim($v) !== '') {
		return trim($v);
	}
	return defined('NN_MAILTRAP_API_TOKEN') ? trim((string) NN_MAILTRAP_API_TOKEN) : '';
}

/** Adresse de l'API : seulement https sur un domaine mailtrap.io (le jeton n'est jamais envoyé ailleurs). */
function nnmailtrap_url(): string {
	$url = defined('NN_MAILTRAP_API_URL') && NN_MAILTRAP_API_URL ? (string) NN_MAILTRAP_API_URL : NNMAILTRAP_URL_DEFAUT;
	$hote = (string) parse_url($url, PHP_URL_HOST);
	$https = parse_url($url, PHP_URL_SCHEME) === 'https';
	if (!$https || !preg_match('/(^|\.)mailtrap\.io$/i', $hote)) {
		// exception : un faux serveur local pour les tests (constante réservée aux scripts de test)
		if (defined('_NNMAILTRAP_URL_TEST') && $url === _NNMAILTRAP_URL_TEST) {
			return $url;
		}
		spip_log("Adresse Mailtrap refusée ($hote) : retour à " . NNMAILTRAP_URL_DEFAUT, 'nnmailtrap' . _LOG_ERREUR);
		return NNMAILTRAP_URL_DEFAUT;
	}
	return $url;
}

/** Pour les gabarits : présence du jeton (jamais sa valeur) et hôte de l'API. */
function nnmailtrap_jeton_present(): bool {
	return nnmailtrap_jeton() !== '';
}

function nnmailtrap_hote(): string {
	return (string) parse_url(nnmailtrap_url(), PHP_URL_HOST);
}

function nnmailtrap_categorie(): string {
	if (defined('NN_MAILTRAP_CATEGORIE') && NN_MAILTRAP_CATEGORIE) {
		$c = (string) NN_MAILTRAP_CATEGORIE;
	} else {
		// nom court du site : www.exemple.com -> exemple
		$hote = preg_replace('/^www\./i', '', (string) parse_url($GLOBALS['meta']['adresse_site'] ?? '', PHP_URL_HOST));
		$c = $hote !== '' ? strtolower(explode('.', $hote)[0]) : 'spip';
	}
	return mb_substr($c, 0, 255);
}

/**
 * Vérification du formulaire de configuration de Facteur quand « Mailtrap » est choisi
 * (appelée par formulaires_configurer_facteur_verifier_dist).
 */
function formulaires_configurer_facteur_verifier_mailtrap(&$erreurs) {
	if (nnmailtrap_jeton() === '') {
		$erreurs['mailer'] = 'Mailtrap : aucun jeton d\'API. Définir la variable d\'environnement MAILTRAP_API_TOKEN '
			. '(ou NN_MAILTRAP_API_TOKEN dans config/api.php), puis réessayer.';
	}
}
