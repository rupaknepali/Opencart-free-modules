<?php
namespace Opencart\Catalog\Controller\Extension\Aivisualsearch\Module;
/**
 * Catalog Controller for AIVisualSearch: header button + Shop-by-Photo color/vision matching endpoint & page.
 */
class Aivisualsearch extends \Opencart\System\Engine\Controller {
	public function injectHeaderButton(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('module_aivisualsearch_status')) {
			return;
		}
		$pageUrl = str_replace('&amp;', '&', $this->url->link('extension/aivisualsearch/module/aivisualsearch', 'language=' . $this->config->get('config_language')));
		$btn = '<script type="text/javascript">(function(){ if(window._avsBtn) return; window._avsBtn=true; var s=document.querySelector("#search"); if(!s) return; var a=document.createElement("a"); a.href=' . json_encode($pageUrl) . '; a.title="Shop by Photo (AI Visual Search)"; a.className="btn btn-outline-secondary ms-1"; a.innerHTML="<i class=\"fa-solid fa-camera\"></i>"; a.id="avs-header-link"; s.appendChild(a); })();</script>';
		$output .= $btn;
	}

	private function visionCaption(string $bin, string $mime, string $mode, string $apiKey): string {
		if ($mode === 'local' || $apiKey === '' || !function_exists('curl_init')) {
			return '';
		}
		$b64 = base64_encode($bin);
		$prompt = 'List 5 short comma-separated keywords describing the eCommerce product type and color in this photo.';
		if ($mode === 'openai') {
			$ch = curl_init('https://api.openai.com/v1/chat/completions');
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
				CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
				CURLOPT_POSTFIELDS => json_encode(['model' => 'gpt-4o-mini', 'messages' => [['role' => 'user', 'content' => [['type' => 'text', 'text' => $prompt], ['type' => 'image_url', 'image_url' => ['url' => 'data:' . $mime . ';base64,' . $b64]]]]]]),
				CURLOPT_TIMEOUT => 8
			]);
			$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
			if ($resp && $code === 200) {
				$d = json_decode((string)$resp, true);
				return trim((string)($d['choices'][0]['message']['content'] ?? ''));
			}
		} elseif ($mode === 'gemini') {
			$ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=' . rawurlencode($apiKey));
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
				CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
				CURLOPT_POSTFIELDS => json_encode(['contents' => [['parts' => [['text' => $prompt], ['inline_data' => ['mime_type' => $mime, 'data' => $b64]]]]]]),
				CURLOPT_TIMEOUT => 8
			]);
			$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
			if ($resp && $code === 200) {
				$d = json_decode((string)$resp, true);
				return trim((string)($d['candidates'][0]['content']['parts'][0]['text'] ?? ''));
			}
		}
		return '';
	}

	public function index(): void {
		$this->document->setTitle('AI Visual Search — Shop by Photo');
		$data['header'] = $this->load->controller('common/header');
		$data['footer'] = $this->load->controller('common/footer');

		$this->load->model('tool/image');
		$tbl = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "aivisualsearch_index'")->row;
		$langId = (int)$this->config->get('config_language_id');
		$results = [];
		$detectedRgb = null;
		$hint = trim(html_entity_decode((string)($this->request->post['hint'] ?? ($this->request->get['hint'] ?? '')), ENT_QUOTES, 'UTF-8'));
		$presetRgb = trim((string)($this->request->post['preset_rgb'] ?? ($this->request->get['rgb'] ?? '')));

		if (!empty($this->request->files['photo']['tmp_name']) && is_uploaded_file($this->request->files['photo']['tmp_name'])) {
			$bin = (string)file_get_contents($this->request->files['photo']['tmp_name']);
			if ($bin !== '' && function_exists('imagecreatefromstring')) {
				$img = @imagecreatefromstring($bin);
				if ($img) {
					$t = imagecreatetruecolor(8, 8);
					imagecopyresampled($t, $img, 0, 0, 0, 0, 8, 8, imagesx($img), imagesy($img));
					$sr = 0; $sg = 0; $sb = 0; $cnt = 0;
					for ($x = 0; $x < 8; $x++) for ($y = 0; $y < 8; $y++) {
						$c = imagecolorat($t, $x, $y);
						$pr = ($c >> 16) & 0xFF; $pg = ($c >> 8) & 0xFF; $pb = $c & 0xFF;
						if ($pr > 245 && $pg > 245 && $pb > 245) continue;
						$sr += $pr; $sg += $pg; $sb += $pb; $cnt++;
					}
					$detectedRgb = $cnt ? [(int)round($sr / $cnt), (int)round($sg / $cnt), (int)round($sb / $cnt)] : [210, 210, 210];
					imagedestroy($t); imagedestroy($img);
				}
			}
			$cap = $this->visionCaption($bin, (string)($this->request->files['photo']['type'] ?? 'image/jpeg'), (string)$this->config->get('module_aivisualsearch_mode') ?: 'local', (string)$this->config->get('module_aivisualsearch_api_key'));
			if ($cap !== '') $hint = trim($hint . ' ' . $cap);
		} elseif (preg_match('/^(\d+),(\d+),(\d+)$/', $presetRgb, $m)) {
			$detectedRgb = [(int)$m[1], (int)$m[2], (int)$m[3]];
		}

		if ($tbl && ($detectedRgb !== null || $hint !== '')) {
			$rgb = $detectedRgb ?: [180, 180, 180];
			$rows = $this->db->query("SELECT vi.*, pd.name, p.price, p.image
				FROM `" . DB_PREFIX . "aivisualsearch_index` vi
				INNER JOIN `" . DB_PREFIX . "product` p ON (p.product_id = vi.product_id AND p.status = '1' AND p.quantity > 0)
				LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "')")->rows;
			$terms = array_filter(preg_split('/[^a-z0-9]+/', mb_strtolower($hint), -1, PREG_SPLIT_NO_EMPTY) ?: [], static fn($w) => strlen($w) >= 2);
			foreach ($rows as $r) {
				$dist = sqrt(pow($rgb[0] - (int)$r['avg_r'], 2) + pow($rgb[1] - (int)$r['avg_g'], 2) + pow($rgb[2] - (int)$r['avg_b'], 2));
				$colorScore = max(0.0, 1.0 - ($dist / 442.0));
				$kwScore = 0.0;
				$hay = mb_strtolower((string)$r['tags_text']);
				foreach ($terms as $t) {
					if (str_contains($hay, $t)) $kwScore += 0.35;
				}
				$total = round(min(0.99, ($terms ? 0.55 * $colorScore + min(0.65, $kwScore) : $colorScore)), 2);
				$cleanName = html_entity_decode((string)$r['name'], ENT_QUOTES, 'UTF-8');
				$results[] = [
					'product_id'  => (int)$r['product_id'],
					'name'        => $cleanName,
					'color_label' => (string)$r['color_label'],
					'price_text'  => $this->currency->format((float)$r['price'], $this->session->data['currency']),
					'thumb'       => $r['image'] ? $this->model_tool_image->resize($r['image'], 200, 200) : $this->model_tool_image->resize('placeholder.png', 200, 200),
					'href'        => $this->url->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . (int)$r['product_id']),
					'score'       => $total
				];
			}
			usort($results, static fn($a, $b) => $b['score'] <=> $a['score']);
			$results = array_slice($results, 0, 8);
		}

		$actionUrl = $this->url->link('extension/aivisualsearch/module/aivisualsearch', 'language=' . $this->config->get('config_language'));
		$html = $data['header'] . '<div class="container my-4">'
			. '<h1><i class="fa-solid fa-camera text-primary me-2"></i>AI Visual Search — Shop by Photo</h1>'
			. '<p class="text-muted">Upload a product photo or choose a color/style swatch to find visually matching in-stock products.</p>'
			. '<div class="card mb-4"><div class="card-body">'
			. '<form method="post" action="' . $actionUrl . '" enctype="multipart/form-data" class="row g-3 align-items-end">'
			. '<div class="col-md-4"><label class="form-label fw-semibold">Upload Photo (PNG/JPG)</label><input type="file" name="photo" accept="image/*" class="form-control"/></div>'
			. '<div class="col-md-3"><label class="form-label fw-semibold">Visual Style / Item Hint</label><input type="text" name="hint" value="' . htmlspecialchars($hint, ENT_QUOTES, 'UTF-8') . '" class="form-control" placeholder="e.g. silver laptop"/></div>'
			. '<div class="col-md-3"><label class="form-label fw-semibold">Quick Color Preset</label><select name="preset_rgb" class="form-select"><option value="">-- From Uploaded Photo --</option><option value="220,225,230"' . ($presetRgb === '220,225,230' ? ' selected' : '') . '>Silver / White Hardware</option><option value="40,42,46"' . ($presetRgb === '40,42,46' ? ' selected' : '') . '>Matte Black Electronics</option><option value="130,90,60"' . ($presetRgb === '130,90,60' ? ' selected' : '') . '>Warm Espresso / Craft</option></select></div>'
			. '<div class="col-md-2"><button type="submit" id="avs-submit-btn" class="btn btn-primary w-100"><i class="fa-solid fa-magnifying-glass me-1"></i> Match</button></div>'
			. '</form></div></div>';

		if ($results) {
			$rgbBadge = $detectedRgb ? ' <span class="badge bg-dark">RGB(' . implode(',', $detectedRgb) . ')</span>' : '';
			$html .= '<h3>Visual Matches' . $rgbBadge . '</h3><div class="row row-cols-1 row-cols-sm-2 row-cols-md-4 g-3">';
			foreach ($results as $r) {
				$html .= '<div class="col"><div class="card h-100 border-primary">'
					. '<a href="' . $r['href'] . '"><img src="' . $r['thumb'] . '" class="card-img-top p-2" style="max-height:160px;object-fit:contain;" alt="' . htmlspecialchars($r['name'], ENT_QUOTES, 'UTF-8') . '"/></a>'
					. '<div class="card-body d-flex flex-column"><h6 class="card-title"><a href="' . $r['href'] . '" class="text-decoration-none">' . htmlspecialchars($r['name'], ENT_QUOTES, 'UTF-8') . '</a></h6>'
					. '<div class="small text-muted mb-2">' . htmlspecialchars($r['color_label'], ENT_QUOTES, 'UTF-8') . '</div>'
					. '<div class="mt-auto d-flex justify-content-between align-items-center"><strong>' . htmlspecialchars($r['price_text'], ENT_QUOTES, 'UTF-8') . '</strong><span class="badge bg-success">Match ' . (int)($r['score'] * 100) . '%</span></div>'
					. '</div></div></div>';
			}
			$html .= '</div>';
		}
		$html .= '</div>' . $data['footer'];
		$this->response->setOutput($html);
	}
}
