<?php
namespace Opencart\Catalog\Controller\Extension\Checkoutfields\Module;
/**
 * CheckoutFields Catalog Controller: renders custom inputs during checkout, persists to session & order DB.
 */
class Checkoutfields extends \Opencart\System\Engine\Controller {
	public function widget(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('module_checkoutfields_status')) {
			return;
		}
		$fields = $this->db->query("SELECT * FROM `" . DB_PREFIX . "checkoutfields_field` WHERE `status` = '1' ORDER BY `sort_order` ASC, `field_id` ASC")->rows;
		if (!$fields) {
			return;
		}
		$heading = trim((string)$this->config->get('module_checkoutfields_heading')) ?: 'Additional Order Attributes';
		$savedVals = (array)($this->session->data['checkoutfields_values'] ?? []);
		$saveUrl = str_replace('&amp;', '&', $this->url->link('extension/checkoutfields/module/checkoutfields.saveSession', 'language=' . $this->config->get('config_language'), true));

		$html = '<div id="checkoutfields-box" class="card my-3 border-secondary">'
			. '<div class="card-header bg-light"><i class="fa-solid fa-list-check me-2"></i><strong>' . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . '</strong></div>'
			. '<div class="card-body">';

		foreach ($fields as $f) {
			$fid = (int)$f['field_id'];
			$val = (string)($savedVals[$fid] ?? '');
			$reqAttr = !empty($f['required']) ? ' required' : '';
			$reqStar = !empty($f['required']) ? ' <span class="text-danger">*</span>' : '';
			$html .= '<div class="mb-3"><label class="form-label fw-semibold" for="cf-in-' . $fid . '">' . htmlspecialchars((string)$f['label'], ENT_QUOTES, 'UTF-8') . $reqStar . '</label>';
			if ($f['type'] === 'textarea') {
				$html .= '<textarea id="cf-in-' . $fid . '" class="form-control cf-input" data-fid="' . $fid . '" rows="2" placeholder="' . htmlspecialchars((string)$f['placeholder'], ENT_QUOTES, 'UTF-8') . '"' . $reqAttr . '>' . htmlspecialchars($val, ENT_QUOTES, 'UTF-8') . '</textarea>';
			} elseif ($f['type'] === 'select') {
				$html .= '<select id="cf-in-' . $fid . '" class="form-select cf-input" data-fid="' . $fid . '"' . $reqAttr . '><option value="">-- Select --</option>';
				foreach (array_filter(array_map('trim', explode(',', (string)$f['options_text']))) as $opt) {
					$sel = ($val === $opt) ? ' selected' : '';
					$html .= '<option value="' . htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') . '"' . $sel . '>' . htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') . '</option>';
				}
				$html .= '</select>';
			} elseif ($f['type'] === 'checkbox') {
				$chk = $val === 'Yes' ? ' checked' : '';
				$html .= '<div class="form-check"><input type="checkbox" id="cf-in-' . $fid . '" class="form-check-input cf-input" data-fid="' . $fid . '" value="Yes"' . $chk . '/><label class="form-check-label" for="cf-in-' . $fid . '">' . htmlspecialchars((string)$f['placeholder'] ?: 'Yes', ENT_QUOTES, 'UTF-8') . '</label></div>';
			} elseif ($f['type'] === 'date') {
				$html .= '<input type="date" id="cf-in-' . $fid . '" class="form-control cf-input" data-fid="' . $fid . '" value="' . htmlspecialchars($val, ENT_QUOTES, 'UTF-8') . '"' . $reqAttr . '/>';
			} else {
				$html .= '<input type="text" id="cf-in-' . $fid . '" class="form-control cf-input" data-fid="' . $fid . '" placeholder="' . htmlspecialchars((string)$f['placeholder'], ENT_QUOTES, 'UTF-8') . '" value="' . htmlspecialchars($val, ENT_QUOTES, 'UTF-8') . '"' . $reqAttr . '/>';
			}
			$html .= '</div>';
		}
		$html .= '<div id="cf-save-status" class="small text-muted"></div></div></div>';

		$script = '<script type="text/javascript">(function(){'
			. 'var cfTimer=null; function syncCf(){ var box=document.getElementById("checkoutfields-box"); if(!box) return; var params=[]; box.querySelectorAll(".cf-input").forEach(function(el){ var v=(el.type==="checkbox")?(el.checked?"Yes":"No"):el.value; params.push("vals["+el.dataset.fid+"]="+encodeURIComponent(v)); }); fetch(' . json_encode($saveUrl) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:params.join("&")}).then(function(){ var st=document.getElementById("cf-save-status"); if(st) st.textContent="Additional order details saved to session."; }); }'
			. 'if(!window._cfBound){ window._cfBound=true; document.addEventListener("change", function(e){ if(e.target && e.target.classList && e.target.classList.contains("cf-input")) syncCf(); }); document.addEventListener("input", function(e){ if(e.target && e.target.classList && e.target.classList.contains("cf-input")){ clearTimeout(cfTimer); cfTimer=setTimeout(syncCf, 180); } }); }'
			. '})();</script>';

		if (str_contains($output, '<div id="checkout-confirm"')) {
			$output = str_replace('<div id="checkout-confirm"', $html . $script . '<div id="checkout-confirm"', $output);
		} else {
			$output .= $html . $script;
		}
	}

	public function saveSession(): void {
		$vals = (array)($this->request->post['vals'] ?? []);
		$clean = [];
		foreach ($vals as $fid => $v) {
			$clean[(int)$fid] = trim(html_entity_decode((string)$v, ENT_QUOTES, 'UTF-8'));
		}
		$this->session->data['checkoutfields_values'] = $clean;
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(['success' => true]));
	}

	public function saveOrder(string &$route, array &$args): void {
		$orderId = (int)($args[0] ?? 0);
		$vals = (array)($this->session->data['checkoutfields_values'] ?? []);
		if ($orderId <= 0 || !$vals) {
			return;
		}
		$fields = $this->db->query("SELECT `field_id`, `label` FROM `" . DB_PREFIX . "checkoutfields_field`")->rows;
		$labels = [];
		foreach ($fields as $f) {
			$labels[(int)$f['field_id']] = (string)$f['label'];
		}
		$existing = $this->db->query("SELECT `value_id` FROM `" . DB_PREFIX . "checkoutfields_order` WHERE `order_id` = '" . $orderId . "' LIMIT 1")->row;
		if ($existing) {
			return;
		}
		foreach ($vals as $fid => $v) {
			if (trim((string)$v) === '') {
				continue;
			}
			$this->db->query("INSERT INTO `" . DB_PREFIX . "checkoutfields_order` SET
				`order_id` = '" . $orderId . "',
				`field_id` = '" . (int)$fid . "',
				`field_label` = '" . $this->db->escape($labels[(int)$fid] ?? ('Field #' . $fid)) . "',
				`field_value` = '" . $this->db->escape((string)$v) . "',
				`date_added` = NOW()");
		}
		unset($this->session->data['checkoutfields_values']);
	}

	public function customerOrder(string &$route, array &$args, mixed &$output): void {
		$orderId = (int)($args['order_id'] ?? ($this->request->get['order_id'] ?? 0));
		if ($orderId <= 0) {
			return;
		}
		$rows = $this->db->query("SELECT * FROM `" . DB_PREFIX . "checkoutfields_order` WHERE `order_id` = '" . $orderId . "' ORDER BY `value_id` ASC")->rows;
		if (!$rows) {
			return;
		}
		$card = '<div class="card border-secondary my-3"><div class="card-header"><i class="fa-solid fa-list-check me-1"></i> Additional Order Attributes</div><div class="card-body p-0"><table class="table table-sm mb-0"><tbody>';
		foreach ($rows as $r) {
			$card .= '<tr><th style="width:35%;">' . htmlspecialchars((string)$r['field_label'], ENT_QUOTES, 'UTF-8') . '</th><td>' . nl2br(htmlspecialchars((string)$r['field_value'], ENT_QUOTES, 'UTF-8')) . '</td></tr>';
		}
		$card .= '</tbody></table></div></div>';
		$output .= $card;
	}
}
