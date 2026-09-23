<?php
/**
 * StayRent Service Provider Portal - Profile
 */
require_once __DIR__ . '/includes/init.php';
svc_require_auth();

$pageTitle = 'Profile';
$pageSub   = 'Manage your business details and availability';
include __DIR__ . '/includes/header.php';
?>

<div class="card fade-up">
    <div class="card-head">
        <h3><i class="fa-solid fa-user"></i> Profile Photo</h3>
    </div>
    <div class="avatar-upload">
        <div class="au-preview" id="photoPreview">
            <i class="fa-solid fa-user"></i>
        </div>
        <div style="flex:1; min-width:200px;">
            <div class="file-drop" id="photoDrop">
                <i class="fa-solid fa-cloud-arrow-up"></i>
                <div>Drop your photo here or <span class="fd-name">browse</span></div>
                <input type="file" id="photoInput" accept="image/jpeg,image/png,image/webp" hidden>
            </div>
            <p class="form-hint">JPG, PNG or WebP up to 5MB.</p>
        </div>
    </div>
</div>

<div class="card fade-up fade-up-1" style="margin-top:20px;">
    <div class="card-head">
        <h3><i class="fa-solid fa-briefcase"></i> Business Details</h3>
        <span class="badge badge-verified" id="verifyChip"><i class="fa-solid fa-shield-halved"></i> Verified</span>
    </div>
    <div class="form-grid">
        <div class="form-group">
            <label>Business Name <span class="req">*</span></label>
            <input class="input" type="text" id="fBusiness" placeholder="e.g. Vikram Pro Electric">
        </div>
        <div class="form-group">
            <label>Category</label>
            <input class="input" type="text" id="fCategory" readonly>
        </div>
        <div class="form-group span-2">
            <label>Description</label>
            <textarea class="textarea" id="fDescription" placeholder="Tell customers about your services..."></textarea>
        </div>
        <div class="form-group">
            <label>Experience (years)</label>
            <input class="input" type="number" id="fExperience" min="0" step="1" placeholder="5">
        </div>
        <div class="form-group">
            <label>Service Area</label>
            <input class="input" type="text" id="fArea" placeholder="e.g. Koramangala, Bangalore">
        </div>
        <div class="form-group">
            <label>Base Price</label>
            <input class="input" type="number" id="fPrice" min="0" step="1" placeholder="500">
        </div>
        <div class="form-group">
            <label>Price Unit</label>
            <select class="select" id="fPriceUnit">
                <option value="per visit">Per visit</option>
                <option value="per hour">Per hour</option>
                <option value="per day">Per day</option>
                <option value="negotiable">Negotiable</option>
            </select>
        </div>
        <div class="form-group">
            <label>Service Radius (km)</label>
            <input class="input" type="number" id="fRadius" min="1" max="100" step="1" placeholder="10">
        </div>
        <div class="form-group">
            <label>Service Location</label>
            <input class="input" type="text" id="fLocation" placeholder="e.g. 12.97, 77.59">
            <p class="form-hint">Format: latitude, longitude</p>
        </div>
    </div>
    <div class="svc-more" style="margin-top:18px;">
        <label class="svc-more-label">Additional Services <span class="req-less">(optional)</span></label>
        <div class="svc-chips" id="moreServicesChips">
            <p class="form-hint" id="moreServicesEmpty" style="margin-top:0;">No additional services. Customers can only find you under your primary category.</p>
        </div>
        <div class="svc-add">
            <select class="select" id="moreServicesSelect" aria-label="Add another service">
                <option value="">+ Add another service</option>
            </select>
        </div>
        <p class="form-hint">Customers will be able to find and book you under your primary category and every service you add here.</p>
    </div>
</div>

<div class="card fade-up fade-up-2" style="margin-top:20px;">
    <div class="card-head">
        <h3><i class="fa-solid fa-clock"></i> Working Hours</h3>
    </div>
    <div id="hoursEditor"><!-- populated by JS --></div>
</div>

<div class="card fade-up fade-up-3" style="margin-top:20px;">
    <div class="card-head">
        <h3><i class="fa-solid fa-shield-halved"></i> Verification</h3>
    </div>
    <div class="form-grid">
        <div class="form-group">
            <label>Government ID Type <span class="req">*</span></label>
            <select class="select" id="fIdType">
                <option value="">Select type</option>
                <option value="aadhaar">Aadhaar</option>
                <option value="pan">PAN Card</option>
                <option value="passport">Passport</option>
                <option value="voter_id">Voter ID</option>
                <option value="driving_license">Driving Licence</option>
                <option value="other">Other Government ID</option>
            </select>
        </div>
        <div class="form-group">
            <label>Government ID Number <span class="req">*</span></label>
            <input class="input" type="text" id="fIdNumber" placeholder="ID number">
        </div>
    </div>
    <div class="doc-card" style="margin-top:14px;">
        <div class="dc-ic"><i class="fa-solid fa-file-shield"></i></div>
        <div>
            <div class="dc-name">Verification Status</div>
            <div class="dc-status" id="govStatus"><span class="badge badge-pending">Pending</span></div>
        </div>
    </div>
</div>

<div style="display:flex; justify-content:flex-end; gap:10px; margin-top:18px;">
    <button class="btn btn-primary btn-lg" type="button" id="saveProfile">
        <i class="fa-solid fa-floppy-disk"></i> Save Changes
    </button>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
