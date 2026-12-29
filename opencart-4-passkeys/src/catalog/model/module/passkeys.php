<?php
namespace Opencart\Catalog\Model\Extension\Passkeys\Module;

class Passkeys extends \Opencart\System\Engine\Model {
	public function addCredential(array $data): int {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "passkey_credential` SET
			`customer_id` = '" . (int)$data['customer_id'] . "',
			`user_id` = '" . (int)($data['user_id'] ?? 0) . "',
			`credential_id` = '" . $this->db->escape((string)$data['credential_id']) . "',
			`public_key` = '" . $this->db->escape((string)$data['public_key']) . "',
			`sign_count` = '" . (int)$data['sign_count'] . "',
			`aaguid` = '" . $this->db->escape((string)$data['aaguid']) . "',
			`label` = '" . $this->db->escape((string)$data['label']) . "',
			`transports` = '" . $this->db->escape((string)$data['transports']) . "',
			`date_added` = NOW()");

		return (int)$this->db->getLastId();
	}

	public function getCredentialById(string $credential_id): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "passkey_credential` WHERE `credential_id` = '" . $this->db->escape($credential_id) . "' LIMIT 1");

		return $query->row;
	}

	public function getCredentialsByCustomerId(int $customer_id): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "passkey_credential` WHERE `customer_id` = '" . (int)$customer_id . "' ORDER BY `date_added` DESC");

		return $query->rows;
	}

	public function getCredentialsByEmail(string $email): array {
		$query = $this->db->query("SELECT p.*
			FROM `" . DB_PREFIX . "passkey_credential` p
			INNER JOIN `" . DB_PREFIX . "customer` c ON (c.customer_id = p.customer_id)
			WHERE LCASE(c.email) = '" . $this->db->escape(mb_strtolower(trim($email))) . "'
			AND c.status = '1'");

		return $query->rows;
	}

	public function getCustomerById(int $customer_id): array {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "customer` WHERE `customer_id` = '" . (int)$customer_id . "' AND `status` = '1' LIMIT 1");

		return $query->row;
	}

	public function updateSignCount(int $passkey_id, int $sign_count): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "passkey_credential` SET `sign_count` = '" . (int)$sign_count . "', `last_used_at` = NOW() WHERE `passkey_id` = '" . (int)$passkey_id . "'");
	}

	public function deleteCustomerCredential(int $passkey_id, int $customer_id): bool {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "passkey_credential` WHERE `passkey_id` = '" . (int)$passkey_id . "' AND `customer_id` = '" . (int)$customer_id . "'");

		return $this->db->countAffected() > 0;
	}
}
