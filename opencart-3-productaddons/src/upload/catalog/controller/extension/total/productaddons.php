<?php
/**
 * ProductAddons Catalog Controller for OpenCart 3.0.x.
 */
class ControllerExtensionTotalProductaddons extends Controller {
	public function productView(&$route, &$data, &$output): void {
		if (!(int)$this->config->get('total_productaddons_status')) return;
		$productId = (int)($data['product_id'] ?? ($this->request->get['product_id'] ?? 0));
		if ($productId <= 0) return;
		$addons = $this->db->query("SELECT * FROM `" . DB_PREFIX . "productaddons_addon` WHERE `status` = '1' AND (`product_id` = '0' OR `product_id` = '" . $productId . "') ORDER BY `sort_order` ASC, `addon_id` ASC")->rows;
		if (!$addons) return;
		$heading = trim((string)$this->config->get('total_productaddons_heading')) ?: 'Custom Product Options & Setup Add-Ons';
		$saved = (array)($this->session->data['productaddons_cart'][$productId] ?? array());
		$saveUrl = html_entity_decode($this->url->link('extension/total/productaddons/saveSelection', '', true), ENT_QUOTES, 'UTF-8');

		$box = '<div id="productaddons-box" class="panel panel-warning" style="margin:15px 0;"><div class="panel-heading"><strong><i class="fa fa-magic"></i> ' . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . '</strong></div><div class="panel-body">';
		foreach ($addons as $a) {
			$aid = (int)$a['addon_id']; $dep = (int)$a['depends_on_id']; $val = (string)($saved[$aid] ?? '');
			$hide = ($dep > 0 && empty($saved[$dep])) ? ' style="display:none;"' : '';
			$box .= '<div class="form-group pa-row" data-aid="' . $aid . '" data-dep="' . $dep . '"' . $hide . '>';
			if ($a['type'] === 'checkbox') $box .= '<div class="checkbox"><label><input type="checkbox" class="pa-input" data-aid="' . $aid . '" value="Yes"' . ($val === 'Yes' || $val === '1' ? ' checked' : '') . '/> <strong>' . htmlspecialchars((string)$a['title'], ENT_QUOTES, 'UTF-8') . '</strong></label></div>';
			elseif ($a['type'] === 'select') {
				$box .= '<label>' . htmlspecialchars((string)$a['title'], ENT_QUOTES, 'UTF-8') . '</label><select class="form-control pa-input" data-aid="' . $aid . '"><option value="">-- Optional --</option>';
				foreach (array_filter(array_map('trim', explode(',', (string)$a['options_text']))) as $opt) $box .= '<option value="' . htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') . '"' . ($val === $opt ? ' selected' : '') . '>' . htmlspecialchars($opt, ENT_QUOTES, 'UTF-8') . '</option>';
				$box .= '</select>';
			} else $box .= '<label>' . htmlspecialchars((string)$a['title'], ENT_QUOTES, 'UTF-8') . '</label><input type="text" class="form-control pa-input" data-aid="' . $aid . '" value="' . htmlspecialchars($val, ENT_QUOTES, 'UTF-8') . '" placeholder="Enter customization details"/>';
			$box .= '</div>';
		}
		$box .= '<div id="pa-fee-status" class="small text-muted"></div></div></div>';

		$box .= '<script type="text/javascript">(function(){ var box=document.getElementById("productaddons-box"); if(!box) return; function evalDeps(){ box.querySelectorAll(".pa-row").forEach(function(r){ var d=parseInt(r.dataset.dep||"0",10); if(d<=0) return; var parent=box.querySelector(".pa-input[data-aid=\""+d+"\"]"); var show=parent && (parent.type==="checkbox"?parent.checked:(parent.value!=="")); r.style.display=show?"block":"none"; }); } var paTimer=null; function savePa(){ evalDeps(); var p=["product_id=' . $productId . '"]; box.querySelectorAll(".pa-input").forEach(function(el){ var v=(el.type==="checkbox")?(el.checked?"Yes":""):el.value; p.push("addons["+el.dataset.aid+"]="+encodeURIComponent(v)); }); fetch(' . json_encode($saveUrl) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:p.join("&")}).then(function(r){return r.json();}).then(function(j){ var st=document.getElementById("pa-fee-status"); if(st && j.message) st.textContent=j.message; }); } evalDeps(); box.addEventListener("change", savePa); box.addEventListener("input", function(){ clearTimeout(paTimer); paTimer=setTimeout(savePa, 150); }); })();</script>';

		if (preg_match('/<div[^>]*id=["\']product["\'][^>]*>/i', $output, $m, PREG_OFFSET_CAPTURE)) {
			$output = substr_replace($output, $box, $m[0][1] + strlen($m[0][0]), 0);
		} else {
			$output .= $box;
		}
	}

	public function saveSelection(): void {
		$pid = (int)($this->request->post['product_id'] ?? 0);
		$addons = (array)($this->request->post['addons'] ?? array());
		if ($pid > 0) {
			$clean = array();
			foreach ($addons as $aid => $val) { $v = trim(html_entity_decode((string)$val, ENT_QUOTES, 'UTF-8')); if ($v !== '') $clean[(int)$aid] = $v; }
			$this->session->data['productaddons_cart'][$pid] = $clean;
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(array('success' => true, 'message' => 'Custom add-ons saved to order session.')));
	}

	public function saveOrder(&$route, &$args): void {
		$orderId = (int)($args[0] ?? 0);
		$rows = (array)($this->session->data['productaddons_pending'] ?? array());
		if ($orderId <= 0 || !$rows) return;
		if ($this->db->query("SELECT `order_addon_id` FROM `" . DB_PREFIX . "productaddons_order` WHERE `order_id` = '" . $orderId . "' LIMIT 1")->row) return;
		foreach ($rows as $r) $this->db->query("INSERT INTO `" . DB_PREFIX . "productaddons_order` SET `order_id` = '" . $orderId . "', `product_id` = '" . (int)$r['product_id'] . "', `title` = '" . $this->db->escape((string)$r['title']) . "', `entered_value` = '" . $this->db->escape((string)$r['entered_value']) . "', `fee_mode` = '" . $this->db->escape((string)$r['fee_mode']) . "', `calculated_fee` = '" . (float)$r['calculated_fee'] . "', `date_added` = NOW()");
		unset($this->session->data['productaddons_cart'], $this->session->data['productaddons_pending']);
	}
}
