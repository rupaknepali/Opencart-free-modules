<?php
namespace Opencart\Catalog\Controller\Extension\Primemember\Account;
use Opencart\System\Library\Extension\Primemember\Membership;
/**
 * The "Become a Prime member" page: plans, benefits, the member's status and coupons, and where
 * the member wants notifications (email only, WhatsApp or Viber).
 */
class Prime extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/primemember/account/prime';

	public function index(): void {
		$membership = new Membership($this->registry);

		$language = 'language=' . $this->config->get('config_language');

		if (!$membership->enabled()) {
			$this->response->redirect($this->url->link('common/home', $language));
		}

		$this->load->language($this->route);

		$this->document->setTitle($this->language->get('heading_title'));
		$this->document->setDescription($this->language->get('meta_description'));

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/home', $language)]
		];

		if ($this->customer->isLogged()) {
			$data['breadcrumbs'][] = ['text' => $this->language->get('text_account'), 'href' => $this->url->link('account/account', $language . (isset($this->session->data['customer_token']) ? '&customer_token=' . $this->session->data['customer_token'] : ''))];
		}

		$data['breadcrumbs'][] = ['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $language)];

		$customer_id = (int)$this->customer->getId();
		$member = $customer_id ? $membership->member($customer_id) : [];
		$active = $membership->isActive($customer_id);

		$data['logged'] = $this->customer->isLogged();
		$data['active'] = $active;
		$data['expired'] = $member && !$active;
		$data['firstname'] = $this->customer->getFirstName();

		if ($member) {
			$data['plan'] = $member['plan'] ? htmlspecialchars($member['plan'], ENT_QUOTES, 'UTF-8') : $this->language->get('heading_title');
			$data['date_end'] = date($this->language->get('date_format_short'), strtotime($member['date_end']));
			$data['days_left'] = $active ? max(0, (int)ceil((strtotime($member['date_end']) - time()) / 86400)) : 0;
		}

		if ($active) {
			$data['status_text'] = sprintf($this->language->get('text_status_active'), $data['plan'], $data['date_end'], $data['days_left']);
			$data['button'] = $this->language->get('button_renew');
		} elseif ($member) {
			$data['status_text'] = sprintf($this->language->get('text_status_expired'), $data['date_end']);
			$data['button'] = $this->language->get('button_renew');
		} elseif ($data['logged']) {
			$data['status_text'] = $this->language->get('text_status_upgrade');
			$data['button'] = $this->language->get('button_upgrade');
		} else {
			$data['status_text'] = $this->language->get('text_status_guest');
			$data['button'] = $this->language->get('button_join');
		}

		$data['benefits'] = array_values(array_filter(array_map('trim', preg_split('/\R/', $membership->text('benefits')))));

		$data['plans'] = [];

		foreach ($membership->plans(true) as $plan) {
			$unit = $this->language->get('text_' . $plan['unit'] . ((int)$plan['duration'] == 1 ? '' : 's'));

			$data['plans'][] = [
				'name'     => $plan['name'],
				'duration' => (int)$plan['duration'] . ' ' . $unit,
				'price'    => $this->currency->format((float)$plan['price'], $this->session->data['currency']),
				'join'     => $this->url->link($this->route . '.join', $language . '&plan_id=' . (int)$plan['plan_id'])
			];
		}

		// Member-only coupons
		$data['coupons'] = [];

		if ($active) {
			foreach ($membership->coupons() as $coupon) {
				$data['coupons'][] = [
					'name'     => $coupon['name'],
					'code'     => $coupon['code'],
					'discount' => $coupon['type'] == 'P' ? rtrim(rtrim(number_format((float)$coupon['discount'], 2, '.', ''), '0'), '.') . '%' : $this->currency->format((float)$coupon['discount'], $this->session->data['currency']),
					'date_end' => $coupon['date_end'] != '0000-00-00' ? date($this->language->get('date_format_short'), strtotime($coupon['date_end'])) : ''
				];
			}
		}

		// Notification preference
		$data['contact_form'] = '';

		$channels = array_values(array_intersect(['whatsapp', 'viber'], (array)$membership->get('channels')));

		if ($data['logged'] && $channels) {
			$contact = $membership->contact($customer_id) + ['channel' => '', 'phone' => ''];

			$form = [
				'channels' => $channels,
				'contact'  => ['channel' => $contact['channel'], 'phone' => $contact['phone'] !== '' ? $contact['phone'] : $this->customer->getTelephone()],
				'form'     => true,
				'action'   => $this->url->link($this->route . '.contact', $language),
				'href'     => ''
			];

			foreach ($this->language->all() as $key => $value) {
				if (!isset($form[$key])) {
					$form[$key] = $value;
				}
			}

			$data['contact_form'] = $this->load->view('extension/primemember/account/prime_contact', $form);
		}

		$data['login'] = $this->url->link('account/login', $language);
		$data['register'] = $this->url->link('account/register', $language);

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	/**
	 * Puts the plan in the cart. Guests log in (or register) first: a membership belongs to an account.
	 */
	public function join(): void {
		$membership = new Membership($this->registry);

		$language = 'language=' . $this->config->get('config_language');
		$plan = $membership->plan((int)($this->request->get['plan_id'] ?? 0));

		if (!$membership->enabled() || !$plan || !$plan['status'] || !$plan['product_id']) {
			$this->response->redirect($this->url->link($this->route, $language));
		}

		if (!$this->customer->isLogged()) {
			$this->session->data['redirect'] = $this->url->link($this->route . '.join', $language . '&plan_id=' . (int)$plan['plan_id']);

			$this->response->redirect($this->url->link('account/login', $language));
		}

		// One plan in the cart at a time; buying 2 of the same plan adds the time twice.
		foreach ($this->cart->getProducts() as $product) {
			if (isset($membership->planProducts()[(int)$product['product_id']])) {
				$this->cart->remove($product['cart_id']);
			}
		}

		$this->cart->add((int)$plan['product_id'], 1);

		unset($this->session->data['shipping_method'], $this->session->data['shipping_methods'], $this->session->data['payment_method'], $this->session->data['payment_methods']);

		$this->response->redirect($this->url->link('checkout/cart', $language));
	}

	/**
	 * Saves the member's messaging app and phone number (AJAX).
	 */
	public function contact(): void {
		$this->load->language($this->route);

		$json = [];

		$membership = new Membership($this->registry);

		if (!$this->customer->isLogged() || $this->request->server['REQUEST_METHOD'] != 'POST') {
			$json['error']['warning'] = $this->language->get('error_login');
		}

		$channel = (string)($this->request->post['primemember_channel'] ?? '');
		$phone = trim((string)($this->request->post['primemember_phone'] ?? ''));

		if ($channel && !in_array($channel, (array)$membership->get('channels'))) {
			$channel = '';
		}

		if (!$json && $channel && strlen(preg_replace('/\D/', '', $phone)) < 7) {
			$json['error']['primemember_phone'] = $this->language->get('error_phone');
		}

		if (!$json) {
			$membership->saveContact((int)$this->customer->getId(), $channel, $phone);

			$json['success'] = $this->language->get('text_contact_saved');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
