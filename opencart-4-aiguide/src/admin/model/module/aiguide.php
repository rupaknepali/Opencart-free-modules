<?php
namespace Opencart\Admin\Model\Extension\Aiguide\Module;
/**
 * Admin Model for AIGuide: synthesizes oc_product_attribute specs, price tiers & Q&A schemas per category.
 */
class Aiguide extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aiguide_category` (
			`category_id` int(11) NOT NULL,
			`category_name` varchar(255) NOT NULL,
			`product_count` int(11) NOT NULL DEFAULT '0',
			`price_min` varchar(64) NOT NULL DEFAULT '',
			`price_max` varchar(64) NOT NULL DEFAULT '',
			`guide_html` text NOT NULL,
			`faq_json` text NOT NULL,
			`date_generated` datetime NOT NULL,
			PRIMARY KEY (`category_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	private function aiIntro(string $catName, int $count, string $minFmt, string $maxFmt, string $picks, string $mode, string $apiKey): string {
		$fallback = "Comparing {$count} in-stock {$catName} option(s) ranging from {$minFmt} to {$maxFmt}. Top catalog picks include {$picks}.";
		if ($mode === 'local' || $apiKey === '' || !function_exists('curl_init')) {
			return $fallback;
		}
		$prompt = "Write one concise buying-advisor sentence (<30 words) comparing {$count} {$catName} items from {$minFmt} to {$maxFmt}, highlighting {$picks}.";
		if ($mode === 'openai') {
			$ch = curl_init('https://api.openai.com/v1/chat/completions');
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
				CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
				CURLOPT_POSTFIELDS => json_encode(['model' => 'gpt-4o-mini', 'messages' => [['role' => 'user', 'content' => $prompt]]]),
				CURLOPT_TIMEOUT => 6
			]);
			$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
			if ($resp && $code === 200) {
				$d = json_decode((string)$resp, true);
				$t = trim((string)($d['choices'][0]['message']['content'] ?? ''));
				if ($t !== '') return $t;
			}
		} elseif ($mode === 'gemini') {
			$ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=' . rawurlencode($apiKey));
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
				CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
				CURLOPT_POSTFIELDS => json_encode(['contents' => [['parts' => [['text' => $prompt]]]]]),
				CURLOPT_TIMEOUT => 6
			]);
			$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
			if ($resp && $code === 200) {
				$d = json_decode((string)$resp, true);
				$t = trim((string)($d['candidates'][0]['content']['parts'][0]['text'] ?? ''));
				if ($t !== '') return $t;
			}
		}
		return $fallback;
	}

	public function generateAllGuides(): int {
		$this->ensureTables();
		$langId = (int)$this->config->get('config_language_id');
		$currency = (string)($this->config->get('config_currency') ?: 'USD');
		$mode = (string)($this->config->get('module_aiguide_mode') ?: 'local');
		$apiKey = (string)$this->config->get('module_aiguide_api_key');

		$cats = $this->db->query("SELECT c.category_id, cd.name
			FROM `" . DB_PREFIX . "category` c
			INNER JOIN `" . DB_PREFIX . "category_description` cd ON (cd.category_id = c.category_id AND cd.language_id = '" . $langId . "')
			WHERE c.status = '1'")->rows;

		$cnt = 0;
		foreach ($cats as $cat) {
			$cid = (int)$cat['category_id'];
			$catName = html_entity_decode((string)$cat['name'], ENT_QUOTES, 'UTF-8');
			$prods = $this->db->query("SELECT p.product_id, pd.name, p.price, p.model
				FROM `" . DB_PREFIX . "product_to_category` ptc
				INNER JOIN `" . DB_PREFIX . "product` p ON (p.product_id = ptc.product_id AND p.status = '1')
				LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "')
				WHERE ptc.category_id = '" . $cid . "' ORDER BY p.price ASC")->rows;
			if (!$prods) continue;

			$prices = array_map(static fn($r) => (float)$r['price'], $prods);
			$minFmt = $this->currency->format(min($prices), $currency);
			$maxFmt = $this->currency->format(max($prices), $currency);
			$budgetPick = html_entity_decode((string)$prods[0]['name'], ENT_QUOTES, 'UTF-8');
			$flagshipPick = html_entity_decode((string)$prods[count($prods) - 1]['name'], ENT_QUOTES, 'UTF-8');

			$pids = implode(',', array_map(static fn($r) => (int)$r['product_id'], $prods));
			$attrs = $this->db->query("SELECT ad.name AS attr_name, GROUP_CONCAT(DISTINCT pa.text SEPARATOR ', ') AS vals
				FROM `" . DB_PREFIX . "product_attribute` pa
				INNER JOIN `" . DB_PREFIX . "attribute_description` ad ON (ad.attribute_id = pa.attribute_id AND ad.language_id = '" . $langId . "')
				WHERE pa.product_id IN (" . $pids . ") AND pa.language_id = '" . $langId . "'
				GROUP BY pa.attribute_id, ad.name LIMIT 5")->rows;

			$intro = $this->aiIntro($catName, count($prods), $minFmt, $maxFmt, $budgetPick . ' & ' . $flagshipPick, $mode, $apiKey);
			$specItems = '';
			foreach ($attrs as $a) {
				$specItems .= '<li><strong>' . htmlspecialchars(html_entity_decode((string)$a['attr_name'], ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8') . ':</strong> ' . htmlspecialchars(html_entity_decode((string)$a['vals'], ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8') . '</li>';
			}
			$html = '<p class="mb-2">' . htmlspecialchars($intro, ENT_QUOTES, 'UTF-8') . '</p>'
				. '<div class="row g-2 small"><div class="col-md-6"><ul class="mb-0">'
				. '<li><strong>Price Tier Spread:</strong> ' . htmlspecialchars($minFmt . ' – ' . $maxFmt, ENT_QUOTES, 'UTF-8') . '</li>'
				. '<li><strong>Entry Pick:</strong> ' . htmlspecialchars($budgetPick . ' (' . $minFmt . ')', ENT_QUOTES, 'UTF-8') . '</li>'
				. '<li><strong>Flagship Option:</strong> ' . htmlspecialchars($flagshipPick . ' (' . $maxFmt . ')', ENT_QUOTES, 'UTF-8') . '</li>'
				. '</ul></div>'
				. ($specItems !== '' ? '<div class="col-md-6"><ul class="mb-0">' . $specItems . '</ul></div>' : '')
				. '</div>';

			$faq = json_encode([
				'@context'   => 'https://schema.org',
				'@type'      => 'FAQPage',
				'mainEntity' => [
					[
						'@type' => 'Question',
						'name'  => 'What is the price range for ' . $catName . ' products?',
						'acceptedAnswer' => ['@type' => 'Answer', 'text' => $catName . ' models in this catalog range from ' . $minFmt . ' (' . $budgetPick . ') up to ' . $maxFmt . ' (' . $flagshipPick . ').']
					],
					[
						'@type' => 'Question',
						'name'  => 'How many ' . $catName . ' models are currently available?',
						'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'There are ' . count($prods) . ' active ' . $catName . ' product(s) compared in this category.']
					]
				]
			], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

			$this->db->query("REPLACE INTO `" . DB_PREFIX . "aiguide_category` SET
				`category_id` = '" . $cid . "',
				`category_name` = '" . $this->db->escape($catName) . "',
				`product_count` = '" . count($prods) . "',
				`price_min` = '" . $this->db->escape($minFmt) . "',
				`price_max` = '" . $this->db->escape($maxFmt) . "',
				`guide_html` = '" . $this->db->escape($html) . "',
				`faq_json` = '" . $this->db->escape($faq) . "',
				`date_generated` = NOW()");
			$cnt++;
		}
		return $cnt;
	}

	public function getGuides(): array {
		$this->ensureTables();
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "aiguide_category` ORDER BY `product_count` DESC, `category_name` ASC")->rows;
	}
}
