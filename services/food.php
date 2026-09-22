<?php
/**
 * StayRent Service Provider Portal - Food Service
 * Meal plans, weekly menu, menu uploads, food orders & subscriptions.
 */
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/food.php';
svc_require_auth();

$isFood = svc_is_food_provider();

$pageTitle = 'Food Service';
$pageSub   = $isFood ? 'Meal plans, weekly menu, menu uploads and orders' : 'Home Cook &amp; Home Kitchen module';
$activeNav = 'food';
include __DIR__ . '/includes/header.php';
?>

<?php if (!$isFood): ?>
    <div class="card fade-up">
        <div class="empty-state" style="padding:48px 20px; text-align:center;">
            <i class="fa-solid fa-utensils"></i>
            <h4>Food Service Module</h4>
            <p>The Food module is available for <b>Home Cook</b> and <b>Home Kitchen</b> providers.
                Update your category to enable meal plans, weekly menus and food uploads.</p>
        </div>
    </div>
<?php else: ?>

    <div class="tabs fade-up" id="foodTabs">
        <button type="button" class="active" data-food-tab="settings"><i class="fa-solid fa-sliders"></i> Settings</button>
        <button type="button" data-food-tab="plans"><i class="fa-solid fa-list-check"></i> Meal Plans</button>
        <button type="button" data-food-tab="menu"><i class="fa-solid fa-calendar-week"></i> Weekly Menu</button>
        <button type="button" data-food-tab="media"><i class="fa-solid fa-images"></i> Menu &amp; Photos</button>
        <button type="button" data-food-tab="orders"><i class="fa-solid fa-clipboard-list"></i> Orders</button>
    </div>

    <!-- ═══════════ SETTINGS ═══════════ -->
    <div id="foodSettings" class="food-tab-pane">
        <div class="card fade-up" style="margin-top:20px;">
            <div class="card-head">
                <h3><i class="fa-solid fa-sliders"></i> Food Service Settings</h3>
            </div>
            <div class="avatar-upload" style="margin-bottom:20px;">
                <div class="au-preview" id="foodCoverPreview">
                    <i class="fa-solid fa-utensils"></i>
                </div>
                <div style="flex:1; min-width:200px;">
                    <div class="file-drop" id="foodCoverDrop">
                        <i class="fa-solid fa-cloud-arrow-up"></i>
                        <div>Drop your cover photo here or <span class="fd-name">browse</span></div>
                        <input type="file" id="foodCoverInput" accept="image/jpeg,image/png,image/webp" hidden>
                    </div>
                    <p class="form-hint">JPG, PNG or WebP up to 5MB.</p>
                </div>
            </div>
            <div class="form-grid">
                <div class="form-group">
                    <label>Food Service Type <span class="req">*</span></label>
                    <select class="select" id="fFoodType">
                        <option value="home_cook">Home Cook</option>
                        <option value="home_kitchen">Home Kitchen</option>
                        <option value="restaurant">Restaurant</option>
                        <option value="hotel">Hotel</option>
                        <option value="mess">Mess / Tiffin Service</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Meal Preference <span class="req">*</span></label>
                    <select class="select" id="fFoodPref">
                        <option value="both">Veg &amp; Non-Veg</option>
                        <option value="veg">Veg only</option>
                        <option value="non_veg">Non-Veg only</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Delivery Radius (km) <span class="req">*</span></label>
                    <input class="input" type="number" id="fFoodRadius" min="1" max="100" step="1" placeholder="10">
                </div>
                <div class="form-group">
                    <label>Packages Available</label>
                    <div class="food-pkg-row">
                        <label class="switch food-pkg-switch"><input type="checkbox" id="fPkgWeekly"><span class="trk"></span></label>
                        <span>Weekly packages</span>
                    </div>
                    <div class="food-pkg-row" style="margin-top:8px;">
                        <label class="switch food-pkg-switch"><input type="checkbox" id="fPkgMonthly"><span class="trk"></span></label>
                        <span>Monthly packages</span>
                    </div>
                </div>
            </div>
            <div style="display:flex; justify-content:flex-end; margin-top:18px;">
                <button class="btn btn-primary" type="button" id="saveFoodSettings">
                    <i class="fa-solid fa-floppy-disk"></i> Save Settings
                </button>
            </div>
        </div>
    </div>

    <!-- ═══════════ MEAL PLANS ═══════════ -->
    <div id="foodPlans" class="food-tab-pane" style="display:none;">
        <div class="card fade-up" style="margin-top:20px;">
            <div class="card-head">
                <h3><i class="fa-solid fa-list-check"></i> Meal Plans</h3>
                <button class="btn btn-sm btn-accent" type="button" id="addPlanBtn"><i class="fa-solid fa-plus"></i> Add Plan</button>
            </div>
            <div id="foodPlansList" class="loading-row">
                <div class="skeleton"></div>
                <div class="skeleton"></div>
            </div>
        </div>
    </div>

    <!-- ═══════════ WEEKLY MENU ═══════════ -->
    <div id="foodMenu" class="food-tab-pane" style="display:none;">
        <div class="card fade-up" style="margin-top:20px;">
            <div class="card-head">
                <h3><i class="fa-solid fa-calendar-week"></i> Weekly Menu</h3>
                <span class="badge badge-verified"><i class="fa-solid fa-circle-info"></i> Tap a cell to add / edit</span>
            </div>
            <div id="foodMenuGrid" class="loading-row">
                <div class="skeleton"></div>
                <div class="skeleton"></div>
            </div>
        </div>
    </div>

    <!-- ═══════════ MEDIA ═══════════ -->
    <div id="foodMedia" class="food-tab-pane" style="display:none;">
        <div class="card fade-up" style="margin-top:20px;">
            <div class="card-head">
                <h3><i class="fa-solid fa-images"></i> Menu &amp; Food Photos</h3>
            </div>
            <div class="form-hint" style="background:#FFF7ED;border:1px solid #FDBA74;padding:10px 14px;border-radius:10px;color:#9A3412;font-weight:600;">
                <i class="fa-solid fa-circle-info"></i> To <b>publish</b> meal plans you need exactly <b>1 Menu Card image</b> + <b>3 Food photos</b> (4 uploads total).
                You may save plans as drafts while the media set is incomplete — they go live automatically once the full set is uploaded.
            </div>
            <div class="food-upload-grid">
                <div class="food-upload-zone" data-media-type="menu_pdf">
                    <i class="fa-solid fa-file-pdf"></i>
                    <div>Upload Menu PDF</div>
                    <span>Share your full menu as a PDF (max 5MB)</span>
                    <input type="file" accept="application/pdf" hidden>
                </div>
                <div class="food-upload-zone" data-media-type="menu_image">
                    <i class="fa-solid fa-file-image"></i>
                    <div>Upload Menu Image</div>
                    <span>JPG / PNG / WebP menu photo</span>
                    <input type="file" accept="image/jpeg,image/png,image/webp" hidden>
                </div>
                <div class="food-upload-zone" data-media-type="food_photo">
                    <i class="fa-solid fa-bowl-food"></i>
                    <div>Upload Food Photo</div>
                    <span>Showcase your dishes (JPG / PNG / WebP)</span>
                    <input type="file" accept="image/jpeg,image/png,image/webp" hidden>
                </div>
            </div>
            <div id="foodMediaList" class="loading-row" style="margin-top:18px;">
                <div class="skeleton"></div>
                <div class="skeleton"></div>
            </div>
        </div>
    </div>

    <!-- ═══════════ ORDERS ═══════════ -->
    <div id="foodOrders" class="food-tab-pane" style="display:none;">
        <div class="card fade-up" style="margin-top:20px;">
            <div class="card-head">
                <h3><i class="fa-solid fa-clipboard-list"></i> Food Orders &amp; Subscriptions</h3>
            </div>
            <div class="food-orders-filters">
                <select class="select" id="fOrdersScope" style="max-width:220px;">
                    <option value="">All orders &amp; subscriptions</option>
                    <option value="orders">Direct orders only</option>
                    <option value="subscriptions">Subscriptions only</option>
                </select>
                <select class="select" id="fOrdersStatus" style="max-width:220px;">
                    <option value="">Any status</option>
                    <option value="active">Active</option>
                    <option value="pending">Pending</option>
                    <option value="accepted">Accepted</option>
                    <option value="completed">Completed</option>
                    <option value="cancelled">Cancelled</option>
                    <option value="paused">Paused</option>
                    <option value="expired">Expired</option>
                </select>
            </div>
            <div id="foodOrdersList" class="loading-row" style="margin-top:14px;">
                <div class="skeleton"></div>
                <div class="skeleton"></div>
            </div>
        </div>
    </div>

    <!-- ═══════════ PLAN MODAL ═══════════ -->
    <div class="food-modal" id="foodPlanModal">
        <div class="food-modal-box">
            <div class="food-modal-head">
                <h3 id="foodPlanModalTitle">Add Meal Plan</h3>
                <button type="button" class="food-modal-close" data-food-close="foodPlanModal">&times;</button>
            </div>
            <form id="foodPlanForm">
                <input type="hidden" id="fpId">
                <div class="form-grid">
                    <div class="form-group span-2">
                        <label>Plan Name <span class="req">*</span></label>
                        <input class="input" type="text" id="fpName" placeholder="e.g. Full Month 4 Meals">
                    </div>
                    <div class="form-group span-2">
                        <label>Description</label>
                        <textarea class="textarea" id="fpDesc" placeholder="What does this plan include?"></textarea>
                    </div>
                    <div class="form-group">
                        <label>Price (₹) <span class="req">*</span></label>
                        <input class="input" type="number" id="fpPrice" min="0" step="1" placeholder="4500">
                    </div>
                    <div class="form-group">
                        <label>Duration <span class="req">*</span></label>
                        <select class="select" id="fpDuration">
                            <option value="weekly">Weekly</option>
                            <option value="monthly">Monthly</option>
                        </select>
                    </div>
                    <div class="form-group span-2">
                        <label>Included Meals <span class="req">*</span></label>
                        <div class="food-check-grid" id="fpMeals">
                            <label class="food-check"><input type="checkbox" value="breakfast"><span><i class="fa-solid fa-mug-saucer"></i> Breakfast</span></label>
                            <label class="food-check"><input type="checkbox" value="lunch"><span><i class="fa-solid fa-bowl-rice"></i> Lunch</span></label>
                            <label class="food-check"><input type="checkbox" value="dinner"><span><i class="fa-solid fa-moon"></i> Dinner</span></label>
                            <label class="food-check"><input type="checkbox" value="four_meals"><span><i class="fa-solid fa-bowl-food"></i> Four Meals</span></label>
                        </div>
                        <p class="form-hint" style="margin-top:6px;">Tick "Four Meals" for a full-day all-included plan.</p>
                    </div>
                    <div class="form-group">
                        <label>Delivery Time</label>
                        <input class="input" type="time" id="fpTime">
                    </div>
                    <div class="form-group">
                        <label>Active</label>
                        <label class="switch" style="margin-top:8px;"><input type="checkbox" id="fpActive" checked><span class="trk"></span></label>
                        <p class="form-hint" style="margin-top:8px;">Plans publish only after 1 Menu Card image + 3 Food photos are uploaded. Save with "Active" off to keep a draft.</p>
                    </div>
                    <div class="form-group span-2">
                        <label>Available Days <span class="req">*</span></label>
                        <div class="food-check-grid" id="fpDays">
                            <label class="food-check"><input type="checkbox" value="mon"><span>Mon</span></label>
                            <label class="food-check"><input type="checkbox" value="tue"><span>Tue</span></label>
                            <label class="food-check"><input type="checkbox" value="wed"><span>Wed</span></label>
                            <label class="food-check"><input type="checkbox" value="thu"><span>Thu</span></label>
                            <label class="food-check"><input type="checkbox" value="fri"><span>Fri</span></label>
                            <label class="food-check"><input type="checkbox" value="sat"><span>Sat</span></label>
                            <label class="food-check"><input type="checkbox" value="sun"><span>Sun</span></label>
                        </div>
                    </div>
                </div>
                <div class="food-modal-err" id="fpErr"></div>
                <div style="display:flex; gap:10px; justify-content:flex-end; margin-top:16px;">
                    <button type="button" class="btn btn-ghost" data-food-close="foodPlanModal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="fpSaveBtn"><i class="fa-solid fa-floppy-disk"></i> Save Plan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ═══════════ MENU CELL MODAL ═══════════ -->
    <div class="food-modal" id="foodCellModal">
        <div class="food-modal-box">
            <div class="food-modal-head">
                <h3 id="foodCellTitle">Menu Item</h3>
                <button type="button" class="food-modal-close" data-food-close="foodCellModal">&times;</button>
            </div>
            <form id="foodCellForm">
                <input type="hidden" id="fcDay">
                <input type="hidden" id="fcMeal">
                <div class="form-group">
                    <label>Item Name <span class="req">*</span></label>
                    <input class="input" type="text" id="fcItem" placeholder="e.g. Dal Tadka, Roti, Rice, Salad">
                </div>
                <div class="form-group" style="margin-top:14px;">
                    <label>Description (optional)</label>
                    <textarea class="textarea" id="fcDesc" placeholder="Notes about the dish…"></textarea>
                </div>
                <div class="food-modal-err" id="fcErr"></div>
                <div style="display:flex; gap:10px; justify-content:space-between; margin-top:16px;">
                    <button type="button" class="btn btn-danger" id="fcDelete" style="display:none;"><i class="fa-solid fa-trash"></i> Remove</button>
                    <div style="display:flex; gap:10px; margin-left:auto;">
                        <button type="button" class="btn btn-ghost" data-food-close="foodCellModal">Cancel</button>
                        <button type="submit" class="btn btn-primary" id="fcSaveBtn"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
