<?php
class ControllerExtensionCheckoutPartialpayment extends Controller {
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
		$this->load->model('setting/extension');
		$prev = $this->session->data['partialpayment_use'] ?? null;
		unset($this->session->data['partialpayment_use']);
		$was_mode = $this->config->get('total_partialpayment_mode');
		if ($was_mode === 'mandatory') $this->config->set('total_partialpayment_mode', 'optional');

		$totals = array();
		$taxes = $this->cart->getTaxes();
		$total = 0.0;
		$total_data = array('totals' => &$totals, 'taxes' => &$taxes, 'total' => &$total);
		$results = $this->model_setting_extension->getExtensions('total');
		$sort = array();
		foreach ($results as $k => $v) $sort[$k] = $this->config->get('total_' . $v['code'] . '_sort_order');
		array_multisort($sort, SORT_ASC, $results);
		foreach ($results as $res) {
			if ($this->config->get('total_' . $res['code'] . '_status')) {
				$this->load->model('extension/total/' . $res['code']);
				$this->{'model_extension_total_' . $res['code']}->getTotal($total_data);
			}
		}

		if ($was_mode === 'mandatory') $this->config->set('total_partialpayment_mode', 'mandatory');
		if ($prev !== null) $this->session->data['partialpayment_use'] = $prev;
		return (float)$total;
	}

	public function confirmView(&$route, &$data, &$output): void {
		if (!$this->config->get('total_partialpayment_status') || !$this->cart->hasProducts()) return;
		if (($pos = strpos($output, '<div class="table-responsive">')) === false) return;

		$full_total = $this->computeFullOrderTotal();
		$this->load->model('extension/total/partialpayment');
		if (!$this->model_extension_total_partialpayment->isEligible($full_total)) return;
		$split = $this->model_extension_total_partialpayment->calculateSplit($full_total);
		if ($split['balance'] <= 0) return;

		$curr = $this->session->data['currency'];
		$view = $this->load->view('extension/checkout/partialpayment', array(
			'mode'        => $this->config->get('total_partialpayment_mode') === 'mandatory' ? 'mandatory' : 'optional',
			'use_deposit' => !empty($this->session->data['partialpayment_use']) || $this->config->get('total_partialpayment_mode') === 'mandatory',
			'full_total'  => $this->currency->format($full_total, $curr),
			'deposit'     => $this->currency->format($split['deposit'], $curr),
			'balance'     => $this->currency->format($split['balance'], $curr),
			'toggle_url'  => $this->url->link('extension/checkout/partialpayment/toggle', '', true)
		));
		$output = substr_replace($output, $view, $pos, 0);
	}

	public function toggle(): void {
		if (!empty($this->request->post['use_deposit'])) $this->session->data['partialpayment_use'] = 1;
		else unset($this->session->data['partialpayment_use']);
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(array('success' => true)));
	}

	public function addOrder(&$route, &$args, &$output): void {
		$order_id = (int)$output;
		if (!$order_id) return;
		$this->ensureTable();
		$this->db->query("DELETE FROM `" . DB_PREFIX . "partialpayment_order` WHERE `order_id` = '" . $order_id . "'");
		$row = $this->db->query("SELECT `value` FROM `" . DB_PREFIX . "order_total` WHERE `order_id` = '" . $order_id . "' AND `code` = 'partialpayment'")->row;
		if (!$row || (float)$row['value'] >= 0) return;
		$ord = $this->db->query("SELECT `total`, `currency_code` FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . $order_id . "'")->row;
		if (!$ord) return;
		$bal = abs((float)$row['value']);
		$dep = (float)$ord['total'];
		$this->db->query("INSERT INTO `" . DB_PREFIX . "partialpayment_order` SET `order_id`='" . $order_id . "', `full_total`='" . ($dep + $bal) . "', `deposit_paid`='" . $dep . "', `balance_due`='" . $bal . "', `currency_code`='" . $this->db->escape($ord['currency_code']) . "', `status`='pending', `date_added`=NOW()");
	}

	public function success(&$route, &$args): void {
		unset($this->session->data['partialpayment_use']);
	}

	public function mail(&$route, &$args, &$output): void {
		$order_id = (int)($args['order_id'] ?? 0);
		if (!$order_id) return;
		$this->ensureTable();
		$rec = $this->db->query("SELECT * FROM `" . DB_PREFIX . "partialpayment_order` WHERE `order_id` = '" . $order_id . "'")->row;
		if (!$rec) return;
		$curr = $rec['currency_code'] ?: $this->config->get('config_currency');
		$note = '<strong>Partial Payment Summary:</strong> Full ' . htmlspecialchars($this->currency->format((float)$rec['full_total'], $curr)) . ' | Deposit Due Now: ' . htmlspecialchars($this->currency->format((float)$rec['deposit_paid'], $curr)) . ' | Remaining Balance Due Later: <strong>' . htmlspecialchars($this->currency->format((float)$rec['balance_due'], $curr)) . '</strong>';
		$args['comment'] = (!empty($args['comment']) ? $args['comment'] . '<br/><br/>' : '') . $note;
	}

	public function accountOrderInfo(&$route, &$data, &$output): void {
		$order_id = (int)($this->request->get['order_id'] ?? 0);
		if (!$order_id) return;
		$this->ensureTable();
		$rec = $this->db->query("SELECT * FROM `" . DB_PREFIX . "partialpayment_order` WHERE `order_id` = '" . $order_id . "'")->row;
		if (!$rec) return;
		$curr = $rec['currency_code'] ?: $this->config->get('config_currency');
		$alert = '<div class="alert ' . ($rec['status'] === 'paid' ? 'alert-success' : 'alert-warning') . '"><strong>Partial Payment Plan:</strong> Full ' . htmlspecialchars($this->currency->format((float)$rec['full_total'], $curr)) . ' | Deposit ' . htmlspecialchars($this->currency->format((float)$rec['deposit_paid'], $curr)) . ' | Remaining Balance Due: <strong>' . htmlspecialchars($this->currency->format((float)$rec['balance_due'], $curr)) . '</strong> (' . strtoupper(htmlspecialchars($rec['status'])) . ')</div>';
		if (($pos = strpos($output, '<h2>')) !== false) $output = substr_replace($output, $alert, $pos, 0);
	}
}
