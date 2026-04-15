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
		icon: 'lightbulb',
	} );
} else {
	// eslint-disable-next-line no-console
	console.warn( 'Converseo: Required configuration data is missing or invalid.' );
}
