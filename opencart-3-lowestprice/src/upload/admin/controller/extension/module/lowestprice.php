<?php
/**
 * Lowest Price in the Last 30 Days (EU Omnibus) for OpenCart 3: shows the lowest price of the last 30 days
 * before a discount next to the special price, from a daily price history.
 */
class ControllerExtensionModuleLowestprice extends Controller {
	private $error = array();

	private $defaults = array(
		'module_lowestprice_status' => 0,
		'module_lowestprice_days'   => 30,
		'module_lowestprice_list'   => 1,
		'module_lowestprice_short'  => 'regular',
		'module_lowestprice_text'   => array()
	);

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns null for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_lowestprice');

		$data = array();

		foreach ($this->defaults as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		return $data;
	}

	public function index(): void {
		$this->load->language('extension/module/lowestprice');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;

			$text = array();

			foreach (isset($post['module_lowestprice_text']) ? (array)$post['module_lowestprice_text'] : array() as $language_id => $value) {
				$text[(int)$language_id] = utf8_substr(trim((string)$value), 0, 255);
			}

			$this->model_setting_setting->editSetting('module_lowestprice', array(
				'module_lowestprice_status' => (int)!empty($post['module_lowestprice_status']),
				'module_lowestprice_days'   => (int)$post['module_lowestprice_days'],
				'module_lowestprice_list'   => (int)!empty($post['module_lowestprice_list']),
				'module_lowestprice_short'  => (isset($post['module_lowestprice_short']) && $post['module_lowestprice_short'] == 'hide') ? 'hide' : 'regular',
				'module_lowestprice_text'   => $text
			));

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/lowestprice', $token, true))
		);

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
		$data['error_days'] = isset($this->error['days']) ? $this->error['days'] : '';

		$data['action'] = $this->url->link('extension/module/lowestprice', $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		$data += $this->setting();

		// After a failed save, show what was entered.
		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			foreach (array_keys($this->defaults) as $key) {
				if (isset($this->request->post[$key])) {
					$data[$key] = $this->request->post[$key];
				}
			}
		}

		$this->load->model('localisation/language');

		$data['languages'] = $this->model_localisation_language->getLanguages();

		// The report: products on special now, for the default customer group, and the price the note will show.
		$this->load->model('extension/module/lowestprice');

		$days = max(1, (int)$data['module_lowestprice_days']);
		$group = (int)$this->config->get('config_customer_group_id');
		$currency = $this->config->get('config_currency');

		$data['specials'] = array();

		foreach ($this->model_extension_module_lowestprice->getSpecials($group) as $result) {
			$prior = $this->model_extension_module_lowestprice->getPrior((int)$result['product_id'], $group, (float)$result['special'], $days);

			if ($prior) {
				$shown = $this->currency->format($prior['price'], $currency);
			} elseif ($data['module_lowestprice_short'] == 'regular') {
				$shown = $this->currency->format((float)$result['price'], $currency) . ' ' . $this->language->get('text_regular_used');
			} else {
				$shown = $this->language->get('text_hidden');
			}

			$data['specials'][] = array(
				'name'    => $result['name'],
				'price'   => $this->currency->format((float)$result['price'], $currency),
				'special' => $this->currency->format((float)$result['special'], $currency),
				'start'   => $prior ? date($this->language->get('date_format_short'), strtotime($prior['start'])) : $this->language->get('text_unknown'),
				'shown'   => $shown,
				'edit'    => $this->url->link('catalog/product/edit', $token . '&product_id=' . $result['product_id'], true)
			);
		}

		$history = $this->model_extension_module_lowestprice->getHistoryInfo();

		$data['text_history'] = sprintf($this->language->get('text_history'), (int)$history['total'], $history['since'] ? date($this->language->get('date_format_short'), strtotime($history['since'])) : '-');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/lowestprice', $data));
	}

	protected function validate(): bool {
		if (!$this->user->hasPermission('modify', 'extension/module/lowestprice')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		$days = isset($this->request->post['module_lowestprice_days']) ? (string)$this->request->post['module_lowestprice_days'] : '';

		if (!preg_match('/^\d{1,3}$/', $days) || (int)$days < 1 || (int)$days > 365) {
			$this->error['days'] = $this->language->get('error_days');
		}

		if ($this->error && !isset($this->error['warning'])) {
			$this->error['warning'] = $this->language->get('error_warning');
		}

		return !$this->error;
	}

	public function install(): void {
		$this->load->model('extension/module/lowestprice');

		$this->model_extension_module_lowestprice->install();
		$this->model_extension_module_lowestprice->snapshot();

		$this->load->model('setting/event');

		$this->uninstallEvents();

		$this->model_setting_event->addEvent('lowestprice_product', 'catalog/view/product/product/after', 'extension/module/lowestprice/product');
		$this->model_setting_event->addEvent('lowestprice_list', 'catalog/view/product/*/after', 'extension/module/lowestprice/lists');
		$this->model_setting_event->addEvent('lowestprice_module', 'catalog/view/extension/module/*/after', 'extension/module/lowestprice/lists');
		$this->model_setting_event->addEvent('lowestprice_add', 'admin/model/catalog/product/addProduct/after', 'extension/event/lowestprice/productSave');
		$this->model_setting_event->addEvent('lowestprice_edit', 'admin/model/catalog/product/editProduct/after', 'extension/event/lowestprice/productSave');
	}

	public function uninstall(): void {
		$this->load->model('extension/module/lowestprice');

		$this->model_extension_module_lowestprice->uninstall();

		$this->load->model('setting/event');

		$this->uninstallEvents();
	}

	private function uninstallEvents(): void {
		foreach (array('lowestprice_product', 'lowestprice_list', 'lowestprice_module', 'lowestprice_add', 'lowestprice_edit') as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}
