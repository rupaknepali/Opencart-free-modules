<?php
namespace Opencart\Extension\Moresort\System\Library;
/**
 * More Sort Options: wraps OpenCart's database object for one storefront request and changes only the
 * ORDER BY of catalog/model/catalog/product getProducts(). OpenCart has no event that can change it, and
 * sorting must happen in SQL so that it works across pages.
 */
class Db extends \Opencart\System\Library\DB {
	private object $inner;
	private string $expression;

	// The parent constructor (which connects to the database) is intentionally not called.
	public function __construct(object $inner, string $expression) {
		$this->inner = $inner;
		$this->expression = $expression;
	}

	public function query(string $sql) {
		return $this->inner->query($this->rewrite($sql));
	}

	public function rewrite(string $sql): string {
		// getProducts() falls back to "ORDER BY p.sort_order" for sort values it doesn't know.
		// The ORDER BY keyword is not part of the pattern, so other extensions may add sort keys in front.
		if (str_starts_with($sql, 'SELECT DISTINCT *, `pd`.`name`, `p`.`image`,')) {
			return preg_replace('/`p`\.`sort_order` (ASC|DESC), LCASE\(`pd`\.`name`\) (ASC|DESC)( LIMIT |$)/', $this->expression . ' DESC, LCASE(`pd`.`name`) ASC$3', $sql, 1);
		}

		return $sql;
	}

	public function escape(string $value): string {
		return $this->inner->escape($value);
	}

	public function countAffected(): int {
		return $this->inner->countAffected();
	}

	public function getLastId(): int {
		return $this->inner->getLastId();
	}

	public function isConnected(): bool {
		return $this->inner->isConnected();
	}
}

/**
 * getProducts() caches its result under md5(SQL), and the SQL for an unknown sort is the same as for
 * the default sort. This wrapper gives product list cache keys their own name while our sort is active.
 * The name includes a hash of the sort expression, so changing a setting (like the days) changes the key.
 */
class Cache extends \Opencart\System\Library\Cache {
	private object $inner;
	private string $prefix;

	public function __construct(object $inner, string $expression) {
		$this->inner = $inner;
		$this->prefix = 'product.moresort_' . substr(md5($expression), 0, 10) . '_';
	}

	private function key(string $key): string {
		// Keys still start with "product." so OpenCart's cache->delete('product') clears them.
		return str_starts_with($key, 'product.') ? $this->prefix . substr($key, 8) : $key;
	}

	public function get(string $key) {
		return $this->inner->get($this->key($key));
	}

	public function set(string $key, $value, int $expire = 0): void {
		$this->inner->set($this->key($key), $value, $expire);
	}

	public function delete(string $key): void {
		$this->inner->delete($key);
	}

	public function clear(): void {
		$this->inner->clear();
	}
}
