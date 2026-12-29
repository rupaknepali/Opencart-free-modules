<?php
class ModelExtensionPaymentB2bnetterms extends Model {
	public function install() {
		$this->db->query("
			CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "b2b_credit_account` (
				`account_id` INT(11) NOT NULL AUTO_INCREMENT,
				`customer_id` INT(11) NOT NULL,
				`company_name` VARCHAR(128) NOT NULL DEFAULT '',
				`credit_limit` DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
				`used_balance` DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
				`net_days` INT(11) NOT NULL DEFAULT 30,
				`status` TINYINT(1) NOT NULL DEFAULT 1,
				`updated_at` DATETIME NOT NULL,
				PRIMARY KEY (`account_id`),
				UNIQUE KEY `customer_id` (`customer_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
		");

		$this->db->query("
			CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "b2b_net_order` (
				`net_order_id` INT(11) NOT NULL AUTO_INCREMENT,
				`order_id` INT(11) NOT NULL,
				`customer_id` INT(11) NOT NULL,
				`po_number` VARCHAR(64) NOT NULL DEFAULT '',
				`amount` DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
				`due_date` DATE NOT NULL,
				`paid_status` TINYINT(1) NOT NULL DEFAULT 0,
				`paid_at` DATETIME NULL DEFAULT NULL,
				`created_at` DATETIME NOT NULL,
				PRIMARY KEY (`net_order_id`),
				KEY `order_id` (`order_id`),
				KEY `customer_id` (`customer_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
		");

		$this->db->query("
			CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "b2b_subaccount` (
				`sub_id` INT(11) NOT NULL AUTO_INCREMENT,
				`parent_customer_id` INT(11) NOT NULL,
				`sub_email` VARCHAR(96) NOT NULL,
				`spend_limit` DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
				`status` TINYINT(1) NOT NULL DEFAULT 1,
				`created_at` DATETIME NOT NULL,
				PRIMARY KEY (`sub_id`),
				UNIQUE KEY `sub_email` (`sub_email`),
				KEY `parent_customer_id` (`parent_customer_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
		");
	}

	public function uninstall() {
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "b2b_subaccount`");
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "b2b_net_order`");
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "b2b_credit_account`");
	}

	public function getCreditAccounts() {
		$query = $this->db->query("
			SELECT ca.*, CONCAT(c.firstname, ' ', c.lastname) AS customer_name, c.email
			FROM `" . DB_PREFIX . "b2b_credit_account` ca
			LEFT JOIN `" . DB_PREFIX . "customer` c ON (ca.customer_id = c.customer_id)
			ORDER BY ca.updated_at DESC, ca.account_id DESC
		");

		return $query->rows;
	}

	public function saveCreditAccount($data) {
		$customer_id = (int)$data['customer_id'];
		$company_name = trim((string)(isset($data['company_name']) ? $data['company_name'] : ''));
		$credit_limit = (float)(isset($data['credit_limit']) ? $data['credit_limit'] : 0);
		$net_days = max(1, (int)(isset($data['net_days']) ? $data['net_days'] : 30));
		$status = (int)(isset($data['status']) ? $data['status'] : 1);

		$existing = $this->db->query("SELECT `account_id` FROM `" . DB_PREFIX . "b2b_credit_account` WHERE `customer_id` = '" . $customer_id . "'");

		if ($existing->num_rows) {
			$this->db->query("
				UPDATE `" . DB_PREFIX . "b2b_credit_account`
				SET `company_name` = '" . $this->db->escape($company_name) . "',
					`credit_limit` = '" . $credit_limit . "',
					`net_days` = '" . $net_days . "',
					`status` = '" . $status . "',
					`updated_at` = NOW()
				WHERE `customer_id` = '" . $customer_id . "'
			");
		} else {
			$this->db->query("
				INSERT INTO `" . DB_PREFIX . "b2b_credit_account`
				SET `customer_id` = '" . $customer_id . "',
					`company_name` = '" . $this->db->escape($company_name) . "',
					`credit_limit` = '" . $credit_limit . "',
					`used_balance` = '0.0000',
					`net_days` = '" . $net_days . "',
					`status` = '" . $status . "',
					`updated_at` = NOW()
			");
		}
	}

	public function getSubaccounts() {
		$query = $this->db->query("
			SELECT sa.*, CONCAT(c.firstname, ' ', c.lastname) AS parent_name, c.email AS parent_email
			FROM `" . DB_PREFIX . "b2b_subaccount` sa
			LEFT JOIN `" . DB_PREFIX . "customer` c ON (sa.parent_customer_id = c.customer_id)
			ORDER BY sa.sub_id DESC
		");

		return $query->rows;
	}

	public function saveSubaccount($data) {
		$parent_customer_id = (int)$data['parent_customer_id'];
		$sub_email = strtolower(trim((string)$data['sub_email']));
		$spend_limit = (float)(isset($data['spend_limit']) ? $data['spend_limit'] : 0);
		$status = (int)(isset($data['status']) ? $data['status'] : 1);

		$existing = $this->db->query("SELECT `sub_id` FROM `" . DB_PREFIX . "b2b_subaccount` WHERE `sub_email` = '" . $this->db->escape($sub_email) . "'");

		if ($existing->num_rows) {
			$this->db->query("
				UPDATE `" . DB_PREFIX . "b2b_subaccount`
				SET `parent_customer_id` = '" . $parent_customer_id . "',
					`spend_limit` = '" . $spend_limit . "',
					`status` = '" . $status . "'
				WHERE `sub_email` = '" . $this->db->escape($sub_email) . "'
			");
		} else {
			$this->db->query("
				INSERT INTO `" . DB_PREFIX . "b2b_subaccount`
				SET `parent_customer_id` = '" . $parent_customer_id . "',
					`sub_email` = '" . $this->db->escape($sub_email) . "',
					`spend_limit` = '" . $spend_limit . "',
					`status` = '" . $status . "',
					`created_at` = NOW()
			");
		}
	}

	public function getNetOrders() {
		$query = $this->db->query("
			SELECT no.*, CONCAT(c.firstname, ' ', c.lastname) AS customer_name, c.email, ca.company_name
			FROM `" . DB_PREFIX . "b2b_net_order` no
			LEFT JOIN `" . DB_PREFIX . "customer` c ON (no.customer_id = c.customer_id)
			LEFT JOIN `" . DB_PREFIX . "b2b_credit_account` ca ON (no.customer_id = ca.customer_id)
			ORDER BY no.paid_status ASC, no.due_date ASC, no.net_order_id DESC
		");

		return $query->rows;
	}

	public function markOrderPaid($net_order_id) {
		$net_order_id = (int)$net_order_id;
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "b2b_net_order` WHERE `net_order_id` = '" . $net_order_id . "'");

		if (!$query->num_rows) {
			return array();
		}

		$order = $query->row;

		if ((int)$order['paid_status'] === 1) {
			return $order;
		}

		$this->db->query("
			UPDATE `" . DB_PREFIX . "b2b_net_order`
			SET `paid_status` = '1',
				`paid_at` = NOW()
			WHERE `net_order_id` = '" . $net_order_id . "'
		");

		$amount = (float)$order['amount'];
		$customer_id = (int)$order['customer_id'];

		$this->db->query("
			UPDATE `" . DB_PREFIX . "b2b_credit_account`
			SET `used_balance` = GREATEST(0, `used_balance` - " . $amount . "),
				`updated_at` = NOW()
			WHERE `customer_id` = '" . $customer_id . "'
		");

		return $order;
	}
}
