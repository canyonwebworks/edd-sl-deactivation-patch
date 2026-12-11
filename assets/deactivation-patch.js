(function () {

	'use strict';

	if (typeof slVars === 'undefined') {
		return;
	}

	function showMessage(text, type) {
		var statusDiv = document.getElementById('deactivation-status-msg');
		if (!statusDiv) {
			window.alert(text); // graceful fallback if template doesn't have the div
			return;
		}
		statusDiv.textContent = text; // textContent, not innerHTML: no injection risk
		statusDiv.style.display = 'block';
		statusDiv.classList.remove('alert-success', 'alert-danger', 'alert-error');
		statusDiv.classList.add('alert-' + type);
		statusDiv.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
	}

	function showPendingMessage() {
		var pending;
		try {
			pending = sessionStorage.getItem('deactivationStatusMsg');
		} catch (e) {
			return;
		}
		if (!pending) {
			return;
		}
		sessionStorage.removeItem('deactivationStatusMsg');
		try { var p = JSON.parse(pending); showMessage(p.text, p.type); } catch (e) {}
	}

	wp.domReady(function () {
		showPendingMessage();
		document.addEventListener('click', function (e) {
			var link = e.target && e.target.closest
				? e.target.closest('a[href*="edd_action=deactivate_site"], a[data-edd-deactivate-site]')
				: null;

			if (!link) {
				return;
			}

			e.preventDefault();

			if (!window.confirm('Are you sure you want to deactivate this site?')) {
				return;
			}

			var url;
			try {
				url = new URL(link.getAttribute('href'), window.location.href);
			} catch (err) {
				return;
			}

			var licenseId = parseInt(link.dataset.licenseId || url.searchParams.get('license'), 10);
			var siteId    = parseInt(link.dataset.siteId || url.searchParams.get('site_id'), 10);

			if (!licenseId) {
				window.alert('Could not determine the license for this site.');
				return;
			}

			if (!siteId) {
				window.alert('Could not determine which site to deactivate.');
				return;
			}

			link.style.opacity = '0.5';
			link.style.pointerEvents = 'none';

			var payload = { license_id: licenseId };
			if (siteId) {
				payload.site_id = siteId;
			}

			fetch(slVars.url, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': slVars.nonce
				},
				body: JSON.stringify(payload)
			})
				.then(function (res) {
					return res.text().then(function (text) {
						var data = {};
						try { data = text ? JSON.parse(text) : {}; } catch (e) { data = {}; }
						return { ok: res.ok, data: data };
					});
				})
				.then(function (result) {
					if (result.ok) {
						var msg = result.data.message || 'Site deactivated successfully.';
						sessionStorage.setItem('deactivationStatusMsg', JSON.stringify({ text: msg, type: 'success' }));
						// Page refreshes, which is why we are using sessions to display feedback
						window.location.reload();
					} else if (result.data && result.data.code === 'rest_cookie_invalid_nonce') {
						showMessage( 'Your session appears to be cached or expired. Please reload the page and try again.', 'danger' );
					} else {
						var msg = result.data.message || 'Deactivation failed. Please contact support.';
						showMessage( msg, 'danger' );
					}
				})
				.catch(function (err) {
					console.error('Deactivation flow error:', err);
					showMessage('Request failed. Please try again.', 'error');
				})
				.finally(function () {
					link.style.opacity = '';
					link.style.pointerEvents = '';
				});
		});
	});
})();