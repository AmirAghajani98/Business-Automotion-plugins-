(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		if (typeof window.storePilotTelegram === 'undefined') {
			return;
		}

		var cfg = window.storePilotTelegram;
		var feedbackBox = document.getElementById('sp-tg-feedback');
		var feedbackText = document.getElementById('sp-tg-feedback-text');
		var testConnBtn = document.getElementById('sp-tg-test-conn');
		var sendTestBtn = document.getElementById('sp-tg-send-test');

		function showFeedback(type, message) {
			if (!feedbackBox || !feedbackText) {
				return;
			}
			feedbackBox.className = 'sp-alert sp-alert-' + type;
			feedbackText.textContent = message;
			feedbackBox.style.display = 'block';
		}

		function callAjax(action, button, loadingLabel) {
			var originalText = button.textContent;
			button.disabled = true;
			button.textContent = loadingLabel;

			var body = new URLSearchParams();
			body.append('action', action);
			body.append('nonce', cfg.nonce);

			fetch(cfg.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
				},
				body: body.toString()
			})
				.then(function (res) {
					return res.json();
				})
				.then(function (payload) {
					if (payload && payload.success) {
						showFeedback('success', payload.data && payload.data.message ? payload.data.message : '');
					} else {
						showFeedback('error', payload && payload.data && payload.data.message ? payload.data.message : cfg.i18n.networkError);
					}
				})
				.catch(function () {
					showFeedback('error', cfg.i18n.networkError);
				})
				.finally(function () {
					button.disabled = false;
					button.textContent = originalText;
				});
		}

		if (testConnBtn) {
			testConnBtn.addEventListener('click', function () {
				callAjax('storepilot_telegram_test_connection', testConnBtn, cfg.i18n.testing);
			});
		}

		if (sendTestBtn) {
			sendTestBtn.addEventListener('click', function () {
				callAjax('storepilot_telegram_send_test', sendTestBtn, cfg.i18n.sending);
			});
		}
	});
})();
