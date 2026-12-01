<?php
namespace Opencart\System\Library\Extension\Linkchecker;
/**
 * Broken Link Checker engine, shared by the admin (scan button, background checks, actions)
 * and the storefront (OpenCart cron job, secret cron URL, broken link styling).
 *
 * Tables: linkchecker_link (one row per unique URL and its status), linkchecker_instance (every place a URL
 * appears), linkchecker_source (a hash per scanned item, so unchanged items are skipped) and linkchecker_state.
 */
class Engine {
	public const DEFAULTS = [
		'status'           => 0,
		'sources'          => ['product', 'category', 'information', 'article', 'topic', 'review', 'comment', 'banner', 'manufacturer', 'module'],
		'types'            => ['link', 'image', 'embed'],
		'internal'         => 1,
		'external'         => 1,
		'enabled_only'     => 1,
		'exclude'          => '',
		'interval'         => 72,
		'retry'            => 6,
		'threshold'        => 3,
		'warnings'         => 1,
		'timeout'          => 20,
		'budget'           => 20,
		'delay'            => 1000,
		'user_agent'       => 'Mozilla/5.0 (compatible; OpenCart Broken Link Checker)',
		'internal_base'    => '',
		'youtube'          => 1,
		'background'       => 1,
		'cron_key'         => '',
		'notify'           => 0,
		'email'            => '',
		'dashboard'        => 1,
		'front_style'      => 1,
		'front_nofollow'   => 1,
		'front_remove'     => 0,
		'front_admin_only' => 0,
		'css'              => ".blc-broken{text-decoration:line-through;}\n.blc-removed{}",
		'suggestions'      => 1
	];

	/** Files that are checked on disk instead of over HTTP when they belong to the store. */
	private const STATIC = 'jpe?g|png|gif|webp|avif|svg|ico|bmp|pdf|zip|rar|7z|gz|css|js|mp4|webm|ogg|mp3|wav|txt|xml|csv|docx?|xlsx?|pptx?|woff2?|ttf|eot';

	private object $db;
	private object $config;
	private object $registry;
	private array $s = [];
	private string $base;
	private string $origin;
	private array $lastHit = [];
	private float $deadline = 0;
	private ?array $specCache = null;
	private int $pass = 0;

	public function __construct(\Opencart\System\Engine\Registry $registry) {
		$this->registry = $registry;
		$this->db = $registry->get('db');
		$this->config = $registry->get('config');

		// Read the settings straight from the table: the storefront loads only its own store's settings.
		$saved = [];

		foreach ($this->db->query("SELECT `key`, `value`, `serialized` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `code` = 'module_linkchecker'")->rows as $row) {
			$saved[$row['key']] = $row['serialized'] ? (json_decode($row['value'], true) ?: []) : $row['value'];
		}

		foreach (self::DEFAULTS as $key => $value) {
			$this->s[$key] = array_key_exists('module_linkchecker_' . $key, $saved) ? $saved['module_linkchecker_' . $key] : $value;
		}

		$this->base = defined('HTTP_CATALOG') ? HTTP_CATALOG : HTTP_SERVER;
		$this->origin = $this->originOf($this->base);
	}

	public function get(string $key): mixed {
		return $this->s[$key] ?? null;
	}

	public function base(): string {
		return $this->base;
	}

	// ------------------------------------------------------------------ sources

	/**
	 * Every place links are read from. group = the "Look for links in" setting, entity = the id used by the
	 * admin edit form, format = how the column is parsed (html, text, url or image path).
	 */
	public function specs(): array {
		if ($this->specCache !== null) {
			return $this->specCache;
		}

		$p = DB_PREFIX;
		$lang = (int)$this->config->get('config_language_id');
		$name = fn(string $table, string $key, string $column = 'name') => "(SELECT d.`" . $column . "` FROM `" . $p . $table . "` d WHERE d.`" . $key . "` = t.`" . $key . "` ORDER BY d.`language_id` = '" . $lang . "' DESC LIMIT 1)";

		$specs = [
			'product'            => ['group' => 'product', 'table' => 'product_description', 'id' => 'product_id', 'lang' => true, 'col' => 'description', 'format' => 'html', 'name' => 't.`name`', 'status' => "(SELECT s.`status` FROM `" . $p . "product` s WHERE s.`product_id` = t.`product_id`)"],
			'product_image'      => ['group' => 'product', 'table' => 'product', 'id' => 'product_id', 'col' => 'image', 'format' => 'image', 'name' => $name('product_description', 'product_id'), 'status' => 't.`status`'],
			'product_images'     => ['group' => 'product', 'table' => 'product_image', 'id' => 'product_image_id', 'entity' => 'product_id', 'col' => 'image', 'format' => 'image', 'name' => $name('product_description', 'product_id'), 'status' => "(SELECT s.`status` FROM `" . $p . "product` s WHERE s.`product_id` = t.`product_id`)"],
			'category'           => ['group' => 'category', 'table' => 'category_description', 'id' => 'category_id', 'lang' => true, 'col' => 'description', 'format' => 'html', 'name' => 't.`name`', 'status' => "(SELECT s.`status` FROM `" . $p . "category` s WHERE s.`category_id` = t.`category_id`)"],
			'category_image'     => ['group' => 'category', 'table' => 'category', 'id' => 'category_id', 'col' => 'image', 'format' => 'image', 'name' => $name('category_description', 'category_id'), 'status' => 't.`status`'],
			'information'        => ['group' => 'information', 'table' => 'information_description', 'id' => 'information_id', 'lang' => true, 'col' => 'description', 'format' => 'html', 'name' => 't.`title`', 'status' => "(SELECT s.`status` FROM `" . $p . "information` s WHERE s.`information_id` = t.`information_id`)"],
			'article'            => ['group' => 'article', 'table' => 'article_description', 'id' => 'article_id', 'lang' => true, 'col' => 'description', 'format' => 'html', 'name' => 't.`name`', 'status' => "(SELECT s.`status` FROM `" . $p . "article` s WHERE s.`article_id` = t.`article_id`)"],
			'topic'              => ['group' => 'topic', 'table' => 'topic_description', 'id' => 'topic_id', 'lang' => true, 'col' => 'description', 'format' => 'html', 'name' => 't.`name`', 'status' => "(SELECT s.`status` FROM `" . $p . "topic` s WHERE s.`topic_id` = t.`topic_id`)"],
			'review'             => ['group' => 'review', 'table' => 'review', 'id' => 'review_id', 'col' => 'text', 'format' => 'text', 'name' => "CONCAT(t.`author`, ' · ', IFNULL(" . $name('product_description', 'product_id') . ", ''))", 'status' => 't.`status`'],
			'comment'            => ['group' => 'comment', 'table' => 'article_comment', 'id' => 'article_comment_id', 'entity' => 'article_id', 'col' => 'comment', 'format' => 'text', 'name' => "CONCAT(t.`author`, ' · ', IFNULL(" . $name('article_description', 'article_id') . ", ''))", 'status' => 't.`status`'],
			'banner_link'        => ['group' => 'banner', 'table' => 'banner_image', 'id' => 'banner_image_id', 'entity' => 'banner_id', 'col' => 'link', 'format' => 'url', 'name' => "CONCAT((SELECT b.`name` FROM `" . $p . "banner` b WHERE b.`banner_id` = t.`banner_id`), ' · ', t.`title`)", 'status' => "(SELECT b.`status` FROM `" . $p . "banner` b WHERE b.`banner_id` = t.`banner_id`)"],
			'banner_image'       => ['group' => 'banner', 'table' => 'banner_image', 'id' => 'banner_image_id', 'entity' => 'banner_id', 'col' => 'image', 'format' => 'image', 'name' => "CONCAT((SELECT b.`name` FROM `" . $p . "banner` b WHERE b.`banner_id` = t.`banner_id`), ' · ', t.`title`)", 'status' => "(SELECT b.`status` FROM `" . $p . "banner` b WHERE b.`banner_id` = t.`banner_id`)"],
			'manufacturer_image' => ['group' => 'manufacturer', 'table' => 'manufacturer', 'id' => 'manufacturer_id', 'col' => 'image', 'format' => 'image', 'name' => 't.`name`', 'status' => '1'],
			'module'             => ['group' => 'module', 'table' => 'module', 'id' => 'module_id', 'format' => 'html', 'special' => 'module']
		];

		// OpenCart 4.0 has no CMS tables: drop sources whose table doesn't exist.
		$tables = array_map('current', $this->db->query("SHOW TABLES LIKE '" . $this->db->escape(str_replace('_', '\_', DB_PREFIX)) . "%'")->rows);

		foreach ($specs as $key => $spec) {
			if (!in_array(DB_PREFIX . $spec['table'], $tables)) {
				unset($specs[$key]);
			}
		}

		return $this->specCache = $specs;
	}

	/** Specs that are switched on in "Look for links in". */
	private function activeSpecs(): array {
		$groups = (array)$this->s['sources'];

		return array_filter($this->specs(), fn($spec) => in_array($spec['group'], $groups));
	}

	/**
	 * Rows of one spec. $entity limits it to one product, category, article...
	 */
	private function rows(string $key, int $offset, int $limit, ?int $entity = null): array {
		$spec = $this->specs()[$key];

		if (($spec['special'] ?? '') == 'module') {
			return $this->moduleRows($offset, $limit, $entity);
		}

		$entityCol = $spec['entity'] ?? $spec['id'];

		$sql = "SELECT t.`" . $spec['id'] . "` AS row_id, " . (!empty($spec['lang']) ? "t.`language_id`" : "0") . " AS language_id, t.`" . $entityCol . "` AS entity_id, " . $spec['name'] . " AS name, t.`" . $spec['col'] . "` AS content, " . $spec['status'] . " AS status FROM `" . DB_PREFIX . $spec['table'] . "` t";

		if ($entity !== null) {
			$sql .= " WHERE t.`" . $entityCol . "` = '" . (int)$entity . "'";
		}

		$sql .= " ORDER BY t.`" . $spec['id'] . "`" . (!empty($spec['lang']) ? ", t.`language_id`" : "") . " LIMIT " . (int)$offset . "," . (int)$limit;

		return $this->db->query($sql)->rows;
	}

	/** HTML modules keep their content per language inside the module's JSON settings. */
	private function moduleRows(int $offset, int $limit, ?int $entity): array {
		$sql = "SELECT `module_id`, `name`, `setting` FROM `" . DB_PREFIX . "module` WHERE `code` = 'opencart.html'";

		if ($entity !== null) {
			$sql .= " AND `module_id` = '" . (int)$entity . "'";
		}

		$rows = [];

		foreach ($this->db->query($sql . " ORDER BY `module_id` LIMIT " . (int)$offset . "," . (int)$limit)->rows as $module) {
			$setting = json_decode($module['setting'], true) ?: [];

			foreach ((array)($setting['module_description'] ?? []) as $language_id => $description) {
				$rows[] = ['row_id' => $module['module_id'], 'language_id' => (int)$language_id, 'entity_id' => $module['module_id'], 'name' => $module['name'], 'content' => (string)($description['description'] ?? ''), 'status' => (int)($setting['status'] ?? 0)];
			}
		}

		return $rows;
	}

	// ------------------------------------------------------------------ parsing

	/**
	 * Links in one item: [type, tag, raw (as written), url (absolute), text].
	 */
	public function extract(string $content, string $format): array {
		$content = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$types = (array)$this->s['types'];
		$found = [];

		if ($format == 'url' || $format == 'image') {
			$raw = trim($content);

			if ($raw !== '' && in_array($format == 'url' ? 'link' : 'image', $types)) {
				$found[] = ['type' => $format == 'url' ? 'link' : 'image', 'tag' => $format, 'raw' => $raw, 'text' => ''];
			}
		} elseif ($format == 'html') {
			if (in_array('link', $types) && preg_match_all('~<a\b([^>]*)>(.*?)</a\s*>~is', $content, $matches, PREG_SET_ORDER)) {
				foreach ($matches as $m) {
					$raw = $this->attr($m[1], 'href');

					if ($raw !== null) {
						$text = $this->plain($m[2]);

						if ($text === '' && preg_match('~<img\b[^>]*>~i', $m[2], $img)) {
							$text = '[' . ($this->attr($img[0], 'alt') ?: 'image') . ']';
						}

						$found[] = ['type' => 'link', 'tag' => 'a', 'raw' => $raw, 'text' => $text];
					}
				}
			}

			if (in_array('image', $types) && preg_match_all('~<img\b([^>]*)>~is', $content, $matches, PREG_SET_ORDER)) {
				foreach ($matches as $m) {
					$raw = $this->attr($m[1], 'src');

					if ($raw !== null) {
						$found[] = ['type' => 'image', 'tag' => 'img', 'raw' => $raw, 'text' => $this->plain((string)$this->attr($m[1], 'alt'))];
					}
				}
			}

			if (in_array('embed', $types) && preg_match_all('~<(iframe|embed|video|audio|source)\b([^>]*)>~is', $content, $matches, PREG_SET_ORDER)) {
				foreach ($matches as $m) {
					$raw = $this->attr($m[2], 'src');

					if ($raw !== null) {
						$found[] = ['type' => 'embed', 'tag' => strtolower($m[1]), 'raw' => $raw, 'text' => $this->plain((string)$this->attr($m[2], 'title'))];
					}
				}
			}
		}

		// Plain-text URLs: always for reviews and comments, optional for HTML.
		if (in_array('link', $types) && ($format == 'text' || ($format == 'html' && in_array('text', $types)))) {
			$text = $format == 'html' ? preg_replace('~<a\b.*?</a\s*>~is', ' ', $content) : $content;
			$text = $format == 'html' ? html_entity_decode(strip_tags(preg_replace('~<[^>]+>~', ' $0 ', $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8') : $text;

			if (preg_match_all('~\bhttps?://[^\s<>"\'\]\[]+~i', $text, $matches)) {
				foreach ($matches[0] as $raw) {
					$raw = rtrim($raw, '.,;:!?)');
					$found[] = ['type' => 'link', 'tag' => 'text', 'raw' => $raw, 'text' => ''];
				}
			}
		}

		$links = [];

		foreach ($found as $link) {
			$url = $link['tag'] == 'image' ? $this->imageUrl($link['raw']) : $this->normalize($link['raw']);

			if ($url === null || $this->excluded($url)) {
				continue;
			}

			$internal = $this->isInternal($url);

			if (($internal && !$this->s['internal']) || (!$internal && !$this->s['external'])) {
				continue;
			}

			$links[] = $link + ['url' => $url, 'internal' => (int)$internal];
		}

		return $links;
	}

	private function attr(string $attributes, string $name): ?string {
		if (!preg_match('~(?:^|\s)' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))~i', $attributes, $m)) {
			return null;
		}

		if (isset($m[3]) && $m[3] !== '') {
			return $m[3];
		}

		return (isset($m[2]) && $m[2] !== '') ? $m[2] : $m[1];
	}

	private function plain(string $html): string {
		$text = trim(preg_replace('~\s+~u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

		return mb_substr($text, 0, 250);
	}

	/**
	 * Absolute http(s) URL for a link as written, or null for links that aren't checked (mailto:, tel:, #top...).
	 */
	public function normalize(string $raw, ?string $base = null): ?string {
		$url = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

		if ($url === '' || $url[0] == '#' || str_contains($url, '{{') || str_contains($url, '{%')) {
			return null;
		}

		if (preg_match('~^[a-z][a-z0-9+.\-]*:~i', $url) && !preg_match('~^https?://~i', $url)) {
			return null;
		}

		$base = $base ?: $this->base;

		if (str_starts_with($url, '//')) {
			$url = parse_url($base, PHP_URL_SCHEME) . ':' . $url;
		} elseif (!preg_match('~^https?://~i', $url)) {
			$url = $this->resolve($base, $url);
		}

		$url = preg_replace('~#.*$~s', '', $url);
		$url = str_replace(' ', '%20', $url);

		$host = parse_url($url, PHP_URL_HOST);

		if (!$host) {
			return null;
		}

		// Lower-case scheme and host so http://Example.com and http://example.com are one link.
		return preg_replace_callback('~^(https?://)([^/?#]+)~i', fn($m) => strtolower($m[1] . $m[2]), $url);
	}

	/** Image paths as stored by OpenCart (catalog/demo/x.jpg) become URLs under /image/. */
	private function imageUrl(string $path): ?string {
		if (preg_match('~^(https?:)?//~i', $path)) {
			return $this->normalize($path);
		}

		$path = ltrim($path, '/');

		if ($path === '') {
			return null;
		}

		return $this->origin . rtrim((string)parse_url($this->base, PHP_URL_PATH), '/') . '/image/' . implode('/', array_map('rawurlencode', explode('/', $path)));
	}

	public function resolve(string $base, string $relative): string {
		$origin = $this->originOf($base);

		if ($relative[0] == '/') {
			return $origin . $this->removeDots($relative);
		}

		$path = (string)parse_url($base, PHP_URL_PATH);

		if ($relative[0] == '?') {
			return $origin . ($path ?: '/') . $relative;
		}

		$dir = substr($path, 0, (int)strrpos($path, '/') + 1) ?: '/';

		return $origin . $this->removeDots($dir . $relative);
	}

	private function removeDots(string $path): string {
		$query = '';

		if (($pos = strpos($path, '?')) !== false) {
			$query = substr($path, $pos);
			$path = substr($path, 0, $pos);
		}

		$out = [];

		foreach (explode('/', $path) as $segment) {
			if ($segment == '..') {
				array_pop($out);
			} elseif ($segment != '.') {
				$out[] = $segment;
			}
		}

		$result = implode('/', $out);

		return ($result === '' || $result[0] != '/' ? '/' . ltrim($result, '/') : $result) . $query;
	}

	private function originOf(string $url): string {
		$parts = parse_url($url);

		return strtolower(($parts['scheme'] ?? 'http') . '://' . ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : ''));
	}

	public function isInternal(string $url): bool {
		$strip = fn($origin) => preg_replace('~^(https?://)www\.~', '$1', preg_replace('~^https?://~', '', $origin));

		return $strip($this->originOf($url)) === $strip($this->origin);
	}

	/** "Exclusion list": one entry per line, matched anywhere in the URL; * matches anything. */
	public function excluded(string $url): bool {
		foreach (preg_split('~\R~', (string)$this->s['exclude']) as $pattern) {
			$pattern = trim($pattern);

			if ($pattern === '') {
				continue;
			}

			if (str_contains($pattern, '*')) {
				if (preg_match('~' . str_replace('\*', '.*', preg_quote($pattern, '~')) . '~i', $url)) {
					return true;
				}
			} elseif (stripos($url, $pattern) !== false) {
				return true;
			}
		}

		return false;
	}

	// ------------------------------------------------------------------ storing what was found

	/** Settings that change what is extracted, so changing them re-parses every item. */
	private function settingsHash(): string {
		return md5(json_encode([$this->s['types'], $this->s['internal'], $this->s['external'], $this->s['exclude'], $this->s['enabled_only'], $this->base]));
	}

	private function syncItem(string $key, array $row): void {
		$spec = $this->specs()[$key];
		$enabled = !$this->s['enabled_only'] || (int)$row['status'];
		$hash = md5($this->settingsHash() . '|' . $row['content'] . '|' . (int)$enabled . '|' . $row['name']);
		$where = "`spec` = '" . $this->db->escape($key) . "' AND `row_id` = '" . (int)$row['row_id'] . "' AND `language_id` = '" . (int)$row['language_id'] . "'";

		$existing = $this->db->query("SELECT `hash` FROM `" . DB_PREFIX . "linkchecker_source` WHERE " . $where)->row;

		if ($existing && $existing['hash'] === $hash) {
			$this->db->query("UPDATE `" . DB_PREFIX . "linkchecker_source` SET `pass` = '" . $this->pass . "' WHERE " . $where);

			return;
		}

		$this->db->query("DELETE FROM `" . DB_PREFIX . "linkchecker_instance` WHERE " . $where);

		if ($enabled) {
			foreach ($this->extract((string)$row['content'], $spec['format']) as $link) {
				$link_id = $this->linkId($link['url'], $link['internal']);

				$this->db->query("INSERT INTO `" . DB_PREFIX . "linkchecker_instance` SET `link_id` = '" . $link_id . "', `spec` = '" . $this->db->escape($key) . "', `grp` = '" . $this->db->escape($spec['group']) . "', `row_id` = '" . (int)$row['row_id'] . "', `language_id` = '" . (int)$row['language_id'] . "', `entity_id` = '" . (int)$row['entity_id'] . "', `link_type` = '" . $this->db->escape($link['type']) . "', `tag` = '" . $this->db->escape($link['tag']) . "', `raw` = '" . $this->db->escape($link['raw']) . "', `text` = '" . $this->db->escape($link['text']) . "', `source_name` = '" . $this->db->escape(mb_substr(html_entity_decode((string)$row['name'], ENT_QUOTES, 'UTF-8'), 0, 250)) . "'");
			}
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "linkchecker_source` SET `spec` = '" . $this->db->escape($key) . "', `row_id` = '" . (int)$row['row_id'] . "', `language_id` = '" . (int)$row['language_id'] . "', `hash` = '" . $hash . "', `pass` = '" . $this->pass . "' ON DUPLICATE KEY UPDATE `hash` = VALUES(`hash`), `pass` = VALUES(`pass`)");
	}

	private function linkId(string $url, int $internal): int {
		$hash = sha1($url);

		$query = $this->db->query("SELECT `link_id` FROM `" . DB_PREFIX . "linkchecker_link` WHERE `url_hash` = '" . $hash . "'");

		if ($query->num_rows) {
			return (int)$query->row['link_id'];
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "linkchecker_link` SET `url` = '" . $this->db->escape($url) . "', `url_hash` = '" . $hash . "', `internal` = '" . $internal . "', `status` = 'pending', `message` = '', `final_url` = '', `log` = '[]', `next_check` = NOW(), `date_added` = NOW()");

		return (int)$this->db->getLastId();
	}

	public function cleanOrphans(): void {
		$this->db->query("DELETE l FROM `" . DB_PREFIX . "linkchecker_link` l LEFT JOIN `" . DB_PREFIX . "linkchecker_instance` i ON (i.`link_id` = l.`link_id`) WHERE i.`instance_id` IS NULL");
	}

	/**
	 * Re-read everything that belongs to one product, category, article... right after it is saved or deleted.
	 */
	public function reparseEntity(string $group, int $entity_id): void {
		$this->pass = (int)$this->state('pass');

		foreach ($this->specs() as $key => $spec) {
			if ($spec['group'] != $group) {
				continue;
			}

			$rows = isset($this->activeSpecs()[$key]) ? $this->rows($key, 0, 1000, $entity_id) : [];
			$keep = [];

			foreach ($rows as $row) {
				$this->syncItem($key, $row);
				$keep[] = (int)$row['row_id'] . '-' . (int)$row['language_id'];
			}

			// Rows of this entity that are gone (deleted product, removed image, language removed).
			foreach ($this->db->query("SELECT DISTINCT `row_id`, `language_id` FROM `" . DB_PREFIX . "linkchecker_instance` WHERE `spec` = '" . $this->db->escape($key) . "' AND `entity_id` = '" . (int)$entity_id . "'")->rows as $old) {
				if (!in_array((int)$old['row_id'] . '-' . (int)$old['language_id'], $keep)) {
					$where = "`spec` = '" . $this->db->escape($key) . "' AND `row_id` = '" . (int)$old['row_id'] . "' AND `language_id` = '" . (int)$old['language_id'] . "'";

					$this->db->query("DELETE FROM `" . DB_PREFIX . "linkchecker_instance` WHERE " . $where);
					$this->db->query("DELETE FROM `" . DB_PREFIX . "linkchecker_source` WHERE " . $where);
				}
			}
		}

		$this->cleanOrphans();
	}

	// ------------------------------------------------------------------ the run

	/**
	 * One unit of work: continue the scan of all items, then check links that are due, then email.
	 * Runs at most $seconds and never twice at the same time.
	 */
	public function run(int $seconds): array {
		$lock = $this->db->escape(substr(DB_DATABASE . '.' . DB_PREFIX . 'linkchecker', 0, 64));

		if (!(int)$this->db->query("SELECT GET_LOCK('" . $lock . "', 0) AS l")->row['l']) {
			return ['busy' => 1] + $this->summary();
		}

		@set_time_limit($seconds + 60);
		ignore_user_abort(true);

		$start = microtime(true);
		$this->deadline = $start + $seconds;

		$parsed = $this->parseStep($start + $seconds * 0.6);
		$checked = $this->checkStep();
		$emailed = $this->notify();

		$this->setState('last_run', date('Y-m-d H:i:s'));

		$this->db->query("SELECT RELEASE_LOCK('" . $lock . "')");

		return ['parsed' => $parsed, 'checked' => $checked, 'emailed' => $emailed] + $this->summary();
	}

	private function parseStep(float $until): int {
		$pass = (int)$this->state('pass');
		$spec_index = (int)$this->state('spec_index');
		$offset = (int)$this->state('offset');
		$finished = (string)$this->state('pass_finished');

		// A full pass catches edits made outside the admin forms (imports, SQL). Start one a day, or when settings change.
		if ($finished !== '' && $this->state('settings_hash') === $this->settingsHash() . md5(json_encode($this->s['sources'])) && strtotime($finished) > time() - 86400) {
			return 0;
		}

		if ($finished !== '' || !$pass) {
			$pass++;
			$spec_index = 0;
			$offset = 0;

			$this->setState('pass', $pass);
			$this->setState('pass_finished', '');
			$this->setState('pass_started', date('Y-m-d H:i:s'));
		}

		$this->pass = $pass;
		$keys = array_keys($this->activeSpecs());
		$count = 0;

		while (microtime(true) < $until) {
			if ($spec_index >= count($keys)) {
				// Items not seen in this pass were deleted (or their source was switched off).
				$this->db->query("DELETE i FROM `" . DB_PREFIX . "linkchecker_instance` i JOIN `" . DB_PREFIX . "linkchecker_source` s ON (s.`spec` = i.`spec` AND s.`row_id` = i.`row_id` AND s.`language_id` = i.`language_id`) WHERE s.`pass` < '" . $pass . "'");
				$this->db->query("DELETE FROM `" . DB_PREFIX . "linkchecker_source` WHERE `pass` < '" . $pass . "'");
				$this->db->query("DELETE i FROM `" . DB_PREFIX . "linkchecker_instance` i LEFT JOIN `" . DB_PREFIX . "linkchecker_source` s ON (s.`spec` = i.`spec` AND s.`row_id` = i.`row_id` AND s.`language_id` = i.`language_id`) WHERE s.`spec` IS NULL");
				$this->cleanOrphans();

				$this->setState('pass_finished', date('Y-m-d H:i:s'));
				$this->setState('settings_hash', $this->settingsHash() . md5(json_encode($this->s['sources'])));

				break;
			}

			$rows = $this->rows($keys[$spec_index], $offset, 100);

			foreach ($rows as $row) {
				$this->syncItem($keys[$spec_index], $row);
				$count++;
			}

			// HTML modules return one row per language: count modules, not rows.
			$fetched = !empty($this->specs()[$keys[$spec_index]]['special']) ? count(array_unique(array_column($rows, 'row_id'))) : count($rows);

			if ($fetched < 100) {
				$spec_index++;
				$offset = 0;
			} else {
				$offset += 100;
			}
		}

		$this->setState('spec_index', $spec_index);
		$this->setState('offset', $offset);

		return $count;
	}

	private function checkStep(): int {
		$count = 0;

		while (microtime(true) < $this->deadline - 1) {
			$rows = $this->db->query("SELECT * FROM `" . DB_PREFIX . "linkchecker_link` WHERE `next_check` <= NOW() ORDER BY `status` = 'pending' DESC, `next_check` ASC LIMIT 10")->rows;

			if (!$rows) {
				break;
			}

			foreach ($rows as $row) {
				if (microtime(true) >= $this->deadline - 1) {
					break 2;
				}

				$this->checkLink($row);
				$count++;
			}
		}

		return $count;
	}

	public function summary(): array {
		$counts = ['all' => 0, 'broken' => 0, 'warning' => 0, 'redirect' => 0, 'ok' => 0, 'pending' => 0, 'dismissed' => 0];

		foreach ($this->db->query("SELECT `status`, `dismissed`, COUNT(*) AS total FROM `" . DB_PREFIX . "linkchecker_link` GROUP BY `status`, `dismissed`")->rows as $row) {
			$counts['all'] += $row['total'];

			if ($row['dismissed']) {
				$counts['dismissed'] += $row['total'];
			} elseif (isset($counts[$row['status']])) {
				$counts[$row['status']] += $row['total'];
			}
		}

		$counts['due'] = (int)$this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "linkchecker_link` WHERE `next_check` <= NOW()")->row['total'];
		$counts['scanning'] = (int)((string)$this->state('pass_finished') === '');
		$counts['last_run'] = (string)$this->state('last_run');

		return $counts;
	}

	// ------------------------------------------------------------------ checking one link

	public function checkLinkById(int $link_id): array {
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "linkchecker_link` WHERE `link_id` = '" . $link_id . "'")->row;

		if (!$row) {
			return [];
		}

		$this->deadline = microtime(true) + (int)$this->s['timeout'] * 3;
		$this->checkLink($row);

		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "linkchecker_link` WHERE `link_id` = '" . $link_id . "'")->row;
	}

	private function checkLink(array $row): void {
		$result = $this->checkUrl($row['url']);

		$failures = (int)$row['failure_count'];
		$status = $result['status'];
		$interval = max(1, (int)$this->s['interval']);
		$next = $interval;

		if ($status == 'ok' || $status == 'redirect') {
			$failures = 0;
		} elseif ($status == 'fail') {
			// Temporary problems (timeouts, server errors) are warnings until they repeat.
			$failures++;
			$status = (!$this->s['warnings'] || $failures >= max(1, (int)$this->s['threshold'])) ? 'broken' : 'warning';
			$next = $status == 'warning' ? max(1, (int)$this->s['retry']) : $interval;
		} elseif ($status == 'warning') {
			$failures++;
			$status = $this->s['warnings'] ? 'warning' : 'broken';
		} else {
			$failures++;
		}

		$false_positive = (int)$row['false_positive'];

		// "Not broken": the owner said this link works, so failures don't make it broken again.
		if ($false_positive && ($status == 'broken' || $status == 'warning')) {
			$status = 'ok';
		} elseif ($status == 'ok') {
			$false_positive = 0;
		}

		$log = json_decode((string)$row['log'], true) ?: [];

		array_unshift($log, ['date' => date('Y-m-d H:i:s'), 'code' => $result['code'], 'message' => $result['message'], 'time' => $result['time']]);

		$notified = ($status == 'broken' && $row['status'] != 'broken') ? 0 : ($status == 'broken' ? (int)$row['notified'] : 1);

		$this->db->query("UPDATE `" . DB_PREFIX . "linkchecker_link` SET
			`status` = '" . $this->db->escape($status) . "',
			`http_code` = '" . (int)$result['code'] . "',
			`message` = '" . $this->db->escape(mb_substr($result['message'], 0, 250)) . "',
			`final_url` = '" . $this->db->escape($result['final']) . "',
			`redirects` = '" . (int)$result['hops'] . "',
			`response_time` = '" . (float)$result['time'] . "',
			`failure_count` = '" . $failures . "',
			`first_failure` = " . ($failures ? ($row['first_failure'] ? "`first_failure`" : "NOW()") : "NULL") . ",
			`last_success` = " . ($result['status'] == 'ok' || $result['status'] == 'redirect' ? "NOW()" : "`last_success`") . ",
			`last_checked` = NOW(),
			`next_check` = DATE_ADD(NOW(), INTERVAL " . (int)$next . " HOUR),
			`false_positive` = '" . $false_positive . "',
			`notified` = '" . $notified . "',
			`log` = '" . $this->db->escape(json_encode(array_slice($log, 0, 5))) . "'
			WHERE `link_id` = '" . (int)$row['link_id'] . "'");
	}

	/**
	 * status: ok, redirect, broken (definite), warning (likely blocked, not escalated) or fail (temporary).
	 */
	public function checkUrl(string $url): array {
		$start = microtime(true);
		$result = ['status' => 'fail', 'code' => 0, 'message' => '', 'final' => '', 'hops' => 0];

		$internal = $this->isInternal($url);

		if ($internal && ($file = $this->localFile($url)) !== null) {
			// The store's own static files are checked on disk: faster, and works when the server can't reach its own domain.
			$result = $file ? ['status' => 'ok', 'code' => 200, 'message' => 'File exists on the server', 'final' => '', 'hops' => 0] : ['status' => 'broken', 'code' => 404, 'message' => 'File not found on the server', 'final' => '', 'hops' => 0];
		} elseif ($this->s['youtube'] && ($video = $this->youtubeId($url)) !== null) {
			$response = $this->request('https://www.youtube.com/oembed?format=json&url=' . rawurlencode('https://www.youtube.com/watch?v=' . $video), 'GET');

			if ($response['code'] == 200) {
				$result = ['status' => 'ok', 'code' => 200, 'message' => 'YouTube video is available', 'final' => '', 'hops' => 0];
			} elseif ($response['code'] == 401 || $response['code'] == 403) {
				$result = ['status' => 'warning', 'code' => $response['code'], 'message' => 'YouTube video is private or can\'t be embedded', 'final' => '', 'hops' => 0];
			} elseif ($response['code'] == 400 || $response['code'] == 404) {
				$result = ['status' => 'broken', 'code' => 404, 'message' => 'YouTube video not found (removed or never existed)', 'final' => '', 'hops' => 0];
			} else {
				$result = $this->classify($response) + ['final' => '', 'hops' => 0];
			}
		} else {
			$response = $this->fetch($url);
			$result = $this->classify($response) + ['final' => $response['hops'] ? $response['final'] : '', 'hops' => $response['hops']];
		}

		$result['time'] = round(microtime(true) - $start, 3);

		return $result;
	}

	private function localFile(string $url): ?bool {
		$path = rawurldecode((string)parse_url($url, PHP_URL_PATH));
		$basePath = rtrim((string)parse_url($this->base, PHP_URL_PATH), '/') . '/';

		if (parse_url($url, PHP_URL_QUERY) || !preg_match('~\.(' . self::STATIC . ')$~i', $path) || !str_starts_with($path, $basePath)) {
			return null;
		}

		$root = realpath(DIR_OPENCART);
		$file = DIR_OPENCART . substr($path, strlen($basePath));
		$real = realpath($file);

		if ($real === false) {
			return false;
		}

		return str_starts_with($real, $root) && is_file($real);
	}

	private function youtubeId(string $url): ?string {
		if (preg_match('~^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtube-nocookie\.com/embed/|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $m)) {
			return $m[1];
		}

		return null;
	}

	private function classify(array $r): array {
		if (!empty($r['blocked'])) {
			return ['status' => 'warning', 'code' => 0, 'message' => 'Not checked: the address points to a private network'];
		}

		if (!empty($r['too_many'])) {
			return ['status' => 'fail', 'code' => $r['code'], 'message' => 'Too many redirects'];
		}

		if ($r['errno']) {
			$messages = [
				6  => 'Server not found (DNS lookup failed)',
				7  => 'Connection refused',
				28 => 'Timed out after ' . (int)$this->s['timeout'] . ' seconds',
				35 => 'SSL connection error',
				52 => 'The server sent an empty reply',
				56 => 'The connection was reset',
				60 => 'SSL certificate problem'
			];

			return ['status' => 'fail', 'code' => 0, 'message' => ($messages[$r['errno']] ?? 'Connection error') . ($r['error'] && !isset($messages[$r['errno']]) ? ': ' . $r['error'] : '')];
		}

		$code = (int)$r['code'];

		if ($code >= 200 && $code < 300) {
			return ['status' => $r['hops'] ? 'redirect' : 'ok', 'code' => $code, 'message' => $r['hops'] ? 'Redirects to another URL' : 'OK'];
		}

		if (in_array($code, [401, 403, 429, 999])) {
			return ['status' => 'warning', 'code' => $code, 'message' => 'The server refused the checker (' . $code . '). Open the link in a browser to confirm'];
		}

		if ($code == 408 || $code >= 500 || $code < 200 || ($code >= 300 && $code < 400)) {
			return ['status' => 'fail', 'code' => $code, 'message' => $code >= 500 ? 'Server error' : 'Unexpected response'];
		}

		$names = [400 => 'Bad request', 404 => 'Not found', 410 => 'Gone (removed permanently)'];

		return ['status' => 'broken', 'code' => $code, 'message' => $names[$code] ?? 'Client error'];
	}

	/** Follows up to 5 redirects by hand, so every hop goes through the private-network check. */
	private function fetch(string $url): array {
		$current = $url;
		$hops = 0;

		while (true) {
			$response = $this->request($current, 'HEAD');

			// Plenty of servers answer HEAD with 403, 404, 405 or nothing at all: ask again with GET.
			if (empty($response['blocked']) && !in_array($response['errno'], [6, 7, 28]) && ($response['errno'] || $response['code'] >= 400 || $response['code'] == 0)) {
				$response = $this->request($current, 'GET');
			}

			if (empty($response['blocked']) && !$response['errno'] && $response['code'] >= 300 && $response['code'] < 400 && $response['location'] !== '') {
				if (++$hops > 5) {
					return $response + ['hops' => $hops, 'final' => $current, 'too_many' => 1];
				}

				$current = $this->normalize($response['location'], $current) ?? $current;

				continue;
			}

			return $response + ['hops' => $hops, 'final' => $current];
		}
	}

	private function request(string $url, string $method): array {
		$parts = parse_url($url);
		$host = strtolower($parts['host'] ?? '');
		$port = (int)($parts['port'] ?? (($parts['scheme'] ?? 'http') == 'https' ? 443 : 80));
		$headers = ['Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', 'Accept-Language: en-US,en;q=0.8'];
		$resolve = [];
		$fetch = $url;

		if ($this->isInternal($url)) {
			// "Fetch internal links through": for servers that can't reach their own public address (Docker, some proxies).
			if (trim((string)$this->s['internal_base']) !== '') {
				$fetch = rtrim(trim((string)$this->s['internal_base']), '/') . substr($url, strlen($this->originOf($url)));
				$headers[] = 'Host: ' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '');
			}
		} else {
			$ips = $this->lookup($host);

			if (!$ips) {
				return ['code' => 0, 'errno' => 6, 'error' => '', 'location' => ''];
			}

			foreach ($ips as $ip) {
				if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
					return ['code' => 0, 'errno' => 0, 'error' => '', 'location' => '', 'blocked' => 1];
				}
			}

			// Connect to the address that was checked (no second DNS lookup that could return something else).
			if (!filter_var($host, FILTER_VALIDATE_IP)) {
				$resolve[] = $host . ':' . $port . ':' . (str_contains($ips[0], ':') ? '[' . $ips[0] . ']' : $ips[0]);
			}
		}

		// Don't hammer one site: wait between requests to the same host.
		$wait = (int)$this->s['delay'] / 1000 - (microtime(true) - ($this->lastHit[$host] ?? 0));

		if ($wait > 0) {
			usleep((int)($wait * 1000000));
		}

		$this->lastHit[$host] = microtime(true);

		$location = '';
		$received = 0;
		$timeout = max(3, (int)$this->s['timeout']);

		$curl = curl_init();

		curl_setopt_array($curl, [
			CURLOPT_URL            => $fetch,
			CURLOPT_NOBODY         => $method == 'HEAD',
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
			CURLOPT_TIMEOUT        => $timeout,
			CURLOPT_USERAGENT      => (string)$this->s['user_agent'],
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_ENCODING       => '',
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
			CURLOPT_RESOLVE        => $resolve,
			CURLOPT_HEADERFUNCTION => function($curl, $line) use (&$location) {
				if (preg_match('~^Location:\s*(.+)$~i', trim($line), $m)) {
					$location = trim($m[1]);
				}

				return strlen($line);
			},
			// Only the status matters: stop reading the body after 64 KB.
			CURLOPT_WRITEFUNCTION  => function($curl, $data) use (&$received) {
				$received += strlen($data);

				return $received > 65536 ? 0 : strlen($data);
			}
		]);

		curl_exec($curl);

		$errno = curl_errno($curl);
		$error = curl_error($curl);
		$code = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

		curl_close($curl);

		// 23 = we stopped reading the body ourselves.
		if ($errno == 23 && $code) {
			$errno = 0;
		}

		return ['code' => $code, 'errno' => $errno, 'error' => $error, 'location' => $location];
	}

	private function lookup(string $host): array {
		if (filter_var($host, FILTER_VALIDATE_IP)) {
			return [$host];
		}

		$ips = gethostbynamel($host) ?: [];

		if (!$ips && function_exists('dns_get_record')) {
			foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
				$ips[] = $record['ipv6'];
			}
		}

		return $ips;
	}

	// ------------------------------------------------------------------ changing content

	/**
	 * Replaces a URL everywhere it appears ("Edit URL", "Fix redirect"). Returns how many places were changed.
	 */
	public function replaceUrl(int $link_id, string $new): int {
		return $this->changeInstances($link_id, function(string $format, string $content, array $instance) use ($new) {
			if ($format == 'url' || $format == 'image') {
				return $format == 'image' ? $this->imagePath($new) : $new;
			}

			$raw = $instance['raw'];
			$replacement = $format == 'html' && $instance['tag'] != 'text' ? htmlspecialchars($new, ENT_COMPAT, 'UTF-8') : $new;

			if ($format == 'text' || $instance['tag'] == 'text') {
				return str_replace($raw, $replacement, $content);
			}

			$quoted = '~(<(?:a|img|iframe|embed|video|audio|source)\b[^>]*?\s(?:href|src)\s*=\s*)(["\'])' . preg_quote($raw, '~') . '\2~i';
			$bare = '~(<(?:a|img|iframe|embed|video|audio|source)\b[^>]*?\s(?:href|src)\s*=\s*)' . preg_quote($raw, '~') . '(?=[\s>])~i';

			$content = preg_replace_callback($quoted, fn($m) => $m[1] . $m[2] . $replacement . $m[2], $content);

			return preg_replace_callback($bare, fn($m) => $m[1] . '"' . $replacement . '"', $content);
		});
	}

	/** "Unlink": keeps the link text and removes the link; removes images and embeds. */
	public function unlink(int $link_id): int {
		return $this->changeInstances($link_id, function(string $format, string $content, array $instance) {
			$raw = $instance['raw'];

			if ($format == 'url' || $format == 'image') {
				return '';
			}

			if ($format == 'text' || $instance['tag'] == 'text') {
				return str_replace($raw, '', $content);
			}

			$match = fn(string $attributes, string $name) => $this->attr($attributes, $name) === $raw;

			$content = preg_replace_callback('~<a\b([^>]*)>(.*?)</a\s*>~is', fn($m) => $match($m[1], 'href') ? $m[2] : $m[0], $content);
			$content = preg_replace_callback('~<(iframe|video|audio)\b([^>]*)>.*?</\1\s*>~is', fn($m) => $match($m[2], 'src') ? '' : $m[0], $content);

			return preg_replace_callback('~<(img|embed|source)\b([^>]*)/?>~is', fn($m) => $match($m[2], 'src') ? '' : $m[0], $content);
		});
	}

	/** An absolute URL of a store image becomes the path OpenCart stores (catalog/...). */
	private function imagePath(string $url): string {
		$prefix = $this->origin . rtrim((string)parse_url($this->base, PHP_URL_PATH), '/') . '/image/';
		$normal = $this->normalize($url);

		if ($normal !== null && str_starts_with($normal, $prefix)) {
			return rawurldecode(substr($normal, strlen($prefix)));
		}

		return ltrim($url, '/');
	}

	private function changeInstances(int $link_id, callable $change): int {
		$instances = $this->db->query("SELECT * FROM `" . DB_PREFIX . "linkchecker_instance` WHERE `link_id` = '" . $link_id . "' ORDER BY `spec`, `row_id`, `language_id`")->rows;
		$specs = $this->specs();
		$changed = 0;
		$entities = [];

		foreach ($instances as $instance) {
			if (!isset($specs[$instance['spec']])) {
				continue;
			}

			$spec = $specs[$instance['spec']];

			if (($spec['special'] ?? '') == 'module') {
				$changed += $this->changeModule($instance, $change);
			} else {
				$where = "`" . $spec['id'] . "` = '" . (int)$instance['row_id'] . "'" . (!empty($spec['lang']) ? " AND `language_id` = '" . (int)$instance['language_id'] . "'" : "");
				$row = $this->db->query("SELECT `" . $spec['col'] . "` AS content FROM `" . DB_PREFIX . $spec['table'] . "` WHERE " . $where)->row;

				if (!$row) {
					continue;
				}

				// OpenCart stores text HTML-encoded, as it arrives from forms.
				$decoded = html_entity_decode((string)$row['content'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
				$updated = $change($spec['format'], $decoded, $instance);

				if ($updated !== $decoded) {
					$this->db->query("UPDATE `" . DB_PREFIX . $spec['table'] . "` SET `" . $spec['col'] . "` = '" . $this->db->escape(htmlspecialchars($updated, ENT_COMPAT, 'UTF-8')) . "' WHERE " . $where);
					$changed++;
				}
			}

			$entities[$spec['group'] . ':' . $instance['entity_id']] = [$spec['group'], (int)$instance['entity_id']];
		}

		foreach ($entities as [$group, $entity_id]) {
			$this->reparseEntity($group, $entity_id);
		}

		// Product, category and information pages are cached by OpenCart.
		$cache = $this->registry->get('cache');

		if ($cache) {
			foreach (['product', 'category', 'information', 'manufacturer', 'article', 'topic'] as $key) {
				$cache->delete($key);
			}
		}

		return $changed;
	}

	private function changeModule(array $instance, callable $change): int {
		$module = $this->db->query("SELECT `setting` FROM `" . DB_PREFIX . "module` WHERE `module_id` = '" . (int)$instance['row_id'] . "'")->row;

		if (!$module) {
			return 0;
		}

		$setting = json_decode($module['setting'], true) ?: [];
		$language_id = (int)$instance['language_id'];

		if (!isset($setting['module_description'][$language_id]['description'])) {
			return 0;
		}

		$decoded = html_entity_decode((string)$setting['module_description'][$language_id]['description'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$updated = $change('html', $decoded, $instance);

		if ($updated === $decoded) {
			return 0;
		}

		$setting['module_description'][$language_id]['description'] = htmlspecialchars($updated, ENT_COMPAT, 'UTF-8');

		$this->db->query("UPDATE `" . DB_PREFIX . "module` SET `setting` = '" . $this->db->escape(json_encode($setting)) . "' WHERE `module_id` = '" . (int)$instance['row_id'] . "'");

		return 1;
	}

	// ------------------------------------------------------------------ email

	/** One email listing links that turned broken since the last email. */
	private function notify(): int {
		$to = trim((string)$this->s['email']) ?: (string)$this->config->get('config_email');

		if (!$this->s['notify'] || !$this->config->get('config_mail_engine') || !$to) {
			return 0;
		}

		$rows = $this->db->query("SELECT l.*, (SELECT i.`source_name` FROM `" . DB_PREFIX . "linkchecker_instance` i WHERE i.`link_id` = l.`link_id` LIMIT 1) AS source_name, (SELECT COUNT(*) FROM `" . DB_PREFIX . "linkchecker_instance` i WHERE i.`link_id` = l.`link_id`) AS places FROM `" . DB_PREFIX . "linkchecker_link` l WHERE l.`status` = 'broken' AND l.`notified` = '0' AND l.`dismissed` = '0' ORDER BY l.`link_id` LIMIT 100")->rows;

		if (!$rows) {
			return 0;
		}

		$store = html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8');
		$admin = (string)$this->state('admin_url');
		$e = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');

		$html = '<p>The Broken Link Checker on ' . $e($store) . ' found ' . count($rows) . ' new broken link' . (count($rows) == 1 ? '' : 's') . ':</p><table cellpadding="6" cellspacing="0" border="1" style="border-collapse:collapse;font-family:Arial,sans-serif;font-size:13px">';
		$html .= '<tr style="background:#f3f4f6"><th align="left">URL</th><th align="left">Status</th><th align="left">Found in</th></tr>';

		foreach ($rows as $row) {
			$html .= '<tr><td>' . $e($row['url']) . '</td><td>' . ($row['http_code'] ? (int)$row['http_code'] . ' ' : '') . $e($row['message']) . '</td><td>' . $e($row['source_name']) . ($row['places'] > 1 ? ' (+' . ($row['places'] - 1) . ' more)' : '') . '</td></tr>';
		}

		$html .= '</table>' . ($admin ? '<p><a href="' . $e($admin) . '">Fix them in the admin</a></p>' : '') . '<p style="color:#6b7280;font-size:12px">You get this email because broken link notifications are on in Extensions → Modules → Broken Link Checker.</p>';

		$mail = new \Opencart\System\Library\Mail($this->config->get('config_mail_engine'), [
			'parameter'     => $this->config->get('config_mail_parameter'),
			'smtp_hostname' => $this->config->get('config_mail_smtp_hostname'),
			'smtp_username' => $this->config->get('config_mail_smtp_username'),
			'smtp_password' => html_entity_decode((string)$this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8'),
			'smtp_port'     => $this->config->get('config_mail_smtp_port'),
			'smtp_timeout'  => $this->config->get('config_mail_smtp_timeout')
		]);

		$mail->setTo($to);
		$mail->setFrom((string)$this->config->get('config_email'));
		$mail->setSender($store);
		$mail->setSubject(sprintf('[%s] %d new broken link%s found', $store, count($rows), count($rows) == 1 ? '' : 's'));
		$mail->setHtml($html);

		try {
			$mail->send();
		} catch (\Throwable $e) {
			return 0;
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "linkchecker_link` SET `notified` = '1' WHERE `link_id` IN (" . implode(',', array_map('intval', array_column($rows, 'link_id'))) . ")");

		return count($rows);
	}

	// ------------------------------------------------------------------ state

	public function state(string $key): mixed {
		$query = $this->db->query("SELECT `value` FROM `" . DB_PREFIX . "linkchecker_state` WHERE `key` = '" . $this->db->escape($key) . "'");

		return $query->num_rows ? $query->row['value'] : '';
	}

	public function setState(string $key, mixed $value): void {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "linkchecker_state` SET `key` = '" . $this->db->escape($key) . "', `value` = '" . $this->db->escape((string)$value) . "' ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");
	}

	/** Restart the scan of all items on the next run (after settings change or "Rescan everything"). */
	public function restartScan(): void {
		$this->setState('pass_finished', date('Y-m-d H:i:s', 0));
	}
}
