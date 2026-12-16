<?php
/**
 * Auto Currency by Country for OpenCart 3: on a visitor's first page view, switches to the currency of their
 * country.
 *
 * OpenCart 3 has no startup actions for extensions, so this runs on the first controller event of each request
 * (a wildcard controller "before" event), after startup/startup has chosen the default currency. A visitor who already
 * has a currency cookie, because they picked one or have been here before, is never switched.
 */
class ControllerExtensionModuleAutocurrency extends Controller {
	private static $done = false;

	public function startup(&$route, &$args) {
		if (self::$done) {
			return;
		}

		self::$done = true;

		if (!$this->config->get('module_autocurrency_status') || isset($this->request->cookie['currency'])) {
			return;
		}

		if (isset($this->request->get['route']) && strpos((string)$this->request->get['route'], 'api/') === 0) {
			return;
		}

		$this->load->model('extension/module/autocurrency');

		$model = $this->model_extension_module_autocurrency;

		// Search engines crawl mostly from the US: give them the store's default currency on every visit.
		if ($this->config->get('module_autocurrency_skip_bots') && $model->isBot()) {
			return;
		}

		list($country) = $model->getCountry((string)$this->config->get('module_autocurrency_header'), (bool)$this->config->get('module_autocurrency_accept_language'));

		$this->load->model('localisation/currency');

		$enabled = array_keys($this->model_localisation_currency->getCurrencies());

		$code = $model->getCurrency($country, (string)$this->config->get('module_autocurrency_rules'), $enabled);

		if ($code === '') {
			$fallback = (string)$this->config->get('module_autocurrency_fallback');

			$code = in_array($fallback, $enabled) ? $fallback : '';
		}

		if ($code === '' || (isset($this->session->data['currency']) && $code == $this->session->data['currency'])) {
			return;
		}

		$this->session->data['currency'] = $code;

		// Same cookie as OpenCart's own currency switcher.
		setcookie('currency', $code, time() + 60 * 60 * 24 * 30, '/');
	}
}
