<?php
namespace Opencart\Admin\Controller\Extension\Howdidyouhear\Module;
/**
 * HowDidYouHearAboutUs: admin settings, channel CRUD, pie chart analytics, CSV export,
 * counter reset, and customer view panel integration.
 */
class Howdidyouhear extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/howdidyouhear/module/howdidyouhear';

	private function defaults(int $language_id): array {
		return [
			'module_howdidyouhear_status'            => 0,
			'module_howdidyouhear_layout'            => 'select',
			'module_howdidyouhear_required'          => 0,
			'module_howdidyouhear_show_register'     => 1,
			'module_howdidyouhear_show_checkout_reg' => 1,
			'module_howdidyouhear_show_guest'        => 1,
			'module_howdidyouhear_allow_other'       => 1,
			'module_howdidyouhear_text'              => [
				$language_id => [
					'question'          => 'How did you hear about us?',
					'other_label'       => 'Other (please specify)',
					'other_placeholder' => 'Tell us where you found our store...',
					'error_required'    => 'Please tell us how you heard about us!'
				]
			]
		];
	}

	private function getStoreSettings(int $store_id, int $default_lang_id): array {
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_howdidyouhear', $store_id);
		if (!$saved && $store_id > 0) {
			$saved = $this->model_setting_setting->getSetting('module_howdidyouhear', 0);
		}

		$data = [];
		foreach ($this->defaults($default_lang_id) as $key => $value) {
			$data[$key] = array_key_exists($key, $saved) ? $saved[$key] : $value;
		}

		return $data;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->load->model($this->route);
		$this->load->model('localisation/language');
		$this->load->model('setting/store');

		$this->model_extension_howdidyouhear_module_howdidyouhear->ensureTables();

		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$store_id = max(0, (int)($this->request->get['store_id'] ?? 0));

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token . '&store_id=' . $store_id)]
		];

		$data['store_id'] = $store_id;
		$data['stores'] = [['store_id' => 0, 'name' => $this->language->get('text_default_store')]];
		foreach ($this->model_setting_store->getStores() as $store) {
			$data['stores'][] = ['store_id' => (int)$store['store_id'], 'name' => $store['name']];
		}

		$data['store_switch_url'] = html_entity_decode($this->url->link($this->route, $token), ENT_QUOTES, 'UTF-8');
		$data['save'] = $this->url->link($this->route . '.save', $token . '&store_id=' . $store_id);
		$data['export_url'] = html_entity_decode($this->url->link($this->route . '.export', $token . '&store_id=' . $store_id), ENT_QUOTES, 'UTF-8');
		$data['reset_url'] = html_entity_decode($this->url->link($this->route . '.reset', $token . '&store_id=' . $store_id), ENT_QUOTES, 'UTF-8');
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$languages = $this->model_localisation_language->getLanguages();
		$data['languages'] = array_values($languages);
		$default_lang_id = (int)$this->config->get('config_language_id');

		$data += $this->getStoreSettings($store_id, $default_lang_id);

		// Populate missing language rows cleanly
		$fallback = reset($data['module_howdidyouhear_text']) ?: [
			'question'          => 'How did you hear about us?',
			'other_label'       => 'Other (please specify)',
			'other_placeholder' => 'Tell us where you found our store...',
			'error_required'    => 'Please tell us how you heard about us!'
		];
		foreach ($languages as $lang) {
			$lid = (int)$lang['language_id'];
			if (empty($data['module_howdidyouhear_text'][$lid])) {
				$data['module_howdidyouhear_text'][$lid] = $fallback;
			}
		}

		$data['sources'] = $this->model_extension_howdidyouhear_module_howdidyouhear->getSources($store_id);

		$stats = $this->model_extension_howdidyouhear_module_howdidyouhear->getStatistics($store_id);
		$data['stats'] = $stats;
		$data['pie_svg'] = $this->buildPieSvg($stats['slices']);
		$data['recent_other'] = $this->model_extension_howdidyouhear_module_howdidyouhear->getRecentOther($store_id, 20);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function save(): void {
		$this->load->language($this->route);
		$this->load->model($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$post = $this->request->post;
			$store_id = max(0, (int)($this->request->get['store_id'] ?? ($post['store_id'] ?? 0)));

			$this->load->model('setting/setting');

			$layout = ($post['module_howdidyouhear_layout'] ?? 'select') === 'checkbox' ? 'checkbox' : 'select';

			$texts = [];
			foreach ((array)($post['module_howdidyouhear_text'] ?? []) as $lid => $row) {
				$lid = (int)$lid;
				$texts[$lid] = [
					'question'          => trim(html_entity_decode((string)($row['question'] ?? 'How did you hear about us?'), ENT_QUOTES, 'UTF-8')),
					'other_label'       => trim(html_entity_decode((string)($row['other_label'] ?? 'Other (please specify)'), ENT_QUOTES, 'UTF-8')),
					'other_placeholder' => trim(html_entity_decode((string)($row['other_placeholder'] ?? ''), ENT_QUOTES, 'UTF-8')),
					'error_required'    => trim(html_entity_decode((string)($row['error_required'] ?? 'Please select how you heard about us.'), ENT_QUOTES, 'UTF-8'))
				];
			}

			$this->model_setting_setting->editSetting('module_howdidyouhear', [
				'module_howdidyouhear_status'            => (int)!empty($post['module_howdidyouhear_status']),
				'module_howdidyouhear_layout'            => $layout,
				'module_howdidyouhear_required'          => (int)!empty($post['module_howdidyouhear_required']),
				'module_howdidyouhear_show_register'     => (int)!empty($post['module_howdidyouhear_show_register']),
				'module_howdidyouhear_show_checkout_reg' => (int)!empty($post['module_howdidyouhear_show_checkout_reg']),
				'module_howdidyouhear_show_guest'        => (int)!empty($post['module_howdidyouhear_show_guest']),
				'module_howdidyouhear_allow_other'       => (int)!empty($post['module_howdidyouhear_allow_other']),
				'module_howdidyouhear_text'              => $texts
			], $store_id);

			$sources = is_array($post['sources'] ?? null) ? $post['sources'] : [];
			$this->model_extension_howdidyouhear_module_howdidyouhear->saveSources($store_id, $sources);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function export(): void {
		$this->load->language($this->route);

		if (!$this->user->hasPermission('access', $this->route)) {
			$this->response->redirect($this->url->link('error/permission', 'user_token=' . $this->session->data['user_token']));

			return;
		}

		$this->load->model($this->route);

		$store_id = max(0, (int)($this->request->get['store_id'] ?? 0));
		$rows = $this->model_extension_howdidyouhear_module_howdidyouhear->getExportRows($store_id);

		$out = fopen('php://temp', 'r+');
		fwrite($out, "\xEF\xBB\xBF");
		fputcsv($out, ['Response ID', 'Store ID', 'Customer ID', 'Order ID', 'Flow', 'Channel', 'Other Details', 'Date Added']);

		foreach ($rows as $row) {
			fputcsv($out, [
				$row['response_id'],
				$row['store_id'],
				$row['customer_id'],
				$row['order_id'],
				$row['customer_type'],
				$row['source_title'],
				$row['other_text'],
				$row['date_added']
			]);
		}

		rewind($out);
		$csv = (string)stream_get_contents($out);
		fclose($out);

		$this->response->addHeader('Content-Type: text/csv; charset=utf-8');
		$this->response->addHeader('Content-Disposition: attachment; filename="howdidyouhear-stats-store-' . $store_id . '-' . date('Y-m-d') . '.csv"');
		$this->response->setOutput($csv);
	}

	public function reset(): void {
		$this->load->language($this->route);
		$this->load->model($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$store_id = max(0, (int)($this->request->get['store_id'] ?? 0));
			$this->model_extension_howdidyouhear_module_howdidyouhear->resetStatistics($store_id);
			$json['success'] = $this->language->get('text_reset_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Event: admin/view/customer/customer_form/after
	 * Displays the customer's "How did you hear about us" attribution inside Customer View/Edit.
	 */
	public function customerForm(string &$route, array &$args, string &$output): void {
		$customer_id = (int)($this->request->get['customer_id'] ?? 0);

		if (!$customer_id) {
			return;
		}

		$this->load->model($this->route);
		$this->load->language($this->route, 'hdyh');

		$this->model_extension_howdidyouhear_module_howdidyouhear->ensureTables();
		$responses = $this->model_extension_howdidyouhear_module_howdidyouhear->getCustomerResponses($customer_id);

		if (!$responses) {
			$value_html = '<span class="text-muted">' . htmlspecialchars($this->language->get('hdyh_text_no_response'), ENT_QUOTES, 'UTF-8') . '</span>';
		} else {
			$items = [];
			foreach ($responses as $r) {
				$text = htmlspecialchars($r['source_title'], ENT_QUOTES, 'UTF-8');
				if ($r['other_text'] !== '') {
					$text .= ' — <em>' . htmlspecialchars($r['other_text'], ENT_QUOTES, 'UTF-8') . '</em>';
				}
				$text .= ' <small class="text-muted">(' . htmlspecialchars($r['customer_type'] . ', ' . $r['date_added'], ENT_QUOTES, 'UTF-8') . ')</small>';
				$items[] = $text;
			}
			$value_html = implode('<br/>', $items);
		}

		$block = '<div class="row mb-3"><label class="col-sm-2 col-form-label">' . htmlspecialchars($this->language->get('hdyh_entry_customer_source'), ENT_QUOTES, 'UTF-8') . '</label><div class="col-sm-10"><div class="form-control-plaintext">' . $value_html . '</div></div></div>';

		if (preg_match('/<div[^>]*id=["\']tab-general["\'][^>]*>.*?<fieldset>/is', $output, $m, PREG_OFFSET_CAPTURE)) {
			$pos = $m[0][1] + strlen($m[0][0]);
			$output = substr_replace($output, $block, $pos, 0);
		} elseif (preg_match('/<input[^>]*id=["\']input-safe["\'][^>]*>.*?<\/div>\s*<\/div>/is', $output, $m, PREG_OFFSET_CAPTURE)) {
			$pos = $m[0][1] + strlen($m[0][0]);
			$output = substr_replace($output, $block, $pos, 0);
		}
	}

	private function buildPieSvg(array $slices): string {
		$total = array_sum(array_column($slices, 'count'));
		if ($total <= 0) {
			return '<svg width="200" height="200" viewBox="0 0 200 200"><circle cx="100" cy="100" r="84" fill="#f1f5f9" stroke="#e2e8f0" stroke-width="2"/><text x="100" y="104" text-anchor="middle" fill="#64748b" font-size="13">No data yet</text></svg>';
		}

		$cx = 100;
		$cy = 100;
		$r = 86;
		$svg = '<svg width="200" height="200" viewBox="0 0 200 200" role="img" aria-label="Customer source breakdown">';

		if (count($slices) === 1) {
			$color = htmlspecialchars($slices[0]['color'], ENT_QUOTES, 'UTF-8');
			$svg .= '<circle cx="100" cy="100" r="86" fill="' . $color . '"/>';
		} else {
			$angle = -M_PI / 2;
			foreach ($slices as $slice) {
				$frac = $slice['count'] / $total;
				$delta = $frac * 2 * M_PI;
				$end = $angle + $delta;
				$x1 = $cx + $r * cos($angle);
				$y1 = $cy + $r * sin($angle);
				$x2 = $cx + $r * cos($end);
				$y2 = $cy + $r * sin($end);
				$large = $delta > M_PI ? 1 : 0;
				$color = htmlspecialchars($slice['color'], ENT_QUOTES, 'UTF-8');
				$title = htmlspecialchars($slice['label'] . ': ' . $slice['count'] . ' (' . $slice['percent'] . '%)', ENT_QUOTES, 'UTF-8');
				$svg .= '<path d="M ' . $cx . ' ' . $cy . ' L ' . round($x1, 2) . ' ' . round($y1, 2) . ' A ' . $r . ' ' . $r . ' 0 ' . $large . ' 1 ' . round($x2, 2) . ' ' . round($y2, 2) . ' Z" fill="' . $color . '" stroke="#ffffff" stroke-width="2"><title>' . $title . '</title></path>';
				$angle = $end;
			}
		}

		$svg .= '<circle cx="100" cy="100" r="42" fill="#ffffff"/>';
		$svg .= '<text x="100" y="96" text-anchor="middle" font-size="20" font-weight="700" fill="#111827">' . (int)$total . '</text>';
		$svg .= '<text x="100" y="114" text-anchor="middle" font-size="11" fill="#6b7280">responses</text>';
		$svg .= '</svg>';

		return $svg;
	}

	public function install(): void {
		$this->load->model($this->route);
		$this->model_extension_howdidyouhear_module_howdidyouhear->ensureTables();
		$this->model_extension_howdidyouhear_module_howdidyouhear->seedDefaults();

		$this->load->model('setting/event');

		$codes = [
			'howdidyouhear_reg_view',
			'howdidyouhear_reg_validate',
			'howdidyouhear_chk_view',
			'howdidyouhear_chk_validate',
			'howdidyouhear_add_customer',
			'howdidyouhear_add_order',
			'howdidyouhear_admin_customer'
		];

		foreach ($codes as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}

		$events = [
			['howdidyouhear_reg_view', 'catalog/view/account/register/after', 'extension/howdidyouhear/module/howdidyouhear.viewRegister', 'Inject survey field on account registration'],
			['howdidyouhear_reg_validate', 'catalog/controller/account/register.register/before', 'extension/howdidyouhear/module/howdidyouhear.validateRegister', 'Validate and capture survey on account registration'],
			['howdidyouhear_chk_view', 'catalog/view/checkout/register/after', 'extension/howdidyouhear/module/howdidyouhear.viewCheckout', 'Inject survey field on checkout register and guest checkout'],
			['howdidyouhear_chk_validate', 'catalog/controller/checkout/register.save/before', 'extension/howdidyouhear/module/howdidyouhear.validateCheckout', 'Validate and capture survey on checkout register/guest'],
			['howdidyouhear_add_customer', 'catalog/model/account/customer.addCustomer/after', 'extension/howdidyouhear/module/howdidyouhear.saveCustomer', 'Save survey response when customer is created'],
			['howdidyouhear_add_order', 'catalog/model/checkout/order.addOrder/after', 'extension/howdidyouhear/module/howdidyouhear.saveOrder', 'Attach survey response to order'],
			['howdidyouhear_admin_customer', 'admin/view/customer/customer_form/after', $this->route . '.customerForm', 'Display survey source in admin customer view']
		];

		foreach ($events as [$code, $trigger, $action, $desc]) {
			$this->model_setting_event->addEvent([
				'code'        => $code,
				'description' => 'HowDidYouHear: ' . $desc,
				'trigger'     => $trigger,
				'action'      => $action,
				'status'      => 1,
				'sort_order'  => 10
			]);
		}
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		foreach ([
			'howdidyouhear_reg_view',
			'howdidyouhear_reg_validate',
			'howdidyouhear_chk_view',
			'howdidyouhear_chk_validate',
			'howdidyouhear_add_customer',
			'howdidyouhear_add_order',
			'howdidyouhear_admin_customer'
		] as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}
