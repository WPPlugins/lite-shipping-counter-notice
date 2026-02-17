/**
 * Admin Settings App
 *
 * @package LiteShippingCounterNotice
 */

import { useState, useEffect } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import {
	Panel,
	PanelBody,
	PanelRow,
	ToggleControl,
	TextareaControl,
	ColorPicker,
	Button,
	Notice,
	Flex,
	FlexItem,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

export default function App() {
	const [ settings, setSettings ] = useState( window.lscnAdmin?.settings || {} );
	const [ isSaving, setIsSaving ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const [ languageInfo, setLanguageInfo ] = useState( null );

	/**
	 * Fetch language information on mount.
	 */
	useEffect( () => {
		apiFetch( { path: '/lscn/v1/languages' } )
			.then( ( response ) => setLanguageInfo( response ) )
			.catch( ( error ) => console.error( 'Error fetching languages:', error ) );
	}, [] );

	/**
	 * Update a single setting.
	 *
	 * @param {string} key   Setting key.
	 * @param {*}      value Setting value.
	 */
	const updateSetting = ( key, value ) => {
		setSettings( ( prev ) => ( { ...prev, [ key ]: value } ) );
	};

	/**
	 * Save settings via REST API.
	 */
	const saveSettings = async () => {
		setIsSaving( true );
		setNotice( null );

		try {
			const response = await apiFetch( {
				path: '/lscn/v1/settings',
				method: 'POST',
				data: settings,
			} );
			setSettings( response.settings || response );
			setNotice( {
				status: 'success',
				message: __( 'Settings saved successfully.', 'lite-shipping-counter-notice' ),
			} );
		} catch ( error ) {
			setNotice( {
				status: 'error',
				message: __( 'Error saving settings. Please try again.', 'lite-shipping-counter-notice' ),
			} );
		}

		setIsSaving( false );
	};

	/**
	 * Reset settings to defaults.
	 */
	const resetToDefaults = () => {
		if ( window.confirm( __( 'Are you sure you want to reset all settings to defaults?', 'lite-shipping-counter-notice' ) ) ) {
			setSettings( window.lscnAdmin?.defaults || {} );
		}
	};

	return (
		<div className="lscn-settings">
			{ languageInfo && (
				<Notice status="info" isDismissible={ false }>
					<strong>
						{ sprintf(
							/* translators: %s: current language name */
							__( 'You are editing settings for: %s', 'lite-shipping-counter-notice' ),
							languageInfo.available[ languageInfo.current ] || languageInfo.current
						) }
					</strong>
					{ languageInfo.current !== languageInfo.default && (
						<span>
							{ ' ' }
							{ sprintf(
								/* translators: %s: default language name */
								__( '(Default language: %s)', 'lite-shipping-counter-notice' ),
								languageInfo.available[ languageInfo.default ] || languageInfo.default
							) }
						</span>
					) }
					<br />
					<small>
						{ __( 'Each language has its own independent configuration. Switch languages in your admin bar or use your multilanguage plugin.', 'lite-shipping-counter-notice' ) }
					</small>
				</Notice>
			) }

			{ notice && (
				<Notice
					status={ notice.status }
					isDismissible
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }

			<Panel>
				{ /* General */ }
				<PanelBody
					title={ __( 'General', 'lite-shipping-counter-notice' ) }
					initialOpen={ true }
				>
					<PanelRow>
						<ToggleControl
							label={ __( 'Enable notice', 'lite-shipping-counter-notice' ) }
							help={ __( 'Show the free shipping notice to customers.', 'lite-shipping-counter-notice' ) }
							checked={ settings.enabled }
							onChange={ ( value ) => updateSetting( 'enabled', value ) }
						/>
					</PanelRow>
				</PanelBody>

				{ /* Message */ }
				<PanelBody
					title={ __( 'Message', 'lite-shipping-counter-notice' ) }
					initialOpen={ true }
				>
					<PanelRow>
						<TextareaControl
							label={ __( 'Notice text', 'lite-shipping-counter-notice' ) }
							value={ settings.notice_text }
							onChange={ ( value ) => updateSetting( 'notice_text', value ) }
							help={ __( 'Use %%amount%% to display the remaining amount with currency.', 'lite-shipping-counter-notice' ) }
							rows={ 3 }
						/>
					</PanelRow>
				</PanelBody>

				{ /* Display */ }
				<PanelBody
					title={ __( 'Display', 'lite-shipping-counter-notice' ) }
					initialOpen={ true }
				>
					<PanelRow>
						<ToggleControl
							label={ __( 'Show on Cart', 'lite-shipping-counter-notice' ) }
							checked={ settings.show_cart }
							onChange={ ( value ) => updateSetting( 'show_cart', value ) }
						/>
					</PanelRow>
					<PanelRow>
						<ToggleControl
							label={ __( 'Show on Checkout', 'lite-shipping-counter-notice' ) }
							checked={ settings.show_checkout }
							onChange={ ( value ) => updateSetting( 'show_checkout', value ) }
						/>
					</PanelRow>
				</PanelBody>

				{ /* Style */ }
				<PanelBody
					title={ __( 'Style', 'lite-shipping-counter-notice' ) }
					initialOpen={ true }
				>
					<PanelRow>
						<ToggleControl
							label={ __( 'Disable built-in styling', 'lite-shipping-counter-notice' ) }
							help={ __( 'When enabled, only the CSS class "lscn-notice" is output for custom styling.', 'lite-shipping-counter-notice' ) }
							checked={ settings.disable_styling }
							onChange={ ( value ) => updateSetting( 'disable_styling', value ) }
						/>
					</PanelRow>

					{ ! settings.disable_styling && (
						<>
							<div className="lscn-color-pickers">
								<fieldset className="lscn-color-picker">
									<legend>
										{ __( 'Background color', 'lite-shipping-counter-notice' ) }
									</legend>
									<div className="lscn-color-picker-wrapper">
										<ColorPicker
											color={ settings.bg_color }
											onChange={ ( value ) => updateSetting( 'bg_color', value ) }
											enableAlpha={ false }
										/>
									</div>
								</fieldset>
								<fieldset className="lscn-color-picker">
									<legend>
										{ __( 'Text color', 'lite-shipping-counter-notice' ) }
									</legend>
									<div className="lscn-color-picker-wrapper">
										<ColorPicker
											color={ settings.text_color }
											onChange={ ( value ) => updateSetting( 'text_color', value ) }
											enableAlpha={ false }
										/>
									</div>
								</fieldset>
							</div>
							<PanelRow>
								<ToggleControl
									label={ __( 'Rounded corners', 'lite-shipping-counter-notice' ) }
									checked={ settings.rounded }
									onChange={ ( value ) => updateSetting( 'rounded', value ) }
								/>
							</PanelRow>
						</>
					) }
				</PanelBody>
			</Panel>

			<div className="lscn-settings__actions" style={ { marginTop: '20px' } }>
				<Flex justify="flex-start">
					<FlexItem>
						<Button
							variant="primary"
							onClick={ saveSettings }
							isBusy={ isSaving }
							disabled={ isSaving }
						>
							{ __( 'Save Settings', 'lite-shipping-counter-notice' ) }
						</Button>
					</FlexItem>
					<FlexItem>
						<Button
							variant="secondary"
							onClick={ resetToDefaults }
							disabled={ isSaving }
						>
							{ __( 'Reset to Defaults', 'lite-shipping-counter-notice' ) }
						</Button>
					</FlexItem>
				</Flex>
			</div>
		</div>
	);
}
