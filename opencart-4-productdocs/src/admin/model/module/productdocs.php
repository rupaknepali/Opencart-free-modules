<?php
namespace Opencart\Admin\Model\Extension\Productdocs\Module;
/**
 * Product Documents: the documents, their names per language and the products they belong to.
 */
class Productdocs extends \Opencart\System\Engine\Model {
	public function install(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "productdocs_document` (
			`document_id` INT(11) NOT NULL AUTO_INCREMENT,
			`filename` VARCHAR(160) NOT NULL,
			`mask` VARCHAR(128) NOT NULL,
			`size` INT(11) NOT NULL DEFAULT '0',
			`sort_order` INT(3) NOT NULL DEFAULT '0',
			`status` TINYINT(1) NOT NULL DEFAULT '1',
			`downloads` INT(11) NOT NULL DEFAULT '0',
			`date_added` DATETIME NOT NULL,
			PRIMARY KEY (`document_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "productdocs_description` (
			`document_id` INT(11) NOT NULL,
			`language_id` INT(11) NOT NULL,
			`name` VARCHAR(128) NOT NULL,
			PRIMARY KEY (`document_id`, `language_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "productdocs_product` (
			`document_id` INT(11) NOT NULL,
			`product_id` INT(11) NOT NULL,
			PRIMARY KEY (`document_id`, `product_id`),
			KEY `product_id` (`product_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function addDocument(array $data): int {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "productdocs_document` SET `filename` = '" . $this->db->escape($data['filename']) . "', `mask` = '" . $this->db->escape($data['mask']) . "', `size` = '" . (int)$data['size'] . "', `sort_order` = '" . (int)$data['sort_order'] . "', `status` = '" . (int)$data['status'] . "', `date_added` = NOW()");

		$document_id = $this->db->getLastId();

		$this->saveRelations($document_id, $data);

		return $document_id;
	}

	public function editDocument(int $document_id, array $data): void {
		$file = '';

		// A new file replaces the old one; otherwise the file stays.
		if (!empty($data['filename'])) {
			$file = ", `filename` = '" . $this->db->escape($data['filename']) . "', `mask` = '" . $this->db->escape($data['mask']) . "', `size` = '" . (int)$data['size'] . "'";
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "productdocs_document` SET `sort_order` = '" . (int)$data['sort_order'] . "', `status` = '" . (int)$data['status'] . "'" . $file . " WHERE `document_id` = '" . (int)$document_id . "'");

		$this->saveRelations($document_id, $data);
	}

	private function saveRelations(int $document_id, array $data): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "productdocs_description` WHERE `document_id` = '" . (int)$document_id . "'");

		foreach ($data['name'] as $language_id => $name) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "productdocs_description` SET `document_id` = '" . (int)$document_id . "', `language_id` = '" . (int)$language_id . "', `name` = '" . $this->db->escape($name) . "'");
		}

		$this->db->query("DELETE FROM `" . DB_PREFIX . "productdocs_product` WHERE `document_id` = '" . (int)$document_id . "'");

		foreach (array_unique($data['product']) as $product_id) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "productdocs_product` SET `document_id` = '" . (int)$document_id . "', `product_id` = '" . (int)$product_id . "'");
		}
	}

	public function deleteDocument(int $document_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "productdocs_document` WHERE `document_id` = '" . (int)$document_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "productdocs_description` WHERE `document_id` = '" . (int)$document_id . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "productdocs_product` WHERE `document_id` = '" . (int)$document_id . "'");
	}

	public function getDocument(int $document_id): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "productdocs_document` WHERE `document_id` = '" . (int)$document_id . "'")->row;
	}

	public function getNames(int $document_id): array {
		$query = $this->db->query("SELECT `language_id`, `name` FROM `" . DB_PREFIX . "productdocs_description` WHERE `document_id` = '" . (int)$document_id . "'");

		return array_column($query->rows, 'name', 'language_id');
	}

	public function getProducts(int $document_id): array {
		$query = $this->db->query("SELECT p.`product_id`, pd.`name` FROM `" . DB_PREFIX . "productdocs_product` dp LEFT JOIN `" . DB_PREFIX . "product` p ON (p.`product_id` = dp.`product_id`) LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.`product_id` = dp.`product_id` AND pd.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE dp.`document_id` = '" . (int)$document_id . "' AND p.`product_id` IS NOT NULL ORDER BY pd.`name`");

		return $query->rows;
	}

	/**
	 * The documents list, optionally only the ones attached to products whose name starts with $product.
	 */
	public function getDocuments(string $product = '', int $start = 0, int $limit = 20): array {
		$query = $this->db->query("SELECT d.*, dd.`name`, (SELECT COUNT(*) FROM `" . DB_PREFIX . "productdocs_product` dp WHERE dp.`document_id` = d.`document_id`) AS products FROM `" . DB_PREFIX . "productdocs_document` d LEFT JOIN `" . DB_PREFIX . "productdocs_description` dd ON (dd.`document_id` = d.`document_id` AND dd.`language_id` = '" . (int)$this->config->get('config_language_id') . "')" . $this->filter($product) . " ORDER BY d.`sort_order`, dd.`name` LIMIT " . max(0, $start) . "," . max(1, $limit));

		return $query->rows;
	}

	public function getTotalDocuments(string $product = ''): int {
		return (int)$this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "productdocs_document` d" . $this->filter($product))->row['total'];
	}

	private function filter(string $product): string {
		if ($product === '') {
			return '';
		}

		return " WHERE d.`document_id` IN (SELECT dp.`document_id` FROM `" . DB_PREFIX . "productdocs_product` dp LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.`product_id` = dp.`product_id`) WHERE pd.`name` LIKE '" . $this->db->escape(oc_strtolower($product)) . "%')";
	}
}
