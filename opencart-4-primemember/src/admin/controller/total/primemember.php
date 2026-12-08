<?php
namespace Opencart\Admin\Controller\Extension\Primemember\Total;
/**
 * Prime Membership discount: the order total line that applies the member discount rules.
 * The rules themselves are set in the Prime Membership module (Discounts tab).
 */
class Primemember extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/primemember/total/primemember';

	public function index(): void {
		$this->load->language($this->route);

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=total')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=total');
		$data['module'] = $this->url->link('extension/primemember/module/primemember', $token);

		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('total_primemember');

		$data['total_primemember_status'] = $saved['total_primemember_status'] ?? 0;
		$data['total_primemember_title'] = $saved['total_primemember_title'] ?? 'Prime member discount';
		$data['total_primemember_sort_order'] = $saved['total_primemember_sort_order'] ?? 2;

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
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('total_primemember', [
				'total_primemember_status'     => (int)!empty($this->request->post['total_primemember_status']),
				'total_primemember_title'      => trim((string)($this->request->post['total_primemember_title'] ?? '')),
				'total_primemember_sort_order' => (int)($this->request->post['total_primemember_sort_order'] ?? 2)
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model('setting/setting');

		if (!$this->model_setting_setting->getSetting('total_primemember')) {
			$this->model_setting_setting->editSetting('total_primemember', ['total_primemember_status' => 1, 'total_primemember_sort_order' => 2]);
		}
	}
}
