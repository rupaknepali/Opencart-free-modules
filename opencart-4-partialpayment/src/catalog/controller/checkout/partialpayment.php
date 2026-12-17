<?php
namespace Opencart\Catalog\Controller\Extension\Partialpayment\Checkout;

class Partialpayment extends \Opencart\System\Engine\Controller {
	private function ensureTable(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "partialpayment_order` (
			`partial_id` INT(11) NOT NULL AUTO_INCREMENT,
			`order_id` INT(11) NOT NULL,
			`full_total` DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
			`deposit_paid` DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
			`balance_due` DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
			`currency_code` VARCHAR(3) NOT NULL DEFAULT 'USD',
			`status` VARCHAR(16) NOT NULL DEFAULT 'pending',
			`date_added` DATETIME NOT NULL,
			PRIMARY KEY (`partial_id`),
			UNIQUE KEY `order_id` (`order_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	private function computeFullOrderTotal(): float {
		$this->load->model('checkout/cart');
		// Temporarily bypass partialpayment deduction to know full pre-deposit order total.
		$prev = $this->session->data['partialpayment_use'] ?? null;
		unset($this->session->data['partialpayment_use']);
		$was_mandatory = $this->config->get('total_partialpayment_mode');
		if ($was_mandatory === 'mandatory') {
			$this->config->set('total_partialpayment_mode', 'optional');
		}
		$totals = [];
		$taxes = $this->cart->getTaxes();
		$total = 0.0;
		($this->model_checkout_cart->getTotals)($totals, $taxes, $total);
		if ($was_mandatory === 'mandatory') {
			$this->config->set('total_partialpayment_mode', 'mandatory');
		}
		if ($prev !== null) {
			$this->session->data['partialpayment_use'] = $prev;
		}
		return (float)$total;
	}

	public function checkout(string &$route, array &$args, mixed &$output): void {
		if (!$this->config->get('total_partialpayment_status') || !$this->cart->hasProducts()) {
			return;
		}
		if (($pos = strpos($output, '<div id="checkout-confirm">')) === false) {
			return;
		}

		$full_total = $this->computeFullOrderTotal();
		$this->load->model('extension/partialpayment/total/partialpayment');
		if (!$this->model_extension_partialpayment_total_partialpayment->isEligible($full_total)) {
			return;
		}

		$split = $this->model_extension_partialpayment_total_partialpayment->calculateSplit($full_total);
		if ($split['balance'] <= 0) {
			return;
		}

		$curr = $this->session->data['currency'];
		$data = [
			'mode'        => $this->config->get('total_partialpayment_mode') === 'mandatory' ? 'mandatory' : 'optional',
			'use_deposit' => !empty($this->session->data['partialpayment_use']) || $this->config->get('total_partialpayment_mode') === 'mandatory',
			'full_total'  => $this->currency->format($full_total, $curr),
			'deposit'     => $this->currency->format($split['deposit'], $curr),
			'balance'     => $this->currency->format($split['balance'], $curr),
			'toggle_url'  => $this->url->link('extension/partialpayment/checkout/partialpayment.toggle', 'language=' . $this->config->get('config_language'), true),
			'language'    => $this->config->get('config_language')
		];

		$view = $this->load->view('extension/partialpayment/checkout/partialpayment', $data);
		$output = substr_replace($output, $view, $pos, 0);
	}

	public function toggle(): void {
		$use = !empty($this->request->post['use_deposit']);
		if ($use) {
			$this->session->data['partialpayment_use'] = 1;
		} else {
			unset($this->session->data['partialpayment_use'], $this->session->data['partialpayment_snapshot']);
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(['success' => true]));
	}

	public function addOrder(string &$route, array &$args, mixed &$output): void {
		$this->storeOrder((int)$output);
	}

	public function editOrder(string &$route, array &$args, mixed &$output): void {
		$this->storeOrder((int)($args[0] ?? 0));
	}

	private function storeOrder(int $order_id): void {
		if (!$order_id) {
			return;
		}
		$this->ensureTable();
		$this->db->query("DELETE FROM `" . DB_PREFIX . "partialpayment_order` WHERE `order_id` = '" . $order_id . "'");

		$row = $this->db->query("SELECT `value` FROM `" . DB_PREFIX . "order_total` WHERE `order_id` = '" . $order_id . "' AND `code` = 'partialpayment'")->row;
		if (!$row || (float)$row['value'] >= 0) {
			return;
		}
		$ord = $this->db->query("SELECT `total`, `currency_code` FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . $order_id . "'")->row;
		if (!$ord) {
			return;
		}
		$balance = abs((float)$row['value']);
		$deposit = (float)$ord['total'];
		$full = $deposit + $balance;

		$this->db->query("INSERT INTO `" . DB_PREFIX . "partialpayment_order` SET
			`order_id` = '" . $order_id . "',
			`full_total` = '" . $full . "',
			`deposit_paid` = '" . $deposit . "',
			`balance_due` = '" . $balance . "',
			`currency_code` = '" . $this->db->escape($ord['currency_code']) . "',
			`status` = 'pending',
			`date_added` = NOW()");
	}

	public function success(string &$route, array &$args): void {
		unset($this->session->data['partialpayment_use'], $this->session->data['partialpayment_snapshot']);
	}

	private function getOrderRecord(int $order_id): array {
		if (!$order_id) {
			return [];
		}
		$this->ensureTable();
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "partialpayment_order` WHERE `order_id` = '" . $order_id . "'")->row;
	}

	public function mail(string &$route, array &$args, string &$code): void {
		$order_id = (int)($args['order_id'] ?? 0);
		$rec = $this->getOrderRecord($order_id);
		if (!$rec) {
			return;
		}
		$curr = $rec['currency_code'] ?: $this->config->get('config_currency');
		$note = '<strong>Partial Payment Summary:</strong> Full Order Total ' . htmlspecialchars($this->currency->format((float)$rec['full_total'], $curr)) . ' | Deposit Charged Now: ' . htmlspecialchars($this->currency->format((float)$rec['deposit_paid'], $curr)) . ' | Remaining Balance Due Later: <strong>' . htmlspecialchars($this->currency->format((float)$rec['balance_due'], $curr)) . '</strong>';
		$args['comment'] = (!empty($args['comment']) ? $args['comment'] . '<br/><br/>' : '') . $note;
	}

	public function accountOrderInfo(string &$route, array &$args, mixed &$output): void {
		$order_id = (int)($this->request->get['order_id'] ?? 0);
		$rec = $this->getOrderRecord($order_id);
		if (!$rec) {
			return;
		}
		$curr = $rec['currency_code'] ?: $this->config->get('config_currency');
		$alert = '<div class="alert ' . ($rec['status'] === 'paid' ? 'alert-success' : 'alert-warning') . ' mb-3"><strong>Partial Payment Plan:</strong> Full Total ' . htmlspecialchars($this->currency->format((float)$rec['full_total'], $curr)) . ' | Deposit Paid ' . htmlspecialchars($this->currency->format((float)$rec['deposit_paid'], $curr)) . ' | Remaining Balance Due: <strong>' . htmlspecialchars($this->currency->format((float)$rec['balance_due'], $curr)) . '</strong> (' . strtoupper(htmlspecialchars($rec['status'])) . ')</div>';
		if (($pos = strpos($output, '<h1>')) !== false) {
			$output = substr_replace($output, $alert, $pos, 0);
		}
	}
}
