(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var toggleBtn = document.getElementById('sp-mobile-toggle');
		var sidebar = document.getElementById('sp-sidebar');

		if (toggleBtn && sidebar) {
			toggleBtn.addEventListener('click', function () {
				var open = sidebar.classList.toggle('is-open');
				toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
			});
		}

		var checkAll = document.getElementById('sp-ac-check-all');
		if (checkAll) {
			checkAll.addEventListener('change', function () {
				var rows = document.querySelectorAll('.sp-ac-row-check');
				rows.forEach(function (box) {
					box.checked = checkAll.checked;
				});
			});
		}

		var bulkForm = document.getElementById('sp-ac-bulk-form');
		var bulkSelect = document.getElementById('sp-ac-bulk-select');
		var confirmHint = document.getElementById('sp-ac-bulk-confirm-hint');
		var armed = false;

		if (bulkForm && bulkSelect && confirmHint) {
			bulkSelect.addEventListener('change', function () {
				armed = false;
				confirmHint.style.display = 'none';
			});

			bulkForm.addEventListener('submit', function (e) {
				var val = bulkSelect.value;
				if ((val === 'dismissed' || val === 'resolved') && !armed) {
					e.preventDefault();
					armed = true;
					confirmHint.style.display = 'inline';
				}
			});
		}
	});
})();
