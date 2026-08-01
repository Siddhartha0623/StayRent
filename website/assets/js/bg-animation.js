(function () {
  "use strict";

  var CONFIG = {
    globeRadius: 1.4,
    globeParticles: 3000,
    bgParticles: 180,
    connections: 100,
    autoRotateSpeed: 0.0008,
    mouseInfluence: 0.04,
    cityArcHeight: 0.6,
  };

  var container = document.getElementById("hero-canvas");
  if (!container) return;

  var W = container.clientWidth;
  var H = container.clientHeight;

  /* ---- Scene ---- */
  var scene = new THREE.Scene();
  var camera = new THREE.PerspectiveCamera(50, W / H, 0.1, 100);
  camera.position.set(0, 0.3, 3.8);

  var renderer = new THREE.WebGLRenderer({
    alpha: true,
    antialias: true,
    powerPreference: "high-performance",
  });
  renderer.setSize(W, H);
  renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
  renderer.domElement.style.pointerEvents = "none";
  container.appendChild(renderer.domElement);

  /* ---- Helpers ---- */
  function latLngToVec3(lat, lng, radius) {
    var phi = (90 - lat) * (Math.PI / 180);
    var theta = (lng + 180) * (Math.PI / 180);
    return new THREE.Vector3(
      -(radius || CONFIG.globeRadius) * Math.sin(phi) * Math.cos(theta),
      (radius || CONFIG.globeRadius) * Math.cos(phi),
      (radius || CONFIG.globeRadius) * Math.sin(phi) * Math.sin(theta)
    );
  }

  function gaussRandom() {
    var u = 0, v = 0;
    while (u === 0) u = Math.random();
    while (v === 0) v = Math.random();
    return Math.sqrt(-2 * Math.log(u)) * Math.cos(2 * Math.PI * v);
  }

  /* ---- Globe Group ---- */
  var globeGroup = new THREE.Group();
  scene.add(globeGroup);

  /* ---- 1. Globe Particles (India region) ---- */
  function generateGlobe() {
    var positions = [];
    var colors = [];
    var sizes = [];

    var centerLat = 21,
      centerLng = 80;
    var spreadLat = 14,
      spreadLng = 14;

    for (var i = 0; i < CONFIG.globeParticles; i++) {
      var lat = gaussRandom() * spreadLat + centerLat;
      var lng = gaussRandom() * spreadLng + centerLng;
      if (lng > 100 || lng < 60) continue;
      if (lat > 38 || lat < 4) continue;
      var r = CONFIG.globeRadius + (Math.random() - 0.5) * 0.04;
      var v = latLngToVec3(lat, lng, r);
      positions.push(v.x, v.y, v.z);

      var dist = Math.sqrt(
        Math.pow(lat - centerLat, 2) + Math.pow(lng - centerLng, 2)
      );
      var intensity = Math.max(0.15, 1 - dist / 20);
      var c = new THREE.Color();
      if (intensity > 0.7) {
        c.setHSL(0.68, 0.6, 0.5 + intensity * 0.3);
      } else if (intensity > 0.4) {
        c.setHSL(0.62, 0.5, 0.35 + intensity * 0.3);
      } else {
        c.setHSL(0.6, 0.3, 0.2 + intensity * 0.3);
      }
      colors.push(c.r, c.g, c.b);
      sizes.push(0.02 + intensity * 0.04);
    }

    var geom = new THREE.BufferGeometry();
    geom.setAttribute("position", new THREE.Float32BufferAttribute(positions, 3));
    geom.setAttribute("color", new THREE.Float32BufferAttribute(colors, 3));
    geom.setAttribute("size", new THREE.Float32BufferAttribute(sizes, 1));

    var canvas = document.createElement("canvas");
    canvas.width = 32;
    canvas.height = 32;
    var ctx = canvas.getContext("2d");
    var grad = ctx.createRadialGradient(16, 16, 0, 16, 16, 16);
    grad.addColorStop(0, "rgba(255,255,255,1)");
    grad.addColorStop(0.15, "rgba(200,200,255,0.8)");
    grad.addColorStop(0.5, "rgba(150,150,255,0.3)");
    grad.addColorStop(1, "rgba(255,255,255,0)");
    ctx.fillStyle = grad;
    ctx.fillRect(0, 0, 32, 32);
    var tex = new THREE.CanvasTexture(canvas);

    var mat = new THREE.PointsMaterial({
      size: 0.045,
      map: tex,
      blending: THREE.AdditiveBlending,
      depthWrite: false,
      transparent: true,
      vertexColors: true,
      opacity: 0.85,
    });

    var points = new THREE.Points(geom, mat);
    globeGroup.add(points);
    return points;
  }
  var globePts = generateGlobe();

  /* ---- 2. City Markers ---- */
  var cities = [
    { name: "Delhi", lat: 28.6139, lng: 77.209, color: "#22D3EE" },
    { name: "Bengaluru", lat: 12.9716, lng: 77.5946, color: "#4F46E5" },
    { name: "Kolkata", lat: 22.5726, lng: 88.3639, color: "#7C3AED" },
    { name: "Mumbai", lat: 19.076, lng: 72.8777, color: "#22D3EE" },
    { name: "Chennai", lat: 13.0827, lng: 80.2707, color: "#4F46E5" },
    { name: "Hyderabad", lat: 17.385, lng: 78.4867, color: "#7C3AED" },
  ];

  function createCityMarkers() {
    var positions = [];
    var colors = [];
    var sizes = [];

    cities.forEach(function (c) {
      var v = latLngToVec3(c.lat, c.lng, CONFIG.globeRadius + 0.03);
      positions.push(v.x, v.y, v.z);
      var col = new THREE.Color(c.color);
      colors.push(col.r, col.g, col.b);
      sizes.push(0.12);
    });

    var geom = new THREE.BufferGeometry();
    geom.setAttribute("position", new THREE.Float32BufferAttribute(positions, 3));
    geom.setAttribute("color", new THREE.Float32BufferAttribute(colors, 3));
    geom.setAttribute("size", new THREE.Float32BufferAttribute(sizes, 1));

    var canvas = document.createElement("canvas");
    canvas.width = 64;
    canvas.height = 64;
    var ctx = canvas.getContext("2d");
    var grad = ctx.createRadialGradient(32, 32, 0, 32, 32, 32);
    grad.addColorStop(0, "rgba(255,255,255,1)");
    grad.addColorStop(0.1, "rgba(255,255,255,0.9)");
    grad.addColorStop(0.4, "rgba(200,200,255,0.5)");
    grad.addColorStop(1, "rgba(255,255,255,0)");
    ctx.fillStyle = grad;
    ctx.fillRect(0, 0, 64, 64);
    var tex = new THREE.CanvasTexture(canvas);

    var mat = new THREE.PointsMaterial({
      size: 0.14,
      map: tex,
      blending: THREE.AdditiveBlending,
      depthWrite: false,
      transparent: true,
      vertexColors: true,
      opacity: 1,
    });

    var markers = new THREE.Points(geom, mat);
    globeGroup.add(markers);
    return markers;
  }
  createCityMarkers();

  /* ---- 3. City Arcs (glowing paths between cities) ---- */
  function createCityArcs() {
    var arcPairs = [
      [0, 1], [1, 2], [2, 3], [3, 4], [4, 5], [5, 0],
      [0, 3], [1, 4], [2, 5],
    ];

    arcPairs.forEach(function (pair) {
      var a = cities[pair[0]];
      var b = cities[pair[1]];
      var start = latLngToVec3(a.lat, a.lng, CONFIG.globeRadius + 0.02);
      var end = latLngToVec3(b.lat, b.lng, CONFIG.globeRadius + 0.02);
      var mid = new THREE.Vector3().addVectors(start, end).multiplyScalar(0.5);
      var dist = start.distanceTo(end);
      mid.normalize().multiplyScalar(CONFIG.globeRadius + 0.3 + dist * 0.3);

      var curve = new THREE.QuadraticBezierCurve3(start, mid, end);
      var pts = curve.getPoints(32);
      var geom = new THREE.BufferGeometry().setFromPoints(pts);

      var col = new THREE.Color(a.color).lerp(new THREE.Color(b.color), 0.5);
      var mat = new THREE.LineBasicMaterial({
        color: col,
        transparent: true,
        opacity: 0.18 + Math.random() * 0.1,
        blending: THREE.AdditiveBlending,
        depthWrite: false,
      });

      var line = new THREE.Line(geom, mat);
      globeGroup.add(line);
    });
  }
  createCityArcs();

  /* ---- 4. Background Particles with Neural Connections ---- */
  var bgGroup = new THREE.Group();
  scene.add(bgGroup);

  function createBgParticles() {
    var positions = [];
    var colors = [];

    for (var i = 0; i < CONFIG.bgParticles; i++) {
      var theta = Math.random() * Math.PI * 2;
      var phi = Math.acos(2 * Math.random() - 1);
      var r = 2 + Math.random() * 3.5;
      positions.push(
        r * Math.sin(phi) * Math.cos(theta),
        (Math.random() - 0.5) * 3,
        r * Math.sin(phi) * Math.sin(theta)
      );
      var c = new THREE.Color().setHSL(0.65 + Math.random() * 0.1, 0.5, 0.3 + Math.random() * 0.3);
      colors.push(c.r, c.g, c.b);
    }

    var geom = new THREE.BufferGeometry();
    geom.setAttribute("position", new THREE.Float32BufferAttribute(positions, 3));
    geom.setAttribute("color", new THREE.Float32BufferAttribute(colors, 3));

    var mat = new THREE.PointsMaterial({
      size: 0.025,
      transparent: true,
      opacity: 0.5,
      blending: THREE.AdditiveBlending,
      depthWrite: false,
      vertexColors: true,
    });

    var pts = new THREE.Points(geom, mat);
    bgGroup.add(pts);

    /* Neural connections - precompute pairs */
    var posArr = geom.attributes.position.array;
    var pairs = [];
    for (var i = 0; i < CONFIG.connections; i++) {
      var ai = Math.floor(Math.random() * CONFIG.bgParticles);
      var bi = Math.floor(Math.random() * CONFIG.bgParticles);
      if (ai === bi) continue;
      var ax = posArr[ai * 3],
        ay = posArr[ai * 3 + 1],
        az = posArr[ai * 3 + 2];
      var bx = posArr[bi * 3],
        by = posArr[bi * 3 + 1],
        bz = posArr[bi * 3 + 2];
      var dx = ax - bx,
        dy = ay - by,
        dz = az - bz;
      var d = Math.sqrt(dx * dx + dy * dy + dz * dz);
      if (d < 3.5) {
        pairs.push({ ai: ai, bi: bi, maxDist: d });
      }
    }

    if (pairs.length === 0) return;

    var linePositions = [];
    var lineOpacities = [];
    pairs.forEach(function () {
      linePositions.push(0, 0, 0, 0, 0, 0);
      lineOpacities.push(1);
    });

    var lineGeom = new THREE.BufferGeometry();
    lineGeom.setAttribute(
      "position",
      new THREE.Float32BufferAttribute(linePositions, 3)
    );

    var lineMat = new THREE.LineBasicMaterial({
      color: 0x4f46e5,
      transparent: true,
      opacity: 0.08,
      blending: THREE.AdditiveBlending,
      depthWrite: false,
    });

    var lines = new THREE.LineSegments(lineGeom, lineMat);
    bgGroup.add(lines);

    return {
      points: pts,
      lines: lines,
      pairs: pairs,
      positions: posArr,
      lineGeom: lineGeom,
      lineMat: lineMat,
    };
  }

  var bg = createBgParticles();

  /* ---- 5. Subtle floating ring (Three.js) ---- */
  var ringGeom = new THREE.TorusGeometry(1.8, 0.008, 16, 100);
  var ringMat = new THREE.MeshBasicMaterial({
    color: 0x4f46e5,
    transparent: true,
    opacity: 0.04,
    blending: THREE.AdditiveBlending,
    depthWrite: false,
    side: THREE.DoubleSide,
  });
  var ring = new THREE.Mesh(ringGeom, ringMat);
  ring.position.z = -1.5;
  ring.position.y = 0.2;
  ring.rotation.x = Math.PI / 3;
  ring.rotation.z = Math.PI / 4;
  scene.add(ring);

  var ring2 = new THREE.Mesh(
    new THREE.TorusGeometry(2.2, 0.005, 16, 100),
    new THREE.MeshBasicMaterial({
      color: 0x22d3ee,
      transparent: true,
      opacity: 0.03,
      blending: THREE.AdditiveBlending,
      depthWrite: false,
      side: THREE.DoubleSide,
    })
  );
  ring2.position.z = -1.8;
  ring2.position.y = -0.3;
  ring2.rotation.x = Math.PI / 2.5;
  ring2.rotation.z = Math.PI / 3;
  scene.add(ring2);

  /* ---- 6. Mouse Tracking ---- */
  var targetRotX = 0;
  var targetRotY = 0;
  var currentRotX = 0;
  var currentRotY = 0;

  document.addEventListener("mousemove", function (e) {
    var x = (e.clientX / window.innerWidth - 0.5) * 2;
    var y = (e.clientY / window.innerHeight - 0.5) * 2;
    targetRotY = x * 0.3;
    targetRotX = y * -0.15;
  });

  /* ---- 7. Resize ---- */
  function onResize() {
    W = container.clientWidth;
    H = container.clientHeight;
    camera.aspect = W / H;
    camera.updateProjectionMatrix();
    renderer.setSize(W, H);
  }
  window.addEventListener("resize", onResize);

  /* ---- 8. Animation Loop ---- */
  var clock = new THREE.Clock();

  function animate() {
    requestAnimationFrame(animate);
    var t = clock.getElapsedTime();

    /* Auto rotation */
    globeGroup.rotation.y += CONFIG.autoRotateSpeed;

    /* Mouse smooth follow */
    currentRotY += (targetRotY - currentRotY) * CONFIG.mouseInfluence;
    currentRotX += (targetRotX - currentRotX) * CONFIG.mouseInfluence;
    globeGroup.rotation.x += currentRotX * 0.002;
    globeGroup.rotation.z += currentRotY * 0.001;

    /* Globe particles subtle pulse */
    if (globePts && globePts.material) {
      globePts.material.opacity = 0.75 + Math.sin(t * 0.3) * 0.08;
    }

    /* Ring rotations */
    ring.rotation.z += 0.002;
    ring.rotation.x += 0.001;
    ring2.rotation.z -= 0.0015;
    ring2.rotation.y += 0.001;

    /* Neural connections update */
    if (bg && bg.pairs && bg.lineGeom) {
      var pos = bg.lineGeom.attributes.position.array;
      var pPos = bg.positions;
      var pairs = bg.pairs;
      for (var i = 0; i < pairs.length; i++) {
        var pair = pairs[i];
        var ai = pair.ai,
          bi = pair.bi;
        var idx = i * 6;
        pos[idx] = pPos[ai * 3];
        pos[idx + 1] = pPos[ai * 3 + 1];
        pos[idx + 2] = pPos[ai * 3 + 2];
        pos[idx + 3] = pPos[bi * 3];
        pos[idx + 4] = pPos[bi * 3 + 1];
        pos[idx + 5] = pPos[bi * 3 + 2];
      }
      bg.lineGeom.attributes.position.needsUpdate = true;

      /* Pulse opacity */
      bg.lineMat.opacity = 0.04 + Math.sin(t * 0.5 + Math.sin(t * 0.2)) * 0.03 + 0.03;
    }

    renderer.render(scene, camera);
  }

  animate();

  /* ---- Cleanup ---- */
  window.addEventListener("beforeunload", function () {
    renderer.dispose();
  });
})();
