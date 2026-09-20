/* StayRent — Avatar renderer
 * Shows the user's photo if set; otherwise a premium gradient avatar
 * with the user's initials plus a role icon badge. Tint varies by role.
 * Conventions: var / plain functions.
 */
(function () {
  "use strict";

  var ROLE_META = {
    student: { cls: "tone-student", icon: "fa-graduation-cap" },
    citizen: { cls: "tone-citizen", icon: "fa-user" },
    owner: { cls: "tone-owner", icon: "fa-building" },
    service_provider: { cls: "tone-provider", icon: "fa-tools" },
    admin: { cls: "tone-admin", icon: "fa-user-shield" },
  };

  function roleMeta(role) {
    return ROLE_META[role] || { cls: "tone-student", icon: "fa-user" };
  }

  function initialsOf(name) {
    var words = String(name || "").trim().split(/\s+/).filter(function (w) { return w.length > 0; });
    if (!words.length) return "?";
    var first = words[0].charAt(0) || "";
    var last = words.length > 1 ? words[words.length - 1].charAt(0) : "";
    return (first + last).toUpperCase() || "?";
  }

  function escapeAttr(val) {
    return String(val == null ? "" : val).replace(/&/g, "&amp;").replace(/"/g, "&quot;").replace(/</g, "&lt;");
  }

  function renderAvatar(user, el, size) {
    if (!el) return null;
    size = size || 44;
    el.style.width = size + "px";
    el.style.height = size + "px";
    el.style.setProperty("--s", size + "px");

    if (user && user.profile_photo) {
      el.className = "avatar avatar-has-photo";
      el.innerHTML = '<img class="avatar-img" src="' + escapeAttr(user.profile_photo) + '" alt="' + escapeAttr(user.full_name || "User") + '">';
    } else {
      var meta = roleMeta(user && user.role);
      el.className = "avatar " + meta.cls;
      el.innerHTML =
        '<span class="avatar-initials">' + initialsOf(user && user.full_name) + "</span>" +
        '<span class="avatar-badge"><i class="fas ' + meta.icon + '"></i></span>';
    }
    return el;
  }

  window.renderAvatar = renderAvatar;
  window.initialsOf = initialsOf;
})();
