// Proof of work of the account forms (see include/antibot.php): find n such that
// SHA-256(challenge + n) starts with `bits` zero bits, then allow the form to be submitted.
(function () {
	var field = document.querySelector('input[name="pow"][data-challenge]');
	if (!field || !window.crypto || !crypto.subtle) return;
	var form = field.form, challenge = field.getAttribute('data-challenge'), bits = +field.getAttribute('data-bits');
	var buttons = form.querySelectorAll('[type="submit"]'), labels = [];
	var enc = new TextEncoder();
	function setButtons(disabled, text) {
		for (var i = 0; i < buttons.length; i++) {
			if (labels[i] === undefined) labels[i] = buttons[i].value;
			buttons[i].disabled = disabled;
			buttons[i].value = text || labels[i];
		}
	}
	function ok(hash) {
		var b = new Uint8Array(hash), full = bits >> 3, rest = bits & 7;
		for (var i = 0; i < full; i++) if (b[i] !== 0) return false;
		return rest === 0 || (b[full] >> (8 - rest)) === 0;
	}
	async function solve() {
		for (var n = 0; ; n += 64) {
			var batch = [];
			for (var k = 0; k < 64; k++) batch.push(crypto.subtle.digest('SHA-256', enc.encode(challenge + (n + k))));
			var hashes = await Promise.all(batch);
			for (k = 0; k < 64; k++) if (ok(hashes[k])) return n + k;
		}
	}
	setButtons(true, 'Please wait…');
	solve().then(function (n) {
		field.value = n;
		setButtons(false);
	});
})();
