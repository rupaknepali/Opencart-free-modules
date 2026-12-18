<?php
namespace Opencart\Admin\Model\Extension\Aimerchandising\Module;
/**
 * Admin Model for AIMerchandising: multi-signal scoring, margin lookup (DropshipPO aware), rules & sort_order sync.
 */
class Aimerchandising extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aimerchandising_score` (
			`product_id` int(11) NOT NULL,
			`score` decimal(8,2) NOT NULL DEFAULT '0.00',
			`velocity_30d` int(11) NOT NULL DEFAULT '0',
			`conversion_pct` decimal(6,2) NOT NULL DEFAULT '0.00',
			`margin_pct` decimal(6,2) NOT NULL DEFAULT '0.00',
			`stock_qty` int(11) NOT NULL DEFAULT '0',
			`badge_label` varchar(64) NOT NULL DEFAULT '',
			`pinned` tinyint(1) NOT NULL DEFAULT '0',
			`old_sort_order` int(11) NOT NULL DEFAULT '0',
			`new_sort_order` int(11) NOT NULL DEFAULT '0',
			`rationale` varchar(255) NOT NULL DEFAULT '',
			`date_scored` datetime NOT NULL,
			PRIMARY KEY (`product_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aimerchandising_rule` (
			`rule_id` int(11) NOT NULL AUTO_INCREMENT,
			`name` varchar(128) NOT NULL,
			`category_id` int(11) NOT NULL DEFAULT '0',
			`keyword` varchar(64) NOT NULL DEFAULT '',
			`min_margin_pct` decimal(5,2) NOT NULL DEFAULT '0.00',
			`min_stock` int(11) NOT NULL DEFAULT '1',
			`badge_text` varchar(64) NOT NULL DEFAULT '',
			`pin_top` tinyint(1) NOT NULL DEFAULT '0',
			`status` tinyint(1) NOT NULL DEFAULT '1',
			PRIMARY KEY (`rule_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function seedDefaultRuleIfEmpty(): void {
		$this->ensureTables();
		$cnt = (int)($this->db->query("SELECT COUNT(*) AS cnt FROM `" . DB_PREFIX . "aimerchandising_rule`")->row['cnt'] ?? 0);
		if ($cnt === 0) {
			$this->addRule('High Margin In-Stock Heroes', 0, '', 25.0, 5, 'High Margin Pick', 1);
		}
	}

	public function addRule(string $name, int $catId, string $keyword, float $minMargin, int $minStock, string $badge, int $pinTop): void {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "aimerchandising_rule` SET
			`name` = '" . $this->db->escape($name) . "',
			`category_id` = '" . $catId . "',
			`keyword` = '" . $this->db->escape($keyword) . "',
			`min_margin_pct` = '" . $minMargin . "',
			`min_stock` = '" . $minStock . "',
			`badge_text` = '" . $this->db->escape($badge) . "',
			`pin_top` = '" . (int)(bool)$pinTop . "',
			`status` = '1'");
	}

	public function deleteRule(int $ruleId): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "aimerchandising_rule` WHERE `rule_id` = '" . $ruleId . "'");
	}

	public function getRules(): array {
		$this->ensureTables();
		$langId = (int)$this->config->get('config_language_id');
		return $this->db->query("SELECT r.*, cd.name AS category_name
			FROM `" . DB_PREFIX . "aimerchandising_rule` r
			LEFT JOIN `" . DB_PREFIX . "category_description` cd ON (cd.category_id = r.category_id AND cd.language_id = '" . $langId . "')
			ORDER BY r.rule_id ASC")->rows;
	}

	public function scoreCatalog(array $weights = []): array {
		$this->ensureTables();
		$wVel = (float)($weights['vel'] ?? 0.35);
		$wConv = (float)($weights['conv'] ?? 0.25);
		$wMarg = (float)($weights['margin'] ?? 0.25);
		$wStock = (float)($weights['stock'] ?? 0.15);
		$defaultCostPct = max(10.0, min(95.0, (float)($weights['default_cost_pct'] ?? 60.0)));

		$hasDropship = (bool)$this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "dropshippo_product'")->row;
		$dropCosts = [];
		if ($hasDropship) {
			foreach ($this->db->query("SELECT `product_id`, `cost` FROM `" . DB_PREFIX . "dropshippo_product`")->rows as $dc) {
				$dropCosts[(int)$dc['product_id']] = (float)$dc['cost'];
			}
		}

		$velRows = $this->db->query("SELECT op.product_id, SUM(op.quantity) AS sold_qty
			FROM `" . DB_PREFIX . "order_product` op
			INNER JOIN `" . DB_PREFIX . "order` o ON (o.order_id = op.order_id AND o.order_status_id > '0' AND o.date_added >= DATE_SUB(NOW(), INTERVAL 30 DAY))
			GROUP BY op.product_id")->rows;
		$velMap = [];
		$maxVel = 1;
		foreach ($velRows as $vr) {
			$q = (int)$vr['sold_qty'];
			$velMap[(int)$vr['product_id']] = $q;
			if ($q > $maxVel) {
				$maxVel = $q;
			}
		}

		$rules = $this->db->query("SELECT * FROM `" . DB_PREFIX . "aimerchandising_rule` WHERE `status` = '1'")->rows;
		$langId = (int)$this->config->get('config_language_id');
		$hasReport = (bool)$this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "product_report'")->row;
		$viewSel = $hasReport ? "(SELECT COUNT(*) FROM `" . DB_PREFIX . "product_report` pr WHERE pr.product_id = p.product_id) AS viewed" : "0 AS viewed";
		$products = $this->db->query("SELECT p.product_id, p.price, p.quantity, p.sort_order, " . $viewSel . ", pd.name,
				(SELECT GROUP_CONCAT(ptc.category_id) FROM `" . DB_PREFIX . "product_to_category` ptc WHERE ptc.product_id = p.product_id) AS cat_ids
			FROM `" . DB_PREFIX . "product` p
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "')
			WHERE p.status = '1'")->rows;

		$prevOld = [];
		foreach ($this->db->query("SELECT `product_id`, `old_sort_order` FROM `" . DB_PREFIX . "aimerchandising_score`")->rows as $pr) {
			$prevOld[(int)$pr['product_id']] = (int)$pr['old_sort_order'];
		}

		$scored = [];
		foreach ($products as $p) {
			$pid = (int)$p['product_id'];
			$price = max(0.01, (float)$p['price']);
			$qty = (int)$p['quantity'];
			$sold = (int)($velMap[$pid] ?? 0);
			$views = max(1, (int)$p['viewed']);
			$convPct = min(100.0, ($sold / $views) * 100.0);

			$cost = $dropCosts[$pid] ?? ($price * ($defaultCostPct / 100.0));
			$marginPct = max(0.0, min(99.0, (($price - $cost) / $price) * 100.0));

			$velScore = ($sold / $maxVel) * 100.0;
			$convScore = min(100.0, $convPct * 5.0);
			$stockScore = $qty <= 0 ? -100.0 : min(100.0, $qty * 5.0);

			$totalScore = ($wVel * $velScore) + ($wConv * $convScore) + ($wMarg * $marginPct) + ($wStock * $stockScore);
			$badge = '';
			$pinned = 0;
			$catList = array_filter(explode(',', (string)$p['cat_ids']));

			foreach ($rules as $r) {
				$catMatch = ((int)$r['category_id'] === 0) || in_array((string)$r['category_id'], $catList, true);
				$kwMatch = (trim((string)$r['keyword']) === '') || str_contains(mb_strtolower((string)$p['name']), mb_strtolower(trim((string)$r['keyword'])));
				if ($catMatch && $kwMatch && $marginPct >= (float)$r['min_margin_pct'] && $qty >= (int)$r['min_stock']) {
					$totalScore += 25.0;
					if ($badge === '' && trim((string)$r['badge_text']) !== '') {
						$badge = trim((string)$r['badge_text']);
					}
					if (!empty($r['pin_top'])) {
						$pinned = 1;
						$totalScore += 100.0;
					}
				}
			}

			if ($badge === '' && $sold > 0 && $qty > 0) {
				$badge = 'Trending';
			}
			$rationale = sprintf('30d Sold: %d · Margin: %.1f%% · Stock: %d', $sold, $marginPct, $qty);
			$scored[] = [
				'product_id'     => $pid,
				'score'          => round($totalScore, 2),
				'velocity_30d'   => $sold,
				'conversion_pct' => round($convPct, 2),
				'margin_pct'     => round($marginPct, 2),
				'stock_qty'      => $qty,
				'badge_label'    => $badge,
				'pinned'         => $pinned,
				'old_sort_order' => $prevOld[$pid] ?? (int)$p['sort_order'],
				'rationale'      => $rationale
			];
		}

		usort($scored, static fn($a, $b) => $b['score'] <=> $a['score']);
		$this->db->query("TRUNCATE TABLE `" . DB_PREFIX . "aimerchandising_score`");
		$rank = 1;
		foreach ($scored as $row) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "aimerchandising_score` SET
				`product_id` = '" . $row['product_id'] . "',
				`score` = '" . $row['score'] . "',
				`velocity_30d` = '" . $row['velocity_30d'] . "',
				`conversion_pct` = '" . $row['conversion_pct'] . "',
				`margin_pct` = '" . $row['margin_pct'] . "',
				`stock_qty` = '" . $row['stock_qty'] . "',
				`badge_label` = '" . $this->db->escape($row['badge_label']) . "',
				`pinned` = '" . $row['pinned'] . "',
				`old_sort_order` = '" . $row['old_sort_order'] . "',
				`new_sort_order` = '" . $rank . "',
				`rationale` = '" . $this->db->escape($row['rationale']) . "',
				`date_scored` = NOW()");
			$rank++;
		}
		return ['count' => count($scored), 'dropship_linked' => $hasDropship];
	}

	public function applySortOrders(): int {
		$rows = $this->db->query("SELECT `product_id`, `new_sort_order` FROM `" . DB_PREFIX . "aimerchandising_score`")->rows;
		$cnt = 0;
		foreach ($rows as $r) {
			$this->db->query("UPDATE `" . DB_PREFIX . "product` SET `sort_order` = '" . (int)$r['new_sort_order'] . "' WHERE `product_id` = '" . (int)$r['product_id'] . "'");
			$cnt++;
		}
		return $cnt;
	}

	public function restoreSortOrders(): int {
		$rows = $this->db->query("SELECT `product_id`, `old_sort_order` FROM `" . DB_PREFIX . "aimerchandising_score`")->rows;
		$cnt = 0;
		foreach ($rows as $r) {
			$this->db->query("UPDATE `" . DB_PREFIX . "product` SET `sort_order` = '" . (int)$r['old_sort_order'] . "' WHERE `product_id` = '" . (int)$r['product_id'] . "'");
			$cnt++;
		}
		return $cnt;
	}

	public function getScoreboard(int $limit = 40): array {
		$this->ensureTables();
		$langId = (int)$this->config->get('config_language_id');
		return $this->db->query("SELECT sc.*, pd.name, p.price, p.sort_order AS live_sort_order
			FROM `" . DB_PREFIX . "aimerchandising_score` sc
			LEFT JOIN `" . DB_PREFIX . "product` p ON (p.product_id = sc.product_id)
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = sc.product_id AND pd.language_id = '" . $langId . "')
			ORDER BY sc.new_sort_order ASC LIMIT " . max(1, $limit))->rows;
	}
}
