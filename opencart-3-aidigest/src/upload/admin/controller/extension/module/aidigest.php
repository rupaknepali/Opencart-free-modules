<?php
/**
 * Admin Controller for OC3 AIDigest.
 */
class ControllerExtensionModuleAidigest extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/aidigest');
		$this->load->model('extension/module/aidigest');
		$this->load->model('setting/setting');
		$this->model_extension_module_aidigest->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;
			$existing = $this->model_setting_setting->getSetting('module_aidigest');
			$postedKey = trim(html_entity_decode((string)($post['module_aidigest_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aidigest_api_key'] ?? '');
			$mode = (string)($post['module_aidigest_mode'] ?? 'local');
			if (!in_array($mode, array('local', 'openai', 'gemini'), true)) $mode = 'local';
			$this->model_setting_setting->editSetting('module_aidigest', array(
				'module_aidigest_status'    => (int)!empty($post['module_aidigest_status']),
				'module_aidigest_email'     => trim((string)($post['module_aidigest_email'] ?? $this->config->get('config_email'))),
				'module_aidigest_mode'      => $mode,
				'module_aidigest_api_key'   => $apiKey,
				'module_aidigest_dashboard' => (int)!empty($post['module_aidigest_dashboard']),
				'module_aidigest_cron_key'  => trim((string)($post['module_aidigest_cron_key'] ?? '')) ?: substr(md5((string)HTTP_CATALOG), 0, 12)
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('extension/module/aidigest', 'user_token=' . $this->session->data['user_token'], true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/aidigest', $token, true))
		);

		$saved = $this->model_setting_setting->getSetting('module_aidigest');
		$defaults = array('module_aidigest_status' => 0, 'module_aidigest_email' => $this->config->get('config_email'), 'module_aidigest_mode' => 'local', 'module_aidigest_api_key' => '', 'module_aidigest_dashboard' => 1, 'module_aidigest_cron_key' => substr(md5((string)HTTP_CATALOG), 0, 12));
		foreach ($defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		$data['has_api_key'] = trim((string)$data['module_aidigest_api_key']) !== '';
		$data['module_aidigest_api_key'] = '';
		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? ''; unset($this->session->data['success']);

		$data['action'] = $this->url->link('extension/module/aidigest', $token, true);
		$data['generate_url'] = html_entity_decode($this->url->link('extension/module/aidigest/generate', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cron_url'] = HTTP_CATALOG . 'index.php?route=extension/module/aidigest/cron&key=' . urlencode((string)$data['module_aidigest_cron_key']);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['latest'] = $this->model_extension_module_aidigest->getLatestBrief();
		$data['history'] = $this->model_extension_module_aidigest->getHistory(10);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view('extension/module/aidigest', $data));
	}

	public function generate() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aidigest')) $json['error'] = 'Permission denied.';
		else {
			$this->load->model('extension/module/aidigest');
			$brief = $this->model_extension_module_aidigest->generateBriefing();
			$json['success'] = 'Generated executive briefing #' . (int)($brief['brief_id'] ?? 0) . ' for ' . ($brief['brief_date'] ?? date('Y-m-d')) . '.';
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function injectDashboard(&$route, &$args, &$output) {
		if (!(int)$this->config->get('module_aidigest_status') || !(int)$this->config->get('module_aidigest_dashboard')) return;
		$this->load->model('extension/module/aidigest');
		$brief = $this->model_extension_module_aidigest->getLatestBrief();
		if (!$brief) $brief = $this->model_extension_module_aidigest->generateBriefing();
		if (!$brief) return;
		$token = 'user_token=' . ($this->session->data['user_token'] ?? '');
		$link = $this->url->link('extension/module/aidigest', $token, true);
		$card = '<div class="panel panel-primary" id="aidigest-dashboard-card" style="margin-bottom:15px;">'
			. '<div class="panel-heading clearfix"><strong class="pull-left"><i class="fa fa-newspaper-o"></i> AI Operations Digest (' . htmlspecialchars((string)$brief['brief_date'], ENT_QUOTES, 'UTF-8') . ')</strong>'
			. '<a href="' . $link . '" class="btn btn-xs btn-default pull-right">Open Digest Settings</a></div>'
			. '<div class="panel-body"><p style="font-weight:600;">' . htmlspecialchars((string)$brief['ai_narrative'], ENT_QUOTES, 'UTF-8') . '</p>'
			. '<div class="small">' . $brief['summary_html'] . '</div></div></div>';
		$contentPos = stripos($output, '<div id="content"');
		$anchor = '<div class="container-fluid">';
		$pos = false;
		if ($contentPos !== false) {
			$hdrCf = stripos($output, $anchor, $contentPos);
			if ($hdrCf !== false) {
				$pos = stripos($output, $anchor, $hdrCf + strlen($anchor));
			}
		}
		if ($pos !== false) $output = substr_replace($output, $card, $pos + strlen($anchor), 0);
		else $output .= '<div class="container-fluid">' . $card . '</div>';
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/aidigest')) $this->error['warning'] = $this->language->get('error_permission');
		return !$this->error;
	}

	public function install() {
		$this->load->model('extension/module/aidigest');
		$this->load->model('setting/event');
		$this->model_extension_module_aidigest->ensureTables();
		$this->model_setting_event->deleteEventByCode('aidigest_dashboard_card');
		$this->model_setting_event->addEvent('aidigest_dashboard_card', 'admin/view/common/dashboard/after', 'extension/module/aidigest/injectDashboard', 1, 2);
		$this->model_extension_module_aidigest->generateBriefing();
	}

	public function uninstall() {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aidigest_dashboard_card');
	}
}
