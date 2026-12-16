<?php
namespace Opencart\Catalog\Controller\Extension\Customerphotos\Module;
/**
 * CustomerPhotos: layout widget, product page tab/standalone gallery, customer upload,
 * and custom tag gallery page.
 */
class Customerphotos extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/customerphotos/module/customerphotos';

	private function model(): object {
		$this->load->model($this->route);

		return $this->model_extension_customerphotos_module_customerphotos;
	}

	private function settings(): array {
		$store_id = (int)$this->config->get('config_store_id');
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_customerphotos', $store_id);
		if (!$saved && $store_id > 0) {
			$saved = $this->model_setting_setting->getSetting('module_customerphotos', 0);
		}

		$defaults = [
			'module_customerphotos_status'           => 0,
			'module_customerphotos_auto_approve'     => 0,
			'module_customerphotos_auto_tag_source'  => 'name',
			'module_customerphotos_short_tag_status' => 1,
			'module_customerphotos_short_tag'        => 'myshop',
			'module_customerphotos_display_mode'     => 'tab',
			'module_customerphotos_max_size_mb'      => 5,
			'module_customerphotos_widget_title'     => 'Customer Photos',
			'module_customerphotos_widget_limit'     => 8,
			'module_customerphotos_widget_tag'       => '',
			'module_customerphotos_widget_wrap'      => 1,
			'module_customerphotos_thumb_width'      => 240,
			'module_customerphotos_thumb_height'     => 240,
			'module_customerphotos_text'             => []
		];

		$out = [];
		foreach ($defaults as $k => $v) {
			$out[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}

		return $out;
	}

	private function textForLang(array $settings): array {
		$lid = (int)$this->config->get('config_language_id');
		$texts = (array)$settings['module_customerphotos_text'];
		$row = $texts[$lid] ?? (reset($texts) ?: []);

		return [
			'tag_prompt' => !empty($row['tag_prompt']) ? (string)$row['tag_prompt'] : 'Tag your photos using',
			'tab_title'  => !empty($row['tab_title']) ? (string)$row['tab_title'] : 'Customer Photos',
			'submit_btn' => !empty($row['submit_btn']) ? (string)$row['submit_btn'] : 'Share Your Photo'
		];
	}

	private function buildProductTags(int $product_id, string $product_name, string $product_model, array $settings): array {
		$store_id = (int)$this->config->get('config_store_id');
		$meta = $this->model()->getProductMeta($product_id, $store_id);

		$base = $settings['module_customerphotos_auto_tag_source'] === 'model' && $product_model !== ''
			? $product_model
			: $product_name;

		$auto = strtolower(preg_replace('/[^A-Za-z0-9]+/', '', html_entity_decode($base, ENT_QUOTES, 'UTF-8')));
		$tags = [];
		if ($auto !== '') {
			$tags[] = $auto;
		}

		$short_tag = preg_replace('/[^A-Za-z0-9_]/', '', (string)$settings['module_customerphotos_short_tag']);
		$use_short = !empty($settings['module_customerphotos_short_tag_status']) && !empty($meta['use_short_tag']) && $short_tag !== '';

		if ($use_short) {
			$tags[] = strtolower($short_tag);
		}

		if (!empty($meta['custom_tags'])) {
			foreach (explode(',', $meta['custom_tags']) as $custom) {
				$clean = strtolower(preg_replace('/[^A-Za-z0-9_]+/', '', trim($custom)));
				if ($clean !== '') {
					$tags[] = $use_short ? strtolower($short_tag) . '_' . $clean : $clean;
				}
			}
		}

		return array_values(array_unique($tags));
	}

	private function formatPhotos(array $rows, int $w, int $h): array {
		$this->load->model('tool/image');
		$lang_param = 'language=' . $this->config->get('config_language');
		$items = [];

		foreach ($rows as $row) {
			$thumb = '';
			$full = '';
			if (!empty($row['image']) && is_file(DIR_IMAGE . $row['image'])) {
				$thumb = $this->model_tool_image->resize($row['image'], $w, $h);
				$full = HTTP_SERVER . 'image/' . $row['image'];
			} elseif (!empty($row['external_url']) && preg_match('/\.(jpe?g|png|webp|gif)(\?.*)?$/i', $row['external_url'])) {
				$thumb = $row['external_url'];
				$full = $row['external_url'];
			}

			$tags_arr = [];
			foreach (explode(',', (string)$row['tags']) as $t) {
				$t = ltrim(trim($t), '#');
				if ($t !== '') {
					$tags_arr[] = [
						'name' => $t,
						'href' => html_entity_decode($this->url->link($this->route . '.gallery', $lang_param . '&tag=' . urlencode($t)), ENT_QUOTES, 'UTF-8')
					];
				}
			}

			$items[] = [
				'photo_id'     => (int)$row['photo_id'],
				'product_id'   => (int)$row['product_id'],
				'product_name' => $row['product_name'] ?? '',
				'product_href' => !empty($row['product_id']) ? html_entity_decode($this->url->link('product/product', $lang_param . '&product_id=' . (int)$row['product_id']), ENT_QUOTES, 'UTF-8') : '',
				'author_name'  => $row['author_name'] ?: 'Customer',
				'source_type'  => $row['source_type'],
				'thumb'        => $thumb,
				'full'         => $full,
				'external_url' => $row['external_url'],
				'caption'      => $row['caption'],
				'tags'         => $tags_arr,
				'date_added'   => $row['date_added']
			];
		}

		return $items;
	}

	/**
	 * Layout module entry point (Design > Layouts).
	 */
	public function index(array $setting = []): string {
		$settings = $this->settings();
		if (empty($settings['module_customerphotos_status'])) {
			return '';
		}

		$store_id = (int)$this->config->get('config_store_id');
		$limit = max(1, (int)($setting['limit'] ?? $settings['module_customerphotos_widget_limit']));
		$tag = trim((string)($setting['tag'] ?? $settings['module_customerphotos_widget_tag']));
		$w = max(80, (int)$settings['module_customerphotos_thumb_width']);
		$h = max(80, (int)$settings['module_customerphotos_thumb_height']);

		$rows = $this->model()->getApprovedPhotos($store_id, 0, $tag, $limit, true);
		if (!$rows) {
			return '';
		}

		$this->load->language($this->route);
		$lang_param = 'language=' . $this->config->get('config_language');

		$data = [
			'heading_title' => $settings['module_customerphotos_widget_title'] ?: 'Customer Photos',
			'wrap_widget'   => (bool)$settings['module_customerphotos_widget_wrap'],
			'photos'        => $this->formatPhotos($rows, $w, $h),
			'gallery_href'  => html_entity_decode($this->url->link($this->route . '.gallery', $lang_param . ($tag !== '' ? '&tag=' . urlencode($tag) : '')), ENT_QUOTES, 'UTF-8'),
			'text_view_all' => $this->language->get('text_view_all')
		];

		return $this->load->view('extension/customerphotos/module/customerphotos_widget', $data);
	}

	/**
	 * Event: catalog/view/product/product/after
	 */
	public function viewProduct(string &$route, array &$args, string &$output): void {
		$settings = $this->settings();
		if (empty($settings['module_customerphotos_status'])) {
			return;
		}

		$product_id = (int)($args['product_id'] ?? ($this->request->get['product_id'] ?? 0));
		if (!$product_id) {
			return;
		}

		$this->load->language($this->route);
		$store_id = (int)$this->config->get('config_store_id');
		$text = $this->textForLang($settings);
		$lang_param = 'language=' . $this->config->get('config_language');

		$tags = $this->buildProductTags(
			$product_id,
			(string)($args['heading_title'] ?? ''),
			(string)($args['model'] ?? ''),
			$settings
		);

		$w = max(80, (int)$settings['module_customerphotos_thumb_width']);
		$h = max(80, (int)$settings['module_customerphotos_thumb_height']);

		$rows = $this->model()->getApprovedPhotos($store_id, $product_id, '', 24, false);
		$photos = $this->formatPhotos($rows, $w, $h);

		$tag_links = [];
		foreach ($tags as $t) {
			$tag_links[] = [
				'name' => '#' . $t,
				'raw'  => $t,
				'href' => html_entity_decode($this->url->link($this->route . '.gallery', $lang_param . '&tag=' . urlencode($t)), ENT_QUOTES, 'UTF-8')
			];
		}

		$this->session->data['customerphotos_token'] = oc_token(24);

		$data = [
			'product_id'     => $product_id,
			'tab_title'      => $text['tab_title'],
			'tag_prompt'     => $text['tag_prompt'],
			'submit_btn'     => $text['submit_btn'],
			'display_mode'   => $settings['module_customerphotos_display_mode'],
			'max_size_mb'    => (int)$settings['module_customerphotos_max_size_mb'],
			'tags'           => $tag_links,
			'default_tags'   => implode(', ', $tags),
			'photos'         => $photos,
			'photo_count'    => count($photos),
			'upload_url'     => html_entity_decode($this->url->link($this->route . '.upload', $lang_param . '&cp_token=' . $this->session->data['customerphotos_token']), ENT_QUOTES, 'UTF-8'),
			'gallery_url'    => html_entity_decode($this->url->link($this->route . '.gallery', $lang_param), ENT_QUOTES, 'UTF-8'),
			'customer_name'  => $this->customer->isLogged() ? trim($this->customer->getFirstName() . ' ' . $this->customer->getLastName()) : '',
			'customer_email' => $this->customer->isLogged() ? (string)$this->customer->getEmail() : '',
			'text_no_photos' => $this->language->get('text_no_photos'),
			'text_view_all'  => $this->language->get('text_view_all')
		];

		$block_html = $this->load->view('extension/customerphotos/module/customerphotos_product', $data);

		if ($settings['module_customerphotos_display_mode'] === 'tab') {
			$tab_link = '<li class="nav-item"><a href="#tab-customerphotos" data-bs-toggle="tab" class="nav-link">' . htmlspecialchars($text['tab_title'], ENT_QUOTES, 'UTF-8') . ' (' . count($photos) . ')</a></li>';
			$tab_pane = '<div id="tab-customerphotos" class="tab-pane mb-4">' . $block_html . '</div>';

			if (preg_match('/(<ul[^>]*class=["\'][^"\']*nav-tabs[^"\']*["\'][^>]*>.*?)(<\/ul>)/is', $output, $m, PREG_OFFSET_CAPTURE)) {
				$output = substr_replace($output, $tab_link . $m[2][0], $m[2][1], strlen($m[2][0]));
			}
			if (preg_match('/<div[^>]*class=["\'][^"\']*tab-content[^"\']*["\'][^>]*>/i', $output, $m, PREG_OFFSET_CAPTURE)) {
				$pos = $m[0][1] + strlen($m[0][0]);
				$output = substr_replace($output, $tab_pane, $pos, 0);

				return;
			}
		}

		if (preg_match('/<ul[^>]*class=["\'][^"\']*nav-tabs[^"\']*["\'][^>]*>/i', $output, $m, PREG_OFFSET_CAPTURE)) {
			$output = substr_replace($output, '<div class="my-4">' . $block_html . '</div>', $m[0][1], 0);
		} else {
			$output .= '<div class="my-4">' . $block_html . '</div>';
		}
	}

	/**
	 * Customer upload / manual social photo submission endpoint.
	 */
	public function upload(): void {
		$this->load->language($this->route);
		$settings = $this->settings();

		$json = [];

		if (empty($settings['module_customerphotos_status'])) {
			$json['error'] = $this->language->get('error_disabled');
		} elseif (empty($this->request->get['cp_token']) || empty($this->session->data['customerphotos_token']) || !hash_equals($this->session->data['customerphotos_token'], (string)$this->request->get['cp_token'])) {
			$json['error'] = $this->language->get('error_token');
		} else {
			$post = $this->request->post;
			$product_id = (int)($post['product_id'] ?? 0);
			$author_name = trim(html_entity_decode((string)($post['author_name'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$author_email = trim((string)($post['author_email'] ?? ''));
			$source_type = in_array($post['source_type'] ?? '', ['upload', 'twitter', 'instagram'], true) ? $post['source_type'] : 'upload';
			$external_url = trim(html_entity_decode((string)($post['external_url'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$caption = trim(html_entity_decode((string)($post['caption'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$tags = trim(html_entity_decode((string)($post['tags'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$image_rel = '';

			if ($author_name === '') {
				$json['error'] = $this->language->get('error_author');
			} elseif (!empty($this->request->files['photo']['tmp_name']) && is_uploaded_file($this->request->files['photo']['tmp_name'])) {
				$max_bytes = max(1, (int)$settings['module_customerphotos_max_size_mb']) * 1024 * 1024;
				if ((int)$this->request->files['photo']['size'] > $max_bytes) {
					$json['error'] = sprintf($this->language->get('error_size'), (int)$settings['module_customerphotos_max_size_mb']);
				} else {
					$info = @getimagesize($this->request->files['photo']['tmp_name']);
					$map = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
					if (!$info || empty($map[$info[2]])) {
						$json['error'] = $this->language->get('error_type');
					} else {
						$dir = DIR_IMAGE . 'catalog/customerphotos/';
						if (!is_dir($dir)) {
							mkdir($dir, 0755, true);
						}
						$fname = 'cp-' . bin2hex(random_bytes(8)) . '.' . $map[$info[2]];
						if (move_uploaded_file($this->request->files['photo']['tmp_name'], $dir . $fname)) {
							$image_rel = 'catalog/customerphotos/' . $fname;
						} else {
							$json['error'] = $this->language->get('error_upload');
						}
					}
				}
			} elseif ($external_url !== '') {
				if (!preg_match('~^https?://~i', $external_url)) {
					$json['error'] = $this->language->get('error_url');
				}
			} else {
				$json['error'] = $this->language->get('error_photo_required');
			}

			if (!$json) {
				$auto = !empty($settings['module_customerphotos_auto_approve']);
				$this->model()->addPhoto([
					'product_id'     => $product_id,
					'customer_id'    => (int)$this->customer->getId(),
					'store_id'       => (int)$this->config->get('config_store_id'),
					'author_name'    => $author_name,
					'author_email'   => $author_email,
					'source_type'    => $source_type,
					'image'          => $image_rel,
					'external_url'   => $external_url,
					'caption'        => $caption,
					'tags'           => $tags,
					'status'         => $auto ? 1 : 0,
					'layout_visible' => 1
				]);

				$json['success'] = $auto ? $this->language->get('text_submitted_approved') : $this->language->get('text_submitted_pending');
				$json['reload'] = $auto;
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Custom Tag Gallery Page: index.php?route=extension/customerphotos/module/customerphotos.gallery&tag=...
	 */
	public function gallery(): void {
		$this->load->language($this->route);
		$settings = $this->settings();
		$store_id = (int)$this->config->get('config_store_id');
		$lang_param = 'language=' . $this->config->get('config_language');

		$tag = ltrim(trim((string)($this->request->get['tag'] ?? '')), '#');
		$title = $tag !== '' ? sprintf($this->language->get('text_gallery_tag'), '#' . $tag) : $this->language->get('heading_gallery');

		$this->document->setTitle($title);

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/home', $lang_param)],
			['text' => $this->language->get('heading_gallery'), 'href' => $this->url->link($this->route . '.gallery', $lang_param)]
		];

		if ($tag !== '') {
			$data['breadcrumbs'][] = ['text' => '#' . $tag, 'href' => $this->url->link($this->route . '.gallery', $lang_param . '&tag=' . urlencode($tag))];
		}

		$w = max(80, (int)$settings['module_customerphotos_thumb_width']);
		$h = max(80, (int)$settings['module_customerphotos_thumb_height']);

		$rows = $this->model()->getApprovedPhotos($store_id, 0, $tag, 60, false);
		$all_tags = $this->model()->getPopularTags($store_id);

		$data['heading_title'] = $title;
		$data['active_tag'] = $tag;
		$data['photos'] = $this->formatPhotos($rows, $w, $h);
		$data['all_gallery_href'] = html_entity_decode($this->url->link($this->route . '.gallery', $lang_param), ENT_QUOTES, 'UTF-8');
		$data['tags'] = array_map(fn($t) => [
			'name' => $t,
			'href' => html_entity_decode($this->url->link($this->route . '.gallery', $lang_param . '&tag=' . urlencode($t)), ENT_QUOTES, 'UTF-8')
		], $all_tags);
		$data['text_no_photos'] = $this->language->get('text_no_photos');

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('extension/customerphotos/module/customerphotos_gallery', $data));
	}
}
