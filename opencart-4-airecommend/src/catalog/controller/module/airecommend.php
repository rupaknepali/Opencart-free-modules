<?php
namespace Opencart\Catalog\Controller\Extension\Airecommend\Module;
/**
 * Catalog Controller for AIRecommend: PDP getRelated augmentation & Cart cross-sell shelf.
 */
class Airecommend extends \Opencart\System\Engine\Controller {
	public function onGetRelated(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('module_airecommend_status') || !(int)$this->config->get('module_airecommend_show_pdp')) {
			return;
		}
		$pid = (int)($args[0] ?? 0);
		if ($pid <= 0 || !is_array($output)) {
			return;
		}
		$tbl = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "airecommend_pair'")->row;
		if (!$tbl) {
			return;
		}
		$limit = max(1, min(12, (int)$this->config->get('module_airecommend_limit') ?: 4));
		if (count($output) >= $limit) {
			return;
		}
		$rows = $this->db->query("SELECT ap.rec_product_id
			FROM `" . DB_PREFIX . "airecommend_pair` ap
			INNER JOIN `" . DB_PREFIX . "product` p ON (p.product_id = ap.rec_product_id AND p.status = '1' AND p.quantity > 0)
			WHERE ap.product_id = '" . $pid . "'
			ORDER BY ap.score DESC LIMIT " . $limit)->rows;
		if (!$rows) {
			return;
		}
		$this->load->model('catalog/product');
		foreach ($rows as $r) {
			$rid = (int)$r['rec_product_id'];
			if ($rid > 0 && $rid !== $pid && !isset($output[$rid]) && count($output) < $limit) {
				$prod = $this->model_catalog_product->getProduct($rid);
				if ($prod) {
					$output[$rid] = $prod;
				}
			}
		}
	}

	public function onCartView(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('module_airecommend_status') || !(int)$this->config->get('module_airecommend_show_cart')) {
			return;
		}
		if (!$this->cart->hasProducts()) {
			return;
		}
		$tbl = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "airecommend_pair'")->row;
		if (!$tbl) {
			return;
		}
		$cartIds = [];
		foreach ($this->cart->getProducts() as $cp) {
			$cartIds[(int)$cp['product_id']] = true;
		}
		if (!$cartIds) {
			return;
		}
		$inIds = implode(',', array_keys($cartIds));
		$limit = max(1, min(8, (int)$this->config->get('module_airecommend_limit') ?: 4));
		$langId = (int)$this->config->get('config_language_id');
		$rows = $this->db->query("SELECT ap.rec_product_id, MAX(ap.score) AS max_score, MAX(ap.reason) AS reason, pd.name, p.price, p.image
			FROM `" . DB_PREFIX . "airecommend_pair` ap
			INNER JOIN `" . DB_PREFIX . "product` p ON (p.product_id = ap.rec_product_id AND p.status = '1' AND p.quantity > 0)
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "')
			WHERE ap.product_id IN (" . $inIds . ") AND ap.rec_product_id NOT IN (" . $inIds . ")
			GROUP BY ap.rec_product_id
			ORDER BY max_score DESC LIMIT " . $limit)->rows;
		if (!$rows) {
			return;
		}

		$this->load->model('tool/image');
		$heading = trim((string)$this->config->get('module_airecommend_cart_heading')) ?: 'Frequently Bought Together (AI Picks)';
		$addUrl = str_replace('&amp;', '&', $this->url->link('checkout/cart.add', 'language=' . $this->config->get('config_language')));
		$cards = '';
		foreach ($rows as $r) {
			$cleanName = html_entity_decode((string)$r['name'], ENT_QUOTES, 'UTF-8');
			$href = $this->url->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . (int)$r['rec_product_id']);
			$thumb = $r['image'] ? $this->model_tool_image->resize($r['image'], 140, 140) : $this->model_tool_image->resize('placeholder.png', 140, 140);
			$priceTxt = $this->currency->format((float)$r['price'], $this->session->data['currency']);
			$cards .= '<div class="col"><div class="card h-100 border-info">'
				. '<a href="' . $href . '"><img src="' . $thumb . '" class="card-img-top p-2" style="max-height:110px;object-fit:contain;" alt="' . htmlspecialchars($cleanName, ENT_QUOTES, 'UTF-8') . '"/></a>'
				. '<div class="card-body d-flex flex-column p-2">'
				. '<div class="small fw-semibold"><a href="' . $href . '" class="text-decoration-none">' . htmlspecialchars($cleanName, ENT_QUOTES, 'UTF-8') . '</a></div>'
				. '<div class="text-muted" style="font-size:11px;">' . htmlspecialchars((string)$r['reason'], ENT_QUOTES, 'UTF-8') . '</div>'
				. '<div class="mt-auto pt-2 d-flex justify-content-between align-items-center">'
				. '<strong>' . htmlspecialchars($priceTxt, ENT_QUOTES, 'UTF-8') . '</strong>'
				. '<button type="button" class="btn btn-sm btn-outline-primary air-add-btn" data-pid="' . (int)$r['rec_product_id'] . '"><i class="fa-solid fa-plus"></i> Add</button>'
				. '</div></div></div></div>';
		}

		$shelf = '<div id="airecommend-cart-shelf" class="card my-3 border-info">'
			. '<div class="card-header bg-info text-white"><i class="fa-solid fa-sparkles me-2"></i><strong>' . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . '</strong></div>'
			. '<div class="card-body"><div class="row row-cols-2 row-cols-md-4 g-2">' . $cards . '</div></div></div>'
			. '<script type="text/javascript">(function(){ if(window._airCartBound) return; window._airCartBound=true; document.addEventListener("click", function(e){ var b=e.target.closest(".air-add-btn"); if(!b) return; b.disabled=true; fetch(' . json_encode($addUrl) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:"product_id="+encodeURIComponent(b.dataset.pid)+"&quantity=1"}).then(function(){ location.reload(); }); }); })();</script>';

		$output .= $shelf;
	}
}
