<?php
namespace Opencart\Admin\Controller\Extension\Passkeys\Module;

class Passkeys extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$this->load->language('extension/passkeys/module/passkeys');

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
			'href' => $this->url->link('extension/passkeys/module/passkeys', 'user_token=' . $this->session->data['user_token'])
		];

		$data['save']   = $this->url->link('extension/passkeys/module/passkeys.save', 'user_token=' . $this->session->data['user_token']);
		$data['revoke'] = str_replace('&amp;', '&', $this->url->link('extension/passkeys/module/passkeys.revoke', 'user_token=' . $this->session->data['user_token']));
		$data['back']   = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module');

		$this->load->model('setting/setting');
		$settings = $this->model_setting_setting->getSetting('module_passkeys');

		$defaults = [
			'module_passkeys_status'            => 0,
			'module_passkeys_rp_name'           => 'Webocreation Store',
			'module_passkeys_rp_id'             => '',
			'module_passkeys_admin_login'       => 1,
			'module_passkeys_customer_login'    => 1,
			'module_passkeys_user_verification' => 'preferred',
		];

		foreach ($defaults as $key => $default) {
			$data[$key] = array_key_exists($key, $settings) ? $settings[$key] : $default;
		}

		$this->load->model('extension/passkeys/module/passkeys');
		$data['credentials'] = $this->model_extension_passkeys_module_passkeys->getCredentials(0, 50);

		$data['header']      = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer']      = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/passkeys/module/passkeys', $data));
	}

	public function save(): void {
		$this->load->language('extension/passkeys/module/passkeys');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/passkeys/module/passkeys')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$rp_name = trim((string)($this->request->post['module_passkeys_rp_name'] ?? ''));
		if ($rp_name === '' || mb_strlen($rp_name) > 128) {
			$json['error']['rp_name'] = $this->language->get('error_rp_name');
		}

		$uv = (string)($this->request->post['module_passkeys_user_verification'] ?? 'preferred');
		if (!in_array($uv, ['required', 'preferred', 'discouraged'], true)) {
			$uv = 'preferred';
		}

		if (!$json) {
			$this->load->model('setting/setting');
			$this->model_setting_setting->editSetting('module_passkeys', [
				'module_passkeys_status'            => (int)($this->request->post['module_passkeys_status'] ?? 0),
				'module_passkeys_rp_name'           => $rp_name,
				'module_passkeys_rp_id'             => trim((string)($this->request->post['module_passkeys_rp_id'] ?? '')),
				'module_passkeys_admin_login'       => (int)($this->request->post['module_passkeys_admin_login'] ?? 0),
				'module_passkeys_customer_login'    => (int)($this->request->post['module_passkeys_customer_login'] ?? 0),
				'module_passkeys_user_verification' => $uv,
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function revoke(): void {
		$this->load->language('extension/passkeys/module/passkeys');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/passkeys/module/passkeys')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$passkey_id = (int)($this->request->post['passkey_id'] ?? 0);
		if (!$json && $passkey_id <= 0) {
			$json['error'] = $this->language->get('error_not_found');
		}

		if (!$json) {
			$this->load->model('extension/passkeys/module/passkeys');
			$this->model_extension_passkeys_module_passkeys->deleteCredential($passkey_id);
			$json['success'] = $this->language->get('text_revoked');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model('extension/passkeys/module/passkeys');
		$this->model_extension_passkeys_module_passkeys->install();

		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('passkeys_login_button');
		$this->model_setting_event->deleteEventByCode('passkeys_account_panel');

		$this->model_setting_event->addEvent([
			'code'        => 'passkeys_login_button',
			'description' => 'Inject Sign in with Passkey button on customer login page',
			'trigger'     => 'catalog/view/account/login/after',
			'action'      => 'extension/passkeys/module/passkeys.injectLoginButton',
			'status'      => 1,
			'sort_order'  => 1
		]);

		$this->model_setting_event->addEvent([
			'code'        => 'passkeys_account_panel',
			'description' => 'Inject Manage Passkeys panel on customer account page',
			'trigger'     => 'catalog/view/account/account/after',
			'action'      => 'extension/passkeys/module/passkeys.injectAccountPanel',
			'status'      => 1,
			'sort_order'  => 1
		]);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('passkeys_login_button');
		$this->model_setting_event->deleteEventByCode('passkeys_account_panel');

		$this->load->model('setting/setting');
		$this->model_setting_setting->deleteSetting('module_passkeys');

		$this->load->model('extension/passkeys/module/passkeys');
		$this->model_extension_passkeys_module_passkeys->uninstall();
	}
}
