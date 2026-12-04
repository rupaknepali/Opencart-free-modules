<?php
namespace Opencart\Catalog\Controller\Extension\Postcodecheck\Module;
/**
 * Postcode Delivery Checker: a "Check delivery to your area" box on product pages.
 * The shopper types a postcode, the store checks it against the delivery areas in the
 * settings and answers with the message of the first matching area.
 */
class Postcodecheck extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/postcodecheck/module/postcodecheck';

	/**
	 * Event: catalog/view/product/product/after. Adds the box under the add to cart button.
	 */
	public function product(string &$route, array &$args, string &$output): void {
		if (!$this->config->get('module_postcodecheck_status') || !$this->config->get('module_postcodecheck_rules')) {
			return;
		}

		$product_id = (int)($this->request->get['product_id'] ?? 0);

		if ($this->config->get('module_postcodecheck_shipping_only')) {
			$this->load->model('catalog/product');

			$product = $this->model_catalog_product->getProduct($product_id);

			if (!$product || !$product['shipping']) {
				return;
			}
		}

		$this->load->language($this->route, 'postcodecheck');

		$data['title'] = $this->config->get('module_postcodecheck_title');
		$data['entry_postcode'] = $this->language->get('postcodecheck_entry_postcode');
		$data['button_check'] = $this->language->get('postcodecheck_button_check');
		$data['remember'] = (bool)$this->config->get('module_postcodecheck_remember');
		$data['url'] = html_entity_decode($this->url->link($this->route . '.check', 'language=' . $this->config->get('config_language')), ENT_QUOTES, 'UTF-8');
		$data['text_error'] = $this->language->get('postcodecheck_error_network');

		$output .= $this->load->view($this->route, $data);
	}

	/**
	 * POST postcode: returns {"success": true|false, "message": "..."} as JSON.
	 */
	public function check(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->config->get('module_postcodecheck_status')) {
			$json['error'] = $this->language->get('error_disabled');
		}

		$postcode = '';

		if (!$json) {
			// Request data arrives HTML-encoded. Keep letters, digits, spaces and dashes only.
			$postcode = html_entity_decode((string)($this->request->post['postcode'] ?? ''), ENT_QUOTES, 'UTF-8');
			$postcode = trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Za-z0-9 \-]/', '', $postcode)));
			$postcode = strtoupper(substr($postcode, 0, 12));

			if (strlen($this->normalize($postcode)) < 2) {
				$json['error'] = $this->language->get('error_postcode');
			}
		}

		if (!$json) {
			$rule = $this->match($postcode, (array)$this->config->get('module_postcodecheck_rules'));

			$json['success'] = $rule !== null;
			$json['postcode'] = $postcode;

			$message = $rule !== null ? $rule['message'] : (string)$this->config->get('module_postcodecheck_fail');

			// Settings are stored HTML-encoded; the box prints the message with textContent.
			$json['message'] = str_replace('{postcode}', $postcode, html_entity_decode($message, ENT_QUOTES, 'UTF-8'));
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Upper case, no spaces or dashes: "sw1a 1aa" and "SW1A1AA" are the same postcode.
	 */
	private function normalize(string $value): string {
		return strtoupper(preg_replace('/[\s\-]+/', '', $value));
	}

	/**
	 * The first rule whose list contains the postcode, or null.
	 *
	 * List entries: 10001 (exact), 10001-10099 (numeric range), 112* (prefix).
	 */
	private function match(string $postcode, array $rules): ?array {
		$code = $this->normalize($postcode);

		foreach ($rules as $rule) {
			$entries = preg_split('/[\s,;]*[,;\r\n]+[\s,;]*/', html_entity_decode((string)($rule['postcodes'] ?? ''), ENT_QUOTES, 'UTF-8'));

			foreach ($entries as $entry) {
				$entry = trim($entry);

				if ($entry === '') {
					continue;
				}

				if (preg_match('/^(\d+)\s*-\s*(\d+)$/', $entry, $range)) {
					// Compare as numbers, but only postcodes of the same length: 1005 is not inside 10001-10099.
					if (ctype_digit($code) && strlen($code) == strlen($range[1]) && (int)$code >= (int)$range[1] && (int)$code <= (int)$range[2]) {
						return $rule;
					}

					continue;
				}

				$entry = $this->normalize($entry);

				if (str_ends_with($entry, '*')) {
					if (str_starts_with($code, rtrim($entry, '*'))) {
						return $rule;
					}
				} elseif ($code === $entry) {
					return $rule;
				}
			}
		}

		return null;
	}
}
