<?php
/**
 * Méthode d'envoi Facteur « mailtrap » : envoie par l'API HTTP Mailtrap Email Sending
 * (POST https://send.api.mailtrap.io/api/send, Authorization: Bearer <jeton>, corps JSON).
 * Documentation : https://docs.mailtrap.io/api-docs/email-sending/transactional/send-transactional-email.md
 *
 * Le message est préparé par Facteur comme pour les autres méthodes (destinataires, copies automatiques,
 * forcer_from, images intégrées, pièces jointes) ; seul l'envoi change.
 * Réponses : 200 {"success":true,"message_ids":[…]} ; sinon {"success":false,"errors":[…]} (400, 401, 403, 429, 500).
 */
namespace SPIP\Facteur;

use PHPMailer\PHPMailer\Exception;

if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

include_spip('inc/Facteur/FacteurMail');

class FacteurMailtrap extends FacteurMail {

	protected static $logName = 'nnmailtrap';

	/** En-têtes que l'API refuse ou gère elle-même : non transmis. */
	private const ENTETES_RESERVES = [
		'from', 'to', 'cc', 'bcc', 'reply-to', 'subject', 'date', 'message-id', 'sender', 'return-path',
		'mime-version', 'content-type', 'content-transfer-encoding', 'errors-to',
	];

	public function configure() {
		return nnmailtrap_jeton() !== '';
	}

	public function Send() {
		$this->forceFromIfNeeded(); // copies automatiques et forcer_from, comme FacteurMail
		try {
			$res = $this->envoyerParApi();
		} catch (\Exception $e) {
			$this->setError($e->getMessage());
			$this->log('Send() : ' . $e->getMessage(), _LOG_ERREUR);
			if ($this->exceptions) {
				throw new Exception($e->getMessage(), 0, $e);
			}
			$res = false;
		}
		return $this->sendAlertIfNeeded($res);
	}

	/** Construit le corps JSON de l'API à partir du message préparé par PHPMailer. */
	public function corpsApi(): array {
		$adresse = fn(array $a) => array_filter(['email' => $a[0], 'name' => $a[1] ?? ''], 'strlen');

		$corps = [
			'from' => array_filter(['email' => $this->From, 'name' => $this->FromName], 'strlen'),
			'subject' => (string) $this->Subject,
			'category' => nnmailtrap_categorie(),
		];
		foreach (['to' => $this->getToAddresses(), 'cc' => $this->getCcAddresses(), 'bcc' => $this->getBccAddresses()] as $cle => $liste) {
			if ($liste) {
				$corps[$cle] = array_values(array_map($adresse, $liste));
			}
		}
		// l'API n'accepte qu'une adresse de réponse
		if ($reponse = $this->getReplyToAddresses()) {
			$corps['reply_to'] = $adresse(reset($reponse));
		}

		if ($this->ContentType === static::CONTENT_TYPE_TEXT_HTML) {
			$corps['html'] = (string) $this->Body;
			if (trim((string) $this->AltBody) !== '') {
				$corps['text'] = (string) $this->AltBody;
			}
		} else {
			$corps['text'] = (string) $this->Body;
		}

		// pièces jointes et images intégrées : [0] chemin ou contenu, [2] nom, [4] type, [5] contenu en mémoire, [6] disposition, [7] cid
		$pj = [];
		foreach ($this->getAttachments() as $a) {
			$contenu = $a[5] ? $a[0] : @file_get_contents($a[0]);
			if ($contenu === false) {
				throw new \RuntimeException('pièce jointe illisible : ' . basename((string) $a[0]));
			}
			$p = [
				'content' => base64_encode($contenu),
				'filename' => (string) ($a[2] ?: basename((string) $a[0])),
				'disposition' => $a[6] === 'inline' ? 'inline' : 'attachment',
			];
			if (!empty($a[4])) {
				$p['type'] = (string) $a[4];
			}
			if ($p['disposition'] === 'inline' && !empty($a[7])) {
				$p['content_id'] = (string) $a[7];
			}
			$pj[] = $p;
		}
		if ($pj) {
			$corps['attachments'] = $pj;
		}

		$entetes = [];
		foreach ($this->getCustomHeaders() as [$nom, $valeur]) {
			if (!in_array(strtolower(trim($nom)), self::ENTETES_RESERVES, true)) {
				$entetes[trim($nom)] = trim((string) $valeur);
			}
		}
		if ($entetes) {
			$corps['headers'] = $entetes;
		}
		return $corps;
	}

	private function envoyerParApi(): bool {
		$jeton = nnmailtrap_jeton();
		if ($jeton === '') {
			throw new \RuntimeException('aucun jeton (variable d\'environnement MAILTRAP_API_TOKEN)');
		}
		if (!$this->getToAddresses() && !$this->getCcAddresses() && !$this->getBccAddresses()) {
			throw new \RuntimeException('aucun destinataire');
		}
		if (!function_exists('curl_init')) {
			throw new \RuntimeException('extension PHP curl absente');
		}

		$json = json_encode($this->corpsApi(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
		$ch = curl_init(nnmailtrap_url());
		curl_setopt_array($ch, [
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => $json,
			CURLOPT_HTTPHEADER => [
				'Authorization: Bearer ' . $jeton,
				'Content-Type: application/json',
				'Accept: application/json',
			],
			CURLOPT_USERAGENT => 'NotreNation-SPIP-Facteur/1.0', // l'API bloque les requêtes sans User-Agent
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT => 30,
			CURLOPT_FOLLOWLOCATION => false,
		]);
		$reponse = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		$erreur_reseau = curl_error($ch);
		curl_close($ch);

		if ($reponse === false) {
			throw new \RuntimeException("réseau : $erreur_reseau");
		}
		$r = json_decode((string) $reponse, true);
		if ($code === 200 && !empty($r['success'])) {
			$ids = implode(',', (array) ($r['message_ids'] ?? []));
			$this->log("envoyé ($ids) : " . count($this->getToAddresses()) . ' destinataire(s), « ' . $this->Subject . ' »', _LOG_INFO);
			return true;
		}
		$detail = is_array($r['errors'] ?? null) ? implode(' ; ', array_map('strval', $r['errors'])) : mb_substr((string) $reponse, 0, 300);
		$aide = [401 => 'jeton refusé', 403 => 'domaine d\'envoi non vérifié ou droits insuffisants', 429 => 'limite d\'envoi atteinte'][$code] ?? '';
		throw new \RuntimeException("HTTP $code" . ($aide ? " ($aide)" : '') . " : $detail");
	}
}
