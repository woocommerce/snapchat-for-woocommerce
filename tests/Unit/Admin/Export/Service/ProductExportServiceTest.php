<?php
/**
 * Unit tests for the ProductExportService class.
 *
 * This test suite validates behavior of start_export(), ensuring it
 * correctly validates the filesystem and conditionally triggers the cache builder.
 *
 * @package SnapchatForWooCommerce\Tests\Unit\Admin\Export\Service
 */

namespace SnapchatForWooCommerce\Tests\Unit\Admin\Export\Service;

use WP_UnitTestCase;
use RuntimeException;
use SnapchatForWooCommerce\Utils\Helper;
use SnapchatForWooCommerce\Admin\Export\EntityProvider\ProductEntityProvider;
use SnapchatForWooCommerce\Admin\Export\RowBuilder\ProductRowBuilder;
use SnapchatForWooCommerce\Admin\Export\Writer\CsvExportWriter;
use SnapchatForWooCommerce\Admin\Export\Service\ProductIdCacheBuilder;
use SnapchatForWooCommerce\Admin\Export\Service\ProductExportService;
use SnapchatForWooCommerce\Admin\Export\Contract\ExportableEntityProviderInterface;
use SnapchatForWooCommerce\Admin\Export\Contract\ExportRowBuilderInterface;
use SnapchatForWooCommerce\Admin\Export\Contract\ExportWriterInterface;
use SnapchatForWooCommerce\Admin\Export\BatchExportJob;
use SnapchatForWooCommerce\Utils\Storage\Options;
use SnapchatForWooCommerce\Utils\Storage\OptionDefaults;
use SnapchatForWooCommerce\Connection\WcsClient;
use SnapchatForWooCommerce\API\AdPartner\AdPartnerApi;

/**
 * @covers \SnapchatForWooCommerce\Admin\Export\Service\ProductExportService
 */
class ProductExportServiceTest extends WP_UnitTestCase {

	/**
	 * Mocks for injected dependencies.
	 */
	private $cache_builder;
	private $entity_provider;
	private $row_builder;
	private $writer;
	private $job;
	private $api;

	/**
	 * Service under test.
	 *
	 * @var ProductExportService
	 */
	private $service;

	public function set_up(): void {
		parent::set_up();

		$this->cache_builder   = new ProductIdCacheBuilder();
		$this->entity_provider = $this->createMock( ExportableEntityProviderInterface::class );
		$this->row_builder     = $this->createMock( ExportRowBuilderInterface::class );
		$this->writer          = $this->createMock( ExportWriterInterface::class );
		$this->api             = $this->createMock( AdPartnerApi::class );
		$this->job             = new BatchExportJob( $this->cache_builder, $this->entity_provider, $this->row_builder, $this->writer, $this->api );

		$this->service = new ProductExportService( $this->job );
	}

	/**
	 * Tests that start_export() returns false if the writer throws during validation.
	 */
	public function test_start_export_returns_false_on_filesystem_error(): void {
		$this->writer->method( 'create_file' )
			->willThrowException( new RuntimeException( 'Simulated FS failure' ) );

		$this->assertFalse( $this->service->start_export() );
	}

	/**
	 * A second export must not start while one is running, or both would write the same file.
	 */
	public function test_start_export_returns_null_when_export_jobs_already_scheduled(): void {
		as_schedule_single_action(
			time() + 60,
			Helper::with_prefix( ProductExportService::ACTION_HOOK )
		);

		$this->writer->method( 'create_file' )
			->willReturn( '/tmp/dummy.csv' );

		$this->assertNull( $this->service->start_export() );
	}

	/**
	 * The admin UI reports success on `true`, so the product scan that drives the export must
	 * actually be queued.
	 */
	public function test_start_export_schedules_product_scan_when_no_export_is_running(): void {
		$this->writer->method( 'create_file' )
			->willReturn( '/tmp/dummy.csv' );

		$result = $this->service->start_export();

		$this->assertTrue( $result );
		$this->assertTrue(
			as_has_scheduled_action(
				Helper::with_prefix( ProductIdCacheBuilder::ACTION_HOOK ),
				array( 'page' => 1 )
			)
		);
	}

	/**
	 * Tests that start_writing() enqueues the first export batch with offset 0.
	 */
	public function test_start_writing_enqueues_initial_batch(): void {
		$this->service->start_writing();

		$this->assertTrue(
			as_has_scheduled_action(
				Helper::with_prefix( ProductExportService::ACTION_HOOK ),
				array( 'offset' => 0 )
			)
		);
	}

	/**
	 * Runs the real provider, row builder, and CSV writer together, so it covers the column
	 * set and the availability and price rules for priced and unpriced products.
	 */
	public function test_handle_batch_writes_all_cached_products_and_stores_file_path_when_first_batch_completes(): void {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Test Product' );
		$product->set_regular_price( '29.99' );
		$product->save();

		$product_2 = new \WC_Product_Simple();
		$product_2->set_name( 'Sample Product' );
		$product_2->save();

		Options::set( OptionDefaults::EXPORT_PRODUCT_IDS, array( $product->get_id(), $product_2->get_id() ) );

		$entity_provider = new ProductEntityProvider();
		$row_builder     = new ProductRowBuilder();
		$writer          = new CsvExportWriter();
		$job             = new BatchExportJob( $this->cache_builder, $entity_provider, $row_builder, $writer, $this->api );

		$service = new ProductExportService( $job );

		$service->handle_batch( 0 );

		$file_path = Options::get( OptionDefaults::EXPORT_FILE_PATH );

		$this->assertFileExists( $file_path );

		$csv = array_map(
			static function( $line ) {
				return str_getcsv( $line, ',', '"', '\\' );
			},
			file( $file_path )
		);

		$this->assertEquals(
			array( 'id', 'title', 'description', 'link', 'image_link', 'availability', 'price', 'gtin' ),
			$csv[0]
		);

		// Products created within the same second are not returned in a guaranteed order,
		// so the rows are matched by product ID instead of by position.
		$rows = array();

		foreach ( array_slice( $csv, 1 ) as $row ) {
			$rows[ $row[0] ] = $row;
		}

		$this->assertCount( 2, $rows );
		$this->assertArrayHasKey( $product->get_id(), $rows );
		$this->assertArrayHasKey( $product_2->get_id(), $rows );

		$product_row = $rows[ $product->get_id() ];

		$this->assertEquals( 'Test Product', $product_row[1] );
		$this->assertEquals( '', $product_row[2] );
		$this->assertStringContainsString( '?product=test-product', $product_row[3] );
		$this->assertEquals( '', $product_row[4] );
		$this->assertEquals( 'In stock', $product_row[5] );
		$this->assertEquals( '29.99 USD', $product_row[6] );
		$this->assertEquals( '', $product_row[7] );

		$product_2_row = $rows[ $product_2->get_id() ];

		$this->assertEquals( 'Sample Product', $product_2_row[1] );
		$this->assertEquals( '', $product_2_row[2] );
		$this->assertStringContainsString( '?product=sample-product', $product_2_row[3] );
		$this->assertEquals( '', $product_2_row[4] );
		$this->assertEquals( 'Out of stock', $product_2_row[5] );
		$this->assertEquals( '0 USD', $product_2_row[6] );
		$this->assertEquals( '', $product_2_row[7] );

		// The export file lives on disk, which the per-test database rollback does not undo.
		unlink( $file_path );
	}
}
