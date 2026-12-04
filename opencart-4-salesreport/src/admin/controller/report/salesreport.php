<?php
namespace Opencart\Admin\Controller\Extension\Salesreport\Report;
/**
 * Sales Report Dashboard: a report in Reports > Reports with headline numbers, sales by
 * product, category, brand or month, a comparison with the previous period and CSV export.
 */
class Salesreport extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/salesreport/report/salesreport';

	/**
	 * Extensions > Extensions > Reports > Edit: status and sort order.
	 */
	public function index(): void {
		$this->load->language($this->route);

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=report')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=report');

		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('report_salesreport');

		$data['report_salesreport_status'] = array_key_exists('report_salesreport_status', $saved) ? $saved['report_salesreport_status'] : 1;
		$data['report_salesreport_sort_order'] = array_key_exists('report_salesreport_sort_order', $saved) ? $saved['report_salesreport_sort_order'] : 0;

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route . '_form', $data));
	}

	public function save(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('report_salesreport', [
				'report_salesreport_status'     => (int)!empty($this->request->post['report_salesreport_status']),
				'report_salesreport_sort_order' => (int)($this->request->post['report_salesreport_sort_order'] ?? 0)
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		// Core installs reports switched off; this one is ready to use straight away.
		$this->load->model('setting/setting');

		$this->model_setting_setting->editSetting('report_salesreport', ['report_salesreport_status' => 1, 'report_salesreport_sort_order' => 0]);
	}

	/**
	 * Reports > Reports: filters plus the first list.
	 */
	public function report(): void {
		$this->load->language($this->route);

		$filter = $this->filter();

		$data['list'] = $this->getList($filter);

		$data['period'] = $filter['period'];
		$data['group'] = $filter['group'];
		$data['status'] = $filter['status'];
		$data['date_start'] = $filter['start'];
		$data['date_end'] = $filter['end'];

		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$data['list_url'] = $this->url->link($this->route . '.list', 'user_token=' . $this->session->data['user_token']);
		$data['csv_url'] = $this->url->link($this->route . '.csv', 'user_token=' . $this->session->data['user_token']);

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	/**
	 * AJAX: the numbers and table for the chosen filters.
	 */
	public function list(): void {
		$this->load->language($this->route);

		$this->response->setOutput($this->getList($this->filter()));
	}

	/**
	 * Download every row as CSV (Excel opens it as UTF-8 thanks to the BOM).
	 */
	public function csv(): void {
		$this->load->language($this->route);

		$filter = $this->filter();
		$rows = $this->rows($filter);

		$handle = fopen('php://temp', 'r+');

		fwrite($handle, "\xEF\xBB\xBF");
		fputcsv($handle, [$this->language->get('column_' . $filter['group']), $this->language->get('column_units'), $this->language->get('column_orders'), $this->language->get('column_revenue'), $this->language->get('column_share'), $this->language->get('column_previous'), $this->language->get('column_change')]);

		foreach ($rows as $row) {
			fputcsv($handle, [$row['name'], $row['units'], $row['orders'], number_format($row['revenue'], 2, '.', ''), number_format($row['share'], 1, '.', ''), number_format($row['previous'], 2, '.', ''), $row['change'] === null ? '' : number_format($row['change'], 1, '.', '')]);
		}

		rewind($handle);

		$csv = stream_get_contents($handle);

		fclose($handle);

		$this->response->addHeader('Content-Type: text/csv; charset=utf-8');
		$this->response->addHeader('Content-Disposition: attachment; filename="sales-by-' . $filter['group'] . '-' . $filter['start'] . '-to-' . $filter['end'] . '.csv"');
		$this->response->setOutput($csv);
	}

	/**
	 * Filters from the query string, with the previous period of the same length.
	 */
	private function filter(): array {
		$period = (string)($this->request->get['period'] ?? 'last30');
		$today = new \DateTimeImmutable('today');

		switch ($period) {
			case 'this_month':
				$start = $today->modify('first day of this month');
				$end = $today;
				break;
			case 'last_month':
				$start = $today->modify('first day of last month');
				$end = $today->modify('last day of last month');
				break;
			case 'this_year':
				$start = $today->setDate((int)$today->format('Y'), 1, 1);
				$end = $today;
				break;
			case 'last_year':
				$start = $today->setDate((int)$today->format('Y') - 1, 1, 1);
				$end = $today->setDate((int)$today->format('Y') - 1, 12, 31);
				break;
			case 'last90':
				$start = $today->modify('-89 days');
				$end = $today;
				break;
			case 'custom':
				$start = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)($this->request->get['date_start'] ?? '')) ?: $today->modify('-29 days');
				$end = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)($this->request->get['date_end'] ?? '')) ?: $today;

				if ($end < $start) {
					[$start, $end] = [$end, $start];
				}
				break;
			default:
				$period = 'last30';
				$start = $today->modify('-29 days');
				$end = $today;
		}

		$days = (int)$start->diff($end)->days + 1;

		// Calendar periods compare with the same calendar span (this year to date with last year to the
		// same date, last month with the month before). Rolling and custom periods compare with the same
		// number of days just before.
		switch ($period) {
			case 'this_month':
				$prev_start = $start->modify('first day of last month');
				$prev_end = min($prev_start->modify('last day of this month'), $prev_start->modify('+' . ($days - 1) . ' days'));
				break;
			case 'last_month':
				$prev_start = $start->modify('first day of last month');
				$prev_end = $prev_start->modify('last day of this month');
				break;
			case 'this_year':
			case 'last_year':
				$prev_start = $start->modify('-1 year');
				// 29 February has no match in the year before: 'Y-m-d -1 year' would roll over into March.
				$prev_end = $end->format('m-d') == '02-29' ? $end->modify('-1 year -1 day') : $end->modify('-1 year');
				break;
			default:
				$prev_start = $start->modify('-' . $days . ' days');
				$prev_end = $start->modify('-1 day');
		}

		$group = (string)($this->request->get['group'] ?? 'product');

		if (!in_array($group, ['product', 'category', 'manufacturer', 'month'])) {
			$group = 'product';
		}

		// Default: the statuses OpenCart itself counts as sales (processing + complete).
		$status = (string)($this->request->get['status'] ?? 'sales');

		if ($status == 'complete') {
			$statuses = (array)$this->config->get('config_complete_status');
		} elseif ($status != 'sales' && (int)$status > 0) {
			$statuses = [(int)$status];
		} else {
			$status = 'sales';
			$statuses = array_merge((array)$this->config->get('config_processing_status'), (array)$this->config->get('config_complete_status'));
		}

		return [
			'period'     => $period,
			'group'      => $group,
			'status'     => $status,
			'statuses'   => array_unique(array_map('intval', $statuses)),
			'start'      => $start->format('Y-m-d'),
			'end'        => $end->format('Y-m-d'),
			'prev_start' => $prev_start->format('Y-m-d'),
			'prev_end'   => $prev_end->format('Y-m-d'),
			'days'       => $days
		];
	}

	/**
	 * Rows for the period, each with its share of sales and the previous period's sales.
	 */
	private function rows(array $filter): array {
		$this->load->model('extension/salesreport/report/salesreport');

		$current = $this->model_extension_salesreport_report_salesreport->getRows($filter);
		$previous = [];

		if ($filter['group'] != 'month') {
			foreach ($this->model_extension_salesreport_report_salesreport->getRows(['start' => $filter['prev_start'], 'end' => $filter['prev_end']] + $filter) as $row) {
				$previous[(string)$row['id']] = (float)$row['revenue'];
			}
		}

		$total = array_sum(array_column($current, 'revenue'));

		$rows = [];

		foreach ($current as $row) {
			$revenue = (float)$row['revenue'];
			$before = $previous[(string)$row['id']] ?? 0.0;

			if ($filter['group'] == 'month') {
				$name = date('F Y', strtotime($row['id'] . '-01'));
			} elseif ($row['name'] === null || $row['name'] === '') {
				$name = $this->language->get($filter['group'] == 'manufacturer' ? 'text_no_brand' : 'text_unknown');
			} else {
				$name = html_entity_decode($row['name'], ENT_QUOTES, 'UTF-8');
			}

			$rows[] = [
				'name'     => $name,
				'units'    => (int)$row['units'],
				'orders'   => (int)$row['orders'],
				'revenue'  => $revenue,
				'share'    => $total > 0 ? $revenue / $total * 100 : 0,
				'previous' => $before,
				'change'   => $filter['group'] == 'month' || $before <= 0 ? null : ($revenue - $before) / $before * 100
			];
		}

		return $rows;
	}

	private function getList(array $filter): string {
		$this->load->model('extension/salesreport/report/salesreport');

		$currency = $this->config->get('config_currency');

		$now = $this->model_extension_salesreport_report_salesreport->getSummary($filter);
		$before = $this->model_extension_salesreport_report_salesreport->getSummary(['start' => $filter['prev_start'], 'end' => $filter['prev_end']] + $filter);

		$change = fn(float $a, float $b): ?float => $b > 0 ? ($a - $b) / $b * 100 : null;

		$data['tiles'] = [
			['title' => $this->language->get('text_revenue'), 'value' => $this->currency->format($now['revenue'], $currency), 'change' => $change($now['revenue'], $before['revenue'])],
			['title' => $this->language->get('text_orders'), 'value' => $now['orders'], 'change' => $change($now['orders'], $before['orders'])],
			['title' => $this->language->get('text_units'), 'value' => $now['units'], 'change' => $change($now['units'], $before['units'])],
			['title' => $this->language->get('text_average'), 'value' => $this->currency->format($now['average'], $currency), 'change' => $change($now['average'], $before['average'])]
		];

		$rows = $this->rows($filter);

		$data['total_rows'] = count($rows);

		$max = $rows ? max(array_column($rows, 'revenue')) : 0;

		$data['rows'] = [];

		foreach (array_slice($rows, 0, 50) as $row) {
			$data['rows'][] = [
				'name'    => $row['name'],
				'units'   => $row['units'],
				'orders'  => $row['orders'],
				'revenue' => $this->currency->format($row['revenue'], $currency),
				'share'   => number_format($row['share'], 1),
				'bar'     => $max > 0 ? round($row['revenue'] / $max * 100, 1) : 0,
				'change'  => $row['change'] === null ? null : round($row['change'], 1)
			];
		}

		$data['group'] = $filter['group'];
		$data['column_name'] = $this->language->get('column_' . $filter['group']);
		$data['text_period'] = sprintf($this->language->get('text_period'), date($this->language->get('date_format_short'), strtotime($filter['start'])), date($this->language->get('date_format_short'), strtotime($filter['end'])), date($this->language->get('date_format_short'), strtotime($filter['prev_start'])), date($this->language->get('date_format_short'), strtotime($filter['prev_end'])));
		$data['text_showing'] = $data['total_rows'] > 50 ? sprintf($this->language->get('text_showing'), $data['total_rows']) : '';

		return $this->load->view($this->route . '_list', $data);
	}
}
