<?php
namespace Opencart\Admin\Controller\Extension\Airfm\Module;
/**
 * Admin Controller for AIRFM: RFM scoring, churn alerts & one-click coupon/wallet retention triggers.
 */
class Airfm extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/airfm/module/airfm';

	private array $defaults = [
		'module_airfm_status'        => 0,
		'module_airfm_risk_days'     => 45,
		'module_airfm_coupon_pct'    => 15,
		'module_airfm_wallet_bonus'  => 10,
		'module_airfm_show_account'  => 1
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_airfm_module_airfm;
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
		$data['score_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.compute', $token));
		$data['winback_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.winback', $token));
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_airfm');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['summary'] = $this->model()->getSummary();
		$data['segments'] = $this->model()->getSegments(40);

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
			$this->model_setting_setting->editSetting('module_airfm', [
				'module_airfm_status'       => (int)!empty($post['module_airfm_status']),
				'module_airfm_risk_days'    => max(7, min(365, (int)($post['module_airfm_risk_days'] ?? 45))),
				'module_airfm_coupon_pct'   => max(1, min(80, (int)($post['module_airfm_coupon_pct'] ?? 15))),
				'module_airfm_wallet_bonus' => max(0, (float)($post['module_airfm_wallet_bonus'] ?? 10)),
				'module_airfm_show_account' => (int)!empty($post['module_airfm_show_account'])
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function compute(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$days = max(7, (int)($this->config->get('module_airfm_risk_days') ?: 45));
			$cnt = $this->model()->scoreCustomers($days);
			$json['success'] = "Scored {$cnt} active customer(s) across RFM & churn tiers.";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function winback(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$cid = (int)($this->request->post['customer_id'] ?? 0);
			$pct = max(1, (int)($this->config->get('module_airfm_coupon_pct') ?: 15));
			$bonus = max(0.0, (float)($this->config->get('module_airfm_wallet_bonus') ?? 10));
			$res = $this->model()->issueWinBack($cid, $pct, $bonus);
			if (!empty($res['error'])) $json['error'] = $res['error'];
			else $json['success'] = $res['message'];
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('airfm_account');
		$this->model_setting_event->addEvent([
			'code'        => 'airfm_account',
			'description' => 'AIRFM loyalty & retention banner on customer account',
			'trigger'     => 'catalog/view/account/account/after',
			'action'      => 'extension/airfm/module/airfm.injectAccountTier',
			'status'      => 1,
			'sort_order'  => 5
		]);
		$this->model()->scoreCustomers();
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('airfm_account');
	}
}
