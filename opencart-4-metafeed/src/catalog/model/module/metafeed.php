<?php
namespace Opencart\Catalog\Model\Extension\Metafeed\Module;
/**
 * Meta Catalog Feed: turns OpenCart products into rows for a Facebook and Instagram catalog.
 */
class Metafeed extends \Opencart\System\Engine\Model {
	private const COLUMNS = ['id', 'title', 'description', 'availability', 'condition', 'price', 'sale_price', 'link', 'image_link', 'additional_image_link', 'brand', 'gtin', 'mpn', 'product_type', 'google_product_category', 'quantity_to_sell_on_facebook'];

	/**
	 * The header row. Models are loaded through a proxy, so callers need a method, not the constant.
	 */
	public function getColumns(): array {
		return self::COLUMNS;
	}

	public function getProductIds(): array {
		$query = $this->db->query("SELECT `p`.`product_id` FROM `" . DB_PREFIX . "product` `p` LEFT JOIN `" . DB_PREFIX . "product_to_store` `p2s` ON (`p`.`product_id` = `p2s`.`product_id`) WHERE `p2s`.`store_id` = '" . (int)$this->config->get('config_store_id') . "' AND `p`.`status` = '1' AND `p`.`date_available` <= NOW() ORDER BY `p`.`product_id` ASC");

		return array_column($query->rows, 'product_id');
	}

	/**
	 * Returns ['row' => [...]] or ['skip' => reason].
	 */
	public function getRow(int $product_id, array $setting): array {
		$this->load->model('catalog/product');

		$product = $this->model_catalog_product->getProduct($product_id);

		if (!$product) {
			return ['skip' => 'missing'];
		}

		if (!$product['image'] || !is_file(DIR_IMAGE . $product['image'])) {
			return ['skip' => 'image'];
		}

		// getProduct() already applies quantity-1 discounts to the price.
		$price = (float)$product['price'];

		if ($price <= 0) {
			return ['skip' => 'price'];
		}

		$in_stock = $product['quantity'] > 0 || !$product['subtract'];

		if (!$in_stock && !$setting['out_of_stock']) {
			return ['skip' => 'stock'];
		}

		$currency = $setting['currency'];
		$tax = (bool)$setting['tax'];

		$money = function (float $amount) use ($product, $currency, $tax): string {
			$amount = $this->tax->calculate($amount, (int)$product['tax_class_id'], $tax);

			return number_format((float)$this->currency->format($amount, $currency, 0, false), 2, '.', '') . ' ' . $currency;
		};

		$decode = fn($text): string => html_entity_decode((string)$text, ENT_QUOTES, 'UTF-8');

		// Plain text: Meta does not accept HTML in descriptions. OpenCart stores the HTML encoded, and the HTML has its own
		// entities (&rsquo; &nbsp;), so decode once to get HTML, strip the tags, then decode the entities that are left.
		$description = trim(preg_replace('/\s+/u', ' ', $decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>'], ' ', $decode($product['description']))))));

		if ($description === '') {
			$description = $decode($product['meta_description']) ?: $decode($product['name']);
		}

		$images = [];

		foreach ($this->model_catalog_product->getImages($product_id) as $image) {
			if ($image['image'] && is_file(DIR_IMAGE . $image['image'])) {
				$images[] = $this->imageUrl($image['image']);
			}
		}

		$codes = [];

		foreach ($this->db->query("SELECT `code`, `value` FROM `" . DB_PREFIX . "product_code` WHERE `product_id` = '" . (int)$product_id . "'")->rows as $code) {
			$codes[strtoupper($code['code'])] = trim($code['value']);
		}

		$gtin = '';

		// Digits only, and only lengths that are real GTINs (UPC 12, EAN 13, JAN 8 or 13, ITF-14).
		foreach (['EAN', 'UPC', 'JAN', 'ISBN'] as $key) {
			$value = preg_replace('/[\s-]/', '', $codes[$key] ?? '');

			if (preg_match('/^(\d{8}|\d{12}|\d{13}|\d{14})$/', $value)) {
				$gtin = $value;

				break;
			}
		}

		$special = (float)($product['special'] ?? 0);

		return ['row' => [
			'id'                           => (string)$product_id,
			'title'                        => mb_substr($decode($product['name']), 0, 200),
			'description'                  => mb_substr($description, 0, 9999),
			'availability'                 => $in_stock ? 'in stock' : 'out of stock',
			'condition'                    => $setting['condition'],
			'price'                        => $money($price),
			'sale_price'                   => $special > 0 && $special < $price ? $money($special) : '',
			'link'                         => html_entity_decode($this->url->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . $product_id), ENT_QUOTES, 'UTF-8'),
			'image_link'                   => $this->imageUrl($product['image']),
			'additional_image_link'        => implode(',', array_slice($images, 0, 10)),
			'brand'                        => mb_substr($this->getManufacturer((int)$product['manufacturer_id']) ?: $setting['brand'], 0, 100),
			'gtin'                         => $gtin,
			'mpn'                          => mb_substr($codes['MPN'] ?? '', 0, 100),
			'product_type'                 => mb_substr($this->getCategoryPath($product_id), 0, 1000),
			'google_product_category'      => $setting['category'],
			'quantity_to_sell_on_facebook' => $product['subtract'] ? (string)max(0, (int)$product['quantity']) : ''
		]];
	}

	/**
	 * The original image, not a resized copy: Meta wants at least 500 x 500 pixels.
	 */
	public function imageUrl(string $image): string {
		return $this->config->get('config_url') . 'image/' . implode('/', array_map('rawurlencode', explode('/', $image)));
	}

	public function isSmallImage(string $image): bool {
		$size = @getimagesize(DIR_IMAGE . $image);

		return $size && ($size[0] < 500 || $size[1] < 500);
	}

	private function getManufacturer(int $manufacturer_id): string {
		return html_entity_decode((string)($this->db->query("SELECT `name` FROM `" . DB_PREFIX . "manufacturer` WHERE `manufacturer_id` = '" . (int)$manufacturer_id . "'")->row['name'] ?? ''), ENT_QUOTES, 'UTF-8');
	}

	/**
	 * The deepest category the product is in, as "Parent > Child".
	 */
	private function getCategoryPath(int $product_id): string {
		$query = $this->db->query("SELECT `p2c`.`category_id`, MAX(`cp`.`level`) AS `depth` FROM `" . DB_PREFIX . "product_to_category` `p2c` LEFT JOIN `" . DB_PREFIX . "category_path` `cp` ON (`p2c`.`category_id` = `cp`.`category_id`) WHERE `p2c`.`product_id` = '" . (int)$product_id . "' GROUP BY `p2c`.`category_id` ORDER BY `depth` DESC, `p2c`.`category_id` ASC LIMIT 1");

		if (!$query->num_rows) {
			return '';
		}

		$names = $this->db->query("SELECT `cd`.`name` FROM `" . DB_PREFIX . "category_path` `cp` LEFT JOIN `" . DB_PREFIX . "category_description` `cd` ON (`cp`.`path_id` = `cd`.`category_id`) WHERE `cp`.`category_id` = '" . (int)$query->row['category_id'] . "' AND `cd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "' ORDER BY `cp`.`level` ASC")->rows;

		return implode(' > ', array_map(fn($row) => html_entity_decode($row['name'], ENT_QUOTES, 'UTF-8'), $names));
	}
}
