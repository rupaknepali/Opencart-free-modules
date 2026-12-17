<?php
/**
 * Admin Controller for GiftCards on OpenCart 3.0.x.
 */
class ControllerExtensionTotalGiftcards extends Controller {
	private $route = 'extension/total/giftcards';

	private $defaults = array(
		'total_giftcards_status'      => 0,
		'total_giftcards_expiry_days' => 365,
		'total_giftcards_product_id'  => 0,
		'total_giftcards_sort_order'  => 6
	);

	private function model() {
		$this->load->model($this->route);
		return $this->model_extension_total_giftcards;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$this->load->model('setting/setting');

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->user->hasPermission('modify', $this->route)) {
			$post = $this->request->post;
			$this->model_setting_setting->editSetting('total_giftcards', array(
				'total_giftcards_status'      => (int)!empty($post['total_giftcards_status']),
				'total_giftcards_expiry_days' => max(1, (int)($post['total_giftcards_expiry_days'] ?? 365)),
				'total_giftcards_product_id'  => (int)($post['total_giftcards_product_id'] ?? 0),
				'total_giftcards_sort_order'  => (int)($post['total_giftcards_sort_order'] ?? 6)
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link($this->route, $token, true));
		}

		$data['success'] = $this->session->data['success'] ?? '';
		unset($this->session->data['success']);
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=total', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token, true))
		);

		$data['action'] = $this->url->link($this->route, $token, true);
		$data['issue_url'] = html_entity_decode($this->url->link($this->route . '/issueCard', $token, true), ENT_QUOTES, 'UTF-8');
		$data['delete_url'] = html_entity_decode($this->url->link($this->route . '/deleteCard', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=total', true);

		$saved = $this->model_setting_setting->getSetting('total_giftcards');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$this->load->model('catalog/product');
		$data['products'] = $this->model_catalog_product->getProducts(array('start' => 0, 'limit' => 200, 'sort' => 'pd.name'));
		$data['summary'] = $this->model()->getSummary();
		$data['cards'] = $this->model()->getCards(100);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function issueCard(): void {
		$this->load->language($this->route);
		$json = array();
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$p = $this->request->post;
			$amt = (float)($p['amount'] ?? 0);
			if ($amt <= 0) {
				$json['error'] = $this->language->get('error_amount');
			} else {
				try {
					$code = $this->model()->createCard(array(
						'code' => trim(html_entity_decode((string)($p['code'] ?? ''), ENT_QUOTES, 'UTF-8')),
						'recipient_name' => trim(html_entity_decode((string)($p['recipient_name'] ?? ''), ENT_QUOTES, 'UTF-8')),
						'recipient_email' => trim(html_entity_decode((string)($p['recipient_email'] ?? ''), ENT_QUOTES, 'UTF-8')),
						'theme' => trim(html_entity_decode((string)($p['theme'] ?? 'Classic'), ENT_QUOTES, 'UTF-8')),
						'message' => trim(html_entity_decode((string)($p['message'] ?? ''), ENT_QUOTES, 'UTF-8')),
						'amount' => $amt,
						'expiry_days' => max(1, (int)$this->config->get('total_giftcards_expiry_days'))
					));
					$json['success'] = sprintf($this->language->get('text_issued'), $code);
				} catch (Throwable $e) {
					$json['error'] = 'Gift card code already exists.';
				}
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteCard(): void {
		$this->load->language($this->route);
		$json = array();
		if ($this->user->hasPermission('modify', $this->route)) {
			$this->model()->deleteCard((int)($this->request->post['card_id'] ?? 0));
			$json['success'] = $this->language->get('text_deleted');
		} else {
			$json['error'] = $this->language->get('error_permission');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function events(): array {
		return array(
			'giftcards_cart'      => array('catalog/view/checkout/cart/after', 'extension/total/giftcards/widget'),
			'giftcards_checkout'  => array('catalog/view/checkout/confirm/after', 'extension/total/giftcards/widget'),
			'giftcards_order_pre' => array('catalog/model/checkout/order/addOrderHistory/before', 'extension/total/giftcards/onOrderHistory'),
			'giftcards_account'   => array('catalog/view/account/account/after', 'extension/total/giftcards/accountCard')
		);
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		foreach ($this->events() as $code => $pair) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent($code, $pair[0], $pair[1]);
		}
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('total_giftcards', $this->defaults);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}
