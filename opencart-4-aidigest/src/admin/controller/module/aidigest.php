<?php
namespace Opencart\Admin\Controller\Extension\Aidigest\Module;
/**
 * Admin Controller for AIDigest: briefing config, generator, email dispatch & Dashboard card injection.
 */
class Aidigest extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/aidigest/module/aidigest';

	private array $defaults = [
		'module_aidigest_status'    => 0,
		'module_aidigest_email'     => '',
		'module_aidigest_mode'      => 'local',
		'module_aidigest_api_key'   => '',
		'module_aidigest_dashboard' => 1,
		'module_aidigest_cron_key'  => ''
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_aidigest_module_aidigest;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['generate_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.generate', $token));
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_aidigest');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		if ($data['module_aidigest_email'] === '') {
			$data['module_aidigest_email'] = (string)$this->config->get('config_email');
		}
		if ($data['module_aidigest_cron_key'] === '') {
			$data['module_aidigest_cron_key'] = substr(md5((string)HTTP_CATALOG), 0, 12);
		}
		$data['has_api_key'] = trim((string)$data['module_aidigest_api_key']) !== '';
		$data['module_aidigest_api_key'] = '';
		$data['cron_url'] = HTTP_CATALOG . 'index.php?route=' . $this->route . '.cron&key=' . urlencode((string)$data['module_aidigest_cron_key']);
		$data['latest'] = $this->model()->getLatestBrief();
		$data['history'] = $this->model()->getHistory(10);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function save(): void {
		$this->load->language($this->route);
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$post = $this->request->post;
			$this->load->model('setting/setting');
			$existing = $this->model_setting_setting->getSetting('module_aidigest');
			$postedKey = trim(html_entity_decode((string)($post['module_aidigest_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aidigest_api_key'] ?? '');
			$mode = (string)($post['module_aidigest_mode'] ?? 'local');
			if (!in_array($mode, ['local', 'openai', 'gemini'], true)) {
				$mode = 'local';
			}
			$this->model_setting_setting->editSetting('module_aidigest', [
				'module_aidigest_status'    => (int)!empty($post['module_aidigest_status']),
				'module_aidigest_email'     => trim((string)($post['module_aidigest_email'] ?? $this->config->get('config_email'))),
				'module_aidigest_mode'      => $mode,
				'module_aidigest_api_key'   => $apiKey,
				'module_aidigest_dashboard' => (int)!empty($post['module_aidigest_dashboard']),
				'module_aidigest_cron_key'  => trim((string)($post['module_aidigest_cron_key'] ?? '')) ?: substr(md5((string)HTTP_CATALOG), 0, 12)
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function generate(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$brief = $this->model()->generateBriefing();
			$json['success'] = 'Generated executive briefing #' . (int)($brief['brief_id'] ?? 0) . ' for ' . ($brief['brief_date'] ?? date('Y-m-d')) . '.';
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function injectDashboard(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('module_aidigest_status') || !(int)$this->config->get('module_aidigest_dashboard')) {
			return;
		}
		$brief = $this->model()->getLatestBrief();
		if (!$brief) {
			$brief = $this->model()->generateBriefing();
		}
		if (!$brief) return;
		$token = 'user_token=' . ($this->session->data['user_token'] ?? '');
		$link = $this->url->link($this->route, $token);
		$card = '<div class="card border-primary mb-3" id="aidigest-dashboard-card">'
			. '<div class="card-header bg-primary text-white d-flex justify-content-between align-items-center"><span><i class="fa-solid fa-newspaper me-1"></i> AI Operations Digest (' . htmlspecialchars((string)$brief['brief_date'], ENT_QUOTES, 'UTF-8') . ')</span>'
			. '<a href="' . $link . '" class="btn btn-sm btn-light">Open Digest Settings</a></div>'
			. '<div class="card-body"><p class="mb-2 fw-semibold">' . htmlspecialchars((string)$brief['ai_narrative'], ENT_QUOTES, 'UTF-8') . '</p>'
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
		if ($pos !== false) {
			$output = substr_replace($output, $card, $pos + strlen($anchor), 0);
		} else {
			$output .= '<div class="container-fluid mt-3">' . $card . '</div>';
		}
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aidigest_dashboard_card');
		$this->model_setting_event->addEvent([
			'code' => 'aidigest_dashboard_card', 'description' => 'Inject AI Store Operations Digest briefing on Admin Dashboard',
			'trigger' => 'admin/view/common/dashboard/after', 'action' => $this->route . '.injectDashboard',
			'status' => 1, 'sort_order' => 2
		]);
		$this->model()->generateBriefing();
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aidigest_dashboard_card');
	}
}
