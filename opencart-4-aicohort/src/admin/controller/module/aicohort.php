<?php
namespace Opencart\Admin\Controller\Extension\Aicohort\Module;
/**
 * Admin Controller for AICohort: retention heatmap, gateway SKU ranking & recompute trigger.
 */
class Aicohort extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/aicohort/module/aicohort';

	private array $defaults = [
		'module_aicohort_status'  => 0,
		'module_aicohort_mode'    => 'local',
		'module_aicohort_api_key' => ''
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_aicohort_module_aicohort;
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
		$data['recompute_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.recompute', $token));
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_aicohort');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['has_api_key'] = trim((string)$data['module_aicohort_api_key']) !== '';
		$data['module_aicohort_api_key'] = '';
		$data['cohorts'] = $this->model()->getCohorts();
		$data['gateways'] = $this->model()->getGateways(12);
		$data['executive_note'] = $data['cohorts'][0]['ai_note'] ?? 'Click Recompute Cohorts to analyze buyer retention.';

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
			$existing = $this->model_setting_setting->getSetting('module_aicohort');
			$postedKey = trim(html_entity_decode((string)($post['module_aicohort_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aicohort_api_key'] ?? '');
			$mode = (string)($post['module_aicohort_mode'] ?? 'local');
			if (!in_array($mode, ['local', 'openai', 'gemini'], true)) {
				$mode = 'local';
			}
			$this->model_setting_setting->editSetting('module_aicohort', [
				'module_aicohort_status'  => (int)!empty($post['module_aicohort_status']),
				'module_aicohort_mode'    => $mode,
				'module_aicohort_api_key' => $apiKey
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function recompute(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$res = $this->model()->recomputeCohorts();
			$json['success'] = "Computed {$res['cohorts']} cohort(s), {$res['buyers']} unique buyers, and {$res['gateways']} gateway SKUs.";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->model()->recomputeCohorts();
	}

	public function uninstall(): void {}
}
