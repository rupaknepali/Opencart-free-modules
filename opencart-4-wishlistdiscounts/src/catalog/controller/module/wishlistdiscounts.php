<?php
namespace Opencart\Catalog\Controller\Extension\Wishlistdiscounts\Module;
/**
 * WishlistDiscounts: archives wishlist add/remove activity automatically.
 */
class Wishlistdiscounts extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/wishlistdiscounts/module/wishlistdiscounts';

	/**
	 * Event: catalog/model/account/wishlist.addWishlist/after
	 */
	public function onAddWishlist(string &$route, array &$args, mixed &$output): void {
		$customer_id = (int)($args[0] ?? 0);
		$product_id = (int)($args[1] ?? 0);
		if ($customer_id > 0 && $product_id > 0) {
			$this->load->model($this->route);
			$this->model_extension_wishlistdiscounts_module_wishlistdiscounts->recordAdd((int)$this->config->get('config_store_id'), $customer_id, $product_id);
		}
	}

	/**
	 * Event: catalog/model/account/wishlist.deleteWishlists/before
	 */
	public function onDeleteWishlist(string &$route, array &$args): void {
		$customer_id = (int)($args[0] ?? 0);
		$product_id = (int)($args[1] ?? 0);
		if ($customer_id > 0) {
			$this->load->model($this->route);
			$this->model_extension_wishlistdiscounts_module_wishlistdiscounts->recordArchive((int)$this->config->get('config_store_id'), $customer_id, $product_id);
		}
	}
}
