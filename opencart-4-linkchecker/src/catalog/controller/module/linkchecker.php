<?php
namespace Opencart\Catalog\Controller\Extension\Linkchecker\Module;
use Opencart\System\Library\Extension\Linkchecker\Engine;
/**
 * Broken Link Checker, storefront side: styles broken links on product, category, information and article pages,
 * and runs the checks from OpenCart's cron or from a secret cron URL.
 */
class Linkchecker extends \Opencart\System\Engine\Controller {
	private static ?array $broken = null;
	private static bool $styled = false;

	/**
	 * catalog/view/.../after: class="blc-broken", rel="nofollow" or removal of links known to be broken.
	 * The stored content is not changed.
	 */
	public function output(string &$route = '', array &$args = [], string &$output = ''): void {
		if (!$this->config->get('module_linkchecker_status') || !str_contains($output, '<a')) {
			return;
		}

		$style = (bool)$this->config->get('module_linkchecker_front_style');
		$nofollow = (bool)$this->config->get('module_linkchecker_front_nofollow');
		$remove = (bool)$this->config->get('module_linkchecker_front_remove');

		if (!$style && !$nofollow && !$remove) {
			return;
		}

		// Preview mode: admin and storefront share the session, so a logged-in admin has a user_id in it.
		if ($this->config->get('module_linkchecker_front_admin_only') && empty($this->session->data['user_id'])) {
			return;
		}

		if (self::$broken === null) {
			self::$broken = array_flip(array_column($this->db->query("SELECT `url` FROM `" . DB_PREFIX . "linkchecker_link` WHERE `status` = 'broken' AND `dismissed` = '0' AND `false_positive` = '0'")->rows, 'url'));
		}

		if (!self::$broken) {
			return;
		}

		$engine = new Engine($this->registry);
		$changed = false;

		$output = preg_replace_callback('~<a\b([^>]*)>(.*?)</a\s*>~is', function(array $m) use ($engine, $style, $nofollow, $remove, &$changed) {
			if (!preg_match('~(?:^|\s)href\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))~i', $m[1], $href)) {
				return $m[0];
			}

			$raw = ($href[3] ?? '') !== '' ? $href[3] : (($href[2] ?? '') !== '' ? $href[2] : $href[1]);
			$url = $engine->normalize($raw);

			if ($url === null || !isset(self::$broken[$url])) {
				return $m[0];
			}

			$changed = true;

			if ($remove) {
				return '<span class="blc-removed">' . $m[2] . '</span>';
			}

			$attributes = $m[1];

			if ($style) {
				$attributes = preg_match('~\sclass\s*=\s*(["\'])~i', $attributes) ? preg_replace('~(\sclass\s*=\s*(["\']))~i', '$1blc-broken ', $attributes, 1) : $attributes . ' class="blc-broken"';
			}

			if ($nofollow) {
				$attributes = preg_match('~\srel\s*=\s*(["\'])~i', $attributes) ? preg_replace('~(\srel\s*=\s*(["\']))~i', '$1nofollow ', $attributes, 1) : $attributes . ' rel="nofollow"';
			}

			return '<a' . $attributes . '>' . $m[2] . '</a>';
		}, $output);

		if ($changed && !self::$styled && ($style || $remove)) {
			self::$styled = true;

			$css = str_ireplace('</style', '', (string)$this->config->get('module_linkchecker_css'));

			$output = '<style>' . $css . '</style>' . $output;
		}
	}

	/** OpenCart cron (Extensions > Cron Jobs, cycle "hour"). */
	public function cron(int $cron_id = 0, string $code = '', string $cycle = '', string $date_added = '', string $date_modified = ''): void {
		// Only OpenCart's cron.php may call this; from a browser use the keyed run URL.
		if (!$this->config->get('module_linkchecker_status') || str_starts_with((string)($this->request->get['route'] ?? ''), 'extension/linkchecker')) {
			return;
		}

		$engine = new Engine($this->registry);

		$engine->run(max(30, min(120, (int)$engine->get('budget') * 3)));
	}

	/**
	 * Secret cron URL: index.php?route=extension/linkchecker/module/linkchecker.run&key=...
	 * For hosting cron jobs (wget/curl every hour), independent of OpenCart's cron.php.
	 */
	public function run(): void {
		$engine = new Engine($this->registry);

		$key = (string)$engine->get('cron_key');
		$given = (string)($this->request->get['key'] ?? '');

		if (!$engine->get('status') || $key === '' || !hash_equals($key, $given)) {
			http_response_code(403);

			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode(['error' => 'Forbidden']));

			return;
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->addHeader('X-Robots-Tag: noindex');
		$this->response->setOutput(json_encode($engine->run(max(20, min(110, (int)$engine->get('budget') * 2)))));
	}
}
