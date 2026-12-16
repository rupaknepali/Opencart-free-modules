<?php
namespace Opencart\Catalog\Model\Extension\Previousnextproduct\Module;
/**
 * PreviousNextProduct: resolves previous and next products respecting category,
 * OpenCart native filters, manufacturer, search, and configured sorting.
 */
class Previousnextproduct extends \Opencart\System\Engine\Model {
	public function getAdjacentProducts(int $product_id, array $context): array {
		$store_id = (int)$this->config->get('config_store_id');
		$language_id = (int)$this->config->get('config_language_id');
		$customer_group_id = (int)($this->customer->isLogged() ? $this->customer->getGroupId() : $this->config->get('config_customer_group_id'));

		$category_id = 0;
		if (!empty($context['path'])) {
			$parts = explode('_', (string)$context['path']);
			$category_id = (int)end($parts);
		}

		if (!$category_id && empty($context['manufacturer_id']) && empty($context['search']) && empty($context['tag'])) {
			$cat_query = $this->db->query("SELECT p2c.`category_id` FROM `" . DB_PREFIX . "product_to_category` p2c INNER JOIN `" . DB_PREFIX . "category` c ON (c.`category_id` = p2c.`category_id` AND c.`status` = '1') WHERE p2c.`product_id` = '" . $product_id . "' ORDER BY p2c.`category_id` ASC LIMIT 1");
			$category_id = (int)($cat_query->row['category_id'] ?? 0);
		}

		$filter_ids = [];
		if (!empty($context['filter'])) {
			foreach (explode(',', (string)$context['filter']) as $fid) {
				$fid = (int)trim($fid);
				if ($fid > 0) {
					$filter_ids[] = $fid;
				}
			}
			$filter_ids = array_values(array_unique($filter_ids));
		}

		$sql = "SELECT p.`product_id`, pd.`name`, p.`model`, p.`image`, p.`price`, p.`tax_class_id`, p.`sort_order`,
			(SELECT (CASE WHEN ps.`type` = 'P' THEN (p.`price` - (p.`price` * (ps.`price` / 100))) WHEN ps.`type` = 'S' THEN (p.`price` - ps.`price`) ELSE ps.`price` END) FROM `" . DB_PREFIX . "product_discount` ps WHERE ps.`product_id` = p.`product_id` AND ps.`customer_group_id` = '" . $customer_group_id . "' AND ps.`quantity` = '1' AND ps.`special` = '1' AND ((ps.`date_start` = '0000-00-00' OR ps.`date_start` < NOW()) AND (ps.`date_end` = '0000-00-00' OR ps.`date_end` > NOW())) ORDER BY ps.`priority` ASC, ps.`price` ASC LIMIT 1) AS `special`,
			(SELECT AVG(r.`rating`) FROM `" . DB_PREFIX . "review` r WHERE r.`product_id` = p.`product_id` AND r.`status` = '1') AS `rating`
			FROM `" . DB_PREFIX . "product` p
			INNER JOIN `" . DB_PREFIX . "product_description` pd ON (pd.`product_id` = p.`product_id` AND pd.`language_id` = '" . $language_id . "')
			INNER JOIN `" . DB_PREFIX . "product_to_store` p2s ON (p2s.`product_id` = p.`product_id` AND p2s.`store_id` = '" . $store_id . "')";

		if ($category_id) {
			$sql .= " INNER JOIN `" . DB_PREFIX . "product_to_category` p2c ON (p2c.`product_id` = p.`product_id` AND p2c.`category_id` = '" . $category_id . "')";
		}

		$sql .= " WHERE p.`status` = '1' AND p.`date_available` <= NOW()";

		if ($filter_ids) {
			$sql .= " AND (p.`product_id` = '" . $product_id . "' OR EXISTS (SELECT 1 FROM `" . DB_PREFIX . "product_filter` pf WHERE pf.`product_id` = p.`product_id` AND pf.`filter_id` IN (" . implode(',', $filter_ids) . ")))";
		}

		if (!empty($context['manufacturer_id'])) {
			$sql .= " AND p.`manufacturer_id` = '" . (int)$context['manufacturer_id'] . "'";
		}

		if (!empty($context['search'])) {
			$search = $this->db->escape(mb_strtolower(trim((string)$context['search'])));
			$sql .= " AND (LOWER(pd.`name`) LIKE '%" . $search . "%' OR LOWER(p.`model`) LIKE '%" . $search . "%')";
		}

		if (!empty($context['tag'])) {
			$tag = $this->db->escape(mb_strtolower(trim((string)$context['tag'])));
			$sql .= " AND LOWER(pd.`tag`) LIKE '%" . $tag . "%'";
		}

		$sql .= " GROUP BY p.`product_id`";

		$dir = strtoupper((string)($context['order'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';

		switch ($context['sort'] ?? 'default') {
			case 'name':
				$sql .= " ORDER BY LCASE(pd.`name`) " . $dir . ", p.`product_id` " . $dir;
				break;
			case 'price':
				$sql .= " ORDER BY COALESCE(`special`, p.`price`) " . $dir . ", LCASE(pd.`name`) ASC, p.`product_id` " . $dir;
				break;
			case 'rating':
				$sql .= " ORDER BY COALESCE(`rating`, 0) " . $dir . ", LCASE(pd.`name`) ASC, p.`product_id` " . $dir;
				break;
			case 'model':
				$sql .= " ORDER BY LCASE(p.`model`) " . $dir . ", p.`product_id` " . $dir;
				break;
			default:
				$sql .= " ORDER BY p.`sort_order` " . $dir . ", LCASE(pd.`name`) " . $dir . ", p.`product_id` " . $dir;
				break;
		}

		$rows = $this->db->query($sql)->rows;

		$index = null;
		foreach ($rows as $i => $row) {
			if ((int)$row['product_id'] === $product_id) {
				$index = $i;
				break;
			}
		}

		if ($index === null) {
			return ['prev' => null, 'next' => null, 'index' => 0, 'total' => count($rows)];
		}

		return [
			'prev'  => $rows[$index - 1] ?? null,
			'next'  => $rows[$index + 1] ?? null,
			'index' => $index,
			'total' => count($rows)
		];
	}
}
