<?php
namespace Opencart\Catalog\Controller\Extension\B2bnetterms\Payment;

/**
 * Class B2bnetterms
 *
 * @package Opencart\Catalog\Controller\Extension\B2bnetterms\Payment
 */
class B2bnetterms extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return string
	 */
	public function index(): string {
		$this->load->language('extension/b2bnetterms/payment/b2bnetterms');
		$this->load->model('extension/b2bnetterms/payment/b2bnetterms');

		$profile = $this->model_extension_b2bnetterms_payment_b2bnetterms->getEffectiveCreditProfile();

		$data['language'] = $this->config->get('config_language');
		$data['require_po'] = (int)$this->config->get('payment_b2bnetterms_require_po');

		if ($profile) {
			$due_date = date('Y-m-d', strtotime('+' . $profile['net_days'] . ' days'));
			$formatted_credit = $this->currency->format($profile['available_credit'], $this->session->data['currency']);

			$data['terms_summary'] = sprintf($this->language->get('text_terms_summary'), $profile['net_days'], $due_date);
			$data['available_credit_text'] = sprintf($this->language->get('text_available_credit'), $formatted_credit);
			$data['spend_limit_text'] = ($profile['sub_spend_limit'] !== null && $profile['sub_spend_limit'] > 0)
				? sprintf($this->language->get('text_spend_limit'), $this->currency->format($profile['sub_spend_limit'], $this->session->data['currency']))
				: '';
		} else {
			$data['terms_summary'] = '';
			$data['available_credit_text'] = '';
			$data['spend_limit_text'] = '';
		}

		return $this->load->view('extension/b2bnetterms/payment/b2bnetterms', $data);
	}

	/**
	 * Confirm Net Terms Order
	 *
	 * @return void
	 */
	public function confirm(): void {
		$this->load->language('extension/b2bnetterms/payment/b2bnetterms');
		$this->load->model('extension/b2bnetterms/payment/b2bnetterms');

		$json = [];

		if (isset($this->session->data['order_id'])) {
			$this->load->model('checkout/order');
			$order_info = $this->model_checkout_order->getOrder((int)$this->session->data['order_id']);

			if (!$order_info) {
				$json['redirect'] = $this->url->link('checkout/failure', 'language=' . $this->config->get('config_language'), true);
				unset($this->session->data['order_id']);
			}
		} else {
			$order_info = [];
			$json['error'] = $this->language->get('error_order');
		}

		if (!isset($this->session->data['payment_method']) || $this->session->data['payment_method']['code'] !== 'b2bnetterms.b2bnetterms') {
			$json['error'] = $this->language->get('error_payment_method');
		}

		$po_number = trim((string)($this->request->post['po_number'] ?? ''));

		if (!$json && $this->config->get('payment_b2bnetterms_require_po') && $po_number === '') {
			$json['error'] = $this->language->get('error_po_required');
		}

		$profile = $this->model_extension_b2bnetterms_payment_b2bnetterms->getEffectiveCreditProfile();

		if (!$json && !$profile) {
			$json['error'] = $this->language->get('error_not_eligible');
		}

		if (!$json && $order_info && $profile) {
			$order_total = (float)$order_info['total'];

			if ($profile['available_credit'] < $order_total) {
				$json['error'] = $this->language->get('error_credit_limit');
			} elseif ($profile['sub_spend_limit'] !== null && $profile['sub_spend_limit'] > 0 && $profile['sub_spend_limit'] < $order_total) {
				$json['error'] = $this->language->get('error_spend_limit');
			}
		}

		if (!$json) {
			$order_id = (int)$this->session->data['order_id'];
			$effective_customer_id = (int)$profile['effective_customer_id'];
			$order_total = (float)$order_info['total'];
			$net_days = (int)$profile['net_days'];
			$due_date = date('Y-m-d', strtotime('+' . $net_days . ' days'));

			if (!$profile['has_account_row']) {
				$this->db->query("
					INSERT INTO `" . DB_PREFIX . "b2b_credit_account`
					SET `customer_id` = '" . $effective_customer_id . "',
						`company_name` = '" . $this->db->escape((string)($order_info['payment_company'] ?? '')) . "',
						`credit_limit` = '" . (float)$profile['credit_limit'] . "',
						`used_balance` = '" . $order_total . "',
						`net_days` = '" . $net_days . "',
						`status` = '1',
						`updated_at` = NOW()
				");
			} else {
				$this->db->query("
					UPDATE `" . DB_PREFIX . "b2b_credit_account`
					SET `used_balance` = `used_balance` + " . $order_total . ",
						`updated_at` = NOW()
					WHERE `customer_id` = '" . $effective_customer_id . "'
				");
			}

			$this->db->query("
				INSERT INTO `" . DB_PREFIX . "b2b_net_order`
				SET `order_id` = '" . $order_id . "',
					`customer_id` = '" . $effective_customer_id . "',
					`po_number` = '" . $this->db->escape($po_number) . "',
					`amount` = '" . $order_total . "',
					`due_date` = '" . $this->db->escape($due_date) . "',
					`paid_status` = '0',
					`created_at` = NOW()
			");

			$comment = sprintf(
				$this->language->get('text_comment'),
				$net_days,
				$po_number !== '' ? $po_number : 'N/A',
				$due_date
			);

			$this->load->model('checkout/order');
			$this->model_checkout_order->addHistory($order_id, (int)$this->config->get('payment_b2bnetterms_order_status_id'), $comment, true);

			$json['redirect'] = $this->url->link('checkout/success', 'language=' . $this->config->get('config_language'), true);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
