<?php
namespace Opencart\Admin\Controller\Extension\Giftcards\Total;
/**
 * Admin Controller for GiftCards Order Total extension.
 */
class Giftcards extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/giftcards/total/giftcards';

	private array $defaults = [
		'total_giftcards_status'       => 0,
		'total_giftcards_expiry_days'  => 365,
		'total_giftcards_product_id'   => 0,
		'total_giftcards_sort_order'   => 6
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_giftcards_total_giftcards;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=total')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['issue_url'] = $this->url->link($this->route . '.issueCard', $token);
		$data['delete_url'] = $this->url->link($this->route . '.deleteCard', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=total');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('total_giftcards');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}

		$this->load->model('catalog/product');
		$data['products'] = $this->model_catalog_product->getProducts(['start' => 0, 'limit' => 200, 'sort' => 'pd.name']);
		$data['summary'] = $this->model()->getSummary();
		$data['cards'] = $this->model()->getCards(100);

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
			$this->load->model('setting/setting');
			$this->model_setting_setting->editSetting('total_giftcards', [
				'total_giftcards_status'      => (int)!empty($post['total_giftcards_status']),
				'total_giftcards_expiry_days' => max(1, (int)($post['total_giftcards_expiry_days'] ?? 365)),
				'total_giftcards_product_id'  => (int)($post['total_giftcards_product_id'] ?? 0),
				'total_giftcards_sort_order'  => (int)($post['total_giftcards_sort_order'] ?? 6)
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function issueCard(): void {
		$this->load->language($this->route);
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$p = $this->request->post;
			$amt = (float)($p['amount'] ?? 0);
			if ($amt <= 0) {
				$json['error'] = $this->language->get('error_amount');
			} else {
				try {
					$code = $this->model()->createCard([
						'code'            => trim(html_entity_decode((string)($p['code'] ?? ''), ENT_QUOTES, 'UTF-8')),
						'recipient_name'  => trim(html_entity_decode((string)($p['recipient_name'] ?? ''), ENT_QUOTES, 'UTF-8')),
						'recipient_email' => trim(html_entity_decode((string)($p['recipient_email'] ?? ''), ENT_QUOTES, 'UTF-8')),
						'sender_name'     => trim(html_entity_decode((string)($p['sender_name'] ?? 'Store Admin'), ENT_QUOTES, 'UTF-8')),
						'theme'           => trim(html_entity_decode((string)($p['theme'] ?? 'Classic'), ENT_QUOTES, 'UTF-8')),
						'message'         => trim(html_entity_decode((string)($p['message'] ?? ''), ENT_QUOTES, 'UTF-8')),
						'amount'          => $amt,
						'expiry_days'     => max(1, (int)$this->config->get('total_giftcards_expiry_days'))
					]);
					$json['success'] = sprintf($this->language->get('text_issued'), $code);
				} catch (\Throwable $e) {
					$json['error'] = 'Gift card code already exists or could not be created.';
				}
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteCard(): void {
		$this->load->language($this->route);
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->model()->deleteCard((int)($this->request->post['card_id'] ?? 0));
			$json['success'] = $this->language->get('text_deleted');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function events(): array {
		return [
			'giftcards_cart'       => ['catalog/view/checkout/cart_list/after', 'extension/giftcards/total/giftcards.widget'],
			'giftcards_checkout'   => ['catalog/view/checkout/checkout/after', 'extension/giftcards/total/giftcards.widget'],
			'giftcards_order_pre'  => ['catalog/model/checkout/order.addHistory/before', 'extension/giftcards/total/giftcards.onOrderHistory'],
			'giftcards_account'    => ['catalog/view/account/account/after', 'extension/giftcards/total/giftcards.accountCard']
		];
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		foreach ($this->events() as $code => [$trigger, $action]) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent([
				'code'        => $code,
				'description' => 'GiftCards Balance Redemption & Issuance',
				'trigger'     => $trigger,
				'action'      => $action,
				'status'      => 1,
				'sort_order'  => 5
			]);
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
