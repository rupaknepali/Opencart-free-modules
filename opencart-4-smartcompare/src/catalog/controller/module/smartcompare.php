<?php
namespace Opencart\Catalog\Controller\Extension\Smartcompare\Module;
/**
 * Smart Compare: a floating compare tray on every page, and "highlight differences" /
 * "show only differences" on the core comparison page. It reads and changes the same
 * session list that core product/compare uses, so core buttons and pages keep working.
 */
class Smartcompare extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/smartcompare/module/smartcompare';

	private function enabled(): bool {
		return (bool)$this->config->get('module_smartcompare_status');
	}

	private function lang(): string {
		return 'language=' . $this->config->get('config_language');
	}

	/**
	 * The products in the visitor's comparison, oldest first (core keeps at most 4).
	 */
	private function items(): array {
		$this->load->model('catalog/product');
		$this->load->model('tool/image');

		$items = [];

		foreach ((array)($this->session->data['compare'] ?? []) as $product_id) {
			$product = $this->model_catalog_product->getProduct((int)$product_id);

			if (!$product) {
				continue;
			}

			$image = $product['image'] && is_file(DIR_IMAGE . html_entity_decode($product['image'], ENT_QUOTES, 'UTF-8')) ? $product['image'] : 'placeholder.png';

			$items[] = [
				'product_id' => (int)$product['product_id'],
				'name'       => html_entity_decode($product['name'], ENT_QUOTES, 'UTF-8'),
				'thumb'      => $this->model_tool_image->resize(html_entity_decode($image, ENT_QUOTES, 'UTF-8'), 80, 80),
				'href'       => html_entity_decode($this->url->link('product/product', $this->lang() . '&product_id=' . (int)$product['product_id']), ENT_QUOTES, 'UTF-8')
			];
		}

		return $items;
	}

	private function json(): void {
		$this->load->language($this->route);

		$items = $this->items();

		$json = [
			'items'   => $items,
			'count'   => count($items),
			'max'     => 4,
			'compare' => html_entity_decode($this->url->link('product/compare', $this->lang()), ENT_QUOTES, 'UTF-8'),
			'title'   => sprintf($this->language->get('text_tray_title'), count($items), 4)
		];

		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('Cache-Control: no-store');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * GET: the tray contents as JSON.
	 */
	public function tray(): void {
		if (!$this->enabled()) {
			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode(['items' => [], 'count' => 0]));

			return;
		}

		$this->json();
	}

	/**
	 * POST product_id: remove one product. POST clear=1: empty the comparison.
	 */
	public function remove(): void {
		if ($this->enabled() && $this->request->server['REQUEST_METHOD'] == 'POST') {
			if (!empty($this->request->post['clear'])) {
				$this->session->data['compare'] = [];
			} else {
				$product_id = (int)($this->request->post['product_id'] ?? 0);

				$this->session->data['compare'] = array_values(array_filter((array)($this->session->data['compare'] ?? []), fn($id) => (int)$id !== $product_id));
			}
		}

		$this->json();
	}

	/**
	 * Event: catalog/view/common/footer/after. Adds the tray markup, styles and script before </body>.
	 */
	public function footer(string &$route, array &$args, string &$output): void {
		if (!$this->enabled() || !$this->config->get('module_smartcompare_tray')) {
			return;
		}

		// The comparison page already shows everything; a tray there would only repeat it.
		if (($this->request->get['route'] ?? '') == 'product/compare') {
			return;
		}

		$this->load->language($this->route, 'smartcompare');

		$data['position'] = $this->config->get('module_smartcompare_position') == 'right' ? 'right' : 'left';
		$data['config'] = json_encode([
			'tray'   => html_entity_decode($this->url->link($this->route . '.tray', $this->lang()), ENT_QUOTES, 'UTF-8'),
			'remove' => html_entity_decode($this->url->link($this->route . '.remove', $this->lang()), ENT_QUOTES, 'UTF-8'),
			'items'  => $this->items(),
			'labels' => [
				'title'   => $this->language->get('smartcompare_text_tray_title'),
				'compare' => $this->language->get('smartcompare_text_compare_now'),
				'clear'   => $this->language->get('smartcompare_text_clear'),
				'remove'  => $this->language->get('smartcompare_text_remove'),
				'add_one' => $this->language->get('smartcompare_text_add_one'),
				'toggle'  => $this->language->get('smartcompare_text_toggle')
			],
			'compare' => html_entity_decode($this->url->link('product/compare', $this->lang()), ENT_QUOTES, 'UTF-8')
		], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		$html = $this->load->view($this->route . '_tray', $data);

		$pos = strripos($output, '</body>');

		$output = $pos === false ? $output . $html : substr_replace($output, $html, $pos, 0);
	}

	/**
	 * Event: catalog/view/product/compare/after. Adds the differences toolbar and makes the table scroll on phones.
	 */
	public function comparePage(string &$route, array &$args, string &$output): void {
		if (!$this->enabled() || !$this->config->get('module_smartcompare_differences') || count($args['products'] ?? []) < 2) {
			return;
		}

		$this->load->language($this->route, 'smartcompare');

		$data['highlight'] = (bool)$this->config->get('module_smartcompare_highlight');
		$data['only'] = $this->config->get('module_smartcompare_default_view') == 'differences';
		$data['text_highlight'] = $this->language->get('smartcompare_text_highlight');
		$data['text_only'] = $this->language->get('smartcompare_text_only');
		$data['text_same'] = $this->language->get('smartcompare_text_same');

		$toolbar = $this->load->view($this->route . '_page', $data);

		// Core prints the table without a scroll wrapper, so wide comparisons overflow on phones.
		$table = '<table class="table table-bordered">';
		$pos = strpos($output, $table);

		if ($pos !== false) {
			$output = substr_replace($output, $toolbar . '<div class="table-responsive sc-table">' . $table, $pos, strlen($table));

			$end = strpos($output, '</table>', $pos);

			if ($end !== false) {
				$output = substr_replace($output, '</table></div>', $end, strlen('</table>'));
			}
		}
	}
}
