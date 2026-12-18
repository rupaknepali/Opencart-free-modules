<?php
namespace Opencart\Catalog\Controller\Extension\Aimarketingcopy\Module;
/**
 * Catalog Controller for AIMarketingCopy: health endpoint.
 */
class Aimarketingcopy extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(['module' => 'aimarketingcopy', 'enabled' => (bool)$this->config->get('module_aimarketingcopy_status')]));
	}
}
