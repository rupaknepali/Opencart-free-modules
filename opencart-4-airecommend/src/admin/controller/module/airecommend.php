<?php
namespace Opencart\Admin\Controller\Extension\Airecommend\Module;
/**
 * Admin Controller for AIRecommend: weights, co-purchase + similarity matrix builder & preview.
 */
class Airecommend extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/airecommend/module/airecommend';

	private array $defaults = [
		'module_airecommend_status'        => 0,
		'module_airecommend_mode'          => 'local',
		'module_airecommend_api_key'       => '',
		'module_airecommend_co_weight'     => 60,
		'module_airecommend_limit'         => 4,
		'module_airecommend_show_pdp'      => 1,
		'module_airecommend_show_cart'     => 1,
		'module_airecommend_cart_heading'  => 'Frequently Bought Together (AI Picks)'
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_airecommend_module_airecommend;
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
		$data['rebuild_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.rebuild', $token));
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_airecommend');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['has_api_key'] = trim((string)$data['module_airecommend_api_key']) !== '';
		$data['module_airecommend_api_key'] = '';
		$data['summary'] = $this->model()->getSummary();
		$data['pairs'] = $this->model()->getTopPairs(25);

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
			$existing = $this->model_setting_setting->getSetting('module_airecommend');
			$postedKey = trim(html_entity_decode((string)($post['module_airecommend_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_airecommend_api_key'] ?? '');
			$mode = (string)($post['module_airecommend_mode'] ?? 'local');
			if (!in_array($mode, ['local', 'openai', 'gemini'], true)) {
				$mode = 'local';
			}

			$this->model_setting_setting->editSetting('module_airecommend', [
				'module_airecommend_status'       => (int)!empty($post['module_airecommend_status']),
				'module_airecommend_mode'         => $mode,
				'module_airecommend_api_key'      => $apiKey,
				'module_airecommend_co_weight'    => max(0, min(100, (int)($post['module_airecommend_co_weight'] ?? 60))),
				'module_airecommend_limit'        => max(1, min(12, (int)($post['module_airecommend_limit'] ?? 4))),
				'module_airecommend_show_pdp'     => (int)!empty($post['module_airecommend_show_pdp']),
				'module_airecommend_show_cart'    => (int)!empty($post['module_airecommend_show_cart']),
				'module_airecommend_cart_heading' => trim(html_entity_decode((string)($post['module_airecommend_cart_heading'] ?? 'Frequently Bought Together (AI Picks)'), ENT_QUOTES, 'UTF-8'))
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function rebuild(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$mode = (string)$this->config->get('module_airecommend_mode') ?: 'local';
			$key = (string)$this->config->get('module_airecommend_api_key');
			$w = ((int)($this->config->get('module_airecommend_co_weight') ?? 60)) / 100.0;
			$limit = max(1, min(12, (int)$this->config->get('module_airecommend_limit') ?: 4));
			$res = $this->model()->rebuildMatrix($mode, $key, $w, $limit);
			$json['success'] = "Computed {$res['pairs']} recommendations across {$res['products']} products ({$res['copurchase_edges']} co-purchase links).";
			$json['pairs'] = $res['pairs'];
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		foreach ($this->events() as $code => $ev) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent([
				'code'        => $code,
				'description' => 'AIRecommend co-purchase and vector recommendation hook',
				'trigger'     => $ev[0],
				'action'      => $ev[1],
				'status'      => 1,
				'sort_order'  => 2
			]);
		}
		$this->model()->rebuildMatrix('local', '', 0.6, 4);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}

	private function events(): array {
		return [
			'airecommend_pdp'  => ['catalog/model/catalog/product.getRelated/after', 'extension/airecommend/module/airecommend.onGetRelated'],
			'airecommend_cart' => ['catalog/view/checkout/cart_list/after', 'extension/airecommend/module/airecommend.onCartView']
		];
	}
}
