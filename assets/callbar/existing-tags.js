
(function () {
	var bar = document.querySelector('.hd-callbar');
	if (!bar) return;
	var quote = bar.querySelector('.hd-callbar__quote');
	var quoteDestination = quote.href;

	function visibleForm() {
		var w = document.querySelectorAll('.gform_wrapper');
		for (var i = 0; i < w.length; i++) {
			if (w[i].offsetParent !== null && w[i].getBoundingClientRect().height > 0) return w[i];
		}
		return null;
	}

	function focusForm(f) {
		var fields = f.querySelectorAll('input, textarea, select');
		for (var i = 0; i < fields.length; i++) {
			var field = fields[i];
			if (/^(hidden|submit|button|reset|image|checkbox|radio|file)$/i.test(field.type) ||
				field.matches(':disabled') || field.closest('.gform_validation_container, .gfield--type-honeypot, [hidden], [inert]') ||
				field.offsetParent === null || field.getBoundingClientRect().height <= 0 ||
				window.getComputedStyle(field).visibility !== 'visible') continue;
			// Keep focus in the tap's stack: iOS only opens the keyboard during a gesture.
			field.focus({ preventScroll: true });
			keepInView(field);
			return true;
		}
		return false;
	}

	function keepInView(field) {
		// Let the existing smooth scroll and the mobile keyboard settle first.
		var viewport = window.visualViewport;
		var timer;
		function adjust() {
			if (document.activeElement !== field) return;
			var top = (viewport ? viewport.offsetTop : 0) + 90;
			var headers = document.querySelectorAll('header, .x-navbar, #wpadminbar');
			for (var i = 0; i < headers.length; i++) {
				var rect = headers[i].getBoundingClientRect();
				if (/^(fixed|sticky)$/.test(window.getComputedStyle(headers[i]).position) && rect.top <= top) {
					top = Math.max(top, rect.bottom + 10);
				}
			}
			var bottom = (viewport ? viewport.offsetTop + viewport.height : window.innerHeight) - bar.getBoundingClientRect().height - 10;
			var bounds = field.getBoundingClientRect();
			var delta = bounds.top < top ? bounds.top - top : bounds.bottom > bottom ? Math.min(bounds.top - top, bounds.bottom - bottom) : 0;
			if (delta) window.scrollTo({ top: window.pageYOffset + delta, behavior: 'instant' });
		}
		function settled() {
			window.clearTimeout(timer);
			timer = window.setTimeout(adjust, 120);
		}
		window.addEventListener('scroll', settled);
		if (viewport) {
			viewport.addEventListener('resize', settled);
			viewport.addEventListener('scroll', settled);
		}
		timer = window.setTimeout(adjust, 500);
		window.setTimeout(function () {
			window.removeEventListener('scroll', settled);
			if (viewport) {
				viewport.removeEventListener('resize', settled);
				viewport.removeEventListener('scroll', settled);
			}
			window.clearTimeout(timer);
		}, 3000);
	}

	function markDestination() {
		quote.href = quote.href.split('#')[0] + '#hd-enquire';
	}

	function focusFromMarker() {
		if (window.location.hash !== '#hd-enquire') return;
		try {
			window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search);
		} catch (err) {}
		var attempts = 0;
		function attempt() {
			var f = visibleForm();
			if (f && focusForm(f)) return;
			if (++attempts < 30) window.setTimeout(attempt, 100);
		}
		attempt();
	}

	quote.addEventListener('click', function (e) {
		var f = visibleForm();
		var params = {
			link_location: 'mobile_callbar',
			source_page: location.pathname,
			destination: f ? 'form_on_page' : quoteDestination
		};
		if (f) {
			if (typeof window.hdCraneSend === 'function') {
				window.hdCraneSend('quote_button_click', params);
			}
			e.preventDefault();
			var y = f.getBoundingClientRect().top + window.pageYOffset - 90;
			window.scrollTo({ top: y, behavior: 'smooth' });
			focusForm(f);
			return;
		}
		markDestination();
		// Leaving the page: a hit sent now would be lost (GA4 batches for about
		// 5 seconds), so queue it for the next page and let the link navigate
		// normally. See hdCraneDefer in hd-crane-tracking.js.
		if (typeof window.hdCraneDefer === 'function') {
			window.hdCraneDefer('quote_button_click', params);
		}
	});

	function isField(el) {
		return el && /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName) && el.type !== 'submit' && el.type !== 'button';
	}
	document.addEventListener('focusin', function (e) { if (isField(e.target)) bar.classList.add('is-hidden'); });
	document.addEventListener('focusout', function (e) { if (isField(e.target)) bar.classList.remove('is-hidden'); });
	focusFromMarker();
})();
