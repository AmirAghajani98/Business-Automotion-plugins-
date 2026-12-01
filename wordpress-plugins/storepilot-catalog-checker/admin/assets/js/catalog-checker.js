(function () {
	'use strict';

	var cfg = window.storePilotCatalogChecker || {};
	var root = document.querySelector('[data-sp-cc-root]');
	var feedbackBox = document.getElementById('sp-cc-feedback');
	var pollTimer = null;

	function showFeedback(type, message) {
		if (!feedbackBox) return;
		feedbackBox.style.display = 'block';
		feedbackBox.className = 'sp-alert ' + (type === 'success' ? 'sp-alert-success' : 'sp-alert-error');
		var p = feedbackBox.querySelector('p');
		if (p) p.textContent = message;
	}

	function postAjax(action, extraData) {
		var body = new URLSearchParams();
		body.append('action', action);
		body.append('nonce', cfg.nonce || '');
		Object.keys(extraData || {}).forEach(function (k) {
			body.append(k, String(extraData[k]));
		});

		return fetch(cfg.ajaxUrl || '', {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString(),
		}).then(function (r) {
			return r.json();
		});
	}

	function updateDashboard(state, healthScore) {
		if (!root || !state) return;

		var total = Number(state.total_products || 0);
		var scanned = Number(state.scanned_products || 0);
		var pct = total > 0 ? Math.min(100, Math.round((scanned / total) * 100)) : (state.status === 'completed' ? 100 : 0);

		var labels = {
			idle: 'آماده برای بررسی',
			queued: 'در صف اجرا',
			running: 'در حال بررسی محصولات...',
			paused: 'متوقف‌شده',
			completed: 'بررسی تکمیل شد',
			failed: 'متوقف به دلیل خطا',
			cancelled: 'لغوشده',
		};

		var elTotal = root.querySelector('[data-sp-cc-total]');
		var elScanned = root.querySelector('[data-sp-cc-scanned]');
		var elHealthy = root.querySelector('[data-sp-cc-healthy]');
		var elIssues = root.querySelector('[data-sp-cc-issues]');
		var elStatusLabel = root.querySelector('[data-sp-cc-status-label]');
		var elPctText = root.querySelector('[data-sp-cc-progress-text]');
		var elPctBar = root.querySelector('[data-sp-cc-progress-bar]');
		var elScore = root.querySelector('[data-sp-cc-health-score]');
		var elScoreBar = root.querySelector('[data-sp-cc-health-bar]');

		if (elTotal && total > 0) elTotal.textContent = String(total);
		if (elScanned) elScanned.textContent = String(scanned);
		if (elHealthy) elHealthy.textContent = String(state.healthy_products || 0);
		if (elIssues) elIssues.textContent = String(state.issues_detected || 0);
		if (elStatusLabel) elStatusLabel.textContent = labels[state.status] || state.status;
		if (elPctText) elPctText.textContent = pct + '%';
		if (elPctBar) elPctBar.style.width = pct + '%';

		if (typeof healthScore === 'number') {
			if (elScore) elScore.innerHTML = String(healthScore) + ' <span>/ 100</span>';
			if (elScoreBar) elScoreBar.style.width = healthScore + '%';
		}

		root.setAttribute('data-sp-cc-status', state.status || 'idle');
	}

	function startPolling() {
		if (pollTimer) return;
		pollTimer = window.setInterval(function () {
			postAjax('storepilot_cc_scan_status', {})
				.then(function (res) {
					if (!res || !res.success || !res.data) return;
					var state = res.data.state;
					updateDashboard(state, res.data.health_score);
					if (state.status !== 'queued' && state.status !== 'running') {
						window.clearInterval(pollTimer);
						pollTimer = null;
					}
				})
				.catch(function () {
					window.clearInterval(pollTimer);
					pollTimer = null;
				});
		}, 2500);
	}

	if (root) {
		var initialStatus = root.getAttribute('data-sp-cc-status');
		if (initialStatus === 'queued' || initialStatus === 'running') {
			startPolling();
		}

		root.querySelectorAll('[data-sp-cc-command]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var command = btn.getAttribute('data-sp-cc-command');
				btn.disabled = true;
				postAjax('storepilot_cc_scan_control', { command: command })
					.then(function (res) {
						if (res && res.success) {
							showFeedback('success', (res.data && res.data.message) || 'درخواست با موفقیت انجام شد.');
							if (res.data && res.data.state) {
								updateDashboard(res.data.state);
							}
							if (command === 'start' || command === 'rescan' || command === 'resume') {
								startPolling();
							}
							window.setTimeout(function () {
								window.location.reload();
							}, 900);
						} else {
							showFeedback('error', (res && res.data && res.data.message) || cfg.i18n.networkError);
							btn.disabled = false;
						}
					})
					.catch(function () {
						showFeedback('error', cfg.i18n.networkError || 'خطا در ارتباط با سرور.');
						btn.disabled = false;
					});
			});
		});

		var recheckForm = root.querySelector('[data-sp-cc-recheck-form]');
		if (recheckForm) {
			recheckForm.addEventListener('submit', function (e) {
				e.preventDefault();
				var input = recheckForm.querySelector('input[name="product_id"]');
				var productId = input ? parseInt(input.value, 10) : 0;
				if (!productId || productId <= 0) return;

				var submitBtn = recheckForm.querySelector('button[type="submit"]');
				if (submitBtn) submitBtn.disabled = true;

				postAjax('storepilot_cc_recheck_product', { product_id: productId })
					.then(function (res) {
						if (res && res.success) {
							showFeedback('success', res.data.message || 'محصول بررسی شد.');
						} else {
							showFeedback('error', (res && res.data && res.data.message) || cfg.i18n.networkError);
						}
					})
					.catch(function () {
						showFeedback('error', cfg.i18n.networkError || 'خطا در ارتباط با سرور.');
					})
					.finally(function () {
						if (submitBtn) submitBtn.disabled = false;
					});
			});
		}
	}

	// Safe inline confirmation for Reset Settings (no window.confirm).
	var resetTrigger = document.querySelector('[data-sp-cc-reset-trigger]');
	var resetConfirm = document.querySelector('[data-sp-cc-reset-confirm]');
	var resetCancel = document.querySelector('[data-sp-cc-reset-cancel]');
	if (resetTrigger && resetConfirm) {
		resetTrigger.addEventListener('click', function () {
			resetTrigger.style.display = 'none';
			resetConfirm.style.display = 'inline-flex';
		});
		if (resetCancel) {
			resetCancel.addEventListener('click', function () {
				resetConfirm.style.display = 'none';
				resetTrigger.style.display = 'inline-flex';
			});
		}
	}
})();
