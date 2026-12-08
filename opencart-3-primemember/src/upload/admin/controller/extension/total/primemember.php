<?php
/**
 * Prime Membership discount for OpenCart 3.0.x: the order total line that applies the member
 * discount rules. The rules themselves are set in the Prime Membership module (Discounts tab).
 */
class ControllerExtensionTotalPrimemember extends Controller {
	private $route = 'extension/total/primemember';

	public function index() {
		$this->load->language($this->route);

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=total', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token, true))
		);

		$data['save'] = html_entity_decode($this->url->link($this->route . '/save', $token, true), ENT_QUOTES, 'UTF-8');
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=total', true);
		$data['module'] = $this->url->link('extension/module/primemember', $token, true);

		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('total_primemember');

		$data['total_primemember_status'] = isset($saved['total_primemember_status']) ? $saved['total_primemember_status'] : 0;
		$data['total_primemember_title'] = isset($saved['total_primemember_title']) ? $saved['total_primemember_title'] : 'Prime member discount';
		$data['total_primemember_sort_order'] = isset($saved['total_primemember_sort_order']) ? $saved['total_primemember_sort_order'] : 2;

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function save() {
		$this->load->language($this->route);

		$json = array();

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		} else {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('total_primemember', array(
				'total_primemember_status'     => (int)!empty($this->request->post['total_primemember_status']),
				'total_primemember_title'      => isset($this->request->post['total_primemember_title']) ? trim($this->request->post['total_primemember_title']) : '',
				'total_primemember_sort_order' => isset($this->request->post['total_primemember_sort_order']) ? (int)$this->request->post['total_primemember_sort_order'] : 2
			));

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
