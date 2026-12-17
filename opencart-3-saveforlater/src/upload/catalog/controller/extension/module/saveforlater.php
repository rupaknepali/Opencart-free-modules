<?php
/**
 * SaveForLater Catalog Controller for OpenCart 3.0.x.
 */
class ControllerExtensionModuleSaveforlater extends Controller {
	private function ensureTable(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "saveforlater_item` (
			`saved_id` int(11) NOT NULL AUTO_INCREMENT,
			`customer_id` int(11) NOT NULL DEFAULT '0',
			`session_id` varchar(64) NOT NULL DEFAULT '',
			`store_id` int(11) NOT NULL DEFAULT '0',
			`product_id` int(11) NOT NULL,
			`quantity` int(11) NOT NULL DEFAULT '1',
			`option_json` text NOT NULL,
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`saved_id`),
			KEY `cust_sess` (`customer_id`, `session_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	private function isAllowed(): bool {
		if (!(int)$this->config->get('module_saveforlater_status')) {
			return false;
		}
		if (!(int)$this->config->get('module_saveforlater_guests') && !$this->customer->isLogged()) {
			return false;
		}
		return true;
	}

	private function ownerWhere(): string {
		$storeId = (int)$this->config->get('config_store_id');
		$custId = $this->customer->isLogged() ? (int)$this->customer->getId() : 0;
		$sessId = $this->db->escape((string)$this->session->getId());
		if ($custId > 0) {
			return "`store_id` = '" . $storeId . "' AND (`customer_id` = '" . $custId . "' OR (`customer_id` = '0' AND `session_id` = '" . $sessId . "'))";
		}
		return "`store_id` = '" . $storeId . "' AND `customer_id` = '0' AND `session_id` = '" . $sessId . "'";
	}

	private function buildShelf(): string {
		$this->ensureTable();
		$langId = (int)$this->config->get('config_language_id');
		$rows = $this->db->query("SELECT s.*, p.price, p.tax_class_id, p.image, p.model, pd.name
			FROM `" . DB_PREFIX . "saveforlater_item` s
			INNER JOIN `" . DB_PREFIX . "product` p ON (p.product_id = s.product_id AND p.status = '1')
			INNER JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "')
			WHERE " . $this->ownerWhere() . "
			ORDER BY s.saved_id DESC")->rows;

		$this->load->model('tool/image');
		$heading = trim((string)$this->config->get('module_saveforlater_heading'));
		if ($heading === '') {
			$heading = 'Saved for Later';
		}

		$saveUrl = html_entity_decode($this->url->link('extension/module/saveforlater/save', '', true), ENT_QUOTES, 'UTF-8');
		$moveUrl = html_entity_decode($this->url->link('extension/module/saveforlater/move', '', true), ENT_QUOTES, 'UTF-8');
		$removeUrl = html_entity_decode($this->url->link('extension/module/saveforlater/remove', '', true), ENT_QUOTES, 'UTF-8');

		$shelf = '<div id="saveforlater-shelf" class="panel panel-default" style="margin-top:20px;">'
			. '<div class="panel-heading"><strong><i class="fa fa-bookmark"></i> ' . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . '</strong> <span class="badge pull-right">' . count($rows) . '</span></div>'
			. '<div class="panel-body">';

		if ($rows) {
			$shelf .= '<div class="table-responsive"><table class="table table-striped"><tbody>';
			foreach ($rows as $r) {
				$img = !empty($r['image']) && is_file(DIR_IMAGE . $r['image']) ? $this->model_tool_image->resize($r['image'], 64, 64) : '';
				$priceNum = $this->tax->calculate((float)$r['price'], (int)$r['tax_class_id'], $this->config->get('config_tax'));
				$priceTxt = $this->currency->format($priceNum, $this->session->data['currency']);
				$href = $this->url->link('product/product', 'product_id=' . (int)$r['product_id'], true);
				$shelf .= '<tr>'
					. '<td style="width:72px;">' . ($img ? '<img src="' . htmlspecialchars($img, ENT_QUOTES, 'UTF-8') . '" class="img-thumbnail" alt=""/>' : '') . '</td>'
					. '<td><a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '"><strong>' . htmlspecialchars((string)$r['name'], ENT_QUOTES, 'UTF-8') . '</strong></a><br><small class="text-muted">' . htmlspecialchars((string)$r['model'], ENT_QUOTES, 'UTF-8') . ' &times; ' . (int)$r['quantity'] . '</small></td>'
					. '<td class="text-right"><strong>' . htmlspecialchars($priceTxt, ENT_QUOTES, 'UTF-8') . '</strong></td>'
					. '<td class="text-right" style="white-space:nowrap;">'
					. '<button type="button" class="btn btn-sm btn-success btn-sfl-move" data-saved-id="' . (int)$r['saved_id'] . '"><i class="fa fa-cart-plus"></i> Move to Cart</button> '
					. '<button type="button" class="btn btn-sm btn-danger btn-sfl-remove" data-saved-id="' . (int)$r['saved_id'] . '"><i class="fa fa-trash"></i></button>'
					. '</td></tr>';
			}
			$shelf .= '</tbody></table></div>';
		} else {
			$shelf .= '<p class="text-muted" style="margin:0;">No items saved for later yet.</p>';
		}
		$shelf .= '</div></div>';

		$shelf .= '<script type="text/javascript">(function(){'
			. 'var inputs=document.querySelectorAll("#checkout-cart input[name^=\"quantity[\"]");'
			. 'inputs.forEach(function(inp){ var m=inp.name.match(/quantity\\[(\\d+)\\]/); if(!m) return; var td=inp.closest("td"); if(!td || td.querySelector(".btn-sfl-save")) return; var b=document.createElement("button"); b.type="button"; b.className="btn btn-default btn-xs btn-sfl-save"; b.style.marginTop="5px"; b.innerHTML="<i class=\"fa fa-bookmark\"></i> Save for Later"; b.dataset.cartId=m[1]; td.appendChild(b); });'
			. 'if(!window._sflBound){ window._sflBound=true; document.addEventListener("click", function(e){'
			. 'var sb=e.target.closest(".btn-sfl-save"); if(sb){ e.preventDefault(); fetch(' . json_encode($saveUrl) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:"cart_id="+encodeURIComponent(sb.dataset.cartId)}).then(function(r){return r.json();}).then(function(j){ if(j.success) location.reload(); }); }'
			. 'var mb=e.target.closest(".btn-sfl-move"); if(mb){ e.preventDefault(); fetch(' . json_encode($moveUrl) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:"saved_id="+encodeURIComponent(mb.dataset.savedId)}).then(function(r){return r.json();}).then(function(j){ if(j.success) location.reload(); }); }'
			. 'var rb=e.target.closest(".btn-sfl-remove"); if(rb){ e.preventDefault(); fetch(' . json_encode($removeUrl) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:"saved_id="+encodeURIComponent(rb.dataset.savedId)}).then(function(r){return r.json();}).then(function(j){ if(j.success) location.reload(); }); }'
			. '}); }'
			. '})();</script>';

		return $shelf;
	}

	public function cartView(&$route, &$data, &$output): void {
		if (!$this->isAllowed()) {
			return;
		}
		$shelf = $this->buildShelf();
		if (strpos($output, '<div class="buttons') !== false) {
			$output = preg_replace('/(<div class="buttons)/i', $shelf . '$1', $output, 1);
		} else {
			$output .= $shelf;
		}
	}

	public function emptyCartView(&$route, &$data, &$output): void {
		if (!$this->isAllowed() || ($this->request->get['route'] ?? '') !== 'checkout/cart') {
			return;
		}
		$shelf = $this->buildShelf();
		$output = preg_replace('/(<div class="buttons)/i', $shelf . '$1', $output, 1);
	}

	public function save(): void {
		$this->ensureTable();
		$json = array();
		if (!$this->isAllowed()) {
			$json['error'] = 'Disabled';
		} else {
			$cartId = (int)($this->request->post['cart_id'] ?? 0);
			$sessId = $this->db->escape((string)$this->session->getId());
			$custId = $this->customer->isLogged() ? (int)$this->customer->getId() : 0;
			$cartRow = $this->db->query("SELECT * FROM `" . DB_PREFIX . "cart` WHERE `cart_id` = '" . $cartId . "' AND (`customer_id` = '" . $custId . "' OR `session_id` = '" . $sessId . "') LIMIT 1")->row;
			if ($cartRow) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "saveforlater_item` SET
					`customer_id` = '" . $custId . "',
					`session_id` = '" . $sessId . "',
					`store_id` = '" . (int)$this->config->get('config_store_id') . "',
					`product_id` = '" . (int)$cartRow['product_id'] . "',
					`quantity` = '" . max(1, (int)$cartRow['quantity']) . "',
					`option_json` = '" . $this->db->escape((string)$cartRow['option']) . "',
					`date_added` = NOW()");
				$this->cart->remove($cartId);
				$json['success'] = true;
			} else {
				$json['error'] = 'Not found';
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function move(): void {
		$this->ensureTable();
		$json = array();
		$savedId = (int)($this->request->post['saved_id'] ?? 0);
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "saveforlater_item` WHERE `saved_id` = '" . $savedId . "' AND " . $this->ownerWhere() . " LIMIT 1")->row;
		if ($row) {
			$option = json_decode((string)$row['option_json'], true);
			if (!is_array($option)) {
				$option = array();
			}
			$this->cart->add((int)$row['product_id'], max(1, (int)$row['quantity']), $option);
			$this->db->query("DELETE FROM `" . DB_PREFIX . "saveforlater_item` WHERE `saved_id` = '" . $savedId . "'");
			$json['success'] = true;
		} else {
			$json['error'] = 'Not found';
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function remove(): void {
		$this->ensureTable();
		$savedId = (int)($this->request->post['saved_id'] ?? 0);
		$this->db->query("DELETE FROM `" . DB_PREFIX . "saveforlater_item` WHERE `saved_id` = '" . $savedId . "' AND " . $this->ownerWhere());
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(array('success' => true)));
	}
}
