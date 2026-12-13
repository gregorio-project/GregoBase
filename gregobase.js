// GregoBase: the little JavaScript of the site, without any library.
// Loaded with "defer" by templates/layout/header.php on every page.
(function () {
	'use strict';

	// Dialogs: <a data-dialog="id"> opens <dialog id="id">; a [data-close] button inside closes it
	document.addEventListener('click', function (e) {
		var opener = e.target.closest('[data-dialog]');
		if (opener) {
			var dialog = document.getElementById(opener.getAttribute('data-dialog'));
			if (dialog && dialog.showModal) {
				e.preventDefault();
				dialog.showModal();
			}
			return;
		}
		var closer = e.target.closest('dialog [data-close]');
		if (closer) {
			e.preventDefault();
			closer.closest('dialog').close();
			return;
		}
		// A click on the backdrop closes the dialog too
		if (e.target.tagName === 'DIALOG') {
			var r = e.target.getBoundingClientRect();
			if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) {
				e.target.close();
			}
		}
	});

	// Repeated rows of the edit form: <a class="add" data-clone=".clone1"> adds an empty copy
	// of the first row after the last one; <a class="remove"> removes its row
	// Images are next to this script, at the root of the site
	var root = document.currentScript ? new URL('.', document.currentScript.src).pathname : '/';
	var removeLink = ' <a class="remove" href="#"><img src="' + root + 'list-remove.png" alt="Remove" /></a>';
	document.addEventListener('click', function (e) {
		var add = e.target.closest('a.add[data-clone]');
		if (add) {
			e.preventDefault();
			var rows = document.querySelectorAll(add.getAttribute('data-clone'));
			if (!rows.length) return;
			var copy = rows[0].cloneNode(true);
			copy.querySelectorAll('a.remove').forEach(function (a) { a.remove(); });
			copy.querySelectorAll('input:not([type=hidden]), textarea').forEach(function (f) { f.value = ''; });
			copy.querySelectorAll('select').forEach(function (s) { s.selectedIndex = 0; });
			copy.insertAdjacentHTML('beforeend', removeLink);
			rows[rows.length - 1].after(copy);
			copy.querySelectorAll('textarea').forEach(fit);
			var first = copy.querySelector('input, textarea, select');
			if (first) first.focus();
			return;
		}
		var remove = e.target.closest('a.remove');
		if (remove) {
			e.preventDefault();
			remove.parentElement.remove();
		}
	});

	// Text areas grow with their content (where CSS "field-sizing: content" isn't supported)
	var autoSize = !(window.CSS && CSS.supports('field-sizing', 'content'));
	function fit(t) {
		if (!autoSize) return;
		t.style.height = 'auto';
		t.style.height = (t.scrollHeight + 2) + 'px';
	}
	document.addEventListener('input', function (e) {
		if (e.target.tagName === 'TEXTAREA') fit(e.target);
	});
	document.addEventListener('DOMContentLoaded', function () {
		document.querySelectorAll('textarea').forEach(fit);
	});
})();
