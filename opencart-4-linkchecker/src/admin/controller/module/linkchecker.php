<?php
namespace Opencart\Admin\Controller\Extension\Linkchecker\Module;
use Opencart\System\Library\Extension\Linkchecker\Engine;
/**
 * Broken Link Checker for OpenCart 4: finds broken links, missing images and redirects in products, categories,
 * information pages, CMS articles, reviews, comments, banners and HTML modules, and fixes them from one list.
 */
class Linkchecker extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/linkchecker/module/linkchecker';

	/** Admin edit form and storefront page per source group. */
	private array $forms = [
		'product'      => ['catalog/product.form', 'product_id', 'product/product', 'product_id'],
		'category'     => ['catalog/category.form', 'category_id', 'product/category', 'path'],
		'information'  => ['catalog/information.form', 'information_id', 'information/information', 'information_id'],
		'article'      => ['cms/article.form', 'article_id', 'cms/blog.info', 'article_id'],
		'topic'        => ['cms/topic.form', 'topic_id', 'cms/blog', 'topic_id'],
		'review'       => ['catalog/review.form', 'review_id', '', ''],
		'comment'      => ['cms/article.form', 'article_id', 'cms/blog.info', 'article_id'],
		'banner'       => ['design/banner.form', 'banner_id', '', ''],
		'manufacturer' => ['catalog/manufacturer.form', 'manufacturer_id', 'product/manufacturer.info', 'manufacturer_id'],
		'module'       => ['extension/opencart/module/html', 'module_id', '', '']
	];

	private array $statuses = ['broken', 'warning', 'redirect', 'all', 'ok', 'pending', 'dismissed'];

	private function engine(): Engine {
		return new Engine($this->registry);
	}

	private function token(): string {
		return 'user_token=' . $this->session->data['user_token'];
	}

	public function index(): void {
		$this->load->language($this->route);

		$this->document->setTitle($this->language->get('heading_title'));

		$engine = $this->engine();

		// The emails link to this page, and the storefront cron doesn't know the admin folder.
		$engine->setState('admin_url', html_entity_decode($this->url->link($this->route), ENT_QUOTES, 'UTF-8'));

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $this->token())],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $this->token() . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $this->token())]
		];

		$data['save'] = $this->url->link($this->route . '.save', $this->token());
		$data['list'] = html_entity_decode($this->url->link($this->route . '.list', $this->token()), ENT_QUOTES, 'UTF-8');
		$data['scan'] = html_entity_decode($this->url->link($this->route . '.scan', $this->token()), ENT_QUOTES, 'UTF-8');
		$data['action'] = html_entity_decode($this->url->link($this->route . '.action', $this->token()), ENT_QUOTES, 'UTF-8');
		$data['details'] = html_entity_decode($this->url->link($this->route . '.details', $this->token()), ENT_QUOTES, 'UTF-8');
		$data['suggest'] = html_entity_decode($this->url->link($this->route . '.suggest', $this->token()), ENT_QUOTES, 'UTF-8');
		$data['export'] = html_entity_decode($this->url->link($this->route . '.export', $this->token()), ENT_QUOTES, 'UTF-8');
		$data['back'] = $this->url->link('marketplace/extension', $this->token() . '&type=module');

		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_linkchecker');

		foreach (Engine::DEFAULTS as $key => $value) {
			$data['module_linkchecker_' . $key] = array_key_exists('module_linkchecker_' . $key, $saved) ? $saved['module_linkchecker_' . $key] : $value;
		}

		$data['groups'] = [];

		foreach ($engine->specs() as $spec) {
			$data['groups'][$spec['group']] = $this->language->get('group_' . $spec['group']);
		}

		$data['types'] = [];

		foreach (['link', 'image', 'embed', 'text'] as $type) {
			$data['types'][$type] = $this->language->get('type_' . $type);
		}

		$data['summary'] = $engine->summary();
		$data['mail_engine'] = (bool)$this->config->get('config_mail_engine');
		$data['config_email'] = $this->config->get('config_email');

		$key = (string)$data['module_linkchecker_cron_key'];

		$data['cron_url'] = $key !== '' ? HTTP_CATALOG . 'index.php?route=extension/linkchecker/module/linkchecker.run&key=' . $key : '';
		$data['cron_job'] = $this->url->link('marketplace/cron', $this->token());

		$data['filter_status'] = in_array($this->request->get['filter_status'] ?? '', $this->statuses) ? $this->request->get['filter_status'] : ($data['summary']['broken'] ? 'broken' : 'all');
		$data['links'] = $this->getList($data['filter_status']);

		$data['user_token'] = $this->session->data['user_token'];
		$data['can_modify'] = $this->user->hasPermission('modify', $this->route);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function list(): void {
		$this->load->language($this->route);

		$this->response->setOutput($this->getList((string)($this->request->get['filter_status'] ?? 'broken')));
	}

	/** Shared WHERE for the list and the CSV export. */
	private function filters(string $status): array {
		$get = $this->request->get;
		$where = [];

		switch ($status) {
			case 'dismissed':
				$where[] = "l.`dismissed` = '1'";
				break;
			case 'all':
				break;
			default:
				$where[] = "l.`status` = '" . $this->db->escape(in_array($status, $this->statuses) ? $status : 'broken') . "' AND l.`dismissed` = '0'";
		}

		$exists = [];

		if (!empty($get['filter_group'])) {
			$exists[] = "i.`grp` = '" . $this->db->escape((string)$get['filter_group']) . "'";
		}

		if (!empty($get['filter_type'])) {
			$exists[] = "i.`link_type` = '" . $this->db->escape((string)$get['filter_type']) . "'";
		}

		if (!empty($get['filter_search'])) {
			$search = $this->db->escape(str_replace(['%', '_'], ['\%', '\_'], html_entity_decode((string)$get['filter_search'], ENT_QUOTES, 'UTF-8')));

			$where[] = "(l.`url` LIKE '%" . $search . "%' OR l.`final_url` LIKE '%" . $search . "%' OR l.`message` LIKE '%" . $search . "%' OR EXISTS (SELECT 1 FROM `" . DB_PREFIX . "linkchecker_instance` s WHERE s.`link_id` = l.`link_id` AND (s.`text` LIKE '%" . $search . "%' OR s.`source_name` LIKE '%" . $search . "%')))";
		}

		if ($exists) {
			$where[] = "EXISTS (SELECT 1 FROM `" . DB_PREFIX . "linkchecker_instance` i WHERE i.`link_id` = l.`link_id` AND " . implode(' AND ', $exists) . ")";
		}

		if (($get['filter_scope'] ?? '') == 'internal') {
			$where[] = "l.`internal` = '1'";
		} elseif (($get['filter_scope'] ?? '') == 'external') {
			$where[] = "l.`internal` = '0'";
		}

		if (isset($get['filter_code']) && $get['filter_code'] !== '') {
			$where[] = "l.`http_code` = '" . (int)$get['filter_code'] . "'";
		}

		return $where ?: ['1'];
	}

	private function getList(string $status): string {
		$get = $this->request->get;
		$page = max(1, (int)($get['page'] ?? 1));
		$limit = 25;

		$sorts = ['url' => 'l.`url`', 'code' => 'l.`http_code`', 'checked' => 'l.`last_checked`', 'since' => 'l.`first_failure`', 'places' => 'places', 'status' => 'l.`status`'];
		$sort = isset($sorts[$get['sort'] ?? '']) ? $get['sort'] : 'checked';
		$order = strtoupper((string)($get['order'] ?? '')) == 'ASC' ? 'ASC' : 'DESC';

		$where = implode(' AND ', $this->filters($status));

		$total = (int)$this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "linkchecker_link` l WHERE " . $where)->row['total'];

		$rows = $this->db->query("SELECT l.*, (SELECT COUNT(*) FROM `" . DB_PREFIX . "linkchecker_instance` c WHERE c.`link_id` = l.`link_id`) AS places FROM `" . DB_PREFIX . "linkchecker_link` l WHERE " . $where . " ORDER BY " . $sorts[$sort] . " " . $order . ", l.`link_id` DESC LIMIT " . (($page - 1) * $limit) . "," . $limit)->rows;

		$data['links'] = [];

		foreach ($rows as $row) {
			$instance = $this->db->query("SELECT * FROM `" . DB_PREFIX . "linkchecker_instance` WHERE `link_id` = '" . (int)$row['link_id'] . "' ORDER BY `text` = '' ASC, `instance_id` LIMIT 1")->row;

			$data['links'][] = $this->formatLink($row) + [
				'places'      => (int)$row['places'],
				'text'        => $instance['text'] ?? '',
				'link_type'   => $this->language->get('type_' . ($instance['link_type'] ?? 'link')),
				'source'      => $instance['source_name'] ?? '',
				'group'       => $instance ? $this->language->get('group_' . $instance['grp']) : '',
				'edit'        => $instance ? $this->editLink($instance) : '',
				'view'        => $instance ? $this->viewLink($instance) : ''
			];
		}

		$url = '&filter_status=' . urlencode($status);

		foreach (['filter_search', 'filter_group', 'filter_type', 'filter_scope', 'filter_code'] as $key) {
			if (isset($get[$key]) && $get[$key] !== '') {
				$url .= '&' . $key . '=' . urlencode(html_entity_decode((string)$get[$key], ENT_QUOTES, 'UTF-8'));
			}
		}

		$data['sorts'] = [];

		foreach (array_keys($sorts) as $key) {
			$data['sorts'][$key] = $this->url->link($this->route . '.list', $this->token() . $url . '&sort=' . $key . '&order=' . ($sort == $key && $order == 'ASC' ? 'DESC' : 'ASC'));
		}

		$data['sort'] = $sort;
		$data['order'] = strtolower($order);
		$data['filter_status'] = $status;
		$data['can_modify'] = $this->user->hasPermission('modify', $this->route);
		$data['suggestions'] = (int)$this->engine()->get('suggestions');

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link($this->route . '.list', $this->token() . $url . '&sort=' . $sort . '&order=' . strtolower($order) . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), $total ? (($page - 1) * $limit) + 1 : 0, min($total, $page * $limit), $total, ceil($total / $limit));

		return $this->load->view('extension/linkchecker/module/linkchecker_list', $data);
	}

	private function formatLink(array $row): array {
		$format = $this->language->get('datetime_format');

		return [
			'link_id'        => (int)$row['link_id'],
			'url'            => $row['url'],
			'final_url'      => $row['final_url'],
			'status'         => $row['dismissed'] ? 'dismissed' : $row['status'],
			'raw_status'     => $row['status'],
			'status_text'    => $this->language->get('status_' . $row['status']),
			'code'           => (int)$row['http_code'],
			'message'        => $row['message'],
			'redirects'      => (int)$row['redirects'],
			'failures'       => (int)$row['failure_count'],
			'since'          => $row['first_failure'] ? date($format, strtotime($row['first_failure'])) : '',
			'checked'        => $row['last_checked'] ? date($format, strtotime($row['last_checked'])) : $this->language->get('text_not_checked'),
			'next'           => $row['next_check'] ? date($format, strtotime($row['next_check'])) : '',
			'time'           => (float)$row['response_time'],
			'dismissed'      => (int)$row['dismissed'],
			'false_positive' => (int)$row['false_positive'],
			'internal'       => (int)$row['internal']
		];
	}

	private function editLink(array $instance): string {
		$form = $this->forms[$instance['grp']] ?? null;

		return $form ? $this->url->link($form[0], $this->token() . '&' . $form[1] . '=' . (int)$instance['entity_id']) : '';
	}

	private function viewLink(array $instance): string {
		$form = $this->forms[$instance['grp']] ?? null;

		if (!$form || !$form[2]) {
			return '';
		}

		return HTTP_CATALOG . 'index.php?route=' . $form[2] . '&' . $form[3] . '=' . (int)$instance['entity_id'] . '&language=' . $this->config->get('config_language');
	}

	/** "Details": every place the URL appears and the last checks. */
	public function details(): void {
		$this->load->language($this->route);

		$link_id = (int)($this->request->get['link_id'] ?? 0);

		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "linkchecker_link` WHERE `link_id` = '" . $link_id . "'")->row;

		if (!$row) {
			$this->response->setOutput('');

			return;
		}

		$data['link'] = $this->formatLink($row);

		$this->load->model('localisation/language');

		$languages = array_column($this->model_localisation_language->getLanguages(), 'name', 'language_id');

		$data['instances'] = [];

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "linkchecker_instance` WHERE `link_id` = '" . $link_id . "' ORDER BY `grp`, `entity_id`, `language_id`")->rows as $instance) {
			$data['instances'][] = [
				'group'    => $this->language->get('group_' . $instance['grp']),
				'source'   => $instance['source_name'],
				'type'     => $this->language->get('type_' . $instance['link_type']),
				'text'     => $instance['text'],
				'raw'      => $instance['raw'],
				'language' => $languages[$instance['language_id']] ?? '',
				'edit'     => $this->editLink($instance),
				'view'     => $this->viewLink($instance)
			];
		}

		$data['log'] = json_decode((string)$row['log'], true) ?: [];

		$this->response->setOutput($this->load->view('extension/linkchecker/module/linkchecker_details', $data));
	}

	/**
	 * Row and bulk actions: recheck, dismiss, undismiss, notbroken, unlink, fix (redirect), edit (URL).
	 */
	public function action(): void {
		$this->load->language($this->route);

		$json = [];

		$post = $this->request->post;
		$action = (string)($post['action'] ?? '');
		$ids = array_values(array_filter(array_map('intval', (array)($post['selected'] ?? [$post['link_id'] ?? 0]))));

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!$ids) {
			$json['error'] = $this->language->get('error_selection');
		} elseif (!in_array($action, ['recheck', 'dismiss', 'undismiss', 'notbroken', 'unlink', 'fix', 'edit'])) {
			$json['error'] = $this->language->get('error_action');
		}

		$engine = $this->engine();
		$new = '';

		if (!$json && $action == 'edit') {
			$new = trim(html_entity_decode((string)($post['url'] ?? ''), ENT_QUOTES, 'UTF-8'));

			if ($new === '' || preg_match('~[\s<>"]~', $new) || preg_match('~^\s*(javascript|data|vbscript):~i', $new)) {
				$json['error'] = $this->language->get('error_url');
			}
		}

		if (!$json) {
			$table = DB_PREFIX . "linkchecker_link";
			$in = implode(',', $ids);
			$changed = 0;

			switch ($action) {
				case 'recheck':
					// Checking takes time: recheck at most 10 links now, queue the rest for the next run.
					foreach (array_slice($ids, 0, 10) as $id) {
						$engine->checkLinkById($id);
					}

					if (count($ids) > 10) {
						$this->db->query("UPDATE `" . $table . "` SET `next_check` = NOW() WHERE `link_id` IN (" . implode(',', array_slice($ids, 10)) . ")");
					}

					$changed = count($ids);
					break;
				case 'dismiss':
				case 'undismiss':
					$this->db->query("UPDATE `" . $table . "` SET `dismissed` = '" . (int)($action == 'dismiss') . "' WHERE `link_id` IN (" . $in . ")");
					$changed = count($ids);
					break;
				case 'notbroken':
					$this->db->query("UPDATE `" . $table . "` SET `false_positive` = '1', `status` = 'ok', `failure_count` = '0', `first_failure` = NULL, `notified` = '1' WHERE `link_id` IN (" . $in . ")");
					$changed = count($ids);
					break;
				case 'unlink':
					foreach ($ids as $id) {
						$changed += $engine->unlink($id);
					}
					break;
				case 'fix':
					foreach ($this->db->query("SELECT `link_id`, `final_url` FROM `" . $table . "` WHERE `link_id` IN (" . $in . ") AND `status` = 'redirect' AND `final_url` != ''")->rows as $row) {
						$changed += $engine->replaceUrl((int)$row['link_id'], $row['final_url']);
					}
					break;
				case 'edit':
					$changed = $engine->replaceUrl($ids[0], $new);
					break;
			}

			$json['success'] = sprintf($this->language->get('text_done_' . $action), $changed);
			$json['summary'] = $engine->summary();

			if (count($ids) == 1 && in_array($action, ['recheck', 'notbroken', 'dismiss', 'undismiss'])) {
				$row = $this->db->query("SELECT * FROM `" . $table . "` WHERE `link_id` = '" . $ids[0] . "'")->row;

				if ($row) {
					$json['link'] = $this->formatLink($row);
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/** "Scan now" and the background checks on other admin pages: one time-limited run. */
	public function scan(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('access', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		}

		$engine = $this->engine();

		if (!$json && !empty($this->request->post['restart']) && $this->user->hasPermission('modify', $this->route)) {
			$engine->restartScan();
		}

		if (!$json) {
			$this->session->close();

			$budget = max(5, min(120, (int)$engine->get('budget')));

			if (!empty($this->request->post['background'])) {
				$budget = min($budget, 15);
			}

			$json = $engine->run($budget);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/** Wayback Machine snapshot to replace a dead page with, like the plugin's suggestions. */
	public function suggest(): void {
		$json = [];

		$row = $this->db->query("SELECT `url` FROM `" . DB_PREFIX . "linkchecker_link` WHERE `link_id` = '" . (int)($this->request->get['link_id'] ?? 0) . "'")->row;

		if ($row && $this->user->hasPermission('access', $this->route)) {
			// The availability API sometimes times out on a full URL but answers for the same URL without its scheme.
			foreach ([$row['url'], preg_replace('~^https?://~i', '', $row['url'])] as $query) {
				$curl = curl_init('https://archive.org/wayback/available?url=' . rawurlencode($query));

				curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_USERAGENT => 'OpenCart Broken Link Checker']);

				$response = json_decode((string)curl_exec($curl), true);

				curl_close($curl);

				$closest = $response['archived_snapshots']['closest'] ?? [];

				if (!empty($closest['available']) && !empty($closest['url'])) {
					$json = ['url' => preg_replace('~^http://~', 'https://', $closest['url']), 'date' => preg_match('~^(\d{4})(\d{2})(\d{2})~', (string)($closest['timestamp'] ?? ''), $m) ? $m[1] . '-' . $m[2] . '-' . $m[3] : ''];

					break;
				}

				$json['timeout'] = !is_array($response) || !empty($response['error']);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function export(): void {
		$this->load->language($this->route);

		if (!$this->user->hasPermission('access', $this->route)) {
			$this->response->redirect($this->url->link('error/permission', $this->token()));

			return;
		}

		$status = (string)($this->request->get['filter_status'] ?? 'all');

		$rows = $this->db->query("SELECT l.*, i.`grp`, i.`source_name`, i.`link_type`, i.`text`, i.`entity_id` FROM `" . DB_PREFIX . "linkchecker_link` l JOIN `" . DB_PREFIX . "linkchecker_instance` i ON (i.`link_id` = l.`link_id`) WHERE " . implode(' AND ', $this->filters($status)) . " ORDER BY l.`url`, i.`grp`, i.`entity_id`")->rows;

		$out = fopen('php://temp', 'r+');

		fputcsv($out, ['URL', 'Status', 'HTTP code', 'Message', 'Redirects to', 'Found in', 'Source', 'ID', 'Type', 'Link text', 'Failing since', 'Last checked', 'Dismissed']);

		foreach ($rows as $row) {
			// A leading = + - @ would run as a formula in Excel.
			$cells = [$row['url'], $row['status'], $row['http_code'], $row['message'], $row['final_url'], $this->language->get('group_' . $row['grp']), $row['source_name'], $row['entity_id'], $row['link_type'], $row['text'], $row['first_failure'], $row['last_checked'], $row['dismissed'] ? 'yes' : ''];

			fputcsv($out, array_map(fn($cell) => preg_match('~^[=+\-@]~', (string)$cell) ? "'" . $cell : $cell, $cells));
		}

		rewind($out);

		$this->response->addHeader('Content-Type: text/csv; charset=utf-8');
		$this->response->addHeader('Content-Disposition: attachment; filename="broken-links-' . date('Y-m-d') . '.csv"');
		$this->response->setOutput("\xEF\xBB\xBF" . stream_get_contents($out));
	}

	public function save(): void {
		$this->load->language($this->route);

		$json = [];

		$post = $this->request->post;

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$email = trim(html_entity_decode((string)($post['module_linkchecker_email'] ?? ''), ENT_QUOTES, 'UTF-8'));

		if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$json['error']['email'] = $this->language->get('error_email');
		}

		$internal_base = trim(html_entity_decode((string)($post['module_linkchecker_internal_base'] ?? ''), ENT_QUOTES, 'UTF-8'));

		if ($internal_base !== '' && !preg_match('~^https?://[a-z0-9.\-]+(:\d+)?/?$~i', $internal_base)) {
			$json['error']['internal_base'] = $this->language->get('error_internal_base');
		}

		$css = html_entity_decode((string)($post['module_linkchecker_css'] ?? ''), ENT_QUOTES, 'UTF-8');

		if (stripos($css, '</style') !== false || str_contains($css, '<')) {
			$json['error']['css'] = $this->language->get('error_css');
		}

		if (empty($post['module_linkchecker_sources'])) {
			$json['error']['sources'] = $this->language->get('error_sources');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$old = $this->model_setting_setting->getSetting('module_linkchecker');
			$key = (string)($old['module_linkchecker_cron_key'] ?? '');

			if ($key === '' || !empty($post['new_key'])) {
				$key = bin2hex(random_bytes(16));
			}

			$groups = array_keys(array_column($this->engine()->specs(), 'group', 'group'));
			$int = fn(string $name, int $min, int $max, int $default) => max($min, min($max, (int)($post['module_linkchecker_' . $name] ?? $default)));
			$on = fn(string $name) => (int)!empty($post['module_linkchecker_' . $name]);

			$settings = [
				'module_linkchecker_status'           => $on('status'),
				'module_linkchecker_sources'          => array_values(array_intersect((array)$post['module_linkchecker_sources'], $groups)),
				'module_linkchecker_types'            => array_values(array_intersect((array)($post['module_linkchecker_types'] ?? []), ['link', 'image', 'embed', 'text'])),
				'module_linkchecker_internal'         => $on('internal'),
				'module_linkchecker_external'         => $on('external'),
				'module_linkchecker_enabled_only'     => $on('enabled_only'),
				'module_linkchecker_exclude'          => trim(html_entity_decode((string)($post['module_linkchecker_exclude'] ?? ''), ENT_QUOTES, 'UTF-8')),
				'module_linkchecker_interval'         => $int('interval', 1, 8760, 72),
				'module_linkchecker_retry'            => $int('retry', 1, 168, 6),
				'module_linkchecker_threshold'        => $int('threshold', 1, 20, 3),
				'module_linkchecker_warnings'         => $on('warnings'),
				'module_linkchecker_timeout'          => $int('timeout', 3, 60, 20),
				'module_linkchecker_budget'           => $int('budget', 5, 120, 20),
				'module_linkchecker_delay'            => $int('delay', 0, 10000, 1000),
				'module_linkchecker_user_agent'       => mb_substr(trim(html_entity_decode((string)($post['module_linkchecker_user_agent'] ?? ''), ENT_QUOTES, 'UTF-8')), 0, 255) ?: Engine::DEFAULTS['user_agent'],
				'module_linkchecker_internal_base'    => rtrim($internal_base, '/'),
				'module_linkchecker_youtube'          => $on('youtube'),
				'module_linkchecker_background'       => $on('background'),
				'module_linkchecker_cron_key'         => $key,
				'module_linkchecker_notify'           => $on('notify'),
				'module_linkchecker_email'            => $email,
				'module_linkchecker_dashboard'        => $on('dashboard'),
				'module_linkchecker_front_style'      => $on('front_style'),
				'module_linkchecker_front_nofollow'   => $on('front_nofollow'),
				'module_linkchecker_front_remove'     => $on('front_remove'),
				'module_linkchecker_front_admin_only' => $on('front_admin_only'),
				'module_linkchecker_css'              => trim($css),
				'module_linkchecker_suggestions'      => $on('suggestions')
			];

			$this->model_setting_setting->editSetting('module_linkchecker', $settings);

			// The OpenCart cron job follows the module status.
			$this->db->query("UPDATE `" . DB_PREFIX . "cron` SET `status` = '" . (int)$settings['module_linkchecker_status'] . "' WHERE `code` = 'linkchecker'");

			$json['success'] = $this->language->get('text_success');
			$json['cron_url'] = HTTP_CATALOG . 'index.php?route=extension/linkchecker/module/linkchecker.run&key=' . $key;
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	// ---------------------------------------------------------------- events

	private function active(): bool {
		return (bool)$this->config->get('module_linkchecker_status') && $this->user->hasPermission('access', $this->route);
	}

	private function brokenCount(): int {
		return (int)$this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "linkchecker_link` WHERE `status` = 'broken' AND `dismissed` = '0'")->row['total'];
	}

	/** admin/view/common/column_left/before: Catalog > Broken Links, with the number of broken links. */
	public function menu(string &$route, array &$args): void {
		if (!$this->active() || empty($args['menus'])) {
			return;
		}

		$this->load->language($this->route, 'linkchecker');

		$count = $this->brokenCount();

		foreach ($args['menus'] as &$menu) {
			if (($menu['id'] ?? '') == 'menu-catalog') {
				$menu['children'][] = [
					'name'     => $this->language->get('linkchecker_text_menu') . ($count ? ' <span class="badge bg-danger rounded-pill ms-1">' . $count . '</span>' : ''),
					'href'     => $this->url->link($this->route, $this->token()),
					'children' => []
				];

				break;
			}
		}
	}

	/** admin/view/common/dashboard/after: a notice when broken links are waiting. */
	public function dashboard(string &$route, array &$args, string &$output): void {
		if (!$this->active() || !$this->config->get('module_linkchecker_dashboard')) {
			return;
		}

		$count = $this->brokenCount();

		if (!$count) {
			return;
		}

		$this->load->language($this->route, 'linkchecker');

		$notice = '<div class="alert alert-warning d-flex align-items-center"><i class="fa-solid fa-link-slash me-2"></i><div class="flex-grow-1">' . sprintf($this->language->get('linkchecker_text_dashboard'), $count) . '</div><a href="' . $this->url->link($this->route, $this->token() . '&filter_status=broken') . '" class="btn btn-sm btn-warning">' . $this->language->get('linkchecker_button_view') . '</a></div>';

		// Right below the page header: the second container-fluid after <div class="page-header"> (the first is inside it).
		$header = strpos($output, '<div class="page-header">');
		$first = $header !== false ? strpos($output, '<div class="container-fluid">', $header) : false;
		$second = $first !== false ? strpos($output, '<div class="container-fluid">', $first + 1) : false;

		if ($second !== false) {
			$output = substr_replace($output, '<div class="container-fluid">' . $notice, $second, strlen('<div class="container-fluid">'));
		}
	}

	/**
	 * admin/view/common/footer/after: "work in the background while the admin is open". A small script asks for
	 * one short run every two minutes; the run is locked, so several open tabs don't run at once.
	 */
	public function footer(string &$route, array &$args, string &$output): void {
		if (!$this->active() || !$this->config->get('module_linkchecker_background') || ($this->request->get['route'] ?? '') == $this->route || empty($this->session->data['user_token'])) {
			return;
		}

		$url = json_encode(html_entity_decode($this->url->link($this->route . '.scan', $this->token()), ENT_QUOTES, 'UTF-8'));

		$script = '<script>(function(){var u=' . $url . ',t=null;function run(){if(document.hidden){t=setTimeout(run,60000);return;}fetch(u,{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:"background=1"}).then(function(r){return r.json();}).then(function(j){t=setTimeout(run,(j&&(j.due>0||j.scanning))?30000:300000);}).catch(function(){t=setTimeout(run,600000);});}t=setTimeout(run,8000);})();</script>';

		$output = str_replace('</body>', $script . '</body>', $output);
	}

	/**
	 * After products, categories, articles... are saved or deleted: re-read their links right away.
	 * Model events get the route without "admin/model/", e.g. catalog/product.editProduct.
	 */
	public function reparse(string &$route, array &$args, mixed &$output = null): void {
		if (!$this->config->get('module_linkchecker_status')) {
			return;
		}

		$map = [
			'catalog/product'      => 'product',
			'catalog/category'     => 'category',
			'catalog/information'  => 'information',
			'cms/article'          => 'article',
			'cms/topic'            => 'topic',
			'catalog/review'       => 'review',
			'design/banner'        => 'banner',
			'catalog/manufacturer' => 'manufacturer',
			'setting/module'       => 'module'
		];

		[$model, $method] = array_pad(explode('.', $route, 2), 2, '');

		if (!isset($map[$model])) {
			return;
		}

		$group = $map[$model];

		if ($model == 'cms/article' && in_array($method, ['editCommentStatus'])) {
			// Comments belong to an article: re-read the article's comments.
			$group = 'comment';
			$id = (int)($this->db->query("SELECT `article_id` FROM `" . DB_PREFIX . "article_comment` WHERE `article_comment_id` = '" . (int)($args[0] ?? 0) . "'")->row['article_id'] ?? 0);
		} elseif (str_starts_with($method, 'add') || str_starts_with($method, 'copy')) {
			$id = is_numeric($output) ? (int)$output : 0;
		} else {
			$id = (int)($args[0] ?? 0);
		}

		if (!$id) {
			return;
		}

		$engine = $this->engine();

		$engine->reparseEntity($group, $id);

		// Deleting an article removes its comments too.
		if ($model == 'cms/article' && str_starts_with($method, 'delete')) {
			$engine->reparseEntity('comment', $id);
		}
	}

	// ---------------------------------------------------------------- install

	private function events(): array {
		$model = [
			'catalog/product.*Product',
			'catalog/category.*Category',
			'catalog/information.*Information',
			'cms/article.*Article',
			'cms/article.editCommentStatus',
			'cms/topic.*Topic',
			'catalog/review.*Review',
			'design/banner.*Banner',
			'catalog/manufacturer.*Manufacturer',
			'setting/module.*Module'
		];

		$events = [
			'linkchecker_menu'      => ['admin/view/common/column_left/before', $this->route . '.menu'],
			'linkchecker_dashboard' => ['admin/view/common/dashboard/after', $this->route . '.dashboard'],
			'linkchecker_footer'    => ['admin/view/common/footer/after', $this->route . '.footer']
		];

		// Storefront pages that show scanned content: broken links there get the class, nofollow or are removed.
		foreach (['product/product', 'product/category', 'product/manufacturer_info', 'information/information', 'information/information_info', 'cms/blog_info', 'cms/blog', 'cms/comment_list', 'product/review', 'extension/opencart/module/html', 'extension/opencart/module/banner'] as $index => $view) {
			$events['linkchecker_front_' . $index] = ['catalog/view/' . $view . '/after', 'extension/linkchecker/module/linkchecker.output'];
		}

		foreach ($model as $index => $trigger) {
			$events['linkchecker_save_' . $index] = ['admin/model/' . $trigger . '/after', $this->route . '.reparse'];
		}

		return $events;
	}

	public function install(): void {
		$tables = [
			"CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "linkchecker_link` (
				`link_id` INT(11) NOT NULL AUTO_INCREMENT,
				`url` TEXT NOT NULL,
				`url_hash` CHAR(40) NOT NULL,
				`internal` TINYINT(1) NOT NULL DEFAULT 0,
				`status` VARCHAR(16) NOT NULL DEFAULT 'pending',
				`http_code` SMALLINT(6) NOT NULL DEFAULT 0,
				`message` VARCHAR(255) NOT NULL DEFAULT '',
				`final_url` TEXT NOT NULL,
				`redirects` TINYINT(3) NOT NULL DEFAULT 0,
				`response_time` DECIMAL(7,3) NOT NULL DEFAULT 0,
				`failure_count` INT(11) NOT NULL DEFAULT 0,
				`first_failure` DATETIME NULL DEFAULT NULL,
				`last_checked` DATETIME NULL DEFAULT NULL,
				`last_success` DATETIME NULL DEFAULT NULL,
				`next_check` DATETIME NOT NULL,
				`dismissed` TINYINT(1) NOT NULL DEFAULT 0,
				`false_positive` TINYINT(1) NOT NULL DEFAULT 0,
				`notified` TINYINT(1) NOT NULL DEFAULT 1,
				`log` TEXT NOT NULL,
				`date_added` DATETIME NOT NULL,
				PRIMARY KEY (`link_id`),
				UNIQUE KEY `url_hash` (`url_hash`),
				KEY `status` (`status`, `dismissed`),
				KEY `next_check` (`next_check`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
			"CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "linkchecker_instance` (
				`instance_id` INT(11) NOT NULL AUTO_INCREMENT,
				`link_id` INT(11) NOT NULL,
				`spec` VARCHAR(32) NOT NULL,
				`grp` VARCHAR(32) NOT NULL,
				`row_id` INT(11) NOT NULL,
				`language_id` INT(11) NOT NULL DEFAULT 0,
				`entity_id` INT(11) NOT NULL,
				`link_type` VARCHAR(8) NOT NULL,
				`tag` VARCHAR(8) NOT NULL,
				`raw` TEXT NOT NULL,
				`text` VARCHAR(255) NOT NULL DEFAULT '',
				`source_name` VARCHAR(255) NOT NULL DEFAULT '',
				PRIMARY KEY (`instance_id`),
				KEY `link_id` (`link_id`),
				KEY `item` (`spec`, `row_id`, `language_id`),
				KEY `entity` (`spec`, `entity_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
			"CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "linkchecker_source` (
				`spec` VARCHAR(32) NOT NULL,
				`row_id` INT(11) NOT NULL,
				`language_id` INT(11) NOT NULL DEFAULT 0,
				`hash` CHAR(32) NOT NULL,
				`pass` INT(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`spec`, `row_id`, `language_id`),
				KEY `pass` (`pass`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
			"CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "linkchecker_state` (
				`key` VARCHAR(32) NOT NULL,
				`value` TEXT NOT NULL,
				PRIMARY KEY (`key`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
		];

		foreach ($tables as $sql) {
			$this->db->query($sql);
		}

		$this->load->model('setting/event');

		foreach ($this->events() as $code => [$trigger, $action]) {
			$this->model_setting_event->deleteEventByCode($code);

			$this->model_setting_event->addEvent([
				'code'        => $code,
				'description' => 'Broken Link Checker',
				'trigger'     => $trigger,
				'action'      => $action,
				'status'      => 1,
				'sort_order'  => 0
			]);
		}

		$this->load->model('setting/cron');

		$this->model_setting_cron->deleteCronByCode('linkchecker');
		$this->model_setting_cron->addCron('linkchecker', 'Broken Link Checker: scans content and checks links that are due.', 'hour', 'extension/linkchecker/module/linkchecker.cron', false);

		$this->load->model('setting/setting');

		$settings = [];

		foreach (Engine::DEFAULTS as $key => $value) {
			$settings['module_linkchecker_' . $key] = $value;
		}

		$settings['module_linkchecker_cron_key'] = bin2hex(random_bytes(16));

		$this->model_setting_setting->editSetting('module_linkchecker', $settings);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		foreach (array_keys($this->events()) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}

		$this->load->model('setting/cron');

		$this->model_setting_cron->deleteCronByCode('linkchecker');

		// The link tables are kept: reinstalling keeps the scan results, dismissed links and "not broken" marks.
	}
}
