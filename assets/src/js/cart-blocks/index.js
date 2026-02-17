/**
 * WooCommerce Cart Blocks integration.
 *
 * Simple notification insertion for Cart Blocks.
 * Separate from checkout blocks for independence and future maintenance.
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
	// First try localized data for cart blocks.
	if ( typeof window.lscnCartBlocksData !== 'undefined' ) {
		return window.lscnCartBlocksData;
	}
	
	// Fallback to WooCommerce Blocks data.
	if ( typeof wc !== 'undefined' && wc.wcSettings ) {
		const { getSetting } = wc.wcSettings;
		return getSetting( 'lite-shipping-counter-notice_data', {} );
	}
	
	return {};
};

/**
 * Free Shipping Notice Component for Cart Blocks.
 *
 * @return {JSX.Element|null} The notice component or null.
 */
const CartFreeShippingNotice = () => {
	const settings = getSettings();

	// Normalize settings (strings from PHP to booleans).
	const isEnabled = !! settings.enabled && settings.enabled !== '0';
	const showCart = !! settings.showCart && settings.showCart !== '0';

	// State for threshold data.
	const [ thresholdData, setThresholdData ] = useState( {} );

	// Track previous shipping rates to detect changes.
	const prevShippingRatesRef = useRef( null );

	// Get cart data from WooCommerce Store API.
	const { cartTotals, cartNeedsShipping, shippingRates, cartIsLoading } = useSelect( ( selectFn ) => {
		const store = selectFn( CART_STORE_KEY );
		return {
			cartTotals: store.getCartTotals(),
			cartNeedsShipping: store.getNeedsShipping(),
			shippingRates: store.getShippingRates(),
			cartIsLoading: ! store.hasFinishedResolution( 'getCartData' ),
		};
	} );

	// Fetch threshold data from Store API extension when shipping rates change.
	useEffect( () => {
		const currentRatesJson = JSON.stringify( shippingRates );
		const prevRatesJson = prevShippingRatesRef.current;

		if ( prevRatesJson === null || prevRatesJson !== currentRatesJson ) {
			apiFetch( { path: '/wc/store/v1/cart' } )
				.then( ( data ) => {
					const extensions = data?.extensions || {};
					const newData = extensions[ 'lite-shipping-counter-notice' ] || {};
					setThresholdData( newData );
				} )
				.catch( () => {} );
		}

		prevShippingRatesRef.current = currentRatesJson;
	}, [ shippingRates ] );

	// Calculate remaining amount.
	const remaining = useMemo( () => {
		if ( ! thresholdData.hasFreeShippingSetup || ! thresholdData.threshold ) {
			return null;
		}

		const currencyMinorUnit = cartTotals?.currency_minor_unit || 2;
		const divisor = Math.pow( 10, currencyMinorUnit );
		const cartSubtotal = parseInt( cartTotals?.total_items, 10 ) / divisor;
		
		const remainingAmount = thresholdData.threshold - cartSubtotal;
		return remainingAmount > 0 ? remainingAmount : 0;
	}, [ thresholdData, cartTotals ] );

	// Don't render if conditions not met.
	if ( ! isEnabled || ! showCart ) {
		return null;
	}

	if ( ! cartNeedsShipping || cartIsLoading ) {
		return null;
	}

	if ( ! remaining || remaining <= 0 ) {
		return null;
	}

	// Format notice text.
	let noticeText = settings.noticeText || 'Add %%amount%% more to get free shipping.';
	
	// Build styles.
	const styles = {};
	if ( ! settings.disableStyling ) {
		if ( settings.bgColor ) {
			styles.backgroundColor = settings.bgColor;
		}
		if ( settings.textColor ) {
			styles.color = settings.textColor;
		}
		styles.padding = '12px 16px';
		styles.margin = '0 0 20px 0';
		if ( settings.rounded ) {
			styles.borderRadius = '8px';
		}
	}

	return (
		<div className="lscn-cart-notice" style={ styles }>
			{ noticeText.split( '%%amount%%' ).map( ( part, index ) => {
				if ( index === 0 ) {
					return part;
				}
				return (
					<span key={ index }>
						<b>
							<FormattedMonetaryAmount 
								value={ remaining * 100 } 
								currency={ getCurrencyFromPriceResponse( cartTotals ) } 
							/>
						</b>
						{ index < noticeText.split( '%%amount%%' ).length - 1 ? part : part }
					</span>
				);
			}) }
		</div>
	);
};

/**
 * Initialize Cart Blocks notice.
 */
const initCartBlocksNotice = () => {
	const settings = getSettings();
	const isEnabled = !! settings.enabled && settings.enabled !== '0';
	const showCart = !! settings.showCart && settings.showCart !== '0';

	if ( ! isEnabled || ! showCart ) {
		return;
	}

	// Find Cart Block container - try multiple selectors.
	let cartBlock = document.querySelector( '.wc-block-cart' );
	if ( ! cartBlock ) {
		cartBlock = document.querySelector( '[data-block-name="woocommerce/cart"]' );
	}
	if ( ! cartBlock ) {
		cartBlock = document.querySelector( '.wp-block-woocommerce-cart' );
	}

	if ( ! cartBlock ) {
		return;
	}

	// Find checkout button container - try multiple selectors.
	let checkoutButton = cartBlock.querySelector( '.wc-block-cart__submit-container' );
	if ( ! checkoutButton ) {
		checkoutButton = cartBlock.querySelector( '.wc-block-cart__submit-button' );
	}
	if ( ! checkoutButton ) {
		checkoutButton = cartBlock.querySelector( '.wc-block-components-checkout-button' );
	}
	if ( ! checkoutButton ) {
		checkoutButton = cartBlock.querySelector( 'a[href*="checkout"]' );
	}

	if ( ! checkoutButton ) {
		return;
	}

	// Check if notice already exists.
	let container = document.getElementById( 'lscn-cart-notice-container' );
	if ( container ) {
		return;
	}

	// Create container and insert before checkout button.
	container = document.createElement( 'div' );
	container.id = 'lscn-cart-notice-container';
	checkoutButton.parentNode.insertBefore( container, checkoutButton );

	// Mount React component.
	const root = createRoot( container );
	root.render( <CartFreeShippingNotice /> );
};

// Initialize when DOM is ready.
if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', initCartBlocksNotice );
} else {
	// DOM already loaded, wait for Cart Blocks to render.
	setTimeout( initCartBlocksNotice, 100 );
}

// Also observe for dynamic Cart Block loading.
const observer = new MutationObserver( () => {
	const existingContainer = document.getElementById( 'lscn-cart-notice-container' );
	const cartBlock = document.querySelector( '.wc-block-cart' );

	if ( cartBlock && ! existingContainer ) {
		initCartBlocksNotice();
	}
} );

// Start observing.
if ( document.body ) {
	observer.observe( document.body, {
		childList: true,
		subtree: true,
	} );
}