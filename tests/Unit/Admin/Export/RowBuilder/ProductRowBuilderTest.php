<?php
/**
 * Unit tests for the ProductRowBuilder class.
 */

namespace SnapchatForWooCommerce\Tests\Unit\Admin\Export\RowBuilder;

use WC_Product_Simple;
use WP_UnitTestCase;
use SnapchatForWooCommerce\Admin\Export\RowBuilder\ProductRowBuilder;

/**
 * Column values are covered here only where the end-to-end export test in
 * ProductExportServiceTest cannot see them: its fixture products have no
 * description HTML and no GTIN.
 *
 * @covers \SnapchatForWooCommerce\Admin\Export\RowBuilder\ProductRowBuilder
 */
class ProductRowBuilderTest extends WP_UnitTestCase {

	/**
	 * Instance under test.
	 *
	 * @var ProductRowBuilder
	 */
	private $row_builder;

	/**
	 * Set up test environment.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->row_builder = new ProductRowBuilder();
	}

	/**
	 * Snapchat shows the description as plain text, so markup must not leak into the feed.
	 */
	public function test_build_row_strips_html_from_description() {
		$product = new WC_Product_Simple();
		$product->set_name( 'Test Product' );
		$product->set_description( '<p>Test <strong>Description</strong></p>' );
		$product->save();

		$row = $this->row_builder->build_row( $product );

		$this->assertSame( 'Test Description', $row['description'] );
	}

	/**
	 * The GTIN is the only product identifier the feed sends, and it must come from
	 * WooCommerce's core "GTIN, UPC, EAN, or ISBN" field rather than any other identifier.
	 */
	public function test_build_row_exports_global_unique_id_as_gtin() {
		$product = new WC_Product_Simple();
		$product->set_name( 'Test Product' );
		$product->set_global_unique_id( '012345678905' );
		$product->save();

		$row = $this->row_builder->build_row( $product );

		$this->assertSame( '012345678905', $row['gtin'] );
	}
}
