<?php
class ControllerExtensionModuleAirecommend extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/airecommend');
		$this->load->model('extension/module/airecommend');
		$this->load->model('setting/setting');
		$this->model_extension_module_airecommend->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;
			$existing = $this->model_setting_setting->getSetting('module_airecommend');
			$postedKey = trim(html_entity_decode((string)($post['module_airecommend_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_airecommend_api_key'] ?? '');
			$mode = (string)($post['module_airecommend_mode'] ?? 'local');
			if (!in_array($mode, array('local', 'openai', 'gemini'), true)) $mode = 'local';

			$this->model_setting_setting->editSetting('module_airecommend', array(
				'module_airecommend_status'       => (int)!empty($post['module_airecommend_status']),
				'module_airecommend_mode'         => $mode,
				'module_airecommend_api_key'      => $apiKey,
				'module_airecommend_co_weight'    => max(0, min(100, (int)($post['module_airecommend_co_weight'] ?? 60))),
				'module_airecommend_limit'        => max(1, min(12, (int)($post['module_airecommend_limit'] ?? 4))),
				'module_airecommend_show_pdp'     => (int)!empty($post['module_airecommend_show_pdp']),
				'module_airecommend_show_cart'    => (int)!empty($post['module_airecommend_show_cart']),
				'module_airecommend_cart_heading' => trim(html_entity_decode((string)($post['module_airecommend_cart_heading'] ?? 'Frequently Bought Together (AI Picks)'), ENT_QUOTES, 'UTF-8'))
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('extension/module/airecommend', 'user_token=' . $this->session->data['user_token'], true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/airecommend', $token, true))
		);

		$saved = $this->model_setting_setting->getSetting('module_airecommend');
		$defaults = array(
			'module_airecommend_status' => 0, 'module_airecommend_mode' => 'local', 'module_airecommend_api_key' => '',
			'module_airecommend_co_weight' => 60, 'module_airecommend_limit' => 4,
			'module_airecommend_show_pdp' => 1, 'module_airecommend_show_cart' => 1,
			'module_airecommend_cart_heading' => 'Frequently Bought Together (AI Picks)'
		);
		foreach ($defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		$data['has_api_key'] = trim((string)$data['module_airecommend_api_key']) !== '';
		$data['module_airecommend_api_key'] = '';
		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? '';
		unset($this->session->data['success']);

		$data['action'] = $this->url->link('extension/module/airecommend', $token, true);
		$data['rebuild_url'] = html_entity_decode($this->url->link('extension/module/airecommend/rebuild', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['summary'] = $this->model_extension_module_airecommend->getSummary();
		$data['pairs'] = $this->model_extension_module_airecommend->getTopPairs(25);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/airecommend', $data));
	}

	public function rebuild() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/airecommend')) {
			$json['error'] = 'Permission denied.';
		} else {
			$this->load->model('extension/module/airecommend');
			$mode = (string)$this->config->get('module_airecommend_mode') ?: 'local';
			$key = (string)$this->config->get('module_airecommend_api_key');
			$w = ((int)($this->config->get('module_airecommend_co_weight') ?? 60)) / 100.0;
			$limit = max(1, min(12, (int)$this->config->get('module_airecommend_limit') ?: 4));
			$res = $this->model_extension_module_airecommend->rebuildMatrix($mode, $key, $w, $limit);
			$json['success'] = "Computed {$res['pairs']} recommendations across {$res['products']} products ({$res['copurchase_edges']} co-purchase links).";
			$json['pairs'] = $res['pairs'];
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/airecommend')) $this->error['warning'] = $this->language->get('error_permission');
		return !$this->error;
	}

	public function install() {
		$this->load->model('extension/module/airecommend');
		$this->load->model('setting/event');
		$this->model_extension_module_airecommend->ensureTables();
		foreach ($this->events() as $code => $ev) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent($code, $ev[0], $ev[1], 1, 2);
		}
		$this->model_extension_module_airecommend->rebuildMatrix('local', '', 0.6, 4);
	}

	public function uninstall() {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) $this->model_setting_event->deleteEventByCode($code);
	}

	private function events() {
		return array(
			'airecommend_pdp'  => array('catalog/model/catalog/product/getProductRelated/after', 'extension/module/airecommend/onGetRelated'),
			'airecommend_cart' => array('catalog/view/checkout/cart/after', 'extension/module/airecommend/onCartView')
		);
	}
}
