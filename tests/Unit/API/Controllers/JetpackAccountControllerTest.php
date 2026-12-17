<?php
/**
 * Unit tests for the Jetpack account REST controller.
 *
 * @package SnapchatForWooCommerce\Tests\Unit\API\Controllers
 */

namespace SnapchatForWooCommerce\Tests\Unit\API\Controllers;

use Automattic\Jetpack\Connection\Manager;
use Automattic\Jetpack\Connection\Tokens;
use SnapchatForWooCommerce\API\Site\Controllers\JetpackAccountController;
use SnapchatForWooCommerce\Connection\WcsClient;
use SnapchatForWooCommerce\Plugin;
use SnapchatForWooCommerce\Utils\Storage\OptionDefaults;
use SnapchatForWooCommerce\Utils\Storage\Options;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;
use WP_UnitTestCase;

/**
 * @covers \SnapchatForWooCommerce\API\Site\Controllers\JetpackAccountController
 */
class JetpackAccountControllerTest extends WP_UnitTestCase {

	/**
	 * REST server instance.
	 *
	 * @var WP_REST_Server
	 */
	protected $server;

	/**
	 * Mocked Jetpack connection manager.
	 *
	 * @var Manager|\PHPUnit\Framework\MockObject\MockObject
	 */
	protected $manager;

	/**
	 * Registers the controller routes with a mocked connection manager.
	 */
	public function set_up(): void {
		parent::set_up();

		$this->manager = $this->createMock( Manager::class );

		remove_action( 'rest_api_init', array( Plugin::class, 'register_rest_routes' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );

		$GLOBALS['wp_rest_server'] = null;
		do_action( 'rest_api_init' );
		$this->server = rest_get_server();
	}

	/**
	 * Restores the plugin's own route registration.
	 */
	public function tear_down(): void {
		remove_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'rest_api_init', array( Plugin::class, 'register_rest_routes' ) );
		$GLOBALS['wp_rest_server'] = null;

		Options::delete( OptionDefaults::IS_JETPACK_CONNECTED );
		Options::delete( OptionDefaults::WP_TOS_ACCEPTED );

		parent::tear_down();
	}

	/**
	 * Registers the controller under test.
	 */
	public function register_routes(): void {
		( new JetpackAccountController( $this->createMock( WcsClient::class ), $this->manager ) )->register_routes();
	}

	/**
	 * Ensures the connect route only accepts GET requests.
	 */
	public function test_connect_route_only_supports_get(): void {
		$routes = $this->server->get_routes();

		$this->assertArrayHasKey( '/wc/sfw/jetpack/connect', $routes );

		$methods = array();
		foreach ( $routes['/wc/sfw/jetpack/connect'] as $handler ) {
			$methods = array_merge( $methods, array_keys( $handler['methods'] ) );
		}

		$this->assertSame( array( 'GET' ), array_values( array_unique( $methods ) ) );
	}

	/**
	 * Ensures a DELETE request is not found and changes nothing, for any role.
	 *
	 * @dataProvider role_provider
	 *
	 * @param string $role User role.
	 */
	public function test_delete_request_is_not_found_and_changes_nothing( string $role ): void {
		wp_set_current_user( $this->factory->user->create( array( 'role' => $role ) ) );

		Options::set( OptionDefaults::IS_JETPACK_CONNECTED, 'yes' );
		Options::set( OptionDefaults::WP_TOS_ACCEPTED, 'yes' );

		$this->manager->expects( $this->never() )->method( 'remove_connection' );

		$response = $this->server->dispatch( new WP_REST_Request( 'DELETE', '/wc/sfw/jetpack/connect' ) );

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'rest_no_route', $response->get_data()['code'] );
		$this->assertSame( 'yes', Options::get( OptionDefaults::IS_JETPACK_CONNECTED ) );
		$this->assertSame( 'yes', Options::get( OptionDefaults::WP_TOS_ACCEPTED ) );
	}

	/**
	 * Provides the roles that could call the removed route.
	 *
	 * @return array<string,array<string>>
	 */
	public function role_provider(): array {
		return array(
			'administrator' => array( 'administrator' ),
			'shop manager'  => array( 'shop_manager' ),
		);
	}

	/**
	 * Simulates a site with an owner and a locally stored token.
	 *
	 * @param bool|WP_Error $result Remote token check result.
	 */
	private function mock_connected_site( $result ): void {
		$tokens = $this->createMock( Tokens::class );
		$tokens->expects( $this->once() )->method( 'validate_blog_token' )->willReturn( $result );

		$this->manager->method( 'is_connected' )->willReturn( true );
		$this->manager->method( 'has_connected_owner' )->willReturn( true );
		$this->manager->method( 'is_connection_owner' )->willReturn( true );
		$this->manager->method( 'get_tokens' )->willReturn( $tokens );
	}

	/**
	 * A transport failure must not overwrite the last known connection state.
	 *
	 * @dataProvider connection_status_provider
	 *
	 * @param bool|WP_Error $result   Remote token check result.
	 * @param string        $previous Previously saved status.
	 * @param string        $active   Status returned to the caller.
	 * @param string        $saved    Expected saved status.
	 */
	public function test_connected_reports_and_saves_status( $result, string $previous, string $active, string $saved ): void {
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		Options::set( OptionDefaults::IS_JETPACK_CONNECTED, $previous );
		$this->mock_connected_site( $result );

		$response = $this->server->dispatch( new WP_REST_Request( 'GET', '/wc/sfw/jetpack/connected' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $active, $response->get_data()['active'] );
		$this->assertSame( $saved, Options::get( OptionDefaults::IS_JETPACK_CONNECTED ) );
	}

	/**
	 * Provides token check results and their effects on the connection status.
	 *
	 * @return array
	 */
	public function connection_status_provider(): array {
		return array(
			'healthy'         => array( true, 'no', 'yes', 'yes' ),
			'invalid'         => array( false, 'yes', 'no', 'no' ),
			'rejected'        => array( new WP_Error( 'blog_token_check_failed' ), 'yes', 'no', 'no' ),
			'malformed'       => array( new WP_Error( 'malformed_token' ), 'yes', 'no', 'no' ),
			'transport error' => array( new WP_Error( 'http_request_failed' ), 'yes', 'no', 'yes' ),
		);
	}

	/**
	 * A failed request must not replace a potentially healthy site connection.
	 */
	public function test_connect_stops_on_transport_error(): void {
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$this->mock_connected_site( new WP_Error( 'http_request_failed', 'Request timed out' ) );
		$this->manager->expects( $this->never() )->method( 'register' );
		$this->manager->expects( $this->never() )->method( 'reconnect' );
		$this->manager->expects( $this->never() )->method( 'get_authorization_url' );

		$response = $this->server->dispatch( new WP_REST_Request( 'GET', '/wc/sfw/jetpack/connect' ) );

		$this->assertSame( 503, $response->get_status() );
		$this->assertSame( 'error', $response->get_data()['status'] );
		$this->assertStringContainsString( 'Please try again', $response->get_data()['message'] );
		$this->assertArrayNotHasKey( 'url', $response->get_data() );
	}

	/**
	 * @dataProvider failed_registration_provider
	 */
	public function test_connect_reports_failed_registration_as_error( bool $registered, string $action ): void {
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		if ( $registered ) {
			$this->mock_connected_site( false );
		} else {
			$this->manager->method( 'is_connected' )->willReturn( false );
		}
		$this->manager->method( $action )->willReturn( new WP_Error( 'registration_failed', 'Registration failed' ) );
		$this->manager->expects( $this->never() )->method( 'get_authorization_url' );

		$response = $this->server->dispatch( new WP_REST_Request( 'GET', '/wc/sfw/jetpack/connect' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'error', $response->get_data()['status'] );
		$this->assertArrayNotHasKey( 'url', $response->get_data() );
	}

	public function failed_registration_provider(): array {
		return array(
			'new site'     => array( false, 'register' ),
			'broken token' => array( true, 'reconnect' ),
		);
	}

	/**
	 * Only a missing or broken connection needs registration before authorization.
	 *
	 * @dataProvider connect_provider
	 *
	 * @param bool|WP_Error|null $result Remote token check result, or null for an unregistered site.
	 * @param string             $action Expected registration action.
	 */
	public function test_connect_returns_authorization_url( $result, string $action ): void {
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		if ( null === $result ) {
			$this->manager->method( 'is_connected' )->willReturn( false );
			$this->manager->expects( $this->never() )->method( 'get_tokens' );
		} else {
			$this->mock_connected_site( $result );
		}

		$this->manager->expects( 'register' === $action ? $this->once() : $this->never() )->method( 'register' )->willReturn( true );
		$this->manager->expects( 'reconnect' === $action ? $this->once() : $this->never() )->method( 'reconnect' )->willReturn( true );
		$this->manager->expects( $this->once() )->method( 'get_authorization_url' )->willReturn( 'https://example.org/authorize' );

		$response = $this->server->dispatch( new WP_REST_Request( 'GET', '/wc/sfw/jetpack/connect' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'https://example.org/authorize?from=snapchat-for-woocommerce', $response->get_data()['url'] );
	}

	/**
	 * Provides the registration action needed for each site state.
	 *
	 * @return array
	 */
	public function connect_provider(): array {
		return array(
			'unregistered' => array( null, 'register' ),
			'healthy'      => array( true, 'none' ),
			'invalid'      => array( false, 'reconnect' ),
			'rejected'     => array( new WP_Error( 'blog_token_check_failed' ), 'reconnect' ),
			'malformed'    => array( new WP_Error( 'malformed_token' ), 'reconnect' ),
		);
	}
}
