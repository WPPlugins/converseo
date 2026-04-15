/**
 * Converseo Admin Scripts (Vanilla JS with REST API)
 *
 * @package Converseo
 */

(function() {
	'use strict';

	/**
	 * Credentials Verification Handler
	 */
	class ConverseoAdmin {
		/**
		 * Constructor
		 */
		constructor() {
			this.elements = {
				apiKeyInput: document.getElementById('converseo_api_key'),
				secretInput: document.getElementById('converseo_client_secret'),
				verifyButton: document.getElementById('converseo-verify-secret'),
				toggleButton: document.getElementById('converseo-toggle-secret'),
				messageContainer: document.getElementById('converseo-verification-message')
			};

			// Check if elements exist
			if (!this.elements.apiKeyInput || !this.elements.secretInput || !this.elements.verifyButton) {
				return;
			}

			this.isVerifying = false;
			this.init();
		}

		/**
		 * Initialize
		 */
		init() {
			this.bindEvents();
			this.updateVerifyButtonState();
		}

		/**
		 * Bind event handlers
		 */
		bindEvents() {
			this.elements.verifyButton.addEventListener('click', this.handleVerify.bind(this));

			if (this.elements.toggleButton) {
				this.elements.toggleButton.addEventListener('click', this.togglePasswordVisibility.bind(this));
			}

			this.elements.apiKeyInput.addEventListener('input', this.updateVerifyButtonState.bind(this));
			this.elements.secretInput.addEventListener('input', this.updateVerifyButtonState.bind(this));
		}

		/**
		 * Update verify button state based on input
		 */
		updateVerifyButtonState() {
			const hasApiKey = this.elements.apiKeyInput.value.trim().length > 0;
			const hasSecret = this.elements.secretInput.value.trim().length > 0;
			this.elements.verifyButton.disabled = !hasApiKey || !hasSecret || this.isVerifying;
		}

		/**
		 * Handle verify button click
		 *
		 * @param {Event} e Click event
		 */
		async handleVerify(e) {
			e.preventDefault();

			const apiKey = this.elements.apiKeyInput.value.trim();
			const clientSecret = this.elements.secretInput.value.trim();

			// Clear previous messages
			this.clearMessage();

			// Validate inputs
			if (!apiKey && !clientSecret) {
				this.showMessage(converseoAdmin.i18n.emptyFields, 'error');
				return;
			}

			if (!apiKey) {
				this.showMessage(converseoAdmin.i18n.emptyApiKey, 'error');
				return;
			}

			if (!clientSecret) {
				this.showMessage(converseoAdmin.i18n.emptySecret, 'error');
				return;
			}

			// Prevent multiple simultaneous requests
			if (this.isVerifying) {
				return;
			}

			// Show loading state
			this.setLoadingState(true);

			try {
				const response = await this.verifyCredentials(apiKey, clientSecret);
				this.handleVerifySuccess(response);
			} catch (error) {
				this.handleVerifyError(error);
			} finally {
				this.setLoadingState(false);
			}
		}

		/**
		 * Verify credentials via REST API
		 *
		 * @param {string} apiKey The public API key to verify
		 * @param {string} clientSecret The client secret to verify
		 * @return {Promise<Object>} Response data
		 */
		async verifyCredentials(apiKey, clientSecret) {
			const response = await fetch(converseoAdmin.apiUrl, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': converseoAdmin.nonce,
					'x-api-key': apiKey,
					'x-client-secret': clientSecret
				},
				body: JSON.stringify({
					api_key: apiKey,
					client_secret: clientSecret
				})
			});

			// Handle HTTP errors
			if (!response.ok) {
				const errorData = await response.json().catch(() => ({}));
				throw new Error(errorData.message || `HTTP ${response.status}: ${response.statusText}`);
			}

			return await response.json();
		}

		/**
		 * Handle successful verification
		 *
		 * @param {Object} data Response data
		 */
		handleVerifySuccess(data) {
			if (data && data.verified) {
				const message = data.message || converseoAdmin.i18n.verified;
				const isCached = data.cached || false;
				const displayMessage = isCached ? `${message} (cached)` : message;

				this.showMessage(displayMessage, 'success');
				this.showVerificationBadge(true);
			} else {
				this.showMessage(converseoAdmin.i18n.verifyFailed, 'error');
				this.showVerificationBadge(false);
			}
		}

		/**
		 * Handle verification error
		 *
		 * @param {Error} error Error object
		 */
		handleVerifyError(error) {
			let errorMessage = converseoAdmin.i18n.networkError;

			if (error.message) {
				// Check for specific error types
				if (error.message.includes('401') || error.message.includes('403')) {
					errorMessage = converseoAdmin.i18n.unauthorized;
				} else if (error.message.includes('Invalid') || error.message.includes('invalid')) {
					errorMessage = converseoAdmin.i18n.verifyFailed;
				} else {
					errorMessage = error.message;
				}
			}

			this.showMessage(errorMessage, 'error');
			this.showVerificationBadge(false);

			// Log error for debugging
			console.error('Converseo verification error:', error);
		}

		/**
		 * Set loading state
		 *
		 * @param {boolean} loading Loading state
		 */
		setLoadingState(loading) {
			this.isVerifying = loading;
			this.elements.verifyButton.disabled = loading;
			this.elements.verifyButton.textContent = loading
				? converseoAdmin.i18n.verifying
				: converseoAdmin.i18n.verify;
		}

		/**
		 * Show message to user
		 *
		 * @param {string} message Message to display
		 * @param {string} type Message type (success/error)
		 */
		showMessage(message, type) {
			if (!this.elements.messageContainer) {
				return;
			}

			const icon = type === 'success' ? 'yes-alt' : 'warning';

			this.elements.messageContainer.innerHTML =
				`<span class="dashicons dashicons-${icon}"></span> ${this.escapeHtml(message)}`;
			this.elements.messageContainer.className = type;
			this.elements.messageContainer.style.display = 'block';

			// Auto-hide success messages after 5 seconds
			if (type === 'success') {
				setTimeout(() => {
					this.fadeOut(this.elements.messageContainer);
				}, 5000);
			}
		}

		/**
		 * Clear message
		 */
		clearMessage() {
			if (this.elements.messageContainer) {
				this.elements.messageContainer.innerHTML = '';
				this.elements.messageContainer.className = '';
				this.elements.messageContainer.style.display = 'none';
			}
		}

		/**
		 * Show/hide verification badge
		 *
		 * @param {boolean} verified Whether the secret is verified
		 */
		showVerificationBadge(verified) {
			let badge = document.querySelector('.converseo-verification-status');

			if (verified) {
				if (!badge) {
					badge = document.createElement('span');
					badge.className = 'converseo-verification-status verified';
					badge.style.cssText = 'display: inline-flex; align-items: center;';
					badge.innerHTML =
						'<span class="dashicons dashicons-yes-alt"></span> ' +
						this.escapeHtml(converseoAdmin.i18n.verified);
					// Insert after the verify button
					this.elements.verifyButton.parentNode.insertBefore(
						badge,
						this.elements.verifyButton.nextSibling
					);
				}
				this.fadeIn(badge);
			} else if (badge) {
				this.fadeOut(badge);
			}
		}

		/**
		 * Toggle password visibility
		 *
		 * @param {Event} e Click event
		 */
		togglePasswordVisibility(e) {
			e.preventDefault();

			const icon = this.elements.toggleButton.querySelector('.dashicons');
			const currentType = this.elements.secretInput.getAttribute('type');

			if (currentType === 'password') {
				this.elements.secretInput.setAttribute('type', 'text');
				icon.classList.remove('dashicons-visibility');
				icon.classList.add('dashicons-hidden');
				this.elements.toggleButton.setAttribute('aria-label', converseoAdmin.i18n.hidePassword);
			} else {
				this.elements.secretInput.setAttribute('type', 'password');
				icon.classList.remove('dashicons-hidden');
				icon.classList.add('dashicons-visibility');
				this.elements.toggleButton.setAttribute('aria-label', converseoAdmin.i18n.showPassword);
			}
		}

		/**
		 * Escape HTML
		 *
		 * @param {string} text Text to escape
		 * @return {string} Escaped text
		 */
		escapeHtml(text) {
			const div = document.createElement('div');
			div.textContent = text;
			return div.innerHTML;
		}

		/**
		 * Fade in element
		 *
		 * @param {HTMLElement} element Element to fade in
		 */
		fadeIn(element) {
			element.style.opacity = '0';
			element.style.display = 'block';

			let opacity = 0;
			const timer = setInterval(() => {
				if (opacity >= 1) {
					clearInterval(timer);
				}
				element.style.opacity = opacity;
				opacity += 0.1;
			}, 30);
		}

		/**
		 * Fade out element
		 *
		 * @param {HTMLElement} element Element to fade out
		 */
		fadeOut(element) {
			let opacity = 1;
			const timer = setInterval(() => {
				if (opacity <= 0) {
					clearInterval(timer);
					element.style.display = 'none';
				}
				element.style.opacity = opacity;
				opacity -= 0.1;
			}, 30);
		}
	}

	// Initialize when DOM is ready
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', () => {
			new ConverseoAdmin();
		});
	} else {
		new ConverseoAdmin();
	}

})();
