<?php
namespace Opencart\Admin\Model\Extension\Metafeed\Module;
/**
 * Meta Catalog Feed: checks which products will be left out of the feed, and why.
 */
class Metafeed extends \Opencart\System\Engine\Model {
	public function getReport(bool $out_of_stock): array {
		$report = ['total' => 0, 'included' => 0, 'image' => [], 'price' => [], 'stock' => [], 'small' => [], 'gtin' => 0];

		$products = $this->db->query("SELECT `p`.`product_id`, `p`.`image`, `p`.`price`, `p`.`quantity`, `p`.`subtract`, `pd`.`name` FROM `" . DB_PREFIX . "product` `p` LEFT JOIN `" . DB_PREFIX . "product_description` `pd` ON (`p`.`product_id` = `pd`.`product_id` AND `pd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') LEFT JOIN `" . DB_PREFIX . "product_to_store` `p2s` ON (`p`.`product_id` = `p2s`.`product_id`) WHERE `p2s`.`store_id` = '0' AND `p`.`status` = '1' AND `p`.`date_available` <= NOW() ORDER BY `pd`.`name` ASC")->rows;

		$gtins = array_column($this->db->query("SELECT DISTINCT `product_id` FROM `" . DB_PREFIX . "product_code` WHERE `code` IN ('EAN', 'UPC', 'JAN', 'ISBN') AND `value` <> ''")->rows, 'product_id');

		foreach ($products as $product) {
			$report['total']++;

			$item = ['product_id' => $product['product_id'], 'name' => html_entity_decode((string)$product['name'], ENT_QUOTES, 'UTF-8')];

			if (!$product['image'] || !is_file(DIR_IMAGE . $product['image'])) {
				$report['image'][] = $item;
			} elseif ((float)$product['price'] <= 0) {
				$report['price'][] = $item;
			} elseif (!$out_of_stock && $product['quantity'] <= 0 && $product['subtract']) {
				$report['stock'][] = $item;
			} else {
				$report['included']++;

				$size = @getimagesize(DIR_IMAGE . $product['image']);

				if ($size && ($size[0] < 500 || $size[1] < 500)) {
					$report['small'][] = $item + ['size' => $size[0] . ' x ' . $size[1]];
				}

				if (in_array($product['product_id'], $gtins)) {
					$report['gtin']++;
				}
			}
		}

		return $report;
	}
}
