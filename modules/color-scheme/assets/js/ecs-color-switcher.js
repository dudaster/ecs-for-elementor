/**
 * ECS Dark Mode Switcher
 *
 * Handles three display modes (toggle, dual, dropdown) for the
 * ECS Dark Mode Switcher widget.  Persists the user's choice via
 * a cookie so PHP can add data-ecs-scheme="alt" to <html> before
 * first paint — cache-safe.
 *
 * On sites with the WP Consent API, the cookie lasts a year only with
 * consent for the "preferences" category; otherwise it is a session cookie.
 *
 * No dependencies — vanilla JS, loaded in the footer.
 */
(function () {
	'use strict';

	// Guard against double-init when loaded more than once.
	if ( window.__ecsDmsReady ) { return; }
	window.__ecsDmsReady = true;

	var COOKIE_NAME = 'ecs_color_scheme';
	var ALT_VALUE   = 'alt';
	var ONE_YEAR    = 31536000; // seconds

	/**
	 * Get the current active scheme ('alt' or null).
	 */
	function getCurrentScheme() {
		return document.documentElement.getAttribute('data-ecs-scheme');
	}

	/**
	 * Apply a scheme by setting / removing the attribute on <html>.
	 */
	function applyScheme(scheme) {
		if (scheme === ALT_VALUE) {
			document.documentElement.setAttribute('data-ecs-scheme', ALT_VALUE);
		} else {
			document.documentElement.removeAttribute('data-ecs-scheme');
		}
		swapLogos(scheme === ALT_VALUE);
	}

	/**
	 * Swap site logo src when dark mode is active.
	 * Targets the Elementor Site Logo widget and the standard WP custom logo.
	 * Stores the original src in data-ecs-logo-default so it can be restored.
	 */
	function swapLogos(isAlt) {
		var cfg     = window.ecsSchemeConfig || {};
		var darkUrl = cfg.darkLogoUrl;
		if (!darkUrl) { return; }

		document.querySelectorAll(
			'.elementor-widget-theme-site-logo img, .elementor-widget-site-logo img, a.custom-logo-link img'
		).forEach(function(img) {
			if (isAlt) {
				if (!img.dataset.ecsLogoDefault) {
					img.dataset.ecsLogoDefault = img.src;
				}
				if (img.src !== darkUrl) {
					img.src = darkUrl;
					img.srcset = '';
				}
			} else {
				if (img.dataset.ecsLogoDefault) {
					img.src = img.dataset.ecsLogoDefault;
					img.dataset.ecsLogoDefault = '';
				}
			}
		});
	}

	/**
	 * Persist the choice as a cookie so both PHP (server-side, for cache-aware
	 * pages) and the inline anti-FOUC script can read it before first paint.
	 */
	function persistScheme(scheme) {
		if (scheme === ALT_VALUE) {
			writeAltCookie();
		} else {
			document.cookie = COOKIE_NAME + '=; path=/; max-age=0; SameSite=Lax';
		}
	}

	/**
	 * Write the dark choice: for a year when it may be remembered, otherwise
	 * as a session cookie (no max-age), which the browser drops on close.
	 */
	function writeAltCookie() {
		var lifetime = canRemember() ? '; max-age=' + ONE_YEAR : '';
		document.cookie = COOKIE_NAME + '=' + ALT_VALUE + '; path=/' + lifetime + '; SameSite=Lax';
	}

	/**
	 * True while a consent plugin is still deciding the consent type (opt-in or
	 * opt-out). Until then wp_has_consent() answers true for every category.
	 */
	function consentTypePending() {
		return !! window.waitfor_consent_hook && typeof window.wp_consent_type === 'undefined';
	}

	/**
	 * Whether the choice may be kept for a year. Without the WP Consent API
	 * nothing changes; with it, the "preferences" category must be allowed.
	 */
	function canRemember() {
		if ( typeof window.wp_has_consent !== 'function' ) {
			return true;
		}
		return ! consentTypePending() && window.wp_has_consent( 'preferences' );
	}

	/**
	 * Rewrite a stored dark choice to match the current consent. Page loads
	 * pass extend=false: they only shorten the cookie, never restart its year.
	 */
	function syncCookieLifetime( extend ) {
		if ( ! hasAltCookie() || ( canRemember() && ! extend ) ) {
			return;
		}
		writeAltCookie();
	}

	/**
	 * Return true if the user has a manually stored scheme preference.
	 */
	function hasCookie() {
		return /(?:^|;\s*)ecs_color_scheme=/.test( document.cookie );
	}

	function hasAltCookie() {
		return /(?:^|;\s*)ecs_color_scheme=alt(?:;|$)/.test( document.cookie );
	}

	/**
	 * Sync every widget on the page to the current scheme.
	 * Handles toggle, dual, and dropdown display types.
	 */
	function syncAllWidgets() {
		var isAlt = getCurrentScheme() === ALT_VALUE;

		document.querySelectorAll('.ecs-dms-wrap').forEach(function (wrap) {
			// Wrapper gets .is-alt for CSS toggle state switching
			wrap.classList.toggle('is-alt', isAlt);

			var display = wrap.dataset.display;

			if (display === 'toggle') {
				var btn = wrap.querySelector('.ecs-dms-btn');
				if (btn) {
					btn.classList.toggle('is-active', isAlt);
				}

			} else if (display === 'dual') {
				wrap.querySelectorAll('.ecs-dms-btn').forEach(function (btn) {
					var isActive = btn.dataset.scheme === ALT_VALUE ? isAlt : !isAlt;
					btn.classList.toggle('is-active', isActive);
					btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
				});

			} else if (display === 'dropdown') {
				var select = wrap.querySelector('.ecs-dms-select');
				if (select) {
					select.value = isAlt ? ALT_VALUE : 'default';
				}
			}
		});
	}

	/**
	 * Click handler — handles toggle and dual buttons.
	 */
	function handleClick(event) {
		var btn = event.target.closest('.ecs-dms-btn');
		if (!btn) { return; }

		var wrap = btn.closest('.ecs-dms-wrap');
		if (!wrap) { return; }

		var newScheme;

		if (wrap.dataset.display === 'dual') {
			// Each dual button carries its target scheme explicitly
			newScheme = btn.dataset.scheme;
		} else {
			// Toggle: flip the current scheme
			newScheme = getCurrentScheme() === ALT_VALUE ? 'default' : ALT_VALUE;
		}

		applyScheme(newScheme);
		persistScheme(newScheme);
		syncAllWidgets();
	}

	/**
	 * Change handler — handles dropdown.
	 */
	function handleDropdownChange(event) {
		var select = event.target;
		if (!select.classList.contains('ecs-dms-select')) { return; }

		applyScheme(select.value);
		persistScheme(select.value);
		syncAllWidgets();
	}

	// ── Init ─────────────────────────────────────────────────────────────────

	function init() {
		// Sync widgets and logo to whatever the anti-FOUC script already set on <html>
		syncAllWidgets();
		swapLogos(getCurrentScheme() === ALT_VALUE);

		// System Auto: if enabled and no manual preference stored,
		// follow live OS theme changes.
		var cfg = window.ecsSchemeConfig || {};
		if ( cfg.systemAuto ) {
			var mq = window.matchMedia && window.matchMedia( '(prefers-color-scheme: dark)' );
			if ( mq ) {
				mq.addEventListener( 'change', function ( e ) {
					if ( ! hasCookie() ) {
						applyScheme( e.matches ? ALT_VALUE : 'default' );
						syncAllWidgets();
					}
				} );
			}
		}

		// WP Consent API: shorten a choice stored without consent (e.g. before
		// the site added a cookie banner), and follow consent changes made later.
		if ( ! consentTypePending() ) {
			syncCookieLifetime( false );
		}
		document.addEventListener( 'wp_consent_type_defined', function () {
			syncCookieLifetime( false );
		} );
		document.addEventListener( 'wp_listen_for_consent_change', function ( e ) {
			if ( e.detail && e.detail.preferences ) {
				syncCookieLifetime( true );
			}
		} );

		// Delegate on document so Elementor re-renders don't require re-binding
		document.addEventListener('click', handleClick);
		document.addEventListener('change', handleDropdownChange);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
