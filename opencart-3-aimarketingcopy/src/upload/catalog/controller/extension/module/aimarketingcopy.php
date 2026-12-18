<?php
/**
 * Catalog Controller for OC3 AIMarketingCopy: health endpoint.
 */
class ControllerExtensionModuleAimarketingcopy extends Controller {
	public function index() {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(array('module' => 'aimarketingcopy', 'enabled' => (bool)$this->config->get('module_aimarketingcopy_status'))));
	}
}
