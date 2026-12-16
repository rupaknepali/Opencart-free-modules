<?php
namespace Opencart\Catalog\Model\Extension\Orderalerts\Module;
/**
 * Telegram & Slack Order Alerts: builds the message and posts it to Telegram and Slack.
 */
class Orderalerts extends \Opencart\System\Engine\Model {
	/**
	 * Sends one alert to every channel that is switched on. A failed send is logged, never thrown:
	 * a chat service being down must not stop a customer from checking out.
	 */
	public function send(int $order_id, string $event, array $message): void {
		if ($this->config->get('module_orderalerts_telegram_status')) {
			$result = $this->sendTelegram(
				(string)$this->config->get('module_orderalerts_telegram_api'),
				(string)$this->config->get('module_orderalerts_telegram_token'),
				(string)$this->config->get('module_orderalerts_telegram_chat_id'),
				$this->toTelegram($message)
			);

			$this->addLog($order_id, 'telegram', $event, $result);
		}

		if ($this->config->get('module_orderalerts_slack_status')) {
			$result = $this->sendSlack((string)$this->config->get('module_orderalerts_slack_webhook'), $this->toSlack($message));

			$this->addLog($order_id, 'slack', $event, $result);
		}
	}

	/**
	 * Telegram Bot API sendMessage with parse_mode HTML. Returns ['ok' => bool, 'response' => string].
	 */
	public function sendTelegram(string $api, string $token, string $chat_id, string $text): array {
		if ($token === '' || $chat_id === '') {
			return ['ok' => false, 'response' => 'Bot token or chat ID is empty'];
		}

		$api = rtrim($api !== '' ? $api : 'https://api.telegram.org', '/');

		$body = json_encode([
			'chat_id'              => $chat_id,
			'text'                 => $text,
			'parse_mode'           => 'HTML',
			'link_preview_options' => ['is_disabled' => true]
		]);

		[$status, $response, $error] = $this->post($api . '/bot' . $token . '/sendMessage', (string)$body);

		if ($error !== '') {
			return ['ok' => false, 'response' => $error];
		}

		$json = json_decode($response, true);

		if (is_array($json) && !empty($json['ok'])) {
			return ['ok' => true, 'response' => 'HTTP ' . $status . ' ok, message_id ' . (int)($json['result']['message_id'] ?? 0)];
		}

		$description = is_array($json) ? (string)($json['description'] ?? '') : mb_substr(strip_tags($response), 0, 150);

		return ['ok' => false, 'response' => 'HTTP ' . $status . ' ' . $description];
	}

	/**
	 * Slack incoming webhook. Slack answers a good request with the plain text "ok".
	 */
	public function sendSlack(string $webhook, string $text): array {
		if ($webhook === '') {
			return ['ok' => false, 'response' => 'Webhook URL is empty'];
		}

		[$status, $response, $error] = $this->post($webhook, (string)json_encode(['text' => $text]));

		if ($error !== '') {
			return ['ok' => false, 'response' => $error];
		}

		if ($status == 200 && trim($response) === 'ok') {
			return ['ok' => true, 'response' => 'HTTP 200 ok'];
		}

		return ['ok' => false, 'response' => 'HTTP ' . $status . ' ' . mb_substr(strip_tags($response), 0, 150)];
	}

	/**
	 * JSON POST with short timeouts, so a slow chat service delays checkout by seconds at most.
	 */
	private function post(string $url, string $body): array {
		if (!preg_match('#^https?://#i', $url)) {
			return [0, '', 'The URL must start with https://'];
		}

		$curl = curl_init($url);

		curl_setopt_array($curl, [
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => $body,
			CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 3,
			CURLOPT_TIMEOUT        => 5
		]);

		$response = curl_exec($curl);
		$status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
		$error = $response === false ? curl_error($curl) : '';

		curl_close($curl);

		return [$status, (string)$response, $error];
	}

	/**
	 * Telegram HTML: only <, > and & need escaping, and only a few tags are allowed.
	 */
	public function toTelegram(array $message): string {
		$e = fn(string $text): string => htmlspecialchars($text, ENT_NOQUOTES, 'UTF-8');

		$lines = ['<b>' . $e($message['title']) . '</b>'];

		foreach ($message['fields'] as $label => $value) {
			$lines[] = '<b>' . $e($label) . ':</b> ' . $e($value);
		}

		if ($message['items']) {
			$lines[] = '';

			foreach ($message['items'] as $item) {
				$lines[] = '• ' . $e($item);
			}
		}

		foreach ($message['warnings'] as $warning) {
			$lines[] = '⚠️ ' . $e($warning);
		}

		if ($message['link']) {
			$lines[] = '';
			$lines[] = '<a href="' . htmlspecialchars($message['link'], ENT_QUOTES, 'UTF-8') . '">' . $e($message['link_text']) . '</a>';
		}

		return mb_substr(implode("\n", $lines), 0, 4000);
	}

	/**
	 * Slack mrkdwn: escape &, < and >, bold with *asterisks*, links as <url|text>.
	 */
	public function toSlack(array $message): string {
		$e = fn(string $text): string => str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);

		$lines = ['*' . $e($message['title']) . '*'];

		foreach ($message['fields'] as $label => $value) {
			$lines[] = '*' . $e($label) . ':* ' . $e($value);
		}

		if ($message['items']) {
			$lines[] = '';

			foreach ($message['items'] as $item) {
				$lines[] = '• ' . $e($item);
			}
		}

		foreach ($message['warnings'] as $warning) {
			$lines[] = ':warning: ' . $e($warning);
		}

		if ($message['link']) {
			$lines[] = '';
			$lines[] = '<' . $e(str_replace('|', '%7C', $message['link'])) . '|' . $e($message['link_text']) . '>';
		}

		return implode("\n", $lines);
	}

	public function getLowStock(int $order_id, int $threshold): array {
		return $this->db->query("SELECT DISTINCT `op`.`product_id`, `op`.`name`, `p`.`quantity` FROM `" . DB_PREFIX . "order_product` `op` LEFT JOIN `" . DB_PREFIX . "product` `p` ON (`op`.`product_id` = `p`.`product_id`) WHERE `op`.`order_id` = '" . (int)$order_id . "' AND `p`.`subtract` = '1' AND `p`.`quantity` <= '" . (int)$threshold . "'")->rows;
	}

	public function getOrderStatusId(int $order_id): int {
		return (int)($this->db->query("SELECT `order_status_id` FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . (int)$order_id . "'")->row['order_status_id'] ?? 0);
	}

	public function getOrderStatusName(int $order_status_id, int $language_id): string {
		return (string)($this->db->query("SELECT `name` FROM `" . DB_PREFIX . "order_status` WHERE `order_status_id` = '" . (int)$order_status_id . "' AND `language_id` = '" . (int)$language_id . "'")->row['name'] ?? '');
	}

	public function addLog(int $order_id, string $channel, string $event, array $result): void {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "orderalerts_log` SET `order_id` = '" . (int)$order_id . "', `channel` = '" . $this->db->escape($channel) . "', `event` = '" . $this->db->escape($event) . "', `success` = '" . (int)$result['ok'] . "', `response` = '" . $this->db->escape(mb_substr((string)$result['response'], 0, 255)) . "', `date_added` = NOW()");

		// Keep the last 500 rows.
		if (mt_rand(1, 20) == 1) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "orderalerts_log` WHERE `log_id` < (SELECT `min_id` FROM (SELECT MIN(`log_id`) AS `min_id` FROM (SELECT `log_id` FROM `" . DB_PREFIX . "orderalerts_log` ORDER BY `log_id` DESC LIMIT 500) `keep`) `t`)");
		}
	}
}
