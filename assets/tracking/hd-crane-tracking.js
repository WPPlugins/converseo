/**
 * HD Crane Tracking: conversion event bindings.
 *
 * Every event is emitted twice by design:
 *   1. gtag(...)            immediate, reaches GA4 and Google Ads today
 *   2. dataLayer.push(...)  hd_* events, so GTM can take ownership later
 *      without a code change (set fire_gtag => false at that point)
 *
 * The Ads conversions are addressed with send_to because window.gtag is shared
 * with the GA4 Google Tag; an unaddressed event would broadcast to every
 * configured destination.
 */
(function () {
	'use strict';

	var config = window.hdCraneTracking || {};
	var formTitles = config.formTitles || {};
	var leadFormIds = config.leadFormIds || [];

	/** Forms already reported this page load, so a re-render cannot double count. */
	var reportedForms = {};

	function log() {
		if (config.debug && window.console && window.console.log) {
			window.console.log.apply(window.console, ['[hd-crane]'].concat([].slice.call(arguments)));
		}
	}

	function push(eventName, params) {
		window.dataLayer = window.dataLayer || [];
		var payload = { event: 'hd_' + eventName };
		for (var k in params) {
			if (Object.prototype.hasOwnProperty.call(params, k)) {
				payload[k] = params[k];
			}
		}
		window.dataLayer.push(payload);
	}

	/**
	 * @param {string} eventName GA4 event name.
	 * @param {object} params    GA4 event parameters.
	 * @param {string} adsLabel  Optional AW-xxx/label to mirror as an Ads conversion.
	 */
	function send(eventName, params, adsLabel) {
		params = params || {};
		push(eventName, params);

		if (!config.fireGtag) {
			log('gtag suppressed (GTM owns tags)', eventName, params);
			return;
		}
		if (typeof window.gtag !== 'function') {
			log('gtag unavailable, dropped', eventName);
			return;
		}

		// GA4 is addressed explicitly. gtag here was configured with the Ads id
		// only, and the GA4 tag is loaded separately by GTM, so an unaddressed
		// event goes to Ads and never reaches GA4.
		var ga4Params = {};
		for (var p in params) {
			if (Object.prototype.hasOwnProperty.call(params, p)) {
				ga4Params[p] = params[p];
			}
		}
		if (config.ga4Id) {
			ga4Params.send_to = config.ga4Id;
		}
		window.gtag('event', eventName, ga4Params);

		if (adsLabel) {
			window.gtag('event', 'conversion', { send_to: adsLabel });
		}
		log('sent', eventName, params, adsLabel || '');
	}

	/** Exposed so verification can fire an event without generating a real lead. */
	window.hdCraneSend = send;

	/**
	 * Events that must survive a page change. GA4 on this site batches hits and
	 * sends them about 5 seconds after the event (measured 2026-10-08), so an
	 * event fired just before a navigation is lost, and gtag's event_callback is
	 * no guard: it fires within milliseconds, long before the hit leaves. A
	 * caller about to navigate queues the event instead, and the next page this
	 * script runs on sends it. source_page in the params keeps the page the tap
	 * happened on.
	 */
	var PENDING_KEY = 'hd_crane_pending_events';

	function defer(eventName, params, adsLabel) {
		try {
			var queue = JSON.parse(window.sessionStorage.getItem(PENDING_KEY) || '[]');
			queue.push([eventName, params || {}, adsLabel || '']);
			window.sessionStorage.setItem(PENDING_KEY, JSON.stringify(queue.slice(-10)));
		} catch (e) {
			// Storage blocked (private mode, policy): best effort, send now.
			send(eventName, params, adsLabel);
		}
	}

	window.hdCraneDefer = defer;

	function flushPending() {
		var queue;
		try {
			queue = JSON.parse(window.sessionStorage.getItem(PENDING_KEY) || '[]');
			window.sessionStorage.removeItem(PENDING_KEY);
		} catch (e) {
			return;
		}
		for (var i = 0; i < queue.length; i++) {
			send(queue[i][0], queue[i][1], queue[i][2] || undefined);
		}
	}

	flushPending();

	// -------------------------------------------------------------------------
	// Link clicks
	// -------------------------------------------------------------------------

	function linkText(el) {
		return (el.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 100);
	}

	function onClick(event) {
		var target = event.target;

		// A click can land on a text node; walk up to an element first.
		if (target && target.nodeType === 3) {
			target = target.parentNode;
		}

		var link = target && target.closest ? target.closest('a[href]') : null;
		if (!link) {
			return;
		}

		var href = link.getAttribute('href') || '';
		var locationEl = link.closest('[data-track-location]');
		var linkLocation = locationEl ? locationEl.getAttribute('data-track-location') : 'page';

		// source_page, not page_path: gtag reserves page_path and sends it as dp,
		// overwriting the event's own page path, so it never arrives as a
		// parameter and cannot be a custom dimension (verified on the network
		// 2026-10-08). source_page is registered in GA4 as an event dimension.

		if (href.indexOf('tel:') === 0) {
			var raw = href.slice(4);
			send('contact_phone_click', {
				link_url: href,
				// This site publishes the same number as 01179376690 and
				// +441179376690, plus a separate London number. Reporting the
				// digits only keeps one number from looking like two.
				phone_number: raw.replace(/[^0-9+]/g, ''),
				phone_digits: raw.replace(/\D/g, '').replace(/^44/, '0'),
				link_text: linkText(link),
				link_location: linkLocation,
				source_page: window.location.pathname
			}, config.adsPhone);
		} else if (href.indexOf('mailto:') === 0) {
			send('contact_email_click', {
				link_url: href,
				email_address: href.slice(7).split('?')[0],
				link_text: linkText(link),
				link_location: linkLocation,
				source_page: window.location.pathname
			}, config.adsEmail);
		}
	}

	// Capture phase, so a handler that stops propagation cannot hide the click.
	document.addEventListener('click', onClick, true);

	// -------------------------------------------------------------------------
	// Gravity Forms submissions
	// -------------------------------------------------------------------------

	function reportLead(formId, source) {
		var id = String(formId || '0');

		if (reportedForms[id]) {
			log('duplicate lead suppressed for form', id);
			return;
		}
		reportedForms[id] = true;

		var isLead = leadFormIds.indexOf(id) !== -1;

		var params = {
			form_id: id,
			form_name: formTitles[id] || ('Form ' + id),
			method: 'gravity_forms',
			detection_source: source
		};

		// Job applications and media uploads are submissions but not sales
		// leads, so they are measured without an Ads conversion.
		if (isLead) {
			send('generate_lead', params, config.adsLead);
		} else {
			send('form_submit', params);
		}
	}

	/**
	 * Every active form on this site confirms with an inline message over AJAX,
	 * so this jQuery event is the live path for all of them.
	 */
	if (window.jQuery) {
		window.jQuery(document).on('gform_confirmation_loaded', function (event, formId) {
			reportLead(formId, 'gform_confirmation_loaded');
		});
	}

	/**
	 * Non-AJAX submissions reload the page and render the confirmation inline,
	 * so there is no event to listen for. Detect the markup instead.
	 */
	function scanForConfirmation() {
		var wrappers = document.querySelectorAll('[id^="gform_confirmation_wrapper_"]');

		for (var i = 0; i < wrappers.length; i++) {
			var match = /gform_confirmation_wrapper_(\d+)/.exec(wrappers[i].id);
			if (match) {
				reportLead(match[1], 'confirmation_markup');
			}
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', scanForConfirmation);
	} else {
		scanForConfirmation();
	}
})();
