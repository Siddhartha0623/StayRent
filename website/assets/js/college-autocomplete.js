/**
 * StayRent College Autocomplete
 *
 * Google Places-style College/University field used on registration and the
 * profile editor. When GOOGLE_MAPS_API_KEY is configured (injected into the
 * page via window.STAYRENT_KEYS.googleMaps) suggestions come from the
 * Places API (New) — importLibrary("places") + AutocompleteSuggestion + Place
 * details — and carry a place_id, coordinates, address and city/state/country.
 * Without a key (or if Places fails) it falls back to a bundled offline list.
 * The field always stays optional and nothing else on the page is touched.
 *
 * Usage:
 *   StayRentCollege.init({
 *     input:    <input element>,
 *     wrap:     <position:relative container element>,
 *     suggest:  <dropdown container element>,
 *     mapsLink: <a element shown when a place is selected>,
 *     hidden:   { placeId, lat, lng, address, city, state, country },
 *     onSelect: function(selection|null){}
 *   });
 */
(function (window, document) {
  "use strict";

  var OFFLINE_COLLEGES = [
    "Brainware University", "Christ University, Bangalore", "St. Xavier's College, Mumbai",
    "Delhi University", "IIT Bombay", "IIT Delhi", "IIT Kharagpur", "IIT Madras",
    "IIT Kanpur", "BITS Pilani", "NIT Trichy", "NIT Surathkal", "Anna University, Chennai",
    "Jadavpur University", "University of Calcutta", "Presidency University Kolkata", "Loyola College, Chennai",
    "Madras Christian College", "St. Stephen's College, Delhi", "Fergusson College, Pune",
    "Symbiosis International University", "Manipal Institute of Technology", "VIT Vellore",
    "SRM University", "Amity University", "Lovely Professional University", "Jain University, Bangalore",
    "PES University, Bangalore", "RV College of Engineering, Bangalore", "BMS College of Engineering",
    "MS Ramaiah Institute of Technology", "Narsee Monjee College", "St. Joseph's College, Bangalore",
    "Mount Carmel College, Bangalore", "IIIT Hyderabad", "IIIT Bangalore", "IIM Bangalore",
    "NMIMS Mumbai", "Thapar Institute", "Karunya University",
  ];

  var API_KEY = (window.STAYRENT_KEYS && window.STAYRENT_KEYS.googleMaps) || "";

  var mapsLoaded = false;
  var mapsLoading = false;
  var sessionToken = null;
  var cachePrefix = "stayrent_colleges:";
  var placesLib = null;
  var placesLibPromise = null;

  function qa(sel, root) {
    return Array.prototype.slice.call((root || document).querySelectorAll(sel));
  }

  function esc(s) {
    return String(s == null ? "" : s)
      .replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
  }

  /* Places API (New): autocomplete session tokens are opaque strings that the
   * caller generates (legacy AutocompleteSessionToken is deprecated). One token
   * per page session, shared across the autocomplete + details sequence. */
  function getSessionToken() {
    if (!sessionToken) {
      sessionToken = "st_" + Date.now().toString(36) + "_" + Math.random().toString(36).slice(2, 10);
    }
    return sessionToken;
  }

  /* Lazy-load the Maps JS API. Places loads on demand via importLibrary() —
   * the legacy `libraries=places` bootstrap is deprecated for new customers. */
  function loadPlacesAPI(done) {
    if (mapsLoaded) { done(); return; }
    if (mapsLoading) {
      var iv = setInterval(function () {
        if (mapsLoaded) { clearInterval(iv); done(); }
      }, 80);
      return;
    }
    mapsLoading = true;

    var timedOut = false;
    window.__stayrentMapsReady = function () {
      mapsLoaded = true;
      done();
    };
    var timer = setTimeout(function () {
      if (!mapsLoaded) { timedOut = true; mapsLoading = false; done(); }
    }, 8000);

    var s = document.createElement("script");
    s.src = "https://maps.googleapis.com/maps/api/js?key=" + encodeURIComponent(API_KEY) +
            "&loading=async&callback=__stayrentMapsReady";
    s.async = true;
    s.defer = true;
    s.onerror = function () {
      if (timedOut) return;
      clearTimeout(timer);
      mapsLoading = false;
      done();
    };
    document.head.appendChild(s);
  }

  /* Resolve the Places (New) library exactly once. Resolves null on failure so
   * callers fall back to the offline list. */
  function importPlaces() {
    if (placesLib) return Promise.resolve(placesLib);
    if (placesLibPromise) return placesLibPromise;
    placesLibPromise = new Promise(function (resolve) {
      loadPlacesAPI(function () {
        if (!window.google || !google.maps || !google.maps.importLibrary) { resolve(null); return; }
        google.maps.importLibrary("places").then(function (lib) {
          placesLib = lib;
          resolve(lib);
        }).catch(function () { resolve(null); });
      });
    });
    return placesLibPromise;
  }

  function cacheGet(query) {
    try {
      var raw = sessionStorage.getItem(cachePrefix + query.toLowerCase());
      return raw ? JSON.parse(raw) : null;
    } catch (e) { return null; }
  }

  function cacheSet(query, list) {
    try { sessionStorage.setItem(cachePrefix + query.toLowerCase(), JSON.stringify(list)); } catch (e) { /* ignore */ }
  }

  function splitLocal(name) {
    var parts = String(name).split(",");
    if (parts.length > 1) return { main: parts[0].trim(), sub: parts.slice(1).join(",").trim() };
    return { main: String(name).trim(), sub: "" };
  }

  function parseAddressComponents(comps) {
    var out = { city: "", state: "", country: "" };
    for (var i = 0; i < (comps || []).length; i++) {
      var c = comps[i];
      // Legacy Places: long_name. Places (New): longText.
      var longName = c.long_name != null ? c.long_name : c.longText;
      var types = c.types || [];
      if (!out.city && (types.indexOf("locality") !== -1 || types.indexOf("postal_town") !== -1 ||
                        types.indexOf("sublocality_level_1") !== -1)) {
        out.city = longName;
      } else if (!out.state && types.indexOf("administrative_area_level_1") !== -1) {
        out.state = longName;
      } else if (!out.country && types.indexOf("country") !== -1) {
        out.country = longName;
      }
    }
    return out;
  }

  function highlight(text, qStr) {
    var t = String(text || "");
    var q = String(qStr || "").toLowerCase();
    var i = t.toLowerCase().indexOf(q);
    if (i === -1 || !q) return esc(t);
    return esc(t.slice(0, i)) + "<b>" + esc(t.slice(i, i + q.length)) + "</b>" + esc(t.slice(i + q.length));
  }

  function init(opts) {
    var input = opts.input;
    var wrap = opts.wrap;
    var suggest = opts.suggest;
    var mapsLink = opts.mapsLink;
    var hidden = opts.hidden || {};
    var onSelect = opts.onSelect || null;

    var idx = -1;
    var lastQuery = "";
    var chosenName = "";

    function hiddenVal(k) { return hidden[k] ? String(hidden[k].value || "").trim() : ""; }
    function setHidden(k, v) {
      if (!hidden[k]) return;
      hidden[k].value = v == null ? "" : String(v);
    }
    function clearHidden() {
      for (var k in hidden) {
        if (Object.prototype.hasOwnProperty.call(hidden, k)) setHidden(k, "");
      }
    }

    function selection() {
      var placeId = hiddenVal("placeId");
      if (!placeId) return null;
      return {
        placeId: placeId,
        name: input.value.trim(),
        latitude: parseFloat(hiddenVal("lat")) || null,
        longitude: parseFloat(hiddenVal("lng")) || null,
        address: hiddenVal("address") || null,
        city: hiddenVal("city") || null,
        state: hiddenVal("state") || null,
        country: hiddenVal("country") || null,
      };
    }

    function mapsHref() {
      var lat = parseFloat(hiddenVal("lat"));
      var lng = parseFloat(hiddenVal("lng"));
      if (!isNaN(lat) && !isNaN(lng)) {
        return "https://www.google.com/maps/search/?api=1&query=" + lat + "," + lng;
      }
      var pid = hiddenVal("placeId");
      if (pid) return "https://www.google.com/maps/search/?api=1&query_place_id=" + encodeURIComponent(pid);
      return "#";
    }

    function refreshMapsLink() {
      if (!mapsLink) return;
      if (hiddenVal("placeId") || hiddenVal("lat")) {
        mapsLink.href = mapsHref();
        mapsLink.style.display = "inline-flex";
      } else {
        mapsLink.style.display = "none";
      }
    }

    function close() {
      if (suggest) suggest.classList.remove("open");
      idx = -1;
    }

    function hover(items) {
      for (var i = 0; i < items.length; i++) items[i].classList.toggle("hover", i === idx);
    }

    function notify(value) {
      if (onSelect) onSelect(value);
    }

    function applyRemoteDetails(placeId, data, place) {
      // Handles both Places (New) Place objects and the legacy shape.
      var comps = place.addressComponents || place.address_components || [];
      var addr = parseAddressComponents(comps);

      var loc = place.location || (place.geometry && place.geometry.location) || null;
      var lat = null, lng = null;
      if (loc && typeof loc.lat === "function") { lat = loc.lat(); lng = loc.lng(); }
      else if (loc && typeof loc.lat === "number") { lat = loc.lat; lng = loc.lng; }
      else if (place.latitude != null && place.longitude != null) { lat = place.latitude; lng = place.longitude; }

      var name = (place.displayName && place.displayName.text) || place.name || data.name;
      var fullAddr = place.formattedAddress || place.formatted_address || data.address || "";

      input.value = name;
      setHidden("placeId", placeId);
      setHidden("lat", lat == null ? "" : lat);
      setHidden("lng", lng == null ? "" : lng);
      setHidden("address", fullAddr);
      setHidden("city", addr.city || data.city || "");
      setHidden("state", addr.state || data.state || "");
      setHidden("country", addr.country || data.country || "");
      chosenName = input.value;
      refreshMapsLink();
      close();
      notify(selection());
    }

    function pick(data) {
      if (data.local) {
        input.value = data.name;
        clearHidden();
        chosenName = data.name;
        refreshMapsLink();
        close();
        notify({ name: data.name, placeId: "", latitude: null, longitude: null,
                 address: null, city: null, state: null, country: null });
        return;
      }

      if (data.latitude != null && data.longitude != null) {
        applyRemoteDetails(data.placeId, data, data);
        return;
      }

      importPlaces().then(function (lib) {
        if (!lib || !lib.Place || !data.placeId) {
          input.value = data.name;
          clearHidden();
          chosenName = data.name;
          refreshMapsLink();
          close();
          return;
        }
        var place = new lib.Place({ id: data.placeId });
        place.fetchFields({
          fields: ["id", "displayName", "formattedAddress", "location", "addressComponents"],
        }).then(function () {
          applyRemoteDetails(data.placeId, data, place);
        }).catch(function () {
          input.value = data.name;
          clearHidden();
          chosenName = data.name;
          refreshMapsLink();
          close();
        });
      });
    }

    function itemRow(data) {
      var div = document.createElement("div");
      div.className = "cg-item";
      div.setAttribute("role", "option");
      div._data = data;
      var html = '<span class="cg-ic"><i class="fas fa-graduation-cap"></i></span>';
      html += '<span class="cg-txt">' + highlight(data.main, lastQuery) +
              (data.sub ? '<span class="cg-sub">' + esc(data.sub) + "</span>" : "") + "</span>";
      div.innerHTML = html;
      div.addEventListener("mousedown", function (ev) {
        ev.preventDefault();
        pick(data);
      });
      return div;
    }

    function renderLocal(filter) {
      var f = (filter || "").toLowerCase();
      var matches = [];
      for (var i = 0; i < OFFLINE_COLLEGES.length; i++) {
        if (!f || OFFLINE_COLLEGES[i].toLowerCase().indexOf(f) !== -1) matches.push(OFFLINE_COLLEGES[i]);
      }
      suggest.innerHTML = "";
      if (!matches.length) {
        suggest.innerHTML = '<div class="cg-empty">No colleges found. Keep typing or clear the field.</div>';
        suggest.classList.add("open");
        idx = -1;
        return;
      }
      for (var j = 0; j < matches.length && j < 8; j++) {
        var p = splitLocal(matches[j]);
        suggest.appendChild(itemRow({ local: true, name: matches[j], main: p.main, sub: p.sub }));
      }
      suggest.classList.add("open");
      idx = -1;
    }

    function renderRemote(list) {
      suggest.innerHTML = "";
      for (var j = 0; j < list.length; j++) {
        suggest.appendChild(itemRow({
          placeId: list[j].placeId,
          name: list[j].main + (list[j].sub ? ", " + list[j].sub : ""),
          main: list[j].main,
          sub: list[j].sub,
        }));
      }
      var pow = document.createElement("div");
      pow.className = "cg-powered";
      pow.innerHTML = "Powered by Google";
      suggest.appendChild(pow);
      suggest.classList.add("open");
      idx = -1;
    }

    function searchRemote(filter) {
      suggest.innerHTML = '<div class="cg-empty"><span class="cg-spin"><i class="fas fa-circle-notch fa-spin"></i></span> Searching colleges&hellip;</div>';
      suggest.classList.add("open");

      var cached = cacheGet(filter);
      if (cached && cached.length) { renderRemote(cached); return; }

      importPlaces().then(function (lib) {
        if (!lib || !lib.AutocompleteSuggestion) { renderLocal(filter); return; }

        lib.AutocompleteSuggestion.fetchAutocompleteSuggestions({
          input: filter,
          includedPrimaryTypes: ["university"],
          includedRegionCodes: ["in"],
          language: "en",
          sessionToken: getSessionToken(),
        }).then(function (out) {
          var preds = (out && out.suggestions) || [];
          var slim = preds.slice(0, 8).map(function (s) {
            var p = s.placePrediction || {};
            var sub = "";
            if (p.structuredFormat && p.structuredFormat.secondaryText && p.structuredFormat.secondaryText.text) {
              sub = p.structuredFormat.secondaryText.text;
            }
            return {
              placeId: p.placeId,
              main: (p.text && p.text.text) || "",
              sub: sub,
            };
          }).filter(function (x) { return x.main; });

          if (!slim.length) { renderLocal(filter); return; }
          cacheSet(filter, slim);
          renderRemote(slim);
        }).catch(function () {
          renderLocal(filter);
        });
      });
    }

    function search(filter) {
      var f = String(filter || "").trim();
      lastQuery = f;
      if (!f) { close(); return; }
      if (API_KEY) {
        searchRemote(f);
      } else {
        renderLocal(f);
      }
    }

    function onInputValueChanged() {
      var v = input.value.trim();
      if (v !== chosenName) {
        clearHidden();
        chosenName = "";
        refreshMapsLink();
      }
    }

    if (input) {
      input.addEventListener("input", function () {
        onInputValueChanged();
        search(input.value);
      });
      input.addEventListener("focus", function () {
        if (input.value.trim()) search(input.value);
      });
      input.addEventListener("keydown", function (e) {
        var items = qa(".cg-item", suggest);
        if (e.key === "ArrowDown" && items.length) { e.preventDefault(); idx = Math.min(idx + 1, items.length - 1); hover(items); }
        else if (e.key === "ArrowUp" && items.length) { e.preventDefault(); idx = Math.max(idx - 1, 0); hover(items); }
        else if (e.key === "Enter") {
          if (idx >= 0 && items[idx]) { e.preventDefault(); pick(items[idx]._data); }
        }
        else if (e.key === "Escape") { close(); }
      });
      if (wrap) {
        document.addEventListener("mousedown", function (e) {
          if (!wrap.contains(e.target)) close();
        });
      }
    }

    refreshMapsLink();

    return {
      refresh: refreshMapsLink,
      clear: function () { clearHidden(); chosenName = ""; refreshMapsLink(); notify(null); },
      selection: selection,
    };
  }

  window.StayRentCollege = { init: init };
})(window, document);
