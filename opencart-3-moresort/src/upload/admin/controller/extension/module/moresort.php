<?php
/**
 * More Sort Options for OpenCart 3.0.x: Best Sellers, Newest and Most Reviewed in the storefront "Sort By" list.
 */
class ControllerExtensionModuleMoresort extends Controller {
	private $error = array();

	private $defaults = array(
		'module_moresort_status'  => 0,
		'module_moresort_sales'   => 1,
		'module_moresort_newest'  => 1,
		'module_moresort_reviews' => 1,
		'module_moresort_days'    => 0,
		'module_moresort_default' => ''
	);

	public function index() {
		$this->load->language('extension/module/moresort');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = array();

			foreach (array('status', 'sales', 'newest', 'reviews') as $key) {
				$post['module_moresort_' . $key] = (int)!empty($this->request->post['module_moresort_' . $key]);
			}

			$post['module_moresort_days'] = (int)$this->request->post['module_moresort_days'];

			$default = isset($this->request->post['module_moresort_default']) ? (string)$this->request->post['module_moresort_default'] : '';

			$post['module_moresort_default'] = in_array($default, array('sales', 'newest', 'reviews')) ? $default : '';

			$this->model_setting_setting->editSetting('module_moresort', $post);

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/moresort', $token, true))
		);

		$data['action'] = $this->url->link('extension/module/moresort', $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
		$data['error_days'] = isset($this->error['days']) ? $this->error['days'] : '';

		// Config returns nothing for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_moresort');

		foreach ($this->defaults as $key => $value) {
			if (isset($this->request->post[$key])) {
				$data[$key] = $this->request->post[$key];
			} else {
				$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
			}
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/moresort', $data));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/moresort')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		$days = isset($this->request->post['module_moresort_days']) ? $this->request->post['module_moresort_days'] : '0';

		if (!is_numeric($days) || (int)$days < 0 || (int)$days > 3650) {
			$this->error['days'] = $this->language->get('error_days');
		}

		if ($this->error && !isset($this->error['warning'])) {
			$this->error['warning'] = $this->language->get('error_warning');
		}

		return !$this->error;
	}

	public function install() {
		$this->load->model('setting/event');

		// Wrap the database before these page controllers build their product lists.
		$this->model_setting_event->addEvent('moresort', 'catalog/controller/product/category/before', 'extension/event/moresort/startup');
		$this->model_setting_event->addEvent('moresort', 'catalog/controller/product/search/before', 'extension/event/moresort/startup');
		$this->model_setting_event->addEvent('moresort', 'catalog/controller/product/manufacturer/info/before', 'extension/event/moresort/startup');

		// Add the choices to the Sort By list.
		$this->model_setting_event->addEvent('moresort', 'catalog/view/product/category/before', 'extension/event/moresort/sorts');
		$this->model_setting_event->addEvent('moresort', 'catalog/view/product/search/before', 'extension/event/moresort/sorts');
		$this->model_setting_event->addEvent('moresort', 'catalog/view/product/manufacturer_info/before', 'extension/event/moresort/sorts');
	}

	public function uninstall() {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('moresort');
	}
}
