# nn_mailtrap : envoyer les e-mails du site par Mailtrap

Ajoute à Facteur une méthode d'envoi « Mailtrap (API) » : l'API HTTP Mailtrap Email Sending
(`POST https://send.api.mailtrap.io/api/send`, `Authorization: Bearer <jeton>`). Tous les e-mails
de SPIP qui passent par Facteur (formulaire de contact Formidable, abonnements, mots de passe oubliés…) partent alors par Mailtrap.
Facteur n'est pas modifié : le plugin utilise son pipeline `facteur_lister_methodes_mailer`.

## Mise en route

Prérequis : SPIP 4.2 à 4.4, plugin [Facteur](https://plugins.spip.net/facteur.html) 5 ou plus, extension PHP `curl`.

0. Copier le dossier dans `plugins/nn_mailtrap/` et activer « Mailtrap pour Facteur ».
1. Dans Mailtrap : **Sending Domains**, ajouter et vérifier le domaine du site (enregistrements DNS chez votre hébergeur).
   Sans domaine vérifié, l'API répond 403.
2. Créer un jeton d'API (Settings > API Tokens, droit d'envoi sur ce domaine).
3. Donner le jeton au site, **jamais dans une conversation, un ticket ou un dépôt** :
   - de préférence : variable d'environnement `MAILTRAP_API_TOKEN` du serveur (avec Docker : une ligne
     `MAILTRAP_API_TOKEN=…` dans le `.env` passé au conteneur web, jamais versionné) ;
   - sinon : `define('NN_MAILTRAP_API_TOKEN', '…');` dans `config/mes_options.php` ou un fichier qu'il inclut
     (par exemple `config/api.php`, en 600, fermé au web, hors git) ;
   - ou, avec le plugin [`nn_cles`](../nn_cles), dans *Configuration › Clés et services*.
4. Espace privé > Configuration > Facteur :
   - « Adresse d'envoi » : personnaliser avec une adresse du domaine vérifié (ex. `no-reply@exemple.com`)
     et cocher « Forcer cette adresse d'envoi quand le From n'est pas sur le même domaine » ;
   - « Méthode d'envoi » : **Utiliser Mailtrap (API)** (refusé tant qu'aucun jeton n'est trouvé) ;
   - « Tester la configuration » : envoyer un e-mail de test.
5. Vérifier l'envoi dans les journaux Mailtrap : https://mailtrap.io/sending/email_logs

## Réglages facultatifs (constantes PHP)

| Constante | Défaut | Rôle |
|---|---|---|
| `NN_MAILTRAP_API_URL` | `https://send.api.mailtrap.io/api/send` | Bac à sable : `https://sandbox.api.mailtrap.io/api/send/<numéro>` (pas de domaine à vérifier). Seules les adresses https en `mailtrap.io` sont acceptées. |
| `NN_MAILTRAP_CATEGORIE` | nom court du site (`exemple` pour `https://www.exemple.com`), sinon `spip` | Catégorie visible dans les journaux Mailtrap. |

## Comportement

- Envoyés : expéditeur, destinataires, copies, copies cachées, une adresse de réponse (l'API n'en prend qu'une),
  HTML et texte, pièces jointes et images intégrées, en-têtes non réservés (`X-Priority`, `Importance`…).
- Non transmis : `Errors-To` / adresse de retour des erreurs (gérée par Mailtrap).
- Échec (jeton refusé 401, domaine non vérifié 403, limite 429, réseau) : `Send()` renvoie faux, l'erreur est
  dans `tmp/log/nnmailtrap.log`, et Facteur réessaie ou alerte comme pour les autres méthodes.
- Le jeton n'est jamais enregistré en base ni affiché ; il n'est envoyé qu'à un hôte `mailtrap.io` en https.

## Tests

Définir `_NNMAILTRAP_URL_TEST` (adresse d'un faux serveur local) autorise cette seule adresse hors `mailtrap.io`. À n'utiliser qu'en test.

## Licence

GNU GPL v3 (voir `LICENSE`). Développé pour le journal en ligne Notre Nation.
