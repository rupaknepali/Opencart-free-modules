<?php
namespace Opencart\Catalog\Controller\Extension\Giftcards\Total;
/**
 * GiftCards Catalog Controller: apply/remove endpoints, widget rendering, balance deduction & issuance.
 */
class Giftcards extends \Opencart\System\Engine\Controller {
	public function widget(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('total_giftcards_status')) {
			return;
		}
		$code = (string)($this->session->data['giftcards_code'] ?? '');
		$applied = $this->session->data['giftcards_applied'] ?? null;
		$note = '';
		if ($code !== '') {
			$row = $this->db->query("SELECT `balance` FROM `" . DB_PREFIX . "giftcards_card` WHERE `code` = '" . $this->db->escape($code) . "' AND `status` = '1' LIMIT 1")->row;
			if ($row) {
				$note = 'Applied ' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . ' (Remaining balance: $' . number_format(max(0, (float)$row['balance'] - (float)($applied['amount'] ?? 0)), 2) . ')';
			}
		}

		$lang = 'language=' . $this->config->get('config_language');
		$applyUrl = str_replace('&amp;', '&', $this->url->link('extension/giftcards/total/giftcards.apply', $lang, true));
		$removeUrl = str_replace('&amp;', '&', $this->url->link('extension/giftcards/total/giftcards.clear', $lang, true));
		$cartListUrl = str_replace('&amp;', '&', $this->url->link('checkout/cart.list', $lang, true));

		$box = '<div id="giftcards-box" class="card my-3 border-success">'
			. '<div class="card-header bg-success text-white"><i class="fa-solid fa-gift me-2"></i>Redeem Digital Gift Card</div>'
			. '<div class="card-body"><div class="input-group">'
			. '<input type="text" id="gc-code-input" class="form-control" placeholder="Enter gift card code (e.g. GC-HOLIDAY-50)" value="' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '"/>'
			. '<button type="button" id="gc-apply-btn" class="btn btn-success">Apply Gift Card</button>'
			. ($code !== '' ? '<button type="button" id="gc-clear-btn" class="btn btn-outline-secondary">Remove</button>' : '')
			. '</div><div id="gc-feedback" class="mt-2">' . ($note ? '<div class="text-success small"><i class="fa-solid fa-circle-check me-1"></i>' . $note . '</div>' : '') . '</div></div></div>';

		$script = '<script type="text/javascript">(function(){'
			. 'function reloadCart(){ if(document.getElementById("shopping-cart") && window.jQuery){ jQuery("#shopping-cart").load(' . json_encode($cartListUrl) . '); } else { location.reload(); } }'
			. 'if(!window._gcBound){ window._gcBound=true; document.addEventListener("click", function(e){'
			. 'if(e.target.closest("#gc-apply-btn")){ e.preventDefault(); var c=(document.getElementById("gc-code-input")||{}).value||""; fetch(' . json_encode($applyUrl) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:"code="+encodeURIComponent(c)}).then(function(r){return r.json();}).then(function(j){ var fb=document.getElementById("gc-feedback"); if(j.error){ if(fb) fb.innerHTML="<div class=\"text-danger small\">"+j.error+"</div>"; } else if(j.success){ if(fb) fb.innerHTML="<div class=\"text-success small\">"+j.success+"</div>"; setTimeout(reloadCart, 300); } }); }'
			. 'if(e.target.closest("#gc-clear-btn")){ e.preventDefault(); fetch(' . json_encode($removeUrl) . ',{method:"POST"}).then(function(){ reloadCart(); }); }'
			. '}); }'
			. '})();</script>';

		if (str_contains($output, '<div id="checkout-confirm"')) {
			$output = str_replace('<div id="checkout-confirm"', $box . $script . '<div id="checkout-confirm"', $output);
		} else {
			$output .= $box . $script;
		}
	}

	public function apply(): void {
		$json = [];
		$code = strtoupper(preg_replace('/[^A-Z0-9-]/i', '', (string)($this->request->post['code'] ?? '')));
		if ($code === '') {
			$json['error'] = 'Enter a gift card code.';
		} else {
			$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "giftcards_card` WHERE `code` = '" . $this->db->escape($code) . "' AND `status` = '1' LIMIT 1")->row;
			if (!$row) {
				$json['error'] = 'Gift card code not found or inactive.';
			} elseif (!empty($row['date_expires']) && $row['date_expires'] < date('Y-m-d')) {
				$json['error'] = 'This gift card has expired.';
			} elseif ((float)$row['balance'] <= 0) {
				$json['error'] = 'This gift card has $0.00 remaining balance.';
			} else {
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
		$this->response->setOutput(json_encode(['success' => true]));
	}

	public function onOrderHistory(string &$route, array &$args): void {
		$orderId = (int)($args[0] ?? 0);
		$orderStatusId = (int)($args[1] ?? 0);
		if ($orderId <= 0 || $orderStatusId <= 0) {
			return;
		}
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

	public function accountCard(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('total_giftcards_status') || !$this->customer->isLogged()) {
			return;
		}
		$email = trim((string)$this->customer->getEmail());
		if ($email === '') {
			return;
		}
		$cards = $this->db->query("SELECT * FROM `" . DB_PREFIX . "giftcards_card` WHERE LOWER(`recipient_email`) = LOWER('" . $this->db->escape($email) . "') AND `status` = '1' ORDER BY `card_id` DESC LIMIT 10")->rows;
		if (!$cards) {
			return;
		}
		$panel = '<div class="card border-success my-3"><div class="card-header bg-success text-white"><i class="fa-solid fa-gift me-1"></i> Your Digital Gift Cards</div><div class="card-body p-0"><table class="table table-sm mb-0"><thead><tr><th>Code</th><th>Balance</th><th>Expires</th></tr></thead><tbody>';
		foreach ($cards as $c) {
			$panel .= '<tr><td><code>' . htmlspecialchars((string)$c['code'], ENT_QUOTES, 'UTF-8') . '</code></td><td><strong>$' . number_format((float)$c['balance'], 2) . '</strong></td><td>' . htmlspecialchars((string)$c['date_expires'], ENT_QUOTES, 'UTF-8') . '</td></tr>';
		}
		$panel .= '</tbody></table></div></div>';
		$output .= $panel;
	}
}
