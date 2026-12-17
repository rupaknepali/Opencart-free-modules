<?php
/**
 * GiftCards Catalog Controller for OpenCart 3.0.x.
 */
class ControllerExtensionTotalGiftcards extends Controller {
	public function widget(&$route, &$data, &$output): void {
		if (!(int)$this->config->get('total_giftcards_status')) return;
		$code = (string)($this->session->data['giftcards_code'] ?? '');
		$applied = $this->session->data['giftcards_applied'] ?? null;
		$note = '';
		if ($code !== '') {
			$row = $this->db->query("SELECT `balance` FROM `" . DB_PREFIX . "giftcards_card` WHERE `code` = '" . $this->db->escape($code) . "' AND `status` = '1' LIMIT 1")->row;
			if ($row) $note = 'Applied ' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . ' (Remaining: $' . number_format(max(0, (float)$row['balance'] - (float)($applied['amount'] ?? 0)), 2) . ')';
		}

		$applyUrl = html_entity_decode($this->url->link('extension/total/giftcards/apply', '', true), ENT_QUOTES, 'UTF-8');
		$clearUrl = html_entity_decode($this->url->link('extension/total/giftcards/clear', '', true), ENT_QUOTES, 'UTF-8');

		$box = '<div id="giftcards-box" class="panel panel-success" style="margin-top:15px;">'
			. '<div class="panel-heading"><h4 class="panel-title"><i class="fa fa-gift"></i> Redeem Digital Gift Card</h4></div>'
			. '<div class="panel-body"><div class="input-group">'
			. '<input type="text" id="gc-code-input" class="form-control" placeholder="e.g. GC-HOLIDAY-50" value="' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '"/>'
			. '<span class="input-group-btn"><button type="button" id="gc-apply-btn" class="btn btn-success">Apply Gift Card</button>'
			. ($code !== '' ? '<button type="button" id="gc-clear-btn" class="btn btn-default">Remove</button>' : '')
			. '</span></div><div id="gc-feedback" style="margin-top:6px;">' . ($note ? '<span class="text-success"><i class="fa fa-check-circle"></i> ' . $note . '</span>' : '') . '</div></div></div>';

		$box .= '<script type="text/javascript">(function(){'
			. 'if(!window._gcBound){ window._gcBound=true; document.addEventListener("click", function(e){'
			. 'if(e.target.closest("#gc-apply-btn")){ e.preventDefault(); var c=(document.getElementById("gc-code-input")||{}).value||""; fetch(' . json_encode($applyUrl) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:"code="+encodeURIComponent(c)}).then(function(r){return r.json();}).then(function(j){ var fb=document.getElementById("gc-feedback"); if(j.error){ if(fb) fb.innerHTML="<span class=\"text-danger\">"+j.error+"</span>"; } else if(j.success){ if(fb) fb.innerHTML="<span class=\"text-success\">"+j.success+"</span>"; setTimeout(function(){ location.reload(); }, 350); } }); }'
			. 'if(e.target.closest("#gc-clear-btn")){ e.preventDefault(); fetch(' . json_encode($clearUrl) . ',{method:"POST"}).then(function(){ location.reload(); }); }'
			. '}); }'
			. '})();</script>';

		if (($pos = stripos($output, '<div class="buttons')) !== false) $output = substr_replace($output, $box, $pos, 0);
		else $output .= $box;
	}

	public function apply(): void {
		$json = array();
		$code = strtoupper(preg_replace('/[^A-Z0-9-]/i', '', (string)($this->request->post['code'] ?? '')));
		if ($code === '') $json['error'] = 'Enter a gift card code.';
		else {
			$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "giftcards_card` WHERE `code` = '" . $this->db->escape($code) . "' AND `status` = '1' LIMIT 1")->row;
			if (!$row) $json['error'] = 'Gift card code not found or inactive.';
			elseif (!empty($row['date_expires']) && $row['date_expires'] < date('Y-m-d')) $json['error'] = 'This gift card has expired.';
			elseif ((float)$row['balance'] <= 0) $json['error'] = 'This gift card has $0.00 remaining balance.';
			else {
				$this->session->data['giftcards_code'] = $row['code'];
				$json['success'] = 'Gift card ' . $row['code'] . ' verified ($' . number_format((float)$row['balance'], 2) . ' available).';
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function clear(): void {
		unset($this->session->data['giftcards_code'], $this->session->data['giftcards_applied']);
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(array('success' => true)));
	}

	public function onOrderHistory(&$route, &$args): void {
		$orderId = (int)($args[0] ?? 0);
		$orderStatusId = (int)($args[1] ?? 0);
		if ($orderId <= 0 || $orderStatusId <= 0) return;
		$applied = $this->session->data['giftcards_applied'] ?? null;
		if (is_array($applied) && !empty($applied['card_id']) && !empty($applied['amount'])) {
			$cardId = (int)$applied['card_id'];
			$amt = (float)$applied['amount'];
			$dup = $this->db->query("SELECT `history_id` FROM `" . DB_PREFIX . "giftcards_history` WHERE `card_id` = '" . $cardId . "' AND `order_id` = '" . $orderId . "' AND `amount` < 0 LIMIT 1")->row;
			if (!$dup && $amt > 0) {
				$this->db->query("UPDATE `" . DB_PREFIX . "giftcards_card` SET `balance` = GREATEST(0, `balance` - " . $amt . ") WHERE `card_id` = '" . $cardId . "'");
				$this->db->query("INSERT INTO `" . DB_PREFIX . "giftcards_history` SET `card_id` = '" . $cardId . "', `order_id` = '" . $orderId . "', `amount` = '" . (-$amt) . "', `note` = 'Redeemed on Order #" . $orderId . "', `date_added` = NOW()");
			}
			unset($this->session->data['giftcards_code'], $this->session->data['giftcards_applied']);
		}
	}

	public function accountCard(&$route, &$data, &$output): void {
		if (!(int)$this->config->get('total_giftcards_status') || !$this->customer->isLogged()) return;
		$email = trim((string)$this->customer->getEmail());
		if ($email === '') return;
		$cards = $this->db->query("SELECT * FROM `" . DB_PREFIX . "giftcards_card` WHERE LOWER(`recipient_email`) = LOWER('" . $this->db->escape($email) . "') AND `status` = '1' ORDER BY `card_id` DESC LIMIT 10")->rows;
		if (!$cards) return;
		$panel = '<div class="panel panel-success"><div class="panel-heading"><h3 class="panel-title"><i class="fa fa-gift"></i> Your Digital Gift Cards</h3></div><table class="table table-bordered"><thead><tr><th>Code</th><th>Balance</th><th>Expires</th></tr></thead><tbody>';
		foreach ($cards as $c) $panel .= '<tr><td><code>' . htmlspecialchars((string)$c['code'], ENT_QUOTES, 'UTF-8') . '</code></td><td><strong>$' . number_format((float)$c['balance'], 2) . '</strong></td><td>' . htmlspecialchars((string)$c['date_expires'], ENT_QUOTES, 'UTF-8') . '</td></tr>';
		$panel .= '</tbody></table></div>';
		$output .= $panel;
	}
}
