<?php
namespace Opencart\Catalog\Controller\Extension\Referafriend\Module;
/**
 * Refer a Friend: the customer's referral page with their link, share buttons and referrals.
 */
class Referafriend extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$language = 'language=' . $this->config->get('config_language');

		if (!$this->config->get('module_referafriend_status')) {
			$this->response->redirect($this->url->link('account/account', $language));
		}

		if (!$this->customer->isLogged()) {
			$this->session->data['redirect'] = $this->url->link('extension/referafriend/module/referafriend', $language);

			$this->response->redirect($this->url->link('account/login', $language));
		}

		$this->load->language('extension/referafriend/module/referafriend');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/home', $language)],
			['text' => $this->language->get('text_account'), 'href' => $this->url->link('account/account', $language . (isset($this->session->data['customer_token']) ? '&customer_token=' . $this->session->data['customer_token'] : ''))],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/referafriend/module/referafriend', $language)]
		];

		$customer_id = (int)$this->customer->getId();

		// Each customer gets one permanent code, created the first time they open this page.
		$code = $this->db->query("SELECT `code` FROM `" . DB_PREFIX . "referafriend_code` WHERE `customer_id` = '" . $customer_id . "'")->row['code'] ?? '';

		if (!$code) {
			do {
				$code = strtoupper(substr(bin2hex(random_bytes(5)), 0, 8));
			} while ($this->db->query("SELECT `customer_id` FROM `" . DB_PREFIX . "referafriend_code` WHERE `code` = '" . $this->db->escape($code) . "'")->num_rows);

			$this->db->query("INSERT INTO `" . DB_PREFIX . "referafriend_code` SET `customer_id` = '" . $customer_id . "', `code` = '" . $this->db->escape($code) . "', `date_added` = NOW()");
		}

		$param = $this->config->get('module_referafriend_param') ?: 'ref';

		$data['link'] = $this->config->get('config_url') . '?' . $param . '=' . $code;

		$discount = (float)$this->config->get('module_referafriend_discount');

		$data['friend_gets'] = $this->config->get('module_referafriend_discount_type') == 'F' ? $this->currency->format($discount, $this->session->data['currency']) : rtrim(rtrim(number_format($discount, 2, '.', ''), '0'), '.') . '%';

		if ($this->config->get('module_referafriend_reward_type') == 'points') {
			$data['you_get'] = sprintf($this->language->get('text_points'), (int)$this->config->get('module_referafriend_reward'));
		} else {
			$data['you_get'] = sprintf($this->language->get('text_credit'), $this->currency->format((float)$this->config->get('module_referafriend_reward'), $this->session->data['currency']));
		}

		$data['text_offer'] = sprintf($this->language->get('text_offer'), $data['friend_gets'], $data['you_get']);

		$share = rawurlencode(sprintf($this->language->get('text_share_message'), $data['friend_gets'], $this->config->get('config_name')) . ' ' . $data['link']);

		$data['share_email'] = 'mailto:?subject=' . rawurlencode(sprintf($this->language->get('text_share_subject'), $this->config->get('config_name'))) . '&body=' . $share;
		$data['share_whatsapp'] = 'https://wa.me/?text=' . $share;
		$data['share_x'] = 'https://x.com/intent/post?text=' . $share;

		// Friends who signed up with this customer's link
		$data['referrals'] = [];

		$query = $this->db->query("SELECT r.*, c.`firstname` FROM `" . DB_PREFIX . "referafriend` r LEFT JOIN `" . DB_PREFIX . "customer` c ON (c.`customer_id` = r.`friend_id`) WHERE r.`referrer_id` = '" . $customer_id . "' ORDER BY r.`date_added` DESC");

		foreach ($query->rows as $row) {
			$data['referrals'][] = [
				'name'       => $row['firstname'],
				'status'     => $this->language->get('text_status_' . $row['status']),
				'date_added' => date($this->language->get('date_format_short'), strtotime($row['date_added']))
			];
		}

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('extension/referafriend/module/referafriend', $data));
	}
}
