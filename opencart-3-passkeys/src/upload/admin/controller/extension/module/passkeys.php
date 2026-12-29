<?php
class ControllerExtensionModulePasskeys extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/passkeys');
		$this->document->setTitle($this->language->get('heading_title'));
		$this->load->model('setting/setting');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$uv = isset($this->request->post['module_passkeys_user_verification']) ? (string)$this->request->post['module_passkeys_user_verification'] : 'preferred';
			if (!in_array($uv, array('required', 'preferred', 'discouraged'), true)) {
				$uv = 'preferred';
			}

			$this->model_setting_setting->editSetting('module_passkeys', array(
				'module_passkeys_status'            => isset($this->request->post['module_passkeys_status']) ? (int)$this->request->post['module_passkeys_status'] : 0,
				'module_passkeys_rp_name'           => isset($this->request->post['module_passkeys_rp_name']) ? trim((string)$this->request->post['module_passkeys_rp_name']) : 'Webocreation Store',
				'module_passkeys_rp_id'             => isset($this->request->post['module_passkeys_rp_id']) ? trim((string)$this->request->post['module_passkeys_rp_id']) : '',
				'module_passkeys_admin_login'       => isset($this->request->post['module_passkeys_admin_login']) ? (int)$this->request->post['module_passkeys_admin_login'] : 0,
				'module_passkeys_customer_login'    => isset($this->request->post['module_passkeys_customer_login']) ? (int)$this->request->post['module_passkeys_customer_login'] : 0,
				'module_passkeys_user_verification' => $uv,
			));

			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true));
		}

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
		$data['error_rp_name'] = isset($this->error['rp_name']) ? $this->error['rp_name'] : '';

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
			'href' => $this->url->link('extension/module/passkeys', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['action'] = $this->url->link('extension/module/passkeys', 'user_token=' . $this->session->data['user_token'], true);
		$data['revoke'] = str_replace('&amp;', '&', $this->url->link('extension/module/passkeys/revoke', 'user_token=' . $this->session->data['user_token'], true));
		$data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true);

		$settings = $this->model_setting_setting->getSetting('module_passkeys');
		$defaults = array(
			'module_passkeys_status'            => 0,
			'module_passkeys_rp_name'           => 'Webocreation Store',
			'module_passkeys_rp_id'             => '',
			'module_passkeys_admin_login'       => 1,
			'module_passkeys_customer_login'    => 1,
			'module_passkeys_user_verification' => 'preferred',
		);

		foreach ($defaults as $key => $default) {
			if (isset($this->request->post[$key])) {
				$data[$key] = $this->request->post[$key];
			} elseif (array_key_exists($key, $settings)) {
				$data[$key] = $settings[$key];
			} else {
				$data[$key] = $default;
			}
		}

		$this->load->model('extension/module/passkeys');
		$data['credentials'] = $this->model_extension_module_passkeys->getCredentials(0, 50);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/passkeys', $data));
	}

	public function revoke() {
		$this->load->language('extension/module/passkeys');
		$json = array();

		if (!$this->user->hasPermission('modify', 'extension/module/passkeys')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$passkey_id = isset($this->request->post['passkey_id']) ? (int)$this->request->post['passkey_id'] : 0;
		if (!$json && $passkey_id <= 0) {
			$json['error'] = $this->language->get('error_not_found');
		}

		if (!$json) {
			$this->load->model('extension/module/passkeys');
			$this->model_extension_module_passkeys->deleteCredential($passkey_id);
			$json['success'] = $this->language->get('text_revoked');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install() {
		$this->load->model('extension/module/passkeys');
		$this->model_extension_module_passkeys->install();

		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('passkeys_login_button');
		$this->model_setting_event->deleteEventByCode('passkeys_account_panel');

		$this->model_setting_event->addEvent(
			'passkeys_login_button',
			'catalog/view/account/login/after',
			'extension/module/passkeys/injectLoginButton'
		);

		$this->model_setting_event->addEvent(
			'passkeys_account_panel',
			'catalog/view/account/account/after',
			'extension/module/passkeys/injectAccountPanel'
		);
	}

	public function uninstall() {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('passkeys_login_button');
		$this->model_setting_event->deleteEventByCode('passkeys_account_panel');

		$this->load->model('setting/setting');
		$this->model_setting_setting->deleteSetting('module_passkeys');

		$this->load->model('extension/module/passkeys');
		$this->model_extension_module_passkeys->uninstall();
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/passkeys')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		$rp_name = isset($this->request->post['module_passkeys_rp_name']) ? trim((string)$this->request->post['module_passkeys_rp_name']) : '';
		if ($rp_name === '' || utf8_strlen($rp_name) > 128) {
			$this->error['rp_name'] = $this->language->get('error_rp_name');
		}

		return !$this->error;
	}
}
