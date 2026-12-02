<?php
namespace Opencart\Admin\Controller\Extension\Filesearch\Module;
/**
 * File Manager Search: makes the image manager search find files whose name contains the
 * search words anywhere, in any letter case and in any order, in the open folder and its
 * subfolders. Core only finds names that start with the exact search text.
 *
 * How: an event on admin/controller/common/filemanager.list/before switches the route to
 * this controller's list() when there is a search term. Browsing without a search stays core.
 */
class Filesearch extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/filesearch/module/filesearch';

	private const DEFAULTS = [
		'status'     => 0,
		'subfolders' => 1,
		'match'      => 'words'
	];

	/**
	 * A setting, or its default when it was never saved (Config::get() returns '' for those).
	 */
	private function setting(string $key): mixed {
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_filesearch');

		return array_key_exists('module_filesearch_' . $key, $saved) ? $saved['module_filesearch_' . $key] : self::DEFAULTS[$key];
	}

	public function index(): void {
		$this->load->language($this->route);

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		foreach (array_keys(self::DEFAULTS) as $key) {
			$data['module_filesearch_' . $key] = $this->setting($key);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function save(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_filesearch', [
				'module_filesearch_status'     => (int)!empty($this->request->post['module_filesearch_status']),
				'module_filesearch_subfolders' => (int)!empty($this->request->post['module_filesearch_subfolders']),
				'module_filesearch_match'      => ($this->request->post['module_filesearch_match'] ?? '') == 'phrase' ? 'phrase' : 'words'
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('filesearch');

		$this->model_setting_event->addEvent([
			'code'        => 'filesearch',
			'description' => 'File Manager Search: substring, case-insensitive image manager search',
			'trigger'     => 'admin/controller/common/filemanager.list/before',
			'action'      => 'extension/filesearch/module/filesearch.route',
			'status'      => 1,
			'sort_order'  => 0
		]);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('filesearch');
	}

	/**
	 * Event: admin/controller/common/filemanager.list/before.
	 * Only searches are taken over; plain folder browsing keeps the core list.
	 */
	public function route(string &$route, array &$args): void {
		if (trim((string)($this->request->get['filter_name'] ?? '')) === '' || !$this->config->get('module_filesearch_status')) {
			return;
		}

		$route = $this->route . '.list';
	}

	/**
	 * Lower case, and spaces, dashes, underscores and dots all count as one space,
	 * so "toy car" matches "Toy car red.jpg", "toy-car-red.png" and "TOY_CAR.webp".
	 */
	private function normalize(string $text): string {
		return trim(preg_replace('/[\s\-_.]+/u', ' ', mb_strtolower($text, 'UTF-8')));
	}

	/**
	 * Search result list, rendered with the core common/filemanager_list view so the
	 * image manager looks and behaves the same (select, delete, upload into the folder).
	 */
	public function list(): void {
		// Reached through the event above: the request itself passed core's login check for common/filemanager.list.
		if (!$this->user->isLogged() || !isset($this->request->get['user_token']) || !isset($this->session->data['user_token']) || $this->request->get['user_token'] != $this->session->data['user_token']) {
			$this->response->setOutput('');

			return;
		}

		$this->load->language('common/filemanager');

		$base = DIR_IMAGE . 'catalog/';

		$directory_param = html_entity_decode((string)($this->request->get['directory'] ?? ''), ENT_QUOTES, 'UTF-8');

		// Stay inside image/catalog/, whatever the directory parameter says.
		$directory = realpath($base . $directory_param);

		if ($directory === false || !is_dir($directory) || !str_starts_with(str_replace('\\', '/', $directory) . '/', $base)) {
			$directory = rtrim($base, '/');
			$directory_param = '';
		}

		$directory = str_replace('\\', '/', $directory);

		$filter_name = str_replace(['/', '\\'], ' ', html_entity_decode((string)$this->request->get['filter_name'], ENT_QUOTES, 'UTF-8'));
		$query = $this->normalize($filter_name);
		$words = $query === '' ? [] : explode(' ', $query);

		$page = max(1, (int)($this->request->get['page'] ?? 1));

		$allowed = ['.ico', '.jpg', '.jpeg', '.png', '.gif', '.webp', '.svg'];

		$subfolders = (bool)$this->config->get('module_filesearch_subfolders');
		$phrase = $this->config->get('module_filesearch_match') == 'phrase';

		$matches = [];
		$scanned = 0;
		$max_scan = 50000;

		if ($subfolders) {
			$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::UNIX_PATHS), \RecursiveIteratorIterator::SELF_FIRST, \RecursiveIteratorIterator::CATCH_GET_CHILD);
		} else {
			$iterator = new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::UNIX_PATHS);
		}

		foreach ($iterator as $info) {
			if (++$scanned > $max_scan) {
				break;
			}

			$name = $info->getFilename();
			$is_dir = $info->isDir();

			if (!$is_dir && !in_array(strtolower(strrchr($name, '.') ?: ''), $allowed)) {
				continue;
			}

			$haystack = $this->normalize($name);

			if ($query === '') {
				// A search made only of spaces, dots or dashes matches nothing.
				$found = false;
			} elseif ($phrase) {
				$found = str_contains($haystack, $query);
			} else {
				$found = true;

				foreach ($words as $word) {
					if (!str_contains($haystack, $word)) {
						$found = false;

						break;
					}
				}
			}

			if (!$found) {
				continue;
			}

			$path = str_replace('\\', '/', $info->getPathname());

			// Never list anything outside image/catalog/, such as the target of a symlink.
			$real = realpath($path);

			if ($real === false || !str_starts_with(str_replace('\\', '/', $real), $base)) {
				continue;
			}

			$matches[] = [
				'path'   => $path,
				'is_dir' => $is_dir,
				'depth'  => substr_count(substr($path, strlen($directory) + 1), '/'),
				// Best matches first: name starts with the search, then contains it as a phrase, then the rest.
				'rank'   => str_starts_with($haystack, $query) ? 0 : (str_contains($haystack, $query) ? 1 : 2)
			];
		}

		usort($matches, function (array $a, array $b): int {
			return [$b['is_dir'], $a['rank'], $a['depth'], strtolower(basename($a['path']))] <=> [$a['is_dir'], $b['rank'], $b['depth'], strtolower(basename($b['path']))];
		});

		$total = count($matches);
		$limit = 16;
		$start = ($page - 1) * $limit;

		$url = '';

		if (isset($this->request->get['target'])) {
			$url .= '&target=' . $this->request->get['target'];
		}

		if (isset($this->request->get['thumb'])) {
			$url .= '&thumb=' . $this->request->get['thumb'];
		}

		if (isset($this->request->get['ckeditor'])) {
			$url .= '&ckeditor=' . $this->request->get['ckeditor'];
		}

		$token = 'user_token=' . $this->session->data['user_token'];

		$this->load->model('tool/image');

		$data['directories'] = [];
		$data['images'] = [];

		foreach (array_slice($matches, $start, $limit) as $match) {
			$relative = oc_substr($match['path'], oc_strlen($base));

			// A result from a subfolder shows its folder, so two "logo.png" files can be told apart.
			$inside = oc_substr($match['path'], oc_strlen($directory) + 1);

			if ($match['is_dir']) {
				$data['directories'][] = [
					'name' => $inside,
					'path' => $relative . '/',
					'href' => $this->url->link('common/filemanager.list', $token . '&directory=' . urlencode($relative) . $url)
				];
			} else {
				$data['images'][] = [
					'name'  => $inside,
					'path'  => $relative,
					'href'  => HTTP_CATALOG . 'image/catalog/' . implode('/', array_map('rawurlencode', explode('/', $relative))),
					'thumb' => $this->model_tool_image->resize(oc_substr($match['path'], oc_strlen(DIR_IMAGE)), (int)$this->config->get('config_image_default_width'), (int)$this->config->get('config_image_default_height'))
				];
			}
		}

		$data['directory'] = $directory_param;
		$data['filter_name'] = $this->request->get['filter_name'];

		// Parent goes back to the folder the search ran in, without the search.
		$data['parent'] = $this->url->link('common/filemanager.list', $token . ($directory_param !== '' ? '&directory=' . urlencode($directory_param) : '') . $url);

		$keep = ($directory_param !== '' ? '&directory=' . urlencode($directory_param) : '') . '&filter_name=' . urlencode(html_entity_decode((string)$this->request->get['filter_name'], ENT_QUOTES, 'UTF-8')) . $url;

		$data['refresh'] = $this->url->link('common/filemanager.list', $token . $keep . '&page=' . $page);

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link('common/filemanager.list', $token . $keep . '&page={page}')
		]);

		$this->response->setOutput($this->load->view('common/filemanager_list', $data));
	}
}
