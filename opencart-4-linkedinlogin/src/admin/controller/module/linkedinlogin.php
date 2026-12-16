<?php
namespace Opencart\Admin\Controller\Extension\Linkedinlogin\Module;
/**
 * LinkedinLogin: LinkedIn OpenID Connect social sign-in, 3 button presets,
 * adjustable selector placement, and custom CSS styling.
 */
class Linkedinlogin extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/linkedinlogin/module/linkedinlogin';

	private function defaults(int $language_id): array {
		return [
			'module_linkedinlogin_status'            => 0,
			'module_linkedinlogin_client_id'         => '',
			'module_linkedinlogin_client_secret'     => '',
			'module_linkedinlogin_button_design'     => 'rounded',
			'module_linkedinlogin_position_selector' => '#form-login button[type="submit"]',
			'module_linkedinlogin_position_mode'     => 'after',
			'module_linkedinlogin_pages'             => 'login_checkout',
			'module_linkedinlogin_customer_group_id' => (int)$this->config->get('config_customer_group_id'),
			'module_linkedinlogin_newsletter'        => 0,
			'module_linkedinlogin_redirect'          => 'account/account',
			'module_linkedinlogin_custom_css'        => '',
			'module_linkedinlogin_text'              => [
				$language_id => [
					'button_label' => 'Sign in with LinkedIn'
				]
			]
		];
	}

	private function getStoreSettings(int $store_id, int $default_lang_id): array {
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_linkedinlogin', $store_id);
		if (!$saved && $store_id > 0) {
			$saved = $this->model_setting_setting->getSetting('module_linkedinlogin', 0);
		}

		$data = [];
		foreach ($this->defaults($default_lang_id) as $key => $value) {
			$data[$key] = array_key_exists($key, $saved) ? $saved[$key] : $value;
		}

		return $data;
	}

	public function index(): void {
		$this->load->language($this->route);

		$this->load->model('localisation/language');
		$this->load->model('customer/customer_group');
		$this->load->model('setting/store');

		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$store_id = max(0, (int)($this->request->get['store_id'] ?? 0));

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token . '&store_id=' . $store_id)]
		];

		$data['store_id'] = $store_id;
		$data['stores'] = [['store_id' => 0, 'name' => $this->language->get('text_default_store')]];
		$store_url = defined('HTTP_CATALOG') ? HTTP_CATALOG : '';
		foreach ($this->model_setting_store->getStores() as $store) {
			$data['stores'][] = ['store_id' => (int)$store['store_id'], 'name' => $store['name']];
			if ((int)$store['store_id'] === $store_id && !empty($store['url'])) {
				$store_url = $store['url'];
			}
		}

		$data['store_switch_url'] = html_entity_decode($this->url->link($this->route, $token), ENT_QUOTES, 'UTF-8');
		$data['save'] = $this->url->link($this->route . '.save', $token . '&store_id=' . $store_id);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');
		$data['callback_url'] = rtrim((string)$store_url, '/') . '/index.php?route=extension/linkedinlogin/module/linkedinlogin.callback';

		$languages = array_values($this->model_localisation_language->getLanguages());
		$data['languages'] = $languages;
		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		$default_lang_id = (int)$this->config->get('config_language_id');
		$data += $this->getStoreSettings($store_id, $default_lang_id);

		$fallback = reset($data['module_linkedinlogin_text']) ?: ['button_label' => 'Sign in with LinkedIn'];
		foreach ($languages as $lang) {
			$lid = (int)$lang['language_id'];
			if (empty($data['module_linkedinlogin_text'][$lid])) {
				$data['module_linkedinlogin_text'][$lid] = $fallback;
			}
		}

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
			$store_id = max(0, (int)($this->request->get['store_id'] ?? ($post['store_id'] ?? 0)));

			$design = (string)($post['module_linkedinlogin_button_design'] ?? 'rounded');
			if (!in_array($design, ['standard', 'metro', 'rounded'], true)) {
				$design = 'rounded';
			}

			$mode = (string)($post['module_linkedinlogin_position_mode'] ?? 'after');
			if (!in_array($mode, ['after', 'before', 'append', 'prepend'], true)) {
				$mode = 'after';
			}

			$pages = ($post['module_linkedinlogin_pages'] ?? 'login_checkout') === 'all' ? 'all' : 'login_checkout';
			$redirect = ($post['module_linkedinlogin_redirect'] ?? 'account/account') === 'checkout/checkout' ? 'checkout/checkout' : 'account/account';

			$texts = [];
			foreach ((array)($post['module_linkedinlogin_text'] ?? []) as $lid => $row) {
				$texts[(int)$lid] = [
					'button_label' => trim(html_entity_decode((string)($row['button_label'] ?? 'Sign in with LinkedIn'), ENT_QUOTES, 'UTF-8'))
				];
			}

			$this->load->model('setting/setting');
			$this->model_setting_setting->editSetting('module_linkedinlogin', [
				'module_linkedinlogin_status'            => (int)!empty($post['module_linkedinlogin_status']),
				'module_linkedinlogin_client_id'         => trim((string)($post['module_linkedinlogin_client_id'] ?? '')),
				'module_linkedinlogin_client_secret'     => trim((string)($post['module_linkedinlogin_client_secret'] ?? '')),
				'module_linkedinlogin_button_design'     => $design,
				'module_linkedinlogin_position_selector' => trim(html_entity_decode((string)($post['module_linkedinlogin_position_selector'] ?? '#form-login button[type="submit"]'), ENT_QUOTES, 'UTF-8')),
				'module_linkedinlogin_position_mode'     => $mode,
				'module_linkedinlogin_pages'             => $pages,
				'module_linkedinlogin_customer_group_id' => max(1, (int)($post['module_linkedinlogin_customer_group_id'] ?? $this->config->get('config_customer_group_id'))),
				'module_linkedinlogin_newsletter'        => (int)!empty($post['module_linkedinlogin_newsletter']),
				'module_linkedinlogin_redirect'          => $redirect,
				'module_linkedinlogin_custom_css'        => html_entity_decode((string)($post['module_linkedinlogin_custom_css'] ?? ''), ENT_QUOTES, 'UTF-8'),
				'module_linkedinlogin_text'              => $texts
			], $store_id);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('linkedinlogin_render');

		$this->model_setting_event->addEvent([
			'code'        => 'linkedinlogin_render',
			'description' => 'LinkedinLogin: place LinkedIn login button on storefront pages',
			'trigger'     => 'catalog/view/common/footer/after',
			'action'      => 'extension/linkedinlogin/module/linkedinlogin.renderButton',
			'status'      => 1,
			'sort_order'  => 20
		]);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('linkedinlogin_render');
	}
}
