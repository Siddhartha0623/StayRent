<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Owner Dashboard — StayRent</title>
  <meta name="description" content="Manage your StayRent property listings, bookings and revenue in one place.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="stylesheet" href="/assets/css/premium.css?v=3">
  <link rel="stylesheet" href="/assets/css/page.css?v=1">
  <link rel="stylesheet" href="/assets/css/dashboard.css?v=2">
  <style>
    *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }
    body {
      font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
      background: #0B1020;
      color: #e2e8f0;
      overflow-x: hidden;
    }
    a { text-decoration: none; color: inherit; }
  </style>
</head>
<body>

<nav class="navbar" id="navbar">
  <div class="nav-inner">
    <a href="/" class="nav-brand">
      <span class="nav-icon"><i class="fas fa-house-chimney"></i></span>
      <span>Stay<span class="brand-accent">Rent</span></span>
    </a>
    <ul class="nav-links">
      <li><a href="/">Home</a></li>
      <li><a href="/#properties">Properties</a></li>
      <li><a href="/#how-it-works">How It Works</a></li>
    </ul>
    <div class="nav-actions">
      <span class="user-chip"><span class="chip-avatar" id="userChipAvatar"></span><span id="userChipName"></span></span>
      <a href="#" class="btn-primary btn-sm" data-open-create><i class="fas fa-plus"></i> List Property</a>
      <a href="#" class="btn-glass btn-sm" data-logout>Logout</a>
    </div>
  </div>
  <button class="nav-toggle" id="navToggle" aria-label="Toggle menu"><i class="fas fa-bars"></i></button>
  <div class="nav-menu-mobile" id="navMenuMobile">
    <a href="/">Home</a>
    <a href="/#properties">Properties</a>
    <a href="/#how-it-works">How It Works</a>
    <div class="nav-actions-mobile">
      <a href="#" class="btn-glass btn-sm" data-open-create>List Property</a>
      <a href="#" class="btn-primary btn-sm" data-logout>Logout</a>
    </div>
  </div>
</nav>

<main class="dash-main">
  <div class="dash-shell">
    <div class="dash-head">
      <div class="dash-greet">
        <h1>Welcome back, <span class="dash-name" id="greetName">Owner</span></h1>
        <p>Here's what's happening with your properties today.</p>
      </div>
      <div class="dash-actions">
        <a href="#" class="btn-primary" data-open-create><i class="fas fa-plus"></i> List New Property</a>
        <a href="/" class="btn-glass">Back to Site</a>
      </div>
    </div>

    <div class="dash-alert" id="dashAlert"></div>

    <div class="profile-card-host" id="profileCardDash"></div>

    <div class="dash-loading" id="dashLoading">
      <div class="spinner"></div>
      <div>Loading your dashboard...</div>
    </div>

    <div id="dashContent" style="display:none;">
      <div class="dash-stats">
        <div class="stat-card">
          <div class="stat-icon"><i class="fas fa-building"></i></div>
          <div class="stat-label">Total Properties</div>
          <div class="stat-value" id="statPropsTotal">—</div>
          <div class="stat-sub" id="statSubProps"></div>
        </div>
        <div class="stat-card teal">
          <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
          <div class="stat-label">Active Listings</div>
          <div class="stat-value" id="statPropsActive">—</div>
          <div class="stat-sub">Live on StayRent</div>
        </div>
        <div class="stat-card amber">
          <div class="stat-icon"><i class="fas fa-hourglass-half"></i></div>
          <div class="stat-label">Pending Approval</div>
          <div class="stat-value" id="statPropsPending">—</div>
          <div class="stat-sub">Waiting for review</div>
        </div>
        <div class="stat-card violet">
          <div class="stat-icon"><i class="fas fa-indian-rupee-sign"></i></div>
          <div class="stat-label">Total Revenue</div>
          <div class="stat-value" id="statRevenue">—</div>
          <div class="stat-sub" id="statSubBookings"></div>
        </div>
        <div class="stat-card rose">
          <div class="stat-icon"><i class="fas fa-calendar-check"></i></div>
          <div class="stat-label">Total Bookings</div>
          <div class="stat-value" id="statBookings">—</div>
          <div class="stat-sub">All time</div>
        </div>
        <div class="stat-card">
          <div class="stat-icon"><i class="fas fa-star"></i></div>
          <div class="stat-label">Avg Rating</div>
          <div class="stat-value" id="statRating">—</div>
          <div class="stat-sub">Across listings</div>
        </div>
        <div class="stat-card amber">
          <div class="stat-icon"><i class="fas fa-bell"></i></div>
          <div class="stat-label">Unread Alerts</div>
          <div class="stat-value" id="statNotif">—</div>
          <div class="stat-sub">Notifications</div>
        </div>
      </div>

      <div class="dash-grid">
        <div class="dash-panel" id="subPanel">
          <h3><i class="fas fa-id-card"></i> Subscription</h3>
          <div class="dash-skeleton" style="height:160px;"></div>
        </div>
        <div class="dash-panel" id="bookingsPanel">
          <h3><i class="fas fa-calendar-alt"></i> Recent Bookings</h3>
          <div class="bookings-wrap">
            <table class="table-bookings">
              <thead>
                <tr>
                  <th>Property</th>
                  <th>Student</th>
                  <th>Amount</th>
                  <th>Status</th>
                  <th>Start</th>
                </tr>
              </thead>
              <tbody id="bookingsBody"></tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>
</main>

<div class="modal-overlay" id="modalCreateProperty">
  <div class="modal-box modal-box-wide">
    <button class="modal-close" data-close="modalCreateProperty">&times;</button>
    <div class="modal-header">
      <div class="modal-icon"><i class="fas fa-plus-circle"></i></div>
      <h3>List a New Property</h3>
      <p>Fill in the essentials. It will be reviewed before going live.</p>
    </div>
    <form id="formCreateProperty">
      <div class="form-grid">
        <div class="form-group full">
          <label>Property Title *</label>
          <input type="text" class="form-input" id="pTitle" placeholder="e.g. 2BHK near Christ University">
        </div>
        <div class="form-group">
          <label>Property Type</label>
          <select class="form-input" id="pType">
            <option value="">Select type</option>
            <option value="1">Apartment</option>
            <option value="2">House</option>
            <option value="3">Villa</option>
            <option value="4">PG</option>
            <option value="5">Hostel</option>
            <option value="6">Flat</option>
            <option value="7">Studio</option>
          </select>
        </div>
        <div class="form-group">
          <label>Room Type</label>
          <select class="form-input" id="pRoomType">
            <option value="">Select room</option>
            <option value="1">Single Room</option>
            <option value="2">Shared Room</option>
            <option value="3">1 RK</option>
            <option value="4">1 BHK</option>
            <option value="5">2 BHK</option>
            <option value="6">3 BHK</option>
            <option value="7">4 BHK</option>
            <option value="8">PG</option>
            <option value="9">Hostel</option>
            <option value="10">Flat</option>
            <option value="11">House</option>
          </select>
        </div>
        <div class="form-group full">
          <label>Address *</label>
          <input type="text" class="form-input" id="pAddress" placeholder="Street, area, landmark">
        </div>
        <div class="form-group">
          <label>City *</label>
          <input type="text" class="form-input" id="pCity" placeholder="Bangalore">
        </div>
        <div class="form-group">
          <label>State</label>
          <input type="text" class="form-input" id="pState" placeholder="Karnataka">
        </div>
        <div class="form-group">
          <label>Monthly Rent (&#x20B9;) *</label>
          <input type="number" class="form-input" id="pRent" min="0" step="500" placeholder="25000">
        </div>
        <div class="form-group">
          <label>Deposit (&#x20B9;)</label>
          <input type="number" class="form-input" id="pDeposit" min="0" step="1000" placeholder="50000">
        </div>
        <div class="form-group">
          <label>Available From</label>
          <input type="date" class="form-input" id="pAvailable">
        </div>
        <div class="form-group">
          <label>Furnishing</label>
          <select class="form-input" id="pFurnishing">
            <option value="unfurnished">Unfurnished</option>
            <option value="semi_furnished">Semi-furnished</option>
            <option value="furnished">Furnished</option>
          </select>
        </div>
        <div class="form-group">
          <label>Total Rooms</label>
          <input type="number" class="form-input" id="pRooms" min="1" value="1">
        </div>
        <div class="form-group">
          <label>Bathrooms</label>
          <input type="number" class="form-input" id="pBathrooms" min="1" value="1">
        </div>
        <div class="form-group">
          <label>Floor Number</label>
          <input type="number" class="form-input" id="pFloor" min="0">
        </div>
        <div class="form-group">
          <label>Total Floors</label>
          <input type="number" class="form-input" id="pTotalFloors" min="1">
        </div>
        <div class="form-group full">
          <label>Description</label>
          <textarea class="form-input" id="pDescription" placeholder="Describe the property, nearby colleges, commute options..."></textarea>
        </div>
        <div class="form-group full">
          <label>Property Photos * <span class="photo-hint">JPG / PNG / WEBP &middot; 300KB&ndash;1MB &middot; min 1, max 3</span></label>
          <div class="photo-drop" id="photoDrop" tabindex="0">
            <input type="file" id="photoInput" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" multiple hidden>
            <div class="photo-drop-inner">
              <i class="fas fa-cloud-arrow-up"></i>
              <p>Drag &amp; drop photos here or <span class="photo-browse">browse files</span></p>
              <small>Pick a cover photo and photo type for each image.</small>
            </div>
          </div>
          <div class="photo-grid" id="photoGrid"></div>
          <div class="photo-error" id="photoError"></div>
        </div>
        <div class="form-group full">
          <label>Amenities</label>
          <div class="amenities-grid">
            <label class="amenity-check"><input type="checkbox" name="amenity_ids" value="1"> WiFi</label>
            <label class="amenity-check"><input type="checkbox" name="amenity_ids" value="2"> AC</label>
            <label class="amenity-check"><input type="checkbox" name="amenity_ids" value="4"> Parking</label>
            <label class="amenity-check"><input type="checkbox" name="amenity_ids" value="5"> Gym</label>
            <label class="amenity-check"><input type="checkbox" name="amenity_ids" value="7"> Security</label>
            <label class="amenity-check"><input type="checkbox" name="amenity_ids" value="8"> CCTV</label>
            <label class="amenity-check"><input type="checkbox" name="amenity_ids" value="9"> Power Backup</label>
            <label class="amenity-check"><input type="checkbox" name="amenity_ids" value="12"> Lift</label>
            <label class="amenity-check"><input type="checkbox" name="amenity_ids" value="15"> Housekeeping</label>
            <label class="amenity-check"><input type="checkbox" name="amenity_ids" value="16"> Laundry</label>
            <label class="amenity-check" id="amenityMessWrap"><input type="checkbox" name="amenity_ids" value="17" id="amenityMess"> Mess</label>
            <label class="amenity-check"><input type="checkbox" name="amenity_ids" value="18"> RO Water</label>
            <label class="amenity-check"><input type="checkbox" name="amenity_ids" value="19"> Fire Safety</label>
            <label class="amenity-check"><input type="checkbox" name="amenity_ids" value="20"> Lockers</label>
          </div>
        </div>
      </div>
      <div class="form-error" id="createError"></div>
      <button type="submit" class="btn-primary btn-full" id="createPropertyBtn"><i class="fas fa-paper-plane"></i> Submit for Review</button>
    </form>
  </div>
</div>

<div class="toast-container" id="toastContainer"></div>

<script src="/assets/js/avatar.js?v=1"></script>
<script src="/assets/js/premium.js?v=3"></script>
<script src="/assets/js/page.js?v=1"></script>
<script src="/assets/js/profile-card.js?v=1"></script>
<script src="/assets/js/dashboard.js?v=2"></script>
</body>
</html>
