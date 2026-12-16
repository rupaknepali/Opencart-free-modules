<?php
/**
 * AmazonAffiliate for OpenCart 3.0.5.1: storefront Buy on Amazon button,
 * outbound click logger, and cron price sync endpoint.
 */
class ControllerExtensionModuleAmazonaffiliate extends Controller {
	private $route = 'extension/module/amazonaffiliate';

	private function model() {
		$this->load->model($this->route);

		return $this->model_extension_module_amazonaffiliate;
	}

	private function settings(int $store_id): array {
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_amazonaffiliate', $store_id);
		if (!$saved && $store_id > 0) {
			$saved = $this->model_setting_setting->getSetting('module_amazonaffiliate', 0);
		}

		$defaults = array(
			'module_amazonaffiliate_status'        => 0,
			'module_amazonaffiliate_region'        => 'na',
			'module_amazonaffiliate_marketplace'   => 'www.amazon.com',
			'module_amazonaffiliate_client_id'     => '',
			'module_amazonaffiliate_client_secret' => '',
			'module_amazonaffiliate_partner_tag'   => '',
			'module_amazonaffiliate_markup'        => 0,
			'module_amazonaffiliate_replace_cart'  => 1,
			'module_amazonaffiliate_cron_key'      => '',
			'module_amazonaffiliate_text'          => array()
		);

		$out = array();
		foreach ($defaults as $k => $v) {
			$out[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}

		return $out;
	}

	/**
	 * Event: catalog/view/common/footer/after
	 */
	public function renderButton(&$route, &$args, &$output): void {
		if (($this->request->get['route'] ?? '') !== 'product/product') {
			return;
		}

		$product_id = (int)($this->request->get['product_id'] ?? 0);
		if ($product_id <= 0) {
			return;
		}

		$store_id = (int)$this->config->get('config_store_id');
		$settings = $this->settings($store_id);
		if (empty($settings['module_amazonaffiliate_status'])) {
			return;
		}

		$row = $this->model()->getByProductId($store_id, $product_id);
		if (!$row) {
			return;
		}

		$lid = (int)$this->config->get('config_language_id');
		$texts = (array)$settings['module_amazonaffiliate_text'];
		$t = $texts[$lid] ?? (reset($texts) ?: array());

		$data = array(
			'go_url'       => html_entity_decode($this->url->link($this->route . '/go', 'product_id=' . $product_id, true), ENT_QUOTES, 'UTF-8'),
			'label'        => trim((string)($t['button_label'] ?? 'Buy on Amazon')) ?: 'Buy on Amazon',
			'disclosure'   => trim((string)($t['disclosure'] ?? 'As an Amazon Associate I earn from qualifying purchases.')),
			'replace_cart' => !empty($settings['module_amazonaffiliate_replace_cart'])
		);

		$snippet = $this->load->view('extension/module/amazonaffiliate_button', $data);
		if (stripos($output, '</body>') !== false) {
			$output = preg_replace('/<\/body>/i', $snippet . '</body>', $output, 1);
		} else {
			$output .= $snippet;
		}
	}

	public function go(): void {
		$product_id = (int)($this->request->get['product_id'] ?? 0);
		$store_id = (int)$this->config->get('config_store_id');
		$row = $product_id > 0 ? $this->model()->getByProductId($store_id, $product_id) : array();

		if (!empty($row['associate_url'])) {
			$this->model()->incrementClick((int)$row['amazon_id']);
			$this->response->redirect(html_entity_decode((string)$row['associate_url'], ENT_QUOTES, 'UTF-8'), 302);
			return;
		}

		$this->response->redirect($this->url->link('common/home', '', true));
	}

	public function cron(): void {
		$store_id = max(0, (int)($this->request->get['store_id'] ?? $this->config->get('config_store_id')));
		$key = (string)($this->request->get['key'] ?? '');
		$settings = $this->settings($store_id);

		$json = array('updated' => 0);
		if (empty($settings['module_amazonaffiliate_status'])) {
			$json['error'] = 'AmazonAffiliate is disabled.';
		} elseif ($settings['module_amazonaffiliate_cron_key'] === '' || !hash_equals((string)$settings['module_amazonaffiliate_cron_key'], $key)) {
			$json['error'] = 'Invalid cron key.';
		} else {
			$json = $this->model()->syncPrices($store_id, $settings);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
