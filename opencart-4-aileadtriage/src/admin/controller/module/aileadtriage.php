<?php
namespace Opencart\Admin\Controller\Extension\Aileadtriage\Module;
/**
 * Admin Controller for AILeadTriage: lead queue, intent breakdown & draft replies.
 */
class Aileadtriage extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/aileadtriage/module/aileadtriage';

	private array $defaults = [
		'module_aileadtriage_status'  => 0,
		'module_aileadtriage_mode'    => 'local',
		'module_aileadtriage_api_key' => ''
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_aileadtriage_module_aileadtriage;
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
		$data['review_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.review', $token));
		$data['contact_url'] = HTTP_CATALOG . 'index.php?route=information/contact';
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_aileadtriage');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['has_api_key'] = trim((string)$data['module_aileadtriage_api_key']) !== '';
		$data['module_aileadtriage_api_key'] = '';
		$data['summary'] = $this->model()->getSummary();
		$data['leads'] = $this->model()->getLeads(25);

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
			$existing = $this->model_setting_setting->getSetting('module_aileadtriage');
			$postedKey = trim(html_entity_decode((string)($post['module_aileadtriage_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aileadtriage_api_key'] ?? '');
			$mode = (string)($post['module_aileadtriage_mode'] ?? 'local');
			if (!in_array($mode, ['local', 'openai', 'gemini'], true)) {
				$mode = 'local';
			}
			$this->model_setting_setting->editSetting('module_aileadtriage', [
				'module_aileadtriage_status'  => (int)!empty($post['module_aileadtriage_status']),
				'module_aileadtriage_mode'    => $mode,
				'module_aileadtriage_api_key' => $apiKey
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function review(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$id = (int)($this->request->post['lead_id'] ?? 0);
			if ($id > 0) $this->model()->markReviewed($id);
			$json['success'] = 'Marked lead #' . $id . ' as REVIEWED.';
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aileadtriage_contact_capture');
		$this->model_setting_event->addEvent([
			'code' => 'aileadtriage_contact_capture', 'description' => 'Classify Contact Us inquiries & draft AI replies',
			'trigger' => 'catalog/controller/information/contact.send/before', 'action' => $this->route . '.onContactSubmit',
			'status' => 1, 'sort_order' => 1
		]);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aileadtriage_contact_capture');
	}
}
