/* Тема на админа: тъмна или светла. Избраната се пази в браузъра; без избор следва настройката на системата. */
(function () {
	var KEY = 'aiAdminTheme';
	var root = document.documentElement;

	function stored() {
		try { return localStorage.getItem(KEY); } catch (e) { return null; }
	}

	function initial() {
		var saved = stored();
		if (saved === 'light' || saved === 'dark') {
			return saved;
		}
		return window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
	}

	function apply(theme) {
		root.setAttribute('data-bs-theme', theme);
	}

	// Изпълнява се в <head>, преди първото рисуване, за да няма проблясване.
	apply(initial());

	document.addEventListener('click', function (e) {
		var button = e.target.closest ? e.target.closest('[data-mx-theme-toggle]') : null;
		if (!button) {
			return;
		}
		var next = root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
		try { localStorage.setItem(KEY, next); } catch (err) { /* частен режим: темата важи само за страницата */ }
		apply(next);
	});
})();
