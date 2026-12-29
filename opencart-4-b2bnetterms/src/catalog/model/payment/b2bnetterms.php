<?php
namespace Opencart\Catalog\Model\Extension\B2bnetterms\Payment;

/**
 * Class B2bnetterms
 *
 * @package Opencart\Catalog\Model\Extension\B2bnetterms\Payment
 */
class B2bnetterms extends \Opencart\System\Engine\Model {
	/**
	 * Resolve effective credit account for the currently logged-in customer
	 * (supports direct corporate accounts and company sub-accounts).
	 *
	 * @return array<string, mixed>|null
	 */
	public function getEffectiveCreditProfile(): ?array {
		if (!$this->customer->isLogged()) {
			return null;
		}

		$allowed_raw = (string)$this->config->get('payment_b2bnetterms_allowed_group_ids');
		$allowed_groups = array_filter(array_map('intval', explode(',', $allowed_raw)));
		$customer_group_id = (int)$this->customer->getGroupId();

		if ($allowed_groups && !in_array($customer_group_id, $allowed_groups, true)) {
			return null;
		}

		$customer_id = (int)$this->customer->getId();
		$customer_email = strtolower(trim((string)$this->customer->getEmail()));
		$effective_customer_id = $customer_id;
		$subaccount_spend_limit = null;

		if ($customer_email !== '') {
			$sub_query = $this->db->query("
				SELECT * FROM `" . DB_PREFIX . "b2b_subaccount`
				WHERE `sub_email` = '" . $this->db->escape($customer_email) . "'
				LIMIT 1
			");

			if ($sub_query->num_rows) {
				if ((int)$sub_query->row['status'] !== 1) {
					return null;
				}
				$effective_customer_id = (int)$sub_query->row['parent_customer_id'];
				$subaccount_spend_limit = (float)$sub_query->row['spend_limit'];
			}
		}

		$acc_query = $this->db->query("
			SELECT * FROM `" . DB_PREFIX . "b2b_credit_account`
			WHERE `customer_id` = '" . $effective_customer_id . "'
			LIMIT 1
		");

		if ($acc_query->num_rows) {
			if ((int)$acc_query->row['status'] !== 1) {
				return null;
			}
			$credit_limit = (float)$acc_query->row['credit_limit'];
			$used_balance = (float)$acc_query->row['used_balance'];
			$net_days = max(1, (int)$acc_query->row['net_days']);
			$has_account_row = true;
		} else {
			$credit_limit = (float)$this->config->get('payment_b2bnetterms_default_credit_limit');
			$used_balance = 0.0;
			$net_days = max(1, (int)$this->config->get('payment_b2bnetterms_default_net_days'));
			$has_account_row = false;
		}

		$available_credit = max(0.0, $credit_limit - $used_balance);

		return [
			'effective_customer_id' => $effective_customer_id,
			'credit_limit'          => $credit_limit,
			'used_balance'          => $used_balance,
			'available_credit'      => $available_credit,
			'net_days'              => $net_days,
			'sub_spend_limit'       => $subaccount_spend_limit,
			'has_account_row'       => $has_account_row
		];
	}

	/**
	 * Get Methods (OpenCart 4.1+ signature).
	 *
	 * @param array<string, mixed> $address
	 *
	 * @return array<string, mixed>
	 */
	public function getMethods(array $address = []): array {
		$this->load->language('extension/b2bnetterms/payment/b2bnetterms');

		if (!$this->config->get('payment_b2bnetterms_status')) {
			return [];
		}

		$profile = $this->getEffectiveCreditProfile();

		if (!$profile) {
			return [];
		}

		$cart_total = (float)$this->cart->getTotal();

		if ($profile['available_credit'] < $cart_total) {
			return [];
		}

		if ($profile['sub_spend_limit'] !== null && $profile['sub_spend_limit'] > 0 && $profile['sub_spend_limit'] < $cart_total) {
			return [];
		}

		$formatted_credit = $this->currency->format($profile['available_credit'], $this->session->data['currency']);
		$title = sprintf($this->language->get('text_title'), $profile['net_days'], $formatted_credit);

		$option_data['b2bnetterms'] = [
			'code' => 'b2bnetterms.b2bnetterms',
			'name' => $title
		];

		return [
			'code'       => 'b2bnetterms',
			'name'       => $this->language->get('heading_title'),
			'option'     => $option_data,
			'sort_order' => $this->config->get('payment_b2bnetterms_sort_order')
		];
	}
}
