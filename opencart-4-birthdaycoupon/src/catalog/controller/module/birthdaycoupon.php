<?php
namespace Opencart\Catalog\Controller\Extension\Birthdaycoupon\Module;
/**
 * Birthday Coupons: the cron URL, the once-an-hour run on a store visit, and the check that a birthday code
 * is only accepted from the customer it was made for.
 */
class Birthdaycoupon extends \Opencart\System\Engine\Controller {
	private function library(): \Opencart\Extension\Birthdaycoupon\System\Library\Birthdaycoupon {
		$this->load->model('setting/setting');

		return new \Opencart\Extension\Birthdaycoupon\System\Library\Birthdaycoupon($this->registry, $this->model_setting_setting->getSetting('module_birthdaycoupon'), HTTP_SERVER);
	}

	private function setLastRun(): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `code` = 'birthdaycoupon_run'");
		$this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'birthdaycoupon_run', `key` = 'birthdaycoupon_run_last', `value` = '" . time() . "', `serialized` = '0'");
	}

	/**
	 * The cron URL: index.php?route=extension/birthdaycoupon/module/birthdaycoupon.run&key=...
	 */
	public function run(): void {
		$key = (string)$this->config->get('module_birthdaycoupon_key');

		if (!$this->config->get('module_birthdaycoupon_status') || $key === '' || !hash_equals($key, (string)($this->request->get['key'] ?? ''))) {
			$json = ['error' => 'Not allowed.'];
		} else {
			$this->setLastRun();

			$json = $this->library()->run(date('Y-m-d'));
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Event catalog/controller/common/footer/before: without a cron job, run at most once an hour on a store visit.
	 */
	public function auto(string &$route, array &$args): void {
		if (!$this->config->get('module_birthdaycoupon_status') || !$this->config->get('module_birthdaycoupon_auto') || (int)$this->config->get('birthdaycoupon_run_last') > time() - 3600) {
			return;
		}

		$this->config->set('birthdaycoupon_run_last', time());

		$this->setLastRun();

		$this->library()->run(date('Y-m-d'));
	}

	/**
	 * Event catalog/model/marketing/coupon.getCoupon/after: a birthday code only works for its own customer.
	 * Core already requires a login (logged = 1); this stops a forwarded code from working in another account.
	 */
	public function coupon(string &$route, array &$args, mixed &$output): void {
		if (!$output) {
			return;
		}

		$owner = $this->library()->getOwner((string)($args[0] ?? ''));

		if ($owner && $owner != (int)$this->customer->getId()) {
			$output = [];
		}
	}
}
