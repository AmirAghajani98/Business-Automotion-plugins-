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
	});
})();
