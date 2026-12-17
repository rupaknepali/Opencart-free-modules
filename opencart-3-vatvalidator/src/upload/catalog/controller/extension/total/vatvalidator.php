<?php
/**
 * VatValidator Catalog Controller for OpenCart 3.0.x.
 */
class ControllerExtensionTotalVatvalidator extends Controller {
	private $patterns = array(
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
	);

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

	public function widget(&$route, &$data, &$output): void {
		if (!(int)$this->config->get('total_vatvalidator_status')) {
			return;
		}
		$current = $this->session->data['vatvalidator_data'] ?? null;
		$vatVal = is_array($current) ? (string)($current['vat_number'] ?? '') : '';
		$modeNote = is_array($current) && !empty($current['vat_number'])
			? 'Verified (' . htmlspecialchars((string)($current['validation_mode'] ?? 'format'), ENT_QUOTES, 'UTF-8') . ')'
			: '';

		$valUrl = html_entity_decode($this->url->link('extension/total/vatvalidator/validate', '', true), ENT_QUOTES, 'UTF-8');
		$clrUrl = html_entity_decode($this->url->link('extension/total/vatvalidator/clear', '', true), ENT_QUOTES, 'UTF-8');

		$box = '<div id="vatvalidator-box" class="panel panel-primary" style="margin-top:15px;">'
			. '<div class="panel-heading"><h4 class="panel-title"><i class="fa fa-shield"></i> EU Business VAT / Tax ID (VIES Reverse-Charge)</h4></div>'
			. '<div class="panel-body">'
			. '<div class="input-group">'
			. '<input type="text" id="vv-vat-input" class="form-control" placeholder="e.g. DE123456789" value="' . htmlspecialchars($vatVal, ENT_QUOTES, 'UTF-8') . '"/>'
			. '<span class="input-group-btn">'
			. '<button type="button" id="vv-validate-btn" class="btn btn-primary">Validate VAT ID</button>'
			. ($vatVal !== '' ? '<button type="button" id="vv-clear-btn" class="btn btn-default">Remove</button>' : '')
			. '</span></div>'
			. '<div id="vv-feedback" style="margin-top:6px;">' . ($modeNote ? '<span class="text-success"><i class="fa fa-check-circle"></i> ' . $modeNote . '</span>' : '') . '</div>'
			. '</div></div>';

		$box .= '<script type="text/javascript">(function(){'
			. 'if(!window._vvBound){ window._vvBound=true; document.addEventListener("click", function(e){'
			. 'if(e.target.closest("#vv-validate-btn")){ e.preventDefault(); var v=(document.getElementById("vv-vat-input")||{}).value||""; fetch(' . json_encode($valUrl) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:"vat_number="+encodeURIComponent(v)}).then(function(r){return r.json();}).then(function(j){ var fb=document.getElementById("vv-feedback"); if(j.error){ if(fb) fb.innerHTML="<span class=\"text-danger\">"+j.error+"</span>"; } else if(j.success){ if(fb) fb.innerHTML="<span class=\"text-success\">"+j.success+"</span>"; setTimeout(function(){ location.reload(); }, 400); } }); }'
			. 'if(e.target.closest("#vv-clear-btn")){ e.preventDefault(); fetch(' . json_encode($clrUrl) . ',{method:"POST"}).then(function(){ location.reload(); }); }'
			. '}); }'
			. '})();</script>';

		if (strpos($output, '<div class="buttons') !== false) {
			$output = preg_replace('/(<div class="buttons)/i', $box . '$1', $output, 1);
		} else {
			$output .= $box;
		}
	}

	public function validate(): void {
		$json = array();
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
				$rejected = false;

				if ((int)$this->config->get('total_vatvalidator_live_vies') && function_exists('curl_init')) {
					$ch = curl_init('https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number');
					curl_setopt_array($ch, array(
						CURLOPT_RETURNTRANSFER => true,
						CURLOPT_POST           => true,
						CURLOPT_HTTPHEADER     => array('Content-Type: application/json'),
						CURLOPT_POSTFIELDS     => json_encode(array('countryCode' => $cc, 'vatNumber' => $num)),
						CURLOPT_TIMEOUT        => 3
					));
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
									$rejected = true;
								}
							}
						}
					} elseif ((int)$this->config->get('total_vatvalidator_strict_vies')) {
						$rejected = true;
					}
				}

				if ($rejected) {
					$json['error'] = 'EU VIES rejected VAT ID ' . $raw . '.';
				} else {
					$this->session->data['vatvalidator_data'] = array(
						'vat_number'      => $raw,
						'country_code'    => $cc,
						'company_name'    => $company === '---' ? '' : $company,
						'validation_mode' => $mode,
						'exempted_amount' => 0.0
					);
					$json['success'] = 'VAT ID ' . $raw . ' accepted (' . ($mode === 'vies_live' ? 'Live EU VIES' : 'EU Format Verified') . ').';
				}
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function clear(): void {
		unset($this->session->data['vatvalidator_data']);
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(array('success' => true)));
	}

	public function saveOrder(&$route, &$args): void {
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

	public function customerOrder(&$route, &$data, &$output): void {
		$orderId = (int)($data['order_id'] ?? ($this->request->get['order_id'] ?? 0));
		if ($orderId <= 0) {
			return;
		}
		$this->ensureTable();
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "vatvalidator_order` WHERE `order_id` = '" . $orderId . "' LIMIT 1")->row;
		if (!$row) {
			return;
		}
		$output .= '<div class="panel panel-info"><div class="panel-heading"><h3 class="panel-title"><i class="fa fa-shield"></i> Verified Business VAT ID</h3></div>'
			. '<div class="panel-body"><strong>VAT ID:</strong> <code>' . htmlspecialchars((string)$row['vat_number'], ENT_QUOTES, 'UTF-8') . '</code> (' . htmlspecialchars((string)$row['validation_mode'], ENT_QUOTES, 'UTF-8') . ')</div></div>';
	}
}
