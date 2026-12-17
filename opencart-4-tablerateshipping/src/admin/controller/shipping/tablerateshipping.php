<?php
namespace Opencart\Admin\Controller\Extension\Tablerateshipping\Shipping;
/**
 * TableRateShipping Admin Controller: settings, rule builder, CSV import & CSV export.
 */
class Tablerateshipping extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/tablerateshipping/shipping/tablerateshipping';

	private array $defaults = [
		'shipping_tablerateshipping_status'       => 0,
		'shipping_tablerateshipping_tax_class_id' => 0,
		'shipping_tablerateshipping_mode'         => 'show_all',
		'shipping_tablerateshipping_sort_order'   => 2
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_tablerateshipping_shipping_tablerateshipping;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=shipping')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['add_rate_url'] = $this->url->link($this->route . '.addRate', $token);
		$data['delete_rate_url'] = $this->url->link($this->route . '.deleteRate', $token);
		$data['import_csv_url'] = $this->url->link($this->route . '.importCsv', $token);
		$data['export_csv_url'] = $this->url->link($this->route . '.exportCsv', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=shipping');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('shipping_tablerateshipping');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}

		$this->load->model('localisation/tax_class');
		$data['tax_classes'] = $this->model_localisation_tax_class->getTaxClasses();

		$this->load->model('localisation/geo_zone');
		$data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();
		$data['rates'] = $this->model()->getRates();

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
			$this->model_setting_setting->editSetting('shipping_tablerateshipping', [
				'shipping_tablerateshipping_status'       => (int)!empty($post['shipping_tablerateshipping_status']),
				'shipping_tablerateshipping_tax_class_id' => (int)($post['shipping_tablerateshipping_tax_class_id'] ?? 0),
				'shipping_tablerateshipping_mode'         => ($post['shipping_tablerateshipping_mode'] ?? 'show_all') === 'cheapest' ? 'cheapest' : 'show_all',
				'shipping_tablerateshipping_sort_order'   => (int)($post['shipping_tablerateshipping_sort_order'] ?? 2)
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function addRate(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$p = $this->request->post;
			$title = trim(html_entity_decode((string)($p['title'] ?? ''), ENT_QUOTES, 'UTF-8'));
			if ($title === '') {
				$json['error'] = $this->language->get('error_title');
			} else {
				$this->model()->addRate([
					'title'        => $title,
					'geo_zone_id'  => (int)($p['geo_zone_id'] ?? 0),
					'weight_min'   => (float)($p['weight_min'] ?? 0),
					'weight_max'   => (float)($p['weight_max'] ?? 0),
					'subtotal_min' => (float)($p['subtotal_min'] ?? 0),
					'subtotal_max' => (float)($p['subtotal_max'] ?? 0),
					'qty_min'      => (int)($p['qty_min'] ?? 0),
					'qty_max'      => (int)($p['qty_max'] ?? 0),
					'cost'         => (float)($p['cost'] ?? 0),
					'status'       => 1
				]);
				$json['success'] = $this->language->get('text_rate_added');
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteRate(): void {
		$this->load->language($this->route);
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->model()->deleteRate((int)($this->request->post['rate_id'] ?? 0));
			$json['success'] = $this->language->get('text_rate_deleted');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function importCsv(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$csvText = '';
			if (!empty($this->request->files['csv_file']['tmp_name']) && is_uploaded_file($this->request->files['csv_file']['tmp_name'])) {
				$csvText = (string)file_get_contents($this->request->files['csv_file']['tmp_name']);
			} else {
				$csvText = html_entity_decode((string)($this->request->post['csv_text'] ?? ''), ENT_QUOTES, 'UTF-8');
			}

			$lines = preg_split('/\r\n|\r|\n/', trim($csvText)) ?: [];
			if (!$lines || (count($lines) === 1 && trim($lines[0]) === '')) {
				$json['error'] = $this->language->get('error_csv_empty');
			} else {
				if (!empty($this->request->post['replace_existing'])) {
					$this->model()->clearRates();
				}
				$count = 0;
				foreach ($lines as $idx => $line) {
					if (trim($line) === '') {
						continue;
					}
					$cols = str_getcsv($line);
					if ($idx === 0 && isset($cols[0]) && stripos($cols[0], 'title') !== false) {
						continue;
					}
					if (count($cols) < 9) {
						continue;
					}
					$this->model()->addRate([
						'title'        => trim((string)$cols[0]),
						'geo_zone_id'  => (int)$cols[1],
						'weight_min'   => (float)$cols[2],
						'weight_max'   => (float)$cols[3],
						'subtotal_min' => (float)$cols[4],
						'subtotal_max' => (float)$cols[5],
						'qty_min'      => (int)$cols[6],
						'qty_max'      => (int)$cols[7],
						'cost'         => (float)$cols[8],
						'status'       => isset($cols[9]) ? (int)$cols[9] : 1
					]);
					$count++;
				}
				$json['success'] = sprintf($this->language->get('text_csv_imported'), $count);
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function exportCsv(): void {
		$this->model()->ensureTables();
		$rates = $this->model()->getRates();
		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename="tablerateshipping-matrix.csv"');
		$out = fopen('php://output', 'w');
		fputcsv($out, ['title', 'geo_zone_id', 'weight_min', 'weight_max', 'subtotal_min', 'subtotal_max', 'qty_min', 'qty_max', 'cost', 'status']);
		foreach ($rates as $r) {
			fputcsv($out, [
				$r['title'], $r['geo_zone_id'], $r['weight_min'], $r['weight_max'],
				$r['subtotal_min'], $r['subtotal_max'], $r['qty_min'], $r['qty_max'], $r['cost'], $r['status']
			]);
		}
		fclose($out);
		exit;
	}

	public function install(): void {
		$this->model()->seedDefaultsIfEmpty();
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('shipping_tablerateshipping', $this->defaults);
	}

	public function uninstall(): void {
	}
}
