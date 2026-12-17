/*
 * Organizr -> Jellyfin SSO bridge.
 *
 * Load this in Jellyfin's web client (see contrib/jellyfin/README.md). Organizr sets a
 * `jellyfin_credentials` cookie on the parent domain (e.g. .example.com) when you sign in,
 * but Jellyfin web reads its session from localStorage, which is per-origin. This copies
 * the cookie into Jellyfin's localStorage so jellyfin.example.com picks up the session
 * that homepage.example.com created.
 *
 * Load it as a plain (non-deferred) script at the top of <head> so it runs before the
 * Jellyfin bundles. If it runs later, it reloads the page once to apply the session.
 */
(function () {
	'use strict';
	var CREDENTIALS_KEY = 'jellyfin_credentials';
	var MARKER_KEY = 'organizr_sso_token';
	var RELOAD_FLAG = 'organizr_sso_reloaded';

	function readCookie(name) {
		var match = document.cookie.match(new RegExp('(?:^|;\\s*)' + name + '=([^;]*)'));
		if (!match) {
			return null;
		}
		try {
			return decodeURIComponent(match[1]);
		} catch (e) {
			return null;
		}
	}

	function readJson(value) {
		try {
			return JSON.parse(value);
		} catch (e) {
			return null;
		}
	}

	function appStarted() {
		return typeof window.ApiClient !== 'undefined' || document.readyState === 'complete';
	}

	function reloadOnce() {
		if (appStarted() && !sessionStorage.getItem(RELOAD_FLAG)) {
			sessionStorage.setItem(RELOAD_FLAG, '1');
			window.location.reload();
		}
	}

	try {
		var stored = readJson(localStorage.getItem(CREDENTIALS_KEY)) || {};
		var servers = Array.isArray(stored.Servers) ? stored.Servers : [];
		var handedOver = localStorage.getItem(MARKER_KEY);
		var cookie = readJson(readCookie(CREDENTIALS_KEY));
		var incoming = cookie && Array.isArray(cookie.Servers) ? cookie.Servers[0] : null;

		if (!incoming || !incoming.AccessToken) {
			// Signed out of Organizr: drop the session it handed over, keep manual Jellyfin logins.
			if (handedOver) {
				servers.forEach(function (server) {
					if (server.AccessToken === handedOver) {
						delete server.AccessToken;
						delete server.UserId;
					}
				});
				stored.Servers = servers;
				localStorage.setItem(CREDENTIALS_KEY, JSON.stringify(stored));
				localStorage.removeItem(MARKER_KEY);
			}
			return;
		}

		// Already applied; respect any manual sign-out or account switch since then.
		if (handedOver === incoming.AccessToken) {
			return;
		}

		var target = null;
		servers.forEach(function (server) {
			if (server.Id === incoming.Id) {
				target = server;
			}
		});
		if (!target) {
			target = { Id: incoming.Id };
			servers.unshift(target);
		}
		target.AccessToken = incoming.AccessToken;
		target.UserId = incoming.UserId;
		target.ManualAddress = target.ManualAddress || incoming.ManualAddress || window.location.origin;
		target.DateLastAccessed = Date.now();
		stored.Servers = servers;
		localStorage.setItem(CREDENTIALS_KEY, JSON.stringify(stored));
		localStorage.setItem(MARKER_KEY, incoming.AccessToken);
		reloadOnce();
	} catch (e) {
		if (window.console) {
			console.warn('Organizr SSO bridge:', e);
		}
	}
})();
