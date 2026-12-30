/* EVAS DESIGNS - homepage interactions (colonelz-format theme)
   Hero slideshow, counters, curtain manifesto, pinned showcase,
   process tabs, reveals. GSAP + ScrollTrigger + Lenis via CDN. */
(function () {
  "use strict";

  var reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  /* ---------- Smooth scroll (Lenis), like the reference site ---------- */
  if (!reduceMotion && typeof Lenis === "function") {
    var lenis = new Lenis();
    document.documentElement.style.scrollBehavior = "auto";
    function raf(time) {
      lenis.raf(time);
      requestAnimationFrame(raf);
    }
    requestAnimationFrame(raf);
  }

  /* ---------- Hero slideshow ---------- */
  var slides = Array.prototype.slice.call(document.querySelectorAll(".cz-hero-slide"));
  var thumbs = Array.prototype.slice.call(document.querySelectorAll(".cz-hero-thumb"));
  var current = 0;
  var heroTimer = null;
  var CYCLE = 4600;

  function showSlide(i) {
    current = (i + slides.length) % slides.length;
    slides.forEach(function (s, n) { s.classList.toggle("is-active", n === current); });
    thumbs.forEach(function (t, n) {
      t.classList.remove("is-active");
      if (n === current) {
        /* restart progress animation */
        var prog = t.querySelector(".cz-prog");
        if (prog) { prog.style.animation = "none"; void prog.offsetWidth; prog.style.animation = ""; }
        t.classList.add("is-active");
      }
    });
  }

  function startHero() {
    stopHero();
    if (reduceMotion) return;
    heroTimer = setInterval(function () { showSlide(current + 1); }, CYCLE);
  }
  function stopHero() { if (heroTimer) { clearInterval(heroTimer); heroTimer = null; } }

  if (slides.length > 1) {
    thumbs.forEach(function (t, n) {
      t.addEventListener("click", function () { showSlide(n); startHero(); });
    });
    document.addEventListener("visibilitychange", function () {
      if (document.hidden) stopHero(); else startHero();
    });
    startHero();
  }

  /* ---------- Reveal on scroll ---------- */
  var revealEls = document.querySelectorAll(".cz-reveal");
  if ("IntersectionObserver" in window && revealEls.length) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) {
        if (e.isIntersecting) { e.target.classList.add("in"); io.unobserve(e.target); }
      });
    }, { threshold: 0.15, rootMargin: "0px 0px -5% 0px" });
    revealEls.forEach(function (el) { io.observe(el); });
  } else {
    revealEls.forEach(function (el) { el.classList.add("in"); });
  }

  /* ---------- Counters ---------- */
  var counters = document.querySelectorAll(".cz-count");
  if (counters.length) {
    var cio = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) {
        if (!e.isIntersecting) return;
        cio.unobserve(e.target);
        var target = parseInt(e.target.getAttribute("data-count"), 10) || 0;
        if (reduceMotion) { e.target.textContent = target; return; }
        var start = null, dur = 1800;
        function tick(ts) {
          if (!start) start = ts;
          var k = Math.min((ts - start) / dur, 1);
          var eased = 1 - Math.pow(1 - k, 3);
          e.target.textContent = Math.round(target * eased);
          if (k < 1) requestAnimationFrame(tick);
        }
        requestAnimationFrame(tick);
      });
    }, { threshold: 0.4 });
    counters.forEach(function (c) { cio.observe(c); });
  }

  /* ---------- Process: exclusive accordion ---------- */
  var procImg = document.getElementById("cz-process-img");
  var steps = Array.prototype.slice.call(document.querySelectorAll(".cz-step"));
  var stepTexts = Array.prototype.slice.call(document.querySelectorAll(".cz-step-text"));
  if (procImg && steps.length) {
    steps.forEach(function (btn) {
      btn.addEventListener("click", function () {
        steps.forEach(function (b) { b.classList.remove("is-active"); });
        stepTexts.forEach(function (t) { t.classList.remove("open"); });
        btn.classList.add("is-active");
        var panel = btn.nextElementSibling;
        if (panel && panel.classList.contains("cz-step-text")) panel.classList.add("open");
        var src = btn.getAttribute("data-img");
        if (src && procImg.getAttribute("src") !== src) {
          procImg.style.opacity = "0";
          setTimeout(function () {
            procImg.src = src;
            procImg.onload = function () { procImg.style.opacity = "1"; };
          }, 180);
        }
      });
    });
    procImg.style.transition = "opacity 0.35s ease";
  }

  /* ---------- GSAP: pinned showcase + parallax ---------- */
  if (!reduceMotion && typeof gsap !== "undefined" && typeof ScrollTrigger !== "undefined") {
    gsap.registerPlugin(ScrollTrigger);

    /* Pinned horizontal showcase */
    var track = document.querySelector(".cz-showcase-track");
    var panels = gsap.utils.toArray(".cz-panel");
    var curEl = document.querySelector(".cz-showcase-counter .cz-cur");
    if (track && panels.length > 1 && window.innerWidth > 760) {
      gsap.to(track, {
        xPercent: -100 * (panels.length - 1),
        ease: "none",
        scrollTrigger: {
          trigger: ".cz-showcase",
          start: "top top",
          end: "+=" + (panels.length - 1) * 100 + "%",
          scrub: true,
          pin: true,
          onUpdate: function (self) {
            if (curEl) {
              var idx = Math.min(panels.length, Math.floor(self.progress * panels.length) + 1);
              curEl.textContent = ("0" + idx).slice(-2);
            }
          }
        }
      });
      /* inner parallax on panel images */
      panels.forEach(function (panel) {
        var img = panel.querySelector("img");
        if (img) {
          gsap.fromTo(img, { yPercent: -6 }, {
            yPercent: 6,
            ease: "none",
            scrollTrigger: { trigger: ".cz-showcase", start: "top top", end: "+=" + (panels.length - 1) * 100 + "%", scrub: true }
          });
        }
      });
    }
    /* On small screens the panels stack vertically via CSS (no JS needed). */
  }
  /* ---------- Horizontal strips: dotted pagination (services + guides) ---------- */
  function bindStrip(gridSel, dotsSel, cardSel) {
  var svcGrid = document.querySelector(gridSel);
  var svcDots = Array.prototype.slice.call(document.querySelectorAll(".cz-service-dots button"));
  if (svcGrid && svcDots.length) {
    var svcCards = Array.prototype.slice.call(svcGrid.querySelectorAll(".cz-service-card"));
    function syncDots() {
      var center = svcGrid.scrollLeft + svcGrid.clientWidth / 2;
      var best = 0, bestDist = Infinity;
      svcCards.forEach(function (c, i) {
        var cCenter = c.offsetLeft + c.offsetWidth / 2;
        var d = Math.abs(cCenter - center);
        if (d < bestDist) { bestDist = d; best = i; }
      });
      svcDots.forEach(function (d, i) { d.classList.toggle("is-active", i === best); });
    }
    var svcTick = false;
    svcGrid.addEventListener("scroll", function () {
      if (svcTick) return;
      svcTick = true;
      requestAnimationFrame(function () { syncDots(); svcTick = false; });
    }, { passive: true });
    svcDots.forEach(function (d, i) {
      d.addEventListener("click", function () {
        var c = svcCards[i];
        if (c) svcGrid.scrollTo({ left: c.offsetLeft - (svcGrid.clientWidth - c.offsetWidth) / 2, behavior: "smooth" });
      });
    });
    syncDots();
  }
  }
  bindStrip(".cz-service-grid", ".cz-service-dots", ".cz-service-card");
  bindStrip(".cz-insight-row", ".cz-insight-dots", ".cz-insight");
})();
