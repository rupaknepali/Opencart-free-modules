<?php
namespace Opencart\Admin\Controller\Extension\Lowestprice\Module;
/**
 * Lowest Price in the Last 30 Days (EU Omnibus): shows the lowest price of the last 30 days before a discount
 * next to the special price, from a daily price history.
 */
class Lowestprice extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/lowestprice/module/lowestprice';

	private array $defaults = [
		'module_lowestprice_status' => 0,
		'module_lowestprice_days'   => 30,
		'module_lowestprice_list'   => 1,
		'module_lowestprice_short'  => 'regular',
		'module_lowestprice_text'   => []
	];

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns '' for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_lowestprice');

		$data = [];

		foreach ($this->defaults as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		return $data;
	}

	public function index(): void {
		$this->load->language($this->route);

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$data += $this->setting();

		$this->load->model('localisation/language');

		$data['languages'] = $this->model_localisation_language->getLanguages();

		// The report: products on special now, for the default customer group, and the price the note will show.
		$this->load->model('extension/lowestprice/module/lowestprice');

		$days = max(1, (int)$data['module_lowestprice_days']);
		$group = (int)$this->config->get('config_customer_group_id');
		$currency = $this->config->get('config_currency');

		$data['specials'] = [];

		foreach ($this->model_extension_lowestprice_module_lowestprice->getSpecials($group) as $result) {
			$prior = $this->model_extension_lowestprice_module_lowestprice->getPrior((int)$result['product_id'], $group, (float)$result['special'], $days);

			if ($prior) {
				$shown = $this->currency->format($prior['price'], $currency);
			} elseif ($data['module_lowestprice_short'] == 'regular') {
				$shown = $this->currency->format((float)$result['price'], $currency) . ' ' . $this->language->get('text_regular_used');
			} else {
				$shown = $this->language->get('text_hidden');
			}

			$data['specials'][] = [
				'name'    => $result['name'],
				'price'   => $this->currency->format((float)$result['price'], $currency),
				'special' => $this->currency->format((float)$result['special'], $currency),
				'start'   => $prior ? date($this->language->get('date_format_short'), strtotime($prior['start'])) : $this->language->get('text_unknown'),
				'shown'   => $shown,
				'edit'    => $this->url->link('catalog/product.form', $token . '&product_id=' . $result['product_id'])
			];
		}

		$history = $this->model_extension_lowestprice_module_lowestprice->getHistoryInfo();

		$data['text_history'] = sprintf($this->language->get('text_history'), (int)$history['total'], $history['since'] ? date($this->language->get('date_format_short'), strtotime($history['since'])) : '-');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function save(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$days = (int)($this->request->post['module_lowestprice_days'] ?? 0);

		if ($days < 1 || $days > 365) {
			$json['error']['days'] = $this->language->get('error_days');
		}

		if (!$json) {
			$text = [];

			foreach ((array)($this->request->post['module_lowestprice_text'] ?? []) as $language_id => $value) {
				$text[(int)$language_id] = mb_substr(trim((string)$value), 0, 255);
			}

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_lowestprice', [
				'module_lowestprice_status' => (int)!empty($this->request->post['module_lowestprice_status']),
				'module_lowestprice_days'   => $days,
				'module_lowestprice_list'   => (int)!empty($this->request->post['module_lowestprice_list']),
				'module_lowestprice_short'  => ($this->request->post['module_lowestprice_short'] ?? '') == 'hide' ? 'hide' : 'regular',
				'module_lowestprice_text'   => $text
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * admin/model/catalog/product.addProduct/after and .editProduct/after: record the new price right away,
	 * so a price change made today counts from today.
	 */
	public function productSave(string &$route, array &$args, mixed &$output): void {
		$product_id = str_ends_with($route, 'addProduct') ? (int)$output : (int)($args[0] ?? 0);

		if ($product_id) {
			$this->load->model('extension/lowestprice/module/lowestprice');

			$this->model_extension_lowestprice_module_lowestprice->snapshot($product_id);
		}
	}

	public function install(): void {
		$this->load->model('extension/lowestprice/module/lowestprice');

		$this->model_extension_lowestprice_module_lowestprice->install();
		$this->model_extension_lowestprice_module_lowestprice->snapshot();

		$this->load->model('setting/event');

		$this->uninstallEvents();

		$events = [
			['lowestprice_product', 'Lowest Price: note on the product page', 'catalog/view/product/product/after', 'extension/lowestprice/module/lowestprice.product'],
			['lowestprice_thumb', 'Lowest Price: note in product lists', 'catalog/view/product/thumb/after', 'extension/lowestprice/module/lowestprice.thumb'],
			['lowestprice_add', 'Lowest Price: record the price of a new product', 'admin/model/catalog/product.addProduct/after', $this->route . '.productSave'],
			['lowestprice_edit', 'Lowest Price: record the price of an edited product', 'admin/model/catalog/product.editProduct/after', $this->route . '.productSave']
		];

		foreach ($events as $event) {
			$this->model_setting_event->addEvent(['code' => $event[0], 'description' => $event[1], 'trigger' => $event[2], 'action' => $event[3], 'status' => 1, 'sort_order' => 0]);
		}
	}

	public function uninstall(): void {
		$this->load->model('extension/lowestprice/module/lowestprice');

		$this->model_extension_lowestprice_module_lowestprice->uninstall();

		$this->load->model('setting/event');

		$this->uninstallEvents();
	}

	private function uninstallEvents(): void {
		foreach (['lowestprice_product', 'lowestprice_thumb', 'lowestprice_add', 'lowestprice_edit'] as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}
