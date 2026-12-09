<?php
/**
 * Unit tests for the CsvExportWriter class.
 */

namespace SnapchatForWooCommerce\Tests\Unit\Admin\Export\Writer;

use WP_UnitTestCase;
use SnapchatForWooCommerce\Admin\Export\Writer\CsvExportWriter;
use SnapchatForWooCommerce\Utils\Storage\Options;
use SnapchatForWooCommerce\Utils\Storage\OptionDefaults;

/**
 * @covers \SnapchatForWooCommerce\Admin\Export\Writer\CsvExportWriter
 */
class CsvExportWriterTest extends WP_UnitTestCase {

	/**
	 * CsvExportWriter instance.
	 *
	 * @var CsvExportWriter
	 */
	private $writer;

	/**
	 * Set up test environment.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->writer = new CsvExportWriter();
	}

	/**
	 * FeedApi registers the feed with Snapchat as `snapchat/products-{token}.csv` without
	 * asking the writer, so the file must be created at exactly that name.
	 */
	public function test_create_file_creates_token_named_csv_in_snapchat_uploads_folder() {
		Options::set( OptionDefaults::WCS_PRODUCTS_TOKEN, 'abc123' );

		$file = $this->writer->create_file();

		$this->assertSame( trailingslashit( wp_upload_dir()['basedir'] ) . 'snapchat/products-abc123.csv', $file );
		$this->assertFileExists( $file );

		unlink( $file );
	}

	/**
	 * Product fields can hold HTML entities, which Snapchat would otherwise show literally.
	 */
	public function test_append_row_writes_header_and_decoded_values_to_empty_file() {
		$file = $this->writer->create_file();

		$this->writer->append_row(
			$file,
			array(
				'id'    => 123,
				'title' => 'Fish &amp; Chips &quot;Large&quot;',
			)
		);

		$handle = fopen( $file, 'r' );
		$header = fgetcsv( $handle, null, ',', '"', '\\' );
		$row    = fgetcsv( $handle, null, ',', '"', '\\' );
		fclose( $handle );
		unlink( $file );

		$this->assertSame( array( 'id', 'title' ), $header );
		$this->assertSame( array( '123', 'Fish & Chips "Large"' ), $row );
	}

	/**
	 * The stored export URL is what the admin UI links to for downloading the feed.
	 */
	public function test_generate_url_maps_uploads_path_to_uploads_url() {
		$upload_dir = wp_upload_dir();

		$url = $this->writer->generate_url( $upload_dir['basedir'] . '/snapchat/products-abc123.csv' );

		$this->assertSame( trailingslashit( $upload_dir['baseurl'] ) . 'snapchat/products-abc123.csv', $url );
	}
}
