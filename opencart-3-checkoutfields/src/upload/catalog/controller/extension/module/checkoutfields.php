<?php
/**
 * CheckoutFields Catalog Controller for OpenCart 3.0.x.
 */
class ControllerExtensionModuleCheckoutfields extends Controller {
	public function widget(&$route, &$data, &$output): void {
		if (!(int)$this->config->get('module_checkoutfields_status')) return;
		$fields = $this->db->query("SELECT * FROM `" . DB_PREFIX . "checkoutfields_field` WHERE `status` = '1' ORDER BY `sort_order` ASC, `field_id` ASC")->rows;
		if (!$fields) return;
		$heading = trim((string)$this->config->get('module_checkoutfields_heading')) ?: 'Additional Order Attributes';
		$savedVals = (array)($this->session->data['checkoutfields_values'] ?? array());
		$saveUrl = html_entity_decode($this->url->link('extension/module/checkoutfields/saveSession', '', true), ENT_QUOTES, 'UTF-8');

		$html = '<div id="checkoutfields-box" class="panel panel-default" style="margin-top:15px;">'
			. '<div class="panel-heading"><h4 class="panel-title"><i class="fa fa-list"></i> ' . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . '</h4></div><div class="panel-body">';
		foreach ($fields as $f) {
			$fid = (int)$f['field_id'];
			$val = (string)($savedVals[$fid] ?? '');
			$html .= '<div class="form-group"><label>' . htmlspecialchars((string)$f['label'], ENT_QUOTES, 'UTF-8') . '</label>';
			if ($f['type'] === 'textarea') $html .= '<textarea class="form-control cf-input" data-fid="' . $fid . '" rows="2">' . htmlspecialchars($val, ENT_QUOTES, 'UTF-8') . '</textarea>';
			elseif ($f['type'] === 'select') {
				$html .= '<select class="form-control cf-input" data-fid="' . $fid . '"><option value="">-- Select --</option>';
				foreach (array_filter(array_map('trim', explode(',', (string)$f['options_text']))) as $opt) $html .= '<option value="' . htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') . '"' . ($val === $opt ? ' selected' : '') . '>' . htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') . '</option>';
				$html .= '</select>';
			} elseif ($f['type'] === 'checkbox') $html .= '<div class="checkbox"><label><input type="checkbox" class="cf-input" data-fid="' . $fid . '" value="Yes"' . ($val === 'Yes' ? ' checked' : '') . '/> ' . htmlspecialchars((string)$f['placeholder'] ?: 'Yes', ENT_QUOTES, 'UTF-8') . '</label></div>';
			else $html .= '<input type="' . ($f['type'] === 'date' ? 'date' : 'text') . '" class="form-control cf-input" data-fid="' . $fid . '" value="' . htmlspecialchars($val, ENT_QUOTES, 'UTF-8') . '" placeholder="' . htmlspecialchars((string)$f['placeholder'], ENT_QUOTES, 'UTF-8') . '"/>';
			$html .= '</div>';
		}
		$html .= '<div id="cf-save-status" class="small text-muted"></div></div></div>';

		$html .= '<script type="text/javascript">(function(){ var cfTimer=null; function syncCf(){ var box=document.getElementById("checkoutfields-box"); if(!box) return; var params=[]; box.querySelectorAll(".cf-input").forEach(function(el){ var v=(el.type==="checkbox")?(el.checked?"Yes":"No"):el.value; params.push("vals["+el.dataset.fid+"]="+encodeURIComponent(v)); }); fetch(' . json_encode($saveUrl) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:params.join("&")}).then(function(){ var st=document.getElementById("cf-save-status"); if(st) st.textContent="Saved to order session."; }); } if(!window._cfBound){ window._cfBound=true; document.addEventListener("change", function(e){ if(e.target && e.target.classList && e.target.classList.contains("cf-input")) syncCf(); }); document.addEventListener("input", function(e){ if(e.target && e.target.classList && e.target.classList.contains("cf-input")){ clearTimeout(cfTimer); cfTimer=setTimeout(syncCf, 180); } }); } })();</script>';

		if (($pos = stripos($output, '<div class="buttons')) !== false) $output = substr_replace($output, $html, $pos, 0);
		else $output .= $html;
	}

	public function saveSession(): void {
		$vals = (array)($this->request->post['vals'] ?? array());
		$clean = array();
		foreach ($vals as $fid => $v) $clean[(int)$fid] = trim(html_entity_decode((string)$v, ENT_QUOTES, 'UTF-8'));
		$this->session->data['checkoutfields_values'] = $clean;
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(array('success' => true)));
	}

	public function saveOrder(&$route, &$args): void {
		$orderId = (int)($args[0] ?? 0);
		$vals = (array)($this->session->data['checkoutfields_values'] ?? array());
		if ($orderId <= 0 || !$vals) return;
		$fields = $this->db->query("SELECT `field_id`, `label` FROM `" . DB_PREFIX . "checkoutfields_field`")->rows;
		$labels = array();
		foreach ($fields as $f) $labels[(int)$f['field_id']] = (string)$f['label'];
		if ($this->db->query("SELECT `value_id` FROM `" . DB_PREFIX . "checkoutfields_order` WHERE `order_id` = '" . $orderId . "' LIMIT 1")->row) return;
		foreach ($vals as $fid => $v) {
			if (trim((string)$v) === '') continue;
			$this->db->query("INSERT INTO `" . DB_PREFIX . "checkoutfields_order` SET `order_id` = '" . $orderId . "', `field_id` = '" . (int)$fid . "', `field_label` = '" . $this->db->escape($labels[(int)$fid] ?? ('Field #' . $fid)) . "', `field_value` = '" . $this->db->escape((string)$v) . "', `date_added` = NOW()");
		}
		unset($this->session->data['checkoutfields_values']);
	}

	public function customerOrder(&$route, &$data, &$output): void {
		$orderId = (int)($data['order_id'] ?? ($this->request->get['order_id'] ?? 0));
		if ($orderId <= 0) return;
		$rows = $this->db->query("SELECT * FROM `" . DB_PREFIX . "checkoutfields_order` WHERE `order_id` = '" . $orderId . "' ORDER BY `value_id` ASC")->rows;
		if (!$rows) return;
		$card = '<div class="panel panel-default"><div class="panel-heading"><h3 class="panel-title"><i class="fa fa-list"></i> Additional Order Attributes</h3></div><table class="table table-bordered"><tbody>';
		foreach ($rows as $r) $card .= '<tr><th style="width:35%;">' . htmlspecialchars((string)$r['field_label'], ENT_QUOTES, 'UTF-8') . '</th><td>' . nl2br(htmlspecialchars((string)$r['field_value'], ENT_QUOTES, 'UTF-8')) . '</td></tr>';
		$card .= '</tbody></table></div>';
		$output .= $card;
	}
}
