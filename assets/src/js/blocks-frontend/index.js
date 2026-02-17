/**
 * WooCommerce Blocks Checkout integration.
 *
 * @package LiteShippingCounterNotice
 * @since   1.0.0
 */

import { useSelect } from '@wordpress/data';
import { CART_STORE_KEY } from '@woocommerce/block-data';
import { useMemo, useEffect, useState, useRef } from '@wordpress/element';
import { getCurrencyFromPriceResponse } from '@woocommerce/price-format';
import { FormattedMonetaryAmount } from '@woocommerce/blocks-components';
import { createRoot } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';

/**
 * Get plugin settings from WooCommerce Blocks data or localized data.
 *
 * @return {Object} Plugin settings.
 */
const getSettings = () => {
	// First try localized data for checkout blocks.
	if ( typeof window.lscnCheckoutBlocksData !== 'undefined' ) {
		return window.lscnCheckoutBlocksData;
	}
	
	// Fallback to WooCommerce Blocks data.
	if ( typeof wc !== 'undefined' && wc.wcSettings ) {
		const { getSetting } = wc.wcSettings;
		return getSetting( 'lite-shipping-counter-notice_data', {} );
	}
	
	return {};
};

/**
 * Free Shipping Notice Component.
 *
 * Displays a notice showing how much more is needed for free shipping.
 * Uses useSelect for reactive updates when cart data changes.
 *
 * @return {JSX.Element|null} The notice component or null.
 */
const FreeShippingNotice = () => {
	const settings = getSettings();

	// Normalize settings (strings from PHP to booleans).
	const isEnabled = !! settings.enabled && settings.enabled !== '0';
	const showCheckout = !! settings.showCheckout && settings.showCheckout !== '0';

	// State for zone data fetched from API.
	const [ zoneData, setZoneData ] = useState( {} );

	// Track previous shipping rates to detect changes.
	const prevShippingRatesRef = useRef( null );

	// Get cart data from WooCommerce Store API using useSelect for reactivity.
	const { cartTotals, cartNeedsShipping, shippingRates, cartIsLoading } =
		useSelect( ( selectFn ) => {
			const store = selectFn( CART_STORE_KEY );
			return {
				cartTotals: store.getCartTotals(),
				cartNeedsShipping: store.getNeedsShipping(),
				shippingRates: store.getShippingRates(),
				cartIsLoading: ! store.hasFinishedResolution( 'getCartData' ),
			};
		} );

	// Fetch fresh zone data when shipping rates change.
	useEffect( () => {
		const currentRatesJson = JSON.stringify( shippingRates );
		const prevRatesJson = prevShippingRatesRef.current;

		// Fetch on initial load or when rates change.
		if ( prevRatesJson === null || prevRatesJson !== currentRatesJson ) {
			apiFetch( { path: '/wc/store/v1/cart' } )
				.then( ( data ) => {
					const extensions = data?.extensions || {};
					const newZoneData =
						extensions[ 'lite-shipping-counter-notice' ] || {};
					setZoneData( newZoneData );
				} )
				.catch( () => {} );
		}

		prevShippingRatesRef.current = currentRatesJson;
	}, [ shippingRates ] );

	// Get zone-specific data.
	const zoneThreshold = zoneData.threshold;
	const zoneHasFreeShipping = zoneData.hasFreeShippingSetup;

	// Check if shipping rates are available and if free shipping is among them.
	const { hasShippingRates, hasFreeShippingAvailable } = useMemo( () => {
		if ( ! shippingRates || shippingRates.length === 0 ) {
			return {
				hasShippingRates: false,
				hasFreeShippingAvailable: false,
			};
		}

		// Check if there are any shipping rates available for this address.
		const availableRates = shippingRates.flatMap(
			( pkg ) => pkg.shipping_rates || []
		);

		if ( availableRates.length === 0 ) {
			return {
				hasShippingRates: false,
				hasFreeShippingAvailable: false,
			};
		}

		// Check if any rate is currently free (available free shipping).
		const hasFree = availableRates.some( ( rate ) => {
			return (
				rate.method_id === 'free_shipping' ||
				( rate.price !== undefined && parseInt( rate.price, 10 ) === 0 )
			);
		} );

		return {
			hasShippingRates: true,
			hasFreeShippingAvailable: hasFree,
		};
	}, [ shippingRates ] );

	// Calculate remaining amount.
	const remainingData = useMemo( () => {
		// Don't show if no free shipping with min amount is configured for this zone.
		if ( ! zoneHasFreeShipping || ! zoneThreshold ) {
			return null;
		}

		// Don't show if cart doesn't need shipping.
		if ( ! cartNeedsShipping ) {
			return null;
		}

		// Don't show if no shipping rates available for this address.
		if ( ! hasShippingRates ) {
			return null;
		}

		// Don't show if free shipping is already available.
		if ( hasFreeShippingAvailable ) {
			return null;
		}

		if ( cartIsLoading ) {
			return null;
		}

		const threshold = parseFloat( zoneThreshold );
		if ( isNaN( threshold ) || threshold <= 0 ) {
			return null;
		}

		// Get cart subtotal (items total, excluding shipping/taxes for threshold comparison).
		// WooCommerce stores values in minor units (cents).
		const currencyMinorUnit = cartTotals.currency_minor_unit || 2;
		const divisor = Math.pow( 10, currencyMinorUnit );

		// Use total_items which is the subtotal of items.
		const cartSubtotal = parseInt( cartTotals.total_items, 10 ) / divisor;

		const remaining = threshold - cartSubtotal;

		// Threshold reached - free shipping should be available.
		if ( remaining <= 0 ) {
			return null;
		}

		return {
			amount: remaining,
			// Convert back to minor units for FormattedMonetaryAmount.
			amountMinorUnits: Math.round( remaining * divisor ),
			currency: getCurrencyFromPriceResponse( cartTotals ),
		};
	}, [
		cartTotals,
		cartIsLoading,
		cartNeedsShipping,
		hasShippingRates,
		hasFreeShippingAvailable,
		zoneThreshold,
		zoneHasFreeShipping,
	] );

	// Don't render if loading, disabled, or no remaining amount.
	if ( cartIsLoading || ! isEnabled || ! showCheckout || ! remainingData ) {
		return null;
	}

	// Parse notice text and replace placeholder.
	const noticeText =
		settings.noticeText || 'Add %%amount%% more to get free shipping.';
	const parts = noticeText.split( '%%amount%%' );

	// Build inline styles.
	const style = {};
	if ( ! settings.disableStyling ) {
		if ( settings.bgColor ) {
			style.background = settings.bgColor;
		}
		if ( settings.textColor ) {
			style.color = settings.textColor;
		}
		style.padding = '12px 16px';
		style.margin = '0 0 20px 0';
		if ( settings.rounded ) {
			style.borderRadius = '8px';
		}
	}

	return (
		<div
			className="lscn-notice"
			style={ style }
			data-remaining={ remainingData.amount.toFixed( 2 ) }
		>
			{ parts[ 0 ] }
			<b>
				<FormattedMonetaryAmount
					currency={ remainingData.currency }
					value={ remainingData.amountMinorUnits }
				/>
			</b>
			{ parts[ 1 ] || '' }
		</div>
	);
};

/**
 * Initialize the notice in the checkout.
 *
 * Mounts the React component before .wc-block-checkout__actions.
 * Uses MutationObserver to handle DOM changes from WooCommerce Blocks.
 */
const initNotice = () => {
	const settings = getSettings();

	if ( ! settings.enabled ) {
		return;
	}

	let root = null;
	let container = null;

	const mountComponent = () => {
		// Find the target element.
		const actionsBlock = document.querySelector(
			'.wc-block-checkout__actions'
		);

		if ( ! actionsBlock ) {
			return;
		}

		// Check if container already exists and is in DOM.
		container = document.getElementById( 'lscn-notice-container' );

		if ( container && container.parentNode ) {
			// Container exists and is in DOM, no need to remount.
			return;
		}

		// Create container and insert before actions block.
		container = document.createElement( 'div' );
		container.id = 'lscn-notice-container';
		actionsBlock.parentNode.insertBefore( container, actionsBlock );

		// Mount React component.
		root = createRoot( container );
		root.render( <FreeShippingNotice /> );
	};

	// Initial mount.
	mountComponent();

	// Observe DOM changes to remount if needed.
	const observer = new MutationObserver( () => {
		const existingContainer = document.getElementById(
			'lscn-notice-container'
		);
		if ( ! existingContainer || ! existingContainer.parentNode ) {
			// Container was removed, remount.
			mountComponent();
		}
	} );

	const checkoutForm = document.querySelector( '.wc-block-checkout' );
	if ( checkoutForm ) {
		observer.observe( checkoutForm, {
			childList: true,
			subtree: true,
		} );
	}
};

// Initialize when DOM is ready.
if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', initNotice );
} else {
	// DOM already loaded, wait a bit for WooCommerce Blocks to render.
	setTimeout( initNotice, 100 );
}
