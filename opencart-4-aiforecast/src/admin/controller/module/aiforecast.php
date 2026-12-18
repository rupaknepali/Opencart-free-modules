<?php
namespace Opencart\Admin\Controller\Extension\Aiforecast\Module;
/**
 * Admin Controller for AIForecast: demand run, DropshipPO lead-time sync, CSV reorder sheet & scarcity badge settings.
 */
class Aiforecast extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/aiforecast/module/aiforecast';

	private array $defaults = [
		'module_aiforecast_status'         => 0,
		'module_aiforecast_lead_days'      => 7,
		'module_aiforecast_cover_days'     => 30,
		'module_aiforecast_safety_days'    => 7,
		'module_aiforecast_scarcity_badge' => 1
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_aiforecast_module_aiforecast;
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
		$data['run_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.compute', $token));
		$data['csv_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.exportCsv', $token));
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_aiforecast');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['summary'] = $this->model()->getSummary();
		$data['rows'] = $this->model()->getRows(50);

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
			$this->model_setting_setting->editSetting('module_aiforecast', [
				'module_aiforecast_status'         => (int)!empty($post['module_aiforecast_status']),
				'module_aiforecast_lead_days'      => max(1, min(90, (int)($post['module_aiforecast_lead_days'] ?? 7))),
				'module_aiforecast_cover_days'     => max(7, min(180, (int)($post['module_aiforecast_cover_days'] ?? 30))),
				'module_aiforecast_safety_days'    => max(0, min(60, (int)($post['module_aiforecast_safety_days'] ?? 7))),
				'module_aiforecast_scarcity_badge' => (int)!empty($post['module_aiforecast_scarcity_badge'])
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
			$lead = max(1, (int)($this->config->get('module_aiforecast_lead_days') ?: 7));
			$cover = max(7, (int)($this->config->get('module_aiforecast_cover_days') ?: 30));
			$safety = max(0, (int)($this->config->get('module_aiforecast_safety_days') ?: 7));
			$res = $this->model()->runForecast($lead, $cover, $safety);
			$sync = $res['dropship_synced'] ? ' (DropshipPO lead times synced)' : '';
			$json['success'] = "Forecasted {$res['count']} products; {$res['at_risk']} need reorder attention{$sync}.";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function exportCsv(): void {
		if (!$this->user->hasPermission('access', $this->route)) {
			return;
		}
		$rows = $this->model()->getRows(500);
		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename="aiforecast-reorder-' . date('Y-m-d') . '.csv"');
		$out = fopen('php://output', 'w');
		fputcsv($out, ['Product ID', 'Name', 'Model', 'Stock', 'Sold 30d', 'Sold 90d', 'Daily Rate', 'Lead Days', 'Days Left', 'Reorder Qty', 'Status', 'AI Note']);
		foreach ($rows as $r) {
			fputcsv($out, [
				$r['product_id'], html_entity_decode((string)$r['name'], ENT_QUOTES, 'UTF-8'), $r['model'],
				$r['stock_qty'], $r['sold_30d'], $r['sold_90d'], $r['daily_rate'], $r['lead_days'],
				$r['days_left'], $r['reorder_qty'], $r['risk_status'], $r['ai_note']
			]);
		}
		fclose($out);
		exit;
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aiforecast_pdp');
		$this->model_setting_event->addEvent([
			'code'        => 'aiforecast_pdp',
			'description' => 'AIForecast storefront scarcity urgency notice',
			'trigger'     => 'catalog/view/product/product/after',
			'action'      => 'extension/aiforecast/module/aiforecast.injectProductUrgency',
			'status'      => 1,
			'sort_order'  => 4
		]);
		$this->model()->runForecast();
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aiforecast_pdp');
	}
}
