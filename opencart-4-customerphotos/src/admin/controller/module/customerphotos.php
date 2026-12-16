<?php
namespace Opencart\Admin\Controller\Extension\Customerphotos\Module;
/**
 * CustomerPhotos: admin settings, photo moderation, manual photo addition,
 * per-product custom tag fields, and multistore configuration.
 */
class Customerphotos extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/customerphotos/module/customerphotos';

	private function defaults(int $language_id): array {
		return [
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
			'module_customerphotos_text'             => [
				$language_id => [
					'tag_prompt'  => 'Tag your photos using',
					'tab_title'   => 'Customer Photos',
					'submit_btn'  => 'Share Your Photo'
				]
			]
		];
	}

	private function getStoreSettings(int $store_id, int $default_lang_id): array {
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_customerphotos', $store_id);
		if (!$saved && $store_id > 0) {
			$saved = $this->model_setting_setting->getSetting('module_customerphotos', 0);
		}

		$data = [];
		foreach ($this->defaults($default_lang_id) as $key => $value) {
			$data[$key] = array_key_exists($key, $saved) ? $saved[$key] : $value;
		}

		return $data;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->load->model($this->route);
		$this->load->model('localisation/language');
		$this->load->model('setting/store');
		$this->load->model('tool/image');
		$this->load->model('catalog/product');

		$this->model_extension_customerphotos_module_customerphotos->ensureTables();

		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$store_id = max(0, (int)($this->request->get['store_id'] ?? 0));
		$filter_status = isset($this->request->get['filter_status']) && $this->request->get['filter_status'] !== '' ? (int)$this->request->get['filter_status'] : null;

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token . '&store_id=' . $store_id)]
		];

		$data['store_id'] = $store_id;
		$data['filter_status'] = $filter_status;
		$data['stores'] = [['store_id' => 0, 'name' => $this->language->get('text_default_store')]];
		foreach ($this->model_setting_store->getStores() as $store) {
			$data['stores'][] = ['store_id' => (int)$store['store_id'], 'name' => $store['name']];
		}

		$data['store_switch_url'] = html_entity_decode($this->url->link($this->route, $token), ENT_QUOTES, 'UTF-8');
		$data['save'] = $this->url->link($this->route . '.save', $token . '&store_id=' . $store_id);
		$data['add_photo_url'] = html_entity_decode($this->url->link($this->route . '.addPhoto', $token . '&store_id=' . $store_id), ENT_QUOTES, 'UTF-8');
		$data['moderate_url'] = html_entity_decode($this->url->link($this->route . '.moderate', $token), ENT_QUOTES, 'UTF-8');
		$data['product_autocomplete_url'] = html_entity_decode($this->url->link('catalog/product.autocomplete', $token), ENT_QUOTES, 'UTF-8');
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');
		$data['catalog_gallery_url'] = HTTP_CATALOG . 'index.php?route=extension/customerphotos/module/customerphotos.gallery';

		$languages = $this->model_localisation_language->getLanguages();
		$data['languages'] = $languages;
		$default_lang_id = (int)$this->config->get('config_language_id');

		$data += $this->getStoreSettings($store_id, $default_lang_id);

		$fallback = reset($data['module_customerphotos_text']) ?: [
			'tag_prompt' => 'Tag your photos using',
			'tab_title'  => 'Customer Photos',
			'submit_btn' => 'Share Your Photo'
		];
		foreach ($languages as $lang) {
			$lid = (int)$lang['language_id'];
			if (empty($data['module_customerphotos_text'][$lid])) {
				$data['module_customerphotos_text'][$lid] = $fallback;
			}
		}

		$photos = $this->model_extension_customerphotos_module_customerphotos->getPhotos($store_id, $filter_status);
		$data['photos'] = [];

		foreach ($photos as $row) {
			$thumb = '';
			if (!empty($row['image']) && is_file(DIR_IMAGE . $row['image'])) {
				$thumb = $this->model_tool_image->resize($row['image'], 100, 100);
			}
			$data['photos'][] = [
				'photo_id'       => (int)$row['photo_id'],
				'product_id'     => (int)$row['product_id'],
				'product_name'   => $row['product_name'] ?: ('#' . (int)$row['product_id']),
				'author_name'    => $row['author_name'],
				'source_type'    => $row['source_type'],
				'thumb'          => $thumb,
				'external_url'   => $row['external_url'],
				'caption'        => $row['caption'],
				'tags'           => $row['tags'],
				'status'         => (int)$row['status'],
				'layout_visible' => (int)$row['layout_visible'],
				'date_added'     => $row['date_added']
			];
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
			$post = $this->request->post;
			$store_id = max(0, (int)($this->request->get['store_id'] ?? ($post['store_id'] ?? 0)));

			$texts = [];
			foreach ((array)($post['module_customerphotos_text'] ?? []) as $lid => $row) {
				$lid = (int)$lid;
				$texts[$lid] = [
					'tag_prompt' => trim(html_entity_decode((string)($row['tag_prompt'] ?? 'Tag your photos using'), ENT_QUOTES, 'UTF-8')),
					'tab_title'  => trim(html_entity_decode((string)($row['tab_title'] ?? 'Customer Photos'), ENT_QUOTES, 'UTF-8')),
					'submit_btn' => trim(html_entity_decode((string)($row['submit_btn'] ?? 'Share Your Photo'), ENT_QUOTES, 'UTF-8'))
				];
			}

			$short_tag = preg_replace('/[^A-Za-z0-9_]/', '', (string)($post['module_customerphotos_short_tag'] ?? ''));

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_customerphotos', [
				'module_customerphotos_status'           => (int)!empty($post['module_customerphotos_status']),
				'module_customerphotos_auto_approve'     => (int)!empty($post['module_customerphotos_auto_approve']),
				'module_customerphotos_auto_tag_source'  => ($post['module_customerphotos_auto_tag_source'] ?? 'name') === 'model' ? 'model' : 'name',
				'module_customerphotos_short_tag_status' => (int)!empty($post['module_customerphotos_short_tag_status']),
				'module_customerphotos_short_tag'        => $short_tag,
				'module_customerphotos_display_mode'     => ($post['module_customerphotos_display_mode'] ?? 'tab') === 'standalone' ? 'standalone' : 'tab',
				'module_customerphotos_max_size_mb'      => max(1, min(20, (int)($post['module_customerphotos_max_size_mb'] ?? 5))),
				'module_customerphotos_widget_title'     => trim(html_entity_decode((string)($post['module_customerphotos_widget_title'] ?? 'Customer Photos'), ENT_QUOTES, 'UTF-8')),
				'module_customerphotos_widget_limit'     => max(1, min(48, (int)($post['module_customerphotos_widget_limit'] ?? 8))),
				'module_customerphotos_widget_tag'       => trim(html_entity_decode((string)($post['module_customerphotos_widget_tag'] ?? ''), ENT_QUOTES, 'UTF-8')),
				'module_customerphotos_widget_wrap'      => (int)!empty($post['module_customerphotos_widget_wrap']),
				'module_customerphotos_thumb_width'      => max(80, min(600, (int)($post['module_customerphotos_thumb_width'] ?? 240))),
				'module_customerphotos_thumb_height'     => max(80, min(600, (int)($post['module_customerphotos_thumb_height'] ?? 240))),
				'module_customerphotos_text'             => $texts
			], $store_id);

			// Keep module_customerphotos_status on store 0 so Design > Layouts always sees it.
			if ($store_id > 0 && !empty($post['module_customerphotos_status'])) {
				$s0 = $this->model_setting_setting->getSetting('module_customerphotos', 0);
				if (empty($s0)) {
					$this->model_setting_setting->editSetting('module_customerphotos', ['module_customerphotos_status' => 1], 0);
				}
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function addPhoto(): void {
		$this->load->language($this->route);
		$this->load->model($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$post = $this->request->post;
			$store_id = max(0, (int)($this->request->get['store_id'] ?? 0));
			$product_id = (int)($post['product_id'] ?? 0);
			$source_type = in_array($post['source_type'] ?? '', ['upload', 'twitter', 'instagram'], true) ? $post['source_type'] : 'upload';
			$external_url = trim(html_entity_decode((string)($post['external_url'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$author_name = trim(html_entity_decode((string)($post['author_name'] ?? 'Store Curated'), ENT_QUOTES, 'UTF-8'));
			$caption = trim(html_entity_decode((string)($post['caption'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$tags = trim(html_entity_decode((string)($post['tags'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$image_rel = '';

			if (!empty($this->request->files['photo']['tmp_name']) && is_uploaded_file($this->request->files['photo']['tmp_name'])) {
				$info = @getimagesize($this->request->files['photo']['tmp_name']);
				$map = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
				if (!$info || empty($map[$info[2]])) {
					$json['error'] = $this->language->get('error_image_type');
				} else {
					$dir = DIR_IMAGE . 'catalog/customerphotos/';
					if (!is_dir($dir)) {
						mkdir($dir, 0755, true);
					}
					$fname = 'cp-' . bin2hex(random_bytes(8)) . '.' . $map[$info[2]];
					if (move_uploaded_file($this->request->files['photo']['tmp_name'], $dir . $fname)) {
						$image_rel = 'catalog/customerphotos/' . $fname;
					}
				}
			} elseif ($external_url !== '' && !preg_match('~^https?://~i', $external_url)) {
				$json['error'] = $this->language->get('error_external_url');
			} elseif ($external_url === '') {
				$json['error'] = $this->language->get('error_photo_required');
			}

			if (!$json) {
				$this->model_extension_customerphotos_module_customerphotos->addPhoto([
					'product_id'     => $product_id,
					'customer_id'    => 0,
					'store_id'       => $store_id,
					'author_name'    => $author_name ?: 'Store Curated',
					'author_email'   => '',
					'source_type'    => $source_type,
					'image'          => $image_rel,
					'external_url'   => $external_url,
					'caption'        => $caption,
					'tags'           => $tags,
					'status'         => 1,
					'layout_visible' => 1
				]);
				$json['success'] = $this->language->get('text_photo_added');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function moderate(): void {
		$this->load->language($this->route);
		$this->load->model($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$photo_id = (int)($this->request->post['photo_id'] ?? 0);
			$action = (string)($this->request->post['action'] ?? '');

			if ($photo_id > 0) {
				if ($action === 'approve') {
					$this->model_extension_customerphotos_module_customerphotos->setStatus($photo_id, 1);
				} elseif ($action === 'exclude') {
					$this->model_extension_customerphotos_module_customerphotos->setStatus($photo_id, 2);
				} elseif ($action === 'toggle_layout') {
					$this->model_extension_customerphotos_module_customerphotos->toggleLayout($photo_id);
				} elseif ($action === 'delete') {
					$photo = $this->model_extension_customerphotos_module_customerphotos->getPhoto($photo_id);
					if ($photo && !empty($photo['image']) && is_file(DIR_IMAGE . $photo['image'])) {
						@unlink(DIR_IMAGE . $photo['image']);
					}
					$this->model_extension_customerphotos_module_customerphotos->deletePhoto($photo_id);
				}
				$json['success'] = $this->language->get('text_moderated');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Event: admin/view/catalog/product_form/after
	 */
	public function productForm(string &$route, array &$args, string &$output): void {
		$product_id = (int)($this->request->get['product_id'] ?? 0);

		$this->load->model($this->route);
		$this->load->language($this->route, 'cp');
		$this->model_extension_customerphotos_module_customerphotos->ensureTables();

		$meta = $product_id ? $this->model_extension_customerphotos_module_customerphotos->getProductMeta($product_id, 0) : ['custom_tags' => '', 'use_short_tag' => 1];

		$html = '<div class="row mb-3"><label for="input-cp-custom-tags" class="col-sm-2 col-form-label">' . htmlspecialchars($this->language->get('cp_entry_product_tags'), ENT_QUOTES, 'UTF-8') . '</label><div class="col-sm-10"><input type="text" name="customerphotos_custom_tags" id="input-cp-custom-tags" value="' . htmlspecialchars($meta['custom_tags'], ENT_QUOTES, 'UTF-8') . '" placeholder="summerlook, unboxing" class="form-control"/><div class="form-text">' . htmlspecialchars($this->language->get('cp_help_product_tags'), ENT_QUOTES, 'UTF-8') . '</div></div></div>';
		$html .= '<div class="row mb-3"><label for="input-cp-short-tag" class="col-sm-2 col-form-label">' . htmlspecialchars($this->language->get('cp_entry_use_short_tag'), ENT_QUOTES, 'UTF-8') . '</label><div class="col-sm-10"><div class="form-check form-switch form-switch-lg"><input type="hidden" name="customerphotos_use_short_tag" value="0"/><input type="checkbox" name="customerphotos_use_short_tag" value="1" id="input-cp-short-tag" class="form-check-input"' . ($meta['use_short_tag'] ? ' checked' : '') . '/></div></div></div>';

		if (preg_match('/<div[^>]*id=["\']tab-links["\'][^>]*>/is', $output, $m, PREG_OFFSET_CAPTURE)) {
			$pos = $m[0][1] + strlen($m[0][0]);
			$output = substr_replace($output, $html, $pos, 0);
		}
	}

	/**
	 * Events: admin/model/catalog/product.addProduct/after, admin/model/catalog/product.editProduct/after
	 */
	public function saveProductMeta(string &$route, array &$args, mixed &$output): void {
		if (!array_key_exists('customerphotos_custom_tags', $this->request->post)) {
			return;
		}

		$product_id = str_contains($route, 'addProduct') ? (int)$output : (int)($args[0] ?? 0);
		if (!$product_id) {
			return;
		}

		$this->load->model($this->route);
		$this->model_extension_customerphotos_module_customerphotos->ensureTables();
		$this->model_extension_customerphotos_module_customerphotos->saveProductMeta(
			$product_id,
			0,
			trim(html_entity_decode((string)$this->request->post['customerphotos_custom_tags'], ENT_QUOTES, 'UTF-8')),
			!empty($this->request->post['customerphotos_use_short_tag']) ? 1 : 0
		);
	}

	public function install(): void {
		$this->load->model($this->route);
		$this->model_extension_customerphotos_module_customerphotos->ensureTables();

		$this->load->model('setting/event');

		$events = [
			['customerphotos_product_view', 'catalog/view/product/product/after', 'extension/customerphotos/module/customerphotos.viewProduct', 'Render CustomerPhotos tab/block on product page'],
			['customerphotos_admin_product_form', 'admin/view/catalog/product_form/after', $this->route . '.productForm', 'Add custom tag inputs to product form'],
			['customerphotos_admin_product_add', 'admin/model/catalog/product.addProduct/after', $this->route . '.saveProductMeta', 'Save custom tags on product add'],
			['customerphotos_admin_product_edit', 'admin/model/catalog/product.editProduct/after', $this->route . '.saveProductMeta', 'Save custom tags on product edit']
		];

		foreach ($events as [$code, $trigger, $action, $desc]) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent([
				'code'        => $code,
				'description' => 'CustomerPhotos: ' . $desc,
				'trigger'     => $trigger,
				'action'      => $action,
				'status'      => 1,
				'sort_order'  => 10
			]);
		}
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		foreach ([
			'customerphotos_product_view',
			'customerphotos_admin_product_form',
			'customerphotos_admin_product_add',
			'customerphotos_admin_product_edit'
		] as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}
