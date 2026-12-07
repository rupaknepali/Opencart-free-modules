<?php
namespace Opencart\Catalog\Model\Extension\Productdocs\Module;
/**
 * Product Documents: the enabled documents of a product, and the file behind a download link.
 */
class Productdocs extends \Opencart\System\Engine\Model {
	public function getDocuments(int $product_id): array {
		$query = $this->db->query("SELECT d.`document_id`, d.`mask`, d.`size`, dd.`name` FROM `" . DB_PREFIX . "productdocs_product` dp
			LEFT JOIN `" . DB_PREFIX . "productdocs_document` d ON (d.`document_id` = dp.`document_id`)
			LEFT JOIN `" . DB_PREFIX . "productdocs_description` dd ON (dd.`document_id` = d.`document_id` AND dd.`language_id` = '" . (int)$this->config->get('config_language_id') . "')
			WHERE dp.`product_id` = '" . (int)$product_id . "' AND d.`status` = '1'
			ORDER BY d.`sort_order`, dd.`name`");

		return $query->rows;
	}

	/**
	 * A document can be downloaded when it is enabled and belongs to at least one enabled product in this store.
	 */
	public function getDownload(int $document_id): array {
		$query = $this->db->query("SELECT d.`document_id`, d.`filename`, d.`mask` FROM `" . DB_PREFIX . "productdocs_document` d
			WHERE d.`document_id` = '" . (int)$document_id . "' AND d.`status` = '1' AND EXISTS (
				SELECT 1 FROM `" . DB_PREFIX . "productdocs_product` dp
				LEFT JOIN `" . DB_PREFIX . "product` p ON (p.`product_id` = dp.`product_id`)
				LEFT JOIN `" . DB_PREFIX . "product_to_store` p2s ON (p2s.`product_id` = dp.`product_id`)
				WHERE dp.`document_id` = d.`document_id` AND p.`status` = '1' AND p.`date_available` <= NOW() AND p2s.`store_id` = '" . (int)$this->config->get('config_store_id') . "'
			)");

		return $query->row;
	}

	public function addDownload(int $document_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "productdocs_document` SET `downloads` = (`downloads` + 1) WHERE `document_id` = '" . (int)$document_id . "'");
	}
}
