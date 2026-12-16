<?php
namespace Opencart\Admin\Model\Extension\Autocurrency\Module;
/**
 * Auto Currency by Country: finds the visitor's country and the currency to show for it.
 */
class Autocurrency extends \Opencart\System\Engine\Model {
	/**
	 * Countries and their currencies. Bulgaria uses the euro from 1 January 2026.
	 */
	private const MAP = [
		'EUR' => 'AD,AT,BE,BG,CY,DE,EE,ES,FI,FR,GR,HR,IE,IT,LT,LU,LV,MC,ME,MT,NL,PT,SI,SK,SM,VA,XK',
		'USD' => 'US,EC,SV,PA,PR,GU,VI,AS,MP,TL,FM,MH,PW,TC,VG,BQ',
		'GBP' => 'GB,IM,JE,GG',
		'CHF' => 'CH,LI',
		'AUD' => 'AU,CX,CC,NF,KI,NR,TV',
		'NZD' => 'NZ,CK,NU,PN,TK',
		'DKK' => 'DK,FO,GL',
		'CAD' => 'CA', 'JPY' => 'JP', 'CNY' => 'CN', 'HKD' => 'HK', 'INR' => 'IN', 'SEK' => 'SE', 'NOK' => 'NO',
		'PLN' => 'PL', 'CZK' => 'CZ', 'HUF' => 'HU', 'RON' => 'RO', 'RUB' => 'RU', 'TRY' => 'TR', 'BRL' => 'BR',
		'MXN' => 'MX', 'ZAR' => 'ZA', 'SGD' => 'SG', 'KRW' => 'KR', 'AED' => 'AE', 'SAR' => 'SA', 'ILS' => 'IL',
		'THB' => 'TH', 'MYR' => 'MY', 'IDR' => 'ID', 'PHP' => 'PH', 'NPR' => 'NP', 'PKR' => 'PK', 'BDT' => 'BD',
		'LKR' => 'LK', 'ARS' => 'AR', 'CLP' => 'CL', 'COP' => 'CO', 'UAH' => 'UA', 'EGP' => 'EG', 'NGN' => 'NG',
		'KES' => 'KE', 'TWD' => 'TW', 'VND' => 'VN', 'ISK' => 'IS'
	];

	/**
	 * Returns [country, source]. The header is set by Cloudflare (CF-IPCountry) or your own proxy;
	 * Accept-Language is the browser's language setting, such as en-GB.
	 */
	public function getCountry(string $header, bool $accept_language): array {
		$server = $this->request->server;

		if ($header !== '') {
			$key = 'HTTP_' . strtoupper(str_replace('-', '_', $header));

			$country = strtoupper(trim((string)($server[$key] ?? '')));

			// Cloudflare sends XX for unknown and T1 for Tor.
			if (preg_match('/^[A-Z]{2}$/', $country) && !in_array($country, ['XX', 'T1'])) {
				return [$country, 'header'];
			}
		}

		if ($accept_language) {
			foreach (explode(',', (string)($server['HTTP_ACCEPT_LANGUAGE'] ?? '')) as $part) {
				if (preg_match('/^\s*[a-z]{2,3}[-_]([a-z]{2})\b/i', $part, $match)) {
					return [strtoupper($match[1]), 'accept_language'];
				}
			}
		}

		return ['', ''];
	}

	/**
	 * Custom rules (lines like "CH=EUR" or "NO,SE,DK=EUR") win over the built-in list.
	 * Returns '' when the currency is unknown or not enabled in the store.
	 */
	public function getCurrency(string $country, string $rules, array $enabled): string {
		if ($country === '') {
			return '';
		}

		foreach (preg_split('/\r?\n/', $rules) as $line) {
			if (preg_match('/^\s*([A-Za-z, ]+)=\s*([A-Za-z]{3})\s*$/', $line, $match)) {
				$countries = array_map('trim', explode(',', strtoupper($match[1])));

				if (in_array($country, $countries)) {
					$code = strtoupper($match[2]);

					return in_array($code, $enabled) ? $code : '';
				}
			}
		}

		foreach (self::MAP as $code => $countries) {
			if (in_array($country, explode(',', $countries))) {
				return in_array($code, $enabled) ? $code : '';
			}
		}

		return '';
	}

	/**
	 * The built-in list, for the settings page.
	 */
	public function getMap(): array {
		return self::MAP;
	}

	public function isBot(): bool {
		return (bool)preg_match('/bot|crawl|spider|slurp|facebookexternalhit|preview|lighthouse/i', (string)($this->request->server['HTTP_USER_AGENT'] ?? ''));
	}
}
