<?php
namespace Opencart\Admin\Controller\Extension\Vatvalidator\Total;
/**
 * VatValidator Admin Controller (Order Total extension type).
 */
class Vatvalidator extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/vatvalidator/total/vatvalidator';

	private array $defaults = [
		'total_vatvalidator_status'         => 0,
		'total_vatvalidator_home_country'   => 'IE',
		'total_vatvalidator_live_vies'      => 1,
		'total_vatvalidator_strict_vies'    => 0,
		'total_vatvalidator_exempt_rate'    => 0,
		'total_vatvalidator_sort_order'     => 7
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_vatvalidator_total_vatvalidator;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=total')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=total');
		$data['order_link_base'] = $this->url->link('sale/order.info', $token);

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('total_vatvalidator');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}

		$data['eu_countries'] = [
			'' => '-- Exempt All EU Including Domestic --',
			'AT' => 'Austria (AT)', 'BE' => 'Belgium (BE)', 'BG' => 'Bulgaria (BG)', 'HR' => 'Croatia (HR)',
			'CY' => 'Cyprus (CY)', 'CZ' => 'Czechia (CZ)', 'DK' => 'Denmark (DK)', 'EE' => 'Estonia (EE)',
			'FI' => 'Finland (FI)', 'FR' => 'France (FR)', 'DE' => 'Germany (DE)', 'EL' => 'Greece (EL)',
			'HU' => 'Hungary (HU)', 'IE' => 'Ireland (IE)', 'IT' => 'Italy (IT)', 'LV' => 'Latvia (LV)',
			'LT' => 'Lithuania (LT)', 'LU' => 'Luxembourg (LU)', 'MT' => 'Malta (MT)', 'NL' => 'Netherlands (NL)',
			'PL' => 'Poland (PL)', 'PT' => 'Portugal (PT)', 'RO' => 'Romania (RO)', 'SK' => 'Slovakia (SK)',
			'SI' => 'Slovenia (SI)', 'ES' => 'Spain (ES)', 'SE' => 'Sweden (SE)'
		];
		$data['orders'] = $this->model()->getValidatedOrders(100);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function save(): void {
		$this->load->language($this->route);
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$post = $this->request->post;
			$this->load->model('setting/setting');
			$this->model_setting_setting->editSetting('total_vatvalidator', [
				'total_vatvalidator_status'       => (int)!empty($post['total_vatvalidator_status']),
				'total_vatvalidator_home_country' => strtoupper(preg_replace('/[^A-Z]/i', '', (string)($post['total_vatvalidator_home_country'] ?? ''))),
				'total_vatvalidator_live_vies'    => (int)!empty($post['total_vatvalidator_live_vies']),
				'total_vatvalidator_strict_vies'  => (int)!empty($post['total_vatvalidator_strict_vies']),
				'total_vatvalidator_exempt_rate'  => max(0, min(50, (float)($post['total_vatvalidator_exempt_rate'] ?? 0))),
				'total_vatvalidator_sort_order'   => (int)($post['total_vatvalidator_sort_order'] ?? 7)
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function adminOrderView(string &$route, array &$args, mixed &$output): void {
		$orderId = (int)($args['order_id'] ?? ($this->request->get['order_id'] ?? 0));
		if ($orderId <= 0) {
			return;
		}
		$this->model()->ensureTables();
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "vatvalidator_order` WHERE `order_id` = '" . $orderId . "' LIMIT 1")->row;
		if (!$row) {
			return;
		}
		$badge = '<div class="card mb-3 border-info"><div class="card-header bg-info text-white"><i class="fa-solid fa-building-shield me-1"></i> Verified EU Business VAT ID</div>'
			. '<div class="card-body"><strong>VAT Number:</strong> <code>' . htmlspecialchars((string)$row['vat_number'], ENT_QUOTES, 'UTF-8') . '</code>'
			. ' &bull; <strong>Mode:</strong> ' . htmlspecialchars((string)$row['validation_mode'], ENT_QUOTES, 'UTF-8')
			. (!empty($row['company_name']) ? ' &bull; <strong>Company:</strong> ' . htmlspecialchars((string)$row['company_name'], ENT_QUOTES, 'UTF-8') : '')
			. '</div></div>';
		if (str_contains($output, '<div class="card mb-3">')) {
			$pos = strpos($output, '<div class="card mb-3">');
			$output = substr_replace($output, $badge, $pos, 0);
		} else {
			$output .= $badge;
		}
	}

	private function events(): array {
		return [
			'vatvalidator_cart'        => ['catalog/view/checkout/cart_list/after', 'extension/vatvalidator/total/vatvalidator.widget'],
			'vatvalidator_checkout'    => ['catalog/view/checkout/checkout/after', 'extension/vatvalidator/total/vatvalidator.widget'],
			'vatvalidator_order_save'  => ['catalog/model/checkout/order.addHistory/before', 'extension/vatvalidator/total/vatvalidator.saveOrder'],
			'vatvalidator_cust_order'  => ['catalog/view/account/order_info/after', 'extension/vatvalidator/total/vatvalidator.customerOrder'],
			'vatvalidator_admin_order' => ['admin/view/sale/order_info/after', 'extension/vatvalidator/total/vatvalidator.adminOrderView']
		];
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		foreach ($this->events() as $code => [$trigger, $action]) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent([
				'code'        => $code,
				'description' => 'VatValidator EU VIES Tax ID Validation',
				'trigger'     => $trigger,
				'action'      => $action,
				'status'      => 1,
				'sort_order'  => 5
			]);
		}
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('total_vatvalidator', $this->defaults);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}
