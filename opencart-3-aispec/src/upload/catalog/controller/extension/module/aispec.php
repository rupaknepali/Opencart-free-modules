<?php
/**
 * Catalog Controller for OC3 AISpec: JSON endpoint exposing extracted attributes.
 */
class ControllerExtensionModuleAispec extends Controller {
	public function index() {
		$pid = (int)($this->request->get['product_id'] ?? 0);
		$langId = (int)$this->config->get('config_language_id');
		$specs = array();
		if ($pid > 0 && (int)$this->config->get('module_aispec_status')) {
			$rows = $this->db->query("SELECT ad.name, pa.text FROM `" . DB_PREFIX . "product_attribute` pa INNER JOIN `" . DB_PREFIX . "attribute_description` ad ON (ad.attribute_id = pa.attribute_id AND ad.language_id = '" . $langId . "') WHERE pa.product_id = '" . $pid . "' AND pa.language_id = '" . $langId . "'")->rows;
			foreach ($rows as $r) $specs[$r['name']] = $r['text'];
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(array('product_id' => $pid, 'specs' => $specs)));
	}
}
