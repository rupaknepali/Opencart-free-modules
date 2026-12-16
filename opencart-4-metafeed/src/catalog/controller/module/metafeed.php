<?php
namespace Opencart\Catalog\Controller\Extension\Metafeed\Module;
/**
 * Meta Catalog Feed: a CSV product feed for a Facebook and Instagram catalog.
 *
 * Feed URL: index.php?route=extension/metafeed/module/metafeed.feed&key=<your key>
 */
class Metafeed extends \Opencart\System\Engine\Controller {
	public function feed(): void {
		$key = (string)$this->config->get('module_metafeed_key');

		if (!$this->config->get('module_metafeed_status') || $key === '' || !hash_equals($key, (string)($this->request->get['key'] ?? ''))) {
			$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 404 Not Found');
			$this->response->setOutput('Not found');

			return;
		}

		$this->load->model('localisation/currency');

		$currency = (string)$this->config->get('module_metafeed_currency');

		if (!$this->model_localisation_currency->getCurrencyByCode($currency)) {
			$currency = (string)$this->config->get('config_currency');
		}

		$minutes = (int)$this->config->get('module_metafeed_cache');

		$file = DIR_CACHE . 'metafeed.' . md5($key . $currency . $this->config->get('config_store_id')) . '.csv';

		// Meta fetches a scheduled feed at most once an hour, so a cached copy saves rebuilding it for every request.
		if ($minutes > 0 && is_file($file) && filemtime($file) > time() - $minutes * 60) {
			$csv = (string)file_get_contents($file);
		} else {
			$csv = $this->build($currency);

			if ($minutes > 0) {
				file_put_contents($file, $csv, LOCK_EX);
			}
		}

		$this->response->addHeader('Content-Type: text/csv; charset=utf-8');
		$this->response->addHeader('Content-Disposition: inline; filename="meta-catalog.csv"');
		$this->response->addHeader('X-Robots-Tag: noindex');
		$this->response->setOutput($csv);
	}

	private function build(string $currency): string {
		$this->load->model('extension/metafeed/module/metafeed');

		$model = $this->model_extension_metafeed_module_metafeed;

		$setting = [
			'currency'     => $currency,
			'tax'          => (int)$this->config->get('module_metafeed_tax'),
			'out_of_stock' => (int)$this->config->get('module_metafeed_out_of_stock'),
			'condition'    => (string)$this->config->get('module_metafeed_condition') ?: 'new',
			'brand'        => (string)$this->config->get('module_metafeed_brand') ?: html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8'),
			'category'     => (string)$this->config->get('module_metafeed_category')
		];

		$handle = fopen('php://temp', 'r+');

		fputcsv($handle, $model->getColumns(), ',', '"', '');

		foreach ($model->getProductIds() as $product_id) {
			$result = $model->getRow((int)$product_id, $setting);

			if (isset($result['row'])) {
				fputcsv($handle, array_values($result['row']), ',', '"', '');
			}
		}

		rewind($handle);

		$csv = (string)stream_get_contents($handle);

		fclose($handle);

		return $csv;
	}
}
