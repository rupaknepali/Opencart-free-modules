<?php
/**
 * CustomerPhotos for OpenCart 3.0.5.1: admin settings, moderation, manual addition,
 * per-product custom tag fields, and multistore configuration.
 */
class ControllerExtensionModuleCustomerphotos extends Controller {
	private $error = array();
	private $route = 'extension/module/customerphotos';

	private function defaults(int $language_id): array {
		return array(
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
			'module_customerphotos_text'             => array(
				$language_id => array(
					'tag_prompt' => 'Tag your photos using',
					'tab_title'  => 'Customer Photos',
					'submit_btn' => 'Share Your Photo'
				)
			)
		);
	}

	private function getStoreSettings(int $store_id, int $default_lang_id): array {
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_customerphotos', $store_id);
		if (!$saved && $store_id > 0) {
			$saved = $this->model_setting_setting->getSetting('module_customerphotos', 0);
		}

		$data = array();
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
		$this->load->model('setting/setting');
		$this->load->model('tool/image');

		$this->model_extension_module_customerphotos->ensureTables();

		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$store_id = max(0, (int)($this->request->get['store_id'] ?? ($this->request->post['store_id'] ?? 0)));

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$post = $this->request->post;

			$texts = array();
			foreach ((array)($post['module_customerphotos_text'] ?? array()) as $lid => $row) {
				$lid = (int)$lid;
				$texts[$lid] = array(
					'tag_prompt' => trim(html_entity_decode((string)($row['tag_prompt'] ?? 'Tag your photos using'), ENT_QUOTES, 'UTF-8')),
					'tab_title'  => trim(html_entity_decode((string)($row['tab_title'] ?? 'Customer Photos'), ENT_QUOTES, 'UTF-8')),
					'submit_btn' => trim(html_entity_decode((string)($row['submit_btn'] ?? 'Share Your Photo'), ENT_QUOTES, 'UTF-8'))
				);
			}

			$short_tag = preg_replace('/[^A-Za-z0-9_]/', '', (string)($post['module_customerphotos_short_tag'] ?? ''));

			$this->model_setting_setting->editSetting('module_customerphotos', array(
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
			), $store_id);

			if ($store_id > 0 && !empty($post['module_customerphotos_status'])) {
				$s0 = $this->model_setting_setting->getSetting('module_customerphotos', 0);
				if (empty($s0)) {
					$this->model_setting_setting->editSetting('module_customerphotos', array('module_customerphotos_status' => 1), 0);
				}
			}

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link($this->route, $token . '&store_id=' . $store_id, true));
		}

		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? '';
		unset($this->session->data['success']);

		$filter_status = isset($this->request->get['filter_status']) && $this->request->get['filter_status'] !== '' ? (int)$this->request->get['filter_status'] : null;

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token . '&store_id=' . $store_id, true))
		);

		$data['store_id'] = $store_id;
		$data['filter_status'] = $filter_status;
		$data['stores'] = array(array('store_id' => 0, 'name' => $this->language->get('text_default_store')));
		foreach ($this->model_setting_store->getStores() as $store) {
			$data['stores'][] = array('store_id' => (int)$store['store_id'], 'name' => $store['name']);
		}

		$data['store_switch_url'] = html_entity_decode($this->url->link($this->route, $token, true), ENT_QUOTES, 'UTF-8');
		$data['action'] = $this->url->link($this->route, $token . '&store_id=' . $store_id, true);
		$data['add_photo_url'] = html_entity_decode($this->url->link($this->route . '/addPhoto', $token . '&store_id=' . $store_id, true), ENT_QUOTES, 'UTF-8');
		$data['moderate_url'] = html_entity_decode($this->url->link($this->route . '/moderate', $token, true), ENT_QUOTES, 'UTF-8');
		$data['product_autocomplete_url'] = html_entity_decode($this->url->link('catalog/product/autocomplete', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['catalog_gallery_url'] = HTTP_CATALOG . 'index.php?route=extension/module/customerphotos/gallery';

		$languages = $this->model_localisation_language->getLanguages();
		$data['languages'] = array_values($languages);
		$default_lang_id = (int)$this->config->get('config_language_id');

		$data += $this->getStoreSettings($store_id, $default_lang_id);

		$fallback = reset($data['module_customerphotos_text']) ?: array(
			'tag_prompt' => 'Tag your photos using',
			'tab_title'  => 'Customer Photos',
			'submit_btn' => 'Share Your Photo'
		);
		foreach ($data['languages'] as $lang) {
			$lid = (int)$lang['language_id'];
			if (empty($data['module_customerphotos_text'][$lid])) {
				$data['module_customerphotos_text'][$lid] = $fallback;
			}
		}

		$photos = $this->model_extension_module_customerphotos->getPhotos($store_id, $filter_status);
		$data['photos'] = array();

		foreach ($photos as $row) {
			$thumb = '';
			if (!empty($row['image']) && is_file(DIR_IMAGE . $row['image'])) {
				$thumb = $this->model_tool_image->resize($row['image'], 100, 100);
			}
			$data['photos'][] = array(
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
			);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	protected function validate(): bool {
		if (!$this->user->hasPermission('modify', $this->route)) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}

	public function addPhoto(): void {
		$this->load->language($this->route);
		$this->load->model($this->route);

		$json = array();

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$post = $this->request->post;
			$store_id = max(0, (int)($this->request->get['store_id'] ?? 0));
			$product_id = (int)($post['product_id'] ?? 0);
			$source_type = in_array($post['source_type'] ?? '', array('upload', 'twitter', 'instagram'), true) ? $post['source_type'] : 'upload';
			$external_url = trim(html_entity_decode((string)($post['external_url'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$author_name = trim(html_entity_decode((string)($post['author_name'] ?? 'Store Curated'), ENT_QUOTES, 'UTF-8'));
			$caption = trim(html_entity_decode((string)($post['caption'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$tags = trim(html_entity_decode((string)($post['tags'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$image_rel = '';

			if (!empty($this->request->files['photo']['tmp_name']) && is_uploaded_file($this->request->files['photo']['tmp_name'])) {
				$info = @getimagesize($this->request->files['photo']['tmp_name']);
				$map = array(IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp');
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
				$this->model_extension_module_customerphotos->addPhoto(array(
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
				));
				$json['success'] = $this->language->get('text_photo_added');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function moderate(): void {
		$this->load->language($this->route);
		$this->load->model($this->route);

		$json = array();

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$photo_id = (int)($this->request->post['photo_id'] ?? 0);
			$action = (string)($this->request->post['action'] ?? '');

			if ($photo_id > 0) {
				if ($action === 'approve') {
					$this->model_extension_module_customerphotos->setStatus($photo_id, 1);
				} elseif ($action === 'exclude') {
					$this->model_extension_module_customerphotos->setStatus($photo_id, 2);
				} elseif ($action === 'toggle_layout') {
					$this->model_extension_module_customerphotos->toggleLayout($photo_id);
				} elseif ($action === 'delete') {
					$photo = $this->model_extension_module_customerphotos->getPhoto($photo_id);
					if ($photo && !empty($photo['image']) && is_file(DIR_IMAGE . $photo['image'])) {
						@unlink(DIR_IMAGE . $photo['image']);
					}
					$this->model_extension_module_customerphotos->deletePhoto($photo_id);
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
	public function productForm(&$route, &$args, &$output): void {
		$product_id = (int)($this->request->get['product_id'] ?? 0);

		$this->load->model($this->route);
		$this->load->language($this->route, 'cp');
		$this->model_extension_module_customerphotos->ensureTables();

		$meta = $product_id ? $this->model_extension_module_customerphotos->getProductMeta($product_id, 0) : array('custom_tags' => '', 'use_short_tag' => 1);

		$html = '<div class="form-group"><label class="col-sm-2 control-label" for="input-cp-custom-tags"><span data-toggle="tooltip" title="' . htmlspecialchars($this->language->get('cp')->get('help_product_tags'), ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($this->language->get('cp')->get('entry_product_tags'), ENT_QUOTES, 'UTF-8') . '</span></label><div class="col-sm-10"><input type="text" name="customerphotos_custom_tags" id="input-cp-custom-tags" value="' . htmlspecialchars($meta['custom_tags'], ENT_QUOTES, 'UTF-8') . '" placeholder="summerlook, unboxing" class="form-control" /></div></div>';
		$html .= '<div class="form-group"><label class="col-sm-2 control-label" for="input-cp-short-tag">' . htmlspecialchars($this->language->get('cp')->get('entry_use_short_tag'), ENT_QUOTES, 'UTF-8') . '</label><div class="col-sm-10"><select name="customerphotos_use_short_tag" id="input-cp-short-tag" class="form-control"><option value="1"' . ($meta['use_short_tag'] ? ' selected="selected"' : '') . '>Yes</option><option value="0"' . (!$meta['use_short_tag'] ? ' selected="selected"' : '') . '>No</option></select></div></div>';

		if (preg_match('/<div[^>]*id=["\']tab-links["\'][^>]*>/is', $output, $m, PREG_OFFSET_CAPTURE)) {
			$pos = $m[0][1] + strlen($m[0][0]);
			$output = substr_replace($output, $html, $pos, 0);
		}
	}

	/**
	 * Events: admin/model/catalog/product/addProduct/after, admin/model/catalog/product/editProduct/after
	 */
	public function saveProductMeta(&$route, &$args, &$output): void {
		if (!array_key_exists('customerphotos_custom_tags', $this->request->post)) {
			return;
		}

		$product_id = strpos($route, 'addProduct') !== false ? (int)$output : (int)($args[0] ?? 0);
		if (!$product_id) {
			return;
		}

		$this->load->model($this->route);
		$this->model_extension_module_customerphotos->ensureTables();
		$this->model_extension_module_customerphotos->saveProductMeta(
			$product_id,
			0,
			trim(html_entity_decode((string)$this->request->post['customerphotos_custom_tags'], ENT_QUOTES, 'UTF-8')),
			!empty($this->request->post['customerphotos_use_short_tag']) ? 1 : 0
		);
	}

	public function install(): void {
		$this->load->model($this->route);
		$this->model_extension_module_customerphotos->ensureTables();

		$this->load->model('setting/event');

		$events = array(
			array('customerphotos_product_view', 'catalog/view/product/product/after', 'extension/module/customerphotos/viewProduct'),
			array('customerphotos_admin_product_form', 'admin/view/catalog/product_form/after', $this->route . '/productForm'),
			array('customerphotos_admin_product_add', 'admin/model/catalog/product/addProduct/after', $this->route . '/saveProductMeta'),
			array('customerphotos_admin_product_edit', 'admin/model/catalog/product/editProduct/after', $this->route . '/saveProductMeta')
		);

		foreach ($events as $ev) {
			$this->model_setting_event->deleteEventByCode($ev[0]);
			$this->model_setting_event->addEvent($ev[0], $ev[1], $ev[2]);
		}
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		foreach (array(
			'customerphotos_product_view',
			'customerphotos_admin_product_form',
			'customerphotos_admin_product_add',
			'customerphotos_admin_product_edit'
		) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}
