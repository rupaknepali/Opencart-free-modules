<?php
namespace Opencart\Admin\Model\Extension\Aipricing\Module;
/**
 * Admin Model for AIPricing: margin-guarded dynamic price proposals, batch apply & rollback history.
 */
class Aipricing extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aipricing_proposal` (
			`product_id` int(11) NOT NULL,
			`current_price` decimal(15,4) NOT NULL,
			`cost_basis` decimal(15,4) NOT NULL,
			`proposed_price` decimal(15,4) NOT NULL,
			`current_margin_pct` decimal(6,2) NOT NULL,
			`proposed_margin_pct` decimal(6,2) NOT NULL,
			`action_type` varchar(24) NOT NULL DEFAULT 'HOLD',
			`rationale` varchar(255) NOT NULL DEFAULT '',
			`status` varchar(20) NOT NULL DEFAULT 'pending',
			`date_generated` datetime NOT NULL,
			PRIMARY KEY (`product_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aipricing_history` (
			`hist_id` int(11) NOT NULL AUTO_INCREMENT,
			`product_id` int(11) NOT NULL,
			`old_price` decimal(15,4) NOT NULL,
			`new_price` decimal(15,4) NOT NULL,
			`action_type` varchar(24) NOT NULL DEFAULT '',
			`date_applied` datetime NOT NULL,
			PRIMARY KEY (`hist_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function generateProposals(float $minMarginPct = 20.0, float $maxUpPct = 8.0, float $maxDownPct = 10.0, float $fallbackCostPct = 60.0): array {
		$this->ensureTables();
		$hasDropship = (bool)$this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "dropshippo_product'")->row;
		$dropCosts = [];
		if ($hasDropship) {
			foreach ($this->db->query("SELECT `product_id`, `cost` FROM `" . DB_PREFIX . "dropshippo_product`")->rows as $dc) {
				$dropCosts[(int)$dc['product_id']] = (float)$dc['cost'];
			}
		}

		$s30 = [];
		foreach ($this->db->query("SELECT op.product_id, SUM(op.quantity) AS q FROM `" . DB_PREFIX . "order_product` op INNER JOIN `" . DB_PREFIX . "order` o ON (o.order_id = op.order_id AND o.order_status_id > '0' AND o.date_added >= DATE_SUB(NOW(), INTERVAL 30 DAY)) GROUP BY op.product_id")->rows as $r) {
			$s30[(int)$r['product_id']] = (int)$r['q'];
		}

		$products = $this->db->query("SELECT `product_id`, `price`, `quantity` FROM `" . DB_PREFIX . "product` WHERE `status` = '1' AND `price` > 0 ORDER BY `product_id` ASC")->rows;
		$this->db->query("TRUNCATE TABLE `" . DB_PREFIX . "aipricing_proposal`");
		$changes = 0;

		foreach ($products as $p) {
			$pid = (int)$p['product_id'];
			$cur = round((float)$p['price'], 2);
			$qty = (int)$p['quantity'];
			$sold = (int)($s30[$pid] ?? 0);
			$cost = round($dropCosts[$pid] ?? ($cur * ($fallbackCostPct / 100.0)), 2);
			$curMargin = max(0.0, (($cur - $cost) / $cur) * 100.0);

			$floorPrice = $cost > 0 ? round($cost / max(0.05, (1.0 - ($minMarginPct / 100.0))), 2) : 0.01;
			$proposed = $cur;
			$action = 'HOLD';
			$rationale = "Balanced margin (" . round($curMargin, 1) . "%) & stock ({$qty}).";

			if ($sold >= 2 && $qty > 0 && $qty <= 120) {
				$pct = min($maxUpPct, $sold >= 10 ? $maxUpPct : 5.0);
				$proposed = round($cur * (1.0 + ($pct / 100.0)), 2);
				$action = 'SURGE LIFT';
				$rationale = "High velocity ({$sold} sold/30d) + finite stock ({$qty}) -> +{$pct}% margin lift.";
			} elseif ($sold === 0 && $qty >= 50 && $cur > $floorPrice) {
				$raw = round($cur * (1.0 - ($maxDownPct / 100.0)), 2);
				$proposed = max($floorPrice, $raw);
				if ($proposed < $cur) {
					$action = 'OVERSTOCK';
					$rationale = "Overstock ({$qty} units, 0 recent sales) -> bounded clearance above {$minMarginPct}% floor.";
				}
			} elseif ($cur < $floorPrice) {
				$proposed = $floorPrice;
				$action = 'MARGIN FLOOR';
				$rationale = "Below {$minMarginPct}% margin guardrail -> raise to protect profit.";
			}

			if ($proposed !== $cur) {
				$changes++;
			}
			$newMargin = $proposed > 0 ? round((($proposed - $cost) / $proposed) * 100.0, 2) : 0.0;

			$this->db->query("INSERT INTO `" . DB_PREFIX . "aipricing_proposal` SET
				`product_id` = '" . $pid . "',
				`current_price` = '" . $cur . "',
				`cost_basis` = '" . $cost . "',
				`proposed_price` = '" . $proposed . "',
				`current_margin_pct` = '" . round($curMargin, 2) . "',
				`proposed_margin_pct` = '" . $newMargin . "',
				`action_type` = '" . $this->db->escape($action) . "',
				`rationale` = '" . $this->db->escape($rationale) . "',
				`status` = 'pending',
				`date_generated` = NOW()");
		}
		return ['total' => count($products), 'changes' => $changes, 'dropship_synced' => $hasDropship];
	}

	public function applyProposals(): int {
		$this->ensureTables();
		$rows = $this->db->query("SELECT * FROM `" . DB_PREFIX . "aipricing_proposal` WHERE `status` = 'pending' AND `proposed_price` <> `current_price`")->rows;
		$cnt = 0;
		foreach ($rows as $r) {
			$pid = (int)$r['product_id'];
			$this->db->query("INSERT INTO `" . DB_PREFIX . "aipricing_history` SET
				`product_id` = '" . $pid . "',
				`old_price` = '" . (float)$r['current_price'] . "',
				`new_price` = '" . (float)$r['proposed_price'] . "',
				`action_type` = '" . $this->db->escape((string)$r['action_type']) . "',
				`date_applied` = NOW()");
			$this->db->query("UPDATE `" . DB_PREFIX . "product` SET `price` = '" . (float)$r['proposed_price'] . "' WHERE `product_id` = '" . $pid . "'");
			$this->db->query("UPDATE `" . DB_PREFIX . "aipricing_proposal` SET `status` = 'applied' WHERE `product_id` = '" . $pid . "'");
			$cnt++;
		}
		return $cnt;
	}

	public function rollbackLast(): int {
		$this->ensureTables();
		$rows = $this->db->query("SELECT h1.* FROM `" . DB_PREFIX . "aipricing_history` h1
			INNER JOIN (SELECT `product_id`, MAX(`hist_id`) AS max_id FROM `" . DB_PREFIX . "aipricing_history` GROUP BY `product_id`) h2
			ON (h1.hist_id = h2.max_id)
			INNER JOIN `" . DB_PREFIX . "product` p ON (p.product_id = h1.product_id AND ABS(p.price - h1.new_price) < 0.01)")->rows;
		$cnt = 0;
		foreach ($rows as $r) {
			$this->db->query("UPDATE `" . DB_PREFIX . "product` SET `price` = '" . (float)$r['old_price'] . "' WHERE `product_id` = '" . (int)$r['product_id'] . "'");
			$this->db->query("UPDATE `" . DB_PREFIX . "aipricing_proposal` SET `status` = 'rolled_back' WHERE `product_id` = '" . (int)$r['product_id'] . "'");
			$cnt++;
		}
		return $cnt;
	}

	public function getProposals(int $limit = 40): array {
		$this->ensureTables();
		$langId = (int)$this->config->get('config_language_id');
		return $this->db->query("SELECT pr.*, pd.name, p.quantity
			FROM `" . DB_PREFIX . "aipricing_proposal` pr
			LEFT JOIN `" . DB_PREFIX . "product` p ON (p.product_id = pr.product_id)
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = pr.product_id AND pd.language_id = '" . $langId . "')
			ORDER BY FIELD(pr.action_type, 'MARGIN FLOOR', 'SURGE LIFT', 'OVERSTOCK', 'HOLD'), pr.product_id ASC
			LIMIT " . max(1, $limit))->rows;
	}
}
