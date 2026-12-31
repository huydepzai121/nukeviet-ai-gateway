// What the console cannot do from WebAssembly alone: read a reply while it arrives, keep a list
// scrolled to its end, and save a file. The console talks to these through named hooks.
(() => {
  const hooks = (window.__bw_hooks ||= {});
  let stop = null;

  // Port message: JSON {url, headers, body}, or "" to stop.
  // Answers: open "<unix ms>", data "<ms since open>\n<text>", end "<ms since open>\n<status>".
  hooks.stream = {
    destroyed() { stop?.abort(); },
    async onPort(_el, message, ctx) {
      stop?.abort();
      stop = null;
      if (!message) return;
      const me = (stop = new AbortController());
      const began = Date.now();
      const say = (name, text) => { if (stop === me) ctx.push(name, text); };
      let held = "", timer = 0, status = 0;
      const flush = () => {
        clearTimeout(timer);
        timer = 0;
        if (held) say("data", `${Date.now() - began}\n${held}`);
        held = "";
      };
      say("open", `${began}`);
      try {
        const { url, headers, body } = JSON.parse(message);
        const reply = await fetch(url, { method: "POST", headers, body, signal: me.signal });
        status = reply.status;
        const reader = reply.body.pipeThrough(new TextDecoderStream()).getReader();
        for (;;) {
          const { done, value } = await reader.read();
          if (done) break;
          held += value;
          timer ||= setTimeout(flush, 50);
        }
      } catch {
        if (status === 200) status = -1;
      }
      flush();
      say("end", `${Date.now() - began}\n${status}`);
    },
  };

  const ends = new WeakMap();
  hooks.follow = {
    mounted(el) {
      let stuck = true;
      const down = () => { el.scrollTop = el.scrollHeight; };
      const watch = new MutationObserver(() => { if (stuck) down(); });
      watch.observe(el, { childList: true, subtree: true, characterData: true });
      el.addEventListener("scroll", () => { stuck = el.scrollHeight - el.scrollTop - el.clientHeight < 48; });
      ends.set(el, { watch, pin() { stuck = true; down(); } });
      down();
    },
    onPort(el) { ends.get(el)?.pin(); },
    destroyed(el) { ends.get(el)?.watch.disconnect(); },
  };

  // Port message: file name, a line break, then the text.
  hooks.save = {
    onPort(_el, message) {
      const cut = message.indexOf("\n");
      const link = document.createElement("a");
      link.href = URL.createObjectURL(new Blob([message.slice(cut + 1)], { type: "text/plain" }));
      link.download = message.slice(0, cut);
      link.click();
      setTimeout(() => URL.revokeObjectURL(link.href), 1000);
    },
  };

  // Port message: {url} opens a link to another program or page in a new tab, {go} opens a page here, and
  // {fluent} hands a key to the FluentRead extension, answered with fluent "sent" or "missing".
  // {link: {url, state, why}} opens a sign-in service in its own window ({link: {hold}} only the window, for an address
  // that comes later, and {link: {drop}} gives it up), answered with linked {query} or with unlinked
  // "blocked", "closed" or "late"; {linked: {ok, why}} then tells that window how it went.
  let link = null;
  const drop = (why) => {
    if (!link) return;
    clearInterval(link.watch);
    if (why) { link.ctx.push("unlinked", why); link.win?.close(); link = null; }
  };
  addEventListener("message", (e) => {
    if (!link || e.origin !== location.origin || e.source !== link.win || e.data?.type !== "new-api:link" || e.data.state !== link.state) return;
    drop();
    link.ctx.push("linked", JSON.stringify({ query: String(e.data.query) }));
  });
  let held = null;
  const openLink = ({ url, state, why, hold, drop: leave }, ctx) => {
    if (leave) {
      held?.close();
      held = null;
      if (link) { clearInterval(link.watch); link.win.close(); link = null; }
      return;
    }
    if (hold) { held?.close(); held = window.open("", "_blank"); return; }
    const win = why ? held : window.open("", "_blank");
    held = null;
    if (!/^https?:\/\//i.test(url)) { win?.close(); return ctx.push("unlinked", "closed"); }
    drop("closed");
    if (!win || win.closed) return ctx.push("unlinked", win ? "closed" : "blocked");
    link = { win, state, ctx, until: Date.now() + 600000 };
    link.watch = setInterval(() => { if (win.closed) drop("closed"); else if (Date.now() > link.until) drop("late"); }, 500);
    // The new window starts at this origin, so the mark is there when the service sends it back.
    win.sessionStorage.setItem("new-api:link", state);
    win.sessionStorage.setItem("new-api:link-why", why || "1");
    win.location.replace(url);
  };
  // In that window: hand the service's answer to the page that opened it.
  const back = new URLSearchParams(location.search);
  if (window.opener && window.aigwPath(location.pathname).startsWith("/oauth/") && back.get("state") && sessionStorage.getItem("new-api:link") === back.get("state")) {
    const root = document.getElementById("root");
    root.setAttribute("data-bw-state", `${root.getAttribute("data-bw-state")}&linking=${sessionStorage.getItem("new-api:link-why") === "verify" ? "verify" : 1}`);
    window.opener.postMessage({ type: "new-api:link", state: back.get("state"), query: location.search.slice(1) }, location.origin);
  }

  hooks.open = {
    onPort(_el, message, ctx) {
      const { url, go, fluent, link: open, linked } = JSON.parse(message);
      if (open) {
        openLink(open, ctx);
      } else if (linked) {
        link?.win?.close();
        link = null;
      } else if (fluent) {
        const box = document.getElementById("fluent-new-api-container");
        box?.dispatchEvent(new CustomEvent("fluent:prefill", { detail: fluent }));
        ctx.push("fluent", box ? "sent" : "missing");
      } else if (go) {
        if (/^https?:\/\//i.test(go)) location.href = go;
      } else if (/^[a-z][a-z0-9+.-]*:/i.test(url.trim()) && !/^(javascript|data|vbscript|blob|file):/i.test(url.trim())) {
        window.open(url, "_blank", "noopener");
      }
    },
  };

  // Shows someone's own HTML (`data-page`) in a frame that may not run scripts.
  const show = (el) => { if (el.sandbox?.length && !el.sandbox.contains("allow-scripts") && el.srcdoc !== el.dataset.page) el.srcdoc = el.dataset.page || ""; };
  hooks.page = { mounted: show, updated: show };

  // The home page: parts that appear, and figures that count up, once they are seen.
  const still = matchMedia("(prefers-reduced-motion: reduce)");
  const seen = (el, options, then) => {
    if (still.matches) return then(true);
    const eye = new IntersectionObserver(([entry]) => { if (entry.isIntersecting) { eye.disconnect(); then(false); } }, options);
    eye.observe(el);
  };
  hooks.reveal = {
    mounted(el) {
      seen(el, { threshold: 0.15, rootMargin: "0px 0px -40px 0px" }, () => { el.classList.remove("opacity-0"); el.classList.add("landing-animate-" + el.dataset.show); });
    },
  };
  hooks.count = {
    mounted(el) {
      const text = el.firstChild, end = Number(el.dataset.end);
      if (!still.matches) text.data = "0+";
      seen(el, { threshold: 0.5 }, (now) => {
        const began = performance.now();
        const step = (at) => {
          const part = now ? 1 : Math.max(0, Math.min((at - began) / 1600, 1));
          text.data = Math.round((1 - (1 - part) ** 3) * end) + "+";
          if (part < 1) requestAnimationFrame(step);
        };
        step(began);
      });
    },
  };

  // Where the cursor stands in a JSON box, as line:column.
  const caret = (el) => {
    const box = document.getElementById(el.id.slice(0, -6));
    if (!box) return;
    const before = box.value.slice(0, el.__moved ? box.selectionStart : 0).split("\n");
    const text = `${before.length}:${before.at(-1).length + 1}`;
    if (el.textContent !== text) el.textContent = text;
    if (el.__box === box) return;
    el.__box = box;
    for (const name of ["click", "input", "keyup"]) box.addEventListener(name, () => { el.__moved = true; caret(el); });
  };
  hooks.caret = { mounted: caret, updated: caret };

  // The owner's footer. It is copied piece by piece, and only what is listed here comes along.
  const TAGS = new Set("A,ABBR,B,BR,CODE,DIV,EM,H1,H2,H3,H4,HR,I,IMG,LI,OL,P,S,SMALL,SPAN,STRONG,SUB,SUP,U,UL".split(","));
  const copy = (from, to) => {
    for (const node of from.childNodes) {
      if (node.nodeType === 3) { to.append(node.data); continue; }
      if (node.nodeType !== 1 || /^(SCRIPT|STYLE|TEMPLATE|NOSCRIPT|IFRAME|OBJECT|SVG|MATH)$/i.test(node.tagName)) continue;
      if (!TAGS.has(node.tagName)) { copy(node, to); continue; }
      const made = document.createElement(node.tagName);
      for (const name of ["class", "title", "alt", "width", "height"]) if (node.hasAttribute(name)) made.setAttribute(name, node.getAttribute(name));
      const link = node.getAttribute("href"), picture = node.getAttribute("src");
      if (node.tagName === "A" && link && /^(https?:|mailto:|\/(?!\/)|#)/i.test(link)) {
        made.setAttribute("href", link);
        if (node.getAttribute("target") === "_blank") { made.target = "_blank"; made.rel = "noopener noreferrer"; }
      }
      if (node.tagName === "IMG" && picture && /^(https?:|data:image\/|\/(?!\/))/i.test(picture)) made.setAttribute("src", picture);
      copy(node, made);
      to.append(made);
    }
  };
  const fill = (el) => {
    if (el.__page === el.dataset.page) return;
    el.__page = el.dataset.page;
    el.replaceChildren();
    copy(new DOMParser().parseFromString(el.dataset.page || "", "text/html").body, el);
  };
  hooks.rich = { mounted: fill, updated: fill };

  // Cloudflare Turnstile: draws its box for the site key in `data-site`, again whenever `data-round` changes.
  // Answers: person "<token>", or person "" once the token has run out.
  const human = (el, ctx) => {
    const wanted = el.dataset.site + "#" + el.dataset.round;
    if (el.__drawn === wanted) return;
    el.__drawn = wanted;
    const draw = () => {
      if (!el.isConnected || el.__drawn !== wanted || !window.turnstile) return;
      forget(el);
      const none = () => ctx.push("person", "");
      try { el.__box = turnstile.render(el, { sitekey: el.dataset.site, callback: (token) => ctx.push("person", token), "error-callback": none, "expired-callback": none }); } catch { /* a wrong key */ }
    };
    if (window.turnstile) return draw();
    let script = document.getElementById("cf-turnstile");
    if (!script) {
      script = document.createElement("script");
      script.id = "cf-turnstile";
      script.src = "https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit";
      script.async = true;
      document.head.append(script);
    }
    script.addEventListener("load", draw, { once: true });
  };
  const forget = (el) => {
    if (el.__box) window.turnstile?.remove(el.__box);
    el.__box = null;
    el.replaceChildren();
  };
  hooks.turnstile = { mounted: human, updated: human, destroyed: forget };

  // A slim scroll bar for the box in front of it, whose own bar is hidden.
  const bar = (el) => {
    const box = el.previousElementSibling, thumb = el.firstElementChild;
    if (!box || !thumb) return;
    const room = box.clientHeight, all = box.scrollHeight;
    el.style.visibility = all > room ? "" : "hidden";
    // Two pixels of padding around the thumb.
    const size = Math.max(16, (room - 2) * room / all);
    thumb.style.height = `${size}px`;
    thumb.style.transform = `translateY(${(room - 2 - size) * box.scrollTop / Math.max(1, all - room)}px)`;
  };
  hooks.bar = { mounted(el) { el.previousElementSibling?.addEventListener("scroll", () => bar(el), { passive: true }); bar(el); }, updated: bar };

  // Passkeys. Port message: {make, reply} with the server's answer, whose bytes are base64url, or {stop}.
  // Answers: pass "<credential as JSON>", or pass-none "<why>", "cancelled" when the person closed the prompt.
  // Once at the start: pass-able "no", or the domain that worked last time.
  const bytes = (text) => Uint8Array.from(atob((text || "").replaceAll("-", "+").replaceAll("_", "/")), (c) => c.charCodeAt(0));
  const text = (buffer) => buffer ? btoa(Array.from(new Uint8Array(buffer), (b) => String.fromCharCode(b)).join("")).replaceAll("+", "-").replaceAll("/", "_").replaceAll("=", "") : null;
  const listed = (all) => all?.map((one) => ({ ...one, id: bytes(one.id) }));
  let asking = null;
  hooks.passkey = {
    mounted(_el, ctx) {
      if (!window.PublicKeyCredential) return ctx.push("pass-able", "no");
      let hint = "";
      try { hint = localStorage.getItem("passkey:last-successful-rp-id") || ""; } catch { /* blocked storage */ }
      if (hint && hint.length <= 253) ctx.push("pass-able", hint);
    },
    async onPort(_el, message, ctx) {
      const { stop, make, reply } = JSON.parse(message);
      asking?.abort();
      if (stop) return;
      const mine = asking = new AbortController();
      const answer = (name, data) => { if (asking === mine && !mine.signal.aborted) ctx.push(name, data); };
      try {
        if (!navigator.credentials) throw new Error("Passkey is not available in this browser");
        const o = reply.data.options.publicKey;
        const publicKey = { ...o, challenge: bytes(o.challenge) };
        if (o.user) publicKey.user = { ...o.user, id: bytes(o.user.id) };
        if (o.excludeCredentials) publicKey.excludeCredentials = listed(o.excludeCredentials);
        if (o.allowCredentials) publicKey.allowCredentials = listed(o.allowCredentials);
        const got = await navigator.credentials[make ? "create" : "get"]({ publicKey, signal: mine.signal });
        if (!got) return answer("pass-none", "cancelled");
        const r = got.response, response = { clientDataJSON: text(r.clientDataJSON) };
        if (make) Object.assign(response, { attestationObject: text(r.attestationObject), transports: r.getTransports?.() ?? [] });
        else Object.assign(response, { authenticatorData: text(r.authenticatorData), signature: text(r.signature), userHandle: text(r.userHandle) });
        answer("pass", JSON.stringify({ id: got.id, rawId: text(got.rawId), type: got.type, response, clientExtensionResults: {} }));
      } catch (error) {
        answer("pass-none", error?.name === "NotAllowedError" ? "cancelled" : error?.message || "");
      }
    },
  };

  // A click copies `data-copy`; answers copied "<what to say>".
  hooks.copy = {
    mounted(el, ctx) {
      el.addEventListener("click", (event) => {
        event.stopPropagation();
        navigator.clipboard?.writeText(el.dataset.copy || "").then(() => ctx.push("copied", el.dataset.said || ""), () => {});
      });
    },
  };

  // Tells whether a picture, video or sound could be loaded: media "1\n<data-name>" or "0\n<data-name>".
  hooks.media = {
    mounted(el, ctx) {
      const tell = (ok) => ctx.push("media", `${ok ? 1 : 0}\n${el.dataset.name}`);
      el.addEventListener("error", () => tell(false));
      if (el.tagName !== "IMG") { if (el.error) tell(false); return; }
      if (el.complete && el.src) return tell(el.naturalWidth > 0);
      el.addEventListener("load", () => tell(true));
    },
  };

  // A picture stored in a setting as `data:image/…`, which the framework does not pass on. An image cannot run scripts.
  const stored = (el) => { const pic = el.dataset.icon || ""; if (/^data:image\//i.test(pic) && el.src !== pic) el.src = pic; };
  hooks.icon = { mounted: stored, updated: stored };

  // A small picture from the computer, handed over as text.
  hooks.picture = {
    mounted(el, ctx) {
      el.addEventListener("change", () => {
        const file = el.files?.[0];
        el.value = "";
        if (!file) return;
        if (file.size > 100 * 1024) return ctx.push("picture", "");
        const reader = new FileReader();
        reader.addEventListener("load", () => ctx.push("picture", String(reader.result)));
        reader.readAsDataURL(file);
      });
    },
  };

  // Pictures the page may not link to: those behind the session's key, and those of other sites, whose servers call an
  // SVG plain text. Port message to `pictures`: {token, user, urls}. An image with `data-picture` shows its address once
  // it is here; one of another site is fetched without the key, and only shown when it matches `data-sha`.
  const pictures = new Map();
  const place = (el) => {
    const url = el.dataset.picture;
    const kept = pictures.get(url);
    if (typeof kept === "string") { if (el.src !== kept) el.src = kept; return; }
    if (!kept && /^https?:\/\//i.test(url)) bring(url, {}, el.dataset.sha);
  };
  const bring = async (url, headers, sha) => {
    pictures.set(url, true);
    try {
      const got = await fetch(url, { headers });
      if (!got.ok) throw 0;
      const bytes = await got.arrayBuffer();
      if (bytes.byteLength > 512 * 1024) throw 0;
      if (sha && crypto.subtle) {
        const sum = [...new Uint8Array(await crypto.subtle.digest("SHA-256", bytes))].map((b) => b.toString(16).padStart(2, "0")).join("");
        if (sum !== sha) throw 0;
      }
      const kind = got.headers.get("content-type") || "";
      const type = /^image\//.test(kind) ? kind : /\.png($|\?)/i.test(url) ? "image/png" : "image/svg+xml";
      pictures.set(url, URL.createObjectURL(new Blob([bytes], { type })));
      for (const el of document.querySelectorAll("img[data-picture]")) if (el.dataset.picture === url) place(el);
    } catch { pictures.set(url, false); }
  };
  hooks.pictured = { mounted: place, updated: place };
  hooks.pictures = {
    onPort(_el, message) {
      const { token, user, urls } = JSON.parse(message);
      for (const url of urls) if (url.startsWith("/")) bring(url, { Authorization: `Bearer ${token}`, "New-Api-User": user });
    },
  };

  // A plugin's code or picture from the computer, chosen or dropped: `data-news` "<name>\n<text or data URL>".
  const hand = (file, news, ctx) => {
    if (!file) return;
    const code = news === "gear-file";
    if (file.size > (code ? 8 : 0.5) * 1024 * 1024) return ctx.push(news, `${file.name}\n${code ? "" : "big"}`);
    const reader = new FileReader();
    reader.addEventListener("load", () => ctx.push(news, `${file.name}\n${reader.result}`));
    if (code) reader.readAsText(file); else reader.readAsDataURL(file);
  };
  hooks.jsfile = {
    mounted(el, ctx) {
      el.addEventListener("change", () => { const file = el.files?.[0]; hand(file, el.dataset.news, ctx); el.value = ""; });
    },
  };
  hooks.jsdrop = {
    mounted(el, ctx) {
      const mark = (on) => { el.classList.toggle("border-primary", on); el.classList.toggle("bg-primary/5", on); };
      el.addEventListener("dragover", (e) => { e.preventDefault(); mark(true); });
      el.addEventListener("dragleave", () => mark(false));
      el.addEventListener("drop", (e) => { e.preventDefault(); mark(false); hand(e.dataTransfer.files?.[0], "gear-file", ctx); });
    },
  };

  // Asks for more lines of a long text when its end comes into view.
  hooks.more = {
    mounted(el, ctx) {
      const eye = new IntersectionObserver(([entry]) => { if (entry.isIntersecting) { eye.disconnect(); ctx.push("gear-more", ""); } }, { rootMargin: "600px" });
      eye.observe(el);
    },
  };

  // Port message: the server's answer {url, data}. Posts the signed order to the payment gateway, in a new
  // tab where the browser allows that after a request (Safari does not).
  hooks.pay = {
    onPort(_el, message) {
      const { url, data } = JSON.parse(message);
      if (!/^https?:\/\//.test(url)) return;
      const form = document.createElement("form");
      form.action = url;
      form.method = "POST";
      const agent = navigator.userAgent;
      if (!agent.includes("Safari") || agent.includes("Chrome")) form.target = "_blank";
      for (const [name, value] of Object.entries(data)) {
        const input = document.createElement("input");
        input.type = "hidden";
        input.name = name;
        input.value = value;
        form.append(input);
      }
      document.body.append(form);
      form.submit();
      form.remove();
    },
  };
})();
