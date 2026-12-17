<?php
namespace Opencart\Catalog\Model\Extension\Amazonaffiliate\Module;
/**
 * AmazonAffiliate: product lookup, click counter, and catalog cron price sync.
 */
class Amazonaffiliate extends \Opencart\System\Engine\Model {
	public function getByProductId(int $store_id, int $product_id): array {
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "amazonaffiliate_product` WHERE `store_id` = '" . $store_id . "' AND `product_id` = '" . $product_id . "'")->row;
		if (!$row && $store_id > 0) {
			$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "amazonaffiliate_product` WHERE `store_id` = '0' AND `product_id` = '" . $product_id . "'")->row;
		}

		return $row ?: [];
	}

	public function incrementClick(int $amazon_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "amazonaffiliate_product` SET `clicks` = `clicks` + 1 WHERE `amazon_id` = '" . $amazon_id . "'");
	}

	public function syncPrices(int $store_id, array $settings): array {
		$rows = $this->db->query("SELECT `amazon_id`, `product_id`, `asin` FROM `" . DB_PREFIX . "amazonaffiliate_product` WHERE `store_id` = '" . $store_id . "'")->rows;
		if (!$rows) {
			return ['updated' => 0];
		}

		$real_asins = array_values(array_filter(array_map(fn($r) => $r['asin'], $rows), fn($a) => !str_starts_with($a, 'B0DEMO')));
		if (!$real_asins) {
			$this->db->query("UPDATE `" . DB_PREFIX . "amazonaffiliate_product` SET `last_synced` = NOW() WHERE `store_id` = '" . $store_id . "'");
			return ['updated' => count($rows), 'mode' => 'demo_timestamp_sync'];
		}

		$region = (string)($settings['module_amazonaffiliate_region'] ?? 'na');
		$token_url = match ($region) {
			'eu'    => 'https://api.amazon.co.uk/auth/o2/token',
			'fe'    => 'https://api.amazon.co.jp/auth/o2/token',
			default => 'https://api.amazon.com/auth/o2/token'
		};

		$ch = curl_init($token_url);
		curl_setopt_array($ch, [
			CURLOPT_POST           => true,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT        => 15,
			CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
			CURLOPT_POSTFIELDS     => json_encode([
				'grant_type'    => 'client_credentials',
				'client_id'     => trim((string)$settings['module_amazonaffiliate_client_id']),
				'client_secret' => trim((string)$settings['module_amazonaffiliate_client_secret']),
				'scope'         => 'creatorsapi::default'
			])
		]);
		$auth = json_decode((string)curl_exec($ch), true) ?: [];
		curl_close($ch);

		$token = (string)($auth['access_token'] ?? '');
		if ($token === '') {
			return ['updated' => 0, 'error' => 'Failed to authenticate with Amazon Creators API.'];
		}

		$marketplace = trim((string)($settings['module_amazonaffiliate_marketplace'] ?? 'www.amazon.com')) ?: 'www.amazon.com';
		$tag = trim((string)($settings['module_amazonaffiliate_partner_tag'] ?? ''));
		$markup = (float)($settings['module_amazonaffiliate_markup'] ?? 0);
		$updated = 0;

		foreach (array_chunk($real_asins, 10) as $chunk) {
			$ch = curl_init('https://creatorsapi.amazon/catalog/v1/getItems');
			curl_setopt_array($ch, [
				CURLOPT_POST           => true,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_TIMEOUT        => 18,
				CURLOPT_HTTPHEADER     => [
					'Authorization: Bearer ' . $token,
					'Content-Type: application/json',
					'x-marketplace: ' . $marketplace
				],
				CURLOPT_POSTFIELDS     => json_encode([
					'itemIds'     => $chunk,
					'itemIdType'  => 'ASIN',
					'partnerTag'  => $tag,
					'marketplace' => $marketplace,
					'resources'   => ['offersV2.listings.price']
				])
			]);
			$res = json_decode((string)curl_exec($ch), true) ?: [];
			curl_close($ch);

			foreach (($res['itemsResult']['items'] ?? []) as $item) {
				$asin = (string)($item['asin'] ?? '');
				$price = $this->extractOfferPrice($item);
				if ($markup != 0) {
					$price = round($price * (1 + ($markup / 100)), 2);
				}
				foreach ($rows as $r) {
					if ($r['asin'] === $asin) {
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

		return ['updated' => $updated];
	}

	private function extractOfferPrice(array $item): float {
		$listings = (array)($item['offersV2']['listings'] ?? []);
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
}
