<?php
namespace Opencart\Catalog\Controller\Extension\Autocurrency\Module;
/**
 * Auto Currency by Country: on a visitor's first page view, switches to the currency of their country.
 *
 * It runs as a startup action, after OpenCart has chosen the default currency. A visitor who already has a
 * currency cookie, because they picked one or have been here before, is never switched.
 */
class Autocurrency extends \Opencart\System\Engine\Controller {
	public function startup(): void {
		if (!$this->config->get('module_autocurrency_status') || isset($this->request->cookie['currency'])) {
			return;
		}

		if (str_starts_with((string)($this->request->get['route'] ?? ''), 'api/')) {
			return;
		}

		$this->load->model('extension/autocurrency/module/autocurrency');

		$model = $this->model_extension_autocurrency_module_autocurrency;

		// Search engines crawl mostly from the US: give them the store's default currency on every visit.
		if ($this->config->get('module_autocurrency_skip_bots') && $model->isBot()) {
			return;
		}

		[$country] = $model->getCountry((string)$this->config->get('module_autocurrency_header'), (bool)$this->config->get('module_autocurrency_accept_language'));

		$this->load->model('localisation/currency');

		$enabled = array_keys($this->model_localisation_currency->getCurrencies());

		$code = $model->getCurrency($country, (string)$this->config->get('module_autocurrency_rules'), $enabled);

		if ($code === '') {
			$fallback = (string)$this->config->get('module_autocurrency_fallback');

			$code = in_array($fallback, $enabled) ? $fallback : '';
		}

		if ($code === '' || $code == ($this->session->data['currency'] ?? '')) {
			return;
		}

		$this->session->data['currency'] = $code;

		// Same cookie as OpenCart's own currency switcher, so the choice sticks for 30 days.
		setcookie('currency', $code, [
			'expires'  => time() + 60 * 60 * 24 * 30,
			'path'     => $this->config->get('session_path'),
			'secure'   => $this->request->server['HTTPS'],
			'httponly' => true,
			'samesite' => 'Lax'
		]);
	}
}
