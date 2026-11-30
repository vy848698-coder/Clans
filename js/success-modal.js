/*
 * "Form submitted" pop-up.
 *
 * Usage:
 *   window.showSuccessModal({
 *     title:      'Enquiry received!',
 *     name:       'Vivek',                       // optional: "Thank you, Vivek."
 *     message:    'Your request has reached our solar team.',
 *     phone:      '9956156068',                  // optional detail row
 *     callWithin: '2 business hours',            // optional detail row
 *     email:      'a@b.com',                     // optional detail row
 *     rows:       [['Applied for', 'Sales']],    // optional extra rows, shown first
 *     steps:      ['Expert call', 'Free site survey', 'Custom quote'], // optional
 *     helpText:   'Need help sooner?'            // optional; false hides the helpline line
 *   })
 *
 * Colours come from the page theme (--green, --btn-neon-text, --font-display), so it
 * matches whichever theme the page uses. The card never scrolls: on short screens it
 * tightens spacing and drops the optional "next steps" strip instead.
 * Closed by the button (also Esc / clicking outside).
 */
(function () {
  var overlay, okBtn, lastFocus, closeTimer;
  var HELPLINE = '+91 80930 01383';

  var CSS = [
    '.sm-overlay{position:fixed;inset:0;z-index:10050;display:none;align-items:center;justify-content:center;',
    'padding:16px;background:rgba(6,18,14,.55);-webkit-backdrop-filter:blur(4px);backdrop-filter:blur(4px);',
    'opacity:0;transition:opacity .25s ease}',
    '.sm-overlay.sm-open{opacity:1}',

    '.sm-card{--sm-accent:var(--green,#059669);--sm-ink:#0b1f19;--sm-muted:#64748b;--sm-line:#e7ece9;',
    'width:100%;max-width:400px;overflow:hidden;background:#fff;color:var(--sm-ink);border-radius:20px;',
    'text-align:center;font-family:inherit;box-shadow:0 28px 70px -24px rgba(4,30,22,.5);',
    'transform:translateY(16px) scale(.97);transition:transform .3s cubic-bezier(.2,.8,.25,1)}',
    '.sm-open .sm-card{transform:none}',

    /* Header: plain brand colour */
    '.sm-head{height:72px;background:var(--sm-accent)}',
    '.sm-badge{width:72px;height:72px;margin:-36px auto 0;border-radius:50%;background:#fff;',
    'display:flex;align-items:center;justify-content:center;box-shadow:0 6px 18px -6px rgba(4,30,22,.3)}',
    '.sm-badge span{width:54px;height:54px;border-radius:50%;background:var(--sm-accent);',
    'display:flex;align-items:center;justify-content:center}',
    '.sm-badge svg{width:28px;height:28px}',
    '.sm-badge path{stroke:#fff;stroke-width:3;fill:none;stroke-linecap:round;stroke-linejoin:round;',
    'stroke-dasharray:30;stroke-dashoffset:30}',
    '.sm-open .sm-badge path{animation:sm-draw .45s .2s ease forwards}',
    '@keyframes sm-draw{to{stroke-dashoffset:0}}',

    '.sm-body{padding:14px 28px 24px}',
    '.sm-title{margin:0 0 6px;font-family:var(--font-display,inherit);font-size:1.35rem;font-weight:700;',
    'letter-spacing:-.01em;color:var(--sm-ink)}',
    '.sm-msg{margin:0;font-size:.93rem;line-height:1.5;color:var(--sm-muted)}',

    /* Details: label left, value right, hairline dividers */
    '.sm-details{margin:18px 0 0;padding:0;border-top:1px solid var(--sm-line);text-align:left}',
    '.sm-row{display:flex;align-items:baseline;justify-content:space-between;gap:16px;padding:11px 2px;',
    'border-bottom:1px solid var(--sm-line);font-size:.88rem}',
    '.sm-row span{color:var(--sm-muted);white-space:nowrap}',
    '.sm-row strong{font-weight:600;color:var(--sm-ink);min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}',

    /* Next steps */
    '.sm-steps{display:flex;margin:18px 0 0;padding:0;list-style:none;position:relative}',
    '.sm-steps::before{content:"";position:absolute;top:11px;left:16.6%;right:16.6%;height:1px;background:var(--sm-line)}',
    '.sm-steps li{flex:1;position:relative;display:flex;flex-direction:column;align-items:center;gap:6px;',
    'font-size:.76rem;line-height:1.3;color:var(--sm-muted)}',
    '.sm-steps b{width:23px;height:23px;border-radius:50%;display:flex;align-items:center;justify-content:center;',
    'font-size:.72rem;font-weight:600;background:#fff;color:var(--sm-muted);border:1px solid #d5ddd9}',
    '.sm-steps li:first-child{color:var(--sm-ink);font-weight:600}',
    '.sm-steps li:first-child b{background:var(--sm-accent);border-color:var(--sm-accent);color:#fff}',

    '.sm-ok{margin-top:22px;width:100%;padding:13px 18px;border:0;border-radius:12px;cursor:pointer;',
    'background:var(--sm-accent);color:var(--btn-neon-text,#fff);font:inherit;font-weight:600;font-size:.98rem;',
    'transition:filter .15s}',
    '.sm-ok:hover{filter:brightness(.93)}',
    '.sm-ok:focus-visible,.sm-help a:focus-visible{outline:2px solid var(--sm-accent);outline-offset:3px}',
    '.sm-help{margin:12px 0 0;font-size:.8rem;color:var(--sm-muted)}',
    '.sm-help a{color:var(--sm-accent);font-weight:600;text-decoration:none;white-space:nowrap}',
    '.sm-help a:hover{text-decoration:underline}',

    /* Narrow phones */
    '@media (max-width:400px){.sm-body{padding:12px 20px 20px}.sm-title{font-size:1.22rem}}',
    /* Short screens: tighten so everything fits without scrolling */
    '@media (max-height:640px){.sm-head{height:56px}.sm-badge{width:62px;height:62px;margin-top:-31px}',
    '.sm-badge span{width:46px;height:46px}.sm-body{padding-top:10px;padding-bottom:18px}',
    '.sm-details{margin-top:12px}.sm-row{padding:8px 2px}.sm-steps{margin-top:14px}.sm-ok{margin-top:16px;padding:11px}}',
    '@media (max-height:540px){.sm-steps{display:none}}',
    '@media (max-height:440px){.sm-head{height:10px}.sm-badge{display:none}.sm-help{display:none}.sm-body{padding-top:16px}}',
    '@media (prefers-reduced-motion:reduce){.sm-overlay,.sm-card{transition:none}',
    '.sm-open .sm-badge path{animation:none;stroke-dashoffset:0}}'
  ].join('');

  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function build() {
    var style = document.createElement('style');
    style.textContent = CSS;
    document.head.appendChild(style);

    overlay = document.createElement('div');
    overlay.className = 'sm-overlay';
    document.body.appendChild(overlay);

    overlay.addEventListener('click', function (e) {
      if (e.target === overlay || e.target.closest('.sm-ok')) close();
    });
    document.addEventListener('keydown', function (e) {
      if (!overlay.classList.contains('sm-open')) return;
      if (e.key === 'Escape') close();
      if (e.key === 'Tab') { // keep focus inside the dialog
        var f = overlay.querySelectorAll('button, a[href]');
        var first = f[0], last = f[f.length - 1];
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
      }
    });
  }

  function row(label, value) {
    return '<div class="sm-row"><span>' + esc(label) + '</span><strong title="' + esc(value) + '">' +
      esc(value) + '</strong></div>';
  }

  function open(opts) {
    opts = opts || {};
    if (!overlay) build();
    clearTimeout(closeTimer);

    var thanks = opts.name ? 'Thank you, ' + opts.name + '. ' : 'Thank you. ';
    var details = '';
    (opts.rows || []).forEach(function (r) { if (r && r[1]) details += row(r[0], r[1]); });
    if (opts.phone) details += row('Callback number', opts.phone);
    if (opts.callWithin) details += row('Expected within', opts.callWithin);
    if (opts.email) details += row('Confirmation sent to', opts.email);

    var steps = '';
    if (opts.steps && opts.steps.length) {
      steps = '<ol class="sm-steps" aria-label="What happens next">' +
        opts.steps.map(function (s, i) { return '<li><b>' + (i + 1) + '</b>' + esc(s) + '</li>'; }).join('') +
        '</ol>';
    }

    overlay.innerHTML =
      '<div class="sm-card" role="dialog" aria-modal="true" aria-labelledby="smTitle" aria-describedby="smMsg">' +
        '<div class="sm-head"></div>' +
        '<div class="sm-badge" aria-hidden="true"><span><svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span></div>' +
        '<div class="sm-body">' +
          '<h3 class="sm-title" id="smTitle">' + esc(opts.title || 'Enquiry received') + '</h3>' +
          '<p class="sm-msg" id="smMsg">' + esc(thanks + (opts.message || 'Our team will get back to you shortly.')) + '</p>' +
          (details ? '<div class="sm-details">' + details + '</div>' : '') +
          steps +
          '<button type="button" class="sm-ok">Got it, thanks</button>' +
          (opts.helpText === false ? '' :
            '<p class="sm-help">' + esc(opts.helpText || 'Need help sooner?') + ' Call <a href="tel:' +
            HELPLINE.replace(/\s/g, '') + '">' + HELPLINE + '</a></p>') +
        '</div>' +
      '</div>';

    okBtn = overlay.querySelector('.sm-ok');
    lastFocus = document.activeElement;
    overlay.style.display = 'flex';
    requestAnimationFrame(function () {
      overlay.classList.add('sm-open');
      okBtn.focus();
    });
  }

  function close() {
    if (!overlay) return;
    overlay.classList.remove('sm-open');
    closeTimer = setTimeout(function () { overlay.style.display = 'none'; }, 260);
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }

  window.showSuccessModal = open;
  window.closeSuccessModal = close;
})();
