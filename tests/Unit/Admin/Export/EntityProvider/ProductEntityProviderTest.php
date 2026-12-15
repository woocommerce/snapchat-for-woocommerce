<?php
/**
 * Unit tests for the ProductEntityProvider class.
 */

namespace SnapchatForWooCommerce\Tests\Unit\Admin\Export\EntityProvider;

use WP_UnitTestCase;
use WC_Product;
use WC_Product_Simple;
use SnapchatForWooCommerce\Admin\Export\EntityProvider\ProductEntityProvider;
use SnapchatForWooCommerce\Utils\Storage\Options;
use SnapchatForWooCommerce\Utils\Storage\OptionDefaults;

/**
 * @covers \SnapchatForWooCommerce\Admin\Export\EntityProvider\ProductEntityProvider
 */
class ProductEntityProviderTest extends WP_UnitTestCase {

	/**
	 * Instance under test.
	 *
	 * @var ProductEntityProvider
	 */
	private $provider;

	/**
	 * Sets up the test environment.
	 */
	public function set_up(): void {
		parent::set_up();

		$this->provider = new ProductEntityProvider();
	}

	/**
	 * The export decides it is complete by comparing the batch offset with this total.
	 */
	public function test_get_total_returns_correct_count() {
		Options::set( OptionDefaults::EXPORT_PRODUCT_IDS, array( 1, 2, 3, 4 ) );

		$this->assertSame( 4, $this->provider->get_total() );
	}

	/**
	 * Tests that get_ids() returns a paginated slice from the cached list.
	 */
	public function test_get_ids_respects_offset_and_limit() {
		Options::set( OptionDefaults::EXPORT_PRODUCT_IDS, array( 10, 20, 30, 40, 50 ) );

		$ids = $this->provider->get_ids( 1, 3 );

		$this->assertSame( array( 20, 30, 40 ), $ids );
	}

	/**
	 * Product queries default to the "posts per page" setting, which is far smaller than an
	 * export batch. Lowering it below the batch size shows no requested product is dropped.
	 */
	public function test_get_entities_returns_every_requested_product_when_batch_exceeds_posts_per_page() {
		update_option( 'posts_per_page', 2 );

		$product_ids = array();

		for ( $i = 0; $i < 3; $i++ ) {
			$product = new WC_Product_Simple();
			$product->set_name( 'Exportable Product ' . $i );
			$product->save();

			$product_ids[] = $product->get_id();
		}

		$resolved = $this->provider->get_entities( $product_ids );

		$this->assertEqualsCanonicalizing(
			$product_ids,
			array_map(
				static function ( WC_Product $product ) {
					return $product->get_id();
				},
				$resolved
			)
		);
	}
}
