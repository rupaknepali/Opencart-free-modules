<?php
/**
 * More Sort Options for OpenCart 3.0.x: wraps OpenCart's database object for one storefront request and
 * changes only the ORDER BY of catalog/model/catalog/product getProducts(). OpenCart has no event that can
 * change it, and sorting must happen in SQL so that it works across pages.
 */
class MoresortDb {
	private $inner;
	private $expression;

	public function __construct($inner, $expression) {
		$this->inner = $inner;
		$this->expression = $expression;
	}

	public function query($sql) {
		return $this->inner->query($this->rewrite($sql));
	}

	public function rewrite($sql) {
		// getProducts() falls back to "ORDER BY p.sort_order" for sort values it doesn't know.
		if (strpos($sql, 'SELECT p.product_id, (SELECT AVG(rating) AS total FROM ') === 0) {
			return preg_replace('/p\.sort_order (ASC|DESC), LCASE\(pd\.name\) (ASC|DESC)( LIMIT |$)/', $this->expression . ' DESC, LCASE(pd.name) ASC$3', $sql, 1);
		}

		return $sql;
	}

	public function escape($value) {
		return $this->inner->escape($value);
	}

	public function countAffected() {
		return $this->inner->countAffected();
	}

	public function getLastId() {
		return $this->inner->getLastId();
	}

	public function connected() {
		return $this->inner->connected();
	}

	public function __call($method, $args) {
		return call_user_func_array(array($this->inner, $method), $args);
	}
}
