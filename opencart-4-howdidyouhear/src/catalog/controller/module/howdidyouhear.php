<?php
namespace Opencart\Catalog\Controller\Extension\Howdidyouhear\Module;
/**
 * HowDidYouHearAboutUs: storefront survey field, validation, and attribution capture.
 */
class Howdidyouhear extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/howdidyouhear/module/howdidyouhear';
	private static string $validation_error = '';

	private function model(): object {
		$this->load->model($this->route);

		return $this->model_extension_howdidyouhear_module_howdidyouhear;
	}

	private function settings(): array {
		$store_id = (int)$this->config->get('config_store_id');
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_howdidyouhear', $store_id);
		if (!$saved && $store_id > 0) {
			$saved = $this->model_setting_setting->getSetting('module_howdidyouhear', 0);
		}

		$defaults = [
			'module_howdidyouhear_status'            => 0,
			'module_howdidyouhear_layout'            => 'select',
			'module_howdidyouhear_required'          => 0,
			'module_howdidyouhear_show_register'     => 1,
			'module_howdidyouhear_show_checkout_reg' => 1,
			'module_howdidyouhear_show_guest'        => 1,
			'module_howdidyouhear_allow_other'       => 1,
			'module_howdidyouhear_text'              => []
		];

		$out = [];
		foreach ($defaults as $k => $v) {
			$out[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}

		return $out;
	}

	private function textForLang(array $settings): array {
		$lid = (int)$this->config->get('config_language_id');
		$texts = (array)$settings['module_howdidyouhear_text'];
		$row = $texts[$lid] ?? (reset($texts) ?: []);

		return [
			'question'          => !empty($row['question']) ? (string)$row['question'] : 'How did you hear about us?',
			'other_label'       => !empty($row['other_label']) ? (string)$row['other_label'] : 'Other (please specify)',
			'other_placeholder' => (string)($row['other_placeholder'] ?? 'Tell us where you found our store...'),
			'error_required'    => !empty($row['error_required']) ? (string)$row['error_required'] : 'Please tell us how you heard about us!'
		];
	}

	private function renderField(string $context, array $settings): string {
		$store_id = (int)$this->config->get('config_store_id');
		$lid = (int)$this->config->get('config_language_id');
		$sources = $this->model()->getActiveSources($store_id, $lid);
		$allow_other = (bool)$settings['module_howdidyouhear_allow_other'];

		if (!$sources && !$allow_other) {
			return '';
		}

		$this->load->language($this->route);
		$text = $this->textForLang($settings);

		$data = [
			'context'             => $context,
			'layout'              => $settings['module_howdidyouhear_layout'] === 'checkbox' ? 'checkbox' : 'select',
			'required'            => (bool)$settings['module_howdidyouhear_required'],
			'allow_other'         => $allow_other,
			'sources'             => $sources,
			'question'            => $text['question'],
			'other_label'         => $text['other_label'],
			'other_placeholder'   => $text['other_placeholder'],
			'text_select'         => $this->language->get('text_select'),
			'show_checkout_reg'   => (int)$settings['module_howdidyouhear_show_checkout_reg'],
			'show_guest'          => (int)$settings['module_howdidyouhear_show_guest']
		];

		return $this->load->view('extension/howdidyouhear/module/howdidyouhear_field', $data);
	}

	/**
	 * Event: catalog/view/account/register/after
	 */
	public function viewRegister(string &$route, array &$args, string &$output): void {
		$settings = $this->settings();
		if (empty($settings['module_howdidyouhear_status']) || empty($settings['module_howdidyouhear_show_register'])) {
			return;
		}

		$html = $this->renderField('register', $settings);
		if ($html === '') {
			return;
		}

		if (preg_match('/(<form[^>]*id=["\']form-register["\'][^>]*>.*?)(<div[^>]*class=["\'][^"\']*text-end[^"\']*["\'][^>]*>)/is', $output, $m, PREG_OFFSET_CAPTURE)) {
			$output = substr_replace($output, $html, $m[2][1], 0);
		} elseif (preg_match('/(<form[^>]*id=["\']form-register["\'][^>]*>.*?)(<\/form>)/is', $output, $m, PREG_OFFSET_CAPTURE)) {
			$output = substr_replace($output, $html, $m[2][1], 0);
		}
	}

	/**
	 * Event: catalog/view/checkout/register/after
	 */
	public function viewCheckout(string &$route, array &$args, string &$output): void {
		$settings = $this->settings();
		if (empty($settings['module_howdidyouhear_status'])) {
			return;
		}
		if (empty($settings['module_howdidyouhear_show_checkout_reg']) && empty($settings['module_howdidyouhear_show_guest'])) {
			return;
		}

		$html = $this->renderField('checkout', $settings);
		if ($html === '') {
			return;
		}

		if (preg_match('/<div[^>]*id=["\']register-agree["\'][^>]*>/i', $output, $m, PREG_OFFSET_CAPTURE)) {
			$output = substr_replace($output, $html, $m[0][1], 0);
		} elseif (preg_match('/<button[^>]*id=["\']button-register["\'][^>]*>/i', $output, $m, PREG_OFFSET_CAPTURE)) {
			$output = substr_replace($output, $html, $m[0][1], 0);
		}
	}

	private function extractSubmission(array $settings): array {
		$raw = $this->request->post['howdidyouhear_source'] ?? '';
		$selected = [];

		if (is_array($raw)) {
			foreach ($raw as $v) {
				$v = trim((string)$v);
				if ($v !== '') {
					$selected[] = $v;
				}
			}
		} else {
			$v = trim((string)$raw);
			if ($v !== '') {
				$selected[] = $v;
			}
		}

		$other_text = trim(html_entity_decode((string)($this->request->post['howdidyouhear_other'] ?? ''), ENT_QUOTES, 'UTF-8'));
		$has_other = in_array('other', $selected, true);

		return [
			'selected'   => $selected,
			'has_other'  => $has_other,
			'other_text' => $other_text
		];
	}

	/**
	 * Event: catalog/controller/account/register.register/before
	 */
	public function validateRegister(string &$route, array &$args): void {
		$settings = $this->settings();
		if (empty($settings['module_howdidyouhear_status']) || empty($settings['module_howdidyouhear_show_register'])) {
			return;
		}

		$sub = $this->extractSubmission($settings);

		if (!empty($settings['module_howdidyouhear_required'])) {
			if (!$sub['selected'] || ($sub['has_other'] && $sub['other_text'] === '')) {
				$text = $this->textForLang($settings);
				self::$validation_error = $text['error_required'];
				$route = $this->route . '.errorJson';

				return;
			}
		}

		$this->session->data['howdidyouhear_pending'] = [
			'selected'      => $sub['selected'],
			'other_text'    => $sub['other_text'],
			'customer_type' => 'register'
		];
	}

	/**
	 * Event: catalog/controller/checkout/register.save/before
	 */
	public function validateCheckout(string &$route, array &$args): void {
		$settings = $this->settings();
		if (empty($settings['module_howdidyouhear_status'])) {
			return;
		}

		$is_guest = empty($this->request->post['account']);
		if ($is_guest && empty($settings['module_howdidyouhear_show_guest'])) {
			unset($this->session->data['howdidyouhear_checkout']);

			return;
		}
		if (!$is_guest && empty($settings['module_howdidyouhear_show_checkout_reg'])) {
			unset($this->session->data['howdidyouhear_checkout']);

			return;
		}

		$sub = $this->extractSubmission($settings);

		if (!empty($settings['module_howdidyouhear_required'])) {
			if (!$sub['selected'] || ($sub['has_other'] && $sub['other_text'] === '')) {
				$text = $this->textForLang($settings);
				self::$validation_error = $text['error_required'];
				$route = $this->route . '.errorJson';

				return;
			}
		}

		$this->session->data['howdidyouhear_checkout'] = [
			'selected'      => $sub['selected'],
			'other_text'    => $sub['other_text'],
			'customer_type' => $is_guest ? 'guest' : 'checkout_register',
			'recorded_ids'  => []
		];
	}

	public function errorJson(): void {
		$json = [
			'error' => [
				'howdidyouhear' => self::$validation_error ?: 'Please tell us how you heard about us!',
				'warning'       => self::$validation_error ?: 'Please tell us how you heard about us!'
			]
		];

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Event: catalog/model/account/customer.addCustomer/after
	 */
	public function saveCustomer(string &$route, array &$args, mixed &$output): void {
		$customer_id = (int)$output;
		if (!$customer_id) {
			return;
		}

		$payload = null;
		$is_checkout = false;

		if (!empty($this->session->data['howdidyouhear_pending'])) {
			$payload = $this->session->data['howdidyouhear_pending'];
			unset($this->session->data['howdidyouhear_pending']);
		} elseif (!empty($this->session->data['howdidyouhear_checkout'])) {
			$payload = $this->session->data['howdidyouhear_checkout'];
			$is_checkout = true;
		}

		if (!$payload || empty($payload['selected'])) {
			return;
		}

		$settings = $this->settings();
		$text = $this->textForLang($settings);
		$ids = $this->model()->recordResponses(
			(int)$this->config->get('config_store_id'),
			(int)$this->config->get('config_language_id'),
			$customer_id,
			0,
			(array)$payload['selected'],
			(string)$payload['other_text'],
			(string)$payload['customer_type'],
			$text['other_label']
		);

		if ($is_checkout) {
			$this->session->data['howdidyouhear_checkout']['recorded_ids'] = $ids;
		}
	}

	/**
	 * Event: catalog/model/checkout/order.addOrder/after
	 */
	public function saveOrder(string &$route, array &$args, mixed &$output): void {
		$order_id = (int)$output;
		if (!$order_id || empty($this->session->data['howdidyouhear_checkout'])) {
			return;
		}

		$payload = $this->session->data['howdidyouhear_checkout'];
		unset($this->session->data['howdidyouhear_checkout']);

		if (!empty($payload['recorded_ids'])) {
			$this->model()->attachOrderToResponses((array)$payload['recorded_ids'], $order_id);

			return;
		}

		if (empty($payload['selected'])) {
			return;
		}

		$settings = $this->settings();
		$text = $this->textForLang($settings);
		$this->model()->recordResponses(
			(int)$this->config->get('config_store_id'),
			(int)$this->config->get('config_language_id'),
			(int)$this->customer->getId(),
			$order_id,
			(array)$payload['selected'],
			(string)$payload['other_text'],
			(string)$payload['customer_type'],
			$text['other_label']
		);
	}
}
