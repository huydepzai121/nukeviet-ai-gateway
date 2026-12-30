// Cầu nối giữa giao diện console và NukeViet.
//
// Giao diện gốc nằm ở gốc tên miền và gọi /api, /locales, /static... Ở đây nó chạy dưới /console của site,
// tệp tĩnh nằm trong assets của NukeViet, còn /v1 vẫn ở gốc site. Tệp này đổi đường dẫn tại những chỗ
// giao diện chạm tới trình duyệt, và hiện captcha của NukeViet khi máy chủ yêu cầu.
(() => {
  const c = window.AIGW;
  const files = /^\/(locales|static)\/|^\/[\w.-]+\.(png|svg|ico|wasm|js|css)(\?|$)/;
  const map = (p) => {
    if (typeof p !== "string" || p[0] !== "/" || p[1] === "/") return p;
    if (p === c.base || p.startsWith(c.base + "/") || p.startsWith(c.assets + "/")) return p;
    if (files.test(p)) return c.assets + p + (p.includes("?") ? "" : "?v=" + c.version);
    if (/^\/v1(beta)?(\/|$)/.test(p)) return c.site.slice(0, -1) + p;
    return c.base + p;
  };
  window.aigwPath = (p) => (p === c.base ? "/" : p.startsWith(c.base + "/") ? p.slice(c.base.length) : p);

  for (const name of ["pushState", "replaceState"]) {
    const own = history[name].bind(history);
    history[name] = (state, title, url) => own(state, title, map(url));
  }
  const setAttribute = Element.prototype.setAttribute;
  Element.prototype.setAttribute = function (name, value) {
    return setAttribute.call(this, name, name === "href" || name === "src" ? map(value) : value);
  };
  const inner = Object.getOwnPropertyDescriptor(Element.prototype, "innerHTML");
  Object.defineProperty(Element.prototype, "innerHTML", {
    ...inner,
    set(html) { inner.set.call(this, typeof html === "string" ? html.replaceAll('"/sglang.svg"', `"${map("/sglang.svg")}"`) : html); },
  });
  const open = window.open.bind(window);
  window.open = (url, ...rest) => open(map(url), ...rest);

  const fetch = window.fetch.bind(window);
  // Bản nén nhỏ bằng một phần ba, tự giải nén ở đây nên không cần cấu hình gzip cho máy chủ web.
  const wasm = async (url) => {
    if (typeof DecompressionStream === "function") {
      try {
        const packed = await fetch(url.replace("console.wasm", "console.wasm.bin"));
        if (packed.ok && packed.body) {
          return new Response(packed.body.pipeThrough(new DecompressionStream("gzip")), { headers: { "Content-Type": "application/wasm" } });
        }
      } catch {}
    }
    return fetch(url);
  };
  window.fetch = async (what, how) => {
    if (typeof what !== "string") return fetch(what, how);
    const url = map(what);
    if (url.startsWith(c.assets + "/console.wasm")) return wasm(url);
    for (let code = ""; ;) {
      const reply = await fetch(url, code ? { ...how, headers: { ...Object.fromEntries(new Headers(how?.headers)), "X-Captcha": code } } : how);
      const act = reply.headers.get("X-Aigw-Action");
      if (!act) return reply;
      const said = await reply.clone().json().catch(() => ({}));
      if (act === "redirect" && said.redirect) {
        location.href = said.redirect;
        return reply;
      }
      if (act !== "captcha") return reply;
      code = await ask(said);
      if (!code) return reply;
    }
  };

  // Hộp nhập mã hình của NukeViet, dùng các lớp CSS sẵn có của giao diện.
  const ask = (said) => new Promise((done) => {
    const box = document.createElement("div");
    box.className = "fixed inset-0 z-[1000] grid place-items-center p-4";
    box.style.background = "rgb(0 0 0 / 40%)";
    box.innerHTML = '<form class="bg-background text-foreground grid w-full max-w-sm gap-4 rounded-xl border p-6 shadow-lg" role="dialog" aria-modal="true">'
      + '<label class="text-sm font-medium" for="aigw-captcha"></label><div class="flex items-center gap-2"><img class="rounded-md border" width="150" height="40" alt=""><button type="button" class="text-muted-foreground rounded-md border px-2 py-1 text-sm">↻</button></div>'
      + '<input id="aigw-captcha" class="border-input h-9 w-full rounded-md border bg-transparent px-3 text-sm" autocomplete="off" autocapitalize="off" spellcheck="false">'
      + '<div class="flex justify-end gap-2"><button type="button" class="rounded-md border px-3 py-1.5 text-sm"></button><button type="submit" class="bg-primary text-primary-foreground rounded-md px-3 py-1.5 text-sm"></button></div></form>';
    const [again, no, yes] = box.querySelectorAll("button");
    const field = box.querySelector("input"), picture = box.querySelector("img");
    const load = () => { picture.src = c.captcha + "&t=" + Date.now(); field.value = ""; field.focus(); };
    const end = (value) => { removeEventListener("keydown", keys, true); box.remove(); done(value); };
    const keys = (e) => { if (e.key === "Escape") { e.stopPropagation(); end(""); } };
    box.querySelector("label").textContent = said.message || "";
    no.textContent = c.text.cancel;
    yes.textContent = c.text.go;
    again.title = c.text.again;
    again.onclick = load;
    no.onclick = () => end("");
    box.firstChild.onsubmit = (e) => { e.preventDefault(); if (field.value.trim()) end(field.value.trim()); };
    addEventListener("keydown", keys, true);
    document.body.append(box);
    load();
  });
})();
