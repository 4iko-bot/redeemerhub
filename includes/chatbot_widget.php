<?php
// includes/chatbot_widget.php - floating FAQ chatbot. Call render_chatbot($base) once, right before </body>.
//   $base = '' on root pages (index.php, login.php...), '../' on pages inside a role folder.

function render_chatbot(string $base = ''): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $endpoint = htmlspecialchars($base . 'chat_api.php', ENT_QUOTES);
    $logo = htmlspecialchars($base . 'images/hrsk_logo.png', ENT_QUOTES);
?>
<style>
.rhbot,.rhbot *{box-sizing:border-box}
.rhbot{--rh-primary:#003F85;--rh-primary-h:#002d61;--rh-navy:#16233f;--rh-green:#4A7C44;--rh-ink:#1f2937;--rh-mut:#6B7280;
  font-family:'Inter',Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:var(--rh-ink);position:fixed;right:20px;bottom:20px;z-index:40}
.rhbot-launcher{width:56px;height:56px;border-radius:50%;border:0;background:var(--rh-primary);color:#fff;cursor:pointer;display:grid;place-items:center;
  box-shadow:0 6px 20px rgba(0,63,133,.35);transition:background .15s,transform .15s}
.rhbot-launcher:hover{background:var(--rh-primary-h);transform:scale(1.05)}
.rhbot-launcher:focus-visible,.rhbot-chip:focus-visible,.rhbot-send:focus-visible{outline:3px solid #74B9EC;outline-offset:2px}
.rhbot-launcher svg{width:26px;height:26px;grid-area:1/1;transition:opacity .15s,transform .2s}
.rhbot-launcher .rh-x{opacity:0;transform:rotate(-90deg)}
.rhbot.is-open .rh-chat{opacity:0;transform:rotate(90deg)}
.rhbot.is-open .rh-x{opacity:1;transform:none}
.rhbot-teaser{position:absolute;right:0;bottom:68px;width:max-content;max-width:240px;background:#fff;border:1px solid #e5e7eb;border-radius:14px 14px 4px 14px;
  padding:10px 14px;box-shadow:0 8px 24px rgba(0,0,0,.12);cursor:pointer;animation:rh-pop .3s ease both}
.rhbot-teaser[hidden],.rhbot-panel[hidden]{display:none}
.rhbot-panel{position:absolute;right:0;bottom:70px;width:380px;height:min(600px,calc(100vh - 110px));height:min(600px,calc(100dvh - 110px));display:flex;flex-direction:column;
  background:#fff;border:1px solid #e5e7eb;border-radius:18px;overflow:hidden;box-shadow:0 16px 48px rgba(2,31,66,.25);transform-origin:bottom right;animation:rh-pop .22s ease both}
.rhbot-head{display:flex;align-items:center;gap:10px;padding:14px 16px;color:#fff;background:linear-gradient(135deg,var(--rh-navy),var(--rh-primary));flex:none}
.rhbot-logo{width:34px;height:34px;border-radius:50%;background:rgba(255,255,255,.15);overflow:hidden;flex:none;display:grid;place-items:center;font-weight:700;font-size:12px}
.rhbot-logo img{width:100%;height:100%;object-fit:cover}
.rhbot-title{font-weight:600;font-size:15px;line-height:1.2}
.rhbot-sub{font-size:12px;opacity:.8}
.rhbot-log{flex:1;overflow-y:auto;padding:16px;display:flex;flex-direction:column;gap:12px;background:#FAFAFA;scroll-behavior:smooth}
.rhbot-msg{max-width:88%;padding:10px 13px;border-radius:16px;word-wrap:break-word;overflow-wrap:anywhere;animation:rh-up .22s ease both}
.rhbot-msg.bot{align-self:flex-start;background:#fff;border:1px solid #e5e7eb;border-bottom-left-radius:4px}
.rhbot-msg.user{align-self:flex-end;background:var(--rh-primary);color:#fff;border-bottom-right-radius:4px}
.rhbot-msg p{margin:0}.rhbot-msg p+p,.rhbot-msg ul+p,.rhbot-msg ol+p,.rhbot-msg p+ul,.rhbot-msg p+ol{margin-top:8px}
.rhbot-msg ul,.rhbot-msg ol{margin:6px 0 0;padding-left:20px}.rhbot-msg li{margin:2px 0}
.rhbot-msg a{color:var(--rh-primary);text-decoration:underline;word-break:break-word}
.rhbot-msg.user a{color:#fff}
.rhbot-open{display:inline-block;margin-top:10px;padding:6px 12px;border-radius:8px;background:var(--rh-green);color:#fff!important;font-weight:500;font-size:13px;text-decoration:none!important}
.rhbot-open:hover{background:#3d6538}
.rhbot-chips{display:flex;flex-wrap:wrap;gap:8px;align-self:stretch;animation:rh-up .25s ease both}
.rhbot-chip{border:1px solid rgba(0,63,133,.35);background:#fff;color:var(--rh-primary);font:inherit;font-weight:500;font-size:13px;padding:7px 12px;border-radius:999px;cursor:pointer;text-align:left;transition:background .15s,border-color .15s}
.rhbot-chip:hover{background:#eff6ff;border-color:var(--rh-primary)}
.rhbot-typing{align-self:flex-start;display:flex;gap:4px;padding:12px 14px;background:#fff;border:1px solid #e5e7eb;border-radius:16px;border-bottom-left-radius:4px}
.rhbot-typing i{width:7px;height:7px;border-radius:50%;background:#9CA3AF;animation:rh-dot 1.2s infinite ease-in-out}
.rhbot-typing i:nth-child(2){animation-delay:.15s}.rhbot-typing i:nth-child(3){animation-delay:.3s}
.rhbot-form{display:flex;align-items:flex-end;gap:8px;padding:12px 14px 6px;background:#fff;border-top:1px solid #f0f0f0;flex:none}
.rhbot-input{flex:1;resize:none;border:1px solid #d1d5db;border-radius:14px;padding:10px 14px;font:inherit;color:var(--rh-ink);max-height:96px;min-height:42px;background:#fff}
.rhbot-input:focus{outline:2px solid var(--rh-primary);outline-offset:-1px;border-color:var(--rh-primary)}
.rhbot-send{width:42px;height:42px;border-radius:50%;border:0;background:var(--rh-primary);color:#fff;cursor:pointer;display:grid;place-items:center;flex:none;transition:background .15s,opacity .15s}
.rhbot-send:hover:not(:disabled){background:var(--rh-primary-h)}
.rhbot-send:disabled{opacity:.35;cursor:not-allowed}
.rhbot-send svg{width:18px;height:18px}
.rhbot-foot{margin:0;padding:4px 14px 10px;text-align:center;font-size:11px;color:var(--rh-mut);background:#fff;flex:none}
@keyframes rh-pop{from{opacity:0;transform:scale(.96) translateY(6px)}to{opacity:1;transform:none}}
@keyframes rh-up{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}
@keyframes rh-dot{0%,60%,100%{transform:translateY(0);opacity:.5}30%{transform:translateY(-4px);opacity:1}}
@media (max-width:480px){.rhbot{right:12px;bottom:12px}.rhbot-panel{width:calc(100vw - 24px);height:min(560px,calc(100vh - 96px));height:min(560px,calc(100dvh - 96px));bottom:68px}}
@media (prefers-reduced-motion:reduce){.rhbot *{animation:none!important;transition:none!important}}
</style>

<div id="rhbot" class="rhbot" data-endpoint="<?= $endpoint ?>">
  <div class="rhbot-teaser" id="rhbot-teaser" hidden>Hi! Have a question about enrollment? Ask me.</div>
  <section class="rhbot-panel" id="rhbot-panel" role="dialog" aria-label="RedeemerHub FAQ Assistant" hidden>
    <div class="rhbot-head">
      <div class="rhbot-logo"><img src="<?= $logo ?>" alt="" onerror="this.remove()"></div>
      <div><div class="rhbot-title">RedeemerHub Assistant</div><div class="rhbot-sub">FAQ help &middot; Powered by AI</div></div>
    </div>
    <div class="rhbot-log" id="rhbot-log" role="log" aria-live="polite" aria-label="Conversation"></div>
    <form class="rhbot-form" id="rhbot-form" autocomplete="off">
      <textarea class="rhbot-input" id="rhbot-input" rows="1" maxlength="300" placeholder="Ask a question..." aria-label="Type your question"></textarea>
      <button class="rhbot-send" id="rhbot-send" type="submit" aria-label="Send" disabled>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5M5 12l7-7 7 7"/></svg>
      </button>
    </form>
    <p class="rhbot-foot">AI can make mistakes. Please don't share passwords or personal details.</p>
  </section>
  <button class="rhbot-launcher" id="rhbot-launcher" type="button" aria-label="Open FAQ assistant" aria-expanded="false" aria-controls="rhbot-panel">
    <svg class="rh-chat" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H8l-5 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
    <svg class="rh-x" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
  </button>
</div>

<script>
(function () {
  var root = document.getElementById('rhbot');
  if (!root) return;
  var endpoint = root.getAttribute('data-endpoint');
  var base = endpoint.replace(/chat_api\.php.*$/, '');
  var $ = function (id) { return document.getElementById(id); };
  var panel = $('rhbot-panel'), log = $('rhbot-log'), form = $('rhbot-form'), input = $('rhbot-input'),
      send = $('rhbot-send'), launcher = $('rhbot-launcher'), teaser = $('rhbot-teaser');
  var KEY = 'rhbot.v1';
  var S = { csrf: null, audience: null, msgs: [], asked: [], open: false, busy: false, inited: false, greeted: false };

  function load() { try { var d = JSON.parse(sessionStorage.getItem(KEY) || 'null'); if (d) { S.msgs = d.msgs || []; S.asked = d.asked || []; S.open = !!d.open; S.audience = d.audience || null; S.greeted = !!d.greeted; } } catch (e) {} }
  function save() { try { sessionStorage.setItem(KEY, JSON.stringify({ msgs: S.msgs.slice(-30), asked: S.asked, open: S.open, audience: S.audience, greeted: S.greeted })); } catch (e) {} }

  // ---- safe formatter: escape first, then bold / links / lists ----
  function fmt(t) {
    var esc = String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    function inline(s) {
      return s.replace(/(https?:\/\/[^\s<]+[^\s<.,;:!?)])/g, '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>')
              .replace(/([A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,})/g, '<a href="mailto:$1">$1</a>')
              .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
    }
    var out = [], list = null, para = [];
    function flushPara() { if (para.length) { out.push('<p>' + para.join('<br>') + '</p>'); para = []; } }
    function flushList() { if (list) { out.push('<' + list.t + '>' + list.items.join('') + '</' + list.t + '>'); list = null; } }
    esc.split('\n').forEach(function (line) {
      var ul = /^\s*[-•]\s+(.*)$/.exec(line), ol = /^\s*\d+[.)]\s+(.*)$/.exec(line);
      if (ul || ol) {
        flushPara();
        var t = ul ? 'ul' : 'ol';
        if (list && list.t !== t) flushList();
        if (!list) list = { t: t, items: [] };
        list.items.push('<li>' + inline((ul || ol)[1]) + '</li>');
      } else if (line.trim() === '') { flushPara(); flushList(); }
      else { flushList(); para.push(inline(line)); }
    });
    flushPara(); flushList();
    return out.join('');
  }

  // ---- rendering ----
  function scroll() { log.scrollTop = log.scrollHeight; }
  function addMsg(m, animate) {
    var d = document.createElement('div');
    d.className = 'rhbot-msg ' + (m.r === 'u' ? 'user' : 'bot');
    d.innerHTML = m.r === 'u' ? '<p>' + String(m.t).replace(/&/g, '&amp;').replace(/</g, '&lt;') + '</p>' : fmt(m.t);
    if (m.link && m.link.path) {
      var a = document.createElement('a');
      a.className = 'rhbot-open'; a.href = base + m.link.path; a.textContent = m.link.label + ' →';
      d.appendChild(document.createElement('br')); d.appendChild(a);
    }
    if (!animate) d.style.animation = 'none';
    log.appendChild(d);
  }
  function clearChips() { var c = log.querySelectorAll('.rhbot-chips'); for (var i = 0; i < c.length; i++) c[i].remove(); }
  function addChips(list) {
    clearChips();
    if (!list || !list.length) return;
    var w = document.createElement('div'); w.className = 'rhbot-chips';
    list.forEach(function (c) {
      var b = document.createElement('button'); b.type = 'button'; b.className = 'rhbot-chip'; b.textContent = c.label;
      b.addEventListener('click', function () { ask({ chip: c.id, label: c.label }); });
      w.appendChild(b);
    });
    log.appendChild(w);
  }
  function typing(on) {
    var t = log.querySelector('.rhbot-typing');
    if (on && !t) { t = document.createElement('div'); t.className = 'rhbot-typing'; t.setAttribute('aria-label', 'Assistant is typing'); t.innerHTML = '<i></i><i></i><i></i>'; log.appendChild(t); }
    if (!on && t) t.remove();
    scroll();
  }
  function push(m) { S.msgs.push(m); save(); }

  // ---- network ----
  function api(body) {
    var opts = body ? { method: 'POST', headers: { 'Content-Type': 'application/json' }, credentials: 'same-origin', body: JSON.stringify(body) } : { credentials: 'same-origin' };
    return fetch(endpoint + (body ? '' : '?action=init'), opts).then(function (r) { return r.json().then(function (j) { j._status = r.status; return j; }); });
  }
  function init() {
    return api().then(function (d) {
      S.csrf = d.csrf; S.inited = true;
      if (S.audience && S.audience !== d.audience) { S.msgs = []; S.asked = []; S.greeted = false; log.innerHTML = ''; }
      S.audience = d.audience;
      return d;
    });
  }
  function history() {
    var h = [];
    S.msgs.forEach(function (m) { if (m.r === 'u' || m.r === 'b') h.push({ role: m.r === 'u' ? 'user' : 'model', text: m.t }); });
    return h.slice(-7, -1);
  }
  function greet(d) {
    var hr = new Date().getHours();
    var hi = hr < 12 ? 'Good morning' : (hr < 18 ? 'Good afternoon' : 'Good evening');
    var text = hi + (d.name ? ', ' + d.name : '') + '! ' + d.intro + '\n\nPick a question below or type your own.';
    typing(true);
    setTimeout(function () {
      typing(false);
      var m = { r: 'b', t: text }; addMsg(m, true); push(m);
      S.greeted = true; save();
      addChips(d.starters); scroll();
    }, 550);
  }

  function ask(o) {
    if (S.busy) return;
    var text = o.chip ? o.label : o.message;
    if (!text) return;
    S.busy = true; send.disabled = true;
    clearChips();
    var um = { r: 'u', t: text }; addMsg(um, true); push(um); scroll();
    typing(true);
    var hist = history();
    var go = function (retry) {
      var body = { csrf: S.csrf, asked: S.asked, history: hist };
      if (o.chip) body.chip = o.chip; else body.message = o.message;
      return api(body).then(function (d) {
        if (d._status === 403 && !retry) return init().then(function () { return go(true); });
        return d;
      });
    };
    var delay = o.chip ? 350 : 0;
    var started = Date.now();
    (S.csrf ? Promise.resolve() : init()).then(function () { return go(false); }).then(function (d) {
      var wait = Math.max(0, delay - (Date.now() - started));
      return new Promise(function (res) { setTimeout(function () { res(d); }, wait); });
    }).then(function (d) {
      typing(false);
      var m;
      if (d.reply) {
        if (o.chip && S.asked.indexOf(o.chip) < 0) S.asked.push(o.chip);
        m = { r: 'b', t: d.reply, link: d.link || null };
        addMsg(m, true); push(m); addChips(d.suggestions);
      } else {
        m = { r: 'b', t: d._status === 429 ? "You're sending questions quickly. Please wait a minute and try again." : "Sorry, I couldn't answer that right now. Please try again, or contact the school at hrski90@gmail.com." };
        addMsg(m, true); push(m);
      }
    }).catch(function () {
      typing(false);
      var m = { r: 'b', t: "I can't connect right now. Please check your connection and try again." };
      addMsg(m, true); push(m);
    }).then(function () { S.busy = false; send.disabled = !input.value.trim(); scroll(); save(); if (S.open) input.focus(); });
  }

  // ---- open / close ----
  function setOpen(v) {
    S.open = v; save();
    root.classList.toggle('is-open', v);
    panel.hidden = !v;
    launcher.setAttribute('aria-expanded', v ? 'true' : 'false');
    launcher.setAttribute('aria-label', v ? 'Close FAQ assistant' : 'Open FAQ assistant');
    teaser.hidden = true;
    try { sessionStorage.setItem('rhbot.teased', '1'); } catch (e) {}
    if (!v) return;
    if (!log.childNodes.length) { S.msgs.forEach(function (m) { addMsg(m, false); }); scroll(); }
    var ready = S.inited ? Promise.resolve() : init();
    ready.then(function () {
      if (!S.greeted && !S.msgs.length) { return api().then(function (d) { greet(d); }); }
      if (!S.msgs.length) return;
      scroll();
    }).catch(function () {
      var m = { r: 'b', t: "I can't connect right now. Please try again in a moment." };
      addMsg(m, true);
    });
    input.focus();
  }
  launcher.addEventListener('click', function () { setOpen(!S.open); });
  teaser.addEventListener('click', function () { setOpen(true); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && S.open) { setOpen(false); launcher.focus(); } });

  // ---- input ----
  input.addEventListener('input', function () {
    send.disabled = S.busy || !input.value.trim();
    input.style.height = 'auto'; input.style.height = Math.min(input.scrollHeight, 96) + 'px';
  });
  input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit(); } });
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var v = input.value.trim();
    if (!v || S.busy) return;
    input.value = ''; input.style.height = 'auto'; send.disabled = true;
    ask({ message: v });
  });

  // ---- boot ----
  load();
  if (S.open) setOpen(true);
  else {
    var teased = false; try { teased = sessionStorage.getItem('rhbot.teased') === '1'; } catch (e) {}
    if (!teased) {
      setTimeout(function () { if (!S.open) teaser.hidden = false; }, 2500);
      setTimeout(function () { teaser.hidden = true; }, 12000);
    }
  }
})();
</script>
<?php
}
