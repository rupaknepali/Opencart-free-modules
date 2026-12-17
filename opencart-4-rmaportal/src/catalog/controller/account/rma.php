<?php
namespace Opencart\Catalog\Controller\Extension\Rmaportal\Account;

class Rma extends \Opencart\System\Engine\Controller {
	private function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "rmaportal_request` (
			`rma_id` INT(11) NOT NULL AUTO_INCREMENT,
			`rma_code` VARCHAR(32) NOT NULL,
			`order_id` INT(11) NOT NULL,
			`customer_id` INT(11) NOT NULL,
			`customer_name` VARCHAR(128) NOT NULL,
			`email` VARCHAR(128) NOT NULL,
			`product_name` VARCHAR(255) NOT NULL,
			`quantity` INT(11) NOT NULL DEFAULT 1,
			`reason` VARCHAR(128) NOT NULL,
			`condition_type` VARCHAR(32) NOT NULL DEFAULT 'Unopened',
			`resolution` VARCHAR(64) NOT NULL DEFAULT 'Refund',
			`photo` VARCHAR(255) NOT NULL DEFAULT '',
			`customer_note` TEXT NOT NULL,
			`admin_note` TEXT NOT NULL,
			`status` VARCHAR(48) NOT NULL DEFAULT 'Pending Review',
			`date_added` DATETIME NOT NULL,
			`date_modified` DATETIME NOT NULL,
			PRIMARY KEY (`rma_id`),
			KEY `customer_id` (`customer_id`),
			KEY `order_id` (`order_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function index(): void {
		if (!$this->customer->isLogged()) {
			$this->session->data['redirect'] = $this->url->link('extension/rmaportal/account/rma', 'language=' . $this->config->get('config_language'));
			$this->response->redirect($this->url->link('account/login', 'language=' . $this->config->get('config_language')));
		}

		$this->load->language('extension/rmaportal/account/rma');
		$this->ensureTables();
		$this->document->setTitle($this->language->get('heading_title'));

		$lang = 'language=' . $this->config->get('config_language');
		$customer_id = (int)$this->customer->getId();
		$window_days = max(1, (int)$this->config->get('module_rmaportal_window_days') ?: 30);

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/home', $lang)],
			['text' => $this->language->get('text_account'), 'href' => $this->url->link('account/account', $lang)],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/rmaportal/account/rma', $lang)]
		];

		$data['submit_url'] = $this->url->link('extension/rmaportal/account/rma.submit', $lang);
		$data['allow_photo'] = (bool)$this->config->get('module_rmaportal_allow_photo');
		$data['instructions'] = nl2br(htmlspecialchars((string)$this->config->get('module_rmaportal_instructions')));
		$data['selected_order_id'] = (int)($this->request->get['order_id'] ?? 0);

		$orders_raw = $this->db->query("SELECT o.`order_id`, o.`date_added`, op.`name` AS product_name, op.`quantity` FROM `" . DB_PREFIX . "order` o INNER JOIN `" . DB_PREFIX . "order_product` op ON (op.`order_id` = o.`order_id`) WHERE o.`customer_id` = '" . $customer_id . "' AND o.`order_status_id` > '0' AND o.`date_added` >= DATE_SUB(NOW(), INTERVAL " . $window_days . " DAY) ORDER BY o.`order_id` DESC")->rows;

		$data['eligible_items'] = [];
		foreach ($orders_raw as $row) {
			$data['eligible_items'][] = [
				'order_id'     => (int)$row['order_id'],
				'product_name' => $row['product_name'],
				'quantity'     => (int)$row['quantity'],
				'label'        => '#' . (int)$row['order_id'] . ' - ' . $row['product_name'] . ' (Qty: ' . (int)$row['quantity'] . ')'
			];
		}

		$data['requests'] = [];
		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "rmaportal_request` WHERE `customer_id` = '" . $customer_id . "' ORDER BY `rma_id` DESC")->rows as $r) {
			$data['requests'][] = [
				'rma_code'       => $r['rma_code'],
				'order_id'       => (int)$r['order_id'],
				'product_name'   => $r['product_name'],
				'quantity'       => (int)$r['quantity'],
				'reason'         => $r['reason'],
				'resolution'     => $r['resolution'],
				'status'         => $r['status'],
				'admin_note'     => $r['admin_note'],
				'date_added'     => $r['date_added']
			];
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/rmaportal/account/rma', $data));
	}

	public function submit(): void {
		$json = [];
		if (!$this->customer->isLogged() || !$this->config->get('module_rmaportal_status')) {
			$json['error'] = 'Please log in to submit a return request.';
		} else {
			$this->ensureTables();
			$customer_id = (int)$this->customer->getId();
			$order_id = (int)($this->request->post['order_id'] ?? 0);
			$product_name = trim(html_entity_decode((string)($this->request->post['product_name'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$quantity = max(1, (int)($this->request->post['quantity'] ?? 1));
			$reason = trim(html_entity_decode((string)($this->request->post['reason'] ?? 'Defective / Damaged'), ENT_QUOTES, 'UTF-8'));
			$condition = ($this->request->post['condition_type'] ?? 'Unopened') === 'Opened' ? 'Opened' : 'Unopened';
			$resolution = in_array(($this->request->post['resolution'] ?? 'Refund'), ['Refund', 'Replacement', 'Store Credit'], true) ? (string)$this->request->post['resolution'] : 'Refund';
			$note = trim(html_entity_decode((string)($this->request->post['customer_note'] ?? ''), ENT_QUOTES, 'UTF-8'));

			$own = $this->db->query("SELECT `order_id`, `firstname`, `lastname`, `email` FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . $order_id . "' AND `customer_id` = '" . $customer_id . "'")->row;
			if (!$own || $product_name === '') {
				$json['error'] = 'Select a valid order and product.';
			} else {
				$photo_rel = '';
				if ($this->config->get('module_rmaportal_allow_photo') && !empty($this->request->files['photo']['tmp_name'])) {
					$tmp = $this->request->files['photo']['tmp_name'];
					$ext = strtolower(pathinfo((string)$this->request->files['photo']['name'], PATHINFO_EXTENSION));
					$info = @getimagesize($tmp);
					if ($info && in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) && (int)$this->request->files['photo']['size'] <= 3145728) {
						$dir = DIR_IMAGE . 'catalog/rmaportal/';
						if (!is_dir($dir)) {
							mkdir($dir, 0755, true);
						}
						$fname = 'rma_' . $order_id . '_' . uniqid() . '.' . $ext;
						if (move_uploaded_file($tmp, $dir . $fname)) {
							$photo_rel = 'catalog/rmaportal/' . $fname;
						}
					}
				}

				$rma_code = 'RMA-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
				$this->db->query("INSERT INTO `" . DB_PREFIX . "rmaportal_request` SET
					`rma_code` = '" . $this->db->escape($rma_code) . "',
					`order_id` = '" . $order_id . "',
					`customer_id` = '" . $customer_id . "',
					`customer_name` = '" . $this->db->escape(trim($own['firstname'] . ' ' . $own['lastname'])) . "',
					`email` = '" . $this->db->escape($own['email']) . "',
					`product_name` = '" . $this->db->escape($product_name) . "',
					`quantity` = '" . $quantity . "',
					`reason` = '" . $this->db->escape($reason) . "',
					`condition_type` = '" . $this->db->escape($condition) . "',
					`resolution` = '" . $this->db->escape($resolution) . "',
					`photo` = '" . $this->db->escape($photo_rel) . "',
					`customer_note` = '" . $this->db->escape($note) . "',
					`admin_note` = '',
					`status` = 'Pending Review',
					`date_added` = NOW(),
					`date_modified` = NOW()");
				$json['success'] = 'Return request ' . $rma_code . ' submitted cleanly!';
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function accountLink(string &$route, array &$args, mixed &$output): void {
		if (!$this->config->get('module_rmaportal_status')) {
			return;
		}
		$href = $this->url->link('extension/rmaportal/account/rma', 'language=' . $this->config->get('config_language'));
		$btn = '<div class="alert alert-light border d-flex justify-content-between align-items-center mb-3"><span><i class="fa-solid fa-rotate-left me-1"></i> Need to return an order item?</span><a href="' . htmlspecialchars($href) . '" class="btn btn-sm btn-outline-primary">Return Requests (RMA)</a></div>';
		if (($pos = strpos($output, '<h2>')) !== false) {
			$output = substr_replace($output, $btn, $pos, 0);
		}
	}

	public function orderButton(string &$route, array &$args, mixed &$output): void {
		if (!$this->config->get('module_rmaportal_status')) {
			return;
		}
		$order_id = (int)($this->request->get['order_id'] ?? 0);
		$href = $this->url->link('extension/rmaportal/account/rma', 'language=' . $this->config->get('config_language') . '&order_id=' . $order_id);
		$btn = '<div class="mb-3 text-end"><a href="' . htmlspecialchars($href) . '" class="btn btn-outline-warning btn-sm"><i class="fa-solid fa-rotate-left me-1"></i> Request Return (RMA)</a></div>';
		if (($pos = strpos($output, '<h1>')) !== false) {
			$output = substr_replace($output, $btn, $pos, 0);
		}
	}
}
