/* StayRent — Lightweight premium background
 * Canvas 2D: 20-ish small particles with subtle constellation lines,
 * slow drift, gentle twinkle. No Three.js, GPU-light, pauses when hidden.
 * Conventions: var / plain functions.
 */
(function () {
  "use strict";

  var container = document.getElementById("hero-canvas");
  if (!container || !window.requestAnimationFrame) return;
  if (window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;

  var canvas = document.createElement("canvas");
  container.appendChild(canvas);
  var ctx = canvas.getContext("2d");
  if (!ctx) return;

  var W = 0, H = 0, DPR = 1;
  var particles = [];
  var rafId = null;
  var running = true;

  var PARTICLE_COUNT = 22;
  var LINK_DIST = 150;
  var COLORS = ["79,70,229", "124,58,237", "45,212,191"];

  function rand(a, b) { return a + Math.random() * (b - a); }

  function resize() {
    W = container.clientWidth;
    H = container.clientHeight;
    DPR = Math.min(window.devicePixelRatio || 1, 2);
    canvas.width = Math.max(1, Math.round(W * DPR));
    canvas.height = Math.max(1, Math.round(H * DPR));
    canvas.style.width = W + "px";
    canvas.style.height = H + "px";
    ctx.setTransform(DPR, 0, 0, DPR, 0, 0);
  }

  function build() {
    particles = [];
    for (var i = 0; i < PARTICLE_COUNT; i++) {
      particles.push({
        x: rand(0, W),
        y: rand(0, H),
        r: rand(0.8, 2.2),
        vx: rand(-0.14, 0.14),
        vy: rand(-0.12, 0.12),
        c: COLORS[Math.floor(Math.random() * COLORS.length)],
        tw: rand(0, Math.PI * 2),
        ts: rand(0.4, 1.2)
      });
    }
  }

  function step() {
    for (var i = 0; i < particles.length; i++) {
      var p = particles[i];
      p.x += p.vx;
      p.y += p.vy;
      p.tw += p.ts * 0.02;
      if (p.x < -20) p.x = W + 20;
      if (p.x > W + 20) p.x = -20;
      if (p.y < -20) p.y = H + 20;
      if (p.y > H + 20) p.y = -20;
    }
  }

  function draw() {
    ctx.clearRect(0, 0, W, H);

    /* Constellation lines between close particles */
    var i, j;
    for (i = 0; i < particles.length; i++) {
      for (j = i + 1; j < particles.length; j++) {
        var a = particles[i], b = particles[j];
        var dx = a.x - b.x, dy = a.y - b.y;
        var d = dx * dx + dy * dy;
        if (d < LINK_DIST * LINK_DIST) {
          var o = (1 - Math.sqrt(d) / LINK_DIST) * 0.055;
          ctx.strokeStyle = "rgba(129,140,248," + o.toFixed(3) + ")";
          ctx.lineWidth = 1;
          ctx.beginPath();
          ctx.moveTo(a.x, a.y);
          ctx.lineTo(b.x, b.y);
          ctx.stroke();
        }
      }
    }

    /* Small twinkling particles */
    for (i = 0; i < particles.length; i++) {
      var p = particles[i];
      var alpha = 0.3 + 0.35 * (0.5 + 0.5 * Math.sin(p.tw));
      ctx.fillStyle = "rgba(" + p.c + "," + alpha.toFixed(3) + ")";
      ctx.beginPath();
      ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
      ctx.fill();
    }
  }

  function tick() {
    if (!running) return;
    step();
    draw();
    rafId = requestAnimationFrame(tick);
  }

  function onVisibility() {
    if (document.hidden) {
      running = false;
      if (rafId) { cancelAnimationFrame(rafId); rafId = null; }
    } else {
      running = true;
      if (!rafId) rafId = requestAnimationFrame(tick);
    }
  }

  var resizePending = false;
  function onResize() {
    resize();
    build();
  }
  window.addEventListener("resize", function () {
    if (resizePending) return;
    resizePending = true;
    requestAnimationFrame(function () {
      resizePending = false;
      onResize();
    });
  }, { passive: true });

  document.addEventListener("visibilitychange", onVisibility);

  resize();
  build();
  tick();
})();
