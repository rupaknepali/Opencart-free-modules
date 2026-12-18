<?php
namespace Opencart\Admin\Model\Extension\Aivisualsearch\Module;
/**
 * Admin Model for AIVisualSearch: GD dominant RGB extractor & visual catalog indexer.
 */
class Aivisualsearch extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aivisualsearch_index` (
			`product_id` int(11) NOT NULL,
			`avg_r` int(11) NOT NULL DEFAULT '128',
			`avg_g` int(11) NOT NULL DEFAULT '128',
			`avg_b` int(11) NOT NULL DEFAULT '128',
			`color_label` varchar(32) NOT NULL DEFAULT 'Neutral',
			`tags_text` text NOT NULL,
			`date_indexed` datetime NOT NULL,
			PRIMARY KEY (`product_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function extractImageFeatures(string $filePath): array {
		$r = 140; $g = 140; $b = 140;
		if (is_file($filePath) && function_exists('imagecreatefromstring')) {
			$bin = @file_get_contents($filePath);
			$img = $bin ? @imagecreatefromstring($bin) : false;
			if ($img) {
				$thumb = imagecreatetruecolor(8, 8);
				imagecopyresampled($thumb, $img, 0, 0, 0, 0, 8, 8, imagesx($img), imagesy($img));
				$sr = 0; $sg = 0; $sb = 0; $cnt = 0;
				for ($x = 0; $x < 8; $x++) {
					for ($y = 0; $y < 8; $y++) {
						$rgb = imagecolorat($thumb, $x, $y);
						$pr = ($rgb >> 16) & 0xFF; $pg = ($rgb >> 8) & 0xFF; $pb = $rgb & 0xFF;
						// Ignore pure white studio background pixels
						if ($pr > 245 && $pg > 245 && $pb > 245) continue;
						$sr += $pr; $sg += $pg; $sb += $pb; $cnt++;
					}
				}
				if ($cnt > 0) {
					$r = (int)round($sr / $cnt);
					$g = (int)round($sg / $cnt);
					$b = (int)round($sb / $cnt);
				}
				imagedestroy($thumb);
				imagedestroy($img);
			}
		}
		$lum = 0.299 * $r + 0.587 * $g + 0.114 * $b;
		if ($lum > 205) $label = 'Silver/White';
		elseif ($lum < 65) $label = 'Dark/Black';
		elseif ($b > $r + 20 && $b > $g + 10) $label = 'Blue/Cool';
		elseif ($r > $b + 25 && $g >= $b) $label = 'Warm/Amber';
		elseif ($g > $r + 15 && $g > $b + 15) $label = 'Green';
		else $label = 'Slate/Neutral';
		return ['r' => $r, 'g' => $g, 'b' => $b, 'label' => $label];
	}

	public function rebuildVisualIndex(): int {
		$this->ensureTables();
		$langId = (int)$this->config->get('config_language_id');
		$rows = $this->db->query("SELECT p.product_id, p.image, p.model, pd.name,
				(SELECT GROUP_CONCAT(cd.name SEPARATOR ' ') FROM `" . DB_PREFIX . "product_to_category` ptc
				 LEFT JOIN `" . DB_PREFIX . "category_description` cd ON (cd.category_id = ptc.category_id AND cd.language_id = '" . $langId . "')
				 WHERE ptc.product_id = p.product_id) AS cats
			FROM `" . DB_PREFIX . "product` p
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "')
			WHERE p.status = '1'")->rows;
		$this->db->query("TRUNCATE TABLE `" . DB_PREFIX . "aivisualsearch_index`");
		$cnt = 0;
		foreach ($rows as $row) {
			$imgPath = $row['image'] ? (DIR_IMAGE . $row['image']) : '';
			$feat = $this->extractImageFeatures($imgPath);
			$tags = trim(html_entity_decode((string)$row['name'], ENT_QUOTES, 'UTF-8') . ' ' . $row['model'] . ' ' . ($row['cats'] ?? '') . ' ' . $feat['label']);
			$this->db->query("INSERT INTO `" . DB_PREFIX . "aivisualsearch_index` SET
				`product_id` = '" . (int)$row['product_id'] . "',
				`avg_r` = '" . (int)$feat['r'] . "',
				`avg_g` = '" . (int)$feat['g'] . "',
				`avg_b` = '" . (int)$feat['b'] . "',
				`color_label` = '" . $this->db->escape($feat['label']) . "',
				`tags_text` = '" . $this->db->escape($tags) . "',
				`date_indexed` = NOW()");
			$cnt++;
		}
		return $cnt;
	}

	public function getSummary(): array {
		$this->ensureTables();
		$total = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "aivisualsearch_index`")->row['c'] ?? 0);
		return ['total' => $total];
	}

	public function getSampleIndex(int $limit = 20): array {
		$this->ensureTables();
		$langId = (int)$this->config->get('config_language_id');
		return $this->db->query("SELECT vi.*, pd.name
			FROM `" . DB_PREFIX . "aivisualsearch_index` vi
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = vi.product_id AND pd.language_id = '" . $langId . "')
			ORDER BY vi.product_id ASC LIMIT " . max(1, $limit))->rows;
	}
}
