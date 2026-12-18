<?php
namespace Opencart\Admin\Controller\Extension\Aipricing\Module;
/**
 * Admin Controller for AIPricing: margin guardrails, dynamic price proposals, apply & rollback controls.
 */
class Aipricing extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/aipricing/module/aipricing';

	private array $defaults = [
		'module_aipricing_status'            => 0,
		'module_aipricing_min_margin_pct'    => 20,
		'module_aipricing_max_up_pct'        => 8,
		'module_aipricing_max_down_pct'      => 10,
		'module_aipricing_fallback_cost_pct' => 60,
		'module_aipricing_show_badge'        => 1
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_aipricing_module_aipricing;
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
		$data['gen_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.generate', $token));
		$data['apply_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.apply', $token));
		$data['rollback_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.rollback', $token));
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_aipricing');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['proposals'] = $this->model()->getProposals(40);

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
			$this->model_setting_setting->editSetting('module_aipricing', [
				'module_aipricing_status'            => (int)!empty($post['module_aipricing_status']),
				'module_aipricing_min_margin_pct'    => max(1, min(90, (int)($post['module_aipricing_min_margin_pct'] ?? 20))),
				'module_aipricing_max_up_pct'        => max(1, min(50, (int)($post['module_aipricing_max_up_pct'] ?? 8))),
				'module_aipricing_max_down_pct'      => max(1, min(50, (int)($post['module_aipricing_max_down_pct'] ?? 10))),
				'module_aipricing_fallback_cost_pct' => max(10, min(95, (int)($post['module_aipricing_fallback_cost_pct'] ?? 60))),
				'module_aipricing_show_badge'        => (int)!empty($post['module_aipricing_show_badge'])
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
			$res = $this->model()->generateProposals(
				(float)($this->config->get('module_aipricing_min_margin_pct') ?: 20),
				(float)($this->config->get('module_aipricing_max_up_pct') ?: 8),
				(float)($this->config->get('module_aipricing_max_down_pct') ?: 10),
				(float)($this->config->get('module_aipricing_fallback_cost_pct') ?: 60)
			);
			$sync = $res['dropship_synced'] ? ' (DropshipPO wholesale costs synced)' : '';
			$json['success'] = "Analyzed {$res['total']} products; {$res['changes']} bounded price change(s) proposed{$sync}.";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function apply(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$cnt = $this->model()->applyProposals();
			$json['success'] = "Applied {$cnt} approved price change(s) to live catalog.";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function rollback(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$cnt = $this->model()->rollbackLast();
			$json['success'] = "Rolled back {$cnt} live product price(s) to previous baseline.";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aipricing_pdp');
		$this->model_setting_event->addEvent([
			'code'        => 'aipricing_pdp',
			'description' => 'AIPricing smart clearance/value badge on PDP',
			'trigger'     => 'catalog/view/product/product/after',
			'action'      => 'extension/aipricing/module/aipricing.injectBadge',
			'status'      => 1,
			'sort_order'  => 6
		]);
		$this->model()->generateProposals();
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aipricing_pdp');
	}
}
