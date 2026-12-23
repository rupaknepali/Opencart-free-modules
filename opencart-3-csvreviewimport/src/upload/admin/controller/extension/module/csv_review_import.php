<?php
class ControllerExtensionModuleCsvReviewImport extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/csv_review_import');
		$this->document->setTitle($this->language->get('heading_title'));
		$this->load->model('extension/module/csv_review_import');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			try {
				$result = $this->model_extension_module_csv_review_import->importReviews($this->request->files['file']['tmp_name']);
				$this->session->data['success'] = sprintf(
					$this->language->get('text_success_import'),
					$result['imported'],
					$result['skipped']
				);
				if (!empty($result['warnings'])) {
					$this->session->data['csv_review_warnings'] = $result['warnings'];
				}
				$this->response->redirect($this->url->link('extension/module/csv_review_import', 'user_token=' . $this->session->data['user_token'], true));
			} catch (Exception $e) {
				$this->error['warning'] = $e->getMessage();
			}
		}

		$this->getForm();
	}

	public function sample() {
		$csv = "product_model,author,text,rating,date_added,status\n"
			. "Product 14,John Doe,\"Great product! Very satisfied with the quality and performance.\",5,2026-01-15 10:30:00,1\n"
			. "Product 16,Jane Smith,\"Good product and fast delivery. Works as expected.\",4,2026-01-16 11:45:00,1\n";

		$this->response->addHeader('Content-Type: text/csv; charset=utf-8');
		$this->response->addHeader('Content-Disposition: attachment; filename="sample_reviews.csv"');
		$this->response->setOutput($csv);
	}

	public function install() {
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('module_csv_review_import', array(
			'module_csv_review_import_status' => 1
		));
	}

	public function uninstall() {
		$this->load->model('setting/setting');
		$this->model_setting_setting->deleteSetting('module_csv_review_import');
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/csv_review_import')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		if (empty($this->request->files['file']['tmp_name']) || !is_uploaded_file($this->request->files['file']['tmp_name'])) {
			$this->error['warning'] = $this->language->get('error_upload');
		} else {
			$ext = strtolower(pathinfo(basename($this->request->files['file']['name']), PATHINFO_EXTENSION));
			if ($ext !== 'csv') {
				$this->error['warning'] = $this->language->get('error_filetype');
			}
		}

		return !$this->error;
	}

	protected function getForm() {
		$data['heading_title'] = $this->language->get('heading_title');
		$data['text_edit'] = $this->language->get('text_edit');
		$data['text_import_info'] = $this->language->get('text_import_info');
		$data['text_sample'] = $this->language->get('text_sample');
		$data['entry_file'] = $this->language->get('entry_file');
		$data['button_cancel'] = $this->language->get('button_cancel');
		$data['button_import'] = $this->language->get('button_import');

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];
			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		if (isset($this->session->data['csv_review_warnings'])) {
			$data['warnings'] = $this->session->data['csv_review_warnings'];
			unset($this->session->data['csv_review_warnings']);
		} else {
			$data['warnings'] = array();
		}

		$data['breadcrumbs'] = array();
		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)
		);
		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true)
		);
		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/module/csv_review_import', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['action'] = $this->url->link('extension/module/csv_review_import', 'user_token=' . $this->session->data['user_token'], true);
		$data['sample_url'] = $this->url->link('extension/module/csv_review_import/sample', 'user_token=' . $this->session->data['user_token'], true);
		$data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/csv_review_import', $data));
	}
}
