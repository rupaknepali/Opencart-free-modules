<?php
/**
 * WishlistDiscounts for OpenCart 3.0.5.1: records wishlist additions & removals into archive.
 */
class ControllerExtensionModuleWishlistdiscounts extends Controller {
	private $route = 'extension/module/wishlistdiscounts';

	/**
	 * Event: catalog/model/account/wishlist/addWishlist/after
	 */
	public function onAddWishlist(&$route, &$args, &$output = null): void {
		$customer_id = (int)$this->customer->getId();
		$product_id = (int)($args[0] ?? 0);
		if ($customer_id > 0 && $product_id > 0) {
			$this->load->model($this->route);
			$this->model_extension_module_wishlistdiscounts->recordAdd((int)$this->config->get('config_store_id'), $customer_id, $product_id);
		}
	}

	/**
	 * Event: catalog/model/account/wishlist/deleteWishlist/before
	 */
	public function onDeleteWishlist(&$route, &$args): void {
		$customer_id = (int)$this->customer->getId();
		$product_id = (int)($args[0] ?? 0);
		if ($customer_id > 0) {
			$this->load->model($this->route);
			$this->model_extension_module_wishlistdiscounts->recordArchive((int)$this->config->get('config_store_id'), $customer_id, $product_id);
		}
	}
}
