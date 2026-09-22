<?php require_once __DIR__ . '/../api/helpers/env.php'; if (!defined('GOOGLE_MAPS_BROWSER_KEY')) define('GOOGLE_MAPS_BROWSER_KEY', env('GOOGLE_MAPS_BROWSER_KEY', '')); ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Profile — StayRent</title>
  <meta name="description" content="Complete your StayRent profile, upload a profile photo and unlock all features.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.css">
  <script>document.documentElement.setAttribute('data-theme','dark');</script>
  <link rel="stylesheet" href="/assets/css/premium.css?v=26">
  <link rel="stylesheet" href="/assets/css/page.css?v=1">
  <link rel="stylesheet" href="/assets/css/profile.css?v=1">
  <link rel="stylesheet" href="/assets/css/college.css?v=1">
  <script>window.STAYRENT_KEYS = { googleMaps: <?php echo json_encode(GOOGLE_MAPS_BROWSER_KEY); ?> };</script>
</head>
<body>

  <nav class="navbar" id="navbar">
    <div class="nav-inner">
      <a href="/" class="nav-brand">
        <span class="nav-icon"><i class="fas fa-house-chimney"></i></span>
        <span>Stay<span class="brand-accent">Rent</span></span>
      </a>
      <ul class="nav-links">
        <li><a href="/" data-home>Home</a></li>
        <li><a href="/" data-rentals>Rentals</a></li>
        <li><a href="#" data-modal="search">Search Properties</a></li>
        <li><a href="/services.php">Services</a></li>
      </ul>
      <div class="nav-actions">
        <a href="#" class="btn-glass btn-sm" data-modal="login">Sign In</a>
        <a href="/register.php" class="btn-primary btn-sm">Get Started</a>
      </div>
    </div>
  </nav>

  <script>
    (function () {
      function applyRoutes() {
        var home = window.StayRentRoute ? StayRentRoute.homeHref() : "/";
        var rentals = window.StayRentRoute ? StayRentRoute.rentalsHref() : "/browse.php";
        var brand = document.querySelector(".nav-brand");
        var links = document.querySelectorAll("[data-home]");
        var rentalsLinks = document.querySelectorAll("[data-rentals]");
        if (brand) brand.setAttribute("href", home);
        for (var i = 0; i < links.length; i++) links[i].setAttribute("href", home);
        for (var j = 0; j < rentalsLinks.length; j++) {
          if (rentals === null) { rentalsLinks[j].style.display = "none"; }
          else { rentalsLinks[j].setAttribute("href", rentals); }
        }
      }
      if (window.StayRentRoute) applyRoutes();
      else document.addEventListener("DOMContentLoaded", applyRoutes);
    })();
  </script>

  <main class="profile-main">
    <div class="profile-shell">

      <div class="card profile-head">
        <div class="profile-avatar" id="profileAvatar"></div>
        <div class="profile-id">
          <h1 id="profileName">Your Name</h1>
          <p class="profile-email" id="profileEmail">—</p>
          <p class="profile-phone" id="profilePhone">—</p>
          <span class="role-chip" id="profileRole">Student</span>
        </div>
        <div class="profile-head-actions">
          <button type="button" class="btn-primary" id="openPhotoModal"><i class="fas fa-camera"></i> Change Photo</button>
        </div>
      </div>

      <div class="profile-card-host" id="profileCompletion"></div>

      <div class="card profile-edit">
        <div class="profile-edit-head">
          <h2><i class="fas fa-user-pen"></i> Edit Profile</h2>
          <p>Keep your details up to date to get better matches and unlock all features.</p>
        </div>
        <form id="profileForm" novalidate>
          <div class="pf-grid">
            <div class="pf-field">
              <label>Full Name</label>
              <input type="text" class="pf-input" id="pfName" autocomplete="off">
            </div>
            <div class="pf-field">
              <label>Email Address</label>
              <input type="email" class="pf-input" id="pfEmail" disabled>
            </div>
            <div class="pf-field">
              <label>Mobile Number</label>
              <input type="tel" class="pf-input" id="pfPhone" disabled>
            </div>
            <div class="pf-field">
              <label>Date of Birth</label>
              <input type="date" class="pf-input" id="pfDob">
            </div>
            <div class="pf-field">
              <label>Gender</label>
              <select class="pf-input" id="pfGender">
                <option value="">Select...</option>
                <option value="male">Male</option>
                <option value="female">Female</option>
                <option value="other">Other</option>
              </select>
            </div>
            <div class="pf-field">
              <label>City</label>
              <input type="text" class="pf-input" id="pfCity" placeholder="e.g. Kolkata" autocomplete="off">
            </div>
            <div class="pf-field">
              <label>State</label>
              <input type="text" class="pf-input" id="pfState" placeholder="e.g. West Bengal" autocomplete="off">
            </div>

            <div class="pf-field pf-role pf-student pf-citizen college-wrap" id="pfCollegeWrap">
              <label>College / University</label>
              <input type="text" class="pf-input" id="pfCollege" placeholder="Your college or university" autocomplete="off">
              <div class="college-suggest" id="pfCollegeSuggest"></div>
              <input type="hidden" id="pfCollegePlaceId">
              <input type="hidden" id="pfCollegeLat">
              <input type="hidden" id="pfCollegeLng">
              <input type="hidden" id="pfCollegeAddress">
              <input type="hidden" id="pfCollegeCity">
              <input type="hidden" id="pfCollegeState">
              <input type="hidden" id="pfCollegeCountry">
              <a class="college-map-link" id="pfCollegeMapLink" href="#" target="_blank" rel="noopener" style="display:none;"><i class="fas fa-map-marker-alt"></i> View on Google Maps</a>
            </div>

            <div class="pf-field pf-role pf-provider">
              <label>Business Name</label>
              <input type="text" class="pf-input" id="pfBusiness" placeholder="e.g. QuickFix Electricals" autocomplete="off">
            </div>

            <div class="pf-field pf-full pf-role pf-owner">
              <label>Aadhaar Verification</label>
              <p class="pf-note" id="pfAadhaarNote">Your Aadhaar was collected at signup and is pending verification.</p>
            </div>
          </div>

          <div class="pf-actions">
            <button type="submit" class="btn-primary" id="pfSave"><i class="fas fa-check"></i> Save Changes</button>
            <button type="button" class="btn-glass" id="pfLogout"><i class="fas fa-sign-out-alt"></i> Logout</button>
          </div>
        </form>
      </div>
    </div>
  </main>

  <div class="photo-modal" id="photoModal">
    <div class="photo-modal-box">
      <button class="photo-modal-close" id="closePhotoModal" aria-label="Close">&times;</button>
      <h3><i class="fas fa-camera"></i> Update Profile Photo</h3>
      <p class="photo-modal-sub">Crop your photo to get the perfect look. JPEG, PNG or WEBP — max 5MB.</p>

      <div class="crop-stage" id="cropStage">
        <img id="cropImage" alt="Crop preview">
      </div>

      <div class="photo-dropzone" id="photoDropzone">
        <span class="dz-ico"><i class="fas fa-cloud-arrow-up"></i></span>
        <p>Drag &amp; drop your photo here</p>
        <p class="dz-or">or</p>
        <div class="dz-actions">
          <button type="button" class="btn-primary btn-sm" id="browseBtn"><i class="fas fa-folder-open"></i> Browse Files</button>
          <button type="button" class="btn-glass btn-sm" id="cameraBtn"><i class="fas fa-camera"></i> Camera</button>
        </div>
        <input type="file" id="photoFileInput" accept="image/jpeg,image/png,image/webp" hidden>
        <input type="file" id="photoCameraInput" accept="image/*" capture="environment" hidden>
        <p class="dz-hint">JPEG, PNG or WEBP — max 5MB</p>
      </div>

      <div class="crop-actions">
        <button type="button" class="btn-primary" id="savePhotoBtn" style="display:none;"><i class="fas fa-crop-simple"></i> Save Photo</button>
        <button type="button" class="btn-glass" id="cancelCropBtn" style="display:none;">Cancel</button>
      </div>
    </div>
  </div>

  <div class="modal-overlay" id="modalSearch"></div>

  <div class="toast-container" id="toastContainer"></div>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js"></script>
  <script src="/assets/js/avatar.js?v=1"></script>
  <script src="/assets/js/route.js?v=2"></script>
  <script src="/assets/js/premium.js?v=2"></script>
  <script src="/assets/js/profile-card.js?v=1"></script>
  <script src="/assets/js/college-autocomplete.js?v=1"></script>
  <script src="/assets/js/profile.js?v=1"></script>
</body>
</html>
