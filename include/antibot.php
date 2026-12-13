<?php
/*
 * Cheap barriers against bots on the registration and password forms, without a third-party service:
 *  - a hidden field that only bots fill in;
 *  - a minimum delay between the display of the form and its submission;
 *  - a small proof of work computed by the browser (antibot.js): find a number n such that
 *    SHA-256(challenge + n) starts with GB_POW_BITS zero bits. It takes a second or two in a browser,
 *    but makes mass registrations costly. The challenge is kept in the session and used once.
 * Rate limits per IP address and per e-mail address come on top (gb_throttled()).
 */

const GB_POW_BITS = 18;
const GB_FORM_MIN_SECONDS = 3;

function antibot_fields($form) {
	gb_session_start();
	$challenge = bin2hex(random_bytes(16));
	$_SESSION['antibot'][$form] = array('challenge' => $challenge, 'time' => time());
	return '<p class="hp-field" aria-hidden="true"><label>Leave this empty <input type="text" name="website" value="" tabindex="-1" autocomplete="off" /></label></p>'
		.'<input type="hidden" name="pow" value="" data-challenge="'.$challenge.'" data-bits="'.GB_POW_BITS.'" />'
		.'<noscript><p class="form-errors">This form needs JavaScript (a small computation protects it against robots).</p></noscript>'
		.'<script src="'.gb_base_path().'antibot.js" defer="defer"></script>';
}

// '' if the submission looks human, otherwise an error message
function antibot_check($form, $post) {
	gb_session_resume();
	$a = $_SESSION['antibot'][$form] ?? null;
	unset($_SESSION['antibot'][$form]);
	if(!$a) return 'The form has expired. Please try again.';
	if(!empty($post['website'])) return 'The form could not be submitted.';
	if(time() - $a['time'] < GB_FORM_MIN_SECONDS) return 'The form was submitted too quickly. Please try again.';
	if(time() - $a['time'] > 3600) return 'The form has expired. Please try again.';
	$nonce = (string)($post['pow'] ?? '');
	if(!preg_match('/^\d{1,12}$/', $nonce) || !pow_valid($a['challenge'], $nonce, GB_POW_BITS)) {
		return 'The anti-robot check failed. Please make sure JavaScript is enabled and try again.';
	}
	return '';
}

function pow_valid($challenge, $nonce, $bits) {
	$hash = hash('sha256', $challenge.$nonce, true);
	$full = intdiv($bits, 8);
	for($i = 0; $i < $full; $i++) {
		if($hash[$i] !== "\0") return false;
	}
	$rest = $bits % 8;
	return $rest == 0 || (ord($hash[$full]) >> (8 - $rest)) == 0;
}

?>
