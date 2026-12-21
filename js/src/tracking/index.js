/* eslint no-console: 0 */

/**
 * Internal dependencies
 */
import { TRACKING_DATA_VAR } from './constants';
import {
	onSingleAddToCartClick,
	onLoopAddToCartClick,
	hasUserConsent,
	setSnapChatClickId,
	onSingleProductPageVisit,
	onCheckoutPageVisit,
	onPageView,
	onFoundVariation,
	generateEventId,
	fillEventIdField,
} from './utils';
import {
	singleAddToCartClick,
	addToCartClick,
	getLoopAddToCartQuantity,
} from './pixel/utils';
import { sendCapiEvent } from './conversions/utils';
import { SnapchatEvent } from './pixel/events';

const isPixelEnabled = TRACKING_DATA_VAR.is_pixel_enabled;
const isConversionEnabled = TRACKING_DATA_VAR.is_conversion_enabled;

/**
 * Immediately sets the ScCid cookie from the `sc_click_id` URL param,
 * but only if the user has granted marketing consent via WP Consent API.
 */
if ( hasUserConsent() ) {
	setSnapChatClickId();
}

document.addEventListener( 'DOMContentLoaded', () => {
	// Filled before the consent check, as the Conversions API reads this field
	// when the form is submitted.
	fillEventIdField();

	if ( ! hasUserConsent() ) {
		console.info(
			'[Snapchat] Marketing consent denied. Tracking skipped.'
		);
		return;
	}

	onSingleAddToCartClick( ( event ) => {
		if ( ! isPixelEnabled ) {
			return;
		}

		const eventIdField = document.querySelector(
			`[name=${ TRACKING_DATA_VAR.event_id_el_name }]`
		);

		// Without the field there is no ID to deduplicate against the
		// Conversions API event, so sending a pixel event would double-count.
		if ( ! eventIdField ) {
			console.info(
				'[Snapchat] Event ID field not found. Pixel ADD_CART skipped to avoid double counting.'
			);
			return;
		}

		singleAddToCartClick( event, eventIdField.value );
	} );

	onLoopAddToCartClick( ( event ) => {
		const eventId = generateEventId();

		if ( isPixelEnabled ) {
			addToCartClick( event, eventId );
		}

		const data = event.currentTarget.dataset;

		if ( isConversionEnabled && data?.product_id ) {
			sendCapiEvent( SnapchatEvent.ADD_CART, {
				event_id: eventId,
				product_id: data.product_id,
				quantity: getLoopAddToCartQuantity( event ),
			} );
		}
	} );

	onSingleProductPageVisit();
	onCheckoutPageVisit();
	onPageView();
} );

/**
 * Listen for changes in user consent categories via WP Consent API.
 *
 * The 'wp_listen_for_consent_change' event is dispatched when a consent category
 * is updated through wp_set_consent(). This is useful for dynamically responding
 * to a user's interaction with a cookie banner or similar interface.
 *
 * This specific implementation checks if the user has just allowed 'marketing' consent,
 * and if so, reloads the page to ensure that any tracking scripts gated behind
 * wp_has_consent('marketing') are properly executed.
 */
document.addEventListener( 'wp_listen_for_consent_change', ( e ) => {
	if ( e.detail.marketing === 'allow' ) {
		window.location.reload();
	}
} );

/**
 * Listen for WooCommerce variation selections on single product pages.
 *
 * The `found_variation` event is triggered by WooCommerce when a user selects
 * a variation on the product page. This provides the full variation object,
 * including updated price, SKU, and availability data.
 */
if ( typeof jQuery === 'function' ) {
	jQuery( document ).on(
		'found_variation',
		'form.cart',
		function ( event, variation ) {
			onFoundVariation( variation );
		}
	);
}
