<?php
namespace Opencart\System\Library\Extension\Primemember;
/**
 * Sends a short text to WhatsApp or Viber.
 *
 * Providers:
 * - meta    WhatsApp Cloud API (WhatsApp only). Outside the 24-hour customer service window WhatsApp
 *           only delivers approved templates, so set a template name with one body variable {{1}}.
 * - twilio  Twilio Programmable Messaging (WhatsApp only)
 * - vonage  Vonage Messages API (WhatsApp and Viber Business Messages)
 * - webhook POSTs JSON to your own URL, for any other gateway (Infobip, MessageBird, n8n, Make, Zapier ...)
 */
class Messenger {
	private Membership $membership;

	public function __construct(Membership $membership) {
		$this->membership = $membership;
	}

	/**
	 * Returns ['ok' => bool, 'info' => string].
	 */
	public function send(string $channel, string $phone, string $text): array {
		$request = $this->request($channel, $phone, $text);

		if (isset($request['error'])) {
			return ['ok' => false, 'info' => $request['error']];
		}

		$curl = curl_init($request['url']);

		curl_setopt_array($curl, [
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => $request['body'],
			CURLOPT_HTTPHEADER     => $request['headers'],
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 5,
			CURLOPT_TIMEOUT        => 10
		]);

		if (!empty($request['auth'])) {
			curl_setopt($curl, CURLOPT_USERPWD, $request['auth']);
		}

		$response = (string)curl_exec($curl);
		$error = curl_error($curl);
		$status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);

		curl_close($curl);

		if ($error) {
			return ['ok' => false, 'info' => $error];
		}

		return ['ok' => $status >= 200 && $status < 300, 'info' => 'HTTP ' . $status . ' ' . oc_substr(trim($response), 0, 300)];
	}

	/**
	 * Builds the HTTP request for the provider: ['url', 'headers', 'body', 'auth'] or ['error'].
	 */
	public function request(string $channel, string $phone, string $text): array {
		$number = $this->normalize($phone);

		if (strlen($number) < 7) {
			return ['error' => 'No valid phone number'];
		}

		$provider = (string)$this->membership->get($channel == 'viber' ? 'viber_provider' : 'whatsapp_provider');
		$setting = fn(string $key): string => trim($this->membership->text($key));

		if ($channel == 'viber' && in_array($provider, ['meta', 'twilio'])) {
			$provider = 'vonage';
		}

		switch ($provider) {
			case 'meta':
				if ($setting('meta_phone_id') === '' || $setting('meta_token') === '') {
					return ['error' => 'WhatsApp Cloud API phone number ID and token are missing'];
				}

				if ($setting('meta_template') !== '') {
					// Template variables can't contain new lines, tabs or more than 4 spaces in a row.
					$flat = trim(preg_replace('/\s*\R+\s*/', ' · ', preg_replace('/[ \t]{4,}/', ' ', $text)));

					$payload = [
						'messaging_product' => 'whatsapp',
						'to'                => $number,
						'type'              => 'template',
						'template'          => [
							'name'       => $setting('meta_template'),
							'language'   => ['code' => $setting('meta_language') ?: 'en_US'],
							'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => oc_substr($flat, 0, 1000)]]]]
						]
					];
				} else {
					$payload = ['messaging_product' => 'whatsapp', 'to' => $number, 'type' => 'text', 'text' => ['preview_url' => true, 'body' => oc_substr($text, 0, 4096)]];
				}

				return [
					'url'     => 'https://graph.facebook.com/v21.0/' . rawurlencode($setting('meta_phone_id')) . '/messages',
					'headers' => ['Content-Type: application/json', 'Authorization: Bearer ' . $setting('meta_token')],
					'body'    => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
				];

			case 'twilio':
				if ($setting('twilio_sid') === '' || $setting('twilio_token') === '' || $setting('twilio_from') === '') {
					return ['error' => 'Twilio Account SID, Auth Token or sender number is missing'];
				}

				return [
					'url'     => 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($setting('twilio_sid')) . '/Messages.json',
					'headers' => ['Content-Type: application/x-www-form-urlencoded'],
					'auth'    => $setting('twilio_sid') . ':' . $setting('twilio_token'),
					'body'    => http_build_query([
						'From' => 'whatsapp:+' . $this->normalize($setting('twilio_from')),
						'To'   => 'whatsapp:+' . $number,
						'Body' => oc_substr($text, 0, 1600)
					])
				];

			case 'vonage':
				$from = $setting($channel == 'viber' ? 'vonage_viber_from' : 'vonage_whatsapp_from');

				if ($setting('vonage_key') === '' || $setting('vonage_secret') === '' || $from === '') {
					return ['error' => 'Vonage API key, secret or ' . $channel . ' sender is missing'];
				}

				return [
					'url'     => 'https://api.nexmo.com/v1/messages',
					'headers' => ['Content-Type: application/json', 'Accept: application/json'],
					'auth'    => $setting('vonage_key') . ':' . $setting('vonage_secret'),
					'body'    => json_encode([
						'message_type' => 'text',
						'channel'      => $channel == 'viber' ? 'viber_service' : 'whatsapp',
						'to'           => $number,
						'from'         => $channel == 'viber' ? $from : $this->normalize($from),
						'text'         => oc_substr($text, 0, 1000)
					], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
				];

			case 'webhook':
				if (!preg_match('~^https?://~i', $setting('webhook_url'))) {
					return ['error' => 'Webhook URL is missing'];
				}

				$body = json_encode([
					'channel' => $channel,
					'phone'   => '+' . $number,
					'message' => $text,
					'store'   => $this->membership->storeName(),
					'sent_at' => date('c')
				], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

				$headers = ['Content-Type: application/json'];

				// Lets the receiver check the request came from this store.
				if ($setting('webhook_secret') !== '') {
					$headers[] = 'X-Prime-Signature: sha256=' . hash_hmac('sha256', $body, $setting('webhook_secret'));
				}

				return ['url' => $setting('webhook_url'), 'headers' => $headers, 'body' => $body];
		}

		return ['error' => 'No provider set for ' . $channel];
	}

	/**
	 * Phone number in international format, digits only (no +): "+1 (555) 010-2030" -> "15550102030".
	 * A national number starting with 0 gets the default country code: "0612 345 678" + 381 -> "381612345678".
	 */
	public function normalize(string $phone): string {
		$phone = trim(html_entity_decode($phone, ENT_QUOTES, 'UTF-8'));
		$digits = preg_replace('/\D/', '', $phone);
		$country = preg_replace('/\D/', '', (string)$this->membership->get('country_code'));

		if (str_starts_with($phone, '+')) {
			return $digits;
		}

		if (str_starts_with($digits, '00')) {
			return substr($digits, 2);
		}

		if ($country !== '' && str_starts_with($digits, '0')) {
			return $country . ltrim($digits, '0');
		}

		return $digits;
	}
}
