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

	// A submit button with data-confirm="question" asks before sending its form
	document.addEventListener('click', function (e) {
		var b = e.target.closest('[data-confirm]');
		if (b && !window.confirm(b.getAttribute('data-confirm'))) e.preventDefault();
	});

	// Import of a PDF into the page images of a source: the file is sent in chunks small enough for the
	// limits of PHP to /source/<id>/import (action start, chunk..., finish), then split by the PDF worker.
	// fields: the element holding the fields of the import (.pdf-fields); say(text): progress
	var uploadPdf = function (fields, url, nonce, say) {
		var file = fields.querySelector('input[type=file]').files[0];
		var post = function (data) {
			data.append('gb_nonce', nonce);
			return fetch(url, { method: 'POST', body: data, credentials: 'same-origin' })
				.then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.error || r.statusText); return j; }); });
		};
		var start = new FormData();
		fields.querySelectorAll('input[name]').forEach(function (i) {
			if (i.type === 'file' || ((i.type === 'radio' || i.type === 'checkbox') && !i.checked)) return;
			start.append(i.name, i.value);
		});
		start.set('action', 'start');
		start.set('size', file.size);
		say('Starting the upload of the PDF…');
		return post(start).then(function (j) {
			var offset = 0;
			var next = function () {
				if (offset >= file.size) {
					var fin = new FormData();
					fin.append('action', 'finish');
					fin.append('import', j.id);
					return post(fin);
				}
				var chunk = new FormData();
				chunk.append('action', 'chunk');
				chunk.append('import', j.id);
				chunk.append('offset', offset);
				chunk.append('chunk', file.slice(offset, offset + j.chunk), 'chunk');
				return post(chunk).then(function (r) {
					offset = r.received;
					say('PDF uploaded: ' + Math.floor(100 * offset / file.size) + ' %');
					return next();
				});
			};
			return next();
		});
	};
	var pdfChosen = function (fields, say) {
		var input = fields && fields.querySelector('input[type=file]');
		var file = input && input.files[0];
		if (!file) return false;
		if (file.size > Number(fields.getAttribute('data-max-bytes'))) { say('This PDF is too large.'); return null; }
		return true;
	};

	document.addEventListener('submit', function (e) {
		var form = e.target;
		var fields = form.querySelector('.pdf-fields');
		if (!fields) return;
		var progress = form.querySelector('.import-progress');
		var button = form.querySelector('input[type=submit]');
		var say = function (t) { if (progress) progress.textContent = t; };
		var chosen = pdfChosen(fields, say);
		if (form.classList.contains('pdf-import')) {
			// Page of the import: only the PDF
			e.preventDefault();
			if (chosen === false) { say('Choose a PDF file.'); return; }
			if (!chosen) return;
			button.disabled = true;
			uploadPdf(fields, form.action, form.querySelector('input[name=gb_nonce]').value, say).then(function () {
				say('Uploaded: the PDF is being split.');
				window.location.reload();
			}).catch(function (err) {
				say('Error: ' + err.message);
				button.disabled = false;
			});
			return;
		}
		// Form of the source: without a PDF, sent as usual; with one, the source is saved first (JSON),
		// then the PDF is uploaded to its import, whose page follows the splitting
		if (chosen === false) return;
		e.preventDefault();
		if (!chosen) return;
		var data = new FormData(form);
		data.delete('pdf');
		data.set('ajax', '1');
		button.disabled = true;
		say('Saving the source…');
		var box = form.parentNode.querySelector('.form-errors.ajax');
		if (box) box.remove();
		fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (j) {
				if (!j.id) {
					var div = document.createElement('div');
					div.className = 'form-errors ajax';
					div.innerHTML = (j.errors || ['The source couldn\'t be saved.']).map(function (m) { return '<p>' + m + '</p>'; }).join('');
					form.parentNode.insertBefore(div, form);
					div.scrollIntoView();
					say('');
					button.disabled = false;
					return;
				}
				return uploadPdf(fields, j.import, j.nonce, say).then(function () {
					window.location.href = j.import;
				}).catch(function (err) {
					// The source is saved (sending the form again would make a second one): say so
					var div = document.createElement('div');
					div.className = 'form-errors ajax';
					var p = document.createElement('p');
					p.textContent = 'The source is saved, but the PDF wasn\'t sent: ' + err.message + ' ';
					var a = document.createElement('a');
					a.href = j.import;
					a.textContent = 'Send it again from the page of the import.';
					p.appendChild(a);
					div.appendChild(p);
					form.parentNode.insertBefore(div, form);
					div.scrollIntoView();
					say('');
				});
			}).catch(function (err) {
				say('Error: ' + err.message);
				button.disabled = false;
			});
	});

	// State of an import being split: followed until it ends, then the page is reloaded
	document.addEventListener('DOMContentLoaded', function () {
		var box = document.getElementById('import-status');
		if (!box || box.getAttribute('data-running') !== '1') return;
		var timer = setInterval(function () {
			fetch(box.getAttribute('data-status-url'), { credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (s) {
					if (!s) return;
					var pages = box.querySelector('.import-pages');
					if (pages && s.pdf_pages) pages.textContent = ' — ' + s.pages_done + ' / ' + s.pdf_pages + ' pages';
					if (s.status !== 'queued' && s.status !== 'running') {
						clearInterval(timer);
						window.location.reload();
					}
				}).catch(function () {});
		}, 3000);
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
			copy.querySelectorAll('input:not([type=hidden]), textarea').forEach(function (f) { f.value = f.getAttribute('data-default') || ''; });
			copy.querySelectorAll('select').forEach(function (s) { s.selectedIndex = 0; });
			copy.insertAdjacentHTML('beforeend', removeLink);
			rows[rows.length - 1].after(copy);
			copy.querySelectorAll('textarea').forEach(fit);
			copy.querySelectorAll('select').forEach(function (s) { s.dispatchEvent(new Event('change', { bubbles: true })); });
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

	// Edit form: without initial, the first word can't have the styles that put the letter after it in capitals
	(function () {
		var initial = document.getElementById('initial'), firstWord = document.getElementById('first_word');
		if (!initial || !firstWord) return;
		var options = firstWord.querySelectorAll('option[value="solesmes"], option[value="letter"]');
		var sync = function () {
			var none = initial.value === '0';
			options.forEach(function (o) {
				if (none && o.selected) firstWord.value = '';
				o.disabled = o.hidden = none;
			});
		};
		initial.addEventListener('change', sync);
		sync(); // the browser may have kept the former values of the form
	})();

	// Advanced search: a field that takes a few values has a list of them (<template data-values="usage">),
	// the others a text field with an example
	document.addEventListener('change', function (e) {
		if (!e.target.matches('.criterion select[name="field[]"]')) return;
		var old = e.target.closest('.criterion').querySelector('[name="q[]"]');
		var values = document.querySelector('template[data-values="' + e.target.value + '"]');
		var field;
		if (values) {
			field = values.content.firstElementChild.cloneNode(true);
		} else if (old.tagName === 'INPUT') {
			field = old;
		} else {
			field = document.createElement('input');
			field.type = 'text';
			field.name = 'q[]';
			field.setAttribute('aria-label', 'Text');
		}
		if (!values) {
			var option = e.target.selectedOptions[0];
			field.placeholder = option.getAttribute('data-example');
			field.removeAttribute('list');
			if (option.hasAttribute('data-list')) {
				field.setAttribute('list', option.getAttribute('data-list'));
				field.setAttribute('autocomplete', 'off');
			}
		}
		if (field !== old) old.replaceWith(field);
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

	// Suggestions of existing names (tags of the edit form, tags and versions of the search), through the
	// <datalist data-src="..."> that the fields share (copies keep the list attribute):
	// the browser shows the list in its own style and handles the keyboard
	var suggestTimer = null;
	var suggestList = function (t) {
		var list = t.matches && t.matches('input[list]') && document.getElementById(t.getAttribute('list'));
		return list && list.hasAttribute('data-src') ? list : null;
	};
	function setSuggestions(list, names) {
		list.replaceChildren.apply(list, names.map(function (name) {
			var o = document.createElement('option');
			o.value = name;
			return o;
		}));
	}
	document.addEventListener('input', function (e) {
		var input = e.target, list = suggestList(input);
		if (!list) return;
		clearTimeout(suggestTimer);
		var query = input.value.trim();
		// A suggestion was chosen (inputType isn't set by every browser): no new search,
		// which would open the list again
		var chosen = e.inputType === 'insertReplacementText'
			|| Array.prototype.some.call(list.options, function (o) { return o.value === input.value; });
		if (!query || chosen) {
			setSuggestions(list, []);
			return;
		}
		suggestTimer = setTimeout(function () {
			fetch(list.getAttribute('data-src') + '?q=' + encodeURIComponent(query))
				.then(function (r) { return r.ok ? r.json() : []; })
				.then(function (names) {
					// Too late: the field changed or was left meanwhile
					if (input.value.trim() !== query || document.activeElement !== input) return;
					setSuggestions(list, names);
				})
				.catch(function () {});
		}, 200);
	});
	// Chrome opens the list on a click in a field: empty it when leaving a field,
	// so that the next one doesn't show the suggestions of the previous one
	document.addEventListener('focusout', function (e) {
		var list = suggestList(e.target);
		if (!list) return;
		clearTimeout(suggestTimer);
		setSuggestions(list, []);
	});

	// Filter fields of long lists: <input class="list-filter" data-filter="#list"> hides the items
	// of #list that don't contain all the words typed (case, accents and æ/œ aside), and the sections left empty.
	// The field is hidden in the HTML, so that it only shows where this script runs.
	function plain(s) {
		return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/æ/g, 'ae').replace(/œ/g, 'oe');
	}
	document.addEventListener('DOMContentLoaded', function () {
		document.querySelectorAll('input.list-filter[data-filter]').forEach(function (input) {
			var list = document.querySelector(input.getAttribute('data-filter'));
			if (!list) return;
			var items = Array.prototype.map.call(list.querySelectorAll('li'), function (li) {
				return [li, plain(li.textContent + ' ' + (li.title || ''))];
			});
			input.hidden = false;
			input.addEventListener('input', function () {
				var words = plain(input.value).split(/\s+/).filter(Boolean);
				items.forEach(function (it) {
					it[0].hidden = !words.every(function (w) { return it[1].indexOf(w) >= 0; });
				});
				list.querySelectorAll('section').forEach(function (sec) {
					sec.hidden = !sec.querySelector('li:not([hidden])');
				});
			});
		});
	});
	// Times written in UTC by the server (<time class="local-time" datetime="...Z">): shown in the
	// reader's time zone, the UTC time staying in the tooltip
	document.querySelectorAll('time.local-time').forEach(function (el) {
		var d = new Date(el.getAttribute('datetime'));
		if (isNaN(d)) return;
		var p = function (n) { return (n < 10 ? '0' : '') + n; };
		el.title = el.textContent;
		el.textContent = d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate())
			+ ' ' + p(d.getHours()) + ':' + p(d.getMinutes());
	});
	// Score waiting to be rendered (<p data-render-status="url" data-wait="seconds">): its state is asked
	// again, more rarely when the wait is long, and the page reloads only once the rendering is over
	document.querySelectorAll('[data-render-status]').forEach(function (el) {
		var url = el.getAttribute('data-render-status');
		var delay = function (wait) { return Math.min(60, Math.max(5, Math.round(wait / 3))) * 1000; };
		var ask = function () {
			fetch(url, { cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (state) {
				if (state.status !== 'queued' && state.status !== 'running') {
					location.reload();
					return;
				}
				if (state.text) el.textContent = state.text;
				setTimeout(ask, delay(state.wait));
			}).catch(function () { setTimeout(ask, 60000); });
		};
		setTimeout(ask, delay(parseInt(el.getAttribute('data-wait'), 10) || 0));
	});
})();
