<?php
namespace Opencart\Admin\Controller\Extension\Aireviews\Module;
/**
 * Admin Controller for AIReviews: multi-provider review summarization & moderation audit.
 */
class Aireviews extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/aireviews/module/aireviews';

	private array $defaults = [
		'module_aireviews_status'  => 0,
		'module_aireviews_mode'    => 'local',
		'module_aireviews_api_key' => '',
		'module_aireviews_heading' => 'AI Customer Review Summary'
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_aireviews_module_aireviews;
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
		$data['run_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.summarize', $token));
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_aireviews');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['has_api_key'] = trim((string)$data['module_aireviews_api_key']) !== '';
		$data['module_aireviews_api_key'] = '';
		$data['summaries'] = $this->model()->getSummaries();
		$data['audit'] = $this->model()->getSpamAudit(15);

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
			$existing = $this->model_setting_setting->getSetting('module_aireviews');
			$postedKey = trim(html_entity_decode((string)($post['module_aireviews_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aireviews_api_key'] ?? '');
			$mode = (string)($post['module_aireviews_mode'] ?? 'local');
			if (!in_array($mode, ['local', 'openai', 'gemini'], true)) {
				$mode = 'local';
			}
			$this->model_setting_setting->editSetting('module_aireviews', [
				'module_aireviews_status'  => (int)!empty($post['module_aireviews_status']),
				'module_aireviews_mode'    => $mode,
				'module_aireviews_api_key' => $apiKey,
				'module_aireviews_heading' => trim(html_entity_decode((string)($post['module_aireviews_heading'] ?? 'AI Customer Review Summary'), ENT_QUOTES, 'UTF-8'))
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function summarize(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$mode = (string)$this->config->get('module_aireviews_mode') ?: 'local';
			$key = (string)$this->config->get('module_aireviews_api_key');
			$cnt = $this->model()->summarizeAll($mode, $key);
			$json['success'] = "Summarized reviews for {$cnt} product(s).";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aireviews_pdp');
		$this->model_setting_event->addEvent([
			'code'        => 'aireviews_pdp',
			'description' => 'AIReviews storefront review summary card hook',
			'trigger'     => 'catalog/view/product/product/after',
			'action'      => 'extension/aireviews/module/aireviews.injectSummary',
			'status'      => 1,
			'sort_order'  => 5
		]);
		$this->model()->summarizeAll('local', '');
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aireviews_pdp');
	}
}
