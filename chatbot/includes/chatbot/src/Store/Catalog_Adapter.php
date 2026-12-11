<?php
/**
 * A store's catalog (Store plan, section 3.1): categories, product lists and one product, in the
 * shared product shape (Product::shape()). Adapters implement it next to Store_Adapter.
 *
 * Every method returns only what visitors may see: published, not password-protected, visible in
 * the catalog (or in search, for search()).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Catalog of a store.
 */
interface Catalog_Adapter {

	/**
	 * Product categories.
	 *
	 * @param int   $parent_id  Parent term id (0 = top level); -1 = all levels.
	 * @param int[] $exclude Term ids to leave out.
	 * @return array[] Each: id, slug, name, count, has_children.
	 */
	public function categories( $parent_id = -1, array $exclude = array() );

	/**
	 * A page of products.
	 *
	 * Arguments: list ('search', 'category', 'featured', 'sale', 'latest', 'ids'), query (words, for
	 * search), category (term id), ids (kept in this order), offset, limit, orderby ('relevance',
	 * 'title', 'date', 'price', 'popularity', 'rand'), order ('ASC', 'DESC'), in_stock (only products
	 * in stock), exclude_categories (term ids), language (visitor's language code); optional
	 * categories and tags (term ids: products in any of them), limit_categories and limit_tags (term
	 * ids: products in any of them; applied together with categories and tags, so these narrow
	 * within the limits), attributes (taxonomy => term ids, WooCommerce pa_*), exclude (product ids).
	 *
	 * @param array $args Arguments (see above).
	 * @return array{items: array[], total: int} Items in the product shape; total = all matches.
	 */
	public function products( array $args );

	/**
	 * One product in the product shape, or null when visitors may not see it.
	 *
	 * @param int $id Product id.
	 * @return array|null
	 */
	public function product( $id );
}
