<?php
/**
 * Tests for the ProductMetaFields class.
 *
 * @package SnapchatForWooCommerce\Tests\Unit\Admin\ProductMeta
 */

namespace SnapchatForWooCommerce\Tests\Unit\Admin\ProductMeta;

use WC_Product_Simple;
use WP_UnitTestCase;
use SnapchatForWooCommerce\Admin\ProductMeta\ProductMetaFields;

/**
 * @covers \SnapchatForWooCommerce\Admin\ProductMeta\ProductMetaFields
 */
class ProductMetaFieldsTest extends WP_UnitTestCase {

	/**
	 * The stored flag is what the catalog export filters on, so an unchecked box must persist
	 * an explicit '0': a missing flag means "include" for products never edited since install.
	 *
	 * The meta key is written as a literal because it is stored on merchants' products.
	 *
	 * @dataProvider catalog_item_checkbox_provider
	 *
	 * @param array  $post_data     Submitted product form fields.
	 * @param string $expected_flag Expected stored meta value.
	 */
	public function test_save_meta_stores_catalog_item_flag_from_checkbox( array $post_data, string $expected_flag ): void {
		$product = new WC_Product_Simple();
		$product->save();
		$_POST = $post_data;

		( new ProductMetaFields() )->save_meta( $product->get_id() );

		$this->assertSame(
			$expected_flag,
			get_post_meta( $product->get_id(), 'snapchat_for_woocommerce_product_catalog_item', true )
		);
	}

	/**
	 * Browsers omit unchecked checkboxes from the submitted form.
	 *
	 * @return array
	 */
	public function catalog_item_checkbox_provider(): array {
		return array(
			'checked box includes the product'   => array(
				array( 'snapchat_for_woocommerce_product_catalog_item' => '1' ),
				'1',
			),
			'unchecked box opts the product out' => array(
				array(),
				'0',
			),
		);
	}
}
