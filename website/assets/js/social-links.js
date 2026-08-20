/**
 * StayRent — Dynamic Social Links + Contact Email
 * Fetches configured social media URLs and contact email from the public API
 * and populates #footerSocial, #pageSocialLinks, and #contactSocialLinks.
 * Social icons (facebook, instagram, youtube, linkedin, twitter) only — email is handled separately.
 */
(function () {
  var SOCIAL_ICONS = {
    facebook:  'fa-facebook-f',
    instagram: 'fa-instagram',
    youtube:   'fa-youtube',
    linkedin:  'fa-linkedin-in',
    twitter:   'fa-x-twitter'
  };

  var LABELS = {
    facebook:  'Facebook',
    instagram: 'Instagram',
    youtube:   'YouTube',
    linkedin:  'LinkedIn',
    twitter:   'Twitter / X',
    email:     'Email Us'
  };

  var EMAIL_ICON = 'fa-envelope';

  function buildSocialLinks(data) {
    var frag = document.createDocumentFragment();
    var keys = Object.keys(data);
    for (var i = 0; i < keys.length; i++) {
      var platform = keys[i];
      var value = data[platform];
      if (platform === 'email') continue;
      if (!value || !SOCIAL_ICONS[platform]) continue;

      var a = document.createElement('a');
      a.href = value;
      a.target = '_blank';
      a.rel = 'noopener noreferrer';
      a.setAttribute('aria-label', LABELS[platform] || platform);

      var i_el = document.createElement('i');
      i_el.className = 'fab ' + SOCIAL_ICONS[platform];
      a.appendChild(i_el);
      frag.appendChild(a);
    }
    return frag;
  }

  function buildEmailLink(data) {
    if (!data.email) return null;
    var a = document.createElement('a');
    a.href = 'mailto:' + data.email;
    a.setAttribute('aria-label', LABELS.email || 'Email Us');
    var i_el = document.createElement('i');
    i_el.className = 'fas ' + EMAIL_ICON;
    a.appendChild(i_el);
    return a;
  }

  function populate(data) {
    var socialFrag = buildSocialLinks(data);

    var footer = document.getElementById('footerSocial');
    if (footer) {
      footer.innerHTML = '';
      footer.appendChild(socialFrag.cloneNode(true));
    }

    var page = document.getElementById('pageSocialLinks');
    if (page) {
      page.innerHTML = '';
      page.appendChild(socialFrag.cloneNode(true));
    }

    var contact = document.getElementById('contactSocialLinks');
    if (contact) {
      contact.innerHTML = '';
      contact.appendChild(socialFrag.cloneNode(true));
      var emailLink = buildEmailLink(data);
      if (emailLink) {
        contact.appendChild(emailLink);
      }
    }
  }

  document.addEventListener('DOMContentLoaded', function () {
    var ts = new Date().getTime();
    fetch('/api/public/social-links.php?_=' + ts)
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.success && res.data) {
          populate(res.data);
        }
      })
      .catch(function (err) {
        console.error('[StayRent] Failed to load social links:', err);
      });
  });
})();
