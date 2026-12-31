/* Job Tracker - small, dependency-free UI behaviours. No inline scripts are used (strict CSP). */
(function () {
    'use strict';

    // Disable a form's submit button after the first submit to prevent double posts.
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-loading')) {
            return;
        }
        var button = form.querySelector('button[type="submit"]');
        if (button && !button.disabled) {
            // Defer so the browser still includes the button's value in the submission.
            window.setTimeout(function () {
                button.disabled = true;
                button.setAttribute('aria-busy', 'true');
            }, 0);
        }
    });

    // Confirm before a destructive action: <button data-confirm="Delete this job?">
    document.addEventListener('click', function (event) {
        var trigger = event.target.closest('[data-confirm]');
        if (trigger && !window.confirm(trigger.getAttribute('data-confirm'))) {
            event.preventDefault();
        }
    });

    // Trip form (v1.61.0): an entry ticked "Remove" is greyed out and struck through; it is taken off the trip when the form is saved.
    function markTripRemove(box) {
        var row = box.closest('[data-trip-row]');
        if (row) {
            row.classList.toggle('jt-row-removed', box.checked);
        }
    }
    document.addEventListener('change', function (event) {
        if (event.target.matches && event.target.matches('[data-trip-remove]')) {
            markTripRemove(event.target);
        }
    });
    document.querySelectorAll('[data-trip-remove]').forEach(markTripRemove);

    // Job form: choosing a trip fills in the trip's foreman (the server applies the same rule when saving).
    document.addEventListener('change', function (event) {
        var select = event.target.closest('[data-trip-select]');
        if (!select) {
            return;
        }
        var option = select.options[select.selectedIndex];
        var foremanId = option ? option.getAttribute('data-foreman') : '';
        var target = document.querySelector(select.getAttribute('data-foreman-target') || '');
        if (target && foremanId) {
            target.value = foremanId;
        }
    });

    // Trip entries: Addio = Grand - Job Beg, Total to BH = Job Beg - Depo + Addio (the client's sheet formulas), live while typing.
    document.addEventListener('input', function (event) {
        var input = event.target;
        var kind = input && input.getAttribute ? input.getAttribute('data-calc') : null;
        if (kind !== 'grand' && kind !== 'job_beg' && kind !== 'depo') {
            return;
        }
        var scope = input.closest('tr') || input.closest('form');
        if (!scope) {
            return;
        }
        var cents = function (name) {
            var el = scope.querySelector('[data-calc="' + name + '"]');
            return el && el.value !== '' ? Math.round(parseFloat(el.value) * 100) || 0 : 0;
        };
        var set = function (name, value) {
            var el = scope.querySelector('[data-calc="' + name + '"]');
            if (el) {
                el.value = (value / 100).toFixed(2);
            }
        };
        var empty = ['grand', 'job_beg', 'depo'].every(function (name) {
            var el = scope.querySelector('[data-calc="' + name + '"]');
            return !el || el.value.trim() === '';
        });
        if (empty) {
            return; // the same rule as the server (TripService::deriveSheet): nothing to work out from, a typed Addio / Total to BH is kept
        }
        var addio = cents('grand') - cents('job_beg');
        set('addio', addio);
        set('total_to_bh', cents('job_beg') - cents('depo') + addio);
    });

    // Job form: Total to BH = Grand total - Deposit; Balance due = Total to BH - Paid - Discount - Paid at delivery (the client's rules), live while typing.
    document.addEventListener('input', function (event) {
        var input = event.target;
        var kind = input && input.getAttribute ? input.getAttribute('data-money') : null;
        if (kind !== 'grand_total' && kind !== 'deposit' && kind !== 'paid' && kind !== 'discount' && kind !== 'paid_at_delivery') {
            return;
        }
        var form = input.closest('form');
        var cents = function (name) {
            var el = form.querySelector('[data-money="' + name + '"]');
            return el && el.value !== '' ? Math.round(parseFloat(el.value) * 100) || 0 : 0;
        };
        var set = function (name, value) {
            var el = form.querySelector('[data-money="' + name + '"]');
            if (el) {
                el.value = (value / 100).toFixed(2);
            }
        };
        var filled = function (name) {
            var el = form.querySelector('[data-money="' + name + '"]');
            return !!el && el.value.trim() !== '';
        };
        // the same rules as the server (JobService::deriveMoney): with no Grand total and no Deposit a typed Total to BH is kept,
        // and with no Total to BH a typed Balance is kept
        if (filled('grand_total') || filled('deposit')) {
            set('bh_total', cents('grand_total') - cents('deposit'));
        }
        if (filled('bh_total')) {
            set('balance', cents('bh_total') - cents('paid') - cents('discount') - cents('paid_at_delivery'));
        }
    });

    // Desktop: hide / show the left menu (remembered in this browser). A wide Jobs table then gets about 250 px more room.
    (function () {
        var root = document.documentElement;
        var button = document.getElementById('menu-toggle');
        if (!button) {
            return;
        }
        var paint = function (hidden) {
            root.classList.toggle('jt-menu-hidden', hidden);
            button.setAttribute('aria-pressed', hidden ? 'true' : 'false');
            button.setAttribute('aria-label', hidden ? 'Show the menu' : 'Hide the menu');
        };
        var saved = false;
        try { saved = window.localStorage.getItem('jt-menu-hidden') === '1'; } catch (e) { saved = false; }
        paint(saved);
        button.addEventListener('click', function () {
            var hidden = !root.classList.contains('jt-menu-hidden');
            paint(hidden);
            try { window.localStorage.setItem('jt-menu-hidden', hidden ? '1' : '0'); } catch (e) { /* not remembered */ }
        });
    })();

    // <a data-open-details="#id"> opens a <details> block and moves to it.
    document.addEventListener('click', function (event) {
        var trigger = event.target.closest('[data-open-details]');
        var block = trigger ? document.querySelector(trigger.getAttribute('data-open-details')) : null;
        if (block) {
            block.open = true;
        }
    });

    // Show / hide a password field: <button data-toggle-password="#password">
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-toggle-password]');
        if (!button) {
            return;
        }
        var input = document.querySelector(button.getAttribute('data-toggle-password'));
        if (!input) {
            return;
        }
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.textContent = show ? 'Hide' : 'Show';
        button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });

    // Copy text to the clipboard: <button data-copy="#elementId">
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-copy]');
        if (!button) {
            return;
        }
        var source = document.querySelector(button.getAttribute('data-copy'));
        if (!source || !navigator.clipboard) {
            return;
        }
        navigator.clipboard.writeText(source.textContent.trim()).then(function () {
            var original = button.innerHTML;
            button.textContent = 'Copied';
            window.setTimeout(function () { button.innerHTML = original; }, 1500);
        });
    });

    // Open a dialog on page load: <span data-auto-open-modal="statusModal-in_transit" hidden></span>
    document.addEventListener('DOMContentLoaded', function () {
        var marker = document.querySelector('[data-auto-open-modal]');
        if (!marker || !window.bootstrap) {
            return;
        }
        var modal = document.getElementById(marker.getAttribute('data-auto-open-modal'));
        if (modal) {
            window.bootstrap.Modal.getOrCreateInstance(modal).show();
        }
    });

    // Warn before leaving a form with unsaved edits: <form data-unsaved>
    (function () {
        var dirty = false;
        document.addEventListener('input', function (event) {
            if (event.target.closest && event.target.closest('form[data-unsaved]')) {
                dirty = true;
            }
        });
        document.addEventListener('submit', function () {
            dirty = false;
        });
        window.addEventListener('beforeunload', function (event) {
            if (dirty) {
                event.preventDefault();
                event.returnValue = '';
            }
        });
    })();

    // After a failed save, mark invalid fields for assistive technology and move focus to the first one.
    document.addEventListener('DOMContentLoaded', function () {
        var invalid = document.querySelectorAll('.is-invalid');
        invalid.forEach(function (field) {
            field.setAttribute('aria-invalid', 'true');
        });
        if (invalid.length > 0 && typeof invalid[0].focus === 'function') {
            invalid[0].focus({ preventScroll: false });
        }
    });

    // Picking a known driver fills the phone box when it is empty: <input data-driver-phones='{"Joe":"555"}' data-phone-target="driver_phone">
    function fillDriverPhone(input) {
        var target = document.getElementById(input.getAttribute('data-phone-target') || '');
        if (!target || target.value.trim() !== '') {
            return;
        }
        var phones;
        try {
            phones = JSON.parse(input.getAttribute('data-driver-phones') || '{}');
        } catch (e) {
            return;
        }
        var typed = input.value.trim().toLowerCase();
        Object.keys(phones).forEach(function (name) {
            if (name.toLowerCase() === typed) {
                target.value = phones[name];
            }
        });
    }
    document.addEventListener('change', function (event) {
        if (event.target && event.target.matches && event.target.matches('[data-driver-phones]')) {
            fillDriverPhone(event.target);
        }
    });


    // Typed invoice (Invoice / Carrier, and the old company invoices): add and remove lines, and show the figures as they are typed.
    // The server works everything out again when the form is saved; this is only a preview.
    // Whole units, like the server: amounts in cents, the rate in ten-thousandths, so the preview always equals what is saved.
    function units(text, places) {
        var t = String(text == null ? '' : text).replace(/,/g, '').trim();
        var m = /^(-?)(\d+)(?:\.(\d*))?$/.exec(t);
        if (!m) {
            var n = parseFloat(t);
            return isNaN(n) ? 0 : Math.round(n * Math.pow(10, places));
        }
        var frac = (m[3] || '');
        var extra = frac.length > places ? frac.charAt(places) : '';
        frac = (frac + '0000').slice(0, places);
        var v = parseInt(m[2], 10) * Math.pow(10, places) + (places > 0 ? parseInt(frac, 10) : 0) + (extra !== '' && extra >= '5' ? 1 : 0);
        return m[1] === '-' ? -v : v;
    }
    // CF (cents) x rate (ten-thousandths) = fee in cents, rounded half away from zero (InvoiceService::feeCents).
    function feeCents(cf, rate) {
        if (typeof BigInt === 'function') {
            var p = BigInt(cf) * BigInt(rate);
            var half = BigInt(5000);
            return Number((p >= BigInt(0) ? p + half : p - half) / BigInt(10000));
        }
        var q = cf * rate / 10000;
        return q >= 0 ? Math.floor(q + 0.5) : -Math.floor(-q + 0.5);
    }
    function money(c) {
        var sign = c < 0 ? '-' : '';
        c = Math.abs(c);
        return sign + Math.floor(c / 100) + '.' + String(c % 100).padStart(2, '0');
    }
    function recalcInvoice(form) {
        var subtotal = 0;
        var fee = 0;
        form.querySelectorAll('tr[data-line]').forEach(function (row) {
            var cf = units((row.querySelector('[data-calc="cf"]') || {}).value, 2);
            var rate = units((row.querySelector('[data-calc="rate"]') || {}).value, 4);
            var line = feeCents(cf, rate);
            var cell = row.querySelector('[data-fee]');
            if (cell) {
                cell.textContent = money(line);
            }
            fee += line;
            subtotal += units((row.querySelector('[data-calc="balance"]') || {}).value, 2);
        });
        var labor = units((form.querySelector('[data-calc="labor"]') || {}).value, 2);
        var pads = units((form.querySelector('[data-calc="pads"]') || {}).value, 2);
        var paid = units((form.querySelector('[data-calc="paid"]') || {}).value, 2);
        var set = function (key, value) {
            var el = form.querySelector('[data-sum="' + key + '"]');
            if (el) {
                el.textContent = money(value);
            }
        };
        set('subtotal', subtotal);
        set('fee', fee);
        set('total', subtotal - fee - labor - pads + paid);
    }
    document.addEventListener('input', function (event) {
        var form = event.target && event.target.closest ? event.target.closest('form[data-invoice-form]') : null;
        if (form) {
            recalcInvoice(form);
        }
    });
    document.addEventListener('click', function (event) {
        var add = event.target.closest('[data-add-line]');
        var remove = event.target.closest('[data-remove-line]');
        var form = (add || remove) ? (add || remove).closest('form[data-invoice-form]') : null;
        if (!form) {
            return;
        }
        var body = form.querySelector('[data-lines]');
        if (add) {
            var template = document.getElementById('inv-line-template');
            var index = parseInt(form.getAttribute('data-next-index') || '0', 10);
            if (!template || !body || body.querySelectorAll('tr[data-line]').length >= 60) {
                return;
            }
            body.insertAdjacentHTML('beforeend', template.innerHTML.replace(/__i__/g, String(index)));
            form.setAttribute('data-next-index', String(index + 1));
        } else if (remove) {
            var row = remove.closest('tr[data-line]');
            if (row && body.querySelectorAll('tr[data-line]').length > 1) {
                row.remove();
            } else if (row) {
                row.querySelectorAll('input[type="text"]').forEach(function (input) { input.value = ''; });
            }
        }
        recalcInvoice(form);
    });
    document.querySelectorAll('form[data-invoice-form]').forEach(recalcInvoice);

    // Invoice / Carrier (v1.44.0): typing a Job # fills the rest of the line from the job (the user can still change it).
    // Company, customer, phone, from, to and balance are filled; the Rate only when it is empty. The CF is never filled: the user types it
    // (v1.54.0, client: "this CF, I want to insert it [myself], no need to be copied").
    function lineField(row, name) {
        return row.querySelector('input[name$="[' + name + ']"]');
    }
    function setNote(row, text, warn) {
        var note = row.querySelector('[data-job-note]');
        if (note) {
            note.textContent = text;
            note.className = 'form-text small mb-0' + (warn ? ' text-danger' : '');
        }
    }
    function lookupJob(input) {
        var form = input.closest('form[data-invoice-form]');
        var row = input.closest('tr[data-line]');
        var url = form ? form.getAttribute('data-job-lookup') : null;
        if (!form || !row || !url) {
            return;
        }
        var number = input.value.trim();
        setNote(row, '', false);
        if (number === '') {
            return;
        }
        var dup = false;
        form.querySelectorAll('input[data-job-number]').forEach(function (other) {
            if (other !== input && other.value.trim().toLowerCase() === number.toLowerCase()) {
                dup = true;
            }
        });
        if (dup) {
            setNote(row, 'This job is already on another line of this invoice.', true);
            return;
        }
        var query = '?number=' + encodeURIComponent(number);
        var invoiceId = form.getAttribute('data-invoice-id');
        if (invoiceId) {
            query += '&invoice=' + encodeURIComponent(invoiceId);
        }
        fetch(url + query, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) {
                if (!r.ok) {
                    throw new Error('HTTP ' + r.status);
                }
                return r.json();
            })
            .then(function (data) {
                if (!data || input.value.trim() !== number) {
                    return;
                }
                if (!data.found) {
                    setNote(row, 'No job with this number: type the line yourself.', true);
                    return;
                }
                var fill = { party: data.company, customer: data.customer, phone: data.phone, from: data.from, to: data.to, balance: data.balance };
                Object.keys(fill).forEach(function (key) {
                    var el = lineField(row, key);
                    if (el && fill[key] !== null && fill[key] !== undefined && String(fill[key]) !== '') {
                        el.value = String(fill[key]);
                    }
                });
                ['rate'].forEach(function (key) {
                    var el = lineField(row, key);
                    if (el && el.value.trim() === '' && data[key] !== null && data[key] !== undefined) {
                        el.value = String(data[key]);
                    }
                });
                var jobId = lineField(row, 'job_id');
                if (jobId) {
                    jobId.value = String(data.job_id || '');
                }
                [['carrier', '#f-carrier'], ['driver', '#f-driver']].forEach(function (pair) {
                    var el = form.querySelector(pair[1]);
                    if (el && el.value.trim() === '' && data[pair[0]]) {
                        el.value = String(data[pair[0]]);
                    }
                });
                var notes = [];
                if (data.deleted) {
                    notes.push('This job is deleted.');
                }
                var headerCarrier = form.querySelector('#f-carrier');
                if (data.carrier && headerCarrier && headerCarrier.value.trim() !== '' && headerCarrier.value.trim().toLowerCase() !== String(data.carrier).toLowerCase()) {
                    notes.push('This job belongs to carrier ' + data.carrier + ': it can be billed only to its own carrier.');
                }
                if (data.invoices && data.invoices.length) {
                    notes.push('Already on ' + data.invoices.join(', ') + ': a job can be on only one invoice, so this cannot be saved.');
                }
                setNote(row, notes.length ? notes.join(' ') : 'Filled from the job.', notes.length > 0);
                recalcInvoice(form);
            })
            .catch(function (err) {
                // v1.59.0: say so instead of staying silent; the server fills the empty boxes from the job when the invoice is saved
                if (input.value.trim() === number) {
                    setNote(row, 'Could not fill the line just now (' + (err && err.message ? err.message : 'no answer') + '). It is filled from the job when you save (type the CF).', true);
                }
            });
    }
    document.addEventListener('change', function (event) {
        if (event.target && event.target.matches && event.target.matches('input[data-job-number]')) {
            lookupJob(event.target);
        }
    });

    // New Job: picking a customer you served before fills the last name and the phone.
    document.addEventListener('change', function (event) {
        var input = event.target;
        if (!input || !input.matches || !input.matches('[data-customer-map]')) {
            return;
        }
        var map;
        try {
            map = JSON.parse(input.getAttribute('data-customer-map') || '{}');
        } catch (e) {
            return;
        }
        var typed = input.value.trim().toLowerCase();
        Object.keys(map).forEach(function (full) {
            if (full.toLowerCase() !== typed) {
                return;
            }
            var c = map[full];
            var last = document.getElementById('customer_last_name');
            var phone = document.getElementById('customer_phone');
            input.value = c.first;
            if (last) {
                last.value = c.last;
            }
            if (phone && phone.value.trim() === '' && c.phone) {
                phone.value = c.phone;
            }
            // v1.86.0: the second phone and the email too, only into empty boxes
            [['customer_phone_2', c.phone2], ['customer_email', c.email]].forEach(function (pair) {
                var box = document.getElementById(pair[0]);
                if (box && box.value.trim() === '' && pair[1]) {
                    box.value = pair[1];
                }
            });
        });
    });

    // "PDF" on the invoice list opens the invoice with ?print=1: the print window opens at once (choose Save as PDF).
    if (document.querySelector('[data-autoprint]')) {
        window.addEventListener('load', function () { window.setTimeout(function () { window.print(); }, 300); });
    }

    // Print button: <button type="button" data-print>
    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-print]')) {
            window.print();
        }
    });

    // Re-enable submit buttons when the page is restored from the back/forward cache.
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            document.querySelectorAll('form[data-loading] button[type="submit"]').forEach(function (button) {
                button.disabled = false;
                button.removeAttribute('aria-busy');
            });
        }
    });
})();
