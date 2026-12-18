<?php
namespace Opencart\Admin\Controller\Extension\Aimarketingcopy\Module;
/**
 * Admin Controller for AIMarketingCopy: SKU selector, tone & campaign copy generator.
 */
class Aimarketingcopy extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/aimarketingcopy/module/aimarketingcopy';

	private array $defaults = [
		'module_aimarketingcopy_status'  => 0,
		'module_aimarketingcopy_mode'    => 'local',
		'module_aimarketingcopy_api_key' => ''
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_aimarketingcopy_module_aimarketingcopy;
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
		$data['generate_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.generate', $token));
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_aimarketingcopy');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['has_api_key'] = trim((string)$data['module_aimarketingcopy_api_key']) !== '';
		$data['module_aimarketingcopy_api_key'] = '';
		$data['products'] = $this->model()->getActiveProducts(60);
		$data['latest'] = $this->model()->getLatestDraft();
		$data['drafts'] = $this->model()->getDrafts(15);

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
			$existing = $this->model_setting_setting->getSetting('module_aimarketingcopy');
			$postedKey = trim(html_entity_decode((string)($post['module_aimarketingcopy_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aimarketingcopy_api_key'] ?? '');
			$mode = (string)($post['module_aimarketingcopy_mode'] ?? 'local');
			if (!in_array($mode, ['local', 'openai', 'gemini'], true)) {
				$mode = 'local';
			}
			$this->model_setting_setting->editSetting('module_aimarketingcopy', [
				'module_aimarketingcopy_status'  => (int)!empty($post['module_aimarketingcopy_status']),
				'module_aimarketingcopy_mode'    => $mode,
				'module_aimarketingcopy_api_key' => $apiKey
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function generate(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$pid = (int)($this->request->post['product_id'] ?? 0);
			$tone = (string)($this->request->post['tone'] ?? 'benefit');
			if ($pid <= 0) {
				$json['error'] = 'Select a product first.';
			} else {
				$d = $this->model()->generateKit($pid, $tone);
				$json['success'] = 'Generated Launch Kit #' . (int)($d['draft_id'] ?? 0) . ' for ' . ($d['product_name'] ?? 'product') . '.';
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->model()->ensureTables();
	}

	public function uninstall(): void {}
}
