/* Voucher entry helpers: running totals for lines and checks, a
   settlement check between the two, add-row with a print-capacity
   warning, Enter-to-advance, and a double-submit guard. */
(function () {
    'use strict';

    var linesBody  = document.querySelector('#linesTable tbody');
    var checksBody = document.querySelector('#checksTable tbody');
    var lineTotEl  = document.getElementById('lineTotal');
    var chkTotEl   = document.getElementById('checkTotal');
    var noteEl     = document.getElementById('balanceNote');
    var lineCapEl  = document.getElementById('lineCap');
    var chkCapEl   = document.getElementById('checkCap');
    var form       = document.getElementById('voucherForm');
    var saveBtn    = document.getElementById('saveBtn');

    /* Capacity of the printed A4 box, handed over by the page so that
       this number is never maintained in two places. */
    var CAP = window.CVMS_CAP || { lines: 7, checks: 5 };

    function fmt(n) {
        return n.toLocaleString('en-PH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    /* Amounts are free text so a value pasted from the old Excel file
       ("32,500.00", or carrying a non-breaking space) still parses.
       The server strips the same characters. */
    function parseAmt(v) {
        var n = parseFloat(String(v).replace(/[,\s ₱]/g, ''));
        if (isNaN(n) || n < 0) { return null; }   /* the server rejects negatives too */
        return n;
    }

    function sum(root, cls) {
        var t = 0;
        root.querySelectorAll('.' + cls).forEach(function (i) {
            var v = parseAmt(i.value);
            if (v !== null) { t += v; }
        });
        return t;
    }

    /* Must agree with the server exactly, boundary included: the server
       throws only when the difference is strictly greater than 0.005. */
    function settles(lineTotal, checkTotal) {
        return checkTotal === 0 || Math.abs(checkTotal - lineTotal) <= 0.005;
    }

    /* parseAmt drops a negative, which would leave the running total
       quietly disagreeing with what is in the field. Catch it before
       the round-trip and point at the field. */
    function firstNegative() {
        var fields = form.querySelectorAll('.lineAmt, .checkAmt');
        for (var i = 0; i < fields.length; i++) {
            var raw = fields[i].value.replace(/[^0-9.eE+-]/g, '');
            if (raw !== '' && parseFloat(raw) < 0) { return fields[i]; }
        }
        return null;
    }

    function recalc() {
        var lt = sum(linesBody, 'lineAmt');
        var ct = sum(checksBody, 'checkAmt');
        lineTotEl.textContent = fmt(lt);
        chkTotEl.textContent  = fmt(ct);

        if (ct === 0) {
            /* No checks entered yet - nothing to reconcile. */
            noteEl.textContent = '';
            noteEl.className = 'balance-note';
            return;
        }

        if (settles(lt, ct)) {
            noteEl.textContent = 'Checks settle the voucher in full.';
            noteEl.className = 'balance-note on';
        } else {
            noteEl.textContent = 'Checks total ' + fmt(ct) + ' against a voucher total of '
                + fmt(lt) + ' — a difference of ' + fmt(Math.abs(ct - lt))
                + '. This must match before the voucher can be saved.';
            noteEl.className = 'balance-note off';
        }
    }

    /* Rows past the printed capacity are allowed but flagged: the voucher
       still saves, it just cannot fit the company's paper form. */
    function showCap(body, cap, capEl, label) {
        var n = body.rows.length;
        if (n > cap) {
            capEl.textContent = n + ' ' + label + ' — only ' + cap
                + ' fit the printed form. Split the rest onto a continuation voucher.';
            capEl.className = 'cap-note warn';
        } else {
            capEl.textContent = n + ' of ' + cap + ' ' + label;
            capEl.className = 'cap-note';
        }
    }

    function cloneRow(body) {
        var row = body.rows[0].cloneNode(true);
        row.querySelectorAll('input').forEach(function (i) { i.value = ''; });
        row.querySelectorAll('select').forEach(function (s) { s.selectedIndex = 0; });
        body.appendChild(row);
        return row;
    }

    function addRow(body, cap, capEl, label) {
        var row = cloneRow(body);
        showCap(body, cap, capEl, label);
        var first = row.querySelector('input, select');
        if (first) { first.focus(); }
        return row;
    }

    function addLineRow()  { return addRow(linesBody,  CAP.lines,  lineCapEl, 'lines'); }
    function addCheckRow() { return addRow(checksBody, CAP.checks, chkCapEl,  'checks'); }

    /* Removing a row is not confirmed: it is one row, retyping it is
       cheap, and a dialog on every stray row costs more than the
       mistake. The last row is cleared rather than removed, so the
       grid is never empty. */
    function wireRemove(body, cap, capEl, label) {
        body.addEventListener('click', function (ev) {
            var btn = ev.target.closest ? ev.target.closest('.rowDel') : null;
            if (!btn) { return; }
            var row = btn.closest('tr');
            if (body.rows.length <= 1) {
                row.querySelectorAll('input').forEach(function (i) { i.value = ''; });
                row.querySelectorAll('select').forEach(function (x) { x.selectedIndex = 0; });
            } else {
                row.remove();
            }
            showCap(body, cap, capEl, label);
            recalc();
        });
    }

    /* Enter means "next field", as it does in a spreadsheet - not
       "issue a voucher number", which is irreversible. Ctrl+Enter and the
       button are the deliberate ways to save. */
    function advance(el) {
        var fields = Array.prototype.filter.call(form.elements, function (x) {
            return !x.disabled && x.type !== 'hidden' && x.tagName !== 'BUTTON';
        });
        var i = fields.indexOf(el);
        if (i === -1) { return; }
        if (i === fields.length - 1) { addLineRow(); return; }
        var next = fields[i + 1];
        next.focus();
        if (next.select) { next.select(); }
    }

    form.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Enter') { return; }
        var t = ev.target;
        if (t.tagName === 'BUTTON' || t.tagName === 'A' || t.tagName === 'TEXTAREA') { return; }
        ev.preventDefault();
        if (ev.ctrlKey || ev.metaKey) {
            if (form.requestSubmit) { form.requestSubmit(saveBtn); } else { saveBtn.click(); }
            return;
        }
        advance(t);
    });

    /* The note is a live region, so announce it once the typing stops
       rather than on every digit. */
    var announce;
    function recalcDebounced() {
        noteEl.setAttribute('aria-live', 'off');
        recalc();
        window.clearTimeout(announce);
        announce = window.setTimeout(function () {
            noteEl.setAttribute('aria-live', 'polite');
        }, 500);
    }

    linesBody.addEventListener('input', recalcDebounced);
    checksBody.addEventListener('input', recalcDebounced);

    /* Normalise an amount when the field is left, so she can see it was
       understood rather than wondering why the total looks wrong. */
    form.addEventListener('blur', function (ev) {
        var t = ev.target;
        if (!t.classList || !t.classList.contains('num')) { return; }
        var n = parseAmt(t.value);
        if (n !== null) { t.value = fmt(n); recalc(); }
    }, true);

    document.getElementById('addLine').addEventListener('click', addLineRow);
    document.getElementById('addCheck').addEventListener('click', addCheckRow);

    form.addEventListener('submit', function (ev) {
        var neg = firstNegative();
        if (neg) {
            ev.preventDefault();
            noteEl.textContent = 'An amount cannot be negative. Correct that field and save again.';
            noteEl.className = 'balance-note off';
            neg.focus();
            return;
        }
        /* Catch the mismatch here rather than at the server: a rejected
           POST reloads the page, and a reload is the slowest way to learn
           about a typo. */
        if (!settles(sum(linesBody, 'lineAmt'), sum(checksBody, 'checkAmt'))) {
            ev.preventDefault();
            noteEl.setAttribute('tabindex', '-1');
            noteEl.focus();
            return;
        }
        saveBtn.disabled = true;
        saveBtn.textContent = 'Saving...';
    });

    /* Restore the button when the browser serves this page from its
       back/forward cache. Replaces a fixed 8s timer that could re-enable
       the button while the first save was still in flight. */
    window.addEventListener('pageshow', function () {
        saveBtn.disabled = false;
        saveBtn.textContent = 'Save & print';
    });

    wireRemove(linesBody,  CAP.lines,  lineCapEl, 'lines');
    wireRemove(checksBody, CAP.checks, chkCapEl,  'checks');

    /* Cancel and the four nav links used to discard the voucher with no
       warning. This also makes the sidebar's primary action safe on
       this page, since clicking it reloads the form. */
    var dirty = false;
    form.addEventListener('input', function () { dirty = true; });
    form.addEventListener('submit', function () { dirty = false; });
    window.addEventListener('beforeunload', function (ev) {
        if (!dirty) { return; }
        ev.preventDefault();
        ev.returnValue = '';
    });

    showCap(linesBody,  CAP.lines,  lineCapEl, 'lines');
    showCap(checksBody, CAP.checks, chkCapEl,  'checks');
    recalc();
})();
