/* Voucher entry helpers: running totals for lines and checks, a
   settlement check between the two, add-row, and double-submit guard. */
(function () {
    'use strict';

    var linesBody  = document.querySelector('#linesTable tbody');
    var checksBody = document.querySelector('#checksTable tbody');
    var lineTotEl  = document.getElementById('lineTotal');
    var chkTotEl   = document.getElementById('checkTotal');
    var noteEl     = document.getElementById('balanceNote');
    var form       = document.getElementById('voucherForm');
    var saveBtn    = document.getElementById('saveBtn');

    function fmt(n) {
        return n.toLocaleString('en-PH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function sum(root, cls) {
        var t = 0;
        root.querySelectorAll('.' + cls).forEach(function (i) {
            var v = parseFloat(i.value);
            if (!isNaN(v)) { t += v; }
        });
        return t;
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

        var diff = Math.abs(ct - lt);
        if (diff < 0.005) {
            noteEl.textContent = 'Checks settle the voucher in full.';
            noteEl.className = 'balance-note on';
        } else {
            noteEl.textContent = 'Checks total ' + fmt(ct) + ' against a voucher total of '
                + fmt(lt) + ' — a difference of ' + fmt(diff)
                + '. This must match before the voucher can be saved.';
            noteEl.className = 'balance-note off';
        }
    }

    function cloneRow(body) {
        var row = body.rows[0].cloneNode(true);
        row.querySelectorAll('input').forEach(function (i) { i.value = ''; });
        row.querySelectorAll('select').forEach(function (s) { s.selectedIndex = 0; });
        body.appendChild(row);
    }

    linesBody.addEventListener('input', recalc);
    checksBody.addEventListener('input', recalc);

    document.getElementById('addLine').addEventListener('click', function () {
        cloneRow(linesBody);
    });
    document.getElementById('addCheck').addEventListener('click', function () {
        cloneRow(checksBody);
    });

    /* The BEGIN IMMEDIATE lock already prevents duplicate numbers; this
       just stops the clerk seeing a confusing wait on a double-click. */
    form.addEventListener('submit', function () {
        saveBtn.disabled = true;
        saveBtn.textContent = 'Saving...';
        window.setTimeout(function () {
            saveBtn.disabled = false;
            saveBtn.textContent = 'Save & print';
        }, 8000);
    });

    recalc();
})();
