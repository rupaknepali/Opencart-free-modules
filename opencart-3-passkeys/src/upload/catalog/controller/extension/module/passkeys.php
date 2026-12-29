<?php
class ControllerExtensionModulePasskeys extends Controller {
	public function injectLoginButton(&$route, &$data, &$output) {
		if (!$this->isCustomerPasskeyEnabled()) {
			return;
		}

		$this->load->language('extension/module/passkeys');

		$view_data = array(
			'auth_options_url'     => str_replace('&amp;', '&', $this->url->link('extension/module/passkeys/authOptions', '', true)),
			'auth_verify_url'      => str_replace('&amp;', '&', $this->url->link('extension/module/passkeys/authVerify', '', true)),
			'redirect_url'         => str_replace('&amp;', '&', $this->url->link('account/account', '', true)),
			'text_sign_in_passkey' => $this->language->get('text_sign_in_passkey'),
			'text_or_passkey'      => $this->language->get('text_or_passkey'),
			'text_not_supported'   => $this->language->get('text_not_supported'),
			'text_authenticating'  => $this->language->get('text_authenticating'),
		);

		$snippet = $this->load->view('extension/module/passkeys_login', $view_data);

		if (preg_match('/<\/form>/i', $output)) {
			$output = (string)preg_replace('/<\/form>/i', $snippet . '</form>', $output, 1);
		} else {
			$output .= $snippet;
		}
	}

	public function injectAccountPanel(&$route, &$data, &$output) {
		if (!$this->isCustomerPasskeyEnabled() || !$this->customer->isLogged()) {
			return;
		}

		$this->load->language('extension/module/passkeys');
		$this->load->model('extension/module/passkeys');

		$credentials = $this->model_extension_module_passkeys->getCredentialsByCustomerId((int)$this->customer->getId());

		$view_data = array(
			'credentials'           => $credentials,
			'register_options_url'  => str_replace('&amp;', '&', $this->url->link('extension/module/passkeys/registerOptions', '', true)),
			'register_verify_url'   => str_replace('&amp;', '&', $this->url->link('extension/module/passkeys/registerVerify', '', true)),
			'delete_url'            => str_replace('&amp;', '&', $this->url->link('extension/module/passkeys/deleteCredential', '', true)),
			'heading_passkeys'      => $this->language->get('heading_passkeys'),
			'text_manage_passkeys'  => $this->language->get('text_manage_passkeys'),
			'text_add_passkey'      => $this->language->get('text_add_passkey'),
			'text_passkey_label'    => $this->language->get('text_passkey_label'),
			'text_default_label'    => $this->language->get('text_default_label'),
			'text_no_passkeys'      => $this->language->get('text_no_passkeys'),
			'text_last_used'        => $this->language->get('text_last_used'),
			'text_never'            => $this->language->get('text_never'),
			'text_added'            => $this->language->get('text_added'),
			'text_remove'           => $this->language->get('text_remove'),
			'text_register_success' => $this->language->get('text_register_success'),
			'text_delete_success'   => $this->language->get('text_delete_success'),
			'text_confirm_delete'   => $this->language->get('text_confirm_delete'),
			'text_not_supported'    => $this->language->get('text_not_supported'),
			'text_registering'      => $this->language->get('text_registering'),
		);

		$snippet = $this->load->view('extension/module/passkeys_account', $view_data);

		if (preg_match('/<\/ul>/i', $output)) {
			$output = (string)preg_replace('/<\/ul>/i', '</ul>' . $snippet, $output, 1);
		} else {
			$output .= $snippet;
		}
	}

	public function registerOptions() {
		$this->load->language('extension/module/passkeys');

		if (!$this->isCustomerPasskeyEnabled()) {
			$this->jsonResponse(array('error' => $this->language->get('error_disabled')));
			return;
		}

		if (!$this->customer->isLogged()) {
			$this->jsonResponse(array('error' => $this->language->get('error_login_required')));
			return;
		}

		$challenge = random_bytes(32);
		$this->session->data['passkeys_reg_challenge'] = $this->base64UrlEncode($challenge);
		$this->session->data['passkeys_reg_time']      = time();

		$this->load->model('extension/module/passkeys');
		$existing = $this->model_extension_module_passkeys->getCredentialsByCustomerId((int)$this->customer->getId());

		$exclude = array();
		foreach ($existing as $cred) {
			$item = array(
				'type' => 'public-key',
				'id'   => $cred['credential_id'],
			);
			if ($cred['transports'] !== '') {
				$item['transports'] = array_values(array_filter(explode(',', $cred['transports'])));
			}
			$exclude[] = $item;
		}

		$rp_name = trim((string)$this->config->get('module_passkeys_rp_name'));
		if ($rp_name === '') {
			$rp_name = 'Webocreation Store';
		}
		$uv = (string)$this->config->get('module_passkeys_user_verification');
		if ($uv === '') {
			$uv = 'preferred';
		}

		$full_name = trim($this->customer->getFirstName() . ' ' . $this->customer->getLastName());
		if ($full_name === '') {
			$full_name = $this->customer->getEmail();
		}

		$options = array(
			'rp' => array(
				'name' => $rp_name,
				'id'   => $this->getRpId(),
			),
			'user' => array(
				'id'          => $this->base64UrlEncode((string)$this->customer->getId()),
				'name'        => $this->customer->getEmail(),
				'displayName' => $full_name,
			),
			'challenge' => $this->session->data['passkeys_reg_challenge'],
			'pubKeyCredParams' => array(
				array('type' => 'public-key', 'alg' => -7),
				array('type' => 'public-key', 'alg' => -257),
			),
			'timeout' => 60000,
			'excludeCredentials' => $exclude,
			'authenticatorSelection' => array(
				'residentKey'        => 'preferred',
				'requireResidentKey' => false,
				'userVerification'   => $uv,
			),
			'attestation' => 'none',
		);

		$this->jsonResponse(array('publicKey' => $options));
	}

	public function registerVerify() {
		$this->load->language('extension/module/passkeys');

		if (!$this->isCustomerPasskeyEnabled()) {
			$this->jsonResponse(array('error' => $this->language->get('error_disabled')));
			return;
		}

		if (!$this->customer->isLogged()) {
			$this->jsonResponse(array('error' => $this->language->get('error_login_required')));
			return;
		}

		$payload = json_decode((string)file_get_contents('php://input'), true);
		if (!is_array($payload) || empty($payload['id']) || empty($payload['response']['clientDataJSON']) || empty($payload['response']['attestationObject'])) {
			$this->jsonResponse(array('error' => $this->language->get('error_invalid_request')));
			return;
		}

		$expected_challenge = isset($this->session->data['passkeys_reg_challenge']) ? (string)$this->session->data['passkeys_reg_challenge'] : '';
		$challenge_time     = isset($this->session->data['passkeys_reg_time']) ? (int)$this->session->data['passkeys_reg_time'] : 0;
		unset($this->session->data['passkeys_reg_challenge'], $this->session->data['passkeys_reg_time']);

		if ($expected_challenge === '' || (time() - $challenge_time) > 300) {
			$this->jsonResponse(array('error' => $this->language->get('error_challenge_expired')));
			return;
		}

		$client_data_raw = $this->base64UrlDecode((string)$payload['response']['clientDataJSON']);
		$client_data     = json_decode($client_data_raw, true);

		if (!is_array($client_data) || (isset($client_data['type']) ? $client_data['type'] : '') !== 'webauthn.create') {
			$this->jsonResponse(array('error' => $this->language->get('error_invalid_request')));
			return;
		}

		if (!hash_equals($expected_challenge, isset($client_data['challenge']) ? (string)$client_data['challenge'] : '')) {
			$this->jsonResponse(array('error' => $this->language->get('error_challenge_expired')));
			return;
		}

		if (!$this->verifyOrigin(isset($client_data['origin']) ? (string)$client_data['origin'] : '')) {
			$this->jsonResponse(array('error' => $this->language->get('error_origin_mismatch')));
			return;
		}

		$attestation_raw = $this->base64UrlDecode((string)$payload['response']['attestationObject']);
		try {
			$offset      = 0;
			$attestation = $this->decodeCbor($attestation_raw, $offset);
		} catch (Exception $e) {
			$this->jsonResponse(array('error' => $this->language->get('error_invalid_request')));
			return;
		}

		if (!is_array($attestation) || empty($attestation['authData'])) {
			$this->jsonResponse(array('error' => $this->language->get('error_invalid_request')));
			return;
		}

		try {
			$parsed = $this->parseAuthData((string)$attestation['authData'], true);
		} catch (RuntimeException $e) {
			$this->jsonResponse(array('error' => $this->language->get($e->getMessage())));
			return;
		}

		try {
			$pem = $this->coseKeyToPem($parsed['coseKey']);
		} catch (RuntimeException $e) {
			$this->jsonResponse(array('error' => $this->language->get('error_unsupported_key')));
			return;
		}

		$cred_id_b64 = $this->base64UrlEncode($parsed['credentialId']);
		$label       = isset($payload['label']) ? trim((string)$payload['label']) : '';
		if ($label === '') {
			$label = $this->language->get('text_default_label');
		}
		$label = utf8_substr($label, 0, 128);

		$transports = '';
		if (!empty($payload['response']['transports']) && is_array($payload['response']['transports'])) {
			$clean_transports = array();
			foreach ($payload['response']['transports'] as $t) {
				$t = preg_replace('/[^a-z0-9\-]/i', '', (string)$t);
				if ($t !== '') {
					$clean_transports[] = $t;
				}
			}
			$transports = implode(',', $clean_transports);
		}

		$this->load->model('extension/module/passkeys');
		$passkey_id = $this->model_extension_module_passkeys->addCredential(array(
			'customer_id'   => (int)$this->customer->getId(),
			'credential_id' => $cred_id_b64,
			'public_key'    => $pem,
			'sign_count'    => $parsed['signCount'],
			'aaguid'        => $parsed['aaguid'],
			'label'         => $label,
			'transports'    => $transports,
		));

		$this->jsonResponse(array(
			'success'    => $this->language->get('text_register_success'),
			'passkey_id' => $passkey_id,
			'label'      => $label,
		));
	}

	public function authOptions() {
		$this->load->language('extension/module/passkeys');

		if (!$this->isCustomerPasskeyEnabled()) {
			$this->jsonResponse(array('error' => $this->language->get('error_disabled')));
			return;
		}

		$payload = json_decode((string)file_get_contents('php://input'), true);
		$email   = (is_array($payload) && isset($payload['email'])) ? trim((string)$payload['email']) : '';

		$challenge = random_bytes(32);
		$this->session->data['passkeys_auth_challenge'] = $this->base64UrlEncode($challenge);
		$this->session->data['passkeys_auth_time']      = time();

		$allow_credentials = array();
		if ($email !== '') {
			$this->load->model('extension/module/passkeys');
			$creds = $this->model_extension_module_passkeys->getCredentialsByEmail($email);
			foreach ($creds as $cred) {
				$item = array(
					'type' => 'public-key',
					'id'   => $cred['credential_id'],
				);
				if ($cred['transports'] !== '') {
					$item['transports'] = array_values(array_filter(explode(',', $cred['transports'])));
				}
				$allow_credentials[] = $item;
			}
		}

		$uv = (string)$this->config->get('module_passkeys_user_verification');
		if ($uv === '') {
			$uv = 'preferred';
		}

		$options = array(
			'challenge'        => $this->session->data['passkeys_auth_challenge'],
			'timeout'          => 60000,
			'rpId'             => $this->getRpId(),
			'allowCredentials' => $allow_credentials,
			'userVerification' => $uv,
		);

		$this->jsonResponse(array('publicKey' => $options));
	}

	public function authVerify() {
		$this->load->language('extension/module/passkeys');

		if (!$this->isCustomerPasskeyEnabled()) {
			$this->jsonResponse(array('error' => $this->language->get('error_disabled')));
			return;
		}

		$payload = json_decode((string)file_get_contents('php://input'), true);
		if (
			!is_array($payload)
			|| empty($payload['id'])
			|| empty($payload['response']['clientDataJSON'])
			|| empty($payload['response']['authenticatorData'])
			|| empty($payload['response']['signature'])
		) {
			$this->jsonResponse(array('error' => $this->language->get('error_invalid_request')));
			return;
		}

		$expected_challenge = isset($this->session->data['passkeys_auth_challenge']) ? (string)$this->session->data['passkeys_auth_challenge'] : '';
		$challenge_time     = isset($this->session->data['passkeys_auth_time']) ? (int)$this->session->data['passkeys_auth_time'] : 0;
		unset($this->session->data['passkeys_auth_challenge'], $this->session->data['passkeys_auth_time']);

		if ($expected_challenge === '' || (time() - $challenge_time) > 300) {
			$this->jsonResponse(array('error' => $this->language->get('error_challenge_expired')));
			return;
		}

		$client_data_raw = $this->base64UrlDecode((string)$payload['response']['clientDataJSON']);
		$client_data     = json_decode($client_data_raw, true);

		if (!is_array($client_data) || (isset($client_data['type']) ? $client_data['type'] : '') !== 'webauthn.get') {
			$this->jsonResponse(array('error' => $this->language->get('error_invalid_request')));
			return;
		}

		if (!hash_equals($expected_challenge, isset($client_data['challenge']) ? (string)$client_data['challenge'] : '')) {
			$this->jsonResponse(array('error' => $this->language->get('error_challenge_expired')));
			return;
		}

		if (!$this->verifyOrigin(isset($client_data['origin']) ? (string)$client_data['origin'] : '')) {
			$this->jsonResponse(array('error' => $this->language->get('error_origin_mismatch')));
			return;
		}

		$credential_id = (string)$payload['id'];
		$this->load->model('extension/module/passkeys');
		$stored = $this->model_extension_module_passkeys->getCredentialById($credential_id);

		if (!$stored) {
			$this->jsonResponse(array('error' => $this->language->get('error_credential_unknown')));
			return;
		}

		$auth_data_raw = $this->base64UrlDecode((string)$payload['response']['authenticatorData']);
		try {
			$parsed = $this->parseAuthData($auth_data_raw, false);
		} catch (RuntimeException $e) {
			$this->jsonResponse(array('error' => $this->language->get($e->getMessage())));
			return;
		}

		$stored_count = (int)$stored['sign_count'];
		$new_count    = (int)$parsed['signCount'];
		if ($stored_count > 0 && $new_count > 0 && $new_count <= $stored_count) {
			$this->jsonResponse(array('error' => $this->language->get('error_sign_count')));
			return;
		}

		$signature   = $this->base64UrlDecode((string)$payload['response']['signature']);
		$der_sig     = $this->ecdsaRawToDer($signature);
		$signed_data = $auth_data_raw . hash('sha256', $client_data_raw, true);

		$verified = openssl_verify($signed_data, $der_sig, (string)$stored['public_key'], OPENSSL_ALGO_SHA256);
		if ($verified !== 1) {
			$this->jsonResponse(array('error' => $this->language->get('error_signature_invalid')));
			return;
		}

		$customer = $this->model_extension_module_passkeys->getCustomerById((int)$stored['customer_id']);
		if (!$customer) {
			$this->jsonResponse(array('error' => $this->language->get('error_customer_not_found')));
			return;
		}

		$this->model_extension_module_passkeys->updateSignCount((int)$stored['passkey_id'], $new_count);

		if (!$this->customer->login($customer['email'], '', true)) {
			$this->jsonResponse(array('error' => $this->language->get('error_customer_not_found')));
			return;
		}

		unset($this->session->data['guest']);

		$this->jsonResponse(array(
			'success'  => true,
			'redirect' => str_replace('&amp;', '&', $this->url->link('account/account', '', true)),
		));
	}

	public function deleteCredential() {
		$this->load->language('extension/module/passkeys');

		if (!$this->customer->isLogged()) {
			$this->jsonResponse(array('error' => $this->language->get('error_login_required')));
			return;
		}

		$passkey_id = isset($this->request->post['passkey_id']) ? (int)$this->request->post['passkey_id'] : 0;
		if ($passkey_id <= 0) {
			$this->jsonResponse(array('error' => $this->language->get('error_invalid_request')));
			return;
		}

		$this->load->model('extension/module/passkeys');
		$deleted = $this->model_extension_module_passkeys->deleteCustomerCredential($passkey_id, (int)$this->customer->getId());

		if (!$deleted) {
			$this->jsonResponse(array('error' => $this->language->get('error_credential_unknown')));
			return;
		}

		$this->jsonResponse(array('success' => $this->language->get('text_delete_success')));
	}

	private function isCustomerPasskeyEnabled() {
		return (bool)$this->config->get('module_passkeys_status') && (bool)$this->config->get('module_passkeys_customer_login');
	}

	private function getRpId() {
		$configured = trim((string)$this->config->get('module_passkeys_rp_id'));
		if ($configured !== '') {
			return $configured;
		}

		$host = isset($this->request->server['HTTP_HOST']) ? (string)$this->request->server['HTTP_HOST'] : 'localhost';
		$host = preg_replace('/:\d+$/', '', $host);

		return strtolower((string)$host);
	}

	private function verifyOrigin($origin) {
		if ($origin === '') {
			return false;
		}

		$parts = parse_url($origin);
		if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
			return false;
		}

		$scheme = strtolower($parts['scheme']);
		$host   = strtolower($parts['host']);
		$rp_id  = strtolower($this->getRpId());

		$host_matches = ($host === $rp_id) || (substr($host, -strlen('.' . $rp_id)) === '.' . $rp_id);
		if (!$host_matches) {
			return false;
		}

		if ($scheme === 'https') {
			return true;
		}

		return $scheme === 'http' && in_array($host, array('localhost', '127.0.0.1'), true);
	}

	private function parseAuthData($auth_data, $expect_attested) {
		if (strlen($auth_data) < 37) {
			throw new RuntimeException('error_invalid_request');
		}

		$rp_id_hash = substr($auth_data, 0, 32);
		$expected   = hash('sha256', $this->getRpId(), true);
		if (!hash_equals($expected, $rp_id_hash)) {
			throw new RuntimeException('error_rp_mismatch');
		}

		$flags = ord($auth_data[32]);
		if (($flags & 0x01) === 0) {
			throw new RuntimeException('error_user_presence');
		}

		$uv = (string)$this->config->get('module_passkeys_user_verification');
		if ($uv === 'required' && ($flags & 0x04) === 0) {
			throw new RuntimeException('error_user_verification');
		}

		$sign_count_arr = unpack('N', substr($auth_data, 33, 4));
		$sign_count     = $sign_count_arr[1];

		$result = array(
			'flags'        => $flags,
			'signCount'    => (int)$sign_count,
			'aaguid'       => '',
			'credentialId' => '',
			'coseKey'      => array(),
		);

		if ($expect_attested) {
			if (($flags & 0x40) === 0 || strlen($auth_data) < 55) {
				throw new RuntimeException('error_invalid_request');
			}

			$aaguid_raw    = substr($auth_data, 37, 16);
			$cred_len_arr  = unpack('n', substr($auth_data, 53, 2));
			$cred_len      = $cred_len_arr[1];
			$cred_id_start = 55;
			$key_start     = $cred_id_start + $cred_len;

			if (strlen($auth_data) <= $key_start) {
				throw new RuntimeException('error_invalid_request');
			}

			$result['aaguid']       = $this->formatAaguid($aaguid_raw);
			$result['credentialId'] = substr($auth_data, $cred_id_start, $cred_len);

			$cose_bytes = substr($auth_data, $key_start);
			$offset     = 0;
			$cose_key   = $this->decodeCbor($cose_bytes, $offset);
			if (!is_array($cose_key)) {
				throw new RuntimeException('error_unsupported_key');
			}
			$result['coseKey'] = $cose_key;
		}

		return $result;
	}

	private function coseKeyToPem($cose) {
		$kty = isset($cose[1]) ? $cose[1] : null;

		if ($kty === 2 && (isset($cose[-1]) ? $cose[-1] : null) === 1) {
			$x = isset($cose[-2]) ? (string)$cose[-2] : '';
			$y = isset($cose[-3]) ? (string)$cose[-3] : '';
			if ($x === '' || $y === '') {
				throw new RuntimeException('Invalid EC2 key coordinates.');
			}

			$point = "\x04" . str_pad($x, 32, "\x00", STR_PAD_LEFT) . str_pad($y, 32, "\x00", STR_PAD_LEFT);
			$der   = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $point;

			return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
		}

		if ($kty === 3) {
			$n = isset($cose[-1]) ? (string)$cose[-1] : '';
			$e = isset($cose[-2]) ? (string)$cose[-2] : '';
			if ($n === '' || $e === '') {
				throw new RuntimeException('Invalid RSA key parameters.');
			}

			$rsa_seq = $this->asn1Sequence($this->asn1Integer($n) . $this->asn1Integer($e));
			$bit_str = "\x03" . $this->asn1Length(strlen($rsa_seq) + 1) . "\x00" . $rsa_seq;
			$alg_id  = hex2bin('300d06092a864886f70d0101010500');
			$der     = $this->asn1Sequence($alg_id . $bit_str);

			return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
		}

		throw new RuntimeException('Unsupported COSE key type.');
	}

	private function ecdsaRawToDer($sig) {
		if (strlen($sig) === 64 && ord($sig[0]) !== 0x30) {
			$r = substr($sig, 0, 32);
			$s = substr($sig, 32, 32);
			return $this->asn1Sequence($this->asn1Integer($r) . $this->asn1Integer($s));
		}

		return $sig;
	}

	private function asn1Sequence($content) {
		return "\x30" . $this->asn1Length(strlen($content)) . $content;
	}

	private function asn1Integer($bytes) {
		$bytes = ltrim($bytes, "\x00");
		if ($bytes === '') {
			$bytes = "\x00";
		}
		if ((ord($bytes[0]) & 0x80) !== 0) {
			$bytes = "\x00" . $bytes;
		}
		return "\x02" . $this->asn1Length(strlen($bytes)) . $bytes;
	}

	private function asn1Length($len) {
		if ($len < 128) {
			return chr($len);
		}
		$bin = ltrim(pack('N', $len), "\x00");
		return chr(0x80 | strlen($bin)) . $bin;
	}

	private function formatAaguid($bytes) {
		$hex = bin2hex($bytes);
		return sprintf(
			'%s-%s-%s-%s-%s',
			substr($hex, 0, 8),
			substr($hex, 8, 4),
			substr($hex, 12, 4),
			substr($hex, 16, 4),
			substr($hex, 20, 12)
		);
	}

	private function decodeCbor($bytes, &$offset = 0) {
		if ($offset >= strlen($bytes)) {
			throw new RuntimeException('Unexpected end of CBOR data.');
		}

		$initial = ord($bytes[$offset++]);
		$major   = $initial >> 5;
		$info    = $initial & 0x1F;
		$val     = $this->readCborLength($bytes, $offset, $info);

		switch ($major) {
			case 0:
				return $val;
			case 1:
				return -1 - $val;
			case 2:
			case 3:
				$slice = substr($bytes, $offset, $val);
				$offset += $val;
				return $slice;
			case 4:
				$arr = array();
				for ($i = 0; $i < $val; $i++) {
					$arr[] = $this->decodeCbor($bytes, $offset);
				}
				return $arr;
			case 5:
				$map = array();
				for ($i = 0; $i < $val; $i++) {
					$k = $this->decodeCbor($bytes, $offset);
					$v = $this->decodeCbor($bytes, $offset);
					$map[$k] = $v;
				}
				return $map;
			case 7:
				if ($info === 20) {
					return false;
				}
				if ($info === 21) {
					return true;
				}
				if ($info === 22) {
					return null;
				}
				return $val;
			default:
				throw new RuntimeException('Unsupported CBOR major type.');
		}
	}

	private function readCborLength($bytes, &$offset, $info) {
		if ($info < 24) {
			return $info;
		}
		if ($info === 24) {
			return ord($bytes[$offset++]);
		}
		if ($info === 25) {
			$v = unpack('n', substr($bytes, $offset, 2));
			$offset += 2;
			return $v[1];
		}
		if ($info === 26) {
			$v = unpack('N', substr($bytes, $offset, 4));
			$offset += 4;
			return $v[1];
		}
		if ($info === 27) {
			$v = unpack('J', substr($bytes, $offset, 8));
			$offset += 8;
			return (int)$v[1];
		}

		throw new RuntimeException('Invalid CBOR additional info.');
	}

	private function base64UrlEncode($data) {
		return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
	}

	private function base64UrlDecode($data) {
		$pad = (4 - strlen($data) % 4) % 4;
		$decoded = base64_decode(strtr($data, '-_', '+/') . str_repeat('=', $pad), true);
		return $decoded === false ? '' : $decoded;
	}

	private function jsonResponse($data) {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($data));
	}
}
