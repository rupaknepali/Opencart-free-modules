<?php
namespace Opencart\Catalog\Controller\Extension\Cashbackwallet\Total;
/**
 * CashbackWallet Catalog Controller: cart/checkout wallet apply toggle, earn on order status, account ledger.
 */
class Cashbackwallet extends \Opencart\System\Engine\Controller {
	private function getBalance(int $customerId): float {
		if ($customerId <= 0) {
			return 0.0;
		}
		$row = $this->db->query("SELECT COALESCE(SUM(`amount`), 0) AS bal FROM `" . DB_PREFIX . "cashbackwallet_tx` WHERE `customer_id` = '" . $customerId . "'")->row;
		return max(0.0, round((float)($row['bal'] ?? 0), 4));
	}

	public function widget(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('total_cashbackwallet_status') || !$this->customer->isLogged()) {
			return;
		}
		$bal = $this->getBalance((int)$this->customer->getId());
		if ($bal <= 0) {
			return;
		}
		$active = !empty($this->session->data['cashbackwallet_use']);
		$lang = 'language=' . $this->config->get('config_language');
		$toggleUrl = str_replace('&amp;', '&', $this->url->link('extension/cashbackwallet/total/cashbackwallet.toggle', $lang, true));
		$cartListUrl = str_replace('&amp;', '&', $this->url->link('checkout/cart.list', $lang, true));

		$box = '<div id="cashbackwallet-box" class="card my-3 border-warning">'
			. '<div class="card-header bg-warning text-dark d-flex justify-content-between align-items-center">'
			. '<span><i class="fa-solid fa-wallet me-2"></i><strong>Store Cashback Wallet</strong></span>'
			. '<span class="badge bg-dark">Balance: $' . number_format($bal, 2) . '</span></div>'
			. '<div class="card-body d-flex justify-content-between align-items-center">'
			. '<span>' . ($active ? '<strong class="text-success"><i class="fa-solid fa-circle-check me-1"></i>Wallet credit applied to order totals.</strong>' : 'Apply your available wallet balance toward this order.') . '</span>'
			. '<button type="button" id="cw-toggle-btn" class="btn ' . ($active ? 'btn-outline-secondary' : 'btn-warning') . '" data-use="' . ($active ? '0' : '1') . '">' . ($active ? 'Remove Wallet Credit' : 'Apply $' . number_format($bal, 2) . ' Credit') . '</button>'
			. '</div></div>';

		$script = '<script type="text/javascript">(function(){'
			. 'if(!window._cwBound){ window._cwBound=true; document.addEventListener("click", function(e){'
			. 'var b=e.target.closest("#cw-toggle-btn"); if(!b) return; e.preventDefault();'
			. 'fetch(' . json_encode($toggleUrl) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:"use="+encodeURIComponent(b.dataset.use)}).then(function(r){return r.json();}).then(function(){'
			. 'if(document.getElementById("shopping-cart") && window.jQuery){ jQuery("#shopping-cart").load(' . json_encode($cartListUrl) . '); } else { location.reload(); }'
			. '}); }); }'
			. '})();</script>';

		if (str_contains($output, '<div id="checkout-confirm"')) {
			$output = str_replace('<div id="checkout-confirm"', $box . $script . '<div id="checkout-confirm"', $output);
		} else {
			$output .= $box . $script;
		}
	}

	public function toggle(): void {
		if (!empty($this->request->post['use'])) {
			$this->session->data['cashbackwallet_use'] = 1;
		} else {
			unset($this->session->data['cashbackwallet_use'], $this->session->data['cashbackwallet_applied']);
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(['success' => true]));
	}

	public function onOrderHistory(string &$route, array &$args): void {
		if (!(int)$this->config->get('total_cashbackwallet_status')) {
			return;
		}
		$orderId = (int)($args[0] ?? 0);
		$orderStatusId = (int)($args[1] ?? 0);
		if ($orderId <= 0 || $orderStatusId <= 0) {
			return;
		}
		$this->load->model('checkout/order');
		$order = $this->model_checkout_order->getOrder($orderId);
		if (!$order || (int)$order['customer_id'] <= 0) {
			return;
		}
		$custId = (int)$order['customer_id'];

		$applied = (float)($this->session->data['cashbackwallet_applied'] ?? 0);
		if ($applied > 0) {
			$dupSpend = $this->db->query("SELECT `tx_id` FROM `" . DB_PREFIX . "cashbackwallet_tx` WHERE `order_id` = '" . $orderId . "' AND `type` = 'spend' LIMIT 1")->row;
			if (!$dupSpend) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "cashbackwallet_tx` SET `customer_id` = '" . $custId . "', `order_id` = '" . $orderId . "', `type` = 'spend', `amount` = '" . (-$applied) . "', `description` = 'Redeemed on Order #" . $orderId . "', `date_added` = NOW()");
			}
			unset($this->session->data['cashbackwallet_use'], $this->session->data['cashbackwallet_applied']);
		}

		$awardStatuses = array_map('intval', (array)$this->config->get('total_cashbackwallet_award_statuses'));
		$percent = (float)$this->config->get('total_cashbackwallet_percent');
		if ($percent > 0 && in_array($orderStatusId, $awardStatuses, true)) {
			$dupEarn = $this->db->query("SELECT `tx_id` FROM `" . DB_PREFIX . "cashbackwallet_tx` WHERE `order_id` = '" . $orderId . "' AND `type` = 'earn' LIMIT 1")->row;
			if (!$dupEarn) {
				$subRow = $this->db->query("SELECT `value` FROM `" . DB_PREFIX . "order_total` WHERE `order_id` = '" . $orderId . "' AND `code` = 'sub_total' LIMIT 1")->row;
				$subTotal = (float)($subRow['value'] ?? $order['total']);
				$minSub = (float)$this->config->get('total_cashbackwallet_min_subtotal');
				if ($subTotal >= $minSub) {
					$cashback = round($subTotal * ($percent / 100), 2);
					if ($cashback > 0) {
						$this->db->query("INSERT INTO `" . DB_PREFIX . "cashbackwallet_tx` SET `customer_id` = '" . $custId . "', `order_id` = '" . $orderId . "', `type` = 'earn', `amount` = '" . $cashback . "', `description` = '" . $percent . "% cashback from Order #" . $orderId . "', `date_added` = NOW()");
					}
				}
			}
		}
	}

	public function accountWallet(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('total_cashbackwallet_status') || !$this->customer->isLogged()) {
			return;
		}
		$custId = (int)$this->customer->getId();
		$bal = $this->getBalance($custId);
		$txs = $this->db->query("SELECT * FROM `" . DB_PREFIX . "cashbackwallet_tx` WHERE `customer_id` = '" . $custId . "' ORDER BY `tx_id` DESC LIMIT 8")->rows;

		$card = '<div class="card border-warning my-3"><div class="card-header bg-warning text-dark d-flex justify-content-between align-items-center"><span><i class="fa-solid fa-wallet me-1"></i> Cashback Wallet Ledger</span><strong>Balance: $' . number_format($bal, 2) . '</strong></div><div class="card-body p-0"><table class="table table-sm mb-0"><thead><tr><th>Type</th><th>Description</th><th class="text-end">Amount</th><th>Date</th></tr></thead><tbody>';
		if ($txs) {
			foreach ($txs as $t) {
				$card .= '<tr><td><span class="badge bg-secondary">' . htmlspecialchars((string)$t['type'], ENT_QUOTES, 'UTF-8') . '</span></td><td>' . htmlspecialchars((string)$t['description'], ENT_QUOTES, 'UTF-8') . '</td><td class="text-end"><strong>' . ((float)$t['amount'] >= 0 ? '+$' . number_format((float)$t['amount'], 2) : '-$' . number_format(-(float)$t['amount'], 2)) . '</strong></td><td>' . htmlspecialchars((string)$t['date_added'], ENT_QUOTES, 'UTF-8') . '</td></tr>';
			}
		} else {
			$card .= '<tr><td colspan="4" class="text-center text-muted py-3">No wallet activity yet.</td></tr>';
		}
		$card .= '</tbody></table></div></div>';
		$output .= $card;
	}
}
