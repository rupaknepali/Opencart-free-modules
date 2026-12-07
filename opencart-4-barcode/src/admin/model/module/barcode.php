<?php
namespace Opencart\Admin\Model\Extension\Barcode\Module;
/**
 * Barcode Labels and Scanner: product codes, product lookup and the barcode encoder (EAN-13, UPC-A, Code 128 as SVG).
 */
class Barcode extends \Opencart\System\Engine\Model {
	// Code 128 bar/space widths for values 0-105, then the stop pattern (106).
	private const CODE128 = [
		'212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
		'221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
		'221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
		'212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
		'231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
		'231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
		'314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
		'112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
		'111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
		'214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
		'114131', '311141', '411131', '211412', '211214', '211232', '2331112'
	];

	// EAN-13 left-hand odd (L) patterns; G and R are derived from them.
	private const EAN_L = ['0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011'];

	// Which of the six left digits use G instead of L, by the first digit.
	private const EAN_PARITY = ['LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL'];

	/**
	 * The codes of one product: SKU, UPC, EAN, ... from oc_product_code (OpenCart 4.1), plus the model.
	 */
	public function getCodes(int $product_id): array {
		$codes = [];

		$query = $this->db->query("SELECT `code`, `value` FROM `" . DB_PREFIX . "product_code` WHERE `product_id` = '" . (int)$product_id . "' AND `value` != ''");

		foreach ($query->rows as $row) {
			// Saved from the product form HTML-encoded (A&B as A&amp;B): return the real text.
			$codes[strtoupper($row['code'])] = trim(html_entity_decode($row['value'], ENT_QUOTES, 'UTF-8'));
		}

		$model = $this->db->query("SELECT `model` FROM `" . DB_PREFIX . "product` WHERE `product_id` = '" . (int)$product_id . "'")->row;

		if ($model && trim($model['model']) !== '') {
			$codes['MODEL'] = trim(html_entity_decode($model['model'], ENT_QUOTES, 'UTF-8'));
		}

		return $codes;
	}

	/**
	 * The value to print: the first code in the chosen order that the product has.
	 */
	public function pickCode(array $codes, array $order): array {
		foreach ($order as $source) {
			if (!empty($codes[$source])) {
				return ['source' => $source, 'value' => $codes[$source]];
			}
		}

		return ['source' => '', 'value' => ''];
	}

	/**
	 * Find products whose SKU, UPC, EAN, JAN, ISBN, MPN or model is exactly the scanned text.
	 */
	public function findByCode(string $code): array {
		$code = trim($code);

		if ($code === '') {
			return [];
		}

		// Scanners often read a UPC-A as EAN-13 with a leading 0, and the other way round.
		$values = [$code];

		if (preg_match('/^0\d{12}$/', $code)) {
			$values[] = substr($code, 1);
		} elseif (preg_match('/^\d{12}$/', $code)) {
			$values[] = '0' . $code;
		}

		// Codes are saved HTML-encoded, so A&B is stored as A&amp;B.
		$values[] = htmlspecialchars($code, ENT_COMPAT, 'UTF-8');

		$in = implode(',', array_map(fn($v) => "'" . $this->db->escape($v) . "'", array_unique($values)));

		$query = $this->db->query("SELECT DISTINCT p.`product_id` FROM `" . DB_PREFIX . "product` p
			LEFT JOIN `" . DB_PREFIX . "product_code` pc ON (pc.`product_id` = p.`product_id`)
			WHERE p.`model` IN (" . $in . ") OR pc.`value` IN (" . $in . ")
			ORDER BY p.`product_id` LIMIT 10");

		return array_column($query->rows, 'product_id');
	}

	public function getProduct(int $product_id): array {
		$query = $this->db->query("SELECT p.`product_id`, p.`model`, p.`quantity`, p.`price`, p.`tax_class_id`, p.`image`, p.`status`, p.`subtract`, pd.`name` FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.`product_id` = p.`product_id` AND pd.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE p.`product_id` = '" . (int)$product_id . "'");

		return $query->row;
	}

	/**
	 * The price a guest pays today: an active special, else a quantity-1 discount, else the product price.
	 * Same rules as the store front (catalog/model/catalog/product.php in OpenCart 4.1).
	 */
	public function getShelfPrice(int $product_id): float {
		$price = "(CASE WHEN `d`.`type` = 'P' THEN (`p`.`price` - (`p`.`price` * (`d`.`price` / 100))) WHEN `d`.`type` = 'S' THEN (`p`.`price` - `d`.`price`) ELSE `d`.`price` END)";
		$when = "`d`.`product_id` = `p`.`product_id` AND `d`.`customer_group_id` = '" . (int)$this->config->get('config_customer_group_id') . "' AND `d`.`quantity` = '1' AND (`d`.`date_start` = '0000-00-00' OR `d`.`date_start` < NOW()) AND (`d`.`date_end` = '0000-00-00' OR `d`.`date_end` > NOW())";

		$query = $this->db->query("SELECT `p`.`price`,
			(SELECT " . $price . " FROM `" . DB_PREFIX . "product_discount` `d` WHERE " . $when . " AND `d`.`special` = '1' ORDER BY `d`.`priority` ASC, `d`.`price` ASC LIMIT 1) AS `special`,
			(SELECT " . $price . " FROM `" . DB_PREFIX . "product_discount` `d` WHERE " . $when . " AND `d`.`special` = '0' ORDER BY `d`.`priority` ASC, `d`.`price` ASC LIMIT 1) AS `discount`
			FROM `" . DB_PREFIX . "product` `p` WHERE `p`.`product_id` = '" . (int)$product_id . "'");

		if (!$query->num_rows) {
			return 0.0;
		}

		if ($query->row['special'] !== null) {
			return (float)$query->row['special'];
		}

		return (float)($query->row['discount'] !== null ? $query->row['discount'] : $query->row['price']);
	}

	/**
	 * Add to (or subtract from) the stock in one query, so two scanners can't overwrite each other.
	 */
	public function addQuantity(int $product_id, int $delta): int {
		$this->db->query("UPDATE `" . DB_PREFIX . "product` SET `quantity` = (`quantity` + " . (int)$delta . "), `date_modified` = NOW() WHERE `product_id` = '" . (int)$product_id . "'");

		return (int)$this->db->query("SELECT `quantity` FROM `" . DB_PREFIX . "product` WHERE `product_id` = '" . (int)$product_id . "'")->row['quantity'];
	}

	public function setQuantity(int $product_id, int $quantity): int {
		$this->db->query("UPDATE `" . DB_PREFIX . "product` SET `quantity` = '" . (int)$quantity . "', `date_modified` = NOW() WHERE `product_id` = '" . (int)$product_id . "'");

		return $quantity;
	}

	/**
	 * Which symbology a value gets: EAN-13 or UPC-A when the digits and check digit are valid, otherwise Code 128.
	 */
	public function type(string $value): string {
		if (preg_match('/^\d{13}$/', $value) && $this->checkDigit(substr($value, 0, 12)) == $value[12]) {
			return 'EAN-13';
		}

		if (preg_match('/^\d{12}$/', $value) && $this->checkDigit('0' . substr($value, 0, 11)) == $value[11]) {
			return 'UPC-A';
		}

		if ($value !== '' && preg_match('/^[\x20-\x7E]+$/', $value) && strlen($value) <= 48) {
			return 'Code 128';
		}

		return '';
	}

	/**
	 * GS1 check digit for the first 12 (EAN-13) or 11 (UPC-A, with a leading 0) digits.
	 */
	public function checkDigit(string $digits): int {
		$sum = 0;

		for ($i = 0, $n = strlen($digits); $i < $n; $i++) {
			$sum += (int)$digits[$i] * ($i % 2 ? 3 : 1);
		}

		return (10 - $sum % 10) % 10;
	}

	/**
	 * The barcode as an SVG string, one SVG unit per module; it scales to the box it is placed in.
	 */
	public function svg(string $value, int $height = 50): string {
		$type = $this->type($value);

		if ($type == 'EAN-13' || $type == 'UPC-A') {
			$bits = $this->ean13($type == 'UPC-A' ? '0' . $value : $value);
		} elseif ($type == 'Code 128') {
			$bits = $this->code128($value);
		} else {
			return '';
		}

		$quiet = 10;
		$width = strlen($bits) + $quiet * 2;
		$rects = '';
		$x = 0;

		// Join neighbouring dark modules into one rectangle.
		while ($x < strlen($bits)) {
			if ($bits[$x] == '1') {
				$start = $x;

				while ($x < strlen($bits) && $bits[$x] == '1') {
					$x++;
				}

				$rects .= '<rect x="' . ($start + $quiet) . '" y="0" width="' . ($x - $start) . '" height="' . $height . '"/>';
			} else {
				$x++;
			}
		}

		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $width . ' ' . $height . '" preserveAspectRatio="none" shape-rendering="crispEdges" role="img" aria-label="' . htmlspecialchars($type . ' ' . $value) . '"><rect width="100%" height="100%" fill="#fff"/><g fill="#000">' . $rects . '</g></svg>';
	}

	/**
	 * EAN-13 as a string of modules (1 = bar). UPC-A is EAN-13 with a leading zero.
	 */
	private function ean13(string $digits): string {
		$parity = self::EAN_PARITY[(int)$digits[0]];
		$bits = '101';

		for ($i = 1; $i <= 6; $i++) {
			$l = self::EAN_L[(int)$digits[$i]];

			// G = the R pattern reversed; R = L inverted.
			$bits .= $parity[$i - 1] == 'L' ? $l : strrev(strtr($l, '01', '10'));
		}

		$bits .= '01010';

		for ($i = 7; $i <= 12; $i++) {
			$bits .= strtr(self::EAN_L[(int)$digits[$i]], '01', '10');
		}

		return $bits . '101';
	}

	/**
	 * Code 128 as a string of modules. All-digit text of even length uses code set C (two digits per symbol),
	 * everything else code set B.
	 */
	private function code128(string $text): string {
		if (preg_match('/^(\d\d){2,}$/', $text)) {
			$values = [105];

			foreach (str_split($text, 2) as $pair) {
				$values[] = (int)$pair;
			}
		} else {
			$values = [104];

			foreach (str_split($text) as $char) {
				$values[] = ord($char) - 32;
			}
		}

		$sum = $values[0];

		for ($i = 1, $n = count($values); $i < $n; $i++) {
			$sum += $values[$i] * $i;
		}

		$values[] = $sum % 103;
		$values[] = 106;

		$bits = '';

		foreach ($values as $value) {
			$bar = true;

			foreach (str_split(self::CODE128[$value]) as $w) {
				$bits .= str_repeat($bar ? '1' : '0', (int)$w);
				$bar = !$bar;
			}
		}

		return $bits;
	}
}
