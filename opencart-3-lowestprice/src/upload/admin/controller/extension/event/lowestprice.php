<?php
/**
 * Lowest Price in the Last 30 Days for OpenCart 3: record a product's price as soon as it is saved.
 */
class ControllerExtensionEventLowestprice extends Controller {
	/**
	 * Triggers: admin/model/catalog/product/addProduct/after and admin/model/catalog/product/editProduct/after
	 */
	public function productSave(&$route, &$args, &$output): void {
		$product_id = substr($route, -10) == 'addProduct' ? (int)$output : (int)(isset($args[0]) ? $args[0] : 0);

		if ($product_id) {
			$this->load->model('extension/module/lowestprice');

			$this->model_extension_module_lowestprice->snapshot($product_id);
		}
	}
}
