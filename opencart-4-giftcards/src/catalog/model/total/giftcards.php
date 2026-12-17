<?php
namespace Opencart\Catalog\Model\Extension\Giftcards\Total;
/**
 * GiftCards Order Total Model (OC4): applies partial or full gift card balance cleanly.
 */
class Giftcards extends \Opencart\System\Engine\Model {
	public function getTotal(array &$totals, array &$taxes, float &$total): void {
		if (!(int)$this->config->get('total_giftcards_status')) {
			return;
		}
		$code = strtoupper(trim((string)($this->session->data['giftcards_code'] ?? '')));
		if ($code === '' || $total <= 0) {
			return;
		}

		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "giftcards_card`
			WHERE `code` = '" . $this->db->escape($code) . "' AND `status` = '1' AND `balance` > '0'
			AND (`date_expires` IS NULL OR `date_expires` >= CURDATE()) LIMIT 1")->row;
		if (!$row) {
			unset($this->session->data['giftcards_code'], $this->session->data['giftcards_applied']);
			return;
		}

		$deduct = round(min($total, (float)$row['balance']), 4);
		if ($deduct <= 0) {
			return;
		}

		$totals[] = [
			'extension'  => 'giftcards',
			'code'       => 'giftcards',
			'title'      => 'Gift Card (' . $row['code'] . ')',
			'value'      => -$deduct,
			'sort_order' => (int)$this->config->get('total_giftcards_sort_order')
		];
		$total = max(0.0, $total - $deduct);
		$this->session->data['giftcards_applied'] = [
			'card_id' => (int)$row['card_id'],
			'code'    => (string)$row['code'],
			'amount'  => $deduct
		];
	}
}
