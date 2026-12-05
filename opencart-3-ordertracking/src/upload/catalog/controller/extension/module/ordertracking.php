<?php
/**
 * Order Tracking for OpenCart 3.0.x: "Track package" links on Account > Order History > (order).
 */
class ControllerExtensionModuleOrdertracking extends Controller {
	/**
	 * Not a layout module: adding it to a layout shows nothing.
	 */
	public function index() {
		return '';
	}

	/**
	 * Event: catalog/view/account/order_info/after
	 */
	public function orderInfo(&$route, &$args, &$output) {
		if (!$this->config->get('module_ordertracking_status') || !$this->customer->isLogged() || empty($this->request->get['order_id'])) {
			return;
		}

		// Only the customer's own orders (the page itself checks this too).
		$query = $this->db->query("SELECT ot.* FROM `" . DB_PREFIX . "order_tracking` ot LEFT JOIN `" . DB_PREFIX . "order` o ON (o.`order_id` = ot.`order_id`) WHERE ot.`order_id` = '" . (int)$this->request->get['order_id'] . "' AND o.`customer_id` = '" . (int)$this->customer->getId() . "' ORDER BY ot.`date_added` ASC, ot.`order_tracking_id` ASC");

		if (!$query->num_rows) {
			return;
		}

		$this->load->language('extension/module/ordertracking');

		$data['ot_heading'] = $this->language->get('ot_heading');
		$data['ot_carrier'] = $this->language->get('ot_carrier');
		$data['ot_tracking'] = $this->language->get('ot_tracking');
		$data['ot_shipped'] = $this->language->get('ot_shipped');
		$data['ot_track'] = $this->language->get('ot_track');
		$data['ot_new_window'] = $this->language->get('ot_new_window');

		$data['trackings'] = array();

		foreach ($query->rows as $row) {
			$data['trackings'][] = array(
				'carrier'         => $row['carrier'],
				'tracking_number' => $row['tracking_number'],
				'url'             => $row['url'],
				'date_added'      => date($this->language->get('date_format_short'), strtotime($row['date_added']))
			);
		}

		$html = $this->load->view('extension/module/ordertracking', $data);

		// Above the History heading; above the Continue button if a theme changed that markup.
		if (($position = strrpos($output, '<h3>')) === false) {
			$position = strrpos($output, '<div class="buttons');
		}

		if ($position !== false) {
			$output = substr_replace($output, $html, $position, 0);
		}
	}
}
