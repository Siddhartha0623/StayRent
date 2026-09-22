<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Explore Stays · StayRent</title>
  <meta name="description" content="Browse verified PGs, hostels, apartments and rooms near your college. Real listings, real owners, no brokerage.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="stylesheet" href="/assets/css/premium.css?v=26">
  <link rel="stylesheet" href="/assets/css/rental.css?v=1">
  <style>
    *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; overflow-x: hidden; }
    a { text-decoration: none; color: inherit; }
    ul { list-style: none; }
  </style>
</head>
<body class="rental-page">

<nav class="navbar" id="navbar">
  <div class="nav-inner">
    <a href="/" class="nav-brand">
      <span class="nav-icon"><i class="fas fa-house-chimney"></i></span>
      <span>Stay<span class="brand-accent">Rent</span></span>
    </a>
    <ul class="nav-links">
      <li><a href="/">Home</a></li>
      <li><a href="/#features">Features</a></li>
      <li><a href="/browse.php" class="active">Properties</a></li>
      <li><a href="/services.php">Services</a></li>
      <li><a href="/#how-it-works">How It Works</a></li>
      <li><a href="/#reviews">Reviews</a></li>
      <li><a href="/#about">About</a></li>
      <li><a href="/#contact">Contact</a></li>
    </ul>
    <div class="nav-actions-wrap">
      <button type="button" class="theme-toggle" data-theme-toggle aria-label="Toggle dark mode" title="Toggle dark mode">
        <i class="fas fa-sun icon-sun"></i>
        <i class="fas fa-moon icon-moon"></i>
      </button>
      <div class="nav-actions">
        <a href="#" class="btn-glass btn-sm" data-modal="login">Sign In</a>
        <a href="/register.php" class="btn-primary btn-sm">Get Started</a>
      </div>
    </div>
    <button class="nav-toggle" id="navToggle" aria-label="Toggle menu"><i class="fas fa-bars"></i></button>
  </div>
  <div class="nav-menu-mobile" id="navMenuMobile">
    <a href="/">Home</a>
    <a href="/#features">Features</a>
    <a href="/browse.php" class="active">Properties</a>
    <a href="/services.php">Services</a>
    <a href="/#how-it-works">How It Works</a>
    <a href="/#reviews">Reviews</a>
    <a href="/#about">About</a>
    <a href="/#contact">Contact</a>
    <div class="nav-actions-mobile">
      <button type="button" class="theme-toggle" data-theme-toggle aria-label="Toggle dark mode" title="Toggle dark mode">
        <i class="fas fa-sun icon-sun"></i>
        <i class="fas fa-moon icon-moon"></i>
      </button>
      <a href="#" class="btn-glass btn-sm" data-modal="login">Sign In</a>
      <a href="/register.php" class="btn-primary btn-sm">Get Started</a>
    </div>
  </div>
</nav>

<main id="browseApp">
  <div class="hero-band">
    <div class="container">
      <div class="breadcrumb"><a href="/">Home</a><i class="fas fa-chevron-right"></i><span>Explore stays</span></div>
      <h1>Explore verified stays near your college</h1>
      <p>Search PGs, hostels, apartments and rooms across India. Real listings from verified owners — zero brokerage.</p>
      <div class="rent-searchbar">
        <div class="rent-search-input">
          <i class="fas fa-location-dot"></i>
          <input type="text" id="rentalCity" class="form-input" placeholder="City — e.g. Bangalore, Pune, Delhi…" autocomplete="off">
          <div class="city-list" id="cityList"></div>
        </div>
        <div class="rent-search-input">
          <i class="fas fa-search"></i>
          <input type="text" id="rentalKeyword" class="form-input" placeholder="Keyword — area, college or property name" autocomplete="off">
        </div>
      </div>

      <div class="type-chips" id="typeChips" aria-label="Property type">
        <button type="button" class="type-chip" data-v="pg">PG</button>
        <button type="button" class="type-chip" data-v="hostel">Hostel</button>
        <button type="button" class="type-chip" data-v="apartment">Apartment</button>
        <button type="button" class="type-chip" data-v="flat">Flat</button>
        <button type="button" class="type-chip" data-v="villa">Villa</button>
        <button type="button" class="type-chip" data-v="house">House</button>
        <button type="button" class="type-chip" data-v="shared_room">Shared Room</button>
        <button type="button" class="type-chip" data-v="private_room">Private Room</button>
        <button type="button" class="type-chip" data-v="1bhk">1 BHK</button>
        <button type="button" class="type-chip" data-v="2bhk">2 BHK</button>
        <button type="button" class="type-chip" data-v="3bhk">3 BHK</button>
      </div>

      <div class="filters">
        <div class="filter-group">
          <div class="rent-select"><select id="budgetMin" aria-label="Minimum budget">
            <option value="">Min budget</option>
            <option value="3000">&#x20B9;3,000</option>
            <option value="5000">&#x20B9;5,000</option>
            <option value="8000">&#x20B9;8,000</option>
            <option value="10000">&#x20B9;10,000</option>
            <option value="15000">&#x20B9;15,000</option>
            <option value="20000">&#x20B9;20,000</option>
            <option value="30000">&#x20B9;30,000</option>
          </select></div>
          <div class="rent-select"><select id="budgetMax" aria-label="Maximum budget">
            <option value="">Max budget</option>
            <option value="5000">&#x20B9;5,000</option>
            <option value="8000">&#x20B9;8,000</option>
            <option value="10000">&#x20B9;10,000</option>
            <option value="15000">&#x20B9;15,000</option>
            <option value="20000">&#x20B9;20,000</option>
            <option value="30000">&#x20B9;30,000</option>
            <option value="50000">&#x20B9;50,000</option>
          </select></div>
        </div>
        <div class="filter-group">
          <div class="rent-select"><select id="availSel" aria-label="Move-in availability">
            <option value="">Any availability</option>
            <option value="today">Available today</option>
            <option value="this_week">Available this week</option>
            <option value="next_month">Available next month</option>
          </select></div>
        </div>
        <label class="rent-check-label" id="nearLabel" for="nearToggle">
          <input type="checkbox" id="nearToggle"> Near college
        </label>
      </div>
    </div>
  </div>

  <div class="container" style="padding-bottom: 80px;">
    <div class="results-head">
      <span id="resultsHead"></span>
      <div class="sort-wrap">
        <select id="sortSel" aria-label="Sort results">
          <option value="newest">Newest first</option>
          <option value="popular">Most popular</option>
          <option value="rating">Top rated</option>
          <option value="price_low">Price: low to high</option>
          <option value="price_high">Price: high to low</option>
        </select>
      </div>
    </div>

    <div class="results-grid" id="rentalGrid"></div>

    <div class="rent-empty" id="emptyState">
      <i class="fas fa-search-location"></i>
      <h3>No stays found</h3>
      <p>No verified listings match those filters yet. Try widening your budget or a nearby city.</p>
      <div class="rent-actions"><button type="button" class="btn-glass reset-btn">Clear all filters</button></div>
    </div>

    <div class="rent-error" id="errorState">
      <i class="fas fa-plug"></i>
      <h3>Couldn't load listings</h3>
      <p>Something went wrong while connecting. Please try again in a moment.</p>
      <div class="rent-actions"><button type="button" class="btn-primary retry-btn">Try again</button></div>
    </div>

    <div class="pagination-bar" id="paginationBar"></div>
  </div>
</main>

<footer class="footer">
  <div class="container">
    <div class="footer-grid">
      <div class="footer-brand">
        <h3><i class="fas fa-house-chimney"></i> Stay<span style="color:#4F46E5">Rent</span></h3>
        <p>India's most trusted rental platform for students. Verified properties, zero brokerage.</p>
      </div>
      <div class="footer-col"><h4>Product</h4><ul><li><a href="/browse.php">Properties</a></li><li><a href="/#features">Features</a></li><li><a href="/#reviews">Reviews</a></li><li><a href="/pages/contact.php">Contact Us</a></li></ul></div>
      <div class="footer-col"><h4>Company</h4><ul><li><a href="/pages/about.php">About</a></li><li><a href="/pages/about.php">Blog</a></li><li><a href="/pages/contact.php">Careers</a></li><li><a href="/pages/contact.php">Contact</a></li></ul></div>
      <div class="footer-col"><h4>Legal</h4><ul><li><a href="/pages/privacy.php">Privacy</a></li><li><a href="/pages/terms.php">Terms</a></li><li><a href="/pages/contact.php">Refund</a></li><li><a href="/pages/privacy.php">Cookie Policy</a></li></ul></div>
    </div>
    <div class="footer-bottom">
      <span>&copy; 2026 StayRent Technologies. All rights reserved.</span>
      <div class="footer-social" id="footerSocial"></div>
    </div>
  </div>
</footer>

<div class="modal-overlay" id="modalLogin">
  <div class="modal-box">
    <button class="modal-close" data-close="modalLogin">&times;</button>
    <div class="modal-header">
      <div class="modal-icon"><i class="fas fa-house-chimney"></i></div>
      <h3>Welcome Back</h3>
      <p>Sign in to your StayRent account</p>
    </div>
    <form id="formLogin" autocomplete="off">
      <div class="form-group">
        <label>Email Address</label>
        <input type="email" class="form-input" id="loginEmail" placeholder="you@college.edu" required>
      </div>
      <div class="form-group">
        <label>Password</label>
        <input type="password" class="form-input" id="loginPassword" placeholder="Enter your password" required>
      </div>
      <div class="form-error" id="loginError"></div>
      <button type="submit" class="btn-primary btn-full" id="loginBtn">Sign In</button>
    </form>
    <div class="modal-footer-text">
      Don't have an account? <a href="/register.php">Get Started</a>
    </div>
  </div>
</div>

<div class="modal-overlay" id="modalSearch"></div>
<div class="toast-container" id="toastContainer"></div>

<script src="/assets/js/avatar.js?v=1"></script>
<script src="/assets/js/route.js?v=2"></script>
<script src="/assets/js/premium.js?v=3"></script>
<script src="/assets/js/profile-card.js?v=1"></script>
<script src="/assets/js/bg-animation.js"></script>
<script src="/assets/js/social-links.js?v=2"></script>
<script src="/assets/js/contact-form.js?v=1"></script>
<script src="/assets/js/rental.js?v=1"></script>
<script>
(function(){
  var btn=document.getElementById('navToggle'),menu=document.getElementById('navMenuMobile');
  if(btn&&menu){
    btn.addEventListener('click',function(){
      var open=menu.classList.toggle('open');
      btn.innerHTML=open?'<i class="fas fa-times"></i>':'<i class="fas fa-bars"></i>';
    });
    menu.querySelectorAll('a').forEach(function(a){
      a.addEventListener('click',function(){menu.classList.remove('open');btn.innerHTML='<i class="fas fa-bars"></i>';});
    });
  }
  var themeButtons=document.querySelectorAll('[data-theme-toggle]');
  themeButtons.forEach(function(b){
    b.addEventListener('click',function(){
      var htmlEl=document.documentElement;
      var dark=htmlEl.getAttribute('data-theme')==='dark';
      if(dark){htmlEl.removeAttribute('data-theme');localStorage.setItem('theme','light');sessionStorage.setItem('theme','light');}
      else{htmlEl.setAttribute('data-theme','dark');localStorage.setItem('theme','dark');sessionStorage.setItem('theme','dark');}
    });
  });
  var nearToggle=document.getElementById('nearToggle'),nearLabel=document.getElementById('nearLabel');
  if(nearToggle&&nearLabel){nearToggle.addEventListener('change',function(){nearLabel.classList.toggle('checked',nearToggle.checked);});}
})();
</script>
</body>
</html>