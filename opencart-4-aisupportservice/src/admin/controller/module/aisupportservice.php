<?php
namespace Opencart\Admin\Controller\Extension\Aisupportservice\Module;
/**
 * Admin Controller for Option B OpenCart -> Python FastAPI + PostgreSQL (pgvector) RAG Bridge.
 */
class Aisupportservice extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/aisupportservice/module/aisupportservice';

	private array $defaults = [
		'module_aisupportservice_status'          => 0,
		'module_aisupportservice_endpoint'        => 'http://rag_api:8100',
		'module_aisupportservice_token'           => 'oc-rag-bridge-secret',
		'module_aisupportservice_provider'        => 'offline',
		'module_aisupportservice_api_key'         => '',
		'module_aisupportservice_model'           => 'gpt-4o-mini',
		'module_aisupportservice_embedding_mode'  => 'offline',
		'module_aisupportservice_title'           => 'AI Support (pgvector)',
		'module_aisupportservice_disclosure'      => 'AI Support backed by PostgreSQL pgvector RAG — verified against store manuals & policies.',
		'module_aisupportservice_order_lookup'    => 1,
		'module_aisupportservice_top_k'           => 4
	];

	private function callService(string $path, string $method = 'GET', ?array $payload = null): array {
		$base = rtrim((string)$this->config->get('module_aisupportservice_endpoint'), '/');
		if ($base === '') {
			$base = 'http://rag_api:8100';
		}
		$token = (string)$this->config->get('module_aisupportservice_token');
		if (!function_exists('curl_init')) {
			return ['error' => 'cURL extension missing'];
		}
		$ch = curl_init($base . $path);
		$headers = ['X-API-Key: ' . $token];
		$opts = [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CUSTOMREQUEST  => $method,
			CURLOPT_TIMEOUT        => 12
		];
		if ($payload !== null) {
			$headers[] = 'Content-Type: application/json';
			$opts[CURLOPT_POSTFIELDS] = json_encode($payload);
		}
		$opts[CURLOPT_HTTPHEADER] = $headers;
		curl_setopt_array($ch, $opts);
		$resp = curl_exec($ch);
		$err = curl_error($ch);
		$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		if ($resp === false) {
			return ['error' => 'Service unreachable: ' . $err];
		}
		$decoded = json_decode((string)$resp, true);
		if ($code >= 400) {
			return ['error' => 'HTTP ' . $code . ': ' . ($decoded['detail'] ?? $resp)];
		}
		return is_array($decoded) ? $decoded : ['raw' => $resp];
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['sync_url'] = $this->url->link($this->route . '.syncAll', $token);
		$data['upload_url'] = $this->url->link($this->route . '.uploadDoc', $token);
		$data['delete_url'] = $this->url->link($this->route . '.deleteDoc', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_aisupportservice');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['has_api_key'] = trim((string)$data['module_aisupportservice_api_key']) !== '';
		$data['module_aisupportservice_api_key'] = '';

		$health = $this->callService('/health', 'GET');
		$docsRes = $this->callService('/documents', 'GET');
		$data['health'] = $health;
		$data['documents'] = $docsRes['documents'] ?? [];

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
		} else {
			$post = $this->request->post;
			$this->load->model('setting/setting');
			$existing = $this->model_setting_setting->getSetting('module_aisupportservice');
			$postedKey = trim(html_entity_decode((string)($post['module_aisupportservice_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aisupportservice_api_key'] ?? '');
			$postedTok = trim(html_entity_decode((string)($post['module_aisupportservice_token'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$svcToken = $postedTok !== '' ? $postedTok : (string)($existing['module_aisupportservice_token'] ?? 'oc-rag-bridge-secret');

			$this->model_setting_setting->editSetting('module_aisupportservice', [
				'module_aisupportservice_status'         => (int)!empty($post['module_aisupportservice_status']),
				'module_aisupportservice_endpoint'       => rtrim(trim(html_entity_decode((string)($post['module_aisupportservice_endpoint'] ?? 'http://rag_api:8100'), ENT_QUOTES, 'UTF-8')), '/'),
				'module_aisupportservice_token'          => $svcToken,
				'module_aisupportservice_provider'       => (string)($post['module_aisupportservice_provider'] ?? 'offline'),
				'module_aisupportservice_api_key'        => $apiKey,
				'module_aisupportservice_model'          => trim(html_entity_decode((string)($post['module_aisupportservice_model'] ?? 'gpt-4o-mini'), ENT_QUOTES, 'UTF-8')),
				'module_aisupportservice_embedding_mode' => (string)($post['module_aisupportservice_embedding_mode'] ?? 'offline'),
				'module_aisupportservice_title'          => trim(html_entity_decode((string)($post['module_aisupportservice_title'] ?? 'AI Support (pgvector)'), ENT_QUOTES, 'UTF-8')),
				'module_aisupportservice_disclosure'     => trim(html_entity_decode((string)($post['module_aisupportservice_disclosure'] ?? ''), ENT_QUOTES, 'UTF-8')),
				'module_aisupportservice_order_lookup'   => (int)!empty($post['module_aisupportservice_order_lookup']),
				'module_aisupportservice_top_k'          => max(1, min(8, (int)($post['module_aisupportservice_top_k'] ?? 4)))
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function syncAll(): void {
		$this->load->language($this->route);
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$langId = (int)$this->config->get('config_language_id');
			$embed = (string)$this->config->get('module_aisupportservice_embedding_mode');
			$apiKey = (string)$this->config->get('module_aisupportservice_api_key');
			$syncedDocs = 0;
			$syncedChunks = 0;

			$infos = $this->db->query("SELECT i.information_id, id.title, id.description FROM `" . DB_PREFIX . "information` i INNER JOIN `" . DB_PREFIX . "information_description` id ON (id.information_id = i.information_id AND id.language_id = '" . $langId . "') WHERE i.status = '1'")->rows;
			foreach ($infos as $inf) {
				$r = $this->callService('/ingest/document', 'POST', [
					'source_type'        => 'information',
					'source_ref_id'      => (int)$inf['information_id'],
					'title'              => (string)$inf['title'],
					'url'                => 'index.php?route=information/information&information_id=' . (int)$inf['information_id'],
					'content'            => (string)$inf['description'],
					'embedding_provider' => $embed,
					'api_key'            => $apiKey
				]);
				if (!empty($r['error'])) {
					$json['error'] = $r['error'];
					break;
				}
				$syncedDocs++;
				$syncedChunks += (int)($r['chunks_indexed'] ?? 0);
			}

			if (empty($json['error'])) {
				$prods = $this->db->query("SELECT p.product_id, p.model, p.price, pd.name, pd.description FROM `" . DB_PREFIX . "product` p INNER JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "') WHERE p.status = '1' ORDER BY p.product_id ASC LIMIT 100")->rows;
				foreach ($prods as $pr) {
					$r = $this->callService('/ingest/document', 'POST', [
						'source_type'        => 'product',
						'source_ref_id'      => (int)$pr['product_id'],
						'title'              => (string)$pr['name'],
						'url'                => 'index.php?route=product/product&product_id=' . (int)$pr['product_id'],
						'content'            => 'Product: ' . $pr['name'] . ' (Model: ' . $pr['model'] . ', Price: ' . number_format((float)$pr['price'], 2) . ")\n" . (string)$pr['description'],
						'embedding_provider' => $embed,
						'api_key'            => $apiKey
					]);
					if (empty($r['error'])) {
						$syncedDocs++;
						$syncedChunks += (int)($r['chunks_indexed'] ?? 0);
					}
				}
				$json['success'] = sprintf('Synced %d documents (%d chunks) to PostgreSQL pgvector.', $syncedDocs, $syncedChunks);
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function uploadDoc(): void {
		$this->load->language($this->route);
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$title = trim(html_entity_decode((string)($this->request->post['title'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$url = trim(html_entity_decode((string)($this->request->post['url'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$content = trim(html_entity_decode((string)($this->request->post['content'] ?? ''), ENT_QUOTES, 'UTF-8'));

			if (!empty($this->request->files['manual_file']['tmp_name']) && is_uploaded_file($this->request->files['manual_file']['tmp_name'])) {
				$base = rtrim((string)$this->config->get('module_aisupportservice_endpoint'), '/') ?: 'http://rag_api:8100';
				$ch = curl_init($base . '/ingest/upload');
				$cfile = new \CURLFile($this->request->files['manual_file']['tmp_name'], $this->request->files['manual_file']['type'] ?: 'application/octet-stream', $this->request->files['manual_file']['name']);
				curl_setopt_array($ch, [
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_POST           => true,
					CURLOPT_HTTPHEADER     => ['X-API-Key: ' . (string)$this->config->get('module_aisupportservice_token')],
					CURLOPT_POSTFIELDS     => ['file' => $cfile, 'title' => $title, 'url' => $url],
					CURLOPT_TIMEOUT        => 20
				]);
				$resp = curl_exec($ch);
				$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
				curl_close($ch);
				$d = json_decode((string)$resp, true);
				if ($code >= 400 || empty($d['chunks_indexed'])) {
					$json['error'] = $d['detail'] ?? 'Failed to ingest uploaded manual.';
				} else {
					$json['success'] = sprintf('Uploaded & indexed %s into %d pgvector chunk(s).', $d['title'], $d['chunks_indexed']);
				}
			} elseif ($title !== '' && $content !== '') {
				$r = $this->callService('/ingest/document', 'POST', [
					'source_type'        => 'custom',
					'source_ref_id'      => 0,
					'title'              => $title,
					'url'                => $url,
					'content'            => $content,
					'embedding_provider' => (string)$this->config->get('module_aisupportservice_embedding_mode'),
					'api_key'            => (string)$this->config->get('module_aisupportservice_api_key')
				]);
				if (!empty($r['error'])) {
					$json['error'] = $r['error'];
				} else {
					$json['success'] = sprintf('Indexed "%s" into %d pgvector chunk(s).', $title, (int)($r['chunks_indexed'] ?? 0));
				}
			} else {
				$json['error'] = 'Provide a PDF/TXT/MD file or policy title + content.';
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteDoc(): void {
		$this->load->language($this->route);
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$docId = (int)($this->request->post['doc_id'] ?? 0);
			$r = $this->callService('/documents/' . $docId, 'DELETE');
			if (!empty($r['error'])) {
				$json['error'] = $r['error'];
			} else {
				$json['success'] = 'Deleted document #' . $docId . ' from pgvector.';
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function webhookProduct(string &$route, array &$args): void {
		if (!(int)$this->config->get('module_aisupportservice_status')) {
			return;
		}
		$productId = (int)($args[0] ?? 0);
		if ($productId <= 0) {
			return;
		}
		$langId = (int)$this->config->get('config_language_id');
		$pr = $this->db->query("SELECT p.product_id, p.model, p.price, p.status, pd.name, pd.description FROM `" . DB_PREFIX . "product` p INNER JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "') WHERE p.product_id = '" . $productId . "' LIMIT 1")->row;
		if ($pr && (int)$pr['status'] === 1) {
			$this->callService('/ingest/document', 'POST', [
				'source_type'        => 'product',
				'source_ref_id'      => $productId,
				'title'              => (string)$pr['name'],
				'url'                => 'index.php?route=product/product&product_id=' . $productId,
				'content'            => 'Product: ' . $pr['name'] . ' (Model: ' . $pr['model'] . ', Price: ' . number_format((float)$pr['price'], 2) . ")\n" . (string)$pr['description'],
				'embedding_provider' => (string)$this->config->get('module_aisupportservice_embedding_mode'),
				'api_key'            => (string)$this->config->get('module_aisupportservice_api_key')
			]);
		}
	}

	private function events(): array {
		return [
			'aisupportservice_footer'      => ['catalog/view/common/footer/after', 'extension/aisupportservice/module/aisupportservice.footer'],
			'aisupportservice_prod_edit'   => ['admin/model/catalog/product.editProduct/after', 'extension/aisupportservice/module/aisupportservice.webhookProduct'],
			'aisupportservice_prod_add'    => ['admin/model/catalog/product.addProduct/after', 'extension/aisupportservice/module/aisupportservice.webhookProduct']
		];
	}

	public function install(): void {
		$this->load->model('setting/event');
		foreach ($this->events() as $code => [$trigger, $action]) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent([
				'code'        => $code,
				'description' => 'AI Support FastAPI + pgvector Microservice Bridge',
				'trigger'     => $trigger,
				'action'      => $action,
				'status'      => 1,
				'sort_order'  => 5
			]);
		}
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('module_aisupportservice', $this->defaults);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}
