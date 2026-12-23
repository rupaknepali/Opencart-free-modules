<?php
namespace Opencart\Admin\Controller\Extension\Csvreviewimport\Module;

class Csvreviewimport extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$this->load->language('extension/csvreviewimport/module/csvreviewimport');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module')
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/csvreviewimport/module/csvreviewimport', 'user_token=' . $this->session->data['user_token'])
		];

		$data['import_url'] = $this->url->link('extension/csvreviewimport/module/csvreviewimport.import', 'user_token=' . $this->session->data['user_token']);
		$data['sample_url'] = $this->url->link('extension/csvreviewimport/module/csvreviewimport.sample', 'user_token=' . $this->session->data['user_token']);
		$data['back'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/csvreviewimport/module/csvreviewimport', $data));
	}

	public function import(): void {
		$this->load->language('extension/csvreviewimport/module/csvreviewimport');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/csvreviewimport/module/csvreviewimport')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			if (empty($this->request->files['file']['tmp_name']) || !is_uploaded_file($this->request->files['file']['tmp_name'])) {
				$json['error'] = $this->language->get('error_upload');
			} else {
				$filename = basename((string)($this->request->files['file']['name'] ?? ''));
				$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
				if ($ext !== 'csv') {
					$json['error'] = $this->language->get('error_filetype');
				}
			}
		}

		if (!$json) {
			$this->load->model('extension/csvreviewimport/module/csvreviewimport');

			try {
				$result = $this->model_extension_csvreviewimport_module_csvreviewimport->importReviews(
					$this->request->files['file']['tmp_name']
				);

				$json['imported'] = $result['imported'];
				$json['skipped'] = $result['skipped'];
				$json['warnings'] = $result['warnings'];
				$json['success'] = sprintf(
					$this->language->get('text_success_import'),
					$result['imported'],
					$result['skipped']
				);
			} catch (\Throwable $e) {
				$json['error'] = $e->getMessage();
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function sample(): void {
		$csv = "product_model,author,text,rating,date_added,status\n"
			. "Product 14,John Doe,\"Great product! Very satisfied with the quality and performance.\",5,2026-01-15 10:30:00,1\n"
			. "Product 16,Jane Smith,\"Good product and fast delivery. Works as expected.\",4,2026-01-16 11:45:00,1\n";

		$this->response->addHeader('Content-Type: text/csv; charset=utf-8');
		$this->response->addHeader('Content-Disposition: attachment; filename="sample_reviews.csv"');
		$this->response->setOutput($csv);
	}

	public function install(): void {
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('module_csvreviewimport', [
			'module_csvreviewimport_status' => 1
		]);
	}

	public function uninstall(): void {
		$this->load->model('setting/setting');
		$this->model_setting_setting->deleteSetting('module_csvreviewimport');
	}
}
