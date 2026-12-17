<?php
namespace Opencart\Admin\Controller\Extension\Aisupportrag\Module;
/**
 * Admin Controller for Option A AI Support Agent (RAG): multi-provider config, KB sync, custom docs & logs.
 */
class Aisupportrag extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/aisupportrag/module/aisupportrag';

	private array $defaults = [
		'module_aisupportrag_status'         => 0,
		'module_aisupportrag_provider'       => 'offline',
		'module_aisupportrag_api_key'        => '',
		'module_aisupportrag_model'          => 'gpt-4o-mini',
		'module_aisupportrag_embedding_mode' => 'none',
		'module_aisupportrag_title'          => 'AI Customer Support',
		'module_aisupportrag_disclosure'     => 'AI Assistant powered by Store Policy RAG — answers reference published store pages.',
		'module_aisupportrag_support_email'  => '',
		'module_aisupportrag_order_lookup'   => 1,
		'module_aisupportrag_top_k'          => 4,
		'module_aisupportrag_rate_limit'     => 15
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_aisupportrag_module_aisupportrag;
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
		$data['sync_url'] = $this->url->link($this->route . '.syncStore', $token);
		$data['add_doc_url'] = $this->url->link($this->route . '.addDoc', $token);
		$data['delete_doc_url'] = $this->url->link($this->route . '.deleteDoc', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_aisupportrag');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		if ($data['module_aisupportrag_support_email'] === '') {
			$data['module_aisupportrag_support_email'] = (string)$this->config->get('config_email');
		}
		$data['has_api_key'] = trim((string)$data['module_aisupportrag_api_key']) !== '';
		$data['module_aisupportrag_api_key'] = '';

		$data['summary'] = $this->model()->getSummary();
		$data['docs'] = $this->model()->getDocs(100);
		$data['logs'] = $this->model()->getLogs(40);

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
			$existing = $this->model_setting_setting->getSetting('module_aisupportrag');
			$postedKey = trim(html_entity_decode((string)($post['module_aisupportrag_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aisupportrag_api_key'] ?? '');
			$provider = (string)($post['module_aisupportrag_provider'] ?? 'offline');
			if (!in_array($provider, ['offline', 'openai', 'anthropic', 'gemini'], true)) {
				$provider = 'offline';
			}
			$embed = (string)($post['module_aisupportrag_embedding_mode'] ?? 'none');
			if (!in_array($embed, ['none', 'openai', 'gemini'], true)) {
				$embed = 'none';
			}

			$this->model_setting_setting->editSetting('module_aisupportrag', [
				'module_aisupportrag_status'         => (int)!empty($post['module_aisupportrag_status']),
				'module_aisupportrag_provider'       => $provider,
				'module_aisupportrag_api_key'        => $apiKey,
				'module_aisupportrag_model'          => trim(html_entity_decode((string)($post['module_aisupportrag_model'] ?? 'gpt-4o-mini'), ENT_QUOTES, 'UTF-8')),
				'module_aisupportrag_embedding_mode' => $embed,
				'module_aisupportrag_title'          => trim(html_entity_decode((string)($post['module_aisupportrag_title'] ?? 'AI Customer Support'), ENT_QUOTES, 'UTF-8')),
				'module_aisupportrag_disclosure'     => trim(html_entity_decode((string)($post['module_aisupportrag_disclosure'] ?? ''), ENT_QUOTES, 'UTF-8')),
				'module_aisupportrag_support_email'  => trim(html_entity_decode((string)($post['module_aisupportrag_support_email'] ?? ''), ENT_QUOTES, 'UTF-8')),
				'module_aisupportrag_order_lookup'   => (int)!empty($post['module_aisupportrag_order_lookup']),
				'module_aisupportrag_top_k'          => max(1, min(8, (int)($post['module_aisupportrag_top_k'] ?? 4))),
				'module_aisupportrag_rate_limit'     => max(1, min(120, (int)($post['module_aisupportrag_rate_limit'] ?? 15)))
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function syncStore(): void {
		$this->load->language($this->route);
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$res = $this->model()->syncStoreCatalogAndPages();
			$json['success'] = sprintf($this->language->get('text_synced'), $res['docs'], $res['chunks']);
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function addDoc(): void {
		$this->load->language($this->route);
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$title = trim(html_entity_decode((string)($this->request->post['title'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$url = trim(html_entity_decode((string)($this->request->post['url'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$content = trim(html_entity_decode((string)($this->request->post['content'] ?? ''), ENT_QUOTES, 'UTF-8'));
			if ($title === '' || $content === '') {
				$json['error'] = $this->language->get('error_doc');
			} else {
				$cnt = $this->model()->upsertDocument('custom', 0, $title, $url, $content);
				$json['success'] = sprintf($this->language->get('text_doc_added'), $cnt);
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteDoc(): void {
		$this->load->language($this->route);
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->model()->deleteDoc((int)($this->request->post['doc_id'] ?? 0));
			$json['success'] = $this->language->get('text_doc_deleted');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aisupportrag_footer');
		$this->model_setting_event->addEvent([
			'code'        => 'aisupportrag_footer',
			'description' => 'AI Support Agent RAG Floating Storefront Widget',
			'trigger'     => 'catalog/view/common/footer/after',
			'action'      => 'extension/aisupportrag/module/aisupportrag.footer',
			'status'      => 1,
			'sort_order'  => 5
		]);
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('module_aisupportrag', $this->defaults);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aisupportrag_footer');
	}
}
