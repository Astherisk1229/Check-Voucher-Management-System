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
    /* parseFloat() takes the longest numeric PREFIX, so '74OO' yields 74
       and '32 500,00' yields 3250000. Match the whole string first, the
       same grammar the server uses, or a typo gets laundered into a
       plausible figure. */
    /* Same grammar as the server, and for the same two reasons.
       Grouping is checked BEFORE separators are stripped, or the
       European "32 500,00" silently becomes 3,250,000. And the whole
       string must match, or parseFloat()'s longest-prefix behaviour
       turns a typo like "74OO" into a tidy 74.00. */
    var AMOUNT = /^(?:\d{1,3}(?:[, ]\d{3})+|\d+)(?:\.\d{1,2})?$/;

    function normAmt(v) {
        return String(v)
            .replace(/\u20B1/g, '')
            .replace(/[\u00A0\u2007\u2009\u202F]/g, ' ')
            .trim();
    }

    function parseAmt(v) {
        var str = normAmt(v);
        if (str === '' || !AMOUNT.test(str)) { return null; }
        var n = parseFloat(str.replace(/[, ]/g, ''));
        return isNaN(n) ? null : n;
    }

    function sum(root, cls) {
        var t = 0;
        root.querySelectorAll('.' + cls).forEach(function (i) {
            var v = parseAmt(i.value);
            if (v !== null) { t += v; }
        });
        return t;
    }

    /* Mirrors the server exactly: whether a check was ENTERED, not
       whether its total is positive, and the same 0.005 boundary.
       Two checks netting to zero must not read as "no checks". */
    function hasChecks() {
        return Array.prototype.some.call(
            checksBody.querySelectorAll('input'),
            function (i) { return i.value.trim() !== ''; }
        );
    }

    function settles(lineTotal, checkTotal) {
        return !hasChecks() || Math.abs(checkTotal - lineTotal) <= 0.005;
    }

    /* parseAmt drops anything it cannot parse in full, so the running
       total would quietly disagree with the field. Catch it before the
       round-trip and point at the offending cell. */
    function firstBadAmount() {
        var fields = form.querySelectorAll('.lineAmt, .checkAmt');
        for (var i = 0; i < fields.length; i++) {
            if (fields[i].value.trim() !== '' && parseAmt(fields[i].value) === null) {
                return fields[i];
            }
        }
        return null;
    }

    function recalc(silent) {
        var lt = sum(linesBody, 'lineAmt');
        var ct = sum(checksBody, 'checkAmt');
        lineTotEl.textContent = fmt(lt);
        chkTotEl.textContent  = fmt(ct);
        if (silent) { return; }          /* leave the live region alone */

        if (!hasChecks()) {
            /* No check entered yet - nothing to reconcile. Keyed on
               whether a field is filled, not on the total: a check row
               with a number but no amount still needs reconciling. */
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
    /* Rendered rows include the blanks the form always shows, so an
       empty grid used to read "7 of 7 lines". Count what is filled. */
    function filledRows(body) {
        return Array.prototype.filter.call(body.rows, function (tr) {
            return Array.prototype.some.call(
                tr.querySelectorAll('input, select'),
                function (f) { return f.value.trim() !== ''; }
            );
        }).length;
    }

    function showCap(body, cap, capEl, label) {
        var n = filledRows(body);
        if (n > cap) {
            capEl.textContent = n + ' ' + label + ' — only ' + cap
                + ' fit the printed form. Split the rest onto a continuation voucher.';
            capEl.className = 'cap-note warn';
        } else {
            capEl.textContent = n + ' of ' + cap + ' ' + label;
            capEl.className = 'cap-note';
        }
    }

    /* cloneNode copies row 1's aria-labels, so without this every added
       row announces itself as line 1 - and the server's errors say
       "Line 8", a number the user would never hear. */
    function renumber(body) {
        Array.prototype.forEach.call(body.rows, function (tr, idx) {
            tr.querySelectorAll('[aria-label]').forEach(function (el) {
                el.setAttribute(
                    'aria-label',
                    el.getAttribute('aria-label').replace(/\d+/, idx + 1)
                );
            });
        });
    }

    function cloneRow(body) {
        var row = body.rows[0].cloneNode(true);
        row.querySelectorAll('input').forEach(function (i) {
            i.value = '';
            i.removeAttribute('aria-invalid');
        });
        row.querySelectorAll('select').forEach(function (s) { s.selectedIndex = 0; });
        body.appendChild(row);
        renumber(body);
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
            renumber(body);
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
        /* End of the form: do nothing. Adding a line here would jump
           focus back up into a grid she is no longer looking at. */
        if (i === fields.length - 1) { return; }
        var next = fields[i + 1];
        next.focus();
        if (next.select) { next.select(); }
    }

    form.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Enter') { return; }
        /* keydown auto-repeats while held, and requestSubmit() is not
           blocked by a disabled submitter: two vouchers, two numbers,
           one printed. */
        if (ev.repeat || saveBtn.disabled) { ev.preventDefault(); return; }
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
    /* A live region announces mutations that happen WHILE it is live,
       so switching it off, writing, and switching it back announces
       nothing at all. Keep it live and debounce the write instead. */
    var announce;
    function recalcDebounced() {
        recalc(true);                                   /* totals only */
        window.clearTimeout(announce);
        announce = window.setTimeout(function () { recalc(); }, 500);
    }

    linesBody.addEventListener('input', recalcDebounced);
    checksBody.addEventListener('input', recalcDebounced);

    /* Normalise an amount when the field is left, so she can see it was
       understood rather than wondering why the total looks wrong. */
    /* Reformat only a value that matched in full. Rewriting a partial
       parse would turn '74OO' into a tidy '74.00' that looks checked. */
    form.addEventListener('blur', function (ev) {
        var t = ev.target;
        if (!t.classList || !t.classList.contains('num')) { return; }
        if (t.value.trim() === '') { t.removeAttribute('aria-invalid'); return; }
        var n = parseAmt(t.value);
        if (n === null) {
            t.setAttribute('aria-invalid', 'true');
            return;                       /* leave what she typed alone */
        }
        t.removeAttribute('aria-invalid');
        t.value = fmt(n);
        recalc();
    }, true);

    document.getElementById('addLine').addEventListener('click', addLineRow);
    document.getElementById('addCheck').addEventListener('click', addCheckRow);

    var dirty = false;

    form.addEventListener('submit', function (ev) {
        var bad = firstBadAmount();
        if (bad) {
            ev.preventDefault();
            noteEl.textContent = '"' + bad.value + '" is not a valid amount. '
                + 'Correct that field and save again.';
            noteEl.className = 'balance-note off';
            bad.focus();
            bad.select();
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
        dirty = false;          /* only here: a blocked submit stays dirty */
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
    form.addEventListener('input', function () { dirty = true; });
    window.addEventListener('beforeunload', function (ev) {
        if (!dirty) { return; }
        ev.preventDefault();
        ev.returnValue = '';
    });

    showCap(linesBody,  CAP.lines,  lineCapEl, 'lines');
    showCap(checksBody, CAP.checks, chkCapEl,  'checks');
    recalc();
})();
