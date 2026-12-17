<?php
namespace Opencart\Catalog\Controller\Extension\Saveforlater\Module;
/**
 * SaveForLater Catalog Controller: renders Saved Shelf on cart_list and handles
 * save / moveToCart / remove JSON endpoints without touching core cart files.
 */
class Saveforlater extends \Opencart\System\Engine\Controller {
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

	private function getSavedItems(): array {
		$this->ensureTable();
		$langId = (int)$this->config->get('config_language_id');
		$rows = $this->db->query("SELECT s.*, p.price, p.tax_class_id, p.image, p.model, pd.name
			FROM `" . DB_PREFIX . "saveforlater_item` s
			INNER JOIN `" . DB_PREFIX . "product` p ON (p.product_id = s.product_id AND p.status = '1')
			INNER JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "')
			WHERE " . $this->ownerWhere() . "
			ORDER BY s.saved_id DESC")->rows;

		$this->load->model('tool/image');
		$items = [];
		foreach ($rows as $r) {
			$img = !empty($r['image']) && is_file(DIR_IMAGE . $r['image'])
				? $this->model_tool_image->resize($r['image'], 64, 64)
				: '';
			$priceNum = $this->tax->calculate((float)$r['price'], (int)$r['tax_class_id'], $this->config->get('config_tax'));
			$items[] = [
				'saved_id'   => (int)$r['saved_id'],
				'product_id' => (int)$r['product_id'],
				'name'       => (string)$r['name'],
				'model'      => (string)$r['model'],
				'quantity'   => (int)$r['quantity'],
				'thumb'      => $img,
				'price'      => $this->currency->format($priceNum, $this->session->data['currency']),
				'href'       => $this->url->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . (int)$r['product_id'])
			];
		}
		return $items;
	}

	public function cartList(string &$route, array &$args, mixed &$output): void {
		if (!$this->isAllowed()) {
			return;
		}
		$saved = $this->getSavedItems();
		$heading = trim((string)$this->config->get('module_saveforlater_heading'));
		if ($heading === '') {
			$heading = 'Saved for Later';
		}

		$langParam = 'language=' . $this->config->get('config_language');
		$saveUrl = $this->url->link('extension/saveforlater/module/saveforlater.save', $langParam, true);
		$moveUrl = $this->url->link('extension/saveforlater/module/saveforlater.move', $langParam, true);
		$removeUrl = $this->url->link('extension/saveforlater/module/saveforlater.remove', $langParam, true);
		$listUrl = $this->url->link('checkout/cart.list', $langParam, true);

		$shelf = '<div id="saveforlater-shelf" class="card mt-4 mb-3">';
		$shelf .= '<div class="card-header d-flex justify-content-between align-items-center"><span><i class="fa-solid fa-bookmark me-2"></i><strong>' . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . '</strong></span><span class="badge bg-secondary">' . count($saved) . '</span></div>';
		$shelf .= '<div class="card-body">';
		if ($saved) {
			$shelf .= '<div class="table-responsive"><table class="table align-middle mb-0"><tbody>';
			foreach ($saved as $it) {
				$shelf .= '<tr>'
					. '<td style="width:72px;">' . ($it['thumb'] ? '<img src="' . htmlspecialchars($it['thumb'], ENT_QUOTES, 'UTF-8') . '" class="img-thumbnail" alt=""/>' : '') . '</td>'
					. '<td><a href="' . htmlspecialchars($it['href'], ENT_QUOTES, 'UTF-8') . '" class="fw-semibold text-decoration-none">' . htmlspecialchars($it['name'], ENT_QUOTES, 'UTF-8') . '</a><br><small class="text-muted">' . htmlspecialchars($it['model'], ENT_QUOTES, 'UTF-8') . ' &times; ' . $it['quantity'] . '</small></td>'
					. '<td class="text-end fw-semibold">' . htmlspecialchars($it['price'], ENT_QUOTES, 'UTF-8') . '</td>'
					. '<td class="text-end" style="white-space:nowrap;">'
					. '<button type="button" class="btn btn-sm btn-success me-1 btn-sfl-move" data-saved-id="' . $it['saved_id'] . '"><i class="fa-solid fa-cart-plus me-1"></i>Move to Cart</button>'
					. '<button type="button" class="btn btn-sm btn-outline-danger btn-sfl-remove" data-saved-id="' . $it['saved_id'] . '"><i class="fa-solid fa-trash"></i></button>'
					. '</td></tr>';
			}
			$shelf .= '</tbody></table></div>';
		} else {
			$shelf .= '<p class="text-muted mb-0">No items saved for later. Use the <strong>Save for Later</strong> button next to any cart item to bookmark it here.</p>';
		}
		$shelf .= '</div></div>';

		$script = '<script type="text/javascript">(function(){'
			. 'function reloadCart(){ var t=document.getElementById("shopping-cart"); if(t && window.jQuery){ jQuery(t).load(' . json_encode(str_replace('&amp;', '&', $listUrl)) . '); } else { location.reload(); } }'
			. 'function addBtns(){ var inputs=document.querySelectorAll("#output-cart input[name=\"key\"]"); inputs.forEach(function(inp){ var form=inp.closest("form"); if(!form || form.querySelector(".btn-sfl-save")) return; var b=document.createElement("button"); b.type="button"; b.className="btn btn-outline-secondary btn-sm mt-1 btn-sfl-save"; b.innerHTML="<i class=\"fa-solid fa-bookmark me-1\"></i>Save for Later"; b.dataset.cartId=inp.value; form.appendChild(b); }); }'
			. 'addBtns();'
			. 'if(!window._sflBound){ window._sflBound=true; document.addEventListener("click", function(e){'
			. 'var sb=e.target.closest(".btn-sfl-save"); if(sb){ e.preventDefault(); fetch(' . json_encode(str_replace('&amp;', '&', $saveUrl)) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:"cart_id="+encodeURIComponent(sb.dataset.cartId)}).then(function(r){return r.json();}).then(function(j){ if(j.success) reloadCart(); }); }'
			. 'var mb=e.target.closest(".btn-sfl-move"); if(mb){ e.preventDefault(); fetch(' . json_encode(str_replace('&amp;', '&', $moveUrl)) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:"saved_id="+encodeURIComponent(mb.dataset.savedId)}).then(function(r){return r.json();}).then(function(j){ if(j.success) reloadCart(); }); }'
			. 'var rb=e.target.closest(".btn-sfl-remove"); if(rb){ e.preventDefault(); fetch(' . json_encode(str_replace('&amp;', '&', $removeUrl)) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:"saved_id="+encodeURIComponent(rb.dataset.savedId)}).then(function(r){return r.json();}).then(function(j){ if(j.success) reloadCart(); }); }'
			. '}); }'
			. '})();</script>';

		$output .= $shelf . $script;
	}

	public function save(): void {
		$this->ensureTable();
		$json = [];
		if (!$this->isAllowed()) {
			$json['error'] = 'Save for Later is currently disabled.';
		} else {
			$cartId = (int)($this->request->post['cart_id'] ?? 0);
			$sessId = $this->db->escape((string)$this->session->getId());
			$custId = $this->customer->isLogged() ? (int)$this->customer->getId() : 0;
			$cartRow = $this->db->query("SELECT * FROM `" . DB_PREFIX . "cart` WHERE `cart_id` = '" . $cartId . "' AND (`customer_id` = '" . $custId . "' OR `session_id` = '" . $sessId . "') LIMIT 1")->row;
			if (!$cartRow) {
				$json['error'] = 'Cart item not found.';
			} else {
				$max = max(1, (int)$this->config->get('module_saveforlater_max_items'));
				$cntRow = $this->db->query("SELECT COUNT(*) AS cnt FROM `" . DB_PREFIX . "saveforlater_item` WHERE " . $this->ownerWhere())->row;
				if ((int)($cntRow['cnt'] ?? 0) >= $max) {
					$json['error'] = 'Saved shelf limit reached.';
				} else {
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
				}
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function move(): void {
		$this->ensureTable();
		$json = [];
		$savedId = (int)($this->request->post['saved_id'] ?? 0);
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "saveforlater_item` WHERE `saved_id` = '" . $savedId . "' AND " . $this->ownerWhere() . " LIMIT 1")->row;
		if (!$row) {
			$json['error'] = 'Saved item not found.';
		} else {
			$option = json_decode((string)$row['option_json'], true);
			if (!is_array($option)) {
				$option = [];
			}
			$this->cart->add((int)$row['product_id'], max(1, (int)$row['quantity']), $option);
			$this->db->query("DELETE FROM `" . DB_PREFIX . "saveforlater_item` WHERE `saved_id` = '" . $savedId . "'");
			$json['success'] = true;
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function remove(): void {
		$this->ensureTable();
		$savedId = (int)($this->request->post['saved_id'] ?? 0);
		$this->db->query("DELETE FROM `" . DB_PREFIX . "saveforlater_item` WHERE `saved_id` = '" . $savedId . "' AND " . $this->ownerWhere());
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(['success' => true]));
	}
}
