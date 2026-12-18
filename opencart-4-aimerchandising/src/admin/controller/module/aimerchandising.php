<?php
namespace Opencart\Admin\Controller\Extension\Aimerchandising\Module;
/**
 * Admin Controller for AIMerchandising: weights, campaign rules, AI prompt rule parser, catalog scoring & sort_order sync.
 */
class Aimerchandising extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/aimerchandising/module/aimerchandising';

	private array $defaults = [
		'module_aimerchandising_status'          => 0,
		'module_aimerchandising_provider'        => 'offline',
		'module_aimerchandising_api_key'         => '',
		'module_aimerchandising_default_cost_pct'=> 60,
		'module_aimerchandising_w_vel'           => 35,
		'module_aimerchandising_w_conv'          => 25,
		'module_aimerchandising_w_margin'        => 25,
		'module_aimerchandising_w_stock'         => 15,
		'module_aimerchandising_show_badges'     => 1
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_aimerchandising_module_aimerchandising;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->seedDefaultRuleIfEmpty();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['score_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.runScore', $token));
		$data['apply_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.applySort', $token));
		$data['restore_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.restoreSort', $token));
		$data['add_rule_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.addRule', $token));
		$data['del_rule_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.deleteRule', $token));
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_aimerchandising');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['has_api_key'] = trim((string)$data['module_aimerchandising_api_key']) !== '';
		$data['module_aimerchandising_api_key'] = '';

		$this->load->model('catalog/category');
		$data['categories'] = $this->model_catalog_category->getCategories(['sort' => 'name']);
		$data['rules'] = $this->model()->getRules();
		$data['scores'] = $this->model()->getScoreboard(40);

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
			$existing = $this->model_setting_setting->getSetting('module_aimerchandising');
			$postedKey = trim(html_entity_decode((string)($post['module_aimerchandising_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aimerchandising_api_key'] ?? '');
			$provider = (string)($post['module_aimerchandising_provider'] ?? 'offline');
			if (!in_array($provider, ['offline', 'openai', 'gemini'], true)) {
				$provider = 'offline';
			}

			$this->model_setting_setting->editSetting('module_aimerchandising', [
				'module_aimerchandising_status'          => (int)!empty($post['module_aimerchandising_status']),
				'module_aimerchandising_provider'        => $provider,
				'module_aimerchandising_api_key'         => $apiKey,
				'module_aimerchandising_default_cost_pct'=> max(10, min(95, (int)($post['module_aimerchandising_default_cost_pct'] ?? 60))),
				'module_aimerchandising_w_vel'           => max(0, min(100, (int)($post['module_aimerchandising_w_vel'] ?? 35))),
				'module_aimerchandising_w_conv'          => max(0, min(100, (int)($post['module_aimerchandising_w_conv'] ?? 25))),
				'module_aimerchandising_w_margin'        => max(0, min(100, (int)($post['module_aimerchandising_w_margin'] ?? 25))),
				'module_aimerchandising_w_stock'         => max(0, min(100, (int)($post['module_aimerchandising_w_stock'] ?? 15))),
				'module_aimerchandising_show_badges'     => (int)!empty($post['module_aimerchandising_show_badges'])
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function runScore(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$res = $this->model()->scoreCatalog([
				'vel'              => ((int)($this->config->get('module_aimerchandising_w_vel') ?: 35)) / 100.0,
				'conv'             => ((int)($this->config->get('module_aimerchandising_w_conv') ?: 25)) / 100.0,
				'margin'           => ((int)($this->config->get('module_aimerchandising_w_margin') ?: 25)) / 100.0,
				'stock'            => ((int)($this->config->get('module_aimerchandising_w_stock') ?: 15)) / 100.0,
				'default_cost_pct' => (int)($this->config->get('module_aimerchandising_default_cost_pct') ?: 60)
			]);
			$extra = $res['dropship_linked'] ? ' (DropshipPO wholesale costs synced)' : '';
			$json['success'] = "Scored {$res['count']} active product(s){$extra}.";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function applySort(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$cnt = $this->model()->applySortOrders();
			$json['success'] = "Updated catalog sort_order for {$cnt} product(s).";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function restoreSort(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$cnt = $this->model()->restoreSortOrders();
			$json['success'] = "Restored original sort_order for {$cnt} product(s).";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function addRule(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$name = trim(html_entity_decode((string)($this->request->post['name'] ?? ''), ENT_QUOTES, 'UTF-8'));
			if ($name === '') {
				$json['error'] = 'Rule name is required.';
			} else {
				$this->model()->addRule(
					$name,
					(int)($this->request->post['category_id'] ?? 0),
					trim(html_entity_decode((string)($this->request->post['keyword'] ?? ''), ENT_QUOTES, 'UTF-8')),
					(float)($this->request->post['min_margin_pct'] ?? 0),
					(int)($this->request->post['min_stock'] ?? 1),
					trim(html_entity_decode((string)($this->request->post['badge_text'] ?? ''), ENT_QUOTES, 'UTF-8')),
					(int)!empty($this->request->post['pin_top'])
				);
				$json['success'] = 'Merchandising rule added.';
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteRule(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$this->model()->deleteRule((int)($this->request->post['rule_id'] ?? 0));
			$json['success'] = 'Rule deleted.';
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->model()->seedDefaultRuleIfEmpty();
		$this->load->model('setting/event');
		foreach ($this->events() as $code => $ev) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent([
				'code'        => $code,
				'description' => 'AIMerchandising storefront badge & picks hook',
				'trigger'     => $ev[0],
				'action'      => $ev[1],
				'status'      => 1,
				'sort_order'  => 3
			]);
		}
		$this->model()->scoreCatalog();
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}

	private function events(): array {
		return [
			'aimerchandising_pdp' => ['catalog/view/product/product/after', 'extension/aimerchandising/module/aimerchandising.injectProductBadge'],
			'aimerchandising_cat' => ['catalog/view/product/category/after', 'extension/aimerchandising/module/aimerchandising.injectCategoryHighlights']
		];
	}
}
