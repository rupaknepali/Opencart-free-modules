<?php
namespace Opencart\Admin\Controller\Extension\Ainegotiator\Module;
/**
 * Admin Controller for AINegotiator: guardrails settings & accepted/countered offers table.
 */
class Ainegotiator extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/ainegotiator/module/ainegotiator';

	private array $defaults = [
		'module_ainegotiator_status'    => 0,
		'module_ainegotiator_max_disc'  => 15,
		'module_ainegotiator_min_price' => 50,
		'module_ainegotiator_valid_hrs' => 48,
		'module_ainegotiator_mode'      => 'local',
		'module_ainegotiator_api_key'   => ''
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_ainegotiator_module_ainegotiator;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_ainegotiator');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['has_api_key'] = trim((string)$data['module_ainegotiator_api_key']) !== '';
		$data['module_ainegotiator_api_key'] = '';
		$data['summary'] = $this->model()->getSummary();
		$data['offers'] = $this->model()->getOffers(25);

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
			$existing = $this->model_setting_setting->getSetting('module_ainegotiator');
			$postedKey = trim(html_entity_decode((string)($post['module_ainegotiator_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_ainegotiator_api_key'] ?? '');
			$mode = (string)($post['module_ainegotiator_mode'] ?? 'local');
			if (!in_array($mode, ['local', 'openai', 'gemini'], true)) {
				$mode = 'local';
			}
			$this->model_setting_setting->editSetting('module_ainegotiator', [
				'module_ainegotiator_status'    => (int)!empty($post['module_ainegotiator_status']),
				'module_ainegotiator_max_disc'  => max(1, min(60, (int)($post['module_ainegotiator_max_disc'] ?? 15))),
				'module_ainegotiator_min_price' => max(0, (float)($post['module_ainegotiator_min_price'] ?? 50)),
				'module_ainegotiator_valid_hrs' => max(1, min(720, (int)($post['module_ainegotiator_valid_hrs'] ?? 48))),
				'module_ainegotiator_mode'      => $mode,
				'module_ainegotiator_api_key'   => $apiKey
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('ainegotiator_pdp_box');
		$this->model_setting_event->addEvent([
			'code' => 'ainegotiator_pdp_box', 'description' => 'Inject Make an Offer negotiator widget on product pages',
			'trigger' => 'catalog/view/product/product/after', 'action' => $this->route . '.injectProductWidget',
			'status' => 1, 'sort_order' => 2
		]);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('ainegotiator_pdp_box');
	}
}
