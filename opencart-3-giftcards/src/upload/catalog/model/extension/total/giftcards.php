<?php
/**
 * GiftCards Order Total Model for OpenCart 3.0.x.
 */
class ModelExtensionTotalGiftcards extends Model {
	public function getTotal($total): void {
		if (!(int)$this->config->get('total_giftcards_status')) return;
		$code = strtoupper(trim((string)($this->session->data['giftcards_code'] ?? '')));
		if ($code === '' || $total['total'] <= 0) return;

		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "giftcards_card` WHERE `code` = '" . $this->db->escape($code) . "' AND `status` = '1' AND `balance` > '0' AND (`date_expires` IS NULL OR `date_expires` >= CURDATE()) LIMIT 1")->row;
		if (!$row) {
			unset($this->session->data['giftcards_code'], $this->session->data['giftcards_applied']);
			return;
		}
		$deduct = round(min($total['total'], (float)$row['balance']), 4);
		if ($deduct <= 0) return;

		$total['totals'][] = array('code' => 'giftcards', 'title' => 'Gift Card (' . $row['code'] . ')', 'value' => -$deduct, 'sort_order' => (int)$this->config->get('total_giftcards_sort_order'));
		$total['total'] = max(0.0, $total['total'] - $deduct);
		$this->session->data['giftcards_applied'] = array('card_id' => (int)$row['card_id'], 'code' => (string)$row['code'], 'amount' => $deduct);
	}
}
