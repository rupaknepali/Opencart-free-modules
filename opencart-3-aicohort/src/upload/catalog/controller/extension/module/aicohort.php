<?php
/**
 * Catalog Controller for OC3 AICohort: status health endpoint.
 */
class ControllerExtensionModuleAicohort extends Controller {
	public function index() {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(array('module' => 'aicohort', 'enabled' => (bool)$this->config->get('module_aicohort_status'))));
	}
}
