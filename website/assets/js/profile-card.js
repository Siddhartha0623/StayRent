/* StayRent — "Complete Your Profile" card
 * Renders into any element with class .profile-card-host when a user is
 * logged in. Reads auth from localStorage, fetches /api/users/completion.php.
 * Conventions: var / plain functions.
 */
(function () {
  "use strict";

  function q(s, p) { return (p || document).querySelector(s); }
  function qa(s, p) { return (p || document).querySelectorAll(s); }

  function showToast(message, type) {
    type = type || "info";
    var c = q("#toastContainer");
    if (!c) { c = document.createElement("div"); c.className = "toast-container"; c.id = "toastContainer"; document.body.appendChild(c); }
    var icons = { success: "fa-check-circle", error: "fa-exclamation-circle", info: "fa-info-circle" };
    var el = document.createElement("div");
    el.className = "toast toast-" + type;
    el.innerHTML = '<i class="fas ' + (icons[type] || icons.info) + '"></i> ' + message;
    c.appendChild(el);
    requestAnimationFrame(function () { el.classList.add("show"); });
    setTimeout(function () { el.classList.remove("show"); setTimeout(function () { el.remove(); }, 400); }, 3500);
  }

  function renderCard(host, data) {
    var pct = data.progress;
    var total = data.missing.length + data.completed.length;
    var html = "";

    html += '<div class="profile-completion">';
    html +=   '<button type="button" class="pc-close" aria-label="Dismiss"><i class="fas fa-xmark"></i></button>';
    html +=   '<div class="pc-top">';
    html +=     '<span class="pc-ico"><i class="fas fa-user-check"></i></span>';
    html +=     '<div class="pc-head">';
    html +=       '<h4>Complete Your Profile</h4>';
    html +=       '<p>Progress: <b>' + pct + '%</b></p>';
    html +=     '</div>';
    html +=   '</div>';

    html +=   '<div class="pc-bar"><span style="width:' + Math.max(pct, 4) + '%"></span></div>';
    html +=   '<p class="pc-done-line">' + data.completed.length + " of " + total + " completed</p>";

    if (data.missing.length) {
      html += '<p class="pc-missing-label"><b>Missing:</b></p>';
      html += '<ul class="pc-list">';
      for (var i = 0; i < data.missing.length; i++) {
        var m = data.missing[i];
        html += '<li><span class="pc-box"><i class="fas fa-plus"></i></span><span>' + m.label + "</span></li>";
      }
      html += "</ul>";
    } else {
      html += '<p class="pc-all">🎉 Profile complete! You\'re all set.</p>';
    }

    html +=   '<a href="/profile.php" class="pc-cta"><i class="fas fa-user-pen"></i> Edit Profile</a>';
    html += "</div>";

    host.innerHTML = html;
    host.classList.add("pc-open");

    var close = q(".pc-close", host);
    if (close) close.addEventListener("click", function () { host.classList.remove("pc-open"); });
  }

  function initProfileCard() {
    var hosts = qa(".profile-card-host");
    if (!hosts.length) return;

    var token = localStorage.getItem("stayrent_token");
    var userRaw = localStorage.getItem("stayrent_user");
    if (!token || !userRaw) return; // hosts stay hidden via CSS

    fetch("/api/users/completion.php", {
      headers: { Authorization: "Bearer " + token },
    })
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, body: d }; }); })
      .then(function (res) {
        if (res.body.success) {
          for (var i = 0; i < hosts.length; i++) renderCard(hosts[i], res.body.data);
        } else if (res.status === 401) {
          localStorage.removeItem("stayrent_token");
          localStorage.removeItem("stayrent_user");
        }
      })
      .catch(function () { /* silent */ });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", initProfileCard);
  } else {
    initProfileCard();
  }

  window.initProfileCard = initProfileCard;
})();
