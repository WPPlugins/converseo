/**
 * Gutenberg Topical Authority Panel
 *
 * Uses the shared TopicalAuthorityPanel component with WordPress editor hooks.
 *
 * @package Converseo
 */

import { registerPlugin } from '@wordpress/plugins';
import { PluginDocumentSettingPanel } from '@wordpress/editor';
import { useSelect } from '@wordpress/data';
import { useInstanceId } from '@wordpress/compose';

import { TopicalAuthorityPanel } from './components/TopicalAuthorityPanel';

import '../css/variables.css';
import '../css/base.css';
import '../css/components.css';
import '../css/suggestions.css';
import '../css/loading.css';
import '../css/stats.css';
import '../css/locked-component.css';

/* global converseoData */

/**
 * Check if required converseoData is available.
 *
 * @return {boolean} True if all required data is available.
 */
function isConverseoDataValid() {
	if ( typeof converseoData === 'undefined' || converseoData === null ) {
		return false;
	}

	if ( ! converseoData.apiPath || typeof converseoData.apiPath !== 'string' ) {
		return false;
	}

	return true;
}

/**
 * Gutenberg wrapper component that passes editor data to the shared panel.
 */
const GutenbergTopicalAuthorityPanel = () => {
	// Get the post title from WordPress editor.
	const postTitle = useSelect( ( select ) => {
		return select( 'core/editor' ).getEditedPostAttribute( 'title' );
	}, []);

	return (
		<TopicalAuthorityPanel
			postTitle={ postTitle }
			apiPath={ converseoData?.apiPath }
			usagePath={ converseoData?.usagePath }
			isConfigured={ converseoData?.isConfigured }
			settingsUrl={ converseoData?.settingsUrl || '/wp-admin/options-general.php?page=converseo-settings' }
		/>
	);
};

/**
 * Converseo mark: two rings with the gradient lens where they overlap. Each rendered copy gets
 * its own gradient id, so a hidden copy (a closed menu) cannot blank the lens in the others.
 */
const ConverseoIcon = () => {
	const gradientId = `converseo-lens-${ useInstanceId( ConverseoIcon ) }`;
	return (
		<svg
			xmlns="http://www.w3.org/2000/svg"
			viewBox="0 0 64 64"
			width="24"
			height="24"
			aria-hidden="true"
			focusable="false"
		>
			<defs>
				<linearGradient
					id={ gradientId }
					x1="32"
					y1="20"
					x2="32"
					y2="44"
					gradientUnits="userSpaceOnUse"
				>
					<stop offset="0" stopColor="#E879F9" />
					<stop offset="1" stopColor="#22D3EE" />
				</linearGradient>
			</defs>
			<circle cx="24.5" cy="32" r="15" fill="none" stroke="currentColor" strokeWidth="4" />
			<circle cx="39.5" cy="32" r="15" fill="none" stroke="currentColor" strokeWidth="4" />
			<path d="M32 19.01A15 15 0 0 1 32 44.99A15 15 0 0 1 32 19.01Z" fill={ `url(#${ gradientId })` } />
		</svg>
	);
};

/**
 * Plugin Document Setting Panel wrapper.
 */
const TopicalAuthorityPluginPanel = () => (
	<PluginDocumentSettingPanel
		name="topical-authority-panel"
		title="Topical Authority"
		className="topical-authority-panel"
	>
		<GutenbergTopicalAuthorityPanel />
	</PluginDocumentSettingPanel>
);

// Only register plugin if converseoData is valid
if ( isConverseoDataValid() ) {
	registerPlugin( 'topical-authority-panel', {
		render: TopicalAuthorityPluginPanel,
		icon: ConverseoIcon,
	} );
} else {
	// eslint-disable-next-line no-console
	console.warn( 'Converseo: Required configuration data is missing or invalid.' );
}
