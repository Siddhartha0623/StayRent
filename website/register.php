<?php require_once __DIR__ . '/../api/helpers/env.php'; if (!defined('GOOGLE_MAPS_BROWSER_KEY')) define('GOOGLE_MAPS_BROWSER_KEY', env('GOOGLE_MAPS_BROWSER_KEY', '')); ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Create Account — StayRent</title>
  <meta name="description" content="Create your StayRent account with secure mobile OTP verification. Find verified stays near campus.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <script>document.documentElement.setAttribute('data-theme','dark');</script>
  <link rel="stylesheet" href="/assets/css/premium.css?v=26">
  <link rel="stylesheet" href="/assets/css/register.css?v=1">
  <link rel="stylesheet" href="/assets/css/college.css?v=1">
  <script>window.STAYRENT_KEYS = { googleMaps: <?php echo json_encode(GOOGLE_MAPS_BROWSER_KEY); ?> };</script>
</head>
<body>

  <div class="reg-bg-fx">
    <div class="reg-orb o1"></div>
    <div class="reg-orb o2"></div>
    <div class="reg-orb o3"></div>
    <div class="reg-grid"></div>
  </div>

  <header class="reg-topbar">
    <a href="/" class="reg-brand">
      <span class="nav-icon"><i class="fas fa-house-chimney"></i></span>
      <span>Stay<span class="brand-accent">Rent</span></span>
    </a>
    <a href="/services.php" class="btn-glass btn-sm">Services</a>
    <a href="/?login=1" class="btn-glass btn-sm">Sign In</a>
  </header>

  <main class="reg-main">
    <div class="reg-brand-panel">
      <h1>Find your perfect stay, <span class="g">verified in seconds.</span></h1>
      <p>Join 10,000+ students and owners on India's most trusted campus housing platform. Secure OTP signup, verified properties, zero brokerage.</p>
      <div class="reg-points">
        <div class="reg-point">
          <span class="pt-ic"><i class="fas fa-shield-halved"></i></span>
          <div><h4>Verified PGs, Hostels &amp; Apartments</h4><p>Every listing is checked before it goes live.</p></div>
        </div>
        <div class="reg-point">
          <span class="pt-ic"><i class="fas fa-mobile-screen-button"></i></span>
          <div><h4>Secure Mobile OTP</h4><p>Your phone is verified before your account is created.</p></div>
        </div>
        <div class="reg-point">
          <span class="pt-ic"><i class="fas fa-hand-holding-heart"></i></span>
          <div><h4>Broker-Free Booking</h4><p>Connect directly with verified owners, no middlemen.</p></div>
        </div>
      </div>
    </div>

    <div class="reg-card">
      <div class="reg-steps">
        <div class="reg-step active" data-step="1">1</div>
        <div class="reg-step-line"></div>
        <div class="reg-step" data-step="2">2</div>
        <div class="reg-step-line"></div>
        <div class="reg-step" data-step="3">3</div>
      </div>

      <form id="registerForm" autocomplete="off" novalidate>
        <div class="reg-panel active" data-panel="1">
          <div class="reg-head">
            <h2>Create your account</h2>
            <p>Tell us a little about yourself to get started.</p>
          </div>

          <div class="reg-form-grid">
            <div class="field full">
              <label>Full Name <span class="req">*</span></label>
              <input type="text" class="reg-input" id="regName" placeholder="Ananya Patel" autocomplete="off">
              <span class="field-note"></span>
            </div>

            <div class="field full">
              <label>Email Address <span class="req">*</span></label>
              <input type="email" class="reg-input" id="regEmail" placeholder="you@college.edu" autocomplete="off">
              <span class="field-note"></span>
            </div>

            <div class="field full">
              <label>Mobile Number <span class="req">*</span></label>
              <div class="phone-field">
                <div class="cdd ccd-compact">
                  <button type="button" class="cdd-trigger" id="ccTrigger" aria-haspopup="listbox" aria-expanded="false">
                    <span class="cdd-value"><span class="cdd-label"></span></span>
                    <span class="cdd-caret"><i class="fas fa-chevron-down"></i></span>
                  </button>
                  <div class="cdd-menu" id="ccMenu" role="listbox"></div>
                </div>
                <input type="tel" class="reg-input" id="regPhone" placeholder="98765 43210" autocomplete="off" maxlength="10">
              </div>
              <span class="field-note"></span>
            </div>

            <div class="field full">
              <label>Password <span class="req">*</span></label>
              <div class="pw-wrap">
                <input type="password" class="reg-input" id="regPassword" placeholder="Create a strong password" autocomplete="new-password">
                <button type="button" class="pw-toggle" id="pwToggle" aria-label="Show password"><i class="fas fa-eye"></i></button>
              </div>
              <div class="pw-meter">
                <div class="pw-label"><span>Password strength</span><b id="pwStrengthLabel"></b></div>
                <div class="pw-bars"><i></i><i></i><i></i><i></i></div>
                <div class="pw-checks">
                  <span class="ck"><i class="fas fa-circle"></i> 8+ characters</span>
                  <span class="ck"><i class="fas fa-circle"></i> Uppercase letter</span>
                  <span class="ck"><i class="fas fa-circle"></i> Lowercase letter</span>
                  <span class="ck"><i class="fas fa-circle"></i> Number</span>
                  <span class="ck"><i class="fas fa-circle"></i> Special character</span>
                </div>
              </div>
              <span class="field-note"></span>
            </div>

            <div class="field full">
              <label>I am a <span class="req">*</span></label>
              <div class="cdd">
                <button type="button" class="cdd-trigger" id="roleTrigger" aria-haspopup="listbox" aria-expanded="false">
                  <span class="cdd-value"><span class="cdd-label"></span></span>
                  <span class="cdd-caret"><i class="fas fa-chevron-down"></i></span>
                </button>
                <div class="cdd-menu" id="roleMenu" role="listbox"></div>
              </div>
              <input type="hidden" id="regRoleHidden">
              <span class="field-note"></span>
            </div>

            <div class="role-fields" id="roleFields">
              <div class="rf rf-student">
                <div class="field full college-wrap" id="collegeWrap">
                  <label>College / University Name</label>
                  <input type="text" class="reg-input" id="regCollege" placeholder="Enter your college/university (Optional)" autocomplete="off">
                  <div class="college-suggest" id="collegeSuggest"></div>
                  <input type="hidden" id="regCollegePlaceId">
                  <input type="hidden" id="regCollegeLat">
                  <input type="hidden" id="regCollegeLng">
                  <input type="hidden" id="regCollegeAddress">
                  <input type="hidden" id="regCollegeCity">
                  <input type="hidden" id="regCollegeState">
                  <input type="hidden" id="regCollegeCountry">
                  <a class="college-map-link" id="regCollegeMapLink" href="#" target="_blank" rel="noopener" style="display:none;"><i class="fas fa-map-marker-alt"></i> View on Google Maps</a>
                  <span class="field-note">Optional — helps owners match properties near your campus.</span>
                </div>
              </div>

              <div class="rf rf-owner">
                <div class="field">
                  <label>Aadhaar Number <span class="req">*</span></label>
                  <input type="text" class="reg-input" id="regAadhaar" placeholder="12-digit Aadhaar" maxlength="14" autocomplete="off">
                  <span class="field-note"></span>
                </div>
                <div class="field">
                  <label>PAN Number</label>
                  <input type="text" class="reg-input" id="regPan" placeholder="ABCDE1234F" maxlength="10" autocomplete="off" style="text-transform:uppercase;">
                  <span class="field-note"></span>
                </div>
                <div class="field full">
                  <label class="check-line">
                    <input type="checkbox" id="regPropertyVerify">
                    <span>I agree to complete property &amp; police verification before my listings go live. My documents will be reviewed securely by the StayRent team.</span>
                  </label>
                </div>
              </div>

              <div class="rf rf-provider">
                <div class="field full">
                  <label>Service Type <span class="req">*</span></label>
                  <div class="cdd">
                    <button type="button" class="cdd-trigger" id="catTrigger" aria-haspopup="listbox" aria-expanded="false">
                      <span class="cdd-value"><span class="cdd-label"></span></span>
                      <span class="cdd-caret"><i class="fas fa-chevron-down"></i></span>
                    </button>
                    <div class="cdd-menu" id="catMenu" role="listbox"></div>
                  </div>
                  <input type="hidden" id="regServiceCategory">
                  <span class="field-note"></span>
                </div>
                <div class="field full">
                  <label>Additional Services <span class="req-less">(optional)</span></label>
                  <div class="reg-chips" id="regMoreChips"></div>
                  <div class="cdd reg-more-add">
                    <button type="button" class="cdd-trigger" id="regMoreTrigger" aria-haspopup="listbox" aria-expanded="false">
                      <span class="cdd-value"><span class="cdd-label"></span></span>
                      <span class="cdd-caret"><i class="fas fa-chevron-down"></i></span>
                    </button>
                    <div class="cdd-menu" id="regMoreMenu" role="listbox"></div>
                  </div>
                  <input type="hidden" id="regAdditionalServices">
                  <span class="field-note">Optional — customers can also find and book you under these categories.</span>
                </div>
                <div class="field full">
                  <label>Government ID Type <span class="req">*</span></label>
                  <div class="cdd">
                    <button type="button" class="cdd-trigger" id="govTypeTrigger" aria-haspopup="listbox" aria-expanded="false">
                      <span class="cdd-value"><span class="cdd-label"></span></span>
                      <span class="cdd-caret"><i class="fas fa-chevron-down"></i></span>
                    </button>
                    <div class="cdd-menu" id="govTypeMenu" role="listbox"></div>
                  </div>
                  <input type="hidden" id="regGovIdType">
                  <span class="field-note">Required — used for provider verification.</span>
                </div>
                <div class="field full">
                  <label>Government ID Number <span class="req">*</span></label>
                  <input type="text" class="reg-input" id="regGovIdNumber" placeholder="e.g. 1234-5678-9012" maxlength="40" autocomplete="off">
                  <span class="field-note"></span>
                </div>
              </div>
            </div>

          </div>

          <label class="terms-line">
            <input type="checkbox" id="regTerms">
            <span>I agree to the <a href="/pages/terms.php">Terms of Service</a>, <a href="/pages/privacy.php">Privacy Policy</a> and <a href="/pages/terms.php">Community Guidelines</a>.</span>
          </label>

          <div class="form-error" id="formError"></div>
          <button type="button" class="reg-btn" id="continueBtn">Continue <i class="fas fa-arrow-right"></i></button>
        </div>

        <div class="reg-panel" data-panel="2">
          <div class="reg-head">
            <h2>Verify your mobile</h2>
            <p>We sent a 6-digit code to your phone. Enter it below to continue.</p>
          </div>

          <div class="otp-phone-line">
            <i class="fas fa-mobile-alt"></i>
            <span id="otpPhoneHolder">+91</span>
            <a href="#" class="edit-link" id="backToEdit">Edit</a>
          </div>

          <div class="otp-boxes">
            <input class="otp-box" type="tel" inputmode="numeric" maxlength="1" autocomplete="one-time-code">
            <input class="otp-box" type="tel" inputmode="numeric" maxlength="1" autocomplete="one-time-code">
            <input class="otp-box" type="tel" inputmode="numeric" maxlength="1" autocomplete="one-time-code">
            <input class="otp-box" type="tel" inputmode="numeric" maxlength="1" autocomplete="one-time-code">
            <input class="otp-box" type="tel" inputmode="numeric" maxlength="1" autocomplete="one-time-code">
            <input class="otp-box" type="tel" inputmode="numeric" maxlength="1" autocomplete="one-time-code">
          </div>

          <div class="otp-status" id="otpStatus"></div>
          <button type="button" class="reg-btn" id="verifyOtpBtn" disabled>Verify OTP</button>

          <div class="otp-resend">Didn't receive it? <button type="button" id="resendOtpBtn" disabled>Resend OTP</button> <span id="resendLabel"></span></div>

          <div class="verified-chip" id="verifiedChip"><span class="chk"><i class="fas fa-check"></i></span> Mobile Verified</div>

          <div class="otp-dev-hint" id="devOtpHint" style="display:none;">
            Dev OTP: <b id="devOtpVal"></b> <button type="button" id="devFill">Use</button>
          </div>

          <div id="createAccountWrap">
            <button type="submit" class="reg-btn" id="createAccountBtn" disabled><i class="fas fa-user-plus"></i> Create Account</button>
          </div>
        </div>
      </form>

      <div class="reg-panel" data-panel="3">
        <div class="reg-success">
          <div class="success-ring">
            <div class="success-avatar" id="successAvatar"></div>
          </div>
          <h2>🎉 Welcome to StayRent!</h2>
          <p>Your account has been created successfully.</p>
          <p class="success-sub">Complete your profile later to unlock all features.</p>
          <a href="/" class="success-redirect"><i class="fas fa-arrow-right"></i> Go to StayRent</a>
          <div class="auto-note"><span class="spin-mini"></span>Redirecting you to your dashboard...</div>
        </div>
      </div>
    </div>
  </main>

  <div class="toast-container" id="toastContainer"></div>

  <script src="/assets/js/avatar.js?v=1"></script>
  <script src="/assets/js/route.js?v=2"></script>
  <script src="/assets/js/college-autocomplete.js?v=1"></script>
<script src="/assets/js/register.js?v=3"></script>
</body>
</html>
