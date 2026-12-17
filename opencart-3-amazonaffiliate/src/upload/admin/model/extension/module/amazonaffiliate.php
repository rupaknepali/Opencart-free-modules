<?php
/**
 * AmazonAffiliate for OpenCart 3.0.5.1: Creators API (OAuth 2.0 + camelCase),
 * local image cache, native OpenCart product upsert, and click tracking persistence.
 */
class ModelExtensionModuleAmazonaffiliate extends Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "amazonaffiliate_product` (
			`amazon_id` INT(11) NOT NULL AUTO_INCREMENT,
			`store_id` INT(11) NOT NULL DEFAULT '0',
			`product_id` INT(11) NOT NULL,
			`asin` VARCHAR(20) NOT NULL,
			`marketplace` VARCHAR(64) NOT NULL DEFAULT 'www.amazon.com',
			`partner_tag` VARCHAR(64) NOT NULL DEFAULT '',
			`associate_url` TEXT NOT NULL,
			`image_url` TEXT NOT NULL,
			`last_price` DECIMAL(15,4) NOT NULL DEFAULT '0.0000',
			`clicks` INT(11) NOT NULL DEFAULT '0',
			`last_synced` DATETIME NOT NULL,
			`date_added` DATETIME NOT NULL,
			PRIMARY KEY (`amazon_id`),
			UNIQUE KEY `store_product` (`store_id`, `product_id`),
			KEY `store_asin` (`store_id`, `asin`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	private function tokenEndpoint(string $region): string {
		if ($region === 'eu') {
			return 'https://api.amazon.co.uk/auth/o2/token';
		}
		if ($region === 'fe') {
			return 'https://api.amazon.co.jp/auth/o2/token';
		}
		return 'https://api.amazon.com/auth/o2/token';
	}

	public function fetchAccessToken(array $settings): array {
		$client_id = trim((string)($settings['module_amazonaffiliate_client_id'] ?? ''));
		$client_secret = trim((string)($settings['module_amazonaffiliate_client_secret'] ?? ''));
		if ($client_id === '' || $client_secret === '') {
			return array('error' => 'Enter your Amazon Creators API Credential ID and Secret first (or click Load Demo Sample to test locally).');
		}

		$ch = curl_init($this->tokenEndpoint((string)$settings['module_amazonaffiliate_region']));
		curl_setopt_array($ch, array(
			CURLOPT_POST           => true,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT        => 15,
			CURLOPT_HTTPHEADER     => array('Content-Type: application/json'),
			CURLOPT_POSTFIELDS     => json_encode(array(
				'grant_type'    => 'client_credentials',
				'client_id'     => $client_id,
				'client_secret' => $client_secret,
				'scope'         => 'creatorsapi::default'
			))
		));
		$raw = (string)curl_exec($ch);
		$err = curl_error($ch);
		$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		$res = json_decode($raw, true) ?: array();
		if ($err || $code >= 400 || empty($res['access_token'])) {
			$msg = $res['error_description'] ?? ($res['error'] ?? ($err ?: 'HTTP ' . $code));
			return array('error' => 'Creators API OAuth error: ' . $msg);
		}

		return array('token' => (string)$res['access_token']);
	}

	public function queryCreatorsApi(array $settings, string $type, string $query): array {
		$auth = $this->fetchAccessToken($settings);
		if (!empty($auth['error'])) {
			return $auth;
		}

		$marketplace = trim((string)($settings['module_amazonaffiliate_marketplace'] ?? 'www.amazon.com')) ?: 'www.amazon.com';
		$tag = trim((string)($settings['module_amazonaffiliate_partner_tag'] ?? ''));

		$resources = array(
			'images.primary.large',
			'images.primary.medium',
			'itemInfo.title',
			'itemInfo.features',
			'offersV2.listings.price'
		);

		if ($type === 'asin') {
			$asins = array_values(array_filter(array_map(function ($s) {
				return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $s));
			}, explode(',', $query))));
			$endpoint = 'https://creatorsapi.amazon/catalog/v1/getItems';
			$payload = array(
				'itemIds'     => array_slice($asins, 0, 10),
				'itemIdType'  => 'ASIN',
				'partnerTag'  => $tag,
				'marketplace' => $marketplace,
				'resources'   => $resources
			);
		} else {
			$endpoint = 'https://creatorsapi.amazon/catalog/v1/searchItems';
			$payload = array(
				'keywords'    => $query,
				'itemCount'   => 10,
				'partnerTag'  => $tag,
				'marketplace' => $marketplace,
				'resources'   => $resources
			);
		}

		$ch = curl_init($endpoint);
		curl_setopt_array($ch, array(
			CURLOPT_POST           => true,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT        => 18,
			CURLOPT_HTTPHEADER     => array(
				'Authorization: Bearer ' . $auth['token'],
				'Content-Type: application/json',
				'x-marketplace: ' . $marketplace
			),
			CURLOPT_POSTFIELDS     => json_encode($payload)
		));
		$raw = (string)curl_exec($ch);
		$err = curl_error($ch);
		$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		$res = json_decode($raw, true) ?: array();
		if ($err || $code >= 400) {
			$msg = $res['errors'][0]['message'] ?? ($res['message'] ?? ($err ?: 'HTTP ' . $code));
			return array('error' => 'Creators API error: ' . $msg);
		}

		$raw_items = $res['searchResult']['items'] ?? ($res['itemsResult']['items'] ?? array());
		$items = array();
		foreach ($raw_items as $item) {
			$asin = (string)($item['asin'] ?? '');
			if ($asin === '') {
				continue;
			}
			$items[] = array(
				'asin'     => $asin,
				'title'    => (string)($item['itemInfo']['title']['displayValue'] ?? ('Amazon Product ' . $asin)),
				'features' => (array)($item['itemInfo']['features']['displayValues'] ?? array()),
				'image'    => (string)($item['images']['primary']['large']['url'] ?? ($item['images']['primary']['medium']['url'] ?? '')),
				'price'    => $this->extractOfferPrice($item),
				'url'      => (string)($item['detailPageURL'] ?? ('https://' . $marketplace . '/dp/' . $asin . ($tag ? '?tag=' . rawurlencode($tag) : '')))
			);
		}

		return array('items' => $items);
	}

	public function extractOfferPrice(array $item): float {
		$listings = (array)($item['offersV2']['listings'] ?? array());
		if ($listings) {
			$chosen = $listings[0];
			foreach ($listings as $listing) {
				if (!empty($listing['isBuyBoxWinner'])) {
					$chosen = $listing;
					break;
				}
			}
			$price = (float)($chosen['price']['money']['amount'] ?? ($chosen['price']['amount'] ?? 0));
			if ($price > 0) {
				return $price;
			}
		}

		return (float)($item['offers']['listings'][0]['price']['amount'] ?? 0);
	}

	public function sampleCreatorsItems(string $query, array $settings): array {
		$marketplace = trim((string)($settings['module_amazonaffiliate_marketplace'] ?? 'www.amazon.com')) ?: 'www.amazon.com';
		$tag = trim((string)($settings['module_amazonaffiliate_partner_tag'] ?? '')) ?: 'webocreation-20';
		$label = $query !== '' ? $query : 'Creator Studio';

		return array(
			array(
				'asin'     => 'B0DEMO1001',
				'title'    => 'Sony Alpha Compact Mirrorless Kit (' . $label . ')',
				'features' => array(
					'Imported via Amazon Creators API camelCase JSON schema',
					'OAuth 2.0 client_credentials token compatible (no PA-API SigV4 needed)',
					'Live click counter and affiliate disclosure on storefront product page'
				),
				'image'    => '',
				'price'    => 699.99,
				'url'      => 'https://' . $marketplace . '/dp/B0DEMO1001?tag=' . rawurlencode($tag)
			),
			array(
				'asin'     => 'B0DEMO1002',
				'title'    => 'Anker USB-C 100W GaN Charger Dock',
				'features' => array(
					'Dual USB-C fast charging ports with compact foldable prongs',
					'Supports scheduled cron price synchronization via getItems'
				),
				'image'    => '',
				'price'    => 59.99,
				'url'      => 'https://' . $marketplace . '/dp/B0DEMO1002?tag=' . rawurlencode($tag)
			)
		);
	}

	public function downloadProductImage(string $url, string $asin): string {
		if ($url === '' || !preg_match('/^https?:\/\//i', $url)) {
			return '';
		}

		$dir = DIR_IMAGE . 'catalog/amazon/';
		if (!is_dir($dir)) {
			@mkdir($dir, 0755, true);
		}

		$ext = strtolower(pathinfo((string)parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
		if (!in_array($ext, array('jpg', 'jpeg', 'png', 'webp'), true)) {
			$ext = 'jpg';
		}

		$rel = 'catalog/amazon/' . preg_replace('/[^A-Za-z0-9_-]/', '', $asin) . '.' . $ext;
		$target = DIR_IMAGE . $rel;

		$ch = curl_init($url);
		curl_setopt_array($ch, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_TIMEOUT        => 12
		));
		$bin = curl_exec($ch);
		$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		if (is_string($bin) && strlen($bin) > 256 && $code === 200 && @file_put_contents($target, $bin) !== false) {
			return $rel;
		}

		return '';
	}

	public function upsertOpenCartProduct(int $store_id, array $item): int {
		$this->load->model('catalog/product');
		$this->load->model('localisation/language');

		$existing = $this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "amazonaffiliate_product` WHERE `store_id` = '" . $store_id . "' AND `asin` = '" . $this->db->escape($item['asin']) . "'")->row;

		$desc_html = '';
		if (!empty($item['features'])) {
			$desc_html = '<ul>';
			foreach ($item['features'] as $line) {
				$desc_html .= '<li>' . htmlspecialchars(trim((string)$line), ENT_QUOTES, 'UTF-8') . '</li>';
			}
			$desc_html .= '</ul>';
		} else {
			$desc_html = '<p>' . htmlspecialchars((string)$item['title'], ENT_QUOTES, 'UTF-8') . '</p>';
		}

		$image_path = $this->downloadProductImage((string)$item['image_url'], (string)$item['asin']);
		if ($image_path === '') {
			$sample = $this->db->query("SELECT `image` FROM `" . DB_PREFIX . "product` WHERE `image` != '' ORDER BY `product_id` ASC LIMIT 1")->row;
			$image_path = (string)($sample['image'] ?? '');
		}

		$languages = $this->model_localisation_language->getLanguages();
		$descriptions = array();
		foreach ($languages as $lang) {
			$descriptions[(int)$lang['language_id']] = array(
				'name'             => mb_substr((string)$item['title'], 0, 255),
				'description'      => $desc_html,
				'tag'              => 'amazon, ' . $item['asin'],
				'meta_title'       => mb_substr((string)$item['title'], 0, 255),
				'meta_description' => mb_substr(strip_tags($desc_html), 0, 255),
				'meta_keyword'     => $item['asin']
			);
		}

		if ($existing && (int)$existing['product_id'] > 0) {
			$product_id = (int)$existing['product_id'];
			$this->db->query("UPDATE `" . DB_PREFIX . "product` SET `price` = '" . (float)$item['price'] . "', `date_modified` = NOW() WHERE `product_id` = '" . $product_id . "'");
		} else {
			$product_data = array(
				'product_description' => $descriptions,
				'model'               => $item['asin'],
				'sku'                 => 'AMZ-' . $item['asin'],
				'upc'                 => '',
				'ean'                 => '',
				'jan'                 => '',
				'isbn'                => '',
				'mpn'                 => '',
				'location'            => 'Amazon',
				'quantity'            => 99,
				'minimum'             => 1,
				'subtract'            => 0,
				'stock_status_id'     => (int)$this->config->get('config_stock_status_id') ?: 7,
				'date_available'      => date('Y-m-d'),
				'manufacturer_id'     => 0,
				'shipping'            => 0,
				'price'               => (float)$item['price'],
				'points'              => 0,
				'weight'              => 0,
				'weight_class_id'     => (int)$this->config->get('config_weight_class_id') ?: 1,
				'length'              => 0,
				'width'               => 0,
				'height'              => 0,
				'length_class_id'     => (int)$this->config->get('config_length_class_id') ?: 1,
				'status'              => 1,
				'tax_class_id'        => 0,
				'sort_order'          => 0,
				'image'               => $image_path,
				'product_store'       => array($store_id),
				'product_category'    => !empty($item['category_id']) ? array((int)$item['category_id']) : array()
			);

			$product_id = (int)$this->model_catalog_product->addProduct($product_data);
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "amazonaffiliate_product` SET
			`store_id` = '" . $store_id . "',
			`product_id` = '" . $product_id . "',
			`asin` = '" . $this->db->escape((string)$item['asin']) . "',
			`marketplace` = '" . $this->db->escape((string)$item['marketplace']) . "',
			`partner_tag` = '" . $this->db->escape((string)$item['partner_tag']) . "',
			`associate_url` = '" . $this->db->escape((string)$item['url']) . "',
			`image_url` = '" . $this->db->escape((string)$item['image_url']) . "',
			`last_price` = '" . (float)$item['price'] . "',
			`last_synced` = NOW(),
			`date_added` = NOW()
			ON DUPLICATE KEY UPDATE `associate_url` = VALUES(`associate_url`), `last_price` = VALUES(`last_price`), `last_synced` = NOW()");

		return $product_id;
	}

	public function getImportedProducts(int $store_id): array {
		$lang_id = (int)$this->config->get('config_language_id');

		return $this->db->query("SELECT ap.*, pd.`name`, p.`price` AS `oc_price`, p.`status`
			FROM `" . DB_PREFIX . "amazonaffiliate_product` ap
			LEFT JOIN `" . DB_PREFIX . "product` p ON (p.`product_id` = ap.`product_id`)
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.`product_id` = ap.`product_id` AND pd.`language_id` = '" . $lang_id . "')
			WHERE ap.`store_id` = '" . $store_id . "'
			ORDER BY ap.`amazon_id` DESC LIMIT 200")->rows;
	}

	public function syncPrices(int $store_id, array $settings): array {
		$rows = $this->db->query("SELECT `amazon_id`, `product_id`, `asin` FROM `" . DB_PREFIX . "amazonaffiliate_product` WHERE `store_id` = '" . $store_id . "'")->rows;
		if (!$rows) {
			return array('updated' => 0);
		}

		$asins = array_map(function ($r) {
			return $r['asin'];
		}, $rows);
		$real_asins = array_filter($asins, function ($a) {
			return strpos($a, 'B0DEMO') !== 0;
		});
		if (!$real_asins) {
			$this->db->query("UPDATE `" . DB_PREFIX . "amazonaffiliate_product` SET `last_synced` = NOW() WHERE `store_id` = '" . $store_id . "'");
			return array('updated' => count($rows));
		}

		$updated = 0;
		$markup = (float)($settings['module_amazonaffiliate_markup'] ?? 0);
		foreach (array_chunk(array_values($real_asins), 10) as $chunk) {
			$res = $this->queryCreatorsApi($settings, 'asin', implode(',', $chunk));
			if (!empty($res['error'])) {
				return $res;
			}
			foreach ($res['items'] as $item) {
				$price = (float)$item['price'];
				if ($markup != 0) {
					$price = round($price * (1 + ($markup / 100)), 2);
				}
				foreach ($rows as $r) {
					if ($r['asin'] === $item['asin']) {
						if ($price > 0) {
							$this->db->query("UPDATE `" . DB_PREFIX . "product` SET `price` = '" . $price . "', `date_modified` = NOW() WHERE `product_id` = '" . (int)$r['product_id'] . "'");
							$this->db->query("UPDATE `" . DB_PREFIX . "amazonaffiliate_product` SET `last_price` = '" . $price . "', `last_synced` = NOW() WHERE `amazon_id` = '" . (int)$r['amazon_id'] . "'");
						} else {
							$this->db->query("UPDATE `" . DB_PREFIX . "amazonaffiliate_product` SET `last_synced` = NOW() WHERE `amazon_id` = '" . (int)$r['amazon_id'] . "'");
						}
						$updated++;
					}
				}
			}
		}

		return array('updated' => $updated);
	}
}
