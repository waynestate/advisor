/* ============================================================================
   ADVISOR front page: the field map.

   1. compass rose ticks       4. routes: which question goes where
   2. copy buttons, toast      5. plotting a route (the magic)
   3. the map's places         6. reveals and small delights

   No framework, no build. With prefers-reduced-motion the same code runs, but
   routes appear already drawn: html.motion is missing, so no transitions.
   ========================================================================== */

(function () {
  "use strict";

  var SVGNS = "http://www.w3.org/2000/svg";
  var motion = document.documentElement.classList.contains("motion");

  function svgEl(name, attrs, parent) {
    var el = document.createElementNS(SVGNS, name);
    for (var k in attrs) if (Object.prototype.hasOwnProperty.call(attrs, k)) el.setAttribute(k, attrs[k]);
    if (parent) parent.appendChild(el);
    return el;
  }

  function el(name, cls, text) {
    var e = document.createElement(name);
    if (cls) e.className = cls;
    if (text != null) e.textContent = text;
    return e;
  }

  /* ------------------------------------------------- 1. compass rose ticks */

  var ticks = document.querySelector(".rose__ticks");
  if (ticks) {
    for (var t = 0; t < 72; t++) {
      var a = (t / 72) * Math.PI * 2;
      var major = t % 9 === 0;
      var r1 = major ? 118 : 124, r2 = 132;
      svgEl("line", {
        x1: (Math.sin(a) * r1).toFixed(1), y1: (-Math.cos(a) * r1).toFixed(1),
        x2: (Math.sin(a) * r2).toFixed(1), y2: (-Math.cos(a) * r2).toFixed(1),
        "class": major ? "major" : ""
      }, ticks);
    }
  }

  /* ------------------------------------------------- 2. copy buttons, toast */

  var toast = document.querySelector(".toast");
  var toastTimer = 0;
  function say(msg) {
    if (!toast) return;
    toast.textContent = msg;
    toast.classList.add("is-on");
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { toast.classList.remove("is-on"); }, 2600);
  }

  document.querySelectorAll("[data-copy]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      var text = btn.getAttribute("data-copy");
      var label = btn.querySelector(".copy-btn__label");
      var done = function () {
        if (label) label.textContent = "Copied";
        say("Copied. Your advisor has added it to your transcript.");
        setTimeout(function () { if (label) label.textContent = "Copy"; }, 1800);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done, function () { say("Copy blocked here; select the command instead."); });
      } else {
        say("Copy blocked here; select the command instead.");
      }
    });
  });

  /* ---------------------------------------------------- 3. the map's places */

  // Positions are in the map's own units (viewBox 1200 x 700). Every place is
  // a stack project from ADVISOR's data/projects.json, and all sixteen are
  // built (ADVISOR is the hub, not a place; the README art kit fails if a
  // project has no place here). PEREGRINE keeps its repository private to the
  // stack, so its place has a name and an alias only. It lives at the
  // University Press, out on the east edge of campus, where a falcon has a
  // clear line of sight and every route to it arrives without crossing anyone
  // else's lettering. Citrus, the newest and private too, grows in the
  // Greenhouse by Office Hours Pond: no question routes to it yet, so it sits
  // in the one quiet corner no route crosses (the east is all routes), and in
  // Michigan a lime only ripens under glass anyway.
  var START = { x: 110, y: 612 };
  var HUB = { x: 560, y: 360 };
  var PLACES = {
    "wayne-ui":  { name: "WayneUI",    alias: "Front Quad",       x: 560,  y: 92,  label: "r", mark: "assets/marks/wayneui.svg", tile: true },
    creed:       { name: "CREED",      alias: "Handbook Library", x: 800,  y: 150, label: "r", mark: "assets/marks/creed.png" },
    proctor:     { name: "PROCTOR",    alias: "Exam Hall",        x: 1010, y: 255, label: "r", mark: "assets/marks/proctor.png" },
    preflight:   { name: "PREFLIGHT",  alias: "The Runway",       x: 1060, y: 440, label: "b", mark: "assets/marks/preflight.png" },
    pinstripe:   { name: "Pinstripe",  alias: "Tailor's Row",     x: 880,  y: 590, label: "r", mark: "assets/marks/pinstripe.png" },
    sesame:      { name: "SESAME",     alias: "The Front Door",   x: 680,  y: 615, label: "r", mark: "assets/marks/sesame.png" },
    helmet:      { name: "HELMET",     alias: "The Gatehouse",    x: 420,  y: 625, label: "r", mark: "assets/marks/helmet.png" },
    weld:        { name: "WELD",       alias: "The Workshop",     x: 330,  y: 118, label: "r", mark: "assets/marks/weld.png" },
    sourdough:   { name: "Sourdough",  alias: "The Bakery",       x: 150,  y: 300, label: "r", mark: "assets/marks/sourdough.png" },
    booster:     { name: "BOOSTER",    alias: "Launch Pad",       x: 1120, y: 110, label: "b", mark: "assets/marks/booster.png" },
    rollcall:    { name: "ROLLCALL",   alias: "The Registrar",    x: 290,  y: 388, label: "l", mark: "assets/marks/rollcall.png" },
    drawbridge:  { name: "DRAWBRIDGE", alias: "Castle Gate",      x: 120,  y: 470, label: "r", mark: "assets/marks/drawbridge.png" },
    squire:      { name: "SQUIRE",     alias: "The Stables",      x: 1120, y: 580, label: "b", mark: "assets/marks/squire.png" },
    parity:      { name: "Parity",     alias: "Reflecting Pool",  x: 120,  y: 150, label: "r", mark: "assets/marks/parity.png" },
    peregrine:   { name: "PEREGRINE",  alias: "University Press", x: 1120, y: 320, label: "b", mark: "assets/marks/peregrine.png" },
    citrus:      { name: "Citrus",     alias: "The Greenhouse",   x: 385,  y: 486, label: "b", mark: "assets/marks/citrus.png" }
  };
  // What the route card says after the name of a place that is not open yet.
  function statusOf(p) { return p.planned ? "planned" : p.dev ? "in development" : ""; }

  var map = document.getElementById("map");
  var placesLayer = document.getElementById("map-places");
  var routesLayer = document.getElementById("map-routes");
  var hubNode = null;

  function labelAt(g, p, name, alias) {
    var lg = svgEl("g", { "class": "place__label" }, g);
    var x, y, anchor;
    if (p.label === "b") { x = 0; y = 50; anchor = "middle"; }
    else if (p.label === "l") { x = -40; y = -2; anchor = "end"; }
    else { x = 40; y = -2; anchor = "start"; }
    var plate = svgEl("rect", { "class": "place__plate", rx: 4 }, lg);
    var t1 = svgEl("text", { "class": "place__name", x: x, y: y, "text-anchor": anchor }, lg);
    t1.textContent = name;
    var t2 = svgEl("text", { "class": "place__alias", x: x, y: y + 18, "text-anchor": anchor }, lg);
    t2.textContent = alias;
    // Knock the label out of the terrain, as a printed map would.
    requestAnimationFrame(function () {
      try {
        var b1 = t1.getBBox(), b2 = t2.getBBox();
        var x0 = Math.min(b1.x, b2.x) - 5, y0 = b1.y - 3;
        var w = Math.max(b1.x + b1.width, b2.x + b2.width) - x0 + 5;
        plate.setAttribute("x", x0); plate.setAttribute("y", y0);
        plate.setAttribute("width", w); plate.setAttribute("height", b2.y + b2.height - y0 + 3);
      } catch (e) { /* getBBox can fail while hidden; the label still reads. */ }
    });
  }

  if (map && placesLayer) {
    Object.keys(PLACES).forEach(function (id) {
      var p = PLACES[id];
      var g = svgEl("g", { "class": "place" + (p.planned ? " place--planned" : "") + (p.dev ? " place--dev" : ""), "data-place": id, transform: "translate(" + p.x + " " + p.y + ")" }, placesLayer);
      svgEl("circle", { "class": "place__finish", r: 38 }, g);
      var bob = svgEl("g", { "class": "place__bob" }, g);
      svgEl("circle", { "class": "place__ring", r: 30 }, bob);
      if (p.tile) svgEl("rect", { x: -23, y: -23, width: 46, height: 46, rx: 11, fill: "#0c5449" }, bob);
      var size = p.tile ? 28 : 46;
      svgEl("image", { href: p.mark, x: -size / 2, y: -size / 2, width: size, height: size, "clip-path": p.tile ? "" : "url(#clip-mark)" }, bob);
      // A planned place says so in its alias; one in development says it with its dashed ring.
      labelAt(g, p, p.name, p.alias + (p.planned ? " (planned)" : ""));
    });

    // The advising office, with its door open.
    hubNode = svgEl("g", { "class": "hub", transform: "translate(" + HUB.x + " " + HUB.y + ")" }, placesLayer);
    var hubIn = svgEl("g", { "class": "hub__in" }, hubNode);
    svgEl("circle", { "class": "hub__halo", r: 54 }, hubIn);
    svgEl("circle", { "class": "hub__flare", r: 48 }, hubIn);
    svgEl("circle", { "class": "hub__ring", r: 47 }, hubIn);
    svgEl("image", { href: "brand/advisor-avatar-256.png", x: -38, y: -38, width: 76, height: 76, "clip-path": "url(#clip-hub)" }, hubIn);
    var hl = svgEl("g", { "class": "hub__label" }, hubNode);
    var plate = svgEl("rect", { "class": "place__plate", x: -84, y: 54, width: 168, height: 46, rx: 4 }, hl);
    plate.setAttribute("class", "place__plate");
    svgEl("text", { "class": "hub__name", x: 0, y: 76, "text-anchor": "middle" }, hl).textContent = "ADVISOR";
    svgEl("text", { "class": "place__alias place__label", x: 0, y: 94, "text-anchor": "middle" }, hl).textContent = "Advising Office, door open";

    // You are here: an orienteering start triangle, with a gold dot.
    var st = svgEl("g", { "class": "start", transform: "translate(" + START.x + " " + START.y + ")" }, placesLayer);
    var stIn = svgEl("g", { "class": "start__in" }, st);
    svgEl("circle", { "class": "start__pulse", r: 20 }, stIn);
    svgEl("path", { "class": "start__tri", d: "M0 -24 L21 13 L-21 13 Z" }, stIn);
    svgEl("circle", { "class": "start__dot", r: 6 }, stIn);
    svgEl("text", { "class": "start__label", x: 32, y: 34 }, st).textContent = "You are here";
  }

  /* ------------------------------------------- 4. routes: questions to places */

  // CREED's policy.json as bundled in ADVISOR's data/ (active_until,
  // security_until). The states below are worked out the same way CREED's
  // reader (which ADVISOR calls) does, for the visitor's today, with the 90-day grace.
  var POLICY = {
    php: { "8.1": [null, "2025-12-31"], "8.2": ["2024-12-31", "2026-12-31"], "8.3": ["2025-12-31", "2027-12-31"], "8.4": ["2026-12-31", "2028-12-31"], "8.5": ["2027-12-31", "2029-12-31"] },
    laravel: { "10": ["2024-08-06", "2025-02-04"], "11": ["2025-09-03", "2026-03-12"], "12": ["2026-08-13", "2027-02-24"], "13": ["2027-09-30", "2028-03-17"] },
    node: { "20": ["2024-10-22", "2026-04-30"], "22": ["2025-10-21", "2027-04-30"], "24": ["2026-10-20", "2028-04-30"], "26": ["2027-10-20", "2029-04-30"] },
    mysql: { "5.6": ["2018-02-28", "2021-02-28"], "5.7": ["2020-10-31", "2023-10-31"], "8.0": ["2025-04-30", "2026-04-30"], "8.4": ["2029-04-30", "2032-04-30"], "9.7": ["2031-04-30", "2034-04-30"] }
  };
  var GRACE_DAYS = 90;
  var NAMES = { php: "PHP", laravel: "Laravel", node: "Node", mysql: "MySQL" };

  function isoToday() {
    var d = new Date();
    return d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0");
  }
  function addDays(iso, n) {
    var d = new Date(iso + "T00:00:00Z");
    d.setUTCDate(d.getUTCDate() + n);
    return d.toISOString().slice(0, 10);
  }
  function stateOf(entry, day) {
    if (entry[0] && day <= entry[0]) return "active";
    if (day <= entry[1]) return "security";
    return day <= addDays(entry[1], GRACE_DAYS) ? "eol" : "eol_grace_expired";
  }
  var STATE_WORDS = { active: "active", security: "security fixes only", eol: "end of life (grace period)", eol_grace_expired: "end of life" };

  function policyAnswer(component, extra) {
    var day = isoToday();
    var versions = POLICY[component];
    var groups = { active: [], security: [], eol: [] };
    var list = el("ul", "answer__versions");
    Object.keys(versions).forEach(function (v) {
      var s = stateOf(versions[v], day);
      (s === "active" ? groups.active : s === "security" ? groups.security : groups.eol).push(v);
      var li = el("li", "v--" + s, v);
      li.setAttribute("title", STATE_WORDS[s]);
      var sr = el("span", "wsu-sr-only", ", " + STATE_WORDS[s]);
      li.appendChild(sr);
      list.appendChild(li);
    });
    var n = NAMES[component];
    var parts = [];
    if (groups.active.length) parts.push(n + " " + join(groups.active) + (groups.active.length > 1 ? " are" : " is") + " in active support");
    if (groups.security.length) parts.push(join(groups.security) + " " + (groups.security.length > 1 ? "get" : "gets") + " security fixes only");
    if (groups.eol.length) parts.push(join(groups.eol) + (groups.eol.length > 1 ? " are" : " is") + " past end of life");
    return {
      text: sentence(parts) + (extra ? " " + extra : ""),
      list: list,
      src: "Source: CREED policy.json, worked out for " + day + "."
    };
  }
  function join(a) { return a.length < 2 ? a.join("") : a.slice(0, -1).join(", ") + " and " + a[a.length - 1]; }
  function sentence(parts) {
    if (!parts.length) return "";
    var s = parts.length < 2 ? parts[0] : parts.slice(0, -1).join(", ") + ", and " + parts[parts.length - 1];
    return s + ".";
  }

  function componentIn(q) {
    var m = q.match(/\b(laravel|node|mysql)\b/);
    return m ? m[1] : "php";
  }

  // Each route: keywords, the steps in order (tool or prompt, with the
  // arguments a model would send), the destination and the reply's shape.
  var ROUTES = {
    policy: {
      keys: ["php", "version", "versions", "supported", "support", "8.3", "8.4", "8.5", "laravel", "node", "mysql", "runtime", "end of life", "build on"],
      steps: function (q) { return [{ tool: "policy_lookup", args: "component: " + componentIn(q) }]; },
      dest: "creed", detail: "policy.json",
      answer: function (q) { return policyAnswer(componentIn(q)); }
    },
    upgrade: {
      keys: ["upgrade", "8.1", "8.2", "off php", "old php", "migrate", "outdated", "booster", "get off", "move to"],
      steps: function () { return [{ prompt: "plan_upgrade" }, { tool: "policy_lookup", args: "component: php" }, { tool: "run_proctor_check", args: "checks: php-floor, unbounded-constraints" }, { tool: "read_project_docs", args: "project: booster, doc: readme" }]; },
      dest: "booster", detail: "the upgrade tool, one hop at a time",
      answer: function () { return policyAnswer("php", "plan_upgrade reads the policy, runs PROCTOR's php-floor and unbounded-constraints checks, then reads Booster's README and proposes one hop at a time. Booster does the hop: Rector rewrites the code, Booster raises the constraints, and your tests must pass on the target PHP."); }
    },
    proctor: {
      keys: ["pass", "check", "standards", "standard", "proctor", "meet", "audit", "finding", "findings", "comply", "compliant"],
      steps: function () { return [{ tool: "run_proctor_check", args: "path: ." }]; },
      dest: "proctor", detail: "your app's own vendor/bin/proctor",
      answer: function () { return { text: "ADVISOR runs your app's own vendor/bin/proctor check against the bundled policy and hands back the findings, with secrets redacted. It explains them; PROCTOR in CI decides pass or fail.", src: "Source: PROCTOR, run inside your project root." }; }
    },
    // PEREGRINE's repository is private to the stack (border class C11): the route
    // stops at the ownership table, which names it and its purpose, and nothing
    // reads its docs; the answer points at its public site.
    // It sits before markup so a question about an accessible PDF or Typst lands here on a tie.
    publish: {
      keys: ["pdf", "markdown to pdf", "publish a document", "publish", "markdown", "typst", "peregrine", "accessible pdf", "pdf/ua", "printable"],
      steps: function () { return [{ tool: "owner_of", args: "topic: document publishing" }]; },
      dest: "peregrine", detail: "Markdown to accessible PDF",
      answer: function () { return { text: "PEREGRINE owns document publishing: it turns plain Markdown into branded, accessible PDF (PDF/UA-1) through Typst. Its repository is private to the stack, so ADVISOR names it and its purpose; its install and docs are at peregrine.apps.wayne.edu.", src: "Source: ADVISOR's ownership table." }; }
    },
    markup: {
      keys: ["markup", "button", "component", "components", "html", "css", "wayneui", "wayne ui", "accessib", "a11y", "contrast", "layout", "design", "form", "template"],
      steps: function () { return [{ tool: "read_project_docs", args: "project: wayne-ui, doc: contract" }]; },
      dest: "wayne-ui", detail: "the markup contract",
      answer: function () { return { text: "WayneUI's markup contract, paged: the structure its components expect, so hand-written markup agrees with the Blade, Vue and raw-PHP components and passes the accessibility gate.", src: "Source: WayneUI's contract, bundled and hash-checked." }; }
    },
    signin: {
      keys: ["sign", "login", "log in", "cas", "auth", "saml", "oauth", "sso", "users", "identity"],
      steps: function () { return [{ tool: "read_project_docs", args: "project: sesame, doc: readme" }]; },
      dest: "sesame", detail: "its README",
      answer: function () { return { text: "SESAME is protocol-neutral sign-in, with drivers for CAS, a signed gateway assertion, OpenID Connect, OAuth2 and SAML. It returns a verified identity and leaves the session to your app. Pick the driver your platform supports first.", src: "Source: SESAME's README, as bundled." }; }
    },
    headers: {
      keys: ["header", "headers", "csp", "hsts", "security", "hardening", "health", "proxy", "proxies", "cookie", "session"],
      steps: function () { return [{ tool: "list_stack_rules", args: "chapter: runtime-and-headers" }, { tool: "read_project_docs", args: "project: helmet, doc: readme" }]; },
      dest: "helmet", detail: "its README and presets",
      answer: function () { return { text: "The CREED rules on runtime and headers, each with its file and line, then HELMET: security headers, CSP, session hardening, trusted proxies, a health check and a version warning. Start from its presets.", src: "Source: CREED handbook and HELMET's README." }; }
    },
    ci: {
      keys: ["ci", "pipeline", "pipelines", "gitlab", "github", "actions", "workflow"],
      steps: function () { return [{ tool: "list_stack_rules", args: "chapter: ci" }, { tool: "read_project_docs", args: "project: preflight, doc: readme" }]; },
      dest: "preflight", detail: "its CI templates",
      answer: function () { return { text: "The CREED chapter on CI, rule by rule with citations, then Preflight's shared templates for GitLab and GitHub, which run the same checks on both.", src: "Source: CREED handbook and Preflight's README." }; }
    },
    style: {
      keys: ["lint", "pint", "phpstan", "eslint", "prettier", "style", "format", "formatting", "coding standard"],
      steps: function () { return [{ tool: "read_project_docs", args: "project: pinstripe, doc: best-practices" }]; },
      dest: "pinstripe", detail: "its best practices",
      answer: function () { return { text: "Pinstripe: Pint, PHPStan, ESLint and Prettier with the settings the whole stack shares. Pressed, starched, and the same in every repo.", src: "Source: Pinstripe's best practices." }; }
    },
    deploy: {
      keys: ["deploy", "deploying", "release", "ship", "hosting", "server"],
      steps: function () { return [{ tool: "get_project_status", args: "project: squire" }, { tool: "read_project_docs", args: "project: squire, doc: readme" }]; },
      dest: "squire", detail: "the deploy kit",
      answer: function () { return { text: "Squire, the deploy kit: the build script, the deployments folder, the release script and the health check, everything that goes onto Citadel. A knight never suits up alone. To run the app like Citadel before it ships, ask about running it locally.", src: "Source: Squire's README, as bundled." }; }
    },
    local: {
      keys: ["locally", "local", "laptop", "my computer", "my machine", "podman", "docker", "parity", "run my app", "run it", "twin"],
      steps: function () { return [{ tool: "get_project_status", args: "project: parity" }, { tool: "read_project_docs", args: "project: parity, doc: readme" }]; },
      dest: "parity", detail: "Citadel on your computer",
      answer: function () { return { text: "Parity runs Citadel on your own computer: Citadel's own PHP image, its proxy and MySQL 5.6, for any app, with or without Squire. One command line on every OS, on Docker or Podman (Podman recommended): parity check, parity init, parity up. Coming from Squire's parity kit, parity init --from-squire carries it over. Works on your machine now means works on Citadel.", src: "Source: Parity's README, as bundled." }; }
    },
    census: {
      keys: ["fleet", "census", "inventory", "rollcall", "which apps"],
      steps: function () { return [{ tool: "read_project_docs", args: "project: rollcall, doc: readme" }]; },
      dest: "rollcall", detail: "the fleet scanner",
      answer: function () { return { text: "Rollcall scans the fleet: for every app, the PHP image, the declared PHP floor, the Laravel version, the auth package and the PROCTOR result, each checked against CREED's policy by date. Every app answers “present”.", src: "Source: Rollcall's README, as bundled." }; }
    },
    gateway: {
      keys: ["gateway", "drawbridge"],
      steps: function () { return [{ tool: "read_project_docs", args: "project: drawbridge, doc: readme" }]; },
      dest: "drawbridge", detail: "the auth gateway",
      answer: function () { return { text: "Drawbridge is the auth gateway: Apache with mod_auth_openidc, one OpenID Connect client for Microsoft Entra ID, in front of the apps. It makes sure the visitor has a session, drops any identity header they tried to bring, and hands the app a short-lived signed assertion that SESAME's gateway driver verifies.", src: "Source: Drawbridge's README, as bundled." }; }
    },
    stack: {
      keys: ["projects", "stack", "parts", "list", "what's in", "what is in", "starter", "sourdough"],
      steps: function () { return [{ tool: "list_projects" }]; },
      dest: "wayne-ui", detail: "first on the list, always",
      answer: function () { return { text: "Seventeen projects, WayneUI first, each with its role, its package and its state. All seventeen are built. PEREGRINE and Citrus, the newest, keep their repositories private to the stack, so the list carries their names and purposes only.", src: "Source: ADVISOR's data/projects.json." }; }
    },
    start: {
      keys: ["new", "start", "begin", "orient", "where", "help", "first", "onboard", "onboarding", "hello"],
      steps: function () { return [{ prompt: "orient_me" }, { tool: "list_projects" }, { tool: "list_stack_rules", args: "permutation: laravel-inertia-vue" }]; },
      dest: "weld", detail: "the stack as one app",
      answer: function () { return { text: "orient_me walks your agent round the stack: what exists, which rules apply to your app's shape, which versions are supported today, and PROCTOR's findings if there is an app here. It ends with three next steps, each tied to a project.", src: "Source: ADVISOR's orient_me prompt." }; }
    }
  };

  function score(q, keys) {
    var s = 0;
    keys.forEach(function (k) {
      if (k.length <= 3 && /^[a-z]+$/.test(k)) {
        if (new RegExp("\\b" + k + "\\b").test(q)) s++;
      } else if (q.indexOf(k) !== -1) s++;
    });
    return s;
  }

  function pick(question) {
    var q = question.toLowerCase();
    var best = null, bestScore = 0;
    Object.keys(ROUTES).forEach(function (id) {
      var s = score(q, ROUTES[id].keys);
      if (s > bestScore) { best = id; bestScore = s; }
    });
    return { id: best || "start", guessed: !best };
  }

  /* ----------------------------------------------- 5. plotting a route */

  var narrow = window.matchMedia ? window.matchMedia("(max-width: 640px)") : null;
  var timers = [];
  var plotCount = 0;
  function clearTimers() { timers.forEach(clearTimeout); timers = []; }
  function later(fn, ms) { timers.push(setTimeout(fn, ms)); }

  function bendPoint(a, b, bend) {
    var mx = (a.x + b.x) / 2, my = (a.y + b.y) / 2;
    var dx = b.x - a.x, dy = b.y - a.y;
    return { x: mx - dy * bend, y: my + dx * bend };
  }
  function toward(p, q, dist) {
    var dx = q.x - p.x, dy = q.y - p.y, len = Math.hypot(dx, dy) || 1;
    return { x: p.x + (dx / len) * dist, y: p.y + (dy / len) * dist };
  }
  // A quadratic curve from a to b, trimmed so it starts and ends in the gap
  // outside each symbol: routes never run over or under an icon.
  function segPath(a, b, ra, rb, bend) {
    var c = bendPoint(a, b, bend);
    var s = toward(a, c, ra), e = toward(b, c, rb);
    return "M" + s.x.toFixed(1) + " " + s.y.toFixed(1) + " Q" + c.x.toFixed(1) + " " + c.y.toFixed(1) + " " + e.x.toFixed(1) + " " + e.y.toFixed(1);
  }

  // What a control must not land on: every place's symbol and lettering, the
  // advising office and its nameplate, and the start. Lettering is measured as
  // drawn, so at phone width (where it steps aside) only the symbols count.
  function obstacles(k) {
    var rings = [], boxes = [];
    function box(node, ox, oy) {
      try {
        var b = node.getBBox();
        if (b.width) boxes.push({ x: ox + b.x - 4, y: oy + b.y - 3, w: b.width + 8, h: b.height + 6 });
      } catch (e) { /* hidden: nothing to avoid */ }
    }
    placesLayer.querySelectorAll(".place").forEach(function (g) {
      var p = PLACES[g.getAttribute("data-place")];
      rings.push({ x: p.x, y: p.y, r: 34 * (k > 1 ? 1.55 : 1) });
      g.querySelectorAll(".place__label text").forEach(function (t) { box(t, p.x, p.y); });
    });
    rings.push({ x: HUB.x, y: HUB.y, r: 56 * (k > 1 ? 1.3 : 1) }, { x: START.x, y: START.y, r: 26 * k });
    if (hubNode) hubNode.querySelectorAll(".hub__label text").forEach(function (t) { box(t, HUB.x, HUB.y); });
    var sl = placesLayer.querySelector(".start__label");
    if (sl) box(sl, START.x, START.y);
    return { rings: rings, boxes: boxes };
  }

  // How far two shapes overlap, in map units (0 when they are clear).
  function boxOverlap(a, b) {
    return Math.max(0, Math.min(Math.min(a.x + a.w, b.x + b.w) - Math.max(a.x, b.x), Math.min(a.y + a.h, b.y + b.h) - Math.max(a.y, b.y)));
  }
  function ringIntoBox(c, r, b) {
    var dx = Math.max(b.x - c.x, 0, c.x - (b.x + b.w)), dy = Math.max(b.y - c.y, 0, c.y - (b.y + b.h));
    return Math.max(0, r - Math.hypot(dx, dy));
  }

  // Control points between the office and the destination, each with its tag.
  // The first try is the even spacing with a gentle zigzag; when a control or
  // its tag would sit on someone's symbol or lettering, it slides along the
  // route, swaps sides or turns its tag the other way until it reads clear.
  // Where nothing is fully clear (a place sitting right on the line), it takes
  // the spot with the least overlap, a symbol on a symbol counting worst.
  function controlsAlong(dest, names, k) {
    var n = names.length, pts = [];
    var dx = dest.x - HUB.x, dy = dest.y - HUB.y;
    var obs = obstacles(k);
    var cr = 19 * (k > 1 ? 1.7 : 1);
    var tags = k === 1; // tags step aside at phone width
    var SHIFTS = [0, 0.05, -0.05, 0.1, -0.1, 0.15, -0.15];
    var lastT = 0;
    for (var i = 0; i < n; i++) {
      var base = (i + 1) / (n + 1);
      var off0 = (i % 2 === 0 ? 1 : -1) * 0.11;
      var w = names[i].length * 8.6 + 18;
      var best = null;
      for (var s = 0; s < SHIFTS.length && !(best && best.cost === 0); s++) {
        var t = base + SHIFTS[s];
        if (t <= lastT + 0.08 || t >= 0.9) continue;
        [off0, -off0, off0 / 2, -off0 / 2].forEach(function (off) {
          var c = { x: HUB.x + dx * t - dy * off, y: HUB.y + dy * t + dx * off };
          [false, true].forEach(function (left) {
            if (best && best.cost === 0) return;
            var tb = { x: left ? c.x - 26 - w : c.x + 26, y: c.y - 14, w: w, h: 28 };
            var cost = 0;
            if (c.x < cr + 4 || c.x > 1196 - cr || c.y < cr + 4 || c.y > 696 - cr) cost += 500;
            if (tags && (tb.x < 10 || tb.x + tb.w > 1190)) cost += 500;
            obs.rings.forEach(function (o) {
              cost += 3 * Math.max(0, o.r + cr - Math.hypot(o.x - c.x, o.y - c.y));
              if (tags) cost += ringIntoBox(o, o.r - 2, tb);
            });
            obs.boxes.forEach(function (b) {
              cost += 2 * ringIntoBox(c, cr, b);
              if (tags) cost += boxOverlap(tb, b);
            });
            pts.forEach(function (p) {
              cost += 3 * Math.max(0, cr * 2 + 4 - Math.hypot(p.x - c.x, p.y - c.y));
              if (tags) cost += boxOverlap(tb, p.tagBox) + ringIntoBox(c, cr, p.tagBox);
            });
            if (!best || cost < best.cost) best = { x: c.x, y: c.y, t: t, left: left, tagBox: tb, cost: cost };
          });
        });
      }
      if (!best) {
        var cb = { x: HUB.x + dx * base - dy * off0, y: HUB.y + dy * base + dx * off0 };
        best = { x: cb.x, y: cb.y, t: base, left: cb.x + 26 + w > 1190, tagBox: { x: 0, y: 0, w: 0, h: 0 }, cost: 0 };
      }
      lastT = best.t;
      pts.push(best);
    }
    return pts;
  }

  function plot(question, opts) {
    opts = opts || {};
    var chosen = pick(question);
    var route = ROUTES[chosen.id];
    var steps = route.steps(question.toLowerCase());
    var destP = PLACES[route.dest];
    clearTimers();
    plotCount++;

    // The card first: the whole answer in words, announced politely.
    renderCard(question, chosen, route, steps, destP);

    // --- the map
    if (routesLayer) {
      while (routesLayer.firstChild) routesLayer.removeChild(routesLayer.firstChild);
      document.querySelectorAll(".place--dest").forEach(function (n) { n.classList.remove("place--dest"); });
      if (hubNode) hubNode.classList.remove("is-lit");

      var defs = map.querySelector("defs");
      defs.querySelectorAll(".route-mask-def").forEach(function (n) { n.remove(); });

      // Symbols are drawn larger at phone width, so the gaps grow with them.
      var k = narrow && narrow.matches ? 1.6 : 1;
      var ctrls = controlsAlong(destP, steps.map(function (st) { return st.tool || st.prompt; }), k);
      var nodes = [{ p: START, r: 30 * k }, { p: HUB, r: 58 * k }];
      ctrls.forEach(function (c) { nodes.push({ p: c, r: 24 * k }); });
      nodes.push({ p: destP, r: 46 * k });

      var segs = [];
      for (var i = 0; i < nodes.length - 1; i++) {
        var d = segPath(nodes[i].p, nodes[i + 1].p, nodes[i].r, nodes[i + 1].r, i === 0 ? -0.12 : (i % 2 ? -0.09 : 0.09));
        var id = "rm-" + plotCount + "-" + i;
        var mask = svgEl("mask", { id: id, "class": "route-mask-def", maskUnits: "userSpaceOnUse", x: 0, y: 0, width: 1200, height: 700 }, defs);
        var mp = svgEl("path", { d: d, "class": "route-mask" }, mask);
        var vis = svgEl("path", { d: d, "class": "route", mask: "url(#" + id + ")" }, routesLayer);
        var len = mp.getTotalLength ? mp.getTotalLength() : 400;
        mp.style.strokeDasharray = len + " " + (len + 20);
        mp.style.strokeDashoffset = motion ? String(len) : "0";
        segs.push({ mask: mp, len: len, vis: vis });
      }

      // Controls: numbered circles with the tool's name on a maroon tag.
      var ctrlEls = ctrls.map(function (c, k) {
        var g = svgEl("g", { "class": "ctrl" + (motion ? "" : " is-lit"), transform: "translate(" + c.x.toFixed(1) + " " + c.y.toFixed(1) + ")" }, routesLayer);
        var gi = svgEl("g", { "class": "ctrl__in" }, g);
        svgEl("circle", { "class": "ctrl__flare", r: 18 }, gi);
        svgEl("circle", { "class": "ctrl__ring", r: 17 }, gi);
        svgEl("text", { "class": "ctrl__num", x: 0, y: 1 }, gi).textContent = String(k + 2);
        var name = steps[k].tool || steps[k].prompt;
        var tag = svgEl("g", { "class": "ctrl__tag" }, g);
        var w = name.length * 8.6 + 18;
        var tx = c.left ? -26 - w : 26;
        svgEl("rect", { x: tx, y: -14, width: w, height: 28, rx: 14 }, tag);
        svgEl("text", { x: tx + 9, y: 1 }, tag).textContent = name;
        if (motion) tag.style.display = "none";
        return { g: g, tag: tag };
      });

      var destNode = placesLayer.querySelector('[data-place="' + route.dest + '"]');
      // Bring the destination to the top so its finish ring is never hidden.
      if (destNode) placesLayer.appendChild(destNode);

      if (!motion || opts.instant) {
        segs.forEach(function (s) { s.mask.style.transition = "none"; s.mask.style.strokeDashoffset = "0"; });
        ctrlEls.forEach(function (c) { c.g.classList.add("is-lit"); c.tag.style.display = ""; });
        if (hubNode) hubNode.classList.add("is-lit");
        if (destNode) destNode.classList.add("place--dest");
        litLegs(Infinity);
      } else {
        // Draw leg by leg; each waypoint lights as the pencil reaches it.
        var at = 120;
        litLegs(0);
        // Long routes walk faster: the whole plot stays near three seconds.
        var total = segs.reduce(function (t, s) { return t + Math.max(420, Math.min(1100, s.len * 2.1)) + 140; }, 0);
        var pace = Math.min(1, 3200 / total);
        segs.forEach(function (s, k) {
          var dur = Math.max(420, Math.min(1100, s.len * 2.1)) * pace;
          later(function () {
            s.mask.style.setProperty("--dur", dur + "ms");
            s.mask.getBoundingClientRect();
            s.mask.style.strokeDashoffset = "0";
          }, at);
          at += dur;
          later(function () {
            if (k === 0 && hubNode) hubNode.classList.add("is-lit");
            else if (k - 1 < ctrlEls.length) { ctrlEls[k - 1].g.classList.add("is-lit"); ctrlEls[k - 1].tag.style.display = ""; }
            if (k === segs.length - 1 && destNode) destNode.classList.add("place--dest");
            litLegs(k + 1);
          }, at);
          at += 140;
        });
      }
    }
  }

  function litLegs(n) {
    document.querySelectorAll("#card-body .leg").forEach(function (li, i) {
      li.classList.toggle("is-lit", i <= n);
    });
  }

  /* The field book: under the card, what each tool call on the route hands
     back, as JSON. A surveyor copies the readings fair; so does ADVISOR's test
     suite, which records assets/readouts.json from the real tools and fails
     when a tool answers in a new shape, so the page cannot teach a field the
     server does not send. Loaded only when someone opens the book. The lines
     ink in one by one, the same beat as the check-up; with reduced motion they
     are simply there. Text only: every value goes in through textContent. */
  var fieldbook = (function () {
    var book = document.getElementById("fieldbook");
    var pages = document.getElementById("fieldbook-pages");
    // Until a route is plotted, the card shows the PHP question the page is served with.
    var current = [{ tool: "policy_lookup", args: "component: php", n: 2 }];
    var data = null, loading = null;
    if (!book || !pages || !window.fetch) return { show: function () {} };

    function load() {
      if (!loading) {
        loading = fetch("assets/readouts.json", { credentials: "same-origin" })
          .then(function (r) { if (!r.ok) throw new Error(String(r.status)); return r.json(); })
          .then(function (j) { data = j; return j; });
      }
      return loading;
    }

    // One JSON value as lines of spans: keys, strings, numbers, and the
    // "(12 more)" the recorder leaves where it cut a list.
    function lines(value, indent, key, last, out) {
      var pad = new Array(indent + 1).join("  ");
      function line(parts) {
        var li = el("span", "fb-line");
        li.style.setProperty("--i", String(Math.min(out.length, 40)));
        li.appendChild(document.createTextNode(pad));
        if (key !== null) { li.appendChild(el("span", "fb-key", JSON.stringify(key))); li.appendChild(document.createTextNode(": ")); }
        parts.forEach(function (p) { li.appendChild(p); });
        out.push(li);
        return li;
      }
      var comma = last ? "" : ",";
      if (Array.isArray(value) || (value && typeof value === "object")) {
        var isList = Array.isArray(value);
        var keys = isList ? value.map(function (_, i) { return i; }) : Object.keys(value);
        if (!keys.length) { line([document.createTextNode((isList ? "[]" : "{}") + comma)]); return; }
        line([document.createTextNode(isList ? "[" : "{")]);
        keys.forEach(function (k, i) {
          var v = value[k];
          if (isList && typeof v === "string" && /^\(\d+ more\)$/.test(v)) {
            var more = el("span", "fb-line fb-line--more", new Array(indent + 2).join("  ") + "… " + v.slice(1, -1));
            more.style.setProperty("--i", String(Math.min(out.length, 40)));
            out.push(more);
            return;
          }
          lines(v, indent + 1, isList ? null : k, i === keys.length - 1, out);
        });
        var close = el("span", "fb-line");
        close.style.setProperty("--i", String(Math.min(out.length, 40)));
        close.textContent = pad + (isList ? "]" : "}") + comma;
        out.push(close);
        return;
      }
      var cls = typeof value === "string" ? "fb-str" : value === null ? "fb-null" : "fb-num";
      line([el("span", cls, JSON.stringify(value)), document.createTextNode(comma)]);
    }

    function render() {
      pages.textContent = "";
      if (!data) return;
      var shown = 0;
      current.forEach(function (st) {
        if (!st.tool) return;
        var rec = data.calls[st.tool + (st.args ? " " + st.args : "")];
        if (!rec) return;
        shown++;
        var entry = el("section", "fb-entry");
        var head = el("p", "fb-entry__head");
        var num = el("span", "fb-entry__num", String(st.n));
        num.setAttribute("aria-label", "Control " + st.n + ":");
        head.appendChild(num);
        head.appendChild(el("code", "fb-entry__tool", st.tool));
        if (st.args) head.appendChild(el("span", "fb-entry__args", st.args));
        if (rec.sample) head.appendChild(el("span", "fb-entry__tag", "sample report"));
        entry.appendChild(head);
        var out = [];
        lines(rec.result, 0, null, true, out);
        var pre = el("pre", "fb-json");
        pre.setAttribute("tabindex", "0");
        pre.setAttribute("aria-label", st.tool + " result, as JSON");
        var codeEl = el("code");
        out.forEach(function (n) { codeEl.appendChild(n); });
        pre.appendChild(codeEl);
        entry.appendChild(pre);
        pages.appendChild(entry);
      });
      if (!shown) pages.appendChild(el("p", "fieldbook__empty", "This route only uses a prompt, so there is nothing to copy down yet."));
      var note = el("p", "fieldbook__note", "Copied fair from the real tools by ADVISOR's test suite on " + data.as_of + ", then abridged: long text is cut and lists stop at three. Your agent gets the whole thing.");
      pages.appendChild(note);
      book.classList.remove("is-inked");
      void book.offsetWidth;
      book.classList.add("is-inked");
    }

    book.addEventListener("toggle", function () {
      if (!book.open) return;
      load().then(render, function () {
        pages.textContent = "";
        pages.appendChild(el("p", "fieldbook__empty", "The field book didn't load. It lives at assets/readouts.json."));
      });
    });
    book.hidden = false;

    return {
      show: function (steps) {
        current = steps.map(function (st, i) { return { tool: st.tool, args: st.args, n: i + 2 }; });
        if (book.open && data) render();
      }
    };
  })();

  function renderCard(question, chosen, route, steps, destP) {
    var body = document.getElementById("card-body");
    if (!body) return;
    var frag = document.createDocumentFragment();
    frag.appendChild(el("p", "card__q", "“" + question + "”"));
    var ol = el("ol", "legs");
    function leg(symCls, symText, html) {
      var li = el("li", "leg");
      var s = el("span", "leg__sym" + (symCls ? " " + symCls : ""), symText);
      s.setAttribute("aria-hidden", "true");
      var t = el("span", "leg__text");
      html(t);
      li.appendChild(s); li.appendChild(t); ol.appendChild(li);
    }
    function strong(t, s) { t.appendChild(el("strong", "", s)); }
    function code(t, s) { t.appendChild(el("code", "", s)); }
    function txt(t, s) { t.appendChild(document.createTextNode(s)); }

    leg("leg__sym--start", "", function (t) { strong(t, "Start:"); txt(t, " your app, where your coding agent is working"); });
    leg("", "1", function (t) { strong(t, "ADVISOR"); txt(t, chosen.guessed ? " finds no exact route, so it starts with a walk round the stack" : " takes the question"); });
    steps.forEach(function (st, i) {
      leg("", String(i + 2), function (t) {
        txt(t, st.tool ? "Tool " : "Prompt ");
        code(t, st.tool || st.prompt);
        if (st.args) { txt(t, " with "); code(t, st.args); }
      });
    });
    leg("leg__sym--finish", "", function (t) {
      strong(t, "Finish:"); txt(t, " " + destP.name + (statusOf(destP) ? " (" + statusOf(destP) + ")" : "") + ", " + route.detail);
    });
    frag.appendChild(ol);

    var a = route.answer(question.toLowerCase());
    var box = el("div", "answer");
    box.appendChild(el("p", "answer__label", "Answer, as reference data"));
    box.appendChild(el("p", "answer__text", a.text));
    if (a.list) box.appendChild(a.list);
    box.appendChild(el("p", "answer__src", a.src));
    frag.appendChild(box);

    body.textContent = "";
    body.appendChild(frag);
    fieldbook.show(steps);
    var foot = document.querySelector(".card__foot");
    if (foot) foot.textContent = "Distance: " + steps.length + " tool call" + (steps.length > 1 ? "s" : "") + ". Climb: 0 m. Everything on this route is read-only.";
  }

  var form = document.getElementById("ask-form");
  var input = document.getElementById("ask-input");
  var chips = document.querySelectorAll(".chip-q");
  function setPressed(btn) {
    chips.forEach(function (c) { c.setAttribute("aria-pressed", c === btn ? "true" : "false"); });
  }
  if (form && input) {
    form.addEventListener("submit", function (e) {
      e.preventDefault();
      var q = input.value.trim();
      if (!q) { say("Even advisors need a question. Try one of the suggestions."); input.focus(); return; }
      setPressed(null);
      plot(q);
    });
    chips.forEach(function (c) {
      c.setAttribute("aria-pressed", "false");
      c.addEventListener("click", function () {
        input.value = c.getAttribute("data-q");
        setPressed(c);
        plot(input.value);
      });
    });
    // First route: drawn instantly at load, plotted with motion when the map
    // first scrolls into view.
    plot(input.value, { instant: true });
    if (narrow && narrow.addEventListener) {
      narrow.addEventListener("change", function () { plot(input.value, { instant: true }); });
    }
    if (motion && "IntersectionObserver" in window) {
      var mapSeen = false;
      var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (en) {
          if (en.isIntersecting && !mapSeen) { mapSeen = true; plot(input.value); io.disconnect(); }
        });
      }, { threshold: 0.45 });
      io.observe(map);
    }
  }

  /* --------------------------------------------- 6. reveals, small delights */

  if (motion && "IntersectionObserver" in window) {
    var targets = document.querySelectorAll(".section__head, .legend-sheet, .turn, .dir-box, .signpost, .bounds, .hood__item, .uncharted, .unch li");
    var counters = new Map();
    targets.forEach(function (t) {
      var parent = t.parentElement;
      var n = counters.get(parent) || 0;
      counters.set(parent, n + 1);
      t.style.setProperty("--d", String(n));
      t.setAttribute("data-reveal", "");
    });
    var rio = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (en.isIntersecting) {
          var d = parseInt(en.target.style.getPropertyValue("--d") || "0", 10);
          en.target.style.transitionDelay = Math.min(d, 8) * 60 + "ms";
          en.target.classList.add("is-in");
          rio.unobserve(en.target);
          // Hover springs should not wait on the reveal stagger.
          setTimeout(function () { en.target.style.transitionDelay = ""; }, 900 + d * 60);
        }
      });
    }, { threshold: 0.12, rootMargin: "0px 0px -40px 0px" });
    targets.forEach(function (t) { rio.observe(t); });
  }

  // Click the compass: it spins and still finds north.
  var bezel = document.querySelector(".rose__bezel");
  var mark = document.querySelector(".hero__mark");
  var spins = 0;
  if (mark && bezel) {
    mark.addEventListener("click", function () {
      spins++;
      if (motion) {
        bezel.classList.remove("is-spun");
        bezel.getBoundingClientRect();
        bezel.classList.add("is-spun");
      }
      say(spins < 3 ? "Still north. Your advisor checked." : "Spun " + spins + " times. Still north. Still on PHP 8.4, we hope.");
    });
  }
})();
