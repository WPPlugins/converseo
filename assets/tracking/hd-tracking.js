/**
 * HD Tracking: conversion event bindings.
 *
 * Fires three events into GA4 via gtag:
 *   generate_lead        - a Gravity Forms submission completed
 *   contact_phone_click  - a tel: link was clicked
 *   contact_email_click  - a mailto: link was clicked
 *
 * Phone and email events carry link_location (the nearest data-track-location
 * ancestor, else 'page') and source_page, so a tap can be traced to its page.
 * Not page_path: gtag maps that reserved name onto GA4's own page path.
 * The mobile call bar (theme/hd-callbar.php) sends quote_button_click itself.
 *
 * generate_lead uses the GA4 recommended event name so it can be imported as a
 * Google Ads conversion without renaming anything later.
 */
(function () {
	'use strict';

	var config = window.hdTracking || {};
	var formTitles = config.formTitles || {};

	/** Forms already reported this page load, so a re-render cannot double count. */
	var reportedForms = {};

	function log() {
		if (config.debug && window.console && window.console.log) {
			window.console.log.apply(window.console, ['[hd-tracking]'].concat([].slice.call(arguments)));
		}
	}

	function send(eventName, params) {
		if (typeof window.gtag === 'function') {
			window.gtag('event', eventName, params || {});
			log('sent to GA4/Ads', eventName, params);
		} else {
			log('gtag unavailable, dropped', eventName);
		}

		// Mirror to Microsoft Advertising. uetq is a queue before bat.js loads,
		// so pushing early is safe and nothing is lost.
		if (config.uet && window.uetq) {
			window.uetq.push('event', eventName, params || {});
			log('sent to UET', eventName);
		}
	}

	/** Exposed so a console check can fire a test event without a real submission. */
	window.hdTrackingSend = send;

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

		// Where on the page the link sits (e.g. the mobile call bar) and which
		// page it was tapped on. Not named `location`: that shadows window.location.
		var region = link.closest('[data-track-location]');
		var linkLocation = region ? region.getAttribute('data-track-location') : 'page';
		var sourcePage = window.location.pathname;

		if (href.indexOf('tel:') === 0) {
			send('contact_phone_click', {
				link_url: href,
				phone_number: href.slice(4),
				link_text: linkText(link),
				link_location: linkLocation,
				source_page: sourcePage
			});
		} else if (href.indexOf('mailto:') === 0) {
			send('contact_email_click', {
				link_url: href,
				email_address: href.slice(7).split('?')[0],
				link_text: linkText(link),
				link_location: linkLocation,
				source_page: sourcePage
			});
		}
	}

	// Capture phase, so a handler that stops propagation cannot hide the click.
	document.addEventListener('click', onClick, true);

	// -------------------------------------------------------------------------
	// Gravity Forms submissions
	// -------------------------------------------------------------------------


	// -------------------------------------------------------------------------
	// Enhanced conversions: user-provided data
	//
	// The form submits over AJAX, so its fields are gone by the time the
	// confirmation event fires. Capture on submit, send on confirmation.
	// Values are passed to gtag in plain form; the Google tag normalises and
	// SHA-256 hashes them in the browser, so nothing identifiable leaves in clear.
	// -------------------------------------------------------------------------

	var pendingUserData = {};

	/** UK numbers must reach Google in E.164 form or the match is dropped. */
	function toE164(raw) {
		var n = (raw || '').replace(/[^\d+]/g, '');
		if (!n) return '';
		if (n.indexOf('+') === 0) return n;
		if (n.indexOf('44') === 0) return '+' + n;
		if (n.indexOf('0') === 0) return '+44' + n.slice(1);
		return n;
	}

	function val(el) {
		return el && el.value ? el.value.trim() : '';
	}

	function captureUserData(form) {
		if (!form) return;
		var email = val(form.querySelector('input[type="email"]'));
		var phone = val(form.querySelector('input[type="tel"]'));
		var first = val(form.querySelector('.name_first input'));
		var last = val(form.querySelector('.name_last input'));

		// Gravity Forms does not always type its inputs, so fall back to a
		// label-independent scan of text inputs.
		if (!email || !phone) {
			var inputs = form.querySelectorAll('input[type="text"], input:not([type])');
			for (var i = 0; i < inputs.length; i++) {
				var v = val(inputs[i]);
				if (!email && v.indexOf('@') > 0) email = v;
				else if (!phone && /^[\d\s+()-]{9,}$/.test(v)) phone = v;
			}
		}

		var data = {};
		if (email) data.email = email.toLowerCase();
		if (phone) data.phone_number = toE164(phone);
		if (first || last) {
			data.address = {};
			if (first) data.address.first_name = first;
			if (last) data.address.last_name = last;
		}

		var id = (form.id || '').replace(/\D/g, '') || '0';
		pendingUserData[id] = data;
		log('captured user data for form', id, Object.keys(data));
	}

	// Capture before Gravity Forms clears the fields.
	document.addEventListener('submit', function (e) {
		var f = e.target;
		if (f && f.id && f.id.indexOf('gform_') === 0) {
			captureUserData(f);
		}
	}, true);

	/**
	 * Only enquiry forms are leads. Without this a newsletter signup fired
	 * generate_lead and, once imported or labelled, an Ads lead conversion.
	 * An empty or missing list keeps the old behaviour (every form counts), so a
	 * site that has not configured lead_form_ids is unaffected.
	 */
	var leadFormIds = (config.leadFormIds || []).map(String);

	function isLeadForm(id) {
		return !leadFormIds.length || leadFormIds.indexOf(id) !== -1;
	}

	function reportLead(formId, source) {
		var id = String(formId || '0');

		if (!isLeadForm(id)) {
			log('form', id, 'is not a lead form; generate_lead not sent');
			return;
		}

		if (reportedForms[id]) {
			log('duplicate lead suppressed for form', id);
			return;
		}
		reportedForms[id] = true;

		var params = {
			form_id: id,
			form_name: formTitles[id] || ('Form ' + id),
			method: 'gravity_forms',
			detection_source: source
		};

		var ud = pendingUserData[id];
		if (ud && Object.keys(ud).length && typeof window.gtag === 'function') {
			window.gtag('set', 'user_data', ud);
			log('user_data set for enhanced conversions', Object.keys(ud));
		}

		send('generate_lead', params);

		// Mirror to Google Ads only once a conversion label has been configured.
		if (config.adsLeadLabel) {
			send('conversion', { send_to: config.adsLeadLabel });
		}
	}

	/**
	 * AJAX submissions: Gravity Forms triggers this on the document once the
	 * confirmation has been swapped in. Form 5 on this site is AJAX, so this is
	 * the primary path.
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
