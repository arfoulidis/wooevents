(function () {
	'use strict';

	var lastFocused = null;

	document.addEventListener('focusin', function (e) {
		var el = e.target;
		if (el && (el.tagName === 'TEXTAREA' || (el.tagName === 'INPUT' && el.type === 'text'))) {
			if (el.classList.contains('wooevents-merge-target')) {
				lastFocused = el;
			}
		}
	});

	document.addEventListener('click', function (e) {
		var btn = e.target.closest ? e.target.closest('.wooevents-tag-btn') : null;
		if (!btn) {
			return;
		}
		var tag = btn.getAttribute('data-tag');
		if (!tag) {
			return;
		}

		if (lastFocused && document.body.contains(lastFocused)) {
			var start = typeof lastFocused.selectionStart === 'number' ? lastFocused.selectionStart : lastFocused.value.length;
			var end = typeof lastFocused.selectionEnd === 'number' ? lastFocused.selectionEnd : start;
			var val = lastFocused.value;
			lastFocused.value = val.slice(0, start) + tag + val.slice(end);
			lastFocused.focus();
			var pos = start + tag.length;
			if (typeof lastFocused.setSelectionRange === 'function') {
				lastFocused.setSelectionRange(pos, pos);
			}
			return;
		}

		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(tag).then(function () {
				var orig = btn.textContent;
				btn.textContent = '✓ ' + orig;
				window.setTimeout(function () {
					btn.textContent = orig;
				}, 900);
			});
		}
	});

	document.addEventListener('submit', function (e) {
		var form = e.target;
		if (form && form.getAttribute) {
			var msg = form.getAttribute('data-we-confirm');
			if (msg && !window.confirm(msg)) {
				e.preventDefault();
			}
		}
	});

	// Event Updates Broadcast UI
	var updateForm = document.getElementById('wooevents-update-form');
	var configEl = document.getElementById('wooevents-updates-config');
	if (!updateForm || !configEl) {
		return;
	}

	var config;
	try {
		config = JSON.parse(configEl.textContent || '{}');
	} catch (err) {
		return;
	}

	var productSelect = document.getElementById('we_upd_product');
	var variationRow = document.getElementById('we_upd_variation_row');
	var variationSelect = document.getElementById('we_upd_variation');
	var onHoldCheck = document.getElementById('we_upd_on_hold');
	var excludeTestCheck = document.getElementById('we_upd_exclude_test');
	var recipientsPanel = document.getElementById('we-recipients-panel');
	var recipientsSummary = document.getElementById('we-recipients-summary');
	var recipientsDetails = document.getElementById('we-recipients-details');
	var recipientsList = document.getElementById('we-recipients-list');
	var recipientsError = document.getElementById('we-recipients-error');
	var subjectInput = document.getElementById('we_upd_subject');
	var testInput = document.getElementById('we_upd_test_to');
	var sendBtn = document.getElementById('we-upd-send-btn');

	var confirmDialog = document.getElementById('we-broadcast-confirm');
	var confirmEventEl = document.getElementById('we-confirm-event');
	var confirmSessionRow = document.getElementById('we-confirm-session-row');
	var confirmSessionEl = document.getElementById('we-confirm-session');
	var confirmSubjectEl = document.getElementById('we-confirm-subject');
	var confirmCountEl = document.getElementById('we-confirm-count');
	var confirmSubmitBtn = document.getElementById('we-confirm-submit-btn');

	var i18n = config.i18n || {};
	var eventsMap = config.events || {};
	var requestSeq = 0;
	var activeController = null;
	var loadingRecipients = false;
	var submittingConfirmed = false;

	if (testInput) {
		testInput.addEventListener('input', function () {
			testInput.setCustomValidity('');
		});
	}

	function formatPair(tpl, a, b) {
		return String(tpl || '')
			.replace('%1$d', String(a))
			.replace('%2$d', String(b))
			.replace('%d', String(a));
	}

	function clearInlineError() {
		if (!recipientsError) {
			return;
		}
		recipientsError.textContent = '';
		recipientsError.hidden = true;
	}

	function showInlineError(text) {
		if (!recipientsError) {
			return;
		}
		recipientsError.textContent = text;
		recipientsError.hidden = false;
	}

	function setRecipientsCount(count) {
		if (recipientsPanel) {
			recipientsPanel.setAttribute('data-count', String(count));
		}
	}

	function getRecipientsCount() {
		if (!recipientsPanel) {
			return 0;
		}
		var n = parseInt(recipientsPanel.getAttribute('data-count') || '0', 10);
		return isNaN(n) ? 0 : n;
	}

	function rebuildVariations(productId) {
		if (!variationSelect || !variationRow) {
			return;
		}
		var ev = eventsMap[String(productId)];
		while (variationSelect.firstChild) {
			variationSelect.removeChild(variationSelect.firstChild);
		}
		var allOpt = document.createElement('option');
		allOpt.value = '0';
		allOpt.textContent = config.allDates || 'All Dates / Sessions';
		variationSelect.appendChild(allOpt);

		if (!ev || !ev.is_variable || !Array.isArray(ev.variations) || ev.variations.length === 0) {
			variationRow.hidden = true;
			return;
		}

		for (var i = 0; i < ev.variations.length; i++) {
			var v = ev.variations[i];
			var opt = document.createElement('option');
			opt.value = String(v.id);
			opt.textContent = String(v.label || ('#' + v.id));
			variationSelect.appendChild(opt);
		}
		variationRow.hidden = false;
	}

	function renderRecipientsUI(count, seats, recipients) {
		setRecipientsCount(count);
		clearInlineError();

		if (recipientsSummary) {
			while (recipientsSummary.firstChild) {
				recipientsSummary.removeChild(recipientsSummary.firstChild);
			}
			var badge = document.createElement('span');
			if (count === 0) {
				badge.className = 'wooevents-badge wooevents-badge--warn';
				badge.textContent = '0';
				recipientsSummary.appendChild(badge);
				recipientsSummary.appendChild(document.createTextNode(' ' + (i18n.noneFound || 'No active participants found.')));
			} else {
				badge.className = 'wooevents-badge wooevents-badge--ok';
				badge.textContent = String(count);
				recipientsSummary.appendChild(badge);
				var tpl = count === 1 ? i18n.summarySingleTpl : i18n.summaryTpl;
				recipientsSummary.appendChild(document.createTextNode(' ' + formatPair(tpl, count, seats)));
			}
		}

		if (recipientsList && recipientsDetails) {
			while (recipientsList.firstChild) {
				recipientsList.removeChild(recipientsList.firstChild);
			}
			if (count === 0 || !Array.isArray(recipients) || recipients.length === 0) {
				recipientsDetails.hidden = true;
				recipientsDetails.open = false;
				return;
			}

			for (var i = 0; i < recipients.length; i++) {
				var r = recipients[i];
				var li = document.createElement('li');

				var strong = document.createElement('strong');
				strong.textContent = r.name || r.email || '';
				li.appendChild(strong);

				li.appendChild(document.createTextNode(' '));

				var emailSpan = document.createElement('span');
				emailSpan.className = 'wooevents-recip-email';
				emailSpan.textContent = '<' + (r.email || '') + '>';
				li.appendChild(emailSpan);

				li.appendChild(document.createTextNode(' '));

				var seatWord = Number(r.seats) === 1 ? (i18n.seatShort || 'seat') : (i18n.seatsShort || 'seats');
				var metaSpan = document.createElement('span');
				metaSpan.className = 'wooevents-recip-meta';
				metaSpan.textContent = '(' + r.seats + ' ' + seatWord + (r.orders ? ' • ' + r.orders : '') + ')';
				li.appendChild(metaSpan);

				if (r.is_test) {
					li.appendChild(document.createTextNode(' '));
					var testBadge = document.createElement('span');
					testBadge.className = 'wooevents-badge wooevents-badge--warn';
					testBadge.textContent = 'TEST';
					li.appendChild(testBadge);
				}

				recipientsList.appendChild(li);
			}
			recipientsDetails.hidden = false;
		}
	}

	function fetchRecipients() {
		if (!productSelect) {
			return;
		}
		var pid = parseInt(productSelect.value || '0', 10);
		if (!pid || isNaN(pid)) {
			setRecipientsCount(0);
			clearInlineError();
			if (recipientsSummary) {
				recipientsSummary.textContent = i18n.selectEvent || 'Select an event to preview recipients.';
			}
			if (recipientsDetails) {
				recipientsDetails.hidden = true;
				recipientsDetails.open = false;
			}
			return;
		}

		var vid = variationSelect && !variationRow.hidden ? parseInt(variationSelect.value || '0', 10) : 0;
		var seq = ++requestSeq;
		loadingRecipients = true;

		if (activeController && typeof activeController.abort === 'function') {
			activeController.abort();
		}
		activeController = typeof AbortController === 'function' ? new AbortController() : null;

		if (recipientsSummary) {
			recipientsSummary.textContent = i18n.loading || 'Loading participants...';
		}

		var body = new FormData();
		body.append('action', 'wooevents_event_recipients');
		body.append('nonce', config.nonce || '');
		body.append('product_id', String(pid));
		body.append('variation_id', String(vid || 0));
		if (onHoldCheck && onHoldCheck.checked) {
			body.append('include_on_hold', '1');
		}
		if (excludeTestCheck && excludeTestCheck.checked) {
			body.append('exclude_test_orders', '1');
		}

		var opts = {
			method: 'POST',
			credentials: 'same-origin',
			body: body
		};
		if (activeController) {
			opts.signal = activeController.signal;
		}

		window.fetch(config.ajaxUrl, opts)
			.then(function (resp) {
				return resp.json();
			})
			.then(function (json) {
				if (seq !== requestSeq) {
					return;
				}
				loadingRecipients = false;
				if (!json || !json.success || !json.data) {
					showInlineError(i18n.loadError || 'Could not load participants.');
					return;
				}
				renderRecipientsUI(
					Number(json.data.recipients_count || 0),
					Number(json.data.seats_count || 0),
					json.data.recipients || []
				);
			})
			.catch(function (err) {
				if (err && err.name === 'AbortError') {
					return;
				}
				if (seq === requestSeq) {
					loadingRecipients = false;
					showInlineError(i18n.loadError || 'Could not load participants.');
				}
			});
	}

	if (productSelect) {
		productSelect.addEventListener('change', function () {
			rebuildVariations(productSelect.value);
			fetchRecipients();
		});
	}
	if (variationSelect) {
		variationSelect.addEventListener('change', fetchRecipients);
	}
	if (onHoldCheck) {
		onHoldCheck.addEventListener('change', fetchRecipients);
	}
	if (excludeTestCheck) {
		excludeTestCheck.addEventListener('change', fetchRecipients);
	}

	if (confirmDialog && typeof confirmDialog.addEventListener === 'function') {
		confirmDialog.addEventListener('close', function () {
			var choice = confirmDialog.returnValue;
			confirmDialog.returnValue = '';
			if (choice !== 'confirm') {
				return;
			}
			submittingConfirmed = true;
			if (sendBtn) {
				sendBtn.disabled = true;
				sendBtn.textContent = i18n.sending || 'Sending...';
			}
			updateForm.submit();
		});
	}

	updateForm.addEventListener('submit', function (e) {
		if (submittingConfirmed) {
			return;
		}

		var submitter = e.submitter || null;
		if (submitter && submitter.name === 'update_action_override') {
			if (submitter.value === 'send_test' && testInput) {
				testInput.setCustomValidity('');
				var val = (testInput.value || '').trim();
				if (!val || !testInput.checkValidity()) {
					e.preventDefault();
					testInput.setCustomValidity(i18n.testEmailInvalid || 'Please enter a valid email address.');
					testInput.focus();
					testInput.reportValidity();
				}
			}
			return;
		}

		if (loadingRecipients) {
			e.preventDefault();
			return;
		}

		// Primary action: send_all
		if (typeof updateForm.checkValidity === 'function' && !updateForm.checkValidity()) {
			e.preventDefault();
			updateForm.reportValidity();
			var firstInvalid = updateForm.querySelector(':invalid');
			if (firstInvalid && typeof firstInvalid.focus === 'function') {
				firstInvalid.focus();
			}
			return;
		}

		var count = getRecipientsCount();
		if (count <= 0) {
			e.preventDefault();
			showInlineError(i18n.noRecipientsErr || 'No recipients to email for this event.');
			if (productSelect) {
				productSelect.focus();
			}
			return;
		}

		clearInlineError();

		if (confirmDialog && typeof confirmDialog.showModal === 'function') {
			e.preventDefault();

			var selectedEventOpt = productSelect && productSelect.options[productSelect.selectedIndex];
			var eventName = selectedEventOpt ? selectedEventOpt.textContent.trim() : '';
			var hasSession = variationRow && !variationRow.hidden && variationSelect && variationSelect.value !== '0';
			var sessionLabel = hasSession && variationSelect.options[variationSelect.selectedIndex]
				? variationSelect.options[variationSelect.selectedIndex].textContent.trim()
				: '';

			if (confirmEventEl) {
				confirmEventEl.textContent = eventName;
			}
			if (confirmSessionRow && confirmSessionEl) {
				confirmSessionEl.textContent = sessionLabel;
				confirmSessionRow.hidden = !hasSession;
			}
			if (confirmSubjectEl && subjectInput) {
				confirmSubjectEl.textContent = subjectInput.value.trim();
			}
			if (confirmCountEl) {
				confirmCountEl.textContent = recipientsSummary ? recipientsSummary.textContent.trim() : String(count);
			}
			if (confirmSubmitBtn) {
				confirmSubmitBtn.textContent = count === 1
					? (i18n.confirmSingle || 'Send to 1 participant')
					: formatPair(i18n.confirmCountTpl || 'Send to %d participants', count, count);
			}

			confirmDialog.showModal();
		} else {
			if (sendBtn) {
				sendBtn.disabled = true;
				sendBtn.textContent = i18n.sending || 'Sending...';
			}
		}
	});
})();
