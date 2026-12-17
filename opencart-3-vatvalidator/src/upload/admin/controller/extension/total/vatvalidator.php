<?php
/**
 * VatValidator Admin Controller for OpenCart 3.0.x.
 */
class ControllerExtensionTotalVatvalidator extends Controller {
	private $route = 'extension/total/vatvalidator';

	private $defaults = array(
		'total_vatvalidator_status'       => 0,
		'total_vatvalidator_home_country' => 'IE',
		'total_vatvalidator_live_vies'    => 1,
		'total_vatvalidator_strict_vies'  => 0,
		'total_vatvalidator_exempt_rate'  => 0,
		'total_vatvalidator_sort_order'   => 7
	);

	private function model() {
		$this->load->model($this->route);
		return $this->model_extension_total_vatvalidator;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$this->load->model('setting/setting');

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->user->hasPermission('modify', $this->route)) {
			$post = $this->request->post;
			$this->model_setting_setting->editSetting('total_vatvalidator', array(
				'total_vatvalidator_status'       => (int)!empty($post['total_vatvalidator_status']),
				'total_vatvalidator_home_country' => strtoupper(preg_replace('/[^A-Z]/i', '', (string)($post['total_vatvalidator_home_country'] ?? ''))),
				'total_vatvalidator_live_vies'    => (int)!empty($post['total_vatvalidator_live_vies']),
				'total_vatvalidator_strict_vies'  => (int)!empty($post['total_vatvalidator_strict_vies']),
				'total_vatvalidator_exempt_rate'  => max(0, min(50, (float)($post['total_vatvalidator_exempt_rate'] ?? 0))),
				'total_vatvalidator_sort_order'   => (int)($post['total_vatvalidator_sort_order'] ?? 7)
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link($this->route, $token, true));
		}

		$data['success'] = $this->session->data['success'] ?? '';
		unset($this->session->data['success']);

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=total', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token, true))
		);

		$data['action'] = $this->url->link($this->route, $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=total', true);
		$data['order_link_base'] = $this->url->link('sale/order/info', $token, true);

		$saved = $this->model_setting_setting->getSetting('total_vatvalidator');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}

		$data['eu_countries'] = array(
			'' => '-- Exempt All EU Including Domestic --',
			'AT' => 'Austria (AT)', 'BE' => 'Belgium (BE)', 'BG' => 'Bulgaria (BG)', 'HR' => 'Croatia (HR)',
			'CY' => 'Cyprus (CY)', 'CZ' => 'Czechia (CZ)', 'DK' => 'Denmark (DK)', 'EE' => 'Estonia (EE)',
			'FI' => 'Finland (FI)', 'FR' => 'France (FR)', 'DE' => 'Germany (DE)', 'EL' => 'Greece (EL)',
			'HU' => 'Hungary (HU)', 'IE' => 'Ireland (IE)', 'IT' => 'Italy (IT)', 'LV' => 'Latvia (LV)',
			'LT' => 'Lithuania (LT)', 'LU' => 'Luxembourg (LU)', 'MT' => 'Malta (MT)', 'NL' => 'Netherlands (NL)',
			'PL' => 'Poland (PL)', 'PT' => 'Portugal (PT)', 'RO' => 'Romania (RO)', 'SK' => 'Slovakia (SK)',
			'SI' => 'Slovenia (SI)', 'ES' => 'Spain (ES)', 'SE' => 'Sweden (SE)'
		);
		$data['orders'] = $this->model()->getValidatedOrders(100);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function adminOrderView(&$route, &$data, &$output): void {
		$orderId = (int)($data['order_id'] ?? ($this->request->get['order_id'] ?? 0));
		if ($orderId <= 0) {
			return;
		}
		$this->model()->ensureTables();
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "vatvalidator_order` WHERE `order_id` = '" . $orderId . "' LIMIT 1")->row;
		if (!$row) {
			return;
		}
		$badge = '<div class="panel panel-info"><div class="panel-heading"><h3 class="panel-title"><i class="fa fa-shield"></i> Verified EU Business VAT ID</h3></div>'
			. '<div class="panel-body"><strong>VAT Number:</strong> <code>' . htmlspecialchars((string)$row['vat_number'], ENT_QUOTES, 'UTF-8') . '</code>'
			. ' &bull; <strong>Mode:</strong> ' . htmlspecialchars((string)$row['validation_mode'], ENT_QUOTES, 'UTF-8')
			. '</div></div>';
		$output .= $badge;
	}

	private function events(): array {
		return array(
			'vatvalidator_cart'        => array('catalog/view/checkout/cart/after', 'extension/total/vatvalidator/widget'),
			'vatvalidator_checkout'    => array('catalog/view/checkout/confirm/after', 'extension/total/vatvalidator/widget'),
			'vatvalidator_order_save'  => array('catalog/model/checkout/order/addOrderHistory/before', 'extension/total/vatvalidator/saveOrder'),
			'vatvalidator_cust_order'  => array('catalog/view/account/order_info/after', 'extension/total/vatvalidator/customerOrder'),
			'vatvalidator_admin_order' => array('admin/view/sale/order_info/after', 'extension/total/vatvalidator/adminOrderView')
		);
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		foreach ($this->events() as $code => $pair) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent($code, $pair[0], $pair[1]);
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
