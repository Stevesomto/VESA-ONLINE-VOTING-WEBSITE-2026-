/* VESA E-Voting 2026 — interactions */
(function () {
    'use strict';

    window.VESA_READY = true;

    var $ = function (sel, ctx) { return (ctx || document).querySelector(sel); };
    var $$ = function (sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); };
    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var serverOffset = (parseInt(document.body.dataset.serverTime, 10) || Date.now()) - Date.now();
    var serverNow = function () { return Date.now() + serverOffset; };

    /* ---------- Page entrance ---------- */
    function intro() {
        $$('[data-intro]').forEach(function (el, i) { el.style.setProperty('--i', i); });
        var done = function () { document.body.classList.add('is-ready'); };
        if (document.readyState === 'complete') {
            requestAnimationFrame(done);
        } else {
            window.addEventListener('load', done);
            setTimeout(done, 1200);
        }
    }

    /* ---------- Scroll reveal ---------- */
    function reveal() {
        $$('[data-reveal-stagger]').forEach(function (group) {
            $$('[data-reveal]', group).forEach(function (el, i) { el.style.setProperty('--delay', (i * 90) + 'ms'); });
        });
        var items = $$('[data-reveal]');
        if (!('IntersectionObserver' in window) || reduceMotion) {
            items.forEach(function (el) { el.classList.add('is-visible'); });
            return;
        }
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    io.unobserve(entry.target);
                }
            });
        }, { threshold: 0 });
        items.forEach(function (el) { io.observe(el); });
    }

    /* ---------- Scroll progress + sticky header shadow ---------- */
    function scrollEffects() {
        var bar = $('.scroll-progress span');
        var topbar = $('.topbar');
        var ticking = false;
        function update() {
            var h = document.documentElement.scrollHeight - window.innerHeight;
            if (bar) { bar.style.width = (h > 0 ? (window.scrollY / h) * 100 : 0) + '%'; }
            if (topbar) { topbar.classList.toggle('is-scrolled', window.scrollY > 8); }
            ticking = false;
        }
        window.addEventListener('scroll', function () {
            if (!ticking) { ticking = true; requestAnimationFrame(update); }
        }, { passive: true });
        update();
    }

    /* ---------- Navigation ---------- */
    function navigation() {
        var toggle = $('[data-nav-toggle]');
        var nav = $('[data-nav]');
        if (toggle && nav) {
            toggle.addEventListener('click', function () {
                var open = nav.classList.toggle('is-open');
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
            document.addEventListener('click', function (e) {
                if (!nav.contains(e.target) && !toggle.contains(e.target)) { nav.classList.remove('is-open'); }
            });
        }
        var sideToggle = $('[data-sidebar-toggle]');
        var sidebar = $('[data-sidebar]');
        if (sideToggle && sidebar) {
            sideToggle.addEventListener('click', function (e) { e.stopPropagation(); sidebar.classList.toggle('is-open'); });
            document.addEventListener('click', function (e) {
                if (!sidebar.contains(e.target)) { sidebar.classList.remove('is-open'); }
            });
        }
    }

    /* ---------- Toasts ---------- */
    function toasts() {
        $$('[data-toast]').forEach(function (toast, i) {
            var close = function () {
                toast.classList.add('is-leaving');
                setTimeout(function () { toast.remove(); }, 400);
            };
            $('[data-toast-close]', toast).addEventListener('click', close);
            setTimeout(close, 7000 + i * 600);
        });
    }

    /* ---------- Confirmation modal ---------- */
    var modal = $('[data-modal]');
    function confirmDialog(message, okLabel, danger) {
        return new Promise(function (resolve) {
            if (!modal) { resolve(window.confirm(message)); return; }
            var ok = $('[data-modal-ok]', modal);
            var cancel = $('[data-modal-cancel]', modal);
            var parts = message.split('|');
            $('[data-modal-title]', modal).textContent = parts.length > 1 ? parts[0] : 'Please confirm';
            $('[data-modal-text]', modal).textContent = parts.length > 1 ? parts.slice(1).join('|') : message;
            ok.textContent = okLabel || 'Yes, continue';
            ok.className = 'btn ' + (danger ? 'btn-danger' : 'btn-primary');
            modal.hidden = false;
            ok.focus();
            function finish(result) {
                modal.hidden = true;
                ok.removeEventListener('click', onOk);
                cancel.removeEventListener('click', onCancel);
                modal.removeEventListener('click', onBackdrop);
                document.removeEventListener('keydown', onKey);
                resolve(result);
            }
            function onOk() { finish(true); }
            function onCancel() { finish(false); }
            function onBackdrop(e) { if (e.target === modal) { finish(false); } }
            function onKey(e) { if (e.key === 'Escape') { finish(false); } }
            ok.addEventListener('click', onOk);
            cancel.addEventListener('click', onCancel);
            modal.addEventListener('click', onBackdrop);
            document.addEventListener('keydown', onKey);
        });
    }
    window.VESA_CONFIRM = confirmDialog;

    /* ---------- Forms: confirm + loading state + no double submit ---------- */
    function forms() {
        document.addEventListener('submit', function (e) {
            var form = e.target;
            var submitter = e.submitter || $('[type="submit"]', form);
            var message = (submitter && submitter.dataset.confirm) || form.dataset.confirm;

            if (form.dataset.submitting === '1') { e.preventDefault(); return; }

            if (message && form.dataset.confirmed !== '1') {
                e.preventDefault();
                var danger = (submitter && 'danger' in submitter.dataset) || 'danger' in form.dataset;
                confirmDialog(message, (submitter && submitter.dataset.confirmOk) || form.dataset.confirmOk, danger).then(function (yes) {
                    if (!yes) { return; }
                    form.dataset.confirmed = '1';
                    if (form.requestSubmit) { form.requestSubmit(submitter && submitter.form === form ? submitter : undefined); }
                    else { form.submit(); }
                });
                return;
            }
            form.dataset.confirmed = '';

            if ('loading' in form.dataset || (submitter && 'loading' in submitter.dataset)) {
                form.dataset.submitting = '1';
                if (submitter) {
                    submitter.classList.add('is-loading');
                    setTimeout(function () { submitter.disabled = true; }, 0);
                }
                setTimeout(function () {
                    form.dataset.submitting = '';
                    if (submitter) { submitter.classList.remove('is-loading'); submitter.disabled = false; }
                }, 15000);
            }
        });

        $$('a[data-confirm]').forEach(function (link) {
            link.addEventListener('click', function (e) {
                e.preventDefault();
                confirmDialog(link.dataset.confirm, link.dataset.confirmOk, 'danger' in link.dataset).then(function (yes) {
                    if (yes) { window.location.href = link.href; }
                });
            });
        });
    }

    /* ---------- Password visibility + strength ---------- */
    function passwords() {
        $$('[data-toggle-password]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var input = document.getElementById(btn.dataset.togglePassword);
                if (!input) { return; }
                var show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                btn.classList.toggle('is-shown', show);
                btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                input.focus();
            });
        });
        $$('[data-strength]').forEach(function (input) {
            var meter = $('[data-strength-for="' + input.id + '"]');
            if (!meter) { return; }
            var bar = $('span', meter);
            var text = $('small', meter);
            input.addEventListener('input', function () {
                var v = input.value;
                var score = 0;
                if (v.length >= 8) { score++; }
                if (v.length >= 12) { score++; }
                if (/[a-z]/i.test(v) && /\d/.test(v)) { score++; }
                if (/[A-Z]/.test(v) && /[a-z]/.test(v)) { score++; }
                if (/[^A-Za-z0-9]/.test(v)) { score++; }
                var levels = [
                    ['8%', '#dc2626', 'Too short'],
                    ['25%', '#dc2626', 'Weak'],
                    ['50%', '#f59e0b', 'Fair'],
                    ['72%', '#10b981', 'Good'],
                    ['88%', '#059669', 'Strong'],
                    ['100%', '#047857', 'Excellent']
                ];
                var l = v.length ? levels[score] : ['0%', '#dc2626', 'Use 8+ characters with letters and numbers'];
                bar.style.setProperty('--w', l[0]);
                bar.style.setProperty('--c', l[1]);
                text.textContent = l[2];
            });
        });
        $$('[data-match]').forEach(function (input) {
            var other = document.getElementById(input.dataset.match);
            var check = function () { input.setCustomValidity(input.value && other && input.value !== other.value ? 'Passwords do not match.' : ''); };
            input.addEventListener('input', check);
            if (other) { other.addEventListener('input', check); }
        });
    }

    /* ---------- Six-box OTP input ---------- */
    function otp() {
        $$('[data-otp]').forEach(function (wrap) {
            var boxes = $$('input[type="text"]', wrap);
            var hidden = $('input[type="hidden"]', wrap);
            var form = wrap.closest('form');
            var sync = function () {
                hidden.value = boxes.map(function (b) { return b.value; }).join('');
                boxes.forEach(function (b) { b.classList.toggle('is-filled', b.value !== ''); });
                if (hidden.value.length === boxes.length && form && form.dataset.autosent !== '1') {
                    form.dataset.autosent = '1';
                    setTimeout(function () { form.requestSubmit ? form.requestSubmit() : form.submit(); }, 250);
                }
            };
            var fill = function (start, digits) {
                for (var i = 0; i < digits.length && start + i < boxes.length; i++) { boxes[start + i].value = digits[i]; }
                var next = Math.min(start + digits.length, boxes.length - 1);
                boxes[next].focus();
                sync();
            };
            boxes.forEach(function (box, i) {
                box.addEventListener('input', function () {
                    var digits = box.value.replace(/\D/g, '');
                    box.value = '';
                    if (digits) { fill(i, digits); } else { sync(); }
                });
                box.addEventListener('keydown', function (e) {
                    if (e.key === 'Backspace' && !box.value && i > 0) { boxes[i - 1].value = ''; boxes[i - 1].focus(); form.dataset.autosent = ''; sync(); e.preventDefault(); }
                    if (e.key === 'ArrowLeft' && i > 0) { boxes[i - 1].focus(); }
                    if (e.key === 'ArrowRight' && i < boxes.length - 1) { boxes[i + 1].focus(); }
                });
                box.addEventListener('paste', function (e) {
                    var text = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '');
                    if (text) { e.preventDefault(); fill(0, text.slice(0, boxes.length)); }
                });
                box.addEventListener('focus', function () { box.select(); });
            });
            if (wrap.dataset.error) { wrap.classList.add('is-error'); }
            boxes[0].focus();
        });
    }

    /* ---------- Resend cooldown ---------- */
    function cooldowns() {
        $$('[data-cooldown]').forEach(function (btn) {
            var left = parseInt(btn.dataset.cooldown, 10) || 0;
            var label = btn.textContent;
            if (left <= 0) { return; }
            btn.disabled = true;
            var t = setInterval(function () {
                left--;
                btn.textContent = left > 0 ? label + ' (' + left + 's)' : label;
                if (left <= 0) { btn.disabled = false; clearInterval(t); }
            }, 1000);
            btn.textContent = label + ' (' + left + 's)';
        });
    }

    /* ---------- Countdowns ---------- */
    function countdowns() {
        $$('[data-countdown]').forEach(function (el) {
            var target = new Date(el.dataset.countdown).getTime();
            if (isNaN(target)) { return; }
            var startedBefore = target > serverNow();
            var units = { d: $('[data-unit="d"]', el), h: $('[data-unit="h"]', el), m: $('[data-unit="m"]', el), s: $('[data-unit="s"]', el) };
            var pad = function (n) { return n < 10 ? '0' + n : String(n); };
            var timer;
            var render = function () {
                var diff = Math.max(0, target - serverNow());
                var values = {
                    d: Math.floor(diff / 86400000),
                    h: Math.floor(diff % 86400000 / 3600000),
                    m: Math.floor(diff % 3600000 / 60000),
                    s: Math.floor(diff % 60000 / 1000)
                };
                Object.keys(units).forEach(function (k) {
                    if (!units[k]) { return; }
                    var text = pad(values[k]);
                    if (units[k].textContent !== text) {
                        units[k].textContent = text;
                        units[k].classList.remove('tick');
                        void units[k].offsetWidth;
                        units[k].classList.add('tick');
                    }
                });
                if (diff <= 0) {
                    clearInterval(timer);
                    if (el.dataset.done === 'reload' && startedBefore) { setTimeout(function () { window.location.reload(); }, 1500); }
                }
            };
            render();
            timer = setInterval(render, 1000);
        });
    }

    /* ---------- Count-up numbers and result bars ---------- */
    function counters() {
        var animateNumber = function (el) {
            var end = parseFloat(el.dataset.count) || 0;
            var decimals = (el.dataset.count.split('.')[1] || '').length;
            var suffix = el.dataset.suffix || '';
            if (reduceMotion) { el.textContent = end.toFixed(decimals) + suffix; return; }
            var start = performance.now();
            var dur = 1200;
            var step = function (now) {
                var p = Math.min(1, (now - start) / dur);
                var eased = 1 - Math.pow(1 - p, 3);
                el.textContent = (end * eased).toFixed(decimals).replace(/\B(?=(\d{3})+(?!\d))/g, ',') + suffix;
                if (p < 1) { requestAnimationFrame(step); }
            };
            requestAnimationFrame(step);
        };
        var fillBar = function (el) { el.style.width = Math.min(100, parseFloat(el.dataset.value) || 0) + '%'; };
        var items = $$('[data-count], [data-value]');
        if (!('IntersectionObserver' in window)) {
            items.forEach(function (el) { if (el.dataset.count !== undefined) { animateNumber(el); } else { fillBar(el); } });
            return;
        }
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) { return; }
                var el = entry.target;
                if (el.dataset.count !== undefined) { animateNumber(el); } else { setTimeout(function () { fillBar(el); }, 150); }
                io.unobserve(el);
            });
        }, { threshold: 0.3 });
        items.forEach(function (el) { io.observe(el); });
    }

    /* ---------- Candidate photos that fail to load fall back to initials ---------- */
    function photos() {
        $$('.candidate-photo img').forEach(function (img) {
            var broken = function () { img.classList.add('is-broken'); };
            if (img.complete && img.naturalWidth === 0) { broken(); }
            img.addEventListener('error', broken);
        });
        $$('input[type="file"][data-preview]').forEach(function (input) {
            var target = document.querySelector(input.dataset.preview);
            input.addEventListener('change', function () {
                var file = input.files && input.files[0];
                if (!file || !target) { return; }
                target.src = URL.createObjectURL(file);
                target.classList.add('is-set');
            });
        });
    }

    /* ---------- Table search ---------- */
    function tableFilter() {
        $$('[data-filter-table]').forEach(function (input) {
            var table = document.querySelector(input.dataset.filterTable);
            if (!table) { return; }
            input.addEventListener('input', function () {
                var q = input.value.trim().toLowerCase();
                $$('tbody tr', table).forEach(function (row) {
                    row.hidden = q !== '' && row.textContent.toLowerCase().indexOf(q) === -1;
                });
            });
        });
    }

    /* ---------- Ballot ---------- */
    // One position per step with Back / Next. Without JavaScript every step is shown in one form.
    function ballot() {
        var form = $('[data-ballot]');
        if (!form) { return; }
        var steps = $$('[data-position]', form);
        var bar = $('[data-ballot-progress]');
        var countEl = $('[data-ballot-count]');
        var stepNum = $('[data-step-num]');
        var prev = $('[data-prev]', form);
        var next = $('[data-next]', form);
        var nextLabel = $('[data-next-label]', form);
        var review = $('[data-review]', form);
        var shell = form.closest('.ballot-shell') || form;
        var current = 0;
        var last = {};

        form.classList.add('is-wizard');

        var chosen = function (step) { return !!$('input:checked', step); };

        var update = function () {
            var done = steps.filter(chosen).length;
            steps.forEach(function (step) { step.classList.toggle('is-done', chosen(step)); });
            if (bar) { bar.style.width = (steps.length ? done / steps.length * 100 : 0) + '%'; }
            if (countEl) { countEl.textContent = done; }
            var ready = chosen(steps[current]);
            next.classList.toggle('is-disabled', !ready);
            review.classList.toggle('is-disabled', !ready);
            return done;
        };

        var show = function (index, scroll) {
            current = Math.max(0, Math.min(steps.length - 1, index));
            steps.forEach(function (step, i) {
                step.classList.toggle('is-current', i === current);
                if (i === current && !reduceMotion) {
                    step.classList.remove('is-entering');
                    void step.offsetWidth;
                    step.classList.add('is-entering');
                }
            });
            if (stepNum) { stepNum.textContent = current + 1; }
            var isLast = current === steps.length - 1;
            prev.classList.toggle('is-invisible', current === 0);
            next.hidden = isLast;
            review.hidden = !isLast;
            if (!isLast) { nextLabel.textContent = 'Next: ' + steps[current + 1].dataset.short; }
            update();
            if (scroll && shell.getBoundingClientRect().top < 0) {
                shell.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
            }
        };

        var nudge = function (step) {
            step.classList.remove('is-missing');
            void step.offsetWidth;
            step.classList.add('is-missing');
            setTimeout(function () { step.classList.remove('is-missing'); }, 1600);
        };

        steps.forEach(function (step) {
            var key = step.dataset.position;
            last[key] = $('input:checked', step) || null;
            $$('input[type="radio"]', step).forEach(function (input) {
                input.addEventListener('click', function () {
                    if (last[key] === input) {
                        input.checked = false;
                        last[key] = null;
                    } else {
                        last[key] = input;
                    }
                    update();
                });
            });
        });

        next.addEventListener('click', function () {
            if (!chosen(steps[current])) { nudge(steps[current]); return; }
            show(current + 1, true);
        });
        prev.addEventListener('click', function () { show(current - 1, true); });

        // Every position is mandatory (the server enforces this too).
        form.addEventListener('submit', function (e) {
            var missing = steps.filter(function (s) { return !chosen(s); });
            if (!missing.length) { return; }
            e.preventDefault();
            e.stopImmediatePropagation();
            show(steps.indexOf(missing[0]), true);
            nudge(missing[0]);
        }, true);

        show(0, false);
    }

    /* ---------- Live results: poll the feed and animate changes ---------- */
    function liveResults() {
        var root = $('[data-live-results]');
        if (!root || !root.dataset.liveResults) { return; }
        var url = root.dataset.liveResults;
        var interval = Math.max(60000, parseInt(root.dataset.interval, 10) || 60000);
        var label = root.dataset.winnerLabel || 'Leading';
        var award = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="6"/><path d="M15.48 12.89 17 22l-5-3-5 3 1.52-9.11"/></svg>';
        var badge = function (status) {
            var span = document.createElement('span');
            if (status === 'winner') { span.className = 'badge badge--winner'; span.innerHTML = award; span.appendChild(document.createTextNode(label)); }
            else if (status === 'tie') { span.className = 'badge badge--tie'; span.textContent = 'Tie'; }
            else { return null; }
            return span;
        };

        var apply = function (data) {
            if (!data.visible || data.state === 'ended' || String(data.below ? 1 : 0) !== root.dataset.below) { window.location.reload(); return; }
            if (data.taken === root.dataset.taken) { return; }
            root.dataset.taken = data.taken;
            ['registered', 'voted', 'percent'].forEach(function (k) {
                var el = $('[data-stat="' + k + '"]', root);
                if (el) { el.textContent = data.turnout[k]; }
            });
            var timeStat = $('[data-stat="time"]', root);
            if (timeStat) { timeStat.textContent = data.time; }
            data.positions.forEach(function (p) {
                var sec = root.querySelector('[data-result-position="' + p.id + '"]');
                if (!sec) { return; }
                var total = $('[data-total]', sec);
                if (total) { total.textContent = String(p.total).replace(/\B(?=(\d{3})+(?!\d))/g, ','); }
                var rows = $('.result-rows', sec);
                var before = {};
                $$('.result-row', rows).forEach(function (r) { before[r.dataset.candidate] = r.getBoundingClientRect().top; });
                p.candidates.forEach(function (c) {
                    var row = $('[data-candidate="' + c.id + '"]', rows);
                    if (!row) { return; }
                    var yes = $$('[data-label="yes"]', row);
                    var changed = yes.length && yes[0].textContent !== c.label;
                    yes.forEach(function (el) { el.textContent = c.label; });
                    $$('[data-label="no"]', row).forEach(function (el) { el.textContent = c.no_label; });
                    var yesBar = $('.bar-fill[data-kind="yes"]', row);
                    var noBar = $('.bar-fill[data-kind="no"]', row);
                    if (yesBar) { yesBar.style.width = c.percent + '%'; }
                    if (noBar) { noBar.style.width = c.no_percent + '%'; }
                    row.classList.toggle('result-row--winner', c.status === 'winner');
                    var slot = $('[data-badge]', row);
                    slot.textContent = '';
                    var b = badge(c.status);
                    if (b) { slot.appendChild(b); }
                    if (changed) {
                        row.classList.remove('is-bumped');
                        void row.offsetWidth;
                        row.classList.add('is-bumped');
                    }
                    rows.appendChild(row);
                });
                if (reduceMotion) { return; }
                $$('.result-row', rows).forEach(function (r) {
                    var dy = (before[r.dataset.candidate] || 0) - r.getBoundingClientRect().top;
                    if (!dy) { return; }
                    r.style.transition = 'none';
                    r.style.transform = 'translateY(' + dy + 'px)';
                    requestAnimationFrame(function () {
                        r.style.transition = 'transform .7s cubic-bezier(.22,1,.36,1)';
                        r.style.transform = '';
                    });
                });
            });
        };

        var poll = function () {
            if (document.hidden || !window.fetch) { return; }
            fetch(url, { cache: 'no-store', credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(apply)
                .catch(function () {});
        };
        setInterval(poll, interval);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) { poll(); } });
    }

    /* ---------- Confetti on success ---------- */
    function confetti() {
        var host = $('[data-confetti]');
        if (!host || reduceMotion) { return; }
        var colors = ['#10b981', '#34d399', '#fbbf24', '#f59e0b', '#047857', '#a7f3d0'];
        for (var i = 0; i < 90; i++) {
            var piece = document.createElement('i');
            piece.style.left = Math.random() * 100 + 'vw';
            piece.style.background = colors[i % colors.length];
            piece.style.setProperty('--dx', (Math.random() * 200 - 100) + 'px');
            piece.style.setProperty('--rot', (Math.random() * 900 - 450) + 'deg');
            piece.style.animationDelay = (Math.random() * 0.9) + 's';
            piece.style.animationDuration = (2.4 + Math.random() * 1.8) + 's';
            host.appendChild(piece);
        }
        setTimeout(function () { host.remove(); }, 5500);
    }

    /* ---------- Auto logout countdown (success page) ---------- */
    function autoRedirect() {
        var el = $('[data-redirect]');
        if (!el) { return; }
        var left = parseInt(el.dataset.seconds, 10) || 30;
        var out = $('[data-redirect-count]', el);
        var t = setInterval(function () {
            left--;
            if (out) { out.textContent = left; }
            if (left <= 0) { clearInterval(t); window.location.href = el.dataset.redirect; }
        }, 1000);
    }

    document.addEventListener('DOMContentLoaded', function () {
        intro();
        reveal();
        scrollEffects();
        navigation();
        toasts();
        forms();
        passwords();
        otp();
        cooldowns();
        countdowns();
        counters();
        photos();
        tableFilter();
        ballot();
        liveResults();
        confetti();
        autoRedirect();
    });
})();
