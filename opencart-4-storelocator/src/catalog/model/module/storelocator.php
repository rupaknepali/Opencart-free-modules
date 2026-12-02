<?php
namespace Opencart\Catalog\Model\Extension\Storelocator\Module;
/**
 * Store Locator: reads OpenCart's own locations (System > Localisation > Store Location).
 */
class Storelocator extends \Opencart\System\Engine\Model {
	/**
	 * @param array<int> $location_ids empty = every location
	 */
	public function getLocations(array $location_ids = []): array {
		$sql = "SELECT `location_id`, `name`, `address`, `telephone`, `geocode`, `image`, `open`, `comment` FROM `" . DB_PREFIX . "location`";

		$location_ids = array_filter(array_map('intval', $location_ids));

		if ($location_ids) {
			$sql .= " WHERE `location_id` IN (" . implode(',', $location_ids) . ")";
		}

		$sql .= " ORDER BY `name` ASC";

		return $this->db->query($sql)->rows;
	}
}
