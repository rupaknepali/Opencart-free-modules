<?php
namespace Opencart\Catalog\Controller\Extension\Aicohort\Module;
/**
 * Catalog Controller for AICohort: status health endpoint.
 */
class Aicohort extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(['module' => 'aicohort', 'enabled' => (bool)$this->config->get('module_aicohort_status')]));
	}
}
