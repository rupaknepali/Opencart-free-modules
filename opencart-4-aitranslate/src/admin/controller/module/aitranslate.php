<?php
namespace Opencart\Admin\Controller\Extension\Aitranslate\Module;
/**
 * Admin Controller for AITranslate: single/batch catalog translation, target language selection & auto-translate hook.
 */
class Aitranslate extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/aitranslate/module/aitranslate';

	private array $defaults = [
		'module_aitranslate_status'         => 0,
		'module_aitranslate_mode'           => 'local',
		'module_aitranslate_api_key'        => '',
		'module_aitranslate_default_target' => 'es-es',
		'module_aitranslate_auto_on_save'   => 0
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_aitranslate_module_aitranslate;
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
		$data['run_one_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.runOne', $token));
		$data['run_batch_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.runBatch', $token));
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_aitranslate');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['has_api_key'] = trim((string)$data['module_aitranslate_api_key']) !== '';
		$data['module_aitranslate_api_key'] = '';
		$data['languages'] = $this->model()->getLanguages();
		$data['products'] = $this->model()->getProductsList();
		$data['logs'] = $this->model()->getLogs(20);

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
			$existing = $this->model_setting_setting->getSetting('module_aitranslate');
			$postedKey = trim(html_entity_decode((string)($post['module_aitranslate_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aitranslate_api_key'] ?? '');
			$mode = (string)($post['module_aitranslate_mode'] ?? 'local');
			if (!in_array($mode, ['local', 'openai', 'gemini'], true)) {
				$mode = 'local';
			}
			$this->model_setting_setting->editSetting('module_aitranslate', [
				'module_aitranslate_status'         => (int)!empty($post['module_aitranslate_status']),
				'module_aitranslate_mode'           => $mode,
				'module_aitranslate_api_key'        => $apiKey,
				'module_aitranslate_default_target' => preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($post['module_aitranslate_default_target'] ?? 'es-es')) ?: 'es-es',
				'module_aitranslate_auto_on_save'   => (int)!empty($post['module_aitranslate_auto_on_save'])
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function runOne(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$pid = (int)($this->request->post['product_id'] ?? 0);
			$target = trim((string)($this->request->post['target_lang'] ?? 'es-es'));
			$mode = (string)$this->config->get('module_aitranslate_mode') ?: 'local';
			$key = (string)$this->config->get('module_aitranslate_api_key');
			$res = $this->model()->translateProduct($pid, $target, $mode, $key);
			if (!empty($res['error'])) $json['error'] = $res['error'];
			else $json['success'] = "Translated '{$res['name']}' into {$target} (" . ($res['written'] ? 'saved to DB' : 'preview logged — add language in System > Localisation to write live rows') . ').';
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function runBatch(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$target = trim((string)($this->request->post['target_lang'] ?? 'es-es'));
			$mode = (string)$this->config->get('module_aitranslate_mode') ?: 'local';
			$key = (string)$this->config->get('module_aitranslate_api_key');
			$cnt = $this->model()->batchTranslateMissing($target, $mode, $key, 10);
			$json['success'] = "Translated {$cnt} product(s) toward '{$target}'.";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function onProductSave(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('module_aitranslate_status') || !(int)$this->config->get('module_aitranslate_auto_on_save')) {
			return;
		}
		$pid = isset($args[0]) && is_numeric($args[0]) ? (int)$args[0] : (int)$output;
		if ($pid <= 0) {
			return;
		}
		$target = (string)$this->config->get('module_aitranslate_default_target') ?: 'es-es';
		$mode = (string)$this->config->get('module_aitranslate_mode') ?: 'local';
		$key = (string)$this->config->get('module_aitranslate_api_key');
		$this->model()->translateProduct($pid, $target, $mode, $key);
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		foreach ($this->events() as $code => $ev) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent([
				'code'        => $code,
				'description' => 'AITranslate product save hook',
				'trigger'     => $ev[0],
				'action'      => $ev[1],
				'status'      => 1,
				'sort_order'  => 6
			]);
		}
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}

	private function events(): array {
		return [
			'aitranslate_add'  => ['admin/model/catalog/product.addProduct/after', 'extension/aitranslate/module/aitranslate.onProductSave'],
			'aitranslate_edit' => ['admin/model/catalog/product.editProduct/after', 'extension/aitranslate/module/aitranslate.onProductSave']
		];
	}
}
