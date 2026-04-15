/**
 * Elementor Topical Authority Panel
 *
 * Uses the shared TopicalAuthorityPanel React component rendered into Elementor's panel.
 *
 * @package Converseo
 */

import { createRoot } from '@wordpress/element';
import { TopicalAuthorityPanel } from './components/TopicalAuthorityPanel';

/* global jQuery, elementor, converseoData */

(function($) {
	'use strict';

	/**
	 * Check if required converseoData is available.
	 *
	 * @return {boolean} True if all required data is available.
	 */
	function isConverseoDataValid() {
		if (typeof converseoData === 'undefined' || converseoData === null) {
			return false;
		}

		if (!converseoData.apiPath || typeof converseoData.apiPath !== 'string') {
			return false;
		}

		return true;
	}

	/**
	 * Elementor Panel Manager
	 * Handles rendering the React component into Elementor's panel
	 */
	class ConverseoElementorPanel {
		constructor() {
			this.root = null;
			this.currentTitle = '';
			this.isInitialized = false;
			this.init();
		}

		init() {
			if (typeof elementor !== 'undefined' && elementor.channels) {
				this.setupElementorHooks();
			} else {
				$(window).on('elementor:init', () => {
					this.setupElementorHooks();
				});
			}

			this.setupMutationObserver();
		}

		setupMutationObserver() {
			const observer = new MutationObserver((mutations) => {
				for (const mutation of mutations) {
					if (mutation.addedNodes.length) {
						const $panel = $('#converseo-elementor-panel');
						if ($panel.length > 0 && !$panel.data('react-mounted')) {
							this.mountReactComponent();
						}
					}
				}
			});

			observer.observe(document.body, {
				childList: true,
				subtree: true
			});
		}

		setupElementorHooks() {
			if (typeof elementor === 'undefined' || !elementor.channels || !elementor.channels.editor) {
				return;
			}

			elementor.channels.editor.on('panel:page:open', (panelPage) => {
				if (panelPage && (panelPage.name === 'page_settings' || panelPage.name === 'settings')) {
					setTimeout(() => {
						this.mountReactComponent();
					}, 200);
				}
			});

			elementor.channels.editor.on('section:activated', (sectionName) => {
				if (sectionName === 'converseo_topical_authority_section') {
					setTimeout(() => {
						this.mountReactComponent();
					}, 100);
				}
			});

			elementor.channels.editor.on('panel:rendered', () => {
				setTimeout(() => {
					this.mountReactComponent();
				}, 100);
			});
		}

		/**
		 * Get the current page title from Elementor
		 *
		 * @return {string} The page title
		 */
		getPageTitle() {
			// Try different methods to get the title
			if (typeof elementor !== 'undefined' && elementor.settings && elementor.settings.page) {
				const title = elementor.settings.page.model.get('post_title');
				if (title) {
					return title;
				}
			}

			if (typeof $e !== 'undefined' && $e.components && $e.components.get('document')) {
				const doc = $e.components.get('document');
				if (doc && doc.config && doc.config.panel) {
					const title = doc.config.panel.post_title;
					if (title) {
						return title;
					}
				}
			}

			if (typeof elementorCommon !== 'undefined' && elementorCommon.config) {
				const title = elementorCommon.config.document?.panel?.post_title;
				if (title) {
					return title;
				}
			}

			// Fallback: extract from document title
			return document.title.split(' - ')[0].split(' | ')[0] || '';
		}

		/**
		 * Mount the React component into the Elementor panel
		 */
		mountReactComponent() {
			const $panel = $('#converseo-elementor-panel');

			if ($panel.length === 0) {
				return;
			}

			// Don't mount twice
			if ($panel.data('react-mounted')) {
				// Update the title if it changed
				this.updateTitle();
				return;
			}

			// Clear the panel content and prepare for React
			$panel.empty();
			$panel.data('react-mounted', true);

			// Create a container for React
			const container = document.createElement('div');
			container.id = 'converseo-react-root';
			$panel.append(container);

			// Create React root and render
			this.root = createRoot(container);
			this.renderComponent();

			// Set up title change listener
			this.setupTitleListener();

			this.isInitialized = true;
		}

		/**
		 * Render the React component with current props
		 */
		renderComponent() {
			if (!this.root) {
				return;
			}

			const postTitle = this.getPageTitle();
			this.currentTitle = postTitle;

			this.root.render(
				<TopicalAuthorityPanel
					postTitle={postTitle}
					apiPath={converseoData?.apiPath}
					usagePath={converseoData?.usagePath}
					isConfigured={converseoData?.isConfigured}
					settingsUrl={converseoData?.settingsUrl || '/wp-admin/options-general.php?page=converseo-settings'}
				/>
			);
		}

		/**
		 * Update the title and re-render if changed
		 */
		updateTitle() {
			const newTitle = this.getPageTitle();
			if (newTitle !== this.currentTitle) {
				this.currentTitle = newTitle;
				this.renderComponent();
			}
		}

		/**
		 * Set up listener for title changes in Elementor
		 */
		setupTitleListener() {
			if (typeof elementor !== 'undefined' && elementor.settings && elementor.settings.page) {
				elementor.settings.page.model.on('change:post_title', () => {
					this.updateTitle();
				});
			}

			// Also check periodically for title changes (fallback)
			setInterval(() => {
				if (this.isInitialized) {
					this.updateTitle();
				}
			}, 2000);
		}

		/**
		 * Unmount the React component (cleanup)
		 */
		unmount() {
			if (this.root) {
				this.root.unmount();
				this.root = null;
			}
			const $panel = $('#converseo-elementor-panel');
			$panel.data('react-mounted', false);
			this.isInitialized = false;
		}
	}

	// Initialize when document is ready
	$(document).ready(function() {
		if (!isConverseoDataValid()) {
			console.warn('Converseo: Required configuration data is missing or invalid.');
			return;
		}

		window.converseoElementorPanel = new ConverseoElementorPanel();

		// Retry initialization after delays
		setTimeout(() => {
			if (window.converseoElementorPanel && !window.converseoElementorPanel.isInitialized) {
				window.converseoElementorPanel.mountReactComponent();
			}
		}, 500);

		setTimeout(() => {
			if (window.converseoElementorPanel && !window.converseoElementorPanel.isInitialized) {
				window.converseoElementorPanel.mountReactComponent();
			}
		}, 1500);
	});

})(jQuery);
