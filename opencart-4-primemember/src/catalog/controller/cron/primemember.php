<?php
namespace Opencart\Catalog\Controller\Extension\Primemember\Cron;
use Opencart\System\Library\Extension\Primemember\Membership;
/**
 * Prime Membership cron job (System > Maintenance > Cron Jobs, every hour):
 * sends the "about to expire" reminders and ends memberships that ran out.
 */
class Primemember extends \Opencart\System\Engine\Controller {
	public function index(int $cron_id = 0, string $code = '', string $cycle = '', string $date_added = '', string $date_modified = ''): void {
		// Storefront controller methods are also reachable as URLs: only the cron runner may start this.
		if (str_contains((string)($this->request->get['route'] ?? ''), 'primemember/cron')) {
			return;
		}

		(new Membership($this->registry))->maintain(500);
	}
}
