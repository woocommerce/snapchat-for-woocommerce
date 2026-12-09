<?php
/**
 * Tests for the ProductIdCacheBuilder class.
 *
 * @package SnapchatForWooCommerce\Tests\Unit\Admin\Export\Service
 */

namespace SnapchatForWooCommerce\Tests\Unit\Admin\Export\Service;

use WC_Product_Simple;
use WP_UnitTestCase;
use SnapchatForWooCommerce\Admin\Export\Service\ProductIdCacheBuilder;
use SnapchatForWooCommerce\Utils\Storage\Options;
use SnapchatForWooCommerce\Utils\Storage\OptionDefaults;

/**
 * @covers \SnapchatForWooCommerce\Admin\Export\Service\ProductIdCacheBuilder
 */
class ProductIdCacheBuilderTest extends WP_UnitTestCase {

	/**
	 * The cached IDs are the full export list, so a product the merchant unchecked or has
	 * not published must never reach Snapchat.
	 *
	 * The meta key is written as a literal because it is stored on merchants' products.
	 */
	public function test_handle_batch_caches_only_published_products_not_opted_out_of_catalog(): void {
		$never_edited = $this->create_product( 'publish' );
		$opted_in     = $this->create_product( 'publish', '1' );
		$this->create_product( 'publish', '0' );
		$this->create_product( 'draft' );

		( new ProductIdCacheBuilder() )->handle_batch( 1 );

		$this->assertEqualsCanonicalizing(
			array( $never_edited, $opted_in ),
			Options::get( OptionDefaults::EXPORT_PRODUCT_IDS )
		);
	}

	/**
	 * Creates a product, optionally with the catalog item flag the product editor saves.
	 *
	 * @param string      $status       Post status.
	 * @param string|null $catalog_flag Stored catalog item flag, or null to leave it unset.
	 * @return int Product ID.
	 */
	private function create_product( string $status, ?string $catalog_flag = null ): int {
		$product = new WC_Product_Simple();
		$product->set_status( $status );
		$product->save();

		if ( null !== $catalog_flag ) {
			update_post_meta( $product->get_id(), 'snapchat_for_woocommerce_product_catalog_item', $catalog_flag );
		}

		return $product->get_id();
	}
}
