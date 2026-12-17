<?php
namespace Opencart\Catalog\Controller\Extension\Vatvalidator\Total;
/**
 * VatValidator Catalog Controller: EU VAT regex + live EU VIES REST check, widget injection, order recording.
 */
class Vatvalidator extends \Opencart\System\Engine\Controller {
	private array $patterns = [
		'AT' => '/^U\d{8}$/',
		'BE' => '/^[01]\d{9}$/',
		'BG' => '/^\d{9,10}$/',
		'CY' => '/^\d{8}[A-Z]$/',
		'CZ' => '/^\d{8,10}$/',
		'DE' => '/^\d{9}$/',
		'DK' => '/^\d{8}$/',
		'EE' => '/^\d{9}$/',
		'EL' => '/^\d{9}$/',
		'ES' => '/^[A-Z0-9]\d{7}[A-Z0-9]$/',
		'FI' => '/^\d{8}$/',
		'FR' => '/^[A-Z0-9]{2}\d{9}$/',
		'HR' => '/^\d{11}$/',
		'HU' => '/^\d{8}$/',
		'IE' => '/^(\d{7}[A-Z]{1,2}|\d[A-Z+*]\d{5}[A-Z])$/',
		'IT' => '/^\d{11}$/',
		'LT' => '/^(\d{9}|\d{12})$/',
		'LU' => '/^\d{8}$/',
		'LV' => '/^\d{11}$/',
		'MT' => '/^\d{8}$/',
		'NL' => '/^\d{9}B\d{2}$/',
		'PL' => '/^\d{10}$/',
		'PT' => '/^\d{9}$/',
		'RO' => '/^\d{2,10}$/',
		'SE' => '/^\d{12}$/',
		'SI' => '/^\d{8}$/',
		'SK' => '/^\d{10}$/',
		'XI' => '/^(\d{9}|\d{12}|GD\d{3}|HA\d{3})$/'
	];

	private function ensureTable(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "vatvalidator_order` (
			`vat_order_id` int(11) NOT NULL AUTO_INCREMENT,
			`order_id` int(11) NOT NULL,
			`vat_number` varchar(64) NOT NULL,
			`country_code` varchar(4) NOT NULL,
			`company_name` varchar(255) NOT NULL DEFAULT '',
			`validation_mode` varchar(32) NOT NULL DEFAULT 'format',
			`exempted_amount` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`vat_order_id`),
			UNIQUE KEY `order_id` (`order_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function widget(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('total_vatvalidator_status')) {
			return;
		}
		$current = $this->session->data['vatvalidator_data'] ?? null;
		$vatVal = is_array($current) ? (string)($current['vat_number'] ?? '') : '';
		$modeNote = is_array($current) && !empty($current['vat_number'])
			? 'Verified (' . htmlspecialchars((string)($current['validation_mode'] ?? 'format'), ENT_QUOTES, 'UTF-8') . ')' . (!empty($current['company_name']) ? ' — ' . htmlspecialchars((string)$current['company_name'], ENT_QUOTES, 'UTF-8') : '')
			: '';

		$langParam = 'language=' . $this->config->get('config_language');
		$valUrl = $this->url->link('extension/vatvalidator/total/vatvalidator.validate', $langParam, true);
		$clrUrl = $this->url->link('extension/vatvalidator/total/vatvalidator.clear', $langParam, true);
		$cartListUrl = $this->url->link('checkout/cart.list', $langParam, true);

		$box = '<div id="vatvalidator-box" class="card my-3 border-primary">'
			. '<div class="card-header bg-primary text-white"><i class="fa-solid fa-building-shield me-2"></i>EU Business VAT / Tax ID (VIES Reverse-Charge)</div>'
			. '<div class="card-body">'
			. '<div class="input-group">'
			. '<input type="text" id="vv-vat-input" class="form-control" placeholder="e.g. DE123456789 or FRXX123456789" value="' . htmlspecialchars($vatVal, ENT_QUOTES, 'UTF-8') . '"/>'
			. '<button type="button" id="vv-validate-btn" class="btn btn-primary">Validate VAT ID</button>'
			. ($vatVal !== '' ? '<button type="button" id="vv-clear-btn" class="btn btn-outline-secondary">Remove</button>' : '')
			. '</div>'
			. '<div id="vv-feedback" class="mt-2">' . ($modeNote ? '<div class="text-success small"><i class="fa-solid fa-circle-check me-1"></i>' . $modeNote . '</div>' : '') . '</div>'
			. '</div></div>';

		$script = '<script type="text/javascript">(function(){'
			. 'function refreshTotals(){ if(document.getElementById("shopping-cart") && window.jQuery){ jQuery("#shopping-cart").load(' . json_encode(str_replace('&amp;', '&', $cartListUrl)) . '); } else { location.reload(); } }'
			. 'if(!window._vvBound){ window._vvBound=true; document.addEventListener("click", function(e){'
			. 'if(e.target.closest("#vv-validate-btn")){ e.preventDefault(); var v=(document.getElementById("vv-vat-input")||{}).value||""; fetch(' . json_encode(str_replace('&amp;', '&', $valUrl)) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:"vat_number="+encodeURIComponent(v)}).then(function(r){return r.json();}).then(function(j){ var fb=document.getElementById("vv-feedback"); if(j.error){ if(fb) fb.innerHTML="<div class=\"text-danger small\">"+j.error+"</div>"; } else if(j.success){ if(fb) fb.innerHTML="<div class=\"text-success small\">"+j.success+"</div>"; setTimeout(refreshTotals, 350); } }); }'
			. 'if(e.target.closest("#vv-clear-btn")){ e.preventDefault(); fetch(' . json_encode(str_replace('&amp;', '&', $clrUrl)) . ',{method:"POST"}).then(function(){ refreshTotals(); }); }'
			. '}); }'
			. '})();</script>';

		if (str_contains($output, '<div id="checkout-confirm"')) {
			$output = str_replace('<div id="checkout-confirm"', $box . $script . '<div id="checkout-confirm"', $output);
		} else {
			$output .= $box . $script;
		}
	}

	public function validate(): void {
		$json = [];
		$raw = strtoupper(preg_replace('/[^A-Z0-9+*]/i', '', (string)($this->request->post['vat_number'] ?? '')));
		if (strlen($raw) < 4) {
			$json['error'] = 'Enter an EU VAT number with 2-letter country prefix (e.g. DE123456789).';
		} else {
			$cc = substr($raw, 0, 2);
			$num = substr($raw, 2);
			if (!isset($this->patterns[$cc]) || !preg_match($this->patterns[$cc], $num)) {
				$json['error'] = 'Invalid VAT format for EU country code ' . $cc . '.';
			} else {
				$home = strtoupper(trim((string)$this->config->get('total_vatvalidator_home_country')));
				$mode = 'format';
				$company = '';
				$rejectedByVies = false;

				if ((int)$this->config->get('total_vatvalidator_live_vies') && function_exists('curl_init')) {
					$ch = curl_init('https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number');
					$payload = json_encode(['countryCode' => $cc, 'vatNumber' => $num]);
					curl_setopt_array($ch, [
						CURLOPT_RETURNTRANSFER => true,
						CURLOPT_POST           => true,
						CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
						CURLOPT_POSTFIELDS     => $payload,
						CURLOPT_TIMEOUT        => 3
					]);
					$resp = curl_exec($ch);
					$http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
					curl_close($ch);

					if ($resp && $http === 200) {
						$decoded = json_decode((string)$resp, true);
						if (is_array($decoded) && isset($decoded['valid'])) {
							if ($decoded['valid'] === true) {
								$mode = 'vies_live';
								$company = trim((string)($decoded['name'] ?? ''));
							} elseif (empty($decoded['userError']) || $decoded['userError'] === 'VALID') {
								if ((int)$this->config->get('total_vatvalidator_strict_vies')) {
									$rejectedByVies = true;
								}
							}
						}
					} elseif ((int)$this->config->get('total_vatvalidator_strict_vies')) {
						$rejectedByVies = true;
					}
				}

				if ($rejectedByVies) {
					$json['error'] = 'EU VIES rejected VAT ID ' . $raw . ' (or VIES service unavailable in strict mode).';
				} else {
					$this->session->data['vatvalidator_data'] = [
						'vat_number'      => $raw,
						'country_code'    => $cc,
						'company_name'    => $company === '---' ? '' : $company,
						'validation_mode' => $mode,
						'exempted_amount' => 0.0
					];
					$msg = 'VAT ID ' . $raw . ' accepted (' . ($mode === 'vies_live' ? 'Live EU VIES' : 'EU Format Verified') . ').';
					if ($home !== '' && $cc === $home) {
						$msg .= ' Domestic VAT remains applicable for store country ' . $home . '.';
					} else {
						$msg .= ' Reverse-charge rule applied.';
					}
					$json['success'] = $msg;
				}
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function clear(): void {
		unset($this->session->data['vatvalidator_data']);
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(['success' => true]));
	}

	public function saveOrder(string &$route, array &$args): void {
		$orderId = (int)($args[0] ?? 0);
		$vat = $this->session->data['vatvalidator_data'] ?? null;
		if ($orderId <= 0 || !is_array($vat) || empty($vat['vat_number'])) {
			return;
		}
		$this->ensureTable();
		$this->db->query("INSERT INTO `" . DB_PREFIX . "vatvalidator_order` SET
			`order_id` = '" . $orderId . "',
			`vat_number` = '" . $this->db->escape((string)$vat['vat_number']) . "',
			`country_code` = '" . $this->db->escape((string)$vat['country_code']) . "',
			`company_name` = '" . $this->db->escape((string)($vat['company_name'] ?? '')) . "',
			`validation_mode` = '" . $this->db->escape((string)($vat['validation_mode'] ?? 'format')) . "',
			`exempted_amount` = '" . (float)($vat['exempted_amount'] ?? 0) . "',
			`date_added` = NOW()
			ON DUPLICATE KEY UPDATE
			`vat_number` = VALUES(`vat_number`),
			`validation_mode` = VALUES(`validation_mode`),
			`exempted_amount` = VALUES(`exempted_amount`)");
	}

	public function customerOrder(string &$route, array &$args, mixed &$output): void {
		$orderId = (int)($args['order_id'] ?? ($this->request->get['order_id'] ?? 0));
		if ($orderId <= 0) {
			return;
		}
		$this->ensureTable();
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "vatvalidator_order` WHERE `order_id` = '" . $orderId . "' LIMIT 1")->row;
		if (!$row) {
			return;
		}
		$card = '<div class="card border-info mb-3"><div class="card-header bg-info text-white"><i class="fa-solid fa-building-shield me-1"></i> Verified Business VAT ID</div>'
			. '<div class="card-body"><strong>VAT ID:</strong> <code>' . htmlspecialchars((string)$row['vat_number'], ENT_QUOTES, 'UTF-8') . '</code> (' . htmlspecialchars((string)$row['validation_mode'], ENT_QUOTES, 'UTF-8') . ')</div></div>';
		$output .= $card;
	}
}
