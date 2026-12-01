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

/*
 * Плъзгащи бутони за статус (.mx-switch): смяната се праща веднага с AJAX към контролера Toggle.
 * Работи с клик и с плъзгане (надясно = включено, наляво = изключено). При грешка бутонът се връща в предишното положение.
 */
(function () {
	var DRAG_PX = 10;

	function toast(message, isError) {
		var el = document.createElement('div');
		el.className = 'mx-toast' + (isError ? ' error' : '');
		el.textContent = message;
		document.body.appendChild(el);
		setTimeout(function () { el.remove(); }, isError ? 4500 : 2200);
	}

	function csrf() {
		var field = document.querySelector('input[name="csrf"]');
		return field ? field.value : '';
	}

	function send(input) {
		var wanted = input.checked;
		var token = csrf();
		var body = new URLSearchParams({
			kind: input.getAttribute('data-mx-toggle'),
			key: input.getAttribute('data-mx-key'),
			active: wanted ? '1' : '0',
			csrf: token
		});

		input.disabled = true;
		fetch(input.getAttribute('data-mx-url'), {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'X-CSRF-Token': token },
			body: body
		}).then(function (response) {
			return response.json().then(function (json) { return json; }, function () { return { ok: false, message: 'Неочакван отговор на сървъра.' }; });
		}).then(function (json) {
			if (!json.ok) {
				throw new Error(json.message || 'Промяната не е записана.');
			}
			input.checked = json.active === true;
			toast(json.message || 'Записано.', false);
		}).catch(function (error) {
			input.checked = !wanted;
			toast(error.message || 'Промяната не е записана.', true);
		}).then(function () {
			input.disabled = false;
		});
	}

	document.addEventListener('change', function (e) {
		var input = e.target;
		if (input && input.matches && input.matches('input[data-mx-toggle]')) {
			send(input);
		}
	});

	// Плъзгане: при отпускане след движение над прага състоянието става според посоката.
	var drag = null;
	var swallowClick = false;

	document.addEventListener('pointerdown', function (e) {
		var box = e.target.closest ? e.target.closest('.mx-switch') : null;
		var input = box ? box.querySelector('input[data-mx-toggle]') : null;
		drag = input && !input.disabled ? { input: input, x: e.clientX } : null;
	});

	document.addEventListener('pointerup', function (e) {
		if (!drag) {
			return;
		}
		var moved = e.clientX - drag.x;
		var input = drag.input;
		drag = null;

		if (Math.abs(moved) < DRAG_PX) {
			return;
		}
		swallowClick = true;
		setTimeout(function () { swallowClick = false; }, 0);
		var wanted = moved > 0;
		if (input.checked !== wanted) {
			input.checked = wanted;
			input.dispatchEvent(new Event('change', { bubbles: true }));
		}
	});

	// Кликът след плъзгане не бива да върне бутона обратно.
	document.addEventListener('click', function (e) {
		if (swallowClick && e.target.closest && e.target.closest('.mx-switch')) {
			e.preventDefault();
			e.stopPropagation();
			swallowClick = false;
		}
	}, true);
})();
